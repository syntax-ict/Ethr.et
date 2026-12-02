# ETHR Documentation

Index for 48 top-level documents plus `phases/`, `audit/`, `migration/`, `deployment/`, `operations/`, `legal/` and `archive/`. **`operations/` has its own section below, and its own index at [`operations/README.md`](operations/README.md).** *(It said 39 until 2026-10-01, when five superseded migration documents moved to [`archive/migration/`](archive/migration/README.md).)* There was no index before Phase 1, and `README.md` mapped eight of them.

**Start here:** root [`CLAUDE.md`](../CLAUDE.md) for the environment traps · [`CLAUDE.md`](CLAUDE.md) for the conventions · [`audit/BASELINE.md`](audit/BASELINE.md) for what is measured versus merely documented.

---

## Read this first

Several documents in this tree describe things that are not true of the code. That is not carelessness so much as drift — the project moved faster than its prose. The two places to check before trusting any claim:

| | |
|---|---|
| [`audit/BASELINE.md`](audit/BASELINE.md) | The measured state, every claim tagged `[verified]` / `NOT VERIFIED` / `NOT MEASURED`. §12b lists the known documentation contradictions. |
| [`audit/CODE-VS-DOCUMENTATION.md`](audit/CODE-VS-DOCUMENTATION.md) | **Where prose and code disagree, and which way.** Each row cites the executable evidence; closed rows say what was corrected. |
| [`deployment/LOCAL-PRODUCTION-SETUP.md`](deployment/LOCAL-PRODUCTION-SETUP.md) | **Run ETHR locally in its production shape — three commands.** Real Apache + MariaDB, the rendered `.htaccess`, the assembled document root. Runs clean; closes no host gate, and says so. |
| [`deployment/CUTOVER-CHECKLIST.md`](deployment/CUTOVER-CHECKLIST.md) | **Can ETHR go live? The single register that decides.** `CUTOVER READY = NO` as of 2026-09-27. Five explicit states per gate, and it states in terms that a green CI run moves none of them. |
| [`deployment/GATE-0-RESULT.md`](deployment/GATE-0-RESULT.md) | Every hosting capability, graded panel-read vs probe-measured. **No longer all `NOT VERIFIED`** — see the row below. **Read the *Gate status reconciliation* section at the end for current status**; the tables above it are dated and were deliberately left unmodified. |
| [`audit/BRONZE-BLOCKER-RESOLUTION.md`](audit/BRONZE-BLOCKER-RESOLUTION.md) | **Phase 1, 2026-09-25 — the first evidence taken against the real host.** Five capabilities moved to `VERIFIED`; eight discrepancies against existing documents recorded without rewriting them. |
| [`audit/QA-CONSOLE-PRODUCTION-2026-10-11.md`](audit/QA-CONSOLE-PRODUCTION-2026-10-11.md) | **Live QA of the platform console on production**, release `v2026.10.11.3`. 23 findings (six S2), plus write tests on QA Audit, what passed, and what could not be covered. |
| [`audit/QA-ATTENDANCE-PRODUCTION-2026-10-12.md`](audit/QA-ATTENDANCE-PRODUCTION-2026-10-12.md) | **Live QA of the attendance engine and Devices on production** (QA Audit org). 11 findings — S1: lateness/early-leave classified on UTC, not Addis time; S2: offline sync rejects every record, mock simulator in production, self-approved corrections. |
| [`audit/QA-PRODUCTION-2026-10-15.md`](audit/QA-PRODUCTION-2026-10-15.md) | **Live QA on release v2026.10.15.5** (QA Audit org): payroll pipeline, statutory exports, ADMS and webhooks all live. **All findings resolved** — F1 (contract salary never reached payroll) and F2 (duplicate same-period runs) fixed in #273, released as v2026.10.15.8; F3 closed as a cold first hit after a deploy. |
| [`audit/QA-RELEASE-2026-10-13.md`](audit/QA-RELEASE-2026-10-13.md) | **Pre-release QA on the demo organisation** (local production rehearsal), with UI/UX/functionality ratings. 17 fixed (seven accepted-invalid inputs, demo data in UTC and in the future, template-like dashboard, mobile header), two open S4. |
| [`audit/QA-FRONTEND-2026-10-15.md`](audit/QA-FRONTEND-2026-10-15.md) | **Live frontend sweep of v2026.10.15.5**: rendered UI quality, language and console health. Main finding: attendance was mistranslated as hiring across 63 Amharic keys, fixed and pinned by a glossary test. |
| [`audit/WEB-INTERFACE-GUIDELINES-2026-11-18.md`](audit/WEB-INTERFACE-GUIDELINES-2026-11-18.md) | **Frontend audit against Vercel's Web Interface Guidelines, 2026-11-18**: 721 source files read against the 17-section ruleset, 46 deduplicated findings (8 S2, 23 S3, 15 S4), 12 confirmed in a browser on the local stack, a 12-PR fix plan. Report only; nothing fixed. |
| [`audit/frontend/FRONTEND-UPGRADE-PLAN-2026-11-28.md`](audit/frontend/FRONTEND-UPGRADE-PLAN-2026-11-28.md) | **Frontend-only upgrade plan, approved by the owner 2026-11-28.** Finishes and unifies the shipped design work rather than redesigning: a settings help-text standard (one line on what a switch does, details behind "How it works"), duplicates moved onto the shared components, the open guideline findings, navigation fixes, a faster public landing page, and ten quality strands. Three milestones; nothing built yet. |
| [`audit/frontend/S0-BASELINE-2026-11-28.md`](audit/frontend/S0-BASELINE-2026-11-28.md) | **The plan's starting line.** Frontend gate 4 of 5 green (1 Vitest timing flake); the CI UX audit at 285 passed, 18 failed, 2 flaky, down from 288/0, with 12 real failures on 3 screens; the ratchet starting counts; what is measured later and why. |
| [`audit/ATTENDANCE-SETTINGS-REVIEW-2026-11-28.md`](audit/ATTENDANCE-SETTINGS-REVIEW-2026-11-28.md) | **The Attendance rules settings page, reviewed and planned, 2026-11-28**: the live page on QA Audit read against its code. 12 findings (three S2: an audit entry with no earlier values, two admins overwriting each other, missed-punch claims that cannot be approved while Manual entry is off), nine design decisions, six PRs in order, and four decisions the owner owes. Not built. |
| [`audit/OVERTIME-WORKING-TIME-PLAN-2026-11-28.md`](audit/OVERTIME-WORKING-TIME-PLAN-2026-11-28.md) | **Overtime and working time: gaps and plan, 2026-11-28**: the owner's list of gaps that reach payroll, each checked against the code. Legal limits seen only at payroll, a request that ignores the week, no rule for workers under 18 (and the minimum age enforced on one path of three), free-text overtime reasons, every minute past a shift's end paid as overtime. Eight decisions, six PRs, four decisions owed. The young-worker articles were not read for it: its step 0 reads them. Not built. |
| [`production testing/README.md`](<production testing/README.md>) | **Production testing pack for a test engineer** (2026-10-24): test plan, UAT guide with sign-off, E2E specifications per module (1,392 case rows in files 03 to 09, counted on 2026-11-28, with expected messages and limits read from the code), non-functional checks, the release smoke checklist and known issues to verify. Writes only in the QA organisations. |
| [`ENGINEERING-ONBOARDING.md`](ENGINEERING-ONBOARDING.md) | **Start here as a new maintainer**: the map, how to run it, the rules that bite, how a change reaches production, what is and is not proven. |
| [`operations/CUSTODY.md`](operations/CUSTODY.md) | **Who holds which credential** — names and places, never values — with a quarterly two-holder review. |
| [`payroll/ACCOUNTANT-SIGN-OFF.md`](payroll/ACCOUNTANT-SIGN-OFF.md) | **Payroll sign-off pack** for an accountant: the tax and pension rules as coded, the order of operations, seven worked payslips the tests assert to the cent, the register/journal evidence, and the checklist to sign. Not yet signed. |
| [`payroll/STATUTORY-SCHEDULES.md`](payroll/STATUTORY-SCHEDULES.md) | The monthly **income tax** (MoR) and **pension** (POESSA/PSSSA) schedules each run exports: where the figures come from, the header settings, who sees TINs, and why the layout is still to be confirmed (owner action O3). |
| [`payroll/STATUTORY-RULES-RESEARCH.md`](payroll/STATUTORY-RULES-RESEARCH.md) | **Research behind the statutory rules** (2026-10-14): pension rates for POESSA and PSSSA from the 1268/2022 and 1267/2022 Gazette texts, tax brackets, and what could not be confirmed — each rule with its source, access date and confidence. |
| [`EMPLOYEE-LIFECYCLE.md`](EMPLOYEE-LIFECYCLE.md) | **The employee lifecycle from position to exit** (2026-10-27): capability matrix against the code, the recruitment-to-hire slice, the rules every lifecycle feature follows, and the ordered plan with acceptance criteria. |
| [`EMPLOYEE-INVITATIONS-PLAN.md`](EMPLOYEE-INVITATIONS-PLAN.md) | **Bringing device staff into ETHR and inviting them** (2026-10-28): queued and throttled invitations, an invitation channel for phone-only and no-contact staff, inviting after a device migration, and ADMS enrolled-user lists. Four PRs in order, with the owner decisions they need. Not built. |
| [`HELD-BADGE-UNDO-PLAN.md`](HELD-BADGE-UNDO-PLAN.md) | **Undoing a wrong held-badge assignment** (2026-11-27): an assignment becomes a record of its own, an undo voids the days it wrote, returns the punches to the card and restores the previous holder, and a paid day stays closed. Four PRs in order, with the owner decisions already made. Not built. |
| [`EMPLOYMENT-LAW-REGISTER.md`](EMPLOYMENT-LAW-REGISTER.md) | **Employment law register** (2026-10-27): Labour Proc. 1156/2019, Civil Servants Proc. 1353/2025 (read in Amharic, 2026-12-02), PDPP 1321/2024, pension and e-transaction law, each requirement classed verified / not fully verified / needs counsel. Not legal advice. |
| [`legal/LEGAL-REGISTRATION-REGISTER.md`](legal/LEGAL-REGISTRATION-REGISTER.md) | **`LEGALLY READY TO TRADE = NO`** (2026-11-25): every registration, filing and signature ETHR needs to trade lawfully — entity form, TIN and licence, IP assignments, trademark, ECA registration as controller and processor, DPO, copyright, tax, procurement — in dependency order, each with a state. The rest of [`legal/`](legal/README.md) is the drafts it points to: DPA, record of processing, DPIA, sub-processors, biometric policy, retention schedule, SLA, MSA. Not legal advice; none reviewed by counsel. |

