# The triage of the payroll parts' surviving mutants, bucket A (2026-12-01)

**At a glance.** The first mutation run of the accuracy suite (2026-11-30, `docs/audit/MUTATION-RUN-2026-11-30.md`) left 85 arithmetic, comparison, boundary and boolean-logic changes in the group `payroll-parts` that no accuracy test noticed: `PensionCalculator` 22, `Cents` 21, `CostSharingService` 18, `OvertimeCalculator` 12, `AllowanceService` 9, `TaxCalculator` 3. This document sorts them: **14 CATCH**, **11 CATCH-NEEDS-FIELD**, **53 OUTSIDE**, **7 NO-EFFECT**, **0 UNDECIDED-RULE**, **0 UNSURE**. It proposes 12 scenarios, P-001 to P-012, inputs only. **Five of them were built as golden cases on 2026-12-01 (section 8): `GP-OT-008`, `GP-ALW-008`, `GP-ALW-009`, `GP-CS-007` and `GP-CS-008`, aimed at nine of the 14 CATCH survivors; all five agree with the engine and the oracle, the mutation group was not run again, and the other seven scenarios were left, with the reason for each.** Every id was mapped to its exact mutant by recomputing Pest's mutation id (section 0.3), so no row below rests on a guess about which of two operators on a line was changed.

Line numbers are those of the six files at `6228bb7b67`, which were byte-identical to `origin/main` when this was written (`git diff --stat 6228bb7b67 HEAD` on the six paths is empty). Every statement about behaviour is from reading the code; inferences are marked "inferred". Section 3 gives inputs only; no expected output value is written in sections 0 to 7. The cases built from it, and their hand values, are described in section 8.

## 0. Method and what a payroll golden case can say today

### 0.1 Two departures from the brief, stated up front

1. **The approval path is reachable by a golden case.** The brief says a method only the run, approval or reprocess paths call is OUTSIDE. But the case format has `run => 'approve'` (`PayrollCases::validate()`), and for such a case `EngineReader::read()` (lines 67 to 70) calls `PayrollEngine::process()` and then `approve()`, which reaches `CostSharingService::applyDeduction()` through `PayrollBalanceService::apply()` (line 91). The format already has one after-approval cost-sharing field, `cost_sharing_outstanding_after_approval`, and `GP-CS-005` is such a case. So the eight `applyDeduction()` survivors on lines 80 and 83 are classed **CATCH-NEEDS-FIELD**, not OUTSIDE: the inputs exist, only a field is missing. If the caller prefers the brief's literal rule, those eight move to OUTSIDE (counts in section 2 give both). The three other `applyDeduction()` survivors (lines 72 and 76) are OUTSIDE on their own merits.
2. **"Observable" is read strictly.** NO-EFFECT is used only where no input at all, through any caller or a direct call, changes a result (an equivalent mutant), and the argument is given. Where the payroll path can never show a difference but a direct call to the method can (for example `Cents::mulDiv(-5, 1, 2)`), the class is OUTSIDE, and the existing Unit or Feature test that makes the direct call is named. Each of the 7 NO-EFFECT verdicts was also checked mechanically: a throwaway script, not kept in the repository, runs a copy of the original method body and of the mutated one over a grid that includes zero and negative values (for `mulDiv`, a from -60 to 60, num from -3 to 25, den from -17 to 17; for cost sharing, gross and outstanding from -5 to 5 at rates from -150% to 999.99%; for the allowance default, days and period days from -5 to 40) and found no input on which they differ. The same check showed that a first reading of line 40's `$den < -1` as equivalent was wrong; it is OUTSIDE below.

### 0.2 The call path from `PayrollEngine::preview()`

Read from `api/app/Services/Payroll/PayrollEngine.php`:

- `preview()` (line 381) calls `prepare()` (line 749), which calls `PensionCalculator::rule($tenantId, scheme, periodStart)` (lines 52 to 71, `inForce()` 189 to 210) and `TaxCalculator::basis()` and `ladder()` (both through `resolve()`, lines 102 to 145, and `rowsInForce()`, 154 to 173). The tenant id is never null on this path.
- For each employee, `computeEntry()` (line 1151) calls `OvertimeCalculator::ratesFor()` (line 1374, which calls `minimumRates()`, lines 71 to 78) and then `OvertimeCalculator::calculate()` once per overtime kind (lines 1383 to 1400). `PeriodOvertime::tally()` starts every kind at 0 (`PeriodOvertime.php` line 46) and only adds classified minutes, so `calculate()` is called with 0 minutes for every kind the case does not name.
- `AllowanceService::resolve($employee, $proratedBasic, $workedDays, $totalPeriodDays)` (line 1415). `$workedDays` is 0 or more (line 1225), `$totalPeriodDays` is at least 2 for any case (the format requires the end after the start).
- `TaxCalculator::calculate()` (line 1445), which applies `Cents::percentOf()` to the taxable amount with the band's rate as a float (`(float) $b->rate`, `TaxCalculator` line 134).
- `PensionCalculator::apply()` (line 1456), passing `$rules->list('pension.applies_to')`, never null on this path. Rates arrive as floats (`PensionRuleSnapshot` lines 36 and 37).
- `CostSharingService::calculateDeduction($obligation, $grossSalary)` (line 1512), and a second time on `$proratedBasic` only when lateness deductions are on (line 1344).
- Nothing on the preview path calls `CostSharingService::applyDeduction()`. Only `PayrollBalanceService::apply()` does, for a run being approved, and only for a logged deduction above 0 (`PayrollBalanceService` line 156) against an obligation whose outstanding is at least that deduction (line 69).

Where the rates come from: the organisation's own overtime rates are strings such as `"1.61"` in a `PayrollRule` formula, cast to float by `ratesFor()` (line 121) and floored by the statutory list (`floatval`, line 77), so `Cents::scaledRate()` sees **floats** for overtime, tax and pension, and its float branch (line 84) is the one those take. Percentage allowances arrive as the stored **string** (the fixture writes `"12.50"`), so they take the exact string branch (lines 78 to 81).

Seeded statutory data (read from the migrations and `TaxBracketSeeder`): every `pension_rules` row and every `tax_brackets` row is a platform row with `tenant_id` and `organization_type` NULL, base `basic`, no ceiling, no floor, no minimum service. `overtime.minimum_rates` has one platform row (migration `2026_10_27_000002`, line 242). `pension.applies_to` is true for every contract type (PYR-PEN-09). A case cannot create an organisation's own pension rule or tax ladder, a type-scoped rule, a floor, a ceiling, a minimum service, a `regular_salary` base, or a different `pension.applies_to`.

### 0.3 What a case can state and what the comparer reads

**Inputs a case can state** (`PayrollCases` constants and `PayrollFixture::build()`): `period` (start, end after start, `pagume_days`); `org`: `organization_type`, `pension_scheme`, `working_days_per_month` (20 to 31), `pagume`, `lateness_deductions`, `overtime_rates_x100` (per kind, written as `"x.yy"`), `allowances` (fixed `amount_cents` or percentage `percent_x100`, written as `"x.yy"`, and `taxable`); per employee: `status`, `hire_date`, `termination_date`, `deleted`, `nationality`, `salary_cents`, `salary_history`, `contracts`, `inputs` (`unpaid_leave_thousandths`, `sick_days`, `overtime_minutes` per kind within one shift record, `lateness_minutes`), `loans`, `cost_sharing` (`rate_pct_x1000`, `outstanding_cents`, `status`, `started_on`); `run` preview or approve; `after_approval.delete`. Working days, overtime minutes and leave thousandths are range-checked; amounts, percents, salaries, balances and rates are not, so negative amounts, negative percents and very large figures pass the validator.

