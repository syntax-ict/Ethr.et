<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How a person can answer a notice without a comment. Three, and none that
 * says "seen" or "noted": that is what acknowledgement is for.
 */
enum AnnouncementReaction: string
{
    case THANKS = 'thanks';

    case HELPFUL = 'helpful';

    case CONGRATULATIONS = 'congratulations';
}
