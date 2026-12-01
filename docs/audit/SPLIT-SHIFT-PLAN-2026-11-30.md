# Two-segment shifts: plan (2026-11-30)

Step 1 of the owner's cycle (Opus plan). Sonnet implements; Opus reviews.

## The question

A shift has one start, one end and one fixed `break_minutes`. A day worked 08:00-12:00 and 14:00-18:00 with an unpaid gap cannot be stated: the gap has to be faked as a break (capped at 180 by `ShiftRules`), the midday return is never rated, and a gap over `AttendanceRules::MAX_BREAK_MINUTES` breaks the rejoin rule (#794, #796) so the day becomes two records and a conflict.

## Decision: two nullable columns, not a table

`shifts.split_out_time` and `shifts.split_in_time`, both `TIME NULL`: the end of the first segment and the start of the second. Both null is today's shift, exactly.

Why not a `shift_segments` table:

- The ask is two segments. ZKBio Time and HikCentral allow more, but no organisation has asked, and the third segment is where most of their complexity lives.
- Every punch already has the shift loaded (`->with('shift')` in the engine). Columns add no query and no N+1 on timesheets and payroll; a table adds a relation that every one of those reads would have to eager-load, and a missed eager-load is a strict-mode 500.
- A table is a new tenant-owned model: a new `BelongsToTenant` surface, a cross-tenant sweep fixture, a contract shape. Columns inherit the shift's isolation.
- Moving to a table later is a mechanical migration (two columns become two rows). Nothing here forecloses it.

## Semantics (all on `Shift`, so every consumer asks one place)

- `isSplit()`: both columns set.
- `segmentsOn($date, $zone)`: list of `[start, end]` instants. One element for a plain shift (equals `windowOn`), two for a split shift. Midnight crossing is worked out from the whole window, as today.
- `gapMinutesOn($date, $zone)`: `split_in - split_out`, 0 for a plain shift.
- `windowOn()` is UNCHANGED: still first start to last end. Overtime, auto check-out, the close-after-shift-end bound, the matcher and device silence keep reading it.
- `scheduledMinutesOn()`: window - `break_minutes` - gap. For a plain shift gap is 0, so the figure is unchanged.
- Validation (`ShiftRules`): both or neither; `start < split_out < split_in < end` along the shift's own day (a night shift compares on the unrolled clock); each segment at least 30 minutes; `break_minutes` stays allowed (a tea break inside a segment) and keeps its 180 cap.

## Revision 2 (same day), after reading `processCheckIn`, `processCheckOut`, `reclassify`, `calculateStatus` and `SplitDayJoiner`

The first draft assumed a split day is always one record. It is not: a payroll-locked day, a return at or after the shift's end, a missed punch on an undirected terminal, and a manual or imported entry all leave two records, and payroll pays both (`Payroll/OverlappingAttendance`). Five rules changed so that one record and two records give the same figures:

- **R1. The gap is deducted only where the record spans it.** The deduction is clipped to the record's own check-in to check-out. Two records 08:00-12:00 and 14:00-18:00 deduct no gap (neither spans it); one record 08:00-18:00 deducts 120. The first draft would have deducted it from each record.
- **R2. A check-in is rated against the segment it arrives in.** `ShiftMatcher::calculateStatus` and `lateMinutes()` use `split_in` when the check-in is at or after `split_out`. The first draft left a second record's 14:00 check-in six hours late against 08:00. A person who works only the afternoon is on time or late against 14:00; the missed morning shows as worked below scheduled, not as lateness. This is a ruling the owner may overturn; it is listed in the PR.
- **R3. Early minutes are the scheduled work left after the check-out**: the sum of each segment's part after it. Out at 11:00 is 300, at 12:00 or 13:00 is 240, at 17:00 is 60. The first draft's "subtract the gap at or before `split_out`" was wrong for a check-out inside the gap. Plain shift: one segment, so the figure is today's.
- **R4. The midday check-out does not tell the person they left six hours early.** On a split shift a check-out from `split_out - early_departure_minutes` up to `split_in` answers plain `CHECKED_OUT`. The status is still rated as today (early leave, which is true if they never return; the rejoin reclassifies it, as it does now).
- **R5. The rejoin limit grows only by the part of the absence inside the gap window**: allowed = 180 + overlap of (check-out to return) with (`split_out` to `split_in`). The first draft added the whole gap to every absence, so out at 08:30 and back at 13:30 would have rejoined.

Also found: `SplitDayJoiner` (the Conflicts page's "Join split days") has no gap limit and writes the same `breaks` entries as the rejoin, so it needs no change and a joined day is computed by R1 like a rejoined one; a test pins it. `MyShiftService` returns `start_time` and `end_time` only and gains the two split fields.

Where an item below disagrees with R1 to R5, R1 to R5 win.

## Revision 3 (same day)

A second read, looking for what the consumer list missed and for places the plan trusted itself.

- **The consumer list was built by grep and was incomplete.** `Console/Commands/AutoCheckoutCommand` closes an open record at the shift's end and appears in no earlier table: it works the end out for itself and matched none of the patterns searched. It needs no change (a split shift still ends at its last segment's end), but it proves the method leaks. Before the engine is touched, the implementer lists every read of `start_time`, `end_time` and `break_minutes` again, across `api/app` (commands and jobs included), `api/resources/views` (PDF and mail templates, never searched), `api/database/seeders`, `api/lang`, `src/src` and `docs/`, and writes each hit and its decision into this file. A hit with no decision blocks the PR.
- **`ShiftMatcher::forPunch` checked.** It picks the shift by the person's assignment for the date, not by which start time is nearest the punch, so an afternoon check-in cannot be matched to a different shift. No change beyond R2.
- **The oracle stays independent.** The accuracy programme's oracle is written from the register alone. The split rules go into `docs/ATTENDANCE-RULES.md` first; the oracle's split-shift part is then written by a separate agent that is given the register text and not the engine diff. A disagreement goes to `findings.php`, as the programme requires; neither side is bent to match.
- **Working through the gap is not paid, and that needs the owner's eye.** By R1 a person in at 08:00 and out at 18:00 with no midday punches is paid 480, whether they rested or worked. That is what "unpaid by definition" means, and it is also what a forgotten pair of midday punches looks like. The PR lists it as a ruling to accept or correct, next to R2's afternoon-only ruling. Paying such time would go through an overtime request, not the engine.
- **A patch is validated against the saved shift.** `PUT /shifts/{id}` may send only `end_time`; the split rule (`start < split_out < split_in < end`) is checked on the merged result, or a changed end could leave a saved second segment outside the shift. A test sends each field alone.
- **Clearing the segment is guarded like setting it.** Both are refused once the shift has attendance, since either rewrites worked minutes.
- **The phone and kiosk after the midday check-out.** Between the midday out and the return, the punch screen must offer check in, not "day complete". The rejoin of #794 already needed this for a lunch; a frontend test pins it for a split shift, and the day strip shows the second segment's start as the next expected punch.
- **Mutation testing.** The new `Shift` methods are covered by the `shifts` group's class list in `scripts/gates.sh` when `Shift` is already in it; if it is not, it is added. The owner starts mutation runs, so the PR only says which group now covers the change.
- **Out of scope, named so it is not assumed done:** a reminder to check in for the second segment; more than two segments; a per-segment grace; changing how a plain shift's lunch shows as early leave until the return (it does today, since #794, and a split shift keeps that behaviour by R4).

## The engine

1. **Worked minutes** (`AttendanceRecord::workedMinutes`): plain shift unchanged (span - `break_minutes`). Split shift only: span - `break_minutes` - the length of the **union** of the scheduled gap with every recorded absence (a `breaks` out to in pair) that overlaps it. Not max(scheduled, measured): out 11:30 and back 13:45 is 210 + 240 = 450 worked, where max gives 465. A day punched only in and out (08:00 / 18:00) still loses the scheduled gap. This is the split-shift reading of "a measured gap is stored, not paid": on a split shift a measured absence around the gap does reduce pay, and the PR says so plainly. Absences that do not touch the gap (a tea break) stay covered by `break_minutes`, as on a plain shift.
2. **Rejoin** (`rejoinTarget`): the allowed gap becomes `MAX_BREAK_MINUTES + gapMinutes`. For a plain shift that is 180, exactly today's rule. A split shift's afternoon return rejoins the morning's record, so the day stays one record and one row for payroll.
3. **Late return**: a new `Shift`-aware `lateReturnMinutes(record)`: the first recorded `in` after the gap opens, minus `split_in`, measured from `split_in` with no grace subtracted (back at 14:30 with grace 10 is 30 late, as arrival lateness is measured from the start). Grace decides only the status, as for arrival. 0 for a plain shift. The rating lives where status is computed (the classify / reclassify path), not only in `rejoinDay`, so a correction or a later reclassify keeps it: a PRESENT record whose return is past `split_in + grace` is LATE. `lateMinutes()` returns arrival lateness plus late return, so the timesheet, reports and payroll, which all ask `lateMinutes()`, agree without being touched.
4. **Early leave**: leaving at the end of the first segment and not returning: `earlyMinutes()` subtracts the gap when the check-out is at or before `split_out` (otherwise a 12:00 leave would count the unpaid gap as missed work). `leftEarly()` threshold unchanged (shift end).
5. **Missing punch**: no new flag type, and never a guess. Traced for both sources (`processAuto` falls through to `processCheckIn`, which calls `rejoinTarget`, so an undirected terminal day of four punches rejoins like a directed one):
   - both midday punches missing: one record 08:00-18:00, gap deducted, 480. Correct.
   - midday out missing, `auto` terminal (08:00, 14:00, 18:00): 14:00 closes the morning record as an early leave; 18:00 is at the shift's end, so it fails the rejoin's "before shift end" test and opens a second record, which is flagged and shown on the Conflicts page, where "Join split days" resolves it. Which of the two midday punches was missed cannot be known from three undirected punches, so the engine does not choose.
   - midday in missing, directed source: the afternoon's check-out finds the closed morning record; handled as today and flagged.
   Golden cases pin each of these for a directed and an `auto` source, so a later change to them is deliberate.
6. **Overtime**: after the window's end, unchanged. Work inside the gap is not overtime (stored, not paid), stated in the register.
7. **Presence checks** (`PresenceChecks`): the middle band avoids the gap instead of the `break_minutes` half-band when the shift is split.

## Consumers of start/end/break (grep of `api/app` and `src/src`)

| Consumer | Change |
|---|---|
| `Models/Shift.php` | new columns, casts, `isSplit`, `segmentsOn`, `gapMinutesOn`; `scheduledMinutesOn` deducts gap |
| `Models/AttendanceRecord::workedMinutes` | deducts gap on split shifts |
| `AttendanceRecord::overtimeWindow` | none (window end) |
| `AttendanceEngine` rejoinTarget / rejoinDay / lateMinutes / earlyMinutes | as above |
| `AttendanceEngine` closableAmong, leftEarly | none (window end) |
| `ShiftMatcher` | none (window start) |
| `AttendancePatternScan` | none (arrival pattern = window start) |
| `PresenceChecks` | middle band avoids the gap |
| `MyShiftService` (punch assistant) | adds the segments to what it returns |
| `DeviceSilence` | none (a quiet gap is inside the window; silence is about hours of quiet) |
| `ShiftCoverage::scheduled` | its own copy of the formula is replaced with `scheduledMinutesOn` (it would miss the gap) |
| `TimesheetLedger`, `ReportEngine`, `AttendanceIntelligence`, resources | none (read `workedMinutes` / `scheduledMinutesOn` / `lateMinutes`) |
| `TimesheetReport`, `TimesheetPdf`, `rules-applied.tsx` | show the segments |
| Payroll (reads worked, late, overtime through the record and engine) | none |
| `ShiftRules`, `ShiftResource`, `ShiftController` | new fields; edit guard below |
| `ShiftRotationController`, `OrganizationProvisioner`, `WorkforceProfileCatalog`, templates | none (create plain shifts) |
| Webhook payloads, kiosk, offline sync, devices | none (carry punches, not shift hours) |
| Frontend shift form and list | "Second segment" section, off by default; list shows both segments |
| `src/src/api/generated.ts` | regenerated |
| `features/attendance/components/mobile/day-strip.tsx`, `punch-reminders.tsx` | show "08:00-12:00, 14:00-18:00" for a split shift (display only; neither predicts in or out from times) |
| `features/shifts/dates.ts`, `roster.ts`, shifts `page.tsx`, `roster/`, `assignments/`, `rotations/` | list and roster show both segments; rotations unchanged |
| `features/reports/timesheet/rules-applied.tsx` | shows the segments |
| `features/onboarding/v2/.../industry-config-step.tsx` | none (creates plain shifts) |
| Punch assistant (`punch-assistant` tests, state-aware punch #455) | Sonnet greps its source in step 2 and records the decision here; it reads `MyShiftService`, which gains the segments |
| Excel timesheet export (#924), `docs/` API reference and webhook docs | Sonnet confirms in step 2: the export reads the ledger; the API reference gains the two fields |

Added in revision 2:

| Consumer | Change |
|---|---|
| `ShiftMatcher::calculateStatus` | rates against the segment the check-in arrives in (R2) |
| `AttendanceEngine::outcomeFor` | midday check-out answers plain checked out (R4) |
| `SplitDayJoiner` | none; test that a joined split-shift day equals a rejoined one |
| `Payroll/OverlappingAttendance` | none; two unjoined records are each paid in full, and R1 deducts no gap from either |
| `AttendanceRecord::workedMinutes` | must add no query per record: it reads the loaded shift and the record's metadata only, and only for a split shift |

## Editing a shift that has attendance

`workedMinutes()` reads the shift live, so changing a shift's hours rewrites history, including paid days. That is already true of `break_minutes`; this change does not make it worse for plain shifts. For segments the plan refuses it: `ShiftController::update` answers 422 when `split_out_time` or `split_in_time` changes on a shift that has any attendance record. The message says to create a new shift and assign it. A payroll-locked day is therefore never changed by this feature. The 422 is RFC-7807 with an `en`, `am` and `om` key. On such a shift the form shows the "Second segment" section disabled with that reason; the default shift always has records, so its help line says the real path is "create a new shift and reassign". `store()`'s copy-from-default loop names its four fields and cannot carry the split fields; a test pins it.

## Migration

One migration adds the two nullable `TIME` columns after `end_time`. No data is written; every existing shift reads null. Run on scratch MariaDB and on the suite's MySQL job. Deploy and `migrate` are one step (BASELINE 25f): the code reads the columns.

## Rollback

Revert the PR, then roll back the migration. Before the first split shift is saved, this is lossless. After it, those shifts lose their segments and their records revert to the fixed-break reading; the PR says so.

## Tests

- **Compatibility proof first, captured from today's code**: run the grid on the current branch, commit its outputs as literal expected values in their own commit, and only then touch the engine (otherwise "identical" compares the new code with itself). The test computes worked, scheduled, late, early, overtime and rejoin outcomes over a grid of plain-shift days (on time, late, early, rejoin under and over 180, night shift) and asserts identical results with the columns null, before any engine change lands. The existing accuracy suite (golden cases, oracle, generated months) must stay green unchanged: no hand value moves.
- **Golden cases for a split day** (08:00-12:00, 14:00-18:00, grace 10): on time (480 worked, 0 late); out 11:30 and back 13:45 (450, the case that separates union from max); late back at 14:30 (450 worked, 30 late, LATE); in and out only (480); midday out missing (480); midday in missing (afternoon out handled as today, conflict shown); a rejoin inside a segment (tea break 10:00-10:15 then the gap: one record, `break_minutes` and gap both deducted); leave at 12:00 and not return (early 240, not 360); gap of 4 hours rejoins (over 180).
- **Revision 2 cases**: the same day as two unjoined records (480 in total, afternoon on time, no gap deducted twice); afternoon only, in at 14:20 (late 20, worked 220 of 480); out at 13:00 and no return (early 240); out at 08:30, back at 13:30 (not rejoined: 300 away, 90 of it in the gap, limit 270); a payroll-locked morning with a later return (second record, rated against 14:00); a day joined on the Conflicts page equals the rejoined day; a split shift worked on a rest day (stated in the register: nothing late or early, as AR-MIN-06).
- Register: new rules `AR-SPLIT-01..` in `docs/ATTENDANCE-RULES.md`; the oracle follows the register.
- Validation, the edit guard, `ShiftCoverage`, presence band, frontend form test.

## Consumer re-listing (step 2b, 2026-11-30)

Revision 3 asked for the list to be made again, wider than a grep for three column names. Method: a search for `start_time`, `end_time`, `break_minutes`, `startTime`, `endTime` and `breakMinutes` over `api/app`, `api/resources/views`, `api/database/seeders`, `api/database/factories`, `api/lang`, `api/routes`, `api/config`, `src/src` (without `generated.ts`) and `docs/`; then every caller of `windowOn`, `scheduledMinutesOn` and `crossesMidnight`, every `DB::table('shifts')`, every `with('shift:...')` column list and every `Shift::` query in `api/app`, because AutoCheckoutCommand showed that the column-name search leaks. "Step" names the step of the plan's cycle that changes the file: 2b is this one (schema, model, API), 3 is the engine and reports, 4 is the frontend.

### Backend: reads of a shift's times or break

| File | What it reads | Decision |
|---|---|---|
| `Models/Shift.php` | the three columns; `windowOn`, `scheduledMinutesOn`, `crossesMidnight` | Step 2b: columns, `isSplit`, `segmentsOn`, `gapMinutesOn`, `scheduledMinutesOn` less the gap. `windowOn` and `crossesMidnight` unchanged |
| `Http/Requests/Shift/Concerns/ShiftRules.php` | rules for the three | Step 2b: split rules |
| `Http/Resources/ShiftResource.php` | echoes the three | Step 2b: two new fields |
| `Http/Controllers/Api/V1/Shift/ShiftController.php` | `store()` copies `break_minutes` (and three others) from the default | Step 2b: the copy list stays four names, so a default's segments are never inherited; edit guard on `update()` |
| `Http/Controllers/Api/V1/Shift/ShiftRotationController.php:208` | echoes a shift's `start_time`, `end_time` in a rotation preview | Step 4 with the frontend: the preview row gains the two fields only if the rotations page shows segments. The plan's table says only "rotations unchanged" |
| `Models/AttendanceRecord.php:161` (`workedMinutes`) | `break_minutes` | Step 3: gap deduction (plan, Engine 1) |
| `Models/AttendanceRecord.php:220` | `windowOn` end (overtime window) | None (window end) |
| `Services/Attendance/AttendanceEngine.php` (540, 693, 1109, 1122, 1186, 1188) | `windowOn` start and end, `early_departure_minutes`; comments at 408 and 514 name `break_minutes` | Step 3 for lateness, early minutes, rejoin and outcome (R1 to R5). The close-after-shift-end bound at 693 and `leftEarly` at 1186 to 1188: none (window end) |
| `Services/Attendance/ShiftMatcher.php` (495, 522, 539) | default shift lookup, previous shift's `windowOn` end, window start and grace | Step 3: 539 is the R2 site (rate against the segment the check-in arrives in). 495 and 522: none |
| `Services/Attendance/AttendancePatternScan.php:115, 129` | selects `start_time,end_time,grace_minutes` and reads `windowOn` start | None (arrival pattern is the window start). The select is a column whitelist: a future reader of `split_*` must add them there |
| `Services/Attendance/PresenceChecks.php` (66, 77, 122) | `windowOn`, `break_minutes` half-band | Step 3: middle band avoids the gap (plan, Engine 7). Line 122: none |
| `Services/Attendance/MyShiftService.php` (175 to 177, 190) | the times, `crosses_midnight`, `windowOn` | Step 3: adds the two split fields (plan, already listed) |
| `Console/Commands/AutoCheckoutCommand.php:114` | `MyShiftService::window` end | None (a split shift still ends at its last segment's end). It reaches the shift only through `MyShiftService`, which is why the column search missed it |
| `Services/Attendance/TimesheetLedger.php:297` | `scheduledMinutesOn` | None; picks up the gap deduction through the model |
| `Services/Attendance/AttendanceIntelligence.php:65` | works lateness out itself: check-in against `start_time` (`setTimeFromTimeString`), not through `lateMinutes()` | **Not in the plan.** Step 3 must change it: with R2, an afternoon-only second record rated LATE against 14:00 would show about six hours late here, measured against 08:00. It should ask the record's own lateness. Blocks step 3 until done |
| `Http/Controllers/Api/V1/Attendance/AttendanceIntelligenceController.php:56` | echoes `shift_start` | **Not in the plan.** Undecided: for a second-segment record the honest label is the segment start the record was rated against. Step 3 decides it together with the line above |
| `Services/Device/DeviceSilence.php` (94, 160 to 164) | the default shift's `start_time`, `end_time`, `crosses_midnight`; works the window out itself | None (silence is about hours of quiet inside the window). It holds its own copy of the midnight rule; noted so a change to `crossesMidnight` is remembered to reach it |
| `Services/Shift/ShiftCoverage.php` (126, 127, 149 to 151) | row times, its own copy of "window less break" | Step 3: use `scheduledMinutesOn` (plan, already listed); the row gains the segments if the coverage chart shows hours |
| `Services/Report/TimesheetReport.php:526 to 530` | shift block for the rules-applied panel | Step 3: add the two fields (plan: "show the segments") |
| `Services/Report/TimesheetPdf.php:295 to 299` | the same block, printed | Step 3 (plan lists it) |
| `resources/views/reports/timesheet.blade.php` | the shift's name only | None |
| `Services/Report/ReportEngine.php` | no read of the three columns | None |
| `Services/Payroll/AttendanceInputsCheck.php:177` | `shifts.updated_at` through `DB::table('shifts')`, to see that a shift used in the period changed | **Not in the plan.** None: saving a segment bumps `updated_at`, which is the behaviour wanted |
| `Services/Onboarding/OrganizationProvisioner.php` (205 to 236), `WorkforceProfileCatalog.php`, `database/seeders/OrganizationTemplateSeeder.php` | create plain shifts from templates | None (columns default to null) |
| `database/factories/ShiftFactory.php`, `DemoTenantSeeder`, `E2eAttendanceSeeder`, `MinimalTestSeeder` | create plain shifts | None. Step 2b adds a `split()` factory state if the tests want it |
| `Services/Attendance/AttendanceHealth.php:163`, `AttendanceBaseline.php`, `Onboarding/ReadinessScorer.php:115`, `Http/Controllers/Api/V1/Attendance/QrAttendanceController.php:62` | `working_days`, `is_active`, existence, or the shift chosen for a QR code | None |
| `Jobs/PullDeviceEventsJob.php`, `Services/Device/HikvisionAdapter.php` | `startTime` and `endTime` of a device query, not a shift | None (false positive) |
| `api/lang`, `api/routes`, `api/config` | no read | None |

### Frontend (`src/src`, without `generated.ts`)

| File | What it reads | Decision |
|---|---|---|
| `app/(dashboard)/shifts/page.tsx` | form state, list rows, and the local `workedHours()` helper (lines 99 to 110, used at 350 and 547) that does its own "window less break" | Step 4: the form's "Second segment" section; the list shows both segments. **`workedHours` is a second copy of the formula and is not in the plan**: it must deduct the gap, or the list reads 9 h worked for an 8 h split day |
| `app/(dashboard)/shifts/assignments/page.tsx` (299, 371) | shift start and end in a line of text | Step 4: show both segments |
| `app/(dashboard)/shifts/roster/page.tsx` (364, 454) | start and end | Step 4 |
| `app/(dashboard)/shifts/rotations/page.tsx:751` | start and end from the rotation preview | Step 4 with `ShiftRotationController:208` (display only; undecided until the preview carries the fields) |
| `features/shifts/roster.ts:48`, `features/shifts/dates.ts` | `start` and `end` for roster blocks; a dates helper (a comment only) | `roster.ts`: step 4 (blocks per segment, or one block with a gap mark: undecided, a design call for step 4). `dates.ts`: none |
| `features/attendance/components/mobile/day-strip.tsx` (111, 136) | start and end of today's shift from `MyShiftService` | Step 4: show "08:00-12:00, 14:00-18:00" |
| `features/attendance/components/punch-reminders.tsx` (146 to 150) | start and end in a reminder | Step 4: display only; a reminder for the second segment is out of scope (Revision 3) |
| `features/reports/timesheet/rules-applied.tsx` (22 to 56) | shift block: start, end, break | Step 4 (plan lists it) |
| `features/onboarding/v2/components/industry-config-step.tsx:157` | template shift preview text | None (plain shifts) |
| `src/src/test/` (`attendance-reader-clock`, `mobile-punch-screen`, `onboarding-v2`, `punch-assistant`, `reports-timesheet-screen`, `shift-coverage-charts`, `shift-dates-timezone`, `shifts-api`, `shifts-pages`) | fixtures with the three fields | None now; step 4 adds cases |

### Documentation

| File | What it reads | Decision |
|---|---|---|
| `docs/DATABASE.md:398 to 402` | the `shifts` column table | Step 2b: rows for the two columns, in the migration's commit |
| `docs/ATTENDANCE-RULES.md` AR-MIN-04 (line 62) | "minus the shift's fixed `break_minutes` once" | Step 3: new `AR-SPLIT-*` rules; AR-MIN-04 gains "and, on a split shift, the gap" |
| `docs/ATTENDANCE-PIPELINE.md:35` | the rejoin description | Step 3: the allowed gap grows on a split shift (R5) |
| `docs/API-CONTRACT.md`, `docs/WEBHOOKS.md` | no mention of shifts or their times | None. The contract is the generated `generated.ts`; the plan's "API reference gains the two fields" has no hand-written reference to edit |
| `docs/audit/BASELINE.md:4909`, `AZ-REVIEW-2026-11-03.md:127`, `QA-ATTENDANCE-PRODUCTION-2026-10-12.md:74` | history that names `break_minutes` | None (dated records) |
| `docs/deployment/shared-hosting/nginx-directives.conf` | `send_timeout` (false positive) | None |

### Files the plan's tables missed

`Services/Attendance/AttendanceIntelligence.php:65` (own lateness arithmetic, wrong under R2), `AttendanceIntelligenceController.php:56` (undecided), `Services/Payroll/AttendanceInputsCheck.php:177` (none), `Console/Commands/AutoCheckoutCommand.php` (named in Revision 3 but in no table; none), the midnight copy inside `DeviceSilence` (plan says none; the duplicate is noted), `ShiftRotationController.php:208` (plan says "rotations unchanged", but the preview echoes the times), the local `workedHours()` in `shifts/page.tsx` (a second copy of the formula), `docs/DATABASE.md`, `docs/ATTENDANCE-PIPELINE.md:35` with AR-MIN-04, and the nine frontend test files that carry shift fixtures. The plan's line for the API reference and webhook docs finds nothing to change.

Hits with no decision: none. Two are marked undecided (`AttendanceIntelligenceController:56` and the `roster.ts` blocks), each with its reason; both belong to steps 3 and 4 and do not block 2b.
