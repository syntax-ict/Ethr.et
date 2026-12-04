<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Http\Controllers\Api\V1\Accounting\AccountingController;
use App\Http\Controllers\Api\V1\Admin\AdminDashboardController;
use App\Http\Controllers\Api\V1\Admin\AdminDeviceCaptureController;
use App\Http\Controllers\Api\V1\Admin\AdminFeatureController;
use App\Http\Controllers\Api\V1\Admin\AdminMarketingController;
use App\Http\Controllers\Api\V1\Admin\AdminPlanController;
use App\Http\Controllers\Api\V1\Admin\AdminStatutoryLayoutController;
use App\Http\Controllers\Api\V1\Admin\AdminSupportController;
use App\Http\Controllers\Api\V1\Admin\AdminTenantController;
use App\Http\Controllers\Api\V1\Admin\AdminTenantJourneyController;
use App\Http\Controllers\Api\V1\Admin\BackupDriveController;
use App\Http\Controllers\Api\V1\Admin\BackupStorageController;
use App\Http\Controllers\Api\V1\Admin\PlatformSettingsController;
use App\Http\Controllers\Api\V1\Admin\SmsDeliveryController;
use App\Http\Controllers\Api\V1\Analytics\AnalyticsController;
use App\Http\Controllers\Api\V1\Announcement\AnnouncementController;
use App\Http\Controllers\Api\V1\Announcement\AnnouncementCoverController;
use App\Http\Controllers\Api\V1\Announcement\AnnouncementFileController;
use App\Http\Controllers\Api\V1\ApiKey\ApiKeyController;
use App\Http\Controllers\Api\V1\Approval\ApprovalController;
use App\Http\Controllers\Api\V1\Approval\ApprovalWorkflowController;
use App\Http\Controllers\Api\V1\Attendance\AttendanceConflictController;
use App\Http\Controllers\Api\V1\Attendance\AttendanceController;
use App\Http\Controllers\Api\V1\Attendance\AttendanceCorrectionController;
use App\Http\Controllers\Api\V1\Attendance\AttendanceDeviceController;
use App\Http\Controllers\Api\V1\Attendance\AttendanceImportController;
use App\Http\Controllers\Api\V1\Attendance\AttendanceIntegrityController;
use App\Http\Controllers\Api\V1\Attendance\AttendanceIntelligenceController;
use App\Http\Controllers\Api\V1\Attendance\AttendancePhotoController;
use App\Http\Controllers\Api\V1\Attendance\AttendancePresenceController;
use App\Http\Controllers\Api\V1\Attendance\AttendanceSettingController;
use App\Http\Controllers\Api\V1\Attendance\AttendanceSiteController;
use App\Http\Controllers\Api\V1\Attendance\AttendanceVisitController;
use App\Http\Controllers\Api\V1\Attendance\BranchAttendanceController;
use App\Http\Controllers\Api\V1\Attendance\EmployeeAttendanceModeController;
use App\Http\Controllers\Api\V1\Attendance\EmployeeKioskPinController;
use App\Http\Controllers\Api\V1\Attendance\KioskAttendanceController;
use App\Http\Controllers\Api\V1\Attendance\ManualAttendanceController;
use App\Http\Controllers\Api\V1\Attendance\MobileAttendanceController;
use App\Http\Controllers\Api\V1\Attendance\MyAttendanceExceptionsController;
use App\Http\Controllers\Api\V1\Attendance\MyShiftController;
use App\Http\Controllers\Api\V1\Attendance\OfflineSyncController;
use App\Http\Controllers\Api\V1\Attendance\OvertimeRequestController;
use App\Http\Controllers\Api\V1\Attendance\QrAttendanceController;
use App\Http\Controllers\Api\V1\Auth\ActivationRedeemController;
use App\Http\Controllers\Api\V1\Auth\FindOrganisationController;
use App\Http\Controllers\Api\V1\Auth\LandingFeedController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\MeController;
use App\Http\Controllers\Api\V1\Auth\MfaSetupController;
use App\Http\Controllers\Api\V1\Auth\MfaVerifyController;
use App\Http\Controllers\Api\V1\Auth\OtpController;
use App\Http\Controllers\Api\V1\Auth\OwnPhoneController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Auth\RefreshController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Auth\SessionClaimController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\Auth\SsoController;
use App\Http\Controllers\Api\V1\Auth\SubdomainCheckController;
use App\Http\Controllers\Api\V1\Auth\TenantContextController;
use App\Http\Controllers\Api\V1\Auth\TrustedDeviceController;
use App\Http\Controllers\Api\V1\Billing\BillingController;
use App\Http\Controllers\Api\V1\ContactController;
use App\Http\Controllers\Api\V1\Cron\CronRunController;
use App\Http\Controllers\Api\V1\Dashboard\AlertThresholdController;
use App\Http\Controllers\Api\V1\Dashboard\DashboardController;
use App\Http\Controllers\Api\V1\Dashboard\DashboardDigestController;
use App\Http\Controllers\Api\V1\Dashboard\ExecutiveDashboardController;
use App\Http\Controllers\Api\V1\Device\DeviceCommandController;
use App\Http\Controllers\Api\V1\Device\DeviceController;
use App\Http\Controllers\Api\V1\Device\DeviceEnrollmentController;
use App\Http\Controllers\Api\V1\Device\DeviceQuarantineController;
use App\Http\Controllers\Api\V1\Device\UnmatchedPunchController;
use App\Http\Controllers\Api\V1\Directory\DirectoryController;
use App\Http\Controllers\Api\V1\Employee\BankDetailController;
use App\Http\Controllers\Api\V1\Employee\DisciplinaryCaseController;
use App\Http\Controllers\Api\V1\Employee\EducationController;
use App\Http\Controllers\Api\V1\Employee\EmergencyContactController;
use App\Http\Controllers\Api\V1\Employee\EmployeeAttendanceTimelineController;
use App\Http\Controllers\Api\V1\Employee\EmployeeBulkController;
use App\Http\Controllers\Api\V1\Employee\EmployeeContractController;
use App\Http\Controllers\Api\V1\Employee\EmployeeController;
use App\Http\Controllers\Api\V1\Employee\EmployeeDocumentController;
use App\Http\Controllers\Api\V1\Employee\EmployeeIdentityController;
use App\Http\Controllers\Api\V1\Employee\EmployeeImportController;
use App\Http\Controllers\Api\V1\Employee\EmployeePaidMonthsController;
use App\Http\Controllers\Api\V1\Employee\EmployeeTransitionController;
use App\Http\Controllers\Api\V1\Employee\LetterRequestController;
use App\Http\Controllers\Api\V1\Employee\PersonnelActionController;
use App\Http\Controllers\Api\V1\Employee\PossibleDuplicatesController;
use App\Http\Controllers\Api\V1\Employee\RetirementCaseController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Holiday\HolidayController;
use App\Http\Controllers\Api\V1\Import\BalanceImportController;
use App\Http\Controllers\Api\V1\Kiosk\KioskCheckInController;
use App\Http\Controllers\Api\V1\Kiosk\KioskQrController;
use App\Http\Controllers\Api\V1\Kiosk\KioskReportPunchController;
use App\Http\Controllers\Api\V1\Kiosk\KioskSelfServiceController;
use App\Http\Controllers\Api\V1\Kiosk\KioskSessionController;
use App\Http\Controllers\Api\V1\Kiosk\KioskSyncController;
use App\Http\Controllers\Api\V1\Leave\LeaveRequestController;
use App\Http\Controllers\Api\V1\Leave\LeaveTypeController;
use App\Http\Controllers\Api\V1\LookupController;
use App\Http\Controllers\Api\V1\MarketingContentController;
use App\Http\Controllers\Api\V1\Navigation\NavigationBadgesController;
use App\Http\Controllers\Api\V1\NextSteps\NextStepsController;
use App\Http\Controllers\Api\V1\Notification\NotificationController;
use App\Http\Controllers\Api\V1\Notification\NotificationPreferencesController;
use App\Http\Controllers\Api\V1\Offboarding\ExitClearanceController;
use App\Http\Controllers\Api\V1\Offboarding\ExitClearanceTemplateController;
use App\Http\Controllers\Api\V1\Onboarding\AccessController as OnboardingAccessController;
use App\Http\Controllers\Api\V1\Onboarding\ConfigurationController as OnboardingConfigurationController;
use App\Http\Controllers\Api\V1\Onboarding\ImportMappingController;
use App\Http\Controllers\Api\V1\Onboarding\MigrationController;
use App\Http\Controllers\Api\V1\Onboarding\ReadinessController as OnboardingReadinessController;
use App\Http\Controllers\Api\V1\OnboardingController;
use App\Http\Controllers\Api\V1\Organization\BranchController;
use App\Http\Controllers\Api\V1\Organization\CostCenterController;
use App\Http\Controllers\Api\V1\Organization\DepartmentController;
use App\Http\Controllers\Api\V1\Organization\GradeController;
use App\Http\Controllers\Api\V1\Organization\GradeSalaryStepController;
use App\Http\Controllers\Api\V1\Organization\PositionController;
use App\Http\Controllers\Api\V1\Organization\TeamController;
use App\Http\Controllers\Api\V1\OrganizationTypeController;
use App\Http\Controllers\Api\V1\Payroll\CostSharingController;
use App\Http\Controllers\Api\V1\Payroll\LoanController;
use App\Http\Controllers\Api\V1\Payroll\OvertimeRateController;
use App\Http\Controllers\Api\V1\Payroll\PayDifferenceController;
use App\Http\Controllers\Api\V1\Payroll\PayrollController;
use App\Http\Controllers\Api\V1\Payroll\PayrollPreviewController;
use App\Http\Controllers\Api\V1\Payroll\PayrollRuleController;
use App\Http\Controllers\Api\V1\Payroll\PensionRuleController;
use App\Http\Controllers\Api\V1\Payroll\StatutoryRuleController;
use App\Http\Controllers\Api\V1\Payroll\TaxBracketController;
use App\Http\Controllers\Api\V1\PlanController;
use App\Http\Controllers\Api\V1\Profile\PhotoConsentController;
use App\Http\Controllers\Api\V1\Profile\ProfileController;
use App\Http\Controllers\Api\V1\Profile\ProfileDocumentController;
use App\Http\Controllers\Api\V1\Profile\ProfileEmergencyContactController;
use App\Http\Controllers\Api\V1\Profile\ProfileLetterController;
use App\Http\Controllers\Api\V1\Profile\ProfilePhotoController;
use App\Http\Controllers\Api\V1\Profile\ProfilePreferencesController;
use App\Http\Controllers\Api\V1\Profile\ProfileUpdateRequestController;
use App\Http\Controllers\Api\V1\Push\PushSubscriptionController;
use App\Http\Controllers\Api\V1\Recruitment\JobApplicationController;
use App\Http\Controllers\Api\V1\Report\ReportController;
use App\Http\Controllers\Api\V1\Role\CustomRoleController;
use App\Http\Controllers\Api\V1\Scim\ScimGroupController;
use App\Http\Controllers\Api\V1\Scim\ScimUserController;
use App\Http\Controllers\Api\V1\Search\GlobalSearchController;
use App\Http\Controllers\Api\V1\Settings\AuditLogController;
use App\Http\Controllers\Api\V1\Settings\DataExportController;
use App\Http\Controllers\Api\V1\Settings\NotificationTemplateController;
use App\Http\Controllers\Api\V1\Settings\OwnershipController;
use App\Http\Controllers\Api\V1\Settings\SettingsController;
use App\Http\Controllers\Api\V1\Settings\TenantBrandAssetController;
use App\Http\Controllers\Api\V1\Settings\TenantLogoController;
use App\Http\Controllers\Api\V1\Shift\ShiftAssignmentController;
use App\Http\Controllers\Api\V1\Shift\ShiftController;
use App\Http\Controllers\Api\V1\Shift\ShiftRotationController;
use App\Http\Controllers\Api\V1\Showcase\ShowcaseConsentController;
use App\Http\Controllers\Api\V1\Showcase\TrustedByController;
use App\Http\Controllers\Api\V1\SiteContentController;
use App\Http\Controllers\Api\V1\Support\SupportRequestController;
use App\Http\Controllers\Api\V1\Team\TeamMonitoringController;
use App\Http\Controllers\Api\V1\TemplateController;
use App\Http\Controllers\Api\V1\User\ActivationCodeController;
use App\Http\Controllers\Api\V1\User\ActivationCodeSheetController;
use App\Http\Controllers\Api\V1\User\EmployeeLoginController;
use App\Http\Controllers\Api\V1\User\InvitationController;
use App\Http\Controllers\Api\V1\User\StartingPasswordController;
use App\Http\Controllers\Api\V1\User\UserController;
use App\Http\Controllers\Api\V1\Vacancy\VacancyController;
use App\Http\Controllers\Api\V1\Voice\ConcernController;
use App\Http\Controllers\Api\V1\Voice\PulseController;
use App\Http\Controllers\Api\V1\Voice\RecognitionController;
use App\Http\Controllers\Api\V1\Webhook\WebhookController;
use App\Http\Controllers\MarketingImageController;
use App\Http\Controllers\NewsCoverController;
use App\Http\Controllers\NewsFileController;
use App\Http\Controllers\OrganisationAssetController;
use App\Http\Controllers\OrganisationLogoController;
use App\Http\Middleware\BlockImpersonatedActions;
use App\Http\Middleware\EnforceApiKeyAbilities;
use App\Http\Middleware\EnforceSessionIdleTimeout;
use App\Http\Middleware\EnsurePlatformContext;
use App\Http\Middleware\EnsureRegistrationOpen;
use App\Http\Middleware\EnsureUserBelongsToTenant;
use App\Http\Middleware\RejectInactiveUser;
use App\Http\Middleware\RejectUnverifiedMfaToken;
use App\Http\Middleware\RequirePasswordChange;
use App\Http\Middleware\RequirePlatformMfa;
use App\Http\Middleware\RequiresFeature;
use App\Http\Middleware\RequireTenantMfaEnrolment;
use App\Http\Middleware\ScimAuth;
use App\Http\Middleware\VerifyCronToken;
use App\Services\Payroll\StatutorySchedules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

