# ETHR — Global Development Rules (v2.0)

> **The model-routing and agent-execution policy that opened this file moved to
> [`MODEL-ROUTING.md`](MODEL-ROUTING.md) on 2026-10-01** (audit D8): model routing, task
> decomposition, context management, response policy, large refactors, the build lifecycle,
> the completion report and the auto-resume protocol. What remains here is the conventions.

# ========================================================
# LOCAL DEVELOPMENT POLICY (NON-NEGOTIABLE)
# ========================================================

ETHR is developed entirely within the local workspace.

The local filesystem is the ONLY source of truth.

**Superseded 2026-08-29 — Git IS in use on this project.**

This section previously read "Ignore ALL Git-related functionality" and listed
every Git command as forbidden. That was never true of the repository and had
become actively misleading:

- The project is a Git repository with a GitHub remote
  (`syntax-ict/Ethr.et`), 40+ branches, and a full commit history.
- **This same file** defines a Commit Convention (see below) with required
  `type(scope):` prefixes — a rule that cannot be followed by anything that is
  forbidden to commit.
- The owner directed branch, commit and merge work explicitly on 2026-08-29.

Keeping a "NON-NEGOTIABLE" ban next to a commit-message standard meant every
session had to pick one and guess. The ban is the half that was wrong, so it is
the half that goes.

**What survives from the original intent, because it was correct:**

- The local filesystem is the source of truth for *what the code does*. Never
  infer completeness from commit messages, branch names or documentation — read
  the code. (See the Enterprise Codebase Audit Protocol below.)
- Git is not a substitute for verification. A green commit is not a passing
  gate; run `bash scripts/gates.sh`.
- Do not block on the developer to commit, push or merge. Continue from the
  current working-tree state.

**Working rules now:**

- Commit logically separated slices; follow the Commit Convention below.
- Never commit directly to `main` — branch, then merge with `--no-ff` so a
  change set has one revert point.
- Push only when the owner asks. `origin` is a shared remote, and this
  environment has no non-interactive credentials for it.

# Development Priority

Always work in this order:

1. Security (tenant isolation, auth, encryption)
2. Data integrity (validation, constraints, audit trails)
3. Backend (migrations, models, services, controllers)
4. API (FormRequests, Resources, Policies)
5. Tests (unit, feature, integration)
6. Frontend (types, hooks, components, pages)
7. Performance (indexes, caching, eager loading)
8. Documentation

Never implement frontend before backend contracts exist.

Never implement a feature without writing its tests in the same slice.

---

## Identity

**ETHR** — Ethiopian Workforce Operating System
Enterprise-grade, multi-tenant, offline-first HCM SaaS for Ethiopian organizations.

---

## Stack (v1.0 — Locked)

> **This table describes the VPS-era v1.0 stack, and four of its rows are no
> longer what ships.** It is kept because it is the locked v1.0 specification,
> not because it is a current inventory. What actually changed:
>
> | Row | Status |
> |---|---|
> | Cache / Queue — Redis 7+ | **Not used in production.** `archive/migration/SHARED_HOSTING_AUDIT.md` §B removed Redis for the shared-hosting target; the queue runs on the `database` driver. Coupling is configuration-only — `audit/BASELINE.md` §6 found no application code calling Redis. |
> | Horizon | **Removed entirely**, not merely undeployed — `cdf85d1`. It is absent from `composer.json` and `composer.lock`, and the lockfile carries zero hard `ext-pcntl`/`ext-posix` requires (re-verified 2026-09-18). The old reason given here — that it *would* abort `composer install --no-dev` — described a dependency that no longer exists; `BASELINE.md` §15 row 6 had recorded the resolution while §3a still read as live. |
> | Real-time — Reverb | **Not deployed.** `BROADCAST_CONNECTION=null` in production. *(Corrected 2026-09-27: this said `log`. On the Bronze target `log` is forbidden, not merely imprecise — it writes a line per broadcast against a fixed 5 GB quota shared with the database and every uploaded document, and a full quota fails writes while reads keep succeeding. `config/broadcasting.php:40` defaults to `null`, `api/.env.shared-hosting.example:105` sets `null`, and `BroadcastConnectionConfigTest` pins the unset case. Several HISTORICAL documents still say `log` and are left as written — they record what was decided in August, and `MIGRATION_STATE.md:2519` already discusses the discrepancy.)* |
> | File Storage — MinIO | **Not deployed** for the shared-hosting target; the `local` disk serves documents through signed `temporaryUrl()` routes. |
>
> `Infrastructure` likewise still says "Ethiopian VPS"; the production target is
> Ethio Telecom shared hosting under Plesk. The VPS assets are kept only until
> that cutover is verified — see `deployment/GATE-0-RESULT.md`.

| Layer | Technology | Notes |
|---|---|---|
| Backend | Laravel 12, PHP 8.3 | Sanctum; Reverb is installed but off in production (see the banner above) |
| Database | MariaDB 10.11 | SQLite in-memory for tests |
| Cache / Queue / Session | `database` driver | No Redis, no Horizon; the queue is drained over HTTP by the GitHub Actions cron caller |
| Frontend | Next.js 16, React 19, TypeScript strict | Tailwind CSS 4, shadcn/ui |
| Forms | React Hook Form + Zod | Server + client validation |
| Data Fetching | TanStack Query v5 | Optimistic updates per policy |
| Tables | TanStack Table v8 | Enterprise DataTable foundation |
| File Storage | Local disk (`FILESYSTEM_DISK=local`) | MinIO until 2026-09-30; shared hosting has no object store |
| Real-time | Reverb (WebSocket), **opt-in** | Off in production (`BROADCAST_CONNECTION=null`); the client only connects when `NEXT_PUBLIC_REVERB_APP_KEY` is set, else notifications poll |
| Mobile | PWA (v1.0) | Flutter deferred to v2.0 |
| Testing | Pest (PHP), Vitest (TS), Playwright (E2E) | Contract tests via OpenAPI types |
| Infrastructure | Plesk shared hosting: Apache + PHP-FPM, MariaDB | Docker/Nginx/Supervisor described the VPS target; see *Deployment Compatibility* below |
| PDF | DomPDF | Payslips, reports |
| SMS | Interface-based | One configuration-driven HTTP gateway set up in the platform console (`/admin/sms`), `.env` as fallback, log in development — see [`operations/SMS-DELIVERY.md`](operations/SMS-DELIVERY.md). No SMPP |

**Rule:** No paid API dependencies. Everything self-hosted or free-tier.

---

## 15 Non-Negotiable Conventions

These are hard constraints on every slice. No exceptions.