Three standing caveats:

- **CI runs, and its history is the point.** *(Corrected 2026-09-25 — this said "CI is configured but has never run … nothing has been pushed".)* The Actions tab was read on 2026-09-16 and **every run had failed — 50 of them, since the first push**, for five structural reasons, none of them code. **Run #66 (`1cf9083`, 2026-09-16) is the first fully green run.** The root [`CLAUDE.md`](../CLAUDE.md) carries the five causes and the lesson: *read the Actions tab rather than reasoning about it.* The pre-push hook (`git config core.hooksPath .githooks`) runs `gates.sh quick` locally.
- **`phases/` is not maintained.** The checkboxes badly under-report what is built. Specifications, not progress trackers.
- **"Migration" means three different things here.** See the naming note at the bottom.

---

## Rules and conventions

| Document | What it is |
|---|---|
| [`CLAUDE.md`](CLAUDE.md) | **Authoritative.** 15 Non-Negotiable Conventions, design system, API and testing rules. The quality gates themselves are in root [`../CLAUDE.md`](../CLAUDE.md) |
| [`MODEL-ROUTING.md`](MODEL-ROUTING.md) | Policy for the AI agents working in this repo — **the model hard rule (owner decision 2026-11-12)**, model routing, slicing, the build lifecycle, reporting. Split out of `CLAUDE.md` 2026-10-01 |
| [`AGENTS.md`](AGENTS.md) | A pointer to the above. Was a fork; drifted 288 lines; retired in Phase 1 |
| [`../CONTRIBUTING.md`](../CONTRIBUTING.md) | How to run, test and commit — including the traps |
| [`API-CONTRACT.md`](API-CONTRACT.md) | How `src/src/api/generated.ts` is generated from the Laravel routes (Scramble → OpenAPI → openapi-typescript), the drift gate, and why a comment above an array key ends up in the public contract |

