# Payroll — accountant sign-off pack

**Status: prepared for review, not yet signed.** ETHR's payroll follows the rules below in code
and is tested against the worked examples to the cent, but no accountant has yet checked it
against real payslips. That review is plan owner action O2. This document is what the
reviewer reads, checks and signs.

What ETHR does **not** claim: that the rules below are the law in force. The tax schedule
was taken from secondary sources, and a confirmation letter to the Ministry of Revenues is
drafted but not sent (`docs/external/ERCA_INCOME_TAX_QUERY.md`). The reviewer's signature is
what turns "implemented as understood" into "checked".

Every rule below has an id in the payroll rule register, [`PAYROLL-RULES.md`](PAYROLL-RULES.md), which states it in cents and says whether it is Decided, Implemented or Undecided. Waiting for a ruling: PYR-PEN-11, PYR-PEN-14, PYR-BANK-04 to PYR-BANK-06, PYR-PAG-07, PYR-NET-02, PYR-LATE-06, PYR-ROUND-04, PYR-PAG-05, PYR-ROUND-05. Ruled by the owner through the development session on 2026-12-01 (no accountant has signed): PYR-PAG-06 and PYR-ALW-07, below. Implemented and waiting for this sign-off: PYR-RATE-01, PYR-RATE-03, PYR-LEAVE-02, PYR-SICK-01, PYR-SICK-02, PYR-LATE-02, PYR-LATE-03, PYR-OT-01, PYR-PAG-01 to PYR-PAG-04, PYR-SAL-03, PYR-TAX-01, PYR-TAX-02, PYR-TAX-04, PYR-PEN-04, PYR-PEN-06, PYR-PEN-08 to PYR-PEN-10, PYR-PEN-13.

## 1. The rules as implemented

**Monthly employment income tax — Proclamation 1395/2025, from 7 July 2025**
(platform `tax_brackets` rows, written by `api/database/seeders/TaxBracketSeeder.php` and migration `2026_08_29_000001`):

| Taxable income (ETB / month) | Rate | Quick deduction (ETB) |
|---|---|---|
| 0 – 2,000 | 0% | 0 |
| 2,000.01 – 4,000 | 15% | 300 |
| 4,000.01 – 7,000 | 20% | 500 |
| 7,000.01 – 10,000 | 25% | 850 |
| 10,000.01 – 14,000 | 30% | 1,350 |
| over 14,000 | 35% | 2,050 |

Tax = taxable × rate − quick deduction, rounded to the cent. A period before 7 July 2025 is
taxed on the Proclamation 979/2016 ladder (`TaxBracketSeeder::PROCLAMATION_979_2016`), so re-running an old
period reproduces what was withheld then. A tenant can store its own effective-dated ladder
(Payroll → Tax brackets); it takes precedence. *(Since 2026-11-09 a new organisation ladder is refused with a 422; one stored earlier is still honoured for its dates and flagged on the readiness checklist.)*

**Pension** (`PensionCalculator`): employee 7% and employer 11% of **basic salary after
proration and unpaid leave**. Allowances and overtime are not pensionable.

