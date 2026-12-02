<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Enums\LeaveStatus;
use App\Models\AuditLog;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\LeaveApprovedNotification;
use App\Notifications\LeaveRejectedNotification;
use App\Services\Approval\ApprovalEngine;
use App\Services\CurrentTenant;
use App\Services\Payroll\PayrollPeriodLock;
use App\Support\ApprovalRefusal;
use App\Traits\DispatchesWebhooks;
use App\Traits\SendsNotifications;
use Illuminate\Support\Facades\DB;

/**
 * Approving or rejecting a leave request — the one implementation behind both
 * `LeaveRequestController` and the batch approval centre.
 *
 * The batch path used to carry its own copy, and the copy had drifted: no team
 * check, no self-approval guard, a bare user id appended to `approved_by`
 * where the single path writes `{user_id, role, at}`, and no webhook. Callers
 * authorise through `LeaveRequestPolicy::approve` first; this class owns what
 * happens once that has passed.
 */
class LeaveDecisionService
{
    use DispatchesWebhooks, SendsNotifications;

    public function __construct(
        private readonly ApprovalEngine $engine,
        private readonly LeaveBalanceService $balances,
        private readonly SickLeaveTiers $sickLeave,
        private readonly ProbationDays $probation,
    ) {}

    /** The state checks that follow authorisation, or null when the decision may go ahead. */
    public function refusal(LeaveRequest $leaveRequest, User $by, bool $approving): ?ApprovalRefusal
    {
        if ($leaveRequest->status !== LeaveStatus::PENDING) {
            return ApprovalRefusal::notPending(__('leave.not_pending'));
        }

        if ($approving && $by->employee_id && $by->employee_id === $leaveRequest->employee_id) {
            return ApprovalRefusal::selfApproval(__('leave.cannot_approve_own'));
        }

        // Nor the person who filed it for someone else: HR may record an
        // unpaid or excused day on an employee's behalf, which payroll acts
        // on, so filing and approving are two people's acts, as for
        // corrections.
        if ($approving && $this->engine->filedForBy($leaveRequest) === $by->id) {
            return ApprovalRefusal::selfApproval(__('leave.cannot_approve_filed'));
        }

        // Unpaid leave is a deduction. Approved for days already paid in an
        // approved run, it changed no payslip and no later run picked it up,
        // so the employee kept pay the decision said to deduct (A-Z review
        // E-03). As for attendance, the run is voided and reprocessed first.
        // Art. 85 sick leave too, though a paid type: a day can fall at half
        // or no pay, and each one moves the tier of every sick day after it,
        // so a late full-pay day changes later deductions (known issue K-46).
        // Other paid leave recorded late moves no pay and stays open.
        $movesPay = $leaveRequest->leaveType?->is_paid === false || $leaveRequest->leaveType?->follows_art85 === true;
        if ($approving
            && $movesPay
            && app(PayrollPeriodLock::class)->anyClosed($leaveRequest->employee_id, $leaveRequest->start_date, $leaveRequest->end_date)) {
            return ApprovalRefusal::payrollPeriodClosed(__('leave.payroll_period_closed'));
        }

        // A request filed inside probation that now runs across its last day (the date moved
        // since): refused, as it would have been when filed. HR files it as two requests.
        if ($approving && $this->judgeAtApproval($leaveRequest)['spans']) {
            return ApprovalRefusal::sickSpansProbation(__('leave.sick_spans_probation'));
        }

        if (! $this->engine->isCurrentApprover($leaveRequest, $by, $approving)) {
            return ApprovalRefusal::notCurrentApprover(__('approval.not_current_approver'));
        }

        return null;
    }

