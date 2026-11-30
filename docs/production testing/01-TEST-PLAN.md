# ETHR production test plan

| | |
|---|---|
| Product | ETHR, multi-tenant HCM SaaS for Ethiopian organisations (attendance, leave, payroll, people, self-service) |
| System under test | Production: `https://www.ethr.et` (apex and organisation addresses), `https://admin.ethr.et` (platform console) |
| Release under test | The release tag being verified, `vYYYY.MM.DD.N`. Read it from `https://www.ethr.et/release.json` before starting |
| Document owner | Product owner (Syntax ICT) |
| Prepared | 2026-10-24, from `main` at `c2f86e234`; updated 2026-10-28 and 2026-10-29 from `main` at `87d12d4d0`, 2026-11-03 for the kiosk upgrade from `main` at `a136364e1`, and 2026-11-08 as the third edition, every spec file brought up to date from `main` at `d4b3524ea4` (section 2.3) |
| Companion documents | [UAT guide](02-UAT-GUIDE.md), E2E specifications 03 to 09, [templates](10-TEMPLATES-AND-REFERENCE.md) |

---

## 1. Purpose

Confirm, on the live system and after a deployment, that ETHR:

1. is the release that was meant to be deployed, and is healthy;
2. does what its users need, for every role, in English and Amharic;
3. keeps each organisation's data invisible to every other organisation;
4. calculates pay, tax, pension, leave balances and attendance statuses correctly under Ethiopian rules;
5. refuses what it must refuse (wrong role, wrong plan, self-approval, rate limits) with a clear message.

The plan is written for a tester who has not worked on ETHR before. It assumes no access to the
server, the database or the source code, because production has none of those for testers: there is
no shell on the host, and the only server-side window is the public health endpoint.

## 2. Scope

### 2.1 In scope

