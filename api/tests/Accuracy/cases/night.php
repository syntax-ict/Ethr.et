<?php

declare(strict_types=1);

/*
 * Night shift S2 (22:00 to 06:00 every day, grace 15, break 60), the night of
 * Tuesday 2026-10-13. A record is dated the night it began. DATA ONLY.
 */

$d = '2026-10-13';

$case = fn (string $id, array|string $rule, string $source, array $punches, array $expect, array $extra = []): array => [
    'id' => $id,
    'rule' => (array) $rule,
    'source' => $source,
    'shift' => 'S2',
    'punches' => $punches,
    'expect' => $expect,
    ...$extra,
];

$in = fn (string $at, string $method = 'web'): array => ['type' => 'in', 'at' => $at, 'method' => $method];
$out = fn (string $at, string $method = 'web'): array => ['type' => 'out', 'at' => $at, 'method' => $method];
$manual = fn (string $in, string $out, string $method = 'manual'): array => ['type' => 'manual', 'in' => $in, 'out' => $out, 'method' => $method];

return [
    $case('GC-NIGHT-001', ['AR-NIGHT-01', 'AR-STATUS-01', 'AR-MIN-04'], '05 SHF-003', [$in('21:55'), $out('+1 06:05')], [
        'days' => [$d => ['live' => 1, 'status' => 'present', 'late' => 0, 'worked' => 430, 'check_in' => '21:55', 'check_out' => '06:05']],
    ]),
    $case('GC-NIGHT-002', ['AR-NIGHT-01', 'AR-SHIFT-05', 'AR-MIN-01'], '05 SHF-004', [$in('+1 00:30')], [
        'days' => [$d => ['live' => 1, 'status' => 'late', 'late' => 150]],
    ]),
    $case('GC-NIGHT-003', ['AR-NIGHT-02'], '05 SHF-013', [$in('21:55'), $out('+1 13:00')], [
        'outcomes' => ['ok', 'refused:no_open_check_in'],
        'days' => [$d => ['live' => 1, 'check_out' => null]],
    ]),
    $case('GC-NIGHT-004', ['AR-NIGHT-02'], '05 SHF-013', [$in('21:55'), $out('+1 11:30')], [
        'outcomes' => ['ok', 'ok'],
        'days' => [$d => ['live' => 1, 'check_out' => '11:30']],
    ]),

    // One night through three channels leaves the same record (05 CAP-001, MAN-002, AIMP-002).
    $case('GC-CHAN-001', ['AR-NIGHT-01', 'AR-MIN-04'], '05 CAP-001', [$in('21:55'), $out('+1 06:05')], [
        'days' => [$d => ['live' => 1, 'status' => 'present', 'worked' => 430, 'check_in' => '21:55', 'check_out' => '06:05']],
    ]),
    $case('GC-CHAN-002', ['AR-NIGHT-01', 'AR-NIGHT-04', 'AR-STATUS-05', 'AR-MIN-04'], '05 CAP-001, MAN-002', [$manual('21:55', '+1 06:05')], [
        'days' => [$d => ['live' => 1, 'status' => 'present', 'worked' => 430, 'check_in' => '21:55', 'check_out' => '06:05']],
    ]),
    $case('GC-CHAN-003', ['AR-NIGHT-01', 'AR-NIGHT-04', 'AR-STATUS-05', 'AR-MIN-04'], '05 CAP-001, AIMP-002', [$manual('21:55', '+1 06:05', 'csv')], [
        'days' => [$d => ['live' => 1, 'status' => 'present', 'worked' => 430, 'check_in' => '21:55', 'check_out' => '06:05']],
    ]),

    // Added 2026-11-30 from the triage of the mutation run (docs/audit/MUTATION-ENGINE-TRIAGE-2026-11-30.md).
    // Typed from the register by two authors who had not seen the engine; only the fields they agreed on are asserted.
    // Both authors read the "or" of AR-NIGHT-02 as "either window is enough".

    // Mutation survivors 703, 707 (MUTATION-RUN-2026-11-30). H-07.
    // The record belongs to the night that began at 22:00 on 2026-10-13 and closes at 13:00 on 2026-10-14,
    // 12 h 30 after the check-in and 7 h after the shift's end.
    $case('GC-NIGHT-005', ['AR-SHIFT-05', 'AR-NIGHT-01', 'AR-NIGHT-02', 'AR-MIN-04', 'AR-OT-01', 'AR-OT-03'], 'register', [$in('+1 00:30'), $out('+1 13:00')], [
        'outcomes' => ['ok', 'ok'],
        'days' => [$d => ['check_out' => '13:00', 'worked' => 690, 'overtime' => ['normal' => 420]]],
    ]),
    // Mutation survivors 707 (MUTATION-RUN-2026-11-30). H-08. 13 h 50 after the check-in.
    $case('GC-NIGHT-006', ['AR-NIGHT-02', 'AR-MIN-04', 'AR-OT-01'], 'register', [$in('+1 00:30'), $out('+1 14:20')], [
        'outcomes' => ['ok', 'ok'],
        'days' => [$d => ['check_out' => '14:20', 'worked' => 770, 'overtime' => ['normal' => 500]]],
    ]),
    // Mutation survivors 707 (MUTATION-RUN-2026-11-30). H-09. 14 h 10 after the check-in.
    // The register names no reason code for the refusal. `no_open_check_in` is the wording GC-NIGHT-003 and
    // GC-DAY-003 already use for a check-out with nothing open to close; it is those cases' value, not one the
    // register gives.
    $case('GC-NIGHT-007', ['AR-NIGHT-02', 'AR-DAY-05'], 'register', [$in('+1 00:30'), $out('+1 14:40')], [
        'outcomes' => ['ok', 'refused:no_open_check_in'],
        'days' => [$d => ['check_out' => null]],
    ]),
    // Ruled 2026-12-01 (AR-NIGHT-05): exactly 14 hours after the check-in is still inside the closing window.
    $case('GC-NIGHT-009', ['AR-NIGHT-05', 'AR-NIGHT-02'], 'register', [$in('19:00'), $out('+1 09:00')], [
        'outcomes' => ['ok', 'ok'],
        'days' => [$d => ['check_out' => '09:00']],
    ], ['shift' => 'S1']),
    $case('GC-NIGHT-010', ['AR-NIGHT-05', 'AR-NIGHT-02', 'AR-DAY-05'], 'register', [$in('19:00'), $out('+1 09:01')], [
        'outcomes' => ['ok', 'refused:no_open_check_in'],
        'days' => [$d => ['check_out' => null]],
    ], ['shift' => 'S1']),
    // Ruled 2026-12-01 (AR-NIGHT-05): exactly 6 hours after the shift's end (06:00 to 12:00) is still inside, for a
    // check-out and for an Automatic punch (AR-NIGHT-03).
    $case('GC-NIGHT-011', ['AR-NIGHT-05', 'AR-NIGHT-02'], 'register', [$in('21:55'), $out('+1 12:00')], [
        'outcomes' => ['ok', 'ok'],
        'days' => [$d => ['check_out' => '12:00']],
    ]),
    $case('GC-NIGHT-012', ['AR-NIGHT-05', 'AR-NIGHT-03'], 'register', [$in('21:55'), ['type' => 'auto', 'at' => '+1 12:00', 'method' => 'kiosk']], [
        'outcomes' => ['ok', 'ok'],
        'live' => 1,
        'days' => [$d => ['check_out' => '12:00']],
    ]),
    // Ruled 2026-12-01 (AR-NIGHT-05): a record with no shift can be closed by a check-out within 14 hours.
    $case('GC-NIGHT-013', ['AR-NIGHT-05', 'AR-NIGHT-02', 'AR-SHIFT-06'], 'register', [$in('19:00'), $out('+1 08:30')], [
        'outcomes' => ['ok', 'ok'],
        'days' => [$d => ['status' => 'pending', 'check_out' => '08:30']],
    ], ['shift' => null]),
    // AR-NIGHT-05, read from the engine and not named by the ruling: an Automatic punch counts as a check-out for
    // a record with no shift, so it closes yesterday's record within 14 hours of its check-in.
    $case('GC-NIGHT-014', ['AR-NIGHT-05', 'AR-NIGHT-02', 'AR-SHIFT-06'], 'register', [$in('19:00'), ['type' => 'auto', 'at' => '+1 08:00', 'method' => 'kiosk']], [
        'outcomes' => ['ok', 'ok'],
        'live' => 1,
        'days' => [$d => ['status' => 'pending', 'check_out' => '08:00']],
    ], ['shift' => null]),
    // Mutation survivors 271, 703 (MUTATION-RUN-2026-11-30). H-10.
    // An Automatic punch 7 h after the shift's end is a new arrival, not the check-out of the night's record.
    $case('GC-NIGHT-008', ['AR-NIGHT-03', 'AR-DAY-09', 'AR-MIN-05'], 'register', [$in('+1 00:30'), ['type' => 'auto', 'at' => '+1 13:00', 'method' => 'kiosk']], [
        'live' => 2,
        'days' => [$d => ['check_out' => null, 'worked' => 0]],
    ]),
];
