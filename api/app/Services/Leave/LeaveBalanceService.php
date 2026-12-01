<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Enums\AccrualType;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

final class LeaveBalanceService
{
    /**
     * The year's full entitlement for `$employee`: the type's days plus its
     * seniority step for every `seniority_every_years` of service completed by
     * `$asOf`, or by the termination date if that comes first (LVR-ACC-07, a
     * leaver earns no step after leaving). Labour Proclamation 1156/2019
     * Art. 77(1): sixteen days in the first year, one more for every
     * additional two years. Which completed year earns the first step is the
     * type's own reading (LVR-ENT-03, `LeaveType::seniorityFirstStepFor()`):
     * `default + intdiv(max(0, completed years - reading), every) x extra`.
     * `$leaveYear` is only read when the type has a reading change pending.
     */
    public function yearlyEntitlement(Employee $employee, LeaveType $leaveType, Carbon $asOf, ?LeaveYear $leaveYear = null): float
    {
        $days = (float) $leaveType->default_days;
        $every = (int) $leaveType->seniority_every_years;
        $extra = (float) $leaveType->seniority_extra_days;

        if ($every > 0 && $extra > 0 && $employee->hire_date !== null) {
            $until = $employee->termination_date !== null && $employee->termination_date->lt($asOf) ? $employee->termination_date : $asOf;

            if ($employee->hire_date->lt($until)) {
                $completedYears = (int) $employee->hire_date->diffInYears($until);
                $reading = $leaveType->seniority_first_step_changes_from_year === null
                    ? (int) $leaveType->seniority_first_step_after_years
                    : $leaveType->seniorityFirstStepFor(($leaveYear ?? LeaveYear::forTenantId($employee->tenant_id))->yearOf($asOf));
                $days += intdiv(max(0, $completedYears - $reading), $every) * $extra;
            }
        }

        return $days;
    }

    /**
     * Months of leave year `$year`, up to and including `$throughMonth`, in
     * which `$employee` was employed: from the hire month (or the year's
     * first) to the leaving month (or `$throughMonth`). A part month counts
     * as a month.
     */
    public function monthsEmployed(Employee $employee, int $year, int $throughMonth, ?LeaveYear $leaveYear = null): int
    {
        $leaveYear ??= LeaveYear::forTenantId($employee->tenant_id);

        $first = 1;
        if ($employee->hire_date !== null) {
            $hired = $leaveYear->yearOf($employee->hire_date);
            if ($hired > $year) {
                return 0;
            }
            if ($hired === $year) {
                $first = $leaveYear->monthOf($employee->hire_date);
            }
        }

        $last = $throughMonth;
        if ($employee->termination_date !== null) {
            $left = $leaveYear->yearOf($employee->termination_date);
            if ($left < $year) {
                return 0;
            }
            if ($left === $year) {
                $last = min($last, $leaveYear->monthOf($employee->termination_date));
            }
        }

        return max(0, $last - $first + 1);
    }

    /** `$year` is a leave year (LeaveYear): Ethiopian for an organisation on that calendar. */
    public function getOrCreateBalance(Employee $employee, LeaveType $leaveType, int $year, ?LeaveYear $leaveYear = null): LeaveBalance
    {
        // An annual or one-time type takes its whole entitlement when the year's row is made, at the
        // leave year's last day (or the termination date if earlier): a step reached during the year
        // counts for the whole year (LVR-ACC-08, ruled 2026-12-01).
        $initialEntitlement = 0;
        if ($leaveType->accrual_type !== AccrualType::MONTHLY) {
            $leaveYear ??= LeaveYear::forTenantId($employee->tenant_id);
            $initialEntitlement = $this->yearlyEntitlement($employee, $leaveType, $leaveYear->monthEnds($year, 12), $leaveYear);
        }

        return LeaveBalance::firstOrCreate(
            [
                'tenant_id' => $employee->tenant_id,
                'employee_id' => $employee->id,
                'leave_type_id' => $leaveType->id,
                'year' => $year,
            ],
            [
                'entitled_days' => $initialEntitlement,
                'used_days' => 0,
                'carried_days' => 0,
                'pending_days' => 0,
            ]
        );
    }

    /**
     * What a monthly-accrual type has earned `$employee` by the end of `$month`
     * of leave year `$year`: the yearly entitlement of the whole leave year (a
     * step reached during it counts for all of it, LVR-ACC-07, counted to the
     * termination date if that is earlier), for the months they were employed so
     * far, to one decimal. The one
     * formula behind both the monthly run and the split of an imported balance
     * (importSplit).
     */
    public function monthlyTarget(Employee $employee, LeaveType $leaveType, int $year, int $month, LeaveYear $leaveYear): float
    {
        $months = $this->monthsEmployed($employee, $year, $month, $leaveYear);

        return round(
            $this->yearlyEntitlement($employee, $leaveType, $leaveYear->monthEnds($year, 12), $leaveYear) * $months / 12,
            1,
        );
    }

