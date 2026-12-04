<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Enums\AttendanceStatus;
use App\Enums\ConflictResolutionStatus;
use App\Enums\CorrectionKind;
use App\Enums\CorrectionStatus;
use App\Enums\ExpectedDay;
use App\Enums\LeaveStatus;
use App\Enums\OrgScope;
use App\Enums\OvertimeRequestStatus;
use App\Models\AttendanceConflict;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceIntegrityFlag;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSetting;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\Tenant;
use App\Models\UnmatchedDevicePunch;
use App\Models\User;
use App\Services\Attendance\AttendanceEngine;
use App\Services\Attendance\DayMinutes;
use App\Services\Attendance\DayReading;
use App\Services\Attendance\DecidedLateness;
use App\Services\Attendance\ExpectedDays;
use App\Support\AttendanceRules;
use App\Support\TenantTime;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * What still stands between a pay period's attendance and its payroll: every
 * exception payroll staff used to reconcile by hand, each with whether
 * someone has acted on it.
 *
 * It owns nothing and writes nothing. It reads the sources that already
 * exist, by the rules payroll itself applies (PayrollEngine's own detectors,
 * ExpectedDays through them), and links each exception to the request that
 * settles it, all three already on the approval engine:
 *
 *  - an unexplained absence: a missed-punch claim (AttendanceCorrection), or
 *    leave filed for the day (unpaid, excused or a business trip);
 *  - a late arrival or early departure, when the organisation deducts
 *    lateness: a lateness correction;
 *  - a punch left open or closed by auto check-out: a correction;
 *  - overtime past what was approved: an overtime request for the day.
 *
 * Integrity flags and duplicate-punch conflicts are listed too and settled on
 * their own screens. An exception's state is derived from what it points at,
 * never stored, so this cannot disagree with the requests: `open` (nothing
 * filed, or filed and rejected), `pending` (filed, undecided), `resolved`
 * (approved). Overtime over a limit is not an exception: overtime worked is
 * paid (Art. 68), and the run already lists it.
 */
final class AttendanceReconciliation
{
    public const TYPE_ABSENCE = 'unexplained_absence';

    public const TYPE_LATE = 'late_arrival';

    public const TYPE_EARLY = 'early_leave';

    public const TYPE_MISSED_PUNCH = 'missed_punch';

    public const TYPE_AUTO_CHECKOUT = 'auto_checkout';

    public const TYPE_OVERTIME_UNAPPROVED = 'overtime_unapproved';

    public const TYPE_INTEGRITY = 'integrity_flag';

    public const TYPE_CONFLICT = 'unresolved_conflict';

    public const TYPE_LATENESS_ABOVE_DAY = 'lateness_above_day';

    public const STATE_OPEN = 'open';

    public const STATE_PENDING = 'pending';

    public const STATE_RESOLVED = 'resolved';

    /** Ten minutes; any change to what it reads invalidates it sooner (forget()). */
    private const CACHE_SECONDS = 600;

    public function __construct(
        private readonly PayrollEngine $payroll,
        private readonly AttendanceEngine $attendance,
        private readonly StatutoryRules $statutoryRules,
        private readonly ExpectedDays $expectedDays,
        private readonly DayReading $reading,
        private readonly DayMinutes $dayMinutes,
        private readonly DecidedLateness $decided,
    ) {}

    /** The organisation's mode: `off`, `advisory` or `required`. */
    public static function mode(int $tenantId): string
    {
        $mode = AttendanceSetting::query()->where('tenant_id', $tenantId)->value('reconciliation_mode');

        return in_array($mode, ['advisory', 'required'], true) ? $mode : 'off';
    }

    /**
     * Anything a reconciliation reads changed for this organisation: every
     * cached answer for it is stale. Called from the model events the
     * AppServiceProvider registers.
     */
    public static function forget(int $tenantId): void
    {
        Cache::forever(self::versionKey($tenantId), (string) microtime(true));
    }

