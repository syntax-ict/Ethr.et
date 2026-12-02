# The triage of the surviving mutants of the shift code, the shifts group (2026-12-02)

**At a glance.** 99 mutants survived both the accuracy suite (`api/phpunit.accuracy.xml`) and the ordinary suite (`api/phpunit.mutation.xml`): 49 in `api/app/Models/Shift.php`, 38 in `api/app/Services/Attendance/ShiftMatcher.php`, 7 in `api/app/Services/Shift/ShiftRotationResolver.php`, 3 in `api/app/Models/ShiftRotation.php` and 2 in `api/app/Models/ShiftRotationStep.php`. This document sorts them: **39 EQUIVALENT**, **25 KILLABLE-RULE**, **7 KILLABLE-NO-RULE**, **28 KILLABLE-GUARD**. The 60 killable mutants fall into 20 scenario groups (section 3). One group (G-SH-SPLIT-TIMES) suits a golden case today, through two new named fixture shifts; the rest are ordinary tests. Before any test is written, read section 6: the ordinary suite's coverage pass does not collect the seven test files `phpunit.mutation.xml` names one by one, `tests/Feature/ShiftEngineTest.php` and `tests/Feature/ShiftRotationMatchingTest.php` among them, and those appear to kill several of these mutants already. The register gaps are in section 5; no place was found where the code contradicts a register row. This document was written before any test: inputs only, expected values only where a rule gives them, in the shape of [the days group's triage](MUTATION-DAYS-TRIAGE-2026-12-01.md).

## 0. Method

- **Source read.** The worktree read was on branch `test/shifts-survivors` at `origin/main` `afc76a1581`. The mutation run measured `d45bbb8bc3`; `git diff d45bbb8bc3 HEAD` on the five source files is empty, so every line number below is the run's and the file's.
- **Ids.** Each id, file, line and mutator was taken mechanically from the headings of the run's detail output, which prints each mutant's diff, and the table was checked against the run's list of 99 ids: same set, no duplicates. Ids were not recomputed.
- **"Observable"** is read strictly: a value returned by a public method (`ShiftMatcher::match()`, `rotationRestDays()`, `rotationRestDaysBetween()`, `workingDays()`, `workingOn()`, `workingBetween()`, `shiftsBetween()`, `forPunch()`; `ShiftRotationResolver::shiftFor()`, `offsetFor()`; `Shift::crossesMidnight()`, `windowOn()`, `segmentsOn()`, `gapMinutesOn()`, `scheduledMinutesOn()`, `isSplit()`, `isMiddayCheckOutAt()`), a field in an API response, a persisted value, or an exception. EQUIVALENT is used only where no input to any of these changes.
- **KILLABLE-GUARD** is used as in the days group (only through a null, an empty input, an exception path, a direct call or a value the API refuses), and also for a difference that shows only as an API field's JSON type (a boolean read back as `1`, an integer returned as `"15"`). The generated contract (`src/src/api/generated.ts`) decides those, not the register, so they are not register gaps.
- **Inputs the API refuses.** `ShiftRules` (`api/app/Http/Requests/Shift/Concerns/ShiftRules.php`) refuses an end equal to the start (`different:start_time`), times with seconds (`date_format:H:i`), one split time without the other, and split times out of the order start, split out, split in, end, or making a segment shorter than 30 minutes. A mutant that differs only on such a shift is GUARD, except where a register row settles the answer and the shift can still reach the engine through another writer (rows 60, 63 and 65, section 5).
- **Seconds in stored times.** MariaDB returns a `TIME` column as `HH:MM:SS`; the SQLite test database returns what was written, and every fixture writes `HH:MM`. Mutants that change how many characters of a time are read survive on SQLite and move on the production shape. Where a scenario needs this, it stores the time with seconds, as `tests/Feature/Shift/ShiftSegmentsModelTest.php` already does.
- **Parsing checks.** Three mutant families rebuild the string `Carbon::parse()` reads (`date.time` with no space, a leading space, the time first). PHP's own parser was run on every minute of every seventh day from 2024-01-01 to 2026-12-30, and on eight fixed times on every day, in `Africa/Addis_Ababa`: each rebuilt string gives the same instant as the original. The same check showed that four characters of a time (`"12:3"`) read as 12:03, and six characters of a time with seconds (`"12:00:"`) throw. These checks ran PHP's date parser only, never the code under test.
- **The memo row (31) is not classed as the days group's were.** There, `HolidayService` already memoised the same question, so an outer memo saved a method call and nothing else. `ShiftMatcher::defaults()` has nothing below it: turning `??=` into `=` adds two queries per call and lets a default changed between two calls on one instance be seen. Both are observable, so the row is GUARD, not EQUIVALENT.
- **Out of scope.** 33 mutants survived the accuracy suite but not the ordinary suite. They are assumed killed by the ordinary suite and not triaged here; that was not proven per id. Five mutants timed out in the accuracy run and are not in the input; section 4 reads them.
- **What a golden case can read** (`tests/Accuracy/Support/engine.php`): per day `class`, `code`, `absent`, `overtime`, `worked_day`, `late_day`, `early_day`, and per record status, late, early, worked minutes and punches, for **one employee** whose shift is a named fixture assigned to them alone from 2024-01-01. It has **no** department, branch or default assignment, **no** rotation, **no** default shift and **no** second dated assignment. A shift other than a fixture must be added to `tests/Accuracy/fixtures/shifts.php` under a new name: `engine.php` applies `setup['shift']` overrides, but the oracle (`Oracle/CaseAdapter.php` line 77) reads the named fixture only, so an override would make the two disagree. `Generator/MonthGenerator.php` draws S1, S3 and S2 by name (line 61), so a new fixture is never drawn into generated months.

## 1. Summary

| File | EQUIVALENT | KILLABLE-RULE | KILLABLE-NO-RULE | KILLABLE-GUARD | Total |
|---|---:|---:|---:|---:|---:|
| `Shift.php` | 17 | 8 | 2 | 22 | 49 |
| `ShiftMatcher.php` | 15 | 16 | 4 | 3 | 38 |
| `ShiftRotationResolver.php` | 5 | 0 | 1 | 1 | 7 |
| `ShiftRotation.php` | 0 | 1 | 0 | 2 | 3 |
| `ShiftRotationStep.php` | 2 | 0 | 0 | 0 | 2 |
| **Total** | **39** | **25** | **7** | **28** | **99** |

## 2. One row per mutant

`SM` is `ShiftMatcher.php`, `SRR` is `ShiftRotationResolver.php`, `SR` is `ShiftRotation.php`, `SRS` is `ShiftRotationStep.php`, `SH` is `Shift.php`. Rows are in the order of the run's detail output.

