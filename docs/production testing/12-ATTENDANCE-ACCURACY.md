# 12. Attendance accuracy

**At a glance.** This file says how ETHR measures whether the attendance engine gives the right answer, which of the layers exist today, how to run them, and how to add a case. It states only what has been built and run. Everything else is listed as not built yet. The same method for payroll is in [13](13-PAYROLL-ACCURACY.md), for leave and the calendar in [14](14-LEAVE-CALENDAR-AND-RESTATED-FIGURES.md), and the session that runs them all in [15](15-ACCURACY-SESSION.md).

Companion documents: the rule register [ATTENDANCE-RULES.md](../ATTENDANCE-RULES.md) (every rule, with an id), [ATTENDANCE-PIPELINE.md](../ATTENDANCE-PIPELINE.md) (how a punch travels), and the expected values in [05](05-E2E-ATTENDANCE-SHIFTS-DEVICES.md) and [07](07-E2E-PAYROLL.md) that the golden cases were typed from.

## 1. What is measured

Three measures, kept apart because they answer different questions and only the third needs real data.

| Measure | Question | Needs real data |
|---|---|---|
| Conformance | Does the engine do what ETHR's written rules say? | No |
| Robustness | Does the answer stay the same whichever channel, order, retry, duplicate or time zone the punches arrive by? | No |
| Real-world agreement | Does the engine's month agree with what an HR officer signed for the same people and days? | Yes |

A number for one of them says nothing about the others. A conformance figure of 100% means the engine follows the register, not that the register matches how a customer pays.

## 2. The layers and their status

| Layer | What it does | Measure | Status |
|---|---|---|---|
| Rule register | Every rule with an id, a source and a state: Decided, Implemented or Undecided | all | Built: [ATTENDANCE-RULES.md](../ATTENDANCE-RULES.md) |
| Golden cases | Hand-typed expected values, run through the engine | Conformance | Built: 235 cases (unique ids in `api/tests/Accuracy/cases/*.php`, the attendance cases; leave and payroll keep their own), sections 3 to 5 |
| Independent oracle | A second implementation of the rules, written from the register alone, run on the same cases | Conformance | Built: section 3a |
| Generated run | Seeded employee-months, engine against oracle, every field of every day | Conformance | Built: section 3b |
| Properties | Replay, zone, delayed arrival and method do not change the answer; invariants on every day | Robustness | Built: section 3c (methods through the engine, not through each HTTP channel: that is the simulated month) |
| Mutation testing | Whether the tests notice a deliberately wrong engine | Strength of the tests | The job exists and ran once on 2026-11-30: [scores and survivors](../audit/MUTATION-RUN-2026-11-30.md) |
| Simulated month over HTTP | A seeded month through the real device webhook and queue | Robustness | Not built yet |
| Displayed figures | The numbers on each screen compared with the expected ones | Conformance | Not built yet |
| Production check | A read-only look at one known day on the QA organisation | Real-world agreement | Not built yet |
| Backtest | A real month replayed and compared with HR's signed sheet | Real-world agreement | Not built yet |

The golden cases are a fixed list, not a sample, so a pass rate over them does not estimate how often the engine is right. The generated run (section 3b) gives agreement rates between the engine and the oracle over a seeded sample of employee-days: that is a conformance figure, how often two independent readings of the register agree, not how often the engine matches what HR would sign. Only the backtest measures that.

## 3. Run the golden cases

```bash
./scripts/gates.sh accuracy
```

It runs `vendor/bin/pest -c phpunit.accuracy.xml` from `api/`. It needs no database server: it uses SQLite in memory and the array cache, like the backend suite. It is opt-in and is not part of the full sweep. The suite sits in `api/tests/Accuracy`, outside the Unit and Feature testsuites on purpose, so the collection-count check in the root [CLAUDE.md](../../CLAUDE.md) is unchanged.

