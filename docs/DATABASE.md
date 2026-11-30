# ETHR — Database Schema (v2.0)

> **2026-10-01: written for the VPS/Docker stack, which no longer exists in the repository**
> (production set removed in `3db9904`, 2026-09-26/27; the Docker development stack on
> 2026-09-30). The schema description stands — the migrations in `api/database/migrations/`
> are the authority where they differ. Two things an operator could act on wrongly:
>
> - **"MinIO path" columns** (`tenants.logo_path`, `payroll_entries.payslip_pdf_path`) hold a
>   path on the configured default disk — `local` in production (`api/config/filesystems.php:16`,
>   read by `FileStorageService.php:64`). There is no MinIO.
> - **Backing up or restoring this database** is `php artisan ethr:backup` / `ethr:restore`
>   (PDO, no `mysqldump`, no Docker) — [`deployment/BACKUP-RESTORE.md`](deployment/BACKUP-RESTORE.md)
>   from *The commands* onward. Restoring a dump with the audit-log triggers into a different
>   database user hits MariaDB error 1227; that document explains when.

## Conventions

- **Engine:** InnoDB (all tables)
- **Charset:** `utf8mb4_unicode_ci` (Amharic + emoji support)
- **Primary keys:** `BIGINT UNSIGNED AUTO_INCREMENT` (internal, never exposed via API)
- **Public IDs:** `CHAR(26) public_id` UNIQUE (ULID, API-facing)
- **Tenant scoping:** `BIGINT UNSIGNED tenant_id` FOREIGN KEY on all scoped tables
- **Timestamps:** `created_at`, `updated_at` (UTC, TIMESTAMP)
- **Soft deletes:** `deleted_at TIMESTAMP NULL` per CLAUDE.md policy
- **Currency:** `BIGINT` minor units (cents). Column suffix: `_cents`
- **Encrypted:** Marked 🔒 — stored as `TEXT` (AES-256 ciphertext)

---

## Platform (No Tenant Scope)

### tenants
| Column | Type | Notes |
|---|---|---|
| id | BIGINT PK | Internal only |
| public_id | CHAR(26) UNIQUE | ULID |
| name | VARCHAR(255) | |
| slug | VARCHAR(63) UNIQUE | Subdomain |
| type | VARCHAR(50) | government, bank, hospital, etc. |
| status | ENUM(trial, active, suspended, cancelled) | |
| trial_ends_at | TIMESTAMP NULL | |
| logo_path | VARCHAR(500) NULL | Path on the default disk (`local`; MinIO until 2026-09-30) |
| primary_color | CHAR(7) NULL | Hex |
| secondary_color | CHAR(7) NULL | Hex |
| settings | JSON NULL | Consolidated tenant settings |
| schema_version | INT UNSIGNED DEFAULT 1 | Migration tracking |
| created_at, updated_at, deleted_at | TIMESTAMP | |

**Indexes:** slug, status

### plans
| Column | Type | Notes |
|---|---|---|
| id | BIGINT PK | |
| public_id | CHAR(26) UNIQUE | |
| name | VARCHAR(100) | |
| slug | VARCHAR(100) UNIQUE | |
| description | TEXT NULL | |
| base_price_cents | BIGINT | |
| included_seats | INT UNSIGNED | |
| additional_seat_price_cents | BIGINT | |
| features | JSON | Max employees, devices, storage |
| is_active | BOOLEAN | |
| sort_order | INT UNSIGNED | |

### feature_flags
| Column | Type | Notes |
|---|---|---|
| id | BIGINT PK | |
| tenant_id | BIGINT NULL FK→tenants | NULL = global |
| key | VARCHAR(100) | |
| value | BOOLEAN | |

**Unique:** (tenant_id, key)

---

## Authentication & Authorization

