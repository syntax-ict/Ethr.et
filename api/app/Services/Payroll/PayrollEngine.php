<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Enums\AttendanceStatus;
use App\Enums\EmployeeStatus;
use App\Enums\ExpectedDay;
use App\Enums\LeaveStatus;
use App\Enums\OvertimeRequestStatus;
use App\Exceptions\ImpersonationRestricted;
use App\Exceptions\PayrollRunRefused;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSetting;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\PayrollEntry;
use App\Models\PayrollRun;
use App\Models\Tenant;
use App\Services\Attendance\AbsenceWindow;
use App\Services\Attendance\DayReading;
use App\Services\Attendance\DecidedLateness;
use App\Services\Attendance\ExpectedDays;
use App\Services\Attendance\ShiftMatcher;
use App\Services\Calendar\EthiopianCalendar;
use App\Services\CurrentTenant;
use App\Services\Holiday\HolidayService;
use App\Services\Leave\LeaveDayCalculator;
use App\Services\Leave\SickLeaveTiers;
use App\Support\Cents;
use App\Support\WorkingWeek;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon as IlluminateCarbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Every statutory value this engine applies comes from a StatutoryRuleSet,
 * resolved once per run for the organisation's type and the period
 * (StatutoryRules): the working days and hours that turn a monthly salary
 * into daily and hourly rates, the Art. 67 overtime limits (used only to
 * flag a run: overtime worked is paid whatever the limit, Art. 68), which
 * overtime counts against them, the night window, the pension scheme, the
 * fiscal year and the Pagume strategy. Until 2026-10-27 the first five were
 * constants here.
 */
final class PayrollEngine
{
    /** Why a loan instalment or cost sharing was not taken in full: net pay would have fallen below 0 (PYR-NET-02). */
    public const NOT_TAKEN_NET_FLOOR = 'net_pay_floor';

    /** @var array<int, int> tenant id => the organisation's daily overtime limit, in minutes */
    private array $dailyOvertimeLimits = [];

    /** @var array<int, bool> tenant id => whether overtime must be approved in advance */
    private array $overtimeApprovalRequired = [];

    /** @var array<int, bool> tenant id => whether approved lateness is deducted */
    private array $latenessDeductions = [];

    public function __construct(
        private readonly TaxCalculator $taxCalculator,
        private readonly PensionCalculator $pensionCalculator,
        private readonly OvertimeCalculator $overtimeCalculator,
        private readonly LoanService $loanService,
        private readonly CostSharingService $costSharingService,
        private readonly AllowanceService $allowanceService,
        private readonly PeriodOvertime $periodOvertime,
        private readonly HolidayService $holidayService,
        private readonly LeaveDayCalculator $leaveDayCalculator,
        private readonly EthiopianCalendar $calendar,
        private readonly ShiftMatcher $shiftMatcher,
        private readonly PayrollBalanceService $balances,
        private readonly ExpectedDays $expectedDays,
        private readonly StatutoryRules $statutoryRules,
        private readonly SickLeaveTiers $sickLeave,
    ) {}

    /**
     * Create the run, then compute it, in one call.
     *
     * Kept as-is so existing synchronous callers and tests keep working. The
     * HTTP path no longer uses it: PayrollController calls begin() and lets
     * ProcessPayrollJob call runEntries(), because computing every employee
     * inline in a request does not fit inside a shared host's
     * max_execution_time. See docs/audit/BASELINE.md §13a.
     *
     * The split is deliberately a split and not a rewrite. Nothing below this
     * line changed; master plan §20 says do not redesign payroll calculation
     * unless tests prove a defect, and none do.
     */
    public function process(
        int $tenantId,
        Carbon $periodStart,
        Carbon $periodEnd,
        int $processedBy,
        ?string $idempotencyKey = null,
    ): PayrollProcessResult {
        $result = $this->begin($tenantId, $periodStart, $periodEnd, $processedBy, $idempotencyKey);

        if ($result->wasDuplicate) {
            return $result;
        }

        return new PayrollProcessResult($this->runEntries($result->run));
    }

    /**
     * Reserve a run without computing it. Fast enough for a request.
     *
     * Returns the existing run with wasDuplicate when the idempotency key has
     * been seen before — convention 10, replay must not double-process.
     */
    public function begin(
        int $tenantId,
        Carbon $periodStart,
        Carbon $periodEnd,
        int $processedBy,
        ?string $idempotencyKey = null,
    ): PayrollProcessResult {
        if ($idempotencyKey) {
            $existing = PayrollRun::query()
                ->where('tenant_id', $tenantId)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                return new PayrollProcessResult($existing, wasDuplicate: true);
            }
        }

        // Refused here, after the replay answer and before a run exists, and not
        // in reserve(): process() calls begin() directly. Resolved from the
        // rules in force, as prepare() does, so a missing rule fails this
        // request by name rather than the job later.
        $this->refusePagumeOnlyFor($tenantId, $periodStart, $periodEnd);

        $run = PayrollRun::create([
            'tenant_id' => $tenantId,
            'period_label' => $periodStart->format('F Y'),
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'idempotency_key' => $idempotencyKey,
            'status' => 'processing',
            'processed_by' => $processedBy,
            'processed_at' => now(),
        ]);

