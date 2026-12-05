<?php

declare(strict_types=1);

/**
 * Every `withoutGlobalScope` / `withoutGlobalScopes` call site in `app/`,
 * counted per file. Pinned so a new one cannot appear unnoticed.
 *
 * ## What this proves, and what it does not
 *
 * It does **not** claim these 158 bypasses are correct. Auditing each one is a
 * human job and this file is not the record of it.
 *
 * (2026-12-05, a double tap at check-out (AR-DAY-16): one more in
 * `AttendanceEngine`, 206/80. `findSameMinuteCheckOutByKey()` finds the
 * record whose punch log holds a retried same-minute check-out's key; it
 * states `tenant_id` and `employee_id` from the punch, as `findByRejoinKey()`
 * beside it does, because a queued device punch resolves no tenant.)
 * (2026-11-23, one lookup for "this organisation's users holding these roles":
 * the four listeners that each wrote it (`NotifyDeviceOffline`,
 * `NotifyDeviceSyncFailed`, `NotifyPayrollProcessed`, `NotifyPayrollRunFailed`)
 * went, and `Support/TenantRecipients` joined, 205/80. It drops only the
 * `tenant` scope and states `tenant_id` from the caller's device or payroll run,
 * both tenant-owned; it returns active users only.)
 * (2026-11-21, device capture export: one more, in
 * `Admin/AdminDeviceCaptureController`, 208/83. The platform console finds one
 * terminal by its public id across organisations, behind `admin.manage` and the
 * platform MFA guard, to hand over its redacted inbox; the inbox itself is read
 * with `tenant_id` and `device_id` stated from that device.)
 * (2026-11-18, a return from a break reopens the day: two more in
 * `AttendanceEngine`, 207/82. `rejoinTarget()` finds the person's latest
 * closed record of the work day and `findByRejoinKey()` the record whose
 * breaks hold a resent punch's key; both state `tenant_id` and `employee_id`
 * from the punch, as the engine's other lookups do, because a queued device
 * punch resolves no tenant.)
 * (2026-11-13, webhook refusals: two in `Services/Device/WebhookRejections`,
 * 205/82. A refused terminal call is traced to the device it was meant for by
 * a retired token's hash or a cut-off token's prefix; see the entry below.)
 * (2026-11-09, first-payroll checklist: four more in `ReadinessScorer`,
 * 202/80. Whether a tax ladder or pension rule the organisation saved before
 * they were locked is in force, whether one of its leave types grants less
 * than the law, and whether it has linked a biometric device; each states
 * `tenant_id` from the scored tenant, as the checks beside them do.)
 * (2026-11-09, layered settings resolver: six more, two new files, 198/80.
 * `Services/Tenancy/ProfileContext` reads one organisation's dated profile
 * assignments, stating `tenant_id` from the organisation in hand, from
 * payroll that may run with no tenant set. `Services/Tenancy/OrganisationProfile`,
 * the only writer of those assignments, reads, deletes and writes them and
 * asks whether a payroll run was approved, each stating `tenant_id` from the
 * organisation in hand. `PensionCalculator::contractExemption()` reads the
 * contract a person is on, stating `tenant_id` and `employee_id` from the
 * employee in hand.)
 * (2026-11-06, tenant journey: six more in five new files, one fewer in
 * `AdminTenantController`, 191/78. The console shows where each organisation
 * is between sign-up and using ETHR (docs/operations/TENANT-JOURNEY.md).
 * `Services/Admin/TenantJourney/JourneyCalculator` lists the organisations
 * whose snapshot is stale and, for one organisation in hand, reads counts and
 * dates, every query stating `tenant_id`; the two controller reads and the
 * command look one organisation up by its public id, or list the snapshots of
 * live organisations, returning counts. `Subscription::latestForTenant()` is
 * the former `AdminTenantController::latestSubscription()` body, shared so the
 * calculator and the console read the plan one way, stating `tenant_id`.
 * `EmployeeGaps::apply()` gained one: the "no bank account" subquery built its
 * own scoped query, which matched nothing on the platform host and read every
 * employee as missing one; it is keyed on the employee, who is tenant-owned.)
 * (2026-11-06, A-Z review E-08: `Services/Leave/SickLeaveTiers` joined
 * with two. Sick leave under Art. 85 takes its pay tier from each day's
 * place in a twelve-month period, asked by payroll, which may run with no
 * tenant set, and by the leave request. It reads the organisation's Art. 85
 * leave types and that person's approved (or pending) requests of them, each
 * stating `tenant_id` from the employee in hand. 186/73.)
 * (2026-11-05, A-Z review H-09: one more, in `Models/Tenant.php`.
 * `billingOnly()` asks whether a suspended organisation still owes a bill,
 * from `ResolveTenant` before any tenant is set for the request. It states
 * `tenant_id` from the tenant in hand and returns only whether a row exists.
 * 184/72.)
 * (2026-11-04, A-Z review H-02: one more, in `AdminTenantController::
 * markInvoicePaid()`. Marking the last overdue invoice paid puts a past-due
 * subscription back to active, on the platform host where no tenant is
 * resolved. One statement, stating `tenant_id` from the organisation in the
 * route on the subscription and on its overdue-invoice subquery. 183/72.)
 * (2026-11-04, A-Z review D-06: one more, in `AttendanceEngine::processBreak()`.
 * A resent break is found by its key among the person's records for the day
 * before any open record is looked for, from device ingestion where no
 * tenant may be resolved. The query states `tenant_id` and `employee_id` from
 * the punch's own input, as `findOpenRecord()` beside it does. 182/72.)
 * (2026-10-30, onboarding review: two more, both in `Models/Tenant.php`. A
 * trial organisation is named in public (Trusted by, the portals sitemap,
 * `index` on its portal) only once it holds `PUBLIC_MIN_EMPLOYEES` people, and
 * the pages that ask resolve no tenant. `scopeEstablished()` counts employees
 * through `whereHas('employees')`, correlated on `employees.tenant_id =
 * tenants.id`; `isEstablished()` counts through `$this->employees()`, keyed
 * on the tenant in hand. Both return a count, never a row. `ReadinessScorer`
 * stays at eleven: its employee reads now share one builder stating
 * `tenant_id`, and a salary check reads contracts stating it too. 181/72.)
 * (2026-10-30, analytics periods: one more, in `ExecutiveDashboardService::
 * countedRuns()`. It now picks the runs whose middle day falls in the period,
 * which a query cannot say on every engine, so it reads the overlapping runs
 * stating `tenant_id`, filters them in PHP, and returns a builder over the
 * chosen ids that states `tenant_id` again. 179/72.)
 *
 * (2026-10-29, analytics figures: six fewer, all in `Services/Analytics/
 * ExecutiveDashboardService`. The six payroll run lookups became one
 * `countedRuns()`, which states `tenant_id` and the counted statuses on the
 * same chain, and the attendance rate's two record queries became one
 * `attendedShare()`, which states `tenant_id`. 178/72.)
 *
 * (2026-10-29, get help: seven more, all in `Services/Support/
 * PlatformSupportInbox`, the platform console's reads of support requests
 * organisations passed to ETHR. The list, its status counts and the lookup of
 * one request go through one builder that reads escalated requests across
 * every organisation, by intent, behind `admin.manage`. The list eager-loads
 * each requester by the request's own key. A request's messages state its
 * `tenant_id`; the people it names state its `tenant_id` or NULL for ETHR's
 * own accounts, and their employees, where names are read, state its
 * `tenant_id` (the requester's derives from the user's own key); the super
 * admins told of a new request state `tenant_id` NULL. 184/72.)
 *
 * (2026-10-28, feature control console: two more, both in `Services/Features/
 * FeatureControls`, the console's writes. `overridesOf()` reads one
 * organisation's grants and revokes on the platform host, where no tenant is
 * resolved and the fail-closed scope would find none, so an update would
 * insert a second row; it states `tenant_id` from the organisation in the
 * route. `overrideCounts()` counts unexpired grants and revokes per feature
 * across every organisation for the console overview, by intent, and returns
 * only the key, the mode and a count. 177/71.)
 *
 * (2026-10-28, feature control center: one more. `Services/Features/
 * FeatureGate` reads an organisation's feature grants and revokes. The
 * platform console asks about organisations other than the resolved one, and
 * a queued job may have none resolved, where the fail-closed scope would hide
 * every revoke and so turn a revoked feature back on. It states `tenant_id`
 * from the tenant in hand on the same chain. 175/70.)
 *
 * (2026-10-27, statutory parameters: one in, one out. The payroll engine's
 * constants became dated rows scoped by organisation type.
 * `Services/Payroll/StatutoryRules` reads the platform rows (`whereNull
 * ('tenant_id')`) and the organisation's own (`tenant_id = X`) in one
 * chain. `Services/Payroll/TaxCalculator` loses one: `basis()` no longer
 * queries on its own but reports what the single ladder lookup found. 174/69.)
 *
 * (2026-10-26, in-person activation: one more. `Services/Auth/
 * ActivationCodeService::purge()` deletes activation codes a month after they
 * expired, for every organisation at once from the scheduler: a sweep with no
 * tenant to state, like `DeviceChallenges::purge()`. It reads and returns
 * nothing. Redemption itself adds none: the tenant comes from the request and
 * every lookup states it. 174/68, after the address rename's 173/67.)
 *
 * (2026-10-26, address rename: three in, one out. A tenant admin can rename
 * the organisation's address, and the old name is kept in
 * `tenant_subdomain_aliases` so it keeps resolving to the organisation and no
 * one else can take it. `Models/Tenant.php` gains two: `aliasOwner()`, the
 * pre-resolution lookup of a retired name, keyed on the slug exactly as the
 * subdomain lookup beside it and returning only the tenant id; and
 * `retiredSubdomains()`, which states `tenant_id` from the tenant in hand.
 * `Services/TenantAddressService` gains one: taking a retired name back
 * deletes that row, stating `tenant_id` on the same chain. And
 * `SubdomainCheckController` loses its one, because availability moved into
 * `Tenant::slugAvailableFor()`, which reads deleted tenants through
 * `withTrashed()` rather than by dropping every scope. 173/67.)
 *
 * (2026-10-25, registered phones: one more. `Services/Attendance/Device/
 * DeviceChallenges::purge()` deletes passkey challenges an hour after they
 * expired, for every organisation at once from the scheduler: a sweep with
 * no tenant to state, like the other retention sweeps. It reads and returns
 * nothing. 171/67.)
 *
 * (2026-10-24, readiness: one more. `Services/Onboarding/ReadinessScorer`
 * reads the organisation's attendance settings to count phone, QR, web or
 * kiosk punching as an attendance source, as it already reads devices:
 * stating `tenant_id` from the scored tenant on the same chain. 170/66.)
 *
 * (2026-10-24, web push: one more. `Listeners/PushDatabaseNotification` asks
 * whether a notified user has a push subscription. It runs inside queued
 * notifications, where no tenant may be resolved, so it drops the scope and
 * states `tenant_id` from the notified user on the same chain, with
 * `user_id`.)
 *
 * (2026-10-16, story documents: **168 across 65 files**.
 * `Http/Controllers/NewsFileController` serves a document attached to a public
 * news story. A download link cannot send `X-Tenant`, so the organisation is
 * named in the address; the story lookup drops the scope and states
 * `tenant_id` from that organisation on the same chain, with
 * `publiclyListed()`, and refuses a host that resolved a different one.)
 *
 * (2026-10-14, statutory rules: **167 across 64 files**. Pension rates became
 * dated rows (`pension_rules`) with the same platform/organisation split as
 * `tax_brackets`: `Services/Payroll/PensionCalculator` reads the organisation's
 * rule, then the platform's (`whereNull('tenant_id')`), each stating the
 * predicate on its own chain as `TaxCalculator::effectiveBrackets` does;
 * `Http/Controllers/Api/V1/Payroll/PensionRuleController` lists the platform
 * rules beside the organisation's own; `TaxCalculator::basis()` reports which
 * ladder applied, with the same two predicates (1 -> 2).)
 *
 * (2026-10-14: **163 across 62 files**. `Services/Device/AdmsDeviceResolver`
 * finds the device a ZKTeco ADMS request speaks for: pre-authentication, by
 * serial, authenticated by the device's IP allowlist — the webhook policy for
 * token-less firmware. Earlier the same day the count had fallen to 162/61,
 * when `DeviceController::webhookEmployee()` moved onto `IdentityResolver`.)
 *
 * (2026-10-11: **163 across 61 files**. `Services/TenantAddressService` is the one
 * implementation behind the platform console's domain endpoints and the
 * organisation's own `PUT /settings/address`. Its single bypass loads a
 * tenant's latest subscription for the plan gate, stating `tenant_id` from
 * the tenant in hand on the same chain — the console asks about tenants
 * other than the current one, which is why the scope cannot answer.)
 *
 * (2026-10-07: **158 across 58 files**. The kiosk token lookup moved into
 * `KioskSession::resolveActiveByToken()` (audit N47): pre-authentication, the
 * token is the credential and names its own tenant, and it then makes that
 * tenant current. `KioskCheckInController`'s two bypasses, which restated
 * `tenant_id` from the session, became plain scoped queries: 159 - 2 + 1.)
 *
 * (2026-10-04: **159 across 58 files**. `Services/Auth/OrganisationFinder` reads
 * which tenants an email address belongs to, for "find my organisation" on the
 * apex login — pre-authentication, with no tenant resolved, cross-tenant by
 * design. It selects `tenant_id` alone from `users` and returns only each
 * tenant's subdomain and name, which are emailed to the address, never shown.)
 *
 * (2026-10-02, later: **158 across 57 files**. `DispatchWebhookJob::failed()` now
 * counts an exhausted delivery against its webhook (audit N18), so it looks the
 * webhook up the way `handle()` does — `tenant_id` from the job, stated in the
 * same statement.)
 *
 * (2026-10-02: **157 across 57 files**. `Support/AuditSubjects` names the actor
 * and subject of audit rows by public id (audit N12), including in the platform
 * audit view, which resolves no tenant. Its three lookups — users, their
 * employees, and the audited models — each drop the tenant scope and state
 * `tenant_id` in the same statement, taken from the audit row.)
 *
 * (2026-10-01, later: **154 across 56 files**. `DeviceController`'s three
 * identical per-vendor webhook employee lookups became one method, audit B9 —
 * no bypass removed in substance, two duplicate call sites gone.)
 *
 * (2026-10-01: **156 across 56 files**. Three left with dead code, audit B1/B2 —
 * `LoginAttemptService` (1, the whole file) and `HolidayService::getHolidays()` /
 * `isHoliday()` (one each), none of which had a caller.)
 *
 * (Corrected 2026-09-27: this said **157**, which was the figure before
 * `NotifyPayrollRunFailed` and `NotifyDeviceSyncFailed` joined the inventory on
 * 2026-09-25. The data below has summed to **159 across 57 files** since then, and
 * the root `CLAUDE.md` has said 159/57 throughout — so the docblock disagreed with
 * the array it introduces, in a file whose entire purpose is to be the one place
 * this number lives. `CODE-VS-DOCUMENTATION.md` had flagged it as deliberately
 * deferred because it sits in `api/`, outside that pass's write scope. Verified by
 * summing the array, not by grep.)
 *
 * What it does is make adding a bypass a deliberate act. `BelongsToTenant` is
 * fail-closed — no tenant context yields no rows — and that is the property the
 * whole product rests on. A bypass drops it. Most are legitimate: platform-admin
 * surfaces, pre-authentication lookups, global reference data, and queued jobs,
 * which run with no HTTP tenant context and must re-scope by hand.
 *
 * But **every one must re-apply a tenant predicate**, and nothing checked that
 * until now. One was measurably wrong and shipped — `EmployeeImporter::commit()`
 * de-duplicated on a caller-supplied `import_key` across every tenant, which was
 * a cross-tenant existence oracle and silent data loss in one (P0-1,
 * `audit/BASELINE.md` §11b, fixed in `TenantImportIsolationTest`).
 *
 * That defect entered the codebase the way the next one will: someone added a
 * bypass, it looked like the surrounding code, and no gate noticed. This file is
 * the gate. Adding a call site fails the suite until the count here is updated,
 * which forces someone to look at it and say why.
 *
 * ## When the test fails
 *
 * **A count went up.** Open the new call site. Ask the only question that
 * matters: does this query state `tenant_id` itself, or derive from a key that
 * is already tenant-owned? If yes, update the count. If no, you have found the
 * next P0-1.
 *
 * **A count went down, or a file vanished.** A bypass was removed — good. Update
 * the count so this file does not drift into fiction, which is the failure mode
 * §12b catalogues across seven documents.
 *
 * Counts are per file rather than per line on purpose: line numbers move with
 * every unrelated edit, and a check that cries wolf gets muted.
 *
 * ## Counted by the tokeniser, not by grep (2026-09-22)
 *
 * This file was generated from `grep -rEc 'withoutGlobalScopes?\(' app/`, and
 * that is a text search: it counts the same words written in a comment. Five of
 * the 161 it once summed to were comments, every one in a file whose docblock
 * explains why its bypass is safe. `Http/Middleware/EnsurePlatformContext.php`
 * is absent below for exactly that reason — it never held a bypass at all, only
 * a docblock mentioning one.
 *
 * Counting is now `countTenantScopeBypassCalls()` in the test beside this file,
 * which walks `token_get_all()` and skips T_COMMENT, T_DOC_COMMENT and string
 * literals. Regenerate with that, never with grep.
 *
 * Originally generated 2026-09-16; re-counted 2026-09-22.
 */
