# Deliberate pay changes

Every change to the payroll engine that is meant to move a figure on a
payslip is recorded here, with who it affects and the owner decision behind
it. A change to pay that is not in this register is a regression.

How it is kept honest: `api/tests/Feature/Payroll/PayrollCharacterisationTest.php`
pins what the engine paid before the payroll upgrade (2026-10-27) in the
cases the upgrade touches, C1 to C6. Those figures were obtained by running
the engine, so they record behaviour, not correctness. Each case names the
upgrade allowed to change it. When that upgrade lands, the case is flipped in
the same commit and the change is entered below.

The golden payslips G1 to G7 in `PayrollGoldenPayslipsTest` are written out
by hand from the law and do not move at all.

| Date | Change | Calculation log | Who is affected | Owner decision | Case |
|---|---|---|---|---|---|
| 2026-10-27 | Every amount is an exact fraction of cents, rounded once, half away from zero (`App\Support\Cents`), instead of a float passed to `round()` | 1.4 | Nobody measured: G1 to G7 and C1 to C6 are unchanged to the cent. A float could land a hair either side of a half, so a rare payslip may move by one cent | Payroll upgrade plan, upgrade 1 | none |
| 2026-11-03 | Overtime is paid at the contract's hourly rate: monthly basic over `payroll.working_days_per_month` × `payroll.hours_per_day`, before proration, unpaid leave and lateness. It was taken from the basic after those, so an hour of overtime was worth less in a short month | 1.6 | Anyone with overtime who joined or left during the period, took unpaid leave, or had lateness deducted: their overtime rises by the share those took off basic. Everyone else is unchanged | Payroll upgrade plan, upgrade 5 (decision 3) | C1, C2 moved; golden G8 added |
| 2026-11-04 | A fixed allowance is paid for the days of the period the person was employed, as basic is: a hire on the 25th of a 31-day month gets 7/31 of it. It was paid in full. Percentage allowances already followed prorated basic; unpaid leave reduces neither | 1.5 (no new field: each allowance line's `amount_cents` is the prorated amount) | Anyone who joined or left during a period while a fixed allowance applied: that allowance falls to their share of the period. Everyone else is unchanged | Owner decision 2026-11-04 (A-Z review D-F3) | none moved; new test in `PayrollAllowanceTest` |
| 2026-11-04 | Unpaid leave that runs past the period edge counts the person's own scheduled working days (rotation, then shift, then the organisation's week) instead of the organisation's week | unchanged | People whose schedule differs from the organisation's week, with unpaid leave crossing the period start or end: a Saturday shift is now deducted for Saturdays, a four-day shift no longer for its rest day. Leave inside the period was already deducted by the request's own day count, which now uses the same rule when filed | A-Z review E-06, decided 2026-11-04 | none: G1 to G8 and C1 to C6 have no such leave |
| 2026-11-06 | Sick leave follows Labour Proclamation Art. 85: within twelve months of the first day of sickness, the first month is paid in full, the next two at half the daily rate and the last three not at all; a request past six months is refused. A month is `payroll.working_days_per_month` of the person's working days, so a month of sick leave costs exactly a month's basic. It was one paid bucket of 30 days | 1.7 (new step `sick_leave`) | Anyone with more than a month of sick leave within twelve months: their pay falls by half the daily rate per half-pay day and the full rate per unpaid day. Sick leave of a month or less is unchanged, as is everyone else | A-Z review E-08, decided 2026-11-04; the counting rules (working days, the period anchored on the first sick day) want the accountant's confirmation | none: G1 to G8 and C1 to C6 have no sick leave; `SickLeaveArt85Test` added |
| 2026-12-01 | Unpaid leave, sick leave and lateness are each rounded once, half up, from the monthly basic: `Cents::mulDiv(basic, thousandths, working days × 1000)` and `Cents::mulDiv(minutes, basic, working days × hours per day × 60)`. They took the rounded daily rate and rounded again, so a deduction could be a cent or more off (up to half a cent a day) | 1.12 (`deduction_rounding` = `once_from_monthly`; `daily_rate_cents` stays as a display figure) | Anyone with unpaid leave, half-pay or unpaid sick days or deducted lateness whose monthly basic does not divide exactly by the working days: their deduction moves by up to a cent for each day, and basic, tax, pension and net follow. At basic 10,000.00 and 22 working days: 3 days of unpaid leave 136,365 to 136,364, 3 half-pay sick days 68,183 to 68,182, 240 minutes 22,728 to 22,727. Released runs are frozen (`payroll_entries_amounts_frozen`); a reprocess uses today's rules (PYR-RUN-04) | Ruled by the owner through the development session on 2026-12-01 after an independent review (PYR-ROUND-04, ROUND-05); no accountant has signed | GP-LEAVE-005, GP-LEAVE-006, GP-SICK-005, GP-LATE-007, GP-LATE-011; SickLeaveArt85Test, PayrollUnpaidLeaveTest |
| 2026-12-01 | The one-third lateness ceiling is a third of the monthly basic in force for the period, not of the basic left after proration and leave, and lateness is never more than the basic left. The old base made a joiner's or leaver's ceiling small, and nothing stopped a ceiling above the basic left, which would have made basic and pension negative | 1.12 (`ceiling_base` = `monthly_basic`, `limited_to_basic_left`; `third_of_basic_cents` keeps its name and now holds a third of the monthly basic) | Organisations that switched lateness deductions on, for people who joined or left in the period or took leave, and for anyone with a loan or cost sharing close to the old ceiling: the ceiling rises, so more of the decided lateness is deducted. A late joiner can no longer go below 0. The register example: lateness 2,359 to 5,495 cents | Ruled by the owner through the development session on 2026-12-01 after an independent review (PYR-LATE-06); no accountant has signed | GP-LATE-007, GP-LATE-012 |
| 2026-12-01 | Net pay is never below zero. Tax and employee pension are never reduced; cost sharing, then loans, are taken only as far as net stays at 0 or more, loans are cut first and the newest first, and what is not taken stays on the balance (no catch-up, the loan runs longer). The payslip and the pre-approval checks say what was not taken. The one-third limit is not applied to loans or cost sharing (Art. 59(2) of Proclamation 1156/2019, written consent). The engine had no floor and wrote a negative net and a negative bank amount | 1.12 (per loan `due_cents`, `not_taken_cents`; `loan_deductions` and `cost_sharing` carry `not_taken_cents` and `not_taken_reason` = `net_pay_floor`; `net_calculation` carries the total) | Anyone whose loan instalment and cost sharing together were more than gross less tax and pension, including a person hired after the period with a loan (PYR-PRO-04): their loan or cost sharing deduction falls to what net can give, their balance falls less, and their net is 0 instead of negative. The register example: net −36,000 to 0 cents, loan 300,000 to 264,000. Production read-only SQL for how many payslips this touches is the lead's, before deploy | Ruled by the owner through the development session on 2026-12-01 after an independent review (PYR-NET-02); no accountant has signed | GP-LOAN-005, GP-FLOOR-001 to GP-FLOOR-004; NetPayFloorTest; PayrollCharacterisationTest C5 |
| 2026-12-02 | A period whose every day is Pagume is refused under `full_month`: the preview and the process request answer 422 (`pagume-only-period`) and no run is created, and a strategy changed between reserving a run and computing it fails the run with the same message. HR includes Pagume in the Nehase or Meskerem period. It paid a whole month's basic for the 5 or 6 days. A run computed earlier for such a period is not approved either (it can be voided). A run next to a Pagume that no live run covers carries the `pagume_gap` warning | 1.13 (no new field for this part) | Anyone paid in such a period under `full_month`, once a year; nobody under `daily_rate`, which still allows it. Basic 6,000.00 for 2026-09-06 to 2026-09-10: 6,000.00 before, a refusal after. Owner decision: ruled through the development session on 2026-12-01, no accountant has signed (PYR-PAG-06) | GP-PAG-003 (a period that holds Pagume and 30 other days is not refused), `PagumePeriodTest` |
| 2026-12-02 | Under `daily_rate`, in any period that holds Pagume days, a fixed allowance follows the Pagume rule first: its Pagume days at monthly amount x 12 / 365 each and its other days at amount x days / period days, then the proration for days employed. It was paid as for a month, as if no Pagume were in the period | 1.13 (the `allowances` step gains `pagume_days` and `fixed_follow_pagume`) | Anyone with a fixed allowance in a `daily_rate` period that holds Pagume days, a Gregorian September included. Transport 600.00, 2026-09-06 to 2026-09-10: 600.00 before, 98.63 after; a Gregorian September, 2026-09-01 to 2026-09-30: 600.00 before, 598.63 after. Owner decision: ruled through the development session on 2026-12-01, no accountant has signed (PYR-ALW-07) | GP-PAG-008, GP-PAG-010 to GP-PAG-014 |
| 2026-12-02 | Sick leave under Art. 85 is withheld over the month of its own sick period, not the working days of the month: M = max(working days per month, ceil(13 x S / 12)), S the days the person is scheduled in the 28 days from the period's first day (28 for a type counted in calendar days), for a period whose first day is on or after 2027-01-01; the month is stored per period. With the organisation's setting on, sick days in probation are withheld in full over the working days, and are not Art. 85 days | 1.14 (`sick_leave.month_days`, `groups`, `deduction_rule` = `basic_over_period_month`, `probation_days`; `month_days` on `unpaid_leave` and `lateness`) | From 2027-01-01 only people who work more than five days a week, or on a type counted in calendar days: a six-day worker's half-pay month deducts half the basic, 500,000 of 1,000,000, where over 22 it deducted 590,909. Nobody else moves: a period that began before 2027-01-01 keeps 22 and the setting for probation is off. Approved payslips do not change | Owner rulings L4 and L9, ruled by the owner through the development session on 2026-12-01; no counsel or accountant has signed | GP-SICK-006 to GP-SICK-009 |
| 2026-12-02 | From the work date in `attendance.day_reading` (2027-01-01), records of one work date that overlap pay overtime once: the carrier (the longest record with a shift, then the earliest check-in, then the lowest id) is rated with the group's first check-in and last check-out, and the others pay nothing and name it. A record that overlaps an earlier work date's is read from that record's check-out and listed in `overlapping_records_clipped`. Before that date the longest record pays, as before. The reading depends on the work date alone, so a period that straddles the date reads each side its own way | 1.15 (`overlapping_records_clipped` on the `overtime` step; `statutory_rules` carries `attendance.day_reading`) | From 2027-01-01 only, people with two overlapping records on a day. A live record 08:30 to 17:30 and an entry 17:00 to 20:00 on S1: 0 overtime before, 150 normal minutes after. Nobody else moves; approved payslips do not change | AR-OT-14, AR-MIN-08, AR-MIN-09, ruled by the owner through the development session on 2026-12-01, amended 2026-12-02; no accountant has signed | `DayReadingOvertimeTest`, `DayMinutesTest` |
| 2026-12-02 | For a work date on or after 2027-01-01, approved lateness is deducted up to the day's missed minutes as read when payroll is computed: min(the day's approved decisions, the day's missed minutes). A day whose decisions come to more is listed in the lateness step (`capped_days`) and in reconciliation (`lateness_above_day`); an approval takes a lock per person and work date. Before the date the sum of the decisions is deducted, as before | 1.15 (`lateness.capped_days`; `statutory_rules.attendance.day_reading` logged as its rows) | From 2027-01-01 only, people with a decision on a day that a later entry or correction has since filled: 121 decided on a day that now misses 0 deducts 0. Approved payslips do not change | R2b, ruled by the owner through the development session on 2026-12-02; no accountant has signed | `DayReviewFixesTest` |

