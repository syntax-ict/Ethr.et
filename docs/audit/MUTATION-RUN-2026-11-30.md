# The first mutation run of the accuracy suite: scores and every surviving mutant (2026-11-30)

**At a glance.** On 2026-11-30 the manual mutation workflow ran for the first time against the accuracy suite: eight jobs, one per class group, one of them run twice, on `main` at `6228bb7b67` ([run 46379625947](https://github.com/syntax-ict/Ethr.et/actions/runs/46379625947)). All eight groups measured 3,095 mutants in 25 files, as the logs count them, with survivors in 20 classes: 1,131 survived, 185 timed out and 1,779 were caught by a failing test; the printed scores run from 47.71% to 99.52%. The `payroll-parts` job needed a second attempt: its first attempt stopped at the suite's own first pass, and the re-run of the same job on the same commit measured normally (its section below). Every survivor is listed in [`MUTATION-RUN-2026-11-30-survivors.md`](MUTATION-RUN-2026-11-30-survivors.md) with its line, method, mutator and id, and sorted into a bucket by the mutator's name alone. **Nothing here says a survivor is a defect, harmless or equivalent; nothing was fixed and no test was added.**

## Three limits, before any number

1. **A timeout counts as caught.** The plugin's score is `(tested + timeout) / mutants`. A timeout is a mutant whose test run took longer than its allowance; it is not a failing test. So every score below sits beside its timeout count, and beside a second figure, **caught by a failing test** = `tested / mutants`, which leaves timeouts out. The two differ most in `shifts` (84.85% against 53.25%) and `overtime` (99.52% against 67.63%).
2. **`--covered-only` hides code the suite never executes.** A line no test runs is not mutated at all, so it appears in neither the mutant count nor the survivors. Every score is therefore an upper bound on how much of a class the suite protects, and a class with few mutants may be a class with little covered code. The mutant counts were not compared with the size of each class.
3. **A survivor is not proof of a defect, and it is not proof of a missing case.** Some changes cannot alter any result. This report does not try to decide which survivors are which. The buckets below sort by the kind of change, not by whether it matters.

## What was run

- **Run:** [46379625947](https://github.com/syntax-ict/Ethr.et/actions/runs/46379625947), workflow `.github/workflows/mutation.yml`, started by hand, on `main` at commit `6228bb7b67`, 2026-11-30. Eight jobs (one per group, all with `suite` = `accuracy`), each uploading its log; the `payroll-parts` job ran twice (attempt 2 of the same job, started 10:29Z and finished 11:33Z, job id 141785088699), and its numbers are those of attempt 2. Line numbers in the list refer to the code at that commit.
- **Command** in each job, through `./scripts/gates.sh mutation` with `MUTATION_GROUP` set to the group, `MUTATION_SUITE=accuracy` and `MUTATION_PARALLEL=1`: `php -d memory_limit=-1 vendor/bin/pest -c phpunit.accuracy.xml --mutate --covered-only --class=<the group's classes> --parallel`. The class lists live in `scripts/gates.sh`. The accuracy suite ran with `ACCURACY_MONTHS=12` and `ACCURACY_PROPERTY_MONTHS=4`. The logs show four parallel processes.
- **Suite:** `api/phpunit.accuracy.xml`, the golden cases, the independent oracle, the generated months and the properties, over `api/tests/Accuracy`. The workflow sets up PCOV for coverage.
- **Plugin:** `pestphp/pest-plugin-mutate` v3.0.5, the version installed in the main checkout's `api/vendor`. The CI jobs install from `composer.lock`; the version they used was not read.

### The three outcome names

Pest prints `tested`, `timeout` and `untested`. **Verified from the plugin's source**, by reading `MutationTest.php`, `MutationTestCollection.php` and `Repositories/MutationRepository.php` under `api/vendor/pestphp/pest-plugin-mutate/src` in the main checkout (nothing was run):

- **untested** (printed `UNTESTED`, a survivor): the mutant's test process finished and was successful, that is no test failed. The plugin runs only the tests that cover the mutated line (`--filter`), with `--bail`.
- **tested**: the process finished and was not successful. Pest counts any unsuccessful exit as tested, so a mutant that makes the tests crash counts the same as one that makes an assertion fail; the plugin does not tell them apart.
- **timeout**: the process ran past its allowance and was stopped. The allowance is the duration of the unmutated first pass plus the larger of 5 seconds and 20% of it (`calculateTimeout()`).
- **score** = `(tested + timeout) / total * 100`. A mutant with no covering test is a fourth outcome, `uncovered`, which `--covered-only` never generates.

The printed numbers agree with this reading in every measured job: the survivor lines counted equal the `untested` figure on the `Mutations:` line, and the printed score equals `(tested + timeout) / mutants` to two decimals (the table in the last section).

## Results

| Group | Classes | Mutants | Survived (untested) | Timeout | Caught by a failing test (tested) | Score as printed | Caught by a failing test, tested / mutants | Seconds | First pass, seconds |
|---|---|---:|---:|---:|---:|---:|---:|---:|---:|
| engine | AttendanceEngine, AttendanceRules | 480 | 251 | 3 | 226 | 47.71% | 47.08% | 3,612.19 | 45.98 |
| days | ExpectedDays, TimesheetLedger | 425 | 184 | 5 | 236 | 56.71% | 55.53% | 5,748.15 | 95.08 |
| calendar | EthiopianCalendar | 406 | 142 | 27 | 237 | 65.02% | 58.37% | 2,283.21 | 85.31 |
| leave | LeaveBalanceService, LeaveDayCalculator, SickLeaveTiers, LeaveYear | 264 | 86 | 6 | 172 | 67.42% | 65.15% | 2,177.96 | 96.34 |
| shifts | ShiftMatcher, ShiftRotationResolver, Shift | 231 | 35 | 73 | 123 | 84.85% | 53.25% | 3,532.67 | 93.57 |
| overtime | OvertimeClassifier, PeriodOvertime, OverlappingAttendance, AttendanceRecord | 207 | 1 | 66 | 140 | 99.52% | 67.63% | 1,600.88 | 61.91 |
| payroll-engine | PayrollEngine | 721 | 293 | 5 | 423 | 59.36% | 58.67% | 7,669.55 | 95.71 |
| payroll-parts | TaxCalculator, PensionCalculator, OvertimeCalculator, CostSharingService, AllowanceService, Cents | 361 | 139 | 0 | 222 | 61.50% | 61.50% | 3,724.33 | 95.21 |
| **All eight groups** | | **3,095** | **1,131** | **185** | **1,779** | | **57.48%** | | |

"First pass" is the plugin's run of the whole accuracy suite before it mutates anything. In every measured job (the `payroll-parts` re-run included) it read 680 passed, 40 skipped and 3 incomplete, so those 43 tests judged no mutant. The `payroll-parts` log prints no timeout figure, read here as 0; its first attempt is described in its own section below.

The log's "N Files created" line reads: engine 1, days 2, calendar 1, leave 4, shifts 6, overtime 4, payroll-engine 1. The `engine` group names two classes and the log reports one file; `shifts` names three classes and the log reports six files, with survivors in `ShiftRotationStep.php` as well as in the three named. The plugin chooses files by a pattern on the namespace and the start of the class name (`MutationGenerator::doesNotContainClassToMutate`), so a group can mutate a file it does not name. Why `AttendanceRules` produced no mutants was not investigated.

### The earlier proof run

Run 46226531495, 2026-11-29, branch `ci/mutation-one-workflow`, the `overtime` group only, both suites:

| Group | Suite | Mutants | Survived (untested) | Timeout | Caught by a failing test (tested) | Score as printed | tested / mutants | Duration |
|---|---|---:|---:|---:|---:|---:|---:|---|
| overtime | accuracy (`phpunit.accuracy.xml`) | 207 | 1 | 66 | 140 | 99.52% | 67.63% | 42 min |
| overtime | ordinary tests (`phpunit.mutation.xml`) | 268 | 47 | 20 | 201 | 82.46% | 75.00% | 21 min |

These figures are as recorded in the session that started that run; its logs were not among the files read for this report. The accuracy row matches the `overtime` row of the first full run in mutants, survivors, timeouts, tested and score. The two rows count different mutants (207 and 268), so they are not a like-for-like comparison of the two suites.

## Triage by mutator name

**The rule.** Each survivor goes into one bucket by the name of its mutator, and nothing else: not the code, not the method, not what a test would need.

- **A, arithmetic, comparison, boundary and boolean-logic changes:** `PlusToMinus`, `MinusToPlus`, `MultiplicationToDivision`, `DivisionToMultiplication`, `ModulusToMultiplication`, `IncrementInteger`, `DecrementInteger`, `IncrementFloat`, `DecrementFloat`, `PlusEqualToMinusEqual`, every greater, smaller, equal and identical flip (`GreaterToGreaterOrEqual`, `GreaterToSmallerOrEqual`, `GreaterOrEqualToGreater`, `GreaterOrEqualToSmaller`, `SmallerToSmallerOrEqual`, `SmallerToGreaterOrEqual`, `SmallerOrEqualToSmaller`, `SmallerOrEqualToGreater`, `IdenticalToNotIdentical`, `NotIdenticalToIdentical`), `IfNegated`, `TernaryNegated`, `BooleanAndToBooleanOr`, `BooleanOrToBooleanAnd`, `TrueToFalse`, `FalseToTrue`.
- **B, data-shape changes:** `RemoveArrayItem`, `CoalesceRemoveLeft`, `RemoveNullSafeOperator`, `RemoveIntegerCast`, `RemoveStringCast`, `RemoveDoubleCast`, `RemoveArrayCast`, `RemoveBooleanCast`.
- **C, removed calls and everything else:** `RemoveMethodCall`, `RemoveEarlyReturn`, and the rest.

**Mutators that fit none of the examples, placed by the author of this report** (the number is survivors in the eight groups):

- Placed in A (boolean logic, rounding, min and max, or increment by its nature): `RemoveNot` 8, `InstanceOfToTrue` 2, `MinToMax` 5, `MaxToMin` 3, `RoundToFloor` 4, `RoundToCeil` 3, `FloorToRound` 1, `FloorToCiel` 1, `CeilToRound` 1, `PostIncrementToPostDecrement` 4.
- Placed in B (changes the shape of a value or an array): `CoalesceEqualToEqual` 16, `AlwaysReturnEmptyArray` 8, `EmptyStringToNotEmpty` 2, `ConcatSwitchSides` 8, `ConcatRemoveLeft` 6, `ConcatRemoveRight` 7, `UnwrapArrayFilter` 3, `UnwrapArraySlice` 1, `UnwrapArrayMerge` 1, `UnwrapArrayIntersectKey` 1, `UnwrapArrayFlip` 1, `UnwrapArrayColumn` 1, `UnwrapArrayMap` 1, `UnwrapStrPad` 1.
- Placed in C (changes control flow or removes a return): `ForeachEmptyIterable` 13, `ForAlwaysFalse` 1, `ContinueToBreak` 3, `AlwaysReturnNull` 3.

`RemoveNot`, `InstanceOfToTrue`, `MinToMax`, `MaxToMin`, the rounding swaps and `CoalesceEqualToEqual` are the least obvious placements; a reader may reasonably move them. The list file gives every row's mutator, so a different rule can be applied to it mechanically.

### Counts per bucket per class

| Class | Group | Survivors | A | B | C |
|---|---|---:|---:|---:|---:|
| `AttendanceEngine` | engine | 251 | 110 | 118 | 23 |
| `TimesheetLedger` | days | 152 | 118 | 30 | 4 |
| `ExpectedDays` | days | 32 | 18 | 13 | 1 |
| `EthiopianCalendar` | calendar | 142 | 136 | 5 | 1 |
| `LeaveBalanceService` | leave | 55 | 42 | 10 | 3 |
| `SickLeaveTiers` | leave | 21 | 14 | 7 | 0 |
| `LeaveYear` | leave | 6 | 3 | 3 | 0 |
| `LeaveDayCalculator` | leave | 4 | 2 | 2 | 0 |
| `ShiftMatcher` | shifts | 21 | 14 | 2 | 5 |
| `ShiftRotationResolver` | shifts | 7 | 6 | 1 | 0 |
| `Shift` | shifts | 5 | 4 | 1 | 0 |
| `ShiftRotationStep` | shifts | 2 | 0 | 2 | 0 |
| `AttendanceRecord` | overtime | 1 | 0 | 1 | 0 |
| `PayrollEngine` | payroll-engine | 293 | 171 | 109 | 13 |
| `PensionCalculator` | payroll-parts | 35 | 22 | 10 | 3 |
| `Cents` | payroll-parts | 27 | 21 | 5 | 1 |
| `OvertimeCalculator` | payroll-parts | 24 | 12 | 10 | 2 |
| `CostSharingService` | payroll-parts | 21 | 18 | 3 | 0 |
| `TaxCalculator` | payroll-parts | 17 | 3 | 12 | 2 |
| `AllowanceService` | payroll-parts | 15 | 9 | 5 | 1 |
| **All** | | **1131** | **723** | **349** | **59** |

Bucket A is 63.93% of the survivors, B 30.86%, C 5.22%. Two mutators, `IncrementInteger` and `DecrementInteger`, account for 314 survivors (27.76%), and `RemoveArrayItem` for 177 (15.65%).

## Survivors per class: by method and by mutator

Methods are read from the source at `6228bb7b67`; heaviest first. A, B and C are the bucket counts within that method. Only classes with at least one survivor have a section. The logs count 25 mutated files and the 20 below have survivors; the other 5 files had mutants and none survived, but the log does not name them (the `overtime` group names four classes and reports four files, with survivors only in `AttendanceRecord`; `engine` names two classes and reports one file). A class missing below is therefore not necessarily unmeasured, and not necessarily protected: see the second limit.

### `AttendanceEngine` (engine): 251 survivors

| Method | Survivors | A | B | C |
|---|---:|---:|---:|---:|
| `processCheckIn` | 50 | 17 | 26 | 7 |
| `processCheckOut` | 44 | 6 | 34 | 4 |
| `decide` | 22 | 10 | 11 | 1 |
| `rejoinDay` | 22 | 3 | 15 | 4 |
| `loggedSource` | 12 | 4 | 7 | 1 |
| `closableAmong` | 10 | 10 | 0 | 0 |
| `enforceDevice` | 9 | 4 | 4 | 1 |
| `outcomeFor` | 8 | 7 | 0 | 1 |
| `punchLog` | 8 | 2 | 6 | 0 |
| `lateMinutes` | 6 | 4 | 2 | 0 |
| `earlyMinutes` | 5 | 4 | 1 | 0 |
| `findByRejoinKey` | 5 | 4 | 1 | 0 |
| `processAuto` | 5 | 4 | 0 | 1 |
| `alreadyIn` | 4 | 3 | 1 | 0 |
| `alreadyOut` | 4 | 3 | 1 | 0 |
| `autoClosedCandidate` | 4 | 4 | 0 | 0 |
| `isEarlyDeparture` | 4 | 2 | 2 | 0 |
| `reclassify` | 4 | 3 | 1 | 0 |
| `record` | 4 | 3 | 0 | 1 |
| `serialised` | 4 | 4 | 0 | 0 |
| `appendBreak` | 3 | 0 | 3 | 0 |
| `insidePlace` | 3 | 3 | 0 | 0 |
| `discardPhoto` | 2 | 2 | 0 | 0 |
| `findOpenRecord` | 2 | 2 | 0 | 0 |
| `logPunch` | 2 | 0 | 1 | 1 |
| `rejoinTarget` | 2 | 1 | 1 | 0 |
| `duplicateCheckOut` | 1 | 0 | 0 | 1 |
| `isDayOff` | 1 | 0 | 1 | 0 |
| `leftEarly` | 1 | 1 | 0 | 0 |

| Mutator | Bucket | Survivors |
|---|---|---:|
| RemoveArrayItem | B | 67 |
| CoalesceRemoveLeft | B | 27 |
| RemoveMethodCall | C | 19 |
| NotIdenticalToIdentical | A | 13 |
| TrueToFalse | A | 13 |
| BooleanAndToBooleanOr | A | 12 |
| IfNegated | A | 12 |
| IdenticalToNotIdentical | A | 11 |
| DecrementInteger | A | 10 |
| IncrementInteger | A | 10 |
| BooleanOrToBooleanAnd | A | 9 |
| TernaryNegated | A | 6 |
| FalseToTrue | A | 4 |
| RemoveArrayCast | B | 4 |
| RemoveNot | A | 4 |
| CoalesceEqualToEqual | B | 3 |
| RemoveEarlyReturn | C | 3 |
| UnwrapArrayFilter | B | 3 |
| GreaterToGreaterOrEqual | A | 2 |
| RemoveIntegerCast | B | 2 |
| RemoveNullSafeOperator | B | 2 |
| RemoveStringCast | B | 2 |
| SmallerToSmallerOrEqual | A | 2 |
| AlwaysReturnNull | C | 1 |
| ConcatRemoveLeft | B | 1 |
| ConcatRemoveRight | B | 1 |
| ConcatSwitchSides | B | 1 |
| EmptyStringToNotEmpty | B | 1 |
| GreaterToSmallerOrEqual | A | 1 |
| MultiplicationToDivision | A | 1 |
| UnwrapArrayFlip | B | 1 |
| UnwrapArrayIntersectKey | B | 1 |
| UnwrapArrayMerge | B | 1 |
| UnwrapArraySlice | B | 1 |

### `TimesheetLedger` (days): 152 survivors

| Method | Survivors | A | B | C |
|---|---:|---:|---:|---:|
| `totals` | 78 | 73 | 5 | 0 |
| `cell` | 24 | 18 | 6 | 0 |
| `build` | 21 | 7 | 14 | 0 |
| `consistent` | 10 | 9 | 1 | 0 |
| `workdayCode` | 8 | 4 | 2 | 2 |
| `exceptionsByEmployee` | 7 | 3 | 2 | 2 |
| `rank` | 4 | 4 | 0 | 0 |

| Mutator | Bucket | Survivors |
|---|---|---:|
| DecrementInteger | A | 32 |
| IncrementInteger | A | 32 |
| RemoveArrayItem | B | 16 |
| PlusEqualToMinusEqual | A | 10 |
| CoalesceRemoveLeft | B | 7 |
| TernaryNegated | A | 7 |
| BooleanAndToBooleanOr | A | 6 |
| IdenticalToNotIdentical | A | 6 |
| IfNegated | A | 5 |
| NotIdenticalToIdentical | A | 4 |
| RemoveIntegerCast | B | 4 |
| BooleanOrToBooleanAnd | A | 3 |
| FalseToTrue | A | 2 |
| ForeachEmptyIterable | C | 2 |
| PostIncrementToPostDecrement | A | 2 |
| RemoveEarlyReturn | C | 2 |
| AlwaysReturnEmptyArray | B | 1 |
| CoalesceEqualToEqual | B | 1 |
| GreaterToGreaterOrEqual | A | 1 |
| GreaterToSmallerOrEqual | A | 1 |
| MaxToMin | A | 1 |
| MinToMax | A | 1 |
| MinusToPlus | A | 1 |
| PlusToMinus | A | 1 |
| SmallerToGreaterOrEqual | A | 1 |
| SmallerToSmallerOrEqual | A | 1 |
| TrueToFalse | A | 1 |
| UnwrapArrayColumn | B | 1 |

### `ExpectedDays` (days): 32 survivors

| Method | Survivors | A | B | C |
|---|---:|---:|---:|---:|
| `leaveBetween` | 18 | 11 | 7 | 0 |
| `onDate` | 6 | 5 | 1 | 0 |
| `between` | 4 | 2 | 2 | 0 |
| `forEmployee` | 4 | 0 | 3 | 1 |

| Mutator | Bucket | Survivors |
|---|---|---:|
| RemoveArrayItem | B | 4 |
| CoalesceEqualToEqual | B | 3 |
| DecrementInteger | A | 3 |
| IdenticalToNotIdentical | A | 3 |
| IncrementInteger | A | 3 |
| BooleanOrToBooleanAnd | A | 2 |
| CoalesceRemoveLeft | B | 2 |
| AlwaysReturnEmptyArray | B | 1 |
| DecrementFloat | A | 1 |
| FalseToTrue | A | 1 |
| ForeachEmptyIterable | C | 1 |
| InstanceOfToTrue | A | 1 |
| MaxToMin | A | 1 |
| MinToMax | A | 1 |
| NotIdenticalToIdentical | A | 1 |
| RemoveDoubleCast | B | 1 |
| RemoveNullSafeOperator | B | 1 |
| RemoveStringCast | B | 1 |
| TernaryNegated | A | 1 |

### `EthiopianCalendar` (calendar): 142 survivors

| Method | Survivors | A | B | C |
|---|---:|---:|---:|---:|
| `orthodoxEaster` | 50 | 50 | 0 | 0 |
| `julianToJdn` | 31 | 31 | 0 | 0 |
| `hijriYearsOverlapping` | 29 | 24 | 4 | 1 |
| `hijriToJdn` | 24 | 24 | 0 | 0 |
| `hijriToGregorian` | 3 | 3 | 0 | 0 |
| `assertValidEthiopianDate` | 2 | 2 | 0 | 0 |
| `orthodoxGoodFriday` | 2 | 2 | 0 | 0 |
| `pagumeDaysInRange` | 1 | 0 | 1 | 0 |

| Mutator | Bucket | Survivors |
|---|---|---:|
| IncrementInteger | A | 45 |
| DecrementInteger | A | 40 |
| PlusToMinus | A | 18 |
| MinusToPlus | A | 10 |
| ModulusToMultiplication | A | 6 |
| MultiplicationToDivision | A | 4 |
| RemoveArrayItem | B | 3 |
| DecrementFloat | A | 2 |
| IfNegated | A | 2 |
| IncrementFloat | A | 2 |
| AlwaysReturnEmptyArray | B | 1 |
| BooleanOrToBooleanAnd | A | 1 |
| CeilToRound | A | 1 |
| CoalesceEqualToEqual | B | 1 |
| FloorToCiel | A | 1 |
| FloorToRound | A | 1 |
| ForeachEmptyIterable | C | 1 |
| IdenticalToNotIdentical | A | 1 |
| SmallerToGreaterOrEqual | A | 1 |
| SmallerToSmallerOrEqual | A | 1 |

### `LeaveBalanceService` (leave): 55 survivors

| Method | Survivors | A | B | C |
|---|---:|---:|---:|---:|
| `getOrCreateBalance` | 13 | 8 | 5 | 0 |
| `yearlyEntitlement` | 13 | 11 | 2 | 0 |
| `accrueMonthly` | 12 | 10 | 1 | 1 |
| `monthsEmployed` | 9 | 7 | 1 | 1 |
| `carryForward` | 8 | 6 | 1 | 1 |

| Mutator | Bucket | Survivors |
|---|---|---:|
| DecrementInteger | A | 13 |
| IncrementInteger | A | 13 |
| RemoveArrayItem | B | 5 |
| GreaterToGreaterOrEqual | A | 3 |
| GreaterToSmallerOrEqual | A | 3 |
| ContinueToBreak | C | 2 |
| IfNegated | A | 2 |
| PostIncrementToPostDecrement | A | 2 |
| RemoveDoubleCast | B | 2 |
| BooleanAndToBooleanOr | A | 1 |
| CoalesceEqualToEqual | B | 1 |
| CoalesceRemoveLeft | B | 1 |
| MultiplicationToDivision | A | 1 |
| PlusEqualToMinusEqual | A | 1 |
| RemoveEarlyReturn | C | 1 |
| RemoveIntegerCast | B | 1 |
| SmallerOrEqualToSmaller | A | 1 |
| SmallerToGreaterOrEqual | A | 1 |
| SmallerToSmallerOrEqual | A | 1 |

### `SickLeaveTiers` (leave): 21 survivors

| Method | Survivors | A | B | C |
|---|---:|---:|---:|---:|
| `shape` | 10 | 6 | 4 | 0 |
| `tierFor` | 4 | 4 | 0 | 0 |
| `requestsOf` | 3 | 1 | 2 | 0 |
| `tiersOf` | 2 | 2 | 0 | 0 |
| `datesBetween` | 1 | 0 | 1 | 0 |
| `inPeriod` | 1 | 1 | 0 | 0 |

| Mutator | Bucket | Survivors |
|---|---|---:|
| DecrementInteger | A | 3 |
| IncrementInteger | A | 3 |
| CoalesceRemoveLeft | B | 2 |
| GreaterToGreaterOrEqual | A | 2 |
| RemoveArrayItem | B | 2 |
| RemoveIntegerCast | B | 2 |
| BooleanOrToBooleanAnd | A | 1 |
| MultiplicationToDivision | A | 1 |
| PlusToMinus | A | 1 |
| RemoveNullSafeOperator | B | 1 |
| SmallerOrEqualToGreater | A | 1 |
| SmallerOrEqualToSmaller | A | 1 |
| TernaryNegated | A | 1 |

### `LeaveYear` (leave): 6 survivors

| Method | Survivors | A | B | C |
|---|---:|---:|---:|---:|
| `forTenant` | 4 | 1 | 3 | 0 |
| `monthEnds` | 2 | 2 | 0 | 0 |

| Mutator | Bucket | Survivors |
|---|---|---:|
| RemoveNullSafeOperator | B | 2 |
| DecrementInteger | A | 1 |
| IncrementInteger | A | 1 |
| RemoveStringCast | B | 1 |
| TernaryNegated | A | 1 |

### `LeaveDayCalculator` (leave): 4 survivors

| Method | Survivors | A | B | C |
|---|---:|---:|---:|---:|
| `chargedDates` | 3 | 2 | 1 | 0 |
| `calculateDays` | 1 | 0 | 1 | 0 |

| Mutator | Bucket | Survivors |
|---|---|---:|
| FalseToTrue | A | 1 |
| InstanceOfToTrue | A | 1 |
| RemoveDoubleCast | B | 1 |
| RemoveStringCast | B | 1 |

### `ShiftMatcher` (shifts): 21 survivors

| Method | Survivors | A | B | C |
|---|---:|---:|---:|---:|
| `rotationRestDaysBetween` | 7 | 6 | 0 | 1 |
| `shiftOn` | 6 | 5 | 0 | 1 |
| `shiftsBetween` | 5 | 2 | 1 | 2 |
| `defaultOn` | 1 | 0 | 0 | 1 |
| `match` | 1 | 0 | 1 | 0 |
| `rotationShift` | 1 | 1 | 0 | 0 |

| Mutator | Bucket | Survivors |
|---|---|---:|
| IfNegated | A | 4 |
| IdenticalToNotIdentical | A | 3 |
| AlwaysReturnNull | C | 2 |
| BooleanAndToBooleanOr | A | 2 |
| TernaryNegated | A | 2 |
| AlwaysReturnEmptyArray | B | 1 |
| BooleanOrToBooleanAnd | A | 1 |
| ForAlwaysFalse | C | 1 |
| ForeachEmptyIterable | C | 1 |
| NotIdenticalToIdentical | A | 1 |
| RemoveArrayItem | B | 1 |
| RemoveEarlyReturn | C | 1 |
| RemoveNot | A | 1 |

### `ShiftRotationResolver` (shifts): 7 survivors

| Method | Survivors | A | B | C |
|---|---:|---:|---:|---:|
| `offsetFor` | 7 | 6 | 1 | 0 |

| Mutator | Bucket | Survivors |
|---|---|---:|
| DecrementInteger | A | 1 |
| FalseToTrue | A | 1 |
| IncrementInteger | A | 1 |
| RemoveIntegerCast | B | 1 |
| RoundToCeil | A | 1 |
| RoundToFloor | A | 1 |
| SmallerToSmallerOrEqual | A | 1 |

### `Shift` (shifts): 5 survivors

| Method | Survivors | A | B | C |
|---|---:|---:|---:|---:|
| `scheduledMinutesOn` | 5 | 4 | 1 | 0 |

| Mutator | Bucket | Survivors |
|---|---|---:|
| DecrementInteger | A | 1 |
| IncrementInteger | A | 1 |
| MaxToMin | A | 1 |
| MinusToPlus | A | 1 |
| RemoveIntegerCast | B | 1 |

### `ShiftRotationStep` (shifts): 2 survivors

| Method | Survivors | A | B | C |
|---|---:|---:|---:|---:|
| `casts` | 2 | 0 | 2 | 0 |

| Mutator | Bucket | Survivors |
|---|---|---:|
| AlwaysReturnEmptyArray | B | 1 |
| RemoveArrayItem | B | 1 |

### `AttendanceRecord` (overtime): 1 survivors

| Method | Survivors | A | B | C |
|---|---:|---:|---:|---:|
| `workedMinutes` | 1 | 0 | 1 | 0 |

| Mutator | Bucket | Survivors |
|---|---|---:|
| RemoveNullSafeOperator | B | 1 |

### `PayrollEngine` (payroll-engine): 293 survivors

| Method | Survivors | A | B | C |
|---|---:|---:|---:|---:|
| `computeEntry` | 70 | 34 | 36 | 0 |
| `computeEntries` | 43 | 28 | 14 | 1 |
| `overtimeLimits` | 40 | 28 | 10 | 2 |
| `inputsChangedSince` | 26 | 15 | 9 | 2 |
| `preview` | 22 | 17 | 5 | 0 |
| `approve` | 18 | 12 | 3 | 3 |
| `unexplainedAbsences` | 14 | 10 | 2 | 2 |
| `salaryFor` | 12 | 6 | 6 | 0 |
| `contractSalaryFor` | 11 | 6 | 5 | 0 |
| `payableEmployeeMissing` | 9 | 6 | 1 | 2 |
| `unexplainedAbsencesFor` | 6 | 5 | 0 | 1 |
| `attendanceFigures` | 5 | 1 | 4 | 0 |
| `begin` | 5 | 1 | 4 | 0 |
| `decidedLatenessOf` | 4 | 2 | 2 | 0 |
| `dailyOvertimeLimit` | 3 | 0 | 3 | 0 |
| `gatherUnpaidLeaveDays` | 1 | 0 | 1 | 0 |
| `latenessDeductionEnabled` | 1 | 0 | 1 | 0 |
| `lockRunStatus` | 1 | 0 | 1 | 0 |
| `overtimeRequiresApproval` | 1 | 0 | 1 | 0 |
| `prepare` | 1 | 0 | 1 | 0 |

| Mutator | Bucket | Survivors |
|---|---|---:|
| RemoveArrayItem | B | 73 |
| DecrementInteger | A | 33 |
| IncrementInteger | A | 31 |
| RemoveIntegerCast | B | 14 |
| CoalesceRemoveLeft | B | 13 |
| GreaterToGreaterOrEqual | A | 13 |
| IfNegated | A | 12 |
| TrueToFalse | A | 9 |
| BooleanAndToBooleanOr | A | 8 |
| GreaterToSmallerOrEqual | A | 7 |
| ForeachEmptyIterable | C | 6 |
| TernaryNegated | A | 6 |
| BooleanOrToBooleanAnd | A | 5 |
| NotIdenticalToIdentical | A | 5 |
| RemoveMethodCall | C | 5 |
| CoalesceEqualToEqual | B | 4 |
| IdenticalToNotIdentical | A | 4 |
| SmallerOrEqualToSmaller | A | 4 |
| GreaterOrEqualToGreater | A | 3 |
| GreaterOrEqualToSmaller | A | 3 |
| MinToMax | A | 3 |
| PlusToMinus | A | 3 |
| RemoveNot | A | 3 |
| SmallerToSmallerOrEqual | A | 3 |
| AlwaysReturnEmptyArray | B | 2 |
| DivisionToMultiplication | A | 2 |
| FalseToTrue | A | 2 |
| MultiplicationToDivision | A | 2 |
| RemoveEarlyReturn | C | 2 |
| RemoveStringCast | B | 2 |
| RoundToFloor | A | 2 |
| SmallerToGreaterOrEqual | A | 2 |
| DecrementFloat | A | 1 |
| IncrementFloat | A | 1 |
| MinusToPlus | A | 1 |
| PlusEqualToMinusEqual | A | 1 |
| RemoveDoubleCast | B | 1 |
| RoundToCeil | A | 1 |
| SmallerOrEqualToGreater | A | 1 |

### `PensionCalculator` (payroll-parts): 35 survivors

| Method | Survivors | A | B | C |
|---|---:|---:|---:|---:|
| `rule` | 16 | 4 | 10 | 2 |
| `apply` | 8 | 8 | 0 | 0 |
| `contractExemption` | 5 | 4 | 0 | 1 |
| `exemption` | 4 | 4 | 0 | 0 |
| `inForce` | 2 | 2 | 0 | 0 |

| Mutator | Bucket | Survivors |
|---|---|---:|
| NotIdenticalToIdentical | A | 5 |
| ConcatSwitchSides | B | 4 |
| IfNegated | A | 4 |
| ConcatRemoveRight | B | 3 |
| IdenticalToNotIdentical | A | 3 |
| BooleanAndToBooleanOr | A | 2 |
| ConcatRemoveLeft | B | 2 |
| IncrementInteger | A | 2 |
| RemoveEarlyReturn | C | 2 |
| BooleanOrToBooleanAnd | A | 1 |
| CoalesceRemoveLeft | B | 1 |
| FalseToTrue | A | 1 |
| ForeachEmptyIterable | C | 1 |
| GreaterToGreaterOrEqual | A | 1 |
| GreaterToSmallerOrEqual | A | 1 |
| PlusToMinus | A | 1 |
| TernaryNegated | A | 1 |

### `Cents` (payroll-parts): 27 survivors

| Method | Survivors | A | B | C |
|---|---:|---:|---:|---:|
| `scaledRate` | 17 | 11 | 5 | 1 |
| `mulDiv` | 9 | 9 | 0 | 0 |
| `multiply` | 1 | 1 | 0 | 0 |

| Mutator | Bucket | Survivors |
|---|---|---:|
| IncrementInteger | A | 8 |
| DecrementInteger | A | 6 |
| SmallerToSmallerOrEqual | A | 2 |
| CoalesceRemoveLeft | B | 1 |
| EmptyStringToNotEmpty | B | 1 |
| GreaterToGreaterOrEqual | A | 1 |
| IdenticalToNotIdentical | A | 1 |
| PlusToMinus | A | 1 |
| RemoveDoubleCast | B | 1 |
| RemoveEarlyReturn | C | 1 |
| RemoveIntegerCast | B | 1 |
| RoundToCeil | A | 1 |
| RoundToFloor | A | 1 |
| UnwrapStrPad | B | 1 |

### `OvertimeCalculator` (payroll-parts): 24 survivors

| Method | Survivors | A | B | C |
|---|---:|---:|---:|---:|
| `calculate` | 10 | 9 | 0 | 1 |
| `ratesFor` | 9 | 0 | 8 | 1 |
| `minimumRates` | 5 | 3 | 2 | 0 |

| Mutator | Bucket | Survivors |
|---|---|---:|
| DecrementInteger | A | 3 |
| SmallerOrEqualToSmaller | A | 3 |
| BooleanOrToBooleanAnd | A | 2 |
| CoalesceEqualToEqual | B | 2 |
| ConcatRemoveLeft | B | 2 |
| ConcatRemoveRight | B | 2 |
| ConcatSwitchSides | B | 2 |
| IdenticalToNotIdentical | A | 2 |
| RemoveEarlyReturn | C | 2 |
| IncrementInteger | A | 1 |
| RemoveDoubleCast | B | 1 |
| TernaryNegated | A | 1 |
| UnwrapArrayMap | B | 1 |

### `CostSharingService` (payroll-parts): 21 survivors

| Method | Survivors | A | B | C |
|---|---:|---:|---:|---:|
| `applyDeduction` | 13 | 11 | 2 | 0 |
| `calculateDeduction` | 8 | 7 | 1 | 0 |

| Mutator | Bucket | Survivors |
|---|---|---:|
| DecrementInteger | A | 6 |
| IncrementInteger | A | 4 |
| SmallerOrEqualToSmaller | A | 3 |
| IdenticalToNotIdentical | A | 2 |
| RemoveArrayItem | B | 2 |
| TernaryNegated | A | 2 |
| BooleanOrToBooleanAnd | A | 1 |
| RemoveDoubleCast | B | 1 |

### `TaxCalculator` (payroll-parts): 17 survivors

| Method | Survivors | A | B | C |
|---|---:|---:|---:|---:|
| `resolve` | 11 | 1 | 8 | 2 |
| `basis` | 4 | 0 | 4 | 0 |
| `rowsInForce` | 2 | 2 | 0 | 0 |

| Mutator | Bucket | Survivors |
|---|---|---:|
| RemoveArrayItem | B | 3 |
| RemoveIntegerCast | B | 3 |
| IdenticalToNotIdentical | A | 2 |
| AlwaysReturnEmptyArray | B | 1 |
| CoalesceRemoveLeft | B | 1 |
| ConcatRemoveLeft | B | 1 |
| ConcatRemoveRight | B | 1 |
| ConcatSwitchSides | B | 1 |
| ForeachEmptyIterable | C | 1 |
| IfNegated | A | 1 |
| RemoveDoubleCast | B | 1 |
| RemoveEarlyReturn | C | 1 |

### `AllowanceService` (payroll-parts): 15 survivors

| Method | Survivors | A | B | C |
|---|---:|---:|---:|---:|
| `resolve` | 10 | 5 | 4 | 1 |
| `amountFor` | 5 | 4 | 1 | 0 |

| Mutator | Bucket | Survivors |
|---|---|---:|
| DecrementInteger | A | 4 |
| IncrementInteger | A | 3 |
| RemoveStringCast | B | 2 |
| CoalesceEqualToEqual | B | 1 |
| ContinueToBreak | C | 1 |
| RemoveBooleanCast | B | 1 |
| RemoveIntegerCast | B | 1 |
| SmallerOrEqualToSmaller | A | 1 |
| SmallerToSmallerOrEqual | A | 1 |

## Observations

Counted from the list; each is a place to look, not a finding about the code.

- **Survivors cluster in a few methods.** `AttendanceEngine`: `processCheckIn` 50, `processCheckOut` 44, `decide` 22, `rejoinDay` 22 of 251. `PayrollEngine`: `computeEntry` 70, `computeEntries` 43, `overtimeLimits` 40, `inputsChangedSince` 26 of 293. `TimesheetLedger`: `totals` 78, `cell` 24, `build` 21 of 152. `EthiopianCalendar`: `orthodoxEaster` 50, `julianToJdn` 31, `hijriYearsOverlapping` 29, `hijriToJdn` 24 of 142. `LeaveBalanceService`: `yearlyEntitlement` 13, `getOrCreateBalance` 13, `accrueMonthly` 12 of 55.
- **The calendar survivors sit in four methods.** Of the 142 survivors in `EthiopianCalendar`, 134 are in `orthodoxEaster`, `julianToJdn`, `hijriToJdn` and `hijriYearsOverlapping`, and `IncrementInteger` and `DecrementInteger` account for 85 of the 142.
- **`TimesheetLedger::totals` holds 78 of its 152 survivors,** 48 of them `IncrementInteger` or `DecrementInteger`.
- **`RemoveArrayItem` is concentrated.** Of its 177 survivors, `PayrollEngine::computeEntry` 30, `AttendanceEngine::processCheckOut` 27, `AttendanceEngine::processCheckIn` 19.
- **Bucket C is small.** 59 rows in all, 24 of them `RemoveMethodCall`, the removal of a call. Whether those calls change a result or only an effect (a photo discarded, a row written) was not checked.
- **Timeouts are many in some groups.** `shifts` has 73 timeouts against 35 survivors, `overtime` 66 against 1, `calendar` 27 against 142; four more groups have between 3 and 6, and `payroll-parts` prints none. A timeout counts as caught in the score, and why a mutant of these classes ran past its allowance was not investigated.
- **The first pass is not all passes.** The suite that judges the mutants has 40 skipped and 3 incomplete tests in every job. A skipped or incomplete test cannot fail a mutant, so a change only such a test would notice cannot be counted as caught.
- **1131 survivors sit on 565 distinct lines.** Several mutators hit some lines, so one reading of a line can clear several rows.

## The `payroll-parts` first pass

**Both attempts, in short.** The first attempt of the `payroll-parts` job measured nothing; the re-run of the same job, on the same commit, passed its first pass and measured normally. The cause of the first failure is not diagnosed.

**What happened in the first attempt.** The plugin first runs the whole suite once to learn its duration. In the first attempt of the `payroll-parts` job that pass failed, so the plugin generated no mutant: 679 passed, 1 failed, 40 skipped, 3 incomplete (1,177 assertions, 93.27 seconds). The failing test was `Tests\Accuracy\Restated\PayslipRestatedTest`, "it prints on the pa..." (the name is cut in the log), at `tests/Accuracy/Restated/RestatedEntries.php:74`, the assertion `expect($misses)->toBe([], ...)`, reached from `PayslipRestatedTest.php:57`. The message, one line per row name (`basic`, `gross`, `tax`, `pension`, `net`, `employer`), the first being:

```
[GR-PAYSLIP-006] GP-PEN-004 E1 payslip: no row for 'basic' was printed (rows read: [])
```

and the same for the other five names. The same first pass succeeded in the other seven jobs of the same run, with the same command and four parallel processes.

**The re-run.** Attempt 2 of the same job (the same run, the same commit) read 3 incomplete, 40 skipped, 680 passed (1,177 assertions) in 95.21 seconds, so `PayslipRestatedTest` passed there. It generated 361 mutants for 6 files and printed 139 untested and 222 tested, score 61.50%, in 3,724.33 seconds; no timeout figure was printed. Survivors by file: `PensionCalculator` 35, `Cents` 27, `OvertimeCalculator` 24, `CostSharingService` 21, `TaxCalculator` 17, `AllowanceService` 15.

**Seen before.** A session on 2026-11-28 recorded the same kind of one-off failure for `GR-PAYSLIP-004` and could not reproduce it in 25 repeats.

**A finding about the harness, not diagnosed.** A restated-figures test that passes in most runs and, in one, reads no printed payslip rows at all (`rows read: []`) depends on something outside the engine. This is its second sighting. It matters here because a failed first pass stops the whole mutation job, so one unreliable test costs a job of up to hours. The re-run of the same job passed. No cause is claimed and nothing was run to reproduce it for this report.

## What this does and does not show

- **It shows** that in the eight groups 1,131 of 3,095 deliberate changes ran with every covering test green, and where they are (class, method, line, mutator). Printed scores run from 47.71% to 99.52%; the figure by failing test alone runs from 47.08% to 67.63%.
- **It shows** which classes are protected least by this measure: `AttendanceEngine` (47.71% printed, 47.08% by failing test), `ExpectedDays` and `TimesheetLedger` together (56.71%), `PayrollEngine` (59.36%).
- **It does not show** that any survivor is a defect, or that it is harmless. It does not show how much of each class is outside the measurement, because `--covered-only` leaves unexecuted lines out of every count.
- **It does not show** that the `payroll-parts` figures are stable: they come from one attempt after a failed one, and the failed first pass is not explained.
- **It does not compare** the accuracy suite with the ordinary tests, except for the `overtime` group in the earlier proof run, and those two rows count different mutants.
- **It is one run.** Timeouts depend on the runner, and one unreliable first pass has already cost a job.

## Next steps, not started

1. Re-read the bucket A survivors, class by class, and for each add a golden case typed from the rule register or record why no case can tell the change apart. Never weaken a mutation or loosen a case to clear a row.
2. Decide what to do about timeouts: count them as caught, report them apart, or raise the allowance and re-run the groups with the most (`shifts`, `overtime`, `calendar`).
   Done 2026-12-02: the allowance is 2.4 times the first pass, every timeout is named, and all eight groups were re-run (185 timeouts became 11; tested over mutants 60.3%). [BASELINE 25cu](BASELINE.md).
3. Run the ordinary-test suite (`phpunit.mutation.xml`) over the same groups for comparison; only `overtime` has both figures.
4. Diagnose `PayslipRestatedTest` (the empty payslip rows under `--parallel`), which cost the `payroll-parts` job its first attempt.
5. Find out why `AttendanceRules` produced no mutants and why `shifts` reported six files.

## Cross-check

Done by a script kept outside the repository, after the two files were written. It re-read the eight logs and both documents, and compared the counts below. `Rows in the list file` counts table rows in `MUTATION-RUN-2026-11-30-survivors.md`; `Rows in the report's class tables` sums the by-method tables of this document. The check also confirmed, and the script stopped on any failure: that the set of (group, id) pairs read from the logs equals the set in the list file (1131 each, so every survivor appears exactly once and no row is invented); that no id repeats within a group; that the "Counts per bucket per class" table of this report equals, for all 20 classes, the row counts under each class heading in the list for buckets A, B and C; and that no row is attributed to "(class level)". Separately, the enclosing method of every one of the 1131 rows was compared with the nearest preceding method declaration in the source at `6228bb7b67`, and all 1131 agree. A first version of the method finder, which ended a method at the next closing brace, attributed survivors after an empty-bodied constructor to `__construct`; that was found on reading the output, the finder was corrected, and both files were regenerated before this check.

| Group | UNTESTED lines in the log | `untested` on the `Mutations:` line | Rows in the list file | Rows in the report's class tables | Printed score | (tested + timeout) / mutants |
|---|---:|---:|---:|---:|---:|---:|
| engine | 251 | 251 | 251 | 251 | 47.71% | 47.71% |
| days | 184 | 184 | 184 | 184 | 56.71% | 56.71% |
| calendar | 142 | 142 | 142 | 142 | 65.02% | 65.02% |
| leave | 86 | 86 | 86 | 86 | 67.42% | 67.42% |
| shifts | 35 | 35 | 35 | 35 | 84.85% | 84.85% |
| overtime | 1 | 1 | 1 | 1 | 99.52% | 99.52% |
| payroll-engine | 293 | 293 | 293 | 293 | 59.36% | 59.36% |
| payroll-parts | 139 | 139 | 139 | 139 | 61.50% | 61.50% |
| **All** | **1131** | **1131** | **1131** | **1131** | | |
