# Split shifts: both segments' times on every screen

**Plan, 2026-12-06. PR 1 is built (the model readers, the two resource fields and AR-SPLIT-16); PRs 2 to 5 are not.** Display only. Written by an Opus planning agent from a review of QA Audit, checked against `main` at `599bad8d6e`, and spot-checked against the code by the session that requested it.

Builds on [SPLIT-SHIFT-PLAN-2026-11-30](../audit/SPLIT-SHIFT-PLAN-2026-11-30.md) and section 11 of [ATTENDANCE-RULES](../ATTENDANCE-RULES.md).

Reference shift: QA Audit "Morning", 08:30 to 12:30 and 13:30 to 17:30, assigned from 2026-12-07. The examples below assume grace 10.

This adds no engine change, re-rates nothing, changes no stored figure, pay or rule, and needs no migration. It reads what the engine already stores and shows it.

## 0. What the code says (checked before planning)

| Assumed | Code says | Effect on this plan |
|---|---|---|
| `absencesIn()` is the one reader of `breaks` | Its docblock says so, but it is not. `AttendanceEngine::returnFromGap()` (`AttendanceEngine.php:1322`) parses `breaks` itself and pairs differently: it accepts an `in` with no `out` before it, and it does not clip to the record's own check-in and check-out. `processBreak`, `findByRejoinKey`, `SplitDayJoiner::merge`, `PhotoRetention` and `breakPhotoPaths()` also read the list | The new reader reuses `absencesIn()` and adds no third parser. The two places where it can disagree with `returnFromGap()` are listed in section 8 as an engine finding, not fixed here |
| Section 11 ends at AR-SPLIT-14 | AR-SPLIT-15 already exists (malformed `breaks` are read as no absence) | The new display rule is **AR-SPLIT-16** |
| `TimesheetLedger` prints the earliest in and latest out | Those lines only set the cell's late and early flags. The grid, `TimesheetPdf` and the timesheet Excel print no punch times at all | No ledger change |
| There is a timesheet day endpoint | There is none. `day-drawer.tsx` reads `useAttendanceList` (`GET /attendance` filtered by employee and date) | PR 4 is frontend only, once PR 1 lands |
| A resource change touches only the attendance list | `AttendancePunchResource extends AttendanceRecordResource`, so the check-in and check-out responses gain the fields too. Conflicts, corrections, intelligence and manual entry also render through it | All of these gain the fields. Section 3 makes that cheap and safe |
| The public API can be left untouched | `GET /attendance` and its siblings are in `api/resources/api-reference.json`, generated from the same spec and diffed by `scripts/api-types-check.sh` | The new fields are additive to the public API whether we want it or not. Say so in PR 1 and regenerate both files |
| Rows are not openable | Confirmed. `SimpleTable` already supports `row.onClick` (`components/shared/simple-table.tsx`) | Use it; no new table |
| `day-drawer.tsx` empty marker | Uses an en dash at lines 175, 177 and 188, not the house empty-cell marker | Fix in PR 4 |

Confirmed as assumed: `appendBreak` at `AttendanceEngine.php:507`, `absencesIn` at `AttendanceRecord.php:219`, `ShiftResource` returns the split times, `isSplitShift` and `formatShiftHours` exist, `rules-applied.tsx` knows split shifts, and list, team, my and show all eager-load `shift`.

## 1. Decision

| Screen | Change |
|---|---|
| Attendance list (all and my) and Team page | Keep In and Out. On a split-shift record, each shows two lines: first segment above, second below, the empty marker where a punch is missing. A plain shift keeps one line. Every row opens a detail sheet showing the times at work, the shift's hours and the raw punches |
| Reports (screen, CSV, Excel, PDF, scheduled) | Four optional attendance columns: `first_segment_in`, `first_segment_out`, `second_segment_in`, `second_segment_out`. Empty for non-split rows and never included unless named |
| Timesheet day drawer | Each record shows its times at work and, on a split shift, the four segment times, so a late return can be explained |
| Employee profile timeline | Additive `spans` per day (PR 5) |
| Analytics, webhooks, phone, kiosk | Unchanged (section 6) |