    /**
     * @return array{
     *     period: array{start: string, end: string},
     *     mode: string,
     *     lateness_deduction_enabled: bool,
     *     totals: array{open: int, pending: int, resolved: int, blocking: int},
     *     by_type: list<array{type: string, count: int}>,
     *     unmatched_punches: int,
     *     employees: list<array{employee_public_id: string, employee_name: string, employee_code: string|null, exceptions: list<array{type: string, date: string, state: string, minutes: int|null, record_public_id: string|null, request_kind: string|null, request_public_id: string|null, source: string|null}>}>,
     * }
     */
    public function forPeriod(Tenant $tenant, Carbon $start, Carbon $end, ?User $viewer = null): array
    {
        $key = implode(':', [
            'reconciliation',
            $tenant->id,
            (string) Cache::get(self::versionKey($tenant->id), '0'),
            $start->format('Y-m-d'),
            $end->format('Y-m-d'),
            $viewer === null ? 'all' : $viewer->id,
        ]);

        return Cache::remember($key, self::CACHE_SECONDS, fn (): array => $this->build($tenant, $start, $end, $viewer));
    }

    /**
     * Whether an exception stands in the way of approval: open or pending, except a day whose decided lateness is
     * above its missed minutes (R2c). That one is listed for HR and never blocks: payroll already deducts the less of
     * the two, which can only favour the worker, and it may be impossible to clear once a correction re-rated the record.
     *
     * @param  array{type: string, state: string}  $exception
     */
    public static function blocks(array $exception): bool
    {
        return $exception['type'] !== self::TYPE_LATENESS_ABOVE_DAY
            && in_array($exception['state'], [self::STATE_OPEN, self::STATE_PENDING], true);
    }

    /**
     * How many exceptions in the period are still open or pending, across
     * everyone payroll pays. What `required` mode refuses a run's approval
     * on. Never cached: the gate reads the state as it is now.
     */
    public function blocking(Tenant $tenant, Carbon $start, Carbon $end): int
    {
        return $this->build($tenant, $start, $end, null)['totals']['blocking'];
    }

    /**
     * One employee's own exceptions in the period, what they are shown so
     * they can say a recorded absence is wrong (a missed-punch claim) before
     * payroll settles it.
     *
     * @return list<array{type: string, date: string, state: string, minutes: int|null, record_public_id: string|null, request_kind: string|null, request_public_id: string|null, source: string|null}>
     */
    public function forEmployee(Tenant $tenant, Employee $employee, Carbon $start, Carbon $end): array
    {
        $rows = $this->build($tenant, $start, $end, null, $employee->id)['employees'];

        return $rows[0]['exceptions'] ?? [];
    }

    /**
     * Whether a correction, leave or overtime request touching the period was
     * approved after $since: the run calculated before it pays from
     * attendance that has since been decided otherwise.
     */
    public static function decidedSince(int $tenantId, Carbon $start, Carbon $end, Carbon $since): bool
    {
        $first = $start->format('Y-m-d');
        $last = $end->format('Y-m-d');

        $corrections = AttendanceCorrection::query()
            ->where('tenant_id', $tenantId)
            ->where('status', CorrectionStatus::APPROVED)
            ->where('updated_at', '>', $since)
            ->where(fn ($q) => $q
                ->where(fn ($d) => $d->whereDate('date', '>=', $first)->whereDate('date', '<=', $last))
                ->orWhereHas('attendanceRecord', fn ($r) => $r->whereDate('date', '>=', $first)->whereDate('date', '<=', $last)))
            ->exists();

        if ($corrections) {
            return true;
        }

        $leave = LeaveRequest::query()
            ->where('tenant_id', $tenantId)
            ->where('status', LeaveStatus::APPROVED)
            ->where('updated_at', '>', $since)
            ->whereDate('start_date', '<=', $last)
            ->whereDate('end_date', '>=', $first)
            ->exists();

        if ($leave) {
            return true;
        }

        return OvertimeRequest::query()
            ->where('tenant_id', $tenantId)
            ->where('status', OvertimeRequestStatus::APPROVED)
            ->where('updated_at', '>', $since)
            ->whereDate('date', '>=', $first)
            ->whereDate('date', '<=', $last)
            ->exists();
    }

