<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AttendanceRecord;
use App\Services\Attendance\RecordDayShares;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * From the work date `attendance.day_reading` says is read as a day, a record's
 * `worked_minutes` is its share of the day, its `overtime_minutes` is its own
 * when it carries overlapping records and 0 when another does, and
 * `overtime_counted_on` is that other record's public id (null otherwise).
 * Before it, each is the record's own, as ever.
 *
 * @mixin AttendanceRecord
 */
class AttendanceRecordResource extends JsonResource
{
    private function workedFigure(): int
    {
        $share = app(RecordDayShares::class)->of($this->resource);

        return $share !== null ? $share->worked : $this->workedMinutes();
    }

    private function overtimeFigure(): int
    {
        $share = app(RecordDayShares::class)->of($this->resource);

        return $share !== null && $share->overtime !== null ? $share->overtime : $this->overtimeMinutes();
    }

    public function toArray(Request $request): array
    {
        $share = app(RecordDayShares::class)->of($this->resource);

        return [
            'public_id' => $this->public_id,
            'employee' => new EmployeeResource($this->whenLoaded('employee')),
            'employee_public_id' => $this->employee?->public_id,
            'shift' => new ShiftResource($this->whenLoaded('shift')),
            'date' => $this->date?->format('Y-m-d'),
            'check_in' => $this->check_in?->toIso8601String(),
            'check_out' => $this->check_out?->toIso8601String(),
            'spans' => $this->resource->presenceSpans(),
            'segments' => $this->resource->segmentTimes(),
            'source' => $this->source?->value,
            'source_label' => $this->source?->label(),
            'confidence_score' => $this->confidence_score,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'geofence_verified' => $this->geofence_verified,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'worked_minutes' => $this->workedFigure(),
            'overtime_minutes' => $this->overtimeFigure(),
            'overtime_counted_on' => $share?->countedOn,
            'conflict' => isset($this->metadata['conflict_action']) ? [
                'action' => $this->metadata['conflict_action'],
                'with_record_public_id' => $this->metadata['conflict_with'] ?? $this->metadata['resolved_with'] ?? null,
            ] : null,
            'punches' => array_values($this->metadata['punches'] ?? []),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