Wording is "first segment" and "second segment", never morning or afternoon. A missing midday punch is the empty marker, never a guessed time (AR-SPLIT-12).

**Why the list uses the segments, not the raw spans.** On a day with no midday punches, raw spans give one line, "08:30" and "17:30", and the missing punches are invisible. Segments give In "08:30 / (empty)" and Out "(empty) / 17:30", which shows exactly what is missing. A tea break would also add a third line with spans. The full list of spans goes in the row detail.

## 2. One source: two read-only methods on `AttendanceRecord`

They go next to `absencesIn()`, because the model already owns reading `metadata`, `workDate()` and the cached private `tenantZone()`. No new service, no query.

```php
/** @return list<array{in: string|null, out: string|null}> */
public function presenceSpans(): array

/** @return array{first_in: string|null, first_out: string|null, second_in: string|null, second_out: string|null}|null */
public function segmentTimes(): ?array
```

Internally, `spanStamps(): list<array{0: int|null, 1: int|null}>` works on timestamps and both methods format with `Carbon::createFromTimestamp($t, 'UTC')->toIso8601String()`, the same shape as `check_in`.

### 2a. The spans: when the person was at work, as recorded

- **Both punches null:** `[]`.
- **Check-in null, check-out set** (an orphan check-out): `[{in: null, out: check_out}]`.
- **Otherwise:** `DayMinutes::subtract([[CI, CO ?? PHP_INT_MAX]], DayMinutes::union(AttendanceRecord::absencesIn($metadata, CI, CO ?? PHP_INT_MAX)))`, with `PHP_INT_MAX` written back as `out: null`. Both helpers are already public static.
- **Every recorded absence is a boundary**, gap or tea break, on any shift. The detail sheet is titled "Times at work", not "Paid time". Pay is still AR-MIN-04 and AR-SPLIT-02.
- **A recorded absence whose end is not after its start is ignored** (an inverted pair, `out` 13:30 then `in` 12:30; pay ignores it too), so the spans can never overlap. **A break time that cannot be read** (`Carbon::parse` throws) means no recorded absence and no waiting break out for this record, in the display path only: `absencesIn()` itself still throws for its other callers, and one bad row must not 500 a page that lists every record.
- **Absences are clipped to the record's own span**, as AR-SPLIT-02 clips them. A correction that moved the check-out before a stored break hides that break.
- **Trailing unpaired `out` on an open record** (a terminal's break button, `processBreak`, before its `in` arrives): the last span ends at that `out`, and no open span follows. Otherwise someone who stepped out reads as present. On a closed record a trailing `out` is ignored, as `absencesIn` ignores it.
- **Shared entry parser.** To spot that trailing `out` without a third parser, extract the validity loop from `absencesIn` into `private static function breakEntries(array $metadata): list<array{type: string, at: int}>`, which both methods use. `absencesIn`'s output does not change; `SplitShiftEngineTest`, `JoinSplitDayTest`, `RejoinSplitDayTest` and `gates.sh accuracy` pin it. This is the only line touched that the engine reads, and it is behaviour-identical. If the reviewer wants zero touch, the fallback is to read only the last entry in `presenceSpans()` with a call to the same validity check.

### 2b. The four segment times: recorded spans assigned to scheduled segments

The columns are **not** the punches by position. Position puts 17:30 under "first segment out" on a day with no midday punches, and an afternoon-only arrival under "first segment in". They are the recorded spans assigned to the shift's segments by the engine's own words, AR-SPLIT-03 and AR-SPLIT-04. "Second segment in" is the same instant the late return is measured from, so the column explains the Late.

`segmentTimes()` returns `null`, and the report columns are empty, when any of these hold:

- the record is `VOIDED`;
- `shift` is not loaded (`! $this->relationLoaded('shift')`; never lazy-load);
- the shift is null, soft-deleted or not split;
- both punches are null.

Otherwise, with spans S1..Sn and the gap G0 = `split_out_time`, G1 = `split_in_time` on the record's `workDate()` (from `Shift::segmentsOn()`, so night shifts work):

Let the **pairs** be the recorded absences as `absencesIn($metadata, check_in, check_out or open)` pairs them, each cut to the record's own span, those empty or inverted after cutting dropped, **not merged**. The return is picked the way `AttendanceEngine::returnFromGap()` picks it, from the pairs, not from the merged spans; the check-in is the check-in itself, not the first span's start (a correction can move it into a recorded absence).

1. **Check-in null:** only the check-out is placed. At or before G1 it is `first_out`; after G1 it is `second_out`.
2. **Check-in at or after G0** (AR-SPLIT-03: rated against the second segment): `second_in` = check-in and `second_out` = the end of the last span, null when open. The first two are null.
3. **Check-in before G0:** `first_in` = check-in. The return is the pair with the **earliest end** among the pairs whose start is before G1 and whose end is at or after G0 (`returnFromGap()`'s rule for paired absences).
   - **Found:** `second_in` = that pair's end; `first_out` = that pair's start when it is later than the check-in, otherwise empty; `second_out` = the end of the last span, null when open.
   - **Not found:** let E = the last span's end. If E is null (still open), nothing more is filled. If E <= G1 (left before or during the gap), `first_out` = E. If E > G1, `second_out` = E.
4. An open last span leaves `second_out` null, shown as the empty marker, exactly as an open `check_out` is shown today. On an open record a waiting break `out` ends the last span, so it can fill `first_out` or `second_out` while `check_out` is empty (decision 5, decided: keep).

The 2027 day reading needs nothing extra. From 2027-01-01, `DayMinutes` reads one record's return from `spans()` built on `absencesIn`, so this definition agrees with it by construction. Before that date it agrees with `returnFromGap()` on every paired absence, including touching absences and an out-of-order backlog; the two cases that remain are in section 8.

### 2c. Worked examples ("Morning" 08:30-12:30, 13:30-17:30, grace 10)

Times are wall clock (Addis). Columns are first in | first out | second in | second out. `.` is an empty cell.

| # | Case | Spans | Segments |
|---|---|---|---|
| E1 | In 08:30, out 12:30, in 13:30, out 17:30 (live; rejoined, one record) | 08:30-12:30, 13:30-17:30 | 08:30, 12:30, 13:30, 17:30 |
| E2 | As E1, back at 13:50 (status Late, late 20, AR-SPLIT-04) | 08:30-12:30, 13:50-17:30 | 08:30, 12:30, 13:50, 17:30 |
| E3 | No midday punches: in 08:30, out 17:30 (480, AR-SPLIT-10) | 08:30-17:30 | 08:30, ., ., 17:30 |
| E4 | Tea break 10:00-10:15, then the gap as E1 | 08:30-10:00, 10:15-12:30, 13:30-17:30 | 08:30, 12:30, 13:30, 17:30. The tea break shows in the detail only (its return is before G0) |
| E5 | As E1 plus a break 15:00-15:15 (it begins after `split_in_time`, so it is an ordinary break, AR-SPLIT-04) | 08:30-12:30, 13:30-15:00, 15:15-17:30 | 08:30, 12:30, 13:30, 17:30 |
| E6 | Out 11:30, back 13:45 (AR-SPLIT-02 example) | 08:30-11:30, 13:45-17:30 | 08:30, 11:30, 13:45, 17:30 |
| E7 | Out 12:30, in 12:45, out 12:50, in 13:30 | 08:30-12:30, 12:45-12:50, 13:30-17:30 | 08:30, 12:30, 12:45, 17:30. The first return, as AR-SPLIT-04 reads it; the second absence shows in the detail |
| E8 | Between segments by web or phone: in 08:30, out 12:30, not back yet (the record is closed; status early leave until the return, AR-SPLIT-06). The same if they never return. True today and unchanged | 08:30-12:30 | 08:30, 12:30, ., . |
| E9 | Back at 13:30, still in | 08:30-12:30, 13:30-open | 08:30, 12:30, 13:30, . |
| E10 | Terminal break button on an open record: in 08:30, `break_out` 12:30, no `break_in` yet | 08:30-12:30 (the trailing `out` ends it) | 08:30, 12:30, ., . |
| E11 | Afternoon only: in 13:35, out 17:30 (AR-SPLIT-11) | 13:35-17:30 | ., ., 13:35, 17:30 |
| E12 | Arrives in the gap at 13:00 (rated against 13:30, AR-SPLIT-03) | 13:00-17:30 | ., ., 13:00, 17:30 |
| E13 | Day stored as two records (not rejoined: out 08:45 and back 13:30, AR-SPLIT-07; or payroll-locked; or a manual or missed-punch entry, which never rejoins) | A: 08:30-08:45. B: 13:30-17:30 | A: 08:30, 08:45, ., .  B: ., ., 13:30, 17:30. Two rows, as today. AR-SPLIT-14 changes the day's figures, not the per-record display |
| E14 | E13 after "Join split days" (`SplitDayJoiner`) | Kept: 08:30-08:45, 13:30-17:30. Voided: its own times | Kept: 08:30, 08:45, 13:30, 17:30. Voided: null, empty columns, so the afternoon is not shown twice |
| E15 | No shift (pending) | as recorded | null |
| E16 | Plain shift with a lunch rejoin (08:50, 12:05, 13:55, 17:00) | 08:50-12:05, 13:55-17:00 (detail only) | null. The list stays one line |
| E17 | E9 closed by auto check-out (`metadata.auto_checkout`) | ..., 13:30-auto time | `second_out` = the auto time. No auto marker, as today |
| E18 | Correction on E1 moves the check-out to 12:00. `CorrectionDecisionService::approve` writes only `check_in`/`check_out` plus `original_*`, and never rewrites `breaks` | 08:30-12:00 (the stored absence is outside the span) | 08:30, 12:00, ., . |
| E19 | Correction on E3 moves only the check-in | as E3 with the new in | as E3 |
| E20 | Out at 11:00, never back | 08:30-11:00 | 08:30, 11:00, ., . |
| E21 | No midday punches, out at 15:00 | 08:30-15:00 | 08:30, ., ., 15:00 |
| E22 | Orphan check-out at 17:30, no check-in | in null, out 17:30 | ., ., ., 17:30 |

A correction cannot add or move a midday punch (`CorrectionKind` carries only proposed in and out). E3 therefore stays empty in the middle after any correction. That is today's behaviour and is out of scope.

### 2d. Register row

Add **AR-SPLIT-16** to `docs/ATTENDANCE-RULES.md` section 11, State **Decided**, Source "owner direction 2026-12-06; this plan". Text, short:

> Display only; changes no figure. A record's times at work are its check-in to check-out less every recorded absence. On a split shift the four segment times are: first in, the check-in when before `split_out_time`; first out and second in, the absence AR-SPLIT-04 reads as the return from the gap; second out, the last check-out after `split_in_time`. A check-in at or after `split_out_time` fills only the second segment. A missing midday punch is shown empty, never guessed (AR-SPLIT-12). A voided record shows none.

`RegisterConsistencyTest` requires a golden case or an exemption for every Decided row. Add an entry to `api/tests/Accuracy/register-exemptions.php`, worded like AR-SPLIT-01's: the harness reads figures, not display times, and the rule is pinned by the Pest feature test `tests/Feature/Attendance/RecordSegmentTimesTest.php`. `./scripts/gates.sh accuracy` must stay green with no hand value moved.

## 3. API contract

### `AttendanceRecordResource`

Two keys, after `check_out`, with no comment above either key or above the `return`:

```php
'spans' => $this->resource->presenceSpans(),
'segments' => $this->resource->segmentTimes(),
```

Example for E2 (EAT is UTC+3):

```json
{
  "check_in": "2026-12-07T05:30:00+00:00",
  "check_out": "2026-12-07T14:30:00+00:00",
  "spans": [
    {"in": "2026-12-07T05:30:00+00:00", "out": "2026-12-07T09:30:00+00:00"},
    {"in": "2026-12-07T10:50:00+00:00", "out": "2026-12-07T14:30:00+00:00"}
  ],
  "segments": {
    "first_in": "2026-12-07T05:30:00+00:00",
    "first_out": "2026-12-07T09:30:00+00:00",
    "second_in": "2026-12-07T10:50:00+00:00",
    "second_out": "2026-12-07T14:30:00+00:00"
  }
}
```

On a plain shift `segments` is `null` and `spans` has one entry or more.

### Cost

- No query is added. Metadata is on the full model that every resource caller loads, and `shift` is used only when already loaded.
- The zone is the per-tenant static cache in `tenantZone()`, at most one `Tenant::find` per process.
- `AttendanceIntelligence::missingPunches` loads `->with('employee')` only. The `relationLoaded` guard keeps that from becoming a lazy-load 500 (`preventLazyLoading` is on outside production). A test covers it.

### Expected `generated.ts` diff

- `AttendanceRecordResource`, and `AttendancePunchResource` if Scramble emits it separately, gain:
  - `spans: { in: string | null; out: string | null }[]`
  - `segments: { first_in: string | null; first_out: string | null; second_in: string | null; second_out: string | null } | null`
- If Scramble emits `unknown[]` or `mixed`, the PHPDoc array shapes on the two methods are wrong. Fix those; never hand-edit the TypeScript.
- `api/resources/api-reference.json` changes the same way for `/attendance`, `/attendance/{id}`, `/attendance/my`, `/attendance/team`, check-in, check-out, conflicts and corrections.
- `npm run generate:api` updates both files. The API types gate runs only in the full `./scripts/gates.sh` sweep, so each PR runs the full sweep.

### Report engine (`ReportEngine::SOURCES`, PR 3)

- **Columns.** `'attendance'` appends the four field names to `fields`, because `ValidatesReportConfig::checkConfigFields` validates against `fields`. Every source gains `'optional' => [...]`: the four for attendance, `[]` for the rest, so the type is uniform.
- **Empty column list.** When `columns` is empty, `$project` removes the optional keys. Today an empty list returns every key, and the builder shows every box ticked. Without this, the default attendance report, the `lateness_by_department` preset (no `columns`) and every saved or scheduled report with no column list would change shape for every tenant.
- **Time formatting.** `TIME_FIELDS` gains the four, so CSV, Excel and PDF write local times. The screen already formats any ISO instant.
- **Row values.** `attendanceRow()` adds the four from `$r->segmentTimes()`. `queryAttendance` already eager-loads `shift` and full rows.
- **Sources endpoint.** `/reports/sources` gains `optional` in the contract.

## 4. Every consumer

| Consumer | Decision |
|---|---|
| `app/(dashboard)/attendance/page.tsx` (all and my) | **PR 2.** Two-line In and Out from `segments`, and the row opens a detail sheet |
| `app/(dashboard)/attendance/team/page.tsx` | **PR 2.** Same |
| Row detail (new `features/attendance/components/record-detail-sheet.tsx` plus a shared `record-punches.tsx` taken from `day-drawer.tsx`) | **PR 2.** Shows date and status, the shift's hours via `formatShiftHours`, the four segment times when split, "Times at work" from `spans`, and the raw `punches`. No fetch: the row holds everything. The employee already receives their own `punches` from `/attendance/my`, so nothing new is exposed |
| `features/reports/timesheet/day-drawer.tsx` | **PR 4.** Each record shows its spans and segments through the shared components; the en dash becomes the house empty marker |
| Reports screen, CSV, Excel, PDF (`ReportController::exportCsv/Xlsx/Pdf`), scheduled (`RunScheduledReportsJob`) | **PR 3.** Optional columns, one engine path for all of them |
| Report builder (`features/reports/components/builder-tab.tsx`) | **PR 3.** Optional fields sit under "Split shift times", unticked in the "All" state and left out of "Select all". Ticking one from "All" must expand to the standard fields plus that one, because today `toggleColumn` from the "All" state yields only the ticked field |
| `TimesheetLedger`, `TimesheetReport`, `TimesheetPdf`, timesheet Excel | **None.** No punch times printed |
| `EmployeeAttendanceTimelineController` and `features/employees/components/attendance-timeline-tab.tsx` | **PR 5.** Additive `spans` per day, built from all the day's records in check-in order. The controller already loads full records with `shift`. It still keys a day's `check_in`/`check_out` on one record; that limitation is noted, not changed. Controller response array: no comments above keys |
| Conflicts page (`record_a`/`record_b`) | **Leave.** The pair is already two records, each with its own times. It gains the fields for free, and both records already load `shift` |
| Corrections page (original and proposed in/out) | **Leave.** A correction moves only the first in and the last out, so those are the honest times to show beside it. Showing midday times would imply a correction can move them |
| Integrity page | **Leave.** A flag is about one named punch |
| Intelligence page (early departures, missing punches) | **Leave.** Those lists are about the first in and the last out. E8 correctly appears as an early departure until the return (AR-SPLIT-06) |
| Dashboard `attendance_today`, quick actions | **Leave.** The person's own current status |
| Phone day strip and `MyShiftService` | **Leave for now.** It already handles `between_segments` and shows the next expected punch. A spans rail at 375px is its own design. Follow-up |
| Kiosk (`KioskAttendanceDayResource`), photos, device events, import preview | **Leave.** Not a day's attendance view, or a per-punch view |
| Analytics charts | **Unchanged** |
| `AttendanceWebhookPayload` (`attendance.checked_in/checked_out/corrected`) | **Untouched.** A customer contract documented in `docs/WEBHOOKS.md`, and nobody has asked. A customer can fetch `GET /attendance/{id}` with an API key and read `spans` there. If wanted later, add `spans` additively and document it in WEBHOOKS.md |
| Public API reference (`api-reference.json`) | **Additive, regenerated in PR 1** (and in PR 3 for sources). No field is removed or renamed |

## 5. PRs, in order

Each PR is independently shippable. There is no migration, and no queue drain because no job constructor changes. Each is released before the next is cut (stacked PRs conflict after a squash merge). PRs 2, 3 and 5 need PR 1; PR 4 needs PR 2's shared components.

### PR 1. Backend source and resource fields (`feat/attendance-record-spans`)

- **Routing:** Sonnet implements; Opus reviews (attendance data reading plus a public contract). Full cycle.
- **Files:**
  - `api/app/Models/AttendanceRecord.php`: `breakEntries`, `spanStamps`, `presenceSpans`, `segmentTimes`;
  - `api/app/Http/Resources/AttendanceRecordResource.php`;
  - `src/src/api/generated.ts` and `api/resources/api-reference.json` (generated);
  - `docs/ATTENDANCE-RULES.md` (AR-SPLIT-16) and `api/tests/Accuracy/register-exemptions.php`;
  - BASELINE section 25 entry; this plan marked built.
- **Pest:**
  - `tests/Feature/Attendance/RecordSegmentTimesTest.php`: E1 to E22 as a dataset (spans and segments). Build the records through the engine where the case is live (E1, E2, E6 to E9, E13, E14 through `SplitDayJoiner`, E17 through `AutoCheckoutCommand`, E18 through `CorrectionDecisionService`), not by writing `metadata` by hand.
  - **Agreement property:** over `SplitShiftEngineTest`'s scenarios, `lateReturnMinutes() > 0` implies `second_in - split_in == lateReturnMinutes()`.
  - **Resource:** `GET /attendance` returns `spans` and `segments` and still exposes no numeric id. The check-in response (`AttendancePunchResource`) carries them.
  - **Lazy loading:** `GET /attendance/intelligence` with an open split record renders, with `segments` null and no lazy-load exception.
  - **Query budget:** a page of 25 split records with breaks runs the same number of queries as a page of 1.
  - **Voided:** a voided record has `segments` null.
- **E2E:** extend `src/e2e/attendance-payroll/device-split-day.spec.ts` to assert the read-back `spans` (two pairs) and `segments === null` on its plain shift. No new journey.
- **Gates:**
  - `./scripts/gates.sh` full, with the collection count checked against `find api/tests/Unit api/tests/Feature -name '*Test.php'`;
  - `./scripts/gates.sh accuracy` (register changed; no hand value moves);
  - `./scripts/gates.sh e2e-attendance`;
  - `gates.sh mysql` in CI.
- **QA Audit:** `GET /attendance?filter[date_from]=2026-12-07` for a Morning employee shows the E1 or E2 shape. The API reference page shows the new fields.

### PR 2. List, Team and row detail (`feat/attendance-segment-lines`)

- **Routing:** Sonnet implements; Opus reviews. Full cycle.
- **Files:**
  - `src/src/app/(dashboard)/attendance/page.tsx` and `.../attendance/team/page.tsx`;
  - new `features/attendance/components/segment-times-cell.tsx`, `record-detail-sheet.tsx` and `record-punches.tsx`;
  - `lib/i18n/locales/{en,am,om}.json`.
- **Cells:**
  - Two stacked `tabular-nums` lines, each with an `sr-only` prefix: "First segment" / "Second segment".
  - The empty marker for a null on a split record; the plain one-line cell when `segments` is null.
  - Mobile cards inherit the cell.
- **Keys:** `attendance.segment.first`, `attendance.segment.second`, `attendance.detail.title`, `attendance.detail.times_at_work`, `attendance.detail.shift`, `attendance.detail.punches`, `attendance.detail.open`. No dashes, emoji or exclamation marks; the owner reads the Amharic once.
- **Vitest:** `attendance-page.test.tsx` and `attendance-team-page.test.tsx`:
  - E1 shows two lines;
  - E3 shows the first in and the last out with empty cells between;
  - a plain row shows one line;
  - a row opens the sheet with spans and punches;
  - an Amharic label renders;
  - all four QueryBoundary states still hold;
  - `copy-style.test.ts` passes.
- **Gates:** `./scripts/gates.sh frontend`, then the full sweep.
- **QA Audit:**
  - E2 by live punches (08:30, 12:30, 13:50, 17:30) shows In "08:30 / 13:50", Out "12:30 / 17:30", Late. The row detail explains it against the shift line "08:30-12:30, 13:30-17:30".
  - An E3 employee and a plain-shift employee render as specified, at 375px and 1280px, in light, dark and high contrast.

### PR 3. Report columns and exports (`feat/reports-segment-columns`)

- **Routing:** Sonnet implements; Opus reviews, because the scheduled-report shape is a customer-facing file. Full cycle.
- **Files:**
  - `api/app/Services/Report/ReportEngine.php`: `SOURCES.optional`, `TIME_FIELDS`, `attendanceRow()`, `$project`;
  - `api/lang/{en,am,om}/report.php` (`fields.first_segment_in`, and the other three);
  - `src/src/features/reports/field-labels.ts` and `components/builder-tab.tsx`;
  - the locale JSONs;
  - `generated.ts` and `api-reference.json`.
- **Pest:** in `tests/Feature/ReportBuilderTest.php`, or a new `tests/Feature/Reports/ReportSegmentColumnsTest.php`:
  - named columns give E1, E3 and E11 values, and a plain row gives nulls;
  - an empty `columns` returns exactly today's key list;
  - the `lateness_by_department` preset's keys are unchanged;
  - a saved schedule with no columns produces an unchanged CSV header (`ScheduledReportDeliveryTest`);
  - CSV, XLSX and PDF write local times in the organisation's zone (`ReportExcelTest`);
  - validation accepts the four; `/reports/sources` lists `optional`.
- **Vitest:** `report-field-labels.test.ts` adds the four labels and an empty value for a null. The builder test: the "All" state leaves the optional fields unticked, "Select all" excludes them, and ticking one from "All" keeps the standard fields.
- **Gates:** full sweep; `gates.sh mysql` in CI.
- **QA Audit:**
  - An attendance report for 2026-12-07 with the four columns ticked, on screen, CSV, Excel and PDF, shows E2's times in EAT.
  - The default attendance report and an existing scheduled report are unchanged.

### PR 4. Timesheet day drawer (`feat/timesheet-drawer-segments`)

- **Routing:** Sonnet implements; Opus gives a short review. Small, but it is the screen meant to explain a Late.
- **Files:** `src/src/features/reports/timesheet/day-drawer.tsx` (reuse `record-punches.tsx` and `segment-times-cell.tsx`; fix the empty marker).
- **Vitest:** `reports-timesheet-screen.test.tsx`: a late cell's drawer shows the second segment in at 13:50 next to "Late by 20", and E13's two records each show their half.
- **Gates:** `./scripts/gates.sh frontend`, then the full sweep.
- **QA Audit:** the Morning employee's 2026-12-07 cell opens to the segments and punches. December days are read per record because AR-SPLIT-14 starts on 2027-01-01; say so in the QA note, so two-record days are not mistaken for a defect.

### PR 5. Employee profile timeline (`feat/timeline-spans`)

- **Routing:** Sonnet implements; Opus reviews (controller response contract).
- **Files:**
  - `api/app/Http/Controllers/Api/V1/Employee/EmployeeAttendanceTimelineController.php`: a `spans` list per day from every record of the day;
  - `attendance-timeline-tab.tsx`: the selected day lists its spans;
  - generated files.
- **Pest:** E1 and E13 days return the expected spans; days with no record return `[]`.
- **Vitest:** `attendance-timeline-tab.test.tsx`.
- **Gates:** full sweep.
- **QA Audit:** a Morning employee's profile timeline shows both segments on 2026-12-07.

**Docs-only follow-ups** (BASELINE line, this file marked built): Sonnet, trivial, no cycle.

## 6. Out of scope, named so it is not assumed done

- Any engine change or re-rating.
- A "paid gap".
- More than two segments.
- A per-segment grace.
- Analytics charts.
- Webhook payload fields.
- The phone day strip and kiosk.
- An auto check-out marker.
- Correcting a midday punch (a correction carries only first in and last out).
- Showing plain-shift lunch breaks as two lines in the list.
- Fixing `returnFromGap()` (section 8).

## 7. Risks

- **Report shape drift.** Contained by `optional` and pinned by the empty-columns, preset and scheduled tests.
- **Lazy-load 500 in non-production.** `relationLoaded('shift')` guard plus the intelligence test.
- **Scramble typing.** If PHPDoc shapes are missing, the fields come out as `unknown`. Check the generated diff by eye in PR 1.
- **Payload size.** Small: a list of span pairs per row, beside `punches`, which is already larger.
- **A shift soft-deleted after use.** The relation is null, so `segments` is null. The spans still show.
- **The `breakEntries` refactor.** It touches a method the engine reads. It is behaviour-identical, pinned by the accuracy gate and three feature tests, and covered by the `days` mutation group when the owner next runs it.
- **Tenant isolation.** No new query and no `withoutGlobalScope`; the bypass inventory is unchanged.

## 8. Engine finding, recorded and not fixed here

`AttendanceEngine::returnFromGap()` differs from `absencesIn()` in two ways:

1. It counts an `in` with no `out` before it as a return. A terminal's `break_in` with no `break_out` before it writes exactly that (`processBreak` appends any `in` to an open record's `breaks`), so it is a live case, not only hand-written data. The display follows the paired absences, so that case still disagrees with the engine: in 08:30, `break_in` 13:50, out 17:30 counts a late return of 20 and shows `08:30, ., ., 17:30`. It is pinned by name in `RecordSegmentTimesTest` as this finding.
2. It does not clip to the record's span. A correction that moves a split record's check-out before a stored late return (E18 with the return at 14:00) leaves the record `late` by a return that is outside it.

In case 2 the second-segment column is empty and the Late cannot be explained on screen. It affects days before 2027-01-01 only; `DayMinutes` clips. Recommended: a `findings.php` entry and a separate engine ticket (Opus design, golden case first).

## 9. Open decisions for the owner

1. **Plain-shift lunch breaks.** Show the recorded times in the row detail only (recommended), or also two lines in the list? Two lines would bring tea breaks from terminal break buttons into the list.
2. **AR-SPLIT-16 as a Decided display rule** with an exemption and a Pest pin. Recommended yes: the register is where the screens' wording points.
3. **PR 5 (profile timeline) now or later.** Recommended now; it is small and the request was for every screen.
4. **The section 8 finding.** Recommended: triage it as an engine defect in its own ticket, outside this display work.
5. **A waiting break out after the return, on an open record.** In 08:30, out 12:30, back 13:30, terminal `break_out` 15:00, still open: the display shows `08:30, 12:30, 13:30, 15:00` while `check_out` is empty, so 15:00 reads as the second out. **Decided by the owner 2026-12-06: keep.** On an open record a waiting break out after the return shows as second out while `check_out` is empty, the same reading as example E10.
