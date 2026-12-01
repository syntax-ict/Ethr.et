# Leave rules: the register

Every rule the leave engine applies when it gives a person leave, counts the days a request charges, keeps a balance and hands days to payroll, in one place, each with an id. Golden cases for leave are typed from this file, and a person typing one should need nothing else. How attendance reads an approved leave day is in [ATTENDANCE-RULES.md](ATTENDANCE-RULES.md) section 8; the law as the team has read it is in [EMPLOYMENT-LAW-REGISTER.md](EMPLOYMENT-LAW-REGISTER.md). This file says what the answer must be.

**When a rule changes, change it here first**, then the code, then the golden case that cites its id. Other documents link to a rule id and do not restate its numbers.

**Leave accuracy is not certified.** Every statutory value in this file waits on counsel or HR in writing (section "Waiting for a decision"). A golden case that asserts one of them may be typed now, but it is reported as "rule undecided" until the item it depends on is signed.

## How to read a row

| State | Meaning |
|---|---|
| Decided | A document states it and the code was read to agree. The oracle implements it and a disagreement is a defect. |
| Implemented | The code does it and no document states it. The oracle copies it so that the tests can run, and the accuracy report counts these rules separately: agreement proves the behaviour is stable, not that it was chosen. |
| Undecided | Nobody has said what the answer should be, documents disagree with each other or with the code, or the law can be read more than one way. A statutory point not confirmed in writing by counsel or HR is Undecided even where the code picks a reading. The oracle does not guess: cases that depend on it are reported as "rule undecided", not as passes or failures. |

**A Decided row fixes the arithmetic, not the statutory values in it.** Where a Decided row's answer depends on a value or a reading that another row marks Undecided (the row names it as "value: LVR-..."), a case built on it is reported "rule undecided" until that row is ruled. Its worked example uses today's values.

**Refusals.** A rule that says a request is refused does not give its HTTP status; 06 gives the status and message of each refusal case. As read in the code: every date, balance, notice, overlap, gender, not-pending and payroll-period refusal is 422 with `application/problem+json`; refusing someone else's request, one's own approval or recall, and an approver not at the current step is 403 (`LeaveRequestController.php`, `api/app/Support/ApprovalRefusal.php`). A golden case may assert the status from this paragraph (Implemented).

A row marked **(legal)** waits on counsel or HR reading the law. The others wait on the owner, HR or the accountant choosing a behaviour.

Sources: **06** is [production testing/06-E2E-LEAVE-AND-APPROVALS.md](<production testing/06-E2E-LEAVE-AND-APPROVALS.md>), **07** is [production testing/07-E2E-PAYROLL.md](<production testing/07-E2E-PAYROLL.md>), **STAT** is [payroll/STATUTORY-PARAMETERS.md](payroll/STATUTORY-PARAMETERS.md), **LAW** is [EMPLOYMENT-LAW-REGISTER.md](EMPLOYMENT-LAW-REGISTER.md), **AZ** is [audit/AZ-REVIEW-2026-11-03.md](audit/AZ-REVIEW-2026-11-03.md), **SIGN** is [payroll/ACCOUNTANT-SIGN-OFF.md](payroll/ACCOUNTANT-SIGN-OFF.md), **AR** is [ATTENDANCE-RULES.md](ATTENDANCE-RULES.md). A path under `api/` is the code that was read. A line number is as read on 2026-11-28.

**What the law register holds for leave.** It has rows for Labour Proclamation 1156/2019 Arts. 81, 83, 84 (family events, unpaid days, summons) and Arts. 85, 86 (sick leave), all class 2: read from a re-typeset secondary copy, English column only. It has **no row** for Arts. 76 to 80 (annual leave, its seniority step, postponement), for Art. 88 (maternity) or for paternity leave. Every rule below that rests on one of those articles cites the code comment or the STAT row that names the article, says that the article text is not in the law register, and is Undecided (legal). STAT lists every `leave.*` row as `confirmed: no`, and SIGN row 12, which covers them, is not signed.

Dates are Gregorian unless a row says Ethiopian. Every example assumes no holiday is recorded in the span unless it names one, a Monday to Friday working week unless it names another, and a Gregorian leave year unless it names the Ethiopian.

**Holidays in the examples.** An organisation with the seeded public holidays has some inside the example spans. Those that touch an example, as `HolidayService` computes them (run on 2026-11-28): Genna on 7 January 2025, 2026 and 2027 (8 January in 2028), Timket on 19 January, Adwa on 2 March, Good Friday on 10 April 2026, Eid al-Fitr on 10 March 2027, Labour Day on 1 May, and Patriots Day on 5 May (in 2028 also Eid al-Adha, the same day, so one row). Each one recorded on a working day of a span lowers its count by one. A golden case typed from an example must list the holidays its organisation has in the span.

**The Ethiopian months**, as `api/app/Services/Calendar/EthiopianCalendar.php` gives them (run on 2026-11-28). Year 2018 begins Meskerem 11 Sep 2025, Tikimt 11 Oct, Hidar 10 Nov, Tahsas 10 Dec, Tir 9 Jan 2026, Yekatit 8 Feb, Megabit 10 Mar, Miazia 9 Apr, Ginbot 9 May, Sene 8 Jun, Hamle 8 Jul, Nehase 7 Aug, Pagume 6 to 10 Sep 2026. Year 2019 has the same dates a year later, with Pagume 6 to 11 Sep 2027 (six days), so year 2020 begins on 12 September 2027. The entitlement date of Ethiopian month m (LVR-ACC-01) is its day 30; for month 12 it is the last day of Pagume (`LeaveYear.php` lines 115 to 124).

## 1. The leave year

| Id | Rule | Source | State |
|---|---|---|---|
| LVR-YEAR-01 | Balances run on the organisation's leave year: Ethiopian (Meskerem 1 to the last day of Pagume) unless the organisation chose Gregorian (1 January to 31 December). A new organisation gets the Ethiopian year. Ethiopian year 2019 runs from 11 September 2026 to 11 September 2027 (Pagume has six days that year). | 06 ground rules, LB-009, LB-010; `api/app/Services/Leave/LeaveYear.php` lines 13 to 41 | Decided |
| LVR-YEAR-02 | A balance row's year is the leave year's own number: 2019 for the Ethiopian year that starts on 11 September 2026, 2026 for the Gregorian year 2026. | 06 LB-010; `LeaveYear.php` `yearOf()` | Decided |
| LVR-YEAR-03 | An organisation that had leave used, pending or carried before 2026-11-02 kept the Gregorian year. Once any balance of the organisation has leave used, pending or carried, the leave year cannot change; a balance with only its entitlement is rebuilt under the new year. | 06 LB-009, LB-011; `LeaveYear.php` `canChange()`, `forExisting()` | Decided |
| LVR-YEAR-04 | Accrual counts twelve months in a leave year. On the Ethiopian year month 1 is Meskerem, and Pagume (5 or 6 days) is part of month 12: it earns no thirteenth month. A hire on 7 September 2026 (Pagume of Ethiopian year 2018) is counted as hired in month 12 of 2018. | `LeaveYear.php` lines 23 to 24, `monthOf()`, `monthEnds()` | Implemented |
| LVR-YEAR-05 | A balance screen shows the leave year of the organisation's today unless a year is asked for. | `api/app/Http/Controllers/Api/V1/Leave/LeaveRequestController.php` `balance()`, `employeeBalance()` | Implemented |

## 2. Entitlement

