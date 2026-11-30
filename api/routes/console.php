<?php

use App\Jobs\AccrueLeaveBalancesJob;
use App\Jobs\ApplyDuePersonnelActionsJob;
use App\Jobs\BackfillBankAccountHashesJob;
use App\Jobs\CarryForwardLeaveBalancesJob;
use App\Jobs\CleanupExpiredDataJob;
use App\Jobs\GenerateMonthlyInvoicesJob;
use App\Jobs\HandleOverdueInvoicesJob;
use App\Jobs\NotifyExpiringTrialsJob;
use App\Jobs\ProcessDeviceInboundPunchesJob;
use App\Jobs\RecordHeldPunchesJob;
use App\Jobs\RollForwardHolidaysJob;
use App\Jobs\RunDashboardDigestsJob;
use App\Jobs\RunScheduledReportsJob;
use App\Jobs\ScanAttendanceAnomaliesJob;
use App\Jobs\ScanMissingPunchesJob;
use App\Jobs\SendApprovalRemindersJob;
use App\Jobs\SendExpiryRemindersJob;
use App\Models\Tenant;
use App\Services\Leave\LeaveYear;
use App\Services\Observability\QueueHealth;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Pull events from all registered biometric devices every 5 minutes
Schedule::command('devices:sync')->name('devices-sync')->everyFiveMinutes()->withoutOverlapping();

// A terminal that only sends to ETHR (ADMS, Hikvision push, ZKTeco or Suprema
// with no address) goes quiet while its organisation is at work: tell the
// tenant and HR admins, at most once a day per device. Every fifteen minutes,
// a multiple of the five the external scheduler caller ticks at; the limits
// (30 and 60 minutes) already allow for that caller running 10 to 20 minutes
// late. Skips pulled terminals, which PullDeviceEventsJob already reports.
Schedule::command('devices:watch-silence')->everyFifteenMinutes()->name('devices-watch-silence')->withoutOverlapping();

// Tell the admins when an account that follows its job title starts waiting for
// someone who may give it the role the title names. One notice per organisation
// per new set of waiting accounts, so a bulk change is one notice, not many.
Schedule::command('access:watch-held-titles')->everyFifteenMinutes()->name('access-watch-held-titles')->withoutOverlapping();

// Close check-ins left open past the shift's end, at the shift's end, for
// organisations that turned auto check-out on (AttendanceSetting). Every five
// minutes; ScheduleCatchUpCommand runs it once for any number of missed ticks,
// and it is idempotent, so a late run closes the same records the same way.
Schedule::command('attendance:auto-checkout')->everyFiveMinutes()->name('attendance-auto-checkout')->withoutOverlapping();

// Cross-punch patterns (shared phones, arrivals always on the grace edge),
// filed in the integrity queue. 16:00 UTC (19:00 EAT), after the day's punches.
Schedule::command('attendance:pattern-scan')->dailyAt('16:00')->name('attendance-pattern-scan')->withoutOverlapping();

// Punch reminders as web push, for phones where ETHR is closed (before the
// shift, grace run out, shift ended). Every five minutes; each reminder is a
// five-minute window and goes at most once per person per day.
Schedule::command('attendance:push-reminders')->everyFiveMinutes()->name('attendance-push-reminders')->withoutOverlapping();

// Give every organisation a working attendance setup: a default schedule,
// working week and holidays for one that has none (from before sign-up did it,
// or made in the platform console), and the default back for one that lost
// it. Hourly; idempotent, so the first run after a deploy is the backfill.
Schedule::command('attendance:baseline')->hourly()->name('attendance-baseline')->withoutOverlapping();
Schedule::command('attendance:purge-device-challenges')->daily()->name('attendance-purge-device-challenges')->withoutOverlapping();
Schedule::command('auth:purge-activation-codes')->daily()->name('auth-purge-activation-codes')->withoutOverlapping();

// Invite again anyone who has not activated three days after their last
// invitation, at most twice (owner decision, 2026-10-28). 06:00 UTC is 09:00 in
// Addis Ababa, when the person is likely to see it.
Schedule::command('invitations:send-reminders')->dailyAt('06:00')->name('invitations-send-reminders')->withoutOverlapping();