### users
| Column | Type | Notes |
|---|---|---|
| id | BIGINT PK | |
| public_id | CHAR(26) UNIQUE | |
| tenant_id | BIGINT FK→tenants | |
| employee_id | BIGINT NULL FK→employees | At most one live login per employee (below) |
| employee_id_active | BIGINT NULL, VIRTUAL | `employee_id` while `deleted_at` is NULL, else NULL; hidden |
| email | VARCHAR(255) | |
| phone | VARCHAR(20) NULL | |
| password | VARCHAR(255) | bcrypt |
| mfa_enabled | BOOLEAN | |
| mfa_secret | TEXT NULL | 🔒 TOTP secret |
| is_active | BOOLEAN | |
| locale | VARCHAR(5) DEFAULT 'en' | |
| last_login_at | TIMESTAMP NULL | |
| lockout_until | TIMESTAMP NULL | |
| failed_login_count | INT UNSIGNED DEFAULT 0 | |
| email_verified_at | TIMESTAMP NULL | |

**Unique:** (tenant_id, email); `employee_id_active` (`users_live_employee_unique`, since
2026-11-09). A deleted account's link stays, and does not block the employee's next login.
See `BASELINE.md` §25h.

### permissions
| Column | Type | Notes |
|---|---|---|
| id | BIGINT PK | |
| name | VARCHAR(100) UNIQUE | e.g. employees.create |
| module | VARCHAR(50) | e.g. employees |
| action | VARCHAR(50) | e.g. create |
| description | VARCHAR(255) NULL | |

### roles
| Column | Type | Notes |
|---|---|---|
| id | BIGINT PK | |
| public_id | CHAR(26) UNIQUE | |
| tenant_id | BIGINT FK→tenants | |
| name | VARCHAR(100) | |
| slug | VARCHAR(100) | |
| is_system | BOOLEAN | System roles can't be deleted |

**Unique:** (tenant_id, slug)

### role_permissions
| Column | Type |
|---|---|
| role_id | BIGINT FK→roles |
| permission_id | BIGINT FK→permissions |

**PK:** (role_id, permission_id)

### user_roles
| Column | Type |
|---|---|
| user_id | BIGINT FK→users |
| role_id | BIGINT FK→roles |

**PK:** (user_id, role_id)

### otp_codes
| Column | Type | Notes |
|---|---|---|
| id | BIGINT PK | |
| user_id | BIGINT FK→users | |
| code_hash | VARCHAR(255) | Argon2id |
| type | ENUM(login, email_verify, password_reset) | |
| expires_at | TIMESTAMP | 5-min expiry |
| used_at | TIMESTAMP NULL | Single use |

### trusted_devices
| Column | Type | Notes |
|---|---|---|
| id | BIGINT PK | |
| user_id | BIGINT FK→users | |
| device_fingerprint | VARCHAR(255) | |
| device_name | VARCHAR(255) NULL | |
| expires_at | TIMESTAMP | 30-day expiry |

### login_histories
| Column | Type | Notes |
|---|---|---|
| id | BIGINT PK | |
| tenant_id | BIGINT FK | |
| user_id | BIGINT FK→users | |
| ip_address | VARCHAR(45) | |
| user_agent | VARCHAR(500) NULL | |
| status | ENUM(success, failed, locked, mfa_required) | |
| location | VARCHAR(255) NULL | Approximate |

### api_keys
| Column | Type | Notes |
|---|---|---|
| id | BIGINT PK | |
| public_id | CHAR(26) UNIQUE | |
| tenant_id | BIGINT FK | |
| name | VARCHAR(100) | |
| token_id | BIGINT FK→personal_access_tokens | |
| abilities | JSON | Scoped permissions |
| rate_limit | INT UNSIGNED DEFAULT 60 | req/min |
| expires_at | TIMESTAMP NULL | |
| last_used_at | TIMESTAMP NULL | |
| is_active | BOOLEAN | |

### api_key_logs
| Column | Type |
|---|---|
| id | BIGINT PK |
| api_key_id | BIGINT FK→api_keys |
| method | VARCHAR(10) |
| path | VARCHAR(500) |
| status_code | SMALLINT |
| response_time_ms | INT UNSIGNED |
| created_at | TIMESTAMP |

