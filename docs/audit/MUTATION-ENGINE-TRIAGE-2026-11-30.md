# The triage of the attendance engine's surviving mutants (2026-11-30)

**At a glance.** The first mutation run of the accuracy suite (2026-11-30, [MUTATION-RUN-2026-11-30.md](MUTATION-RUN-2026-11-30.md)) left 110 arithmetic and condition changes in `AttendanceEngine` that no accuracy test noticed. This document sorts them: 28 a golden case can catch, 27 a case could catch only if the harness read one more field of the engine's answer, 46 outside what a case can express, 7 that cannot change any result, 2 that wait on an Undecided rule. It then records what was done: 16 scenarios, whose expected values were typed by two authors who never saw the engine and used only where both agreed, became 16 golden cases. Whether each case agrees with the engine and the oracle is in "What was done with it". The register gaps found along the way are listed in section 4 and in "Register gaps found by the hand values", and are not yet ruled on.

## What was done with it

The triage proposed scenarios S-001 to S-027 (section 3). Seventeen of them were given to two authors who had never seen the engine, as inputs only, with the rule register and the guide to writing a case. Each derived the expected values alone. A field was used only where both gave the same value and neither marked it not settled; everything else is left out of the cases on purpose. The scenarios were renumbered H-01 to H-17 for the authors (H-01 to H-14 are S-001 to S-014, H-15 is S-018, H-16 is S-019, H-17 is S-020). H-11 (S-011) was dropped, see below.

| Scenario | Case id | File | Survivor lines it is aimed at | Fields asserted |
|---|---|---|---|---|
| H-01 (S-001) | GC-DAY-017 | `cases/day.php` | 654, 696 | outcomes, check-out, worked, overtime |
| H-02 (S-002) | GC-DAY-018 | `cases/day.php` | 887 | live, check-in, status, late |
| H-03 (S-003) | GC-STATUS-010 | `cases/status.php` | 1111 | late |
| H-04 (S-004) | GC-EARLY-006 | `cases/status.php` | 1124 | early |
| H-05 (S-005) | GC-DAY-019 | `cases/day.php` | 818 | live, conflicts, check-in and check-out of both records |
| H-06 (S-006) | GC-DAY-020 | `cases/day.php` | 818 | live, conflicts, the day's live count, check-in, check-out |
| H-07 (S-007) | GC-NIGHT-005 | `cases/night.php` | 703, 707 | outcomes, check-out, worked, overtime |
| H-08 (S-008) | GC-NIGHT-006 | `cases/night.php` | 707 | outcomes, check-out, worked, overtime |
| H-09 (S-009) | GC-NIGHT-007 | `cases/night.php` | 707 | outcomes, check-out |
| H-10 (S-010) | GC-NIGHT-008 | `cases/night.php` | 271, 703 | live, check-out, worked |
| H-12 (S-012) | GC-AUTO-005 | `cases/day.php` | 696 | outcomes, check-out, worked, overtime |
| H-13 (S-013) | GC-AUTO-006 | `cases/day.php` | 726 | outcomes, check-out, worked, overtime |
| H-14 (S-014) | GC-BREAK-006 | `cases/day.php` | 184, 975 | outcomes, live, check-out, status, worked, breaks |
| H-15 (S-018) | GC-REST-003 | `cases/overtime.php` | 1064 | status, late, early |
| H-16 (S-019) | GC-DAY-021 | `cases/day.php` | 161, 169, 975 | outcomes, check-out |
| H-17 (S-020) | GC-BREAK-007 | `cases/day.php` | 488 | outcomes, live, the live count of 2026-10-15 |

