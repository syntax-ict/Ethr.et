<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\DnsResolver;
use App\Contracts\SmsSender;
use App\Enums\EmployeeStatus;
use App\Events\AttendanceRecorded;
use App\Events\DeviceOffline;
use App\Events\DeviceSilent;
use App\Events\DeviceSyncFailed;
use App\Events\EmployeeTransitioned;
use App\Events\PayrollApproved;
use App\Events\PayrollProcessed;
use App\Events\PayrollRunFailed;
use App\Events\TenantCreated;
use App\Events\TitleAccessHeld;
use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Middleware\EnforceSessionIdleTimeout;
use App\Listeners\BrandMail;
use App\Listeners\CloseLeaverLogin;
use App\Listeners\HoldMailOverBudget;
use App\Listeners\InvalidateDashboardCache;
use App\Listeners\NotifyDeviceOffline;
use App\Listeners\NotifyDeviceSilent;
use App\Listeners\NotifyDeviceSyncFailed;
use App\Listeners\NotifyPayrollProcessed;
use App\Listeners\NotifyPayrollRunFailed;
use App\Listeners\NotifyPayslipsReleased;
use App\Listeners\NotifyTitleAccessHeld;
use App\Listeners\ProvisionTenant;
use App\Listeners\PushDatabaseNotification;
use App\Listeners\StartExitClearance;
use App\Models\ApiKey;
use App\Models\AttendanceConflict;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceIntegrityFlag;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSetting;
use App\Models\DisciplinaryCase;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\PayrollPayDifference;
use App\Models\PayrollRun;
use App\Models\Permission;
use App\Models\PersonalAccessToken;
use App\Models\PersonnelAction;
use App\Models\ProfileUpdateRequest;
use App\Models\RetirementCase;
use App\Models\ShiftRotation;
use App\Models\User;
use App\Notifications\Channels\SmsChannel;
use App\Policies\AttendanceConflictPolicy;
use App\Policies\AttendanceCorrectionPolicy;
use App\Policies\AttendanceRecordPolicy;
use App\Policies\DisciplinaryCasePolicy;
use App\Policies\EmployeePolicy;
use App\Policies\LeaveRequestPolicy;
use App\Policies\OvertimeRequestPolicy;
use App\Policies\PayrollPayDifferencePolicy;
use App\Policies\PayrollRunPolicy;
use App\Policies\PersonnelActionPolicy;
use App\Policies\ProfileUpdateRequestPolicy;
use App\Policies\RetirementCasePolicy;
use App\Policies\ShiftRotationPolicy;
use App\Services\Attendance\AbsenceWindow;
use App\Services\Attendance\DayReading;
use App\Services\Attendance\Device\AttendanceDeviceGate;
use App\Services\Attendance\RecordDayShares;
use App\Services\Auth\SessionIdleTimeout;
use App\Services\Device\DeviceCommandQueue;
use App\Services\Dns\SystemDnsResolver;
use App\Services\Payroll\AttendanceReconciliation;
use App\Services\Sms\ConfiguredSmsSender;
use App\Services\Sso\SamlProvider;
use App\Services\Sso\SsoProviderInterface;
use App\Support\Mail\FreshTextMarkdown;
use App\Support\Mail\SmtpTransportWithCaFile;
use App\Support\MailBrand;
use App\Support\Scramble\DescribeApiDocument;
use App\Support\Scramble\GroupOperationsByDomain;
use App\Support\Scramble\TypeLoadedRelationOverlays;
use App\Support\ThrottleIdentity;
use Dedoc\Scramble\Scramble;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken as SanctumToken;
use Laravel\Sanctum\Sanctum;
use Sentry\Laravel\Integration;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if (class_exists(Scramble::class)) {
            // Must stay in register(): Scramble reads this flag in bootingPackage().
            Scramble::ignoreDefaultRoutes();
        }

        $this->app->bind(SsoProviderInterface::class, SamlProvider::class);
        $this->app->bind(DnsResolver::class, SystemDnsResolver::class);

        $this->app->singleton(SmsSender::class, fn ($app) => $app->make(ConfiguredSmsSender::class));

        $this->app->scoped(MailBrand::class);

        $this->app->scoped(AbsenceWindow::class);

        // What `attendance.day_reading` says is resolved once and kept for the request or the job.
        $this->app->scoped(DayReading::class);

        // What a list of records shows of its days, read once for the page.
        $this->app->scoped(RecordDayShares::class);

        $this->app->extend(Markdown::class, fn (Markdown $markdown, $app) => new FreshTextMarkdown($app->make('view'), [
            'theme' => config('mail.markdown.theme', 'default'),
            'paths' => config('mail.markdown.paths', []),
            'extensions' => config('mail.markdown.extensions', []),
        ]));
    }

    public function boot(): void
    {
        if (class_exists(Scramble::class)) {
            // Registered in boot(), not register(), and the ordering is load-bearing.
            // Scramble appends its own defaults in bootingPackage() — including
            // AddDocumentTags, which *overwrites* $document->tags with tags built
            // from #[Group] attributes. Document transformers run in append order, so
            // anything registered during register() is silently undone by it. Booting
            // after the package puts this last, where it wins.
            //
            // Groups 310 operations into the product's own domains instead of 83
            // controller-name tags, fills in the summaries controllers do not supply,
            // and gives the document real tag prose and server URLs.
            Scramble::configure()
                ->withOperationTransformers(GroupOperationsByDomain::class)
                ->withDocumentTransformers(DescribeApiDocument::class)
                ->withDocumentTransformers(TypeLoadedRelationOverlays::class);
        }

        // Fail closed on the single most damaging production misconfiguration:
        // shipping with APP_DEBUG=true. That leaks stack traces, env values and
        // query bindings in every error response (RFC-7807 `detail`). The env
        // example defaults to APP_ENV=local/APP_DEBUG=true for developer
        // convenience, so an operator who copies it without flipping the flag
        // would otherwise expose the whole app. Refuse to boot instead.
        if ($this->app->isProduction() && (bool) config('app.debug') === true) {
            throw new \RuntimeException(
                'APP_DEBUG must be false when APP_ENV=production. Refusing to boot with debug output enabled.'
            );
        }

        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        JsonResource::withoutWrapping();

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        // The tenant's `session_timeout_minutes`, for bearer tokens. Inside the
        // guard because that is the last point before Sanctum overwrites
        // `last_used_at` with this request (audit N6).
        Sanctum::authenticateAccessTokensUsing(
            fn (SanctumToken $token, bool $isValid): bool => $isValid && ! SessionIdleTimeout::tokenIsIdle($token),
        );

        // A fresh sign-in starts the idle clock afresh. Without this a browser
        // that signed out and back in kept its session's old activity stamp,
        // and the new session could be expired by its first request.
        Event::listen(Login::class, function (): void {
            $request = request();
            if ($request->hasSession()) {
                $request->session()->put(EnforceSessionIdleTimeout::SESSION_KEY, now()->getTimestamp());
            }
        });

        // A failed queued job used to leave no trace outside the `failed_jobs`
        // table and the admin dashboard, so nothing announced it. That is how
        // ScanAttendanceAnomaliesJob came to fail on every scheduled run —
        // found only by opening the health endpoint for an unrelated reason.
        //
        // Queue failures are the class of error most likely to go unnoticed:
        // there is no user watching a response, and a retry exhausting itself
        // looks exactly like nothing happening.
        Queue::failing(function (JobFailed $event): void {
            Log::error('Queued job failed', [
                'job' => $event->job->resolveName(),
                'queue' => $event->job->getQueue(),
                'connection' => $event->connectionName,
                'attempts' => $event->job->attempts(),
                'exception' => $event->exception->getMessage(),
            ]);

            // Reported explicitly rather than relying on log-channel forwarding,
            // so the alert carries the stack trace and survives a logging config
            // that does not route errors onward.
            if (app()->bound('sentry')) {
                Integration::captureUnhandledException($event->exception);
            }
        });

        Event::listen(TenantCreated::class, ProvisionTenant::class);
        Event::listen(NotificationSent::class, PushDatabaseNotification::class);
        // BrandMail first: it returns nothing, and a listener ahead of it that returned
        // true would stop the rest, leaving the previous mail's brand on this one.
        Event::listen(NotificationSending::class, BrandMail::class);
        Event::listen(NotificationSending::class, HoldMailOverBudget::class);
        Event::listen(DeviceOffline::class, NotifyDeviceOffline::class);
        Event::listen(DeviceSyncFailed::class, NotifyDeviceSyncFailed::class);
        Event::listen(DeviceSilent::class, NotifyDeviceSilent::class);
        Event::listen(TitleAccessHeld::class, NotifyTitleAccessHeld::class);
        Event::listen(PayrollRunFailed::class, NotifyPayrollRunFailed::class);
        Event::listen(AttendanceRecorded::class, [InvalidateDashboardCache::class, 'handleAttendance']);
        Event::listen(PayrollProcessed::class, [InvalidateDashboardCache::class, 'handlePayroll']);
        Event::listen(PayrollProcessed::class, NotifyPayrollProcessed::class);
        Event::listen(PayrollApproved::class, NotifyPayslipsReleased::class);
        Event::listen(EmployeeTransitioned::class, CloseLeaverLogin::class);
        Event::listen(EmployeeTransitioned::class, StartExitClearance::class);

        // A cached attendance reconciliation is stale once anything it reads
        // changes for that organisation (AttendanceReconciliation::forget).
        foreach ([
            AttendanceRecord::class,
            AttendanceCorrection::class,
            LeaveRequest::class,
            OvertimeRequest::class,
            AttendanceIntegrityFlag::class,
            AttendanceConflict::class,
            AttendanceSetting::class,
        ] as $source) {
            $source::saved(static function (Model $row): void {
                if (is_numeric($row->getAttribute('tenant_id'))) {
                    AttendanceReconciliation::forget((int) $row->getAttribute('tenant_id'));
                }
            });
        }

        // Devices that take commands follow the people of their branch: a new
        // hire is added, a rename or new badge is sent, a leaver is removed
        // (DeviceCommandQueue). A failure here must never fail the save — the
        // table does not exist between a deploy and its `migrate`.
        Employee::saved(function (Employee $employee): void {
            try {
                app(DeviceCommandQueue::class)->employeeSaved($employee);
            } catch (Throwable $e) {
                report($e);
            }
        });
        Employee::deleted(function (Employee $employee): void {
            try {
                app(DeviceCommandQueue::class)->employeeDeleted($employee);
            } catch (Throwable $e) {
                report($e);
            }
        });

        // A leaver's attendance phone stops punching and can be handed to a
        // colleague (AttendanceDeviceGate::employeeLeft). Same rule as above:
        // a failure is reported, never allowed to fail the save.
        Employee::saved(function (Employee $employee): void {
            if ($employee->wasChanged('status') && in_array($employee->status, EmployeeStatus::leaving(), true)) {
                try {
                    app(AttendanceDeviceGate::class)->employeeLeft($employee);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        });
        Employee::deleted(function (Employee $employee): void {
            try {
                app(AttendanceDeviceGate::class)->employeeLeft($employee);
            } catch (Throwable $e) {
                report($e);
            }
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Applied to the whole api group (bootstrap/app.php). Five requests a
        // second sustained per signed-in user is far above what the busiest
        // page fires, and it caps scripted scraping by one account. Guests are
        // keyed by IP. An API key has a budget of its own: keyed by its
        // creator, one busy integration spent the console's allowance and
        // locked the admin who made it out of their own pages (API/webhook
        // end-to-end test, 2026-10-14, D4).
        RateLimiter::for('api-global', function (Request $request) {
            // A device webhook has the `device-webhook` limiter on its route:
            // one limiter check per post instead of two.
            if ($request->is('api/v1/devices/webhook/*')) {
                return Limit::none();
            }

            $apiKey = $request->attributes->get(AuthenticateApiKey::ATTRIBUTE);
            if ($apiKey instanceof ApiKey) {
                return Limit::perMinute(300)->by('api-key:'.$apiKey->id);
            }

            return Limit::perMinute(300)->by($request->user()?->id ?: $request->ip());
        });

        // A terminal re-sends a refused event at once instead of backing off,
        // so this is a ceiling against a broken or abusive sender, not a
        // delivery pace. Keyed per address with its own prefix, so it never
        // shares the guests' bucket at an office NAT.
        RateLimiter::for('device-webhook', function (Request $request) {
            return Limit::perMinute(600)->by('device-webhook:'.$request->ip());
        });

        // A kiosk's admin PIN is four to eight digits, guessed at a shared
        // terminal that holds the token. Five tries a minute per kiosk puts
        // every four-digit PIN more than a day away; each exit is audited.
        RateLimiter::for('kiosk-exit', function (Request $request) {
            return Limit::perMinute(5)->by('kiosk-exit:'.hash('sha256', (string) $request->post('token')));
        });

        // Redeeming an in-person activation code. Per address, so one office
        // NAT is not locked out by a stranger, and per organisation and
        // employee code, so a guess at one person's code cannot be spread
        // across many addresses. The code itself locks after five wrong tries.
        // The organisation is the one the request resolved to, not the body's
        // spelling of it, so writing the same address another way is the
        // same counter.
        RateLimiter::for('activation', function (Request $request) {
            $who = hash('sha256', ThrottleIdentity::organisation().'|'.mb_strtolower(trim((string) $request->input('employee_code'))));

            return [
                Limit::perMinute(20)->by('activation-ip:'.$request->ip()),
                Limit::perMinute(10)->by('activation-who:'.$who),
            ];
        });

        // The organisation sign-in page asks for its branding once per view.
        // Under the shared `api` limiter (60/min per guest IP) an office behind
        // one NAT address — the norm here — ran out at shift change, and the
        // page fell back to unbranded (production QA 2026-10-11, G3). Read-only,
        // public, and answered from the tenant cache.
        RateLimiter::for('tenant-context', function (Request $request) {
            return Limit::perMinute(300)->by($request->ip());
        });

        // Unauthenticated, cheap, and cached — but unauthenticated, so bounded
        // per IP rather than left to the global guest budget alone.
        RateLimiter::for('public-catalogue', function (Request $request) {
            return Limit::perMinute(120)->by($request->ip());
        });

        // Keyed to the account as well as the address. Per IP alone, it counted
        // every login — successful ones too — so an office behind one NAT
        // address (the norm here) locked its 11th person out at 8:00.
        // Guessing one account's password stays at 10/min (and
        // RateLimitLoginAttempts adds a 15-minute lockout on failures); the
        // per-IP ceiling still bounds spraying many accounts from one address.
        // ThrottleIdentity: a phone number counts once however it is written.
        RateLimiter::for('auth', function (Request $request) {
            $account = ThrottleIdentity::of($request->input('identifier')
                ?? $request->input('email')
                ?? $request->input('phone'));

            return [
                Limit::perMinute(10)->by('auth-account:'.$account.'|'.ThrottleIdentity::organisation().'|'.$request->ip()),
                Limit::perMinute(100)->by('auth-ip:'.$request->ip()),
            ];
        });

        // `/health` has to stay unauthenticated — uptime probes cannot log in —
        // but each call fans a single HTTP request out into several backend
        // round trips (primary DB, read replica, cache, queue depth, storage).
        // Apache applies no per-IP limit on the shared-hosting target, so this
        // limiter is the only brake. 30/min is well above what any real probe
        // needs.
        RateLimiter::for('health', function (Request $request) {
            return Limit::perMinute(30)->by($request->ip());
        });

        // The platform console fans out into cross-tenant queries (every tenant's
        // headcount, the whole audit trail, the failed-job table) and drives queue
        // operations, none of which the per-tenant budgets below describe. Keyed
        // to the operator, not the IP, so one operator cannot exhaust another's
        // budget from a shared office address. Generous enough that no legitimate
        // console session notices it; low enough to bound a scripted sweep of the
        // audit log or the user-search endpoint.
        // The cron routes are guarded by a shared secret, so the limiter is not
        // the access control — it is the brake on guessing one. Keyed to the IP
        // and deliberately tight: a legitimate caller fires at most once a
        // minute per task, so 10 leaves ample headroom for a retry while
        // capping an online search at 14,400 attempts a day against a 32-char
        // minimum token. It counts REJECTED requests too -- which is only true
        // because the route lists `throttle:cron` BEFORE VerifyCronToken; the
        // other order would brake legitimate callers and nobody else.
        RateLimiter::for('cron', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        // ZKTeco ADMS check-ins: a device polls every half minute and uploads
        // as people punch, so the limit is per device serial and address, and
        // generous — a burst at shift change is a queue of real punches.
        RateLimiter::for('adms', function (Request $request) {
            return Limit::perMinute(240)->by('adms:'.substr((string) $request->query('SN'), 0, 64).'|'.$request->ip());
        });

        RateLimiter::for('platform-admin', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        // Each new help request emails the organisation's support people or
        // ETHR, so a stuck button or a script cannot flood their inboxes.
        RateLimiter::for('support', function (Request $request) {
            return Limit::perHour(10)->by('support:'.($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('support-reply', function (Request $request) {
            return Limit::perMinute(10)->by('support-reply:'.($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('uploads', function (Request $request) {
            return Limit::perMinute(30)->by($request->user()?->id ?: $request->ip());
        });

        // Per address asked for, by email or phone, else per caller; a phone
        // number counts once however it is written. Each code is an SMS against
        // the platform's shared daily cap, so one address is also held to 10 an
        // hour and one caller to 30 a minute across addresses: rewriting one
        // number used to empty the whole platform's cap in minutes (security
        // review 2026-10-30).
        RateLimiter::for('otp', function (Request $request) {
            $email = $request->input('email');
            $key = is_string($email) && $email !== ''
                ? 'email:'.ThrottleIdentity::of($email)
                : 'phone:'.(ThrottleIdentity::of($request->input('phone')) ?: $request->ip());

            return [
                Limit::perMinute(3)->by('otp:'.$key),
                Limit::perHour(10)->by('otp-hour:'.$key),
                Limit::perMinute(30)->by('otp-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('payroll-process', function (Request $request) {
            return Limit::perHour(2)->by('tenant:'.($request->user()?->tenant_id ?: $request->ip()));
        });

        // A long list is added a slice at a time and the browser asks again
        // until it is done: a few requests a minute, each up to twelve
        // seconds. Thirty leaves room for short slices and stops a loop that
        // never ends from spending the account's whole allowance.
        RateLimiter::for('migration-commit', function (Request $request) {
            return Limit::perMinute(30)->by('migration-commit:'.($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('imports', function (Request $request) {
            return Limit::perHour(5)->by('tenant:'.($request->user()?->tenant_id ?: $request->ip()));
        });

        // Every rename keeps the old name reserved for the organisation, so an
        // unbounded loop could hoard names. Five an hour is plenty for a typo.
        RateLimiter::for('address-rename', function (Request $request) {
            return Limit::perHour(5)->by('tenant:'.($request->user()?->tenant_id ?: $request->ip()));
        });

        RateLimiter::for('dashboard', function (Request $request) {
            return Limit::perMinute(30)->by($request->user()?->id ?: $request->ip());
        });

        // Every run reads a tenant's attendance or payslips and renders a file.
        RateLimiter::for('reports', function (Request $request) {
            return Limit::perMinute(20)->by('reports:'.($request->user()?->id ?: $request->ip()));
        });

        // Each test is a real message the platform pays for.
        RateLimiter::for('sms-test', function (Request $request) {
            return Limit::perHour(10)->by('sms-test:'.($request->user()?->id ?: $request->ip()));
        });

        // Each test writes to storage the platform pays for.
        RateLimiter::for('backup-storage-test', function (Request $request) {
            return Limit::perHour(10)->by('backup-storage-test:'.($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('backup-key', function (Request $request) {
            return Limit::perHour(5)->by('backup-key:'.($request->user()?->id ?: $request->ip()));
        });

        // Each run is a full backup and, when configured, an upload.
        RateLimiter::for('backup-run', function (Request $request) {
            return Limit::perHour(4)->by('backup-run:'.($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('webhooks-test', function (Request $request) {
            return Limit::perHour(10)->by('tenant:'.($request->user()?->tenant_id ?: $request->ip()));
        });

        // `sms` is a first-class channel name so notifications can declare it in
        // via() the same way they declare mail; the channel itself decides whether
        // the configured driver can actually deliver.
        Notification::extend('sms', fn ($app) => new SmsChannel($app->make(SmsSender::class)));

        // The framework SMTP transport, plus MAIL_CA_FILE: the production mail
        // provider omits its intermediate certificate (see the class).
        Mail::extend('smtp', fn (array $config) => SmtpTransportWithCaFile::create($this->app, $config));

        Gate::policy(Employee::class, EmployeePolicy::class);
        Gate::policy(AttendanceRecord::class, AttendanceRecordPolicy::class);
        Gate::policy(AttendanceCorrection::class, AttendanceCorrectionPolicy::class);
        Gate::policy(OvertimeRequest::class, OvertimeRequestPolicy::class);
        Gate::policy(AttendanceConflict::class, AttendanceConflictPolicy::class);
        Gate::policy(PayrollRun::class, PayrollRunPolicy::class);
        Gate::policy(PayrollPayDifference::class, PayrollPayDifferencePolicy::class);
        Gate::policy(LeaveRequest::class, LeaveRequestPolicy::class);
        Gate::policy(ShiftRotation::class, ShiftRotationPolicy::class);
        Gate::policy(ProfileUpdateRequest::class, ProfileUpdateRequestPolicy::class);
        // These three worked already — Laravel 12 auto-discovers
        // App\Policies\{Model}Policy — so this is consistency, not a fix: the
        // list stays the single readable answer to "what is authorized", rather
        // than one that silently under-reports by three.
        Gate::policy(DisciplinaryCase::class, DisciplinaryCasePolicy::class);
        Gate::policy(PersonnelAction::class, PersonnelActionPolicy::class);
        Gate::policy(RetirementCase::class, RetirementCasePolicy::class);

        Gate::before(function (User $user, string $ability): ?bool {
            if (Permission::isKnownAbility($ability)) {
                return $user->hasPermission($ability);
            }

            return null;
        });

        // Consumed by Scramble's RestrictedDocsAccess middleware (see
        // config/scramble.php). Outside the local environment, GET /api/docs is
        // refused unless this passes — the docs enumerate every operation and its
        // schemas, which is a map of the whole product and not something to serve
        // anonymously. Deliberately not a Permission ability: it is a platform
        // concern, not a tenant-delegatable one, so Gate::before above returns
        // null for it and execution reaches here.
        Gate::define('viewApiDocs', fn (User $user): bool => $user->isSuperAdmin());
    }
}
