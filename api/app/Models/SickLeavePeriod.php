<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One twelve-month Art. 85 sick period of one person, with the length of a
 * month it was opened under (LVR-SICK-07). The month is written once, when the
 * period is first approved or processed, and never moves after that.
 *
 * `rule` is the `leave.sick.month_rule` the first day fell under:
 * `payroll_days` (the month is the organisation's working days per month) or
 * `weekly_days` (the month follows the person's own schedule, never below that
 * floor). `scheduled_days_28` is the S it was worked from, null under
 * `payroll_days`.
 */
class SickLeavePeriod extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'employee_id',
        'first_day',
        'calendar_days',
        'month_days',
        'scheduled_days_28',
        'floor',
        'rule',
    ];

    protected $hidden = [
        'id',
        'tenant_id',
    ];

    protected function casts(): array
    {
        return [
            'first_day' => 'string',
            'calendar_days' => 'boolean',
            'month_days' => 'integer',
            'scheduled_days_28' => 'integer',
            'floor' => 'integer',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