| Id | Rule | Source | State |
|---|---|---|---|
| LVR-ENT-01 | A type's yearly entitlement is its own `default_days`, plus `seniority_extra_days` for every whole `seniority_every_years` of completed service on the date the entitlement is taken (LVR-ACC-01, LVR-ACC-08), when both step fields are above zero and the hire date is before that date: `default_days + intdiv(completed years, every) x extra`. With today's values (16, every 2, extra 1) and 4 completed years: 16 + 2 x 1 = 18. Value: LVR-ENT-02; which year earns the first step: LVR-ENT-03 (Decided 2026-12-01). | 06 ground rules, LB-002; `api/app/Services/Leave/LeaveBalanceService.php` lines 22 to 34 | Decided |
| LVR-ENT-02 | The statutory values: 16 working days of annual leave (`leave.annual.base_days`) and one more day for every 2 years (`leave.annual.seniority`), both citing Art. 77(1). The article text is not in the law register; STAT marks both rows unconfirmed; SIGN row 12 is not signed. | STAT; SIGN row 12; `api/database/migrations/2026_11_09_000005_add_leave_and_deduction_statutory_parameters.php` lines 94 to 97 | Undecided (legal) |
| LVR-ENT-03 | Which completed year earns the first extra day. The law is read as Art. 77(1) of Proclamation 1156/2019 in English says it: 16 working days for the first year of service, plus one working day for every additional two years. By completed years: 1: 16, 2: 16, 3: 17, 4: 17, 5: 18 (Reading B, `default + intdiv(max(0, y - 1), 2)`). The engine used to give the first extra day after 2 completed years (16, 17, 17, 18, 18, Reading A), which is more than the law. **The reading is stored per leave type**, in `leave_types.seniority_first_step_after_years`: the formula is `default_days + intdiv(max(0, y - offset), every) x extra`, offset 0 for Reading A and 1 for Reading B. Every type that existed on 2026-12-01 was set to 0 by its migration: it is the organisation's own, more generous policy, and every balance reads as it did the day before. The default annual type of a new organisation, and a type made on the leave type form, are set to 1. HR may move a type between the two readings on the leave type form; **the move applies from the next leave year**, and the year it is made keeps the reading it had (`seniority_first_step_changes_from_year`), so B for year y + 1 equals A for year y and nobody's figure falls from one year to the next. A move back before it has taken effect cancels it. Hired 2022-06-01, taken 2026-12-31 (4 completed years): 18 on a type at offset 0 (06 LB-002, for a type that existed on 2026-12-01), 17 at offset 1. Ruled by the owner through the development session on 2026-12-01, after an independent review; no counsel has signed. Worked in "Waiting for a decision", item 1. | `LeaveBalanceService.php` `yearlyEntitlement()`; `LeaveType.php` `seniorityFirstStepFor()`; migration `2026_12_02_000001`; cases GL-ENT-001 to 027 | Decided |
| LVR-ENT-04 | Completed years are whole years from the hire date to the date the entitlement is taken, cut down. The anniversary day itself completes the year. A hire on 29 February completes each year on 1 March in a common year. Hired 2024-06-01: 1 year on 2026-05-31, 2 on 2026-06-01. Hired 2024-02-29: 1 year on 2026-02-28, 2 on 2026-03-01, 4 on 2028-02-29. | `LeaveBalanceService.php` line 29 (`diffInYears`, cast to int); run against Carbon 3.15.1 on 2026-11-28 | Implemented |
| LVR-ENT-05 | The organisation's own leave type is what pays. The statutory parameter is copied into a new type when the organisation is set up, and checked as a floor on `default_days` when a type coded `annual`, `maternity` or `paternity` is saved. A later change of the parameter changes no existing type; a type already below the floor keeps paying its days until edited; a type with any other code, for example `annual_ls`, is not held. An annual type saved at 15 days before #682 still grants 15. | 06 LT-006; `api/app/Services/Onboarding/LeaveTypeCatalog.php` lines 176 to 180, 250 to 266; `api/app/Http/Requests/Leave/Concerns/ValidatesLeaveTypeIntegrity.php` lines 60 to 72 | Decided |
| LVR-ENT-06 | The law is a floor under the seniority step. For a type coded `annual` (the code whose floor on `default_days` LVR-ENT-05 holds), the type's own formula, with its reading offset (LVR-ENT-03), is never below `16 + intdiv(y - 1, 2)` for any y from 1 to 45 completed years. It is a validation only: the engine does not silently pay more, and a type below the floor keeps paying what it pays. The check runs when a type is **created** and when an update **changes** `default_days`, `seniority_every_years`, `seniority_extra_days` or `seniority_first_step_after_years`; **an update that changes none of them (a rename, a switch off) is saved**, so a type that was already below the law is never locked. The leave type resource carries `below_statutory_floor_from_year` (the first completed year below the law, or null) and the leave types page warns on it. A refusal says which year first falls below the law and by how much. It holds for the code `annual` only, because the seniority parameter belongs to annual and a 3-day paternity type would fall below `16 + intdiv(y - 1, 2)` at every year; the law's base and step are the statutory parameters in force (`leave.annual.base_days`, `leave.annual.seniority`), 16, 2 and 1 today. The check runs the formula for every y from 1 to 45; comparing field by field is wrong: default 16, every 4, extra 2 is below the law at 3 completed years (16 against 17) and above it at 4 (18), and default 20 with the step cleared is below the law from 11 years (20 against 21). Ruled by the owner through the development session on 2026-12-01, after an independent review; no counsel has signed. | STAT; `ValidatesLeaveTypeIntegrity.php`; `SeniorityFloor.php`; `LeaveSeniorityFloorTest.php` | Decided |
| LVR-ENT-07 | Who is entitled, and from when. Every employee accrues from the hire month, probation and the first year included; nothing waits. Whether annual leave is earned during probation, or only after a qualifying period, is not in the law register. Hired 2026-03-10 on probation: 5.3 days from 1 June (March to June, LVR-ACC-01). | `LeaveBalanceService.php` `monthsEmployed()`; no probation check in `api/app/Services/Leave` or `LeaveRequestController.php` | Undecided (legal) |
| LVR-ENT-08 | An employee with no hire date gets no seniority step, and monthly accrual counts them from month 1 of the year. This cannot occur in a stored employee: `employees.hire_date` is not nullable (`api/database/migrations/0001_01_01_000003_create_organization_tables.php` line 130), so no golden case can exercise it. | `LeaveBalanceService.php` lines 28, 47 | Implemented |
| LVR-ENT-09 | A type restricted to one gender (maternity: women; paternity: men) is not accrued, not offered and refused on request for anyone else, including a person with no gender recorded. | 06 LR-008; `api/app/Models/LeaveType.php` `isAvailableForGender()`; `LeaveBalanceService.php` line 126 | Decided |

## 3. Accrual