Route::get('/ping', fn () => response()->json(['status' => 'ok', 'timestamp' => now()->toIso8601String()]))
    ->middleware('throttle:health');
Route::get('/health', HealthController::class)->middleware('throttle:health');

// ── HTTP-driven scheduler and queue runner ──────────────────────────────────
// G0-D is FAIL: this subscription has no Scheduled Tasks section, so nothing
// on the host can start `schedule:run` or `queue:work`. Anything that fetches
// a URL on a timer can drive these instead.
//
// VerifyCronToken 404s when CRON_TOKEN is unset, so an unconfigured
// deployment does not advertise that they exist. POST, not GET: these are not
// safe or idempotent, and a GET would be followed by a link-prefetcher or a
// crawler that stumbled on the URL. `/backup` and `/tasks` are the exceptions,
// and GETs, because they only read: an uptime monitor calls each with the same
// header and is told by a 503 that backups, or scheduled work, have stopped.
Route::prefix('cron')
    // ORDER IS LOAD-BEARING. throttle FIRST: VerifyCronToken abort(404)s a bad
    // token, and middleware runs in the order listed, so with the token check
    // first the limiter never sees a rejected request -- it would throttle only
    // legitimate callers and give an attacker unlimited guesses.
    ->middleware(['throttle:cron', VerifyCronToken::class])
    ->group(function () {
        Route::post('/schedule', [CronRunController::class, 'schedule']);
        Route::post('/queue', [CronRunController::class, 'queue']);
        Route::get('/backup', [CronRunController::class, 'backup']);
        Route::get('/tasks', [CronRunController::class, 'tasks']);
    });

// Public endpoints
Route::get('/plans', [PlanController::class, 'index'])->middleware('throttle:public-catalogue');

// Contact details, brand and published figures for the marketing site.
// Unauthenticated and deliberately NOT behind EnsurePlatformContext, which
// 404s whenever a tenant is resolved — the marketing pages are served from
// tenant subdomains too. See SiteContentResource for what is published.
Route::get('/site-content', [SiteContentController::class, 'index'])->middleware('throttle:public-catalogue');
// Organisations that agreed to be named on the public site (TrustedByController).
Route::get('/trusted-by', [TrustedByController::class, 'index'])->middleware('throttle:public-catalogue');
// The landing page's sections and rows, owned by the platform operator and
// edited in the console; published rows only (MarketingContentController).
Route::get('/marketing-content', [MarketingContentController::class, 'index'])->middleware('throttle:public-catalogue');
Route::get('/templates', [TemplateController::class, 'index'])->middleware('throttle:public-catalogue');
// The kinds of organisation statutory rules are scoped by (OrganizationTypeController).
Route::get('/organization-types', [OrganizationTypeController::class, 'index'])->middleware('throttle:public-catalogue');
// The pick lists forms offer: regions, sub-cities, towns, banks (LookupController).
Route::get('/lookups', [LookupController::class, 'index'])->middleware('throttle:public-catalogue');
Route::get('/templates/{slug}', [TemplateController::class, 'show'])->middleware('throttle:public-catalogue');
Route::post('/contact', ContactController::class)->middleware('throttle:auth');

// Public auth routes
Route::prefix('auth')->middleware('throttle:auth')->group(function () {
    Route::post('/register', RegisterController::class)->middleware(EnsureRegistrationOpen::class);
    Route::post('/login', LoginController::class);
    // OTP sign-in. The dedicated `otp` limiter (3/min per phone, SMS cost
    // control) existed in AppServiceProvider but had no route to protect.
    Route::post('/otp/request', [OtpController::class, 'request'])->middleware('throttle:otp');
    Route::post('/otp/verify', [OtpController::class, 'verify']);

    Route::post('/password/forgot', [PasswordResetController::class, 'forgot']);
    Route::post('/password/reset', [PasswordResetController::class, 'reset']);

    // Redeem a code HR issued in person to an employee with no email or
    // phone. The code is the credential; the dedicated `activation` limiter
    // sits on top of this group's `auth` one.
    Route::post('/activation/redeem', ActivationRedeemController::class)->middleware('throttle:activation');

    // "Find my organisation" on the apex login: emails an address the sign-in
    // link of each organisation it belongs to, and answers every request with
    // the same sentence. Limited like the password reset (this group, plus a
    // per-address counter in the controller).
    Route::post('/find-organisation', FindOrganisationController::class);

    // Tenant-host half of the impersonation handoff. Necessarily unauthenticated
    // — the caller has no session on this host yet, which is the entire reason
    // the handoff exists. The nonce is the credential, and `throttle:auth`
    // covers this group, so guessing is rate-limited alongside login.
    Route::post('/session/claim', SessionClaimController::class);
});

Route::get('/register/check-subdomain', SubdomainCheckController::class)
    ->middleware(['throttle:auth', EnsureRegistrationOpen::class]);

// Pre-auth tenant display info for the login page (name, branding, landing
// text — never credentials-adjacent). Loaded once per page view, with its own
// per-IP limiter sized for a workplace behind one NAT address at shift change.
Route::get('/auth/tenant-context', TenantContextController::class)->middleware('throttle:tenant-context');

// An organisation's uploaded logo, for its public sign-in page. Public, and
// immutable per version (a new upload is a new URL); only the re-encoded PNG
// is ever served. Rides the api group's per-IP guest budget.
Route::get('/organisation-logos/{publicId}/{version}', OrganisationLogoController::class)
    ->where(['publicId' => '[0-9A-HJKMNP-TV-Z]{26}', 'version' => '[0-9a-f]{16}'])
    ->name('organisation.logo');

// Its other brand images on the same terms: the dark-background logo, the
// square mark, the cover photo and the cover's narrower copies.
Route::get('/organisation-assets/{publicId}/{kind}/{version}', OrganisationAssetController::class)
    ->where(['publicId' => '[0-9A-HJKMNP-TV-Z]{26}', 'kind' => 'logo-dark|mark|cover|cover-1280|cover-640', 'version' => '[0-9a-f]{16}'])
    ->name('organisation.asset');

// A news story's cover photo and its narrower copies, on the same terms.
Route::get('/news-covers/{publicId}/{story}/{size}/{version}', NewsCoverController::class)
    ->where(['publicId' => '[0-9A-HJKMNP-TV-Z]{26}', 'story' => '[0-9A-HJKMNP-TV-Z]{26}', 'size' => 'cover|cover-1280|cover-640', 'version' => '[0-9a-f]{16}'])
    ->name('organisation.news-cover');

// A landing-page picture, for a row or the hero, on the same terms: only the
// re-encoded JPEG, keyed by the owner's public id and a content hash.
Route::get('/marketing-images/{owner}/{variant}/{version}', MarketingImageController::class)
    ->where(['owner' => '[0-9A-HJKMNP-TV-Z]{26}', 'variant' => 'image|image-1280|image-640', 'version' => '[0-9a-f]{16}'])
    ->name('marketing.image');