| # | ID | File:line | Mutator | Class | Rule or reason | Group |
|---|---|---|---|---|---|---|
| 1 | `c068c300c351e402` | SM:54 | RemoveArrayItem | KILLABLE-RULE | AR-SHIFT-01, AR-SHIFT-02. `match()` asks for the candidates of no one, so the query has no owner predicate and returns every assignment of the organisation in force that day, and `match()` does not filter by owner (only the batch methods call `ownedBy()`). A person with no assignment of their own takes a colleague's employee-level shift, which also outranks their own department's. | G-SH-LEVELS |
| 2 | `ae0239be1eaf2d26` | SM:81 | IdenticalToNotIdentical | KILLABLE-RULE | AR-SHIFT-02, AR-SHIFT-03, AR-ABS-02, AR-OT-02, AR-OT-12. `rotationRestDays()` answers nothing when the organisation's default is a rotation and the person has no rotation assignment, so payroll (`PayrollEngine` line 1971, `PeriodOvertime` line 71) falls back to the record's shift or the working week, and work on the default rotation's rest day stops being rest-day overtime. With no default rotation the loop records nothing anyway, so that side is unchanged. | G-SH-DEFAULT-REST |
| 3 | `64a8b58a63b17c87` | SM:82 | RemoveEarlyReturn | EQUIVALENT | Without the early return the loop runs, but with no default rotation and only fixed assignments neither branch inside it (lines 93 and 95) can set a day, so the answer is the same empty array. | none |
| 4 | `4422f2c0ae8bf856` | SM:124 | IdenticalToNotIdentical | KILLABLE-RULE | As row 2, for `rotationRestDaysBetween()`, which the timesheet ledger reads (`TimesheetLedger` lines 122 and 174). | G-SH-DEFAULT-REST |
| 5 | `4601c4ebc0c4e55b` | SM:125 | RemoveEarlyReturn | KILLABLE-GUARD | The loop runs and sets no day, but each employee is still written (line 151), so the answer is one empty array per employee instead of an empty array. The only caller reads `$rotationRestDays[$id] ?? []`, the same for both: a direct call only. | G-SH-REST-SHAPE |
| 6 | `6be77de25f933171` | SM:171 | RemoveArrayItem | EQUIVALENT | With no owners the query loads every assignment of the organisation in the range, but `worksOn()` filters them through `ownedBy()` (line 349) before choosing, so the same assignments decide. One wider query, the same answer. | none |
| 7 | `b12d47bdd9f59087` | SM:323 | BooleanAndToBooleanOr | KILLABLE-NO-RULE | `shiftsBetween()` returns a fixed assignment's shift on that shift's rest days too (a fixed candidate always has its shift: the query requires an active one, so the null side never runs). The ledger does not move (scheduled minutes only on a WORKDAY, `TimesheetLedger` line 295, and `ShiftCoverage` filters to WORKDAY), but `TimesheetReport::dominantShifts()` counts every non-null day, and the default-shift path (line 314) still filters. No register row says what a day's shift is on a rest day. | G-SH-SHIFTS-BETWEEN |
| 8 | `11c7511382480984` | SM:335 | RemoveIntegerCast | EQUIVALENT | `assignable_id` is `unsignedBigInteger` and always comes from a query; PDO returns an integer column as an int on SQLite and MariaDB (Laravel's default options, `ATTR_STRINGIFY_FETCHES` false; `config/database.php` adds only an SSL option), and `$employee->id` is an int. Candidates are never built in memory. | none |
| 9 | `14dffca27aaa7dba` | SM:338 | FalseToTrue | EQUIVALENT | `candidates()` returns only rows whose `assignable_type` is one of the three classes (its owner predicate names them), so the `default` arm is never reached. | none |
| 10 | `d7dc1f1ca03a32c5` | SM:379 | UnwrapArrayUnique | EQUIVALENT | Duplicate ids in an SQL `IN` list select the same rows. | none |
| 11 | `29bf193c0db5fe01` | SM:379 | UnwrapArrayValues | EQUIVALENT | `whereIn()` binds the array's values and ignores its keys (`Builder::cleanBindings`, `Grammar::parameterize`). | none |
| 12 | `67e3638dd30cd2b5` | SM:380 | UnwrapArrayFilter | EQUIVALENT | A person with no department now adds a NULL to the `IN` list. `assignable_id IN (NULL)` matches no row, so a list of NULL alone keeps the department branch in the query but finds nothing, as the original's dropped branch did. | none |
| 13 | `73a9093607cf1488` | SM:380 | UnwrapArrayUnique | EQUIVALENT | As row 10. | none |
| 14 | `7762848f6e23d44d` | SM:380 | UnwrapArrayValues | EQUIVALENT | As row 11. | none |
| 15 | `da091d32605ee0cf` | SM:380 | RemoveArrayItem | KILLABLE-RULE | AR-SHIFT-01. Department assignments are never loaded, so a person whose only assignment is their department's falls through to the branch's or the default. | G-SH-LEVELS |
| 16 | `90ef831fbe2c1b15` | SM:381 | UnwrapArrayFilter | EQUIVALENT | As row 12, for branches. | none |
| 17 | `7c559ce56fe0189c` | SM:381 | UnwrapArrayUnique | EQUIVALENT | As row 10. | none |
| 18 | `099dd745fe0a602e` | SM:381 | UnwrapArrayValues | EQUIVALENT | As row 11. | none |
| 19 | `56c537ee1dbea912` | SM:381 | RemoveArrayItem | KILLABLE-RULE | AR-SHIFT-01. Branch assignments are never loaded. | G-SH-LEVELS |
| 20 | `31d2cb3bbd53440a` | SM:386 | UnwrapArrayFilter | EQUIVALENT | An empty owner list now reaches `whereIn()` with an empty array, which Laravel compiles to `0 = 1`, a disjunct that adds nothing. All three lists are empty only for an empty employee list, which no caller passes (`match()`, `rotationRestDays()` and `workingDays()` pass one person; the batch methods return early on an empty collection). | none |
| 21 | `0ad1f979a5794fd6` | SM:386 | ForeachEmptyIterable | KILLABLE-RULE | AR-SHIFT-01. No owner predicate at all: every assignment of the organisation is a candidate. Visible through `match()` and `rotationRestDays()`, which do not filter by owner, as row 1. | G-SH-LEVELS |
| 22 | `2d2c3d2045f359ac` | SM:387 | RemoveMethodCall | KILLABLE-RULE | As row 21. | G-SH-LEVELS |
| 23 | `622c5f91f1351a8f` | SM:409 | IdenticalToNotIdentical | KILLABLE-RULE | AR-SHIFT-01. Each level takes the candidates of the other levels: a person with their own assignment and a department or branch assignment gets the latest of the department and branch ones. | G-SH-LEVELS |
| 24 | `e204e9b891145d1c` | SM:409 | BooleanAndToBooleanOr | KILLABLE-RULE | AR-SHIFT-01. `effective_from` is NOT NULL (`0001_01_01_000004_create_attendance_tables.php` line 39), so the grouped test is always true and the level is ignored: the latest assignment of any level wins at the first level. | G-SH-LEVELS |
| 25 | `07346b872e8b7f03` | SM:411 | SmallerOrEqualToSmaller | KILLABLE-NO-RULE | An assignment no longer governs its own first day. No register row says an assignment applies from its `effective_from`, that day included (AR-SHIFT-01 uses the start date only to order assignments). | G-SH-BOUNDS |
| 26 | `78a4dacd88da9440` | SM:412 | GreaterOrEqualToGreater | KILLABLE-NO-RULE | An assignment no longer governs its last day. The model says `effective_to` is the last day the assignment applies (`ShiftAssignment` line 104); no register row says so. | G-SH-BOUNDS |
| 27 | `19c8147204a0cbf4` | SM:412 | GreaterOrEqualToSmaller | KILLABLE-NO-RULE | An assignment with an end date governs only days after it ended, and the candidate query already drops those, so it governs no day at all. Same missing row as row 26. | G-SH-BOUNDS |
| 28 | `43ecb42b4834b929` | SM:413 | RemoveStringCast | EQUIVALENT | The filter keeps only candidates with `effective_from` set (and the column is NOT NULL), so `format()` returns a string and the cast does nothing. | none |
| 29 | `5d76ba85ddbd5479` | SM:413 | RemoveNullSafeOperator | EQUIVALENT | As row 28: `effective_from` is never null here. | none |
| 30 | `9e128f597879f8d0` | SM:430 | BooleanOrToBooleanAnd | KILLABLE-GUARD | The early return now needs both to be null; with one null, `shiftFor()` receives null for a typed parameter and throws `TypeError`. The anchor is never null (`effective_from` is NOT NULL). The rotation is null only on a row that holds both a `shift_id` (which lets it pass the candidate query) and a rotation that is soft-deleted or another organisation's; no constraint forbids such a row (the model's docblock says "never both"). | G-SH-BOTH-COLUMNS |
| 31 | `48a4d22e0fadc692` | SM:449 | CoalesceEqualToEqual | KILLABLE-GUARD | The defaults are read on every call instead of once per instance. Unlike the memos in the days group, nothing below absorbs the repeat (section 0): each call costs two more queries, and a default changed between two calls on one instance is seen by the mutant and not by the original. | G-SH-MEMO |
| 32 | `f381d2b0f4b70e01` | SM:457 | TrueToFalse | KILLABLE-RULE | AR-SHIFT-02. The default rotation becomes an active rotation that is not the default (a crew rotation), which then overrides the default shift. | G-SH-DEFAULT |
| 33 | `d6f2f5a566f082f1` | SM:458 | TrueToFalse | KILLABLE-RULE | AR-SHIFT-02. Only an inactive default rotation is read: an active default rotation is ignored and the default shift (or nothing) applies. | G-SH-DEFAULT |
| 34 | `ee615b52b9145ab0` | SM:464 | TernaryNegated | KILLABLE-RULE | AR-SHIFT-02. The default shift is read only when a default rotation exists, where it is never used; with no default rotation the person has no shift. | G-SH-DEFAULT |
| 35 | `e683d453dc82f607` | SM:464 | IdenticalToNotIdentical | KILLABLE-RULE | As row 34. | G-SH-DEFAULT |
| 36 | `5e2505e27724908e` | SM:495 | AlwaysReturnNull | KILLABLE-RULE | AR-SHIFT-02. There is never a default shift. | G-SH-DEFAULT |
| 37 | `af4b640306de2e2f` | SM:497 | TrueToFalse | KILLABLE-RULE | AR-SHIFT-02. The default shift becomes the first active shift that is not the default. | G-SH-DEFAULT |
| 38 | `f2488de1a5432cfd` | SM:498 | TrueToFalse | KILLABLE-RULE | AR-SHIFT-02. Only an inactive default shift is read. | G-SH-DEFAULT |
| 39 | `78d403c4770e7899` | SRR:44 | SmallerToSmallerOrEqual | EQUIVALENT | Differs only for `cycle_days` 1, where the original computes `((d % 1) + 1) % 1`, which is 0, the value the mutant returns. | none |
| 40 | `2769d95e0576caa2` | SRR:44 | DecrementInteger | KILLABLE-GUARD | For a cycle of 0 (or a rotation with none) the original returns 0 and the mutant divides by zero (`DivisionByZeroError`). `cycle_days` is validated `min:1` (`StoreShiftRotationRequest` line 26) and the column is unsigned, so only a rotation built in memory reaches it. | G-SH-ROT-ZERO |
| 41 | `de5b923bd7410aec` | SRR:44 | IncrementInteger | EQUIVALENT | Differs only for `cycle_days` 1, where both answer 0, as row 39. | none |
| 42 | `026acc5d2f1ede34` | SRR:56 | RemoveIntegerCast | EQUIVALENT | Both dates are UTC midnights, so the difference in days is a whole number and `round()` gives an integral float; `%` turns it into the same int with nothing lost. | none |
| 43 | `48be12c06d04cda0` | SRR:56 | FalseToTrue | KILLABLE-NO-RULE | For a date before the anchor the day count turns positive, so the position counts forwards from the anchor instead of backwards. Reached by a default rotation anchored on its `created_at` and a period before it, or an assignment whose `anchor_date` is after the day. No register row defines a rotation's position on a date. | G-SH-ROT-BEFORE-ANCHOR |
| 44 | `d3c4824e7c6e96d9` | SRR:56 | RoundToFloor | EQUIVALENT | As row 42: the difference is whole, so floor, round and ceil agree. | none |
| 45 | `2c6732ce5e1d5791` | SRR:56 | RoundToCeil | EQUIVALENT | As row 44. | none |
| 46 | `096fcdbb0b85f2db` | SR:43 | AlwaysReturnEmptyArray | KILLABLE-RULE | AR-SHIFT-02. `anchor_date` is no longer a date: `defaultRotationShift()` passes the string to `shiftFor()`, whose `$anchor` is `CarbonInterface`, so a default rotation with an anchor date throws `TypeError`. (It also turns `is_active` into 1 in the API, as row 48.) | G-SH-DEFAULT |
| 47 | `3c10b591b8fbf177` | SR:44 | RemoveArrayItem | KILLABLE-GUARD | From the database `cycle_days` is an int either way, and `offsetFor()` works with a numeric string. A rotation created from a form-encoded request is returned from memory (`ShiftRotationController::store`), so the response's `cycle_days`, and the audit log's, reads `"7"` instead of `7`. | G-SH-API-TYPES |
| 48 | `e1c95b4b2058cdb7` | SR:45 | RemoveArrayItem | KILLABLE-GUARD | `is_active` read from the database is 1 or 0, so the rotation list returns `is_active: 1` where the contract says boolean. Nothing in the engine compares it strictly; the queries filter in SQL. | G-SH-API-TYPES |
| 49 | `65a3021ebe53b2b1` | SRS:39 | AlwaysReturnEmptyArray | EQUIVALENT | Steps are always read from the database before use or output (`store` and `update` reload `steps.shift`), so `day_offset` is an int from PDO; and `stepFor()` uses `firstWhere()`, a loose comparison, so even a numeric string would match. | none |
| 50 | `17d9c184891f1efa` | SRS:40 | RemoveArrayItem | EQUIVALENT | The same change as row 49 (the array had one item). | none |
| 51 | `4da9545f1995f97b` | SH:45 | AlwaysReturnEmptyArray | KILLABLE-GUARD | Every cast goes. The engine reads shifts from the database, where the minutes are ints, and reads the flags only for truthiness (`app/` has no strict comparison of `is_active`, `is_default` or `crosses_midnight`). Visible as API types: the shift list returns 1 and 0 for the three flags, and a form-encoded `store` returns the minutes as strings. | G-SH-API-TYPES |
| 52 | `f549394b4d4a0927` | SH:47 | RemoveArrayItem | KILLABLE-GUARD | `grace_minutes` from the database is an int. A form-encoded `store` returns it from memory as a string (`ShiftController::store` line 92). The engine reads stored shifts only. | G-SH-API-TYPES |
| 53 | `a0e8d96941b33da2` | SH:48 | RemoveArrayItem | KILLABLE-GUARD | As row 52, for `early_departure_minutes` (line 117 casts it again anyway). | G-SH-API-TYPES |
| 54 | `8b0fd81697048d81` | SH:49 | RemoveArrayItem | KILLABLE-GUARD | As row 52, for `break_minutes` (line 184 casts it again). | G-SH-API-TYPES |
| 55 | `59b74e1af6133b4d` | SH:50 | RemoveArrayItem | KILLABLE-GUARD | `is_default` read back is 1 or 0 in the API; the controller reads it for truthiness only. | G-SH-API-TYPES |
| 56 | `a06306736ea20382` | SH:51 | RemoveArrayItem | KILLABLE-GUARD | `is_active` read back is 1 or 0 in the API; `rotationShift()` and `defaultRotationShift()` read it for truthiness only. | G-SH-API-TYPES |
| 57 | `90c02cb1272c33b8` | SH:63 | RemoveMethodCall | KILLABLE-RULE | AR-SHIFT-04. The stored `crosses_midnight` keeps whatever was typed: a 22:00 to 06:00 shift saved with `false` says false in `ShiftResource` and in the employee's own shift (`MyShiftService` line 208). The engine reads the times, not the flag, so only the API moves. | G-SH-MIDNIGHT-FLAG |
| 58 | `64e15db3ab2a0098` | SH:71 | RemoveStringCast | KILLABLE-GUARD | With a null `end_time` (only on a shift built in memory: the column is NOT NULL and the API requires it) `substr()` of null throws `TypeError` under `strict_types`; the original reads an empty string. | G-SH-NULL-TIMES |
| 59 | `d6fdc0b6b00187c5` | SH:71 | RemoveStringCast | KILLABLE-GUARD | As row 58, for `start_time`. | G-SH-NULL-TIMES |
| 60 | `750fca90bf265922` | SH:71 | SmallerOrEqualToSmaller | KILLABLE-RULE | AR-SHIFT-04 ("end is not after its start"). Differs only when start and end are the same minute: the original crosses midnight (a 24 hour window), the mutant does not. The API refuses equal times (section 5). | G-SH-MIDNIGHT |
| 61 | `6df72f26558afa71` | SH:71 | DecrementInteger | KILLABLE-RULE | AR-SHIFT-04. Four characters of the end are a prefix of the start's five when both fall in the same ten-minute block, so an end 1 to 9 minutes after the start (08:30 to 08:35) reads as crossing. | G-SH-MIDNIGHT |
| 62 | `4febcfd9cdcc04d7` | SH:71 | DecrementInteger | KILLABLE-RULE | AR-SHIFT-04. With the start cut to four characters, an end equal to the start, or 1 to 9 minutes before it in the same ten-minute block (08:35 to 08:31), no longer crosses. | G-SH-MIDNIGHT |
| 63 | `a134e98c1dd6f22a` | SH:71 | IncrementInteger | KILLABLE-RULE | AR-SHIFT-04. With seconds stored (MariaDB returns `TIME` as `HH:MM:SS`), six characters of the end are longer than the start's five, so equal times no longer cross. Otherwise the first five characters decide, as before. | G-SH-MIDNIGHT |
| 64 | `0b77af23a81fdb1d` | SH:71 | IncrementInteger | EQUIVALENT | The start's first five characters are a prefix of its first six, so the end's five are at or before the start's six exactly when they are at or before the start's five: a difference inside the first five characters decides both, and equal first fives make the end a prefix of the start's six. | none |
| 65 | `95c8b6d6cc76c20b` | SH:71 | UnwrapSubstr | KILLABLE-RULE | As row 63: the whole end, seconds included, against the start's five characters. | G-SH-MIDNIGHT |
| 66 | `37bf0fb2a2fd8829` | SH:71 | UnwrapSubstr | EQUIVALENT | As row 64: the start's first five characters are a prefix of the whole start. | none |
| 67 | `4065b8c9a2aa80af` | SH:84 | RemoveStringCast | KILLABLE-GUARD | As row 58, in `windowOn()`. | G-SH-NULL-TIMES |
| 68 | `2da87f6b3e8170d3` | SH:84 | ConcatRemoveRight | EQUIVALENT | `"2026-10-1308:30"` parses to the same instant as `"2026-10-13 08:30"`. Checked in `Africa/Addis_Ababa` for every minute of every seventh day from 2024-01-01 to 2026-12-30, and eight fixed times on every day: no difference. | none |
| 69 | `949ba518f46a70b2` | SH:84 | ConcatSwitchSides | EQUIVALENT | As row 68 (a leading space is ignored). | none |
| 70 | `e629ebf5e1cd370f` | SH:84 | ConcatSwitchSides | EQUIVALENT | As row 68: `"08:302026-10-13 "` also parses to the same instant over the same check. | none |
| 71 | `953b49c2871fedaf` | SH:84 | UnwrapSubstr | KILLABLE-GUARD | The whole stored time is parsed instead of its first five characters. `08:30:00` is the same instant; a time stored with seconds other than 00 is not, and the API cannot write one (`date_format:H:i`). | G-SH-SECONDS |
| 72 | `747abf6ea8c6e2d5` | SH:85 | RemoveStringCast | KILLABLE-GUARD | As row 58, for `end_time` in `windowOn()`. | G-SH-NULL-TIMES |
| 73 | `22655fb924224503` | SH:85 | ConcatRemoveRight | EQUIVALENT | As row 68. | none |
| 74 | `1df861b9573df5a4` | SH:85 | ConcatSwitchSides | EQUIVALENT | As row 69. | none |
| 75 | `130bc64582101742` | SH:85 | ConcatSwitchSides | EQUIVALENT | As row 70. | none |
| 76 | `cdf01a4972334663` | SH:85 | UnwrapSubstr | KILLABLE-GUARD | As row 71, for the end. | G-SH-SECONDS |
| 77 | `83e17edfdd287b0c` | SH:100 | BooleanAndToBooleanOr | KILLABLE-GUARD | A shift with only one split column set reads as split (the missing time parses as midnight). The register's section 11 says both or neither, and `ShiftRules` refuses one alone (`split_requires_both`), so only a direct write reaches it. | G-SH-HALF-SPLIT |
| 78 | `c50eaed793b8a52b` | SH:117 | RemoveIntegerCast | EQUIVALENT | The `integer` cast already makes it an int; a missing value is null, and `subMinutes(null)` leaves the time unchanged, as `subMinutes(0)` does (checked). | none |
| 79 | `ddc92268565c709f` | SH:137 | RemoveStringCast | EQUIVALENT | Reached only when `isSplit()` is true, so the value is a non-null string from the database. | none |
| 80 | `5ad0c34991c2a1db` | SH:138 | RemoveStringCast | EQUIVALENT | As row 79. | none |
| 81 | `298330efeb172217` | SH:152 | DecrementInteger | KILLABLE-GUARD | Differs only when `split_in_time` is before `split_out_time` (a negative gap): 0 becomes -1, so scheduled minutes rise by 1. `ShiftRules` refuses that order. | G-SH-GAP |
| 82 | `a67d16f706550d4e` | SH:152 | IncrementInteger | KILLABLE-GUARD | Differs only for a gap of 0 or less (equal or reversed split times), which `ShiftRules` refuses: 0 becomes 1. | G-SH-GAP |
| 83 | `89b180e04463dbf1` | SH:184 | RemoveIntegerCast | EQUIVALENT | The cast makes `break_minutes` an int; a missing value is null, and an int less null equals the int less 0 in PHP. | none |
| 84 | `69fe557bcae8e3c5` | SH:184 | DecrementInteger | KILLABLE-NO-RULE | Scheduled minutes go to -1 instead of 0 when the break is longer than the window. The API allows it (`break_minutes` up to 180 on any window). No row says scheduled minutes are never below zero (AR-MIN-04 says it of worked minutes). | G-SH-SCHEDULED-FLOOR |
| 85 | `fd3ce88bedda22e2` | SH:184 | IncrementInteger | KILLABLE-NO-RULE | As row 84, with a floor of 1: a break as long as the window, or longer, schedules 1 minute. | G-SH-SCHEDULED-FLOOR |
| 86 | `d1e14a7dc75c92fd` | SH:189 | DecrementInteger | KILLABLE-RULE | AR-SPLIT-01, AR-SPLIT-02. `"12:3"` parses as 12:03 (checked: every time not on the hour moves), so a split time not on the hour moves. Every split fixture is on the hour, which is why it survived. | G-SH-SPLIT-TIMES (golden) |
| 87 | `7bdb5eff41a193be` | SH:189 | IncrementInteger | KILLABLE-RULE | AR-SPLIT-01, AR-SPLIT-02. With seconds stored, `"12:00:"` is parsed and throws `InvalidFormatException` (checked). Without seconds, as the SQLite fixtures store them, six characters are the whole time. | G-SH-SPLIT-TIMES (golden) |
| 88 | `a1f02ba3c7a0b808` | SH:189 | ConcatRemoveRight | EQUIVALENT | As row 68. | none |
| 89 | `67b36680195e1f61` | SH:189 | ConcatSwitchSides | EQUIVALENT | As row 69. | none |
| 90 | `d9f65e875478eeda` | SH:189 | ConcatSwitchSides | EQUIVALENT | As row 70. | none |
| 91 | `aa54bfa76651a1ca` | SH:189 | UnwrapSubstr | KILLABLE-GUARD | As row 71, for a split time. | G-SH-SECONDS |
| 92 | `c8d182e6665597f2` | SH:191 | RemoveStringCast | KILLABLE-GUARD | As row 58: reached only on a split shift built in memory with no start and no end (so that it crosses midnight). | G-SH-NULL-TIMES |
| 93 | `38ef7057cc4cd39f` | SH:191 | SmallerOrEqualToSmaller | KILLABLE-GUARD | Differs only for a split time equal to the start on a shift that crosses midnight. `ShiftRules` requires the start before `split_out_time` and each segment to be at least 30 minutes. | G-SH-SPLIT-AT-START |
| 94 | `dcf9efb7158ebf00` | SH:191 | DecrementInteger | KILLABLE-GUARD | Differs only for a split time 1 to 9 minutes after the start in the same ten-minute block, which the 30 minute segment rule refuses. | G-SH-SPLIT-AT-START |
| 95 | `6f8158cb94f65fea` | SH:191 | DecrementInteger | KILLABLE-GUARD | Differs only for a split time equal to the start, or 1 to 9 minutes before it in the same block; `ShiftRules` refuses both. | G-SH-SPLIT-AT-START |
| 96 | `942c49976c044320` | SH:191 | IncrementInteger | KILLABLE-GUARD | With seconds stored, differs only when the split time equals the start; refused. | G-SH-SPLIT-AT-START |
| 97 | `33f201c627b98158` | SH:191 | IncrementInteger | EQUIVALENT | As row 64: the start's five characters are a prefix of its six. | none |
| 98 | `b0fe392d96ac1476` | SH:191 | UnwrapSubstr | KILLABLE-GUARD | As row 96: the whole split time against the start, differing only on equal minutes. | G-SH-SPLIT-AT-START |
| 99 | `615184dac9b17914` | SH:191 | UnwrapSubstr | EQUIVALENT | As row 66. | none |

