<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LeaveStatus;
use App\Traits\BelongsToTenant;
use App\Traits\HasApprovalInstance;
use App\Traits\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property LeaveStatus $status
 * @property-read Employee|null $employee
 * @property Carbon|null $start_date
 * @property Carbon|null $end_date
 * @property Carbon|null $days_counted_at
 * @property string|null $statutory_tag
 */
class LeaveRequest extends Model
{
    use BelongsToTenant, HasApprovalInstance, HasFactory, HasPublicId, SoftDeletes;

    protected $fillable = [
        'public_id',
        'tenant_id',
        'employee_id',
        'leave_type_id',
        'start_date',
        'end_date',
        'days',
        'days_counted_at',
        'reason',
        'attachment_path',
        'status',
        'current_approver_id',
        'approved_by',
        'rejected_by',
        'rejected_reason',
        'statutory_tag',
    ];

    protected $hidden = [
        'id',
        'tenant_id',
        'employee_id',
        'leave_type_id',
        'current_approver_id',
        'rejected_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'days' => 'decimal:1',
            'days_counted_at' => 'datetime',
            'status' => LeaveStatus::class,
            'approved_by' => 'array',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<LeaveType, $this> */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function currentApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'current_approver_id');
    }

    public function rejectedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }
}