    /**
     * @return array{
     *     period: array{start: string, end: string},
     *     mode: string,
     *     lateness_deduction_enabled: bool,
     *     totals: array{open: int, pending: int, resolved: int, blocking: int},
     *     by_type: list<array{type: string, count: int}>,
     *     unmatched_punches: int,
     *     employees: list<array{employee_public_id: string, employee_name: string, employee_code: string|null, exceptions: list<array{type: string, date: string, state: string, minutes: int|null, record_public_id: string|null, request_kind: string|null, request_public_id: string|null, source: string|null}>}>,
     * }
     */
    private function build(Tenant $tenant, Carbon $start, Carbon $end, ?User $viewer, ?int $onlyEmployeeId = null): array
    {
        $tenantId = $tenant->id;
        $first = $start->format('Y-m-d');
        $last = $end->format('Y-m-d');
        $today = TenantTime::today($tenant)->format('Y-m-d');
        $zone = TenantTime::zone($tenant);
        $lateness = (bool) AttendanceSetting::query()->where('tenant_id', $tenantId)->value('lateness_deduction_enabled');

        $query = $this->payroll->payableEmployees($tenantId, $start, $end)
            ->when($onlyEmployeeId !== null, fn ($q) => $q->whereKey($onlyEmployeeId));
        if ($viewer !== null && $viewer->orgScope() !== OrgScope::ALL) {
            $viewer->scopeAccessibleEmployees($query);
        }
        /** @var Collection<int, Employee> $employees */
        $employees = $query->orderBy('name')->get();
        $ids = $employees->pluck('id')->all();

        $claims = $this->corrections($tenantId, $ids, $first, $last);
        $leave = $this->pendingLeave($tenantId, $ids, $first, $last);
        $overtimeRequests = $this->pendingOvertime($tenantId, $ids, $first, $last);
        $records = $this->recordsToReview($tenantId, $ids, $first, $last, $today, $lateness);
        $daysOff = $lateness ? $this->daysOff($employees, $records, $first, $last) : [];
        $dayMissed = [];
        $dayItems = $lateness ? $this->dayExceptions($tenantId, $employees, $claims['by_record'], $first, $last, $today, $zone, $dayMissed) : [];
        $cappedItems = $lateness ? $this->cappedDays($tenantId, $employees, $first, $last, $dayMissed) : [];
        $integrity = $this->openIntegrity($tenantId, $ids, $first, $last);
        $conflicts = $this->openConflicts($tenantId, $ids, $first, $last);

        $rows = [];
        $totals = ['open' => 0, 'pending' => 0, 'resolved' => 0, 'blocking' => 0];
        $byType = [];

        // Asked for everyone at once: by day, not by person (see
        // PayrollEngine::unexplainedAbsencesFor), so an organisation of any
        // size is read inside one request.
        $absences = [];
        foreach ($employees->chunk(200) as $chunk) {
            $absences += $this->payroll->unexplainedAbsencesFor($chunk->values(), $start, $end);
        }

        // Overtime is an exception only where it must be approved before it
        // is worked. Days over a limit are paid either way and already listed
        // on the run (OvertimeLimitsBanner), so they are not repeated here.
        $overtimeApproval = (bool) AttendanceSetting::query()->where('tenant_id', $tenantId)->value('overtime_requires_approval');
        // The overtime limits are the organisation's statutory rules for the
        // period, the ones its payroll run applies.
        $rules = $overtimeApproval ? $this->statutoryRules->for($tenant, $end) : null;

        foreach ($employees as $employee) {
            $exceptions = [];

            foreach ($absences[$employee->id] ?? [] as $day) {
                $claim = $claims['by_day'][$employee->id][$day] ?? null;
                $request = $claim !== null && $claim->status === CorrectionStatus::PENDING
                    ? ['correction', $claim->public_id]
                    : $this->leaveCovering($leave[$employee->id] ?? [], $day);

                $exceptions[] = self::item(self::TYPE_ABSENCE, $day, $request === null ? self::STATE_OPEN : self::STATE_PENDING, null, null, $request);
            }

            foreach ($dayItems[$employee->id] ?? [] as $item) {
                $exceptions[] = $item;
            }
            foreach ($cappedItems[$employee->id] ?? [] as $item) {
                $exceptions[] = $item;
            }

            foreach ($records[$employee->id] ?? [] as $record) {
                $exception = $this->recordException($record, $claims['by_record'][$record->id] ?? [], $lateness, $zone, isset($daysOff[$employee->id][$record->date->format('Y-m-d')]));
                // A late or early exception of a day read as a day is the day's (dayExceptions), not the record's.
                if ($exception !== null && in_array($exception['type'], [self::TYPE_LATE, self::TYPE_EARLY], true) && $this->reading->appliesTo($record)) {
                    continue;
                }
                if ($exception !== null) {
                    $exceptions[] = $exception;
                }
            }

            ['by_day' => $byDay] = $rules !== null
                ? $this->payroll->gatherOvertimeByType($employee, $start, $end, $rules)
                : ['by_day' => []];
            if ($rules !== null && $byDay !== []) {
                $limits = $this->payroll->overtimeLimits($employee, $byDay, $start, $end, $rules);
                foreach ($limits['days_over_approved'] as $over) {
                    $pending = $overtimeRequests[$employee->id][$over['date']] ?? null;
                    $exceptions[] = self::item(
                        self::TYPE_OVERTIME_UNAPPROVED,
                        $over['date'],
                        $pending === null ? self::STATE_OPEN : self::STATE_PENDING,
                        (int) ($over['worked_minutes'] - $over['approved_minutes']),
                        null,
                        $pending === null ? null : ['overtime', $pending],
                    );
                }
            }

            foreach ($integrity[$employee->id] ?? [] as [$day, $recordPublicId]) {
                $exceptions[] = self::item(self::TYPE_INTEGRITY, $day, self::STATE_OPEN, null, $recordPublicId, null);
            }

            foreach ($conflicts[$employee->id] ?? [] as $day) {
                $exceptions[] = self::item(self::TYPE_CONFLICT, $day, self::STATE_OPEN, null, null, null);
            }

            if ($exceptions === []) {
                continue;
            }

            usort($exceptions, fn (array $a, array $b): int => [$a['date'], $a['type']] <=> [$b['date'], $b['type']]);

            foreach ($exceptions as $exception) {
                $totals[$exception['state']]++;
                $byType[$exception['type']] = ($byType[$exception['type']] ?? 0) + 1;
                if (self::blocks($exception)) {
                    $totals['blocking']++;
                }
            }

            $rows[] = [
                'employee_public_id' => (string) $employee->public_id,
                'employee_name' => (string) $employee->name,
                'employee_code' => $employee->employee_code === null ? null : (string) $employee->employee_code,
                'exceptions' => $exceptions,
            ];
        }

        ksort($byType);
        $types = [];
        foreach ($byType as $type => $count) {
            $types[] = ['type' => (string) $type, 'count' => (int) $count];
        }

        return [
            'period' => ['start' => $first, 'end' => $last],
            'mode' => self::mode($tenantId),
            'lateness_deduction_enabled' => $lateness,
            'totals' => $totals,
            'by_type' => $types,
            'unmatched_punches' => $viewer === null || $viewer->orgScope() === OrgScope::ALL
                ? $this->unmatchedPunches($tenantId, $first, $last)
                : 0,
            'employees' => $rows,
        ];
    }