## Product and architecture

| Document | What it is |
|---|---|
| [`PRODUCT_VISION.md`](PRODUCT_VISION.md) · [`PRD.md`](PRD.md) | Why ETHR exists, and what it must do |
| [`ARCHITECTURE.md`](ARCHITECTURE.md) | System design and data flow (58 KB, the largest reference) |
| [`DATABASE.md`](DATABASE.md) | Schema |
| [`PERMISSIONS.md`](PERMISSIONS.md) | Roles, permissions, the RBAC model |
| [`FRONTEND.md`](FRONTEND.md) · [`DESIGN_SYSTEM.md`](DESIGN_SYSTEM.md) | Frontend structure, visual language, semantic tokens |
| [`LANDING_PAGE_PRODUCTION_PLAN.md`](LANDING_PAGE_PRODUCTION_PLAN.md) | The public site (`/`, features, pricing, FAQ, contact) — what is not production ready and the phased plan to fix it. Read from source, nothing measured |
| [`PLATFORM_MANAGED_CONTENT_PLAN.md`](PLATFORM_MANAGED_CONTENT_PLAN.md) | **Supersedes the content half of the above.** What the platform admin owns — plan prices and limits, contact details, logo, tagline — and how it moves out of hardcoded JSX into the database |
| [`LOCALIZATION.md`](LOCALIZATION.md) | i18n, Amharic, the Ethiopian calendar |

## Features

