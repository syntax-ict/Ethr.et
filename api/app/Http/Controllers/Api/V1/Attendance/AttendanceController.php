<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Attendance;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\ExpectedDay;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\CheckInRequest;
use App\Http\Requests\Attendance\CheckOutRequest;
use App\Http\Resources\AttendancePunchResource;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Services\Attendance\AbsenceWindow;
use App\Services\Attendance\AttendanceEngine;
use App\Services\Attendance\AttendanceInput;
use App\Services\Attendance\Device\AttendanceDeviceGate;
use App\Services\Attendance\ExpectedDays;
use App\Services\Attendance\RecordDayShares;
use App\Services\CurrentTenant;
use App\Support\PunchSignals;
use App\Support\TenantTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceEngine $engine,
        private readonly ExpectedDays $expectedDays,
        private readonly AttendanceDeviceGate $devices,
    ) {}

    public function checkIn(CheckInRequest $request): JsonResponse
    {
        Gate::authorize('attendance.checkIn');

        $user = $request->user();
        $employee = $user->employee;

        if (! $employee) {
            return response()->json([
                'type' => 'https://ethr.et/errors/not-found',
                'title' => 'Not Found',
                'status' => 404,
                'detail' => __('attendance.no_employee_linked'),
            ], 404);
        }

        $result = $this->engine->record(new AttendanceInput(
            employeeId: $employee->id,
            tenantId: $employee->tenant_id,
            source: AttendanceSource::WEB,
            type: 'check_in',
            idempotencyKey: $request->validated('idempotency_key'),
            latitude: $request->validated('latitude'),
            longitude: $request->validated('longitude'),
            ipAddress: $request->ip(),
            metadata: array_filter([
                'accuracy' => $request->validated('accuracy'),
                ...PunchSignals::from($request->validated(), $request->userAgent()),
            ], fn ($v) => $v !== null),
            device: $this->devices->verdict($employee, $request, $request->validated('device_proof'), AttendanceSource::WEB),
        ));

        $result->record->load('employee', 'shift');

        $punch = new AttendancePunchResource($result->record, $result->wasDuplicate, outcome: $result->outcome);

        if ($result->wasDuplicate) {
            return $punch->response()->setStatusCode(200);
        }

        return $punch->response()->setStatusCode(201);
    }

    public function checkOut(CheckOutRequest $request): JsonResponse
    {
        Gate::authorize('attendance.checkIn');

        $user = $request->user();
        $employee = $user->employee;

        if (! $employee) {
            return response()->json([
                'type' => 'https://ethr.et/errors/not-found',
                'title' => 'Not Found',
                'status' => 404,
                'detail' => __('attendance.no_employee_linked'),
            ], 404);
        }

        $result = $this->engine->record(new AttendanceInput(
            employeeId: $employee->id,
            tenantId: $employee->tenant_id,
            source: AttendanceSource::WEB,
            type: 'check_out',
            idempotencyKey: $request->validated('idempotency_key'),
            ipAddress: $request->ip(),
            metadata: PunchSignals::from($request->validated(), $request->userAgent()),
            device: $this->devices->verdict($employee, $request, $request->validated('device_proof'), AttendanceSource::WEB),
        ));

        $result->record->load('employee', 'shift');

        return (new AttendancePunchResource($result->record, $result->wasDuplicate, punch: $result->punch, outcome: $result->outcome))
            ->response()
            ->setStatusCode(200);
    }

    public function my(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('attendance.viewOwn');

        $user = $request->user();
        $employee = $user->employee;

        $query = AttendanceRecord::query()
            ->where('employee_id', $employee?->id)
            ->with('employee', 'shift');

        if ($request->filled('date_from')) {
            $query->where('date', '>=', $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->where('date', '<=', $request->input('date_to'));
        }

        $query->orderByDesc('date')->orderByDesc('check_in');

        $page = $query->paginate($request->integer('per_page', 25));
        app(RecordDayShares::class)->prime($page->getCollection());

        return AttendanceRecordResource::collection($page);
    }

    public function team(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('attendance.viewTeam');

        $user = $request->user();

        $query = AttendanceRecord::query()
            ->with('employee', 'shift')
            ->whereHas('employee', function ($q) use ($user) {
                $user->scopeAccessibleEmployees($q);
            });

        if ($request->filled('date')) {
            $query->where('date', $request->input('date'));
        } else {
            $query->where('date', now()->format('Y-m-d'));
        }

        $query->orderByDesc('check_in');

        $page = $query->paginate($request->integer('per_page', 25));
        app(RecordDayShares::class)->prime($page->getCollection());

        return AttendanceRecordResource::collection($page);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('attendance.viewAll');

        $user = $request->user();
        $query = AttendanceRecord::query()->with('employee', 'shift');

        $query->whereHas('employee', fn ($q) => $user->scopeAccessibleEmployees($q));

        if ($request->filled('filter.employee_public_id')) {
            $query->whereHas('employee', function ($q) use ($request) {
                $q->where('public_id', $request->input('filter.employee_public_id'));
            });
        }

        if ($request->filled('filter.department_public_id')) {
            $query->whereHas('employee', function ($q) use ($request) {
                $q->whereHas('department', function ($dq) use ($request) {
                    $dq->where('public_id', $request->input('filter.department_public_id'));
                });
            });
        }

        if ($request->filled('filter.branch_public_id')) {
            $query->whereHas('employee', function ($q) use ($request) {
                $q->whereHas('branch', function ($bq) use ($request) {
                    $bq->where('public_id', $request->input('filter.branch_public_id'));
                });
            });
        }

        if ($request->filled('filter.date_from')) {
            $query->where('date', '>=', $request->input('filter.date_from'));
        }

        if ($request->filled('filter.date_to')) {
            $query->where('date', '<=', $request->input('filter.date_to'));
        }

        if ($request->filled('filter.status')) {
            $query->where('status', $request->input('filter.status'));
        }

        if ($request->filled('filter.source')) {
            $query->where('source', $request->input('filter.source'));
        }

        $query->orderByDesc('date')->orderByDesc('check_in');

        $page = $query->paginate($request->integer('per_page', 25));
        app(RecordDayShares::class)->prime($page->getCollection());

        return AttendanceRecordResource::collection($page);
    }

    public function today(Request $request): JsonResponse
    {
        // AR-ABS-10: present is an attended record (not voided, holding a
        // punch). AR-ABS-11: absent only on or after the attendance start date.
        Gate::authorize('attendance.viewAll');

        $date = TenantTime::today(app(CurrentTenant::class)->get());
        $today = $date->format('Y-m-d');
        $user = $request->user();

        $records = AttendanceRecord::query()
            ->whereDate('date', $today)
            ->whereHas('employee', fn ($q) => $user->scopeAccessibleEmployees($q))
            ->get();

        $employeeQuery = Employee::query();
        $user->scopeAccessibleEmployees($employeeQuery);
        $employees = $employeeQuery->get(['id', 'tenant_id', 'department_id', 'branch_id', 'status', 'hire_date', 'termination_date']);

        // Absent means expected at work with no check-in. Expected comes from
        // ExpectedDays, so leavers, leave, holidays and rest days are not.
        $expected = $this->expectedDays->onDate($employees, $date);
        $kinds = collect($expected);

        // Present is everyone who checked in, counted once. Counting only
        // the rated statuses left out a PENDING punch (no shift to rate it
        // against), so a new organisation's first check-ins showed nobody
        // present and nobody absent.
        $attended = $records->filter(fn (AttendanceRecord $r): bool => $r->status !== AttendanceStatus::VOIDED && ($r->check_in !== null || $r->check_out !== null));
        $checkedIn = array_flip($attended->pluck('employee_id')->all());
        $absenceCounts = app(AbsenceWindow::class)->countsOn((int) app(CurrentTenant::class)->get()?->id, $today);

        return response()->json([
            'date' => $today,
            'total_employees' => $kinds->reject(fn (ExpectedDay $kind): bool => $kind === ExpectedDay::NOT_EMPLOYED)->count(),
            'present' => $attended->pluck('employee_id')->unique()->count(),
            'absent' => $absenceCounts
                ? $kinds->filter(fn (ExpectedDay $kind, int $id): bool => $kind === ExpectedDay::WORKDAY && ! isset($checkedIn[$id]))->count()
                : 0,
            'late' => $records->where('status', AttendanceStatus::LATE)->count(),
            'early_leave' => $records->where('status', AttendanceStatus::EARLY_LEAVE)->count(),
            'on_leave' => $kinds->filter(fn (ExpectedDay $kind): bool => $kind === ExpectedDay::ON_LEAVE)->count(),
        ]);
    }

    public function show(AttendanceRecord $attendanceRecord): AttendanceRecordResource
    {
        // Model-style, not Gate::authorize('attendance.view'): the ability alone
        // is in the $everyone grant list, so it answers "may you read attendance"
        // and never "may you read THIS record". AttendanceRecordPolicy::view()
        // adds the orgScope()/canAccessEmployee() check every sibling read here
        // applies through scopeAccessibleEmployees(). See BASELINE.md §12i.
        Gate::authorize('view', $attendanceRecord);

        $attendanceRecord->load('employee', 'shift');

        return new AttendanceRecordResource($attendanceRecord);
    }
}