## 3. Scenario groups

Each group gives the smallest scenario, the field that moves (original, then mutant), where it belongs, and the test. Values are given only where a rule settles them, or where the mutant's change is plain arithmetic on a value the scenario fixes. Where no rule exists the group says what moves and gives no expected value. "Ordinary" tests are placed in `tests/Feature/Attendance` or `tests/Unit`, which the ordinary suite collects (section 6); `ShiftMatcherTest.php` below is a new file there.

### G-SH-LEVELS: three people, three levels (ordinary). Kills 1, 15, 19, 21, 22, 23, 24.
- **Rules:** AR-SHIFT-01 (own beats department beats branch; within a level the latest start wins), AR-SHIFT-02 (with no assignment, the default).
- **Scenario:** one organisation with branch B, department D in B, four shifts with distinct start times X, Y, Z and W, and W the default shift. Person A in D and B with their own fixed X from 2026-01-01; D holds Y from 2026-06-01; B holds Z from 2026-09-01. Person C in D, with no branch and no assignment of their own. Person E in B, with no department and no assignment of their own. Read `match()` for each on Tuesday 2026-10-13.
- **Moves:** A: X (AR-SHIFT-01: their own beats a later department or branch assignment); rows 23 and 24 give Z, the latest of any level. C: Y (AR-SHIFT-01); rows 1, 21 and 22 give X, A's own assignment, which every person now sees at the employee level; row 15 gives W (no department loaded, no branch, the default). E: Z; row 19 gives W.
- **Test:** ordinary, `tests/Feature/Attendance/ShiftMatcherTest.php`. A golden case cannot: it has one person and one employee-level assignment. `tests/Feature/ShiftEngineTest.php` has "falls back to department" and "prioritizes employee over department over branch", which appear to kill rows 15, 23 and 24, but the ordinary suite does not collect that file (section 6). This group also kills the two `ShiftMatcher` UnwrapArrayMap mutants that timed out (section 4).