**Fields the comparer can read** (`PayrollFields::employee()` and `EngineReader::fields()`): the per-employee figures from `in_run` to `net`, `allowance.<key>` (the line's amount, 0 when the line is missing or 0), the loan fields, and, for an approve case, `cost_sharing_outstanding_after_approval` and the loan balances and closed flags. **Not read:** the pension step's `contributory_cents`; whether an allowance line is present on the payslip (a 0 line and a missing line both read 0); an obligation's status and `completed_at` after approval; the source labels of the tax and pension rules in the log. `days_employed` and `days_in_period` are not comparable against the engine (`engine-unexposed.php`); **no survivor in this set shows only there.**

### 0.4 How the ids were mapped

Pest's id is `hash('xxh3', realpath . mutator class . modifiedSource)` (`vendor/pestphp/pest-plugin-mutate/src/Mutation.php` line 71), where `modifiedSource` is the whole mutated file pretty-printed. A throwaway script (not kept in the repository; it runs no test and writes nothing into it) took each file from git at `6228bb7b67` (LF line endings), enumerated every mutant of the 16 mutators involved with the plugin's own `NodeVisitor` and `NodeTraverserFactory` (loaded from the plugin in `api/vendor`), and hashed it with the runner path `/home/runner/work/Ethr.et/Ethr.et/api/...`. **All 85 survivor ids were reproduced exactly, each to one mutant**, so every "what changes" sentence below is about the mutant that survived, not a candidate. (The attendance triage could not reproduce ids; inferred cause: a working copy with CRLF line endings changes the pretty-printed source and so the hash. Taking the file from the git blob avoids it.)

## 1. The survivors, line by line

### `PensionCalculator` (22): 1 CATCH-NEEDS-FIELD, 21 OUTSIDE

#### Line 52, `rule`: the organisation's own rule skipped (OUTSIDE, 2)
Ids `589307bd2faa7266` (NotIdenticalToIdentical, `$tenantId === null ? $this->inForce(...) : null`), `30e67d3d0febdb66` (TernaryNegated, `!($tenantId !== null) ? ...`).
- What changes: for an organisation, its own pension rule is never looked up, so the type rule or the platform rule applies in its place.
- Why OUTSIDE: with no organisation rule (every case: the format cannot create one) the original also falls through to the platform rule, so the rates are equal; only the log's `source` label could differ, and it is not compared. Through `rule(null, ...)` (as `PayrollStatutoryFixtureTest` calls it) the mutants look up the platform row first and label it `tenant`; the rates are the same. A test that would reach it: a Feature test that calculates payroll for an organisation holding its own pension rule. None was found by search (`PensionRulesTest` runs on platform rows; `StatutoryLocksTest` "lets an organisation end its own ladder and pension rule" ends one but was not read as calculating pay; the search was by grep and may be incomplete).

#### Line 55, `rule`: the lineage loop's stop test inverted (OUTSIDE, 2)
Ids `7b792e94ff7a9554` (IfNegated, `if (!($row !== null)) break;`), `9c9a476850dac9d4` (NotIdenticalToIdentical, `if ($row === null) break;`).
- What changes: with no organisation rule the loop stops at once and type-scoped platform rules are never read; with an organisation rule the loop keeps going and overwrites it with the type lookup.
- Why OUTSIDE: needs a type-scoped platform rule or an organisation rule, neither of which a case can create; with the seeded rows the platform rule is reached either way. `PensionRulesTest` "applies a platform rule scoped to the organisation type over the rule for every type" (Feature) creates an `ngo` rule and is inferred to fail under both.

#### Line 87, `apply`: `regular_salary` base subtracts allowances (OUTSIDE, 1)
Id `e49ba0fd5f2312a9` (PlusToMinus).
- What changes: under a rule with base `regular_salary`, the pensionable amount is basic minus allowances instead of plus.
- Why OUTSIDE: every seeded rule has base `basic` (PYR-PEN-04) and the format cannot set a base. `PayrollCharacterisationTest` "C6: a regular-salary pension base counts every allowance" (Feature) creates such a rule and is inferred to kill it.

#### Line 93, `apply`: an exempt person's `contributory_cents` (CATCH-NEEDS-FIELD, 1)
Id `66d0b24d9ae0d7c1` (IncrementInteger, `'contributory_cents' => 1`).
- What changes: for a pension-exempt person the log's `pension.contributory_cents` reads 1 instead of 0; both shares stay 0.
- Why NF: reachable through `preview()` with `nationality` `foreign` or `ethiopian_origin`, but the only place the value goes is the log (`PayrollEngine` line 1463); `EngineReader` does not read `contributory_cents`. Field needed: `contributory` (from `pension.contributory_cents`).
- Rule: **no rule**. The register never defines a contributory amount; "Figures on a payslip" does not list it, and PYR-PEN-15 says only that `pensionable` is basic for everyone and both shares are 0. Behaviour: for an exempt person the code logs 0. Scenario P-010; `GP-PEN-004` (F1 foreign, O1 ethiopian_origin) already has the inputs and lacks only the field and a rule to value it.

#### Line 104, `apply`: the floor test (OUTSIDE, 6)
Ids `53ed4c64aea85b7e` (BooleanAndToBooleanOr), `bb690c8d5b31f87f` (`$contributory >= 0`), `7a715bfae4d530a5` (`$contributory <= 0`), `c0ba59fa7eb8ecfa` (IfNegated), `22131a136e841227` (`$contributory > 1`), `cfc3c9eaf86c0a5a` (`floorCents === null`).
- What changes: the floor is applied to a zero contributory amount, or not applied when it should be, or applied with `max($contributory, null)` when there is no floor.
- Why OUTSIDE: every seeded rule has no floor (PYR-PEN-06) and the format cannot set one. With no floor, the mutants that enter the branch compute `max($contributory, null)`, which in PHP 8 returns the integer (null compares as false; for 0 the first argument is returned), so the result is unchanged; the others do not enter. A test that would reach them: a Feature test with a rule that sets `floor_cents`, including a person with 0 pensionable. **None exists** (no file under `api/tests/Feature` or `api/tests/Unit` mentions `floor_cents`).

#### Line 137, `exemption`: the minimum-service guard (OUTSIDE, 4)
Ids `04e1f1b1eb794d06` (BooleanAndToBooleanOr), `849b9d12ec1037e6` (IfNegated), `60029498580c6a20` (`minServiceDays === null && hire_date !== null`), `e38e9353643aae2a` (`minServiceDays !== null && hire_date === null`).
- What changes: the minimum-service test is skipped when a rule sets one, or entered when it sets none.
- Why OUTSIDE: `min_service_days` is seeded empty (PYR-PEN-10) and the format cannot set it. With none set, entering the branch compares `$served < null`, which is always false in PHP 8, so nothing changes. `PensionRulesTest` "applies a minimum period of service when a rule sets one" (Feature) is inferred to kill `849b9d12ec1037e6`, `60029498580c6a20` and `e38e9353643aae2a`. `04e1f1b1eb794d06` differs only when a rule sets a minimum and the person has no hire date (`Carbon::parse(null)` is now); no test covers that.

#### Line 157, `contractExemption`: the `pension.applies_to` shortcut (OUTSIDE, 4)
Ids `e8966986df75ddcf` (BooleanOrToBooleanAnd), `de7156ff17911d88` (FalseToTrue, `in_array(true, ...)`), `d3742080887b213d` (`$appliesTo !== null || ...`), `1d39537c0b2bb928` (IfNegated).
- What changes: `e896...` looks the contract up even when every type is covered (and raises a TypeError for a null list); `de71...` stops exempting when every type is excluded; `d374...` never exempts by contract type; `1d39...` exempts nobody when some type is excluded.
- Why OUTSIDE: every type is covered in the seeded parameter and the format cannot change `pension.applies_to`; with every type covered all four return null as the original does. `StatutoryLocksTest` "exempts a contract type pension.applies_to excludes, and only that one" (Feature) is inferred to kill `d374...` and `1d39...`. `de71...` needs every type excluded and `e896...` needs a null list (only a direct call can pass one; the engine never does); no test does either.

#### Lines 196 and 198, `inForce`: owner filters swapped (OUTSIDE, 2)
Ids `a79dc9cadd511e3d` (196, `$tenantId !== null`), `6605d2c6c6ac5c7c` (198, `$organizationType !== null`).
- What changes: 196 makes an organisation's lookup return the every-type platform rule and makes platform lookups lose their type filter; 198 makes a type lookup return the every-type rule. (Laravel turns `where('tenant_id', null)` into `whereNull`, inferred from the query builder's documented behaviour.)
- Why OUTSIDE: with only every-type platform rows, all lookups return the same row. Needs an organisation or type-scoped rule. `PensionRulesTest` "applies a platform rule scoped to the organisation type over the rule for every type" is inferred to kill both.

### `Cents` (21): 9 CATCH, 8 OUTSIDE, 4 NO-EFFECT

#### Line 34, `mulDiv`: the division-by-zero guard (OUTSIDE, 2)
Ids `156e0228d8c65f50` (DecrementInteger, `$den === -1`), `38ff4c3e8473de3a` (IncrementInteger, `$den === 1`).
- What changes: `156e...` throws for a denominator of -1 and lets 0 through to `intdiv`, which throws `DivisionByZeroError` with PHP's own message; `38ff...` throws for a denominator of 1.
- Why OUTSIDE: every denominator on the preview path is positive and none is 1 (period days at least 2, working days 20 to 31, 365, 1000, 1,000,000, hours times 60, and the overtime product). A denominator of 1 needs a one-day period, which the format and PYR-PER-01 forbid. A direct unit test reaches both; none exists: `CentsTest` uses denominators 2, 3 and -4, and its random test (seed 20261027, 2000 draws) draws no denominator of 1 (inferred by replaying the seed with `mt_rand`).

#### Line 40, `mulDiv`: the negative-denominator test (2 NO-EFFECT, 1 OUTSIDE)
- `cd279518f76e1c9f` (`$den < 1`) and `44e7a7c2b8207639` (`$den <= 0`): **NO-EFFECT**. They differ from `$den < 0` only at a denominator of 0, which has already thrown on line 34.
- `4ee1d3f2d4573a61` (`$den < -1`): **OUTSIDE**. For a denominator of exactly -1 the flip is skipped, `$den` stays -1 at line 48, and `2 * abs(0) >= -1` is true, so the quotient moves one step: `mulDiv(5, 1, -1)` is -5 in the original and -4 under the mutant. No payroll denominator is negative. A direct unit test with a denominator of -1 would reach it; none exists (`CentsTest` uses -4, which still flips).

