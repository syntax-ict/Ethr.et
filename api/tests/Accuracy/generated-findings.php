<?php

declare(strict_types=1);

/*
 * Disagreements between the engine and the independent oracle that a person
 * has looked at and recorded, so the generated run stays green while they are
 * triaged. Entries are added by a person after triage, never by the run.
 *
 * An exact entry: '<seed>/<date>/<field>' => one line. A per-record field
 * carries '#<n>', its record's number on the day (an outcome, its punch's
 * number); a month-level field uses 'month' for the date. A listed one that no
 * longer disagrees fails until it is removed.
 *
 * A pattern entry: 'pattern:<name>' => ['finding' => where it is recorded,
 * 'fields' => field names, 'classes' => the day's expected-day classes,
 * 'engine_nonzero' => true]. A disagreement whose field and day class are
 * listed, whose oracle value is 0 and whose engine value is not, is a known
 * finding: it does not fail the run and the report lists it apart from the
 * unexplained ones. A pattern that matches nothing in a run of 20 months or
 * more fails until it is removed.
 */

return [
    // Found 2026-11-30 by the manual_far behaviour (AR-DAY-08): an entry whose check-out is within 5 minutes of
    // a live check-in is, by check-ins only, a second record that overlaps the live one. The engine's worked_day for
    // the two overlapping records is outside every reading of AR-MIN-08 the oracle gives (2 days in 70 months).
    // Not triaged to a cause: which side is right is open (BASELINE 25cc).
    '20261147/2026-04-07/worked_day' => 'overlapping records from an entry near a live check-in: engine 481, oracle readings 482 or 542',
    '20261161/2026-05-19/worked_day' => 'overlapping records from an entry near a live check-in: engine 492, oracle readings 495 or 555',
];