### G-SH-BOUNDS: an assignment's first and last day (ordinary). Kills 25, 26, 27.
- **Rule:** none (NO-RULE). **The register needs a row**, e.g. "An assignment governs every day from its `effective_from` to its `effective_to`, both included; with no `effective_to` it has no end. Source: `ShiftMatcher::governing()`, `ShiftAssignment`."
- **Scenario:** one person, default shift W, their own fixed X from 2026-10-13 to 2026-10-15. Read `match()` on 2026-10-13, 2026-10-14 and 2026-10-15.
- **Moves:** the shift read on the 13th (row 25), the 15th (row 26) and the 14th (row 27) moves between X and W. No expected value until the row exists.
- **Test:** ordinary, `ShiftMatcherTest.php`.

### G-SH-DEFAULT: the organisation's default schedule (ordinary). Kills 32, 33, 34, 35, 36, 37, 38, 46.
- **Rule:** AR-SHIFT-02 (with no assignment, the default rotation, then the default shift).
- **Scenario (a):** an organisation with an active default shift W, an active shift X that is not the default, and an active rotation R that is not the default and has no steps (every day a rest day). Person P with no assignment. `match(P)` on Tuesday 2026-10-13.
- **Moves (a):** original W. Row 32: R's answer, no shift. Rows 34, 35 and 36: no shift. Row 37: X. Row 38: no shift.
- **Scenario (b):** another organisation with an active default rotation R2 of `cycle_days` 1 whose one step is shift V, `anchor_date` set (any date; a one-day cycle has one position, so the anchor does not change the answer), and an active default shift W. Person Q with no assignment. `match(Q)` on 2026-10-13.
- **Moves (b):** original V. Row 33: W (the active default rotation is ignored). Row 46: `TypeError` (the anchor is a string). This scenario also kills the `ShiftRotation.php:47` mutant that timed out (section 4).
- **Test:** ordinary, `ShiftMatcherTest.php`. `ShiftEngineTest.php` "falls back to default shift" appears to kill rows 34 to 38 once the file is collected.

