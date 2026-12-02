<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Models\AttendanceRecord;
use App\Models\Tenant;
use App\Services\Payroll\OverlappingAttendance;
use App\Support\TenantTime;
use WeakMap;

/**
 * What one record shows of its day, for the screens that list records (R8,
 * R10): from the work date `DayReading` says is read as a day, a record's
 * worked minutes are its SHARE of the day (the minutes no earlier record
 * covers, the break taken from the earliest first), and its overtime is its own
 * when it carries a group of overlapping records, 0 when another record does,
 * which it then names (`counted_on`, that record's public id).
 *
 * Asked for a page of records at once (`prime()`, from the resources'
 * `collection()`), so the day's other records are read in one query for the
 * page, not one per row; asked for one record (`of()`), it reads that record's
 * day. A record whose work date is read as before, or that holds no punch, has
 * no share: the caller shows the record's own figures.
 *
 * What it worked out is kept against the record objects it was asked about
 * (a WeakMap), so a later request, which reads new objects, never sees it. Every
 * query states `tenant_id` on its own chain.
 */
final class RecordDayShares
{
    /** @var WeakMap<AttendanceRecord, DayShare|false> false: read as before */
    private WeakMap $known;

    public function __construct(
        private readonly DayReading $reading,
        private readonly DayMinutes $minutes,
    ) {
        $this->known = new WeakMap;
    }

    public function of(AttendanceRecord $record): ?DayShare
    {
        if (! isset($this->known[$record])) {
            $this->prime([$record]);
        }

        return $this->known[$record] ?: null;
    }

    /** @param  iterable<AttendanceRecord>  $records */
    public function prime(iterable $records): void
    {
        $wanted = [];
        foreach ($records as $record) {
            if (isset($this->known[$record])) {
                continue;
            }
            $this->known[$record] = false;
            if ($this->reading->appliesTo($record)) {
                $wanted[(int) $record->tenant_id][] = $record;
            }
        }

        // One query for a page (all its people and days), and the tenant read once.
        foreach ($wanted as $tenantId => $list) {
            $this->read($tenantId, $list);
        }
    }

    /** @param  list<AttendanceRecord>  $list */
    private function read(int $tenantId, array $list): void
    {
        // The work date before each is read too: a record may be read from its check-out (R6, F7).
        $all = AttendanceRecord::query()
            ->where('tenant_id', $tenantId)
            ->where(function ($query) use ($list): void {
                $seen = [];
                foreach ($list as $record) {
                    $date = $record->date->format('Y-m-d');
                    $key = $record->employee_id.'|'.$date;
                    if (isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
                    $query->orWhere(fn ($pair) => $pair
                        ->where('employee_id', $record->employee_id)
                        ->whereDate('date', '>=', $record->date->copy()->subDay()->format('Y-m-d'))
                        ->whereDate('date', '<=', $date));
                }
            })
            ->attended()
            ->with('shift')
            ->get();

        $zone = TenantTime::zone(Tenant::query()->find($tenantId));
        $reads = fn (AttendanceRecord $r): bool => $this->reading->appliesTo($r);
        $byId = $all->keyBy('id');
        $byEmployee = $all->groupBy('employee_id');
        $plans = [];
        $shares = [];

        foreach ($list as $record) {
            $employeeId = (int) $record->employee_id;
            $mine = $byId->get($record->id);
            if ($mine === null) {
                continue;
            }

            $mineAll = $byEmployee->get($employeeId, collect());
            $plans[$employeeId] ??= OverlappingAttendance::dayPlan($mineAll->filter(fn (AttendanceRecord $r): bool => $r->check_in !== null && $r->check_out !== null), $reads);
            $plan = $plans[$employeeId];

            $date = $record->date->format('Y-m-d');
            $key = $employeeId.'|'.$date;
            if (! isset($shares[$key])) {
                $clip = null;
                foreach ($mineAll as $r) {
                    if ($r->check_out !== null && $r->date->format('Y-m-d') < $date && $reads($r)) {
                        $clip = max($clip ?? 0, $r->check_out->getTimestamp());
                    }
                }
                $day = $mineAll->filter(fn (AttendanceRecord $r): bool => $r->date->format('Y-m-d') === $date)->values();
                $shares[$key] = $this->minutes->read($day, $zone, true, $clip)['shares'];
            }

            $holder = $plan['skipped'][$record->id] ?? null;
            $this->known[$record] = new DayShare(
                $shares[$key][$record->id] ?? 0,
                $holder !== null ? 0 : (isset($plan['spans'][$record->id]) ? $mine->overtimeMinutes($plan['spans'][$record->id]) : null),
                $holder === null ? null : $byId->get($holder)?->public_id,
            );
        }
    }
}