// Attendance selfie retention: delete photos whose 48-hour review ended, then
// announce the ones past the organisation's retention period. Hourly, so a
// deletion lands within an hour of the review's end; idempotent, so a late or
// repeated run deletes and announces nothing twice.
Schedule::command('attendance:photo-retention')->hourly()->name('attendance-photo-retention')->withoutOverlapping();

// Re-check verified custom domains every Monday, 03:00 UTC (06:00 EAT). Reports
// a domain whose TXT token or CNAME no longer checks out; never revokes one.
Schedule::command('tenancy:recheck-custom-domains')
    ->weeklyOn(1, '03:00')->name('recheck-custom-domains')->withoutOverlapping();

// The per-tenant sweeps below select Tenant::operational(): active tenants and
// unexpired trials, the same set Tenant::isActive() accepts. Not
// where('status', 'active'), which skipped every tenant on its six-month trial.

// Pushed terminal punches still waiting after two minutes: a run that failed
// all its tries leaves them pending and a heartbeat adds no row to queue
// another, so the evening's last punches would wait for the next new one.
Schedule::call(fn () => ProcessDeviceInboundPunchesJob::sweepStranded())->everyFiveMinutes()->name('device-inbox-sweep')->withoutOverlapping();

// Held punches of a badge whose number has since been written on one current
// employee are recorded without a click (BASELINE §25t). A name alone never.
Schedule::call(fn () => RecordHeldPunchesJob::sweep())->everyFiveMinutes()->name('held-punches-auto-record')->withoutOverlapping();

// Scan previous workday for missing punches — 18:30 EAT = 15:30 UTC
Schedule::call(function () {
    $yesterday = now()->subDay()->format('Y-m-d');
    Tenant::operational()->each(function (Tenant $tenant) use ($yesterday) {
        ScanMissingPunchesJob::dispatch($tenant->id, $yesterday)->onQueue('attendance');
    });
})->dailyAt('15:30')->name('scan-missing-punches')->withoutOverlapping();

// Accrue monthly leave entitlement — daily, 00:30 UTC (03:30 EAT). Daily, not on
// the 1st: an Ethiopian leave month starts mid-Gregorian-month. The job tops up
// to a target, so a run that finds nothing new changes nothing.
Schedule::call(function () {
    Tenant::operational()->each(function (Tenant $tenant) {
        AccrueLeaveBalancesJob::dispatch($tenant->id)->onQueue('default');
    });
})->dailyAt('00:30')->name('accrue-leave-balances')->withoutOverlapping();

// Carry unused leave into the new leave year — 01:00 UTC (04:00 EAT), on each of
// the first seven days of the organisation's leave year (1 January, or Meskerem 1
// on the Ethiopian year), so a missed run is caught up. The carry is assigned,
// not added, so a repeat changes nothing. After the first week a rejection, a
// cancellation or a recall of the old year's leave raises the carry itself
// (LVR-CARRY-05, LeaveBalanceService::recarry()), so the run is not needed for it.
Schedule::call(function () {
    Tenant::operational()->each(function (Tenant $tenant) {
        $leaveYear = LeaveYear::forTenant($tenant);
        if ($leaveYear->dayOfYear($leaveYear->today()) > 7) {
            return;
        }
        $toYear = $leaveYear->current();
        CarryForwardLeaveBalancesJob::dispatch($tenant->id, $toYear - 1, $toYear)
            ->onQueue('default');
    });
})->dailyAt('01:00')->name('carry-forward-leave-balances')->withoutOverlapping();

// Next year's holidays for every tenant, on the 1st of each month — 01:30 UTC
// (04:30 EAT). Monthly so a missed run or a new tenant is caught up; the roll
// is idempotent. Never the current year, so a holiday removed this year stays
// removed (audit N58).
Schedule::call(function () {
    $toYear = now()->year + 1;
    Tenant::operational()->each(function (Tenant $tenant) use ($toYear) {
        RollForwardHolidaysJob::dispatch($tenant->id, $toYear)->onQueue('default');
    });
})->monthlyOn(1, '01:30')->name('roll-forward-holidays')->withoutOverlapping();