### G-SH-DEFAULT-REST: work on a default rotation's rest day (ordinary). Kills 2 and 4.
- **Rules:** AR-SHIFT-02, AR-SHIFT-03 (a rotation's rest day is a rest day), AR-ABS-02, AR-OT-02 (on a rest day the whole span is overtime, no break subtracted), AR-OT-12 (all of it rest-day overtime).
- **Scenario:** an organisation whose default is an active rotation of `cycle_days` 1 with no step (every day a rest day; this keeps the anchor out of it, see G-SH-ROT-BEFORE-ANCHOR), with `anchor_date` set. Person P with no assignment, one record on Wednesday 2026-10-14 from 08:30 to 17:30 (no shift: `match()` gives none on a rest day).
- **Moves:** the cell's `overtime` and `totals.overtime.rest_day` (row 4, the ledger), and payroll's overtime figures for the period (row 2). Original: `['rest_day' => 540]`. Both mutants: the rest day is lost, the day falls back to the organisation's working week (a working day) with no shift, so no overtime (AR-OT-08). The cell's `kind` stays REST in both, because `ExpectedDays` reads the default rotation through `workingBetween()`.
- **Test:** ordinary. Row 4: `tests/Feature/Attendance/TimesheetLedgerTest.php`. Row 2: a test in `tests/Feature/Payroll` that reads `PayrollEngine::gatherOvertimeByType()` for P. (`ShiftRotationMatchingTest.php` has the assigned-rotation version, uncollected, section 6.)

### G-SH-SHIFTS-BETWEEN: the shift of a rest day (ordinary). Kills 7.
- **Rule:** none (NO-RULE). **The register needs a row** or an Undecided entry, e.g. "A person's shift for a day, as the timesheet report and shift coverage read it, is none on a day their shift does not work. The report's shift for a person is the shift of most of their working days. Source: `ShiftMatcher::shiftsBetween()`, `TimesheetReport::dominantShifts()`."
- **Scenario:** one person with their own fixed X working Monday to Friday. `shiftsBetween()` from Monday 2026-10-12 to Sunday 2026-10-18.
- **Moves:** Saturday and Sunday: the original gives no shift, the mutant gives X. Through the report: a person on X (Monday to Friday) to 2026-10-14 and on a Saturday-only shift from 2026-10-15 shows a different dominant shift for October, because the mutant counts X's rest days.
- **Test:** ordinary, `ShiftMatcherTest.php`.

### G-SH-REST-SHAPE: rest days for people with no rotation (ordinary). Kills 5.
- **Class:** GUARD. No caller can tell.
- **Scenario:** two people, no rotation and no default rotation in the organisation. `rotationRestDaysBetween()`.
- **Moves:** original `[]`; the mutant one empty array per person.
- **Test:** ordinary, `ShiftMatcherTest.php`, or accept the row.

### G-SH-BOTH-COLUMNS: an assignment row holding a shift and a rotation (ordinary). Kills 30.
- **Class:** GUARD. Such a row reads as a rotation (`isRotation()` reads `shift_rotation_id`), and when its rotation is gone, as a day with no shift, ignoring the shift it also holds. A check constraint, or a ruling that such a row is refused, would settle more than this mutant.
- **Scenario:** an assignment with `shift_id` an active X and `shift_rotation_id` a rotation that is then soft-deleted. `match()` on any day.
- **Moves:** original no shift; the mutant `TypeError`.
- **Test:** ordinary, `ShiftMatcherTest.php`.

### G-SH-MEMO: the defaults read once per instance (ordinary). Kills 31.
- **Class:** GUARD. The comment at lines 447 and 448 gives the reason for the memo: a payroll run of 500 people read the defaults 1,000 times.
- **Scenario:** one `ShiftMatcher` instance, two people in one organisation with no assignment, a default shift. Count the queries on `shift_rotations` and `shifts` across `match()` for each.
- **Moves:** original one read of each table; the mutant two.
- **Test:** ordinary, `ShiftMatcherTest.php`, if the performance claim is worth pinning; otherwise accept the row.

### G-SH-ROT-BEFORE-ANCHOR: a date before the anchor (ordinary). Kills 43.
- **Rule:** none (NO-RULE). **The register needs a row**, e.g. "A rotation's position on a date is the number of whole days from its anchor, which is position 0, to the date, taken modulo the cycle; a date before the anchor counts backwards. The anchor is the assignment's `anchor_date`, else its `effective_from`; for the default rotation its `anchor_date`, else the day the rotation was created. Source: `ShiftRotationResolver::offsetFor()`, `ShiftMatcher::rotationShift()`, `defaultRotationShift()`."
- **Scenario:** a rotation of `cycle_days` 4 whose four steps are four different shifts, anchored on Monday 2026-10-12. `shiftFor()` on Sunday 2026-10-11 and Friday 2026-10-09.
- **Moves:** which step answers each date; the mutant counts forwards from the anchor. No expected value until the row exists.
- **Test:** ordinary, `tests/Unit` (the resolver needs no database). `tests/Feature/ShiftRotationTest.php` "resolves dates before the anchor" appears to kill it but is outside both suites.

### G-SH-ROT-ZERO: a cycle of no days (ordinary). Kills 40.
- **Class:** GUARD. Unreachable through the API (`min:1`).
- **Scenario:** an unsaved `ShiftRotation` with `cycle_days` 0. `offsetFor()`.
- **Moves:** original 0; the mutant `DivisionByZeroError`.
- **Test:** ordinary, `tests/Unit`, or accept the row.

### G-SH-API-TYPES: flags and minutes in the API (ordinary). Kills 47, 48, 51, 52, 53, 54, 55, 56.
- **Class:** GUARD (the generated contract types these fields as boolean and integer).
- **Scenario:** a shift made by the factory, then the shift list: `is_active`, `is_default` and `crosses_midnight` must be JSON booleans (strict `assertJsonPath`). A shift created through a form-encoded request (`asForm()`) with `grace_minutes`, `early_departure_minutes` and `break_minutes` sent as `"20"`, `"10"` and `"30"`: the response returns integers 20, 10 and 30. A rotation made by the factory, then the rotation list: `is_active` a boolean. A rotation created form-encoded with `cycle_days` `"7"`: the response returns 7.
- **Moves:** the booleans read 1 or 0 (rows 48, 51, 55, 56), the integers read as strings (rows 47, 51, 52, 53, 54). This group also kills the `Shift.php:46` mutant that timed out (section 4).
- **Test:** ordinary, a new file in `tests/Feature/Attendance`, or in `ShiftEngineTest.php` and `ShiftRotationApiTest.php` once those are collected (section 6).

### G-SH-MIDNIGHT-FLAG: the stored flag follows the times (ordinary). Kills 57.
- **Rule:** AR-SHIFT-04.
- **Scenario:** a shift saved 22:00 to 06:00 with `crosses_midnight` false, and one saved 08:30 to 17:30 with `crosses_midnight` true; read each back.
- **Moves:** original true for the first and false for the second (AR-SHIFT-04); the mutant keeps what was typed.
- **Test:** ordinary, `tests/Feature/Attendance`. `ShiftEngineTest.php` "night shift crosses midnight correctly" does not cover it: it uses `make()`, which never saves.

### G-SH-MIDNIGHT: which shifts cross midnight (ordinary; golden only after a ruling). Kills 60, 61, 62, 63, 65.
- **Rule:** AR-SHIFT-04 (a shift whose end is not after its start crosses midnight).
- **Scenario, settled:** `crossesMidnight()` on 08:30 to 08:35, and on 08:35 to 08:31.
- **Moves, settled:** 08:30 to 08:35 does not cross (its end is after its start); row 61 says it does. 08:35 to 08:31 crosses; row 62 says it does not.
- **Scenario, pending a ruling:** 07:00 to 07:00, stored as `07:00` and as `07:00:00`. AR-SHIFT-04 read literally says it crosses (a 24 hour window); rows 60 and 62 (five characters) and rows 63 and 65 (with seconds) say it does not. The API refuses equal times as a shift of no length (section 5), so this case waits for the owner.
- **Test:** ordinary, `tests/Unit` (`crossesMidnight()` needs no database). Once equal times are ruled, a golden case through a new named fixture can read `early`, `status` and `overtime` on a 07:00 to 07:00 day.

### G-SH-NULL-TIMES: a shift with no times (ordinary). Kills 58, 59, 67, 72, 92.
- **Class:** GUARD. Unreachable through the database (NOT NULL) and the API (required).
- **Scenario:** an unsaved `Shift` with no `start_time` or `end_time` (and, for row 92, split times 12:00 and 14:00). Call `crossesMidnight()`, `windowOn()` and `segmentsOn()`.
- **Moves:** original returns a value; each mutant throws `TypeError`.
- **Test:** `tests/Unit`, or accept the five rows.

### G-SH-SECONDS: shift times with seconds other than 00 (ordinary). Kills 71, 76, 91.
- **Class:** GUARD. The API writes minutes only; the register says nothing about seconds in a shift's times (AR-CLOCK-06 is about punches).
- **Scenario:** a shift stored with `start_time` 08:30:45, `end_time` 17:30:45, split times 12:00:45 and 14:00:45. `windowOn()`, `segmentsOn()`.
- **Moves:** each instant is read at the minute by the original and with its seconds by the mutant.
- **Test:** `tests/Feature/Attendance`, or accept the rows.

### G-SH-HALF-SPLIT: one split time alone (ordinary). Kills 77.
- **Class:** GUARD. The register's section 11 says both or neither; `ShiftRules` refuses one alone.
- **Scenario:** a shift with `split_out_time` 12:00 and no `split_in_time`. `isSplit()`, `segmentsOn()`.
- **Moves:** original a plain shift (one segment); the mutant a split shift.
- **Test:** `tests/Feature/Shift/ShiftSegmentsModelTest.php` "a split with only one column set is a plain shift" appears to kill it, but the file is in neither suite (section 6).

### G-SH-GAP: split times reversed or equal (ordinary). Kills 81 and 82.
- **Class:** GUARD. `ShiftRules` refuses both shapes.
- **Scenario:** 08:00 to 18:00 with split out 12:00 and split in 12:00; and with split out 14:00 and split in 12:00. `gapMinutesOn()` and `scheduledMinutesOn()`.
- **Moves:** equal times: a gap of 0 minutes (plain arithmetic), so 600 scheduled (AR-SPLIT-01); row 82 gives a gap of 1. Reversed: no rule; row 81 and row 82 each move the gap and the scheduled minutes by 1.
- **Test:** `tests/Unit`, or accept the rows.

### G-SH-SCHEDULED-FLOOR: a break as long as the shift (ordinary). Kills 84 and 85.
- **Rule:** none (NO-RULE). **The register needs a row**, e.g. "A shift's scheduled minutes are never below 0: a break as long as the window, or longer, schedules 0. Source: `Shift::scheduledMinutesOn()`." The API accepts such a shift, so whether it should be refused is a question too (section 5).
- **Scenario:** a shift 08:00 to 09:00 with `break_minutes` 120, and one 08:00 to 09:00 with `break_minutes` 60. `scheduledMinutesOn()`, and the ledger's `scheduled_minutes` and `short_minutes` (AR-MIN-11) for a workday on each.
- **Moves:** the first: row 84 and row 85 each move it; the second: row 85 moves it. No expected value until the row exists.
- **Test:** ordinary, `tests/Feature/Attendance/TimesheetLedgerTest.php` or `tests/Unit`.

### G-SH-SPLIT-TIMES: split times off the hour, and with seconds (golden). Kills 86 and 87.
- **Rules:** AR-SPLIT-01 (scheduled minutes: the window less `break_minutes` less the gap), AR-SPLIT-02 (worked minutes less the gap).
- **Scenario:** two new named fixtures in `tests/Accuracy/fixtures/shifts.php`: `SP4`, SP1 with `split_out_time` 12:30 (split in 14:00); and `SP5`, SP1 with split times stored as `12:00:00` and `14:00:00`, as MariaDB returns them. One case each: in at 08:00 and out at 18:00 on 2026-10-13 with no midday punches.
- **Moves:** `worked`. SP4: 510 (AR-SPLIT-02: 600 less the 90 minute gap, `break_minutes` 0); row 86 moves the gap's start to 12:03. SP5: 480 (AR-SPLIT-02's own example); row 87 throws `InvalidFormatException` when it reads the split time.
- **Test:** golden cases in `api/tests/Accuracy/cases/split.php`. The oracle reads `HH:MM:SS` correctly (`Oracle/Shifts.php` `seconds()` takes hours and minutes), and the generator never draws a new fixture. `ShiftSegmentsModelTest.php` "times read back from the database with seconds behave the same" appears to kill row 87 but is in neither suite.

