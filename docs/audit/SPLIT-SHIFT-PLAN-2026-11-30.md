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

## Editing a shift that has attendance

`workedMinutes()` reads the shift live, so changing a shift's hours rewrites history, including paid days. That is already true of `break_minutes`; this change does not make it worse for plain shifts. For segments the plan refuses it: `ShiftController::update` answers 422 when `split_out_time` or `split_in_time` changes on a shift that has any attendance record. The message says to create a new shift and assign it. A payroll-locked day is therefore never changed by this feature. The 422 is RFC-7807 with an `en`, `am` and `om` key. On such a shift the form shows the "Second segment" section disabled with that reason; the default shift always has records, so its help line says the real path is "create a new shift and reassign". `store()`'s copy-from-default loop names its four fields and cannot carry the split fields; a test pins it.

## Migration

One migration adds the two nullable `TIME` columns after `end_time`. No data is written; every existing shift reads null. Run on scratch MariaDB and on the suite's MySQL job. Deploy and `migrate` are one step (BASELINE 25f): the code reads the columns.

## Rollback

Revert the PR, then roll back the migration. Before the first split shift is saved, this is lossless. After it, those shifts lose their segments and their records revert to the fixed-break reading; the PR says so.

## Tests

- **Compatibility proof first, captured from today's code**: run the grid on the current branch, commit its outputs as literal expected values in their own commit, and only then touch the engine (otherwise "identical" compares the new code with itself). The test computes worked, scheduled, late, early, overtime and rejoin outcomes over a grid of plain-shift days (on time, late, early, rejoin under and over 180, night shift) and asserts identical results with the columns null, before any engine change lands. The existing accuracy suite (golden cases, oracle, generated months) must stay green unchanged: no hand value moves.
- **Golden cases for a split day** (08:00-12:00, 14:00-18:00, grace 10): on time (480 worked, 0 late); out 11:30 and back 13:45 (450, the case that separates union from max); late back at 14:30 (450 worked, 30 late, LATE); in and out only (480); midday out missing (480); midday in missing (afternoon out handled as today, conflict shown); a rejoin inside a segment (tea break 10:00-10:15 then the gap: one record, `break_minutes` and gap both deducted); leave at 12:00 and not return (early 240, not 360); gap of 4 hours rejoins (over 180).
- Register: new rules `AR-SPLIT-01..` in `docs/ATTENDANCE-RULES.md`; the oracle follows the register.
- Validation, the edit guard, `ShiftCoverage`, presence band, frontend form test.
