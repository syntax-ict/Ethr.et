# ETHR — Phase 0 Forensic Baseline

**Date:** 2026-09-15
**Tree audited:** `F:\et` — confirmed by the owner as the project
**Mode:** Read-only inspection. No application code changed. No remote git accessed.
**Next phase:** Phase 0.5 (repository/security hygiene). **Not started.**

---

## How to read this document

Every claim is typed. Nothing is asserted that was not seen.

| Tag | Meaning |
|---|---|
| **[verified]** | Observed in this tree during this pass, with a `path:line` or a command and its output |
| **[documented-done]** | A repo document claims it is done; not independently confirmed here |
| **[documented-planned]** | A repo document describes an intention, not a state |
| **NOT VERIFIED** | Not measurable from this tree — typically requires the hosting account |
| **NOT MEASURED** | Measurable in principle, but the prerequisite was unavailable this pass |

Per master plan §8, unverified hosting behaviour is never recorded as fact.

---

## 1. Repository state *(§65.1)*

**[verified]** — local inspection only, no fetch:

```
branch : main
HEAD   : 99aa6517bd4b40bfbd27c25aebb1557fea2ba47d
         2026-08-31 08:14:29 +0300
         "Merge: live-verify CACHE_STORE=database locking"
ahead of origin/main : 19 commits (local ref comparison; no network)
```

**Uncommitted working tree:**

```
 D deployment/shared-hosting/{.htaccess,DEPLOYMENT.md,ENVIRONMENT.md,
                              README.md,deploy-checklist.md,
                              health-check.md,rollback.md}
 D docs/VPS_DEPLOYMENT.md
?? docs/deployment/
```

All seven deleted files reappear byte-identically under `docs/deployment/shared-hosting/` **[verified]** — a clean content move. `docs/VPS_DEPLOYMENT.md` (20 KB) is a deletion with **no successor anywhere in the tree** **[verified]**. Left untouched: Phase 1 work (§52 forbids mixing it into this commit).

Local branches: 55, of which 49 are `claude/*` working branches. `origin/main` is the only remote-tracking ref.

### 1a. Tree identity — read this before assuming context

Master plan §5 names a different repository. All five identity markers fail against this tree **[verified]**:

| | §5 expects | This tree |
|---|---|---|
| Remote | `syntax-ict/Ethr` | `syntax-ict/Ethr.et.git` |
| Path | `C:\xampp\htdocs\Ethr-main` | `F:\et` |
| Branch | `work/frontend-audit-v2` | `main` |
| Baseline | `40805a0` | `99aa651` |
| `40805a0` resolvable | — | `fatal: Not a valid object name` |

**`C:\xampp\htdocs\Ethr-main` exists on this machine and is an unrelated product** **[verified]**: Laravel in `backend/` (not `api/`), **Vite 6 + React 19** (not Next.js), `bun.lock`, `dist/`, root `CLAUDE.md`. A third tree, `C:\xampp\htdocs\Ethr-git-verify`, is that same repository on `main` at `d81d09c`. A fourth, `ethr-access`, is an earlier unrelated project.

The owner has confirmed `F:\et` is the project. **§5's identity block is stale and should be corrected to `F:\et` / `main` / `syntax-ict/Ethr.et.git`** — flagged for Phase 1.

> Any future session must confirm which tree it is in before reusing analysis. This pass began against the wrong assumption and the mistake was caught only by the §5 identity check.

---

## 1b. Architecture overview *(§65.2)*

**The directory naming is inverted from what it looks like** **[verified]**:

- **`api/`** is the entire Laravel backend — not a thin API layer
- **`src/`** is the Next.js *project root*; actual frontend source is nested at **`src/src/`**

Measured inventory **[verified]**:

| Item | Count |
|---|---|
| Eloquent models (`api/app/Models/*.php`) | **69** |
| Migrations (`api/database/migrations/*.php`) | **55** |
| Controllers (`api/app/Http/Controllers/**`) | **102** |
| Queued job classes (`api/app/Jobs/*.php`) | **15** |
| PHP test files (`api/tests/**/*Test.php`) | **141** |
| Vitest files (`src/src/test/**`) | **70** |
| Playwright specs (`src/e2e/*.spec.ts`) | **13** *(was 12; re-counted 2026-09-30. First measured run the same day: the functional suite, 125 tests, all passed on desktop Chromium — `./scripts/gates.sh e2e`)* |
| Markdown docs (`docs/**/*.md`) | **53** |

> These differ from figures circulating in the repo's own documents (which variously say 67 models, ~92 controllers, 144 tests). The numbers above are from `find`/`ls` in this tree today.

**Request path:** browser → Next.js `rewrites()` (`src/next.config.ts:88-100`) → Laravel `/api/v1` → controller → service → model. The frontend axios client uses a **relative** `baseURL: "/api/v1"` (`src/src/api/client.ts:14`) **[verified]**, so the rewrite is load-bearing for all API traffic.

**API contract is generated, not hand-written:** Scramble exports `api/openapi.json` (1.8 MB) → `src/scripts/generate-api.mjs` → `src/src/api/generated.ts`, with `scripts/api-types-check.sh` as a drift gate **[documented-done]**.

**Domain layer** lives in `api/app/Services/`: `Payroll/` (`PayrollEngine`, `TaxCalculator`, `PensionCalculator`, `OvertimeCalculator`, `LoanService`, `CostSharingService`, `PayslipPdfService`), `Attendance/` (`AttendanceEngine`, `ConflictResolver`, `ShiftMatcher`), `Leave/`, `Calendar/EthiopianCalendar`, plus Billing, Analytics, Report, Identity, Migration, Onboarding, Sso, Webhook.

---

## 2. Framework and runtime versions

**[verified]**

| Component | Version |
|---|---|
| PHP | `^8.2` (`api/composer.json`) |
| Laravel | `^12.0` |
| Next.js | `^16.2.9` (`src/package.json`) |
| React | `^19.2.7` |
| TypeScript | `^5.9.3` |

**Drift:** `docs/CLAUDE.md`'s "locked v1.0 stack" table states **Next.js 15**, while the lockfile and README say **16**. The table is stale on that row. *(Phase 1)*

---

## 3. Composer dependencies

Production: `laravel/framework`, `laravel/sanctum` ^4.3, `laravel/horizon` ^5.47, `laravel/reverb` ^1.4, `dedoc/scramble` ^0.13, `barryvdh/laravel-dompdf` ^3.1, `league/flysystem-aws-s3-v3`, `pragmarx/google2fa`, `sentry/sentry-laravel`.

Dev: `pestphp/pest`, `phpunit/phpunit` ^11.5.50, `larastan/larastan`, `laravel/pint`, `laravel/pail`, `laravel/sail`, `mockery`, `fakerphp/faker`.

### 3a. ~~BLOCKER~~ — Horizon hard-requires two extensions shared hosting rarely has — **RESOLVED**

> **Resolved, and this section was left reading as live. Corrected 2026-09-18.**
>
> Horizon was **removed** in `cdf85d1`. Re-verified today: `laravel/horizon` appears in
> neither `composer.json` (`require` *or* `require-dev`) nor `composer.lock` (`packages`
> *or* `packages-dev`), and a parse of every production package's platform requirements
> finds **zero** hard `ext-pcntl` / `ext-posix` requires.
>
> §15 row 6 of *this document* already records it as Resolved with the lockfile parsed.
> §3a and §13c did not carry the same note, so the same file said both things — and
> `docs/CLAUDE.md` was repeating the live version, which is the copy every session reads
> first.
>
> **Also checked, so it is not left hanging:** `SystemHealthService.php` and
> `QueueHealth.php` still mention Horizon, but only in comments explaining its removal.
> No code calls a Horizon class, so there is no runtime consequence.
>
> The evidence below is preserved as the original finding. The line reference no longer
> resolves, because the package is gone.

**[verified at the time]** `api/composer.lock:1999-2001`:

```json
"name": "laravel/horizon",
"require": { "ext-json": "*", "ext-pcntl": "*", "ext-posix": "*", ... }
```

These are `require`, **not** `suggest`. `composer install --no-dev` **fails outright** on any host without `pcntl`/`posix` — the normal case for shared PHP-FPM.

Nothing in the application depends on Horizon: `HorizonServiceProvider::class` is registered in `api/bootstrap/providers.php` **[verified]**, but there is **no `app/Providers/HorizonServiceProvider.php`**, so the `viewHorizon` gate is never defined and `/horizon` is unreachable outside `local` regardless.

**These are the only hard extension blockers in the entire dependency tree.**

---

## 4. npm dependencies

Radix UI primitives, `@tanstack/react-query` ^5, `@tanstack/react-table` ^8, `axios`, `react-hook-form` + `zod` ^4, `laravel-echo` + `pusher-js`, `recharts`, `html5-qrcode`, `@sentry/nextjs`, Tailwind ^4.3 via `@tailwindcss/postcss`.

`src/package.json` carries a hand-maintained `overrides` block pinning `postcss`, `sharp` and `nanoid`, with an `_overridesNote` recording the security rationale and a revisit condition. **Nothing re-checks that condition** — it will rot silently.

---

## 5. Database drivers — §4 finding

**[verified] There is no production PostgreSQL dependency in this codebase.**

- `DB_CONNECTION=mariadb` in both `api/.env.example` and `api/.env.production.example`
- `config/database.php` ships stock `pgsql`/`sqlsrv` connection blocks; **nothing selects them**
- Tests use SQLite in-memory (`api/phpunit.xml`)
- The only `pgsql` code path is a defensive branch inside the audit-log migration

**No PostgreSQL-to-MySQL conversion project is required.** Master plan §4's instruction to avoid an unnecessary conversion is satisfied by doing nothing.

**Migration scan (55 files)** **[verified]**:

| Feature | Present |
|---|---|
| `DB::statement` / `DB::unprepared` | 2 files only |
| Triggers | **2** (audit-log immutability — see §13b) |
| Fulltext index | 1 (`employees`) |
| JSON columns | 32 across 19 migrations |
| Stored procedures | none |
| Generated / virtual columns | none |
| CHECK constraints | none |
| Window functions / CTEs | none |
| JSON query operators | none |

The schema is materially more portable than the tooling around it.

**Index-length risk:** no `Schema::defaultStringLength()` override exists, so `string()` is `varchar(255)` at `utf8mb4` = 1020 bytes. `cache.key`, `sessions.id` and `job_batches.id` are 255-char primary keys. Fine on InnoDB `DYNAMIC` (MySQL >= 5.7.9 / MariaDB >= 10.2), but `migrate` fails on the *first* migrations under the older 767-byte limit. **Minimum server version must be confirmed on the host — NOT VERIFIED.**

---

## 6. Redis and Horizon dependencies

**[verified]** Redis coupling is **configuration-only**. A grep of `app/`, `routes/`, `bootstrap/` and `config/` (excluding `config/database.php` and `config/horizon.php`) for `Redis::`, `Illuminate\Support\Facades\Redis` and `Cache::lock` returns **nothing**. No application code calls Redis.

Horizon: see §3a. Removal is a package change plus one line in `bootstrap/providers.php`.

---

## 7. Queue architecture

**16 job classes**, all of them `ShouldQueue` **[re-measured 2026-09-25]**. *(Read **15** until
then — accurate when written; a sixteenth has since landed. The timeout table below was not
re-derived and still lists 15.)* Declared timeouts **[verified]**:

| Job | Timeout |
|---|---|
| `BackupTenantJob` | **900s** |
| `AccrueLeaveBalancesJob` | 600s |
| `CarryForwardLeaveBalancesJob` | 600s |
| `RunScheduledReportsJob` | 600s |
| `RunDashboardDigestsJob` | 600s |
| `ScanAttendanceAnomaliesJob` | 300s |
| `ScanMissingPunchesJob` | 300s |
| `SendApprovalRemindersJob` | 300s |
| `PullDeviceEventsJob` | 120s |
| `DispatchWebhookJob` | 30s |
| `CleanupExpiredDataJob`, `GenerateMonthlyInvoicesJob`, `HandleOverdueInvoicesJob`, `NotifyAnnouncementAudienceJob`, `NotifyExpiringTrialsJob` | not declared |

**Queue names in use:** `attendance`, `notifications`, `exports`, `default`. A bare `queue:work` reads only `default` (`DB_QUEUE=default`), so the other three would never drain.

### 7a. ~~DEFECT — `retry_after` is below five job timeouts~~ — **fixed 2026-09-15** (`76ca983`)

> Raised to 1200s, above `BackupTenantJob`'s 900s. Five jobs that declared **no** timeout at all now do — including `GenerateMonthlyInvoicesJob`, which is how the business bills; they had been silently inheriting the worker's 60s default, which also made the invariant uncomputable.
>
> `tests/Feature/QueueRetryAfterInvariantTest.php` asserts the invariant by reflection over the job classes, so a future long-running job fails the suite rather than quietly reintroducing the bug. Proven to fail at the old value.
>
> The original text follows, for the record.

**[verified]** `api/config/queue.php:43`:

```php
'retry_after' => (int) env('DB_QUEUE_RETRY_AFTER', 90),
```

90 seconds, against job timeouts of 300–900 seconds. Under the database queue driver a job still running at 90s is **re-reserved and executed a second time**. Affects backups, leave accrual, carry-forward, scheduled reports and dashboard digests — that is duplicate leave entitlement and duplicate backup writes.

This is a live correctness defect on any host using `QUEUE_CONNECTION=database`, not a shared-hosting-specific one.

---

## 8. Scheduled tasks

**14 entries** in `api/routes/console.php` **[re-measured 2026-09-25: 6 `Schedule::call`, 6
`Schedule::job`, 2 `Schedule::command`]**: `devices:sync` every 5 min; missing-punch scan 15:30;
anomaly scan 15:45; leave accrual monthly 1st 00:30; carry-forward yearly 1 Jan; expiring-trial
notices 05:00; scheduled reports hourly; dashboard digests hourly; approval reminders 06:00;
invoice generation monthly 1st 03:00; overdue invoices 04:00; cleanup 02:00; **`ethr:backup`
daily 01:00**; **the minute scheduler heartbeat** (`QueueHealth::beat()`).

> *Read **12** until 2026-09-25.* The two missing were the backup and the heartbeat — and the
> heartbeat is the one that makes the other thirteen observable, since it is what lets
> `ethr:queue:check` and `/api/v1/health` tell **quiet** from **dead**. `CronRunController`'s
> own docblock already said *"fourteen entries"*, so the two in-repo sources disagreed; 14 is
> the measurement.

Eight use `->withoutOverlapping()`, which is cache-lock backed. The `cache_locks` table exists, and `CACHE_STORE=database` locking was live-verified against real MariaDB **[documented-done]**, commit `7e31519`.

---

## 9. Filesystem assumptions

**[verified]**

- `api/app/Services/FileStorageService.php:64` resolves `config('filesystems.default')` — previously the literal `'minio'`, fixed in `80cac67`. **Storage backend is now a pure config switch**; preserve that property, it is the escape hatch if local disk proves too small.
- ~~`api/app/Services/Admin/SystemHealthService.php:66` **still hardcodes `Storage::disk('minio')`** — missed by `80cac67`.~~ **FIXED — re-measured 2026-09-25.** It now reads `Storage::disk(config('filesystems.default'))` at **`:95`**. The original finding is struck rather than deleted because it was correct when written and the consequence it named was real: the call sits inside `try/catch`, so it degraded to "unhealthy" rather than 500, and the admin health page — *the first thing an operator checks* — would have shown storage permanently red on any non-MinIO deployment. **Leaving it listed as broken would have misdirected the first hour of a shared-hosting deployment**, which is why this line was corrected rather than left to age.
- `api/public/storage` is a symlink to the Docker-absolute `/var/www/api/storage/app/public`. **It is not tracked in git** (`git ls-files` returns nothing), so it will not ship broken — but `storage:link` must run on the host.
- No writes outside `storage/` and `bootstrap/cache`. No `exec`, `shell_exec`, `proc_open`, `symlink` or `putenv` anywhere in `app/`.

---

## 10. Environment variables

**[verified]** The shipped templates contradict the config-file defaults:

| Key | `config/*.php` default | `api/.env.production.example` |
|---|---|---|
| `CACHE_STORE` | `database` | `redis` (line 73) |
| `QUEUE_CONNECTION` | `database` | `redis` (74) |
| `SESSION_DRIVER` | `database` | `redis` (75) |
| `FILESYSTEM_DISK` | `local` | `minio` (109) |
| `BROADCAST_CONNECTION` | `null` *(was `reverb` until 2026-09-25)* | `reverb` (95) |
| `DB_CONNECTION` | `sqlite` | `mariadb` (42) |
| `DB_HOST` | — | `mariadb` (43) |
| `MAIL_MAILER` | `log` | `smtp` (121) |

"It defaults to database" is true of the code and **false of the shipped templates**. Any non-Docker deployment needs an explicit template.

**Trap — superseded, and the instruction is now the wrong one.** This read: *"`BROADCAST_CONNECTION=null` must not be used. Laravel's `env()` converts the string `null` to PHP `null`, returning it *instead of* the default, and `BroadcastManager` then throws `Broadcast connection [] is not defined`. Use `log`."*

The mechanism is real and still worth knowing. The conclusion is not: `config/broadcasting.php:25` coalesces with `?? 'null'` precisely so the literal `null` resolves to the defined `null` connection, and `BroadcastConnectionConfigTest` pins that. The shared-hosting template deliberately uses `null` over `log` — `log` writes a line per broadcast against a fixed disk quota. Both values satisfy the 12 notification classes guarding on `config('broadcasting.default') === 'reverb'`, because both are strings.

---

## 11. Frontend architecture *(§65.7)*

**[verified]** Server-side feature census across 78 pages:

| Feature | Count |
|---|---|
| Route handlers (`route.ts`) | **0** |
| Server Actions (`'use server'`) | **0** |
| `cookies()` / `draftMode()` / `unstable_cache` / `revalidate*` | **0** |
| `next/image` usages | **0** |
| ISR / `export const revalidate` | **0** |
| Async server components doing server work | **1** — `src/src/app/(auth)/layout.tsx`, reading `headers()` |
| Dynamic `[id]` routes without `generateStaticParams` | 4 |

`src/next.config.ts` sets `output: "standalone"` (line 24), defines CSP/HSTS/X-Frame-Options/Permissions-Policy in `headers()` (33-77), and proxies `/api/*` and `/sanctum/*` via `rewrites()` (88-100).

**The application is already substantively a client-rendered SPA wearing a Next.js server shell.** The binding constraint is not server components — it is that `src/src/api/client.ts:14` uses a **relative** `baseURL`, so all API traffic depends on the `rewrites()` proxy. Any deployment without that proxy must supply an equivalent at the web-server layer.

`src/src/middleware.ts` performs admin-host redirects only, is self-declared non-authoritative (lines 19-21: *"Nginx … That is the authoritative control"*), and is **inert in production** — `src/.env.production` does not set `NEXT_PUBLIC_ROOT_DOMAIN`, and line 32 returns early without it.

Service worker `src/public/sw.js` registers at `scope: "/"` (`src/src/lib/hooks/useServiceWorker.ts:24`) and precaches absolute paths — **the app must be served from an origin root**, never a subdirectory. It intercepts `/api/` same-origin only (line 59), so a cross-origin API would silently disable its offline cache.

---

## 11b. Tenant isolation *(§65.8 — P0 per §27)*

### Scope establishment: fail-closed **[verified]**

`api/app/Traits/BelongsToTenant.php:17-25`:

```php
static::addGlobalScope('tenant', function (Builder $builder): void {
    $current = app(CurrentTenant::class);
    if ($current->resolved()) {
        $builder->where($builder->getModel()->getTable().'.tenant_id', $current->id());
    } else {
        $builder->whereRaw('0 = 1');
    }
});
```

**No tenant context yields no rows, not all rows.** This satisfies §28 Layer 1 and is the single most important fact in this section. The trait also auto-stamps `tenant_id` on create.

### Scope bypasses — measured

**[verified]** `withoutGlobalScope` / `withoutGlobalScopes` appears at **147 code sites** (comments excluded) across 29 directories. Of these, **35 have no `tenant_id`/`tenantId` token within a -4/+8-line window.**

Most of the 35 are legitimate:

- **Platform-admin surfaces** — `AdminTenantController`, `AdminDashboardController`, `PlatformAnalyticsService` query *across* tenants by design, behind `EnsurePlatformContext` middleware
- **The `Tenant` model itself** is not tenant-scoped
- **Pre-authentication lookups** — `AuthIdentifierResolver`, `PasswordResetController`, `OtpController`, `LoginRequest`, `SubdomainCheckController` necessarily run before a tenant is resolved
- **Global reference data** — `TaxBracket`, `Holiday` (national holidays are shared)
- **Queued jobs** run with no HTTP tenant context, so they *must* bypass and re-scope manually

The dominant safe pattern is **scoping by derivation** rather than by predicate: `AccountingExportService.php:41` filters `->where('payroll_run_id', $run->id)`, and `LeaveBalanceService.php:113` filters `->where('id', $balance->employee_id)` — both keyed on records already fetched under tenant scope.

**That is defensible, but it is convention, not enforcement.** Nothing detects a future edit that drops the derived key. There is no automated check; §28 Layer 4 does not exist in this codebase.

### P0-1 — Cross-tenant lookup in employee import **[verified]**

`api/app/Services/Import/EmployeeImporter.php:89-94`:

```php
$tenantId = $this->currentTenant->id();

foreach ($rows as $i => $row) {
    $rowKey = $importKey.'_'.($row['employee_code'] ?? $i);

    $existing = Employee::withoutGlobalScopes()->where('import_key', $rowKey)->first();
```

`$tenantId` is computed and **not used in this query**. The de-duplication check scans `employees` across **every tenant**.

Both inputs are caller-controlled. `api/app/Http/Requests/Employee/ImportCommitRequest.php`:

```php
'import_key'           => ['required', 'string', 'max:50'],
'rows.*.employee_code' => ['nullable', 'string', 'max:30'],
```

No uniqueness, no format constraint, no tenant binding — and `import_key` has no unique index (`0001_01_01_000003_create_organization_tables.php:137` declares a plain nullable string).

**Impact.** Tenant B submits an import whose `import_key` + `employee_code` collide with a row Tenant A already imported — values such as `batch-1` + `EMP001` are trivially guessable. The lookup finds Tenant A's employee, increments `skipped`, and **silently drops Tenant B's row**:

1. **Cross-tenant existence oracle** — the `skipped` count reveals whether another tenant used a given key pair.
2. **Silent data loss** — the employee is never created, and the response reports "skipped", not an error.

The asymmetry is telling: the sibling read path `EmployeeImportController::status()` runs `Employee::whereRaw("import_key LIKE ? ESCAPE '!'")` **without** `withoutGlobalScopes()`, so the global scope applies and it is correctly tenant-scoped. **The read path is scoped; the write path is not.**

Classification: **P0 tenant-isolation defect.** Remediation (adding a `tenant_id` predicate) is one line, but it changes behaviour on an import path and needs a regression test, so per §51 it is not fixed in Phase 0. See §16.1.

### §27's seven questions

| Question | Answer |
|---|---|
| How is tenant scope established? | `CurrentTenant` resolved by `ResolveTenant` middleware; enforced by the `BelongsToTenant` global scope **[verified]** |
| How is it validated? | `EnsureUserBelongsToTenant`; `EnsurePlatformContext` for admin routes **[verified]** |
| Can a user influence `tenant_id`? | `X-Tenant` is honoured only in `local`/`testing` per `src/src/api/client.ts:33-47`; **server-side enforcement NOT VERIFIED this pass** |
| Can raw SQL bypass scope? | **Yes** — 30 raw-SQL sites exist; each must self-scope. Not centrally enforced |
| Can a job run without tenant context? | **Yes, by design** — all 15 jobs bypass and re-scope manually |
| Can an export cross tenants? | Not found. `ReportEngine` sites all carry `tenant_id` predicates **[verified]** |
| Can an uploaded file cross tenants? | Not found. Paths are `tenants/{public_id}/…`, downloads use signed URLs **[verified]** |

**Verdict: tenant isolation is soundly designed and fail-closed at the ORM layer, with one confirmed defect (P0-1) and no automated protection against regression.**

---

## 11c. File uploads and audit logging

> **Two sections in this file are numbered `11c`.** This one, and *The tenant-scope bypass
> audit — first pass* further down. Deliberate, not an oversight — §11d records why
> neither is renumbered. **Citations of "§11c" elsewhere in the repository mean the bypass
> audit, not this section.**

**Uploads [verified]** — `api/app/Services/FileStorageService.php`: MIME detected at `:72` and re-verified post-upload at `:259`; GD guarded by `extension_loaded('gd')` at `:280`, `:321`, `:404`, so thumbnails degrade rather than fail; tenant-prefixed ULID paths `tenants/{public_id}/{directory}/{ulid}.ext`; private files served through signed `temporaryUrl()` against a disk with `'serve' => true`, which needs no `public/storage` symlink.

**Audit logging [verified]** — `AuditLog::record(...)` appears at **206 call sites** in `app/`, typically inside the same transaction as the mutation it records. Immutability is enforced by two database triggers (§13b).

---

## 12. Test status *(§65.9)*

**Backend suite, measured 2026-09-15 [verified]:**

```
$ php -d memory_limit=-1 vendor/bin/pest --compact
  Tests:    1673 passed (4966 assertions)
  Duration: 584.17s
  [exited with code 0]
```

> **Amended after first publication.** This section originally read `NOT MEASURED — Docker unavailable`, which was true of Docker and wrong about the machine: XAMPP provides native PHP 8.2.12 at `/c/xampp/php/php.exe` with `pdo_sqlite`, `mbstring`, `gd`, `dom` and `fileinfo` — everything `phpunit.xml` needs.
>
> The collection guard passes natively: **140 of 140** test classes collected. The lossy directory scan documented in `README.md` and `scripts/gates.sh:108-117` is a **Docker Desktop Windows bind-mount** artefact; a native run against a local disk does not have it. So the full suite is runnable here without Docker, which also means `gates.sh` gates are reachable in later phases.

This is the first measured backend figure in the repository. The seven documents listed in §12b carry six different numbers (954 / 1328 / 1330 / 1647 / 1652 / 1669), none of them dated to a run. **1673 / 4966 is the one with a command and an exit code attached.**

### 12c. PHPStan disagrees between this machine and CI — **CLOSED 2026-09-28: it was never the OS, it is `.env` presence**

> **Read this box first; the investigation below is kept because four of its hypotheses
> were wrong in instructive ways, but its central framing — "this machine versus CI" —
> was the wrong axis.**
>
> Measured by `.github/workflows/phpstan-divergence-probe.yml` (deleted 2026-09-30 — it
> only re-fired on edits to itself and its result is recorded here), which ran the
> `dumpType()` probe on the runner that produced the original errors, in two shapes:
>
> | Condition | Dumped type | `createToken()` |
> |---|---|---|
> | **A** — no `.env` | `Illuminate\Contracts\Auth\PasswordBroker` | **flagged** |
> | **B** — with `.env` | `Illuminate\Contracts\Auth\PasswordBroker` — *identical* | **not flagged** |
>
> Same runner, same PHP 8.2, same `composer.lock` (larastan v3.10.0, phpstan 2.2.2).
> Reproduced on both trigger paths (push and `workflow_dispatch`), runs `36412606831`
> and `36412639271`.
>
> **And this Windows machine reproduces condition A exactly** — hide `.env`, clear the
> result cache, and it reports
> `Call to an undefined method Illuminate\Contracts\Auth\PasswordBroker::createToken()`.
> So there is no cross-platform disagreement to explain. **`Windows vs Linux` and
> `the PHP patch build`, listed above as "still untested", are answered: neither is the
> variable.**
>
> **It is not `APP_KEY` either.** `.env` present with `APP_KEY=` empty: not flagged. The
> variable is the *file existing*, not any value in it.
>
> **Why run #56 and nothing since.** `gates.yml`'s `backend` job gained
> `cp .env.example .env` + `key:generate` **on 2026-09-16** — the fix for cause 4, 156
> tests dying on `MissingAppKeyException`. Run #56 was that same day and had no `.env`.
> Every run since has had one. The fix for a test failure silently changed what static
> analysis reports, which is why this looked like a platform mystery for twelve days.
>
> **The consequence is the opposite of reassuring, and is the reason this section
> mattered.** The four findings were *true* — `Illuminate\Contracts\Auth\PasswordBroker`
> genuinely declares only `sendResetLink()` and `reset()`, confirmed by direct
> reflection. The configuration that **hides** them is the one with `.env`, which is
> both this machine's shape and CI's shape today. So the gate as configured suppresses a
> whole class of true positive: **any method called on a facade-returned contract whose
> real implementation is reached through the container.** Deleting `.env` makes PHPStan
> stricter, not more broken. Nothing here is a reason to relax the gate; it is a reason
> to know what the gate does not see.
>
> **Mechanism — now strongly supported rather than hypothesised, with one gap stated.**
> The dumped type is the *interface* in both conditions, so this is not a return-type
> swap; §12c refuted that on 2026-09-17 and the probe agrees. What changes is whether a
> *call* on that interface-typed value is accepted. That asymmetry is exactly the
> signature predicted for `larastan/src/Methods/ManagersMethodsExtension.php`, which
> grants a manager's methods by resolving the value **through the live container** — it
> can only do that when the application boots, and the boot needs `.env`. What was
> **not** done: instrumenting that extension to observe it firing. The prediction and
> the observation match; the causal link is inferred from that match.
>
> **One contradiction left standing rather than tidied away.** The hypothesis table
> below records *"hid `.env`, set `BROADCAST_CONNECTION=null`, re-ran → `[OK] No
> errors`"*. Today, hiding `.env` flags the call — on this same machine. Since
> `config/broadcasting.php` has defaulted to `null` since 2026-09-25, that variable
> should no longer change anything. Either that measurement was mistaken or something
> else moved with it; it is **not resolved**, and it is recorded as a discrepancy rather
> than overwritten, because a measurement that contradicts a later one is evidence about
> the method, not noise.
>
> No PHPStan configuration was changed, and no error was suppressed, to close this.

CI run #56 (2026-09-16, commit `49e2ee9`) was the **first run in which PHPStan had ever executed** — until `phpstan_gate` stopped requiring a Docker container it had never run there at all. It reported exactly four errors, all the same shape:

```
app/Services/UserProvisioningService.php:109                    PasswordBroker::createToken()
app/Http/Controllers/Api/V1/Auth/PasswordResetController.php:70   PasswordBroker::createToken()
app/Http/Controllers/Api/V1/Auth/PasswordResetController.php:119  PasswordBroker::tokenExists()
app/Http/Controllers/Api/V1/Auth/PasswordResetController.php:149  PasswordBroker::deleteToken()
```

**A local run of the same PHPStan against the same lockfile reports `[OK] No errors`.** Ruled out, each by direct test rather than reasoning:

| Hypothesis | Test | Result |
|---|---|---|
| CI has no `.env`, changing Larastan's bootstrap | hid `.env`, re-ran | bootstrap threw (Reverb); **not** CI's case, which set `BROADCAST_CONNECTION` |
| …with `BROADCAST_CONNECTION=null`, as CI had | hid `.env`, set the variable, re-ran | `[OK] No errors` |

*(2026-09-25: both rows say "as CI has/sets" in the present tense. CI no longer sets the variable — `config/broadcasting.php` now defaults to `null`, so the no-`.env` bootstrap reaches the same state without it. The measurements stand; only the tense was corrected.)*
| Local `vendor/` drifted from `composer.lock` | compared installed vs lock | identical — larastan v3.10.0, phpstan 2.2.2, framework v12.64.0, php-parser v5.8.0 |
| Stale PHPStan result cache | `clear-result-cache`, re-ran | `[OK] No errors` |

| Path case-sensitivity in `phpstan-baseline.neon` | walked all **150** distinct `path:` entries, comparing each component against the real directory listing with exact string equality | every one resolves with exact case — **not the cause** |
| Laravel using a cached config, making the `.env` test meaningless | checked `bootstrap/cache/` | only `packages.php` and `services.php`, no `config.php`; the `.env` test above stands |

Case-sensitivity was written here as "the most likely candidate" before it was checked. It was checked, and it is wrong. Recorded rather than edited away, because a plausible-sounding untested hypothesis is exactly what this section exists to warn against.

**Still untested:** PHP patch version (local 8.2.12 via XAMPP; `shivammathur/setup-php` resolves `8.2` to its newest patch) and Windows vs Linux generally.

The likeliest remaining mechanism, offered as a hypothesis and labelled as one: Larastan boots the application to resolve a facade to its container binding. Resolved that way, `Password::broker()` goes through `PasswordBrokerManager::broker()`, whose body returns a concrete `Illuminate\Auth\Passwords\PasswordBroker` — which has the three methods. If the boot fails or is skipped, Larastan falls back to the facade's `@method` docblock, which names the *contract* — which does not. That would produce exactly this split. **Untested.**

The four findings themselves are true on both platforms and were fixed on their merits (`app/Support/PasswordTokens.php`) — `Illuminate\Contracts\Auth\PasswordBroker` genuinely declares only `sendResetLink()` and `reset()`. But **the divergence means a green local PHPStan does not imply a green CI PHPStan**, which is worth knowing before trusting either.

> **Re-opened and narrowed, 2026-09-17 — the leading hypothesis above is wrong, tested directly rather than reasoned about.**
>
> First, reproduced from scratch rather than trusted from memory: `git show` restored the exact two files to their state immediately before `bff4fb3` (the commit that introduced `PasswordTokens.php`), result cache cleared (`phpstan clear-result-cache`), and the real gate function run verbatim (`bash scripts/gates.sh backend`, not a hand-tuned `analyse` invocation). Result: **`[OK] No errors`**, on this machine, today, on the exact code that produced 4 errors in CI. The divergence is confirmed live, not archaeological.
>
> Then the hypothesis above — "Larastan resolves the facade to its concrete class when the app boots successfully" — was tested directly using PHPStan's own `\PHPStan\dumpType()` diagnostic, which prints what PHPStan actually infers for an expression, not what it should infer. Added a throwaway `app/ZZZDebugPhpstan.php`:
>
> ```php
> $broker = Password::broker();
> \PHPStan\dumpType($broker);   // -> Illuminate\Contracts\Auth\PasswordBroker
> $broker->createToken(new \App\Models\User);   // -> no error
> ```
>
> **The inferred type is the narrow interface, correctly — and the call is still not flagged.** So the hypothesis is refuted: it is not that app-boot success swaps in the concrete return type. Something else is letting a method call through on a value PHPStan itself reports as typed to an interface that, reflected directly at the PHP level (`(new ReflectionClass(PasswordBroker::class))->getMethods()`), genuinely has only `sendResetLink` and `reset` — confirmed on this exact vendored file, pinned by `composer.lock`, identical to whatever CI installs.
>
> **A more specific mechanism now exists to test, in place of the disproven one.** `vendor/larastan/larastan/src/Methods/ManagersMethodsExtension.php` grants extra methods to a value by resolving it through the live container and calling `->driver()` on it — but only when `$classReflection->is(Manager::class)`, i.e. when PHPStan considers the *value's* class to be `Illuminate\Support\Manager` (which `PasswordBrokerManager` extends) rather than the plain contract interface. Whether PHPStan consults this extension for a receiver statically typed as the *interface* — and whether that consultation itself depends on the container actually being reachable — is the next concrete thing to trace, not "boot succeeded or not" in the abstract.
>
> **What this rules out, precisely:** a config or invocation mismatch on this machine. Same command, same freshly-cleared cache, same gate function, same lockfile — the isolation is real. What remains open is genuinely internal to PHPStan/Larastan's interaction with either the OS or the exact PHP patch build, which this machine cannot distinguish from itself. Attempted a cross-OS check via a static, no-root PHP 8.2.32 Linux binary in WSL (no `sudo`, no Docker available for an apt-based or containerized PHP 8.2 on this host) — the download proved unreliable over two attempts today and was not completed. Left as the next concrete step, not abandoned: a working Linux PHP 8.2 build, `composer install --ignore-platform-reqs` against this same lockfile, and the identical `dumpType()` probe would either reproduce CI's error (confirming OS/build-specific PHPStan behaviour) or also pass (pointing at something GitHub-Actions-specific in how `shivammathur/setup-php` assembles the runtime, rather than Linux itself).

**File counts are static and were measured [verified]:** 141 PHP test files, 70 Vitest files, 12 Playwright specs. Frontend Vitest and Playwright counts remain **NOT MEASURED** — not run this pass.

Suites: `api/tests/{Unit,Feature,Performance}` — `phpunit.xml` declares only Unit and Feature as testsuites; Performance is deliberately outside them. Frontend: Vitest + MSW; Playwright projects `chromium-desktop` and `webkit-mobile`.

**Known coverage gaps [verified]:** no coverage instrumentation exists at all — `api/phpunit.xml` declares `<source>` but no `<coverage>` block, and `src/vitest.config.ts` has no `coverage` key. **No coverage figure can be stated and no threshold can regress.** `api/tests/Feature/Billing/` contains one file. `src/e2e/payroll.spec.ts` is 549 bytes and asserts only that the page renders a heading.

---

## 12b. Documentation inconsistencies *(§65.10)*

**[verified]** — Phase 1 consumes this directly.

1. **Nine stale `deployment/shared-hosting/` references** survive the move, in `docs/ROLLBACK_RUNBOOK.md`, `PRODUCTION_CHECKLIST.md`, `DATABASE_MIGRATION_PLAN.md`, `MIGRATION_STATE.md`, `docs/archive/migration/MIGRATION_CHANGELOG.md`, `docs/archive/migration/SHARED_HOSTING_MIGRATION_PLAN.md` — **and five inside the moved files themselves**, including `docs/deployment/shared-hosting/DEPLOYMENT.md:24`, a literal copy instruction naming a directory that no longer exists.
2. **`docs/AGENTS.md` is a 236-line-divergent fork of `docs/CLAUDE.md`**, still carrying the "Ignore ALL Git-related functionality" ban that commit `0997faa` explicitly retired. Two rule files, one corrected, one not.
3. **Four documents assert CI that does not exist** — `docs/CLAUDE.md:269,716`, `docs/AGENTS.md:227,604`, `docs/SECURITY.md:298`, `docs/security-audit.md:84`.
4. **Six different test counts across seven documents** — 954 / 1328 / 1330 / 1647 / 1652 / 1669. Only `docs/security-audit.md` carries a `Last reviewed:` stamp, and it is the most stale.
5. **Ten dead cross-references**, including a live markdown link at `README.md:122` to `ETHR_AUDIT_2026-08-14.md`, and a `docs/audits/` directory cited twice that has never existed.
6. **`docs/security-audit.md` prescribes `vendor/bin/pest` directly** — the command `README.md` documents as silently collecting 22 of 132 test classes and exiting green.
7. ~~**Stack-table drift** — `docs/CLAUDE.md` says Next.js 15; the lockfile says 16.~~ **Fixed 2026-09-16.** Both occurrences now read 16. The version was the smaller half of the problem: the same "v1.0 — Locked" table still lists Redis, Horizon, Reverb and MinIO, none of which are deployed to the shared-hosting target, and calls the infrastructure "Ethiopian VPS". The table is kept — it *is* the locked v1.0 specification — with a preamble naming each row that no longer ships and pointing at the decision that retired it.
8. **`docs/phases/` (252 KB) is self-declared unmaintained** by `README.md`, and still shipped.
9. **No `docs/README.md` index** for 53 files; `README.md` maps 8 of them.
10. **Master plan §5's repository identity block is wrong for this tree** (§1a).

### 12d. The Frontend CI job ran on an end-of-life Node **[found and FIXED 2026-09-16]**

`Frontend (i18n, Prettier, ESLint, tsc, Vitest)` had failed on every run since the workflows first executed. The cause was a single line: all four `setup-node` steps pinned `node-version: "20"`, and **Node 20 reached end-of-life on 2026-04-30** (`nodejs/Release/schedule.json`) — four and a half months before this was read.

**Measured on Linux (WSL Ubuntu 26.04), the two failing files, run in isolation:**

| Node | Result |
|---|---|
| 20.20.2 | 3 failed, 2 passed |
| 22.23.2 | 2 failed, 3 passed |
| 24.21.0 | **5 passed** |

Two independent causes, not one:

1. **`employees-import.test.tsx` (2 tests) — fails on Node 20 *and* 22.** The page posts `multipart/form-data` through axios. Probed directly: MSW's handler *is* invoked (hit count 1, `content-type: multipart/form-data; boundary=----formdata-undici-…`), but the promise never settles — a bare `apiClient.post` of a `FormData` hangs until the 20s test timeout. The request is intercepted before it leaves the process, so **no application code is involved**.
2. **`alert-thresholds-dialog.test.tsx` (1 test) — fails on Node 20 only.** This one was a real defect in the test. It waited on `findByText(/Turnover rate/)`, which is *also* the text Radix renders in the metric `<Select>` trigger — so the query resolved against the form control on the first poll and never waited for the rule list, leaving `getByText(/exceeds 5/)` to race the network. It passed on 22/24 by luck of timing. Now it waits on the rule's own text and asserts metric, operator, value and severity on one row, which is what the test's name always claimed. Green on 20, 22 and 24.

**Fix:** `.nvmrc` at the repository root declares `24`; all four `setup-node` steps read `node-version-file: .nvmrc`. One declaration, the same reason CI calls `gates.sh` rather than restating the gate list.

**Verified:** the full suite on Linux + Node 24 — the exact CI configuration — `73 passed (73)`, `473 passed (473)`. That is the first time the frontend suite has been run green in a CI-equivalent environment rather than only on a developer's Windows machine.

**What this does *not* claim.** It is not a finding that the product needs Node 24. `tsc`, ESLint, Prettier and i18n always passed on Node 20, and jsdom unit tests never exercised a production runtime. The application's floor is still Next 16's Node 20.9+, and which Node the shared host offers is **gate B5 — still unanswered**.

**Four hypotheses were tested before this, and all four were wrong.** Recorded so the work is not repeated — and because one of them was wrong in an instructive way:

| Hypothesis | Test | Result |
|---|---|---|
| `tsc` needs `.next/types`, absent on a clean checkout | deleted `.next/` entirely, ran the gate | passes — `tsc_gate`'s `next typegen` step handles it |
| ~~Node engine incompatibility (CI pins Node 20, local is 24)~~ | read `engines` from next/eslint/typescript/vitest | **WRONG — this was the cause.** Every package declares `>=20.9` or lower, and `setup-node` "20" does satisfy all of them, so the hypothesis was dismissed. Declared engine ranges say what a package *claims*; they say nothing about whether the test harness works. It should have been tested by running the suite on Node 20, not by reading metadata. |
| `node_modules` drifted from the lockfile | `npm ls --depth=0`, then a full `npm ci` | only extraneous `sharp` WASM fallbacks; nothing missing or invalid |
| Import path case-sensitivity (Linux resolves case-sensitively, Windows does not) | resolved **1,850** imports — 115 relative and 1,735 `@/` alias — comparing every path component against the real directory listing with exact string equality | zero mismatches, zero unresolved |

**The lesson is the one this file keeps having to relearn: read the output.** Job logs are not available to an anonymous client (REST API 403 "Must have admin rights to Repository"), so `scripts/gates.sh` was changed to publish the failing gate's output as a GitHub Actions *annotation*, which **is** readable signed-out. That named all three tests. Everything above followed in one pass. Four rounds of reasoning produced four wrong answers; one round of reading produced the right one.

> A self-inflicted delay worth recording: the first version of that annotation grepped the captured output for `FAIL`/`×` **and then** stripped ANSI escapes. Vitest colours those markers, so the pattern never matched and the annotation came back empty — which looked like "the gate failed silently" rather than "my grep is broken". Verified after reordering by running it against a deliberately failing test, since a green run has no `FAIL` lines and would have "passed" the check while proving nothing.

### 12g. The frontend rendered timestamps in the browser's timezone **[found and FIXED 2026-09-16]**

> **Resolved.** The requirement was already settled in planning and is not an open question: **ETHR displays timestamps in the tenant's configured IANA timezone, defaulting to `Africa/Addis_Ababa`.** UTC remains the storage and transport baseline; conversion happens at the display boundary. An earlier draft of this section framed it as a product decision — it was not one, and that framing is corrected here rather than deleted.
>
> **What was implemented**
>
> | | |
> |---|---|
> | `lib/utils/date.ts` | Every formatter takes an optional IANA `timeZone`, defaulting to `DEFAULT_TIMEZONE` = `Africa/Addis_Ababa`. `resolveTimeZone()` validates it against `Intl` and falls back rather than throwing. |
> | `lib/hooks/useTenantTimezone.ts` | `useTenantTimezone()` and `useDateFormatters()` read `tenant.timezone` from the **existing** `/auth/me` TanStack query. |
> | `features/auth/api.ts` | `tenant.timezone` declared on `MeResponse`. |
> | 3 call sites | attendance page, announcements widget, recent activity — migrated to the hook. |
>
> **No new request, no provider, no prop drilling.** `TenantResource` has always returned `timezone`; the frontend type simply never declared it, so nothing could use it. That is why this is a contained change rather than a refactor.
>
> **Pure functions stay pure.** The zone is a parameter with a correct default, not injected context — so a call site that has not been migrated still renders Addis time rather than falling back to the host clock. That property is what makes this safe to land incrementally.
>
> **No fixed offset anywhere.** Zones are IANA names, never `+03:00`. Addis does not observe DST, but the tenant zone is configurable and other zones do; two tests pin a DST transition (`Europe/London` in January vs July) to keep it that way.
>
> **Determinism.** The tests set no `TZ`. Removing the `timeZone` option, i.e. reverting to the old behaviour, fails **9 of 20**.
>
> **The inline call sites are now migrated too — 2026-09-16.** 30 inline `toLocale*` date expressions across 20 files, classified one at a time rather than replaced globally, because three of them should *not* have taken a tenant zone.
>
> | Classification | Sites | Treatment |
> |---|---|---|
> | Instants — audit and event timestamps, webhook triggers, QR expiry, report schedules, last login, last sync, kiosk-session activity, trial and subscription dates, invoice `paid_at`, announcement and approval dates | 28 | `useDateFormatters()` |
> | Calendar date — `Invoice::$casts` types `due_date` as `date`; the dashboard chart axis labels `Y-m-d` days | 2 | `formatDateOnly` / `formatWeekday`, which apply **no** zone |
> | Local UI state — the leave calendar's month label | 1 | **Preserved**, and commented so it survives the next sweep |
> | Standalone — the kiosk wall clock | 3 | Pinned to the default; see below |
>
> **A defect the migration exposed.** `formatDate` applied the tenant zone to bare `YYYY-MM-DD` strings. Those carry no time of day, so there is nothing to convert — and converting one into a zone behind UTC moves it to the previous day. Measured: `formatDate("2026-10-01", "America/New_York")` returned **`30 Sept 2026`**. Ethiopian tenants sit at UTC+3 and could never have seen it, which is exactly why it could have stayed indefinitely. `formatDate` now detects a date-only value and renders it as written; `formatDateOnly` states the same intent explicitly for values that arrive from a Laravel `date` cast with a midnight time component.
>
> **The kiosk is pinned, not solved.** `/kiosk/authenticate` returns the tenant's name, subdomain and logo — not its timezone — and the kiosk has no authenticated session to ask. Its clock now uses `DEFAULT_TIMEZONE` rather than the device's own, which is the same fallback every other screen uses when the tenant is unknown and which a mis-set kiosk OS cannot skew. **A tenant on another zone still sees Addis there.** Closing it means adding `timezone` to that payload — additive, but the response is explicitly typed in `openapi.json`, so it needs a contract regeneration against a migrated database. Not done here.
>
> **Host independence, measured rather than asserted.** 44 tests across `date-utils`, `audit-log-timezone`, `webhook-deliveries` and `active-sessions`, run under six host zones on Linux + Node 24:
>
> ```
> TZ=UTC                 44 passed    TZ=America/New_York    44 passed
> TZ=Africa/Addis_Ababa  44 passed    TZ=Europe/London       44 passed
> TZ=Africa/Nairobi      44 passed    TZ=Pacific/Kiritimati  44 passed
> ```
>
> That matrix had to run in WSL: **Node on this Windows host ignores `TZ`.** `TZ=America/New_York node -e "…resolvedOptions().timeZone"` still reports `Africa/Nairobi`. Any earlier claim on this machine that a test "passes under TZ=X" was therefore measuring nothing — recorded because it is an easy mistake to repeat.
>
> The first version of the coincidence guard asserted `resolvedOptions().timeZone !== "Pacific/Kiritimati"`, and was the single failure under `TZ=Pacific/Kiritimati` — a test that fails on a legitimate host is a flaky test. It now asserts that one instant renders as four *distinct* strings across four zones, which a host-clock implementation collapses to one and which holds on every host.
>
> **Mutation-checked.** Reverting the date-only guard fails 1 test; reverting the audit-log and webhook-delivery migrations fails 5. The tests fail against the old behaviour rather than merely describing the new one.
>
> **Still open, and a different axis:** several `.toLocaleString()` calls on *numbers* pass no locale at all — `grade-salary-steps-dialog.tsx:143-144`, the device record counts — so thousands separators follow the browser. Not a timezone problem and not changed here, but the same class of host-dependent rendering.

The original finding follows, for the record.

Convention #2 is "Store all timestamps in UTC. Display in EAT (Africa/Addis_Ababa, UTC+3)."

`src/src/lib/utils/date.ts` — `formatDate`, `formatDateTime`, `formatTime`, `timeAgo` — passes **no `timeZone` option** to `toLocaleDateString` / `toLocaleString` / `toLocaleTimeString`. A grep for `timeZone` across the whole frontend returns **nothing**. So every rendered timestamp follows whatever timezone the browser is set to.

`formatTime` is what the attendance page shows for a punch (`app/(dashboard)/attendance/page.tsx:58`). A check-in stored as `05:30Z` displays as **08:30** to a browser in Addis and **05:30** to a browser in UTC — against the same employee, on the same shift.

**Why it has not been noticed:** users are in Ethiopia and their browsers are set accordingly, so the host timezone and the intended one coincide. The machine this was measured on is `Africa/Nairobi` — UTC+3, the same offset as EAT — so the formatters render correctly here by luck of the host clock.

**Why it is not fixed here.** There are two defensible answers and they are not equivalent:

1. **Always EAT.** Matches convention #2's literal wording, and is right if the product is only ever used inside Ethiopia.
2. **The tenant's configured timezone.** The product already stores one — `features/settings/components/organization-card.tsx` exposes a `timezone` field defaulting to `Africa/Addis_Ababa` — and these pure functions have no access to it, so honouring it needs the tenant timezone threaded through a context or passed by every caller.

Picking (1) would quietly break any tenant that has set a different zone, and that setting exists. **This is an owner decision, not a refactor.**

`src/test/date-utils.test.ts` pins current behaviour with `process.env.TZ` set to UTC before import, so the tests are deterministic on any runner and will fail loudly when this is changed.

> **A second environment-dependence found while writing those tests.** en-GB renders September as `Sep` under older ICU and `Sept` under newer. Asserting either literal would pass on one runtime and fail on the other, so the month is matched as `/Sept?/` while the day, year and time are asserted exactly. CI and local development now both run Node 24 (§12d), so the two agree today — the loose matcher is kept because agreeing *today* is not the same as being version-independent, and this is exactly the class of drift that hid §12d for fifty runs.

### 12h. The query cache had no session boundary **[found and FIXED 2026-09-17]**

An audit of the TanStack Query layer, prompted by the `api.ts` modules sitting at 0% coverage. The coverage number was the reason to look; it is not what was found.

**The structural fact everything else follows from.** `app/providers.tsx` creates **one** `QueryClient` in `useState` and never replaces it, so every response cached during a session stays in memory for as long as the page lives. Default `staleTime` is 60s; `/auth/me` is 5 minutes.

**No query key carries a tenant or user discriminator** — they are `["users", params]`, `["employees", …]`, `["auth", "me"]`. That is not itself wrong, because a key only has to be unique within one cache. It does mean isolation rests entirely on two things: the server scoping every response to the session, and **the cache being destroyed whenever the identity behind it changes**. The first was never in doubt. The second had a hole.

| Identity change | Behaviour | Verdict |
|---|---|---|
| Impersonation start | `window.location.href` — full reload, with a comment saying exactly why | correct |
| Impersonation exit | `window.location.href` | correct |
| Session expiry (401, refresh failed) | interceptor hard-navigates | correct |
| Impersonation claim | lands cross-host (`admin.ethr.et` → `{tenant}.ethr.et`), so always a new document | correct, structurally |
| **Log out** | cleared and navigated **only on success** | **defect** |
| **Log in** (password, MFA, OTP) | `router.push("/dashboard")` — SPA, cache survives | **defect** |

Those two compose. `AuthGuard` sends a failed session to `/login` with `router.replace`, which keeps the JS context alive; the login form then left for `/dashboard` with `router.push`. Between two SPA transitions the cache is never dropped, so the next person to sign in on that tab inherits whatever the previous one had loaded — and since the keys carry no tenant, across tenants.

**Four defects, each reproduced by a failing test before it was fixed:**

| | What was wrong |
|---|---|
| `useLogout` | Cleared the cache and navigated in `onSuccess`. Neither call site passes an `onError`, so a failed request — offline, API down, token already expired — did **nothing at all**: no navigation, no clear, no message. The person clicked Log Out and was left on a populated dashboard believing they had. For a product that advertises itself as offline-first, that is not an edge case. Now `onSettled`: the server call is how we additionally ask for the token to be revoked, but it cannot decide whether the local session ends. |
| Login / MFA / OTP forms | Now clear the cache before navigating. Authenticating starts a new session, so it starts a new cache. |
| `useUpdateUser` | Invalidated `["users"]` only. The payload carries `role` and `custom_role_id`, and every `can.*` flag and `<RoleGate>` reads the `permissions` array from `/auth/me`, so editing **your own** account left the whole interface authorizing against the role you had just left, for up to five minutes. |
| `useUpdateCustomRole` | Same, via the role rather than the user. |

**On severity, precisely.** The last two are not privilege escalation — the server enforces regardless, and these are cache-lifetime bugs in the client. What they produce is an interface that disagrees with the API it is talking to, in both directions: a removed permission keeps being offered and then fails, and a granted one stays hidden, so the admin who just granted it concludes it did not work.

**The fixes are narrow on purpose.** `useUpdateUser` compares the edited `publicId` against the cached current user and refetches `/auth/me` **only** when they match — an admin working down a list of staff should not refetch their own identity on every row. `useUpdateCustomRole` refetches only when the payload contains `permissions`, since renaming a role cannot change anyone's abilities. Both distinctions are pinned by tests that assert the *absence* of a refetch, so a later change cannot pass by invalidating everything.

**Audited and found correct**, recorded so the work is not repeated: `reports/api.ts` (save/delete invalidate saved *and* scheduled; generate and export are stateless), `shifts/api.ts`, `announcements/api.ts` (prefix invalidation covers list, detail and schedule), `dashboard/team-api.ts` (no mutations; `period` and `month` are correctly part of the keys), and the two `employees/page.tsx` "mutations", which are CSV exports with nothing to invalidate.

**What remains true and worth watching.** The keys are still tenant-agnostic, so this class is closed by *behaviour*, not by structure: any future path that changes identity without clearing or reloading reopens it. The four tests added here (`logout-cache`, `login-cache-boundary`, `users-roles-cache`) assert the boundary rather than the scenario, so they fail on the mechanism rather than on one route.

Gates on the change: frontend **80 files / 513 tests**, i18n, Prettier, ESLint, tsc, `next build`, docs — all green.

---

### 12f. Frontend coverage — first measurement **[verified 2026-09-16]**

```
$ cd src && npx vitest run --coverage --coverage.reporter=text-summary
  Test Files  70 passed (70)
       Tests  435 passed (435)

  Statements   : 32.34% ( 15287/47260 )
  Branches     : 69.81% ( 1781/2551 )
  Functions    : 58.97% ( 700/1187 )
  Lines        : 32.34% ( 15287/47260 )
```

**321 files in the report, and 170 of them at 0%** (measured before the offline-pipeline tests of 2026-09-16; see the note below) — better than half the frontend is never imported by any test. That is the number worth carrying, more than the percentage: the 32% is diluted by large files partially touched, while the 170 are untouched entirely.

The denominator is honest. Vitest 2's `coverage.all` counts files no test imports, which is why the zero-coverage files appear at all; a report that only counted imported files would have shown a much higher and much less useful figure.

Branches at 69.81% against statements at 32.34% is the expected shape: the code that *is* exercised is exercised fairly thoroughly, and the gap is breadth, not depth.

Needed `@vitest/coverage-v8`, pinned to `2.1.9` to match `vitest` — the provider and the runner are versioned together. No extension, unlike the backend (§12e).

**Not wired into `scripts/gates.sh`.** It roughly doubles the frontend gate's wall time (127s against ~60s), and a threshold set at today's 32% would be a number nobody chose. Run it deliberately, the way `security` and `performance` are run.

#### What was done with the measurement, 2026-09-16

The 170 were classified by what the file does rather than by how many statements it holds. 77 of them are `app/(dashboard)` pages — presentational, and better served by Playwright than by unit tests. The risk was concentrated somewhere else entirely, and in one place the coverage was **inverted**:

| File | Before | After |
|---|---|---|
| `components/shared/offline-banner.tsx` — the badge that *displays* the pending count | 97.05% | 97.05% |
| `lib/offline-queue.ts` — the IndexedDB store holding unsent punches | **2.7%** | **91.89%** |
| `lib/hooks/useOfflineSync.ts` — the engine that empties the queue | **0%** | **96.66%** |

ETHR is offline-first. A punch captured with no signal lives only in that store until the sync engine delivers it, and **the backend cannot compensate for a failure there** — a record that never arrives cannot be reconciled server-side. The UI reporting the queue was thoroughly tested; the code responsible for not losing it was not tested at all.

18 tests across the two files, each written against a way a punch is lost or double-counted. Both suites were verified by mutation rather than assumed: making `markSyncError` also mark a record synced, and making the sync engine treat `duplicate` as a failure, each failed exactly the tests that assert the property and no others.

Total coverage moved **32.34% → 32.74%**. That the headline barely moved is the point — the files were chosen for what they do, not for their statement count.

**Still at 0% and worth a look next**, in rough risk order: `lib/utils/date.ts` (35 stmts — date handling under convention #2's UTC-store / EAT-display split), `components/shared/auth-guard.tsx` (26 — a route authorization control, though defence-in-depth since the API enforces independently), `features/auth/sessions-api.ts` (50 — session revocation), and `app/kiosk/page.tsx` (417 — shared-device PIN check-in, which captures attendance).

### 12e. Backend coverage needs a PHP extension — `phpdbg` is not a way round it **[instrument built 2026-09-23; no figure yet]**

> **The extension is now supplied in CI.** `.github/workflows/gates.yml` carries a
> `Backend coverage (PCOV)` job — `coverage: pcov` on `setup-php`, its own job so the other
> four keep `coverage: none` and stay fast — running `./scripts/gates.sh coverage`.
>
> **MEASURED 2026-09-23, first run: `Total: 86.7 %`** — CI run 35891128495, job
> *Backend coverage (PCOV)*, green. Reproduced on `main` the same day (run 35894050411).
>
> **Floor set 2026-09-23: `--min=85`**, owner's decision, against that measured 86.7%
> baseline — 1.7 points of headroom. It is a **ratchet against regression, not a target**:
> it fails when coverage drops and says nothing about whether 86.7% is enough. Raising it
> means measuring again first.
>
> The gate **refuses rather than reporting 0%** when no driver is loaded, and that refusal is
> the reason it is worth having. A coverage run with no driver does not error in any obvious
> way — it is the trap described below — and a gate answering "0%" because the instrument is
> missing would be the same class of green lie as the 21-of-132 Pest collection. The refusal
> path was exercised on a machine with neither extension before the job was written.

Risk 10 is "no coverage instrumentation". The obvious dodge is `phpdbg`, which ships with XAMPP and historically produced coverage without installing anything:

```
phpdbg -qrr vendor/bin/pest --coverage
```

**It does not work, and the reason is not obvious from the error.** Pest reports `Coverage not found in path: vendor/pestphp/pest/.temp/coverage.php`, which reads like a Pest bug. It is not. `phpunit/php-code-coverage` **removed the PHPDBG driver in v10**; this project is on **11.0.12**, and `vendor/phpunit/php-code-coverage/src/Driver/` contains exactly two drivers:

```
PcovDriver.php
XdebugDriver.php
```

Nor can PHPUnit be called directly to route around Pest — `vendor/bin/phpunit` refuses with `InvalidPestCommand: Please run [./vendor/bin/pest] instead`.

So backend coverage requires **PCOV or Xdebug installed into the PHP runtime**. PCOV is the better choice for a coverage-only job: it is far faster than Xdebug and does nothing else, whereas Xdebug slows every run it is loaded into.

This is recorded because `phpdbg` being on PATH makes the dodge look available, and the failure mode points at the wrong component. Anyone who tries it will lose the same twenty minutes.

Frontend coverage is unaffected — Vitest uses v8 coverage and needs no extension.

### 12g. What 86.7% hides — the zero-coverage files **[measured 2026-09-23]**

A high total is the least interesting thing a first coverage run tells you. These files are
at **0.0%** with 1903 tests running around them, and two of them enforce conventions this
repository states as non-negotiable:

| File | Coverage | Why it matters |
|---|---|---|
| `Traits/HasAuditLog` | ~~**0.0%**~~ **covered 2026-09-23** | Convention 5 is the immutable audit log. **The zero was not "the audit log is untested" — it was that `audit()` has no callers at all**: zero in `app/`, zero in `tests/`, while **210** sites call `AuditLog::record()` directly. `HasAuditLogTest` now covers it, and says in its own header that this raises the number on code nothing uses. **Whether to delete the trait instead is open and is the owner's** |
| `Traits/NeverDelete` | ~~**0.0%**~~ **covered 2026-09-23** | Convention 14's "Never delete" rows — attendance, payroll entries, payroll runs, audit logs. `docs/CLAUDE.md` already records the soft-delete table as *"a convention, not a control"* with four tests against fifteen rows. **This is the same finding from the other side, now measured.** The zero had a specific cause: `AuditLogImmutabilityTest` proves a row cannot be deleted **via `DB::table(...)->delete()`**, which exercises the database trigger and never the model. `NeverDeleteTest` covers the Eloquent layer, and pins the policy-to-code binding — removing the trait from one of the four models now fails a test |
| `Traits/DispatchesWebhooks` | 14.3% | The dispatch path is covered at the service; the trait that triggers it is not |
| `Services/Sso/SsoUser`, `Notifications/PasswordResetLinkNotification`, `Notifications/MissingPunchNotification`, `Notifications/AttendanceCorrectionRequestedNotification` | **0.0%** | — |
| **Twelve policies** — `Announcement`, `ApiKey`, `AttendanceCorrection`, `AttendanceRecord`, `Branch`, `CustomRole`, `Department`, `Device`, `Holiday`, `Shift`, `Tenant`, `Webhook` | **0.0%** | **Verified 2026-09-23 — see §12h; eleven DELETED 2026-09-23, see §12i.** Not an authorisation gap: the endpoints are authorised and these classes were simply never called. **`AttendanceRecord` was held back — it was the one of the twelve that is not a duplicate, and §12i records the under-scoped endpoint that finding exposed.** *(The row said "Eleven" and listed twelve.)* |

Lowest non-zero, all device adapters and SSO: `ZktecoAdapter` 46.2%, `SupremaAdapter` 47.1%,
`HikvisionAdapter` 59.8%, `SamlProvider` 37.2%. Every one talks to hardware or an external
IdP this project has never had in front of it — expected, and the reason **G0-J and the
device rows of Gate 0 are measurements nobody has taken**.

**No threshold is set anywhere.** 86.7% is a baseline to compare against, not a bar to clear,
and picking a floor is the owner's call. *(Superseded 2026-09-23: a floor of `--min=85` was
set against this baseline — §12e.)*

### 12h. The twelve policies at 0.0% — resolved, and §12g's first explanation was wrong **[verified 2026-09-23]**

§12g said the policy classes were *"reached through HTTP tests that assert the outcome, so
the policy classes themselves show no lines"*, and flagged it unverified. **That reasoning is
false, and it is worth saying why before the conclusion:** PCOV records lines that *execute*.
If a policy method ran — whatever the test then asserted — its lines would be covered. 0.0%
cannot mean "covered indirectly"; it can only mean **the method never runs**.

**It never runs. Here is the mechanism, read from the code:**

- The controllers on these resources authorise with a **permission-string ability**:
  `Gate::authorize('org.view')` (`Organization/BranchController.php:72`), not
  `$this->authorize('view', $branch)`.
- `AppServiceProvider:263` installs a **`Gate::before`** hook: any ability
  `Permission::isKnownAbility()` recognises returns `$user->hasPermission($ability)` — a
  definitive `true`/`false` that **short-circuits the rest of the gate pipeline, model
  policies included**.
- So `Gate::policy(Branch::class, BranchPolicy::class)` (`:243`) is registered and never
  consulted. **Zero model-style `authorize()` calls exist for any of the twelve.**

**This is not a security gap, and convention 7 holds.** The convention reads *"authorized via
`Policy` **or** `Gate`"*, and these take the Gate path, backed by the permission system.
Sixteen model-style `authorize()` calls do exist elsewhere — `EmployeeController:187,200,225`,
`PayrollController:105,114` — which is why `EmployeePolicy` (57.1%), `PayrollRunPolicy`
(87.5%) and `LeaveRequestPolicy` (76.2%) carry coverage. **Both patterns are in use; these
twelve are on the side that does not reach a policy.**

**Nor do the two paths disagree.** `BranchPolicy::view()` is
`return $user->hasPermission('org.view')` — byte for byte what the controller's
`Gate::authorize('org.view')` resolves to through the hook. The policies **duplicate** the
check they would delegate to, so they are redundant rather than divergent, and no behaviour
is hiding behind the choice of path.

**What is left is a latent trap, not a live defect.** Twelve registered policies that no test
has ever executed. Write `$this->authorize('view', $branch)` tomorrow — `view` is not a known
Permission ability, so `Gate::before` returns null and `BranchPolicy` **would** be consulted,
for the first time ever, in production. Its logic is currently unverified by anything.
**Deleting them or exercising them is an owner decision**; this section only establishes
which one is being decided.

### 12i. Eleven of the twelve policies deleted — and the twelfth was not dead **[done 2026-09-23]**

Owner decision on the choice §12h put up: **delete**. Eleven are gone, with their
`Gate::policy()` registrations, their imports and the eleven now-orphaned model imports in
`AppServiceProvider`. Nine policy classes remain and nine registrations remain, one per file.

`AttendanceRecordPolicy` was **held back**, because reading the twelve before deleting them
showed §12h's central claim is true of eleven and **false of one**.

**§12h said the policies "duplicate the check they would delegate to, so they are redundant
rather than divergent."** Eleven are exactly that — a single
`return $user->hasPermission('...')`. `AttendanceRecordPolicy::view()` is not:

```php
if (! $user->hasPermission('attendance.view')) { return false; }
if ($user->orgScope() === OrgScope::ALL)       { return true; }
if (! $record->relationLoaded('employee'))     { $record->load('employee'); }

return $record->employee && $user->canAccessEmployee($record->employee);
```

That is a **row-level** check. No permission string performs it, so deleting this class would
have discarded the only written expression of it — and it is missing from the live path.

#### The finding that fell out of the deletion — `GET /attendance/{attendanceRecord}` is not org-scoped

`AttendanceController::show()` authorises on the ability alone and returns the record:

```php
public function show(AttendanceRecord $attendanceRecord): AttendanceRecordResource
{
    Gate::authorize('attendance.view');
    $attendanceRecord->load('employee', 'shift');

    return new AttendanceRecordResource($attendanceRecord);
}
```

Five facts, each read from the code rather than inferred:

1. `attendance.view` is in the **`$everyone`** grant list — `PermissionSeeder.php:215`. Every
   authenticated user in a tenant holds it, down to `OrgScope::SELF`.
2. `Gate::before` recognises it as a known ability and returns `hasPermission(...)` — **true** —
   which short-circuits the pipeline, so `AttendanceRecordPolicy::view()` is never consulted.
3. ~~The route binds on the **primary key**, so the identifier is a sequential integer.~~
   **WRONG, corrected 2026-09-23 — see the correction below.** The route binds on
   `public_id`, a ULID.
4. `show()` applies **no** `scopeAccessibleEmployees()`. Every sibling endpoint does —
   `AttendanceController:131`, `:154`, `:210`, `:214`.
5. `AttendanceRecordResource` returns the employee, `check_in`, `check_out`, `status` and
   **`latitude` / `longitude`** — where a colleague physically was when they punched.

~~**So any authenticated employee can read any attendance record in their own tenant by
incrementing an integer.**~~ **The claim is right about the missing check and wrong about how
it is reached — corrected immediately below.**

**Scope of it, stated precisely.** This is **within-tenant**, not cross-tenant.
`AttendanceRecord` uses `BelongsToTenant` (`AttendanceRecord.php:27`), so the global scope
applies to route-model binding and another tenant's row resolves to a 404. Tenant isolation —
the property this codebase is most careful about — holds. What does not hold is the
**org-hierarchy** boundary *inside* a tenant, which `ScopesEmployeeAccess` exists to enforce
and which the list endpoints enforce correctly.

**Not fixed here, deliberately.** The fix is one line — `Gate::authorize('view', $attendanceRecord)`
in place of `Gate::authorize('attendance.view')`, which routes through the policy that already
holds the correct logic — but it is a **behaviour change on a live endpoint**: today every
employee can read every record, and afterwards most cannot. That is the intended behaviour and
also a visible change for anyone relying on the current one, so it is the owner's to authorise,
not a cleanup to slip into a deletion PR. `AttendanceRecordPolicy` stays registered and intact
so the fix stays one line.

**The lesson is the one this file keeps recording.** §12h reasoned about the twelve as a class
and reached a conclusion that was right eleven times out of twelve. The whole point of §11d's
"106 of 156 prove their own safety" was that a property holding for a class says nothing about
a member — and the same mistake was made one section later, on a smaller scale, by a reader who
had just written that warning down. **Reading the twelve took about four minutes.** Nothing but
opening the files would have found this: the coverage number said 0.0% for all twelve alike,
and 0.0% is exactly as consistent with "harmless duplicate" as with "the only copy of a missing
check."

**What the deletion does and does not buy.** Eleven fewer classes that no test executes, so the
latent trap §12h named is eleven-twelfths closed: writing `$this->authorize('view', $branch)`
tomorrow now denies with a 403 — Laravel finds no policy, no ability, and fails closed — rather
than silently consulting unverified logic. It buys **no** behaviour change on any live endpoint;
every one of the eleven was unreachable, verified four ways before removal (no `authorizeResource`,
no `can:` middleware, no model-style `authorize()`, and no reference anywhere outside the
registration and its import).

### 12j. §12i said "incrementing an integer". It binds on a ULID — and the real route in was worse **[corrected and FIXED 2026-09-23]**

**The correction first, because it is the part that was shipped wrong.** §12i point 3 said the
route binds on the primary key and the identifier is "a sequential integer". It is not.
`AttendanceRecord` uses `HasPublicId`, and that trait declares
`getRouteKeyName(): string { return 'public_id'; }` — a ULID. The check that produced the
error was `grep getRouteKeyName app/Models/AttendanceRecord.php`, which returns nothing,
read as "no override, so the primary key". **A model's traits are part of the model.** The
same claim went into the commit message and PR #86's body and was merged before it was caught.

**A ULID is not guessable**: 48 bits of millisecond timestamp and 80 bits of randomness, so
knowing roughly when a record was created still leaves 80 bits. So the endpoint was never
enumerable, and §12i overstated how the gap is reached.

**Everything else in §12i stands, and understated the gap in a different direction.** The
missing check was real, and there was a second endpoint with the same defect and an
identifier that is simply *handed out*:

| Endpoint | Authorised on | Org scope | Identifier |
|---|---|---|---|
| `GET /attendance/{attendanceRecord}` | `attendance.view` — `$everyone` | **none** | record ULID |
| `GET /employees/{employee}/attendance/timeline` | `attendance.view` — `$everyone` | **none** | employee ULID |
| `GET /employees/reporting-tree` | `employee.viewAny` — supervisor+ | **none** | *returns* every employee ULID |

The timeline returns **90 days by default** of one named employee's check-in and check-out
times. `EmployeeController::reportingTree()` builds the whole tenant's chart from every root
with `directReportsRecursive` and applies no `scopeAccessibleEmployees()` — its sibling
`index()` on the next line does.

**So the chain needs no guessing at all.** A `SUPERVISOR` — `OrgScope::DIRECT_REPORTS`, holding
`employee.viewAny` — reads the reporting tree, gets every employee's `public_id`, and reads the
90-day attendance timeline of anyone in the tenant. That defeats org scoping for every role
whose scope is narrower than `ALL`, which is what `ScopesEmployeeAccess` exists to enforce.
It is a bigger hole than the one §12i described, reached by a supported feature rather than
by brute force.

**Fixed, both reads:**

- `AttendanceController::show()` now calls `Gate::authorize('view', $attendanceRecord)`,
  routing through `AttendanceRecordPolicy::view()` — the policy §12i kept for exactly this.
- `EmployeeAttendanceTimelineController` now states both dimensions separately:
  `Gate::authorize('attendance.view')` for "may you read attendance" and
  `Gate::authorize('view', $employee)` for "may you read this employee", the latter through
  `EmployeePolicy::view()`, which already pairs `employee.view` with `canAccessEmployee()`.

**Neither fix costs self-service.** Both paths end at `canAccessEmployee()`, which returns true
for `OrgScope::SELF` on your own record. The existing test *can view single attendance record*
passes unchanged, and the timeline's only frontend caller is the employee detail page, which
already required `employee.view` + `canAccessEmployee()` to load the employee it is a tab on.

`AttendanceOrgScopeTest` pins all four outcomes — denied out of scope, allowed in scope, on
each endpoint — plus the premise that `attendance.view` is granted to every role, so the file
fails loudly rather than quietly if that grant ever changes. **Each of the four returns 200
without the fix.**

**`reporting-tree` is NOT changed here, and that is a decision rather than an oversight.** *(Confirmed by the owner 2026-09-24: it stays tenant-wide. Open question 10 records the decision and the standing rule it establishes.)* A
tenant-wide org chart is a legitimate product feature and plenty of companies publish one. The
defect was never that it lists people; it was that two other endpoints trusted an identifier
to be secret when a supported endpoint hands it out. With both reads scoped, the tree leaks a
name and a reporting line — which an org chart is *for* — and no longer unlocks anyone's
movements. Whether the chart itself should respect `orgScope()` is **open question 10**.

**The lesson, and it is the same one twice in one day.** §12h reasoned about twelve policies as
a class and was wrong about one of them. §12i then read one file for a route key and was wrong
about which key. Both were cheap to check and neither was checked. The rule this file keeps
re-deriving: **a grep that returns nothing is evidence about the grep, not about the code.**

### 12k. The fail-without-fix claim — **VERIFIED IN CI 2026-09-24**

§12j's tests were verified to **pass with the fix** (CI run #425, seven of seven on
`f3a41f4`). That they **fail without it** was never demonstrated, and this section records
the attempt, the decision not to force it, and the change that makes the gap matter less.

**The attempt.** The suite cannot run in this environment. `api/vendor` existed as an empty
skeleton — 63 package directories holding no files, no `installed.json`. Three install modes
were tried and all three end at `Could not authenticate against github.com`:

| Mode | Result |
|---|---|
| `composer install --prefer-dist` | `AuthHelper.php:132` — auth failure, exit 100, 0 packages |
| `COMPOSER_AUTH` built from `$GITHUB_TOKEN` | rejected earlier: the variable's literal value is `proxy-injected`, a placeholder |
| `composer install --prefer-source` | same auth failure; the proxy's `gitConfigInjection` covers `git` but not composer's GitHub fetches |

`/root/.config/composer/auth.json` is an empty skeleton with `github-oauth` present and zero
hosts. **What it would need: a real GitHub token with `public_repo`**, as
`github-oauth."github.com"` in that file or in `COMPOSER_AUTH`.

**The decision: do not obtain the evidence from CI.** `gates.yml` triggers on
`push: branches: [main]` and `pull_request` — a pushed branch runs nothing. Demonstrating the
failure would require **opening a pull request that reverts an authorisation check**, which
stays in the repository's history permanently, plus a branch that cannot be deleted from this
environment (`git push --delete` fails at the transport layer; the GitHub MCP has no
delete-branch tool, which is why nine branches are already stranded). A permanent
"reverts the attendance fix" PR costs the audit trail more than the confirmation is worth.
~~**The claim stays reasoned, and is labelled as such wherever it appears.**~~ **Superseded 2026-09-24 — it is now measured.** The decision below not to buy the evidence from CI was correct *as a reading of the options then available*, and wrong about there being no other option: a `workflow_dispatch` workflow reverts the fix inside a runner and never writes to the repository, which is neither a pull request nor a branch. See the verification at the end of this section.

**What did change, because re-reading the tests against "fails for the right reason" found a
real weakness.** Both denial tests asserted only a 403. **An unseeded permission also produces
a 403** — so if `attendance.view` were somehow not granted, the test would pass *and would
have passed with the fix reverted*. A green test proving nothing, which is the exact failure
mode this file exists to catch, and it was sitting in the file written to prove a fix.

The premise was pinned by a *separate* test (`attendance.view` is granted to every role). That
is not enough: if that test fails, the two denial tests still report green.

Each denial test now reads an **in-scope record first and asserts 200**, in the same test,
before asserting the out-of-scope 403. The control proves the ability is held and the endpoint
works, so the denial can only be `orgScope()`/`canAccessEmployee()`. A setup failure now fails
the control rather than passing the assertion.

**This does not make the tests fail-without-fix — it makes them unable to pass for the wrong
reason.** The remaining claim is narrow and structural: with the fix reverted, `show()`
authorises on `attendance.view` alone, the control proves that ability is held, so the
out-of-scope read returns 200 and `assertForbidden()` fails. That is an argument, not a run.

#### The owner ran it — graded as an owner report, not a measurement

**2026-09-24, against `main` at `9a8e74a`.** Million ran the check locally, where composer
*can* authenticate, using:

```bash
cd api && composer install
FIX=f3a41f4                                     # PR #87 — the commit that scoped both reads
git diff $FIX^ $FIX -- app/ | git apply -R      # reverts the two controllers, keeps the tests
vendor/bin/pest --filter=AttendanceOrgScope     # without the fix
git checkout -- app/
vendor/bin/pest --filter=AttendanceOrgScope     # with the fix restored
```

**Reported: 5 passed, 2 failed.** Consistent with the predicted shape — without the fix, the
three positives (two controls plus the grant premise) pass and the two denials fail; with the
fix restored, all five pass.

**Graded `ASSUMED, owner report`, the same grade this file gives blocker B-7, and for the same
reason: the counts are testimony, not captured output.** A tally of 5/2 does not distinguish
the result we want from the one that would matter. Two failures look identical whether

- the **denials** failed because the out-of-scope read returned **200** — the evidence, or
- the **controls** failed on a setup problem while the denials passed for the wrong reason —
  which would mean the tests are still vacuous and the fix unproven.

Only the per-assertion failure text separates those, and it was not recorded here. **So the
in-repo status is unchanged: reasoned, corroborated by an owner run, not measured in this
repository.** Upgrading it to verified needs the run output — specifically that both denials
fail with `Expected response status code [403] but received 200` on the *second* request of
each test, and that `attendance.view is granted to every role` passes.

**This section is deliberately not claiming more than it has.** §12h reasoned about a class and
was wrong about a member; §12i read one file for a route key and got the key wrong. Both are
recorded above. Writing "verified" over a two-number summary would be the third instance, in
the section that exists to document the first two.

#### Measured — CI run 36010809626, 2026-09-24

**Run:** <https://github.com/syntax-ict/Ethr.et/actions/runs/36010809626> ·
workflow `.github/workflows/verify-without-fix.yml` (#95) ·
`fix_sha=f3a41f439db5b09d9e484a1ebc9bc28ac57835c8` (#87) · `filter=attendance`

**Without the fix — `Tests: 2 failed, 126 passed (326 assertions)`:**

| Test | Result |
|---|---|
| an employee **can still read their own** attendance record | ✅ pass — control |
| a supervisor **can still read** the timeline of a direct report | ✅ pass — control |
| attendance.view is granted to every role | ✅ pass — premise |
| an employee **cannot** read a colleague's attendance record | ❌ **fail** |
| a supervisor **cannot** read the timeline of a non-report | ❌ **fail** |

Both failures, verbatim:

```
Expected response status code [403] but received 200.
Failed asserting that 200 is identical to 403.
  at tests/Feature/Security/AttendanceOrgScopeTest.php:57      (and :109)
```

**Both fail on the *second* request of their test**, which is the distinction that
mattered. The trace shows line 54 (`assertOk()` on the in-scope read) passing and line
57 (`assertForbidden()` on the out-of-scope read) failing; likewise 106 and 109. So the
out-of-scope record was **returned with 200**, and the failure is the missing org-scope
check rather than a setup problem — the exact ambiguity §12j's controls were added to
remove, now demonstrated rather than argued.

**With the fix restored — `Tests: 128 passed (326 assertions)`.** All five pass.

**Scope of the revert.** `git status --short` after restoring printed **nothing**, so the
patch touched only paths under `app/`; and `git diff f3a41f4^ f3a41f4 -- api/app/` is
2 files, 12 insertions, 1 deletion — the two controllers. *(The run's own `DIFF STAT`
line sits earlier in the log than the retrievable tail, so that pairing is how the scope
was established, not by reading the printed line.)*

**Why this was possible after §12k said it was not.** The earlier reasoning held that
getting CI evidence meant opening a pull request that reverts an authorisation check,
permanently in the history. That was true of the options then considered and false in
general: `workflow_dispatch` with `permissions: contents: read` reverts inside the
runner's working tree for one step and restores it before the step ends. Nothing reverted
is committed, pushed, or visible outside the run. **The constraint was real; the conclusion
that no route existed was not.**


---

## 13. Known blockers

### 13a. ~~Payroll runs synchronously in the HTTP request~~ — **fixed 2026-09-15**

> `PayrollController::process` now calls `PayrollEngine::begin()` (reserve the run) and dispatches `ProcessPayrollJob`, returning **202** with the run at `processing`. The engine was **split, not rewritten** — `process()` still calls `begin()` plus `runEntries()`, so every existing caller and all 34 payroll tests pass unchanged. Master plan §20 says do not redesign payroll calculation, and none of it moved.
>
> `tries = 1` deliberately: idempotency protects against a client replaying the request, not against the job running twice on the same run, which would append a second set of entries. `failed()` marks the run `failed` so a crashed run cannot sit at `processing` — that ambiguity was half of what made the 504 bad.
>
> Frontend polls while a run is in flight and stops on `completed`, `failed`, `approved` or `voided`.
>
> Six tests fake the queue, because the rest of the suite runs under `QUEUE_CONNECTION=sync` where the job executes inline and would pass either way. Reverted to inline processing, three go red.
>
> Original finding follows.

`api/app/Http/Controllers/Api/V1/Payroll/PayrollController.php:38` calls `$engine->process(...)` inline. `api/app/Services/Payroll/PayrollEngine.php:89` chunks (`chunkById(100)`) over every active employee, computing tax, pension, overtime, loans, allowances and cost-sharing per row. **No job wrapper, no `set_time_limit`.**

The project's own budget at `docs/CLAUDE.md:858` is *"Payroll calculation (500 employees) < 30s"* — on dedicated hardware. Typical shared-hosting `max_execution_time` is 30–120s with a FastCGI read timeout behind it. **The documented best case already sits at the limit.** Highest-impact functional risk found, and recorded in no existing repo document.

### 13b. Audit-log triggers **[verified]**

`api/database/migrations/2026_07_22_000001_restrict_audit_log_to_insert_only.php:53` creates `audit_log_no_update` and `audit_log_no_delete`, each raising `SIGNAL SQLSTATE '45000'`. The migration **fails fast and aborts the whole run** if `CREATE TRIGGER` is denied — deliberate, per `docs/AUDIT_LOG_INTEGRITY_DECISION.md`.

Two risks are recorded nowhere:

- **No explicit `DEFINER`.** MySQL stores `DEFINER = CURRENT_USER`. Panel-driven backup/restore commonly recreates a database under a different user; when the definer no longer exists, **every `INSERT` into `audit_log` fails** — and that is 206 call sites inside mutation transactions. Restore the database and every create/update in the product returns 500.
- **Operational lock-in** — `audit_log` is permanently append-only at engine level; any repair or assisted restore touching it requires dropping the trigger first.

Whether the production DB user holds `TRIGGER` is **NOT VERIFIED**.

#### Measured 2026-09-15 — MariaDB 10.4.32, local **[verified]**

The first bullet above was reasoning, not measurement. It has now been measured, and the reality is **worse in a different way than it described**. Against a restricted user (`ALL PRIVILEGES` on its own database, no `SUPER` — the shared-hosting shape):

| Trigger as restored | Result |
|---|---|
| `CREATE DEFINER=\`ghost\`@\`localhost\` TRIGGER …` | **`CREATE TRIGGER` itself is refused** — `SQLSTATE[42000] 1227 Access denied; you need (at least one of) the SUPER privilege(s)` |
| `CREATE TRIGGER …`, no DEFINER clause | Created. `INSERT` succeeds, `UPDATE` rejected, definer recorded as the restoring user |

So the failure does not arrive later as failing inserts. **The restore aborts at the trigger statement**, because naming any definer other than yourself requires `SUPER` and shared hosting does not grant it. A conventional `mysqldump` — and `SHOW CREATE TRIGGER`, which emits `CREATE DEFINER=\`root\`@\`localhost\` TRIGGER …` verbatim, confirmed here — therefore produces a dump this product **cannot restore on its own production host at all**.

That makes `DatabaseDumper`'s reconstruction of triggers from `SHOW TRIGGERS` without a DEFINER clause a requirement rather than a precaution, and it means Plesk's own database backup tooling must not be relied on as the recovery path until someone has restored one of its dumps on the host and watched the triggers come back.

**Still NOT VERIFIED:** any of this on Ethio Telecom's server. 10.4.32 is the local XAMPP build; the documented target is MariaDB 10.11, and the host's version is unread (G0-E).

### 13c. ~~Horizon blocks `composer install`~~ — **RESOLVED**, see §3a and §15 row 6. Horizon was removed in `cdf85d1`; the lockfile carries zero hard `pcntl`/`posix` requires.

### 13d. ~~Unindexable login lookups~~ **[verified 2026-09-15; FIXED 2026-09-23 — see §15e]**

> **Fixed 2026-09-23.** The measurements and the reasoning below stand and are kept in full — including the conclusion *not* to fix it, which was correct for the two options it weighed. A third option closed it: generated columns carrying the same normalisation, indexed, identical on both drivers. §15e says what changed and what is still outstanding (the benchmark below has not been re-run).
>
> **The same wrappers elsewhere are a different question, and the answer is "leave them".**
> `App\Services\Identity\IdentityResolver::fetchCandidates()` wraps `badge_number`,
> `email` and `name` in `LOWER()`, and the obvious reading of this entry is that §15e's fix
> applies there too. **It does not.** That query is one tenant-scoped `AND` over a six-way
> `OR`, and a disjunction cannot use an index on any of those columns however they are
> written — measured three ways (as it stood, with two terms moved to generated columns,
> and with *every* term indexed) against a control with the `OR` removed, which is the only
> variant that seeks. **Do not tidy those wrappers expecting a speed-up; there is none to
> get.** The full reading is §15h. If the path ever needs to be fast the fix is structural
> — one indexed equality per identifier, unioned in PHP — and that changes matching
> behaviour.

`api/app/Services/Auth/AuthIdentifierResolver.php:104-118` runs a 6-deep nested `REPLACE(REPLACE(...))` on `phone` inside `whereRaw`, and lines `:86`, `:136`, `:147` plus `LoginRequest.php:69` use `LOWER(email) = ?`. Neither expression can use an index; there is no `phone` index at all and no functional index on `email`.

> **Corrected 2026-09-15 — this entry originally said "full table scan of `users`, then of `employees`". That overstated it.** Both queries filter on `tenant_id` first, and both tables carry `index('tenant_id')` (`0001_01_01_000000_create_users_table.php:77`, `0001_01_01_000003_create_organization_tables.php:31`), so the scan is bounded to **one tenant's rows**, not the whole table.
>
> The defect is real but smaller: O(rows-in-this-tenant) `REPLACE` evaluations per phone login. Negligible at a few hundred employees; it starts to matter in the thousands, on a contended shared vCPU, on the one request where slowness is most visible.
>
> Recorded rather than quietly edited, because the original claim was repeated in several commit messages that cannot now be amended — and because overstating a finding is the same failure as understating one.

> **G0-J measured locally, 2026-09-17 — real numbers before any index decision.** The instruction this followed was explicit: measure the actual query behaviour before proposing a login index. `api/scripts/login-path-benchmark.php` seeds one tenant at 500 / 5,000 / 20,000 employees+users against the real migrated schema on local MariaDB 10.4.32 (matching production's engine; not production's hardware — see the caveat below), and times the actual `AuthIdentifierResolver` code path, not a synthetic query.
>
> **Finding, corrected from the line above: a matching index already exists.** `users` carries `users_tenant_id_email_unique` on `(tenant_id, email)` and `users_tenant_id_username_unique` on `(tenant_id, username)`; `employees` carries `employees_tenant_id_employee_code_unique` on `(tenant_id, employee_code)`. All three columns are `utf8mb4_unicode_ci` (case-insensitive), set from `config/database.php`'s connection-level `collation`, not per-column. So `LOWER(column) = ?` is not compensating for a case-sensitive column — the column already matches case-insensitively — it is only defeating the index that would otherwise serve the query. "No functional index on email" above is true and also not the relevant fact: **no functional index is needed**, because a plain index already fits.
>
> Measured (ms per lookup, average of 49 distinct values per tenant size, one warm-up call discarded):
>
> | n (employees) | email current | email if plain `=` | username current | username if plain `=` | employee_code current | employee_code if plain `=` | phone (REPLACE, current) |
> |---|---|---|---|---|---|---|---|
> | 500 | 3.0 | 1.6 | 3.2 | 1.6 | 5.0 | 2.1 | 3.8 |
> | 5,000 | 3.7 | 1.4 | 10.3 | 1.2 | 5.2 | 1.3 | 13.1 |
> | 20,000 | 11.6 | 1.3 | 39.8 | 1.4 | 12.8 | 1.8 | 52.0 |
>
> `EXPLAIN` on the current email query at n=20,000: `type=ref key=users_tenant_id_email_unique rows=10000` — the composite index *is* used to narrow to the tenant, then every one of that tenant's ~10,000 rows is evaluated through `LOWER()` row-by-row, exactly the "O(rows-in-this-tenant)" shape already described above, now with a number attached. The plain-equality version: `type=const key=users_tenant_id_email_unique rows=1` — a single index seek regardless of tenant size. This is the O(n)-vs-O(1) signature predicted, measured on the real schema, not inferred.
>
> **Why this is not fixed here.** The obvious edit — drop the `LOWER()` wrapper on the column — is correct on MariaDB because of the collation above, but was checked and found **incorrect on SQLite**, which the primary test suite runs on:
>
> ```
> SQLite, stored value "Abc@X.com":
>   WHERE email = 'abc@x.com'          -> 0 rows  (SQLite TEXT is case-sensitive by default)
>   WHERE LOWER(email) = 'abc@x.com'   -> 1 row
> ```
>
> SQLite has no collation-level case-folding for a bare `=`; matching case-insensitively there needs either `LOWER()` in the query or a `NOCASE` column collation applied specifically for that driver. A fix that behaves identically on every driver is therefore a **schema change** — a driver-conditional column collation — not a one-line code edit, which puts it in the same risk class as adding an index. It has not been made without that being a deliberate decision, for the same reason a login index has not been added speculatively.
>
> **What would justify acting, read against ETHR's own numbers.** `email` is the default and only identifier every tenant has (`AuthIdentifierResolver::DEFAULT`); `username`/`employee_code`/`phone` are opt-in per tenant (ONBOARDING_V2 D6/D7). At the size the payroll SLA already treats as large (500 employees, `docs/CLAUDE.md`'s 30s/500-employee budget), the current email cost is **3.0ms** — not worth a schema change on its own. At 20,000 — a tenant size nothing in this codebase's documented targets currently assumes — email is 11.6ms and username 39.8ms: real, but still small against typical request/network overhead, and this was measured on ordinary local hardware, not the production shared vCPU Gate 0 has not yet characterized. **The number that would justify acting is a real tenant's employee count approaching four figures with `username` or `employee_code` enabled**, or a G0-J Plesk CPU-loop result (Step 1 of the Gate 0 probe) showing the shared vCPU is materially slower than this machine, which would scale every row above proportionally.
>
> **How to repeat this after any change.** Re-run `php scripts/login-path-benchmark.php` against a scratch `*_bench*` database (it refuses any other name) before and after. A real fix should collapse every "current" column to match its "if plain `=`" column at every tenant size; if it does not, the fix did not reach the index.

### 13f. Employee search behaved differently on the driver production uses **[verified 2026-09-15, MariaDB 10.4.32 — FIXED]**

`api/app/Models/Employee.php:130` has **two implementations of the same feature**:

```php
if (DB::getDriverName() === 'mysql' || 'mariadb') {
    // MATCH (name, name_am, email, employee_code) AGAINST (? IN BOOLEAN MODE)
}
// else: LIKE %term% across the same four columns
```

The suite runs on SQLite, so **only the `LIKE` branch has ever been executed by a test**. Running the suite against MariaDB executes the other branch for the first time. Measured against a real `FULLTEXT` index (`emp_search`, 4 columns), with committed rows:

| A user types | Expression built | Rows found |
|---|---|---|
| `1234` (part of a code) | `1234*` | 1 ✓ |
| `Meseret` | `Meseret*` | 1 ✓ |
| **`EMP-1234`** (the whole code) | `EMP1234*` | **0** ✗ |

**The defect.** `scopeSearch()` stripped boolean operators — including `-` — from the term before appending `*`, so `EMP-1234` became `EMP1234`. `FULLTEXT` had indexed that value as the two tokens `EMP` and `1234`; no token is `EMP1234`, so the most natural thing a user can type found nothing. Invisible on SQLite, where `LIKE '%EMP-1234%'` matches.

**A correction to an earlier draft of this section.** It also claimed Amharic search returned nothing through `FULLTEXT`, with a table of zeroes. That was wrong, and wrong through my own error: the probe that produced it seeded through a PDO connection with no `charset`, so the Ethiopic text was stored double-encoded and every number taken from it described mojibake rather than behaviour. Re-measured over `utf8mb4`, `MATCH` and `LIKE` agree on every Amharic term tried — `አበበ`, `ከበደ`, `ትዕግስት`, `መሰረት`, `አበበ ከበደ`, all 1/1. **Amharic search was never broken.** Recorded rather than quietly deleted, because a fabricated defect wastes the same attention a missed one does.

**Why the fulltext expression was not repaired instead.** The obvious fix is to tokenise and require each token, `+EMP* +1234*`. Measured, that fixes the code (1 row) and **regresses a name**: an employee called `Ab Kebede` is found by `Ab Kebede*` and is *not* found by `+Ab* +Kebede*`, because `innodb_ft_min_token_size = 3`, the two-character token `Ab` was never indexed, and a required term matching nothing eliminates the row. Working around that means reading a server variable this project cannot see on its target host.

**Fixed 2026-09-15 by deleting the branch.** `scopeSearch()` now uses `LIKE` on every driver, so the tested path and the production path are the same code. Cost, measured on MariaDB 10.4.32 with 5,000 employees in one tenant: **~13ms**, against the **100ms** budget at `docs/CLAUDE.md:850-862`. The scan is bounded by `tenant_id`, which is indexed. On that hardware the budget is reached somewhere near 40,000 employees in a single tenant — revisit if a tenant approaches that. §13e still applies: no measurement of any budget exists on the actual host.

**Left behind — removed 2026-09-16** by `2026_09_16_000001_drop_employee_fulltext_index`. While it stood it cost write throughput on most employee writes and implied a fulltext search that no longer existed. Round-tripped on MariaDB 10.4.32 (drop, restore, drop) with existence guards both ways; SQLite skips.

### 13g. Fulltext indexes are invisible inside a transaction **[verified — no longer affects search]**

While diagnosing §13f: **InnoDB maintains `FULLTEXT` indexes at commit.** `RefreshDatabase` wraps every test in a transaction it never commits, so rows a test creates cannot be found by `MATCH … AGAINST` at all. Measured:

| | plain `WHERE name = ?` | `MATCH … AGAINST` |
|---|---|---|
| Committed row | 1 | 1 |
| Row inside an open transaction | **1** | **0** |

This meant the MySQL search branch was not merely untested but **untestable** under this harness at any driver setting — a second, independent reason the §13f defect survived. The §13f fix removes it as a search concern, because `LIKE` reads uncommitted rows normally; the two `EmployeeManagementTest` search cases now pass on MariaDB.

Recorded because the property is general, not specific to search: **any future feature built on `MATCH … AGAINST` will appear broken under the test suite and work in production.** The schema now has no fulltext index at all — `emp_search` was the only one, and it was dropped on 2026-09-16 — so this is a warning for whoever adds the next one, not a description of anything present.

### 13e. No performance baseline existed — **first one recorded 2026-09-17**

`api/tests/Performance/ResponseTimeTest.php` runs against SQLite and is excluded from the default sweep. The budgets at `docs/CLAUDE.md:850-862` were set against dedicated hardware. **No shared-hosting measurement exists — NOT VERIFIED**, and that part is unchanged.

> **Why there was no local baseline either, which turned out to be a gate defect rather than an oversight.**
>
> `./scripts/gates.sh performance` delegated **unconditionally** to `scripts/pest-isolated.sh`, which exits 1 with "Container et-api-1 is not running" when there is no container. So the scope was unrunnable on any machine without Docker — every CI runner, and any developer with native PHP and Docker stopped.
>
> That is the **identical defect** that left PHPStan unable to pass in CI for fifty runs (CI cause 3 in the root `CLAUDE.md`). `pest_gate` and `phpstan_gate` were both made native-first when that was found; this scope was missed, because it sits outside the blocking sweep and so nothing ever ran it. A gate nobody runs does not report its own breakage. It is now native-first with the container as fallback, the same shape as the other two.
>
> **The benchmark also threw its own measurements away.** Each case did `expect($ms)->toBeLessThan(500)` and nothing else — enough to answer "did it pass", but it meant a route could drift from 20ms to 490ms and stay green the whole way with nobody seeing it coming. `assertWithinBudget()` now prints the measured figure, the budget, and the percentage consumed, so the gate output *is* the baseline.
>
> **Measured, native PHP 8.2.12 on this machine, SQLite `:memory:`, best-of-3 per case** (the existing `timedRequest()` helper's own method — three runs, fastest kept, to filter GC and disk noise rather than to flatter the result):
>
> | Case | Measured | Budget | Used |
> |---|---|---|---|
> | employee list, 1000 rows, filtered+sorted | 14.8 ms | 500 ms | 3% |
> | employee search (LIKE) over 1000 rows | 5.3 ms | 100 ms | 5% |
> | attendance list, 50 employees × 30 days | 32.5 ms | 300 ms | 11% |
> | executive dashboard, cache miss | 10.7 ms | 200 ms | 5% |
> | manager dashboard | 2.6 ms | 200 ms | 1% |
> | payroll run detail with entries | 39.6 ms | 300 ms | 13% |
> | leave balance calculation | 3.8 ms | 100 ms | 4% |
>
> Two consecutive runs agreed within noise (worst case 37.2 → 39.6 ms).
>
> **What this is, and is not.** It is a regression baseline on *this* hardware against SQLite, which is what the file itself says it is for. It is **not** a production benchmark: production is MariaDB on a shared vCPU, and neither variable is represented here. What it does give is a scaling factor that was previously unavailable — the tightest case uses **13%** of its budget, so these routes would tolerate roughly a **7–8× slower** environment before any budget fires. Gate 0's P1 (`3M-iteration loop`, `GATE-0-RESULT.md`) measures exactly that ratio on the real host, which converts this table into a prediction rather than leaving it a local curiosity.
>
> The search figure also corroborates §13f independently: 5.3 ms over 1000 rows on the `LIKE` implementation that replaced the `MATCH…AGAINST` branch, consistent with the ~13 ms at 5,000 employees measured there.
>
> **The frontend half of the same question is §18**, measured the same day by a separate session via `./scripts/gates.sh lighthouse`. The two are complementary and neither substitutes for the other: this section is server response time under load, §18 is what a browser experiences on the public site. Both were absent until 2026-09-17, which is why §13e's original title claimed there was no baseline at all.

---

## 14. Hosting dependencies

**[verified]** Production assets assuming VPS / Docker / root / SSH:

- Six `docker-compose*.yml` files at root; `docker/` build inputs; `infrastructure/` (nginx, supervisor, certbot)
- **`scripts/backup.sh:53`** — `docker compose exec -T mariadb mysqldump`; **`:63`** — `docker run --rm --volumes-from ethr-minio`. `restore.sh`, `rollback.sh`, `deploy.sh` and `prod-build-test.sh` are the same shape. **There is no non-Docker backup or restore path in this repository.**
- `RUN_ALL.ps1` / `START_BACKEND.ps1` / `START_FRONTEND.ps1` — Windows dev launchers predating the Docker work. `RUN_ALL.ps1` prints "SQLite" where README prescribes MariaDB, and starts neither the queue worker nor Reverb, both of which README calls mandatory.

Application-level hosting coupling is low: no shell-outs, no Redis calls, no absolute paths in `app/`.

**Every hosting capability question — PHP version, extensions, `.htaccess`, cron type, `CREATE TRIGGER`, Node.js, SMTP, quotas — is NOT VERIFIED.** `docs/HOSTING_VERIFICATION_CHECKLIST.md` records roughly 60 rows, all `NOT VERIFIED`, and states its own position plainly: *"NOT VERIFIED is not a soft yes."* The probe `scripts/hosting-verification/ethr-hosting-check.php` has only ever been run against the local Docker stack.

---

## 15. Production risks (ranked)

| # | Risk | Evidence | Severity |
|---|---|---|---|
| 1 | **No backup or restore path for any non-Docker host** — **built 2026-09-15**, round-trip tested locally, and **rehearsed on MariaDB in CI on every push since 2026-09-23**; **still not rehearsed on the Ethio Telecom host** | `ethr:backup` / `ethr:restore`, `BackupRestoreRehearsalTest` **[verified locally]**; the `Backup restore rehearsal on MariaDB` job, first green on `main` at `8b11904` **[verified in CI]** | **High** (was Critical) — still a go-live gate. §15f/§15g are why the severity has not moved further: the path carried a defect that made a dump replayable only on a permissive engine, every test of it was green, **and the first written account of the defect was itself wrong in two places**. A backup guard now runs at create time and the fixtures cover every table with a generated column |
| 2 | ~~**Cross-tenant import lookup (P0-1)**~~ — **fixed in Phase 0.5**; the lookup now states `tenant_id` itself (`EmployeeImporter.php:110`), and `withoutGlobalScopes()` deliberately stays so the soft-delete scope is still dropped (D-001) | `TenantImportIsolationTest` — 4 tests, 9 assertions, green **[verified]** | Resolved |
| 3 | ~~Payroll times out mid-transaction~~ — **queued** (`ProcessPayrollJob`), 202 + polling | `PayrollQueuedProcessingTest` **[verified]** | Resolved |
| 4 | ~~Duplicate job execution~~ — **fixed** (`76ca983`), invariant now tested | `QueueRetryAfterInvariantTest` **[verified]** | Resolved |
| 5 | ~~**Audit-log `DEFINER` breaks after restore** → all writes 500~~ — **fixed**; `DatabaseDumper` reconstructs triggers from `SHOW TRIGGERS` with no `DEFINER` clause, so the restoring user becomes the definer. Measured 2026-09-16 on MariaDB: a DEFINER-carrying dump is refused outright without `SUPER` (§13b), and a non-root user restores and enforces both triggers | `ethr:backup:rehearse` on MariaDB; `BackupRestoreRehearsalTest` **[verified]** | Resolved — but only for `ethr:backup`. A Plesk panel export still carries a DEFINER and may be unrestorable; see §13b |
| 6 | ~~Horizon aborts `composer install`~~ — **removed** (`cdf85d1`); lockfile carries **zero** hard `pcntl`/`posix` requires | lockfile parsed **[verified]** | Resolved |
| 7 | ~~Two critical RCE advisories in a production dependency~~ — **fixed 2026-09-15** (`ae52e08`) | `npm audit --omit=dev` **[verified]** | Resolved |
| 7b | ~~No CI of any kind~~ — **configured in Phase 2, never executed** | `.github/workflows/` **[verified]** | Medium (was High) |
| 8 | ~~19 commits exist only on this machine~~ — **pushed 2026-09-15**, 32 commits on `origin` | `git push` exit 0 **[verified]** | Resolved |
| 9 | ~~Queue can stop silently~~ — **heartbeat + `ethr:queue:check` built**; alert transport still needs G0-H | `QueueHealthTest` **[verified]** | Low (was Medium) |
| 10 | **No coverage instrumentation**; billing near-untested — first billing tests added 2026-09-15, which immediately found §15b | `phpunit.xml`, `vitest.config.ts` **[verified]**; `Backend coverage (PCOV)` job + `gates.sh coverage` **[verified in CI]** | **Closed as instrumentation; open as coverage.** Backend **86.7% MEASURED 2026-09-23** (§12e), frontend **32.34%** with 170 of 321 files at 0% (§12f). The backend total is far higher than a row reading "no coverage instrumentation" since the baseline would suggest — the suite was better than its instrumentation. **What the total hides is the point**: §12g lists the zero-coverage files, and two of them are the traits enforcing conventions 5 and 14 |
| 15 | ~~Monthly invoicing had no idempotency guard — any re-run double-billed every tenant~~ — **fixed** (§15b) | `MonthlyInvoiceIdempotencyTest` **[verified]** | Resolved |
| 16 | ~~Plan-change proration unclamped — an upgrade on an expired period reported a credit~~ — **fixed** (§15c) | `PlanChangeProrationTest` **[verified]** | Resolved |
| 17 | ~~A 60-day-overdue invoice was never escalated if earlier tiers were missed~~ — **fixed** (§15d) | `OverdueInvoiceEscalationTest` **[verified]** | Resolved |
| 18 | ~~Nothing transitions an invoice from `draft` to `sent`~~ — **owner decided 2026-09-15**, invoices are created `sent`; chain verified end to end | `OverdueInvoiceEscalationTest` **[verified]** | Resolved |
| 19 | ~~`due_date` stored with a time component against a `date` column — escalations fired a day late on SQLite, on time on MySQL~~ — **fixed** | §15d **[verified]** | Resolved |
| 11 | ~~**No tenant-isolation regression enforcement**~~ — **built 2026-09-16**. `TenantScopeBypassInventoryTest` pins every `withoutGlobalScope(s)` call site in `app/`, per file, and fails when the count moves — **156 across 53 files** when built, **157 across 55** today — the 161 recorded on 2026-09-18 overcounted by exactly five, every one a docblock rather than a call, and the real figure then rose by one in §11h. Proven to fail: injecting one bypass produced `COUNT CHANGED (1 -> 2)` | `tests/Feature/Security/tenant-scope-bypasses.php` **[verified]** | Resolved. The count makes adding a bypass deliberate; the audit it could not do was then done by hand — §11c, §11d, §11i, §11j. **113 of 157 sites prove their own safety, 44 do not, and none can reach another tenant's rows.** The 44 are gates, pre-authentication secrets, global models and sweeps, where a predicate is impossible or contrary to the feature |
| 12 | ~~**Unindexable login scans**~~ — **fixed 2026-09-23** (§15e). All four identifier lookups wrapped the column in a SQL function, so each one scanned every row belonging to the tenant — and on the phone path the tenant's employees too. Five VIRTUAL generated columns and a `(tenant_id, …)` index on each; matching semantics unchanged | `LoginIdentifierIndexTest` — plan read per driver; `LoginIdentifierTest` untouched and green **[verified]** | Resolved |
| 13 | ~~**Documentation asserts controls that do not exist**~~ — **corrected in Phase 1** (D-003); the four documents now describe what is true, and the CI they claimed exists and runs | `docs/CLAUDE.md`, `SECURITY.md` + 2 **[verified]** | Resolved — the failure mode recurred in a new form, though: CI then *existed* and had never passed. See the CLAUDE.md CI section |
| 14 | **All hosting capabilities unverified** | checklist **[verified]** | Blocks Gate 0 |

---

### 11c. The tenant-scope bypass audit — first pass **[2026-09-16]**

> **This is the `11c` that other documents cite.** A second section earlier in this file —
> *File uploads and audit logging* — also carries the number. §11d below records why
> neither is renumbered.

Risk #11 recorded that `TenantScopeBypassInventoryTest` pins all 156 `withoutGlobalScope(s)` call sites but "does not audit the 156 that exist — that audit is still unowned". This is the first pass of it.

**Method.** For every call site, read ±8 lines and ask whether a tenant predicate is stated or derived there — `tenant_id`, `tenant()`, `CurrentTenant`. **123 of 156 had one. 33 did not**, and all 33 were read individually.

**Result: one real defect, and it was reachable.**

| Verdict | Sites | Notes |
|---|---|---|
| Cross-tenant by design, behind `Gate::authorize('admin.manage')` | 12 | `AdminTenantController` ×7, `AdminDashboardController`, `PlatformAnalyticsService` ×3, plus the platform billing jobs' super-admin lookups |
| Pre-authentication, where the presented secret *is* the authority | 4 | `ScimAuth` (API key hash), `PersonalAccessToken::tokenable()`, `SubdomainCheckController` (a signup availability check is global by definition), `EnsurePlatformContext` (asserts *no* tenant is resolved) |
| Derived from a key that is itself tenant-owned | 12 | `PayrollEntry` by a `$run` already scoped by `tenant_id`; `Invoice` by `$subscription`; `Employee` by `$balance->employee_id`; the device-webhook resolver, already hardened by audit finding F-1 — a token authenticates, a serial only *selects* and needs an allowlisted source IP |
| False positive of the ±8-line window | 1 | `EmployeeImporter` states its predicate 10 lines below the bypass |
| **Defect** | **4** | `DispatchWebhookJob` / `WebhookDispatcher`, below |

**What was wrong.** `WebhookDispatcher::queue()` wrote `WebhookDelivery::create()` with no `tenant_id`, leaving `BelongsToTenant::creating` to supply one from `CurrentTenant`. Two ways that fails, both measured:

1. **A queue worker resolves no tenant.** `webhook_deliveries.tenant_id` is `foreignId()->constrained()` — NOT NULL — so the insert died on `SQLSTATE[23000]: NOT NULL constraint failed: webhook_deliveries.tenant_id`. The payload JSON being inserted *contained* `"tenant_id":1`; the correct value was in hand and simply never written to the column.
2. **`CurrentTenant` is a `singleton`, not a `scoped` binding**, so it is not flushed between jobs. A worker still holds whatever the previous job set. Measured: dispatching for tenant 1 while tenant 2 was resolved filed the delivery **against tenant 2**.

**Why nobody saw it.** `DispatchesWebhooks::webhook()` wrapped the call in `catch (\Throwable)` with an empty body — "never let webhook dispatch fail a business operation". That reasoning is right; the empty body is not. It swallowed an integrity violation that meant `payroll.processed` could never be delivered from a queued context at all, and logged nothing.

**Reachable, not hypothetical.** `ProcessPayrollJob` uses the trait and dispatches `payroll.processed`. Its own comment says jobs "carry no HTTP tenant context, so the global scope would resolve to `whereRaw('0 = 1')`" — and it scopes its own `PayrollRun` lookup by hand because of it. The webhook path beneath it did not.

**The read side had the same hole.** `DispatchWebhookJob::handle()` looked the delivery up through the global scope, so in a worker it resolved to `0 = 1`, found nothing, and returned through its `! $delivery` guard — indistinguishable from a delivery that had been deleted. The endpoint was never called.

**Fixed.** `queue()` states `tenant_id` from the webhook, which is itself tenant-owned; the job re-applies the predicate by deriving from the webhook; the trait still suppresses the failure but logs it at `error`. `WebhookDeliveryTenantScopeTest` — 3 tests — fails on each half of the old behaviour. The inventory for `DispatchWebhookJob.php` moves 1 → 2, which is the gate working as designed.

**What this pass does not claim.** The 123 sites with a nearby predicate were *not* individually audited. Having a predicate is necessary, not sufficient — it could be the wrong one. This pass covered the 33 that had none, which is where the one known prior defect (P0-1) would also have shown up.

**And the webhook defect was a symptom of something wider.** `CurrentTenant` was bound with `$this->app->singleton(...)`.

Inside an HTTP request `singleton` and `scoped` are indistinguishable — resolved once, cached. The difference is the queue worker, which is a long-running process handling many tenants' jobs in turn. `Illuminate\Queue\QueueServiceProvider:262` hands the Worker a `$resetScope` callback that calls `$app->forgetScopedInstances()`, and `Worker::daemon()` invokes it at the top of every loop iteration, *before* reserving the next job (`Worker.php:191`). A `scoped` binding is cleared between jobs. A `singleton` is not.

**Eight queued jobs and one queued listener call `$currentTenant->set($tenant)`. Nothing in `app/` calls `forget()` — not once.** So the next job on that worker inherited whichever tenant ran before it, and `BelongsToTenant` scoped its queries to a tenant it had never heard of instead of failing closed.

Measured, calling the framework's own reset rather than simulating one:

```
Tenant A resolved, one employee created   ->  Employee::count() === 1
app()->forgetScopedInstances()            ->  Employee::count() === 1   <-- leaked
```

Fail-closed is the property this whole product rests on, and it only holds while "no tenant resolved" is actually reachable. Bound as a singleton in a worker, it was not.

Now `$this->app->scoped(...)`. The same measurement returns 0. `TenantContextLeakBetweenJobsTest` pins both halves, and the full backend suite is green on the change — **1730 passed, 5115 assertions** — so nothing was relying on the context surviving.

**Failing closed made two more defects findable, and they are the same defect twice.** With the context no longer inherited by accident, "this code needs a tenant and does not have one" becomes deterministic instead of intermittent. A scan of `app/Jobs`, `app/Listeners`, `app/Console/Commands`, `app/Notifications` and `app/Observers` for queries against the 60 tenant-scoped models, in files that neither set a tenant nor drop the scope, returned exactly two:

| Site | What happened |
|---|---|
| `DispatchWebhookJob::failed()` | A second `WebhookDelivery::find()`, in the failure handler. After the last retry is exhausted the job writes "Permanently failed" onto the delivery row — but looked it up through the global scope, so on a worker it found nothing. The log line fired; the row the tenant reads in the deliveries dialog kept whatever transient state it had. |
| `NotifyDeviceOffline` | Queued listener. It **did** state the predicate — `User::where('tenant_id', $device->tenant_id)` — but never dropped the scope, so the query became `where 0 = 1 and tenant_id = <the right tenant>` and matched nobody, always. A device going offline is a monitoring alert; the failure mode was notifying no one, silently. |

The second is worth dwelling on: **stating the tenant is not sufficient on its own.** `withoutGlobalScope` and the predicate are two halves of the same requirement, and a call site with only the predicate fails exactly as completely as one with neither — just more confusingly, because the code looks correct. It is also the same shape §15d already recorded in `HandleOverdueInvoicesJob` ("the job carries no HTTP tenant context, so `BelongsToTenant` resolved to `whereRaw('0 = 1')` and it found nobody, every time"). Fixed there in September; still live here until now.

Both are fixed and pinned — `WebhookDeliveryTenantScopeTest` (4) and `QueuedListenerTenantScopeTest` (2), each failing against the old behaviour. The second listener test also checks the fix did not simply widen the query: another tenant's admin must still not be notified.

**Running total for this audit: four call-site defects plus the container binding, across four files** — `WebhookDispatcher::queue()`, `DispatchWebhookJob::handle()` and `::failed()`, `NotifyDeviceOffline`, and `TenantServiceProvider`. One of them wrote a row against the wrong tenant; the other three were the opposite — a silent no-op where a tenant should have been told something.

That asymmetry follows from the design. `BelongsToTenant` fails closed, so getting the context wrong usually loses the operation rather than exposing it — and a lost operation has nothing to report itself. It is the quieter failure, and therefore the one that survives longest.

**The same question, asked of the audit trail.** `AuditLog::record()` takes its tenant from `CurrentTenant` and nothing else. `audit_log.tenant_id` is **nullable**, so with no tenant resolved the insert succeeds and the row is written with no owner — no error, no warning, nothing to notice.

The consequence is not a missing row. It is a row **the tenant cannot see**: their audit view scopes by `tenant_id` and NULL never matches, while the platform-admin view (`withoutGlobalScopes()`) shows it unattributed. Two call sites reach `record()` from a context with no tenant, and the first is the one that matters:

- **`ProcessPayrollJob`** — `payroll.processed` and `payroll.failed`. In an HCM product those are close to the most audit-relevant events there are, and both were landing unowned.
- **`BackupRehearsalCommand`** — a console command, same shape.

`record()` already receives the auditable model, and that model carries the tenant. Using it when the context has none corrects **all 206 call sites without touching one of them**, in the same shape as the timezone default: a correct fallback rather than 206 edits. A resolved tenant still wins, and a platform action with no auditable stays unowned rather than having an owner invented for it — `AuditLogTenantAttributionTest` pins all four cases, and the two controls passed before the change as well as after, which is what makes the other two meaningful.

---

### 11d. The tenant-scope bypass audit — second pass **[2026-09-22]**

> **Numbering note.** Two sections in this file are numbered `11c` — *File uploads and
> audit logging* and *The tenant-scope bypass audit — first pass*. Neither is renumbered
> here: root `CLAUDE.md` cites "§11c" for the bypass audit, and renaming either would break
> that reference to fix a cosmetic collision. This section is `11d` regardless, since no
> other section claims it.

§11c above — *the bypass audit*, not the file-uploads one — covered the 33 sites its method
flagged. This pass re-ran the question over
**all** of them with a stricter test, and reaches a different — and less comfortable —
shape of answer.

**It found no site that can reach another tenant's rows.** It found five that are safe for
reasons nothing enforces.

#### Method, and why the numbers do not compare to §11c

| | §11c (2026-09-16) | §11d (2026-09-22) |
|---|---|---|
| Enumeration | `preg_match_all` over raw text | `token_get_all()` — comments and string literals excluded |
| Population | **156** = 151 real calls + 5 docblock mentions | **156** real calls |
| Predicate test | a `tenant_id` / `tenant()` / `CurrentTenant` reference **within ±8 lines** | a `where`-family predicate on `tenant_id` **in the same statement** |

**The two 156s are different quantities that coincide.** §11c's population included five
comments and excluded five call sites that had not yet been written; today's is 156 real
calls. Root `CLAUDE.md` §4 records why, and it is the same trap that made the count read
161 for four days.

The stricter test is the point. §11c asked *is a predicate nearby*; this asks *does the
query state one*. A predicate eight lines away can be on a different query.

#### Counts

| Class | n |
|---|---|
| **SAFE** — `where`-family predicate on `tenant_id` in the same statement | **106** |
| **SAFE-BY-DESIGN** — target is a global model (`Tenant`), so no tenant scope exists to drop | **11** |
| **SAFE-BY-DESIGN** — no same-statement predicate, justified individually below | **39** |
| **UNSAFE** | **0** |

The 39, read one at a time:

| Sub-class | n | Why it holds |
|---|---|---|
| Platform admin | 9 | every public method of all three `Admin*Controller`s carries `Gate::authorize('admin.manage')`; the route group adds `EnsurePlatformContext` + `RequirePlatformMfa` |
| Derived from a tenant-owned key | 15 | `payroll_run_id`, `user_id`, `webhook_id`, `subscription_id`, a `$run` already scoped |
| Platform billing / super-admin sweeps | 6 | invoices and subscriptions across all tenants, which is the feature |
| Pre-authentication | 4 | the presented secret is the authority — API key hash, device token, PAT |
| Scheduler sweeps that set tenant per row | 2 | `RunScheduledReportsJob:92` and `RunDashboardDigestsJob:79` both call `$currentTenant->set()` per row |
| Console super-admin creation | 1 | `tenant_id => null` deliberately |
| Builder helper / relation-constrained | 2 | predicate supplied by the caller or by the relation's foreign key |

#### The five that are safe for reasons nothing enforces

**1. `DeviceController.php:537` — keyed on a non-secret with no unique index.** *[Superseded 2026-09-23: live devices now carry a unique `(serial_number, adapter_type)` index, built on a generated column so soft deletes do not burn serials, and the lookup rejects ambiguity outright — §11h.]*
`->where('serial_number', $serialNumber)->first()`. The 2026-08-23 migration's own comment
calls serials *"printed on the hardware, enumerable"*, and **`serial_number` carries no
unique index** (`0001_01_01_000004:53` is a plain nullable string), so two tenants can hold
the same serial and `first()` picks arbitrarily. Saved by defence in depth, verified rather
than assumed: a device with a token is rejected (`token_required`), and a token-less one
must pass `webhookIpAllowed()`, which is **fail-closed** — null or empty allowlist returns
`false` (`Device.php:68-75`). Residual: two token-less devices sharing a serial *and*
overlapping allowlists. Note `DemoTenantSeeder.php:315` creates devices with no
`webhook_token`, so token-less devices are reachable by a path that is not the controller.

**2. `DeviceController.php:523` — `webhook_token` also has no unique index.** *[Superseded 2026-09-23: it has one now — §11e.]* 256-bit
`bin2hex(random_bytes(32))`, so collision is negligible *in practice* and unprevented *in
schema*.

**3. `OrganizationProvisioner.php:335` — a builder factory that cannot enforce its own
contract.** `(new $modelClass)->newQuery()->withoutGlobalScope('tenant')` — dynamic model,
no predicate. Safe **only** because both current callers add one immediately (`:301` and
`:438`, each `->where('tenant_id', …)`). A third caller that forgot would be a silent
cross-tenant read and nothing would catch it. *[Superseded 2026-09-23: the tenant is now a required argument and the predicate is inside the helper — §11e.]*

**4. Fifteen sites derived from a key, stating nothing.** *[Count corrected 2026-09-23:
there are **nine** bare `::find()` sites, not fifteen — see §11g. The fifteen is the size
of the "derived from a tenant-owned key" row in the class table above, which also counts
sites stating `webhook_id`, `payroll_run_id` and the like; this prose conflated that class
with the bare-`find` subset. Resolved in §11g.]* Bare `::find($id)` on
tenant-scoped models. Each is safe because the id arrives from a trusted dispatch, but the
query asserts nothing — the asymmetry root `CLAUDE.md` already flags inside
`DispatchWebhookJob`, where `handle()` states `tenant_id` and `failed()` derives from
`webhook_id`.

**5. `StoreEmployeeRequest.php:52` — validation that does not scope.** *[Superseded
2026-09-23: a foreign `public_id` is now rejected with 422 — §11f. The six sibling relation
fields named there still behave as described below.]* Not a bypass, but
adjacent and worth recording. `'supervisor_id' => ['nullable', 'exists:employees,public_id']`
uses Laravel's presence verifier, which **does not apply Eloquent global scopes**, so
another tenant's `public_id` passes validation. It does not become a leak:
`EmployeeController::resolveRelationIds():287` resolves via a *scoped*
`where('public_id', …)->first()`, so a foreign id resolves to `null`. The effect is a
**silently nulled supervisor** — a data-integrity wart, and the reason
`ScanMissingPunchesJob:84`'s unscoped supervisor lookup is in fact safe.

#### What this pass does not claim

It judged each statement, and each caller where a statement alone was not enough. It did
**not** trace every dispatch path for all fifteen derived-key sites; the highest-risk ones
were checked individually (`BackupTenantJob`'s requester is always `$request->user()->id`
from the admin controller; `$runs` in `ExecutiveDashboardService` derives from a
`where('tenant_id', $tenantId)` query at `:564`/`:597`) and the pattern taken as sound for
the rest. Tracing those fifteen is a separate pass.

**Nothing was changed.** This is a measurement, recorded so the next reader starts from it
rather than repeating it.

#### The shape, stated plainly

It is not a list of bugs. It is that **106 of 156 sites prove their own safety and 50 do
not** — they are safe because of something elsewhere: a gate, a dispatcher, a caller, a
backfill, an unenforced uniqueness assumption. `TenantScopeBypassInventoryTest` counts all
156 identically and audits none of them.

*[Re-measured 2026-09-23 after §11e–§11h: **108 of 157 and 49** (§11i), then **113 and
44** once the five conditional predicates became unconditional (§11j). The figures above
are left as the 2026-09-22 reading they were.]*

---

### 11e. Enforcing three of the five — **2026-09-23**

§11d found nothing that can reach another tenant's rows, and five sites that are safe for
reasons *nothing enforces*. This pass closes three of them, choosing the mechanism that
fails loudest at the point where the mistake would be made: a unique index over a test, a
test over a comment. Two are left open deliberately, because enforcing them would change
behaviour rather than guard it, and that is the owner's call rather than an audit's.

#### What changed

**§11d site 3 — `OrganizationProvisioner.php:335`. Code change; the strongest of the
three.** The helper returned a ready-to-use unscoped builder and stated nothing; its safety
lived entirely in the two callers that added `->where('tenant_id', …)` afterwards. The
tenant is now a **required argument** and the predicate is applied inside the helper:

```php
private function query(string $modelClass, int $tenantId): Builder
{
    $query = (new $modelClass)->newQuery()
        ->withoutGlobalScope('tenant')
        ->where('tenant_id', $tenantId);
```

Both callers passed the same value one line later, so the generated SQL is unchanged — this
is a pure guard, not a behaviour change. It is better than a test because it removes the
failure mode instead of detecting it: a third caller *cannot* forget an argument the
signature requires, and PHPStan says so before the code runs. This was judged the most
likely of the five to break, because breaking it needed no unusual reasoning — just
ordinary reuse of a `private` method that looks like it hands you a query.

**§11d site 2 — `devices.webhook_token`. Unique index.**
`2026_09_23_000001_add_unique_index_to_device_webhook_token`. The token lookup at
`DeviceController.php:523` drops the tenant scope and lets the token both select and
authenticate; that was safe only because `Device::generateWebhookToken()` happens to be
`bin2hex(random_bytes(32))`. The invariant now lives in the schema, so a weaker generator —
a short `Str::random()`, a derived value, an operator-supplied token — fails at the insert
instead of silently resolving to another tenant's device.

NULL is still allowed, and a unique index permits unlimited NULLs on both SQLite and
MariaDB. Token-less devices are a supported mode (they authenticate by allowlist instead)
and `DemoTenantSeeder.php:315` creates them, so **the column was deliberately not made NOT
NULL** — that would have been a behaviour change, and a breaking one.

The migration refuses to run if duplicate non-null tokens already exist, rather than failing
with an opaque driver error. By construction there should be none: tokens are generated per
row on create (`:101`), on rotate (`:251`), and by the 2026-08-23 backfill. Its message
reports how many values are shared and **never a token value** — those are credentials.

**§11d site 1 — `devices.serial_number`. Tests, not an index.** A unique index is the
louder mechanism and the wrong one here: the correct index would be tenant-scoped
(`tenant_id, serial_number, adapter_type`), and a unique index on a tuple the bypassed query
does not fully state still permits the wrong row. What actually holds this site safe is
`Device::webhookIpAllowed()` being fail-closed, so that is what is now pinned, at the level
where someone would loosen it.

`tests/Feature/Security/DeviceWebhookTenantScopeTest.php` adds: seven table-driven
assertions that `webhookIpAllowed()` returns false for a null IP, an empty IP, a null
allowlist, an empty allowlist, a non-matching IP, a whitespace-only allowlist and the case
where both are absent; the positive cases (exact address, CIDR block); the token's
64-hex-character shape and non-repetition; the unique index refusing a shared token while
still admitting any number of token-less devices; and the cross-tenant case §11d called the
residual — **two tenants holding the same serial**.

That last test asserts the invariant that actually holds rather than the one that looks
natural. Which row `->first()` returns is undefined, so it does not assert "the right device
is chosen". It asserts that **the wrong tenant gets nothing either way**: selecting tenant
A's device means the source IP is not on A's allowlist and the call is rejected; selecting
tenant B's means the record is filed against B, because `webhookZkteco()` files against
`$device->tenant_id` and resolves the employee with `->where('tenant_id', $device->tenant_id)`
— verified, not assumed.

Pre-existing coverage was better than the plan for this pass assumed:
`DeviceManagementTest.php:357-450` already exercised `token_required`, the allowlisted-IP
accept, the non-allowlisted reject and the no-allowlist fail-closed case at the HTTP level.
What was missing was the unit-level edge cases and the two-tenant collision, which is what
was added.

#### What was left open, and why

Both remaining sites need a decision, not an audit.

**§11d site 4 — the fifteen bare `::find($id)` sites.** No database constraint can express
"this id came from a trusted source", and a blanket lint against `::find()` under a bypass
would fire on all fifteen legitimate sites and be suppressed — a comment in a linter's
voice. Two real options: tests at the boundary (assert request-facing routes bind by
`public_id` rather than integer id, and that each job fails closed on a foreign id), or
stating `tenant_id` explicitly at all fifteen, which is mechanical and would move them into
the self-proving column. The second carries a caveat worth stating: if any of the fifteen is
today relying on a cross-tenant read that is *intentional*, adding the predicate turns it
into a null and a downstream error. No evidence of that was found, but fifteen sites is
enough that it should not be asserted without running the suite.

**§11d site 5 — `supervisor_id` validation.** *[Authorised and done on 2026-09-23 — §11f.
The reasoning below is what it was weighed against, and the message concern it raises is
the one the implementation had to satisfy.]* Scoping the `exists:employees,public_id` rule
is **a behaviour change, not a guard**. Today a foreign `public_id` is accepted and silently
nulled by `resolveRelationIds()`; a scoped rule returns 422 instead. That is visible to every
API client, needs the OpenAPI contract updated, and carries a subtlety that makes it worth
doing carefully rather than quickly: the current silent null tells an attacker nothing, while
a 422 that distinguishes "no such employee" from "employee exists in another tenant" would
confirm a `public_id` across tenants. A scoped rule must return the *same* message as a
genuinely non-existent id, or it leaks what the scope was added to hide.

A third flag, recorded so it is not re-derived: a unique index on `devices.serial_number`
would **reject existing duplicate rows at migration time** and change what device
registration accepts. It is a behaviour change, it needs a production data audit first, and
that audit is not runnable from here. *[Authorised and done on 2026-09-23 — §11h. The
audit still is not runnable here, so the migration refuses to run against duplicates and
names them instead. §11h also records two things this paragraph did not anticipate: a plain
index would have burned serials permanently because devices soft-delete with no restore
route, and a tenant-scoped index would not have closed the site at all.]*

#### What this pass does not claim

It does not audit the 50 sites §11d found that do not prove their own safety (44 since §11j); it enforces
three specific invariants that §11d found unenforced. The count in
`tests/Feature/Security/tenant-scope-bypasses.php` is unchanged at **156 across 54 files** —
verified with the tokeniser after the change — because no bypass was added or removed.

The new tests were **not run locally**. `composer install` fails in this environment with
`Could not authenticate against github.com` (`AuthHelper.php:132`), so there is no
`vendor/autoload.php` and Pest cannot execute here. They are verified by CI.

---

### 11f. Site 5 closed — scoped employee relation validation — **2026-09-23**

§11e closed three of §11d's five and left two, both because enforcing them changes
behaviour rather than guarding it. The owner authorised one of those changes: **an
employee relation `public_id` belonging to another tenant now returns 422 instead of 201
with the field silently nulled.**

It landed in two passes on the same day, and this section records both. The first scoped
`supervisor_id` alone, which is the field §11d named. It also surfaced that the same
defect sat on **six sibling fields** in the same two request classes; those were listed
for the owner rather than changed, and then authorised. *"Six siblings"* below is that
second pass. Where this section says "the rule" or "the field" in the singular, it is
describing the first pass; all seven behave identically now.

#### What was wrong

`'supervisor_id' => ['nullable', 'exists:employees,public_id']` goes through Laravel's
DatabasePresenceVerifier, which queries the table directly and **does not apply Eloquent
global scopes**. Another tenant's `public_id` therefore validated. It never became a
cross-tenant *read* — `EmployeeController::resolveRelationIds():287` resolves with a scoped
`where('public_id', …)->first()`, so the value became `null` — but the two layers disagreed
about what a valid supervisor is and only one of them said so. The caller got 201 Created
with the supervisor quietly missing.

#### The fix, and why it is not a validation rule

The obvious form is `Rule::exists('employees', 'public_id')->where('tenant_id', $tenantId)`.
It was written, then withdrawn, because `Http/Requests/Billing/ChangePlanRequest.php:16-21`
already records why this repository does not use that builder:

> *"Scramble derives the public schema from these rules and emits a plain `string` for the
> string form, which is what `generated.ts` already carries; the builder object is untested
> here and the contract gate fails on drift."*

That warning is load-bearing in this environment for a second reason: `composer install`
fails here, so `artisan scramble:export` cannot run, so a drift failure could be neither
predicted nor repaired locally. Scramble also lifts comments above an array key into the
published schema as a `description` — visible at `generated.ts:6904` where
`create_login`'s PHP comment appears verbatim — so the explanatory comment first written
above `supervisor_id` would have been published into the client-facing contract, and it
described the vulnerability.

So the check moved to a `withValidator()` hook, in
`Http/Requests/Employee/Concerns/ValidatesSupervisorTenancy.php` (renamed to
`ValidatesRelationTenancy.php` in the second pass). Scramble reads `rules()`;
a hook is invisible to it. **`rules()` is byte-identical to the previous commit in both
requests** — verified by diff — so the contract provably cannot move.

The hook does not restate the predicate. It runs `Employee::where('public_id', $id)
->exists()` — *the resolver's own lookup*, with both the tenant global scope and the
soft-delete scope applying for the same reasons they apply there. A hand-written
`where('tenant_id', …)` could drift from the resolver; this cannot, because it is the
resolver's query. Soft-deleted supervisors are consequently rejected too, which is not an
extra rule but the same consequence: they also resolved to `null`.

It is shared between `StoreEmployeeRequest` and `UpdateEmployeeRequest` as a trait rather
than copied, for the reason root `CLAUDE.md` gives about `DispatchWebhookJob`: two halves of
one control that state things differently is the shape a later defect takes.

#### The message is part of the fix

The rejection uses Laravel's own `validation.exists` line — *"The selected supervisor id is
invalid."* — identical to what a genuinely nonexistent `public_id` produces.
`validation.attributes` is empty (`lang/en/validation.php:198`), so Laravel derives
"supervisor id" itself and the hook supplies the same string.

This is required, not cosmetic. A message distinguishing "no such employee" from "that
employee is in another tenant" would confirm a `public_id`'s existence across tenants —
precisely what the scope exists to hide, and a worse leak than the silent null it replaces.
`EmployeeRelationScopedValidationTest` (then `SupervisorScopedValidationTest`) asserts the
two messages are equal rather than merely both 422, so the assumption about Laravel's
attribute derivation cannot rot silently.

#### A consequence worth recording

`ScanMissingPunchesJob:84` looks the supervisor up by integer id with the tenant scope
removed. §11d classed it safe *because* `supervisor_id` can only hold a same-tenant id —
which was true only by accident, as a side effect of the silent null. It is now enforced
upstream. The job did not change; what changed is that its premise is now guaranteed
instead of coincidental.

#### Six siblings — **authorised and closed the same day**

`resolveRelationIds()` maps **seven** fields and treats them identically; all seven carried
the same unscoped `exists:…,public_id` rule in both requests. `supervisor_id` was
authorised first and the other six were listed here as the owner's call. That call came
the same day, so **all seven are now scoped**: `department_id`, `branch_id`, `position_id`,
`grade_id`, `team_id`, `cost_center_id` and `supervisor_id`.

Three things changed to get there, and the first is the one that matters most:

**The field/model map now has one home.** It lived twice — as a literal in
`resolveRelationIds()` and, once the hook existed, implicitly in the hook. Two copies of
the set a control iterates is the `DispatchWebhookJob` shape root `CLAUDE.md` warns about,
and here it would have been worse than untidy: an *eighth* field added to the resolver and
not to the validator is a silently nulled relation again — precisely the defect this
section exists to close. It is now `App\Support\EmployeeRelations::MAP`, read by both.
`EmployeeRelationScopedValidationTest` asserts every mapped field has a rule in both
requests, so the map and the rules cannot cover different sets either.

**The trait generalised** from `ValidatesSupervisorTenancy` to `ValidatesRelationTenancy`,
iterating that map rather than naming a field. The per-field logic is unchanged: skip
absent or already-rejected values, ask the resolver's own scoped query, and on a miss add
Laravel's generic `validation.exists` line with the attribute name Laravel itself would
derive.

**One asymmetry is written down rather than worked around.** `CostCenter` is the only
model in the map without `SoftDeletes`. The validator asks the model instead of assuming a
`deleted_at` column, and the soft-delete test runs over a six-field dataset that omits
`cost_center_id`, because there is no deleted state for it to be rejected in.

The constraints from the `supervisor_id` pass all still hold and were re-verified: the
check is a `withValidator()` hook and not a rule; **`rules()` is byte-identical to the
previous commit in both requests**, confirmed by diffing the extracted method; no comment
sits above an array key in `rules()`, so nothing new reaches the published schema; and
`@mixin FormRequest` uses the imported name, since `fully_qualified_strict_types` rejects
the leading-slash form — that one cost a red Pint gate on PR #60.

#### What this pass does not claim

The new tests were **not run locally**; `composer install` fails here with `Could not
authenticate against github.com` (`AuthHelper.php:132`). CI is the verification. The bypass
inventory is untouched at 156 across 54 files — this change adds no `withoutGlobalScope`
call. No application behaviour outside these seven validation fields was altered.

It does not claim the *other* unscoped `exists:` rules in this repository are safe. It
fixed the seven that `resolveRelationIds()` owns, because those are the ones §11d traced
end to end. Any request elsewhere validating a `public_id` with the string form has the
same presence-verifier gap, and whether it matters depends on what resolves the value
afterwards — which is a separate pass, not an inference from this one.

---
### 11g. Site 4 closed — and the count was wrong — **2026-09-23**

§11d's fourth fragile site read *"Fifteen sites derived from a key, stating nothing. Bare
`::find($id)` on tenant-scoped models."* The owner authorised stating `tenant_id` at all
fifteen. **There are nine, and only five of them can or should carry a predicate.** The
measurement came first and it changed the work, so it is recorded before the fix.

#### Where fifteen came from

The class table above §11d's fragile-site list has a row *"Derived from a tenant-owned key
| 15 | `payroll_run_id`, `user_id`, `webhook_id`, `subscription_id`, a `$run` already
scoped"*. That row counts every site whose safety rests on a key — including ones that
**do** state a predicate, just not on `tenant_id`. The prose beneath it then described that
count as bare `::find()`, which is a strict subset. Two different quantities, one number —
the same trap this file records for the 156/161 bypass count, repeated at smaller scale.

Enumerated with the tokeniser (walking each `withoutGlobalScope(s)` statement to its
terminating `;` and collecting the method chain, so multi-line chains are not missed):
**156 bypass statements, 11 whose chain calls `find()`/`findOrFail()`, of which 2 already
state a predicate** — `DispatchWebhookJob:50` states `tenant_id` and `id`, `:168` states
`webhook_id`. Nine bare.

#### The nine, and what each can actually take

| # | Site | Model | Outcome |
|---|---|---|---|
| 1 | `Jobs/BackupTenantJob.php:57` | `Tenant` | **Impossible** — global model |
| 2 | `Jobs/BackupTenantJob.php:113` | `User` | **Must not** — platform-admin requester |
| 3 | `Jobs/DispatchWebhookJob.php:41` | `Webhook` | **Scoped** |
| 4 | `Jobs/NotifyAnnouncementAudienceJob.php:50` | `Announcement` | **Scoped** |
| 5 | `Jobs/ProcessPayrollJob.php:74` | `PayrollRun` | **Scoped** |
| 6 | `Jobs/ProcessPayrollJob.php:120` | `PayrollRun` | **Scoped** |
| 7 | `Services/Migration/WorkforceMigrationService.php:238` | `Employee` | **Scoped** |
| 8 | `Admin/AdminTenantController.php:344` | `Tenant` | **Impossible** — global model |
| 9 | `Admin/AdminTenantController.php:365` | `User` | **Must not** — super-admin recovery |

**Two are impossible, not overlooked.** `Tenant` is on the Global Model List in
`docs/CLAUDE.md`: no `BelongsToTenant`, no `tenant_id` column. There is no tenant scope to
re-apply, and `withoutGlobalScopes()` there removes nothing tenant-related at all.

**Two would be regressions.** `BackupTenantJob:113` notifies whoever asked for the export,
and the job is dispatched only from `AdminTenantController:382` — a platform-admin surface.
The requester is a super admin whose `tenant_id` is null, never the backed-up tenant's, so
`where('tenant_id', $tenant->id)` would match nobody and **silently drop every backup
notification**. `AdminTenantController:365` recovers the super admin behind an impersonation
token: during impersonation the resolved tenant is the *impersonated* one, so any predicate
finds nobody and exiting an impersonation stops working. Its authority is the
`isSuperAdmin()` re-check on the next line, not the lookup. This is exactly the
"intentional cross-tenant read" §11e warned would be turned into a null. Both now carry a
comment saying so, so the next reader does not "fix" them.

#### The five that were scoped, and where the predicate comes from

Site 7 was the straightforward one: `mergeTarget()` already receives `$tenantId` as an
argument, and its *other* branch — `$this->resolver->resolve($tenantId, $signals)` — scopes
by it. Only the `if` branch trusted `$row->resolved_employee_id` outright, a staging column
written earlier and possibly stale. Two halves of one method disagreeing; now they do not.

Sites 3–6 had **no tenant id in scope at all**. Each is the *root* lookup of a queued job
whose payload carried only a row id, so the tenant was derived *from the row being
fetched* — and a predicate read off the row you just fetched proves nothing about which row
you were entitled to fetch. `ProcessPayrollJob`'s own comment claimed it was "scoped
explicitly by the run's own `tenant_id`", which is that circularity stated as a virtue.

The fix is to carry the tenant in the payload. Each job has exactly one dispatch site and
each dispatcher already holds the tenant, so the change is three call sites:

| Job | Dispatcher | Source |
|---|---|---|
| `DispatchWebhookJob` | `WebhookDispatcher::queue()` | `$webhook->tenant_id` |
| `NotifyAnnouncementAudienceJob` | `AnnouncementController` | `$announcement->tenant_id` |
| `ProcessPayrollJob` | `PayrollController` | `$run->tenant_id` |

What this buys is not theoretical. A wrong id in a payload — a bug, a replay, a
hand-requeued job — previously meant acting on another tenant's row: `ProcessPayrollJob`
computes and writes payroll, `failed()` marks a run failed, `DispatchWebhookJob` signs a
payload and POSTs it to an endpoint, and `NotifyAnnouncementAudienceJob` calls
`CurrentTenant::set()` from the row it found and then notifies **that** audience. It now
finds nothing instead.

`DispatchWebhookJob::failed()` also gained `tenant_id`, which is slightly beyond the
bare-`find` brief and worth stating: it was not a bare `find` — it stated `webhook_id`. But
root `CLAUDE.md` records its asymmetry with `handle()` as *"the shape a later defect
takes"*, and the id is now in hand, so leaving the two halves disagreeing to stay inside a
line-item boundary would have been the wrong call.

#### A compatibility decision worth your attention

`$tenantId` is declared **nullable with a default**, trailing the existing arguments, and
the predicate is applied only when it is present. That is not hedging: PHP restores an
object from `unserialize()` without running the constructor, so a property absent from an
older serialized payload takes its declared default rather than staying uninitialized. A
required `readonly int` would have made **every job already on the queue at deploy time
fail permanently** — `DispatchWebhookJob` has `tries = 5` with backoff to 24h, so those
failures would trickle in for a day.

The cost is that the null branch is not self-proving. It is transitional: every dispatch
since this change supplies the id, so once a queue drain has passed the deployment, the
argument can be made a required `int` and the null branches deleted. Both halves are
tested — the rejection and the compatibility contract.

*[Superseded 2026-09-23 — §11j. The drain has passed: `$tenantId` is a required
`readonly int` on all three jobs, the null branches are deleted, and the compatibility
test with them. The deploy precondition this paragraph describes is now written out in
`docs/DEPLOYMENT.md` → *Draining the queue before an upgrade*, including the 24-hour
`DispatchWebhookJob` backoff that a drain alone does not clear.]*

#### The Scramble comment trap is wider than §11f recorded it

§11f drew the rule as *"never put an explanatory comment above a key in `rules()`"*. That
reading is too narrow, and it cost a red API-contract gate on the first push of this work.
The `AdminTenantController` site is reached through `response()->json([...])`, and a
comment written above the `'tenant' =>` key was lifted verbatim into the published schema:

```
18521a18522,18524
>   *  `Tenant` is a global model with no `tenant_id` column, so there is
>   *  no tenant scope to re-apply — and the id read is the
>   *  impersonator's own. Reviewed under BASELINE.md §11g.
```

So the rule is **any array literal the spec is derived from** — FormRequest rules and
controller response arrays alike. A comment attached to a *statement* is fine, which is why
the note on `resolveImpersonator()`'s lookup survived the same run untouched. The one
adjacent to a response key was deleted rather than reworded: anything left there publishes,
and `scramble:export` cannot run in this environment to check a reword. That site's reason
lives in the table above instead.

Worth recording as a pattern rather than an incident: the rule was written down two passes
earlier, by the same hand that then broke it, because it was written about the place it was
first met instead of about the mechanism.

#### What this pass does not claim

The bypass inventory is unchanged at **156 across 54 files**, verified with the tokeniser:
no `withoutGlobalScope` call was added or removed, only predicates attached to existing
ones. Four of the nine sites still state nothing, deliberately, and are now commented
rather than left to be rediscovered.

It does not re-audit the other six members of §11d's fifteen-strong "derived from a key"
class — the ones stating `webhook_id`, `payroll_run_id` and similar. Those were already
counted as deriving from a tenant-owned key and are unchanged.

The new tests were **not run locally**; `composer install` fails here with `Could not
authenticate against github.com` (`AuthHelper.php:132`). CI is the verification.

---
### 11h. Site 1 closed — the last of §11d's five — **2026-09-23**

`DeviceController::resolveWebhookDevice()` selects a device by
`(serial_number, adapter_type)` with the tenant scope dropped, then `->first()`.
Nothing made that pair unique, so with two tenants holding the same serial the
row returned was undefined. §11e deliberately did **not** add an index, pinning
the fail-closed IP allowlist instead and recording the index as an owner
decision because it rejects existing rows at migration time. The owner
authorised it.

Two things turned up that the §11e plan had not, and both changed the shape of
the work.

#### The index cannot simply be added

`Device` soft-deletes, `DeviceController::destroy()` soft-deletes, and **there is
no restore route**. A plain unique index counts soft-deleted rows, so deleting a
device would burn its serial permanently with no way to re-register it through
the API — a worse and more likely regression than the ambiguity being fixed.
MariaDB has no partial indexes, so `WHERE deleted_at IS NULL` is not available.

The index is therefore built on a generated column that goes NULL once the row
is deleted:

```php
$table->string('serial_number_active')
    ->nullable()
    ->virtualAs('CASE WHEN deleted_at IS NULL THEN serial_number ELSE NULL END');
$table->unique(['serial_number_active', 'adapter_type'], 'devices_live_serial_unique');
```

NULLs repeat freely in a unique index on both drivers, so any number of deleted
rows may share a serial while live ones may not. The column is VIRTUAL rather
than STORED because SQLite permits adding a virtual generated column with
`ALTER TABLE` and refuses a stored one, and the suite runs on SQLite while
production runs on MariaDB. **There was no precedent for a generated column in
this repository**, and none of it could be executed locally, so CI was the first
thing to run it.

#### A tenant-scoped index would not have worked

The obvious shape — `(tenant_id, serial_number, adapter_type)` — is the one that
leaves the defect in place. The bypassed lookup does **not** state `tenant_id`;
two *different* tenants holding the same serial is precisely the case it cannot
tell apart. Only global uniqueness makes that `->first()` sound.

That has a cost, stated rather than buried: registering a serial another tenant
already holds now fails, which tells the caller that serial exists somewhere on
the platform. It is a cross-tenant existence oracle of the kind §11f went to
some trouble to avoid in `supervisor_id` validation. The difference is that here
it is inherent — any global uniqueness constraint is observable — and the
exposure is narrow: an authenticated operator, registering hardware they
physically hold, learns existence and nothing else. The message names no tenant,
no device and no owner.

#### Two layers, because the index alone would be weaker than it looks

The query was also changed to treat ambiguity as a rejection:

```php
$candidates = Device::withoutGlobalScope('tenant')->…->limit(2)->get();

if ($candidates->count() > 1) { … return null; }
```

The index is a schema fact; this is the code that would act on a violation of
it. An older database, an unrun migration, or a future change that drops the
index all leave this path reachable, and the guard costs one query shape. An
ambiguous serial now authenticates nobody, which is the same fail-closed default
`BelongsToTenant` and `webhookIpAllowed()` already take.

Testing the guard requires dropping the index inside the test, because the index
covers `UPDATE` as well as `INSERT` and there is no way to forge a duplicate
while it exists. That is written into the test rather than worked around.

#### The inventory moved, and the honest answer to its own question

`ValidatesSerialUniqueness` — the hook that turns a constraint violation into a
422 rather than a 500 — queries across tenants, so the pin went **156/54 →
157/55**. The inventory test asks one question of every new bypass: does the
query state `tenant_id` itself, or derive from a key already tenant-owned?

**Neither.** It is cross-tenant on purpose, for the same reason the index is
global. Recorded as such in `tenant-scope-bypasses.php` rather than dressed up:
it reads existence only, returns no row, reads no field, and names nothing.

The hook is a `withValidator()` hook and not a `Rule::unique(...)`, and `rules()`
is byte-identical in both device requests — verified by diffing the extracted
method. §11g cost a red contract gate learning that Scramble publishes from
array literals generally, and that lesson is now applied rather than relearned.

#### What this pass does not claim

It does not claim production has no duplicate serials. That audit is not
runnable from here, so the migration refuses to run against them and prints the
offending device `public_id`s and owning `tenant_id`s to act on. **If it fails on
deploy, that is the audit reporting, not the migration breaking.**

The generated column is the first in this repository and was verified only by
CI, on both SQLite and MariaDB. The `down()` path drops the index and the column
but was never executed against MariaDB.

With this, all five of §11d's "safe for reasons nothing enforces" sites are
closed: §11e took three, §11f the `supervisor_id` rule and its six siblings,
§11g the bare `::find()` sites, and §11h the device serial.

---

### 11i. Re-measuring §11d's shape after the five closures — **2026-09-23**

§11d's headline — **106 of 156 sites prove their own safety, 50 do not** — was measured on
2026-09-22, the day before §11e–§11h changed seven call sites and added an eighth. It is a
dated measurement and it stays where it is; what it is no longer is a description of the
code. §12b of this file is a catalogue of figures that drifted into fiction by being
correct once, so this section re-runs it rather than leaving the reader to.

Same test as §11d: a `where`-family predicate on `tenant_id` **in the same statement** as
the bypass, over the **157** sites `tenant-scope-bypasses.php` now pins.

| Class | §11d (156) | now (157) |
|---|---|---|
| **SAFE** — same-statement predicate on `tenant_id` | 106 | **108** |
| **SAFE-BY-DESIGN** — target is a global model (`Tenant`), no scope to drop | 11 | 11 |
| **SAFE-BY-DESIGN** — no same-statement predicate, justified individually | 39 | **38** |
| **UNSAFE** | 0 | **0** |

**The headline is now 108 of 157 prove their own safety; 49 do not.**

#### What moved

Two sites moved into SAFE, both by a code change rather than by a re-reading:

- **`OrganizationProvisioner::query()`** (§11e). It was §11d's *builder helper* entry — an
  unscoped builder whose safety lived in the two callers that added the predicate a line
  later. The predicate is now on the same chain as the `withoutGlobalScope`, so the query
  states it.
- **`WorkforceMigrationService::mergeTarget()`** (§11g).
  `->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->find(...)`, one statement.
  It was inside §11d's *derived from a tenant-owned key* row, which drops 15 → 14 before
  the paragraph below takes five more out of it.

One site entered the justified-individually class, and it is the reason 39 falls by one
rather than two:

- **`ValidatesSerialUniqueness`** (§11h) — cross-tenant on purpose, guarded by a **global**
  unique index instead of a predicate. §11h states that trade in full; the classification
  here just declines to launder it.

#### What did not move, and why that is the finding

**Five sites gained a `tenant_id` predicate in §11g and still do not count.** They are
`DispatchWebhookJob::handle()` and `::failed()`, `NotifyAnnouncementAudienceJob::handle()`,
and `ProcessPayrollJob::handle()` and `::failed()`. Each has this shape:

```php
$query = PayrollRun::withoutGlobalScopes();

if ($this->tenantId !== null) {
    $query->where('tenant_id', $this->tenantId);
}

$run = $query->find($this->payrollRunId);
```

The predicate is in a **separate, conditional statement**, so §11d's test does not see it —
and the test is right not to. A predicate guarded by `!== null` on a nullable payload field
is not stated by the query; it is stated by the dispatcher, which is the dependency §11g
opened in order to remove. The null branch exists for a good reason and §11g records it:
PHP restores a queued job through `unserialize()` without running the constructor, so a
required property would make every job already on the queue at deploy time fail
permanently. It is transitional by design.

That makes the closing figure **113 of 157**, not 108, and it is one commit behind a queue
drain: make `$tenantId` required on the five, delete the five `if` blocks, and the
predicate is on the chain. *[Done the same day — §11j. The figure is now **113 of 157**.]* No other class in the 49 is a deletion away — by §11d's own
table the rest are platform-admin gates, pre-authentication secrets, global models and
scheduler sweeps, where a `tenant_id` predicate is either impossible or contrary to the
feature.

Until then the five are better than they were — the tenant is in the payload, one dispatch
site each, and `QueuedJobTenantPredicateTest` fails if any of them stops scoping — without
being self-proving, which is the exact distinction §11d exists to draw. **Having a
predicate is necessary, not sufficient; having one conditionally is neither.**

#### What this pass does not claim

It does not re-audit the 49. §11d read them individually on 2026-09-22 and that reading is
unchanged for every site this session did not touch. This is arithmetic over a known delta
— four merged pull requests, read against the same test — not a third pass. **No code
changed here.**

---

### 11j. The drain deletions — the last five sites close — **2026-09-23**

§11i left one item: five queued-job sites that carried a `tenant_id` predicate behind
`if ($this->tenantId !== null)` and therefore did not satisfy §11d's test. This is that
deletion.

`$tenantId` is now a **required `readonly int`** on `ProcessPayrollJob`,
`DispatchWebhookJob` and `NotifyAnnouncementAudienceJob`, the five `if` blocks are gone,
and each lookup states the predicate on its own chain:

```php
$run = PayrollRun::withoutGlobalScopes()
    ->where('tenant_id', $this->tenantId)
    ->find($this->payrollRunId);
```

#### The measure

| Class | §11d (156) | §11i (157) | now (157) |
|---|---|---|---|
| **SAFE** — same-statement predicate on `tenant_id` | 106 | 108 | **113** |
| **SAFE-BY-DESIGN** — global model (`Tenant`) | 11 | 11 | 11 |
| **SAFE-BY-DESIGN** — no same-statement predicate, justified individually | 39 | 38 | **33** |
| **UNSAFE** | 0 | 0 | **0** |

**113 of 157 prove their own safety; 44 do not.** That is the figure §11i named as the
ceiling reachable by deletion, and it is reached. The remaining 44 are the classes §11d
read individually — platform-admin gates, pre-authentication secrets, global models,
billing sweeps, scheduler sweeps that set the tenant per row — where a `tenant_id`
predicate is impossible or contrary to the feature. None of them is a deletion away, and
closing any further would mean changing behaviour, not tightening a signature.

#### What the deletion costs, and why it is not free

§11g made the argument nullable for a real reason, restated because it is the whole risk
here: **PHP restores a queued job from `unserialize()` without running the constructor.** A
payload serialized before this deploy carries no `tenantId`. The property is typed with no
default, so it stays *uninitialized* rather than taking null, and the first read throws
`Error: Typed property … must not be accessed before initialization`.

So this change **requires a queue drain before it deploys**, and that is now written where
a deployer will meet it — `docs/DEPLOYMENT.md` → *Draining the queue before an upgrade* —
rather than asserted in a commit message. The three job docblocks point at it by name.

**A drain does not close the window completely, and the runbook says so.**
`--stop-when-empty` stops when the queue has nothing *ready*; a delayed retry is not ready.
`DispatchWebhookJob` backs off `[60, 300, 1800, 7200, 86400]`, so a delivery already four
attempts in has its last attempt scheduled **24 hours out** and survives any drain run
immediately before the deploy. The runbook gives three ways to handle that — a 24-hour
quiet window, accepting a bounded loss, or flushing the delayed set — and names the trap in
the second: `queue:retry` re-queues the *old* payload and fails identically, so recovery is
a fresh dispatch from the deliveries dialog, not a retry.

Worth being exact about the blast radius, because "fails permanently" reads worse than it
is. The failure is an `Error` at the first property read, before any query runs: nothing is
written, nothing is read across a tenant boundary, and the job lands in `failed_jobs` where
it is visible. What is lost is the work, not the isolation. `ProcessPayrollJob`
(`$tries = 1`) and `NotifyAnnouncementAudienceJob` (`$tries = 2`, no backoff) have no
delayed-retry window worth planning around; the exposure is webhook deliveries alone.

#### Tests

`QueuedJobTenantPredicateTest`'s compatibility test —
`omitting the tenant id keeps the old behaviour for jobs already queued` — is **deleted**,
because the behaviour it pinned is the behaviour this section removes. Keeping it passing
would have meant keeping the default.

Two replace it, and they fail on different regressions:

- `the tenant id is required on every job that scopes by it` reflects over all three
  constructors and asserts the parameter is **not optional** and typed **non-nullable
  `int`**. Optional is how the predicate became conditional in the first place; required
  but `?int` is the same defect one step later, since a caller could pass null explicitly
  and get the unscoped lookup back.
- `a job that scopes by tenant cannot be constructed without one` asserts the
  `ArgumentCountError`, which is what the signature actually buys.

Every other construction site in the suite now passes a tenant id — six in
`PayrollQueuedProcessingTest`, three in `NotificationDispatchTest`, two in
`WebhookDeliveryTenantScopeTest`. The three production dispatch sites already did, since
§11g; none of them changed.

---

### 15h. The other `LOWER()` wrappers — measured, and mostly left alone — **2026-09-23**

§15e closed the login path and recorded, as out of scope, that
`App\Services\Identity\IdentityResolver` still wraps four columns in `LOWER()`. That note
implied the same fix would apply there. **It does not, and the reason is worth keeping.**

`fetchCandidates()` is one tenant-scoped query with six OR'd predicates —
`national_id_hash`, `employee_code`, `badge_number`, `email`, `phone`, `name` — and a
disjunction is not the shape §15e fixed. Measured with `EXPLAIN QUERY PLAN` on SQLite
3.45.1 against the real index set, in three variants:

| Variant | Plan |
|---|---|
| As `main` stood | `SEARCH employees USING INDEX … (tenant_id=?)` |
| `employee_code` and `phone` moved to their generated columns | identical |
| **Every** term given an index | identical |
| *Control:* the same predicate with no `OR` | `SEARCH … (tenant_id=? AND employee_code_normalized=?)` |

The seek is on `tenant_id` alone in all three; the disjunction is then evaluated row by
row. The control is what makes this a measurement rather than a guess about the optimiser:
the index works, the `OR` is what stops it being reachable.

**So removing these wrappers cannot make the query faster, and three of them stay.**
`badge_number`, `email` and `name` keep `LOWER()`, with the measurement recorded at the
call site so the next reader does not "fix" them and conclude nothing happened. Note that
two of the three — `email` and `name` — have no index at all to defeat, which is a
separate observation and equally moot here.

**No input matches differently — measured, not argued.** Saying "the class now follows the
column's rule" would be misleading, because the class's rule *was* the column's rule: the
six-replacement expression in `IdentityResolver` was **byte-identical** to
`PHONE_EXPRESSION` in `2026_09_23_000003_index_login_identifier_lookups.php`, compared
programmatically rather than by eye. The class wrote the column's definition out longhand;
this change stops it doing that.

Confirmed differentially on SQLite 3.45.1: both forms — the inline `REPLACE` chain and
`phone_normalized` — run against 12 stored values including a slash (`091/234-5678`),
embedded letters, a non-breaking space, Arabic-Indic digits, empty and NULL, queried with
every value `normalizePhone()` accepts. **12 query values × 12 rows, 0 differences.**

The asymmetry this section records is therefore **unchanged, not introduced**:
`091/234-5678` normalises to `091/2345678` — the slash is not one of the six characters —
so a query for `0912345678` misses it, before and after, identically.

**What did change, and why it is not a performance claim.** `employee_code` and `phone`
now compare against `employee_code_normalized` and `phone_normalized`, the generated
columns added in §15e. Those columns already carry exactly these expressions, so the
comparison is unchanged and `IdentityResolutionTest` — exact code, case-insensitive email,
phone-only, name-resemblance, cross-tenant — is untouched and is the evidence. The gain is
that the normalisation now has **one** definition instead of two. The duplicate mattered:
§15e records a known asymmetry in the phone rule (`normalizePhone()` strips every
non-digit, the column strips six characters, so `091/234-5678` has never matched), and
that asymmetry existed **identically and separately** in this class. Anyone fixing it in
one place would have left the other behind.

**If this path ever needs to be fast**, the fix is structural: one indexed equality per
identifier, unioned in PHP, which also means deciding what `MAX_CANDIDATES` means across a
union rather than a single `LIMIT`. That changes matching behaviour and belongs in its own
review, not in a wrapper cleanup.

---

### 15g. §15f's account of itself was wrong, and the fixture gap that hid it is closed — **2026-09-23**

**Read this before §15f.** Two of §15f's claims were reasoned from the SQLite result rather
than measured on MariaDB, and both are false:

| §15f said | Measured |
|---|---|
| *"The value specified for generated column … is not allowed"* on MariaDB | **MariaDB accepts it** on the `mariadb` connection this project uses. `config/database.php` sets `'strict' => false` there, and every template — `.env.example`, `.env.production.example`, `.env.shared-hosting.example` — selects `DB_CONNECTION=mariadb` |
| *"the MariaDB rehearsal job passed on `main` for the same reason [no device rows]"* | **`DemoTenantSeeder` creates three devices**, the rehearsal job runs `db:seed --force`, and the job passed on `main` at `8b11904` **with those rows present** — a full destroy-and-restore, with `BackupService::restore()` throwing on the first failed statement. So the dump replayed |

**What that changes, and what it does not.** The defect was real and narrower than §15f
said: **a backup taken on the documented configuration was restorable.** The exposure was
never "no restore at all" on MariaDB; it was that replayability had become a property of
*whoever runs the restore* rather than of the backup — a strict `sql_mode`, a restore
through phpMyAdmin or a Plesk import, or `DB_CONNECTION=mysql` (which `config/database.php`
gives `'strict' => true`) each turn the same file into one that will not go back. On SQLite
it fails outright, measured. The fix and the guard are worth what they were; the severity
sentence was not.

`BackupGeneratedColumnReplayTest` now measures all three on both drivers rather than
leaving them to recollection — SQLite's refusal, MariaDB's acceptance on the default
connection, and MariaDB's refusal under `STRICT_ALL_TABLES`.

**All three are measured, including the mechanism.** When this section was first written
`sql_mode` was a *hypothesis* for why MariaDB accepted what SQLite refused. The test
settled it on MariaDB 10.11 in CI: the same statement is accepted on the connection as
configured and rejected once the session is put in `STRICT_ALL_TABLES`. Recorded that way
round — hypothesis, then measurement — because the entire subject of §15f and this section
is what happens when the two are confused.

**The fixture gap, which is the part that generalises.** The round-trip tests in
`BackupRestoreRehearsalTest` created a tenant and an employee and nothing else, so no
`devices` row ever reached a dump there and `serial_number_active` was never exercised.
Three tables carry generated columns today:

| Table | Generated columns |
|---|---|
| `users` | `email_normalized`, `username_normalized`, `phone_normalized` |
| `employees` | `employee_code_normalized`, `phone_normalized` |
| `devices` | `serial_number_active` |

`generatedColumnFixture()` creates a row in each, and
**`it('has a fixture row in every table that carries a generated column')`** reads that list
from `PRAGMA table_xinfo` rather than from a constant, so a generated column added to a
table the fixtures do not touch fails and names the table. A hardcoded list is what failed
here; replacing it with a longer hardcoded list would have failed the same way later.

**And the guard the manifest cannot be.** `BackupService::create()` now calls
`DatabaseDumper::findGeneratedColumnInserts()` and refuses to finish a backup whose INSERTs
name a generated column, deleting the half-written directory first so nothing is left that
could be mistaken for one. sha256 proves the dump is the file that was written; it cannot
prove the file can be put back, and those are different properties. Schema-driven, so a
future generated column is covered without the guard changing.

Deliberately **not** at restore time: an older backup taken before the dumper was fixed may
still restore on a permissive engine, and refusing to try would turn a recoverable
situation into an unrecoverable one.

Verified against a dump produced the pre-fix way — `SELECT *`, then an INSERT naming every
column it returned — because a check that only passes after the fix proves nothing unless
it failed before it:

```
=== pre-fix (SELECT *) ===
  first INSERT : INSERT INTO "users" ("id", "tenant_id", "email", "phone", "email_normalized", "phone_normalized") VALUES …
  guard        : FAIL — {"users":["email_normalized","phone_normalized"]}
  replay       : REJECTED — SQLSTATE[HY000]: General error: 1 cannot INSERT into generated column "email_normalized"

=== post-fix (explicit column list) ===
  first INSERT : INSERT INTO "users" ("id", "tenant_id", "email", "phone") VALUES ('1', '1', 'Selam@Acme.test', '0911 55-66-77');
  guard        : PASS — no INSERT names a generated column
  replay       : accepted
```

In the suite the same thing runs end to end: `PreFixDumper` is `writeRows()` as it stood
before the fix, bound over `DatabaseDumper`, and `create()` is asserted to throw and to
leave no directory behind.

**On both drivers, and it took a second pass to get there.** That test was written inside
`BackupRestoreRehearsalTest`, which skips on anything but SQLite because its *other* tests
drop every table and MySQL commits DDL implicitly. Nothing about the guard is
SQLite-specific — the throw path is one branch on an array — but `PreFixDumper` read
`sqlite_master` and `PRAGMA table_xinfo` and quoted identifiers with `"`, and the file-wide
skip did the rest. The result was a guard **proven to fire on SQLite and assumed to fire on
the engine production uses**, which is the same species of claim §15g exists to correct.
`PreFixDumper` now classifies columns through `DatabaseDumper::generatedColumns()` and
takes its quote character from the driver, and the test lives in
`BackupGeneratedColumnReplayTest`, which has no driver guard because it destroys nothing.

**Was a real backup affected?** Not answerable from this repository. Nothing here records a
`ethr:backup` run on any host, the product has never been deployed to Ethio Telecom (every
Gate 0 row is NOT VERIFIED), and whether a Docker or VPS install ever ran the command is
not something the repo can be read for. What *can* be said: on every configuration this
repository documents, such a backup restores.

---

### 15f. The backup could not be restored once any table had a generated column — **found and fixed 2026-09-23** *(severity corrected by §15g — read that first)*

Found while adding the generated columns in §15e, which is the only reason it was found at
all: it had already shipped, and every test of the backup path was green.

`DatabaseDumper::writeRows()` read each table with `SELECT *` and wrote an INSERT naming
every column it got back. `SELECT *` returns **generated** columns like any other, and
replaying an INSERT that supplies a value for one is rejected outright:

```
SQLite    cannot INSERT into generated column "email_normalized"
MariaDB   accepted on the `mariadb` connection — this line originally claimed an
          error, was never measured, and was wrong. See §15g.
```

`BackupService::restore()` throws on the first statement that fails — correctly, it
refuses to half-apply a dump — so the effect is not a partial restore. **It is no restore
at all.**

**Measured**, PHP 8.4.19 / SQLite 3.45.1, replaying a dump-shaped INSERT against the same
schema it came from:

```
SELECT * returns: id, email, email_normalized
replaying: INSERT INTO t ("id", "email", "email_normalized") VALUES ('1', 'Bob@X', 'bob@x');
RESULT: REJECTED — SQLSTATE[HY000]: General error: 1 cannot INSERT into generated column
```

**This was already live.** `devices.serial_number_active` (§11h) put a generated column in
the schema earlier the same day. From that commit, any database with **at least one device
row** produced a `database.sql` that was written without complaint, verified against its
own sha256, listed in the manifest — and **on some engines** could not be restored.
*(The original sentence ended "could not be restored", flatly. §15g measured it: on the
`mariadb` connection this project configures, it restored. Corrected here rather than
deleted.)* The round-trip tests kept passing because the tables they exercise held no
device rows. **The `Backup restore rehearsal on MariaDB` CI job did have them and passed
anyway — §15g.**

That is the property worth naming: **a backup defect of this shape is invisible at backup
time and only observable at restore time**, which is the one moment when there is nothing
to fall back on. It is exactly the failure mode `BackupRestoreRehearsalTest` exists to
catch, and it slipped past because the fixture data did not happen to populate the one
table that had the new column.

**Fixed.** `writeRows()` now selects an explicit column list from `writableColumns()`,
which drops generated columns per driver — `PRAGMA table_info` omits them on SQLite
(`table_xinfo` is the pragma that includes them, marked `hidden` 2 or 3), and
`SHOW FULL COLUMNS` reports `VIRTUAL GENERATED` / `STORED GENERATED` in `Extra` on
MariaDB. `SHOW FULL COLUMNS` rather than `information_schema` deliberately: it needs only
a privilege on the table itself, which is what a shared-hosting account is given.

Nothing is lost by dropping them. `SHOW CREATE TABLE` and `sqlite_master.sql` carry the
column *definition* into the restored schema, which recomputes the value from the columns
that are replayed — the new test asserts the recomputed value on the far side of a
destroy-and-restore, not merely that the dump parses.

**Pinned** by `BackupRestoreRehearsalTest` → *"never replays a generated column, so a dump
stays restorable"*, which asserts both halves: the schema still carries `email_normalized`,
and no `INSERT` line names it. The existing round-trip tests now cover it by construction
too, since `users` and `employees` always have rows — but a test that covers something by
accident is what let this through in the first place, so the property is stated explicitly.

---

### 15e. Every login scanned the tenant's rows — **found and fixed 2026-09-23**

Risk #12 read *"Unindexable login scans"* and cited one line. It was right, and it
understated the shape: **three of the four identifier lookups had a composite index
sitting right there that the query could not reach.**

`AuthIdentifierResolver` wrapped the column in a SQL function on every path —
`LOWER(email)`, `LOWER(username)`, `LOWER(employee_code)`, and a six-deep `REPLACE()`
chain over `phone`. A predicate on a *function of* a column cannot use an index on that
column, so each lookup fell back to the only index it could use, `tenant_id`, and then
examined every row belonging to that tenant.

**Measured, not reasoned** — `EXPLAIN QUERY PLAN` on SQLite 3.45.1, against the real
schema (`users_tenant_id_email_unique`, `users_tenant_id_username_unique`,
`users_tenant_id_index` present):

| Lookup | Before | After |
|---|---|---|
| email | `SEARCH users USING INDEX users_tenant_id_index (tenant_id=?)` | `SEARCH users USING INDEX users_tenant_id_email_normalized_index (tenant_id=? AND email_normalized=?)` |
| username | `SEARCH users USING INDEX users_tenant_id_index (tenant_id=?)` | `… (tenant_id=? AND username_normalized=?)` |
| phone | `SEARCH users USING INDEX users_tenant_id_index (tenant_id=?)` | `… (tenant_id=? AND phone_normalized=?)` |

**State the magnitude honestly: this was never a full table scan.** `tenant_id` is
indexed, so the engine narrowed to one tenant and scanned that. §13d's G0-J benchmark had
already measured the cost on MariaDB 10.4.32 against the real schema, and those numbers —
not the plan dump above — are the reason this was worth doing (ms per lookup):

| n (employees) | email | email if indexed | username | username if indexed | phone |
|---|---|---|---|---|---|
| 500 | 3.0 | 1.6 | 3.2 | 1.6 | 3.8 |
| 5,000 | 3.7 | 1.4 | 10.3 | 1.2 | 13.1 |
| 20,000 | 11.6 | 1.3 | 39.8 | 1.4 | 52.0 |

Flat against tenant size once indexed; linear in the tenant's rows before — and on the
phone path, linear in the tenant's **employees** as well, with six nested `REPLACE()`
calls evaluated per row. On an endpoint that requires no authentication to reach, against
a MariaDB instance shared with other Ethio Telecom accounts.

**§13d is where this was measured, and it is also where it was deliberately not fixed.**
Its reasoning was sound and its conclusion is now obsolete, so it is worth being exact
about which part changed. §13d established that `LOWER(column)` is redundant on MariaDB —
the columns are `utf8mb4_unicode_ci`, so a bare `=` already matches case-insensitively —
but that dropping it outright **breaks SQLite**, where `TEXT` compares case-sensitively
and the primary test suite runs. It concluded that a driver-identical fix meant *"a
driver-conditional column collation"*, priced that as a schema change, and left it.

A generated column is the third option it did not consider: it is a schema change, but
the *same* schema change on both engines. The normalisation moves from the predicate into
the column, so `LOWER()` still runs — once per write, on the engine's own terms — and the
comparison the query makes is a plain equality that an index can serve. Nothing becomes
driver-conditional.

**Fixed** by `2026_09_23_000003_index_login_identifier_lookups.php`: five VIRTUAL
generated columns — `users.{email,username,phone}_normalized`,
`employees.{employee_code,phone}_normalized` — each carrying the expression the query
used to apply, plus a plain `(tenant_id, …)` index on each. The resolver now compares a
plain column to a value normalised in PHP.

Four constraints, each load-bearing:

- **The expressions are copied character for character.** This must not change which
  identifier matches which user. `LoginIdentifierTest` is untouched and still green,
  which is the evidence for that claim; `LoginIdentifierIndexTest` covers the part a
  response cannot show.
- **VIRTUAL, not STORED**, and **no `->after()`** — the two traps
  `2026_09_23_000002_add_unique_index_to_device_serial_number.php` and
  `2026_09_17_000002_add_catalog_columns_to_plans.php` already record. SQLite refuses a
  stored generated column in `ALTER TABLE`; `after()` diverges column order between the
  engines and Scramble builds the OpenAPI component from column order.
- **Plain indexes, never unique.** On SQLite the existing `unique(tenant_id, email)`
  compares BINARY, so `Bob@x` and `bob@x` are two legal rows today and a unique index on
  `email_normalized` could fail on existing data. Uniqueness is a behaviour change; this
  is not.
- **The columns are `$hidden` on both models**, like `national_id_hash`. `devices.serial_number_active`
  is precedent that Scramble does not publish generated columns
  (it appears nowhere in `generated.ts`), so this is hygiene rather than the fix for a
  known leak — a derived column is not part of the resource.

**Two normalisation asymmetries were preserved deliberately**, and are recorded rather
than fixed because both are *matching semantics* and changing them inside a performance
migration would be exactly the silent behaviour change this section exists to avoid:

1. The phone input is normalised in PHP with `preg_replace('/\D+/', '')`, which strips
   **every** non-digit; the column strips six specific characters. A number stored as
   `091/234-5678` has never matched and still does not.
2. `LOWER()` is ASCII-only on SQLite and collation-aware on MariaDB, while the input side
   uses `mb_strtolower()`. A non-ASCII identifier already behaves differently per driver.

**What this does not cover, stated rather than implied.**

- `LoginRequest::authenticate()`'s super-admin lookup carried the same `LOWER(email)`
  wrapper and runs on *every* login attempt in the system. It is changed here too, for
  consistency and because it is one line, but it was never the expensive one: it also
  states `tenant_id IS NULL`, which is selective down to the handful of platform admins.
- `App\Services\Identity\IdentityResolver` still wraps four columns —
  `employee_code`, `badge_number`, `email`, `name` — in `LOWER()` inside `orWhereRaw`.
  That is a different subsystem (device identity matching), it is not on the login path,
  and two of those columns have no index to defeat in the first place. Out of scope here;
  recorded so the next reader knows the pattern was not swept from the codebase.
  *(Revisited 2026-09-23 — **§15h**. This bullet implied the §15e fix would apply there.
  It does not: that query is a six-way disjunction, and measurement shows it cannot use an
  index on any of those columns however they are written. Two now use the generated
  columns to remove a duplicated normalisation rule; three keep `LOWER()` deliberately;
  none of it is a performance change.)*
- **An indexed VIRTUAL generated column is now a hosting requirement, and the host's
  MariaDB version has never been read.** Verified on **MariaDB 10.11** — both CI database
  jobs run that image, and §11h's unique index on `devices.serial_number_active` has been
  green on it. Not verified anywhere else. Older MariaDB releases restricted indexes on
  virtual columns under InnoDB; the exact threshold is **not established here**, and this
  section does not invent one. §11h created the dependency first, on a table an install
  may legitimately leave empty; this change makes it unavoidable, because `users` and
  `employees` exist on every install and the migration adds the indexes at deploy time.
  **Read the host's `SELECT VERSION()` and run the migration against it before deploy** —
  it belongs in G0-E alongside the PHP extensions, and nothing in
  `deployment/GATE-0-RESULT.md` records a database version today.
- **The §13d benchmark was not re-run.** `composer install` cannot authenticate to
  github.com from this environment, so neither the suite nor
  `api/scripts/login-path-benchmark.php` could be executed locally; CI is the only gate
  this change passed through. §13d's own instruction — re-run the benchmark before and
  after, and expect every "current" column to collapse onto its "if plain `=`" column —
  **is still outstanding**, and is the evidence that would close the loop on the table
  above. The plan dumps in this section are measured; the *improvement* on MariaDB is
  inferred from §13d's `EXPLAIN` (`type=const … rows=1` for the plain-equality form)
  rather than timed.

**One thing found while reading the path, not fixed, and not a defect in the resolver.**
`AuthIdentifierResolver` drops `SoftDeletingScope` along with the tenant scope, so it can
return a soft-deleted row. For **users** that is safe, by two lines in another class:
`UserController::destroy()` sets `status = 'inactive'` before `delete()`, and
`LoginController` refuses a non-active account with 403. Measured 2026-09-23 — it is the
only site in `app/` that deletes a `User`.

For **employees** it is an open question and an owner decision:
`EmployeeController::destroy()` soft-deletes the employee and leaves the linked `User`
untouched and active, with no observer or model hook in between. An offboarded employee
therefore keeps their login — **by email as much as by employee number**, which is why
this is not a resolver defect and not something to patch here. Whether deleting an
employee should deactivate their account is a product decision about offboarding; it is
listed in §16.

---

### 15d. Dunning: one gap fixed, one is an owner decision — **2026-09-15**

Third and fourth findings from the billing tests §12 flagged as missing.

**Fixed — a long-overdue invoice was never escalated.** `HandleOverdueInvoicesJob` runs three tiers: remind at 7 days, mark the subscription past-due at 30, suspend the tenant at 60. Tiers 1 and 2 are bounded *above* (they stop at 30 and 60 days), and tier 3 matched only `overdue` and `past_due`. An invoice the job never saw during the earlier windows was therefore still `sent` at 60 days and **matched no tier at all** — the tenant was never suspended, however long they went without paying.

Reachable exactly when the scheduler stopped for a few weeks. That is the third defect today whose trigger is a dead cron, alongside §15b and §15c. Tier 3 now takes any unpaid status, because it is the safety net and cannot assume the tiers before it ran.

**~~Open~~ — resolved by owner decision 2026-09-15: invoices are created `sent`.**

`BillingService::generateMonthlyInvoice()` writes `status => 'draft'`. Tier 1 matches `status = 'sent'`. **Nothing in `app/` transitions an invoice from `draft` to `sent`** — the only occurrences of that string are the job's own three queries.

So on current behaviour no invoice generated by this system ever enters dunning: nobody is reminded, no subscription is marked past due, and no tenant is ever suspended for non-payment. The escalation chain is inert end to end.

**Resolved.** The owner decided a generated invoice counts as sent. `generateMonthlyInvoice()` now writes `status => 'sent'`, and the `todo` that pinned the broken behaviour is replaced by an end-to-end test that generates a real invoice and drives it through every tier to suspension.

**What is now live, and worth watching:** there is still no email step. An invoice is `sent` in the sense that it exists and is visible in the product, not that anything delivered it. Dunning therefore escalates on a bill the tenant has only seen in-app, and tier 3 **suspends** them at 60 days. The 7-day reminder also still sends nothing — it logs a warning saying so.

**And it exposed a further defect.** `due_date` was `Carbon::now()->addDays(15)` against a `$table->date()` column. MySQL truncates the time on insert, so it worked there by accident; SQLite does not, so it stored `2026-09-30 15:59:20`. The job compares against `Carbon::today()->subDays(7)`, which binds midnight, and `15:59:20 <= 00:00:00` is false — **every escalation fired a day late on SQLite and on time on MySQL**. A whole-day difference in when a customer is reminded, marked past due and suspended, present in tests and absent in production, in a codebase whose target is MySQL and whose suite is SQLite. Now normalised with `->startOfDay()` so both agree.

**Two smaller defects in the same tier, both fixed:**

- The 7-day tier logged `'Invoice 7-day overdue reminder sent'` **while sending nothing** — the comment beside it said so ("in production we'd have a dedicated OverdueInvoiceNotification"). That is the fabricated-success pattern this project has already been bitten by once: `AdminTenantController::backup()` told admins *"Backup job queued. You will be notified when the export is ready"* without queuing anything, which is why `BackupTenantJob` exists and says so in its header. The log now states plainly that no reminder was sent, at `warning` rather than `info`, because an invoice has gone unpaid for a week and nobody has been told.
- The admin lookup beneath it used `$invoice->tenant?->users()`. The job carries no HTTP tenant context, so `BelongsToTenant` resolved to `whereRaw('0 = 1')` and it found nobody, every time — the log could never have fired at all. Now scoped explicitly by `tenant_id`.

**A third, found by reading back the diff of the fix above rather than by a failing test.** The invoice status update sat *inside* the `tenant->status !== SUSPENDED` guard, so an invoice belonging to an already-suspended tenant kept `sent` for ever — re-selected on every nightly run and permanently mislabelled as merely sent while 60+ days overdue. Not a money error; a data-truth error, in a job whose only purpose is recording how far a non-payment has escalated. Lifted out of the guard, with an idempotency test so repeated nightly runs reach a stable state.

**Owner decision required.** See §16.

---

### 15c. Plan-change proration was unclamped — **found and fixed 2026-09-15**

Second defect found by writing the billing tests §12 flagged as missing, in the same file as §15b.

`BillingService::changePlan()` scales both plans by `daysRemaining / totalDays` and never bounded the result. Two money errors follow, both measured:

| Scenario | Reported | Correct |
|---|---|---|
| Upgrade on an **expired** period | **−126,667** — a *credit* of 1,266.67 ETB | 0 |
| Upgrade with a **future** period start | **406,667** — 4,066.67 ETB | ≤ 200,000 |

The first inverts an upgrade into a refund. Carbon 3 returns **signed** floats from `diffInDays`, so a `current_period_end` in the past makes `daysRemaining` negative. An `ACTIVE` subscription past its period end is reachable whenever renewal has not run — on shared hosting, whenever the scheduler stopped, which is precisely what `ethr:queue:check` now watches for. The two defects compound.

The second charges **more than the entire difference between the two plans**.

Fixed by clamping the factor to `[0, 1]`. Six tests; the two above were proven to fail first.

---

### 15b. Monthly invoicing had no idempotency guard — **found and fixed 2026-09-15**

Not a Phase 0 finding. It surfaced while writing the billing tests §12 flagged as missing, which is the argument for writing them.

`BillingService::generateMonthlyInvoice()` created an `Invoice` unconditionally, and `GenerateMonthlyInvoicesJob` called it for every active subscription without checking. **Any second execution billed every active tenant again.**

Reachable two ways, both real:

1. **The queue.** Until the same day, this job declared no `$timeout`, inheriting the worker's 60s default against a `retry_after` of 90s (§7a). A run over 90 seconds — plausible, it walks every subscription — was re-reserved and executed twice while the first was still going. Both halves were fixed on 2026-09-15; this is the half that survives the queue being configured correctly.
2. **The documented recovery.** The job's own `failed()` handler tells operators to *"re-run manually if needed"*. Without a guard, that advice double-bills everyone invoiced before the failure.

Fixed by keying on the calendar month, since no billing-period column exists and the schedule is `monthlyOn(1)`. Honest about its limit: a run starting at 23:59 on the last day and retrying after midnight would still produce two. A `period` column on `invoices` is the fuller fix and a schema change — **still open**.

Five tests, and the first two were **proven to fail before the fix** ("a second run in the same month created a duplicate invoice", 2 instead of 1). One deliberately guards the opposite failure: that the guard must not be so broad it stops billing altogether, which would be worse and silent.

---

### 15a. Frontend dependency advisories — amended 2026-09-15, **closed 2026-09-16**

> **The production half of this gate is now green.** `npm audit --omit=dev` reports **0 vulnerabilities**, and `scripts/gates.sh security` passes both halves for the first time.
>
> The two criticals went on 2026-09-15 with the `next` 16.2.12 → 16.3.5 upgrade (`ae52e08`). The remaining three — `browserslist`, `fast-uri` and `baseline-browser-mapping` — went on 2026-09-16 via `npm audit fix`, which moved five transitive packages by patch or minor and nothing else:
>
> | Package | From | To |
> |---|---|---|
> | `baseline-browser-mapping` | 2.10.40 | 2.11.24 |
> | `browserslist` | 4.28.4 | 4.29.0 |
> | `caniuse-lite` | 1.0.30001799 | 1.0.30001810 |
> | `electron-to-chromium` | 1.5.380 | 1.5.430 |
> | `fast-uri` | 3.1.5 | 3.1.8 |
>
> All three arrived transitively through `@sentry/nextjs`'s webpack and babel chain, so they are **build-time** tools rather than code that reaches a browser. That lowers the exposure; it does not change that the fix was in range and free.
>
> The lockfile change is 26 insertions and 26 deletions — pure version swaps, no package added or removed. Verified with `npm ci` (which also proves the lockfile installs cleanly, as CI does) followed by all five frontend gates.
>
> The text below is the state before that, kept because point 2 is a standing lesson about revisit conditions.

`scripts/gates.sh security` was added in Phase 2 and was **red on first run**.

**Production dependencies: 5 advisories (1 critical, 3 high, 1 moderate)** — these ship to users:

| Package | Severity | Advisory |
|---|---|---|
| `next` 16.2.12 | **CRITICAL** | [GHSA-p293-qw3h-jr36](https://github.com/advisories/GHSA-p293-qw3h-jr36) — unauthenticated RCE on Windows-hosted servers |
| `next` 16.2.12 | **CRITICAL** | [GHSA-2xp9-vwfh-vxw4](https://github.com/advisories/GHSA-2xp9-vwfh-vxw4) — unauthenticated RCE in the Image Optimization API via AVIF |
| `sharp` | high | libheif vulnerabilities, reached transitively through `next` |
| `browserslist` | high | unbounded memory growth; prototype write via untrusted stats |
| `fast-uri` | high | SSRF and host confusion |

A further 22 advisories are in dev-only tooling (`@lhci/cli`, `vitest`, `puppeteer`, `@redocly/openapi-core`). Real, but they do not ship, which is why the gate separates them — 27 reported together buries the 5 that reach users.

**Three things make this more actionable than it looks:**

1. **The fix is in range.** Affected versions end at `16.3.2`; `16.3.3` is fixed and `16.3.5` is current. `package.json` declares `^16.2.9`, so this is `npm update`, not a major upgrade.
2. **`docs/security-audit.md`'s plan would not have worked.** It records "no clean in-range fix … revisit on Next 16.3.0 stable". The affected range now extends past 16.3.0, so that revisit would have found the problem unfixed.
3. **Exposure is narrower than the headline** — but not zero, and not by design. The Windows RCE needs a Windows-hosted Next server; the production target is Linux, though development is Windows. The AVIF RCE needs the Image Optimization endpoint, and §11 records **zero `next/image` usages** — but `/_next/image` exists whenever the Next server runs, whatever the application calls.

### Resolved 2026-09-15 — `ae52e08`

`next` 16.2.12 → **16.3.5**, `sharp` override `^0.35.3` → **`^0.35.4`**.

| | Before | After |
|---|---|---|
| Critical | 2 | **0** |
| High | 3 | 2 |
| Moderate | 1 | 1 |

Verified against a pre-upgrade baseline captured deliberately first, so a failure would have been attributable rather than ambiguous:

| Check | Before | After |
|---|---|---|
| Vitest | 70 files / 435 tests | **70 / 435, identical** |
| i18n · Prettier · ESLint · tsc | pass | **pass** |
| `next build` | — | **exit 0** |

**Still open:** `fast-uri` (high, SSRF) and `browserslist` (high), both transitive with no direct override path. Reported rather than forced.

**Two things the upgrade surfaced:**

- **`middleware` is deprecated in Next 16.3**, in favour of `proxy`; the build now reports `ƒ Proxy (Middleware)`. Low impact here — §11 records `src/src/middleware.ts` as already inert in production and self-declaring nginx as the authoritative control, and under static export it would be deleted rather than migrated. Do not spend a codemod on it before G0-G answers whether the frontend keeps a Node server at all.
- **Nearly every route printed `○ (Static) prerendered as static content`.** That corroborates §11's finding that this is substantively a client-rendered SPA, and makes static export look more tractable than a count of 78 pages suggests. It does not resolve the actual constraint, which remains the relative `baseURL` at `src/src/api/client.ts:14` and its dependence on `rewrites()`.

**Backend is clean:** `composer audit` passes.

---

## 16. Decisions required from the owner

1. **P0-1 remediation timing** — fix the import scope leak in Phase 0.5 (security hygiene) or defer to the tenant-isolation phase? One line plus a regression test. Recommendation: Phase 0.5, since §10 classes it as a security finding.
2. **The 19 unbacked commits** — the owner elected to leave them. Re-flagged only because §15.8 rates it Medium and it is the cheapest risk on the list to retire.
3. **Master plan §5 identity block** — confirm it should be corrected to `F:\et` / `main` / `syntax-ict/Ethr.et.git` in Phase 1.
4. **Docker availability** — the API-contract gate still needs a migrated database. Native PHP covers the rest (§12), so this is narrower than first recorded.
5. ~~Upgrade `next`~~ — **done** (`ae52e08`), verified, both criticals cleared.
6. ~~Merge `docs/phase-0-baseline` into `main`~~ — done (`2b47bdf`).
7. **Does a generated invoice count as `sent`?** (§15d, risk 18.) Nothing transitions `draft` → `sent`, so no invoice ever enters dunning and no non-paying tenant is ever suspended. Either `generateMonthlyInvoice()` should create them as `sent`, or there is a send step that was never built. This is a billing-process decision and is the last thing blocking the dunning chain from working at all.
8. **Should deleting an employee deactivate their login?** (§15e.) `EmployeeController::destroy()` soft-deletes the employee and leaves the linked `User` active — no observer, no model hook, nothing in between. An offboarded employee keeps their account and can still log in, **by email as much as by employee number**, so this is not a tenancy or identifier-resolution bug and was deliberately not patched alongside §15e. It is an offboarding-policy decision with a real argument on each side: deleting a record that was created in error should probably not lock someone out, and a user may hold an account without being staff. Recommendation: deactivate, with an explicit reactivation path, since an HCM product that leaves ex-employees able to sign in is the more surprising default.
9. ~~**Should `GET /attendance/{attendanceRecord}` be org-scoped?**~~ **ANSWERED and FIXED 2026-09-23 — §12j.** Yes, and so should `GET /employees/{employee}/attendance/timeline`, which had the same missing check and a far easier identifier to obtain. Both now route through a policy that pairs the ability with `canAccessEmployee()`. **This entry as first written claimed the record id was "a sequential integer" — it is a ULID, and the correction is §12j.** The gap was real and the stated route in was wrong.

10. ~~**Should the reporting tree respect `orgScope()`?**~~ **ANSWERED 2026-09-24 — owner decision: leave it tenant-wide.** (§12j.) `EmployeeController::reportingTree()` returns every employee in the tenant with `directReportsRecursive`, gated on `employee.viewAny` (supervisor and above) and applying no `scopeAccessibleEmployees()` — its sibling `index()` applies one. That asymmetry is now **intended and recorded**, not a gap awaiting a fix. It was the identifier source in the §12j chain: a supervisor read it to obtain the `public_id` of anyone in the tenant. With both attendance reads scoped (§12j), what it discloses is a name and a reporting line, which is what an org chart is **for**. **The standing rule this establishes: never authorise an endpoint on the secrecy of an employee `public_id`.** The tree hands those out to every supervisor by design, so any endpoint treating one as a secret is already wrong. If a tenant ever needs a scoped chart, that is a feature request with a permission of its own — not a patch to this method, and not a reason to revisit this decision.

---

## 17. What was NOT done in this phase

No application code changed. No architecture decisions taken. No dependencies added or removed. No documentation corrected — the drift in §12b is *recorded*, not fixed. The pending `deployment/ → docs/deployment/` move was left exactly as found. No remote git operation of any kind. No hosting capability asserted as fact.

---

## 18. Public-site baseline — **measured 2026-09-17**

§13e recorded that no performance baseline existed. Two now do, measured the
same day from opposite ends of the stack and neither a substitute for the other:
**§13e covers the backend** (API response times, Pest, SQLite), and **this
section covers the public site** — a production build served by `next start`,
measured by `./scripts/gates.sh lighthouse`, three runs per URL, medians below.

| route | perf | a11y | best-pr. | SEO | FCP | LCP | TBT |
|---|---|---|---|---|---|---|---|
| `/am` | 99 | 100 | 96 | 100 | 298 ms | 881 ms | 5 ms |
| `/en` | 99 | 100 | 96 | 100 | 340 ms | 890 ms | 0 ms |
| `/en/contact` | 100 | 100 | 96 | 100 | 293 ms | 790 ms | 0 ms |
| `/en/features` | 99 | 100 | 96 | 100 | 339 ms | 875 ms | 1 ms |
| `/en/pricing` | 99 | 100 | 96 | 100 | 337 ms | 881 ms | 2 ms |
| `/login` | 99 | 100 | 100 | 63 | 301 ms | 881 ms | 0 ms |
| `/register` | 99 | 100 | 100 | 63 | 294 ms | 874 ms | 0 ms |

**Read the `preset` before reading the scores.** `.lighthouserc.cjs` uses
`preset: "desktop"` — no CPU throttling worth the name and a fast simulated
network. These numbers say the pages are well built; they say **nothing** about
a mid-range Android on an Ethiopian mobile network, which is the audience. Phase
8 is about the 427 KB below, and a desktop 99 is not evidence against it.

**SEO 63 on `/login` and `/register` is correct and deliberate.** The single
failing audit is `is-crawlable`: `app/robots.ts` disallows both. The config
asserted SEO ≥ 0.9 on them as an *error* until 2026-09-17, which was a target the
site's own robots.txt guaranteed could never be met; the assertion is now scoped
away from those two URLs and they are still measured for everything else.

### First Load JS

| | gzipped | raw |
|---|---|---|
| Landing page, all client chunks | **427 KB** | 1,415 KB |
| The same with `instrumentation-client.ts` stubbed out | 340 KB | 1,131 KB |
| → Sentry's share | **87 KB** | 284 KB |
| Dashboard, for comparison | 470 KB | 1,562 KB |

Measured by summing the gzipped size of every `/_next/static/chunks/*.js` the
built `.next/server/app/en.html` references. Sentry's figure is a difference of
two builds, not an estimate. Its docblock argues deliberately for the static
import — read it before changing anything there.

#### Re-measured 2026-10-03 — what the 427 KB is made of, and one correction

Same method (reproduced: **426.0 KB** across 21 chunks on `/en` before any
change), with each chunk attributed by its contents:

| Chunk | gzipped | What it is |
|---|---|---|
| React, the Next runtime, Sentry | 146 + 42 + 18 KB | framework; Sentry's 87 KB is inside the first and the third |
| **core-js polyfills** | **38.7 KB** | loaded with `<script noModule>` — **a modern browser never downloads it** |
| **`am.json`** | **56.6 KB** | the whole Amharic dictionary (≈41,000 Ethiopic characters), on the *English* landing page too |
| **axios** | **18 KB** | the authenticated app's HTTP client, there for one public GET |
| Radix, TanStack Query, sonner, small modules | ≈100 KB | shared UI and providers |

**The correction:** the sum counts the `noModule` polyfill chunk, so **427 KB
overstates what a current browser downloads by about 39 KB** — the figure a
visitor's browser actually fetches was ≈387 KB. The table above is left as
measured; read it as "every chunk referenced", not "every chunk loaded".

**Phase 8, slice 1 — axios off the public site (2026-10-03).** `useSiteContent()`
and `usePlans()` (moved to `features/billing/plans.ts`) read their public GETs
with `fetch`; the contact form loads the shared client when it is sent, keeping
axios's `X-XSRF-TOKEN` handling for the CSRF-checked POST; `lib/errors.ts`
recognises an axios error structurally instead of importing axios. Every
public page now references **no axios chunk**:

| Page | before | after |
|---|---|---|
| `/en`, `/am` | 426.0 KB | **407.3 KB** |
| `/en/pricing` | 424.2 KB | **404.4 KB** |
| `/en/contact` | — | 405.2 KB |

Next: the 56.6 KB `am.json` (slice 2), which needs its own design — see
`PLATFORM_MANAGED_CONTENT_PLAN.md` §5, Phase 8.

Per-locale page weight, which the dictionary projection decides:
`/en/pricing` is 14.0 KB gzipped of HTML against `/am/pricing`'s 7.4 KB, because
the `[locale]` layout ships a 7.5 KB projection of `en.json` and `am.json` is
already eager.

#### Phase 8, slice 2 — the Amharic dictionary off the public site (2026-10-04)

**The paragraph above no longer holds: `am.json` is not eager any more.** It was
a 56.6 KB gzipped chunk on every public page, English ones included, because
`translations.ts` imported it and every page imports `translations.ts`. Now:

- the app shells — `(auth)`, `(dashboard)`, `kiosk`, `offline` — register the
  whole file through `lib/i18n/amharic-dictionary.tsx`, at module evaluation,
  before anything below them renders;
- the public `[locale]` pages register an Amharic **projection**, as English
  already had, carried in the page's HTML;
- `(root)` (the redirectors, including `/`) carries neither, and its metadata
  reads `serverTranslate`, so `/` keeps its Amharic `<title>`.

Measured from a production build against `main` (slice 1 not applied):

| Page | JS before | JS after | HTML after (gzip) |
|---|---|---|---|
| `/en`, `/am` | 426.0 KB | **371.0 KB** | 17.2 KB / 19.5 KB |
| `/en/pricing`, `/am/pricing` | 424.2 KB | **369.0 KB** | 13.7 KB / 16.1 KB |
| `/dashboard` | — | 471.9 KB, still carrying the `am.json` chunk | — |

`/am`'s HTML grows by the projection, about 8.7 KB, against 55 KB of JS it no
longer downloads. With slice 1 (axios) on top, the landing page is ≈352 KB.

**What made it safe, and is now enforced.** A projection works only if it holds
every string a public page asks for. `i18n-check.js` used to let a public key
outside `PUBLIC_KEY_PREFIXES` through when it carried an English fallback —
sound while Amharic was eager, a hydration mismatch once it is not (server
renders Amharic, the browser's first render English). The five keys that used
that exemption, all in `product-flow.tsx`, were re-keyed under
`marketing.product_flow.*` with their reviewed Amharic carried over unchanged,
and the exemption is gone. `registerLocale` now merges instead of replacing, so
a projection can never shrink the full dictionary within a session.
`amharic-projection.test.ts` pins both, and that `translations.ts` imports no
dictionary statically. Browser-checked: `/am` renders Amharic with no hydration
warning and no `am.json` request; `/en` the same in English; `/login` and
`/dashboard` render fully in Amharic.

#### Mobile baseline — measured 2026-10-04, on `main` after both slices

The first mobile numbers this project has. Production build of `1d2049d`
(`next start`, `NEXT_PUBLIC_API_URL` pointed at a local API — the default build
reads `.env.production` and proxies `/api/*` to the live `https://ethr.et`),
landing page **352.3 KB** of JS referenced (≈314 KB a current browser
fetches). Same seven URLs, three runs each, medians, no preset — Lighthouse's
mobile default:

| route | perf | a11y | bp | SEO | FCP | LCP | TBT | CLS |
|---|---|---|---|---|---|---|---|---|
| `/en` | 73 | 100 | 100 | 100 | 1.2 s | 4.6 s | 434 ms | 0 |
| `/am` | 68 | 96 | 100 | 100 | 1.6 s | 4.7 s | 568 ms | 0 |
| `/en/pricing` | 77 | 100 | 100 | 100 | 1.2 s | 4.5 s | 317 ms | 0 |
| `/en/features` | 77 | 100 | 100 | 100 | 1.2 s | 4.5 s | 326 ms | 0 |
| `/en/contact` | 79 | 100 | 100 | 100 | 1.1 s | 4.3 s | 282 ms | 0 |
| `/login` | 75 | 100 | 100 | 63 | 1.1 s | 4.8 s | 338 ms | 0 |
| `/register` | 75 | 100 | 100 | 63 | 1.1 s | 5.0 s | 311 ms | 0 |

**Against `docs/CLAUDE.md` → Performance Targets, mobile fails two:**
Performance > 80 (every page is 68–79) and LCP < 2.5 s. Accessibility, best
practices and SEO hold; SEO 63 on the auth screens is `robots.ts`, as above.

**Read the LCP column with care — on a local server it overstates.** The LCP
element on `/en` is the hero `<h1>`: plain text, server-rendered, no animation.
Its 4.6 s is *render delay* (TTFB 464 ms, load 0, render 4,141 ms). Unthrottled,
the page paints at 1.18 s — **after** `load` (DCL 94 ms, load 450 ms): from
localhost every async chunk arrives at once, so the browser hydrates before its
first paint, and the simulated (lantern) projection then charges the throttled
bundle to that paint. With throttling *applied* instead
(`LHCI_THROTTLING=devtools`), the browser paints the HTML before the scripts
land, and the headline is the first paint:

| route | perf | FCP = LCP | TBT |
|---|---|---|---|
| `/en` (×3) | 73 / 73 / 75 | 2.6 / 2.3 / 2.5 s | 846 / 1,032 / 807 ms |
| `/am` (×3) | 67 / 62 / 62 | 2.3 / 3.3 / 3.3 s | 2,284 / 1,145 / 1,299 ms |

So **LCP is roughly at target on `/en` and over it on `/am`, and the binding
constraint is Total Blocking Time** — 0.8–2.3 s against a 300 ms target, and
30% of the Performance score.

**Where the main thread goes** (simulated `/en`, CPU slowdown applied): script
evaluation 884 ms, **style & layout 724 ms**, other 442 ms, parse/compile 180
ms. DOM is 377 elements and CSS 21 KB with no unused rules — the page itself is
not heavy. Two places carry it:

1. **The React DOM + Sentry chunk** (483 KB raw): 670–740 ms of script and the
   longest tasks. Sentry's own docblock names the lever it accepts —
   `tracesSampleRate` and the integrations — rather than deferring the import.
2. **Amharic layout**: `/am` spends **1,673 ms** in style & layout against
   `/en`'s 724 ms, on an identical DOM and stylesheet. ~~The difference is shaping
   Ethiopic text in Noto Sans Ethiopic.~~ **Corrected the same day: Noto Sans
   Ethiopic was never in use** — see *The fonts were never applied* below.

**The fonts were never applied — found 2026-10-04 profiling the line above.**
Every `FontFace` on `/am` reported `unloaded`, and the headline's computed
`font-family` was Tailwind's preflight system stack (`-apple-system,
BlinkMacSystemFont, "Segoe UI", …`), not `--font-sans`. Cause: `next/font`'s
variable classes sat on `<body>`, while `--font-sans` is a theme variable
declared on `:root` as `var(--font-inter), var(--font-noto-ethiopic), …`. A
custom property resolves its `var()` references where it is declared, so at
`:root` both were undefined, the whole of `--font-sans` was invalid, and
`.font-sans` fell back to inheritance. **Inter was preloaded on every page and
used on none; the 193 KB Ethiopic subset was never requested; Amharic rendered
in whatever system face had Ethiopic glyphs** — tofu where none does, the
outcome `root-shell.tsx` says the face exists to prevent. The variables now sit
on `<html>`; `e2e/marketing.spec.ts` asserts the computed stack and a loaded
Ethiopic face, which only a real browser can compute.

Performance with the faces applied could not be settled on this machine: back
to back with the same harness, both builds measured far slower than the
morning's baseline, and the differences were inside the noise (`/en` perf 64 →
55, TBT 4,510 → 3,308 ms; `/am` perf 51 → 54, TBT 9,440 → 8,110 ms, **LCP
4,376 → 3,398 ms**). `/am` now downloads the 193 KB subset, as designed; CLS
stays under 0.03. Shipped as the correctness fix it is. A phone-width sweep
(`scripts/browser/overflow.js`, 375 px) of 6 public and 9 signed-in screens
found nothing pushed off-screen or spilling with Inter in place of the system
face.

**What Sentry costs in production — measured 2026-10-04, and why it is not a
slice.** The baseline above ran with no DSN, so `Sentry.init` never ran. Three
more builds, applied throttling, `/en` medians of three runs (spread in
brackets; noisy, but the direction held):

| Build | TBT `/en` | Perf | TBT `/am` |
|---|---|---|---|
| No Sentry at all (`instrumentation-client.ts` stubbed) | 776 ms (534–1,129) | 76 | 881 ms |
| Sentry loaded, no DSN (the baseline above) | 846 ms (807–1,032) | 73 | 1,299 ms |
| **Sentry live** — DSN set, pointed at a dead local port | **1,186 ms** (1,072–1,317) | **69** | 1,381 ms |
| Live, tracing attached on `requestIdleCallback` | 1,198 ms (1,189–1,239) | 70 | 1,546 ms |

So in production Sentry costs **≈410 ms of blocking time and ≈7 Performance
points** on the landing page, and **almost none of it is downloading** (87 KB
loaded but not initialised: ≈70 ms). **Nor is it tracing**: deferring
`browserTracingIntegration` until idle moved nothing. The cost is the core
error-monitoring `init` — global handlers, and the breadcrumb instrumentation
of console, DOM events, `fetch`, XHR and history. The remaining levers are
trimming what Sentry captures, or initialising it after load, which its
docblock rejects because page-load errors would go unseen. **Both change what
production monitoring sees, so they are product decisions, not performance
work.** **Owner decision 2026-10-04: Sentry stays as it is for launch; revisit after launch.** The `excludeTracing` build flag would cut bytes, not this time.

**Reproduce:** start a production build, then
`LHCI_BASE_URL=<origin> LHCI_PRESET=mobile ./scripts/gates.sh lighthouse`
(add `LHCI_THROTTLING=devtools` for applied throttling). The assertions are
unchanged, so in mobile mode the gate **fails**, on Performance — which is the
measurement, not a fault in it. The default run stays desktop.

### Four defects this measurement found

None were visible from the source, and the first is the reason the rest were
found at all.

1. **The gate measured the wrong pages.** `.lighthouserc.cjs` still collected
   `/`, `/pricing`, `/features` and `/contact` — the unprefixed URLs, which are
   now redirectors rendering an empty div. Lighthouse has no stored locale, so it
   would have scored blank pages and reported them passing.
2. **`/favicon.ico` 404'd on every page load.** `baseMetadata` declared it and
   the file did not exist — `public/` had eight PNG icons and no `.ico`. A real
   ICO container (PNG payload, 96×96) is now committed. `best-practices` on
   `/login` and `/register` went 96 → 100 when it landed.
3. **Heading levels skipped.** `product-flow.tsx` used `h3` directly under the
   hero's `h1`; the footer used `h4` after an `h2`; the pricing plan cards used
   `h3` under the page `h1`. `accessibility` was 98 across the public site and is
   now 100.
4. **The language switcher's accessible name did not contain its visible text.**
   The button shows the current language's own name and announced only "Change
   language" — WCAG 2.5.3, and a voice-control user could not say what they could
   see.

### Three findings left open, deliberately — **all three closed 2026-09-28**

Two were closed by deciding them; the third turned out not to need a decision at all,
because it had already been fixed and the entry had outlived the defect.

- ~~**`--text-secondary` (#6c7b91) is 4.3:1 on white.** AA needs 4.5:1 for text
  below 18.66px bold / 24px, so *every* `text-sm text-muted-foreground` on a white
  surface is marginally under. Lighthouse flags it intermittently, which is what a
  4.3 against a 4.5 threshold looks like. Fixing it means darkening the token and
  repainting the whole product — a Phase 8 decision, not a landing-page one. One
  10px label in `product-flow.tsx` was moved to `text-foreground` because 10px is
  the worst case; nothing else was touched.~~
  **CLOSED 2026-09-28 — the finding was stale, not deferred.**

  `globals.css` declares `--text-secondary: #64748b`, which is **4.76:1** on
  `--surface-primary`. The `#6c7b91` recorded here has not been in the file for some
  time; the token had already been brought in line with the design system's own
  `#64748B` (`docs/CLAUDE.md` → Semantic Color Tokens). Every pair measures clear:

  | Pair (light) | Ratio | AA |
  |---|---|---|
  | `--text-secondary` on `--surface-primary` | 4.76:1 | pass |
  | `--text-secondary` on `--surface-secondary` | **4.55:1** | pass, barely |
  | `--text-primary` on `--surface-primary` | 17.85:1 | pass |
  | `--text-on-sidebar` on `--surface-sidebar` | 10.9:1 | pass |

  **The reason this became a test rather than a doc edit** is the second row. 4.55
  is six hundredths over the line: a barely-perceptible change to either token drops
  it under AA with nothing visible to review against, and Lighthouse reports that
  band intermittently — which is exactly what a reviewer learns to ignore.
  `src/src/test/design-token-contrast.test.ts` computes the ratios from
  `globals.css` on every run. A measurement written in prose goes stale silently;
  this entry is the proof of that, having outlived its own defect.

  The test reads tokens from a named block, because the file declares these names
  three times over (light, dark, high-contrast) and a file-wide regex would return
  whichever came first and silently test the wrong theme. It also asserts
  `contrast('#000','#fff') === 21` and that the old `#6c7b91` still computes to
  4.30, so the arithmetic itself is not taken on trust.
- ~~**`/icons/badge-72.png` does not exist**, and both `public/manifest.json` and
  `public/sw.js:110` reference it. Push-notification badges are therefore broken
  app-wide. Not touched: it is service-worker behaviour, not the public site.~~
  **CLOSED 2026-09-28 — and it was three icons, not one.**

  Writing the guard is what found the other two. `src/src/test/pwa-assets.test.ts`
  sweeps every `/icons/…` path either file references and asserts it exists; on its
  first run it reported **`checkin-96.png` and `calendar-96.png`** as well — the two
  PWA *shortcut* icons, for "Check In" and "My Attendance". Nothing had ever looked,
  and that is the argument for a sweep over a fix: a missing icon is not a type
  error, not a lint error, not a broken markdown link and not a failing request in
  any test. The browser asks for it on a device, in production, and renders the
  shortcut or notification without it — which reads as a design choice rather than
  a defect.

  All three are generated by `scripts/icons/generate-pwa-icons.php`, not drawn, so
  the assets have a source: a binary nobody can regenerate is one the next person
  has to trace by eye. `--check` re-renders and compares, so a gate can assert they
  still match.

  **The badge is the "E" glyph, not the app icon**, and the distinction is the
  whole defect rather than a nicety. Its manifest entry declares
  `"purpose": "monochrome"`, and Android renders a badge as an **alpha mask** —
  colour is discarded and every opaque pixel filled with a system accent. Pointing
  the entry at `icon-72.png`, whose artwork is a filled rounded square, would have
  satisfied "the file exists" and rendered as a solid blob with an E-shaped hole at
  ~24px. So the glyph is extracted from `icon-512.png` ("the pixels that are white
  and opaque") rather than re-drawn, which also means a redrawn brand mark carries
  through. The test pins that entry as *not* one of the `icon-NN.png` files, so the
  cheap wrong fix cannot pass it.

  Mutation-checked: deleting the badge from disk, and repointing the monochrome
  entry at the colour icon, each turn the guard red; restored byte-exact.
- ~~**Two manifests.** `public/manifest.json` is the one linked from every page;
  `app/manifest.ts` generates `/manifest.webmanifest`, which nothing references.
  Both serve 200. One of them is dead, and deciding which is a PWA question.~~
  **CLOSED 2026-09-28 — `app/manifest.ts` deleted.**

  The evidence settles which is live: `root-shell.tsx:73` sets
  `manifest: "/manifest.json"`, and the built HTML carries
  `<link rel="manifest" href="/manifest.json">`. Nothing anywhere references
  `/manifest.webmanifest`.

  **The dead one was not inert, which is what made it worth deleting rather than
  leaving.** In the App Router, Next auto-links a generated manifest when no
  explicit one is set — so removing that single line from `root-shell.tsx`, for any
  unrelated reason, would have silently promoted `app/manifest.ts`. And the two
  disagreed on things nobody would look for afterwards:

  | | `public/manifest.json` (live) | `app/manifest.ts` (deleted) |
  |---|---|---|
  | `theme_color` | `#0F4C75` — ETHR Primary | `#2563eb` — stock Tailwind blue |
  | `background_color` | `#ffffff` | `#0f172a` |
  | shortcuts | 2 | none |
  | monochrome badge | yes | none |

  A file that is dead until an unrelated edit makes it live, and then serves the
  wrong brand colour without the notification badge, is worse than no file.
  Deleting it also retires one of the three build-stopping blockers the static
  export hit (`docs/archive/migration/SHARED_HOSTING_AUDIT.md` §E, `GATE-0-RESULT.md` G0-A): the
  `force-static` directive that file needed is moot now there is no metadata route.
  Those entries are left as written — they record what the export attempt found.

  `pwa-assets.test.ts` now asserts `app/manifest.ts` does not exist and that
  `theme_color` is `#0F4C75`, so the second manifest cannot return quietly and the
  colour cannot drift back. Both mutation-checked.

### The 403s in the report are not a defect

Every run logs `403` for `/api/v1/site-content` and `/api/v1/plans`. No backend
was running — the pages are built to render with no network at all, which is
exactly what they did. `best-practices` sits at 96 on the marketing pages for
that reason alone; `/login` and `/register` make no such call and score 100.

### How to reproduce

```bash
cd src && npm run build
node .next/standalone/server.js      # or `npx next start -p 3000`
CHROME_PATH=/path/to/chrome LHCI_BASE_URL=http://localhost:3000 \
  ./scripts/gates.sh lighthouse
```

The gate refuses rather than skips when nothing is serving. A Lighthouse run that
silently measures nothing is worse than no run, because the report still renders
and still looks like evidence — which is precisely how defect 1 above survived.

---

## 19. Static export — **measured 2026-09-26**

Closes the *"does not work as written"* annotation on
[`../deployment/shared-hosting/DEPLOYMENT.md`](../deployment/shared-hosting/DEPLOYMENT.md)
§5 step 4, open since 2026-09-18 (`7aed9d2`) and promoted to the critical path on
2026-09-25 once the Node branch was correctly re-read as foreclosed by
`SHARED-HOSTING-CONTRACT.md` rule 2.

Measured against the pinned versions — **Next 16.3.5, React 19.2.7** — in an isolated
four-route probe served by an emulation of the BRANCH B rule set, then re-checked against
the real application's build. Everything below is an observation, not an inference.

### 19a. What step 4 actually got wrong — three things, not one

| # | The step said | Measured |
|---|---|---|
| 1 | Add `generateStaticParams` to the four dynamic routes | Rejected: all four are `"use client"`. **Confirmed** — a server-component wrapper is required, and one works |
| 2 | Return `[]` | Emits **no file** for the route, so every real id 404s. `[]` is a valid answer to *"which pages exist"* and the answer it gives is *none* |
| 3 | *(not mentioned)* | **The generic BRANCH B rewrite was also wrong, and it would have 404'd every page on the site** — see §19c |

The third was not in the annotation and is the one that would have cost the most, because
it fails on `/features` and `/pricing`, not only on entity routes — so it would have
presented as *"the static export does not work at all"* rather than as a routing bug.

### 19b. The sentinel, and the one finding that decides the design

Ids are tenant data — `char('public_id', 26)` ULIDs created after the build — so there is no
set of values to enumerate. The mechanism is therefore **one shell per route, built under a
sentinel id**, handed to every id by the web server, with the real id read back out of the
URL.

Which leaves the question of where the client gets the id from. Measured on a shell served
for a *different* id — `/employees/real-42` answered by `employees/__id__.html`:

| Source | Returns | Usable |
|---|---|---|
| The `params` prop the server resolved | `__id__` | **No** — it is the build's id |
| `useParams()` | `__id__` | **No** — params come from the prerendered payload, not from the URL |
| `usePathname()` | `/employees/real-42` | **Yes** |

`useParams()` returning the sentinel is the finding worth carrying: it is the API whose name
suggests it is the right one, and it silently reports the placeholder. A first version that
trusted it would have made every entity page fetch `/employees/__id__` and render *"not
found"* — a failure that looks like missing data rather than like a routing defect.

**Deriving the id during the first client render raises React hydration error #418**, because
the shell's HTML was rendered for the sentinel and a first render that already knows the real
id disagrees with it. `src/src/lib/hooks/useRouteId.ts` uses `useSyncExternalStore` with a
`getServerSnapshot` for exactly this: it hydrates against the sentinel, then re-renders with
the real id, and no mismatch is possible. Measured — the error appears with the naive version
and is absent with this one.

### 19c. How the exporter names files

| Route | File emitted |
|---|---|
| `/` | `out/index.html` |
| `/features` | `out/features.html` |
| `/employees/[id]` | `out/employees/__id__.html` plus `out/employees/__id__.txt` |

**Not `out/features/index.html`.** The `/index.html` form is what `trailingSlash: true`
produces, and `next.config.ts` does not set it. The BRANCH B rule that shipped tested
`%{REQUEST_FILENAME}/index.html` and rewrote to `$1/index.html`, which matches nothing this
exporter writes. Rewritten in
[`../deployment/shared-hosting/.htaccess`](../deployment/shared-hosting/.htaccess).

### 19d. Verified over HTTP, in a browser

Against the emulated rule set, with `employees` and the nested `admin/tenants` both present:

| Case | Result |
|---|---|
| Deep link to an entity route | 200, real id resolved |
| Deep link to a **nested** entity route (`/admin/tenants/<id>`) | 200, real id resolved |
| Client-side `Link` navigation to an entity route | real id resolved |
| Browser back, then forward | real id resolved |
| A route with no file behind it | 404 |
| Hydration and page errors | **none** |

### 19e. One cost, measured and deliberately not worked around

A client-side navigation to an entity route also prefetches the page's segment-cache file
under `/employees/<id>/`, and **that 404s**: Next asks for it with dots where the exporter
wrote it with slashes. Navigation is unaffected — Next falls back to the full RSC payload,
which the `.txt` rule serves.

The cost is one failed request per navigation. Closing it would mean hardcoding a
Next-internal filename per route in `.htaccess`, which breaks silently on the next Next
upgrade; the 404 is the cheaper failure because it is visible. **Do not close it by pointing
the 404 fallback at an entity shell** — that turns every genuine 404 into a page that looks
like it loaded.

### 19f. What this does *not* change

`output` is still `"standalone"`. Nothing here flips the branch — steps 1–3 of §5's fallback
(the `output` switch, deleting `middleware.ts`, the `(auth)/layout.tsx` `headers()` read)
remain undone, and `middleware.ts` is still what enforces the `/admin` host boundary.

> **True of this pass, and superseded by §20 later the same day.** Steps 1–3 were then done:
> `output` follows `ETHR_TARGET` with `standalone` as the default, `middleware.ts` was kept
> rather than deleted, and the `/admin` boundary moved to `.htaccess` at the routing layer.
> Read §20 before acting on this paragraph.

The refactor is correct under **both** modes, which is why it can land before that decision.
Verified against the real application on `standalone`:

- `next build` exits 0 and prerenders `/employees/__id__`, `/payroll/__id__`,
  `/devices/__id__` and `/admin/tenants/__id__` as SSG.
- `next start` serves an **arbitrary** ULID at each of those routes with **200**, and the
  SSR'd HTML carries the **real** id — `dynamicParams` defaults to `true`, so an id outside
  `generateStaticParams` is still server-rendered on demand and `useRouteId` returns the
  param untouched. **No regression to the deployment that exists today.**
- 86 Vitest files / 591 tests pass, `tsc --noEmit` clean, ESLint 0 errors,
  `prettier --check src/` clean.

### 19g. What is still a decision, not a measurement

The sentinel serves an entity route to anyone who requests one, and the **authorisation**
boundary is unchanged — `AuthGuard` and the API's tenant scope both still apply, and the
shell carries no tenant data: it is the loading skeleton, verified in the emitted HTML.
What changes is that a wrong id now reaches the client shell and fails at the API instead of
failing at the web server. That is the same behaviour `standalone` already has.

**Still open, and outside this pass:** `middleware.ts`'s `/admin` host rule has no
replacement under a static export other than the commented BRANCH B block, which has never
been run. That is tracked as its own MEDIUM risk in
[`../migration/AUTHORITATIVE-BRONZE-MIGRATION-PLAN.md`](../migration/AUTHORITATIVE-BRONZE-MIGRATION-PLAN.md)
§7 and is not closed here.

### 19h. How to reproduce

```bash
cd src && npx next build            # the four [id] routes should prerender as SSG
npx next start -p 3000
curl -o /dev/null -w '%{http_code}\n' localhost:3000/employees/01J8ZQ9K0000000000000000AA
node node_modules/vitest/vitest.mjs run src/test/static-export-route-id.test.tsx
```

The export-mode half cannot be reproduced from this repository yet, because `output: "export"`
also requires steps 1–3. It was measured in a standalone probe built on the same pinned
versions; the rule set it verified is the one now in
[`../deployment/shared-hosting/.htaccess`](../deployment/shared-hosting/.htaccess), and the
id-resolution half is pinned by `src/src/test/static-export-route-id.test.tsx`.

### 19i. Verification pass — **2026-09-26, and it found a defect in §19's own work**

§19 was written from the measurements above and then verified against the shipped files. The
verification is recorded separately from the implementation because **it did not agree with
it**, and the disagreement is the useful part.

**Two regex escapes were lost writing the rules into `.htaccess`.** The rules that shipped
read `(__next..*)` and `[^/]+.txt$` where the measured ones were `(__next\..*)` and
`[^/]+\.txt$`. An unescaped `.` matches any character, so `/employees/<ULID>Xtxt` would have
been rewritten to the RSC payload instead of the document. Fixed, and the fix is the reason
for the check below.

**How it was caught, and what that does not buy.** The rules were not retyped into a
checker — the checker parsed the `RewriteCond`/`RewriteRule` lines **out of the shipped
`.htaccess`** and replayed them, with `-f` and `-d` modelled, against the exact `out/`
listing a real export produced. **12 of 12 cases route as measured**, including the two
negative cases the lost escapes had made wrong.

> **That checker is not in the repository and is not a gate.** It was a one-off script, so
> what is recorded here is a *measurement*, not a control: nothing stops the same escape
> being lost again, and `gates.sh` does not read `.htaccess` at all. Wiring it in is a
> reasonable follow-up and is deliberately not done here — it would be a new gate, which is
> outside closing this blocker. **Until then, treat the rules as verified-once rather than
> pinned**, and re-run the replay by hand if they are edited.

> **The first version of that checker was itself wrong**, and reported `/` as a 404. It
> ignored the `!-f` / `!-d` conditions. `REQUEST_FILENAME` for `/` is the document root — a
> **directory** — so the fallback's `!-d` fails, the rule does not fire, and `mod_dir` serves
> `DirectoryIndex index.html`. Three layers of "measured" in a row each had a defect the next
> one found; none of them were in the application code.

**The `.html` naming is now confirmed from the real application, not only from the probe.**
`next build` writes `.next/server/app/am/features.html`, `admin/tenants.html`, `admin.html` —
flat, every one. The **only** `index.html` in the whole tree is the root. So the rewrite that
shipped (`$1/index.html`) would have matched the apex and nothing else, which is §19c's claim
evidenced against ETHR itself rather than a four-route probe.

**All four shells exist in the real build**, each with `.html`, `.rsc`, `.meta` and
`.segments`, and `prerender-manifest.json` lists all four under `routes` with the four
`[id]` routes under `dynamicRoutes` — which is what makes an unlisted id server-render
rather than 404.

**The shells carry no tenant data.** Stripped of markup, all four render the same thing: the
product name and `በመጫን ላይ...` — the loading state. The sentinel does not appear in visible
text.

**Authorization and tenant isolation were re-checked rather than assumed:**

| Check | Result |
|---|---|
| Files changed under `api/` | **0** — the tenant scope, the policies and route-model binding are untouched |
| `useParams()` called anywhere in the frontend | **Never** — it appears only in explanatory comments |
| `usePathname()` read for an id | Only in `src/src/lib/hooks/useRouteId.ts` |
| Authorization lines added/removed/changed in the diff | **None** — no `AuthGuard`, `RoleGate` or `minRole` line appears in it |
| The gate in front of these routes | `(dashboard)/layout.tsx` → `DashboardShell` → `AuthGuard`, unchanged; the new `page.tsx` files are its children |
| Where a foreign id fails | `EmployeeController::show(Employee $employee)` — route-model binding resolves through `BelongsToTenant`'s global scope, so another tenant's `public_id` 404s **before** `authorize('view', …)` runs |

The routing change cannot weaken any of that, because routing never decides what data comes
back — it decides which shell is served, and the shell is a skeleton.

**A regression test was added for the one property nothing covered.** The existing tests
exercise the resolved *value*; none exercised *when* it resolves, which is the half that
raises hydration error #418. `useRouteId under a real hydration` renders the shell with
`renderToString` on the sentinel path, hydrates it on a real id, and asserts the exported
HTML is the loading state, that the real id appears after hydration, and that nothing
matching `/hydrat|did not match|418/` reached `console.error`.

**It was mutation-checked, because a test that cannot fail is not evidence.** Replacing the
hook's body with the naive `return routeIdFromPathname(pathname)` — the version that looks
like a simplification — **fails it**. The hook was restored and the suite re-run.

### 19j. Unknown 3b — **CLOSED**

**Cause.** `output: "export"` builds one HTML file per value `generateStaticParams()` returns.
ETHR's ids are ULIDs created after the build, so there is nothing to enumerate; `[]` emitted
no file and 404'd every id, and the four routes were `"use client"`, which Next refuses
`generateStaticParams` on. Separately, the rewrite meant to serve the result targeted
`$1/index.html`, which this exporter never writes.

**Solution.** One server-component `page.tsx` per route returning a single **sentinel** id;
the existing screen moved beside it as a client component; `useRouteId` reading the real id
from `usePathname()` after hydration — never from `useParams()`, which on such a shell
returns the sentinel; and a BRANCH B rule set rewritten to the artifacts the exporter
actually produces.

**Scope.** `next.config.ts` is untouched and `output` is still `"standalone"`. Steps 1–3 of
`shared-hosting/DEPLOYMENT.md` §5 — the `output` switch, `middleware.ts`, the
`(auth)/layout.tsx` `headers()` read — are unchanged and remain the branch decision.

> **That was the scope of *this* pass. §20, later the same day, did steps 1–3** —
> `next.config.ts` is no longer untouched. `standalone` remains the default, so nothing
> about 3b's conclusions changes; the sentence above is a record, not the current state.

---

## 20. The rest of the frontend conversion — **measured 2026-09-26**

§19 closed unknown 3b, the entity-route half. This is the other three items
[`../deployment/shared-hosting/DEPLOYMENT.md`](../deployment/shared-hosting/DEPLOYMENT.md)
§5 names — the `output` switch, `middleware.ts`, and the `(auth)/layout.tsx` `headers()` read
— plus the `/admin` boundary that had no tested replacement.

**Everything below is `LOCAL VERIFIED`.** A real `output: "export"` build, served by an
emulator that reads its rewrite rules *and* its response headers out of the shipped
`.htaccess`, driven in a real browser. **Nothing here is `HOST VERIFIED`** — no request has
been made to the Ethio Telecom account in this pass, and the two findings below that matter
most both depend on Apache behaving as modelled, which is M1's job to confirm.

### 20a. Three defects found, none of them in the item being worked on

| Found in | Defect | Consequence if shipped |
|---|---|---|
| `.htaccess` rule order | The `/admin` host deny sat **after** the SPA fallback, which ends with `[L]` | **`/admin` on a tenant host returned 200, not 403** — measured. The replacement for middleware's boundary never fired |
| `.htaccess` CSP | `script-src 'self'` | **The application never hydrates.** 3 blocked inline scripts and React error #412 on every page, while the HTML still renders |
| `host-provider.tsx` | `useHost()`'s browser fallback was read during the first render | Hydration error #418 on every auth page under export — the exact error that file exists to remove |

None was in `output`, `middleware.ts` or the `headers()` read. The work the audit named was
comparatively mechanical; what it did not name was where the failures were.

### 20b. `output` — a switch, not a flip

`src/lib/build-target.ts` reads `ETHR_TARGET`; `next.config.ts` selects `export` for
`shared-hosting` and `standalone` otherwise.

**It is not flipped unconditionally, deliberately.** `VPS-DECOMMISSION.md` is `NOT TRIGGERED`
and `VPS_DEPLOYMENT.md` is the rollback path. `next build` under `export` emits **no
`server.js`**, which is precisely what `docker/frontend/Dockerfile` runs — so flipping it
would delete the rollback before there is anything to roll back *to*, against the migration
plan's own rule that nothing irreversible happens before a verified cutover. The switch also
makes the export build runnable in CI, which is what turns "verified once by hand" into
something a gate can check.

`headers` and `rewrites` are **deleted** from the config on the export target rather than
made to return nothing: Next warns while the key is merely present, whatever it returns, and
a build that always prints two warnings is a build whose warnings stop being read.

### 20c. `middleware.ts` — kept, because the measurement says it can be

**Next 16.3.5 builds a static export with `middleware.ts` present.** It does not reject it;
it says so and moves on: *"Statically exporting a Next.js application via `next export`
disables API routes and middleware."* §5 step 2's instruction to delete the file is therefore
**not required**, and deleting it would cost the VPS rollback path and local development a
working control for nothing.

| Responsibility | Required? | Can static hosting replace it? | Safe replacement | Evidence |
|---|---|---|---|---|
| **Locale negotiation** on the seven unprefixed public routes | No — it is an optimisation | n/a | `(root)/locale-redirect.tsx` does the same negotiation in the browser, with a `<noscript>` fallback | Its own docblock: *"middleware does not run under `output: "export"` … so correctness cannot depend on it."* Measured: `/` → `/en` in the browser on the real export |
| **`/admin` refused off the platform host** | **Yes** | **Yes, at the same layer** — this is routing, not authorization | `.htaccess` `RewriteCond %{HTTP_HOST} !^admin\.ethr\.et$` → `RewriteRule ^admin(/|$) - [F,L]` | Measured after reordering: tenant host **403**, apex **403**, admin host **200** |
| **Tenant routes on the platform host → `/admin`** | No — a convenience for stale bookmarks | Yes | Same block's `[L,R=302]` rule | Measured: `admin.ethr.et/dashboard` → **302** |
| **Authentication** | — | — | **Middleware never did this.** It reads no cookie and no token | Read in full; there is no auth logic in the file |
| **Headers** | — | — | Never did this either; `next.config.ts` did, and `.htaccess` does now | — |
| **Route filtering / API exclusions / static assets** | No | n/a | Its `matcher` excludes `api`, `_next/static`, `_next/image`, `favicon.ico`, `sw.js`, `manifest` — all of which Apache serves directly | — |

**One thing the export ships that is worth knowing:**
`out/_next/static/*/_clientMiddlewareManifest.js` contains `__MIDDLEWARE_MATCHERS` covering
almost every route. It is inert — measured: client-side navigation between static pages works
and every route renders — but it is a file describing a control that cannot run, and anyone
auditing the output will find it.

### 20d. `headers()` — narrowed, not replaced

`(auth)/layout.tsx` reads `headers().get("host")` so the login page knows which organisation
it is for on the first render. **That one line is why `/login`, its four sub-pages,
`/register` and `/impersonate/claim` are the only dynamic routes in the whole application** —
measured; every other route was already static.

Under export there is no request, and `next build` stops: *"Route /login with
`dynamic = "error"` couldn't be rendered statically because it used `headers()`"*. The read
is now skipped on that target only. All seven routes export as static HTML.

**§5 step 3 said to *replace* the read with a client-side `window.location.host`.** That
would have given the VPS rollback path the export target's first-paint flash for no benefit.
Keeping the read where there is a server to read from is strictly narrower and costs nothing.

**The client half was already wrong, and that is the find worth carrying.** `useHost()` fell
back to `typeof window !== "undefined" ? window.location.host : null`, with a comment
asserting the fallback *"is only reached after hydration, so it cannot reintroduce a
mismatch."* True while the provider supplies a host — the `fromServer !== null` line returns
first — and **false the moment it does not**, which is exactly the export case:
`typeof window !== "undefined"` is already true *during* hydration. It now goes through
`useHydrated()`, the same primitive `useRouteId` uses, extracted so the two cannot drift.

Cost on that target: one render with no host, so the login page shows its generic heading
before resolving. That is §5 step 3's accepted trade. **Nothing about authorization depends
on this value** — it decides which heading and whether to show the organisation field; the
API decides what data exists.

### 20e. `/admin` — where the boundary actually is

Traced end to end, because "the UI hides the route" is not security:

| Layer | Control | Under static export |
|---|---|---|
| Web server | `.htaccess` host rule → **403** | **Present.** Reordered so it fires; `LOCAL VERIFIED`, `[F,L]` itself is **M1** |
| Frontend routing | `middleware.ts` redirect | **Gone** — middleware does not run. Replaced by the row above |
| Frontend session | `AuthGuard` → `/login` | **Unchanged.** Measured on the real export: an unauthenticated request to `/employees/<ULID>` ends at `/login` |
| Frontend role | `RoleGate minRole="super_admin"` | **Unchanged**, on all five admin screens |
| **API context** | **`EnsurePlatformContext` → 404 whenever a tenant resolves** | **Unchanged.** Server-side, untouched by this migration |
| **API authorization** | **`Gate::authorize('admin.manage')` on every action** | **Unchanged** |
| **API step-up** | **`RequirePlatformMfa` on the route group** | **Unchanged** |

**The bottom three are the boundary.** The console's data lives behind `/api/v1/admin`, and
`EnsurePlatformContext` is explicit about why it exists: the nginx rule *"deliberately does
not match"* the admin API, so a future admin endpoint added without a gate still cannot be
called from a tenant host. Losing middleware removes a **routing** control and replaces it
with an equivalent one a layer lower. It removes no authorization.

**Measured on the real export**, with the shipped rules:

| Host | Path | Result |
|---|---|---|
| `habru.ethr.et` | `/admin`, `/admin/tenants` | **403** |
| `ethr.et` (apex) | `/admin` | **403** |
| `admin.ethr.et` | `/admin`, `/admin/tenants` | **200** |
| `admin.ethr.et` | `/dashboard` | **302 → `/admin/`** |
| `habru.ethr.et` | `/dashboard`, `/employees/<ULID>` | **200** |
| `admin.ethr.et` | `/robots.txt` | **200** — the `!-f` condition added with the reorder |

### 20f. The CSP, and the one directive that decides whether anything works

Served under the CSP as it stood, on a real export:

| `script-src` | Result |
|---|---|
| `'self'` | **3 CSP violations per page, React error #412, nothing hydrates.** `/employees/<id>` sits on the loading skeleton forever; `/` never negotiates a language |
| `'self' 'unsafe-inline'` | **0 violations, 0 hydration errors**, every route renders and navigates |

The build emits three inline `<script>` blocks — ~13 KB, the theme bootstrap plus the RSC
payload — and **Next does not nonce them**. A nonce needs a server to mint one per response,
which is the thing this target does not have.

**`'unsafe-eval'` is not needed** — zero violations without it, though `next.config.ts` grants
it on the Node targets. The shared-hosting policy is therefore *tighter* than the VPS's, and
should stay that way.

`connect-src 'self'` is correct while the SPA calls only same-origin `/api/v1/...`. **A Sentry
DSN would need its origin added**, as `next.config.ts` does for the Node targets; none is
configured for this target today.

### 20g. What was verified, and what was not

**`LOCAL VERIFIED`** — export build exit 0 (689 files); all four entity shells and all seven
auth routes emitted; `/admin` boundary as tabulated in §20e; 0 CSP violations and 0 hydration
errors on `/login`, an entity route and `/`; client locale negotiation `/` → `/en`;
client-side navigation between static pages; `AuthGuard` redirecting an unauthenticated
visitor away from an entity route; the served entity HTML **byte-identical** to
`out/employees/__id__.html`; and the `standalone` target unchanged — exit 0, `server.js`
emitted, arbitrary ULID 200 with the real id, `/login` still reading the host server-side,
`/` still 307ing through middleware.

Gates: `tsc` 0, ESLint 0 errors, `prettier --check src/` clean, i18n OK, **594 Vitest tests /
87 files**, docs link integrity clean.

**`HOST VERIFIED`: nothing.** Specifically still unproven on the real host: that `[F,L]`
denies rather than being ignored (**M1** — and if it is ignored, `/admin` is served from every
tenant host, with the API's three server-side controls as the only remaining boundary); that
`mod_headers` applies the CSP at all; and that Apache's rule evaluation matches the emulator's.

**Not covered by any automated test:** browser behaviour of the export. The hydration
properties are pinned by `static-export-route-id.test.tsx` and `static-export-host.test.tsx`
(both mutation-checked — reverting either fix fails its test), but the `.htaccess` replay and
the browser run are one-off measurements, not gates.

---

## 21. The `.htaccess` on a real Apache — **measured 2026-09-26**

§19 and §20 verified the shared-hosting rewrite rules by *emulating* them in Node. This pass
ran them against **Apache 2.4.58**, serving the real 689-file export, with the `.htaccess`
generated from the repository file by uncommenting BRANCH B exactly as
[`../deployment/shared-hosting/DEPLOYMENT.md`](../deployment/shared-hosting/DEPLOYMENT.md)
§5 step 5 instructs.

**The emulator passed 13 of 13. The real Apache failed immediately, on most of the site.**
That gap is the finding; the three defects below are what it was hiding.

### 21a. `DirectorySlash` — most top-level routes were dead

Next emits **both** `admin.html` **and** an `admin/` directory (for `admin/tenants`), and the
same for `dashboard`, `employees`, `login`, `en`, `am`, `settings`, `shifts` — **20+
top-level routes**. `mod_dir` answers `/admin` with a **301 to `/admin/`** before the SPA
group is reached, and `/admin/` then matched `^(.+)$` as `admin/`, looked for `admin/.html`,
found nothing, and fell through to the 404.

Measured: **`/admin` → 301 → `/admin/` → 404.** Every route with a subdirectory was dead.

Fixed with `DirectorySlash Off` (so `/admin` reaches the group and resolves to `admin.html`)
and `^(.+?)/?$` (so an explicit `/admin/` resolves too). `Options -Indexes` is required
alongside, not decorative: with `DirectorySlash` off, a directory request Apache cannot
otherwise resolve becomes eligible for an index listing.

**The emulator could not have caught this — it did not model `mod_dir`.**

### 21b. The 404 rule served a 404 page with HTTP 200

`RewriteRule ^ /404.html [L]` is an internal substitution, and a substitution does not change
the status. Measured: every unknown URL returned **200** with the 404 page in the body — a
soft 404, invisible to monitoring and wrong to any crawler.

Replaced with `ErrorDocument 404 /404.html`, which needs no conditions because it only runs
once nothing else has matched. Measured after: `/nope` → **404**, body is the 404 page.

### 21c. `httpd -t` does not validate `.htaccess`

While building the harness, a script uncommented the *sentence* "Options -Indexes is
REQUIRED, not decorative…" because it began with a directive name. That file is invalid and
Apache 500s on it — and **`httpd -t` reported `Syntax OK`**, because it parses the main
configuration and never reads `.htaccess`.

Two consequences, both recorded in §5 step 5: uncomment only lines that are *exactly* a
directive, and **the check that catches a broken `.htaccess` is fetching a page**, not a
syntax check. The repository's prose was also reworded so no comment line begins with a
directive name.

### 21d. What passed, after the fixes — 20 of 20

| Host | Path | Result |
|---|---|---|
| tenant | `/`, `/en/pricing`, `/en/pricing/` | 200 |
| tenant | `/dashboard`, `/dashboard/`, `/login`, `/login/forgot` | 200 |
| tenant | `/employees/<ULID>` | 200, **byte-identical** to `employees/__id__.html` |
| tenant | `/admin`, `/admin/tenants/<ULID>` | **403** |
| apex | `/admin` | **403** |
| admin host | `/admin`, `/admin/`, `/admin/tenants/<ULID>` | 200 |
| admin host | `/dashboard` | 302 → `/admin/` |
| tenant | `/nope`, `/_next` | **404** |
| tenant | `/.env`, `/composer.json`, `/storage/secret.txt` | **403** |

Zero 500s in the error log. All seven security headers delivered on PHP, on static `.js`, and
on a 403 response, with the CSP untruncated.

### 21e. What this is and is not

**`LOCAL VERIFIED`.** It establishes that the shipped rules are *correct as written* — the
syntax parses, `[F,L]` yields 403, `mod_headers` delivers the full CSP, the `/admin` ordering
fires, and the SPA fallback resolves every route shape the export produces.

**It is not `HOST VERIFIED`, and does not close M1.** Three things remain answerable only on
Ethio Telecom's host: whether its Apache grants the `AllowOverride` classes these rules need
(`FileInfo` for `mod_rewrite`, `Limit` for `Require all denied`, `Options` for the two new
directives — **`AllowOverride Options` is a new requirement this pass introduces**), whether
Imunify or the nginx front end alters headers in transit, and whether `mod_dir` behaves as it
does here. This harness used `AllowOverride All`, which is the permissive case.

**M1 remains NOT VERIFIED.** G0-B.3(b) and G0-B.2(b) are unchanged.

### 21f. How to reproduce

Needs any Apache with `mod_rewrite`, `mod_headers` and `mod_dir`. Serve the export with a
`.htaccess` derived from the repository file by uncommenting BRANCH B's directive lines
(`RewriteCond`/`RewriteRule`, plus `Options -Indexes`, `DirectorySlash Off` and
`ErrorDocument 404 /404.html`), under `AllowOverride All`, then run the matrix in §21d with
`curl -H 'Host: …'`. Do not trust `httpd -t`; fetch pages.

### 21g. The `/api` and ACME rules — verified the same way, and they hold

§21a–§21f covered BRANCH B. Two rules that sit *above* it had never been tested at all, only
inferred from Phase 1's header readings: the front-controller rule that sends `/api` and
`/sanctum` to `index.php`, and the ACME passthrough the certificate renewal depends on.

Same harness, with a stub `index.php` carrying a recognisable marker, `.well-known/acme-challenge/`
populated, and BRANCH B active so the interaction between the two is exercised rather than
assumed:

| Request | Result |
|---|---|
| `/api/v1/health`, `/api/v1/employees`, `/api` | **reach `index.php`** |
| `/sanctum/csrf-cookie`, `/sanctum` | **reach `index.php`** |
| `/apixyz` | **404** — the rule requires `/` or end-of-string after `api`, so it does not over-match |
| `/.well-known/acme-challenge/testtoken` | **200, serves the token** — not rewritten |

**18 of 18** with the full BRANCH B regression re-run alongside, and no `.htaccess` error in
the Apache log. This is the first direct measurement that *"serving `/api` needs no proxy
directive"* — until now that rested on Phase 1 observing PHP-FPM answer `.php` at the document
root, which is a different claim from this rule doing the routing.

**One limit, stated because the result reads stronger than it is.** `mod_php` would not load
on this XAMPP build (`VirtualProtect() failed`), so `index.php` was served as text rather than
executed. That means **routing is verified and execution is not** — the rewrite demonstrably
lands on `index.php`, and whether PHP then runs it is a separate question already answered on
the real host, where `canary.php` executes under `fpm-fcgi`.

No defect was found in this round, which is worth recording as much as a defect would be: it
is the only part of the file that has been measured and needed no change.

---

## 22. Gating the deployment artifacts — **measured 2026-09-27**

§19–§21 verified the static export and its Apache rules by building and serving them **once,
by hand, on one Windows machine**. This section is what happened when those measurements were
turned into gates, and the headline is that the first run of the first gate found a defect
on the mandated production path.

### 22a. No gate built the frontend, for either target

`gates.sh frontend` runs i18n, Prettier, ESLint, `tsc --noEmit` and Vitest. **None of them
invokes `next build`.** `grep -rn ETHR_TARGET .github/workflows/` returned nothing.

So the artifact Apache serves had no automated coverage at all, while
`src/src/lib/build-target.ts` asserted the opposite in its own docblock:

> *"That also makes the static-export build runnable in CI, which is what turns 'verified
> once by hand' into something a gate can check."*

Nothing checked it. Two gates now do:

| Gate | Runs | Catches |
|---|---|---|
| `./scripts/gates.sh export` → `npm run build:shared-hosting` | `next build` with `ETHR_TARGET=shared-hosting`, then `src/scripts/verify-static-export.mjs` | a build that silently produced a server target, a missing `404.html`, a missing entity shell, a prerendered ULID, a truncated export |
| `SharedHostingHtaccessTest` (in the `backend` suite) | renders `.htaccess` through `scripts/shared-hosting/render-htaccess.php` and asserts the result | a dropped deny rule, the `/admin` deny ordered after a catch-all, a `RewriteRule` 404 instead of `ErrorDocument`, a missing CSP directive, prose promoted to a directive |

Both are in `all`, unlike `security` and `performance`. The distinction `gates.sh` already
draws is the right one: those two go red when a third party publishes an advisory or a
machine is loaded — reasons that are not your change — and a permanently red gate stops being
read. These go red only when the production artifact is broken.

### 22b. The export gate's first run: six routes were serving the wrong page

**`.htaccess` group 1's entity-shell rule matched static sibling routes.** It read:

```apache
RewriteCond %{REQUEST_FILENAME} !-f
RewriteRule ^(employees|payroll|devices|admin/tenants)/[^/]+$ /$1/__id__.html [L]
```

For `/employees/new`, `REQUEST_FILENAME` is `<DOCROOT>/employees/new`. The exporter writes
`employees/new.html`, so that path is **not** a file, `!-f` passed, and the rule served the
employee-**detail** shell for the "Add employee" page. `useRouteId` then read `new` out of the
URL and fetched employee `new`.

Six routes, all of them real pages:

| Route | Was served |
|---|---|
| `/employees/new` | the employee detail shell |
| `/employees/import` | the employee detail shell |
| `/payroll/cost-sharing` | the payroll-run detail shell |
| `/payroll/loans` | the payroll-run detail shell |
| `/payroll/payslips` | the payroll-run detail shell |
| `/devices/dashboard` | the device detail shell |

**Why §21d's 20-of-20 matrix missed it.** That matrix fetched `/employees/<ULID>` and never a
static sibling under a dynamic prefix. It is the same shape as the emulator passing 13/13 in
§21 while real Apache failed on most of the site: the test set did not contain the case.
Twenty of twenty is a count, not a coverage claim.

**The fix mirrors group 2's own proven form** — ask whether the real `.html` exists before
falling back to the shell:

```apache
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{DOCUMENT_ROOT}/$1/$2.html !-f
RewriteRule ^(employees|payroll|devices|admin/tenants)/([^/]+)$ /$1/__id__.html [L]
```

An `-f` test rather than an exclusion list, deliberately: a new static sibling then needs no
rule change and cannot be forgotten. RewriteRule patterns are matched before the conditions
are evaluated, which is what makes `$2` available in the condition — group 2 has relied on
exactly that since 2026-09-26.

Rules 1 and 2 of that group were **already safe** and were not changed: their target filename
equals the request path (`…/__next.*`, `….txt`), so `!-f` alone rejects a sibling correctly.
Only the `.html` rule differed from its request by an extension.

**Found by the assertion that was too strict.** `verify-static-export.mjs`'s first draft
asserted that no HTML under those prefixes may be anything but the sentinel, which flagged all
six siblings. That draft was wrong — they are legitimate routes — but it is what surfaced the
`.htaccess` defect. The assertion now matches the ULID shape, which is the property actually
worth holding, plus a check that every static sibling directory has its `.html` beside it.

### 22c. The `.htaccess` is generated now, not hand-edited

§21c records a script that uncommented the sentence *"ErrorDocument, not a rewrite. Measured
2026-09-26: …"* because it matched on directive names, and Apache 500'd the vhost while
`httpd -t` reported "Syntax OK" — it does not read `.htaccess` at all.

**Three lines inside BRANCH B begin with a real Apache directive name:**

| Line | Text | Directive it looks like |
|---|---|---|
| prose | `Ordering is therefore load-bearing here, not stylistic.` | `Order` (mod_access_compat) |
| prose | `Order matters. ^…/[^/]+$ also matches …` | `Order` |
| prose | `ErrorDocument, not a rewrite. Measured 2026-09-26: …` | `ErrorDocument` |

No regex over directive names can separate those from configuration. So the template stops
asking: the 20 lines that are directives carry a **`#@ ` sentinel**, and
`render-htaccess.php` strips exactly that prefix and nothing else. Prose cannot be promoted,
because prose does not carry the sentinel.

The renderer also refuses to emit an artifact missing any of nine required directives, so a
botched render fails at render time rather than at the first request on the host.

**Mutation-checked, 2026-09-27.** Each of the three recorded defects was reintroduced and the
suite caught all three. Two of them trip the renderer's own floor check first, which masks the
targeted assertion — noted rather than fixed, because failing earlier is the better behaviour.
The `/admin` ordering defect is caught by the test alone, since order is not in the floor
list: moving the deny below the fallback failed exactly one test, with the message naming the
200-instead-of-403 measurement.

### 22d. What none of this establishes

**`HOST VERIFIED`: still nothing.** These are gates over generated text and a local build.
Specifically unchanged:

- **M1** — whether Ethio Telecom's Apache honours `[F,L]` at all. `<FilesMatch>` is proven
  and the deployment does not use it.
- **G0-B.6** — `AllowOverride Options`, a requirement the 2026-09-26 rules introduced. The
  harness used `AllowOverride All`.
- Whether `mod_dir` there behaves as it does here.
- Whether PHP **executes** the routed `index.php`. §21g measured routing with `mod_php`
  unloaded, so the rewrite demonstrably lands on the file and execution is a separate claim.

A green `static-export` job means the artifact is correct as written. That is what §21e calls
`LOCAL VERIFIED`, and it is still all this is.

---

## 23. The Bronze procedure executed end to end — **measured 2026-09-27 / 2026-09-28**

§21 tested the `.htaccess` on a real Apache and §22 gated the artifacts. Neither ran the
**procedure**: copy the application above the document root, create the database, write the
environment, migrate, export the frontend, assemble the document root, repoint `index.php`,
render the rules, start, and serve. `DEPLOYMENT.md` §4a had never been executed anywhere,
by anyone, in full.

`scripts/local-production/{up,verify,down}.sh` do that on XAMPP. Reproduce with
`docs/deployment/LOCAL-PRODUCTION-SETUP.md`.

### 23a. What it measures

| | Result |
|---|---|
| `verify.sh` — the path matrix | **36 passed, 0 failed** |
| The 22 documented routes | **200**, every one |
| `/admin` from a tenant host / from the admin host | **403 / 200** — the boundary works |
| `/nope` | **404**, not a rewritten 200 |
| `../app/api/.env` by traversal | **404** — the app root is not web-reachable |
| `migrate` | clean; **both** `audit_log` triggers created on MariaDB 10.4.32 |
| Cron: no token / wrong token / correct token | **404 / 404 / 200** — fail-closed |
| `queue_detail` after driving both endpoints | `healthy`, `problems: []`, 0 failed jobs |
| Apache `error.log`, anything above notice | **0** |
| Laravel log | **no file written** — nothing logged an error |

### 23b. Five defects it found, four of them in our own tooling

Stated individually because the pattern matters more than any one of them: **every single
one was invisible to inspection and visible on the first execution.**

1. **`admin.ethr.et` was a literal in the `.htaccess` template** — a production defect, and
   the only one here that would have shipped. Rendered for any other domain, the deny
   predicate reads *"refuse `/admin` unless the host is `admin.ethr.et`"*, so it refuses on
   the **real** admin host too and the platform console is unreachable — silently, because
   every tenant route is fine. `--admin-host` is now required, with no default.
2. **The rehearsal adopted the developer's database and reset its password.** The worst of
   the five, and the subject of §23c.
3. **`set -euo pipefail` plus a `grep` that matches nothing exits with no message.**
   `pipefail` carries grep's 1 through `cut` and `tr`, the assignment fails, and `set -e`
   exits — so an `api/.env` without a `DB_DATABASE=` line killed `up.sh` immediately after a
   step header, printing nothing. `|| true` is the fix, and it is invisible on inspection:
   it looks like defensive noise and is the difference between a guard and a mystery.
4. **"Listening" is not "serving."** After the machine slept, `httpd` held port 8081 and
   answered nothing. The readiness check tested the socket, called that healthy, and the
   rehearsal was reported *down* when it was merely broken. It now fetches `/` and requires
   a real status.
5. **`$!` in Git Bash is an MSYS job id, not a Windows pid.** `down.sh` recorded it, handed
   it to `taskkill`, reported success — and both servers kept running and holding their
   ports. It now resolves the pid from the LISTENING socket.

A sixth belongs here for symmetry, because it was a defect in the **check**: `verify.sh`
first compared `head -c 400` of each sibling route against the entity shell. Every Next.js
export shares that `<head>`, so it reported all six routes as regressions when all six were
correct. Byte-exact `cmp` against the files on disk replaced it. **Distinguishing "the test
is wrong" from "the code is wrong" was needed in both directions in the same afternoon** —
§22b is the case where the code was.

### 23c. The dev-database incident, and the guard that now prevents it

`up.sh` defaulted to `DB_NAME=ethr` / `DB_USER=ethr` because those are what
`api/.env.example` documents — which is exactly why they were the wrong choice: the
documented default is the name **most likely to already exist**. On this machine both did.

```
CREATE DATABASE IF NOT EXISTS ethr   -> created nothing; ADOPTED a schema holding
                                        2 tenants, 151 employees, 5 users
ALTER USER 'ethr'@... IDENTIFIED BY  -> CHANGED the password api/.env uses, which is empty
```

Every local MariaDB command then failed with
`ERROR 1045 (28000) Access denied ... (using password: NO)` — which reads like a wrong
password, not like something a setup script did. Five pending migrations were also applied
to that database as batch 2. **Nothing was lost, and that was luck rather than design**: the
script's own header claimed an isolation it did not have.

Restored the same day — `ALTER USER` back to an empty password for **both**
`'ethr'@'localhost'` and `'ethr'@'127.0.0.1'`, then `FLUSH PRIVILEGES`; both grant hosts
verified connecting, and the data re-counted at 2 / 151 / 5. The five migrations were
legitimately pending and are left applied.

Three things are now true, and the third is the only one that is enforcement:

- The rehearsal owns `ethr_local_prod` and `ethr_localprod`, which nothing else uses.
- `up.sh` **refuses** if `DB_NAME` or `DB_USER` matches what `api/.env` holds — read out of
  that file, not compared against a hardcoded name, so a renamed dev database is still
  protected.
- `tests/Feature/LocalProductionRehearsalScriptTest.php` pins all of it, including the
  `|| true` from defect 3. Each of its five assertions was mutation-checked: the default
  put back to `ethr`, both `die` guards deleted, `|| true` stripped, `DROP DATABASE ethr`
  re-added as cleanup advice, and the default drifted away from the documentation — five
  separate mutations, five reds, then restored byte-exact and green.

**`IF NOT EXISTS` is the trap worth carrying elsewhere.** It makes "create" silently mean
"adopt", so a name collision is indistinguishable from a fresh start. Any script that
creates a named resource on a developer's machine has this defect until it refuses.

### 23d. What none of this establishes

**`HOST VERIFIED`: still nothing.** This is `LOCAL VERIFIED` in the §21e sense and no more.
It is our Apache, our MariaDB and our grants, under `AllowOverride All` — the permissive
case:

- **G0-B.6** — `AllowOverride Options` is untested by construction here.
- **M1** — the deny rules are correct *as written*; whether Ethio Telecom's Apache honours
  `[F,L]` is unmeasured.
- **G0-F** — `migrate` created both triggers against a `GRANT ALL` user. That says nothing
  about the grant on the host's account.
- **G0-I** — MariaDB 10.4.32 here; the host's engine and version are unread.
- **`fpm-fcgi`** — this is `mod_cgi` + `Action`, one process per request. Request-level
  behaviour is exercised; process-lifecycle behaviour is not. The host measured
  `fpm-fcgi`, and PHP execution under it is a separate claim.
- **M6, M3, M2, G0-H, G0-J, quotas** — untouched.

`CUTOVER-CHECKLIST.md` is unchanged by anything in this section and
`./scripts/gates.sh evidence` still lists all eleven host gates as outstanding. What this
section buys is narrower and real: **the procedure runs, and five defects in it are gone.**

## 24. Authenticated pages — first baseline, **measured 2026-10-20**

§18 measured what an anonymous visitor reaches and said so. Until today **no page a
signed-in person works in had ever been measured**. `docs/FRONTEND_REDESIGN_PLAN.md`
makes this baseline a precondition of Phase 2, so the figures below exist to be
compared against, not to pass anything.

**How.** `scripts/lighthouse-authenticated.sh` against the local-production
rehearsal (`up.sh`, static export on Apache, demo tenant seeded with
`DemoTenantSeeder`, admin account). Playwright's global setup signs in and saves
the browser state; `src/scripts/lhci-prime.cjs` restores its cookies and
`localStorage` before every run, because the app's language lives in
`localStorage` and a cookie alone measures the Amharic default. Lighthouse's own
storage reset stays on: it clears the HTTP cache and service workers but not
cookies or `localStorage`, so each run is a **cold load of a signed-in page**. Three
runs per URL, medians, simulated throttling. Every run's final URL was checked to
be the page asked for, not `/login`.

### Desktop preset

| route | perf | a11y | bp | FCP | LCP | TBT | CLS | transfer |
|---|---|---|---|---|---|---|---|---|
| `/dashboard` | 70 | 100 | 100 | 496 ms | 1,677 ms | 310 ms | 0.160 | 880 KB |
| `/employees` | 82 | 100 | 100 | 481 ms | 1,414 ms | 285 ms | 0.012 | 921 KB |
| `/attendance` | 89 | 100 | 100 | 487 ms | 1,387 ms | 144 ms | 0.009 | 912 KB |
| `/leave` | 90 | 98 | 100 | 497 ms | 1,410 ms | 163 ms | 0.041 | 864 KB |
| `/payroll` | 86 | 100 | 100 | 479 ms | 1,660 ms | 196 ms | 0.009 | 883 KB |
| `/settings` | 71 | 100 | 96 | 475 ms | 2,375 ms | 312 ms | 0.009 | 980 KB |

### Mobile (Lighthouse default, no preset)

| route | perf | FCP | LCP | TBT | CLS | transfer |
|---|---|---|---|---|---|---|
| `/dashboard` | 35 | 1,995 ms | 6,849 ms | 1,809 ms | 0.187 | 839 KB |
| `/employees` | 45 | 1,080 ms | 6,587 ms | 1,315 ms | 0.110 | 865 KB |
| `/attendance` | 49 | 1,076 ms | 6,467 ms | 1,255 ms | 0 | 870 KB |
| `/leave` | 35 | 1,998 ms | 6,620 ms | 1,015 ms | 0.264 | 823 KB |
| `/payroll` | 45 | 1,077 ms | 7,464 ms | 1,225 ms | 0 | 838 KB |
| `/settings` | 40 | 1,994 ms | 7,891 ms | 1,728 ms | 0 | 873 KB |

JavaScript is **528 to 567 KB compressed on every route**, in about 62 scripts; the
largest single chunk is 133 KB. The weight barely varies by page, which is the
signature of shared code rather than per-route code.

### What these figures do and do not say

- **The JS weight and TBT are product facts.** They do not depend on the server.
  Mobile TBT of 1.0 to 1.8 s on every page is the headline: the main thread is busy
  for longer than `docs/CLAUDE.md`'s whole 1.5 s dashboard budget.
- **CLS is a product fact too.** `/leave` 0.264 and `/dashboard` 0.187 on mobile are
  above Lighthouse's 0.25 and 0.1 thresholds respectively; the dashboard's comes from
  cards that load after the frame.
- **LCP is pessimistic, and by how much is not known.** On every route the LCP element
  is text, mostly text that arrives with data, and its time is about 90% render
  delay. The rehearsal runs PHP as CGI, one process per request (§23d), and the
  dashboard's ten API calls took a median of **2.8 s** each. A read-only ping from the
  same machine, five tries each, answered in 0.6 to 2.6 s here and **0.5 to 0.8 s on
  www.ethr.et**, network included. So production's API is faster, and LCP there should
  be lower; this baseline cannot say by how much, and nothing here measures production
  authenticated pages.
- **Against `docs/CLAUDE.md` → Performance Targets**, the 1.5 s dashboard load fails on
  mobile by any reading of these numbers, and on desktop LCP is 1.7 s.

### A correction made before recording: the rehearsal was not compressing

The first full run reported **2.4 MB** of transfer per page and mobile LCP of
**14.5 to 16.8 s**. The cause was the harness, not the product: `up.sh` loaded no
compression module, so every chunk went out raw, while production's nginx answers
HTML and JS alike with `Content-Encoding: br` (measured the same day). `up.sh` now
loads `mod_brotli`, and `verify.sh` checks a chunk for `br` (52 checks, 0 failed).
The figures above are from the compressed rehearsal. Both report sets are kept
outside the repository, with the uncompressed one labelled as such.

An earlier attempt was wrong in the other direction: with `disableStorageReset` the
session survived but so did the HTTP cache, and the "cold" dashboard weighed 17 KB.
Hence the note on storage reset above.

### Where the evidence is

Full Lighthouse reports and the screenshot baseline are in `F:\ethr-baselines\2026-10-20\`
on the owner's machine. The plan forbids adding baselines to the repository in this
phase, and a storage location has not been agreed. Re-running is one command once the
rehearsal is up:

```bash
PW_CHANNEL=chrome scripts/lighthouse-authenticated.sh
```

`PW_CHANNEL=chrome` uses the installed Chrome where Playwright's own browser is not
downloaded. Phase 5 compares against this table; budgets are added only then.

### The host compresses less than a build could — measured 2026-11-02

Live release `f0bb8f25f`. A local build of the same commit has byte-identical
chunk names, and the signed-in dashboard loads the same 33 scripts locally and
on syntaxtech.ethr.et. Locally, at brotli quality 11, they weigh 475 KB; as the
host sends them they weigh 519 KB. The host's nginx compresses as it sends: a
compressed answer arrives chunked with a weak ETag, while one that is not
compressed carries a Content-Length and a strong one. Its level leaves a file
about 10% larger (`2brrxhmqtcz0t.js`: 82,051 bytes at quality 11, 91,866
served). Every local brotli figure in this document therefore understates the
live download by about that much.

Two side facts from the same headers: the compressed answer carries no
`Vary: Accept-Encoding`, and a client that does not accept brotli gets no
compression at all (gzip is not applied; the same file is 392,166 bytes).

Apache does serve these files: they carry the `Cache-Control`, `Expires` and
security headers our `.htaccess` sets. So the release can ship a quality-11
copy and `.htaccess` can send it. Whether nginx passes an already-encoded
answer through untouched is the one thing that cannot be measured anywhere but
on the host, and if it encoded it again every script would break. Hence one
test file first, `br-probe.js` (`scripts/shared-hosting/precompress.mjs`, and
the "Pre-compressed copies" rules). Under the local Apache, with its own
brotli filter on, the copy went out byte for byte with `Content-Encoding: br`
and `Vary`, decoded to the original, and a client without brotli got the plain
file.

**On the live host, release `15e5de350` (#537), the same day:** `www.ethr.et` and
`syntaxtech.ethr.et` both answered `/br-probe.js` with brotli accepted as 200,
`Content-Length: 1264` rather than chunked, a strong ETag,
`Content-Encoding: br` and `Vary`, a body byte-identical to the build's `.br`
that decoded to the file. nginx passes an answer that is already encoded
through untouched. One difference from the local run: the answer without
brotli carried no `Vary`, though Apache adds one, so something in front drops
it there. The compressed answer, the one a cache must not hand on, keeps its
`Vary`.

The rule then covered every script and stylesheet under `_next/static`
(226 files, 7.6 MB to 1.9 MB, about 19 s in the release build), and the probe
file was removed. `NAME.js.br` is what Apache matches after the rewrite, so the
year-long asset rule now reads `(\.br)?$`; without it every copy would have
lost its caching. Under the local Apache, with the real export, `/login`, `/`
and `/dashboard` loaded in Chrome with no failed request and no page error,
the static scripts arriving as the build's copies.

---

## 25. History moved out of the root `CLAUDE.md` — **2026-10-28**

The root `CLAUDE.md` had grown to 429 lines, most of them the dated record of how
each rule was learned. It now states the rules alone and points here. Everything
below was moved **verbatim** on 2026-10-28; nothing was reworded or dropped. Inside
it, "this file", "this section", "above" and "below" mean the root `CLAUDE.md` as it
stood then, and section numbers such as §11c refer to this document.

**When a figure moves, record it here, not there.** The root file keeps one dated
line per figure; the story of why it moved belongs in this section.

### 25a. Test collection counts

**Count only those two directories, and not `api/tests` whole.** `phpunit.xml` declares exactly `tests/Unit` and `tests/Feature` as testsuites; `tests/Performance` sits outside them deliberately (`scripts/gates.sh:317-320`) and is opt-in via `./scripts/gates.sh performance`. So a healthy native run collects **one fewer class than `find api/tests` reports**, and this line used to name that wider path — following it literally produces an apparent one-class shortfall on a clean suite, which is a false alarm from the very check that exists to catch real shortfalls. Measured 2026-09-28: `find api/tests` **188**, `find api/tests/Unit api/tests/Feature` **187**, collected **187**, 2012 tests passing in 669s. The missing one is `tests/Performance/ResponseTimeTest.php`, every time.

**A native PHP run on a local disk does not have this problem** — measured **2026-08-21: 140/140 classes collected, 1673 tests passing**. The trap is the bind mount, not PHP.

**Do not compare a collection count against that 140.** It is a dated measurement, and the suite has grown: `find api/tests/Unit api/tests/Feature -name '*Test.php'` returns **187** as of 2026-09-28 (it was 178 on 2026-09-25, counted over all of `api/tests`). The instruction above is to compare collection against *`find`'s current output*, not against a number written down a month earlier — a reader who compares against 140 today sees a 38-class surplus and concludes something is wrong when nothing is. The ratio is what matters, not the figure.

### 25b. Tenant-scope bypasses: the count, and the audits behind it

**2026-11-11, one employee identity: 203/81.** `Services/Identity/EmployeeIntake` joined with one. It is the only code that creates an employee, and SCIM and SSO now put a directory's login on the employee HR already added, where they used to make a second one. Before doing that it asks whether the employee already has a login. The gateway is handed its tenant by the caller, so the lookup drops the scope and states `tenant_id` and `employee_id` from the employee in hand: left to the scope, no resolved tenant and the wrong one would both read as "no login", which is the unsafe answer. It returns only whether a row exists.

**2026-11-13, webhook refusals: 205/82.** `Services/Device/WebhookRejections` joined with two. A terminal whose call is refused used to leave only a log line, so a device with a stale or cut-off address read "Nothing received from this terminal yet", exactly like one that never called. After the token lookup has refused a call, the refusal is traced to a device two ways: a token the device had before it was regenerated (the rotation stores the hash of the old token against the device id, never the token), or the start of the device's token, as a terminal whose address field is too short sends it (only a hex string of 16 to 63 characters, so no `LIKE` wildcard can reach the prefix match, and only when exactly one device of that vendor matches). The tenant is what each lookup finds out, so neither states `tenant_id`; what they find is written only to that device's own trace, shown to its organisation's admins. **The source address is deliberately not used**: terminals of two organisations can share one public address behind carrier NAT, and a wrong match would show one organisation another's terminal. A token mistyped from the start is therefore not traced, because nothing else in a Hikvision push names the device.

**2026-11-09, first-payroll checklist: 202/80.** `Services/Onboarding/ReadinessScorer` went from eleven to fifteen. "Ready for first payroll" asks whether a tax ladder or pension rule the organisation saved before they were locked is still in force, whether an active leave type grants fewer days than the law, and whether a biometric device is linked; the scorer runs from the platform console as well as the organisation's own pages, so each drops the scope and states `tenant_id` from the scored tenant, as its other checks do.

**2026-11-09, layered settings resolver: 198/80.** Two files joined and one grew. An organisation's statutory rules now resolve against its *dated* profile (organisation type and sector), so a reprocessed period keeps the type it was paid under. `Services/Tenancy/ProfileContext` reads one organisation's profile assignments and `Services/Tenancy/OrganisationProfile`, their only writer, reads, deletes and writes them and asks whether a payroll run was approved; payroll may run with no tenant set, so each drops the scope and states `tenant_id` from the organisation in hand. `PensionCalculator::contractExemption()` reads the contract a person is on for `pension.applies_to`, stating `tenant_id` and `employee_id` from the employee in hand; it runs only once that parameter excludes a contract type, which none does today.

**2026-11-06, A-Z review E-08: 186/73.** `Services/Leave/SickLeaveTiers` joined with two. Sick leave under Labour Proclamation Art. 85 is paid in full for its first month, at half for the next two and not at all for the last three, within twelve months of the first day of sickness, so each day's pay depends on its place in that period. Payroll asks, with no tenant guaranteed, and so does the leave request: the service reads the organisation's Art. 85 leave types and the person's approved (or pending) requests of them, each stating `tenant_id` from the employee in hand.

**2026-11-05, A-Z review H-09: 184/72.** `Models/Tenant.php` gained one. An organisation locked out for money (a trial that has ended, or a suspension with a bill unpaid) may now sign in and see and pay its bills, and nothing else. `ResolveTenant` asks `Tenant::billingOnly()` before any tenant is set for the request, so the unpaid-invoice check drops the scope and states `tenant_id` from the tenant in hand; it returns only whether a row exists.

**2026-11-04, A-Z review H-02: 183/72.** `AdminTenantController` gained one. Marking an organisation's last overdue invoice paid in the console now puts its past-due subscription back to active; nothing did, and the monthly run bills active subscriptions only. The console resolves no tenant, so the statement drops the scope and states `tenant_id` from the organisation in the route on the subscription and on its overdue-invoice subquery.
**2026-11-04, A-Z review D-06: 182/72.** `Services/Attendance/AttendanceEngine` gained one. A device's break button is now noted on the day's record instead of closing it and opening another, and a terminal resends batches, so `processBreak()` first finds a resent break by its key among the person's records for that day and the one before. Device ingestion may resolve no tenant, so the lookup drops the scope and states `tenant_id` and `employee_id` from the punch's own input, as `findOpenRecord()` beside it does.

**2026-10-30, onboarding review: 181/72.** `Models/Tenant.php` gained two. A trial organisation is named in public (Trusted by, the portals sitemap, `index, follow` on its portal) only once it holds `Tenant::PUBLIC_MIN_EMPLOYEES` (5) people, because sign-up checks no email and no CAPTCHA, and a minute-old registration was on the ethr.et landing page under any name it chose. The pages that ask resolve no tenant, so `scopeEstablished()` counts employees through `whereHas('employees')` correlated on `employees.tenant_id = tenants.id`, and `isEstablished()` through `$this->employees()`, keyed on the tenant in hand; both return a count, never a row. `Services/Onboarding/ReadinessScorer` stays at eleven: its employee reads share one builder stating `tenant_id`, and its new salary check reads contracts stating it.
*(2026-10-30, analytics periods: 179/72. `ExecutiveDashboardService::countedRuns()` went from one statement to two: a payroll run now belongs to the period holding its middle day, so an Ethiopian month holds a Gregorian-month run and the reverse, and no SQL engine here says "middle day" the same way. It reads the runs overlapping the period, filters them in PHP, and returns a builder over the chosen ids; both state `tenant_id`.)*

*(2026-10-29, analytics figures: 178/72. `Services/Analytics/ExecutiveDashboardService` went from 22 to 16: its six payroll run lookups became one `countedRuns()`, so every payroll figure counts the same runs (calculated, approved or paid; a voided or processing run counted before), and the attendance rate's two record queries became one `attendedShare()`, which measures check-ins against `ExpectedDays`. Each states `tenant_id` on the same chain.)*

**2026-10-29, get help: 184/72.** `Services/Support/PlatformSupportInbox` joined with seven, the platform console's reads of support requests organisations passed to ETHR, from the platform host where no tenant is resolved. One builder reads escalated requests across every organisation by intent, behind `admin.manage` and platform MFA, for the list, its status counts and the lookup of one request. The list eager-loads each requester by the request's own key, and their employee by the user's own key. A request's messages state its `tenant_id`. The people it names state its `tenant_id` or NULL (ETHR's own accounts), and their employees its `tenant_id`; without the employee every name read as the login email, because `User::name` reads through Employee. The super admins told of a request state `tenant_id` NULL. Between this entry and the one below, the root file stated 177/71 (2026-10-28: `Services/Features/FeatureGate` and `Services/Features/FeatureControls` joined, and `docs/CLAUDE.md` Convention 1 carries their entries).

The count as the root file last stated it, with its full log of what joined and
left. Later entries go above this paragraph, newest first.

There are **174** `withoutGlobalScope` / `withoutGlobalScopes` call sites across 69 files *(2026-10-27, statutory parameters: 174/69 when `Services/Payroll/StatutoryRules` joined — the payroll engine's constants became dated rows scoped by organisation type, read platform and organisation rows in one chain with each owner stated — and `TaxCalculator` lost one, `basis()` reporting what its single ladder lookup found. 2026-10-26, in-person activation: 174/68 when `Services/Auth/ActivationCodeService::purge()` joined — the scheduler's sweep of activation codes a month after they expired, across every organisation, which reads and returns nothing. 2026-10-26, address rename: 173/67 when a tenant admin became able to rename the organisation's address and the old name was kept in `tenant_subdomain_aliases` — `Models/Tenant.php` gained two (the pre-resolution lookup of a retired name, keyed on the slug like the subdomain lookup beside it, and the list of an organisation's retired names, stating `tenant_id`), `TenantAddressService` one (taking a retired name back, stating `tenant_id`), and `SubdomainCheckController` lost its one to `Tenant::slugAvailableFor()`, which reads deleted tenants through `withTrashed()`. 2026-10-25, registered phones: 171/67 when `Services/Attendance/Device/DeviceChallenges::purge()` joined — the scheduler's sweep of expired passkey challenges across every organisation, which reads and returns nothing. 2026-10-24, readiness: 170/66 when `ReadinessScorer` began reading the attendance settings, stating `tenant_id` from the scored tenant. 2026-10-24, web push: 169/66 when `Listeners/PushDatabaseNotification` joined — a queued-notification lookup of the user's push subscriptions that states `tenant_id` from the user. 2026-10-16, story documents: 168/65 when `NewsFileController` joined — a public story's PDF, the organisation named in the download address because a link cannot send `X-Tenant`; the lookup states that organisation's `tenant_id` and `publiclyListed()` on the same chain, and refuses a host that resolved a different one. 2026-10-14, statutory rules: 167/64 when pension rates became dated `pension_rules` rows — `PensionCalculator` and `PensionRuleController` read the organisation's and the platform's rules, and `TaxCalculator::basis()` reports which ladder applied, each stating `tenant_id` or `whereNull('tenant_id')` on its own chain. 2026-10-14, later still: 164/62 when sign-in codes by email joined — `OtpController`'s email lookup, pre-authentication like its phone lookup, states `tenant_id` from the resolved tenant on the same chain. 2026-10-14, later: 163/62 when `Services/Device/AdmsDeviceResolver` joined — the ZKTeco ADMS lookup, pre-authentication by serial and authenticated by the device's IP allowlist, fail-closed, the webhook policy for token-less firmware. 2026-10-14: 162/61 when the device webhooks' employee lookup moved onto `IdentityResolver`, which states `tenant_id` itself — one bypass fewer in `DeviceController`. 2026-10-11: 163/61 when `Services/TenantAddressService` joined — one implementation behind the platform console's domain endpoints and the organisation's own `PUT /settings/address`; its bypass loads a tenant's latest subscription for the plan gate, stating `tenant_id` from the tenant in hand on the same chain, because the console asks about tenants other than the current one. 2026-10-09, later: 162/60 when `Console/Commands/ResetMfaCommand` joined: `ethr:reset-mfa` is the way back from a lost authenticator for an account no one in the app can reset — a platform super admin, or a tenant's only admin — and it states `tenant_id` itself, the named tenant's or NULL for platform accounts. 2026-10-09: 161/59 when `Http/Middleware/AuthenticateApiKey` began accepting console API keys: the key lookup is pre-authentication keyed on the presented secret, as `ScimAuth`'s is, and the creator lookup states `tenant_id` from the key — until then those keys were accepted by nothing, QA sweep finding 3. 2026-10-08: 159/58 when the platform console began confirming invoice payments (`AdminTenantController::markInvoicePaid`, behind `admin.manage`; it states `tenant_id` from the tenant named in the route, audit N94). 2026-10-07: 158/58 when the kiosk token lookup moved into `KioskSession::resolveActiveByToken()` and `KioskCheckInController`'s two bypasses became scoped queries — a shared kiosk on the single production host sends no tenant, so the token must name it (audit N47). 2026-10-04: 159/58 when `Services/Auth/OrganisationFinder` joined — "find my organisation" on the apex login, pre-authentication and cross-tenant by design; it selects `tenant_id` alone from `users` and returns only each tenant's subdomain and name, emailed to the address (audit N40). 2026-10-02: 158 after `DispatchWebhookJob::failed()` began counting exhausted deliveries, audit N18; 154/56 until `Support/AuditSubjects` added three, audit N12 — each states `tenant_id` from the audit row so the platform audit view can name actors without a resolved tenant. 2026-10-01: it was 159/57 until three left with dead code — `LoginAttemptService` and two `HolidayService` methods nothing called, audit B1/B2 — and 156 until `DeviceController`'s three identical per-vendor webhook employee lookups became one method, audit B9; the history below is kept as measured)*, counted with PHP's tokeniser against `tests/Feature/Security/tenant-scope-bypasses.php` and matching it exactly. Two entered on 2026-09-25, both queued listeners whose admin lookup re-applies `tenant_id` derived from a tenant-owned row: `Listeners/NotifyPayrollRunFailed.php` (159th) and `Listeners/NotifyDeviceSyncFailed.php`, the latter being the one that took it from 157/55: a queued admin lookup that re-applies `tenant_id` derived from the device, mirroring `NotifyDeviceOffline` beside it. It was 156/54 from 2026-09-22 until §11h added one: a deliberately cross-tenant device-serial uniqueness check, which states no `tenant_id` because uniqueness there is global by design.

**This figure read 161/55 for four days, and overcounted by exactly five.** Counting was `preg_match_all` over raw file text, which cannot tell a call from the same words in a comment — and five matches were comments, every one in a file whose docblock explains why its bypass is safe. `Http/Middleware/EnsurePlatformContext.php` has left the inventory entirely: its only match was always a docblock.

**The five that entered between 2026-09-16 and 2026-09-18 were still real.** The inflation is a *constant* +5, present since before the first pin, not something that arrived with those five. Measured against the pin commit (`21746a9`) with the tokeniser: **151 real calls + 5 comments = the 156 first recorded**; today it is **156 real + 5 comments = 161**. So the table below stands unchanged, and the count genuinely rose by five real bypasses.

Worth knowing because it is a trap: the figure first pinned (156) equalled the real figure for a day (156 on 2026-09-22, now 157). They were different quantities that happened to coincide, and reading the match as "nothing really changed" got both wrong. Most are legitimate: platform-admin surfaces, pre-authentication lookups, global reference data, and queued jobs that run with no HTTP tenant context. **Every one must re-apply a tenant predicate**, directly or by deriving from a key that is itself tenant-owned. One was measurably wrong and shipped — see `tests/Feature/Security/TenantImportIsolationTest.php` — so assume the next one can be too.

`TenantScopeBypassInventoryTest` now pins that inventory per file and fails when a count moves, so **a new bypass cannot enter unnoticed**. Be clear about what that buys: it makes adding one a deliberate act, which is exactly what was missing when the shipped defect went in. It does **not** audit the ones that already exist — a count cannot.

**A first pass of that audit ran on 2026-09-16** (`docs/audit/BASELINE.md` §11c). 123 of the 156 sites state or derive a tenant predicate within a few lines; the other **33 were read individually**. Twelve are platform-admin surfaces behind `admin.manage`, four are pre-authentication lookups where the presented secret is the authority, twelve derive from a key that is itself tenant-owned — and **four were a real defect**: `WebhookDispatcher` wrote delivery rows with no `tenant_id`, so a queue worker either violated a NOT NULL constraint or filed the row against whichever tenant the *previous* job had left resolved. `CurrentTenant` is a `singleton`, not a `scoped` binding, so it survives between jobs. Fixed, with tests that fail on each half.

That defect turned out to be a symptom. `CurrentTenant` was bound as a `singleton`, so it survived for the life of a worker process — and **eight queued jobs and a queued listener call `set()` while nothing in `app/` ever calls `forget()`**. The next job inherited the previous job's tenant instead of failing closed. It is now `scoped`, which the framework flushes between jobs (`QueueServiceProvider` hands the Worker a `$resetScope` callback; `Worker::daemon()` calls it before reserving each job). If you write a job that needs tenant context, **set it yourself** — do not assume it is absent, and do not assume it is right.

The 123 with a predicate were **not** individually audited. Having one is necessary, not sufficient.

**A second pass ran on 2026-09-22** (`docs/audit/BASELINE.md` §11d), over *all* 156 with a
stricter test — a `where`-family predicate on `tenant_id` **in the same statement**, rather
than a mention within ±8 lines. **It found nothing that can reach another tenant's rows**,
and five sites that are safe for reasons nothing enforces: two device lookups keyed on
columns with **no unique index**, a builder helper safe only because both its callers add
the predicate, fifteen `::find()` sites that state nothing, and a `supervisor_id` validation
rule that does not scope. The shape it reports: **106 of 156 sites prove their own safety;
50 do not** — they are safe because of a gate, a dispatcher, a caller or a backfill
somewhere else. *(That pair is the 2026-09-22 reading. It is **113 of 157; 44** after the
closures below — re-measured in §11i, closed in §11j, and the paragraphs at the end of
this section say what moved.)*

**The five sites added since that audit were read individually on 2026-09-18**, because the
pin having moved from 156/53 to 161/55 means five bypasses entered *after* the only pass
that ever looked at them line by line. The inventory test forced each to be a deliberate
act, which is what it is for — but a deliberate act is not a reviewed one. All five carry a
predicate:

| Site | Why it is safe |
|---|---|
| `AdminPlanController::update` | Platform-admin: `Gate::authorize('admin.manage')`, route carries `EnsurePlatformContext` + `RequirePlatformMfa`. States `plan_id`; the cross-tenant count is the intent |
| `AdminPlanController::destroy` | Same |
| `NotifyDeviceOffline` | States `tenant_id`, derived from `$device->tenant_id` — the device is tenant-owned |
| `DispatchWebhookJob::handle` (delivery) | States `tenant_id` from `$webhook->tenant_id`, plus `webhook_id` |
| `DispatchWebhookJob::failed` | Derives via `webhook_id`, which is tenant-owned, plus the delivery primary key |

**One inconsistency worth knowing rather than fixing blind:** `handle()` states `tenant_id`
explicitly while `failed()` relies on `webhook_id` alone. Both hold — `webhook_id` is
itself tenant-owned — but the two halves of one class disagree about how much to state, and
that asymmetry is the shape a later defect takes.

**Three of those five are now enforced** (2026-09-23, `docs/audit/BASELINE.md` §11e), each
with the loudest mechanism the site allows:

- `devices.webhook_token` has a **unique index**. The token lookup drops the tenant scope
  and lets the token both select and authenticate; that rested on
  `Device::generateWebhookToken()` being `bin2hex(random_bytes(32))`, and now rests on the
  schema. A weaker generator fails at the insert instead of resolving to another tenant's
  device. NULL is still allowed on purpose — token-less devices authenticate by IP
  allowlist, and the seeder creates them.
- `OrganizationProvisioner::query()` takes the **tenant id as a required argument** and
  applies the predicate itself. Both callers already passed it one line later, so the SQL
  is unchanged; a third caller can no longer forget.
- `devices.serial_number` kept **no** unique index at the time, and the reasoning here was
  half right: a tenant-scoped index would indeed not make the lookup safe, because the
  bypassed query does not state `tenant_id`. What it missed is that a **global** one does.
  *(Superseded 2026-09-23 — §11h. See below.)* `Device::webhookIpAllowed()` being
  fail-closed is still what held the site until then, pinned in
  `tests/Feature/Security/DeviceWebhookTenantScopeTest.php`.

**The fourth was an authorised behaviour change** (2026-09-23, §11f), and it covers **all
seven** employee relation fields — `department_id`, `branch_id`, `position_id`, `grade_id`,
`team_id`, `cost_center_id` and `supervisor_id`. A `public_id` from another tenant now
returns **422** instead of 201-with-a-silent-null. Four constraints, each load-bearing:

- The check is a `withValidator()` hook in
  `Http/Requests/Employee/Concerns/ValidatesRelationTenancy.php`, **not a rule**. Scramble
  generates `src/src/api/generated.ts` from `rules()`, and `ChangePlanRequest` already
  records that the `Rule::exists(...)` builder is untested against that gate. `rules()` is
  byte-identical to before, so the contract cannot drift.
- **Never put an explanatory comment above a key in any array Scramble reads.** It
  publishes them as OpenAPI `description`s — see `create_login` at `generated.ts:6904`,
  whose PHP comment is in the client contract verbatim. *(Widened 2026-09-23: this said
  "in `rules()`", and that reading cost a red API-contract gate on PR #62 — a comment above
  a key in a controller's `response()->json([...])` array was lifted into `generated.ts`
  just the same. It is **any** array literal the spec is derived from: FormRequest rules
  and controller response arrays alike.)* *(Widened again 2026-10-04, audit N40: this said
  "put the explanation on a statement instead", and the `return` is a statement — a comment
  directly above `return response()->json([...])` in `FindOrganisationController` was
  published as that response's `description` too, caught in the `generated.ts` diff before
  the PR opened.)* **Put the explanation above an earlier statement, or in `BASELINE.md` —
  never directly above the `return`, and never above a key in an array Scramble reads.**
- The hook re-runs `resolveRelationIds()`'s own scoped lookup rather than restating
  `tenant_id`, so validation and resolution cannot disagree. The field/model map lives once,
  in `App\Support\EmployeeRelations::MAP`, read by both — an eighth field added to one and
  not the other would be a silent null again.
- The message is Laravel's generic `validation.exists` line, identical to a genuinely
  nonexistent id: a distinguishable one would confirm a `public_id` across tenants, which is
  what the scope hides. Tests pin the two as equal **per field**.

`CostCenter` is the only one of the seven without `SoftDeletes`, so it is absent from the
soft-delete dataset. And `@mixin FormRequest` must use the imported name — the
leading-slash FQN fails Pint's `fully_qualified_strict_types`, which cost a red gate.

**The fifth was closed on 2026-09-23 (§11g), and the count in §11d was wrong.** There are
**nine** bare `::find()` sites, not fifteen — the fifteen is the size of the
"derived from a tenant-owned key" row in §11d's class table, which also counts sites
stating `webhook_id` or `payroll_run_id`. The prose conflated a class with its subset, the
same trap this file records for 156/161 one scale down. Of the nine:

- **Five now state `tenant_id`.** `WorkforceMigrationService::mergeTarget()` already had
  `$tenantId` in hand — its other branch scoped by it, so the two halves disagreed. The
  four queued-job lookups (`DispatchWebhookJob`, `NotifyAnnouncementAudienceJob`,
  `ProcessPayrollJob` ×2) had **no tenant id in scope at all**: each is the root lookup of
  a job whose payload carried only a row id, so the tenant was derived *from the row being
  fetched*, which proves nothing about which row you were entitled to fetch. The tenant is
  now carried in the payload; each job has exactly one dispatch site.
- **Two are impossible.** `Tenant` is on the Global Model List — no `BelongsToTenant`, no
  `tenant_id` column, so there is no scope to re-apply.
- **Two would be regressions, and now say so in a comment.** `BackupTenantJob`'s requester
  is a platform admin whose `tenant_id` is null, so scoping would silently drop every
  backup notification; `AdminTenantController::resolveImpersonator()` recovers the super
  admin behind an impersonation, which is necessarily cross-tenant and is authorised by the
  `isSuperAdmin()` re-check, not the lookup.

**`$tenantId` on those jobs was nullable with a default, deliberately — and is now
required.** PHP restores a job from `unserialize()` without running the constructor, so a
required `readonly int` makes every job *already queued* at deploy time fail permanently.
That was why §11g hedged; §11j (2026-09-23) took the hedge out, which is why **a queue
drain is now a deploy precondition** — `docs/DEPLOYMENT.md` → *Draining the queue before
an upgrade*, which also names the one thing a drain does not clear:
`DispatchWebhookJob` backs off to **24 hours**, so a delivery already deep in retry
survives it.

**The last was closed on 2026-09-23 (§11h), and all five of §11d's fragile sites are now
enforced.** Live devices carry a unique `(serial_number, adapter_type)` index. Three things
about it are load-bearing:

- **It is global, not tenant-scoped.** The bypassed lookup does not state `tenant_id`, so
  two *different* tenants holding one serial is exactly the case it cannot tell apart. Only
  global uniqueness makes that `->first()` sound. The cost is stated rather than hidden:
  registering a serial another tenant holds now fails, which reveals that serial exists
  somewhere. Inherent to any global constraint, and narrow — an authenticated operator
  registering hardware they hold learns existence and nothing else.
- **It is built on a generated column**, `serial_number_active`, which goes NULL once
  `deleted_at` is set. `destroy()` soft-deletes and there is **no restore route**, so a
  plain index would burn a serial permanently. MariaDB has no partial indexes; this is the
  workaround. The column is VIRTUAL because SQLite can add a virtual generated column with
  `ALTER TABLE` and refuses a stored one.
- **The query does not rely on the index.** `resolveWebhookDevice()` takes two candidates
  and rejects when it finds more than one, so an older database or a dropped index does not
  silently restore the coin flip.

`ValidatesSerialUniqueness` turns a constraint violation into a 422 instead of a 500. It
queries cross-tenant on purpose and states no `tenant_id` — which is why the inventory
moved to 157/55 and the entry says so plainly.

**Re-measured after all five** (2026-09-23, §11i): **108 of 157 prove their own safety, 49
do not**, still nothing that can reach another tenant's rows. Two sites moved into the
self-proving class — `OrganizationProvisioner::query()` and
`WorkforceMigrationService::mergeTarget()` — and `ValidatesSerialUniqueness` entered the
other one, which is why 50 fell by one and not two.

**Closed the same day** (§11j): `$tenantId` is a required `readonly int` on all three jobs,
the five `if` blocks are deleted, and each lookup states the predicate on its own chain.
**The figure is now 113 of 157 prove their own safety, 44 do not** — the ceiling §11i named
as reachable by deletion. *(That pair is the 2026-09-23 reading and is left as measured.
`NotifyDeviceSyncFailed` and `NotifyPayrollRunFailed` joined the inventory on 2026-09-25,
making it **115 of 159**: each states `tenant_id` on its own chain, derived from a
tenant-owned row, so both enter the self-proving class and the 44 is unchanged. Re-measuring the whole set is a separate pass, and quietly
incrementing a figure nobody re-derived is how these drift.)* The remaining 44 are gates, pre-authentication secrets, global
models and sweeps, where a predicate is impossible or contrary to the feature; closing any
of those would be a behaviour change, not a tightened signature.

**The lesson to carry is the one that made those five count for nothing in between.** They
had the tenant id in the payload and wrote `if ($this->tenantId !== null) { $query->where(...) }`
— a separate, conditional statement. A predicate conditional on a nullable payload field is
stated by the *dispatcher*, not by the query, which is the dependency §11g existed to
remove. **Having a predicate is necessary, not sufficient; having one conditionally is
neither.** `QueuedJobTenantPredicateTest` now reflects over all three constructors and
fails if the argument goes back to optional *or* to `?int`.

### 25c. Composer in a Claude Code cloud sandbox — measured 2026-09-25

Everything above is true of an ordinary machine. It is **not** the cause in the cloud
sandbox, and an agent that reads the section above will spend its time chasing a credential
that cannot work. What was measured there:

| Check | Result |
|---|---|
| `GET api.github.com/rate_limit` | **15000/hour, 43 used** — rate limiting is not the cause |
| `GET api.github.com/repos/phpstan/phpstan/zipball/<ref>` | **403** |
| `GET codeload.github.com/...` | **403** |
| `git clone https://github.com/<any public repo>` | **works** |

The 403 body says it outright: *"GitHub access to this repository is not enabled for this
session."* The sandbox's egress proxy scopes GitHub **per repository**, and only the
repositories attached to the session are in scope. Composer's `dist` URLs point at
`api.github.com/repos/<vendor>/<pkg>/zipball/...` — 163 different repositories, none of them
this one. **No token changes that**, because it is not an authentication failure; composer
merely reports it as one, at the same `AuthHelper.php:132` the rate-limit case reaches.

`--prefer-source` gets **162 of the 163** through, because anonymous `git clone` of a public
repository *is* served. Exactly one package cannot take that route:

```
$ python3 -c "import json;d=json.load(open('api/composer.lock'));
  print([p for k in ('packages','packages-dev') for p in d[k] if p['name']=='phpstan/phpstan'][0]['source'])"
None
```

`phpstan/phpstan` ships with **`"source": null` in `composer.lock`**, so `--prefer-source`
has no git route for it and one blocked package fails the whole install. That is why
`vendor/bin/` stays empty even after every other package has synced.

**Both of the conclusions this section used to draw from that were wrong — corrected
2026-09-27, and `./scripts/composer-install-sandbox.sh` is the result.** It said there is
"no source install path at all" and that "CI is the only gate" in this sandbox. Neither
holds:

- **The source exists; the lock just omits it.** `github.com/phpstan/phpstan` is public and
  clonable, and tag `2.2.2` is the same commit (`e5cc34d4`) the blocked zipball names —
  verified by cloning the tag and comparing against `dist.reference`. Writing that
  `source` into a copy of the lock is enough, and composer then checks the reference out
  itself.
- **There is a second blocker, and it is the one that misleads.** A full
  `git clone --mirror` of that repository takes longer than composer's **300-second default
  process timeout**. Composer gives up, falls back to dist, 403s, and reports
  `Could not authenticate against github.com` at the same `AuthHelper.php:132` the
  rate-limit case reaches. So the authentication error is a third-order symptom of a slow
  clone, `COMPOSER_PROCESS_TIMEOUT=0` removes it, and an agent reading only that message
  will chase a credential twice over. The other 162 mirrors each clone well inside the
  timeout.

Measured after both: **163 of 163 installed**, and `Pint`, `PHPStan` and `Pest` all run
natively. The distinction still worth keeping is about *fixes*, not about whether a gate
exists: the rate-limit case is fixed by a credential the operator can supply, and this one
is fixed by that script.

Two traps in the script itself, because both cost a cycle here. It never touches
`composer.json` or `composer.lock` — it patches gitignored `composer.sandbox.*` copies, so a
working-tree mutation cannot reach a commit. And it does **not** simply drop `phpstan/phpstan`
from the lock to skip it: composer validates locked dependencies, so
`larastan v3.10.0 requires phpstan/phpstan ^2.2.0 -> could not be found` kills the install
before anything is written.

### 25d. The quality gates and CI, 2026-09-15 to 2026-09-25

`performance` is outside the full sweep too, and was **unrunnable without Docker
until 2026-09-17** — it delegated unconditionally to `pest-isolated.sh`, the same
defect that kept PHPStan from ever passing in CI (cause 3 below). It is now
native-first like the others, and it prints what it measured rather than only
whether it passed, so the output is a baseline you can compare against. First one
recorded in `docs/audit/BASELINE.md` §13e: the tightest route uses 13% of its
budget on this hardware.

`security` is deliberately outside the full sweep, like `performance`. It goes
red when a third party publishes an advisory, not when you break something, and
a gate that is permanently red stops being read. **It is green as of 2026-09-16**
— `npm audit --omit=dev` reports 0 vulnerabilities and `composer audit` is
clean. It was red from the day it was added; see `docs/audit/BASELINE.md` §15a
for what closed it. Expect it to go red again without warning, because that is
what this gate is for.

`mysql` is outside it too, for a different reason: it needs a database server,
and the full sweep has to stay runnable on a fresh clone. **It fails rather than
skipping when no server is reachable** — the whole point is that the suite
otherwise only ever runs on SQLite while production runs on MariaDB. The first
time anyone pointed it at MariaDB (2026-09-15) it found a search defect that
returned nothing in production and passed every test. CI runs it on every push.

**The Actions tab was finally read on 2026-09-16, and every run had failed — 50 of them, since the first push.** Not one gate had ever executed. Five causes, every one structural rather than code:

1. **No shell script had its executable bit.** Every `scripts/*.sh` was mode `100644`, so `./scripts/gates.sh` exited **126** (Permission denied) on a Linux runner. Git on Windows does not track the bit unless `core.filemode` is set, so it was never committed. Fixed with `git update-index --chmod=+x`.
2. **`composer install` died before any gate ran.** `config/broadcasting.php:25` defaults to `reverb` when `BROADCAST_CONNECTION` is unset, a runner has no `.env`, and `routes/channels.php` calls `Broadcast::channel()` at load time — so `package:discover` built a Reverb broadcaster with a null Pusher key and composer exited 1. Fixed at the time with a workflow-level `BROADCAST_CONNECTION: "null"`.

   **Fixed at source on 2026-09-25, and the workaround is gone.** `config/broadcasting.php:25`
   now defaults to `null`, so a checkout with no `.env` selects the null driver on its own.
   The override has been removed from all three workflows that carried it — `gates.yml`,
   `security.yml` and `verify-without-fix.yml`. Nothing that runs changed: `docker-compose.yml:39`,
   `.env.example`, `.env.shared-hosting.example` and `phpunit.xml` all set the value explicitly,
   so the default only ever served the no-`.env` path, where `reverb` was the one value
   guaranteed to fail. `BroadcastConnectionConfigTest` now pins the unset case, which is what
   keeps the override from being needed again — a workaround left in place would have masked a
   regression of the default and asserted, in its own comment, a `reverb` default that no
   longer exists.

   **Locally the same defect needs `.env` to exist *before* `composer install`, not after.**
   `package:discover` runs as a post-autoload-dump script *during* the install, so copying
   `.env.example` afterwards is too late — the install has already exited 1. The order is
   `cp api/.env.example api/.env` (setting `BROADCAST_CONNECTION=null`, since `.env.example`
   ships `reverb`), then `composer install`, then `php artisan key:generate`. `key:generate`
   comes last because it needs a `vendor/` that does not exist until the install completes.

3. **`phpstan_gate` required Docker.** It delegated unconditionally to `scripts/phpstan-isolated.sh`, which exits 1 with "Container et-api-1 is not running" when there is no `et-api-1`. A CI runner has native PHP and no container, so **PHPStan could never have passed in CI regardless of the code**. Now native-first with the container as fallback, the same shape `pest_gate` already had — and native-only since 2026-09-30, when the Docker stack and its fallbacks were removed.

4. **The backend job had no `APP_KEY`.** `Employee.tin` and `national_id` use the `encrypted` cast, and Laravel's encrypter refuses to boot without a key, so **156 tests** died with `MissingAppKeyException`. `Backend suite on MySQL` ran `key:generate` and passed; `Backend` never did and failed. Found only once `gates.sh` began publishing the failing gate's output as an annotation.

5. **Every `setup-node` pinned Node 20, which went end-of-life on 2026-04-30.** Two frontend test files fail on it — one because MSW's Node interceptor never settles a `multipart/form-data` request on Node 20 *or* 22, one because of a genuinely ambiguous query that only Node 20 was fast enough to expose. Node is now declared once in `.nvmrc` (24) and read by `node-version-file`. See `docs/audit/BASELINE.md` §12d; the full suite is verified green on Linux + Node 24, which is the first CI-equivalent green the frontend suite has ever had.

Once 1 and 2 were fixed the workflows ran for the first time (run #55): **Documentation integrity and Backend suite on MySQL passed**, three jobs failed. Those three were real — a stale `phpstan-baseline.neon` entry, `tsc` needing `.next/types` that only exists after a build, and genuine OpenAPI drift.

**A correction, recorded rather than quietly fixed:** the backend failure was attributed to the stale baseline entry. That was inferred from a local *native* PHPStan run, never from the CI log. Because of cause 3 above, PHPStan never ran in CI at all, so the baseline error cannot have been what CI reported. Both defects were real and both needed fixing; the attribution was wrong.

The lesson worth keeping: this file twice told readers to treat CI as *probably fine but unconfirmed*. It was not fine. **Read the Actions tab rather than reasoning about it** — the whole reason the workflows exist is to tell you something you do not already know. And when it fails, read *its* log rather than reproducing locally and assuming the cause matches.

**Run #66 (2026-09-16, `1cf9083`) is the first fully green run** — Backend,
Backend suite on MySQL, Frontend, Documentation integrity and API contract all
passing together, 51 runs after the first push. Treat that as a starting line,
not a finish: five separate structural defects had to be fixed before a single
gate executed, and every one of them was invisible from the working tree.

### 25e. CI runs the host's PHP, locks stay installable locally — 2026-11-03

Until 2026-11-03 every CI job ran PHP 8.2 while the host runs 8.3.35, so the
suite never ran on the PHP that serves production. Only `release.yml`, which
builds `vendor/`, used 8.3. Every job now uses 8.3.

The local XAMPP is PHP 8.2.12, and nothing stopped a lock built on 8.3 (by CI,
by Dependabot, or by a developer on a newer PHP) from requiring 8.3. It
happened: Dependabot's laravel/pint 1.32.1 (#545) needs `^8.3.0`, and every
PHP check failed on 8.2. `composer.json` now sets `config.platform.php` to
`8.2.12`, so Composer resolves for the oldest PHP the project runs on. Raise
it when the local PHP moves to 8.3, which Laravel 13 (#522) needs anyway.

**The local PHP moved to 8.3 on 2026-11-03.** XAMPP's `C:\xampp\php` is now the
official PHP 8.3.36 build (thread-safe, x64), with XAMPP's own `php.ini` and the
same 46 extensions; 8.2.12 is kept in `C:\xampp\php82` for rollback. The full
backend sweep passed on it first: 394 of 394 test classes collected, 4,622
tests. Every environment now runs 8.3, so `composer.json` requires `^8.3` and
pins the platform to `8.3.35`, the host's, the oldest of the three.

### 25f. A deploy without its migration — 2026-11-03

The release of #552 (`9ee5876`, built 15:59 UTC) was deployed through Plesk Git
without the maintenance `migrate` that follows it. #552 added `plans.description_om`
and `plans.marketing_features_om`, and `PlanController::index` names both in its
column list, so from that deploy on `GET https://www.ethr.et/api/v1/plans` answered
`500 Server Error`. `/api/v1/health` stayed `healthy` and `/api/v1/site-content`
answered 200 with every `_om` field null: a model attribute that is not there reads
as null, an explicit column list fails. Health does not catch it; the plans endpoint
does.

So Deploy and `migrate` are one step, never two separated by a pause, and the check
after a release is `release.json` showing the new commit **and**
`GET /api/v1/plans` answering 200. A Claude Code session cannot do either half: it
has no Plesk login and no `MAINTENANCE_TOKEN`, and no workflow can deploy (the only
Actions secrets are `ETHR_CRON_*`). It hands the owner the steps in
`docs/deployment/PLESK-GO-LIVE.md` → *Every release after this*, and checks the result.

### 25g. A readiness score that depended on where it was asked — 2026-11-06

Building the platform console's tenant journey (`docs/operations/TENANT-JOURNEY.md`) meant scoring
readiness from the platform host, where no tenant is resolved. `ReadinessScorer` had only ever been
tested with a tenant resolved, and `EmployeeGaps::apply()` built its "has no bank account" test as
`whereDoesntHave('bankDetails')`. That subquery builds its own `EmployeeBankDetail` query, which carries the
tenant scope, and with no tenant resolved the scope is `0 = 1`. Nothing was ever found, so every
employee read as having no bank account and the payroll check `employees_have_bank` failed for every
organisation scored from the console. Measured by `TenantJourneyTest` ("reads the same readiness from
the platform host as from the tenant host"): 39 on the platform host against 43 on the tenant host for
the same data.

The subquery now drops the tenant scope; the relation is already keyed on the employee, who is
tenant-owned, and the tenant's own screens are unaffected. The lesson is the general one in
`CLAUDE.md` §4: a `whereHas` / `whereDoesntHave` on a scoped model carries the scope into its subquery,
so anything that can run without a tenant needs the parity test, not only the outer query.

### 25h. One live login per employee — 2026-11-09

A login is whose punches, payslips, salary and leave an account acts on. #670 refused a second
login on an employee in `StoreUserRequest` and `UserProvisioningService::provision()`, but
`users.employee_id` had no unique index. SSO and SCIM provisioning, the phone and in-person
accounts (`provisionWithoutContact()` checks nothing itself), linking an existing account, and two
requests racing past the same check could all still write one.

**Production was not measured.** The session had no database or admin access to `www.ethr.et`, so
whether duplicates exist there is unknown. The release therefore resolves rather than refuses:

- `2026_11_09_000001_unlink_second_logins_from_employees` keeps, for each employee, the account
  `employees.user_id` names (owner decision 2026-11-09; before #670 that column was set only when
  empty, so it names the first login), else the oldest. The others lose only `employee_id` and
  keep their account, role and sign-in; each unlink is an `audit_log` row,
  `user.employee_unlinked`, in its organisation, naming the employee and the account kept. A
  refusal would have stopped `migrate` and every later release's migration behind it on a host
  with no shell (§25f). `SELECT * FROM audit_log WHERE action = 'user.employee_unlinked'` after the
  deploy is the record of what it did.
- `2026_11_09_000002_make_users_employee_id_unique` adds `employee_id_active`, VIRTUAL,
  `CASE WHEN deleted_at IS NULL THEN employee_id ELSE NULL END`, unique as
  `users_live_employee_unique` — the `serial_number_active` pattern (§11h), because `User`
  soft-deletes and a plain index would let a deleted account block the employee's next login.
  Global, not per tenant: an employee id belongs to one tenant.

**Rehearsed on MariaDB 10.11.14**, the production engine, as the release runs it: `migrate:fresh`,
roll back these two, plant duplicates, `migrate`. One employee with three live logins and one
deleted, the record naming the second: the second kept the link, the first and third were unlinked,
the deleted one kept its link. One with two and no `user_id`: the older kept it. Three audit rows,
the duplicate query empty afterwards, the column `VIRTUAL GENERATED` with the expression above, a
second login refused with SQLSTATE 23000, and a new login after a deleted one accepted. The suite's
migration tests drop the index, which is DDL, so they run on SQLite only; this rehearsal is what
covers the other engine.

**The application had the same flaw one level up.** `StoreUserRequest::hasLogin()` and `provision()`
counted `employees.user_id` whatever it named, and `UserController::destroy()` soft-deletes without
clearing it, so an employee whose login was deleted could never be given another. Both now ask
`Employee::hasLogin()`: a live account linked by either side, in the employee's tenant.
`EmployeeLoginUniquenessTest` failed with the old check (422 where 201 was expected) and passes with
the new one.

Three existing tests gave one employee two live logins by pointing an HR account at an employee
who already had one (`EmploymentLetterTest`, `LeaveRecallTest`, `OrgHierarchyIsolationTest`). Each
meant "HR is this person"; each now deletes the person's own login first.

### 25i. Three findings from the 2026-11-09 review — fixed 2026-11-09

**Stored files kept the client's extension.** `FileStorageService::upload()` named a file
`ULID.<getClientOriginalExtension()>`. Flysystem's MIME detector treats `text/plain` as
inconclusive and falls back to the extension, so `x.html` with plain-text content — which
`VerifyFileContent` and `mimes:txt` both accept — was stored as `.html` and served back from
the signed `/api/files/...` route inline as `text/html`. Only the framework's sandbox CSP
stood between that and script on the API origin, and whether a Plesk host keeps that header
is unmeasured. The stored extension now comes from the detected MIME type
(`FileStorageService::extensionFor()`, anything unlisted is `.bin`), and
`HardenServedFiles` — global, because that route is outside the api group — answers every
`storage.*` response `attachment` with `nosniff`, which also covers files stored before
the change. `StoredFileTypeTest` pins both.

**Kiosk tokens were plaintext and never expired.** `kiosk_sessions.token` became
`token_hash` (SHA-256, as `api_keys.key_hash`), hashed in place by the migration so a
terminal in service keeps its token, and each session has `expires_at`
(`attendance.kiosk_session_days`, 90). `POST /kiosk-sessions/{id}/renew` gives another period
and keeps the token. Assigning `token` on the model stores only the hash and keeps the
plaintext on that instance for the one response that shows it. The token still lives in
the terminal's `localStorage`; the expiry bounds what a copy of it is worth, and moving it
is not done.

`KioskSyncController` skipped the `KioskCheckIn` switch. It still honours the design rule
that a punch captured while the feature was on is never discarded
(`FEATURE-CONTROL-CENTER-DESIGN.md` §6): `authenticate` issues no offline grant while the
feature is off, and sync refuses a punch with the feature off unless it carries a grant
this kiosk was issued; one whose time falls outside its grant is still recorded and
flagged, as with the feature on. **Residual, stated:** a grant issued before the switch
still admits punches dated after it, within the offline window
(`attendance.offline_max_age_days`); no record says when a feature went off, because the
off can come from the plan, the platform or an override. The branch's `isMethodEnabled('kiosk')` is now
checked for the whole batch as check-in does — `AttendanceEngine` already refused each
punch on it, so that half changed the response, not the outcome.

**Plan limits could be raced.** `PlanLimitService::withinLimit()` takes
`Cache::lock("plan-limit:employees:{tenant}")` around the count and the create, as
`PayrollEngine::reserve()` does; a writer that waits `LOCK_WAIT_SECONDS` without it gets a
409. Employee create, import commit, the migration workspace commit, SCIM and SSO
provisioning use it, and recruitment's hire takes the same lock through `serialised()`
because it checks the cap after a replay may already have returned. The transaction must
sit inside the lock: one still open when the lock is released hides its rows from the next
count. One test process cannot run two requests at once, so `PlanLimitTest` pins that the
create runs while the lock is held and that a writer without it is refused.

### 25j. Attendance proof harness: what was measured — 2026-11-10

Phase 0 of the attendance upgrade (tests and CI only, no behaviour change). Three things were
added, and each was measured before it was believed.

**Punches racing from separate processes** (`api/tests/Concurrency`, `gates.sh concurrency`,
CI job `attendance-concurrency` on MySQL 8.0.32). Every earlier duplicate test is one
process sending two punches in turn, which proves the rule and says nothing about a race.
This starts a PHP process per punch, holds them at a barrier and releases them together:
12 people, two methods each, for a check-in, a retry racing its original, and a check-out;
plus the lock's eight-second fail-open path.

- As the code stands: 4 passed, 140 assertions.
- With the lock taken out of `AttendanceEngine::serialised()`: all four red. Two live
  records for one person; the racing retry is answered with error 1062 on
  `attendance_records_tenant_id_idempotency_key_unique` rather than with its record; the
  second check-out is refused. That is what a punch that outlasts the lock's eight seconds
  can do. It was not changed here.
- **One false result on the way, kept because it looked like a product defect.** The first
  version of the child process re-pointed its database after the application had booted
  (`config()` and `DB::purge()`). The cache store kept the purged connection; its first use
  reconnected by name and closed the live connection in the middle of the punch's
  transaction, which then reported success and saved nothing. With the lock in place the
  first cache use is before the transaction, so that run was green for the wrong reason.
  The child now sets its environment before the application boots. A harness that changes
  a connection after boot is testing the harness.

**Method pairs and the paid day** (`CrossMethodDayTest`, `PayrollPeriodLockTest`). A day
opened by one method and closed by another is one record for five pairs; one arrival seen
by three methods and a late fourth is one live record; a resent punch is answered with its
own record for five methods. A device punch on an approved or paid day is recorded and the
stored entry is byte-identical, which pins the owner's decision of 2026-11-10 that such a
punch is accepted and reported, never refused.

**Browser journeys that read the database** (`src/e2e/attendance-payroll`,
`gates.sh e2e-attendance`, CI job `attendance-payroll`). They sign in to organisations of
their own (`E2eAttendanceSeeder`), drive the real stack, and assert on what the API reads
back. Six pass. Not yet written: the kiosk screen, the
offline phone and the refusals (unregistered phone, geofence, QR replay).

The sixth follows a month into pay (`month-to-payslip.spec.ts`), through the queue as
production runs it: a day the terminal reported five times is paid once; the overtime in
the calculation log is the overtime on that day's one record; a late arrival and a month's
absence are listed and, with deductions off, not taken; the finance user who processed the
run is refused its approval and the tenant admin gives it; a punch the terminal delivers
after the approval is recorded while the stored entry stays identical; and a manual entry
for that day is refused as `payroll-period-closed`. It passed on its first run, which is a
result too: nothing on that path needed fixing. It needs a queue worker on the same
database, and says so if the run never leaves `processing`.

**Found by the first journey: a vendor webhook punch is lost over real HTTP.** The
Hikvision, ZKTeco and Suprema webhook handlers in `DeviceController` find the device by its
token but never give the request that device's organisation as its context, where
`AdmsController` and `PullDeviceEventsJob` both do. The address the app gives an
administrator (`DeviceResource::webhook_url`, built on `APP_URL`) names no organisation and
a terminal cannot send `X-Tenant`. The engine's `Employee::findOrFail` then fails closed,
Laravel does not report a `ModelNotFoundException`, `DevicePunchRecorder::recordBatched`
swallows it, and the terminal is answered `{"status":"processed","count":0}` with nothing
recorded and nothing held as unmatched. Measured on the local stack with a host that names
no organisation; the production apex takes the same path through `ResolveTenant`, which was
read, not run. Every backend test of these handlers passes because `createTenant()` sets the
organisation in the test's own process.

**Fixed the same day**, by the owner's delegation, as its own commit: `resolveWebhookDevice()`
now sets the device's organisation as the request's context, as the ADMS handler does, and
the device's organisation wins over one the host happened to name. Pinned twice, at the two
levels that had each missed it: `DeviceWebhookTenantContextTest` clears what `createTenant()`
left in the process and posts to the apex (3 of 6 cases red before the fix: `count 0` for
ZKTeco and Suprema, 404 for Hikvision), and `device-webhook-address.spec.ts` posts over real
HTTP with no organisation anywhere in the request. The journeys' `devicePunch` sends none.
Not deployed: until it is, a terminal on a vendor webhook in production loses its punches.

**Also measured, not changed:** `GET /attendance/my-shift` answered `checked_in` with
`status_label: voided` thirty minutes after the person had checked out, because a merged
duplicate's voided row has a check-in and no check-out and the query does not leave voided
rows out. And when the later of two merged check-ins wins, the first method's entry in the
punch log stays on the voided row, so the live record's timeline names one method.

### 25k. National id and TIN in the audit log, in clear text — measured and fixed 2026-11-10

`employees.national_id` and `employees.tin` are `encrypted` casts: the column holds ciphertext
and reading the attribute decrypts it. `EmployeeController::update` built its audit record from
the model,

```php
$before = $employee->only(array_keys($data));
$employee->update($data);
AuditLog::record('employee.updated', $employee, ['before' => $before, 'after' => $employee->only(array_keys($data))]);
```

so every edit that named either field copied the old value and the new one into
`audit_log.payload` decrypted. `AuditLog::record()` masks nothing. The encryption at rest held
for the `employees` row and not for its history.

**Why it matters more than one more plaintext column.** The audit log is append-only
(Convention 5), so a value written there cannot be removed by the application. It is read
through `GET /audit-logs`, which asks for `settings.manage` and returns the payload as `data`,
and through the platform console's audit view; neither asks for `employee.viewFinancial`, the
permission that shows a TIN on the employee record. It was found while planning the reviewed
import (One employee identity, PR 5), which will change existing employees in bulk through the
same code.

**How long.** The `before` / `after` record dates from the first backend commit (`91e7acf666`,
2026-06-28), as does the encrypted TIN; `national_id` became an encrypted cast in `1511518552`
(2026-08-28).

**The fix.** `App\Support\EmployeeAuditMask` is applied to the `employee.updated` payload,
for `national_id` and `tin` only:

| Half | No value | A value |
|---|---|---|
| `before` | `null` | `[redacted]` |
| `after` | `null` | `[changed]` when it differs from the one before, `[unchanged]` when the form resent it |

Neither value, nor any part of one, is stored. "Set for the first time" and "cleared" stay
readable because an empty value stays `null`. Every other field is recorded as before,
`salary_cents` included: it is not encrypted, and the audit record is where a pay change is
meant to be read.

**The edit moved in the same change.** The body of `EmployeeController::update` is now
`App\Services\EmployeeUpdater::update($employee, $attributes, $actor)`: pay gate, relation
resolution, phone canonicalisation, the update, the audit record, the webhook. The controller
keeps authorization, validation and the response. `EmployeeUpdaterParityTest` makes the same
edit through `PUT /employees/{public_id}` and through the class and compares the row, the audit
record and the webhook delivery, so the reviewed import cannot drift from an ordinary edit.
The relation lookup moved to `EmployeeRelations::resolveIds()`, beside the map it reads.

**The other writers were read, and none leaks.**

| Writer | Audit action | Payload |
|---|---|---|
| `EmployeeController::store` | `employee.created` | `login_invited` only |
| `EmployeeImportController::commit` | `employee.import.committed` | the import key and four counts |
| `EmployeeTransitionService` | `employee.transitioned` | `from`, `to`, `reason` |
| `EmployeeBulkController` | `employee.bulk_updated` | department, branch and status, as public ids |
| `PersonnelActionService` | `employee.personnel_action*` | position, grade, department and branch by name, salary and step |
| `ProfileController::update` | `profile.updated` | phone, marital status, nationality (the self-service fields) |
| `ProfileUpdateRequestService` | `profile.update_request_*`, `profile.sensitive_change_requested` | field names, never values |

`AuditPayloadMaskingTest` reads the stored `payload` column, not the model, for the edit and
for create, import and transition.

**What this does not do.**

- **Rows already written are untouched.** The task was forward-only and the log is append-only.
  Whether production holds such rows is unmeasured: the session had no database access to
  `www.ethr.et`. `SELECT COUNT(*) FROM audit_log WHERE action = 'employee.updated' AND
  (payload LIKE '%"national_id"%' OR payload LIKE '%"tin"%')` counts the candidates; what to do
  with them is an owner decision, because the only remedy is editing an append-only table.
- **`AuditLog::record()` still masks nothing.** The mask is applied by the one writer that
  needs it. A new writer that puts a model's attributes in a payload leaks the same way, and no
  gate catches it.

A proposed TIN waiting for HR is not a second copy of this defect: `profile_update_requests`
holds it in `old_value` / `new_value`, both `encrypted` casts, and its audit records name the
field only.

### 25l. Staged people in clear text, and a list that could not be committed — fixed 2026-11-11

Two things read in the code while building the reviewed update of a matched employee (One
employee identity, PR 5). Neither was measured on production: the session has no database
access to `www.ethr.et`.

- **`migration_staging_rows.raw` held a person's details in clear text** for as long as the
  list was kept: name, e-mail, phone, and a national id when a row carried one. Thirty days
  from the last activity since 2026-11-10, seven before. The column was JSON; it is LONGTEXT
  and encrypted, with the new `changes` column (`App\Casts\EncryptedJson`). MariaDB's JSON is
  LONGTEXT with a `JSON_VALID` check, so the type had to change before ciphertext would
  store; run on scratch MariaDB, the check on `raw` is gone and the one on `candidates`
  remains. Rows written before stay as they are until rewritten or expired. `candidates`
  (existing employees' names and why they matched) is still clear text.
- **A staged list was committed in one request and one transaction.** Nothing bounded it but
  the 2,000-row limit on staging and the host's thirty seconds. It is now committed in
  slices of twelve seconds, fifty rows to a transaction (`StagedCommitSliceTest`). How long a
  thousand rows take on the host is still unmeasured.

### 25m. Two readers of one list — fixed 2026-11-11

Read in the code while making the import one staged review (One employee identity, PR 6).

- **A pasted list and an imported file gave the same column different meanings.** The guided
  setup's paste box had its own table of column names in the browser
  (`features/onboarding/v2/parse-people.ts`); the file import used
  `App\Support\EmployeeImportRow`. "Badge" and "Badge number" were an employee number in the
  first and a badge in the second, so the same sheet pasted and uploaded made two different
  records. `EmployeeImportRow` is now the only table, and `PeopleListReadTest` pins fourteen
  spellings.
- **Amharic column names were dropped by the file import.** `header()` kept `[a-z0-9]` and
  nothing else, so "ስም" became an empty key and the column was ignored. The file was then
  refused for having no `name` column, which at least was loud. The rule is Unicode-aware now.
- **A column the paste box did not recognise vanished without a word.** A sheet with
  "Salary (birr)" staged with no salaries and nothing said so. The reader now answers with
  the column names it did not use (`ignored`), and the screen shows them.
- **The employee import screen had no review.** A row that matched an existing employee was
  counted as `matched` and nothing it brought was kept; a row that only resembled one was,
  until PR 4, added as a second person. The screen is now the staged review. The endpoints
  behind the old screen remain for API callers and still have none.
- **The upload limit no longer applies to the screen.** A file is read in the browser and its
  cells are sent as JSON; nothing is uploaded, so the host's `upload_max_filesize` does not
  bound it and its `post_max_size` does. The screen refuses a file over 5 MB before reading
  it. How large a list's JSON is at 2,000 people, and whether that fits the host's
  `post_max_size`, is unmeasured.

### 25n. A release that adds a route answered 404 until `optimize` — measured 2026-11-15

After v2026.11.15.1 (#731, which added `POST /api/v1/onboarding/migration/batches/{batch}/stage`),
production answered `GET .../batches/X/stage` with 404 while `.../commit` answered 405: the route
cache `bootstrap/cache/routes-v7.php` predated the release, and the gitignored cache is never
replaced by a Plesk Git deploy. Only `maintenance/optimize` fixed it, and only the owner holds that
token. `OperationsStatusService` already reported `route_cache_stale`; nothing acted on it.
`App\Support\StaleReleaseCaches` (called from `bootstrap/app.php`) now drops a config or route cache
older than `release.json`'s `built_at`, and the next `/cron/schedule` tick rebuilds both
(`recache` in its response). It shares the ops page's blind spot: a cache built after CI but before
Plesk deploys is not seen as stale. `packages.php`, `services.php` and `migrate` are out of scope.

**Google Drive fallback for off-host backups (2026-11-15).** `BackupService::offHostTargets()` orders destinations (primary S3, then Google Drive), `copyOffHost()` falls back on failure and records `destination` and `fell_back` in the manifest, each destination has its own archive key, and `BackupHealth` reports `off_host_fell_back`. The Drive adapter is a custom Flysystem adapter over Google's REST API (no composer package), `drive.file` scope only, OAuth return through the console page. Proven against `Http::fake` and a scratch MariaDB migration; **not proven against real Google** until the owner connects an account and the first nightly copy lands. See `docs/deployment/BACKUP-RESTORE.md`.

### 25o. One organisation's invitations could use every organisation's mail day — fixed 2026-11-16

Invitations are sent at 30 a minute, so 500 take about 17 minutes and use the whole default
`mail.daily_cap` of 500. The activation email is essential mail, so `MailBudget` never holds it,
while past 60% of the cap bulk mail is held for everyone and past 90% other non-essential mail is
too. One organisation inviting its list therefore starved every other organisation's mail for the
day. Email invitations now have two shares of the cap (`config/invitations.php`):
`email_org_share` 20% per organisation (100 a day) and `email_share` 40% for all organisations
together (200 a day). Two organisations at 100 each leave 300 of the day for everything else, and a
500-person organisation is invited over 5 days. What does not fit stays `queued` with a future
`invitation_sends.held_until` and goes out at 08:00 Addis Ababa on the first day with room; reminders
skip anyone still held. Pinned by `tests/Feature/User/InvitationsTest.php`, "the daily ceiling". The
platform share is a cache counter (`MailBudget::invitationsToday`), so if the cache fails only the
per-organisation ceiling holds. The rule is in `docs/EMPLOYEE-INVITATIONS-PLAN.md`, "A daily ceiling
per organisation". Two limits are known and accepted: the platform share is first come, first served, so an
organisation held for it is held again (never failed) on a day other organisations fill before
08:00; and a share of 0 still lets one invitation a day through, so a ceiling is lifted with a share
of 100 or a cap of 0. A held invitation that has fallen due is not queued or reminded a second time
while it waits for the queue, and a queued row due more than three days ago has no live job and
uses no room (`InvitationSend::scopeHeldAndUnsent`, `EmailInvitationCeiling::ABANDONED_AFTER_DAYS`).

### 25p. Held badges had a number and no name — measured 2026-11-17, changed the same day

Measured on production on 2026-11-17: the Habru woreda organisation's one Hikvision terminal, in push
mode, had sent punches for **83** device user numbers (R011, T022, Trans005, "66", "1" and others) that
match no employee, **24,501** punches held under Unrecognised badges at 00:01Z and growing, against
**3,927** employees, none of whom carries a terminal number. An employee search for "R011" finds nobody.
ETHR kept only the number from each event, so nobody could tell from the card who R011 is, although a
Hikvision `AccessControllerEvent` carries the enrolled person's `name` beside `employeeNoString`.

The name is now kept (`HikvisionEvent::personName`, `TerminalNames::note` into
`device_enrollment_snapshots`, no schema change) and shown on the card to anyone with `attendance.manage`,
with the current employees the name could be: the words of the terminal's name must begin, or be begun
by, the employee's words in the same order from the first, a one-word name suggests nobody, and so does a name more than five
people fit. The resolver also receives the name, so a number that equals some employee's code while the
names share no word is "probable", not "matched". Nothing is assigned automatically. Pinned by
`tests/Feature/Device/HeldBadgeNameTest.php`.

**Not yet observed:** whether Habru's terminal sends names at all. A terminal whose users were enrolled
without names sends none, and the card is then as it was. The first look at the card after this change is
live is what settles it.

### 25q. Presence checks: the middle of the working day — built 2026-11-18

Until now ETHR proved the two ends of a day (geofence, registered phone, selfie, liveness, risk score,
the daily buddy and grace-edge scan) and observed nothing between them. An organisation may now switch
on **presence checks** (`attendance_settings.presence_checks_per_shift`, 0 to 3, 0 the default, branch
overridable): at an unpredictable moment, up to that many times a shift, a checked-in office employee
with a place on the map and a push subscription is sent "Confirm you are at work" and has 15 minutes
(`AttendanceRules::PRESENCE_RESPONSE_MINUTES`) to answer from the phone. The design and its limits are
in `docs/ATTENDANCE-PIPELINE.md`, "Presence checks".

What was built, in the two halves:

- **Backend** (commits `9dd3ab7c65`, `932f6dea89`): `PresenceChecks` derives the times from the record
  id under the app key and stores none; the five-minute `PushPunchRemindersCommand` pass sends them and
  expires the unanswered; `POST /attendance/presence/confirm` answers the caller's own latest check;
  the table `attendance_presence_checks`; an answer from outside files the existing `outside_geofence`
  with punch `presence`; `AttendancePatternScan` files `presence_pattern`; `AttendanceHealth` reports
  `presence_unreachable`. Pest: `tests/Feature/Attendance/PresenceChecksTest.php`, **50 passed (546
  assertions)** in a run on 2026-11-18.
- **Phone and admin** (this change): a `PresenceCard` above the punch button on `/attendance/mobile`
  using the page's own fix, passkey signer and offline state; one notice per check elsewhere in the
  app (`punch-reminders.tsx`); the notification switch shows when checks are on even where shift
  reminders are not allowed; the settings select, the branch override, the setup line, and the
  integrity page's wording for the presence flag, `presence_pattern` and `kiosk_wrong_person` (which
  fell to its raw type string until now). en, am, om.
- **A deliberate behaviour change.** Rejecting an integrity flag voids the day's record only when the
  flag's `punch` is `check_in`, `check_out` or `day` (`AttendanceIntegrityFlag::VOIDING_PUNCHES`).
  Before this, rejecting a `pattern` flag such as `buddy_pattern` or `grace_edge` voided whichever day
  the pattern was attached to. For `presence` and `pattern` flags the screen says "Excused" and "Not
  excused" and the decision is recorded and audited only.
- **Browser journey** `src/e2e/attendance-payroll/presence-check.spec.ts`, with a local-and-testing-only
  `php artisan e2e:plant-presence-check` (a check lives 15 minutes and is sent at a derived time, so a
  journey plants the row the push would have made) and a new seeded person, ATT-0005 at an Annex branch
  on the map, in `E2eAttendanceSeeder`. **Written and compiled, not run**: it needs the full stack and
  `queue:work`. `tests/Feature/Attendance/E2ePlantPresenceCheckCommandTest.php`: 3 passed.

Measured in the runs for this change (2026-11-18, local): `tsc --noEmit` on `src` clean; the e2e files
type-check clean under an ad-hoc tsconfig that includes them (the project's tsconfig excludes `e2e`);
ESLint clean on the touched frontend directories and the two e2e files; `scripts/i18n-check.js` OK at
7,715 keys in en, am and om. New Vitest files: `presence-card.test.tsx` 13, `presence-notice.test.tsx`
3, `attendance-presence-settings.test.tsx` 2, plus 5 added to `attendance-integrity-page.test.tsx` and 4
to `mobile-punch-screen.test.tsx`, all passing. Pint passes on the new PHP; PHPStan on the seeder
reports one error at `E2eAttendanceSeeder.php:126` (`$this->command?->info`, nullsafe on a non-nullable
type) that is not from this change.

**Not measured:** any of it on a real phone or real push service; the journey; the 360 px layout in a
browser (the card uses the page's `max-w-md` column and full-width buttons, unchecked by eye);
whether staff on Habru-style terminal-only sites are reached (they are not, by design).

### 25r. A two-session day made two records and a conflict — measured 2026-11-18, changed the same day

Measured on production on 2026-11-18, by replaying the held punches of one Habru woreda badge (R004, one
person) in order: **138 records over 92 days** where there are at most 92, **46 flagged conflicts**, and
**36 records with no check-out**. The office works a morning and an afternoon session; its Hikvision terminal
sends check-in 08:50, check-out 12:05, check-in 13:55, check-out 17:00. `findOpenRecord` never returns a closed
record, so the 13:55 check-in made a second record for the date and `ConflictResolver::resolve` flagged it
`MULTI_SOURCE_FAR`, even for one source. The morning record was `early_leave`, the afternoon one "late by
hours", and every reader that assumes one record a day (timeline, dashboards, reports, reconciliation) was
wrong with it. Five more matched badges were held back until this was fixed.

The rule now in force, for every organisation with no setting (`AttendanceEngine::rejoinDay`,
`AttendanceRules::MAX_BREAK_MINUTES`): a **live** check-in reopens the person's latest closed, non-voided
record **of the same work day** when its check-out is earlier than the check-in, the gap is **at most 180
minutes**, the check-in is **before the record's shift end** (no shift: the gap alone decides), and the day is
not in an approved or paid payroll run. The old check-out becomes a `breaks` `out` entry and the return an `in`
entry (the shape `processBreak` writes), each with its idempotency key, so a terminal's resend of the morning's
check-out is still a duplicate and does not close the reopened day. An `early_leave` set by that check-out goes
back to `present`; `late` stays `late`; the last check-out rates early leave as it always did. The return is
logged `rejoined`, audited `attendance.day_rejoined`, announced as `attendance.checked_in`, and answered
`resumed` ("Welcome back").

Unchanged: `ConflictResolver` and its 5-minute window, `processBreak`, manual and imported entries, a return
after the shift's end or after more than 180 minutes (a second session, flagged as before), and worked minutes,
which still subtract the shift's fixed `break_minutes` once per record (owner decision 2026-11-18): the measured
gap is stored, not paid. Days already recorded as two records stay two until they are joined from the
Conflicts page (a separate change). Pinned by `tests/Feature/Attendance/RejoinSplitDayTest.php`.

**Addendum, the same day: joining the days already recorded as two.** Resolving a conflict as `merged` used to
change no record. For a pair that is a split day it now joins them (`SplitDayJoiner`): same employee and same
`date`, neither record void, the earlier one closed, the later one opened strictly after that check-out and not
closed before it opened. The earlier record is kept whichever the conflict calls A. Its check-out becomes a
`breaks` `out` entry and the later check-in an `in` entry, each carrying its key, place and selfie (the shape
`rejoinDay` writes, so `findByRejoinKey`, `IntegrityInspector` and `PhotoRetention` need no change); the later
record's check-out, key, place and selfie become the day's; the punch logs are combined in time order; the later
record is voided `conflict_joined`; status is rated again by `AttendanceEngine::reclassify`. Any other `merged`
pair still changes no record, and a day paid in an approved run is refused with the same 422 as `keep_a`.
`POST /api/v1/attendance/conflicts/join` does it for a list of conflicts (up to 200) or for every pending one of a
person, in slices of 12 seconds with a cursor (`after`, `next_after`), and names each one it left with a reason
(`not_split_day`, `payroll_locked`, `not_pending`, `not_found`). Audited as `attendance.split_day_joined`. No
migration. Pinned by `tests/Feature/Attendance/JoinSplitDayTest.php`.
### 25s. The frontend against Vercel's Web Interface Guidelines — read 2026-11-18

Every frontend source file (721 under `src/src`, tests and the generated client excluded) was read
against the 17 sections of Vercel's Web Interface Guidelines (`command.md`, fetched 2026-11-18): a
regex sweep produced 1,881 candidate lines in 302 files, nine area readers confirmed or rejected each
one and read for the rules a regex cannot see, the lead re-read every surviving line, and twelve
claims were checked in a browser on the local stack. **46 deduplicated findings: 0 S1, 8 S2, 23 S3,
15 S4**, in [`WEB-INTERFACE-GUIDELINES-2026-11-18.md`](WEB-INTERFACE-GUIDELINES-2026-11-18.md),
with a twelve-PR fix plan. Nothing was changed.

Three measurements worth keeping here because they correct what the code claims about itself:

- The overlay animation classes in `components/ui/{dialog,sheet,select,dropdown-menu,popover,tooltip}.tsx`
  (`animate-in`, `fade-in-0`, `zoom-in-95`, `slide-in-from-*`) come from `tw-animate-css`, which is
  not installed; no loaded stylesheet rule matches them (0 of the 45 keyframes on the page). Every
  dialog, sheet, select and menu has appeared with no transition since the primitives were added.
- Tailwind v4's `dark:` variant is the OS media query unless `@custom-variant dark` is declared, and
  `globals.css` declares none while the theme is the `.dark` class. With the app forced dark and the
  OS emulated light, `fill-muted dark:fill-background` computed to `--muted`. Four sites are affected.
- lucide-react 1.66 sets `aria-hidden="true"` on every icon (107 of 107 on the dashboard), so the
  "icon without aria-hidden" class of finding, which three readers raised about 300 times, is not a
  defect in this codebase.

The two readings most likely to be re-found by accident: the shared form hook `useZodForm` has 23
callers (an earlier exploration said none; the callers destructure with a generic, so a grep for
`useZodForm(` misses them), and `useQueryTab` reads `?tab=` but never writes it (9 pages).

### 25t. Held punches waited for a click on every badge — measured 2026-11-19, changed the same day

A badge's next punch recorded itself once HR wrote its number on an employee (`DevicePunchRecorder::employee`), but the punches already held stayed held until someone pressed Assign on that badge: an organisation with 80 held badges meant 80 clicks. `UnmatchedPunches::recordMatched`, queued by `RecordHeldPunchesJob` from the `held-punches-auto-record` schedule entry (every five minutes, 200 badges a run, drawn at random so a badge that never acts cannot crowd out the rest), now replays them when the badge's verdict is `matched` with the terminal's own name, the same verdict the card shows (`UnmatchedPunches::verdict`), and the person has not left. A name alone, two holders, a differing name, a leaver and a number a person confirmed for someone else are left held. Review the same day found the first build wrong where a mapping existed: the resolver returns a match for any mapping with no scoring, so the sweep would have finished a replay a person stopped on purpose, and recorded for the mapped person while the number was written on someone else. `UnmatchedPunches::recordsItself` now also requires that no person has replayed a punch of the badge (rows `replayed` or `refused` with `resolved_by`) and that the number and name, scored with the mapping set aside, name the same person (a person-confirmed mapping also passes when no other current employee scores). The sweep query evaluated its two EXISTS per held punch and wrapped columns in `LOWER()`: on SQLite with 15,000 held punches over 80 badges and 4,000 employees it took 31.9 s a call; grouped per badge first, using `employee_code_normalized`, it takes 0.16 s (best of three, throwaway script). No new tenant bypass: the sweep reads with `DB::table`, every raw fragment ties rows on `tenant_id`, and the job states its tenant as a required `readonly int`. Tests: `tests/Feature/Device/HeldBadgeAutoRecordTest.php`.

### 25u. A queued job's audit entry carried the person whose page drained the queue — measured 2026-11-19, changed the same day

On production (release v2026.11.19.6, QA Audit organisation) the entry `device.held_punches_auto_recorded`, written by `UnmatchedPunches::recordMatched` from `RecordHeldPunchesJob`, carried the user, IP address and browser of a signed-in person who had done nothing: their page request drained the queue. Cause: `RunBackgroundWorkAfterResponse` runs `CronRunner::schedule()` and `queue()` inside `terminate()` of an ordinary request, and `AuditLog::record()` read `auth()->user()`, `Request::ip()` and `Request::userAgent()`, the only place under the models, services, jobs, observers, listeners and notifications that reads the signed-in user. The drained job can belong to another organisation, so one organisation's person and browser could land in another's audit log. Fix: `App\Support\BackgroundWork` marks the stretch, `CronRunner::exclusively()` runs every schedule and queue run inside it (both the after-response and the `/cron/*` callers), and `AuditLog::record()` writes no user, address or browser while it is active; the tenant resolution from the auditable is unchanged. `ip_address` and `user_agent` were already nullable, and the audit list and CSV already print a dash for a missing user or address. Existing rows were not rewritten. Tests: `tests/Feature/Audit/BackgroundWorkAttributionTest.php`, including one that drains a real `database` queue through `CronRunner` while signed in. The run is in `QA-PRODUCTION-2026-11-19-dev-074-log.md`.

### 25v. A mistyped badge number recorded on the wrong person — closed 2026-11-19, the day #803 went live

The first automatic-recording rule (§25t) needed the number to name one current person and only demoted the badge when the terminal's name shared no word with that person. A terminal that sent no name therefore recorded a mistyped number, written on one employee, onto that employee within five minutes, with no undo. The rule now has a fourth condition: the terminal has stored a name for the badge, and `TerminalNames::lookalikes()` returns exactly that one employee, so the number and the name, two independent things, must name the same single person. Two holders of the number stay held even when the terminal's name agrees with one of them (the resolver's name bonus can break that tie, so `recordsItself()` counts the holders itself). A missing name, a one-word name, a name two people fit and a name that fits someone else leave the punches for a click; this applies to a mapping a person confirmed as well. `lookalikes()` is reused as it is (two words or more, matched from the first word in order, nobody when more than five fit); there is no second name comparison. `sweepCandidates()` lists only badges with a stored name, so a badge with none is not queued every five minutes for nothing.

### 25w. Payroll paid today's salary for any period: found 2026-11-20, changed the same day

`PayrollEngine::computeEntry` read `employees.salary_cents` as it was when the job ran. Voiding and reprocessing October in December paid October at December's salary, a raise back-dated into a month was never paid for that month, a raise scheduled for a period's last day was missed by a run made before the hourly job applied it, and a future-dated contract reached payroll only when the employee's own salary was 0. Fix: the table `employee_salary_history` (employee, salary, effective date, source, source id) is written by one writer, the `Employee` model's `created` and `updated` hooks, which learn the date and source from `App\Support\SalaryChangeContext` (a stack restored in `finally`, so a date cannot leak into the next save). The dated writers say when: a personnel action applied now uses its effective date, a scheduled action writes its row when it is recorded (`applyDue()` writes none, `cancel()` deletes it), a contract that has started uses its start date, a contract not yet started writes a future row and leaves the column alone (ending it before it starts deletes the row), an import is dated at the row's hire date, and anything else is dated today in the organisation's zone. `App\Services\Payroll\SalaryInForce` reads the row with the latest effective date on or before the period's last day, from the eager-loaded relation, so a run costs one query a chunk and not one a person. One salary pays the whole period; a change inside it is not split by days, and the entry's calculation log (version 1.9) says `salary_source` (`history`, `employee` or `contract`, with the row's source and date for `history`) and `salary_changed_in_period`. A run with no history row reads the column, then the contract, as before. `approve` refuses with a 422 (`inputs-changed-since-processed`) when a salary row dated on or before the period's end was recorded after the run was processed, for someone the run paid. The history row of an employee created without a salary is not written, so an employee zeroed through the query builder keeps the row from before.

What the backfill cannot see: a salary edited directly before this release was never dated. Each employee gets a row at the hire date (the first applied action's `from`, else the current salary), a row per applied permanent salary action and per pending one, and one row for the migration day when the current salary differs from where that trail lands. A month reprocessed later can therefore read a salary that was edited without an action.

Read live and deliberately left alone: allowance rules, loan status and balance, cost-sharing, and `hire_date`. Arrears and recoveries for a change dated into a month already paid are not calculated; the accountant has not ruled on how arrears are taxed (`payroll/ACCOUNTANT-SIGN-OFF.md` §4 row 14). No new tenant bypass: the history rows are written with the employee's own `tenant_id` and read with `tenant_id` and `employee_id` stated. Tests: `tests/Feature/Payroll/SalaryInForceTest.php`, `tests/Feature/Employee/SalaryHistoryTest.php`, `tests/Feature/Migrations/SalaryHistoryBackfillTest.php`.

Second review of §25w, 2026-11-20. Rows carry `superseded_by`: `SalaryHistoryWriter` is the only inserter, and a change dated on or before today replaces every earlier-recorded, later-dated row up to today (an edit on 20 November and a promotion recorded on 3 December for 15 November leave the promotion in force); a row dated after today is a plan and replaces nothing. Every reader skips superseded rows. An employee with rows is paid the row in force on the period's last day, or nothing when none is in force, never today's column; only an employee with no rows reads the column. `PayrollEngine::approve` compares each entry's logged salary with `salaryFor()` under its lock and refuses a run whose figure moved (a raise added, cancelled or re-dated, a contract ended before it started), or whose leaving date moved so that the last day paid differs from the logged one or the person is no longer payable for the period (a date back-dated into the period, or before it; a date moved from one day after the period to another changes nothing), skipping entries calculated before log 1.9. The migration replays personnel actions, direct edits and contracts from the audit log in the order they were recorded, with "today" being the day each was recorded in the organisation's zone, and dates its one reconciliation row today, or the day before a due but unapplied action so that `applyDue()` still applies it. A direct salary edit may carry `salary_effective_date` (not after today, not before the hire date), so a mistyped salary can be corrected for a month already calculated. Every employee save is atomic with its history row. Superseding follows formality: a personnel action or a contract may replace any row, while an edit, import, hire or backfill row never replaces an action or a contract, so a casual back-dated edit cannot erase a formal promotion (the backfill replay applies the same rule, though an audit edit is dated the day it was made and so cannot reach back over an action anyway). Approval also refuses a 1.9 run when someone the run should pay (the same payable people, no subset, a salary above zero through `salaryFor()`) has no entry in it, such as a person hired or back-dated into the period after the run was calculated; a run with no 1.9 entry is not judged.

- A salary changed by hand in the database (phpMyAdmin or SQL) is ignored by payroll and reverted by the hourly sync within an hour. Change it through the application.
- Deploy window: until `migrate` runs, an employee create or edit with a salary, a personnel action, a payroll run, a preview and an approval return 500. Deploy and migrate are one step.
- There is no direct salary edit on the employee page, so `salary_effective_date` is reachable through the API only; HR changes pay through personnel actions.

### 25x. A committed list could not be undone — measured 2026-11-20, changed the same day

On 2026-11-18 a list of 167 people was brought into a customer organisation a second time and every one who already existed was added again. #798 now holds a same-name row for review, but nothing could take back a list already committed: read in code on 2026-11-20, `DELETE /migration/batches/{batch}` answers 409 once a list is `committing` or `committed`, and a staged row chosen as "create" did not say whether it made the person or only linked to someone who appeared between the review and the commit, since both wrote `resolved_employee_id` and `processed_at`. Changed: `GET` and `POST /migration/batches/{batch}/undo` (`ListUndo`, `employee.delete`, a preview and then an explicit `confirm`, 50 people to a transaction under the list's row lock, about 12 seconds a request, the `migration-commit` limit) archive, with the ordinary soft delete, only people the list created who are not archived, who have not been used since (`AdditionUse`: attendance, sign-in, payroll, leave, overtime, documents, HR records, being in charge of someone current, an assignment) and who are within the caller's reach; a person only matched or merged is never touched and no merged field is reverted. A commit now records `migration_staging_rows.created_employee` (true made, false linked, null otherwise), and `migration_batches.undone_at` and `undo_totals` hold the state; the migration is three nullable columns and backfills nothing. For a list committed before the column existed, the people are derived: created not before the list was staged and not after their row was processed, with `created_via` equal to the list's route or null. That set contains every person the list really made, because a person it made satisfies all three conditions, and may contain more; the list's own `totals.created` then decides: when the people established are no more than it, the set is exact, and when they are more some were only linked and cannot be told apart, so none of them is archived and each is listed as kept with `unsure_origin`. The derivation is therefore safe against archiving someone the list did not make, by construction, and its weakness is the other way: it can decline to archive. It is not proof against a `totals.created` that is itself wrong, which nothing here checks. An unused invitation's account is set `inactive`, its tokens deleted and its code revoked; each person archived is audited `employee.deleted`, and one `migration.undone` is written by the request that finishes, only when something was archived since the last. No new tenant-scope bypass: every query states `tenant_id` (`AdditionUse` reads by table, the ones through a login take the ids from users read with `tenant_id` stated), and the preview asks the database the same number of questions for three people as for thirty. Verified by tests: `tests/Feature/Migration/UndoListTest.php` (archive and restore, a merged and a linked person left alone, each kind of use, an unused login closed, derivation of an old list including the case it must refuse, permissions and 404 across organisations, a second press writing nothing, slices, the query count, the 200-name cap). Not verified: the derivation against production data (no committed list from before 2026-11-20 was read), the Amharic and Afaan Oromoo wording (not read by a native speaker), and the screen on production. Retention bounds it: a list is deleted 30 days after its last activity (`MigrationBatch::RETENTION_DAYS`) and its record of who it created goes with it, so an undo exists only inside that window; no screen lists archived employees, and a restore does not put back the terminal enrolment or registered phones an archive removed. The migration was run on a scratch MariaDB 10.4.32 database before merging: all 172 migrations ran with the new one last, it rolled back alone and ran again, with no SQL error; only the migration was run there, so the undo's row locks have not been exercised on MariaDB (SQLite, which the suite uses, compiles `lockForUpdate` to nothing). The cases are STG-051 to STG-054 in the production pack.

**2026-11-21 follow-up.** The undo was seen working on production, in the QA organisation, with a made-up list of three. Afterwards three things on the committed screen were corrected: the hire-date warning counted people the undo had archived (`WorkforceMigrationService::hireDatesDefaulted` now counts only a created person who is still an employee), the sign-in card said everyone brought in could already sign in when they were archived (it now says the additions were undone, `migration_logins.none_undone`), and the confirmation before a list is added said nothing could be undone (for a viewer who may delete employees it now says the added people can be archived again, `setup2.commit_confirm_desc_undoable`).

### 25y. A punch the engine would not take was purged unseen — found 2026-11-20, fixed the same day (PR 1 of the biometric upgrade)

Six findings from one read of the device path at `ce7ce36788`, closed together:

- **F1, a failed inbox row was processed and purged.** `ProcessDeviceInboundPunchesJob` marked a refused or throwing row processed and `CleanupExpiredDataJob` deleted it after seven days: a leaver's punch, a check-out after an automatic check-out, any unexpected exception, vanished. Now the row keeps `raw`, gets `failed_at` and `failure`, is never purged, and is listed on the device page with Replay and Dismiss.
- **F2, a terminal clock ahead lost every punch.** More than ten minutes ahead is refused (`DevicePunchRecorder::record`) and, through F1, purged. The refusal is now the failure `clock_ahead`, and the punch is kept. Replay records it at the time the terminal stamped, and fixing the terminal's clock does not change that stamp, so the card asks first: a replay is right only when the time zone set for the terminal in ETHR was the thing that was wrong. If the terminal's own clock was wrong, the punch is dismissed and the right time entered by hand. No offset is applied here; PR 2 measures drift.
- **F3, a long key was a hard error.** `attendance_records.idempotency_key` is varchar(64), device keys went to 191, and production's `DB_CONNECTION=mysql` is strict. `DevicePunchKey::fit()` is the one choke point; a key of 64 or less is unchanged, so everything already recorded still dedupes.
- **F4, an event with no time was dated now.** A resend got a new key and recorded twice. It is now stored as `failure = no_time` with a key from the hash of the event, so a resend is the same row. This holds for Hikvision, ZKTeco and Suprema. A `no_time` row, and an ADMS line ETHR cannot read (`failure = unreadable`, with the terminal's own line as `raw`), cannot be replayed: the same row would fail again.
- **F5, `default` drained before `attendance`.** `QueueHealth::QUEUES` is now `attendance, default, notifications, exports` (pinned in `DevicePunchKeyTest`).
- **F6, three push paths ran the engine inside the request.** ZKTeco, Suprema and ADMS now go through the inbox like Hikvision.

Migration `2026_11_20_000001_add_quarantine_to_device_inbound_punches`: `public_id`, `raw`, `failed_at`, `failure`, `dismissed_at`, index `(tenant_id, failed_at)`. It is written to be run again after a timeout (`POST /maintenance/migrate` is held to 30 seconds): each add checks whether it is done, the `public_id` backfill works in transactions of 500 rows and only on rows still without one, and the unique index comes last. Rows that were failures before this change (processed, with an `error`: the old job wrote `error` only for a refusal, an exception or a row given up on) become `failure = error` and are kept, replayable from badge, time and type with no raw copy. `down()` gives the `tenant_id` foreign key an index of its own before it drops the composite one, which MySQL and MariaDB otherwise refuse (error 1553). Measured on the scratch MariaDB 10.4.32 (`ethr_device_inbox`) with 5,000 rows, 833 of them failures: up 7 s, down 0.3 s, up again 10 s, all 5,000 given a `public_id` and the 833 kept. That is about 1.5 to 2 ms a row, so a table past roughly 15,000 rows can need a second run. Deploy and `migrate` are one step.

**Measured drain.** 2,000 rows of one device (100 people, 20 punches each, all `auto`) drained by the job's own continuation in 18 runs and 70.8 s on SQLite, on a machine shared with other sessions: 100 records, 0 quarantined. A run is capped at 200 rows or four seconds, so the ceiling is set by the second cap, about 35 ms a row here. On production each run is one queue drain, so a 2,000-row backlog takes minutes, not seconds. The MySQL 8 figure is read from the CI log of `HikvisionInboxTest` (line `[inbox drain]`), and is not claimed here.

Tenant-bypass inventory unchanged at 207 call sites across 82 files: every new query states `tenant_id`.

### 25z. A change back-dated into a paid month left no record: closed 2026-11-21

§25w made a run pay the salary in force in its own period and made approval refuse a run whose inputs had moved. That covers a run not yet approved. A run already approved or paid is frozen, so a raise dated into it, a personnel action cancelled, a contract ended before it started, or a leaving date set for a month already paid changed nothing anyone could see, and nobody was told the month was now over or under paid. The owner decided there is no limit on how far back a change may reach; this record is what makes that safe.

`payroll_pay_differences` holds one row per released run and employee: `underpaid` or `overpaid`, gross and net, what was paid and what is due, the earliest date the changes reached, and a `detail` with both sides' salary and leaving date. Status runs `pending` (flagged, no amount yet), `open` (waiting for finance), `settled` or `dismissed` (handled, kept as history), `superseded` (its run was voided). At most one live (`pending` or `open`) row exists per run and employee, enforced in `PayDifferenceRecorder::flag()` under a row lock on the run and the pair, not by an index, because MariaDB has no partial unique index.

What flags: `SalaryHistoryWriter::record()`, both places a history row is deleted (a scheduled personnel action cancelled, a contract ended before it started), and the `Employee` `updated` hook when `termination_date` changed (from the earlier of the old and new dates, so a date cleared on rehire counts from the old one). `flag()` states `tenant_id` itself, writes no audit row of its own, and does nothing for an employee with no released entry on or after the date. It queues `ComputePayDifferencesJob($tenantId, $employeeId)` after commit.

How the amount is found: `PayrollEngine::counterfactual($entry)` calculates the entry twice with today's rules and data, differing only in salary and leaving date. The paid side takes the logged `inputs.basic_salary_cents` and `inputs.termination_date`; the due side is the employee as now, and nothing when they are no longer payable for the period or have no salary in force. Because both sides use today's loans, allowances and attendance, a loan paid off since or an allowance rule changed since cancels out. It reuses `prepare()` and `computeEntry()` (which gained an optional salary override); a normal run is unchanged and writes through the same path as before. An entry that logged no salary is taken as stored. A difference of nothing in both gross and net deletes the live row, so a change that was put back leaves nothing.

What finance has already handled for that month is a sum, not a baseline: a row's amount is the difference as it stands today (due minus paid) less the gross and net of every `settled` and `dismissed` row for the pair. A second change after a settlement therefore records only the new delta, and anything that drifted between the two days is not counted twice. Voiding a run supersedes its live rows.

Approval gate: `PayrollController::approve` first works out up to 50 pending rows of the run's people inline, and refuses with `pay-differences-pending` if any remain, so it never counts a row whose amount is unknown. It then counts every open row of the organisation, leavers with no entry in the run included, and refuses with `pay-differences-unacknowledged` (a `pay_differences` count in the body) unless `acknowledged_pay_differences` equals it, as the pension exemptions do. Acknowledging changes no row: they stay open until settled or dismissed, so every later run asks again. The acknowledged count is in the `payroll.approved` audit payload. `GET /payroll/pay-differences` lists them (filters `status`, `employee`, `for_run`); `POST .../settle` and `.../dismiss` need a note, work only from `open`, and write an audit row each. Listing needs the ability that views payroll runs; settling and dismissing need the one that approves them.

`trail_rebuilt_at_release`: an entry calculated before log 1.9 read a salary trail the release migration rebuilt from the audit log, which could not see a direct edit made before the audit log recorded it. Its due side may therefore differ from what was really owed, and the flag says check it by hand. Every released entry is considered whatever its version.

Not done: no arrears or recovery is calculated and no money moves (the accountant has not ruled on how arrears are taxed, `payroll/ACCOUNTANT-SIGN-OFF.md` §4 row 14); there is no warning on the HR form at the moment a change is made that it reaches a paid month; the frontend does not show the list yet; a run voided and reprocessed does not carry a settled difference over to the new run, so a settlement paid outside the run is not netted from it.

Review fixes, 2026-11-21. (1) When nothing is due (no salary in force, or not due for the period), the paid side is the entry as stored, not a recalculation that today's loans could inflate. (2) The amount is a sum, as above. (3) Voiding a run that has `settled` rows is refused with `settled-pay-differences-unacknowledged` (a `settled_pay_differences` count) unless `acknowledged_settled_pay_differences` equals it; the engine counts under the run's lock and the void audit row records the acknowledged count. Settled rows stay settled. This stops a reprocess paying in full what finance already paid by hand; no money moves automatically. (4) A person is due for a past period when hired by its end and not left before its start, whatever their status or deleted state is today, so a person suspended since is not "due nothing". (5) Approval counts and inline-computes every open and pending difference of the organisation (inline cap 20 per request), because a leaver's overpayment has no entry in any later run; the engine recounts under its lock and refuses with `pay-differences-pending` or `pay-differences-unacknowledged` if the controller's count was stale. The list still filters `for_run`, which shows only those of people in that run. (6) Both sides of the counterfactual take the loan deduction and the cost-sharing rate and balance from the entry's own log (`loan_deductions` and `cost_sharing` steps), so both deduct as that month did; an entry whose log lacks those steps falls back to today's rows and its difference carries `net_is_estimate` (`detail` and the API resource). (8) `flag()` takes its row locks in run id order. (9) A row that cannot be worked out is reported, stays `pending` and does not stop the others; approval then answers `pay-differences-pending`. (10) The engine's `prepare()` is kept per run within one compute pass.

Second review fixes, 2026-11-21. (1) A row that cannot be worked out is marked `failed` (`detail.error` with the class and a clipped message, never a trace, and `detail.attempts`), is reported, and does not block approval: the gate counts open and failed together as the number to acknowledge and the 422 says how many could not be worked out (`pay_differences_failed`). A failed row can be dismissed with a note but not settled; a new flag for the pair makes it pending again; the list shows pending, open and failed by default. (2) A reprocess no longer pays a settled difference twice: the handled sum for a run and employee includes the settled and dismissed rows of every run in its `reprocessed_from_id` chain (followed with the tenant stated, at most 50), and approving a reprocess flags every person with such a row from the period start, so the double payment appears as an open overpayment the next approval must acknowledge. (3) When nothing was owed the net to recover is the stored gross less the stored income tax and employee pension, because a loan instalment or cost sharing drawn from that pay is a balance to reinstate, not money to recover; the stored amounts are in `detail.loan_deductions_cents` and `detail.cost_sharing_cents`. (4) A settled row is always subtracted; a dismissed row only when it points the same way as what is left, so a dismissed underpayment does not turn a reverted change into an overpayment, and a waived overpayment does not hide a later raise. (5) Settle and dismiss take the run's row lock before the difference row, as `flag()` and void do, and void counts settled rows with a locking read under the run lock. (6) The queued job fails when any row failed, so the queue retries once after 60 seconds, and the retry works failed rows again; the approval's inline compute never throws and leaves them failed. (7) A save of an employee that changes salary and leaving date flags once, from the earliest date, before it commits; outside a save (cancel, contract drop) `flag()` runs at once. (11) The inline compute stops at `RequestBudget::deadline()` after at least one row and leaves the rest pending, which refuses with `pay-differences-pending`; `net_is_estimate` is false when the entry's stored figures are the paid side and nothing is due.

Still not done: the cost-sharing and loan balances are not reinstated when a settled difference reverses a deduction (finance does that by hand from `detail`); no automatic arrears or recovery.

Warning at the moment of the change, 2026-11-21. Two items in the first "Not done" above are now done: the Pay differences tab on the payroll page lists them, and the HR forms warn before saving. `GET /employees/{employee}/paid-months?from=` answers how many released months a date reaches for one person, and the earliest and latest of them, from `PayDifferenceRecorder::releasedEntriesFrom()`, the same query `flagNow()` records from, so the warning and the record cannot disagree. It needs the ability to view the employee, states `tenant_id` on both tables and adds no tenant-scope bypass. A notice appears under the date, and nothing is refused, in the personnel action form when a new salary or a step is entered, the transition form for resigned, terminated and retired (the statuses `EmployeeTransitionService::LEAVING` sets a leaving date for), the contract form and the retirement form always, and a sanction that ends employment. A failed lookup says so in one muted line. The bulk action bar has no warning: it would ask once per person. Tests: `tests/Feature/Payroll/PaidMonthsLookupTest.php`, `src/src/test/paid-month-notice.test.tsx`.

### 25aa. The fixed lists were written out again at every use — measured 2026-11-21, changed the same day

Marital status was a literal list in five server files and two client ones, with two sets of label keys (`common.single` and `marital_status.single`) that gave different Amharic for the same word. Gender was a list in six server places and a hand-written `<SelectItem>` pair in the employee form, and the employee page showed the stored English word (`male`) to a reader in any language. The emergency-contact relationship was a select on the profile and free text on the HR tab. The locale lists were restated in two request classes although `Locales::rule()` exists.

Now `Gender`, `MaritalStatus`, `Relationship` and `EducationLevel` are enums beside `NationalityStatus`, validated with `Rule::enum()` in the employee, profile and leave-type requests (the import reads the same `values()`) and carried into `generated.ts` by Scramble. `src/src/lib/options/` holds one module per list and `OptionSelect` is the one control; `lib/options/contract.ts` makes a drift between the client list and the contract a compile error. Nothing saved is lost to a list: a stored value the list does not know is shown as written, and "Other" beside the relationship keeps what is typed (the server does not enforce `Relationship`, because rows written before it hold free text). `employee_education.level` is new, nullable and never backfilled; `degree` stays the free-text title.

Left as they were, on purpose: `UpdateProfilePreferencesRequest` and `UpdateOrganizationRequest` accept `ti`, `so` (and `sid`) as stored preferences, and the two lists differ by `sid`; that difference is not settled here. `StagedChanges::LOCALES` and `NotificationTemplates::LOCALES` are different questions (which languages a message has) and were not touched. **Needs a native reading:** the Amharic and Afaan Oromoo for the nine education levels and `relationship.other_specify`. The `common.single/married/divorced/widowed` keys are no longer used by the employee form and are left in the files.

### 25ab. Device health told less than it knew — found 2026-11-21, fixed the same day (PR 2 of the biometric upgrade)

Five findings from the Habru terminal's first weeks, numbered as the biometric review numbered them (F1-F6 are 25y's; F11, token storage, is PR 3's). The section is 25ab because 25z and 25aa were taken by open branches when this was written.

- **F7, an ADMS terminal with `auto_sync` on looked heard from for good, and a JSON-webhook terminal was never re-checked.** `SyncDevicesCommand` only settled the status of a Hikvision terminal with no address. An ADMS terminal was dispatched to `PullDeviceEventsJob`, whose empty pull moved `last_sync_at`, so silence never showed; a ZKTeco or Suprema terminal that only pushed stayed Online. `DeviceManager::receivesOnly()` is now true for Hikvision with no address, every `zkteco_adms` device, and a ZKTeco or Suprema device with no address, and every such device is only ever settled, whatever `auto_sync` says. The rule lives once, in `PushDeviceStatus` (`pending`, `online` under 15 minutes, `quiet` under 24 hours, `offline`); `HikvisionPushAdapter::statusFor()` and `settleStatus()` delegate to it. **Behaviour change:** an ADMS terminal was online for 10 minutes and is now online for 15 and `quiet` until 24 hours; its `auto_sync` off branch in the sync command is gone. Two adapter facts are kept narrow on purpose: `DeviceManager::adapter()` still sends only a Hikvision terminal to the push adapter (an ADMS terminal keeps the adapter that collects its commands), and `DeviceManager::hasNoRoster()` (receive-only, except ADMS, whose roster is what it last reported) is what the roster refusals and the resource's `receives_only` read.
- **F8, push paths wrote no counts, and duplicates were never counted.** `DeviceDayCounts`: received, recorded, held, duplicate, quarantined and waiting, per device, for the organisation's day, from `device_inbound_punches` and `unmatched_device_punches` with `tenant_id` stated on both sides of the join. A held punch's inbox row looks exactly like a recorded one (`finish()` stamps both), so held is read from the held table by `(device_id, idempotency_key)` and taken out of recorded. Duplicates are stored nowhere (`insertOrIgnore`), so every push path counts them, `device-counts:{device}:{Y-m-d}` for 48 hours, as accepted minus newly inserted; a store that was cleared reads low, never high. The counters live in the `signals` store (`HealthSignals`), the one a release's `optimize:clear` does not empty. One grouped query and one cache read per list page. Returned as `today` on the device resource and shown on the device page and the dashboard table. The last-refused-call trace is unchanged (one entry, seven days); what F8 named as missing was the counts.
- **F9, no clock warning for push terminals, and a late punch looked like a slow clock.** `DeviceClock::observe()` read the clock off punch times and discarded gaps over an hour. A punch a terminal kept through an outage arrives late and reads as a clock that is behind, so a punch can only ever prove a clock is **ahead**. The punch path now stores only an ahead reading, and never over a heartbeat reading taken in the last hour. `DeviceClock::observeHeartbeat()` reads the Hikvision heartbeat envelope's `dateTime` before the heartbeat is answered `ignored`, stores any offset (no cap: six hours is a terminal on Ethiopian time of day, years is the Ethiopian calendar), and records whether the heartbeat carried a time. A terminal whose heartbeat has none is "not measurable" on the page, never zero. A door event is not a heartbeat (`eventType`), since it can be buffered. The source of the reading (heartbeat, punch, heartbeat without a time) is kept in the signals store, not a column, so there is no migration. **Behaviour change:** a behind reading from a punch is no longer stored, and the 3600-second cap no longer applies to an ahead reading from a punch (the brief lifted it for heartbeats only), so a punch dated hours ahead now records how far ahead; it is still refused as `clock_ahead`. **Not done:** the plan said ADMS reports its own time. No request an ADMS terminal makes is known to carry its clock, so an ADMS terminal is measured by ahead punches only; nothing was invented.
- **F10, ADMS trusts an IP allowlist, and the refusal offered no fix.** `POST /devices/{device}/allowlist` adds the one address a refusal names (`device.update`; 422 for a non-address, a range, or a list already at 20; idempotent, and a repeat writes no audit entry; `device.allowlist_address_added` carries the device public id and the address). Offered beside both traces (`ip_not_allowed` from `WebhookRejections`, and the ADMS resolver's own `ip_not_allowlisted` entry), and clears the refusal it fixes. `PUT /devices/{device}` already lets an integration key set the allowlist, so this route widens nothing.
- **F12, payload shapes were reconstructed from documentation.** `HeartbeatCapture` keeps the last 20 non-event bodies per Hikvision device for 24 hours in the signals store, body only: the query string carries the token and is never kept. `GET /admin/devices/{devicePublicId}/capture` (platform operator, behind the console's MFA, audited as `platform.device_capture_exported`) exports a device's last seven days of inbox rows and those bodies through `DeviceCaptureRedactor`: names, badge, employee and card numbers, face and photo fields, tokens, device addresses and URL query strings become stable placeholders (`BADGE-1`, `PERSON-1`), nothing hashed, the idempotency key and the free-text error dropped, an unreadable ADMS line withheld whole. **What the export cannot hold:** the inbox clears `raw` once a row is handled, so it carries mostly rows still waiting or in quarantine, and the heartbeats. No real payload is committed with this change; fixtures from Habru are a separate step.

Review follow-ups to the same PR, one line each:

- **Review 1, ADMS page honesty.** The resource gains `pulled` (`! receivesOnly`; `receives_only` stays `hasNoRoster`). The detail page, the list card, the actions menu and the dashboard hide auto-sync, Pull and Import history when `pulled` is false, `POST /devices/{device}/pull` and `/import-history` answer 422 for such a device instead of queueing a job that returns at once, and the ADMS card says the terminal resends what it has not delivered.
- **Review 2, heartbeat capture throttled.** One body per device every five minutes (`device-heartbeats:last:{id}`), because the signals store is a file store and a terminal sends one every few seconds.
- **Review 3, access events captured.** PR 1 clears `raw` on success, so the last 20 access-event bodies per device are kept 24 hours under `device-events:{id}` (body only, `capRaw`), and the export returns them redacted as `events`.
- **Review 4, redactor keys anchored.** BADGE and PERSON match exact key names only, so `cardReaderNo`, `cardType`, `verifyNo`, `serialNo`, `attendanceStatus` and the rest survive; a redacted event still parses through `HikvisionEvent::fromNotification` with the same direction and time.
- **Review 5, wrong time zone.** A drift within two minutes of a whole number of hours, one to fourteen, other than the six-hour case, reads as a time zone set wrong (a terminal shipped on UTC+8 reads five hours ahead): "Set it to UTC+3 (East Africa)."

Tenant-bypass inventory 208 call sites across 83 files: the capture export finds one terminal by its public id across organisations, behind `admin.manage`, and reads its inbox with `tenant_id` and `device_id` stated.

**Not measured.** The backend suite on MariaDB, the counting query's plan on a table holding a week of a busy terminal's rows (handled rows are kept seven days and there is no index on `created_at`; the query narrows by `tenant_id` and `device_id` first), the browser journey `device-health-counts.spec.ts`, and any real terminal's heartbeat.

### 25ac. Each release erased the scheduler's catch-up marker: found 2026-11-20 (subsystem integration review finding 3), fixed 2026-11-21

`ethr:schedule-run` remembers when it last ran so that a late HTTP caller still runs what came due in the gap. It kept that time in the default cache store, which every release's `optimize:clear` empties. The first run after a deploy then found no marker, covered only its own minute, and skipped everything due since the last tick: the 01:00 backup, the monthly invoices, the holiday roll-forward. The marker now lives in the `signals` store through `HealthSignals::store()`, the file store nothing clears and the one the other health timestamps already use. **Upgrade path:** when the signals store has no marker, the command reads the old key from the default store once and writes only to the signals store, so the release that ships this does not drop a window itself. `ScheduleCatchUpCommandTest` flushes the default store between the marker and the run and expects a 01:00 task to still run (it failed against the old code), and a second test proves a marker left in the old place is honoured and then moved.

### 25ad. Overlapping attendance records paid overtime twice: found 2026-11-20 (subsystem integration review finding 2), fixed 2026-11-21

`attendance_records` has no unique (employee, date), and a duplicate is voided only when someone resolves its conflict, which never happens while conflict review is `off` (the default), so a device punch and a phone punch of one shift, or a resent batch, each paid the same overtime. `PayrollEngine::gatherOvertimeByType()` now passes the records through `OverlappingAttendance::skipped()`: among records whose `[check_in, check_out]` intervals strictly overlap (compared as timestamps across the whole Monday-to-Sunday window, so a shift past midnight counts, and a record ending exactly when the next starts does not, so a split day pays both), only the longest pays, the lowest id on a tie, and the rest add nothing to the buckets or to the daily and weekly limit counts. Groups are transitive. The rule needs no approval and holds in every reconciliation mode, and overtime worked is still never withheld for being unapproved or over a limit (Art. 68, as `AttendanceReconciliation` states). The overtime step of `calculation_log` gains `overlapping_records_skipped`, a list of `{record, kept, date}` for the period's own days, and the log version moves from 1.9 to 1.10 (two tests that pinned '1.9' were updated; the 1.9 comparisons for pay-difference trails still read 1.10 as newer). `tests/Unit/OverlappingAttendanceTest.php` covers the grouping rule and `tests/Feature/Payroll/OvertimeOverlapTest.php` covers a payslip with two records of one shift (it fails on the old code with 240 minutes against 120) and a split day.

### 25ae. The places and banks forms offer: one catalogue, loaded by the migration — built 2026-11-20

There was no list of Ethiopian regions, sub-cities, towns or banks anywhere in the code; every address field and every bank name was free text. `reference_items` (kind, code, parent code, three names, order, active flag) now holds them, read from `api/database/data/reference/` by `App\Support\Reference\ReferenceCatalogue` and served by `GET /api/v1/lookups`.

- **Loaded by the migration, re-synced by the seeder.** Deploy and `migrate` are one step; seeding is a separate call. A form that checks a code against these rows must never meet an empty table because that call was late (the failure class of §25f), so the migration makes the first load and `ReferenceDataSeeder` (in `ProductionSeeder`) re-syncs after a file changes. Both call `ReferenceCatalogue::sync()`, so they cannot drift.
- **Never regenerates.** Rows are matched by (kind, code); `public_id` is written on insert only (`PermissionSeeder` and `TaxBracketSeeder` rewrite theirs every run); a row that leaves the files is deactivated, never deleted. Pinned by `tests/Feature/Reference/ReferenceCatalogueTest.php` and `ProductionSeederTest`, which compares every `public_id` across a second run. Run on a fresh MariaDB: 121 rows, identical ids after `ProductionSeeder` and `ReferenceDataSeeder` (0 added, 0 updated).
- **Open for the owner, in this order:**
  1. A native reading of every Amharic and Afaan Oromoo name in the four data files (regions, 11 Addis Ababa sub-cities, 68 towns, 28 banks). They were written without a native reader. Afaan Oromoo uses Finfinnee for Addis Ababa (`docs/LOCALIZATION.md`).
  2. The bank list was compiled from public knowledge on 2026-11-20 and is **not** checked against the National Bank of Ethiopia register, which was not reachable as one authoritative list. Two banks were left out because it was unclear they had opened. A bank not listed is typed in, so nothing breaks.
  3. Lemi Kura is listed as the eleventh Addis Ababa sub-city from the 2020 city council restructuring; no source confirmed it is operating as one today.
  4. The town list is a curated set (regional capitals and the towns most organisations sit in), not a gazetteer; woredas and kebeles stay typed.
- **Not done in this change:** no form uses the picker yet. Branches, onboarding and bank details (PR 4) and the employee address block (PR 5) adopt it.

### 25af. The pick lists in the forms that already ask for a place or a bank — built 2026-11-21

PR 4 of the reference-data plan puts `ReferenceSelect` (§25z) into the forms that were free text: a branch's region and town, the organisation's bank and an employee's bank, the platform's payment bank, and the region on the onboarding step.

- **A code beside the text, never instead of it.** `branches.region_code` and `town_code`, `employee_bank_details.bank_code` and `platform_settings.bank_code` are nullable columns; the tenant setting `employer_bank_code` sits beside `employer_bank_name`. `city` and `bank_name` stay exactly as typed, no migration writes to a row, and no backfill guesses a code from text. A record with no code shows its text.
- **One rule, `App\Rules\ReferenceCode`.** A code must exist in the list for the kind the field names; a town or sub-city must belong to the region the same request sends. It accepts a code that has since been deactivated, so a record saved before an entry was retired is not refused on its next save; a new choice can only come from the active list the form shows. The message is Laravel's generic `validation.exists`, the same for an unknown code and a mismatched one.
- **A name typed without a code drops the old code.** Each write path that can change the text without the code (branch update, employee bank update, the organisation's settings, the platform settings, and an approved profile bank-name change) sets the code to null, so a code never describes a name it no longer matches. `tests/Feature/Reference/ReferenceCodesTest.php` pins the first four; the profile path is changed but has no test of its own.
- **A code travels with its text.** A bank code without a bank name is a 422 (organisation and platform), a branch town without a city is a 422, a new region without a town drops the old town, and a town sent alone must fit the region the branch already has. The forms always send both; this keeps a direct API call from leaving a code that describes other text.
- **A branch in Addis Ababa picks a sub-city, elsewhere a town.** Both are stored in `town_code`; the rule takes either kind. Changing the region clears a picked town and its text, and keeps text that was typed.
- **Onboarding sends the English name as before.** The region there is a place name the configuration resolver reads, not stored on any record, so no code goes with it.
- **The region on a branch has no Other.** There is nowhere to keep typed region text, and the 14 regions are a closed list. If the list cannot load the box is shown locked and the city can still be typed.
- **Known gaps from the review:** a region the list has since retired shows as its raw code in the branch form (the lookup serves active rows only); a region once picked cannot be cleared; the bank field does not take focus on a validation error; the onboarding region is not carried to the first provisioned branch as a `region_code`.
- **Not done:** the employee's own bank request through the profile (it changes `bank_name` and `bank_account_number` as separate gated fields, and sends no code), the bank import columns, and the browser journey (pick Addis Ababa, then Bole, save, reload, see it in Amharic). The migration has not been run on a scratch MariaDB; CI's MariaDB job covers it.

### 25ag. A person's own check-out was refused after automatic check-out closed the day: found 2026-11-20 (subsystem integration review finding 4), fixed 2026-11-21

`attendance:auto-checkout` closes a record left open past its shift's end, at the scheduled end, and flags it `metadata.auto_checkout`. When the person's own check-out then arrived (they stayed late, or a terminal or offline phone synced a backlog), the engine found no open record. A directed check-out threw `NoOpenCheckIn`, which the device inbox keeps as a quarantined row with `failure = refused:no_open_check_in`; the real hours and the overtime were lost and the day stayed at the system's guess. An undirected `auto` punch opened a stray check-in after the shift and a flagged conflict beside the day's record.

The rule now: a record closed by automatic check-out and not corrected by a person (`auto_checkout` set, `is_corrected` empty) is still waiting for the person's own check-out, and that punch replaces the automatic one, later or earlier than the shift end. `findOpenRecord` takes such a record only for a check-out or an `auto` punch (never a break or a check-in), only when no genuinely open record applies, and not when a later record of the person exists or the day is in an approved payroll run (`PayrollPeriodLock`, as `rejoin` does). An `auto` punch may replace it only while `now < shift end + CLOSE_HOURS_AFTER_SHIFT_END`, today's record included; past that it is an arrival as before, so a 22:00 scan on a 17:30 shift pays no overtime on a guess. A directed check-out has no such bound beyond the existing open-hours rule. The replacement removes `auto_checkout` and `auto_checkout_at` (every reader takes them to mean the system closed the day), keeps `auto_checkout_replaced {shift_end, auto_checkout_at, replaced_at}`, writes the audit row `attendance.auto_checkout_replaced`, and otherwise follows the normal check-out path, including the `attendance.checked_out` webhook (automatic check-out sends none, so this is the first). A pending correction stays pending and its approval still applies its times. The predicates are read in PHP from the person's two-day records, not as JSON queries, so SQLite, MySQL 8 and MariaDB behave alike.

`AutoCheckoutReplacementTest` covers each case; nine of its fifteen tests fail against the old engine, the rest pin behaviour that must not change (corrected, paid, later record, past the window). Not measured: the suite on MariaDB.

`AutoCheckoutCommand` now closes a record only if it is still open at write time (a locked, conditional update on `tenant_id`, id and `check_out IS NULL`, metadata merged from the row as it is), so a real check-out that lands after its chunk was loaded is no longer overwritten with the shift end; a record that is no longer open gets no audit row, notification or count.

Not done: payroll approval does not notice an attendance record changed after the run's `processed_at` (`AttendanceReconciliation::decidedSince` reads corrections, leave and overtime requests only, and `PayrollPeriodLock::isClosed` covers approved runs), so a replacement between calculation and approval can be approved at the old figure. Punches already quarantined as `refused:no_open_check_in` before this change can be replayed after it is deployed.

### 25ah. Device webhook tokens stored hashed (PR 3 of the biometric upgrade, 2026-11-21)

Finding F11 of the biometric review: `devices.webhook_token` held the credential in clear, database backups go off-host (S3, Google Drive), and so a copy of any backup could post punches into any organisation. Rotation also killed the old token instantly, which is wrong while a terminal is being moved, and the rotation endpoint had no test.

- **Storage.** Migration `2026_11_21_000010_hash_device_webhook_tokens`: `webhook_token_hash` (unique), `webhook_token_prefix`, `webhook_token_head_hash` (indexed), `webhook_token_previous_hash` (unique) and `webhook_token_previous_expires_at`. Plain sha256, not an HMAC on `APP_KEY`. The backfill is in PHP, chunked, re-runnable, and nulls the plaintext of each backfilled row; the column and its unique index stay for a later release. Run on scratch MariaDB (`ethr_device_inbox`): up, rollback one step, up; a plaintext row came out hashed with its plaintext null, and the rollback confirmed that the plaintext cannot come back.
- **The regression this could have been.** `findWebhookDevice()` refused a serial-only call to a device that has a token by testing `! empty($device->webhook_token)`. With the plaintext null that is always false, and a tokened device with an allowlisted address (which PR 2's "Allow this address" creates) would have been accepted from that address with no token. It tests `hasWebhookToken()` now, and `DeviceTokenHashTest` pins the case.
- **Lookup.** `deviceForToken()` hashes the presented token and matches the current hash, or the previous hash while its expiry is in the future, inside one closure beside `adapter_type`; two matches authenticate nobody. The tenant-bypass count in `DeviceController` is unchanged (the token lookup replaced the one it had).
- **Trace.** `WebhookRejections::truncatedFor()` matches `webhook_token_head_hash` instead of `LIKE`. It now accepts a cut-off address whose first sixteen characters match, whatever follows them; the one-candidate rule is unchanged. `retire()` takes the old hash, and its cache key format is the one it already had.
- **Regenerate** takes `reason` (`lost`, the default, or `moving`, 24 hours); the address and token come back once, and so do they from `POST /devices`. The device resource returns `has_webhook_token`, `webhook_token_prefix` and `webhook_url_masked`. The export's secret columns list the new columns.
- **Screen.** The device page shows the masked address and "Regenerate to see the address again"; the dialog asks why (default lost); the new address is shown once with a copy button. "Copy webhook URL" is gone from the actions menu. Strings in en, am, om; the Afaan Oromoo strings are unreviewed.
- **Not measured.** The new tests ran on SQLite and the migration on MariaDB, not the Pest suite on MariaDB; no real terminal was moved; the `e2e-attendance` journeys post to the seeded token and were not run here (the seeder's token assignment now hashes, and its null assignment clears the hash).

### 25ai. A gateway that refused every message stayed on offer: found 2026-11-21 while configuring AfroMessage on production, fixed the same day

AfroMessage refuses with **HTTP 200** and the reason in the body (`{"acknowledge":"error",...}`, here "unverified contact number"). `ConfiguredSmsSender::deliver()` logged only the slot and the status, so the log said "200" and nothing else, the console showed only the last *test*, and `isAvailable()` stayed true for as long as the switch was on and the gateway had once been verified: the sign-in page kept offering "Text message" while every code was lost (the code request answers "sent" for every number by design).

- **Recorded, with the number taken out.** `sms_gateways` gains `consecutive_failures`, `last_success_at`, `last_failure_at`, `last_failure_status`, `last_failure_response` and `paused_until` (migration `2026_11_21_000001`). `HttpSmsGateway::withoutRecipient()` replaces the recipient in every form it comes back in (as typed, `+2519...`, `2519...`, `09...`, nine digits) and any other Ethiopian mobile, anchored so a message id or UUID is left alone; the test endpoint still stores its full response, because that number is the operator's own.
- **Five in a row pause the primary for 15 minutes.** A paused primary makes `plan()` return null, so `isAvailable()` is false and the sign-in page offers email alone; a paused secondary is dropped and routed numbers go to the primary. The first send after the cooldown is the probe. The count moves in one `increment`, and only the refusal that makes it exactly five audits (`platform.sms_gateway_paused`) and notifies the super admins (`SmsGatewayPausedNotification`, mail and database, on the `notifications` queue, recipients from `PlatformSupportInbox::platformAdmins()`, so no new bypass: the inventory is unchanged).
- **Recovery:** a delivery, a successful console test, or a changed connection clears the count and the pause; a failed test leaves them alone. The `.env` gateway has no row and records nothing.
- **Known limits.** Two refusals landing in the same instant can both read a count past five and send no mail (the pause itself still happens). The pause counts refusals by the gateway's success rule, so a wrong rule pauses a working gateway; the test button is what proves the rule. Nothing here was run against AfroMessage itself: Pest uses faked HTTP only, and the migration was run on a scratch MariaDB.
- **Pinned by** `tests/Feature/Sms/SmsLiveFailureTest.php` and the two new cases in `src/test/admin-sms-page.test.tsx`.

### 25aj. An automatic merge rewrote a day already paid: found 2026-11-21, fixed 2026-11-21

`ConflictResolver::resolve` merges a new check-in into an existing record of the same person and day when they are under five minutes apart: it updates the survivor (earlier check-in, later check-out, higher confidence) and voids the loser, and the survivor can be the new record, so the old one is the one voided. Nothing asked `PayrollPeriodLock`, so a device backlog synced after payday, or an offline phone, could rewrite or void the record a payslip was paid from, and a void-and-reprocess would then pay a different figure. Every other writer already checked the lock: the importer, the split-day joiner, conflict resolution by a person and the engine's rejoin path.

The rule now: on a day in an approved or paid run, a punch under the merge window from an existing record never changes that record. The new record is voided as `paid_day_duplicate` (`duplicate_of` names the paid record, `voided_at` says when) and the resolution action is `kept_paid`. The engine answers it as a duplicate (`wasDuplicate`, outcome `already_checked_in`), writes an `attendance.conflict_kept_paid` audit entry, and does not log the punch on the paid record, reclassify it, score it or announce `attendance.checked_in`. A far second punch is flagged as before, which already left the old record alone. A day in a run that is only `completed`, or in no run, merges exactly as before.

`PaidDayMergeTest` covers each case; four of its eight tests fail against the old resolver, the other four pin behaviour that must not change (flagging, an unapproved run, no run, another organisation's run; the last cannot fail either way, because the lock keys on the employee, so it pins rather than proves isolation). The lock runs inside the engine's own tenant context, which every caller must already have (the engine looks the employee up through the scope), so a queued drain is covered. The lock is read once, and only when a candidate is inside the merge window.

### 25ak. An employee's address, from the pick lists: built 2026-11-22 (PR 5 of the reference-data plan)

Employees had no address at all. `employees` now carries nine nullable columns, and the forms that ask for one use `AddressForm` over the shared lists (§25z, §25af).

- **The columns.** `address_region_code` and `_text`, `address_sub_city_code` and `address_zone_or_sub_city_text`, `address_town_code` and `_text`, `address_woreda`, `address_kebele`, `address_house_number`. The sub-city text column holds an Addis Ababa sub-city's name or, anywhere else, a typed zone. Nothing is back-filled: an employee saved before this has no address, and none is guessed. Migration `2026_11_22_000001_add_address_to_employees`, run on a scratch MariaDB (all migrations from empty, then the nine columns listed).
- **One class owns the rules, `App\Support\EmployeeAddress`.** Its `rules()` go into `StoreEmployeeRequest`, `UpdateEmployeeRequest` and the profile request; `normalize()` is called by `EmployeeUpdater` (the HR edit, and the reviewed import) and by `ProfileController`; `check()` is the part a rule cannot do.
- **A code travels with its text, and goes when its text changes.** A code sent without its text is a 422. A text key sent, different from the stored text, with no code key, sets that code to null; the same text with no code keeps it. A new region sent without a sub-city or town clears the old region's. For a record being created there is nothing stored to drop.
- **A town or sub-city sent alone is judged against the stored region.** `ReferenceCode` only compares against a region in the same request, so a PUT of one code could have put a town under another region. `check()` uses the stored region when none is sent, and asks for the region (422 on `address_region_code`) when there is none at all. Both parent mismatches use the generic `validation.exists`, the same words as an unknown code. A retired code is still accepted, as everywhere.
- **The profile applies the address at once, and can clear it.** The nine keys are in `ProfileUpdateRequest::SELF_FIELDS` and in `GET /profile`'s `employee` block. `ProfileController` drops nulls for every other field, which is why no profile field could ever be cleared; the address keys alone are exempt, so a person who moves or drops a code can empty a box. Phone, marital status and nationality behave as before.
- **The form.** `components/shared/address-fields.tsx`: region first; Addis Ababa then asks for a sub-city, anywhere else for a typed zone and a town of that region (typed if there is no region). Woreda, kebele and house number are typed. Changing the region clears what belonged to the old one. `ReferenceSelect` gains `clearable` (a "Clear" entry), which closes the §25af gap "a region once picked cannot be cleared" for the forms that turn it on; the branch form does not yet. `useFormatAddress()` reads a picked place in the reader's language and shows typed text as saved. In use on employee create, the employee detail (edit and read; the printed record is the page, so it prints too) and the profile.
- **Pinned by** `tests/Feature/Reference/EmployeeAddressTest.php` (26 cases: create, edit, each drop rule, stored-region parent check, no-region, retired code, clearing, the profile path) and `src/test/address-form.test.tsx`.
- **Not done, and so not claimed.** The import and the migration staging carry no address columns (`EmployeeImportRow` lists its columns in four places, `StagedChanges` and `WorkforceMigrationService` keep their own maps, and the template and column-guide tests pin them); a reviewed import changes an address only if it sends one through `EmployeeUpdater`, and none does. The bulk export does not list the address. A place picked in one language is stored with its English name beside the code. No browser journey was run (Addis Ababa, Bole, save, reload, see it in Amharic). The Amharic and Afaan Oromoo strings (`address.*`, `reference.clear`) await a native reading. The address is not encrypted at rest, unlike the national id and TIN; whether a home address should be is an owner decision.

### 25al. Approval paid overtime, lateness and leave that had moved since the run was calculated: found 2026-11-21, fixed 2026-11-21

`PayrollEngine::approve` refused only a salary that changed after calculation (`inputsChangedSince`, §25w). Attendance was looked at by `AttendanceReconciliation::decidedSince` in `PayrollController::assertReconciled`, and that runs only when `reconciliation_mode` is `required`. The default is `off`. So in almost every organisation a correction approved, a device backlog drained, a real check-out replacing an automatic one (§25ag), a merge voiding a duplicate, a holiday announced late or unpaid leave approved, between calculation and approval, was approved and paid at the old overtime, lateness and leave figures, with nothing said.

Rule now, in every reconciliation mode: under the run lock, `AttendanceInputsCheck` (called from `approve()` beside `inputsChangedSince`) refuses with 422 `attendance-changed-since-processed` (`payroll.attendance_changed_since_processed`, ":count person(s)") when a figure recomputed now differs from the one the person's entry logged. The figures are overtime minutes by type, the decided lateness minutes (only for an entry that logged a lateness step, and not when a capped deduction merely grows), unpaid leave days and Art. 85 half-pay and unpaid sick days, taken from the engine's own methods (`PayrollEngine::attendanceFigures`), compared in minutes and days, never cents. Unexplained absences and overtime limits are flagged and never pay, so they are not compared. A change that moves no figure (a duplicate punch logged, a photo purged, a shift renamed) refuses nothing.

Who is recomputed is bounded: people with an `attendance_records` row (voided included) in the Monday-to-Sunday weeks around the period, an `attendance_corrections` row on those records, or a `leave_requests` row (deleted included, two years back for Art. 85) written since the run began; everyone when a holiday in those weeks, or a shift one of its records uses, was written since. Every query is `DB::table` with `tenant_id` stated, so no new `withoutGlobalScope` and the bypass inventory is unchanged. The request's budget (`RequestBudget::deadline()`, passed into `approve()`) bounds the recompute; if it runs out first the run is refused with 422 `attendance-check-timed-out`, never approved unchecked.

"Since" is not `processed_at` taken for granted and not an entry's `created_at`. `processed_at` is stamped when the run is reserved, so it is the run's start and the earliest safe bound; an entry's `calculation_log.calculated_at` is used only if earlier. An entry's `created_at` would miss a change committed after the batch's transaction took its snapshot (one transaction per 100 people) but before a later person's entry was written. A change committed before a person was calculated is a candidate too and costs one comparison that finds nothing.

Entries calculated before log version 1.9 are skipped, as in §25w (the figures are logged since 1.7, but the code that produced them differs from today's). Recovery is void, then reprocess (`POST /runs/{run}/reprocess` takes a voided run only); the message names it. Pay differences are recorded only against released runs, so voiding a completed one asks for no acknowledgement.

`ApprovalAttendanceChangedTest` (16 tests): the nine that expect a refusal fail with the call removed; the rest pin that nothing is refused when no figure moved, for another organisation, and for a pre-1.9 entry.

Not done or not covered: a holiday that is deleted (the table has no soft delete) or moved out of the weeks, a shift rotation, an organisation setting (lateness switched on, overtime rules) and a leave type edited after calculation are not detected; salary-independent inputs are still `inputsChangedSince`'s. The window is mirrored from `gatherOvertimeByType`, not shared. A shift edited after a large run makes everyone a candidate, and a run too big to recompute in the budget is refused as timed out rather than approved. Not measured: the suite on MariaDB, and the recompute's time on a large run.

### 25am. One announcement, one presentation: three copies of the same story found and merged, 2026-11-22 (PR A1 of the announcements upgrade)

The same announcement read differently on each of the three screens that show it. Priority was drawn by three independent tables: `priorityColors` on the announcements page (`common.urgent`/`common.high`), `priorityConfig` in the dashboard widget (which had no `low` entry at all, so a low story was styled as normal), and `NewsMeta` on the public pages (`landing.urgent`/`landing.important`). So a story published as `high` said **High** inside the app and **Important** on the organisation's own website, and `low` said "Low" in the app and nothing in public. The text was cut three ways too: `line-clamp-2` on the page, `line-clamp-2` in the widget, and a server-side 280-character shortening for the public feed, so a reader saw the story cut at a different point depending on which screen they were on. Status was a fourth local table (`statusColors`), beside `lib/status/registry.ts`, which exists to be the one answer to "what colour is this status" (§ the registry's own docblock).

What this changed, with no behaviour added:

- **`NewsMeta` is the only renderer** of date, category, featured and priority. The page's `priorityColors` and the widget's `priorityConfig` are deleted; the widget keeps only a left-edge colour. One word set: `landing.urgent` and `landing.important`, both already translated and read by the owner, so no new priority string was written. Normal and low carry no badge, and the editor's priority select says the same four words the badges do.
- **The excerpt is the server's.** `App\Support\PlainExcerpt::of()` is the one shortening rule; `LandingFeedController`'s private `excerpt()` became a call to it, and `AnnouncementResource` gained `excerpt` (280 characters) built the same way. Both CSS clamps on the body are gone. Markup is stripped before either page sees it.
- **`StatusBadge` with the new `announcement` domain** draws draft, scheduled, published and archived, from the shared registry (draft and archived neutral, scheduled info, published success), reusing the existing `announcements.status_*` keys through `DOMAIN_LABEL_KEYS`. `StatusBadge` gained an optional `label` for the one case the registry cannot express: "Scheduled for :date".
- **The 1,296-line page was split first**, as its own commit with every existing test unchanged and green: `announcement-editor.tsx` (the write form and `saveExtras`), `announcement-row-actions.tsx` (publish, unpublish, archive, restore, preview, edit, delete) and `announcement-preview-dialog.tsx` (the shared `ArticleView` preview, with `articleOf()` for a saved story). The page is 313 lines, under the 600 the frontend plan asks for; the split it deferred (FRONTEND_REDESIGN_PLAN:598) is done.

Four interface findings from the 2026-11-18 audit are closed at their announcement sites: W-25 (the `PDF, ` literal now reads `news.file_meta`), W-28 (both hidden file inputs carry `tabIndex={-1}`), W-30 (`break-words` on the title) and W-40 (`transition-all` replaced with the two properties it animates). Each finding lists many other sites and stays open for them.

Proof: `src/e2e/announcements.spec.ts` publishes one story through the API and reads the same word back from the announcements page, the dashboard card and the signed-out `/news` page, then deletes it — so a fourth copy cannot pass unnoticed. `src/src/test/announcement-presentation.test.tsx` (5 tests) pins the same across the three components, that the list shows the server's excerpt and not the body, that normal carries no word, and the registry's four tones. `accessibility.spec.ts` gained the announcements page and its open editor, both with zero serious or critical axe violations. The existing 15 announcement tests, `LandingFeedTest`, `LandingNewsTest` and `NewsPageTest` are unchanged.

Not done in this slice, and deliberately: the reading pane and its deep links, the pager (W-18's announcements site), author and `updated_at`, the audience picker, acknowledgement, share and print. Not measured: the suite on MariaDB, and the static export build.

### 25an. A reader could not open an announcement in the app: found and fixed 2026-11-22 (PR A2 of the announcements upgrade)

`NotifyAnnouncementAudienceJob` told everyone addressed that an announcement was published, and the notification's stored `url` was the literal `/announcements` (`AnnouncementNotification.php:37`). The list clamped each body to two lines (`page.tsx:636`), and the only full reading view was the Preview dialog, which sat inside the page's `manager &&` block (`:844`). So a reader who was notified landed on a list of first lines with nothing to click, and a notice longer than two lines could not be read in the product that had just sent it. `announcement_id` was already in the notification payload and used by nothing.

- **`/announcements?read={public_id}`** opens the story in a `Sheet`, drawn by `ArticleView` — the same component the public article page uses, so a reader sees what was published. A route of its own (`/announcements/{id}`) was rejected: it would need an entry in `.htaccess` group 1, `SharedHostingHtaccessTest`, `verify-static-export.mjs` and `verify.sh`, which is a deployment surface, and a query string is the same shareable address with none of it. The state is read by `useQueryFilters`, which goes through `useSyncExternalStore` rather than `useSearchParams`, so the page stays prerenderable for the Bronze static export without a Suspense boundary, and the back button closes the panel.
- **The notification and the dashboard card lead to the story**, not the list.
- **A story the reader may not see says only that it is not available.** `GET /announcements/{id}` already answers a draft, a scheduled story, an expired one, one addressed to another department and a missing id with the same body (Convention #7's recorded defect); the panel adds nothing that would distinguish them, and `useAnnouncement` does not retry, because that answer is settled rather than a hiccup.
- **Documents download.** `attachmentsPresented()` fills a `url` only when the organisation's public id is given, which the in-app resource does not pass, so every attachment arrives with `url: null` and the signed-in download goes through `GET /announcements/{id}/files/{file}` as a blob. `ArticleView` gained an optional `onDownload`; without it the panel would have listed documents nobody could open. The public article page passes nothing and keeps its links.
- **`author` and `updated_at`.** This one had a trap: `users` has no `name` column — `User::name` is an accessor that calls `loadMissing('employee')` and falls back to `display_name`, then the email. So `with('publisher:id,name')` selects a column that does not exist, and reading the name row by row is a 500 under `Model::preventLazyLoading(! isProduction())` and a query per row in production. The list loads `['publisher:id,employee_id,display_name,email', 'publisher.employee:id,name']`. `AnnouncementReadingTest` measures it: the same endpoint with 3 and with 15 rows runs the same number of queries, warmed first so the tenant and permission caches are not what is being counted.
- **The list pages** through `useAnnouncements({ page })` with `PaginationControls`, replacing `fetchAllPages` (interface audit W-18's announcements site). The manage list is paged the same way.
- **Publishing asks first** (`use-confirm`'s `ConfirmDialog`), from the row button. It notifies the audience exactly once and taking the story down afterwards does not unsend it. Unpublish, archive and restore stay one click, because each reverses.
- A manager's empty state says what to do; a reader's says there is nothing to read. One sentence had served both.

Five more defects came out of the review of this slice, each fixed in it:

- **The author line could print the publisher's login email.** `User::name` falls back to `(string) $this->email` for an account with no employee record and no `display_name`, which is every administrator who registered before `display_name` was added (2026-10-30, nullable, no backfill — its own migration docblock records that such an account "was shown by their email everywhere"). That was true of admin screens; this slice would have shown it to the whole audience. `AnnouncementResource` now compares the resolved name with the account's email and sends `author: null` when they match, so no name is shown rather than an address.
- **A network failure claimed the story had been taken down.** `retry: false` plus one error state meant any transport error or 500 rendered "It may have been taken down, or it was not addressed to you". Only `404` means that now; everything else falls through to `QueryBoundary`'s own `ErrorState`, which says the load failed and offers Try again. On a product used where the connection drops, the first wording is a wrong answer, not a missing one — the same distinction §25 draws for the dashboard.
- **The panel drew a draft exactly like a published story.** `show()` lets a manager read any state and the row's Eye button now opens the panel, so a manager could read a draft or a story scheduled for next week with no date (`NewsMeta` omits a null `published_at`) and no marker, while the row behind the panel carried a `StatusBadge` for the same story. The panel shows that badge for a manager whenever the status is not `published`.
- **The panel showed readers the Featured star**, which A1 had deliberately removed from the dashboard card as publishing metadata ("first on the organisation's public website"). The card withheld it and the panel one click later showed it. The panel now passes `featured: false`, as the card does; the publisher's preview still shows it, because it previews the public page.
- **A second `articleOf`.** The panel defined its own beside the preview dialog's, and the two had already drifted: the dialog's forced `url: null` on every attachment, the panel's passed through whatever the API sent. They agreed only because `attachmentsPresented()` fills no address without an organisation id; the day one is passed, the panel would render a plain link to the public news-file route, which 404s for a story that is not public. There is now one, in `features/announcements/article.ts`, and the panel's one deliberate difference (`featured`) is stated at the call site.

Proof: `announcement-reading.test.tsx` (9 tests) covers opening from the list and from the address, the not-available state, a 500 showing the load-failed state instead, the Featured star withheld from a reader, a draft marked as one for a manager, a document offered as a button rather than an inert row, the dashboard card's address, and that `safeInternalPath` keeps a query string — a sanitiser that dropped it would land every reader back on the list. `AnnouncementReadingTest` (5) covers the author from `display_name` and from an employee record, an account with neither (no name shown, and the email nowhere in the body), the query budget, and the notification's address. `e2e/announcements.spec.ts` gained four journeys against a running stack: open and read, the back button, closing by hand and finding the page before the list still behind it, opening straight from `?read=`, and an unknown id. That fourth one exists because the first implementation closed the panel with `replaceState`, which left two history entries for the same list and a back press that visibly did nothing; no unit test sees that, and the browser found it. `accessibility.spec.ts` adds the open panel: zero serious or critical axe violations, Escape closes it, and focus returns to the story that opened it — which it did not, because the panel closes a step after the address changes, so the dialog's own focus restore ran against a page state that no longer held it and a keyboard reader was left at the top of the list. The page now restores focus itself, for Escape, the X and the back button alike. `/announcements` joined `responsive.spec.ts`'s sweep (six widths from 375 px), and the reading journey sets 375 px itself and asserts the open panel does not scroll sideways, with a long unbroken address in the story body, since an unbroken string is what actually overflows a narrow panel. Two details that would otherwise have made it a test that cannot fail: the width is set in the test rather than left to the `webkit-mobile` project, because `gates.sh e2e` runs `--project=chromium-desktop` only; and it measures the panel's own `scrollWidth`, not the document's, because the panel is `position: fixed` and locks the body's scroll, so it can never widen the page however wide its content gets. Checked by injecting a 1000 px element into the open panel: the assertion fails, so it is measuring something. The existing 15 announcement tests still pass, two of them rewritten to the new behaviour.

Not done in this slice: audiences and search (PR B), acknowledgement (C), share and print (D). Not measured: the suite on MariaDB.

### 25ao. Checks before payroll approval, by rule: built 2026-11-22 (owner decision: no paid AI model)

The owner asked for AI features and then chose rules only (`docs/decisions/OWNER-DECISION-AI-PROVIDER.md`). The register already listed absences, the deduction ceiling, overtime limits and open integrity flags. Four lists now join them, worked out by `App\Services\Payroll\PreApprovalChecks` for `GET /payroll/runs/{run}/register` and shown on the run page. None of them blocks approval or changes pay.

- **`pay_changes`.** Each person's net pay against their entry in the latest earlier run that was approved or paid. A voided run is neither, so it is never compared. A change is listed when it is at least the organisation's percent of the earlier figure **and** at least its minimum. Defaults are 20% and ETB 500.00, set by `tenants.settings.pay_change_alert_percent` and `pay_change_alert_min_cents`, read by `PayChangeThresholds` and edited on Settings, Payroll in the card "Checks before approval".
  - Each listed change names the two or three parts that moved most. Basic is compared before lateness, and lateness on its own.
  - A person with no earlier entry is counted as `first_payslip` and is not listed. An organisation's first run lists nothing.
- **`shared_bank_accounts`.** Two or more people of the run paid into one account. The account is the primary, else the first saved, as on the payslip. It is compared by a new `employee_bank_details.account_number_hash`: separators dropped, upper-cased, then HMAC-SHA256 with `app.key`, the `national_id_hash` recipe.
  - **The bank is left out of the hash on purpose.** One bank written two ways must not hide a shared account, and the screen names each bank, so a coincidence across banks is plain.
  - The hash is hidden like `national_id_hash` (`$hidden`, `SentryScrubber`, `ExportTenantDataJob`). No number is decrypted or shown.
  - **Not in a support session.** An operator reads no bank details (`ImpersonationRestricted`), so under `ImpersonationToken::sessionActive()` the list is empty with `support_session: true`, and the screen says the organisation sees it on its own.
  - **Backfill.** A save sets the hash. Rows saved before the migration are filled by `BackfillBankAccountHashesJob`, a slice of 200 at a time inside a 15-second budget; it queues itself again for the rest. An hourly schedule (`backfill-bank-account-hashes`) dispatches it only for operational organisations with a row left, and the job is unique per organisation until it runs, so the schedule and its own next slice never stack copies. Statements use the query builder with `tenant_id` stated, so the bypass inventory is unchanged.
  - Until a person's account has a hash, the list reports `pending_hashes` and the screen says to look again in an hour. A number that cannot be decrypted gets an empty hash, which matches nothing.
- **`missing_tin`.** People paid (`net_cents > 0`) with no TIN stored, read as `getRawOriginal('tin') === null`, so nothing is decrypted.
- **`no_attendance`.** People paid with at least one unexplained absence day logged by the run's absence step, and no attendance record at all in the period. The absence step already leaves out holidays, rest days, approved leave, days before hire or after leaving, and every organisation that records no attendance, so this inherits those rules rather than restating them.
- **Cost.** The register reads three more queries (the earlier run's entries, the run's bank details, the period's attendance). Approval, the CSV and the statutory schedules call `register(..., checks: false)` and do none of it.
- **Migration.** `2026_11_22_000020_add_account_number_hash_to_employee_bank_details` adds a nullable char(64) and an index on (`tenant_id`, `account_number_hash`). It was run on a scratch MariaDB (all migrations from empty, then rolled back one step and run again). **Deploy and migrate are one step**: the model's saving hook writes the column.
- **Pinned by** `tests/Feature/Payroll/PreApprovalChecksTest.php` (19 tests, including approval succeeding with all four lists full, another organisation's identical account never matching, and the hash absent from every response) and `src/test/pre-approval-checks.test.tsx`.
- **End to end, 2026-11-23.** `gates.sh e2e-attendance` against a production build (`next build --webpack`, `next start`), `artisan serve`, `queue:work` and a scratch MariaDB with the full `db:seed`: 17 passed, month-to-payslip included (it processes and approves a run through the queue). It passed again with the import change of #842 merged in. On the seeded demo organisation's October run the page lists 9 pay changes with their parts, 150 people paid with no TIN, and the unattended; a list longer than ten now shows ten and "Show all". The dev server could not be used for the journeys on this machine: a fresh browser loads 42 MB of development JavaScript per page and passed the 30-second load limit.
- **Not done, and so not claimed.** No pension number is checked, because no pension-number field exists. A change is compared with the latest earlier released run whatever its pay frequency. Nothing marks a listed item "reviewed": the lists are shown, not acknowledged. Not measured: the register's time on a large run, and the backfill on production data. The Amharic and Afaan Oromoo strings (`payroll_checks.*`) await a native reading.

### 25ap. SSO settings that nothing read: removed from the request, 2026-11-23

`UpdateSsoRequest` accepted `idp_slo_url` and `attribute_mapping`, and the API stored them, but nothing read either. There is no single logout route or flow, and `SamlProvider::extractUser()` ignores any mapping: it looks for fixed attribute names. Email is `email`, the `emailaddress` claim, `urn:oid:0.9.2342.19200300.100.1.3` or `mail`, falling back to the NameID. First name is `firstName`, the `givenname` claim or `urn:oid:2.5.4.42`. Last name is `lastName`, the `surname` claim or `urn:oid:2.5.4.4`. An administrator who filled in either field was told nothing and got nothing.

- **The request no longer accepts them.** `validated()` drops them, so a save that sends them returns 200 and stores neither. The columns on `sso_settings` stay, unused, and no migration was written. They stay unused until a real single logout flow or attribute mapping is built, at which point the request should take them back together with the reader.
- **`idp_sso_url` now requires https** (`url:https`), as `StorePushSubscriptionRequest` and `UpdateLandingRequest` do. A sign-in redirect to a plain http address would send the request to the identity provider unprotected.
- **Pinned by** `tests/Feature/SsoSamlTest.php`: an http address is a 422 on `idp_sso_url` and an https one is saved, the two removed fields are not stored, and one organisation's save leaves another's row unchanged.

### 25aq. Two description tags on every organisation page after hydration: found 2026-11-23, fixed 2026-11-23

Measured on production at `0a6150d0a4` on `/login`, `/news` and an article: after the page ran, the DOM held two `<meta name="description">` tags, the organisation's and the export's own ("Sign in to your ETHR workspace.", "News and announcements."). `PortalHead::inject()` already stated the robots line in the React payload for exactly this reason (§25, SEARCH-LISTINGS section 7) and did nothing for the description.

- **Fix.** `inject()` reads the description out of the head it inserts and writes it over every `description` entry in the payload (`statePayloadDescription()`), so head and payload cannot disagree. It is free text, so it is encoded as JSON with `<`, `>` and `&` escaped, then escaped again for the enclosing JavaScript string; a value that starts with `$` gets a second one, as the payload writes it. The end of the old value is found by counting the backslashes before each quote: a quote closes the value when the run is one more than a multiple of four (`\"` closes, `\\\"` is a quote inside, `\\\\\"` is a value ending in a backslash). A sweep logs `Log::error` when a description entry is left unrewritten or in a shape that is not recognised; it never throws.
- **Beside it, in the same change.** The news heads gained article and list structured data (`article:modified_time`, `articleBody`, `author`, `BreadcrumbList`, a `CollectionPage` with an `ItemList`, `inLanguage` when script and organisation agree), their fixed words and `og:locale` follow the organisation's language, and the organisation sitemap carries `lastmod` for news entries. The list order is `Announcement::scopeNewsOrder()` and the count `Announcement::NEWS_PER_PAGE`, read by the news API and the head alike; the API's responses are unchanged.
- **Pinned by** `tests/Feature/PortalHeadTest.php` (payload description equals the head's, an awkward value reads back exactly and cannot close its script, an old value holding an escaped quote or ending in a backslash is replaced whole, an unrecognised shape is logged, `og:locale` follows `default_locale`) and `tests/Feature/NewsPageTest.php` (article and list heads, the list in the API's own order, language rules, `lastmod`).
- **Not measured.** The rendered-DOM check on production after the release: one description tag and one robots tag on `/login`, `/news` and an article. The `hreflang` alternates are untouched by decision. Amharic and Afaan Oromoo wording of the two new strings is copied from the frontend dictionaries and was not re-read.

### 25ar. One seam for notifications: channels, types and recipients written once, 2026-11-23 (PR 1 of the communication upgrade)

The communication review (`docs/audit/ETHR communication upgrade plan.md`) found that 48 notification classes each decided their own channels, that the 14 preference types lived in a controller constant and in 26 bare strings, and that "this organisation's admins" was written four times with two different answers. PR 1 is the backend half of the fix. No migration, no queued constructor changed, no response changed except one type.

- **`App\Support\LiveUpdates::enabled()`** is the one broadcast predicate (`broadcasting.default === 'reverb'`). Sixteen notifications that pasted the check now call `filterChannels($notifiable, [...], broadcast: true)`; `broadcast` is appended before the preference filter, as before, and is never filtered out. **The events' predicate narrowed with it:** `BroadcastsWhenEnabled` used to test `!== 'null'`, so under `log`, `pusher` or `ably` the three `ShouldBroadcast` events queued a broadcast job and now queue none. Production (`null`) and Reverb are unchanged, and nothing in this app listens on the other connections.
- **`App\Enums\NotificationType`** holds the 14 keys the preferences are stored under; `preferenceType()` returns it, so a class cannot name a type that does not exist. Stored rows are untouched. `NotificationTemplates` keeps its own keys: it lists which emails can be reworded, a different list.
- **`App\Support\TenantRecipients::withRoles()`** replaces four copies in `NotifyDeviceOffline`, `NotifyDeviceSyncFailed`, `NotifyPayrollProcessed` and `NotifyPayrollRunFailed`. It drops only the `tenant` scope, states `tenant_id` and requires `status = 'active'`. **Two behaviour changes:** a deactivated admin no longer gets device alerts, and a soft-deleted user no longer gets payroll notices (the old payroll lookups dropped every scope). Each listener keeps its own roles and its own way of sending; the device listeners' direct `->notify()` is the recorded decision in `Traits/SendsNotifications.php`.
- **Tenant-bypass inventory 205 call sites across 80 files** (was 208 across 83): four lookups out, one in. Pinned by `TenantScopeBypassInventoryTest`; the two figures in `CLAUDE.md` and `docs/CLAUDE.md` moved with it.
- **The guard.** `tests/Feature/Notifications/NotificationSeamTest.php` fails when a notification neither uses `RespectsNotificationPreferences` nor is named with a reason in `always-delivered-notifications.php` (22 classes today), when a trait user's `via()` skips `filterChannels()`, or when `broadcasting.default` is read outside `LiveUpdates` and the two health reporters. `TenantRecipientsTest` pins who is returned, and was shown to fail when the helper drops every scope.
- **Contract.** `notification_types` in the two preferences responses is now `NotificationType[]`, with a new `NotificationType` schema holding the 14 values, where it was an inline 14-literal tuple. The generator cannot infer a list read from an enum, so `NotificationPreferencesController::typeKeys()` states it with `@scramble-return`. The frontend compiles unchanged, and PR 2's `lib/options/contract.ts` can check its list against that schema.
- **Reviewed** by the implementing agent's tests, an independent Opus read of the diff (no correctness or isolation defect; it found the narrowed events predicate, two weak spots in the guard and a missing soft-delete test, all fixed here), and CI.
- **Left alone, each a later decision.** `Jobs/NotifyExpiringTrialsJob.php` runs the same recipients query and could join the helper (the inventory would read 204 in 79). `Services/Onboarding/ReadinessScorer.php` builds on a shared query with clones. `Jobs/HandleOverdueInvoicesJob.php` has no active filter and takes the first match. `SystemHealthService` still lists `pusher` as a configured broadcaster.
- **Not measured.** The full Pest suite on MariaDB and the browser journeys were not run locally; CI's required checks are the evidence. PR 1 changes no screen, so it adds no Playwright journey.

### 25as. The preferences page offers only switches that do something, and one inbox item: built 2026-11-23 (PR 2 of the communication upgrade)

The page offered an email and an SMS switch for every notification type. Nine of the fifteen types never send mail, none sends SMS, and letters could not be switched off at all. A switch that changes nothing teaches people the page is decoration.

- **`NotificationType::channels()`** says which of `in_app`, `email` and `sms` each type can reach: ten types reach in-app and email, five reach in-app only (`attendance_correction`, `overtime_request`, `payroll_processed`, `announcement`, `profile_update`), none reaches SMS. `NotificationSeamTest` reads each class's `via()` base list by token and fails when a type's table drifts from the classes that return it; a channel list built in a variable fails by name rather than being skipped.
- **`GET/PUT /notifications/preferences`** gain `type_channels` (type to its channels, additive). `channel_availability.sms` is true only when a gateway is available **and** some type can send SMS, so it is false today and the column is not drawn.
- **Letters** (`LetterDecided`, `LetterRequested`) use the preference matrix under a new `letter` type, email on by default. They left `always-delivered-notifications.php`. A stored preference for a pair the page no longer draws is kept and still honoured; the page saves its whole matrix as before.
- **One `NotificationItem`** draws a notification in the bell and on the notifications page, with one fallback text. The page gains an All and Unread filter and the page number in the address (`useQueryFilters`), steps back to the last page when marking items read leaves it past the end, and the bell's accessible name carries the unread count. Labels come from `lib/options/notification-type.ts`, checked against the contract by `lib/options/contract.ts`.
- **The push switch** (`PushToggle`, unchanged) appears on the preferences page under "Notifications on this device", and only where the browser and server support push. **Not done:** its text says "this phone", which reads wrong on a desktop; it is shared with the phone punch screen, and rewording it needs Amharic and Afaan Oromoo for the owner to read.
- **New strings** (`notification_prefs_page.type_letter`, `desc_letter`, `not_sent_this_way`, `this_device`; `common.notifications_unread`; `notifications.filter_all`, `filter_unread`, `filter_label`, `no_unread`) in en, am and om, awaiting a native read of the Amharic and Afaan Oromoo.
- **Proof.** Pest on the seam, preference enforcement and letter tests; Vitest on the bell, page, preferences, item and option-list tests; one Playwright journey, `src/e2e/notification-inbox.spec.ts` (a leave request reaches the approver's bell, opening it lands on `/approvals`, the API reads it back as read), written but **not run locally**, because it needs a running stack. An independent review found no blocking defect; its four smaller findings (a holiday Monday and a loose click in the journey, an unbounded token scan, a page past the last) are fixed.
- **Not measured.** The full Pest suite on MariaDB and the journey on a real stack; CI's required checks are the evidence.

### 25at. Every email says which organisation it is from: built 2026-11-23 (PR 5 of the communication upgrade)

Every email used Laravel's default layout, headed and signed by `config('app.name')`: a payslip notice, a leave decision and a password reset all came from "ETHR", whichever organisation's employee was reading. PRD FR-11 asks for mail that carries the organisation. No notification class changed.

- **`App\Support\MailBrand`** (a scoped binding, so a worker never carries one job's organisation into the next) holds who the mail now being built is from, and **`App\Listeners\BrandMail`** fills it on `NotificationSending`, registered **first** on that event: Laravel stops at the first listener that returns a value, so one ahead of it returning `true` would leave the previous mail's brand on this one (pinned by a test). The organisation is the recipient's own `tenant_id`, never read from the notification. A recipient with no organisation, or any failure, gets ETHR's own brand and the mail still goes out.
- **Reports and digests to a free-text address** (an anonymous notifiable) carry a `tenant` route that the four send sites in `RunDashboardDigestsJob` and `RunScheduledReportsJob` set from their own schedule row.
- **The views** (`resources/views/vendor/mail/**` and `vendor/notifications/email.blade.php`) print the brand name in the header and in the sign-off, and the contact lines (address, PO box, phone, email; no TIN) and "Sent with ETHR" in the footer. The footer is plain markup, no longer Markdown-parsed. The sign-off sits in the Markdown body, so `MailBrand::markdownName()` escapes the characters that make a link, emphasis or code: an organisation named `[click](https://x)` prints as text. Only those, because the plain-text part shares the view and does not parse Markdown.
- **No logo.** The letterhead's logo is a data URI, which Gmail and other clients do not draw; `Letterhead::for` gained `withLogo` so mail does not read and encode the file on every send. An email logo needs a public address for it: not built.
- **`.gitignore`** gained `!api/resources/views/vendor/`. A `vendor/` rule ignored the published views, and the release is built from `git archive HEAD`, so they would never have shipped.
- **Strings** `mail.sent_with_ethr` and `mail.rights_reserved` in en, am and om; the Amharic and Afaan Oromoo await a native reading.
- **Proof.** `BrandedMailTest` (16): the organisation's name and contact line, never "Laravel"; no leak from one send to the next in one process; ETHR for an anonymous or platform recipient; en, am and om; markup and a Markdown link in a name stay text; plain-text part; the real `notifyNow` path, send after send. With the listener unregistered 12 of the first 13 failed. The mail, digest, scheduled report, sign-in code, invitation and notification suites pass, the bypass count has not moved, PHPStan is clean.
- **Not measured.** An email in a real inbox: the layout is proven by rendering, not by Gmail or Outlook drawing it. To do in QA Audit after release. A notification queued on one worker and rendered on another is not a case here (the event fires in the process that renders).

### 25au. One story contract: a story is defined once per question, 2026-11-24 (N1 of the news upgrade)

The news review (`docs/audit/ETHR news upgrade plan.md`, findings A1 to A9) found a story serialised twice, ordered by two SQL fragments that disagreed, "may this reader open it" restated three times and "does this organisation show news" six. N1 is the backend half. No migration, no queued constructor changed, both security inventories untouched (bypass 205 across 80; `routes-without-authorization.php` unchanged).

- **`App\Support\Story`** builds the summary, the article and the cleaned body for the public feed, list and article and for the signed-in `AnnouncementResource`.
- **`Announcement::scopeReadableBy()`** is the one definition of published, unexpired and addressed to the reader, behind the list, the single read and a document download. The manager exception stays visible in the two controllers (`hasPermission` then `isReadableBy()`), where the authorization inventory can see it. **`scopeReadingOrder()`** and `scopeNewsOrder()` share one rank from `AnnouncementPriority::rank()`. **`TenantLanding::showsNews()`** answers for all six callers; the feed controller reads the section map it already computed, pinned by name.
- **Enums** `AnnouncementPriority`, `AnnouncementCategory`, `AnnouncementTarget` with `Rule::enum()`, `lib/options/announcement.ts`, and the `lib/options/contract.ts` check. `AnnouncementTarget` holds today's three values; `team` is communication PR 3's.
- **The cleaning rule lost real text, and no longer does.** `PlainExcerpt` used `strip_tags`, which drops everything after a `<` that opens no tag: "Budget<2000 birr ..." read as "Budget". The public pages always had this; the first build of N1 would have spread it to every signed-in reader, and an independent review caught it. `PlainExcerpt::withoutMarkup()` now removes only comments and things shaped like tags, repeated until nothing changes. A literal `<` can therefore reach output: `PortalHead` escapes with `htmlspecialchars`, JSON-LD and the React payload encode it, and `NewsPageTest` pins the page head. Public vacancy text uses the same rule.
- **An edit never saves cleaned text back.** The app keeps the stored title (the 150-character cut is the public card's), and a manager's read carries `body_source`, the body as written, which the editor form fills from. `StoryContractTest` does a real `PUT` round trip and compares the stored row.
- **Behaviour that changes.** The signed-in body has markup removed, as the public one always had. Text after a `<` is no longer lost, in the app or in public. Low priority sorts after normal on public pages (it shared normal's rank). The public article answers `private, max-age=120` with `Vary`, as the feed and list do, so an unpublished story can stay readable for two minutes to a visitor who already opened it. Signed-in `published_at` is in offset form (`+00:00`).
- **The guards.** `StorySingleSourceTest` (tokenised) fails on a priority `CASE` outside the model, on an `['announcements']` index read outside `TenantLanding` and the pinned feed controller, or when the public summary has a key the in-app resource lacks. `StoryContractTest` pins the same title, excerpt and body from the public article and the in-app read.
- **Reviewed** twice by an independent Opus read: the first build would have saved cut titles and stripped bodies back through the editor and pinned `AnnouncementController@show` as unguarded; both were undone before commit. The second found the `strip_tags` loss above.
- **Known limit, for N2.** The editor's preview draws the form's own text, so real tags typed there show in the preview and are removed for readers.
- **Not measured.** The API contract was regenerated against SQLite, because the local MariaDB was not running; CI's drift gate regenerates on its own database and is the evidence. The new Playwright case in `announcements.spec.ts`, the full Pest suite and `gates.sh mysql` were not run locally.

### 25av. One story on the screen: one card, one browser, one text renderer, 2026-11-24 (N2 of the news upgrade)

The news review's frontend findings (A11 to A18, B6, B8): a story row was drawn three ways, its text clamped by three rules on top of the server's excerpt, two list engines kept their own address state and pager, and the paragraph renderer and the document row were each written twice. N2 is frontend only: no API, no migration, no new string.

- **`NewsCard`** takes a `density` (`card`, `feature`, `row`, `compact`), an `onOpen` target beside `href`, and slots for badges, actions and a footer. The public list, the portal section, the in-app announcements list and the dashboard card all render it. One clamp per density, inside the card (4 lines, 5, none, 2). **Story titles are headings and lists are lists** (B6): h2 on `/news` and in the app, h3 for related stories, portal cards and the dashboard.
- **`StoryBrowser`** is the one list engine, on `useQueryFilters` and `PaginationControls`. `NewsListing` is its public wrapper and keeps the paused and missing states; the in-app page renders the same browser with search and category off (the in-app endpoint has neither yet: communication PR 3). An address past the last page steps back to it, and the pager draws whenever there are pages, so deleting the last row of a page no longer strands a manager on the "write the first one" state.
- **`usePortalPage()`, `PortalBreadcrumb`, `PlainText`, `AttachmentList`.** `features/announcements/article.ts` (`ArticleContent`, `articleOf()`) is deleted: since N1 the generated shapes agree and no field needed an adapter. An attachment with a download handler uses it in preference to its address, so a signed-in download never goes to a public address.
- **States.** The public pages go through `QueryBoundary` by way of `NewsBoundary`, which keeps loaded stories on screen when a refetch fails; before, the article page replaced a loaded article with the error state.
- **The editor's preview shows what a reader gets.** `withoutMarkup()` in `news-format.ts` mirrors `PlainExcerpt::withoutMarkup()` and is applied to the preview only; a test proves the saved body is exactly what was typed. This closes the limit §25au recorded.
- **Removed:** four dead keys (`news.previous`, `news.next`, `news.page_of`, `news.pagination`) in en, am and om. The public pager now uses the shared `common.*` labels.
- **Proof.** `story-one-renderer.test.ts` fails when `NewsMeta` is imported outside `features/news/` or the external-link attributes appear in a second file. `news-pages` asserts the document title for the list and an article: the first build wrote U+FFFD where the middle dot belongs, and an independent review caught it along with the stranded page, the lost list and a pager that dropped focus. `/news` and a story joined `accessibility.spec.ts`, `responsive.spec.ts` and `amharic-layout.spec.ts`, and `announcements.spec.ts` reads one story's title and priority word on `/news`, the in-app list and the dashboard card.
- **Not measured.** None of the Playwright additions was run locally and nobody has looked at the pages by eye; CI's two Playwright jobs are the evidence, and a look at `/news`, the in-app list and the dashboard card in QA Audit after release is owed.

### 25aw. An account's access follows the person's job title, by one rule: built 2026-11-24

A role was only ever set by hand on Settings > Users, so a promotion in the job-title field changed nothing about what the person could do, and a title that is meant to carry access (a head of department, an accountant) had to be matched by a second edit someone could forget. The title can now carry access, under one rule that every part obeys: **a job-title change does automatically only what the person making it could have done by hand on the Users page. Anything else is left unchanged and shown as waiting.** There is no stored "waiting": an account that follows its title and whose role differs from the title's is waiting, and that is a query.

- **Two columns.** `positions.access_role` (nullable string, 32): `supervisor`, `dept_admin`, `hr_admin` or `finance_admin`; NULL gives ordinary `employee` access. `tenant_admin` and `super_admin` are never mappable, so organisation-admin access is only ever given by hand. `users.role_follows_position` (boolean, default false), backfilled true for `role = 'employee'` with an employee, no custom role and not deleted. At deploy no title has a role, so nothing changes for anyone.
- **`RoleAssignment::mayChange($actor, $target, $to)`** answers what `PATCH /users/{user}` with `role` allows: not yourself, not the owner, not someone above you, not a peer at your own level below the organisation admin, only a role `refusal()` lets you give, and (added in review) nobody from another organisation and nobody without `users.update`, the permission the Users page itself needs. `UpdateUserRequest` was not refactored; `RoleAssignmentParityTest` walks every actor, target and new role through the real PATCH and requires the same answer (more than 200 combinations, no mismatch).
- **`App\Services\Access\PositionAccess`**: `titleRole` (null when the account does not follow, has a custom role, is the owner or is a platform account), `sync` (applied, unchanged or held; writes `user.role_from_title`), `syncPosition`, `heldQuery` (scoped relations, no raw SQL, no new `withoutGlobalScope`). `currentActor()` returns nobody inside `BackgroundWork`, as `AuditLog::record` does: a queue drain runs inside whichever request started it, and its signed-in person may belong to another organisation. A title change by a queue or console run is therefore held.
- **Triggers.** An employee's `position_id` changing (the model hook, so every path that saves an employee is covered); provisioning (`followsPosition`: true when no person chose the role, always for no-contact, phone and starting-password logins); changing `access_role` on a title (`ValidatesPositionAccess`: `users.update`, and the right to give both the new and the previous role, clearing included); a hand role edit (turns following off); `role_follows_position` on `PATCH /users/{user}` (counts as a role change for the owner and peer checks; a role in the same request is ignored); `POST /users/{user}/title-access` (Apply; 422 when the signed-in person may not give the role). `GET /users?filter[title_access]=held` lists the waiting accounts.
- **Four rules added after review (2026-11-24).** Each was first reproduced by a failing test in `JobTitleAccessAuthorityTest`, then fixed. (1) A person who may edit an employee but lacks `users.update` (a custom role, here a department admin base with employee-edit only) gave a role by changing a job title; `mayChange` now needs the permission. (2) The add-employee form always sends `user_role: "employee"`, so no login made there followed its title; a plain `employee` is now treated as no choice. (3) An HR admin could pin their own role by switching following off, or by a hand role edit, and keep it after losing the title; below organisation admin nobody may change their own flag or hand-edit their own following account (`user.errors.own_access_follows_title`), and a flag change in either direction now counts for the owner and peer checks. (4) An API key signs its creator in, so an integration changed roles with that person's authority; `PositionAccess::currentActor()` is null on a key's request and provisioning does not fall back to `invitedBy` there, so such a change is held.
- **Screens.** An Access select, column and suggestion on the job-title form (shown only with `users.update`; a title named like a role suggests it, never preselects it, and a change warns how many people hold the title); on Users, a "From job title" tag, the waiting line with Apply, a "Differs from job title" filter, and a Follows job title / Set by hand choice in the edit dialog. New strings in en, am and om; the Amharic and Afaan Oromoo await a native reading.
- **Proof.** `JobTitleAccessTest` (25), `JobTitleAccessAuthorityTest` (11), `RoleAssignmentParityTest` (5), `RoleFollowsPositionMigrationTest` (1), `job-title-access.test.tsx` (8). Gates on the committed tree before the rebase onto main, 2026-11-24: `gates.sh quick` and `backend` green, backend 6855 passed, 1 risky, 1 skipped (after the four review rules), collection check 552/552 test classes, Pint and PHPStan clean, the bypass inventory did not move. `frontend`: the first round was green (Vitest 441 files, 3216 tests); after the four review rules, which changed no frontend file, Vitest had one 5-second timeout in `semantic-color-tokens.test.ts` on a loaded machine that passes on its own. Re-run after the rebase: see the pull request.
- **Measured on MariaDB.** Migrations: run up, down and up on a scratch MariaDB 10.4 database (`ethr_title_roles`, dropped after), and the backfill read back right: a plain employee login with an employee record follows its title, an `hr_admin` and an account with no employee record do not. After the rebase onto main, `api-types-check.sh` against a migrated scratch MariaDB database (`ethr_title_contract`): in sync.
- **Not measured.** No browser journey was run. Not decided: an Apply that a tenant admin runs on a held account writes the audit entry under their name, which is right, but nothing yet tells the HR admin who moved the person that it is waiting (they see it on the Users filter only).
- **Preview before following (2026-11-24).** Switching an account to "Follows job title" applied at once and the dialog could not say where it would land, because `title_role` is null until the account follows. `PositionAccess::previewRole` is `titleRole` without the flag (every other null case kept), and `UserResource` carries `title_preview`: null when there is no preview, otherwise `role`, `position` (the employee's job title, or null) and `applies` (the role already matches, or the signed-in person may give it by `RoleAssignment::mayChange`). The edit dialog shows "Job title X gives Y" under the switch, and Save on a switch that would change the role asks first ("Follow the job title?": "Change role" when it applies, "Follow job title" with the held wording when it does not; "Keep editing" sends nothing). No confirmation when the role would not change or there is no preview. Proof: `TitlePreviewTest` (6) and the "following a job title says what it will do first" block of `job-title-access.test.tsx` (6). Not measured: no browser journey.
- **A notice when an account starts waiting (2026-11-25).** `access:watch-held-titles` (every 15 minutes, `withoutOverlapping`, no migration) sets each operational tenant itself and reads `PositionAccess::heldQuery()` through the tenant scope, the same truth as the "Differs from job title" filter, so it also catches a hold made by an API key, a queue or an import. It was built as a sweep, not as an event at the moment of the hold, because the Employee `updated` hook runs once per row and a bulk job-title change (#893) would send one notice per person from inside the save. What waits is remembered per tenant as `userId:role` pairs (60 days) in the `signals` store, not the default one, because every release's `optimize:clear` empties the default store and would announce every waiting account again after each deploy (found in review). Only a pair that was not there at the last sweep is new; an account that was applied drops out and tells again if it is held a second time; the event is dispatched before the memory is written, and a failed dispatch keeps only what was already told. An account nobody active may give the role to (only HR admins, and the title gives `hr_admin`) is not remembered, so it is announced once someone who may joins (also found in review). One `TitleAccessHeld` event per tenant carries the tenant id (required `int`) and the new account ids. `NotifyTitleAccessHeld` (notifications queue) sets the tenant itself and forgets it in `finally`, re-checks the ids against `heldQuery()` because the queue drains later than the sweep, and tells each active organisation admin and HR admin only the count of accounts `RoleAssignment::mayChange` lets them give the role to: not their own account, not a role at an HR admin's own level, nobody without `users.update`. The notice links to `/settings/users?title=held`. It is listed in `always-delivered-notifications.php`: it tells an admin that something waits for them, and muting it leaves the account waiting unseen. No new `withoutGlobalScope`. The first sweep after release counts every account already waiting as new, so each organisation with any gets one notice. Tests: `HeldTitleNoticeTest` (17). Not tested: a dispatch that throws, and a listener that throws (its `finally` forgets the tenant; only the normal path is pinned). A listener retry after one recipient's mail fails sends the in-app notice again to those told before it. Strings in en, am and om; the am and om wording is mine, matched to the Users page's own terms, and needs a native reading. The first release's listener declared its services on `handle()`, which a queued listener never receives, so every notice failed on a real worker; found by an end-to-end run on MariaDB with `queue:work`; fixed by constructor injection, tests now send the event through the dispatcher, and the sweep's memory key moved to v2 so the accounts it wrongly remembered are announced once.

### 25ax. A list re-added after an undo could not be finished: found and fixed 2026-11-24

**What was believed, and what a failing test showed.** Read from the code, then proved before anything was changed. `employees` has `unique(['tenant_id','employee_code'])` and the model soft deletes, so an archived person keeps their number. The commonest correction (a wrong file is added, "Undo this list's additions" archives the people, the corrected file reuses their numbers) had these results on the unfixed code:

- **Proved.** A row matched to the archived holder (outcome `archived`, action `defer`) could be set to "add as new" at `PATCH /rows/{row}`, and the commit then threw `UniqueConstraintViolationException` at the insert (SQLite: `UNIQUE constraint failed: employees.tenant_id, employees.employee_code`) and answered 500. The chunk's transaction, cursor and status rolled back with it, so every retry failed on the same row.
- **Proved.** A list already `committing` whose failing row was past the first chunk stayed there: the first slice committed, the second answered 500 on every request, and `PATCH`/`DELETE` answer 409 and undo needs `committed`. It could only leave through the 30-day cleanup.
- **Proved.** Both sides carrying national IDs that differ: the resolver answered `new` (not `probable`: an archived holder with a contradiction falls to `new`) and the default action was `create`, so the commit crashed with no reviewer choice at all.
- **Proved.** The same crash against a current holder: a `probable` row (same number, different national IDs, so the resolver will not call it the same person) set to `create` was accepted and crashed the commit.
- **Proved.** The badge number's index is not unique and `admit` never looked: a row for a new person with `b-100`, committed, left two records with `B-100` and `b-100`, while the form refuses a held badge (`StoreEmployeeRequest`, archived included). Shown with a throwaway test run against the unfixed source, as was the current-holder crash (`PATCH` 200, commit 500).

**The rule now.** A number another record of the organisation holds, archived or current, is never given to a new person (`Services/Migration/HeldNumbers`, `HeldSet`).

- Staging adds the warning `number_held` and turns a default `create` into `defer`; a held badge adds `badge_held`. The check is one query per chunk, states `tenant_id` on the same chain, compares codes through `employee_code_normalized` and badges with `LOWER()`, reads archived people with `withTrashed()`, and adds **no** `withoutGlobalScope` call (the inventory is unchanged). A number held in another organisation is not held.
- The warning stores the number, whether the holder is archived or current, and the holder's internal id (the staging payload is encrypted and never published). The message is made when the row is read and names the holder only to a viewer for whom `Gate::allows('view')` holds; the lookup carries the tenant scope. The response shape is unchanged: `code` and `message`.
- `PATCH` with `create` on such a row answers 422. At commit, under the lock, the row is asked again: held means `deferred`, unprocessed, nothing thrown; a held badge is left off and the warning kept. The exception is a row that was going to link to someone who appeared since the review, which still links.
- Belt and braces: the insert runs in a nested `DB::transaction` (a savepoint) and a unique violation on `employee_code` is treated as `deferred`. Proved on SQLite with a `HeldNumbers` that sees nothing, and the next row of the same chunk is still made. **Not proved on MariaDB or MySQL 8**: no database server was reachable, and none was started. A failed statement does not abort a MySQL transaction, and the savepoint is released by the rollback, but that is reasoning, not a run.

**Not done.** The plan limit is still counted over every `create` row before the chunk, so a held row is counted for a seat it will not use. That can only refuse early, never overfill. The setup wizard shows the same warnings through the same payload; its own screen was not opened.

### 25ay. Archive and restore a selection of people: built 2026-11-24

Archiving (the soft delete) was reachable only through the API or "Undo this list's additions"; no screen listed archived people, and nobody could restore one except through a duplicate warning. An HR team that added people by mistake had no tool.

- **The rule.** Archiving is for a record that should not exist: added by mistake, or twice. A person with **any history** is not archived, and is kept with the reason; they leave through a status change, which keeps the record and runs offboarding. "History" is exactly `AdditionUse::reasons` (attendance, signed_in, payroll, leave, overtime, documents, hr_records, in_charge, assigned), the definition the import undo already used; there is no second one. Nobody archives the record linked to their own login (`self`).
- **One archiver.** `App\Services\Employees\EmployeeArchiver` holds the per-person work that `ListUndo` had inline: the use check, `delete()`, the `employee.deleted` audit row and closing a login nobody signed in to. `ListUndo` and `POST /employees/bulk-archive` both call it, so they cannot drift; `UndoListTest` passes unchanged, audit payloads included. `App\Services\Employees\EmployeeRestorer` does the same for restore (seat count under the plan lock, `employee.restored`, the webhook), for `POST /employees/{employee}/restore` and the bulk one.
- **`POST /employees/bulk-archive`** (`employee.delete`, 1 to 200 distinct ids). Without `confirm` a preview that writes nothing; with `confirm: true`, each person in their own transaction, the row locked and use re-checked at that moment. The org scope and the identical 422 for another organisation's, a nonexistent, or an out-of-reach id are the code `BulkUpdateRequest` uses (`ResolvesBulkEmployeeIds`). **An already archived id is not an error**: it is found with the archived and reported as `already_archived`, so the same confirm twice changes nothing the second time. Audit: `employee.deleted` per person with `via: bulk_archive`, and one `employee.bulk_archived` summary when anything was archived.
- **`POST /employees/bulk-restore`** (`employee.delete`, 1 to 200): `restored`, `unchanged` or `failed` per person, with the error (for example the plan's seat limit). A restore does not reopen a closed login.
- **`GET /employees?filter[archived]=1`**: only archived people, `employee.delete` required (403 otherwise), same org scope, search and sort. `EmployeeResource` gained `archived_at`.
- **Screens.** The bulk bar offers "Archive" to whoever may delete employees: a preview dialog (how many, who is kept and why), then "Archive N people". The status filter has an "Archived" entry, set apart from the statuses; in that view names are not links, a column shows the archive date, and the bar offers only "Restore". A selection above 200 goes in slices of 200 and the dialog shows the combined answer. The reason words are one module, `useArchiveReasonText`, shared with the undo dialog.
- **Not built.** Export of the archived list (the export endpoint ignores `filter[archived]`, so the two export buttons are disabled in that view). The Amharic lines are listed in `docs/i18n/AMHARIC-REVIEW.md`; the Afaan Oromoo lines are unread by a native speaker.

### 25az. Accepting differences for many rows: built 2026-11-24

**What was wrong.** A difference between a corrected file and ETHR is written only where it is accepted on that row, so correcting 300 people took 300 rows of ticks. The shortcut has a failure to design against: a file whose numbers are shifted by a line matches every row to the wrong person, and a bulk accept would rename them into each other.

**What it does.** `POST /migration/batches/{batch}/accept-differences` (`MigrationController::acceptDifferences`, `WorkforceMigrationService::acceptDifferences`; behaviour in `docs/MIGRATION.md`). Only the named fields are accepted, and the screen leaves identity and hidden fields unticked (`UNTICKED_BY_DEFAULT` in `accept-differences.tsx`). A row set to merge into a person whose name shares no word with it gets the warning `maybe_other_person` and is left out. `IdentityResolver::namesShareNothing` moved to `PersonName::shareNothing()` and `overlap()`, with no change to the resolver; staging uses `overlap()`. One acceptance code, `StagedChanges::withAccepted()`, serves this and the per-row accept.

**Measured.** `StagedBulkAcceptTest` (25 cases): named fields only; identity only when named; taken, non-conflict and job fields never accepted; a person out of reach counted and unchanged; salary and TIN dropped and counted without the pay permission; `maybe_other_person` held, recomputed, shown translated; the commit still refuses a value that moved after the accept; a cursor over three slices; the 409s and the 404; the audit rows. The cross-tenant sweep, both smoke tests, the controller inventories and the language parity test pass with the route. No new `withoutGlobalScope`: the inventory is unchanged.

**Default for a flagged row (2026-11-24, owner decision).** A row carrying `maybe_other_person` now defaults to `defer`, not `merge`, so committing the list writes nothing to the person it was matched to by number unless a reviewer chooses merge on that row; the warning stays on deferred and merged rows and goes on skip or create. It applies to completing lists too, and no `number_held` warning is added to such a row. A name ETHR made up is not compared (`StagedChanges::isMadeUpName`), so a placeholder-named person is not flagged and a completing list still merges into them. Bulk accept is unchanged: it only walks merge rows, and still holds a flagged row the reviewer set to merge. The review screen already offers merge on a deferred row, so no frontend change.

**Not measured.** MariaDB and MySQL 8 (none was started; the contract was regenerated against SQLite). No browser run of the dialog: Vitest only. A name ETHR made up ("Device user 17", `StagedChanges::isMadeUpName`) is left out of the comparison, so such a person is not flagged.

### 25ba. The monthly timesheet reads what payroll reads: built 2026-11-24 (timesheet upgrade, PRs 1 and 2)

The Monthly timesheet report worked out its own figures beside payroll: a per-day `ExpectedDays::onDate` loop, overtime from `overtimeMinutes()` (the minutes past the shift's end, with no rate type), and an "absent" guard that looked only at the records the viewer could see. HR could be shown a number payroll would not pay. It also had no late or early minutes, no scheduled hours, no day grid and no status.

- **One ledger.** `App\Services\Attendance\TimesheetLedger` builds an employee-by-day reading of a period, in one pass for everyone, from the functions payroll reads: `ExpectedDays` (the kind of day, and `leaveBetween()` for the leave's type), `ShiftMatcher` (shift and rest days, batched), `AttendanceEngine::lateMinutes()/earlyMinutes()` (the code that rated the punch), `PeriodOvertime` (below), `AttendanceReconciliation::forPeriod()` (what is still to fix), `PayrollPeriodLock::closedDays()` (the released days) and `PayrollEngine::attendanceInUse()` (the guard against calling everyone absent where attendance is not used). `TimesheetLedgerTest` pins it to payroll: the same overtime by rate, unpaid and Art. 85 sick days, absent days and closed days.
- **One overtime arithmetic.** `PayrollEngine::gatherOvertimeByType()` keeps its own record query (and its tenant-scope bypass, so the inventory is unchanged) and hands the records to `App\Services\Payroll\PeriodOvertime::tally()`, which is the loop it always ran, moved. The ledger calls the same method. A tenant-isolation note: the ledger reads through the tenant scope plus an explicit `tenant_id`, so a caller with no tenant resolved gets an empty, all-pending sheet and no error.
- **The report source changed in these ways**, all of which move a figure toward payroll's: `overtime_hours` is the sum of payroll's five rate buckets (it was the minutes past each record's shift end, so a rest-day or holiday punch with no overtime window showed 0 while payroll paid it whole); a shift recorded twice counts its hours once, as overtime does, and its late and early flags once; "absent" uses payroll's organisation-wide guard; people who left before the span or are hired after it are not read at all, so they cannot fill the size limit. The columns it had are kept, with the same names and meaning, so saved reports, schedules and API keys that name their columns work unchanged; a saved report or API call that names none now gets all 27 columns where it got 12, so a consumer reading a CSV by position must name its columns; 15 columns are added (rest, missing-punch and early days, late and early minutes, the lateness minutes an approved correction decided to deduct, scheduled and short hours, overtime hours per rate bucket, unapproved overtime hours, days over the overtime limit). The existing report tests (`ReportPackTest`, `ReportHonestyTest`, `ReportConfigAndSchedulingTest`, `ReportPeriodTest`, `ReportGroupTotalsTest`, `ReportBuilderTest`) pass unchanged.
- **`GET /reports/timesheet`** (`report.generate`, the `reports` feature and throttle): a page of people with one cell per day, row figures, totals over everyone matched and department subtotals, the overtime rate columns (one per distinct rate the organisation pays, so holiday and holiday-night share a column while both are 2.5), the rules applied (shifts with their grace, early-departure and break minutes, the merge window, night-shift dating, auto check-out, the statutory overtime window and limits, the reconciliation mode) and the status. Filters: `from`/`to` (an end date needs a start) or `month`, department, branch, shift, employment status. The figures that move pay (`unpaid_leave_days`, `sick_half_days`, `sick_unpaid_days`, `payable_days`) are in the response only for a viewer who holds `payroll.viewAll`, as the payroll source is, and are not even computed for anyone else (`with_pay` says which).
- **The status is derived, never stored**: `paid` (payroll has released every employed day), `part_paid`, `exceptions` (a punch is still open or pending), `reconciled` (the days are over and nothing is open), `open`. There is no sign-off table. It speaks for the people the totals cover and no others: the open exceptions are counted for the people listed (a department filter or a department-scoped viewer does not see another department's count), and past the size limit it is `null`.
- **What the figures mean.** Late, early and missing punch are reasons about a present day, not a partition of the days: the partition is present, absent, pending. A day is shown by one letter (missing punch before late before early) and counted in each flag it has. `late_minutes` is lateness observed; `lateness_deduct_minutes` is what payroll will deduct. `payable_days` is calendar days employed less unpaid leave and Art. 85 unpaid sick days, payroll's own figures; absences are flagged on the run and never deducted, so they are not taken off. Short hours are counted per day over, so a long day does not buy back a short one, and approved leave is never short. `check_ok` goes to sources the cells were not built from (the workdays ExpectedDays named, the present days in the records, the overtime in the tally, the worked minutes), so a green row means something.
- **Measured 2026-11-24** (`tests/Performance/ResponseTimeTest.php`, native PHP on SQLite, on a development machine other sessions were also loading, so read them as an upper bound): a page of 25 out of 1,000 people by 31 days answers in 14.9 s (budget 30 s); the same request with totals over 200 people, 9.9 s; the report source over 200 people, 10.8 s. A first version that read all 1,000 for the totals took 141 s, which is why there is a limit: `TimesheetReport::MAX_PEOPLE` = 200. Past it the grid still pages through everyone but leaves `totals` and `department_subtotals` out (`complete: false`) rather than show them for a part, and the report source is cut at 200 and says so (`truncated`), until a department, branch or shift narrows the list. The limit bounds the ledger, not everything: the employee list, `AttendanceReconciliation::forPeriod()` (one pass over the whole organisation, cached) and the rate columns still scale with the organisation, so a page of 25 out of 2,000 people can approach the 30 s a request is given; a shift filter also reads every listed person's shift, and without one only the page's are read. What took the time was not the ledger's own queries (17 for 150 people) but the arithmetic over each record: `PeriodOvertime::tally` re-parsed each record's timestamps on every comparison in `OverlappingAttendance::skipped`, which now reads each once (same result, `OverlappingAttendanceTest` unchanged). The rest is `AttendanceReconciliation::forPeriod()` (4.7 s for 300 people, cached ten minutes) and `PayrollEngine::unexplainedAbsencesFor` (2.4 s for 150).
- **Not measured.** Memory on the host: the test process peaks at 138 MB, but that includes the 1,000 employees and 22,000 records the test itself seeds, so it says nothing about a request. The ledger reads 150 people at a time and only the columns a cell needs; whether a 200-person request fits 128 MB has to be read on the host. The pay-moving figures (`gatherUnpaidLeaveDays`, `SickLeaveTiers::inPeriod`) run once per person, about 3 queries each. A half-day leave makes the whole day `ON_LEAVE`, which is `ExpectedDays`' existing rule. A workday with no shift (the organisation's working week alone) schedules 0 minutes.
- **Not built.** The grid screen (PR 3), the A4 landscape PDF with signature blocks (PR 4), Excel (Reports step 4), the related reports (PR 5). The Amharic and Afaan Oromoo field labels are new and unread by a native speaker.

### 25bb. Bulk job title, supervisor, team and cost centre, and "select all matching": built 2026-11-24

`POST /employees/bulk-update` moved people between departments and branches and changed their status. It now also sets a **job title**, a **supervisor**, a **team** and a **cost centre**, and the employees list can name everyone its filter matches so the same action reaches them. Grade, salary and shift are not bulk fields (owner decision).

- **One path with the edit.** Each person's job fields are applied by `EmployeeUpdater::update()`, the class `PUT /employees/{employee}` runs (stored values, `employee.updated` audit row, webhook), inside the per-person transaction the controller already used. It is the same code, so there is no second way to write these columns. The bulk's own `employee.bulk_updated` row now carries the new fields (`auditedFields`), by public id. Two audit rows per changed person is deliberate: one is the edit, one says it came from a bulk run. Department and branch still use the direct write they always had; they were not moved onto the updater.
- **No locked job fields exist to honour.** The brief expected a refusal for people with dated job history. The single edit has none: `UpdateEmployeeRequest` accepts `position_id`, `team_id`, `cost_center_id` and `supervisor_id` for anyone it can reach, and `PersonnelActionService` is a separate, scheduled route to the same columns. Bulk follows the code, so it refuses nothing the form allows.
- **Position drives access (§25aw).** The model's `updated` hook calls `PositionAccess::syncEmployee($employee, currentActor())` when `position_id` changes, and the updater saves through the model, so a bulk title change reaches the login by exactly the rule an edit does: the role moves only if `RoleAssignment::mayChange` lets the signed-in person give it. Nothing in the controller sets a role. Each result carries `access_held` (the login follows its title and its role differs from what the title gives), so the screen can say it waits on the Users page. Tests: an HR admin bulk-gives a `dept_admin` title (applied) and a `finance_admin` title (held, identical to the same change through `PATCH`, both in `heldQuery`); a person without `users.update` gives nothing; nobody's own access moves through their own record.
- **Supervisor.** The two rules lived inside `ValidatesRelationTenancy` (not yourself; not someone who supervises you further up, A-Z review C-08). They are now `AppSupportSupervisorChain::refusal()`, called by that trait and by the bulk per person, so the two cannot differ. A refused person is a `failed` result with the form's own message (`employee.supervisor_self` / `supervisor_loop`) and the rest of the selection is still done; the check runs only for a person whose supervisor would change. An archived or other-organisation supervisor, position, team or cost centre is the generic 422 `validation.exists` through `ValidatesRelationTenancy` and `EmployeeRelations::MAP`, the same message as a nonexistent id (a test compares them per field).
- **Reach.** Unchanged: the controller still narrows to `scopeAccessibleEmployees` and refuses the whole request, with the nonexistent-id message, when any id is outside it. Tests read the message for an outside id and a missing id and require them equal.
- **`GET /employees/ids`.** Read only. It takes the list's own `search` and `filter[...]`, applied by `AppSupportEmployeeListFilters::apply()`, which is now what `EmployeeController::index` calls too (the filter block moved out of `index`, unedited, so the set the screen counts and the set the endpoint names are one code path; the export still carries its own older copy of the same filters and was not touched). It applies the requester's org scope first, needs `employee.viewAny` (and `employee.delete` for `filter[archived]`, as the list does), orders by id, returns at most 2,000 public ids and says `total`, `capped` and `cap`. No endpoint mutates by filter: the screen sends those ids to `bulk-update` / `bulk-archive`, which authorise each person again.
- **Screen.** When every row of the page is ticked and more people match, the bar offers "Select all N people matching this filter"; it reads the ids, shows how many are selected (and that only the first 2,000 are, when capped), and "Keep this page only" undoes it. Any change of search or filter (status, department, branch, records-to-fix, nationality review) remounts the table and clears the ticked rows, so the matching selection cannot outlive the filter it was made under (`employees-archive.test.tsx`, "Select all matching, on the employees page"). Unticking a row also ends it; a sort or page change does not alter who matches and is not a reset. Job title, team and cost centre are plain selects of the organisation's lists (the same lists the edit form uses, fetched only when that dialog is open); the supervisor is the server-searched `EmployeeSearchSelect`, not a Radix Select of every employee (the devices page froze on that). A long selection goes up in slices of 100 (`BULK_UPDATE_SLICE`; the server takes 200, and each person is a transaction with an edit, audit rows and a webhook), stopping at the first failed slice; the answers are added up. When anyone was refused, was already as asked, has a role waiting, or a slice did not go, a "What happened" dialog lists those people with the reason. Sign-in still acts on the ticked page only; archive takes the whole selection and slices as before.
- **Contract.** `generated.ts`, `openapi.json` and `api-reference.json` regenerated (`npm run generate:api`) against a scratch SQLite database, never a real one. The diff is the four new request fields, the `ids` operation (`ids: string[]`, `total: number`; the controller builds `ids` as a typed `list<string>` and casts the count, because Scramble typed them as an object and a string otherwise), `access_held: boolean` on each bulk-update result, and the order of the list's own query parameters. `search` on `/ids` has no length limit, as on the list. A controller saved with CRLF line endings makes Scramble put whole docblocks into `summary`; keep PHP files LF.
- **Proof.** `tests/Feature/Employee/EmployeeBulkJobFieldsTest.php`: each of the four fields (set for two people with both audit rows; unchanged; another organisation's id equals a missing id's message; out of reach changes nobody; an archived title or supervisor is a 422; together with a status), supervisor self and loop (and the same loop refused identically by `PUT`), the access rule above, and the ids endpoint (filters equal the list's count, cap and `capped` at 2,001 people, reach, tenant isolation, 403). Vitest in `bulk-actions-bar.test.tsx`: the offer, the 100/100/50 slicing of 250 ids with answers summed, the capped line, and the combined answer with a refusal and the unsent ids after a failed slice. `CrossTenantRouteSweepTest`, `TenantScopeBypassInventoryTest` (no new `withoutGlobalScope`; the count did not move), `EmployeeUpdaterParityTest`, the bulk update, archive and tenancy tests and `EmployeeRelationScopedValidationTest` pass.
- **Not verified.** No browser journey was run and no MariaDB was reachable; the endpoint is plain Eloquent and the contract was generated on SQLite. The 100-person slice was not timed against production's 30-second limit. A webhook for each person is sent inside the person's transaction (the updater sends it after its own nested commit), so a person whose bulk audit row then failed would have had the webhook already; rare, and the same ordering the updater has when called inside any caller's transaction. Clearing a field (no supervisor, no team) is not offered in bulk; the form can. The Amharic lines are listed in `docs/i18n/AMHARIC-REVIEW.md`; the Afaan Oromoo lines are unread by a native speaker.

### 25bc. The corrected list brings the archived people back: built 2026-11-24

**What was wrong.** After a wrong list was undone, the corrected file reused the same employee numbers and every such row waited for review (25ax). The only way on was to restore each person by hand from the Archived view and add the file again.

**What it does.** A new row action `restore` (`MigrationStagingRow::ACTION_RESTORE`; behaviour in `docs/MIGRATION.md`, "Bringing an archived person back"). A row that holds an unused archived person's number, with a name that does not contradict theirs, defaults to it; a commit brings the person back through `EmployeeRestorer` and writes the file's details over the record.

**Where the code contradicted the first plan.**

- `EmployeeRestorer::restore()` took the organisation's seat lock, and the commit already holds it for the whole chunk (`PlanLimitService::serialised`); a cache lock is not re-entrant, so a naive call would wait out the lock and hold every row as busy. `restore()` now takes `seatHeld` (the plan's limit is still asked) and an audit payload.
- `MigrationStagingRow::resolvedEmployee` is a plain relation on a soft-deleting model, so it answers null for an archived person. The restore paths look the person up with `withTrashed()` on a query that states `tenant_id`; the relation is unchanged and no `withoutGlobalScope` call was added (the bypass inventory is unchanged).
- `ListAdditions` counted only `create` rows, so an undo of the corrected list would have left the restored people in place. `Additions` has a separate `restored` list, kept out of the comparison with the list's own `totals.created`; `ListUndo` archives them on the same terms.
- `flagHeldNumbers` exempted a holder who was the row's own match whenever `maybe_other_person` was present. For an archived holder that is now only a row that restores them, so a row waiting on a name mismatch keeps `number_held`.
- Unused-ness is asked once per chunk, at staging and again under the lock at commit (`AdditionUse` reads a table at a time; asking per row would be about thirty queries a row).

**Decisions to read.** A contract and an emergency contact the first list wrote are not written a second time; a bank account the file gives becomes the primary one. A field the file leaves blank is not blanked. Salary and TIN are written as a create writes them, without the pay-permission check an edit has, because the row is the reviewer's decision and the permission to restore is `employee.delete`.

**Not measured.** MariaDB and MySQL 8: the savepoint around each restore is proved on SQLite only. No browser run of the screen: Vitest only. The Amharic and Afaan Oromoo lines are unread. A restored person's sign-in is not reopened and no invitation is sent (EmployeeRestorer does not reopen a login, and a list sends none); not built.

Tests: `tests/Feature/Migration/RestoreFromListTest.php`, `src/src/test/migration-step.test.tsx`.

**Review fixes (2026-11-25).** Each test was written first and seen to fail.

1. *Seat limit.* The check at the head of every chunk counted only `create` rows, so a list's restores took seats nobody counted and a later chunk could 403 partway and leave the list in `committing`. It now counts `create` and `restore` rows still to do (not when completing), so the list is refused whole before anything is written. `counts the people a list brings back as well as the people it adds, and refuses before anything is written` (5 seats, 3 back + 3 new: 403, nothing written, not `committing`); `commits a list that fills the plan exactly`. The old test that held the one person without a seat now meets the upfront refusal and was replaced; the per-person `no_seat` path remains only for a seat taken after the check and has no test of its own.
2. *Swallowed concurrency errors.* `restoreRow` rethrows `DeadlockException`, `LostConnectionException` and anything `ConcurrencyErrorDetector` or `LostConnectionDetector` classifies, so the chunk rolls back whole (Laravel counts the level down without rolling back to the savepoint, so carrying on would leave a half-restored person or write in autocommit). A unique violation is `number_taken` only when its message names `employee_code`; any other is reported and held as `failed`. Tests: `lets a deadlock out of the chunk...`, `lets a lock wait timeout out of the chunk too` (a throwing `eloquent.updating` listener provokes them), `reports a unique violation that is not the employee number as a failure`, `still reports a unique violation on the employee number as a number taken`. Proved on SQLite only; the real rollback of the outer transaction after a deadlock is not observable inside the test's own transaction, so the tests prove the exception leaves and the row is not turned into a held one, not the server-side rollback.
3. *Undo pressed again on the first list.* `ListAdditions` now leaves out anyone a later list's processed `restore` row resolved to (`tenant_id` stated). `does not archive again the people a later corrected list brought back`; `still undoes the first list for the people no later list brought back`. `docs/MIGRATION.md` no longer says the screen offers undo once.
4. *The restore note on the screen.* "Adding this list brings them back" shows only for a row whose action is `restore` in a list that is not completing people. Vitest: `promises the return only on a row whose action is restore`, `promises nothing on a list that completes people, whatever a row says`.
5. *Badge.* `writeOver` keeps the `badge_held` warning on the row, as `admit()` does. `keeps a warning on a row whose badge another record took after the review`.
6. *Warning for a used person.* A row matched to an archived person who has been used, with a name that shares nothing, no longer says "choose restore if it is them": the warning keeps its code, carries `used`, and its message is the existing `restore_refused_in_use` (MigrationController::warningMessage re-renders it by code). No new string. `does not tell a reviewer to choose restore for a person who has been used`.
7. *Sign-in.* Documented, not built (above and in `docs/MIGRATION.md`).
### 25bd. Undo and a corrected file, from the lists card: built 2026-11-25

**What was wrong.** After a wrong list was added, the admin had to open the list before any undo button appeared, and after the undo the card offered no way on to the corrected file. The route was Employees, import, open the list, undo, paste again.

**What it does.** Frontend only; no server change and no new request on the Employees page.

- Each row under "Lists added recently" carries the existing `MigrationUndoButton` while `undone_at` is null. The button's own rules still apply: it shows only for `mode !== "complete"` and `employee.delete`. An undone row shows the "Additions undone" badge and no second undo.
- An undone row carries "Add a corrected file" when the host passes `onAddCorrected`. `migration-step.tsx` supplies it: it clears any interruption or open list and brings the paste box into view. Nothing is prefilled and the new list is not bound to the undone one; the corrected file brings the archived people back by number (25bc).
- The add-employee menu has "Lists you added recently", a link to `/employees/import#recent-lists`. The card is the anchor (`id="recent-lists"`). It appears only after its request lands, after the browser has looked for the anchor, so the card scrolls itself into view the first time it shows with that hash.

**Not measured.** No browser run: Vitest only. The Amharic and Afaan Oromoo lines are unread (`docs/i18n/AMHARIC-REVIEW.md`). The hash scroll on a real navigation is untested in a browser; jsdom does not scroll.

Tests: `src/src/test/migration-lists-in-progress.test.tsx` ("Reach from the lists card", 5 cases), `src/src/test/add-employee-menu.test.tsx`.

### 25be. The monthly timesheet as a day-by-day grid: built 2026-11-24 (timesheet upgrade, PR 3)

The screen for `GET /reports/timesheet` (§25ba). Nothing is computed in the browser: every letter, minute and total is what the API sent.

- **Where.** `/reports/timesheet`, opened from the Quick reports card (`monthly_timesheet` gets a second button, "Open as a day-by-day grid", which carries the chosen month as `from` and `to`). No new sidebar row, no reserved slug (`reports` already is one), a `ROUTE_META` entry with its `route.reports.timesheet.*` titles in en, am and om. `features/reports/timesheet/`: `api.ts` (the hook and the address-held filters), `codes.ts` (the closed list of codes with their letters, tones and names), `timesheet-view.tsx`, `day-drawer.tsx`, `rules-applied.tsx`.
- **The address is the state.** `useTimesheetFilters()` reads the month (`from`, `to`), department, branch, shift, employment status and page from the query string with `useSyncExternalStore`, as `useQueryTab` does, because the static export prerenders the page; a change writes back with `replaceState`. A reload, a shared link and Back open the same sheet. The month picker follows the viewer's calendar (Ethiopian months, Pagume included) and hands `from`/`to` in Gregorian dates.
- **Reused, not rebuilt.** `ReportMonthPicker` and `reportMonthRange`, `QueryBoundary` (loading, empty, error with retry, success), `ErrorState`, `Sheet`, `PageActions` + `PrintAction`, `usePrintTitle`, `useDateFormatters` (the weekday names and the reader's clock), `localizedName` for the Amharic names, `reportFieldLabel` for the column headings (the labels PR 2 added), `buildCsv`/`saveCsv`, `departmentsApi`/`branchesApi`/`useShifts` for the filters, and `useAttendanceList` for the punches behind a cell. The codes' letters are one list in `codes.ts`, pinned by a test against `App\Enums\TimesheetCode::short()`'s values.
- **Colour is never the only signal.** A cell is a letter on a semantic-token tint; a day payroll has paid has a ring; the check mark is an icon with a text alternative; the weekend shading is on the column heading.
- **A phone gets cards.** Below `md` each person is a card with the month as a strip of day buttons and six figures; the 31-column table is `hidden md:block`. The strip opens the same drawer.
- **The size limit is shown, not hidden.** With `complete: false` the totals and the status are replaced by a sentence naming the limit and what narrows the list (`reports_page.timesheet.too_many`).
- **Tests.** `src/test/reports-timesheet-screen.test.tsx` (10): a cell a day with its code, status and totals; the legend against the server's letters; payable days only when the API sent them; a row that does not add up; no totals or status past the limit; the drawer from a cell, with what was scheduled and worked and the correction link; no correction link on a paid day; the empty and error states; Amharic text and the Amharic name; the month in the address. `route-titles.test.ts` and the i18n check cover the keys.
- **Not run.** No Playwright journey at 375 and 1280, and the page was not opened in a browser: both need a signed-in stack, which was not up. The weekday names are the first three characters of the reader's short weekday, which is right for English and Amharic and has not been read for Afaan Oromoo. The Amharic and Afaan Oromoo lines (81 on the screen, 2 for the route title) are unread by a native speaker.
- **Not built.** The A4 landscape PDF with signature blocks (PR 4), Excel (Reports step 4), the related reports (PR 5), and hiding the pay figures behind `payroll.viewAll` on the screen is done by the API (PR 2), not here.

### 25bf. One word for an archived person on the import review screen: fixed 2026-11-26

Found by eye on production on 2026-11-26, on the import review screen and in the device enrollments dialog. One row showed two words for one state: the match line read "deleted earlier" while the sentence beside it read "Archived. Adding this list brings them back with this line's details." The key was already named `outcome_archived`, but its value said "deleted", and everywhere else in the product the state is "archived" (`employees.archive.*`). Only `setup2.outcome_archived` changed, in `en`, `am` and `om`: "archived earlier", "ቀደም ብሎ ወደ ማህደር የተወሰደ" and "duraan kuufame", taken from the existing archive vocabulary of the same files. `setup2.restore_note` and `setup2.restore_blocked` already said "archived" and were left alone. `device-enrollments-dialog.test.tsx` asserted the old English text and was updated. The Amharic and Afaan Oromoo values have not been read by a native speaker.

### 25bg. The monthly timesheet on A4 landscape, with signature blocks: built 2026-11-24 (timesheet upgrade, PR 4)

`GET /reports/timesheet/pdf` takes the grid's filters (`from`/`to` or `month`, department, branch, shift, employment status) and returns the sheet as a PDF. It prints what `TimesheetReport::grid()` returns, so the paper cannot say what the screen does not.

- **What is on it.** `App\Services\Report\TimesheetPdf` builds the data (public, so a test reads the words without unpicking a PDF) and `resources/views/reports/timesheet.blade.php` prints it: the letterhead, the title in English and Amharic whatever the reader's language, the period in the reader's calendar, who made it and when, the status, the filters and the shifts used. Section 1 is the days (number, ID, name in both languages with position, shift and device id, a column a day numbered in the reader's calendar with weekends shaded and paid days boxed); a page break; section 2 is the summary in the same order with a grand total row, then department totals when there are several, the legend of the thirteen codes, "how this is counted", and the signature lines. A real month of 12 people comes out as three A4 landscape pages with Noto Sans Ethiopic embedded in English and Amharic (page size and fonts read from the file; not looked at, since this machine has no PDF rasteriser).
- **One signature block.** `resources/views/pdf/partials/signatures.blade.php` replaces the English "Prepared by / Checked by / Authorised signature and stamp" that `payroll/statutory-schedule.blade.php` had in its own markup; both use it, the schedule with the same three English labels as before (now `report.signatures.*`, which also exist in Amharic and Afaan Oromoo). The timesheet adds a box for the stamp.
- **A limit, not a cut.** One printed sheet holds `TimesheetPdf::MAX_PEOPLE` = 50 people. More is a 422 on `department` that names the way to narrow the list, because a printed sheet that silently leaves people off is worse than none. Measured on a machine other sessions were loading: 100 people took 26.1 s with a 218 MB peak, which is too near the host's 30 s and 128 MB; 50 people take 11.1 s, 114 KB, 156 MB peak (the test process includes the 22,000 rows it seeds, so the memory figure is an upper bound). Dompdf's first run builds its font cache, which took 119 s in a fresh worktree; the report PDF has the same fonts, so a host that has made one already has it.
- **Words.** `report.timesheet.*` and `report.signatures.*` in en, am and om. Most are the screen's, copied from the locale files by a one-off script so the two read the same; the rest (column heads, "Generated :date by :user", the limit message, the payable-days note) are the page's own and unread by a native speaker.
- **Pay.** Payable days and its note are printed only for a viewer who holds `payroll.viewAll`, as on the screen.
- **Tests.** `tests/Feature/Reports/TimesheetPdfTest.php` (13): the download is A4 landscape; the title in both languages for en, am and om; a column a day numbered in the Ethiopian calendar; names, shift and device id; the legend, signatures and stamp; the rules sentences; payable days only for payroll's people; one overtime column per rate; Amharic and Afaan Oromoo render; the limit is a 422; only report holders; a bad filter; the partial. `tests/Performance/ResponseTimeTest.php` times a full sheet. Two screen tests cover the button (same month and filters, no paging; the API's reason shown when the list is too long).
- **Found in review (Opus, PRs 3 to 5) and fixed here.** The size refusal now counts the people first (one query) and throws before the grid is built: before, 51 to 200 people paid the whole ledger pass and then got the 422, the most common refusal and the most expensive. A shift filter is decided inside the grid, so it is still checked after. Payable days print after the early-leave days, where the screen has them. The screen's PDF error shows the API's sentence only for a 422 and its own translated line for anything else (it showed axios's English for a 500 or a dropped connection). `apiClient` no longer reads a downloaded Blob's MIME type as a problem+json type: a busy host's HTML page on a file download is now sent again like any read, and a JSON answer is still taken as an answer. The CSV names itself "this page" and carries the page number when there are several pages, includes the rate, payable, unapproved and limit columns the sheet has, and is disabled while the rows are the previous filter's; a page past the last has a way back.
- **Not fixed, noted.** The CSV is still the rows on screen, not everyone: each page request costs a ledger pass over the whole list, so fetching every page would multiply the cost; the Builder's timesheet source exports up to 200 people. The cell labels read the raw name and an ISO date. The PDF prints the employment-status filter as its code. Weekends are Saturday and Sunday, not the organisation's working week, on screen and paper. Memory at 50 people is 156 MB in the test process including its own seed data, which is not proof it fits the host's 128 MB.
- **Not built.** Excel (done in 25bk) and a queued file for a longer list (Reports step 4b); the related reports (PR 5). Not run: a Playwright journey downloading the PDF, and a look at the page in a PDF viewer.

### 25bh. The timesheet's related reports: built 2026-11-24 (timesheet upgrade, PR 5)

The plan's last step. The spec listed a set of reports around the monthly timesheet; most already existed, and the rest are presets over the timesheet source, because that source now carries the figures they need (§25ba), so there is no new engine, endpoint or table.

- **Already there, linked from the guide and not rebuilt:** Daily attendance (the Attendance page and the attendance source), Absence report (the `absences` preset), Leave balance (the `leave_balances` preset).
- **New standard presets** (`ReportPresets::PRESETS`, shown to every organisation, each run for the month on the Quick reports tab): `late_and_early` (late and early days and minutes, and `lateness_deduct_minutes`, the minutes an approved correction decided, sorted by late minutes), `overtime_by_rate` (hours in each of payroll's five rate buckets, the unapproved hours and the days over the legal limit, sorted by total overtime), `missing_punches` (missing-punch days, absent days and present days, sorted by missing days) and `attendance_by_department` (workdays, present, late, absent, leave and short hours, grouped by department with the group sums the engine already computes). The existing `lateness_by_department`, `overtime_by_department` and `attendance_by_branch` stay.
- **Not built.** A raw punch log per device as a report: `DeviceInboundPunch` is keyed by badge and device, not by employee, holds unmatched punches and up to 16 KB of raw payload each, and belongs to the Devices page's own inbox view rather than a report that a department head can run. The department-head and auditor views in the spec's list are the timesheet grid and these presets, within each viewer's reach.
- **Tests.** `MonthlyTimesheetTest` runs each preset as the Quick reports card sends it for a fortnight and checks its columns, then the late-and-early and overtime-by-rate figures against the same seeded days; `src/test/reports-related.test.tsx` checks the four cards, that only the monthly timesheet has the grid link, and Amharic.
- **Unread by a native speaker:** the eight new card texts in Amharic and Afaan Oromoo.

### 25bi. The model hard rule — stated by the owner 2026-11-12

[`../MODEL-ROUTING.md`](../MODEL-ROUTING.md) has carried a model policy since 2026-10-01: Sonnet
by default, Opus on an escalation list, "never use Opus for" a list of trivial work. What it did
not carry was a **review step** or a **deployment gate** — it said which model to start a task
on and nothing about who checks the result. The owner stated both on 2026-11-12 as a hard rule
for every session, in five steps: Opus plans, Sonnet implements, **Opus reviews and identifies
gaps**, Sonnet fixes verified issues, **E2E runs before deployment**.

**The one contradiction, and how it was resolved.** The existing file says never to use Opus for
documentation, renames, CSS or a small bug fix; the new cycle opens with Opus analysing. Read
literally, every typo fix would need an Opus plan. Resolved in favour of both: the cycle governs
a feature, a refactor, an engine change, or anything touching tenancy, payroll or attendance —
the work the escalation list already names — and trivial edits stay on Sonnet with no round trip.
The escalation test under *Cost Optimization* decides a borderline task. This reading is the
agent's, stated here so that it is visible and can be overruled rather than inferred.

**What is enforced and what is merely written down.** Only one lever in this is mechanical:

- `~/.claude/settings.json` held `"model": "sonnet"` and `"advisorModel": "opus"` on 2026-11-12.
  The default model was changed to **`opusplan`**, which the installed CLI defines as Opus while
  plan mode is active and the base model (Sonnet) for everything after it — verified against the
  shipped binary, which lists `opusplan` among the valid model settings and maps plan mode on it
  to Opus. The previous file is kept as `settings.json.bak-2026-11-12`.
- **That setting is weaker than it looks, and it was measured, not assumed.** The app reports the
  settings default as `opusplan` *and* reports that "the Code tab's model picker remembers its own
  choice per user" — which is why the session that wrote this section was running on Opus with
  `"model": "sonnet"` in the file. So the setting governs terminal sessions and sessions with no
  remembered pick; a desktop Code session follows the picker until the user changes it there. The
  mechanical lever covers one of the two places work happens.
- `~/.claude/CLAUDE.md` was created with the machine-wide copy of the rule, because this
  repository's files reach only this repository. It also carries the one authorisation the rule
  needs to be executable: Opus subagents for planning and review, never for implementation.

Everything else — the cycle, the review, the E2E gate — is **instruction, not enforcement**. No
test fails when a session skips step 3. Neither of those two files is in version control, so
neither is reviewable in a pull request; `MODEL-ROUTING.md` is the reviewable statement, and if
the machine is reinstalled the levers are gone while the document remains. That asymmetry is the
known weakness of this rule.

**On step 5.** `./scripts/gates.sh e2e-attendance` is the end-to-end suite this repository has;
it needs a running stack and a queue worker against the same database (§25j), so it does not run
on a bare clone and it is not part of the full sweep. A release that could not run it has not
satisfied step 5 — the honest report is *not run*, which is what the release steps in
[`../deployment/PLESK-GO-LIVE.md`](../deployment/PLESK-GO-LIVE.md) now ask for, rather than
silence.
### 25bj. Every scheduled command exited 255 on production: the PHP binary was the bare word `php` (2026-11-27)

**Measured** in `storage/logs/laravel-2026-11-26.log`: every `Schedule::command` task logged `exited 255` for the whole day. devices:sync 288, attendance-auto-checkout 288, attendance-push-reminders 288, devices-watch-silence 96, access-watch-held-titles 96, attendance-baseline 24, attendance-photo-retention 24, refresh-tenant-journeys 24, and once each attendance-purge-device-challenges, auth-purge-activation-codes, ethr-backup, invitations-send-reminders, attendance-pattern-scan. The first such line is 2026-11-09 08:25, the day exit-code reporting arrived (6f5e269328), so these most likely never ran on production. `Schedule::call` and `Schedule::job` events run in-process and were unaffected, which is why the heartbeat and `/api/v1/health` stayed healthy.

**Cause.** Under PHP-FPM, Symfony's `PhpExecutableFinder` does not return `PHP_BINARY` (the SAPI is not cli), and under Plesk's `open_basedir` its `is_executable` probes fail, so Laravel builds `'php' 'artisan' ...`. The shell then runs the first `php` on PATH, a different PHP that exits 255. The child's output went to the null device, so the reason was never visible. An environment variable would not have helped: the finder re-checks it with the same `is_executable`.

**Changed.** `App\Support\PhpCli::binary()` picks `config('cron.php_binary')` (`CRON_PHP_BINARY`), else `PHP_BINARY` under cli/phpdbg, else `PHP_BINDIR/php`, never probing the file system. `ScheduleCatchUpCommand` swaps Laravel's `'php' ` prefix for it on command events only, captures a default-output child's output to a temp file for the run and puts its last 1,000 bytes in the reported exception and the console line, and records the failure (task name and exit code only) so `QueueHealth::snapshot()` reports a `scheduled task ... failed` problem for 30 minutes. Stock `schedule:run` (local use only) is unchanged: it runs under the CLI, where Laravel already finds `PHP_BINARY`. Tests: `tests/Feature/ScheduledChildProcessTest.php`.

**Consequence.** Everything that never ran will start on the first scheduler call after release. The first-run list is in the pull request.

### 25bl. A dead-man's endpoint for scheduled work: `GET /api/v1/cron/tasks` (2026-11-27)

**The gap.** Every `Schedule::command` child exited 255 on production from 2026-11-09 to 2026-11-27 (section 25bj), 18 days, and nightly backups never ran. Nothing alerted. `/api/v1/health` answers 200 by design (its 503 means the site is down, and stopped background work is not that; the reasoning is in `HealthController`), and the failure problem added by #923 showed in `queue_detail` for only 30 minutes, under a 200 nobody reads.

**Changed.**
- `GET /api/v1/cron/tasks` (`CronRunController::tasks`): the same token, throttle and read-only contract as `/cron/backup`, excluded from the API contract. It returns `QueueHealth::snapshot()` with `task: tasks-check` and answers 503 when the status is not `healthy`, so a cron-job.org monitor emails on failure. It records no tick and no heartbeat.
- A scheduled task's failure now **persists until that task succeeds**, not for 30 minutes. `QueueHealth` keeps a map of task name to last failure under `ethr:schedule:task_failures`; `ScheduleCatchUpCommand` calls `recordTaskSuccess()` when an event ran and did not exit non-zero (a `Schedule::call` event, which has no exit code, counts as success). Entries older than 48 hours are dropped, so a task removed from the schedule cannot stay red forever. The snapshot adds one problem per failing task and a `failing_tasks` list (task, exit code, time). The old single-value key `ethr:schedule:last_task_failure` is never read. This supersedes the 30-minute window in 25bj.
- Tests: `tests/Feature/CronTasksEndpointTest.php` (7) and the updated `tests/Feature/ScheduledChildProcessTest.php`.

**Owner step, and a finding.** The `/cron/backup` monitor exists (cron-job.org job *ETHR backup and disk check*, daily 07:00 Africa/Nairobi, notifies after 1 failure and on recovery; verified in the console 2026-11-27) and it did fire: the owner's mail has failure notices on 2026-11-08, 11-19, 11-21 and 11-25. It has failed every day since, but cron-job.org emails only on a change of state, so the whole outage produced one email, which was missed. `docs/operations/CUSTODY.md` under-recorded the account (it named only the health monitor) and now lists all the jobs. The owner should add a second notification channel (a second person's address) and, after this is deployed, create a `GET /api/v1/cron/tasks` job by cloning the backup job (keeps the token header) with the URL changed and a schedule of every 15 minutes. Created before deploy, its first run would get a 404. Until it exists the endpoint is built and watched by nobody.

**Monitor added 2026-11-28.** The endpoint went live in release `4e65f77a4e6a` and the cron-job.org job *ETHR scheduled tasks check* was made that morning by cloning the backup job: `GET /api/v1/cron/tasks`, every 15 minutes, the token header carried over by the clone and typed by nobody, notifications as on the backup job. Its first scheduled run, 08:15:03Z, answered successfully in 1.7 seconds. The console's own test run could not be started (its button stayed disabled), so that scheduled run is the proof. The same morning confirmed section 25bj from the outside: the first automatic nightly backup, `ethr-20261128-010018`, is on the server, the day's log has no `exited` line, and the backup monitor went back to successful at 04:00Z after failing daily since 2026-11-25. The second notification channel is still not added.

### 25bk. Reports as an Excel workbook: built 2026-11-27 (reports upgrade, step 4a)

PRD FR-12.4 asks for PDF, Excel and CSV; Excel had been dropped from the plan and is now delivered for the ad hoc report and the monthly timesheet. The queued export, the list-page export and the notices are step 4b and are not built.

- **The writer.** `openspout/openspout` `^5.3` (installed v5.3.0; its PHP constraint is `~8.3.0 || ~8.4.0 || ~8.5.0`, so it accepts the host's 8.3; `composer audit --locked` clean). One class, `App\Support\Xlsx`, beside `Csv`: `Xlsx::render()` takes sheets (name, header, rows, optional lead lines above the header, optional foot lines such as the cut note) and writes them row by row to a temporary file, then returns the bytes and deletes the file. The header row is bold and frozen with everything above it, the first columns can be frozen, and sheet names are made safe (31 characters, none of `[]:*?/\`, unique). A cell is a number only when the caller passes a number. **A string is never a formula**: the writer's own `Cell::fromValue()` turns any string starting with `=` into a formula cell, which is the OWASP CSV-injection case in a different file type, so `Xlsx` builds each cell by type (`StringCell`, `NumericCell`, `EmptyCell`) and a test puts `=HYPERLINK(...)` in a name and asserts no `<f>` element is written.
- **Ad hoc export.** `GenerateReportRequest.format` accepts `xlsx`. `ReportController::export` calls the same `ReportEngine::generate()` and `presentable(..., spreadsheet: true)` as the CSV, with one new argument, `numeric: true`, which leaves `*_cents` columns as birr numbers (12345.5) instead of the grouped text "12,345.50"; dates and times are the CSV's own text, so the reader's calendar is kept. The same gates (`report.generate`, `payroll.viewAll` for the payroll source), throttle and `reports` feature middleware apply: it is the same route.
- **Timesheet.** `GET /reports/timesheet/xlsx` (same `TimesheetRequest`, gates and middleware as `/pdf`) renders `App\Services\Report\TimesheetXlsx`, which reads `TimesheetPdf::data()` so the people, codes and figures are the sheet's and no second ledger is computed. `data()` gained `$limit` and `$tooManyKey` for this: the workbook holds `TimesheetReport::MAX_PEOPLE` (200, the screen's own limit) and a longer list is a 422 on `department` (`report.timesheet.too_many_for_excel`, en, am, om). Two sheets: **Days** (organisation, English and Amharic title, the period in both calendars, who made it and when, the status and filters, then a row a person with the day numbers of the reader's calendar and the cell codes) and **Summary** (the figures as numbers, department totals when there are several, the grand total in bold).
- **Frontend.** `downloadReportExcel` (POST `/reports/export` with `format: "xlsx"`) and `downloadTimesheetExcel` (the PDF's download generalised, so a 422's sentence is shown as it is for the PDF); buttons on the Quick reports result, the Builder (disabled while the preview is out of date, and it sends the settings the preview ran with) and the timesheet screen. Strings `reports_page.download_excel`, `reports_page.excel_failed`, `reports_page.timesheet.download_excel`, `reports_page.timesheet.excel_failed` in en, am and om. The contract (`generated.ts`, `api-reference.json`) was regenerated against a freshly migrated scratch database.
- **Measured (2026-11-27, this machine, other sessions running).** 1,000 employee rows, 6 columns: 58,728 bytes in 0.93 s as a workbook, against 85,869 bytes in 0.40 s as a CSV (a request inside the test process, so bootstrap included). A timesheet workbook for 200 people over 22 days: 49,010 bytes in 11.7 s, +30 MB peak over the process's own use after seeding 4,400 attendance rows; nearly all of that time is the ledger pass the screen pays too. Not measured on the host.
- **Tests.** `tests/Feature/Reports/ReportExcelTest.php` (11): the file is a zip with the header, a known cell, a frozen pane and no formula; birr is a numeric cell; the cut note is the last line; sheet names; payroll refused without `payroll.viewAll`; organisation B never sees organisation A's rows and cannot reach its address; a department-scoped viewer and a direct-reports viewer get only their own people; an unknown format is a 422; the timesheet workbook has both sheets and the same people as `GET /reports/timesheet`; the timesheet's gates and another organisation's. Vitest: `reports-excel.test.tsx` (request carries `format: "xlsx"`, Amharic label, failure toast) and two cases in `reports-timesheet-screen.test.tsx`. The cross-tenant route sweep is unchanged: the new route has no parameter.
- **Not built.** Excel on a schedule: `ScheduledReportNotification` always attaches a CSV and `ScheduledReport` has no format column, so it needs a migration (step 4b, with the shared writer). The queued export, list-page export on attendance and leave, and the notice. Fills on the timesheet's cells (a code is a letter first; the PDF's tints are not carried). Amharic and Afaan Oromoo wording of the new strings is unread by a native speaker. The workbook was not opened in Excel or LibreOffice on this machine; its structure was read back from the zip.

### 25bm. Real dates in the Excel workbook (2026-11-28)

Section 25bk wrote every date and time in a report workbook as text: the ISO `Y-m-d` for `hire_date` and `date`, and `ReaderDates::localStamp()` text (`Y-m-d H:i`, the organisation's zone) for `check_in` and `check_out`. That was the CSV's own string handed to the writer, and a text cell cannot be sorted by date, filtered by date range or used in date arithmetic. The owner asked for real dates.

- **Changed (workbook only).** `ReportEngine::presentable()` takes a new flag, `realDates`, passed only by `ReportController::exportXlsx`. With it, the Gregorian date column is an `App\Support\XlsxDate` and the check-in and check-out columns are an `XlsxDate` with a time, built from the same `localStamp()` text, so a cell holds the organisation's wall clock (Excel has no time zones): 05:15Z is 08:15 for an Addis Ababa organisation. `Xlsx` builds an OpenSpout `DateTimeCell` for an `XlsxDate` and never guesses from a string, so an employee code that reads "2026-11-27" stays text and a string is still never a formula. A value that is not exactly `Y-m-d` (or `Y-m-d H:i`), including an impossible day such as 2026-02-31, stays the text it was; an empty value is an empty cell; nothing throws.
- **Formats and widths.** Number formats `yyyy-mm-dd` and `yyyy-mm-dd hh:mm` (custom formats, declared in `styles.xml`). Excel shows `#####` for a date wider than its column, so `Xlsx` sets a per-sheet width through `Sheet::setColumnWidth()`: 12 for a date, 18 for a date and time, never less than the heading plus two. OpenSpout writes the `<cols>` element ahead of the rows only when the workbook is closed, so the columns are collected as the rows stream past and the widths are set after the last row is read; no row is held back or materialised for this.
- **The Ethiopian column** (`report.ethiopian_column`, for a reader on that calendar) is unchanged and stays text: Excel cannot represent that calendar. The Gregorian date cell beside it is the one that sorts.
- **Not changed.** The CSV, the JSON preview, the PDFs and the timesheet workbook (it has no date cells) produce what they did. No migration, no contract change.
- **Tests.** `tests/Feature/Reports/ReportExcelTest.php`: the hire date is serial 46353 with `yyyy-mm-dd`; a date-looking employee code stays text; the date column has a declared width; an Ethiopian reader gets both columns; an empty date is an empty cell and an unreadable one stays text; check-in and check-out are date-times 08:15 and 17:30 with the CSV unchanged; the timesheet workbook declares no date format.
- **Not verified.** The workbook was not opened in Excel or LibreOffice on this machine; its XML (serial numbers, number formats, `<cols>`) was read back from the zip.

### 25bn. The plain-text part of an email stayed on the old template after a deploy (2026-11-28)

**Seen** on production after the greeting change in #935: a real email carried the new wording in its HTML part ("Hello,") and the old wording ("# Hello!", the old trouble-clicking line) in its text part. **Cause.** `Markdown::render()` compiles the view under a non-default echo format, which gives the HTML part its own compiled file, separate from the text part's; `CompilerEngine` remembers "already checked" by source path, so once the HTML part has rendered, the text part never checks its own file for expiry and runs the stale one until compiled views are cleared, which on production needs the maintenance token. **Changed.** `App\Support\Mail\FreshTextMarkdown` forgets that memory before the text render, and `AppServiceProvider` swaps it in with `extend()` (the framework's own binding sits in a deferred provider, so a plain `singleton()` would be overwritten when it loads). Test: `tests/Feature/Notifications/MailTextPartFreshnessTest.php` rewrites a template after both parts have rendered and asserts the text part follows; it fails without the fix. Needs a deploy, no migration; the stale compiled file is older than the template, so the first text render after the deploy recompiles it.

### 25bo. The Attendance rules settings page: reviewed 2026-11-28, plan written, nothing built

The owner asked for a close look at `/settings/attendance` on production (QA Audit), then for a plan. The review and the plan are one document: [`ATTENDANCE-SETTINGS-REVIEW-2026-11-28.md`](ATTENDANCE-SETTINGS-REVIEW-2026-11-28.md).

- **Read at** `origin/main` `2e001351bc`. The live page was read in Chrome, signed in, with nothing saved; one GET of the settings was sent from the page.
- **Found.** Twelve findings. The three S2: the audit entry of a save holds every field as sent and no earlier value (`AttendanceSettingController.php:61`); the page sends its whole form, so a stale tab reverts a colleague's change or, for HR after a payroll field moved, is refused 403; approving a missed-punch claim enters the engine as a `manual` punch, which the engine refuses while Manual entry is off (`CorrectionDecisionService.php:214`, `AttendanceEngine.php:199`).
- **Read, not run.** The third is from the code alone. No test was written or run for any finding; the plan's PR 3 starts with the test.
- **Not a finding.** `attendance_settings.grace_period_minutes` has no reader and no writer on purpose (`DATABASE.md`); the first report of this review called it an oversight and was wrong.
- **Documents corrected in the same change.** The admin guide said a branch could choose its own methods on the screen (the API accepts that, the dialog does not offer it) and its setup status table lacked three checks; `DATABASE.md` named a `shifts.grace_period_minutes` column that is `grace_minutes`, and listed attendance statuses and sources the enums do not have.
- **Not verified.** Saving, the phone layout, Amharic and Afaan Oromoo, and the audit log screen.
- **The same day, a second plan.** The owner brought a list of gaps that reach payroll, and each was checked against the code: [`OVERTIME-WORKING-TIME-PLAN-2026-11-28.md`](OVERTIME-WORKING-TIME-PLAN-2026-11-28.md). Measured there: the legal overtime rows are read by payroll alone (`PayrollEngine::overtimeLimits()`); a request is capped at 240 minutes by a literal (`OvertimeRequest::MAX_PLANNED_MINUTES`) and never checked against the week; the minimum age of 15 is checked on the create form only, not on update or import; every minute past a shift's end is overtime (`AttendanceRecord::overtimeWindow()`); a badge number with "/" is refused by three server rules and two page rules. The rules for workers under 18 were not read from the Proclamation for that plan, and it says so.

### 25bp. Golden cases for the attendance engine, and the rule register (2026-11-28)

**Added** (tests and documents only; no application code, migration or deploy): `docs/ATTENDANCE-RULES.md`, the register of every rule that turns punches into a day, each with an id and a state; `api/tests/Accuracy/`, a suite of hand-typed golden cases with its own `api/phpunit.accuracy.xml`; `./scripts/gates.sh accuracy` (opt-in, not part of `all`, needs no server); and `docs/production testing/12-ATTENDANCE-ACCURACY.md`. The suite sits outside `tests/Unit` and `tests/Feature`, so the collection count in the root `CLAUDE.md` is unchanged. Overtime multipliers in `PRD.md`, `PRODUCT_VISION.md` and `LOCALIZATION.md` were corrected to the statutory ones and `phases/PHASE_04.md` carries a note, each pointing at rule AR-OT-04.

**Measured.** 70 golden cases, each typed by hand from the register or the QA pack before the engine was asked, sent through `AttendanceEngine::record()` (a manual entry through `EnteredAttendance`) with the clock frozen at each punch, and read back through `lateMinutes`, `earlyMinutes`, `workedMinutes()` and `TimesheetLedger::build()`. First run: **67 passed, 2 recorded findings, 1 skipped as undecided** (AR-STATUS-07, seconds at the grace boundary), 72 assertions, about 50 seconds. After the triage below: **69 passed, 0 findings, 1 skipped**.

**The harness fails when the engine is wrong.** With `ShiftMatcher::calculateStatus` changed from "at or before the end of grace" to "before" (`lte` to `lt`), GC-STATUS-003 and GC-ZONE-002 went red, each naming rule AR-STATUS-01 and the two fields (status expected present, engine said late; late minutes expected 0, engine said 15). The other 67 stayed green, and the engine file was restored.

**The two findings, triaged: wrong hand values, not engine defects.** GC-DAY-005 and GC-DAY-006 (QA pack CON-002, rule AR-DAY-03): a second check-in from another method 3 and 5 minutes after the first leaves one live record, the earliest check-in kept and no conflict, as the rule says. The first draft of the two cases also said the second punch is answered as a duplicate. No document says that (CON-002 says "merged ... the other voided", and names no answer), so the value had no source; it was withdrawn at review, before any figure was reported from it, and the cases now assert the record state only. What the engine does answer, for the record: a new punch, merged. A check-in 6 minutes after the first (GC-DAY-007) is answered as a duplicate, as PUNCH-008 says.

**Read while this was built, not yet a case.** `calculateStatus` compares to the second, so a check-in at 08:45:30 against a grace ending 08:45:00 is rated late today. Whether that is right is rule AR-STATUS-07, undecided.

**Not built.** The oracle, the generated run, the metamorphic properties, mutation testing, the simulated month, the displayed-figures journey, the production check and the backtest. No accuracy percentage exists yet. Not covered by the golden cases: COR-002 (approval of a correction), the second half of CAP-002 (a rotation's rest day), and the 422 for a manual check-out 14 hours or more after the check-in, which is a request rule.

### 25bq. An independent oracle for the attendance engine, and the first engine defect it confirms (2026-11-28)

**Added** (tests and documents only): `api/tests/Accuracy/Oracle/`, a second implementation of `docs/ATTENDANCE-RULES.md` in plain PHP on `DateTimeImmutable`; `OracleCasesTest.php`, the oracle against every golden case; `OracleIndependenceTest.php`, an arch test and a token scan that fail if the oracle uses `App`, `Illuminate`, `Carbon` or `Database` or reads the clock; a `THREE-WAY` verdict in `GoldenCasesTest.php` when the engine disagrees with a hand value; `fixtures/shifts.php`, the shifts both sides read. The oracle was written by an agent allowed to read the register and its source documents only, never the engine.

**The register was made computable first.** Five rows were too vague to calculate from: the night window's edges (AR-OT-03: from 22:00 up to, not including, 06:00), a holiday on a rest day (new AR-OT-11: paid as a holiday), a rest day's night (new AR-OT-12, Implemented: rest-day time), how seconds are cut (AR-CLOCK-04: the difference, not each moment), and AR-OT-01, now "time worked after the shift's end, from the later of the shift end and the check-in". Seven golden cases were added for them, typed before the engine was run: 77 cases in all.

**Measured, final.** `./scripts/gates.sh accuracy`: **169 passed, 2 incomplete, 4 skipped** (252 assertions, 68 seconds). 79 golden cases. The oracle agrees with every decided hand value and finds both undecided cases by itself: GC-STATUS-005 (AR-STATUS-07) and GC-AUTO-004 (AR-NIGHT-05). The two incomplete are the engine defect below; the four skipped are those two cases, once in each suite.

**An independent review of the oracle** (an Opus agent that read the register and the oracle, never the engine) found where the register let an implementation choose, and three places the oracle itself was wrong. Acted on, the same day:
- **The oracle was wrong**: a check-in was absorbed by an earlier work date's open record (now rule AR-DAY-09, Decided; GC-DAY-012 added, and the engine agrees); automatic check-out as "after" the shift's end; a silent 1 minute default for automatic check-out.
- **The register was silent**: eight rows are now Undecided for the owner (AR-OT-13, AR-ABS-08, AR-CLOCK-06, AR-OT-14, AR-MIN-08, AR-NIGHT-05, AR-DAY-08, AR-CLOCK-07), and two that were Undecided follow from Decided rules (AR-MIN-07 early arrival, AR-OT-09 no overtime floor).
- **Agreement for the wrong reason**: GC-OT-003 and GC-STATUS-008 asserted values the register called undecided; they now rest on Decided rules.
- **The oracle read the answer key** (it took its dates and time precision from the hand values): it now gets the dates as the question and always returns seconds; `OracleComparer.php`, outside its namespace, is the only reader of hand values.
- **The independence test was easy to pass** (fully qualified `\now()`, `gmdate`, `date_create`, a non-recursive glob, non-transitive `toUse`): it now uses `toOnlyUse`, a recursive scan of every name token, and a self-test of 23 bad snippets.
- **An undecided rule now blanks a field only where its readings disagree.** `Oracle/Readings.php` computes each alternative reading; `OracleReadingsTest.php` holds 12 boundary inputs, each with a control one step away that must not be blanked. Across the 79 golden cases, AR-STATUS-07 and AR-NIGHT-05 blank one field each and the other Undecided rules none.

**A hand value withdrawn.** GC-AUTO-004 (a check-in exactly at the shift's end, then automatic check-out) was first typed "closed at 17:30" from a literal reading of "after the shift's end". The engine and the oracle both leave it open. No document settles that boundary, so the case is marked undecided (AR-NIGHT-05) rather than calling either side wrong.

**Engine defect, outvoted two to one.** GC-OT-010 and GC-OT-011: `AttendanceRecord::overtimeWindow()` starts at the shift's end whatever the check-in, so a second session from 17:45 to 20:00 on a shift ending 17:30 earns 150 minutes of overtime where 135 were worked after the end, and a record from 18:00 to 20:00 earns 150 where 120 were. `OvertimeClassifier`, `PeriodOvertime` and `PayrollEngine` read that window, so the minutes are paid. Recorded in `findings.php`, not fixed here: the fix goes in its own failing-test-first pull request.

**Shown to fail both ways.** Engine grace comparison changed from `lte` to `lt`: GC-STATUS-003 and GC-ZONE-002 failed, the oracle outvoted the engine. Oracle night window moved to 23:00: GC-OT-004 and GC-OT-012 failed in `OracleCasesTest`, before the review's changes and again after them. Each file restored.

**Not claimed.** The oracle is a second reading of the same register, not ground truth: a misreading both share passes. It models no money (multipliers, rates, limits, lateness deduction), no assignment precedence or rotations, no termination beyond the date, no answer for a merged or manual punch, and not AR-AUTO-03, AR-BREAK-05, AR-CLOCK-05 or AR-ABS-07. AR-DAY-08 and AR-OT-14 are exercised only by `OracleReadingsTest`, no golden case. No accuracy percentage exists yet; the generated run is step 3.

### 25br. Overtime counted from the shift's end for a record that began after it (2026-11-28)

**Found by the accuracy suite** (§25bq), outvoted two to one: golden cases GC-OT-010 and GC-OT-011, the oracle and the hand values against the engine.

**Cause.** `AttendanceRecord::overtimeWindow()` returned `[shift end, check-out]` whenever the check-out was after the shift's end, whatever the check-in. On a shift ending 17:30, a second session from 17:45 to 20:00 earned 150 minutes of overtime where 135 were worked after the end, and a record from 18:00 to 20:00 earned 150 where 120 were; a record from 21:30 to 23:30 earned 360 minutes (270 normal, 90 night) where 30 normal and 90 night were worked. Every overtime figure goes through that method: `OvertimeClassifier` on working days, `PeriodOvertime`, `PayrollEngine`, `TimesheetLedger`, the record API's `overtime_minutes`, `AttendanceIntelligence` and the reports. Rest days and holidays use `workedWindow()` and were right.

**Fix.** The window starts at the later of the shift's end and the check-in (rule AR-OT-01). The payroll calculation log is now **1.11**. `OvertimeAfterLateStartTest` holds six scenarios through `overtimeMinutes()`, the classifier and a payroll run: red 9 of 18 before the fix (normal 150, 150 and 270), green after. The two entries leave `tests/Accuracy/findings.php`.

**Measured.** `./scripts/gates.sh accuracy`: 171 passed, 4 skipped (undecided), none incomplete. `tests/Feature/Attendance`, `tests/Feature/Payroll`, `tests/Feature/Reports` and the overtime, overlap, engine, night-shift and tenant-clock tests: 1,097 passed; no existing expectation changed. Pint and PHPStan clean on the changed files.

**What changes for money.**
- **Approved and paid runs do not change**: their payslips were stored when they were calculated, and `PayrollPeriodLock` keeps their days closed.
- **A run processed but not yet approved** whose overtime moves is refused at approval with `attendance-changed-since-processed` (§25al) until it is voided and reprocessed, which then pays from 1.11.
- **Anything read again from records** (the timesheet, the record API, reports) shows the corrected figure, for paid months too, because overtime is calculated when read. For a paid month that held such a record, the timesheet then shows less overtime than the payslip paid. The payslip is not changed (owner decision 2026-11-10: a paid day's pay never changes).
- **Who was affected**: only records whose check-in is after their shift's end on a working day. That is a second session (a return after the shift's end or more than 180 minutes after leaving, §25r), or a person whose shift was wrongly matched. How many such records production holds was not measured.

No migration. Deploy is code only.

### 25bs. Session 0: the first accuracy session and its script (2026-11-28)

**Added** (tests, scripts and documents only; no application code): `scripts/accuracy-session.sh`, which runs the seven machine charters of an accuracy session in order under a deadline each and writes a draft session sheet; `docs/production testing/15-ACCURACY-SESSION.md`, the runbook; the sheet and report templates in file 10 sections 9 and 10; `docs/payroll/PAYROLL-RULES.md` and `docs/LEAVE-RULES.md`, the registers for payroll and leave; and the first report, `docs/audit/ACCURACY-REPORT-2026-11-28.md`. The four scopes of testing (calculation accuracy, functional, security and isolation, operational acceptance) are named, and the session signs the first only.

**Measured** on 2026-11-28 at 16:42 UTC, commit `3db6e406b2`, full script, exit 0, worktree clean. Conformance: attendance `tests/Accuracy` **171 passed, 0 failed, 0 incomplete, 4 skipped** (79 golden cases plus the oracle and independence tests); payroll golden payslips and tax points **30 passed**. The race test (`./scripts/gates.sh concurrency`) **passed**. Robustness and test strength: not built yet. The browser journeys: not run, no local stack. The production charter: not run, no `src/node_modules`. Undecided rules counted in the registers: attendance 11, payroll 12, leave 5.

**Shown to work and to fail safe.** A tester who had not seen the work ran a session from file 15 alone (exit 0) and named nine gaps, all closed. With the database port forced to 1, `races` was recorded `not run: no database server` and the exit was 0. A `sleep 20` under a 2 second bound returned 124. An unknown charter name and an output folder git would show each exit 2. Two independent reviewers worked payslips and leave figures from the registers alone, and their corrections were applied (payroll 16, leave 17). The conformance log holds no colour codes. A bug found on the way: the default origin for the browser journeys printed with a stray backslash, fixed.

**What it does not prove.** Every figure is a count of designed cases; none estimates real-world accuracy, and no interval is computed anywhere. The golden cases and the oracle share one reading of one register, so a misreading they share passes. Payroll has no register-based cases and no oracle, leave and the calendar are not measured, and no real data has been compared with a signed figure. The report lists candidate findings read from code and not run; none is a confirmed defect. Skips never fail the session, so exit 0 means the charters that ran passed, not that all of them ran.

### 25bt. Generated months against the oracle, properties of the engine, and late minutes on a day off (2026-11-28)

**Added** (tests, documents and one advisory CI job; no application code): `api/tests/Accuracy/Generator/MonthGenerator.php`, a seeded generator of one person's month in the golden-case format; `GeneratedMonthsTest.php`, every field of every employee-day through the engine and the independent oracle (§25bq); `PropertiesTest.php`, properties that need no oracle; `Support/engine.php`, the engine-side helpers shared with `GoldenCasesTest`; `generated-findings.php` and `property-findings.php`, with exact and pattern entries; the `attendance-accuracy` job in `gates.yml`, advisory, which uploads the report. Register: AR-DAY-10 (punches after leaving), and AR-DAY-03 now says the answer to a repeat is not stated. Guide sections 3b and 3c.

**Measured.** `./scripts/gates.sh accuracy`: 267 passed, 2 incomplete, 4 skipped (419 assertions, 533 s). Default run: base seed 20261128, 70 months requested and completed, 2,131 employee-days, 3,450 punches, zones Addis, Berlin (daylight saving), Dubai and Bogota, calendar June 2024 to May 2028.
- **Months with any disagreement: 17 of 70, every one the known finding below. Months with an unexplained disagreement: 0.** Days of one month are not independent, so this is the figure to read first.
- Per field, engine and oracle agree on every comparison that could have disagreed ("informative" in `summary.md`), except late and early minutes on days off: for example `overtime` 1,537 of 1,537, `worked_day` (the timesheet's own figure) 1,505 of 1,505, `live` 1,611 of 1,611, `class` 579 of 579, `absent` 59 of 59, `outcome` 64 of 64.
- An undecided field is compared too: the engine's value must be one of the rule's readings. Outside every reading: 0.
- Properties (15 months): replay with the same key, a resend of every punch after the month, a zone change (9 months: a Berlin month is skipped, since a daylight-saving hour is a real difference), a 30 minute delay (11 months), a method change and invariants per work date: 0 unexplained violations.

**Engine defect, found by the generated run** (seed 20261160 in its first form; GC-REST-001 and GC-REST-002, outvoted two to one): `AttendanceEngine::lateMinutes()` and `earlyMinutes()` rate a record against its shift whatever the day, and the status is rated `late` or `early_leave` on a rest day or a holiday. S1 worked 09:00 to 13:00 on a Saturday or a branch holiday reads 30 minutes late and 270 early, 300 missed. The timesheet zeroes them on such a day; `AttendanceReconciliation` does not: it lists the record as a late arrival with `missedMinutes()`, and `StoreCorrectionRequest` caps a lateness decision at the same figure, so lateness can be deducted for work on a day off, which is also paid as rest-day or holiday overtime. In the default run: 56 disagreements in 17 months, all on rest days. Recorded as `pattern:day-off-late-early`, not fixed here: its own failing-test-first pull request follows. A day of approved leave is left out of the pattern: how it is rated is undecided (AR-ABS-08).

**Found while building, fixed in the test only.** `AttendanceRecord::$zones`, a static per-process cache of each tenant's zone, leaks between tests because tenant ids repeat: a month read the previous month's zone (overtime 60 minutes off; 232 false zone violations). `accuracyForgetProcessState()` clears it; the cause is proposed as a separate fix. In production each request is a fresh process and the cache is keyed by tenant.

**An independent review** (Opus, read-only) found the first version's figures weaker than they looked, and each point was acted on before this was opened: undecided fields were skipped instead of checked against their readings; denominators were padded with comparisons that could not fail (now an "informative" column); work on a day off was almost never late (so the defect above was found by chance; the generator now produces such days); automatic check-out ran once a month (now every evening); a terminated person's status was never set, so the refusal never ran (now AR-DAY-10); check-in and check-out were compared without their date; `worked_day` was the test's own sum, not the timesheet's; two properties were true by construction.

**Not claimed.** The ledger-against-payroll check shares code with payroll, so it is a consistency check, not an independent one. Holidays (4 days), leave days with punches (12), days before hire (7) and after termination (11) are thin in the default run. Not generated: rotations, `break_in`/`break_out` punches, settings other than the defaults, punches arriving out of order, a night record carried in from the month before. Agreement here is between two readings of one register; agreement with what HR signs is the backtest's question.

### 25bu. Late and early on a day off: rated present, zero minutes, never a lateness deduction (2026-11-28)

**Found by the attendance accuracy suite** (§25bt): golden cases GC-REST-001 and GC-REST-002, outvoted two to one, and 56 disagreements in 17 of 70 generated months (`pattern:day-off-late-early`).

**Cause.** A record on a day with no scheduled hours for the person (a rest day by their shift or rotation, a public holiday of their branch) was rated against the shift as on a working day: shift 08:30 to 17:30 worked 09:00 to 13:00 on a Saturday read `late`, 30 minutes late and 270 early. The timesheet zeroed those minutes, but `AttendanceReconciliation` listed the record as a late arrival with 300 minutes, a lateness decision was accepted up to 300, and the punch answered "Checked in, 30 min late". Lateness could therefore be deducted for work on a day off that payroll also pays as rest-day or holiday overtime.

**Fix** (rules AR-MIN-06 and new AR-STATUS-08):
- **When rated**: on a day off a record is `present`, never `late` or `early_leave` (check-in, check-out, `reclassify()`, and so rejoin, manual entry and import). A record with no shift stays `pending`.
- **When read**: `lateMinutes()`, `earlyMinutes()` and `missedMinutes()` are 0 on a day off, so a record stored before the fix and a holiday added after the punch read right. The timesheet passes each cell's kind, so it makes no extra query.
- **Reconciliation**: such a record is never a late arrival or early departure (it can still be a missed punch or an automatic check-out); one `ExpectedDays::between()` lookup per run, only when lateness deductions are on and a late or early record exists (measured: +7 queries for the whole call, the same with 1, 6 or 9 late records).
- **Lateness decision**: refused, with the existing message for a record that is not late or early.
- **Each live punch** now asks `ExpectedDays::onDate()` once (a few queries); a check-out only when it left early.

**Unchanged on purpose**: a day of approved leave (how it is rated is undecided, AR-ABS-08); overtime; worked minutes; the payroll log version; **lateness decisions already approved on such a record**, which stay on the record and are still deducted by payroll (a person made them); stored statuses of old records, which the dashboards and team screens still count as late until the record is next reclassified. No migration, no backfill.

**A date-dependent test.** `AttendanceEngineTest` "attendance status is late when past grace period" punched at today's 09:00 on a Monday-to-Friday shift; it passed on weekdays only, and failed on the Saturday this was written. It is pinned to a Tuesday, with the clock set before the fixture so the shift assignment is in effect.

**Measured.** `DayOffLatenessTest`: 8 tests, 6 red before the fix, 8 green after. `./scripts/gates.sh accuracy`: 269 passed, 4 skipped (undecided), no recorded findings left. Attendance, payroll, reports, dashboard and engine tests: 1,186 passed plus the pinned one. Pint and PHPStan clean.

### 25bv. Accuracy cases for payroll and leave, and a calendar cross-check (2026-11-28)

**Added** (tests and documents only; no application code, migration or deploy): `api/tests/Accuracy/Payroll/`, 103 hand-valued case entries (one is the format's worked example), the harness that runs them through `PayrollEngine::preview()` or `process()` and `approve()`, and `api/tests/Accuracy/Oracle/Payroll/`, an independent oracle in whole cents; `api/tests/Accuracy/Leave/`, 131 hand-valued cases and five seeded properties; `api/tests/Accuracy/Calendar/` and `src/src/test/ethiopian-calendar-table.test.ts`, the PHP and TypeScript Ethiopian calendars against one table counted by a third implementation, 1900 to 2100; `RegisterConsistencyTest`; files 13 and 14 of the production testing pack. `./scripts/gates.sh accuracy` runs the PHP side. `tests/Accuracy` sits outside both testsuites, so the collection count in the root `CLAUDE.md` is unchanged.

**Measured.** Session sheet of 2026-11-28 18:56 UTC, commit `6ebca2c779`, worktree clean, conformance charter passed in 3 minutes 7 seconds: attendance 167 passed, 4 skipped; payroll 342 passed, none skipped; leave 102 passed, 7 skipped as undecided, 27 skipped as waiting for a signature; calendar (PHP) 9 passed; calendar and clock (TypeScript) 14 passed; shared guards 23 passed. The conformance log's payroll tally: 295 stated fields not comparable against the engine, and 130 fields withheld in 13 cases on Undecided rules. The statement is that the engine conforms to the register on 103 designed cases, never a rate.

**Separation.** The payroll cases and the oracle were written from the register alone, outside the repository, by builders who could not read the engine or each other, and were committed together (`24f608821f`). The history cannot confirm the separation.

**Three runs and a review.** Run 1 (`be8a5f1fea`): one disagreement, GP-PRO-009. A person in a payable status whose termination date is before the period had 0 days by hand and by the oracle, and the full period in the engine. PYR-PRO-01 held a sentence that gave nothing for that case while the code pays the whole period. The register was split (`2926c27c6e`): PYR-PRO-05 became Undecided, PYR-SICK-05 was added. The case is no longer asserted on the fields that depend on it, so a disagreement was resolved by changing the register, and a reader can judge that. Run 2 (`3dbe312114`): 79 asserted cases agree. An independent review then found holes, closed in `1659d6e3f3`: a stated field the reader could not answer passed silently and now fails unless listed with a reason in `engine-unexposed.php`; the reader computes no figure; cases on Undecided rules are compared on every field the oracle does not mark; the fixture checks the engine took each input; the preview test is a persistence check, not a calculation check. The review also found that cases cited rounding rules their numbers could not test, so the typists added 14 rounding cases blind (`c74c520919`). Run 3 (`6ebca2c779`): all 103 cases agree on every comparable field.

**Found.**
- **The engine's log does not carry day counts.** `days_in_period` and `days_employed` cannot be read from the calculation log (dates and a proration factor), so they are checked by hand value and oracle only: 295 stated fields. The figures after them are compared.
- **Two pack errors**, shown by the engine and the register together: 06 LR-002 (2 days on a Monday to Friday week, 3 only on a Monday to Saturday shift, GL-DAYS-015 and GL-DAYS-016) and 06 LB-010 (the Ethiopian year 2019 ends on 11 September 2027, GL-YEAR-003). Both corrected in place.
- **Two leave values were wrong, neither in the engine.** GL-DAYS-013 had no source and was retyped after LVR-DAYS-08. GL-REQ-020 was typed from a register example that named one holiday where two fall; the register was corrected and the case retyped as 3.
- **Two wrong comments** in `tests/Feature/Dashboard/ExecutiveMetricCorrectnessTest.php` gave an Ethiopian date a day early (Tikimt 20 and 23); the calendar gives 21 and 24. Corrected, no code changed.
- **A coverage gap**, found by `RegisterConsistencyTest` and since closed: five Decided payroll rules had neither a case nor an exemption.

**What it does not prove.** Of the 89 rules the payroll cases cite, 40 are Decided, 37 Implemented and 12 Undecided. An Implemented row was written from the code, so agreement on it shows consistency with the code, never that the code is right: a behaviour wrong in law that was copied into the register passes the hand value, the oracle and the engine. No payslip signed by the accountant, and no real leave balance, has been compared. The cases and the register share one reading. 27 leave cases wait for a signature, so leave is not signed off. Calendar anchors: 28, 4 independent of the project, none before 1930. Robustness, mutation testing, restated figures and displayed figures are not built.

### 25bw. Idempotency, races and restated figures, and the second accuracy session (2026-11-28)

**Added** (tests, one manual CI job and documents; no application code): `api/tests/Feature/Idempotency/` (five test files and `findings.php`, IDEM-01 to IDEM-09); `api/tests/Concurrency/IdempotencyRaceTest.php`; `api/tests/Accuracy/Restated/`, which reads the payslip PDF, the timesheet grid, workbook and PDF, the bank file and the schedules and holds each against the engine, with `findings.php`; `.github/workflows/mutation.yml` and `./scripts/gates.sh mutation`, a manual job that has never run end to end. They join the generated attendance months and properties (#951) and the attendance fix (#952, §25bu). The report is [ACCURACY-REPORT-2026-11-28-session-1.md](ACCURACY-REPORT-2026-11-28-session-1.md).

**Measured.** Session sheet of 2026-11-28 20:41 UTC, commit `195bb49708`, worktree clean, exit 0. Pest totals over the PHP suite: 751 passed, 3 incomplete, 38 skipped. Generated attendance months: seed 20261128, 70 months, 2131 employee-days, 3450 punches, 0 disagreements. Idempotency folder 25 passed; race tests 8 passed, 2 incomplete. Restated figures 10 passed, 3 incomplete. Strength was not run (the workflow is not on GitHub), nor the browser journeys (no stack), nor production (no saved session).

**Two engine defects, found by the race tests and not fixed here.**
- **IDEM-01.** Two `ProcessPayrollJob` handles on one run of 40 employees wrote 80 entries and a gross of 64000000 cents where one set is 32000000. No unique index on run and employee stops the second row.
- **IDEM-02.** Two accrual runs over 30 balances left `entitled_days` at 1254 where one run credits 660, 27 balances over-credited. The same race recorded 1100 and 20 in an earlier run, and 1232 and 26 in a commit message: the count changes because a race does not land the same way twice.
Whether either can happen in production is not established. A fix task is proposed for each.

**One finding in three outputs.** The timesheet grand total of worked hours reads 150.9 on the grid, the workbook and the PDF where the ledger's 9050 minutes are 150.8 hours: the footer adds the rows after rounding each to one decimal. Every other column agrees. The owner decides which total is right. Seven further gaps (IDEM-03 to IDEM-09) are clients misled or repeated notices, not wrong figures.

**Shown to fail.** The commit message of `0cc6eb54cf` records that the race tests for two payroll approvals, two leave decisions and identical leave requests each go red with their lock removed. Nothing else is claimed.

**What it does not prove.** Every figure is a count of designed cases or generated inputs, with no interval. The generated run is attendance only and agrees with a second reading of one register. The punch race calls the engine directly, not through HTTP. Mutation testing, a generated payroll run, displayed-figure journeys and any comparison with signed figures do not exist, so real-world agreement is not measured for any engine.

### 25bx. Two handles of one payroll run write one set of entries (2026-11-28)

**Defect (IDEM-01, found by `tests/Concurrency/IdempotencyRaceTest.php`, BASELINE 25bw).** Two `ProcessPayrollJob` handles released together on one processing run of 40 employees wrote 80 entries and a gross of 64000000 cents where one set is 32000000. `PayrollEngine::runEntries()` read who already had an entry once, at the top, and wrote batches of 100 each in a transaction of its own; nothing made two callers take turns, and `employee_count` and the totals were written by both. The defect is latent. A code reading on 2026-11-29 found no production path that puts two `handle()` calls of one run in flight at once: one queue row is handled at most once because `tries` is 1, the rows of one run form a single chain, and a database queue row is reserved by one worker. The continuation a deadline dispatches is dispatched after the computing has ended, so it does not overlap the original. Nothing but those three facts, all outside the engine, kept two handles apart, and the engine itself had no guard.

**Fix.** `PayrollEngine::computeEntries()` (new; `runEntries()` is now a thin wrapper that returns its `->run`, so its roughly twenty callers are unchanged) locks the run's own row `FOR UPDATE` as the first statement of every batch transaction and of the finishing transaction. The lock is a query-builder read that states `tenant_id` itself, so it adds no tenant-scope bypass and the inventory in `tenant-scope-bypasses.php` is unchanged. A run that is no longer `processing` takes no write and stops the chunk loop. After the lock the batch re-reads which of its own employees already have an entry and skips them; the lock comes first because MariaDB is REPEATABLE READ and the snapshot starts at the first non-locking read. Only the call that flips `processing` to `completed` writes the totals, and the new `PayrollEntriesResult` tells the job so (`completedHere`). `ProcessPayrollJob` announces completion (the `payroll.processed` audit row, the webhook and `PayrollProcessed`) only when its own call completed the run. The job's constructor and properties did not change, so no queue drain is needed for this deploy.

The branch has three more parts. **Unique index.** Migration `2026_11_29_000001_make_payroll_entries_unique_per_run_and_employee` adds a unique index `payroll_entries_run_employee_unique` on `(payroll_run_id, employee_id)` and drops the plain `pay_run_emp`. The unique index is added first and the plain one second, because on MariaDB the foreign key on `payroll_run_id` needs an index that leads with that column. Before it changes anything it reads for (run, employee) pairs with more than one entry; if there are any it throws, names up to twenty, and changes nothing. It never deletes or updates a row. **This deploy needs a migrate.** The code does not depend on the index, so code first and migrate second is safe. The engine does not catch the duplicate-key error on purpose: with the lock it cannot fire, and if a regression makes it fire the batch rolls back, the job fails and `failed()` clears the run. **`failed()` takes the same lock.** `ProcessPayrollJob::failed()` now locks the run row first (`tenant_id` stated, no new tenant-scope bypass), acts only if the status is still `processing`, then deletes the entries and marks the run failed; the log line, the audit row and `PayrollRunFailed` fire only when that call marked the run. Before, it deleted the entries first and updated the run second, the opposite order to a batch. **Three attempts.** The batch transaction, the finish transaction and the `failed()` transaction each make three attempts (`DB::transaction($callback, 3)`), so a deadlock (1213) or lock wait timeout (1205) retries instead of failing a good run and having `failed()` delete its entries. Each attempt locks and reads again. No deadlock pair was found among the writers of a run, so this covers a residual risk.

**What a doubled run costs.** Measured 2026-11-29 on SQLite, one process, before the index existed, with one person entered twice in a completed run: approval goes through, because nothing counts entries per person; the bank file lists and pays the person twice; each payslip withholds, so the person is withheld twice; the loan and cost-sharing balances move once at approval, by accident and not by a guard (`PayrollBalanceService::apply()` reads and locks every balance before applying any, so the second movement starts from the same figure); voiding the approved doubled run gives back twice, so the debt grows by one instalment.

**Verified.** Before the fix the race test failed with "Failed asserting that 80 is identical to 40". After it, the test passes (entries, distinct employees, `employee_count` and gross all one set, status completed, exactly one `payroll.processed` audit row). With the `lockForUpdate()` removed it fails again with the same 80 for 40, three runs in three. On SQLite the lock is a no-op, so the default suite proves only single-process facts.

Verified on 2026-11-29 on MariaDB 10.4.32 (local XAMPP, fresh scratch databases). The migration ran up, down and up, all three clean: after up the unique index is present and `pay_run_emp` is gone, after down the reverse, and the three foreign keys were intact each time. With one (run, employee) pair entered twice in an approved run, `migrate` exited 1 with the refusal naming the pair, the plain index was still there and both entries were untouched; after the fixture rows were removed, `migrate` succeeded. The index refuses a second entry with error 1062, duplicate entry for key `payroll_entries_run_employee_unique`. `tests/Concurrency/IdempotencyRaceTest.php`, each test run three times on commit `9b5bfd0430`: "writes one set of entries when two ProcessPayrollJob handles of the same run reach the database together" now goes on to approve the raced run, build the bank file and void it, and reads back that the 40 loans and cost-sharing balances moved once, the file lists each person once and the void gives back once; it passed 3 of 3 (20 assertions each). "leaves a run failed with no entries or completed with one full set when failed() races a live handle" (four runs of 110 people, `failed()` landing 150, 600, 1500 and 3000 ms after the handle starts) passed 3 of 3 (17 assertions each). No doubled (run, employee) pair was left in the scratch database afterwards. The `failed()` race test does not tell the old `failed()` from the new one: run against `ProcessPayrollJob.php` as it was before the lock-first change, it also passed 3 of 3, because the window is a few microseconds. So the lock-first order in `failed()` rests on reading the code (one lock order, run row first and entries second, in every writer), and the race test guards only the end state: failed with no entries, or completed with one full set, and no child dying on a deadlock.

Verified on SQLite, one process. `PayrollEntryUniquePerRunTest` and `PayrollDoubledRunTest` cover the index shape, the index refusing a duplicate and the migration guard refusing (the guard test is SQLite only); without the migration those two files fail. `PayrollQueuedProcessingTest` "writes no entries when the run stopped processing after this caller read it" is the one single-process test that reaches the per-batch check: with the batch's early return disabled the file gives 1 failed, 12 passed (3 entries where 0 are expected); restored, 13 passed (56 assertions). The two older single-process tests in that file do not prove the lock or the per-batch check and are not verification of them: "writes nothing and reports it did not finish a run another caller already completed" reaches only the finish step (every person is already done, so no batch runs), and "announces a payroll run once however many times the job handles it" returns at the job's own status check before the engine is reached. Both pass on the engine as it was before the fix. `tests/Feature/Payroll` and `tests/Feature/Idempotency`: 434 passed (1844 assertions).

**Not done.** **Deploy precondition for the owner.** Before the release that carries this migration is deployed, run the duplicate query on production (read-only): `SELECT e.tenant_id, e.payroll_run_id, e.employee_id, COUNT(*) FROM payroll_entries e GROUP BY e.tenant_id, e.payroll_run_id, e.employee_id HAVING COUNT(*) > 1;` An empty result means the migration will run. If it returns rows, the migration stops on purpose and every later migration waits behind it until the doubled run is dealt with: a completed one is voided and processed again, and an approved, paid or voided one needs the owner's decision. Whether production holds any is not known. A local or CI scratch database that ran the two-handles race before this fix holds doubled entries (the one used for the red runs here held 80 pairs), and the migration rightly refuses there too: drop and recreate that scratch database before running `./scripts/gates.sh concurrency` or `mysql` against it. **Accepted, not fixed.** A job row orphaned by a worker killed between dispatching its continuation and deleting its row is popped again after `retry_after` (1200 s) and failed; if the run's chain is still `processing` then, `failed()` clears it and reports a failure for a run that was healthy. The outcome is consistent (failed, no entries; the continuation's next batch sees `failed` and stops) but the failure is false. It needs a kill inside a window of milliseconds and a chain longer than twenty minutes. A real fix is a heartbeat on the run, which is a migration of its own. Also accepted: when the run row is gone, `computeEntries()` returns the stale model, which still says `processing`, so `handle()` dispatches one more continuation, which finds no run and exits. **Not run.** The retry of a transaction (SQLite cannot produce either error, so no test exercises it); three or more handles at once; the continuation a deadline dispatches racing anything; the full backend suite on MariaDB locally (CI runs the suite on MySQL 8 on every push, and nothing in CI runs on MariaDB itself). A run whose worker dies between two batches is still failed by `failed()`, which removes its entries, as before.

### 25by. Monthly leave accrual credited twice by two runs in flight together: fixed (IDEM-02) (2026-11-29)

**What was wrong.** `LeaveBalanceService::accrueMonthly()` read `entitled_days`, worked out the gap to the month's target and added it with `increment()`. Two runs for the same organisation that both read before either wrote each added the whole gap, so the balances were credited twice. The race case in `IdempotencyRaceTest` showed it (1232 against 660 in the commit message of the session, 1254 in 25bw, 1144 and 1210 in runs of this fix) and was marked incomplete, so the gate stayed green.

**The fix.** One conditional statement: the balance is set to the target where its `entitled_days` is below the target, matched on `tenant_id` and the balance's own key. The database checks the condition under the row's lock, so a second run in flight finds the target met and changes nothing. It never lowers a balance (LVR-ACC-03). An imported opening balance above the target is left as it was and still holds accrual still until the target passes it (LVR-ACC-10, which stays Undecided in `docs/LEAVE-RULES.md`). The rounding of the target (LVR-ACC-11) is unchanged. The statement goes through the query builder and names `tenant_id` and the balance's id itself, so no scope bypass is added and the inventory stays at 205 sites across 80 files. It also sets `updated_at`, as the model's update did.

**Can two runs overlap in production.** Only `AccrueLeaveBalancesJob` calls `accrueMonthly()`, dispatched from `routes/console.php`; it is not unique and has no overlap guard. Overlap needs four things at once, each possible and together rare: two accrual jobs for the organisation in the queue (a scheduler replay after a run outlasts the 110-second cache lock, a backlog from yesterday, or a console retry); two queue workers alive at once (one job that outlasts 110 seconds leaves a worker with no lock and the next tick starts another); both workers inside the same organisation's two jobs at the same moment; and something to credit (the first run of a leave month, a new hire, a new monthly type). Not real today: one job handed to two workers by `retry_after`, which needs a run of over 1200 seconds, and two simultaneous `/cron` calls, where the cache lock is atomic. **Not established: whether it has happened.** No production log was read.

**Carry-forward does not have the shape.** `carryForward()` assigns `carried_days` from the old year's balance and never adds, so two runs cannot double a carry. It is last writer wins: each run reads the old year's remaining days and then assigns, so if a leave decision changes the old year's balance between two overlapping runs, the older figure can be written last. The next daily run in the first seven days of the leave year corrects it; after day seven nothing does. Both runs also count the balance in what they log. Not changed here, recorded as an observation. A race case, "carries the old year once when two carry-forward runs for the same tenant reach the database together", asserts that nothing is doubled. It passed three times on MariaDB (5 assertions each).

**Run.** On 2026-11-29, between 09:11 and 09:15 local time, on MariaDB 10.4.32 and the scratch database `ethr_concurrency_leave`, after drive C: had space again (7.1 GB free) and the server had been restarted, at the final query-builder form of the fix (branch head `0a536bab0f`): the accrual race case passed 3 of 3 (4 assertions each); the carry-forward race case, run for the first time, passed 3 of 3 (5 assertions each); and the accrual race case with the old read-then-add code restored from `60995c9bba` failed 2 of 2, with "entitled_days sums to 704 over 30 balances where one run credits 660 (2 balances over-credited)" and "sums to 814 ... (7 balances over-credited)", 3 assertions each, after which the fix was restored and the tree was clean. These runs supersede the earlier ones. Earlier runs of the first form of the fix (the Eloquent update, commit `5895a37c72`) were taken while drive C: was full or filling and are not relied on. On SQLite, after the statement moved to the query builder: Leave feature filter 531 passed (530 before the added single-process test), Leave unit filter 13 passed, the accuracy suite filtered to Leave 104 passed and 34 skipped, Leave plus the register consistency test 118 passed and 34 skipped, the Idempotency folder 25 passed, the bypass inventory test 2 passed at 205 sites across 80 files, Pint clean.

**The whole concurrency gate.** `DB_DATABASE=ethr_concurrency_leave ./scripts/gates.sh concurrency`, on 2026-11-29 at 09:24 local with 6.8 GB free on drive C: before and after, at `fbeee2b1f2`: 11 passed and 1 incomplete (269 assertions, 188.7 seconds). The five attendance punch cases and the six other idempotency cases passed, the three leave accrual and carry-forward cases among them. The one incomplete case was IDEM-01, "writes one set of entries when two ProcessPayrollJob handles of the same run reach the database together", which is the payroll fix's and is not touched here. **With the payroll fix merged in (25bx).** Run again on 2026-11-29 at 12:30 local, after main at `676e2254ea` was merged into this branch and `ethr_concurrency_leave` was dropped and created again empty (the payroll migration refuses a database that holds doubled entries), with 10.6 GB free on drive C: before and 11.1 GB after: 13 passed and none incomplete (307 assertions, 190.2 seconds). The five attendance punch cases, the three payroll cases (IDEM-01 and the `failed()` race among them), the two leave request and decision cases and the three leave accrual and carry-forward cases all passed in the one run.

**Shown to fail.** The accrual race case goes red with the old read-then-add code restored (704 and 814 against 660 in the two runs above). With only the condition removed, the race case passed in the one measurement taken: an unconditional set of the same target is idempotent, so the sum holds, and the second write is counted only when it changes `updated_at`, that is when the two writes land in different seconds, so the reported-count assertion is not a dependable guard of the condition. The condition is held by the leave accuracy cases (GL-ACC-016 and the property "never lowers the accrual of a later month of a year below an earlier one"; 2 failed and 102 passed without it, 104 passed and 34 skipped with it) and, in the default suite, by `LeaveBalanceJobsTest` "a second accrual run reports nothing credited, and the month is credited once" by reading the code (SQLite counts matched rows, so a second run would report 2): that last claim is reasoned, not run.

**Past double credits: a read-only query.** [`scripts/sql/leave-balances-above-month-target.sql`](../../scripts/sql/leave-balances-above-month-target.sql) is one SELECT that lists, per organisation, the balances of monthly types in the current leave year whose `entitled_days` are above the month's target, working out the target in SQL for both the Gregorian and the Ethiopian leave year. A row is a candidate, not proof: an imported opening balance (LVR-ACC-10), a manual adjustment, a termination date recorded after accrual ran (LVR-ACC-06) or a type whose days were lowered also leave a balance above target; and a past double credit of one month's share is absorbed when the next month's target catches up, so only an excess that still stands is listed. Checked on 2026-11-29 on the scratch database before the disk filled: against `monthsEmployed()`, `yearlyEntitlement()` and `LeaveYear` over 83 dates (the Ethiopian new year in ordinary and leap years, Pagume, the Gregorian year's ends, 29 February and 60 random days), two organisations (one on each leave year), 60 people each with random hire and leaving dates and two monthly types (one with a seniority step), 19,920 rows compared, 0 disagreements; and on the balances left by the unfixed race runs it listed 218 balances in 10 test organisations, each at 44.0 against a target of 22.0. It was not run on production. Its limits: (a) it reads each organisation's current leave year only, so a double credit in a leave year that has since closed is not listed and may have been carried forward; that is enough today because accrual has only ever run in production inside the current leave years (production went live on 2026-10-10; the Gregorian year 2026 and the Ethiopian year 2019, which began on 11 September 2026), and it stops being enough when a leave year closes; balances an organisation left under Gregorian year numbers when it moved to the Ethiopian year on 2026-11-02 are not read by the product and are not listed. (b) It does not leave out what accrual skips: a deleted employee, an inactive or deleted leave type, a type restricted to another gender, or a person hired after today; those balances are not topped up, so they are rarely above target, and one that is listed is still a candidate to read. (c) "Today" is Addis Ababa time for every organisation, which matters only on the first day of a month for an organisation in another zone.

**Other writers of `entitled_days`.** `adjustBalance()` uses `increment()`, one SQL addition for a manual delta, not a read then a write; the importer sets the figure it is given. Neither has the shape. A manual adjustment that leaves a monthly balance below its target is overwritten by the next top-up, and one that lowers a balance below target is restored, exactly as before this change (the same shape as LVR-ACC-10); not changed here.

**Two runs creating the same balance.** Two runs creating a balance that does not exist yet. `getOrCreateBalance()` uses `firstOrCreate()`; in Laravel 12.74 the losing insert meets the unique key `leave_bal_unique` and reads the row back, which is safe outside a transaction (the only caller, the job, has none) and could miss the row inside an outer REPEATABLE READ transaction, which no caller has today. The race case "keeps one balance per person and credits it once when two accrual runs create the balances together" starts with no balances, so both runs go through `firstOrCreate()` for 30 people and one monthly type of 24 days, and asserts no failure in either child, 30 rows with no key twice, the same entitled sum as a control tenant and the same credited count. It passed three times on MariaDB (6 assertions each).

**A second fix was written and not used.** Another session wrote a fix for the same defect at the same time (branch `fix/leave-accrual-lock`, commit `5eb37fa9a0`, not pushed): a transaction per balance that locks the row, reads it again and writes the target if the gap is above zero. Both are safe under the race by reading the code, and its race case passed three times on the shared scratch database. This one was kept because it is one statement per balance on every daily run where that one is a transaction with a locking read, and it is the smaller change. Taken from it: the reported-count assertion in the race case, the single-process test "a second accrual run reports nothing credited, and the month is credited once", going through the query builder so that no scope bypass is added, and the sentence added to LVR-ACC-02.

No production data was read or corrected, and nothing was deployed.

### 25bz. The first mutation run of the accuracy suite: scores, and 1,131 survivors listed (2026-11-30)

**What ran.** The manual mutation workflow ran for the first time against the accuracy suite on 2026-11-30, [run 46379625947](https://github.com/syntax-ict/Ethr.et/actions/runs/46379625947), on `main` at `6228bb7b67`: eight jobs, one per class group, `--covered-only`, four parallel processes. Pest's mutation plugin makes one small change to a class at a time and reruns the tests that cover that line. Its three outcomes, read from the plugin's own source (`pest-plugin-mutate` v3.0.5): `untested` is a mutant whose test process succeeded, so no test failed (a survivor); `tested` is one whose process failed; `timeout` is one that ran past the first pass's duration plus the larger of 5 seconds and 20%, and the plugin's score counts it as caught.

| Group | Mutants | Survived | Timeout | Caught by a failing test | Score as printed | tested / mutants |
|---|---:|---:|---:|---:|---:|---:|
| engine | 480 | 251 | 3 | 226 | 47.71% | 47.08% |
| days | 425 | 184 | 5 | 236 | 56.71% | 55.53% |
| calendar | 406 | 142 | 27 | 237 | 65.02% | 58.37% |
| leave | 264 | 86 | 6 | 172 | 67.42% | 65.15% |
| shifts | 231 | 35 | 73 | 123 | 84.85% | 53.25% |
| overtime | 207 | 1 | 66 | 140 | 99.52% | 67.63% |
| payroll-engine | 721 | 293 | 5 | 423 | 59.36% | 58.67% |
| payroll-parts | 361 | 139 | 0 | 222 | 61.50% | 61.50% |

**Three limits.** A timeout counts as caught in the printed score, so the last column is the figure with timeouts left out. `--covered-only` never mutates a line the suite does not execute, so every score is an upper bound on what the suite protects. A survivor is not proof of a defect and not proof of a missing case: some changes cannot alter a result, and nobody has decided which. Together the eight groups ran 3,095 mutants in 25 files (as the logs count them) and 1,131 survived, in 20 classes. The `payroll-parts` log prints no timeout figure, read as 0.

**What is in the report.** [`MUTATION-RUN-2026-11-30.md`](MUTATION-RUN-2026-11-30.md) has the results, the survivors counted by method and by mutator for each of the 20 classes that had survivors, a triage of every survivor by mutator name alone (A, arithmetic, comparison and boolean logic: 723; B, data shape: 349; C, removed calls and the rest: 59), observations with their numbers, and the cross-check of log counts against the list. [`MUTATION-RUN-2026-11-30-survivors.md`](MUTATION-RUN-2026-11-30-survivors.md) lists all 1,131 with line, method, mutator, source line and id. The earlier one-group proof run (46226531495, 2026-11-29, `overtime`) agrees: 207 mutants, 1 survivor, 66 timeouts, 99.52% on the accuracy suite; the ordinary tests measured 268 mutants, 47 survivors, 20 timeouts, 82.46% (not a like-for-like comparison, the mutant sets differ).

**`payroll-parts` needed a second attempt.** Its first attempt measured nothing: the first pass, the whole suite run once before any mutant, failed. `Tests\Accuracy\Restated\PayslipRestatedTest` read "[GR-PAYSLIP-006] GP-PEN-004 E1 payslip: no row for 'basic' was printed (rows read: [])" and the same for five more row names, at `tests/Accuracy/Restated/RestatedEntries.php:74`. The same first pass succeeded in the other seven jobs of the run. A session on 2026-11-28 recorded the same kind of one-off failure for `GR-PAYSLIP-004` and could not reproduce it in 25 repeats. The re-run of the same job (attempt 2, 10:29Z to 11:33Z, same commit) passed its first pass (680 passed, 95.21 seconds) and measured 361 mutants in six files: 139 survived, 222 were tested, score 61.50% in 3,724.33 seconds. The cause of the first failure was not diagnosed here; it is in 25cg (the PDF reader cut a stream that ended in a carriage return).

**Not done.** No survivor was judged, no golden case was added and no code or test was changed. The ordinary-test suite was not run for comparison beyond the proof run. The cause of the `PayslipRestatedTest` failure in the first `payroll-parts` attempt was not known here (see 25cg). Why `AttendanceRules` produced no mutants, and why the `shifts` group reported six files for three named classes, was not looked into.

### 25ca. Timesheet totals are taken from the minutes, not from rounded rows: fixed (GR-TIMESHEET-001) (2026-11-30)

**Ruling.** The owner ruled on 2026-11-30 on finding GR-TIMESHEET-001 of the first accuracy session report ([ACCURACY-REPORT-2026-11-28-session-1.md](ACCURACY-REPORT-2026-11-28-session-1.md), findings 3a to 3c): a total of hours is computed from the minutes it covers and rounded once for display; a footer never adds rows that were already rounded. A row's own figure is still rounded once from its own minutes.

**What was wrong.** `TimesheetReport::grid()` added each row's hours after the row had been rounded to one decimal, and rounded the sum again. The workbook (`TimesheetXlsx`, Summary sheet, Grand total row) and the PDF (`TimesheetPdf`, Summary table, Grand total line) read that grid and print what it holds, so one place was wrong and three outputs showed it. On the restated fixture the ledger holds 9050 worked minutes, 150.8 hours at one decimal; the rows read 34.5, 84.2 and 32.2, and the footer read 150.9.

**The fix.** `TimesheetReport::hourMinutes()` names the minutes behind each hours figure of a row; `figures()` rounds a row from them, and `grid()` adds the same minutes as integers beside the figures, for the grand total and for each department subtotal, then rounds each total once. The hours figures covered are worked, scheduled, short, overtime in all, overtime of each of the five kinds, unapproved overtime and overtime under each rate column. Day counts and minute counts are integers already and were not touched. The response has the same keys and the same types, so the generated contract is unchanged. The grid screen shows the server's totals and adds nothing itself.

**Shown to fail, then pass.** `tests/Accuracy/Restated/TimesheetTotalFromMinutesTest.php` (plain assertions, no findings list) before the change: the grid, the workbook and the PDF each showed 150.9 against 150.8 (3 failed), and the subtotal test failed on the grand total (4 failed, 11 assertions). After it: the whole `tests/Accuracy/Restated` folder, 17 passed (75 assertions), with the three GR-TIMESHEET-001 entries removed from `findings.php` so that the three restated cases assert the figure and are no longer incomplete.

**Not touched.** Payable days, leave days by code and day counts are summed as they were. The restated checks still do not read the department subtotals of the workbook and the PDF; the grid's are asserted by the new test.

### 25cb. A late decision raises the carry, inside the decision's own transaction (LVR-CARRY-05; LVR-ACC-10 deferred) (2026-11-30)

**The ruling.** On 2026-11-30 the owner ruled on item 21 of `docs/LEAVE-RULES.md`, Reading B: a request charged to the year just ended that is rejected or cancelled after the first week of the new year still moves the carry, and so does a recall of approved leave of that year (a decision of the lead). LVR-CARRY-05 is Decided. Item 22 (LVR-ACC-10) was ruled Reading B too and is **not built**, see the last paragraph.

**What was built.** `LeaveBalanceService::planCarryRaise()` runs before the transaction. It returns nothing, and creates nothing, unless the type carries forward and is active, the request is charged to the year just ended of this organisation's leave year (Gregorian or Ethiopian), its balance exists, and something would remain to carry once the decision's days are back. Only then does it read or create the next year's row, outside any transaction (25by: `firstOrCreate()` inside an outer REPEATABLE READ transaction can miss a row). `raiseCarry()` runs inside the decision's transaction, after the request is locked and the balance is moved: it locks the old year's row, works out `min(remaining, max_carry_days)` from the locked figures and writes the next year's row with one conditional UPDATE, `carried_days < :carry`, naming `tenant_id`. It only raises. `LeaveDecisionService::reject()` and `LeaveRecallService::recall()` call it inside their existing transactions; `LeaveRequestController::cancel()` now moves its pending decrement, which used to run after and outside its transaction, into the same transaction as the status change and the raise. The audit row, the webhook and the notification stay after the commit. A failure of the raise therefore rolls the decision back and a retry works; the first version of this branch ran the raise after the commit, where a failure left the decision saved, no audit row and no notice, and a retry answered "not pending" and never raised the carry. Lock order is request, old-year row, next-year row. `carryForward()` takes the same lock on the old row and re-reads remaining under it before assigning; it still assigns, and it no longer counts a balance in its result when the re-read finds nothing to carry. The statements use the query builder with `tenant_id`; `LeaveBalanceService.php` stays at 5 scope-bypass sites and the inventory test is unchanged.

**What it does not say.** The recompute runs on any such decision, whether or not the request was pending on the last day; it is harmless on others because it only raises. "Never lowered" is true of the recompute only: the first-week run still assigns the carry and an import still replaces it. Approval moves pending to used, leaves remaining as it was and calls nothing here.

**Measured (SQLite, Pest, 2026-11-30).**
- `tests/Feature/Leave/CarryAfterDecisionTest.php`, 17 tests: rejection, employee cancel, full recall within a cap of 14, a partial recall (the days it frees), a monthly-accrual type, an Ethiopian-leave-year organisation rejecting a request of the year just ended (raised) and one of the current year (nothing changes, no next-year row), a rejection that has to create the next year's row, a rejection where nothing remains to carry (no row created), another organisation's balances untouched, a carry already higher (kept), a request two years back, a type that does not carry, and an approval. The approval test watches the query log for any UPDATE of `carried_days`; it would fail if approval touched the carry. Three tests make the UPDATE of `carried_days` throw and assert that the rejection, the cancellation and the recall are rolled back (request status and old balance unchanged); they work under the wrapping test transaction because the inner transaction is a savepoint. Red shown for one of them: with the raise moved to after the commit, the rejection test failed ("the request is no longer pending") and passed with the raise inside. The other tests were written against the final code and were not shown red separately; the first version of the branch showed the main cases red (carried 11.0 against 16.0) before its callers were wired.
- Accuracy golden cases: GL-CARRY-003 is changed to the register's example (carried 16.0 after the late rejection); it failed (110 against 160) before the change and passes after.
- After: the leave accuracy directory with `RegisterConsistencyTest` gave 116 passed, 34 skipped, none failed (120 assertions), with GL-ACC-019 and GL-ACC-022 undecided again as on main. The wider run (`tests/Feature/Leave`, `BalanceImportTest`, `LeaveBalanceJobsTest`, `LeaveAccrualLogicTest`, `LeaveManagementTest`, `tests/Feature/Idempotency`, `TenantScopeBypassInventoryTest`, `BatchApprovalParityTest`, `ApprovalEngineTest`, `ManagerPortalTest`) gave 207 passed, none failed (734 assertions). `pest --list-tests` loads every file without a redeclared function; Pint, PHPStan and `./scripts/gates.sh docs` pass.

**Race case, written and not run.** "ends at the decided carry when a carry-forward run and a rejection overlap" in `tests/Concurrency/IdempotencyRaceTest.php` checks the end state when the two overlap. Both serial orders end at 16 as well, so it does not prove the lock, and it has not been run: no MariaDB or MySQL server was listening on port 3306. Its fixture organisation is on the Gregorian leave year (`TenantFactory` default). The MariaDB suite, the whole backend suite and the end-to-end journeys were not run; LB-004 of the production testing pack has new expected text and was not run on a stack. Nothing was read from or changed on production.

**The worktree's test environment.** Two `AttendanceRepeatTest` cases failed in this worktree on the first run with "Unsupported cipher or incorrect key length". The cause was a doubled `APP_KEY` (two `base64:` prefixes, 110 characters) in the worktree's uncommitted `.env`, written by two overlapping `key:generate` runs; after it was regenerated the file passed (5 passed, 40 assertions). Not a product defect.

**LVR-ACC-10 was built, reviewed and taken out before any push.** The first version split an imported balance above the month's target into entitled (the target) and carried (the excess). The review found that this loses days, because `carried_days` is one figure that the first-week carry run assigns and an import replaces. Example: a Gregorian organisation, a monthly 16-day type, a cap of 16; the 2025 row has 6 remaining; on 2 January HR imports entitled 10.0 for 2026; the split writes entitled 1.3 and carried 8.7; the run on 3 January assigns carried 6; the balance is 7.3 where the old code gave 16.0. The excess needs a figure of its own, which needs a migration, and will be planned and built separately. The importer, its tests and its register text are as on main; item 22 records the ruling and that it is not built.

### 25ce. Three columns ship ahead of the code that uses them (2026-11-30)

**Why alone.** Two leave rules ruled on 2026-11-30 need new columns. The deploy is "Deploy, then migrate", and code that reads a column before its migration has run returns 500. So the columns ship first, in a release that carries a migration and no code that reads or writes them. The code follows in later releases, by which time the columns exist everywhere.

**The columns**, all in `2026_11_30_000001_add_columns_for_the_leave_import_excess_and_the_holiday_recount.php`, one file so one `migrate` adds all three, each step guarded by `Schema::hasColumn` so a run that stopped part way finishes when run again:

- `leave_balances.imported_excess_days`, DECIMAL(5,1) NOT NULL DEFAULT 0, the type of its sibling day columns. Days imported above the monthly accrual target, kept as the person's own figure so that the year-end carry, which assigns `carried_days`, cannot overwrite them (LVR-ACC-10, Reading B). Every existing row reads 0. `down()` first adds any excess back into `entitled_days`, across every tenant and with no Eloquent scope, so no remaining is lost, then drops the column.
- `holidays.source`, nullable VARCHAR(20), no default, no index. Which process created the row, `auto_detect` or `roll_forward`; NULL for a row made by hand and for every row that exists before this release. The holiday recount (LVR-DAYS-10) will recount a request only for a holiday a run created.
- `leave_requests.days_counted_at`, nullable TIMESTAMP, no default, no index. When the request's `days` was last counted; read as `created_at` when NULL.

None is placed with `after()`, so the change stays instant on MariaDB.

**Nothing reads or writes them in this release.** No model `$fillable` or cast, service, resource or API contract changed. Deploy and migrate in this release therefore have no 500 gap.

**Run on SQLite** (`tests/Feature/Migrations/LeaveImportExcessAndRecountColumnsTest.php`): 3 passed. Columns exist with their defaults; `down()` on entitled 4.0 with excess 6.0 leaves 10.0 and no column, leaves a balance without excess at 3.0, and `up()` restores the column at 0; `up()` and `down()` twice are harmless. `TenantScopeBypassInventoryTest` passes: the migration uses the query builder, not `withoutGlobalScope`.

**Run on MariaDB 10.4.32**, scratch database `ethr_schema_check`, since dropped: `migrate --force` ran all migrations with no FAIL and the new one `DONE`; the columns read `decimal(5,1) NO default 0.0`, `varchar(20) YES NULL`, `timestamp YES NULL`. On a seeded balance (entitled 20.0, excess set to 6.0), `migrate:rollback --step=1` ended `DONE`, the columns were gone and entitled read 26.0; `migrate` again ended `DONE` and the column read 0.0. `ethr:backup:rehearse --force` (the name carries no scratch marker, so it asked for `--force`) passed: 136 tables, 19,449 rows, 4 triggers before and after, audit log still append-only.

**The SQL file** `scripts/sql/leave-holiday-recount-candidates.sql` is one read-only SELECT. It was checked for writing statements and for markdown links and has not been run against any database; the owner runs it on production.

### 25cd. Proposed rulings for every rule waiting for a decision (2026-11-30)

**What was added.** [`ACCURACY-RULINGS-PROPOSED-2026-11-30.md`](ACCURACY-RULINGS-PROPOSED-2026-11-30.md): for each item in the three "Waiting for a decision" sections (payroll 10, leave 23, attendance 10), ETHR's proposed ruling and the reason, sorted by who signs: the owner (13 rows), the accountant (12) and counsel or HR (19). The three registers carry one sentence pointing to it and are otherwise unchanged. **What it is not.** Proposals, not rulings: no rule becomes Decided until the person named signs in the register or the sign-off pack, and every article number in it was written from recollection and has not been checked against an official copy. Documentation only; no code, test or rule row changed, and no criterion of the session 1 report is claimed met. **Not run.** Nothing was measured; the figures in its "What changed since the session 1 report" section are those given by the owner's session on 2026-11-30 (the production query and the mutation run) and were not re-run here.

### 25cc. AR-DAY-08 decided as check-ins only, and pinned; the any-punch reading built and rejected (2026-11-30)

**The decision.** The 5 minutes of AR-DAY-07 are measured between the entered record's check-in and the check-in of a record already on the day, which is what `ConflictResolver::resolve()` on main does. An entry further than 5 minutes from every check-in of the day is flagged as a second record, whatever its check-out is near. The owner delegated the decision to the lead on 2026-11-30, after an independent review of a branch that implemented the other reading. No file under `api/app/` changes in this commit.

**The reading that was built and rejected.** The first ruling of the day was "any punch of the entry against any punch of the day". It was implemented (branch `feat/manual-entry-any-punch`, commit `6320ba59c8`, not merged) and reviewed. Two examples sank it. (1) A live check-in at 08:30, still open, then an entry 06:00 to 08:28: the entry's check-out is 2 minutes from the live check-in, so it merged and closed the day at 08:28, and the person's real check-out at 17:00 found nothing open. (2) A record 08:00 to 12:00, then an entry 12:04 to 17:00: merged into one record 08:00 to 17:00, a second session absorbed and the gap paid. Matching a departure against a departure is no better: a terminal record 08:30 to 17:00 and an entry 08:00 to 17:00 would merge on the departure and move the arrival back 30 minutes, erasing a late arrival with no flag.

**What this commit changes.** The oracle has one answer: `Resolver::nearExisting()` measures check-in to check-in only, the `check_ins_only` alternative is removed from `Readings.php`, and the `OracleReadingsTest` row that asserted the field was undecided is removed. Golden cases GC-DAY-013, GC-DAY-014 and GC-DAY-015 pin the three not-merged examples (the near case is GC-DAY-009); each is green on the unchanged engine (they are 1 conflict, 2 live records). The generator has one new behaviour, `manual_far`, in which the entry is more than 5 minutes from the live check-in by its check-in but within 5 minutes of the live check-in (its check-out, on a live record still open) or of the live check-out (its check-in) by its other punch. It replaces every third `manual_near` day by the day's index, so no random draw moves.

**Why the earlier "70 months, 0 disagreements" proved nothing here.** Every `manual_near` entry's check-in was within 300 seconds of the live check-in and each such day had one live record, so the two readings gave the same answer on every generated day. The figure could not tell them apart.

**Measured, 2026-11-30, SQLite.** Whole accuracy suite (`phpunit.accuracy.xml`), run alone at the last code change but one: 758 passed, 38 skipped, 3 incomplete, 1 failed (1256 assertions, 734 seconds), the failure being GC-DAY-016 as first written (per-record worked asserted, which the case format compares whole); after fixing the case, the golden, oracle and register-consistency tests were run again, 181 passed, 4 skipped, 0 failed. The whole suite was not run a second time after that last edit, which touched the case file only. `GeneratedMonthsTest`, 70 months from base seed 20261128: 2131 employee-days, 3450 punches (unchanged); 20 days use `manual_far` and 22 `manual_near` (42 together, as `manual_near` alone before). With AR-MIN-09 in the oracle the 70 months show 0 disagreements and 0 unexplained, and 2 days are set aside as undecided because of AR-MIN-09 (they depend on AR-MIN-08 as well). **Two `worked_day` disagreements, found by the new behaviour and triaged the same day** (a read-only Opus pass replayed each seed alone): seed 20261147 on 2026-04-07 (engine 481) and seed 20261161 on 2026-05-19 (engine 492). Both days hold a live record and an overlapping far entry kept by AR-DAY-07 and AR-DAY-08. **Cause:** `TimesheetLedger::build` calls `PeriodOvertime`, whose `OverlappingAttendance::skipped()` puts the shorter span in `$duplicates`, and `TimesheetLedger::cell` sums `workedMinutes()` over what is left, so the entry's own worked minutes (1 and 3, from 61m43s cut to 61 less the 60 minute break, and 63m18s cut to 63 less the break) are dropped from the day; the oracle added every record's. **Classification: a missing rule, not a defect of either side.** AR-MIN-04 (Decided) is per record and AR-OT-07 (Decided) covers overtime only; nothing says what a day's worked minutes are when records overlap. It is now AR-MIN-09, Undecided. **Reach:** the timesheet's hours (grid, workbook, PDF), not pay as far as greps show; the lateness-decision path was checked by grep only. **Production:** it can happen through the manual entry, the CSV import and the approved missed-punch claim. On main the oracle's old any-punch default would also have disagreed on such days; that is reasoned, not run. **After:** the oracle gives the day two readings (every record's own, or only the record that pays by AR-OT-07; `worked_paying_only`), the engine's 481 and 492 are the second reading, and the two entries are removed from `generated-findings.php`. A third reading (the time covered once, less the break once, 539 in the register's example) is not in the oracle: stating it without reading the engine was not simple, so an engine value on it would show as outside the readings. A first version of the behaviour put a check-in after the live check-out on night shifts, where the engine keeps the typed date and the oracle derives the work date from the time; that was a fault of the generator, not found in either, and night shifts now use the first shape only. Pint clean, PHPStan no errors, `./scripts/gates.sh docs` passed.

**Open points the register does not settle.** Which of several records within 5 minutes of an entry's check-in takes it (the oracle takes the first in its list, the engine the nearest; no tie rule is ruled). How worked time is counted on two overlapping records of one day (AR-MIN-09, Undecided).

**Not run.** The backend feature suites, MariaDB, full `gates.sh`.

### 25cf. Sixteen golden cases for scenarios the mutation run showed were unpinned (2026-11-30)

**Why.** The first mutation run ([25bz](#25bz-the-first-mutation-run-of-the-accuracy-suite-scores-and-1131-survivors-listed-2026-11-30)) left 110 arithmetic and condition changes in `AttendanceEngine` that no accuracy test noticed. [`MUTATION-ENGINE-TRIAGE-2026-11-30.md`](MUTATION-ENGINE-TRIAGE-2026-11-30.md) sorts them: 28 a golden case can catch, 27 would need the harness to read one more field of the engine's answer, 46 lie outside what a case can express, 7 cannot change any result, 2 wait on an Undecided rule. It proposed twenty scenarios for the 28.

**How the values were got.** Two authors who had never seen the engine derived the expected value of every field of seventeen scenarios from the rule register and the guide alone, and the engine and the oracle were not run for them. A field is asserted only where both gave the same value and neither marked it not settled. One scenario (H-11, an Automatic punch soon after the automatic check-out) was dropped: one author found it not settled, the other reached values only under one reading of AR-DAY-06 against AR-AUTO-03. The values the cases rest on are the agreed ones; none was changed after the engine or the oracle was run.

**What went in.** Sixteen cases: GC-DAY-017 to GC-DAY-021, GC-AUTO-005, GC-AUTO-006, GC-BREAK-006, GC-BREAK-007, GC-NIGHT-005 to GC-NIGHT-008, GC-STATUS-010, GC-EARLY-006 and GC-REST-003, each with a comment naming the survivor lines it is aimed at. A shift `S4` (S1 with grace 0 and early departure 0) was added to `fixtures/shifts.php`; the generated months, the leave and payroll fixtures and the oracle name their shifts and none draws it. `GoldenCasesTest` now sends through `accuracySend()`, so the automatic check-out job can run between punches (`auto_runs`), and `OracleComparer` reads a `records` list field by field. The register-exemption entries for AR-NIGHT-03 and AR-AUTO-03 were deleted, since cases now cite them; the traceability table of guide 12 was regenerated.

**Result.** All sixteen agree with the engine and with the oracle; no finding was recorded and `findings.php` and `oracle-findings.php` are still empty. Golden cases: 79 passed and 2 skipped (undecided) before, 95 passed and 2 skipped after. The whole accuracy suite, run through `./scripts/gates.sh accuracy`: 758 passed and 38 skipped before (1,285 assertions, 1,151 s); after, the first run had one failure, `RegisterConsistencyTest` saying that AR-NIGHT-03 and AR-AUTO-03 were still exempt although a case now cited them (the two exemptions were deleted and that file passes), and the second had 789 passed, 38 skipped and one failure, `PayslipRestatedTest` GR-PAYSLIP-005 reading no rows from the printed payslip, which is the one-off failure of that test already recorded in 25bz and passed when run alone (8 passed). The 32 new tests are the sixteen cases run by `GoldenCasesTest` and by `OracleCasesTest`; with the exemptions deleted and that test passing, the count is 790 passed and 38 skipped, but one run showing all of it green was not taken. Pint and PHPStan (level 6) and the docs gate pass.

**Measured.** The `engine` mutation group was run again on this branch ([run 46442904361](https://github.com/syntax-ict/Ethr.et/actions/runs/46442904361)) against the same 480 mutants: 216 survived instead of 251, the printed score went from 47.71% to 55.00%, and caught by a failing test from 47.08% to 53.96%. Of the 24 survivor ids written down beforehand as the ones the cases should kill, 23 died; the 24th was aimed at the dropped scenario. Both line 726 mutants died, which shows the automatic check-out job runs between punches in `GoldenCasesTest`. 13 more survivors died that were not aimed at, and one photo-handling mutant (line 70) now survives that the first run counted as caught. The comparison, id by id, is in [`MUTATION-ENGINE-TRIAGE-2026-11-30.md`](MUTATION-ENGINE-TRIAGE-2026-11-30.md).

**What the cases do not do.** Fields the authors could not settle are not asserted: the status of a record a few seconds past an undecided boundary, the worked minutes of two records on one day, the break list of a day with two open records, the reason code of a refused night check-out (the case borrows GC-NIGHT-003's code), and the automatic-close flag after a replacement. The 27 survivors that need a field the harness does not read, and the four the register does not settle, are untouched. `docs/ATTENDANCE-RULES.md` was not edited; the gaps are listed in the triage document.

### 25cg. The payslip that read as no rows: the PDF reader cut a stream that ended in a carriage return (2026-11-30)

**The symptom.** `Tests\Accuracy\Restated\PayslipRestatedTest` failed now and then with "[GR-PAYSLIP-00N] ... payslip: no row for 'basic' was printed (rows read: [])", and the same for gross, tax, pension, net and employer, on a different case each time, and passed when re-run. It was seen three times: GR-PAYSLIP-004 in an accuracy session on 2026-11-28 (not reproduced in 25 repeats); GR-PAYSLIP-006 (GP-PEN-004 E1) in the first pass of mutation run 46379625947, job `payroll-parts`, on 2026-11-30, which cost that job its first attempt (25bz); GR-PAYSLIP-005 in a local `./scripts/gates.sh accuracy` run on 2026-11-30.

**The cause.** A test-harness defect, not an application one. `tests/Accuracy/Restated/PdfText.php` found each stream of the PDF with `stream\r?\n(.*?)\r?\nendstream`. DomPDF writes `stream\n` + data + `\nendstream`, and the data of a compressed stream is binary: its last four bytes are the zlib Adler-32 checksum, so its last byte is the low byte of one plus the byte total of the drawing operators. When that byte is `\r` (0x0D), the lazy `(.*?)` stops one byte early and the `\r?` takes the data's own last byte as part of the line break. The stream came back one byte short, `@gzuncompress` returned false, and the reader skipped the stream without a word. A payslip has one content stream, so the page read as no text at all: `rows read: []`. The figures were never wrong; the reader did not see them.

**Why a different case each run, and why a re-run passed.** The organisation and employee names on each payslip come from Faker in the factories, so the page text, and with it the checksum's last byte, differs on every run: two instrumented runs of the payslip test printed 13 payslips each and differed only in those names (for example the organisation "Wiza, Dicki and Stanton" in one run and "Mertz-Kunde" in the other on GR-PAYSLIP-005). The chance of a `\r` is derived, not measured: about 1 in 256 per payslip if the last byte is spread evenly, which gives 1 - (255/256)^13, about 5%, per pass of the 13 payslips, and about 10% for one case repeated 25 times, which is why 25 repeats of GR-PAYSLIP-004 found nothing. Neither parallel processes nor test order nor shared storage played a part: the mutation job ran with `--parallel`, but a single process fails the same way.

**Measured.**
- Real DomPDF pages, scratch scripts (not committed): of 2,000 Helvetica pages that differed only in a sequential number, 55 content streams ended in `\r` and the old reader read zero runs on exactly those 55, while each of them inflated when taken by its declared `/Length`. (Sequential numbers change the byte total by little, so the last byte clusters; 55 in 2,000 is that artefact, not a rate.) Of 1,500 pages in the payslip's font (DejaVu Sans, subset) with an md5 fragment for a name, one ended in `\r` (page 294), and the old reader read no text on exactly that one.
- The payslip test with every payslip's content stream forced to end in `\r` (a PDF comment appended to the drawing operators and the stream recompressed, nothing else changed but its `/Length`; scratch instrumentation, not committed): on the old reader all 8 cases failed with "no row for 'basic' was printed (rows read: [])", the message of the three sightings; on the new reader all 8 passed.
- `tests/Accuracy/Restated/PdfTextTest.php`, new: a hand-built content stream and a real DomPDF page in the payslip's font, each made to end in `\r` by `CarriageReturnPdf`, and a stream that does not inflate. On the old reader all three failed (two read `[]`, one did not throw); on the new reader they pass, three runs in a row. A fourth test pins that a PDF drawing no text is an error.

**The fix.** `PdfText` takes each stream by the `/Length` its own dictionary declares, checks that `endstream` follows where that length says, and throws when a FlateDecode stream does not inflate, when the stream search itself gives up (`preg_match` returning false at a backtrack or JIT limit), or when the PDF has no content stream that draws text. A reader defect can no longer come back as an empty payslip. No expected figure, case or output changed. The timesheet PDF check (`TimesheetOutputs::pdf()`) reads through the same `PdfText` and had the same exposure; it gets the same fix.

**Same regex elsewhere, fixed by #985.** `tests/Feature/Documents/DocumentPdfsTest.php` (`inflatedStreams()`, the reader `PdfText` was modelled on) had the identical pattern. Its pages are fixed HTML with no Faker text, so it could not flake: it either always read a page or always missed it. #985 replaced the global function with `Tests\Support\PdfStreams`, which reads by `/Length` the same way and throws on a FlateDecode stream that does not inflate; `Tests\Support\CarriageReturnStream` builds the `
`-ending bytes for its three new tests (a hand-built stream, the real page-number PDF recompressed to end in `
`, and a truncated stream), which failed on the old pattern and pass on the new reader. `src/scripts/user-guide/build.mjs` uses a greedy match, which keeps a final `\r`, and is not affected.

**Not done.** The mutation workflow was not re-run. The Feature, MariaDB and end-to-end suites were not run; nothing outside `tests/Accuracy/Restated` changed.

### 25ci. Seven attendance gaps put into the register as Undecided, and what lateness reads after a shift or a holiday changes (2026-12-01)

**Why.** Writing the golden cases for the mutation survivors ([25cf](#25cf-sixteen-golden-cases-for-scenarios-the-mutation-run-showed-were-unpinned-2026-11-30)) turned up questions the register does not answer. They were listed only in [`MUTATION-ENGINE-TRIAGE-2026-11-30.md`](MUTATION-ENGINE-TRIAGE-2026-11-30.md), where the rulings process and `RegisterConsistencyTest` do not read them.

**What was added.** Seven Undecided rows in [`ATTENDANCE-RULES.md`](../ATTENDANCE-RULES.md), and items 12 to 18 in its "Waiting for a decision": AR-MIN-10 (a past day after its shift, working week or holidays change), AR-AUTO-04 (what AR-AUTO-03 does not say about punches after an automatic check-out), AR-DAY-14 (which of two open records a check-out closes), AR-DAY-12 (whether "within 5 minutes" includes exactly 5), AR-DAY-13 (how long an idempotency key holds), AR-BREAK-06 (a terminal's break buttons) and AR-DAY-11 (what a punch is told). The register now has 85 rules, 18 of them Undecided. Guide 12's case count was 81 and is 101 (after #980 and #982), and the seven new rules are in its list of rules with no case yet.

**What AR-MIN-10 rests on, measured.** `tests/Feature/Attendance/ShiftAndHolidayEditsLatenessTest.php`, a check-in at 08:46 on an 08:30 shift with 10 minutes' grace, rated `late`, 16 minutes:
- Shift deleted (possible only once its assignments have ended), or its start moved to 09:00: the day stays `late` and reads 0 late minutes on the timesheet, in payroll's reconciliation, and in the cap a lateness decision is validated against, so filing one is refused (422, "At most 0 minutes can be deducted").
- Start moved to 08:00: the same day reads 46, and a 46 minute decision is accepted.
- A lateness decision approved before the change keeps deducting its 16: payroll reads only the minutes an approved decision wrote on the record (`PayrollEngine::decidedLateness`), never the recomputed figure.
- A holiday added on the day zeroes the minutes (AR-MIN-06); removed again, every figure returns to 16. A punch made on a holiday is rated present and stays present with 0 minutes after the holiday is removed.
- Nothing re-rates past days when a shift or a holiday changes: there is no observer on `Shift`, and the shift controller's update and delete do not touch attendance.

The three shift cases are recorded as findings (`markTestIncomplete` with the figures), not as failures: no rule says which figure is right. The test does not change any code.

**Not settled.** The reconciliation register is cached for 10 minutes and is invalidated only by changes to attendance, corrections, leave, overtime, flags, conflicts and settings, so a shift or holiday edit should leave it stale; in the test it was never stale, and why was not found.

**Runs.** The new file: 6 passed, 3 incomplete. `tests/Feature/Attendance` and `tests/Feature/Payroll` together: 917 passed, 3 incomplete (the same three), 0 failed. Pint and PHPStan pass. The full suite and `gates.sh` were not run.

### 25ch. An import above the accrual target is kept as the person's own days, and accrual continues (LVR-ACC-10, Reading B) (2026-11-30)

**The ruling.** Item 22 of `docs/LEAVE-RULES.md`, ruled by the owner on 2026-11-30, Reading B: an opening balance imported for a monthly-accrual type above that month's accrual target is split. Entitled becomes the target, the part above it is kept, and accrual continues month by month. 10.0 imported in March for a 16-day monthly type: entitled 4.0 plus 6.0 kept, remaining 10.0; on 1 April entitled becomes 5.3. The first attempt (25cb) stored the excess in `carried_days`, which the carry run assigns, and was taken out before any push. This one stores it in `leave_balances.imported_excess_days`, the column that 25ce ships ahead of the code. No carry writer touches it.

**What was built.** `LeaveBalanceService::monthlyTarget()` is the one formula for the target, and `accrueMonthly()` calls it (its selection and its conditional `UPDATE ... WHERE entitled_days < :target` are as they were; only the local `$asOf` is gone, because `monthlyTarget()` reads `monthEnds()` itself). `importSplit()` returns `[entitled, excess]`. `remainingOf()`, which the year-end carry and the late-decision raise read from raw rows, and `LeaveBalance::remainingDays()` both add the excess. `BalanceImporter` reads today once before its transaction, works the split out again from the file's row at commit (whatever split the browser sends back is dropped), always writes the excess (0 when there is none, so a re-import below the target clears it), states `tenant_id` on its balance query, and adds `rows_split` and `excess_days` to the audit entry `leave.balances_imported`. The preview carries `split_entitled_days` and `split_excess_days` on a split row. `LeaveYear::canChange()` and `AdditionUse` count an excess as use. `LeaveBalanceResource` states `imported_excess_days`; the kiosk total adds it. The owner's eight decisions of the day are written in item 22.

**Red before, green after** (SQLite, Pest; red was made by reverting `app/` while keeping the model's `$fillable` and casts, which the fixtures need to seed the column):
- Accuracy golden cases GL-ACC-022, GL-ACC-025 (Ethiopian, Pagume of 2018, 20.0 for a 16-day type), GL-CARRY-010 (the review's example) and GL-CARRY-012 (no cap, 22.0 carried) failed: 4 failed, 2 passed. GL-CARRY-011 (cap 16) passes without the change, because the cap hides the missing excess; GL-CARRY-012 is the case that tells the two apart. GL-ACC-019 stays green throughout (a seeded 10.0 holds accrual still).
- GL-CARRY-010 was also run against a version that put the excess in `carried_days`: it missed, with remaining 73 where 160 is expected (and carried 87 where 0 is expected).
- Feature tests: `BalanceImportTest` (11 new), `ImportedExcessTest` (6), `CarryAfterDecisionTest` (1 new): 12 failed, 31 passed before; 43 passed after (147 assertions).
- After: the six golden cases 6 of 6; the full accuracy suite (`phpunit.accuracy.xml`, `RegisterConsistencyTest` included) 764 passed, 36 skipped, none failed; the wider feature run (`BalanceImportTest`, `tests/Feature/Leave`, `LeaveBalanceJobsTest`, `LeaveAccrualLogicTest`, `EthiopianLeaveYearTest`, `KioskSelfServiceTest`, `Migration/UndoListTest`, `TenantScopeBypassInventoryTest`) 178 passed (715 assertions). `TenantScopeBypassInventoryTest` is unchanged: the importer added no scope bypass.
- Cases now: 135 in total, 103 asserted, 27 waiting for a signature, 5 undecided (GL-ACC-019 and GL-ACC-022 left the undecided list).
- `IdempotencyRaceTest.php` (both accrual races, the carry race and the carry-and-rejection case among its 9) ran against MariaDB 10.4.32 in a scratch database of its own, `ethr_concurrency_excess`: 9 passed (142 assertions).
- `pest --list-tests` lists 591 classes, the same as `find tests/Unit tests/Feature -name '*Test.php'`.
- Pint on the 14 changed PHP files: passed. PHPStan: no errors. `./scripts/gates.sh docs`: all links resolve.

**The contract.** One field changed: `LeaveBalanceResource.imported_excess_days` (a required `number`), in `api/openapi.json` (not tracked), `src/src/api/generated.ts` (one line) and `api/resources/api-reference.json` (the property and its `required` entry). `scripts/api-types-check.sh` against a scratch MariaDB database with every migration run (`ethr_contract_excess`): in sync. `prettier --check` on `generated.ts`: clean. The preview's rows are untyped in the spec, so the two preview fields did not appear.

**Not changed, and worth knowing.** Readers of `entitled_days` that sit beside a remaining which now includes the excess: `ExecutiveDashboardService` sums entitled (line 519) and counts balances with `used_days = 0 and entitled_days > 0` for the "nobody has taken leave" figure, so a person whose whole import is excess (target 0) is left out of that count; `EmployeeDashboardService` and `ReportEngine` show entitled without the excess next to a remaining that has it. The web leave card and the frontend `LeaveBalance` type are a separate pull request.

**What was not run.** The whole backend suite. The MariaDB run of `BalanceImportTest` (`gates.sh mysql`): the import adds no raw SQL, but it was not run against MariaDB. A real Excel or CSV import through a browser. `tsc` over the frontend: the worktree's copied `node_modules` lacks `@radix-ui/react-radio-group`, so three errors (that import and two callbacks that depend on it) appear in files this change does not touch; the one added line in `generated.ts` is a new property on a response type.

**Fix round after the independent review (2026-11-30).**
- *An old migration read a column a later one creates.* `2026_11_02_000001_give_every_organisation_a_leave_year.php` called `LeaveYear::forExisting()`, which reaches `canChange()`, which now names `imported_excess_days`. On a database still before 2026-11-02 that holds an organisation with no `leave_year`, `migrate` stopped there with "Unknown column" and every later migration was blocked. The migration now states its own frozen query (used, pending or carried above 0, `tenant_id` stated), so it depends on no application code. Measured on a scratch MariaDB database (`ethr_mig_excess`, since dropped): after a full migrate, the column was dropped, an organisation with empty settings added and the 11-02 and 11-30 migration rows deleted; with the old file `migrate` failed with `Unknown column 'imported_excess_days' in 'where clause'`, with the new file both migrations ran, the setting was written (`ethiopian`) and the column was added back. SQLite cannot show this, because it reads an unknown double-quoted name as a string; `LeaveYearBackfillWithoutExcessColumnTest` therefore records the SELECTs the migration runs and fails if one names the column (red against the old file, green after).
- *A whole year's figure double-credits.* Copying 16.0 for a 16-day monthly type in March gives entitled 4.0 plus 12.0 kept, and accrual then takes entitled to 16 (remaining 28 in December). Done: the help text says `entitled_days` is the balance on the import date, in en, am and om; the preview shows "Entitled now" and "Kept above the target"; a per-row warning (the `warnings` list on a preview row, which the untyped rows carry, so no contract change) says the figure looks like a whole year's entitlement; it never blocks the commit.
- *The card.* The Leave page card read "8 used of 4" for 10.0 imported in March with 8 used. Its total is now entitled plus carried plus the excess, with the last two shown as "carried"; this also shows the carried days that were never shown. Vitest cases fail on the old card ("8 used of 10" not found).
- *Dashboards.* The executive dashboard's utilisation divides by entitled plus carried plus the excess, and its unused-leave count uses the same figure; the employee dashboard orders its top three balances by it. The employee dashboard still prints `entitled` without them (not changed).
- *Register.* A person whose employment ended before the current leave year also has a target of 0 and keeps the whole figure as excess; recorded in LVR-ACC-10 and item 22, and item 22 now says what is built.
- *Test gap.* `planCarryRaise()` on an old year whose only days are an excess (entitled 0, excess 5, pending 5): red with the excess taken out of `remainingDays()` only, green after.
- **Known gap, for a later change:** `ReportEngine`'s leave report (about lines 683 to 692) still shows entitled and entitled minus used, which was already wrong for carried days and is now wrong for the excess.
- *Employee dashboard widget.* `EmployeeDashboardService` now returns `entitled` as entitled + carried + the excess, which the widget prints as the total, so a March import of 10 with 8 used no longer reads "8 used of 4". The field and its type are unchanged, so the contract is unchanged; `EmployeePortalTest` fails on the old figure (4 where 12 is expected). The Vitest widget case was not needed, the component is unchanged.

### 25cj. A request is recounted when a run adds a holiday in its span, and the days are given back (LVR-DAYS-10) (2026-12-01)

**The rule.** Item 23 of `docs/LEAVE-RULES.md`, ruled by the owner on 2026-11-30, Reading B: when a year's holiday rows appear after a request in that year was counted, the request is counted again, the days go back to the balance, and the employee and HR are told. The register example: filed 15 December 2026 for annual leave Monday 1 to Friday 5 May 2028, charged 5; the 1 January 2027 run creates the 2028 rows (Labour Day on 1 May, Patriots Day and Eid al-Adha on 5 May); the request is counted again at 3 and 2 days are given back. Built on the two columns of section 25ce, which production already has.

**What was built.** `HolidayService::autoDetect()` and `rollForward()` mark each row they create in `holidays.source` (`auto_detect`, or `roll_forward` for what the monthly run makes, statutory rows included); a holiday HR adds by hand leaves it NULL. `LeaveRequestController::store` and `LeaveRecallService::recall` set `leave_requests.days_counted_at`. `App\Services\Leave\LeaveHolidayRecount::forYear()` is the recount; `rollForward()` calls it as its last step, and `HolidayController::autoDetect` queues `RecountLeaveForHolidaysJob(tenantId, year)` when it created rows. Not hooked: a `Holiday` observer, and `autoDetect()` itself (sign-up calls it). `holidays.source` and `days_counted_at` are in neither `HolidayResource` nor `LeaveRequestResource`.

**What it will and will not recount.** Only a holiday a run made, created after the request was last counted (`COALESCE(days_counted_at, created_at)`); only a pending or approved request, of a type counted in working days, with a day in the year and a start after the organisation's today. A request that has started is never changed: it is listed in HR's summary as "not changed, already started" while it is still running. For each request, in its own transaction under a lock: a payroll period that is already approved skips it and reports it; the days given back are one per distinct date that a new run row makes a holiday, with no other active holiday on that date that existed when the request was counted, and that is a working day for the person today; the new count is `min(stored, max(stored - those dates, fresh count))`. It writes `days`, `days_counted_at` and `updated_at` through Eloquent (payroll's input check reads `updated_at`), lowers `pending_days` or `used_days` of the year the request starts in, never below 0, and at 0 days sets the status to cancelled through the model so the approval instance closes. An audit entry `leave.recounted` with no actor, then a queued notice to the employee (`LeaveRecountedNotification`, bulk mail, preference `leave_changed`), and at the end one summary to every user who holds `leave.adjustBalance` over the whole organisation (`LeaveRecountSummaryNotification`, at most 50 lines). One bad row is caught, logged and reported; the rest go on.

**The recall race.** `LeaveRecallService::recall()` read `days` before its transaction and re-checked only the status and the end date under the lock, so a recount committing in between made it give the same days back twice. It now compares the locked `days` with the value it read and returns false (the caller answers 422).

**Red before the change.** Run against the application files of `origin/main` with the new classes, tests and lang files in place (the seven modified `api/app` files checked out from `origin/main`, then restored; the tree was clean after). The leave accuracy cases: 9 tests, **5 failed and 4 passed**. Failed: GL-PAYDAYS-005 (payroll said 5000 thousandths, expected 3000), GL-REQ-021 (R1 stayed 5, pending 5.0, expected 3 and 3.0), GL-REQ-023 (the same, after both runs), GL-REQ-024 (the one-day request stayed pending, pending 1.0, expected cancelled and 0.0), GL-REQ-026 (used 5.0, expected 3.0 after the run). Passed, as they pin what must not move: GL-REQ-020, GL-REQ-022, GL-REQ-025, and the shape test. The feature file `LeaveHolidayRecountTest.php`: 28 tests, **19 failed and 9 passed**. Failed include the recount of a pending and of an approved request, the second run, the distinct-date count, the started request, another organisation, the cancel at 0, the balance floor, the skipped bad row, HR's summary and its 50-line cap, the roll-forward call, the `source` marks, the queued job, the job setting its tenant, the stamp on filing, the stamp on recall, and the recall refusing when the days changed under it. Passed on main's code, because main does nothing there: the hand-added holiday, the rest-day holiday, never below a fresh count, the closed payroll period, the calendar-days type, the branch and inactive holidays, no summary when nothing happened, the tenant guard, and `does not give back twice when a recall follows a recount` (with no recount, main's recall happens to leave 2.0). That last one proves nothing on its own; the recall-race test above it is the one that went red.

**Green after.** `tests/Accuracy/Leave` and `RegisterConsistencyTest`: 121 passed, 34 skipped (the skips are the cases that wait on an undecided rule or a signature, as before), 0 failed. The new feature file: 28 passed at the end (51 with `QueuedJobTenantPredicateTest`, 158 assertions). Its first run against the code had 5 failures, all fixed: three were mistakes in the test (two requests created after the holiday, so not candidates; an integer read back from the audit payload where a float was expected); one was a defect in the code, a lazy load of the custom role of each user when choosing HR's recipients, which this application refuses (the query now eager-loads it); and one was a choice the test exposed: the statutory rows of a roll-forward were marked `auto_detect`, because `rollForward()` calls `autoDetect()`. `autoDetect()` now takes the source and the roll-forward passes `roll_forward`. A wider run (all of `tests/Feature/Leave`, `LeaveManagementTest`, `LeaveBalanceJobsTest`, `PayrollUnpaidLeaveTest`, `HolidayEngineTest`, `MovableHolidayTest`, `OrganizationProvisionerTest`, `ScheduledJobRepeatTest`, `QueuedJobTenantPredicateTest`, `TenantScopeBypassInventoryTest`, `LangParityTest`, `TranslationKeysExistTest`, `NotificationLanguageTest`, `NotificationMailLanguageTest`, `TeamLeaveCalendarTest`, `EthiopianLeaveYearTest`): 287 passed and 1 failed (the new job missing from the `use` list of `QueuedJobTenantPredicateTest`, a typing slip), then 23 of 23 passed after it was fixed. The bypass inventory is unchanged: the recount adds no `withoutGlobalScope`, and every query states `tenant_id`.

**GL-PAYDAYS-005, rewritten.** It cited LVR-DAYS-10 (c) as "payroll deducts the stored 5 although the row exists". That is no longer true for a request the recount reaches, so it now runs `roll_forward` on 1 January 2027 and then payroll: the request is recounted to 3 and payroll deducts 3000 thousandths. The runner (`LeaveRunner::payDays`) runs a case's acts first, as the days family already does. It was rewritten rather than re-cited to a skipped request because the case's purpose is what payroll reads after the recount, and the guard cases (GL-REQ-022, GL-REQ-025) already pin the requests the recount leaves alone.

**Other checks.** `pest --list-tests` collects 591 classes in `tests/Unit` and `tests/Feature`, and `find` over the same two directories finds 591. Pint passes on every changed PHP file. PHPStan passes on `app/Services/Leave`, `app/Services/Holiday`, `app/Jobs/RecountLeaveForHolidaysJob.php`, both notifications, the holiday controller and both models ; then the whole project (`phpstan analyse --no-progress --error-format=raw`, memory unlimited) printed nothing, which in that format means no error, though the exit code was not captured. `docs-link-check` and `operations-docs-check` pass. The `IdempotencyRaceTest` against a scratch MariaDB database whose name contains `concurrency`, since dropped: 9 passed (140 assertions). The API contract gate itself (`scripts/api-types-check.sh`) was not run, because it needs the frontend's `node_modules`, which this change does not otherwise touch. Instead the OpenAPI document was exported with `scramble:export` against a scratch SQLite database, migrated, once with the application files as on `origin/main` and once with this change: the two files are byte for byte identical (4,650,985 bytes), so no contract change.

**Not run.** The whole backend suite, the MariaDB suite (`gates.sh mysql`), the end-to-end journeys, the frontend gates (nothing in `src/` changed), the mutation workflow. The `i18n` check and the other frontend gates were not run: nothing in `src/` changed, and the new text lives in `api/lang`. The recount was not exercised on MariaDB except through `IdempotencyRaceTest`, which does not reach it: its SQL uses `date()`, `COALESCE` and a correlated `EXISTS`, which MariaDB reads the same way, but this was not run there. The notices were checked as rendered text on SQLite only, in English; the Amharic and Afaan Oromoo wording is a first draft and owes a native read. No real email was sent.

**Known gaps.** A holiday whose date HR edits in place is not seen (the register says so). A request that was started and so left alone is listed again by each later run until it ends. A request whose payroll period is closed is reported again by each later run until the period is voided and reprocessed, or the leave starts. The recount does not raise the carry of a year already carried (a request that has not started cannot be in an ended year), and it fires no `leave.changed` webhook.

**Fix round of 2026-12-01 (an independent review of the first commit).** Ten findings, all fixed in new commits.

- **A moved holiday no longer comes back (the serious one).** `autoDetect()` matched on the date alone, so after HR moved an estimated feast the next Detect re-created the computed date with a `source`, and the recount gave back a day that was never charged. Now an estimated feast is not made again when the organisation already has a row of that name (English or Amharic) within ten days of the computed date, so a feast that falls twice in one Gregorian year (2033, 2039, 2047) is still made twice, and a test pins it; and `HolidayController::update` clears `source` when `date`, `branch_id` or `is_active` changes. The name lookup is a third `withoutGlobalScope` in `HolidayService`; it states `tenant_id` on its own chain, and the bypass inventory is now 206 over 80 files (`CLAUDE.md`, `docs/CLAUDE.md` and `tenant-scope-bypasses.php` updated).
- **Detect holidays queues the recount every time**, not only when it created rows, so a request skipped for a closed payroll period is counted again on the next press once the run is voided. The retry text in the job, in the three languages and in the register now says so.
- **Ended requests are listed** to HR as "already taken", still never changed. Requests of soft-deleted employees are left out of the candidates.
- **The count time is taken before the count.** `store` and `recall` take `now()` before `calculateDays` / `daysUntil`, and the recount takes it before it reads holidays, so a holiday made while a request waits on the lock is after its marker. Tested by moving the clock inside the first holiday query.
- **`leave.changed` is sent for each recount** (reason `holiday_recount`; status `cancelled`, days 0 when none is left). It is an existing event; the OpenAPI export is again identical with and without the change (4,650,985 bytes).
- **A recount to 0 keeps the request's days** (cancel as an employee's and a recall's), while the balance gets back what it was charged.
- **A failing recount no longer fails the roll-forward job**: the call is caught and logged with counts only.
- **Smaller:** a recall refused because the days changed has its own message (`leave.recall_changed`); holiday names in the notices follow the reader's language (`name_am` for Amharic; a holiday has no Oromo name, so Oromo readers get `name`); `body_cancelled` no longer says every day is a holiday; the `audit.action.leave.recounted` label is in en, am and om.

**Tests that could not fail, made to fail.** GL-REQ-022 gave its hand-made rows the request's own count time, so the strict "after the marker" test excluded them whatever their source; they are now made on 20 December. With the source filter removed (in the SQL and in the PHP) it reads 3 where 5 is expected. GL-REQ-023 and the feature test "changes nothing on a second run" now add a hand-made Wednesday between the two runs; with the marker ignored (SQL and PHP) the figure is 2 where 3 is expected. GL-PAYDAYS-008 pins what GL-PAYDAYS-005 used to: a hand-made holiday, stored 5, payroll reads 5000. New cases: the moved feast, a re-activated row, a second Detect with no new rows, an ended request, the webhook, the guarded roll-forward, both count times, Amharic names, and a hand-made recurring holiday copied by the monthly run cancelling a one-day request (register (a)).

**Red against the previous commit's application code** (the eight modified `api/app` files checked out from `HEAD`, restored after): `LeaveHolidayRecountTest` 12 failed and 27 passed of 39 (cancel keeps days, leaver left out, Detect queues every time, moved feast, re-activated row, second Detect, ended request, webhook, guarded roll-forward, both count times, Amharic names); GL-REQ-024 failed. The wording test and the recall-message test pass on old code because the lang files are not part of what was reverted.

**Green after.** The same feature file 40 passed on SQLite and 40 passed (139 assertions) on MariaDB through `phpunit.mysql.xml` against a scratch database `ethr_recount_scratch`, since dropped; this exercises the candidate SQL (`date()`, `COALESCE`, correlated `EXISTS`) there. Leave accuracy with `RegisterConsistencyTest`, `tests/Feature/Leave`, the holiday, provisioner, scheduled-job, queue, language and notification tests: 439 passed, 34 skipped, 1 failed (the bypass inventory, 2 to 3, then updated and passed). `pest --list-tests` 591 classes, `find` 591. Pint passes. PHPStan over the whole project: exit code 0. i18n check OK and Prettier clean on the three locale files; `gates.sh docs` passes.

**Known limits recorded in the register.** A late date is judged on the person's working days today, and the charged dates are not stored: a shift change between filing and the run can still give back a day that was charged (example in LVR-DAYS-10 (h)). Mail volume from the recount is bounded only when `mail.daily_cap` is set; with no cap, a run sends one notice per changed request and one summary per run. The error path of a single request (a thrown exception inside one request's transaction) is covered by code but has no test since the soft-deleted employee, its only easy trigger, is now excluded before it is reached.

### 25ck. Two-segment shifts (split days) (2026-11-30)

**What changed.** A shift can now have a second work segment: two nullable `TIME` columns on `shifts`, `split_out_time` (end of the first segment) and `split_in_time` (start of the second), in `2026_11_30_000002_add_split_times_to_shifts.php`. A shift with both null is an ordinary shift and every figure it produced before is the same. With both set, `Shift` answers every question about segments in one place (`isSplit`, `segmentsOn`, `gapMinutesOn`, `scheduledMinutesOn`), and the engine, the presence checks, the late-arrival list, coverage, the punch assistant, the timesheet report and PDF, the shift forms and lists, the punch screen between segments and the pattern scan read it from there. The plan and its consumer re-listing are in `SPLIT-SHIFT-PLAN-2026-11-30.md`; the rules are AR-SPLIT-01 to 13 in `ATTENDANCE-RULES.md`.

**The compatibility proof was committed before the engine changed.** `tests/Feature/Attendance/PlainShiftCompatibilityTest.php` (commit `fdc9131c1b`, 14 cases) pins worked, scheduled, late, early, overtime and rejoin results of plain-shift days as literal values captured from the code as it stood, and no later commit edits a value in it. It passed again at the end of this work, and the existing accuracy suite (golden cases, oracle, generated months) ran with no hand value moved.

**Evidence, measured 2026-11-30 on MariaDB 10.4.32 and PHP 8.3 (XAMPP).**

- `SplitShiftEngineTest` 30 cases, `BetweenSegmentsTest` 11, `ShiftSegmentsApiTest` 40, `ShiftSegmentsModelTest` 8 and the 14 compatibility cases, all in the backend gate. 22 hand-valued golden cases `GC-SPLIT-001` to `022` (`tests/Accuracy/cases/split.php`, shifts `SP1` to `SP3`), with the oracle reading split shifts from the register alone.
- Gates on the final rebased tree: backend collection check `595/595` test classes, `7554 passed, 1 skipped, 1 risky (49179 assertions)`, 1692 s, with Pint, PHPStan and Composer clean; frontend 481 files, 3713 tests passed (958 s), with i18n, Prettier, ESLint and tsc clean; `gates.sh docs` clean (link integrity and operations blocks); accuracy `842 passed, 38 skipped (1366 assertions)`, the second run (see below).
- The accuracy gate **found one defect of ours**: three generated months (seeds 20261135, 20261136, 20261139) threw `LazyLoadingViolationException`, because answering a duplicate punch from a record found by its rejoin key read `$record->shift` on a record loaded without it. Fixed with `loadMissing('shift')` in `isMiddayCheckOut`; the SQLite backend gate does not reach that path, which is why only this suite saw it.
- The accuracy gate failed once on the final tree: `GR-PAYSLIP-006` read no rows from the payslip PDF. Run alone, that file passed (8 passed), and the whole gate passed on the next run; the cause is not in the shift code, which no payslip path reads: it is the PDF reader defect found and fixed in 25cg. The MariaDB, concurrency and e2e runs below were made one rebase earlier, on a tree that differed from this one by six commits from main (an engine pin for AR-DAY-08, golden cases, front-end help text) and the `SP1` to `SP3` fixture rename.
- MariaDB: all migrations up, our migration rolled back and run again on a scratch database, both ending `DONE`, columns `time NULL`. The suite on MariaDB (`gates.sh mysql`) ran 564 classes (7113 tests, none failed) and, separately, the remaining 30 classes (407 passed); `Tenancy/OrganisationErasureTest` did not finish on this machine, see below.
- `gates.sh concurrency`: 14 passed (320 assertions), on a fresh scratch database, because the long-lived `ethr_concurrency` holds payroll rows that the 2026-11-29 uniqueness migration refuses.
- `gates.sh e2e-attendance`: 18 journeys passed (5.3 minutes) against a real API, Next dev server, MariaDB and a `queue:work` worker, never `QUEUE_CONNECTION=sync`, driven by installed Google Chrome (`PW_CHANNEL=chrome`).

**Rulings made 2026-11-30 under the owner's delegation, for the owner to accept or overturn** (register rows, status `Decided`): AR-SPLIT-10 work through the gap is unpaid and goes through an overtime request; AR-SPLIT-11 an afternoon-only day is rated against the second segment, so the missed morning shows as worked below scheduled and not as lateness; AR-SPLIT-12 a missing midday punch is never guessed, a missing midday check-in refuses the afternoon check-out as on a plain shift; AR-SPLIT-13 when a day is late only because of its return, the arrival's own minutes are not added.

**Behaviour to know.** Two unjoined records of one split day show 240 early minutes until "Join split days" joins them. A person who returns late to the second segment is told "resumed", not "late". Editing the start or end of a shift that has attendance is guarded.

**Not verified.** No human has used the shift form, the punch screen or the report in a browser; the e2e journeys do not create a split shift. The am and om wording of the new strings was not read by a native speaker. The timesheet PDF was not looked at rendered. The API-contract gate runs only in the full sweep and was not run locally: `generated.ts` was checked by its diff against `origin/main`, which holds only the new fields. `Tenancy/OrganisationErasureTest` was not run on MariaDB: each of its 16 cases walks every foreign key through `information_schema`, about 8 seconds a table on this server, and the run was stopped after 25 minutes in the first case; it passes in the SQLite backend gate. `ethr_concurrency` was not used (see above). The mutation gate was not run on the new code, so the split rules have no mutation score.

### 25cw. The ordinary mutation suite did not collect seven of its own test files (2026-12-02)

**Why.** The first read of the shifts survivors (a triage written 2026-12-02, not yet committed) found that a serial run of `api/phpunit.mutation.xml` collects none of the seven test files the suite named one by one. The plugin's first pass is a serial Pest run with coverage, and a mutant is judged only by the tests that pass found, so those files judged no mutant in the ordinary suite, in any group.

**Measured on this machine, 2026-12-02.** `pest -c phpunit.mutation.xml --list-tests` listed 1,452 tests, and none of `AttendanceEngineTest` (27), `NightShiftAttendanceTest` (6), `AttendanceTenantClockTest` (7), `AttendanceTenantTimezoneTest` (13), `ShiftEngineTest` (27), `ShiftRotationMatchingTest` (13) or `PayrollOvertimeTest` (9), which is 102 tests. `--filter ShiftRotationMatchingTest` printed "No tests found". A `--parallel` run does find them, which is why the ordinary suite looked right whenever it was run on its own.

**What changed.** In `phpunit.mutation.xml` each of the seven `<file>` entries became a `<directory prefix="..." suffix=".php">tests/Feature</directory>` entry. A prefix, not a suffix, because the suffix `ShiftEngineTest.php` also matches `SplitShiftEngineTest.php`, which PHPUnit warns about as a file added twice. After the change the serial list holds 1,554 tests, each file with the count it has when run directly, and no warning. Four shift test files that were in neither mutation suite were added the same way: `tests/Feature/Shift` (`ShiftSegmentsApiTest` 40, `ShiftSegmentsModelTest` 8), `ShiftRotationTest` 8, `ShiftRotationApiTest` 12, `ShiftAssignmentManagementTest` 26 and `ShiftCoverageTest` 3, which brings the serial list to 1,651. `tests/Unit/MutationSuiteCollectionTest.php` fails when a `<file>` entry comes back, and when a prefix names no single file; it fails on the old configuration and passes on the new one.

**What this does to the numbers already recorded.** Every ordinary-suite (`default`) result before this change, in [25bz](#25bz-the-first-mutation-run-of-the-accuracy-suite-scores-and-1131-survivors-listed-2026-11-30), [25cr](#25cr-the-days-group-28-surviving-mutants-now-fail-a-test-2026-12-01) and the timeout work, was judged without those tests, so its survivors can include mutants an existing test kills. The accuracy suite (`phpunit.accuracy.xml`) uses only directory entries and is unaffected. The survivor lists must be re-taken before more tests are written from them.

**Measured, shifts group, ordinary suite.** CI run 46864171782 (this change, with the timeout headroom of 25cx) gave 145 untested, 0 timeouts and 217 tested of 362 mutants. Before, on the same code, it was 155 untested and 200 tested of 355 ([run 46850405125](https://github.com/syntax-ict/Ethr.et/actions/runs/46850405125)). Of the 99 mutants that survived both the accuracy and the ordinary suite, 3 are now caught (`Shift.php` lines 100 and 189), and 96 are still listed. The expectation written beforehand was 90 to 130 untested.

**That count cannot measure this fix.** A later finding, recorded the same day, makes it unreliable. The plugin builds one `--filter` alternative per test that covers a mutated line. On a line covered by more than about 350 to 400 tests, the regular expression is too large to compile. PHPUnit then silently matches no test, Pest exits 0, and the plugin records the mutant as untested without one test having run. The ordinary suite covers the shift classes' hot lines with more tests than that, so its untested count there includes mutants that no test was given the chance to catch. The gain from collecting the seven files may be larger than the 10 measured; it can be read only once the filter is fixed. The collection counts above stand: they are what Pest collects, whatever the plugin does with them.

**Not verified.** Whether the serial coverage pass credits these files to each mutant was shown only through the count above, which the filter fault limits.

### 25cy. The shifts group: 37 surviving mutants now fail a test, and seven register rows (2026-12-02)

**Why.** The first mutation run ([25bz](#25bz-the-first-mutation-run-of-the-accuracy-suite-scores-and-1131-survivors-listed-2026-11-30)) and its re-run at the longer limit (25cx) left 132 mutants of the shift classes (`Shift`, `ShiftMatcher`, `ShiftRotation`, `ShiftRotationStep`, `ShiftRotationResolver`) that the accuracy suite did not catch, 99 of which the ordinary suite did not catch either. [`MUTATION-SHIFTS-TRIAGE-2026-12-02.md`](MUTATION-SHIFTS-TRIAGE-2026-12-02.md) sorts the 99 by reading the source against the diff of each mutant: 39 EQUIVALENT, 25 KILLABLE-RULE, 7 KILLABLE-NO-RULE and 28 KILLABLE-GUARD, in 19 scenario groups. It also reads the five mutants that timed out in that run: none is an infinite loop.

**Register.** The triage found no place where the code contradicts a row. Eight gaps were written down; six became rows in [`ATTENDANCE-RULES.md`](../ATTENDANCE-RULES.md), and a seventh row came from an author who found that AR-SHIFT-02 was silent on a switched-off default. The rows: AR-SHIFT-07 (an assignment governs from its start date to its end date, both included), AR-SHIFT-08 (a rotation's position is the whole days from the anchor modulo the cycle, counted backwards before the anchor), AR-SHIFT-09 (a fixed shift has no shift on its rest days as the coverage list and the timesheet read them), AR-SHIFT-12 (a switched-off default shift or rotation is not the default) and AR-MIN-12 (scheduled minutes are never below 0), all Implemented. Two are Undecided, for the owner: **AR-SHIFT-10**, a shift whose start and end are the same time (the code reads 24 hours; creating one through the API is refused, but an update that sends only one of the two times is not compared with the stored other and can store one), and **AR-SHIFT-11**, which date anchors a default rotation that has no anchor date (the code uses the day it was created, read in UTC, so one made between 00:00 and 03:00 in Addis Ababa is anchored a day early). They are items 19 and 20 of "Waiting for a decision". Rows 60, 63 and 65 of the triage, which turn on AR-SHIFT-10, have no test.

**What was built (tests only; `git diff -- api/app` is empty).** `ShiftMatcherTest` (11 tests), `ShiftModelRulesTest` (7), `ShiftApiTypesTest` (4), `DefaultRotationRestDayOvertimeTest` (1), one test added to `TimesheetLedgerTest`, and two golden cases, `GC-SPLIT-023` and `GC-SPLIT-024`, on two new named fixtures, `SP4` (the first segment ends 12:30) and `SP5` (the split times stored with seconds, as MariaDB returns them). Every expected value was typed by hand from the register row it cites, by authors who read the register and the scenario but not what the code returns; none was changed after a run, and none failed on the current code. The guide's case count is now 154 unique ids in `api/tests/Accuracy/cases/` (the figure had said 125 and was stale). Review by Opus found nothing blocking; its should-fix points were checked against the code and applied: the "latest start wins" test created its rows in the winning order, "department beats branch" was not tested, the default-rotation rest-day tests could not tell a rest position from "always rest", and four register rows were worded wider or narrower than the code.

**Proof, by hand.** For each of the 37 mutants below, and for the four mutants that timed out in the run and are not equivalent (`ShiftMatcher.php` lines 380 and 381, `ShiftRotation.php` line 47, `Shift.php` line 46), the mutant's own diff from the run's detail output was applied to the application file, only the new test files were run, and the file was restored. Each fails at least one test.

| Row | Id | File:line | Mutator | Killed by |
|---:|---|---|---|---|
| 1 | `c068c300c351e402` | `SM:54` | RemoveArrayItem | ShiftMatcherTest: gives each person the shift of the first level that holds one (AR-SHIFT-01) |
| 2 | `ae0239be1eaf2d26` | `SM:81` | IdenticalToNotIdentical | DefaultRotationRestDayOvertimeTest, TimesheetLedgerTest (AR-SHIFT-03, AR-OT-02) |
| 4 | `4422f2c0ae8bf856` | `SM:124` | IdenticalToNotIdentical | DefaultRotationRestDayOvertimeTest, TimesheetLedgerTest (AR-SHIFT-03, AR-OT-02) |
| 7 | `b12d47bdd9f59087` | `SM:323` | BooleanAndToBooleanOr | ShiftMatcherTest: no shift on the rest days of a fixed shift (AR-SHIFT-09) |
| 15 | `da091d32605ee0cf` | `SM:380` | RemoveArrayItem | ShiftMatcherTest: gives each person the shift of the first level that holds one (AR-SHIFT-01) |
| 19 | `56c537ee1dbea912` | `SM:381` | RemoveArrayItem | ShiftMatcherTest: gives each person the shift of the first level that holds one (AR-SHIFT-01) |
| 21 | `0ad1f979a5794fd6` | `SM:386` | ForeachEmptyIterable | ShiftMatcherTest: gives each person the shift of the first level that holds one (AR-SHIFT-01) |
| 22 | `2d2c3d2045f359ac` | `SM:387` | RemoveMethodCall | ShiftMatcherTest: gives each person the shift of the first level that holds one (AR-SHIFT-01) |
| 23 | `622c5f91f1351a8f` | `SM:409` | IdenticalToNotIdentical | ShiftMatcherTest: gives each person the shift of the first level that holds one (AR-SHIFT-01) |
| 24 | `e204e9b891145d1c` | `SM:409` | BooleanAndToBooleanOr | ShiftMatcherTest: gives each person the shift of the first level that holds one (AR-SHIFT-01) |
| 25 | `07346b872e8b7f03` | `SM:411` | SmallerOrEqualToSmaller | ShiftMatcherTest: governs from its start date to its end date (AR-SHIFT-07) |
| 26 | `78a4dacd88da9440` | `SM:412` | GreaterOrEqualToGreater | ShiftMatcherTest: governs from its start date to its end date (AR-SHIFT-07) |
| 27 | `19c8147204a0cbf4` | `SM:412` | GreaterOrEqualToSmaller | ShiftMatcherTest: governs from its start date to its end date (AR-SHIFT-07) |
| 32 | `f381d2b0f4b70e01` | `SM:457` | TrueToFalse | ShiftMatcherTest: the default shift and default rotation tests (AR-SHIFT-02, AR-SHIFT-12) |
| 33 | `d6f2f5a566f082f1` | `SM:458` | TrueToFalse | ShiftMatcherTest: the default shift and default rotation tests (AR-SHIFT-02, AR-SHIFT-12) |
| 34 | `ee615b52b9145ab0` | `SM:464` | TernaryNegated | ShiftMatcherTest: the default shift and default rotation tests (AR-SHIFT-02, AR-SHIFT-12) |
| 35 | `e683d453dc82f607` | `SM:464` | IdenticalToNotIdentical | ShiftMatcherTest: the default shift and default rotation tests (AR-SHIFT-02, AR-SHIFT-12) |
| 36 | `5e2505e27724908e` | `SM:495` | AlwaysReturnNull | ShiftMatcherTest: the default shift and default rotation tests (AR-SHIFT-02, AR-SHIFT-12) |
| 37 | `af4b640306de2e2f` | `SM:497` | TrueToFalse | ShiftMatcherTest: the default shift and default rotation tests (AR-SHIFT-02, AR-SHIFT-12) |
| 38 | `f2488de1a5432cfd` | `SM:498` | TrueToFalse | ShiftMatcherTest: the default shift and default rotation tests (AR-SHIFT-02, AR-SHIFT-12) |
| 46 | `096fcdbb0b85f2db` | `SR:43` | AlwaysReturnEmptyArray | ShiftMatcherTest: the default shift and default rotation tests (AR-SHIFT-02, AR-SHIFT-12) |
| 43 | `48be12c06d04cda0` | `SRR:56` | FalseToTrue | ShiftModelRulesTest: counts a rotation position backwards (AR-SHIFT-08) |
| 47 | `3c10b591b8fbf177` | `SR:44` | RemoveArrayItem | ShiftApiTypesTest: booleans and integers in the API |
| 48 | `e1c95b4b2058cdb7` | `SR:45` | RemoveArrayItem | ShiftApiTypesTest: booleans and integers in the API |
| 51 | `4da9545f1995f97b` | `SH:45` | AlwaysReturnEmptyArray | ShiftApiTypesTest: booleans and integers in the API |
| 52 | `f549394b4d4a0927` | `SH:47` | RemoveArrayItem | ShiftApiTypesTest: booleans and integers in the API |
| 53 | `a0e8d96941b33da2` | `SH:48` | RemoveArrayItem | ShiftApiTypesTest: booleans and integers in the API |
| 54 | `8b0fd81697048d81` | `SH:49` | RemoveArrayItem | ShiftApiTypesTest: booleans and integers in the API |
| 55 | `59b74e1af6133b4d` | `SH:50` | RemoveArrayItem | ShiftApiTypesTest: booleans and integers in the API |
| 56 | `a06306736ea20382` | `SH:51` | RemoveArrayItem | ShiftApiTypesTest: booleans and integers in the API |
| 57 | `90c02cb1272c33b8` | `SH:63` | RemoveMethodCall | ShiftModelRulesTest: stores crosses_midnight from the times (AR-SHIFT-04) |
| 61 | `6df72f26558afa71` | `SH:71` | DecrementInteger | ShiftModelRulesTest: crossesMidnight on 08:30 to 08:35 and 08:35 to 08:31 (AR-SHIFT-04) |
| 62 | `4febcfd9cdcc04d7` | `SH:71` | DecrementInteger | ShiftModelRulesTest: crossesMidnight on 08:30 to 08:35 and 08:35 to 08:31 (AR-SHIFT-04) |
| 84 | `69fe557bcae8e3c5` | `SH:184` | DecrementInteger | ShiftModelRulesTest: schedules 0 minutes when the break is as long as the window (AR-MIN-12) |
| 85 | `fd3ce88bedda22e2` | `SH:184` | IncrementInteger | ShiftModelRulesTest: schedules 0 minutes when the break is as long as the window (AR-MIN-12) |
| 86 | `d1e14a7dc75c92fd` | `SH:189` | DecrementInteger | golden cases GC-SPLIT-023 and GC-SPLIT-024 (AR-SPLIT-02) |
| 87 | `7bdb5eff41a193be` | `SH:189` | IncrementInteger | golden cases GC-SPLIT-023 and GC-SPLIT-024 (AR-SPLIT-02) |

**Not tested, by decision.** The 39 EQUIVALENT mutants get no test (each has its argument in the triage). The remaining GUARD mutants (about twenty) pin paths the API and the database cannot reach, or a cost: a rest-day list's shape, the memo of the defaults, a cycle of 0 days, a shift with no times, seconds in a shift's times, one split time alone, split times reversed, a split time at a night shift's start, and an assignment row holding both a shift and a rotation. Rows 60, 63 and 65 wait on AR-SHIFT-10.

**Runs.** `./scripts/gates.sh accuracy`: 1,027 passed, 24 skipped (1,528 assertions). `tests/Feature/Attendance`, `tests/Feature/Payroll` and `tests/Unit` together: 1,346 passed, 3 incomplete (the known three), 0 failed. Pint passes on the changed files and the docs gate passes.

**Measured on CI.** [Run 46887604196](https://github.com/syntax-ict/Ethr.et/actions/runs/46887604196), this branch plus the timeout headroom of 25cx. Accuracy suite: 135 untested, 0 timeout and 170 tested of 305, against 132 untested, 5 timeout and 168 tested of 305 in the all-groups re-run (25cx), on the same classes. Rows 86 and 87 are no longer survivors, which is exactly the two the golden cases target, so tested rose by two; the five timeouts did not repeat and are now survivors. Ordinary suite: 146 untested and 211 tested of 357. Rows 86 and 87 have no ordinary test, so of the 35 rows that do, **28 are still listed untested there and 7 are caught** (rows 1, 2, 4, 7, 43, 84 and 85), and so are all four of the timeout mutants. That is the plugin, not the tests: see 25cz. One of the 28 (row 61) was re-run by hand with the plugin's own filter, and its test file fails as expected.


### 25ct. A month of sick pay is the sick period's own, and sick leave in probation is a setting (LVR-SICK-07, LVR-SICK-11) (2026-12-02)

**The ruling.** Made by the owner through the development session on 2026-12-01 (items L4 and L9 of the leave rulings), after an independent review: ruled by the owner through the development session on 2026-12-01; no counsel or accountant has signed. Art. 85 of Proclamation 1156/2019 gives six months of sick leave in twelve, one at full pay, two at half pay, three unpaid. What a month is was the working days per month (22), whatever a person works, so a six-day worker was at half pay from the 23rd day, three days before the end of a month's work. L4: a month is M = max(`working_days_per_month`, ceil(13 x S / 12)), S the days the person is scheduled in the 28 days from the period's first day (28 for a type counted in calendar days), for a period that starts on or after 2027-01-01. L9: sick leave in probation is unpaid when the organisation switches a setting on; it is off by default. Source: `private-docs/rulings-2026-12-01/plan-leave-pr-e-sick-month.md`.

**What changed.**

- **The month is stored per period.** It cannot be recomputed on every read: the floor `working_days_per_month` is an undated row and schedules are edited in place. Migration `2026_12_03_000001` adds the table `sick_leave_periods` (tenant, employee, `first_day`, `month_days`, `scheduled_days_28`, `floor`, `rule`; unique on tenant, employee and first day; both foreign keys cascade). `SickLeaveTiers::freeze()` writes the month of every period a person has approved days in, with `insertOrIgnore`, when a request is approved (`LeaveDecisionService`) and when a payslip is processed (`PayrollEngine::processEmployee`), whichever comes first. Nothing moves a month once it is written. A period nobody has approved or processed yet reads today's value. Reads state `tenant_id` themselves through the query builder, so there is no new `withoutGlobalScope` (the inventory counts are unchanged), and a row of another organisation is never read (`SickLeaveMonthTest`).
- **Dated by the first day.** Two locked platform rows `leave.sick.month_rule`: `payroll_days` from 2016-07-08 to 2026-12-31 and `weekly_days` from 2027-01-01. A period whose first day is before 2027-01-01 keeps `working_days_per_month` (read when it is first approved or processed). An absent row reads as `payroll_days`. No shift, Monday to Friday: S 20, M 22. Six-day week: S 24, M 26. Two on, two off: S 14, M 22. Three on, one off: S 21, M 23. Three days a week: S 12, M 22. A type counted in calendar days: M 31. The floor stays for part-timers, so for them a half-pay month deducts less than half the basic.
- **One payslip, more than one month.** `SickLeaveTiers::inPeriod()` returns the half-pay and unpaid days by period; the engine takes one fraction over the least common multiple of the months, round(basic x sum(th_g x L / M_g) / (L x 1000)), so there is still one rounding (PYR-ROUND-04): basic 1,000,000, period 1 at 22 with th 2,000 and period 2 at 26 with th 1,500, 148,601.40, so 148,601. **Calculation log 1.14**: the `sick_leave` step carries `month_days`, `daily_rate_cents` of the earliest period, `deduction_rule` = `basic_over_period_month`, `probation_days` and `groups` (one entry per period and one for probation days); the `unpaid_leave` and `lateness` steps carry `month_days` (the working days): there are two divisors on one payslip, and the register says so (PYR-RATE-01). A new field of the golden-case format, `sick_daily_rate`.
- **Sick leave in probation (LVR-SICK-11).** Setting `tenants.settings.sick_leave_probation_unpaid` (boolean, off by default; `PUT /settings`, the key is in `UpdateSettingsRequest`) with `sick_leave_probation_unpaid_from`, which only the server writes: the organisation's today when the setting goes from off to on, cleared when it goes off. `GET /settings` returns `leave.sick_probation_unpaid` and `_from`. A request of an Art. 85 type that starts on or after that day and inside probation is tagged `probation_sick` (new column `leave_requests.statutory_tag`, nullable; the other values `art81_3`, `suspension`, `absence` are written by nothing yet). Probation ends on the earlier of the person's 60th working day (`ProbationDays`: their own roster, holidays off, counted from the hire date) and `probation_end_date`. A tagged day is not an Art. 85 day (it opens and counts in no period) and payroll withholds it in full as one more group over `working_days_per_month`, rounded in the same fraction. A request that runs across the last day of probation is refused, 422, `https://ethr.et/errors/sick-spans-probation`, on filing (also on behalf) and on approval. A person on probation with no date is not in probation; the request resource carries `probation_unknown` (and `statutory_tag`) for approvers, and nothing is sent. `UpdateEmployeeRequest` now requires `probation_end_date` on or after the hire date (the stored one when none is sent), as the store request already did.
- **The readers that must agree.** `TimesheetLedger`, `PayrollEngine::attendanceFigures` and the leave balance, kiosk and dashboard cards (`month_days` added, `days_allowed` = 6 x M of the period) all read the same grouped `inPeriod()` / `standing()`. `AttendanceInputsCheck` compares the probation days as well, and for each sick period its first day and its month, so a period whose first day moved after processing (an earlier sick request approved) is refused at approval with the existing "inputs changed" refusal. The first version also treated every `settings.updated` since the run as a change to everyone; the review removed it (below).
- **Screens.** A `SettingRow` switch "Sick leave in probation is unpaid" under the leave year (`SickProbationCard`, help 96 characters); the leave card says "A month is :n working days"; the calculation log dialog prints each period with its month and the probation days; the settings rules list names `leave.sick.month_rule`.

**Failing first.** Written and run against the unchanged engine (commit `0ee629f3e4`, tests only plus the migration): the leave golden cases `GL-SICK-006` (rewritten: the organisation sets 24 after approval, day 23 stays half), `007` (six-day shift, M 26), `009` (the shift changes inside the 28 days, M 24), `011` to `014`, `016`, `017`, `018` failed (10 failed, 7 passed, 2 skipped; `GL-SICK-001`, `004` and `005` passed and now assert, `008`, `010` and `015` pin the floor and the date and pass today as the plan says they must). `GP-SICK-006` to `009`: the first run failed all nine cases as FIXTURE ERROR (the log has no `month_days`); with that one check loosened for the record they failed on the figures: `GP-SICK-006` sick deduction 295,455 where the hand value and the oracle say 250,000, a half-pay month at M 26 590,909 where 500,000, `GP-SICK-009` a fixture echo (7 half-pay days where the case states 3). The oracle agreed with every hand value of the four cases before the engine changed. Feature tests: 11 of the 14 new failed; the three that passed against the old engine are the two that check that a run with six-day or probation days still approves, which it does either way, and the one that refuses a start date for the setting. **What that record does not show.** Four of the 11 failures were faults of the tests, not of the engine, and were fixed afterwards without being run against the old engine again: three needed a leave balance row behind the card, and "tells the approver" was refused for the sick type's three days of notice. `GL-SICK-014` and `GL-SICK-017` gained an approve act after the first run (a tier is read only for approved days), and the corrected versions were not run against the old engine either; both pass against the new one.

**Cases.** Leave: `GL-SICK-006` rewritten and `007` to `018`; `GL-SICK-001`, `004`, `005` and `006` no longer wait (item 4 is ruled), `002` and `003` still wait for item 3, the window. Payroll: `GP-SICK-006` to `009` (basic 1,000,000: M 26 with 13 half-pay days deducts 250,000, net 595,000; the same with one day of unpaid leave; a whole month at half pay deducts 500,000 at M 26 and at M 22; two periods on one payslip, 148,601). The dates are in 2027 (Monday 2027-03-01, Monday 2027-02-01 and 2027-01-04 are Mondays, checked with `date`), counted by hand and cross-checked with the formula start + 7 x intdiv(n-1, 6) + (n-1) mod 6.

**Existing expectations that changed.** Three tests asserted calculation log version `1.12` (`NetPayFloorTest`, `SalaryInForceTest`, `StatutoryParametersTest`): now `1.14`. `LeaveEntitlementCharacterisationTest`: `tiersOf` and `standing` take no month; the test of a new period after the last one closes used a month of 1 day, so it now takes 23 days and asserts that the 23rd is half pay. `SickLeaveArt85Test`: `tiersOf` returns an array per day and `standing` adds `month_days`.

**Measured.** PHPStan level 6: no errors. Pint: pass. Migration on MariaDB 10.4.32, scratch database `ethr_scratch_sick`, since dropped: all migrations up, the new one `DONE`, rolled back, up again; the table reads as above and the two rows read `payroll_days` 2016-07-08 to 2026-12-31 and `weekly_days` from 2027-01-01. Contract gate (`scripts/api-types-check.sh` against that database): in sync. Backend: the whole accuracy suite (`phpunit.accuracy.xml`) 940 passed, 28 skipped, 0 failed (1,467 assertions, 1,032 s; the figures quoted in 25cp for the build before this one were 902 passed, 32 skipped, not measured again here: `GL-SICK-001`, `004`, `005` and `006` assert now). The Feature and Unit files that mention `SickLeaveTiers`, `LeaveRequest`, `LeaveDecision`, `PayrollEngine`, `TimesheetLedger`, `AttendanceInputsCheck`, probation or the settings routes, with `tests/Feature/Security` (222 files): 3,255 passed, 3 incomplete (the recorded findings of `ShiftAndHolidayEditsLatenessTest`, unchanged), 1 skipped (a SQLite row lock), 0 failed, 16,381 assertions. Collection: 608 of 608 test classes. The three Feature files of the leave sick tests (22 tests) also pass on MariaDB 10.4.32 (`phpunit.mysql.xml`, the scratch database). Frontend: the whole `./scripts/gates.sh frontend` passed (i18n, Prettier, ESLint with 15 warnings that were there before, tsc, Vitest 486 files and 3,751 tests, the design ratchets at their ceilings: help 96 characters, no new `text-destructive` line).

**Deploy.** One migration (guarded, so a run that failed partway can be run again); the code reads the new table and column: Deploy and `migrate` are one step. After the review fixes only a person who has Art. 85 sick leave touches the table, and only a request with a tag names the column. Between Deploy and migrate these return 500: anything that reads the sick days of a person who has sick leave of an Art. 85 type (payroll preview, process and approval for that person, the timesheet with pay columns, the Sick card and the request check for such a type), and filing or approving a request of an Art. 85 type. Filing and approving every other leave request, payroll for people with no sick leave and the Sick card of a person with no sick days are unaffected (`SickLeaveMonthTest` drops the table and the column and does exactly that). No queued job's constructor changed. Approved payslips do not change; a period that began before 2027-01-01 keeps 22; from 2027-01-01 pay changes only where M is not 22. The setting is off.

**Not done.** `BalanceImporter` writes `used_days`, which the tiers never read, so imported sick days still seed no period (unchanged). A recalled request leaves its stored month behind: a later period of the same kind (working or calendar days) that starts the same day reuses that row, with the month of the earlier roster (a known limit; the kinds are kept apart). The am and om wording of the new strings is a first draft and is owed a native read. Count owed from production: sick types with `counts_calendar_days` on (they read M 31 from 2027-01-01).

**Review (2026-12-02).** An independent review ran the golden cases (536 passed) and confirmed the arithmetic, the storage race, the dating and tenant isolation. What it found, and what was done:

- **Blast radius between deploy and migrate.** `freeze()` read the new table before it looked for a period, so processing any run failed for everyone, and every approval wrote `statutory_tag`. Fixed: the controller names the column only for a tagged request, approval writes it only when the value changes, `freeze()` walks first and returns when there is no period, `standing()` with no period works the month out without the table. Test: the table and the column dropped inside the test (SQLite), an annual request filed and approved and a run processed.
- **The approval check.** The `settings.updated` trigger is removed: the probation switch cannot move a figure after processing (the tag is fixed on the request, the month is stored), and every unrelated settings save would have made approval recompute everyone. A change of `settings.working_days` after processing is still not noticed (older than this branch, recorded in LEAVE-RULES). `differs()` now compares each period's first day and month; test: five-day roster, six-day from Mon 2027-02-01; a period opens 2027-02-01 (S 24, M 26); the March run is processed; a request for 2027-01-25 to 29 is approved (the first day moves to 25 January, S = 5 + 18 = 23, M = ceil(13 x 23 / 12) = 25); approving the run is refused. That test also passes on the earlier code, because the half-pay day count moved too: it guards the refusal, not the new comparison on its own.
- **The kind of a stored month.** `sick_leave_periods.calendar_days` joins the unique key and the lookup, so a recalled calendar-day request (M 31) cannot give its month to a working-day period starting the same day. The migration was edited in place (the branch is unmerged) and guarded with `hasTable` and `hasColumn`.
- **Probation judged again at approval.** `judge()` runs in `approve()` and its result is stored (tagged or cleared); a request that starts before `_from` stays paid; a person whose status is `confirmed` is never in probation. Tests: the probation date moved before the days, the setting switched off and on again from a later day, the setting switched on after filing, a confirmed person.
- **Probation days of a calendar-day type** are over 31, not the working days (7 days at 1,000,000: 225,806, it was 318,182). `GP-SICK-010` and `GP-SICK-011`, with the oracle.
- **The approver is told** on the team leave table: the tag as a warning badge, `probation_unknown` as an info badge; nothing new in `text-destructive`. A support session cannot change `sick_leave_probation_unpaid` (the settings update and the wizard's apply). `TimesheetLedger` and the timesheet report carry the probation days, so payable days agree with the payslip.
- **Wording** of am and om strings corrected as the lead read them.

**Measured after the review fixes.** Pint pass; PHPStan level 6 no errors; the whole accuracy suite 946 passed, 28 skipped, 0 failed (1,475 assertions); the 222 related Feature and Unit files, with `tests/Feature/Security`, the impersonation tests and the timesheet ledger tests: 3,268 passed, 3 incomplete (the same recorded findings), 1 skipped, 0 failed (16,454 assertions); collection 608 of 608; the whole frontend gate (Vitest 487 files, 3,754 tests); the docs gate; the contract gate against the scratch database (in sync: no resource changed); the migration on MariaDB 10.4.32 (up, down, up, a second `migrate` that did nothing; scratch database dropped); 33 sick-leave Feature tests on MariaDB. **Failing first for this round.** Run against the code before the fixes: 8 of the 17 new or changed Feature tests failed, and the two settings rows of the impersonation tests; `GP-SICK-010` and `011` were typed with the oracle and pass on the first run of the new engine. **The debt.** Re-run against the engine files of `1094feee97` (with the one constant `TAG_PROBATION` added so the new `ProbationDays` loads): the card test, the stored-month tests, the other-organisation test and `GL-SICK-014` and `017` fail; "tells the approver" and "never tags a confirmed person" still pass, because they exercise the resource and `ProbationDays`, which are not engine files, so they prove nothing against the old engine; the test with the table and column dropped passes against the old engine for the same reason (it never wrote the column), and failed on the first version of this branch. Known limit: a row left by a recalled request is reused by a later period of the same kind starting the same day, with the month of the earlier roster.

### 25cq. Punch times are cut to the minute, and the 5 minute, 6 hour and 14 hour boundaries are inclusive (2026-12-01)

**Why.** An independent stress test of the attendance register found that six Undecided rows turned on seconds and on exact boundaries: AR-CLOCK-06, AR-CLOCK-07, AR-STATUS-07, AR-DAY-12, AR-NIGHT-05 and AR-AUTO-04. The owner ruled on all six through the development session on 2026-12-01; no accountant has signed. They are Decided in [ATTENDANCE-RULES.md](../ATTENDANCE-RULES.md), and AR-CLOCK-04 and AR-NIGHT-04 were rewritten to match.

**What changed in the code.** A punch time is cut to the whole minute where it enters the engine (`resolveMoment`) and by `AttendanceRecord::setAttribute` for `check_in` and `check_out`, so every writer stores a cut time. Records already stored keep their seconds. The punch log keeps the device's raw time. `<` became `<=` at three engine sites: an Automatic punch against the check-in (5 minutes), the closing window after a check-in (14 hours) and the window after the shift's end (6 hours). The typed span of AR-NIGHT-04 is refused above 14 hours, not from 14. `MyShiftService` (`>=`) and `AttendanceReconciliation` (`<`) were first read as already agreeing, which was wrong: both compared with the server's raw now, so in the 59 seconds after exactly 14 hours they called a record not open while the engine still closed it (corrected in the third commit, both now use the start of the minute); the other 5 minute sites (`AttendanceEngine` check-in and `findJustClosed`, `ConflictResolver` twice) already included 5.

**Measured before the change.** The new and changed cases were run against main's engine first: 11 of 118 failed. They were GC-STATUS-005 and GC-STATUS-010 (late where the cut gives present), GC-WORK-004 (479, ruled 480), GC-EARLY-006 (0 early minutes, ruled 1), GC-DAY-023 (an Automatic punch at 08:05:59 was a check-out), GC-BREAK-008 (180 minutes by the second, 181 cut: the day reopened instead of a second record and a conflict), GC-NIGHT-009 and GC-NIGHT-011 (exactly 14 hours and exactly 6 hours refused), GC-NIGHT-012 (an Automatic punch at exactly 6 hours was a new arrival) and GC-AUTO-010 (an Automatic punch at 23:30:00 after the automatic check-out was a new record). GC-AUTO-009 failed only on the cleared mark, which a hand value cannot tell from false, and was moved to AutoCheckoutReplacementTest. Already right on main: GC-DAY-022 (4 minutes 40 seconds is under 5), GC-WORK-005, GC-OT-016, the 17:33 replacement, the 14 hour refusal and AR-AUTO-04 (c) and (d).

**Cases.** Twenty new golden cases (GC-WORK-005, GC-OT-016, GC-DAY-022 to 026, GC-BREAK-008, GC-AUTO-007 to 012, GC-NIGHT-009 to 014), three whose expectation moved with the rule (GC-WORK-004, GC-STATUS-010, GC-EARLY-006), two that stopped being undecided (GC-STATUS-005, and GC-AUTO-004, whose value also moved from 17:30 to open) and GC-DAY-016, whose comment and register figures moved (the entry is worth 2 minutes, not 1). The oracle cuts each punch in `CaseAdapter::time` and no longer has readings for the six rules; its Automatic punch after an automatic check-out follows AR-AUTO-04.

**Result.** The golden run passes, with four new cases (GC-BREAK-009, GC-DAY-027 to 029). The accuracy suite: 886 passed, 32 skipped, 0 failed, the generated months included and none recorded as a finding. The backend suite figure of 7,523 passed, 2 failed was taken before the second commit; after the second and third commits the whole suite was not run again here (CI runs it), and these were: `tests/Feature/Attendance`, `tests/Feature/Device`, the kiosk, offline and manual-entry attendance tests, the payroll reconciliation test and `tests/Unit`: 1 failed (JoinSplitDayTest, fixed: a pair joined in the same minute is now accepted), 1451 passed before that fix, then JoinSplitDayTest 24 passed. 597 classes collected against 597 from `find`.

**Two rulings the same day.** AR-DAY-02: every window is measured on cut times, so "under one minute" is the same cut minute. Two same-method taps that straddle a minute boundary (07:55:39 and 07:56:14) are a repeat of the arrival under AR-DAY-03, one record, answered "already checked in" (GC-DAY-025); 07:55:10 then 07:55:50 are a duplicate (GC-DAY-026). The engine already did this; the oracle now reads it from the rewritten row, and the five generated months that had disagreed (seeds 20261138, 20261146, 20261175, 20261188, 20261192) are no longer findings and were removed from `generated-findings.php`. AR-NIGHT-05: a record with no shift is closed by a check-out or by an Automatic punch within 14 hours of the check-in, inclusive, and never by the automatic check-out job (GC-NIGHT-014).

**Environment.** C: ran out of space during the last accuracy run, so 13 Restated tests failed with `errno=28`; they pass on a rerun (21 passed). The worktree's vendor directory was copied from the main checkout, which lacks `openspout`; `composer install` brought it to the lock.

**Same-minute duplicate (second commit).** The engine did not answer a same-method tap in the same cut minute as a duplicate: it merged it and answered "ok". `processCheckIn` now answers `wasDuplicate` true for it, after the geofence checks so a tap that would be refused is still refused. Two tests moved: `MobileOfflineAttendanceTest` (a second web check-in in the same cut minute is a duplicate, and no conflict is audited; the `deduped` path of ConflictResolver stays for entered records) and the oracle's AR-DAY-03 readings dataset. C: was at 0.3 to 2 GB free throughout; temp was pointed at `F:\ethr-wt-att-a\.tmp` (gitignored) and no errno=28 occurred.

**Duplicate keeps its key; per method; same-minute return (third commit).** (1) The same-minute duplicate no longer returns early: create and the resolver run, so the voided loser keeps its idempotency key and a retry of that key is recognised; the answer is `wasDuplicate` true. (2) A duplicate is the same method in the same cut minute, found in the day's punch log and not from the surviving record; `offline_mobile` and `mobile` are two methods; the resolver's `deduped` uses the same rule. (3) A return in the same cut minute as the check-out reopens the day: `rejoinTarget` `<=`, `SplitDayJoiner` `gte`; the generator now draws an out and a return inside one minute (about 15 percent of lunch days). (4) `AttendanceRecord::setAttribute` does not cut or dirty a value written back unchanged. AR-OT-10 moved to Decided on the ruling of 2026-12-01, held by `OvertimeLimitWarningTest` (240 and 720) and exempted from the golden-case requirement as a known gap.

### 25cn. Twenty-five calculator changes that no test caught now fail a test (2026-12-01)

**What.** The mutation run of 2026-11-30 left changes in the payroll calculators that the accuracy cases did not catch (triaged in `MUTATION-PAYROLL-TRIAGE-2026-12-01.md`, on PR #990). A second run, of the ordinary suite (46605677638), compared id by id with the accuracy run, left 25 that no test of either kind caught. They sit in eight small guards. This section records the unit tests that reach them. Tests and this section only; nothing under `api/app` changed.

**Where.** `api/tests/Unit/CentsTest.php`, and in `api/tests/Feature`: `Payroll/CostSharingTest.php`, `Payroll/OvertimeCalculatorTest.php`, `Payroll/AllowanceRuleGuardsTest.php` and the new `Payroll/PensionCalculatorGuardsTest.php`. Every expected value carries a comment naming its source: a register id (PYR-ROUND-01, PYR-PEN-05, -06, -09, -10, PYR-CS-01, PYR-ALW-02, -03, -05, PYR-OT-01), the arithmetic on the method's own docblock worked by hand, or `Characterisation, no register rule`.

**Each was proved by hand.** For each id the change the mutator makes was typed into the source, the test aimed at it run, and the source restored (`git diff -- api/app` empty afterwards). Every one failed at least one test.

| Id | Where | The change made by hand | Test that failed |
|---|---|---|---|
| `156e0228d8c65f50` | `Cents::mulDiv` 34 | `$den === -1` | CentsTest: a denominator of 0 with its own error; the negative denominator |
| `38ff4c3e8473de3a` | `Cents::mulDiv` 34 | `$den === 1` | CentsTest: a denominator of 0 with its own error, and no other |
| `4ee1d3f2d4573a61` | `Cents::mulDiv` 40 | `$den < -1` | CentsTest: the negative denominator (5 x 1 / -1 = -5) |
| `ff158abc61b9a979` | `Cents::scaledRate` 78 | `=== 0` | CentsTest: the exact string rate; the string the pattern rejects |
| `387bb53e49305a1b` | `Cents::scaledRate` 78 | `!== 1` | the same two |
| `fbb681cf8ca0ed7b` | `Cents::scaledRate` 78 | `=== 2` | CentsTest: the exact string rate (922337203685.4775) |
| `2cb73916dff58100` | `AllowanceService::amountFor` 96 | default percent -1 | AllowanceRuleGuardsTest: a percentage rule with no usable percent pays 0 (negative basic) |
| `28d27cfc41b3cfeb` | `amountFor` 96 | default percent 1 | the same |
| `15890c25c4b3b788` | `amountFor` 97 | default amount 1 | AllowanceRuleGuardsTest: a fixed rule with no amount pays 0 |
| `51606ac37e7f1b8b` | `CostSharingService::calculateDeduction` 49 | `outstanding_cents <= -1` | CostSharingTest: nothing outstanding, at a negative rate |
| `32b352e28c12843e` | `calculateDeduction` 49 | `outstanding_cents < 0` | the same |
| `a2e08a793212ad68` | `applyDeduction` 72 | `<= -1` | CostSharingTest: a zero deduction does not complete an obligation that owes nothing |
| `55612f6be0403d1a` | `applyDeduction` 72 | `< 0` | the same |
| `2fe61efce6c10d0a` | `OvertimeCalculator::calculate` 46 | `$overtimeMinutes <= -1` | OvertimeCalculatorTest: zero minutes pay 0 without resolving a rate |
| `a1635ea6f8830e31` | `calculate` 46 | `$workingDaysPerMonth <= 1` | OvertimeCalculatorTest: one minute, one working day and a one-hour day all pay |
| `5b3178b4db2bcb15` | `calculate` 46 | `$overtimeMinutes < 0` | OvertimeCalculatorTest: zero minutes pay 0 without resolving a rate |
| `53ed4c64aea85b7e` | `PensionCalculator::apply` 104 | `!== null \|\| $contributory > 0` | PensionCalculatorGuardsTest: does not raise a pensionable amount of 0 |
| `bb690c8d5b31f87f` | `apply` 104 | `$contributory >= 0` | the same |
| `7a715bfae4d530a5` | `apply` 104 | `$contributory <= 0` | PensionCalculatorGuardsTest: raises a positive amount, raises 1, ceiling and floor |
| `c0ba59fa7eb8ecfa` | `apply` 104 | the condition negated | the same three |
| `22131a136e841227` | `apply` 104 | `$contributory > 1` | PensionCalculatorGuardsTest: raises a pensionable amount of 1 |
| `cfc3c9eaf86c0a5a` | `apply` 104 | `floorCents === null` | PensionCalculatorGuardsTest: the floor raises, the ceiling then floor |
| `04e1f1b1eb794d06` | `PensionCalculator::exemption` 137 | `minServiceDays !== null \|\| hire_date !== null` | PensionCalculatorGuardsTest: does not exempt a person with no hire date |
| `e8966986df75ddcf` | `contractExemption` 157 | `$appliesTo === null && ! in_array(...)` | PensionCalculatorGuardsTest: a null `applies_to` (a TypeError), and the others that pass null |
| `de7156ff17911d88` | `contractExemption` 157 | `in_array(true, ...)` | PensionCalculatorGuardsTest: a person on an excluded type is exempt, including with every type false |

Beside the 25, the other operands the list does not separate were tried and each also fails a test: `$hoursPerDay <= 1`, `$overtimeMinutes <= 1`, `$workingDaysPerMonth < 0` and `$hoursPerDay < 0` on overtime line 46.

**Characterisations, where the register is silent and the test pins what the code does today.** A negative `deduction_rate_percent` with nothing outstanding gives 0 (the rate is only the input that tells the guard from its mutant). A negative outstanding balance gives 0 (PYR-CS-01 does not say whether it counts as "nothing outstanding"). A zero deduction applied to an active obligation with 0 outstanding leaves it active with no completion time. Overtime: zero minutes pay 0 without resolving the rates, so a date with no rate in force is no error; a 0 or negative working-day count or hours-per-day pays 0. Allowances: a percentage rule with no or a non-numeric percent, and a fixed rule with no amount, pay 0 and are left off. A floor on a pensionable amount of 0 leaves 0; a floor above the ceiling wins, because it is applied last. A person with no hire date is not exempted by a minimum-service rule. `Cents::scaledRate` of a string with more than four decimals goes through the float path and rounds half away from zero.

**No findings.** Every figure taken from a register rule matched what the code returns. No survivor was left that no input could tell apart.

**What confirms it.** Only the next mutation run of the ordinary suite: these tests were proved against each change by hand, one at a time, not by the mutation tool. That run should show the 25 ids caught.


**Measured by the mutation tool.** The payroll-parts group against the ordinary tests on this branch ([run 46642463067](https://github.com/syntax-ict/Ethr.et/actions/runs/46642463067)): 409 mutants, 88 survived instead of 125, printed score 78.48% instead of 69.36%; 37 survivors died and none appeared. 22 of the 25 targets died. The three `AllowanceService` ones survived because their tests were in `tests/Feature/PayrollAllowanceTest.php`, which `phpunit.mutation.xml` does not collect (it reads `tests/Feature/Attendance`, `tests/Feature/Payroll` and `tests/Unit`). They were moved to `tests/Feature/Payroll/AllowanceRuleGuardsTest.php`, and the next run ([run 46652479607](https://github.com/syntax-ict/Ethr.et/actions/runs/46652479607)) found **all 25 dead**: 410 mutants, 84 survived, printed score 79.51% (it was 69.36%), 42 survivors of the first run gone. One mutant appeared that the first run never generated: with the allowance tests collected, `AllowanceService::resolve` line 63 counts as covered, and its `continue` made `break` (`6c6dedf598fa18f2`) survived. A test for it was added (a rule that pays 0 does not stop the rules after it, PYR-ALW-01 and PYR-ALW-05) and shown by hand to fail with the change applied.

### 25da. A day's minutes and overlapping overtime: AR-MIN-08, AR-MIN-09, AR-OT-14 (2026-12-02)

**The ruling.** Made by the owner through the development session on 2026-12-01 and amended on 2026-12-02 after the plan review (R0 to R10, and the lead's R4a, R2a and R6a of 2026-12-02): no accountant has signed. From the work date in the platform rule `attendance.day_reading` (2027-01-01) a day's worked, late, early and missed minutes are the DAY's, read from the union of its records, overlapping records pay overtime once on a carrier rated with the group's span, and a lateness decision may not deduct more than the day's missed minutes. Before that date nothing changes for any reader.

**What changed.**

- **The reading is a dated rule (R0).** Migration `2026_12_04_000001` seeds two locked platform rows `attendance.day_reading` (`per_record` from 2016-07-08 to 2026-12-31, `day` from 2027-01-01) and a `profile_versions` row `2026.12.2`; no column, no table. `DayReading::appliesOn($workDate)` answers from the work date alone, through `StatutoryRules::platform()`, asked once; with no row on file it answers false and throws nothing (a test deletes the rows). Shown on Settings, Payroll, Statutory rules and in `calculation_log.statutory_rules`; `rules_applied.day_reading_from` in the timesheet.
- **`DayMinutes` (R1 to R4, R4a, R2a, R7, R8).** One service for a day: worked = the union of the closed spans less max(0, break less the gaps between sessions); late from the earliest check-in and a late return to a split shift, early from the latest check-out, missed = late + early + max(0, U - break), U the uncovered minutes between sessions inside the shift's work segments, never the scheduled gap and never a late return; the open record closes the gap before it and adds 0; per-record shares add up to the day. A day with one record reads exactly as that record always has.
- **Overlap (R5, R6, R6a).** `OverlappingAttendance::dayPlan()` groups the records of one work date, takes the carrier (longest span among records with a shift, then earliest check-in, then lowest id), rates it with the group's first check-in and last check-out (`PeriodOvertime::tally`, `OvertimeClassifier`, `AttendanceRecord::overtimeWindow($span)`), and reads a record that overlaps an earlier work date's from that record's check-out; `overtime_skipped` keeps its shape (`kept` is the carrier) and `overtime_clipped` lists the clipped ones for HR. The old `skipped()` still reads the dates before the rule.
- **Lateness (R2).** `StoreCorrectionRequest::checkLateness` caps a decision at the day's missed minutes less the approved and the pending decisions on the day's other records; `CorrectionDecisionService::refusal` checks again at approval, counting the approved ones (422 `lateness-above-day`). `AttendanceReconciliation` shows one late or early exception a day, none when the day's missed minutes are 0.
- **Readers moved (R10).** `TimesheetLedger::cell()` and `consistent()` (the check sums the records' shares, a second route to the figure), payroll through `PeriodOvertime`, `AttendanceRecordResource` (`worked_minutes` the share, `overtime_counted_on`), `KioskAttendanceDayResource`, `EmployeeAttendanceTimelineController`, `EmployeeDashboardService`, `ReportEngine` rows, `rules_applied`. Left per record: `AttendanceIntelligence`, `ShiftCoverage`, `TeamMonitoringController`. R9 already held: a second session answers `checked_in_again`, which states no minutes; `PunchOutcomeTest` and `PlainShiftCompatibilityTest` pin it.
- **Calculation log 1.15** (`overlapping_records_clipped`, `attendance.day_reading` in `statutory_rules`); PAY-CHANGES has the row.

**Fixed after the independent review (2026-12-02; R2b, R3b to R3d, R4b, R6b, R8b, R10b).** A late return to a split shift is judged with the grace and the stretch up to it is not missed; on a split shift only, an absence touching the scheduled gap is not coverage (every other absence stays coverage, so a rejoined lunch day reads 485 as the record alone); shares are cut on running totals so they add up with seconds; an open record's stretch to the next record is neither worked nor missed but counts toward the break; payroll deducts at most the day's missed minutes for a day read as a day (`DecidedLateness`, the calculation log's lateness step lists `capped_days`, reconciliation lists the day as `lateness_above_day`), and an approval takes a `Cache::lock` per person and work date (409 `lateness-day-busy`; the wait is on the wall clock, three seconds); reconciliation lists a day with missed minutes whatever its records' statuses and reads days from records it loads once; `RecordDayShares` primes one query a page (conflicts, corrections, intelligence, record lists) and every reader looks one work date back for the clip, the record loaded only for the clip counted nowhere; a pair whose earlier record is before the date reads as before, and so does that work date as a whole (R6b); the employee dashboard keeps main's query before the date; the log carries `attendance.day_reading` as its two rows. Left per record: `AttendanceIntelligence`, `ShiftCoverage`, `TeamMonitoringController` (the register's row for them is for the lead to extend). Known limit: the record screens, the lateness cap and the employee screens read a work date as a day even when R6b makes the timesheet and payroll read it as before (only 2027-01-01 can be affected).

**Not changed, and why.** The late return of a multi-record split day is read from the times and the break lists the ledger loads for days with more than one record; a plain day's break list is not read. No queued job's constructor changed, so no queue drain is needed.

**How each test was shown to fail, and what was run.** See the report of the build: the failing-first commit holds `DayMinutesTest`, `DayLatenessCapTest` and `DayReadingOvertimeTest` (25 failed against the unchanged engine on the after-date cases; the before-date twins passed). Run after the change: Pint and PHPStan clean. Pest, the attendance, payroll, leave, reports, dashboard, shift and device folders, the top-level attendance, payroll, kiosk, overtime, correction and report files, `tests/Feature/Security`, `Migrations` and `Unit`: 3784 passed, 3 incomplete (they were incomplete before), 1 failed (`TimesheetLedgerTest`, a reflection call to the private `consistent()` with the old argument list; its two new arguments now have defaults, and the file then passed, 32 tests). The same files again with the clock at 2027-01-13 10:00 Addis Ababa: 2818 passed, 5 failed, the five that already failed on main under that clock (two Art. 85 sick requests with dates before the clock, one 400-day period, two expired-QR tests), so no test changed meaning because of the day reading. The accuracy gate: 1015 passed, 24 skipped, 8 failed: eight generated months (seeds 20261131, 20261140, 20261143, 20261145, 20261152, 20261186, 20261187, 20261190), each on `worked_day` of a day with more than one record dated after 2027-01-01, where the engine now says 599 and the old oracle's alternatives for AR-MIN-08 say 522 or 555; they wait for the oracle and generator that read the new rules. The API contract was regenerated against a scratch MariaDB (`generated.ts`: `overtime_counted_on` on two schemas and the 422 `lateness-above-day`; `api-reference.json` the same, plus the timeline's `worked_minutes` type). The migration ran up, down, up, and a second run changed nothing, on MariaDB. Frontend gate: i18n, Prettier, ESLint and tsc pass; Vitest 3778 passed and two timeouts under load that passed alone. Not run: the whole backend suite, the suite on MariaDB, the Playwright journeys.

**Second independent review (2026-12-04).** The Opus review of the fix commits found, and the lead ruled (by the owner through the development session; no accountant has signed): a duplicate fixture shift named SP4 after the merge of main (this branch's is now SP6); a split-shift day whose late return was lost or read differently as one record and as several (rebuilt after a stress test the same day: R3f the return, R3g the absence around the gap, R2d missed, R3h one record, ruled 2026-12-04, no accountant has signed); decided lateness above a day blocking approval in `required` mode (R2c, now listed and never blocking); a query per decided day in the timesheet, reconciliation and payroll (now none: callers pass the missed minutes they already read, the rest are read in one batch); an approval that did not re-read the correction inside the lock; a retry of a second session's check-in that stated late minutes (AR-DAY-15); the employee timeline showing 0 for a day with no closed record; and the inputs check not watching the work date before its window. Measured: the golden cases are 219 unique ids at the end of the round (193 before); the oracle was not edited and is updated from the register by a separate author. Known difference, finding 6, not built: on 2027-01-01 only, a record overlapping one dated 2026-12-31 makes payroll overtime and the timesheet read the date as before while the cap, shares, reconciliation, timeline and dashboard read it as a day (register, "Where other documents say something else").


### 25db. A person can answer a notice with one of three reactions (2026-12-04)

**What changed.** Announcement engagement PR 2. `PUT /announcements/{a}/reaction {reaction: thanks|helpful|congratulations|null}` writes the `reaction` column PR 1 already added to the caller's `announcement_reads` row, so there is one reaction per person and no new migration. It resolves the caller as `read` and `acknowledge` do (`readerOf()`: the same 404 as `show()` for anything not readable), then answers 422 when the notice does not allow reactions and 422 when it is not addressed to the caller (a manager opens any notice but reacts only to one addressed to them). The value is a PHP enum, `AnnouncementReaction`, read by the UI from `lib/options/announcement.ts`, with a drift check in `lib/options/contract.ts` and the three labels checked in en, am and om by `option-lists.test.ts`.

**Counts, on the single read only.** `AnnouncementResource` gains `reactions: {thanks, helpful, congratulations}` and `my_reaction` on `show` (and on the reaction response), never on a list row, so a list costs no query per row. One grouped query, counted inside `audienceOf()` as reach is, so someone who has left the audience is not in the count. Nobody sees who reacted, a manager included. The public news payloads carry no reaction key at all (`AnnouncementReactionTest` asserts it on the feed, the news list and a single story). `allow_reactions` is accepted by the store and update requests (default on); HR turns it off for a condolence or a disciplinary notice.

**Person-only.** `AnnouncementController@react` is in `BlockImpersonatedActions::BLOCKED_ACTIONS`, and the `reaction` path was already in `ApiKeyAbilities::PERSON_ONLY_ROUTES`; both are now proved over HTTP. The route is pinned in `routes-without-authorization.php`.

**Not verified.** Not seen on production; the owner has not read the Amharic or Afaan Oromoo strings. The E2E step in `e2e/announcements.spec.ts` was written, not run.

### 25cp. The seniority reading is stored per leave type, the law is its floor, and a step counts for the whole leave year (LVR-ENT-03, LVR-ENT-06, LVR-ACC-07, LVR-ACC-08) (2026-12-01)

**The ruling.** Made by the owner through the development session on 2026-12-01, after an independent stress test; no counsel has signed. Art. 77(1) of Proclamation 1156/2019 in English: 16 working days for the first year of service, plus one working day for every additional two years. By completed years 1 to 5 that is 16, 16, 17, 17, 18 (Reading B). The engine gave 16, 17, 17, 18, 18 (Reading A), a day more at 2 and 4 years. Source: `private-docs/rulings-2026-12-01/leave-final.md`, items L1, L7 and L15.

**What changed.**

- `leave_types.seniority_first_step_after_years` (tiny unsigned, NOT NULL, default 0) and `seniority_first_step_history` (JSON, NULL), migration `2026_12_02_000001`, schema builder only, no `after()`. `LeaveBalanceService::yearlyEntitlement` is `default + intdiv(max(0, completed years - reading), every) x extra`. **Every existing type reads 0, Reading A, as it did the day before**: a leave type is the organisation's own policy, and the new column's default is the old formula.
- **A move between readings applies from the next leave year, and a year already paid keeps the reading it was paid on.** `seniority_first_step_after_years` is the reading shown on the form (the one in force, or the one that starts next year once a move is pending). `seniority_first_step_history` is null until the first move; it then lists `{from_year, value}` entries in ascending order, the first at `from_year` 0 holding the reading the type began with, and the reading of a leave year is the value of the latest entry whose `from_year` is not after it (`LeaveType::seniorityFirstStepFor`). A move writes an entry for the current leave year + 1; a second move in the same year replaces the pending entry; a move back before it takes effect removes it (`moveSeniorityFirstStep`). A type on 0, moved to 1 in 2026 and back to 0 in 2028, reads 0, 1, 1, 0 for 2026 to 2029. The first design kept one year column and read the earlier reading as "the other one", which is wrong after two moves; nothing had shipped, so the column was replaced in the migration itself. When an organisation changes its leave year calendar (`SettingsController::update`, allowed while `LeaveYear::canChange`) every leave type's history is reduced to the reading in force and a pending move is entered again for the new calendar's next year (`rebaseSeniorityHistory`). The history is not fillable and not in the API. **Known limit:** a calendar change made in the middle of a pending move re-enters it for the new calendar's next year, so it can start up to a year later or earlier than the date HR meant; nobody's figure falls.
- New organisations: `LeaveTypeCatalog` gives the default annual type reading 1 (the statutory seniority step is only attached to `annual`). A type made on the leave type form starts on 1; a type made through the API without the field reads 0 (the column default). Left alone: `DemoTenantSeeder` and `MinimalTestSeeder` (their leave types carry no step, so the reading changes nothing).
- **The law is a floor (LVR-ENT-06).** `SeniorityFloor::firstShortfall()` runs the type's own formula, with its reading, for every y from 1 to 45 against `base + intdiv(y - 1, every) x extra`, the base and step read from the organisation's statutory parameters in force (`leave.annual.base_days` 16, `leave.annual.seniority` every 2 extra 1; with either absent there is nothing to hold the type to and no check). It runs on save, for the code `annual` only, in `ValidatesLeaveTypeIntegrity`; the engine pays what the type says. The message names the first year below the law and by how much (`validation.leave_seniority_below_statutory_floor`, en, am, om). **The scope reads "the codes the floor already holds" (annual, maternity, paternity) as annual alone**: the seniority parameter belongs to annual, and a 3-day paternity type would fall below `16 + intdiv(y - 1, 2)` at every year. **Consequence to know before Deploy:** an existing `annual` type with no step (an `ethiopia_public` organisation made before 2026-10-20 has none) is below the law from year 3 and cannot be saved, not even renamed, until it is given a step or more days.
- **A step reached during a leave year counts for the whole year (LVR-ACC-07, LVR-ACC-08).** `yearlyEntitlement` counts service to the earlier of the date it is taken and the termination date, so a monthly leaver earns no step after leaving. Annual and one-time types take their entitlement at the leave year's last day (`LeaveYear::monthEnds($year, 12)`, so the last day of Pagume in an Ethiopian year) instead of its first. A monthly type took the entitlement at the end of the current leave month in the first commit; the lead ruled the same afternoon that it takes it at the leave year's last day too (`monthlyTarget`), so hired 2024-03-15 reads 2.8 from 1 February (it was 2.7), 4.3 from 1 March and 17.0 at the year end, and the importer's whole-year warning compares with the year-end figure.
- **The one-time raise** is migration `2026_12_02_000002`: current-year rows of non-monthly types that have a step, only where `entitled_days` still equals the start-of-year value the old rule wrote, only upward, plain statements that name `tenant_id`, no model and no notification. A row that differs is counted per organisation in one log line, `leave.seniority.mid_year_step_raise` (`raised`, `left_for_hr_because_entitled_days_was_changed`). It is idempotent. `down()` does nothing, because nothing records which rows were raised.

**Rulings after the first review (the same day).** (1) Monthly types take the yearly entitlement at the leave year's last day too, as above. (2) The floor refuses only a create or a change to the days or the step, so a type that was already below the law is not locked: a rename is saved, and the gap is shown by `below_statutory_floor_from_year` on the leave type resource and a warning on the leave types page. (3) The form words the two readings with the step as typed ("after n completed years", n = every, or every + 1; "(the law)" only for every 2 and 1 day; "one step period" with no step). Confirmed as built: Ethiopian year 2019 ends on 11 September 2027, as the register says; the floor is for `annual` only; the floor reads the statutory parameters in force; "existing type unchanged" is proved by the column default plus hand values, not by migrating real rows.

**Review fixes (the second review).** (1) The design ratchet "no more than 80 hand-written error lines" failed at 81 on the below-floor warning, which was drawn as `text-destructive` text; it is now a warning `Badge` in the table row and a warning `Alert` in the edit dialog, and the ceiling is untouched. (2) The floor's refusal no longer names a cure that cannot work (a move from reading 0 to 1 never raises the days): it says which year falls short and by how much and that the cure is more days or a larger or more frequent step, in en, am and om. (3) The reading's history replaced the single year column (above). (4) A calendar change rebases it (above). (5) The raise tests now seed the monthly row at 16.0 and a balance that points at another organisation's employee; with the `accrual_type` guard removed the monthly test fails, and with the employee tenant guard removed the cross-organisation test fails. (6) The raise reads the balances joined to their employees, one query per leave type in chunks of 500, and writes one statement per (old value, new value) pair per chunk. (7) A request that only changes `code` to `annual` is checked. (8) GL-ACC-030 and GL-ACC-032 working lines say the year-end reading. (9) DEPLOYMENT.md says what fails between Deploy and migrate. The migration calls `LeaveYear` (`of`, `current`, `starts`, `monthEnds`) from application code; that is accepted, because a fresh install in CI would fail at once if a later change made those methods depend on a later column.

**Measured (review fixes).** Raise on MariaDB 10.4.32, scratch database `ethr_scratch_seniority`, since dropped, 6,000 balances (30 annual-accrual types x 200 people, 10 percent leavers, 30 percent changed by hand): 4.9 s and 212 queries, against 19.6 s and 8,773 queries before; it raised 2,400 rows and left 600 for HR, and an independent SQL count (TIMESTAMPDIFF) of the same rows gave 2,400 and 600; the sum of entitled days rose by exactly 2,400; a second run raised 0. The whole frontend gate (`./scripts/gates.sh frontend`) passed: Vitest 483 files, 3,732 tests, including the design ratchet at its unchanged ceiling of 80. Backend: accuracy 902 passed, 32 skipped, 0 failed; the 76 leave-touching files 1,044 passed; 603 classes listed against 603 files; Pint and PHPStan clean; the contract in sync on a freshly migrated SQLite database.

**Failing first.** The cases were written and run against `origin/main`'s code before the engine was touched: `GL-ACC-015` (expected 170, engine 160), `GL-ACC-030` (March 40, December 160, engine 43 and 170), `GL-ACC-032` (80 and 80, engine 85 and 85), `GL-ACC-034` (160, engine 170), `GL-ACC-035` (170, engine 160), `GL-ACC-039` (170, engine 160), `GL-ENT-017`, `018`, `020`, `022`, `023` and `024` (each the B reading, the engine giving the A figure): 12 failed, 126 passed, 28 skipped. The engine edit then made them pass. The three new Feature test files were written with the engine; run afterwards with the engine files put back to main's (migrations kept), 12 of the 34 tests failed; after two tests that could not fail were tightened, 16 of the 30 tests of the reading and floor files fail that way, and 3 of the 4 raise tests fail with the raise made a no-op. The ones that still pass are guards against over-refusal (a compliant type is accepted, another code is not held), unit tests of the new `SeniorityFloor` class, and a type left at the column default.

**Cases.** `GL-ENT-001` to `013` are the A variants (default offset 0) and `014` to `023` the B variants of `001` to `010`; `024` to `027` are a 29 February hire under both readings; `GL-ACC-030` to `039` add the B variants of the item 7 example (monthly and annual, hired 2024-03-15), a leaver on a monthly and on an annual type (8.0 in June and still 8.0 in September), an anniversary in Pagume (Ethiopian year 2017) and a hire on 11 September in Ethiopian year 2019. **Year 2019 ends on 11 September 2027** (Pagume has six days that year), not 10 September as the task brief and 06 LB-010 say; `GL-ACC-037` is typed on 11 September and `GL-ACC-038` one day later. The floor's hand-valued table is in `LeaveSeniorityFloorTest.php`, not a golden family (`register-exemptions.php` says so for LVR-ENT-06).

**Measured.** `./scripts/gates.sh accuracy`: 901 passed, 32 skipped, 0 failed (1,434 assertions); the leave golden cases are in that run (165 designed cases; `GL-ENT-001` to `027` and `GL-ACC-030` to `039` are new). The tests that read a leave type or a balance (`tests/Feature` and `tests/Unit`, 1,028 tests): 1,026 passed on the first run and two failed, `LeaveManagementTest` ("hr admin can create a leave type") and `StatutoryLocksTest` (the `annual` row of the statutory leave type test); both create an `annual` type with no step (20 days, and 16 days), which the floor of LVR-ENT-06 now refuses, so each request now states the step. The Feature/Leave folder, both fixed files and `TenantScopeBypassInventoryTest` then passed (202 tests); the inventory did not move (no scope bypass was added: the one-time raise uses the query builder with `tenant_id` named in every statement). Pint clean, PHPStan exit 0. `pest --list-tests` lists 602 classes, `find api/tests/Unit api/tests/Feature -name '*Test.php'` finds 602. Frontend: i18n check, Prettier, ESLint and `tsc` pass; `leave-types-page.test.tsx` 9 passed. The migration ran up, down and up again on SQLite (both columns appear with their default, disappear and return); the contract was regenerated against a freshly migrated SQLite database, which differed from the committed one only in the three new `seniority_first_step_after_years` lines, and `api/resources/api-reference.json` moved by the same field.

**Deploy.** This release carries two migrations and the code reads the new column: Deploy and `migrate` are one step ([`DEPLOYMENT.md`](../DEPLOYMENT.md)). `scripts/release-status.sh` lists it right before Deploy is pressed. No queued job's constructor changed. After the migrate, read the log for `leave.seniority.mid_year_step_raise` and give HR the organisations that show rows left.

**Not done.** The am and om wording of the leave type choice and of the floor message is a first draft and is owed a native read. MySQL 8 is not installed here; CI covers it. **On MariaDB 10.4.32**, scratch database `ethr_scratch_seniority`, since dropped: all migrations ran, the new ones `DONE`, the columns read `tinyint(3) unsigned NO default 0` and `smallint(5) unsigned YES NULL`. With 8 balances seeded in two organisations (an annual-accrual type, step every 2 extra 1, current leave year 2026) the rollback of both migrations removed the columns, and the next `migrate` raised the untouched row of each organisation from 16.0 to 17.0 (hired 2024-03-15), left 20.0 (hand-adjusted, hired 2024-04-10) and 18.0 (no change due) and 16.0 (a leaver, left 2026-02-01) as they were, logged `raised 1, left_for_hr 1` for each organisation, and a further `migrate` changed nothing. The contract was generated against a SQLite database; CI regenerates it on a migrated database and is the check that decides.

### 25cl. Five golden cases for payroll scenarios the mutation run showed were unpinned (2026-12-01)

**Why.** The first mutation run ([25bz](#25bz-the-first-mutation-run-of-the-accuracy-suite-scores-and-1131-survivors-listed-2026-11-30)) left 85 arithmetic, comparison, boundary and boolean-logic changes in the `payroll-parts` group that no accuracy test noticed. [`MUTATION-PAYROLL-TRIAGE-2026-12-01.md`](MUTATION-PAYROLL-TRIAGE-2026-12-01.md) sorts them: 14 a golden case can catch, 11 would need the harness to read one more field, 53 lie outside what a case can express, 7 cannot change any result. It proposed twelve scenarios.

**How the values were got.** Two authors who had never seen the engine or the oracle derived the expected value of every field of five of the scenarios from the rule register and the guide alone, apart from each other, and the engine and the oracle were not run for them. They agreed on every field, and neither marked any field not settled. No value was changed after the engine or the oracle was run.

**What went in.** Five cases: `GP-OT-008` (an organisation's own overtime rates of 1.61 and 2.01), `GP-ALW-008` (a percentage allowance of 12.50 percent), `GP-ALW-009` (a fixed allowance of one cent), `GP-CS-007` (one cent left to pay on a cost-sharing obligation) and `GP-CS-008` (cost sharing at 100 percent on a salary of one cent), each with a comment naming the survivor lines it is aimed at and its scenario in the triage. They are aimed at nine survivor ids: `Cents` 84 (2), `Cents` 79 (4), `CostSharingService` 49 (2) and `AllowanceService` 62 (1). Nothing under `api/app` changed.

**Result.** All five agree with the engine and with the oracle on every field, and `findings.php` and `oracle-findings.php` are still empty. The payroll folder: 342 passed before, 357 passed after (623 assertions). The whole accuracy suite, run through `./scripts/gates.sh accuracy`: 817 passed and 38 skipped (1,350 assertions, 1,226 s), and the gate ended "All gates passed". The log file was shared with an abandoned earlier run of the same gate that could not be stopped, so the numbers are those of the one run that printed its summary. `RegisterConsistencyTest` passes. Pint, PHPStan (level 6) and the docs gate pass. To show that a case is not a silent pass, one hand value of `GP-ALW-008` (`allowance.position`) was moved by one cent: the engine test and the oracle test both failed on that field and on no other, and the value was put back.

**The assumption the register does not settle.** The cases apply an organisation's overtime rate and an allowance's percent exactly as given. The register states a stored precision for the cost-sharing rate only (PYR-CS-06), none for PYR-OT-02 or PYR-ALW-02. The engine agreed with the exact reading; a register that stated a coarser precision would change the figures of `GP-OT-008` and `GP-ALW-008`. This is gap 6 of the triage, and `docs/payroll/PAYROLL-RULES.md` was not edited.

**Measured.** The `payroll-parts` group was run again on this branch ([run 46619395453](https://github.com/syntax-ict/Ethr.et/actions/runs/46619395453)): all nine expected survivor ids died, and two more on `Cents` line 79. Eleven ids that the first run counted as caught now survive, so the printed score stays at 61.50%. The classes are unchanged and the test changes between the runs only add tests; the one change that can lose a kill is the payslip flake fixed by #984, which failed this job's first pass in the first run. So the first run counted a flaky payslip failure as catching mutants, and its figures overstate the suite by about eleven kills in this group (58.4% caught, not 61.5%); other groups may carry the same error. Against the ordinary tests ([run 46605677638](https://github.com/syntax-ict/Ethr.et/actions/runs/46605677638)) 25 of the 53 OUTSIDE survivors are caught by no test. The comparison is in [`MUTATION-PAYROLL-TRIAGE-2026-12-01.md`](MUTATION-PAYROLL-TRIAGE-2026-12-01.md).

**Not done.** The four CATCH scenarios not built (a negative percentage allowance and a negative cost-sharing balance need a register ruling, the two overflow corners need absurd figures) and the three that need the harness to read a new field are untouched, as are the 53 OUTSIDE and 7 NO-EFFECT survivors. Guide 13 (`docs/production testing/13-PAYROLL-ACCURACY.md`) has its counts and 19 traceability rows updated by hand; the table was not regenerated.

### 25cu. The civil servants proclamation was readable, in Amharic: citations corrected, the ruling recorded, no value changed (2026-12-02)

**What was wrong.** The repository cited the Federal Civil Servants Proclamation as 1353/2024 and said in several places that civil-service leave "is not confirmed", and the rulings file of 2026-12-01 said no text of it was readable. The law register already held articles of it, read on 2026-11-23.

**What was read, and how.** On 2026-12-02 the development session read the Amharic from the text layer of two Gazette prints (Federal Negarit Gazette 31st Year No. 13, 9 January 2025, from an ethiolex.com copy, Arts. 33 and 56 to 70; and No. 34, 10 July 2024, from a moa.gov.et copy, Arts. 65(8) to 70). The Amharic extracts with PyMuPDF; `pdftotext` does not. The two prints agree on every article read. It was read by a language model from a text layer, not by counsel and not by a person who reads Amharic as a lawyer. The law is Proclamation No. 1353/2025; the Ministry of Justice lists it as 1353/2024.

**The comparison with the repealed law.** A copy of Negarit Gazette No. 12 of 15 December 2017 (Proclamation 1064/2017, lawethiopia.com) was compared with the English of 1353: annual leave, first leave, postponement, maternity, paternity, sick leave, personal leave, unpaid leave and probation are word for word the old law's English. Only working hours changed (39 became 39 to 48). So the English of 1353 proves nothing about what the new law says, which is why the Amharic was read.

**Where the languages differ.** Art. 66(2) and (3): Amharic six months in twelve and four months full plus two half; English eight months and six full plus two half. Art. 66(5)(b): the evidence rule. Art. 68: seven working days (Amharic) against seven days "and the like" (English). Art. 65(9): thirty days (Amharic), the number missing in the English. On the other figures the ruling uses they agree.

**Which language is followed.** The Amharic (Federal Negarit Gazeta Establishment Proclamation No. 3/1995, Art. 2(4), as found on one unofficial copy; the official text was not opened).

**The ruling.** Ruled by the owner through the development session on 2026-12-02; no counsel has signed. An organisation of the `federal_civil_service` framework gets its leave values from 1353 and not from 1156. Recorded in [`ACCURACY-RULINGS-DECIDED-2026-12-01.md`](ACCURACY-RULINGS-DECIDED-2026-12-01.md) (last section), with the twelve rulings on the open points.

**What this pull request changes.** Documents and copy only, and one data-only migration (`2026_12_03_000002`) that rewrites `legal_reference` and `note` on the three platform `employment.framework` rows. The law register has the new rows and the table of differences; the leave register has LVR-FCS-01 to LVR-FCS-10 and moves item 10 of "Waiting for a decision" to ruled; the review note `onboarding.leave_public` says in three languages that the values shown are still the Labour Proclamation's and what 1353 gives. **It changes no leave value, no calculation and no behaviour:** an organisation of kind `government` is computed on the Labour Proclamation's values after it merges. Ruled, build pending (pull requests I-1 to I-3).

**Not done.** A read of the Amharic by a person; counsel's signature; the Civil Service Commission directives; the regional laws; which print is authoritative.

### 25co. Three payroll rulings built: each deduction rounded once, the lateness ceiling a third of the monthly basic, net pay never below zero (2026-12-01)

**What was ruled.** On 2026-12-01 the owner ruled, through the development session and after an independent stress test, on five of the ten items that waited in the payroll register: PYR-ROUND-04 (unpaid leave, sick leave and lateness each rounded once from the monthly basic), PYR-ROUND-05 (lateness rounded half up), PYR-LATE-06 (the one-third ceiling is a third of the monthly basic in force, and lateness is never more than the basic left), PYR-PAG-05 (Pagume before proration, which the code already did) and PYR-NET-02 (net pay is never below zero). No accountant has signed. The rows moved to Decided in [`PAYROLL-RULES.md`](../payroll/PAYROLL-RULES.md), the three that move a figure are entered in [`PAY-CHANGES.md`](../payroll/PAY-CHANGES.md), and the calculation log is 1.12.

**Failing first.** Before the engine was touched, 14 golden cases were written or changed with every expected figure worked by hand, and run against main's engine: 11 failed and 3 already agreed (`GP-LATE-008`, `GP-LATE-010`, `GP-PAG-007`: 880,000 and 990,000 divide exactly by 22, and PYR-PAG-05 keeps the code). The disagreements were: `GP-LEAVE-005` basic after unpaid leave 863,636 expected, 863,635 said; `GP-LEAVE-006` 150,001, 150,002 and 150,002 expected, 150,000, 150,003 and 150,003 said; `GP-SICK-005` half-pay deduction 68,182 expected, 68,183 said, and 75,001 expected, 75,002 said; `GP-LATE-007` ceiling 411,522 expected, 152,359 said, lateness 5,495 expected, 2,359 said, net 229,656 expected, 231,945 said; `GP-LATE-011` (240 minutes) 22,727 expected, 22,728 said; `GP-LATE-012` (hired on the 31st, 400 minutes) lateness 39,825 expected, 13,275 said, basic 0 expected, 26,550 said; `GP-LOAN-005` and `GP-FLOOR-001` net 0 expected, -36,000 and -100,000 said; `GP-FLOOR-002` net 0 expected, -36,000 and -136,000 said; `GP-FLOOR-003` net 0 expected, -66,000 and -71,000 said; `GP-FLOOR-004` loan 264,000 expected, 264,001 said for the instalment one cent over. The engine was changed after that, and all 14 pass. `NetPayFloorTest` was written after the engine change, so it is a regression test and not failing-first evidence.

**Built.** `PayrollEngine`: the three deductions are `Cents::mulDiv` from the monthly basic; the ceiling base is the monthly basic and `lateness_deduction` is `min(uncapped, cap, basic_after_sick_leave)`; room = gross - tax - employee pension, cost sharing takes `min(due, room)`, loans take the room left, handed out oldest first by `start_date` then id so that the newest is cut first; the loan line's `deduction_cents` is what was taken (approval and a void read it), with `due_cents`, `not_taken_cents` and the reason `net_pay_floor` beside it; the counterfactual path applies the floor to the logged loan figure. `PreApprovalChecks::deductionsNotTaken()` lists who was not taken in full (a warning, never a block), the register and `GET payroll/runs/{run}/register` carry it as `deductions_not_taken`, the payslip PDF prints a muted line with the amount and the reason, and the run page shows a banner. The strings are in en, am and om; the am and om wording is a first draft and wants a native read. The one-third limit is not applied to loans or cost sharing (Art. 59(2) of Proclamation 1156/2019). `AttendanceCorrectionController` still shows an estimated impact by a fourth formula (176 hours, the record's salary, truncation): display only, documented in the register, not changed.

**The oracle.** `PayslipCalculator` implements the three rulings from the register text, in integers, with no engine code. The five readings that the rulings settled were removed from `PayrollReadings` (`pagume_after_proration`, `lateness_rounds_down`, both LATE-06 bases, `round_deductions_once`), with the negative-net blanking in `PayslipOracle`. Five alternative readings remain, for the rules still Undecided. The case format gained an optional loan `start_date` (default the period start). Cases withheld on Undecided rules fell from 130 fields in 13 cases to 51 fields in 5.

**Existing expectations that changed.** Seven tests: `PayrollCharacterisationTest` C5 (other deductions 500,000 to 264,000 and net -236,000 to 0, PYR-NET-02); `PayrollUnpaidLeaveTest` (basic 431,819 to 431,818 twice and the deduction 68,181 to 68,182, PYR-ROUND-04); `SickLeaveArt85Test` (half pay 113,635 to 113,636 and unpaid 113,635 to 113,636, PYR-ROUND-04); `SalaryInForceTest` and `StatutoryParametersTest` (log version 1.11 to 1.12). In the golden cases `GP-LEAVE-005`, `GP-LEAVE-006`, `GP-SICK-005`, `GP-LATE-007` and `GP-LOAN-005` took the new values and lost their `undecided` flag, and `GP-LATE-008`, `GP-LATE-010` and `GP-PAG-007` lost it with their values unchanged.

**Result.** Failing first, then the gates. `./scripts/gates.sh accuracy` command (run as `vendor/bin/pest -c phpunit.accuracy.xml`, temp on F:): 837 passed, 36 skipped, 0 failed (1,360 assertions, 1,203 s); the payroll tally reads 303 stated fields not comparable (`days_employed` x151, `days_in_period` x152) and 51 fields withheld in 5 undecided cases. The generated differential (`GeneratedMonthsTest`) is the attendance one; no generated payroll run exists. Full backend Pest: 7,531 passed, 1 risky, 3 incomplete, 1 skipped, 1 failed (`ReadEndpointSmokeTest`, `reports/timesheet/pdf` returned 500). The error behind that 500 was not read. The test passed when run again on its own with temp on F: (12 passed with `NetPayFloorTest`), and the full suite was not re-run after that. Collection 595 of 595 test classes. Pint and PHPStan (level 6) pass, the docs gate passes, `i18n-check` passes, tsc, Prettier, ESLint and the two payroll vitest files pass.

**Not done.** The production read-only SQL for how many payslips the floor touches is the lead's, before deploy. The frontend's calculation-log dialog is unchanged: it prints each deduction and its number of days, never the rate, so no screen multiplies them. `counterfactual()` reuses the logged `loan_deduction_cents`, which since 1.12 is the amount taken; with lateness on and the floor cutting a loan, its lateness estimate uses a smaller loan figure than the run did (taken plus not taken would match). The engine still logs one display-only float, `minute_rate_cents`.

### 25cs. A period that is all Pagume is refused under full_month, and a fixed allowance follows the Pagume rule under daily_rate (2026-12-02)

**What was ruled.** On 2026-12-01 the owner ruled, through the development session and after an independent review, on two of the items that waited in the payroll register: PYR-PAG-06 (a period whose every day is Pagume, under `full_month`) and PYR-ALW-07 (a fixed allowance in a `daily_rate` period that holds Pagume days). No accountant has signed. Both rows moved to Decided in [`PAYROLL-RULES.md`](../payroll/PAYROLL-RULES.md), both are entered in [`PAY-CHANGES.md`](../payroll/PAY-CHANGES.md), and the calculation log is 1.13. The register gained PYR-PAG-07 (Undecided): a period of 2 to 6 days that holds Pagume and other days still pays a whole month under `full_month`, for example 2026-09-08 to 2026-09-12 paying 600,000 cents of basic. PYR-PAG-02 carries a note, not a ruling: under `full_month`, adding Pagume to the Meskerem period lowers a mid-period hire's proration (hired on Meskerem 1, 600,000 x 30 / 35 = 514,286 against 600,000).

**Failing first.** The golden cases and Feature tests were written, and run against main's engine, before the engine was touched (commit `3efcaabbc8`). Against that engine 12 of the 244 cases and datasets of `PayrollGoldenCasesTest`, `PayrollOracleCasesTest` and `PayrollCaseFormatTest` failed, 6 golden and 6 oracle. The golden disagreements: `GP-PAG-008` transport 9,863 expected, 60,000 said, gross 108,493 expected, 158,630 said, net 101,589 expected, 151,726 said; `GP-PAG-010` (hired on Pagume 3 of 5) transport 5,918 expected, 36,000 said; `GP-PAG-011` (6 days) 11,836 expected, 60,000 said; `GP-PAG-012` (mixed, 35 days) 61,292 expected, 60,000 said; `GP-PAG-013` (hired 2026-08-23) 33,273 expected, 32,571 said; `GP-PAG-014` (2026-09-01 to 2026-09-30) 59,863 expected, 60,000 said. The oracle failures were the same six cases, each answering Undecided for the fixed allowance because PYR-ALW-07 was still an alternative reading. `GP-PAG-003` was rewritten as a boundary case (2026-09-06 to 2026-10-10, 35 days, 5 of them Pagume) and agreed with the engine from the start. Of the new Feature tests 19 failed: the 5 refusal tests of `PagumePeriodTest`, the 13 gap tests of `PagumeGapWarningTest` (no `pagume_gap` key), and the rewritten `PayrollRulesEngineTest` Pagume test. The 3 that passed already were the daily_rate, the mixed-period and the replay tests, which pin what must not change.

**Built.** `PayrollRunRefused::pagumeOnlyPeriod()` (type `https://ethr.et/errors/pagume-only-period`, 422 through the existing renderer, message `payroll.pagume_only_period` in en, am and om). `PayrollEngine::refusePagumeOnly()` is called from `begin()` (after the idempotency replay returns, before the run is created, so `process()`, `reserve()` and `reprocess()` are all covered), from `preview()`, and from `computeEntries()`, so a strategy changed between reserving a run and computing it fails the run with the same message. It is not in `prepare()` or `computeEntry()`, which also serve `counterfactual()`, so a stored `full_month` entry for such a period is still read back by the pay-difference replay. The test is `strategy !== 'daily_rate'` and the period's Pagume days equal to its days. `AllowanceService::resolve()` takes the period's Pagume days and whether the strategy is `daily_rate`, and for a rule that is not a percentage pays round(F x 12 x P / 365) + round(F x other days / period days) before the existing proration; a percentage allowance is unchanged. The calculation log is 1.13 and its `allowances` step gains `pagume_days` and `fixed_follow_pagume`; the items are unchanged, so the payslip resource did not change. `PreApprovalChecks::pagumeGap()` returns the days of a Pagume next to the run's period (the day before it, the day after it, or inside it) that no run of the organisation covers, counting every run that is not voided or failed, with `tenant_id` stated on the query and no scope bypass; the register and `GET payroll/runs/{run}/register` carry it as `pagume_gap`, and the run page shows `PagumeGapBanner` (through `CheckBanner`, hidden for a voided run). It blocks nothing. The settings help text for Pagume pay now says what each choice does.

**The oracle.** `PayslipCalculator` applies the Pagume step to a fixed allowance unconditionally and throws for a `full_month` period whose every day is Pagume; the two alternative readings were removed from `PayrollReadings` and from `PayrollOracleReadingsTest`; the case format refuses a case that states figures for a refused period; PYR-PAG-06 is exempt in `register-exemptions.php` as a refusal, with the Feature tests named. Three alternative readings remain, for the rules still Undecided (PYR-PRO-05, PYR-PEN-11, PYR-PEN-14).

**Existing expectations that changed.** `tests/Feature/PayrollRulesEngineTest.php` "pagumen full_month strategy pays the whole monthly salary for a short Pagume run" (2023-09-06 to 2023-09-11, basic 3,650,000) now expects the refusal, and keeps its assertions on a period one day longer (2023-09-06 to 2023-09-12), where basic stays 3,650,000 (PYR-PAG-06, PYR-PAG-02). `NetPayFloorTest`, `SalaryInForceTest` and `StatutoryParametersTest`: log version '1.12' to '1.13'. In the golden cases `GP-PAG-003` was replaced and `GP-PAG-008` took 9,863 for transport with its `undecided` flag removed.

**Result.** Failing first, then the gates. `vendor/bin/pest -c phpunit.accuracy.xml` (temp on F:): 895 passed, 36 skipped, 0 failed (1,419 assertions, 1,005 s); the payroll tally reads 313 stated fields not comparable (`days_employed` x156, `days_in_period` x157) and 35 fields withheld in 3 undecided cases (GP-PEN-007, GP-PRO-009, GP-RUN-003). Backend Pest over `tests/Feature/Payroll`, `tests/Unit` and the 25 other test files that name `PayrollEngine`, `AllowanceService`, `PreApprovalChecks`, `RunRegisterService` or `PayrollRunRefused`: 1,135 passed, 3 incomplete, 0 failed (8,618 assertions). The whole backend suite was not run. Collection 605 of 605 test classes in `tests/Unit` and `tests/Feature`. Pint and PHPStan (level 6) pass, `./scripts/gates.sh docs` passes, and `./scripts/gates.sh frontend` passes whole (i18n, Prettier, ESLint, tsc, Vitest 486 files and 3,745 tests). `generated.ts` and `api-reference.json` gained only the `pagume_gap` block: regenerated against the local MariaDB, the export also showed three unrelated differences from that database's schema (a `created_at` field, the `seller_*` fields and `access_role`), which were not committed; `scripts/api-types-check.sh` therefore still reports those two `api-reference.json` hunks on this machine and nothing for `pagume_gap`.

**Review fixes (2026-12-02).** An independent review confirmed the arithmetic, the guard placement, tenant isolation and the API contract, and found: (1) the banner printed the word Pagume next to a date the Ethiopian calendar already names Pagume, so it now has two texts, a range for a gap of two or more unbroken days and a list of dates for one day, a hole or two Pagumes, with no word Pagume beside a date; (2) the settings help mirrors the option labels; (3) the Afaan Oromoo refusal wording; (4) the banner showed on an approved or paid run, and now shows only while the run is `completed`; (5) `pagumeGap()` stopped at the first Pagume with a gap, and now lists the uncovered days of every Pagume the run touches, one query per candidate year; (6) a run for a Pagume-only period under `full_month` that was computed before the refusal existed could still be approved, so the approve endpoint and `PayrollEngine::approve()` now refuse it before anything is written, and voiding it still works; (7) the test for a six-day and a one-day Pagume passed with the guard in `begin()` removed, because the job's guard threw later, so it now goes through `reserve()` and the preview and process endpoints and asserts no run exists, and it was seen to fail with the guard in `begin()` disabled; (8) guide 13 said 89 cited rules, and by script from `cases/*.php` against the register it is 88: 46 Decided, 37 Implemented, 5 Undecided (PYR-RST-04 is cited only by restated cases); (9) PYR-PAG-07 now says it is the general question of a period shorter than a month; (10) the production counts, which the replay by log version later made unnecessary.

**Replay by log version (2026-12-02).** A stored entry is replayed with the fixed-allowance rule of its own calculation log version: below 1.13, or with no readable version, `counterfactual()` pays a fixed allowance without the Pagume step on both sides, so the paid side equals the stored payslip and a pay difference isolates the input that changed; at 1.13 or later both sides use the Pagume step; a preview, a run or a reprocess always uses it. `PayrollEngine::computeEntry()` takes a flag for it and the pay-difference recorder reads it through `counterfactual()`. `PagumeReplayTest` was written first and failed against the engine before the change: paid gross 108,493 where the stored payslip says 158,630, for the 1.12 entry, for the entry with no version and for the back-dated salary (transport 60,000 on both sides, basic 98,630 against 115,068, difference 16,438); the 1.13 entry and the preview passed already. After it, the recorder test stores `paid_gross_cents` 158,630 and a difference of 16,438.

**Not done.** Neither production count is a precondition of this deploy any more. The count of entries whose log has `pagumen_proration.applied` true in an organisation with an active fixed allowance rule was needed only because a replay of such an entry would have used the new formula on its paid side; it now uses the formula of the entry's own version, so the paid side equals the stored payslip whatever the count. The count of runs that are Pagume-only under `full_month` and not approved is not needed either: approval of such a run is refused, and it can be voided. Neither count was run. The Amharic and Afaan Oromoo wording of the refusal, the banner and the settings help is a first draft and wants a native read.

### 25cm. Eleven payroll rows from the payroll-parts mutation triage: eight Implemented, three Undecided (2026-12-01)

**Why.** The triage of the payroll-parts mutation survivors ([`MUTATION-PAYROLL-TRIAGE-2026-12-01.md`](MUTATION-PAYROLL-TRIAGE-2026-12-01.md), section 4) found nine places where [`PAYROLL-RULES.md`](../payroll/PAYROLL-RULES.md) says nothing, and the unit tests that made 25 uncaught survivors fail (#996) had to pin eight behaviours the register does not state. In the register they get ids and, where nobody has picked an answer, a place in "Waiting for a decision".

**Implemented (the code does it, no document stated it):** PYR-ALW-08 (a rule with no figure pays 0), PYR-OT-06 (0 minutes, days or hours pay 0, and 0 minutes look up no rate), PYR-PEN-16 (a floor never raises 0; the floor is applied after the ceiling), PYR-PEN-17 (what the contributory amount is), PYR-PEN-18 (minimum service needs a hire date), PYR-CS-08 (a balance of 0 or below withholds nothing; a zero deduction completes nothing), PYR-CS-09 (completion sets the status and the time together), PYR-ROUND-06 (a rate as text is exact to four decimals, otherwise rounded to ten-thousandths).

**Undecided, items 11 to 13 of the waiting list:** PYR-CS-10 (the range of a cost-sharing rate), PYR-ALW-09 (whether an allowance rule may be negative), PYR-ROUND-07 (the largest figure payroll handles, and whether refusing the run past it is right).

The register now has 128 rows, 16 of them Undecided. Guide 13's counts are updated. No case was added and no code changed.

### 25cr. The days group: 28 surviving mutants now fail a test (2026-12-01)

**Why.** The first mutation run ([25bz](#25bz-the-first-mutation-run-of-the-accuracy-suite-scores-and-1131-survivors-listed-2026-11-30)) left 51 mutants of `ExpectedDays.php` (14) and `TimesheetLedger.php` (37) that neither the accuracy suite nor the ordinary suite caught. [`MUTATION-DAYS-TRIAGE-2026-12-01.md`](MUTATION-DAYS-TRIAGE-2026-12-01.md) sorts them by reading the source, with the diff of each mutant, and gives the scenario for each group.

**The triage.** 23 EQUIVALENT (no input to any public method changes a result, with the argument for each: memo keys that no branch id can collide with, a `?? false` that is never reached, `(int)` casts on a typed sum, a tripwire that a single mutant cannot trip), 13 KILLABLE-RULE, 7 KILLABLE-NO-RULE and 8 KILLABLE-GUARD. The 28 killable mutants fall into 16 groups.

| File | EQUIVALENT | KILLABLE-RULE | KILLABLE-NO-RULE | KILLABLE-GUARD | Total |
|---|---:|---:|---:|---:|---:|
| `ExpectedDays.php` | 9 | 0 | 0 | 5 | 14 |
| `TimesheetLedger.php` | 14 | 13 | 7 | 3 | 37 |
| **Total** | **23** | **13** | **7** | **8** | **51** |

**What was built (tests only, no application code changed).**
- One golden case, `GC-ABS-009` (AR-ABS-05): a person with no punches on Tuesday 2026-10-13, read on Friday 2026-10-16, in an organisation whose only other record is dated 2026-10-15, after the day read. The day is not absent. To make the oracle agree, `tests/Accuracy/Oracle/CaseAdapter.php` now counts a peer as attendance in the period only when the peer is `true` or dated on one of the days read; before, any peer of any date counted. Every existing case uses `peer => true` or a peer on the day read, so none moved.
- 14 new ordinary tests and assertions added to three existing ones, in `tests/Feature/Attendance/TimesheetLedgerTest.php` and `ExpectedDaysTest.php` (the mutation suite collects that directory). Expected values come from the register rule each names, worked by hand before the code ran; none was changed after a run.

**Proof, by hand.** For each of the 28 ids the mutant's own diff from the run's detail output was applied to the application file, only the targeted test run, and the file restored (`git diff -- api/app` is empty). All 28 fail a test.

| Id | File:line | Mutator | Test that failed |
|---|---|---|---|
| `6b4dd2fad04187a9` | `ExpectedDays.php:211` | RemoveNullSafeOperator | leaveBetween reads a request whose leave type is not visible as plain paid leave |
| `00f9e21f701f0e30` | `ExpectedDays.php:213` | IdenticalToNotIdentical | leaveBetween names each covered day once, with whether the type is paid |
| `e0bf59dd15439a73` | `ExpectedDays.php:213` | BooleanOrToBooleanAnd | the same, and the not-visible type test |
| `eb4bc4066ac00bb7` | `ExpectedDays.php:213` | RemoveArrayItem | the same |
| `d88b7b265922d86c` | `ExpectedDays.php:216` | MaxToMin | leaveBetween names each covered day once |
| `be859acda24eca93` | `TimesheetLedger.php:102` | BooleanOrToBooleanAnd | returns the days and no rows when given no employees |
| `b34e9c5f7eca5fba` | `TimesheetLedger.php:160` | MinToMax | golden case GC-ABS-009 |
| `7863caa8089a0f1e` | `TimesheetLedger.php:167` | CoalesceRemoveLeft | a person with no branch beside a person in branch 1 |
| `eb8eddc5dfae1d38` | `TimesheetLedger.php:167` | IncrementInteger | the same |
| `c6f1dd9efd161ca5` | `TimesheetLedger.php:173` | BooleanAndToBooleanOr | no overtime day for a record never checked out |
| `192f4783af3c45e9` | `TimesheetLedger.php:177` | CoalesceRemoveLeft | work on a rotation's rest day is rest day overtime |
| `bcba67a04662d85a` | `TimesheetLedger.php:254` | NotIdenticalToIdentical | a record that holds no punch is not attended |
| `ef0c102a1d33f361` | `TimesheetLedger.php:453` | NotIdenticalToIdentical | the same (`check_ok`) |
| `cc39d06faaf95cfa` | `TimesheetLedger.php:269` | BooleanOrToBooleanAnd | a day that is late and leaves early counts as an early day |
| `07d7034975df563c` | `TimesheetLedger.php:269` | IncrementInteger | the same |
| `86270e599af3da42` | `TimesheetLedger.php:276` | FalseToTrue | no punch on a day off is rated late or early |
| `1a5cebd2fb0a2778` | `TimesheetLedger.php:277` | FalseToTrue | the same |
| `90d4285c8dba8c60` | `TimesheetLedger.php:356` | DecrementInteger | the minutes short of the schedule, day by day |
| `a1a7644670d8518a` | `TimesheetLedger.php:356` | IncrementInteger | the same |
| `b4aebbcf195b37ec` | `TimesheetLedger.php:390` | IncrementInteger | the same |
| `5fd37721a5fa023e` | `TimesheetLedger.php:359` | DecrementInteger | a shift's scheduled minutes, in the cell and in the total |
| `0b65329fc94014bb` | `TimesheetLedger.php:359` | IncrementInteger | the same |
| `ae9ea23ba03bb20e` | `TimesheetLedger.php:364` | RemoveArrayItem | a shift recorded twice is counted once and listed as passed over |
| `87191b29186a28bb` | `TimesheetLedger.php:378` | DecrementInteger | days employed run from the hire date to the end of the period |
| `c141e37d29102529` | `TimesheetLedger.php:378` | IncrementInteger | the same |
| `6533f28ea39c36c6` | `TimesheetLedger.php:406` | CoalesceRemoveLeft | each workday of an approved request is a leave day under its code |
| `395c7e763f4302f6` | `TimesheetLedger.php:493` | CoalesceRemoveLeft | a missed punch is read before a conflict on the same day |
| `8b0f1a24b13b8cdb` | `TimesheetLedger.php:494` | SmallerToGreaterOrEqual | the same |

**Three behaviours with no register rule, pinned as they are** (each test carries the comment "Characterisation, no register rule" and what it pins): short minutes, the early count of a late day, and the M code with its ranking against a conflict. They are now Implemented rows in [`ATTENDANCE-RULES.md`](../ATTENDANCE-RULES.md): AR-MIN-11 (short minutes: scheduled less worked, never negative, an absent day in full, per day), AR-STATUS-09 (a late day that also leaves early is counted in both `late_days` and `early_days`, its letter is L) and AR-ABS-09 (the M code and the ranking missed punch, automatic check-out, absence, the rest). Implemented means the code does it and no document states it; none of the three was ruled.

**One Undecided row.** AR-ABS-10: for the month in progress the code counts attendance only up to yesterday, so an organisation whose only record in the period is today's has no absences on the earlier workdays, while AR-ABS-05 says "in the period". It is item 19 of "Waiting for a decision". Guide 12 has its case count (102), the AR-ABS-05 row (GC-ABS-008, GC-ABS-009) and its list of rules with no case updated by hand; the table was not regenerated.

**Not done, by design.** The 23 EQUIVALENT mutants get no test. The three memo mutants could be killed only by a call-count spy on `HolidayService`, which would pin an internal detail. `is_paid` in `leaveBetween()`'s answer is read by no caller; the test pins it, and deleting the key would be the other way to retire three of the mutants. The `ExpectedDays` branch for a request whose leave type is hidden by the tenant scope is reached in a test only through a type of another organisation: a hard delete cascades to the request, and SQLite ignores the foreign key switch inside the test's transaction.

**Runs.** `./scripts/gates.sh accuracy`: 875 passed, 36 skipped (1408 assertions), including GoldenCasesTest and OracleCasesTest for GC-ABS-009 and RegisterConsistencyTest. `tests/Feature/Attendance` and `tests/Unit` together: 811 passed, 3 incomplete (the three known findings of [25ci](#25ci-seven-attendance-gaps-put-into-the-register-as-undecided-and-what-lateness-reads-after-a-shift-or-a-holiday-changes-2026-12-01)), 0 failed. Pint passes on the changed test files; the docs gate passes. The full backend suite and the frontend gates were not run in this worktree.

### 25cs. Absences read through one window: AR-ABS-10 and AR-ABS-11 (2026-12-01)

**Why.** Five readers decided on their own when a missing record is an absence, and none asked what the owner's ruling of 2026-12-01 asks. Payroll, the timesheet and reconciliation counted any row of the span, voided or without a punch, as proof that the organisation records attendance (`PayrollEngine::attendanceInUse`), so one voided test punch made every employee absent there and not in the absence report, which already filtered both. No reader had a start date: an organisation that began on the 15th showed every employee absent on days 1 to 14, about ten workdays each, and in `required` mode payroll approval was refused until HR filed leave or corrections for every one of them. The employee timeline read neither rule and called today absent. The ruling is `AR-ABS-10` and `AR-ABS-11` in [ATTENDANCE-RULES.md](../ATTENDANCE-RULES.md).

**What changed.** One class, `App\Services\Attendance\AbsenceWindow` (scoped binding, resolved at call time), answers `for(tenant, from, to)`: the first and last day of the span on which a missing record may read as absent, or none. The end is yesterday in the organisation's zone or the span's end, whichever is first. There is no window unless a record that is not voided and holds a punch (`AttendanceRecord::scopeAttended()`, the one predicate) of anyone in the organisation falls in that span and is over. The start is HR's `attendance_start_date` (new nullable `date` on `attendance_settings`, migration `2026_12_01_000002`, set on the attendance settings page next to the reconciliation mode) or, while it is empty, the date of the organisation's first attended record, all time. With neither, nothing is absent. A record before HR's date still shows that attendance is recorded; it only does not move where absences begin.

Readers: `PayrollEngine::unexplainedAbsences` and `unexplainedAbsencesFor` (so the run's absence list and reconciliation; `attendanceInUse()` and its memo are deleted), `TimesheetLedger` (grid, workbook, PDF), `ReportEngine::queryAbsences`, and `EmployeeAttendanceTimelineController`. The timeline now reads a workday in the window as `absent`, a workday that is today or later as `upcoming` (today is not over, AR-ABS-04), and a past workday before the start as the new status `not_tracked`; a record with no punch is read as no record. The executive dashboard's attendance rate expects no one before the start date, and when there is no start date it expects no one at all, so its rate is null. **The dashboard does not take AR-ABS-10's yesterday clip**: the rate is a presence share that deliberately includes today ("112 of 140 in"). The settings resource returns HR's `attendance_start_date` and the `attendance_start_date_effective` that is in use now, which the page prints under the field.

**Tenancy.** Every query states `tenant_id` on a scoped model; there is no `withoutGlobalScope` in the new code, so `tests/Feature/Security/tenant-scope-bypasses.php` and the count in the project `CLAUDE.md` do not move, and `TenantScopeBypassInventoryTest` passes. With no tenant resolved the scope reads no rows and there is no window. Callers checked: the payroll job, `RunScheduledReportsJob` and `RunDashboardDigestsJob` set the tenant before they read, and the dashboard and settings controllers are tenant requests.

**What changes for organisations already live.** Their absences before their first punch disappear from the payroll run's list, reconciliation, the timesheet and the absence report, and in `required` mode approval stops asking for leave or corrections for those days. An organisation that never recorded a punch has a null attendance rate on the executive dashboard where it had 0. Deploy needs `migrate` (`attendance_settings.attendance_start_date`); every reader of absences, and the settings endpoint, reads that column, so code deployed before the migration returns 500 on payroll absences, the timesheet, the absence report, the timeline, the dashboard and the settings page (deploy and migrate are one step, BASELINE 25f).

**Evidence.** Measured 2026-12-01 on SQLite (the backend gate's database) and PHP 8.3. Backend: `tests/Feature/Attendance`, `Payroll`, `Reports`, `Dashboard`, `NextSteps`, `Security` (bypass inventory and cross-tenant sweep included), `tests/Unit`, and the settings, alert-threshold, executive-dashboard, manager-portal and payroll-absence tests, run together: 2214 passed, 3 incomplete (13982 assertions), none failed. New: `AbsenceWindowTest` (11 cases), four settings cases, three payroll cases, two timeline cases, two absence-report cases, three dashboard cases. `./scripts/gates.sh accuracy`: 881 passed, 36 skipped (1414 assertions), "All gates passed". `./scripts/gates.sh docs` passed. Pint and PHPStan on the changed `app/` files: clean. Frontend: i18n check, Prettier and ESLint on the touched files passed. The full backend suite and MariaDB were not run, by instruction.

**Existing tests changed, none by weakening an assertion.** Five of them read absences before an organisation's first record, and now give the fixture an explicit start date, which keeps what the test was about: `AbsenceReportTest` "the span is cut to the last 92 days" (HR date 2026-01-01); `ReportHonestyTest`, the `rhAbsences()` fixture of three tests (2026-07-01); `ReportPackTest`, four timesheet tests through `rpTrackedFrom()` (2026-10-01); `ExecutiveMetricCorrectnessTest` "the attendance rate counts today in people" (2026-10-01); `AlertThresholdTest` "includes a breached threshold in the digest email" (2026-10-01, or three people are not expected and the rate is null). One test changed its expectation because the rule did: `ExpectedDaysTest` "the timeline says why a day without attendance is not an absence" read today (16 October) as `absent` and counted it in `totals.absent` (2); it now reads `upcoming` and counts 1, which is AR-ABS-04.

**Accuracy.** `AR-ABS-10` and `AR-ABS-11` are register rows, Decided, with the ruling's wording. Four golden cases (`GC-ABS-010` to `013`) carry hand values typed from the rule text: a voided peer record only; a first record on the 15th; HR's date over an earlier test punch; today's record not yet counting. The harness takes `peer` as a list of dates, `peer_voided` and `attendance_start`; the oracle models the rule from the register alone (span, qualifying days, start) and `DayClassifier::absent` gained the start. No hand value and no oracle line was changed to make the engine agree, and the engine and the oracle agree on all four. The generated months were not changed: their peer record is on the month's first working day, so the derived start did not move any day.

**Merged with [25cr](#25cr-the-days-group-28-surviving-mutants-now-fail-a-test-2026-12-01).** 25cr landed first with AR-ABS-10 as an Undecided row and its own reading of `peer` in the oracle. This ruling replaces both: the register row is the Decided one above, and the oracle reads `peer` through the span and the start. 25cr's `GC-ABS-009` (a peer record dated after the days read) keeps its hand value and now cites AR-ABS-10 beside AR-ABS-05, since "a record dated outside the span never counts" is the rule it exercises.

**Not done or not verified.** The migration was not run on MariaDB here (done by the owner's side). The new settings field was not seen in a browser. The page's own vitest (`settings-help-standard`) and `tsc` first failed on this checkout because `@radix-ui/react-radio-group` was missing from its copied `node_modules`; after `npm ci` both passed, and `./scripts/gates.sh quick` ended "All gates passed". The am and om wording of the four new strings was not read by a native speaker. Saving `attendance_start_date` bumps `DashboardCacheVersion`, so the dashboard's cached rate does not keep the old start date; a settings test pins it. Regenerating the API contract locally also rewrote `PayrollRunTrail.created_at` and `Position.access_role` (the local database differs from CI's); those hunks were left out of `generated.ts` and `api-reference.json`, which carry only this change.

### 25cv. Today's attendance counts follow AR-ABS-10 and AR-ABS-11 (2026-12-02)

**Why.** [25cs](#25cs-absences-read-through-one-window-ar-abs-10-and-ar-abs-11-2026-12-01) put payroll, the timesheet, reconciliation, the absence report, the timeline and the executive dashboard behind one window, and left three live readers of today on the old rule. `GET /attendance/today`, the manager and department dashboards (`ManagerDashboardService::attendanceToday`) and the team view (`TeamMonitoringController`) all called a workday with no record absent. An organisation that had not begun recording, or whose start date was still ahead, showed every employee absent; a voided record with a check-in hid an absence in `/attendance/today` and counted as present on the manager dashboard.

**What changed.** `AbsenceWindow::countsOn(tenant, day)` is AR-ABS-11 alone: true only when there is a start date and the day is on or after it. Today is not over, so it takes neither the yesterday clip nor the span test, the same reading the executive dashboard's today figure uses. `GET /attendance/today` builds its checked-in set from attended records only (not voided, holding a punch) and reports `absent` 0 unless `countsOn`. `ManagerDashboardService::attendanceToday` reads `->attended()` records, counts `present` as distinct employees with one, and reports `absent` 0 unless `countsOn`; the department view shares it. `GET /team/attendance/today` reads `->attended()` records, so a voided record no longer turns an absence into `voided`, and reads a workday member with no record as `not_tracked` (the word the timeline uses) unless `countsOn`; the summary's `absent` follows. `GET /team/attendance/summary` reads `->attended()` records and counts a day's absences only inside `AbsenceWindow::for` for the past, and for today only when `countsOn`. A day outside that still lists who was in, with `absent` 0, when it holds attended records (a trial punch before HR's date stays visible); a day outside with none is not listed, as a day with no due members and no records already was. `GET /attendance/today` takes a record holding a check-out only as attended, as `AttendanceRecord::scopeAttended()` does.

**Tenancy.** No new `withoutGlobalScope`; the inventory test and the count in the project `CLAUDE.md` do not move. `countsOn` reads through `startDate`, which states `tenant_id` on scoped models. The three readers are tenant requests; with no tenant resolved the id is 0, which reads no start date and counts no absence.

**What changes for organisations already live.** An organisation with no HR start date takes the date of its first attended record, so nothing changes for one that has recorded for a while. One that has never recorded shows 0 absent and `not_tracked` in the team list where it showed everyone absent. A voided record no longer makes someone present on the manager dashboard or hides their absence on the organisation's today. No migration.

**Review.** An independent review (Opus, 2026-12-02) of the first implementation found three defects, each verified in the code and fixed: the team today list let a voided record read `voided` instead of absent; `/attendance/today` required a check-in where `scopeAttended()` accepts a check-out alone; and the team summary dropped presence on a day before the start date, which AR-ABS-11 does not say. A case was added for each.

**Evidence.** Measured 2026-12-02 on SQLite and PHP 8.3. New `tests/Feature/Attendance/TodayCountsWindowTest.php`, 10 cases. With `ExpectedDaysTest` after the review fixes: 27 passed (191 assertions). After the review fixes, `tests/Feature/Attendance`, `tests/Feature/Dashboard`, `tests/Feature/NextSteps`, `tests/Unit`, `tests/Feature/Security` (bypass inventory and cross-tenant sweep included), `tests/Feature/Navigation` and `StartingPasswordGateTest`, run together: 1671 passed, 3 incomplete, none failed (11605 assertions). The first draft's seven cases: 7 passed (45 assertions). `tests/Feature/Attendance`, `tests/Feature/Dashboard`, `tests/Unit` and the team summary, team today, attendance engine and manager portal tests, run together before the one fixture fix below: 922 passed, 3 incomplete, 1 failed (8234 assertions). After the fix `ExpectedDaysTest` and `TodayCountsWindowTest`: 24 passed (175 assertions). `DepartmentDashboardTest`, `StartingPasswordGateTest`, `NavigationBadgesTest` and `tests/Feature/NextSteps`: 92 passed (449 assertions). Pint clean. PHPStan on the four changed `app/` files: no errors. `./scripts/gates.sh quick`: all gates passed (composer, Pint, i18n, Prettier, ESLint with 15 existing warnings, tsc, docs links). `./scripts/gates.sh docs`: passed. `scripts/api-types-check.sh` carries no hunk from this change (the docblocks first put on the controller methods were published by Scramble as operation summaries, so they became plain comments inside the methods); it still fails on three hunks that the local database produces (`minimum: 0` and two nullable date-time fields), the drift 25cs already records, and `generated.ts` was not regenerated.

**Existing test changed, no assertion weakened.** `ExpectedDaysTest` "the team view drops leavers and shows a holiday as a holiday" read an `absent` member in an organisation that had never recorded; it now gives the fixture HR's start date of 2026-10-01. Its assertions are unchanged.

**Not done.** No frontend change: `not_tracked` is a new value of the team list's `status`; a search of `src/src` for the team list's other statuses (`checked_in`, `early_leave`) found no screen that maps them, so none was changed, but none was seen in a browser. The full backend suite and MariaDB were not run.

### 25cx. Mutation timeouts hid survivors: the limit gets headroom and every timeout is named (2026-12-02)

**Why.** The plugin (`pestphp/pest-plugin-mutate` 3.0.5) counts a mutant whose tests it stopped on a time limit as caught. On the days group, accuracy suite, main at `0836ec88eb` recorded 61 untested, 100 timeout and 264 tested, against 154 untested, 7 timeout and 264 tested at `d02f4e24fe`. The tested count did not move; about 90 survivors moved into the timeout column. The score read higher than the tests earned, because a timeout counts as caught. The CI log lists only the untested ids, so the timeouts could not be identified afterwards.

**Mechanism.** The limit for one mutant is the initial suite duration plus the larger of 5 seconds and 20 percent of it, so 1.2 times the initial run. The initial run is serial: the plugin takes `--parallel` for itself. The mutants then run four at a time on a four vCPU runner, and with `--bail` a killed mutant stops early while a survivor runs every covering test to the end. Under four way contention a survivor with a large covering set exceeded the 20 percent headroom and was recorded as a timeout.

**What changed.** `api/tests/Support/MutationTelemetry.php` swaps the plugin's `TelemetryRepository` in the container for a subclass that multiplies the initial duration by `MUTATION_TIMEOUT_FACTOR`, so no vendor file is patched. It also registers two subscribers that append one line per untested or timeout mutant to `MUTATION_RESULT_LOG`: kind, mutant id, file and line, mutator, duration and limit. `api/tests/Pest.php` calls `register()`, which does nothing unless the factor is a number of at least 1, and does nothing in a mutant's own process. `./scripts/gates.sh mutation` defaults the factor to 2, so the limit is 2.4 times the initial run (`MUTATION_TIMEOUT_FACTOR=1` keeps the plugin's own limit and still writes the file), writes `storage/logs/mutation-<group>-<suite>-results.txt`, and prints and adds to the job summary the factor, the counts, every timeout line, and the share caught by a failing test (tested over tested, untested and timeout). `.github/workflows/mutation.yml` uploads the results file with the log.

**Proof.** CI run 46811159219 on this branch at `9f1f29b971`, days group, both suites, factor 2. The expected outcome was written down before the run. No local gate run was possible, because this machine has no PCOV or Xdebug.

| Suite | Untested | Timeout | Tested | Caught by a failing test |
|---|---|---|---|---|
| accuracy | 163 | 0 | 264 | 264 of 427 = 61.8% |
| default | 35 | 0 | 394 | 394 of 429 = 91.8% |

- **Tested did not move.** Tested is 264 in the accuracy suite, the same as at `d02f4e24fe` and at `0836ec88eb`. The change alters how a survivor is recorded, never whether a test fails, and every former timeout is now a named survivor.
- **Survivor ids, against the 154 at `d02f4e24fe`.** Ten ids are new and one is gone. #1008 moved lines in `TimesheetLedger.php`, which changes some ids, so this difference is not read as kills.
- **Above the written range.** Untested came out at 163. The range written beforehand was 90 to 155, on the guess that newer cases would kill some survivors. Tested stayed at 264, so they killed at most one.
- **The four `rank()` mutants.** `23389528cfd74e2b`, `83e6ff59f2d637f1`, `e240638ef9ec68d3` and `fcd0235d13cea267` all came out untested in the default suite, as equivalent mutants should.
- **The gate's own summary.** It printed these counts from the job log, which proves the parsing in `gates.sh` end to end.

**Headroom is real but not wide.** Factor 2 leaves about 20 percent margin on this group:

| Suite | Slowest survivor | Limit | Times the initial run |
|---|---|---|---|
| accuracy | 242.1 s | 297 s (initial run about 124 s) | about 1.95 |
| default | 173.3 s | 254 s | about 1.64 |

Under the old 1.2 times limit, about 149 seconds in the accuracy suite, every accuracy survivor slower than that was a timeout. A survivor that crosses the new limit now shows as a named timeout line, not a silent catch.

**Every group at factor 2.** CI run 46830635352, at `d45bbb8bc3`, ran all eight groups on the accuracy suite. Old figures are from run 46379625947 on 2026-11-30 at the plugin's own limit. "Caught" is tested over mutants.

| Group | Mutants | Untested | Timeout | Tested | Caught | Old mutants | Old timeout | Old caught |
|---|---|---|---|---|---|---|---|---|
| `engine` | 613 | 238 | 2 | 373 | 60.8% | 480 | 3 | 47.1% |
| `shifts` | 305 | 132 | 5 | 168 | 55.1% | 231 | 73 | 53.2% |
| `overtime` | 330 | 105 | 1 | 224 | 67.9% | 207 | 66 | 67.6% |
| `days` | 427 | 163 | 0 | 264 | 61.8% | 425 | 5 | 55.5% |
| `payroll-engine` | 778 | 335 | 1 | 442 | 56.8% | 721 | 5 | 58.7% |
| `payroll-parts` | 361 | 139 | 0 | 222 | 61.5% | 361 | 0 | 61.5% |
| `leave` | 373 | 138 | 0 | 235 | 63.0% | 264 | 6 | 65.2% |
| `calendar` | 406 | 167 | 2 | 237 | 58.4% | 406 | 27 | 58.4% |
| **All eight** | **3,593** | **1,417** | **11** | **2,165** | **60.3%** | 3,095 | 185 | 57.5% |

- **Timeouts fell from 185 to 11.** Each of the 11 is named in its group's results file.
- **`calendar` is the clean control.** Its code did not change: 406 mutants and 237 tested both times. All 25 of the timeouts it lost reappear as survivors, and none as kills.
- **`payroll-parts` is the same on both runs.**
- **Mutant counts grew elsewhere.** In the other groups the code grew between the runs (split shifts #986 and #992, the minute cut #1008, and the survivor PRs), so there the old and new figures are not like for like.
- **The plugin's own printed score was wrong by most in `overtime`.** It printed 99.52% on 2026-11-30; tested over mutants is 67.9% now.

The 11 timeouts each ended exactly at their limit:

| File and line | Mutator | Count |
|---|---|---|
| `EthiopianCalendar.php:230` | `PostDecrementToPostIncrement` | 1 |
| `EthiopianCalendar.php:232` | `SmallerOrEqualToGreater` | 1 |
| `AttendanceEngine.php:129` | `IfNegated` | 1 |
| `AttendanceEngine.php:131` | `RemoveMethodCall` | 1 |
| `OvertimeClassifier.php:94` | `RemoveMethodCall` | 1 |
| `PayrollEngine.php:1669` | `ContinueToBreak` | 1 |
| `ShiftMatcher.php:380` and `:381` | `UnwrapArrayMap` | 2 |
| `ShiftRotation.php:46` and `:47` | `RemoveArrayItem` | 2 |
| `Shift.php:46` | `RemoveArrayItem` | 1 |

The two calendar mutants turn a loop counter or its bound around, so they look like real infinite loops. The rest were not read.

Survivors came close to the limit in three groups. The slowest survivor in `days` took 216 s of 255 s, in `leave` 250 s of 304 s, and in `payroll-parts` 91 s of 247 s.

**Not verified.**
- **The 11 timeouts.** Whether each is a real loop or a slow survivor has not been read from the code.
- **The default suite.** It was rerun only for `days`.
- **Real infinite loops.** A mutant that is slow because of a real infinite loop still ends as a timeout; the results file is what shows which.

### 25cz. The mutation plugin ran no test for a mutant on a heavily covered line, and listed it as surviving (2026-12-02)

**Why.** While writing tests for the shifts group ([25cy](#25cy-the-shifts-group-37-surviving-mutants-now-fail-a-test-and-seven-register-rows-2026-12-02)), 34 mutants that each had been killed by hand, by applying the mutant's diff and running the new test, were still listed as survivors by the ordinary (`default`) suite on CI ([run 46887604196](https://github.com/syntax-ict/Ethr.et/actions/runs/46887604196)). They had run for about 14 seconds each, against 193 seconds for the suite's first pass, so no test had run.

**Mechanism, measured on this machine.** For each mutant, `MutationTest::start()` in `pestphp/pest-plugin-mutate` builds one `--filter` regular expression with an alternative per test that covered the mutated line, taken from the coverage report. PCRE refuses to compile an expression of about 38 KB: a filter of 350 covering tests compiles and matches, and one of 400 gives "regular expression is too large". PHPUnit's `NameFilterIterator` calls `@preg_match`, so the failure is silent and no test is accepted; Pest prints "No tests found" and exits 0; the plugin reads exit 0 as "no test failed" and records the mutant as untested. The ordinary suite covers the shift classes' hot lines with more than 350 tests. Version 5.x of the plugin builds the filter the same way, so upgrading does not help.

**What changed.** `api/tests/Support/MutationTelemetry.php`, which already extends the plugin through its events, now acts before the plugin reads the coverage report. Every line covered by more than 50 tests is rewritten, in the report, to one entry per test class (`Class::`), which the plugin turns into the filter `Class::(.*)`. That runs a superset of the covering tests, so a failure it finds is still a detection and no covering class is dropped, and a run can never take longer than the whole suite. `MUTATION_FILTER_CLASSES=0` switches it off. Two diagnostics are added to the results file: an untested mutant whose process printed "No tests found" ends with `no-tests-ran`, and a tested mutant whose command never started (exit 126 or 127, "Argument list too long") gets a `tested-without-running` line; and one `collapsed` line says how many lines were rewritten. `./scripts/gates.sh mutation` prints all three counts. `api/tests/Unit/MutationFilterCollapseTest.php` pins the collapse, and shows that 600 uncollapsed ids give a filter PCRE rejects while the 40 collapsed classes compile and match. No file under `vendor/` is patched.

**Measured.** Run 46918278788, shifts group, ordinary suite, on this change with the survivors' tests of 25cy and the suite collection of 25cw; compared with run 46887604196, the same tests without this change.

| | Untested | Timeout | Tested | Mutants |
|---|---:|---:|---:|---:|
| Before this change | 146 | 0 | 211 | 357 |
| With this change | 64 | 9 | 291 | 364 |

- **Collapsed:** 4,396 lines, 1,446,515 test ids into 170,257 class entries.
- **Hand-killed mutants:** all 41 (the 37 rows of 25cy and the four non-equivalent mutants that had timed out) are no longer listed untested; the control said 34 of them were.
- **Diagnostics:** `no-tests-ran` 0, `tested-without-running` 0.
- **The 9 timeouts** are all in `ShiftMatcher::candidates()` (lines 379 to 386) and all are EQUIVALENT rows of the shifts triage (an `IN` list with duplicate ids, dropped keys or a NULL). An equivalent mutant is never killed, so on a hot line it now runs every test of the covering classes and meets the limit of 2.4 times the first pass (251 seconds). The plugin counts a timeout as caught; the results file names each one, and each is known to be equivalent.
- **The 64 untested** are 30 equivalent, 18 guards that 25cy leaves untested by decision, 3 that wait on AR-SHIFT-10 (rows 60, 63 and 65) and 13 that only the ordinary suite lists, none in the triage's 99 because the accuracy suite catches them.
- **Time:** the job took 61 minutes, against 48 for the control run with the same tests.

**What this changes in the numbers already recorded.** Every ordinary-suite survivor list taken before this change overstated the survivors on heavily covered lines: the days and shifts triages' "survived both suites" sets, the days group's ordinary-suite line in 25cx (35 untested, 91.8% caught by a failing test), and the shifts count in 25cw. The classifications in the triages are reading of the source and stand; the lists they started from do not. The accuracy suite's filters are short, because it has few test methods and cuts dataset names, but no run of it carried the diagnostics, so that is not measured. Row 86 and 87's disappearance from the accuracy survivors in run 46887604196 shows that suite counting kills correctly where it was tested.

**Not verified.** The other seven groups on the ordinary suite with this change: a hot-line equivalent mutant now runs whole classes, so groups with many of them take longer than the shifts group's 61 minutes, and each job has a limit of 340 minutes. A class name with an underscore does not match the plugin's pattern (`[a-zA-Z0-9]*` before `::`), with or without this change.

### 25da. A notice can be acknowledged, and HR can see who has read it (2026-12-04)

**What changed.** Announcement engagement PR 1 ([plan](../upgradeing-plan/announcement-engagement-plan-2026-12-04.md)). One migration adds `announcements.requires_acknowledgement`, `announcements.allow_reactions` (read by PR 2) and the table `announcement_reads`: one row per person per notice, unique on `(announcement_id, user_id)`, every index named. `POST /announcements/{a}/read` and `/acknowledge` write the caller's own row, idempotently; `GET /announcements/{a}/readers` lists the audience by state for `announcement.manage`. `AnnouncementResource` gains the notice's two switches, the reader's own `my_read_at` and `my_acknowledged_at` (from subqueries on the list query, one query for any number of rows) and, for a manager on the single read only, `reach: {audience, read, acknowledged}`.

**The bypass inventory moved from 206 to 205 sites, still across 80 files.** The audience rule moved out of `NotifyAnnouncementAudienceJob::resolveAudience()` into `Announcement::audienceOf()`, which runs under the tenant scope and states `tenant_id`. The job still looks its notice up with its stated `tenant_id` and sets the tenant before calling it, so the job lost its users bypass (2 to 1 in `tenant-scope-bypasses.php`). The same method is the "Y" in "read by X of Y", so who is told and who is counted cannot disagree. `AnnouncementAcknowledgementTest` pins that the job notifies exactly `audienceOf()`.

**The evidence is locked.** Once anyone has acknowledged, `update` refuses a change to the title or body with a 422 (every other field stays editable) and `destroy` refuses with a 422, because the foreign key would cascade the acknowledgements away; archiving, by setting the expiry, keeps them. `acknowledged_at` is set once by a conditional update and never moves.

**Person-only.** Read and acknowledge are in `BlockImpersonatedActions::BLOCKED_ACTIONS` (a support session would forge the record) and `ApiKeyAbilities::PERSON_ONLY_ROUTES` refuses every API key the paths `announcements/{id}/(read|acknowledge|reaction)`; without it a key with `write` acts as its creator. Both routes are pinned in `routes-without-authorization.php` (no Gate call: allowed because the caller can read the notice, re-run through `isReadableBy`, and every other case is `show()`'s own 404).

**Not verified.** Not seen on production; the owner has not read the Amharic or Afaan Oromoo strings. The E2E journey in `e2e/announcements.spec.ts` was written, not run.

### 25dc. The leave-type screen no longer shows only the Labour seniority text to civil organisations (2026-12-04)

**What was wrong.** The corrections of §25cu (the number 1353/2025, the setup note, the law register, the leave register, the three `employment.framework` rows) left one string that every organisation sees on the leave-type screen: the help under the seniority fields said only that Labour Proclamation 1156/2019 adds a day for every two years, which is wrong for a federal civil servant (Proclamation 1353/2025: 20 working days, one more for each additional year, thirty in all).

**What this pull request changes.** Documents and copy only. `leave_types_page.seniority_details` in English, Amharic and Afaan Oromoo, and its English fallback in the page, now add the civil-service values and say ETHR does not apply them yet. `docs/DEPLOYMENT.md` records that `2026_12_03_000002` is data-only. No migration, no calculation, no default, no leave value and no behaviour changes.

**Checked and left as it stood.** The other strings of the plan's list were already corrected by §25cu: `PolicyProfileCatalog`, `lang/{en,am,om}/onboarding.php` `leave_public`, `INDUSTRY_TEMPLATES.md`, `README.md`, `ORGANISATION-TYPES.md`, `STATUTORY-PARAMETERS.md`, and the law register's 1353 headings and rows for Arts. 33, 56, 58, 59(3), 60 to 66, 68 to 70. The old migration `2026_11_23_000001` is not edited; `2026_12_03_000002` corrects the production rows.

**The state of the ruled leave rows.** LVR-SICK-12, LVR-ORG-01 and LVR-FCS-01 to LVR-FCS-10 keep the state Undecided (legal) with the text "Ruled 2026-12-02, build pending". The register's own rule (How to read a row) gives the reason, and `Registers::ROW` accepts only Decided, Implemented, Undecided (legal) and Undecided, so a fifth state would make `RegisterConsistencyTest` report the rows as unparsed. Each says it was ruled by the owner through the development session and that no counsel has signed.

**Not done.** A native read of the Amharic and Afaan Oromoo sentences added here (the Amharic keeps 1353/2017, the Ethiopian-calendar number, as the setup note does); the build of the civil-service values (PR I).

### 25dd. The overtime group: surviving mutants now fail a test, four register rows, and three findings left open (2026-12-05)

**The run.** Mutation run 47392472898 on main `7bfc03e4a4`, group `overtime` (`AttendanceRecord`, `OverlappingAttendance`, `OvertimeClassifier`, `PeriodOvertime`), both suites. 70 mutants survive both. The triage is `private-docs/accuracy-overtime-survivors-2026-12-04/TRIAGE.md`.

**The triage counts.** CATCH 32 (7 by a golden case, 15 by a Pest test of a rule or the method's arithmetic, 10 by a Pest test of a guard no caller reaches today), NO-RULE 16, EQUIVALENT 21, killed already 1. Total 70.

**What this change adds.** Tests, golden cases and register rows only; nothing under `api/app/` and nothing under `tests/Accuracy/Oracle/` changed. Every hand value was typed from the register text before the engine or the oracle was asked, then compared with the triage, the engine and the oracle.

- **Golden cases:** `GC-SPLIT-025` (a split record shorter than its break), `GC-OT-024-pre` and `-post` (a carrier that checked in after its shift's end), `GC-OT-025` (a tie in length, the lowest id pays), `GC-OT-026` (a record that begins exactly at the earlier date's check-out). The guide counts 224 cases, 219 before (unique ids, `-pre` and `-post` counted apart). The case for an absence that ends when the gap begins was written and dropped, see below.
- **Pest tests,** each shown to fail against its mutant by applying the mutant to the one source line, running the test, and reverting (`git status` on `api/app` clean after every one):

| Test file | Kills |
|---|---|
| `tests/Unit/OverlappingAttendanceTest.php` | a39330a7, 242aed00 (a record of no length, lower id), 1d400033, 90b29d54 (input order), 36d53751 (tie by id), 8656048c, 4e5963a0, 13660e5a (open record), aee0f9d1 (the reach of a date not read as a day) |
| `tests/Unit/OvertimeClassifierTest.php` | df1cfa11, 4596b32e (the group's span), 1a6729e8, 48bd0b0a (`workedWindow()`), 28f27302 (`workDate()`) |
| `tests/Feature/Payroll/DayReadingOvertimeTest.php` | a1a3d76f, 977fd530, fb73ddae (sort of one date), bffe3f17 (later date first), 765e4dda, 01e320ba, 766824ae (the reach), 75902d38 (touching), ce47a07e (AR-OT-15), 551def5c, 25b276f5, 472243be, 58cc6d9d (guards), 1773ea4c, 9b641719 (AR-MIN-20, characterisation) |
| `tests/Feature/Attendance/SplitShiftEngineTest.php` | a10c49d0 (orphan `in`), 6d7c4599 (seconds), a8131806, 716622fc, 8185a888 (AR-SPLIT-15), 2c461679, 00febdf9 (the gap's edges), 1808b8bb (never below zero) |
| `tests/Feature/Attendance/AttendanceRecordRewriteTest.php` | e559b411 |
| `tests/Feature/Attendance/AttendanceRecordCoordinatesTest.php` | 7f832deb, 45977bef |
| `tests/Feature/AttendancePhotoRetentionTest.php`, now collected by `phpunit.mutation.xml` (a prefix entry; `--list-tests` on that file lists its 23 tests) | 76c1c0b5, 8c18ff7d |

Two ids are added to that by the lower-id half of P4 (c) in `OverlappingAttendanceTest.php`: a39330a7 and 242aed00. That is 42 ids shown to fail by hand, 4 of them by characterisation of behaviour no register row decides (1773ea4c and 9b641719 by the AR-MIN-20 tests, 7f832deb and 45977bef by the coordinates test); 2c461679 is killed by the test that pins the item 23 ambiguity below.

- **Register rows:** AR-OT-15 and AR-SPLIT-15 (Implemented); AR-MIN-20 and AR-MIN-21 (Undecided, items 21 and 22 of the waiting list) and item 23 for the AR-SPLIT-02 and AR-MIN-04 wording, no new row. AR-MIN-20 has Pest characterisation tests and no golden case; AR-MIN-21 has no test, because it would pin the order the database returns rows in.

**Accepted, or left alive.**

- **Equivalent, 15 strict** (no input at all changes a result): 85755d4b, a5645784, 9d4a57b6, b3c45d1e, 6ae8805e, a135b1c4, 3a309d9b, 2f3a1398, 6bdbe274, 8f893c49, 51106cd4, 297a759b, d3518afc, aaca68da, ec58b6a9.
- **Accepted: they differ only for inputs no writer produces, 6:** cae98262 (a per-record closure no caller passes), b30ce283 and bec81b29 (a fraction of a second no stored punch has), 4e3d4293, 2fd4d947 (a night window stored as strings), 905ab46b (an overlapping night window).
- **Model attributes outside both registers, 4:** f8341626, 5911ee25 (integer casts that both drivers return as integers), 5f61fd16 (`photos_deleted_at`, never read as a date), eed8cc68 (an empty-string punch no request reaches).
- **5df7fcdf** (no `(string)` on a break's `at`): every writer stores a string, and for an integer the original throws.
- **81f745ff** waits on AR-MIN-21.
- **a39330a7 and 242aed00** are killed by the test of a record of no length at another's check-in with the LOWER id, in both input orders (AR-OT-07: touching is not overlap), shown to fail with each mutant. The higher-id assignment is finding F1 and is not pinned: main's answer there depends on the id.
- **Already a real kill:** 5c3d2937 (removing `$day->addDay()` is an infinite loop; the timeout is the kill).

**Findings, left open.**

- **F1, a zero-length record at another record's check-in is grouped by its id** (`OverlappingAttendance::skipped()` and `dayPlan()`). AR-OT-07 says a record ending exactly when the next begins does not overlap. Zero minutes move; the skipped list and the timesheet's duplicate mark do. A code change, in a follow-up pull request; P4 (c) is written then.
- **F2, which earlier record a clipped record names follows the order the query returned** (AR-MIN-21). A code change in the same follow-up, or the owner's decision to leave it.
- **F3, a later-dated record wholly inside an earlier date's record is listed as passed over, not as a cross-date overlap** (AR-MIN-20). An owner question: AR-MIN-17 says the pair is flagged for HR.

**An oracle defect, found by this work; the fix follows in a separate pull request.** A day on SP1 with the live punches in 08:00, out 14:00, in 14:30, out 18:00 has an absence that begins exactly at `split_in_time`. AR-SPLIT-04's parenthetical says an absence that begins at or after `split_in_time` is an ordinary break, not a return from the gap, so late is 0, and the engine says 0. The oracle's `Rater::splitStatusAndMinutes` takes the first absence with `$back >= $splitOut` without checking where it began, so it answers 30; `DayReader::returnFromGap` has the check (`$from < $splitIn`) and the two oracle readers differ. The golden case was not committed and nothing was changed to make the two agree: the engine's late 0 and worked 480 are asserted by a Pest test. The oracle was not edited here; the fix and the golden case come with the pull request that fixes it.

**A contradiction between two Decided rows, now waiting-list item 23.** AR-SPLIT-02's definition says an absence joins the gap's union when it overlaps the gap; AR-MIN-04 and AR-SPLIT-02's own tea-break sentence say "touches". Elsewhere the register uses touching for sharing an endpoint (AR-OT-07, `GC-OT-021`). On an absence that ends exactly when the gap begins (out 11:30, back 12:00 on SP1) the first reading gives worked 480 and the second 450; the engine, the oracle and the triage give 480. Neither Decided row was reworded. A golden case would assert one reading of an open question, so it was dropped; a Pest test pins today's answer and says it is a characterisation. It is the owner's question.

**Not verified.** The mutation job was not re-run on this branch when this section was written, so the 42 ids are shown by hand, not by the plugin. The count of mutants the plugin then lists as surviving is not known. The day-minutes section of this document that main labels `25da` is the first of the two `### 25da` headings (the second is the notice acknowledgement); the anchor `25da` reaches only the first.

The 70 add up: 42 killed here, 21 equivalent or accepted as above, 4 model attributes accepted, 5df7fcdf accepted, 5c3d2937 already killed, and 1 left (81f745ff, waiting on AR-MIN-21).

### 25de. A tie of latest check-outs names one record whatever the read order; the zero-length record question is raised, not fixed (2026-12-05)

**What changed.** `OverlappingAttendance::dayPlan()` only: one `usort`, at the top of the per-date loop. Finding F2 of §25dd, closed. Finding F1 is not fixed, see below.

- **F2.** `dayPlan()` walked each work date's records in the order the query returned them, and kept the first record with the latest check-out as the one a clipped or passed-over later record names. Payroll (`gatherOvertimeByType`), `TimesheetLedger` and `RecordDayShares` query with no `ORDER BY`, so the named record could differ between the calculation log, the timesheet and the record screen. Each date's records are now sorted by (check-in, id) before they are used, so on a tie the named record is the one with the earliest check-in, then the lowest id. The same kind of drift was fixed for the skipped list's order in `PeriodOvertime` (AR-OT-15).
- **No minute moves.** An Opus review brute-forced every set of three records, two dates, shift and reads flags, every input order, old against new: the record named is the only thing that changes, and no span, clipped time or skipped id depends on which record is named. `PeriodOvertime` uses the holder only for the `kept` public id, `RecordDayShares` only whether there is one, `TimesheetLedger` only the `record` keys.

**The ruling.** AR-MIN-21 is Implemented, no longer Undecided, and its waiting-list item (22) is removed; item 23 keeps its number. Decided 2026-12-05 by the development session at the owner's instruction "decide for me"; no accountant has signed, and it is recorded as that, not as an outside signature. It also closes mutant 81f745ff of §25dd.

**F1 was tried and taken out: it moves minutes.** The first version of this change also sorted spans on (check-in, check-out, id) in `skipped()` and `dayPlan()`, so that a record of no length never joined the record that starts when it does. The review found that it is not only a list:

- For work dates read as a day, a record of no length on a shift could be the carrier of the group (AR-OT-14, the carrier must have a shift). A 08:30 to 20:00 record without a shift and a 08:30 to 08:30 record on S1, the first with the lower id: before, the zero-length record joined and carried, 150 minutes of normal overtime; after, the long record pays alone and earns 0 (AR-OT-08). Whether the day is a rest day also comes from the carrier's shift. 4,188 of the brute-force evaluations differed in rated minutes, all of this kind.
- On the earlier reading (live for every date before 2027-01-01) the timesheet takes the records `skipped()` returns out of the records it counts. A zero-length record that stops being skipped starts to count, so its late and early minutes show and can set the day's code to late or early. Shown on the timesheet only; `missedByDate` reads only dates read as a day, so it is not a deduction.

The new behaviour is the one the old code already gave when the zero-length record had the lower id, and it matches AR-OT-07, but it is a change of figures, so it is a ruling and not a tidy-up. It is recorded as **AR-OT-16, Undecided** (waiting-list item 24): grouped never, always or by the ids as today, and whether a record of no length counts for late and early at all. Until then the code is as before. Mutants a39330a7 and 242aed00 stay killed by the lower-id test of §25dd.

**Tests.** Each was shown to fail on the unfixed code, then to pass.

- `tests/Unit/OverlappingAttendanceTest.php`: the day plan fed the same records in both input orders names the 22:00 record when two earlier records end together (record 1 at 22:00, record 2 at 23:00, both to 07:00, the later-dated record 06:00 to 10:00). This is the proof that the named record does not depend on the read order, which the Feature test cannot give because `dayTally` always reads in id order.
- `tests/Feature/Payroll/DayReadingOvertimeTest.php`: the N3 case names the 22:00 record; with the creation order swapped, so the 23:00 record has the lower id, it still does; with equal check-ins the lowest id is named.
- **No golden case, for F2 or F1.** The golden fields show neither the skipped list nor the named record. An F1 case was tried (S1, a manual 08:30 to 20:00 and a manual 08:30 to 08:30) and the oracle disagreed on `live` (it counted 1: it does not count a record of no length); the register does not say whether such a record is live. The case was dropped and the oracle left alone.

**Deploy.** No migration, no queue drain, nothing in `docs/DEPLOYMENT.md`.

### 25df. The oracle reads a late return only from an absence that began before `split_in_time`; `GC-SPLIT-026` is added (2026-12-05)

**The defect.** AR-SPLIT-04 reads the late return from an `in` at or after `split_out_time` that closes an absence which began before `split_in_time`, and says an absence that begins at or after `split_in_time` is an ordinary break. `Rater::splitStatusAndMinutes` (the per-record path of the oracle) took the first absence with `$back >= $splitOut` and never looked at where it began; `DayReader::returnFromGap` (the day path) already did, with `$from < $splitIn`. The two paths of the oracle therefore disagreed with each other and, on one input, with the register. The input is SP1 with live punches in 08:00, out 14:00, in 14:30, out 18:00: the absence begins exactly at `split_in_time`, so the register says late 0 and the engine says 0, and the oracle answered 30.

**The fix.** One condition in `tests/Accuracy/Oracle/Rater.php`: the loop now takes the first absence with `$from < $splitIn && $back >= $splitOut`, with a comment citing AR-SPLIT-04. Nothing under `api/app/` was read or changed; the oracle was corrected from the register text alone, and it still uses no `App\*` and no Carbon.

**The case.** `GC-SPLIT-026` (AR-SPLIT-04, `cases/split.php`): the punches above on SP1 give one live record, status `present`, late 0, early 0, and one recorded absence (`out`, `in`). The hand values were typed from the register: arrival 08:00 is within grace of the shift's start (AR-SPLIT-03, AR-MIN-01); the absence 14:00 to 14:30 begins at `split_in_time`, so it is not a return from the gap (AR-SPLIT-04) and late is 0; the check-out 18:00 is the shift's end, early 0 (AR-SPLIT-05). **Worked is deliberately not asserted.** Whether an absence that only touches the gap (here it begins when the gap ends) joins the union of AR-SPLIT-02 is the "overlaps" against "touches" wording question, waiting-list item 23 (480 on the first reading, 450 on the second); a case must not settle it, as `GC-SPLIT-026`'s comment says. This closes the note in 25dd that the case was tried and dropped: the oracle defect it named is fixed, and the case is added without the worked figure, which is the part the register does not decide. The guide counts 225 cases (224 before) and gains an AR-SPLIT-04 traceability row.

### 25dg. Three attendance rulings: a touching absence, a later-dated record wholly covered, a record of no length (2026-12-05)

All three were decided 2026-12-05 by the development session at the owner's instruction "decide for me" (the owner wrote "what do you think decide for me"). No accountant has signed; each is recorded as that, never as an outside signature. Waiting-list items 21, 23 and 24 are removed, with a footnote in the register.

**1. AR-SPLIT-02 against AR-MIN-04 (item 23): "overlaps", meaning shares time.** An absence that only touches the gap (ends exactly when it begins, or begins exactly when it ends) is not in the gap's union; it is covered by `break_minutes` like any other absence. Reasons: the engine and the oracle already read it this way, and AR-OT-07 already says touching is not overlap. AR-MIN-04 now says "overlaps it (shares time with it; one that only touches it does not)"; AR-SPLIT-02's tea-break sentence says "does not overlap the gap" and gains the touching example (out 11:30 and back 12:00 on SP1 is 480). No code changed. `GC-SPLIT-026` now asserts `worked` 480 (08:00 to 18:00 is 600, less the gap 120; the absence 14:00 to 14:30 begins when the gap ends, shares no time with it, and `break_minutes` is 0 on SP1). New `GC-SPLIT-027` (id free on origin/main and in the open PRs) is the case dropped in 25dd: SP1, in 08:00, out 11:30, in 12:00, out 18:00. Hand values from the register as now worded: worked 600 - 120 = 480 (the absence 11:30 to 12:00 only touches the gap); status `present` and late 0 (in 08:00 is on time, AR-SPLIT-03, AR-MIN-01; the return at 12:00 is not later than `split_in_time`, so no late return, AR-SPLIT-04); early 0 (out 18:00 is the shift's end, AR-SPLIT-05); one live record, 0 conflicts, breaks `out`, `in`. Engine and oracle both gave the same values on the first run. The two Pest tests in `SplitShiftEngineTest.php` that were labelled a characterisation of this ambiguity now cite the ruling; no behaviour change.

**2. AR-MIN-20 (item 21): keep today's reading.** A later-dated record with nothing left after the clip is listed with the records passed over (`overtime_skipped`, naming the earlier record) and pays 0; that listing is how HR sees it. `cross_date_overlap` marks only a pair whose clip leaves minutes to read (`overtime_clipped`). State: Implemented. AR-MIN-20 is reworded as the rule and AR-MIN-17 gains one sentence so that "the pair is flagged for HR" says which pair gets which listing. The two tests in `DayReadingOvertimeTest.php` that pinned the Undecided row now pin a Decided one; no behaviour change. A golden case is still not possible, since golden fields show neither list; the guide says so.

**3. AR-OT-16 (item 24): a record of no length cannot be recorded.** Manual entry (`ManualAttendanceRequest`, `different:check_in`) and corrections (`StoreCorrectionRequest`) already refuse it. The one remaining way in was the CSV attendance import: `AttendanceImporter::commit()` read a check-out equal to the check-in as the same day, and the preview never compared them. Now `preview()` marks such a row invalid (`check_out_time must differ from check_in_time, a record of no length cannot be recorded`, a plain English literal like the other preview errors), and `commit()`, which takes its rows from the client and so must not trust the preview, skips it with a translated error (`attendance.import_row_no_length`, en, am and om). The engine (`OverlappingAttendance`, `TimesheetLedger`) is untouched: a record that already exists is read as before, and its grouping still depends on the ids (AR-OT-16 keeps that description). New `tests/Feature/Attendance/ImportNoLengthRecordTest.php` (3 tests, 14 assertions): the preview marks the row invalid, the commit creates no record and names the row, and a row with no check-out and a night row still import. Run before the change, the first two failed (`Failed asserting that 2 is identical to 1`); after it, all three pass.

**Found, not changed: the live paths can still make a record of no length.** A check-in and a check-out of the same person in the same clock minute are both cut to that minute (AR-CLOCK-06), so the record ends where it begins. Probed through `AttendanceEngine::record()` with the mobile, web and kiosk sources: check-in at 05:45:10 and check-out at 05:45:40 gave one record, check-in 05:45:00, check-out 05:45:00, with no refusal and no duplicate answer. The device, kiosk, QR, offline-sync and mobile controllers all go through the same engine call, so they share it. It is a double tap, rare and harmless to pay (zero minutes), but it falsifies "cannot be recorded wherever times are entered" for punches; the rule as written says entered, and a punch is not entered. It was ruled the same day as **AR-DAY-16, Decided, not built**: a check-out in the same cut minute as the open record's check-in is a double tap, answered as a duplicate, and the day stays open (as AR-DAY-02 already treats a second arrival tap). It changes the live punch path, so it is built as a change of its own. Until then such a record cannot share its check-in with another record (a second check-in within 5 minutes is a repeat, AR-DAY-03 and AR-DAY-08), so the grouping question of AR-OT-16 does not arise from it. *Built the same day, 2026-12-05: 25dh. The live paths no longer make a record of no length from a double tap.*

**Measured.** `./scripts/gates.sh accuracy`: 1183 passed, 24 skipped (1694 assertions, 707 seconds), `GC-SPLIT-026` and `GC-SPLIT-027` green through both the engine and the oracle; re-run of `RegisterConsistencyTest` after the last guide edit, 14 passed. `./scripts/gates.sh docs` passed. Pint and PHPStan clean on the touched files. `SplitShiftEngineTest`, `DayReadingOvertimeTest`, `ImportNoLengthRecordTest`, `AttendanceTenantTimezoneTest` and `AttendanceSourcesTest` together 97 passed (329 assertions); `LangParityTest` and `tests/Feature/Localization` 41 passed. The API contract was not regenerated: the importer's `@scramble-return` shape and the request rules are unchanged. The gates run were `./scripts/gates.sh accuracy`, `./scripts/gates.sh docs`, Pint and PHPStan on the touched files, `LangParityTest` and the Localization tests, and the narrow files above. The guide counts 226 cases (225 before).

### 25dh. AR-DAY-16 built: a check-out in the check-in's cut minute is a double tap (2026-12-05)

**What.** The rule decided in 25dg is built. A live check-out in the same cut minute (AR-CLOCK-06) as the check-in of the person's open record is answered as a duplicate, "already checked in", the answer AR-DAY-02 gives a second arrival tap, and the record stays open. Before, check-in 05:45:10 and check-out 05:45:40 closed the record 05:45 to 05:45, worked 0, and the real departure later opened a second record. Planned and reviewed on Opus, built on Sonnet (the model rule of 2026-11-12); the oracle side was written by an agent that opened nothing under `api/app/`.

**Where.** `AttendanceEngine::processCheckOut()`: right after the open record is found, a live punch (not `manual` or `csv`) whose cut time equals the record's check-in returns `wasDuplicate` with `alreadyIn()`, before the geofence refusal, the inspector, the risk score, `AttendanceRecorded` and the `attendance.checked_out` webhook, since nothing on the record changes. The test runs whatever `check_out` holds: a record that automatic check-out closed and that still waits for the person's own check-out is found there too (`includeAutoClosed`), and a same-minute tap synced late (offline queue, device backlog) used to overwrite the automatic 17:30 close with the check-in minute. Now it is a duplicate and the automatic close stays (found by the Opus review). `processAuto` is unchanged: an `auto` punch within 5 minutes of the check-in was already a duplicate (AR-DAY-06, AR-DAY-12).

**The retry key.** The phone's "unsent" offer retries an unanswered punch under the same idempotency key minutes later, dated by the server, so a retry of the double tap would land in a later minute and close the day. The double tap's key is kept on its punch-log entry (`punchLog()` takes an optional key, written only for this duplicate), and `decide()` looks it up for a `check_out` after the `checkout_idempotency_key` lookup: `findSameMinuteCheckOutByKey()` (`AttendanceEngine.php:528`) answers "already checked in" again, even after the day has since closed. The key is never put in `checkout_idempotency_key`, which would answer "already checked out" on an open day. The lookup reaches as far as the punch log does (the last 30 entries) and over the same window of days as `findByRejoinKey()` (AR-DAY-13, Undecided). A voided record that keeps the log after a merge can answer a retry; that is the first answer again, and deliberate.

**Tenant bypass, 205 to 206 across 80 files.** `findSameMinuteCheckOutByKey()` is one more `withoutGlobalScope('tenant')` in `AttendanceEngine` (7 sites now). It states `tenant_id` and `employee_id` from the punch's own `AttendanceInput` on the same chain, unconditionally (`tenantId` is a required int), as `findByRejoinKey()` beside it does, because a queued device punch resolves no tenant; it never takes the tenant from the row it fetches. `tenant-scope-bypasses.php`, root `CLAUDE.md` and `docs/CLAUDE.md` say 206/80; `TenantScopeBypassInventoryTest` passes.

**Answers.** The mobile and web check-out endpoints passed a hard-coded `punch: 'check_out'` beside an `already_checked_in` outcome; they now pass the engine's `punch`, which is `check_in` for the double tap and `check_out` for every check-out. The shared kiosk page (`src/src/app/kiosk/page.tsx`) used the person's own choice when they picked Check out, so a double tap said "Goodbye", showed the terminal's time and sent "Not me" for a check-out that did not exist; it now takes the server's `punch` whenever the answer is a duplicate. QR: `redeem()` reserved the code's `check_out` use before the engine ran, so a double tap spent it for 24 hours, the real check-out with the same code was refused `qr_already_used` and a retry was refused 422; `scan()` now gives the use back (and the organisation's use count) when the engine answers a check-out as the arrival again. Not changed: a QR retry of the double tap after the real check-out has used the code is still refused, as any second use is.

**Tests.** `tests/Feature/Attendance/SameMinuteCheckOutTest.php`, 12 tests: through the engine (duplicate, record open, key on the log, then 14:00 closes the same record; 05:46:00 closes at 05:46; a key retried at 05:47:40 by server time stays a duplicate and a new key then closes it; a directed biometric out; a manual entry is not a double tap; a late-synced tap after `attendance:auto-checkout` keeps the automatic close, no `auto_checkout_replaced`, no audit row), offline sync (`duplicate`), the mobile, web and kiosk endpoints (`was_duplicate`, `already_checked_in`, `punch`), and two guards that pass on the old code too (another person's key does not match; a check-out in the same minute as a return from a break closes the record). `AttendanceIntegrityTest` gains the QR case (with `qr_single_use_limit` 3, it fails with 422 when the release is removed). `src/src/test/kiosk-identity.test.tsx` gains the kiosk case (fails without the page fix). Golden cases `GC-DAY-030` (08:25:10 in, 08:25:40 out, 17:30:20 out: ok, duplicate, ok; one record 08:25 to 17:30), `GC-DAY-031` (08:00:50 in, 08:01:05 out: closes at 08:01) and `GC-DAY-032` (the double tap alone: open), hand values from the register; the oracle's `checkOut()` answers a check-out at the open record's check-in minute as a duplicate, written blind from the register text. Engine and oracle agreed on the first run. The `AR-DAY-16` exemption is deleted; the register row is Implemented, and AR-OT-16 now says a live same-minute pair cannot make a record of no length either. The guide counts 229 cases (226 before).

**Found, not changed.**
1. *A record stored before AR-CLOCK-06 with seconds.* The review asked for a test that cuts such a check-in before comparing. It cannot be written: `findOpenRecord()` takes only records with `check_in <= now`, and `now` is cut, so 05:45:10 is not open for a check-out at 05:45:50, which is refused "no open check-in", as it was before this change. No live punch can fall in the minute of a record made before 2026-12-01, so the engine compares the stored time as it is and the register says so.
2. *A merge moves the check-in (register question, for the owner).* AR-DAY-16 compares the record's check-in, which after a merge is the earliest tap: kiosk 08:25:10 and phone 08:27:30 merge to 08:25, and a phone double tap out at 08:27:50 still closes the record at 08:27, the harm the rule exists for. AR-DAY-02 judges arrival duplicates from every tap on the punch log. Whether AR-DAY-16 should do the same ("the minute of any check-in tap on the record") is not ruled; the build follows the register as written.
3. *The oracle applies AR-DAY-16 to every `out` punch*, while the register limits it to live punches. No case has a typed or imported `out` (manual entries use their own type), so it is latent.
4. *The punch log is returned whole* by `AttendanceRecordResource`, so the double tap's key is now in the API answer to those who may read the record; a device key carries the person's badge. No security effect, the lookup is per person.
5. *An `auto` duplicate logs no key*, so a server-time retry of it more than 5 minutes later is read as a check-out. Older than this change.
6. *One more read per keyed check-out*: the person's records over four days, beside `findByRejoinKey()`. The two key lookups could share one read.

**Three tests checked out in the check-in's minute.** CI on the second commit failed `MobileSelfieUploadTest` (a check-out selfie is kept) and `PhotoConsentTest` (a check-out selfie once consent is given): each checked out in the same minute as its check-in, now a double tap, so the check-out's selfie was discarded and `checkout_photo_path` stayed null. The suite was then run whole with the AR-DAY-16 branch instrumented to list every test that reaches it: apart from the tests of AR-DAY-16 itself, only `RefusedPunchSelfieTest` (a retried check-out keeps one photo) did, passing by accident on a duplicate. All three now check out two minutes later (`travel(2)->minutes()`), assertions unchanged; the rule was not weakened.

**Measured.** These counts are CI's, on `725bccba15` (PR #1057), all 14 checks green; the local gate runs on that commit were still going when this was written, and an earlier local run was cut short by a power cut, so no local count is copied here. Backend (Pint, PHPStan, Pest, SQLite): 8118 passed, 1 skipped, 3 incomplete, 1 risky (51498 assertions); the same on PCOV coverage. Backend on MySQL and on MySQL 8: 8097 passed, 22 skipped, 3 incomplete, 1 risky. Attendance accuracy: 1189 passed, 24 skipped (1700 assertions), the same as the local accuracy gate on the first commit (d9d2e63bae). Attendance punches racing (MySQL 8): 14 passed. Frontend, API contract, documentation integrity, static export and both Playwright jobs green. The instrumented local run of the whole default suite (on `75bf5b7002` with the first two test fixes, before `RefusedPunchSelfieTest` was moved) gave 8118 passed, 0 failed.

*Item 2 was ruled and built the same day: 25di.*

### 25di. AR-DAY-16 widened: a check-out in the minute of any arrival tap the open record carries (2026-12-05)

**The ruling.** 25dh item 2 asked whether AR-DAY-16 should compare a check-out only with the record's check-in, which after a merge is the earliest tap, or with every check-in tap the record carries. The development session ruled it the same day at the owner's instruction "decide for me", and no accountant has signed: a live check-out in the cut minute of any check-in tap the open record carries, merged taps included, is a double tap, answered "already checked in", and the record stays open. The review of the first build (below) showed that read literally this swallows a real departure, and the same session narrowed it the same day, on the same instruction: only **arrival** taps are compared, the record's check-in, a tap merged into it or repeated within 5 minutes of it (AR-DAY-03), and a check-in that reopened the day after a check-out (AR-BREAK-01). A check-in tap more than 5 minutes after the record's check-in, answered already checked in, is not an arrival: **a wrong-button IN at departure must not swallow the real OUT, because that would leave the day open and change pay.** The register row is rewritten (`docs/ATTENDANCE-RULES.md` AR-DAY-16), and says a terminal's break button is not a check-in tap.

**What changes for a person.** Kiosk 08:00:10 and phone 08:03:20 are one arrival from 08:00 (AR-DAY-03); a phone check-out at 08:03:50 used to close that record at 08:03 and now leaves it open, and 08:04:00 still closes it. The same holds for a same-method repeat within 5 minutes and for a return from a break: back at 13:00:10 and out at 13:00:45 leaves the record open. **The return from a break was outside the rule in 25dh and the register said so; it is inside now**, because the check-in that reopens the day is an arrival tap the record carries (`rejoinDay()` logs it with outcome `rejoined`). In at 08:00:10, IN by mistake at 17:00:05 (answered already checked in) and OUT at 17:00:30 closes the record at 17:00, as it did before this change. A terminal's break-in (`processBreak()`) is noted in the day's `breaks`, not in the punch log, so a break-in and a check-out in one minute close the record.

**Where.** `AttendanceEngine::processCheckOut()`: the live double-tap test is now `check_in` equal to the cut moment **or** `arrivalTappedInMinute($record, $now)`, which reads the record's punch log for `check_in` entries from any method and skips a far tap (outcome `duplicate`, more than 5 minutes from the record's check-in). AR-DAY-02's `tappedInMinute()` is as on main. No new query, so the tenant-bypass inventory stays at 206 across 80 files and the root `CLAUDE.md` count does not move. Every `check_in` entry the engine writes to a punch log was read: the arrival (`processCheckIn`, outcome the resolver's action), a repeat answered already in (`processCheckIn` and `processAuto`, outcome `duplicate`) and a return (`rejoinDay`, outcome `rejoined`); `SplitDayJoiner` keeps both records' logs when it joins a day. No entry is written for a refused tap.

**Figures.** Nothing stored moves: no migration, no data rewrite, and the change only decides how a future live check-out is answered. Every existing golden case and every existing test kept its value, except one test that stated the old carve-out (below).

**Golden cases, blind.** GC-DAY-033 to 038 (`tests/Accuracy/cases/day.php`) were written from the register alone, and the oracle's `checkOut()` (`tests/Accuracy/Oracle/Resolver.php`) was changed by the same author, who read no file under `api/app/`, to remember the check-in taps of a record and compare a check-out with each. Before the engine change the accuracy run failed four of them against the engine with the oracle agreeing with every hand value. After the narrowing, a fresh blind author replaced GC-DAY-038 from the revised register (it had stated the wider reading, a far tap at 09:00:10 swallowing a check-out at 09:00:40): in 08:00:10, IN 17:00:05, OUT 17:00:30, answered ok, duplicate, ok, one record 08:00 to 17:00; and stopped the oracle remembering a far tap. That case failed against the first build, with the oracle agreeing with its hand values, and passes against the narrowed one. No hand value was edited by hand.

**Tests.** `tests/Feature/Attendance/SameMinuteCheckOutTest.php`, 16 tests (12 before): a merged tap's minute (duplicate, open from 05:00, then 14:00 closes the one record), a minute after the merged tap (closes at 05:04), a same-method repeat, a wrong-button IN at departure (in 05:00:10, IN 14:00:05 answered already in, OUT 14:00:30 closes at 14:00; the first build had pinned the opposite, a far tap swallowing the check-out, and was rewritten), and a return from a break. The test that asserted a check-out in the same minute as a return from a break **closes** the record (out at 09:30) now asserts the duplicate, the record open with its breaks unchanged, and 14:00 closing it.

**Review.** An Opus review of the first build confirmed by reading the code that the literal reading swallows a real departure: a far IN by mistake is logged on the open record (`processCheckIn`, before any geofence check), and the OUT in its minute was answered already in, with the day left open and nothing shown on a device. That led to the narrowing above. It found no timezone defect (`punchLog` writes the raw moment with its offset; `Carbon::parse` reads back the same instant), no inconsistency in the QR, kiosk, phone, web and sync callers, and no stored figure that moves.

**Found, not changed.**
1. *A merge that keeps the newer record leaves the older record's taps behind.* `ConflictResolver::performMerge()` merges only the survivor's own metadata. When the new tap's record survives (higher confidence), the voided record's punch log stays with it, and the survivor holds its earliest cut `check_in` and the new tap's entry. With two taps nothing is lost, since the earlier tap is the survivor's check-in; with three or more and the survivor changing twice, a middle tap's minute is no longer compared, and a check-out in that minute would close the record. Only a check-out stamped earlier than the latest tap can land there, which takes a queued or late-synced punch. AR-DAY-02 reads the same log and has the same limit. The register states it; a fix belongs in the resolver, not here.
2. *The oracle cannot express a late-synced double tap on a record automatic check-out closed* (AR-AUTO-03), so no golden case covers it; the feature test from 25dh does.
3. The punch log keeps a record's last 30 entries; a tap older than that is not compared, as the register says.

**Measured.** Local runs, complete, on the narrowed engine over `e47f0f2613`: `SameMinuteCheckOutTest` 16 passed (93 assertions); `tests/Feature/Attendance`, `AttendanceIntegrityTest` and `tests/Unit` 1069 passed, 3 incomplete (8756 assertions); the accuracy suite (`phpunit.accuracy.xml`) 1201 passed, 24 skipped (1712 assertions), GC-DAY-033 to 038 among them; Pint and PHPStan clean on the engine. The first build measured the same counts (92 and 8755 assertions) before the narrowing. The full backend suite was not run locally; its counts are CI's on the PR, and none is copied here.

### 25dj. A record says when the person was at work, and where a split shift's segments fall (2026-12-06)

**What was built.** PR 1 of `docs/upgradeing-plan/split-shift-times-display-plan-2026-12-06.md`. `AttendanceRecord::presenceSpans()` (check-in to check-out less every recorded absence, each cut to the record's own span, an open record ending at a break `out` that has no `in` yet) and `segmentTimes()` (the recorded spans assigned to a split shift's two scheduled segments: first in, first out, second in, second out; null when the record is voided, its shift is not loaded, the shift is missing or not split, or there is no punch). `AttendanceRecordResource` returns them as `spans` and `segments`, after `check_out`; `AttendancePunchResource` inherits them. Register row AR-SPLIT-16 (Decided, a display rule), with an exemption in `tests/Accuracy/register-exemptions.php` that names the Pest test.

**Which responses gain the fields.** Every response built from `AttendanceRecordResource`: the list (`GET /attendance`), `my`, `team`, `show`, check-in and check-out, the mobile and QR punch responses, the signed-in kiosk punch, manual entry, conflicts, corrections, and the intelligence pages. All additive. **One thing is now readable that was not:** the times of a terminal's break buttons, which the punch log never carried, are readable through `spans` (the gaps between spans) by the people who could already read that record.

**What does not change.** Display only: no stored figure, no pay, no rule, no migration, no queue drain, no new query. `segmentTimes()` never lazy-loads the shift (`relationLoaded('shift')`), so `AttendanceIntelligence::missingPunches` (which loads the employee only) answers `segments: null` instead of throwing. The one engine-read line touched is `absencesIn()`, whose validity loop moved into `private static breakEntries()`; its output is unchanged (it still throws on an unreadable time, for its other callers) and the accuracy suite and the three split-day tests pin it. `returnFromGap()` and everything pay or status reads are untouched.

**Review findings fixed in this round.** (1) `presenceSpans()` was typed `unknown[]` in the contract: Scramble cannot follow `array_map` with a closure; it is now a `foreach` appending literal `in` and `out` arrays, and `generated.ts` shows `{ in: string | null; out: string | null; }[]`. (2) An inverted absence pair (`out` 13:30, then `in` 12:30) made overlapping spans; such a pair is now dropped in the display path. (3) An unreadable break time no longer 500s a page: the display path reads such a record as having no recorded absence and no waiting break out. (4) `segmentTimes()` now picks the return as `returnFromGap()` does, from the paired absences (earliest end of one that began before `split_in_time` and ended at or after `split_out_time`), and uses the check-in itself, not the first span's start; touching absences and an out-of-order backlog now give the second in the engine measures the late return from. (5) Documents: AR-SPLIT-16, plan sections 2a, 2b, 2c (E5, E7), 8 and 9 (decision 5).

**Tests.** `tests/Feature/Attendance/RecordSegmentTimesTest.php`, 69 tests: the plan's 22 worked examples E1 to E22 as a dataset (each through the engine, `SplitDayJoiner`, `attendance:auto-checkout` or an approved correction; only E22 by hand), the agreement property with `lateReturnMinutes()` in both directions over 14 days, a morning shift, boundaries (check-out at `split_in_time`, return at `split_out_time`), two corrections that move the check-in, a night split shift, a tenant outside Addis Ababa (the per-tenant zone cache is cleared from the test), an inverted pair, an unreadable break time on a list endpoint, a check-out not after the check-in, the owner's decision of 2026-12-06 on a waiting break out, the list endpoint with no numeric id, the check-in response, the intelligence page, a voided record, a deleted shift, and a query-count check. Hand-written metadata only where no engine path writes the shape (inverted, touching, out of order, unreadable).

**Found, not changed.**
1. *E5 and E7 in the plan's table said "four spans"; section 2a gives three.* The table now states the three spans.
2. *`returnFromGap()` counts a lone `in`* (a terminal `break_in` with no `break_out` before it, which `processBreak` does write) as a return; the display follows paired absences, so in 08:30, `break_in` 13:50, out 17:30 counts a late return of 20 and shows `08:30, ., ., 17:30`. Pinned by name as the plan section 8 engine finding; not fixed here.
3. *On an open record a waiting break `out` after the return shows as the second out while `check_out` is empty* (plan section 9 decision 5, decided by the owner 2026-12-06: keep, the same reading as example E10).

**Not run here.** `gates.sh mysql` (CI runs it), `e2e-attendance` (the journey `device-split-day.spec.ts` gained a read-back of `spans` and `segments === null`, unrun), the static export build.

**Measured.** Local, on the worktree of this change: `RecordSegmentTimesTest` 69 passed (144 assertions); with `SplitShiftEngineTest`, `JoinSplitDayTest` and `RejoinSplitDayTest` the three give 81 passed (407 assertions); `./scripts/gates.sh accuracy` 1201 passed, 24 skipped (1712 assertions), no hand value moved, `RegisterConsistencyTest` green; `./scripts/gates.sh backend`: Pest 8191 passed, 3 incomplete, 1 skipped, 1 risky (51677 assertions), collection check 633/633 classes, Pint clean after a format fix to the new test; `scripts/api-types-check.sh` in sync after `generate:api` (the diff against `origin/main` is `spans` and `segments` on the two attendance record schemas and nothing else).