## Also in calculation log 1.14 (2026-12-02)

- The `sick_leave` step carries `month_days` and `daily_rate_cents` of the earliest sick period on the payslip (the working days when no period has a half-pay or unpaid day: nothing is deducted then), `deduction_rule` = `basic_over_period_month`, `probation_days` and `groups`: one entry for each sick period with half-pay or unpaid days (`first_day`, `month_days`, `scheduled_days_28`, `floor`, `rule`, `half_pay_days`, `unpaid_days`, `probation_days` 0, `thousandths`), and one for the days of requests tagged `probation_sick` (`rule` `probation` over the working days, or `probation_calendar` over 31 for a type counted in calendar days).
- The `unpaid_leave` and `lateness` steps carry `month_days`, the working days they divide by: two divisors on one payslip (PYR-RATE-01).
- `daily_rate_cents` of the sick step is a display figure and may differ from the unpaid-leave one (1,000,000 / 26 = 38,462 against 45,455).
- An approval compares each sick period's first day and month with the entry's `groups`, as well as the days: a period whose first day moved after processing is refused at approval. An entry calculated before 1.14 has no groups and is compared on its days alone.
- Replay (`counterfactual()`) of a stored entry works out the sick step from the periods as they are stored, so an entry whose periods have not changed shows no difference; the fixed-allowance rule of 1.13 and the sick month of 1.14 apply together under `daily_rate` (a Pagume period for a person with half-pay days in a period of 26: basic 997,717, sick deduction 250,000, allowance 59,863, gross 807,580, `SickLeaveMonthTest`).

