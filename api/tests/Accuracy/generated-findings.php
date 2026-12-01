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
    '20261138/month/outcome (per punch)#44' => 'Found 2026-12-01 with the minute cut (AR-CLOCK-06). A same-method double tap under a minute apart (in 21:58:32 and 21:59:22, same method) now straddles a minute boundary: cut, the gap is 1 minute, no longer the same-minute repeat of AR-DAY-03. The engine keeps one record and tells the person "already checked in" but answers with wasDuplicate false (outcome ok); the oracle reads AR-DAY-02 and says duplicate. What a punch is told is AR-DAY-11, Undecided; open question for the owner, see the BASELINE section for the cut.',
    '20261146/month/outcome (per punch)#52' => 'Found 2026-12-01 with the minute cut (AR-CLOCK-06). A same-method double tap under a minute apart (in 21:46:52 and 21:47:25, same method) now straddles a minute boundary: cut, the gap is 1 minute, no longer the same-minute repeat of AR-DAY-03. The engine keeps one record and tells the person "already checked in" but answers with wasDuplicate false (outcome ok); the oracle reads AR-DAY-02 and says duplicate. What a punch is told is AR-DAY-11, Undecided; open question for the owner, see the BASELINE section for the cut.',
    '20261175/month/outcome (per punch)#24' => 'Found 2026-12-01 with the minute cut (AR-CLOCK-06). A same-method double tap under a minute apart (in 08:44:48 and 08:45:41, same method) now straddles a minute boundary: cut, the gap is 1 minute, no longer the same-minute repeat of AR-DAY-03. The engine keeps one record and tells the person "already checked in" but answers with wasDuplicate false (outcome ok); the oracle reads AR-DAY-02 and says duplicate. What a punch is told is AR-DAY-11, Undecided; open question for the owner, see the BASELINE section for the cut.',
    '20261188/month/outcome (per punch)#10' => 'Found 2026-12-01 with the minute cut (AR-CLOCK-06). A same-method double tap under a minute apart (in 07:55:39 and 07:56:14, same method) now straddles a minute boundary: cut, the gap is 1 minute, no longer the same-minute repeat of AR-DAY-03. The engine keeps one record and tells the person "already checked in" but answers with wasDuplicate false (outcome ok); the oracle reads AR-DAY-02 and says duplicate. What a punch is told is AR-DAY-11, Undecided; open question for the owner, see the BASELINE section for the cut.',
    '20261192/month/outcome (per punch)#35' => 'Found 2026-12-01 with the minute cut (AR-CLOCK-06). A same-method double tap under a minute apart (in 07:54:16 and 07:55:04, same method) now straddles a minute boundary: cut, the gap is 1 minute, no longer the same-minute repeat of AR-DAY-03. The engine keeps one record and tells the person "already checked in" but answers with wasDuplicate false (outcome ok); the oracle reads AR-DAY-02 and says duplicate. What a punch is told is AR-DAY-11, Undecided; open question for the owner, see the BASELINE section for the cut.',
];