### G-SH-SPLIT-AT-START: a split time at a night shift's start (ordinary). Kills 93, 94, 95, 96, 98.
- **Class:** GUARD. `ShiftRules` refuses each shape (start before split out, segments of at least 30 minutes).
- **Scenario:** a shift 18:00 to 04:00 (crosses midnight) with split out 18:00; with split out 18:05; with split out 18:00 and the start stored as `18:00:00`. `segmentsOn()`.
- **Moves:** whether the split time is put on the next day. No rule (section 5).
- **Test:** `tests/Unit`, or accept the rows.

## 4. The five mutants that timed out

All five ran to the end of the ordinary suite with no failing test (the default run lists each as UNTESTED), and the accuracy run's mutants took up to 184.0 s against a 186 s limit (median about 96 s), so a mutant that adds work tips over. The two `casts()` mutants that remove every cast (rows 46 and 51) contain the removals of three of them and finished in time. None of the five is an infinite loop.

| Mutant | Line read | Verdict | Killed by |
|---|---|---|---|
| `a9ecff9cd84d8303` SM:380 UnwrapArrayMap | One array expression, no loop. The department list becomes the Employee models themselves; `array_unique()` compares them as strings, which serialises every model to JSON on every `candidates()` call, and the JSON strings bound to `IN` match no `assignable_id`. | Slow survivor; behaves as row 15. | G-SH-LEVELS (person C) |
| `5734d6717d120695` SM:381 UnwrapArrayMap | As above, for branches. | Slow survivor; behaves as row 19. | G-SH-LEVELS (person E) |
| `3c4dbc46be3fa6b6` SR:46 RemoveArrayItem (`is_default`) | Nothing in `app/` reads a rotation's `is_default` as a value: the queries filter in SQL, and `ShiftRotationResource` does not return it. | Slow; would read EQUIVALENT. | none |
| `3222b09ef11c0042` SR:47 RemoveArrayItem (`anchor_date`) | As row 46: the anchor is a string and `shiftFor()` throws `TypeError` for a default rotation with an anchor date. | Slow survivor. | G-SH-DEFAULT (b) |
| `0e435ad75692481a` SH:46 RemoveArrayItem (`crosses_midnight`) | The flag read back is 1 or 0; the engine reads the times, and `DeviceSilence` and `MyShiftService` read it for truthiness or cast it. | Slow survivor; API type only. | G-SH-API-TYPES |

