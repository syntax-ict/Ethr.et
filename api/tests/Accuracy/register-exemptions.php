<?php

declare(strict_types=1);

/*
 * Decided rules that no case file cites, and why. DATA ONLY: rule id => reason.
 * RegisterConsistencyTest fails on a Decided rule that has neither a case nor an
 * entry here, and on an entry whose rule is not Decided, is not in its register,
 * or is now cited by a case (delete it then).
 * Two kinds of reason appear: a known gap (a case should be written and has not
 * been; 12-ATTENDANCE-ACCURACY.md section 8 lists these), and a rule a figure
 * cannot express, with the place that does cover it.
 */

return [
    // Attendance: known gaps, listed in 12 section 8 as having no golden case yet.
    'AR-CLOCK-03' => 'Pinned in TypeScript only: the reading of a time (08:40 is 2:40, 17:35 is 11:35) exists only in src/src/lib/calendar/ethiopian-time.ts and is tested by src/src/test/ethiopian-clock-roundtrip.test.ts. No golden case cites it; 12 section 8 lists it as having none.',
    'AR-CLOCK-05' => 'Known gap: docs/production testing/12-ATTENDANCE-ACCURACY.md section 8 lists this rule as having no golden case yet.',
    'AR-SHIFT-01' => 'Known gap: docs/production testing/12-ATTENDANCE-ACCURACY.md section 8 lists this rule as having no golden case yet.',
    'AR-SHIFT-02' => 'Known gap: docs/production testing/12-ATTENDANCE-ACCURACY.md section 8 lists this rule as having no golden case yet.',
    'AR-SHIFT-03' => 'Known gap: docs/production testing/12-ATTENDANCE-ACCURACY.md section 8 lists this rule as having no golden case yet.',
    'AR-STATUS-02' => 'Known gap: docs/production testing/12-ATTENDANCE-ACCURACY.md section 8 lists this rule as having no golden case yet.',
    'AR-BREAK-04' => 'Known gap: docs/production testing/12-ATTENDANCE-ACCURACY.md section 8 lists this rule as having no golden case yet.',
    'AR-BREAK-05' => 'Known gap: docs/production testing/12-ATTENDANCE-ACCURACY.md section 8 lists this rule as having no golden case yet.',
    'AR-ABS-06' => 'Known gap: docs/production testing/12-ATTENDANCE-ACCURACY.md section 8 lists this rule as having no golden case yet. It is a payroll figure: the payroll cases are where a case for it belongs.',
    'AR-OT-04' => 'Known gap: docs/production testing/12-ATTENDANCE-ACCURACY.md section 8 lists this rule as having no golden case yet. It is a payroll figure: the payroll cases are where a case for it belongs.',
    'AR-OT-05' => 'Known gap: docs/production testing/12-ATTENDANCE-ACCURACY.md section 8 lists this rule as having no golden case yet. It is a payroll figure: the payroll cases are where a case for it belongs.',
    'AR-OT-06' => 'Known gap: docs/production testing/12-ATTENDANCE-ACCURACY.md section 8 lists this rule as having no golden case yet. It is a payroll figure: the payroll cases are where a case for it belongs.',
    'AR-OT-10' => 'Known gap: docs/production testing/12-ATTENDANCE-ACCURACY.md section 8 lists this rule as having no golden case yet. The limits (240 and 720) are held by tests/Feature/Payroll/OvertimeLimitWarningTest.php; they are payroll warnings, not attendance figures.',
    'AR-LATE-01' => 'Known gap: docs/production testing/12-ATTENDANCE-ACCURACY.md section 8 lists this rule as having no golden case yet. It is a payroll figure: the payroll cases are where a case for it belongs.',
    'AR-LATE-02' => 'Known gap: docs/production testing/12-ATTENDANCE-ACCURACY.md section 8 lists this rule as having no golden case yet. It is a payroll figure: the payroll cases are where a case for it belongs.',
    'AR-LATE-03' => 'Known gap: docs/production testing/12-ATTENDANCE-ACCURACY.md section 8 lists this rule as having no golden case yet. It is a payroll figure: the payroll cases are where a case for it belongs.',
    'AR-DAY-10' => 'No hand-valued golden case cites it yet (the rule entered the register with #951). The oracle implements it (Oracle/Resolver.php) and the refusal reason employee_has_left is asserted in OracleReadingsTest.php, tests/Feature/MobileOfflineAttendanceTest.php and tests/Feature/Device/DeviceQuarantineTest.php. A golden case belongs with the attendance cases.',

    'AR-MIN-15' => 'The day takes the shift of its earliest record that has one. A golden case gives the person one shift, so every record of a case has the same shift and the rule cannot give a different figure from the shift alone. The engine side is a feature test with two shifts.',
    'AR-DAY-15' => 'Its content is what a punch that opens a second session is told: the wording of the answer, which the harness records as ok, duplicate or refused only (as AR-SPLIT-06). The day figures it points to are covered by the AR-MIN-13 cases.',
    'AR-SPLIT-01' => 'Scheduled minutes are not a field the accuracy harness reads back: neither accuracyEngineAnswer() nor the oracle answers a scheduled figure. The figure shows only indirectly, as worked 480 on a full day in GC-SPLIT-001, GC-SPLIT-008 and GC-SPLIT-021, which cite AR-SPLIT-02. A case needs a scheduled-minutes field first.',
    'AR-SPLIT-06' => 'Its content is the wording of the answer to a check-out (plain checked out, not checked out early). The harness records a punch outcome as ok, duplicate or refused only, so the wording cannot be asserted. The status half (early leave at 12:00, reclassified on a return) is covered by GC-SPLIT-009 and the AR-SPLIT-04 cases, which cite their own rules.',
    'AR-SPLIT-16' => 'A display rule, not a figure: it names the times a screen shows, and the accuracy harness reads figures only, so no golden case can state it. It is pinned by the Pest feature test tests/Feature/Attendance/RecordSegmentTimesTest.php, which builds each of the 22 worked examples through the engine (the live punches, the rejoin, SplitDayJoiner, the auto check-out command and an approved correction) and asserts the recorded spans and the four segment times, and which checks that the second in is the instant lateReturnMinutes() measures from. E22, an orphan check-out that no engine path writes, and the touching, inverted, out-of-order and unreadable break shapes are written by hand.',

    // Payroll: not figures. Each names the Feature test that covers it (read, 2026-11-28).
    'PYR-PER-02' => 'A refusal, not a figure. Covered by tests/Feature/Payroll/ContractSalaryAndRunOverlapTest.php (a partial overlap is an overlap).',
    'PYR-PAG-06' => 'A refusal, not a figure. Covered by tests/Feature/Payroll/PagumePeriodTest.php (a period whose every day is Pagume is refused under full_month) and tests/Feature/Payroll/PagumeGapWarningTest.php (the pre-approval warning for a Pagume no run covers).',
    'PYR-LEAVE-04' => 'A refusal, not a figure. Covered by tests/Feature/Leave/LeaveInPaidPeriodTest.php (unpaid leave for days an approved run already paid).',
    'PYR-SICK-04' => 'A refusal, not a figure. Covered by tests/Feature/Leave/LeaveInPaidPeriodTest.php (Art. 85 sick leave for days an approved run already paid).',
    'PYR-CS-02' => 'A refusal, not a figure. Covered by tests/Feature/Payroll/CostSharingApiTest.php (a second active obligation for the same employee is refused).',
    'PYR-BANK-01' => 'A refusal, not a figure. Covered by tests/Feature/Payroll/PayrollReleaseControlsTest.php (the bank file, JSON and CSV, answers 422 for a draft, completed or voided run and is built for an approved one).',
    'PYR-RUN-02' => 'A refusal, not a figure. Attendance and leave figures: tests/Feature/Payroll/ApprovalAttendanceChangedTest.php. Loan and cost-sharing balances moved after the run: no Feature test named for it was found (PayrollBalanceMovementTest.php covers when balances move, not this refusal), so that half rests on the register row alone.',
    'PYR-RUN-04' => 'Run lifecycle, not a figure. Partly covered: tests/Feature/Payroll/LeaverAndReprocessRunTest.php covers reprocess refusals and PayrollBalanceMovementTest.php a reprocess after void; no test was found that asserts unchanged data gives the same figures.',
    'PYR-RUN-05' => 'Run lifecycle, not a figure. Covered by tests/Feature/Payroll/PayrollPaymentConfirmationTest.php (a paid run cannot be voided; raw changes to an approved entry or a released run are refused).',
    'PYR-RUN-06' => 'Run lifecycle, not a figure. Covered by tests/Feature/Attendance/PayrollPeriodLockTest.php (manual entry on a paid day refused; device punches stay accepted).',
    'PYR-PER-05' => 'A stored label, not a figure. No Feature test was found that pins "Meskerem 2019 is stored September 2026"; the rule rests on the register row and PayrollEngine::begin().',
    'PYR-TAX-05' => 'An organisation own tax ladder; tests/Feature/Payroll/TaxLadderSourcesTest.php covers where the ladder comes from, not a golden figure.',
    'PYR-ABS-01' => 'Absences are listed only and no money moves. Covered by tests/Feature/PayrollAbsenceFlagTest.php (missed workdays are flagged and pay is unchanged); the AR-ABS cases cover what is listed.',
    'PYR-OT-05' => 'Flags only, no figure. Covered by tests/Feature/Payroll/OvertimeLimitWarningTest.php (days over the limit are flagged and every minute is still paid).',
    'PYR-RUN-01' => 'Asserted over every coverable case by tests/Accuracy/Payroll/PayrollPreviewEqualsRunTest.php, not by a hand value: a preview persists nothing, and what a run stores equals what a preview showed. That test does not check a calculation (both paths call the same computeEntry()); the hand-valued cases check the figures.',
    // Leave: Decided rules that are not computations a golden case can pin.
    'LVR-YEAR-03' => 'A settings refusal (the leave year cannot change once leave is recorded), not a figure. 06 LB-009 and LB-011 and the Feature tests cover it.',
    'LVR-ENT-05' => 'A refusal on saving a leave type (the statutory floor on default_days), not a figure. 06 LT-006 and the Feature tests cover it.',
    'LVR-ENT-06' => 'A refusal on saving a leave type (the law is a floor under the seniority formula for every year from 1 to 45), not a figure the engine pays. Its hand-valued table is in tests/Feature/Leave/LeaveSeniorityFloorTest.php.',
    'LVR-CARRY-02' => 'A setting the setup wizard writes (annual carries forward, capped at 16), not a computation. The carry arithmetic is covered by the GL-CARRY cases.',
    'LVR-DAYS-07' => 'The attendance side of a leave day (how attendance reads an approved leave day), covered by the attendance cases AR-ABS-01, not by a leave figure.',
    'LVR-BAL-07' => 'Concurrency: two requests filed at the same moment need separate processes, which a golden case in one process cannot make. Covered by 06 LR-022 and gates.sh concurrency.',
    'LVR-BAL-09' => 'The opening-balance import: an endpoint with its own validation and file handling, not a leave computation. Covered by 06 LB-005, LB-006 and the import Feature tests.',
    'LVR-REQ-06' => 'A refusal that needs an approved payroll run to exist; not a leave figure. Covered by LeaveInPaidPeriodTest and 07 PAY-038, SICK-004.',
    'LVR-RECALL-03' => 'Refusals (own leave; a day given back in an approved payroll period), not figures. Covered by LeaveRecallTest and 06 LD-012, LD-014.',
    'LVR-OTHER-06' => 'A statement that study, sabbatical, injury and rest-and-recuperation days are employer defaults to edit, not law and not a computation.',
    'LVR-OTHER-07' => 'Which balance cards list a duty or excused type: a read of the screen, not a computation. 06 LT-005 covers it.',
    'LVR-PAY-03' => 'Art. 85 payroll deduction figures belong in the payroll cases (07 SICK-002, GP-SICK-001 to GP-SICK-009), which read the same tiers and months; item 4 (LVR-SICK-07) was ruled on 2026-12-01.',
];
