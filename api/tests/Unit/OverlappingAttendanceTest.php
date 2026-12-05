<?php

declare(strict_types=1);

use App\Models\AttendanceRecord;
use App\Services\Payroll\OverlappingAttendance;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Tests\TestCase;

uses(TestCase::class);

function overlapRecord(int $id, string $in, string $out): AttendanceRecord
{
    $record = new AttendanceRecord;
    $record->forceFill(['id' => $id, 'check_in' => Carbon::parse($in, 'UTC'), 'check_out' => Carbon::parse($out, 'UTC')]);

    return $record;
}

/** @param list<AttendanceRecord> $records */
function overlapSkipped(array $records): array
{
    return OverlappingAttendance::skipped(new Collection($records));
}

test('records that do not overlap skip nothing', function () {
    expect(overlapSkipped([
        overlapRecord(1, '2026-06-01 08:00', '2026-06-01 12:00'),
        overlapRecord(2, '2026-06-01 13:00', '2026-06-01 17:00'),
    ]))->toBe([]);
});

test('two identical records keep the lowest id', function () {
    expect(overlapSkipped([
        overlapRecord(7, '2026-06-01 08:00', '2026-06-01 18:00'),
        overlapRecord(3, '2026-06-01 08:00', '2026-06-01 18:00'),
    ]))->toBe([7 => 3]);
});

test('the longer record is kept whatever its id', function () {
    expect(overlapSkipped([
        overlapRecord(1, '2026-06-01 08:00', '2026-06-01 17:00'),
        overlapRecord(2, '2026-06-01 08:00', '2026-06-01 20:00'),
    ]))->toBe([1 => 2]);
});

test('intervals that only touch do not overlap', function () {
    expect(overlapSkipped([
        overlapRecord(1, '2026-06-01 08:00', '2026-06-01 12:00'),
        overlapRecord(2, '2026-06-01 12:00', '2026-06-01 17:00'),
    ]))->toBe([]);
});

test('a chain of three is one group and the longest pays', function () {
    expect(overlapSkipped([
        overlapRecord(1, '2026-06-01 08:00', '2026-06-01 12:00'),
        overlapRecord(2, '2026-06-01 11:00', '2026-06-01 18:00'),
        overlapRecord(3, '2026-06-01 17:00', '2026-06-01 20:00'),
    ]))->toBe([1 => 2, 3 => 2]);
});

test('a record crossing midnight overlaps one dated the next day', function () {
    expect(overlapSkipped([
        overlapRecord(1, '2026-06-01 20:00', '2026-06-02 04:00'),
        overlapRecord(2, '2026-06-02 02:00', '2026-06-02 03:00'),
    ]))->toBe([2 => 1]);
});

test('separate groups are decided separately', function () {
    expect(overlapSkipped([
        overlapRecord(1, '2026-06-01 08:00', '2026-06-01 12:00'),
        overlapRecord(2, '2026-06-01 09:00', '2026-06-01 12:00'),
        overlapRecord(3, '2026-06-02 08:00', '2026-06-02 12:00'),
        overlapRecord(4, '2026-06-02 08:00', '2026-06-02 12:00'),
    ]))->toBe([2 => 1, 4 => 3]);
});

test('the answer does not depend on the order the records are handed in: a chain that only touches pays nothing (AR-OT-07)', function () {
    // 10:00-12:00 then 12:00-16:00 touch; 08:00-09:00 is apart. Handed in out of check-in order.
    expect(overlapSkipped([
        overlapRecord(2, '2026-06-01 08:00', '2026-06-01 09:00'),
        overlapRecord(3, '2026-06-01 10:00', '2026-06-01 12:00'),
        overlapRecord(1, '2026-06-01 12:00', '2026-06-01 16:00'),
    ]))->toBe([]);

    // 12:00-13:00 touches 13:00-15:00 at 13:00 and is apart from 08:00-09:00.
    expect(overlapSkipped([
        overlapRecord(3, '2026-06-01 08:00', '2026-06-01 09:00'),
        overlapRecord(1, '2026-06-01 13:00', '2026-06-01 15:00'),
        overlapRecord(2, '2026-06-01 12:00', '2026-06-01 13:00'),
    ]))->toBe([]);
});

