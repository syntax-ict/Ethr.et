<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\LeaveType;

/**
 * What `LeaveBalanceService::planCarryRaise()` decided before a transaction and
 * `raiseCarry()` carries out inside it: the old year's balance, the next year's
 * (which exists by now) and the type whose cap applies.
 */
final readonly class CarryRaise
{
    public function __construct(
        public int $tenantId,
        public int $oldBalanceId,
        public int $newBalanceId,
        public LeaveType $type,
    ) {}
}
