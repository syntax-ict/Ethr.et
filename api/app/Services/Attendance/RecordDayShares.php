<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Models\AttendanceRecord;
use App\Models\Tenant;
use App\Services\Payroll\OverlappingAttendance;
use App\Support\TenantTime;
use Illuminate\Support\Collection;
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
                $wanted[$record->tenant_id][$record->employee_id][] = $record;
            }
        }

        foreach ($wanted as $tenantId => $byEmployee) {
            foreach ($byEmployee as $employeeId => $list) {
                $this->read((int) $tenantId, (int) $employeeId, $list);
            }
        }
    }

    /** @param  list<AttendanceRecord>  $list */
    private function read(int $tenantId, int $employeeId, array $list): void
    {
        $dates = array_map(fn (AttendanceRecord $r): string => $r->date->format('Y-m-d'), $list);
        sort($dates);

        // The day before the first is read too: a record may be read from its check-out (R6).
        $all = AttendanceRecord::query()
            ->where('tenant_id', $tenantId)
            ->where('employee_id', $employeeId)
            ->whereDate('date', '>=', date('Y-m-d', (int) strtotime($dates[0].' -2 days')))
            ->whereDate('date', '<=', $dates[count($dates) - 1])
            ->attended()
            ->with('shift')
            ->get();

        $reads = fn (AttendanceRecord $r): bool => $this->reading->appliesTo($r);
        $plan = OverlappingAttendance::dayPlan($all->filter(fn (AttendanceRecord $r): bool => $r->check_in !== null && $r->check_out !== null), $reads);
        $byId = $all->keyBy('id');
        $zone = TenantTime::zone(Tenant::query()->find($tenantId));

        $reach = [];
        foreach ($all as $r) {
            if ($r->check_out !== null) {
                $reach[$r->date->format('Y-m-d')] = max($reach[$r->date->format('Y-m-d')] ?? 0, $r->check_out->getTimestamp());
            }
        }
        ksort($reach);

        $byDate = $all->groupBy(fn (AttendanceRecord $r): string => $r->date->format('Y-m-d'));
        $shares = [];
        foreach ($list as $record) {
            $date = $record->date->format('Y-m-d');
            if (! isset($shares[$date])) {
                $clip = null;
                foreach ($reach as $d => $timestamp) {
                    if ($d >= $date) {
                        break;
                    }
                    $clip = max($clip ?? $timestamp, $timestamp);
                }
                /** @var Collection<int, AttendanceRecord> $day */
                $day = $byDate->get($date, collect());
                $shares[$date] = $this->minutes->read($day, $zone, true, $clip)['shares'];
            }

            $mine = $byId->get($record->id);
            if ($mine === null) {
                continue;
            }

            $holder = $plan['skipped'][$record->id] ?? null;
            $this->known[$record] = new DayShare(
                $shares[$date][$record->id] ?? 0,
                $holder !== null ? 0 : (isset($plan['spans'][$record->id]) ? $mine->overtimeMinutes($plan['spans'][$record->id]) : null),
                $holder === null ? null : $byId->get($holder)?->public_id,
            );
        }
    }
}