    /**
     * A record waiting on a decision: late or early (when lateness is
     * deducted), left open, or closed by auto check-out. Its state follows the
     * newest correction filed against it.
     *
     * The times come first: lateness read from a punch still open, or from
     * a check-out auto check-out wrote, is not yet worth deciding. A late or
     * early record on a day off is no exception (AR-MIN-06): null.
     *
     * @param  list<AttendanceCorrection>  $corrections  newest first
     * @return array{type: string, date: string, state: string, minutes: int|null, record_public_id: string|null, request_kind: string|null, request_public_id: string|null, source: string|null}|null
     */
    private function recordException(AttendanceRecord $record, array $corrections, bool $lateness, string $zone, bool $dayOff): ?array
    {
        $day = $record->date->format('Y-m-d');
        $autoClosed = ! empty($record->metadata['auto_checkout']) && empty($record->metadata['is_corrected']);
        $type = match (true) {
            $record->check_out === null => self::TYPE_MISSED_PUNCH,
            $autoClosed => self::TYPE_AUTO_CHECKOUT,
            $lateness && $record->status === AttendanceStatus::LATE => self::TYPE_LATE,
            default => self::TYPE_EARLY,
        };

        if ($dayOff && in_array($type, [self::TYPE_LATE, self::TYPE_EARLY], true)) {
            return null;
        }

        // A lateness decision settles a late or early record; a correction of
        // its times settles an open or auto-closed one.
        $kind = in_array($type, [self::TYPE_LATE, self::TYPE_EARLY], true) ? CorrectionKind::LATENESS : CorrectionKind::CORRECTION;
        $latest = collect($corrections)->first(fn (AttendanceCorrection $c): bool => $c->kind === $kind);

        $state = match ($latest?->status) {
            CorrectionStatus::PENDING => self::STATE_PENDING,
            CorrectionStatus::APPROVED, CorrectionStatus::APPLIED => self::STATE_RESOLVED,
            default => self::STATE_OPEN,
        };

        $minutes = in_array($type, [self::TYPE_LATE, self::TYPE_EARLY], true) ? $this->attendance->missedMinutes($record, $zone, false) : null;

        return self::item(
            $type,
            $day,
            $state,
            $minutes,
            (string) $record->public_id,
            $latest === null || $state === self::STATE_OPEN ? null : ['correction', (string) $latest->public_id],
            $record->source->value,
        );
    }

