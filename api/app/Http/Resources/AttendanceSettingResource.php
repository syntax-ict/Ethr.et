<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AttendanceSetting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AttendanceSetting */
class AttendanceSettingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'enabled_methods' => $this->enabled_methods,
            'geofence_required' => $this->geofence_required,
            'mobile_photo_required' => $this->mobile_photo_required,
            'kiosk_pin_required' => $this->kiosk_pin_required,
            'qr_expiry_minutes' => $this->qr_expiry_minutes,
            'qr_auto_refresh' => $this->qr_auto_refresh,
            'qr_single_use_limit' => $this->qr_single_use_limit,
            'mobile_accuracy_threshold_meters' => $this->mobile_accuracy_threshold_meters,
            'offline_sync_enabled' => $this->offline_sync_enabled,
            'kiosk_auto_reset_seconds' => $this->kiosk_auto_reset_seconds,
            'kiosk_sound' => match ($this->kiosk_sound) {
                'off' => 'off',
                'voice' => 'voice',
                default => 'tones',
            },
            'ot_daily_cap_minutes' => $this->ot_daily_cap_minutes,
            'overtime_requires_approval' => (bool) $this->overtime_requires_approval,
            'lateness_deduction_enabled' => (bool) $this->lateness_deduction_enabled,
            'lateness_deduction_basis' => $this->lateness_deduction_basis,
            'reconciliation_mode' => match ($this->reconciliation_mode) {
                'advisory' => 'advisory',
                'required' => 'required',
                default => 'off',
            },
            'attendance_start_date' => $this->attendance_start_date?->format('Y-m-d'),
            'attendance_start_date_effective' => $this->effectiveStartDate(),
            'confidence_threshold' => $this->confidence_threshold,
            'reminders_enabled' => $this->reminders_enabled,
            'reminder_lead_minutes' => $this->reminder_lead_minutes,
            'auto_checkout_enabled' => $this->auto_checkout_enabled,
            'auto_checkout_after_minutes' => $this->auto_checkout_after_minutes,
            'geofence_auto_checkin_enabled' => $this->geofence_auto_checkin_enabled,
            'photo_retention_days' => $this->photo_retention_days,
            'risk_review_threshold' => $this->risk_review_threshold,
            'presence_checks_per_shift' => $this->presence_checks_per_shift,
            'adaptive_selfie' => $this->adaptive_selfie,
            'liveness_check' => $this->liveness_check,
            'device_binding' => match ($this->device_binding) {
                'flag' => 'flag',
                'enforce' => 'enforce',
                default => 'off',
            },
            'office_networks' => array_map(static fn (string $network): string => $network, (array) ($this->office_networks ?? [])),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