#### Line 49, `mulDiv`: the direction of the half-unit step (2 NO-EFFECT, 2 OUTSIDE)
- `a3a4315fc1f5831c` (IncrementInteger, `$product < 1`) and `4f47e2f16fcf5cef` (SmallerToSmallerOrEqual, `$product <= 0`): **NO-EFFECT**. They differ only at a product of 0, and a product of 0 has remainder 0, so `2 * 0 >= $den` is false for every denominator of 1 or more and line 49 is never reached.
- `3a55c765093dd919` (DecrementInteger, `-2`) and `cda871da92b81f9a` (IncrementInteger, `-0`): **OUTSIDE**. A negative product at or past a half is rounded two units away, or not at all. On the preview path the only negative product is a negative fixed allowance prorated by days (`AllowanceService` line 60), whose result stays at or below 0 under both and is dropped at line 62; tax is 0 below the first band (no band matches), and pension, overtime and lateness products are not negative. `CentsTest` "rounds an exact half away from zero" (Unit: `mulDiv(-5, 1, 2)` and `mulDiv(10, 3, -4)`) kills both (inferred by arithmetic), outside the accuracy suite.

#### Line 78, `scaledRate`: which strings take the exact branch (OUTSIDE, 3)
Ids `ff158abc61b9a979` (`=== 0`), `387bb53e49305a1b` (`!== 1`), `fbb681cf8ca0ed7b` (`=== 2`).
- What changes: `ff15` and `387b` send every matching string to the float branch and every non-matching string into the string branch with an empty match array (an undefined-index error); `fbb6` sends every string to the float branch.
- Why OUTSIDE: on the float branch a string of up to four decimals gives the same integer as the exact branch while its value times 10,000 is well inside 2^53 (checked for `"7.35"`, `"1.75"`, `"-0.5"`, `"12.345"`, `"16.00"`, `"12.50"`), and every percent a case writes is `"%d.%02d"`, which matches the pattern. A difference needs a string the pattern rejects (more than four decimals, an exponent) or a value beyond float precision. A direct unit test reaches it; `CentsTest` "parses rates into ten-thousandths without a float" uses only strings that agree on both branches, so none exists.

#### Line 79, `scaledRate`: the decimal part of a string rate (CATCH, 4)
Ids `8e6b070d7fb51ed7` (pad to 3), `22711101ccf6ae95` (pad to 5), `d9cea19893abe5d0` (`$m[4]`, always empty), `0b1d1a55b2d867d7` (PlusToMinus).
- What changes: a percent such as `"12.50"` is read as 12.05, 17.00, 12.00 and 11.50 respectively. A fraction of `"00"` is read correctly by all four.
- Rule: PYR-ALW-02 (percentage allowance is that percent of basic, rounded), PYR-ALW-04, PYR-ROUND-01.
- Scenario **P-002**. Field `allowance.<key>` (and `allowances_total`, `allowances_taxable`, `gross`, `taxable`, `income_tax`, `net`): smaller for `8e6b`, `d9ce`, `0b1d`; larger for `2271`. Existing cases `GP-ALW-002` to `GP-ALW-006` use 10.00% and 5.00% only, whose `"00"` fraction pads to 0 under every mutant; a fractional percent is what is missing.

#### Line 81, `scaledRate`: the sign of a string rate (CATCH, 2)
Ids `bb3fb5bbc5e3a36d` (`$m[0] === '-'`), `4b1b4cd2a841509c` (`$m[2] === '-'`).
- What changes: a negative string rate such as `"-5.00"` is read as positive (the whole match and the integer digits are never `'-'`).
- Rule: PYR-ALW-02 and PYR-ALW-05 (an allowance that comes to 0 or less is left off, `allowance.<key>` 0). The register does not say whether a negative percentage rule is a valid input; ALW-05 settles the figure if it is.
- Scenario **P-003**. Field `allowance.<key>`: the original leaves it off, the mutants pay it (larger), and `allowances_total`, `gross`, `net` follow. `CentsTest` (`scaledRate('-0.5')`, Unit) would also kill both.