**Retention:** 30 days, then purged.

---

## Audit

### audit_log
| Column | Type | Notes |
|---|---|---|
| id | BIGINT PK | |
| tenant_id | BIGINT FK | |
| user_id | BIGINT NULL | |
| impersonated_by | BIGINT NULL | Super admin ID if impersonating |
| action | VARCHAR(100) | e.g. employee.created |
| entity_type | VARCHAR(100) NULL | Model class |
| entity_id | BIGINT NULL | |
| entity_public_id | CHAR(26) NULL | |
| before | JSON NULL | State before change |
| after | JSON NULL | State after change |
| metadata | JSON NULL | |
| ip_address | VARCHAR(45) NULL | |

**APPEND ONLY: no UPDATE or DELETE allowed.**

**Indexes:** (tenant_id, created_at), (tenant_id, entity_type, entity_id), (tenant_id, action)

---

## Billing

### subscriptions
| Column | Type | Notes |
|---|---|---|
| id | BIGINT PK | |
| public_id | CHAR(26) UNIQUE | |
| tenant_id | BIGINT UNIQUE FK | One per tenant |
| plan_id | BIGINT FK→plans | |
| status | ENUM(trial, active, past_due, suspended, cancelled) | |
| current_period_start | DATE | |
| current_period_end | DATE | |
| seat_count | INT UNSIGNED | |
| monthly_amount_cents | BIGINT | |

### invoices
| Column | Type | Notes |
|---|---|---|
| id | BIGINT PK | |
| public_id | CHAR(26) UNIQUE | |
| tenant_id | BIGINT FK | |
| subscription_id | BIGINT FK | |
| invoice_number | VARCHAR(50) | |
| status | ENUM(draft, sent, paid, overdue, cancelled) | |
| subtotal_cents | BIGINT | |
| total_cents | BIGINT | |
| due_date | DATE | |
| paid_at | TIMESTAMP NULL | |
| payment_reference | VARCHAR(255) NULL | |
| line_items | JSON | |
| pdf_path | VARCHAR(500) NULL | |

---

## Organization

### branches
| Column | Type | Notes |
|---|---|---|
| id | BIGINT PK | |
| public_id | CHAR(26) UNIQUE | |
| tenant_id | BIGINT FK | |
| name, name_am | VARCHAR(255) | |
| code | VARCHAR(20) UNIQUE(tenant) | |
| is_headquarters | BOOLEAN | One per tenant |
| region, city, subcity, woreda, kebele | VARCHAR(100) | Ethiopian address |
| phone, email | VARCHAR | |
| latitude | DECIMAL(10,7) NULL | Geofence |
| longitude | DECIMAL(10,7) NULL | Geofence |
| radius_meters | INT DEFAULT 200 | Geofence |
| is_active | BOOLEAN | |
| deleted_at | TIMESTAMP NULL | Soft delete |

### departments
| Column | Type | Notes |
|---|---|---|
| id | BIGINT PK | |
| public_id | CHAR(26) UNIQUE | |
| tenant_id | BIGINT FK | |
| parent_id | BIGINT NULL FK→departments | Hierarchy (max 5 levels) |
| branch_id | BIGINT NULL FK→branches | |
| head_employee_id | BIGINT NULL FK→employees | |
| name, name_am | VARCHAR(255) | |
| code | VARCHAR(20) UNIQUE(tenant) | |
| level | TINYINT DEFAULT 0 | Depth |
| sort_order | INT | |
| is_active, deleted_at | | Soft delete |

### teams
| Column | Type |
|---|---|
| id | BIGINT PK |
| public_id | CHAR(26) UNIQUE |
| tenant_id | BIGINT FK |
| department_id | BIGINT FK→departments |
| name, name_am | VARCHAR(255) |
| lead_employee_id | BIGINT NULL FK→employees |
| is_active, deleted_at | Soft delete |