    /**
     * From the work date read as a day (AR-MIN-08, R10, R10b), a day with missed minutes above 0 is ONE late or
     * early exception, whatever its records' statuses (an inner gap alone counts), and a day with 0 is none. The
     * day is read from records loaded once for the whole period, no query per day. The first late or early record
     * of the day stands for it, else the day's first record; a lateness decision on any of the day's records
     * settles it.
     *
     * @param  Collection<int, Employee>  $employees
     * @param  array<int, list<AttendanceCorrection>>  $byRecord  newest first
     * @param  array<int, array<string, int>>  $missedOut  filled with each day read: employee id => work date => missed minutes, for the cap to reuse
     * @return array<int, list<array{type: string, date: string, state: string, minutes: int|null, record_public_id: string|null, request_kind: string|null, request_public_id: string|null, source: string|null}>> by employee id
     */
    private function dayExceptions(int $tenantId, Collection $employees, array $byRecord, string $first, string $last, string $today, string $zone, array &$missedOut = []): array
    {
        $from = $this->reading->from();
        $start = $from === null ? null : max($first, $from);
        $end = min($last, $today);
        if ($start === null || $start > $end || $employees->isEmpty()) {
            return [];
        }

        $rows = AttendanceRecord::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('employee_id', $employees->pluck('id')->all())
            ->whereDate('date', '>=', Carbon::parse($start)->subDay()->format('Y-m-d'))
            ->whereDate('date', '<=', $end)
            ->attended()
            ->with('shift')
            ->get()
            ->groupBy('employee_id');
        $off = [];
        foreach ($this->expectedDays->between($employees->filter(fn (Employee $e): bool => $rows->has($e->id))->values(), Carbon::parse($start), Carbon::parse($end)) as $day => $kinds) {
            foreach ($kinds as $employeeId => $kind) {
                $off[$employeeId][$day] = $kind === ExpectedDay::REST_DAY || $kind === ExpectedDay::HOLIDAY;
            }
        }

        $items = [];
        foreach ($rows as $employeeId => $records) {
            $byDate = $records->groupBy(fn (AttendanceRecord $r): string => $r->date->format('Y-m-d'))->sortKeys();
            foreach ($byDate as $date => $ofDay) {
                if ($date < $start) {
                    continue;
                }
                $clip = null;
                foreach ($byDate as $before => $earlier) {
                    if ($before < $date && $before >= $from) {
                        foreach ($earlier as $r) {
                            $clip = $r->check_out === null ? $clip : max($clip ?? 0, $r->check_out->getTimestamp());
                        }
                    }
                }
                $figures = $this->dayMinutes->read($ofDay->values(), $zone, $off[$employeeId][$date] ?? false, $clip);
                $missedOut[$employeeId][(string) $date] = $figures['missed'];
                if ($figures['missed'] <= 0) {
                    continue;
                }

                $rated = $ofDay->first(fn (AttendanceRecord $r): bool => in_array($r->status, [AttendanceStatus::LATE, AttendanceStatus::EARLY_LEAVE], true)) ?? $ofDay->first();
                $latest = $ofDay->flatMap(fn (AttendanceRecord $r): array => $byRecord[$r->id] ?? [])
                    ->filter(fn (AttendanceCorrection $c): bool => $c->kind === CorrectionKind::LATENESS)
                    ->sortByDesc(fn (AttendanceCorrection $c): int => (int) $c->id)
                    ->first();
                $state = match ($latest?->status) {
                    CorrectionStatus::PENDING => self::STATE_PENDING,
                    CorrectionStatus::APPROVED, CorrectionStatus::APPLIED => self::STATE_RESOLVED,
                    default => self::STATE_OPEN,
                };

                $items[$employeeId][] = self::item(
                    $figures['late'] > 0 ? self::TYPE_LATE : self::TYPE_EARLY,
                    (string) $date,
                    $state,
                    $figures['missed'],
                    (string) $rated->public_id,
                    $latest === null || $state === self::STATE_OPEN ? null : ['correction', (string) $latest->public_id],
                    $rated->source->value,
                );
            }
        }

        return $items;
    }