**Order of operations for one employee** (`PayrollEngine`; every step is stored in the
entry's `calculation_log` and shown on the run page, calculator icon on each row):

1. Pagume: `full_month` (the 5–6 days paid as part of the month) or `daily_rate`. (Corrected
   2026-12-01: the code and 07 section 1.4 apply Pagume first; this list had proration first. PYR-PAG-05.)
   Under `full_month` a period whose every day is Pagume is refused, and HR includes Pagume in the
   Nehase or Meskerem period (PYR-PAG-06). Under `daily_rate` a fixed allowance follows the same
   Pagume rule as the basic (step 5, PYR-ALW-07). Both ruled by the owner through the development
   session on 2026-12-01; no accountant has signed.
2. Basic salary, prorated for a mid-period hire or termination, from the figure step 1 gave.
3. Unpaid leave: monthly basic × unpaid days ÷ 22 working days, one rounding, deducted from basic.
   The 22 is `payroll.working_days_per_month`: the platform default, an ETHR convention not yet
   confirmed (checklist rows 7, 9, 10), which an organisation overrides on Payroll rules → Payroll
   schedule. Overtime and sick-leave pay read the same figure. (Ruled 2026-12-01: each deduction is
   rounded once from the monthly basic, not from a rounded daily rate. PYR-ROUND-04.)
   - Step 3a, sick leave under Art. 85: monthly basic × withheld days ÷ 22, one rounding, deducted
     from the basic left (the order lacked this step; PYR-SICK-02).
   - Step 3b, lateness, where the organisation switched deductions on: decided minutes × monthly
     basic ÷ (22 × 8 × 60), rounded once, half up; limited to the room one third of the monthly basic
     leaves after loans and cost sharing, and never more than the basic left; deducted from basic
     before overtime, allowances, tax and pension (the order lacked this step; PYR-LATE-02 to
     PYR-LATE-06, PYR-ROUND-05).
4. Overtime: hourly rate = the contract's monthly basic ÷ 22 ÷ 8, before proration, unpaid leave and lateness, times the rate for the kind of hour (minimums
   1.5 normal, 1.75 night, 2.0 rest day, 2.5 public holiday — a tenant may set higher).
5. Allowances: fixed amounts, prorated for a mid-period hire or termination as basic is (under `daily_rate`, in a period that holds Pagume days, a fixed amount first follows the Pagume rule: its Pagume days at monthly amount × 12 ÷ 365 each, PYR-ALW-07), or a percentage of basic; each marked taxable or not.
6. Gross = basic + overtime + allowances.
7. Taxable income = gross − non-taxable allowances. Income tax on that.
8. Pension on basic (the basic left after steps 3, 3a and 3b).
9. Loan repayments and cost sharing, taken only as far as net stays at 0 or more: tax and employee
   pension are never reduced, cost sharing is taken next and loans last, and what is not taken stays
   on the balance (ruled 2026-12-01, PYR-NET-02).
10. Net = gross − income tax − employee pension − loans − cost sharing, never below 0.

## 2. Worked examples

October 2026, no proration, no Pagume day in the period. These are the figures
`api/tests/Feature/Payroll/PayrollGoldenPayslipsTest.php` asserts the engine produces —
written by hand, not obtained from the engine.

| | Basic | Allowances | Gross | Taxable | Income tax | Pension 7% | Net | Employer 11% |
|---|---|---|---|---|---|---|---|---|
| G1 | 1,800.00 | — | 1,800.00 | 1,800.00 | 0.00 | 126.00 | 1,674.00 | 198.00 |
| G2 | 3,500.00 | — | 3,500.00 | 3,500.00 | 225.00 | 245.00 | 3,030.00 | 385.00 |
| G3 | 6,000.00 | — | 6,000.00 | 6,000.00 | 700.00 | 420.00 | 4,880.00 | 660.00 |
| G4 | 9,000.00 | — | 9,000.00 | 9,000.00 | 1,400.00 | 630.00 | 6,970.00 | 990.00 |
| G5 | 12,000.00 | — | 12,000.00 | 12,000.00 | 2,250.00 | 840.00 | 8,910.00 | 1,320.00 |
| G6 | 25,000.00 | — | 25,000.00 | 25,000.00 | 6,700.00 | 1,750.00 | 16,550.00 | 2,750.00 |
| G7 | 8,000.00¹ | 1,400.00² | 9,400.00 | 8,800.00 | 1,350.00 | 560.00 | 7,490.00 | 880.00 |

¹ Contract basic 8,800; two days of unpaid leave at 8,800 ÷ 22 = 400 a day.
² Transport 600 (not taxable) + position allowance 10% of 8,000 = 800 (taxable).

Each tax figure, by the cumulative method: G4 = 15% × 2,000 + 20% × 3,000 + 25% × 2,000 =
300 + 600 + 500 = 1,400. G6 = 300 + 600 + 750 + 1,200 + 35% × 11,000 = 6,700.

## 3. Evidence for a real run

For a processed run, the run page offers:

- **Payroll register** (CSV): per employee basic, overtime, allowances, gross, taxable,
  income tax, both pension shares, loan, cost sharing, net — and a totals row. Its totals
  equal the run's totals and the accounting journal's lines (tested).
