<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Enums\LeaveStatus;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Tenant;
use App\Services\CurrentTenant;
use App\Services\Payroll\StatutoryRules;
use App\Support\TenantTime;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Sick leave as Labour Proclamation 1156/2019 Art. 85 grants it (A-Z review
 * E-08): up to six months within twelve, counted from the first day of
 * sickness; the first month at full pay, the next two at half pay, the last
 * three without pay. Those months and the window are statutory parameters
 * (`leave.sick.tiers`, `leave.sick.window_months`), read for the date each
 * period starts.
 *
 * Days are the ones the leave charges (the person's working days, or every
 * day for a type counted in calendar days). A twelve-month period starts on
 * the first sick day not already in one, and every day in it takes its tier
 * from its place in the period. Only types marked `follows_art85` count; any
 * other paid type stays a bucket.
 *
 * A month is the period's own: M = max(`working_days_per_month`, ceil(13 x S /
 * 12)), S the days the person is scheduled in the 28 days from the period's
 * first day (28 for a type counted in calendar days), for a period that starts
 * on or after 2027-01-01 (`leave.sick.month_rule` is `weekly_days`); before
 * that it is the working days per month (`payroll_days`). The month is stored
 * once per period (`sick_leave_periods`), when the period is first approved
 * or processed, because the floor is an undated row and schedules are edited
 * in place: recomputed on every read it would move under the days already
 * paid (LVR-SICK-07, ruled by the owner through the development session on
 * 2026-12-01; no counsel or accountant has signed).
 *
 * A request tagged `probation_sick` (LVR-SICK-11) is in neither: its days are
 * unpaid and are not an Art. 85 day, so they neither open a period nor count
 * in one.
 *
 * Payroll and the request check both ask here, so a payslip and the refusal
 * of a seventh month cannot disagree. Neither runs with a tenant guaranteed
 * to be set, so each query states `tenant_id` itself.
 */
final class SickLeaveTiers
{
    public const FULL = 'full';

    public const HALF = 'half';

    public const UNPAID = 'unpaid';

    /** Past six months in the period: refused when asked for, unpaid if approved anyway. */
    public const BEYOND = 'beyond';

    /** A day of a request tagged `probation_sick`: not an Art. 85 day. */
    public const PROBATION = 'probation';

    public const TAG_PROBATION = 'probation_sick';

    /** The month of a day counted in calendar days: probation days of such a type are withheld over it. */
    public const CALENDAR_MONTH_DAYS = 31;

    public function __construct(
        private readonly LeaveDayCalculator $calculator,
        private readonly StatutoryRules $statutoryRules,
    ) {}

    /**
     * The tier of every day of this person's Art. 85 sick leave, oldest first,
     * with the month of its period and the period's first day. Approved leave
     * always counts; pending leave too when $withPending, as a request being
     * filed must fit beside the ones already waiting.
     *
     * @param  list<string>  $extraDates  days of a request not yet saved (Y-m-d)
     * @param  LeaveType|null  $extraType  the type of those days: calendar-day or not
     * @return array<string, array{tier: string, month_days: int|null, first_day: string|null}>
     */
    public function tiersOf(Employee $employee, array $extraDates = [], bool $withPending = false, ?LeaveType $extraType = null): array
    {
        return $this->walk($employee, $extraDates, $withPending, $extraType)['tiers'];
    }