| Area | Specification |
|---|---|
| Release verification and health | [10, section 3](10-TEMPLATES-AND-REFERENCE.md#3-release-smoke-checklist) |
| Sign-in (password, sign-in code by email or SMS, SSO), MFA, sessions, password reset, invitations, in-person activation codes, find my organisation, registration, impersonation | [03](03-E2E-AUTH-TENANCY-ACCESS.md) |
| Organisation addresses (`ethr.et/{slug}`, subdomain, custom domain), renaming the address, tenant statuses | [03](03-E2E-AUTH-TENANCY-ACCESS.md) |
| Roles, permissions, reach, custom roles, plan gates and limits, billing | [03](03-E2E-AUTH-TENANCY-ACCESS.md) |
| Setup wizard, organisation structure, employees, import and export, lifecycle and scheduled personnel changes, documents, profile self-service, recruitment from applicant to hire | [04](04-E2E-PEOPLE-AND-ORGANISATION.md) |
| Attendance (web, mobile, QR, kiosk, manual, import, offline, biometric devices), status rules, corrections, overtime requests, conflicts, integrity flags, risk score and liveness, rules by branch, work sites, setup status, field visits, registered phones, photos, shifts, rotations, default schedules, holidays | [05](05-E2E-ATTENDANCE-SHIFTS-DEVICES.md) |
| Leave, balances, approval chains, batch approvals, employment letters, exit clearance, disciplinary and retirement cases | [06](06-E2E-LEAVE-AND-APPROVALS.md) |
| Payroll calculation and rounding, run lifecycle and payment, attendance reconciliation, lateness deductions, statutory rules by kind of organisation, loans, cost sharing, bank file, register, statutory schedules, payslips, accounting journal | [07](07-E2E-PAYROLL.md) |
| Announcements, news site, organisation landing page and public listing, vacancies, notifications and phone push, employee voice, search, dashboards and Next steps, reports, analytics | [08](08-E2E-COMMUNICATION-INTEGRATIONS-CONSOLE.md) |
| API keys, webhooks, SCIM, SSO settings, data export, audit log, platform console and operations centre, marketing site | [08](08-E2E-COMMUNICATION-INTEGRATIONS-CONSOLE.md) |
| Security, isolation, rate limits, performance, accessibility, localisation, Ethiopian calendar, responsive layout, PWA and offline | [09](09-NON-FUNCTIONAL.md) |

### 2.2 Out of scope

| Item | Why |
|---|---|
| Server configuration, Plesk, DNS, backups, restore rehearsal | Owner and host work, tracked in `docs/deployment/CUTOVER-CHECKLIST.md` |
| Load and stress testing on production | Shared hosting with stock PHP limits and no worker process. A load test can take every customer down. Only the light timing checks in [09](09-NON-FUNCTIONAL.md) are allowed |
| Penetration testing beyond the black-box checks in [09](09-NON-FUNCTIONAL.md) | Needs a separate authorisation from the owner |
| Physical biometric devices | Only if the owner provides a test device registered to the QA organisation |
| Face matching (comparing a selfie with a stored face) | Not built. The live face check before a selfie (liveness) is in scope, [05, section 6a](05-E2E-ATTENDANCE-SHIFTS-DEVICES.md#6a-risk-score-liveness-and-pattern-scans) |
| Tigrinya, Somali, Sidama | Listed as coming soon; they cannot be selected. Afaan Oromoo shipped on 2026-11-02 and **is** in scope ([09, section 6](09-NON-FUNCTIONAL.md#6-localisation-and-the-ethiopian-calendar)) |
| Real payment collection | ETHR raises invoices; payment is confirmed by hand in the console |

### 2.3 Changes since the first edition

Merged on `main` between `c2f86e234` and `87d12d4d0`, plus the kiosk rows at the end. **Check
`/release.json` (S-01) before running these cases: a merged change is not necessarily deployed.** A
case for a change that is not live is recorded as Blocked, not Fail.

**The third edition's rows follow, file by file, up to `d4b3524ea4`, then the fourth edition's, up to
`8431f382a8`, the fifth edition's, up to `c8cc3a4b2d`, and the sixth edition's (2026-11-14), up to `d591fb2ad33c` (`v2026.11.14.3`).** A change merged after that is not in this table: list it with `scripts/qa-pack-coverage.sh <release tag>`
([README](README.md#keeping-this-pack-current)) and record each user-visible one as **Not covered** in
the execution log.

| Change | PRs | Cases |
|---|---|---|
| Attendance upgrade: rules by branch, where each employee punches, work sites on a map, setup status, risk score, liveness, field visits, a default schedule from the first minute, phone push and reminders | #412 to #423 | 05 sections 1a to 1c, 6a, 7a, 9a; MOB-010 to MOB-012; PUSH-001 to PUSH-005 |
| Registered phones (passkeys), and managing them | #427, #459 | 05 section 15; ISO-012; SEC-024 to SEC-027 |
| The punch each screen offers (web, QR, kiosk Automatic) | #455 | 05 section 5a |
| Every capture channel pays the same; manual night shifts; imported rows rated | #443 | CAP-001, CAP-002, MAN-002, AIMP-002, PAY-031 |
| Absences report source; the manager card's absence count | #407 | REP-005, ABS-003 |
| Problem JSON for signed-out calls, validation, refused punches, unreadable devices | #406, #408 | SEC-021 to SEC-023 |
| Organisation renames its address | #439 | TEN-015 to TEN-023, ORG-005 |
| In-person activation for staff with no email or phone | #440 | 03 section 5a, EMP-014, EMP-015 |
| Next steps card | #441 | NXT-001 to NXT-006, EMP-016 |
| Recruitment from applicant to hire | #444 | 04 section 9 |
| Attendance-to-payroll reconciliation, missed punches, leave kinds that settle absences | #446 | 07 section 8, COR-008, COR-009, LT-005, LR-016, LR-017 |
| Lateness deductions within Art. 59's one third | #449 | 07 section 9 |
| Exact rounding, statutory rules by kind of organisation, the paid state | #448 | RND-001, 07 sections 10 and 11, corrections in 07 sections 1 to 5 |
| Future-dated personnel actions held until their date | #451 | LIFE-009 to LIFE-013 |
| Console: operations centre, truthful figures, readable audit, platform sign-in lands on the console | #452, #453, #457 | 08 section 9a, CON-P-011, CON-P-016, CON-P-018, CON-P-019, AUD-003 |
| Console deletes with a reason only (no typed address, no authenticator code) | #439, #442 | CON-P-009 |
| Every organisation in use listed on Google and under Trusted by unless it opts out | #438 | LAND-005 to LAND-008, CON-P-008, MKT-006, MKT-007 |
| Sidebar product mark as a platform setting; footer row | #425, #426, #437 | CON-P-020 to CON-P-022, UI-009, A11Y-006 |
| Animated landing stories | #424 | MKT-010 to MKT-012, CON-P-013 |
| web-push 11 | #436 | PUSH-003 |
| One feature gate over the plan (no visible change; switches have no screen yet) | #460 | PLAN-014 to PLAN-018 |
| Health times survive a release's cache clear | #454 | OPC-008 |
| Invitations for many people sent from the queue, with progress, reminders and the Not activated filter; a person with only a phone activated in person | #458 | INV-001 to INV-013, EMP-015, IMP-E-004, IMP-E-014, ACT-008, CON-P-023, ISO-013 |
| Logins for employees brought in from a device, and the hire-date warning | #462 | MIG-001 to MIG-009, UAT-H13 |
| The kiosk's punch answer carries only who punched, not the whole employee record | #516 | KIO-013 |
| The kiosk shows who punched, takes "Not you?", locks its screen (3-second hold to exit), and offers self-service behind the employee's PIN | #540 | KIO-007, KIO-013 to KIO-022 |
| A sound for every kiosk punch result, in the kiosk's language | #541 | KIO-023 |
| Type only your number at the kiosk | #542 | KIO-024, KIO-025 |

**Third edition, stage 2, file 03** (2026-11-08, from `main` at `af68fa495`):

| Change | PRs | Cases |
|---|---|---|
| Sign-in limits per organisation and per phone number; codes and authenticator codes lock after five wrong tries; even sign-in timing; the post-SSO redirect | #486, #492, #632 | AUTH-035 to AUTH-038, MFA-012, MFA-013, PWD-015; AUTH-026, ACT-009, IMP-002, SSO-005 changed |
| Writes from another site's origin are signed out; a stale XSRF cookie is retried once | #632 | SES-008, SES-009, AUTH-036 |
| The sign-in form, its other ways in, and the hero logo | #623, #638, #640 | AUTH-031 to AUTH-034 |
| A department reaches its own units, never another department; dashboards closed below HR | #561 | ACC-017 to ACC-019; ACC-001, ACC-004, ACC-009 changed |
| One role per job at level 70; nobody changes their own pay or enters their own hours; attendance tools follow a role's reach | #488, #490, #624 | ACC-020 to ACC-025; ACC-008 changed |
| Access denied names the role; permissions as a list of names; the organisation's owner, who can hand it on | #478, #625 | ACC-026 to ACC-030; ORG-004, IMP-001 changed |
| An organisation locked out for money can still see and pay its bill | #635 | TEN-024 to TEN-026; TEN-006, TEN-007, PLAN-011 changed |
| Feature controls as an organisation sees them: grants, revokes, platform switches, switches that work or are not offered | #464, #480, #636 | PLAN-019 to PLAN-021, AUTH-039, ORG-008; PLAN-002, PLAN-014 to PLAN-018 rewritten |
| A-Z review items: a trial converts to active, a trial extended from today, dunning | #624 | PLAN-007, PLAN-009, PLAN-012 changed |

**Third edition, stage 2, file 08** (2026-11-08):

| Change | PRs | Cases |
|---|---|---|
| Get help, from an employee to their HR and on to ETHR | #471 | HELP-001 to HELP-006 |
| Dashboards: a department head's today, Organisation today band, deciding requests from the dashboard, the reader's calendar, phones, fewer requests | #561, #569, #571, #574, #575, #578, #581, #584, #591, #594, #597, #633, #467 | DASH-006 to DASH-016; DASH-002, NXT-003 changed |
| Charts and printing | #584, #597, #613, #614, #615, #617, #619 | CHT-001 to CHT-004, PRN-001, PRN-002 |
| Reports and analytics: monthly timesheet, reports by organisation type, figures that count what they say, period comparison | #472, #474, #477, #479 | REP-006 to REP-009, ANA-002, ANA-003 |
| Console feature controls (the organisation's side is in 03) | #464, #480, #636 | FC-001 to FC-004; CON-P-003 changed |
| Backups off-host, disk watch, mail budget | #509, #517, #530, #532, #534 | BAK-001 to BAK-006; OPC-001, OPC-005, CON-P-011 changed |
| Release status reads pending migrations | #620 | OPC-009 |
| Console: an organisation's administrators, tenant journey, A-Z review corrections | #624, #625, #643 | CON-P-024 to CON-P-027, NXT-007; CON-P-001, CON-P-002, CON-P-005, CON-P-014, CON-P-016 changed |
| Notices in the reader's language and only to active people; vacancies on the public site and not over-filled; announcements fit | #466, #482, #510, #624 | NOT-006, NOT-007, VAC-004, ANN-009; NOT-005, VAC-001 changed |
| Public site: what the product does, call links, feed out of shared caches | #507, #519, #632 | MKT-013, MKT-014, LAND-009; MKT-006, NEWS-003 changed |
| Webhooks: delivery id signed, held deliveries expire, connect to the checked address | #489, #624 | WH-008, WH-009; WH-003, KEY-006 changed |
| An announcement reads the same everywhere, and every reader can open one in full | #836, #843 | ANN-010 to ANN-018 |

**Third edition, stage 2, file 05** (2026-11-08). #646 merged after the rest; check S-01 before running its cases:

| Change | PRs | Cases |
|---|---|---|
| A single-use, short-lived QR on the kiosk screen | #641 | KIO-026 to KIO-028; KIO-010, PHN-007 changed |
| One record a day across every method; no duplicate departure | #644 | PUNCH-007, PUNCH-009, AIMP-004; ATT-006, AIMP-002 changed |
| Every punch method names the day type and what the punch came to; a second check-in answers "Already checked in" instead of opening a conflict | #646 | MOB-013, PUNCH-008, PUNCH-010; ATT-001, ATT-002, ATT-004, ATT-005, ATT-007, KIO-003, CON-001, MOB-011 changed |
| A return from a break inside the work day (within 180 minutes, before the shift's end) reopens the day's record instead of making a flagged second one | #794 | PUNCH-011, PUNCH-012; PUNCH-010, CON-001 changed |
| A day recorded before that as two records and a conflict is joined into one from Conflicts, one at a time or in bulk; any other merged pair changes nothing | #796 | PUNCH-013, PUNCH-014; CON-003 |
| ADMS terminals report who is enrolled, and belong to the organisation whose address they call | #461, #498 | DEV-014, DEV-015 |
| The attendance page title says whose records it shows; times in the reader's clock | #511, #508, #512, #514 | ATT-014, ATT-015; MOB-012, SHF-012 changed |
| A-Z review: a required geofence for QR and web too, a retry key answers only its own person, check-out photo consent and size, corrections, offline order, devices | #624 | QR-009, ATT-013, COR-010, OFF-010, DEV-016; ATT-011, MOB-003, MOB-007, MOB-008 changed |
| Attendance refusals by role and reach (cases in 03) | #490 | ACC-023, ACC-024; PHN-001 changed |

**Third edition, stage 2, file 09** (2026-11-08):

| Change | PRs | Cases |
|---|---|---|
| Afaan Oromoo end to end: the interface, the platform's labels and plans, an organisation's portal | #546, #549, #552, #553 | L10N-010 to L10N-013; L10N-009 changed |
| One word for attendance and a payroll run; the chosen language follows the user; a switch refetches server text; one Language and calendar menu | #513, #485, #478, #484, #539 | L10N-014 to L10N-017 |
| Ethiopian time of day: a display preference, on every screen, in notices and in files | #508, #512, #514, #520 | L10N-018 to L10N-020; L10N-008 changed |
| The installed app opens offline; pay data never kept offline, a 401 empties the cache; offline copies expire after a week; the offline page | #483, #494, #496, #466, #469 | PWA-006 to PWA-010; PWA-001, PWA-002, SEC-010 changed |
| Sign-in limits: the numbers (the flow is in 03) | #486, #632 | RL-012 to RL-015; RL-001 to RL-003 changed |
| Cron and kiosk tokens from headers and bodies only; outbound connections only to the checked address; headers and framing | #497, #489, #495, #632 | SEC-028, SEC-029; SEC-003, SEC-006, SEC-011, SEC-018, RL-009 changed |
| Every route that names a record refuses another organisation's admin (automated, L0) | #645 | Section 2 note |
| Focus after the skip link, a 12 px floor | #588 | A11Y-007, A11Y-008 |
| Lighter pages: no Sentry without a DSN, no full dictionary on the 404 or the dashboard, charts only for those shown them, pre-compressed files | #487, #491, #500, #518, #538 | PERF-008 to PERF-012 |

**Third edition, stage 2, file 07** (2026-11-08):

| Change | PRs | Cases |
|---|---|---|
| An organisation sets its own working days per month (22 by default) | #642 | PAY-032 to PAY-034; sections 1.3, 1.4, 9, 11 and STAT-005 changed |
| Sick leave pays as Art. 85 sets out: a month in full, two at half, three unpaid | #637 | SICK-001 to SICK-004 (section 12); PAY-012 changed |
| A run too big for one request finishes across several | #639 | PAY-035 |
| A-Z review: overtime at the contract's hourly rate (golden G8), allowances prorated by days employed, the journal's new accounts, the approved-period check | #624 | PAY-036 to PAY-038, OUT-012; PAY-007, OUT-008, OUT-009 changed |
| Payslips in the reader's language and calendar | #520 | OUT-011; OUT-004, OUT-006 changed |
| Finance and its own deductions; pay-setting contracts | #490, #488 | LOAN-009; PAY-020 changed (the role rules are ACC-020, ACC-022 in 03) |
| A run reads what is the same for the organisation once (figures must not move) | #625 | PAY-011 changed |

**Third edition, stage 2, file 06** (2026-11-08):

| Change | PRs | Cases |
|---|---|---|
| Each organisation chooses its leave year; Ethiopian by default unless leave is already recorded | #521, #536 | LB-009 to LB-011 |
| HR cancels approved leave or ends it early, and the balance moves back | #634 | LD-010 to LD-015; LR-012 changed |
| Sick leave under Art. 85, the leave side (the pay side is 07 section 12) | #637 | LR-018, LR-019, LB-012; LT-001 changed |
| Deciding requests from the dashboard, the approval engine's side (the dashboard is DASH-009) | #578 | LD-016, LD-017; LD-006 changed |
| A-Z review: notice and length messages, working-day counting, reminders in the reader's language | #624 | LR-020, LR-021; LR-009, LR-010, LD-005, CH-010 changed |

**Third edition, stage 2, file 04** (2026-11-08). Wizard cases run on a fresh `uat-setup-<date>` organisation:

| Change | PRs | Cases |
|---|---|---|
| The wizard offers only the kind of organisation chosen at sign-up | #499 | SET-008; SET-001 changed |
| Bring people in from a spreadsheet inside the wizard: Excel paste, CSV, header detection | #501 | SET-009 to SET-011; SET-005a changed |
| The People step counts existing staff, reads Ethiopian hire dates, warns about missing ones, and its example follows the calendar | #505, #506 | SET-012 to SET-014 |
| Public listing, admin name, pasted hire dates, honest readiness | #481 | SET-016, SET-017; SET-006 changed |
| A-Z review: Ethiopian dates in the import, People step limits, pay data in imports and profile reviews, structure deletions, signed file links | #624, #625 | SET-015, IMP-E-015, IMP-E-016, PRO-011, DOC-011; ORG-S-004, EMP-005, EMP-008, REC-009, DOC-001, PRO-007 changed |

**Fourth edition, the 2026-11-09 review fixes** (merged after `d4b3524ea4`, up to `8431f382a8`):

| Change | PRs | Cases |
|---|---|---|
| Team summary counts everyone present (late and early leave included); the team chart and team overtime use the organisation's week and month; voided records leave team overtime | #654 | TEAM-002, TEAM-003, TEAM-005 changed |
| A night shift's record can be closed only until 6 h after the shift ends (or within 14 h of check-in); an Automatic punch after that is the next arrival | #659 | SHF-013 |
| A late arrival who also leaves early is told both, and both sets of minutes count (Reconcile, lateness cap) | #659 | LATE-004, PUNCH-010 changed |
| Check-out under a required geofence needs a location on phone and QR; a check-out outside the place is recorded and flagged high | #659 | MOB-014; 05 section 6 `outside_geofence` row changed |
| Nobody below the organisation admin creates, changes or cancels their own loans or cost sharing | #658 | LOAN-009 changed |
| A supervisor reads the leave balances of the people they reach | #658 | LB-008 changed |
| A leaver recorded ahead of their last day is paid the whole period | #668 | PAY-039; 07 section 1.4, test employee E-LEAVE-1 and section 3 step 5 changed |
| One live run per period; a reprocess is computed by the queue | #668, #669 | PAY-040; PAY-023 and section 3 step 6 changed |
| A new tax ladder closes the old one instead of deleting it; earlier periods keep their rates | #669 | PAY-041 |
| A write with no organisation resolved is refused (403 `tenant-required`) | #668 | TEN-027 |
| Two leave requests sent together cannot overdraw one balance | #669 | LR-022 |
| A scheduled task that exits non-zero makes `/cron/schedule` report `failed` (the cron run goes red) | #669 | OPS-006 |
| A device backlog that is handed on loses no punch | #669 | DEV-017 |
| A data export the host kills is marked failed; kiosk token hashes are left out of the archive | #669, #679 | EXP-001 changed |
| One live login per employee; an employee whose login was deleted can get a new one; the migration unlinks second logins (audited) | #670, #678 | ACC-031 |
| No admin role at your own level below the organisation admin (no second HR admin); resending someone's current role is not a grant | #670 | ACC-020 changed |
| An upgrade raises an invoice for the rest of the period | #670 | PLAN-022 |
| Push subscriptions only to browser push services | #670 | PUSH-006 |
| Stored files are named by detected type and served as `attachment` with `nosniff` | #679 | DOC-012; DOC-001, DOC-011, SEC-016 changed |
| Kiosk tokens are hashed and expire after 90 days; "Renew" | #679 | KIO-029, KIO-030; KIO-001, KIO-008 changed |
| Kiosk sync obeys the kiosk check-in switch and the branch's kiosk method | #679 | KIO-031; KIO-011 changed |
| Two writers at a plan's last free seats are taken one at a time | #679 | IMP-E-017 |
| An operator impersonating an organisation cannot rename its address or change its form or custom domain | #680 | IMP-008, IMP-004 changed |
| Nobody below the organisation admin approves their own phone or sets their own exemption | #680 | SEC-026; SEC-027, PHN-001, PHN-015 changed |
| Running the pack by machine: the scripted smoke checks, and Claude Code with the guarded Playwright browser or with Chrome | this edition | [11](11-CLAUDE-CODE-AND-PLAYWRIGHT.md); 10 sections 2 and 3 |

**Fourth edition, org-type-aware configuration** ([#682](https://github.com/syntax-ict/Ethr.et/pull/682), written from its
branch before it merged on 2026-11-09 as `7adf8dfec4`). **#682 is deployed (live since `v2026.11.10.1` at the latest;
contained in `d591fb2ad33c`): run these. On an older release, S-01 says whether the live commit contains `7adf8dfec4`.**
Each changed case keeps its old expectation for a release without #682:

| Change | PRs | Cases |
|---|---|---|
| Statutory rules are resolved by profile: the organisation's own row, then sector, kind, the kind's parent, then the law for everyone. Calculation log 1.8 (layer, enforcement, floor, version); `tenant_setting` retired | #682 | STAT-005, STAT-006, ISO-014; 07 sections 1.1, 1.2 and 11 notes, PAY-012, PAY-033, PAY-034 changed |
| Sign-up asks the kind of organisation in law: 16 kinds in four groups; the 10 new kinds inherit their parent's rules; public catalogue | #682 | ORG-009 to ORG-011, STAT-003; STAT-001 changed |
| Income tax ladder and pension rules locked to the law (422 cites the law); ladders saved earlier are still honoured and flagged | #682 | STAT-009, STAT-010; PAY-001, PAY-002, PAY-003, PAY-041 changed |
| Settings → Payroll gets a "Statutory rules" tab with "Reset to default"; the four settings values become the organisation's own rows | #682 | STAT-006 to STAT-008; PAY-006, TEN-014 changed |
| Leave types cannot grant fewer days than the law (annual 16, maternity 120, paternity 3) | #682 | LT-006 |
| The wizard's configuration step asks headcount band, pay frequency (monthly only), calendar and kind, and records them as a profile | #682 | SET-018, SET-019; SET-002, SET-008 changed |
| Pension registration number (POESSA/PSSSA), payout method, paying bank; "Ready for first payroll" (`GET /next-steps` → `payroll`) | #682 | SET-020 to SET-022; SET-006 changed |
| Run Payroll opens on a dry-run preview (`POST /payroll/preview`, audited `payroll.previewed`, outside the 2-an-hour limit) | #682 | STAT-014 to STAT-016; PAY-010 changed |
| After the first approved run, a change of kind needs `effective_from` (a month's first day, never Pagume); pending change shown, replaced or cancelled | #682 | STAT-011 to STAT-013; STAT-002 changed |
| Kind, statutory rules and preview in Amharic and Afaan Oromoo | #682 | L10N-021 |
| Second-reader review of that Amharic and Afaan Oromoo; the Amharic names of the kinds corrected by a migration (the deploy needs `migrate`, S-02) | #684 | L10N-021 (read the kinds against `docs/i18n/AMHARIC-REVIEW.md`); K-62 still open |
| Fixes from reading #682 (merged as `cb03c51af6`; run once it is deployed): the schedule save pins nothing, a pending change of kind survives other saves and is cancelled explicitly, "Use the law's rates" ends an old own ladder or pension rule, only the ladder in force is shown as the law; civil-service policies follow the kind | [#685](https://github.com/syntax-ict/Ethr.et/pull/685) | STAT-008, STAT-010, STAT-012, STAT-013, PAY-001 changed; K-52, K-56 to K-59 |

**Fourth edition, 2026-11-10** (`main` at `6adc3a16c5`). Three different commits were in play that
day, and each row says which one a case needs: **live** `3d2d80d107` (v2026.11.10.2, to #686),
**built but not deployed** `5ee91d8d69` (v2026.11.10.4, to #688), **merged but not built**
`6adc3a16c5` (#689). Read the three again before a pass (`scripts/release-status.sh
https://www.ethr.et`); a case whose commit is not live yet is recorded Blocked, not Fail.

| Change | PRs | Cases |
|---|---|---|
| A returning visitor's stored site content waits until the page has hydrated: no React error 418 on the marketing pages | #686 | MKT-015 (passed on production 2026-11-10) |
| The pricing page's built-in copy and the seeder match the live Enterprise plan; the seed fills its Afaan Oromoo bullets | #687 | MKT-005 changed; K-71 |
| A punch a terminal pushes to the vendor webhook is recorded for the device's organisation (`86ff8df226`). The PR is titled as a test harness; the fix rides in it | #688 | DEV-007, DEV-008 changed; K-70 |
| The attendance-to-payslip journeys (`src/e2e/attendance-payroll/`) and the punch race test join the gates: L0 only, never production | #688 | Section 3, L0; [11, section 4](11-CLAUDE-CODE-AND-PLAYWRIGHT.md#4-running-the-scripted-checks-playwright-cli) |
| Sign-up holds the admin step until the phone is valid; the industry must be one the catalogue knows; the admin and the organisation take the form's language | #689 | ORG-012 to ORG-014; K-69 |
| One employee, however they arrive: adding someone who is already here is refused or asked about; a deleted record is restored, not remade; a contradicted match goes to review; a phone in another spelling is the same person | #692, #694 | IDN-001 to IDN-004, IDN-006, IDN-007 |
| The import screen is the staged review: lines are read on the server, shown matched, and added only on commit; a matched line fills blanks and asks about differences; a long list is added in parts; staged lists are kept 30 days from their last activity | #693, #695, #696 | IDN-005, IDN-008 to IDN-011; IMP-E-002 to IMP-E-006 and IMP-E-014 now describe the API only |
| National ID and TIN are kept out of the `employee.updated` audit record, and out of a staged review | #690 | IDN-009 |
| The employee template is an Excel workbook with dropdowns, and an `.xlsx` file is read in the browser | #699 | XLS-001 to XLS-003; IMP-E-001 lists 18 of the 20 columns |
| Another system's column names are matched once and saved as a source; its ids find the same people; a saved source's columns read the same on every database | #700, #701 | MAP-001 to MAP-003 |
| Mass activation: a list arrives as hired, on probation or confirmed; invitations go out by default; a printable sheet of one-time codes; a code for an invitation unanswered for 3 days | #703 | MASS-001 to MASS-005; MIG-001 changed |
| One starting password for a batch of employees, changed at first sign-in | #691 | SPW-001 |
| What a person is known as elsewhere, on the profile, confirmed or removed; a read-only list of current employees who may be recorded twice | #705 | IDN-012 to IDN-015; DUP-001 to DUP-003 |
| The contact form is Mode X, not R: it stores a lead and mails the contact inbox | pack correction | MKT-004 changed |
| National ID and TIN are recorded in the `employee.updated` audit entry as `[redacted]`, `[changed]` or `[unchanged]`, never by value | #690 | EMP-022 |
| An impersonating platform operator cannot issue a starting password: the action joins `BlockImpersonatedActions`, so the step-up is no longer the only thing in the way. Measured: without the guard the request answers 201 (K-72) | #706 | STP-011 changed |
| One starting password for a batch of employees with no email, 12 characters from an alphabet without I, L, O, 0 or 1, 200 at a time, forced change at first sign-in, unused after 72 hours; 20 failed tries pause them all for 15 minutes | #691 | Section 5c of [03](03-E2E-AUTH-TENANCY-ACCESS.md), STP-001 to STP-012; MIG-001 changed |
| One gateway creates every employee and asks before making a second record, as a 409 `employee-exists` (not overruled) or `employee-needs-confirmation` (overruled with `confirm_new`); SCIM and SSO attach the login to the employee already there, and provision nothing when it is uncertain | #694, #692 | Section 3a of [04](04-E2E-PEOPLE-AND-ORGANISATION.md), EMP-017 to EMP-021, EMP-023 |
| One reader for every list of people, and the import **is** the staged review: a matched row fills blanks and asks about differences, and a list is committed in slices | #696, #695 | Section 4a of [04](04-E2E-PEOPLE-AND-ORGANISATION.md), STG-001 to STG-007, STG-017, STG-018 |
| The employee template is a workbook (`Employees`, `Instructions`, `Lists`) with dropdowns, and an uploaded Excel file is read in the browser; a number the spreadsheet rounded is refused | #699 | STG-008 to STG-010, STG-019 |
| Another system's column names are matched once, saved per source (at most 30) and answered key by key afterwards | #700, #701 | STG-011 to STG-016 |
| A staged list is kept while anyone is working on it and deleted after 30 days of no activity; one number read and one placeholder hash per list | #693 | STG-020 |
| The CSV import refuses, rather than skipping or adding, a row that contradicts the person it matches, one for a deleted employee, and one that may be someone already here; the template gains `status` and `external_id` | #692, #699, #700 | IMP-E-001 changed; IMP-E-018 to IMP-E-021, STG-021 |
| A Hikvision terminal on an office network sends to ETHR instead of being called: no address, four values typed on the terminal, and the scheduled pull skips it so a silent terminal no longer looks healthy | #697 | DEV-018 to DEV-023 |
| An organisation's robots line is written into the page's React payload too, so the tag after hydration agrees with the head and the header; a news page with no story is `noindex, follow` | #698 | LAND-010, LAND-011, NEWS-004 |
| The read-only guard also blocks service workers; Chrome joins as an unguarded agent browser with its own rules | this edition | [11](11-CLAUDE-CODE-AND-PLAYWRIGHT.md) sections 1.1, 4 and 6; [CLAUDE.md](CLAUDE.md) |
| **Sixth edition (2026-11-14).** A receives-only (push) terminal is not offered for reading its roster: 409 `device-roster-unavailable`, no empty batch; Hikvision's roster is read page by page | #707, #710 | DEV-024 to DEV-027 |
| The Add Employee split button lists every way in (one person, a file, a terminal, unrecognised badges), each shown only to who can use it; "Other ways to add"; the from-device Back link | #708, #710 | EMP-024 to EMP-027 |
| A push terminal reads "Not connected yet" until heard, Online within 15 minutes of last contact, Quiet for the rest of 24 hours, then Offline (changed 2026-11-17); a failed pull says why, with advice per error; Test, Pull, Discover and Import history hidden for a push terminal | #709 | DEV-028 to DEV-032 |
| An unrecognised badge resolves again on every read (matched, probable, new), is assigned with its punches replayed, becomes a new employee with the badge and hire date prefilled, or is downloaded as a workbook; suggestions only for `attendance.manage` within the viewer's reach | #710 | DEV-033 to DEV-038; EMP-028 to EMP-030; XLS-004 |
| A refused terminal call (retired, cut-off or missing token, address not allowed) shows on the device page for a week, to organisation admins only | #712 | DEV-039, DEV-040 |
| Three schedule entries named (`generate-monthly-invoices`, `handle-overdue-invoices`, `cleanup-expired-data`) and `ethr:queue:check` deliberately unscheduled; nothing on production shows either | #714 | OPC-010 |
| The kind of organisation narrows the lists after it: sign-up kinds by industry, the wizard's workforce and policy, Settings; an odd pair is accepted and flagged; "Private company" leaves the industry list | #715 | ORG-015 to ORG-017; SET-023 to SET-028; ORG-009 and SET-018 changed |
| One browser holds at most three API requests at once; a read the host turns away (502, 503, 504) is asked again, never a write | #717 | PERF-013 |
| The new ETHR mark: icons, favicon, manifest, public header, sign-in panel, sidebar and loading screen | #719 | PWA-011, UI-010, MKT-016; UI-009 and AUTH-034 changed |
| A Hikvision push is answered with one insert and a 200; the queue records the punch; a re-sent event is one punch; a 600-a-minute limiter replaces the shared 60 | #720 | DEV-041 to DEV-044 |
| A saved session with no sign-in, an expired one, or one for another host is skipped with the reason | #721 | [11](11-CLAUDE-CODE-AND-PLAYWRIGHT.md) section 3 |
| Public pages no longer prefetch the sign-in shell and its Amharic dictionary | #722 | PERF-009 changed |
| The 404 page reads in the language its address names | #723 | L10N-022; SEC-003 and NEWS-001 changed |
| The organisations sitemap is expected to name `om` as the page does (product defect D-1, 2026-11-14 log) | pack correction | MKT-006 changed |
| The UAT guide brought up to date with what shipped since 2026-10-29 | this edition | [02](02-UAT-GUIDE.md): UAT-E14, E15, H14 to H18, F6, A8, P1 steps 10 and 11; twelve scenarios changed |
| The wizard's policy names lose their em dash; the organisations sitemap names `om`; a device with no branch is refused in plain words and the dialog asks for one; a Hikvision push terminal's Sync History has the push wording | #727 | SET-023, SET-024, MKT-006, DEV-030 (expectations already as fixed) |
| The setup wizard's industries, profiles, shifts, leave types and allowances read in Afaan Oromoo | #729 | L10N-023 |
| The wizard proposal's "Confirm before you apply" notes follow the header language | #732 | L10N-024 |
| The wizard proposal's departments, positions and grades, and the kind of organisation in law, read in Amharic and Afaan Oromoo | #734 (open) | L10N-025 |
| **Phone punch screen (2026-11-16).** The button and the reason it cannot be pressed on the first screen at 360 × 640; location and selfie in one list, with guidance in the reader's language for a refused location or camera; one punch in flight at a time; a fix renewed once it is a minute old; a note for an account with no employee record; the old clock card and the separate location and selfie cards are gone | #770 | MOB-015 to MOB-020; MOB-001 to MOB-003, MOB-005, MOB-006, MOB-009, MOB-014, PHN-004, PHN-008 changed |
| The shift drawn as a rail with "Starts in", "so far · ends in" and "Worked" under it (no grace period); the confirmation in the place the button was, with My history and Done; "Sending N punches…" then "All punches sent." | #771 | MOB-021 to MOB-023; MOB-010, MOB-013, OFF-002 changed |
| A phone punch the server never answered: "Save on this phone" (recorded at the time of the first tap, under the same key) and "Try again"; a real refusal offers neither; the same offer after 8 seconds of a slow send; no save where offline punches are off | #773 (open) | MOB-024 to MOB-026 |
| The selfie frame is portrait, mirrored, with a face guide, the blink or turn instruction over the picture and a shutter flash | #773 (open) | MOB-027 |
| Staging a long list is done in slices: the Import screen shows "Matching people: :done of :total", keeps a list whose matching stopped and offers "Carry on", and a list still being matched refuses a commit or a decision with a 409 | #731 | STG-022 to STG-024 |
| A pulled device that read Offline or Error is pulled again by the schedule, no sooner than 15 minutes after its last attempt (or its own interval if longer); Sync All includes it and skips a terminal that only sends; "device offline" and "sync failed" notices go out at most once a day per device | #735 | DEV-045 to DEV-047; DEV-012 changed |
| A release that changes routes works without a manual `optimize`: the first request after a deploy drops a configuration or route cache older than the release, and the next scheduler tick rebuilds them | #736 | OPS-007, OPS-008; OPC-004, OPC-008 changed; 01 section 7.1 changed |
| A receipt prints an Amharic organisation name and the address its sign-in link uses; the report and statutory-schedule PDFs number their pages, and the report PDF is headed with the organisation | #737 | PRN-003 to PRN-007; PLAN-010, OUT-004 changed |
| Off-host copies work on S3 storage that refuses the SDK's default checksums (Ethio Telecom's): no screen or message changes | #738 | covered by BAK-001 and BAK-004 (client setting only, seen as a passing storage test and a copy that lands) |
| A failed job's "Retry job" and "Dismiss job" sit together at the end of its row and read as words from 640 px wide | #739 | CON-P-011 changed |
| Reports count and total every matching row, not only the newest 1,000: group totals over all rows, a rolling Period filter ("This month" to "Last fiscal year") resolved on the organisation's calendar, files and scheduled emails that state the period and say when rows were cut, only the person who saved a report may schedule it, a monthly schedule on the organisation's own month start, 20 reports a minute per person, malformed settings a 422 | #741 | REP-010 to REP-021; REP-001, REP-003, REP-006 changed |
| One actions menu on the device list and the Health Dashboard (View details, Connection, Address, Staff and clock, Manage), offered by device kind and role, with a note for a terminal that only sends; regenerating a token asks first, from the menu, the device page and the dashboard | #742 | DEV-048 to DEV-051; DEV-010 and DEV-011 gain the menu and the confirmation |
| An operator impersonating an organisation cannot change its kind of organisation in law or its pension scheme, fiscal year, Pagume rule or working days per month, by Settings or by the setup wizard's apply; the wizard's preview and a name, timezone or language correction stay open | #744 | IMP-009 to IMP-012; IMP-004 changed |
| One list of employee import columns: the template serves each column's group, kind and whether it is pay or masked, and the Import page's column guide reads it, in the template's order, with help for nationality that was missing. A refactor otherwise: nothing else a tester sees | #745 | XLS-009; IMP-E-001 changed |
| The platform console lists each organisation's kind in law beside its industry, with "Needs confirming" for an unconfirmed kind, filters the list by kind, and shows a read-only "Kind of organisation in law" card (and a scheduled change) on the organisation's page, which labels the industry "Industry" | #746 | CON-P-028 to CON-P-030; CON-P-002, CON-P-003, CON-P-019 changed |
| The employee workbook has a coloured band for each group of columns, a note on every column header, an Example sheet with two invented people (never read) and an Instructions sheet grouped the same way | #747 | XLS-005 to XLS-007; XLS-001, XLS-004 and STG-008 changed |
| A ZKTeco terminal is not sent a person number with a letter in it (recorded as "Not sent"); a terminal ETHR cannot write to keeps no commands switch; a pasted list warns of a badge number a terminal of the organisation would refuse; a device read keeps the terminal's own id as the badge number and flags one that does not fit | #748 | DEV-052 to DEV-055 |
| A staged list brings a new person in with grade, cost centre, probation end, contract, bank account and emergency contact (eleven new columns, dropdowns for contract type, grade and cost centre); a bank column needs the pay permission; the employee export carries the profile columns, never the bank; the file import route says it does not store them | #750 | XLS-008, STG-025 to STG-028, STG-050; IMP-E-001, IMP-E-010 and IMP-E-011 changed |
| A list can complete the people already here and add nobody (more fields filled, job and pay shown and left, bank account, emergency contact and contract added once, status moved through the transition), "Download to complete" on Employees, and the list filters for no department, position or gender | #751 | STG-029 to STG-035 |
| The problems of a list are a table by column (with codes), the refused lines come as a file to correct and bring back, and what happened to a list comes as a file; a person the reviewer may not open has no number in it | #752 | STG-036 to STG-039; STG-007, IDN-010 and SET-011 changed |
| After a list is committed the screen says what each attendance terminal holds (sent or waiting, not accepted, not sent for their number, people to enrol by hand with a downloadable list, people with no number or branch), and a failed send can be tried again | #753 | STG-045 to STG-049 |
| A badge's held punches are brought in a slice of about 12 seconds at a time, with Stop and Carry on and one request per badge at a time (409); the new-employee screen says when some are still waiting; one click brings in the punches held for the people a list just added | #754 | DEV-056 to DEV-060; DEV-034 changed |
| A list is read with its column names under a title (the line can be chosen), a name in three parts, a department written as a path, a text file that is not UTF-8, and a workbook of several sheets with a sheet picker | #759 | STG-040 to STG-044 |
| A list in progress can be found again: the card "Lists in progress", Open, Discard (asks first, 409 once a list is being or has been added), `?batch=` so a reload returns to it, a list that is gone is let go quietly, and a reload after a commit sends no invitations | #764 | MASS-006 to MASS-011; SET-031 |
| The Health Dashboard counts a device that has not connected yet in its own card; its "last heard" line and 24 hour counts ignore removed devices | #765 | DEV-061, DEV-066 |
| Google Drive as the fallback off-host destination: connected in the console with the owner's own Google client, its own archive key, tried after the main storage, a fallen-back copy flagged "Needs a look" | #766 | BAK-007 to BAK-015; BAK-001, BAK-002, BAK-004 changed |
| The brand palette and type reach the product: Midnight text and sidebar, Slate secondary text, ETHR Blue active row, Manrope for headings and figures, and Paper as the public site's ground (dark, high contrast and print keep their own surfaces); the ETHR mark itself did not change | #767 | UI-011, UI-012; MKT-017 |
| A dropdown menu taller than the window scrolls and its first item is no longer cut off; the device dashboard keeps three status cards a row until 1536 px | #768 | UI-013, UI-014 |
| The Health Dashboard, titled "Device health", counts what a sending terminal did (recorded, held, waiting), warns of unrecognised badges with a link to them, shows the sync figures only where ETHR pulls, and its Add Device button opens the register dialog | #769 | DEV-061 to DEV-065; DEV-013 changed |
| **First setup and invitations (2026-11-16).** In the guided setup Sign-in comes before People (server step numbers unchanged, a reload opens on the first step not done), "Invite them to sign in as soon as they are added" starts unticked there only, and invitations are sent in slices of 200 | #772 | SET-029, SET-031; MASS-002a, MASS-002b (already written in the pull request); SET-004 changed; MASS-002b changed by #776 |
| The Sign-in step's four option descriptions read in Amharic and Afaan Oromoo instead of English, and the employee number line says people without an email are activated in person (the Amharic admin guide and its screenshot follow the new order; no other user-visible change) | #775 | SET-030 |
| A daily ceiling on email invitations per organisation (20 percent of the mail cap) and in all (40 percent); what does not fit stays queued with `held_until` for 08:00 Addis Ababa of a later day; the card, the Users page and the batch answer say so; resend and reminders skip a held person | #776 | INV-014 to INV-017; INV-001, INV-002, INV-003, INV-013 and MASS-002b changed |
| A sign-in form submitted before the page hydrates no longer writes its fields into the address: every auth form says `method="post"` and its button is disabled until ready, a leaked address is cleaned on load, and a POST to the sign-in pages Laravel serves answers 303 | #777 | AUTH-040 to AUTH-042; ACT-002 checked, not changed |
| The workbook gets an optional Sign in column (yes, no or blank) that outranks the tick, with a review-step card saying what adding the list will do about signing in; a person marked no is left out of the tick, the button, the code sheet and the starting password; the column is ignored by a list that completes people | #778 | MASS-002c to MASS-002f (already written in the pull request); MASS-012 to MASS-014; MIG-001 changed (the workbook rows XLS-001, STG-008 and STG-019 are with the import drafter) |
| The Employees list says who cannot sign in yet ("No sign-in", "Invited, not activated"), `/employees?missing=sign_in` lists them, the bulk action "Give a way to sign in" sends in slices of 200, Next Steps counts them, and `POST /employees/logins` now stays inside the caller's reach | #779 | MASS-002g to MASS-002i (already written in the pull request); EMP-031, EMP-032; MASS-002h changed; EMP-016, MIG-007 and NXT-003 extended |
| A terminal that only sends is Online only when heard in the last 15 minutes, then Quiet until 24 hours, then Offline, settled when a page is read and filterable; the device page says whether it reports in when idle; a ZKTeco ADMS terminal with automatic sync off goes Offline once silent | #780 | DEV-067 to DEV-069; DEV-029 already changed |
| A tap on a phone punch button that cannot punch yet buzzes, shakes the reason, points at the row that fixes it and sends nothing; the button is disabled for real only while a punch is in flight | #781 | MOB-028 to MOB-031 |
| The pack corrected against the code, from the 2026-11-17 UAT pass: HOL-001 (the three Islamic feasts are stored estimated, and the Holidays screen draws no mark), UAT-A8 step 3 (the setup's "How you pay" never asked the pension registration number), UAT-F4 step 1 (Reconcile opens on the Gregorian month to date, not the Ethiopian month), REP-006 (a timesheet span over 31 days is cut, never a 422), MASS-002h (the Employees list pages 25 at a time) | pack correction | HOL-001, REP-006, MASS-002h changed; [02](02-UAT-GUIDE.md): UAT-A8, UAT-F4 |
| The UAT guide brought up to date with what shipped since 2026-11-14 | this edition | [02](02-UAT-GUIDE.md): UAT-A5, UAT-A8, UAT-E3, UAT-F4, UAT-H2, UAT-H6, UAT-H13, UAT-H15, UAT-H16, UAT-H18, UAT-P1 changed 2026-11-17 |
| A held badge says what the Hikvision terminal calls it, offers the employees that name could be (never assigns), carries the name into "Add as a new employee" and the downloaded list | #785 | DEV-070 to DEV-072 |
| A pulled terminal's sync interval has a floor of 5 minutes (the scheduler ticks every five), the select and the API refuse less, a device stored lower reads as 5, and the screen says "At most every :count min" with a hint that a late pull loses nothing | #788 | DEV-073 |
| A committed list's additions can be undone: the button "Undo this list's additions" on the committed screen for someone who may delete employees, a preview that names who is archived and who is kept and why, archive in slices that spare anyone used since and close an unused login, one audit entry, the second group "Lists added recently" on the card; the people a list made are recorded on each row, and for older lists worked out | #808 | STG-051 to STG-054; MASS-006, MASS-010 changed |
| SSO is offered on the sign-in page and shown as "Enabled" only when the entity ID, the SSO URL and a certificate are all set; otherwise the card reads "Not ready" and names what is missing, and a save that would leave SSO on without them is 422 | #838 | SSO-006, SSO-007; SSO-002 changed |
| The SCIM page lists the organisation's own tokens (name, prefix, created, last used, expiry) and revokes them behind a confirmation, for holders of `apikey.manage`; anyone else is told who can; a switched-off feature is said on the page | #839 | SCIM-004 to SCIM-006 |
| Payroll rules and their sidebar row follow `payroll.viewConfig` (change: `payroll.manageConfig`), not the Tenant Admin role; the four cards that save the organisation's settings need `settings.manage`; the accounting chart saves only with `payroll.manageConfig` | #841 | PAY-042, PAY-043; PAY-001, PAY-007 changed |
| The organisation's language accepts only the shipped languages (English, Amharic, Afaan Oromoo); `ti` and `so` are 422 | #851 | TEN-028 |
| Holidays marks estimated dates "Estimated" and warns, within 90 days of the last one-time holiday, that the next year's are missing | #852 | HOL-006, HOL-007; HOL-001 changed |
| Notification templates take an Afaan Oromoo subject and body; a reader gets their own language's text before English; default names in sentence case and no em dash in any subject | #853 | NOT-008 to NOT-010 |
| The SSO URL must be https; the sign-out URL and the attribute mapping, which nothing read, are no longer accepted | #856 | SSO-008 |
| The Security tab gains Password rules (8 to 128, four switches), Activation codes (1 to 72 hours) and Sign-in methods, each saved on its own and audited | #857 | PWD-016, ACT-014, AUTH-043 |
| `?tab=` is written back to the address when a tab is chosen, so a tab can be linked, survives a reload and Back leaves the page in one step | #861 | UI-015 |
| Every settings page, and the General tab's Branding, Security and SSO tabs, is found from the command palette, filtered by permission, in all three languages | #864 | UI-016 |
| Settings forms warn before the browser closes, reloads or leaves the page with an unsaved change (not for an in-app link), and one hidden status line announces "Settings saved" or the reason a save failed | #865 | UI-017, UI-018; UI-005 changed |
| `GET /navigation/badges` draws the sidebar and tab bar counts instead of the whole manager dashboard; a count the person may not see is `null` | #866 | UI-019 |
| Settings sub-pages read "Admin › Settings › page"; British spelling in route text and sidebar; "Not set" for an empty username; the Users search and each exit-checklist checkbox have names; General's card titles are h2 | #872 | UI-020 |

**Not in the pack on 2026-11-10, on purpose.** Work that had no pull request that day (three
pieces in local worktrees and one pushed branch) has no case: it can still change before anyone
tests it. Cases are written when each reaches `main`; `scripts/qa-pack-coverage.sh` will list
them then.

## 3. Approach

Testing runs in four layers, cheapest first. A layer that fails stops the next one.

| Layer | What | Who | Time |
|---|---|---|---|
| **L0 Pre-production** | CI must be green on the release commit: `./scripts/gates.sh` (backend, frontend, docs, API contract) and the MariaDB gate. The automated Playwright suite (`src/e2e/`) may also be pointed at the local production rehearsal (`scripts/local-production/up.sh`, port 8081). Since #688 the gates also run the attendance-to-payslip journeys (`./scripts/gates.sh e2e-attendance`) and the punch race test, which seed and write and never run on production | Developer | Before deploy |
| **L1 Smoke** | Release identity, health, redirects, sign-in per role, one read per module. Read-only | Tester | 30 min, after every deploy |
| **L2 Functional E2E** | The cases in 03 to 08, in the QA organisations | Tester | 3 to 5 days for a full pass; changed areas only for a small release |
| **L3 Non-functional** | Security, isolation, accessibility, localisation, responsive, offline, timings ([09](09-NON-FUNCTIONAL.md)) | Tester | 1 to 2 days |
| **L4 UAT** | Business users run the persona scenarios in [02](02-UAT-GUIDE.md) and sign off | Owner and named business users | 1 to 2 days |

**Regression selection for a small release.** Run L1 in full. Then run every P1 case of every module
the release notes mention, plus all of [09, section 2](09-NON-FUNCTIONAL.md#2-tenant-isolation) (tenant
isolation), which is run on every release whatever changed.

**Automated support.** The Playwright suite in `src/e2e/` can run against production only with
`BASE_URL`, `API_URL`, `PLATFORM_BASE_URL` and the role accounts overridden to QA organisation
accounts (`src/e2e/helpers.ts`). Its defaults are demo accounts that do not exist on production.
Run only read-only specs there (`auth`, `marketing`, `accessibility`, `responsive`,
`theme-switching`, `amharic-layout`, `offline`) unless the owner agrees otherwise, and run them with
`workers: 1` (the default) so rate limits are not tripped.

**On production itself, use the production suite instead** (added 2026-11-09): `npm run
test:e2e:production` in `src/` runs the release smoke checklist's scriptable rows (S-01, S-02, S-04
to S-11, S-13) against `https://www.ethr.et` and the QA organisation. It never signs in (a person
saves each persona's session, MFA included), refuses any organisation that is not a QA one, and
aborts every state-changing API call before it leaves the browser, with service workers blocked so
the app's own offline replay cannot send one either. Claude Code can run the read-only cases of 03
to 09 through the Playwright MCP server with the same guard. **Claude Code can also drive the
tester's Chrome, which has no guard:** that channel is for public pages, for Mode W sessions the
owner has agreed to, and for cases where a person must act mid-way, in a Chrome profile kept for QA
and never as PA. What each may run, and what stays with the tester, is in
[11](11-CLAUDE-CODE-AND-PLAYWRIGHT.md). A green scripted run is L1 evidence only: it does not
replace the sign-in, isolation or phone cases.

**Attendance accuracy** is measured apart from the E2E cases. File [12](12-ATTENDANCE-ACCURACY.md) describes it: hand-typed golden cases run through the engine by `./scripts/gates.sh accuracy` on any machine with no server, against the rule register [ATTENDANCE-RULES.md](../ATTENDANCE-RULES.md). Those cases were typed from the expected values in 05 and 07, and a change to an expected value there is a change to a golden case.

## 4. Environments

| Environment | Address | Use |
|---|---|---|
| Production, public site | `https://www.ethr.et` (the apex `https://ethr.et` redirects here) | Marketing pages, `/news`, organisation entry pages `/{slug}` |
| Production, organisation address | One of: `https://www.ethr.et/{slug}`, `https://{slug}.ethr.et`, or a verified custom domain. The console shows which one each organisation uses | Every tenant test |
| Production, platform console | `https://admin.ethr.et` | Console tests, platform operator only |
| Production, API | `https://<organisation address>/api/v1/...` | API-level checks with a browser's developer tools or `curl` |
| Health | `GET https://www.ethr.et/api/v1/health` | Health of database, cache, queue, storage, scheduler and mail |
| Release identity | `GET https://www.ethr.et/release.json`, or `scripts/release-status.sh https://www.ethr.et` from a checkout | Which commit is live |
| Local production rehearsal | `http://localhost:8081` (`scripts/local-production/up.sh`) | Destructive or high-volume cases that are not allowed on production |

**Facts about production that change expected results:**

- **Uploads above about 2 MB fail on production.** The host's PHP limits are 2 MB per file and 8 MB
  per request, and cannot be raised from the panel. The application knows the limit: forms shrink
  photos in the browser and refuse larger files with a message naming both sizes. A file over the
  limit being **refused clearly** is a pass; a file being refused with a raw server error, or
  appearing to save and then vanishing, is a defect.
- **There is no background worker.** Queued work (payroll calculation, emails, notifications,
  reports, device pulls) runs when the scheduler caller fires (every 5 minutes) or when traffic
  drains the queue. Allow **up to 10 minutes** before declaring an asynchronous result missing.
  `/api/v1/health` shows the last drain under `queue_detail`.
- **There is no live push.** Notifications appear by polling (about every 30 seconds). Reload before
  declaring one missing.
- **Mail works through a pinned certificate.** `/api/v1/health` shows `mail_detail`. A missing email
  is first checked there.
- **SMS** goes through the gateway configured in the console. Every SMS is real and billed; there is a
  daily cap.

## 5. Test accounts and personas

The owner creates these in the designated QA organisation before testing and hands the credentials
over privately. They never appear in this pack, a defect or a log.

| Persona | Role | Linked employee | Used for |
|---|---|---|---|
| **TA** | `tenant_admin` | Yes (employee record linked) | Settings, devices, payroll approval, API keys, webhooks, billing, deletions |
| **TA2** | `tenant_admin` | Yes | Second approver: payroll maker-checker, self-approval refusals |
| **HR** | `hr_admin` | Yes | People, attendance management, leave types, announcements, user invitations |
| **FIN** | `finance_admin` | Yes | Payroll processing, loans, cost sharing |
| **DA** | `dept_admin` | Yes, in department D1 | Department reach |
| **SUP** | `supervisor` | Yes; EMP and EMP2 report to SUP | Team approvals, team attendance |
| **EMP** | `employee` | Yes, reports to SUP, department D1, branch B1 | Self-service |
| **EMP2** | `employee` | Yes, reports to SUP, department D2 | Reach and isolation within the organisation |
| **EMP3** | `employee` | Yes, no supervisor, department D2 | Supervisor reach negative tests |
| **PA** | `super_admin` on the platform | No | Platform console. Operated by the owner or a delegate with console MFA |

Everyone with an admin role must have an authenticator app ready (MFA), and PA must have MFA set
up, because the console refuses changes without it.

### 5.1 Organisations

| Organisation | Purpose | Allowed |
|---|---|---|
| **QA Audit** (`qa-audit`) | Primary write organisation for this plan | Read and write |
| **Syntax** (`syntax`) | Standing QA organisation used for post-deploy checks | Read and write, coordinate with the owner, it holds standing data |
| **QA Isolation** (a second organisation, registered for this plan with a `uat-` prefix, for example `uat-iso-2610`) | The "other tenant" for isolation tests, so that no real customer is ever touched | Read and write; delete it through the console when testing ends |
| Any other organisation | Real customers | Public pages only (`/{slug}` entry page, `/news`). **Never sign in or change anything** |

The plan's tenant isolation cases ([09, section 2](09-NON-FUNCTIONAL.md#2-tenant-isolation)) are always
run between QA Audit and QA Isolation, never against a customer.

### 5.2 Plan (subscription) states needed

Plan gates are tested by changing the QA Isolation organisation's plan, not QA Audit's, so that the
main data set is not affected. A trial organisation has every feature, so plan-gate refusals are
only visible once an organisation is on a paid or free plan and out of trial. The console operator
(PA) changes plans and statuses on request.

## 6. Test data

Set up once in QA Audit, before the functional pass ([04, section 1](04-E2E-PEOPLE-AND-ORGANISATION.md)
builds it step by step):

| Item | Value |
|---|---|
| Branches | B1 "QA Head Office" with coordinates and a 200 m geofence; B2 "QA Branch 2" |
| Departments | D1 "QA Operations", D2 "QA Finance"; DA is in D1 |
| Positions, grades | P1 "QA Officer"; grade G1 with salary steps 1 to 3 |
| Shifts | S1 "QA Day" 08:30 to 17:30, grace 15, early departure 15, Monday to Friday; S2 "QA Night" 22:00 to 06:00 crossing midnight |
| Leave types | The defaults from the setup wizard (annual 16 days, sick 30, maternity 120, paternity 3 and so on) |
| Holidays | Auto-detected for the current year |
| Employees | The persona employees above, plus E-PAY-1 to E-PAY-8 with the golden-payslip salaries in [07, section 2](07-E2E-PAYROLL.md#2-golden-payslips); E-REC-1 (basic 6,600.00) and E-LATE-1 to E-LATE-3 (basic 8,800.00) for [07, sections 8 and 9](07-E2E-PAYROLL.md#8-attendance-reconciliation-before-payroll); E-NC, with no email and no phone (EMP-014); E-PH, with a phone and no email (EMP-015) |
| Work site | "QA-Site North" at `9.0300, 38.7400`, radius 200 m, open to EMP2 and D1 (PLACE-001) |
| Test files | A CSV employee import of 5 rows; an attendance import of 5 rows; a 1.4 MB JPEG; a 2.5 MB PDF; a 3 MB JPEG; a `.exe` renamed to `.pdf`; a 960 px and a 600 px wide JPEG; an Amharic CSV saved as UTF-8 with a byte order mark |

File 03 needs four more items (a login shared across QA Audit and QA Isolation, a sub-unit under each
of D1 and D2, MFA on EMP3, a `uat-` organisation holding an unpaid invoice); its *Extra test data*
table lists them with the cases that use them. File 07 adds E-PAY-9 (golden G8), E-PAY-10, E-SICK-1 and
E-SICK-2 in its own *Extra test data* table, and file 04 a fresh `uat-setup-<date>` organisation, spreadsheet
people lists and a custom role "QA Pay-less HR" in its.

**Naming rule.** Everything a tester creates carries the prefix `QA-` (people, branches, announcements)
or `uat-` (organisations, slugs), so it can be told apart and cleaned up.

**Money figures.** Payroll in QA Audit produces real-looking figures. Mark every run "QA" in its
notes, and never send its bank file anywhere.

## 7. Entry and exit criteria

### 7.1 Entry (before L1 starts)

- The release is tagged and `release.json` on production names the expected commit.
- The release steps for that release have been run (migrate, and seeders when the release notes say
  so; `optimize` is no longer a step since #736, because the first request after a deploy drops a
  stale configuration or route cache and the next scheduler tick rebuilds it, OPS-007). A new route
  still answering 404 while old routes answer 401 after the first request following the deploy and
  one scheduler tick means a step did not run or the sweep did not act; report it to the owner
  before going further.
- `/api/v1/health` reports healthy, `queue_detail` shows a scheduler heartbeat less than 15
  minutes old, and `schema_detail.pending_migrations` is `0`.
- The QA accounts and organisations in section 5 exist and the tester has their credentials.
- CI was green on the release commit (L0).

### 7.2 Exit (release accepted)

- L1 smoke: 100 percent pass.
- No open **S1** defect. No open **S2** defect without a written owner decision.
- Every P1 case of the changed modules passed; overall P1 pass rate 100 percent, P2 at least 95
  percent, with every failure logged.
- Tenant isolation section passed in full.
- UAT signed by the owner and at least one business user per persona that the release touches
  ([02, section 9](02-UAT-GUIDE.md#9-sign-off)).
- Test data cleaned up (section 12).

### 7.3 Suspension and resumption

Stop testing and tell the owner at once when:

- data from a real customer organisation is visible anywhere in a QA session (S1);
- `/api/v1/health` reports a core service `unhealthy` or the site answers 500 everywhere;
- payroll figures are wrong in a way that could reach a real payslip;
- a test caused messages to be sent to real people who are not testers.

Resume when the owner confirms the cause is understood. Re-run L1 first.

## 8. Severity and priority

| Severity | Definition | Examples |
|---|---|---|
| **S1 Critical** | Data of one organisation visible to another; money calculated wrongly; data loss; sign-in impossible for a role; security control missing | Payslip net pay wrong; another tenant's employee found by search; MFA can be skipped |
| **S2 Major** | A main flow fails or gives a wrong result with no reasonable workaround | Leave approval does not update the balance; attendance status wrong; import silently skips rows |
| **S3 Minor** | A flow works with a workaround, or a secondary feature fails | Filter does not apply; export column misnamed; raw translation key shown |
| **S4 Cosmetic** | Look and wording | Misalignment; truncated Amharic label; dark-mode contrast |

Priority (P1 to P3) on a test case says how important it is to run. Severity on a defect says how
bad the failure is. A P3 case can find an S1 defect.

## 9. Production safety rules

These are not optional. A breach of rule 1 or 2 is itself an incident.

1. **Write only in QA Audit, Syntax and the `uat-` organisations.** Before every write, read the
   organisation name in the header.
2. **Never sign in to, impersonate or change a customer organisation.** PA must not use
   impersonation on any organisation other than the QA ones.
3. **Secrets stay out of everything you write.** No passwords, tokens, API keys, webhook secrets, kiosk
   tokens, MFA codes or reset links in defects, logs, screenshots or chat. Blur them in screenshots.
4. **Outside effects (Mode X) need the owner's go-ahead for that session:** SMS sends and gateway
   tests, emails to addresses outside the test team, webhook tests to outside URLs, invoices,
   data exports, tenant delete and restore, backups.
5. **Use only addresses and phone numbers the test team controls** for invitations, sign-in codes,
   password resets, digests and scheduled reports.
6. **Mind the rate limits.** Five failed sign-ins in a minute for one identifier, at one organisation,
   from one address, block it until a minute after the first failure; ten in fifteen minutes lock it
   until fifteen minutes after the first. A phone number counts once however it is written. Five
   wrong authenticator codes or sign-in codes lock that account for fifteen minutes from the first,
   from any address ([09, section 3](09-NON-FUNCTIONAL.md#3-rate-limits)). Two payroll runs per hour per organisation. Five imports per
   hour per organisation. Plan negative tests so they do not lock the accounts you need next.
7. **Do not try to break the host.** No load tests, no scanners, no large-file floods. Performance
   checks are single requests.
8. **Never approve a payroll run, issue a letter or close a case for a real employee.** QA Audit
   holds only test people.
9. **Leave what you find.** Do not delete production data you did not create, including other
   testers' data, without asking.
10. **The host's firewall bans your address after a few refused requests.** A request it refuses
    (a secret path such as `/.env`, or a `POST` with no body) gets an HTML 403 from the server, and
    a handful of those within minutes closes ports 80 and 443 to your address for about ten minutes
    (measured 2026-10-09, and twice in the 2026-10-28 pass). Everyone behind the same office address
    is locked out with you. Send every `POST` with a body (`--data ''`), run the secret-path probes
    (S-05, SEC-004) at most three in ten minutes, and when the site stops answering, check it from
    outside (for example `check-host.net`) before recording an outage. A tool that fetches from
    your own machine, including Claude Code's web fetch, is not an outside check.

## 10. Defect management

- Log every failure in the project's issue tracker (GitHub Issues on `syntax-ict/Ethr.et`, label
  `qa-production`) with the template in [10, section 1](10-TEMPLATES-AND-REFERENCE.md#1-defect-report-template).
- One defect per root symptom. Quote the case ID, the release tag, the organisation, the persona, the
  language and the time in EAT (UTC+3).
- Attach the API response for an API-visible failure: the status, and the problem JSON body
  (`type`, `title`, `status`, `detail`). Remove cookies and tokens first.
- S1 defects are also reported to the owner directly, at once, not only in the tracker.
- A fix is verified on production after the next release, with the original case, and the defect is
  closed only then.

## 11. Schedule (full pass)

| Day | Work |
|---|---|
| 0 | Entry checks, account handover, test data set-up ([04, section 1](04-E2E-PEOPLE-AND-ORGANISATION.md)) |
| 1 | L1 smoke; 03 (auth, tenancy, access) |
| 2 | 04 (people), 06 (leave and approvals) |
| 3 | 05 (attendance), started on day 1 so there is real attendance history |
| 4 | 07 (payroll), using the attendance and leave from days 1 to 3 |
| 5 | 08 (communication, integrations, console); 09 (non-functional) |
| 6 | Re-tests, UAT with business users ([02](02-UAT-GUIDE.md)), sign-off, clean-up |

Attendance and leave need time to pass: start check-ins on day 1 so that the payroll period on day 4
has worked days, lateness, an absence and an approved leave to calculate.

## 12. Clean-up

At the end of the pass:

- Void QA payroll runs that will not be kept, with the reason "QA".
- End or cancel test loans and cost-sharing obligations.
- Revoke test API keys, delete test webhooks, deactivate test kiosk sessions.
- Unpublish test announcements and vacancies, or mark them internal.
- Delete the `uat-` organisations through the console (cancel, then delete with a reason; no typed
  address or authenticator code is asked).
- Set "Registered phone" back to Off, delete the `ethr.et` passkeys from every test phone's password
  manager, and end test phone exemptions (05 section 15).
- Set reconciliation to Off and lateness deductions off (07 sections 8 and 9); remove branch rules and
  work sites made for the pass; set test employees back to "At their branch".
- Cancel scheduled personnel changes left pending (LIFE-011); withdraw live activation codes (ACT-007).
- Keep QA Audit, Syntax and QA Isolation off "Trusted by" and out of search (LAND-007).
- Withdraw photo consent on test accounts if the photo tests are finished.
- Record what was left in QA Audit on purpose, in the execution log.

## 13. Deliverables

| Deliverable | Where |
|---|---|
| Execution log (every case: pass, fail, blocked, not run) | [10, section 2](10-TEMPLATES-AND-REFERENCE.md#2-execution-log) format, one file per release |
| Defects | Issue tracker, label `qa-production` |
| Test summary report | `docs/audit/QA-PRODUCTION-YYYY-MM-DD.md`, in the format of the earlier reports in that folder: method, what passed, findings with severity, cause where known |
| UAT sign-off | [02, section 9](02-UAT-GUIDE.md#9-sign-off), signed copy kept by the owner |

## 14. Risks

| Risk | Effect | Mitigation |
|---|---|---|
| A test writes into a customer organisation | Data damage, trust | Rule 9.1; read the header before writing; isolation tests only between QA organisations |
| Queue delay mistaken for a defect | False defects | Wait up to 10 minutes; read `queue_detail` in `/health` |
| Upload limit on the host | Document and cover tests fail | Expect a clear refusal above 2 MB, not a failure |
| Rate limits lock test accounts | Lost time | Run negative sign-in tests last, on a spare account |
| Payroll figures differ from the accountant's | Wrong pay | Golden payslips in [07](07-E2E-PAYROLL.md); tax ladder confirmed by a tax adviser before the first real run (owner action) |
| MFA devices unavailable | Admin cases blocked | Admins enrol on day 0; the tenant admin can reset MFA for a test account |
| The release steps were not run | New features 404 | Entry criterion 7.1 |
| A paid run cannot be voided | Its period can never be run again in QA Audit | Record payment only on the last run of a pass (PAID-001), and use new periods next time |
| QA organisations are public by default | QA names under "Trusted by" and in search results | LAND-007 before the pass |
| The bulk resend emails every invited login | Invitations reach people outside the team | Run INV-002 on QA Audit only, after INV-001 shows only team addresses |
| A merged change is not yet deployed | Cases fail for a feature that is not live | Check `/release.json` against section 2.3 first; record Blocked |

## 15. Accuracy testing and what each kind of testing certifies

This pack tests four different things. They use different evidence and give different verdicts. Do not read one as another.

### 15.1 The four scopes

| Scope | Covers | Evidence | Verdict recorded in |
|---|---|---|---|
| A. Calculation accuracy | Attendance, payroll, leave, calendar, restated figures | The accuracy session ([15](15-ACCURACY-SESSION.md)) | `docs/audit/ACCURACY-REPORT-<date>.md` |
| B. Application functional testing | Every screen and flow | Files [03](03-E2E-AUTH-TENANCY-ACCESS.md) to [08](08-E2E-COMMUNICATION-INTEGRATIONS-CONSOLE.md), the execution log in [10](10-TEMPLATES-AND-REFERENCE.md#2-execution-log), `docs/audit/QA-PRODUCTION-*-log.md` | The latest QA production log |
| C. Security and tenant isolation | Access, isolation, rate limits, dependencies | File [09](09-NON-FUNCTIONAL.md), `CrossTenantRouteSweepTest`, `TenantScopeBypassInventoryTest`, `./scripts/gates.sh security`, [SECURITY.md](../../SECURITY.md) | The latest security review in `docs/audit/` |
| D. Real-world operational acceptance | People and hardware in use | UAT sign-off ([02, section 9](02-UAT-GUIDE.md#9-sign-off)), a backtest on signed figures, an on-site soak | The UAT sign-off sheet |

The rule:

- Passing one scope says nothing about another. A clean functional pass does not show the payroll is right, and a correct payroll does not show tenants are isolated.
- ETHR is never declared certified because the calculation engines pass.
- An engine with an open legal or accounting ruling is "not certified", whatever its tests say. A test can only check the engine against a rule someone has decided.

### 15.2 Strategy, ranked by the cost of being wrong

Status is what exists in the repository on 2026-11-28. "Not built yet" means no file, no test and no script.

| Engine | Risk if wrong | Technique that applies | Status today |
|---|---|---|---|
| Attendance | High: wrong status, late and overtime minutes feed pay | Rule register, hand-valued golden cases, independent oracle | Built: [ATTENDANCE-RULES.md](../ATTENDANCE-RULES.md), golden cases, an independent oracle, `./scripts/gates.sh accuracy` ([12](12-ATTENDANCE-ACCURACY.md)), and the only generated run so far: seeded months compared with the oracle, with properties over them. Mutation testing has a manual job that has never run. Displayed figures and a backtest are not built yet |
| Payroll net pay and overtime pay | High: employees paid wrongly, tax and pension filed wrongly | Rule register, golden payslips, oracle, properties | Built: the rule register ([PAYROLL-RULES.md](../payroll/PAYROLL-RULES.md)) and 103 hand-valued case entries (90 compared in full, 13 on Undecided rules compared except the fields the oracle withholds) run through the engine's preview or its process and approve, an independent oracle in whole cents and a three-way vote, run by `./scripts/gates.sh accuracy` ([13](13-PAYROLL-ACCURACY.md)). The engine conforms to the register on those designed cases. Of the 89 rules they cite, 37 are Implemented, so agreement there shows consistency with what the code does, not that it is right; `days_in_period` and `days_employed` are not compared against the engine. Also the 8 golden payslips in `api/tests/Feature/Payroll/PayrollGoldenPayslipsTest.php` and 15 tax points in `api/tests/Feature/Payroll/TaxCalculatorTest.php`. The restated payslip, bank file and schedules are checked ([14, section 8](14-LEAVE-CALENDAR-AND-RESTATED-FIGURES.md#8-restated-figures)). A generated payroll run, mutation testing and a backtest against the accountant's signed payslips are not built or not run yet |
| Leave entitlement, accrual and day counting | High: balances and paid leave wrong | Rule register, hand-valued cases | Built: the register ([LEAVE-RULES.md](../LEAVE-RULES.md)), 131 hand-valued cases (97 asserted, 27 typed and skipped until HR or counsel sign the expected value, 7 on Undecided rules) and five seeded properties, run by `./scripts/gates.sh accuracy` ([14, section 7](14-LEAVE-CALENDAR-AND-RESTATED-FIGURES.md#7-leave)). Agreement on Implemented rules shows consistency with the code, not that it is right. Leave is not signed off until the signed reference exists. No oracle is planned: a signed reference replaces it |
| Ethiopian calendar and clock | Medium: a wrong date shifts periods and holidays | Shared reference table, compared across both implementations | Built: a table of every Ethiopian month start from 1900 to 2100, counted by a third implementation that moves one day at a time, against which the PHP class and the TypeScript module are each compared on every day, plus 28 anchors and a clock round trip ([14, sections 2 to 6](14-LEAVE-CALENDAR-AND-RESTATED-FIGURES.md#2-calendar-rules)). They also keep their own reference pairs (`api/tests/Unit/EthiopianCalendarTest.php`, `src/src/test/ethiopian-calendar.test.ts`). Holidays that follow the Hijri calendar and Orthodox Easter are not checked |
| Restated figures: bank file, payslip PDF, timesheet exports, screens | High: the figure a person reads or a bank pays is not the figure the engine made | Reconciliation properties | Built: the payslip PDF, the timesheet grid, workbook and PDF, the bank file and the schedules are read back and held against the engine's own figures (`api/tests/Accuracy/Restated/`, [14, section 8](14-LEAVE-CALENDAR-AND-RESTATED-FIGURES.md#8-restated-figures)). One difference is recorded: the timesheet grand total of worked hours is 0.1 higher than the ledger gives in the grid, the workbook and the PDF. The screens are not checked in a browser |
| Idempotency and concurrency, all engines | High: a repeated or racing request pays or credits twice | Repeat and race tests that read the end state back | Built: `api/tests/Feature/Idempotency/` and `api/tests/Concurrency/IdempotencyRaceTest.php` ([15, section 8](15-ACCURACY-SESSION.md#8-idempotency-and-concurrency)). Two races are recorded as engine defects and not fixed: two payroll job handles double a run's entries, and two accrual runs credit leave twice. Nine items are recorded in all |
| Test strength: mutation testing | The tests pass while the engine is wrong | Deliberate faults in the calculation core | The manual job `.github/workflows/mutation.yml` and `./scripts/gates.sh mutation` exist. The first full run of the accuracy suite was 2026-11-30: seven of eight groups measured, printed scores 47.71% to 99.52%, `payroll-parts` not measured; scores and every survivor in [MUTATION-RUN-2026-11-30.md](../audit/MUTATION-RUN-2026-11-30.md) |
| Severance, notice, final settlement | Not applicable yet | None | Not built in the product. Out of scope until it is |

### 15.3 The method

| Technique | What it answers |
|---|---|
| Rule register as the test basis | What is the engine supposed to do, in which rule, and has anyone decided it? |
| Hand-valued golden cases, by boundary value analysis and decision tables | Does the engine give the value a person worked out by hand at each edge of each rule? |
| Independent oracle, and three-way agreement (hand value, engine, oracle) | When the engine and a hand value disagree, which of the three is wrong? |
| Seeded generated runs | Do the engine and the oracle agree on many inputs nobody typed? |
| Metamorphic, reconciliation and idempotency properties | Does the answer stay the same when the same facts arrive in another order, twice, or by another channel, and do the parts add up to the whole? |
| Mutation testing | Would the tests notice if the engine were deliberately made wrong? |
| Displayed-figures and read-only production checks | Does each screen and file show the figure the engine made? |
| Backtest against an outside truth (HR's signed sheet, the accountant's signed payslips) | Does the engine agree with what a responsible person signed for real people and days? |
| Session-based testing: charters, timeboxes and a session sheet | What did a person find while exploring, in a set time, and what was left unexamined? |

### 15.4 What a number may claim

- A confidence bound is given only for a backtest on real days, and only for the organisation and period sampled.
- A generated run reports the number of cases, the seed, the disagreements, the input distribution and how to reproduce it. It gives no interval.
- Boundary cases are a count. "79 of 79 passed" is a count of listed cases, not a rate.
- No generated figure is called real-world accuracy.
