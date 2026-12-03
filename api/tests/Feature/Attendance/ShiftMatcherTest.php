<?php

declare(strict_types=1);

use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Models\ShiftRotation;
use App\Models\ShiftRotationStep;
use App\Models\Tenant;
use App\Services\Attendance\ShiftMatcher;
use App\Services\Shift\ShiftRotationResolver;
use Carbon\Carbon;

/*
 * Which shift the matcher gives a person for a day. Every expected value below
 * is typed from the register row named beside it (docs/ATTENDANCE-RULES.md),
 * not read from the code.
 *
 * A fresh matcher per call: it keeps the organisation's defaults for the life
 * of the instance, and a test database reuses tenant ids between tests.
 */

/** A shift whose name tells it apart, on Monday to Friday unless said otherwise. */
$shiftMatcherShift = function (Tenant $tenant, string $name, string $start, array $extra = []): Shift {
    return Shift::factory()->create(array_merge([
        'tenant_id' => $tenant->id,
        'name' => $name,
        'start_time' => $start,
        'end_time' => '23:00',
    ], $extra));
};

$shiftMatcherAssign = function (Tenant $tenant, Shift $shift, string $type, int $id, string $from, ?string $to = null): ShiftAssignment {
    return ShiftAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'shift_id' => $shift->id,
        'assignable_type' => $type,
        'assignable_id' => $id,
        'effective_from' => $from,
        'effective_to' => $to,
    ]);
};

$shiftMatcherOn = fn (Employee $employee, string $day): ?string => (new ShiftMatcher(new ShiftRotationResolver))
    ->match($employee, Carbon::parse($day))?->name;

// AR-SHIFT-01: own beats department beats branch. Five people, four ways in.
it('gives each person the shift of the first level that holds one (AR-SHIFT-01)', function () use ($shiftMatcherShift, $shiftMatcherAssign, $shiftMatcherOn) {
    $tenant = createTenant();
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $department = Department::factory()->create(['tenant_id' => $tenant->id]);

    $own = $shiftMatcherShift($tenant, 'Own', '06:00');
    $dept = $shiftMatcherShift($tenant, 'Dept', '07:00');
    $branchShift = $shiftMatcherShift($tenant, 'Branch', '08:00');
    $default = $shiftMatcherShift($tenant, 'Default', '09:00', ['is_default' => true]);

    // A is in the department and the branch and has an assignment of their own.
    $a = Employee::factory()->create(['tenant_id' => $tenant->id, 'department_id' => $department->id, 'branch_id' => $branch->id]);
    // B is in the department and the branch and has no assignment of their own.
    $b = Employee::factory()->create(['tenant_id' => $tenant->id, 'department_id' => $department->id, 'branch_id' => $branch->id]);
    // C is in the department only, E in the branch only; neither has an assignment of their own.
    $c = Employee::factory()->create(['tenant_id' => $tenant->id, 'department_id' => $department->id, 'branch_id' => null]);
    $e = Employee::factory()->create(['tenant_id' => $tenant->id, 'department_id' => null, 'branch_id' => $branch->id]);
    // F is in neither and has no assignment at all.
    $f = Employee::factory()->create(['tenant_id' => $tenant->id, 'department_id' => null, 'branch_id' => null]);

    // The department's and the branch's start later than A's own, and the branch's later than the department's,
    // so the latest start date is not what decides.
    $shiftMatcherAssign($tenant, $own, Employee::class, $a->id, '2026-01-01');
    $shiftMatcherAssign($tenant, $dept, Department::class, $department->id, '2026-06-01');
    $shiftMatcherAssign($tenant, $branchShift, Branch::class, $branch->id, '2026-09-01');

    // AR-SHIFT-01: their own beats a later department or branch assignment.
    expect($shiftMatcherOn($a, '2026-10-13'))->toBe('Own')
        // AR-SHIFT-01: in both, the department's beats the branch's, though the branch's starts later.
        ->and($shiftMatcherOn($b, '2026-10-13'))->toBe('Dept')
        // AR-SHIFT-01: with no assignment of their own, the department's.
        ->and($shiftMatcherOn($c, '2026-10-13'))->toBe('Dept')
        // AR-SHIFT-01: with no department, the branch's.
        ->and($shiftMatcherOn($e, '2026-10-13'))->toBe('Branch')
        // AR-SHIFT-02: with no assignment at any level, the default shift, and nobody else's assignment leaks in.
        ->and($shiftMatcherOn($f, '2026-10-13'))->toBe('Default');
});

// AR-SHIFT-01: within a level the latest start date wins.
it('takes the latest start date within a level (AR-SHIFT-01)', function () use ($shiftMatcherShift, $shiftMatcherAssign, $shiftMatcherOn) {
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $older = $shiftMatcherShift($tenant, 'Older', '06:00');
    $newer = $shiftMatcherShift($tenant, 'Newer', '07:00');
    // The older start date is created first, so a matcher that took the first row it found would answer Older.
    $shiftMatcherAssign($tenant, $older, Employee::class, $employee->id, '2026-01-01');
    $shiftMatcherAssign($tenant, $newer, Employee::class, $employee->id, '2026-06-01');

    expect($shiftMatcherOn($employee, '2026-10-13'))->toBe('Newer');
});