| # | Convention | Detail |
|---|---|---|
| 1 | Tenant isolation | `tenant_id` on all scoped tables. `BelongsToTenant` trait with a **fail-closed** global scope (no tenant context applies `whereRaw('0 = 1')`, so absence yields no rows rather than all rows). `TenantIsolationTest` validates every model — run by `./scripts/gates.sh`, **and by CI, which calls that same script** *(corrected 2026-09-22: this said "not by CI, which does not exist yet"; CI has been green since run #66 on 2026-09-16)*. Every `withoutGlobalScope` bypass must re-apply a tenant predicate; **206 sites across 80 files** do *((((2026-12-05, a double tap at check-out: 206/80 when `AttendanceEngine::findSameMinuteCheckOutByKey()` joined, finding the record whose punch log holds a retried same-minute check-out's key (AR-DAY-16), stating `tenant_id` and `employee_id` from the punch as `findByRejoinKey()` does. 2026-12-04, announcement reach: 205/80 when `Announcement::audienceOf()` took over the job's audience lookup and `NotifyAnnouncementAudienceJob` lost its users bypass; the audience is now read under the tenant scope with `tenant_id` stated, and the job keeps only its root lookup. 2026-12-01, estimated feasts: 206/80 when `HolidayService::autoDetect()` began looking for a row of the same name within ten days of an estimated feast's computed date, so a feast HR moved is not made again beside the moved one (LVR-DAYS-10); the read states `tenant_id` on its own chain. 2026-11-23, one recipients lookup: 205/80 when the four listeners that each wrote "this organisation's users holding these roles" went and `Support/TenantRecipients` joined, dropping only the `tenant` scope and stating `tenant_id` from the caller's device or payroll run. 2026-11-21, device capture export: 208/83 when `Admin/AdminDeviceCaptureController` joined, one terminal found by its public id on the platform console to hand over its redacted inbox; the inbox is read with `tenant_id` and `device_id` stated. 2026-11-18, break rejoin: 207/82 when `AttendanceEngine` gained `rejoinTarget()` and `findByRejoinKey()`, each stating `tenant_id` and `employee_id`); 2026-11-13, webhook refusals: 205/82 when `Services/Device/WebhookRejections` joined with two — a refused terminal call is traced to the device it was meant for, by the hash of a token that device had before it was regenerated or by the start of its token cut off by a short address field (hex only, one match only); the tenant is what each finds out, so neither states `tenant_id`, and what they find is written only to that device's own trace. 2026-11-11, one employee identity: 203/81 when `Services/Identity/EmployeeIntake` joined — before a directory's login (SCIM, SSO) is put on an existing employee it asks whether that employee already has one, stating `tenant_id` and `employee_id` from the employee in hand and returning only whether a row exists; the gateway is handed its tenant and does not lean on the resolved one, because no tenant or the wrong one would both read as "no login". 2026-11-09, first-payroll checklist: 202/80 when `ReadinessScorer` gained four checks — the organisation's own tax ladder or pension rule in force, a leave type below the law, a linked biometric device — each stating `tenant_id` from the scored tenant. 2026-11-09, layered settings resolver: 198/80 when `Services/Tenancy/ProfileContext` and `OrganisationProfile` joined — an organisation's dated profile (type, sector) read and written for the organisation in hand, each stating `tenant_id` — and `PensionCalculator` gained the contract lookup for `pension.applies_to`, stating `tenant_id` and `employee_id` from the employee in hand. 2026-11-06, cross-method day: 192/78 when `AttendanceEngine::findJustClosed()` joined — a departure reported by a second method is found by the person and a five-minute window, stating `tenant_id` on the same chain. 2026-11-06, tenant journey: 191/78 when the console's journey view joined: `JourneyCalculator`, its two controller reads and its refresh command each state `tenant_id` or return counts, `Subscription::latestForTenant()` took over the body of `AdminTenantController::latestSubscription()`, and `EmployeeGaps` gained the bank-account subquery that read every employee as missing one on the platform host. 2026-11-06, A-Z review E-08: 186/73 when `Services/Leave/SickLeaveTiers` joined with two: sick leave under Art. 85 takes its pay tier from each day's place in a twelve-month period, asked by payroll with no tenant guaranteed and by the leave request; it reads the organisation's Art. 85 leave types and the person's requests of them, each stating `tenant_id` from the employee in hand. 2026-11-05, A-Z review H-09: 184/72 when `Tenant::billingOnly()` began asking whether a suspended organisation still owes a bill, from `ResolveTenant` before any tenant is set, stating `tenant_id` from the tenant in hand and returning only whether a row exists. 2026-11-04, A-Z review H-02: 183/72 when `AdminTenantController::markInvoicePaid()` began putting a past-due subscription back to active once nothing is 30 days overdue, on the platform host, in one statement stating `tenant_id` from the organisation in the route on the subscription and its invoice subquery. 2026-11-04, A-Z review D-06: 182/72 when `AttendanceEngine::processBreak()` began finding a resent break punch by its key among the person's records for the day, from device ingestion where no tenant may be resolved, stating `tenant_id` and `employee_id` from the punch's own input. 2026-10-30, onboarding review: 181/72 when `Models/Tenant.php` gained two: a trial is named in public only once it holds `PUBLIC_MIN_EMPLOYEES` people, counted from pages that resolve no tenant, correlated on `employees.tenant_id = tenants.id` in the scope and keyed on the tenant in hand in the row twin, returning a count only. 2026-10-30, analytics periods: 179/72 when `ExecutiveDashboardService::countedRuns()` began choosing payroll runs by the middle day of their period, reading the overlapping runs and then the chosen ids, each stating `tenant_id`. 2026-10-29, analytics figures: 178/72 when `ExecutiveDashboardService`'s six payroll run lookups became one `countedRuns()` and its attendance rate's two record queries became one `attendedShare()`, each stating `tenant_id` on the same chain. 2026-10-29, get help: 184/72 when `Services/Support/PlatformSupportInbox` joined with seven: the platform console reads support requests organisations passed to ETHR, from the platform host. The list, its counts and the lookup of one request share one builder that reads escalated requests across every organisation by intent; the requester derives from the request's own key and their employee from the user's; messages state the request's `tenant_id`; the people a request names state its `tenant_id` or NULL for ETHR's own accounts, and their employees, where names are read, its `tenant_id`; the super admins told of a request state `tenant_id` NULL. 2026-10-28, feature control console: 177/71 when `Services/Features/FeatureControls` joined with two: one organisation's overrides read on the platform host, stating `tenant_id` from the organisation in the route, and per-feature counts across every organisation for the console overview, by intent. 2026-10-28, feature control center: 175/70 when `Services/Features/FeatureGate` joined: it reads an organisation's feature grants and revokes for the tenant in hand, which the platform console and queued jobs ask about with another or no tenant resolved, stating `tenant_id` on the same chain. 2026-10-27, statutory parameters: 174/69 when the payroll engine's constants became dated rows scoped by organisation type — `Services/Payroll/StatutoryRules` joined, reading the platform's rows and the organisation's own in one chain, each owner stated, and `TaxCalculator` lost one, its `basis()` now reporting what the single ladder lookup found. 2026-10-26, in-person activation: 174/68 when `Services/Auth/ActivationCodeService::purge()` joined — the scheduler's sweep of activation codes a month after they expired, across every organisation, which reads and returns nothing. 2026-10-26, address rename: 173/67 when a tenant admin became able to rename the organisation's address and the old name was kept in `tenant_subdomain_aliases` — `Models/Tenant.php` gained two (the pre-resolution lookup of a retired name, keyed on the slug like the subdomain lookup beside it, and the list of an organisation's retired names, stating `tenant_id`), `TenantAddressService` one (taking a retired name back, stating `tenant_id`), and `SubdomainCheckController` lost its one to `Tenant::slugAvailableFor()`, which reads deleted tenants through `withTrashed()`. 2026-10-25, registered phones: 171/67 when `DeviceChallenges::purge()` joined — the scheduler's sweep of expired passkey challenges across every organisation; it reads and returns nothing. 2026-10-24, readiness: 170/66 when `ReadinessScorer` began reading the attendance settings to count self-service punching as a source, stating `tenant_id` from the scored tenant. 2026-10-24, web push: 169/66 when `Listeners/PushDatabaseNotification` joined — it asks whether a notified user has a push subscription from inside queued notifications, where no tenant may be resolved, and states `tenant_id` from the user on the same chain. 2026-10-16, story documents: 168/65 when `NewsFileController` joined — the public copy of a public story's PDF; the organisation is named in the download address, and the lookup states its `tenant_id` and `publiclyListed()` on the same chain. 2026-10-14, statutory rules: 167/64 when pension rates became dated `pension_rules` rows — `PensionCalculator` reads the organisation's rule then the platform's, `PensionRuleController` lists the platform rules beside the organisation's own, and `TaxCalculator::basis()` reports which ladder applied; each states `tenant_id` (or `whereNull`) on its own chain, as the tax ladder lookup does. 2026-10-14, later still: 164/62 when sign-in codes by email joined — `OtpController` looks the address up by `email_normalized`, pre-authentication like its phone lookup and stating `tenant_id` from the resolved tenant on the same chain, as password sign-in's `AuthIdentifierResolver::byEmail` does. 2026-10-14, later: 163/62 when `Services/Device/AdmsDeviceResolver` joined — ZKTeco ADMS sends only its serial, so the serial selects a `zkteco_adms` device and the device's IP allowlist authenticates the request, fail-closed; it states no `tenant_id` because the tenant is what it finds out. 2026-10-14: 162/61 when `DeviceController::webhookEmployee()` moved onto `IdentityResolver`, which states `tenant_id` on its own queries — the webhook now resolves a device user id the way the pull path always did. 2026-10-11: 163/61 when `Services/TenantAddressService` joined — one implementation behind the console's domain endpoints and the organisation's own `PUT /settings/address`; its bypass loads a tenant's latest subscription for the plan gate, stating `tenant_id` from the tenant in hand on the same chain. 2026-10-09, later: 162/60 when `Console/Commands/ResetMfaCommand` joined — `ethr:reset-mfa` turns MFA off for an account no one in the app can reset, a platform super admin or a tenant's only admin; it states `tenant_id` itself, the named tenant's or NULL for platform accounts. 2026-10-09: 161/59 when `Http/Middleware/AuthenticateApiKey` began accepting console API keys — the key lookup is pre-authentication keyed on the presented secret, like `ScimAuth`'s, and the creator lookup states `tenant_id` from the key. 2026-10-08: 159/58 when the platform console began confirming invoice payments (`AdminTenantController::markInvoicePaid`, behind `admin.manage`; it states `tenant_id` from the tenant named in the route, audit N94). 2026-10-07: 158 when the kiosk token lookup moved into `KioskSession::resolveActiveByToken()` — pre-authentication, the token names its own tenant, which a shared kiosk on a single host has no other way to say — and `KioskCheckInController`'s two bypasses became plain scoped queries (audit N47). 2026-10-04: 159/58 when `Services/Auth/OrganisationFinder` joined — "find my organisation" on the apex login, pre-authentication and cross-tenant by design; it selects `tenant_id` alone from `users` and returns only each tenant's subdomain and name, emailed to the address (audit N40). 2026-10-02, later: 158 when `DispatchWebhookJob::failed()` began counting an exhausted delivery against its webhook — audit N18 — stating `tenant_id` like `handle()`. 2026-10-01: 159/57 until three left with dead code — audit B1/B2; then 156 → 154 when `DeviceController`'s three identical webhook employee lookups became one method — audit B9; 2026-10-02: 157/57 when `Support/AuditSubjects` began naming audit actors and subjects by public id — audit N12 — each of its three lookups stating `tenant_id` from the audit row)*, and `tests/Feature/Security/TenantScopeBypassInventoryTest.php` **pins that inventory per file and fails when a count moves** *(corrected 2026-09-22: this said "~147 sites do, nothing enforces it" — the count was stale and the enforcement exists. First re-measured as 161/55, then **corrected to 156/54 the same day**: that count came from `preg_match_all` over raw text, which counted five docblock mentions of `withoutGlobalScopes()` as bypasses. The overcount is a constant +5 predating the first pin — measured against pin commit `21746a9`, the originally-recorded 156 was 151 real plus those same 5 comments — so the five bypasses added between 09-16 and 09-18 were real. Counting is now tokenised, so a comment cannot trip a security gate)*. Note what the pin does and does not buy: it makes adding a bypass a deliberate act. It does not audit the ones already there. |
| 2 | UTC storage | Store all timestamps in UTC. Display in EAT (Africa/Addis_Ababa, UTC+3). Ethiopia does not observe DST — the +3 offset is constant. |
| 3 | Integer currency | ETB stored as `BIGINT` minor units (cents). Never use `FLOAT` or `DECIMAL`. Format: `X,XXX.XX ETB`. Use `formatETB(cents)` helper everywhere. |
| 4 | ULID public IDs | `BIGINT` auto-increment PK (internal). `CHAR(26)` ULID `public_id` (API-facing). Never expose numeric PK in any API response. |
| 5 | Immutable audit log | Append-only `audit_log` table for all sensitive operations. `AuditLog::record()` helper. Never update or delete audit records. |
| 6 | FormRequest validation | All validation in dedicated `FormRequest` classes. No inline `$request->validate()`. **Enforced 2026-09-25** by `tests/Feature/Security/ControllerValidationConventionTest.php`, which tokenises all 105 controllers. It found **one** violation — `ShiftRotationController::preview()`, out of 305 validation sites — now moved to `PreviewShiftRotationRequest`. A lone exception in an otherwise uniform codebase is invisible to review, which sees one file at a time. Be exact about what the gate buys: it asserts no controller validates inline. It does **not** assert every endpoint *has* a FormRequest — a controller that validates nothing passes cleanly — because that needs the route surface, which is a different test and is not written. |
| 7 | Policy authorization | No unprotected endpoints. Use `$user->hasPermission()` not `$user->role ===`. **Corrected and enforced 2026-09-25** by `tests/Feature/Security/ControllerAuthorizationInventoryTest.php`. The old wording — *"every controller action authorized via `Policy` or `Gate`"* — described neither the codebase nor, for most of the exceptions, what it should be doing. Measured across all **313** controller actions reachable from `routes/api.php`: **228** call `Gate::authorize` / `$this->authorize` / `abort_unless` inline, **14** reach a guard through a same-class private helper that throws (`ExecutiveDashboardController`, `AlertThresholdController`, `DashboardDigestController`, `AdminTenantController::exitImpersonation`), **1** is authorized solely by a `FormRequest::authorize()` (`UserController::store`), and **70** contain no authorization construct at all — **35** inside the `auth:sanctum` group and **35** outside it. A sweep written from the literal wording would report all 70 as violations and be ignored, which is why none existed before. Every one of the 70 is pinned with a reason in `tests/Feature/Security/routes-without-authorization.php`; the 35 authenticated ones were read individually and each narrows to the caller's own rows via `$request->user()` or is tenant-wide on purpose (the staff directory, the announcement list), and the 35 public ones are pre-authentication surfaces whose presented secret or route middleware is the authority — stated, **not** individually audited, and the file says so. Same bargain as Convention #1: the pin makes an unguarded endpoint a deliberate act; it does not audit the ones already there. Two traps it encodes: `FormRequest::authorize()` returning `return true;` is **not** an authorization check, and **17** of them carry a trailing `// Gate::authorize(...) runs in the controller.` comment, so a text-matching triviality test excuses seventeen endpoints — detection is tokenised. The sweep found one real defect, fixed in the same pass: `AnnouncementController::show()` applied neither of the scopes its own `index()` applies, so any authenticated user holding a `public_id` could read an unpublished draft. |
| 8 | RFC-7807 errors | All API errors return `{ type, title, status, detail, errors? }` as `application/problem+json`. |
| 9 | i18n keys only | No hardcoded strings. Translation keys for all user-facing text. Ship `en` + `am` + `om` (Afaan Oromoo since 2026-11-02); `ti`, `so`, `sid` are stubs marked `coming_soon`. The shipped list is `supportedLocales` (`status: "available"`) on the frontend and `App\Support\Locales::SHIPPED` on the backend — never restate it as a literal. |
| 10 | Idempotency keys | All write operations on attendance, payroll, and field data require `Idempotency-Key` header. Replay returns `was_duplicate: true`. |
| 11 | Payroll audit trail | Every `PayrollEntry` must store a `calculation_log` JSON with the full pipeline trace: inputs, intermediate values, applied rules, and outputs at each step. Immutable after approval. |
| 12 | Semantic color tokens | Never use Tailwind color values directly. Always reference semantic CSS variables (`--color-surface-primary`, `--color-text-secondary`). |
| 13 | QueryBoundary pattern | Every data-fetching component must handle all four states: loading (skeleton), empty (CTA), error (retry), success (data). Use `<QueryBoundary>` wrapper. |
| 14 | Soft delete policy | Follow the entity-level soft delete policy in this document. Never hard-delete employees, attendance, payroll, or audit logs. |
| 15 | File content verification | After upload, verify file magic bytes match declared content-type. Strip EXIF from images. |

**Closed lists have one home.** A choice the code branches on — gender, marital status, relationship, education level, nationality status — is a PHP enum in `api/app/Enums/` validated with `Rule::enum()`, and one module in `src/src/lib/options/` that the forms, reports and labels all read. Never write `in:single,married,...` or a list of `<SelectItem>`s again. `Scramble` carries the enum into `generated.ts`, and `lib/options/contract.ts` fails to compile when a list drifts from it. A new value needs its label key in `en`, `am` and `om`: `src/test/option-lists.test.ts` checks every value, because the i18n gate cannot see a key built in a function. Open lists that grow (regions, towns, banks) are rows in `reference_items` instead (BASELINE §25z).

> **Two things learned writing that gate, both worth more than the gate.**
>
> **The check is tokenised, and the first draft was wrong.** It matched any
> `->validate(` and immediately flagged `QrAttendanceController:84` — which is
> `$this->qrService->validate($token)`, a domain service with a method of that name,
> in a controller already using a FormRequest correctly. The receiver separates them:
> `$request->validate(` has a **variable** two tokens back, `$this->qrService->validate(`
> has a **property name**. Narrowed to that, it catches a request under *any* variable
> name — which plain `grep '$request->validate('` does not — and leaves services alone.
> A gate whose first finding is wrong is a gate people route around.
>
> **The grep that opened the investigation missed a case the tokeniser caught.** That is
> the same lesson the tenant-scope inventory records at a different scale: text matching
> cannot tell code from a comment, a string, or a similarly-named method.
>
> The sweep also asserts it scanned **more than 50 files** and that a specific known
> controller is among them. Without that, a broken directory walk would report the
> convention as held while checking nothing — which is exactly how `vendor/bin/pest`
> collected 21 of 132 classes and exited 0 green.

---

## Soft Delete Policy

| Entity | Strategy | Reason |
|---|---|---|
| Employees | Soft delete | Legal requirement to retain records |
| Attendance Records | Never delete | Audit requirement |
| Payroll Entries | Never delete | Financial audit requirement |
| Payroll Runs | Never delete (can void) | Financial audit requirement |
| Leave Requests | Soft delete | Historical reference |
| Departments | Soft delete | Historical employee assignments |
| Branches | Soft delete | Historical attendance records |
| Positions / Grades | Soft delete | Historical employee assignments |
| Documents | Soft delete | May be referenced in legal/payroll |
| Shifts | Soft delete | Historical attendance matching |
| Devices | Soft delete | Sync log references |
| Notifications | Hard delete after 90 days | Storage management |
| Audit Logs | Never delete | Compliance requirement |
| Webhook Deliveries | Hard delete after 30 days | Storage management |
| Import staging data | Hard delete 30 days after its last activity | Temporary data; seven days from staging until 2026-11-10, which deleted lists still under review |
| **An organisation that has left** | Erased by owner action, at least 30 days after it was deleted | The one exception to every *Never delete* row above, and only for an organisation that is cancelled and deleted: the DPA promises its data is destroyed at the end of the contract (Proclamation 1321/2024 Art. 50). `audit_log`, `invoices`, `subscriptions`, the address aliases and a tombstone `tenants` row stay. `App\Services\Tenancy\OrganisationErasure`; [`operations/TENANT-DELETION.md`](operations/TENANT-DELETION.md) |

> **NO SUCH RULE EXISTS — measured 2026-09-22.** This line read *"Enforce via a
> custom PHPStan rule that checks all models against this table."* There is none:
> `api/app/Rules/` holds four Laravel **validation** rules (`Base64Image`,
> `ExternalUrl`, `PasswordPolicy`, `VerifyFileContent`) and no PHPStan rule, and
> `api/phpstan.neon` declares no `rules:` or `services:` section, so nothing
> custom is registered with PHPStan at all.
>
> What actually stands in is `tests/Feature/SoftDeletePolicyTest.php`, with **four
> tests against a fifteen-row table**: employee document, grade, shift, leave
> type. Three map to rows above (Documents, Positions/Grades, Shifts); **"leave
> type" is not a row in this table at all** — the table says *Leave Requests*.
> Eleven entities, including every "Never delete" row that carries the financial
> and audit requirements, are unenforced.
>
> **Partly closed 2026-09-25 — the second option was taken.** `SoftDeletePolicyTest`
> now also reflects over **every row's model** and pins whether it carries
> `SoftDeletes`, so the table and the code cannot drift apart silently. Measured
> when written: **every row already matched**. The value is not that it found a
> defect — it is that changing one is now a deliberate act.
>
> **Be exact about what that buys, because a green run is easy to over-read.** It
> asserts model *configuration*, not behaviour: absence of `SoftDeletes` on a
> "Never delete" row means a `delete()` would be permanent, **not** that nothing
> calls one. Proving that needs the route surface, which is a different test and is
> not written. The four HTTP tests still cover four rows behaviourally.
>
> **That row is now pinned — 2026-09-25, and behaviourally rather than by trait.**
> `tests/Feature/DataRetentionSweepTest.php` drives `CleanupExpiredDataJob` and
> asserts the 90-day cut, **including the boundary**: the job compares with `<`,
> so a notification exactly 90 days old survives, and a test that only checked
> 91 and 1 would pass just as happily against `<=` — which deletes a day early,
> silently, and is noticed only by whoever needed the record.
>
> It still has no Eloquent model (`app/Models/` has `NotificationPreference` and
> nothing mapping the `notifications` table, which Laravel serves through
> `DatabaseNotification`), so `SoftDeletePolicyTest`'s reflection cannot reach
> it. That is why this row needed a different kind of test rather than a
> widened one.
>
> **Webhook Deliveries — hard delete after 30 days** was equally unasserted and
> is covered by the same file, same boundary treatment. Of the three retention
> rows `CleanupExpiredDataJob` implements, only *Import staging* had a test
> (`MigrationWorkspaceTest`). The clock is frozen in those tests deliberately:
> the job calls `now()` after the test does, so on a live clock the boundary row
> is fractionally too old and gets deleted — an intermittent red for a reason
> that is not the code's.
>
> The original note read *"this table is a convention, not a control"*, and offered
> three ways out: build the PHPStan rule, widen the test, or stop claiming
> enforcement. It is kept in spirit because the reasoning still holds — **a
> documented control nobody runs is worse than an admitted gap, because it stops
> people looking.** That is why the two limits above are stated rather than left for
> someone to discover.

---

## Optimistic UI Policy

| Action | Optimistic? | Reason |
|---|---|---|
| Mark notification as read | Yes | No downstream effects |
| Toggle sidebar state | Yes | UI-only |
| Edit employee profile fields | Yes (with rollback) | Low-risk, high-frequency |
| Change department/branch | Yes (with rollback) | Org change, reversible |
| Check in attendance | Yes (with rollback) | User expects instant feedback |
| Approve leave request | No | Has payroll/balance implications |
| Run payroll | No | Irreversible financial operation |
| Delete any entity | No | Destructive action |
| Transition employee status | No | Has cascading effects |
| Process bulk import | No | Complex, needs server validation |

For optimistic actions: show success immediately, display "Undo" toast with 5-second window, rollback on server error.

---

## Rate Limiting Policy

| Endpoint | Limit | Reason |
|---|---|---|
| `POST /auth/login` | 5/min per IP | Brute force prevention |
| `POST /auth/otp/request` | 3/min per phone | SMS cost control |
| `POST /payroll/process` | 2/hour per tenant | Expensive operation |
| `POST /employees/import/*` | 5/hour per tenant | Resource intensive |
| `GET /dashboard/*` | 30/min per user | Heavy queries |
| `POST /reports/generate`, `POST /reports/export` | 20/min per user | Each run reads a period of attendance or payslips and may render a file |
| `POST /webhooks/*/test` | 10/hour per tenant | Abuse prevention |
| All write endpoints (trial) | 60/min per tenant | Trial tier |
| All write endpoints (paid) | 300/min per tenant | Paid tier |
| All read endpoints (trial) | 120/min per tenant | Trial tier |
| All read endpoints (paid) | 600/min per tenant | Paid tier |

All throttled responses must include `Retry-After` header.

---

## Visual Identity (ETHR Design System)

### Colors

```
Primary:          #0F4C75   ETHR Blue — buttons, links, the tile
Midnight:         #0A2540   Sidebar, text, hover, dark surfaces
Accent:           #E8A838   Sunrise — highlights, badges (never text on white)
Paper:            #F7F5F0   Marketing ground only; data screens stay white
Success:          #047857   Green
Warning:          #92400E   Amber
Destructive:      #B91C1C   Red
Neutral 50:       #F8FAFC   Secondary surface
Neutral 100:      #F1F5F9   Soft fills
Neutral 200:      #E2E8F0   Borders
Slate:            #475569   Secondary text
Midnight:         #0A2540   Primary text
```

The full palette, with contrast figures, is in [`brand/README.md`](brand/README.md).

### Typography

```
Display:          Manrope (headings and dashboard figures)
Body/Interface:   Inter
Amharic:          Noto Sans Ethiopic (self-hosted, fetched only when an Ethiopic glyph is shown)
Monospace:        the system monospace face, with tabular-nums
                  (employee codes, amounts, timestamps)
```

JetBrains Mono is still named first in the `--font-mono` stack but nothing loads it, and the frontend upgrade plan (decision 3) decided not to. What is loaded is in `src/src/app/root-shell.tsx`; the full tables (type scale, spacing, touch targets, shadows, radius) are in [`DESIGN_SYSTEM.md`](DESIGN_SYSTEM.md) and the values are `@theme` in `src/src/styles/globals.css`.

### Spacing, Radius, Elevation

Tailwind's 4px scale, plus the rhythm tokens `p-page`, `space-y-section`, `gap-stack`, `gap-inline`, `h-row-compact` (36px), `h-row-comfortable` (48px) and `min-h-touch` (**44px**, below `sm` on every `Button`). Radius is 4, 6, 8 and 12px (`rounded-sm` to `rounded-xl`) and `rounded-full`. Shadows are the Tailwind scale, coloured per theme by `--shadow-color`. Do not copy these values into a component; use the utility.

### Signature Element

Ethiopian geometric textile motif (tilf/tibeb pattern), drawn in CSS: a subtle 2px strip at the sidebar footer (the sidebar foreground and Sunrise), a band at the bottom of the auth layout and a stripe above the organisation portal footer. This single cultural element makes the product unmistakably Ethiopian. Marketing dividers and a payslip border were not found in the code.

---

## Semantic Color Tokens (CSS Variables)

The tokens are declared in `src/src/styles/globals.css`, once per theme: `:root` (light), `.dark` and `.high-contrast`. **That file is the source; this section deliberately does not copy it**, because a copied block drifted (it said `[data-theme="dark"]` and a dark blue the code had already replaced). Each token is `--name` in the theme and `--color-name` in `@theme`, so the utilities are `bg-surface-secondary`, `text-text-secondary`, `border-border-default`, `bg-brand-accent`, `text-status-error` and so on.

Facts worth remembering:

- **The theme is a class on `<html>`** (next-themes, `attribute="class"`, themes `light`, `dark`, `high-contrast`), not `data-theme`. `@custom-variant dark (&:where(.dark, .dark *))` makes `dark:` utilities follow the picker rather than the OS, and they do not fire under `.high-contrast`; prefer a semantic token, which repaints in all three themes.
- **Dark interactive blue is `#4A9FD8`** (`--interactive-primary` and `--interactive-focus`; hover `#60A5FA`). The earlier `#3282B8` failed AA on cards and links.
- **The brand accent (Sunrise, `#E8A838`) is `--brand-accent`**, `#FBBF24` in dark. `--color-accent` is not Sunrise: it is the shadcn hover and selected surface (`--surface-secondary`). A fill on Sunrise takes `--brand-accent-foreground`.
- Status colours are `--status-success`, `--status-warning`, `--status-error`, `--status-info`; tinted containers use `bg-{family}-soft`, `text-{family}-on-soft`, `border-{family}-edge`, which need no `dark:` variant. Status text and badges go through `lib/status/registry.ts` and `StatusBadge`.
- A card is `--card`: `--surface-primary` in light, `--surface-secondary` in dark.
- `cn()` must be told about a new type or spacing token (`src/src/lib/utils/cn.ts`), or tailwind-merge drops it next to a colour class. See [`DESIGN_SYSTEM.md`](DESIGN_SYSTEM.md#cn-and-the-tokens).

Never use raw Tailwind colors (e.g., `text-blue-600`). Always map to semantic tokens. `semantic-color-tokens.test.ts` fails the suite if one appears.

---

## Sidebar Navigation Structure (Role-Based)

*(Rewritten 2026-10-23 to match what is built; consolidated 2026-11-29, S15:
Operations is now **Time & attendance**, Insights is **Reports & analytics**, the
platform console has four headings, the phone's tabs live in the registry, and
open groups are remembered. The tree lives in
`src/src/lib/navigation/registry.ts`, which the command palette reads too;
each row is shown only to someone holding the ability its page's API checks,
and a section with no row for the person is not drawn.)*

```
Pinned            (the person's own favourites, when any)

WORKSPACE         the person's own day
  Dashboard
  Approvals       (approvers; pending count)
  My Attendance   (everyone without attendance.viewAll)
  Leave
  My Payslips

PEOPLE
  Employees
  Organisation
  Exit clearances
  Vacancies
  Directory

TIME & ATTENDANCE
  Attendance      (group: Records, Team Attendance, Corrections, Overtime
                   requests, Conflicts, Integrity, Overtime, Phones, Visits,
                   Photos; Integrity carries the count of punches to review)
  Shifts & Schedules
  Devices

FINANCE
  Payroll         (group: Runs, Loans, Cost Sharing)

REPORTS & ANALYTICS
  Reports
  Analytics

COMMUNICATION
  Announcements
  Voice

ADMIN
  Settings        (one row; the settings hub has its own navigation)
  Billing

Recent            (collapsed, below the main sections)

Bottom:
  [Ethiopian tibeb pattern strip, 2px]
  Product mark ("Powered by ETHR"; shown, worded and linked from the platform console)
  Collapse sidebar (button, and Ctrl+B)
```

Leave sits in Workspace because everyone uses it for their own requests;
approvers reach their team's from Approvals. A closed group shows the total of
its rows' counts, so a waiting review is visible without opening it.

The platform console is a separate tree, drawn only for a platform super admin
(who has no organisation, so no tenant row would lead anywhere). It has the
same sections mechanism, with four headings:

```
OVERVIEW AND TENANTS   Admin Console, Tenants, Plans, Features
OPERATIONS             Operations, Backups, SMS delivery
TRUST                  Audit Log, Support
PUBLIC SITE AND SETTINGS   Marketing site, Platform Settings
```

A group the person opened stays open the next time they load the app: the
sidebar keeps the ids in this browser (`ethr.nav.expanded`, through
`useLocalStorage`). The group that holds the page in view is always open and is
not written down. Section keys are `nav.section.time_attendance` and
`nav.section.reports_analytics`; the labels' English, Amharic and Afaan Oromoo
text is in the dictionaries, and the Amharic and Afaan Oromoo read is owed to a
native speaker. `ROUTE_META`'s `section` names the same words.

Items show notification count badges where applicable (Approvals, Attendance anomalies).

Mobile (below 1024px, `lg`): bottom tab bar (Home, Attendance, Leave, then Approvals for approvers or Payslips for everyone else, then More) instead of the sidebar. More opens the full navigation in a sheet.
The tabs are `MOBILE_TABS` in `lib/navigation/registry.ts`, each pointing at a
destination the sidebar has and drawing its icon; `mobile-bottom-nav.tsx` keeps
no list of its own. A platform super admin's five tabs are the console's
(Admin Console, Tenants, Audit Log, Settings, Plans).
*(Amended 2026-10-16: approvers see **Approvals**, with its pending count, in
place of Payslips — on a phone the time-sensitive tab earns the slot, and a
payslip is archival and stays in the More sheet. Everyone else keeps this set
exactly.)*

One address, one icon: the registry's destinations, the palette and the phone
tabs draw the same glyph for an address (`navigation-consolidation.test.tsx`
checks it), and every registry address has a `page.tsx` and a `ROUTE_META`
entry. The measured inventory and the role-to-navigation matrix are in
[`audit/frontend/NAVIGATION-IA-2026-11-28.md`](audit/frontend/NAVIGATION-IA-2026-11-28.md).

---

## Form Pattern Library

| Pattern | When to Use | Example |
|---|---|---|
| Inline form | 1-5 fields, single concern | Edit branch name |
| Dialog form | 3-8 fields, create/edit | Add emergency contact |
| Page form (tabbed) | 8+ fields, multiple concerns | Employee create/edit |
| Wizard form | Sequential steps, dependent data | Onboarding setup |
| Inline edit | Single field on a list row | Quick department reassignment |
| Drawer form | 5-12 fields, context-preserving | Leave request (keep calendar visible) |

Rules for all forms:

- Submit/cancel buttons: always bottom-right, primary action on the right.
- Validation: inline under fields, server error summary at top.
- Auto-save for page forms and wizards: every 30 seconds, draft state.
- Unsaved changes warning on navigation.
- Keyboard shortcuts: Enter to submit dialogs, Escape to cancel.

---

## Ethiopian Calendar Rules

- Pagumen (13th month, 5-6 days): payroll proration configurable per tenant (`full_month` or `daily_rate`).
- Fiscal year start: configurable per tenant (Hamle 1 for government, Meskerem 1 for private).
- Ethiopian New Year: Meskerem 1 = September 11 (or 12 in leap years).
- Ethiopia does not observe DST. UTC+3 is constant year-round.
- All date pickers: support dual calendar display (Gregorian + Ethiopian) when tenant enables it.
- Leave day counting: must handle leave spanning Pagumen correctly.
- Time of day: the Ethiopian clock (06:00 = 12:00 ጠዋት, 18:00 = 12:00 ምሽት) is for display and input only; store and transport UTC, 24-hour. The reader's clock is `auto` / `ethiopian` / `24h` (user, else `settings.clock`, else `auto`); `auto` is Ethiopian time for Amharic or Oromo on the Ethiopian calendar (Oromo periods: ganama, waaree booda, galgala, halkan). One rule each side: `ClockPreference::resolve()` and `resolveClock()`. Render times through `useDateFormatters()`, never `toLocaleTimeString`.
- Amharic line-height: use 1.6-1.8 (vs 1.5 for Latin text).

---

## Quality Gates

No slice ships without all checks passing.

**The gates, and how to run them, are in root [`CLAUDE.md` → *Quality gates*](../CLAUDE.md#quality-gates)**:
`./scripts/gates.sh` and its scopes, what CI runs, and why a green run can lie. This section used
to restate that list, and the copy had drifted — it said the script "runs all nine" gates when the
full sweep runs twelve — while a stray code fence left by the section above rendered all of it as
a code block. *(Replaced with this pointer 2026-10-01, audit D8; the per-slice checklist below is
unchanged.)*

Per-slice review checklist — a few items are also enforced by a gate, most are not:

- [ ] Every endpoint has a `FormRequest`
- [ ] Every endpoint has a `Policy` using `hasPermission()`
- [ ] Sensitive operations write to `audit_log`
- [ ] Payroll operations store `calculation_log`
- [ ] All user-facing strings use i18n keys (`en` + `am` + `om`)
- [ ] Responsive: mobile (375px), tablet (768px), desktop (1280px+). Below 640px a dialog is a bottom sheet and a `Button` is at least 44px tall; the sidebar appears at 1024px
- [ ] Dark, light and high-contrast themes verified (semantic tokens only; the theme is a class on `<html>`, and `dark:` utilities do not fire under high contrast)
- [ ] Error states, loading states, empty states handled via `QueryBoundary`
- [ ] Browser console clean (no errors, no warnings)
- [ ] File uploads verify magic bytes
- [ ] New models have `BelongsToTenant` (unless in global model list)
- [ ] `TenantIsolationTest` passes for any new model
- [ ] API response types match generated OpenAPI TypeScript types

---

## API Conventions

```
Base:        /api/v1/
Auth:        Authorization: Bearer {sanctum_token}
Tenant:      Host first: custom domain, then {tenant}.ethr.et. On the apex,
             X-Tenant: {slug} (entry URL ethr.et/{slug}). Membership is
             always checked against the signed-in user
Pagination:  ?page=1&per_page=25 (max per_page=100)
Filtering:   ?filter[field]=value
Sorting:     ?sort=-created_at
Includes:    ?include=department,branch
Search:      ?search=query
Idempotency: Idempotency-Key: {uuid} (on all write endpoints)
```

> **Tenant resolution changed on 2026-10-06, by owner decision.** This line read *"Subdomain
> resolution ({tenant}.ethr.et)"*, and production cannot serve one: M3 has no vhost, so every
> tenant host redirects to the Plesk login. `ResolveTenant` now tries, in order:
>
> 1. a **custom domain** assigned to one tenant, once **verified** (since 2026-10-08);
> 2. the **subdomain**;
> 3. the organisation in the **form body**, on the sign-in, sign-in code, register and
>    password endpoints;
> 4. **`X-Tenant`**, honoured on the apex, its `www` alias, and single-host installs only.
>    It is never honoured on a tenant host, the platform host, or a host this deployment
>    does not own.
>
> *(3 and 4 swapped on 2026-10-17.)* The browser sends the organisation it last signed in to
> as `X-Tenant`, so with the header first a person typing another organisation had their
> password checked against the stored one and refused. The form body is what they just
> typed. The client also sends the typed organisation as `X-Tenant` on those calls, through
> the `tenant` request option in `src/src/api/client.ts`, so the two agree.
>
> `EnsureUserBelongsToTenant` is what stops a token reading another tenant, whichever selector
> answered: a member naming someone else's organisation gets 403 `tenant-mismatch`.
>
> Two rules follow for new work:
>
> - **Never build a tenant link by hand.** Use `FrontendUrl::forTenant()`, or
>   `FrontendUrl::canonicalOrigin()` for the bare origin. It picks the verified custom domain,
>   the subdomain only when `TENANCY_SUBDOMAINS=true`, and otherwise `ethr.et/{slug}`. A
>   hand-built `{tenant}.ethr.et` link points at a host that does not answer, and a link on a
>   pending custom domain points at one that may not reach ETHR yet.
> - **A new top-level frontend route needs a reserved slug** in `Tenant::RESERVED_SUBDOMAINS`.
>   The entry URL shares its namespace with the frontend's pages, and
>   `PathAndCustomDomainTenancyTest` fails until the name is reserved.
>
> **One canonical address per organisation** (owner amendment, 2026-10-08). The entry URL
> `ethr.et/{slug}` redirects to it, and a sign-in elsewhere on ETHR's own hosts is answered
> 409 `canonical-address` before the password is checked. A platform admin assigns a custom
> domain on the tenant's page in the console (`PUT /admin/tenants/{publicId}/domain`). That
> needs the `custom_domain` plan add-on and stores the domain pending; it resolves only after
> `POST …/domain/verify` finds its TXT token and CNAME. The decision, its costs and its open
> gaps are in
> [`decisions/OWNER-DECISION-TENANCY-WITHOUT-SUBDOMAINS.md`](decisions/OWNER-DECISION-TENANCY-WITHOUT-SUBDOMAINS.md).

Response shapes:

Single resource — flat JSON (no wrapper):
```json
{ "public_id": "01HXYZ...", "name": "Abebe Kebede", ... }
```

Paginated collection — `{ data, meta, links }`:
```json
{
  "data": [...],
  "meta": { "current_page": 1, "last_page": 5, "per_page": 25, "total": 123 },
  "links": { "next": "...", "prev": null }
}
```

Error — RFC-7807:
```json
{ "type": "validation_error", "title": "Validation Failed", "status": 422, "detail": "...", "errors": {...} }
```

TypeScript types for all responses generated from OpenAPI spec via `openapi-typescript`.

---

## Testing Rules

**Backend (Pest):**
- SQLite `:memory:` for speed
- `RefreshDatabase` trait on all test classes
- Full URL for host-based tests: `$this->getJson('http://acme.ethr.et/api/v1/...')`. Testing
  the apex selector also needs production: in `local`/`testing` the header is honoured on every
  host that does not name a tenant itself, foreign hosts included, so a test of the host
  restriction proves nothing there. `PathAndCustomDomainTenancyTest`
  switches the environment with `asProduction()` for that reason
- `$this->app['auth']->forgetGuards()` between requests that change auth state
- Assert `assertJsonMissingPath('id')` — never leak numeric PKs
- No test-only migration files in `database/migrations/`
- One test file per feature/controller
- Seed 1000 employees for performance benchmark tests
- Include Ethiopian edge cases: Pagumen proration, tax bracket boundaries, Ramadan shifts

**Frontend (Vitest):**
- React Testing Library for component tests
- MSW for API mocking using generated OpenAPI types (contract testing)
- Test user-visible behavior, not implementation
- Include Amharic text in snapshot tests to catch truncation bugs
- Test all four QueryBoundary states (loading, empty, error, success)

**E2E (Playwright — Phase 9):**
- Critical path flows: signup → onboarding → attendance → payroll
- Run against any `BASE_URL` — `php artisan serve` + `npm run dev`, or the
  shared-hosting rehearsal on `:8081` (`scripts/local-production/`). The
  Dockerised staging stack was removed on 2026-09-30.
- Test at 375px and 1280px viewport widths

**Tenant Isolation (run by `./scripts/gates.sh`, and by CI, which calls that same script):**
- `TenantIsolationTest` dynamically discovers all Eloquent models
- Asserts every tenant-scoped model has `tenant_id` column
- Asserts cross-tenant queries return empty results
- Asserts no model with `tenant_id` is missing `BelongsToTenant` trait

---

## Repository Structure

```
/api                    Laravel 12 backend
  /app
    /Models
    /Http/Controllers
    /Http/Requests       FormRequest classes
    /Http/Resources      API Resources (JsonResource)
    /Policies
    /Services
    /Events
    /Listeners
    /Jobs
    /Enums
    /Traits              BelongsToTenant, HasPublicId, HasPermissions, etc.
    /Rules               Custom validation rules (PHPStan, TenantIsolation)
  /database
    /migrations
    /seeders
    /factories
  /routes
    api.php
  /tests
    /Feature             HTTP and integration tests; /Feature/Security holds the tenant-isolation pins
    /Unit
    /Support             Shared test helpers
    /Performance         ResponseTimeTest — outside the phpunit testsuites, run with `gates.sh performance`
  /config
  /lang
    /en                  Full coverage (38 files)
    /am                  Full coverage (38 files)
    /om                  Full coverage (38 files), Afaan Oromoo

/src                    Next.js 16 project root: config, e2e/, public/, scripts/
  /src                  The real frontend source — every path below is relative to src/src
  /app                  App router pages
    /(auth)              Auth layout pages (login, register, verify)
    /(dashboard)         Dashboard layout pages (all authenticated views)
    /(marketing)         Marketing layout pages (landing, pricing)
    /(root)              Public site (home, pricing, FAQ, legal) and the locale redirect
    /kiosk               Kiosk mode (standalone layout)
    /offline             Offline fallback page
  /components
    /ui                 shadcn/ui primitives
    /shared             Reusable business components
    /layouts            Layout components (Dashboard, Auth, Marketing, Onboarding)
    /patterns           QueryBoundary, FormPatterns, DataTable
  /features             Feature-scoped modules
    /{feature}
      /components
      /hooks
      /api.ts           TanStack Query hooks
      /types.ts
  /api
    /client.ts          Axios instance + interceptors
    /types              Generated OpenAPI TypeScript types
  /lib
    /i18n               Internationalization
    /calendar           Ethiopian calendar utilities
    /offline            IndexedDB queue, service worker registration
    /hooks              Shared hooks (useOfflineStatus, useDebounce, etc.)
    /utils
  /styles               Tailwind config, semantic tokens, global CSS
  /public
    /sw.js              Service worker
    /manifest.json      PWA manifest

/docs                   Project documentation; index at docs/README.md (the API contract is generated into src/src/api/generated.ts)
/scripts                Build, deploy, backup scripts; /scripts/local-production
                        assembles and serves the shared-hosting shape on XAMPP
```

---

## File Naming

| Context | Convention | Example |
|---|---|---|
| PHP class | PascalCase | `EmployeeController.php` |
| PHP test | PascalCase + Test suffix | `EmployeeControllerTest.php` |
| PHP security test | PascalCase + Test suffix | `TenantIsolationTest.php` |
| Migration | snake_case with timestamp | `2024_01_01_000001_create_employees_table.php` |
| TS component | PascalCase | `EmployeeCard.tsx` |
| TS hook | camelCase with `use` prefix | `useEmployees.ts` |
| TS type file | camelCase | `employee.ts` |
| TS API hook file | `api.ts` per feature | `features/employees/api.ts` |
| TS pattern component | PascalCase | `QueryBoundary.tsx` |
| CSS variable | kebab-case with prefix | `--color-surface-primary` |
| Translation key | dot-notation | `employee.profile.title` |

---

## Commit Convention

```
type(scope): short description

- feat(attendance): add biometric device registration
- fix(payroll): correct overtime calculation for night shifts
- refactor(auth): extract token refresh into middleware
- test(leave): add approval workflow integration tests
- test(security): add tenant isolation sweep for new models
- docs(api): update attendance endpoint documentation
- perf(employees): add fulltext index for search
- style(dashboard): apply semantic color tokens
```

---

## Security Checklist (Per Slice)

- [ ] No SQL injection (Eloquent only, no raw queries without bindings)
- [ ] No XSS (React auto-escapes; never use `dangerouslySetInnerHTML`)
- [ ] No mass assignment (explicit `$fillable` on every model)
- [ ] CSRF protection on all state-changing requests
- [ ] Tenant data never leaks across tenants (TenantIsolationTest passes)
- [ ] File uploads validated (type, size, magic bytes, EXIF stripped)
- [ ] Sensitive data encrypted at rest (bank details, TIN, TOTP secrets)
- [ ] Passwords hashed with bcrypt (Laravel default)
- [ ] API tokens scoped and expirable
- [ ] Webhook URLs validated (no internal/private IPs)
- [ ] Impersonation actions logged with `impersonated_by` field
- [ ] Permissions checked via `hasPermission()`, not role string comparison

---

## Performance Targets

| Metric | Target |
|---|---|
| API response (p95) | < 200ms |
| Dashboard page load | < 1.5s |
| Employee list (1000 rows) | < 500ms |
| Employee search (fulltext) | < 100ms |
| Payroll calculation (500 employees) | < 30s |
| Attendance sync (batch 100) | < 5s |
| Time to First Contentful Paint | < 1.5s |
| Largest Contentful Paint | < 2.5s |
| First Input Delay | < 100ms |
| Cumulative Layout Shift | < 0.1 |
| Lighthouse Performance score | > 80 |
| Lighthouse Accessibility score | > 90 |

---

## Deployment Compatibility

> **This list described the VPS target, and three of its rows were measurably
> wrong — corrected 2026-09-25.** What changed is which column an agent should
> design against.
>
> **The right-hand column no longer describes anything in this repository —
> updated 2026-09-27.** It used to end *"the VPS stack is still the rollback path
> and `docker-compose.prod.yml` still ships"*. Neither half holds: `3db9904`
> removed 22 VPS production paths — the whole production compose stack, all of
> `infrastructure/`, `api/Dockerfile.prod` and `docs/VPS_DEPLOYMENT.md` — at the
> owner's direction and **before a verified cutover**, so the trigger
> [`deployment/VPS-DECOMMISSION.md`](deployment/VPS-DECOMMISSION.md) defines never
> fired and **there is no repository-level rollback path**. The column is kept as
> the specification of the target ETHR was built for, and as the contrast that makes
> the left column legible; read it as history.
>
> **Design against the left column. Only the left column.** Nothing of the Docker
> setup survives: the development stack (`docker-compose.yml`,
> `docker-compose.test.yml`, `docker/*`) was removed on 2026-09-30 by owner
> decision, and local development now runs the shared-hosting shape on XAMPP
> (`scripts/local-production/`, `LOCAL_SETUP.md`). CI never used it.
>
> The production target is **Ethio Telecom shared hosting under Plesk**. See
> [`deployment/GATE-0-RESULT.md`](deployment/GATE-0-RESULT.md) for what has actually
> been measured on the account, and
> [`deployment/SHARED-HOSTING-CONTRACT.md`](deployment/SHARED-HOSTING-CONTRACT.md),
> which outranks every deployment document.

| Production target (shared hosting) | VPS target (rollback path) |
|---|---|
| Plesk on Linux; no root, **no shell** (SSH Forbidden) | Ubuntu Server 22.04+ |
| — *no container runtime* | Docker Engine 24+ / Compose v2 |
| nginx proxying to Apache; `.htaccess` **is** processed | Nginx reverse proxy |
| Certificate managed by Plesk | Let's Encrypt TLS |
| **No Redis** — `CACHE_STORE`/`SESSION_DRIVER`/`QUEUE_CONNECTION=database` | Redis 7+ |
| MariaDB 10.11+ | MariaDB 10.11+ |
| — *no Supervisor*; no long-running process of any kind | Supervisor (process management) |
| **PHP 8.3.33** (panel reading); `composer.json` requires `^8.2` | PHP-FPM 8.2 |
| **Node 24** for CI and the gates (`.nvmrc`) | Node.js 20 LTS |

Three corrections worth stating rather than silently applying:

- **`Node.js 20 LTS` was the dangerous one.** Node 20 went end-of-life on
  2026-04-30, and pinning it is **cause 5** of the five structural failures that
  kept CI red for fifty runs (root `CLAUDE.md`). `.nvmrc` says **24**, and every
  workflow reads it through `node-version-file` — verified 2026-09-25 across all
  four `setup-node` steps. Do not restate that number anywhere else.

  **There used to be a second declaration:** `docker/frontend/Dockerfile` was
  `FROM node:22-alpine` and governed the frontend app runtime. It went with the
  Docker stack on 2026-09-30, and the production frontend is a static export
  with no Node runtime at all (C-5), so `.nvmrc` is now the only Node pin.
  `src/package.json` declares no `engines` field. Do not relax 24 to fit a host.
- **`Redis 7+` was never load-bearing.** `grep` over `api/app/` finds **zero**
  calls — measured 2026-09-25, matching `audit/BASELINE.md` §6. The coupling was
  configuration-only, and every config default is now `database` or `local`.
- **`PHP-FPM 8.2`** is the CI matrix and the `composer.json` floor, not the
  deployment target's version.

No cloud-provider-specific services, on either target. Must run on:
- Ethiopian shared hosting under Plesk — **the production target**
- Ethiopian VPS / hosting providers — the rollback path
- Local data centers
- Private servers
- International cloud (AWS, DO, Hetzner) as optional upgrade

---

## Global Model List (No Tenant Scope)

These models are global and must NOT have `tenant_id` or `BelongsToTenant`:

- `Tenant` — the tenant itself
- `Plan` — subscription plans (global catalog)
- `PlatformFeatureState` — the platform admin's feature switches, one row per feature *(2026-10-28, replacing `FeatureFlag`; per-organisation overrides are `TenantFeatureOverride`, which is tenant-scoped)*
- `SuperAdmin` — platform administrators
- `OrganizationType` — the kinds of organisation (private, public enterprise, government, charity, international organisation, defence and police) that statutory parameters, tax ladders and pension rules may be scoped to, written by migrations, and since 2026-11-09 sixteen legal forms of which ten inherit a parent's rules *(2026-10-27, `docs/payroll/STATUTORY-PARAMETERS.md`)*
- `ProfileVersion` — the published batches of statutory parameters each platform row belongs to, reported in every value's provenance; written by migrations *(2026-11-09, `docs/payroll/STATUTORY-PARAMETERS.md`)*
- `StatutoryLayout` — the dated layouts of the national statutory schedules (MoR, POESSA, PSSSA), edited from the platform console *(2026-10-14)*
- `ReferenceItem` — the pick lists the forms offer: regions, the sub-cities of Addis Ababa, main towns and banks, one table keyed by (`kind`, `code`); loaded by the migration that creates it and re-synced by `ReferenceDataSeeder` from `api/database/data/reference/`, `public_id` written on insert only and a row that leaves the files deactivated, never deleted *(2026-11-20)*
- `SmsGateway`, `SmsSetting`, `SmsSend` — SMS delivery, bought and switched on once for the platform; the send ledger holds no number or text *(2026-10-14)*
- `BackupStorageSetting`, `BackupDriveSetting` — where the platform's backups are copied off the host: the S3-compatible storage and the Google Drive fallback, one row each, secrets and archive keys encrypted *(2026-11-01, 2026-11-15)*
- `MarketingSection`, `MarketingItem` — the public landing page's sections and rows, one marketing site read by every visitor and edited from the platform console; the registry of kinds is `App\Support\MarketingContent` and every text field is checked by `PermittedMarketingClaim` *(2026-10-24, `docs/operations/MARKETING-SITE.md`)*

All other models MUST have `tenant_id` and use `BelongsToTenant`. The `TenantIsolationTest` enforces this.

---

## Queue Failure Recovery

> **MEASURED 2026-09-22 against `app/Jobs` — five of the seven rows below were
> wrong.** This table is the specification the code is supposed to meet, and it
> had drifted far enough that two of its rows named queues that do not exist. The
> original is kept in the right-hand column so the gap is auditable rather than
> quietly closed; **where the two columns disagree, the code is what runs.**
>
> The queues this application actually dispatches onto are exactly four —
> `default`, `attendance`, `notifications`, `exports` — which is
> `QueueHealth::QUEUES`, verified against every `onQueue()` call and every
> `Schedule::job()` argument. `payroll` and `devices` are **not** queues; those
> jobs carry no `onQueue()` and land on `default`.
>
> **8 of the 16 jobs define a `failed()` handler.** The other 8 rely on the
> `Queue::failing` hook alone, which logs but takes no domain action.

| Queue | What actually happens after all retries fail | What this table used to claim |
|---|---|---|
| `attendance` | Log to `failed_jobs`, `Queue::failing` alert. `ScanMissingPunchesJob` has a `failed()`; `ScanAttendanceAnomaliesJob` does not | *(unchanged — accurate)* |
| `notifications` | Log to `failed_jobs` via the hook. **They do retry** — `NotifyExpiringTrialsJob` and `NotifyAnnouncementAudienceJob` both set `$tries = 2`, and neither defines `failed()` | *"Log failure, **do not retry** (notification is stale)"* — the retry claim is false |
| `exports` | **`RunScheduledReportsJob` now implements both halves** (2026-09-25): a schedule whose run throws gets `scheduled_reports.last_error` written with the reason, and its recipients get `ScheduledReportFailedNotification`. `failed()` logs the sweep dying, which is a different event — see below. **`RunDashboardDigestsJob` closed the same day**, with the identical defect and the identical fix | *"Mark export as `failed`, notify requesting user"* — was **unimplemented**, and `RunScheduledReportsJob`'s own docblock cited this row as if it were in force |
| `default` | Log to `failed_jobs`, surfaced by `AdminDashboardController` with retry/dismiss and counted by `SystemHealthService` | *(unchanged — accurate, and verified)* |
| ~~`payroll`~~ → `default` | **Closed 2026-09-25 — both halves now hold.** `ProcessPayrollJob::failed()` sets the run to `failed`, writes `Log::error` and an `AuditLog` `payroll.failed` record, **and** dispatches `PayrollRunFailed`, which `NotifyPayrollRunFailed` turns into a notification to the tenant's finance and tenant admins — the same audience the success path tells. Still not a real queue | *"Mark payroll run as `failed` with error details, **notify tenant admin**"* — was half true: the marking existed, the notification did not |
| ~~`devices`~~ → `default` | **Closed 2026-09-25.** `PullDeviceEventsJob::failed()` now dispatches **`DeviceSyncFailed`** — deliberately not `DeviceOffline` — and `NotifyDeviceSyncFailed` tells the tenant's admins, with the reason. At most once a day per device, as is `DeviceOffline`, since the scheduler retries failed devices. `handle()` is unchanged: it still sets the device to `error`, writes a failed `DeviceSyncLog`, logs and rethrows | *"Trigger `DeviceOffline` event, notify admin"* — described the wrong path, since `DeviceOffline` fires only from the SUCCESS path when the adapter reports the device unreachable; also not a real queue |
| `sync` | **Not queued** — offline sync is synchronous, see below | *(unchanged — accurate)* |

**The `payroll` closure is the one where the notification mattered most, and it is
deliberately not a copy of the others.** `ProcessPayrollJob` sets `$tries = 1` on purpose —
a failed run must be inspected and re-submitted by a human rather than silently retried, as
a retry would append a second set of entries to a run that already has them. So the design
*already assumed* somebody finds out; the only way they did was opening the dashboard,
which for a monthly run could be days.

`PayrollRunFailedNotification` differs from `PayrollProcessedNotification` in two ways, both
load-bearing:

- **It does not use `RespectsNotificationPreferences`.** The success notice does, under the
  `payroll_processed` preference, and that is right — a monthly "payroll ran" message is
  informational and mutable. A crashed run is not. **Muting the good news must not mute the
  bad.**
- **It sends mail.** The success notice is `database` only (plus broadcast where Reverb is
  deployed, which is nowhere), so it reaches whoever opens the dashboard. Adequate for good
  news, useless for bad: the entire point of this one is reaching someone who is *not*
  already looking.

The event fires **only inside the branch that marked the run `failed`**, after the early
return for a run already failed or completed — so a failure handler that runs twice, or a
run someone else already marked, does not notify again. And the reason *is* included, unlike
the scheduled-report and digest notices: the audience decides it, and these go to
`finance_admin`/`tenant_admin` users of the run's own tenant rather than to a free-text
address list.

**What the `exports` closure actually fixed, and what it did not.** The defect was not
the missing `failed()` — it was that `handle()`'s per-schedule catch wrote `last_run_at`
and `next_run_at` with *exactly* the values the success path writes. Advancing the clock is
correct and must stay, or a permanently broken report definition is retried on every
scheduler tick forever; what was wrong is that it advanced **silently**, so a schedule that
had delivered nothing was indistinguishable from one that had delivered. The failure
existed only in a log line.

Three things are worth stating plainly, because each is a limit someone could otherwise
over-read:

- **"Mark export as `failed`" had nothing to mark.** There is no export-run entity —
  `ScheduledReport` is a schedule, not a record of a run. The single nullable
  `last_error` column is the mark: NULL means the last run succeeded, non-NULL means it
  failed and carries why. It is cleared on the next success, because it describes the
  *last* run and that is the only question its name can answer.
- **The API says that a run failed, as a code, since 2026-11-15.**
  `ReportController::scheduledList()` returns `last_error` as `creator_cannot_run`,
  `error` or null, and the Scheduled tab shows a failed run in the reader's language.
  Until then the failure was in the database and on no screen. The stored message itself
  stays in the column and the log and is returned to nobody: an exception message can
  carry SQL, column names or a connection string. For the same reason the failure
  *notification* carries no reason at all, its recipients being free-text addresses
  on the schedule rather than authenticated users.
- **`failed()` there is a different event and says so.** It fires when the whole sweep dies
  — the database went away, the 600s timeout expired — meaning an unknown number of
  schedules were never examined. It marks no row: the failure belongs to the run, not to
  any one schedule, and writing `last_error` across every active schedule would blame
  definitions that are fine. It writes no `AuditLog` either, unlike
  `ProcessPayrollJob::failed()`, because that job knows its one tenant and this one sweeps
  every tenant with `withoutGlobalScopes()`.

**`ReportEngine` is `final` again — that removal was unnecessary, and reverting it is the
correction.** The claim above was that the catch branch could not be tested without
doubling the engine. It was wrong: `run()` calls `$currentTenant->set($tenant)` *before* it
touches any service, and **`CurrentTenant` was never final**. Doubling that reaches the
same catch, leaves every analytics service sealed, and needed no production change at all.

The reasoning that produced the mistake is worth keeping, because it was nearly right: a
final class genuinely cannot be doubled, `generate()`'s `match` genuinely is total
(`default => []`), and inducing a real database error genuinely would need DDL inside the
test transaction, which SQLite tolerates and MariaDB does not. What it skipped was asking
whether the *engine* was the only reachable seam. It was not — it was just the most
obvious one. **`RunDashboardDigestsJob` used that seam from the start**, so
`ExecutiveDashboardService` and `AlertEvaluator` are both still `final`.

**The `devices` row needed a decision rather than a doc edit, and the decision was
taken on 2026-09-25: notify, with a different event.**

The reasoning it was left open for still holds and is why `DeviceOffline` was not
reused. `offline` (the adapter's reachability check says down) and `error` (our sync
machinery threw) are genuinely different states, the model distinguishes them, and an
admin needs to know which one they have — a device that is off is someone else's problem
to power on, and a device that is erroring is ours. Collapsing the two to reuse an event
would have thrown that away.

What was not defensible was the asymmetry: an unreachable device politely notified an
admin, and a device whose sync threw for two attempts notified nobody. `DeviceSyncFailed`
+ `NotifyDeviceSyncFailed` close it, mirroring `DeviceOffline`'s shape exactly, including
the tenant-scope bypass its queued admin lookup needs — which is why the inventory moved
from 157/55 to **158/56**.

Two differences from `DeviceOffline` are deliberate. The new event is **not**
`ShouldBroadcast`: broadcasting is deployed on neither target (`log` on the VPS, `null` on
shared hosting), so implementing it would add a live-update path nothing carries. And the
notification **does** include the failure reason, unlike the scheduled-report and digest
failure notices which omit it — the audience is the difference, since this one goes to
`tenant_admin` and `hr_admin` users of the device's own tenant, who are already entitled
to the device's configuration.

**A pre-existing defect in the same area was fixed alongside it.**
`DeviceOfflineNotification` called `__('notification.device_offline_subject')` and **that
key existed in neither `lang/en` nor `lang/am`**, so every offline alert went out with the
literal string `notification.device_offline_subject` as its email subject. An en/am parity
gate cannot catch a key missing from both.

All failed jobs visible in Super Admin dashboard with retry/dismiss actions.

**Every** queue additionally goes through the `Queue::failing` hook in
`AppServiceProvider::boot()`: a `Log::error` carrying job name, queue,
connection, attempt count and exception message, plus a Sentry report when that
binding is present. It exists because a retry exhausting itself looks exactly
like nothing happening — `ScanAttendanceAnomaliesJob` failed on every scheduled
run and was found only by opening the health endpoint for an unrelated reason.

**There is no `failed_syncs` table.** This table was specified here and in
`ARCHITECTURE.md`/`DATABASE.md` but never built, and the two rows above claimed
a recovery mechanism that does not exist (audit F-5, 2026-08-23). The reason is
that offline attendance sync **is not a queue at all**: `OfflineSyncController`
processes the batch synchronously and returns a per-record
`created` / `duplicate` / `error` result plus a summary, so a record that fails
is reported to the caller in the response that asked for it, not swallowed into
a recovery table. Every record is idempotency-keyed and the client keeps its
IndexedDB queue, so the correct recovery is the client retrying — replay
returns `duplicate` rather than double-punching (convention #10).

---

# For Every New Session

Always begin by understanding the existing implementation.

Execution order:

1. Read CLAUDE.md.
2. Read PRODUCT_VISION.md.
3. Read ARCHITECTURE.md.
4. Read PRD.md.
5. Read all relevant phase documents. For onboarding / device / migration / identity / login work, also read ONBOARDING_V2.md, INDUSTRY_TEMPLATES.md, DEVICE_INTEGRATION.md, IDENTITY_RESOLUTION.md, MIGRATION.md, and FRONTEND.md.
6. Analyze the existing codebase.
7. Compare implementation with documentation.
8. Identify completed work.
9. Identify unfinished work.
10. Continue from the highest-priority unfinished task.

Never restart completed work.

Never rewrite production-ready modules unless required.

Always verify implementation from code before making decisions.

# Enterprise Codebase Audit Protocol

Before implementing any feature:

1. Inspect the current implementation.

2. Determine:

- Complete
- Partial
- Missing
- Deprecated

3. Compare against:

- Product Vision
- Architecture
- Phase Documents

4. Produce:

Current completion

Missing work

Dependencies

Technical debt

Security issues

Performance issues

UI issues

5. Continue from the highest-priority unfinished feature.

Never assume documentation equals implementation.

The source of truth is always the existing code.