### positions
| Column | Type | Notes |
|---|---|---|
| id | BIGINT PK | |
| public_id | CHAR(26) UNIQUE | |
| tenant_id | BIGINT FK | |
| name, name_am | VARCHAR(255) | |
| code | VARCHAR(20) UNIQUE(tenant) | |
| min_salary_cents | BIGINT NULL | |
| max_salary_cents | BIGINT NULL | |
| is_active, deleted_at | | Soft delete |

### grades
| Column | Type |
|---|---|
| id | BIGINT PK |
| public_id | CHAR(26) UNIQUE |
| tenant_id | BIGINT FK |
| name, name_am | VARCHAR(100) |
| level | INT UNIQUE(tenant) |
| is_active, deleted_at | Soft delete |

### cost_centers
| Column | Type |
|---|---|
| id | BIGINT PK |
| public_id | CHAR(26) UNIQUE |
| tenant_id | BIGINT FK |
| name, name_am | VARCHAR(255) |
| code | VARCHAR(20) UNIQUE(tenant) |
| is_active, deleted_at | Soft delete |

---

## Employees

### employees
| Column | Type | Notes |
|---|---|---|
| id | BIGINT PK | |
| public_id | CHAR(26) UNIQUE | |
| tenant_id | BIGINT FK | |
| user_id | BIGINT NULL FK→users | |
| first_name, last_name | VARCHAR(100) | |
| first_name_am, last_name_am | VARCHAR(100) NULL | Amharic |
| email, phone | VARCHAR | |
| date_of_birth | DATE NULL | |
| gender | ENUM(male, female) NULL | |
| nationality | VARCHAR(100) DEFAULT 'Ethiopian' | |
| marital_status | ENUM | |
| religion | VARCHAR(50) NULL | |
| photo_path | VARCHAR(500) NULL | |
| region, city, subcity, woreda, kebele | VARCHAR(100) | Ethiopian address |
| employee_code | VARCHAR(20) UNIQUE(tenant) | |
| status | ENUM(draft, probation, active, suspended, transferred, departed) | |
| hire_date | DATE | |
| probation_end_date, confirmation_date, termination_date | DATE NULL | |
| departure_reason | ENUM NULL | |
| department_id, branch_id, position_id, grade_id, team_id, cost_center_id | BIGINT NULL FK | |
| supervisor_id | BIGINT NULL FK→employees | Self-ref |
| basic_salary_cents | BIGINT DEFAULT 0 | |
| bank_name, bank_branch | VARCHAR(100) NULL | |
| bank_account_number | TEXT NULL | 🔒 AES-256 |
| tin | TEXT NULL | 🔒 AES-256 |
| search_text | TEXT NULL | Concatenated searchable fields |
| created_via | VARCHAR(20) NULL | How the record came to exist: `manual`, `api`, `import`, `migration`, `device`, `recruitment`, `scim`, `sso`. Written by `EmployeeIntake`, the only code that creates an employee. NULL on records from before 2026-11-11 |
| deleted_at | TIMESTAMP NULL | Soft delete. `POST /employees/{employee}/restore` brings the record back |

**FULLTEXT INDEX:** (first_name, last_name, first_name_am, last_name_am, employee_code, email)

### employee_transitions
| Column | Type | Notes |
|---|---|---|
| employee_id | BIGINT FK | |
| from_status, to_status | VARCHAR(20) | |
| reason | TEXT | |
| effective_date | DATE | |
| metadata | JSON NULL | |
| transitioned_by | BIGINT FK→users | |

**IMMUTABLE: no UPDATE or DELETE.**

### employee_emergency_contacts, employee_education, employee_documents, profile_update_requests
Standard CRUD tables with tenant_id, employee_id FK. See full column details in ARCHITECTURE.md.

---

## Attendance

