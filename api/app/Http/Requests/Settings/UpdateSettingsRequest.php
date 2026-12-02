<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Http\Requests\Onboarding\ApplyConfigurationRequest;
use App\Http\Requests\Payroll\Concerns\ValidatesPensionScheme;
use App\Rules\PasswordPolicy;
use App\Rules\ReferenceCode;
use App\Services\Auth\ActivationCodeService;
use App\Services\CurrentTenant;
use App\Services\EmployeeNumbering;
use App\Services\Leave\LeaveYear;
use App\Support\CalendarPreference;
use App\Support\ClockPreference;
use App\Support\DeviceSilenceRules;
use App\Support\PayChangeThresholds;
use App\Support\TenantSecurityPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateSettingsRequest extends FormRequest
{
    use ValidatesPensionScheme;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * How salaries leave the organisation: by bank transfer (the bank file
     * BankExportService produces) or in cash. Mobile money waits for an
     * export to exist.
     */
    public const PAYOUT_METHODS = ['bank', 'cash'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $timeout = 'between:'.TenantSecurityPolicy::TIMEOUT_MIN_MINUTES.','.TenantSecurityPolicy::TIMEOUT_MAX_MINUTES;

        return [
            'settings' => ['required', 'array', 'min:1'],
            // Ethiopian month 1-13 (Meskerem = 1 ... Pagume = 13). Fiscal years
            // in practice start at Meskerem 1 (private) or Hamle 1 = month 11
            // (government), but any Ethiopian month is accepted.
            'settings.fiscal_year_start_month' => ['sometimes', 'integer', 'between:1,13'],
            'settings.pagumen_proration_strategy' => ['sometimes', 'string', 'in:full_month,daily_rate'],
            'settings.working_days_per_month' => ['sometimes', 'integer', 'between:20,31'],
            'settings.retirement_age' => ['sometimes', 'integer', 'between:45,75'],
            'settings.run_day' => ['sometimes', 'integer', 'between:1,28'],
            'settings.employer_tin' => ['sometimes', 'nullable', 'string', 'regex:/^\d{10}$/'],
            'settings.tax_center' => ['sometimes', 'nullable', 'string', 'max:120'],
            'settings.pension_scheme' => ['sometimes', 'string', 'max:30'],
            'settings.working_days' => ['sometimes', 'array', 'min:1'],
            'settings.working_days.*' => ['integer', 'distinct', 'between:1,7'],
            'settings.leave_year' => ['sometimes', 'string', Rule::in(LeaveYear::CHOICES)],
            'settings.mfa_policy' => ['sometimes', 'string', Rule::in(TenantSecurityPolicy::MFA_POLICIES)],
            'settings.session_timeout_minutes' => ['sometimes', 'integer', $timeout],
            'settings.password_policy' => ['sometimes', 'array:'.implode(',', PasswordPolicy::WRITABLE)],
            'settings.password_policy.min_length' => ['required_with:settings.password_policy', 'integer', 'between:'.PasswordPolicy::MIN_LENGTH_FLOOR.','.PasswordPolicy::MIN_LENGTH_CEILING],
            'settings.password_policy.require_uppercase' => ['required_with:settings.password_policy', 'boolean'],
            'settings.password_policy.require_lowercase' => ['required_with:settings.password_policy', 'boolean'],
            'settings.password_policy.require_number' => ['required_with:settings.password_policy', 'boolean'],
            'settings.password_policy.require_symbol' => ['required_with:settings.password_policy', 'boolean'],
            'settings.activation_code_hours' => ['sometimes', 'integer', 'between:1,'.ActivationCodeService::MAX_TTL_HOURS],
            'settings.calendar' => ['sometimes', 'string', Rule::in(CalendarPreference::ORGANISATION_CHOICES)],
            'settings.clock' => ['sometimes', 'string', Rule::in(ClockPreference::CHOICES)],
            'settings.employee_number_format' => ['sometimes', 'string', 'max:40', 'regex:'.EmployeeNumbering::SHAPE],
            'settings.invitation_reminders' => ['sometimes', 'boolean'],
            'settings.sick_leave_probation_unpaid' => ['sometimes', 'boolean'],
            'settings.pay_period' => ['sometimes', 'string', Rule::in(ApplyConfigurationRequest::PAY_PERIODS)],
            'settings.pension_registration_number' => ['sometimes', 'nullable', 'string', 'max:40'],
            'settings.payout_method' => ['sometimes', 'nullable', 'string', Rule::in(self::PAYOUT_METHODS)],
            'settings.employer_bank_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'settings.employer_bank_code' => ['sometimes', 'nullable', 'string', 'max:60', new ReferenceCode(['bank'])],
            'settings.pay_change_alert_percent' => ['sometimes', 'integer', 'between:'.PayChangeThresholds::PERCENT_MIN.','.PayChangeThresholds::PERCENT_MAX],
            'settings.pay_change_alert_min_cents' => ['sometimes', 'integer', 'between:0,'.PayChangeThresholds::MIN_CENTS_MAX],
            'settings.letterhead_address' => ['sometimes', 'nullable', 'string', 'max:200'],
            'settings.letterhead_phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'settings.letterhead_email' => ['sometimes', 'nullable', 'email', 'max:120'],
            'settings.device_silence_alerts' => ['sometimes', 'boolean'],
            'settings.device_silence_adms_minutes' => ['sometimes', 'integer', 'between:'.DeviceSilenceRules::ADMS_MINUTES_MIN.','.DeviceSilenceRules::ADMS_MINUTES_MAX],
            'settings.device_silence_push_grace_minutes' => ['sometimes', 'integer', 'between:'.DeviceSilenceRules::PUSH_GRACE_MINUTES_MIN.','.DeviceSilenceRules::PUSH_GRACE_MINUTES_MAX],
            'settings.letterhead_po_box' => ['sometimes', 'nullable', 'string', 'max:40'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'settings.employee_number_format.regex' => __('employee.number_format_invalid'),
        ];
    }

    /**
     * Names for the messages. Without them Laravel spells the rule path out,
     * and the page showed "The settings.session timeout minutes field must be
     * between 5 and 480".
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $names = [];
        foreach (self::writableKeys() as $key) {
            $names["settings.{$key}"] = __("settings.attributes.{$key}");
        }

        foreach (PasswordPolicy::WRITABLE as $field) {
            $names["settings.password_policy.{$field}"] = __("settings.attributes.password_policy_{$field}");
        }

        return $names;
    }

    /**
     * The keys `PUT /settings` may write — the ones `rules()` validates.
     *
     * @return list<string>
     */
    public static function writableKeys(): array
    {
        $keys = [];
        foreach (array_keys((new self)->rules()) as $rule) {
            if (preg_match('/^settings\.([a-z_]+)$/', $rule, $m) === 1) {
                $keys[] = $m[1];
            }
        }

        return $keys;
    }

    /**
     * Refuse any key `rules()` does not name.
     *
     * The settings JSON is merged wholesale, and other code reads keys from it
     * that this endpoint was never meant to write: `login_identifiers` decides
     * which identifiers sign a user in (its own endpoint validates it),
     * `password_policy` sets password rules, `notification_templates` is
     * written by its own controller. Every one of those was writable here,
     * unvalidated, by anyone holding `settings.manage` — and a misspelt key was
     * stored and answered 200 (audit N6). An unknown key is now a 422 naming it.
     *
     * A hook rather than the `array:` rule, so the error names the key instead
     * of saying the whole object "must be an array".
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->checkPensionScheme($validator, 'settings.pension_scheme');
            $this->checkLeaveYear($validator);

            $settings = $this->input('settings');
            if (! is_array($settings)) {
                return;
            }

            // A bank code names a bank, so the name it stands for travels with it.
            $code = $settings['employer_bank_code'] ?? null;
            $name = $settings['employer_bank_name'] ?? null;
            if (is_string($code) && $code !== '' && (! is_string($name) || trim($name) === '')) {
                $validator->errors()->add('settings.employer_bank_name', __('validation.required_with', [
                    'attribute' => 'settings.employer_bank_name',
                    'values' => 'settings.employer_bank_code',
                ]));
            }

            $allowed = self::writableKeys();

            foreach (array_keys($settings) as $key) {
                if (! in_array($key, $allowed, true)) {
                    $validator->errors()->add("settings.{$key}", __('validation.prohibited', [
                        'attribute' => "settings.{$key}",
                    ]));
                }
            }
        });
    }

    /**
     * A leave year changes only while nothing would be lost: once leave is
     * used, pending or carried, the balances are numbered in the old year and
     * moving would strand them (LeaveYear::canChange).
     */
    private function checkLeaveYear(Validator $validator): void
    {
        $wanted = $this->input('settings.leave_year');
        $tenant = app(CurrentTenant::class)->get();
        if (! is_string($wanted) || $tenant === null || $wanted === LeaveYear::forTenant($tenant)->kind) {
            return;
        }

        if (! LeaveYear::canChange($tenant->id)) {
            $validator->errors()->add('settings.leave_year', __('settings.leave_year_locked'));
        }
    }
}
