<?php

declare(strict_types=1);

namespace App\Support;

/**
 * A holiday's name in the language of the text it goes into: `name_am` for an
 * Amharic reader when the row has one, else `name`. There is no Afaan Oromoo
 * name on a holiday, so that reader gets `name`.
 */
final class HolidayLabel
{
    /**
     * @param  array{name: string, name_am?: string|null}  $holiday
     */
    public static function of(array $holiday): string
    {
        $am = $holiday['name_am'] ?? null;

        return app()->getLocale() === 'am' && is_string($am) && $am !== '' ? $am : $holiday['name'];
    }
}
