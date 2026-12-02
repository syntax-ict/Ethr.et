<?php

declare(strict_types=1);

namespace App\Http\Requests\Leave\Concerns;

use App\Models\LeaveType;
use App\Services\CurrentTenant;
use App\Services\Leave\SeniorityFloor;
use App\Services\Onboarding\LeaveTypeCatalog;
use App\Services\Payroll\StatutoryRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/**
 * Three checks a rule array cannot express, shared by the store and update
 * requests. A `withValidator()` hook rather than rules, so `rules()` — which
 * Scramble publishes as the API contract — stays the shape it was.
 *
 *  - **Code uniqueness.** `(tenant_id, code)` is a unique index that also
 *    covers soft-deleted rows, so a duplicate code used to reach the database
 *    and come back as a 500. Now it is a 422 on `code`.
 *  - **Zero days only when unpaid.** Unpaid leave has no entitlement to count
 *    down — the provisioned `unpaid` type is 0 days — so `default_days` may be
 *    0, but a *paid* type with no days is a type no one can take.
 *  - **Not below the law.** A type whose code the law sets days for
 *    (LeaveTypeCatalog::STATUTORY_DAYS: annual, maternity, paternity) may
 *    grant more than the statutory parameter in force, never fewer.
 *  - **Not below the law with service** (LVR-ENT-06). An `annual` type's own
 *    formula, with its reading, is run for 1 to 45 completed years
 *    (SeniorityFloor) and is never below Art. 77(1). Only a create, or an update
 *    that changes the days or the step, is checked; the engine
 *    pays what the type says.
 *
 * @mixin FormRequest
 */
trait ValidatesLeaveTypeIntegrity
{
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            // `apiResource('leave-types')` names the parameter `leave_type`.
            $current = $this->route('leave_type');
            $current = $current instanceof LeaveType ? $current : null;

            $code = $this->input('code');
            if (is_string($code) && $code !== '') {
                $taken = LeaveType::withTrashed()
                    ->where('code', $code)
                    ->when($current !== null, fn ($query) => $query->whereKeyNot($current->getKey()))
                    ->exists();

                if ($taken) {
                    $validator->errors()->add('code', __('validation.unique', ['attribute' => 'code']));
                }
            }

            $days = $this->input('default_days', $current?->default_days);
            $paid = $this->has('is_paid') ? $this->boolean('is_paid') : ($current === null ? true : (bool) $current->is_paid);

            if (is_numeric($days) && (float) $days < 0.5 && $paid) {
                $validator->errors()->add('default_days', __('validation.leave_paid_needs_days'));
            }

            $effectiveCode = is_string($code) && $code !== '' ? $code : $current?->code;
            $parameter = is_string($effectiveCode) ? (LeaveTypeCatalog::STATUTORY_DAYS[strtolower($effectiveCode)] ?? null) : null;
            $tenant = app(CurrentTenant::class)->get();

            if ($parameter !== null && $tenant !== null && is_numeric($days)) {
                $floor = app(StatutoryRules::class)->for($tenant, Carbon::today())->describe($parameter);

                if ($floor !== null && is_numeric($floor['value']) && (float) $days < (float) $floor['value']) {
                    $validator->errors()->add('default_days', __('validation.leave_below_statutory_floor', [
                        'days' => $floor['value'],
                        'reference' => $floor['legal_reference'] ?? '',
                    ]));
                }
            }

            // Only a create, or an update that changes the days or the step, is held to the law with
            // service (LVR-ENT-06): many annual types have no step at all, and a rename or a switch
            // must not be refused for a gap that was already there. The gap is shown on the type
            // instead (`below_statutory_floor_from_year`).
            $law = SeniorityFloor::lawFor($tenant);
            $changes = $current === null || (is_string($code) && $code !== '' && strtolower($code) !== strtolower((string) $current->code));
            foreach (['default_days', 'seniority_every_years', 'seniority_extra_days', 'seniority_first_step_after_years'] as $field) {
                if ($current !== null && $this->has($field)) {
                    $sent = $this->input($field);
                    $held = $current->{$field};
                    $changes = $changes || ($sent === null || $held === null ? $sent !== $held : (float) $sent !== (float) $held);
                }
            }

            if ($changes && $law !== null && is_string($effectiveCode) && strtolower($effectiveCode) === 'annual' && is_numeric($days)) {
                $every = $this->has('seniority_every_years') ? $this->input('seniority_every_years') : $current?->seniority_every_years;
                $extra = $this->has('seniority_extra_days') ? $this->input('seniority_extra_days') : $current?->seniority_extra_days;
                $reading = $this->has('seniority_first_step_after_years') ? $this->input('seniority_first_step_after_years') : $current?->seniority_first_step_after_years;

                $short = SeniorityFloor::firstShortfall(
                    (float) $days,
                    is_numeric($every) ? (int) $every : null,
                    is_numeric($extra) ? (float) $extra : null,
                    is_numeric($reading) ? (int) $reading : 0,
                    $law[0],
                    $law[1],
                    $law[2],
                );

                if ($short !== null) {
                    $validator->errors()->add('seniority_extra_days', __('validation.leave_seniority_below_statutory_floor', [
                        'year' => $short['year'],
                        'days' => rtrim(rtrim(number_format($short['days'], 1, '.', ''), '0'), '.'),
                        'law' => rtrim(rtrim(number_format($short['law'], 1, '.', ''), '0'), '.'),
                        'short' => rtrim(rtrim(number_format($short['short'], 1, '.', ''), '0'), '.'),
                    ]));
                }
            }
        });
    }
}