        return new PayrollProcessResult($run);
    }

    /**
     * Compute every entry for a run that begin() reserved.
     *
     * The slow half — chunked over every active employee, computing tax,
     * pension, overtime, loans, allowances and cost-sharing per row. This is
     * what ProcessPayrollJob runs.
     *
     * It was one transaction for the whole run, inside one web request. The
     * host stops a request after 30 s of CPU, and a run of 2,000 people takes
     * 18 s on a fast machine: a larger or slower one was stopped part-way,
     * again on every resubmission. It now commits in batches of 100 and, once
     * `$deadline` (a `microtime(true)` value) has passed, returns with the run
     * still `processing` and the rest for the next call, which skips whoever
     * already has an entry. At least one batch is written per call, so each
     * call makes progress however short the time it was given. With no
     * deadline the whole run is done in one call, as before.
     *
     * A run that is stopped for good leaves no entries: ProcessPayrollJob::
     * failed() removes the ones written so far, so it can be submitted again.
     * Calculating moves no balance at all (PayrollBalanceService does that on
     * approval), so a failure has nothing else to undo. The run's totals and
     * counts are written once, from what the entries say, when the last batch
     * is in.
     */
    public function runEntries(PayrollRun $run, ?float $deadline = null): PayrollRun
    {
        return $this->computeEntries($run, $deadline)->run;
    }

    /**
     * runEntries(), told whether this call is the one that finished the run.
     *
     * Two callers can work one run at the same time: a job whose worker lost
     * its reservation and a second worker that took it. Each batch and the
     * finish lock the run's own row first and write only while it is still
     * `processing`, so the callers take turns, nobody is paid twice, and the
     * totals are written by whoever flips the status. `completedHere` is true
     * for that caller alone, which is the one that announces the run.
     */
    public function computeEntries(PayrollRun $run, ?float $deadline = null): PayrollEntriesResult
    {
        $tenantId = $run->tenant_id;

        // PayrollRun casts both to `date`, so these are already Carbon at
        // runtime. Carbon::parse() accepts a Carbon instance unchanged, so this
        // is correct either way and does not need an instanceof guard - PHPStan
        // rightly flagged one as dead, because the model has no @property
        // docblock telling it what the cast produces.
        $periodStart = Carbon::parse($run->period_start);
        $periodEnd = Carbon::parse($run->period_end);

        [
            'rules' => $rules,
            'pagumen_strategy' => $pagumenStrategy,
            'fiscal_year_start_month' => $fiscalYearStartMonth,
            'pension_rule' => $pensionRule,
            'tax_basis' => $taxBasis,
            'pagume' => $pagume,
        ] = $this->prepare($tenantId, $periodStart, $periodEnd);

        // The strategy is read again here, and may have changed since the run
        // was reserved: a run for a Pagume-only period fails with the message
        // the request would have got (PYR-PAG-06).
        $this->refusePagumeOnly($pagumenStrategy, $pagume['days'], $periodStart, $periodEnd);

        // Whoever already has an entry, from an earlier call that stopped at
        // its deadline. Empty on a first call.
        $done = PayrollEntry::query()
            ->where('tenant_id', $tenantId)
            ->where('payroll_run_id', $run->id)
            ->pluck('employee_id')
            ->all();
        $visited = [];
        $paused = false;
        $abandoned = false;

        $this->payableEmployees($tenantId, $periodStart, $periodEnd)
            ->when($done !== [], fn ($query) => $query->whereNotIn('employees.id', $done))
            // For the contract fallback in processEmployee(): an employee whose
            // salary_cents is unset may still have a contract that states one,
            // and until 2026-10-15 that employee silently vanished from the run
            // (production QA, F1). Loaded here so the fallback costs no query
            // per employee.
            ->with(['contracts' => fn ($q) => $q->where('salary_cents', '>', 0), 'salaryHistory'])
            ->chunkById(100, function ($employees) use (
                $run, $periodStart, $periodEnd,
                $pagumenStrategy, $pagume, $fiscalYearStartMonth, $pensionRule, $taxBasis, $rules,
                $deadline, &$visited, &$paused, &$abandoned,
            ) {
                // One batch, one transaction: a batch is whole or absent, so a
                // call that is stopped in the middle of one resumes cleanly.
                // Three attempts: a deadlock or lock wait timeout rolls the
                // batch back, and each attempt locks the run row and reads
                // what exists again, so a retry cannot write a person twice.
                $stillProcessing = DB::transaction(function () use (
                    $employees, $run, $periodStart, $periodEnd,
                    $pagumenStrategy, $pagume, $fiscalYearStartMonth, $pensionRule, $taxBasis, $rules,
                ): bool {
                    // The lock comes first and the read after it, so what the
                    // other caller committed is visible below. A run that is
                    // no longer processing (finished, failed, voided, gone)
                    // takes nothing from this call.
                    if ($this->lockRunStatus($run->tenant_id, $run->id) !== 'processing') {
                        return false;
                    }

                    $already = PayrollEntry::query()
                        ->where('tenant_id', $run->tenant_id)
                        ->where('payroll_run_id', $run->id)
                        ->whereIn('employee_id', $employees->modelKeys())
                        ->pluck('employee_id')
                        ->all();

                    foreach ($employees as $employee) {
                        if (in_array($employee->id, $already, true)) {
                            continue;
                        }

                        $this->processEmployee(
                            $employee,
                            $run,
                            $periodStart,
                            $periodEnd,
                            $pagumenStrategy,
                            $pagume,
                            $fiscalYearStartMonth,
                            $pensionRule,
                            $taxBasis,
                            $rules,
                        );
                    }

                    return true;
                }, 3);

                if (! $stillProcessing) {
                    $abandoned = true;

                    return false;
                }

                foreach ($employees as $employee) {
                    $visited[] = $employee->id;
                }

                // The deadline is looked at after a batch is written, never
                // before, so every call makes progress.
                if ($deadline !== null && microtime(true) >= $deadline) {
                    $paused = true;

                    return false;
                }

                return true;
            });

        // Another caller finished, failed or voided the run while this one
        // was working: nothing here is left to write or to announce. Read
        // without the tenant scope, as a row that is gone must not throw.
        if ($abandoned) {
            return new PayrollEntriesResult($run->fresh() ?? $run);
        }

        // Stopped at the deadline with people still to pay: the next call
        // carries on. Stopped on the very last batch, there is nothing left,
        // and the run is finished now rather than by a job that would find
        // nothing to do.
        if ($paused && $this->payableEmployees($tenantId, $periodStart, $periodEnd)
            ->whereNotIn('employees.id', [...$done, ...$visited])
            ->exists()) {
            return new PayrollEntriesResult($run->refresh());
        }

        // The totals are what the entries say, written once, together with
        // the count of people skipped for having no salary: they are the
        // payable people no entry exists for. The run's row is locked first
        // and only the caller that finds it still `processing` writes them.
        // Three attempts, as for a batch: a retry locks and checks again.
        $completedHere = DB::transaction(function () use ($run, $tenantId, $periodStart, $periodEnd): bool {
            if ($this->lockRunStatus($tenantId, $run->id) !== 'processing') {
                return false;
            }

            $totals = PayrollEntry::query()
                ->where('tenant_id', $tenantId)
                ->where('payroll_run_id', $run->id)
                ->selectRaw('count(*) as entries, coalesce(sum(gross_cents), 0) as gross, coalesce(sum(net_cents), 0) as net, coalesce(sum(income_tax_cents), 0) as tax')
                ->first();
            $entries = (int) ($totals->entries ?? 0);

            $run->update([
                'status' => 'completed',
                'employee_count' => $entries,
                'skipped_no_salary' => max(0, $this->payableEmployees($tenantId, $periodStart, $periodEnd)->count() - $entries),
                'gross_total_cents' => (int) ($totals->gross ?? 0),
                'net_total_cents' => (int) ($totals->net ?? 0),
                'tax_total_cents' => (int) ($totals->tax ?? 0),
            ]);

            return true;
        }, 3);

        return new PayrollEntriesResult($completedHere ? $run->refresh() : ($run->fresh() ?? $run), $completedHere);
    }

    /**
     * Lock the run's own row and return its status, or null when it is gone.
     *
     * Through the query builder with `tenant_id` stated, so it does not lean on
     * the ambient tenant scope and adds no scope bypass. On SQLite the lock is
     * a no-op, as every write there is already serial.
     */
    private function lockRunStatus(int $tenantId, int $runId): ?string
    {
        $status = DB::table('payroll_runs')
            ->where('tenant_id', $tenantId)
            ->where('id', $runId)
            ->lockForUpdate()
            ->value('status');

        return $status === null ? null : (string) $status;
    }

    /**
     * A dry run: what a run for the period would pay, worked out by the same
     * code a run uses (prepare() and computeEntry()) and written nowhere. No
     * run is reserved, no lock is taken, no entry is created and no balance
     * moves, so it can be asked again as often as needed.
     *
     * Paged by employee, `$limit` at a time after `$afterEmployeeId`, and it
     * stops early once `$deadline` has passed, so a large organisation is
     * previewed in pages that each fit the shared host's request limit.
     * `next_after` names the last employee looked at when there are more.
     *
     * @return array{entries: list<array{employee: Employee, attributes: array<string, mixed>}>, next_after: int|null, rules: StatutoryRuleSet, tax_basis: array<string, mixed>, pension_rule: PensionRuleSnapshot}
     */
    public function preview(int $tenantId, Carbon $periodStart, Carbon $periodEnd, ?int $afterEmployeeId = null, ?float $deadline = null, int $limit = 100): array
    {
        [
            'rules' => $rules,
            'pagumen_strategy' => $pagumenStrategy,
            'fiscal_year_start_month' => $fiscalYearStartMonth,
            'pension_rule' => $pensionRule,
            'tax_basis' => $taxBasis,
            'pagume' => $pagume,
        ] = $this->prepare($tenantId, $periodStart, $periodEnd);

        $this->refusePagumeOnly($pagumenStrategy, $pagume['days'], $periodStart, $periodEnd);

        $employees = $this->payableEmployees($tenantId, $periodStart, $periodEnd)
            ->when($afterEmployeeId !== null, fn ($query) => $query->where('employees.id', '>', $afterEmployeeId))
            ->with(['contracts' => fn ($q) => $q->where('salary_cents', '>', 0), 'salaryHistory'])
            ->orderBy('employees.id')
            ->limit($limit + 1)
            ->get();

        $more = $employees->count() > $limit;
        $entries = [];
        $last = null;

        foreach ($employees->take($limit)->values() as $index => $employee) {
            $attributes = $this->computeEntry($employee, $periodStart, $periodEnd, $pagumenStrategy, $pagume, $fiscalYearStartMonth, $pensionRule, $taxBasis, $rules);
            $last = $employee->id;

            if ($attributes !== null) {
                $entries[] = ['employee' => $employee, 'attributes' => $attributes];
            }

            if ($deadline !== null && microtime(true) >= $deadline && $index < min($limit, $employees->count()) - 1) {
                $more = true;
                break;
            }
        }

        return [
            'entries' => $entries,
            'next_after' => $more ? $last : null,
            'rules' => $rules,
            'tax_basis' => $taxBasis,
            'pension_rule' => $pensionRule,
        ];
    }

    /**
     * The employees a run for the period pays: everyone in a working status,
     * and anyone whose leaving date is in the period or after it. Attendance
     * reconciliation asks the same question, so it reads exactly these people.
     *
     * @return Builder<Employee>
     */
    public function payableEmployees(int $tenantId, Carbon $periodStart, Carbon $periodEnd): Builder
    {
        return Employee::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            // Someone who left during the period is owed the days they
            // worked in it. Until 2026-10-20 only the three working
            // statuses were selected, so a leaver vanished from their
            // last run, though ACCOUNTANT-SIGN-OFF.md §1 says a mid-period
            // termination is prorated (blueprint D3).
            ->where(fn ($q) => $q
                ->whereIn('status', [
                    EmployeeStatus::HIRED,
                    EmployeeStatus::PROBATION,
                    EmployeeStatus::CONFIRMED,
                ])
                // And someone whose leaving is recorded ahead of its date:
                // the transition sets the status at once and the date as
                // given, so a retirement entered on 20 November for 31
                // December dropped that person from November's run, unpaid
                // and unflagged. A termination date after the period pays
                // the full period: proration reads only a date inside it.
                ->orWhere(fn ($left) => $left
                    ->whereIn('status', [
                        EmployeeStatus::RESIGNED,
                        EmployeeStatus::TERMINATED,
                        EmployeeStatus::RETIRED,
                    ])
                    ->whereDate('termination_date', '>=', $periodStart->toDateString())));
    }

    /**
     * Approve a completed run, and only now draw its loan and cost-sharing
     * balances down by what its payslips deducted.
     *
     * The run is re-read under a lock, so two approvals racing past the
     * controller's status check apply the balances once, not twice. The
     * balance movements and the status change commit together or not at all.
     */
    public function approve(PayrollRun $run, int $approvedBy, int $acknowledgedPayDifferences = 0, ?float $deadline = null): PayrollRun
    {
        ImpersonationRestricted::unlessOrganisation('PayrollEngine::approve');

        return DB::transaction(function () use ($run, $approvedBy, $acknowledgedPayDifferences, $deadline): PayrollRun {
            $locked = PayrollRun::query()->whereKey($run->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'completed') {
                throw PayrollRunRefused::notCompleted();
            }

            // A run for a Pagume-only period under full_month (PYR-PAG-06) that
            // was computed before the refusal existed, or before the strategy
            // was switched, is not approved. Nothing is written yet. It can
            // still be voided.
            $this->refusePagumeOnlyFor($locked->tenant_id, Carbon::parse($locked->period_start), Carbon::parse($locked->period_end));

            // Under the lock, so a salary moved after the run was calculated is
            // refused here and not only in a request that raced past the check.
            if ($this->inputsChangedSince($locked)) {
                throw PayrollRunRefused::inputsChangedSinceProcessed();
            }

            // And attendance, in every reconciliation mode: overtime, lateness
            // and leave that moved since the run was calculated are refused
            // here, so a run is never approved at figures that are no longer
            // true. `$deadline` is the request's own budget.
            app(AttendanceInputsCheck::class)->assertUnchanged($this, $locked, $deadline);

            // Pay differences are counted here too, under the lock: a change
            // that committed after the controller counted them is not missed.
            // Rows the organisation has not handled nag every approval.
            $differences = fn (string $status): int => DB::table('payroll_pay_differences')
                ->where('tenant_id', $locked->tenant_id)
                ->where('status', $status)
                ->count();
            if ($differences('pending') > 0) {
                throw PayrollRunRefused::payDifferencesPending();
            }
            $failed = $differences('failed');
            $open = $differences('open') + $failed;
            if ($open > 0 && $acknowledgedPayDifferences !== $open) {
                throw PayrollRunRefused::payDifferencesUnacknowledged($open, $failed);
            }

            $movements = $this->balances->apply($locked);

            $locked->update([
                'status' => 'approved',
                'approved_by' => $approvedBy,
                'approved_at' => now(),
            ]);

            // A reprocess pays a month finance may already have settled by
            // hand. Its people with a handled difference anywhere in the chain
            // it replaced are flagged, so the double payment shows as an open
            // overpayment instead of staying invisible.
            if ($locked->reprocessed_from_id !== null) {
                $recorder = app(PayDifferenceRecorder::class);
                $chain = $recorder->chain($locked->tenant_id, $locked->id);
                $handled = DB::table('payroll_pay_differences')
                    ->where('tenant_id', $locked->tenant_id)
                    ->whereIn('payroll_run_id', $chain)
                    ->whereIn('status', ['settled', 'dismissed'])
                    ->distinct()
                    ->orderBy('employee_id')
                    ->pluck('employee_id');
                foreach (Employee::withTrashed()->where('tenant_id', $locked->tenant_id)->whereIn('id', $handled)->orderBy('id')->get() as $person) {
                    $recorder->flag($person, Carbon::parse($locked->period_start)->toDateString());
                }
            }

            if ($movements !== []) {
                AuditLog::record('payroll.balances_applied', $locked, ['movements' => $movements]);
            }

            return $locked;
        });
    }

    /**
     * Record that an approved run's money has left: the date, the bank's
     * reference and who confirmed it. The run's last state.
     *
     * A paid run cannot be voided (owner decision Q6): the money is in
     * employees' accounts, so a mistake is corrected in the next run, where it
     * shows, rather than by rewriting this one.
     */
    public function markPaid(PayrollRun $run, int $paidBy, string $paidOn, ?string $reference, ?string $note): PayrollRun
    {
        ImpersonationRestricted::unlessOrganisation('PayrollEngine::markPaid');

        return DB::transaction(function () use ($run, $paidBy, $paidOn, $reference, $note): PayrollRun {
            $locked = PayrollRun::query()->whereKey($run->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'approved') {
                throw PayrollRunRefused::notApprovedForPaymentRecord();
            }

            $locked->update([
                'status' => 'paid',
                'paid_on' => $paidOn,
                'paid_at' => now(),
                'paid_by' => $paidBy,
                'payment_reference' => $reference,
                'payment_note' => $note,
            ]);

            return $locked;
        });
    }

    /**
     * Void a completed or approved run.
     *
     * A completed run never moved a balance, so voiding it gives nothing
     * back. An approved run did, and voiding it reverses exactly those
     * movements in the same transaction as the status change: until
     * 2026-10-17 a void restored nothing and the reprocess that follows
     * deducted again.
     */
    public function void(PayrollRun $run, int $voidedBy, string $reason, int $acknowledgedSettledPayDifferences = 0): PayrollRun
    {
        return DB::transaction(function () use ($run, $voidedBy, $reason, $acknowledgedSettledPayDifferences): PayrollRun {
            $locked = PayrollRun::query()->whereKey($run->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === 'paid') {
                throw PayrollRunRefused::paidCannotVoid();
            }

            if (! in_array($locked->status, ['completed', 'approved'], true)) {
                throw PayrollRunRefused::cannotVoid();
            }

            // Finance paid these differences by hand; a reprocess pays the new
            // salary in full, so the void says it knows. Settled rows stay settled.
            $settled = count(DB::table('payroll_pay_differences')
                ->where('tenant_id', $locked->tenant_id)
                ->where('payroll_run_id', $locked->id)
                ->where('status', 'settled')
                ->lockForUpdate()
                ->pluck('id')
                ->all());
            if ($settled > 0 && $acknowledgedSettledPayDifferences !== $settled) {
                throw PayrollRunRefused::settledPayDifferencesUnacknowledged($settled);
            }

            $movements = $locked->status === 'approved' ? $this->balances->reverse($locked) : [];

            $locked->update([
                'status' => 'voided',
                'voided_at' => now(),
                'voided_by' => $voidedBy,
                'void_reason' => $reason,
            ]);

            // Differences recorded against this run's payslips go with it:
            // the reprocess that follows pays from today's figures.
            DB::table('payroll_pay_differences')
                ->where('tenant_id', $locked->tenant_id)
                ->where('payroll_run_id', $locked->id)
                ->whereIn('status', ['pending', 'open', 'failed'])
                ->update(['status' => 'superseded', 'updated_at' => now()]);

            if ($movements !== []) {
                AuditLog::record('payroll.balances_reversed', $locked, ['movements' => $movements]);
            }

            return $locked->fresh();
        });
    }

    public function reprocess(PayrollRun $voidedRun, int $processedBy, ?string $idempotencyKey = null): PayrollProcessResult
    {
        $begun = $this->reserve(
            $voidedRun->tenant_id,
            Carbon::parse($voidedRun->period_start),
            Carbon::parse($voidedRun->period_end),
            $processedBy,
            $idempotencyKey,
        );

        if (! $begun->wasDuplicate) {
            $begun->run->update(['reprocessed_from_id' => $voidedRun->id]);
        }

        // Reserved only. The caller queues ProcessPayrollJob, as `/process`
        // does: it computes in batches against the request's deadline,
        // carries on where it stopped, and marks a run that dies `failed`.
        // Computed inline here, a large organisation's run outlived the
        // host's time limit, or a missing rule threw, and the run stayed
        // `processing` with nothing able to void, approve or replace it.
        return $begun;
    }

    /**
     * The same refusal for a run that already exists, so the approval can ask
     * before it writes anything (PYR-PAG-06).
     *
     * @throws PayrollRunRefused
     */
    public function assertPagumePeriodAllowed(PayrollRun $run): void
    {
        $this->refusePagumeOnlyFor($run->tenant_id, Carbon::parse($run->period_start), Carbon::parse($run->period_end));
    }

    /**
     * The refusal for a tenant and a period, with the strategy read from the
     * rules in force on the period's first day.
     *
     * @throws PayrollRunRefused
     */
    private function refusePagumeOnlyFor(int $tenantId, Carbon $periodStart, Carbon $periodEnd): void
    {
        $this->refusePagumeOnly(
            $this->statutoryRules->for(Tenant::findOrFail($tenantId), $periodStart)->string('pagume.proration'),
            $this->calendar->pagumeDaysInRange($periodStart, $periodEnd)['days'],
            $periodStart,
            $periodEnd,
        );
    }

    /**
     * PYR-PAG-06, ruled by the owner through the development session on
     * 2026-12-01; no accountant has signed. Under `full_month` Pagume is paid
     * within the Nehase or the Meskerem period, so a period whose every day is
     * Pagume has no pay of its own and is refused. Under `daily_rate` it is
     * paid by the day (PYR-PAG-03). Every value other than `daily_rate` is
     * `full_month` here, as computeEntry() treats it.
     *
     * Asked in begin(), preview(), computeEntries() and approve(): prepare() and
     * computeEntry() also serve counterfactual(), and a stored full_month
     * entry for such a period must still be replayed.
     *
     * @throws PayrollRunRefused
     */
    private function refusePagumeOnly(string $pagumenStrategy, int $pagumeDays, Carbon $periodStart, Carbon $periodEnd): void
    {
        if ($pagumenStrategy === 'daily_rate' || $pagumeDays <= 0) {
            return;
        }

        if ($pagumeDays === (int) $periodStart->diffInDays($periodEnd) + 1) {
            throw PayrollRunRefused::pagumeOnlyPeriod($periodStart, $periodEnd);
        }
    }

    /**
     * begin(), once no live run covers any of the period: one live run per
     * period. ProcessPayrollRequest says so before a run is asked for, but a
     * check in the request and an insert later let two requests both pass,
     * and reprocessing never asked at all. Here the check and the insert run
     * under one lock per organisation, so the second of two waits and is
     * refused. A replayed idempotency key is answered with its run as before.
     */
    public function reserve(int $tenantId, Carbon $periodStart, Carbon $periodEnd, int $processedBy, ?string $idempotencyKey = null): PayrollProcessResult
    {
        return Cache::lock("payroll-reserve:{$tenantId}", 15)->block(10, function () use ($tenantId, $periodStart, $periodEnd, $processedBy, $idempotencyKey): PayrollProcessResult {
            $replay = $idempotencyKey !== null && PayrollRun::query()
                ->where('tenant_id', $tenantId)
                ->where('idempotency_key', $idempotencyKey)
                ->exists();

            if (! $replay) {
                $live = PayrollRun::query()
                    ->where('tenant_id', $tenantId)
                    ->whereNotIn('status', ['voided', 'failed'])
                    ->whereDate('period_start', '<=', $periodEnd->toDateString())
                    ->whereDate('period_end', '>=', $periodStart->toDateString())
                    ->orderByDesc('period_start')
                    ->first();

                if ($live !== null) {
                    throw PayrollRunRefused::periodOverlaps($live);
                }
            }

            return $this->begin($tenantId, $periodStart, $periodEnd, $processedBy, $idempotencyKey);
        });
    }

    /**
     * @param  array{days: int, ethiopian_year: int|null, pagume_length: int|null}  $pagume
     */
    /**
     * The salary stated by the contract in force during the period, in cents,
     * or null when no contract states one.
     *
     * A contract's effective window runs from start_date to ended_at (set when
     * it is renewed or terminated early), else end_date, else open. Status is
     * deliberately not consulted: a RENEWED or EXPIRED contract still governed
     * the months it covered, and the window already encodes that. The contract
     * in force at the period's end wins; failing that, the latest one that
     * overlaps the period at all (a contract that ended mid-period still pays
     * that month under the engine's one-salary-per-run model).
     */
    private function contractSalaryFor(Employee $employee, Carbon $periodStart, Carbon $periodEnd): ?int
    {
        $overlapping = $employee->contracts
            ->filter(function ($contract) use ($periodStart, $periodEnd): bool {
                if ((int) $contract->salary_cents <= 0) {
                    return false;
                }
                if ($contract->start_date->gt($periodEnd)) {
                    return false;
                }
                $effectiveEnd = $contract->ended_at ?? $contract->end_date;

                return $effectiveEnd === null || ! $effectiveEnd->lt($periodStart);
            })
            ->sortByDesc(fn ($contract) => $contract->start_date);

        $atPeriodEnd = $overlapping->first(function ($contract) use ($periodEnd): bool {
            $effectiveEnd = $contract->ended_at ?? $contract->end_date;

            return ! $contract->start_date->gt($periodEnd)
                && ($effectiveEnd === null || ! $effectiveEnd->lt($periodEnd));
        });

        $salary = ($atPeriodEnd ?? $overlapping->first())?->salary_cents;

        return $salary !== null ? (int) $salary : null;
    }

    /**
     * The statutory rules in force for a period, resolved once for the whole
     * period for the organisation's type: the parameters, the pension rule for
     * its scheme and the tax ladder with its legal basis. All are written into
     * every entry's calculation_log, so an approved run keeps saying what it
     * applied (convention #11). A rule with no row in force refuses the run by
     * name here, before any entry is written. Shared by a run and a preview,
     * so the two cannot resolve differently.
     *
     * @return array{rules: StatutoryRuleSet, pagumen_strategy: string, fiscal_year_start_month: int, pension_rule: PensionRuleSnapshot, tax_basis: array<string, mixed>, pagume: array{days: int, ethiopian_year: int|null, pagume_length: int|null}}
     */
    private function prepare(int $tenantId, Carbon $periodStart, Carbon $periodEnd): array
    {
        $tenant = Tenant::findOrFail($tenantId);
        $rules = $this->statutoryRules->for($tenant, $periodStart);

        return [
            'rules' => $rules,
            'pagumen_strategy' => $rules->string('pagume.proration'),
            'fiscal_year_start_month' => $rules->int('fiscal_year.start_month'),
            'pension_rule' => $this->pensionCalculator->rule($tenantId, $rules->string('pension.default_scheme'), $periodStart),
            // Since 1.4 the ladder itself travels with its basis, so a month can
            // be re-taxed from its own log even if a tenant's rows were replaced.
            'tax_basis' => $this->taxCalculator->basis($tenantId, $periodStart)
                + ['brackets' => $this->taxCalculator->ladder($tenantId, $periodStart)],
            'pagume' => $this->calendar->pagumeDaysInRange($periodStart, $periodEnd),
        ];
    }

    /**
     * The salary a run for this period pays an employee, and where it came
     * from. The one place that decides: computeEntry() calls it, and so does
     * the approve check that compares a run's figures with today's.
     *
     * An employee with history rows is paid the row in force on the period's
     * last day, or nothing when none is (an earlier month is not paid today's
     * figure); only an employee with no rows at all reads the salary on the
     * record. When that comes to nothing, the contract in force during the
     * period states it (production QA 2026-10-15, F1).
     *
     * @return array{cents: int, source: array<string, string>}
     */
    public function salaryFor(Employee $employee, Carbon $periodStart, Carbon $periodEnd): array
    {
        $cents = (int) $employee->salary_cents;
        $source = ['salary_source' => 'employee'];

        if (SalaryInForce::hasRows($employee)) {
            $inForce = SalaryInForce::on($employee, $periodEnd);
            $cents = $inForce !== null ? max(0, $inForce->salary_cents) : 0;
            $source = $inForce === null ? [] : [
                'salary_source' => 'history',
                'salary_history_source' => $inForce->source,
                'salary_effective_date' => $inForce->effective_date->toDateString(),
            ];
        }

        if ($cents <= 0) {
            $cents = $this->contractSalaryFor($employee, $periodStart, $periodEnd) ?? 0;
            $source = ['salary_source' => 'contract'];
        }

        return ['cents' => $cents, 'source' => $source];
    }

    /**
     * Whether any entry of the run would be paid a different basic salary if
     * the run were calculated now. Compares figures, so it sees a salary that
     * was added, changed or removed (a cancelled scheduled raise, a contract
     * ended before it started) after the run was calculated. Entries whose
     * log carries no basic salary input are skipped. Bounded: entries and
     * their employees are read in chunks of 200, with history and contracts
     * eager-loaded.
     *
     * It also says true when an entry's leaving date has moved so that the
     * last day the person is paid for differs from the one logged (a date
     * back-dated into the period, or before it so the person is no longer in
     * the run at all), or the person is no longer among payableEmployees().
     * A leaving date that moves from one day after the period to another
     * changes nothing and is not a change. One extra query per chunk.
     *
     * It also says true when someone the run should have paid has no entry in
     * it: a person hired or back-dated into the period after the run was
     * calculated. That is judged against exactly the people a run pays
     * (payableEmployees(), the whole organisation, no subset) and the one skip
     * a run makes (a salary of nothing, through salaryFor()), and only for a
     * run with at least one entry calculated at 1.9 or later, as an older run
     * cannot be judged.
     */
    public function inputsChangedSince(PayrollRun $run): bool
    {
        $start = Carbon::parse($run->period_start);
        $end = Carbon::parse($run->period_end);
        $changed = false;
        $judgeable = false;

        PayrollEntry::query()
            ->where('tenant_id', $run->tenant_id)
            ->where('payroll_run_id', $run->id)
            ->select(['id', 'employee_id', 'calculation_log'])
            ->chunkById(200, function ($entries) use ($run, $start, $end, &$changed, &$judgeable): bool {
                $employees = Employee::withTrashed()
                    ->where('tenant_id', $run->tenant_id)
                    ->whereIn('id', $entries->pluck('employee_id')->all())
                    ->with(['contracts' => fn ($q) => $q->where('salary_cents', '>', 0), 'salaryHistory'])
                    ->get()
                    ->keyBy('id');

                $stillPayable = null;

                foreach ($entries as $entry) {
                    $log = $entry->getAttribute('calculation_log');
                    $log = is_array($log) ? $log : [];
                    $logged = $log['inputs']['basic_salary_cents'] ?? null;

                    // A run calculated before 1.9 cannot be compared: the
                    // backfill could not see a direct edit made before it.
                    if (version_compare((string) ($log['version'] ?? '0'), '1.9', '<')) {
                        continue;
                    }
                    $judgeable = true;
                    $employee = $employees->get($entry->employee_id);

                    if ($logged === null || $employee === null) {
                        continue;
                    }

                    if ($this->salaryFor($employee, $start, $end)['cents'] !== (int) $logged) {
                        $changed = true;

                        return false;
                    }

                    $stillPayable ??= array_flip($this->payableEmployees($run->tenant_id, $start, $end)
                        ->whereIn('id', $entries->pluck('employee_id')->all())
                        ->pluck('id')
                        ->all());
                    $loggedLeaving = $log['inputs']['termination_date'] ?? null;
                    $loggedLast = $this->lastPaidDay(
                        is_string($loggedLeaving) ? Carbon::parse($loggedLeaving) : null,
                        $start,
                        $end,
                    );

                    if (! isset($stillPayable[$employee->id])
                        || ! $loggedLast->equalTo($this->lastPaidDay($employee->termination_date, $start, $end))) {
                        $changed = true;

                        return false;
                    }
                }

                return true;
            });

        return $changed || ($judgeable && $this->payableEmployeeMissing($run, $start, $end));
    }

    /**
     * The pay-moving figures attendance and leave give one person's entry, by
     * the same methods computeEntry() calls: overtime minutes by type, the
     * lateness minutes decided (only when `$withLateness`, as the entry logged
     * them), unpaid leave days and the Art. 85 half-pay and unpaid sick days.
     * What AttendanceInputsCheck compares with the entry's log at approval.
     *
     * @return array{overtime: array<string, int>, lateness_minutes: int|null, unpaid_leave_days: float, sick_half_days: float, sick_unpaid_days: float, sick_probation_days: int, sick_groups: list<array{first_day: string, month_days: int}>}
     */
    public function attendanceFigures(Employee $employee, Carbon $periodStart, Carbon $periodEnd, StatutoryRuleSet $rules, bool $withLateness): array
    {
        $sick = $this->sickLeave->inPeriod($employee, $periodStart, $periodEnd);

        return [
            'overtime' => $this->gatherOvertimeByType($employee, $periodStart, $periodEnd, $rules)['buckets'],
            'lateness_minutes' => $withLateness ? $this->decidedLateness($employee, $periodStart, $periodEnd)['minutes'] : null,
            'unpaid_leave_days' => $this->gatherUnpaidLeaveDays($employee, $periodStart, $periodEnd),
            'sick_half_days' => $sick['half'],
            'sick_unpaid_days' => $sick['unpaid'],
            'sick_probation_days' => $sick['probation'],
            'sick_groups' => array_map(static fn (array $g): array => ['first_day' => $g['first_day'], 'month_days' => $g['month_days']], $sick['groups']),
        ];
    }

    private static function greatestCommonDivisor(int $a, int $b): int
    {
        return $b === 0 ? $a : self::greatestCommonDivisor($b, $a % $b);
    }

    /**
     * The last day of the period a person is paid for: a leaving date counts
     * only when it falls inside the period, otherwise the period's end. Shared
     * by computeEntry() and inputsChangedSince() so both read the same rule.
     */
    private function lastPaidDay(?Carbon $terminationDate, Carbon $periodStart, Carbon $periodEnd): Carbon
    {
        $day = $terminationDate !== null && $terminationDate->between($periodStart, $periodEnd)
            ? $terminationDate
            : $periodEnd;

        return $day->copy()->startOfDay();
    }

    /**
     * Where a loan stands in the order loans are cut: by start date, and a loan
     * with no start date by the day it was recorded, then by id (PYR-NET-02).
     *
     * @return array{0: string, 1: int}
     */
    public static function loanOrderKey(EmployeeLoan $loan): array
    {
        return [($loan->start_date ?? $loan->created_at)?->format('Y-m-d') ?? '', (int) $loan->id];
    }

    /**
     * Cost sharing under a logged rate: a percentage of the given gross, never
     * above what was outstanding when the month was calculated. The same
     * arithmetic as CostSharingService::calculateDeduction().
     *
     * @param  array{loan_cents: int, loan_not_taken_cents: int, cost_sharing_rate: float|null, cost_sharing_outstanding_cents: int|null}  $override
     */
    private function overriddenCostSharing(array $override, int $grossCents): int
    {
        $rate = $override['cost_sharing_rate'];
        $outstanding = $override['cost_sharing_outstanding_cents'];

        if ($rate === null || $outstanding === null || $grossCents <= 0 || $outstanding <= 0) {
            return 0;
        }

        return min(intdiv($grossCents * (int) round($rate * 100), 10_000), $outstanding);
    }

    /**
     * What counterfactual() needs about a run that does not depend on the
     * entry: the rules, pension rule, tax basis and pagume as a run resolves
     * them. A caller working through many entries of one run keeps it.
     *
     * @return array<string, mixed>
     */
    public function prepareForEntry(PayrollEntry $entry): array
    {
        $run = PayrollRun::query()->where('tenant_id', $entry->tenant_id)->findOrFail($entry->payroll_run_id);

        return $this->prepare($entry->tenant_id, Carbon::parse($run->period_start), Carbon::parse($run->period_end));
    }

    /**
     * What a released entry paid and what the same entry would pay now, both
     * worked out today with today's rules and data, differing only in salary
     * and leaving date, so an allowance rule changed or a late punch cancels
     * out. Loans and the cost-sharing rate are taken from the entry's log for
     * both sides, so both deduct as that month did; an entry whose log lacks
     * them falls back to today's rows and says so (`net_is_estimate`).
     * Writes nothing: no entry, balance, audit row, event or history row. The
     * rules, pension rule and tax basis come from prepare(), as in a run.
     *
     * The due side is the employee as now. A person is due for a past period
     * when hired by its end and not left before its start, whatever their
     * status is today; otherwise, or with no salary in force, nothing is due
     * and the paid side is what the entry stored (the whole stored amount is
     * overpaid, not a recalculation that today's loans could inflate).
     *
     * @param  array<string, mixed>|null  $prepared  prepareForEntry(), when the caller has it
     * @return array{paid: array<string, mixed>, due: array<string, mixed>, net_is_estimate: bool}
     */
    public function counterfactual(PayrollEntry $entry, ?array $prepared = null): array
    {
        $run = PayrollRun::query()->where('tenant_id', $entry->tenant_id)->findOrFail($entry->payroll_run_id);
        $start = Carbon::parse($run->period_start);
        $end = Carbon::parse($run->period_end);
        $employee = Employee::withTrashed()
            ->where('tenant_id', $entry->tenant_id)
            ->with(['contracts' => fn ($q) => $q->where('salary_cents', '>', 0), 'salaryHistory'])
            ->findOrFail($entry->employee_id);

        [
            'rules' => $rules,
            'pagumen_strategy' => $pagumenStrategy,
            'fiscal_year_start_month' => $fiscalYearStartMonth,
            'pension_rule' => $pensionRule,
            'tax_basis' => $taxBasis,
            'pagume' => $pagume,
        ] = $prepared ?? $this->prepare($entry->tenant_id, $start, $end);

        $log = $entry->getAttribute('calculation_log');
        $log = is_array($log) ? $log : [];
        $steps = [];
        foreach ($log['steps'] ?? [] as $step) {
            if (is_array($step) && isset($step['step'])) {
                $steps[$step['step']] = $step;
            }
        }
        $deductions = isset($steps['loan_deductions'], $steps['cost_sharing'])
            ? [
                'loan_cents' => (int) ($steps['loan_deductions']['loan_deduction_cents'] ?? 0),
                'loan_not_taken_cents' => (int) ($steps['loan_deductions']['not_taken_cents'] ?? 0),
                'cost_sharing_rate' => isset($steps['cost_sharing']['rate_percent']) ? (float) $steps['cost_sharing']['rate_percent'] : null,
                'cost_sharing_outstanding_cents' => isset($steps['cost_sharing']['outstanding_before_cents']) ? (int) $steps['cost_sharing']['outstanding_before_cents'] : null,
            ]
            : null;

        // An entry is replayed with the fixed-allowance rule of its own log
        // version, on both sides: below 1.13, or with no readable version, a
        // fixed allowance has no Pagume step (PYR-ALW-07).
        $storedVersion = $log['version'] ?? null;
        $fixedFollowsPagume = is_string($storedVersion) && version_compare($storedVersion, '1.13', '>=');
        $compute = fn (Employee $who, ?int $salary): ?array => $this->computeEntry(
            $who, $start, $end, $pagumenStrategy, $pagume, $fiscalYearStartMonth, $pensionRule, $taxBasis, $rules, $salary, $deductions, $fixedFollowsPagume,
        );
        $summary = fn (?array $a, ?string $leaving, ?int $salary): array => [
            'gross_cents' => (int) ($a['gross_cents'] ?? 0),
            'net_cents' => (int) ($a['net_cents'] ?? 0),
            'basic_cents' => (int) ($a['basic_salary_cents'] ?? 0),
            'income_tax_cents' => (int) ($a['income_tax_cents'] ?? 0),
            'employee_pension_cents' => (int) ($a['employee_pension_cents'] ?? 0),
            'salary_cents' => $salary,
            'termination_date' => $leaving,
        ];
        $stored = fn (?string $leaving): array => [
            'gross_cents' => (int) $entry->gross_cents,
            'net_cents' => (int) $entry->net_cents,
            'basic_cents' => (int) $entry->basic_salary_cents,
            'income_tax_cents' => (int) $entry->income_tax_cents,
            'employee_pension_cents' => (int) $entry->employee_pension_cents,
            'salary_cents' => null,
            'termination_date' => $leaving,
            'as_stored' => true,
        ];

        $loggedSalary = $log['inputs']['basic_salary_cents'] ?? null;
        $loggedLeaving = $log['inputs']['termination_date'] ?? null;
        $loggedLeaving = is_string($loggedLeaving) ? $loggedLeaving : null;

        $nowSalary = $this->salaryFor($employee, $start, $end)['cents'];
        $leavingNow = $employee->termination_date?->toDateString();
        $payable = $employee->hire_date !== null
            && ! $employee->hire_date->gt($end)
            && ($employee->termination_date === null || ! $employee->termination_date->lt($start));

        $nothingDue = false;
        if ($payable && $nowSalary > 0) {
            $due = $summary($compute($employee, null), $leavingNow, $nowSalary);
            if ($loggedSalary === null) {
                $paid = $stored($loggedLeaving);
            } else {
                $then = clone $employee;
                $then->termination_date = $loggedLeaving !== null ? IlluminateCarbon::parse($loggedLeaving) : null;
                $paid = $summary($compute($then, (int) $loggedSalary), $loggedLeaving, (int) $loggedSalary);
            }
        } else {
            // Nothing was owed, so everything taken from the pay is to be
            // recovered or reinstated: the net to recover leaves out the
            // loan instalment and cost sharing that were drawn from pay the
            // person was not owed, which are stated apart so finance can put
            // those balances back.
            $due = $summary(null, $leavingNow, $nowSalary);
            $paid = $stored($loggedLeaving);
            $paid['stored_net_cents'] = $paid['net_cents'];
            $paid['net_cents'] = $paid['gross_cents'] - $paid['income_tax_cents'] - $paid['employee_pension_cents'];
            $paid['loan_deductions_cents'] = isset($steps['loan_deductions']['loan_deduction_cents']) ? (int) $steps['loan_deductions']['loan_deduction_cents'] : null;
            $paid['cost_sharing_cents'] = isset($steps['cost_sharing']['cost_sharing_cents']) ? (int) $steps['cost_sharing']['cost_sharing_cents'] : null;
            $nothingDue = true;
        }
        $due['payable'] = $payable;

        return ['paid' => $paid, 'due' => $due, 'net_is_estimate' => ! $nothingDue && $deductions === null];
    }

    /**
     * Whether a person the run pays has no entry in it and would be paid a
     * salary now. Reads the run's employee ids once and the payable people in
     * chunks of 200, with history and contracts eager-loaded.
     */
    private function payableEmployeeMissing(PayrollRun $run, Carbon $start, Carbon $end): bool
    {
        $paid = array_flip(PayrollEntry::query()
            ->where('tenant_id', $run->tenant_id)
            ->where('payroll_run_id', $run->id)
            ->pluck('employee_id')
            ->all());
        $missing = false;

        $this->payableEmployees($run->tenant_id, $start, $end)
            ->with(['contracts' => fn ($q) => $q->where('salary_cents', '>', 0), 'salaryHistory'])
            ->chunkById(200, function ($employees) use ($paid, $start, $end, &$missing): bool {
                foreach ($employees as $employee) {
                    if (! isset($paid[$employee->id]) && $this->salaryFor($employee, $start, $end)['cents'] > 0) {
                        $missing = true;

                        return false;
                    }
                }

                return true;
            });

        return $missing;
    }

    /**
     * Writes one employee's entry for a run: exactly what computeEntry()
     * works out, with the run it belongs to.
     *
     * @param  array<string, mixed>  $taxBasis
     * @param  array{days: int, ethiopian_year: int|null, pagume_length: int|null}  $pagume
     */
    private function processEmployee(
        Employee $employee,
        PayrollRun $run,
        Carbon $periodStart,
        Carbon $periodEnd,
        string $pagumenStrategy,
        array $pagume,
        int $fiscalYearStartMonth,
        PensionRuleSnapshot $pensionRule,
        array $taxBasis,
        StatutoryRuleSet $rules,
    ): ?PayrollEntry {
        // The month of every Art. 85 period this person has approved days in is written once, here at the
        // latest, so the figures of this payslip are the ones every later read gives (LVR-SICK-07).
        $this->sickLeave->freeze($employee);

        $attributes = $this->computeEntry($employee, $periodStart, $periodEnd, $pagumenStrategy, $pagume, $fiscalYearStartMonth, $pensionRule, $taxBasis, $rules);

        return $attributes === null ? null : PayrollEntry::create([...$attributes, 'payroll_run_id' => $run->id]);
    }

    /**
     * One employee's pay for a period, worked out and not written: the
     * attributes of the entry a run would create, `calculation_log` included.
     * Null for someone with no salary to pay. A run writes it; a preview
     * shows it. It reads and writes nothing else: no balance moves until a
     * run is approved (PayrollBalanceService). `$salaryOverride` is for
     * counterfactual() alone: a figure to pay instead of the one in force.
     * `$deductionOverride` (loan_cents, cost_sharing_rate, cost_sharing_outstanding_cents)
     * likewise replaces today's loans and cost-sharing obligation with what
     * an entry's log says the month deducted. `$fixedFollowsPagume` is false
     * only when counterfactual() replays an entry calculated before log 1.13,
     * which paid a fixed allowance without the Pagume step (PYR-ALW-07).
     *
     * @param  array<string, mixed>  $taxBasis
     * @param  array{days: int, ethiopian_year: int|null, pagume_length: int|null}  $pagume
     * @return array<string, mixed>|null
     */
    private function computeEntry(
        Employee $employee,
        Carbon $periodStart,
        Carbon $periodEnd,
        string $pagumenStrategy,
        array $pagume,
        int $fiscalYearStartMonth,
        PensionRuleSnapshot $pensionRule,
        array $taxBasis,
        StatutoryRuleSet $rules,
        ?int $salaryOverride = null,
        ?array $deductionOverride = null,
        bool $fixedFollowsPagume = true,
    ): ?array {
        $workingDaysPerMonth = $rules->int('payroll.working_days_per_month');
        $hoursPerDay = $rules->int('payroll.hours_per_day');

        // Since 1.9: the salary in force on the period's last day pays the
        // whole period, whenever the run is calculated, so a month reprocessed
        // later pays what it paid then and a raise dated inside it is paid.
        // `salary_source` says where the figure came from and
        // `salary_changed_in_period` that a change landed inside the period,
        // which one salary per run does not split by days.
        ['cents' => $basicSalary, 'source' => $salarySource] = $salaryOverride !== null
            ? ['cents' => $salaryOverride, 'source' => ['salary_source' => 'override']]
            : $this->salaryFor($employee, $periodStart, $periodEnd);

        if ($basicSalary <= 0) {
            return null;
        }

        // Since 1.11: on a working day overtime starts at the later of the
        // shift's end and the check-in, not at the shift's end (AR-OT-01).
        // Since 1.12: unpaid leave, sick leave and lateness are each rounded
        // once from the monthly basic (PYR-ROUND-04), the lateness ceiling is
        // a third of the monthly basic and lateness never exceeds the basic
        // left (PYR-LATE-06), and net pay is never below 0 (PYR-NET-02).
        // Since 1.13: under daily_rate a fixed allowance follows the Pagume
        // rule in a period that holds Pagume days (PYR-ALW-07).
        // Since 1.14: sick leave is withheld over the month of its own period
        // (`sick_leave.groups`, one entry for each period and one for
        // probation days), not over the working days of the month, and each
        // step says which divisor it used (`month_days`).
        // Since 1.15: from the work date `attendance.day_reading` says is read
        // as a day (2027-01-01) overlapping records of one date pay overtime
        // once, on a carrier rated with the group's span, and a record read from
        // an earlier date's check-out is listed in `overlapping_records_clipped`;
        // `statutory_rules` carries the reading itself.
        $log = [
            'version' => '1.15',
            'calculated_at' => now()->toIso8601String(),
            // Since 1.4: every amount is an exact fraction rounded once, half
            // away from zero (App\Support\Cents), not a float passed to round().
            'rounding' => Cents::ROUNDING,
            // Since 1.12: which way leave and lateness were rounded, so a
            // reader can tell an entry calculated before 1.12 (it has none,
            // and rounded the daily rate first) from one calculated after.
            'deduction_rounding' => 'once_from_monthly',
            // Since 1.5: every statutory parameter applied, the organisation
            // type it was resolved for, and the row each value came from.
            // Since 1.15 `attendance.day_reading` is logged as its rows (the reading changes inside a period that
            // straddles its date), not as the value at the period's first day.
            'statutory_rules' => $this->logRules($rules),
            // Since 1.3: the loan and cost-sharing deductions below are what
            // the payslip withholds, and PayrollBalanceService draws the
            // balances down by exactly those figures when the run is approved.
            // Nothing in this method moves a balance.
            PayrollBalanceService::LOG_KEY => PayrollBalanceService::MOVE_ON_APPROVAL,
            'inputs' => [
                'employee_id' => $employee->public_id,
                'basic_salary_cents' => $basicSalary,
                ...$salarySource,
                'salary_changed_in_period' => SalaryInForce::changedWithin($employee, $periodStart, $periodEnd),
                'period_start' => $periodStart->toDateString(),
                'period_end' => $periodEnd->toDateString(),
                'hire_date' => Carbon::parse($employee->hire_date)->toDateString(),
                'termination_date' => $employee->termination_date?->toDateString(),
                'status' => $employee->status,
                'pagumen_proration_strategy' => $pagumenStrategy,
                'fiscal_year_start_month' => $fiscalYearStartMonth,
            ],
            'steps' => [],
        ];

        // Mid-period proration: an employee who joined after the period began,
        // or left before it ended, is paid only for the days of the period
        // they were employed. A termination date outside the period changes
        // nothing.
        $totalPeriodDays = (int) $periodStart->diffInDays($periodEnd) + 1;
        $hireDate = $employee->hire_date;
        $terminationDate = $employee->termination_date;
        $firstDay = $hireDate && $hireDate->gt($periodStart) ? $hireDate->copy()->startOfDay() : $periodStart->copy()->startOfDay();
        $lastDay = $this->lastPaidDay($terminationDate, $periodStart, $periodEnd);
        $hireProrationFactor = 1.0;
        $workedDays = $totalPeriodDays;
        if ($firstDay->gt($periodStart) || $lastDay->lt($periodEnd->copy()->startOfDay())) {
            $workedDays = $lastDay->lt($firstDay) ? 0 : (int) $firstDay->diffInDays($lastDay) + 1;
            // For the log only; the amount below is the exact fraction.
            $hireProrationFactor = $workedDays / $totalPeriodDays;
        }

        // Pagumen (13th month) proration. Under `daily_rate` the days of the
        // period that fall in Pagume are paid at annual/365 per day instead of
        // the full monthly salary; under `full_month` (or when the period does
        // not touch Pagume) the monthly salary applies unchanged. The hire
        // factor composes multiplicatively on top of whichever base applies,
        // so an employee hired mid-Pagume is prorated on both axes.
        $pagumeDaysInPeriod = $pagume['days'];
        $pagumenApplied = $pagumenStrategy === 'daily_rate' && $pagumeDaysInPeriod > 0;

        if ($pagumenApplied) {
            $nonPagumeDays = $totalPeriodDays - $pagumeDaysInPeriod;
            // Pagume days: annual (12 x monthly) / 365, per actual Pagume day.
            $pagumeBasic = Cents::mulDiv($basicSalary * 12, $pagumeDaysInPeriod, 365);
            // Any non-Pagume days in the same run (uncommon — Pagume normally
            // has its own boundaried run) keep the monthly basis, scaled to
            // their share of the period.
            $nonPagumeBasic = $nonPagumeDays > 0
                ? Cents::mulDiv($basicSalary, $nonPagumeDays, $totalPeriodDays)
                : 0;
            $periodBasic = $pagumeBasic + $nonPagumeBasic;
        } else {
            $periodBasic = $basicSalary;
        }

        $proratedBasic = Cents::mulDiv($periodBasic, $workedDays, $totalPeriodDays);

        $log['steps'][] = [
            'step' => 'proration',
            'proration_factor' => $hireProrationFactor,
            'original_basic_cents' => $basicSalary,
            'period_basic_cents' => $periodBasic,
            'prorated_basic_cents' => $proratedBasic,
        ];

        $log['steps'][] = [
            'step' => 'pagumen_proration',
            'strategy' => $pagumenStrategy,
            'applied' => $pagumenApplied,
            'pagume_days_in_period' => $pagumeDaysInPeriod,
            'pagume_total_days_in_year' => $pagume['pagume_length'],
            'ethiopian_year' => $pagume['ethiopian_year'],
            'period_basic_cents' => $periodBasic,
        ];

        // Unpaid leave: approved leave of non-paid types reduces earned basic by
        // the contractual daily rate (full monthly basic / working days) for each
        // unpaid working day in the period. Paid leave has no effect on pay.
        $unpaidLeaveDays = $this->gatherUnpaidLeaveDays($employee, $periodStart, $periodEnd);
        // A display figure since 1.12: no deduction reads it (PYR-ROUND-04).
        $dailyRate = Cents::mulDiv($basicSalary, 1, $workingDaysPerMonth);
        // Leave days are counted in halves and occasionally finer; thousandths
        // carry any of them exactly. One rounding, from the monthly basic.
        $unpaidLeaveDeduction = $unpaidLeaveDays > 0
            ? min(Cents::mulDiv($basicSalary, (int) round($unpaidLeaveDays * 1000), $workingDaysPerMonth * 1000), $proratedBasic)
            : 0;
        $proratedBasic -= $unpaidLeaveDeduction;

        $log['steps'][] = [
            'step' => 'unpaid_leave',
            'unpaid_leave_days' => $unpaidLeaveDays,
            'month_days' => $workingDaysPerMonth,
            'daily_rate_cents' => $dailyRate,
            'deduction_cents' => $unpaidLeaveDeduction,
            'basic_after_unpaid_leave_cents' => $proratedBasic,
        ];

        // Sick leave under Art. 85 (A-Z review E-08): within twelve months of
        // the first day of sickness, the first month is paid in full, the
        // next two at half the daily rate and the last three not at all. The
        // tier of each day is its place in that period, so a long illness
        // moves from full to half pay across payslips without anyone acting.
        $sick = $this->sickLeave->inPeriod($employee, $periodStart, $periodEnd);
        // In thousandths of a day, as for unpaid leave. A half-pay day keeps
        // `leave.sick.half_pay_ratio` of the daily rate, so withholds the rest:
        // 500 at the law's one half.
        $halfPay = $rules->list('leave.sick.half_pay_ratio');
        $halfPayWithheld = 1000 * ((int) $halfPay['denominator'] - (int) $halfPay['numerator']) / (int) $halfPay['denominator'];

        // A payslip can hold days of more than one sick period, each counted in its own month
        // (LVR-SICK-07), and days of requests tagged probation_sick, withheld in full over the
        // working days of the month (LVR-SICK-11). One fraction over the least common multiple of
        // those months keeps the one rounding (PYR-ROUND-04).
        $sickGroups = [];
        foreach ($sick['groups'] as $group) {
            $sickGroups[] = [
                ...$group,
                'probation_days' => 0,
                'thousandths' => (int) round($group['unpaid_days'] * 1000 + $group['half_pay_days'] * $halfPayWithheld),
            ];
        }
        // Probation days of a type counted in calendar days are calendar days: over 31, not over the working days.
        foreach ([['probation', $sick['probation'] - $sick['probation_calendar'], $workingDaysPerMonth], ['probation_calendar', $sick['probation_calendar'], SickLeaveTiers::CALENDAR_MONTH_DAYS]] as [$rule, $days, $month]) {
            if ($days > 0) {
                $sickGroups[] = [
                    'first_day' => null, 'month_days' => $month, 'scheduled_days_28' => null, 'floor' => $workingDaysPerMonth,
                    'rule' => $rule, 'half_pay_days' => 0.0, 'unpaid_days' => 0.0, 'probation_days' => $days,
                    'thousandths' => $days * 1000,
                ];
            }
        }
        $sickCommon = 1;
        foreach ($sickGroups as $group) {
            $sickCommon = intdiv($sickCommon * $group['month_days'], self::greatestCommonDivisor($sickCommon, $group['month_days']));
        }
        $sickNumerator = 0;
        foreach ($sickGroups as $group) {
            $sickNumerator += $group['thousandths'] * intdiv($sickCommon, $group['month_days']);
        }
        $sickMonthDays = $sickGroups[0]['month_days'] ?? $workingDaysPerMonth;
        $sickDeduction = $sickNumerator > 0
            ? min(Cents::mulDiv($basicSalary, $sickNumerator, $sickCommon * 1000), $proratedBasic)
            : 0;
        $proratedBasic -= $sickDeduction;

        $log['steps'][] = [
            'step' => 'sick_leave',
            'half_pay_days' => $sick['half'],
            'unpaid_days' => $sick['unpaid'],
            'probation_days' => $sick['probation'],
            'month_days' => $sickMonthDays,
            'daily_rate_cents' => Cents::mulDiv($basicSalary, 1, $sickMonthDays),
            'deduction_rule' => 'basic_over_period_month',
            'groups' => $sickGroups,
            'deduction_cents' => $sickDeduction,
            'basic_after_sick_leave_cents' => $proratedBasic,
        ];

        // Lateness: only what was decided. A late arrival deducts nothing until
        // a lateness correction for it is approved by someone who processes
        // payroll, and only in an organisation that switched deductions on
        // with a stated basis (Proclamation 1156/2019 Art. 59). Logged only
        // then, so an organisation that never did gets the run it always got.
        if ($this->latenessDeductionEnabled($employee->tenant_id)) {
            $lateness = $this->decidedLateness($employee, $periodStart, $periodEnd);
            $minutesPerDay = $rules->int('payroll.hours_per_day') * 60;
            $minuteRate = $basicSalary / ($workingDaysPerMonth * $minutesPerDay);
            $uncapped = Cents::mulDiv($lateness['minutes'], $basicSalary, $workingDaysPerMonth * $minutesPerDay);
            // Art. 59 limits what may be deducted from a month's wage to a third,
            // and reads as one total, not a third per kind (decided 2026-10-28,
            // docs/APPROVAL-ENGINE-DESIGN.md). Loans and cost sharing were
            // deducted before lateness existed and are left exactly as they
            // are; lateness takes only the headroom they leave. Loan instalments
            // are fixed. Cost sharing is a share of gross, not known yet, so it
            // is estimated on basic here, and the run register flags any payslip
            // whose actual total still passes the third.
            // The share is `payroll.deduction_cap_ratio`, one third in law, of
            // the monthly basic in force for the period: not prorated and not
            // after leave (PYR-LATE-06, since 1.12).
            $capRatio = $rules->list('payroll.deduction_cap_ratio');
            $third = intdiv($basicSalary * (int) $capRatio['numerator'], (int) $capRatio['denominator']);
            $otherDeductions = $deductionOverride !== null
                ? $deductionOverride['loan_cents'] + $deductionOverride['loan_not_taken_cents'] + $this->overriddenCostSharing($deductionOverride, $proratedBasic)
                : $this->loanService->calculateMonthlyDeduction($employee)
                    + $this->costSharingService->calculateDeduction(
                        $this->costSharingService->getActiveObligation($employee),
                        $proratedBasic,
                    );
            $cap = max(0, $third - $otherDeductions);
            // Never more than the basic that is left, or a late joiner's basic
            // and pension would go negative (PYR-LATE-06).
            $basicLeft = $proratedBasic;
            $latenessDeduction = min($uncapped, $cap, $basicLeft);
            $proratedBasic -= $latenessDeduction;

            $log['steps'][] = [
                'step' => 'lateness',
                'deducted_minutes' => $lateness['minutes'],
                'month_days' => $workingDaysPerMonth,
                'minute_rate_cents' => round($minuteRate, 4),
                'uncapped_cents' => $uncapped,
                'ceiling_base' => 'monthly_basic',
                'third_of_basic_cents' => $third,
                'other_deductions_cents' => $otherDeductions,
                'cap_cents' => $cap,
                'capped' => $uncapped > $cap,
                'limited_to_basic_left' => min($uncapped, $cap) > $basicLeft,
                'deduction_cents' => $latenessDeduction,
                'basic_after_lateness_cents' => $proratedBasic,
                'corrections' => $lateness['corrections'],
                // Since 1.15: the days whose decisions came to more than the day still misses (R2b).
                'capped_days' => $lateness['capped_days'],
            ];
        }

        $log['steps'][] = [
            'step' => 'absences',
            // Flagged for review, never deducted: pay is unchanged.
            'unexplained_absence_days' => $this->unexplainedAbsences($employee, $periodStart, $periodEnd),
        ];

        ['buckets' => $overtimeByType, 'by_day' => $overtimeByDay, 'skipped' => $overlappingSkipped, 'clipped' => $overlappingClipped] = $this->gatherOvertimeByType($employee, $periodStart, $periodEnd, $rules);
        $overtimeRates = $this->overtimeCalculator->ratesFor($employee->tenant_id, $periodStart);

        $overtimeAmount = 0;
        $overtimeMinutes = 0;
        $overtimeBreakdown = [];
        // The hourly rate is the contract's: proration, unpaid leave and
        // lateness change how many days are paid, not what an hour is worth
        // (Art. 68). Until 2026-11-03 this read the prorated basic, so a
        // mid-month hire's overtime was paid at a fraction of the law's rate.
        foreach ($overtimeByType as $type => $minutes) {
            $amount = $this->overtimeCalculator->calculate(
                $basicSalary,
                $workingDaysPerMonth,
                $hoursPerDay,
                $minutes,
                $type,
                $employee->tenant_id,
                $periodStart,
            );
            $overtimeAmount += $amount;
            $overtimeMinutes += $minutes;
            $overtimeBreakdown[$type] = [
                'minutes' => $minutes,
                'amount_cents' => $amount,
                'rate' => $overtimeRates[$type] ?? null,
            ];
        }

        $log['steps'][] = [
            'step' => 'overtime',
            // Since 1.6: the monthly basic the hourly rate is taken from.
            'hourly_rate_base_cents' => $basicSalary,
            'overtime_minutes' => $overtimeMinutes,
            'overtime_amount_cents' => $overtimeAmount,
            'by_type' => $overtimeBreakdown,
            // Flagged for review, never capped: every minute above is paid.
            'limits' => $this->overtimeLimits($employee, $overtimeByDay, $periodStart, $periodEnd, $rules),
            // Since 1.10: records passed over because another covers the same hours.
            'overlapping_records_skipped' => $overlappingSkipped,
            // Since 1.15: records read from an earlier work date's check-out.
            'overlapping_records_clipped' => $overlappingClipped,
        ];

        $allowanceResult = $this->allowanceService->resolve($employee, $proratedBasic, $workedDays, $totalPeriodDays, $pagumeDaysInPeriod, $pagumenApplied && $fixedFollowsPagume);
        $allowances = $allowanceResult['items'];
        $totalAllowances = $allowanceResult['total_cents'];
        $nonTaxableAllowances = $allowanceResult['non_taxable_cents'];

        $log['steps'][] = [
            'step' => 'allowances',
            // Since 1.13: the Pagume days a fixed allowance followed, and
            // whether it did (PYR-ALW-07). An entry before 1.13 has neither
            // and paid a fixed allowance without the Pagume step.
            'pagume_days' => $pagumeDaysInPeriod,
            'fixed_follow_pagume' => $pagumenApplied && $fixedFollowsPagume,
            'items' => $allowances,
            'total_allowances_cents' => $totalAllowances,
            'taxable_allowances_cents' => $allowanceResult['taxable_cents'],
            'non_taxable_allowances_cents' => $nonTaxableAllowances,
        ];

        $grossSalary = $proratedBasic + $overtimeAmount + $totalAllowances;

        $log['steps'][] = [
            'step' => 'gross',
            'prorated_basic_cents' => $proratedBasic,
            'overtime_cents' => $overtimeAmount,
            'allowances_cents' => $totalAllowances,
            'gross_cents' => $grossSalary,
        ];

        // Taxable income excludes non-taxable allowances (spec S23 step 8).
        $taxableAmount = $grossSalary - $nonTaxableAllowances;
        // The period start, not the run date. Payroll is re-runnable — `void()`
        // reprocesses a past period — and since Proclamation 1395/2025 there are
        // two tax ladders in force at different times. Resolving against "now"
        // would retax a June-2025 period at July-2025 rates and silently produce
        // a different payslip from the one the employee was actually paid on.
        $incomeTax = $this->taxCalculator->calculate($taxableAmount, $employee->tenant_id, $periodStart);

        $log['steps'][] = [
            'step' => 'income_tax',
            'gross_cents' => $grossSalary,
            'non_taxable_allowances_cents' => $nonTaxableAllowances,
            'taxable_amount_cents' => $taxableAmount,
            'income_tax_cents' => $incomeTax,
            'rule' => $taxBasis,
        ];

        $pension = $this->pensionCalculator->apply($pensionRule, $employee, $proratedBasic, $totalAllowances, $periodEnd, $rules->list('pension.applies_to'));

        $log['steps'][] = [
            'step' => 'pension',
            // Kept under its old name: readers before 2026-10-14 used it.
            'pensionable_basic_cents' => $proratedBasic,
            'pensionable_cents' => $pension['pensionable_cents'],
            'contributory_cents' => $pension['contributory_cents'],
            'employee_rate' => $pensionRule->employeeRate,
            'employer_rate' => $pensionRule->employerRate,
            'exempt' => $pension['exempt'],
            'exempt_reason' => $pension['exempt_reason'],
            'employee_pension_cents' => $pension['employee_cents'],
            'employer_pension_cents' => $pension['employer_cents'],
            'rule' => $pensionRule->toLog(),
        ];

        // Net pay is never below 0 (PYR-NET-02, since 1.12). Tax and employee
        // pension are never reduced; cost sharing, then loans, take only what
        // is left, and loans give way first. What is not taken stays on the
        // balance: the instalment is not changed and nothing is caught up. The
        // amount taken is the figure approval repays and a void restores.
        $netRoom = max(0, $grossSalary - $incomeTax - $pension['employee_cents']);

        // Cost sharing is a percentage of prorated gross, so it is computed after
        // gross is final and recorded before the net roll-up. The log carries the
        // rate and both balances, not just the amount: convention #11 requires the
        // trace to explain *why* a figure is what it is, and a bare deduction
        // cannot be re-derived once the row's balance has moved on.
        $costSharing = $deductionOverride !== null ? null : $this->costSharingService->getActiveObligation($employee);
        $costSharingDue = $deductionOverride !== null
            ? $this->overriddenCostSharing($deductionOverride, $grossSalary)
            : $this->costSharingService->calculateDeduction($costSharing, $grossSalary);
        $costSharingDeduction = min($costSharingDue, $netRoom);
        $costSharingOutstandingBefore = $deductionOverride !== null
            ? $deductionOverride['cost_sharing_outstanding_cents']
            : $costSharing?->outstanding_cents;
        $loanRoom = $netRoom - $costSharingDeduction;

        // Each loan is charged its instalment or what it still owes, whichever
        // is less, and itemised so approval can draw each balance down by
        // exactly what this payslip withheld. When the room runs out the
        // newest loan is cut first (by start date, then id): the room is given
        // out oldest first.
        $loanDeduction = 0;
        $loanLines = [];
        $loanDue = [];
        foreach ($deductionOverride !== null ? [] : $this->loanService->getActiveLoans($employee) as $loan) {
            $due = $this->loanService->deductionFor($loan);
            if ($due > 0) {
                $loanDue[] = ['loan' => $loan, 'due' => $due];
            }
        }
        $oldestFirst = $loanDue;
        usort($oldestFirst, static fn (array $a, array $b): int => self::loanOrderKey($a['loan']) <=> self::loanOrderKey($b['loan']));
        $loanLeft = $loanRoom;
        $taken = [];
        foreach ($oldestFirst as $entry) {
            $taken[$entry['loan']->id] = min($entry['due'], $loanLeft);
            $loanLeft -= $taken[$entry['loan']->id];
        }
        $loanNotTaken = 0;
        foreach ($loanDue as $entry) {
            $loan = $entry['loan'];
            $deduction = $taken[$loan->id];
            $loanDeduction += $deduction;
            $loanNotTaken += $entry['due'] - $deduction;
            $loanLines[] = [
                'loan_id' => $loan->public_id,
                'monthly_deduction_cents' => $loan->monthly_deduction_cents,
                'remaining_before_cents' => $loan->remaining_cents,
                'due_cents' => $entry['due'],
                'deduction_cents' => $deduction,
                'not_taken_cents' => $entry['due'] - $deduction,
                'remaining_after_cents' => $loan->remaining_cents - $deduction,
            ];
        }

        if ($deductionOverride !== null) {
            $loanDeduction = min($deductionOverride['loan_cents'], $loanRoom);
            $loanNotTaken = $deductionOverride['loan_cents'] - $loanDeduction;
        }

        $log['steps'][] = [
            'step' => 'loan_deductions',
            'loan_deduction_cents' => $loanDeduction,
            'not_taken_cents' => $loanNotTaken,
            'not_taken_reason' => $loanNotTaken > 0 ? self::NOT_TAKEN_NET_FLOOR : null,
            'loans' => $loanLines,
        ];

        $log['steps'][] = [
            'step' => 'cost_sharing',
            'obligation_id' => $costSharing?->public_id,
            'gross_cents' => $grossSalary,
            'rate_percent' => $costSharing?->deduction_rate_percent,
            'due_cents' => $costSharingDue,
            'cost_sharing_cents' => $costSharingDeduction,
            'not_taken_cents' => $costSharingDue - $costSharingDeduction,
            'not_taken_reason' => $costSharingDue > $costSharingDeduction ? self::NOT_TAKEN_NET_FLOOR : null,
            'outstanding_before_cents' => $costSharingOutstandingBefore,
            // What approving this run leaves owing; the row itself moves only then.
            'outstanding_after_cents' => $costSharingOutstandingBefore !== null
                ? $costSharingOutstandingBefore - $costSharingDeduction
                : null,
        ];

        $totalDeductions = $incomeTax + $pension['employee_cents'] + $loanDeduction + $costSharingDeduction;
        $netSalary = $grossSalary - $totalDeductions;

        $log['steps'][] = [
            'step' => 'net_calculation',
            'gross_cents' => $grossSalary,
            'total_deductions_cents' => $totalDeductions,
            'not_taken_cents' => $loanNotTaken + ($costSharingDue - $costSharingDeduction),
            'net_cents' => $netSalary,
        ];

        $log['outputs'] = [
            'gross_cents' => $grossSalary,
            'income_tax_cents' => $incomeTax,
            'employee_pension_cents' => $pension['employee_cents'],
            'employer_pension_cents' => $pension['employer_cents'],
            'loan_deduction_cents' => $loanDeduction,
            'cost_sharing_cents' => $costSharingDeduction,
            'net_cents' => $netSalary,
        ];

        $deductions = [];
        if ($loanDeduction > 0) {
            $deductions[] = ['type' => 'loan', 'amount_cents' => $loanDeduction];
        }
        if ($costSharingDeduction > 0) {
            $deductions[] = ['type' => 'cost_sharing', 'amount_cents' => $costSharingDeduction];
        }

        return [
            'tenant_id' => $employee->tenant_id,
            'employee_id' => $employee->id,
            'basic_salary_cents' => $proratedBasic,
            'allowances' => $allowances,
            'deductions' => $deductions,
            'gross_cents' => $grossSalary,
            'income_tax_cents' => $incomeTax,
            'employee_pension_cents' => $pension['employee_cents'],
            'employer_pension_cents' => $pension['employer_cents'],
            // The generic "everything that isn't tax or pension" bucket: the
            // accounting export sums it into a single journal line and the
            // payslip prints it, so cost sharing has to land here or net stops
            // reconciling against gross − tax − pension − other.
            'other_deductions_cents' => $loanDeduction + $costSharingDeduction,
            'net_cents' => $netSalary,
            'calculation_log' => $log,
        ];
    }

    /**
     * Working days of approved, unpaid-type leave that fall within the pay
     * period. When a request lies entirely inside the period its stored `days`
     * (half-day aware) is used; a request spanning the period boundary is
     * clipped and recounted against holidays/weekends.
     */
    public function gatherUnpaidLeaveDays(Employee $employee, Carbon $periodStart, Carbon $periodEnd): float
    {
        $requests = LeaveRequest::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $employee->tenant_id)
            ->where('employee_id', $employee->id)
            ->where('status', LeaveStatus::APPROVED)
            ->whereDate('start_date', '<=', $periodEnd->format('Y-m-d'))
            ->whereDate('end_date', '>=', $periodStart->format('Y-m-d'))
            ->with(['leaveType' => fn ($q) => $q->withoutGlobalScope('tenant')])
            ->get();

        $days = 0.0;

        foreach ($requests as $request) {
            // Only unpaid leave reduces pay; skip paid leave and orphaned rows.
            // Art. 85 sick leave has its own step, whatever its paid flag.
            $leaveType = $request->leaveType;
            if (! $leaveType instanceof LeaveType || $leaveType->is_paid || $leaveType->follows_art85) {
                continue;
            }

            $start = Carbon::parse($request->start_date);
            $end = Carbon::parse($request->end_date);
            $clipStart = $start->lt($periodStart) ? $periodStart->copy() : $start;
            $clipEnd = $end->gt($periodEnd) ? $periodEnd->copy() : $end;

            if ($clipStart->equalTo($start) && $clipEnd->equalTo($end)) {
                $days += (float) $request->days;
            } else {
                $days += $this->leaveDayCalculator->calculateDays(
                    $clipStart, $clipEnd, $employee->tenant_id, $employee->branch_id, $employee,
                );
            }
        }

        return $days;
    }

    /**
     * The period's workdays on which this person was expected at work and
     * has no attendance: not approved leave, not a holiday, not a rest day,
     * inside their employment (ExpectedDays). Flagged on the run before
     * approval and never deducted. A day the system cannot explain may be
     * leave nobody recorded, a punch a device missed, or work away from site,
     * and docking pay for it is a decision for a person, not a count.
     *
     * Only days inside AbsenceWindow count (AR-ABS-10, AR-ABS-11): days
     * already over, in an organisation that recorded attendance in the period
     * (a record not voided and holding a punch), and not before the
     * organisation's attendance start date. One voided test punch is not
     * attendance, so it no longer makes everyone absent.
     *
     * @return list<string> Y-m-d
     */
    public function unexplainedAbsences(Employee $employee, Carbon $periodStart, Carbon $periodEnd): array
    {
        $window = app(AbsenceWindow::class)->for($employee->tenant_id, $periodStart, $periodEnd);

        if ($window === null) {
            return [];
        }

        [$first, $last] = $window;

        $attended = AttendanceRecord::query()
            ->where('tenant_id', $employee->tenant_id)
            ->where('employee_id', $employee->id)
            ->whereDate('date', '>=', $first)
            ->whereDate('date', '<=', $last)
            ->attended()
            ->pluck('date')
            ->mapWithKeys(fn ($date): array => [Carbon::parse($date)->format('Y-m-d') => true])
            ->all();

        $absent = [];
        foreach ($this->expectedDays->forEmployee($employee, Carbon::parse($first), Carbon::parse($last)) as $day => $kind) {
            if ($kind === ExpectedDay::WORKDAY && ! isset($attended[$day])) {
                $absent[] = $day;
            }
        }

        return $absent;
    }

    /**
     * unexplainedAbsences() for many employees of one organisation at once,
     * by the same rule and AbsenceWindow (AR-ABS-10, AR-ABS-11). Each day is asked
     * of ExpectedDays::onDate for everyone together, so the cost grows with
     * the period's days rather than its people: attendance reconciliation
     * reads a whole organisation inside one request. A run still asks per
     * employee, as it always has.
     *
     * @param  Collection<int, Employee>  $employees  all of one tenant
     * @return array<int, list<string>> employee id => Y-m-d
     */
    public function unexplainedAbsencesFor(Collection $employees, Carbon $periodStart, Carbon $periodEnd): array
    {
        $first = $employees->first();

        if ($first === null) {
            return [];
        }

        $tenantId = $first->tenant_id;
        $window = app(AbsenceWindow::class)->for($tenantId, $periodStart, $periodEnd);

        if ($window === null) {
            return [];
        }

        [$from, $last] = $window;

        $attended = [];
        AttendanceRecord::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('employee_id', $employees->pluck('id')->all())
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $last)
            ->attended()
            ->get(['employee_id', 'date'])
            ->each(function (AttendanceRecord $record) use (&$attended): void {
                $attended[$record->employee_id][Carbon::parse($record->date)->format('Y-m-d')] = true;
            });

        $absent = [];
        for ($day = Carbon::parse($from); $day->format('Y-m-d') <= $last; $day->addDay()) {
            $key = $day->format('Y-m-d');
            foreach ($this->expectedDays->onDate($employees, $day) as $employeeId => $kind) {
                if ($kind === ExpectedDay::WORKDAY && ! isset($attended[$employeeId][$key])) {
                    $absent[$employeeId][] = $key;
                }
            }
        }

        return $absent;
    }

    /**
     * Sum the period's overtime minutes for an employee, split by rate type
     * (normal / night / rest_day / holiday / holiday_night). Holidays are
     * pre-fetched once for the period so classification is a memory lookup per
     * record. A weekly rest day is a day the record's shift does not work; with
     * no shift it is Sunday, Art. 69's default.
     *
     * Also each day's limited overtime (the `overtime.limited_types` parameter), over whole
     * Monday-to-Sunday weeks: a week that starts in the previous period or
     * ends in the next is read whole, or twelve hours split across two runs
     * would never be flagged. Only the period's own days are paid.
     *
     * Records whose punches overlap another record's pay once: the longest of
     * the group, the lowest id on a tie (OverlappingAttendance). `skipped` lists
     * the ones passed over on the period's own days. Overtime is never held back
     * for being unapproved or over a limit; this only stops one shift paying twice.
     *
     * @return array{buckets: array{normal: int, night: int, rest_day: int, holiday: int, holiday_night: int}, by_day: array<string, int>, by_day_type: array<string, array<string, int>>, skipped: list<array{record: string, kept: string, date: string}>, clipped: list<array{record: string, kept: string, date: string}>}
     */
    public function gatherOvertimeByType(Employee $employee, Carbon $periodStart, Carbon $periodEnd, StatutoryRuleSet $rules): array
    {
        $windowStart = $periodStart->copy()->startOfWeek(Carbon::MONDAY);
        $windowEnd = $periodEnd->copy()->endOfWeek(Carbon::SUNDAY);

        $holidayDates = $this->holidayService->getHolidayDates(
            $employee->tenant_id,
            $windowStart,
            $windowEnd,
            $employee->branch_id,
        );

        // A voided record is the loser of a merged duplicate: ConflictResolver
        // sets its status and leaves its punches in place, so without the
        // status predicate one shift's overtime was paid twice.
        $records = AttendanceRecord::query()
            ->withoutGlobalScope('tenant')
            ->where('employee_id', $employee->id)
            // One work date before the first week: a record that runs into the first Monday is read from (F7).
            ->whereDate('date', '>=', $windowStart->copy()->subDay()->format('Y-m-d'))
            ->whereDate('date', '<=', $windowEnd->format('Y-m-d'))
            ->whereNotNull('check_in')
            ->whereNotNull('check_out')
            ->where('status', '!=', AttendanceStatus::VOIDED)
            ->with('shift')
            ->get();

        // A rotation decides its own rest days: it can put a Monday-Friday
        // shift on a Saturday, and its rest day matches no shift at all.
        // Asked once for the period, not per record.
        $rotationRestDays = $this->shiftMatcher->rotationRestDays($employee, $windowStart, $windowEnd);

        // A record with no shift rests on the organisation's own week, not on
        // Sunday: a Saturday at a Monday-Friday organisation was paid as a
        // normal day, and a Sunday at a six-day one as a rest day.
        $workingWeek = WorkingWeek::of(app(CurrentTenant::class)->tenantFor($employee->tenant_id));

        return $this->periodOvertime->tally(
            $records,
            $holidayDates,
            $rotationRestDays,
            $workingWeek,
            $periodStart,
            $periodEnd,
            $rules,
        );
    }

    /**
     * The statutory rules as the calculation log carries them. `attendance.day_reading` changes at a date
     * that can fall inside the period, so it is logged as its two rows, not as the value at the period's
     * first day; with no row on file it is left out.
     *
     * @return array{organization_type: string|null, sector: string|null, rules: array<string, mixed>}
     */
    private function logRules(StatutoryRuleSet $rules): array
    {
        $log = $rules->toLog();
        unset($log['rules'][DayReading::CODE]);

        $from = app(DayReading::class)->from();
        if ($from !== null) {
            $entry = $this->statutoryRules->platform(Carbon::parse($from))->describe(DayReading::CODE);
            $log['rules'][DayReading::CODE] = [
                ...($entry ?? []),
                'value' => ['per_record_until' => Carbon::parse($from)->subDay()->format('Y-m-d'), 'day_from' => $from],
            ];
            ksort($log['rules']);
        }

        return $log;
    }

    /**
     * The days and weeks whose overtime passed a limit: the organisation's
     * own daily limit and the legal daily one on the period's days, and the
     * legal weekly one on every week that touches the period, counted whole.
     * With the organisation requiring overtime to be approved in advance,
     * also the days whose overtime went past what was approved for them (no
     * approved request counts as nothing approved).
     *
     * @param  array<string, int>  $byDay  limited overtime minutes by date, whole weeks
     * @return array{daily_limit_minutes: int, days_over_daily_limit: list<string>, legal_daily_limit_minutes: int, days_over_legal_daily_limit: list<string>, legal_weekly_limit_minutes: int, weeks_over_legal_weekly_limit: list<array{week_start: string, minutes: int}>, requires_approval: bool, days_over_approved: list<array{date: string, worked_minutes: int, approved_minutes: int}>}
     */
    public function overtimeLimits(Employee $employee, array $byDay, Carbon $periodStart, Carbon $periodEnd, StatutoryRuleSet $rules): array
    {
        $legalDaily = $rules->int('overtime.legal_daily_minutes');
        $legalWeekly = $rules->int('overtime.legal_weekly_minutes');
        $tenantId = $employee->tenant_id;
        $dailyLimit = $this->dailyOvertimeLimit($tenantId);
        $requiresApproval = $this->overtimeRequiresApproval($tenantId);
        $approved = $requiresApproval ? $this->approvedOvertimeByDay($employee, $periodStart, $periodEnd) : [];
        $overApproved = [];
        $firstPaid = $periodStart->format('Y-m-d');
        $lastPaid = $periodEnd->format('Y-m-d');

        $overOwn = [];
        $overLegal = [];
        $weeks = [];
        foreach ($byDay as $day => $minutes) {
            if ($day >= $firstPaid && $day <= $lastPaid) {
                if ($dailyLimit > 0 && $minutes > $dailyLimit) {
                    $overOwn[] = $day;
                }
                if ($minutes > $legalDaily) {
                    $overLegal[] = $day;
                }
                if ($requiresApproval && $minutes > ($approved[$day] ?? 0)) {
                    $overApproved[] = ['date' => $day, 'worked_minutes' => $minutes, 'approved_minutes' => $approved[$day] ?? 0];
                }
            }

            $weekStart = Carbon::parse($day)->startOfWeek(Carbon::MONDAY)->format('Y-m-d');
            $weeks[$weekStart] = ($weeks[$weekStart] ?? 0) + $minutes;
        }

        $weeksOver = [];
        foreach ($weeks as $weekStart => $minutes) {
            if ($minutes > $legalWeekly) {
                $weeksOver[] = ['week_start' => $weekStart, 'minutes' => $minutes];
            }
        }

        return [
            'daily_limit_minutes' => $dailyLimit,
            'days_over_daily_limit' => $overOwn,
            'legal_daily_limit_minutes' => $legalDaily,
            'days_over_legal_daily_limit' => $overLegal,
            'legal_weekly_limit_minutes' => $legalWeekly,
            'weeks_over_legal_weekly_limit' => $weeksOver,
            'requires_approval' => $requiresApproval,
            'days_over_approved' => $overApproved,
        ];
    }

    /**
     * Minutes of overtime approved in advance for each of the period's days.
     *
     * @return array<string, int>
     */
    private function approvedOvertimeByDay(Employee $employee, Carbon $periodStart, Carbon $periodEnd): array
    {
        $byDay = [];

        $requests = OvertimeRequest::query()
            ->where('tenant_id', $employee->tenant_id)
            ->where('employee_id', $employee->id)
            ->where('status', OvertimeRequestStatus::APPROVED)
            ->whereDate('date', '>=', $periodStart->format('Y-m-d'))
            ->whereDate('date', '<=', $periodEnd->format('Y-m-d'))
            ->get(['date', 'planned_minutes']);

        foreach ($requests as $request) {
            $day = $request->date->format('Y-m-d');
            $byDay[$day] = ($byDay[$day] ?? 0) + $request->planned_minutes;
        }

        return $byDay;
    }

    /**
     * The late or early minutes approved for deduction on the period's
     * records (an approved lateness correction writes them on the record),
     * and the corrections that decided them.
     *
     * @return array{minutes: int, corrections: list<string>, capped_days: list<array{date: string, decided: int, missed: int, deducted: int}>}
     */
    private function decidedLateness(Employee $employee, Carbon $periodStart, Carbon $periodEnd): array
    {
        $records = AttendanceRecord::query()
            ->where('tenant_id', $employee->tenant_id)
            ->where('employee_id', $employee->id)
            ->whereDate('date', '>=', $periodStart->format('Y-m-d'))
            ->whereDate('date', '<=', $periodEnd->format('Y-m-d'))
            ->where('status', '!=', AttendanceStatus::VOIDED)
            ->whereNotNull('metadata->pay_deduct_minutes')
            ->get(['id', 'tenant_id', 'employee_id', 'date', 'metadata']);

        // From the work date read as a day, at most the day's missed minutes (R2b).
        return app(DecidedLateness::class)->of($records);
    }

    /**
     * The sum behind decidedLateness(), for records already read with that
     * method's predicate (not voided, `metadata->pay_deduct_minutes` present).
     * The monthly timesheet reads the whole organisation in one query and sums
     * each person's with this, so it shows the minutes payroll will deduct.
     *
     * @param  Collection<int, AttendanceRecord>  $records
     * @return array{minutes: int, corrections: list<string>}
     */
    public static function decidedLatenessOf(Collection $records): array
    {
        $minutes = 0;
        $corrections = [];
        foreach ($records as $record) {
            $minutes += (int) ($record->metadata['pay_deduct_minutes'] ?? 0);
            if (is_string($record->metadata['lateness_correction_id'] ?? null)) {
                $corrections[] = $record->metadata['lateness_correction_id'];
            }
        }

        return ['minutes' => $minutes, 'corrections' => $corrections];
    }

    /** Whether the organisation switched lateness deductions on. Read once per run. */
    private function latenessDeductionEnabled(int $tenantId): bool
    {
        return $this->latenessDeductions[$tenantId] ??= (bool) AttendanceSetting::query()
            ->where('tenant_id', $tenantId)
            ->value('lateness_deduction_enabled');
    }

    /** Whether the organisation asks for overtime to be approved before it is worked. Read once per run. */
    private function overtimeRequiresApproval(int $tenantId): bool
    {
        return $this->overtimeApprovalRequired[$tenantId] ??= (bool) AttendanceSetting::query()
            ->where('tenant_id', $tenantId)
            ->value('overtime_requires_approval');
    }

    /**
     * The organisation's own daily overtime limit (Attendance rules), or the
     * default when it has never saved its rules. Read once per run.
     */
    private function dailyOvertimeLimit(int $tenantId): int
    {
        return $this->dailyOvertimeLimits[$tenantId] ??= (int) (
            AttendanceSetting::query()->where('tenant_id', $tenantId)->value('ot_daily_cap_minutes')
            ?? AttendanceSetting::defaults()['ot_daily_cap_minutes']
        );
    }
}