    /**
     * Days whose approved lateness decisions came to more than the day still misses (R2b): payroll deducts the
     * day's missed minutes only, and HR is told.
     *
     * @param  Collection<int, Employee>  $employees
     * @param  array<int, array<string, int>>  $missed  the days dayExceptions() already read, employee id => work date => missed minutes
     * @return array<int, list<array{type: string, date: string, state: string, minutes: int|null, record_public_id: string|null, request_kind: string|null, request_public_id: string|null, source: string|null}>> by employee id
     */
    private function cappedDays(int $tenantId, Collection $employees, string $first, string $last, array $missed = []): array
    {
        $from = $this->reading->from();
        if ($from === null || $last < $from || $employees->isEmpty()) {
            return [];
        }

        $decided = AttendanceRecord::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('employee_id', $employees->pluck('id')->all())
            ->whereDate('date', '>=', max($first, $from))
            ->whereDate('date', '<=', $last)
            ->where('status', '!=', AttendanceStatus::VOIDED)
            ->whereNotNull('metadata->pay_deduct_minutes')
            ->get(['id', 'tenant_id', 'employee_id', 'date', 'metadata'])
            ->groupBy('employee_id');

        $items = [];
        foreach ($decided as $employeeId => $records) {
            foreach ($this->decided->of($records, $missed[$employeeId] ?? [])['capped_days'] as $day) {
                $items[$employeeId][] = self::item(self::TYPE_LATENESS_ABOVE_DAY, $day['date'], self::STATE_OPEN, $day['decided'] - $day['deducted'], null, null);
            }
        }

        return $items;
    }

    /**
     * The days off among the listed records' days, for the employees who have a
     * late or early record: one batch of lookups, not one per record.
     *
     * @param  Collection<int, Employee>  $employees
     * @param  array<int, list<AttendanceRecord>>  $records  by employee id
     * @return array<int, array<string, true>> employee id => Y-m-d => true
     */
    private function daysOff(Collection $employees, array $records, string $first, string $last): array
    {
        $rated = [AttendanceStatus::LATE, AttendanceStatus::EARLY_LEAVE];
        $who = $employees->filter(fn (Employee $e): bool => collect($records[$e->id] ?? [])->contains(fn (AttendanceRecord $r): bool => in_array($r->status, $rated, true)))->values();

        if ($who->isEmpty()) {
            return [];
        }

        $off = [];
        foreach ($this->expectedDays->between($who, Carbon::parse($first), Carbon::parse($last)) as $day => $kinds) {
            foreach ($kinds as $employeeId => $kind) {
                if ($kind === ExpectedDay::REST_DAY || $kind === ExpectedDay::HOLIDAY) {
                    $off[$employeeId][$day] = true;
                }
            }
        }

        return $off;
    }