A run took 47 to 50 seconds on the machine it was first run on (three runs on 2026-11-28), and 3.5 minutes once while other work shared the machine. To run chosen cases, from `api/`: `ACCURACY_CASE=GC-STATUS-002,GC-ZONE-001 vendor/bin/pest -c phpunit.accuracy.xml`. (PHPUnit's `--filter` cannot see a dataset key.)

### What a result means

| Result | Meaning |
|---|---|
| Passed | The engine's answer equals every hand value in the case. |
| Skipped, "rule undecided" | The case depends on a rule the register marks Undecided. It is listed so it is not forgotten and is never asserted. |
| Incomplete, "RECORDED FINDING" | The engine disagrees with the hand value and the case is listed in `api/tests/Accuracy/findings.php` with what the engine answered. It needs triage (section 6). |
| Failed | The engine disagrees and the case is not listed. Either the engine changed or the case is new. |

When the engine disagrees with a hand value, the message ends with a line starting `THREE-WAY`: what the oracle (section 3a) says about the same case. "The engine is outvoted two to one" means the oracle agrees with the hand value. "The oracle also disagrees" means the hand value or the register is the first suspect. Two against one names the suspect; it does not prove it.

## 3a. The independent oracle

`api/tests/Accuracy/Oracle/` is a second implementation of the register in plain PHP, on `DateTimeImmutable` alone. It was written by an agent that was allowed to read the register and its source documents (this pack's files 05 and 07, [ATTENDANCE-PIPELINE.md](../ATTENDANCE-PIPELINE.md)) and nothing of the engine. It is in three parts: a rater (status, late, early, worked and overtime buckets for one record), a resolver (which records a stream of punches makes: pairing, merges, repeats, breaks, second sessions, night dating, close windows, automatic check-out) and a day classifier (expected-day class and absence).

| File | What it checks |
|---|---|
| `OracleCasesTest.php` | The oracle against every case's hand values. A disagreement is listed in `oracle-findings.php` or fails. |
| `OracleReadingsTest.php` | Each Undecided rule blanks the field it should on an input at its boundary, and does not blank it one minute away; and the boundaries ruled on 2026-12-01 (cut to the minute, 5 minutes, 14 and 6 hours, an automatic check-out replaced) are answered, not blanked. |
| `OracleIndependenceTest.php` | The oracle uses only its own classes and named PHP date classes (`toOnlyUse`), nothing from `App`, `Illuminate`, `Carbon` or `Database`; a recursive token scan finds no clock function, `date`, file read, environment read, `require`, variable `new` or `call_user_func`; only `Calendar.php` builds a date, and only from a validated absolute string. A self-test proves the scan catches 23 bad snippets. |
| `GoldenCasesTest.php` | Asks the oracle for its verdict when the engine disagrees (the `THREE-WAY` line above). |

All of them run under `./scripts/gates.sh accuracy`. `ORACLE_CASE=GC-A,GC-B` runs chosen oracle cases, and `ORACLE_REPORT=1` prints, per case, the rules the oracle's answer relied on.

**The oracle never reads the answer.** It is given the case's punches and set-up and the dates to report, never `expect`. `tests/Accuracy/OracleComparer.php`, outside the oracle's namespace, is the only code that reads hand values. Every time the oracle returns carries its seconds.

**The oracle does not guess an Undecided rule.** It works each day out under the register's plain reading and again under each alternative reading of every Undecided rule (`Oracle/Readings.php`). A field that comes out the same under all of them is answered; a field that differs is returned as "undecided" with the rule that made the difference. So an Undecided rule blanks a field only when it matters for that input: of the golden cases, the rules still Undecided blank few fields (AR-CLOCK-06, AR-CLOCK-07, AR-STATUS-07, AR-NIGHT-05, AR-DAY-12 and AR-AUTO-04 were ruled on 2026-12-01 and blank none; the oracle cuts every punch to the whole minute). Each answer also carries a per-date trace of the Decided, Implemented and Undecided rules it used, for the generated run. It has no opinion on the answer given to a merged or manual punch, on the status of a record on a rest day or holiday, or on per-record fields of a date with several records unless they are asked for as a list.

**Shown to fail, both ways (2026-11-28).** With the engine's grace comparison changed from "at or before" to "before", GC-STATUS-003 and GC-ZONE-002 failed and the oracle outvoted the engine. With the oracle's night window moved to start at 23:00, GC-OT-004 and GC-OT-012 failed in `OracleCasesTest` (night 60 expected, oracle said normal 330). Both files were restored.

What the oracle is not: ground truth. It was written in the same week as the hand values, from the same register, so a misreading of the register that both share passes. That is what the real-data backtest, the last layer in section 2, is for.

## 3b. Generated months

`api/tests/Accuracy/Generator/MonthGenerator.php` builds one person's calendar month from a seed, in the golden-case format without `expect`: a shift (S1, S2, S3, or rarely none), a zone (mostly Addis, sometimes Dubai or Bogota), sometimes a branch holiday, a holiday elsewhere, leave, a hire or termination date inside the month, automatic check-out, and for each day a behaviour (on time, late, early, both, overtime, a forgotten check-out, a lunch out and in, a second session, a double tap, Automatic punches, a manual or CSV entry, absent, work on a day off), by every method. The same seed always gives the same month, and punches are in arrival order.

`GeneratedMonthsTest.php` sends each month through the engine as the golden cases do, reads the engine back in the oracle's shape (`accuracyEngineAnswer()` in `Support/engine.php`), asks the oracle for every date of the month, and compares every field of every employee-day. A field the oracle marks undecided or has no opinion on is counted, by rule, and not compared. The same month also checks that the timesheet ledger is consistent and equals payroll's figures.

| Variable | Default | Meaning |
|---|---|---|
| `ACCURACY_MONTHS` | 70 (about 2,100 employee-days) | Months to generate |
| `ACCURACY_SEED` | 20261128 | Base seed; month *i* uses seed + *i* |

To replay one month: `ACCURACY_SEED=<its seed> ACCURACY_MONTHS=1 vendor/bin/pest -c phpunit.accuracy.xml tests/Accuracy/GeneratedMonthsTest.php` from `api/`.

**The report** is written to `api/storage/framework/testing/accuracy/` (ignored by git): `summary.md` and `summary.json` with, per field, the employee-days compared, agreed and disagreed, the undecided ones by rule, and the agreement rate with a 95% Wilson interval; and one file per disagreeing day, `<seed>-<date>.php`, holding that day's generated case with `expect` set to `'TODO: type by hand'`. To turn a disagreement into a golden case, type the expected values by hand from the register, never from either side's answer. In CI the report is the `attendance-accuracy-report` artifact of the `attendance-accuracy` job.

A disagreement fails the run unless it is listed in `api/tests/Accuracy/generated-findings.php`, either exactly (`seed/date/field`) or by a pattern entry (`pattern:<name>`: fields, day classes, oracle 0 and engine not). Every entry is tied to a golden case and a finding, and is added by a person after triage. The report lists pattern matches under "Known findings", with their count and months, apart from unexplained disagreements. A listed entry that no longer matches anything fails until it is removed, so a fixed defect cannot stay listed. Today the one pattern is `day-off-late-early` (GC-REST-001, GC-REST-002).

**Read the figures in this order.** First the months with an unexplained disagreement (the days of one month share a set-up, so they are not independent). Then each field's "informative" column: the comparisons that could have disagreed, without the days where both sides are trivially empty. The full "compared" column is larger and looks better than it is.

## 3c. Properties

`PropertiesTest.php` runs a smaller set of generated months (`ACCURACY_PROPERTY_MONTHS`, default 15) through the engine alone and fails if:

1. sending every punch a second time with the same key changes any field;
2. the same month in another zone (Addis to Dubai and to Bogota, wall-clock times kept) gives another answer;
3. live punches arriving 30 minutes late, in the same order, give other records (months with automatic check-out are skipped);
4. changing every live punch's method to another live method changes the record state;
5. on any day, worked minutes are negative or longer than the record, an overtime bucket is negative, late or early minutes are not zero on a day that is not a working day, or two live records of one work date overlap without a conflict.

A violation names the seed, the date and the property and is written to the same report directory. `property-findings.php` lists triaged ones, as above.

**Test state the engine keeps between months.** `AttendanceRecord` keeps a static per-process cache of each tenant's zone. Tests reuse tenant ids, so without a reset a month read the previous month's zone (measured: overtime 60 minutes off, and 232 false zone violations). `accuracyForgetProcessState()` clears it before each month; the cause is a separate fix.

### Read a failing case

Each message names the case id, the rule id and the field, for example `[GC-STATUS-002] rule AR-STATUS-01, AR-MIN-01: 2026-10-13 record #1 status expected 'late', engine said 'present'`. Then:

1. Open the case in `api/tests/Accuracy/cases/` by its id and read its `source`. The hand value was typed from that QA pack case or from the register row.
2. Read the rule in the register. If the register and the hand value disagree, the case was mistyped.
3. Check the fixture before the engine: the date, the zone, the shift and that the clock was set to the punch moment.
4. If the fixture and the hand value both agree with the rule, it is an engine defect. File it. Do not fix it in this suite.

## 4. How a case is built

A case is a PHP array in `api/tests/Accuracy/cases/*.php`. The files hold data only. `GoldenCasesTest.php` is the only code: it builds the organisation, branch, shift, assignment, holiday and person from the case, freezes the clock at each punch moment and sends the punch through `AttendanceEngine::record()` (a manual entry through `EnteredAttendance`, as the manual endpoint does), then reads back the stored records, `AttendanceEngine::lateMinutes` and `earlyMinutes`, `AttendanceRecord::workedMinutes()` and `TimesheetLedger::build()` for the day's class, overtime buckets and timesheet code. It implements no rule.

| Key | Meaning |
|---|---|
| `id` | `GC-`, a theme, a dash and a number |
| `rule` | One or more ids from the register |
| `source` | The QA pack case it was typed from, or `register` for a boundary the register implies |
| `zone`, `shift` | The organisation's zone (default `Africa/Addis_Ababa`); `S1` 08:30 to 17:30, `S2` 22:00 to 06:00 every day, `S3` 08:00 to 17:00, or `null` for no shift |
| `setup` | Extras: `holiday`, `holiday_elsewhere`, `leave`, `hire_date`, `peer` (a second person's record, which makes the organisation one that records attendance: true for the case's day, a date, or a list of dates), `peer_voided` (a voided record with punches, which is no attendance: true or a date), `attendance_start` (HR's attendance start date, AR-ABS-11), `auto_checkout` |
| `punches` | In order: type (`in`, `out`, `auto`, `manual`), local time (`08:46`, `08:45:30`, `+1 06:05` for the next day), method |
| `now` | When the day is read, for absence |
| `expect` | Hand values: punch `outcomes`, `live` records, `conflicts`, and per work date the status, late, early, worked, check-in, check-out, `overtime` buckets, `class` and timesheet `code` |
| `undecided` | `true` when the rule is Undecided in the register |

S1 has grace 15, early departure 15, break 60 and works Monday to Friday. The fixed day is Tuesday 2026-10-13.

What the golden cases do not cover: the 422 a manual entry gets for a check-out 14 hours or more after the check-in (it is a request rule, not the engine's), approval of a correction (COR-002 needs an approval chain), a rotation's rest day (the second half of CAP-002), and every refusal and flag that is not about time.

## 5. Add a golden case

1. Find the rule in the register. If there is none, the register gets the rule first, then the case.
2. Type the expected values by hand from the register or the QA pack. **Write them before you run the engine.**
3. Add the case to the file for its theme in `api/tests/Accuracy/cases/`.
4. Run it with `ACCURACY_CASE=<its id>`.
5. If the engine disagrees: **never change the expected value to make it pass.** Re-check the fixture first. If the fixture is right, leave the case as typed and add one line to `api/tests/Accuracy/findings.php`: the case id and what the engine answered. The case then shows as incomplete, with that text, instead of passing silently. A listed case that the engine later agrees with fails until the entry is removed.
6. If the rule is Undecided in the register, add `'undecided' => true`.
7. A case that needs the automatic check-out job sets `setup.auto_checkout` (minutes after the shift's end) and either `auto_run_at` (one run, after the last punch) or `auto_runs` (a list of times, each run between the punches that surround it, as GC-AUTO-005 and GC-AUTO-006 do). The golden test, the oracle and the generated months all read the same two keys. A shift the cases may name is a key of `fixtures/shifts.php`; `S4` is S1 with grace 0 and early departure 0. A `records` list under a date asserts the live records in order, each entry only the fields it names.
8. Every helper function in the test file is global in Pest. Prefix a new one with `accuracy` and run `vendor/bin/pest --list-tests` from `api/`, which loads every file and shows a clash.

## 6. Classify a finding

| Class | Meaning | What happens |
|---|---|---|
| Engine defect | The hand value follows the register and the engine does not | A failing-test-first fix, in its own pull request |
| Wrong hand value | The case contradicts the register | The register is checked first, then the case is corrected in a pull request that says why |
| Fixture error | The set-up did not match the case | The fixture is fixed, the case is untouched |
| Rule undecided | The register has no answer | The case waits for the owner's ruling |

## 7. A real export

Real punches from a customer's terminal are not in the repository and do not enter it. If one is used for a backtest:

- It is kept only under `private-docs/accuracy/`. That folder is excluded from git by `.git/info/exclude` in the owner's checkout, not by `.gitignore`, so a fresh clone does not exclude it: run `git check-ignore -v private-docs/accuracy/x` before putting anything there.
- Badge numbers are hashed in anything written down, and names are not copied.
- Nothing from it is committed: not a row, not a date tied to a person, not a screenshot.
- The customer's agreement to use it for testing is held before it is read.

## 8. Traceability

Generated from the case files and the register on 2026-11-28, regenerated on 2026-11-30 after the sixteen cases of the mutation triage; the AR-ABS-04, AR-ABS-10 and AR-ABS-11 rows were edited by hand on 2026-12-01 for the four cases `GC-ABS-010` to `013`, and on 2026-12-05 the AR-OT-14, AR-OT-07 and AR-SPLIT-02 rows and the no-case list for the overtime survivors (BASELINE 25dd), and the AR-SPLIT-04 row for `GC-SPLIT-026` (BASELINE 25df); on the same day the AR-SPLIT-02, AR-SPLIT-04 and AR-MIN-04 rows for `GC-SPLIT-026` and the new `GC-SPLIT-027`, and the no-case list for AR-MIN-20 and AR-OT-16 (BASELINE 25dg); and the AR-DAY-16 row for `GC-DAY-030` to `032` (also listed under AR-CLOCK-06, and `031` under AR-CLOCK-04), with AR-DAY-16 taken off the no-case list (BASELINE 25dh). On the same day the widened AR-DAY-16 (a check-out in the minute of an arrival tap: the check-in, a tap merged or repeated within 5 minutes, or a check-in that reopens the day after a break) added `GC-DAY-033` to `038`, also listed under AR-CLOCK-06, AR-DAY-03 (`033`, `034`, `037`), AR-BREAK-01 (`035`, `036`) and AR-DAY-02 (`038`). The State column is the rule's state in the register: a case on an Implemented rule shows the behaviour is stable, not that it was chosen. A case on an Undecided rule is not asserted.

| Rule | State | Golden cases | QA pack case | File |
|---|---|---|---|---|
| AR-ABS-01 | Decided | GC-ABS-001, GC-ABS-002, GC-ABS-003, GC-ABS-004, GC-ABS-005 | 05 ABS-001 | `cases/expected-days.php` |
| AR-ABS-02 | Decided | GC-ABS-003, GC-OT-007, GC-REST-003 | 05 ABS-001 | `cases/expected-days.php`, `cases/overtime.php` |
| AR-ABS-03 | Decided | GC-ABS-002, GC-ABS-007, GC-OT-006, GC-OT-009 | 05 ABS-001; 05 HOL-003 | `cases/expected-days.php`, `cases/overtime.php` |
| AR-ABS-04 | Decided | GC-ABS-001, GC-ABS-006, GC-ABS-007, GC-ABS-010 | 05 ABS-001; 05 HOL-003 | `cases/expected-days.php` |
| AR-ABS-05 | Decided | GC-ABS-008, GC-ABS-009 | register only | `cases/expected-days.php` |
| AR-ABS-10 | Decided | GC-ABS-009, GC-ABS-010, GC-ABS-011, GC-ABS-013 | register only | `cases/expected-days.php` |
| AR-ABS-11 | Decided | GC-ABS-011, GC-ABS-012 | register only | `cases/expected-days.php` |
| AR-AUTO-01 | Decided | GC-AUTO-001, GC-AUTO-002, GC-AUTO-005, GC-AUTO-006 | 05 AUTO-001 | `cases/day.php` |
| AR-AUTO-02 | Decided | GC-AUTO-003, GC-AUTO-004 | 05 AUTO-002 | `cases/day.php` |
| AR-AUTO-03 | Decided | GC-AUTO-005, GC-AUTO-006 | register only | `cases/day.php` |
| AR-AUTO-04 | Decided | GC-AUTO-009, GC-AUTO-010, GC-AUTO-011, GC-AUTO-012 | register only | `cases/day.php` |
| AR-BREAK-01 | Decided | GC-BREAK-001, GC-BREAK-002, GC-BREAK-006, GC-BREAK-007, GC-BREAK-009, GC-DAY-020, GC-DAY-035, GC-DAY-036 | 05 PUNCH-011 | `cases/day.php` |
| AR-BREAK-02 | Decided | GC-BREAK-003, GC-BREAK-004 | 05 PUNCH-012 | `cases/day.php` |
| AR-BREAK-03 | Decided | GC-BREAK-001, GC-BREAK-005, GC-BREAK-006 | 05 PUNCH-011 | `cases/day.php` |
| AR-CLOCK-01 | Decided | GC-ZONE-001, GC-ZONE-002, GC-ZONE-003 | 05 ATT-002; 05 ATT-003 | `cases/status.php` |
| AR-CLOCK-02 | Decided | GC-DATE-001 | 05 ATT-008 | `cases/status.php` |
| AR-CLOCK-04 | Decided | GC-DAY-031, GC-EARLY-006, GC-MIN-001, GC-STATUS-010, GC-WORK-002, GC-WORK-004 | register only | `cases/day.php`, `cases/status.php` |
| AR-CLOCK-06 | Decided | GC-BREAK-008, GC-DAY-022, GC-DAY-023, GC-DAY-030, GC-DAY-031, GC-DAY-032, GC-DAY-033, GC-DAY-034, GC-DAY-035, GC-DAY-036, GC-DAY-037, GC-DAY-038, GC-EARLY-006, GC-STATUS-005, GC-WORK-005 | register only | `cases/day.php`, `cases/status.php` |
| AR-CLOCK-07 | Decided | GC-OT-016 | register only | `cases/overtime.php` |
| AR-DAY-01 | Decided | GC-BREAK-006, GC-BREAK-007, GC-DAY-010, GC-DAY-021 | 05 ATT-007 | `cases/day.php` |
| AR-DAY-02 | Decided | GC-DAY-001, GC-DAY-007, GC-DAY-025, GC-DAY-026, GC-DAY-027, GC-DAY-028, GC-DAY-029, GC-DAY-038 | 05 PUNCH-008 | `cases/day.php` |
| AR-DAY-03 | Decided | GC-DAY-005, GC-DAY-006, GC-DAY-009, GC-DAY-018, GC-DAY-025, GC-DAY-033, GC-DAY-034, GC-DAY-037 | 05 CON-002; 05 MAN-003 | `cases/day.php` |
| AR-DAY-04 | Decided | GC-DAY-002 | 05 PUNCH-007 | `cases/day.php` |
| AR-DAY-05 | Decided | GC-DAY-003, GC-DAY-004, GC-NIGHT-007 | 05 PUNCH-007; 05 ATT-006 | `cases/day.php`, `cases/night.php` |
| AR-DAY-06 | Decided | GC-DAY-011, GC-DAY-017 | 05 PUNCH-004 | `cases/day.php` |
| AR-DAY-07 | Decided | GC-DAY-008, GC-DAY-009, GC-DAY-013, GC-DAY-014, GC-DAY-015, GC-DAY-016, GC-DAY-019 | 05 CON-001; 05 MAN-003 | `cases/day.php` |
| AR-DAY-08 | Decided | GC-DAY-009, GC-DAY-013, GC-DAY-014, GC-DAY-015, GC-DAY-016 | 05 MAN-003 | `cases/day.php` |
| AR-DAY-09 | Decided | GC-AUTO-006, GC-DAY-012, GC-DAY-020, GC-NIGHT-008 | register only | `cases/day.php`, `cases/night.php` |
| AR-DAY-12 | Decided | GC-DAY-022, GC-DAY-023, GC-DAY-024 | register only | `cases/day.php` |
| AR-DAY-16 | Implemented | GC-DAY-030, GC-DAY-031, GC-DAY-032, GC-DAY-033, GC-DAY-034, GC-DAY-035, GC-DAY-036, GC-DAY-037, GC-DAY-038 | register only | `cases/day.php` |
| AR-MIN-01 | Decided | GC-BREAK-001, GC-CHAN-004, GC-DAY-018, GC-LATE4-001, GC-MIN-001, GC-NIGHT-002, GC-OT-008, GC-STATUS-001, GC-STATUS-002, GC-STATUS-004, GC-STATUS-009, GC-STATUS-010 | 05 PUNCH-011; 05 SHF-004; 05 ATT-001; 05 ATT-002; 07 LATE-004; 05 CAP-002 | `cases/day.php`, `cases/night.php`, `cases/overtime.php`, `cases/status.php` |
| AR-MIN-02 | Decided | GC-EARLY-001, GC-EARLY-003, GC-EARLY-006, GC-LATE4-002 | 05 ATT-005; 07 LATE-004 | `cases/status.php` |
| AR-MIN-03 | Decided | GC-EARLY-005, GC-LATE4-001, GC-LATE4-002, GC-LATE4-003 | 05 PUNCH-010; 07 LATE-004 | `cases/status.php` |
| AR-MIN-04 | Decided | GC-AUTO-001, GC-AUTO-005, GC-AUTO-006, GC-BREAK-001, GC-BREAK-005, GC-CHAN-001, GC-CHAN-002, GC-CHAN-003, GC-DAY-017, GC-NIGHT-001, GC-NIGHT-005, GC-NIGHT-006, GC-SPLIT-025, GC-SPLIT-027, GC-WORK-001, GC-WORK-002, GC-WORK-004 | 05 PUNCH-011; 05 AUTO-001; 05 SHF-003; 05 CAP-001; 05 CAP-001, MAN-002; 05 CAP-001, AIMP-002 | `cases/day.php`, `cases/night.php`, `cases/status.php` |
| AR-MIN-05 | Implemented | GC-BREAK-006, GC-NIGHT-008, GC-SHIFT-001, GC-WORK-003 | 05 ATT-009 | `cases/day.php`, `cases/night.php`, `cases/status.php` |
| AR-MIN-06 | Implemented | GC-REST-001, GC-REST-002, GC-REST-003 | register only | `cases/overtime.php` |
| AR-MIN-07 | Decided | GC-STATUS-008 | register only | `cases/status.php` |
| AR-MIN-08 | Decided from 2027-01-01 | GC-DAYMIN-001 to GC-DAYMIN-027 (the engine's own pins are `tests/Feature/Attendance/DayMinutesTest.php`) | register only | `cases/day-minutes.php` |
| AR-MIN-09 | Decided from 2027-01-01 | GC-DAY-016, GC-DAYMIN-002, GC-DAYMIN-005, GC-DAYMIN-008 to GC-DAYMIN-027 | register only | `cases/day.php`, `cases/day-minutes.php` |
| AR-OT-14 | Decided from 2027-01-01 | GC-OT-017 to GC-OT-024 (engine pins in `DayMinutesTest.php` and `DayReadingOvertimeTest.php`) | register only | `cases/day-minutes.php` |
| AR-MIN-13 | Decided from 2027-01-01 | GC-DAYMIN-001, GC-DAYMIN-003, GC-DAYMIN-004, GC-DAYMIN-005, GC-DAYMIN-012, GC-DAYMIN-013 | register only | `cases/day-minutes.php` |
| AR-MIN-14 | Decided from 2027-01-01 | GC-DAYMIN-003, GC-DAYMIN-012 | register only | `cases/day-minutes.php` |
| AR-MIN-16 | Decided from 2027-01-01 | GC-DAYMIN-001 to GC-DAYMIN-027, GC-OT-017 to GC-OT-021 | register only | `cases/day-minutes.php` |
| AR-MIN-17 | Decided from 2027-01-01 | GC-OT-022, GC-OT-023, GC-OT-026 | register only | `cases/day-minutes.php` |
| AR-MIN-18 | Decided | GC-DAYMIN-001 to GC-DAYMIN-027, GC-OT-017 to GC-OT-024 (the before-the-date side of each pair) | register only | `cases/day-minutes.php` |
| AR-MIN-19 | Decided | GC-DAYMIN-001 to GC-DAYMIN-027, GC-OT-017 to GC-OT-024 | register only | `cases/day-minutes.php` |
| AR-SPLIT-14 | Decided from 2027-01-01 | GC-DAYMIN-006 to GC-DAYMIN-009, GC-DAYMIN-011, GC-DAYMIN-015 to GC-DAYMIN-027 | register only | `cases/day-minutes.php` |
| AR-NIGHT-01 | Decided | GC-CHAN-001, GC-CHAN-002, GC-CHAN-003, GC-NIGHT-001, GC-NIGHT-002, GC-NIGHT-005, GC-OT-005, GC-OT-013 | 05 SHF-003; 05 SHF-004; 05 CAP-001; 05 CAP-001, MAN-002; 05 CAP-001, AIMP-002 | `cases/night.php`, `cases/overtime.php` |
| AR-NIGHT-02 | Decided | GC-NIGHT-003, GC-NIGHT-004, GC-NIGHT-005, GC-NIGHT-006, GC-NIGHT-007 | 05 SHF-013 | `cases/night.php` |
| AR-NIGHT-03 | Decided | GC-NIGHT-008 | register only | `cases/night.php` |
| AR-NIGHT-04 | Decided | GC-CHAN-002, GC-CHAN-003 | 05 CAP-001, MAN-002; 05 CAP-001, AIMP-002 | `cases/night.php` |
| AR-NIGHT-05 | Decided | GC-AUTO-004, GC-AUTO-007, GC-AUTO-008, GC-AUTO-010, GC-AUTO-011, GC-NIGHT-009, GC-NIGHT-010, GC-NIGHT-011, GC-NIGHT-012, GC-NIGHT-013, GC-NIGHT-014 | register only | `cases/day.php`, `cases/night.php` |
| AR-OT-07 | Decided | GC-OT-017 to GC-OT-021, GC-OT-024, GC-OT-025, GC-OT-026 (`GC-OT-025` and the `-pre` side of the pairs read the earlier reading) | register only | `cases/day-minutes.php`, `cases/overtime.php` |
| AR-SPLIT-02 | Decided | GC-SPLIT-001, GC-SPLIT-002, GC-SPLIT-003, GC-SPLIT-004, GC-SPLIT-008, GC-SPLIT-009, GC-SPLIT-010, GC-SPLIT-014, GC-SPLIT-018, GC-SPLIT-019, GC-SPLIT-021, GC-SPLIT-023, GC-SPLIT-024, GC-SPLIT-025, GC-SPLIT-026 (an absence that begins when the gap ends is not in the union: worked 480), GC-SPLIT-027 (an absence that ends when the gap begins is not in the union: worked 480), and the GC-DAYMIN pairs that cite it | PLAN R1 | `cases/split.php`, `cases/day-minutes.php` |
| AR-SPLIT-04 | Decided | GC-SPLIT-001, GC-SPLIT-003 to GC-SPLIT-007, GC-SPLIT-016, GC-SPLIT-019, GC-SPLIT-026 (an absence that begins when the gap ends is an ordinary break, late 0, worked 480), GC-SPLIT-027 (a return at 12:00, exactly at split_out_time, is no late return: late 0), GC-DAYMIN-008, GC-DAYMIN-009, GC-DAYMIN-016 to GC-DAYMIN-019, GC-DAYMIN-021, GC-DAYMIN-022, GC-DAYMIN-024, GC-DAYMIN-026 | PLAN "Late return" | `cases/split.php`, `cases/day-minutes.php` |
| AR-OT-01 | Decided | GC-AUTO-005, GC-AUTO-006, GC-DAY-017, GC-NIGHT-005, GC-NIGHT-006, GC-OT-001, GC-OT-002, GC-OT-003, GC-OT-004, GC-OT-005, GC-OT-008, GC-OT-010, GC-OT-011 | 07 PAY-031; 05 PUNCH-012 | `cases/day.php`, `cases/night.php`, `cases/overtime.php` |
| AR-OT-02 | Decided | GC-OT-006, GC-OT-007, GC-OT-009, GC-OT-014, GC-OT-015, GC-REST-001, GC-REST-002 | register only | `cases/overtime.php` |
| AR-OT-03 | Decided | GC-AUTO-005, GC-DAY-017, GC-NIGHT-005, GC-OT-004, GC-OT-012, GC-OT-013 | register only | `cases/day.php`, `cases/night.php`, `cases/overtime.php` |
| AR-OT-08 | Decided | GC-SHIFT-001 | 05 ATT-009 | `cases/status.php` |
| AR-OT-09 | Decided | GC-OT-003 | register only | `cases/overtime.php` |
| AR-OT-11 | Decided | GC-OT-015 | register only | `cases/overtime.php` |
| AR-OT-12 | Implemented | GC-OT-014 | register only | `cases/overtime.php` |
| AR-SHIFT-05 | Decided | GC-NIGHT-002, GC-NIGHT-005 | 05 SHF-004 | `cases/night.php` |
| AR-SHIFT-06 | Decided | GC-SHIFT-001 | 05 ATT-009 | `cases/status.php` |
| AR-STATUS-01 | Decided | GC-DAY-018, GC-NIGHT-001, GC-OT-008, GC-STATUS-001, GC-STATUS-002, GC-STATUS-003, GC-STATUS-004, GC-STATUS-006, GC-STATUS-007, GC-STATUS-008, GC-ZONE-001, GC-ZONE-002, GC-ZONE-003 | 05 SHF-003; 05 ATT-001; 05 ATT-002; 05 ATT-003 | `cases/day.php`, `cases/night.php`, `cases/overtime.php`, `cases/status.php` |
| AR-STATUS-03 | Decided | GC-EARLY-001, GC-EARLY-002, GC-EARLY-003, GC-EARLY-004 | 05 ATT-005; 05 ATT-004 | `cases/status.php` |
| AR-STATUS-04 | Decided | GC-EARLY-005, GC-LATE4-003 | 05 PUNCH-010; 07 LATE-004 | `cases/status.php` |
| AR-STATUS-05 | Decided | GC-CHAN-002, GC-CHAN-003, GC-CHAN-004, GC-LATE4-001, GC-LATE4-002, GC-LATE4-003, GC-REST-003 | 05 CAP-001, MAN-002; 05 CAP-001, AIMP-002; 07 LATE-004; 05 CAP-002 | `cases/night.php`, `cases/overtime.php`, `cases/status.php` |
| AR-STATUS-07 | Decided | GC-STATUS-005, GC-STATUS-010 | register only | `cases/status.php` |
| AR-STATUS-08 | Implemented | GC-REST-003 | register only | `cases/overtime.php` |

Rules with no golden case yet: AR-CLOCK-03, AR-CLOCK-05, AR-SHIFT-01, AR-SHIFT-02, AR-SHIFT-03, AR-SHIFT-04, AR-STATUS-02, AR-STATUS-06, AR-DAY-10, AR-BREAK-04, AR-BREAK-05, AR-ABS-06, AR-ABS-07 (undecided), AR-ABS-08 (undecided), AR-OT-04, AR-OT-05, AR-OT-06, AR-OT-13 (undecided), AR-OT-10, AR-LATE-01, AR-LATE-02, AR-LATE-03, AR-MIN-10 (undecided), AR-DAY-11 (undecided), AR-DAY-13 (undecided), AR-DAY-14 (undecided), AR-BREAK-06 (undecided), AR-STATUS-09, AR-MIN-11, AR-ABS-09, AR-ABS-10 (undecided), AR-OT-15 (Implemented; `DayReadingOvertimeTest.php` pins it), AR-SPLIT-15 (Implemented; `SplitShiftEngineTest.php` pins it), AR-MIN-20 (Implemented; the golden fields show neither the passed-over list nor `cross_date_overlap`, so `DayReadingOvertimeTest.php` pins it), AR-MIN-21 (Implemented; `DayReadingOvertimeTest.php` pins it), AR-OT-16 (Implemented; a record of no length is refused at entry, which a golden case cannot enter, so `ImportNoLengthRecordTest.php` pins the import). The AR-SPLIT-02 and AR-MIN-04 wording on a touching absence was ruled on 2026-12-05 ("overlaps", meaning shares time; register waiting-list item 23, now removed): `GC-SPLIT-026` and `GC-SPLIT-027` assert it, and a Pest test in `SplitShiftEngineTest.php` pins it too.