| Id | Rule | Source | State |
|---|---|---|---|
| LVR-ACC-01 | A type with monthly accrual is topped up to a target: `round(yearly entitlement x months employed this leave year / 12, 1)`. The months employed include the current month, so a month's share is credited in advance, by the 00:30 UTC run on the month's first day (an Ethiopian month's first day on that year). The code takes the yearly entitlement at the leave year's last day, counted to the termination date if that is earlier; that choice is LVR-ACC-07 (Decided 2026-12-01). 16 days, no step, employed all of Gregorian 2026: 1.3 from 1 January, 2.7 from 1 February, 16.0 from 1 December. A 20-day type has 1.7 on 1 January. | 06 LB-003, LB-010; `LeaveBalanceService.php` lines 117, 130 to 154; `api/tests/Feature/LeaveAccrualLogicTest.php` lines 14 to 36, 120 to 139 | Decided |
| LVR-ACC-11 | Rounding of the target is PHP `round()` to one decimal, half away from zero, on the exact quotient, and the rounded value is what is stored. 17 x 3 / 12 = 4.25 is stored as 4.3; 16 x 1 / 12 = 1.333 as 1.3. | `LeaveBalanceService.php` lines 135, 146 to 150; run on 2026-11-28 | Implemented |
| LVR-ACC-02 | Accrual runs every day at 00:30 UTC and recomputes the target, so a repeat changes nothing, even two runs at the same moment (the balance is raised to the target by one statement that changes nothing once the target is met), and a missed day is caught up. The target is rounded, not each month's share, so twelve months give exactly the entitlement: 20 days give 20.0, not 20.4 (1.7 x 12). | 06 LB-003; `api/routes/console.php` lines 108 to 115; `api/app/Jobs/AccrueLeaveBalancesJob.php`; `LeaveAccrualLogicTest.php` lines 38 to 60, 95 to 116; `IdempotencyRaceTest.php` "credits the month once when two accrual runs" | Decided |
| LVR-ACC-03 | Accrual never lowers a balance. When the target is below the entitled days already on the balance, nothing changes. | 06 LB-003; `LeaveBalanceService.php` lines 139 to 154 | Decided |
| LVR-ACC-04 | Months employed run from the hire month (or month 1 when hired in an earlier year) to the leaving month (or the current month), each counted whole however few days of it were worked. Hired 2026-03-31: from 1 June 4 months, 16 x 4 / 12 = 5.3. Hired 2026-01-01 and left 2026-02-20: on the Gregorian year 2 months, 2.7, and still 2.7 in September; on the Ethiopian year those dates fall in Tahsas, Tir and Yekatit of 2018, 3 months, 4.0. Whether a part month should earn a whole one is LVR-ACC-05. | `LeaveBalanceService.php` lines 42 to 69; `LeaveEntitlementLawTest.php` lines 70 to 97 | Implemented |
| LVR-ACC-05 | How a person who joins or leaves part-way through a year earns leave: a part month counted whole (the code), only complete months, or by days. The law register has no text on it; the test file's header says Art. 77 asks for leave "proportional to service", which is the team's reading, not a register row. Worked in "Waiting for a decision", item 8. | `LeaveEntitlementLawTest.php` lines 14 to 18 | Undecided (legal) |
| LVR-ACC-06 | A termination date recorded after accrual has run leaves the days already accrued (LVR-ACC-03). Accrued 8.0 by 1 June 2026, then a termination date of 2026-02-20 recorded: the target is 2.7 and the balance stays 8.0. An employee whose status says they left but who has no termination date keeps accruing. | `LeaveBalanceService.php` lines 57 to 66, 139 to 154 | Implemented |
| LVR-ACC-07 | A seniority step reached during a leave year counts for the whole of that leave year, with service counted to the earlier of the leave year's last day and the termination date. For a monthly-accrual type too (ruled 2026-12-01, a later ruling than the first reading, which took the entitlement at the end of the current leave month), the target uses the yearly entitlement at the leave year's last day, counted to the termination date if that is earlier, so a leaver earns no step after leaving: hired 2023-09-15, left 2026-06-30, offset 1: 16 x 6 / 12 = 8.0 from the June run and still 8.0 from the September run (not 17 x 6 / 12 = 8.5, half a day earned after leaving). Hired 2024-03-15, Gregorian 2026, a monthly type at offset 0: 17 x 2 / 12 = 2.8 from 1 February (it was 2.7), 17 x 3 / 12 = 4.3 from 1 March, 17.0 from 1 December. Accrual never lowers a balance, so nobody loses anything. Weighting each month by the rate in force (16.8) is not the rule. Ruled by the owner through the development session on 2026-12-01, after an independent review; no counsel has signed. Worked in "Waiting for a decision", item 7. | `LeaveBalanceService.php` `yearlyEntitlement()`, `monthlyTarget()`; cases GL-ACC-014, 015, 030 to 034 | Decided |
| LVR-ACC-08 | A type with annual or one-time accrual gets its whole yearly entitlement when the year's balance is first created, taken at **the leave year's last day, or the termination date if that is earlier** (it was the first day of the year until 2026-12-01), and never recomputed. A joiner is not prorated, and a step reached during the year counts for the whole year. A 30-day sick type gives a person hired 2026-06-01 the full 30 for 2026. An annual-accrual type with the step (every 2, extra 1, offset 0) gives a person hired 2024-03-15 17 for 2026 (2 completed years at 2026-12-31); at offset 1 it gives 16 for 2026 and 17 for 2027. Current-year rows that were written at the start-of-year value by the old rule were raised once by migration `2026_12_02_000002`, only where they still held that value and only upward; the others were left and are listed in the log for HR. Ruled by the owner through the development session on 2026-12-01, after an independent review; no counsel has signed. | `LeaveBalanceService.php` `getOrCreateBalance()`; `LeaveAccrualLogicTest.php`; cases GL-ACC-015, 031, 033 to 039 | Decided |
| LVR-ACC-09 | A one-time type (maternity, paternity, marriage, sabbatical and work injury in the catalogue) refills every leave year exactly as an annual type: `one_time` is read nowhere. AZ E-07 expects one entitlement per occurrence. Marriage leave of 3 days is 3 again every year. | `LeaveBalanceService.php` line 74; `api/app/Enums/AccrualType.php`; AZ E-07, U-E4 | Undecided |
| LVR-ACC-10 | An opening balance imported for a monthly-accrual type above that month's accrual target is split: entitled becomes the target, the part above it is kept as the person's own days (`leave_balances.imported_excess_days`), and accrual continues month by month. Remaining is unchanged by the split. 10.0 imported in March for a 16-day monthly type: entitled 4.0 (16 x 3 / 12) plus 6.0 kept, remaining 10.0; on 1 April the target 5.3 raises entitled to 5.3, the excess stays 6.0, remaining 11.3. The split applies to a type that is monthly and active and open to the person's gender, for the current leave year only; a figure at or below the target is written as given; a target of 0 (a person hired later in the year, or whose employment ended before the current leave year) keeps the whole figure as excess, so remaining equals the figure in the file. A manual adjustment above the target is not an import and still holds accrual still (LVR-ACC-03). The excess has a column of its own because the year-end carry assigns `carried_days`; no carry writer touches it. | 06 LB-005; `LeaveBalanceService::monthlyTarget()` and `importSplit()`; `BalanceImporter::writeLeave()`; AZ E-12, U-E8; item 22 | Decided |

## 4. Carry-over

| Id | Rule | Source | State |
|---|---|---|---|
| LVR-CARRY-01 | On each of the first seven days of the leave year, at 01:00 UTC, every active type with carry forward on carries each old-year balance with remaining above zero: carried = the smaller of remaining and `max_carry_days`, or all of remaining when no cap is set. It is assigned, not added, so a repeat changes nothing. 2025: entitled 20, used 8, cap 5: carried into 2026 is 5. The remaining that is carried includes the imported excess (LVR-ACC-10): the excess counts toward the cap like carried days, and it is never written by the carry itself. | 06 LB-004; `LeaveBalanceService.php` lines 161 to 213; `api/app/Jobs/CarryForwardLeaveBalancesJob.php`; `console.php` lines 117 to 131; `LeaveAccrualLogicTest.php` lines 162 to 190 | Decided |
| LVR-CARRY-02 | The setup wizard's annual type carries forward, capped at 16. A type the wizard creates otherwise carries nothing. | 06 LT-001; `LeaveTypeCatalog.php` lines 33 to 34, 230 to 231 | Decided |
| LVR-CARRY-03 | Carried days never expire. Remaining includes the old year's own carried days, so they are carried again, inside the cap, and with no cap they pile up. 2025: entitled 16, carried 16, used 0: remaining 32, carried into 2026 is 16 with the cap of 16 and 32 with none. AZ E-11 expects carried days to be used first and then to lapse. The imported excess (LVR-ACC-10) is part of remaining in the same way, so it is carried inside the cap too. | `api/app/Models/LeaveBalance.php` lines 63 to 70; AZ E-11, U-E7 | Undecided |
| LVR-CARRY-04 | How long postponed annual leave may be kept, and whether it may be postponed at all (Art. 79). The law register has no row for Art. 79; its only mention is AZ U-E7, which asks for it to be confirmed. Nothing in the code applies it. | AZ U-E7 | Undecided (legal) |
| LVR-CARRY-05 | Pending days on the last day of the year reduce what is carried. When a request charged to the year just ended is later rejected or cancelled, or approved leave of that year is recalled, at any date, the carry into the following year is recomputed, inside the same transaction as the decision, as the smaller of remaining and the cap, and is raised to it. The recompute runs on any such decision, whether or not the request was pending on the last day; it is harmless on others because it only raises. "Never lowered" is true of the recompute only: the first-week run still assigns the carry, and an import still replaces it. 2025: entitled 16, used 0, pending 5 on 31 December: carried 11. Rejected on 10 January: carried becomes 16 (capped). An approval moves pending to used and leaves the carry as it is. Only the year just ended is recomputed; an older year changes nothing. Ruled by the owner on 2026-11-30 (Reading B, item 21). | `LeaveBalanceService.php` `planCarryRaise()`, `raiseCarry()`, `carryForward()`; `LeaveDecisionService.php` `reject()`; `LeaveRequestController.php` `cancel()`; `LeaveRecallService.php` `recall()`; `LeaveBalance.php` `remainingDays()` | Decided |
| LVR-CARRY-06 | Carry is computed for every balance row of the old year, including a person who has left, as long as the employee row exists. | `LeaveBalanceService.php` lines 184 to 208 | Implemented |

## 5. Counting the days a request charges

| Id | Rule | Source | State |
|---|---|---|---|
| LVR-DAYS-01 | A request charges the days in its span that the person is scheduled to work (their rotation, else their shift's working days, else the organisation's working week, Monday to Friday unless set), minus active holidays of the whole organisation or of the person's branch. The schedule is resolved one day at a time, by the assignment that governs that day (AR-SHIFT-01, AR-SHIFT-02). A rotation is a cycle of `cycle_days` steps counted from its anchor date; a day's step is its distance from the anchor modulo the cycle, and a step with no shift, or an offset with no step, is a rest day, which is not charged (AR-SHIFT-03). Monday 2025-01-06 to Friday 2025-01-10 with a holiday on 8 January: 4 (with Genna on 7 January recorded too: 3). Monday 2025-01-06 to Saturday 2025-01-11 on a Monday to Saturday shift: 6; on Monday to Friday: 5. A 4-day rotation (work, work, rest, rest) anchored on Monday 2026-06-01, leave Monday 1 to Sunday 7 June: 1, 2, 5 and 6 June are charged, 4 days. That annual leave is counted in working days with holidays excluded is itself statutory: value LVR-ENT-02 (Undecided). | 06 ground rules, LR-020; `api/app/Services/Leave/LeaveDayCalculator.php`; `api/app/Services/Attendance/ShiftMatcher.php` `workingDays()`; `api/app/Services/Shift/ShiftRotationResolver.php` `offsetFor()`; `api/tests/Unit/LeaveDayCalculatorTest.php` | Decided |
| LVR-DAYS-02 | A type counted in calendar days (maternity in the catalogue) charges every day of the span, rest days and holidays included. 14 consecutive days charge 14. | 06 LR-021; `LeaveRequestController.php` lines 85 to 95 | Decided |
| LVR-DAYS-03 | There are no half days. Every charged day counts 1, so every request charges a whole number. Two readers are written to accept a fraction (`ExpectedDays.php` line 212, the comment at `PayrollEngine.php` line 1200); no request path creates one. AR-ABS-07 is the attendance side. | 06 ground rules; `LeaveDayCalculator.php` `calculateDays()`; AZ U-E3 | Decided |
| LVR-DAYS-04 | A span with no charged day is refused: a request for Saturday and Sunday only. | 06 LR-003; `LeaveRequestController.php` lines 97 to 104 | Decided |
| LVR-DAYS-05 | A request that crosses the leave year's end is charged wholly to the year it starts in, and every later move (approval, rejection, cancel, recall) uses that year's balance. AZ E-04 expects the days split between the two years. Worked in "Waiting for a decision", item 5. | 06 ground rules, LR-014; `LeaveRequestController.php` line 143; `api/app/Services/Leave/LeaveDecisionService.php` line 189; AZ E-04, U-E5 | Undecided |
| LVR-DAYS-06 | The days of a request are counted once, when it is filed, and stored. The balance, approval, rejection and cancel use the stored number; a holiday or shift changed later does not change it. Three readers count again from today's calendar instead: ending leave early (the kept days), payroll for a request that crosses a pay period's edge, and the sick-leave tiers. A Monday to Friday request stores 5; HR then adds a holiday on the Wednesday; cancelling gives back 5; ending it on Thursday keeps 3 (Monday, Tuesday, Thursday) and gives back 2. One exception, LVR-DAYS-10: a request that has not started is counted again when a run, and not HR, adds a holiday inside it. A holiday HR adds by hand never recounts anything; but the next-year copy of a hand-made recurring holiday is made by the monthly run (a `roll_forward` row), and that row does recount the requests in that next year. | `LeaveRequestController.php` line 195; `api/app/Services/Leave/LeaveRecallService.php` `daysUntil()`; `api/app/Services/Payroll/PayrollEngine.php` lines 1532 to 1538; `api/app/Services/Leave/SickLeaveTiers.php` `datesOf()` | Implemented |
| LVR-DAYS-07 | For attendance, a holiday or rest day inside a leave is a holiday or rest day, not a leave day; the other days of approved leave are on leave. | AR-ABS-01; `api/app/Services/Attendance/ExpectedDays.php` | Decided |
| LVR-DAYS-08 | A holiday lowers the days charged only where an active holiday row exists for that exact date (organisation-wide, or the person's branch). "Recurring" is not read when days are counted: it only tells the yearly roll-forward (LVR-DAYS-09) to copy the row. A holiday recorded as recurring on 7 January 2025, with no row for 7 January 2026, leaves Monday 5 to Friday 9 January 2026 at 5 days; with the 2026 row it is 4. This example assumes the organisation has no seeded statutory rows: 7 January is also Genna, whose 2026 row sign-up or the roll-forward creates, and that row alone makes it 4. | `LeaveDayCalculator.php` `chargedDates()` lines 52 to 85 | Implemented |
| LVR-DAYS-09 | When holiday rows for a year come into being. (1) At sign-up, unless the template opts out, the statutory holidays of the current calendar year and the next are created. (2) On the 1st of every month at 01:30 UTC, each organisation gets the rows of the next calendar year (the server's year plus one), never the current year: the statutory holidays computed for that year, movable feasts included, and a copy of each of its own holidays marked recurring that has a row in the year before, on the same month and day and branch. An own holiday on the Ethiopian calendar, or marked estimated, is not copied; one on 29 February is skipped in a common year. Nothing is created where a row already exists on that date (and branch), so a repeat changes nothing. (3) HR may create one year's statutory holidays by hand (auto-detect). A recurring holiday therefore reaches a year only through the year before it: an own holiday recorded for 2025 reaches 2027 only if its 2026 row exists when a run for 2027 copies it. | `api/routes/console.php` lines 133 to 141; `api/app/Jobs/RollForwardHolidaysJob.php`; `api/app/Services/Holiday/HolidayService.php` `rollForward()` lines 266 to 333, `autoDetect()` lines 198 to 235; `api/app/Services/Onboarding/OrganizationProvisioner.php` lines 585 to 604; `api/app/Http/Controllers/Api/V1/Holiday/HolidayController.php` `autoDetect()` | Implemented |
| LVR-DAYS-10 | What follows from LVR-DAYS-08 and LVR-DAYS-09 together with LVR-DAYS-06. (a) An own recurring holiday created during this year has no row in the next year until the next 1st-of-month run: created 25 November 2026 for 24 December, a one-day request for Friday 2027-12-24 filed on 28 November 2026 charges 1; filed after the 1 December 2026 run it charges nothing and is refused (LVR-DAYS-04). The request filed on 28 November is not left at 1: the 1 December run creates the row and recounts it to 0, which cancels it (see (e)). (b) A request two calendar years ahead finds no holiday rows at all until the 1 January run of the year before: filed 15 December 2026, Monday 1 to Friday 5 May 2028 charges 5; filed after the 1 January 2027 run, the 2028 rows hold Labour Day on Monday 1 May and Patriots Day (with Eid al-Adha) on Friday 5 May, so it charges 3. (c) Decided as built, ruled by the owner on 2026-11-30 (item 23, Reading B): when a run adds a year's holiday rows after a request in that year was counted, the request is counted again and the days are given back. Request (b) is counted at 5, and the 1 January 2027 run recounts it to 3: 2 days go back to the balance (`pending_days` for a pending request, `used_days` for an approved one), and payroll then deducts the stored 3. Forward-only by construction: a request is recounted only for a holiday made after it was last counted (`leave_requests.days_counted_at`, else its creation time), so a request filed after the rows existed is never touched, and a holiday row made before this release has no source and is never read. A request made before this release has its creation time for its marker, so a run row made after it, inside its span, does recount it. (d) What is recounted. Only a holiday a run made: `holidays.source` is `auto_detect` (HR's detect holidays, sign-up) or `roll_forward` (the monthly run); a holiday HR adds by hand, or that existed before this release, has a NULL source and recounts nothing (LVR-DAYS-06 stands for it). Only a pending or approved request of a type counted in working days, with a day in the year the run made rows for, that has not started. A request that has started, or has ended, is never changed: HR is told in the run's summary (as "already started" or "already taken") and decides by hand. (e) How. Each request in its own transaction, under a lock on the request. The days given back are one for each distinct date in its span that a new run row makes a holiday, for this person's organisation or branch, with no other active holiday on that date that was there when the request was counted, and on a day the person is scheduled to work today; the new count is the smaller of the stored count and the larger of the stored count less those dates and a fresh count, so a rest day, a second row for one date, or a second run never gives back twice. The days come off the balance of the year the request starts in and never below 0. A request in a payroll period that is already approved is skipped and reported; it is counted again when HR presses Detect holidays for that year again after the run is voided and reprocessed (and, for next year, by the monthly run). Detect holidays queues the recount every time it is pressed, whether or not it created rows, and a request already counted is not counted twice. A request with no day left is cancelled, with its approval closed, and it keeps the days it was charged, as an employee's cancel and a recall-cancel leave them, while the balance gets back what it was charged (never below 0). (f) Told. A `leave.changed` webhook is sent for each request recounted, as a recall sends it, with the reason `holiday_recount`. The employee gets one notice (in the app, and email as bulk mail under the leave changed preference); every user who holds `leave.adjustBalance` over the whole organisation gets one summary per run: the requests changed, the days given back, what was skipped and why, and what had already started, at most 50 lines. (g) A recall that reads the days before a recount commits and finds them changed under its lock refuses (422) rather than give the same days back twice. (h) A holiday HR has touched is HR's. A run row whose date, branch or active flag HR changes has its source cleared and recounts nothing. An estimated feast (a Hijri one, by moon sighting) is not made again by Detect holidays when the organisation already has a row of that name within ten days of the computed date (HR moves an estimated date by a day or two), so a moved feast does not come back beside the moved one; matching near the date, and not anywhere in the year, keeps a feast that falls twice in one year (about every 33 years) from being suppressed by a row for the other occurrence. Known limit: a late date is judged on the person's working days today, and the charged dates are not stored, so a shift or branch change between filing and the run can still give back a day that was charged: a Monday, Tuesday, Thursday, Friday and Saturday shift with Wednesday off, stored 4; the day off then moves to Thursday; a run adds a Wednesday holiday; the count becomes 3 where LVR-DAYS-06 gives 4. | LVR-DAYS-06, LVR-DAYS-08, LVR-DAYS-09; `api/app/Services/Leave/LeaveHolidayRecount.php`; `api/app/Jobs/RecountLeaveForHolidaysJob.php`; `api/app/Services/Holiday/HolidayService.php` | Decided |
| LVR-DAYS-11 | `leave_requests.days` is `decimal(5,1)`. No request path writes a fraction (LVR-DAYS-03), but a row written directly (an import, a seed, a database edit) can hold tenths of a day, and payroll deducts them: a wholly-inside unpaid request of 0.5 days deducts half a daily rate, carried in thousandths. | `api/database/migrations/0001_01_01_000005_create_leave_tables.php` line 60; `PayrollEngine.php` lines 1200 to 1203, 1532 to 1533; [payroll/PAYROLL-RULES.md](payroll/PAYROLL-RULES.md) PYR-LEAVE-01, PYR-LEAVE-03 | Implemented |

## 6. The balance

| Id | Rule | Source | State |
|---|---|---|---|
| LVR-BAL-01 | Remaining = entitled + carried + imported excess (LVR-ACC-10) minus used minus pending, rounded to one decimal. Entitled 16, carried 3, used 5, pending 2: remaining 12. Entitled 4, imported excess 6, used 1: remaining 9. | 06 ground rules; `LeaveBalance::remainingDays()`; `LeaveBalanceService::remainingOf()` | Decided |
| LVR-BAL-02 | Filing a request adds its days to pending at once. A 5-day request on remaining 12 leaves 7. | 06 LR-001; `LeaveRequestController.php` line 202 | Decided |
| LVR-BAL-03 | A request must fit the remaining days of its year's balance when the type is limited: a type of the kind `leave` that is paid or grants more than 0 days. Duty and excused types, and an unpaid type with 0 days, are not limited. Remaining 4.3: a 4-day request is accepted and a 5-day request refused. An unpaid type with 0 days accepts 5. | 06 LT-005, LR-006, LR-016; `LeaveType.php` `limitedByBalance()`; `LeaveRequestController.php` lines 164 to 171 | Decided |
| LVR-BAL-04 | Pending days are added even for a type that is not limited, so its remaining goes below zero. An unpaid type with 0 days and a pending 5-day request shows remaining minus 5. | `LeaveRequestController.php` line 202 | Implemented |
| LVR-BAL-05 | Approval moves the request's days from pending to used and does not check the balance again. | 06 LD-001, LR-022; `LeaveDecisionService.php` lines 107 to 112 | Decided |
| LVR-BAL-06 | Rejection, and the employee cancelling a pending request, take its days off pending. The employee cannot cancel an approved request. | 06 LD-002, LR-011, LR-012; `LeaveDecisionService.php` lines 153 to 157; `LeaveRequestController.php` lines 357 to 412 | Decided |
| LVR-BAL-07 | Requests of one person are taken one at a time, from the balance check to the pending days, so two filed together cannot both pass. Remaining 3 and two 3-day requests at once: one accepted, one refused. | 06 LR-022; `LeaveRequestController.php` lines 131 to 205 | Decided |
| LVR-BAL-08 | An Art. 85 sick type is not held to its yearly days (30 in the catalogue). Its card shows the days taken in the current twelve-month period (approved days only; a pending request is not counted), the days allowed and the tier of the next sick day, never a negative remaining. The API still returns `remaining_days` as LVR-BAL-01 computes it, which goes below zero after a long illness: entitled 30, used 41 gives minus 11. | 06 LR-018, LB-012; `api/app/Http/Resources/LeaveBalanceResource.php`; `SickLeaveTiers.php` `standing()` | Decided |
| LVR-BAL-09 | An opening-balance import replaces entitled, used, carried and the imported excess for its rows, and writes nothing while any row is invalid. For a monthly-accrual type in the current leave year the entitled figure is split at the month's target (LVR-ACC-10); importing again replaces the split, so a figure below the target clears an old excess. The import works the split out itself from the file and the day it is committed, and ignores any split figure the browser sends back. | 06 LB-005, LB-006; `BalanceImporter` | Decided |

## 7. Whether a request is accepted

| Id | Rule | Source | State |
|---|---|---|---|
| LVR-REQ-01 | An employee's request must start on or after today. HR filing on someone's behalf may date it in the past. | 06 LR-004, LR-017 | Decided |
| LVR-REQ-02 | Minimum notice is whole days from the organisation's today: with 7 days' notice and today 2026-12-01, the earliest start is 2026-12-08. HR filing on someone's behalf is not held to it. | 06 LR-009; `LeaveRequestController.php` lines 106 to 120 | Decided |
| LVR-REQ-03 | A type's maximum consecutive days is compared with the charged days of one request. Maximum 2, a request of 3 working days: refused. | 06 LR-010; `LeaveRequestController.php` lines 122 to 129 | Decided |
| LVR-REQ-04 | A request whose span overlaps a pending or approved request of the same person is refused. | 06 LR-007; `LeaveRequestController.php` lines 173 to 187 | Decided |
| LVR-REQ-05 | Neither the person on leave nor the person who filed it for them may approve it. | 06 LR-017, LD-003; `LeaveDecisionService.php` lines 44 to 54 | Decided |
| LVR-REQ-06 | Approving an unpaid or an Art. 85 sick request is refused while any of its days lies in an approved payroll period. Other paid leave is approved there. | 07 PAY-038, SICK-004; `LeaveDecisionService.php` lines 56 to 69 | Decided |

## 8. Recall and cancellation of approved leave

| Id | Rule | Source | State |
|---|---|---|---|
| LVR-RECALL-01 | HR may cancel approved leave: it becomes cancelled and its stored days come off used. An approved 5-day request cancelled: used down 5, remaining up 5. This section is the product's own rule for the balance, stated by 06; whether the law lets an employer recall a worker from annual leave, and what is then owed, is not in the law register (Waiting item 17). | 06 LD-010; `LeaveRecallService.php` lines 70 to 84 | Decided |
| LVR-RECALL-02 | HR may end approved leave early. The new last day must be on or after the first day and before the current last day, and must leave at least one charged day. The kept days are counted again up to the new last day (calendar days for a calendar type), and stored days minus kept days come off used. Monday to Friday ended on Wednesday: 3 kept, 2 given back. | 06 LD-011, LD-013; `LeaveRequestController.php` lines 451 to 460; `LeaveRecallService.php` `daysUntil()` | Decided |
| LVR-RECALL-03 | Nobody may recall their own leave, and a recall is refused when any day it gives back lies in an approved payroll period, whatever the type. | 06 LD-012, LD-014; `LeaveRequestController.php` lines 432 to 467 | Decided |
| LVR-RECALL-04 | The days go back to the balance of the year the request was charged to (LVR-DAYS-05). | 06 section 4; `LeaveRecallService.php` line 78 | Decided |
| LVR-RECALL-05 | Used days are never set below zero by a recall. | `LeaveRecallService.php` line 83 | Implemented |

## 9. Sick leave

| Id | Rule | Source | State |
|---|---|---|---|
| LVR-SICK-01 | A type marked `follows_art85` (every type with the code `sick`, the wizard's Sick Leave) follows the tiers below. Any other paid type is a plain yearly bucket. | 07 section 12; 06 section 3; `SickLeaveTiers.php` lines 18 to 36; `LeaveTypeCatalog.php` line 48 | Decided |
| LVR-SICK-02 | Sick days are the days the leave charges (LVR-DAYS-01), or every day for a type counted in calendar days. | 07 section 12; `SickLeaveTiers.php` `datesBetween()` | Decided |
| LVR-SICK-03 | The code counts a month of sick leave as `payroll.working_days_per_month` in force for the organisation: 22 unless the organisation set another number from 20 to 31. Whether a month in the law is this or a calendar month: value LVR-SICK-07 (Undecided). | 07 section 12; STAT; `LeaveRequestController.php` line 151; `SickLeaveTiers.php` line 148 | Decided |
| LVR-SICK-04 | A period starts on the first sick day (approved, and pending when a request is being filed) that is not already inside a period, and ends on that day plus `window_months` months minus 1 day, that last day inside. This row fixes the end-date arithmetic only. The code's window is fixed, not rolling: value LVR-SICK-05; the length: value LVR-SICK-07 (both Undecided). With today's 12 months and first day 2026-04-01: the period ends 2027-03-31, and a sick day on 2027-04-01 starts a new period at full pay. First day 2028-02-29: the period ends 2029-02-28 (run on 2026-11-28). | 06 section 3; `SickLeaveTiers.php` lines 77 to 87; `api/tests/Feature/Leave/SickLeaveArt85Test.php` lines 188 to 194 | Decided |
| LVR-SICK-05 | Whether the law's twelve months are that fixed window or any twelve months looking back from each sick day. LAW reads "six months in any twelve from the first day of sickness". Worked in "Waiting for a decision", item 3. | LAW Arts. 85, 86 | Undecided (legal) |
| LVR-SICK-06 | The tier of the n-th charged sick day of a period, with a month of M days: full pay up to `full_months` x M, half pay up to (`full_months` + `half_months`) x M, unpaid up to (`full_months` + `half_months` + `unpaid_months`) x M, beyond after that. Value: LVR-SICK-07 (Undecided). With today's 1, 2, 3 and M = 22: days 1 to 22 full, 23 to 66 half, 67 to 132 unpaid, 133 and later beyond. | 07 section 12; `SickLeaveTiers.php` `tierFor()`; `LeaveEntitlementCharacterisationTest.php` lines 59 to 77 | Decided |
| LVR-SICK-07 | The statutory values: 1 month full, 2 half, 3 unpaid (`leave.sick.tiers`), a window of 12 months (`leave.sick.window_months`), half pay as one half (`leave.sick.half_pay_ratio`), and a month read as 22 working days rather than a calendar month. LAW rates Arts. 85, 86 class 2; STAT marks all three rows unconfirmed. Worked in "Waiting for a decision", item 4. | LAW; STAT; SIGN row 12 | Undecided (legal) |
| LVR-SICK-08 | Each period takes the tiers and window in force on its own first day. | `SickLeaveTiers.php` lines 78 to 81 | Implemented |
| LVR-SICK-13 | The month length M is not read per sick period. Payroll reads it for the pay period being run, the request check at the request's start date, and the balance card at today. A change of `payroll.working_days_per_month` therefore re-tiers past sick days. 30 charged days with M = 22: days 23 to 30 at half pay; after the organisation sets 24, a later run reads days 25 to 30 at half pay. | `PayrollEngine.php` lines 1085, 1220; `LeaveRequestController.php` line 151; `SickLeaveTiers.php` line 148 | Implemented |
| LVR-SICK-14 | The tier parameters are locked platform rows: an organisation cannot set them, so a golden case can only use today's values (1, 2, 3, window 12, ratio one half), and every tier case waits on "Waiting for a decision", item 4. A case for another value would need a dated platform row written by a migration. | STAT (`leave.sick.*`, not overridable) | Implemented |
| LVR-SICK-09 | A request is refused when any of its days would be beyond (LVR-SICK-06) in its period, counting pending requests too. Value: LVR-SICK-07 (Undecided). With today's limit of 132, a first period with 110 approved charged days: a further 30-day request is refused (days 111 to 140); a 20-day request is accepted (days 111 to 130). | 06 LR-019; `LeaveRequestController.php` lines 150 to 163 | Decided |
| LVR-SICK-10 | A sick day beyond six months that was approved anyway is paid as unpaid. | `SickLeaveTiers.php` lines 45 to 46, 173 to 175 | Implemented |
| LVR-SICK-11 | Sick leave is given during probation, and nothing checks the next-day notice or a medical certificate. LAW says Art. 85 sick leave applies after probation only, and asks for notice and a certificate. | LAW Arts. 85, 86; AZ E-09 | Undecided (legal) |
| LVR-SICK-12 | Every kind of organisation gets the same tiers. LAW says federal civil servants follow 1353/2024 Art. 66, whose two languages disagree (Amharic: 4 months full, 2 half; English: 6 full, 2 half; neither unpaid). | LAW Arts. 85, 86 and 1353 Art. 66; STAT (types "all") | Undecided (legal) |

## 10. Maternity, paternity and the other types

| Id | Rule | Source | State |
|---|---|---|---|
| LVR-OTHER-01 | Maternity leave is for women only, counted in calendar days, and its type may not grant fewer days than `leave.maternity.days`. Value: LVR-OTHER-02 (Undecided), which also covers whether maternity is consecutive calendar days and who is entitled to it. With today's 120, a 14-day request leaves 106 while pending. | 06 LT-001, LT-006, LR-008, LR-021; `LeaveTypeCatalog.php` lines 51 to 63 | Decided |
| LVR-OTHER-02 | The maternity value: 120 days citing Art. 88, with a parameter note of 30 days before and 90 after confinement. The article text is not in the law register; STAT marks the row unconfirmed; nothing in the code applies a before and after split. A request of 120 days starting on the day of birth is accepted. | STAT; migration line 98 to 99 | Undecided (legal) |
| LVR-OTHER-03 | Paternity leave: men only, counted in working days, 3 days (`leave.paternity.days`). No article is cited anywhere; the parameter note says the citation is still to do. | 06 LT-001, LT-006; STAT; migration lines 100 to 101 | Undecided (legal) |
| LVR-OTHER-04 | Bereavement leave is 3 days a year (annual accrual) and marriage leave 3 days, refilled each year (LVR-ACC-09). LAW reads Arts. 81, 83, 84 as three working days paid for marriage or for the death of a listed relative, which reads as per event. Two deaths in one year: 3 days in all by the code, 6 by the per-event reading. | 06 LT-001; `LeaveTypeCatalog.php` lines 74 to 91; LAW Arts. 81, 83, 84 | Undecided (legal) |
| LVR-OTHER-05 | Unpaid leave: 0 days, not limited (LVR-BAL-03), and every approved day is deducted in payroll (LVR-PAY-02). LAW reads up to five unpaid days for exceptional events, twice a budget year (Arts. 81, 83, 84), and says unpaid leave granted at the worker's request is a suspension of the contract (Art. 17(2)). 12 unpaid days in one year are all accepted today. | 06 LR-016; `LeaveType.php` `limitedByBalance()`; LAW | Undecided (legal) |
| LVR-OTHER-06 | Study (10 days), sabbatical (180), work injury (30) and rest and recuperation (5) are employer defaults the organisation is expected to edit, not law. | 06 LT-001; `LeaveTypeCatalog.php` lines 17 to 20, 92 to 132 | Decided |
| LVR-OTHER-07 | Official duty and excused absence are paid, draw on no balance, and appear on no balance card. Their approved days are on leave for attendance. | 06 LT-005; `LeaveType.php` `isLeave()`, `limitedByBalance()` | Decided |
| LVR-ORG-01 | No leave value differs by kind of organisation: every `leave.*` row applies to all kinds (STAT). LAW says that is wrong for federal civil servants' sick leave (LVR-SICK-12), and has no civil-service annual leave row to compare. | STAT; LAW 1353 Art. 66 | Undecided (legal) |
| LVR-ORG-02 | A government profile provisions study leave as well; private and NGO profiles do not. The days of each type are the same for every profile. | `api/app/Services/Onboarding/PolicyProfileCatalog.php` lines 54, 70, 86 | Implemented |

## 11. What payroll reads from leave

| Id | Rule | Source | State |
|---|---|---|---|
| LVR-PAY-01 | Paid leave changes no pay. | `PayrollEngine.php` lines 1195 to 1197 | Implemented |
| LVR-PAY-02 | Unpaid leave: the approved days of a type that is not paid and not Art. 85 inside the pay period, times the daily rate (contract monthly basic divided by working days per month), taken from prorated basic and never more than it. Basic 8,800.00 over 22 days is 400.00 a day; 3 unpaid days deduct 1,200.00. | 07 section 12 (the daily rate); `PayrollEngine.php` lines 1195 to 1213, 1505 to 1542 | Decided |
| LVR-PAY-03 | Art. 85 sick leave: daily rate times (unpaid and beyond days, plus half-pay days times one minus the half-pay ratio), taken from basic after unpaid leave and before lateness, and never more than the basic left. The lower basic lowers pension too (07 section 12). The daily rate is `Cents::mulDiv(basic cents, 1, M)`, rounded once to the cent, half away from zero; days are carried in thousandths and the deduction is `Cents::mulDiv(daily rate, thousandths, 1000)`, rounded the same way. Value of the ratio and the tiers: LVR-SICK-07 (Undecided). With today's ratio of one half: basic 8,800.00, 5 half-pay days at 400.00: 1,000.00. Basic 5,000.00: daily rate 500000 / 22 = 22727.27, so 22727 cents; 5 half-pay days are 2500 thousandths, 22727 x 2500 / 1000 = 56817.5, so 56818 cents. | 07 section 12, SICK-002; `PayrollEngine.php` lines 1215 to 1239 | Decided |
| LVR-PAY-04 | An Art. 85 day is never counted as unpaid leave as well. | 07 section 12; `PayrollEngine.php` line 1523 | Decided |
| LVR-PAY-05 | Payroll reads no leave balance. A leaver's final pay holds nothing for unused leave and recovers nothing for leave taken beyond what was earned. | search of `api/app` for every reader of `LeaveBalance` and `remainingDays()`: none in `Services/Payroll` | Implemented |

## Waiting for a decision

These are the Undecided rows, in the order they matter to pay and to the law, (items 1, 7 and 15 were ruled on 2026-12-01 and are built; they stay listed with their ruling), and four questions for counsel that no row of the law register covers (items 17 to 20). Each can be handed to HR or counsel as it stands. Until an item is ruled on, a golden case that depends on it reports "rule undecided", and only when the readings give different answers for that input. Items marked **legal** need counsel or HR to read the law in writing. ETHR's proposed ruling for each item, with the reason and who signs, is in [ACCURACY-RULINGS-PROPOSED-2026-11-30.md](audit/ACCURACY-RULINGS-PROPOSED-2026-11-30.md). It is a set of proposals, not a ruling.

1. **Annual leave seniority step (LVR-ENT-03). RULED 2026-12-01 and built: Reading B is the law, stored per leave type; every type that existed keeps Reading A. Ruled by the owner through the development session after an independent review; no counsel has signed.**
   Question: after how many completed years does an employee first earn the extra day of Art. 77(1)?
   Reading A (the code, 06 LB-002): one extra day for every two completed years, so the first extra day comes after 2 completed years.
   Reading B (the code's own docblock, `LeaveBalanceService.php` lines 19 to 20): 16 days cover the first year, and one day is added for every two years after the first, so the first extra day comes after 3 completed years.
   The table below is the answer each reading gives; a golden case uses the table, not a formula.

   | Completed years | Reading A | Reading B |
   |---|---|---|
   | 1 | 16 | 16 |
   | 2 | 17 | 16 |
   | 3 | 17 | 17 |
   | 4 | 18 | 17 |
   | 5 | 18 | 18 |

   Example: hired 2022-06-01, entitlement taken on 2026-12-31 (4 completed years): 18 days by A, 17 by B. 06 LB-002 asserts 18.

2. **The statutory leave values (LVR-ENT-02, LVR-OTHER-02, LVR-OTHER-03). Legal. Counsel, then the accountant for SIGN row 12.**
   Question: are these the law's figures, from an official copy? Annual 16 working days (Art. 77(1)); maternity 120 calendar days, 30 before and 90 after confinement (Art. 88); paternity 3 days (no article cited). None has a law register row.
   Two further questions, also not in the law register: is annual leave counted in working days with public holidays excluded (LVR-DAYS-01), and is maternity leave consecutive calendar days, and for whom (LVR-OTHER-01)?
   Reading A: the figures and counting as listed. Reading B: whatever the official text says instead.
   Example: a maternity request of 120 days starting on the day of birth is accepted today; under a 30 before and 90 after rule only 90 days after birth would be leave. An annual request of Monday 2026-12-28 to Friday 2027-01-08 charges 10 days today (9 with Genna on 7 January recorded); counted in calendar days it would charge 12.

3. **Fixed or rolling sick-leave window (LVR-SICK-05). Legal. Counsel.**
   Question: is "six months in any twelve from the first day of sickness" counted in a fixed twelve-month period opened by the first sick day, or in the twelve months looking back from each sick day?
   Example: 22 charged sick days in April 2026 (1 to 30 April); 22 more between 1 and 30 March 2027. With the seeded holidays, Good Friday on 10 April 2026 and Adwa (2 March) and Eid al-Fitr (10 March) in 2027 make these 21 and 20, and the 6 to 30 April count below 18, so 38 in all and the April 2027 days are days 39 to 43, still half pay. Then 5 days from Monday 2027-04-05.
   Reading A (the code): the first period ran from 2026-04-01 to 2027-03-31. The April 2027 days open a new period: full pay.
   Reading B: the twelve months back from 2027-04-05 hold 19 April 2026 days (6 to 30 April) and 22 March days, 41 in all. The April 2027 days are days 42 to 46: half pay.

4. **What a month of sick leave is, and the tiers (LVR-SICK-07). Legal. Counsel and the accountant.**
   Question: is a month in Art. 85 22 working days (the code, `payroll.working_days_per_month`) or a calendar month? Are 1 month full, 2 half, 3 unpaid and a ratio of one half confirmed?
   Example: a person on a Monday to Saturday shift is sick for all of June 2026 (Monday 1 to Tuesday 30 June), which charges 26 days.
   Reading A (the code): days 1 to 22 full pay, days 23 to 26 half pay.
   Reading B: the whole calendar month at full pay; half pay starts on 1 July.

5. **Leave that crosses the leave year's end (LVR-DAYS-05). Owner and HR.**
   Question: which year's balance does a request crossing the year end draw on?
   Example: Gregorian year, Monday 2026-12-28 to Friday 2027-01-08: 10 charged days, 4 in 2026 and 6 in 2027 (9 and 5 if the organisation records Genna on 7 January).
   Reading A (the code): all 10 from 2026. Reading B (AZ E-04): 4 from 2026 and 6 from 2027. Reading C (AZ U-E5, interim): refused, filed as two requests.

6. **Carried days and Art. 79 (LVR-CARRY-03, LVR-CARRY-04). Legal for the limit. Counsel, then the owner and the accountant.**
   Question: may annual leave be postponed, for how long, and do carried days lapse?
   Example: 2025: entitled 16, carried 16 (from 2024), used 6, cap 16.
   Reading A (the code): remaining 26, carried into 2026 is 16, and the 2024 days can be among them for ever.
   Reading B (AZ U-E7): carried days are used first, so the 6 used days come from the 16 carried; 10 carried days lapse at the end of 2025 and only 2025's own 16 can be carried: 16 into 2026.
   Reading C: whatever limit Art. 79 sets, read from an official copy.

7. **A seniority step reached part-way through the year (LVR-ACC-07, LVR-ACC-08). RULED 2026-12-01 and built: a step reached during a leave year counts for the whole of that year, counted to the earlier of the leave year's last day and the termination date. Ruled by the owner through the development session after an independent review; no counsel has signed.**
   Question: from when does a step reached mid-year count?
   Example: hired 2024-03-15, Gregorian 2026, annual 16 with the step, monthly accrual.
   Reading A (monthly types, now built): 17 for the whole year, 17.0 at the year end, and 17 x 2 / 12 = 2.8 already on 1 February.
   Reading B: 16 for January and February, 17 from March: (2 x 16 + 10 x 17) / 12 = 16.8.
   Reading C (the code, annual-accrual types until 2026-12-01): 16 for all of 2026, 17 from 2027.
   Ruled: Reading A for both kinds of type (17 for the whole of 2026 at offset 0; 16 at offset 1).

8. **A joiner's or leaver's part month (LVR-ACC-04, LVR-ACC-05). Legal. Counsel or HR.**
   Question: how much leave does a person earn for a month they worked only part of?
   Example: hired 2026-03-31, entitlement 16, balance read on 1 June 2026 (June credited in advance, LVR-ACC-01).
   Reading A (the code): March counts whole: 4 months, 5.3. Reading B: only complete months: 3, 4.0. Reading C: by days, 92 of 365: 16 x 92 / 365 = 4.03, 4.0.

9. **Sick leave in probation, and its evidence (LVR-SICK-11). Legal. Counsel, then HR.**
   Question: does Art. 85 sick leave start only after probation, and what does a sick day during probation become?
   Example: hired 2026-05-04 on probation, sick Monday 1 to Friday 5 June 2026.
   Reading A (the code): 5 days of sick leave at full pay. Reading B (LAW): not Art. 85 leave; HR rules what it is (another paid type, unpaid, or absence).

10. **Civil servants' sick leave (LVR-SICK-12, LVR-ORG-01). Legal. Counsel.**
    Question: which tiers apply to a federal civil servant, and which language of 1353 Art. 66 prevails?
    Example: the 30th charged sick day of a period.
    Reading A (the code): half pay. Reading B (1353 Amharic): full pay, half pay from month 5. Reading C (1353 English): full pay, half pay from month 7.
    What the law register's 1353 rows hold, as it states them: Art. 66, six months in twelve from the first day of sickness (or twelve months in four years) in the Amharic, eight months in the English, neither with an unpaid tier, and a probationer has one month with pay (class 3); Arts. 66(5) and 67, tell the office as soon as possible, a certificate from a licensed medical institution for more than three consecutive days (Amharic), and uncertified sick days limited to six in a budget year (class 1 / 3); Arts. 68 and 69, seven days a year in total for mourning, a wedding and examinations, and paid leave for the time a summons takes (class 1). It holds no annual leave row for civil servants.

11. **Family events: per event or per year (LVR-OTHER-04, LVR-ACC-09). Legal. Counsel, then HR.**
    Question: are marriage and bereavement leave given per event, as LAW reads Arts. 81, 83, 84?
    Example: two deaths of listed relatives in 2026. Reading A (the code): 3 bereavement days in all. Reading B (LAW): 3 working days per event, 6 in all.

12. **The limit on unpaid days (LVR-OTHER-05). Legal. Counsel, then HR.**
    Question: is unpaid leave limited, as LAW reads Arts. 81, 83, 84 ("up to five days unpaid for exceptional events, twice a budget year")?
    Example: 12 unpaid days asked for in one budget year, in three requests of 4. Reading A (the code): all 12 accepted. Reading B (LAW): at most 5 per event and two events, so at most 10; the third request is refused or becomes something else.

13. **Unpaid leave as a suspension (LVR-OTHER-05). Legal. Counsel.**
    Question: LAW Art. 17(2) says unpaid leave granted at the worker's request suspends the contract. Is an approved unpaid request a suspension, and does it then stop the days counting toward anything else?
    Example: an approved 10-day unpaid request. Reading A (the code): 10 unpaid leave days, deducted from pay, nothing else changes. Reading B: a suspension of the contract for 10 days, recorded as such.

14. **Annual leave in probation and the first year (LVR-ENT-07). Legal. Counsel.**
    Question: is annual leave earned from the first day, including probation?
    Example: hired 2026-03-10 on probation. Reading A (the code): 5.3 days from 1 June, takeable at once. Reading B: earned but not takeable until probation ends. Reading C: nothing earned until a qualifying period passes.

15. **Clearing the seniority step (LVR-ENT-06). RULED 2026-12-01 and built: the law is a floor, checked for every y from 1 to 45 completed years on a type coded `annual`, on save only. Ruled by the owner through the development session after an independent review; no counsel has signed.**
    Question: may an organisation set the step below the law's, or clear it?
    Example: a ten-year employee. Reading A (the code): whatever the type says, 16 with the step cleared. Reading B (STAT, locked minimum): never below 21 (item 1 reading A) or 20 (item 1 reading B).

16. **One-time types (LVR-ACC-09). Owner and HR.**
    Question: is maternity, paternity, marriage, sabbatical or injury leave a yearly pool or one entitlement per occurrence?
    Example: a sabbatical of 180 days. Reading A (the code): 180 again every leave year. Reading B (AZ U-E4): 180 per occurrence, with its evidence.

17. **Recall from annual leave (LVR-RECALL-01 to LVR-RECALL-05). Legal. Counsel. Not in the law register.**
    Question: may an employer call a worker back from annual leave, and is anything owed when it does (the unused days kept, travel costs, pay)?
    Example: approved annual leave Monday to Friday, ended by HR on Wednesday. Reading A (the code): 3 days used, 2 back in the balance, nothing else. Reading B: the 2 days back and whatever the law adds.

18. **Payment for unused leave on leaving (LVR-PAY-05). Legal. Counsel, then the accountant. Not in the law register.**
    Question: must unused annual leave be paid out when employment ends, and how is a day valued?
    Example: a leaver with 6.0 days remaining and basic 8,800.00 on 22 days. Reading A (the code): nothing paid. Reading B: 6 x 400.00 = 2,400.00 on the final payslip, or another valuation the law sets.

19. **Sickness during annual leave. Legal. Counsel, then HR. Not in the law register.**
    Question: when a worker falls sick during approved annual leave, do the sick days stop the annual leave and count as sick leave?
    Example: annual leave Monday 1 to Friday 12 June 2026 (10 days), sick with a certificate on 8 to 10 June. Reading A (the code): 10 annual days used, no sick leave. Reading B: 7 annual days and 3 sick days.

20. **Public holidays inside annual leave. Legal. Counsel. Not in the law register.**
    Question: is a public holiday that falls inside annual leave not charged, as the code does (LVR-DAYS-01)?
    Example: annual leave Monday 2027-03-01 to Friday 2027-03-05 with Adwa on 2 March recorded. Reading A (the code): 4 days charged. Reading B: 5 days charged.

21. **Pending days at the year end (LVR-CARRY-05). Owner.** Ruled 2026-11-30 by the owner: Reading B.
    Question: should a request decided after the first week of the new year still move the carry?
    Example: pending 5 on 31 December, rejected on 10 January. Reading A (the code before the ruling): carried stays 11. Reading B (ruled): carried becomes 16 (capped).
    Built with two decisions of the lead, for the owner to see: the recompute only ever raises the carry (the first-week run still assigns it and an import still replaces it); and a recall of approved leave of the year just ended recomputes the carry as a rejection does.

22. **Imported opening balances (LVR-ACC-10). Owner.** Ruled 2026-11-30 by the owner: Reading B. Built, in this order of what exists:
    - The split: `LeaveBalanceService::monthlyTarget()` and `importSplit()`, written by `BalanceImporter::writeLeave()`; the excess is kept in its own column, `leave_balances.imported_excess_days`, which no carry writer touches, so the year-end carry (which assigns carried days) cannot overwrite it.
    - Remaining includes the excess everywhere a balance is decided on (`remainingDays()`, `remainingOf()`), so the year-end carry and the late-decision raise carry it.
    - The import screen: the preview shows "Entitled now" and "Kept above the target" for a split row, and warns, without refusing, when a figure looks like a whole year's entitlement; the help says that for a monthly type `entitled_days` is the balance on the import date, not the year's entitlement.
    - The web leave card: its total is entitled plus carried plus the excess, and carried and the excess are shown together as carried days. The executive dashboard counts the excess in what was available.
    - Known gap, for a later change: the leave report (`ReportEngine`) still shows entitled minus used, which was already wrong for carried days and is now wrong for the excess too.
    Example: 10.0 imported in March for a 16-day monthly type. Reading A (the code before the ruling): nothing accrues until 1 August. Reading B (ruled, AZ U-E8): the import above the target is split, entitled 4.0 from 1 March (16 x 3 / 12) plus 6.0 kept, remaining 10.0; on 1 April the target 5.3 raises entitled to 5.3 and remaining is 11.3.
    The owner's decisions of 2026-11-30:
    1. The person sees the excess as carried days; the API keeps it as a separate figure (`imported_excess_days`) for HR.
    2. An import for a person whose target is 0, hired later in the year or with employment ended before the current leave year, keeps the whole figure as excess; remaining equals the figure in the file, so it is harmless.
    3. An import for a year other than the current leave year is written as given, with no split.
    4. Balances imported before this release are left as they are.
    5. The excess counts toward the carry cap at the year end, like carried days.
    6. The excess counts as use for a list undo and for a leave-year switch.
    7. The import date sets the excess: the same figure imported earlier in the year keeps more days, because the target is lower.
    8. A manual adjustment above the target still holds accrual still (LVR-ACC-03).

23. **A request counted before its year's holiday rows existed (LVR-DAYS-10). Owner. Product question, not legal.**
    Question: when a holiday row appears after a request was counted, should the request be recounted, or should a request in a year with no holiday rows yet be refused?
    Example: filed 15 December 2026, annual leave Monday 1 to Friday 5 May 2028.
    Reading A (the code before the ruling): 5 days charged and kept at 5 after the 2028 rows (Labour Day on 1 May, Patriots Day and Eid al-Adha on 5 May) are created on 1 January 2027. Reading B (ruled): recounted to 3 when the rows appear, and 2 days given back. Reading C: refused when filed, because 2028 has no holiday rows yet.
    Ruled 2026-11-30 by the owner: Reading B. Built, in the row LVR-DAYS-10 (c) to (g). The lead's choices of 2026-11-30 and 2026-12-01, one sentence each. It is forward-only, because production had 3 open requests on 2026-12-01 and none overlapped a holiday, so there was nothing to backfill. A holiday added by hand recounts nothing, so LVR-DAYS-06 stands for it. A request that has started or has ended is never changed and HR is told. A recount to 0 days cancels the request, which keeps the days it was charged, and gives those days back to the balance. The notices are queued and sent as bulk mail, one to the employee and one summary per run to HR, and a `leave.changed` webhook is sent. Detect holidays queues the recount every time, so a request skipped earlier is counted again. A holiday HR moves, re-assigns or re-activates becomes HR's own and recounts nothing.

One row for each item: the reading chosen (A, B, C or another, written out), the official copy of the law that was read (title, number, article, where the copy came from), the signer's role and the date. Items 2 and 4 need the accountant's row as well as counsel's.

| Item | Reading chosen | Official copy read | Role | Date | Signature |
|---|---|---|---|---|---|
| 1 | | | | | |
| 2 | | | | | |
| 2 (accountant) | | | | | |
| 3 | | | | | |
| 4 | | | | | |
| 4 (accountant) | | | | | |
| 5 | | | | | |
| 6 | | | | | |
| 7 | | | | | |
| 8 | | | | | |
| 9 | | | | | |
| 10 | | | | | |
| 11 | | | | | |
| 12 | | | | | |
| 13 | | | | | |
| 14 | | | | | |
| 15 | | | | | |
| 16 | | | | | |
| 17 | | | | | |
| 18 | | | | | |
| 19 | | | | | |
| 20 | | | | | |
| 21 | B: a request decided after day 7 still moves the carry, which is raised and never lowered | not a legal item | Owner | 2026-11-30 | accepted in the development session of 2026-11-30 |
| 22 | B: an import above the month's target is split, the target as entitled and the excess as carried days, and accrual continues | not a legal item | Owner | 2026-11-30 | accepted in the development session of 2026-11-30 |
| 23 | | | | | |

Leave accuracy is not certified until every item marked legal above is signed.

## Where other documents say something else

Found on 2026-11-28 while this register was written. Where the register marks a row Decided, it is right and the other text is to be corrected. Where it marks the row Undecided, neither is right yet.

The 06 LR-002 and LB-010 rows below were confirmed against the engine by cases GL-DAYS-015, GL-DAYS-016, GL-YEAR-003 and GL-ACC-021: LR-002 counts 2 on a Monday to Friday week and 3 only on a Monday to Saturday shift; the Ethiopian year 2019 ends on 11 September 2027.

| Document | What it says | The rule |
|---|---|---|
| 06 LR-002 | Friday to the next Tuesday, with Monday a public holiday, counts 3 days | LVR-DAYS-01 gives 2 on a Monday to Friday week (Friday and Tuesday). 3 is right only if Saturday is a working day for that person |
| 06 LB-002 | Hired 4 years and 2 months ago: 18 | LVR-ENT-03. 18 is right for a type that existed on 2026-12-01 (offset 0); a type made after it, on the law's reading (offset 1), gives 17 |
| 06 LB-010 | The Ethiopian year 2019 runs from 11 September 2026 to 10 September 2027 | LVR-YEAR-01. It ends on 11 September 2027: Pagume has six days that year (`EthiopianCalendar.php` line 36, `isLeapYear()`) |
| `LeaveBalanceService.php` docblock | "Sixteen days in the first year, one more for every additional two years" | LVR-ENT-03. Settled 2026-12-01: the docblock is the law's reading (offset 1); the engine now reads the offset from each leave type |
| [audit/BLUEPRINT-ASSESSMENT-2026-10-20.md](audit/BLUEPRINT-ASSESSMENT-2026-10-20.md) LV2, B10 | No seniority step | Stale: built 2026-10-20 (LVR-ENT-01) |
| LAW Arts. 85, 86 | Sick leave after probation only, with next-day notice and a certificate | LVR-SICK-11. The code applies none of the three |
| LAW Arts. 81, 83, 84 | Three days paid per family event; at most five unpaid days, twice a budget year | LVR-OTHER-04, LVR-OTHER-05. The code gives yearly buckets and unlimited unpaid days |
| STAT `leave.annual.seniority` | A locked minimum | LVR-ENT-06. Held from 2026-12-01: a type coded `annual` cannot be saved below `16 + intdiv(y - 1, 2)` for any y from 1 to 45 |
| 06 ground rules ("There is no half-day leave") | No half days | Agrees with LVR-DAYS-03, but `ExpectedDays.php` line 212 and the unpaid step's comment in `PayrollEngine.php` are written for fractional days |
| `api/tests/Feature/LeaveEntitlementLawTest.php` header | Art. 77 asks for leave proportional to service for a joiner or leaver | LVR-ACC-05. That is not a row of the law register |
| SIGN row 12 | `PolicyProfileCatalog` cites the repealed 1064/2017 | Not a counting rule. Its public profile adds study leave only (LVR-ORG-02) |

## What this register does not cover

- **Payment for unused leave on leaving, and recovery of leave taken beyond what was earned.** No code does either (LVR-PAY-05). The payout question is "Waiting for a decision", item 18.
- Annual leave for civil servants under 1353/2024: the law register has no annual leave row for it, and the code applies the same types and values as for private employers (LVR-ORG-01).
- Attachments and medical certificates (`requires_attachment` is never enforced, AZ E-09), who may read a leave reason (AZ E-13), approval chains and their reminders (06 section 5), delegation, notifications and webhooks, leave reports, and the team calendar.
- How attendance rates a record made on a day of approved leave: AR-ABS-08.
