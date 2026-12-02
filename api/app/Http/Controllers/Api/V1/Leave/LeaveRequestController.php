<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Leave;

use App\Enums\LeaveStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Leave\RecallLeaveRequest;
use App\Http\Requests\Leave\RejectLeaveRequest;
use App\Http\Requests\Leave\StoreLeaveRequestRequest;
use App\Http\Resources\LeaveBalanceResource;
use App\Http\Resources\LeaveRequestResource;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Notifications\LeaveRequestedNotification;
use App\Services\Approval\ApprovalEngine;
use App\Services\CurrentTenant;
use App\Services\Leave\LeaveBalanceService;
use App\Services\Leave\LeaveDayCalculator;
use App\Services\Leave\LeaveDecisionService;
use App\Services\Leave\LeaveRecallService;
use App\Services\Leave\LeaveYear;
use App\Services\Leave\ProbationDays;
use App\Services\Leave\SickLeaveTiers;
use App\Services\Payroll\PayrollPeriodLock;
use App\Support\ApprovalRefusal;
use App\Support\TenantTime;
use App\Traits\DispatchesWebhooks;
use App\Traits\SendsNotifications;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeaveRequestController extends Controller
{
    use DispatchesWebhooks, SendsNotifications;

    public function __construct(
        private readonly LeaveBalanceService $balanceService,
        private readonly LeaveDayCalculator $dayCalculator,
        private readonly LeaveDecisionService $decisions,
        private readonly SickLeaveTiers $sickLeave,
        private readonly ProbationDays $probation,
        private readonly ApprovalEngine $approvals,
    ) {}

    public function store(StoreLeaveRequestRequest $request): JsonResponse
    {
        $this->authorize('request', LeaveRequest::class);

        $user = $request->user();
        // HR may file for an employee they reach, including for days already
        // gone: settling an absence found when reconciling attendance.
        $onBehalf = $request->onBehalf();
        if ($onBehalf) {
            // The request's hook has already refused a name that resolves to no one.
            $employee = $request->filedFor() ?? abort(404);
            $this->authorize('requestFor', [LeaveRequest::class, $employee]);
        } else {
            $employee = Employee::findOrFail($user->employee_id);
        }

        $leaveType = LeaveType::where('public_id', $request->validated('leave_type_public_id'))->firstOrFail();

        if (! $leaveType->isAvailableForGender($employee->gender)) {
            return response()->json([
                'type' => 'https://ethr.et/errors/leave-restriction',
                'title' => 'Leave Type Restricted',
                'status' => 422,
                'detail' => __('leave.gender_restricted'),
            ], 422)->header('Content-Type', 'application/problem+json');
        }

        // Before the days are counted: a holiday made while the count waits on the lock below
        // is then after this time, and the next run counts it (LVR-DAYS-10).
        $countedAt = now();

        $startDate = Carbon::parse($request->validated('start_date'));
        $endDate = Carbon::parse($request->validated('end_date'));

        // A type counted in consecutive calendar days (maternity, Art. 88)
        // takes the whole span; every other type the person's own working days.
        $days = $leaveType->counts_calendar_days
            ? (float) ((int) $startDate->diffInDays($endDate) + 1)
            : $this->dayCalculator->calculateDays(
                $startDate,
                $endDate,
                $employee->tenant_id,
                $employee->branch_id,
                $employee,
            );

        if ($days <= 0) {
            return response()->json([
                'type' => 'https://ethr.et/errors/invalid-dates',
                'title' => 'Invalid Leave Dates',
                'status' => 422,
                'detail' => __('leave.no_working_days'),
            ], 422)->header('Content-Type', 'application/problem+json');
        }

        // Whole days from the organisation's today: measured from the
        // server's current instant, a request made at 10:00 for a day exactly
        // the notice period ahead counted 6.6 days and was refused, and near
        // midnight the UTC day was the wrong one (A-Z review E-05).
        if ($leaveType->min_notice_days > 0 && ! $onBehalf) {
            $earliest = TenantTime::today(app(CurrentTenant::class)->get())->addDays($leaveType->min_notice_days);
            if ($startDate->format('Y-m-d') < $earliest->format('Y-m-d')) {
                return response()->json([
                    'type' => 'https://ethr.et/errors/notice-period',
                    'title' => 'Insufficient Notice',
                    'status' => 422,
                    'detail' => __('leave.min_notice', ['days' => $leaveType->min_notice_days]),
                ], 422)->header('Content-Type', 'application/problem+json');
            }
        }

        if ($leaveType->max_consecutive && $days > $leaveType->max_consecutive) {
            return response()->json([
                'type' => 'https://ethr.et/errors/max-consecutive',
                'title' => 'Exceeds Maximum Consecutive Days',
                'status' => 422,
                'detail' => __('leave.max_consecutive', ['days' => $leaveType->max_consecutive]),
            ], 422)->header('Content-Type', 'application/problem+json');
        }

        // Sick leave in probation (LVR-SICK-11): with the organisation's setting on, a request
        // inside probation is unpaid and is not an Art. 85 day; one across its last day is filed as two.
        $probation = $this->probation->judge($employee, app(CurrentTenant::class)->get(), $leaveType, $startDate, $endDate);
        if ($probation['spans']) {
            return response()->json([
                'type' => 'https://ethr.et/errors/sick-spans-probation',
                'title' => 'Sick leave spans probation',
                'status' => 422,
                'detail' => __('leave.sick_spans_probation'),
            ], 422)->header('Content-Type', 'application/problem+json');
        }

        // One request at a time per person, from the balance check to the
        // pending days it adds. Two submitted together (an offline queue
        // flushing on reconnect, HR filing on behalf while the employee
        // files) both read the same remaining balance and both passed, and
        // approval does not check it again.
        $lock = Cache::lock("leave-request:{$employee->tenant_id}:{$employee->id}", 15);
        $lock->block(10);

        try {
            // The leave year the request starts in: Ethiopian for an organisation
            // on that calendar, so a Meskerem request draws on the new year.
            $leaveYear = LeaveYear::forTenantId($employee->tenant_id);
            $year = $leaveYear->yearOf($startDate);
            $balance = $this->balanceService->getOrCreateBalance($employee, $leaveType, $year, $leaveYear);
            $remaining = $balance->remainingDays();

            // Sick leave under Art. 85 is six months within twelve, counted from
            // the first day of sickness, not the annual balance (A-Z review E-08).
            // Pending requests count, so two filed at once cannot pass together.
            if ($leaveType->follows_art85) {
                // A day tagged probation_sick is not an Art. 85 day: nothing to count it against.
                $asked = $probation['tag'] === null ? $this->sickLeave->datesBetween($employee, $leaveType, $startDate, $endDate) : [];
                $tiers = $this->sickLeave->tiersOf($employee, $asked, withPending: true, extraType: $leaveType);
                foreach ($asked as $date) {
                    if (($tiers[$date]['tier'] ?? null) === SickLeaveTiers::BEYOND) {
                        return response()->json([
                            'type' => 'https://ethr.et/errors/insufficient-balance',
                            'title' => 'Insufficient Leave Balance',
                            'status' => 422,
                            'detail' => __('leave.sick_beyond_six_months'),
                        ], 422)->header('Content-Type', 'application/problem+json');
                    }
                }
            } elseif ($leaveType->limitedByBalance() && $days > $remaining) {
                return response()->json([
                    'type' => 'https://ethr.et/errors/insufficient-balance',
                    'title' => 'Insufficient Leave Balance',
                    'status' => 422,
                    'detail' => __('leave.insufficient_balance', ['remaining' => $remaining, 'requested' => $days]),
                ], 422)->header('Content-Type', 'application/problem+json');
            }

            $overlap = LeaveRequest::query()
                ->where('employee_id', $employee->id)
                ->whereIn('status', [LeaveStatus::PENDING, LeaveStatus::APPROVED])
                ->where('start_date', '<=', $endDate)
                ->where('end_date', '>=', $startDate)
                ->exists();

            if ($overlap) {
                return response()->json([
                    'type' => 'https://ethr.et/errors/overlap',
                    'title' => 'Overlapping Leave Request',
                    'status' => 422,
                    'detail' => __('leave.overlap'),
                ], 422)->header('Content-Type', 'application/problem+json');
            }

            $leaveRequest = LeaveRequest::create([
                'tenant_id' => $employee->tenant_id,
                'employee_id' => $employee->id,
                'leave_type_id' => $leaveType->id,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'days' => $days,
                'days_counted_at' => $countedAt,
                'reason' => $request->validated('reason'),
                'attachment_path' => $request->validated('attachment_path'),
                'status' => LeaveStatus::PENDING,
                'approved_by' => [],
                // Written only when there is one: a request with no tag never names the column.
                ...($probation['tag'] !== null ? ['statutory_tag' => $probation['tag']] : []),
            ]);

            $balance->increment('pending_days', $days);
        } finally {
            $lock->release();
        }

        if ($onBehalf) {
            $this->approvals->recordFiledFor($leaveRequest, $user);
        }

        AuditLog::record('leave.requested', $leaveRequest, [
            'leave_type' => $leaveType->code,
            'days' => $days,
        ]);
        $this->webhook($leaveRequest->employee->tenant_id, 'leave.requested', [
            'public_id' => $leaveRequest->public_id,
            'employee_name' => $leaveRequest->employee->name,
            'leave_type' => $leaveType->code,
            'days' => $days,
        ]);

        $leaveRequest->load('employee', 'leaveType', 'approvalInstance.actions.actor');

        // PHASE_05 S26: "LeaveRequestedNotification → approver". The class existed
        // from Phase 5 but nothing ever constructed it, so approvers were never
        // told a request was waiting.
        // A chain whose first step names one person tells them; otherwise
        // the supervisor, as before.
        $this->notify(
            $this->approvals->namedApprover($leaveRequest) ?? $this->supervisorUserOf($leaveRequest->employee),
            new LeaveRequestedNotification($leaveRequest),
        );

        return (new LeaveRequestResource($leaveRequest))
            ->response()
            ->setStatusCode(201);
    }

    public function my(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $query = LeaveRequest::query()
            ->where('employee_id', $user->employee_id)
            ->with('employee', 'leaveType');

        if ($request->has('filter.status')) {
            $query->where('status', $request->input('filter.status'));
        }

        $query->orderByDesc('created_at');

        return LeaveRequestResource::collection(
            $query->paginate($request->integer('per_page', 25))
        );
    }

    public function team(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewTeam', LeaveRequest::class);

        $user = $request->user();

        $accessibleQuery = Employee::query();
        $user->scopeAccessibleEmployees($accessibleQuery);
        $accessibleIds = $accessibleQuery->pluck('id');

        $query = LeaveRequest::query()
            ->whereIn('employee_id', $accessibleIds)
            ->with('employee', 'leaveType');

        if ($request->has('filter.status')) {
            $query->where('status', $request->input('filter.status'));
        }

        $query->orderByDesc('created_at');

        return LeaveRequestResource::collection(
            $query->paginate($request->integer('per_page', 25))
        );
    }

    public function balance(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $year = $request->integer('year', LeaveYear::forTenantId((int) $user->tenant_id)->current());

        $balances = LeaveBalance::query()
            ->where('employee_id', $user->employee_id)
            ->where('year', $year)
            ->with('leaveType', 'employee')
            ->get();

        return LeaveBalanceResource::collection($balances);
    }

    public function employeeBalance(Request $request, Employee $employee): AnonymousResourceCollection
    {
        $this->authorize('viewBalance', [LeaveRequest::class, $employee]);

        $year = $request->integer('year', LeaveYear::forTenantId($employee->tenant_id)->current());

        $balances = LeaveBalance::query()
            ->where('employee_id', $employee->id)
            ->where('year', $year)
            ->with('leaveType', 'employee')
            ->get();

        return LeaveBalanceResource::collection($balances);
    }

    public function show(Request $request, LeaveRequest $leaveRequest): JsonResponse
    {
        $this->authorize('view', $leaveRequest);

        $leaveRequest->load('employee', 'leaveType', 'approvalInstance.actions.actor');

        return response()->json(new LeaveRequestResource($leaveRequest));
    }

    public function approve(Request $request, LeaveRequest $leaveRequest): JsonResponse
    {
        $this->authorize('approve', $leaveRequest);

        $user = $request->user();

        $refusal = $this->decisions->refusal($leaveRequest, $user, approving: true);
        if ($refusal !== null) {
            return $refusal->toResponse();
        }

        $this->decisions->approve($leaveRequest, $user);

        $leaveRequest->load('employee', 'leaveType', 'approvalInstance.actions.actor');

        return response()->json(new LeaveRequestResource($leaveRequest));
    }

    public function reject(RejectLeaveRequest $request, LeaveRequest $leaveRequest): JsonResponse
    {
        $this->authorize('approve', $leaveRequest);

        $user = $request->user();

        $refusal = $this->decisions->refusal($leaveRequest, $user, approving: false);
        if ($refusal !== null) {
            return $refusal->toResponse();
        }

        $this->decisions->reject($leaveRequest, $user, (string) $request->input('reason'));

        $leaveRequest->load('employee', 'leaveType', 'approvalInstance.actions.actor');

        return response()->json(new LeaveRequestResource($leaveRequest));
    }

    public function cancel(Request $request, LeaveRequest $leaveRequest): JsonResponse
    {
        $user = $request->user();

        if ($leaveRequest->employee_id !== $user->employee_id) {
            return response()->json([
                'type' => 'https://ethr.et/errors/forbidden',
                'title' => 'Forbidden',
                'status' => 403,
                'detail' => __('leave.not_own_request'),
            ], 403)->header('Content-Type', 'application/problem+json');
        }

        if ($leaveRequest->status !== LeaveStatus::PENDING) {
            return response()->json([
                'type' => 'https://ethr.et/errors/invalid-state',
                'title' => 'Invalid State',
                'status' => 422,
                'detail' => __('leave.not_pending'),
            ], 422)->header('Content-Type', 'application/problem+json');
        }

        // Only from pending, read again under a lock: an approval landing at
        // the same moment wins or loses as a whole (A-Z review E-01). Through
        // the model, so its approval is closed as before.
        // The pending days go back to the balance in the same transaction, and
        // with them the raise of the carry into the year after a year just ended
        // (LVR-CARRY-05): the cancellation, the decrement and the raise stand or
        // fall together. Planned first, outside the transaction (planCarryRaise).
        $carry = app(LeaveBalanceService::class)->planCarryRaise($leaveRequest, (float) $leaveRequest->days);

        $cancelled = DB::transaction(function () use ($leaveRequest, $carry): bool {
            $locked = LeaveRequest::query()->whereKey($leaveRequest->getKey())->lockForUpdate()->first();
            if ($locked === null || $locked->status !== LeaveStatus::PENDING) {
                return false;
            }

            $locked->update(['status' => LeaveStatus::CANCELLED]);

            $balance = LeaveBalance::query()
                ->where('employee_id', $locked->employee_id)
                ->where('leave_type_id', $locked->leave_type_id)
                ->where('year', LeaveYear::forTenantId($locked->tenant_id)->yearOf($locked->start_date))
                ->first();

            if ($balance) {
                $balance->decrement('pending_days', (float) $locked->days);

                if ($carry !== null) {
                    app(LeaveBalanceService::class)->raiseCarry($carry);
                }
            }

            return true;
        });

        if (! $cancelled) {
            return response()->json([
                'type' => 'https://ethr.et/errors/invalid-state',
                'title' => 'Invalid State',
                'status' => 422,
                'detail' => __('leave.not_pending'),
            ], 422)->header('Content-Type', 'application/problem+json');
        }

        $leaveRequest->refresh();

        AuditLog::record('leave.cancelled', $leaveRequest);

        $leaveRequest->load('employee', 'leaveType', 'approvalInstance.actions.actor');

        return response()->json(new LeaveRequestResource($leaveRequest));
    }

    /**
     * Cancel approved leave, or end it early: HR only, with a reason. The
     * days it no longer takes go back to the balance, and the employee is
     * told. Without `end_date` the leave is cancelled.
     */
    public function recall(RecallLeaveRequest $request, LeaveRequest $leaveRequest, LeaveRecallService $recalls): JsonResponse
    {
        $this->authorize('recall', $leaveRequest);

        $user = $request->user();

        // Not one's own: the days go back to the balance of whoever does it.
        if ($user->employee_id !== null && $user->employee_id === $leaveRequest->employee_id) {
            return response()->json([
                'type' => 'https://ethr.et/errors/forbidden',
                'title' => 'Forbidden',
                'status' => 403,
                'detail' => __('leave.cannot_recall_own'),
            ], 403)->header('Content-Type', 'application/problem+json');
        }

        if ($leaveRequest->status !== LeaveStatus::APPROVED) {
            return response()->json([
                'type' => 'https://ethr.et/errors/invalid-state',
                'title' => 'Invalid State',
                'status' => 422,
                'detail' => __('leave.not_approved'),
            ], 422)->header('Content-Type', 'application/problem+json');
        }

        $start = $leaveRequest->start_date->copy()->startOfDay();
        $end = $request->validated('end_date') !== null ? Carbon::parse((string) $request->validated('end_date'))->startOfDay() : null;

        if ($end !== null && ($end->lt($start) || $end->gte($leaveRequest->end_date->copy()->startOfDay()))) {
            throw ValidationException::withMessages(['end_date' => [__('leave.recall_end_date')]]);
        }

        if ($end !== null && $recalls->daysUntil($leaveRequest, $end) <= 0) {
            throw ValidationException::withMessages(['end_date' => [__('leave.recall_no_days')]]);
        }

        // The days given back must not fall in a period an approved run has
        // paid, whatever the type: the run would no longer match the record.
        $freedFrom = $end === null ? $start : $end->copy()->addDay();
        if (app(PayrollPeriodLock::class)->anyClosed($leaveRequest->employee_id, $freedFrom, $leaveRequest->end_date)) {
            return ApprovalRefusal::payrollPeriodClosed(__('leave.recall_period_closed'))->toResponse();
        }

        if (! $recalls->recall($leaveRequest, $user, $end, (string) $request->validated('reason'))) {
            return response()->json([
                'type' => 'https://ethr.et/errors/invalid-state',
                'title' => 'Invalid State',
                'status' => 422,
                'detail' => __('leave.recall_changed'),
            ], 422)->header('Content-Type', 'application/problem+json');
        }

        $leaveRequest->load('employee', 'leaveType', 'approvalInstance.actions.actor');

        return response()->json(new LeaveRequestResource($leaveRequest));
    }
}