    /**
     * @param  array{0: string, 1: string}|null  $request  [kind, public id]
     * @return array{type: string, date: string, state: string, minutes: int|null, record_public_id: string|null, request_kind: string|null, request_public_id: string|null, source: string|null}
     */
    private static function item(string $type, string $date, string $state, ?int $minutes, ?string $recordPublicId, ?array $request, ?string $source = null): array
    {
        return [
            'type' => $type,
            'date' => $date,
            'state' => $state,
            'minutes' => $minutes,
            'record_public_id' => $recordPublicId,
            'request_kind' => $request[0] ?? null,
            'request_public_id' => $request[1] ?? null,
            'source' => $source,
        ];
    }

    /**
     * Corrections in the period: missed-punch claims by employee and day, and
     * every other kind by the record it is against, newest first.
     *
     * @param  list<int>  $ids
     * @return array{by_day: array<int, array<string, AttendanceCorrection>>, by_record: array<int, list<AttendanceCorrection>>}
     */
    private function corrections(int $tenantId, array $ids, string $first, string $last): array
    {
        $byDay = [];
        $byRecord = [];

        if ($ids === []) {
            return ['by_day' => $byDay, 'by_record' => $byRecord];
        }

        $corrections = AttendanceCorrection::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('employee_id', $ids)
            ->where(fn ($q) => $q
                ->where(fn ($claim) => $claim
                    ->where('kind', CorrectionKind::MISSED_PUNCH->value)
                    ->whereDate('date', '>=', $first)
                    ->whereDate('date', '<=', $last))
                ->orWhereHas('attendanceRecord', fn ($r) => $r
                    ->whereDate('date', '>=', $first)
                    ->whereDate('date', '<=', $last)))
            ->orderByDesc('id')
            ->get(['id', 'public_id', 'employee_id', 'attendance_record_id', 'kind', 'date', 'status']);

        foreach ($corrections as $correction) {
            if ($correction->kind === CorrectionKind::MISSED_PUNCH && $correction->date !== null) {
                $byDay[$correction->employee_id][$correction->date->format('Y-m-d')] ??= $correction;
            }
            if ($correction->attendance_record_id !== null) {
                $byRecord[$correction->attendance_record_id][] = $correction;
            }
        }

        return ['by_day' => $byDay, 'by_record' => $byRecord];
    }

    /**
     * Pending leave overlapping the period, by employee.
     *
     * @param  list<int>  $ids
     * @return array<int, list<array{start: string, end: string, public_id: string}>>
     */
    private function pendingLeave(int $tenantId, array $ids, string $first, string $last): array
    {
        $out = [];

        if ($ids === []) {
            return $out;
        }

        $requests = LeaveRequest::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('employee_id', $ids)
            ->where('status', LeaveStatus::PENDING)
            ->whereDate('start_date', '<=', $last)
            ->whereDate('end_date', '>=', $first)
            ->get(['employee_id', 'public_id', 'start_date', 'end_date']);

        foreach ($requests as $request) {
            $out[$request->employee_id][] = [
                'start' => Carbon::parse($request->start_date)->format('Y-m-d'),
                'end' => Carbon::parse($request->end_date)->format('Y-m-d'),
                'public_id' => (string) $request->public_id,
            ];
        }

        return $out;
    }

    /**
     * @param  list<array{start: string, end: string, public_id: string}>  $requests
     * @return array{0: string, 1: string}|null
     */
    private function leaveCovering(array $requests, string $day): ?array
    {
        foreach ($requests as $request) {
            if ($request['start'] <= $day && $day <= $request['end']) {
                return ['leave', $request['public_id']];
            }
        }

        return null;
    }

    /**
     * Pending overtime requests by employee and day.
     *
     * @param  list<int>  $ids
     * @return array<int, array<string, string>>
     */
    private function pendingOvertime(int $tenantId, array $ids, string $first, string $last): array
    {
        $out = [];

        if ($ids === []) {
            return $out;
        }

        $requests = OvertimeRequest::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('employee_id', $ids)
            ->where('status', OvertimeRequestStatus::PENDING)
            ->whereDate('date', '>=', $first)
            ->whereDate('date', '<=', $last)
            ->get(['employee_id', 'public_id', 'date']);

        foreach ($requests as $request) {
            $out[$request->employee_id][$request->date->format('Y-m-d')] ??= (string) $request->public_id;
        }

        return $out;
    }

