# Attendance rules: the register

Every rule the attendance engine applies when it turns punches into a day, in one place, each with an id. This is the specification the accuracy tests are written against ([production testing/12-ATTENDANCE-ACCURACY.md](<production testing/12-ATTENDANCE-ACCURACY.md>)). How a punch travels through the code is in [ATTENDANCE-PIPELINE.md](ATTENDANCE-PIPELINE.md); this file says what the answer must be.

**When a rule changes, change it here first**, then the code, then the golden case that cites its id. Other documents link to a rule id and do not restate its numbers.

## How to read a row

| State | Meaning |
|---|---|
| Decided | A document states it and the code was read to agree. The oracle implements it and a disagreement is a defect. |
| Implemented | The code does it and no document states it. The oracle copies it so that the tests can run, and the accuracy report counts these rules separately: agreement proves the behaviour is stable, not that it was chosen. |
| Undecided | Nobody has said what the answer should be. The oracle does not guess: cases that depend on it are reported as "rule undecided", not as passes or failures. |

Sources: **05** is [production testing/05-E2E-ATTENDANCE-SHIFTS-DEVICES.md](<production testing/05-E2E-ATTENDANCE-SHIFTS-DEVICES.md>), **07** is [production testing/07-E2E-PAYROLL.md](<production testing/07-E2E-PAYROLL.md>), **PIPE** is [ATTENDANCE-PIPELINE.md](ATTENDANCE-PIPELINE.md), **STAT** is [payroll/STATUTORY-PARAMETERS.md](payroll/STATUTORY-PARAMETERS.md), **BASE** is [audit/BASELINE.md](audit/BASELINE.md). A path under `api/` is the code that was read.

All times below are wall-clock times in the organisation's zone unless a row says UTC.

## 1. Clock and dates

| Id | Rule | Source | State |
|---|---|---|---|
| AR-CLOCK-01 | Punch times are stored in UTC and rated in the organisation's zone, `Africa/Addis_Ababa` unless the organisation set another. 09:00 in Addis is 06:00 UTC. | 05 ground rules | Decided |
| AR-CLOCK-02 | A record's date is the work date in the organisation's zone, never the UTC date. A punch at 01:30 is dated that local day. | 05 ATT-008 | Decided |
| AR-CLOCK-03 | The Ethiopian clock and calendar change what a reader sees and types, never what is stored or rated. 08:40 reads 2:40 and 17:35 reads 11:35. | 05 ATT-014 | Decided |
| AR-CLOCK-04 | Every count of minutes is a whole number, cut down, never rounded: 16 minutes 59 seconds is 16. Each punch is cut to the whole minute when it is recorded (AR-CLOCK-06), then the difference is taken: 08:30:40 to 17:30:20 is 08:30 to 17:30, so 540 minutes. No punch time is rounded to a quarter hour or any other step. | ruled by the owner through the development session on 2026-12-01, after an independent review; no accountant has signed | Decided |
| AR-CLOCK-05 | A terminal's time with no zone offset is read in the terminal's own zone, or the organisation's when the terminal has none. A punch more than 10 minutes ahead of the server is refused as `clock_ahead`. | BASE 25y | Decided |
| AR-CLOCK-06 | The time is cut when the punch is recorded and is stored and shown cut: 08:45:30 is 08:45. The device's raw time is kept in the punch log. Every window in this register is therefore measured in whole minutes between cut times: out 10:00:50 and back 13:01:10 are 10:00 and 13:01, a break of 181 minutes, so a second record and a conflict. A check-out at 17:29:30 on a shift with no early-departure allowance is 17:29, one early minute. A record stored before this ruling keeps its seconds and is read as it is. | ruled by the owner through the development session on 2026-12-01, after an independent review; no accountant has signed | Decided |
| AR-CLOCK-07 | Seconds never reach a split of overtime: each punch is cut first (AR-CLOCK-06), so a span is whole minutes and divides into kinds with no remainder. 17:45:30 to 22:00:40 is 17:45 to 22:00: 255 normal minutes and 0 night. | ruled by the owner through the development session on 2026-12-01, after an independent review; no accountant has signed | Decided |

## 2. Which shift rates the day

| Id | Rule | Source | State |
|---|---|---|---|
| AR-SHIFT-01 | The person's own assignment beats their department's, which beats their branch's. Within a level the latest start date wins. | 05 SHF-009 | Decided |
| AR-SHIFT-02 | With no assignment, the organisation's default rotation applies, then its default shift. | 05 BASE-001, BASE-002 | Decided |
| AR-SHIFT-03 | A rotation's rest day is a rest day. It does not fall through to a department or default shift. | 05 SHF-011 | Decided |
| AR-SHIFT-04 | A shift whose end is not after its start crosses midnight and ends on the next day. | 05 SHF-002 | Decided |
| AR-SHIFT-05 | A punch made before the end of yesterday's midnight-crossing shift belongs to yesterday's work date. | 05 SHF-004; PIPE "One timeline" | Decided |
| AR-SHIFT-06 | With no shift at all the record is `pending`: no late minutes, no early minutes, and no overtime on a working day. | 05 ATT-009, CAP-002 | Decided |
| AR-SHIFT-07 | An assignment governs every day from its start date to its end date, both included. With no end date it has no end. On a day outside those dates it does not apply, and the next level, then the default, decides (AR-SHIFT-01, AR-SHIFT-02). | `api/app/Services/Attendance/ShiftMatcher.php` (`governing()`); [MUTATION-SHIFTS-TRIAGE-2026-12-02](audit/MUTATION-SHIFTS-TRIAGE-2026-12-02.md) | Implemented |
| AR-SHIFT-08 | A rotation's position on a date is the number of whole calendar days from its anchor to the date, taken modulo the cycle length: the anchor is position 0, and a date before the anchor counts backwards. On a 4 day cycle anchored on Monday 2026-10-12, Sunday 2026-10-11 is position 3 and Friday 2026-10-09 is position 1. A position with no step is a rest day (AR-SHIFT-03). An assignment's anchor is its anchor date, else its start date. | `api/app/Services/Shift/ShiftRotationResolver.php` (`offsetFor()`), `ShiftMatcher::rotationShift()`; [MUTATION-SHIFTS-TRIAGE-2026-12-02](audit/MUTATION-SHIFTS-TRIAGE-2026-12-02.md) | Implemented |
| AR-SHIFT-09 | A person's shift for a day, as shift coverage and the timesheet report read it, is none on a day their shift does not work, as it is on a rotation's rest day: on a fixed shift that works Monday to Friday, Saturday and Sunday have no shift. | `ShiftMatcher::shiftsBetween()`, `shiftOn()`; [MUTATION-SHIFTS-TRIAGE-2026-12-02](audit/MUTATION-SHIFTS-TRIAGE-2026-12-02.md) | Implemented |
| AR-SHIFT-10 | A shift whose start and end are the same time, such as 07:00 to 07:00. AR-SHIFT-04 read literally makes it a 24 hour shift that crosses midnight, and `Shift::crossesMidnight()` agrees; the API refuses it as a shift of no length (`ShiftRules`), but the factory, the organisation templates and a direct write can store one. Which reading holds, or whether such a shift is invalid everywhere, is not decided. | [MUTATION-SHIFTS-TRIAGE-2026-12-02](audit/MUTATION-SHIFTS-TRIAGE-2026-12-02.md) section 5 | Undecided |

