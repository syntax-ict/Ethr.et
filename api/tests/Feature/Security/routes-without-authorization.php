<?php

declare(strict_types=1);

/**
 * Routes that reach a controller action containing no authorization construct.
 *
 * `ControllerAuthorizationInventoryTest` builds this set from the live router
 * and fails when it moves. Keyed by the route's action name, because a URI can
 * be re-prefixed without the authorization question changing, and because two
 * routes pointing at one action are one question, not two.
 *
 * Read `docs/CLAUDE.md` Convention #7 before adding an entry. Be exact about
 * what this file buys: it makes an unguarded endpoint a deliberate act. It does
 * not audit the ones already listed — a pin cannot. The `authenticated` set
 * below was read individually on 2026-09-25 and each reason is a measurement;
 * the `public` set was not, and says so.
 */
return [
    /*
     * Inside the `auth:sanctum` group. Sanctum plus `EnsureUserBelongsToTenant`
     * establishes *who* and *which tenant*; every entry here narrows to the
     * caller's own rows from `$request->user()`, or is tenant-wide on purpose.
     *
     * Each reason below names the expression that does the scoping. If you
     * change one of these actions and that expression is no longer there, the
     * entry is wrong even though this file still passes.
     */
    'authenticated' => [
        'App\Http\Controllers\Api\V1\Auth\LogoutController@__invoke' => 'Revokes the caller\'s own token: logout($request->user()).',
        'App\Http\Controllers\Api\V1\Auth\RefreshController@__invoke' => 'Re-issues the caller\'s own token: refreshToken($request->user()).',
        'App\Http\Controllers\Api\V1\Auth\MeController@__invoke' => 'Reads $request->user() and its own employee record. Nothing is addressable.',
        'App\Http\Controllers\Api\V1\Auth\OwnPhoneController@__invoke' => 'Writes the phone of $request->user() only. Nothing is addressable.',
        'App\Http\Controllers\Api\V1\Auth\MfaSetupController@setup' => 'Generates a TOTP secret for $request->user(). Refuses at 409 if already enabled.',
        'App\Http\Controllers\Api\V1\Auth\MfaSetupController@enable' => 'Enables MFA on $request->user() after verifying a code against the secret it just issued them.',
        'App\Http\Controllers\Api\V1\Auth\MfaSetupController@disable' => 'Disables MFA on $request->user(); the request carries their own current code.',
        'App\Http\Controllers\Api\V1\Auth\MfaVerifyController@__invoke' => 'Verifies a code against $request->user()\'s own secret.',
        'App\Http\Controllers\Api\V1\Auth\PasswordResetController@change' => 'Changes the password of $request->user(), against their own current one.',
        'App\Http\Controllers\Api\V1\Auth\SessionController@index' => 'Scoped to $request->user()->tokens().',
        'App\Http\Controllers\Api\V1\Auth\SessionController@destroy' => 'whereKey() applied to $user->tokens() — another user\'s token id misses.',
        'App\Http\Controllers\Api\V1\Auth\SessionController@revokeAll' => 'Deletes from $user->tokens(), keeping the current one.',
        'App\Http\Controllers\Api\V1\Auth\TrustedDeviceController@index' => 'where(\'user_id\', $user->id).',
        'App\Http\Controllers\Api\V1\Auth\TrustedDeviceController@destroy' => 'where(\'user_id\', $user->id)->whereKey($id) — another user\'s id misses.',
        'App\Http\Controllers\Api\V1\Announcement\AnnouncementController@read' => 'Records that $request->user() opened a notice, only when Announcement::isReadableBy($user) (published, unexpired, addressed to them); every other id is the same 404 as show(). One row per (notice, caller). AnnouncementAcknowledgementTest.',
        'App\Http\Controllers\Api\V1\Announcement\AnnouncementController@acknowledge' => 'Acknowledges as $request->user() only, and only a notice they may read (isReadableBy, else the same 404 as show()) that asks for it (else 422); acknowledged_at is set once. Refused to a support session and to every API key. AnnouncementAcknowledgementTest.',
        'App\Http\Controllers\Api\V1\Announcement\AnnouncementController@react' => 'Sets or clears the reaction of $request->user() only, on a notice they may read (isReadableBy, else the same 404 as show()) and that is addressed to them (else 422) and allows reactions (else 422). Refused to a support session and to every API key. AnnouncementReactionTest.',
        'App\Http\Controllers\Api\V1\Leave\LeaveRequestController@my' => 'where(\'employee_id\', $user->employee_id).',
        'App\Http\Controllers\Api\V1\Leave\LeaveRequestController@balance' => 'where(\'employee_id\', $user->employee_id).',
        'App\Http\Controllers\Api\V1\Leave\LeaveRequestController@cancel' => 'Explicit 403 when $leaveRequest->employee_id !== $user->employee_id, before any write.',
        'App\Http\Controllers\Api\V1\Dashboard\DashboardController@employee' => 'EmployeeDashboardService::assemble($user) — the caller is the only input.',
        'App\Http\Controllers\Api\V1\Profile\ProfilePreferencesController@update' => 'Writes preferences on $request->user().',
        'App\Http\Controllers\Api\V1\Push\PushSubscriptionController@config' => 'Whether web push is configured and the public VAPID key, which is public by design. Nothing of anyone is read.',
        'App\Http\Controllers\Api\V1\Push\PushSubscriptionController@index' => 'Counts push subscriptions where user_id is $request->user().',
        'App\Http\Controllers\Api\V1\Push\PushSubscriptionController@destroy' => 'Deletes a push subscription where user_id is $request->user().',
        'App\Http\Controllers\Api\V1\Profile\PhotoConsentController@show' => 'Reads the photo consent of $request->user(), nobody else.',
        'App\Http\Controllers\Api\V1\Profile\PhotoConsentController@store' => 'Gives consent for $request->user() only; nobody can consent for someone else.',
        'App\Http\Controllers\Api\V1\Profile\PhotoConsentController@destroy' => 'Withdraws the consent of $request->user() only.',
        'App\Http\Controllers\Api\V1\Profile\ProfileController@show' => 'Reads $request->user() and its own employee record.',
        'App\Http\Controllers\Api\V1\Profile\ProfileController@update' => 'Writes to $user->employee, the caller\'s own record; 422 when they have none.',
        'App\Http\Controllers\Api\V1\Profile\ProfilePhotoController@store' => 'Writes photo_path on employeeOrNull($request), the caller\'s own employee row.',
        'App\Http\Controllers\Api\V1\Profile\ProfilePhotoController@destroy' => 'Acts on employeeOrNull($request), the caller\'s own employee row.',
        'App\Http\Controllers\Api\V1\Profile\ProfileEmergencyContactController@index' => 'Reads $employee->emergencyContacts() off employeeOrNull($request).',
        'App\Http\Controllers\Api\V1\Profile\ProfileEmergencyContactController@store' => 'Creates through $employee->emergencyContacts() on employeeOrNull($request); capped at MAX_CONTACTS.',
        'App\Http\Controllers\Api\V1\Profile\ProfileEmergencyContactController@update' => 'ownedContact($employee, $publicId) — a contact of another employee misses.',
        'App\Http\Controllers\Api\V1\Profile\ProfileEmergencyContactController@destroy' => 'ownedContact($employee, $publicId) — a contact of another employee misses.',
        'App\Http\Controllers\Api\V1\Profile\ProfileUpdateRequestController@withdraw' => 'where(\'employee_id\', $employee->id) on the lookup; 404 when it misses.',
        'App\Http\Controllers\Api\V1\NextSteps\NextStepsController@index' => 'NextStepsService::forUser($request->user()) — every provider checks its own permission, org scope and plan; there is no one audience, so no one gate.',
        'App\Http\Controllers\Api\V1\Notification\NotificationController@index' => 'Scoped to $request->user()->notifications().',
        'App\Http\Controllers\Api\V1\Notification\NotificationController@unreadCount' => 'Counts $request->user()->unreadNotifications().',
        'App\Http\Controllers\Api\V1\Notification\NotificationController@markAsRead' => 'firstOrFail() on $request->user()->notifications() — another user\'s id 404s.',
        'App\Http\Controllers\Api\V1\Notification\NotificationController@markAllAsRead' => 'Acts on $request->user()->unreadNotifications().',
        'App\Http\Controllers\Api\V1\Notification\NotificationPreferencesController@update' => 'Writes preferences for $request->user() only.',
        'App\Http\Controllers\Api\V1\Notification\NotificationPreferencesController@index' => 'where(\'user_id\', $user->id).',

        /*
         * The two that are tenant-wide by design rather than self-scoped. Here
         * `BelongsToTenant` is the whole boundary, and that is the intent: a
         * staff directory every colleague can search, and announcements every
         * colleague is meant to read.
         */
        'App\Http\Controllers\Api\V1\Directory\DirectoryController@index' => 'Tenant-wide staff directory — name, work phone, work email, photo, department, position, branch. Visible to every colleague by design; pinned by EmployeePortalTest.',
        'App\Http\Controllers\Api\V1\Voice\PulseController@show' => 'Every employee answers the weekly pulse; returns only whether the caller answered this week (a cache key on their own user id) and the topic list.',
        'App\Http\Controllers\Api\V1\Voice\PulseController@store' => 'Every employee answers the weekly pulse; the answer is stored with no user, employee or time of day, once per user per week. EmployeeVoiceTest.',
        'App\Http\Controllers\Api\V1\Support\SupportRequestController@mine' => 'auth:sanctum, scoped to requester_user_id = $request->user()->id: only the caller own help requests. SupportRequestTest.',
        'App\Http\Controllers\Api\V1\Voice\ConcernController@mine' => 'auth:sanctum, scoped to reporter_user_id = $request->user()->id - only the caller own named concerns.',
        'App\Http\Controllers\Api\V1\Voice\ConcernController@track' => 'The presented follow-up code is the authority (80 bits, compared as a SHA-256 hash, tenant-scoped, throttle:auth); an anonymous reporter has no other link to the concern. EmployeeVoiceTest.',
        'App\Http\Controllers\Api\V1\Voice\RecognitionController@index' => 'The recognition wall is deliberately readable by everyone in the organisation; tenant-scoped.',
        'App\Http\Controllers\Api\V1\Voice\RecognitionController@store' => 'Any employee may thank a colleague; sent as the caller own employee record, never themselves, to a tenant-scoped recipient. EmployeeVoiceTest.',
    ],

    /*
     * Outside the `auth:sanctum` group. These are not "unprotected endpoints":
     * each authenticates by a presented secret, a route middleware, or is
     * deliberately public. What they are not is *individually audited* — the
     * reasons below are read off the route definition and this file's own
     * history, not off a line-by-line pass over each action. Treat an entry
     * here as a claim to check, not a claim that has been checked.
     */
    'public' => [
        'App\Http\Controllers\Api\V1\HealthController@__invoke' => 'Deliberately public liveness probe, throttle:health.',
        'App\Http\Controllers\Api\V1\Cron\CronRunController@schedule' => 'VerifyCronToken middleware.',
        'App\Http\Controllers\Api\V1\Cron\CronRunController@queue' => 'VerifyCronToken middleware.',
        'App\Http\Controllers\Api\V1\Cron\CronRunController@backup' => 'VerifyCronToken middleware; 404 unless CRON_TOKEN is set. Platform-wide backup timestamps and reason codes only, no tenant data, no backup names or paths.',
        'App\Http\Controllers\Api\V1\Cron\CronRunController@tasks' => 'VerifyCronToken middleware; 404 unless CRON_TOKEN is set. Platform-wide scheduler and queue health, and the names and exit codes of failing scheduled tasks; no tenant data.',
        'App\Http\Controllers\Api\V1\Maintenance\MaintenanceController@backups' => 'VerifyMaintenanceToken middleware; 404 unless MAINTENANCE_TOKEN is set. Read-only list of backup names.',
        'App\Http\Controllers\Api\V1\Maintenance\MaintenanceController@backup' => 'VerifyMaintenanceToken middleware (bootstrap/app.php); 404 unless MAINTENANCE_TOKEN is set. Takes a backup of the whole platform under the maintenance lock; no tenant input.',
        'App\Http\Controllers\Api\V1\Maintenance\MaintenanceController@createAdmin' => 'VerifyMaintenanceToken middleware (bootstrap/app.php); 404 unless MAINTENANCE_TOKEN is set. Creates the first platform admin; release step, token only.',
        'App\Http\Controllers\Api\V1\Maintenance\MaintenanceController@eraseOrganisation' => 'VerifyMaintenanceToken middleware (bootstrap/app.php); 404 unless MAINTENANCE_TOKEN is set. Erases an organisation already deleted in the console; refuses one it cannot find and one still inside its retention window.',
        'App\Http\Controllers\Api\V1\Maintenance\MaintenanceController@key' => 'VerifyMaintenanceToken middleware (bootstrap/app.php); 404 unless MAINTENANCE_TOKEN is set. Generates the application key once; refuses when one exists.',
        'App\Http\Controllers\Api\V1\Maintenance\MaintenanceController@restore' => 'VerifyMaintenanceToken middleware (bootstrap/app.php); 404 unless MAINTENANCE_TOKEN is set. Restores a named backup; release step, token only.',
        'App\Http\Controllers\Api\V1\Device\AdmsController@commandResult' => 'Pre-authentication ZKTeco ADMS device: AdmsDeviceResolver selects by serial and authenticates by the device IP allowlist, fail-closed.',
        'App\Http\Controllers\Api\V1\Device\AdmsController@getRequest' => 'Pre-authentication ZKTeco ADMS device: AdmsDeviceResolver selects by serial and authenticates by the device IP allowlist, fail-closed.',
        'App\Http\Controllers\Api\V1\Device\AdmsController@handshake' => 'Pre-authentication ZKTeco ADMS device: AdmsDeviceResolver selects by serial and authenticates by the device IP allowlist, fail-closed.',
        'App\Http\Controllers\Api\V1\Device\AdmsController@ping' => 'Pre-authentication ZKTeco ADMS device: AdmsDeviceResolver selects by serial and authenticates by the device IP allowlist, fail-closed.',
        'App\Http\Controllers\Api\V1\Device\AdmsController@queryData' => 'Pre-authentication ZKTeco ADMS device: AdmsDeviceResolver selects by serial and authenticates by the device IP allowlist, fail-closed.',
        'App\Http\Controllers\Api\V1\Device\AdmsController@upload' => 'Pre-authentication ZKTeco ADMS device: AdmsDeviceResolver selects by serial and authenticates by the device IP allowlist, fail-closed.',
        'App\Http\Controllers\Api\V1\PlanController@index' => 'Deliberately public pricing.',
        'App\Http\Controllers\Api\V1\SiteContentController@index' => 'Deliberately public marketing copy.',
        'App\Http\Controllers\Api\V1\MarketingContentController@index' => 'Deliberately public landing-page copy: published sections and rows only, through a resource whitelist; both models are global.',
        'App\Http\Controllers\Api\V1\Showcase\TrustedByController@index' => 'Deliberately public: name, logo and public page of organisations that consented to be named, active and not hidden (Tenant::scopeShowcased).',
        'App\Http\Controllers\Api\V1\TemplateController@index' => 'Deliberately public template catalogue.',
        'App\Http\Controllers\Api\V1\TemplateController@show' => 'Deliberately public template catalogue.',
        'App\Http\Controllers\Api\V1\OrganizationTypeController@index' => 'Deliberately public catalogue of organisation types, for the registration form.',
        'App\Http\Controllers\Api\V1\LookupController@index' => 'Deliberately public pick lists: regions, sub-cities, towns and banks. Global reference rows with no tenant_id and no personal data, for the sign-up and setup forms; throttle:public-catalogue.',
        'App\Http\Controllers\Api\V1\ContactController@__invoke' => 'Deliberately public contact form, throttle:auth.',
        'App\Http\Controllers\Api\V1\Auth\LoginController@__invoke' => 'The authentication endpoint itself — the presented credential is the authority.',
        'App\Http\Controllers\Api\V1\Auth\RegisterController@__invoke' => 'Pre-authentication tenant sign-up, throttle:auth.',
        'App\Http\Controllers\Api\V1\Auth\OtpController@request' => 'Pre-authentication OTP issue, throttle:otp.',
        'App\Http\Controllers\Api\V1\Auth\OtpController@verify' => 'The presented OTP is the authority.',
        'App\Http\Controllers\Api\V1\Auth\PasswordResetController@forgot' => 'Pre-authentication; the lookup states tenant_id from the hostname.',
        'App\Http\Controllers\Api\V1\Auth\PasswordResetController@reset' => 'The presented reset token is the authority; the lookup states tenant_id from the hostname.',
        'App\Http\Controllers\Api\V1\Auth\ActivationRedeemController@__invoke' => 'The presented one-time code is the authority: it is bound to an employee code in the resolved tenant, spent by one conditional update, locks after five wrong tries and answers every failure identically. throttle:activation. InPersonActivationTest.',
        'App\Http\Controllers\Api\V1\Auth\SubdomainCheckController@__invoke' => 'Pre-authentication availability check during sign-up.',
        'App\Http\Controllers\Api\V1\Auth\FindOrganisationController@__invoke' => 'Pre-authentication "find my organisation": answers every request with the same sentence and emails the sign-in links to the address itself, so the address is the authority. throttle:auth plus a per-address counter.',
        'App\Http\Controllers\Api\V1\Kiosk\KioskSessionController@authenticate' => 'The kiosk session token is the authority: its SHA-256 must name an active, unexpired session (KioskSession::resolveActiveByToken), 401 when it misses.',
        'App\Http\Controllers\Api\V1\Kiosk\KioskSessionController@exitKiosk' => 'The kiosk session token resolves an active KioskSession (401 when it misses), and the admin PIN set at registration must then match it (422). Reads and writes no rows beyond an audit entry; throttle:kiosk-exit allows five tries a minute per kiosk.',
        'App\Http\Controllers\Api\V1\Kiosk\KioskSyncController@__invoke' => 'X-Kiosk-Token resolves an active KioskSession whose tenant becomes current; each punch is opened with that kiosk\'s private key, the employee lookup is tenant-scoped, and a required PIN is checked with the live lock. KioskOfflineSyncTest.',
        'App\Http\Controllers\Api\V1\Kiosk\KioskCheckInController@__invoke' => 'X-Kiosk-Token resolves an active KioskSession; the employee lookup then states that session\'s tenant_id.',
        'App\Http\Controllers\Api\V1\Kiosk\KioskQrController@__invoke' => 'X-Kiosk-Token resolves an active KioskSession whose tenant becomes current (401 otherwise), and the code is issued for that session\'s own branch only. It reads no rows beyond the session, its branch and the branch\'s attendance rules, and writes none; the answer is an encrypted, tenant-bound token that expires in 45 seconds and is accepted from one scan (QrAttendanceController::redeem). Scanning it still needs a signed-in employee of the same tenant. KioskQrTest.',
        'App\Http\Controllers\Api\V1\Kiosk\KioskReportPunchController@__invoke' => 'X-Kiosk-Token resolves an active KioskSession whose tenant becomes current; the punch lookup is tenant-scoped and must have been made on this same kiosk within the last 120 seconds, else the same 404. It only adds an integrity flag for HR and never changes the punch. KioskSelfServiceTest.',
        'App\Http\Controllers\Api\V1\Kiosk\KioskSelfServiceController@start' => 'X-Kiosk-Token resolves an active KioskSession whose tenant becomes current; the employee lookup is tenant-scoped and the person\'s own kiosk PIN is always required, under the shared five-tries lock (KioskPinGuard). Issues a 180-second pass bound to this kiosk and tenant. KioskSelfServiceTest.',
        'App\Http\Controllers\Api\V1\Kiosk\KioskSelfServiceController@show' => 'Needs an active X-Kiosk-Token and an X-Kiosk-Pass issued to that kiosk (KioskPass::resolve, 401 otherwise); reads only the pass holder\'s own attendance days and leave balances, keyed on their employee_id. KioskSelfServiceTest.',
        'App\Http\Controllers\Api\V1\Kiosk\KioskSelfServiceController@end' => 'The X-Kiosk-Pass is the authority and the only effect is forgetting that pass; it reads and writes no rows. KioskSelfServiceTest.',
        'App\Http\Controllers\Api\V1\Kiosk\KioskSelfServiceController@changePin' => 'Needs an active X-Kiosk-Token and a pass issued to that kiosk, then the holder\'s current kiosk PIN again under the shared lock; changes only the pass holder\'s own PIN. KioskSelfServiceTest.',
        'App\Http\Controllers\Api\V1\Auth\SessionClaimController@__invoke' => 'Single-use handoff nonce, bound to the hostname\'s tenant rather than the body.',
        'App\Http\Controllers\Api\V1\Auth\LandingFeedController@index' => 'Pre-authentication sign-in page feed: only announcements and vacancies their author marked public, and holidays, each section as the organisation switched it on. Tenant from the hostname through the global scope; plain text only. LandingFeedTest.',
        'App\Http\Controllers\Api\V1\Auth\LandingFeedController@vacancy' => 'One vacancy that is open, published and public, in the hostname\'s tenant; every other id is the same 404. LandingFeedTest.',
        'App\Http\Controllers\Api\V1\Auth\LandingFeedController@news' => 'The organisation\'s public news page: only announcements published, unexpired, marked public and addressed to everyone (Announcement::publiclyListed), and only with its news section on; search and category are validated (LandingNewsRequest) and the search text is a literal. Tenant from the hostname through the global scope; plain text only. LandingNewsTest.',
        'App\Http\Controllers\Api\V1\Auth\LandingFeedController@announcement' => 'One announcement that is published, unexpired, marked for the landing and addressed to everyone, in the hostname tenant; every other id is the same 404. LandingFeedTest.',
        'App\Http\Controllers\Api\V1\Auth\TenantContextController@__invoke' => 'Returns only a tenant\'s name, subdomain and logo — the branding a login page needs before anyone has authenticated.',
        'App\Http\Controllers\Api\V1\Auth\SsoController@initiate' => 'Pre-authentication SAML leg.',
        'App\Http\Controllers\Api\V1\Auth\SsoController@callback' => 'The signed SAML assertion is the authority.',
        'App\Http\Controllers\Api\V1\Auth\SsoController@metadata' => 'Deliberately public SP metadata.',
        'App\Http\Controllers\Api\V1\Scim\ScimUserController@index' => 'ScimAuth middleware.',
        'App\Http\Controllers\Api\V1\Scim\ScimUserController@show' => 'ScimAuth middleware.',
        'App\Http\Controllers\Api\V1\Scim\ScimUserController@store' => 'ScimAuth middleware.',
        'App\Http\Controllers\Api\V1\Scim\ScimUserController@update' => 'ScimAuth middleware.',
        'App\Http\Controllers\Api\V1\Scim\ScimUserController@destroy' => 'ScimAuth middleware.',
        'App\Http\Controllers\Api\V1\Scim\ScimGroupController@index' => 'ScimAuth middleware.',
        'App\Http\Controllers\Api\V1\Scim\ScimGroupController@show' => 'ScimAuth middleware.',
        'App\Http\Controllers\Api\V1\Scim\ScimGroupController@store' => 'ScimAuth middleware.',
        'App\Http\Controllers\Api\V1\Scim\ScimGroupController@update' => 'ScimAuth middleware.',
        'App\Http\Controllers\Api\V1\Scim\ScimGroupController@destroy' => 'ScimAuth middleware.',
        'App\Http\Controllers\Api\V1\Device\DeviceController@webhookHikvision' => 'Device webhook token (unique index since BASELINE §11e) or IP allowlist, resolved in resolveWebhookDevice().',
        'App\Http\Controllers\Api\V1\Device\DeviceController@webhookZkteco' => 'Device webhook token or IP allowlist, resolved in resolveWebhookDevice().',
        'App\Http\Controllers\Api\V1\Device\DeviceController@webhookSuprema' => 'Device webhook token or IP allowlist, resolved in resolveWebhookDevice().',
    ],
];
