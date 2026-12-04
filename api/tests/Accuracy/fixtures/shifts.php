<?php

declare(strict_types=1);

/*
 * The shifts a golden case may name, as data. Both the engine run
 * (GoldenCasesTest) and the independent oracle (tests/Accuracy/Oracle) read
 * this file, so the two are given the same shift and neither defines it.
 *
 * Times are wall-clock times in the organisation's zone. working_days are ISO
 * weekdays (1 Monday to 7 Sunday).
 */

return [
    // 05's QA shift S1.
    'S1' => ['name' => 'S1', 'start_time' => '08:30', 'end_time' => '17:30', 'crosses_midnight' => false, 'grace_minutes' => 15, 'early_departure_minutes' => 15, 'break_minutes' => 60, 'working_days' => '1,2,3,4,5'],
    // 05's QA night shift S2, every day of the week.
    'S2' => ['name' => 'S2', 'start_time' => '22:00', 'end_time' => '06:00', 'crosses_midnight' => true, 'grace_minutes' => 15, 'early_departure_minutes' => 15, 'break_minutes' => 60, 'working_days' => '1,2,3,4,5,6,7'],
    // A plain 08:00 to 17:00 day.
    'S3' => ['name' => 'S3', 'start_time' => '08:00', 'end_time' => '17:00', 'crosses_midnight' => false, 'grace_minutes' => 15, 'early_departure_minutes' => 15, 'break_minutes' => 60, 'working_days' => '1,2,3,4,5'],
    // S1 with no grace and no early-departure allowance, so a check-in or a check-out a few
    // seconds off the shift boundary is the only thing that moves late or early minutes.
    // Added 2026-11-30 for the mutation survivors on AttendanceEngine::lateMinutes and earlyMinutes
    // (GC-STATUS-010, GC-EARLY-006); no generated month or property draws it.
    'S4' => ['name' => 'S4', 'start_time' => '08:30', 'end_time' => '17:30', 'crosses_midnight' => false, 'grace_minutes' => 0, 'early_departure_minutes' => 0, 'break_minutes' => 60, 'working_days' => '1,2,3,4,5'],
    // Split shifts (register section 11). SP1 is the register's own example: 08:00 to 12:00 and 14:00 to 18:00, grace 10, early departure 15, no break.
    'SP1' => ['name' => 'SP1', 'start_time' => '08:00', 'end_time' => '18:00', 'split_out_time' => '12:00', 'split_in_time' => '14:00', 'crosses_midnight' => false, 'grace_minutes' => 10, 'early_departure_minutes' => 15, 'break_minutes' => 0, 'working_days' => '1,2,3,4,5'],
    // A split night shift: 18:00 to 22:00 and 23:00 to 04:00 the next day, a gap of 60 minutes before midnight.
    'SP2' => ['name' => 'SP2', 'start_time' => '18:00', 'end_time' => '04:00', 'split_out_time' => '22:00', 'split_in_time' => '23:00', 'crosses_midnight' => true, 'grace_minutes' => 10, 'early_departure_minutes' => 15, 'break_minutes' => 0, 'working_days' => '1,2,3,4,5'],
    // A Monday to Friday night shift, 22:00 to 06:00. Added 2026-12-02 for GC-OT-022-pre and GC-OT-022-post: S2 works every
    // day of the week, so no day after an S2 night is a rest day, and AR-MIN-17 needs one.
    'S5' => ['name' => 'S5', 'start_time' => '22:00', 'end_time' => '06:00', 'crosses_midnight' => true, 'grace_minutes' => 15, 'early_departure_minutes' => 15, 'break_minutes' => 60, 'working_days' => '1,2,3,4,5'],
    // SP1 with a 30 minute break. Added 2026-12-02 for GC-DAYMIN-011-pre and -post (the break is taken once on top of the scheduled gap).
    'SP6' => ['name' => 'SP6', 'start_time' => '08:00', 'end_time' => '18:00', 'split_out_time' => '12:00', 'split_in_time' => '14:00', 'crosses_midnight' => false, 'grace_minutes' => 10, 'early_departure_minutes' => 15, 'break_minutes' => 30, 'working_days' => '1,2,3,4,5'],
    // A wide gap: 08:00 to 12:00 and 16:00 to 20:00 (the register's AR-SPLIT-07 example).
    'SP3' => ['name' => 'SP3', 'start_time' => '08:00', 'end_time' => '20:00', 'split_out_time' => '12:00', 'split_in_time' => '16:00', 'crosses_midnight' => false, 'grace_minutes' => 10, 'early_departure_minutes' => 15, 'break_minutes' => 0, 'working_days' => '1,2,3,4,5'],
    // SP1 with the first segment ending at 12:30, off the hour: 08:00 to 12:30 and 14:00 to 18:00, a 90 minute gap. Added 2026-12-02 for the split-time mutation survivors (GC-SPLIT-023).
    'SP4' => ['name' => 'SP4', 'start_time' => '08:00', 'end_time' => '18:00', 'split_out_time' => '12:30', 'split_in_time' => '14:00', 'crosses_midnight' => false, 'grace_minutes' => 10, 'early_departure_minutes' => 15, 'break_minutes' => 0, 'working_days' => '1,2,3,4,5'],
    // SP1 with both split times stored with seconds, as MariaDB returns a TIME column. Added 2026-12-02 for the split-time mutation survivors (GC-SPLIT-024).
    'SP5' => ['name' => 'SP5', 'start_time' => '08:00', 'end_time' => '18:00', 'split_out_time' => '12:00:00', 'split_in_time' => '14:00:00', 'crosses_midnight' => false, 'grace_minutes' => 10, 'early_departure_minutes' => 15, 'break_minutes' => 0, 'working_days' => '1,2,3,4,5'],
];