## 3. Status of the day

| Id | Rule | Source | State |
|---|---|---|---|
| AR-STATUS-01 | Present: checked in at or before shift start plus the shift's grace minutes. Late: any later. On 08:30 with 15 minutes of grace, 08:45 is present and 08:46 is late. | 05 ground rules, ATT-002, ATT-003 | Decided |
| AR-STATUS-02 | Grace is the shift's `grace_minutes`. The organisation column `attendance_settings.grace_period_minutes` rates nothing. | 05 BASE-004 | Decided |
| AR-STATUS-03 | Early leave: the day was present and the check-out is before shift end minus the shift's early-departure minutes. On 17:30 with 15, 17:15 is not early and 17:14 is. | 05 ground rules, ATT-005 | Decided |
| AR-STATUS-04 | A late day stays `late` when the person also leaves early. | 05 PUNCH-010; 07 LATE-004 | Decided |
| AR-STATUS-05 | A manual entry and an imported row are rated exactly as a live punch at the same times. | 05 AIMP-002, CAP-001, CAP-002 | Decided |
| AR-STATUS-06 | `absent`, `on_leave` and `holiday` are never stored on a record. They are worked out when read (section 8). | `api/app/Services/Attendance/ExpectedDays.php` | Implemented |
| AR-STATUS-07 | A check-in at 08:45:30, with grace ending at 08:45:00, is cut to 08:45 and is present, with 0 late minutes. 08:46:00 is the first late minute (AR-CLOCK-06). | ruled by the owner through the development session on 2026-12-01, after an independent review; no accountant has signed | Decided |
| AR-STATUS-08 | On a day off (a rest day by the person's shift or rotation, or a public holiday of their branch) a record is `present`, never `late` or `early_leave`: there are no scheduled hours to be late for. A day of approved leave is not a day off here (AR-ABS-08). | AR-MIN-06; BASELINE 25bu | Implemented |
| AR-STATUS-09 | A day that is late and also ends early is counted in both: on the timesheet its cell carries the `late` flag and the `early` flag, the totals count it in `late_days` and in `early_days`, and its minutes are late plus early (AR-MIN-03). Its one letter is L, because late outranks early. On 08:30 to 17:30 with no grace and no early-departure allowance, in at 08:31 and out at 17:29 is 1 late minute and 1 early minute, one late day and one early day. AR-STATUS-03 defines early leave on a present day only; no document says whether a late day is also an early day. | `api/app/Services/Attendance/TimesheetLedger.php` (`cell()`, `workdayCode()`); [MUTATION-DAYS-TRIAGE-2026-12-01](audit/MUTATION-DAYS-TRIAGE-2026-12-01.md) | Implemented |

## 4. Minutes

| Id | Rule | Source | State |
|---|---|---|---|
| AR-MIN-01 | Late minutes count from shift start, not from the end of grace, and only on a late day. 08:46 on an 08:30 shift is 16, and so is 08:46:59 (AR-CLOCK-04). | 05 ATT-002; 07 LATE-004 | Decided |
| AR-MIN-02 | Early minutes count from the check-out to shift end, only when the check-out is early by AR-STATUS-03. 17:10 against 17:30 is 20. | 05 ATT-005; 07 LATE-004 | Decided |
| AR-MIN-03 | A late day that also ends early missed late plus early minutes: 08:46 to 17:10 is 16 + 20 = 36. | 07 LATE-004 | Decided |
| AR-MIN-04 | Worked minutes are check-out minus check-in, minus the shift's fixed `break_minutes` once, never below zero. The break actually taken is stored and is not what is subtracted. 08:50 to 17:00 with a 60 minute break is 430. On a split shift (section 11) the unpaid gap between the two segments, and any recorded absence that touches it, is subtracted as well (AR-SPLIT-02). | 05 PUNCH-011; PIPE "A break inside the day" | Decided |
| AR-MIN-05 | A record with no check-out has worked minutes 0. A record with no shift subtracts no break. | `api/app/Models/AttendanceRecord.php` `workedMinutes()` | Implemented |
| AR-MIN-06 | Late and early minutes are zero on a day that is not a working day for the person: on the record, in payroll's reconciliation and in a lateness decision, as on the timesheet. Since 2026-11-28 also for a record stored before then, and for a holiday added after the punch. | `api/app/Services/Attendance/TimesheetLedger.php`, `AttendanceEngine::lateMinutes()`; BASELINE 25bu | Implemented |
| AR-MIN-07 | Arriving before shift start is not overtime: on a working day only time after the shift's end counts (AR-OT-01). It earns nothing else either; no document gives it a value. | 07 section 1.3 ("only time after the shift ends counts") | Decided |
| AR-MIN-08 | Whether a day with two records (a second session, AR-BREAK-02) has the shift's break subtracted once per record or once for the day. | none | Undecided |
| AR-MIN-09 | What a day's worked minutes are when two of its records overlap (a far entry kept by AR-DAY-07 and AR-DAY-08 that overlaps a live record). Each record counts its own (AR-MIN-04), only the record that pays overtime by AR-OT-07 counts, or the time covered is counted once, less the break once. In 08:20:00 to 17:21:19 with an entry 07:21:23 to 08:23:06 on S1 (cut to 08:20 to 17:21 and 07:21 to 08:23): 483, 481 or 540. The second reading is what the timesheet ledger does today (`TimesheetLedger::build` leaves the shorter overlapping record out, so its worked minutes are dropped). It depends on AR-OT-14's open meaning of "longest". The same question governs the day's late and early minutes on the timesheet: the skipped record's early minutes are left out. | none | Undecided |
| AR-MIN-10 | What a past day's status and its late and early minutes are after the day's setup changes: the shift's times are edited, the shift is deleted, the working week changes, or a holiday on that day is added or removed. The status is stored when the punch is made; the late and early minutes are worked out again from the shift as it is now and the day as it is now, so the two can disagree. AR-MIN-06 settles only a holiday added later. Measured 2026-12-01 (`tests/Feature/Attendance/ShiftAndHolidayEditsLatenessTest.php`), for a check-in at 08:46 on an 08:30 shift with 10 minutes' grace: after the shift is deleted, or its start moved to 09:00, the day stays `late` but reads 0 late minutes on the timesheet, in payroll's reconciliation, and in the most a lateness decision may deduct, so a new decision for it is refused; after the start is moved to 08:00 the same day reads 46 instead of 16, and a 46 minute decision is accepted. Payroll deducts only minutes an approved lateness decision wrote on the record, so a decision approved before the change keeps its 16. A punch made on a holiday is rated present and stays present with 0 minutes if the holiday is removed later. Nothing re-rates past days when a shift or a holiday changes. | [MUTATION-ENGINE-TRIAGE-2026-11-30](audit/MUTATION-ENGINE-TRIAGE-2026-11-30.md) | Undecided |
| AR-MIN-11 | Short minutes, the figure on the timesheet's totals that the report shows as short hours: for each workday that is over and has a code, the scheduled minutes less the worked minutes when that is above 0, else 0. An absent day is short its scheduled minutes in full. A day with no code (today, or an organisation that records no attendance) adds nothing, and approved leave, a holiday or a rest day is never short. It is counted day by day, so a long day does not buy back a short one: 480 worked of 480 is 0, 420 of 480 is 60, an absent day is 480, and the three days are 540. No document defines it. | `api/app/Services/Attendance/TimesheetLedger.php` (`totals()`); [MUTATION-DAYS-TRIAGE-2026-12-01](audit/MUTATION-DAYS-TRIAGE-2026-12-01.md) | Implemented |
| AR-MIN-12 | A shift's scheduled minutes for a day are its window less `break_minutes` less the gap between its segments (AR-SPLIT-01), and never below 0. A break as long as the window, or longer, schedules 0 minutes: 08:00 to 09:00 with a 60 or a 120 minute break schedules 0. | `api/app/Models/Shift.php` (`scheduledMinutesOn()`); [MUTATION-SHIFTS-TRIAGE-2026-12-02](audit/MUTATION-SHIFTS-TRIAGE-2026-12-02.md) | Implemented |

## 5. One record a day

| Id | Rule | Source | State |
|---|---|---|---|
| AR-DAY-01 | The same idempotency key returns the original record and records nothing. A key answers only for the person whose punch used it. | 05 ground rules, ATT-013 | Decided |
| AR-DAY-02 | A second check-in while the day is open adds nothing ("already checked in"). A tap is a duplicate when the same method already has a tap in the same cut minute (AR-CLOCK-06) on that day's record, whichever tap opened the record or survived a merge: kiosk 08:00:10, mobile 08:00:40 (one arrival), then kiosk 08:00:55 or mobile 08:00:58 are both duplicates. A queued phone tap (`offline_mobile`) and a live phone tap (`mobile`) are two methods, so one of each in one minute is a repeat of the arrival (AR-DAY-03), not a duplicate. A same-method tap in another cut minute but within 5 minutes (07:55:39 then 07:56:14) is likewise a repeat under AR-DAY-03, one record. A retry carries its key (AR-DAY-01) and is recognised as the same punch. | 05 PUNCH-008; ruled by the owner through the development session on 2026-12-01 | Decided |
| AR-DAY-03 | Two check-ins within 5 minutes from different methods are one arrival: the earliest check-in and the latest check-out are kept. From the same method, a tap in another cut minute but within 5 minutes (AR-CLOCK-06, AR-DAY-02) is a repeat: it adds no record and no time. The second punch is answered "already checked in" in both cases, with no new record; whether the answer is flagged as a duplicate is AR-DAY-02's (the same method in the same cut minute), so a test asserts the record and not the flag for a repeat. | PIPE "Duplicates"; 05 CON-002 | Decided |
| AR-DAY-04 | A check-out, or an Automatic punch, within 5 minutes of the day's check-out is a repeat. The first check-out stands. | 05 PUNCH-007 | Decided |
| AR-DAY-05 | A check-out with nothing open and nothing closed in the last 5 minutes is refused. | 05 ATT-006 | Decided |
| AR-DAY-06 | An Automatic punch is a check-in when nothing is open, a repeat within 5 minutes of the check-in, and a check-out otherwise. | 05 PUNCH-004, PUNCH-005 | Decided |
| AR-DAY-07 | A manual or imported entry more than 5 minutes from an existing punch is kept as a second record and flagged as a conflict. | 05 CON-001, AIMP-004 | Decided |
| AR-DAY-08 | The 5 minutes of AR-DAY-07 are measured between check-ins only: the entered record's check-in against the check-in of a record already on the day. Its check-out, and the check-out of the record, are not measured. An entry more than 5 minutes from every check-in of the day is the far case of AR-DAY-07 (a second record, flagged) whatever its check-out is near. Not merged, and why: (1) a live check-in at 08:30, still open, and an entry 06:00 to 08:28: merging on the entry's check-out would close the open day at 08:28 and the person's real check-out would find nothing open (GC-DAY-013); (2) a record 08:00 to 12:00 and an entry 12:04 to 17:00: adjacent sessions are not a duplicate, and merging would pay the gap (GC-DAY-014); (3) a record 08:30 to 17:00 and an entry 08:00 to 17:00: the departures match but the arrivals are 30 minutes apart, and merging would move the arrival back with no flag (GC-DAY-015). The near case is GC-DAY-009. It covers a manual entry, an imported row and an approved missed-punch claim. Ruled 2026-11-30 (delegated by the owner to the lead); it is the engine's behaviour on main. A reading that measured any punch against any punch was built on 2026-11-30, reviewed and rejected on the examples above. Which of several records within 5 minutes is taken is not stated (open). | `ConflictResolver::resolve`, `EnteredAttendance::enter` | Decided |
| AR-DAY-09 | A check-in begins a new record on its own work date unless a record of that same work date is open (AR-DAY-02). A record still open from an earlier work date does not absorb it: the closing windows of AR-NIGHT-02 are about check-outs. In at 19:00 and never out, then in at 08:25 the next morning: two records, one per work date. | AR-DAY-02, AR-NIGHT-02 | Decided |
| AR-DAY-10 | A person who has left (resigned, terminated or retired) records nothing dated after their termination date in the organisation's zone: the punch is refused, with the reason `employee_has_left`, and makes no record. A punch dated on or before that day still counts, however late it reaches the server. A leaver with no termination date records nothing. | PIPE "One entry point" step 3; 05 ground rules ("a leaver"); the statuses and the reason code from `api/app/Services/Attendance/AttendanceEngine.php` | Decided |
| AR-DAY-11 | What a punch is told: the outcome shown to the person (checked in, checked out, already checked in or out, late, early), with its minutes and the method it names. No document says what the answer should be, so no test can call it right or wrong; AR-DAY-03 already declines to state it for a merged arrival. 27 mutation survivors in `AttendanceEngine` show only in this answer. | [MUTATION-ENGINE-TRIAGE-2026-11-30](audit/MUTATION-ENGINE-TRIAGE-2026-11-30.md) | Undecided |
| AR-DAY-12 | "Within 5 minutes" includes exactly 5 minutes, measured between the two cut minutes (AR-CLOCK-06), in every window that uses it: a second check-in (AR-DAY-03), a check-out after the day's check-out (AR-DAY-04), an entered check-in (AR-DAY-08) and an Automatic punch after the check-in (AR-DAY-06). A check-in at 08:00:30 and an Automatic punch at 08:05:10, or at 08:05:59, are 08:00 and 08:05: a repeat of the arrival, not a check-out. | ruled by the owner through the development session on 2026-12-01, after an independent review; no accountant has signed | Decided |
| AR-DAY-13 | How long an idempotency key holds. AR-DAY-01 gives it no limit, and two authors reading the register both took it as none (GC-BREAK-007 pins a key resent two days later as a duplicate). The engine looks up a key that was moved into a day's breaks only within a window of days around the punch, and dates that window by the punch's UTC day, so a key resent later than the window is recorded as a new punch. | [MUTATION-ENGINE-TRIAGE-2026-11-30](audit/MUTATION-ENGINE-TRIAGE-2026-11-30.md) | Undecided |
| AR-DAY-14 | Which open record a check-out closes when yesterday's record, still inside its closing window (AR-NIGHT-02), and today's are both open. It decides whether a later check-in reopens today's day (AR-BREAK-01) or is already checked in. | [MUTATION-ENGINE-TRIAGE-2026-11-30](audit/MUTATION-ENGINE-TRIAGE-2026-11-30.md) (GC-DAY-020 leaves the break list unasserted for this reason) | Undecided |

## 6. A break inside the day

| Id | Rule | Source | State |
|---|---|---|---|
| AR-BREAK-01 | A live check-in after a check-out on the same work date reopens the day when the gap is at most 180 minutes and the check-in is before the shift's end. The day is then one record from the first check-in to the last check-out. The return may be in the same cut minute as the check-out (out 10:00:20, back 10:00:50): a gap of 0 minutes, the day reopens with a break of no minutes. | PIPE "A break inside the day"; 05 PUNCH-011; the same-minute return ruled 2026-12-01 | Decided |
| AR-BREAK-02 | A return after the shift's end, or after more than 180 minutes, is a second record and a conflict. | 05 PUNCH-012 | Decided |
| AR-BREAK-03 | After a return, an `early_leave` caused by the morning check-out goes back to `present`; `late` stays `late`; the last check-out decides early leave. | PIPE "A break inside the day" | Decided |
| AR-BREAK-04 | With no shift, the 180 minute gap alone decides. | PIPE "A break inside the day" | Decided |
| AR-BREAK-05 | A day in an approved or paid payroll run is never reopened. | PIPE "A break inside the day" | Decided |
| AR-BREAK-06 | A terminal's break buttons (`break_out`, `break_in`): whether such a punch can open or close the day, and what happens when no record is open. No document says. | [MUTATION-ENGINE-TRIAGE-2026-11-30](audit/MUTATION-ENGINE-TRIAGE-2026-11-30.md) | Undecided |

## 7. Night shifts, closing a day, automatic check-out

| Id | Rule | Source | State |
|---|---|---|---|
| AR-NIGHT-01 | A night shift's record is dated the night it began. A 00:30 check-in on a 22:00 shift is late and dated the day before. | 05 SHF-004 | Decided |
| AR-NIGHT-02 | Yesterday's open record can be closed within 14 hours of its check-in, or, for a shift that crosses midnight, until 6 hours after the shift's end. | 05 SHF-013; `api/app/Support/AttendanceRules.php` | Decided |
| AR-NIGHT-03 | An Automatic punch closes yesterday's record only until 6 hours after its shift's end. Later, it is a new arrival. | 05 SHF-013 | Decided |
| AR-NIGHT-04 | A manual or imported check-out earlier on the clock than the check-in is the next morning. A span of more than 14 hours is refused as a mistyped time; exactly 14 hours is accepted, so a typed entry and a live check-out (AR-NIGHT-05) agree. | ruled by the owner through the development session on 2026-12-01, after an independent review; no accountant has signed | Decided |
| AR-AUTO-01 | With automatic check-out on, a record still open once shift end plus the setting's minutes (default 120) has passed is closed at the shift's end, not at the time the job ran. | 05 AUTO-001 | Decided |
| AR-NIGHT-05 | The closing boundaries are inclusive. Exactly 14 hours after the check-in, and exactly 6 hours after the shift's end, are still inside the closing window (AR-NIGHT-02, AR-NIGHT-03, AR-AUTO-04). A check-in at or after the shift's end is not closed automatically (AR-AUTO-02): on S1, a check-in at 17:30 stays open through the job, and an Automatic punch at 23:45 then closes it. A record with no shift can be closed by a check-out or by an Automatic punch within 14 hours of the check-in, inclusive, and is never closed by the automatic check-out job. | ruled by the owner through the development session on 2026-12-01, after an independent review; no accountant has signed | Decided |
| AR-AUTO-02 | A check-in made at or after the shift's end, or more than 2 days old, is not closed automatically (AR-NIGHT-05). | 05 AUTO-002 | Decided |
| AR-AUTO-03 | The person's own later check-out replaces an automatic one. | BASE 25ag | Decided |
| AR-AUTO-04 | (a) An Automatic punch after an automatic check-out, inside the window, replaces the check-out: the day is closed at the punch. An automatic check-out is not a punch; AR-DAY-04's 5 minutes do not apply to it. (b) The window is until 6 hours after the shift's end, inclusive: on S1, 23:30:00 is inside and 23:31 is a new arrival. A directed check-out has no bound on today's record. (c) It is refused when the person already has a later record. (d) The automatic check-out mark is cleared when it is replaced, and the audit history keeps that it was automatic. | ruled by the owner through the development session on 2026-12-01, after an independent review; no accountant has signed | Decided |

## 8. Expected days and absence

| Id | Rule | Source | State |
|---|---|---|---|
| AR-ABS-01 | Each day is classed in this order: not employed (before the hire date or after the termination date), holiday, rest day, on leave (approved leave), workday. | [BLUEPRINT-ASSESSMENT-2026-10-20.md](audit/BLUEPRINT-ASSESSMENT-2026-10-20.md); `api/app/Services/Attendance/ExpectedDays.php` | Decided |
| AR-ABS-02 | A rest day comes from the person's rotation, else their shift's working days, else the organisation's working week (Monday to Friday unless set). Saturday and Sunday are never assumed. | 05 SHF-011, ABS-003 | Decided |
| AR-ABS-03 | A holiday set for one branch applies to that branch's people only. | 05 HOL-003 | Decided |
| AR-ABS-04 | Absent: a workday that has passed (up to yesterday in the organisation's zone) with no record that is not voided and holds a punch. | 05 ABS-001, ABS-003 | Decided |
| AR-ABS-05 | An organisation with no attendance recorded in the period has no absences. | BLUEPRINT-ASSESSMENT 2026-10-24 note | Decided |
| AR-ABS-06 | Payroll lists absences and deducts nothing for them until a person settles the day. | 07 RCN-006 | Decided |
| AR-ABS-07 | Half a day of approved leave makes the whole day on leave. | none | Undecided |
| AR-ABS-08 | How a record on a day of approved leave is rated: as a working day (late, early, overtime from the shift's end) or as a day off (the whole span overtime, as AR-OT-02). | none | Undecided |
| AR-ABS-09 | The timesheet's code M, a missing punch: a workday with a record that has a punch, and an exception that nobody has settled, a missed punch (a record left open more than 14 hours) or an automatic check-out. Its hours cannot be trusted, so it reads M, counts in `missing_days` and still counts as present. When reconciliation lists several exceptions for one day, the timesheet keeps one: a missed punch, then an automatic check-out, then an absence, then any other (an unresolved conflict, overtime to approve, a correction waiting), and among equals the first listed, which is the first by type name. A day with a missed punch and an unresolved conflict reads M, not the conflict's letter. No document defines the code or the ranking. | `api/app/Services/Attendance/TimesheetLedger.php` (`workdayCode()`, `exceptionsByEmployee()`, `rank()`); [MUTATION-DAYS-TRIAGE-2026-12-01](audit/MUTATION-DAYS-TRIAGE-2026-12-01.md) | Implemented |
| AR-ABS-10 | Attendance recorded (AR-ABS-05) means a record that is not voided and holds a punch, of anyone in the organisation, dated on a day of the span being read that is over: up to yesterday in the organisation's time zone, or the whole span once it has ended. A record dated today does not count until today is over (AR-ABS-04). A record dated outside the span never counts. Absences are counted only from AR-ABS-11's date. | Owner ruling 2026-12-01, made through the session after independent review; BASELINE 25cs | Decided |
| AR-ABS-11 | No workday before the organisation's attendance start date is absent; it reads no code. HR sets the date in the attendance settings. Until it is set, it is the date of the organisation's first record that is not voided and holds a punch. Hire dates and the product's go-live do not set it. | Owner ruling 2026-12-01, made through the session after independent review; BASELINE 25cs | Decided |

## 9. Overtime

| Id | Rule | Source | State |
|---|---|---|---|
| AR-OT-01 | On a working day, overtime is the time worked after the shift's end: from the later of the shift's end and the check-in, to the check-out. 08:40 to 19:00 on a shift ending 17:30 is 90 minutes. A record checked in at 17:45 and out at 20:00 on that shift is 135, not 150: the quarter hour before the check-in was not worked. Each record counts its own; a day with two records adds them. | 07 section 1.3 ("only time after the shift ends counts"), PAY-031 | Decided |
| AR-OT-02 | On a rest day or a public holiday, the whole span from check-in to check-out is overtime, with no break subtracted. | 07 section 1.3 | Decided |
| AR-OT-03 | The night window runs from 22:00 up to, not including, 06:00: the minute 22:00 to 22:01 is night and the minute 06:00 to 06:01 is not. It applies on every calendar day an overtime span touches. On a working day, minutes inside it are night minutes and the rest are normal; on a holiday they are holiday night minutes and the rest are holiday minutes. | STAT `overtime.night_window` | Decided |
| AR-OT-11 | Overtime on a day takes the day's class (AR-ABS-01): a holiday that falls on a rest day is paid as a holiday. | AR-ABS-01, 07 section 1.3 | Decided |
| AR-OT-12 | On a rest day every minute is rest day overtime, the night window included: there is no rest day night rate, and the rest day rate (2.0) is above the night rate (1.75). | 07 section 1.3 (the table has no rest day night row) | Implemented |
| AR-OT-04 | Multipliers are never below normal 1.5, night 1.75, rest day 2.0, holiday 2.5, holiday night 2.5. An organisation may set higher ones. | STAT `overtime.minimum_rates` | Decided |
| AR-OT-05 | Hourly rate is the contract's monthly basic, before proration and deductions, divided by working days in the month (22 unless set, 20 to 31) times 8. Pay per kind is basic times minutes times multiplier, divided by working days times 480, rounded once. Basic 8,800 gives 50.00 an hour; two normal hours pay 150.00, night 175.00, rest day 200.00, holiday 250.00. | 07 section 1.3 | Decided |
| AR-OT-06 | The limits (240 minutes a day, 720 a week, the organisation's daily cap) flag a run. Every minute is still paid, approved or not. | 07 section 1.3, PAY-029 | Decided |
| AR-OT-07 | Records of one person that overlap pay overtime once: the longest pays, the lowest id on a tie. A record ending exactly when the next begins does not overlap. | BASE 25ad | Decided |
| AR-OT-08 | A record with no shift has no overtime on a working day. | 05 CAP-002; `api/app/Models/AttendanceRecord.php` `overtimeWindow()` | Decided |
| AR-OT-09 | There is no minimum before overtime counts: a check-out 3 minutes after the shift's end pays 3 minutes, because every minute is paid (AR-OT-06). Whether to introduce a floor is an owner decision proposed in [OVERTIME-WORKING-TIME-PLAN-2026-11-28.md](audit/OVERTIME-WORKING-TIME-PLAN-2026-11-28.md), not a gap in today's rule. | 07 section 1.3, PAY-029 | Decided |
| AR-OT-13 | Which day's class applies to the part of a night shift's overtime that falls on its second calendar day: the work date's (the night it began, AR-NIGHT-01) or that calendar day's own. S2 worked 21:58 to 07:30 with a public holiday on the second day: 90 minutes of normal overtime by the first reading, 90 of holiday by the second. | none (AR-OT-03 speaks of every calendar day for the night window only) | Undecided |
| AR-OT-14 | Which record pays when overlaps form a chain (A overlaps B and B overlaps C, but A does not overlap C), and whether "longest" in AR-OT-07 means the span, the worked minutes or the overtime minutes. | none | Undecided |
| AR-OT-10 | The legal limits themselves (240 and 720) and which kinds they cover. The limits are the law's, Art. 67(2) of Proclamation 1156/2019 as read from the English text: four hours in a day and twelve in a week, 240 and 720 minutes. They keep covering normal and night overtime, they flag a run and refuse nothing. | STAT; ruled by the owner through the development session on 2026-12-01; held by `tests/Feature/Payroll/OvertimeLimitWarningTest.php` (240 and 720) | Decided |

## 10. Lateness deduction

| Id | Rule | Source | State |
|---|---|---|---|
| AR-LATE-01 | Nothing is deducted for lateness unless the organisation switched deductions on and a person decided the minutes for that record. | 07 LATE-001, LATE-002 | Decided |
| AR-LATE-02 | At most the minutes missed (AR-MIN-03) can be decided for a record. | 07 LATE-004 | Decided |
| AR-LATE-03 | The deduction is decided minutes times the monthly basic in force, divided by (`payroll.working_days_per_month` × `payroll.hours_per_day` × 60), rounded once, half up (corrected 2026-12-01: it said a fixed 480 and rounded down). Only lateness is capped: it takes only the room that the loans and cost sharing leave under one third of the monthly basic, and never more than the basic left. Loans and cost sharing are not reduced by the third. 90 minutes at a monthly basic of 880,000 cents is 90 × 880,000 / 10,560 = 7,500 cents. The rules are PYR-LATE-02 to PYR-LATE-06, PYR-ROUND-04 and PYR-ROUND-05 in [payroll/PAYROLL-RULES.md](payroll/PAYROLL-RULES.md). | 07 LATE-005, LATE-006; PAYROLL-RULES, ruled 2026-12-01 | Decided |

## 11. Split shifts (two work segments)

A shift may carry a second segment: `split_out_time`, the end of the first, and `split_in_time`, the start of the second, both set or both empty ([SPLIT-SHIFT-PLAN-2026-11-30.md](audit/SPLIT-SHIFT-PLAN-2026-11-30.md)). The examples use 08:00 to 12:00 and 14:00 to 18:00, grace 10, early departure 15, `break_minutes` 0 unless a row says otherwise. **A shift with no second segment is rated by sections 1 to 10 exactly as before; nothing in this section applies to it.** The gap is the time from `split_out_time` to `split_in_time`; the shift's window is still its first start to its last end, so AR-SHIFT-04, AR-NIGHT-* and AR-AUTO-* read the last segment's end.

| Id | Rule | Source | State |
|---|---|---|---|
| AR-SPLIT-01 | Scheduled minutes are the window less `break_minutes` less the gap. 08:00 to 18:00 with a 120 minute gap is 480. A shift with no second segment has a gap of 0. | PLAN "Semantics" | Decided |
| AR-SPLIT-02 | Worked minutes are check-out minus check-in, minus `break_minutes` once, minus the length of the **union** of the scheduled gap and every recorded absence (a `breaks` `out` followed by its `in`) that overlaps the gap, all cut to the record's own check-in and check-out. Out 11:30 and back 13:45 on a day 08:00 to 18:00 is 600 - 150 (11:30 to 14:00) = 450. Back at 14:30 is 600 - 150 (12:00 to 14:30) = 450. Punched in and out only, 08:00 and 18:00, is 600 - 120 = 480. An absence that does not touch the gap (a tea break 10:00 to 10:15) is not in the union: it stays covered by `break_minutes`, as on a plain shift. A record that does not span the gap deducts none of it: the day as two records, 08:00 to 12:00 and 14:00 to 18:00, is 240 + 240, with no gap taken from either. Never below zero. | PLAN R1 | Decided |
| AR-SPLIT-03 | A check-in at or after `split_out_time` is rated against `split_in_time`: present up to `split_in_time` plus grace, late after, and late minutes count from `split_in_time` (AR-STATUS-01, AR-MIN-01). A check-in before `split_out_time` is rated against the shift's start as always. | PLAN R2 | Decided |
| AR-SPLIT-04 | Late return. For a record checked in before `split_out_time` whose `breaks` hold an `in` at or after `split_out_time` that closes an absence which began before `split_in_time` (an absence that begins at or after `split_in_time` is an ordinary break, not a return from the gap), the late-return minutes are the first such `in` minus `split_in_time`, when positive, counted from `split_in_time` with no grace taken off. A present record whose first such return is later than `split_in_time` plus grace becomes `late`; one back within grace stays `present` and, like any present record, has 0 late minutes (AR-MIN-01). Late minutes on a split shift are arrival lateness (AR-MIN-01, against the segment arrived in) plus late return. Back at 14:30 after an on-time morning (in at 08:00): late 30. Back at 14:08: present, late 0. In at 08:30, back at 14:20: 30 + 20 = 50. The rating is made wherever status is rated (a live return, a correction, a manual entry, a joined day), so it is kept when status is rated again. | PLAN "Late return" | Decided |
| AR-SPLIT-05 | Early minutes are the scheduled work left after the check-out: for each segment the part after the check-out, added. Out 11:00 is 60 + 240 = 300; out 12:00 or 13:00 is 240; out 17:00 is 60. Whether a record counts as an early departure is AR-STATUS-03 against the shift's end, unchanged. | PLAN R3 | Decided |
| AR-SPLIT-06 | A check-out from `split_out_time` minus the early-departure minutes up to `split_in_time` is answered with the plain "checked out" outcome, not "checked out early". The record's status is rated as AR-STATUS-03 says (a person who leaves at 12:00 and does not return left early, which the day then shows), and a return reclassifies it (AR-BREAK-03). | PLAN R4 | Decided |
| AR-SPLIT-07 | A live check-in reopens the day (AR-BREAK-01) when the absence is at most 180 minutes **plus the minutes of the absence that fall inside the gap**. On a shift 08:00 to 12:00 and 16:00 to 20:00, out 12:00 and back 16:00 is 240 minutes of absence, all inside the gap, limit 420: one record. On the standard shift, out 08:30 and back 13:30 is 300 minutes of absence, 90 of them inside the gap (12:00 to 13:30), limit 270: not rejoined, two records and a conflict (AR-BREAK-02). Every other condition of AR-BREAK-01 to AR-BREAK-05 holds. | PLAN R5 | Decided |
| AR-SPLIT-08 | On a day off nothing is late and nothing is early on a split shift either (AR-STATUS-08, AR-MIN-06). | PLAN "Day off" | Decided |
| AR-SPLIT-09 | Time worked inside the gap is stored and not paid: a person in at 08:00 and out at 18:00 with no midday punches is paid 480, whether they rested or worked. Overtime is the time after the shift's end (AR-OT-01), never time inside the gap. Paying work done in the gap goes through an overtime request. | PLAN Revision 3 | Implemented |
| AR-SPLIT-10 | Working through the gap is unpaid (AR-SPLIT-09). The engine pays no time between the segments, measured or not: in 08:00 and out 18:00 with no midday punches is 480. Time a manager wants paid there goes through an overtime request, which a person approves. Ruled 2026-11-30 under the owner's delegation: the gap is unpaid by the shift's definition, and the engine cannot tell rest from a forgotten pair of punches. | PLAN Revision 3; ruling 2026-11-30 | Decided |
| AR-SPLIT-11 | A person who works only the afternoon is rated against `split_in_time` (AR-SPLIT-03): in at 14:20 and out at 18:00 is late 20 and worked 220, and the missed morning shows as worked below scheduled, not as lateness. Ruled 2026-11-30 under the owner's delegation: rating against the shift's start would call a 14:20 arrival six hours late, and payroll already reads the missing hours from worked minutes, so counting them again as lateness would deduct them twice. | PLAN R2; ruling 2026-11-30 | Decided |
| AR-SPLIT-12 | A missing midday punch never makes the engine guess. Both midday punches missing is one record, 480. On a terminal that sends no direction, 08:00, 14:00, 18:00 makes the 14:00 close the morning and the 18:00, at the shift's end, open a second record and a conflict that "Join split days" resolves. A midday `in` missing on a directed source: the afternoon's check-out finds no open record and is refused ("no open check-in"), exactly as on a plain shift, and the day stays a 240-minute early leave until a correction is approved. Ruled 2026-11-30: kept as on a plain shift, because inventing a check-in would be a guess. | PLAN "Missing punch"; SplitShiftEngineTest | Decided |
| AR-SPLIT-13 | When a day is late only because of its return, the arrival's own minutes are not added: in at 08:05 (within grace) and back at 14:30 is late 30, not 35. Ruled 2026-11-30 under the owner's delegation: an arrival within grace is on time (AR-MIN-01 gives a present arrival 0 late minutes), and that does not change because the person was late later in the day. | ruling 2026-11-30 | Decided |

## Constants

From `api/app/Support/AttendanceRules.php`. A change to one of these is a change to the rules above.

| Constant | Value | Rules |
|---|---|---|
| `MAX_OPEN_HOURS` | 14 | AR-NIGHT-02, AR-NIGHT-04 |
| `CLOSE_HOURS_AFTER_SHIFT_END` | 6 | AR-NIGHT-02, AR-NIGHT-03 |
| `MERGE_WINDOW_MINUTES` | 5 | AR-DAY-03, AR-DAY-04, AR-DAY-06 |
| `MAX_BREAK_MINUTES` | 180 | AR-BREAK-01, AR-BREAK-02 |

## Waiting for a decision

These are the Undecided rows, in the order they matter to pay. Each needs the owner's ruling (the accountant's too, where money moves) before a test can call the engine right or wrong on it. Until then a test reports a field that depends on one as undecided, and only when the rule's readings would give different answers for that input: an undecided rule does not blank a field it cannot change. ETHR's proposed ruling for each item, with the reason and who signs, is in [ACCURACY-RULINGS-PROPOSED-2026-11-30.md](audit/ACCURACY-RULINGS-PROPOSED-2026-11-30.md). It is a set of proposals, not a ruling. The rulings of 2026-12-01, made through the development session after independent review, are in [ACCURACY-RULINGS-DECIDED-2026-12-01.md](audit/ACCURACY-RULINGS-DECIDED-2026-12-01.md).

1. **AR-OT-13**, holidays on a night shift's second day. It decides whether those hours are paid at 1.5 or 2.5.
2. **AR-ABS-08**, a record on a leave day: worked overtime at 1.5 from the shift's end, or the whole span.
3. **AR-STATUS-07** and **AR-CLOCK-06**, seconds at every window. Terminals report seconds, so these decide real days. Ruled 2026-12-01 (now Decided). Every punch is cut to the whole minute.
4. **AR-OT-14**, chains of overlapping records.
5. **AR-MIN-08**, the break on a second session.
6. **AR-NIGHT-05**, the exact 14 and 6 hour boundaries, and closing a day with no shift. Ruled 2026-12-01 (now Decided). Both boundaries are inclusive; AR-NIGHT-04 now refuses more than 14 hours.
7. **AR-DAY-08**, which punches a manual entry's 5 minutes are measured between. Ruled 2026-11-30: check-ins only (now Decided).
8. **AR-CLOCK-07**, seconds when a span is split into kinds of overtime: at most one minute a span. Ruled 2026-12-01 (now Decided). Each punch is cut first, so there is no remainder.
9. **AR-ABS-07**, half-day leave.
10. **AR-OT-10**, the legal limits. Ruled 2026-12-01 (now Decided). Art. 67(2) of Proclamation 1156/2019, read from the English text: 240 minutes a day and 720 a week, covering normal and night overtime; they flag a run and refuse nothing.
11. **AR-MIN-09**, what a day's worked minutes are when two of its records overlap. The owner decides, and the accountant too if the timesheet's hours are ever used for pay. It reaches the timesheet's hours only (grid, workbook, PDF); no pay figure was found to read it.
12. **AR-MIN-10**, a past day after its shift, working week or holidays change. Late and early minutes are worked out again while the status is not: an edited or deleted shift can bring a late day to 0 minutes, so no deduction can be filed for it, or raise it from 16 to 46. An approved deduction keeps its minutes.
13. **AR-AUTO-04**, an automatic check-out followed by more punches: whether the day is closed at the later punch or a second record is made. Ruled 2026-12-01 (now Decided). The day is closed at the punch, inside 6 hours after the shift's end, inclusive.
14. **AR-DAY-14**, which of two open records a check-out closes.
15. **AR-DAY-12**, whether "within 5 minutes" includes exactly 5. Ruled 2026-12-01 (now Decided). It does, everywhere.
16. **AR-DAY-13**, how long an idempotency key holds.
17. **AR-BREAK-06**, a terminal's break buttons.
18. **AR-DAY-11**, what a punch is told. No pay figure reads it.
19. **AR-SHIFT-10**, a shift whose start and end are the same time: 24 hours, or refused everywhere.

Items 12 to 18 were added on 2026-12-01 from the triage of the first mutation run ([MUTATION-ENGINE-TRIAGE-2026-11-30](audit/MUTATION-ENGINE-TRIAGE-2026-11-30.md)), where they were found as gaps while writing cases.

AR-SHIFT-10 was added as item 19 on 2026-12-02, from the triage of the shifts group ([MUTATION-SHIFTS-TRIAGE-2026-12-02](audit/MUTATION-SHIFTS-TRIAGE-2026-12-02.md)).

AR-ABS-10 was added here as item 19 on 2026-12-01, from the triage of the days group ([MUTATION-DAYS-TRIAGE-2026-12-01](audit/MUTATION-DAYS-TRIAGE-2026-12-01.md)). It was ruled the same day and is Decided (BASELINE 25cs), so it is no longer listed.

Two rows were Undecided in the first edition and are not: AR-MIN-07 (early arrival) and AR-OT-09 (no overtime floor) follow from rules already Decided, which an independent review found on 2026-11-28 (BASELINE 25bq).

## Where other documents say something else

Found on 2026-11-28 while this register was written. The register is right in each case; the other text is corrected or marked.

| Document | What it says | The rule |
|---|---|---|
| `PRD.md` FR-08.3, `PRODUCT_VISION.md`, `phases/PHASE_04.md` | Overtime at 1.25, 1.5, 2.0, 2.5 | AR-OT-04 |
| `LOCALIZATION.md` | Holiday 2.0, holiday night 2.5 | AR-OT-04 |
| 05 TEAM-005 | Team overtime is worked minutes less 480 a day | AR-OT-01. The team screen's figure is an estimate and is not what payroll pays. |
| 05 COR-006 | A correction's cost is estimated at salary divided by 176 hours | AR-OT-05. 176 is right only when the month has 22 working days. |
| Employee timeline and dashboard | Show check-out minus check-in | AR-MIN-04. They do not subtract the break; the timesheet and payroll do. |
| ATTENDANCE-PIPELINE "Rules checked per punch" | A geofence refusal applies to the mobile source only | 05 ground rules: web and QR are refused too. Not a rule about time, so it has no id here. |

## What this register does not cover

Refusals and flags that decide whether a punch is accepted but not how a day is counted: methods switched off, geofence, registered phones, selfies, liveness, the risk score and presence checks. They are specified in 05 sections 1 to 7 and 15 to 16.