## Also in calculation log 1.13 (2026-12-02)

- The `allowances` step carries `pagume_days` (the Pagume days of the period) and
  `fixed_follow_pagume` (whether a fixed allowance followed the Pagume rule). The
  items are unchanged. An entry calculated before 1.13 has neither field and paid a
  fixed allowance without the Pagume step; its stored payslip is not changed.
- The pay-difference replay (`counterfactual()`) uses the fixed-allowance rule of the
  entry's own log version, on both sides: an entry calculated before 1.13, or with no
  readable version, is replayed without the Pagume step, so what it reports as paid
  equals the stored payslip and the difference isolates the input that changed; an
  entry at 1.13 or later is replayed with it. A preview, a run and a reprocess always
  use it. No production count is a precondition of this deploy: the first (entries
  paid by a fixed allowance in a Pagume period) is not needed because of this, and
  the second (runs that are Pagume-only under `full_month` and not approved) is not
  needed because approval of such a run is refused. Neither count was run.
- `PreApprovalChecks::pagumeGap()` adds `pagume_gap` to the run register; it blocks
  nothing and changes no pay.

## Also in calculation log 1.12 (2026-12-01)

- The run register's lateness ceiling banner reads `third_of_basic_cents`, so
  from 1.12 it measures against a third of the MONTHLY basic (PYR-LATE-06). It
  flags fewer late joiners and leavers than before: a ceiling that was small
  because the basic was prorated is no longer small.
