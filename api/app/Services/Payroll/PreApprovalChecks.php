<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Enums\AttendanceStatus;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\EmployeeBankDetail;
use App\Models\PayrollEntry;
use App\Models\PayrollRun;
use App\Models\Tenant;
use App\Services\Auth\ImpersonationToken;
use App\Services\Calendar\EthiopianCalendar;
use App\Support\PayChangeThresholds;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * What an approver should look at before releasing a run, found by rule
 * (2026-11-22). Lists beside the register's others (RunRegisterService):
 *
 * - `pay_changes`: net pay that moved by the organisation's threshold since
 *   the person's entry in the last released run (PayChangeThresholds), with
 *   the parts of pay that moved most, so the reason is on the screen.
 * - `shared_bank_accounts`: two or more people of the run paid into one
 *   account, by the account's keyed hash (EmployeeBankDetail).
 * - `missing_tin`: people paid with no TIN on record.
 * - `no_attendance`: people paid who were expected at work and have no
 *   attendance at all in the period, where the organisation records
 *   attendance.
 * - `deductions_not_taken`: people whose loan instalment or cost sharing was
 *   not taken in full because net pay would have fallen below 0 (PYR-NET-02),
 *   with the amounts left on the balances.
 *
 * - `pagume_gap`: days of a Pagume next to this run's period, or partly in
 *   it, that no live run of the organisation covers (PYR-PAG-06).
 *
 * None of them blocks approval or changes pay; the approver decides each.
 * Every query states `tenant_id`, and none bypasses the tenant scope.
 */
final class PreApprovalChecks
{
    /**
     * The parts of a payslip whose change explains a change in net pay.
     * Basic is before lateness, which is its own part.
     */
    public const PARTS = [
        'basic_cents', 'overtime_cents', 'allowances_cents', 'lateness_cents',
        'income_tax_cents', 'employee_pension_cents', 'loan_cents', 'cost_sharing_cents',
    ];

    /** How many parts are named for one change. */
    private const REASONS = 3;

    /**
     * @param  bool  $enabled  false gives every list empty and reads nothing: the approval itself, the CSV and the statutory schedules need none of it
     */
    public function __construct(
        private readonly RunRegisterService $register,
        private readonly bool $enabled = true,
    ) {}

    /**
     * @param  Collection<int, PayrollEntry>  $entries
     * @param  list<array<string, mixed>>  $rows
     * @return array{count: int, previous_period: string|null, first_payslip: int, percent: int, min_cents: int, employees: list<array{employee_public_id: string|null, employee_name: string, previous_net_cents: int, net_cents: int, change_cents: int, change_percent: float|null, reasons: list<array{part: string, change_cents: int}>}>}
     */
    public function payChanges(PayrollRun $run, Collection $entries, array $rows): array
    {
        $thresholds = $this->enabled
            ? PayChangeThresholds::forTenant(Tenant::query()->find($run->tenant_id))
            : PayChangeThresholds::forTenant(null);
        $employees = [];
        $firstPayslip = 0;
        $previous = $this->enabled ? $this->previousRun($run) : null;

        if ($previous !== null) {
            /** @var array<int, array<string, mixed>> $before */
            $before = [];
            $previousEntries = PayrollEntry::query()
                ->where('tenant_id', $run->tenant_id)
                ->where('payroll_run_id', $previous->id)
                ->with('employee')
                ->orderBy('id')
                ->get();
            foreach ($previousEntries as $entry) {
                $before[(int) $entry->employee_id] ??= $this->register->row($entry);
            }

            foreach ($entries->values() as $index => $entry) {
                $now = $rows[$index] ?? null;
                $then = $before[(int) $entry->employee_id] ?? null;
                if ($now === null) {
                    continue;
                }
                if ($then === null) {
                    $firstPayslip++;

                    continue;
                }

                $was = (int) $then['net_cents'];
                $is = (int) $now['net_cents'];
                if ($thresholds->flags($was, $is)) {
                    $employees[] = [
                        'employee_public_id' => is_string($now['employee_public_id'] ?? null) ? $now['employee_public_id'] : null,
                        'employee_name' => (string) ($now['employee_name'] ?? ''),
                        'previous_net_cents' => $was,
                        'net_cents' => $is,
                        'change_cents' => $is - $was,
                        'change_percent' => $was === 0 ? null : round(($is - $was) * 100 / abs($was), 1),
                        'reasons' => self::reasons($then, $now),
                    ];
                }
            }
        }

        return [
            'count' => count($employees),
            'previous_period' => $previous?->period_label,
            'first_payslip' => $firstPayslip,
            'percent' => $thresholds->percent,
            'min_cents' => $thresholds->minCents,
            'employees' => $employees,
        ];
    }