    /**
     * Writes the month of every period this person has approved sick leave in
     * that has none stored yet, as it reads today. Idempotent, and it never
     * changes a month once written: a second writer finds the row and keeps it.
     * Called when a request is approved and when a payslip is processed.
     */
    public function freeze(Employee $employee): void
    {
        $walk = $this->walk($employee);

        // Nobody with no sick leave has a period to write, and touches no table.
        if ($walk['periods'] === []) {
            return;
        }

        $now = now();

        foreach ($walk['periods'] as $firstDay => $period) {
            if (isset($walk['stored'][$firstDay.'#'.(int) $period['calendar_days']])) {
                continue;
            }

            DB::table('sick_leave_periods')->insertOrIgnore([
                'tenant_id' => $employee->tenant_id,
                'employee_id' => $employee->id,
                'first_day' => $firstDay,
                'calendar_days' => $period['calendar_days'],
                'month_days' => $period['month_days'],
                'scheduled_days_28' => $period['scheduled_days_28'],
                'floor' => $period['floor'],
                'rule' => $period['rule'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * The month a period that starts on $firstDay is counted in: the stored
     * one, else as it reads today.
     *
     * @return array{month_days: int, scheduled_days_28: int|null, floor: int, rule: string}
     */
    public function monthFor(Employee $employee, string $firstDay, bool $calendarType = false): array
    {
        return $this->storedPeriods($employee)[$firstDay.'#'.(int) $calendarType] ?? $this->computeMonth($employee, $firstDay, $calendarType);
    }

    /**
     * Where this person stands in the period that has not ended by $today
     * (the one running, or one an approved future leave opens): its approved
     * days, the six months it allows, and the tier the next sick day in it
     * would take. With no such period, nothing is taken and the next day is
     * at full pay, in a month as a period starting today would have it. The
     * balance shows this for an Art. 85 type in place of the annual
     * remainder, which a long illness drove below zero (K-50).
     *
     * @return array{days_taken: int, days_allowed: int, period_start: string|null, period_end: string|null, next_tier: string, month_days: int}
     */
    public function standing(Employee $employee, CarbonInterface $today, ?LeaveType $type = null): array
    {
        $day = $today->format('Y-m-d');
        $periods = [];

        foreach ($this->tiersOf($employee) as $date => $tier) {
            if ($tier['first_day'] === null) {
                continue;
            }
            $periods[$tier['first_day']]['taken'] = ($periods[$tier['first_day']]['taken'] ?? 0) + 1;
            $periods[$tier['first_day']]['month_days'] = $tier['month_days'];
        }

        $start = null;
        $end = null;
        $taken = 0;
        $month = null;

        foreach ($periods as $first => $period) {
            $periodEnd = Carbon::parse($first)->addMonths($this->shape($employee, Carbon::parse($first))['window_months'])->subDay()->format('Y-m-d');
            if ($periodEnd >= $day) {
                [$start, $end, $taken, $month] = [$first, $periodEnd, $period['taken'], $period['month_days']];

                break;
            }
        }

        $shape = $this->shape($employee, $start !== null ? Carbon::parse($start) : $today);
        // With no period the month is worked out for a period that would start today, without reading the table.
        $month ??= $this->computeMonth($employee, $day, (bool) $type?->counts_calendar_days)['month_days'];

        return [
            'days_taken' => $taken,
            'days_allowed' => ($shape['full_months'] + $shape['half_months'] + $shape['unpaid_months']) * (int) $month,
            'period_start' => $start,
            'period_end' => $end,
            'next_tier' => self::tierFor($taken + 1, (int) $month, $shape),
            'month_days' => (int) $month,
        ];
    }

    /**
     * standing() as of the organisation's today, for a balance row.
     *
     * @return array{days_taken: int, days_allowed: int, period_start: string|null, period_end: string|null, next_tier: string, month_days: int}
     */
    public function standingToday(Employee $employee, ?LeaveType $type = null): array
    {
        $tenant = app(CurrentTenant::class)->tenantFor($employee->tenant_id) ?? Tenant::query()->findOrFail($employee->tenant_id);

        return $this->standing($employee, TenantTime::today($tenant), $type);
    }

    /**
     * Half-pay and unpaid days of approved sick leave inside a pay period, for
     * the payroll step, by the period they belong to, because each period
     * carries its own month. A day past six months that was approved anyway
     * is unpaid. `probation` counts the days of requests tagged
     * `probation_sick`, which are withheld in full and belong to no period.
     *
     * @return array{half: float, unpaid: float, probation: int, probation_calendar: int, groups: list<array{first_day: string, month_days: int, scheduled_days_28: int|null, floor: int, rule: string, half_pay_days: float, unpaid_days: float}>}
     */
    public function inPeriod(Employee $employee, CarbonInterface $from, CarbonInterface $to): array
    {
        $first = $from->format('Y-m-d');
        $last = $to->format('Y-m-d');
        $walk = $this->walk($employee);
        $half = 0.0;
        $unpaid = 0.0;
        $probation = 0;
        $probationCalendar = 0;
        $groups = [];

        foreach ($walk['tiers'] as $date => $tier) {
            if ($date < $first || $date > $last) {
                continue;
            }
            if ($tier['tier'] === self::PROBATION) {
                $probation++;
                $probationCalendar += ($tier['calendar'] ?? false) ? 1 : 0;

                continue;
            }
            if ($tier['tier'] !== self::HALF && $tier['tier'] !== self::UNPAID && $tier['tier'] !== self::BEYOND) {
                continue;
            }

            $firstDay = (string) $tier['first_day'];
            $groups[$firstDay] ??= [...$walk['periods'][$firstDay], 'first_day' => $firstDay, 'half_pay_days' => 0.0, 'unpaid_days' => 0.0];
            if ($tier['tier'] === self::HALF) {
                $half++;
                $groups[$firstDay]['half_pay_days']++;
            } else {
                $unpaid++;
                $groups[$firstDay]['unpaid_days']++;
            }
        }

        ksort($groups);

        return [
            'half' => $half,
            'unpaid' => $unpaid,
            'probation' => $probation,
            'probation_calendar' => $probationCalendar,
            'groups' => array_map(fn (array $g): array => [
                'first_day' => $g['first_day'],
                'month_days' => $g['month_days'],
                'scheduled_days_28' => $g['scheduled_days_28'],
                'floor' => $g['floor'],
                'rule' => $g['rule'],
                'half_pay_days' => $g['half_pay_days'],
                'unpaid_days' => $g['unpaid_days'],
            ], array_values($groups)),
        ];
    }

    /**
     * The one walk over a person's sick days: every day's tier, and the month
     * each period it opens is counted in.
     *
     * @param  list<string>  $extraDates
     * @return array{tiers: array<string, array{tier: string, month_days: int|null, first_day: string|null, calendar?: bool}>, periods: array<string, array{month_days: int, scheduled_days_28: int|null, floor: int, rule: string, calendar_days: bool}>, stored: array<string, array{month_days: int, scheduled_days_28: int|null, floor: int, rule: string}>}
     */
    private function walk(Employee $employee, array $extraDates = [], bool $withPending = false, ?LeaveType $extraType = null): array
    {
        $days = [];

        foreach ($extraDates as $date) {
            $days[$date] = ['calendar' => (bool) $extraType?->counts_calendar_days, 'probation' => false];
        }
        foreach ($this->requestsOf($employee, $withPending) as $request) {
            $calendar = (bool) $request->leaveType?->counts_calendar_days;
            $probation = $request->statutory_tag === self::TAG_PROBATION;

            foreach ($this->datesOf($request, $employee) as $date) {
                // A day in two requests is an Art. 85 day if any of them is.
                if (! isset($days[$date]) || ($days[$date]['probation'] && ! $probation)) {
                    $days[$date] = ['calendar' => $calendar, 'probation' => $probation];
                }
            }
        }
        ksort($days, SORT_STRING);

        // Nobody with no sick leave reads (or needs) a stored month.
        if ($days === []) {
            return ['tiers' => [], 'periods' => [], 'stored' => []];
        }

        $stored = $this->storedPeriods($employee);
        $tiers = [];
        $periods = [];
        $periodEnd = null;
        $n = 0;
        $shape = null;
        $first = null;
        $month = 0;

        foreach ($days as $date => $info) {
            if ($info['probation']) {
                $tiers[$date] = ['tier' => self::PROBATION, 'month_days' => null, 'first_day' => null, 'calendar' => $info['calendar']];

                continue;
            }

            if ($periodEnd === null || $date > $periodEnd) {
                // Each period takes the Art. 85 shape in force on its first day.
                $shape = $this->shape($employee, Carbon::parse($date));
                $periodEnd = Carbon::parse($date)->addMonths($shape['window_months'])->subDay()->format('Y-m-d');
                $n = 0;
                $first = (string) $date;
                // A stored month is kept by first day and by kind: a recalled calendar-day request must not give its month to a working-day period.
                $periods[$first] = ($stored[$first.'#'.(int) $info['calendar']] ?? $this->computeMonth($employee, $first, $info['calendar'])) + ['calendar_days' => (bool) $info['calendar']];
                $month = $periods[$first]['month_days'];
            }
            $n++;

            $tiers[$date] = ['tier' => self::tierFor($n, $month, $shape), 'month_days' => $month, 'first_day' => $first];
        }

        return ['tiers' => $tiers, 'periods' => $periods, 'stored' => $stored];
    }

    /**
     * The month of a period that starts on $firstDay, worked out now.
     *
     * @return array{month_days: int, scheduled_days_28: int|null, floor: int, rule: string}
     */
    private function computeMonth(Employee $employee, string $firstDay, bool $calendarType): array
    {
        $tenant = app(CurrentTenant::class)->tenantFor($employee->tenant_id) ?? Tenant::query()->findOrFail($employee->tenant_id);
        $day = Carbon::parse($firstDay);
        $rules = $this->statutoryRules->for($tenant, $day);
        $floor = $rules->int('payroll.working_days_per_month');

        // A row that is absent reads as the old rule: the month is the working days.
        if ($rules->find('leave.sick.month_rule') !== 'weekly_days') {
            return ['month_days' => $floor, 'scheduled_days_28' => null, 'floor' => $floor, 'rule' => 'payroll_days'];
        }

        // The days scheduled in the 28 days from the first day, holidays not taken off.
        $scheduled = $calendarType
            ? 28
            : count($this->calculator->scheduledDates($day, $day->copy()->addDays(27), $employee->tenant_id, $employee));

        return [
            'month_days' => max($floor, intdiv(13 * $scheduled + 11, 12)),
            'scheduled_days_28' => $scheduled,
            'floor' => $floor,
            'rule' => 'weekly_days',
        ];
    }

    /**
     * The months already written for this person, by the period's first day and its kind (`first_day#0` for working days, `first_day#1` for calendar days).
     * States `tenant_id` itself: no tenant is guaranteed to be resolved here.
     *
     * @return array<string, array{month_days: int, scheduled_days_28: int|null, floor: int, rule: string}>
     */
    private function storedPeriods(Employee $employee): array
    {
        $rows = DB::table('sick_leave_periods')
            ->where('tenant_id', $employee->tenant_id)
            ->where('employee_id', $employee->id)
            ->get(['first_day', 'calendar_days', 'month_days', 'scheduled_days_28', 'floor', 'rule']);

        $stored = [];
        foreach ($rows as $row) {
            $stored[substr((string) $row->first_day, 0, 10).'#'.(int) $row->calendar_days] = [
                'month_days' => (int) $row->month_days,
                'scheduled_days_28' => $row->scheduled_days_28 === null ? null : (int) $row->scheduled_days_28,
                'floor' => (int) $row->floor,
                'rule' => (string) $row->rule,
            ];
        }

        return $stored;
    }

    /**
     * The Art. 85 shape in force for this person's organisation on a date:
     * months at full, half and no pay, and the window they fall within
     * (statutory parameters `leave.sick.tiers`, `leave.sick.window_months`).
     *
     * @return array{full_months: int, half_months: int, unpaid_months: int, window_months: int}
     */
    private function shape(Employee $employee, CarbonInterface $on): array
    {
        $tenant = app(CurrentTenant::class)->tenantFor($employee->tenant_id) ?? Tenant::query()->findOrFail($employee->tenant_id);
        $rules = $this->statutoryRules->for($tenant, $on);
        $tiers = $rules->list('leave.sick.tiers');

        return [
            'full_months' => (int) ($tiers['full_months'] ?? 0),
            'half_months' => (int) ($tiers['half_months'] ?? 0),
            'unpaid_months' => (int) ($tiers['unpaid_months'] ?? 0),
            'window_months' => $rules->int('leave.sick.window_months'),
        ];
    }

    /**
     * The tier of the $n-th sick day of a period (1-based).
     *
     * @param  array{full_months: int, half_months: int, unpaid_months: int, window_months: int}  $shape
     */
    private static function tierFor(int $n, int $monthDays, array $shape): string
    {
        $full = $shape['full_months'] * $monthDays;
        $half = $full + $shape['half_months'] * $monthDays;
        $unpaid = $half + $shape['unpaid_months'] * $monthDays;

        return match (true) {
            $n <= $full => self::FULL,
            $n <= $half => self::HALF,
            $n <= $unpaid => self::UNPAID,
            default => self::BEYOND,
        };
    }

    /** @return list<string> */
    public function datesOf(LeaveRequest $request, Employee $employee): array
    {
        return $this->datesBetween($employee, $request->leaveType, Carbon::parse($request->start_date), Carbon::parse($request->end_date));
    }

    /**
     * The days a leave of this type from $start to $end charges.
     *
     * @return list<string>
     */
    public function datesBetween(Employee $employee, ?LeaveType $type, CarbonInterface $from, CarbonInterface $to): array
    {
        $start = Carbon::parse($from->format('Y-m-d'));
        $end = Carbon::parse($to->format('Y-m-d'));

        if ($type?->counts_calendar_days) {
            $dates = [];
            for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
                $dates[] = $day->format('Y-m-d');
            }

            return $dates;
        }

        return $this->calculator->chargedDates($start, $end, $employee->tenant_id, $employee->branch_id, $employee);
    }

    /** @return iterable<LeaveRequest> */
    private function requestsOf(Employee $employee, bool $withPending): iterable
    {
        $types = LeaveType::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $employee->tenant_id)
            ->where('follows_art85', true)
            ->get()
            ->keyBy('id');

        if ($types->isEmpty()) {
            return [];
        }

        $requests = LeaveRequest::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $employee->tenant_id)
            ->where('employee_id', $employee->id)
            ->whereIn('leave_type_id', $types->keys()->all())
            ->whereIn('status', $withPending ? [LeaveStatus::APPROVED, LeaveStatus::PENDING] : [LeaveStatus::APPROVED])
            ->orderBy('start_date')
            ->get();

        foreach ($requests as $request) {
            $request->setRelation('leaveType', $types->get($request->leave_type_id));
        }

        return $requests;
    }
}