return [
    'Console/Commands/CreateAdminCommand.php' => 2,
    // ResetMfaCommand (2026-10-09): turns MFA off for an account no one in the
    // app can reset. Platform accounts have no tenant, so the scope cannot see
    // them; the query states `tenant_id` itself — the --tenant organisation's,
    // or NULL (platform accounts only) when none is named.
    'Console/Commands/RefreshTenantJourneysCommand.php' => 1,
    'Console/Commands/ResetMfaCommand.php' => 1,
    'Console/Commands/SyncDevicesCommand.php' => 1,
    'Http/Controllers/Api/V1/Admin/AdminDashboardController.php' => 3,
    'Http/Controllers/Api/V1/Admin/AdminDeviceCaptureController.php' => 1,
    // Platform-admin plan catalog. Both sites count subscriptions on one plan,
    // cross-tenant by intent, from a surface that runs with no tenant resolved
    // (EnsurePlatformContext) — where the fail-closed scope would return 0 for
    // every plan. Each states plan_id as its own predicate.
    'Http/Controllers/Api/V1/Admin/AdminPlanController.php' => 2,
    'Http/Controllers/Api/V1/Admin/AdminTenantController.php' => 16,
    'Http/Controllers/Api/V1/Admin/AdminTenantJourneyController.php' => 2,
    // Pre-authentication: the phone lookup and, since email sign-in codes, the
    // email lookup. Each states tenant_id from the resolved tenant on its own
    // chain, as AuthIdentifierResolver does for password sign-in.
    'Http/Controllers/Api/V1/Auth/OtpController.php' => 2,
    'Http/Controllers/Api/V1/Auth/PasswordResetController.php' => 2,
    // Two device lookups in resolveWebhookDevice() (token; serial + IP
    // allowlist) and, until 2026-10-14, one employee lookup in webhookEmployee(), which states
    // `tenant_id` from the authenticated device. The employee lookup was written
    // out three times, once per vendor handler, until audit B9 (2026-10-01) made
    // it one method: 5 -> 3, the same query at fewer call sites. 2026-10-14:
    // 3 -> 2, webhookEmployee() now goes through IdentityResolver, which states
    // `tenant_id` on its own queries (as the pull path always did). Later that
    // day the employee and punch steps moved to Services/Device/DevicePunchRecorder,
    // shared with ZKTeco ADMS; it has no bypass of its own.
    'Http/Controllers/Api/V1/Device/DeviceController.php' => 2,
    // The platform's pension rules (tenant_id NULL), listed beside the
    // organisation's own in Settings → Payroll (2026-10-14).
    'Http/Controllers/Api/V1/Payroll/PensionRuleController.php' => 1,
    'Http/Controllers/Api/V1/Payroll/TaxBracketController.php' => 1,
    // A public story's document (2026-10-16): the organisation is named in the
    // download address, and the lookup states its `tenant_id` and
    // `publiclyListed()` on the same chain. Refused when the host resolved a
    // different organisation.
    'Http/Controllers/NewsFileController.php' => 1,
    // AuthenticateApiKey (2026-10-09): the key lookup is pre-authentication and
    // keyed on the presented secret, as ScimAuth's is; the creator lookup
    // states `tenant_id` from the key it belongs to.
    'Http/Middleware/AuthenticateApiKey.php' => 2,
    'Http/Middleware/ScimAuth.php' => 1,
    'Http/Requests/Auth/LoginRequest.php' => 1,
    // Cross-tenant on purpose, and it states no `tenant_id` — the honest answer
    // to this file's own question. Device serial uniqueness is *global*, because
    // the webhook lookup it guards (`DeviceController::resolveWebhookDevice()`)
    // cannot state `tenant_id` and so cannot tell two tenants' identical serials
    // apart. A tenant-scoped check would leave exactly the ambiguity the index
    // exists to remove. It reads existence only — no row is returned, no field
    // read, and the message names nothing. BASELINE.md §11h.
    'Http/Requests/Device/Concerns/ValidatesSerialUniqueness.php' => 1,
    'Jobs/BackupTenantJob.php' => 3,
    'Jobs/DispatchWebhookJob.php' => 4,
    'Jobs/GenerateMonthlyInvoicesJob.php' => 2,
    'Jobs/HandleOverdueInvoicesJob.php' => 6,
    'Jobs/NotifyAnnouncementAudienceJob.php' => 1,
    'Jobs/NotifyExpiringTrialsJob.php' => 1,
    'Jobs/ProcessPayrollJob.php' => 2,
    'Jobs/RunDashboardDigestsJob.php' => 1,
    'Jobs/RunScheduledReportsJob.php' => 1,
    'Jobs/ScanMissingPunchesJob.php' => 1,
    'Listeners/PushDatabaseNotification.php' => 1,
    // Pre-authentication: the kiosk token (64 random hex, looked up by its
    // SHA-256 in the globally unique `token_hash` since 2026-11-09, and only
    // while the session is unexpired) is the credential and selects its own
    // tenant, which is refused if it differs from a tenant already resolved,
    // or is not active. A shared kiosk terminal has no login to name the
    // tenant otherwise (N47).
    'Models/KioskSession.php' => 1,
    'Models/PersonalAccessToken.php' => 1,
    'Models/Subscription.php' => 1,
    'Models/Tenant.php' => 5,
    'Notifications/Concerns/RespectsNotificationPreferences.php' => 1,
    'Services/Accounting/AccountingExportService.php' => 1,
    'Services/Admin/PlatformAnalyticsService.php' => 3,
    'Services/Admin/TenantJourney/JourneyCalculator.php' => 1,
    'Services/Analytics/BranchAnalyticsService.php' => 5,
    'Services/Analytics/DepartmentAnalyticsService.php' => 5,
    'Services/Analytics/ExecutiveDashboardService.php' => 17,
    'Services/Attendance/AttendanceEngine.php' => 7,
    // Retention sweep: deletes expired passkey challenges across every
    // organisation from the scheduler; selects and returns nothing.
    'Services/Attendance/Device/DeviceChallenges.php' => 1,
    'Services/Attendance/AttendanceImporter.php' => 1,
    'Services/Attendance/ConflictResolver.php' => 1,
    'Services/Auth/ActivationCodeService.php' => 1,
    'Services/Auth/AuthIdentifierResolver.php' => 7,
    // "Find my organisation" on the apex login (2026-10-04). Pre-authentication,
    // on the apex where no tenant resolves, and cross-tenant by its nature: the
    // question is which tenants an address belongs to. From `users` it selects
    // `tenant_id` only, for active accounts; the caller gets back each
    // operational tenant's subdomain and name and nothing else, and that goes to
    // the address by email — the endpoint answers every request identically.
    'Services/Auth/OrganisationFinder.php' => 1,
    'Services/Billing/BillingService.php' => 5,
    'Services/Dashboard/EmployeeDashboardService.php' => 1,
    // ZKTeco ADMS (2026-10-14). Pre-authentication, like the webhook lookup:
    // the firmware sends its serial and nothing else, so the serial selects a
    // `zkteco_adms` device and the device's IP allowlist authenticates the
    // request (fail-closed when empty). It states no `tenant_id` — the tenant
    // is what it finds out — and two rows for one serial authenticate neither.
    'Services/Device/AdmsDeviceResolver.php' => 1,
    // Webhook refusals traced to a device (2026-11-13). Pre-authentication,
    // after the token lookup above has already refused the call: a token this
    // device had before it was regenerated (found by a device id the rotation
    // itself stored), or the start of this device's token (hex only, one match
    // only). The tenant is what each finds out, so neither states `tenant_id`;
    // what they find is only ever written to that device's own trace.
    'Services/Device/WebhookRejections.php' => 2,
    // Feature control center (2026-10-28): an organisation's grants and
    // revokes, read for the tenant in hand, stating `tenant_id` on the chain.
    // Feature control console (2026-10-28): one organisation's overrides,
    // stating `tenant_id`; and per-feature counts across every organisation
    // for the overview, by intent.
    'Services/Features/FeatureControls.php' => 2,
    'Services/Features/FeatureGate.php' => 1,
    'Services/Holiday/HolidayService.php' => 3,
    'Services/Identity/EmployeeIntake.php' => 1,
    'Services/Identity/IdentityResolver.php' => 2,
    'Services/Import/EmployeeImporter.php' => 1,
    'Services/Leave/LeaveBalanceService.php' => 5,
    'Services/Leave/LeaveDayCalculator.php' => 1,
    'Services/Leave/SickLeaveTiers.php' => 2,
    'Services/Migration/WorkforceMigrationService.php' => 1,
    'Services/Onboarding/OrganizationProvisioner.php' => 2,
    'Services/Onboarding/ReadinessScorer.php' => 15,
    'Services/Payroll/AllowanceService.php' => 1,
    'Services/Payroll/OvertimeCalculator.php' => 1,
    'Services/Payroll/PayrollEngine.php' => 4,
    // The rule in force: the organisation's (`where tenant_id = X`), else the
    // platform's (`whereNull`) — the tax ladder's arrangement (2026-10-14).
    // rule()'s inForce(), and contractExemption()'s contract lookup, both
    // stating tenant_id (2026-11-09).
    'Services/Payroll/PensionCalculator.php' => 2,
    // Platform and organisation parameters in one chain, each owner stated (2026-10-27).
    'Services/Payroll/StatutoryRules.php' => 1,
    // rowsInForce(): the organisation's ladder, the type's, then every type's,
    // each stating tenant_id or whereNull (2026-10-27; was 2 with basis()).
    'Services/Payroll/TaxCalculator.php' => 1,
    'Services/Report/ReportEngine.php' => 4,
    // Get help (2026-10-29): the console reads requests organisations passed
    // to ETHR, from the platform host. The list, its counts and the lookup of
    // one request read escalated requests across every organisation by
    // intent (one builder); the list's requester derives from the request's
    // own key, and their employee (for the name) from the user's own key;
    // messages state the request's `tenant_id`; the people a request names
    // state its `tenant_id` or NULL (ETHR's platform accounts), and their
    // employees its `tenant_id`; the platform admins told of a request state
    // `tenant_id` NULL.
    'Services/Support/PlatformSupportInbox.php' => 7,
    // The organisation's dated profile: read, assigned, corrected (2026-11-09).
    'Services/Tenancy/OrganisationProfile.php' => 4,
    'Services/Tenancy/ProfileContext.php' => 1,
    'Services/TenantAddressService.php' => 2,
    'Services/UserProvisioningService.php' => 1,
    'Services/Webhook/WebhookDispatcher.php' => 1,
    'Support/AuditSubjects.php' => 3,
    'Support/EmployeeGaps.php' => 1,
    'Support/TenantRecipients.php' => 1,
];