### shifts
| Column | Type | Notes |
|---|---|---|
| id | BIGINT PK | |
| tenant_id | BIGINT FK | |
| name, name_am | VARCHAR(100) | |
| start_time, end_time | TIME | |
| split_out_time, split_in_time | TIME NULL | Optional second work segment: where the first ends and the second begins. Both null is a plain shift; one alone reads as plain. See `docs/audit/SPLIT-SHIFT-PLAN-2026-11-30.md` |
| break_minutes | INT DEFAULT 60 | |
| grace_minutes | SMALLINT UNSIGNED DEFAULT 15 | Minutes after the start before a check-in is late. *(Corrected 2026-11-28: this row said `grace_period_minutes`, which is the retired column on `attendance_settings`.)* |
| early_departure_minutes | SMALLINT UNSIGNED DEFAULT 15 | Minutes before the end that a check-out may come without counting as an early leave |
| crosses_midnight | BOOLEAN | Derived on save: `end_time <= start_time` |
| is_active | BOOLEAN DEFAULT TRUE | **Factories must set TRUE** |
| is_default | BOOLEAN DEFAULT FALSE | Exactly one active default per tenant (enforced by `ShiftController`) |
| working_days | VARCHAR(20) DEFAULT '1,2,3,4,5' | ISO days, 1=Mon … 7=Sun |
| deleted_at | TIMESTAMP NULL | Soft delete |

### shift_assignments
Polymorphic: assigns shift to Employee, Department, or Branch with date range.

### shift_rotations
A repeating cycle of shifts and rest days. `is_default` makes a rotation the
organisation's default schedule (the `six_day_week` profile's), counted from
`anchor_date`, a Monday.

### branch_attendance_overrides
One row per branch (`branch_id` unique): `overrides` JSON holding only the keys
in `AttendancePolicy::OVERRIDABLE`. Resolution is organisation, then branch,
then `employees.attendance_mode` (`office`, `field`, `remote`).

### attendance_sites, attendance_site_assignments
Extra places to punch at: name, `latitude`, `longitude`, `radius_meters`,
optional `branch_id`, `is_active`, soft delete. Assignments are polymorphic to
an employee or a department.

### attendance_visits
Field visits: `employee_id`, optional `attendance_site_id`, position and
accuracy, `occurred_at`, note, `photo_path` (retention as selfies),
`idempotency_key` unique per tenant, `metadata`. Never affects worked hours.

### attendance_devices, attendance_device_challenges
The phone each employee punches with: a passkey's `credential_id` (and its
SHA-256 `credential_id_hash`, unique with `rp_id`), its PEM `public_key`,
`sign_count`, backup flags, the install and device-cookie hashes it was
registered from, and `status` (active, pending, revoked or rejected). At most
one active device per employee. Challenges are single use, three minutes, only
their hash kept, purged daily. Settings: `device_binding` (off, flag or
enforce, branch-overridable), `attendance_rp_id`, `office_networks`;
`employees.attendance_device_exempt_until`.

### push_subscriptions
Web push endpoints per user: `endpoint` and its `endpoint_hash` (unique),
the browser's public key and auth secret, `last_used_at`. Removed when the
push service reports the endpoint gone.

### attendance_records
| Column | Type | Notes |
|---|---|---|
| id | BIGINT PK | |
| public_id | CHAR(26) UNIQUE | |
| tenant_id, employee_id | BIGINT FK | |
| date | DATE | |
| check_in, check_out | TIMESTAMP NULL | UTC |
| worked_minutes, overtime_minutes | INT UNSIGNED | |
| status | pending, present, late, absent, early_leave, on_leave, holiday, voided | The values of `App\Enums\AttendanceStatus`. *(Corrected 2026-11-28: this listed `early_departure`, `half_day` and `leave`, which the enum does not have, and left out `voided`. The column type was not re-read.)* |
| source | biometric, mobile, web, manual, csv, kiosk, qr, offline_mobile | The values of `App\Enums\AttendanceSource`. *(Corrected 2026-11-28: this listed `api` and `offline`.)* |
| confidence_score | TINYINT 0-100 | |
| shift_id, device_id | BIGINT NULL FK | |
| gps_latitude, gps_longitude | DECIMAL(10,7) NULL | |
| geofence_matched | BOOLEAN NULL | |
| selfie_path | VARCHAR(500) NULL | EXIF stripped |
| idempotency_key | VARCHAR(255) UNIQUE NULL | |
| offline_token | VARCHAR(500) NULL | HMAC |
| risk_score | TINYINT 0-100 NULL | `AttendanceRiskScorer` |
| risk_reasons | JSON NULL | Reason → points |
| device_hash | CHAR(32) NULL | Keyed hash of the per-install id; the id itself is never stored |

