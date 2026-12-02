# The triage of the surviving mutants of `ExpectedDays` and `TimesheetLedger`, the days group (2026-12-01)

**At a glance.** 51 mutants survived both the accuracy suite (`api/phpunit.accuracy.xml`) and the ordinary suite (`api/phpunit.mutation.xml` plus `tests/Feature/Reports`): 14 in `api/app/Services/Attendance/ExpectedDays.php`, 37 in `api/app/Services/Attendance/TimesheetLedger.php`. This document sorts them: **23 EQUIVALENT**, **13 KILLABLE-RULE**, **7 KILLABLE-NO-RULE**, **8 KILLABLE-GUARD**. The 28 killable mutants fall into 16 scenario groups (section 3). Only one group (G-ABS-WINDOW) suits a golden case with today's harness, and only after the oracle's reading of a dated peer is fixed (test support only); the rest are ordinary tests, almost all in `tests/Feature/Attendance/TimesheetLedgerTest.php` and `tests/Feature/Attendance/ExpectedDaysTest.php`. This document was written before any test: inputs only, expected values only where a rule gives them. The tests that followed, and the register rows, are in [BASELINE 25cr](BASELINE.md#25cr-the-days-group-28-surviving-mutants-now-fail-a-test-2026-12-01).

## 0. Method

- **Source read.** The checkout read was on `main` at `843915da5a` (2026-11-28), behind `origin/main` (`7b6bf976f2`, 2026-12-01). The mutation run's line numbers match `origin/main`: `ExpectedDays.php` is identical in both; `TimesheetLedger.php` on `origin/main` adds two lines in `cell()` (the `$dayOff` answer passed to `lateMinutes()`/`earlyMinutes()`, lines 263 to 266), which shifts everything after line 262 by two. All line numbers below are `origin/main`'s. Files were read with `git show origin/main:<path>`; nothing was checked out.
- **Ids.** Each id was taken from the mutation run's detail output, which prints the diff of each mutant, so no id rests on a guess about which operator on a line was changed. Ids were not recomputed.
- **"Observable"** is read strictly: a value returned by a public method (`ExpectedDays::leaveBetween()`, `TimesheetLedger::build()`), a figure in the timesheet API (`ReportController::timesheetRow()` passes every cell flag and the whole `totals` array to JSON), or an exception. EQUIVALENT is used only where no input to any of these changes. Where the timesheet path cannot show a difference but a direct call can, the class is KILLABLE-GUARD and the direct call is named.
- **What a golden case can read** (`tests/Accuracy/Support/engine.php`, `accuracyEngineAnswer()`): per day `class`, `code`, `absent`, `overtime` (the cell's by-type minutes), `worked_day`, `late_day`, `early_day`, and per record status, minutes and punches. The ledger is built for **one employee** only. It reads **no totals**, **no `late`/`early` cell flags**, **no `check_ok`**, and the fixture has **no rotation** and creates records **only through punches**. So almost every scenario below is an ordinary test.
- **Memo mutants.** `HolidayService::getHolidayDates()` already memoises the same question per instance (`HolidayService.php` lines 36 to 38, key tenant, branch, from, to). The outer per-branch memos in `ExpectedDays` and `TimesheetLedger` therefore save a method call, not a query: turning `??=` into `=` changes neither the result nor the query count. Only a call-count spy on `HolidayService` (Mockery `shouldReceive('getHolidayDates')->once()` per branch) would kill them. They are classed EQUIVALENT, and a spy test is not recommended: it would pin an internal detail, not a behaviour.

## 1. Summary

| File | EQUIVALENT | KILLABLE-RULE | KILLABLE-NO-RULE | KILLABLE-GUARD | Total |
|---|---:|---:|---:|---:|---:|
| `ExpectedDays.php` | 9 | 0 | 0 | 5 | 14 |
| `TimesheetLedger.php` | 14 | 13 | 7 | 3 | 37 |
| **Total** | **23** | **13** | **7** | **8** | **51** |

## 2. One row per mutant

`ED` is `ExpectedDays.php`, `TL` is `TimesheetLedger.php`.

| # | ID | File:line | Mutator | Class | Rule or reason | Group |
|---|---|---|---|---|---|---|
| 1 | `cea895ed811e3af5` | ED:97 | CoalesceEqualToEqual | EQUIVALENT | `onDate()` per-branch memo: a second call for the same branch asks `HolidayService` the same question, which its own memo answers with no query. Same result, same query count; only a call-count spy sees it. | none |
| 2 | `589d20920bb48ecf` | ED:106 | FalseToTrue | EQUIVALENT | `ShiftMatcher::workingOn()` sets `$working[$employee->id]` for every employee it is given (ShiftMatcher.php lines 208 to 210), so the `?? false` default is never reached. | none |
| 3 | `f4610afe84f10fba` | ED:142 | DecrementInteger | EQUIVALENT | Only the memo key changes (`-1` instead of `0` for no branch); the call still passes the real `branch_id`, and no branch has id 0 or -1 (auto-increment from 1), so keys still never collide. | none |
| 4 | `83c49a39efac67cf` | ED:143 | CoalesceEqualToEqual | EQUIVALENT | `between()` per-branch memo; as row 1. | none |
| 5 | `3fec84a5de0a62fb` | ED:198 | RemoveArrayItem (`id` from `get()`) | EQUIVALENT | Nothing reads `$request->id`: `orderBy('id')` is SQL, the `leaveType` BelongsTo eager load matches on `leave_type_id`, and `preventAccessingMissingAttributes` is not enabled (AppServiceProvider enables lazy-loading and discarding checks only). | none |
| 6 | `208191a5ca9aa9b5` | ED:201 | BooleanOrToBooleanAnd | EQUIVALENT | `start_date` and `end_date` are `NOT NULL` (`0001_01_01_000005_create_leave_tables.php` lines 58, 59) and the query's `whereDate` on both excludes NULL anyway, so both sides of the test are always false. | none |
| 7 | `f6c94da73298847a` | ED:205 | InstanceOfToTrue | EQUIVALENT | A BelongsTo relation property is `LeaveType` or null, so `instanceof LeaveType ? x : null` is `x`. | none |
| 8 | `6adfb9e91292b283` | ED:209 | RemoveStringCast | EQUIVALENT | `leave_types.kind` is `string(20)` not null, default `leave` (migration `2026_10_27_000004` line 59), with no cast in `LeaveType::casts()`: already a string. | none |
| 9 | `6b4dd2fad04187a9` | ED:211 | RemoveNullSafeOperator | KILLABLE-GUARD | With a request whose type row is gone, `$type->code` on null raises `ErrorException`; the original reads plain leave. Reachable only with a dangling `leave_type_id`. | G-ED-DANGLING |
| 10 | `922a6c241a0323c4` | ED:212 | RemoveDoubleCast | EQUIVALENT | `days` is `decimal:1`, so a numeric string such as `"0.5"`; PHP 8 compares a numeric string with a float numerically, and the column is `NOT NULL`. | none |
| 11 | `00f9e21f701f0e30` | ED:213 | IdenticalToNotIdentical | KILLABLE-GUARD | `is_paid` reads true for every type that exists (an unpaid type reads paid), and raises `ErrorException` for a gone type. No caller reads `is_paid` (only `TimesheetLedger` consumes `leaveBetween()`, and it reads `kind`, `follows_art85`, `type_code`, `half_day`): visible by a direct call only. | G-ED-LEAVE-DETAIL, G-ED-DANGLING |
| 12 | `e0bf59dd15439a73` | ED:213 | BooleanOrToBooleanAnd | KILLABLE-GUARD | `is_paid` reads false for every type that exists (a paid type reads unpaid); `ErrorException` for a gone type. Direct call only, as row 11. | G-ED-LEAVE-DETAIL, G-ED-DANGLING |
| 13 | `eb4bc4066ac00bb7` | ED:213 | RemoveArrayItem (`is_paid`) | KILLABLE-GUARD | The key disappears from `leaveBetween()`'s answer; nothing reads it. Direct call only. | G-ED-LEAVE-DETAIL |
| 14 | `d88b7b265922d86c` | ED:216 | MaxToMin | KILLABLE-GUARD | A request starting before `$from` fills days before the period too. The ledger only looks up the period's days, so the timesheet cannot show it; `leaveBetween()` called directly returns the extra days. | G-ED-LEAVE-DETAIL |
| 15 | `be859acda24eca93` | TL:102 | BooleanOrToBooleanAnd | KILLABLE-GUARD | With no employees, the mutant goes on and reads `$first->tenant_id` on null (`ErrorException`); the original returns the days and no rows. (`TimesheetReport::rows()` never passes an empty chunk, so a direct call is needed.) | G-TL-EMPTY |
| 16 | `46e6cd31c4e0d1f6` | TL:145 | RemoveArrayItem (`id`) | EQUIVALENT | The decided-lateness query's models are read only by `groupBy('employee_id')` and `PayrollEngine::decidedLatenessOf()`, which reads `metadata` alone (PayrollEngine.php lines 1915 to 1927). | none |
| 17 | `88c82a809ebe6b51` | TL:145 | RemoveArrayItem (`tenant_id`) | EQUIVALENT | As row 16; `tenant_id` is read only by `AttendanceRecord::tenantZone()`, which no code on these models calls. | none |
| 18 | `7bd93b3b180de4a0` | TL:145 | RemoveArrayItem (`date`) | EQUIVALENT | As row 16; the date filter is SQL and `date` is never read from these models. | none |
| 19 | `b34e9c5f7eca5fba` | TL:160 | MinToMax | KILLABLE-RULE | AR-ABS-05. For a period that ended before yesterday, the "attendance in use" window runs on to yesterday, so a record made after the period makes the period's empty workdays absent. | G-ABS-WINDOW (golden) |
| 20 | `384349d75f6c4c26` | TL:167 | CoalesceEqualToEqual | EQUIVALENT | Per-branch memo, as row 1: `HolidayService` answers the repeat from its own memo with no query. | none |
| 21 | `7863caa8089a0f1e` | TL:167 | CoalesceRemoveLeft (`[$branch ?? 0]` to `[0]`) | KILLABLE-RULE | AR-ABS-03, AR-OT-01, AR-OT-02, AR-OT-11. Every employee takes the first employee's branch holidays for the overtime tally, so another branch's holiday makes a workday's overtime holiday overtime. | G-TL-BRANCH |
| 22 | `18d49778151738ee` | TL:167 | DecrementInteger (`?? -1`) | EQUIVALENT | As row 3: the key for no branch becomes -1, which no branch id equals. | none |
| 23 | `eb8eddc5dfae1d38` | TL:167 | IncrementInteger (`?? 1`) | KILLABLE-RULE | AR-ABS-03, AR-OT-01, AR-OT-11. The key for no branch becomes 1, which collides with the branch whose id is 1: a person with no branch shares that branch's holidays (or the reverse, by order). Needs a branch with id 1. | G-TL-BRANCH |
| 24 | `c6f1dd9efd161ca5` | TL:173 | BooleanAndToBooleanOr | KILLABLE-GUARD | An open record (check-in only) is handed to `PeriodOvertime::tally()`. It earns nothing (both windows are null without a check-out) and is ignored by the overlap test, but `tally()` adds `day => 0` to `by_day` for each limited type (`overtime.limited_types` is normal, night), so `totals.overtime_by_day` gains a key payroll's own tally does not have (`PayrollEngine` filters `whereNotNull('check_out')`). No limit flag changes (0 is over no limit). | G-TL-OPEN |
| 25 | `192f4783af3c45e9` | TL:177 | CoalesceRemoveLeft (rotation rest days to `[]`) | KILLABLE-RULE | AR-SHIFT-03, AR-OT-02, AR-OT-12. A rotation's rest day falls back to the shift's or the organisation's week, so work on it is not rest-day overtime. | G-TL-ROTATION |
| 26 | `f947723941d40d59` | TL:190 | TrueToFalse | EQUIVALENT | `$duplicates` is read only through `isset($duplicates[...])` (lines 260 and 460), and `isset()` is true for a `false` value: only null fails it. | none |
| 27 | `bcba67a04662d85a` | TL:254 | NotIdenticalToIdentical | KILLABLE-RULE | AR-ABS-04 (absent: no record that holds a punch). A record with no punch at all counts as attended (the day reads present), and a check-out-only record does not (the day reads absent). | G-TL-NO-PUNCH |
| 28 | `e75859a87cef247c` | TL:262 | RemoveIntegerCast | EQUIVALENT | `Collection::sum()` of a closure typed `: int` is an int (a reduce from 0 with `+`); minutes cannot overflow. | none |
| 29 | `b4585c2105fa1899` | TL:264 | BooleanOrToBooleanAnd | EQUIVALENT | `$dayOff` becomes false on a rest day or holiday, so late and early minutes are computed there, but lines 273 to 278 reset late, early and both flags for every kind but WORKDAY. A non-null `$dayOff` is passed either way, so `AttendanceEngine::isDayOff()` makes no query in either. | none |
| 30 | `290f698b51a1b71a` | TL:265 | RemoveIntegerCast | EQUIVALENT | As row 28. | none |
| 31 | `125211571989e043` | TL:266 | RemoveIntegerCast | EQUIVALENT | As row 28. | none |
| 32 | `cc39d06faaf95cfa` | TL:269 | BooleanOrToBooleanAnd | KILLABLE-NO-RULE | A late day that also leaves early (status `late`, early minutes above 0) loses its `early` flag and is not counted in `early_days`. The register gives the minutes (AR-MIN-03) and the status (AR-STATUS-04), not whether the timesheet counts that day as an early day. | G-TL-LATE-EARLY |
| 33 | `07d7034975df563c` | TL:269 | IncrementInteger (`$early > 1`) | KILLABLE-NO-RULE | As row 32, for a late day with exactly 1 early minute. | G-TL-LATE-EARLY |
| 34 | `86270e599af3da42` | TL:276 | FalseToTrue | KILLABLE-RULE | AR-STATUS-08, AR-MIN-06. Every rest-day, holiday, leave and not-employed cell gets `late: true` (the API's cell flag); the code and totals are unchanged. | G-TL-DAYOFF-FLAGS |
| 35 | `1a5cebd2fb0a2778` | TL:277 | FalseToTrue | KILLABLE-RULE | As row 34, for `early`. | G-TL-DAYOFF-FLAGS |
| 36 | `90d4285c8dba8c60` | TL:356 | DecrementInteger (`short_minutes` from -1) | KILLABLE-NO-RULE | `totals.short_minutes` (and the report's `short_hours`) is 1 minute low for every row. No register row defines short minutes. | G-TL-SHORT |
| 37 | `a1a7644670d8518a` | TL:356 | IncrementInteger (`short_minutes` from 1) | KILLABLE-NO-RULE | As row 36, 1 minute high. | G-TL-SHORT |
| 38 | `5fd37721a5fa023e` | TL:359 | DecrementInteger (`scheduled_minutes` from -1) | KILLABLE-RULE | AR-SPLIT-01 (a shift's scheduled minutes), AR-ABS-01 (which days are workdays): `totals.scheduled_minutes` is 1 low for every row. | G-TL-SCHEDULED |
| 39 | `0b65329fc94014bb` | TL:359 | IncrementInteger (`scheduled_minutes` from 1) | KILLABLE-RULE | As row 38, 1 high. | G-TL-SCHEDULED |
| 40 | `ae9ea23ba03bb20e` | TL:364 | RemoveArrayItem (`overtime_skipped`) | KILLABLE-RULE | AR-OT-07 (overlapping records pay once: the longest, the lowest id on a tie). The list of records passed over vanishes from the totals the API returns. Nothing in `api/app` or `src/src` reads it beyond that. | G-TL-DUPLICATE |
| 41 | `87191b29186a28bb` | TL:378 | DecrementInteger | KILLABLE-RULE | AR-ABS-01, PYR-PRO-01. Each not-employed day subtracts 1 from `employed_days`, which drives `payable_days` and the row's `paid` status (`TimesheetReport` lines 286, 338). | G-TL-HIRE |
| 42 | `c141e37d29102529` | TL:378 | IncrementInteger | KILLABLE-RULE | As row 41: not-employed days count as employed. | G-TL-HIRE |
| 43 | `b4aebbcf195b37ec` | TL:390 | IncrementInteger (`max(1, …)`) | KILLABLE-NO-RULE | Every past workday with a code that is not absent adds at least 1 short minute, even when the person worked the full schedule or more. No register row defines short minutes. | G-TL-SHORT |
| 44 | `6533f28ea39c36c6` | TL:406 | CoalesceRemoveLeft | KILLABLE-RULE | AR-ABS-01 (each workday a request covers is a leave day). `leave_by_code` counts each code once, however many days. The existing tests have one day per code, so they agree with it. | G-TL-LEAVE-COUNT |
| 45 | `ef0c102a1d33f361` | TL:453 | NotIdenticalToIdentical | KILLABLE-GUARD | Inside `consistent()`: a record with no punch counts as attended, so `check_ok` turns false on a correct row (and a check-out-only record the reverse). `check_ok` is a self-check, not a business figure. | G-TL-NO-PUNCH |
| 46 | `ceb89b9e2d059ba6` | TL:458 | PlusEqualToMinusEqual | EQUIVALENT | A cell is ABSENT only when `cell()` found no attended record (`workdayCode()` line 314). `consistent()` applies the same filter to the same `recordsByDay->get($day)` and the same kind, so `ABSENT && attended->isNotEmpty()` is always false and `absentWithRecords` stays 0 whatever is added. It is a tripwire for the two filters drifting apart, which a single mutant cannot cause. | none |
| 47 | `6f6ac1fa663bc625` | TL:458 | DecrementInteger (`? 0 : 0`) | EQUIVALENT | As row 46. | none |
| 48 | `551da9d1b67ebe2f` | TL:458 | IncrementInteger (`? 2 : 0`) | EQUIVALENT | As row 46. | none |
| 49 | `413226bb435a968e` | TL:461 | RemoveIntegerCast | EQUIVALENT | As row 28. | none |
| 50 | `395c7e763f4302f6` | TL:493 | CoalesceRemoveLeft (`$current = null`) | KILLABLE-NO-RULE | The last exception listed for a day wins instead of the highest-ranked. Reconciliation sorts a day's exceptions by type name (AttendanceReconciliation.php line 309), so `missed_punch` comes before `unresolved_conflict`: a day with both reads the conflict, and its code moves from M to P. No register row defines the timesheet's M code or the ranking. | G-TL-EXCEPTION-RANK |
| 51 | `8b0f1a24b13b8cdb` | TL:494 | SmallerToGreaterOrEqual | KILLABLE-NO-RULE | As row 50: an exception of lower rank, or equal rank, replaces the one held. | G-TL-EXCEPTION-RANK |

## 3. Scenario groups

Each group gives the smallest scenario, the field that moves (original, then mutant), where it belongs, and the test. Values are given only where a rule settles them, or where the mutant's change is plain arithmetic on a value the scenario fixes.

### G-ABS-WINDOW: attendance recorded after the period (golden case). Kills 19 (`b34e9c5f7eca5fba`).
- **Rule:** AR-ABS-05 ("An organisation with no attendance recorded in the period has no absences").
- **Scenario:** the existing `GC-ABS-008` shape in `api/tests/Accuracy/cases/expected-days.php`: S1, no punches, the day read is Tuesday 2026-10-13. Add a peer record **after** the period: `setup => ['peer' => '2026-10-15']` and `now => '+3 10:00'` (Friday 2026-10-16, so yesterday is 2026-10-15). The ledger's period is 2026-10-13 alone.
- **Moves:** day 2026-10-13 `code`. Original: the window is 2026-10-13 to 2026-10-13, no record, so not absent (`code` null, `absent` false, as GC-ABS-008 types it). Mutant: the window runs to 2026-10-15, finds the peer, so `A`.
- **Test:** a new golden case, e.g. `$case('GC-ABS-009', ['AR-ABS-05'], 'register', ['class' => 'workday', 'code' => null], ['now' => '+3 10:00', 'setup' => ['peer' => '2026-10-15']])`. Goes through `accuracySend` like the others.
- **The oracle must change first, or `OracleCasesTest` fails on this case.** `tests/Accuracy/Oracle/CaseAdapter.php` line 159 reads AR-ABS-05 as `! empty($setup['peer']) || $records !== []`: any peer, of any date, makes the organisation one that records attendance. It would answer `A` for GC-ABS-009 and disagree with the hand value. The fix is in test support only: a peer dated outside the days read (or after yesterday) does not count. Every existing case uses `peer => true` or a peer on the day read (GC-ABS-003), so none moves. Without that change the case belongs in an ordinary test (`TimesheetLedgerTest.php`: the same two records, period 2026-10-13 alone, `absent_days` 0), plus a note for the oracle's reading.
- **Register gap found:** for the current month the code counts attendance only up to yesterday (`min($toDay, $yesterday)`). An organisation whose only record in the period is today's has no absences on earlier workdays, although AR-ABS-05 read literally ("recorded in the period") would count today's record. AR-ABS-05 should say "in the period up to yesterday" or be ruled.

### G-TL-BRANCH: two employees, two branches, one branch holiday. Kills 21 (`7863caa8089a0f1e`) and 23 (`eb8eddc5dfae1d38`).
- **Rules:** AR-ABS-03 (a branch holiday applies to that branch's people only), AR-OT-01 (on a workday overtime is time after the shift's end), AR-OT-02 and AR-OT-11 (on a holiday the whole span is holiday overtime).
- **Scenario:** a branch created with **`'id' => 1`, forced** (fixed so the `?? 1` mutant collides on SQLite and MariaDB alike; MariaDB does not reset auto-increment between tests), and a holiday on Wednesday 2026-10-14 for that branch only. Employee A in branch 1, employee B with `branch_id` null, **A first in the collection**. Both on the default shift (08:30 to 17:30, 60 minute break). B has one record on 2026-10-14, 08:30 to 19:00. Build the ledger once for `[A, B]`.
- **Moves:** B's cell 2026-10-14 `overtime` and B's `totals.overtime`. Original: the day is a workday for B (AR-ABS-03), so `['normal' => 90]` (AR-OT-01), holiday 0. Both mutants: B is given branch 1's holidays, so the whole 630 minutes is holiday overtime. B's cell `kind` stays WORKDAY in both (it comes from `ExpectedDays`), and `check_ok` stays true, so the overtime figure is the only witness.
- **Test:** ordinary, `tests/Feature/Attendance/TimesheetLedgerTest.php`. (A golden case cannot: its ledger holds one employee.)

### G-TL-ROTATION: work on a rotation's rest day. Kills 25 (`192f4783af3c45e9`).
- **Rules:** AR-SHIFT-03 (a rotation's rest day is a rest day and does not fall through), AR-OT-02 (on a rest day the whole span is overtime, no break subtracted), AR-OT-12 (all of it rest-day overtime).
- **Scenario:** an employee on a rotation (as set up in `tests/Feature/ShiftRotationMatchingTest.php`) whose pattern makes a weekday, say Wednesday 2026-10-14, a rest day. A record that day 08:30 to 17:30 with no shift (or with a shift that works Wednesdays).
- **Moves:** cell 2026-10-14 `overtime` and `totals.overtime.rest_day`. Original: `['rest_day' => 540]`. Mutant: the fallback reads the organisation's week (or the shift), calls it a workday, and with no shift there is no overtime (AR-OT-08), so nothing; with a 08:30 to 17:30 shift also nothing.
- **Test:** ordinary, `TimesheetLedgerTest.php`; can also assert `totals.overtime === $payroll->attendanceFigures(...)['overtime']`, as the existing payroll test does.

### G-TL-NO-PUNCH: a record that holds no punch. Kills 27 (`bcba67a04662d85a`) and 45 (`ef0c102a1d33f361`).
- **Rules:** AR-ABS-04 for the code (row 27); row 45 is the self-check (GUARD).
- **Scenario:** `tlFortnight()` (which already makes 2026-10-20 an absent workday, with attendance in use) plus a record on 2026-10-20 with `check_in` and `check_out` both null (status pending; the column is nullable).
- **Moves:** original: 2026-10-20 `code` ABSENT, `worked` false, `check_ok` true. Mutant 27: `code` PRESENT, `worked` true, and `check_ok` false (present days no longer match attended workdays). Mutant 45: `code` ABSENT, `check_ok` false. Checked: reconciliation does not list the punch-less record as a missed punch (`recordsToReview()` takes an open record only when `check_in` is not null, AttendanceReconciliation.php line 590), and with lateness deductions off a `pending` status is not reviewed, so under mutant 27 the code is P, not M.
- **Variant** (same kill, other direction): a record with `check_in` null and `check_out` set is a punch, so not absent by AR-ABS-04; mutant 27 calls it absent.
- **Test:** ordinary, `TimesheetLedgerTest.php`. A golden case cannot make a record with no punch.

### G-TL-LATE-EARLY: a late day with 1 early minute. Kills 32 (`cc39d06faaf95cfa`) and 33 (`07d7034975df563c`).
- **Rule:** none decides the day count (NO-RULE). AR-MIN-03 gives the minutes (late plus early) and AR-STATUS-04 keeps the status `late`. AR-STATUS-03 even defines early leave on a *present* day. **The register needs an Implemented row**, e.g. "On the timesheet a late day with early minutes carries both flags and is counted in `late_days` and in `early_days`; its code is L (late outranks early). Source: `TimesheetLedger::cell()`, `workdayCode()`."
- **Scenario:** a shift 08:30 to 17:30 with grace 0 and early departure 0 (as fixture S4). One record on a past workday, 08:31 to 17:29, status `late`.
- **Moves:** the cell's `early` flag and `totals.early_days`. Original: `early` true, `early_days` 1 (with `early_minutes` 1, `late_minutes` 1, code LATE). Both mutants: `early` false, `early_days` 0. The minutes and the code are unchanged, so a golden case (which reads the minutes and the code) cannot see it.
- **Test:** ordinary, `TimesheetLedgerTest.php`, beside "counts a late day by its minutes and an early day by its own".

### G-TL-DAYOFF-FLAGS: flags on a rest day. Kills 34 (`86270e599af3da42`) and 35 (`1a5cebd2fb0a2778`).
- **Rules:** AR-STATUS-08 (on a day off a record is never late or early), AR-MIN-06.
- **Scenario:** `tlFortnight()`, Saturday 2026-10-17 (a rest day with a record 09:00 to 12:00) and Sunday 2026-10-18 (no record). Use rest days, not leave days: a record on a leave day is AR-ABS-08 (Undecided).
- **Moves:** each cell's `late` and `early`. Original: false. Mutants: `late` true (row 34) or `early` true (row 35). The code, the minutes and the totals do not move.
- **Test:** ordinary, two lines added to "does not rate a punch on a rest day late or early" in `TimesheetLedgerTest.php`.

### G-TL-SHORT: a full day is not short. Kills 36 (`90d4285c8dba8c60`), 37 (`a1a7644670d8518a`) and 43 (`b4aebbcf195b37ec`).
- **Rule:** none (NO-RULE). **The register needs an Implemented row**, e.g. "Short minutes: for each workday that is over and has a code, scheduled minus worked when positive, else 0; an absent day its scheduled minutes in full; a pending day nothing. Counted per day. Source: `TimesheetLedger::totals()`." (`docs/ATTENDANCE-RULES.md` has no row for short minutes; the report's `short_hours` shows it.)
- **Scenario:** one past workday on the default shift worked 08:30 to 17:30 (worked 480 = scheduled 480), period that one day.
- **Moves:** `totals.short_minutes`. Original 0. Row 36: -1. Row 37: 1. Row 43: `max(1, 0)` = 1.
- **Test:** ordinary, `TimesheetLedgerTest.php`. Can share the fixture with G-TL-SCHEDULED.

### G-TL-SCHEDULED: the period's scheduled minutes. Kills 38 (`5fd37721a5fa023e`) and 39 (`0b65329fc94014bb`).
- **Rules:** AR-SPLIT-01 (scheduled minutes: the window less `break_minutes` less the gap, 0 on a plain shift), AR-ABS-01 and AR-SHIFT-02 (the day is a workday on the default shift).
- **Scenario:** as G-TL-SHORT: one past workday on the default shift, period that day.
- **Moves:** `totals.scheduled_minutes`. Original 480 (08:30 to 17:30 less 60). Mutants 479 and 481. The existing test pins the cell's 480, not the total.
- **Test:** ordinary, `TimesheetLedgerTest.php`, in "measures a shift's scheduled minutes the way worked minutes are measured".

### G-TL-DUPLICATE: the list of records passed over. Kills 40 (`ae9ea23ba03bb20e`).
- **Rule:** AR-OT-07 (the longest record pays; the others are passed over).
- **Scenario:** the existing "counts the hours of a shift recorded twice once": records 08:30 to 18:00 and 08:31 to 17:59 on 2026-10-13.
- **Moves:** `totals.overtime_skipped`. Original: one entry, the 08:31 record as `record`, the 08:30 record as `kept`, date 2026-10-13. Mutant: the key is missing.
- **Test:** ordinary, one assertion added to that test in `TimesheetLedgerTest.php`.

### G-TL-HIRE: days employed for a joiner. Kills 41 (`87191b29186a28bb`) and 42 (`c141e37d29102529`).
- **Rules:** AR-ABS-01 (before the hire date is not employed), PYR-PRO-01 (`days_employed` counts from the hire date to the period's end, both included).
- **Scenario:** the existing "shows days before hire as not employed": hire 2026-10-14, period 2026-10-12 to 2026-10-25.
- **Moves:** `totals.employed_days` (and `not_employed_days`). Original: 12 (2026-10-14 to 2026-10-25), with 2 not employed. Row 41: 10. Row 42: 14. `MonthlyTimesheetTest` pins `employed_days` 14 on a scenario with no not-employed day, which is why both mutants survive it.
- **Test:** ordinary, one assertion added to that test in `TimesheetLedgerTest.php`.

### G-TL-LEAVE-COUNT: two days of one leave code. Kills 44 (`6533f28ea39c36c6`).
- **Rule:** AR-ABS-01 (each workday an approved request covers is a leave day). Which code a type maps to (`annual` to `annual_leave`) is `TimesheetCode::forLeave()`, already pinned by "names leave by the type's own fields".
- **Scenario:** one approved `annual` request over two workdays, Monday 2026-10-12 to Tuesday 2026-10-13.
- **Moves:** `totals.leave_by_code`. Original `['annual_leave' => 2]` (and `leave_days` 2). Mutant `['annual_leave' => 1]` (while `leave_days` stays 2).
- **Test:** ordinary, `TimesheetLedgerTest.php`.

### G-TL-EXCEPTION-RANK: a missed punch and a conflict on one day. Kills 50 (`395c7e763f4302f6`) and 51 (`8b0f1a24b13b8cdb`).
- **Rule:** none (NO-RULE). **The register needs an Implemented row**, e.g. "A workday with an unsettled missed punch or automatic check-out reads M on the timesheet, whatever else reconciliation lists that day; the ranking is missed punch, then automatic check-out, then absence, then the rest. Source: `TimesheetLedger::exceptionsByEmployee()`, `rank()`, `workdayCode()`."
- **Scenario:** a past workday (2026-10-13, now 2026-10-23) with a record 08:30 to 12:00 (status present), a second record checked in at 15:45 and never checked out (an open record counts once its check-in is more than 14 hours old, `recordsToReview()` line 590), and an `AttendanceConflict` for the employee with `resolution` pending and `record_a_id` one of that day's records (`openConflicts()` dates a conflict by its record A, lines 655 to 665). Reconciliation lists `missed_punch` then `unresolved_conflict` (it sorts a day's exceptions by type name). The order matters: `missed_punch` must be listed first; an `auto_checkout` beside it sorts first and would leave the code M under both mutants.
- **Moves:** the cell's `exception.type`, `code`, and `totals.missing_days`. Original: `missed_punch`, M, 1. Both mutants: `unresolved_conflict`, P, 0.
- **Test:** ordinary, `TimesheetLedgerTest.php`. Once the register row exists, a golden case could do it with punches (in 08:30, out 12:00, in 15:45, which AR-BREAK-02 makes a second record and a conflict; read the next morning), since a case reads `code`.

### G-TL-OPEN: an open record adds no overtime day. Kills 24 (`c6f1dd9efd161ca5`).
- **Class:** GUARD (agreement with payroll's own tally; no business figure moves).
- **Scenario:** `tlFortnight()` already has an open record on 2026-10-19 (check-in 08:30, no check-out).
- **Moves:** `totals.overtime_by_day`. Original: no key `2026-10-19`, and equal to `PayrollEngine::gatherOvertimeByType($employee, $from, $to, $rules)['by_day']`. Mutant: an extra `'2026-10-19' => 0`.
- **Test:** ordinary, one assertion added to "totals the same overtime, unpaid leave and sick days that payroll reads" in `TimesheetLedgerTest.php`: `expect($totals['overtime_by_day'])->toBe($payroll->gatherOvertimeByType(...)['by_day'])`.

### G-TL-EMPTY: no employees. Kills 15 (`be859acda24eca93`).
- **Scenario:** `build(collect(), 2026-10-12, 2026-10-25, $rules)`.
- **Moves:** original returns the 14 days and `employees` `[]`; the mutant raises `ErrorException` (reading `tenant_id` on null).
- **Test:** ordinary, `TimesheetLedgerTest.php`.

### G-ED-LEAVE-DETAIL: `leaveBetween()` called directly. Kills 11 (`00f9e21f701f0e30`), 12 (`e0bf59dd15439a73`), 13 (`eb4bc4066ac00bb7`), 14 (`d88b7b265922d86c`).
- **Class:** GUARD. `is_paid` is **dead output**: no caller reads it. The alternative to a test is deleting the key (and its docblock entry), which removes rows 11 to 13 with no test.
- **Scenario:** one employee, a paid type (`is_paid` true) and an unpaid type (`is_paid` false). Request P (paid) 2026-09-28 to 2026-10-02, request U (unpaid) 2026-10-06 to 2026-10-06. Call `leaveBetween(collect([$employee]), 2026-10-01, 2026-10-31)`.
- **Moves:** the keys returned for the employee: original exactly 2026-10-01, 2026-10-02 and 2026-10-06; row 14 also returns 2026-09-28 to 2026-09-30. `is_paid` on 2026-10-01: original true; row 12 false; row 13 key missing. `is_paid` on 2026-10-06: original false; row 11 true.
- **Test:** ordinary, `tests/Feature/Attendance/ExpectedDaysTest.php`.

### G-ED-DANGLING: a request whose type row is gone. Kills 9 (`6b4dd2fad04187a9`), 11 and 12 (second witness).
- **Class:** GUARD. The comment at line 204 ("a request whose type row is gone reads as plain leave") is the only statement of it. A soft-deleted type is still read (`withTrashed`), and a hard delete cascades to the request (`leave_requests.leave_type_id` is `cascadeOnDelete`). Turning the foreign key check off does not help in a test: `tests/Pest.php` uses `RefreshDatabase`, each test runs in a transaction, and SQLite ignores `PRAGMA foreign_keys` inside one, so the delete would still cascade. The type is null only when the `BelongsToTenant` scope hides it. Alternatively, if that is judged unreachable, the branch could be removed.
- **Scenario:** a `LeaveType` created under a **second organisation**, and an approved request in the employee's organisation on Monday 2026-10-12 whose `leave_type_id` is that type. The foreign key is satisfied, but the eager load runs under the employee's organisation and the scope hides the type, so `$type` is null. This works on SQLite and MariaDB alike. Call `leaveBetween()` (or build the ledger) with the employee's organisation current.
- **Moves:** original: `kind` `leave`, `follows_art85` false, `type_code` null, `is_paid` true, so the ledger cell reads OTHER_LEAVE. Rows 9, 11 and 12 raise `ErrorException` (a property read on null).
- **Test:** ordinary, `tests/Feature/Attendance/ExpectedDaysTest.php`.

## 4. Notes for whoever writes the tests

- `tests/Feature/Reports` is not in `api/phpunit.mutation.xml` on `origin/main` (the suite lists `tests/Feature/Attendance`, `tests/Feature/Payroll`, `tests/Unit` and seven named files). Every ordinary test above is placed in `tests/Feature/Attendance`, so the mutation run collects it without changing the XML.
- None of the 23 EQUIVALENT rows can be killed by a result. The three memo rows (1, 4, 20) could be killed only by a spy on `HolidayService`; that is not recommended (section 0). The two memo-key rows (3, 22) cannot be killed at all while no branch has id 0 or -1.
- Three register rows were needed before the NO-RULE groups could be golden cases: short minutes (G-TL-SHORT), the early count of a late day (G-TL-LATE-EARLY), and the M code with its ranking (G-TL-EXCEPTION-RANK). They were added as AR-MIN-11, AR-STATUS-09 and AR-ABS-09 (Implemented), and the wording gap about AR-ABS-05 and today's record (G-ABS-WINDOW) as AR-ABS-10 (Undecided). No golden case cites them yet.