    public function approve(LeaveRequest $leaveRequest, User $by): void
    {
        // Decided once. The request is read again under a lock, so two
        // approvers in the same second (or an approval racing the employee's
        // cancel) cannot both pass the pending check: the days were taken
        // from the balance twice (A-Z review E-01).
        $decided = DB::transaction(function () use ($leaveRequest, $by): bool {
            $locked = LeaveRequest::query()->whereKey($leaveRequest->getKey())->lockForUpdate()->first();
            if ($locked === null || $locked->status !== LeaveStatus::PENDING) {
                return false;
            }

            // A chain with steps still to go records this one and stays pending.
            if (! $this->engine->approve($locked, $by)) {
                return false;
            }

            $chain = $locked->approved_by ?? [];
            $chain[] = [
                'user_id' => $by->id,
                'role' => $by->role->value,
                'at' => now()->toIso8601String(),
            ];

            // Probation is judged again with the facts of this moment (the setting and its start day, the
            // probation date, the 60th working day, the status); the result is what is stored. The column is
            // written only when the value changes, so a request that never had a tag never names it.
            $attributes = ['approved_by' => $chain, 'status' => LeaveStatus::APPROVED];
            $tag = $this->judgeAtApproval($locked)['tag'];
            if ($locked->statutory_tag !== $tag) {
                $attributes['statutory_tag'] = $tag;
            }
            $locked->update($attributes);

            // The month of the sick period this opens, written once and never moved (LVR-SICK-07).
            if ($locked->leaveType?->follows_art85 === true && $locked->employee !== null) {
                $this->sickLeave->freeze($locked->employee);
            }

            $balance = $this->balanceOf($locked);

            if ($balance) {
                $balance->decrement('pending_days', (float) $locked->days);
                $balance->increment('used_days', (float) $locked->days);
            }

            return true;
        });

        $leaveRequest->refresh();

        if (! $decided) {
            return;
        }

        AuditLog::record('leave.approved', $leaveRequest, [
            'approved_by' => $by->id,
        ]);
        $this->webhook($leaveRequest->employee->tenant_id, 'leave.approved', [
            'public_id' => $leaveRequest->public_id,
            'employee_name' => $leaveRequest->employee->name,
        ]);

        $this->notify(
            $this->userOf($leaveRequest->employee),
            new LeaveApprovedNotification($leaveRequest),
        );
    }

    public function reject(LeaveRequest $leaveRequest, User $by, string $reason): void
    {
        // Before the transaction (see planCarryRaise): the days a rejection gives
        // back to the year just ended raise that year's carry, in the same
        // transaction, so the decision and the carry stand or fall together.
        $carry = $leaveRequest->status === LeaveStatus::PENDING
            ? $this->balances->planCarryRaise($leaveRequest, (float) $leaveRequest->days)
            : null;

        $decided = DB::transaction(function () use ($leaveRequest, $by, $reason, $carry): bool {
            $locked = LeaveRequest::query()->whereKey($leaveRequest->getKey())->lockForUpdate()->first();
            if ($locked === null || $locked->status !== LeaveStatus::PENDING) {
                return false;
            }

            $this->engine->reject($locked, $by, $reason);

            $locked->update([
                'status' => LeaveStatus::REJECTED,
                'rejected_by' => $by->id,
                'rejected_reason' => $reason,
            ]);

            $balance = $this->balanceOf($locked);

            if ($balance) {
                $balance->decrement('pending_days', (float) $locked->days);

                if ($carry !== null) {
                    $this->balances->raiseCarry($carry);
                }
            }

            return true;
        });

        $leaveRequest->refresh();

        if (! $decided) {
            return;
        }

        AuditLog::record('leave.rejected', $leaveRequest, [
            'rejected_by' => $by->id,
            'reason' => $reason,
        ]);
        $this->webhook($leaveRequest->employee->tenant_id, 'leave.rejected', [
            'public_id' => $leaveRequest->public_id,
            'employee_name' => $leaveRequest->employee->name,
            'reason' => $reason,
        ]);

        $this->notify(
            $this->userOf($leaveRequest->employee),
            new LeaveRejectedNotification($leaveRequest),
        );
    }

    /** @return array{tag: string|null, spans: bool} */
    private function judgeAtApproval(LeaveRequest $leaveRequest): array
    {
        $employee = $leaveRequest->employee;
        if ($employee === null || $leaveRequest->leaveType?->follows_art85 !== true) {
            return ['tag' => null, 'spans' => false];
        }
        $tenant = app(CurrentTenant::class)->tenantFor($leaveRequest->tenant_id) ?? Tenant::query()->findOrFail($leaveRequest->tenant_id);

        return $this->probation->judge($employee, $tenant, $leaveRequest->leaveType, $leaveRequest->start_date, $leaveRequest->end_date);
    }

    private function balanceOf(LeaveRequest $leaveRequest): ?LeaveBalance
    {
        return LeaveBalance::query()
            ->where('employee_id', $leaveRequest->employee_id)
            ->where('leave_type_id', $leaveRequest->leave_type_id)
            ->where('year', LeaveYear::forTenantId($leaveRequest->tenant_id)->yearOf($leaveRequest->start_date))
            ->first();
    }
}
