<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Shift;

use App\Enums\EmployeeStatus;
use App\Enums\OrgScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shift\AssignShiftRequest;
use App\Http\Requests\Shift\ShiftCoverageRequest;
use App\Http\Requests\Shift\StoreShiftRequest;
use App\Http\Requests\Shift\UpdateShiftRequest;
use App\Http\Resources\ShiftAssignmentResource;
use App\Http\Resources\ShiftResource;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Models\ShiftRotation;
use App\Services\CurrentTenant;
use App\Services\Shift\ShiftCoverage;
use App\Support\CopyName;
use App\Support\ShiftAssignables;
use App\Support\TenantTime;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ShiftController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('shift.viewAny');

        $query = Shift::query()->withCount('assignments');

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where('name', 'like', "%{$search}%");
        }

        if ($request->has('filter.is_active')) {
            $query->where('is_active', $request->boolean('filter.is_active'));
        }

        $query->orderBy('name');

        return ShiftResource::collection(
            $query->paginate($request->integer('per_page', 25))
        );
    }

    public function store(StoreShiftRequest $request): JsonResponse
    {
        Gate::authorize('shift.create');

        // A new shift starts from the default shift's rules: grace, early
        // departure, break and days the shift does not set itself are copied
        // from it. Grace is a property of a shift, and the shift's own value
        // is the only one that rates a punch; the organisation-wide grace
        // setting that used to seed it was dropped on 2026-10-24.
        $data = $request->validated();
        $default = Shift::query()->where('is_default', true)->where('is_active', true)->first();
        foreach (['grace_minutes', 'early_departure_minutes', 'break_minutes', 'working_days'] as $field) {
            if (! array_key_exists($field, $data) && $default !== null) {
                $data[$field] = $default->getAttribute($field);
            }
        }

        if (($data['is_default'] ?? false) && ! ($data['is_active'] ?? true)) {
            throw ValidationException::withMessages(['is_active' => __('shift.default_must_be_active')]);
        }

        $shift = Shift::create($data);

        if ($shift->is_default) {
            $this->clearOtherDefaults($shift);
        }

        $this->ensureDefault();
        $this->syncDefaultFlag($shift);

        AuditLog::record('shift.created', $shift);

        return (new ShiftResource($shift))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Shift $shift): ShiftResource
    {
        Gate::authorize('shift.view');

        $shift->loadCount('assignments');

        return new ShiftResource($shift);
    }

    public function update(UpdateShiftRequest $request, Shift $shift): ShiftResource
    {
        Gate::authorize('shift.update');

        $data = $request->validated();
        $willBeDefault = (bool) ($data['is_default'] ?? $shift->is_default);
        $willBeActive = (bool) ($data['is_active'] ?? $shift->is_active);

        if ($willBeDefault && ! $willBeActive && $this->otherActiveShifts($shift)) {
            throw ValidationException::withMessages(['is_active' => __('shift.default_must_be_active')]);
        }

        // Unticking the default, or switching it off, would leave people with
        // no shift of their own rated against nothing: every punch PENDING.
        // Another shift has to take the role first (by being saved as the
        // default, which clears this one).
        if ($shift->is_default && ! $willBeDefault && $this->otherActiveShifts($shift)) {
            throw ValidationException::withMessages(['is_default' => __('shift.default_required')]);
        }

        $this->refuseSplitChangeWithAttendance($shift, $data);

        $shift->update($data);

        if ($shift->is_default && $shift->is_active) {
            $this->clearOtherDefaults($shift);
        }

        $this->ensureDefault();
        $this->syncDefaultFlag($shift);

        AuditLog::record('shift.updated', $shift);

        return new ShiftResource($shift);
    }

    public function destroy(Shift $shift): JsonResponse
    {
        Gate::authorize('shift.delete');

        // A soft-deleted shift drops out of attendance matching (ShiftMatcher
        // only matches a shift it can load), so deleting one that is still
        // assigned silently moved its people onto their department's, branch's
        // or the default shift — and a rotation step naming it became a rest
        // day. Refused while anything current or future depends on it; an
        // assignment that ended before today is history and does not block.
        $inForce = $shift->assignments()
            ->inForceOnOrAfter(ShiftAssignment::tenantToday())
            ->count();
        $rotations = ShiftRotation::query()
            ->whereHas('steps', fn ($q) => $q->where('shift_id', $shift->id))
            ->orderBy('name')
            ->pluck('name');

        $isDefault = $shift->is_default && $this->otherActiveShifts($shift);

        if ($inForce > 0 || $rotations->isNotEmpty() || $isDefault) {
            $reasons = [];
            if ($isDefault) {
                $reasons[] = 'it is the default shift, used for everyone without a shift of their own (make another shift the default first)';
            }
            if ($inForce > 0) {
                $reasons[] = $inForce === 1
                    ? '1 assignment is current or upcoming'
                    : "{$inForce} assignments are current or upcoming";
            }
            if ($rotations->isNotEmpty()) {
                $reasons[] = 'it is a step in the rotation(s) '.$rotations->implode(', ');
            }

            return response()->json([
                'type' => 'https://ethr.et/errors/shift-in-use',
                'title' => 'Shift In Use',
                'status' => 409,
                'detail' => 'This shift cannot be deleted: '.implode(', and ', $reasons)
                    .'. End or reassign those first, or mark the shift inactive.',
            ], 409)->header('Content-Type', 'application/problem+json');
        }

        $shift->delete();
        $this->ensureDefault();

        AuditLog::record('shift.deleted', $shift);

        return response()->json(null, 204);
    }

    /**
     * `AttendanceRecord::workedMinutes()` reads the shift live, so a changed
     * segment would rewrite the worked minutes of days already recorded, paid
     * ones included. Setting, changing or clearing either split time, or moving
     * the start or end of a shift that is split, is refused once the shift has
     * any attendance record; the way forward is a
     * new shift, assigned. Asked through the relation, so the tenant scope
     * applies.
     *
     * @param  array<string, mixed>  $data
     */
    private function refuseSplitChangeWithAttendance(Shift $shift, array $data): void
    {
        $changed = [];

        foreach (['split_out_time', 'split_in_time'] as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $saved = $shift->getAttribute($field);
            $saved = $saved === null ? null : substr((string) $saved, 0, 5);
            $sent = $data[$field] === null ? null : substr((string) $data[$field], 0, 5);

            if ($saved !== $sent) {
                $changed[$field] = __('shift.split_locked');
            }
        }

        // The start and end set where a split shift's segments roll over to
        // the next day, so moving either rewrites split days already
        // recorded. A plain shift is not guarded here (unchanged behaviour).
        $splitAfter = (array_key_exists('split_out_time', $data) ? $data['split_out_time'] : $shift->split_out_time) !== null
            && (array_key_exists('split_in_time', $data) ? $data['split_in_time'] : $shift->split_in_time) !== null;

        if ($splitAfter) {
            foreach (['start_time', 'end_time'] as $field) {
                if (! array_key_exists($field, $data)) {
                    continue;
                }

                if (substr((string) $shift->getAttribute($field), 0, 5) !== substr((string) $data[$field], 0, 5)) {
                    $changed[$field] = __('shift.split_bounds_locked');
                }
            }
        }

        if ($changed !== [] && $shift->attendanceRecords()->exists()) {
            throw ValidationException::withMessages($changed);
        }
    }

    private function clearOtherDefaults(Shift $shift): void
    {
        Shift::where('id', '!=', $shift->id)
            ->where('tenant_id', $shift->tenant_id)
            ->where('is_default', true)
            ->update(['is_default' => false]);
    }

    private function otherActiveShifts(Shift $shift): bool
    {
        return Shift::query()->where('id', '!=', $shift->id)->where('is_active', true)->exists();
    }

    /**
     * Bring the in-memory default flag in line with the table after
     * ensureDefault(). Only that column: a full refresh() re-reads the times
     * as MySQL formats them (08:30:00), and the response echoes 08:30.
     */
    private function syncDefaultFlag(Shift $shift): void
    {
        $shift->is_default = (bool) Shift::query()->whereKey($shift->id)->value('is_default');
        $shift->syncOriginalAttribute('is_default');
    }

    /**
     * While any shift is active, one of them is the default. A tenant that
     * reached a state with none (a default deleted before this rule, or an
     * organisation's first shift saved without the box ticked) is healed on
     * the next shift change: the oldest active shift takes the role.
     */
    private function ensureDefault(): void
    {
        $active = Shift::query()->where('is_active', true);

        if ((clone $active)->where('is_default', true)->exists()) {
            return;
        }

        (clone $active)->orderBy('id')->first()?->update(['is_default' => true]);
    }

    /**
     * A copy to adjust, not a second live shift: it is never the default and
     * has no assignments, so nothing is matched to it until someone assigns it.
     */
    public function duplicate(Shift $shift): JsonResponse
    {
        Gate::authorize('shift.create');

        $copy = $shift->replicate(['public_id', 'is_default']);
        $copy->name = CopyName::name(
            $shift->name,
            static fn (string $name): bool => Shift::withTrashed()->where('name', $name)->exists(),
        );
        $copy->is_default = false;
        $copy->save();

        AuditLog::record('shift.duplicated', $copy, ['source' => $shift->public_id]);

        $copy->loadCount('assignments');

        return (new ShiftResource($copy))->response()->setStatusCode(201);
    }

    /**
     * Who an edit to this shift would reach, asked before the edit is saved.
     *
     * Editing a shift changes how *future* punches are rated. Attendance
     * already recorded keeps the status it was given when it was punched, and
     * payroll already approved is never recalculated, so the honest preview is
     * the current and upcoming assignments and the people they reach. The
     * people count is an upper bound: someone in an assigned department may
     * have a shift of their own, which wins.
     */
    public function usage(Shift $shift): JsonResponse
    {
        Gate::authorize('shift.view');

        $assignments = $shift->assignments()
            ->inForceOnOrAfter(ShiftAssignment::tenantToday())
            ->get(['assignable_type', 'assignable_id']);

        $idsFor = static fn (string $class): array => $assignments
            ->where('assignable_type', $class)
            ->pluck('assignable_id')
            ->unique()
            ->values()
            ->all();

        $employeeIds = $idsFor(Employee::class);
        $departmentIds = $idsFor(Department::class);
        $branchIds = $idsFor(Branch::class);

        $people = $employeeIds === [] && $departmentIds === [] && $branchIds === []
            ? 0
            : Employee::query()
                ->whereIn('status', array_map(static fn (EmployeeStatus $status): string => $status->value, EmployeeStatus::current()))
                ->where(function ($query) use ($employeeIds, $departmentIds, $branchIds): void {
                    $query->whereIn('id', $employeeIds)
                        ->orWhereIn('department_id', $departmentIds)
                        ->orWhereIn('branch_id', $branchIds);
                })
                ->count();

        $rotations = ShiftRotation::query()
            ->whereHas('steps', fn ($q) => $q->where('shift_id', $shift->id))
            ->orderBy('name')
            ->pluck('name')
            ->all();

        return response()->json([
            'data' => [
                'assignments' => [
                    'employees' => count($employeeIds),
                    'departments' => count($departmentIds),
                    'branches' => count($branchIds),
                ],
                'people_up_to' => $people,
                'rotations' => $rotations,
                'is_default' => (bool) $shift->is_default,
                'attendance_records' => AttendanceRecord::query()->where('shift_id', $shift->id)->count(),
            ],
        ]);
    }

    public function assign(AssignShiftRequest $request): JsonResponse
    {
        Gate::authorize('shift.create');

        $shift = Shift::where('public_id', $request->validated('shift_public_id'))->firstOrFail();

        $assignableType = ShiftAssignables::modelFor($request->validated('assignable_type'))
            ?? throw new \InvalidArgumentException('Unsupported assignable type.');

        $assignable = $assignableType::where('public_id', $request->validated('assignable_public_id'))->firstOrFail();

        $assignment = ShiftAssignment::create([
            'tenant_id' => $shift->tenant_id,
            'shift_id' => $shift->id,
            'assignable_type' => $assignableType,
            'assignable_id' => $assignable->id,
            'effective_from' => $request->validated('effective_from'),
            'effective_to' => $request->validated('effective_to'),
        ]);

        $assignment->load(ShiftAssignment::resourceRelations());

        AuditLog::record('shift.assigned', $shift, [
            'assignable_type' => $request->validated('assignable_type'),
            'assignable_public_id' => $request->validated('assignable_public_id'),
        ]);

        return (new ShiftAssignmentResource($assignment))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Each shift's staffing over a range of days, this week by default: the
     * people scheduled and attending per day, and the hours planned against
     * the hours covered. Over the employees the caller reaches, as the
     * employee screens are (charts upgrade, 2026-11-04).
     */
    public function coverage(ShiftCoverageRequest $request, ShiftCoverage $coverage): JsonResponse
    {
        Gate::authorize('shift.viewAny');

        [$from, $to] = $request->range();
        $current = app(CurrentTenant::class);
        $tenantId = $current->requireId();

        /** @var Collection<int, Employee> $employees */
        $employees = $request->user()
            ->scopeAccessibleEmployees(Employee::query())
            ->whereNotIn('status', EmployeeStatus::leaving())
            ->get();

        return response()->json($coverage->between($tenantId, $employees, $from, $to, TenantTime::zone($current->get())));
    }

    public function schedule(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('shift.viewAny');

        $query = ShiftAssignment::query()
            ->with(ShiftAssignment::resourceRelations());

        // Every role holds shift.viewAny, so a named employee's assignment is
        // listed only to callers who reach that employee, as on every employee
        // screen. Department and branch assignments name no one and stay
        // visible. Until 2026-10-20 any employee could list everyone's
        // (blueprint D7).
        $user = $request->user();
        if ($user->orgScope() !== OrgScope::ALL) {
            $query->where(function ($q) use ($user) {
                $q->where('assignable_type', '!=', Employee::class)
                    ->orWhereIn('assignable_id', $user->scopeAccessibleEmployees(Employee::query())->select('id'));
            });
        }

        if ($request->filled('filter.date_from')) {
            $query->where(function ($q) use ($request) {
                $q->whereNull('effective_to')
                    ->orWhere('effective_to', '>=', $request->input('filter.date_from'));
            });
        }

        if ($request->filled('filter.date_to')) {
            $query->where('effective_from', '<=', $request->input('filter.date_to'));
        }

        if ($request->filled('filter.assignable_type')) {
            $type = ShiftAssignables::modelFor($request->input('filter.assignable_type'));
            if ($type) {
                $query->where('assignable_type', $type);
            }
        }

        $query->orderBy('effective_from');

        return ShiftAssignmentResource::collection(
            $query->paginate($request->integer('per_page', 25))
        );
    }
}
