<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\EmployeeStatus;
use App\Enums\ExpectedDay;
use App\Events\AttendanceRecorded;
use App\Exceptions\AttendanceRefused;
use App\Exceptions\DeviceBindingRefused;
use App\Exceptions\NoOpenCheckIn;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSetting;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Tenant;
use App\Services\Attendance\Device\AttendanceDeviceGate;
use App\Services\Attendance\Device\DeviceVerdict;
use App\Services\FileStorageService;
use App\Services\Payroll\PayrollPeriodLock;
use App\Support\AttendanceRules;
use App\Support\AttendanceWebhookPayload;
use App\Support\TenantTime;
use App\Traits\DispatchesWebhooks;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\IpUtils;

final class AttendanceEngine
{
    use DispatchesWebhooks;

    /** The live self-service check-ins a required geofence refuses outside the place. */
    private const GEOFENCED = [AttendanceSource::MOBILE, AttendanceSource::QR, AttendanceSource::WEB];

    /** @var \WeakMap<AttendanceInput, Carbon>|null */
    private ?\WeakMap $moments = null;

    public function __construct(
        private readonly ConfidenceScorer $scorer,
        private readonly ShiftMatcher $shiftMatcher,
        private readonly ConflictResolver $conflictResolver,
        private readonly IntegrityInspector $inspector,
        private readonly AttendancePolicy $policy,
        private readonly AttendancePlaces $places,
        private readonly AttendanceRiskScorer $risk,
        private readonly FileStorageService $storage,
        private readonly ExpectedDays $expectedDays,
        private readonly DayReading $dayReading,
    ) {}

    /**
     * The phone's selfie is stored before the punch is decided. When the
     * punch is refused, or a retry is answered with the record that already
     * has its own photo, the new one belongs to no record: no retention
     * schedule would ever find it, so it is deleted here (A-Z review D-02).
     */
    public function record(AttendanceInput $input): AttendanceResult
    {
        try {
            $result = $this->serialised($input);
        } catch (\Throwable $e) {
            $this->discardPhoto($input->photoPath);

            throw $e;
        }

        if ($input->photoPath !== null && ! in_array($input->photoPath, $result->record->photoPaths(), true)) {
            $this->discardPhoto($input->photoPath);
        }

        return $result;
    }