## 5. Register gaps and possible defects

**No place was found where the code contradicts a register row.** The gaps:

1. **Equal start and end times (flagged for the owner).** AR-SHIFT-04 ("end is not after its start") and `Shift::crossesMidnight()` both make 07:00 to 07:00 a 24 hour shift. `ShiftRules` refuses it, and its comment calls such a shift one with "no length". The factory, the organisation templates and any direct write can still store one. The register should say which reading holds, or that equal times are invalid everywhere. Rows 60, 63 and 65 are distinguished by nothing else.
2. **An assignment's dates** (G-SH-BOUNDS): no row says `effective_from` and `effective_to` are both included.
3. **A rotation's position and anchor** (G-SH-ROT-BEFORE-ANCHOR): no row defines position 0, counting before the anchor, or which date is the anchor (an assignment's `anchor_date` else `effective_from`; the default rotation's `anchor_date` else its `created_at`, although the comment at `ShiftMatcher` lines 477 and 478 says "the day it was made the default").
4. **A split time on a night shift's start.** The model puts a split time on the next day when it is at or before the start and the shift crosses midnight (`Shift::splitInstant()`); the oracle when it is strictly before the start, crossing or not (`Oracle/Shifts.php` `gap()`, whose comment says the register is silent). They agree on every shift `ShiftRules` accepts.
5. **Scheduled minutes below zero** (G-SH-SCHEDULED-FLOOR): no row, and the API accepts a break as long as the shift.
6. **The shift of a rest day** (G-SH-SHIFTS-BETWEEN): no row says what `shiftsBetween()` gives on a fixed shift's rest day, or how the report picks a person's shift.
7. **An assignment row holding both a shift and a rotation** (G-SH-BOTH-COLUMNS): no constraint forbids it, and it reads as a rotation.
8. **Seconds in a shift's times** (G-SH-SECONDS): the API cannot write them, and no row says shift times are whole minutes.

