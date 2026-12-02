<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Approval;

use App\Enums\ProfileUpdateStatus;
use App\Exceptions\ImpersonationRestricted;
use App\Http\Controllers\Controller;
use App\Http\Requests\Approval\BatchApprovalRequest;
use App\Models\ApprovalInstance;
use App\Models\AttendanceCorrection;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\ProfileUpdateRequest;
use App\Models\User;
use App\Services\Approval\DecidableApprovals;
use App\Services\Attendance\CorrectionDecisionService;
use App\Services\Attendance\OvertimeDecisionService;
use App\Services\Auth\ImpersonationToken;
use App\Services\Leave\LeaveDecisionService;
use App\Services\Profile\ProfileUpdateRequestService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ApprovalController extends Controller
{
    public function __construct(
        private readonly ProfileUpdateRequestService $profileUpdates,
        private readonly LeaveDecisionService $leaveDecisions,
        private readonly CorrectionDecisionService $correctionDecisions,
        private readonly OvertimeDecisionService $overtimeDecisions,
        private readonly DecidableApprovals $approvals,
    ) {}

    public function pending(Request $request): JsonResponse
    {
        Gate::authorize('leave.viewTeam');

        $user = $request->user();

        $items = [];

        // Each kind lists exactly what the caller may decide: the approve
        // permission, the subject inside the caller's org scope (the rule
        // LeaveRequestPolicy::approve and AttendanceCorrectionPolicy::decide
        // apply), and never the caller's own request, which they cannot
        // approve. It used to list direct reports only, so HR and branch- or
        // department-scoped approvers saw a fraction of what they could decide.
        $leaveRequests = $this->approvals->leave($user)
            ->with('employee:id,name,public_id', 'leaveType:id,name,name_am', 'approvalInstance')
            ->orderByDesc('created_at')
            ->get();

        // Summaries follow the request's language (SetLocale): they were
        // English strings, shown as-is on the Amharic screen, and the leave
        // type's own Amharic name went unused (audit N81).
        $amharic = app()->getLocale() === 'am';

        foreach ($leaveRequests as $lr) {
            $type = ($amharic ? $lr->leaveType?->name_am : null)
                ?? $lr->leaveType?->name
                ?? __('approval.leave');

            // The dates travel as calendar dates beside the summary, so the
            // queue can name them in the reader's own calendar: the summary's
            // "Nov 09 - Nov 12" sat under a submitted-on date of Tikimt 24
            // (dashboard review, 2026-11-03, PR 12).
            $items[] = [
                'type' => 'leave',
                'public_id' => $lr->public_id,
                'employee_name' => $lr->employee?->name,
                'employee_public_id' => $lr->employee?->public_id,
                'summary' => __('approval.leave_summary', [
                    'type' => $type,
                    'from' => $lr->start_date->translatedFormat('M d'),
                    'to' => $lr->end_date->translatedFormat('M d'),
                ]),
                'leave_type' => $lr->leaveType === null ? null : [
                    'name' => $lr->leaveType->name,
                    'name_am' => $lr->leaveType->name_am,
                ],
                'from' => $lr->start_date->toDateString(),
                'to' => $lr->end_date->toDateString(),
                'submitted_at' => $lr->created_at,
                'step' => $this->approvalOf($lr)->current_position ?? 1,
                'steps' => $this->approvalOf($lr)?->stepCount() ?? 1,
            ];
        }

        if (class_exists(AttendanceCorrection::class)) {
            $corrections = $this->approvals->corrections($user)
                ->with('employee:id,name,public_id', 'attendanceRecord:id,date', 'approvalInstance')
                ->orderByDesc('created_at')
                ->get();

            foreach ($corrections as $c) {
                // A correction has no `date` of its own — it is the corrected
                // record's. Reading `$c->date` threw on null, so one pending
                // correction in the team turned this whole endpoint into a 500.
                $date = $c->attendanceRecord?->date;

                $items[] = [
                    'type' => 'correction',
                    'public_id' => $c->public_id,
                    'employee_name' => $c->employee?->name,
                    'employee_public_id' => $c->employee?->public_id,
                    'summary' => __('approval.correction_summary', [
                        'date' => $date?->translatedFormat('M d') ?? '—',
                    ]),
                    'date' => $date?->toDateString(),
                    'submitted_at' => $c->created_at,
                    'step' => $this->approvalOf($c)->current_position ?? 1,
                    'steps' => $this->approvalOf($c)?->stepCount() ?? 1,
                ];
            }
        }

        $overtimeRequests = $this->approvals->overtime($user)
            ->with('employee:id,name,public_id', 'approvalInstance')
            ->orderByDesc('created_at')
            ->get();

        foreach ($overtimeRequests as $ot) {
            $items[] = [
                'type' => 'overtime',
                'public_id' => $ot->public_id,
                'employee_name' => $ot->employee?->name,
                'employee_public_id' => $ot->employee?->public_id,
                'summary' => __('approval.overtime_summary', [
                    'date' => $ot->date->translatedFormat('M d'),
                    'hours' => round($ot->planned_minutes / 60, 1),
                ]),
                'date' => $ot->date->toDateString(),
                'hours' => round($ot->planned_minutes / 60, 1),
                'submitted_at' => $ot->created_at,
                'step' => $this->approvalOf($ot)->current_position ?? 1,
                'steps' => $this->approvalOf($ot)?->stepCount() ?? 1,
            ];
        }

        // Profile-update requests are reviewed by HR (`employee.update`), not by the
        // submitter's supervisor, so they are not filtered by org scope — a
        // reviewer without that permission simply sees none.
        if ($user->hasPermission('employee.update')) {
            $profileUpdates = $this->approvals->profileUpdates($user)
                ->with('employee:id,name,public_id', 'approvalInstance')
                ->orderByDesc('created_at')
                ->get();

            foreach ($profileUpdates as $pu) {
                $items[] = [
                    'type' => 'profile_update',
                    'public_id' => $pu->public_id,
                    'employee_name' => $pu->employee?->name,
                    'employee_public_id' => $pu->employee?->public_id,
                    // The delta, not just the field name — approving a bank-account
                    // change is a decision about the values, and a reviewer who has
                    // to open another screen to see them will approve blind.
                    'summary' => __('approval.profile_update_summary', [
                        'field' => str_replace('_', ' ', $pu->field_name),
                        'old' => $this->displayValue($pu, $pu->old_value, $user) ?? '—',
                        'new' => $this->displayValue($pu, $pu->new_value, $user) ?? '—',
                    ]),
                    'submitted_at' => $pu->created_at,
                    'step' => $this->approvalOf($pu)->current_position ?? 1,
                    'steps' => $this->approvalOf($pu)?->stepCount() ?? 1,
                ];
            }
        }

        usort($items, fn ($a, $b) => $b['submitted_at'] <=> $a['submitted_at']);

        return response()->json([
            'items' => $items,
            'total' => count($items),
        ]);
    }

    public function batch(BatchApprovalRequest $request): JsonResponse
    {
        // Each item is authorised on its own below, with the ability its single
        // endpoint checks. This only turns away a caller who could decide none
        // of the three kinds.
        if (Gate::none(['leave.approve', 'correction.approve', 'employee.update', 'overtime.approve'])) {
            throw new AuthorizationException;
        }

        $this->refuseBankChangesInSupportSession($request->input('actions'));

        return response()->json(['results' => $this->decideAll($request->input('actions'), $request->user())]);
    }

    /**
     * Decided one item at a time, so a refusal part way through would leave
     * the items before it applied and still answer 403. A support session is
     * refused for the whole batch, before any item is decided, when one of
     * them approves a bank change.
     *
     * @param  array<int, array<string, mixed>>  $actions
     */
    private function refuseBankChangesInSupportSession(array $actions): void
    {
        if (! ImpersonationToken::sessionActive()) {
            return;
        }

        $ids = collect($actions)
            ->filter(fn (array $action): bool => $action['type'] === 'profile_update' && $action['action'] === 'approve')
            ->pluck('public_id')
            ->all();

        $fields = ProfileUpdateRequest::query()
            ->whereIn('public_id', $ids)
            ->pluck('field_name')
            ->filter(fn (string $field): bool => (ProfileUpdateRequest::GATED_FIELDS[$field] ?? null) === 'bank_detail')
            ->unique()
            ->values()
            ->all();

        if ($fields !== []) {
            throw new ImpersonationRestricted('ApprovalController@batch', $fields);
        }
    }

    /**
     * One result per action, in order. The shape is stated for the API
     * contract, which cannot follow the `array_merge` of the per-kind results
     * (it published `unknown[][]`); every process*Action() below returns a
     * `status` of approved, rejected or error, and a `detail` only with error.
     *
     * @param  array<int, array<string, mixed>>  $actions
     * @return list<array<string, mixed>>
     *
     * @scramble-return list<array{public_id: string, status: 'approved'|'rejected'|'error', detail?: string}>
     */
    private function decideAll(array $actions, User $user): array
    {
        $results = [];

        foreach ($actions as $action) {
            $result = match ($action['type']) {
                'leave' => $this->processLeaveAction($action, $user),
                'correction' => $this->processCorrectionAction($action, $user),
                'profile_update' => $this->processProfileUpdateAction($action, $user),
                'overtime' => $this->processOvertimeAction($action, $user),
                default => ['status' => 'error', 'detail' => 'Unknown type'],
            };

            $results[] = array_merge(['public_id' => $action['public_id']], $result);
        }

        return $results;
    }

    /**
     * The same decision `LeaveRequestController::approve/reject` makes, through
     * the same policy and the same service. This used to be a copy with no team
     * check, no self-approval guard, a bare id appended to `approved_by` and no
     * webhook — any `leave.approve` holder could approve any leave by id.
     *
     * @param  array<string, mixed>  $action
     * @return array<string, string>
     */
    private function processLeaveAction(array $action, User $user): array
    {
        $lr = LeaveRequest::where('public_id', $action['public_id'])->first();
        if (! $lr) {
            return ['status' => 'error', 'detail' => 'Not found or not pending'];
        }

        if (Gate::forUser($user)->denies('approve', $lr)) {
            return ['status' => 'error', 'detail' => 'Not permitted to decide this request'];
        }

        $approving = $action['action'] === 'approve';

        $refusal = $this->leaveDecisions->refusal($lr, $user, $approving);
        if ($refusal !== null) {
            return ['status' => 'error', 'detail' => $refusal->detail];
        }

        if ($approving) {
            $this->leaveDecisions->approve($lr, $user);

            return ['status' => 'approved'];
        }

        $this->leaveDecisions->reject($lr, $user, (string) ($action['reason'] ?? 'Batch rejected'));

        return ['status' => 'rejected'];
    }

    /**
     * The same decision `OvertimeRequestController::approve/reject` makes,
     * through the same policy and the same service.
     *
     * @param  array<string, mixed>  $action
     * @return array<string, string>
     */
    private function processOvertimeAction(array $action, User $user): array
    {
        $overtime = OvertimeRequest::where('public_id', $action['public_id'])->first();
        if (! $overtime) {
            return ['status' => 'error', 'detail' => 'Not found or not pending'];
        }

        if (Gate::forUser($user)->denies('decide', $overtime)) {
            return ['status' => 'error', 'detail' => 'Not permitted to decide this request'];
        }

        $approving = $action['action'] === 'approve';

        $refusal = $this->overtimeDecisions->refusal($overtime, $user, $approving);
        if ($refusal !== null) {
            return ['status' => 'error', 'detail' => $refusal->detail];
        }

        if ($approving) {
            $this->overtimeDecisions->approve($overtime, $user);

            return ['status' => 'approved'];
        }

        $this->overtimeDecisions->reject($overtime, $user, (string) ($action['reason'] ?? 'Batch rejected'));

        return ['status' => 'rejected'];
    }

    /**
     * The same decision `AttendanceCorrectionController::approve/reject` makes:
     * `correction.approve` and the subject inside the caller's org scope
     * (`AttendanceCorrectionPolicy::decide`), not `leave.approve`.
     *
     * @param  array<string, mixed>  $action
     * @return array<string, string>
     */
    private function processCorrectionAction(array $action, User $user): array
    {
        $correction = AttendanceCorrection::where('public_id', $action['public_id'])->first();
        if (! $correction) {
            return ['status' => 'error', 'detail' => 'Not found or not pending'];
        }

        if (Gate::forUser($user)->denies('decide', $correction)) {
            return ['status' => 'error', 'detail' => 'Not permitted to decide this request'];
        }

        $approving = $action['action'] === 'approve';

        if ($approving) {
            $refusal = $this->correctionDecisions->approveChecked($correction, $user);

            return $refusal !== null ? ['status' => 'error', 'detail' => $refusal->detail] : ['status' => 'approved'];
        }

        $refusal = $this->correctionDecisions->refusal($correction, $user, false);
        if ($refusal !== null) {
            return ['status' => 'error', 'detail' => $refusal->detail];
        }

        $this->correctionDecisions->reject($correction, $user, (string) ($action['reason'] ?? 'Batch rejected'));

        return ['status' => 'rejected'];
    }

    /** The eager-loaded approval, or null for a request on the default single step. */
    private function approvalOf(LeaveRequest|AttendanceCorrection|ProfileUpdateRequest|OvertimeRequest $request): ?ApprovalInstance
    {
        $instance = $request->getRelation('approvalInstance');

        return $instance instanceof ApprovalInstance ? $instance : null;
    }

    /**
     * Mirrors ProfileUpdateRequestResource's masking rule: an account number is
     * shown in full only to a reviewer who also holds `employee.viewFinancial`.
     * `employee.update` alone is enough to approve a name change but does not
     * carry the right to read bank details.
     */
    private function displayValue(ProfileUpdateRequest $request, ?string $value, User $user): ?string
    {
        if ($value === null || $request->field_name !== 'bank_account_number') {
            return $value;
        }

        if ($user->hasPermission('employee.viewFinancial')) {
            return $value;
        }

        return str_repeat('•', max(0, mb_strlen($value) - 4)).mb_substr($value, -4);
    }

    /**
     * @param  array<string, mixed>  $action
     * @return array<string, string>
     */
    private function processProfileUpdateAction(array $action, User $user): array
    {
        // The batch endpoint gates on `leave.approve`; reviewing a profile change
        // is a different authority, so it is checked per item rather than letting a
        // supervisor approve a bank-account change by batching it with leave.
        if (! $user->hasPermission('employee.update')) {
            return ['status' => 'error', 'detail' => 'Not permitted to review profile updates'];
        }

        $profileUpdate = ProfileUpdateRequest::where('public_id', $action['public_id'])->first();
        if (! $profileUpdate || $profileUpdate->status !== ProfileUpdateStatus::PENDING) {
            return ['status' => 'error', 'detail' => 'Not found or not pending'];
        }

        $refusal = $this->profileUpdates->refusal($profileUpdate, $user, $action['action'] === 'approve');
        if ($refusal !== null) {
            return ['status' => 'error', 'detail' => $refusal->detail];
        }

        if ($action['action'] === 'approve') {
            $this->profileUpdates->approve($profileUpdate, $user, $action['reason'] ?? null);

            return ['status' => 'approved'];
        }

        $this->profileUpdates->reject($profileUpdate, $user, $action['reason'] ?? 'Batch rejected');

        return ['status' => 'rejected'];
    }
}