- **Calculation**, per employee: the stored steps, from basic to net.
- **Journal** (accounting export): salary expense, employer pension expense, tax payable,
  pension payables, net salary payable.

## 4. Checklist to sign

| # | Check | Reviewer | Date | Result |
|---|---|---|---|---|
| 1 | The tax ladder in §1 is the schedule in force for the period reviewed | | | |
| 2 | Pension rates and base (basic salary only) are correct for this organisation's sector | | | |
| 3 | The worked examples in §2 are correct | | | |
| 4 | For one real run, three payslips recomputed by hand match ETHR to the cent | | | |
| 5 | The register's totals agree with the journal and with the bank file's total | | | |
| 6 | Allowance tax treatment matches the organisation's policy and the exemption limits | | | |
| 7 | Overtime rates, the 22-day month and the 8-hour day suit this organisation | | | |
| 8 | Pagume treatment (`full_month` or `daily_rate`) is the one the organisation uses. Under `full_month` a period that is Pagume alone is refused (PYR-PAG-06); under `daily_rate` a fixed allowance follows the Pagume rule, transport 600.00 over a 5-day Pagume paying 98.63 (PYR-ALW-07). Both are the owner's rulings of 2026-12-01 and want the accountant's confirmation | | | |
| 9 | Sick-leave pay (Labour Proclamation 1156/2019 Art. 85, PR #637): the pay tiers and their daily rate, monthly basic ÷ `payroll.working_days_per_month`. The divisor is the platform default (22) unless the organisation set its own; if it changes, this row's figures change with it | | | |
| 10 | Every parameter marked `confirmed = no` in [`STATUTORY-PARAMETERS.md`](STATUTORY-PARAMETERS.md) §Parameters (the month length, one row per organisation type, overtime daily/weekly caps and which types they limit, fiscal-year start months, Pagume default, public-enterprise pension scheme) is accepted or corrected | | | |

| 11 | Organisation-type coverage (2026-11-09, research P9): whether 1268/2022 Art. 3(4) excludes a **sole proprietor**'s own staff or only the owner; the scheme for **international organisations and diplomatic missions**, which today fall back to the private scheme; and the schemes for **cooperatives** and **religious organisations**. Each new type is paid as its parent until this row decides otherwise | | | |
| 12 | Leave and deduction rows added 2026-11-09, all `confirmed = no`: annual 16 days for the first year and +1 for every additional two years (Art. 77(1); the law's reading is the first extra day after 3 completed years, and a leave type made before 2026-12-01 keeps its own, more generous reading, LVR-ENT-03), maternity 120 calendar days (Art. 88), paternity 3 days (article to cite), Art. 85 sick-pay tiers, window and half-pay ratio, the Art. 59 one-third cap; civil-service leave under 1353/2024 (`PolicyProfileCatalog` still cites the repealed 1064/2017); regional civil-service law and fiscal year | | | |
| 13 | Pension coverage by contract type (`pension.applies_to`, research P11): casual and consultancy contracts are covered today, as before the row existed; confirm or correct | | | |
| 14 | One salary per run (2026-11-20): the salary in force on the period's last day pays the whole period, and a change that lands mid-period is flagged on the payslip (`salary_changed_in_period`), not split by days. Confirm, or rule that a mid-period change is paid by days. Arrears and recoveries for a change back-dated into a month already paid are not calculated yet; the rule for taxing arrears is needed first | | | |

Rows 1–14 are the whole review. A corrected platform value is entered as a new dated row, never an
edit (`STATUTORY-PARAMETERS.md` → *Changing a value*), carrying the same overridable flag so
organisations keep their own choice; the golden payslips in §2 that use it are recomputed.

Signed: ____________________ (name, qualification) Date: ____________

## 5. Not covered yet

- Statutory remittance schedules (monthly employment tax declaration, pension contribution
  schedule) — plan Wave 2 #8.
- Bank-specific transfer formats — need each bank's file specification (owner action O10).
- Government salary scales — civil-service payroll rules are set by the civil service
  commission and are not loaded (see the organisation template review notes).
