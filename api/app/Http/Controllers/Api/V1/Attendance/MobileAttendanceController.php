<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Attendance;

use App\Enums\AttendanceSource;
use App\Exceptions\AttendanceRefused;
use App\Http\Controllers\Api\V1\Profile\ProfilePreferencesController;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\MobileCheckInRequest;
use App\Http\Requests\Attendance\MobileCheckOutRequest;
use App\Http\Resources\AttendancePunchResource;
use App\Models\Employee;
use App\Services\Attendance\AttendanceEngine;
use App\Services\Attendance\AttendanceInput;
use App\Services\Attendance\AttendancePlaces;
use App\Services\Attendance\AttendancePolicy;
use App\Services\Attendance\Device\AttendanceDeviceGate;
use App\Services\FileStorageService;
use App\Support\PunchSignals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MobileAttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceEngine $engine,
        private readonly FileStorageService $storage,
        private readonly AttendanceDeviceGate $devices,
    ) {}

    public function checkIn(MobileCheckInRequest $request): JsonResponse
    {
        Gate::authorize('attendance.checkIn');

        $user = $request->user();
        $employee = $user->employee;

        if (! $employee) {
            return response()->json([
                'type' => 'https://ethr.et/errors/not-found',
                'title' => 'Not Found',
                'status' => 404,
                'detail' => __('attendance.no_employee_linked'),
            ], 404)->header('Content-Type', 'application/problem+json');
        }

        // An automatic check-in (the phone opened at work in the check-in
        // window) is the employee's own punch, made without a tap. It is
        // accepted only where the organisation allows it, the employee opted
        // in, and the position is inside their branch's area - checked here,
        // not trusted from the phone.
        $auto = $request->boolean('auto');
        if ($auto) {
            $refusal = $this->autoCheckInRefusal($request, $employee);
            if ($refusal !== null) {
                return response()->json([
                    'type' => 'https://ethr.et/errors/validation',
                    'title' => 'Validation Failed',
                    'status' => 422,
                    'detail' => $refusal,
                ], 422)->header('Content-Type', 'application/problem+json');
            }
        }

        try {
            $result = $this->engine->record(new AttendanceInput(
                employeeId: $employee->id,
                tenantId: $employee->tenant_id,
                source: AttendanceSource::MOBILE,
                type: 'check_in',
                idempotencyKey: $request->validated('idempotency_key'),
                latitude: $request->validated('latitude'),
                longitude: $request->validated('longitude'),
                photoPath: $this->storeSelfie($request),
                ipAddress: $request->ip(),
                metadata: array_filter([
                    'auto_punch' => $auto ?: null,
                    'accuracy' => $request->validated('accuracy'),
                    ...PunchSignals::from($request->validated(), $request->userAgent()),
                    'liveness' => $request->validated('liveness'),
                ], fn ($v) => $v !== null),
                device: $this->devices->verdict($employee, $request, $request->validated('device_proof'), AttendanceSource::MOBILE),
            ));
        } catch (AttendanceRefused $e) {
            // Rendered by bootstrap/app.php, so a device refusal keeps its own type.
            throw $e;
        } catch (\RuntimeException $e) {
            // Not a refusal, so its text was never written for the person
            // punching (A-Z review D-10). Reported, and answered with a
            // sentence.
            report($e);

            return response()->json([
                'type' => 'https://ethr.et/errors/validation',
                'title' => 'Validation Failed',
                'status' => 422,
                'detail' => __('attendance.punch_failed'),
            ], 422)->header('Content-Type', 'application/problem+json');
        }

        $result->record->load('employee', 'shift');

        $punch = new AttendancePunchResource($result->record, $result->wasDuplicate, outcome: $result->outcome);

        if ($result->wasDuplicate) {
            return $punch->response()->setStatusCode(200);
        }

        return $punch->response()->setStatusCode(201);
    }

    public function checkOut(MobileCheckOutRequest $request): JsonResponse
    {
        Gate::authorize('attendance.checkIn');

        $user = $request->user();
        $employee = $user->employee;

        if (! $employee) {
            return response()->json([
                'type' => 'https://ethr.et/errors/not-found',
                'title' => 'Not Found',
                'status' => 404,
                'detail' => __('attendance.no_employee_linked'),
            ], 404)->header('Content-Type', 'application/problem+json');
        }

        $result = $this->engine->record(new AttendanceInput(
            employeeId: $employee->id,
            tenantId: $employee->tenant_id,
            source: AttendanceSource::MOBILE,
            type: 'check_out',
            idempotencyKey: $request->validated('idempotency_key'),
            latitude: $request->validated('latitude'),
            longitude: $request->validated('longitude'),
            photoPath: $this->storeSelfie($request),
            ipAddress: $request->ip(),
            metadata: array_filter([
                'accuracy' => $request->validated('accuracy'),
                ...PunchSignals::from($request->validated(), $request->userAgent()),
                'liveness' => $request->validated('liveness'),
            ], fn ($v) => $v !== null),
            device: $this->devices->verdict($employee, $request, $request->validated('device_proof'), AttendanceSource::MOBILE),
        ));

        $result->record->load('employee', 'shift');

        return (new AttendancePunchResource($result->record, $result->wasDuplicate, punch: $result->punch, outcome: $result->outcome))
            ->response()
            ->setStatusCode(200);
    }

    /**
     * Persist the inline selfie (already validated as a data URL) and return the
     * stored object key, which is what the attendance record holds.
     */
    private function storeSelfie(Request $request): ?string
    {
        $photo = $request->input('photo');

        if (! is_string($photo) || $photo === '') {
            return null;
        }

        return $this->storage->uploadDataUrlImage($photo, 'selfies')['path'];
    }

    private function autoCheckInRefusal(MobileCheckInRequest $request, Employee $employee): ?string
    {
        $settings = app(AttendancePolicy::class)->for($employee);
        $optedIn = ProfilePreferencesController::present($request->user())['auto_check_in'];

        if ($settings->geofence_auto_checkin_enabled !== true || ! $optedIn) {
            return __('attendance.auto_check_in_not_allowed');
        }

        // Only a confirmed inside the branch or one of the person's sites: a
        // place with no circle cannot vouch for where the phone is, so it
        // never punches anyone in by itself.
        $places = app(AttendancePlaces::class);
        $accuracy = $request->input('accuracy');
        $inside = $places->check(
            $places->for($employee),
            (float) $request->validated('latitude'),
            (float) $request->validated('longitude'),
            is_numeric($accuracy) ? (float) $accuracy : null,
        )['inside'];
        if ($inside !== true) {
            return __('attendance.auto_check_in_outside');
        }

        return null;
    }
}
