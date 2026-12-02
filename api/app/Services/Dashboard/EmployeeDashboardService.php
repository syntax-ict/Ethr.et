<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Models\AttendanceRecord;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\OnboardingProgress;
use App\Models\PayrollEntry;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\Attendance\DayLatenessCap;
use App\Services\Attendance\DayMinutes;
use App\Services\Attendance\DayReading;
use App\Services\CurrentTenant;
use App\Services\Leave\LeaveYear;
use App\Services\Leave\SickLeaveTiers;
use App\Support\TenantTime;
use Carbon\Carbon;

final class EmployeeDashboardService
{
    public function assemble(User $user): array
    {
        $employee = $user->employee;
        $tenantId = $employee?->tenant_id ?? $user->tenant_id;

        return [
            'attendance_today' => $this->todayAttendance($employee),
            'leave_balances' => $this->leaveBalances($employee),
            'latest_payslip' => $this->latestPayslip($employee),
            'upcoming_holidays' => $this->upcomingHolidays($tenantId),
            'pending_approvals' => 0,
            'tenant_summary' => $this->tenantSummary($tenantId),
            'onboarding_complete' => $this->isOnboardingComplete($tenantId),
        ];
    }

    // $tenantId is nullable for the same reason $employee is: a super admin has
    // neither an employee profile nor a tenant, and this endpoint carries no
    // gate, so it is reachable by one. The rest of this class already degrades
    // to null/empty rather than failing, so these do too — previously a super
    // admin hitting the employee dashboard got a 500 out of upcomingHolidays().
    private function tenantSummary(?int $tenantId): array
    {
        if ($tenantId === null) {
            return ['employee_count' => 0, 'department_count' => 0, 'branch_count' => 0];
        }

        return [
            'employee_count' => Employee::where('tenant_id', $tenantId)->count(),
            'department_count' => Department::where('tenant_id', $tenantId)->count(),
            'branch_count' => Branch::where('tenant_id', $tenantId)->count(),
        ];
    }

    private function isOnboardingComplete(?int $tenantId): bool
    {
        if ($tenantId === null) {
            return false;
        }

        $progress = OnboardingProgress::where('tenant_id', $tenantId)->first();

        return $progress?->completed_at !== null;
    }

    private function todayAttendance($employee): ?array
    {
        if (! $employee) {
            return null;
        }

        // From the work date read as a day, the day's own minutes from all its attended records, read from an
        // earlier record's check-out as the timesheet does (R6); before it, the query and the record as ever.
        if (app(DayReading::class)->appliesOn(Carbon::today()->format('Y-m-d'))) {
            return $this->todayAsDay($employee);
        }

        $record = AttendanceRecord::query()
            ->where('employee_id', $employee->id)
            ->whereDate('date', Carbon::today())
            ->first();

        if (! $record) {
            return ['status' => 'not_checked_in'];
        }

        return [
            'status' => $record->check_out ? 'checked_out' : 'checked_in',
            'check_in' => $record->check_in,
            'check_out' => $record->check_out,
            'worked_minutes' => $record->check_out
                ? (int) Carbon::parse($record->check_in)->diffInMinutes(Carbon::parse($record->check_out))
                : null,
        ];
    }

    private function todayAsDay(Employee $employee): array
    {
        $today = AttendanceRecord::query()
            ->where('tenant_id', $employee->tenant_id)
            ->where('employee_id', $employee->id)
            ->whereDate('date', Carbon::today())
            ->attended()
            ->orderBy('check_in')
            ->orderBy('id')
            ->with('shift')
            ->get();
        $record = $today->first();

        if (! $record) {
            return ['status' => 'not_checked_in'];
        }

        $clip = app(DayLatenessCap::class)->clipFor((int) $employee->tenant_id, (int) $employee->id, Carbon::today()->format('Y-m-d'));
        $day = app(DayMinutes::class)->read($today, TenantTime::zone(app(CurrentTenant::class)->get()), true, $clip);

        return [
            'status' => $record->check_out ? 'checked_out' : 'checked_in',
            'check_in' => $record->check_in,
            'check_out' => $record->check_out,
            'worked_minutes' => $day['settled'] ? (int) $day['worked'] : null,
        ];
    }

    private function leaveBalances($employee): array
    {
        if (! $employee) {
            return [];
        }

        return LeaveBalance::query()
            ->where('employee_id', $employee->id)
            ->where('year', LeaveYear::forTenantId($employee->tenant_id)->current())
            ->whereHas('leaveType', fn ($q) => $q->where('kind', 'leave'))
            ->with('leaveType')
            ->orderByRaw('(entitled_days + carried_days + imported_excess_days) desc')
            ->limit(3)
            ->get()
            ->map(fn ($b) => [
                'type' => $b->leaveType?->name,
                'type_am' => $b->leaveType?->name_am,
                'entitled' => round((float) $b->entitled_days + (float) $b->carried_days + (float) $b->imported_excess_days, 1),
                'used' => (float) $b->used_days,
                'remaining' => $b->remainingDays(),
                'sick_leave' => $this->sickLeave($b, $employee),
            ])
            ->all();
    }

    /**
     * Where the person stands in the twelve months of an Art. 85 sick type,
     * in place of a remainder a long illness drives below zero (K-50).
     *
     * @return array{days_taken: int, days_allowed: int, period_start: string|null, period_end: string|null, next_tier: string, month_days: int}|null
     */
    private function sickLeave(LeaveBalance $balance, Employee $employee): ?array
    {
        if ($balance->leaveType?->follows_art85 !== true) {
            return null;
        }

        return app(SickLeaveTiers::class)->standingToday($employee, $balance->leaveType);
    }

    private function latestPayslip($employee): ?array
    {
        if (! $employee) {
            return null;
        }

        // Approved runs only, as /payslips/my (audit N8): a calculated run is
        // finance's draft — a void and reprocess can change every figure — and
        // this tile showed its net pay to the employee before approval.
        //
        // The run's dates travel with the stored label so the tile can name
        // the month in the reader's calendar and language, as /payroll does:
        // `period_label` is written once in English Gregorian ("September
        // 2026"), which an Ethiopian-calendar reader saw beside Meskerem
        // everywhere else (dashboard review, 2026-11-03).
        $entry = PayrollEntry::query()
            ->where('employee_id', $employee->id)
            ->whereHas('payrollRun', fn ($query) => $query->whereIn('status', PayrollRun::RELEASED_STATUSES))
            ->with('payrollRun')
            ->orderByDesc('created_at')
            ->first();

        if (! $entry) {
            return null;
        }

        return [
            'period' => $entry->payrollRun?->period_label,
            'period_start' => $entry->payrollRun?->period_start?->toDateString(),
            'period_end' => $entry->payrollRun?->period_end?->toDateString(),
            'net_cents' => $entry->net_cents,
            'gross_cents' => $entry->gross_cents,
        ];
    }

    private function upcomingHolidays(?int $tenantId): array
    {
        if ($tenantId === null) {
            return [];
        }

        return Holiday::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->whereDate('date', '>=', Carbon::today())
            ->orderBy('date')
            ->limit(3)
            ->get()
            // name_am ships alongside name so an Amharic UI can render the Amharic
            // holiday name. HolidayService already stores both ("Ethiopian New Year
            // (Enkutatash)" / "እንቁጣጣሽ"); dropping it here was why the Ethiopian
            // calendar — the product's signature feature — read in English.
            ->map(fn ($h) => [
                'name' => $h->name,
                'name_am' => $h->name_am,
                'date' => $h->date->format('Y-m-d'),
            ])
            ->all();
    }
}
