<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AttendanceSource;
use App\Services\Attendance\AbsenceWindow;
use App\Traits\BelongsToTenant;
use App\Traits\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $attendance_start_date
 */
class AttendanceSetting extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $fillable = [
        'public_id',
        'tenant_id',
        'enabled_methods',
        'geofence_required',
        'mobile_photo_required',
        'kiosk_pin_required',
        'qr_expiry_minutes',
        'qr_auto_refresh',
        'qr_single_use_limit',
        'mobile_accuracy_threshold_meters',
        'offline_sync_enabled',
        'kiosk_auto_reset_seconds',
        'kiosk_sound',
        'grace_period_minutes',
        'ot_daily_cap_minutes',
        'overtime_requires_approval',
        'lateness_deduction_enabled',
        'lateness_deduction_basis',
        'reconciliation_mode',
        'attendance_start_date',
        'confidence_threshold',
        'reminders_enabled',
        'reminder_lead_minutes',
        'auto_checkout_enabled',
        'auto_checkout_after_minutes',
        'geofence_auto_checkin_enabled',
        'photo_retention_days',
        'risk_review_threshold',
        'presence_checks_per_shift',
        'adaptive_selfie',
        'liveness_check',
        'device_binding',
        'attendance_rp_id',
        'office_networks',
    ];

    protected function casts(): array
    {
        return [
            'enabled_methods' => 'array',
            'geofence_required' => 'boolean',
            'mobile_photo_required' => 'boolean',
            'kiosk_pin_required' => 'boolean',
            'qr_expiry_minutes' => 'integer',
            'qr_auto_refresh' => 'boolean',
            'qr_single_use_limit' => 'integer',
            'mobile_accuracy_threshold_meters' => 'integer',
            'offline_sync_enabled' => 'boolean',
            'kiosk_auto_reset_seconds' => 'integer',
            'grace_period_minutes' => 'integer',
            'ot_daily_cap_minutes' => 'integer',
            'overtime_requires_approval' => 'boolean',
            'lateness_deduction_enabled' => 'boolean',
            'attendance_start_date' => 'date',
            'confidence_threshold' => 'integer',
            'reminders_enabled' => 'boolean',
            'reminder_lead_minutes' => 'integer',
            'auto_checkout_enabled' => 'boolean',
            'auto_checkout_after_minutes' => 'integer',
            'geofence_auto_checkin_enabled' => 'boolean',
            'photo_retention_days' => 'integer',
            'risk_review_threshold' => 'integer',
            'presence_checks_per_shift' => 'integer',
            'adaptive_selfie' => 'boolean',
            'liveness_check' => 'boolean',
            'office_networks' => 'array',
        ];
    }

    public static function defaults(): array
    {
        return [
            'enabled_methods' => ['biometric', 'mobile', 'qr', 'kiosk', 'web', 'manual', 'csv'],
            'geofence_required' => false,
            'mobile_photo_required' => false,
            'kiosk_pin_required' => false,
            'qr_expiry_minutes' => 30,
            'qr_auto_refresh' => true,
            'qr_single_use_limit' => 0,
            'mobile_accuracy_threshold_meters' => 100,
            'offline_sync_enabled' => true,
            'kiosk_auto_reset_seconds' => 4,
            'kiosk_sound' => 'tones',
            'grace_period_minutes' => 15,
            'ot_daily_cap_minutes' => 120,
            'overtime_requires_approval' => false,
            'lateness_deduction_enabled' => false,
            'lateness_deduction_basis' => null,
            'reconciliation_mode' => 'off',
            'attendance_start_date' => null,
            'confidence_threshold' => 70,
            'reminders_enabled' => true,
            'reminder_lead_minutes' => 10,
            'auto_checkout_enabled' => false,
            'auto_checkout_after_minutes' => 120,
            'geofence_auto_checkin_enabled' => false,
            'photo_retention_days' => 7,
            'risk_review_threshold' => 40,
            'presence_checks_per_shift' => 0,
            'adaptive_selfie' => false,
            'liveness_check' => false,
            'device_binding' => 'off',
            'attendance_rp_id' => null,
            'office_networks' => null,
        ];
    }

    /**
     * AR-ABS-11: the day absences begin for this organisation. HR's date when
     * set, else the date of its first record that is not voided and holds a
     * punch; null while there is neither.
     */
    public function effectiveStartDate(): ?string
    {
        return app(AbsenceWindow::class)->startDate($this->tenant_id);
    }

    public function isMethodEnabled(string $method): bool
    {
        // A punch a phone captured offline is a mobile punch that arrived late,
        // not a method an organisation picks: it is allowed when mobile is and
        // offline sync is switched on. It used to be looked up in
        // `enabled_methods`, where it never is — the defaults omit it and the
        // settings request refuses it — so every offline punch was rejected at
        // sync, `offline_sync_enabled: true` or not (attendance QA A2).
        if ($method === AttendanceSource::OFFLINE_MOBILE->value) {
            return $this->offline_sync_enabled
                && $this->isMethodEnabled(AttendanceSource::MOBILE->value);
        }

        return in_array($method, $this->enabled_methods ?? [], true);
    }
}