    /**
     * An opening balance imported for `$year` (LVR-ACC-10, Reading B): what to
     * write as entitled, and what to keep as the person's own days above it.
     * For a monthly-accrual type that is active and open to the person's
     * gender, in the current leave year, a figure above this month's target is
     * split: entitled becomes the target and the rest is the excess, so accrual
     * goes on month by month. A target of 0 splits too: the whole figure is
     * excess. Any other row is written as given, with no excess.
     *
     * @return array{0: float, 1: float} [entitled, excess]
     */
    public function importSplit(Employee $employee, LeaveType $leaveType, int $year, float $entitled, LeaveYear $leaveYear, Carbon $today): array
    {
        if (
            $leaveType->accrual_type !== AccrualType::MONTHLY
            || ! $leaveType->is_active
            || ! $leaveType->isAvailableForGender($employee->gender)
            || $year !== $leaveYear->yearOf($today)
        ) {
            return [$entitled, 0.0];
        }

        $target = $this->monthlyTarget($employee, $leaveType, $year, $leaveYear->monthOf($today), $leaveYear);

        return $entitled > $target ? [$target, round($entitled - $target, 1)] : [$entitled, 0.0];
    }

    public function accrueMonthly(int $tenantId): int
    {
        // Explicitly scoped for the same reason as carryForward() — the tenant
        // comes from the signature, not from ambient request state.
        $leaveTypes = LeaveType::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('accrual_type', AccrualType::MONTHLY)
            ->where('is_active', true)
            ->get();

        $accrued = 0;
        $leaveYear = LeaveYear::forTenantId($tenantId);
        $today = $leaveYear->today();
        $year = $leaveYear->yearOf($today);
        $currentMonth = $leaveYear->monthOf($today);

        // Accrual is for the months someone was employed this year, at the
        // entitlement their service has reached (monthlyTarget()). Until
        // 2026-10-20 every employee on the books accrued from January at the
        // base rate: a March hire was credited January and February, a leaver
        // went on accruing for good, and a ten-year employee accrued what a new
        // one did (blueprint assessment LV2, LV6).

        foreach ($leaveTypes as $leaveType) {
            $employees = Employee::query()
                ->withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->get();

            foreach ($employees as $employee) {
                if (! $leaveType->isAvailableForGender($employee->gender)) {
                    continue;
                }

                $months = $this->monthsEmployed($employee, $year, $currentMonth, $leaveYear);
                if ($months === 0) {
                    continue;
                }

                $targetEntitled = $this->monthlyTarget($employee, $leaveType, $year, $currentMonth, $leaveYear);

                $balance = $this->getOrCreateBalance($employee, $leaveType, $year, $leaveYear);

                // One statement, not a read and then an add: the database checks the
                // condition under the row's lock, so a second run in flight at the same
                // moment finds the target met and changes nothing. Two runs that both
                // read before either wrote each added the whole gap (IDEM-02). The
                // condition also keeps LVR-ACC-03: a balance above the target is left.
                // The query builder carries no tenant scope, so the statement names
                // tenant_id itself (root CLAUDE.md section 4), and it needs no scope bypass.
                $credited = DB::table('leave_balances')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $balance->getKey())
                    ->where('entitled_days', '<', $targetEntitled)
                    ->update(['entitled_days' => $targetEntitled, 'updated_at' => now()]);

                if ($credited > 0) {
                    $accrued++;
                }
            }
        }