**Left unasserted, and why** (the authors' disagreement or "not settled", in every case):

- H-02: the outcome of the second punch. AR-DAY-03 does not state what a merged punch is told.
- H-03 and H-04: the status. AR-STATUS-07 and AR-CLOCK-06 are Undecided; neither reading changes the minutes, so the minutes are asserted.
- H-05: the worked minutes of both records. AR-MIN-08 is Undecided.
- H-06: the break list. No rule says which open record the 08:00 check-out closes.
- H-09: the reason code of the refusal. The register names none. The case uses `no_open_check_in`, the code GC-NIGHT-003 and GC-DAY-003 already use for a check-out with nothing to close; that is those cases' wording and not a register value. The format cannot assert a refusal without its code.
- H-13: the flag that says the record is still marked as closed by the automatic job. Both authors needed an assumption the register does not make.

**Blocked on the register.** S-011 (H-11) was given to the authors and dropped: author A found it not settled, and author B reached values only under one reading of AR-DAY-06 against AR-AUTO-03. S-015, S-016, S-017 and S-021 were not given to them, because the triage had already found that the register does not settle the answer. All five stay in section 3 with their reasons.

**Not attempted.** The 27 survivors that need a field the harness does not read (`AttendanceResult::$punch`, the outcome code, minutes and method, the refusal's `permanent` flag) are untouched: S-022 to S-027. No rule states those answers, so there is nothing to type a value from.

**Harness changes** (tests and test support only; nothing under `api/app`):

- `fixtures/shifts.php` gains `S4`, S1 with grace 0 and early departure 0. The generated months draw only `S1`, `S2`, `S3` and no shift, by name; the leave and payroll fixtures name their shifts too; nothing iterates over the file. No existing run changes.
- `GoldenCasesTest` now sends a case through `accuracySend()`, the helper the generated months already use and the oracle's adapter already mirrors, so that `auto_runs` (the automatic check-out job between punches) is honoured. The old inline code ran the job once, after the punches, for a case with `setup.auto_checkout`; `accuracySend()` does the same for `auto_run_at` and sends an identical key (`acc-<id>-<n>`) for each punch. The four existing cases that use the job (GC-AUTO-001 to GC-AUTO-004) are unchanged and pass as before.
- `OracleComparer` reads a `records` list (one entry per live record, each naming only the fields it asserts) field by field, as the engine side already did. It had compared the whole list with the oracle's complete records, so a partial list could never agree. No existing case uses `records`. The oracle itself is untouched.

**Result.** The sixteen cases were run against the engine and against the oracle. All sixteen agree with the engine and with the oracle: no hand value had to be left disagreeing, so `findings.php` and `oracle-findings.php` stay empty and nothing is recorded as a finding. A case that agrees with the engine does not by itself show that it kills the mutant it was written for (see below); it shows only that the hand value, the engine and the oracle say the same.

**Measured.** The `engine` group was run again on this branch with the sixteen cases in place ([run 46442904361](https://github.com/syntax-ict/Ethr.et/actions/runs/46442904361), accuracy suite, the same 480 mutants of the same unchanged `AttendanceEngine.php`). Before the run, the ids the cases were meant to kill were written down: 24, all of them CATCH survivors of scenarios that became cases. The two runs' survivor ids were then compared.

| | First run (46379625947) | This branch (46442904361) |
|---|---:|---:|
| Mutants | 480 | 480 |
| Survived (untested) | 251 | 216 |
| Timeout | 3 | 5 |
| Caught by a failing test (tested) | 226 | 259 |
| Score as printed | 47.71% | 55.00% |
| Caught by a failing test, tested / mutants | 47.08% | 53.96% |

- **23 of the 24 expected ids died.** The one left, `e83e8cce126a80e1` on line 271, is one of the two `processAuto` flag mutants; the triage aimed one of them at S-010 (now GC-NIGHT-008) and the other at S-011, which was dropped because the register does not settle it. So it was expected to survive.
- **The automatic check-out job really runs between punches.** Both line 726 survivors (`a126068ccef1a536`, `336f5ddbd09370f2`) died. Only GC-AUTO-006 aims at them, and it can kill them only if the job closed the record before the later check-out, so `auto_runs` fired.
- **13 further survivors died that were not aimed at:** one OUTSIDE (line 1165) and twelve from buckets B and C (lines 161, 169, 177, 560, 566, 887, 888, 969, 995, 1043, 1103, 1105: removed array items, removed fallbacks, a removed early return and a removed call).
- **One id survives now that did not appear among the first run's survivors:** `a48751452401ec2b`, `RemoveNot` on line 70, the photo clean-up after a punch. No accuracy test sends a photo, so the change has no effect there; in the first run it was counted as caught, by a failing run or a timeout (the log lists neither by id; timeouts went from 3 to 5). It is photo handling, which the triage classes as outside a golden case, and it is not a loss of coverage by these cases.

36 survivors died and 1 appeared, so 251 became 216.

**Not done.** The 27 survivors that need the punch's answer, the four blocked on the register, and the 46 outside a golden case are untouched. Only the `engine` group was re-run. `docs/ATTENDANCE-RULES.md` was not edited; the register gaps below wait for a ruling.

## The two authors' shared assumptions

Both blind authors stated these, and the cases therefore rest on them. None is in the register in so many words.

1. The 14-hour limit of AR-NIGHT-02 is written for yesterday's open record, not for a same-day one (H-01, H-12: an Automatic or directed check-out late in the evening closes today's record however long it has been open).
2. The "or" in AR-NIGHT-02 means either window is enough: 14 hours after the check-in, or within 6 hours of the shift's end (H-07, H-08).
3. A key has no lifetime in AR-DAY-01: a key sent again two days later is still a repeat (H-17).

## Register gaps found by the hand values

Added to those in section 4, for whoever next edits the register:

- Which open record a check-out closes when there are two (H-06).
- What a refused check-out is told, and its reason code (H-09).
- Whether an Automatic punch after an automatic check-out counts as "the person's own later check-out" (H-11, section 4 gap 4).
- Whether the "closed by the automatic job" mark stays once the person's own check-out has replaced the automatic one (H-13).
- The three assumptions above, which each deserve a sentence in AR-NIGHT-02 and AR-DAY-01.

## The triage

The rest of this document is the triage as it was written on 2026-11-30, before the cases. Line numbers are those of `api/app/Services/Attendance/AttendanceEngine.php` at `6228bb7b67`; the survivor list is [MUTATION-RUN-2026-11-30-survivors.md](MUTATION-RUN-2026-11-30-survivors.md) (table "AttendanceEngine (engine): 110"). Every statement about behaviour is from reading the code; inferences are marked "inferred".

## 0. What a golden case can say today

Read from `api/tests/Accuracy/GoldenCasesTest.php`, `Support/engine.php`, `cases/*.php`, `fixtures/shifts.php` and `Oracle/CaseAdapter.php`.

**Inputs a case can state.** `zone`, `day`, `shift` (a fixture name: S1, S2, S3), `now`; `setup`: `holiday`, `holiday_elsewhere`, `auto_checkout` (minutes, which also creates an `AttendanceSetting` with defaults), `shift` (column overrides, read by the engine fixture but NOT by the oracle, which reads `fixtures/shifts.php` only), `hire_date`, `termination_date` (which also sets the employee TERMINATED), `leave` (one approved range), `peer`; `auto_run_at` (one automatic check-out run after all punches). Punches: `type` in, out, auto or manual; `method` any `AttendanceSource` value; `at` with `+N`/`-N` day offsets and seconds; `key` to force an idempotency key (otherwise each punch gets a unique key `acc-<id>-<i>`); a manual punch has `in`, `out`, optional `date`.

**Inputs a case cannot state.** Break punches (`break_out`/`break_in`: `accuracyPunch` throws on any other type), latitude/longitude, accuracy, photo path, device verdict, IP address, input metadata, attendance settings other than auto check-out (geofence, device binding, office networks, methods), a payroll lock, a shift edit or deletion after a punch, a correction. `GoldenCasesTest` did not honour `auto_runs` (automatic check-out runs between punches) when this was written, and does since 2026-11-30; `accuracySend` in `Support/engine.php` and the oracle (`CaseAdapter`) both do, and the generated months use it. Several scenarios below need `GoldenCasesTest` to send through `accuracySend` (or read `auto_runs` itself); the case key already exists in the format.

**Outputs a case can assert.** `outcomes` (per punch only `ok`, `duplicate` or `refused:<reason>`, from `wasDuplicate` and the exception's `reasonCode()`), `live`, `conflicts`; per date `live`, `class`, `code`, `overtime`, and per record `status`, `late`, `early`, `worked`, `check_in`, `check_out`, `breaks` (types only), and any `metadata` key (compared with `!==`, missing key reads as null). Not asserted: `AttendanceResult::$punch`, `AttendanceResult::$outcome` (`PunchOutcome` code, minutes, by, at), the exception's `permanent` flag, `risk_score`/`risk_reasons`, `geofence_verified`, `source`, `confidence_score`, audit rows, webhooks, stored files.

**Facts used below** (all read): `AttendancePolicy::for()` returns a non-null `AttendanceSetting`, so `$settings` is never null in the engine's private methods. `AttendanceSetting::defaults()` has `geofence_required` false and `device_binding` `off`. Carbon is 3.15.1 (`composer.lock`), whose `diffInMinutes()` returns a float, not a cut-down integer. `findOpenRecord()` only returns records with `check_in <= $now`. Base confidence: biometric 100, mobile 75 without photo or fix, kiosk 80, web 75 (`AttendanceSource::baseConfidence`, `ConfidenceScorer`). `ShiftMatcher::calculateStatus()` is `present` when the check-in is at or before the shift start plus grace on `windowOn($workDate)`, to the second, else `late`. `Shift` uses `SoftDeletes` and `AttendanceRecord::shift()` is a plain `belongsTo`, so a soft-deleted shift reads as null. The only listener of `AttendanceRecorded` invalidates a dashboard cache.

**Mapping of ids on shared lines.** Where one mutator hits two operators on one line, the list does not say which id is which. I tried to recompute Pest's ids (`xxh3(realpath . mutator class . pretty-printed modified file)`, from `vendor/pestphp/pest-plugin-mutate/src/Mutation.php`) but could not reproduce the CI ids (the runner's real path or a vendor difference; not resolved). For lines where only some of the possible mutants survived (696, 1099, 1117, 1165, 1178), I identify the survivors by showing that the other candidates are killed by an existing case; that identification is inferred, and stated per row. Where both candidates survived and both get the same class (180, 248, 271, 1045, 1198), the group is enough.

**Classes.** CATCH, CATCH-NEEDS-FIELD (NF below), OUTSIDE, NO-EFFECT, UNDECIDED-RULE, UNSURE, as defined in the brief. A CATCH whose expected value the register does not settle is marked **blocked on the register**; the scenario still distinguishes the mutant, but nobody can type its expected value until the register is ruled on.

## 1. The survivors, line by line

### Line 70, `record`: photo of a punch that did not use it (OUTSIDE, 3)
Ids `2b80e90e55210555` (BooleanAndToBooleanOr), `26d9dcd6992e2e81` (IfNegated), `d6efd7a7738cef10` (NotIdenticalToIdentical).
- What changes: OR deletes every non-null selfie, including the one the record kept; IfNegated deletes the kept one and keeps the orphan; `=== null` never deletes an orphan. With a null `photoPath` (every golden punch) all three reach `discardPhoto(null)`, which returns.
- Why OUTSIDE: needs a photo input and an assertion on storage. Feature test exists: `api/tests/Feature/Attendance/RefusedPunchSelfieTest.php` ("keeps only the first photo when a check-in is retried", "...check-out is retried"), outside the accuracy suite.

### Line 79, `discardPhoto` (OUTSIDE, 2)
Ids `414035027c5db343` (IdenticalToNotIdentical), `5c922181b08727a9` (IfNegated).
- What changes: a real path is never deleted; a null path is passed to `storage->delete()`, whose failure is caught and reported.
- OUTSIDE: storage only. Same Feature test (`RefusedPunchSelfieTest`, "keeps no photo of a refused check-in").

### Lines 115 and 118, `serialised`: lock lifetime 20 s and wait 8 s (OUTSIDE, 4)
Ids `ba63ac3137ca3a8a`, `83c5f3cd2f3c0e03` (115, 20 to 19 / 21), `7fd367c6fb542625`, `cc182270640061a2` (118, 8 to 7 / 9).
- What changes: one second more or less of lock lifetime or of waiting. Only observable under contention and timing.
- OUTSIDE: concurrency. `api/tests/Concurrency/AttendancePunchRaceTest.php` exists (opt-in `gates.sh concurrency`, "records the punch when the lock cannot be had in time"); inferred that no test pins the exact seconds, so these may survive any suite. No attendance rule covers them.

### Line 161, `decide`: the check-out key lookup only for check-out and auto (CATCH, 1)
Id `58168f5843bc3988` (IfNegated).
- What changes: a check-out or `auto` carrying a key already used by a check-out is no longer recognised by that key (and check-ins are looked up instead).
- Rule: AR-DAY-01. Scenario S-019: S1, 2026-10-13, in 08:25 web; out 17:30 web with key K; out 17:40 web with the same key K. Field: `outcomes[2]`. Original answers by key; mutant treats it as a new check-out, finds nothing open and nothing closed within 5 minutes, and refuses it. With the replay at the same 17:30 the mutant is not caught (the 5-minute repeat rule answers it), so the later time is what pins it. GC-DAY-010 replays a check-in key only.

### Line 169, `decide`: `wasDuplicate` on a check-out key replay (CATCH, 1)
Id `6108e0ab0d98f76a` (TrueToFalse).
- What changes: a check-out replayed by its key returns the record but says it is not a duplicate.
- Rule: AR-DAY-01. Scenario S-019 (also S-019 at the same 17:30). Field `outcomes[2]`: mutant `ok` instead of the original's answer.

### Line 180, `decide`: which break entry the replayed key was (NF, 3)
Ids `e7f7274bf6e6332a` (BooleanAndToBooleanOr), `60e96ee344741d31`, `6baf04a7d074cdfc` (IdenticalToNotIdentical on the key test and on the type test; which is which not mapped, same class).
- What changes: a replay of a key held in a reopened day's breaks is answered as the wrong punch (a check-in replay answered as a check-out, or the reverse). Record and `wasDuplicate` are unchanged.
- NF: the difference is in `AttendanceResult::$punch` and `$outcome->code`. The adapter would read them in `accuracyPunch()` (`Support/engine.php`), next to `$result->wasDuplicate`. Rule: AR-DAY-01 says the original record is returned; **no rule** says what the replay is answered with. Scenario S-024.

### Line 184, `decide`: `wasDuplicate` on a break-key replay (CATCH, 1)
Id `ae6fad2dfa7aaa6f` (TrueToFalse).
- What changes: a resend of a key that a return from a break moved into the breaks says "not a duplicate".
- Rule: AR-DAY-01, AR-BREAK-01. Scenario S-014: S1, in 08:25 (key k0), out 12:00 (key kOut), in 13:00 (key kIn, reopens the day), then out 12:00 with key kOut again. Field `outcomes[3]`: mutant `ok`. GC-BREAK-002 has the first three punches and no resend.

### Lines 185 and 186, `decide`: punch and outcome of a break-key replay swapped (NF, 2)
Ids `48257a7a97bf7733`, `4ba80dd908968222` (TernaryNegated).
- What changes: the replay of a return key is answered as a check-out and the replay of a morning check-out key as a resume.
- NF: `AttendanceResult::$punch` and `$outcome->code`, read in `accuracyPunch()`. No rule for the answer. Scenario S-024.

### Line 218, `decide`: a leaver's refusal not permanent (NF, 1)
Id `07e3a5530ae51656` (TrueToFalse).
- What changes: `AttendanceRefused(..., permanent: false)` for `employee_has_left`; the reason code is unchanged, so the golden outcome stays `refused:employee_has_left`.
- NF: the exception's `permanent` property, read in the `catch (AttendanceRefused $e)` of `accuracyPunch()`. Rule: AR-DAY-10 decides the refusal and its reason; **no rule** says it is final. Scenario S-027 (`setup.termination_date`, which no golden case uses yet). Already caught outside the suite: `api/tests/Feature/MobileOfflineAttendanceTest.php` asserts `results.0.final` true for a leaver.

### Line 226, `decide`: break punches routed (OUTSIDE, 1)
Id `ac8daf2aa7785c42` (BooleanOrToBooleanAnd).
- What changes: `break_out`/`break_in` never reach `processBreak`; they fall through to `processCheckIn`.
- OUTSIDE today: the case format cannot send a break punch (`accuracyPunch` maps only in, out, auto). Adding `break_out`/`break_in` to that map would make it CATCH (the record's `breaks`, `live`, `conflicts`). The register has **no rule** for terminal break buttons. Feature test exists: `api/tests/Feature/Device/ZktecoAdmsTest.php`, "notes a break on the day's record instead of closing it and opening another" (A-Z D-06).

### Line 248, `enforceDevice` (OUTSIDE, 4)
Ids `8159603f1c3f2af9` (BooleanOrToBooleanAnd), `c567176dc10bb7c7` (IfNegated), `8ea211bd6b5986ae`, `cc0caa8403e3202b` (RemoveNot, one per `!`).
- What changes: with binding `off`, OR-to-AND, IfNegated and the RemoveNot on the binding test go on to build `DeviceVerdict(INVALID, 'off')`, whose `metadata()` is non-empty, so `device_verdict: invalid` lands in the check-in record's metadata and the risk scorer adds `device_unverified`. The RemoveNot on the source test differs only when binding is `flag` or `enforce`.
- OUTSIDE: registered phones are excluded from the register ("What this register does not cover"), and binding cannot be set in a case. Note: three of the four would be visible to a golden case through `metadata.device_verdict` on a web or mobile punch, but there is no attendance rule to type a value from. Feature test exists: `api/tests/Feature/Attendance/DeviceBindingTest.php` (line 204 asserts no `device_verdict` key when binding is off).

### Line 271, `processAuto`: the auto punch's two flags (CATCH, 2)
Ids `47579b8e45c1954a`, `e83e8cce126a80e1` (TrueToFalse on `directionGuessed: true` and on `includeAutoClosed: true`; not mapped, both CATCH).
- `directionGuessed` false: an `auto` punch closes yesterday's record by the 14-hour rule like a directed check-out, and today's automatically closed record without the recent-shift-end bound. Rule AR-NIGHT-03, AR-DAY-06. Scenario S-010: S2, in +1 00:30 web (dated 2026-10-13, as GC-NIGHT-002), auto +1 13:00 kiosk. Fields: `live`, 2026-10-13 `check_out`. Mutant closes the night's record at 13:00 (fewer live records, a check-out where the original has none).
- `includeAutoClosed` false: an `auto` punch never replaces an automatic check-out. Rule AR-AUTO-03 with AR-DAY-06. Scenario S-011 (needs `auto_runs`): S1, `setup.auto_checkout` 120, in 08:30 web, `auto_runs` ['19:35'], auto 19:40 kiosk. Fields: `live`, `conflicts`, `check_out`, `metadata.auto_checkout`. Mutant opens a second record and a conflict instead of replacing the 17:30 automatic check-out. Register gap: AR-AUTO-03 says "the person's own later check-out"; it does not say whether an Automatic punch counts as one.

### Line 288, `processAuto`: auto repeat window `< 5` minutes (2)
- `8a06b37b32f17bcc` (SmallerToSmallerOrEqual): **CATCH, blocked on the register.** An `auto` punch exactly 5 minutes after the check-in becomes a repeat instead of a check-out. Rule AR-DAY-06 ("a repeat within 5 minutes of the check-in"). Scenario S-017: S1, auto 08:25:00 kiosk, auto 08:30:00 kiosk. Fields `outcomes[1]`, `check_out`: the mutant answers `duplicate` and leaves the day open. The register does not settle whether exactly 5 minutes is "within"; AR-DAY-03 is read inclusively by GC-DAY-006 and by `ConflictResolver` (`<=`), and `findJustClosed` (AR-DAY-04) is inclusive too. Under that same reading the original engine, not the mutant, would be the one a hand value disagrees with (see observations).
- `add8882d5e4577b9` (TrueToFalse, `absolute: false`): **NO-EFFECT.** `$open` comes from `findOpenRecord()`, whose query requires `check_in <= $now`, so `check_in->diffInMinutes($now, false)` is `$now - check_in >= 0` and equals the absolute value.

### Lines 330 and 331, `outcomeFor`: check-in or check-out answer (NF, 3)
Ids `0f63734a1c445805` (IdenticalToNotIdentical), `27bbff20c9e24ae0` (IfNegated), `02b03e96e4a65ebb` (TernaryNegated).
- What changes: a check-out is answered with the check-in reading and the reverse; or an early check-out is answered "checked out" and an on-time one "checked out early".
- NF: `$outcome->code` and `->minutes`. **No rule** for the answer. Scenario S-022 (existing inputs of GC-EARLY-001, GC-EARLY-004).

### Line 336, `outcomeFor`: late answer (NF, 4)
Ids `1f18141d639c49a8` (BooleanAndToBooleanOr), `f1c4ddbbb15db704` (IdenticalToNotIdentical), `b79e1865b10a7e61` (RemoveNot), `a7b5a1e4dfbaf841` (TernaryNegated).
- What changes: an on-time check-in answered "late by 0", a late one answered "on time", or swapped.
- NF: `$outcome->code`, `->minutes`. No rule. Scenario S-022 (inputs of GC-STATUS-001 and GC-STATUS-002).

### Lines 346 and 357, `alreadyIn` / `alreadyOut`: minutes 0 (NF, 4)
Ids `d82a0b1855ed47b7`, `c1aa708664cfee06` (346, 0 to -1 / 1), `23fdde6301259565`, `efd909a1bcfe1cce` (357).
- What changes: "already checked in / out" carries -1 or 1 minute instead of 0.
- NF: `$outcome->minutes`. No rule. Scenarios S-025 (already in, inputs of GC-DAY-001) and S-026 (already out, inputs of GC-DAY-002).

### Line 347, `alreadyIn`: first or last check-in's method (NF, 1)
Id `13fe4ce3e353f04a` (FalseToTrue).
- What changes: "already checked in by" names the last counted check-in's method instead of the first.
- NF: `$outcome->by`. No rule. Scenario S-025.

### Line 358, `alreadyOut`: last or first check-out's method (NF, 1)
Id `f4c38dad1a9f797d` (TrueToFalse).
- What changes: "already checked out by" names the first counted check-out's method (the morning's, after a return from a break) instead of the last.
- NF: `$outcome->by`. Scenario S-026.

### Line 371, `loggedSource`: the punch-log filter (NF, 3)
Ids `aacf619dd8289566` (BooleanAndToBooleanOr), `e0e5b09da863f53f` (IdenticalToNotIdentical), `e3e0527302e30aa5` (NotIdenticalToIdentical).
- What changes: OR lets repeats and other kinds into the list (a repeat check-out's method is named); `!==` on the kind takes the other kind's entries (the check-in's method for a check-out); `=== 'duplicate'` takes only repeats.
- NF: `$outcome->by`. Scenarios S-026 (OR, kind) and S-025 (repeats only: needs a second "already in" after a logged repeat).

### Line 372, `loggedSource`: first or last (NF, 1)
Id `6f8b57873a81a6f4` (TernaryNegated). Swaps first and last. NF, `$outcome->by`. Scenarios S-025 and S-026.

### Line 392, `punchLog`: cap of 30 entries (OUTSIDE, 2)
Ids `4f57011475e77b7f` (DecrementInteger, keeps 31), `51362ba51d31dac9` (IncrementInteger, keeps 29; Pest increments the literal under a unary minus by -1).
- What changes: the record's punch log keeps 31 or 29 entries after more than 30 punches on one record.
- OUTSIDE: it is the length of an audit trail, not how a day is counted, and no rule covers it. Reachable in principle (31 repeat check-ins on one day) and visible only by asserting the whole `metadata.punches` array, timestamps included. No Feature test of the cap found.

### Line 488, `findByRejoinKey`: date window `subDays(2)` (CATCH, 2)
- `6e3b50e8164ef765` (DecrementInteger, `subDays(1)`): a key moved into a day's breaks is no longer found when it comes back two days later. Rule AR-DAY-01. Scenario S-020: the first three punches of S-014, then in +2 13:00 web with key kIn. Fields `outcomes[3]`, `live`, 2026-10-15 `live`: mutant records a new arrival.
- `35627834f3dd894d` (IncrementInteger, `subDays(3)`): **CATCH, blocked on the register.** Found three days later too. Scenario S-021: same with +3 13:00. The original engine answers with a new record there, the mutant with the original record. AR-DAY-01 has no time limit, so a value typed from it would agree with the mutant and the case would be a recorded finding against the engine. The register needs to say whether a key expires.
- The window is computed from the punch's UTC moment, formatted without the tenant's zone (see observations).

### Line 490, `findByRejoinKey`: `whereJsonLength('metadata->breaks', '>', 0)` (2)
- `78b71d763eb4dcfa` (DecrementInteger, `> -1`): **NO-EFFECT.** The extra rows the SQL admits have an empty `breaks` array (a missing key or SQL NULL is excluded either way). The PHP `first()` on line 492 then requires a break entry whose `key` equals the punch's key, which an empty array cannot have, so the chosen record is the same.
- `4d3e5f9504a25e1d` (IncrementInteger, `> 1`): **OUTSIDE.** Excludes records with exactly one break entry. `rejoinDay` and `SplitDayJoiner` always write two; only `processBreak` writes one. Reaching it needs a break punch and then an in/out/auto carrying the same key, which the case format cannot send. No test found.

### Lines 535 and 558, `rejoinTarget` / `rejoinDay`: `absolute: true` (NO-EFFECT, 2)
Ids `baa7b9cb30be8b30` (535), `1ce0c670472493f1` (558).
- 535: the record comes from a query with `check_out < $now`, so `check_out->diffInMinutes($now, false)` is positive and equal to the absolute value. 558: same record, same sign; `$gap` is used only in the audit log.

### Line 594, `rejoinDay`: `if ($settings !== null)` (OUTSIDE, 2)
Ids `a8c6ea2530a02422` (IfNegated), `b728ea1f5b5301e6` (NotIdenticalToIdentical).
- What changes: `$settings` is never null here, so both mutants skip risk scoring on a return from a break (no `risk_score`, `risk_reasons`, high-risk flag). The skipped `fresh()` changes nothing visible: the record was refreshed on line 586 and the only event listener clears a cache.
- OUTSIDE: risk score, excluded from the register. Feature test: `api/tests/Feature/Attendance/AttendanceRiskTest.php` (inferred that it does not cover the rejoin path; not checked line by line).

### Line 654, `findOpenRecord`: first pass told it is the auto-closed pass (CATCH, 1)
Id `72b3c606800b6e03` (FalseToTrue).
- What changes: an `auto` punch closes today's genuinely open record only while the shift's end is recent (end plus 6 hours); after that it becomes "already checked in".
- Rule AR-DAY-06 (an Automatic punch is a check-out when the day is open and more than 5 minutes after the check-in); AR-NIGHT-03 limits only yesterday's record. Scenario S-001: S1, in 08:30 web, auto 23:45 kiosk. Fields `outcomes[1]`, `check_out`, `worked`, `overtime`: the mutant answers `duplicate`, leaves the day open, so worked and overtime are smaller.

### Line 664, `findOpenRecord`: auto-closed pass told it is not (CATCH, 1, blocked on the register)
Id `d7857450a1319379` (TrueToFalse).
- What changes: an `auto` punch replaces today's automatic check-out at any hour, not only while the shift's end is recent.
- **No rule**: the bound (an auto punch may replace an automatic check-out only until `CLOSE_HOURS_AFTER_SHIFT_END` after the shift's end, today's record included) is stated only in the code's comment (lines 682 to 686). Scenario S-015 (needs `auto_runs`): S1, `setup.auto_checkout` 120, in 08:30 web, `auto_runs` ['19:35'], auto 23:45 kiosk. Fields `live`, `conflicts`, `check_out`: the mutant replaces the 17:30 automatic check-out with 23:45 (more worked and overtime) where the original opens a second record with a conflict.

### Line 696, `closableAmong`: `$autoClosed && $directionGuessed` (CATCH, 1)
Id `ee7d29b36869dbd0` (BooleanAndToBooleanOr). Inferred to be the inner `&&` (`! ($autoClosed || $directionGuessed)`): the outer `&&` on this line, turned to OR, would let a directed check-out close yesterday's record at any hour, which GC-NIGHT-003 (`refused:no_open_check_in` at +1 13:00 on S2) kills.
- What changes: today's record needs a recent shift end both for any `auto` punch and for any check-out on an automatically closed record.
- Rule AR-DAY-06 (S-001 kills it, as for line 654) and AR-AUTO-03 (S-012: S1, `setup.auto_checkout` 120, in 08:30, `auto_runs` ['19:35'], out 23:45 web; the mutant refuses the person's own check-out, `outcomes[1]` and `check_out` differ).

### Line 703, `closableAmong`: `if ($directionGuessed && $r->shift !== null)` (CATCH, 3)
- `16f6562b8b683530` (BooleanAndToBooleanOr) and `9a1e82c07fad86d3` (IfNegated): a directed check-out on yesterday's record is judged by "near the shift's end" only, losing the 14-hour rule. Rule AR-NIGHT-02. Scenario S-007: S2, in +1 00:30 web, out +1 13:00 web (12 h 30 after the check-in, past the end plus 6 hours). Fields `outcomes[1]`, `check_out`, `worked`: the mutants refuse the check-out. (OR also makes an `auto` punch on yesterday's shiftless record never closable; AR-NIGHT-05 leaves "no shift" undecided, so that path is not used.)
- `8c056616d893c458` (NotIdenticalToIdentical): an `auto` punch on yesterday's record with a shift falls through to the 14-hour rule. Rule AR-NIGHT-03. Scenario S-010 (same as line 271). Mutant closes the night's record.

### Line 707, `closableAmong`: `diff < MAX_OPEN_HOURS * 60 || (nearShiftEnd && crossesMidnight)` (6)
- `c96c5f4003a9e864` (BooleanOrToBooleanAnd), `4efc59547d73b1a4` (MultiplicationToDivision): **CATCH.** Yesterday's record is closable only near a midnight shift's end (AND), or within 14/60 of a minute (division). Rule AR-NIGHT-02. Scenario S-007: both refuse the +1 13:00 check-out.
- `2c18e72c6e77c2a5` (DecrementInteger, `* 59`, 13 h 46): **CATCH.** Rule AR-NIGHT-02. Scenario S-008: S2, in +1 00:30, out +1 14:20 (13 h 50 after the check-in, past the end plus 6 hours). Mutant refuses. (The integer mutated is the literal 60; the constant is not a literal.)
- `066c5522f99fdcd1` (IncrementInteger, `* 61`, 14 h 14): **CATCH.** Scenario S-009: S2, in +1 00:30, out +1 14:40 (14 h 10). Original refuses; mutant closes.
- `e84e41e6c1b879e6` (SmallerToSmallerOrEqual): **UNDECIDED-RULE, AR-NIGHT-05.** Differs only at exactly 14 hours, which AR-NIGHT-05 names as undecided. (Carbon's float minutes mean only the exact second differs.)
- `229ca0a5bd390942` (TrueToFalse, `absolute: false`): **NO-EFFECT.** Every record passed in comes from `$all`, queried with `check_in <= $now`, so the signed difference is the absolute one.

### Line 726, `autoClosedCandidate`: "a later record of theirs exists" (4)
- `a126068ccef1a536` (BooleanAndToBooleanOr) and `336f5ddbd09370f2` (GreaterToSmallerOrEqual): **CATCH.** Any other record in the two-day window (OR), or an earlier one (`<=`), stops the person's own check-out from replacing an automatic one. Rule AR-AUTO-03. Scenario S-013 (needs `auto_runs`): S1, `setup.auto_checkout` 120, in -1 08:30 web, out -1 17:30 web, in 08:30 web, `auto_runs` ['19:35'], out 19:40 web. Fields `outcomes[3]`, 2026-10-13 `check_out`, `worked`, `overtime`, `metadata.auto_checkout`: the mutants refuse the check-out and keep the automatic 17:30.
- `1c70550a9332fc77` (NotIdenticalToIdentical): **CATCH, blocked on the register.** The exclusion never applies: an automatically closed record stays replaceable even when a later record exists. Scenario S-016 (needs `auto_runs`): S2, `setup.auto_checkout` 120, in -1 22:00 web, `auto_runs` ['08:05'], in 08:30 web, out 09:00 web, out 10:00 web. Fields `outcomes[4]` and 2026-10-12 `check_out`: the original refuses the 10:00 check-out, the mutant moves the night's automatic 06:00 check-out to 10:00. The register does not state the exclusion; AR-AUTO-03 read literally favours the mutant, AR-DAY-05 (nothing open, nothing closed in 5 minutes) favours the original if an automatically closed record counts as closed.
- `287f93138ef6a1e5` (GreaterToGreaterOrEqual): **OUTSIDE.** Differs only when two live records of the person have the same check-in instant. The case format cannot build that: `ConflictResolver` merges or voids any second record whose check-in is within 5 minutes of one on the same work date, manual entries included (gap 0). A correction could produce it; no Feature test found.

### Line 784, `processCheckIn`: second check-in `> 5` minutes is "already in" (2)
- `9529d06fa8cc5d70` (GreaterToGreaterOrEqual): **UNDECIDED-RULE (in effect), AR-DAY-03.** At exactly 5 minutes the mutant answers "already in" (`duplicate`) instead of sending the punch to the resolver, which merges it (GC-DAY-006 has these inputs). The record is the same either way (check-in 08:25, one live record, no conflict); what differs is the punch's answer (`ok` against `duplicate`) and `metadata.conflict_action`. AR-DAY-03 says in so many words that the answer to the second punch is not stated, and no rule covers `conflict_action`. It is not an Undecided row, but it is the register declining to give the value, so no register-derived case can catch it until that sentence is replaced by a ruling.
- `a0e2a12de52fe66e` (TrueToFalse, `absolute: false`): **NO-EFFECT.** `$open` from `findOpenRecord()` has `check_in <= $now`.

### Line 806, `processCheckIn`: web from the office network skips the geofence (OUTSIDE, 3)
Ids `1ce4f5b6a02d5df4` (BooleanAndToBooleanOr), `e8e24d317b0999a8` (IdenticalToNotIdentical), `6e5d7e32dc219399` (RemoveNot).
- With `geofence_required` false (the default and the only value a case can have) the whole condition is false at its first operand, so none of these is reachable from a case. OUTSIDE: geofence, excluded from the register. Feature test: `api/tests/Feature/Attendance/GeofenceEveryChannelTest.php` ("accepts a web check-in with no location from the office network", "refuses a check-in from outside the branch").

### Line 818, `processCheckIn`: who may reopen the day (CATCH, 2)
- `e86891ca6508672f` (BooleanAndToBooleanOr): a manual or imported entry (not live, so `$open` is null) also reopens a day closed less than 180 minutes earlier. Rules AR-DAY-07, AR-BREAK-01 ("A live check-in"). Scenario S-005: S1, in 08:25 web, out 10:00 web, manual 11:00 to 17:30. Fields `live`, `conflicts`, `check_in`, `worked`: the mutant leaves one record (the morning's, its check-in overwritten to 11:00 by `EnteredAttendance`) and no conflict where the original keeps two and a conflict. 11:00 is more than 5 minutes from every punch of the day, so AR-DAY-08 (undecided) does not bear on it.
- `48f9149a3d560321` (NotIdenticalToIdentical): a return from a break does not reopen the day when the person still has an open record from yesterday. Rules AR-BREAK-01, AR-DAY-09. Scenario S-006: S1, in -1 22:00 web (left open), in 07:00 web, out 08:00 web, in 09:00 web. Fields 2026-10-13 `live`, `conflicts`, `breaks`: the mutant makes a second record and a conflict where the original reopens the 07:00 record.

### Line 877, `processCheckIn`: audit of a conflict action (OUTSIDE, 2)
Ids `1aee33c2e4b036dc` (IfNegated), `2f9cd3abb2b1ff42` (NotIdenticalToIdentical). Audit rows only. Feature test: `api/tests/Feature/MobileOfflineAttendanceTest.php` asserts an `attendance.conflict_deduped` audit row (line 741).

### Line 887, `processCheckIn`: re-rate after a merge (CATCH, 1)
Id `8b53852b42924e8d` (IfNegated).
- What changes: a merged record keeps the status rated on the later punch after its check-in moved to the earlier one. (Re-rating a created or flagged record instead changes nothing: it has no check-out yet and is rated by the same rule.)
- Rules AR-DAY-03, AR-STATUS-01, AR-MIN-01. Scenario S-002: S1, in 08:43 web, in 08:47 biometric. The biometric record (confidence 100 against 75) survives with check-in 08:43. Fields `status`, `late`: the mutant keeps the 08:47 rating, so status flips to late and late minutes are larger. GC-DAY-005 and GC-DAY-006 merge two on-time punches, so the rating never moves.

### Lines 895 and 1017: `if ($settings !== null)` (OUTSIDE, 4)
Ids `9734f7d86bc6b1ef`, `4c0bc86be65027f3` (895), `05e8905d5236bcb2`, `a41a6f4b8eadecc0` (1017). Settings are never null, so each mutant skips risk scoring at check-in or check-out. Risk score; `AttendanceRiskTest.php` exists.

### Line 909, `processCheckIn`: webhook for created and flagged (OUTSIDE, 1)
Id `6482f8855c9a5df9` (IfNegated). Webhooks only. `api/tests/Feature/AttendanceWebhookTest.php` ("announces a check-in and a check-out...", "does not announce a punch that joined the day's existing record").

### Lines 915, 916, 917, `processCheckIn`: the check-in's answer (NF, 4)
Ids `ddb8e77072f7be6b` (915 TrueToFalse: `match (false)` takes the first false arm, so a created record is answered with `$already`, usually null), `18a24b7ae98e991f` (916 BooleanAndToBooleanOr), `9d00032928c5fcc5` (916 NotIdenticalToIdentical), `00afab1e93b48cb6` (917 IdenticalToNotIdentical: a created record answered "checked in again", a flagged one with the plain reading).
- NF: `$outcome` (null or code). No rule. Scenarios S-022 (created and flagged: inputs of GC-STATUS-001, GC-BREAK-003) and S-023 (merged: GC-DAY-005 inputs for `!==` to `===`; a backdated merge for OR, where `$already` is null).

### Line 944, `processCheckOut`: location required at check-out (OUTSIDE, 1)
Id `8462f02cf3faf8a3` (IdenticalToNotIdentical). Short-circuited by `geofence_required` false. Geofence; `GeofenceEveryChannelTest.php` covers `geofence_location` (inferred that it includes a check-out case; not checked).

### Line 971, `processCheckOut`: `checkout_signals` (OUTSIDE, 2)
Ids `f7b5d70648171b17` (NotIdenticalToIdentical), `06522b720434dd1d` (TernaryNegated). With no signals the mutants store `checkout_signals: []`; with signals they drop them. A golden case could see the empty array through `metadata.checkout_signals`, but device signals have no attendance rule. Feature test: `api/tests/Feature/Attendance/FieldVisitsAndSignalsTest.php` (line 168 reads `checkout_signals.device`).

### Line 975, `processCheckOut`: `array_filter(..., $value !== null)` (CATCH, 1)
Id `1ab3c4a9b051898f` (NotIdenticalToIdentical).
- What changes: the filter keeps only null values, so `checkout_idempotency_key` (and any other non-null check-out evidence) is never stored. A resent check-out is no longer recognised by its key, and a return from a break carries no key into the break's `out` entry.
- Rule AR-DAY-01 (with AR-BREAK-01). Scenario S-014: the resend of the morning check-out after the return is not found, so the mutant closes the reopened day at 12:00 (`outcomes[3]`, `check_out`, `status`, `worked` all differ). Also S-019 (`outcomes[2]`: the mutant refuses the 17:40 resend).

### Line 1045, `reclassify`: guard (OUTSIDE, 2)
Ids `09a2d361b19b9d6f`, `fb391bc165dbc36c` (BooleanOrToBooleanAnd on each `||`; both survived).
- Outer (`(!shift || !check_in) && !rated`): re-rates a record that has a shift but a status outside present, late, early leave (voided, pending). Inner (`(!shift && !check_in) || !rated`): re-rates a rated record whose shift is null, which throws in `calculateStatus`.
- OUTSIDE: every engine path that a case drives calls `reclassify` on a non-voided record with a shift, or on a shiftless pending one (read: `AutoCheckoutCommand` skips voided, merges pass the survivor, `EnteredAttendance` returns early for a duplicate). Reaching either needs a soft-deleted shift (the relation then reads null while the stored status is rated) or a correction on a voided record. No Feature test found.

### Line 1064, `reclassify`: a day off forces present (CATCH, 1)
Id `9aa89f0142ae53cb` (NotIdenticalToIdentical).
- What changes: when re-rating on a day off, a late or early status is kept instead of being set to present.
- Rules AR-STATUS-08, AR-STATUS-05. Scenario S-018: S1, day 2026-10-17 (Saturday, a rest day), manual 09:00 to 13:00. `EnteredAttendance` always calls `reclassify`. Field `status`: the mutant stores `late`. (Late and early minutes stay 0 because `lateMinutes`/`earlyMinutes` check the day off themselves.) GC-REST-001 uses live punches, which never reach `reclassify`, so it misses this. A live variant also works: in 09:00 web, in 09:03 biometric on the Saturday (a merge, which re-rates).

### Line 1099, `lateMinutes`: guard (OUTSIDE, 1)
Id `d977800f8847376b` (BooleanOrToBooleanAnd). Inferred to be the inner `||` (`(!shift && !check_in) || status !== LATE`): the outer one would compute late minutes for a present record, and GC-STATUS-001 (08:40, late 0) kills that.
- What changes: a late record whose shift reads null goes on to `$record->shift->windowOn()` and throws, instead of returning 0.
- OUTSIDE: needs a late record with a soft-deleted shift (a late record with no check-in is never written). No Feature test found.

### Line 1111, `lateMinutes`: `max(0, (int) $shiftStart->diffInMinutes($record->check_in, false))` (3)
- `3c07b4c8d06eaddd` (IncrementInteger, `max(1, ...)`): **CATCH.** A late record checked in within the first minute after the shift's start shows 1 late minute instead of 0. Only reachable with grace 0. Rules AR-MIN-01, AR-CLOCK-04. Scenario S-003: a shift like S1 with grace 0 and early departure 0 (add it to `fixtures/shifts.php` as data, say `S4`, because the oracle does not read `setup.shift`), in 08:30:30 web. Field `late`: the mutant is larger. Whether 08:30:30 is a late day is AR-STATUS-07 (undecided), so the case asserts `late` only; AR-MIN-01 with the cut-down rule gives the same late value under both readings of AR-STATUS-07, which is why the field is decidable (the register's own note: an undecided rule does not blank a field it cannot change).
- `19c0594570e52c6c` (DecrementInteger, `max(-1, ...)`) and `464127f003c87411` (FalseToTrue, absolute): **OUTSIDE.** Both differ only when a `late` record's check-in is before its shift's start. The status is rated by `calculateStatus()` on the same `windowOn(workDate)` that `lateMinutes` reads, so at rating time a late check-in is after start plus grace. The status is stored, but the minutes are recomputed from the shift's current times, so the two part only when the shift's start is edited later. A case cannot edit a shift. No Feature test found that edits a shift and then reads late minutes (`api/tests/Feature/NightShiftAttendanceTest.php:145` edits a shift; not checked whether it reads minutes after).

### Line 1117, `earlyMinutes`: guard (OUTSIDE, 1)
Id `60882810f8fd04a1` (BooleanOrToBooleanAnd). Inferred to be the inner `||`: the outer one would compute early minutes for a present record leaving on time, and GC-EARLY-002 (out 17:15, early 0) kills it. The inner differs only for an early record whose shift reads null (soft-deleted; then it throws) or an early-leave record with no check-out (`rejoinDay` re-rates such a record at once). OUTSIDE, no test found.

### Line 1124, `earlyMinutes`: `max(0, (int) $record->check_out->diffInMinutes($shiftEnd, false))` (3)
- `845d8bf75c46c9d2` (IncrementInteger): **CATCH.** An early departure within the last minute before the shift's end shows 1 early minute instead of 0. Only with early departure 0. Rules AR-MIN-02, AR-CLOCK-04 (AR-CLOCK-06 decides the status, not the value). Scenario S-004: the `S4` shift, in 08:30 web, out 17:29:30 web. Field `early`: the mutant is larger.
- `909e85c5507f0f6c` (DecrementInteger), `fbc161beb24f4e4d` (FalseToTrue): **OUTSIDE**, as for line 1111: an early record checked out after its shift's end exists only after the shift's end is edited.

### Line 1165, `isEarlyDeparture`: `LATE && shift && check_out && leftEarly` (OUTSIDE, 2)
Ids `1296a121d9c9bb2b`, `9561e3892ffd1bc9` (BooleanAndToBooleanOr). Inferred to be the two inner `&&` (`LATE || shift` and `... || check_out`): the third, `(LATE && shift && check_out) || leftEarly`, would give early minutes to every late arrival leaving between 17:15 and 17:30, which the generated months produce often (`MonthGenerator` "late" behaviour leaves anywhere from the shift's end minus early departure to plus 25) and compare per record with the oracle.
- What changes: a `present` record that left early would count early minutes. `processCheckOut` and `reclassify` turn such a record into `early_leave` unless the day is off, and on a day off `isEarlyDeparture` returns false anyway. So the two only part when a present record's day stops being a day off after the punch (a holiday removed, a rest-day pattern changed). OUTSIDE: a case cannot change holidays after punching. No test found. Register gap: AR-MIN-06 covers a holiday added after the punch, not one removed.

### Line 1178, `leftEarly`: guard (NO-EFFECT, 1)
Id `f75a6e6c878509de` (BooleanOrToBooleanAnd). Inferred to be the inner `||` (`(!shift && !check_in) || !check_out`): the outer one makes `leftEarly` read a null check-out, which `rejoinDay` triggers through `reclassify`, so GC-BREAK-002 and GC-BREAK-005 kill it.
- Argument: the inner mutant differs from the original only (a) when the shift is null, or (b) when the shift is set, a check-out exists and the check-in is null. (a) Every caller tests the shift first: `processCheckOut` line 1012 (`$record->shift && ...`), `reclassify` line 1045 (returns without a shift), `isEarlyDeparture` line 1165 (`... && $record->shift && ...`). (b) No code writes a null check-in: records are created with `check_in => $now`, corrections set it only when the proposed value is non-null (`CorrectionDecisionService` line 167), and a grep of `app/` finds no `'check_in' => null` on a record (inferred from that grep). So the changed branch is never taken.

### Line 1198, `insidePlace` (OUTSIDE, 3)
Ids `7408feaee5814f33` (BooleanOrToBooleanAnd), `3a3cc936ab1a71b2`, `a27b0e86ec3f1739` (IdenticalToNotIdentical on each operand). With both coordinates null (every case) all three return null like the original. They differ only with a location. Geofence and confidence; `GeofenceEveryChannelTest.php`, `AttendanceSitesTest.php`.

## 2. Counts

| Class | Count |
|---|---:|
| CATCH | 28 |
| CATCH-NEEDS-FIELD | 27 |
| OUTSIDE | 46 |
| NO-EFFECT | 7 |
| UNDECIDED-RULE | 2 |
| UNSURE | 0 |
| **Total** | **110** |

Of the 28 CATCH, 4 are blocked on the register: `8a06b37b32f17bcc` (288), `35627834f3dd894d` (488), `d7857450a1319379` (664), `1c70550a9332fc77` (726). 5 need `GoldenCasesTest` to honour `auto_runs`: one of the two 271 ids, 664, and the three 726 CATCH ids (696 does not: S-001 kills it without one). Of the 46 OUTSIDE, two would become CATCH with one more input type in the case format (226 and 490 increment: break punches), and three are visible through `metadata` but have no rule (248 x3).


**How the ids were checked.** The table in section 5 lists every id once with its class. When the triage was written, a script read the 110 ids from the survivor list's `AttendanceEngine` table and the ids from section 5, and confirmed that the two sets are equal, that no id repeats in section 5, that each row's line and mutator match the survivor list, and that the class counts equal the table above. Its output is in section 6.


## 3. Proposed scenarios

Inputs only. The expected values are for the separate author, from the register. "Ready" means the register settles the asserted field; "blocked" means it does not (reason given). "Needs auto_runs" means `GoldenCasesTest` must run the automatic check-out between punches, as `accuracySend` does. All on 2026-10-13 (Tuesday) unless stated; methods as written.

### Money-relevant first (worked, late, early, overtime, status that feeds them)

- **S-001** Auto punch late in the evening on today's open record. S1; in 08:30 web; auto 23:45 kiosk. Assert `outcomes`, `check_out`, `worked`, `overtime`. Targets 654 `72b3c606800b6e03`, 696 `ee7d29b36869dbd0`. Rule AR-DAY-06. Mutants leave the day open (`duplicate`). Ready.
- **S-002** A merge that moves the check-in back across grace. S1; in 08:43 web; in 08:47 biometric. Assert `live`, `check_in`, `status`, `late`. Targets 887 `8b53852b42924e8d`. Rules AR-DAY-03, AR-STATUS-01, AR-MIN-01. Mutant: status flips to late, late larger. Ready. (Do not assert `outcomes`: AR-DAY-03 does not state the answer.)
- **S-003** Late by seconds on a zero-grace shift. New fixture shift `S4` (S1 with `grace_minutes` 0 and `early_departure_minutes` 0); in 08:30:30 web. Assert `late` only (status depends on AR-STATUS-07). Targets 1111 `3c07b4c8d06eaddd`. Rules AR-MIN-01, AR-CLOCK-04. Mutant larger. Ready.
- **S-004** Early by seconds on a zero-departure shift. `S4`; in 08:30 web; out 17:29:30 web. Assert `early` only (status depends on AR-CLOCK-06). Targets 1124 `845d8bf75c46c9d2`. Rules AR-MIN-02, AR-CLOCK-04. Mutant larger. Ready.
- **S-005** A manual entry after a closed morning session. S1; in 08:25 web; out 10:00 web; manual 11:00 to 17:30. Assert `live`, `conflicts`, per record `check_in`, `check_out`, `worked`. Targets 818 `e86891ca6508672f`. Rules AR-DAY-07, AR-BREAK-01. Mutant: one record, no conflict, morning check-in lost. Ready.
- **S-006** A return from a break while yesterday's record is still open. S1; in -1 22:00 web (never closed); in 07:00 web; out 08:00 web; in 09:00 web. Assert `live`, `conflicts`, 2026-10-13 `live`, `breaks`, `check_in`, `check_out`. Targets 818 `48f9149a3d560321`. Rules AR-BREAK-01, AR-DAY-09. Mutant: second record and a conflict. Ready.
- **S-007** A night shift arrival closed 12 h 30 later. S2; in +1 00:30 web; out +1 13:00 web. Assert `outcomes`, `check_out`, `worked`, `overtime`. Targets 703 `16f6562b8b683530`, 703 `9a1e82c07fad86d3`, 707 `c96c5f4003a9e864`, 707 `4efc59547d73b1a4`. Rule AR-NIGHT-02. Mutants refuse the check-out. Ready. GC-NIGHT-002 has the check-in only.
- **S-008** The same, closed 13 h 50 later. S2; in +1 00:30; out +1 14:20. Targets 707 `2c18e72c6e77c2a5`. Rule AR-NIGHT-02. Mutant refuses. Ready.
- **S-009** The same, 14 h 10 later. S2; in +1 00:30; out +1 14:40. Targets 707 `066c5522f99fdcd1`. Rule AR-NIGHT-02. Mutant closes the record (original refuses). Ready.
- **S-010** An automatic punch 12 h 30 after a late night arrival. S2; in +1 00:30 web; auto +1 13:00 kiosk. Assert `live`, 2026-10-13 `check_out`, `worked`. Targets 271 (one of `47579b8e45c1954a` / `e83e8cce126a80e1`), 703 `8c056616d893c458`. Rules AR-NIGHT-03, AR-DAY-06. Mutants close the night's record. Ready.
- **S-011** An automatic punch soon after automatic check-out. S1; `setup.auto_checkout` 120; in 08:30 web; `auto_runs` ['19:35']; auto 19:40 kiosk. Assert `live`, `conflicts`, `check_out`, `worked`, `metadata.auto_checkout`. Targets 271 (the other id). Rules AR-AUTO-03, AR-DAY-06. Mutant: second record and conflict. Needs auto_runs. Ready only if the author reads an Automatic punch as "the person's own check-out" (register gap 4).
- **S-012** A directed check-out long after automatic check-out. S1; `setup.auto_checkout` 120; in 08:30 web; `auto_runs` ['19:35']; out 23:45 web. Assert `outcomes`, `check_out`, `worked`, `overtime`. Targets 696 `ee7d29b36869dbd0` (second path; S-001 already kills it). Rule AR-AUTO-03. Mutant refuses. Needs auto_runs. Ready.
- **S-013** Automatic check-out replaced when an earlier day exists. S1; `setup.auto_checkout` 120; in -1 08:30 web; out -1 17:30 web; in 08:30 web; `auto_runs` ['19:35']; out 19:40 web. Assert `outcomes`, 2026-10-13 `check_out`, `worked`, `overtime`, `metadata.auto_checkout`. Targets 726 `a126068ccef1a536`, 726 `336f5ddbd09370f2`. Rule AR-AUTO-03. Mutants refuse and keep 17:30. Needs auto_runs. Ready.
- **S-014** The morning check-out resent after the return from a break. S1; in 08:25 web key k0; out 12:00 web key kOut; in 13:00 web key kIn; out 12:00 web key kOut. Assert `outcomes`, `live`, `check_out`, `status`, `worked`, `breaks`. Targets 184 `ae6fad2dfa7aaa6f`, 975 `1ab3c4a9b051898f`. Rules AR-DAY-01, AR-BREAK-01. Mutant 975 closes the reopened day at 12:00; mutant 184 answers `ok`. Ready.
- **S-015** An automatic punch long after automatic check-out. S1; `setup.auto_checkout` 120; in 08:30 web; `auto_runs` ['19:35']; auto 23:45 kiosk. Assert `live`, `conflicts`, `check_out`, `worked`. Targets 664 `d7857450a1319379`. **Blocked**: no rule for the recent-shift-end bound on an Automatic punch over today's automatic check-out. Needs auto_runs.
- **S-016** A check-out after automatic check-out when a later record exists. S2; `setup.auto_checkout` 120; in -1 22:00 web; `auto_runs` ['08:05']; in 08:30 web; out 09:00 web; out 10:00 web. Assert `outcomes`, 2026-10-12 `check_out`, `worked`. Targets 726 `1c70550a9332fc77`. **Blocked**: AR-AUTO-03 and AR-DAY-05 point opposite ways; the code's exclusion has no rule. Needs auto_runs.
- **S-017** An automatic punch exactly five minutes after the check-in. S1; auto 08:25:00 kiosk; auto 08:30:00 kiosk. Assert `outcomes`, `check_out`. Targets 288 `8a06b37b32f17bcc`. **Blocked**: "within 5 minutes" at exactly 5 is not settled (register gap 2). Worth adding once settled because it decides whether the day is closed.

### Not money-relevant

- **S-018** A manual entry on a rest day. Day 2026-10-17 (Saturday); S1; manual 09:00 to 13:00. Assert `status` (and `late`, `early` for completeness). Targets 1064 `9aa89f0142ae53cb`. Rules AR-STATUS-08, AR-STATUS-05. Mutant stores late. Ready. (Status on a rest day does not move late or early minutes, which are zero regardless; it is shown and reported.)
- **S-019** A check-out resent with its key ten minutes later. S1; in 08:25 web; out 17:30 web key K; out 17:40 web key K. Assert `outcomes`, `check_out`. Targets 161 `58168f5843bc3988`, 169 `6108e0ab0d98f76a`, 975 `1ab3c4a9b051898f`. Rule AR-DAY-01. Mutants 161 and 975 refuse; 169 answers `ok`. Ready.
- **S-020** A return's key resent two days later. S-014's first three punches; in +2 13:00 web key kIn. Assert `outcomes`, `live`, 2026-10-15 `live`. Targets 488 `6e3b50e8164ef765`. Rule AR-DAY-01. Mutant records a new arrival. Ready. (Keep the time between 03:00 and 24:00 local so the UTC date equals the local one; see observation 2.)
- **S-021** The same, three days later (in +3 13:00 key kIn). Targets 488 `35627834f3dd894d`. **Blocked**: AR-DAY-01 has no time limit; read literally it agrees with the mutant.

### Needs a field the adapter does not read (`AttendanceResult::$punch`, `$outcome->code`, `->minutes`, `->by`, and `AttendanceRefused::$permanent`, all available in `accuracyPunch()`)

- **S-022** Answers on plain days, using existing inputs: GC-STATUS-001 (on time in), GC-STATUS-002 (late in), GC-EARLY-001 (early out), GC-EARLY-004 (on-time out), GC-BREAK-003 (second session, flagged). Fields: `outcome.code`, `outcome.minutes` per punch. Targets 330 `0f63734a1c445805`, `27bbff20c9e24ae0`; 331 `02b03e96e4a65ebb`; 336 `1f18141d639c49a8`, `f1c4ddbbb15db704`, `b79e1865b10a7e61`, `a7b5a1e4dfbaf841`; 915 `ddb8e77072f7be6b`; 917 `00afab1e93b48cb6`. No rule.
- **S-023** Answers to a merged check-in. GC-DAY-005 inputs (merge into the open record), and a backdated merge: S1; in 08:30 kiosk; in 08:27 mobile (sent second). Field `outcome.code` of the second punch. Targets 916 `18a24b7ae98e991f`, `9d00032928c5fcc5`. No rule (AR-DAY-03 declines).
- **S-024** Replays of keys held in a reopened day's breaks. S-014's first three punches; then in 13:00 web key kIn; then out 12:00 web key kOut. Fields `punch` and `outcome.code` of punches 4 and 5. Targets 180 `e7f7274bf6e6332a`, `60e96ee344741d31`, `6baf04a7d074cdfc`; 185 `48257a7a97bf7733`; 186 `4ba80dd908968222`. No rule.
- **S-025** "Already checked in" twice after a return. S1; in 08:25 web; out 12:00 web; in 13:00 kiosk (reopens); in 13:30 mobile; in 13:40 qr. Fields `outcome.code`, `minutes`, `by` of punches 4 and 5. Targets 346 `d82a0b1855ed47b7`, `c1aa708664cfee06`; 347 `13fe4ce3e353f04a`; 371 `e3e0527302e30aa5` (punch 5 only); 372 `6f8b57873a81a6f4`. No rule.
- **S-026** "Already checked out" after a return. S1; in 08:25 web; out 12:00 web; in 13:00 web; out 17:30 kiosk; out 17:32 mobile; out 17:34 qr. Fields `outcome.minutes`, `by` of punches 5 and 6. Targets 357 `23fdde6301259565`, `efd909a1bcfe1cce`; 358 `f4c38dad1a9f797d`; 371 `aacf619dd8289566`, `e0e5b09da863f53f`; 372 `6f8b57873a81a6f4`. No rule.
- **S-027** A leaver's punch. S1; `setup.termination_date` 2026-10-12; in 08:30 web. Field: the refusal's `permanent`. Targets 218 `07e3a5530ae51656`. AR-DAY-10 for the refusal; no rule for finality.

## 4. Register gaps, and engine observations

### Register gaps

1. **The punch's answer has no rule.** What a punch is told (`PunchOutcome` code, minutes, by, at; the `punch` direction of a replay) is decided nowhere; AR-DAY-03 says so for merges. 27 survivors depend only on it (the NF class), and one more (784) is blocked by it.
2. **"Within 5 minutes" at exactly 5 for an Automatic punch (AR-DAY-06).** Not stated. GC-DAY-006 reads AR-DAY-03 inclusively; AR-DAY-04 is inclusive in the code. Affects 288.
3. **AR-DAY-01 has no time limit**, but the engine bounds the lookup of keys moved into breaks to a date window (lines 488 to 489). Affects 488.
4. **Automatic check-out and later punches (AR-AUTO-03).** Not stated: whether an Automatic punch counts as "the person's own check-out"; the bound that an Automatic punch may replace an automatic check-out only until 6 hours after the shift's end (code comment, lines 682 to 686); and that nothing replaces it when a later record exists (line 726). Affects 271, 664, 726.
5. **Terminal break buttons** (`processBreak`): no rule that a break punch never opens or closes the day, or what happens with none open. Affects 226, 490.
6. **Finality of a refusal** (`permanent`): no rule. Affects 218. Arguably out of scope like the other refusals.
7. **Ratings after the setup changes.** Status is stored at punch time; late and early minutes are recomputed from the shift's current times and the current day-off answer. AR-MIN-06 covers a holiday added after the punch; nothing covers a holiday removed, a working week changed, a shift's times edited or a shift deleted. Affects 1045, 1099, 1111 x2, 1117, 1124 x2, 1165 x2.
8. **A late day with zero late minutes.** AR-MIN-01 with AR-CLOCK-04 gives 0 for a late check-in within the first minute (grace 0), but no row says that a late status with 0 minutes is intended. Not blocking (S-003 asserts the minutes only), but worth one sentence.
9. Already known: AR-NIGHT-05 (exact 14 hours) blocks 707 `e84e41e6c1b879e6`.

### Engine observations (not verdicts)

1. **Line 288 is the only 5-minute window that excludes exactly 5 minutes.** `processAuto` uses `< MERGE_WINDOW_MINUTES`, so an Automatic punch at exactly 5:00 after the check-in is a check-out. A check-in at exactly 5:00 is merged (`processCheckIn` line 784 `>`, `ConflictResolver` `<=`), and a check-out at exactly 5:00 after the day's check-out is a repeat (`findJustClosed` uses `whereBetween`, inclusive). If the register settles "within" as inclusive, as the existing cases read AR-DAY-03, the engine is the one out of line here.
2. **Line 488 dates the key window by the UTC day.** `$moment` is UTC (`resolveMoment`), and `->subDays(2)->format('Y-m-d')` is compared with the local `date` column. For Addis Ababa a punch between 00:00 and 03:00 local is on the previous UTC day, so the window shifts by a day for it. `processBreak` (lines 420 to 425) does the same lookup in the tenant's zone. The window also gives AR-DAY-01 a time limit the register does not have.
3. **Windows are measured with float minutes in some places and cut-down minutes in others.** Carbon 3's `diffInMinutes()` returns a float. Line 535 casts it (`(int)`), so the 180-minute break is measured in whole minutes cut down (10:00:00 to 13:00:59 counts as 180 and reopens). Lines 288, 707 and 784 compare the float, so the 5-minute and 14-hour windows are measured to the second. This is exactly the question of AR-CLOCK-06 (Undecided), answered differently for different windows.
4. **The `$settings !== null` tests on lines 594, 895 and 1017 are always true.** `decide()` passes the result of `AttendancePolicy::for()`, which is never null, and every path passes it on. Not a defect; it means risk scoring cannot be skipped by a missing setting, and the nullable parameters are misleading.
5. **Stored status and recomputed minutes can disagree.** `lateMinutes`/`earlyMinutes` read the shift's current window and the current day-off answer, while the status was set at the punch. After a shift's start is moved later, a `late` record can sit before the new start (minutes clamp to 0 while the status stays late). After a shift is soft-deleted, `$record->shift` is null, so a `late` record reports 0 late minutes and `reclassify` leaves it as it is. Inferred from the code; not exercised.
6. **The exclusion on line 726 can refuse a check-out the register seems to allow.** With an automatically closed night record and a short later record the same morning, a check-out an hour after the later record closed is refused (`no_open_check_in`), though the night record is still within 14 hours of its check-in and AR-AUTO-03 says the person's own later check-out replaces an automatic one. Which answer is right is gap 4.

## 5. Every id, once

| Id | Line | Mutator | Class | Scenario |
|---|---:|---|---|---|
| 2b80e90e55210555 | 70 | BooleanAndToBooleanOr | OUTSIDE | - |
| 26d9dcd6992e2e81 | 70 | IfNegated | OUTSIDE | - |
| d6efd7a7738cef10 | 70 | NotIdenticalToIdentical | OUTSIDE | - |
| 414035027c5db343 | 79 | IdenticalToNotIdentical | OUTSIDE | - |
| 5c922181b08727a9 | 79 | IfNegated | OUTSIDE | - |
| ba63ac3137ca3a8a | 115 | DecrementInteger | OUTSIDE | - |
| 83c5f3cd2f3c0e03 | 115 | IncrementInteger | OUTSIDE | - |
| 7fd367c6fb542625 | 118 | DecrementInteger | OUTSIDE | - |
| cc182270640061a2 | 118 | IncrementInteger | OUTSIDE | - |
| 58168f5843bc3988 | 161 | IfNegated | CATCH | S-019 |
| 6108e0ab0d98f76a | 169 | TrueToFalse | CATCH | S-019 |
| e7f7274bf6e6332a | 180 | BooleanAndToBooleanOr | CATCH-NEEDS-FIELD | S-024 |
| 60e96ee344741d31 | 180 | IdenticalToNotIdentical | CATCH-NEEDS-FIELD | S-024 |
| 6baf04a7d074cdfc | 180 | IdenticalToNotIdentical | CATCH-NEEDS-FIELD | S-024 |
| ae6fad2dfa7aaa6f | 184 | TrueToFalse | CATCH | S-014 |
| 48257a7a97bf7733 | 185 | TernaryNegated | CATCH-NEEDS-FIELD | S-024 |
| 4ba80dd908968222 | 186 | TernaryNegated | CATCH-NEEDS-FIELD | S-024 |
| 07e3a5530ae51656 | 218 | TrueToFalse | CATCH-NEEDS-FIELD | S-027 |
| ac8daf2aa7785c42 | 226 | BooleanOrToBooleanAnd | OUTSIDE | - |
| 8159603f1c3f2af9 | 248 | BooleanOrToBooleanAnd | OUTSIDE | - |
| c567176dc10bb7c7 | 248 | IfNegated | OUTSIDE | - |
| 8ea211bd6b5986ae | 248 | RemoveNot | OUTSIDE | - |
| cc0caa8403e3202b | 248 | RemoveNot | OUTSIDE | - |
| 47579b8e45c1954a | 271 | TrueToFalse | CATCH | S-010, S-011 |
| e83e8cce126a80e1 | 271 | TrueToFalse | CATCH | S-010, S-011 |
| 8a06b37b32f17bcc | 288 | SmallerToSmallerOrEqual | CATCH | S-017 |
| add8882d5e4577b9 | 288 | TrueToFalse | NO-EFFECT | - |
| 0f63734a1c445805 | 330 | IdenticalToNotIdentical | CATCH-NEEDS-FIELD | S-022 |
| 27bbff20c9e24ae0 | 330 | IfNegated | CATCH-NEEDS-FIELD | S-022 |
| 02b03e96e4a65ebb | 331 | TernaryNegated | CATCH-NEEDS-FIELD | S-022 |
| 1f18141d639c49a8 | 336 | BooleanAndToBooleanOr | CATCH-NEEDS-FIELD | S-022 |
| f1c4ddbbb15db704 | 336 | IdenticalToNotIdentical | CATCH-NEEDS-FIELD | S-022 |
| b79e1865b10a7e61 | 336 | RemoveNot | CATCH-NEEDS-FIELD | S-022 |
| a7b5a1e4dfbaf841 | 336 | TernaryNegated | CATCH-NEEDS-FIELD | S-022 |
| d82a0b1855ed47b7 | 346 | DecrementInteger | CATCH-NEEDS-FIELD | S-025 |
| c1aa708664cfee06 | 346 | IncrementInteger | CATCH-NEEDS-FIELD | S-025 |
| 13fe4ce3e353f04a | 347 | FalseToTrue | CATCH-NEEDS-FIELD | S-025 |
| 23fdde6301259565 | 357 | DecrementInteger | CATCH-NEEDS-FIELD | S-026 |
| efd909a1bcfe1cce | 357 | IncrementInteger | CATCH-NEEDS-FIELD | S-026 |
| f4c38dad1a9f797d | 358 | TrueToFalse | CATCH-NEEDS-FIELD | S-026 |
| aacf619dd8289566 | 371 | BooleanAndToBooleanOr | CATCH-NEEDS-FIELD | S-026 |
| e0e5b09da863f53f | 371 | IdenticalToNotIdentical | CATCH-NEEDS-FIELD | S-026 |
| e3e0527302e30aa5 | 371 | NotIdenticalToIdentical | CATCH-NEEDS-FIELD | S-025 |
| 6f8b57873a81a6f4 | 372 | TernaryNegated | CATCH-NEEDS-FIELD | S-025, S-026 |
| 4f57011475e77b7f | 392 | DecrementInteger | OUTSIDE | - |
| 51362ba51d31dac9 | 392 | IncrementInteger | OUTSIDE | - |
| 6e3b50e8164ef765 | 488 | DecrementInteger | CATCH | S-020 |
| 35627834f3dd894d | 488 | IncrementInteger | CATCH | S-021 |
| 78b71d763eb4dcfa | 490 | DecrementInteger | NO-EFFECT | - |
| 4d3e5f9504a25e1d | 490 | IncrementInteger | OUTSIDE | - |
| baa7b9cb30be8b30 | 535 | TrueToFalse | NO-EFFECT | - |
| 1ce0c670472493f1 | 558 | TrueToFalse | NO-EFFECT | - |
| a8c6ea2530a02422 | 594 | IfNegated | OUTSIDE | - |
| b728ea1f5b5301e6 | 594 | NotIdenticalToIdentical | OUTSIDE | - |
| 72b3c606800b6e03 | 654 | FalseToTrue | CATCH | S-001 |
| d7857450a1319379 | 664 | TrueToFalse | CATCH | S-015 |
| ee7d29b36869dbd0 | 696 | BooleanAndToBooleanOr | CATCH | S-001, S-012 |
| 16f6562b8b683530 | 703 | BooleanAndToBooleanOr | CATCH | S-007 |
| 9a1e82c07fad86d3 | 703 | IfNegated | CATCH | S-007 |
| 8c056616d893c458 | 703 | NotIdenticalToIdentical | CATCH | S-010 |
| c96c5f4003a9e864 | 707 | BooleanOrToBooleanAnd | CATCH | S-007 |
| 2c18e72c6e77c2a5 | 707 | DecrementInteger | CATCH | S-008 |
| 066c5522f99fdcd1 | 707 | IncrementInteger | CATCH | S-009 |
| 4efc59547d73b1a4 | 707 | MultiplicationToDivision | CATCH | S-007 |
| e84e41e6c1b879e6 | 707 | SmallerToSmallerOrEqual | UNDECIDED-RULE | - |
| 229ca0a5bd390942 | 707 | TrueToFalse | NO-EFFECT | - |
| a126068ccef1a536 | 726 | BooleanAndToBooleanOr | CATCH | S-013 |
| 287f93138ef6a1e5 | 726 | GreaterToGreaterOrEqual | OUTSIDE | - |
| 336f5ddbd09370f2 | 726 | GreaterToSmallerOrEqual | CATCH | S-013 |
| 1c70550a9332fc77 | 726 | NotIdenticalToIdentical | CATCH | S-016 |
| 9529d06fa8cc5d70 | 784 | GreaterToGreaterOrEqual | UNDECIDED-RULE | - |
| a0e2a12de52fe66e | 784 | TrueToFalse | NO-EFFECT | - |
| 1ce4f5b6a02d5df4 | 806 | BooleanAndToBooleanOr | OUTSIDE | - |
| e8e24d317b0999a8 | 806 | IdenticalToNotIdentical | OUTSIDE | - |
| 6e5d7e32dc219399 | 806 | RemoveNot | OUTSIDE | - |
| e86891ca6508672f | 818 | BooleanAndToBooleanOr | CATCH | S-005 |
| 48f9149a3d560321 | 818 | NotIdenticalToIdentical | CATCH | S-006 |
| 1aee33c2e4b036dc | 877 | IfNegated | OUTSIDE | - |
| 2f9cd3abb2b1ff42 | 877 | NotIdenticalToIdentical | OUTSIDE | - |
| 8b53852b42924e8d | 887 | IfNegated | CATCH | S-002 |
| 9734f7d86bc6b1ef | 895 | IfNegated | OUTSIDE | - |
| 4c0bc86be65027f3 | 895 | NotIdenticalToIdentical | OUTSIDE | - |
| 6482f8855c9a5df9 | 909 | IfNegated | OUTSIDE | - |
| ddb8e77072f7be6b | 915 | TrueToFalse | CATCH-NEEDS-FIELD | S-022 |
| 18a24b7ae98e991f | 916 | BooleanAndToBooleanOr | CATCH-NEEDS-FIELD | S-023 |
| 9d00032928c5fcc5 | 916 | NotIdenticalToIdentical | CATCH-NEEDS-FIELD | S-023 |
| 00afab1e93b48cb6 | 917 | IdenticalToNotIdentical | CATCH-NEEDS-FIELD | S-022 |
| 8462f02cf3faf8a3 | 944 | IdenticalToNotIdentical | OUTSIDE | - |
| f7b5d70648171b17 | 971 | NotIdenticalToIdentical | OUTSIDE | - |
| 06522b720434dd1d | 971 | TernaryNegated | OUTSIDE | - |
| 1ab3c4a9b051898f | 975 | NotIdenticalToIdentical | CATCH | S-014, S-019 |
| 05e8905d5236bcb2 | 1017 | IfNegated | OUTSIDE | - |
| a41a6f4b8eadecc0 | 1017 | NotIdenticalToIdentical | OUTSIDE | - |
| 09a2d361b19b9d6f | 1045 | BooleanOrToBooleanAnd | OUTSIDE | - |
| fb391bc165dbc36c | 1045 | BooleanOrToBooleanAnd | OUTSIDE | - |
| 9aa89f0142ae53cb | 1064 | NotIdenticalToIdentical | CATCH | S-018 |
| d977800f8847376b | 1099 | BooleanOrToBooleanAnd | OUTSIDE | - |
| 19c0594570e52c6c | 1111 | DecrementInteger | OUTSIDE | - |
| 464127f003c87411 | 1111 | FalseToTrue | OUTSIDE | - |
| 3c07b4c8d06eaddd | 1111 | IncrementInteger | CATCH | S-003 |
| 60882810f8fd04a1 | 1117 | BooleanOrToBooleanAnd | OUTSIDE | - |
| 909e85c5507f0f6c | 1124 | DecrementInteger | OUTSIDE | - |
| fbc161beb24f4e4d | 1124 | FalseToTrue | OUTSIDE | - |
| 845d8bf75c46c9d2 | 1124 | IncrementInteger | CATCH | S-004 |
| 1296a121d9c9bb2b | 1165 | BooleanAndToBooleanOr | OUTSIDE | - |
| 9561e3892ffd1bc9 | 1165 | BooleanAndToBooleanOr | OUTSIDE | - |
| f75a6e6c878509de | 1178 | BooleanOrToBooleanAnd | NO-EFFECT | - |
| 7408feaee5814f33 | 1198 | BooleanOrToBooleanAnd | OUTSIDE | - |
| 3a3cc936ab1a71b2 | 1198 | IdenticalToNotIdentical | OUTSIDE | - |
| a27b0e86ec3f1739 | 1198 | IdenticalToNotIdentical | OUTSIDE | - |


## 6. Cross-check output

The check run when the triage was written, 2026-11-30:

```
survivor list rows: 110
triage rows: 110
duplicate ids in triage: []
in list, not in triage: []
in triage, not in list: []
line or mutator mismatches: []
per class: {'CATCH': 28, 'CATCH-NEEDS-FIELD': 27, 'NO-EFFECT': 7, 'OUTSIDE': 46, 'UNDECIDED-RULE': 2}
total: 110
```

An attempt to recompute Pest's mutation ids locally did not reproduce the ids of the CI run, so the ids were not recomputed and are those of the survivor list.