    /**
     * The run released last before this one began: approved or paid, never
     * voided (a voided run is neither). Null for an organisation's first.
     */
    private function previousRun(PayrollRun $run): ?PayrollRun
    {
        if ($run->period_start === null) {
            return null;
        }

        return PayrollRun::query()
            ->where('tenant_id', $run->tenant_id)
            ->whereKeyNot($run->id)
            ->whereIn('status', PayrollRun::RELEASED_STATUSES)
            ->whereDate('period_end', '<', $run->period_start->format('Y-m-d'))
            ->orderByDesc('period_end')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * The register row of each person the run pays something, by employee id.
     *
     * @param  Collection<int, PayrollEntry>  $entries
     * @param  list<array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private static function paid(Collection $entries, array $rows): array
    {
        $paid = [];
        foreach ($entries->values() as $index => $entry) {
            if ((int) $entry->net_cents > 0) {
                $paid[(int) $entry->employee_id] = $rows[$index] ?? [];
            }
        }

        return $paid;
    }

    /**
     * The parts that moved most between two of a person's payslips, largest
     * first. Basic is compared before lateness, which is compared on its own.
     *
     * @param  array<string, mixed>  $then
     * @param  array<string, mixed>  $now
     * @return list<array{part: string, change_cents: int}>
     */
    public static function reasons(array $then, array $now): array
    {
        $moved = [];
        foreach (self::PARTS as $part) {
            $was = (int) ($then[$part] ?? 0);
            $is = (int) ($now[$part] ?? 0);
            if ($part === 'basic_cents') {
                $was += (int) ($then['lateness_cents'] ?? 0);
                $is += (int) ($now['lateness_cents'] ?? 0);
            }

            if ($is !== $was) {
                $moved[] = ['part' => $part, 'change_cents' => $is - $was];
            }
        }

        usort($moved, fn (array $a, array $b): int => abs($b['change_cents']) <=> abs($a['change_cents']));

        return array_slice($moved, 0, self::REASONS);
    }

    /**
     * People of the run, paid, whose pay goes to one account. The account is
     * the one the bank file pays (the primary, else the first saved), read by
     * its hash only: no number is decrypted or shown. `pending_hashes` counts
     * those people's accounts saved before the hash existed and not yet
     * filled (BackfillBankAccountHashesJob), which this cannot compare yet.
     *
     * Not in a support session: who is paid where is the organisation's, and
     * an operator reads no bank details (ImpersonationRestricted). The list
     * is empty then and `support_session` says why.
     *
     * @param  Collection<int, PayrollEntry>  $entries
     * @param  list<array<string, mixed>>  $rows
     * @return array{count: int, pending_hashes: int, support_session: bool, groups: list<array{banks: list<string>, employees: list<array{employee_public_id: string|null, employee_name: string}>}>}
     */
    public function sharedBankAccounts(PayrollRun $run, Collection $entries, array $rows): array
    {
        $supportSession = ImpersonationToken::sessionActive();
        $paid = $this->enabled && ! $supportSession ? self::paid($entries, $rows) : [];
        $details = $paid === [] ? collect() : EmployeeBankDetail::query()
            ->where('tenant_id', $run->tenant_id)
            ->whereIn('employee_id', array_keys($paid))
            ->orderBy('id')
            ->get(['id', 'employee_id', 'bank_name', 'is_primary', 'account_number_hash'])
            ->groupBy('employee_id');

        $pending = 0;
        /** @var array<string, list<array{employee_id: int, bank: string}>> $byHash */
        $byHash = [];
        foreach ($details as $employeeId => $accounts) {
            /** @var EmployeeBankDetail $account */
            $account = $accounts->firstWhere('is_primary', true) ?? $accounts->first();
            $hash = $account->account_number_hash;
            if ($hash === null) {
                $pending++;

                continue;
            }
            if ($hash === '') {
                continue;
            }

            $byHash[$hash][] = ['employee_id' => (int) $employeeId, 'bank' => (string) $account->bank_name];
        }

        $groups = [];
        foreach ($byHash as $holders) {
            if (count($holders) < 2) {
                continue;
            }

            $groups[] = [
                'banks' => array_values(array_unique(array_filter(array_column($holders, 'bank'), fn (string $bank): bool => $bank !== ''))),
                'employees' => array_map(fn (array $holder): array => [
                    'employee_public_id' => is_string($paid[$holder['employee_id']]['employee_public_id'] ?? null) ? $paid[$holder['employee_id']]['employee_public_id'] : null,
                    'employee_name' => (string) ($paid[$holder['employee_id']]['employee_name'] ?? ''),
                ], $holders),
            ];
        }

        return ['count' => count($groups), 'pending_hashes' => $pending, 'support_session' => $supportSession, 'groups' => $groups];
    }

    /**
     * People paid in the run with no TIN on record. The TIN is encrypted; only
     * whether one is stored is read.
     *
     * @param  Collection<int, PayrollEntry>  $entries
     * @return array{count: int, employees: list<array{employee_public_id: string|null, employee_name: string}>}
     */
    public function missingTin(Collection $entries): array
    {
        $employees = [];
        foreach ($this->enabled ? $entries : [] as $entry) {
            /** @var Employee|null $employee */
            $employee = $entry->getRelation('employee');
            if ($employee === null || (int) $entry->net_cents <= 0) {
                continue;
            }

            $tin = $employee->getRawOriginal('tin');
            if ($tin === null || $tin === '') {
                $employees[] = ['employee_public_id' => $employee->public_id, 'employee_name' => (string) $employee->name];
            }
        }

        return ['count' => count($employees), 'employees' => $employees];
    }

    /**
     * People whose loan instalment or cost sharing was not taken in full,
     * because net pay would have fallen below 0 (PYR-NET-02). Read from each
     * entry's calculation log (log 1.12 and later; an older entry has none):
     * what was not taken stays on the loan or obligation. A warning for the
     * approver, never a block.
     *
     * @param  Collection<int, PayrollEntry>  $entries
     * @return array{count: int, total_cents: int, employees: list<array{employee_public_id: string|null, employee_name: string, loan_cents: int, cost_sharing_cents: int, not_taken_cents: int}>}
     */
    public function deductionsNotTaken(Collection $entries): array
    {
        $employees = [];
        $total = 0;
        foreach ($this->enabled ? $entries : [] as $entry) {
            $log = $entry->getAttribute('calculation_log');
            $loan = 0;
            $costSharing = 0;
            foreach (is_array($log) && is_array($log['steps'] ?? null) ? $log['steps'] : [] as $step) {
                if (! is_array($step)) {
                    continue;
                }
                if (($step['step'] ?? null) === 'loan_deductions') {
                    $loan = (int) ($step['not_taken_cents'] ?? 0);
                } elseif (($step['step'] ?? null) === 'cost_sharing') {
                    $costSharing = (int) ($step['not_taken_cents'] ?? 0);
                }
            }
            if ($loan + $costSharing <= 0) {
                continue;
            }

            /** @var Employee|null $employee */
            $employee = $entry->getRelation('employee');
            $notTaken = (int) ($loan + $costSharing);
            $employees[] = [
                'employee_public_id' => $employee?->public_id,
                'employee_name' => (string) $employee?->name,
                'loan_cents' => $loan,
                'cost_sharing_cents' => $costSharing,
                'not_taken_cents' => $notTaken,
            ];
            $total += $notTaken;
        }

        return ['count' => count($employees), 'total_cents' => $total, 'employees' => $employees];
    }

    /**
     * The days of a Pagume that no run pays. A run whose period ends the day
     * before a Pagume, starts the day after it, or holds part of it, while any
     * day of that Pagume is in no live run of the organisation (a run neither
     * voided nor failed), is the run after which those days stay unpaid.
     * PYR-PAG-06, ruled by the owner through the development session on
     * 2026-12-01; no accountant has signed. Under `full_month` a Pagume-only
     * run is refused, so HR includes Pagume in the Nehase or Meskerem period;
     * under `daily_rate` it may be a run of its own. Either way a Pagume left
     * out is named here, and nothing is blocked.
     *
     * `start` and `end` are the first and last day no run covers, `dates` every
     * such day over every Pagume next to the run, and `ethiopian_year` the year
     * of the first Pagume that has one. Empty when the
     * checks are off, or when no Pagume next to the run has a day left out.
     *
     * @return array{count: int, ethiopian_year: int|null, start: string|null, end: string|null, dates: list<string>}
     */
    public function pagumeGap(PayrollRun $run): array
    {
        $year = null;
        $dates = [];

        if ($this->enabled && $run->period_start !== null && $run->period_end !== null) {
            $start = Carbon::parse($run->period_start)->startOfDay();
            $end = Carbon::parse($run->period_end)->startOfDay();
            $calendar = app(EthiopianCalendar::class);
            $firstYear = $calendar->gregorianToEthiopian($start->copy()->subDay())['year'];
            $lastYear = $calendar->gregorianToEthiopian($end->copy()->addDay())['year'];

            for ($candidate = $firstYear; $candidate <= $lastYear; $candidate++) {
                $pagumeStart = $calendar->ethiopianToGregorian($candidate, 13, 1)->startOfDay();
                $pagumeEnd = $calendar->ethiopianToGregorian($candidate, 13, $calendar->daysInPagume($candidate))->startOfDay();

                // The run must end the day before this Pagume, start the day after it, or touch it.
                if ($end->lt($pagumeStart->copy()->subDay()) || $start->gt($pagumeEnd->copy()->addDay())) {
                    continue;
                }

                $covering = PayrollRun::query()
                    ->where('tenant_id', $run->tenant_id)
                    ->whereNotIn('status', ['voided', 'failed'])
                    ->whereDate('period_start', '<=', $pagumeEnd->toDateString())
                    ->whereDate('period_end', '>=', $pagumeStart->toDateString())
                    ->get(['id', 'period_start', 'period_end'])
                    ->map(fn (PayrollRun $other): array => [
                        $other->period_start->format('Y-m-d'),
                        $other->period_end->format('Y-m-d'),
                    ]);

                $left = [];
                for ($day = $pagumeStart->copy(); $day->lte($pagumeEnd); $day->addDay()) {
                    $date = $day->format('Y-m-d');
                    if ($covering->doesntContain(fn (array $span): bool => $span[0] <= $date && $span[1] >= $date)) {
                        $left[] = $date;
                    }
                }

                if ($left !== []) {
                    if ($dates === []) {
                        $year = (int) $candidate;
                    }
                    foreach ($left as $uncovered) {
                        $dates[] = $uncovered;
                    }
                }
            }
        }

        return [
            'count' => count($dates),
            'ethiopian_year' => $dates === [] ? null : $year,
            'start' => $dates === [] ? null : $dates[0],
            'end' => $dates === [] ? null : $dates[count($dates) - 1],
            'dates' => $dates,
        ];
    }

    /**
     * People paid who were expected at work on days of the period and have
     * no attendance at all in it. "Expected" is what the run's absence step
     * already worked out and logged: a workday, employed, not a holiday or a
     * rest day, not on approved leave (PayrollEngine::unexplainedAbsencesFor).
     * That step flags nobody where the organisation records no attendance
     * and nobody before its attendance start date (AbsenceWindow), so neither
     * does this. An entry from before the step logged its days is
     * left out.
     *
     * @param  Collection<int, PayrollEntry>  $entries
     * @param  list<array<string, mixed>>  $rows
     * @return array{count: int, employees: list<array{employee_public_id: string|null, employee_name: string, days: int}>}
     */
    public function noAttendance(PayrollRun $run, Collection $entries, array $rows): array
    {
        $paid = $this->enabled ? self::paid($entries, $rows) : [];
        $absent = $run->period_start === null || $run->period_end === null ? [] : array_filter(
            $paid,
            fn (array $row): bool => is_array($row['unexplained_absence_days'] ?? null) && $row['unexplained_absence_days'] !== [],
        );

        $attended = $absent === [] ? [] : AttendanceRecord::query()
            ->where('tenant_id', $run->tenant_id)
            ->whereIn('employee_id', array_keys($absent))
            ->whereDate('date', '>=', $run->period_start->format('Y-m-d'))
            ->whereDate('date', '<=', $run->period_end->format('Y-m-d'))
            ->where('status', '!=', AttendanceStatus::VOIDED)
            ->where(fn ($q) => $q->whereNotNull('check_in')->orWhereNotNull('check_out'))
            ->distinct()
            ->pluck('employee_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $employees = [];
        foreach ($absent as $employeeId => $row) {
            if (in_array($employeeId, $attended, true)) {
                continue;
            }

            $employees[] = [
                'employee_public_id' => is_string($row['employee_public_id'] ?? null) ? $row['employee_public_id'] : null,
                'employee_name' => (string) ($row['employee_name'] ?? ''),
                'days' => count((array) $row['unexplained_absence_days']),
            ];
        }

        return ['count' => count($employees), 'employees' => $employees];
    }
}