// A document attached to a news story, while the story is public.
Route::get('/news-files/{publicId}/{story}/{file}', NewsFileController::class)
    ->where(['publicId' => '[0-9A-HJKMNP-TV-Z]{26}', 'story' => '[0-9A-HJKMNP-TV-Z]{26}', 'file' => '[0-9A-HJKMNP-TV-Z]{26}'])
    ->middleware('throttle:api')
    ->name('organisation.news-file');

// What the organisation chose to show the public on its sign-in page:
// announcements and vacancies marked public, and upcoming holidays.
Route::get('/auth/tenant-landing/feed', [LandingFeedController::class, 'index'])->middleware('throttle:api');
Route::get('/auth/tenant-landing/news', [LandingFeedController::class, 'news'])->middleware('throttle:api');
Route::get('/auth/tenant-landing/vacancies/{vacancy}', [LandingFeedController::class, 'vacancy'])->middleware('throttle:api');
Route::get('/auth/tenant-landing/announcements/{announcement}', [LandingFeedController::class, 'announcement'])->middleware('throttle:api');

// SSO/SAML endpoints (public — IdP redirects users here)
Route::prefix('sso/saml/{subdomain}')->middleware('throttle:auth')->group(function () {
    Route::get('/initiate', [SsoController::class, 'initiate']);
    Route::post('/acs', [SsoController::class, 'callback']);
    Route::get('/metadata', [SsoController::class, 'metadata']);
});

// SCIM 2.0 provisioning (bearer token auth via ApiKey with 'scim' ability)
Route::prefix('scim/v2')->middleware([ScimAuth::class, 'throttle:api'])->group(function () {
    Route::get('/Users', [ScimUserController::class, 'index']);
    Route::get('/Users/{publicId}', [ScimUserController::class, 'show']);
    Route::post('/Users', [ScimUserController::class, 'store']);
    Route::put('/Users/{publicId}', [ScimUserController::class, 'update']);
    Route::delete('/Users/{publicId}', [ScimUserController::class, 'destroy']);

    Route::get('/Groups', [ScimGroupController::class, 'index']);
    Route::get('/Groups/{publicId}', [ScimGroupController::class, 'show']);
    Route::post('/Groups', [ScimGroupController::class, 'store']);
    Route::put('/Groups/{publicId}', [ScimGroupController::class, 'update']);
    Route::delete('/Groups/{publicId}', [ScimGroupController::class, 'destroy']);
});

// Device webhooks (public endpoints, verified by webhook_token or serial_number).
// Their own limiter: `throttle:api` allowed 60 a minute per address and a
// terminal answered 429 sends the same event again at once.
Route::prefix('devices/webhook')->middleware('throttle:device-webhook')->group(function () {
    Route::post('/hikvision', [DeviceController::class, 'webhookHikvision']);
    Route::post('/zkteco', [DeviceController::class, 'webhookZkteco']);
    Route::post('/suprema', [DeviceController::class, 'webhookSuprema']);
});

// Kiosk public endpoints (authenticated by kiosk session token, not user login)
Route::prefix('kiosk')->middleware('throttle:api')->group(function () {
    Route::post('/authenticate', [KioskSessionController::class, 'authenticate']);
    Route::post('/check-in', KioskCheckInController::class);
    Route::post('/qr', KioskQrController::class);
    Route::post('/sync', KioskSyncController::class);
    Route::post('/exit', [KioskSessionController::class, 'exitKiosk'])->middleware('throttle:kiosk-exit');
    Route::post('/punches/{publicId}/not-me', KioskReportPunchController::class);
    Route::post('/self-service', [KioskSelfServiceController::class, 'start']);
    Route::get('/self-service', [KioskSelfServiceController::class, 'show']);
    Route::delete('/self-service', [KioskSelfServiceController::class, 'end']);
    Route::put('/self-service/pin', [KioskSelfServiceController::class, 'changePin']);
});