test('on a tie in length the lowest id is kept, not the earliest check-in (AR-OT-07)', function () {
    expect(overlapSkipped([
        overlapRecord(1, '2026-06-01 09:00', '2026-06-01 15:00'),
        overlapRecord(2, '2026-06-01 08:00', '2026-06-01 14:00'),
    ]))->toBe([2 => 1]);
});

test('a record with no check-out is left out of the old grouping', function () {
    $open = new AttendanceRecord;
    $open->forceFill(['id' => 9, 'check_in' => Carbon::parse('2026-06-01 09:00', 'UTC'), 'check_out' => null]);

    expect(OverlappingAttendance::skipped(new Collection([
        overlapRecord(1, '2026-06-01 08:00', '2026-06-01 17:00'),
        $open,
    ])))->toBe([]);
});

test('the day plan leaves an open record out', function () {
    $open = new AttendanceRecord;
    $open->forceFill(['id' => 9, 'date' => '2027-01-13', 'check_in' => Carbon::parse('2027-01-13 06:00', 'UTC'), 'check_out' => null]);
    $closed = overlapRecord(1, '2027-01-13 05:00', '2027-01-13 14:00');
    $closed->forceFill(['date' => '2027-01-13']);
    $closed->setRelation('shift', null);
    $open->setRelation('shift', null);

    expect(OverlappingAttendance::dayPlan(new Collection([$closed, $open]), fn () => true))
        ->toBe(['skipped' => [], 'spans' => [], 'clipped' => []]);
});

test('a work date not read as a day does not move the reach a later date is read from (AR-MIN-17, R6b)', function () {
    $night = overlapRecord(1, '2026-12-31 19:00', '2027-01-01 03:30');
    $night->forceFill(['date' => '2026-12-31']);
    $day = overlapRecord(2, '2027-01-01 03:00', '2027-01-01 15:00');
    $day->forceFill(['date' => '2027-01-01']);
    $night->setRelation('shift', null);
    $day->setRelation('shift', null);

    $plan = OverlappingAttendance::dayPlan(new Collection([$night, $day]), fn (AttendanceRecord $r) => $r->date->format('Y-m-d') >= '2027-01-01');

    expect($plan['clipped'])->toBe([])->and($plan['spans'])->toBe([])->and($plan['skipped'])->toBe([]);
});

test('a record of no length at the start of another does not overlap it, in either input order (AR-OT-07)', function () {
    // The record of no length has the lower id. Touching is not overlap.
    expect(overlapSkipped([
        overlapRecord(1, '2026-06-01 09:00', '2026-06-01 09:00'),
        overlapRecord(2, '2026-06-01 09:00', '2026-06-01 17:00'),
    ]))->toBe([]);

    expect(overlapSkipped([
        overlapRecord(2, '2026-06-01 09:00', '2026-06-01 17:00'),
        overlapRecord(1, '2026-06-01 09:00', '2026-06-01 09:00'),
    ]))->toBe([]);
});

test('a record of no length at the start of another does not overlap it whatever its id, in either input order (AR-OT-07)', function () {
    // The record of no length has the HIGHER id: the order of the sort must not group it.
    expect(overlapSkipped([
        overlapRecord(1, '2026-06-01 09:00', '2026-06-01 17:00'),
        overlapRecord(2, '2026-06-01 09:00', '2026-06-01 09:00'),
    ]))->toBe([]);

    expect(overlapSkipped([
        overlapRecord(2, '2026-06-01 09:00', '2026-06-01 09:00'),
        overlapRecord(1, '2026-06-01 09:00', '2026-06-01 17:00'),
    ]))->toBe([]);
});

test('the day plan does not group a record of no length at the check-in of another either, whatever its id (AR-OT-07, AR-OT-14)', function () {
    foreach ([[1, 2], [2, 1]] as [$longId, $emptyId]) {
        foreach ([false, true] as $reverse) {
            $records = [
                overlapRecord($longId, '2027-01-12 06:00', '2027-01-12 14:00'),
                overlapRecord($emptyId, '2027-01-12 06:00', '2027-01-12 06:00'),
            ];
            foreach ($records as $record) {
                $record->forceFill(['date' => '2027-01-12']);
                $record->setRelation('shift', null);
            }
            $plan = OverlappingAttendance::dayPlan(new Collection($reverse ? array_reverse($records) : $records), fn () => true);

            expect($plan['skipped'])->toBe([])->and($plan['spans'])->toBe([])->and($plan['clipped'])->toBe([]);
        }
    }
});