**NEVER DELETE attendance records.**

**Indexes:** (tenant_id, employee_id, date), (tenant_id, date), idempotency_key, (tenant_id, device_hash, created_at)

### attendance_corrections
Single-step approval: `status` is pending, approved or rejected. Holds the reason, `proposed_check_in` and `proposed_check_out`, and the decision in `approval_chain` JSON. The record keeps its original punch times.

### attendance_conflicts
Formal conflict resolution tracking: record_a_id, record_b_id, conflict_type, resolution status.

### attendance_settings
One row per tenant. `enabled_methods` JSON; geofence, selfie, kiosk PIN, QR and
GPS-accuracy rules; offline sync; reminders and automatic check-out;
`photo_retention_days`; `confidence_threshold`; overtime rules;
`risk_review_threshold` (default 40), `adaptive_selfie` and `liveness_check`;
`presence_checks_per_shift` (0 to 3, default 0, 0 is off, branch-overridable).
`grace_period_minutes` is kept but no longer rates a punch: grace lives on the
shift. A branch may override the keys in `AttendancePolicy::OVERRIDABLE`.

### attendance_presence_checks
One row per presence check actually pushed (`PresenceChecks`): `employee_id`,
`attendance_record_id`, `slot` (unique with the record), `sent_at`,
`expires_at` (15 minutes later), `answered_at`, `status` (sent, confirmed,
outside, unverified or missed), the answer's `latitude`, `longitude`,
`accuracy` and `distance_meters`, `device_verdict` and `idempotency_key`. The
times of the checks are derived from the record and never stored; a record's
`metadata` is rewritten whole by punches and would lose an answer that raced
one, which is why this is a table. Rows older than 90 days are deleted daily.
Indexes (tenant_id, status, expires_at) and (tenant_id, employee_id, sent_at).

### attendance_integrity_flags
Findings on a record (rule-based checks, `high_risk` from the risk score, and
the nightly pattern scan, which includes `presence_pattern`) with a review status.
`punch` is `check_in`, `check_out`, `day`, `presence` or `pattern`; rejecting a
flag voids the record only for the first three. Index (tenant_id, employee_id, created_at).

### devices
Biometric device management: type (hikvision/zkteco/suprema), connection details (IP, port, credentials 🔒), status (online/offline/error), last sync. Soft delete.

### device_sync_logs
Sync history per device: type (pull/push/webhook), records received/processed/failed, timing.

### kiosk_sessions
Token-authenticated kiosk sessions: branch, token_hash, PIN required flag, expiry.

---

## Leave

### leave_types
| Column | Type | Notes |
|---|---|---|
| id | BIGINT PK | |
| tenant_id | BIGINT FK | |
| name, name_am | VARCHAR(100) | |
| code | VARCHAR(20) UNIQUE(tenant) | |
| days_entitled | DECIMAL(5,1) | Supports half days |
| accrual_method | ENUM(none, monthly, quarterly, annual) | |
| max_carry_forward | DECIMAL(5,1) | |
| max_consecutive_days | INT NULL | |
| min_notice_days | INT DEFAULT 0 | |
| gender_restriction | ENUM(male, female) NULL | Maternity/paternity |
| requires_attachment | BOOLEAN | |
| is_paid | BOOLEAN | |
| color | CHAR(7) NULL | Calendar display |
| deleted_at | | Soft delete |