// Scan the previous workday for attendance anomalies — 15:45 UTC, just after the
// missing-punch scan, so both read a settled day.
Schedule::call(function () {
    $yesterday = now()->subDay()->format('Y-m-d');
    Tenant::operational()->each(function (Tenant $tenant) use ($yesterday) {
        ScanAttendanceAnomaliesJob::dispatch($tenant->id, $yesterday)->onQueue('attendance');
    });
})->dailyAt('15:45')->name('scan-attendance-anomalies')->withoutOverlapping();

// Apply personnel actions whose effective date has come, at five past every
// hour. Hourly rather than daily so a change takes effect within the first hour
// of the organisation's own day, and a missed run is caught up by the next.
Schedule::call(function () {
    Tenant::operational()->each(function (Tenant $tenant) {
        ApplyDuePersonnelActionsJob::dispatch($tenant->id)->onQueue('default');
    });
})->hourlyAt(5)->name('apply-due-personnel-actions')->withoutOverlapping();

// Bank account hashes for the shared-account check before approval, on rows
// saved before the hash existed (2026-11-22). Only operational organisations
// with a row still to fill get a job, so once every row has one this queues
// nothing.
Schedule::call(function () {
    DB::table('employee_bank_details')
        ->whereNull('account_number_hash')
        ->whereNotNull('account_number')
        ->whereIn('tenant_id', Tenant::operational()->select('id'))
        ->distinct()
        ->pluck('tenant_id')
        ->each(fn (mixed $tenantId) => BackfillBankAccountHashesJob::dispatch((int) $tenantId));
})->hourlyAt(20)->name('backfill-bank-account-hashes')->withoutOverlapping();

// Where each organisation is between sign-up and using ETHR, for the console
// (docs/operations/TENANT-JOURNEY.md). Only snapshots older than fifty minutes
// are recomputed, so an hourly tick refreshes each once.
Schedule::command('ethr:refresh-tenant-journeys')
    ->hourlyAt(20)->name('refresh-tenant-journeys')->withoutOverlapping();

// Warn tenant admins at 30/7/1 days before trial expiry — 05:00 UTC (08:00 EAT)
Schedule::job(new NotifyExpiringTrialsJob, 'notifications')
    ->dailyAt('05:00')->name('notify-expiring-trials');

// Deliver scheduled reports. Hourly rather than daily so weekly/monthly schedules
// land near their configured time instead of whenever a single daily tick fires.
Schedule::job(new RunScheduledReportsJob, 'exports')
    ->hourly()->name('run-scheduled-reports')->withoutOverlapping();

// Deliver dashboard digests — same hourly-not-daily reasoning as scheduled reports.
Schedule::job(new RunDashboardDigestsJob, 'exports')
    ->hourly()->name('run-dashboard-digests')->withoutOverlapping();

// Remind approvers about requests waiting longer than 48h — 06:00 UTC (09:00 EAT),
// i.e. the start of the Ethiopian working day rather than overnight.
Schedule::call(function () {
    Tenant::operational()->each(function (Tenant $tenant) {
        SendApprovalRemindersJob::dispatch($tenant->id)->onQueue('notifications');
    });
})->dailyAt('06:00')->name('send-approval-reminders')->withoutOverlapping();

// Contracts, probation periods and documents ending soon, at the start of the
// Ethiopian working day like the approval reminders.
Schedule::call(function () {
    Tenant::operational()->each(function (Tenant $tenant) {
        SendExpiryRemindersJob::dispatch($tenant->id)->onQueue('notifications');
    });
})->dailyAt('06:05')->name('send-expiry-reminders')->withoutOverlapping();