## 6. Notes for whoever writes the tests

- **Fix the collection first.** A serial run of `phpunit.mutation.xml` collects none of the seven files the XML lists one by one: `--list-tests` names no test from `ShiftEngineTest`, `ShiftRotationMatchingTest`, `AttendanceEngineTest`, `NightShiftAttendanceTest` or `PayrollOvertimeTest`, and `--filter "falls back to department"` finds no test, while the same filter with `--parallel` finds and passes it. The mutation run's first pass ran 1,553 tests; the four directories the XML lists declare 1,569 at `d45bbb8bc3` without datasets. The inference is that the plugin's coverage pass is serial, so `--covered-only` never maps those seven files to a line and they judge no mutant. That was checked on the collection, not per mutant id. It touches every group's default-suite result (engine, overtime, days, payroll), not only shifts. Moving the seven files into a directory the XML lists, then running this group again, may kill rows 15, 23, 24 and 34 to 38 with no new test.
- **Files in neither suite.** `tests/Feature/Shift/ShiftSegmentsModelTest.php`, `tests/Feature/ShiftRotationTest.php`, `tests/Feature/ShiftRotationApiTest.php` and `tests/Feature/ShiftAssignmentManagementTest.php` are not in `phpunit.mutation.xml` at all. They appear to kill rows 43, 77 and 87; not proven per id.
- **New ordinary tests** go in `tests/Feature/Attendance` or `tests/Unit`, which the coverage pass does collect.
- **Golden cases** go through new named fixtures, never `setup['shift']` (section 0).
- **None of the 39 EQUIVALENT rows can be killed by a result.** Nine of them (rows 68 to 70, 73 to 75 and 88 to 90) rest on PHP's date parser reading the rebuilt strings identically, which was checked over the range in section 0, not proven for every date.
- **GUARD groups with no business figure** (G-SH-REST-SHAPE, G-SH-MEMO, G-SH-ROT-ZERO, G-SH-NULL-TIMES, G-SH-SECONDS, G-SH-GAP, G-SH-SPLIT-AT-START) can be accepted instead of tested; each pins a path the API cannot reach or a cost, not an answer.

## 7. Addendum, after the tests were written (2026-12-02)

- **The survivor list was taken again.** Once the ordinary suite collected the files it named (BASELINE 25cw), a run of this group left 96 of the 99. The three now caught are `Shift.php` line 100 (`83e17edfdd287b0c`) and line 189 (`7bdb5eff41a193be`, `d1e14a7dc75c92fd`, rows 86 and 87). Rows 86 and 87 also have golden cases now, GC-SPLIT-023 and GC-SPLIT-024, so the accuracy suite catches them too.
- **Rows that now have a register row.** Rows 25, 26 and 27 (AR-SHIFT-07), row 7 (AR-SHIFT-09), row 43 (AR-SHIFT-08) and rows 84 and 85 (AR-MIN-12) were KILLABLE-NO-RULE when this was written. The rows were added as Implemented, and these mutants are now rule-backed.
- **Gaps in section 5 now in the register.** Gap 1 is AR-SHIFT-10 (Undecided). Gap 2 is AR-SHIFT-07. Gap 3 is AR-SHIFT-08 for an assignment and AR-SHIFT-11 (Undecided) for the default rotation. Gap 5 is AR-SHIFT-12 and AR-MIN-12. Gap 6 is AR-SHIFT-09. Gaps 4, 7 and 8 have no row.
- **A gap found while writing the tests.** AR-SHIFT-02 did not say that a default rotation or default shift that is switched off is not the default. It is AR-SHIFT-12 (Implemented).
- **Gap 1 is wider than stated above.** Creating a shift through the API refuses equal times, but an update that sends only one of the two times is not compared with the stored other (`UpdateShiftRequest` validates with `sometimes`, and `different:start_time` passes when `start_time` is absent), so the API can store such a shift too.
- **Left untested, by decision.** The GUARD groups G-SH-REST-SHAPE, G-SH-MEMO, G-SH-ROT-ZERO, G-SH-NULL-TIMES, G-SH-SECONDS, G-SH-HALF-SPLIT, G-SH-GAP, G-SH-SPLIT-AT-START and G-SH-BOTH-COLUMNS (20 mutants) pin paths the API and the database cannot reach, or a cost. Rows 60, 63 and 65 wait on AR-SHIFT-10.

