<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Enums\AttendanceStatus;
use App\Enums\ExpectedDay;
use App\Enums\LeaveStatus;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\Approval\DecidableApprovals;
use App\Services\Attendance\AbsenceWindow;
use App\Services\Attendance\ExpectedDays;
use App\Services\CurrentTenant;
use App\Support\TenantTime;
use Carbon\Carbon;

final class ManagerDashboardService
{
    public function assemble(User $user): array
    {
        $employee = $user->employee;
        $teamIds = $this->getTeamEmployeeIds($employee);

        return [
            'team_attendance' => $this->attendanceToday($teamIds),
            'pending_approvals' => $this->pendingApprovalsCount($user),
            'team_on_leave' => $this->teamOnLeaveThisWeek($teamIds),
            'team_size' => count($teamIds),
        ];
    }

    private function getTeamEmployeeIds($employee): array
    {
        if (! $employee) {
            return [];
        }

        return Employee::query()
            ->where('supervisor_id', $employee->id)
            ->pluck('id')
            ->toArray();
    }

    /**
     * Present, absent and late today among the given employees. Shared with
     * the department view, so a department head and a supervisor count a day
     * the same way. A record counts as present only when it is attended
     * (AR-ABS-10: not voided, holding a punch), and nobody is absent before
     * the attendance start date (AR-ABS-11).
     *
     * @param  list<int>  $teamIds
     * @return array{present: int, absent: int, late: int}
     */
    public function attendanceToday(array $teamIds): array
    {
        if (empty($teamIds)) {
            return ['present' => 0, 'absent' => 0, 'late' => 0];
        }

        $tenant = app(CurrentTenant::class)->get();
        $today = TenantTime::today($tenant);

        $records = AttendanceRecord::query()
            ->whereIn('employee_id', $teamIds)
            ->whereDate('date', $today->format('Y-m-d'))
            ->attended()
            ->get();

        $present = $records->pluck('employee_id')->unique()->count();
        $late = $records->where('status', AttendanceStatus::LATE)->count();

        // Team size minus present counted leavers, approved leave, holidays
        // and rest days as absent. Only a workday with no record is one.
        $checkedIn = array_flip($records->pluck('employee_id')->all());
        $absent = 0;
        if (app(AbsenceWindow::class)->countsOn((int) $tenant?->id, $today->format('Y-m-d'))) {
            foreach (app(ExpectedDays::class)->onDate(Employee::query()->whereIn('id', $teamIds)->get(), $today) as $id => $kind) {
                if ($kind === ExpectedDay::WORKDAY && ! isset($checkedIn[$id])) {
                    $absent++;
                }
            }
        }

        return [
            'present' => $present,
            'absent' => $absent,
            'late' => $late,
        ];
    }

    /**
     * Exactly what the approvals queue lists for this user (audit N63): the
     * count was pending leave from direct reports only, so HR and branch- or
     * department-scoped approvers saw "All caught up!" while the queue had
     * items, and corrections and profile changes were never counted.
     *
     * @return array{leave: int, correction: int, profile_update: int, total: int}
     */
    private function pendingApprovalsCount(User $user): array
    {
        return app(DecidableApprovals::class)->counts($user);
    }

    private function teamOnLeaveThisWeek(array $teamIds): array
    {
        if (empty($teamIds)) {
            return [];
        }

        $weekStart = Carbon::now()->startOfWeek();
        $weekEnd = Carbon::now()->endOfWeek();

        return LeaveRequest::query()
            ->whereIn('employee_id', $teamIds)
            ->where('status', LeaveStatus::APPROVED)
            ->where('start_date', '<=', $weekEnd)
            ->where('end_date', '>=', $weekStart)
            ->with('employee:id,name')
            ->get()
            ->map(fn ($lr) => [
                'employee_name' => $lr->employee?->name,
                'start_date' => $lr->start_date->format('Y-m-d'),
                'end_date' => $lr->end_date->format('Y-m-d'),
            ])
            ->all();
    }
}