| Document | What it is |
|---|---|
| [`ONBOARDING_V2.md`](ONBOARDING_V2.md) | Tenant onboarding and the guided setup wizard |
| [`INDUSTRY_TEMPLATES.md`](INDUSTRY_TEMPLATES.md) | Per-sector organization templates |
| [`DEVICE_INTEGRATION.md`](DEVICE_INTEGRATION.md) | Biometric and attendance devices |
| [`ATTENDANCE-RULES.md`](ATTENDANCE-RULES.md) | The rule register: every rule the attendance engine applies to turn punches into a day, with an id, its source and whether it is decided. The accuracy tests are written against it |
| [`payroll/PAYROLL-RULES.md`](payroll/PAYROLL-RULES.md) | The payroll rule register: every rule the payroll engine applies, with an id, its source and whether it is decided. The payroll accuracy tests are written against it |
| [`LEAVE-RULES.md`](LEAVE-RULES.md) | The leave rule register: entitlement, accrual and day counting, with an id, its source and whether it is decided |
| [`production testing/13-PAYROLL-ACCURACY.md`](<production testing/13-PAYROLL-ACCURACY.md>) | How payroll accuracy is measured: the hand-valued cases, the independent oracle, how to run and add a case, what two blind runs found, and the table from rule id to case |
| [`production testing/14-LEAVE-CALENDAR-AND-RESTATED-FIGURES.md`](<production testing/14-LEAVE-CALENDAR-AND-RESTATED-FIGURES.md>) | The leave cases and what waits on a signature, the Ethiopian calendar cross-check, and the register consistency test |
| [`production testing/15-ACCURACY-SESSION.md`](<production testing/15-ACCURACY-SESSION.md>) | The one-day accuracy session runbook: how the calculation engines are checked against their rule registers, and what is recorded |
| [`audit/ACCURACY-REPORT-2026-11-28.md`](audit/ACCURACY-REPORT-2026-11-28.md) | Session 0, the baseline accuracy report: what was measured for each calculating engine on 2026-11-28, what was not, and the candidate findings read from code and not run |
| [`audit/MUTATION-RUN-2026-11-30.md`](audit/MUTATION-RUN-2026-11-30.md) | The first mutation run of the accuracy suite, 2026-11-30: scores per class group, timeouts shown beside them, survivors by method and mutator, a mechanical triage, and the `payroll-parts` first-pass failure and its re-run. Counts and locations only; no survivor is judged |
| [`audit/MUTATION-RUN-2026-11-30-survivors.md`](audit/MUTATION-RUN-2026-11-30-survivors.md) | Every one of its 1,131 surviving mutants: line, method, mutator, source line and id, in three buckets, one table per class |
| [`audit/MUTATION-ENGINE-TRIAGE-2026-11-30.md`](audit/MUTATION-ENGINE-TRIAGE-2026-11-30.md) | The triage of the 110 surviving mutants of `AttendanceEngine`, each classed (a case can catch it, needs another field, outside the case format, no effect, or waits on a rule), the scenarios proposed, the sixteen golden cases typed blind from the register that came of them, and the register gaps found |
| [`audit/ACCURACY-REPORT-2026-11-28-session-1.md`](audit/ACCURACY-REPORT-2026-11-28-session-1.md) | Session 1, the second accuracy report: robustness, idempotency and race tests, restated figures, two open engine defects, the exit criteria held against the sheet, and what was not run |
| [`audit/ACCURACY-RULINGS-PROPOSED-2026-11-30.md`](audit/ACCURACY-RULINGS-PROPOSED-2026-11-30.md) | ETHR's proposed ruling and reason for every rule waiting for a decision in the payroll, leave and attendance registers, sorted by who signs (owner, accountant, counsel or HR). Proposals, not rulings |
| [`audit/ACCURACY-RULINGS-DECIDED-2026-12-01.md`](audit/ACCURACY-RULINGS-DECIDED-2026-12-01.md) | The owner's rulings of 2026-12-01 on every open accuracy rule, made through the development session after independent review of each. Not signed by an accountant, counsel, HR or a native reader. Not yet built |
| [`ATTENDANCE-PIPELINE.md`](ATTENDANCE-PIPELINE.md) | One person, one day, several methods: entry point, duplicates, payroll hand-off |
| [`BRIDGE-DESIGN.md`](BRIDGE-DESIGN.md) | **ETHR Bridge design** (Wave 3 #10): outbound-only LAN agent carrying the device command queue and events for Hikvision/Suprema, with capture mode for O1. Design only — the build waits on the hardware test |
| [`field-test/O1-FIELD-TEST.md`](field-test/O1-FIELD-TEST.md) | **Field test O1**: real ZKTeco (ADMS) and Hikvision terminals against ETHR, step by step, with [`scripts/field-test/hikvision_capture.py`](../scripts/field-test/hikvision_capture.py) to record what a Hikvision answers, personal data removed |
| [`IDENTITY_RESOLUTION.md`](IDENTITY_RESOLUTION.md) | Matching people across sources |
| [`MIGRATION.md`](MIGRATION.md) | **Workforce** data migration — the product feature, not hosting |
| [`WEBHOOKS.md`](WEBHOOKS.md) | **For tenant developers.** The nine events actually sent, the payload, verifying `X-ETHR-Signature`, retries and auto-disable, and why the URL must be public |

## Status

| Document | What it is |
|---|---|
| [`ENTERPRISE_ROADMAP.md`](ENTERPRISE_ROADMAP.md) | **Live status** — done, partial, missing, grounded in code (97 KB). Cites several audit documents that no longer exist; see the note below |
| [`FEATURE-CONTROL-CENTER-DESIGN.md`](FEATURE-CONTROL-CENTER-DESIGN.md) | **Owner decided 2026-10-28, not built:** a console page where the platform admin enables, hides, restricts or disables a feature, or grants and revokes one per organisation, without a deploy. One resolver over the plan gate; the unused `feature_flags` table replaced |
| [`APPROVAL-ENGINE-DESIGN.md`](APPROVAL-ENGINE-DESIGN.md) | **Proposal awaiting owner decisions:** configurable approval chains, delegation, escalation and return for correction, delivered in phases that change nothing until an organisation configures a chain |
| [`external/ERCA_INCOME_TAX_QUERY.md`](external/ERCA_INCOME_TAX_QUERY.md) | **Drafted, unsent.** Asks the **Ministry of Revenues** (not "ERCA" — that body is gone) to confirm the Proclamation 1395/2025 employment-income ladder band by band, because `DEPLOYMENT.md` records it was taken from legal-firm summaries rather than the Negarit Gazeta, and to say how an over-withholding must be corrected. Also records that **both** "open items" in roadmap 4.3 are stale |
| [`B1-B5_GATE_REPORT.md`](B1-B5_GATE_REPORT.md) | External probing of the hosting target — DNS, ports, TLS |
| [`phases/`](phases/) | `PHASE_00`–`PHASE_09` design records. **Checkboxes not maintained** |

## Legal

| Document | What it is |
|---|---|
| [`legal/README.md`](legal/README.md) | **The legal pack**: index, and the rules every document in it follows (describe the code, tag each legal point by confidence, never invent an owner's fact, no names, no machine translation) |
| [`legal/LEGAL-REGISTRATION-REGISTER.md`](legal/LEGAL-REGISTRATION-REGISTER.md) | The register that decides whether ETHR is registered, protected and contracted. Separate from the cutover register, and passing one does not pass the other |
| [`legal/DATA-PROCESSING-AGREEMENT.md`](legal/DATA-PROCESSING-AGREEMENT.md) · [`legal/RECORD-OF-PROCESSING.md`](legal/RECORD-OF-PROCESSING.md) · [`legal/DPIA-ATTENDANCE-MONITORING.md`](legal/DPIA-ATTENDANCE-MONITORING.md) | Proclamation 1321/2024 drafts: the Art. 16(3) contract, the Art. 46 record, the Art. 47 assessment |
| [`EMPLOYMENT-LAW-REGISTER.md`](EMPLOYMENT-LAW-REGISTER.md) | What the employment and data-protection laws require of the product's features |

## Security

| Document | What it is |
|---|---|
| [`../SECURITY.md`](../SECURITY.md) | **Vulnerability reporting policy** — how to report, and what we treat as serious |
| [`SECURITY.md`](SECURITY.md) | Internal security *posture* — controls, OWASP mapping |
| [`security-audit.md`](security-audit.md) | Audit evidence, dated 2026-07-30 |
| [`AUDIT_LOG_INTEGRITY_DECISION.md`](AUDIT_LOG_INTEGRITY_DECISION.md) | Why `audit_log` is append-only at the database level, and the cost of that |

## Deployment and hosting

The target is Ethio Telecom Linux shared hosting under **Plesk** (owner decision 2026-08-29, "NO VPS").

| Document | What it is |
|---|---|
| [`deployment/PLESK-GO-LIVE.md`](deployment/PLESK-GO-LIVE.md) | **Start here to deploy.** The GitHub → Plesk Git route: GitHub settings, the panel prerequisites, the Plesk Git fields, the first two deploys, then verification |
| [`deployment/PLESK-HOSTING-GUIDE.md`](deployment/PLESK-HOSTING-GUIDE.md) | **The field-by-field panel reference.** The owner's end-to-end guide: what to configure, in what order, and the one step that has no route |
| [`deployment/VPS-DECOMMISSION.md`](deployment/VPS-DECOMMISSION.md) | When the VPS assets come out, and the five that must **not** — two are load-bearing for the Plesk target |
| [`deployment/GATE-0-RESULT.md`](deployment/GATE-0-RESULT.md) | Hosting verification — the authoritative capability register. *(Corrected 2026-09-25: this said "all rows `NOT VERIFIED`". Phase 1 verified five and re-graded PHP from panel-read to measured; the register itself is unmodified, with the new readings in [`audit/BRONZE-BLOCKER-RESOLUTION.md`](audit/BRONZE-BLOCKER-RESOLUTION.md).)* |
| [`deployment/PLESK-SETUP.md`](deployment/PLESK-SETUP.md) | **What the repository handles vs what you click in Plesk.** Extensions, env file, database, Git path |
| [`deployment/SHARED-HOSTING-CONTRACT.md`](deployment/SHARED-HOSTING-CONTRACT.md) | **The deployment contract.** PRIMARY: Plesk UI, Git deployment, Laravel integration, Scheduled Tasks, database. OPTIONAL: SSH. NEVER REQUIRED: Docker, systemd, Supervisor, root, VPS-only services. Records which PRIMARY elements are observed on the account and which are not |
| [`deployment/ETHIO-TELECOM-SUPPORT-REQUEST.md`](deployment/ETHIO-TELECOM-SUPPORT-REQUEST.md) | **Ready to send.** One ticket, **four** asks, ranked by criticality 2026-09-22 — cron, what the higher plans provide, `TRIGGER`, then SSH. Ask 1 is the only one that can move G0-D; ask 2 may resolve G0-A, G0-D and G0-G at once; ask 3 unblocks G0-F; ask 4 is a convenience the deployment contract forbids depending on |
| [`external/ETHIO_TELECOM_SMS_REQUEST.md`](external/ETHIO_TELECOM_SMS_REQUEST.md) | **Drafted, unsent — a DIFFERENT Ethio Telecom desk from the row above.** Applies to the SMS/VAS (A2P) business unit for bulk-SMS service, sender ID `ETHR` and API credentials. Deliberately separate from the hosting ticket: that one goes to hosting support, and folding an SMS ask into it would route it to people who cannot answer and dilute the cron ask. Unblocks roadmap 7.2 |
| [`deployment/shared-hosting/`](deployment/shared-hosting/) | The deployment package: runbook, env reference, `.htaccess`, cron caller, checklists. **Its `.htaccess` mechanisms were verified working on the host 2026-09-25** — `mod_rewrite`, `mod_headers`, `<FilesMatch>` deny, `Authorization` passthrough, and `.htaccess` reaching static assets. Two baits remain unfetched because the **canary deployed on the host is the 2026-09-18 revision**, predating the two added in `1edaad4` |
| [`HOSTING_VERIFICATION_CHECKLIST.md`](HOSTING_VERIFICATION_CHECKLIST.md) | **Partially superseded (its own banner, 2026-09-17) — current readings are in [`deployment/GATE-0-RESULT.md`](deployment/GATE-0-RESULT.md) and the go/no-go in [`deployment/CUTOVER-CHECKLIST.md`](deployment/CUTOVER-CHECKLIST.md).** ~60 capability rows. **Most are `NOT VERIFIED`, and the reason is sharper than "nobody looked": nobody has run the probe.** *(Corrected 2026-09-23: this said the probe "has no route to run" because SSH is Forbidden and G0-D is FAIL. It has a web-execution mode — 403 by default, unlocked by `ETHR_PROBE_WEB_TOKEN` in the uploaded copy — so the route exists and the containment question in `MIGRATION_STATE.md` NEXT ACTION item 2 is what gates using it.)* The rows a panel read can answer are answered (`W3`, `W6`, `N1`–`N3`) |
| [`ETHIO_TELECOM_SHARED_HOSTING_COMPATIBILITY.md`](ETHIO_TELECOM_SHARED_HOSTING_COMPATIBILITY.md) | Plan tiers and platform constraints. **Partially superseded (its own banner, 2026-09-17/18) — measured values are in [`deployment/GATE-0-RESULT.md`](deployment/GATE-0-RESULT.md)** |
| [`MIGRATION_STATE.md`](MIGRATION_STATE.md) | **Hosting** migration state — a dated log (200 KB). Stays here because scripts cite it by path; superseded in substance by the canonical set in [`archive/migration/README.md`](archive/migration/README.md) |
| [`DATABASE_MIGRATION_PLAN.md`](DATABASE_MIGRATION_PLAN.md) | Moving the **schema and data** to the target MySQL/MariaDB |
| [`DEPLOYMENT.md`](DEPLOYMENT.md) | **Historical — the VPS/Docker record.** Only *Draining the queue before an upgrade*, the tax schedule and the env-var reasoning are still authoritative; the live procedure is `deployment/shared-hosting/DEPLOYMENT.md` |
| ~~`VPS_DEPLOYMENT.md`~~ | **Removed 2026-09-26** with the rest of the VPS stack, at the owner's direction and before a verified cutover. There is no rollback path now; the way back is `git revert`. See [`deployment/VPS-DECOMMISSION.md`](deployment/VPS-DECOMMISSION.md) |
| [`deployment/CUTOVER-CHECKLIST.md`](deployment/CUTOVER-CHECKLIST.md) | **Can we go live? The one register that decides.** Every gate is `PASS` / `FAIL` / `HOST ACTION REQUIRED` / `OWNER DECISION` / `BLOCKED` |
| [`deployment/shared-hosting/rollback.md`](deployment/shared-hosting/rollback.md) | **The current rollback procedure** — redeploy an earlier commit for code, `ethr:restore` for data. There is no VPS to fall back to |
| [`deployment/BACKUP-RESTORE.md`](deployment/BACKUP-RESTORE.md) · [`deployment/M6-RESTORE-REHEARSAL.md`](deployment/M6-RESTORE-REHEARSAL.md) | `ethr:backup` / `ethr:restore`, and the nine-step rehearsal on the real host (**not yet performed**) |
| [`deployment/shared-hosting/ENVIRONMENT.md`](deployment/shared-hosting/ENVIRONMENT.md) · [`cron-caller.md`](deployment/shared-hosting/cron-caller.md) · [`deploy-checklist.md`](deployment/shared-hosting/deploy-checklist.md) · [`health-check.md`](deployment/shared-hosting/health-check.md) | Env reference, the GitHub Actions scheduler, the pre-cutover pass, and the health endpoint |
| [`deployment/G0-F-CREATE-TRIGGER.md`](deployment/G0-F-CREATE-TRIGGER.md) · [`deployment/SHARED_HOSTING_PLAN.md`](deployment/SHARED_HOSTING_PLAN.md) · [`PANEL-SESSION-RUNBOOK.md`](PANEL-SESSION-RUNBOOK.md) | The `CREATE TRIGGER` host probe, the original (Gold-tier, disputed) plan, and the single-session panel runbook |
| [`decisions/OWNER-DECISION-C5-FRONTEND-TARGET.md`](decisions/OWNER-DECISION-C5-FRONTEND-TARGET.md) | **Decided 2026-09-27: static export served by Apache**, no Plesk Node application |
| [`decisions/OWNER-DECISION-MAINTENANCE-ENDPOINT.md`](decisions/OWNER-DECISION-MAINTENANCE-ENDPOINT.md) | **Decided 2026-10-09: the release steps run through `POST /api/v1/maintenance/*`**, guarded by `MAINTENANCE_TOKEN`, because the Laravel Toolkit attaches no application on this account |
| [`decisions/OWNER-DECISION-FIRST-SETUP-INVITATIONS.md`](decisions/OWNER-DECISION-FIRST-SETUP-INVITATIONS.md) | **Decided 2026-11-16: in the guided setup Sign-in comes before People and the invitation tick starts unticked**; invitations go in slices of 200; why, and what it costs |
| [`decisions/OWNER-DECISION-AI-PROVIDER.md`](decisions/OWNER-DECISION-AI-PROVIDER.md) | **Decided 2026-11-22: no hosted AI model, rules only**; the checks before payroll approval and the import's own hints are built as rules; consent, model and access recorded for a revisit |
| [`ai/ASK-ETHR-PLAN.md`](ai/ASK-ETHR-PLAN.md) | **Stage A approved 2026-11-23: Ask ETHR answers a typed question from the person's own records, by rule.** Stage B (a model that reads only the question) waits for D1 of the decision above |
| [`decisions/OWNER-DECISION-MASS-ACTIVATION.md`](decisions/OWNER-DECISION-MASS-ACTIVATION.md) | **Decided 2026-11-10: HR may give a batch of employees with no email one starting password**, made by ETHR, changed at first sign-in, expiring after 72 hours; its guards and the risk the owner accepted |
| [`decisions/OWNER-DECISION-IN-PERSON-ACTIVATION.md`](decisions/OWNER-DECISION-IN-PERSON-ACTIVATION.md) | **Decided 2026-10-26: an employee with no email and no phone is activated face to face by HR** with a one-time code (QR or typed); `users.email` is nullable; employee code + password afterwards |
| [`decisions/OWNER-DECISION-TENANCY-WITHOUT-SUBDOMAINS.md`](decisions/OWNER-DECISION-TENANCY-WITHOUT-SUBDOMAINS.md) | **Decided 2026-10-06: an organisation is reached at `ethr.et/{slug}` or its own domain**, because M3 serves no subdomain. Subdomains return with `TENANCY_SUBDOMAINS=true` |
| [`PRODUCTION_CHECKLIST.md`](PRODUCTION_CHECKLIST.md) · [`archive/vps/ROLLBACK_RUNBOOK.md`](archive/vps/ROLLBACK_RUNBOOK.md) · [`archive/vps/DEPLOYMENT.md`](archive/vps/DEPLOYMENT.md) | **Historical.** The original 24-item brief and the VPS-era rollback and deployment guides, archived 2026-10-08; [`ROLLBACK_RUNBOOK.md`](ROLLBACK_RUNBOOK.md) and [`DEPLOYMENT.md`](DEPLOYMENT.md) now only point at the shared-hosting route |
| [`LOCAL_SETUP.md`](LOCAL_SETUP.md) | Development environment |
| [`ON-PREM.md`](ON-PREM.md) | **Run ETHR on your own server** — single-tenant mode (`ETHR_MODE=single`): the same release tree, one organisation, registration closed, local cron and backups |

## Decisions and audit

| Document | What it is |
|---|---|
| [`decisions/DECISIONS.md`](decisions/DECISIONS.md) | Decision log — what was chosen, why, and what would reverse it |
| [`audit/BASELINE.md`](audit/BASELINE.md) | The forensic baseline — §1–§18 of measured state. The deepest reference in this tree |

### The Bronze/Plesk migration audit — Phases 0–2, 2026-09-25

Seven documents produced by a read-only forensic audit and one host-verification pass. They
**defer to `BASELINE.md` and `GATE-0-RESULT.md` rather than restating them** — a second copy of
a measured figure is how figures drift.

| Document | What it is |
|---|---|
| [`migration/AUTHORITATIVE-BRONZE-MIGRATION-PLAN.md`](migration/AUTHORITATIVE-BRONZE-MIGRATION-PLAN.md) | **Start here for the migration.** KEEP / MODIFY / REPLACE / REMOVE / UNKNOWN, a 7-stage sequence, and the Bronze risk register. Its headline: *most of this migration is already built* |
| [`audit/BRONZE-BLOCKER-RESOLUTION.md`](audit/BRONZE-BLOCKER-RESOLUTION.md) | **Phase 1 host verification** — the only document here containing measurements taken against the live host |
| [`audit/BRONZE-COMPATIBILITY-MATRIX.md`](audit/BRONZE-COMPATIBILITY-MATRIX.md) | Every published Bronze constraint against the implementation that has to live inside it. Rows marked **[P1]** carry live readings |
| [`audit/REPOSITORY-INVENTORY.md`](audit/REPOSITORY-INVENTORY.md) | What this repository actually is — and which parts are production runtime vs build tooling vs optional infrastructure |
| [`audit/VPS-SHARED-HOSTING-MATRIX.md`](audit/VPS-SHARED-HOSTING-MATRIX.md) | Component by component. **A filename containing "docker" or "redis" is not evidence of a production dependency** |
| [`audit/CODE-VS-DOCUMENTATION.md`](audit/CODE-VS-DOCUMENTATION.md) | The reconciliation table. Executable evidence outranks prose |
| [`audit/TENANT-ISOLATION-AUDIT.md`](audit/TENANT-ISOLATION-AUDIT.md) | The isolation mechanism end to end — including the surfaces the global scope does not cover: cache keys, file paths, broadcast channels, sessions |
| [`audit/MIGRATION-DOCUMENT-INVENTORY.md`](audit/MIGRATION-DOCUMENT-INVENTORY.md) | Which migration document to trust: CURRENT / HISTORICAL / PROPOSED / OBSOLETE / CONTRADICTORY |

## Operations

**Entry point: [`operations/README.md`](operations/README.md)** — it routes by situation rather
than by document. *(This section was added 2026-11-13. Its rows had been sitting at the foot of
*Decisions and audit*, which is where an operator looking for a runbook would not think to look,
and two of them — the operations centre's specification and the tenant journey — were in no table
at all while being cited from sixteen and six places in the code.)*

| Document | What it is |
|---|---|
| [`operations/README.md`](operations/README.md) | **Start here when something needs doing.** Routes by situation — the site is down, nothing asynchronous is happening, data is wrong, personal data may have leaked, a customer wants their data or is leaving, releasing today — plus the routine calendar. Links only, so it cannot drift. Every document in the folder opens with an At a glance block that the docs gate enforces |
| [`operations/ON-CALL.md`](operations/ON-CALL.md) | **What to do when** something breaks in production — symptom, cause, action, on a host with no shell |
| [`operations/OPERATIONS-CENTRE.md`](operations/OPERATIONS-CENTRE.md) | **Reading `/admin/operations`**: the six areas, every state and reason code it can show, what to do about each, and which of them actually reach a human |
| [`operations/PLATFORM-CONSOLE.md`](operations/PLATFORM-CONSOLE.md) | **What each platform console page is for**: the ten pages under `/admin`, who may open them, the actions that carry consequences, and where each is documented in depth |
| [`operations/ORGANISATION-TYPES.md`](operations/ORGANISATION-TYPES.md) | **Kinds and industries of organisation**: the two answers an organisation gives, the sixteen kinds in law and the eight industries, what each changes and does not change across the product, the support situations that turn on the kind, and what the console does not show |
| [`operations/COMMANDS-AND-SCHEDULE.md`](operations/COMMANDS-AND-SCHEDULE.md) | Every `ethr:*` Artisan command, the full schedule, and first checks when something looks wrong |
| [`operations/QUEUE-MONITORING.md`](operations/QUEUE-MONITORING.md) | Detecting silent queue death on a host with no supervisor |
| [`operations/OPERATIONS-CENTRE-SPEC.md`](operations/OPERATIONS-CENTRE-SPEC.md) | The operations centre's **design and gap list**: why the page exists, the principles behind every state, the eight panels, and G1–G14 with what is built and what is not. A design document, not a runbook |
| [`operations/CUSTODY.md`](operations/CUSTODY.md) | **Who holds which credential** — names and places, never values — with a quarterly two-holder review |
| [`operations/DATA-BREACH-RESPONSE.md`](operations/DATA-BREACH-RESPONSE.md) | **Data breach response**: the first hour (evidence, containment), telling affected organisations within 24 hours, and the 72-hour notice under Proclamation 1321/2024. Drafted for the owner to adopt |
| [`operations/TENANT-JOURNEY.md`](operations/TENANT-JOURNEY.md) | **Where each organisation is between sign-up and using ETHR**: the six stages, the health reason codes, what the hourly snapshot stores, and what it deliberately does not cover |
| [`operations/TENANT-DELETION.md`](operations/TENANT-DELETION.md) | **Deleting an organisation**: what the console's Delete does (closes it, keeps every record, ends sessions, reserves the address), the safeguards (cancel first, reason, platform MFA at sign-in), and Restore |
| [`operations/DATA-EXPORT.md`](operations/DATA-EXPORT.md) | **Organisation data export**: an administrator downloads every record and uploaded document from Settings, what is left out (secrets, encrypted identity numbers, attendance photos), the 7-day expiry, and the host limits the job is built for |
| [`operations/SUPPORT.md`](operations/SUPPORT.md) | **Get help**: how a question goes from an employee to their HR and on to ETHR, what the screen sends with it, who sees what, and where ETHR answers in the console |
| [`operations/ORGANISATION-ADDRESS-RENAME.md`](operations/ORGANISATION-ADDRESS-RENAME.md) | **Renaming an organisation's address**: a tenant admin changes the name in ethr.et/{name}; the old name keeps working, forwards, and stays reserved for the organisation |
| [`operations/IMPERSONATION.md`](operations/IMPERSONATION.md) | How a platform super admin acts as a tenant admin: MFA re-check, 30-minute token, cross-host handoff, audit tagging, what is blocked. **Ends with three findings on the production (hostname) path that no test covers** |
| [`operations/ATTENDANCE-PHOTO-RETENTION.md`](operations/ATTENDANCE-PHOTO-RETENTION.md) | **Attendance photo retention**: selfies at most 1.5 MB, kept for the organisation's retention period, a 48-hour review with holds for complaints, then the photo files deleted and the attendance record kept |
| [`operations/ATTENDANCE-PHOTO-CONSENT.md`](operations/ATTENDANCE-PHOTO-CONSENT.md) | **Attendance photo consent**: why a selfie needs the employee's consent under Proclamation 1321/2024, what the phone and the profile show, what the server enforces, and how the consent record is kept |
| [`operations/METRIC-DEFINITIONS.md`](operations/METRIC-DEFINITIONS.md) | What each dashboard and analytics figure counts: headcount, turnover, attendance and leave rates, and which CSVs carry a byte-order mark |
| [`operations/SMS-DELIVERY.md`](operations/SMS-DELIVERY.md) | **SMS on subscription day.** Configured in the platform console, not `.env`; any HTTP gateway, both networks, test before switching on, daily cap. SMPP is out of scope on this host |
| [`operations/MARKETING-SITE.md`](operations/MARKETING-SITE.md) | **The landing page**: which sections and rows the platform console edits, the claims the server refuses, how pictures are stored and served, first-run seeding, and the snapshot step every release needs |
| [`operations/MARKETING-VISUALS.md`](operations/MARKETING-VISUALS.md) | **Landing page illustrations**: the three production routes (drawn scenes ship regardless, the generator script with a provider key, a web UI export placed with `--import`), the rendered prompt pack, export settings, provider costs and the review checklist |
| [`operations/SEARCH-LISTINGS.md`](operations/SEARCH-LISTINGS.md) | **Search listings**: the off-site steps that get ETHR found (contact details, Google Business Profile, software directories, outreach, the DNS ticket), with the approved copy to paste into every listing |
| [`operations/TRUSTED-BY.md`](operations/TRUSTED-BY.md) | **Trusted by**: which organisations the public site names (consented, active, not hidden by the platform), where each decision is made, and how the list is served |
| [`operations/ORGANISATION-NEWS.md`](operations/ORGANISATION-NEWS.md) | **Organisation news pages**: where `/news` lives on each kind of address, what makes a story public, the publishing actions and their audit entries, search-engine rules, and what deploying it needs |
| [`operations/ORGANISATION-FAQ.md`](operations/ORGANISATION-FAQ.md) | **Organisation questions (FAQ)**: where an organisation writes its questions and answers, what the public sees, and the rules the server applies on save and serve |
| [`operations/ORGANISATION-SERVICES.md`](operations/ORGANISATION-SERVICES.md) | **Organisation services**: what an organisation offers on its public page, the rules on save and serve, and where a section added later lands in a saved order |
| [`operations/marketing-deck/README.md`](operations/marketing-deck/README.md) | **Sales deck: retired** on 20 November 2026. What the old deck said that is no longer true, and where the claims any sales material may make are governed |
| [`operations/social-kit/README.md`](operations/social-kit/README.md) | **Social media kit**: profile images and bios, 62 posts, carousel slides, stories and link cards in English and Amharic, captions per platform, a launch calendar, video scripts, and the check that keeps every sentence inside the claims the site may make |

## Archive

| Document | What it is |
|---|---|
| [`archive/migration/`](archive/migration/README.md) | **Superseded — do not act on.** The 2026-08-29 hosting-migration working set: `SHARED_HOSTING_AUDIT`, `SHARED_HOSTING_MIGRATION_PLAN`, `TCO_COMPARISON`, `PHASE_A_CHANGE_REVIEW`, `MIGRATION_CHANGELOG`. Moved 2026-10-01 (audit D12); its README names the five canonical documents to read instead, and the four cluster members that stayed put and why |

## End-user guides

[`user-guide.md`](user-guide.md) · [`admin-guide.md`](admin-guide.md) · [`manager-guide.md`](manager-guide.md)

In Amharic, illustrated, as PDF: [`user-guides/am/`](user-guides/am/README.md), for employees, managers and administrators. Screenshots are taken from the running app, so the guides are rebuilt with a release rather than redrawn.

---

## Three naming problems, stated rather than fixed

**"Phase N" means two unrelated sequences**, and they are both live *(added 2026-09-25)*:

| Usage | Sequence |
|---|---|
| This file's own caveats; `phases/PHASE_00.md`–`PHASE_09.md` | The **documentation and build** phases, 2026 H1 |
| `archive/migration/SHARED_HOSTING_AUDIT.md` *(Phase 0+1)*, `ETHIO_TELECOM_SHARED_HOSTING_COMPATIBILITY.md` *(Phase 2)*, `archive/migration/SHARED_HOSTING_MIGRATION_PLAN.md` *(Phase 3)* | The **2026-08-29 hosting** sequence — superseded, see `audit/MIGRATION-DOCUMENT-INVENTORY.md` |
| `audit/REPOSITORY-INVENTORY.md` *(Phase 0)*, `audit/BRONZE-BLOCKER-RESOLUTION.md` *(Phase 1)* | The **2026-09-25 Bronze** sequence — current |

So *"Phase 1 corrected four documents"* and *"Phase 1 host verification"* are different events a
month apart. **Cite the date or the document, not the number** — the number alone is ambiguous
in this tree.

**"Migration" means three unrelated things** in adjacent filenames:

| File | Meaning |
|---|---|
| `MIGRATION.md` | Moving *workforce data into ETHR* — a product feature |
| `MIGRATION_STATE.md`, `archive/migration/MIGRATION_CHANGELOG.md`, `archive/migration/SHARED_HOSTING_MIGRATION_PLAN.md` | Moving *ETHR onto new hosting* |
| `DATABASE_MIGRATION_PLAN.md` | Moving *the schema* — and Laravel migrations generally |

Renaming them would be tidier. It would also invalidate roughly 150 backticked prose references across 37 files, which is the kind of change that looks harmless and silently leaves half the tree pointing at the wrong thing. Recorded here instead; see `decisions/DECISIONS.md` D-002. *(2026-10-01: D-002's reversal condition — a link checker in CI — has held since run #66, and five superseded hosting documents were moved to `archive/migration/` with every link and backticked path updated in the same change. The renames above are still not done.)*

**Casing is inconsistent** — the three end-user guides are lowercase, everything else is `SCREAMING_SNAKE`. Same reasoning. *(The 2026-09-25 audit documents use `KEBAB-CASE`, a third convention, for the same reason: renaming to match would break the citations that already point at them.)*

## Documents cited but never present

`ENTERPRISE_ROADMAP.md` and all ten phase documents cite audits that are not in this tree and, as far as git history shows, never were: `ETHR_AUDIT.md`, `ETHR_AUDIT_2026-08-14.md`, `ETHR_AUDIT_2026-08-03.md`, `FINAL_PRODUCTION_READINESS_REPORT.md`, and a `docs/audits/` directory referenced twice.

Phase 1 fixed the ones that were *navigation*: the root `README.md`'s live link, and the header repeated across all ten phase documents, whose only job was to route readers to current status and which pointed at two files that do not exist and one whose relative path resolved nowhere. Those now point at [`ENTERPRISE_ROADMAP.md`](ENTERPRISE_ROADMAP.md) and [`audit/BASELINE.md`](audit/BASELINE.md).

What remains are citations inside *narrative* — `ENTERPRISE_ROADMAP.md`'s evidence column, recording what the author had read at the time. Editing those would falsify the record rather than correct it, so they stay. **If you follow an evidence citation in the roadmap and it names one of those files, it does not exist.** `audit/BASELINE.md` is the current equivalent.

`scripts/docs-link-check.cjs` now enforces the difference: every relative *link* must resolve. It does not see backticked prose references, which is the gap described in D-002.
