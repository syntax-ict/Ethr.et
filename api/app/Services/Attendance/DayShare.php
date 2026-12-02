<?php

declare(strict_types=1);

namespace App\Services\Attendance;

/**
 * What one record shows of its day from the work date read as a day (R8): its
 * share of the day's worked minutes, its own overtime when it carries
 * overlapping records or 0 when another does (null: the record's own reading),
 * and the public id of the record that carries them, when it is another.
 */
final readonly class DayShare
{
    public function __construct(
        public int $worked,
        public ?int $overtime,
        public ?string $countedOn,
    ) {}
}
