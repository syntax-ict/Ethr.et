# The surviving mutants of the first accuracy mutation run, every one, 2026-11-30

**At a glance.** The full list of the 1131 mutants that survived in the eight groups of the first run of the accuracy suite ([run 46379625947](https://github.com/syntax-ict/Ethr.et/actions/runs/46379625947)), taken from the job logs, one table per class and per bucket. Written 2026-11-30. Read the counts, the limits and the meaning of the buckets in [`MUTATION-RUN-2026-11-30.md`](MUTATION-RUN-2026-11-30.md) first; this file is the list and decides nothing about any row.

**How to read a row.** "Survivor" is Pest's `UNTESTED`: the mutant ran and no test failed. The line number is the line Pest names at commit `6228bb7b67`, and the source text is that line at that commit, trimmed; a statement that spans several lines shows only the line Pest names. The method is the enclosing method read from the source at that commit. The id replays one mutant: run the same group and suite with `--mutate --id=<id>` added (see `.github/workflows/mutation.yml`). The bucket is chosen from the mutator name alone, by the rule in the report, and is not a judgement of the row. **No row says a survivor is harmless, equivalent or a defect.**

Rows per class in this file (they agree with the counts in the report; the cross-check is in its last section):

| Class | A | B | C | Total |
|---|---:|---:|---:|---:|
| `AttendanceEngine` (engine) | 110 | 118 | 23 | 251 |
| `TimesheetLedger` (days) | 118 | 30 | 4 | 152 |
| `ExpectedDays` (days) | 18 | 13 | 1 | 32 |
| `EthiopianCalendar` (calendar) | 136 | 5 | 1 | 142 |
| `LeaveBalanceService` (leave) | 42 | 10 | 3 | 55 |
| `SickLeaveTiers` (leave) | 14 | 7 | 0 | 21 |
| `LeaveYear` (leave) | 3 | 3 | 0 | 6 |
| `LeaveDayCalculator` (leave) | 2 | 2 | 0 | 4 |
| `ShiftMatcher` (shifts) | 14 | 2 | 5 | 21 |
| `ShiftRotationResolver` (shifts) | 6 | 1 | 0 | 7 |
| `Shift` (shifts) | 4 | 1 | 0 | 5 |
| `ShiftRotationStep` (shifts) | 0 | 2 | 0 | 2 |
| `AttendanceRecord` (overtime) | 0 | 1 | 0 | 1 |
| `PayrollEngine` (payroll-engine) | 171 | 109 | 13 | 293 |
| `PensionCalculator` (payroll-parts) | 22 | 10 | 3 | 35 |
| `Cents` (payroll-parts) | 21 | 5 | 1 | 27 |
| `OvertimeCalculator` (payroll-parts) | 12 | 10 | 2 | 24 |
| `CostSharingService` (payroll-parts) | 18 | 3 | 0 | 21 |
| `TaxCalculator` (payroll-parts) | 3 | 12 | 2 | 17 |
| `AllowanceService` (payroll-parts) | 9 | 5 | 1 | 15 |
| **All** | **723** | **349** | **59** | **1131** |

## Bucket A: arithmetic, comparison, boundary and boolean-logic changes

### `AttendanceEngine` (engine): 110

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 70 | `record` | BooleanAndToBooleanOr | `if ($input->photoPath !== null && ! in_array($input->photoPath, $result->record->photoPaths(), true)) {` | `2b80e90e55210555` |
| 70 | `record` | IfNegated | `if ($input->photoPath !== null && ! in_array($input->photoPath, $result->record->photoPaths(), true)) {` | `26d9dcd6992e2e81` |
| 70 | `record` | NotIdenticalToIdentical | `if ($input->photoPath !== null && ! in_array($input->photoPath, $result->record->photoPaths(), true)) {` | `d6efd7a7738cef10` |
| 79 | `discardPhoto` | IdenticalToNotIdentical | `if ($path === null) {` | `414035027c5db343` |
| 79 | `discardPhoto` | IfNegated | `if ($path === null) {` | `5c922181b08727a9` |
| 115 | `serialised` | DecrementInteger | `$lock = Cache::lock("attendance-punch:{$input->tenantId}:{$input->employeeId}", 20);` | `ba63ac3137ca3a8a` |
| 115 | `serialised` | IncrementInteger | `$lock = Cache::lock("attendance-punch:{$input->tenantId}:{$input->employeeId}", 20);` | `83c5f3cd2f3c0e03` |
| 118 | `serialised` | DecrementInteger | `$held = $lock->block(8);` | `7fd367c6fb542625` |
| 118 | `serialised` | IncrementInteger | `$held = $lock->block(8);` | `cc182270640061a2` |
| 161 | `decide` | IfNegated | `if (in_array($input->type, ['check_out', 'auto'], true)) {` | `58168f5843bc3988` |
| 169 | `decide` | TrueToFalse | `return new AttendanceResult($existing, wasDuplicate: true, punch: 'check_out', outcome: $this->outcomeFor($existing, 'check_out'));` | `6108e0ab0d98f76a` |
| 180 | `decide` | BooleanAndToBooleanOr | `->contains(fn ($entry) => ($entry['key'] ?? null) === $input->idempotencyKey && ($entry['type'] ?? null) === 'out');` | `e7f7274bf6e6332a` |
| 180 | `decide` | IdenticalToNotIdentical | `->contains(fn ($entry) => ($entry['key'] ?? null) === $input->idempotencyKey && ($entry['type'] ?? null) === 'out');` | `60e96ee344741d31` |
| 180 | `decide` | IdenticalToNotIdentical | `->contains(fn ($entry) => ($entry['key'] ?? null) === $input->idempotencyKey && ($entry['type'] ?? null) === 'out');` | `6baf04a7d074cdfc` |
| 184 | `decide` | TrueToFalse | `wasDuplicate: true,` | `ae6fad2dfa7aaa6f` |
| 185 | `decide` | TernaryNegated | `punch: $wasOut ? 'check_out' : 'check_in',` | `48257a7a97bf7733` |
| 186 | `decide` | TernaryNegated | `outcome: $wasOut ? $this->outcomeFor($existing, 'check_out') : new PunchOutcome(PunchOutcome::RESUMED),` | `4ba80dd908968222` |
| 218 | `decide` | TrueToFalse | `throw new AttendanceRefused(__('attendance.employee_has_left'), 'employee_has_left', permanent: true);` | `07e3a5530ae51656` |
| 226 | `decide` | BooleanOrToBooleanAnd | `if ($input->type === 'break_out' \|\| $input->type === 'break_in') {` | `ac8daf2aa7785c42` |
| 248 | `enforceDevice` | BooleanOrToBooleanAnd | `if (! in_array($input->source, AttendanceDeviceGate::SELF_SERVICE, true) \|\| ! in_array($binding, ['flag', 'enforce'], true)) {` | `8159603f1c3f2af9` |
| 248 | `enforceDevice` | IfNegated | `if (! in_array($input->source, AttendanceDeviceGate::SELF_SERVICE, true) \|\| ! in_array($binding, ['flag', 'enforce'], true)) {` | `c567176dc10bb7c7` |
| 248 | `enforceDevice` | RemoveNot | `if (! in_array($input->source, AttendanceDeviceGate::SELF_SERVICE, true) \|\| ! in_array($binding, ['flag', 'enforce'], true)) {` | `8ea211bd6b5986ae` |
| 248 | `enforceDevice` | RemoveNot | `if (! in_array($input->source, AttendanceDeviceGate::SELF_SERVICE, true) \|\| ! in_array($binding, ['flag', 'enforce'], true)) {` | `cc0caa8403e3202b` |
| 271 | `processAuto` | TrueToFalse | `$open = $this->findOpenRecord($input, $now, $zone, directionGuessed: true, includeAutoClosed: true);` | `47579b8e45c1954a` |
| 271 | `processAuto` | TrueToFalse | `$open = $this->findOpenRecord($input, $now, $zone, directionGuessed: true, includeAutoClosed: true);` | `e83e8cce126a80e1` |
| 288 | `processAuto` | SmallerToSmallerOrEqual | `if ($open->check_in->diffInMinutes($now, absolute: true) < AttendanceRules::MERGE_WINDOW_MINUTES) {` | `8a06b37b32f17bcc` |
| 288 | `processAuto` | TrueToFalse | `if ($open->check_in->diffInMinutes($now, absolute: true) < AttendanceRules::MERGE_WINDOW_MINUTES) {` | `add8882d5e4577b9` |
| 330 | `outcomeFor` | IdenticalToNotIdentical | `if ($punch === 'check_out') {` | `0f63734a1c445805` |
| 330 | `outcomeFor` | IfNegated | `if ($punch === 'check_out') {` | `27bbff20c9e24ae0` |
| 331 | `outcomeFor` | TernaryNegated | `return $this->isEarlyDeparture($record, $zone)` | `02b03e96e4a65ebb` |
| 336 | `outcomeFor` | BooleanAndToBooleanOr | `return $record->status === AttendanceStatus::LATE && ! $this->isDayOff($record, $zone)` | `1f18141d639c49a8` |
| 336 | `outcomeFor` | IdenticalToNotIdentical | `return $record->status === AttendanceStatus::LATE && ! $this->isDayOff($record, $zone)` | `f1c4ddbbb15db704` |
| 336 | `outcomeFor` | RemoveNot | `return $record->status === AttendanceStatus::LATE && ! $this->isDayOff($record, $zone)` | `b79e1865b10a7e61` |
| 336 | `outcomeFor` | TernaryNegated | `return $record->status === AttendanceStatus::LATE && ! $this->isDayOff($record, $zone)` | `a7b5a1e4dfbaf841` |
| 346 | `alreadyIn` | DecrementInteger | `0,` | `d82a0b1855ed47b7` |
| 346 | `alreadyIn` | IncrementInteger | `0,` | `c1aa708664cfee06` |
| 347 | `alreadyIn` | FalseToTrue | `$this->loggedSource($record, 'check_in', latest: false) ?? $record->source,` | `13fe4ce3e353f04a` |
| 357 | `alreadyOut` | DecrementInteger | `0,` | `23fdde6301259565` |
| 357 | `alreadyOut` | IncrementInteger | `0,` | `efd909a1bcfe1cce` |
| 358 | `alreadyOut` | TrueToFalse | `$this->loggedSource($record, 'check_out', latest: true) ?? $record->source,` | `f4c38dad1a9f797d` |
| 371 | `loggedSource` | BooleanAndToBooleanOr | `->filter(fn ($punch) => ($punch['kind'] ?? null) === $kind && ($punch['outcome'] ?? null) !== 'duplicate');` | `aacf619dd8289566` |
| 371 | `loggedSource` | IdenticalToNotIdentical | `->filter(fn ($punch) => ($punch['kind'] ?? null) === $kind && ($punch['outcome'] ?? null) !== 'duplicate');` | `e0e5b09da863f53f` |
| 371 | `loggedSource` | NotIdenticalToIdentical | `->filter(fn ($punch) => ($punch['kind'] ?? null) === $kind && ($punch['outcome'] ?? null) !== 'duplicate');` | `e3e0527302e30aa5` |
| 372 | `loggedSource` | TernaryNegated | `$entry = $latest ? $entries->last() : $entries->first();` | `6f8b57873a81a6f4` |
| 392 | `punchLog` | DecrementInteger | `$metadata['punches'] = array_slice($punches, -30);` | `4f57011475e77b7f` |
| 392 | `punchLog` | IncrementInteger | `$metadata['punches'] = array_slice($punches, -30);` | `51362ba51d31dac9` |
| 488 | `findByRejoinKey` | DecrementInteger | `->whereDate('date', '>=', $moment->copy()->subDays(2)->format('Y-m-d'))` | `6e3b50e8164ef765` |
| 488 | `findByRejoinKey` | IncrementInteger | `->whereDate('date', '>=', $moment->copy()->subDays(2)->format('Y-m-d'))` | `35627834f3dd894d` |
| 490 | `findByRejoinKey` | DecrementInteger | `->whereJsonLength('metadata->breaks', '>', 0)` | `78b71d763eb4dcfa` |
| 490 | `findByRejoinKey` | IncrementInteger | `->whereJsonLength('metadata->breaks', '>', 0)` | `4d3e5f9504a25e1d` |
| 535 | `rejoinTarget` | TrueToFalse | `if ((int) $record->check_out->diffInMinutes($now, absolute: true) > AttendanceRules::MAX_BREAK_MINUTES) {` | `baa7b9cb30be8b30` |
| 558 | `rejoinDay` | TrueToFalse | `$gap = (int) $record->check_out->diffInMinutes($now, absolute: true);` | `1ce0c670472493f1` |
| 594 | `rejoinDay` | IfNegated | `if ($settings !== null) {` | `a8c6ea2530a02422` |
| 594 | `rejoinDay` | NotIdenticalToIdentical | `if ($settings !== null) {` | `b728ea1f5b5301e6` |
| 654 | `findOpenRecord` | FalseToTrue | `$closable = $this->closableAmong($candidates, $now, $zone, $today, $directionGuessed, autoClosed: false);` | `72b3c606800b6e03` |
| 664 | `findOpenRecord` | TrueToFalse | `return $this->closableAmong($autoClosed, $now, $zone, $today, $directionGuessed, autoClosed: true);` | `d7857450a1319379` |
| 696 | `closableAmong` | BooleanAndToBooleanOr | `return $r->date->format('Y-m-d') === $today && (! ($autoClosed && $directionGuessed) \|\| $recent($r));` | `ee7d29b36869dbd0` |
| 703 | `closableAmong` | BooleanAndToBooleanOr | `if ($directionGuessed && $r->shift !== null) {` | `16f6562b8b683530` |
| 703 | `closableAmong` | IfNegated | `if ($directionGuessed && $r->shift !== null) {` | `9a1e82c07fad86d3` |
| 703 | `closableAmong` | NotIdenticalToIdentical | `if ($directionGuessed && $r->shift !== null) {` | `8c056616d893c458` |
| 707 | `closableAmong` | BooleanOrToBooleanAnd | `return $r->check_in->diffInMinutes($now, absolute: true) < AttendanceRules::MAX_OPEN_HOURS * 60` | `c96c5f4003a9e864` |
| 707 | `closableAmong` | DecrementInteger | `return $r->check_in->diffInMinutes($now, absolute: true) < AttendanceRules::MAX_OPEN_HOURS * 60` | `2c18e72c6e77c2a5` |
| 707 | `closableAmong` | IncrementInteger | `return $r->check_in->diffInMinutes($now, absolute: true) < AttendanceRules::MAX_OPEN_HOURS * 60` | `066c5522f99fdcd1` |
| 707 | `closableAmong` | MultiplicationToDivision | `return $r->check_in->diffInMinutes($now, absolute: true) < AttendanceRules::MAX_OPEN_HOURS * 60` | `4efc59547d73b1a4` |
| 707 | `closableAmong` | SmallerToSmallerOrEqual | `return $r->check_in->diffInMinutes($now, absolute: true) < AttendanceRules::MAX_OPEN_HOURS * 60` | `e84e41e6c1b879e6` |
| 707 | `closableAmong` | TrueToFalse | `return $r->check_in->diffInMinutes($now, absolute: true) < AttendanceRules::MAX_OPEN_HOURS * 60` | `229ca0a5bd390942` |
| 726 | `autoClosedCandidate` | BooleanAndToBooleanOr | `if ($all->contains(fn (AttendanceRecord $other) => $other->id !== $r->id && $other->check_in > $r->check_in)) {` | `a126068ccef1a536` |
| 726 | `autoClosedCandidate` | GreaterToGreaterOrEqual | `if ($all->contains(fn (AttendanceRecord $other) => $other->id !== $r->id && $other->check_in > $r->check_in)) {` | `287f93138ef6a1e5` |
| 726 | `autoClosedCandidate` | GreaterToSmallerOrEqual | `if ($all->contains(fn (AttendanceRecord $other) => $other->id !== $r->id && $other->check_in > $r->check_in)) {` | `336f5ddbd09370f2` |
| 726 | `autoClosedCandidate` | NotIdenticalToIdentical | `if ($all->contains(fn (AttendanceRecord $other) => $other->id !== $r->id && $other->check_in > $r->check_in)) {` | `1c70550a9332fc77` |
| 784 | `processCheckIn` | GreaterToGreaterOrEqual | `if ($open->check_in->diffInMinutes($now, absolute: true) > AttendanceRules::MERGE_WINDOW_MINUTES) {` | `9529d06fa8cc5d70` |
| 784 | `processCheckIn` | TrueToFalse | `if ($open->check_in->diffInMinutes($now, absolute: true) > AttendanceRules::MERGE_WINDOW_MINUTES) {` | `a0e2a12de52fe66e` |
| 806 | `processCheckIn` | BooleanAndToBooleanOr | `&& ! ($input->source === AttendanceSource::WEB && $this->onOfficeNetwork($input, $settings))) {` | `1ce4f5b6a02d5df4` |
| 806 | `processCheckIn` | IdenticalToNotIdentical | `&& ! ($input->source === AttendanceSource::WEB && $this->onOfficeNetwork($input, $settings))) {` | `e8e24d317b0999a8` |
| 806 | `processCheckIn` | RemoveNot | `&& ! ($input->source === AttendanceSource::WEB && $this->onOfficeNetwork($input, $settings))) {` | `6e5d7e32dc219399` |
| 818 | `processCheckIn` | BooleanAndToBooleanOr | `$returning = $live && ($open === null \|\| $open->date->format('Y-m-d') !== $workDate)` | `e86891ca6508672f` |
| 818 | `processCheckIn` | NotIdenticalToIdentical | `$returning = $live && ($open === null \|\| $open->date->format('Y-m-d') !== $workDate)` | `48f9149a3d560321` |
| 877 | `processCheckIn` | IfNegated | `if ($resolution->action !== 'created') {` | `1aee33c2e4b036dc` |
| 877 | `processCheckIn` | NotIdenticalToIdentical | `if ($resolution->action !== 'created') {` | `2f9cd3abb2b1ff42` |
| 887 | `processCheckIn` | IfNegated | `if (in_array($resolution->action, ['merged', 'deduped'], true)) {` | `8b53852b42924e8d` |
| 895 | `processCheckIn` | IfNegated | `if ($settings !== null) {` | `9734f7d86bc6b1ef` |
| 895 | `processCheckIn` | NotIdenticalToIdentical | `if ($settings !== null) {` | `4c0bc86be65027f3` |
| 909 | `processCheckIn` | IfNegated | `if (in_array($resolution->action, ['created', 'flagged'], true)) {` | `6482f8855c9a5df9` |
| 915 | `processCheckIn` | TrueToFalse | `$outcome = match (true) {` | `ddb8e77072f7be6b` |
| 916 | `processCheckIn` | BooleanAndToBooleanOr | `in_array($resolution->action, ['merged', 'deduped'], true) && $already !== null => $already,` | `18a24b7ae98e991f` |
| 916 | `processCheckIn` | NotIdenticalToIdentical | `in_array($resolution->action, ['merged', 'deduped'], true) && $already !== null => $already,` | `9d00032928c5fcc5` |
| 917 | `processCheckIn` | IdenticalToNotIdentical | `$resolution->action === 'flagged' => new PunchOutcome(PunchOutcome::CHECKED_IN_AGAIN),` | `00afab1e93b48cb6` |
| 944 | `processCheckOut` | IdenticalToNotIdentical | `if ($settings?->geofence_required && $input->latitude === null` | `8462f02cf3faf8a3` |
| 971 | `processCheckOut` | NotIdenticalToIdentical | `'checkout_signals' => $signals !== [] ? $signals : null,` | `f7b5d70648171b17` |
| 971 | `processCheckOut` | TernaryNegated | `'checkout_signals' => $signals !== [] ? $signals : null,` | `06522b720434dd1d` |
| 975 | `processCheckOut` | NotIdenticalToIdentical | `], fn ($value) => $value !== null);` | `1ab3c4a9b051898f` |
| 1017 | `processCheckOut` | IfNegated | `if ($settings !== null) {` | `05e8905d5236bcb2` |
| 1017 | `processCheckOut` | NotIdenticalToIdentical | `if ($settings !== null) {` | `a41a6f4b8eadecc0` |
| 1045 | `reclassify` | BooleanOrToBooleanAnd | `if (! $record->shift \|\| ! $record->check_in \|\| ! in_array($record->status, $rated, true)) {` | `09a2d361b19b9d6f` |
| 1045 | `reclassify` | BooleanOrToBooleanAnd | `if (! $record->shift \|\| ! $record->check_in \|\| ! in_array($record->status, $rated, true)) {` | `fb391bc165dbc36c` |
| 1064 | `reclassify` | NotIdenticalToIdentical | `if ($status !== AttendanceStatus::PRESENT && $this->isDayOff($record, $zone)) {` | `9aa89f0142ae53cb` |
| 1099 | `lateMinutes` | BooleanOrToBooleanAnd | `if (! $record->shift \|\| ! $record->check_in \|\| $record->status !== AttendanceStatus::LATE) {` | `d977800f8847376b` |
| 1111 | `lateMinutes` | DecrementInteger | `return max(0, (int) $shiftStart->diffInMinutes($record->check_in, false));` | `19c0594570e52c6c` |
| 1111 | `lateMinutes` | FalseToTrue | `return max(0, (int) $shiftStart->diffInMinutes($record->check_in, false));` | `464127f003c87411` |
| 1111 | `lateMinutes` | IncrementInteger | `return max(0, (int) $shiftStart->diffInMinutes($record->check_in, false));` | `3c07b4c8d06eaddd` |
| 1117 | `earlyMinutes` | BooleanOrToBooleanAnd | `if (! $record->shift \|\| ! $record->check_out \|\| ! $this->isEarlyDeparture($record, $zone, $dayOff)) {` | `60882810f8fd04a1` |
| 1124 | `earlyMinutes` | DecrementInteger | `return max(0, (int) $record->check_out->diffInMinutes($shiftEnd, false));` | `909e85c5507f0f6c` |
| 1124 | `earlyMinutes` | FalseToTrue | `return max(0, (int) $record->check_out->diffInMinutes($shiftEnd, false));` | `fbc161beb24f4e4d` |
| 1124 | `earlyMinutes` | IncrementInteger | `return max(0, (int) $record->check_out->diffInMinutes($shiftEnd, false));` | `845d8bf75c46c9d2` |
| 1165 | `isEarlyDeparture` | BooleanAndToBooleanOr | `\|\| ($record->status === AttendanceStatus::LATE && $record->shift && $record->check_out` | `1296a121d9c9bb2b` |
| 1165 | `isEarlyDeparture` | BooleanAndToBooleanOr | `\|\| ($record->status === AttendanceStatus::LATE && $record->shift && $record->check_out` | `9561e3892ffd1bc9` |
| 1178 | `leftEarly` | BooleanOrToBooleanAnd | `if (! $record->shift \|\| ! $record->check_in \|\| ! $record->check_out) {` | `f75a6e6c878509de` |
| 1198 | `insidePlace` | BooleanOrToBooleanAnd | `if ($input->latitude === null \|\| $input->longitude === null) {` | `7408feaee5814f33` |
| 1198 | `insidePlace` | IdenticalToNotIdentical | `if ($input->latitude === null \|\| $input->longitude === null) {` | `3a3cc936ab1a71b2` |
| 1198 | `insidePlace` | IdenticalToNotIdentical | `if ($input->latitude === null \|\| $input->longitude === null) {` | `a27b0e86ec3f1739` |

### `TimesheetLedger` (days): 118

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 102 | `build` | BooleanOrToBooleanAnd | `if ($first === null \|\| $days === []) {` | `be859acda24eca93` |
| 160 | `build` | MinToMax | `&& $this->payroll->attendanceInUse($tenantId, $fromDay, min($toDay, $yesterday));` | `b34e9c5f7eca5fba` |
| 167 | `build` | DecrementInteger | `$holidayDates = $holidaysByBranch[$employee->branch_id ?? 0] ??= $this->holidays->getHolidayDates(` | `18d49778151738ee` |
| 167 | `build` | IncrementInteger | `$holidayDates = $holidaysByBranch[$employee->branch_id ?? 0] ??= $this->holidays->getHolidayDates(` | `eb8eddc5dfae1d38` |
| 173 | `build` | BooleanAndToBooleanOr | `$complete = $records->filter(fn (AttendanceRecord $r): bool => $r->check_in !== null && $r->check_out !== null)->values();` | `c6f1dd9efd161ca5` |
| 190 | `build` | TrueToFalse | `$duplicates = array_fill_keys(array_column($tally['skipped'], 'record'), true);` | `f947723941d40d59` |
| 215 | `build` | IfNegated | `if ($withPay) {` | `752ae1efb33133f5` |
| 254 | `cell` | NotIdenticalToIdentical | `$attended = $records->filter(fn (AttendanceRecord $r): bool => $r->check_in !== null \|\| $r->check_out !== null);` | `bcba67a04662d85a` |
| 264 | `cell` | BooleanOrToBooleanAnd | `$dayOff = $kind === ExpectedDay::REST_DAY \|\| $kind === ExpectedDay::HOLIDAY;` | `b4585c2105fa1899` |
| 268 | `cell` | IdenticalToNotIdentical | `$isLate = $counted->contains(fn (AttendanceRecord $r): bool => $r->status === AttendanceStatus::LATE);` | `16f143ad25c14c0e` |
| 269 | `cell` | BooleanOrToBooleanAnd | `$isEarly = $early > 0 \|\| $counted->contains(fn (AttendanceRecord $r): bool => $r->status === AttendanceStatus::EARLY_LEAVE);` | `cc39d06faaf95cfa` |
| 269 | `cell` | DecrementInteger | `$isEarly = $early > 0 \|\| $counted->contains(fn (AttendanceRecord $r): bool => $r->status === AttendanceStatus::EARLY_LEAVE);` | `90d5591f8e8bd5e3` |
| 269 | `cell` | GreaterToGreaterOrEqual | `$isEarly = $early > 0 \|\| $counted->contains(fn (AttendanceRecord $r): bool => $r->status === AttendanceStatus::EARLY_LEAVE);` | `7f5ff8e35ab11b16` |
| 269 | `cell` | GreaterToSmallerOrEqual | `$isEarly = $early > 0 \|\| $counted->contains(fn (AttendanceRecord $r): bool => $r->status === AttendanceStatus::EARLY_LEAVE);` | `030a625a1e0f2b50` |
| 269 | `cell` | IdenticalToNotIdentical | `$isEarly = $early > 0 \|\| $counted->contains(fn (AttendanceRecord $r): bool => $r->status === AttendanceStatus::EARLY_LEAVE);` | `e43f794bde673fc3` |
| 269 | `cell` | IncrementInteger | `$isEarly = $early > 0 \|\| $counted->contains(fn (AttendanceRecord $r): bool => $r->status === AttendanceStatus::EARLY_LEAVE);` | `07d7034975df563c` |
| 274 | `cell` | DecrementInteger | `$late = 0;` | `cf800ea01b9d10ee` |
| 274 | `cell` | IncrementInteger | `$late = 0;` | `2d18ad51d397dbb1` |
| 275 | `cell` | DecrementInteger | `$early = 0;` | `001e025f46557cb9` |
| 275 | `cell` | IncrementInteger | `$early = 0;` | `20c2fdce7cce54b6` |
| 276 | `cell` | FalseToTrue | `$isLate = false;` | `86270e599af3da42` |
| 277 | `cell` | FalseToTrue | `$isEarly = false;` | `1a5cebd2fb0a2778` |
| 297 | `cell` | DecrementInteger | `'scheduled_minutes' => $kind === ExpectedDay::WORKDAY && $shift !== null ? $shift->scheduledMinutesOn($day, $zone) : 0,` | `ecc926eb07b175ae` |
| 297 | `cell` | IdenticalToNotIdentical | `'scheduled_minutes' => $kind === ExpectedDay::WORKDAY && $shift !== null ? $shift->scheduledMinutesOn($day, $zone) : 0,` | `d67a1af6cf617b58` |
| 297 | `cell` | IncrementInteger | `'scheduled_minutes' => $kind === ExpectedDay::WORKDAY && $shift !== null ? $shift->scheduledMinutesOn($day, $zone) : 0,` | `9735942afd2d6408` |
| 322 | `workdayCode` | IfNegated | `if ($exception !== null` | `5a74251016d8b641` |
| 324 | `workdayCode` | NotIdenticalToIdentical | `&& $exception['state'] !== AttendanceReconciliation::STATE_RESOLVED) {` | `217cab6caccd4f20` |
| 328 | `workdayCode` | IfNegated | `if ($late) {` | `9c1e33a02aaae9e3` |
| 332 | `workdayCode` | TernaryNegated | `return $early ? TimesheetCode::EARLY_LEAVE : TimesheetCode::PRESENT;` | `6b04c9df1cb8a447` |
| 345 | `totals` | DecrementInteger | `'late_days' => 0,` | `217df2378c94df80` |
| 345 | `totals` | IncrementInteger | `'late_days' => 0,` | `25400f7fb617a67a` |
| 346 | `totals` | DecrementInteger | `'early_days' => 0,` | `59a56f596d4b575f` |
| 346 | `totals` | IncrementInteger | `'early_days' => 0,` | `e1a393ee696e9ee5` |
| 347 | `totals` | DecrementInteger | `'missing_days' => 0,` | `afc5be33aa047c08` |
| 347 | `totals` | IncrementInteger | `'missing_days' => 0,` | `b1abd593424f6ff1` |
| 348 | `totals` | DecrementInteger | `'absent_days' => 0,` | `ff95366c184875ab` |
| 348 | `totals` | IncrementInteger | `'absent_days' => 0,` | `7320ea4381aed461` |
| 349 | `totals` | DecrementInteger | `'pending_days' => 0,` | `f006b3e7abb1f73c` |
| 349 | `totals` | IncrementInteger | `'pending_days' => 0,` | `92d2c0c160d14989` |
| 355 | `totals` | DecrementInteger | `'locked_days' => 0,` | `30c8f9dc83f376ee` |
| 355 | `totals` | IncrementInteger | `'locked_days' => 0,` | `fc4cb42016078e86` |
| 356 | `totals` | DecrementInteger | `'short_minutes' => 0,` | `90d4285c8dba8c60` |
| 356 | `totals` | IncrementInteger | `'short_minutes' => 0,` | `a1a7644670d8518a` |
| 357 | `totals` | DecrementInteger | `'employed_days' => 0,` | `9e213346eff6ff4a` |
| 357 | `totals` | IncrementInteger | `'employed_days' => 0,` | `cfebc884216fd3e4` |
| 359 | `totals` | DecrementInteger | `'scheduled_minutes' => 0,` | `5fd37721a5fa023e` |
| 359 | `totals` | IncrementInteger | `'scheduled_minutes' => 0,` | `0b65329fc94014bb` |
| 360 | `totals` | DecrementInteger | `'late_minutes' => 0,` | `6486b8b1a3e6f158` |
| 360 | `totals` | IncrementInteger | `'late_minutes' => 0,` | `ba7c5627e232718b` |
| 361 | `totals` | DecrementInteger | `'early_minutes' => 0,` | `d200f4755dc19098` |
| 361 | `totals` | IncrementInteger | `'early_minutes' => 0,` | `c2b3c2f8f0ae3568` |
| 374 | `totals` | PlusEqualToMinusEqual | `$totals['scheduled_minutes'] += $cell['scheduled_minutes'];` | `d7de3371bbd08e39` |
| 375 | `totals` | PlusEqualToMinusEqual | `$totals['late_minutes'] += $cell['late_minutes'];` | `993f62b5e64c2c45` |
| 376 | `totals` | PlusEqualToMinusEqual | `$totals['early_minutes'] += $cell['early_minutes'];` | `ac22d810f87c854c` |
| 377 | `totals` | DecrementInteger | `$totals['locked_days'] += $cell['locked'] ? 1 : 0;` | `b7bb1e9e23b7dc48` |
| 377 | `totals` | DecrementInteger | `$totals['locked_days'] += $cell['locked'] ? 1 : 0;` | `e231057a4dc3e2e9` |
| 377 | `totals` | IncrementInteger | `$totals['locked_days'] += $cell['locked'] ? 1 : 0;` | `607a21ca9b734ad0` |
| 377 | `totals` | IncrementInteger | `$totals['locked_days'] += $cell['locked'] ? 1 : 0;` | `78fb68e19603469f` |
| 377 | `totals` | PlusEqualToMinusEqual | `$totals['locked_days'] += $cell['locked'] ? 1 : 0;` | `0656983d0de63ba7` |
| 377 | `totals` | TernaryNegated | `$totals['locked_days'] += $cell['locked'] ? 1 : 0;` | `3341a19de5c4ecf5` |
| 378 | `totals` | DecrementInteger | `$totals['employed_days'] += $kind === ExpectedDay::NOT_EMPLOYED ? 0 : 1;` | `87191b29186a28bb` |
| 378 | `totals` | DecrementInteger | `$totals['employed_days'] += $kind === ExpectedDay::NOT_EMPLOYED ? 0 : 1;` | `e1fd4ad7376cc77d` |
| 378 | `totals` | IdenticalToNotIdentical | `$totals['employed_days'] += $kind === ExpectedDay::NOT_EMPLOYED ? 0 : 1;` | `c20d86f78f9e55be` |
| 378 | `totals` | IncrementInteger | `$totals['employed_days'] += $kind === ExpectedDay::NOT_EMPLOYED ? 0 : 1;` | `4566791181734986` |
| 378 | `totals` | IncrementInteger | `$totals['employed_days'] += $kind === ExpectedDay::NOT_EMPLOYED ? 0 : 1;` | `c141e37d29102529` |
| 378 | `totals` | PlusEqualToMinusEqual | `$totals['employed_days'] += $kind === ExpectedDay::NOT_EMPLOYED ? 0 : 1;` | `394d6d6c5399bbe4` |
| 378 | `totals` | TernaryNegated | `$totals['employed_days'] += $kind === ExpectedDay::NOT_EMPLOYED ? 0 : 1;` | `117f752909913ae7` |
| 387 | `totals` | IfNegated | `if ($code !== null) {` | `9611ce50bf54e6a9` |
| 387 | `totals` | NotIdenticalToIdentical | `if ($code !== null) {` | `8fea91c3f6dac4b0` |
| 388 | `totals` | IdenticalToNotIdentical | `$totals['short_minutes'] += $code === TimesheetCode::ABSENT` | `147711d3cd690c78` |
| 388 | `totals` | PlusEqualToMinusEqual | `$totals['short_minutes'] += $code === TimesheetCode::ABSENT` | `6ed0713e0625bbc1` |
| 388 | `totals` | TernaryNegated | `$totals['short_minutes'] += $code === TimesheetCode::ABSENT` | `1d3247463ee381ce` |
| 390 | `totals` | DecrementInteger | `: max(0, $cell['scheduled_minutes'] - $cell['worked_minutes']);` | `b295020302d54d96` |
| 390 | `totals` | IncrementInteger | `: max(0, $cell['scheduled_minutes'] - $cell['worked_minutes']);` | `b4aebbcf195b37ec` |
| 390 | `totals` | MaxToMin | `: max(0, $cell['scheduled_minutes'] - $cell['worked_minutes']);` | `632ff190c6bb068c` |
| 390 | `totals` | MinusToPlus | `: max(0, $cell['scheduled_minutes'] - $cell['worked_minutes']);` | `0c4c3bdae0f88e07` |
| 393 | `totals` | PostIncrementToPostDecrement | `$totals['pending_days']++;` | `47495cf9efccf520` |
| 395 | `totals` | PostIncrementToPostDecrement | `$totals['absent_days']++;` | `086bb87e2e81c63a` |
| 398 | `totals` | DecrementInteger | `$totals['missing_days'] += $code === TimesheetCode::MISSING_PUNCH ? 1 : 0;` | `18a9551b5b3c6fa6` |
| 398 | `totals` | DecrementInteger | `$totals['missing_days'] += $code === TimesheetCode::MISSING_PUNCH ? 1 : 0;` | `66f12f05ef3d516f` |
| 398 | `totals` | IdenticalToNotIdentical | `$totals['missing_days'] += $code === TimesheetCode::MISSING_PUNCH ? 1 : 0;` | `de27752b80d8e1a8` |
| 398 | `totals` | IncrementInteger | `$totals['missing_days'] += $code === TimesheetCode::MISSING_PUNCH ? 1 : 0;` | `a233b23de4a628c2` |
| 398 | `totals` | IncrementInteger | `$totals['missing_days'] += $code === TimesheetCode::MISSING_PUNCH ? 1 : 0;` | `adac1a9c044190b7` |
| 398 | `totals` | PlusEqualToMinusEqual | `$totals['missing_days'] += $code === TimesheetCode::MISSING_PUNCH ? 1 : 0;` | `d012e7aeb3b1960c` |
| 398 | `totals` | TernaryNegated | `$totals['missing_days'] += $code === TimesheetCode::MISSING_PUNCH ? 1 : 0;` | `4179f6abf54b378a` |
| 399 | `totals` | DecrementInteger | `$totals['late_days'] += $cell['late'] ? 1 : 0;` | `686a0efee71a7d25` |
| 399 | `totals` | DecrementInteger | `$totals['late_days'] += $cell['late'] ? 1 : 0;` | `cfb1d3a7925f89ec` |
| 399 | `totals` | IncrementInteger | `$totals['late_days'] += $cell['late'] ? 1 : 0;` | `b38114dcf097092c` |
| 399 | `totals` | IncrementInteger | `$totals['late_days'] += $cell['late'] ? 1 : 0;` | `b5cdf9b9970c0e94` |
| 399 | `totals` | PlusEqualToMinusEqual | `$totals['late_days'] += $cell['late'] ? 1 : 0;` | `23fc5b2f3d714d9d` |
| 399 | `totals` | TernaryNegated | `$totals['late_days'] += $cell['late'] ? 1 : 0;` | `deac6ab9ff75cd28` |
| 400 | `totals` | DecrementInteger | `$totals['early_days'] += $cell['early'] ? 1 : 0;` | `5a3715a9b36886c2` |
| 400 | `totals` | DecrementInteger | `$totals['early_days'] += $cell['early'] ? 1 : 0;` | `c0534e129921e781` |
| 400 | `totals` | IncrementInteger | `$totals['early_days'] += $cell['early'] ? 1 : 0;` | `0cf958cf5c49c2ca` |
| 400 | `totals` | IncrementInteger | `$totals['early_days'] += $cell['early'] ? 1 : 0;` | `df50050fc3b3c904` |
| 400 | `totals` | PlusEqualToMinusEqual | `$totals['early_days'] += $cell['early'] ? 1 : 0;` | `3ded9cb18a88920a` |
| 400 | `totals` | TernaryNegated | `$totals['early_days'] += $cell['early'] ? 1 : 0;` | `12cef2b1ae1192ab` |
| 406 | `totals` | DecrementInteger | `$totals['leave_by_code'][$key] = ($totals['leave_by_code'][$key] ?? 0) + 1;` | `c7299e7bc8496ad3` |
| 406 | `totals` | DecrementInteger | `$totals['leave_by_code'][$key] = ($totals['leave_by_code'][$key] ?? 0) + 1;` | `f37f783ecc9e0b4a` |
| 406 | `totals` | IncrementInteger | `$totals['leave_by_code'][$key] = ($totals['leave_by_code'][$key] ?? 0) + 1;` | `5d86d5c1c2c5c94c` |
| 406 | `totals` | IncrementInteger | `$totals['leave_by_code'][$key] = ($totals['leave_by_code'][$key] ?? 0) + 1;` | `955b351b774b218d` |
| 406 | `totals` | PlusToMinus | `$totals['leave_by_code'][$key] = ($totals['leave_by_code'][$key] ?? 0) + 1;` | `477e873a439e6d17` |
| 453 | `consistent` | NotIdenticalToIdentical | `->filter(fn (AttendanceRecord $r): bool => $r->check_in !== null \|\| $r->check_out !== null);` | `ef0c102a1d33f361` |
| 458 | `consistent` | DecrementInteger | `$absentWithRecords += $cell['code'] === TimesheetCode::ABSENT && $attended->isNotEmpty() ? 1 : 0;` | `6f6ac1fa663bc625` |
| 458 | `consistent` | IncrementInteger | `$absentWithRecords += $cell['code'] === TimesheetCode::ABSENT && $attended->isNotEmpty() ? 1 : 0;` | `551da9d1b67ebe2f` |
| 458 | `consistent` | PlusEqualToMinusEqual | `$absentWithRecords += $cell['code'] === TimesheetCode::ABSENT && $attended->isNotEmpty() ? 1 : 0;` | `ceb89b9e2d059ba6` |
| 470 | `consistent` | BooleanAndToBooleanOr | `return $totals['scheduled_days'] === $workdays` | `442f04802ba1a64c` |
| 470 | `consistent` | BooleanAndToBooleanOr | `return $totals['scheduled_days'] === $workdays` | `94afbf2f62076514` |
| 470 | `consistent` | BooleanAndToBooleanOr | `return $totals['scheduled_days'] === $workdays` | `ca4df5085004bad2` |
| 470 | `consistent` | BooleanAndToBooleanOr | `return $totals['scheduled_days'] === $workdays` | `da2e6c52f0559f4d` |
| 470 | `consistent` | BooleanAndToBooleanOr | `return $totals['scheduled_days'] === $workdays` | `ddf7440b4ecd7942` |
| 494 | `exceptionsByEmployee` | IfNegated | `if ($current === null \|\| $this->rank($exception['type']) < $this->rank($current['type'])) {` | `885e992919ac8a1e` |
| 494 | `exceptionsByEmployee` | SmallerToGreaterOrEqual | `if ($current === null \|\| $this->rank($exception['type']) < $this->rank($current['type'])) {` | `8b0f1a24b13b8cdb` |
| 494 | `exceptionsByEmployee` | SmallerToSmallerOrEqual | `if ($current === null \|\| $this->rank($exception['type']) < $this->rank($current['type'])) {` | `2657ecad22ca8c66` |
| 506 | `rank` | DecrementInteger | `AttendanceReconciliation::TYPE_MISSED_PUNCH => 0,` | `e240638ef9ec68d3` |
| 506 | `rank` | IncrementInteger | `AttendanceReconciliation::TYPE_MISSED_PUNCH => 0,` | `83e6ff59f2d637f1` |
| 509 | `rank` | DecrementInteger | `default => 3,` | `fcd0235d13cea267` |
| 509 | `rank` | IncrementInteger | `default => 3,` | `23389528cfd74e2b` |

### `ExpectedDays` (days): 18

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 97 | `onDate` | DecrementInteger | `$holidaysByBranch[$branch ?? 0] ??= $this->holidays->getHolidayDates(` | `163dd45788ecba92` |
| 97 | `onDate` | IncrementInteger | `$holidaysByBranch[$branch ?? 0] ??= $this->holidays->getHolidayDates(` | `02e6ddab7ba84a42` |
| 106 | `onDate` | FalseToTrue | `$working[$employee->id] ?? false,` | `589d20920bb48ecf` |
| 107 | `onDate` | DecrementInteger | `isset($holidaysByBranch[$branch ?? 0][$day]),` | `714a58633b643ebb` |
| 107 | `onDate` | IncrementInteger | `isset($holidaysByBranch[$branch ?? 0][$day]),` | `89b2390869c2633c` |
| 142 | `between` | DecrementInteger | `$branch = $employee->branch_id ?? 0;` | `f4610afe84f10fba` |
| 142 | `between` | IncrementInteger | `$branch = $employee->branch_id ?? 0;` | `f6b6f36213234edc` |
| 201 | `leaveBetween` | BooleanOrToBooleanAnd | `if ($request->start_date === null \|\| $request->end_date === null) {` | `208191a5ca9aa9b5` |
| 205 | `leaveBetween` | InstanceOfToTrue | `$type = $request->leaveType instanceof LeaveType ? $request->leaveType : null;` | `f6c94da73298847a` |
| 209 | `leaveBetween` | IdenticalToNotIdentical | `'kind' => $type === null ? LeaveType::KIND_LEAVE : (string) $type->kind,` | `225b0a5a1dbb1331` |
| 209 | `leaveBetween` | TernaryNegated | `'kind' => $type === null ? LeaveType::KIND_LEAVE : (string) $type->kind,` | `d2197f52cc58a57a` |
| 210 | `leaveBetween` | NotIdenticalToIdentical | `'follows_art85' => $type !== null && $type->follows_art85,` | `d1a3fd6d5626ce07` |
| 212 | `leaveBetween` | DecrementFloat | `'half_day' => $startDay === $endDay && (float) $request->days < 1.0,` | `96d30dc0d4b27f16` |
| 212 | `leaveBetween` | IdenticalToNotIdentical | `'half_day' => $startDay === $endDay && (float) $request->days < 1.0,` | `111252a0457fd691` |
| 213 | `leaveBetween` | BooleanOrToBooleanAnd | `'is_paid' => $type === null \|\| $type->is_paid,` | `e0bf59dd15439a73` |
| 213 | `leaveBetween` | IdenticalToNotIdentical | `'is_paid' => $type === null \|\| $type->is_paid,` | `00f9e21f701f0e30` |
| 216 | `leaveBetween` | MaxToMin | `$cursor = Carbon::parse(max($startDay, $firstDay));` | `d88b7b265922d86c` |
| 217 | `leaveBetween` | MinToMax | `$end = Carbon::parse(min($endDay, $lastDay));` | `7b5df4eaf4c045e8` |

### `EthiopianCalendar` (calendar): 136

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 121 | `orthodoxEaster` | DecrementInteger | `$a = $gregorianYear % 4;` | `4cfcdef753c63080` |
| 121 | `orthodoxEaster` | IncrementInteger | `$a = $gregorianYear % 4;` | `926dc8fed4ffdde8` |
| 121 | `orthodoxEaster` | ModulusToMultiplication | `$a = $gregorianYear % 4;` | `0770047a5370022d` |
| 122 | `orthodoxEaster` | DecrementInteger | `$b = $gregorianYear % 7;` | `1b0395ae410746ee` |
| 122 | `orthodoxEaster` | IncrementInteger | `$b = $gregorianYear % 7;` | `b770a73a0d7ad58e` |
| 122 | `orthodoxEaster` | ModulusToMultiplication | `$b = $gregorianYear % 7;` | `096c8118c3b48463` |
| 123 | `orthodoxEaster` | DecrementInteger | `$c = $gregorianYear % 19;` | `a09c0894802b0c13` |
| 123 | `orthodoxEaster` | IncrementInteger | `$c = $gregorianYear % 19;` | `ec4613de95cb80f2` |
| 123 | `orthodoxEaster` | ModulusToMultiplication | `$c = $gregorianYear % 19;` | `b42d36e34dc09fa9` |
| 124 | `orthodoxEaster` | DecrementInteger | `$d = (19 * $c + 15) % 30;` | `1991b7eec7f3fddb` |
| 124 | `orthodoxEaster` | DecrementInteger | `$d = (19 * $c + 15) % 30;` | `53c696a94e572da8` |
| 124 | `orthodoxEaster` | DecrementInteger | `$d = (19 * $c + 15) % 30;` | `ec511033761d13f8` |
| 124 | `orthodoxEaster` | IncrementInteger | `$d = (19 * $c + 15) % 30;` | `1a6638f3fb1200fb` |
| 124 | `orthodoxEaster` | IncrementInteger | `$d = (19 * $c + 15) % 30;` | `615378c691bc8acd` |
| 124 | `orthodoxEaster` | IncrementInteger | `$d = (19 * $c + 15) % 30;` | `9c4aad5c1463a47e` |
| 124 | `orthodoxEaster` | ModulusToMultiplication | `$d = (19 * $c + 15) % 30;` | `52ece84a567b3359` |
| 124 | `orthodoxEaster` | MultiplicationToDivision | `$d = (19 * $c + 15) % 30;` | `4b9f5bf9d62f313f` |
| 124 | `orthodoxEaster` | PlusToMinus | `$d = (19 * $c + 15) % 30;` | `2768a67815ce92fc` |
| 125 | `orthodoxEaster` | DecrementInteger | `$e = (2 * $a + 4 * $b - $d + 34) % 7;` | `06039915da5f5459` |
| 125 | `orthodoxEaster` | DecrementInteger | `$e = (2 * $a + 4 * $b - $d + 34) % 7;` | `358dec0f57b6f1b4` |
| 125 | `orthodoxEaster` | DecrementInteger | `$e = (2 * $a + 4 * $b - $d + 34) % 7;` | `4d904721b06d972b` |
| 125 | `orthodoxEaster` | DecrementInteger | `$e = (2 * $a + 4 * $b - $d + 34) % 7;` | `9ef6779085093369` |
| 125 | `orthodoxEaster` | IncrementInteger | `$e = (2 * $a + 4 * $b - $d + 34) % 7;` | `22df5eb1f4118c64` |
| 125 | `orthodoxEaster` | IncrementInteger | `$e = (2 * $a + 4 * $b - $d + 34) % 7;` | `27ea0ef18cee1f89` |
| 125 | `orthodoxEaster` | IncrementInteger | `$e = (2 * $a + 4 * $b - $d + 34) % 7;` | `b1743644fc58a94e` |
| 125 | `orthodoxEaster` | IncrementInteger | `$e = (2 * $a + 4 * $b - $d + 34) % 7;` | `f5abd62383f19fd0` |
| 125 | `orthodoxEaster` | MinusToPlus | `$e = (2 * $a + 4 * $b - $d + 34) % 7;` | `c844e5f7ff33008f` |
| 125 | `orthodoxEaster` | ModulusToMultiplication | `$e = (2 * $a + 4 * $b - $d + 34) % 7;` | `a3678f32e8417a82` |
| 125 | `orthodoxEaster` | MultiplicationToDivision | `$e = (2 * $a + 4 * $b - $d + 34) % 7;` | `726d9951fa266890` |
| 125 | `orthodoxEaster` | PlusToMinus | `$e = (2 * $a + 4 * $b - $d + 34) % 7;` | `5b5ca49b93723429` |
| 125 | `orthodoxEaster` | PlusToMinus | `$e = (2 * $a + 4 * $b - $d + 34) % 7;` | `cf202069b0a99525` |
| 127 | `orthodoxEaster` | DecrementInteger | `$julianMonth = intdiv($d + $e + 114, 31);` | `2e54980dc738ca8c` |
| 127 | `orthodoxEaster` | DecrementInteger | `$julianMonth = intdiv($d + $e + 114, 31);` | `61dd36f66cc37126` |
| 127 | `orthodoxEaster` | IncrementInteger | `$julianMonth = intdiv($d + $e + 114, 31);` | `3e3b3b49a863f8aa` |
| 127 | `orthodoxEaster` | IncrementInteger | `$julianMonth = intdiv($d + $e + 114, 31);` | `5aac067873eb070d` |
| 127 | `orthodoxEaster` | PlusToMinus | `$julianMonth = intdiv($d + $e + 114, 31);` | `071c3f298077b9bc` |
| 127 | `orthodoxEaster` | PlusToMinus | `$julianMonth = intdiv($d + $e + 114, 31);` | `9b95fdb6f05091af` |
| 128 | `orthodoxEaster` | DecrementInteger | `$julianDay = (($d + $e + 114) % 31) + 1;` | `30adddf90b4cb190` |
| 128 | `orthodoxEaster` | DecrementInteger | `$julianDay = (($d + $e + 114) % 31) + 1;` | `421a34b5af5f8516` |
| 128 | `orthodoxEaster` | DecrementInteger | `$julianDay = (($d + $e + 114) % 31) + 1;` | `53cb6c7fda310bc7` |
| 128 | `orthodoxEaster` | IncrementInteger | `$julianDay = (($d + $e + 114) % 31) + 1;` | `14f407aa705220e0` |
| 128 | `orthodoxEaster` | IncrementInteger | `$julianDay = (($d + $e + 114) % 31) + 1;` | `2253e4a60bc0b379` |
| 128 | `orthodoxEaster` | IncrementInteger | `$julianDay = (($d + $e + 114) % 31) + 1;` | `dfb4667029858781` |
| 128 | `orthodoxEaster` | ModulusToMultiplication | `$julianDay = (($d + $e + 114) % 31) + 1;` | `2a4ff373030bffcd` |
| 128 | `orthodoxEaster` | PlusToMinus | `$julianDay = (($d + $e + 114) % 31) + 1;` | `47cdd66b006eba0f` |
| 128 | `orthodoxEaster` | PlusToMinus | `$julianDay = (($d + $e + 114) % 31) + 1;` | `53bcf06c905b9b2d` |
| 128 | `orthodoxEaster` | PlusToMinus | `$julianDay = (($d + $e + 114) % 31) + 1;` | `d75b1e65f0724635` |
| 134 | `orthodoxEaster` | IncrementInteger | `return Carbon::create($gy, $gm, $gd, 0, 0, 0, 'UTC');` | `352da733c7167489` |
| 134 | `orthodoxEaster` | IncrementInteger | `return Carbon::create($gy, $gm, $gd, 0, 0, 0, 'UTC');` | `78cfc6b15ea2be4e` |
| 134 | `orthodoxEaster` | IncrementInteger | `return Carbon::create($gy, $gm, $gd, 0, 0, 0, 'UTC');` | `7bf68168be083265` |
| 140 | `orthodoxGoodFriday` | DecrementInteger | `return $this->orthodoxEaster($gregorianYear)->subDays(2);` | `439aa54b17a4c3f5` |
| 140 | `orthodoxGoodFriday` | IncrementInteger | `return $this->orthodoxEaster($gregorianYear)->subDays(2);` | `52e8db05177a021f` |
| 156 | `hijriToGregorian` | IncrementInteger | `return Carbon::create($gy, $gm, $gd, 0, 0, 0, 'UTC');` | `2c050102e6be9528` |
| 156 | `hijriToGregorian` | IncrementInteger | `return Carbon::create($gy, $gm, $gd, 0, 0, 0, 'UTC');` | `6df781fbb80dcf33` |
| 156 | `hijriToGregorian` | IncrementInteger | `return Carbon::create($gy, $gm, $gd, 0, 0, 0, 'UTC');` | `99d2fdb3aae6cf69` |
| 169 | `hijriYearsOverlapping` | DecrementFloat | `$approx = (int) floor(($gregorianYear - 622) * 1.030684) + 1;` | `72f2ccb4e4517c57` |
| 169 | `hijriYearsOverlapping` | DecrementInteger | `$approx = (int) floor(($gregorianYear - 622) * 1.030684) + 1;` | `14c57259ae457cd9` |
| 169 | `hijriYearsOverlapping` | DecrementInteger | `$approx = (int) floor(($gregorianYear - 622) * 1.030684) + 1;` | `b58a55b048b830f0` |
| 169 | `hijriYearsOverlapping` | FloorToCiel | `$approx = (int) floor(($gregorianYear - 622) * 1.030684) + 1;` | `2380fad453d23837` |
| 169 | `hijriYearsOverlapping` | FloorToRound | `$approx = (int) floor(($gregorianYear - 622) * 1.030684) + 1;` | `816adeb9010b3f6b` |
| 169 | `hijriYearsOverlapping` | IncrementFloat | `$approx = (int) floor(($gregorianYear - 622) * 1.030684) + 1;` | `17686eb223ddb7cd` |
| 169 | `hijriYearsOverlapping` | IncrementInteger | `$approx = (int) floor(($gregorianYear - 622) * 1.030684) + 1;` | `53db3fa5ba52b155` |
| 169 | `hijriYearsOverlapping` | IncrementInteger | `$approx = (int) floor(($gregorianYear - 622) * 1.030684) + 1;` | `9708f4ad44b302a9` |
| 169 | `hijriYearsOverlapping` | MinusToPlus | `$approx = (int) floor(($gregorianYear - 622) * 1.030684) + 1;` | `f313b4c501ca62e9` |
| 169 | `hijriYearsOverlapping` | MultiplicationToDivision | `$approx = (int) floor(($gregorianYear - 622) * 1.030684) + 1;` | `3c6ebef50bfe8179` |
| 169 | `hijriYearsOverlapping` | PlusToMinus | `$approx = (int) floor(($gregorianYear - 622) * 1.030684) + 1;` | `a86a16207a81dbe1` |
| 172 | `hijriYearsOverlapping` | DecrementInteger | `foreach ([$approx - 1, $approx, $approx + 1] as $hy) {` | `6777f3a01ae52380` |
| 172 | `hijriYearsOverlapping` | DecrementInteger | `foreach ([$approx - 1, $approx, $approx + 1] as $hy) {` | `80464605b9c8f919` |
| 172 | `hijriYearsOverlapping` | IncrementInteger | `foreach ([$approx - 1, $approx, $approx + 1] as $hy) {` | `4b8e7a0c120dcc40` |
| 172 | `hijriYearsOverlapping` | IncrementInteger | `foreach ([$approx - 1, $approx, $approx + 1] as $hy) {` | `951827a6301316fa` |
| 172 | `hijriYearsOverlapping` | MinusToPlus | `foreach ([$approx - 1, $approx, $approx + 1] as $hy) {` | `cc36ec11e36b7bdc` |
| 172 | `hijriYearsOverlapping` | PlusToMinus | `foreach ([$approx - 1, $approx, $approx + 1] as $hy) {` | `df60fcf7fb11e70d` |
| 173 | `hijriYearsOverlapping` | DecrementInteger | `if ($hy < 1) {` | `3ff5e5fc02cd28b9` |
| 173 | `hijriYearsOverlapping` | IfNegated | `if ($hy < 1) {` | `cb1b74f48d074409` |
| 173 | `hijriYearsOverlapping` | IncrementInteger | `if ($hy < 1) {` | `0cd3b58c05a0905e` |
| 173 | `hijriYearsOverlapping` | SmallerToGreaterOrEqual | `if ($hy < 1) {` | `d1ab62c9a1e95755` |
| 173 | `hijriYearsOverlapping` | SmallerToSmallerOrEqual | `if ($hy < 1) {` | `309db98cca4a4d59` |
| 177 | `hijriYearsOverlapping` | IdenticalToNotIdentical | `if ($this->hijriToGregorian($hy, $hijriMonth, $hijriDay)->year === $gregorianYear) {` | `cfdf4d032f0935f4` |
| 177 | `hijriYearsOverlapping` | IfNegated | `if ($this->hijriToGregorian($hy, $hijriMonth, $hijriDay)->year === $gregorianYear) {` | `167023ec721a1725` |
| 188 | `julianToJdn` | DecrementInteger | `$a = intdiv(14 - $month, 12);` | `36735fc111cdfd21` |
| 188 | `julianToJdn` | DecrementInteger | `$a = intdiv(14 - $month, 12);` | `867368776041e1e8` |
| 188 | `julianToJdn` | IncrementInteger | `$a = intdiv(14 - $month, 12);` | `20af0c6d883b38f1` |
| 188 | `julianToJdn` | IncrementInteger | `$a = intdiv(14 - $month, 12);` | `a294ac6b7ac5d7ea` |
| 188 | `julianToJdn` | MinusToPlus | `$a = intdiv(14 - $month, 12);` | `daada0d2c8e15eda` |
| 189 | `julianToJdn` | DecrementInteger | `$y = $year + 4800 - $a;` | `a6e9896f8a374bd8` |
| 189 | `julianToJdn` | IncrementInteger | `$y = $year + 4800 - $a;` | `b04ac78509b92bf9` |
| 189 | `julianToJdn` | MinusToPlus | `$y = $year + 4800 - $a;` | `9bdd7086a80685b3` |
| 190 | `julianToJdn` | DecrementInteger | `$m = $month + 12 * $a - 3;` | `9724ebd6bbf22506` |
| 190 | `julianToJdn` | DecrementInteger | `$m = $month + 12 * $a - 3;` | `c184399defc21f77` |
| 190 | `julianToJdn` | IncrementInteger | `$m = $month + 12 * $a - 3;` | `1c4fb1f385b5fe7b` |
| 190 | `julianToJdn` | IncrementInteger | `$m = $month + 12 * $a - 3;` | `790177f15d173468` |
| 190 | `julianToJdn` | MinusToPlus | `$m = $month + 12 * $a - 3;` | `30c5dbfea49a2b1b` |
| 190 | `julianToJdn` | PlusToMinus | `$m = $month + 12 * $a - 3;` | `6ad9a656ef74b7c8` |
| 192 | `julianToJdn` | MinusToPlus | `return $day` | `1678c4981d9cc495` |
| 192 | `julianToJdn` | PlusToMinus | `return $day` | `413e229d12432916` |
| 192 | `julianToJdn` | PlusToMinus | `return $day` | `870dcefa65b80eea` |
| 193 | `julianToJdn` | DecrementInteger | `+ intdiv(153 * $m + 2, 5)` | `29f44cf360e1e2ec` |
| 193 | `julianToJdn` | DecrementInteger | `+ intdiv(153 * $m + 2, 5)` | `4a8245058e0f64f8` |
| 193 | `julianToJdn` | DecrementInteger | `+ intdiv(153 * $m + 2, 5)` | `8bcdc2f57119d7e7` |
| 193 | `julianToJdn` | IncrementInteger | `+ intdiv(153 * $m + 2, 5)` | `37dce072ab5a43a7` |
| 193 | `julianToJdn` | IncrementInteger | `+ intdiv(153 * $m + 2, 5)` | `8919d9214bd81a47` |
| 193 | `julianToJdn` | IncrementInteger | `+ intdiv(153 * $m + 2, 5)` | `e4f8f0265634d6fd` |
| 193 | `julianToJdn` | MultiplicationToDivision | `+ intdiv(153 * $m + 2, 5)` | `bb14e22abe60515e` |
| 193 | `julianToJdn` | PlusToMinus | `+ intdiv(153 * $m + 2, 5)` | `3a6c4071d4e3c1bb` |
| 194 | `julianToJdn` | DecrementInteger | `+ 365 * $y` | `c502b9f6a74c0a14` |
| 194 | `julianToJdn` | IncrementInteger | `+ 365 * $y` | `a8f94eba31a8fc40` |
| 195 | `julianToJdn` | DecrementInteger | `+ intdiv($y, 4)` | `8b6f0b124224e24e` |
| 195 | `julianToJdn` | IncrementInteger | `+ intdiv($y, 4)` | `f82e7758820b73c5` |
| 196 | `julianToJdn` | DecrementInteger | `- 32083;` | `cc6a7a6f1c6c6ded` |
| 196 | `julianToJdn` | IncrementInteger | `- 32083;` | `100579d42c3cbc9e` |
| 202 | `hijriToJdn` | MinusToPlus | `return $day` | `7453afcf9b14b95b` |
| 202 | `hijriToJdn` | PlusToMinus | `return $day` | `83722c1fa77c7b5a` |
| 202 | `hijriToJdn` | PlusToMinus | `return $day` | `b7aad356777283c4` |
| 202 | `hijriToJdn` | PlusToMinus | `return $day` | `d233c97acf7def14` |
| 203 | `hijriToJdn` | CeilToRound | `+ (int) ceil(29.5 * ($month - 1))` | `2bc3885deccd1705` |
| 203 | `hijriToJdn` | DecrementFloat | `+ (int) ceil(29.5 * ($month - 1))` | `9d954641c5ca3d04` |
| 203 | `hijriToJdn` | DecrementInteger | `+ (int) ceil(29.5 * ($month - 1))` | `95b976f31b260bf0` |
| 203 | `hijriToJdn` | IncrementFloat | `+ (int) ceil(29.5 * ($month - 1))` | `0ad43a7538145e25` |
| 203 | `hijriToJdn` | IncrementInteger | `+ (int) ceil(29.5 * ($month - 1))` | `0a987b2611e961af` |
| 203 | `hijriToJdn` | MinusToPlus | `+ (int) ceil(29.5 * ($month - 1))` | `a7baf2e2b65925c0` |
| 204 | `hijriToJdn` | DecrementInteger | `+ ($year - 1) * 354` | `8301256ac66d986d` |
| 204 | `hijriToJdn` | DecrementInteger | `+ ($year - 1) * 354` | `8bbcd35687531e4b` |
| 204 | `hijriToJdn` | IncrementInteger | `+ ($year - 1) * 354` | `34522a41d9391b1e` |
| 204 | `hijriToJdn` | IncrementInteger | `+ ($year - 1) * 354` | `524b0a5e7cb17067` |
| 204 | `hijriToJdn` | MinusToPlus | `+ ($year - 1) * 354` | `f5fcfd5fb85bde47` |
| 205 | `hijriToJdn` | DecrementInteger | `+ intdiv(3 + 11 * $year, 30)` | `025b96ff39585e72` |
| 205 | `hijriToJdn` | DecrementInteger | `+ intdiv(3 + 11 * $year, 30)` | `1edbcfc716abe80f` |
| 205 | `hijriToJdn` | DecrementInteger | `+ intdiv(3 + 11 * $year, 30)` | `35fceb791e3369bb` |
| 205 | `hijriToJdn` | IncrementInteger | `+ intdiv(3 + 11 * $year, 30)` | `4c2c5b19bb2829a8` |
| 205 | `hijriToJdn` | IncrementInteger | `+ intdiv(3 + 11 * $year, 30)` | `b4d757b55631c0f9` |
| 205 | `hijriToJdn` | IncrementInteger | `+ intdiv(3 + 11 * $year, 30)` | `f9baa7583841a783` |
| 205 | `hijriToJdn` | PlusToMinus | `+ intdiv(3 + 11 * $year, 30)` | `21ebe3c396ed3df8` |
| 206 | `hijriToJdn` | IncrementInteger | `+ 1_948_440` | `c2c702538b28617a` |
| 207 | `hijriToJdn` | DecrementInteger | `- 1;` | `467bb0e359f1e871` |
| 293 | `assertValidEthiopianDate` | BooleanOrToBooleanAnd | `if ($day < 1 \|\| $day > $maxDay) {` | `cd0e773a87712274` |
| 293 | `assertValidEthiopianDate` | DecrementInteger | `if ($day < 1 \|\| $day > $maxDay) {` | `77a43db8c6624d94` |

### `LeaveBalanceService` (leave): 42

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 28 | `yearlyEntitlement` | BooleanAndToBooleanOr | `if ($every > 0 && $extra > 0 && $employee->hire_date !== null && $employee->hire_date->lt($asOf)) {` | `fe2cf4603f513ff2` |
| 28 | `yearlyEntitlement` | DecrementInteger | `if ($every > 0 && $extra > 0 && $employee->hire_date !== null && $employee->hire_date->lt($asOf)) {` | `509fa2277f57570f` |
| 28 | `yearlyEntitlement` | DecrementInteger | `if ($every > 0 && $extra > 0 && $employee->hire_date !== null && $employee->hire_date->lt($asOf)) {` | `e482cc1b86707ced` |
| 28 | `yearlyEntitlement` | GreaterToGreaterOrEqual | `if ($every > 0 && $extra > 0 && $employee->hire_date !== null && $employee->hire_date->lt($asOf)) {` | `30b4a022e2cf82d0` |
| 28 | `yearlyEntitlement` | GreaterToGreaterOrEqual | `if ($every > 0 && $extra > 0 && $employee->hire_date !== null && $employee->hire_date->lt($asOf)) {` | `b0c9c64a7c22e55a` |
| 28 | `yearlyEntitlement` | GreaterToSmallerOrEqual | `if ($every > 0 && $extra > 0 && $employee->hire_date !== null && $employee->hire_date->lt($asOf)) {` | `0debfa10dd6f7955` |
| 28 | `yearlyEntitlement` | GreaterToSmallerOrEqual | `if ($every > 0 && $extra > 0 && $employee->hire_date !== null && $employee->hire_date->lt($asOf)) {` | `6fcf026bb4d453b8` |
| 28 | `yearlyEntitlement` | IncrementInteger | `if ($every > 0 && $extra > 0 && $employee->hire_date !== null && $employee->hire_date->lt($asOf)) {` | `52f290aa372285c0` |
| 28 | `yearlyEntitlement` | IncrementInteger | `if ($every > 0 && $extra > 0 && $employee->hire_date !== null && $employee->hire_date->lt($asOf)) {` | `ad19084a0b250d0e` |
| 30 | `yearlyEntitlement` | MultiplicationToDivision | `$days += intdiv($completedYears, $every) * $extra;` | `92bfd8a84a745c65` |
| 30 | `yearlyEntitlement` | PlusEqualToMinusEqual | `$days += intdiv($completedYears, $every) * $extra;` | `5d7f0c893b25a2da` |
| 60 | `monthsEmployed` | IfNegated | `if ($left < $year) {` | `69347d507bfda100` |
| 60 | `monthsEmployed` | SmallerToGreaterOrEqual | `if ($left < $year) {` | `be0b42269dfb56d8` |
| 60 | `monthsEmployed` | SmallerToSmallerOrEqual | `if ($left < $year) {` | `98e4176361a453c2` |
| 61 | `monthsEmployed` | DecrementInteger | `return 0;` | `e073c34ec2712b99` |
| 61 | `monthsEmployed` | IncrementInteger | `return 0;` | `b812d59114e2f440` |
| 68 | `monthsEmployed` | DecrementInteger | `return max(0, $last - $first + 1);` | `a94445737ee0e652` |
| 68 | `monthsEmployed` | IncrementInteger | `return max(0, $last - $first + 1);` | `815bbb340bc68348` |
| 75 | `getOrCreateBalance` | DecrementInteger | `? 0` | `5e1bec000c3df6c1` |
| 75 | `getOrCreateBalance` | IncrementInteger | `? 0` | `2d5df3f6d326bfd6` |
| 87 | `getOrCreateBalance` | DecrementInteger | `'used_days' => 0,` | `1521c10d03c20c4a` |
| 87 | `getOrCreateBalance` | IncrementInteger | `'used_days' => 0,` | `04066eab0b5b42d3` |
| 88 | `getOrCreateBalance` | DecrementInteger | `'carried_days' => 0,` | `39c74ca7caaf2f54` |
| 88 | `getOrCreateBalance` | IncrementInteger | `'carried_days' => 0,` | `8c8a6b7dd51c3b1d` |
| 89 | `getOrCreateBalance` | DecrementInteger | `'pending_days' => 0,` | `c802f6627734c07d` |
| 89 | `getOrCreateBalance` | IncrementInteger | `'pending_days' => 0,` | `c0bc1423420a7e98` |
| 105 | `accrueMonthly` | DecrementInteger | `$accrued = 0;` | `3fcfe9e8b7dad8e1` |
| 105 | `accrueMonthly` | IncrementInteger | `$accrued = 0;` | `411f59b4841ef725` |
| 131 | `accrueMonthly` | DecrementInteger | `if ($months === 0) {` | `41f5239b3ba53eb3` |
| 135 | `accrueMonthly` | IncrementInteger | `$targetEntitled = round($this->yearlyEntitlement($employee, $leaveType, $asOf) * $months / 12, 1);` | `8e3210058df78831` |
| 152 | `accrueMonthly` | DecrementInteger | `if ($credited > 0) {` | `e40d101f02d934fb` |
| 152 | `accrueMonthly` | GreaterToGreaterOrEqual | `if ($credited > 0) {` | `2c97de44f23ce163` |
| 152 | `accrueMonthly` | GreaterToSmallerOrEqual | `if ($credited > 0) {` | `cbee7246205aede0` |
| 152 | `accrueMonthly` | IfNegated | `if ($credited > 0) {` | `dce53c7855eee115` |
| 152 | `accrueMonthly` | IncrementInteger | `if ($credited > 0) {` | `5ad853a4e85d4e45` |
| 153 | `accrueMonthly` | PostIncrementToPostDecrement | `$accrued++;` | `1a61664de4132547` |
| 173 | `carryForward` | DecrementInteger | `$carried = 0;` | `8462139bfe5be13b` |
| 173 | `carryForward` | IncrementInteger | `$carried = 0;` | `a8391ebb1e73631b` |
| 187 | `carryForward` | DecrementInteger | `if ($remaining <= 0) {` | `083d70b3cee276c3` |
| 187 | `carryForward` | IncrementInteger | `if ($remaining <= 0) {` | `41b7ee8d4978ad0f` |
| 187 | `carryForward` | SmallerOrEqualToSmaller | `if ($remaining <= 0) {` | `59cf2760611fbf60` |
| 208 | `carryForward` | PostIncrementToPostDecrement | `$carried++;` | `4cb033805de39d18` |

### `SickLeaveTiers` (leave): 14

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 78 | `tiersOf` | BooleanOrToBooleanAnd | `if ($periodEnd === null \|\| $date > $periodEnd) {` | `38943ad5ac97efb8` |
| 78 | `tiersOf` | GreaterToGreaterOrEqual | `if ($periodEnd === null \|\| $date > $periodEnd) {` | `0a465d7fe76f25be` |
| 168 | `inPeriod` | GreaterToGreaterOrEqual | `if ($date < $first \|\| $date > $last) {` | `b7aa3e4a0ed0b5a5` |
| 195 | `shape` | DecrementInteger | `'full_months' => (int) ($tiers['full_months'] ?? 0),` | `7aeb50f87a5f7d41` |
| 195 | `shape` | IncrementInteger | `'full_months' => (int) ($tiers['full_months'] ?? 0),` | `426972dbc75f1fa4` |
| 196 | `shape` | DecrementInteger | `'half_months' => (int) ($tiers['half_months'] ?? 0),` | `9ea325e36875f73d` |
| 196 | `shape` | IncrementInteger | `'half_months' => (int) ($tiers['half_months'] ?? 0),` | `ed0babb1f89e2911` |
| 197 | `shape` | DecrementInteger | `'unpaid_months' => (int) ($tiers['unpaid_months'] ?? 0),` | `f1340079bf0481ef` |
| 197 | `shape` | IncrementInteger | `'unpaid_months' => (int) ($tiers['unpaid_months'] ?? 0),` | `1c82216653113358` |
| 211 | `tierFor` | MultiplicationToDivision | `$unpaid = $half + $shape['unpaid_months'] * $monthDays;` | `7ece981c8488959f` |
| 211 | `tierFor` | PlusToMinus | `$unpaid = $half + $shape['unpaid_months'] * $monthDays;` | `56541b8822f1aa6c` |
| 216 | `tierFor` | SmallerOrEqualToGreater | `$n <= $unpaid => self::UNPAID,` | `dc6062826da9d00e` |
| 216 | `tierFor` | SmallerOrEqualToSmaller | `$n <= $unpaid => self::UNPAID,` | `0b6603523ce724d5` |
| 268 | `requestsOf` | TernaryNegated | `->whereIn('status', $withPending ? [LeaveStatus::APPROVED, LeaveStatus::PENDING] : [LeaveStatus::APPROVED])` | `1f657fd120e74feb` |

### `LeaveYear` (leave): 3

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 62 | `forTenant` | TernaryNegated | `return self::of(is_string($kind) ? $kind : self::DEFAULT, (string) ($tenant?->timezone ?: 'Africa/Addis_Ababa'));` | `46dc41fa5d21957a` |
| 118 | `monthEnds` | IncrementInteger | `return Carbon::create($year, $month, 1)->endOfMonth()->startOfDay();` | `2e9e923e45131293` |
| 121 | `monthEnds` | DecrementInteger | `return $month >= 12` | `ca99d9a25d3ab715` |

### `LeaveDayCalculator` (leave): 2

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 63 | `chargedDates` | InstanceOfToTrue | `->map(fn ($d) => $d instanceof Carbon ? $d->format('Y-m-d') : (string) $d)` | `186fdb0e90d28118` |
| 78 | `chargedDates` | FalseToTrue | `: ($scheduled[$date->format('Y-m-d')] ?? false);` | `22d1a6342f8df9b9` |

### `ShiftMatcher` (shifts): 14

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 117 | `rotationRestDaysBetween` | IdenticalToNotIdentical | `if ($first === null) {` | `f076cf5d0dd6cb83` |
| 117 | `rotationRestDaysBetween` | IfNegated | `if ($first === null) {` | `005df78cd1afe1aa` |
| 124 | `rotationRestDaysBetween` | BooleanAndToBooleanOr | `if ($defaultRotation === null && $candidates->every(fn (ShiftAssignment $a): bool => ! $a->isRotation())) {` | `3403ebb216fa799c` |
| 124 | `rotationRestDaysBetween` | IdenticalToNotIdentical | `if ($defaultRotation === null && $candidates->every(fn (ShiftAssignment $a): bool => ! $a->isRotation())) {` | `32e94fa0fedb7f48` |
| 124 | `rotationRestDaysBetween` | IfNegated | `if ($defaultRotation === null && $candidates->every(fn (ShiftAssignment $a): bool => ! $a->isRotation())) {` | `94a792836e6ee0cf` |
| 124 | `rotationRestDaysBetween` | RemoveNot | `if ($defaultRotation === null && $candidates->every(fn (ShiftAssignment $a): bool => ! $a->isRotation())) {` | `fd5af21be3b7aa38` |
| 276 | `shiftsBetween` | IdenticalToNotIdentical | `if ($first === null) {` | `6c824d2a86a771f9` |
| 276 | `shiftsBetween` | IfNegated | `if ($first === null) {` | `2a6df77307863f96` |
| 314 | `shiftOn` | TernaryNegated | `return $shift !== null && $shift->isWorkingDay($date) ? $shift : null;` | `1a40a84a57aca961` |
| 317 | `shiftOn` | IfNegated | `if ($assignment->isRotation()) {` | `5a172f7ba857df27` |
| 323 | `shiftOn` | BooleanAndToBooleanOr | `return $shift !== null && $shift->isWorkingDay($date) ? $shift : null;` | `b53c439f7fddd280` |
| 323 | `shiftOn` | NotIdenticalToIdentical | `return $shift !== null && $shift->isWorkingDay($date) ? $shift : null;` | `7815b6217ce67026` |
| 323 | `shiftOn` | TernaryNegated | `return $shift !== null && $shift->isWorkingDay($date) ? $shift : null;` | `72051785d202b3c1` |
| 430 | `rotationShift` | BooleanOrToBooleanAnd | `if ($rotation === null \|\| $anchor === null) {` | `61f21befe58df3b3` |

### `ShiftRotationResolver` (shifts): 6

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 44 | `offsetFor` | DecrementInteger | `if ($cycle < 1) {` | `2769d95e0576caa2` |
| 44 | `offsetFor` | IncrementInteger | `if ($cycle < 1) {` | `de5b923bd7410aec` |
| 44 | `offsetFor` | SmallerToSmallerOrEqual | `if ($cycle < 1) {` | `78d403c4770e7899` |
| 56 | `offsetFor` | FalseToTrue | `$days = (int) round($from->diffInDays($to, false));` | `48be12c06d04cda0` |
| 56 | `offsetFor` | RoundToCeil | `$days = (int) round($from->diffInDays($to, false));` | `2c6732ce5e1d5791` |
| 56 | `offsetFor` | RoundToFloor | `$days = (int) round($from->diffInDays($to, false));` | `d3c4824e7c6e96d9` |

### `Shift` (shifts): 4

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 103 | `scheduledMinutesOn` | DecrementInteger | `return max(0, (int) $start->diffInMinutes($end) - (int) $this->break_minutes);` | `047e77a8a23f5aad` |
| 103 | `scheduledMinutesOn` | IncrementInteger | `return max(0, (int) $start->diffInMinutes($end) - (int) $this->break_minutes);` | `9cc377625aa4ce7a` |
| 103 | `scheduledMinutesOn` | MaxToMin | `return max(0, (int) $start->diffInMinutes($end) - (int) $this->break_minutes);` | `158d58c51e1ef141` |
| 103 | `scheduledMinutesOn` | MinusToPlus | `return max(0, (int) $start->diffInMinutes($end) - (int) $this->break_minutes);` | `1c49d63d484448ec` |

### `ShiftRotationStep` (shifts): 0

None.

### `AttendanceRecord` (overtime): 0

None.

### `PayrollEngine` (payroll-engine): 171

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 125 | `begin` | IfNegated | `if ($idempotencyKey) {` | `0e985cbfc2e4a27f` |
| 218 | `computeEntries` | FalseToTrue | `$paused = false;` | `2709262951292b98` |
| 222 | `computeEntries` | NotIdenticalToIdentical | `->when($done !== [], fn ($query) => $query->whereNotIn('employees.id', $done))` | `6ccd2f1a32f71315` |
| 228 | `computeEntries` | DecrementInteger | `->with(['contracts' => fn ($q) => $q->where('salary_cents', '>', 0), 'salaryHistory'])` | `61308faa71f62017` |
| 228 | `computeEntries` | IncrementInteger | `->with(['contracts' => fn ($q) => $q->where('salary_cents', '>', 0), 'salaryHistory'])` | `bc4f918f65817b0f` |
| 229 | `computeEntries` | DecrementInteger | `->chunkById(100, function ($employees) use (` | `e8f2a4a0c96fb052` |
| 229 | `computeEntries` | IncrementInteger | `->chunkById(100, function ($employees) use (` | `ad574c6a661c40a1` |
| 278 | `computeEntries` | DecrementInteger | `}, 3);` | `7e96dd4e6b41edbb` |
| 278 | `computeEntries` | IncrementInteger | `}, 3);` | `ece1b3d1e29b5a83` |
| 292 | `computeEntries` | BooleanAndToBooleanOr | `if ($deadline !== null && microtime(true) >= $deadline) {` | `e96474703b3ffd50` |
| 292 | `computeEntries` | GreaterOrEqualToGreater | `if ($deadline !== null && microtime(true) >= $deadline) {` | `c4116280d8c2a9b5` |
| 292 | `computeEntries` | GreaterOrEqualToSmaller | `if ($deadline !== null && microtime(true) >= $deadline) {` | `972ab18e55277033` |
| 292 | `computeEntries` | IfNegated | `if ($deadline !== null && microtime(true) >= $deadline) {` | `22ace9026be525b6` |
| 292 | `computeEntries` | NotIdenticalToIdentical | `if ($deadline !== null && microtime(true) >= $deadline) {` | `9e58da7702f9f174` |
| 292 | `computeEntries` | TrueToFalse | `if ($deadline !== null && microtime(true) >= $deadline) {` | `a4b452359a10864b` |
| 298 | `computeEntries` | TrueToFalse | `return true;` | `fa934f7bed8ea3ca` |
| 312 | `computeEntries` | BooleanAndToBooleanOr | `if ($paused && $this->payableEmployees($tenantId, $periodStart, $periodEnd)` | `13c676bceed8cbe0` |
| 333 | `computeEntries` | DecrementInteger | `$entries = (int) ($totals->entries ?? 0);` | `62eb706ddd25b2a4` |
| 333 | `computeEntries` | IncrementInteger | `$entries = (int) ($totals->entries ?? 0);` | `985db180fe521d26` |
| 338 | `computeEntries` | DecrementInteger | `'skipped_no_salary' => max(0, $this->payableEmployees($tenantId, $periodStart, $periodEnd)->count() - $entries),` | `1b03da6d135374bf` |
| 339 | `computeEntries` | DecrementInteger | `'gross_total_cents' => (int) ($totals->gross ?? 0),` | `f8e3fd736540dd0e` |
| 339 | `computeEntries` | IncrementInteger | `'gross_total_cents' => (int) ($totals->gross ?? 0),` | `cd788da4c254bcb2` |
| 340 | `computeEntries` | IncrementInteger | `'net_total_cents' => (int) ($totals->net ?? 0),` | `431bb6a2c9d87af1` |
| 341 | `computeEntries` | DecrementInteger | `'tax_total_cents' => (int) ($totals->tax ?? 0),` | `f72d0309711fa171` |
| 341 | `computeEntries` | IncrementInteger | `'tax_total_cents' => (int) ($totals->tax ?? 0),` | `6b2eefc37e0025df` |
| 344 | `computeEntries` | TrueToFalse | `return true;` | `3fa369ce58ad205f` |
| 345 | `computeEntries` | DecrementInteger | `}, 3);` | `96a1b0a72a1f59dc` |
| 345 | `computeEntries` | IncrementInteger | `}, 3);` | `d11d8c3a4067d41c` |
| 347 | `computeEntries` | TernaryNegated | `return new PayrollEntriesResult($completedHere ? $run->refresh() : ($run->fresh() ?? $run), $completedHere);` | `1358e2853f9d5126` |
| 394 | `preview` | DecrementInteger | `->with(['contracts' => fn ($q) => $q->where('salary_cents', '>', 0), 'salaryHistory'])` | `0d80560e6239579f` |
| 394 | `preview` | IncrementInteger | `->with(['contracts' => fn ($q) => $q->where('salary_cents', '>', 0), 'salaryHistory'])` | `22d7b4bb074f66aa` |
| 396 | `preview` | DecrementInteger | `->limit($limit + 1)` | `a1855d1bf458be2c` |
| 396 | `preview` | IncrementInteger | `->limit($limit + 1)` | `57bbc607b1b9743e` |
| 396 | `preview` | PlusToMinus | `->limit($limit + 1)` | `d9c389cccdfacb1f` |
| 399 | `preview` | GreaterToGreaterOrEqual | `$more = $employees->count() > $limit;` | `fa18076c6cd30f8c` |
| 399 | `preview` | GreaterToSmallerOrEqual | `$more = $employees->count() > $limit;` | `8812c00b33e49bb7` |
| 411 | `preview` | DecrementInteger | `if ($deadline !== null && microtime(true) >= $deadline && $index < min($limit, $employees->count()) - 1) {` | `353273dfac470266` |
| 411 | `preview` | GreaterOrEqualToGreater | `if ($deadline !== null && microtime(true) >= $deadline && $index < min($limit, $employees->count()) - 1) {` | `34be59e3e525abb5` |
| 411 | `preview` | GreaterOrEqualToSmaller | `if ($deadline !== null && microtime(true) >= $deadline && $index < min($limit, $employees->count()) - 1) {` | `174556d477f20f20` |
| 411 | `preview` | IncrementInteger | `if ($deadline !== null && microtime(true) >= $deadline && $index < min($limit, $employees->count()) - 1) {` | `bde613d84317eaf8` |
| 411 | `preview` | MinToMax | `if ($deadline !== null && microtime(true) >= $deadline && $index < min($limit, $employees->count()) - 1) {` | `4597e6b62aa0b745` |
| 411 | `preview` | MinusToPlus | `if ($deadline !== null && microtime(true) >= $deadline && $index < min($limit, $employees->count()) - 1) {` | `05a1057d0891637a` |
| 411 | `preview` | SmallerToGreaterOrEqual | `if ($deadline !== null && microtime(true) >= $deadline && $index < min($limit, $employees->count()) - 1) {` | `844db9705f6d9f76` |
| 411 | `preview` | SmallerToSmallerOrEqual | `if ($deadline !== null && microtime(true) >= $deadline && $index < min($limit, $employees->count()) - 1) {` | `ab25652384186419` |
| 411 | `preview` | TrueToFalse | `if ($deadline !== null && microtime(true) >= $deadline && $index < min($limit, $employees->count()) - 1) {` | `ef4d4177633b0227` |
| 419 | `preview` | TernaryNegated | `'next_after' => $more ? $last : null,` | `9eaf0c909211d766` |
| 502 | `approve` | IncrementInteger | `if ($differences('pending') > 0) {` | `af57510248a21965` |
| 506 | `approve` | PlusToMinus | `$open = $differences('open') + $failed;` | `6e203efb812273f3` |
| 507 | `approve` | BooleanAndToBooleanOr | `if ($open > 0 && $acknowledgedPayDifferences !== $open) {` | `e002f3085d2fc353` |
| 507 | `approve` | DecrementInteger | `if ($open > 0 && $acknowledgedPayDifferences !== $open) {` | `15cda578ffeeeb58` |
| 507 | `approve` | GreaterToGreaterOrEqual | `if ($open > 0 && $acknowledgedPayDifferences !== $open) {` | `eb2e27c5ecb7bedc` |
| 507 | `approve` | GreaterToSmallerOrEqual | `if ($open > 0 && $acknowledgedPayDifferences !== $open) {` | `3cfa9c749c87c0e2` |
| 507 | `approve` | IncrementInteger | `if ($open > 0 && $acknowledgedPayDifferences !== $open) {` | `9801cd4adf166a2e` |
| 507 | `approve` | NotIdenticalToIdentical | `if ($open > 0 && $acknowledgedPayDifferences !== $open) {` | `6c822dcf1f89701c` |
| 523 | `approve` | IfNegated | `if ($locked->reprocessed_from_id !== null) {` | `3940be542c24e1da` |
| 523 | `approve` | NotIdenticalToIdentical | `if ($locked->reprocessed_from_id !== null) {` | `3bcc6ff32c36128d` |
| 538 | `approve` | IfNegated | `if ($movements !== []) {` | `77da60ef311d7724` |
| 538 | `approve` | NotIdenticalToIdentical | `if ($movements !== []) {` | `f65a49831517b7c0` |
| 714 | `contractSalaryFor` | DecrementInteger | `if ((int) $contract->salary_cents <= 0) {` | `16d01411ccb84a24` |
| 714 | `contractSalaryFor` | IncrementInteger | `if ((int) $contract->salary_cents <= 0) {` | `a088d2488f2d7759` |
| 714 | `contractSalaryFor` | SmallerOrEqualToSmaller | `if ((int) $contract->salary_cents <= 0) {` | `8502cee246eaea27` |
| 729 | `contractSalaryFor` | BooleanAndToBooleanOr | `return ! $contract->start_date->gt($periodEnd)` | `0f2914609635d531` |
| 729 | `contractSalaryFor` | RemoveNot | `return ! $contract->start_date->gt($periodEnd)` | `dc74419b15dde636` |
| 730 | `contractSalaryFor` | RemoveNot | `&& ($effectiveEnd === null \|\| ! $effectiveEnd->lt($periodEnd));` | `1676a319bb8a159c` |
| 787 | `salaryFor` | DecrementInteger | `$cents = $inForce !== null ? max(0, $inForce->salary_cents) : 0;` | `b4f69d226d50403c` |
| 787 | `salaryFor` | DecrementInteger | `$cents = $inForce !== null ? max(0, $inForce->salary_cents) : 0;` | `fe46ab9b36dba182` |
| 787 | `salaryFor` | IncrementInteger | `$cents = $inForce !== null ? max(0, $inForce->salary_cents) : 0;` | `e89cd9490f55a863` |
| 788 | `salaryFor` | IdenticalToNotIdentical | `$source = $inForce === null ? [] : [` | `13094ec7b4311908` |
| 788 | `salaryFor` | TernaryNegated | `$source = $inForce === null ? [] : [` | `2cbefd20d8892a0a` |
| 796 | `salaryFor` | DecrementInteger | `$cents = $this->contractSalaryFor($employee, $periodStart, $periodEnd) ?? 0;` | `467d7f9ce42dad13` |
| 832 | `inputsChangedSince` | FalseToTrue | `$judgeable = false;` | `7816e5e02b29c6f9` |
| 838 | `inputsChangedSince` | DecrementInteger | `->chunkById(200, function ($entries) use ($run, $start, $end, &$changed, &$judgeable): bool {` | `d1d515d26d6e602a` |
| 838 | `inputsChangedSince` | IncrementInteger | `->chunkById(200, function ($entries) use ($run, $start, $end, &$changed, &$judgeable): bool {` | `f5bce51dcd620047` |
| 842 | `inputsChangedSince` | DecrementInteger | `->with(['contracts' => fn ($q) => $q->where('salary_cents', '>', 0), 'salaryHistory'])` | `62dcd54eb12d6d40` |
| 842 | `inputsChangedSince` | IncrementInteger | `->with(['contracts' => fn ($q) => $q->where('salary_cents', '>', 0), 'salaryHistory'])` | `42403d11a5e839b7` |
| 850 | `inputsChangedSince` | TernaryNegated | `$log = is_array($log) ? $log : [];` | `db68ff3778601129` |
| 855 | `inputsChangedSince` | IfNegated | `if (version_compare((string) ($log['version'] ?? '0'), '1.9', '<')) {` | `27c47443da01d042` |
| 858 | `inputsChangedSince` | TrueToFalse | `$judgeable = true;` | `a1bc7bebc496c06e` |
| 861 | `inputsChangedSince` | BooleanOrToBooleanAnd | `if ($logged === null \|\| $employee === null) {` | `8fb9093a975e20e1` |
| 861 | `inputsChangedSince` | IdenticalToNotIdentical | `if ($logged === null \|\| $employee === null) {` | `63da07fbfe53daed` |
| 861 | `inputsChangedSince` | IdenticalToNotIdentical | `if ($logged === null \|\| $employee === null) {` | `c4efd9c228018c97` |
| 861 | `inputsChangedSince` | IfNegated | `if ($logged === null \|\| $employee === null) {` | `a3d864fc163a135d` |
| 882 | `inputsChangedSince` | BooleanOrToBooleanAnd | `if (! isset($stillPayable[$employee->id])` | `f6282977ce17152d` |
| 890 | `inputsChangedSince` | TrueToFalse | `return true;` | `5b5f062748fa5f30` |
| 893 | `inputsChangedSince` | BooleanOrToBooleanAnd | `return $changed \|\| ($judgeable && $this->payableEmployeeMissing($run, $start, $end));` | `01f75bd56bcb057b` |
| 911 | `attendanceFigures` | TernaryNegated | `'lateness_minutes' => $withLateness ? $this->decidedLateness($employee, $periodStart, $periodEnd)['minutes'] : null,` | `ed1ec8837307a5f6` |
| 1096 | `payableEmployeeMissing` | DecrementInteger | `->with(['contracts' => fn ($q) => $q->where('salary_cents', '>', 0), 'salaryHistory'])` | `6b21dcca275da97d` |
| 1096 | `payableEmployeeMissing` | IncrementInteger | `->with(['contracts' => fn ($q) => $q->where('salary_cents', '>', 0), 'salaryHistory'])` | `385fd565704b1624` |
| 1097 | `payableEmployeeMissing` | DecrementInteger | `->chunkById(200, function ($employees) use ($paid, $start, $end, &$missing): bool {` | `2cf4c344bb004127` |
| 1097 | `payableEmployeeMissing` | IncrementInteger | `->chunkById(200, function ($employees) use ($paid, $start, $end, &$missing): bool {` | `3a7ad4827d1920b3` |
| 1099 | `payableEmployeeMissing` | IncrementInteger | `if (! isset($paid[$employee->id]) && $this->salaryFor($employee, $start, $end)['cents'] > 0) {` | `cfd0b4b76ad389a8` |
| 1106 | `payableEmployeeMissing` | TrueToFalse | `return true;` | `da50e316d422a383` |
| 1222 | `computeEntry` | DecrementFloat | `$hireProrationFactor = 1.0;` | `7d4ea1ad58545c20` |
| 1222 | `computeEntry` | IncrementFloat | `$hireProrationFactor = 1.0;` | `a459728c747a9138` |
| 1227 | `computeEntry` | DivisionToMultiplication | `$hireProrationFactor = $workedDays / $totalPeriodDays;` | `e871ce6ed666e838` |
| 1237 | `computeEntry` | DecrementInteger | `$pagumenApplied = $pagumenStrategy === 'daily_rate' && $pagumeDaysInPeriod > 0;` | `09562410b8e6cf87` |
| 1237 | `computeEntry` | GreaterToGreaterOrEqual | `$pagumenApplied = $pagumenStrategy === 'daily_rate' && $pagumeDaysInPeriod > 0;` | `7fc045f9b6e31c1c` |
| 1237 | `computeEntry` | IncrementInteger | `$pagumenApplied = $pagumenStrategy === 'daily_rate' && $pagumeDaysInPeriod > 0;` | `9da35a5592befe9c` |
| 1246 | `computeEntry` | DecrementInteger | `$nonPagumeBasic = $nonPagumeDays > 0` | `8de8ec8f8bea3701` |
| 1246 | `computeEntry` | GreaterToGreaterOrEqual | `$nonPagumeBasic = $nonPagumeDays > 0` | `df7b2ce95c056809` |
| 1246 | `computeEntry` | IncrementInteger | `$nonPagumeBasic = $nonPagumeDays > 0` | `18de72ea5994fcc9` |
| 1281 | `computeEntry` | DecrementInteger | `$unpaidLeaveDeduction = $unpaidLeaveDays > 0` | `26a1d8c4c960f3e2` |
| 1281 | `computeEntry` | GreaterToGreaterOrEqual | `$unpaidLeaveDeduction = $unpaidLeaveDays > 0` | `d3516186366798a4` |
| 1282 | `computeEntry` | RoundToFloor | `? min(Cents::mulDiv($dailyRate, (int) round($unpaidLeaveDays * 1000), 1000), $proratedBasic)` | `a27120040af0e13e` |
| 1304 | `computeEntry` | MultiplicationToDivision | `$halfPayWithheld = 1000 * ((int) $halfPay['denominator'] - (int) $halfPay['numerator']) / (int) $halfPay['denominator'];` | `13a3faab98f52dc8` |
| 1305 | `computeEntry` | RoundToCeil | `$sickThousandths = (int) round($sick['unpaid'] * 1000 + $sick['half'] * $halfPayWithheld);` | `0ec986c796231b9b` |
| 1305 | `computeEntry` | RoundToFloor | `$sickThousandths = (int) round($sick['unpaid'] * 1000 + $sick['half'] * $halfPayWithheld);` | `c3c76f2f3b44f307` |
| 1306 | `computeEntry` | DecrementInteger | `$sickDeduction = $sickThousandths > 0` | `a9b937d3da50da9f` |
| 1306 | `computeEntry` | GreaterToGreaterOrEqual | `$sickDeduction = $sickThousandths > 0` | `7e530b318390ba31` |
| 1328 | `computeEntry` | DivisionToMultiplication | `$minuteRate = $dailyRate / $minutesPerDay;` | `e5735c98bfe82bd7` |
| 1340 | `computeEntry` | MultiplicationToDivision | `$third = intdiv($proratedBasic * (int) $capRatio['numerator'], (int) $capRatio['denominator']);` | `b8c946b1d52b31cf` |
| 1355 | `computeEntry` | DecrementInteger | `'minute_rate_cents' => round($minuteRate, 4),` | `574f434b5a20d637` |
| 1355 | `computeEntry` | IncrementInteger | `'minute_rate_cents' => round($minuteRate, 4),` | `1ee7ec8f05265129` |
| 1360 | `computeEntry` | GreaterToSmallerOrEqual | `'capped' => $uncapped > $cap,` | `c6dbbc97634054c7` |
| 1377 | `computeEntry` | DecrementInteger | `$overtimeMinutes = 0;` | `7bfe9177351c32e8` |
| 1377 | `computeEntry` | IncrementInteger | `$overtimeMinutes = 0;` | `2281d178f781a7ba` |
| 1394 | `computeEntry` | PlusEqualToMinusEqual | `$overtimeMinutes += $minutes;` | `d15396f9c5bbc0fa` |
| 1480 | `computeEntry` | DecrementInteger | `if ($deduction <= 0) {` | `0071c25be807dac6` |
| 1480 | `computeEntry` | IncrementInteger | `if ($deduction <= 0) {` | `89cb2fd49bf86c78` |
| 1480 | `computeEntry` | SmallerOrEqualToSmaller | `if ($deduction <= 0) {` | `a65b2457831320b5` |
| 1551 | `computeEntry` | DecrementInteger | `if ($loanDeduction > 0) {` | `e7881bfb65673068` |
| 1551 | `computeEntry` | GreaterToGreaterOrEqual | `if ($loanDeduction > 0) {` | `ad605466fe17b6d0` |
| 1551 | `computeEntry` | IncrementInteger | `if ($loanDeduction > 0) {` | `9d47cde6e91d24de` |
| 1554 | `computeEntry` | DecrementInteger | `if ($costSharingDeduction > 0) {` | `3db79d86897aa256` |
| 1554 | `computeEntry` | GreaterToGreaterOrEqual | `if ($costSharingDeduction > 0) {` | `5f0747ab1307707e` |
| 1554 | `computeEntry` | IncrementInteger | `if ($costSharingDeduction > 0) {` | `7ee65f9b61ffb710` |
| 1641 | `unexplainedAbsences` | MinToMax | `$last = min($periodEnd->format('Y-m-d'), $yesterday);` | `7a8599711de6e8ce` |
| 1643 | `unexplainedAbsences` | BooleanOrToBooleanAnd | `if ($last < $first \|\| ! $this->attendanceInUse($employee->tenant_id, $first, $last)) {` | `bed124c4bcb46a05` |
| 1643 | `unexplainedAbsences` | IfNegated | `if ($last < $first \|\| ! $this->attendanceInUse($employee->tenant_id, $first, $last)) {` | `4e28c9d113ee2b8b` |
| 1643 | `unexplainedAbsences` | SmallerToGreaterOrEqual | `if ($last < $first \|\| ! $this->attendanceInUse($employee->tenant_id, $first, $last)) {` | `cd53a280bb3c948c` |
| 1643 | `unexplainedAbsences` | SmallerToSmallerOrEqual | `if ($last < $first \|\| ! $this->attendanceInUse($employee->tenant_id, $first, $last)) {` | `e3203dea4e0f7d99` |
| 1655 | `unexplainedAbsences` | TrueToFalse | `->mapWithKeys(fn ($date): array => [Carbon::parse($date)->format('Y-m-d') => true])` | `edbb116fb927044b` |
| 1660 | `unexplainedAbsences` | BooleanAndToBooleanOr | `if ($kind === ExpectedDay::WORKDAY && ! isset($attended[$day])) {` | `187978d18a738ef0` |
| 1660 | `unexplainedAbsences` | IdenticalToNotIdentical | `if ($kind === ExpectedDay::WORKDAY && ! isset($attended[$day])) {` | `a301a445a7803615` |
| 1660 | `unexplainedAbsences` | IfNegated | `if ($kind === ExpectedDay::WORKDAY && ! isset($attended[$day])) {` | `77f55d8324c2b1ef` |
| 1660 | `unexplainedAbsences` | RemoveNot | `if ($kind === ExpectedDay::WORKDAY && ! isset($attended[$day])) {` | `bc128a711a2914e3` |
| 1691 | `unexplainedAbsencesFor` | MinToMax | `$last = min($periodEnd->format('Y-m-d'), $yesterday);` | `eb935b6a27790b9d` |
| 1693 | `unexplainedAbsencesFor` | BooleanOrToBooleanAnd | `if ($last < $from \|\| ! $this->attendanceInUse($tenantId, $from, $last)) {` | `41598b9daf90f00b` |
| 1693 | `unexplainedAbsencesFor` | SmallerToSmallerOrEqual | `if ($last < $from \|\| ! $this->attendanceInUse($tenantId, $from, $last)) {` | `952b41a8f6efad29` |
| 1707 | `unexplainedAbsencesFor` | TrueToFalse | `$attended[$record->employee_id][Carbon::parse($record->date)->format('Y-m-d')] = true;` | `b9bcd6afbee2b556` |
| 1711 | `unexplainedAbsencesFor` | SmallerOrEqualToSmaller | `for ($day = Carbon::parse($from); $day->format('Y-m-d') <= $last; $day->addDay()) {` | `e8e80fa225baf745` |
| 1816 | `overtimeLimits` | TernaryNegated | `$approved = $requiresApproval ? $this->approvedOvertimeByDay($employee, $periodStart, $periodEnd) : [];` | `6a41c3b88a5f661b` |
| 1825 | `overtimeLimits` | BooleanAndToBooleanOr | `if ($day >= $firstPaid && $day <= $lastPaid) {` | `861a678b37d529af` |
| 1825 | `overtimeLimits` | GreaterOrEqualToGreater | `if ($day >= $firstPaid && $day <= $lastPaid) {` | `5be77446e3dbc654` |
| 1825 | `overtimeLimits` | GreaterOrEqualToSmaller | `if ($day >= $firstPaid && $day <= $lastPaid) {` | `44276284fee18b90` |
| 1825 | `overtimeLimits` | IfNegated | `if ($day >= $firstPaid && $day <= $lastPaid) {` | `f74c08eb13f155a2` |
| 1825 | `overtimeLimits` | SmallerOrEqualToGreater | `if ($day >= $firstPaid && $day <= $lastPaid) {` | `c3bf319f554d9f62` |
| 1825 | `overtimeLimits` | SmallerOrEqualToSmaller | `if ($day >= $firstPaid && $day <= $lastPaid) {` | `f82915fc3787b3a6` |
| 1826 | `overtimeLimits` | BooleanAndToBooleanOr | `if ($dailyLimit > 0 && $minutes > $dailyLimit) {` | `a88b5eac0fc76c31` |
| 1826 | `overtimeLimits` | DecrementInteger | `if ($dailyLimit > 0 && $minutes > $dailyLimit) {` | `d3e9086d85709839` |
| 1826 | `overtimeLimits` | GreaterToGreaterOrEqual | `if ($dailyLimit > 0 && $minutes > $dailyLimit) {` | `04093649f8dc971b` |
| 1826 | `overtimeLimits` | GreaterToGreaterOrEqual | `if ($dailyLimit > 0 && $minutes > $dailyLimit) {` | `8e1324f5fddb3ac7` |
| 1826 | `overtimeLimits` | GreaterToSmallerOrEqual | `if ($dailyLimit > 0 && $minutes > $dailyLimit) {` | `4f3ec04b08e4679c` |
| 1826 | `overtimeLimits` | IncrementInteger | `if ($dailyLimit > 0 && $minutes > $dailyLimit) {` | `02fb2e5dca619a93` |
| 1829 | `overtimeLimits` | GreaterToGreaterOrEqual | `if ($minutes > $legalDaily) {` | `20108a363070fdb3` |
| 1829 | `overtimeLimits` | GreaterToSmallerOrEqual | `if ($minutes > $legalDaily) {` | `22c36647977c303e` |
| 1829 | `overtimeLimits` | IfNegated | `if ($minutes > $legalDaily) {` | `3037aef63678c598` |
| 1832 | `overtimeLimits` | BooleanAndToBooleanOr | `if ($requiresApproval && $minutes > ($approved[$day] ?? 0)) {` | `de6d99725491d41a` |
| 1832 | `overtimeLimits` | DecrementInteger | `if ($requiresApproval && $minutes > ($approved[$day] ?? 0)) {` | `c807d762a410239a` |
| 1832 | `overtimeLimits` | GreaterToGreaterOrEqual | `if ($requiresApproval && $minutes > ($approved[$day] ?? 0)) {` | `6ce55f5deeea6137` |
| 1832 | `overtimeLimits` | GreaterToSmallerOrEqual | `if ($requiresApproval && $minutes > ($approved[$day] ?? 0)) {` | `a6f29b2070e07505` |
| 1832 | `overtimeLimits` | IfNegated | `if ($requiresApproval && $minutes > ($approved[$day] ?? 0)) {` | `05bb307eb5315d56` |
| 1832 | `overtimeLimits` | IncrementInteger | `if ($requiresApproval && $minutes > ($approved[$day] ?? 0)) {` | `e7e4b45a7cadacb6` |
| 1838 | `overtimeLimits` | DecrementInteger | `$weeks[$weekStart] = ($weeks[$weekStart] ?? 0) + $minutes;` | `14a1a33e24d98344` |
| 1838 | `overtimeLimits` | IncrementInteger | `$weeks[$weekStart] = ($weeks[$weekStart] ?? 0) + $minutes;` | `55f6902eb9ade36a` |
| 1838 | `overtimeLimits` | PlusToMinus | `$weeks[$weekStart] = ($weeks[$weekStart] ?? 0) + $minutes;` | `c11b9b43a1d7f6f7` |
| 1843 | `overtimeLimits` | GreaterToGreaterOrEqual | `if ($minutes > $legalWeekly) {` | `275515e7c79a7e50` |
| 1843 | `overtimeLimits` | GreaterToSmallerOrEqual | `if ($minutes > $legalWeekly) {` | `da8065cd0249b0d7` |
| 1843 | `overtimeLimits` | IfNegated | `if ($minutes > $legalWeekly) {` | `68a1878d6b986fe1` |
| 1920 | `decidedLatenessOf` | DecrementInteger | `$minutes += (int) ($record->metadata['pay_deduct_minutes'] ?? 0);` | `906b0ee6887079b1` |
| 1920 | `decidedLatenessOf` | IncrementInteger | `$minutes += (int) ($record->metadata['pay_deduct_minutes'] ?? 0);` | `84d6645e587deb9b` |

### `PensionCalculator` (payroll-parts): 22

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 52 | `rule` | NotIdenticalToIdentical | `$row = $tenantId !== null ? $this->inForce($tenantId, null, $scheme, $asOf) : null;` | `589307bd2faa7266` |
| 52 | `rule` | TernaryNegated | `$row = $tenantId !== null ? $this->inForce($tenantId, null, $scheme, $asOf) : null;` | `30e67d3d0febdb66` |
| 55 | `rule` | IfNegated | `if ($row !== null) {` | `7b792e94ff7a9554` |
| 55 | `rule` | NotIdenticalToIdentical | `if ($row !== null) {` | `9c9a476850dac9d4` |
| 87 | `apply` | PlusToMinus | `$pensionable = $rule->base === 'regular_salary' ? $basicCents + $fixedAllowancesCents : $basicCents;` | `e49ba0fd5f2312a9` |
| 93 | `apply` | IncrementInteger | `'pensionable_cents' => $pensionable, 'contributory_cents' => 0,` | `66d0b24d9ae0d7c1` |
| 104 | `apply` | BooleanAndToBooleanOr | `if ($rule->floorCents !== null && $contributory > 0) {` | `53ed4c64aea85b7e` |
| 104 | `apply` | GreaterToGreaterOrEqual | `if ($rule->floorCents !== null && $contributory > 0) {` | `bb690c8d5b31f87f` |
| 104 | `apply` | GreaterToSmallerOrEqual | `if ($rule->floorCents !== null && $contributory > 0) {` | `7a715bfae4d530a5` |
| 104 | `apply` | IfNegated | `if ($rule->floorCents !== null && $contributory > 0) {` | `c0ba59fa7eb8ecfa` |
| 104 | `apply` | IncrementInteger | `if ($rule->floorCents !== null && $contributory > 0) {` | `22131a136e841227` |
| 104 | `apply` | NotIdenticalToIdentical | `if ($rule->floorCents !== null && $contributory > 0) {` | `cfc3c9eaf86c0a5a` |
| 137 | `exemption` | BooleanAndToBooleanOr | `if ($rule->minServiceDays !== null && $employee->hire_date !== null) {` | `04e1f1b1eb794d06` |
| 137 | `exemption` | IfNegated | `if ($rule->minServiceDays !== null && $employee->hire_date !== null) {` | `849b9d12ec1037e6` |
| 137 | `exemption` | NotIdenticalToIdentical | `if ($rule->minServiceDays !== null && $employee->hire_date !== null) {` | `60029498580c6a20` |
| 137 | `exemption` | NotIdenticalToIdentical | `if ($rule->minServiceDays !== null && $employee->hire_date !== null) {` | `e38e9353643aae2a` |
| 157 | `contractExemption` | BooleanOrToBooleanAnd | `if ($appliesTo === null \|\| ! in_array(false, $appliesTo, true)) {` | `e8966986df75ddcf` |
| 157 | `contractExemption` | FalseToTrue | `if ($appliesTo === null \|\| ! in_array(false, $appliesTo, true)) {` | `de7156ff17911d88` |
| 157 | `contractExemption` | IdenticalToNotIdentical | `if ($appliesTo === null \|\| ! in_array(false, $appliesTo, true)) {` | `d3742080887b213d` |
| 157 | `contractExemption` | IfNegated | `if ($appliesTo === null \|\| ! in_array(false, $appliesTo, true)) {` | `1d39537c0b2bb928` |
| 196 | `inForce` | IdenticalToNotIdentical | `$tenantId === null,` | `a79dc9cadd511e3d` |
| 198 | `inForce` | IdenticalToNotIdentical | `$organizationType === null,` | `6605d2c6c6ac5c7c` |

### `Cents` (payroll-parts): 21

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 34 | `mulDiv` | DecrementInteger | `if ($den === 0) {` | `156e0228d8c65f50` |
| 34 | `mulDiv` | IncrementInteger | `if ($den === 0) {` | `38ff4c3e8473de3a` |
| 40 | `mulDiv` | DecrementInteger | `if ($den < 0) {` | `4ee1d3f2d4573a61` |
| 40 | `mulDiv` | IncrementInteger | `if ($den < 0) {` | `cd279518f76e1c9f` |
| 40 | `mulDiv` | SmallerToSmallerOrEqual | `if ($den < 0) {` | `44e7a7c2b8207639` |
| 49 | `mulDiv` | DecrementInteger | `$quotient += $product < 0 ? -1 : 1;` | `3a55c765093dd919` |
| 49 | `mulDiv` | IncrementInteger | `$quotient += $product < 0 ? -1 : 1;` | `a3a4315fc1f5831c` |
| 49 | `mulDiv` | IncrementInteger | `$quotient += $product < 0 ? -1 : 1;` | `cda871da92b81f9a` |
| 49 | `mulDiv` | SmallerToSmallerOrEqual | `$quotient += $product < 0 ? -1 : 1;` | `4f47e2f16fcf5cef` |
| 78 | `scaledRate` | DecrementInteger | `if (is_string($rate) && preg_match('/^\s*(-?)(\d+)(?:\.(\d{1,4}))?\s*$/', $rate, $m) === 1) {` | `ff158abc61b9a979` |
| 78 | `scaledRate` | IdenticalToNotIdentical | `if (is_string($rate) && preg_match('/^\s*(-?)(\d+)(?:\.(\d{1,4}))?\s*$/', $rate, $m) === 1) {` | `387bb53e49305a1b` |
| 78 | `scaledRate` | IncrementInteger | `if (is_string($rate) && preg_match('/^\s*(-?)(\d+)(?:\.(\d{1,4}))?\s*$/', $rate, $m) === 1) {` | `fbb681cf8ca0ed7b` |
| 79 | `scaledRate` | DecrementInteger | `$value = self::multiply((int) $m[2], self::RATE_SCALE) + (int) str_pad($m[3] ?? '', 4, '0');` | `8e6b070d7fb51ed7` |
| 79 | `scaledRate` | IncrementInteger | `$value = self::multiply((int) $m[2], self::RATE_SCALE) + (int) str_pad($m[3] ?? '', 4, '0');` | `22711101ccf6ae95` |
| 79 | `scaledRate` | IncrementInteger | `$value = self::multiply((int) $m[2], self::RATE_SCALE) + (int) str_pad($m[3] ?? '', 4, '0');` | `d9cea19893abe5d0` |
| 79 | `scaledRate` | PlusToMinus | `$value = self::multiply((int) $m[2], self::RATE_SCALE) + (int) str_pad($m[3] ?? '', 4, '0');` | `0b1d1a55b2d867d7` |
| 81 | `scaledRate` | DecrementInteger | `return $m[1] === '-' ? -$value : $value;` | `bb3fb5bbc5e3a36d` |
| 81 | `scaledRate` | IncrementInteger | `return $m[1] === '-' ? -$value : $value;` | `4b1b4cd2a841509c` |
| 84 | `scaledRate` | RoundToCeil | `return (int) round(((float) $rate) * self::RATE_SCALE);` | `d7c955a209a155fe` |
| 84 | `scaledRate` | RoundToFloor | `return (int) round(((float) $rate) * self::RATE_SCALE);` | `6dde03d4fa2e2638` |
| 89 | `multiply` | GreaterToGreaterOrEqual | `if ($a !== 0 && abs($b) > intdiv(PHP_INT_MAX, abs($a))) {` | `308506f056565a11` |

### `OvertimeCalculator` (payroll-parts): 12

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 46 | `calculate` | BooleanOrToBooleanAnd | `if ($overtimeMinutes <= 0 \|\| $workingDaysPerMonth <= 0 \|\| $hoursPerDay <= 0) {` | `39bf77b490099ddb` |
| 46 | `calculate` | BooleanOrToBooleanAnd | `if ($overtimeMinutes <= 0 \|\| $workingDaysPerMonth <= 0 \|\| $hoursPerDay <= 0) {` | `a8b3ff69129d5912` |
| 46 | `calculate` | DecrementInteger | `if ($overtimeMinutes <= 0 \|\| $workingDaysPerMonth <= 0 \|\| $hoursPerDay <= 0) {` | `20f6236060f37445` |
| 46 | `calculate` | DecrementInteger | `if ($overtimeMinutes <= 0 \|\| $workingDaysPerMonth <= 0 \|\| $hoursPerDay <= 0) {` | `2fe61efce6c10d0a` |
| 46 | `calculate` | DecrementInteger | `if ($overtimeMinutes <= 0 \|\| $workingDaysPerMonth <= 0 \|\| $hoursPerDay <= 0) {` | `d1c5a9981cbcb248` |
| 46 | `calculate` | IncrementInteger | `if ($overtimeMinutes <= 0 \|\| $workingDaysPerMonth <= 0 \|\| $hoursPerDay <= 0) {` | `a1635ea6f8830e31` |
| 46 | `calculate` | SmallerOrEqualToSmaller | `if ($overtimeMinutes <= 0 \|\| $workingDaysPerMonth <= 0 \|\| $hoursPerDay <= 0) {` | `5b3178b4db2bcb15` |
| 46 | `calculate` | SmallerOrEqualToSmaller | `if ($overtimeMinutes <= 0 \|\| $workingDaysPerMonth <= 0 \|\| $hoursPerDay <= 0) {` | `a111f450b09f9345` |
| 46 | `calculate` | SmallerOrEqualToSmaller | `if ($overtimeMinutes <= 0 \|\| $workingDaysPerMonth <= 0 \|\| $hoursPerDay <= 0) {` | `e21cd56f4b259d5d` |
| 74 | `minimumRates` | IdenticalToNotIdentical | `$tenant = $tenantId === null ? null : app(CurrentTenant::class)->tenantFor($tenantId);` | `19f0410a84db09f6` |
| 74 | `minimumRates` | TernaryNegated | `$tenant = $tenantId === null ? null : app(CurrentTenant::class)->tenantFor($tenantId);` | `89665bb6ba5392e2` |
| 75 | `minimumRates` | IdenticalToNotIdentical | `$set = $tenant === null ? $this->rules->platform($asOf) : $this->rules->for($tenant, $asOf);` | `2e6f9f8fea76c44d` |

### `CostSharingService` (payroll-parts): 18

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 49 | `calculateDeduction` | BooleanOrToBooleanAnd | `if ($grossCents <= 0 \|\| $obligation->outstanding_cents <= 0) {` | `cf63120270d4c785` |
| 49 | `calculateDeduction` | DecrementInteger | `if ($grossCents <= 0 \|\| $obligation->outstanding_cents <= 0) {` | `359f5a20ed62d118` |
| 49 | `calculateDeduction` | DecrementInteger | `if ($grossCents <= 0 \|\| $obligation->outstanding_cents <= 0) {` | `51606ac37e7f1b8b` |
| 49 | `calculateDeduction` | IncrementInteger | `if ($grossCents <= 0 \|\| $obligation->outstanding_cents <= 0) {` | `10140f09080e6752` |
| 49 | `calculateDeduction` | IncrementInteger | `if ($grossCents <= 0 \|\| $obligation->outstanding_cents <= 0) {` | `fc3a79e48fe9872b` |
| 49 | `calculateDeduction` | SmallerOrEqualToSmaller | `if ($grossCents <= 0 \|\| $obligation->outstanding_cents <= 0) {` | `32b352e28c12843e` |
| 49 | `calculateDeduction` | SmallerOrEqualToSmaller | `if ($grossCents <= 0 \|\| $obligation->outstanding_cents <= 0) {` | `740f912d6f1737a5` |
| 72 | `applyDeduction` | DecrementInteger | `if ($deductionCents <= 0) {` | `a2e08a793212ad68` |
| 72 | `applyDeduction` | SmallerOrEqualToSmaller | `if ($deductionCents <= 0) {` | `55612f6be0403d1a` |
| 76 | `applyDeduction` | DecrementInteger | `$newOutstanding = max(0, $obligation->outstanding_cents - $deductionCents);` | `1f2966a5c24438ad` |
| 80 | `applyDeduction` | DecrementInteger | `'status' => $newOutstanding === 0` | `a0dd10e4152da99b` |
| 80 | `applyDeduction` | IdenticalToNotIdentical | `'status' => $newOutstanding === 0` | `3c2b75c4aae9fb73` |
| 80 | `applyDeduction` | IncrementInteger | `'status' => $newOutstanding === 0` | `8ef0c8822ea7731a` |
| 80 | `applyDeduction` | TernaryNegated | `'status' => $newOutstanding === 0` | `d1117bc49cfd6b90` |
| 83 | `applyDeduction` | DecrementInteger | `'completed_at' => $newOutstanding === 0 ? now() : $obligation->completed_at,` | `0cef220b0bf75e28` |
| 83 | `applyDeduction` | IdenticalToNotIdentical | `'completed_at' => $newOutstanding === 0 ? now() : $obligation->completed_at,` | `3afe2640f59ca3d2` |
| 83 | `applyDeduction` | IncrementInteger | `'completed_at' => $newOutstanding === 0 ? now() : $obligation->completed_at,` | `660fd4fa03e99803` |
| 83 | `applyDeduction` | TernaryNegated | `'completed_at' => $newOutstanding === 0 ? now() : $obligation->completed_at,` | `a60eea6f7d37edec` |

### `TaxCalculator` (payroll-parts): 3

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 115 | `resolve` | IfNegated | `if ($tenantId !== null) {` | `ffc5acfad91f50b4` |
| 161 | `rowsInForce` | IdenticalToNotIdentical | `$tenantId === null,` | `9469914a09bb813d` |
| 163 | `rowsInForce` | IdenticalToNotIdentical | `$organizationType === null,` | `bd47a9b6cbfa4367` |

### `AllowanceService` (payroll-parts): 9

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 59 | `resolve` | SmallerToSmallerOrEqual | `if ($rule->type !== 'percentage' && $employedDays < $periodDays) {` | `306bcfdfcd058db0` |
| 60 | `resolve` | DecrementInteger | `$amount = Cents::mulDiv($amount, max(0, $employedDays), $periodDays);` | `fab0518e4a15fd6e` |
| 62 | `resolve` | DecrementInteger | `if ($amount <= 0) {` | `2f7c9a61eb4a2097` |
| 62 | `resolve` | IncrementInteger | `if ($amount <= 0) {` | `e85c4b0f652b7ae2` |
| 62 | `resolve` | SmallerOrEqualToSmaller | `if ($amount <= 0) {` | `f9546209ff6ffbaf` |
| 96 | `amountFor` | DecrementInteger | `'percentage' => Cents::percentOf($basicSalaryCents, is_numeric($formula['percent'] ?? null) ? $formula['percent'] : 0),` | `2cb73916dff58100` |
| 96 | `amountFor` | IncrementInteger | `'percentage' => Cents::percentOf($basicSalaryCents, is_numeric($formula['percent'] ?? null) ? $formula['percent'] : 0),` | `28d27cfc41b3cfeb` |
| 97 | `amountFor` | DecrementInteger | `default => (int) ($formula['amount_cents'] ?? 0), // 'fixed'` | `cc274766b6fff80a` |
| 97 | `amountFor` | IncrementInteger | `default => (int) ($formula['amount_cents'] ?? 0), // 'fixed'` | `15890c25c4b3b788` |

## Bucket B: data-shape changes

### `AttendanceEngine` (engine): 118

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 161 | `decide` | RemoveArrayItem | `if (in_array($input->type, ['check_out', 'auto'], true)) {` | `2df40e78600b9a12` |
| 161 | `decide` | RemoveArrayItem | `if (in_array($input->type, ['check_out', 'auto'], true)) {` | `51e2e2e6cabee6c4` |
| 177 | `decide` | RemoveArrayItem | `$existing = in_array($input->type, ['check_in', 'check_out', 'auto'], true) ? $this->findByRejoinKey($input) : null;` | `0195eb36d38c44b8` |
| 177 | `decide` | RemoveArrayItem | `$existing = in_array($input->type, ['check_in', 'check_out', 'auto'], true) ? $this->findByRejoinKey($input) : null;` | `265a5c5c920fa828` |
| 179 | `decide` | CoalesceRemoveLeft | `$wasOut = collect((array) ($existing->metadata['breaks'] ?? []))` | `e32aabcd48549f38` |
| 179 | `decide` | RemoveArrayCast | `$wasOut = collect((array) ($existing->metadata['breaks'] ?? []))` | `c6406a499e69961b` |
| 180 | `decide` | CoalesceRemoveLeft | `->contains(fn ($entry) => ($entry['key'] ?? null) === $input->idempotencyKey && ($entry['type'] ?? null) === 'out');` | `12516cdfd0d1cdf8` |
| 180 | `decide` | CoalesceRemoveLeft | `->contains(fn ($entry) => ($entry['key'] ?? null) === $input->idempotencyKey && ($entry['type'] ?? null) === 'out');` | `ed0ea5e46d74f492` |
| 199 | `decide` | CoalesceRemoveLeft | `$settings = $this->policy->for($employee, $organisation ?? new AttendanceSetting(AttendanceSetting::defaults()));` | `d2f6a74ca6bce38a` |
| 215 | `decide` | RemoveArrayItem | `if (in_array($employee->status, [EmployeeStatus::RESIGNED, EmployeeStatus::TERMINATED, EmployeeStatus::RETIRED], true)) {` | `0a5b4e6db9287c8d` |
| 215 | `decide` | RemoveArrayItem | `if (in_array($employee->status, [EmployeeStatus::RESIGNED, EmployeeStatus::TERMINATED, EmployeeStatus::RETIRED], true)) {` | `a2d83516ecb2d191` |
| 247 | `enforceDevice` | CoalesceRemoveLeft | `$binding = (string) ($settings->device_binding ?? 'off');` | `ce4a4442e7e70ea1` |
| 247 | `enforceDevice` | RemoveStringCast | `$binding = (string) ($settings->device_binding ?? 'off');` | `8c5f3e48a55da573` |
| 248 | `enforceDevice` | RemoveArrayItem | `if (! in_array($input->source, AttendanceDeviceGate::SELF_SERVICE, true) \|\| ! in_array($binding, ['flag', 'enforce'], true)) {` | `720a57120c0c8be2` |
| 248 | `enforceDevice` | RemoveArrayItem | `if (! in_array($input->source, AttendanceDeviceGate::SELF_SERVICE, true) \|\| ! in_array($binding, ['flag', 'enforce'], true)) {` | `e61f24e8c099bd32` |
| 347 | `alreadyIn` | CoalesceRemoveLeft | `$this->loggedSource($record, 'check_in', latest: false) ?? $record->source,` | `95e50182b1fce655` |
| 358 | `alreadyOut` | CoalesceRemoveLeft | `$this->loggedSource($record, 'check_out', latest: true) ?? $record->source,` | `b5557062a3f5e420` |
| 370 | `loggedSource` | CoalesceRemoveLeft | `$entries = collect((array) ($record->metadata['punches'] ?? []))` | `15230ae1e62176af` |
| 370 | `loggedSource` | RemoveArrayCast | `$entries = collect((array) ($record->metadata['punches'] ?? []))` | `f70239ab9d059b23` |
| 371 | `loggedSource` | CoalesceRemoveLeft | `->filter(fn ($punch) => ($punch['kind'] ?? null) === $kind && ($punch['outcome'] ?? null) !== 'duplicate');` | `29a93c3c9155fc27` |
| 371 | `loggedSource` | CoalesceRemoveLeft | `->filter(fn ($punch) => ($punch['kind'] ?? null) === $kind && ($punch['outcome'] ?? null) !== 'duplicate');` | `56c3d83e9ff42035` |
| 374 | `loggedSource` | CoalesceRemoveLeft | `return AttendanceSource::tryFrom((string) ($entry['source'] ?? ''));` | `318813fbb3e6b680` |
| 374 | `loggedSource` | EmptyStringToNotEmpty | `return AttendanceSource::tryFrom((string) ($entry['source'] ?? ''));` | `972127ef763d9cf2` |
| 374 | `loggedSource` | RemoveStringCast | `return AttendanceSource::tryFrom((string) ($entry['source'] ?? ''));` | `901da450b0a76903` |
| 385 | `punchLog` | CoalesceRemoveLeft | `$punches = $metadata['punches'] ?? [];` | `d1e62bcab28ff1a6` |
| 387 | `punchLog` | RemoveArrayItem | `'kind' => $kind,` | `496c4da408f00f7e` |
| 388 | `punchLog` | RemoveArrayItem | `'source' => $input->source->value,` | `a225116d8145319a` |
| 389 | `punchLog` | RemoveArrayItem | `'at' => $at->toIso8601String(),` | `42db1ee4f99a2f4a` |
| 390 | `punchLog` | RemoveArrayItem | `'outcome' => $outcome,` | `e2bbfb1576fd31f4` |
| 392 | `punchLog` | UnwrapArraySlice | `$metadata['punches'] = array_slice($punches, -30);` | `8b04a81d5b340d78` |
| 399 | `logPunch` | RemoveArrayItem | `$record->update(['metadata' => $this->punchLog($record->metadata ?? [], $input, $kind, $at, $outcome)]);` | `5e11b703717f89b3` |
| 465 | `appendBreak` | UnwrapArrayFilter | `$breaks[] = array_filter([` | `23f09b5219d2e2a8` |
| 467 | `appendBreak` | RemoveArrayItem | `'at' => $at->copy()->utc()->toIso8601String(),` | `fb39989c91687917` |
| 469 | `appendBreak` | RemoveArrayItem | `...$extra,` | `9407776122a8e75e` |
| 492 | `findByRejoinKey` | RemoveArrayCast | `->first(fn (AttendanceRecord $r) => collect((array) ($r->metadata['breaks'] ?? []))->contains('key', $input->idempotencyKey));` | `a158cd3d50bba1e9` |
| 535 | `rejoinTarget` | RemoveIntegerCast | `if ((int) $record->check_out->diffInMinutes($now, absolute: true) > AttendanceRules::MAX_BREAK_MINUTES) {` | `035811da4a629907` |
| 558 | `rejoinDay` | RemoveIntegerCast | `$gap = (int) $record->check_out->diffInMinutes($now, absolute: true);` | `91583dfe3b3530f0` |
| 560 | `rejoinDay` | CoalesceRemoveLeft | `$metadata = $record->metadata ?? [];` | `fd59d8c97330cdfe` |
| 566 | `rejoinDay` | CoalesceRemoveLeft | `$breaks = self::appendBreak((array) ($metadata['breaks'] ?? []), 'out', $record->check_out, $metadata['checkout_idempotency_key'] ?? null, [` | `78080fc30f569701` |
| 566 | `rejoinDay` | CoalesceRemoveLeft | `$breaks = self::appendBreak((array) ($metadata['breaks'] ?? []), 'out', $record->check_out, $metadata['checkout_idempotency_key'] ?? null, [` | `c4f28d1d8a28e48d` |
| 566 | `rejoinDay` | RemoveArrayCast | `$breaks = self::appendBreak((array) ($metadata['breaks'] ?? []), 'out', $record->check_out, $metadata['checkout_idempotency_key'] ?? null, [` | `f1cab3d1d1e06c00` |
| 567 | `rejoinDay` | CoalesceRemoveLeft | `'lat' => $metadata['checkout_latitude'] ?? null,` | `4273e958a4c156a7` |
| 567 | `rejoinDay` | RemoveArrayItem | `'lat' => $metadata['checkout_latitude'] ?? null,` | `9f4d8b96b69b06a6` |
| 568 | `rejoinDay` | CoalesceRemoveLeft | `'lon' => $metadata['checkout_longitude'] ?? null,` | `21c6f818d82df0d0` |
| 568 | `rejoinDay` | RemoveArrayItem | `'lon' => $metadata['checkout_longitude'] ?? null,` | `d13656ef247da8cc` |
| 569 | `rejoinDay` | CoalesceRemoveLeft | `'photo' => $metadata['checkout_photo_path'] ?? null,` | `91a3568dc84424b2` |
| 569 | `rejoinDay` | RemoveArrayItem | `'photo' => $metadata['checkout_photo_path'] ?? null,` | `a0bad829ca18bbcd` |
| 586 | `rejoinDay` | CoalesceRemoveLeft | `$record = $record->fresh() ?? $record;` | `90383143dd036d34` |
| 589 | `rejoinDay` | RemoveArrayItem | `'gap_minutes' => $gap,` | `8623e135492a7ba6` |
| 590 | `rejoinDay` | RemoveArrayItem | `'source' => $input->source->value,` | `154cd679319db185` |
| 596 | `rejoinDay` | CoalesceRemoveLeft | `$record = $record->fresh() ?? $record;` | `7a6582143f3a24a0` |
| 778 | `processCheckIn` | RemoveArrayItem | `$live = ! in_array($input->source, [AttendanceSource::MANUAL, AttendanceSource::CSV], true);` | `81a4dc80b5b9b24c` |
| 805 | `processCheckIn` | RemoveNullSafeOperator | `if ($settings?->geofence_required && in_array($input->source, self::GEOFENCED, true)` | `028960850a58e048` |
| 836 | `processCheckIn` | RemoveArrayItem | `'tenant_id' => $input->tenantId,` | `325c9473bd7454d5` |
| 842 | `processCheckIn` | RemoveArrayItem | `'confidence_score' => $confidence,` | `9443799f96edc9cc` |
| 843 | `processCheckIn` | RemoveArrayItem | `'latitude' => $input->latitude,` | `0f8b562b992eb38f` |
| 844 | `processCheckIn` | RemoveArrayItem | `'longitude' => $input->longitude,` | `47bb3e011014d141` |
| 845 | `processCheckIn` | RemoveArrayItem | `'geofence_verified' => $geofenceVerified,` | `fdd9f986230e3632` |
| 846 | `processCheckIn` | RemoveArrayItem | `'photo_path' => $input->photoPath,` | `51a2a414e8746ede` |
| 847 | `processCheckIn` | RemoveArrayItem | `'device_id' => $input->deviceId,` | `a492a0c0eceaba62` |
| 849 | `processCheckIn` | RemoveArrayItem | `'offline_token' => $input->offlineToken,` | `a4ffe8b8e7826c77` |
| 851 | `processCheckIn` | RemoveArrayItem | `'metadata' => array_filter([` | `f3af244d830ff3b1` |
| 851 | `processCheckIn` | UnwrapArrayFilter | `'metadata' => array_filter([` | `6eb68fb4206ddc64` |
| 852 | `processCheckIn` | RemoveArrayItem | `'ip_address' => $input->ipAddress,` | `3b8b01eb6461f25a` |
| 853 | `processCheckIn` | RemoveArrayItem | `...$input->metadata,` | `d227ae1bf89a90d9` |
| 878 | `processCheckIn` | ConcatRemoveLeft | `AuditLog::record('attendance.conflict_'.$resolution->action, $record, [` | `d72e8069250e880e` |
| 878 | `processCheckIn` | ConcatRemoveRight | `AuditLog::record('attendance.conflict_'.$resolution->action, $record, [` | `db352766f0d5db69` |
| 878 | `processCheckIn` | ConcatSwitchSides | `AuditLog::record('attendance.conflict_'.$resolution->action, $record, [` | `9c0fdd0570b7517f` |
| 879 | `processCheckIn` | RemoveArrayItem | `'source' => $input->source->value,` | `0f8385dfe7d59a3d` |
| 887 | `processCheckIn` | RemoveArrayItem | `if (in_array($resolution->action, ['merged', 'deduped'], true)) {` | `5f723044867ba614` |
| 887 | `processCheckIn` | RemoveArrayItem | `if (in_array($resolution->action, ['merged', 'deduped'], true)) {` | `e5d2f2c961945e46` |
| 889 | `processCheckIn` | CoalesceRemoveLeft | `$record = $record->fresh() ?? $record;` | `8831206d1788e5ed` |
| 897 | `processCheckIn` | CoalesceRemoveLeft | `$record = $record->fresh() ?? $record;` | `c7c7c2516dc08681` |
| 909 | `processCheckIn` | RemoveArrayItem | `if (in_array($resolution->action, ['created', 'flagged'], true)) {` | `1788df45885adad0` |
| 909 | `processCheckIn` | RemoveArrayItem | `if (in_array($resolution->action, ['created', 'flagged'], true)) {` | `e1f359149a338f3e` |
| 916 | `processCheckIn` | RemoveArrayItem | `in_array($resolution->action, ['merged', 'deduped'], true) && $already !== null => $already,` | `8213030679c0afb6` |
| 916 | `processCheckIn` | RemoveArrayItem | `in_array($resolution->action, ['merged', 'deduped'], true) && $already !== null => $already,` | `c34848a37096b9c5` |
| 944 | `processCheckOut` | RemoveNullSafeOperator | `if ($settings?->geofence_required && $input->latitude === null` | `dbc3e8679ae90ad9` |
| 945 | `processCheckOut` | RemoveArrayItem | `&& in_array($input->source, [AttendanceSource::MOBILE, AttendanceSource::QR], true)) {` | `98c096805ad7a7ec` |
| 945 | `processCheckOut` | RemoveArrayItem | `&& in_array($input->source, [AttendanceSource::MOBILE, AttendanceSource::QR], true)) {` | `b386eb3932a5ea0b` |
| 959 | `processCheckOut` | UnwrapArrayFlip | `$signals = array_intersect_key($input->metadata, array_flip([` | `d52a65f3f4033d80` |
| 959 | `processCheckOut` | UnwrapArrayIntersectKey | `$signals = array_intersect_key($input->metadata, array_flip([` | `ac0bc253ac5021c9` |
| 960 | `processCheckOut` | RemoveArrayItem | `'accuracy', 'altitude', 'speed', 'heading', 'fix_age_ms', 'device',` | `37efe35832f6afdb` |
| 960 | `processCheckOut` | RemoveArrayItem | `'accuracy', 'altitude', 'speed', 'heading', 'fix_age_ms', 'device',` | `71538b895cd01015` |
| 960 | `processCheckOut` | RemoveArrayItem | `'accuracy', 'altitude', 'speed', 'heading', 'fix_age_ms', 'device',` | `ab596b27f8253d97` |
| 960 | `processCheckOut` | RemoveArrayItem | `'accuracy', 'altitude', 'speed', 'heading', 'fix_age_ms', 'device',` | `b64e6090235048cb` |
| 960 | `processCheckOut` | RemoveArrayItem | `'accuracy', 'altitude', 'speed', 'heading', 'fix_age_ms', 'device',` | `b8494f4150b970c5` |
| 960 | `processCheckOut` | RemoveArrayItem | `'accuracy', 'altitude', 'speed', 'heading', 'fix_age_ms', 'device',` | `f6815f60dd92c031` |
| 961 | `processCheckOut` | RemoveArrayItem | `'client_offset_seconds', 'webdriver', 'user_agent',` | `1cea99ee53e2885f` |
| 961 | `processCheckOut` | RemoveArrayItem | `'client_offset_seconds', 'webdriver', 'user_agent',` | `74cac98996a912c0` |
| 961 | `processCheckOut` | RemoveArrayItem | `'client_offset_seconds', 'webdriver', 'user_agent',` | `baf9a1a1aba1c7ed` |
| 962 | `processCheckOut` | RemoveArrayItem | `'device_verdict', 'device_public_id', 'device_install_changed',` | `19faae35fc76b2f6` |
| 962 | `processCheckOut` | RemoveArrayItem | `'device_verdict', 'device_public_id', 'device_install_changed',` | `4615804030cb1cd2` |
| 962 | `processCheckOut` | RemoveArrayItem | `'device_verdict', 'device_public_id', 'device_install_changed',` | `af8625d02ec4dfec` |
| 967 | `processCheckOut` | UnwrapArrayFilter | `$metadata = array_filter([` | `a8a90721cf4eeb28` |
| 968 | `processCheckOut` | RemoveArrayItem | `'checkout_photo_path' => $input->photoPath,` | `f8ea97a736095c1f` |
| 969 | `processCheckOut` | RemoveArrayItem | `'checkout_idempotency_key' => $input->idempotencyKey,` | `25eada7b8eda84a2` |
| 970 | `processCheckOut` | RemoveArrayItem | `'checkout_ip_address' => $input->ipAddress,` | `7ec75b1ba2227be0` |
| 971 | `processCheckOut` | RemoveArrayItem | `'checkout_signals' => $signals !== [] ? $signals : null,` | `5248fd3361ee4296` |
| 972 | `processCheckOut` | RemoveArrayItem | `'checkout_latitude' => $input->latitude,` | `6a6755743d9c7e11` |
| 973 | `processCheckOut` | RemoveArrayItem | `'checkout_longitude' => $input->longitude,` | `ca3620d4259fd9b7` |
| 974 | `processCheckOut` | RemoveArrayItem | `'checkout_geofence_verified' => $this->insidePlace($input, $employee),` | `a3ac88c0080169c1` |
| 987 | `processCheckOut` | RemoveArrayItem | `'shift_end' => $replaced->toIso8601String(),` | `249ce0207f45316a` |
| 988 | `processCheckOut` | CoalesceRemoveLeft | `'auto_checkout_at' => $base['auto_checkout_at'] ?? null,` | `5870b1d68a379727` |
| 988 | `processCheckOut` | RemoveArrayItem | `'auto_checkout_at' => $base['auto_checkout_at'] ?? null,` | `35619fefe889dbf9` |
| 989 | `processCheckOut` | RemoveArrayItem | `'replaced_at' => Carbon::now('UTC')->toIso8601String(),` | `359d2a387818c143` |
| 995 | `processCheckOut` | UnwrapArrayMerge | `array_merge($base, $metadata),` | `7e1e578c7b3c8772` |
| 1006 | `processCheckOut` | RemoveArrayItem | `'automatic_check_out' => $replaced->toIso8601String(),` | `8e0443b339c3d498` |
| 1007 | `processCheckOut` | RemoveArrayItem | `'check_out' => $now->toIso8601String(),` | `5a65aa483969b520` |
| 1008 | `processCheckOut` | RemoveArrayItem | `'source' => $input->source->value,` | `aca1f6015aadcdf7` |
| 1019 | `processCheckOut` | CoalesceRemoveLeft | `$record = $record->fresh() ?? $record;` | `9a2e14d06a1a5aa9` |
| 1043 | `reclassify` | RemoveArrayItem | `$rated = [AttendanceStatus::PRESENT, AttendanceStatus::LATE, AttendanceStatus::EARLY_LEAVE];` | `b4fe02589dd69198` |
| 1103 | `lateMinutes` | CoalesceEqualToEqual | `$zone ??= TenantTime::zone(Tenant::query()->find($record->tenant_id));` | `f81a14648528a5f2` |
| 1105 | `lateMinutes` | CoalesceRemoveLeft | `if ($dayOff ?? $this->isDayOff($record, $zone)) {` | `d1d563946cea74b6` |
| 1121 | `earlyMinutes` | CoalesceEqualToEqual | `$zone ??= TenantTime::zone(Tenant::query()->find($record->tenant_id));` | `04ad42c7ea997606` |
| 1144 | `isDayOff` | CoalesceEqualToEqual | `$zone ??= TenantTime::zone(Tenant::query()->find($record->tenant_id));` | `769b108b74f460ef` |
| 1166 | `isEarlyDeparture` | CoalesceRemoveLeft | `&& $this->leftEarly($record, $zone ?? TenantTime::zone(Tenant::query()->find($record->tenant_id))));` | `c722e305c6c72428` |
| 1172 | `isEarlyDeparture` | CoalesceRemoveLeft | `return ! ($dayOff ?? $this->isDayOff($record, $zone));` | `dda032da8924dee4` |

### `TimesheetLedger` (days): 30

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 131 | `build` | RemoveArrayItem | `->select(['id', 'public_id', 'tenant_id', 'employee_id', 'shift_id', 'date', 'check_in', 'check_out', 'status'])` | `1497ad75b24d2b30` |
| 145 | `build` | RemoveArrayItem | `->select(['id', 'tenant_id', 'employee_id', 'date', 'metadata'])` | `056f29a5cfb9da80` |
| 145 | `build` | RemoveArrayItem | `->select(['id', 'tenant_id', 'employee_id', 'date', 'metadata'])` | `46e6cd31c4e0d1f6` |
| 145 | `build` | RemoveArrayItem | `->select(['id', 'tenant_id', 'employee_id', 'date', 'metadata'])` | `7bd93b3b180de4a0` |
| 145 | `build` | RemoveArrayItem | `->select(['id', 'tenant_id', 'employee_id', 'date', 'metadata'])` | `88c82a809ebe6b51` |
| 145 | `build` | RemoveArrayItem | `->select(['id', 'tenant_id', 'employee_id', 'date', 'metadata'])` | `eda13b3e655b2116` |
| 167 | `build` | CoalesceEqualToEqual | `$holidayDates = $holidaysByBranch[$employee->branch_id ?? 0] ??= $this->holidays->getHolidayDates(` | `384349d75f6c4c26` |
| 167 | `build` | CoalesceRemoveLeft | `$holidayDates = $holidaysByBranch[$employee->branch_id ?? 0] ??= $this->holidays->getHolidayDates(` | `7863caa8089a0f1e` |
| 177 | `build` | CoalesceRemoveLeft | `$rotationRestDays[$id] ?? [],` | `192f4783af3c45e9` |
| 190 | `build` | UnwrapArrayColumn | `$duplicates = array_fill_keys(array_column($tally['skipped'], 'record'), true);` | `3406bd5f736b3a98` |
| 200 | `build` | CoalesceRemoveLeft | `$shiftsByEmployee[$id][$day] ?? null,` | `2c4aab1083a03990` |
| 203 | `build` | CoalesceRemoveLeft | `$exceptions[$employee->public_id][$day] ?? null,` | `b7d7a32046ad6c3b` |
| 223 | `build` | RemoveArrayItem | `'employee' => $employee,` | `8c990ff3398a6217` |
| 230 | `build` | RemoveArrayItem | `return ['days' => $days, 'employees' => $result];` | `afe33500e1727c21` |
| 262 | `cell` | RemoveIntegerCast | `$workedMinutes = (int) $counted->sum(fn (AttendanceRecord $r): int => $r->workedMinutes());` | `e75859a87cef247c` |
| 265 | `cell` | RemoveIntegerCast | `$late = (int) $counted->sum(fn (AttendanceRecord $r): int => $this->attendance->lateMinutes($r, $zone, $dayOff));` | `290f698b51a1b71a` |
| 266 | `cell` | RemoveIntegerCast | `$early = (int) $counted->sum(fn (AttendanceRecord $r): int => $this->attendance->earlyMinutes($r, $zone, $dayOff));` | `125211571989e043` |
| 293 | `cell` | RemoveArrayItem | `'worked' => $worked,` | `3c4180079132c03c` |
| 301 | `cell` | RemoveArrayItem | `'records' => $attended->map(fn (AttendanceRecord $r): string => $r->public_id)->values()->all(),` | `b8f16c80533bf2c1` |
| 303 | `cell` | RemoveArrayItem | `'exception' => $exception,` | `2d27e834c92b9ed2` |
| 323 | `workdayCode` | RemoveArrayItem | `&& in_array($exception['type'], [AttendanceReconciliation::TYPE_MISSED_PUNCH, AttendanceReconciliation::TYPE_AUTO_CHECKOUT], true)` | `d02dd8a4ab10a04d` |
| 323 | `workdayCode` | RemoveArrayItem | `&& in_array($exception['type'], [AttendanceReconciliation::TYPE_MISSED_PUNCH, AttendanceReconciliation::TYPE_AUTO_CHECKOUT], true)` | `d8ad83e84893d727` |
| 351 | `totals` | RemoveArrayItem | `'leave_by_code' => [],` | `d03ea1f5cc878879` |
| 363 | `totals` | RemoveArrayItem | `'overtime_by_day' => $tally['by_day'],` | `6ab8d028f9efd991` |
| 364 | `totals` | RemoveArrayItem | `'overtime_skipped' => $tally['skipped'],` | `ae9ea23ba03bb20e` |
| 405 | `totals` | CoalesceRemoveLeft | `$key = ($code ?? TimesheetCode::OTHER_LEAVE)->value;` | `e12a74ff8c36cd09` |
| 406 | `totals` | CoalesceRemoveLeft | `$totals['leave_by_code'][$key] = ($totals['leave_by_code'][$key] ?? 0) + 1;` | `6533f28ea39c36c6` |
| 461 | `consistent` | RemoveIntegerCast | `$workedMinutes += (int) $attended` | `413226bb435a968e` |
| 493 | `exceptionsByEmployee` | CoalesceRemoveLeft | `$current = $byEmployee[$row['employee_public_id']][$exception['date']] ?? null;` | `395c7e763f4302f6` |
| 500 | `exceptionsByEmployee` | AlwaysReturnEmptyArray | `return $byEmployee;` | `69d2df80bbf935e7` |

### `ExpectedDays` (days): 13

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 64 | `forEmployee` | CoalesceRemoveLeft | `$leave = $this->leaveDays($employee->tenant_id, [$employee->id], $from, $to)[$employee->id] ?? [];` | `0e2c985b2ee220a9` |
| 64 | `forEmployee` | RemoveArrayItem | `$leave = $this->leaveDays($employee->tenant_id, [$employee->id], $from, $to)[$employee->id] ?? [];` | `76625cfb85d577b8` |
| 72 | `forEmployee` | AlwaysReturnEmptyArray | `return $days;` | `86ae9ce66803d768` |
| 97 | `onDate` | CoalesceEqualToEqual | `$holidaysByBranch[$branch ?? 0] ??= $this->holidays->getHolidayDates(` | `cea895ed811e3af5` |
| 142 | `between` | CoalesceRemoveLeft | `$branch = $employee->branch_id ?? 0;` | `27dd39ae62e226a6` |
| 143 | `between` | CoalesceEqualToEqual | `$holidaysByBranch[$branch] ??= $this->holidays->getHolidayDates(` | `83c49a39efac67cf` |
| 195 | `leaveBetween` | RemoveArrayItem | `->with(['leaveType' => fn ($q) => $q->withTrashed()])` | `50b901d52d36f7b9` |
| 198 | `leaveBetween` | RemoveArrayItem | `->get(['id', 'employee_id', 'leave_type_id', 'start_date', 'end_date', 'days']);` | `3fec84a5de0a62fb` |
| 209 | `leaveBetween` | RemoveStringCast | `'kind' => $type === null ? LeaveType::KIND_LEAVE : (string) $type->kind,` | `6adfb9e91292b283` |
| 211 | `leaveBetween` | RemoveNullSafeOperator | `'type_code' => $type?->code,` | `6b4dd2fad04187a9` |
| 212 | `leaveBetween` | RemoveDoubleCast | `'half_day' => $startDay === $endDay && (float) $request->days < 1.0,` | `922a6c241a0323c4` |
| 213 | `leaveBetween` | RemoveArrayItem | `'is_paid' => $type === null \|\| $type->is_paid,` | `eb4bc4066ac00bb7` |
| 220 | `leaveBetween` | CoalesceEqualToEqual | `$detail[$request->employee_id][$cursor->format('Y-m-d')] ??= $leave;` | `af2ef7411b11eaa6` |

### `EthiopianCalendar` (calendar): 5

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 99 | `pagumeDaysInRange` | CoalesceEqualToEqual | `$ethiopianYear ??= $y;` | `4d6d7fdc58bf2fe9` |
| 172 | `hijriYearsOverlapping` | RemoveArrayItem | `foreach ([$approx - 1, $approx, $approx + 1] as $hy) {` | `27902a93c3f65d42` |
| 172 | `hijriYearsOverlapping` | RemoveArrayItem | `foreach ([$approx - 1, $approx, $approx + 1] as $hy) {` | `8260bd60b4ab53e9` |
| 172 | `hijriYearsOverlapping` | RemoveArrayItem | `foreach ([$approx - 1, $approx, $approx + 1] as $hy) {` | `f8133768872ce855` |
| 182 | `hijriYearsOverlapping` | AlwaysReturnEmptyArray | `return $years;` | `467ec10816dd6014` |

### `LeaveBalanceService` (leave): 10

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 25 | `yearlyEntitlement` | RemoveIntegerCast | `$every = (int) $leaveType->seniority_every_years;` | `4155dec2e97e3d25` |
| 26 | `yearlyEntitlement` | RemoveDoubleCast | `$extra = (float) $leaveType->seniority_extra_days;` | `f3a3748c5d2cae92` |
| 44 | `monthsEmployed` | CoalesceEqualToEqual | `$leaveYear ??= LeaveYear::forTenantId($employee->tenant_id);` | `e71689b0d36efef2` |
| 76 | `getOrCreateBalance` | CoalesceRemoveLeft | `: $this->yearlyEntitlement($employee, $leaveType, ($leaveYear ?? LeaveYear::forTenantId($employee->tenant_id))->starts($year));` | `532706c9ae5d253f` |
| 80 | `getOrCreateBalance` | RemoveArrayItem | `'tenant_id' => $employee->tenant_id,` | `b4c20b8bd2ab4ef0` |
| 87 | `getOrCreateBalance` | RemoveArrayItem | `'used_days' => 0,` | `6faf7a8fd9e6384c` |
| 88 | `getOrCreateBalance` | RemoveArrayItem | `'carried_days' => 0,` | `d8aeeb6db4ddb6cf` |
| 89 | `getOrCreateBalance` | RemoveArrayItem | `'pending_days' => 0,` | `219ee56973cf2b93` |
| 150 | `accrueMonthly` | RemoveArrayItem | `->update(['entitled_days' => $targetEntitled, 'updated_at' => now()]);` | `9fb692d5fb6b7ab0` |
| 202 | `carryForward` | RemoveDoubleCast | `? min($remaining, (float) $leaveType->max_carry_days)` | `fe54eb1354ccea54` |

### `SickLeaveTiers` (leave): 7

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 190 | `shape` | CoalesceRemoveLeft | `$tenant = app(CurrentTenant::class)->tenantFor($employee->tenant_id) ?? Tenant::query()->findOrFail($employee->tenant_id);` | `de0711d70817aeb2` |
| 195 | `shape` | RemoveIntegerCast | `'full_months' => (int) ($tiers['full_months'] ?? 0),` | `a801fa3bcee43274` |
| 196 | `shape` | RemoveIntegerCast | `'half_months' => (int) ($tiers['half_months'] ?? 0),` | `4599f3d2d6858de5` |
| 197 | `shape` | CoalesceRemoveLeft | `'unpaid_months' => (int) ($tiers['unpaid_months'] ?? 0),` | `eaa51bf9e32b442d` |
| 237 | `datesBetween` | RemoveNullSafeOperator | `if ($type?->counts_calendar_days) {` | `1eefc7e9e1b7376e` |
| 268 | `requestsOf` | RemoveArrayItem | `->whereIn('status', $withPending ? [LeaveStatus::APPROVED, LeaveStatus::PENDING] : [LeaveStatus::APPROVED])` | `0aaff21e9f5bc26f` |
| 268 | `requestsOf` | RemoveArrayItem | `->whereIn('status', $withPending ? [LeaveStatus::APPROVED, LeaveStatus::PENDING] : [LeaveStatus::APPROVED])` | `804f0e5580680c5b` |

### `LeaveYear` (leave): 3

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 59 | `forTenant` | RemoveNullSafeOperator | `$settings = $tenant?->getAttribute('settings');` | `85d05ed7670c393d` |
| 62 | `forTenant` | RemoveNullSafeOperator | `return self::of(is_string($kind) ? $kind : self::DEFAULT, (string) ($tenant?->timezone ?: 'Africa/Addis_Ababa'));` | `0f4af99312b0218d` |
| 62 | `forTenant` | RemoveStringCast | `return self::of(is_string($kind) ? $kind : self::DEFAULT, (string) ($tenant?->timezone ?: 'Africa/Addis_Ababa'));` | `d201f1d0c7e2337f` |

### `LeaveDayCalculator` (leave): 2

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 34 | `calculateDays` | RemoveDoubleCast | `return (float) count($this->chargedDates($startDate, $endDate, $tenantId, $branchId, $employee));` | `ba36aa8c42c9ae7b` |
| 63 | `chargedDates` | RemoveStringCast | `->map(fn ($d) => $d instanceof Carbon ? $d->format('Y-m-d') : (string) $d)` | `a26831c011e1402c` |

### `ShiftMatcher` (shifts): 2

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 54 | `match` | RemoveArrayItem | `$assignment = $this->governing($this->candidates([$employee], $day, $day), $day);` | `f44bc3d4da3e9b76` |
| 300 | `shiftsBetween` | AlwaysReturnEmptyArray | `return $shifts;` | `b5cfd62d320d802b` |

### `ShiftRotationResolver` (shifts): 1

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 56 | `offsetFor` | RemoveIntegerCast | `$days = (int) round($from->diffInDays($to, false));` | `026acc5d2f1ede34` |

### `Shift` (shifts): 1

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 103 | `scheduledMinutesOn` | RemoveIntegerCast | `return max(0, (int) $start->diffInMinutes($end) - (int) $this->break_minutes);` | `d58dae74998e6f41` |

### `ShiftRotationStep` (shifts): 2

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 39 | `casts` | AlwaysReturnEmptyArray | `return [` | `65a3021ebe53b2b1` |
| 40 | `casts` | RemoveArrayItem | `'day_offset' => 'integer',` | `17d9c184891f1efa` |

### `AttendanceRecord` (overtime): 1

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 161 | `workedMinutes` | RemoveNullSafeOperator | `$breakMinutes = $this->shift?->break_minutes ?? 0;` | `1dae0171f6da47bc` |

### `PayrollEngine` (payroll-engine): 109

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 137 | `begin` | RemoveArrayItem | `'tenant_id' => $tenantId,` | `1bab8486d7843ccf` |
| 141 | `begin` | RemoveArrayItem | `'idempotency_key' => $idempotencyKey,` | `a4da26256b7d0f24` |
| 143 | `begin` | RemoveArrayItem | `'processed_by' => $processedBy,` | `6fb65a84ac36e741` |
| 144 | `begin` | RemoveArrayItem | `'processed_at' => now(),` | `a5b0ed6b0204391c` |
| 228 | `computeEntries` | RemoveArrayItem | `->with(['contracts' => fn ($q) => $q->where('salary_cents', '>', 0), 'salaryHistory'])` | `60ff4b1eb75b3eb4` |
| 313 | `computeEntries` | RemoveArrayItem | `->whereNotIn('employees.id', [...$done, ...$visited])` | `3df28029b83db267` |
| 313 | `computeEntries` | RemoveArrayItem | `->whereNotIn('employees.id', [...$done, ...$visited])` | `4ade186c627f8181` |
| 333 | `computeEntries` | RemoveIntegerCast | `$entries = (int) ($totals->entries ?? 0);` | `0071678ca8e13530` |
| 337 | `computeEntries` | RemoveArrayItem | `'employee_count' => $entries,` | `c5f2aa3cb4214ef6` |
| 339 | `computeEntries` | CoalesceRemoveLeft | `'gross_total_cents' => (int) ($totals->gross ?? 0),` | `59a32ef253e2518e` |
| 339 | `computeEntries` | RemoveArrayItem | `'gross_total_cents' => (int) ($totals->gross ?? 0),` | `a81cb1770e4edd86` |
| 340 | `computeEntries` | CoalesceRemoveLeft | `'net_total_cents' => (int) ($totals->net ?? 0),` | `b58ec2b56b98ccf3` |
| 340 | `computeEntries` | RemoveArrayItem | `'net_total_cents' => (int) ($totals->net ?? 0),` | `6028882b5991777b` |
| 340 | `computeEntries` | RemoveIntegerCast | `'net_total_cents' => (int) ($totals->net ?? 0),` | `636961ebe6953b29` |
| 341 | `computeEntries` | CoalesceRemoveLeft | `'tax_total_cents' => (int) ($totals->tax ?? 0),` | `129bec42b2042af0` |
| 341 | `computeEntries` | RemoveArrayItem | `'tax_total_cents' => (int) ($totals->tax ?? 0),` | `0e7fe6fc64ab53d1` |
| 341 | `computeEntries` | RemoveIntegerCast | `'tax_total_cents' => (int) ($totals->tax ?? 0),` | `5a1c45c24d58bb0c` |
| 347 | `computeEntries` | CoalesceRemoveLeft | `return new PayrollEntriesResult($completedHere ? $run->refresh() : ($run->fresh() ?? $run), $completedHere);` | `68871aa28fff92f5` |
| 365 | `lockRunStatus` | RemoveStringCast | `return $status === null ? null : (string) $status;` | `b262e0f847314c4a` |
| 394 | `preview` | RemoveArrayItem | `->with(['contracts' => fn ($q) => $q->where('salary_cents', '>', 0), 'salaryHistory'])` | `028e94f1d6f31388` |
| 419 | `preview` | RemoveArrayItem | `'next_after' => $more ? $last : null,` | `4b71796936126606` |
| 420 | `preview` | RemoveArrayItem | `'rules' => $rules,` | `07da0f94661e2ef6` |
| 421 | `preview` | RemoveArrayItem | `'tax_basis' => $taxBasis,` | `759502918bd0ac7e` |
| 422 | `preview` | RemoveArrayItem | `'pension_rule' => $pensionRule,` | `9423eaf462fd3a7c` |
| 515 | `approve` | RemoveArrayItem | `'approved_by' => $approvedBy,` | `26e2a003790676a3` |
| 516 | `approve` | RemoveArrayItem | `'approved_at' => now(),` | `e42dc134a84c258b` |
| 539 | `approve` | RemoveArrayItem | `AuditLog::record('payroll.balances_applied', $locked, ['movements' => $movements]);` | `4db0194bcf7befa3` |
| 714 | `contractSalaryFor` | RemoveIntegerCast | `if ((int) $contract->salary_cents <= 0) {` | `4acaccb344bdbeac` |
| 720 | `contractSalaryFor` | CoalesceRemoveLeft | `$effectiveEnd = $contract->ended_at ?? $contract->end_date;` | `413222a921f54b30` |
| 727 | `contractSalaryFor` | CoalesceRemoveLeft | `$effectiveEnd = $contract->ended_at ?? $contract->end_date;` | `e2f67767f069ac8e` |
| 733 | `contractSalaryFor` | CoalesceRemoveLeft | `$salary = ($atPeriodEnd ?? $overlapping->first())?->salary_cents;` | `9b0ccd4504d16584` |
| 735 | `contractSalaryFor` | RemoveIntegerCast | `return $salary !== null ? (int) $salary : null;` | `0e89baec7e8b0c04` |
| 762 | `prepare` | RemoveArrayItem | `+ ['brackets' => $this->taxCalculator->ladder($tenantId, $periodStart)],` | `7c91300beef4ad55` |
| 782 | `salaryFor` | RemoveIntegerCast | `$cents = (int) $employee->salary_cents;` | `860ac3f2fc6c47d0` |
| 783 | `salaryFor` | RemoveArrayItem | `$source = ['salary_source' => 'employee'];` | `e3dcbc5078a66966` |
| 789 | `salaryFor` | RemoveArrayItem | `'salary_source' => 'history',` | `c6d02f75181fd666` |
| 790 | `salaryFor` | RemoveArrayItem | `'salary_history_source' => $inForce->source,` | `1b609576a99bcfb4` |
| 791 | `salaryFor` | RemoveArrayItem | `'salary_effective_date' => $inForce->effective_date->toDateString(),` | `7bf2f2f0afac70ef` |
| 797 | `salaryFor` | RemoveArrayItem | `$source = ['salary_source' => 'contract'];` | `a3b5e4df80dd86a8` |
| 837 | `inputsChangedSince` | RemoveArrayItem | `->select(['id', 'employee_id', 'calculation_log'])` | `08119d1bd3b02895` |
| 837 | `inputsChangedSince` | RemoveArrayItem | `->select(['id', 'employee_id', 'calculation_log'])` | `1ac3885177c2404b` |
| 842 | `inputsChangedSince` | RemoveArrayItem | `->with(['contracts' => fn ($q) => $q->where('salary_cents', '>', 0), 'salaryHistory'])` | `309f4aa094ec624d` |
| 842 | `inputsChangedSince` | RemoveArrayItem | `->with(['contracts' => fn ($q) => $q->where('salary_cents', '>', 0), 'salaryHistory'])` | `423df4bdf70fed0e` |
| 851 | `inputsChangedSince` | CoalesceRemoveLeft | `$logged = $log['inputs']['basic_salary_cents'] ?? null;` | `b575215fb92a9940` |
| 855 | `inputsChangedSince` | CoalesceRemoveLeft | `if (version_compare((string) ($log['version'] ?? '0'), '1.9', '<')) {` | `a43c7143262c3868` |
| 855 | `inputsChangedSince` | RemoveStringCast | `if (version_compare((string) ($log['version'] ?? '0'), '1.9', '<')) {` | `da37890e108c65af` |
| 865 | `inputsChangedSince` | RemoveIntegerCast | `if ($this->salaryFor($employee, $start, $end)['cents'] !== (int) $logged) {` | `8e61a76804b69c17` |
| 871 | `inputsChangedSince` | CoalesceEqualToEqual | `$stillPayable ??= array_flip($this->payableEmployees($run->tenant_id, $start, $end)` | `0d522f6ecd1a10d7` |
| 911 | `attendanceFigures` | RemoveArrayItem | `'lateness_minutes' => $withLateness ? $this->decidedLateness($employee, $periodStart, $periodEnd)['minutes'] : null,` | `dd80957fd6a2107b` |
| 912 | `attendanceFigures` | RemoveArrayItem | `'unpaid_leave_days' => $this->gatherUnpaidLeaveDays($employee, $periodStart, $periodEnd),` | `0331b39035fbb34c` |
| 913 | `attendanceFigures` | RemoveArrayItem | `'sick_half_days' => $sick['half'],` | `05a62b12aa5c2adb` |
| 914 | `attendanceFigures` | RemoveArrayItem | `'sick_unpaid_days' => $sick['unpaid'],` | `70d86d99fcb80bae` |
| 1096 | `payableEmployeeMissing` | RemoveArrayItem | `->with(['contracts' => fn ($q) => $q->where('salary_cents', '>', 0), 'salaryHistory'])` | `b5eb6255e17466c8` |
| 1184 | `computeEntry` | RemoveArrayItem | `'version' => '1.11',` | `842368abedc759cf` |
| 1185 | `computeEntry` | RemoveArrayItem | `'calculated_at' => now()->toIso8601String(),` | `b04494fef1cafa3a` |
| 1198 | `computeEntry` | RemoveArrayItem | `'employee_id' => $employee->public_id,` | `ffe2cada6deac672` |
| 1200 | `computeEntry` | RemoveArrayItem | `...$salarySource,` | `a126c4388c1ec332` |
| 1202 | `computeEntry` | RemoveArrayItem | `'period_start' => $periodStart->toDateString(),` | `6779c99d64d5cbae` |
| 1203 | `computeEntry` | RemoveArrayItem | `'period_end' => $periodEnd->toDateString(),` | `886b781c3449e174` |
| 1204 | `computeEntry` | RemoveArrayItem | `'hire_date' => Carbon::parse($employee->hire_date)->toDateString(),` | `1a78b5b58d22a6b9` |
| 1206 | `computeEntry` | RemoveArrayItem | `'status' => $employee->status,` | `afe0b27e7a096045` |
| 1207 | `computeEntry` | RemoveArrayItem | `'pagumen_proration_strategy' => $pagumenStrategy,` | `994c6a4a17193e48` |
| 1208 | `computeEntry` | RemoveArrayItem | `'fiscal_year_start_month' => $fiscalYearStartMonth,` | `655eac6c01cf5be3` |
| 1258 | `computeEntry` | RemoveArrayItem | `'proration_factor' => $hireProrationFactor,` | `14ff5aab314b31f4` |
| 1267 | `computeEntry` | RemoveArrayItem | `'applied' => $pagumenApplied,` | `4200a24d12a6752f` |
| 1269 | `computeEntry` | RemoveArrayItem | `'pagume_total_days_in_year' => $pagume['pagume_length'],` | `60302323e2b9828d` |
| 1304 | `computeEntry` | RemoveIntegerCast | `$halfPayWithheld = 1000 * ((int) $halfPay['denominator'] - (int) $halfPay['numerator']) / (int) $halfPay['denominator'];` | `6db583579a412c03` |
| 1304 | `computeEntry` | RemoveIntegerCast | `$halfPayWithheld = 1000 * ((int) $halfPay['denominator'] - (int) $halfPay['numerator']) / (int) $halfPay['denominator'];` | `75a0055093910558` |
| 1304 | `computeEntry` | RemoveIntegerCast | `$halfPayWithheld = 1000 * ((int) $halfPay['denominator'] - (int) $halfPay['numerator']) / (int) $halfPay['denominator'];` | `c6f63ecd1c49a73a` |
| 1340 | `computeEntry` | RemoveIntegerCast | `$third = intdiv($proratedBasic * (int) $capRatio['numerator'], (int) $capRatio['denominator']);` | `36a534c751be5773` |
| 1340 | `computeEntry` | RemoveIntegerCast | `$third = intdiv($proratedBasic * (int) $capRatio['numerator'], (int) $capRatio['denominator']);` | `4f20c4a88d6fc352` |
| 1355 | `computeEntry` | RemoveArrayItem | `'minute_rate_cents' => round($minuteRate, 4),` | `b6227d33a691ff5a` |
| 1360 | `computeEntry` | RemoveArrayItem | `'capped' => $uncapped > $cap,` | `cc1976abddb5dd61` |
| 1363 | `computeEntry` | RemoveArrayItem | `'corrections' => $lateness['corrections'],` | `295c3d3c8ee34890` |
| 1368 | `computeEntry` | RemoveArrayItem | `'step' => 'absences',` | `41f8a0fd07468e2d` |
| 1370 | `computeEntry` | RemoveArrayItem | `'unexplained_absence_days' => $this->unexplainedAbsences($employee, $periodStart, $periodEnd),` | `4b8a1cce48016ce3` |
| 1398 | `computeEntry` | CoalesceRemoveLeft | `'rate' => $overtimeRates[$type] ?? null,` | `8a8fdfbf8df616d6` |
| 1398 | `computeEntry` | RemoveArrayItem | `'rate' => $overtimeRates[$type] ?? null,` | `0ab4b75ee34017ed` |
| 1406 | `computeEntry` | RemoveArrayItem | `'overtime_minutes' => $overtimeMinutes,` | `1c119dc52977a226` |
| 1410 | `computeEntry` | RemoveArrayItem | `'limits' => $this->overtimeLimits($employee, $overtimeByDay, $periodStart, $periodEnd, $rules),` | `9311d72ec3e0fd66` |
| 1412 | `computeEntry` | RemoveArrayItem | `'overlapping_records_skipped' => $overlappingSkipped,` | `4e5174b83fa99d62` |
| 1453 | `computeEntry` | RemoveArrayItem | `'rule' => $taxBasis,` | `831f14908686178a` |
| 1463 | `computeEntry` | RemoveArrayItem | `'contributory_cents' => $pension['contributory_cents'],` | `86662501eac222ac` |
| 1464 | `computeEntry` | RemoveArrayItem | `'employee_rate' => $pensionRule->employeeRate,` | `820b4c8f7208f6bb` |
| 1465 | `computeEntry` | RemoveArrayItem | `'employer_rate' => $pensionRule->employerRate,` | `ef8cb76e0ca7b001` |
| 1467 | `computeEntry` | RemoveArrayItem | `'exempt_reason' => $pension['exempt_reason'],` | `aa5c2c5858cde7e5` |
| 1487 | `computeEntry` | RemoveArrayItem | `'monthly_deduction_cents' => $loan->monthly_deduction_cents,` | `6dbfded508933762` |
| 1523 | `computeEntry` | RemoveArrayItem | `'outstanding_before_cents' => $costSharingOutstandingBefore,` | `24410c2b5b06d663` |
| 1559 | `computeEntry` | RemoveArrayItem | `'tenant_id' => $employee->tenant_id,` | `bd04d83430ff97f9` |
| 1612 | `gatherUnpaidLeaveDays` | RemoveDoubleCast | `$days += (float) $request->days;` | `a0224330896782e9` |
| 1655 | `unexplainedAbsences` | RemoveArrayItem | `->mapWithKeys(fn ($date): array => [Carbon::parse($date)->format('Y-m-d') => true])` | `81024a73117f1966` |
| 1665 | `unexplainedAbsences` | AlwaysReturnEmptyArray | `return $absent;` | `c02e85ecc6f2a5d2` |
| 1838 | `overtimeLimits` | CoalesceRemoveLeft | `$weeks[$weekStart] = ($weeks[$weekStart] ?? 0) + $minutes;` | `4720023e4700c2a6` |
| 1848 | `overtimeLimits` | AlwaysReturnEmptyArray | `return [` | `6d233bb3a695440d` |
| 1849 | `overtimeLimits` | RemoveArrayItem | `'daily_limit_minutes' => $dailyLimit,` | `669d7558da9cbbec` |
| 1850 | `overtimeLimits` | RemoveArrayItem | `'days_over_daily_limit' => $overOwn,` | `e72e68e3ce605065` |
| 1851 | `overtimeLimits` | RemoveArrayItem | `'legal_daily_limit_minutes' => $legalDaily,` | `37dd9c67c3c585f2` |
| 1852 | `overtimeLimits` | RemoveArrayItem | `'days_over_legal_daily_limit' => $overLegal,` | `e6013032da2ea63f` |
| 1853 | `overtimeLimits` | RemoveArrayItem | `'legal_weekly_limit_minutes' => $legalWeekly,` | `d90e3d7c975f4e5c` |
| 1854 | `overtimeLimits` | RemoveArrayItem | `'weeks_over_legal_weekly_limit' => $weeksOver,` | `2d68887cc701c930` |
| 1855 | `overtimeLimits` | RemoveArrayItem | `'requires_approval' => $requiresApproval,` | `9a697be431c7afaf` |
| 1856 | `overtimeLimits` | RemoveArrayItem | `'days_over_approved' => $overApproved,` | `d026db4c164ec8db` |
| 1920 | `decidedLatenessOf` | RemoveIntegerCast | `$minutes += (int) ($record->metadata['pay_deduct_minutes'] ?? 0);` | `e5878011f194a851` |
| 1921 | `decidedLatenessOf` | CoalesceRemoveLeft | `if (is_string($record->metadata['lateness_correction_id'] ?? null)) {` | `b12da109d237d70e` |
| 1932 | `latenessDeductionEnabled` | CoalesceEqualToEqual | `return $this->latenessDeductions[$tenantId] ??= (bool) AttendanceSetting::query()` | `f9c8248c6a540c1c` |
| 1940 | `overtimeRequiresApproval` | CoalesceEqualToEqual | `return $this->overtimeApprovalRequired[$tenantId] ??= (bool) AttendanceSetting::query()` | `fe39a9b3a41b4d7a` |
| 1951 | `dailyOvertimeLimit` | CoalesceEqualToEqual | `return $this->dailyOvertimeLimits[$tenantId] ??= (int) (` | `0b9977f167958df5` |
| 1951 | `dailyOvertimeLimit` | RemoveIntegerCast | `return $this->dailyOvertimeLimits[$tenantId] ??= (int) (` | `a51e0ef03e57c71c` |
| 1952 | `dailyOvertimeLimit` | CoalesceRemoveLeft | `AttendanceSetting::query()->where('tenant_id', $tenantId)->value('ot_daily_cap_minutes')` | `6440c010f0cd9646` |

### `PensionCalculator` (payroll-parts): 10

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 42 | `rule` | CoalesceRemoveLeft | `$key = ($tenantId ?? 'platform').'\|'.$scheme.'@'.$asOf->format('Y-m-d');` | `a1a4f1ab70220292` |
| 42 | `rule` | ConcatRemoveLeft | `$key = ($tenantId ?? 'platform').'\|'.$scheme.'@'.$asOf->format('Y-m-d');` | `04e5305a149e9d0c` |
| 42 | `rule` | ConcatRemoveLeft | `$key = ($tenantId ?? 'platform').'\|'.$scheme.'@'.$asOf->format('Y-m-d');` | `2a715699724a9191` |
| 42 | `rule` | ConcatRemoveRight | `$key = ($tenantId ?? 'platform').'\|'.$scheme.'@'.$asOf->format('Y-m-d');` | `00a4c1b2eb8ff7df` |
| 42 | `rule` | ConcatRemoveRight | `$key = ($tenantId ?? 'platform').'\|'.$scheme.'@'.$asOf->format('Y-m-d');` | `091bede44dd0073d` |
| 42 | `rule` | ConcatRemoveRight | `$key = ($tenantId ?? 'platform').'\|'.$scheme.'@'.$asOf->format('Y-m-d');` | `7cced21b5715ace6` |
| 42 | `rule` | ConcatSwitchSides | `$key = ($tenantId ?? 'platform').'\|'.$scheme.'@'.$asOf->format('Y-m-d');` | `007bfc86802a81e8` |
| 42 | `rule` | ConcatSwitchSides | `$key = ($tenantId ?? 'platform').'\|'.$scheme.'@'.$asOf->format('Y-m-d');` | `17018733dc625073` |
| 42 | `rule` | ConcatSwitchSides | `$key = ($tenantId ?? 'platform').'\|'.$scheme.'@'.$asOf->format('Y-m-d');` | `3c2396a17bee6171` |
| 42 | `rule` | ConcatSwitchSides | `$key = ($tenantId ?? 'platform').'\|'.$scheme.'@'.$asOf->format('Y-m-d');` | `54f0070aebacf55e` |

### `Cents` (payroll-parts): 5

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 79 | `scaledRate` | CoalesceRemoveLeft | `$value = self::multiply((int) $m[2], self::RATE_SCALE) + (int) str_pad($m[3] ?? '', 4, '0');` | `fe7e7f8ed67ebf71` |
| 79 | `scaledRate` | EmptyStringToNotEmpty | `$value = self::multiply((int) $m[2], self::RATE_SCALE) + (int) str_pad($m[3] ?? '', 4, '0');` | `c8d41308d3f56e4f` |
| 79 | `scaledRate` | RemoveIntegerCast | `$value = self::multiply((int) $m[2], self::RATE_SCALE) + (int) str_pad($m[3] ?? '', 4, '0');` | `ea7eacc90d34de1d` |
| 79 | `scaledRate` | UnwrapStrPad | `$value = self::multiply((int) $m[2], self::RATE_SCALE) + (int) str_pad($m[3] ?? '', 4, '0');` | `3e2975df103b3e2f` |
| 84 | `scaledRate` | RemoveDoubleCast | `return (int) round(((float) $rate) * self::RATE_SCALE);` | `5c423e4580e8d157` |

### `OvertimeCalculator` (payroll-parts): 10

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 73 | `minimumRates` | CoalesceEqualToEqual | `$asOf ??= Carbon::today();` | `de12cf69ec81b6fd` |
| 77 | `minimumRates` | UnwrapArrayMap | `return array_map(floatval(...), $set->list('overtime.minimum_rates'));` | `14dd70ae8f12ce15` |
| 92 | `ratesFor` | CoalesceEqualToEqual | `$asOf ??= Carbon::today();` | `b763b3936e28395c` |
| 93 | `ratesFor` | ConcatRemoveLeft | `$key = ($tenantId ?? 'platform').'@'.$asOf->format('Y-m-d');` | `1acb0d720d532a47` |
| 93 | `ratesFor` | ConcatRemoveLeft | `$key = ($tenantId ?? 'platform').'@'.$asOf->format('Y-m-d');` | `90694ed4caf3fdee` |
| 93 | `ratesFor` | ConcatRemoveRight | `$key = ($tenantId ?? 'platform').'@'.$asOf->format('Y-m-d');` | `58e0d61dcbbc2822` |
| 93 | `ratesFor` | ConcatRemoveRight | `$key = ($tenantId ?? 'platform').'@'.$asOf->format('Y-m-d');` | `9284264694d77cc4` |
| 93 | `ratesFor` | ConcatSwitchSides | `$key = ($tenantId ?? 'platform').'@'.$asOf->format('Y-m-d');` | `5e84e440508a2d8b` |
| 93 | `ratesFor` | ConcatSwitchSides | `$key = ($tenantId ?? 'platform').'@'.$asOf->format('Y-m-d');` | `ce83f0f77e83c84f` |
| 121 | `ratesFor` | RemoveDoubleCast | `$rates[$type] = max((float) $formula[$type], $minimums[$type]);` | `26086adfb0947f01` |

### `CostSharingService` (payroll-parts): 3

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 57 | `calculateDeduction` | RemoveDoubleCast | `$rateScaled = (int) round((float) $obligation->deduction_rate_percent * 100);` | `76a0c0c099c0b94b` |
| 80 | `applyDeduction` | RemoveArrayItem | `'status' => $newOutstanding === 0` | `de1929fa0231eaa9` |
| 83 | `applyDeduction` | RemoveArrayItem | `'completed_at' => $newOutstanding === 0 ? now() : $obligation->completed_at,` | `4c9de58626c69190` |

### `TaxCalculator` (payroll-parts): 12

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 92 | `basis` | AlwaysReturnEmptyArray | `return [` | `ab7e1783c873f495` |
| 93 | `basis` | RemoveArrayItem | `'legal_reference' => $resolved['legal_reference'],` | `461c855de9db02f5` |
| 94 | `basis` | RemoveArrayItem | `'effective_from' => $resolved['effective_from'],` | `7f4ba22a4d6a20dc` |
| 95 | `basis` | RemoveArrayItem | `'source' => $resolved['source'],` | `1d895d78ac1e50ee` |
| 104 | `resolve` | CoalesceRemoveLeft | `$key = ($tenantId ?? 'platform').'@'.$asOf->format('Y-m-d');` | `586e779c63fd1367` |
| 104 | `resolve` | ConcatRemoveLeft | `$key = ($tenantId ?? 'platform').'@'.$asOf->format('Y-m-d');` | `7560abe931bfcdf6` |
| 104 | `resolve` | ConcatRemoveRight | `$key = ($tenantId ?? 'platform').'@'.$asOf->format('Y-m-d');` | `1974468c748c3676` |
| 104 | `resolve` | ConcatSwitchSides | `$key = ($tenantId ?? 'platform').'@'.$asOf->format('Y-m-d');` | `40e8452c193913b2` |
| 131 | `resolve` | RemoveIntegerCast | `'min' => (int) $b->min_amount_cents,` | `1944630ccf7a8c67` |
| 133 | `resolve` | RemoveIntegerCast | `'max' => $b->max_amount_cents ? (int) $b->max_amount_cents : null,` | `b3b3c48c27bb62bb` |
| 134 | `resolve` | RemoveDoubleCast | `'rate' => (float) $b->rate,` | `e9c991505b7d541a` |
| 135 | `resolve` | RemoveIntegerCast | `'deduction' => (int) $b->deduction_cents,` | `58a05e48f4451f78` |

### `AllowanceService` (payroll-parts): 5

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 43 | `resolve` | CoalesceEqualToEqual | `$rules = $this->rulesByTenant[$employee->tenant_id] ??= PayrollRule::query()` | `93ff37f551ed50df` |
| 66 | `resolve` | RemoveBooleanCast | `$isTaxable = (bool) $rule->is_taxable;` | `f118fdf8c55f33b1` |
| 69 | `resolve` | RemoveStringCast | `'name' => (string) $rule->name,` | `1ff91587d03eacf9` |
| 70 | `resolve` | RemoveStringCast | `'type' => (string) $rule->type,` | `934aa8f3d87c858f` |
| 97 | `amountFor` | RemoveIntegerCast | `default => (int) ($formula['amount_cents'] ?? 0), // 'fixed'` | `33721aa58d98fff1` |

## Bucket C: removed calls and everything else

### `AttendanceEngine` (engine): 23

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 65 | `record` | RemoveMethodCall | `$this->discardPhoto($input->photoPath);` | `b45a68c05a397f6d` |
| 169 | `decide` | RemoveEarlyReturn | `return new AttendanceResult($existing, wasDuplicate: true, punch: 'check_out', outcome: $this->outcomeFor($existing, 'check_out'));` | `f33f070adeb7132e` |
| 249 | `enforceDevice` | RemoveEarlyReturn | `return $input;` | `3213e0174472896d` |
| 289 | `processAuto` | RemoveMethodCall | `$this->logPunch($open, $input, 'check_in', $now, 'duplicate');` | `c7f695bfb30b7db5` |
| 318 | `duplicateCheckOut` | RemoveMethodCall | `$this->logPunch($closed, $input, 'check_out', $now, 'duplicate');` | `92704b52a4456dff` |
| 331 | `outcomeFor` | RemoveEarlyReturn | `return $this->isEarlyDeparture($record, $zone)` | `70df6571831a0e5e` |
| 374 | `loggedSource` | AlwaysReturnNull | `return AttendanceSource::tryFrom((string) ($entry['source'] ?? ''));` | `f241c3ee3af3f0d0` |
| 399 | `logPunch` | RemoveMethodCall | `$record->update(['metadata' => $this->punchLog($record->metadata ?? [], $input, $kind, $at, $outcome)]);` | `94671654f59f373f` |
| 588 | `rejoinDay` | RemoveMethodCall | `AuditLog::record('attendance.day_rejoined', $record, [` | `13fc12765fdcd454` |
| 595 | `rejoinDay` | RemoveMethodCall | `$this->risk->score($record, $input, $employee, $settings, 'check_in', $flags);` | `8e2d1fb4c1148085` |
| 599 | `rejoinDay` | RemoveMethodCall | `AttendanceRecorded::dispatch($record);` | `0a61ff80a8f360d7` |
| 601 | `rejoinDay` | RemoveMethodCall | `$this->webhook($record->tenant_id, 'attendance.checked_in', AttendanceWebhookPayload::of($record, $employee));` | `00021460ab2b3485` |
| 785 | `processCheckIn` | RemoveMethodCall | `$this->logPunch($open, $input, 'check_in', $now, 'duplicate');` | `8b372f0f9104afc8` |
| 878 | `processCheckIn` | RemoveMethodCall | `AuditLog::record('attendance.conflict_'.$resolution->action, $record, [` | `23f7c24e2a1f208b` |
| 888 | `processCheckIn` | RemoveMethodCall | `$this->reclassify($record);` | `007cee63a6a511ed` |
| 892 | `processCheckIn` | RemoveMethodCall | `$this->logPunch($record, $input, 'check_in', $now, $resolution->action);` | `f602aa18c2d705cf` |
| 896 | `processCheckIn` | RemoveMethodCall | `$this->risk->score($record, $input, $employee, $settings, 'check_in', $flags);` | `32a86813a37636cb` |
| 900 | `processCheckIn` | RemoveMethodCall | `AttendanceRecorded::dispatch($record);` | `49a058a3322bb031` |
| 910 | `processCheckIn` | RemoveMethodCall | `$this->webhook($record->tenant_id, 'attendance.checked_in', AttendanceWebhookPayload::of($record, $employee));` | `74a981fa2df6ae0d` |
| 1005 | `processCheckOut` | RemoveMethodCall | `AuditLog::record('attendance.auto_checkout_replaced', $record, [` | `ddea54ce478bf6c4` |
| 1018 | `processCheckOut` | RemoveMethodCall | `$this->risk->score($record, $input, $employee, $settings, 'check_out', $flags);` | `c0b5d2deb88b5536` |
| 1022 | `processCheckOut` | RemoveMethodCall | `AttendanceRecorded::dispatch($record);` | `5d799f35177d31bc` |
| 1024 | `processCheckOut` | RemoveMethodCall | `$this->webhook($record->tenant_id, 'attendance.checked_out', AttendanceWebhookPayload::of($record, $employee));` | `042f4c9676a0ff61` |

### `TimesheetLedger` (days): 4

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 325 | `workdayCode` | RemoveEarlyReturn | `return TimesheetCode::MISSING_PUNCH;` | `b0fdd321a0cdb5ca` |
| 329 | `workdayCode` | RemoveEarlyReturn | `return TimesheetCode::LATE;` | `e1a3aafe606a4480` |
| 490 | `exceptionsByEmployee` | ForeachEmptyIterable | `foreach ($this->reconciliation->forPeriod($tenant, $from, $to)['employees'] as $row) {` | `d8633130c3a39a35` |
| 491 | `exceptionsByEmployee` | ForeachEmptyIterable | `foreach ($row['exceptions'] as $exception) {` | `600e85be407bdff7` |

### `ExpectedDays` (days): 1

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 68 | `forEmployee` | ForeachEmptyIterable | `foreach ($working as $day => $works) {` | `2a13bdb4fe05c7b1` |

### `EthiopianCalendar` (calendar): 1

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 172 | `hijriYearsOverlapping` | ForeachEmptyIterable | `foreach ([$approx - 1, $approx, $approx + 1] as $hy) {` | `8123322adfd976d7` |

### `LeaveBalanceService` (leave): 3

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 61 | `monthsEmployed` | RemoveEarlyReturn | `return 0;` | `75913c04800ec9b9` |
| 132 | `accrueMonthly` | ContinueToBreak | `continue;` | `245ff800063bc036` |
| 188 | `carryForward` | ContinueToBreak | `continue;` | `e508a99724dc7e41` |

### `SickLeaveTiers` (leave): 0

None.

### `LeaveYear` (leave): 0

None.

### `LeaveDayCalculator` (leave): 0

None.

### `ShiftMatcher` (shifts): 5

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 125 | `rotationRestDaysBetween` | RemoveEarlyReturn | `return [];` | `29760390d476d7bb` |
| 286 | `shiftsBetween` | ForeachEmptyIterable | `foreach ($employees as $employee) {` | `7784bffb73ab2b29` |
| 292 | `shiftsBetween` | ForAlwaysFalse | `for ($day = Carbon::parse($from->format('Y-m-d')); $day->lessThanOrEqualTo($end); $day = $day->addDay()) {` | `9d4e95828c3b247f` |
| 323 | `shiftOn` | AlwaysReturnNull | `return $shift !== null && $shift->isWorkingDay($date) ? $shift : null;` | `b241c6a9351db124` |
| 471 | `defaultOn` | AlwaysReturnNull | `return $default['rotation'] !== null` | `12fd472e1c7e129b` |

### `ShiftRotationResolver` (shifts): 0

None.

### `Shift` (shifts): 0

None.

### `ShiftRotationStep` (shifts): 0

None.

### `AttendanceRecord` (overtime): 0

None.

### `PayrollEngine` (payroll-engine): 13

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 286 | `computeEntries` | ForeachEmptyIterable | `foreach ($employees as $employee) {` | `7d3e043b91da9511` |
| 474 | `approve` | RemoveMethodCall | `ImpersonationRestricted::unlessOrganisation('PayrollEngine::approve');` | `85df81cd46f64937` |
| 493 | `approve` | RemoveMethodCall | `app(AttendanceInputsCheck::class)->assertUnchanged($this, $locked, $deadline);` | `01d7c3b28d213aaf` |
| 539 | `approve` | RemoveMethodCall | `AuditLog::record('payroll.balances_applied', $locked, ['movements' => $movements]);` | `d2104906a8d376b5` |
| 834 | `inputsChangedSince` | RemoveMethodCall | `PayrollEntry::query()` | `f6bef17ff791b8a3` |
| 848 | `inputsChangedSince` | ForeachEmptyIterable | `foreach ($entries as $entry) {` | `1c6ec737326b744c` |
| 1095 | `payableEmployeeMissing` | RemoveMethodCall | `$this->payableEmployees($run->tenant_id, $start, $end)` | `5009d98a08cdf6cc` |
| 1098 | `payableEmployeeMissing` | ForeachEmptyIterable | `foreach ($employees as $employee) {` | `299e22161ecc7484` |
| 1644 | `unexplainedAbsences` | RemoveEarlyReturn | `return [];` | `2fd32f34e7b01137` |
| 1659 | `unexplainedAbsences` | ForeachEmptyIterable | `foreach ($this->expectedDays->forEmployee($employee, Carbon::parse($first), Carbon::parse($last)) as $day => $kind) {` | `c6d82817fe4016e2` |
| 1694 | `unexplainedAbsencesFor` | RemoveEarlyReturn | `return [];` | `8c6aebd802b756e9` |
| 1824 | `overtimeLimits` | ForeachEmptyIterable | `foreach ($byDay as $day => $minutes) {` | `075ab906b8144301` |
| 1842 | `overtimeLimits` | ForeachEmptyIterable | `foreach ($weeks as $weekStart => $minutes) {` | `2df14d0187bd3557` |

### `PensionCalculator` (payroll-parts): 3

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 45 | `rule` | RemoveEarlyReturn | `return $this->ruleCache[$key];` | `61beef83136fb793` |
| 54 | `rule` | ForeachEmptyIterable | `foreach ($lineage as $type) {` | `16c6eb516aba8b73` |
| 158 | `contractExemption` | RemoveEarlyReturn | `return null;` | `4b5e15f477ced3f7` |

### `Cents` (payroll-parts): 1

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 81 | `scaledRate` | RemoveEarlyReturn | `return $m[1] === '-' ? -$value : $value;` | `c1bcc1b00f245a1b` |

### `OvertimeCalculator` (payroll-parts): 2

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 47 | `calculate` | RemoveEarlyReturn | `return 0;` | `f59397feb31c4f60` |
| 96 | `ratesFor` | RemoveEarlyReturn | `return $this->rateCache[$key];` | `20243e3b0c9a512b` |

### `CostSharingService` (payroll-parts): 0

None.

### `TaxCalculator` (payroll-parts): 2

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 107 | `resolve` | RemoveEarlyReturn | `return $this->cache[$key];` | `914bf8ea4e2bb747` |
| 118 | `resolve` | ForeachEmptyIterable | `foreach ($lineage as $type) {` | `613d115cbc302cb8` |

### `AllowanceService` (payroll-parts): 1

| Line | Method | Mutator | Source line at `6228bb7b67` | Id |
|---:|---|---|---|---|
| 63 | `resolve` | ContinueToBreak | `continue;` | `6c6dedf598fa18f2` |