### leave_balances
Per employee per type per fiscal year: entitled, carried, used, pending, adjusted days. All DECIMAL(5,1) for half-day precision.

**Unique:** (tenant_id, employee_id, leave_type_id, fiscal_year)

### leave_requests
Leave request with approval chain: dates, calculated days, status (pending/approved/rejected/cancelled), approval chain JSON, idempotency key.

### holidays
| Column | Type | Notes |
|---|---|---|
| tenant_id | BIGINT FK | |
| name, name_am | VARCHAR(255) | |
| date | DATE | |
| type | ENUM(national, religious, regional, custom) | |
| is_recurring | BOOLEAN | Same date every year |
| branch_scope | JSON NULL | NULL = all branches |
| deleted_at | | Soft delete |

---

## Payroll

### tax_brackets
Configurable Ethiopian income tax: min_amount_cents, max_amount_cents (NULL=no limit), rate_percentage, deduction_cents.

### payroll_rules
Category-based rules: pension, overtime, allowance, deduction. Formula stored as JSON.

### employee_loans
Loan tracking: amount, monthly deduction, total paid, remaining balance, status (active/paused/completed).

### employee_cost_sharing
Ethiopian higher-education cost sharing — a graduate's obligation to repay a
share of their public-university education, withheld from payroll by the employer.

| Column | Type | Notes |
|---|---|---|
| id | BIGINT PK | |
| public_id | CHAR(26) UNIQUE | ULID |
| tenant_id | BIGINT FK | |
| employee_id | BIGINT FK | |
| total_obligation_cents | BIGINT | Integer cents |
| outstanding_cents | BIGINT | Integer cents; drawn down by payroll |
| deduction_rate_percent | DECIMAL(5,2) | **Per-row and required — no default** |
| status | ENUM(active, suspended, completed, cancelled) | `CostSharingStatus` |
| started_on | DATE | |
| completed_at | TIMESTAMP NULL | Set when the balance reaches zero |
| notes | TEXT NULL | |

Singular table name: "cost sharing" is a mass noun, so the model sets `$table`
explicitly rather than accepting Laravel's `employee_cost_sharings`.

The rate is stored per obligation rather than as a constant because it comes from
the graduate's individual agreement, and the governing proclamation has been
amended more than once — a rate change is data, not a deploy, the same reasoning
that makes `tax_brackets` a table.

Payroll deducts `rate% × prorated gross`, clamped to `outstanding_cents`, so a
part-month withholds proportionally and the final instalment cannot over-withhold.
At most **one ACTIVE row per employee** (enforced in the controller — a unique
index cannot express "at most one *active*", and completed obligations must be
able to coexist with a new one). The balance is never settable through the API:
correcting it is cancel-and-recreate, leaving both rows in the audit trail.

**Never hard-delete** — approved payroll runs reference these rows, so ending an
obligation is a status change (`cancelled`), not a DELETE.

### payroll_runs
| Column | Type | Notes |
|---|---|---|
| id | BIGINT PK | |
| public_id | CHAR(26) UNIQUE | |
| tenant_id | BIGINT FK | |
| period_start, period_end | DATE | |
| period_key | VARCHAR(50) UNIQUE | tenant:YYYY:MM — idempotency |
| status | ENUM(processing, draft, approved, voided) | |
| employee_count | INT | |
| total_gross_cents, total_tax_cents, total_pension_employee_cents, total_pension_employer_cents, total_deductions_cents, total_net_cents | BIGINT | All integer cents |
| processed_by, approved_by, voided_by | BIGINT FK→users | |
| voided_run_id | BIGINT NULL FK→payroll_runs | Links reprocessed to voided |
| void_reason | TEXT NULL | |

**NEVER DELETE payroll runs.**

