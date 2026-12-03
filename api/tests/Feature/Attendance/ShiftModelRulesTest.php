<?php

declare(strict_types=1);

use App\Models\Shift;
use App\Models\ShiftRotation;
use App\Services\Shift\ShiftRotationResolver;
use Carbon\Carbon;

/**
 * Register rules read straight off the shift model and the rotation resolver.
 * The expected values are typed from the register rows named in each comment.
 */

// AR-SHIFT-04: a shift whose end is not after its start crosses midnight.
it('does not cross midnight when the end is a few minutes after the start', function () {
    $shift = new Shift;
    $shift->start_time = '08:30';
    $shift->end_time = '08:35';

    expect($shift->crossesMidnight())->toBeFalse();
});

// AR-SHIFT-04: 08:35 to 08:31 ends before it starts, so it crosses midnight.
it('crosses midnight when the end is a few minutes before the start', function () {
    $shift = new Shift;
    $shift->start_time = '08:35';
    $shift->end_time = '08:31';

    expect($shift->crossesMidnight())->toBeTrue();
});

// AR-SHIFT-04: the stored flag follows the times, whatever was typed.
it('stores crosses_midnight true for a night shift saved with false', function () {
    $tenant = createTenant();

    $shift = Shift::factory()->create([
        'tenant_id' => $tenant->id,
        'start_time' => '22:00',
        'end_time' => '06:00',
        'crosses_midnight' => false,
    ]);

    $stored = Shift::query()->whereKey($shift->id)->value('crosses_midnight');

    expect((bool) $stored)->toBeTrue();
});

// AR-SHIFT-04: a day shift saved with true is stored as not crossing.
it('stores crosses_midnight false for a day shift saved with true', function () {
    $tenant = createTenant();

    $shift = Shift::factory()->create([
        'tenant_id' => $tenant->id,
        'start_time' => '08:30',
        'end_time' => '17:30',
        'crosses_midnight' => true,
    ]);

    $stored = Shift::query()->whereKey($shift->id)->value('crosses_midnight');

    expect((bool) $stored)->toBeFalse();
});

// AR-MIN-12: a break as long as the window, or longer, schedules 0 minutes.
it('schedules 0 minutes when the break is longer than the window', function () {
    $shift = new Shift;
    $shift->start_time = '08:00';
    $shift->end_time = '09:00';
    $shift->break_minutes = 120;

    expect($shift->scheduledMinutesOn('2026-10-13', 'Africa/Addis_Ababa'))->toBe(0);
});

// AR-MIN-12: 08:00 to 09:00 with a 60 minute break schedules 0.
it('schedules 0 minutes when the break is as long as the window', function () {
    $shift = new Shift;
    $shift->start_time = '08:00';
    $shift->end_time = '09:00';
    $shift->break_minutes = 60;

    expect($shift->scheduledMinutesOn('2026-10-13', 'Africa/Addis_Ababa'))->toBe(0);
});

// AR-SHIFT-08: on a 4 day cycle anchored on Monday 2026-10-12, Sunday
// 2026-10-11 is position 3 and Friday 2026-10-09 is position 1.
it('counts a rotation position backwards from the anchor', function () {
    $rotation = new ShiftRotation;
    $rotation->cycle_days = 4;
    $resolver = new ShiftRotationResolver;
    $anchor = Carbon::parse('2026-10-12');

    expect($resolver->offsetFor($rotation, $anchor, Carbon::parse('2026-10-11')))->toBe(3)
        ->and($resolver->offsetFor($rotation, $anchor, Carbon::parse('2026-10-09')))->toBe(1)
        ->and($resolver->offsetFor($rotation, $anchor, Carbon::parse('2026-10-12')))->toBe(0);
});