        return $accrued;
    }

    public function carryForward(int $tenantId, int $fromYear, int $toYear): int
    {
        // Scoped explicitly rather than via the global scope: this runs from a
        // queued job, where the ambient tenant is whatever the job set — and
        // the caller names the tenant in the signature.
        $leaveTypes = LeaveType::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('carry_forward', true)
            ->where('is_active', true)
            ->get();

        $carried = 0;
        $leaveYear = LeaveYear::forTenantId($tenantId);

        foreach ($leaveTypes as $leaveType) {
            $balances = LeaveBalance::query()
                ->withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->where('leave_type_id', $leaveType->id)
                ->where('year', $fromYear)
                ->get();

            foreach ($balances as $balance) {
                $remaining = $balance->remainingDays();

                if ($remaining <= 0) {
                    continue;
                }

                $employee = Employee::withoutGlobalScope('tenant')
                    ->where('id', $balance->employee_id)
                    ->first();

                // Employee deleted since the balance was written — nothing to
                // carry into, and getOrCreateBalance() requires an Employee.
                if (! $employee) {
                    continue;
                }

                $newBalance = $this->getOrCreateBalance($employee, $leaveType, $toYear, $leaveYear);

                // The old row's lock first, then the new year's write: the order a
                // decision takes (raiseCarry), so a run and a decision serialise on the
                // old row. The remaining is read again under the lock; the first read
                // above only spares a row with nothing to carry the lock.
                $written = DB::transaction(function () use ($tenantId, $balance, $newBalance, $leaveType): bool {
                    $locked = DB::table('leave_balances')
                        ->where('tenant_id', $tenantId)
                        ->where('id', $balance->getKey())
                        ->lockForUpdate()
                        ->first();

                    if ($locked === null || $this->remainingOf($locked) <= 0) {
                        return false;
                    }

                    DB::table('leave_balances')
                        ->where('tenant_id', $tenantId)
                        ->where('id', $newBalance->getKey())
                        ->update([
                            'carried_days' => $this->carryOf($this->remainingOf($locked), $leaveType),
                            'updated_at' => now(),
                        ]);

                    return true;
                });

                if (! $written) {
                    continue;
                }

                $carried++;
            }
        }

        return $carried;
    }

    /**
     * Before the transaction of a rejection, a cancellation or a recall of a
     * request charged to the year just ended (LVR-CARRY-05): says whether the
     * carry into the current year may rise, and makes sure the next year's row
     * exists. `$freedDays` is what the decision gives back to the old year.
     *
     * Returns null, and creates nothing, unless the type carries forward and is
     * active, the request is charged to the year just ended of this
     * organisation's leave year, its balance exists, and something would remain
     * to carry once the days are back. The row is created here, outside any
     * transaction: `firstOrCreate()` inside an outer REPEATABLE READ transaction
     * can miss a row another request has just made (BASELINE 25by).
     */
    public function planCarryRaise(LeaveRequest $leaveRequest, float $freedDays): ?CarryRaise
    {
        $type = $leaveRequest->leaveType;
        $employee = $leaveRequest->employee;
        if ($type === null || $employee === null || ! $type->carry_forward || ! $type->is_active) {
            return null;
        }

        $leaveYear = LeaveYear::forTenantId((int) $leaveRequest->tenant_id);
        $year = $leaveYear->yearOf($leaveRequest->start_date);
        if ($year + 1 !== $leaveYear->current()) {
            return null;
        }

        $old = LeaveBalance::query()
            ->where('tenant_id', $leaveRequest->tenant_id)
            ->where('employee_id', $leaveRequest->employee_id)
            ->where('leave_type_id', $leaveRequest->leave_type_id)
            ->where('year', $year)
            ->first();

        if ($old === null || round($old->remainingDays() + $freedDays, 1) <= 0) {
            return null;
        }

        $new = $this->getOrCreateBalance($employee, $type, $year + 1, $leaveYear);

        return new CarryRaise((int) $old->tenant_id, (int) $old->getKey(), (int) $new->getKey(), $type);
    }

    /**
     * Raises the carry into the next year to what the old year now leaves, if that
     * is more than it holds. Runs inside the transaction that gave the days back,
     * after the request and then the old year's row are locked, so a failure rolls
     * the decision back and a retry works; the next year's row is written last, by
     * one conditional statement. It never lowers a carry: an import or the
     * first-week run may already have set a higher figure.
     */
    public function raiseCarry(CarryRaise $plan): void
    {
        $locked = DB::table('leave_balances')
            ->where('tenant_id', $plan->tenantId)
            ->where('id', $plan->oldBalanceId)
            ->lockForUpdate()
            ->first();

        if ($locked === null) {
            return;
        }

        $remaining = $this->remainingOf($locked);
        if ($remaining <= 0) {
            return;
        }

        $carry = $this->carryOf($remaining, $plan->type);

        DB::table('leave_balances')
            ->where('tenant_id', $plan->tenantId)
            ->where('id', $plan->newBalanceId)
            ->where('carried_days', '<', $carry)
            ->update(['carried_days' => $carry, 'updated_at' => now()]);
    }

    /**
     * Entitled plus carried plus the imported excess, less used and pending, to
     * one decimal, from a raw row. The excess is in it: without it the year-end
     * carry and the late-decision raise would carry too little.
     */
    private function remainingOf(object $row): float
    {
        return round(
            (float) $row->entitled_days + (float) $row->carried_days
                + (float) ($row->imported_excess_days ?? 0)
                - (float) $row->used_days - (float) $row->pending_days,
            1,
        );
    }

    /** The smaller of what is left and the type's cap, if it has one. */
    private function carryOf(float $remaining, LeaveType $type): float
    {
        return $type->max_carry_days !== null
            ? min($remaining, (float) $type->max_carry_days)
            : $remaining;
    }

    public function adjustBalance(Employee $employee, LeaveType $leaveType, float $adjustment, int $year): LeaveBalance
    {
        $balance = $this->getOrCreateBalance($employee, $leaveType, $year);
        $balance->increment('entitled_days', $adjustment);

        return $balance->fresh();
    }
}