### payroll_entries
| Column | Type | Notes |
|---|---|---|
| id | BIGINT PK | |
| payroll_run_id | BIGINT FK | |
| employee_id | BIGINT FK | |
| basic_salary_cents, overtime_cents, allowances_cents, gross_salary_cents | BIGINT | Earnings |
| income_tax_cents, pension_employee_cents, pension_employer_cents, loan_deduction_cents, other_deductions_cents, total_deductions_cents | BIGINT | Deductions |
| net_salary_cents | BIGINT | Net |
| **calculation_log** | **JSON NOT NULL** | **MANDATORY audit trail — immutable after approval** |
| payslip_pdf_path | VARCHAR(500) NULL | Path on the default disk (`local`; MinIO until 2026-09-30) |
| worked_days, leave_days | INT / DECIMAL | |
| ot_normal_minutes, ot_night_minutes, ot_holiday_minutes, ot_holiday_night_minutes | INT | |

**NEVER DELETE payroll entries.**

**Unique:** (payroll_run_id, employee_id)

---

## Notifications & Communication

### notifications
Laravel default notification table: type, notifiable, data JSON, read_at.

### notification_preferences
Per user per notification type: channel toggles (in_app always on, email, sms).

### announcements
Tenant-scoped: title/body (EN+AM), priority (normal/important/urgent), target (all/department/branch/role), status (draft/published/scheduled).

### approval_delegations
Delegation of approval authority: delegator → delegate with date range and module scope.

---

## Integration

### webhooks
URL, HMAC secret, subscribed events JSON, failure tracking, auto-disable at max_failures.

### webhook_deliveries
Delivery log: event, payload, response status/body/time, attempt number. Retained 30 days.

### organization_templates
8 industry templates: config JSON with departments, positions, shifts, leave types, payroll defaults.

### saved_reports, scheduled_reports
Report builder: saved config, scheduling (daily/weekly/monthly), recipients, format.

### accounting_mappings
Chart of accounts: category → account code/name per tenant.

### ~~failed_syncs~~ — specified, never built
Was documented here as "recovery table: source, payload JSON, error, attempt
count, resolved flag". **No such table or migration exists** (audit F-5,
2026-08-23), and nothing needs one: offline attendance sync is synchronous
(`OfflineSyncController` returns per-record `created`/`duplicate`/`error`), and
queued-job failures land in Laravel's own `failed_jobs` table, surfaced by
`SystemHealthService` in the Super Admin console. Kept as a struck-through entry
rather than deleted so the next reader who finds the name in `ARCHITECTURE.md`
or an older audit learns it was dropped, instead of assuming it went missing.

---

## Table Count

| Category | Count |
|---|---|
| Platform | 3 |
| Auth & Security | 11 |
| Audit | 1 |
| Billing | 2 |
| Organization | 6 |
| Employees | 6 |
| Attendance | 9 |
| Leave | 4 |
| Payroll | 5 |
| Notifications | 4 |
| Integration | 7 |
| **Total** | **58** |

---

## Onboarding v2 tables

Added for AI-assisted onboarding & workforce migration (see
[ONBOARDING_V2.md](ONBOARDING_V2.md)). All tenant-scoped (`BelongsToTenant`).

| table | purpose | retention |
|---|---|---|
| `employee_external_identities` | maps an external identifier (device user id, card, …) to one master employee; unique on `(tenant_id, source_type, source_ref, identifier_type, identifier_value)` | persistent |
| `migration_batches` | one workforce-discovery run | hard delete 30 days after its last activity |
| `migration_staging_rows` | one staged person with resolver verdict + chosen action; `raw` and `changes` encrypted | hard delete with its batch (cascade) |

`organization_templates.template_data` extended with `grades` and `settings`
(payroll defaults, attendance method, employee-number format).

Staging tables are pruned by `CleanupExpiredDataJob` (daily), consistent with the
"Import staging data — hard delete 30 days after its last activity" soft-delete
policy (seven days from staging until 2026-11-10; see `MIGRATION.md`).