// Authenticated routes
Route::middleware(['auth:sanctum', RejectInactiveUser::class, EnforceSessionIdleTimeout::class, EnsureUserBelongsToTenant::class, RejectUnverifiedMfaToken::class, RequirePasswordChange::class, RequireTenantMfaEnrolment::class, BlockImpersonatedActions::class, EnforceApiKeyAbilities::class])->group(function () {
    // Broadcasting (Reverb) private-channel auth. Registered here — inside the
    // api/v1 group — so the httpOnly `access_token` cookie (path=/api) is sent and
    // AuthenticateFromCookie can resolve the user. The framework default lives at
    // /broadcasting/auth (web guard), which the token cookie never reaches.
    Route::post('/broadcasting/auth', fn (Request $request) => Broadcast::auth($request));

    Route::prefix('auth')->group(function () {
        Route::post('/logout', LogoutController::class);
        Route::post('/refresh', RefreshController::class);
        Route::get('/me', MeController::class);
        Route::put('/me/phone', OwnPhoneController::class);
        Route::post('/password/change', [PasswordResetController::class, 'change']);

        // MFA
        Route::post('/mfa/setup', [MfaSetupController::class, 'setup']);
        Route::post('/mfa/enable', [MfaSetupController::class, 'enable']);
        Route::post('/mfa/disable', [MfaSetupController::class, 'disable']);
        Route::post('/mfa/verify', MfaVerifyController::class);

        // Ending an impersonation. Here, not under /admin: the caller is the
        // impersonated tenant admin on the tenant's own host, where
        // EnsurePlatformContext 404s every /admin route (audit N19). Authorised
        // by the impersonation ability on the presented token, checked in the
        // controller; an ordinary session gets 403.
        Route::post('/impersonation/exit', [AdminTenantController::class, 'exitImpersonation']);

        // Active session management
        Route::get('/sessions', [SessionController::class, 'index']);
        Route::post('/sessions/revoke-all', [SessionController::class, 'revokeAll']);
        Route::delete('/sessions/{id}', [SessionController::class, 'destroy']);

        // Trusted devices (skip MFA on this browser)
        Route::get('/devices', [TrustedDeviceController::class, 'index']);
        Route::delete('/devices/{id}', [TrustedDeviceController::class, 'destroy']);
    });

    // Onboarding
    Route::prefix('onboarding')->group(function () {
        Route::get('/progress', [OnboardingController::class, 'getProgress']);

        // Smart configuration (OnboardingStep::SMART_CONFIGURATION)
        Route::get('/industries', [OnboardingConfigurationController::class, 'industries']);
        Route::post('/configuration/preview', [OnboardingConfigurationController::class, 'preview']);
        Route::post('/configuration/apply', [OnboardingConfigurationController::class, 'apply']);

        // Access & identity (OnboardingStep::ACCESS_IDENTITY)
        Route::get('/access', [OnboardingAccessController::class, 'show']);
        Route::put('/access', [OnboardingAccessController::class, 'update']);

        // Readiness & Go Live (OnboardingStep::READINESS_GO_LIVE)
        Route::get('/readiness', [OnboardingReadinessController::class, 'show']);
        Route::post('/go-live', [OnboardingReadinessController::class, 'goLive']);

        // Workforce migration (OnboardingStep::WORKFORCE_MIGRATION)
        Route::post('/migration/devices/{device}', [MigrationController::class, 'stageFromDevice']);
        Route::post('/migration/read', [MigrationController::class, 'read']);
        Route::post('/migration/rows', [MigrationController::class, 'stageFromRows']);
        Route::get('/migration/sources', [ImportMappingController::class, 'index']);
        Route::post('/migration/sources', [ImportMappingController::class, 'store']);
        Route::put('/migration/sources/{importMapping}', [ImportMappingController::class, 'update']);
        Route::delete('/migration/sources/{importMapping}', [ImportMappingController::class, 'destroy']);
        Route::get('/migration/batches', [MigrationController::class, 'index']);
        Route::get('/migration/batches/{batch}', [MigrationController::class, 'show']);
        Route::delete('/migration/batches/{batch}', [MigrationController::class, 'destroy']);
        Route::patch('/migration/rows/{row}', [MigrationController::class, 'updateRow']);
        Route::post('/migration/batches/{batch}/stage', [MigrationController::class, 'stage'])->middleware('throttle:migration-commit');
        Route::post('/migration/batches/{batch}/confirm-same-name', [MigrationController::class, 'confirmSameName']);
        Route::post('/migration/batches/{batch}/accept-differences', [MigrationController::class, 'acceptDifferences'])->middleware('throttle:migration-commit');
        Route::post('/migration/batches/{batch}/commit', [MigrationController::class, 'commit'])->middleware('throttle:migration-commit');
        Route::get('/migration/batches/{batch}/undo', [MigrationController::class, 'undoPreview']);
        Route::post('/migration/batches/{batch}/undo', [MigrationController::class, 'undo'])->middleware('throttle:migration-commit');
        Route::get('/migration/batches/{batch}/logins', [MigrationController::class, 'logins']);
        Route::get('/migration/batches/{batch}/terminals', [MigrationController::class, 'terminals']);
    });

    // Setup & Next Steps: one list per person, built from their role, scope and plan.
    Route::prefix('next-steps')->middleware('throttle:dashboard')->group(function () {
        Route::get('/', [NextStepsController::class, 'index']);
        Route::delete('/dismissals', [NextStepsController::class, 'restore']);
        Route::post('/{step}/dismiss', [NextStepsController::class, 'dismiss']);
    });

    // User & access management (invite/activate any role)
    Route::prefix('users')->group(function () {
        Route::get('/', [UserController::class, 'index']);
        Route::post('/', [UserController::class, 'store']);
        Route::get('/assignable-roles', [UserController::class, 'assignableRoles']);
        Route::post('/invitations', [InvitationController::class, 'store']);
        Route::get('/invitations/{batch}', [InvitationController::class, 'show']);
        Route::patch('/{user}', [UserController::class, 'update']);
        Route::post('/{user}/resend-invite', [UserController::class, 'resendInvite']);
        Route::post('/{user}/title-access', [UserController::class, 'titleAccess']);
        Route::post('/{user}/mfa/reset', [UserController::class, 'resetMfa']);
        Route::delete('/{user}', [UserController::class, 'destroy']);
    });

    // Attendance
    Route::prefix('attendance')->group(function () {
        Route::post('/check-in', [AttendanceController::class, 'checkIn']);
        Route::post('/check-out', [AttendanceController::class, 'checkOut']);
        Route::get('/my', [AttendanceController::class, 'my']);
        Route::get('/my-exceptions', MyAttendanceExceptionsController::class);
        Route::get('/my-shift', MyShiftController::class);
        Route::get('/team', [AttendanceController::class, 'team']);
        Route::get('/today', [AttendanceController::class, 'today']);

        Route::post('/manual', [ManualAttendanceController::class, 'store']);
        Route::post('/kiosk', [KioskAttendanceController::class, 'store']);

        Route::post('/import/template', [AttendanceImportController::class, 'template']);
        Route::post('/import/preview', [AttendanceImportController::class, 'preview']);
        Route::post('/import/commit', [AttendanceImportController::class, 'commit']);
        Route::post('/import/legacy', [AttendanceImportController::class, 'parseLegacy']);

        Route::post('/mobile/check-in', [MobileAttendanceController::class, 'checkIn']);
        Route::post('/mobile/check-out', [MobileAttendanceController::class, 'checkOut']);

        Route::get('/qr/generate', [QrAttendanceController::class, 'generate']);
        Route::post('/qr', [QrAttendanceController::class, 'scan']);

        Route::get('/offline-grant', [OfflineSyncController::class, 'grant']);
        Route::post('/sync', [OfflineSyncController::class, 'sync']);

        Route::get('/intelligence', [AttendanceIntelligenceController::class, 'dashboard']);
        Route::get('/overtime', [AttendanceIntelligenceController::class, 'overtime']);

        Route::get('/settings', [AttendanceSettingController::class, 'show']);
        Route::put('/settings', [AttendanceSettingController::class, 'update']);
        Route::get('/setup-status', [AttendanceSettingController::class, 'setupStatus']);
        Route::get('/settings/branches', [BranchAttendanceController::class, 'index']);
        Route::put('/settings/branches/{branch}', [BranchAttendanceController::class, 'update']);
        Route::get('/map-config', [AttendanceSiteController::class, 'mapConfig']);
        Route::get('/device', [AttendanceDeviceController::class, 'show']);
        Route::post('/device/register-options', [AttendanceDeviceController::class, 'registerOptions']);
        Route::post('/device/register', [AttendanceDeviceController::class, 'register']);
        Route::post('/device/challenge', [AttendanceDeviceController::class, 'challenge']);
        Route::get('/devices', [AttendanceDeviceController::class, 'index']);
        Route::get('/devices/unregistered', [AttendanceDeviceController::class, 'unregistered']);
        Route::post('/devices/{device}/approve', [AttendanceDeviceController::class, 'approve']);
        Route::post('/devices/{device}/reject', [AttendanceDeviceController::class, 'reject']);
        Route::delete('/devices/{device}', [AttendanceDeviceController::class, 'revoke']);
        Route::post('/presence/confirm', [AttendancePresenceController::class, 'confirm']);
        Route::post('/visits', [AttendanceVisitController::class, 'store']);
        Route::get('/visits/mine', [AttendanceVisitController::class, 'mine']);
        Route::get('/visits', [AttendanceVisitController::class, 'index']);
        Route::get('/sites', [AttendanceSiteController::class, 'index']);
        Route::post('/sites', [AttendanceSiteController::class, 'store']);
        Route::put('/sites/{site}', [AttendanceSiteController::class, 'update']);
        Route::delete('/sites/{site}', [AttendanceSiteController::class, 'destroy']);

        Route::prefix('photos')->group(function () {
            Route::get('/', [AttendancePhotoController::class, 'index']);
            Route::get('/{attendanceRecord}/{which}', [AttendancePhotoController::class, 'show'])->whereIn('which', ['check-in', 'check-out']);
            Route::post('/{attendanceRecord}/hold', [AttendancePhotoController::class, 'hold']);
            Route::delete('/{attendanceRecord}/hold', [AttendancePhotoController::class, 'release']);
        });

        Route::prefix('corrections')->group(function () {
            Route::get('/', [AttendanceCorrectionController::class, 'index']);
            Route::get('/pending', [AttendanceCorrectionController::class, 'pending']);
            Route::get('/my', [AttendanceCorrectionController::class, 'my']);
            Route::post('/', [AttendanceCorrectionController::class, 'store']);
            Route::get('/{correction}/payroll-impact', [AttendanceCorrectionController::class, 'payrollImpact']);
            Route::put('/{correction}/approve', [AttendanceCorrectionController::class, 'approve']);
            Route::put('/{correction}/reject', [AttendanceCorrectionController::class, 'reject']);
        });

        Route::prefix('overtime-requests')->group(function () {
            Route::get('/', [OvertimeRequestController::class, 'index']);
            Route::get('/my', [OvertimeRequestController::class, 'my']);
            Route::post('/', [OvertimeRequestController::class, 'store']);
            Route::put('/{overtimeRequest}/approve', [OvertimeRequestController::class, 'approve']);
            Route::put('/{overtimeRequest}/reject', [OvertimeRequestController::class, 'reject']);
            Route::put('/{overtimeRequest}/cancel', [OvertimeRequestController::class, 'cancel']);
        });

        Route::prefix('conflicts')->group(function () {
            Route::get('/', [AttendanceConflictController::class, 'index']);
            Route::post('/join', [AttendanceConflictController::class, 'join']);
            Route::put('/{conflict}/resolve', [AttendanceConflictController::class, 'resolve']);
        });

        Route::prefix('integrity')->group(function () {
            Route::get('/', [AttendanceIntegrityController::class, 'index']);
            Route::get('/summary', [AttendanceIntegrityController::class, 'summary']);
            Route::put('/{flag}/review', [AttendanceIntegrityController::class, 'review']);
        });

        Route::get('/', [AttendanceController::class, 'index']);
        Route::get('/{attendanceRecord}', [AttendanceController::class, 'show']);
    });

    // Shifts
    Route::prefix('shifts')->group(function () {
        Route::post('/assign', [ShiftController::class, 'assign']);
        Route::get('/schedule', [ShiftController::class, 'schedule']);
        Route::get('/coverage', [ShiftController::class, 'coverage']);
        Route::patch('/assignments/{assignment}', [ShiftAssignmentController::class, 'update']);
        Route::delete('/assignments/{assignment}', [ShiftAssignmentController::class, 'destroy']);
        Route::post('/{shift}/duplicate', [ShiftController::class, 'duplicate']);
        Route::get('/{shift}/usage', [ShiftController::class, 'usage']);
    });

    // Shift rotations (multi-week / non-weekly repeating patterns).
    // Declared before the `shifts` apiResource so "rotations" is not captured
    // as a {shift} route-model binding.
    Route::prefix('shift-rotations')->group(function () {
        Route::post('/assign', [ShiftRotationController::class, 'assign']);
        Route::get('/{rotation}/preview', [ShiftRotationController::class, 'preview']);
    });
    Route::apiResource('shift-rotations', ShiftRotationController::class)
        ->parameters(['shift-rotations' => 'rotation'])
        ->except(['edit', 'create']);

    Route::apiResource('shifts', ShiftController::class);

    // Employees
    Route::get('/employees/stats', [EmployeeController::class, 'stats']);
    Route::get('/employees/export', [EmployeeBulkController::class, 'export']);
    Route::get('/employees/ids', [EmployeeBulkController::class, 'ids']);
    Route::get('/employees/next-code', [EmployeeController::class, 'nextCode']);

    // Tenant-wide expiring-document watchlist. Declared before the
    // /employees/{employee} routes so "documents" is not captured as an employee.
    Route::get('/employees/documents/expiring', [EmployeeDocumentController::class, 'expiring']);
    // Same reasoning for the expiring-contract watchlist.
    Route::get('/employees/contracts/expiring', [EmployeeContractController::class, 'expiring']);
    // Employment letters employees asked for (EmploymentLetters).
    Route::get('/employees/letters', [LetterRequestController::class, 'index']);
    Route::post('/employees/letters/{letter}/issue', [LetterRequestController::class, 'issue']);
    Route::post('/employees/letters/{letter}/reject', [LetterRequestController::class, 'reject']);

    // Recover the outcome of a committed import when the client lost the response.
    Route::get('/employees/import/status/{key}', [EmployeeImportController::class, 'status']);
    Route::post('/employees/bulk-update', [EmployeeBulkController::class, 'bulkUpdate']);
    Route::post('/employees/bulk-archive', [EmployeeBulkController::class, 'bulkArchive']);
    Route::post('/employees/bulk-restore', [EmployeeBulkController::class, 'bulkRestore']);
    Route::get('/employees/possible-duplicates', PossibleDuplicatesController::class);
    Route::post('/employees/logins', [EmployeeLoginController::class, 'store']);
    Route::post('/employees/starting-password', [StartingPasswordController::class, 'store']);
    Route::post('/employees/activation-codes', [ActivationCodeSheetController::class, 'store']);
    Route::post('/employees/{employee}/enrol-on-devices', [DeviceCommandController::class, 'enrolEmployee']);
    // The template is a header line, not an import: under `imports` it spent
    // one of the five an hour before a file was chosen.
    Route::post('/employees/import/template', [EmployeeImportController::class, 'template']);
    Route::post('/employees/import/preview', [EmployeeImportController::class, 'preview'])->middleware('throttle:imports');
    Route::post('/employees/import/commit', [EmployeeImportController::class, 'commit'])->middleware('throttle:imports');
    Route::get('/exit-clearances', [ExitClearanceController::class, 'index']);
    Route::apiResource('employees', EmployeeController::class);
    // A deleted employee's record is kept; this brings it back (EmployeeIntake
    // names the record when the same person is added again).
    Route::post('/employees/{employee}/restore', [EmployeeController::class, 'restore'])->withTrashed();

    // scopeBindings(): a child must belong to the {employee} in the path. Without it
    // Laravel resolves each child by its own key alone, so any child id in the tenant
    // resolves under any employee's URL — and the audit record names the wrong person.
    // Child parameter names must match the Employee relationship they scope through
    // (Str::plural(Str::camel($param))): bankDetail→bankDetails, document→documents,
    // education→education, emergencyContact→emergencyContacts.
    Route::prefix('employees/{employee}')->scopeBindings()->group(function () {
        Route::get('/transitions', [EmployeeTransitionController::class, 'index']);
        Route::post('/transition', [EmployeeTransitionController::class, 'store']);
        Route::get('/personnel-actions', [PersonnelActionController::class, 'index']);
        Route::post('/personnel-actions', [PersonnelActionController::class, 'store']);
        Route::delete('/personnel-actions/{personnelAction}', [PersonnelActionController::class, 'destroy']);
        Route::get('/disciplinary-cases', [DisciplinaryCaseController::class, 'index']);
        Route::post('/disciplinary-cases', [DisciplinaryCaseController::class, 'store']);
        Route::post('/disciplinary-cases/{disciplinaryCase}/notes', [DisciplinaryCaseController::class, 'addNote']);
        Route::post('/disciplinary-cases/{disciplinaryCase}/decision', [DisciplinaryCaseController::class, 'decide']);
        Route::post('/disciplinary-cases/{disciplinaryCase}/appeal', [DisciplinaryCaseController::class, 'appeal']);
        Route::post('/disciplinary-cases/{disciplinaryCase}/appeal-decision', [DisciplinaryCaseController::class, 'resolveAppeal']);
        Route::post('/disciplinary-cases/{disciplinaryCase}/close', [DisciplinaryCaseController::class, 'close']);
        Route::get('/retirement-cases', [RetirementCaseController::class, 'index']);
        Route::post('/retirement-cases', [RetirementCaseController::class, 'store']);
        Route::post('/retirement-cases/{retirementCase}/notes', [RetirementCaseController::class, 'addNote']);
        Route::post('/retirement-cases/{retirementCase}/decision', [RetirementCaseController::class, 'decide']);
        Route::post('/retirement-cases/{retirementCase}/finalize', [RetirementCaseController::class, 'finalize']);
        Route::post('/retirement-cases/{retirementCase}/cancel', [RetirementCaseController::class, 'cancel']);
        Route::get('/exit-clearance', [ExitClearanceController::class, 'show']);
        Route::post('/exit-clearance', [ExitClearanceController::class, 'store']);
        Route::put('/exit-clearance/items/{exitClearanceItem}', [ExitClearanceController::class, 'updateItem']);
        Route::get('/contracts', [EmployeeContractController::class, 'index']);
        Route::post('/contracts', [EmployeeContractController::class, 'store']);
        Route::post('/contracts/{contract}/renew', [EmployeeContractController::class, 'renew']);
        Route::post('/contracts/{contract}/end', [EmployeeContractController::class, 'end']);
        Route::get('/attendance/timeline', EmployeeAttendanceTimelineController::class);
        Route::get('/paid-months', EmployeePaidMonthsController::class);
        Route::put('/kiosk-pin', EmployeeKioskPinController::class);
        Route::get('/identities', [EmployeeIdentityController::class, 'index']);
        Route::post('/identities/{identity}/verify', [EmployeeIdentityController::class, 'verify']);
        Route::delete('/identities/{identity}', [EmployeeIdentityController::class, 'destroy']);
        Route::get('/activation-code', [ActivationCodeController::class, 'show']);
        Route::post('/activation-code', [ActivationCodeController::class, 'store']);
        Route::delete('/activation-code', [ActivationCodeController::class, 'destroy']);
        Route::put('/attendance-mode', EmployeeAttendanceModeController::class);
        Route::put('/attendance-device-exemption', [AttendanceDeviceController::class, 'exempt']);

        Route::get('/emergency-contacts', [EmergencyContactController::class, 'index']);
        Route::post('/emergency-contacts', [EmergencyContactController::class, 'store']);
        Route::put('/emergency-contacts/{emergencyContact}', [EmergencyContactController::class, 'update']);
        Route::delete('/emergency-contacts/{emergencyContact}', [EmergencyContactController::class, 'destroy']);

        Route::get('/bank-details', [BankDetailController::class, 'index']);
        Route::post('/bank-details', [BankDetailController::class, 'store']);
        Route::put('/bank-details/{bankDetail}', [BankDetailController::class, 'update']);
        Route::delete('/bank-details/{bankDetail}', [BankDetailController::class, 'destroy']);

        Route::get('/education', [EducationController::class, 'index']);
        Route::post('/education', [EducationController::class, 'store']);
        Route::put('/education/{education}', [EducationController::class, 'update']);
        Route::delete('/education/{education}', [EducationController::class, 'destroy']);

        Route::get('/documents', [EmployeeDocumentController::class, 'index']);
        // `uploads` limiter (30/min per user) — was defined but unapplied, so file
        // uploads carried only the global 60/min API limit.
        Route::post('/documents', [EmployeeDocumentController::class, 'store'])
            ->middleware('throttle:uploads');
        Route::get('/documents/{document}', [EmployeeDocumentController::class, 'show']);
        Route::delete('/documents/{document}', [EmployeeDocumentController::class, 'destroy']);
    });

    // Kiosk Sessions (admin management)
    Route::prefix('kiosk-sessions')->group(function () {
        Route::get('/', [KioskSessionController::class, 'index']);
        Route::post('/', [KioskSessionController::class, 'store']);
        Route::get('/{kioskSession}', [KioskSessionController::class, 'show']);
        Route::post('/{kioskSession}/deactivate', [KioskSessionController::class, 'deactivate']);
        Route::post('/{kioskSession}/activate', [KioskSessionController::class, 'activate']);
        Route::post('/{kioskSession}/regenerate-token', [KioskSessionController::class, 'regenerateToken']);
        Route::post('/{kioskSession}/renew', [KioskSessionController::class, 'renew']);
        Route::delete('/{kioskSession}', [KioskSessionController::class, 'destroy']);
    });

    // Devices
    Route::prefix('devices')->group(function () {
        Route::get('/dashboard', [DeviceController::class, 'dashboard']);
        // Badges no employee matched, with their held punches (UnmatchedPunches).
        Route::get('/unmatched-punches', [UnmatchedPunchController::class, 'index']);
        Route::get('/unmatched-punches/preview', [UnmatchedPunchController::class, 'preview']);
        Route::post('/unmatched-punches/assign', [UnmatchedPunchController::class, 'assign']);
        Route::post('/unmatched-punches/dismiss', [UnmatchedPunchController::class, 'dismiss']);
        Route::post('/quarantine/replay', [DeviceQuarantineController::class, 'replay']);
        Route::post('/quarantine/dismiss', [DeviceQuarantineController::class, 'dismiss']);
        Route::post('/sync-all', [DeviceController::class, 'syncAll']);
        Route::get('/{device}/status', [DeviceController::class, 'status']);
        Route::post('/{device}/pull', [DeviceController::class, 'pull']);
        Route::post('/{device}/import-history', [DeviceController::class, 'importHistory']);
        Route::post('/{device}/regenerate-token', [DeviceController::class, 'regenerateToken']);
        Route::post('/{device}/allowlist', [DeviceController::class, 'allowAddress']);
        Route::get('/{device}/sync-logs', [DeviceController::class, 'syncLogs']);
        Route::get('/{device}/events', [DeviceController::class, 'deviceEvents']);
        Route::get('/{device}/quarantine', [DeviceQuarantineController::class, 'index']);
        Route::get('/{device}/enrollments', [DeviceEnrollmentController::class, 'index']);
        Route::post('/{device}/enrollments/request', [DeviceEnrollmentController::class, 'request']);
        Route::get('/{device}/commands', [DeviceCommandController::class, 'index']);
        Route::post('/{device}/commands/set-time', [DeviceCommandController::class, 'setTime']);
        Route::post('/{device}/commands/send-staff', [DeviceCommandController::class, 'sendStaff']);
        Route::post('/{device}/commands/retry', [DeviceCommandController::class, 'retry']);
    });
    Route::apiResource('devices', DeviceController::class);

    // Leave
    Route::prefix('leave')->group(function () {
        Route::post('/request', [LeaveRequestController::class, 'store']);
        Route::get('/my', [LeaveRequestController::class, 'my']);
        Route::get('/team', [LeaveRequestController::class, 'team']);
        Route::get('/balance', [LeaveRequestController::class, 'balance']);
        Route::get('/balance/{employee}', [LeaveRequestController::class, 'employeeBalance']);
        Route::put('/{leaveRequest}/approve', [LeaveRequestController::class, 'approve']);
        Route::put('/{leaveRequest}/reject', [LeaveRequestController::class, 'reject']);
        Route::put('/{leaveRequest}/cancel', [LeaveRequestController::class, 'cancel']);
        Route::put('/{leaveRequest}/recall', [LeaveRequestController::class, 'recall']);
        // Kept last so the literal GET routes above are matched first.
        Route::get('/{leaveRequest}', [LeaveRequestController::class, 'show']);
    });
    Route::post('/leave-types/{leaveType}/duplicate', [LeaveTypeController::class, 'duplicate']);
    Route::apiResource('leave-types', LeaveTypeController::class);

    // Payroll
    //
    // Plan gating is on the paths that *produce* payroll, not the ones that read
    // it back. A tenant that downgrades keeps its runs, payslips and bank
    // exports visible — withdrawing sight of a period an employee was already
    // paid for would be a records problem, not a billing control.
    Route::prefix('payroll')->group(function () {
        Route::post('/process', [PayrollController::class, 'process'])
            ->middleware(['throttle:payroll-process', RequiresFeature::class.':payroll']);
        Route::post('/preview', PayrollPreviewController::class)
            ->middleware([RequiresFeature::class.':payroll']);
        Route::get('/runs', [PayrollController::class, 'index']);
        Route::get('/pay-differences', [PayDifferenceController::class, 'index']);
        Route::post('/pay-differences/{payDifference}/settle', [PayDifferenceController::class, 'settle']);
        Route::post('/pay-differences/{payDifference}/dismiss', [PayDifferenceController::class, 'dismiss']);
        Route::get('/runs/{payrollRun}', [PayrollController::class, 'show']);
        Route::put('/runs/{payrollRun}/approve', [PayrollController::class, 'approve'])
            ->middleware(RequiresFeature::class.':payroll');
        Route::post('/runs/{payrollRun}/void', [PayrollController::class, 'void'])
            ->middleware(RequiresFeature::class.':payroll');
        Route::put('/runs/{payrollRun}/paid', [PayrollController::class, 'markPaid'])
            ->middleware(RequiresFeature::class.':payroll');
        Route::post('/runs/{payrollRun}/reprocess', [PayrollController::class, 'reprocess'])
            ->middleware(['throttle:payroll-process', RequiresFeature::class.':payroll']);
        Route::get('/runs/{payrollRun}/export/bank', [PayrollController::class, 'bankExport']);
        Route::get('/runs/{payrollRun}/export/bank-csv', [PayrollController::class, 'downloadBankExport']);
        Route::get('/runs/{payrollRun}/register', [PayrollController::class, 'register']);
        Route::get('/reconciliation', [PayrollController::class, 'reconciliation']);
        Route::get('/runs/{payrollRun}/register-csv', [PayrollController::class, 'downloadRegister']);
        Route::get('/runs/{payrollRun}/statutory/{schedule}', [PayrollController::class, 'statutory'])
            ->whereIn('schedule', StatutorySchedules::SCHEDULES);
        Route::get('/runs/{payrollRun}/statutory/{schedule}/download', [PayrollController::class, 'downloadStatutory'])
            ->whereIn('schedule', StatutorySchedules::SCHEDULES);
        Route::get('/payslips/my', [PayrollController::class, 'myPayslips']);
        Route::get('/payslips/{employeePublicId}', [PayrollController::class, 'employeePayslips']);
        Route::get('/payslips/{payrollEntry}/pdf', [PayrollController::class, 'downloadPayslip']);

        Route::get('/loans', [LoanController::class, 'index']);
        Route::post('/loans', [LoanController::class, 'store']);
        Route::get('/loans/{loan}', [LoanController::class, 'show']);
        Route::put('/loans/{loan}', [LoanController::class, 'update']);
        Route::put('/loans/{loan}/cancel', [LoanController::class, 'cancel']);

        // Cost sharing has no DELETE: an obligation that payroll has deducted
        // against is referenced by approved runs, so it is cancelled via status.
        Route::get('/cost-sharing', [CostSharingController::class, 'index']);
        Route::post('/cost-sharing', [CostSharingController::class, 'store']);
        Route::get('/cost-sharing/{costSharing}', [CostSharingController::class, 'show']);
        Route::put('/cost-sharing/{costSharing}', [CostSharingController::class, 'update']);

        // Payroll configuration
        Route::get('/tax-brackets', [TaxBracketController::class, 'index']);
        Route::put('/tax-brackets', [TaxBracketController::class, 'replace']);
        Route::get('/pension-rules', [PensionRuleController::class, 'index']);
        Route::post('/pension-rules', [PensionRuleController::class, 'store']);
        Route::get('/overtime-rates', [OvertimeRateController::class, 'show']);
        Route::put('/overtime-rates', [OvertimeRateController::class, 'update']);
        Route::get('/statutory-rules', [StatutoryRuleController::class, 'index']);
        Route::post('/statutory-rules/use-law', [StatutoryRuleController::class, 'useLaw']);
        Route::delete('/statutory-rules/{code}', [StatutoryRuleController::class, 'destroy'])->where('code', '[a-z0-9_.]+');
        Route::apiResource('rules', PayrollRuleController::class)->parameters(['rules' => 'payrollRule']);
    });

    // Holidays
    Route::post('/holidays/auto-detect', [HolidayController::class, 'autoDetect']);
    Route::apiResource('holidays', HolidayController::class);

    // Dashboards
    Route::prefix('dashboard')->middleware('throttle:dashboard')->group(function () {
        Route::get('/employee', [DashboardController::class, 'employee']);
        Route::get('/manager', [DashboardController::class, 'manager']);
        Route::get('/department', [DashboardController::class, 'department']);
        Route::get('/executive', [ExecutiveDashboardController::class, 'overview']);
        Route::get('/executive/attendance', [ExecutiveDashboardController::class, 'attendance']);
        Route::get('/executive/payroll', [ExecutiveDashboardController::class, 'payroll']);
        Route::get('/executive/workforce', [ExecutiveDashboardController::class, 'workforce']);
        Route::get('/executive/compliance', [ExecutiveDashboardController::class, 'compliance']);
        Route::get('/executive/forecast', [ExecutiveDashboardController::class, 'forecast']);
        Route::post('/digests', [DashboardDigestController::class, 'store']);
        Route::get('/digests', [DashboardDigestController::class, 'index']);
        Route::delete('/digests/{dashboardDigest}', [DashboardDigestController::class, 'destroy']);
        Route::post('/alert-thresholds', [AlertThresholdController::class, 'store']);
        Route::get('/alert-thresholds', [AlertThresholdController::class, 'index']);
        Route::get('/alert-thresholds/triggered', [AlertThresholdController::class, 'triggered']);
        Route::delete('/alert-thresholds/{alertThreshold}', [AlertThresholdController::class, 'destroy']);
    });

    // Analytics
    Route::prefix('analytics')->group(function () {
        Route::get('/departments', [AnalyticsController::class, 'departments']);
        Route::get('/departments/{department}', [AnalyticsController::class, 'departmentDetail']);
        Route::get('/branches', [AnalyticsController::class, 'branches']);
        Route::get('/branches/{branch}', [AnalyticsController::class, 'branchDetail']);
    });

    // Reports
    Route::prefix('reports')->group(function () {
        Route::get('/sources', [ReportController::class, 'sources']);
        Route::get('/presets', [ReportController::class, 'presets']);
        Route::post('/generate', [ReportController::class, 'generate'])
            ->middleware(RequiresFeature::class.':reports')
            ->middleware('throttle:reports');
        Route::get('/timesheet', [ReportController::class, 'timesheet'])
            ->middleware(RequiresFeature::class.':reports')
            ->middleware('throttle:reports');
        Route::get('/timesheet/pdf', [ReportController::class, 'timesheetPdf'])
            ->middleware(RequiresFeature::class.':reports')
            ->middleware('throttle:reports');
        Route::get('/timesheet/xlsx', [ReportController::class, 'timesheetXlsx'])
            ->middleware(RequiresFeature::class.':reports')
            ->middleware('throttle:reports');
        Route::post('/export', [ReportController::class, 'export'])
            ->middleware(RequiresFeature::class.':reports')
            ->middleware('throttle:reports');

        // `custom_reports` is the Enterprise tier's own key, distinct from
        // `reports`: saving and scheduling a report definition is the paid
        // capability, running one ad hoc is not. Deletes stay ungated so a
        // downgraded tenant can still clean up what it created.
        Route::post('/save', [ReportController::class, 'save'])
            ->middleware(RequiresFeature::class.':custom_reports');
        Route::get('/saved', [ReportController::class, 'savedList']);
        Route::delete('/saved/{savedReport}', [ReportController::class, 'deleteSaved']);
        Route::post('/schedule', [ReportController::class, 'schedule'])
            ->middleware(RequiresFeature::class.':custom_reports');
        Route::get('/scheduled', [ReportController::class, 'scheduledList']);
        Route::delete('/scheduled/{scheduledReport}', [ReportController::class, 'deleteScheduled']);
    });

    // Opening leave and loan balances brought over from a previous system.
    Route::get('/imports/balances/{kind}/template', [BalanceImportController::class, 'template']);
    Route::post('/imports/balances/{kind}/preview', [BalanceImportController::class, 'preview'])->middleware('throttle:uploads');
    Route::post('/imports/balances/{kind}/commit', [BalanceImportController::class, 'commit']);

    // Profile self-service
    // Own employment letters: ask, follow, download.
    Route::get('/profile/letters', [ProfileLetterController::class, 'index']);
    Route::post('/profile/letters', [ProfileLetterController::class, 'store'])->middleware('throttle:10,60');
    Route::get('/profile/letters/{letter}/pdf', [ProfileLetterController::class, 'pdf']);

    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::put('/profile/preferences', [ProfilePreferencesController::class, 'update']);
    Route::get('/profile/photo-consent', [PhotoConsentController::class, 'show']);
    Route::post('/profile/photo-consent', [PhotoConsentController::class, 'store']);
    Route::delete('/profile/photo-consent', [PhotoConsentController::class, 'destroy']);

    // The photo is its own endpoint because PHP populates $_FILES on POST only —
    // a `photo` field on the PUT above could never have arrived.
    Route::post('/profile/photo', [ProfilePhotoController::class, 'store'])->middleware('throttle:uploads');
    Route::delete('/profile/photo', [ProfilePhotoController::class, 'destroy']);

    // Own emergency contacts — the employee-facing twin of the HR-managed routes
    // under /employees/{employee}/emergency-contacts.
    Route::get('/profile/emergency-contacts', [ProfileEmergencyContactController::class, 'index']);
    Route::post('/profile/emergency-contacts', [ProfileEmergencyContactController::class, 'store']);
    Route::put('/profile/emergency-contacts/{contact}', [ProfileEmergencyContactController::class, 'update']);
    Route::delete('/profile/emergency-contacts/{contact}', [ProfileEmergencyContactController::class, 'destroy']);

    // Own documents, read-only: what HR has filed against the caller's record.
    Route::get('/profile/documents', [ProfileDocumentController::class, 'index']);
    Route::get('/profile/documents/{document}', [ProfileDocumentController::class, 'show']);

    // HR review queue for approval-gated profile fields
    Route::get('/profile-update-requests', [ProfileUpdateRequestController::class, 'index']);
    Route::post('/profile-update-requests/{profileUpdateRequest}/review', [ProfileUpdateRequestController::class, 'review']);
    // Employee-side: retract a request nobody has reviewed yet.
    Route::delete('/profile-update-requests/{profileUpdateRequest}', [ProfileUpdateRequestController::class, 'withdraw']);

    // Team monitoring (manager)
    Route::prefix('team')->group(function () {
        Route::get('/attendance/today', [TeamMonitoringController::class, 'attendanceToday']);
        Route::get('/attendance/summary', [TeamMonitoringController::class, 'attendanceSummary']);
        Route::get('/overtime', [TeamMonitoringController::class, 'overtime']);
        Route::get('/leave/calendar', [TeamMonitoringController::class, 'leaveCalendar']);
    });

    // Directory
    Route::get('/directory', [DirectoryController::class, 'index']);

    // Global search (the header's search box)
    Route::get('/search', GlobalSearchController::class);

    // Announcements
    Route::get('/announcements', [AnnouncementController::class, 'index']);
    Route::get('/announcements/{announcement}', [AnnouncementController::class, 'show']);
    Route::post('/announcements/{announcement}/read', [AnnouncementController::class, 'read']);
    Route::post('/announcements/{announcement}/acknowledge', [AnnouncementController::class, 'acknowledge']);
    Route::put('/announcements/{announcement}/reaction', [AnnouncementController::class, 'react']);
    Route::get('/announcements/{announcement}/readers', [AnnouncementController::class, 'readers']);
    Route::post('/announcements', [AnnouncementController::class, 'store']);
    Route::put('/announcements/{announcement}', [AnnouncementController::class, 'update']);
    Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy']);
    Route::post('/announcements/{announcement}/cover', [AnnouncementCoverController::class, 'store'])->middleware('throttle:uploads');
    Route::delete('/announcements/{announcement}/cover', [AnnouncementCoverController::class, 'destroy']);
    Route::post('/announcements/{announcement}/files', [AnnouncementFileController::class, 'store'])->middleware('throttle:uploads');
    Route::get('/announcements/{announcement}/files/{file}', [AnnouncementFileController::class, 'download'])->where('file', '[0-9A-HJKMNP-TV-Z]{26}');
    Route::delete('/announcements/{announcement}/files/{file}', [AnnouncementFileController::class, 'destroy'])->where('file', '[0-9A-HJKMNP-TV-Z]{26}');

    Route::get('/vacancies', [VacancyController::class, 'index']);
    Route::get('/vacancies/{vacancy}', [VacancyController::class, 'show']);
    Route::post('/vacancies', [VacancyController::class, 'store']);
    Route::put('/vacancies/{vacancy}', [VacancyController::class, 'update']);
    Route::delete('/vacancies/{vacancy}', [VacancyController::class, 'destroy']);

    // Applicants for a vacancy, through to hire (JobApplicationController).
    Route::get('/vacancies/{vacancy}/applications', [JobApplicationController::class, 'index']);
    Route::post('/vacancies/{vacancy}/applications', [JobApplicationController::class, 'store']);
    Route::get('/job-applications/{application}', [JobApplicationController::class, 'show']);
    Route::post('/job-applications/{application}/stage', [JobApplicationController::class, 'move']);
    Route::post('/job-applications/{application}/events', [JobApplicationController::class, 'record']);
    Route::post('/job-applications/{application}/approve-offer', [JobApplicationController::class, 'approveOffer']);
    Route::post('/job-applications/{application}/hire', [JobApplicationController::class, 'hire']);
    Route::post('/job-applications/{application}/erase', [JobApplicationController::class, 'erase']);

    // Get help: anyone asks, the organisation's support people answer and pass
    // a request to ETHR when it needs the platform (SupportDesk).
    Route::post('/support-requests', [SupportRequestController::class, 'store'])->middleware('throttle:support');
    Route::get('/support-requests', [SupportRequestController::class, 'index']);
    Route::get('/support-requests/mine', [SupportRequestController::class, 'mine']);
    Route::get('/support-requests/{supportRequest}', [SupportRequestController::class, 'show']);
    Route::post('/support-requests/{supportRequest}/messages', [SupportRequestController::class, 'message'])->middleware('throttle:support-reply');
    Route::post('/support-requests/{supportRequest}/escalate', [SupportRequestController::class, 'escalate']);
    Route::post('/support-requests/{supportRequest}/resolve', [SupportRequestController::class, 'resolve']);

    // Employee voice: the weekly pulse, speak-up concerns and recognition.
    Route::prefix('voice')->group(function () {
        Route::get('/pulse', [PulseController::class, 'show']);
        Route::post('/pulse', [PulseController::class, 'store']);
        Route::get('/pulse/insights', [PulseController::class, 'insights']);

        Route::post('/concerns', [ConcernController::class, 'store']);
        Route::get('/concerns', [ConcernController::class, 'index']);
        Route::get('/concerns/mine', [ConcernController::class, 'mine']);
        Route::post('/concerns/track', [ConcernController::class, 'track'])->middleware('throttle:auth');
        Route::post('/concerns/track/reply', [ConcernController::class, 'trackReply'])->middleware('throttle:auth');
        Route::get('/concerns/{concern}', [ConcernController::class, 'show']);
        Route::put('/concerns/{concern}', [ConcernController::class, 'update']);
        Route::post('/concerns/{concern}/messages', [ConcernController::class, 'message']);

        Route::get('/recognitions', [RecognitionController::class, 'index']);
        Route::post('/recognitions', [RecognitionController::class, 'store']);
    });

    // Approvals
    Route::get('/approvals/pending', [ApprovalController::class, 'pending']);
    Route::post('/approvals/batch', [ApprovalController::class, 'batch']);

    // Notifications
    Route::prefix('push')->group(function () {
        Route::get('/config', [PushSubscriptionController::class, 'config']);
        Route::get('/subscriptions', [PushSubscriptionController::class, 'index']);
        Route::post('/subscriptions', [PushSubscriptionController::class, 'store']);
        Route::delete('/subscriptions', [PushSubscriptionController::class, 'destroy']);
    });

    // Sidebar and tab-bar badge counts: two numbers, not the manager dashboard
    Route::get('/navigation/badges', NavigationBadgesController::class);

    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index']);
        Route::get('/unread-count', [NotificationController::class, 'unreadCount']);
        Route::get('/preferences', [NotificationPreferencesController::class, 'index']);
        Route::put('/preferences', [NotificationPreferencesController::class, 'update']);
        Route::put('/read-all', [NotificationController::class, 'markAllAsRead']);
        Route::put('/{id}/read', [NotificationController::class, 'markAsRead']);
    });

    // API Keys
    Route::prefix('api-keys')->group(function () {
        Route::get('/', [ApiKeyController::class, 'index']);
        Route::get('/reference', [ApiKeyController::class, 'reference']);
        // Issuing a key is the capability; listing and revoking stay open so a
        // downgraded tenant can see and withdraw keys that are still live.
        Route::post('/', [ApiKeyController::class, 'store'])
            ->middleware(RequiresFeature::class.':api_access');
        Route::delete('/{apiKey}', [ApiKeyController::class, 'destroy']);
    });

    // Webhooks
    Route::prefix('webhooks')->group(function () {
        Route::get('/', [WebhookController::class, 'index']);
        Route::post('/', [WebhookController::class, 'store'])
            ->middleware(RequiresFeature::class.':webhooks');
        Route::put('/{webhook}', [WebhookController::class, 'update'])
            ->middleware(RequiresFeature::class.':webhooks');
        // Delete stays open: a downgraded tenant must be able to switch off an
        // endpoint that is still receiving its data.
        Route::delete('/{webhook}', [WebhookController::class, 'destroy']);
        // The `webhooks-test` limiter (10/hour per tenant, CLAUDE.md rate-limit
        // policy) was defined but applied to no route, so the abuse control it
        // documents was never actually in force.
        Route::post('/{webhook}/test', [WebhookController::class, 'test'])
            ->middleware('throttle:webhooks-test');
        Route::get('/{webhook}/deliveries', [WebhookController::class, 'deliveries']);
    });

    // Accounting
    Route::prefix('accounting')->group(function () {
        Route::get('/chart-of-accounts', [AccountingController::class, 'chartOfAccounts']);
        Route::put('/chart-of-accounts', [AccountingController::class, 'updateChartOfAccounts']);
        Route::get('/journal/{payrollRun}', [AccountingController::class, 'journal']);
        Route::get('/export/{payrollRun}', [AccountingController::class, 'export']);
    });

    // Admin (Super Admin only)
    // Platform administration — served only where no tenant is resolved, i.e.
    // admin.ethr.et. nginx already refuses the /admin *console* elsewhere; this
    // covers the API, which that rule does not match.
    // Platform administration.
    //
    // `RequirePlatformMfa` — an operator reaching across every tenant may not
    // change anything behind a password alone (impersonation already demanded
    // MFA; nothing else did). `throttle:platform-admin` — this surface drives
    // cross-tenant queries and queue operations, so it gets its own budget
    // rather than sharing the global 60/min every tenant endpoint uses.
    Route::prefix('admin')
        ->middleware([EnsurePlatformContext::class, RequirePlatformMfa::class, 'throttle:platform-admin'])
        ->group(function () {
            Route::get('/tenants', [AdminTenantController::class, 'index']);
            Route::get('/tenants/journey-summary', [AdminTenantJourneyController::class, 'summary']);
            Route::get('/tenants/{publicId}/journey', [AdminTenantJourneyController::class, 'show']);
            Route::get('/tenants/{publicId}', [AdminTenantController::class, 'show']);
            Route::put('/tenants/{publicId}/status', [AdminTenantController::class, 'updateStatus']);
            Route::put('/tenants/{publicId}/showcase', [AdminTenantController::class, 'updateShowcase']);
            Route::put('/tenants/{publicId}/domain', [AdminTenantController::class, 'updateDomain']);
            Route::post('/tenants/{publicId}/domain/verify', [AdminTenantController::class, 'verifyDomain']);
            Route::put('/tenants/{publicId}/address-mode', [AdminTenantController::class, 'updateAddressMode']);
            Route::post('/tenants/{publicId}/extend-trial', [AdminTenantController::class, 'extendTrial']);
            Route::post('/tenants/{publicId}/ownership', [AdminTenantController::class, 'transferOwnership']);
            Route::post('/tenants/{publicId}/impersonate', [AdminTenantController::class, 'impersonate']);
            Route::post('/tenants/{publicId}/backup', [AdminTenantController::class, 'backup']);
            Route::post('/tenants/{publicId}/delete', [AdminTenantController::class, 'destroy']);
            Route::post('/tenants/{publicId}/restore', [AdminTenantController::class, 'restore']);
            Route::put('/tenants/{publicId}/invoices/{invoicePublicId}/mark-paid', [AdminTenantController::class, 'markInvoicePaid']);

            // Feature switches: the platform state of each catalogued feature,
            // and one organisation's grant or revoke. Every change takes a
            // reason and is audited (docs/FEATURE-CONTROL-CENTER-DESIGN.md).
            $featureKeys = array_column(Feature::cases(), 'value');
            Route::get('/features', [AdminFeatureController::class, 'index']);
            Route::put('/features/{key}', [AdminFeatureController::class, 'update'])
                ->whereIn('key', $featureKeys);
            Route::get('/tenants/{publicId}/features', [AdminTenantController::class, 'features']);
            Route::put('/tenants/{publicId}/features/{key}', [AdminTenantController::class, 'updateFeature'])
                ->whereIn('key', $featureKeys);
            Route::delete('/tenants/{publicId}/features/{key}', [AdminTenantController::class, 'removeFeature'])
                ->whereIn('key', $featureKeys);

            // What one terminal really sent, redacted, to write a fixture from.
            Route::get('/devices/{devicePublicId}/capture', [AdminDeviceCaptureController::class, 'show']);

            Route::get('/revenue', [AdminDashboardController::class, 'revenue']);
            Route::get('/health', [AdminDashboardController::class, 'health']);
            Route::get('/operations', [AdminDashboardController::class, 'operations']);
            Route::get('/audit', [AdminDashboardController::class, 'auditLog']);
            Route::get('/failed-jobs', [AdminDashboardController::class, 'failedJobs']);
            Route::post('/failed-jobs/{uuid}/retry', [AdminDashboardController::class, 'retryFailedJob']);
            Route::post('/failed-jobs/retry-all', [AdminDashboardController::class, 'retryAllFailedJobs']);
            // CLAUDE.md's Queue Failure Recovery table promises "retry/dismiss"
            // actions here; only retry existed, so a job that can never succeed sat
            // in the console's Attention Required banner permanently.
            Route::delete('/failed-jobs/{uuid}', [AdminDashboardController::class, 'dismissFailedJob']);

            // Cross-tenant operator lookup: "which tenant is this person on?" is the
            // first question every support request starts with, and nothing answered
            // it without direct database access.
            Route::get('/users/search', [AdminDashboardController::class, 'searchUsers']);

            // Platform-wide settings (bank account tenants pay into, etc.)
            Route::get('/platform-settings', [PlatformSettingsController::class, 'show']);
            Route::put('/platform-settings', [PlatformSettingsController::class, 'update']);

            // SMS delivery: gateways, routing, the switch and the daily cap.
            // The test sends a real, billed message, so it has its own limit.
            Route::get('/sms', [SmsDeliveryController::class, 'show']);
            Route::put('/sms/settings', [SmsDeliveryController::class, 'updateSettings']);
            Route::put('/sms/gateways/{slot}', [SmsDeliveryController::class, 'saveGateway'])
                ->where('slot', 'primary|secondary');
            Route::delete('/sms/gateways/{slot}', [SmsDeliveryController::class, 'destroyGateway'])
                ->where('slot', 'primary|secondary');
            Route::post('/sms/gateways/{slot}/test', [SmsDeliveryController::class, 'testGateway'])
                ->where('slot', 'primary|secondary')
                ->middleware('throttle:sms-test');

            // Off-host backup storage: the bucket, a connection test, the
            // archive key and the switch. Testing and showing the key each
            // have their own limit; the key opens every copy.
            Route::get('/backups', [BackupStorageController::class, 'show']);
            Route::put('/backups/storage', [BackupStorageController::class, 'saveStorage']);
            Route::put('/backups/settings', [BackupStorageController::class, 'updateSettings']);
            Route::post('/backups/storage/test', [BackupStorageController::class, 'testStorage'])
                ->middleware('throttle:backup-storage-test');
            Route::post('/backups/key', [BackupStorageController::class, 'revealKey'])
                ->middleware('throttle:backup-key');
            Route::post('/backups/run', [BackupStorageController::class, 'run'])
                ->middleware('throttle:backup-run');

            // Google Drive, the fallback destination. The OAuth return is the
            // console page itself, which posts `code` and `state` to
            // /callback, so nothing here is reachable without the console's
            // own sign-in.
            Route::put('/backups/google-drive', [BackupDriveController::class, 'save']);
            Route::delete('/backups/google-drive', [BackupDriveController::class, 'disconnect']);
            Route::post('/backups/google-drive/connect', [BackupDriveController::class, 'connect'])
                ->middleware('throttle:backup-storage-test');
            Route::post('/backups/google-drive/callback', [BackupDriveController::class, 'callback'])
                ->middleware('throttle:backup-storage-test');
            Route::post('/backups/google-drive/test', [BackupDriveController::class, 'test'])
                ->middleware('throttle:backup-storage-test');
            Route::put('/backups/google-drive/settings', [BackupDriveController::class, 'updateSettings']);
            Route::post('/backups/google-drive/key', [BackupDriveController::class, 'revealKey'])
                ->middleware('throttle:backup-key');

            // The plan catalog the public pricing page renders. Safe to expose
            // as an editable surface only because subscriptions.price_cents now
            // freezes what each subscriber agreed to — before that, editing a
            // price here would have re-billed everyone on that plan at the next
            // monthly run. DELETE retires rather than destroys; see the
            // controller.
            Route::get('/plans', [AdminPlanController::class, 'index']);
            Route::post('/plans', [AdminPlanController::class, 'store']);
            Route::put('/plans/{publicId}', [AdminPlanController::class, 'update']);
            Route::delete('/plans/{publicId}', [AdminPlanController::class, 'destroy']);

            // The public landing page: sections, rows, order, visibility and
            // pictures. The kinds are fixed in App\Support\MarketingContent;
            // the image upload rides the uploads limiter like every other.
            // Get help: the requests organisations passed to ETHR.
            Route::get('/support-requests', [AdminSupportController::class, 'index']);
            Route::get('/support-requests/{supportRequest}', [AdminSupportController::class, 'show']);
            Route::post('/support-requests/{supportRequest}/messages', [AdminSupportController::class, 'message']);
            Route::post('/support-requests/{supportRequest}/resolve', [AdminSupportController::class, 'resolve']);

            Route::get('/marketing', [AdminMarketingController::class, 'index']);
            Route::put('/marketing/sections/{kind}', [AdminMarketingController::class, 'updateSection'])
                ->where('kind', '[a-z_]+');
            Route::put('/marketing/sections/{kind}/order', [AdminMarketingController::class, 'reorder'])
                ->where('kind', '[a-z_]+');
            Route::post('/marketing/sections/{kind}/items', [AdminMarketingController::class, 'storeItem'])
                ->where('kind', '[a-z_]+');
            Route::post('/marketing/sections/{kind}/image', [AdminMarketingController::class, 'uploadSectionImage'])
                ->where('kind', '[a-z_]+')
                ->middleware('throttle:uploads');
            Route::delete('/marketing/sections/{kind}/image', [AdminMarketingController::class, 'destroySectionImage'])
                ->where('kind', '[a-z_]+');
            Route::put('/marketing/items/{publicId}', [AdminMarketingController::class, 'updateItem']);
            Route::delete('/marketing/items/{publicId}', [AdminMarketingController::class, 'destroyItem']);
            Route::post('/marketing/items/{publicId}/image', [AdminMarketingController::class, 'uploadItemImage'])
                ->middleware('throttle:uploads');
            Route::delete('/marketing/items/{publicId}/image', [AdminMarketingController::class, 'destroyItemImage']);

            // Dated layouts of the monthly statutory schedules: a new form
            // version is a row, not a deploy.
            Route::get('/statutory-layouts', [AdminStatutoryLayoutController::class, 'index']);
            Route::post('/statutory-layouts', [AdminStatutoryLayoutController::class, 'store']);
        });

    // Billing
    Route::prefix('billing')->group(function () {
        Route::get('/dashboard', [BillingController::class, 'dashboard']);
        Route::post('/change-plan', [BillingController::class, 'changePlan']);
        Route::get('/invoices/{invoice}/receipt', [BillingController::class, 'receipt']);
    });

    // Settings
    Route::get('/settings', [SettingsController::class, 'index']);
    Route::put('/settings', [SettingsController::class, 'update']);
    Route::put('/settings/organization', [SettingsController::class, 'updateOrganization']);
    Route::put('/settings/address', [SettingsController::class, 'updateAddress']);
    Route::get('/settings/ownership', [OwnershipController::class, 'show']);
    Route::post('/settings/ownership/transfer', [OwnershipController::class, 'transfer']);
    Route::post('/settings/address/verify', [SettingsController::class, 'verifyAddress']);
    Route::get('/settings/address/subdomain/check', [SettingsController::class, 'checkSubdomain']);
    Route::put('/settings/address/subdomain', [SettingsController::class, 'updateSubdomain'])->middleware('throttle:address-rename');
    Route::put('/settings/branding', [SettingsController::class, 'updateBranding']);
    Route::post('/settings/branding/logo', [TenantLogoController::class, 'store'])->middleware('throttle:uploads');
    Route::delete('/settings/branding/logo', [TenantLogoController::class, 'destroy']);
    Route::post('/settings/branding/assets/{kind}', [TenantBrandAssetController::class, 'store'])
        ->middleware('throttle:uploads')->where('kind', 'logo_dark|mark|cover');
    Route::delete('/settings/branding/assets/{kind}', [TenantBrandAssetController::class, 'destroy'])
        ->where('kind', 'logo_dark|mark|cover');
    Route::put('/settings/branding/assets/cover/focal', [TenantBrandAssetController::class, 'focal']);
    Route::put('/settings/landing', [SettingsController::class, 'updateLanding']);
    Route::get('/settings/showcase', [ShowcaseConsentController::class, 'show']);
    Route::put('/settings/showcase', [ShowcaseConsentController::class, 'update']);
    Route::put('/settings/sso', [SettingsController::class, 'updateSso']);
    Route::post('/settings/scim-token', [SettingsController::class, 'generateScimToken']);
    Route::get('/settings/approval-workflows', [ApprovalWorkflowController::class, 'index']);
    Route::post('/settings/approval-workflows', [ApprovalWorkflowController::class, 'store']);
    Route::put('/settings/approval-workflows/{approvalWorkflow}', [ApprovalWorkflowController::class, 'update']);
    Route::delete('/settings/approval-workflows/{approvalWorkflow}', [ApprovalWorkflowController::class, 'destroy']);
    Route::get('/settings/exit-clearance', [ExitClearanceTemplateController::class, 'show']);
    Route::put('/settings/exit-clearance', [ExitClearanceTemplateController::class, 'update']);
    Route::get('/settings/notification-templates', [NotificationTemplateController::class, 'index']);
    Route::put('/settings/notification-templates/{type}', [NotificationTemplateController::class, 'update']);
    Route::get('/settings/data-export', [DataExportController::class, 'index']);
    Route::post('/settings/data-export', [DataExportController::class, 'store']);
    Route::get('/settings/data-export/{export}/download', [DataExportController::class, 'download']);

    // Audit logs
    //
    // The one gate applied to a read, and deliberately so: for every other
    // feature the paid capability is *doing* something, so gating the write
    // enforces the tier while leaving history visible. Here the capability IS
    // the read — gating anything else would leave `audit_log` unenforceable.
    // Records are still written for every tenant regardless of plan (convention
    // #5 is a compliance guarantee, not a tier benefit); only reading them back
    // through the API is tiered.
    Route::get('/audit-logs', [AuditLogController::class, 'index'])
        ->middleware(RequiresFeature::class.':audit_log');
    Route::get('/audit-logs/stats', [AuditLogController::class, 'stats'])
        ->middleware(RequiresFeature::class.':audit_log');

    // Custom roles
    Route::get('/permissions', [CustomRoleController::class, 'permissions']);
    Route::apiResource('roles', CustomRoleController::class)->parameters(['roles' => 'customRole']);

    // Organization structure
    Route::prefix('organization')->group(function () {
        Route::get('/tree', [DepartmentController::class, 'tree']);
        Route::get('/reporting-tree', [EmployeeController::class, 'reportingTree']);

        Route::apiResource('branches', BranchController::class);
        Route::apiResource('departments', DepartmentController::class);
        Route::apiResource('teams', TeamController::class);
        Route::apiResource('positions', PositionController::class);
        Route::apiResource('grades', GradeController::class);
        Route::apiResource('cost-centers', CostCenterController::class);

        // A child must belong to the {grade} in the path — same reasoning as
        // the employees/{employee} child routes below.
        Route::prefix('grades/{grade}')->scopeBindings()->group(function () {
            Route::get('/salary-steps', [GradeSalaryStepController::class, 'index']);
            Route::post('/salary-steps', [GradeSalaryStepController::class, 'store']);
            Route::put('/salary-steps/{salaryStep}', [GradeSalaryStepController::class, 'update']);
            Route::delete('/salary-steps/{salaryStep}', [GradeSalaryStepController::class, 'destroy']);
        });
    });
});
