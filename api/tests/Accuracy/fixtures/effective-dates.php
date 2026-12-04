<?php

declare(strict_types=1);

/*
 * The dates a rule takes effect, as data, so the independent oracle holds its own copy and does not read
 * the engine's. The oracle cannot read this file itself (it may not require anything); the tests that
 * call CaseAdapter::run() load it and pass it in, as they pass fixtures/shifts.php.
 *
 * `attendance.day_reading` is the work date from which a day's minutes are read as one day (AR-MIN-19):
 * a work date before it is read record by record (AR-MIN-18). The engine's own date is a locked platform
 * row; a test of the engine side must show the two are the same.
 */

return [
    'attendance.day_reading' => '2027-01-01',
];