- The pay-difference replay (`counterfactual()`) keeps the lateness ceiling on the
  loan amount DUE (taken plus `not_taken_cents`), as the original run did. The
  deduction line and the floor keep the amount taken; no balance moves in a pay
  difference.
- A loan with no start date is cut in the order of the day it was recorded, then
  its id. (`employee_loans.start_date` is NOT NULL today, so no stored loan is in
  that case.)
- The attendance-inputs check treats a lateness deduction held at the basic left
  (`limited_to_basic_left`) like one held at the cap: more decided minutes after
  processing do not refuse approval.

- The top of the log carries `deduction_rounding` = `once_from_monthly`; an entry
  calculated before 1.12 has none and rounded the daily rate first.
- The `lateness` step carries `ceiling_base` (`monthly_basic`) and
  `limited_to_basic_left`. `third_of_basic_cents` is now a third of the monthly
  basic. A run register that reads it for its ceiling banner reads the new base.
- `loan_deductions` carries `not_taken_cents` and `not_taken_reason`; each line
  carries `due_cents` and `not_taken_cents`, and its `deduction_cents` is what
  was taken, which approval repays and a void restores. `cost_sharing` carries
  `due_cents`, `not_taken_cents` and `not_taken_reason`; `cost_sharing_cents` is
  what was taken. `net_calculation` carries `not_taken_cents`.
- `daily_rate_cents` stays in the `unpaid_leave` and `sick_leave` steps. No
  deduction reads it. The frontend's calculation-log dialog prints the
  deduction and the number of days, never the rate, so no screen shows a
  product of the two.

## Also in calculation log 1.4

- `rounding: integer_half_up` at the top of the log.
- The income-tax step's `rule` carries `brackets`, the whole ladder applied.
  Retro pay (upgrade 12) re-taxes a past month from its own log, and a
  tenant's ladder could be deleted until upgrade 4 kept its history.

## Also in calculation log 1.5 (2026-10-27)

- `statutory_rules`: every statutory parameter applied, the organisation type it was
  resolved for, and for each its value, source (`platform`, `platform_type`, `tenant`,
  `tenant_setting`), legal reference, whether confirmed, and the row it came from.
- No figure moved: the parameters were seeded with the values the constants held, and
  G1 to G7 and C1 to C6 are unchanged.

## Also in calculation log 1.8 (2026-11-09)

- `statutory_rules` gains `sector`, and every rule gains `layer` (`baseline`,
  `parent_type`, `organization_type`, `sector`, `tenant`), `enforcement`
  (`locked`, `default`, `advisory`), `floor_direction` and `version` (the
  published batch of the law it came from). `source` keeps its values, with
  `platform_sector` added and `tenant_setting` retired: a value an
  organisation set in its settings is now its own row, `tenant`.
- No figure moved: the leave, sick-pay, deduction-cap and pension-coverage
  rows hold the constants the code held, and G1 to G8 and C1 to C6 are
  unchanged.

## Also in calculation log 1.7 (2026-11-06)

- A `sick_leave` step after `unpaid_leave`: `half_pay_days`, `unpaid_days`, `daily_rate_cents`, `deduction_cents`
  and `basic_after_sick_leave_cents`. Art. 85 leave types are left out of `unpaid_leave`, so no day is deducted
  twice whatever the type's paid flag.

## Also in calculation log 1.6 (2026-11-03)

- The overtime step carries `hourly_rate_base_cents`, the monthly basic its hourly rate was
  taken from, so a payslip's overtime can be re-derived from its own log.