#### Line 84, `scaledRate`: float rates rounded, ceiled or floored (CATCH, 2)
Ids `d7c955a209a155fe` (RoundToCeil), `6dde03d4fa2e2638` (RoundToFloor).
- What changes: a float rate whose product with 10,000 is a hair off a whole number is scaled one unit up or down. Two-decimal overtime rates such as 1.61 (`16100.000000000002`) and 2.01 (`20099.999999999996`) are; 1.50, 1.60, 1.75, 2.00, 2.50 and every seeded tax and pension rate are exact. Checked for every two-decimal rate from 1.50 to 5.00: 20 differ under ceil (1.61, 1.62, 2.22, ...) and 20 under floor (1.63, 2.01, 2.03, ...).
- Rule: PYR-OT-01 (one fraction with the multiplier, rounded once), PYR-OT-02 (the organisation's rate where above the floor), PYR-OT-03.
- Scenario **P-001**. Field `overtime_normal` larger under RoundToCeil (rate 1.61); `overtime_night` smaller under RoundToFloor (rate 2.01); `overtime`, `gross`, `taxable`, `income_tax`, `net` follow. `GP-OT-002` nearly does it with 1.60 and 2.00, which are exact.

#### Line 89, `multiply`: the overflow guard's boundary (CATCH, 1)
Id `308506f056565a11` (GreaterToGreaterOrEqual).
- What changes: a product exactly at the guard's boundary (`abs($b) == intdiv(PHP_INT_MAX, abs($a))`, which fits in 64 bits) throws `OverflowException` instead of being computed.
- Why CATCH: with a monthly salary whose taxable amount `T` has `intdiv(PHP_INT_MAX, T) = 350000` (the 35% band's scaled rate), the original taxes it and the mutant throws at the tax step; nothing earlier multiplies near the limit (proration by 31, pension by 70,000 and 110,000 are well inside). Rule: PYR-TAX-01, PYR-TAX-03; the register is silent on how large a figure payroll must accept (gap 7).
- Scenario **P-011**, lowest priority: it pins the overflow guard, not a pay rule. Any compared field shows it (the mutant produces no entry; the golden test errors instead of comparing).

### `OvertimeCalculator` (12): 12 OUTSIDE

#### Line 46, `calculate`: the early return (OUTSIDE, 9)
- `2fe61efce6c10d0a` (DecrementInteger, `$overtimeMinutes <= -1`) and `5b3178b4db2bcb15` (SmallerOrEqualToSmaller, `$overtimeMinutes < 0`): **OUTSIDE**. They differ only at 0 minutes, where the mutant goes on to `Cents::mulDiv($basic, 0 * rate, den)`, which is 0, the original's answer, but first calls `ratesFor()`. That call throws `PayrollRunRefused` when `overtime.minimum_rates` has no row in force for the date (`StatutoryRuleSet::list()` line 63), where the original returns 0 without resolving anything. On the payroll path `ratesFor()` has already run for the same organisation and date (`PayrollEngine` line 1374, memoised), so preview cannot show it; a direct call with 0 minutes at a date before the floor's first row would. No test does (`OvertimeCalculatorTest` "returns zero for zero overtime minutes" runs with the floor in force).
- `39bf77b490099ddb` and `a8b3ff69129d5912` (BooleanOrToBooleanAnd, the two `||`), `20f6236060f37445` (`$workingDaysPerMonth <= -1`), `a111f450b09f9345` (`$workingDaysPerMonth < 0`), `d1c5a9981cbcb248` (`$hoursPerDay <= -1`), `e21cd56f4b259d5d` (`$hoursPerDay < 0`): **OUTSIDE**. They differ for negative minutes (negative pay instead of 0) or for 0 working days or 0 hours (a division by zero instead of 0). On the preview path minutes are 0 or more (the tally only adds minutes), working days are 20 to 31 and hours are the locked 8. `OvertimeCalculatorTest` (Feature) "returns zero for negative overtime minutes", "returns zero for zero working days" and "returns zero for zero hours per day" are inferred to kill each of them.
- `a1635ea6f8830e31` (IncrementInteger, `$workingDaysPerMonth <= 1`): **OUTSIDE**. Pays 0 when working days are 1; the format allows 20 to 31. No test uses 1.

#### Lines 74 and 75, `minimumRates`: organisation and platform swapped (OUTSIDE, 3)
Ids `19f0410a84db09f6` (74, `$tenantId !== null ? null : ...`), `89665bb6ba5392e2` (74, TernaryNegated), `2e6f9f8fea76c44d` (75, `$tenant !== null ? platform : for($tenant)`).
- What changes: an organisation gets the platform floors instead of those resolved for its type; a call with no organisation passes null to `tenantFor(int)` or `for(Tenant)`, a TypeError.
- Why OUTSIDE: `overtime.minimum_rates` has only its platform row and is locked, so both resolutions give the same floors for every organisation a case can create. It would need a type-scoped floor row. `OvertimeCalculatorTest` (Feature) calls `calculate()` with no organisation, so all three are inferred to fail there with a TypeError.

### `CostSharingService` (18): 3 CATCH, 8 CATCH-NEEDS-FIELD, 5 OUTSIDE, 2 NO-EFFECT

#### Line 49, `calculateDeduction`: the zero guard (3 CATCH, 2 OUTSIDE, 2 NO-EFFECT)
- `fc3a79e48fe9872b` (IncrementInteger, `outstanding_cents <= 1`): **CATCH**. An obligation with exactly 1 cent outstanding deducts nothing instead of its last cent. Rule PYR-CS-01. Scenario **P-004**: `cost_sharing` smaller, `cost_sharing_outstanding_after` larger, `other_deductions` and `total_deductions` smaller, `net` larger. `GP-CS-001` has a final instalment clamped to the balance, but not a 1-cent balance.
- `cf63120270d4c785` (BooleanOrToBooleanAnd): **CATCH**. With a positive gross and a negative outstanding balance the mutant deducts the negative balance (`min(deduction, outstanding)`), raising net. Gross is never negative on the preview path, and a zero gross gives 0 either way. Rule PYR-CS-01 ("0 ... when nothing is outstanding"), which settles it only if a negative balance counts as "nothing outstanding" (gap 2). Scenario **P-006**: `cost_sharing` smaller (negative), `cost_sharing_outstanding_after` changes, `net` larger. The column is a signed `bigInteger`, so the input stores on SQLite and MariaDB alike.
- `10140f09080e6752` (IncrementInteger, `grossCents <= 1`): **CATCH**. A gross of exactly 1 cent deducts nothing; the original deducts `intdiv(1 * r, 10000)`, which is 1 only at a rate of 100% or more. Rule PYR-CS-01, PYR-CS-06. Scenario **P-007**: `cost_sharing` smaller, `net` larger.
- `51606ac37e7f1b8b` (DecrementInteger, `outstanding_cents <= -1`) and `32b352e28c12843e` (SmallerOrEqualToSmaller, `outstanding_cents < 0`): **OUTSIDE**. They differ only at 0 outstanding, where the mutant computes `min(deduction, 0)`, which differs from 0 only for a negative deduction, that is a negative rate. The format's validator accepts a negative `rate_pct_x1000`, but the harness cannot carry one: `EngineReader::rowEcho()` checks the stored rate with `intdiv(rate + 5, 10)`, which truncates toward zero for a negative rate (-5000 gives -499 against a stored -500), so such a case fails its echo check (observation 2). The product bounds the rate (`CostSharingApiTest` "the deduction rate is required and bounded"). A direct unit test with a negative rate and 0 outstanding would reach it; none exists.
- `359f5a20ed62d118` (DecrementInteger, `grossCents <= -1`) and `740f912d6f1737a5` (SmallerOrEqualToSmaller, `grossCents < 0`): **NO-EFFECT**. They differ only at a gross of 0, where the mutant computes `intdiv(0 * r, 10000) = 0` and returns `min(0, outstanding)` with outstanding above 0 (an outstanding of 0 or less still returns 0 at the guard), which is 0.

#### Lines 72 and 76, `applyDeduction`: the zero guard and the floor at 0 (OUTSIDE, 3)
- `a2e08a793212ad68` (`$deductionCents <= -1`), `55612f6be0403d1a` (`$deductionCents < 0`): a deduction of 0 is applied; it changes something only for an obligation with 0 outstanding, which the mutant then completes. The only caller, `PayrollBalanceService::apply()`, never passes a deduction of 0 (line 156 keeps only those above 0). `CostSharingTest` "ignores a zero deduction rather than touching the row" (Feature) uses 5,000,000 outstanding, so it is inferred not to kill them; no test applies 0 to a 0 balance.
- `1f2966a5c24438ad` (`max(-1, ...)`): a deduction above the balance leaves -1 instead of 0. The only caller refuses a deduction above the balance (line 69). `CostSharingTest` "never drives the balance negative" (Feature) is inferred to kill it.

#### Line 80, `applyDeduction`: completing the obligation (CATCH-NEEDS-FIELD, 4)
Ids `a0dd10e4152da99b` (`=== -1`: never completed), `3c2b75c4aae9fb73` (`!== 0`: completed when something is left, not when nothing is), `8ef0c8822ea7731a` (`=== 1`: completed with 1 cent left, not at 0), `d1117bc49cfd6b90` (TernaryNegated: as `!== 0`).
- Why NF: reached by an approve case (section 0.1). The balance is right under every mutant; only the status is wrong, and no field reads it. Field needed: `cost_sharing_completed_after_approval` (1 when the obligation's status is `completed`), the counterpart of `loan.<key>.closed_after_approval`, read in `EngineReader::fields()` next to `cost_sharing_outstanding_after_approval` (lines 338 to 343).
- Rule: PYR-CS-07 ("completes it when that reaches 0"). Scenario **P-008**: `GP-CS-005` as it stands. For the person whose balance reaches 0 the flag is smaller under all four; for the person left with a balance it is larger under `3c2b` and `d111`. `GP-CS-005`'s working lines already say "stays active" and "the obligation is completed", but assert neither. Feature tests `PayrollCostSharingTest` "the final instalment withholds only what is owed and closes the obligation" and `CostSharingTest` "completes the obligation the moment the balance reaches zero" are inferred to kill them.

#### Line 83, `applyDeduction`: stamping `completed_at` (CATCH-NEEDS-FIELD, 4)
Ids `0cef220b0bf75e28` (`=== -1`), `3afe2640f59ca3d2` (`!== 0`), `660fd4fa03e99803` (`=== 1`), `a60eea6f7d37edec` (TernaryNegated).
- What changes: `completed_at` is not stamped when the balance reaches 0, or is stamped when it does not. The status flag above would not see these: line 80 is untouched.
- Why NF: as line 80. Field needed: `cost_sharing_completed_at_set_after_approval` (1 when `completed_at` is not null). Rule: **no rule** mentions `completed_at`; PYR-CS-07 says only "completes it" (gap 5). Scenario P-008, same direction as line 80.

### `TaxCalculator` (3): 3 OUTSIDE

#### Line 115, `resolve`: the organisation's own ladder (OUTSIDE, 1)
Id `ffc5acfad91f50b4` (IfNegated, `if (!($tenantId !== null))`).
- What changes: an organisation's own ladder is never a candidate; with no organisation, a `tenant` candidate is added that reads the platform rows under the label `tenant`.
- Why OUTSIDE: a case cannot give an organisation its own ladder, and with none the platform ladder applies either way; the source label is in the log, not compared. `StatutoryLocksTest` "still honours a ladder an organisation saved before ladders were locked" (Feature) is inferred to kill it.

#### Lines 161 and 163, `rowsInForce`: owner filters swapped (OUTSIDE, 2)
Ids `9469914a09bb813d` (161), `bd47a9b6cbfa4367` (163). The same shape as `PensionCalculator` 196 and 198: the organisation's lookup returns the platform ladder, or a type lookup returns the every-type ladder. With only every-type platform rows the ladder is the same. `StatutoryLocksTest` "still honours a ladder an organisation saved before ladders were locked" (161) and "taxes a type with no ladder of its own on its parent type's ladder" (163) are inferred to kill them.

### `AllowanceService` (9): 2 CATCH, 2 CATCH-NEEDS-FIELD, 4 OUTSIDE, 1 NO-EFFECT

#### Line 59, `resolve`: prorate only part-period fixed allowances (CATCH, 1)
Id `306bcfdfcd058db0` (SmallerToSmallerOrEqual, `$employedDays <= $periodDays`).
- What changes: a fixed allowance for a whole period is also passed through `mulDiv(amount, days, days)`, which returns the amount exactly, unless `amount * days` leaves 64 bits, where it throws `OverflowException`.
- Why CATCH: a non-taxable fixed allowance above `PHP_INT_MAX / 31` cents (about 2.98 x 10^17) in a 31-day month is paid by the original (gross still fits; taxable is basic only) and throws under the mutant. Rule PYR-ALW-03. Scenario **P-012**, lowest priority with P-011 (gap 7). For every realistic amount the mutant is equal to the original.

#### Line 60, `resolve`: `max(-1, $employedDays)` (OUTSIDE, 1)
Id `fab0518e4a15fd6e`.
- What changes: a negative day count is clamped to -1 instead of 0.
- Why OUTSIDE: the engine never passes a negative day count (`$workedDays` is 0 or more, line 1225). Even for a direct call it shows only with a negative fixed amount, which -1 days turns positive. No test.

#### Line 62, `resolve`: dropping non-positive allowances (1 CATCH, 2 CATCH-NEEDS-FIELD)
- `e85c4b0f652b7ae2` (IncrementInteger, `$amount <= 1`): **CATCH**. A 1-cent allowance is dropped. Rule PYR-ALW-05, PYR-ALW-03. Scenario **P-005**: `allowance.<key>` smaller, `allowances_total`, `gross`, `net` follow.
- `2f7c9a61eb4a2097` (DecrementInteger, `$amount <= -1`) and `f9546209ff6ffbaf` (SmallerOrEqualToSmaller, `$amount < 0`): **CATCH-NEEDS-FIELD**. An allowance of exactly 0 is kept as a 0 line on the payslip (`allowances` items and the log's `allowances.items`); every sum is unchanged, and `allowance.<key>` reads 0 for a 0 line and for a missing one. Field needed: whether the line is on the payslip, for example `allowance.<key>.listed` (1 or 0) or a count of allowance lines. Rule PYR-ALW-05 ("left off the payslip"). Scenario **P-009**.

#### Lines 96 and 97, `amountFor`: defaults for a rule with no figure (3 OUTSIDE, 1 NO-EFFECT)
- `28d27cfc41b3cfeb` (96, default percent 1) and `15890c25c4b3b788` (97, default amount 1 cent): **OUTSIDE**. A percentage rule with no numeric percent pays 1% of basic, a fixed rule with no amount pays 1 cent. The format always writes a figure. A Feature test with such a rule would reach them; none found (`PayrollAllowanceTest` test names show none).
- `2cb73916dff58100` (96, default percent -1): **OUTSIDE**. A rule with no numeric percent gives -1% of basic instead of 0; both are dropped at line 62 for any basic of 0 or more, which is every basic the engine passes. Only a direct call with a negative basic shows it. No test.
- `cc274766b6fff80a` (97, default amount -1): **NO-EFFECT**. The amount -1, prorated by `max(0, days) / periodDays` with days below the period, is never above 0, so it is dropped at line 62 exactly as 0 is; for a denominator of 0 both versions throw the same `DivisionByZeroError` from `mulDiv`.

## 2. Counts

| Class | Pension | Cents | CostSharing | Overtime | Allowance | Tax | **All** |
|---|---:|---:|---:|---:|---:|---:|---:|
| CATCH | 0 | 9 | 3 | 0 | 2 | 0 | **14** |
| CATCH-NEEDS-FIELD | 1 | 0 | 8 | 0 | 2 | 0 | **11** |
| OUTSIDE | 21 | 8 | 5 | 12 | 4 | 3 | **53** |
| NO-EFFECT | 0 | 4 | 2 | 0 | 1 | 0 | **7** |
| UNDECIDED-RULE | 0 | 0 | 0 | 0 | 0 | 0 | **0** |
| UNSURE | 0 | 0 | 0 | 0 | 0 | 0 | **0** |
| **Total** | **22** | **21** | **18** | **12** | **9** | **3** | **85** |

Under the brief's literal rule for the approval path (section 0.1), the eight line-80 and line-83 ids move from CATCH-NEEDS-FIELD to OUTSIDE: CATCH 14, CATCH-NEEDS-FIELD 3, OUTSIDE 61, NO-EFFECT 7.

Of the 14 CATCH, 2 pin only the overflow guard (P-011, P-012) and 1 depends on reading "nothing is outstanding" as including a negative balance (P-006). No CATCH depends on an Undecided rule: the scenarios avoid Pagume under `daily_rate` (PYR-ALW-07, PYR-PAG-05, PYR-PAG-06), leave and lateness (PYR-ROUND-04, PYR-ROUND-05, PYR-LATE-06) and negative net (PYR-NET-02).

**How the ids were checked.** A script read the 85 ids from the six payroll-parts tables of the survivor list's bucket A, and the ids from section 6 of this file, and confirmed that the two sets are equal, that no id repeats in section 6, that each row's line and mutator match the survivor list and the recomputed mutant (section 0.4), and that the class counts equal the table above. Its output is in section 7.

## 3. Proposed scenarios

Inputs only. Unless stated: period 2026-10-01 to 2026-10-31, `pagume_days` 0, `org.organization_type` `private`, one employee with status `confirmed`, `hire_date` 2020-01-01, no termination, nationality `ethiopian`, no history, no contracts, no leave, no lateness, preview. The field named is the one that shows the mutant, with the direction of the mutant against the original. Ordered by money effect: net, tax, pension and cost sharing first; field-only and overflow scenarios last.

- **P-001** Organisation overtime rates whose decimal is not exact in binary. `org.overtime_rates_x100` normal 161, night 201; salary 2,000,000; `overtime_minutes` normal 240, night 240. Targets Cents 84 `d7c955a209a155fe` (RoundToCeil: `overtime_normal` larger) and `6dde03d4fa2e2638` (RoundToFloor: `overtime_night` smaller); `overtime`, `gross`, `taxable`, `income_tax`, `net` follow. Rules PYR-OT-01, PYR-OT-02, PYR-OT-03. Near: `GP-OT-002` (1.60 and 2.00 are exact).
- **P-002** A percentage allowance with a fractional percent. `org.allowances.position` percentage, `percent_x100` 1250, taxable; salary 1,000,000. Targets Cents 79 `8e6b070d7fb51ed7` (smaller), `22711101ccf6ae95` (larger), `d9cea19893abe5d0` (smaller), `0b1d1a55b2d867d7` (smaller), in `allowance.position`, `allowances_total`, `allowances_taxable`, `gross`, `taxable`, `income_tax`, `net`. Rules PYR-ALW-02, PYR-ALW-04, PYR-ROUND-01. Near: `GP-ALW-002` to `GP-ALW-006` (whole percents).
- **P-003** A negative percentage allowance. `org.allowances.levy` percentage, `percent_x100` -500 (a whole negative percent; see observation 2), taxable; salary 1,000,000. Targets Cents 81 `bb3fb5bbc5e3a36d`, `4b1b4cd2a841509c`: `allowance.levy` larger; `allowances_total`, `allowances_taxable`, `gross`, `net` follow. Rules PYR-ALW-02, PYR-ALW-05. May be merged into P-002 (the `"00"` fraction of `"-5.00"` leaves the line-79 mutants equal to the original on this line). The register does not say whether a negative percentage rule is valid input (gap 1). Not checked against the oracle.
- **P-004** The last cent of cost sharing. Salary 1,000,000; `cost_sharing` rate_pct_x1000 10000, outstanding 1, active, started 2025-01-01. Targets CostSharing 49 `fc3a79e48fe9872b`: `cost_sharing` smaller, `cost_sharing_outstanding_after` larger, `other_deductions` and `total_deductions` smaller, `net` larger. Rule PYR-CS-01. Near: `GP-CS-001` (a clamped final instalment, not a 1-cent balance).
- **P-005** A 1-cent fixed allowance. `org.allowances.token` fixed, amount_cents 1, taxable; salary 1,000,000. Targets Allowance 62 `e85c4b0f652b7ae2`: `allowance.token` smaller, `allowances_total`, `allowances_taxable`, `gross`, `taxable`, `net` follow. Rules PYR-ALW-03, PYR-ALW-05.
- **P-006** A negative cost-sharing balance. Salary 1,000,000; `cost_sharing` rate_pct_x1000 10000, outstanding -100, active, started 2025-01-01. Targets CostSharing 49 `cf63120270d4c785`: `cost_sharing` smaller (negative), `cost_sharing_outstanding_after` changes, `total_deductions` smaller, `net` larger. Rule PYR-CS-01. **Settled only if** a negative balance is "nothing outstanding" (gap 2); an author who reads it otherwise should mark the field not settled. Not checked against the oracle.
- **P-007** Cost sharing at 100% on a 1-cent gross. Salary 1 cent; `cost_sharing` rate_pct_x1000 100000 (100.00%), outstanding 1,000, active, started 2025-01-01. Targets CostSharing 49 `10140f09080e6752`: `cost_sharing` smaller, `cost_sharing_outstanding_after` larger, `total_deductions` smaller, `net` larger. Rules PYR-CS-01, PYR-CS-06. Net is not below zero under either version, so PYR-NET-02 is not reached. The register states no upper bound on the rate (gap 3); 100.00% is used so that the case stays inside any plausible bound. Not checked against the oracle.
- **P-008** (needs two fields) Completing an obligation on approval. `GP-CS-005` unchanged (`run` approve; one obligation drawn down part of the way, one to 0). New fields `cost_sharing_completed_after_approval` and `cost_sharing_completed_at_set_after_approval`. Targets CostSharing 80 `a0dd10e4152da99b`, `3c2b75c4aae9fb73`, `8ef0c8822ea7731a`, `d1117bc49cfd6b90` (status flag) and 83 `0cef220b0bf75e28`, `3afe2640f59ca3d2`, `660fd4fa03e99803`, `a60eea6f7d37edec` (`completed_at` flag): smaller for the person whose balance reaches 0 under all eight; larger for the other person under `3c2b`, `d111`, `3afe`, `a60e`. Rule PYR-CS-07 for the status; no rule for `completed_at` (gap 5).
- **P-009** (needs a field) A 0 allowance left off the payslip. `org.allowances.nil` fixed, amount_cents 0, taxable; salary 1,000,000. (Alternatively a fixed allowance for a person hired after the period's end, PYR-PRO-04.) New field `allowance.nil.listed`. Targets Allowance 62 `2f7c9a61eb4a2097`, `f9546209ff6ffbaf`: `allowance.nil.listed` larger. Rule PYR-ALW-05.
- **P-010** (needs a field; blocked on the register) An exempt person's contributory amount. `GP-PEN-004` unchanged (F1 foreign, O1 ethiopian_origin). New field `contributory`. Targets Pension 93 `66d0b24d9ae0d7c1`: larger. **No rule** defines the value (gap 4), so no author can type it until one does.
- **P-011** (overflow corner) A salary at the multiply guard's boundary. Salary 26,352,450,000,000 cents (for which `intdiv(PHP_INT_MAX, salary)` is exactly 350,000, the 35% band's scaled rate), no allowances, Ethiopian, private. Targets Cents 89 `308506f056565a11`: the mutant throws `OverflowException` at the tax step, so the compared fields (`income_tax`, `net` and the rest) are not produced and the golden test errors. Rules PYR-TAX-01, PYR-TAX-03. The register is silent on whether payroll must accept such a figure (gap 7). Not checked against the oracle, whose own `Exact::mul` has an overflow guard (`ExactArithmeticTest`); the oracle may refuse this input, in which case the case needs an `oracle-findings.php` entry or must be treated as engine-only.
- **P-012** (overflow corner) A full-period fixed allowance whose product with the period's days leaves 64 bits. `org.allowances.huge` fixed, amount_cents 300,000,000,000,000,000, **non-taxable** (a taxable one makes the original throw at the tax step too); salary 1,000,000. Targets Allowance 59 `306bcfdfcd058db0`: the mutant throws `OverflowException` in `mulDiv(amount, 31, 31)`, so `allowance.huge` and every later field are not produced and the golden test errors. Rule PYR-ALW-03; gap 7. Not checked against the oracle; as for P-011, its overflow guard may refuse the input.

One case can carry several of these as separate employees and allowances, except where an organisation-level input differs (P-001's rates, and the allowances of P-002, P-003, P-005, P-009 and P-012, which every employee of the case would receive).

## 4. Register gaps

1. **Negative allowance rules.** PYR-ALW-02 and PYR-ALW-03 do not say whether a negative percent or a negative fixed amount is a valid rule. PYR-ALW-05 settles the payslip figure (0 or less is left off), so P-003 can be valued, but the register should say whether such a rule may exist at all.
2. **A negative cost-sharing balance.** PYR-CS-01 says the deduction is 0 "when nothing is outstanding"; the code tests `outstanding_cents <= 0`. Whether a negative balance is "nothing outstanding" is not stated (P-006).
3. **Bounds on the cost-sharing rate.** PYR-CS-01 and PYR-CS-06 give the arithmetic and the two-decimal storage but no range. A rate above 100% or below 0 runs through the same formula (a negative rate gives a negative deduction against a positive balance). The product bounds it on entry (`CostSharingApiTest`); the register does not.
4. **The contributory amount.** `pension.contributory_cents` is logged for every person, held between floor and ceiling for a covered one and 0 for an exempt one, but no rule defines it (P-010).
5. **When an obligation is completed.** PYR-CS-07 says approval "completes it when that reaches 0". It does not mention `completed_at`, and no case field asserts either the status or the stamp (P-008). PYR-LOAN-03 has `closed_after_approval` for loans; cost sharing has no counterpart.
6. **The precision of an allowance percent and an overtime rate.** PYR-CS-06 states cost sharing's two decimals; PYR-ALW-02 and PYR-OT-02 do not state how many decimals a percent or a multiplier carries, or how one with more is read. The code reads a string percent exactly up to four decimals, and anything else (a float, or a string with five or more decimals) as `round(value x 10,000)`.
7. **The largest figure payroll handles.** No rule says what happens when a product leaves 64-bit integers. `Cents` throws `OverflowException` (its docblock), which refuses the whole preview or run; P-011 and P-012 would pin the boundary.
8. **A pension floor and a zero pensionable amount.** PYR-PEN-06 says there is no floor today. The code applies a floor only when the contributory amount is above 0 (line 104), so a person with 0 pensionable pays nothing even under a floor. No rule says so; it matters only once a floor is set.
9. **A rule with no figure.** No rule says what a percentage allowance with no percent or a fixed allowance with no amount pays; the code pays 0 (lines 96 and 97). Product validation was not read.

## 5. Observations (not verdicts)

1. **Two mutants were counted as caught that no accuracy input appears able to distinguish.** The recomputed candidate list (section 0.4) shows that `OvertimeCalculator` line 46 `$hoursPerDay <= 1` (IncrementInteger) and `Cents` line 49 `$product < -1` (DecrementInteger) were generated and are not among the survivors. Hours per day is locked at 8 in every case, and a product of exactly -1 over a denominator of 2 arises in no case (no case states a negative amount, percent, balance or rate). Inferred: each was killed by a failure that is not about the mutant, for example the `PayslipRestatedTest` instability under `--parallel` that the run report records for this group's first attempt. If so, some of the 222 mutants counted as caught were caught by chance, and a re-run could add survivors.
2. **Test support cannot spell some negative inputs.** `PayrollFixture::twoDecimals()` writes `sprintf('%d.%02d', intdiv($x, 100), $x % 100)`, so -50 becomes `"0.-50"` (any negative value that is not a whole multiple of 100); the cost-sharing rate is written the same way with three decimals. `EngineReader::rowEcho()` checks a stored rate with `intdiv($rate + 5, 10)`, which truncates toward zero for a negative rate. Whole negative percents (`-500`) are spelt correctly; negative rates of cost sharing fail the echo check.
3. **Overtime rates pass through a float.** An organisation's rate is stored as `"1.61"`, cast to float in `ratesFor()` (line 121), and turned back into ten-thousandths by `Cents::scaledRate()`'s float branch, `round(1.61 x 10,000)` = `round(16100.000000000002)`. The answer is exact only because of `round()`; the exact string branch is bypassed. No case pins it (P-001 would). Tax and pension rates are also floats, but every seeded one is exact.
4. **`applyDeduction()`'s guards are unreachable from the application.** Its `<= 0` return and its `max(0, ...)` cannot fire through `PayrollBalanceService::apply()`, which passes only deductions above 0 and refuses one above the balance. They are defensive; three survivors (lines 72 and 76) live there.
5. **`AllowanceService::resolve()`'s `max(0, $employedDays)` is unreachable from the engine**, which never passes a negative day count (line 60).
6. **The tenant id is never null on the payroll path**, but `TaxCalculator::calculate()`, `OvertimeCalculator::calculate()` and `PensionCalculator::rule()` all accept null and resolve the platform's rules for it. Several resolution survivors (Tax 115, Pension 52, Overtime 74 and 75) differ only on that null path or with rules a case cannot create.
7. **Organisation and type rules are untested by the accuracy suite.** All 16 resolution survivors (Pension 52, 55, 196, 198; Tax 115, 161, 163; Overtime 74, 75; and the four line-157 `applies_to` ones) need an organisation-owned or type-scoped row, or a `pension.applies_to` exclusion, which the case format has no input for. The Feature tests named above cover most of them; adding an `org.own_pension_rule`, `org.own_tax_ladder` or `org.pension_applies_to` input to the format would bring them in.
8. **`PensionCalculator::apply()` receives every allowance as `$fixedAllowancesCents`** (`PayrollEngine` line 1456 passes `$totalAllowances`). Already recorded under PYR-PEN-04; noted again because survivor 87 sits on that line.

## 6. Every id, once

| Id | Class | Line | Method | Mutator | Category | Scenario |
|---|---|---:|---|---|---|---|
| 589307bd2faa7266 | PensionCalculator | 52 | rule | NotIdenticalToIdentical | OUTSIDE | - |
| 30e67d3d0febdb66 | PensionCalculator | 52 | rule | TernaryNegated | OUTSIDE | - |
| 7b792e94ff7a9554 | PensionCalculator | 55 | rule | IfNegated | OUTSIDE | - |
| 9c9a476850dac9d4 | PensionCalculator | 55 | rule | NotIdenticalToIdentical | OUTSIDE | - |
| e49ba0fd5f2312a9 | PensionCalculator | 87 | apply | PlusToMinus | OUTSIDE | - |
| 66d0b24d9ae0d7c1 | PensionCalculator | 93 | apply | IncrementInteger | CATCH-NEEDS-FIELD | P-010 |
| 53ed4c64aea85b7e | PensionCalculator | 104 | apply | BooleanAndToBooleanOr | OUTSIDE | - |
| bb690c8d5b31f87f | PensionCalculator | 104 | apply | GreaterToGreaterOrEqual | OUTSIDE | - |
| 7a715bfae4d530a5 | PensionCalculator | 104 | apply | GreaterToSmallerOrEqual | OUTSIDE | - |
| c0ba59fa7eb8ecfa | PensionCalculator | 104 | apply | IfNegated | OUTSIDE | - |
| 22131a136e841227 | PensionCalculator | 104 | apply | IncrementInteger | OUTSIDE | - |
| cfc3c9eaf86c0a5a | PensionCalculator | 104 | apply | NotIdenticalToIdentical | OUTSIDE | - |
| 04e1f1b1eb794d06 | PensionCalculator | 137 | exemption | BooleanAndToBooleanOr | OUTSIDE | - |
| 849b9d12ec1037e6 | PensionCalculator | 137 | exemption | IfNegated | OUTSIDE | - |
| 60029498580c6a20 | PensionCalculator | 137 | exemption | NotIdenticalToIdentical | OUTSIDE | - |
| e38e9353643aae2a | PensionCalculator | 137 | exemption | NotIdenticalToIdentical | OUTSIDE | - |
| e8966986df75ddcf | PensionCalculator | 157 | contractExemption | BooleanOrToBooleanAnd | OUTSIDE | - |
| de7156ff17911d88 | PensionCalculator | 157 | contractExemption | FalseToTrue | OUTSIDE | - |
| d3742080887b213d | PensionCalculator | 157 | contractExemption | IdenticalToNotIdentical | OUTSIDE | - |
| 1d39537c0b2bb928 | PensionCalculator | 157 | contractExemption | IfNegated | OUTSIDE | - |
| a79dc9cadd511e3d | PensionCalculator | 196 | inForce | IdenticalToNotIdentical | OUTSIDE | - |
| 6605d2c6c6ac5c7c | PensionCalculator | 198 | inForce | IdenticalToNotIdentical | OUTSIDE | - |
| 156e0228d8c65f50 | Cents | 34 | mulDiv | DecrementInteger | OUTSIDE | - |
| 38ff4c3e8473de3a | Cents | 34 | mulDiv | IncrementInteger | OUTSIDE | - |
| 4ee1d3f2d4573a61 | Cents | 40 | mulDiv | DecrementInteger | OUTSIDE | - |
| cd279518f76e1c9f | Cents | 40 | mulDiv | IncrementInteger | NO-EFFECT | - |
| 44e7a7c2b8207639 | Cents | 40 | mulDiv | SmallerToSmallerOrEqual | NO-EFFECT | - |
| 3a55c765093dd919 | Cents | 49 | mulDiv | DecrementInteger | OUTSIDE | - |
| a3a4315fc1f5831c | Cents | 49 | mulDiv | IncrementInteger | NO-EFFECT | - |
| cda871da92b81f9a | Cents | 49 | mulDiv | IncrementInteger | OUTSIDE | - |
| 4f47e2f16fcf5cef | Cents | 49 | mulDiv | SmallerToSmallerOrEqual | NO-EFFECT | - |
| ff158abc61b9a979 | Cents | 78 | scaledRate | DecrementInteger | OUTSIDE | - |
| 387bb53e49305a1b | Cents | 78 | scaledRate | IdenticalToNotIdentical | OUTSIDE | - |
| fbb681cf8ca0ed7b | Cents | 78 | scaledRate | IncrementInteger | OUTSIDE | - |
| 8e6b070d7fb51ed7 | Cents | 79 | scaledRate | DecrementInteger | CATCH | P-002 |
| 22711101ccf6ae95 | Cents | 79 | scaledRate | IncrementInteger | CATCH | P-002 |
| d9cea19893abe5d0 | Cents | 79 | scaledRate | IncrementInteger | CATCH | P-002 |
| 0b1d1a55b2d867d7 | Cents | 79 | scaledRate | PlusToMinus | CATCH | P-002 |
| bb3fb5bbc5e3a36d | Cents | 81 | scaledRate | DecrementInteger | CATCH | P-003 |
| 4b1b4cd2a841509c | Cents | 81 | scaledRate | IncrementInteger | CATCH | P-003 |
| d7c955a209a155fe | Cents | 84 | scaledRate | RoundToCeil | CATCH | P-001 |
| 6dde03d4fa2e2638 | Cents | 84 | scaledRate | RoundToFloor | CATCH | P-001 |
| 308506f056565a11 | Cents | 89 | multiply | GreaterToGreaterOrEqual | CATCH | P-011 |
| 39bf77b490099ddb | OvertimeCalculator | 46 | calculate | BooleanOrToBooleanAnd | OUTSIDE | - |
| a8b3ff69129d5912 | OvertimeCalculator | 46 | calculate | BooleanOrToBooleanAnd | OUTSIDE | - |
| 20f6236060f37445 | OvertimeCalculator | 46 | calculate | DecrementInteger | OUTSIDE | - |
| 2fe61efce6c10d0a | OvertimeCalculator | 46 | calculate | DecrementInteger | OUTSIDE | - |
| d1c5a9981cbcb248 | OvertimeCalculator | 46 | calculate | DecrementInteger | OUTSIDE | - |
| a1635ea6f8830e31 | OvertimeCalculator | 46 | calculate | IncrementInteger | OUTSIDE | - |
| 5b3178b4db2bcb15 | OvertimeCalculator | 46 | calculate | SmallerOrEqualToSmaller | OUTSIDE | - |
| a111f450b09f9345 | OvertimeCalculator | 46 | calculate | SmallerOrEqualToSmaller | OUTSIDE | - |
| e21cd56f4b259d5d | OvertimeCalculator | 46 | calculate | SmallerOrEqualToSmaller | OUTSIDE | - |
| 19f0410a84db09f6 | OvertimeCalculator | 74 | minimumRates | IdenticalToNotIdentical | OUTSIDE | - |
| 89665bb6ba5392e2 | OvertimeCalculator | 74 | minimumRates | TernaryNegated | OUTSIDE | - |
| 2e6f9f8fea76c44d | OvertimeCalculator | 75 | minimumRates | IdenticalToNotIdentical | OUTSIDE | - |
| cf63120270d4c785 | CostSharingService | 49 | calculateDeduction | BooleanOrToBooleanAnd | CATCH | P-006 |
| 359f5a20ed62d118 | CostSharingService | 49 | calculateDeduction | DecrementInteger | NO-EFFECT | - |
| 51606ac37e7f1b8b | CostSharingService | 49 | calculateDeduction | DecrementInteger | OUTSIDE | - |
| 10140f09080e6752 | CostSharingService | 49 | calculateDeduction | IncrementInteger | CATCH | P-007 |
| fc3a79e48fe9872b | CostSharingService | 49 | calculateDeduction | IncrementInteger | CATCH | P-004 |
| 32b352e28c12843e | CostSharingService | 49 | calculateDeduction | SmallerOrEqualToSmaller | OUTSIDE | - |
| 740f912d6f1737a5 | CostSharingService | 49 | calculateDeduction | SmallerOrEqualToSmaller | NO-EFFECT | - |
| a2e08a793212ad68 | CostSharingService | 72 | applyDeduction | DecrementInteger | OUTSIDE | - |
| 55612f6be0403d1a | CostSharingService | 72 | applyDeduction | SmallerOrEqualToSmaller | OUTSIDE | - |
| 1f2966a5c24438ad | CostSharingService | 76 | applyDeduction | DecrementInteger | OUTSIDE | - |
| a0dd10e4152da99b | CostSharingService | 80 | applyDeduction | DecrementInteger | CATCH-NEEDS-FIELD | P-008 |
| 3c2b75c4aae9fb73 | CostSharingService | 80 | applyDeduction | IdenticalToNotIdentical | CATCH-NEEDS-FIELD | P-008 |
| 8ef0c8822ea7731a | CostSharingService | 80 | applyDeduction | IncrementInteger | CATCH-NEEDS-FIELD | P-008 |
| d1117bc49cfd6b90 | CostSharingService | 80 | applyDeduction | TernaryNegated | CATCH-NEEDS-FIELD | P-008 |
| 0cef220b0bf75e28 | CostSharingService | 83 | applyDeduction | DecrementInteger | CATCH-NEEDS-FIELD | P-008 |
| 3afe2640f59ca3d2 | CostSharingService | 83 | applyDeduction | IdenticalToNotIdentical | CATCH-NEEDS-FIELD | P-008 |
| 660fd4fa03e99803 | CostSharingService | 83 | applyDeduction | IncrementInteger | CATCH-NEEDS-FIELD | P-008 |
| a60eea6f7d37edec | CostSharingService | 83 | applyDeduction | TernaryNegated | CATCH-NEEDS-FIELD | P-008 |
| ffc5acfad91f50b4 | TaxCalculator | 115 | resolve | IfNegated | OUTSIDE | - |
| 9469914a09bb813d | TaxCalculator | 161 | rowsInForce | IdenticalToNotIdentical | OUTSIDE | - |
| bd47a9b6cbfa4367 | TaxCalculator | 163 | rowsInForce | IdenticalToNotIdentical | OUTSIDE | - |
| 306bcfdfcd058db0 | AllowanceService | 59 | resolve | SmallerToSmallerOrEqual | CATCH | P-012 |
| fab0518e4a15fd6e | AllowanceService | 60 | resolve | DecrementInteger | OUTSIDE | - |
| 2f7c9a61eb4a2097 | AllowanceService | 62 | resolve | DecrementInteger | CATCH-NEEDS-FIELD | P-009 |
| e85c4b0f652b7ae2 | AllowanceService | 62 | resolve | IncrementInteger | CATCH | P-005 |
| f9546209ff6ffbaf | AllowanceService | 62 | resolve | SmallerOrEqualToSmaller | CATCH-NEEDS-FIELD | P-009 |
| 2cb73916dff58100 | AllowanceService | 96 | amountFor | DecrementInteger | OUTSIDE | - |
| 28d27cfc41b3cfeb | AllowanceService | 96 | amountFor | IncrementInteger | OUTSIDE | - |
| cc274766b6fff80a | AllowanceService | 97 | amountFor | DecrementInteger | NO-EFFECT | - |
| 15890c25c4b3b788 | AllowanceService | 97 | amountFor | IncrementInteger | OUTSIDE | - |

## 7. Cross-check output

A throwaway check script, not kept in the repository, read the six payroll-parts tables of bucket A in `docs/audit/MUTATION-RUN-2026-11-30-survivors.md`, the recomputed mutants (from the id script of section 0.4) and section 6 above. Its output, 2026-12-01:

```
survivor list rows (bucket A, six classes): 85
triage rows: 85
duplicate ids in triage: []
in list, not in triage: []
in triage, not in list: []
line, method or mutator mismatches (list and recomputed mutant): []
per class: {"CATCH":14,"CATCH-NEEDS-FIELD":11,"NO-EFFECT":7,"OUTSIDE":53}
  PensionCalculator: {"CATCH-NEEDS-FIELD":1,"OUTSIDE":21} = 22
  Cents: {"CATCH":9,"NO-EFFECT":4,"OUTSIDE":8} = 21
  OvertimeCalculator: {"OUTSIDE":12} = 12
  CostSharingService: {"CATCH":3,"CATCH-NEEDS-FIELD":8,"NO-EFFECT":2,"OUTSIDE":5} = 18
  TaxCalculator: {"OUTSIDE":3} = 3
  AllowanceService: {"CATCH":2,"CATCH-NEEDS-FIELD":2,"NO-EFFECT":1,"OUTSIDE":4} = 9
total: 85
```

The id recomputation (section 0.4) matched all 85 survivor ids to exactly one generated mutant each; none was missing. The equivalence check of section 0.1, 2026-12-01:

```
Cents d40_lt1: 0 differing inputs
Cents d40_le0: 0 differing inputs
Cents d40_ltm1: 3509 differing inputs first: -60 x -3 / -1
Cents d49_lt1: 0 differing inputs
Cents d49_le0: 0 differing inputs
CostSharing g_le_m1: 0 differing inputs
CostSharing g_lt0: 0 differing inputs
Allowance 97 ?? -1: 0 differing inputs
```

(`d40_ltm1` is `4ee1d3f2d4573a61`, classed OUTSIDE; the other seven lines are the seven NO-EFFECT ids.)

**What was run for this triage**, all read-only and writing nothing into the repository: `git show 6228bb7b67:<path>` for the six files; the id script, which loads the mutation classes of Pest from a vendor folder to recompute ids (it runs no test and does not call `Mutation::create()`, which would write into that folder); the equivalence script and a few `php -r` arithmetic checks (float products of rates, the `CentsTest` random seed, the overflow boundaries); and the check script. No Pest or test run was made.

## 8. What was done with it

Five of the twelve scenarios were turned into golden cases on 2026-12-01. They were built as for the attendance cases of [BASELINE 25cf](BASELINE.md#25cf-sixteen-golden-cases-for-scenarios-the-mutation-run-showed-were-unpinned-2026-11-30): two authors who had never seen the engine or the oracle derived the expected value of every field of each scenario from `docs/payroll/PAYROLL-RULES.md` and the guide alone, apart from each other, and a field is asserted only where both gave the same value and neither marked it not settled. They agreed on every field of all five and marked none not settled. The engine and the oracle were not run for them, and no value was changed after either was run.

| Scenario | Case | File | Survivors it is aimed at |
|---|---|---|---|
| P-001, overtime at rates 1.61 and 2.01 | `GP-OT-008` | `cases/ot.php` | `Cents` 84: `d7c955a209a155fe`, `6dde03d4fa2e2638` |
| P-002, a percentage allowance of 12.50 percent | `GP-ALW-008` | `cases/alw.php` | `Cents` 79: `8e6b070d7fb51ed7`, `22711101ccf6ae95`, `d9cea19893abe5d0`, `0b1d1a55b2d867d7` |
| P-004, the last cent of cost sharing | `GP-CS-007` | `cases/cs.php` | `CostSharingService` 49: `fc3a79e48fe9872b` |
| P-005, a fixed allowance of one cent | `GP-ALW-009` | `cases/alw.php` | `AllowanceService` 62: `e85c4b0f652b7ae2` |
| P-007, cost sharing at 100 percent on a one-cent salary | `GP-CS-008` | `cases/cs.php` | `CostSharingService` 49: `10140f09080e6752` |

The scenario numbers in the first column are those of section 3, and each case carries a comment naming its scenario by that number. The two authors worked from the five scenarios under their own labels, P-1 to P-5, in this order: overtime (P-001), percentage allowance (P-002), last cent of cost sharing (P-004), one-cent allowance (P-005), cost sharing at 100 percent (P-007).

That is nine survivor ids of the fourteen classed CATCH, and the five cases are the whole of what was built. 

### Measured

The `payroll-parts` group was run again on this branch with the five cases in place ([run 46619395453](https://github.com/syntax-ict/Ethr.et/actions/runs/46619395453), accuracy suite, the same 361 mutants of the same unchanged classes) and its survivor ids compared with the first run ([run 46379625947](https://github.com/syntax-ict/Ethr.et/actions/runs/46379625947)).

- **All nine expected ids died.** Two more died that were not aimed at, both on `Cents` line 79 (`UnwrapStrPad`, `CoalesceRemoveLeft`), the decimal parsing GP-ALW-008 exercises.
- **Eleven ids survive now that the first run counted as caught:** `TaxCalculator` 104 (two string changes) and 115, `OvertimeCalculator` 46, 75 and 93, `CostSharingService` 72, `PensionCalculator` 93, 104 and 157, and `Cents` 49. Two of them, `OvertimeCalculator` 46 and `Cents` 49, are the ones observation 1 above found no accuracy input able to distinguish.
- **The printed score is unchanged at 61.50%** (139 survived, 222 caught in both runs): eleven kills gained, eleven lost.

**Why eleven were lost.** The classes are unchanged and every test change between the two runs adds tests, which can only kill more. The one change that can make a mutant survive that was caught before is a failure that is no longer random: in the first run the suite's own first pass failed in this job on `PayslipRestatedTest` (the empty-payslip flake), and between the runs that flake was fixed (#984). In the second run the first pass is clean (752 passed, none incomplete). The reading is that in the first run a flaky payslip failure was counted as catching mutants it had nothing to do with. This is inferred, not shown mutant by mutant, but no other change between the runs could do it.

**What it means for the first run's figures.** The 2026-11-30 scores overstate what the suite catches wherever a mutant's covering tests included `PayslipRestatedTest`. For this group the true first-run figure was about eleven kills lower: 211 of 361 caught by a failing test, 58.4%, not 61.5%. The other groups' first-run figures may carry the same error, and only a re-run tells how much.

Against the ordinary tests ([run 46605677638](https://github.com/syntax-ict/Ethr.et/actions/runs/46605677638)), 25 of the 53 OUTSIDE survivors are caught by no test at all: 9 in `PensionCalculator`, 6 in `Cents`, 4 in `CostSharingService`, 3 in `OvertimeCalculator`, 3 in `AllowanceService`. They need Unit tests that call the calculators directly.

**What was not built, and why.**

- **P-003 (a negative percentage allowance) and P-006 (a negative cost-sharing balance), five CATCH ids.** The register has to rule first: it does not say whether a negative allowance rule may exist at all (gap 1) or whether a negative balance is "nothing outstanding" (gap 2). Without a ruling an author can only guess a value, and a wrong value is worse than none. A second reason applies to both: the test helpers cannot spell some negative inputs (observation 2 of section 5), so a negative amount that is not a whole multiple of 100 cannot be written into a case.
- **P-011 and P-012 (the two overflow corners), two CATCH ids.** Each needs a figure no organisation has, 26 trillion cents of salary or 300 quadrillion cents of allowance, to put a product on the edge of 64 bits; and the register is silent on what payroll does with such a figure (gap 7). Pinning the guard would pin an arbitrary boundary.
- **P-008, P-009 and P-010 (11 CATCH-NEEDS-FIELD ids).** Each needs the harness to read a field it does not read today (whether an obligation is completed after approval and whether `completed_at` is stamped, whether a 0 allowance is listed on the payslip, the contributory amount), and P-010 has no rule that defines its value (gap 4). Adding those fields is a change to the harness, not a case, and is not part of this work.
- **The cost-sharing balance after approval.** One author gave `cost_sharing_outstanding_after_approval` for the last-cent and 100-percent scenarios, as information only. It exists only for a case that approves a run, which these two are not, and it is not asserted.
- **The 53 OUTSIDE and 7 NO-EFFECT survivors** are untouched, as in the triage.

**The assumption both authors made, which the register does not state.** An organisation's own overtime rate (1.61, 2.01) and an allowance's percent (12.50) are applied exactly as given, with no stored precision. The register states a stored precision for one configured rate only, the cost-sharing rate (PYR-CS-06, two decimals), and gives none for PYR-OT-02 or PYR-ALW-02 (gap 6). One author wrote down what a coarser precision would give (a rate held to one decimal: 72,727 and 90,909 for the two overtime kinds; a percent held as a whole number: 120,000 or 130,000 for the allowance). The engine agreed with the exact reading on both cases. That is agreement with the register's silence, taken at its face value, and a register that stated a precision could still change the figure. The gap stays open and the assumption is written into the `working` lines of `GP-OT-008` and `GP-ALW-008`.

**Result of the run.** All five cases agree with the engine and with the oracle on every field, the preview-equals-run check passes for each, and no finding was recorded: `findings.php` and `oracle-findings.php` are still empty. The payroll folder: 342 passed before, 357 passed after (623 assertions); the whole accuracy suite through `./scripts/gates.sh accuracy` passed with 817 tests and 38 skipped; the 15 new tests of the folder are the five cases run by `PayrollGoldenCasesTest`, `PayrollOracleCasesTest` and `PayrollPreviewEqualsRunTest`. The stated day-count fields not comparable against the engine went from 295 to 301 (`days_employed` x150, `days_in_period` x151), because three of the cases state them. A hand value of `GP-ALW-008` moved by one cent made the engine test and the oracle test fail on that field and no other, and the value was put back.