// AR-SHIFT-07: an assignment governs every day from its start date to its end date, both included.
it('governs from its start date to its end date, both days included (AR-SHIFT-07)', function () use ($shiftMatcherShift, $shiftMatcherAssign, $shiftMatcherOn) {
    $tenant = createTenant();
    $department = Department::factory()->create(['tenant_id' => $tenant->id]);
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'department_id' => $department->id]);
    $own = $shiftMatcherShift($tenant, 'Own', '06:00');
    $dept = $shiftMatcherShift($tenant, 'Dept', '07:00');
    $shiftMatcherAssign($tenant, $dept, Department::class, $department->id, '2026-10-01');
    $shiftMatcherAssign($tenant, $own, Employee::class, $employee->id, '2026-10-13', '2026-10-15');

    // AR-SHIFT-07: outside its dates the next level decides.
    expect($shiftMatcherOn($employee, '2026-10-12'))->toBe('Dept')
        // The start date is included.
        ->and($shiftMatcherOn($employee, '2026-10-13'))->toBe('Own')
        // A day between the two.
        ->and($shiftMatcherOn($employee, '2026-10-14'))->toBe('Own')
        // The end date is included.
        ->and($shiftMatcherOn($employee, '2026-10-15'))->toBe('Own')
        ->and($shiftMatcherOn($employee, '2026-10-16'))->toBe('Dept');
});

// AR-SHIFT-07: outside its dates the default decides; with no end date it has no end.
it('falls back to the default outside its dates, and never ends without an end date (AR-SHIFT-07)', function () use ($shiftMatcherShift, $shiftMatcherAssign, $shiftMatcherOn) {
    $tenant = createTenant();
    $bounded = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $open = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $own = $shiftMatcherShift($tenant, 'Own', '06:00');
    $shiftMatcherShift($tenant, 'Default', '09:00', ['is_default' => true]);
    $shiftMatcherAssign($tenant, $own, Employee::class, $bounded->id, '2026-10-13', '2026-10-15');
    $shiftMatcherAssign($tenant, $own, Employee::class, $open->id, '2026-10-13');

    expect($shiftMatcherOn($bounded, '2026-10-12'))->toBe('Default')
        ->and($shiftMatcherOn($bounded, '2026-10-13'))->toBe('Own')
        ->and($shiftMatcherOn($bounded, '2026-10-14'))->toBe('Own')
        ->and($shiftMatcherOn($bounded, '2026-10-15'))->toBe('Own')
        ->and($shiftMatcherOn($bounded, '2026-10-16'))->toBe('Default')
        ->and($shiftMatcherOn($open, '2026-10-12'))->toBe('Default')
        ->and($shiftMatcherOn($open, '2027-03-01'))->toBe('Own');
});

// AR-SHIFT-02: with no assignment, the default shift.
it('gives a person with no assignment the default shift (AR-SHIFT-02)', function () use ($shiftMatcherShift, $shiftMatcherOn) {
    $tenant = createTenant();
    $person = Employee::factory()->create(['tenant_id' => $tenant->id]);
    // A shift that is not the default, and the default.
    $shiftMatcherShift($tenant, 'Plain', '06:00');
    $shiftMatcherShift($tenant, 'Default', '09:00', ['is_default' => true]);

    expect($shiftMatcherOn($person, '2026-10-13'))->toBe('Default');
});

// AR-SHIFT-02: with no assignment and no default shift, the person has no shift.
it('gives no shift when there is no assignment and no default (AR-SHIFT-02)', function () use ($shiftMatcherShift, $shiftMatcherOn) {
    $tenant = createTenant();
    $person = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $shiftMatcherShift($tenant, 'Plain', '06:00');

    expect($shiftMatcherOn($person, '2026-10-13'))->toBeNull();
});

// AR-SHIFT-12: a default shift that is switched off is not the default, and a switched-off default rotation is not
// the default either.
it('does not count a switched-off default shift or default rotation as the default (AR-SHIFT-12)', function () use ($shiftMatcherShift, $shiftMatcherOn) {
    // A default shift that is switched off, and an active shift that is not the default: no shift (AR-SHIFT-06).
    $first = createTenant();
    $nobody = Employee::factory()->create(['tenant_id' => $first->id]);
    $shiftMatcherShift($first, 'Off default', '09:00', ['is_default' => true, 'is_active' => false]);
    $shiftMatcherShift($first, 'Plain', '06:00');

    expect($shiftMatcherOn($nobody, '2026-10-13'))->toBeNull();

    // A switched-off default rotation, and an active default shift: the default shift applies.
    $second = createTenant();
    $person = Employee::factory()->create(['tenant_id' => $second->id]);
    $fromRotation = $shiftMatcherShift($second, 'From rotation', '06:00', ['working_days' => '1,2,3,4,5,6,7']);
    $shiftMatcherShift($second, 'Default', '09:00', ['is_default' => true, 'working_days' => '1,2,3,4,5,6,7']);
    $rotation = ShiftRotation::factory()->create([
        'tenant_id' => $second->id, 'cycle_days' => 1, 'is_active' => false, 'is_default' => true, 'anchor_date' => '2026-10-13',
    ]);
    ShiftRotationStep::factory()->create([
        'tenant_id' => $second->id, 'shift_rotation_id' => $rotation->id, 'day_offset' => 0, 'shift_id' => $fromRotation->id,
    ]);

    expect($shiftMatcherOn($person, '2026-10-13'))->toBe('Default');
});

