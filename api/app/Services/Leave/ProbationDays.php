<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Tenant;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Sick leave in probation (LVR-SICK-11, ruled by the owner through the
 * development session on 2026-12-01; no counsel or accountant has signed).
 *
 * With the organisation's setting on (`sick_leave_probation_unpaid`), a sick
 * request of an Art. 85 type that lies inside probation is tagged
 * `probation_sick`: it is unpaid, and it neither opens nor counts in an
 * Art. 85 period (`SickLeaveTiers`). Probation ends on the earlier of the
 * person's 60th working day (their own roster, holidays off, counted from the
 * hire date) and their probation date. A person with no probation date is not
 * in probation, and approvers are told the date is unknown. A request that
 * runs across the last day of probation is refused: it is filed as two.
 *
 * The setting carries the day it was switched on
 * (`sick_leave_probation_unpaid_from`, written by the server): a request that
 * starts before it is paid as it always was, so switching the setting on
 * never unpays a day already lived through or approved.
 */
final class ProbationDays
{
    public const TAG = SickLeaveTiers::TAG_PROBATION;

    /** The working day on which probation ends, counting from the hire date. */
    public const WORKING_DAYS = 60;

    /** Far enough past the hire date for 60 working days of any roster. */
    private const SEARCH_DAYS = 400;

    public function __construct(private readonly LeaveDayCalculator $calculator) {}

    public function settingOn(Tenant $tenant): bool
    {
        return ($this->settings($tenant)['sick_leave_probation_unpaid'] ?? false) === true;
    }

    /** The day the setting was switched on, Y-m-d, or null while it is off. */
    public function startedOn(Tenant $tenant): ?string
    {
        $from = $this->settings($tenant)['sick_leave_probation_unpaid_from'] ?? null;

        return $this->settingOn($tenant) && is_string($from) ? $from : null;
    }

    /** @return array<string, mixed> */
    private function settings(Tenant $tenant): array
    {
        $settings = $tenant->getAttribute('settings');

        return is_array($settings) ? $settings : [];
    }

    /** The last day inside probation, or null when the person has no probation date. */
    public function endOf(Employee $employee): ?string
    {
        if ($employee->probation_end_date === null || $employee->hire_date === null) {
            return null;
        }

        $hired = Carbon::parse($employee->hire_date->format('Y-m-d'));
        $dates = $this->calculator->chargedDates($hired, $hired->copy()->addDays(self::SEARCH_DAYS), $employee->tenant_id, $employee->branch_id, $employee);
        $sixtieth = $dates[self::WORKING_DAYS - 1] ?? null;
        $dated = $employee->probation_end_date->format('Y-m-d');

        return $sixtieth !== null && $sixtieth < $dated ? $sixtieth : $dated;
    }

    /** A person on probation with no probation date: the setting cannot be applied to them. */
    public function unknown(Employee $employee, Tenant $tenant, ?LeaveType $type): bool
    {
        return $type?->follows_art85 === true
            && $this->settingOn($tenant)
            && $employee->status === EmployeeStatus::PROBATION
            && $employee->probation_end_date === null;
    }

    /**
     * What the setting makes of a sick request: whether it lies inside
     * probation (and so is tagged), and whether it runs across its last day.
     *
     * @return array{tag: string|null, spans: bool}
     */
    public function judge(Employee $employee, Tenant $tenant, ?LeaveType $type, CarbonInterface $start, CarbonInterface $end): array
    {
        $none = ['tag' => null, 'spans' => false];
        $from = $this->startedOn($tenant);

        if ($type?->follows_art85 !== true || $from === null) {
            return $none;
        }

        $last = $this->endOf($employee);
        $first = $start->format('Y-m-d');

        if ($last === null || $first > $last || $first < $from) {
            return $none;
        }

        return $end->format('Y-m-d') > $last ? ['tag' => null, 'spans' => true] : ['tag' => self::TAG, 'spans' => false];
    }

    /**
     * The tag a request keeps once it is approved: the one it was filed with,
     * unless the setting has been switched off since, which pays it again.
     */
    public function tagAtApproval(LeaveRequest $request, Tenant $tenant): ?string
    {
        return $request->statutory_tag === self::TAG && $this->settingOn($tenant) ? self::TAG : null;
    }
}
