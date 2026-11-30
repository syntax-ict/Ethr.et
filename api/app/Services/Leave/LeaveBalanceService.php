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
     * `$asOf`. Labour Proclamation 1156/2019 Art. 77(1): sixteen days in the
     * first year, one more for every additional two years.
     */
    public function yearlyEntitlement(Employee $employee, LeaveType $leaveType, Carbon $asOf): float
    {
        $days = (float) $leaveType->default_days;
        $every = (int) $leaveType->seniority_every_years;
        $extra = (float) $leaveType->seniority_extra_days;

        if ($every > 0 && $extra > 0 && $employee->hire_date !== null && $employee->hire_date->lt($asOf)) {
            $completedYears = (int) $employee->hire_date->diffInYears($asOf);
            $days += intdiv($completedYears, $every) * $extra;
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
        $initialEntitlement = $leaveType->accrual_type === AccrualType::MONTHLY
            ? 0
            : $this->yearlyEntitlement($employee, $leaveType, ($leaveYear ?? LeaveYear::forTenantId($employee->tenant_id))->starts($year));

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
     * What a monthly type has accrued by the end of `$month` of leave year `$year`
     * for `$employee`: the yearly entitlement at that month's end, times the
     * months employed, over twelve, to one decimal. The one formula behind
     * accrual and behind the split of an imported balance (LVR-ACC-10); 0 for a
     * person who was not employed in any of those months.
     */
    public function monthlyTarget(Employee $employee, LeaveType $leaveType, int $year, int $month, LeaveYear $leaveYear): float
    {
        $months = $this->monthsEmployed($employee, $year, $month, $leaveYear);

        if ($months === 0) {
            return 0.0;
        }

        return round($this->yearlyEntitlement($employee, $leaveType, $leaveYear->monthEnds($year, $month)) * $months / 12, 1);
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
        // entitlement their service has reached. Until 2026-10-20 every
        // employee on the books accrued from January at the base rate: a
        // March hire was credited January and February, a leaver went on
        // accruing for good, and a ten-year employee accrued what a new one
        // did (blueprint assessment LV2, LV6).

        foreach ($leaveTypes as $leaveType) {
            $employees = Employee::query()
                ->withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->get();

            foreach ($employees as $employee) {
                if (! $leaveType->isAvailableForGender($employee->gender)) {
                    continue;
                }

                if ($this->monthsEmployed($employee, $year, $currentMonth, $leaveYear) === 0) {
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

                // The old row's lock first, then the new year's write: the order a late
                // decision takes (recarry), so a run and a decision serialise on the
                // old row. The remaining is read again under the lock; the first read
                // above only spares a row with nothing to carry the lock.
                DB::transaction(function () use ($tenantId, $balance, $newBalance, $leaveType): void {
                    $locked = DB::table('leave_balances')
                        ->where('tenant_id', $tenantId)
                        ->where('id', $balance->getKey())
                        ->lockForUpdate()
                        ->first();

                    if ($locked === null || $this->remainingOf($locked) <= 0) {
                        return;
                    }

                    DB::table('leave_balances')
                        ->where('tenant_id', $tenantId)
                        ->where('id', $newBalance->getKey())
                        ->update([
                            'carried_days' => $this->carryOf($this->remainingOf($locked), $leaveType),
                            'updated_at' => now(),
                        ]);
                });

                $carried++;
            }
        }

        return $carried;
    }

    /**
     * A late decision on the year just ended (LVR-CARRY-05): a request that was
     * pending on the last day and is now rejected or cancelled, or approved
     * leave of that year that was recalled, gives days back, so the carry into
     * the current year is recomputed. It is only ever raised: an import, or the
     * first-week run, may already have set a higher figure, and a recomputation
     * exists to give days back, not to take them. Only the year just ended is
     * recomputed; an older year has nothing to carry into.
     *
     * Call it after the transaction that moved the balance has committed.
     */
    public function recarry(LeaveBalance $old, LeaveType $type, Employee $employee, LeaveYear $leaveYear): void
    {
        if (! $type->carry_forward || ! $type->is_active || $old->year + 1 !== $leaveYear->current()) {
            return;
        }

        $tenantId = (int) $old->tenant_id;

        // Before any transaction: firstOrCreate inside an outer REPEATABLE READ
        // transaction can miss a row another request has just made (BASELINE 25by).
        $newBalance = $this->getOrCreateBalance($employee, $type, $old->year + 1, $leaveYear);

        DB::transaction(function () use ($tenantId, $old, $type, $newBalance): void {
            $locked = DB::table('leave_balances')
                ->where('tenant_id', $tenantId)
                ->where('id', $old->getKey())
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                return;
            }

            $remaining = $this->remainingOf($locked);
            if ($remaining <= 0) {
                return;
            }

            $carry = $this->carryOf($remaining, $type);

            // One conditional statement: the database compares under the row's lock.
            DB::table('leave_balances')
                ->where('tenant_id', $tenantId)
                ->where('id', $newBalance->getKey())
                ->where('carried_days', '<', $carry)
                ->update(['carried_days' => $carry, 'updated_at' => now()]);
        });
    }

    /** `recarry()` for the balance a leave request was charged to, if it has one. */
    public function recarryFor(LeaveRequest $leaveRequest): void
    {
        $employee = $leaveRequest->employee;
        $type = $leaveRequest->leaveType;
        if ($employee === null || $type === null) {
            return;
        }

        $leaveYear = LeaveYear::forTenantId((int) $leaveRequest->tenant_id);

        $old = LeaveBalance::query()
            ->where('tenant_id', $leaveRequest->tenant_id)
            ->where('employee_id', $leaveRequest->employee_id)
            ->where('leave_type_id', $leaveRequest->leave_type_id)
            ->where('year', $leaveYear->yearOf($leaveRequest->start_date))
            ->first();

        if ($old !== null) {
            $this->recarry($old, $type, $employee, $leaveYear);
        }
    }

    /** Entitled plus carried less used and pending, to one decimal, from a raw row. */
    private function remainingOf(object $row): float
    {
        return round(
            (float) $row->entitled_days + (float) $row->carried_days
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