// AR-SHIFT-12: a step of the default rotation whose shift is switched off is a day with no shift.
it('gives no shift on a step whose shift is switched off (AR-SHIFT-12)', function () use ($shiftMatcherShift, $shiftMatcherOn) {
    $tenant = createTenant();
    $person = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $off = $shiftMatcherShift($tenant, 'Off', '06:00', ['is_active' => false, 'working_days' => '1,2,3,4,5,6,7']);
    $shiftMatcherShift($tenant, 'Default', '09:00', ['is_default' => true, 'working_days' => '1,2,3,4,5,6,7']);
    $rotation = ShiftRotation::factory()->create([
        'tenant_id' => $tenant->id, 'cycle_days' => 1, 'is_active' => true, 'is_default' => true, 'anchor_date' => '2026-10-13',
    ]);
    ShiftRotationStep::factory()->create([
        'tenant_id' => $tenant->id, 'shift_rotation_id' => $rotation->id, 'day_offset' => 0, 'shift_id' => $off->id,
    ]);

    expect($shiftMatcherOn($person, '2026-10-13'))->toBeNull();
});

// AR-SHIFT-02: the default rotation comes first, then the default shift.
// AR-SHIFT-03: a rotation's rest day is a rest day, it does not fall through to the default shift.
it('puts the default rotation before the default shift, and a rest day is the answer (AR-SHIFT-02, AR-SHIFT-03)', function () use ($shiftMatcherShift, $shiftMatcherOn) {
    $tenant = createTenant();
    $person = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $fromRotation = $shiftMatcherShift($tenant, 'From rotation', '06:00', ['working_days' => '1,2,3,4,5,6,7']);
    $shiftMatcherShift($tenant, 'Default', '09:00', ['is_default' => true, 'working_days' => '1,2,3,4,5,6,7']);

    // Two days: day 0 is the shift, day 1 has no step (a rest day), anchored Tuesday 2026-10-13 (AR-SHIFT-08).
    $rotation = ShiftRotation::factory()->create([
        'tenant_id' => $tenant->id,
        'cycle_days' => 2,
        'is_active' => true,
        'is_default' => true,
        'anchor_date' => '2026-10-13',
    ]);
    ShiftRotationStep::factory()->create([
        'tenant_id' => $tenant->id, 'shift_rotation_id' => $rotation->id, 'day_offset' => 0, 'shift_id' => $fromRotation->id,
    ]);

    expect($shiftMatcherOn($person, '2026-10-13'))->toBe('From rotation')
        ->and($shiftMatcherOn($person, '2026-10-14'))->toBeNull()
        ->and($shiftMatcherOn($person, '2026-10-15'))->toBe('From rotation');
});

// AR-SHIFT-02: a rotation that is not the default does not stand in for it; the default shift applies.
it('reads only the default rotation, never another one (AR-SHIFT-02)', function () use ($shiftMatcherShift, $shiftMatcherOn) {
    $tenant = createTenant();
    $person = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $shiftMatcherShift($tenant, 'Default', '09:00', ['is_default' => true]);
    $shiftMatcherShift($tenant, 'Plain', '06:00');

    // A crew rotation that is not the default: every day is a rest day, and it must not override the default shift.
    ShiftRotation::factory()->create([
        'tenant_id' => $tenant->id, 'cycle_days' => 1, 'is_active' => true, 'is_default' => false, 'anchor_date' => '2026-10-13',
    ]);

    expect($shiftMatcherOn($person, '2026-10-13'))->toBe('Default');
});

// AR-SHIFT-09: a person's shift for a day, as shift coverage and the report read it, is none on a day the shift does
// not work.
it('gives no shift on the rest days of a fixed shift (AR-SHIFT-09)', function () use ($shiftMatcherShift, $shiftMatcherAssign) {
    $tenant = createTenant();
    $person = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $own = $shiftMatcherShift($tenant, 'Own', '06:00', ['working_days' => '1,2,3,4,5']);
    $shiftMatcherAssign($tenant, $own, Employee::class, $person->id, '2026-01-01');

    $week = (new ShiftMatcher(new ShiftRotationResolver))
        ->shiftsBetween(collect([$person]), Carbon::parse('2026-10-12'), Carbon::parse('2026-10-18'))[$person->id];

    $names = array_map(fn (?Shift $shift): ?string => $shift?->name, $week);

    expect($names)->toBe([
        '2026-10-12' => 'Own',
        '2026-10-13' => 'Own',
        '2026-10-14' => 'Own',
        '2026-10-15' => 'Own',
        '2026-10-16' => 'Own',
        // Saturday and Sunday: the shift does not work them.
        '2026-10-17' => null,
        '2026-10-18' => null,
    ]);
});