// The three billing-and-cleanup entries below carry a ->name() and, unlike every
// other entry in this file, deliberately NOT ->withoutOverlapping(). Both halves
// were decided on 2026-11-13; the names were simply missing, and the absent
// mutex needs the reasoning written down so it is not "fixed" later.
//
// Why a name: `schedule:list` showed these three as `App\Jobs\…` while every
// neighbour showed a readable slug, and the per-task run ledger this file is
// heading for (OPERATIONS-CENTRE-SPEC.md G3) keys on the event name. A ledger
// half-keyed on class names is a ledger nobody can read.
//
// Why no mutex. For a Schedule::job() the event's "run" is only the dispatch, so
// the mutex is held for microseconds and guards nothing that is not already
// guarded twice over:
//
//   1. CronRunner::exclusively() holds a `cron:schedule` cache lock around the
//      WHOLE scheduler run, shared by the /cron/schedule endpoint and the
//      after-response hook, so two scheduler runs cannot overlap at all.
//   2. Each of these three is re-run safe in its own right, which is the
//      property that actually matters, because the lock has a 110 s TTL and a
//      run that outlives it (ethr:backup is in the same sweep) could in
//      principle let a second caller replay the window — ethr:schedule-run only
//      writes its last-run marker at the end. generateMonthlyInvoice() is
//      idempotent per calendar month and says so; HandleOverdueInvoicesJob
//      advances invoices by status, so a second pass selects nothing; and
//      CleanupExpiredDataJob deletes expired rows, where a repeat is a no-op.
//
// Against that, Laravel's default mutex expiry is 1440 minutes. A process killed
// between creating the mutex and releasing it — this host kills long web
// requests — would block a DAILY entry for 24 hours. That trades a harmless
// repeat for a skipped day of dunning or cleanup, which is the worse failure.
// If one of these ever stops being re-run safe, fix the job, not this line.

// Generate monthly invoices on the 1st of each month at 03:00 UTC (06:00 EAT)
Schedule::job(new GenerateMonthlyInvoicesJob)->monthlyOn(1, '03:00')->name('generate-monthly-invoices');

// Handle overdue invoices daily at 04:00 UTC (07:00 EAT)
Schedule::job(new HandleOverdueInvoicesJob)->dailyAt('04:00')->name('handle-overdue-invoices');

// Cleanup expired data daily at 02:00 UTC (05:00 EAT)
// Notifications: 90 days, Webhook deliveries: 30 days, Import staging: 7 days
Schedule::job(new CleanupExpiredDataJob)->dailyAt('02:00')->name('cleanup-expired-data');

// Full backup daily at 01:00 UTC (04:00 EAT) — before the 02:00 cleanup, so a
// backup always exists from before data was pruned rather than after.
//
// --off-host is not set here on purpose. Off-host credentials may not exist
// yet, and a scheduled task that fails every night is a scheduled task people
// mute. Add it to this line once the disk is configured; until then the command
// warns on every run that the backup only exists on the host it protects.
//
// On shared hosting this arrives via an external caller POSTing to
// /api/v1/cron/schedule on a timer — GitHub Actions, every five minutes — not via
// a daemon and not via a Plesk Scheduled Task, which G0-D measured as absent.
// 01:00 is a multiple of five, so the */5 caller reaches it; an entry scheduled at
// a minute that is not would never run at all. See docs/deployment/BACKUP-RESTORE.md.
// No --keep here on purpose: the command falls back to config('backup.keep'),
// so BACKUP_KEEP governs retention per environment. Passing it here would
// override the env var on every host and re-create the defect where lowering
// retention on a 5 GB plan had no effect. See config/backup.php.
Schedule::command('ethr:backup')
    ->dailyAt('01:00')
    ->name('ethr-backup')
    ->withoutOverlapping();

// Scheduler heartbeat — the cheapest entry here and the one that makes the rest
// observable. Everything asynchronous in ETHR arrives through an external caller
// POSTing to /api/v1/cron/schedule on a timer; if that stops, jobs stop and
// nothing says so. This records that the scheduler ran, so the health endpoint,
// /admin/operations and `ethr:queue:check` can tell "quiet" from "dead".
// Because the caller is off-host, there is no cron entry to inspect and this
// beat is the ONLY signal the host has.
//
// Which of those three is watched in production: the health endpoint, polled by
// an off-host monitor. `ethr:queue:check` is a command for a terminal — nothing
// here runs it, and nothing should, since a watchdog this scheduler starts
// cannot report that this scheduler stopped (docs/operations/QUEUE-MONITORING.md).
//
// `everyMinute()` is correct and is not a cadence claim: it means "beat on every
// scheduler invocation". With the */5 caller that is a beat every five minutes,
// against a 900 s staleness threshold — a 3x margin. Do not "fix" this to
// everyFiveMinutes(): pinning it to the caller's current cadence is what breaks
// when the cadence changes.
//
// Deliberately not ->withoutOverlapping(): that takes a cache lock, and a lock
// left behind by a killed run would suppress the very signal this exists to
// emit.
Schedule::call(fn () => app(QueueHealth::class)->beat())
    ->everyMinute()
    ->name('scheduler-heartbeat');