    /**
     * The period's records that need a decision, by employee: late and early
     * ones when the organisation deducts lateness, punches still open past the
     * longest a shift can run, and check-outs auto check-out wrote that no one
     * has corrected.
     *
     * @param  list<int>  $ids
     * @return array<int, list<AttendanceRecord>>
     */
    private function recordsToReview(int $tenantId, array $ids, string $first, string $last, string $today, bool $lateness): array
    {
        $out = [];

        if ($ids === []) {
            return $out;
        }

        $openBefore = now()->startOfMinute()->subHours(AttendanceRules::MAX_OPEN_HOURS);

        $records = AttendanceRecord::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('employee_id', $ids)
            ->whereDate('date', '>=', $first)
            ->whereDate('date', '<=', min($last, $today))
            ->where('status', '!=', AttendanceStatus::VOIDED)
            ->where(fn ($q) => $q
                ->when($lateness, fn ($late) => $late->orWhereIn('status', [AttendanceStatus::LATE, AttendanceStatus::EARLY_LEAVE]))
                ->orWhere(fn ($open) => $open->whereNotNull('check_in')->whereNull('check_out')->where('check_in', '<', $openBefore))
                ->orWhere(fn ($auto) => $auto->whereNotNull('metadata->auto_checkout')->whereNull('metadata->is_corrected')))
            ->with('shift')
            ->orderBy('date')
            ->get();

        foreach ($records as $record) {
            $out[$record->employee_id][] = $record;
        }

        return $out;
    }

    /**
     * Open integrity flags at a serious level, as the run register lists them.
     *
     * @param  list<int>  $ids
     * @return array<int, list<array{0: string, 1: string}>> employee id => [[day, record public id]]
     */
    private function openIntegrity(int $tenantId, array $ids, string $first, string $last): array
    {
        $out = [];

        if ($ids === []) {
            return $out;
        }

        $flags = AttendanceIntegrityFlag::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('employee_id', $ids)
            ->where('status', 'open')
            ->where(fn ($q) => $q->where('severity', 'high')->orWhere('type', 'high_risk'))
            ->whereHas('record', fn ($q) => $q
                ->whereDate('date', '>=', $first)
                ->whereDate('date', '<=', $last))
            ->with('record:id,public_id,date')
            ->get(['id', 'employee_id', 'attendance_record_id']);

        $seen = [];
        foreach ($flags as $flag) {
            $record = $flag->record;
            if ($record === null || isset($seen[$record->id])) {
                continue;
            }
            $seen[$record->id] = true;
            $out[$flag->employee_id][] = [$record->date->format('Y-m-d'), (string) $record->public_id];
        }

        return $out;
    }

    /**
     * Duplicate-punch conflicts still pending, by employee and day.
     *
     * @param  list<int>  $ids
     * @return array<int, list<string>>
     */
    private function openConflicts(int $tenantId, array $ids, string $first, string $last): array
    {
        $out = [];

        if ($ids === []) {
            return $out;
        }

        $conflicts = AttendanceConflict::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('employee_id', $ids)
            ->where('resolution', ConflictResolutionStatus::PENDING->value)
            ->with('recordA:id,date')
            ->get(['id', 'employee_id', 'record_a_id']);

        foreach ($conflicts as $conflict) {
            $day = $conflict->recordA?->date?->format('Y-m-d');
            if ($day !== null && $day >= $first && $day <= $last) {
                $out[$conflict->employee_id][] = $day;
            }
        }

        return $out;
    }

    /** Device punches no one could be matched to, received in the period. */
    private function unmatchedPunches(int $tenantId, string $first, string $last): int
    {
        return UnmatchedDevicePunch::query()
            ->where('tenant_id', $tenantId)
            ->where('status', 'pending')
            ->whereDate('created_at', '>=', $first)
            ->whereDate('created_at', '<=', $last)
            ->count();
    }

    private static function versionKey(int $tenantId): string
    {
        return "reconciliation:{$tenantId}:version";
    }
}