    private function discardPhoto(?string $path): void
    {
        if ($path === null) {
            return;
        }

        try {
            $this->storage->delete($path);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * One person's punches are taken one at a time. Two methods can reach the
     * server in the same instant (the phone and the kiosk reader, a device
     * backlog landing while the person taps the web button); each looked for
     * an open record, found none and inserted its own, and only the unique
     * idempotency key — different for every method — stood between them. The
     * lock makes the second one see the first's record, so ConflictResolver
     * and the duplicate checks below decide, as they do for punches minutes
     * apart. A lock that cannot be had in time lets the punch through
     * unserialised: a delayed punch is worse than a flagged one.
     */
    /**
     * A punch's writes (the record, a merge that voids another, the punch
     * log, findings, the risk score, the conflict row) commit together or not
     * at all. They were separate statements: a failure after the record was
     * written left it saved without its findings or score, record() deleted
     * the selfie it pointed at, and the client's retry was answered with that
     * half-made record as a duplicate, so it was never inspected.
     *
     * The lock is released outside the transaction and a failure to release
     * it is only reported: an exception escaping after the commit would have
     * made record() delete the photo of a punch that was saved.
     */
    private function serialised(AttendanceInput $input): AttendanceResult
    {
        $lock = Cache::lock("attendance-punch:{$input->tenantId}:{$input->employeeId}", 20);

        try {
            $held = $lock->block(8);
        } catch (LockTimeoutException) {
            $held = false;
        }

        try {
            return DB::transaction(fn () => $this->decide($input));
        } finally {
            if ($held) {
                try {
                    $lock->release();
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }
    }

    private function decide(AttendanceInput $input): AttendanceResult
    {
        if ($input->idempotencyKey) {
            $existing = AttendanceRecord::query()
                ->where('tenant_id', $input->tenantId)
                ->where('idempotency_key', $input->idempotencyKey)
                ->first();

            // A check-out's key is kept on the record it closed (see
            // processCheckOut), so a phone retrying after a dropped response
            // gets that record back. Before, the replay looked for an open
            // check-in, found none, and showed the person an error for a
            // punch that had succeeded (attendance QA A6).
            if ($existing) {
                // A key answers only for the person whose punch used it. Keys
                // are unique per organisation, not per person, so a punch
                // carrying someone else's key was answered with their record
                // (A-Z review D-09).
                if ($existing->employee_id !== $input->employeeId) {
                    throw new AttendanceRefused(__('attendance.retry_key_taken'), 'key_taken', permanent: true);
                }

                return new AttendanceResult($existing, wasDuplicate: true, outcome: $this->outcomeFor($existing, 'check_in'));
            }

            if (in_array($input->type, ['check_out', 'auto'], true)) {
                $existing = AttendanceRecord::query()
                    ->where('tenant_id', $input->tenantId)
                    ->where('employee_id', $input->employeeId)
                    ->where('metadata->checkout_idempotency_key', $input->idempotencyKey)
                    ->first();

                if ($existing) {
                    return new AttendanceResult($existing, wasDuplicate: true, punch: 'check_out', outcome: $this->outcomeFor($existing, 'check_out'));
                }
            }

            // AR-DAY-16: a retry of a same-minute check-out is the double tap again.
            if ($input->type === 'check_out' && ($existing = $this->findSameMinuteCheckOutByKey($input)) !== null) {
                return new AttendanceResult($existing, wasDuplicate: true, outcome: $this->alreadyIn($existing));
            }

            // A punch that reopened the day moved the key of the check-out it
            // undid, and its own, into the day's breaks (rejoinDay). A terminal
            // that resends the morning's check-out after the return must be
            // answered as before and must not close the reopened record.
            $existing = in_array($input->type, ['check_in', 'check_out', 'auto'], true) ? $this->findByRejoinKey($input) : null;
            if ($existing) {
                $wasOut = collect((array) ($existing->metadata['breaks'] ?? []))
                    ->contains(fn ($entry) => ($entry['key'] ?? null) === $input->idempotencyKey && ($entry['type'] ?? null) === 'out');

                return new AttendanceResult(
                    $existing,
                    wasDuplicate: true,
                    punch: $wasOut ? 'check_out' : 'check_in',
                    outcome: $wasOut ? $this->outcomeFor($existing, 'check_out') : new PunchOutcome(PunchOutcome::RESUMED),
                );
            }
        }

        $organisation = AttendanceSetting::withoutGlobalScope('tenant')
            ->where('tenant_id', $input->tenantId)
            ->first();

        $employee = Employee::findOrFail($input->employeeId);

        // The rules for this person: the organisation's, their branch's
        // overrides, their attendance mode (AttendancePolicy).
        $settings = $this->policy->for($employee, $organisation ?? new AttendanceSetting(AttendanceSetting::defaults()));

        if (! $settings->isMethodEnabled($input->source->value)) {
            throw new AttendanceRefused(__('attendance.method_disabled'), 'method_disabled');
        }

        $input = $this->enforceDevice($input, $settings);

        $zone = TenantTime::zone(Tenant::query()->find($input->tenantId));

        // Someone who has left records nothing dated after they left. Nothing
        // checked this, so a terminated employee's code — on a badge they may
        // still hold — kept punching into attendance, overtime and payroll.
        // A punch from their last working day that reaches the server late
        // (a device backlog) is still dated on or before termination_date
        // and still counts.
        if (in_array($employee->status, [EmployeeStatus::RESIGNED, EmployeeStatus::TERMINATED, EmployeeStatus::RETIRED], true)) {
            $day = $this->resolveMoment($input)->setTimezone($zone)->format('Y-m-d');
            if ($employee->termination_date === null || $day > $employee->termination_date->format('Y-m-d')) {
                throw new AttendanceRefused(__('attendance.employee_has_left'), 'employee_has_left', permanent: true);
            }
        }

        if ($input->type === 'auto') {
            return $this->processAuto($input, $employee, $zone, $settings);
        }

        if ($input->type === 'break_out' || $input->type === 'break_in') {
            return $this->processBreak($input, $employee, $zone, $settings);
        }

        if ($input->type === 'check_out') {
            return $this->processCheckOut($input, $employee, $zone, $settings);
        }

        return $this->processCheckIn($input, $employee, $zone, $settings);
    }

    /**
     * Whether a self-service punch came from the employee's registered phone.
     * Under `enforce` anything else is refused, including a punch that reached
     * here with no verdict at all: an endpoint that forgot to ask the gate
     * fails closed. Under `flag` it is kept, and the verdict goes on the punch
     * for the risk score. Kiosk, biometric, manual and import punches never
     * carry a phone and are never checked.
     */
    private function enforceDevice(AttendanceInput $input, AttendanceSetting $settings): AttendanceInput
    {
        $binding = (string) ($settings->device_binding ?? 'off');
        if (! in_array($input->source, AttendanceDeviceGate::SELF_SERVICE, true) || ! in_array($binding, ['flag', 'enforce'], true)) {
            return $input;
        }

        $verdict = $input->device ?? new DeviceVerdict(DeviceVerdict::INVALID, $binding);
        if ($binding === 'enforce' && ! $verdict->allowed()) {
            throw DeviceBindingRefused::from($verdict);
        }

        return $input->withMetadata($verdict->metadata());
    }

    /**
     * A punch from a device that does not say whether it is arriving or
     * leaving (a Hikvision terminal in access mode, a ZKTeco without state
     * keys, a middleware that sends no direction). It closes the open record
     * a check-out would close; with none open it is a check-in. Before this,
     * every such punch was a check-in, so an evening scan opened a second
     * record and a conflict instead of ending the day.
     */
    private function processAuto(AttendanceInput $input, Employee $employee, string $zone, ?AttendanceSetting $settings): AttendanceResult
    {
        $now = $this->resolveMoment($input);
        $open = $this->findOpenRecord($input, $now, $zone, directionGuessed: true, includeAutoClosed: true);

        // A punch older than every open record's check-in (an offline kiosk
        // syncing late, a device backlog) finds none, since it cannot end a
        // day before it began. It is a check-in, and the conflict resolver
        // decides whether it joins the open record.
        if ($open === null) {
            // The day was closed a moment ago by another method and this is
            // the same person leaving, seen again (the gate reader after the
            // phone, a device re-sending). Not a new arrival.
            if (($closed = $this->findJustClosed($input, $now)) !== null) {
                return $this->duplicateCheckOut($closed, $input, $now);
            }

            return $this->processCheckIn($input, $employee, $zone, $settings);
        }

        if ($open->check_in->diffInMinutes($now, absolute: true) <= AttendanceRules::MERGE_WINDOW_MINUTES) {
            $this->logPunch($open, $input, 'check_in', $now, 'duplicate');

            return new AttendanceResult($open, wasDuplicate: true, outcome: $this->alreadyIn($open));
        }

        return $this->processCheckOut($input, $employee, $zone, $settings);
    }

    /**
     * A record of this person's whose check-out landed within the merge window
     * of `$now`: the same departure reported by a second method.
     */
    private function findJustClosed(AttendanceInput $input, Carbon $now): ?AttendanceRecord
    {
        $window = AttendanceRules::MERGE_WINDOW_MINUTES;

        return AttendanceRecord::withoutGlobalScope('tenant')
            ->where('tenant_id', $input->tenantId)
            ->where('employee_id', $input->employeeId)
            ->whereNotNull('check_out')
            ->where('check_in', '<=', $now)
            ->whereBetween('check_out', [$now->copy()->subMinutes($window), $now->copy()->addMinutes($window)])
            ->where('status', '!=', AttendanceStatus::VOIDED)
            ->latest('check_out')
            ->first();
    }

    private function duplicateCheckOut(AttendanceRecord $closed, AttendanceInput $input, Carbon $now): AttendanceResult
    {
        $this->logPunch($closed, $input, 'check_out', $now, 'duplicate');

        return new AttendanceResult($closed, wasDuplicate: true, punch: 'check_out', outcome: $this->alreadyOut($closed));
    }

    /**
     * What a check-in or check-out came to for the person who made it: on time
     * or late, out on time or early. Read from the record's status, which the
     * shift's rules set, so a replay says what the original said.
     */
    private function outcomeFor(AttendanceRecord $record, string $punch, ?string $zone = null): PunchOutcome
    {
        if ($punch === 'check_out') {
            if ($this->isMiddayCheckOut($record, $zone)) {
                return new PunchOutcome(PunchOutcome::CHECKED_OUT);
            }

            return $this->isEarlyDeparture($record, $zone)
                ? new PunchOutcome(PunchOutcome::CHECKED_OUT_EARLY, $this->earlyMinutes($record, $zone))
                : new PunchOutcome(PunchOutcome::CHECKED_OUT);
        }

        // AR-DAY-15: from the work date read as a day, a record kept beside an earlier one of the day (a second
        // session) is told no late minutes, a retry as the first answer was. The record's own status is not touched.
        if ($this->dayReading->appliesTo($record) && ($record->metadata['conflict_action'] ?? null) === 'flagged') {
            return new PunchOutcome(PunchOutcome::CHECKED_IN_AGAIN);
        }

        return $record->status === AttendanceStatus::LATE && ! $this->isDayOff($record, $zone)
            ? new PunchOutcome(PunchOutcome::CHECKED_IN_LATE, $this->lateMinutes($record, $zone))
            : new PunchOutcome(PunchOutcome::CHECKED_IN);
    }

    /**
     * A check-out on a split shift from the first segment's end less the
     * early-departure minutes up to the second segment's start: the person is
     * going to the gap, and is not told they left six hours early (AR-SPLIT-06).
     */
    private function isMiddayCheckOut(AttendanceRecord $record, ?string $zone): bool
    {
        // A duplicate answered from a record found by its rejoin key arrives
        // without its shift; loadMissing keeps this safe under preventLazyLoading.
        $record->loadMissing('shift');

        if (! $record->shift?->isSplit() || ! $record->check_out) {
            return false;
        }

        $zone ??= TenantTime::zone(Tenant::query()->find($record->tenant_id));

        return $record->shift->isMiddayCheckOutAt($record->check_out, $record->workDate($zone), $zone);
    }

    /** The day is already open: who opened it, and when. */
    private function alreadyIn(AttendanceRecord $record): PunchOutcome
    {
        return new PunchOutcome(
            PunchOutcome::ALREADY_CHECKED_IN,
            0,
            $this->loggedSource($record, 'check_in', latest: false) ?? $record->source,
            $record->check_in,
        );
    }

    /** The day is already closed: who closed it, and when. */
    private function alreadyOut(AttendanceRecord $record): PunchOutcome
    {
        return new PunchOutcome(
            PunchOutcome::ALREADY_CHECKED_OUT,
            0,
            $this->loggedSource($record, 'check_out', latest: true) ?? $record->source,
            $record->check_out,
        );
    }

    /**
     * The method behind a punch of this kind on the record, from its punch
     * log: the first one that counted (a check-in) or the last (a check-out).
     * A repeat the log marks `duplicate` is not the punch itself.
     */
    private function loggedSource(AttendanceRecord $record, string $kind, bool $latest): ?AttendanceSource
    {
        $entries = collect((array) ($record->metadata['punches'] ?? []))
            ->filter(fn ($punch) => ($punch['kind'] ?? null) === $kind && ($punch['outcome'] ?? null) !== 'duplicate');
        $entry = $latest ? $entries->last() : $entries->first();

        return AttendanceSource::tryFrom((string) ($entry['source'] ?? ''));
    }

    /**
     * Keep every method's punch on the day's one record, so the timeline can
     * show who reported what when. A merge keeps only the survivor's `source`;
     * this is the rest of the story. Capped, because a device that re-sends
     * all day must not grow the row without end.
     */
    private function punchLog(array $metadata, AttendanceInput $input, string $kind, Carbon $at, string $outcome, ?string $key = null): array
    {
        $punches = $metadata['punches'] ?? [];
        $entry = [
            'kind' => $kind,
            'source' => $input->source->value,
            // The device's raw time, seconds included (AR-CLOCK-06); the record stores it cut.
            'at' => $this->rawMoment($input)->toIso8601String(),
            'outcome' => $outcome,
        ];
        if ($key !== null) {
            $entry['key'] = $key;
        }
        $punches[] = $entry;
        $metadata['punches'] = array_slice($punches, -30);

        return $metadata;
    }

    private function logPunch(AttendanceRecord $record, AttendanceInput $input, string $kind, Carbon $at, string $outcome, ?string $key = null): void
    {
        $record->update(['metadata' => $this->punchLog($record->metadata ?? [], $input, $kind, $at, $outcome, $key)]);
    }

    /**
     * A terminal's break button. The break-out and break-in were sent as a
     * check-out and a check-in, so the break-out closed the morning's record
     * as an early leave and the break-in opened a second one, rated late
     * against the shift's start and logged as a conflict (A-Z review D-06).
     * A break is noted on the open record instead, which it never opens or
     * closes; the shift's `break_minutes` still decide what is paid. With no
     * record open there is nothing to note it on, and it is kept as an
     * ordinary punch rather than lost.
     */
    private function processBreak(AttendanceInput $input, Employee $employee, string $zone, AttendanceSetting $settings): AttendanceResult
    {
        $now = $this->resolveMoment($input);

        // A resent break is found by its key on whichever of the person's
        // records took it, before looking for an open one: the record may
        // have closed since, and the resend would otherwise open another.
        if ($input->idempotencyKey !== null) {
            $local = $now->copy()->setTimezone($zone);
            $noted = AttendanceRecord::withoutGlobalScope('tenant')
                ->where('tenant_id', $input->tenantId)
                ->where('employee_id', $input->employeeId)
                ->whereDate('date', '>=', $local->copy()->subDay()->format('Y-m-d'))
                ->whereDate('date', '<=', $local->format('Y-m-d'))
                ->get()
                ->first(fn (AttendanceRecord $r) => collect((array) ($r->metadata['breaks'] ?? []))->contains('key', $input->idempotencyKey));
            if ($noted !== null) {
                return new AttendanceResult($noted, wasDuplicate: true, punch: $input->type === 'break_out' ? 'check_out' : 'check_in');
            }
        }

        $open = $this->findOpenRecord($input, $now, $zone);

        if ($open === null) {
            return $this->processAuto($input, $employee, $zone, $settings);
        }

        // The published punch stays in or out: only devices send breaks, and
        // they read nothing back.
        $punch = $input->type === 'break_out' ? 'check_out' : 'check_in';

        $breaks = (array) ($open->metadata['breaks'] ?? []);
        $breaks[] = array_filter([
            'type' => $input->type === 'break_out' ? 'out' : 'in',
            'at' => $now->toIso8601String(),
            'key' => $input->idempotencyKey,
        ], fn ($value) => $value !== null);
        $open->update(['metadata' => array_merge($open->metadata ?? [], ['breaks' => $breaks])]);

        return new AttendanceResult($open, punch: $punch);
    }

    /**
     * One break entry as processBreak and rejoinDay both write it: the type
     * (`out` or `in`), the moment, and the idempotency key of the punch behind
     * it when it had one.
     *
     * @param  list<array<string, mixed>>  $breaks
     * @param  array<string, mixed>  $extra  where and with what evidence the punch was made (`lat`, `lon`, `photo`)
     * @return list<array<string, mixed>>
     */
    public static function appendBreak(array $breaks, string $type, Carbon $at, ?string $key, array $extra = []): array
    {
        $breaks[] = array_filter([
            'type' => $type,
            'at' => $at->copy()->utc()->toIso8601String(),
            'key' => $key,
            ...$extra,
        ], fn ($value) => $value !== null);

        return $breaks;
    }

    /**
     * The record of this person's whose punch log holds this key against a
     * same-minute check-out answered as a duplicate (AR-DAY-16). That tap left
     * the record open and is not kept in `checkout_idempotency_key`, which
     * would answer "already checked out" on an open day; a phone that retries
     * it minutes later, dated by server time, must hear the first answer
     * again instead of closing the day. Filtered in PHP, as findByRejoinKey
     * does, because JSON predicates differ between SQLite, MySQL and MariaDB.
     */
    private function findSameMinuteCheckOutByKey(AttendanceInput $input): ?AttendanceRecord
    {
        $moment = $this->resolveMoment($input);

        return AttendanceRecord::withoutGlobalScope('tenant')
            ->where('tenant_id', $input->tenantId)
            ->where('employee_id', $input->employeeId)
            ->whereDate('date', '>=', $moment->copy()->subDays(2)->format('Y-m-d'))
            ->whereDate('date', '<=', $moment->copy()->addDay()->format('Y-m-d'))
            ->get()
            ->first(fn (AttendanceRecord $r) => collect((array) ($r->metadata['punches'] ?? []))->contains(
                fn ($entry) => ($entry['key'] ?? null) === $input->idempotencyKey
                    && ($entry['kind'] ?? null) === 'check_out'
                    && ($entry['outcome'] ?? null) === 'duplicate'
            ));
    }

    /**
     * The record of this person's whose breaks hold this punch's idempotency
     * key: a return from a break moved the key of the check-out it undid, and
     * its own, there (rejoinDay). Looked at only for records with breaks,
     * dated around the punch.
     */
    private function findByRejoinKey(AttendanceInput $input): ?AttendanceRecord
    {
        $moment = $this->resolveMoment($input);

        return AttendanceRecord::withoutGlobalScope('tenant')
            ->where('tenant_id', $input->tenantId)
            ->where('employee_id', $input->employeeId)
            ->whereDate('date', '>=', $moment->copy()->subDays(2)->format('Y-m-d'))
            ->whereDate('date', '<=', $moment->copy()->addDay()->format('Y-m-d'))
            ->whereJsonLength('metadata->breaks', '>', 0)
            ->get()
            ->first(fn (AttendanceRecord $r) => collect((array) ($r->metadata['breaks'] ?? []))->contains('key', $input->idempotencyKey));
    }

    /**
     * A check-in that comes back from a break: the person's latest closed
     * record of this work day is reopened instead of a second one being made
     * beside it and flagged.
     *
     * A two-session working day (in 08:50, out 12:05, in 13:55, out 17:00)
     * made a second record every day, flagged MULTI_SOURCE_FAR even for one
     * source, with the morning an early leave and the afternoon late by hours;
     * one person's replay made 46 conflicts in 92 days (BASELINE section 25).
     *
     * Only a live punch, and only when the return is on the record's work day,
     * after its check-out and within MAX_BREAK_MINUTES of it, and before its
     * shift's end. Anything else is a second session, kept and flagged as it
     * always was: an evening return, a morning job and an evening one. A
     * record with no shift has no end to be before, so the gap alone decides.
     *
     * The old check-out becomes the break's `out` and this punch its `in`
     * (the entries processBreak writes), each carrying the key of the punch
     * behind it so a terminal's resend is still a duplicate. The shift's fixed
     * `break_minutes` still decide what is paid; the measured gap is stored,
     * not paid.
     */
    private function rejoinTarget(AttendanceInput $input, string $zone, string $workDate, Carbon $now): ?AttendanceRecord
    {
        $record = AttendanceRecord::withoutGlobalScope('tenant')
            ->where('tenant_id', $input->tenantId)
            ->where('employee_id', $input->employeeId)
            ->whereDate('date', $workDate)
            ->whereNotNull('check_in')
            ->whereNotNull('check_out')
            ->where('check_out', '<=', $now)
            ->where('status', '!=', AttendanceStatus::VOIDED)
            ->with('shift')
            ->latest('check_out')
            ->first();

        if ($record === null) {
            return null;
        }

        if ((int) $record->check_out->diffInMinutes($now, absolute: true) > $this->allowedAbsence($record, $now, $zone)) {
            return null;
        }

        if ($record->shift !== null) {
            [, $shiftEnd] = $record->shift->windowOn($record->workDate($zone), $zone);
            if (! $now->lt($shiftEnd)) {
                return null;
            }
        }

        // A day already paid in an approved run is not rewritten: the return
        // is kept beside it and flagged, as a device punch after payment
        // always was (PayrollPeriodLock).
        if (app(PayrollPeriodLock::class)->isClosed($record->employee_id, $record->date)) {
            return null;
        }

        return $record;
    }

    /**
     * The longest absence a return may follow and still reopen the day:
     * MAX_BREAK_MINUTES, and on a split shift also the minutes of the absence
     * that fall inside the gap (AR-SPLIT-07).
     */
    private function allowedAbsence(AttendanceRecord $record, Carbon $now, string $zone): int
    {
        if (! $record->shift?->isSplit()) {
            return AttendanceRules::MAX_BREAK_MINUTES;
        }

        [[, $out], [$in]] = $record->shift->segmentsOn($record->workDate($zone), $zone);
        $from = max($record->check_out->getTimestamp(), $out->getTimestamp());
        $to = min($now->getTimestamp(), $in->getTimestamp());

        return AttendanceRules::MAX_BREAK_MINUTES + max(0, intdiv($to - $from, 60));
    }

    private function rejoinDay(AttendanceRecord $record, AttendanceInput $input, Employee $employee, Carbon $now, ?AttendanceSetting $settings): AttendanceResult
    {
        $gap = (int) $record->check_out->diffInMinutes($now, absolute: true);

        $metadata = $record->metadata ?? [];
        // What the morning's check-out left on the record goes with it into
        // the break: its key (a resend is still a duplicate), where it was
        // made (the return is compared with it, IntegrityInspector) and its
        // selfie (kept and deleted by PhotoRetention, not orphaned by the
        // final check-out's own).
        $breaks = self::appendBreak((array) ($metadata['breaks'] ?? []), 'out', $record->check_out, $metadata['checkout_idempotency_key'] ?? null, [
            'lat' => $metadata['checkout_latitude'] ?? null,
            'lon' => $metadata['checkout_longitude'] ?? null,
            'photo' => $metadata['checkout_photo_path'] ?? null,
        ]);
        $breaks = self::appendBreak($breaks, 'in', $now, $input->idempotencyKey);
        $metadata['breaks'] = $breaks;
        $metadata['break_photos'] = collect($breaks)->whereNotNull('photo')->count();
        unset($metadata['checkout_idempotency_key'], $metadata['checkout_latitude'], $metadata['checkout_longitude'], $metadata['checkout_photo_path']);

        $record->update([
            'check_out' => null,
            'metadata' => $this->punchLog($metadata, $input, 'check_in', $now, 'rejoined'),
        ]);

        // The morning's check-out made it an early leave. It has no check-out
        // now, so it is rated as at arrival; the last check-out decides again.
        // A split shift is rated again whatever its status: the return itself
        // may be late (AR-SPLIT-04).
        if ($record->status === AttendanceStatus::EARLY_LEAVE || $record->shift?->isSplit()) {
            $this->reclassify($record);
        }
        $record = $record->fresh() ?? $record;

        AuditLog::record('attendance.day_rejoined', $record, [
            'gap_minutes' => $gap,
            'source' => $input->source->value,
        ]);

        $flags = $this->inspector->inspect($record, $input, $employee, $settings, 'check_in', $now);
        if ($settings !== null) {
            $this->risk->score($record, $input, $employee, $settings, 'check_in', $flags);
            $record = $record->fresh() ?? $record;
        }

        AttendanceRecorded::dispatch($record);

        $this->webhook($record->tenant_id, 'attendance.checked_in', AttendanceWebhookPayload::of($record, $employee));

        return new AttendanceResult($record, punch: 'check_in', outcome: new PunchOutcome(PunchOutcome::RESUMED));
    }

    /**
     * The record a check-out at `$now` closes: today's open one, or
     * yesterday's when its shift crosses midnight or it began less than
     * MAX_OPEN_HOURS ago. Shared by check-out and `auto`, so both close the
     * same record.
     *
     * $directionGuessed is an `auto` punch, whose device does not say whether
     * the person is arriving or leaving. It closes yesterday's record only
     * when it could be the end of that record's shift, not merely within
     * MAX_OPEN_HOURS of its check-in.
     *
     * $includeAutoClosed is a check-out or an `auto` punch, the person's own
     * departure. A record that automatic check-out closed, and that nobody has
     * corrected, is still waiting for it (autoClosedCandidate): it is taken
     * only when no genuinely open record is, and the punch replaces the
     * system's guess. Break punches never ask for it.
     */
    private function findOpenRecord(AttendanceInput $input, Carbon $now, string $zone, bool $directionGuessed = false, bool $includeAutoClosed = false): ?AttendanceRecord
    {
        $local = $now->copy()->setTimezone($zone);
        $today = $local->format('Y-m-d');

        // Today's open record, or yesterday's when its shift crosses midnight:
        // a 22:00-06:00 record is dated the night it began, so a lookup on
        // today's date alone could never close it — the morning check-out
        // answered 500 and device webhooks dropped the punch.
        $query = AttendanceRecord::withoutGlobalScope('tenant')
            ->where('tenant_id', $input->tenantId)
            ->where('employee_id', $input->employeeId)
            ->whereDate('date', '>=', $local->copy()->subDay()->format('Y-m-d'))
            ->whereDate('date', '<=', $today)
            ->whereNotNull('check_in')
            // A check-out that arrives late (an offline phone, a device
            // backlog) closes the record it belongs to, never one that began
            // after it: that record would end before it started (A-Z review D-05).
            ->where('check_in', '<=', $now)
            // A voided duplicate keeps its check-in; closing it would put the
            // check-out on a record nothing counts.
            ->where('status', '!=', AttendanceStatus::VOIDED)
            ->with('shift')
            ->latest('check_in');

        // Auto-closed records are told apart in PHP, not in SQL: a JSON
        // predicate on `metadata` differs between SQLite, MySQL 8 and MariaDB,
        // and the two days of one person are a handful of rows.
        $all = $includeAutoClosed ? $query->get() : $query->whereNull('check_out')->get();
        $candidates = $all->whereNull('check_out')->values();

        $closable = $this->closableAmong($candidates, $now, $zone, $today, $directionGuessed, autoClosed: false);

        if ($closable !== null || ! $includeAutoClosed) {
            return $closable;
        }

        $autoClosed = $all
            ->filter(fn (AttendanceRecord $r) => $this->autoClosedCandidate($r, $all))
            ->values();

        return $this->closableAmong($autoClosed, $now, $zone, $today, $directionGuessed, autoClosed: true);
    }

    /**
     * Today's record, or yesterday's when it is still closable. Yesterday's is
     * closable when it began less than MAX_OPEN_HOURS ago: an evening shift
     * whose overtime runs past the tenant's midnight belongs to the day it
     * began. The UTC clock hid this until 03:00 Addis by accident; dating by
     * the tenant's day (processCheckIn) exposed it. A check-in left open
     * yesterday morning stays out of reach: it is a missing punch, not this
     * check-out.
     *
     * A night shift's record is closable past MAX_OPEN_HOURS (a long shift, an
     * early arrival), but only until a few hours after the shift ends. It was
     * closable at any time on the next day: a guard who missed the 06:00 exit
     * scan had the next evening's arrival read as the check-out of a 24-hour
     * shift, and the morning's exit then opened a new record.
     *
     * An `auto` punch (a guessed direction) may replace an automatic check-out
     * only while the shift's end is recent, today's record included: a scan at
     * 22:00 on a 17:30 shift is an arrival or noise, and paying four and a half
     * hours of overtime on it would be a guess. A directed check-out is the
     * person's own statement and needs no such bound.
     *
     * @param  Collection<int, AttendanceRecord>  $records
     */
    private function closableAmong(Collection $records, Carbon $now, string $zone, string $today, bool $directionGuessed, bool $autoClosed): ?AttendanceRecord
    {
        $recent = fn (AttendanceRecord $r): bool => $r->shift !== null
            && $now->lte($r->shift->windowOn($r->workDate($zone), $zone)[1]->addHours(AttendanceRules::CLOSE_HOURS_AFTER_SHIFT_END));

        return $records->first(function (AttendanceRecord $r) use ($today, $directionGuessed, $autoClosed, $recent): bool {
            return $r->date->format('Y-m-d') === $today && (! ($autoClosed && $directionGuessed) || $recent($r));
        })
            ?? $records->first(function (AttendanceRecord $r) use ($now, $directionGuessed, $recent): bool {
                $nearShiftEnd = $recent($r);

                // An `auto` punch hours after yesterday's shift ended is
                // today's arrival, however recently yesterday's check-in was.
                if ($directionGuessed && $r->shift !== null) {
                    return $nearShiftEnd;
                }

                return $r->check_in->diffInMinutes($now, absolute: true) <= AttendanceRules::MAX_OPEN_HOURS * 60
                    || ($nearShiftEnd && $r->shift->crossesMidnight());
            });
    }

    /**
     * A record closed by automatic check-out and not since corrected by a
     * person is still waiting for the person's own check-out. Not when a later
     * record of theirs exists (the punch belongs to that one or to nothing),
     * and not for a day already paid in an approved run.
     *
     * @param  Collection<int, AttendanceRecord>  $all  the person's records in the window
     */
    private function autoClosedCandidate(AttendanceRecord $r, Collection $all): bool
    {
        if ($r->check_out === null || empty($r->metadata['auto_checkout']) || ! empty($r->metadata['is_corrected'])) {
            return false;
        }

        if ($all->contains(fn (AttendanceRecord $other) => $other->id !== $r->id && $other->check_in > $r->check_in)) {
            return false;
        }

        return ! app(PayrollPeriodLock::class)->isClosed($r->employee_id, $r->date);
    }

    /**
     * The moment the punch happened, in UTC: the supplied event time for
     * delayed ingestion, otherwise now. Everything downstream (shift match,
     * status, date, stored timestamp) keys off this so a backlog is dated
     * correctly.
     *
     * UTC because Eloquent writes a Carbon by formatting it in its own zone
     * without converting (see TenantTime): a zoned instant would be stored as
     * its wall clock.
     */
    private function resolveMoment(AttendanceInput $input): Carbon
    {
        // AR-CLOCK-06: the time is cut to the whole minute where it enters the
        // engine, so the stored time and every comparison use the same minute.
        return $this->rawMoment($input)->startOfMinute();
    }

    /**
     * The device's own time, seconds included. Kept in the punch log only.
     * One reading per input, so the log and the stored minute cannot straddle a
     * minute boundary when the time is the server's "now".
     */
    private function rawMoment(AttendanceInput $input): Carbon
    {
        $this->moments ??= new \WeakMap;

        $this->moments[$input] ??= $input->occurredAt !== null
            ? Carbon::parse($input->occurredAt)->utc()
            : Carbon::now('UTC');

        return $this->moments[$input]->copy();
    }

    /**
     * Shift times are wall-clock times in the tenant's zone, so the punch is
     * read in that zone for everything that compares with them: which day it
     * belongs to, which shift governs it, and whether it is late.
     *
     * Until 2026-10-12 all of it ran on the UTC clock. In Addis Ababa that put
     * every comparison three hours off: a punch 59 minutes after a 17:10 start
     * was stored `present`, lateness showed only after ~3 hours, and a punch
     * between 00:00 and 03:00 was dated the previous day (attendance QA A1/H2,
     * docs/audit/QA-ATTENDANCE-PRODUCTION-2026-10-12.md).
     */
    private function processCheckIn(AttendanceInput $input, Employee $employee, string $zone, ?AttendanceSetting $settings = null): AttendanceResult
    {
        $now = $this->resolveMoment($input);
        $local = $now->copy()->setTimezone($zone);
        ['shift' => $shift, 'date' => $workDate] = $this->shiftMatcher->forPunch($employee, $local);

        // One record a day, whichever method reports it. This person's work
        // day is already open, so this is not a new arrival: another method
        // (the phone, the kiosk, the web, a QR code) got there first. Within
        // the merge window it still goes through the resolver below, which
        // folds the evidence into the one record; later than that it used to
        // open a second record flagged for review, and now only says so. A
        // check-in after the day was closed is a second session and is kept.
        //
        // Only live punches. A manual or imported entry is times somebody
        // typed for a day, not an arrival: where it clashes with a punch it is
        // kept and flagged for review, never answered "already in".
        $live = ! in_array($input->source, [AttendanceSource::MANUAL, AttendanceSource::CSV], true);
        $open = $live ? $this->findOpenRecord($input, $now, $zone) : null;
        $already = null;
        $duplicate = false;
        if ($open !== null && $open->date->format('Y-m-d') === $workDate) {
            $already = $this->alreadyIn($open);

            // AR-DAY-02: a duplicate is a tap by the same method in the same cut minute, judged from the
            // day's punch log and not from which record survived a merge. It still runs through create and
            // resolve, so the loser keeps its idempotency key; only the answer is a duplicate.
            $duplicate = $this->tappedInMinute($open, $input->source, $now);

            if ($open->check_in->diffInMinutes($now, absolute: true) > AttendanceRules::MERGE_WINDOW_MINUTES) {
                $this->logPunch($open, $input, 'check_in', $now, 'duplicate');

                return new AttendanceResult($open, wasDuplicate: true, outcome: $already);
            }
        }

        $geofenceVerified = $this->insidePlace($input, $employee);

        // Refused only when the place is known and the punch is outside it.
        // A person with no placed branch or site cannot be checked
        // (AttendancePlaces answers null): until 2026-10-24 that refused
        // every phone punch at the branch the moment the switch was turned
        // on. It is recorded and flagged `geofence_unconfigured` instead
        // (IntegrityInspector).
        //
        // Every live self-service channel, not the phone alone: a forwarded
        // QR code or the web button pressed at home checked in from anywhere
        // (A-Z review D-01). A web check-in from the office network is the
        // office PC and needs no location. A punch an offline phone syncs
        // later is kept and flagged: refusing it then would lose it unseen.
        if ($settings?->geofence_required && in_array($input->source, self::GEOFENCED, true)
            && ! ($input->source === AttendanceSource::WEB && $this->onOfficeNetwork($input, $settings))) {
            if ($input->latitude === null || $input->longitude === null) {
                throw new AttendanceRefused(__('attendance.geofence_location_required'), 'geofence_location');
            }
            if ($geofenceVerified === false) {
                throw new AttendanceRefused(__('attendance.outside_geofence'), 'outside_geofence');
            }
        }

        // Back from a break on the same day: the record is reopened, not
        // duplicated. After the geofence checks above, so a refused punch
        // reopens nothing.
        $returning = $live && ($open === null || $open->date->format('Y-m-d') !== $workDate)
            ? $this->rejoinTarget($input, $zone, $workDate, $now)
            : null;
        if ($returning !== null) {
            return $this->rejoinDay($returning, $input, $employee, $now, $settings);
        }

        $confidence = $this->scorer->calculate($input, $geofenceVerified);

        $status = AttendanceStatus::PENDING;
        if ($shift) {
            $statusStr = $this->dayOffOn($employee, $workDate)
                ? AttendanceStatus::PRESENT->value
                : $this->shiftMatcher->calculateStatus($local, $shift, $workDate);
            $status = AttendanceStatus::from($statusStr);
        }

        $record = AttendanceRecord::create([
            'tenant_id' => $input->tenantId,
            'employee_id' => $input->employeeId,
            'shift_id' => $shift?->id,
            'date' => $workDate,
            'check_in' => $now,
            'source' => $input->source,
            'confidence_score' => $confidence,
            'latitude' => $input->latitude,
            'longitude' => $input->longitude,
            'geofence_verified' => $geofenceVerified,
            'photo_path' => $input->photoPath,
            'device_id' => $input->deviceId,
            'status' => $status,
            'offline_token' => $input->offlineToken,
            'idempotency_key' => $input->idempotencyKey,
            'metadata' => array_filter([
                'ip_address' => $input->ipAddress,
                ...$input->metadata,
            ]),
        ]);

        // A manual entry is audited once, by ManualAttendanceController, after
        // it has written the entered times and with who entered it and why.
        // The engine wrote a second, bare row as well: on production five
        // entries left ten (attendance QA A9).

        $resolution = $this->conflictResolver->resolve($record);
        $record = $resolution->record;

        // The day was paid in an approved run and this punch is the same
        // arrival seen again: the paid record is not touched (no punch log,
        // no reclassification) and nothing is announced. The punch answers
        // "already checked in", as any duplicate does.
        if ($resolution->action === 'kept_paid') {
            AuditLog::record('attendance.conflict_kept_paid', $record, [
                'source' => $input->source->value,
            ]);

            return new AttendanceResult($record, wasDuplicate: true, outcome: $this->alreadyIn($record));
        }

        if ($resolution->action !== 'created') {
            AuditLog::record('attendance.conflict_'.$resolution->action, $record, [
                'source' => $input->source->value,
            ]);
        }

        // A merge can move check_in earlier (the survivor keeps the earliest
        // of the two), and the status was rated on the punch before it. A
        // backdated offline punch merged into a late biometric one stayed
        // `late` - or the other way round - until 2026-10-13.
        if (in_array($resolution->action, ['merged', 'deduped'], true)) {
            $this->reclassify($record);
            $record = $record->fresh() ?? $record;
        }

        $this->logPunch($record, $input, 'check_in', $now, $resolution->action);

        $flags = $this->inspector->inspect($record, $input, $employee, $settings, 'check_in', $now);
        if ($settings !== null) {
            $this->risk->score($record, $input, $employee, $settings, 'check_in', $flags);
            $record = $record->fresh() ?? $record;
        }

        AttendanceRecorded::dispatch($record);

        // A punch that became a record of its own: a new one, or one kept
        // beside an earlier record of the day and flagged for review (a
        // second session, another device hours later) - its check-out is
        // announced too, so its check-in must be. One merged into or
        // deduplicated against an existing record - the same person seen by
        // a second device minutes apart - announces nothing: the record it
        // joined was announced when it was made.
        if (in_array($resolution->action, ['created', 'flagged'], true)) {
            $this->webhook($record->tenant_id, 'attendance.checked_in', AttendanceWebhookPayload::of($record, $employee));
        }

        // Folded into the day's record: the arrival is already on record.
        // Otherwise a second session beside it, or the arrival itself.
        $outcome = match (true) {
            in_array($resolution->action, ['merged', 'deduped'], true) && $already !== null => $already,
            $resolution->action === 'flagged' => new PunchOutcome(PunchOutcome::CHECKED_IN_AGAIN),
            default => $this->outcomeFor($record, 'check_in', $zone),
        };

        if ($duplicate && in_array($resolution->action, ['merged', 'deduped'], true)) {
            return new AttendanceResult($record, wasDuplicate: true, outcome: $already);
        }

        return new AttendanceResult($record, outcome: $outcome);
    }

    /**
     * Whether this method already tapped in at the same cut minute on the day's record (AR-DAY-02), from the
     * punch log (it keeps every method's taps, but a merge that keeps the newer record leaves the older one's on the voided record).
     */
    private function tappedInMinute(AttendanceRecord $record, AttendanceSource $source, Carbon $now): bool
    {
        foreach ((array) ($record->metadata['punches'] ?? []) as $punch) {
            if (($punch['kind'] ?? null) !== 'check_in' || ($punch['source'] ?? null) !== $source->value || empty($punch['at'])) {
                continue;
            }
            if (Carbon::parse($punch['at'])->startOfMinute()->equalTo($now)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the open record carries an arrival tap in the same cut minute, by any method (AR-DAY-16): its own
     * check-in and every check-in entry of the punch log, except a far tap, one answered already in beyond the merge
     * window, so a wrong-button IN at departure does not swallow the real OUT.
     */
    private function arrivalTappedInMinute(AttendanceRecord $record, Carbon $now): bool
    {
        foreach ((array) ($record->metadata['punches'] ?? []) as $punch) {
            if (($punch['kind'] ?? null) !== 'check_in' || empty($punch['at'])) {
                continue;
            }
            $at = Carbon::parse($punch['at'])->startOfMinute();
            $far = ($punch['outcome'] ?? null) === 'duplicate'
                && $record->check_in->diffInMinutes($at, absolute: true) > AttendanceRules::MERGE_WINDOW_MINUTES;
            if (! $far && $at->equalTo($now)) {
                return true;
            }
        }

        return false;
    }

    private function processCheckOut(AttendanceInput $input, Employee $employee, string $zone, ?AttendanceSetting $settings = null): AttendanceResult
    {
        $now = $this->resolveMoment($input);
        $record = $this->findOpenRecord($input, $now, $zone, includeAutoClosed: true);

        if (! $record) {
            // Closed a moment ago, by this method or another: the departure
            // is already recorded.
            if (($closed = $this->findJustClosed($input, $now)) !== null) {
                return $this->duplicateCheckOut($closed, $input, $now);
            }

            throw new NoOpenCheckIn(__('attendance.no_open_check_in'));
        }

        // AR-DAY-16: a check-out in the same cut minute as any arrival tap the open record carries is a
        // double tap, not a departure: the record's own check-in, and every check-in tap its punch log keeps,
        // whatever the method: a tap merged or repeated within 5 minutes, and a return from a break (the log
        // keeps the last 30 entries). A far tap answered already in is not compared: it is a wrong-button IN at
        // departure, and it must not swallow the real OUT. It is answered as the arrival again and the record stays
        // open, so the person's real departure closes this record instead of opening a second one. All the
        // times are cut (AR-CLOCK-06), so they are compared as they are. Live punches only: a typed or imported
        // entry is a time somebody chose. The key is kept on the punch log so a retry minutes later is
        // recognised (findSameMinuteCheckOutByKey). The minute is tested whatever `check_out` holds: a record
        // automatic check-out closed is still found here, and a late-synced same-minute tap must not overwrite
        // that close with a record of no length, so it is answered as a duplicate and the automatic close
        // stays untouched.
        $live = ! in_array($input->source, [AttendanceSource::MANUAL, AttendanceSource::CSV], true);
        if ($live && ($record->check_in->equalTo($now) || $this->arrivalTappedInMinute($record, $now))) {
            $this->logPunch($record, $input, 'check_out', $now, 'duplicate', $input->idempotencyKey);

            return new AttendanceResult($record, wasDuplicate: true, outcome: $this->alreadyIn($record));
        }

        // A required geofence asks the phone and a QR scan for a location at
        // check-out too, as at check-in. Being outside the place is flagged,
        // not refused (IntegrityInspector): refusing would leave the day open
        // for someone who has already gone. The web button sends no location
        // and is flagged `location_missing` instead.
        if ($settings?->geofence_required && $input->latitude === null
            && in_array($input->source, [AttendanceSource::MOBILE, AttendanceSource::QR], true)) {
            throw new AttendanceRefused(__('attendance.geofence_location_required'), 'geofence_location');
        }

        $updates = ['check_out' => $now];

        // The record's `photo_path` belongs to the check-in selfie; a check-out
        // selfie is kept alongside it so neither punch loses its evidence.
        // The check-out's own idempotency key is kept beside it too: the
        // record's `idempotency_key` column is the check-in's (see record()).
        // The check-out's own IP and device signals, beside the check-in's:
        // a day punched in on one phone and out on another is a finding
        // (AttendanceRiskScorer), and until 2026-10-24 only the check-in's
        // were kept.
        $signals = array_intersect_key($input->metadata, array_flip([
            'accuracy', 'altitude', 'speed', 'heading', 'fix_age_ms', 'device',
            'client_offset_seconds', 'webdriver', 'user_agent',
            'device_verdict', 'device_public_id', 'device_install_changed',
        ]));
        // Where the check-out was made, beside the check-in's columns. Only
        // the distance went into a finding before, and only when outside; a
        // late check-out disputed as overtime had no location on record.
        $metadata = array_filter([
            'checkout_photo_path' => $input->photoPath,
            'checkout_idempotency_key' => $input->idempotencyKey,
            'checkout_ip_address' => $input->ipAddress,
            'checkout_signals' => $signals !== [] ? $signals : null,
            'checkout_latitude' => $input->latitude,
            'checkout_longitude' => $input->longitude,
            'checkout_geofence_verified' => $this->insidePlace($input, $employee),
        ], fn ($value) => $value !== null);

        // A record automatic check-out closed and nobody corrected: this is
        // the person's own check-out, and it replaces the system's guess. The
        // `auto_checkout` flag goes, since every reader takes it to mean the
        // system closed the day (MyShiftService, AttendanceReconciliation); what
        // was replaced is kept beside it. A pending correction stays pending
        // and still wins when approved.
        $replaced = $record->check_out !== null ? $record->check_out->copy() : null;
        $base = $record->metadata ?? [];
        if ($replaced !== null) {
            $base['auto_checkout_replaced'] = [
                'shift_end' => $replaced->toIso8601String(),
                'auto_checkout_at' => $base['auto_checkout_at'] ?? null,
                'replaced_at' => Carbon::now('UTC')->toIso8601String(),
            ];
            unset($base['auto_checkout'], $base['auto_checkout_at']);
        }

        $updates['metadata'] = $this->punchLog(
            array_merge($base, $metadata),
            $input,
            'check_out',
            $now,
            'applied',
        );

        $record->update($updates);

        if ($replaced !== null) {
            AuditLog::record('attendance.auto_checkout_replaced', $record, [
                'automatic_check_out' => $replaced->toIso8601String(),
                'check_out' => $now->toIso8601String(),
                'source' => $input->source->value,
            ]);
        }

        if ($record->shift && $record->status === AttendanceStatus::PRESENT && $this->leftEarly($record, $zone) && ! $this->isDayOff($record, $zone)) {
            $record->update(['status' => AttendanceStatus::EARLY_LEAVE]);
        }

        $flags = $this->inspector->inspect($record, $input, $employee, $settings, 'check_out', $now);
        if ($settings !== null) {
            $this->risk->score($record, $input, $employee, $settings, 'check_out', $flags);
            $record = $record->fresh() ?? $record;
        }

        AttendanceRecorded::dispatch($record);

        $this->webhook($record->tenant_id, 'attendance.checked_out', AttendanceWebhookPayload::of($record, $employee));

        return new AttendanceResult($record, punch: 'check_out', outcome: $this->outcomeFor($record, 'check_out', $zone));
    }

    /**
     * Re-derive the status of a record whose punches were changed after the
     * fact — an approved correction, a manual entry's typed times — by the
     * same rules a live punch is rated with.
     *
     * Only the three statuses the punches decide are touched. Voided, on-leave,
     * holiday and absent are decisions about the day, not readings of a clock,
     * and a record with no shift has nothing to be rated against.
     *
     * Before 2026-10-12 nothing did this: a correction that moved a record to
     * a full shift on time left it `early_leave` (attendance QA A5).
     */
    public function reclassify(AttendanceRecord $record): void
    {
        $rated = [AttendanceStatus::PRESENT, AttendanceStatus::LATE, AttendanceStatus::EARLY_LEAVE];

        if (! $record->shift || ! $record->check_in || ! in_array($record->status, $rated, true)) {
            return;
        }

        $zone = TenantTime::zone(Tenant::query()->find($record->tenant_id));

        $status = AttendanceStatus::from($this->shiftMatcher->calculateStatus(
            $record->check_in->copy()->setTimezone($zone),
            $record->shift,
            $record->workDate($zone),
        ));

        // A split shift's return from the gap, later than the second
        // segment's start plus grace, makes a present day late (AR-SPLIT-04).
        if ($status === AttendanceStatus::PRESENT && $this->returnedLate($record, $zone)) {
            $status = AttendanceStatus::LATE;
        }

        // As at a live check-out, a late arrival stays late however the day
        // ended: early departure is read only for someone who arrived on time.
        if ($status === AttendanceStatus::PRESENT && $this->leftEarly($record, $zone)) {
            $status = AttendanceStatus::EARLY_LEAVE;
        }

        // AR-MIN-06: on a day off nothing is late or early.
        if ($status !== AttendanceStatus::PRESENT && $this->isDayOff($record, $zone)) {
            $status = AttendanceStatus::PRESENT;
        }

        if ($status !== $record->status) {
            $record->update(['status' => $status]);
        }
    }

    /**
     * The minutes a `late` or `early_leave` record missed of its shift, read
     * from the same shift window the status was rated against: from the
     * shift's start to the check-in, plus from the check-out to the shift's
     * end. Grace decides whether a punch is late, not how late it is. Zero for
     * any other status or a record with no shift. $zone is the tenant's, when
     * the caller already knows it and reads many records.
     *
     * A record keeps `late` however the day ended, so someone 20 minutes late
     * who left three hours early was counted 20 minutes — the cap on a
     * lateness deduction, and what payroll was shown — until 2026-11-08.
     */
    public function missedMinutes(AttendanceRecord $record, ?string $zone = null, ?bool $dayOff = null): int
    {
        return $this->lateMinutes($record, $zone, $dayOff) + $this->earlyMinutes($record, $zone, $dayOff);
    }

    /**
     * From the shift's start to a `late` record's check-in. Zero on a day off
     * (AR-MIN-06). $dayOff is the caller's answer when it already has one for
     * the record's work date (the timesheet knows each cell's kind), so a batch
     * reader makes no query per record; null asks isDayOff(), and only for a
     * record that would otherwise be late.
     */
    public function lateMinutes(AttendanceRecord $record, ?string $zone, ?bool $dayOff = null): int
    {
        if (! $record->shift || ! $record->check_in || $record->status !== AttendanceStatus::LATE) {
            return 0;
        }

        $zone ??= TenantTime::zone(Tenant::query()->find($record->tenant_id));

        if ($dayOff ?? $this->isDayOff($record, $zone)) {
            return 0;
        }

        if ($record->shift->isSplit()) {
            return $this->splitLateMinutes($record, $zone);
        }

        [$shiftStart] = $record->shift->windowOn($record->workDate($zone), $zone);

        return max(0, (int) $shiftStart->diffInMinutes($record->check_in, false));
    }

    /**
     * A split shift's late minutes (AR-SPLIT-04): the arrival's lateness
     * against the start of the segment it arrived in, counted only when the
     * arrival was past that start plus grace, plus the late return.
     */
    private function splitLateMinutes(AttendanceRecord $record, string $zone): int
    {
        $shift = $record->shift;
        $start = $shift->arrivalStartOn($record->workDate($zone), $zone, $record->check_in);
        $arrival = $record->check_in->gt($start->copy()->addMinutes((int) $shift->grace_minutes))
            ? max(0, (int) $start->diffInMinutes($record->check_in, false))
            : 0;

        return $arrival + $this->lateReturnMinutes($record, $zone);
    }

    /**
     * The first return from the gap of a split shift's record that was checked
     * in before the gap opened: the first `in` of its breaks at or after the
     * first segment's end, of an absence that began before the second
     * segment. Null for a plain shift, a record that arrived in the second
     * segment, or one that never came back.
     */
    private function returnFromGap(AttendanceRecord $record, string $zone): ?Carbon
    {
        if (! $record->shift?->isSplit() || ! $record->check_in) {
            return null;
        }

        [[, $out], [$in]] = $record->shift->segmentsOn($record->workDate($zone), $zone);
        if ($record->check_in->gte($out)) {
            return null;
        }

        // Pair each `out` with the `in` that follows it. Only an absence that
        // began before the second segment is a return from the gap; one that
        // begins at or after it is an ordinary break (AR-SPLIT-04).
        $left = null;
        $returns = [];
        foreach ((array) ($record->metadata['breaks'] ?? []) as $entry) {
            if (! is_array($entry) || ! isset($entry['at'], $entry['type'])) {
                continue;
            }

            $at = Carbon::parse((string) $entry['at']);
            if ($entry['type'] === 'out') {
                $left = $at;
            } elseif ($entry['type'] === 'in') {
                if ($at->gte($out) && ($left === null || $left->lt($in))) {
                    $returns[] = $at;
                }
                $left = null;
            }
        }

        return collect($returns)->sort()->first();
    }

    /** Minutes from the second segment's start to the return, 0 when on time or not applicable. No grace taken off. */
    public function lateReturnMinutes(AttendanceRecord $record, string $zone): int
    {
        $returned = $this->returnFromGap($record, $zone);
        if ($returned === null) {
            return 0;
        }

        [, [$in]] = $record->shift->segmentsOn($record->workDate($zone), $zone);

        return max(0, (int) $in->diffInMinutes($returned, false));
    }

    /** Whether the return from the gap came after the second segment's start plus grace. */
    private function returnedLate(AttendanceRecord $record, string $zone): bool
    {
        $returned = $this->returnFromGap($record, $zone);
        if ($returned === null) {
            return false;
        }

        [, [$in]] = $record->shift->segmentsOn($record->workDate($zone), $zone);

        return $returned->gt($in->copy()->addMinutes((int) $record->shift->grace_minutes));
    }

    /** From an early departure's check-out to the shift's end. Zero on a day off; see lateMinutes(). */
    public function earlyMinutes(AttendanceRecord $record, ?string $zone, ?bool $dayOff = null): int
    {
        if (! $record->shift || ! $record->check_out || ! $this->isEarlyDeparture($record, $zone, $dayOff)) {
            return 0;
        }

        $zone ??= TenantTime::zone(Tenant::query()->find($record->tenant_id));

        // The scheduled work left after the check-out, segment by segment
        // (AR-SPLIT-05).
        if ($record->shift->isSplit()) {
            $left = 0;
            foreach ($record->shift->segmentsOn($record->workDate($zone), $zone) as [$from, $to]) {
                $left += max(0, (int) ($record->check_out->gt($from) ? $record->check_out : $from)->diffInMinutes($to, false));
            }

            return $left;
        }

        [, $shiftEnd] = $record->shift->windowOn($record->workDate($zone), $zone);

        return max(0, (int) $record->check_out->diffInMinutes($shiftEnd, false));
    }

    /**
     * Whether the record's work date is a day off for its employee: a rest day
     * by their shift or rotation, or a public holiday of their branch. A day of
     * approved leave is not one (how it is rated is undecided, AR-ABS-08).
     * Asks ExpectedDays: one set of queries per call.
     */
    public function isDayOff(AttendanceRecord $record, ?string $zone = null): bool
    {
        // Never a lazy load: the record's own employee when its caller loaded it, else one lookup.
        $employee = $record->relationLoaded('employee')
            ? $record->employee
            : Employee::query()->find($record->employee_id);

        if ($employee === null) {
            return false;
        }

        $zone ??= TenantTime::zone(Tenant::query()->find($record->tenant_id));

        return $this->dayOffOn($employee, $record->workDate($zone));
    }

    /** isDayOff() for an employee and a work date (Y-m-d), before any record exists. */
    public function dayOffOn(Employee $employee, string $workDate): bool
    {
        $kind = $this->expectedDays->onDate(collect([$employee]), Carbon::parse($workDate))[$employee->id] ?? null;

        return $kind === ExpectedDay::REST_DAY || $kind === ExpectedDay::HOLIDAY;
    }

    /**
     * Whether the record ended in an early departure: `early_leave`, or a
     * `late` arrival that also left before the early-departure threshold;
     * never on a day off.
     */
    private function isEarlyDeparture(AttendanceRecord $record, ?string $zone, ?bool $dayOff = null): bool
    {
        $early = $record->status === AttendanceStatus::EARLY_LEAVE
            || ($record->status === AttendanceStatus::LATE && $record->shift && $record->check_out
                && $this->leftEarly($record, $zone ?? TenantTime::zone(Tenant::query()->find($record->tenant_id))));

        if (! $early) {
            return false;
        }

        return ! ($dayOff ?? $this->isDayOff($record, $zone));
    }

    /** Whether the record's check-out came before its shift's early-departure threshold. */
    private function leftEarly(AttendanceRecord $record, string $zone): bool
    {
        if (! $record->shift || ! $record->check_in || ! $record->check_out) {
            return false;
        }

        // The shift's end on the record's work day, in the tenant's zone (see
        // processCheckIn). A shift that crosses midnight ends the next day:
        // leaving at 23:30 was once compared with that morning's 06:00 and so
        // never counted as early.
        [, $shiftEnd] = $record->shift->windowOn($record->workDate($zone), $zone);

        return $record->check_out->lt($shiftEnd->subMinutes($record->shift->early_departure_minutes));
    }

    /**
     * Whether the punch's fix is inside the branch or any of the person's
     * work sites, giving it the benefit of its reported accuracy
     * (AttendancePlaces). Null with no fix, or no place to be inside.
     */
    private function insidePlace(AttendanceInput $input, Employee $employee): ?bool
    {
        if ($input->latitude === null || $input->longitude === null) {
            return null;
        }

        $accuracy = $input->metadata['accuracy'] ?? null;

        return $this->places->check(
            $this->places->for($employee),
            $input->latitude,
            $input->longitude,
            is_numeric($accuracy) ? (float) $accuracy : null,
        )['inside'];
    }

    /** The same office networks the device gate reads (AttendanceDeviceGate). */
    private function onOfficeNetwork(AttendanceInput $input, AttendanceSetting $settings): bool
    {
        $networks = array_filter((array) ($settings->office_networks ?? []), 'is_string');

        return $networks !== [] && $input->ipAddress !== null && IpUtils::checkIp($input->ipAddress, $networks);
    }
}
