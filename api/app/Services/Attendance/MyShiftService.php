<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Enums\AttendanceMode;
use App\Enums\AttendanceStatus;
use App\Enums\ExpectedDay;
use App\Http\Controllers\Api\V1\Profile\ProfilePreferencesController;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\User;
use App\Support\AttendanceRules;
use App\Support\PhotoConsent;
use App\Support\TenantTime;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * What an employee's phone needs to help them punch: today's shift as instants,
 * whether they are in, the organisation's punching rules, and the assistant's
 * switches - theirs and the organisation's.
 *
 * Shift times are wall-clock times in the tenant's zone; they are returned as
 * UTC instants as well, so a device in any zone schedules its reminders for
 * the right moment.
 */
final class MyShiftService
{
    public function __construct(
        private readonly ShiftMatcher $shiftMatcher,
        private readonly AttendancePolicy $policy,
        private readonly AttendancePlaces $places,
        private readonly DayContext $days,
        private readonly PresenceChecks $presence,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forEmployee(Employee $employee, User $user, Tenant $tenant): array
    {
        $zone = TenantTime::zone($tenant);
        $now = Carbon::now($zone);

        // A check-in still open from yesterday's shift (a night shift, or
        // overtime past midnight) is today's business until it is closed.
        //
        // A voided record is never today's record. A merged duplicate keeps
        // its check-in and has no check-out, so it looked open: the screen
        // said "Checked in" and offered a check-out the engine then refused,
        // since it closes only a record that is not voided (production,
        // 2026-11-24).
        $open = AttendanceRecord::query()
            ->where('employee_id', $employee->id)
            ->where('status', '!=', AttendanceStatus::VOIDED)
            ->whereNotNull('check_in')
            ->whereNull('check_out')
            ->where('check_in', '>=', Carbon::now('UTC')->startOfMinute()->subHours(AttendanceRules::MAX_OPEN_HOURS))
            ->with('shift')
            ->latest('check_in')
            ->first();

        // The record's `date` is already the tenant's calendar day.
        $day = $open?->date !== null
            ? Carbon::parse($open->date->format('Y-m-d'), $zone)
            : $now->copy()->startOfDay();

        $shift = $open !== null && $open->shift !== null ? $open->shift : $this->shiftMatcher->match($employee, $now);

        $record = $open ?? AttendanceRecord::query()
            ->where('employee_id', $employee->id)
            ->where('status', '!=', AttendanceStatus::VOIDED)
            ->whereDate('date', $day->format('Y-m-d'))
            ->latest('check_in')
            ->first();

        // This person's rules: their branch and mode may differ.
        $policy = $this->policy->for($employee);
        $prefs = ProfilePreferencesController::present($user);

        // The one rule for what a day is (ExpectedDays, through DayContext): the
        // shift or rotation, the organisation's working week, holidays, leave.
        $dayContext = $this->days->forEmployee($employee, $day);
        $working = (bool) ($shift !== null && $dayContext['kind'] === ExpectedDay::WORKDAY->value);

        // A selfie today: always where required, sometimes where adaptive.
        $selfie = $this->policy->selfieRequired($employee, $policy, $day->format('Y-m-d'));

        // A remote worker has no place to be shown or measured against.
        $mode = AttendancePolicy::modeOf($employee);
        $branch = $mode === AttendanceMode::REMOTE ? null : $employee->branch;
        $geofence = $branch !== null && $branch->latitude !== null && $branch->longitude !== null
            ? [
                'latitude' => (float) $branch->latitude,
                'longitude' => (float) $branch->longitude,
                'radius_meters' => (int) $branch->geofence_radius_meters,
            ]
            : null;
        // Every place this person may punch: the branch and their work
        // sites, so the phone can show the nearest and check against all.
        $places = $mode === AttendanceMode::REMOTE ? [] : $this->places->for($employee);

        // A presence check waiting for this person's answer, if their rules use them.
        $pending = (int) $policy->presence_checks_per_shift > 0 && $places !== []
            ? $this->presence->pendingFor($employee, Carbon::now('UTC'))
            : null;

        return [
            'date' => $day->format('Y-m-d'),
            'timezone' => $zone,
            'working_day' => $working,
            'holiday' => $dayContext['holiday'],
            'on_leave' => $dayContext['kind'] === ExpectedDay::ON_LEAVE->value,
            'day' => $dayContext,
            'shift' => $shift === null ? null : $this->shiftWindow($shift, $day),
            'attendance' => [
                'status' => $record === null
                    ? 'not_checked_in'
                    : ($record->check_out === null ? 'checked_in' : 'checked_out'),
                'record_public_id' => $record?->public_id,
                'check_in' => $record?->check_in?->toIso8601String(),
                'check_out' => $record?->check_out?->toIso8601String(),
                'status_label' => $record?->status?->value,
                'auto_checked_out' => (bool) ($record?->metadata['auto_checkout'] ?? false),
                'between_segments' => $this->betweenSegments($record, $shift, $day, $now),
            ],
            'policy' => [
                'mobile_enabled' => $policy->isMethodEnabled('mobile'),
                'web_enabled' => $policy->isMethodEnabled('web'),
                'qr_enabled' => $policy->isMethodEnabled('qr'),
                'attendance_mode' => $mode->value,
                'geofence_required' => (bool) $policy->geofence_required,
                'photo_required' => $selfie,
                'liveness_required' => (bool) ($selfie && $policy->liveness_check),
                'photo_consent' => PhotoConsent::given($user),
                'accuracy_threshold_meters' => (int) $policy->mobile_accuracy_threshold_meters,
                'offline_sync_enabled' => (bool) $policy->offline_sync_enabled,
                'geofence' => $geofence,
                'places' => $places,
            ],
            'assistant' => [
                'reminders' => (bool) ($policy->reminders_enabled && $prefs['punch_reminders']),
                'reminders_allowed' => (bool) $policy->reminders_enabled,
                'reminder_lead_minutes' => (int) $policy->reminder_lead_minutes,
                'auto_check_in' => (bool) ($policy->geofence_auto_checkin_enabled && $prefs['auto_check_in'] && $places !== []),
                'auto_check_in_allowed' => (bool) ($policy->geofence_auto_checkin_enabled && $places !== []),
                'auto_checkout' => (bool) $policy->auto_checkout_enabled,
                'auto_checkout_after_minutes' => (int) $policy->auto_checkout_after_minutes,
            ],
            'presence' => [
                'enabled' => (bool) ((int) $policy->presence_checks_per_shift > 0 && $places !== []),
                'pending' => $pending === null ? null : [
                    'asked_at' => $pending->sent_at->toIso8601String(),
                    'expires_at' => $pending->expires_at->toIso8601String(),
                ],
            ],
        ];
    }

    /**
     * A split shift's day that is closed for now but not over: the person
     * checked out at midday, the system did not close the record, and the
     * shift's end has not come. The server's clock decides, so a phone with a
     * wrong clock cannot call the day done or open.
     */
    private function betweenSegments(?AttendanceRecord $record, ?Shift $shift, CarbonInterface $day, CarbonInterface $now): bool
    {
        if ($record === null || $record->check_out === null || $record->status === AttendanceStatus::VOIDED) {
            return false;
        }

        if ((bool) ($record->metadata['auto_checkout'] ?? false)) {
            return false;
        }

        $shift = $record->shift ?? $shift;

        if ($shift === null || ! $shift->isSplit()) {
            return false;
        }

        $segments = $shift->segmentsOn($day->format('Y-m-d'), $day->getTimezone()->getName());

        return $now->lt($segments[count($segments) - 1][1])
            && $shift->isMiddayCheckOutAt($record->check_out, $day->format('Y-m-d'), $day->getTimezone()->getName());
    }

    /**
     * The shift's start and end on the given day, as wall clock and as instants.
     *
     * @return array<string, mixed>
     */
    public function shiftWindow(Shift $shift, CarbonInterface $day): array
    {
        [$start, $end] = self::window($shift, $day);

        return [
            'public_id' => $shift->public_id,
            'name' => $shift->name,
            'start_time' => substr((string) $shift->start_time, 0, 5),
            'end_time' => substr((string) $shift->end_time, 0, 5),
            'split_out_time' => $shift->isSplit() ? substr((string) $shift->split_out_time, 0, 5) : null,
            'split_in_time' => $shift->isSplit() ? substr((string) $shift->split_in_time, 0, 5) : null,
            'crosses_midnight' => (bool) $shift->crosses_midnight,
            'grace_minutes' => (int) $shift->grace_minutes,
            'early_departure_minutes' => (int) $shift->early_departure_minutes,
            'starts_at' => $start->copy()->utc()->toIso8601String(),
            'ends_at' => $end->copy()->utc()->toIso8601String(),
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon} start and end in the day's zone
     */
    public static function window(Shift $shift, CarbonInterface $day): array
    {
        return $shift->windowOn($day->format('Y-m-d'), $day->getTimezone()->getName());
    }
}
