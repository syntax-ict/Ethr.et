<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Settings;

use App\Enums\EmploymentFramework;
use App\Enums\TenantAddressMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\GenerateScimTokenRequest;
use App\Http\Requests\Settings\UpdateAddressRequest;
use App\Http\Requests\Settings\UpdateBrandingRequest;
use App\Http\Requests\Settings\UpdateLandingRequest;
use App\Http\Requests\Settings\UpdateOrganizationRequest;
use App\Http\Requests\Settings\UpdateSettingsRequest;
use App\Http\Requests\Settings\UpdateSsoRequest;
use App\Http\Requests\Settings\UpdateSubdomainRequest;
use App\Models\ApiKey;
use App\Models\AuditLog;
use App\Models\LeaveType;
use App\Models\SsoSetting;
use App\Models\Tenant;
use App\Rules\PasswordPolicy;
use App\Services\Auth\ActivationCodeService;
use App\Services\CurrentTenant;
use App\Services\EmployeeNumbering;
use App\Services\Employment\EmploymentFrameworks;
use App\Services\Leave\LeaveYear;
use App\Services\Leave\ProbationDays;
use App\Services\Payroll\StatutoryRules;
use App\Services\Payroll\StatutorySchedules;
use App\Services\Sso\SsoProviderInterface;
use App\Services\Tenancy\OrganisationProfile;
use App\Services\Tenancy\ProfileContext;
use App\Services\TenantAddressService;
use App\Support\CalendarPreference;
use App\Support\ClockPreference;
use App\Support\DeviceSilenceRules;
use App\Support\PayChangeThresholds;
use App\Support\TenantBrand;
use App\Support\TenantLanding;
use App\Support\TenantSecurityPolicy;
use App\Support\TenantTime;
use App\Support\WorkingWeek;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class SettingsController extends Controller
{
    public function index(TenantAddressService $addresses, EmployeeNumbering $numbering, EmploymentFrameworks $frameworks, ProbationDays $probation): JsonResponse
    {
        Gate::authorize('settings.manage');

        $tenant = app(CurrentTenant::class)->get();
        app(OrganisationProfile::class)->inForce($tenant);

        // The values as enforced, not as stored: a value saved before
        // PUT /settings validated these is normalised the same way the
        // enforcement reads it, so this screen cannot show one thing while the
        // middleware does another.
        $security = TenantSecurityPolicy::forTenant($tenant);

        // The payroll values as the engine resolves them today: the
        // organisation's own setting where it has one, else the platform's for
        // its organisation type (StatutoryRules).
        $rules = app(StatutoryRules::class)->for($tenant, Carbon::today());
        $leaveYear = LeaveYear::forTenant($tenant);
        $payChange = PayChangeThresholds::forTenant($tenant);
        $silence = DeviceSilenceRules::forTenant($tenant);

        return response()->json([
            'organization' => [
                'name' => $tenant->name,
                'subdomain' => $tenant->subdomain,
                'type' => $tenant->type,
                // `tenants.timezone` / `tenants.default_locale` are the real
                // columns the rest of the app reads (TenantResource,
                // UserProvisioningService). This endpoint used to read and write
                // only the settings JSON, so changing the language here changed
                // nothing anyone consumed. Both columns are NOT NULL with
                // defaults, so there is no fallback to make — values saved
                // through the old JSON path were moved across in
                // 2026_08_22_000001_backfill_tenant_timezone_and_locale.
                'timezone' => $tenant->timezone,
                'locale' => $tenant->default_locale,
                'organization_type' => $tenant->organization_type,
                'organization_type_needs_review' => (bool) $tenant->organization_type_needs_review,
                'organization_type_pending' => $this->pendingType($tenant),
                'organization_type_earliest_change' => $this->earliestTypeChange($tenant),
                'employment_framework' => $frameworks->describe($tenant, TenantTime::today($tenant)),
            ],
            'address' => $addresses->describe($tenant),
            'branding' => [
                'logo_url' => $tenant->logoUrl(),
                'uploaded_logo_url' => $tenant->uploadedLogoUrl(),
                'assets' => TenantBrand::assets($tenant),
                'theme' => $this->brandTheme($tenant),
            ],
            'landing' => TenantLanding::present($tenant),
            // Attendance rules (grace period, OT cap, confidence threshold) live
            // on the AttendanceSetting model and are served by GET/PUT
            // /attendance/settings so all attendance configuration stays in one
            // place.
            'leave' => [
                'working_days' => $this->workingDays($tenant),
                'leave_year' => $leaveYear->kind,
                'leave_year_changeable' => LeaveYear::canChange($tenant->id),
                'sick_probation_unpaid' => $probation->settingOn($tenant),
                'sick_probation_unpaid_from' => $probation->startedOn($tenant),
            ],
            'payroll' => [
                'pay_period' => (string) ($tenant->settings['pay_period'] ?? 'monthly'),
                'run_day' => (int) ($tenant->settings['run_day'] ?? 25),
                'fiscal_year_start_month' => (int) $rules->int('fiscal_year.start_month'),
                'pagumen_proration_strategy' => (string) $rules->string('pagume.proration'),
                'working_days_per_month' => (int) $rules->int('payroll.working_days_per_month'),
                // Retirement-case eligibility dates are computed against this.
                // No single figure is authoritative across every Ethiopian
                // sector, so it defaults to 60 but stays tenant-overridable
                // rather than hard-coded, the same treatment as the tax
                // brackets and Pagumen strategy above.
                'retirement_age' => (int) ($tenant->settings['retirement_age'] ?? 60),
                // The header of the statutory schedules (StatutorySchedules).
                'employer_tin' => StatutorySchedules::setting($tenant, 'employer_tin'),
                'tax_center' => StatutorySchedules::setting($tenant, 'tax_center'),
                'pension_scheme' => $rules->string('pension.default_scheme'),
                'pension_schemes' => array_values(array_map(strval(...), $rules->list('pension.schemes'))),
                'pension_agency' => app(StatutorySchedules::class)->layout(StatutorySchedules::PENSION, $rules->string('pension.default_scheme'), Carbon::today())['agency'],
                'pension_registration_number' => StatutorySchedules::setting($tenant, 'pension_registration_number'),
                'payout_method' => StatutorySchedules::setting($tenant, 'payout_method'),
                'employer_bank_name' => StatutorySchedules::setting($tenant, 'employer_bank_name'),
                'employer_bank_code' => StatutorySchedules::setting($tenant, 'employer_bank_code'),
                'pay_change_alert_percent' => $payChange->percent,
                'pay_change_alert_min_cents' => $payChange->minCents,
            ],
            'documents' => [
                'letterhead_address' => StatutorySchedules::setting($tenant, 'letterhead_address'),
                'letterhead_phone' => StatutorySchedules::setting($tenant, 'letterhead_phone'),
                'letterhead_email' => StatutorySchedules::setting($tenant, 'letterhead_email'),
                'letterhead_po_box' => StatutorySchedules::setting($tenant, 'letterhead_po_box'),
            ],
            'security' => [
                'mfa_policy' => $security->mfaPolicy(),
                'session_timeout_minutes' => $security->idleTimeoutMinutes(),
                'password_policy' => $this->passwordPolicy($tenant),
                'activation_code_hours' => ActivationCodeService::ttlHoursFor($tenant),
            ],
            'display' => [
                'calendar' => $this->organisationCalendar($tenant),
                'clock' => ClockPreference::forTenant($tenant),
            ],
            'employees' => [
                'number_format' => $numbering->format($tenant),
                'next_code' => $numbering->next($tenant),
                'invitation_reminders' => data_get($tenant->settings, 'invitation_reminders', true) !== false,
            ],
            'devices' => [
                'silence_alerts' => $silence->enabled,
                'silence_adms_minutes' => $silence->admsMinutes,
                'silence_push_grace_minutes' => $silence->pushGraceMinutes,
            ],
            'sso' => $this->ssoConfig($tenant),
        ]);
    }

    /**
     * The calendar everyone in the organisation sees until they choose their
     * own on Profile → Preferences (audit N33). Before, General Settings'
     * "Calendar System" only flipped the admin's own browser.
     *
     * @return 'ethiopian'|'gregorian'
     */
    private function organisationCalendar(Tenant $tenant): string
    {
        return CalendarPreference::forTenant($tenant);
    }

    /**
     * A change of type scheduled after the first approved payroll, not yet in
     * force (OrganisationProfile).
     *
     * @return array{organization_type: string, effective_from: string}|null
     */
    private function pendingType(Tenant $tenant): ?array
    {
        $pending = app(ProfileContext::class)->pending($tenant->id, Carbon::today());

        return $pending === null ? null : [
            'organization_type' => $pending['organization_type'],
            'effective_from' => $pending['effective_from'],
        ];
    }

    /** The first day a change of type may take effect; null while a change is still a correction. */
    private function earliestTypeChange(Tenant $tenant): ?string
    {
        return app(OrganisationProfile::class)->earliestChange($tenant)?->toDateString();
    }

    public function update(UpdateSettingsRequest $request): JsonResponse
    {
        Gate::authorize('settings.manage');

        $tenant = app(CurrentTenant::class)->get();
        $currentSettings = $tenant->settings ?? [];
        // validated(), not input(): only keys UpdateSettingsRequest names reach
        // the JSON (an unknown key is a 422 there).
        $incoming = $request->validated('settings');
        // A bank name saved without a code is typed text; the code beside it
        // belonged to the name it replaces.
        if (array_key_exists('employer_bank_name', $incoming) && ! array_key_exists('employer_bank_code', $incoming)) {
            $incoming['employer_bank_code'] = null;
        }
        // Sick leave in probation is unpaid from the day the setting is switched on: the server
        // writes that day (the organisation's today) and clears it when the setting goes off.
        if (array_key_exists('sick_leave_probation_unpaid', $incoming)) {
            $wasOn = app(ProbationDays::class)->settingOn($tenant);
            if ($incoming['sick_leave_probation_unpaid'] === true && ! $wasOn) {
                $incoming['sick_leave_probation_unpaid_from'] = TenantTime::today($tenant)->toDateString();
            } elseif ($incoming['sick_leave_probation_unpaid'] !== true) {
                $incoming['sick_leave_probation_unpaid_from'] = null;
            }
        }
        $before = $this->securityAudit($tenant);
        if (array_key_exists('password_policy', $incoming)) {
            $stored = data_get($currentSettings, 'password_policy', []);
            $incoming['password_policy'] = array_merge(is_array($stored) ? $stored : [], $incoming['password_policy']);
        }
        $leaveYearBefore = LeaveYear::forTenant($tenant);
        $newSettings = array_merge($currentSettings, $incoming);
        $tenant->update(['settings' => $newSettings]);

        // The reading history of a leave type is in leave year numbers: a switch of calendar must not leave it in the old ones.
        $leaveYearAfter = LeaveYear::forTenant($tenant);
        if ($leaveYearBefore->kind !== $leaveYearAfter->kind) {
            foreach (LeaveType::withTrashed()->get() as $leaveType) {
                $leaveType->rebaseSeniorityHistory($leaveYearBefore->current(), $leaveYearAfter->current());
                if ($leaveType->isDirty()) {
                    $leaveType->save();
                }
            }
        }

        AuditLog::record('settings.updated', $tenant);

        $after = $this->securityAudit($tenant);
        if ($before !== $after && (array_key_exists('password_policy', $incoming) || array_key_exists('activation_code_hours', $incoming))) {
            AuditLog::record('settings.sign_in_rules_updated', $tenant, ['before' => $before, 'after' => $after]);
        }

        return response()->json(['message' => 'Settings updated', 'settings' => $newSettings]);
    }

    /**
     * The password policy and the single-code lifetime as enforced, for the
     * audit trail: what the rules were, and what they now are.
     *
     * @return array{password_policy: array{min_length: int, require_uppercase: bool, require_lowercase: bool, require_number: bool, require_symbol: bool}, activation_code_hours: int}
     */
    private function securityAudit(Tenant $tenant): array
    {
        return [
            'password_policy' => $this->passwordPolicy($tenant),
            'activation_code_hours' => ActivationCodeService::ttlHoursFor($tenant),
        ];
    }

    private function passwordPolicy(Tenant $tenant): array
    {
        $policy = PasswordPolicy::forTenant($tenant);

        return [
            'min_length' => (int) $policy['min_length'],
            'require_uppercase' => (bool) $policy['require_uppercase'],
            'require_lowercase' => (bool) $policy['require_lowercase'],
            'require_number' => (bool) $policy['require_number'],
            'require_symbol' => (bool) $policy['require_symbol'],
        ];
    }

    public function updateOrganization(UpdateOrganizationRequest $request, EmploymentFrameworks $frameworks): JsonResponse
    {
        Gate::authorize('settings.manage');

        $validated = $request->validated();

        $tenant = app(CurrentTenant::class)->get();

        $tenantFields = array_intersect_key($validated, ['name' => 1, 'type' => 1, 'timezone' => 1]);
        $typeBefore = app(OrganisationProfile::class)->inForce($tenant);

        // Choosing the organisation type, even the one it already had, is the
        // confirmation the migration asked existing organisations for.
        if (array_key_exists('organization_type', $validated)) {
            $tenantFields['organization_type_needs_review'] = false;
        }

        // `locale` is the API-facing name; the column is `default_locale`, which
        // is what UserProvisioningService gives every newly provisioned user.
        if (array_key_exists('locale', $validated)) {
            $tenantFields['default_locale'] = $validated['locale'];
        }

        if (! empty($tenantFields)) {
            $tenant->update($tenantFields);
        }

        // The type is the organisation's profile: dated, and written only by
        // OrganisationProfile, which keeps the column in step.
        // A date belongs to a change of type only: with the type unchanged it
        // is ignored, and withdrawing a scheduled change is asked for apart.
        if (array_key_exists('organization_type', $validated)) {
            $from = $validated['organization_type'] !== $typeBefore ? ($validated['effective_from'] ?? null) : null;
            app(OrganisationProfile::class)->set($tenant, (string) $validated['organization_type'], $request->user()?->id, null, is_string($from) ? Carbon::parse($from) : null);
        }
        if (! empty($validated['cancel_pending_organization_type'])) {
            app(OrganisationProfile::class)->cancelPending($tenant, $request->user()?->id);
        }

        if (array_key_exists('employment_framework', $validated)) {
            $chosen = $validated['employment_framework'];

            if ($chosen === null) {
                $frameworks->resetOwn($tenant);
            } elseif (is_string($chosen)) {
                $frameworks->setOwn($tenant, EmploymentFramework::from($chosen));
            }
        }

        // Mirror into the settings JSON as well: it was the only store before
        // this endpoint wrote the real columns, so keeping both in step means a
        // tenant is never left with two disagreeing values.
        $settingsFields = array_intersect_key($validated, ['timezone' => 1, 'locale' => 1]);
        if (! empty($settingsFields)) {
            $tenant->update(['settings' => array_merge($tenant->settings ?? [], $settingsFields)]);
        }

        AuditLog::record('settings.organization_updated', $tenant, array_key_exists('organization_type', $validated)
            ? ['organization_type' => ['from' => $typeBefore, 'to' => $validated['organization_type']]]
            : []);

        $tenant->refresh();

        return response()->json([
            'message' => 'Organization updated',
            'organization' => [
                'name' => $tenant->name,
                'subdomain' => $tenant->subdomain,
                'type' => $tenant->type,
                'timezone' => $tenant->timezone,
                'locale' => $tenant->default_locale,
                'organization_type' => $tenant->organization_type,
                'organization_type_needs_review' => (bool) $tenant->organization_type_needs_review,
                'organization_type_pending' => $this->pendingType($tenant),
                'organization_type_earliest_change' => $this->earliestTypeChange($tenant),
                'employment_framework' => $frameworks->describe($tenant, TenantTime::today($tenant)),
            ],
        ]);
    }

    public function updateBranding(UpdateBrandingRequest $request): JsonResponse
    {
        Gate::authorize('settings.manage');

        $validated = $request->validated();

        $tenant = app(CurrentTenant::class)->get();

        $themeFields = array_intersect_key($validated, ['primary_color' => 1, 'secondary_color' => 1, 'accent_color' => 1]);
        if (! empty($themeFields)) {
            $tenant->update(['theme' => array_merge($tenant->theme ?? [], $themeFields)]);
        }

        AuditLog::record('settings.branding_updated', $tenant);

        return response()->json(['message' => 'Branding updated', 'logo_url' => $tenant->logoUrl(), 'theme' => $tenant->theme]);
    }

    /**
     * PUT /settings/landing - the organisation's sign-in page (ethr.et/{slug}):
     * headline, welcome message, help contacts and panel background.
     */
    public function updateLanding(UpdateLandingRequest $request): JsonResponse
    {
        Gate::authorize('settings.manage');

        $tenant = app(CurrentTenant::class)->get();
        $before = TenantLanding::present($tenant);

        // Merged over what is stored, never a replacement. The form sends only
        // the fields it edits, and a wholesale write silently reset every key
        // it did not carry: saving the headline put the section toggles back
        // to their defaults. Sections merge per key for the same reason.
        /** @var mixed $raw */
        $raw = $tenant->getAttribute('landing');
        /** @var array<string, mixed> $stored */
        $stored = is_array($raw) ? $raw : [];
        $incoming = $request->validated();

        if (array_key_exists('sections', $incoming)) {
            $storedSections = $stored['sections'] ?? [];
            $incoming['sections'] = array_merge(
                is_array($storedSections) ? $storedSections : [],
                $incoming['sections'],
            );
        }

        $tenant->update(['landing' => array_merge($stored, $incoming)]);
        $after = TenantLanding::present($tenant);

        AuditLog::record('settings.landing_updated', $tenant, ['before' => $before, 'after' => $after]);

        return response()->json($after);
    }

    public function updateSso(UpdateSsoRequest $request): JsonResponse
    {
        Gate::authorize('settings.manage');

        $tenant = app(CurrentTenant::class)->get();

        $sso = SsoSetting::updateOrCreate(
            ['tenant_id' => $tenant->id],
            $request->validated(),
        );

        AuditLog::record('settings.sso_updated', $sso);

        return response()->json([
            'message' => 'SSO settings updated',
            'sso' => $this->ssoConfig($tenant->fresh()),
        ]);
    }

    public function generateScimToken(GenerateScimTokenRequest $request): JsonResponse
    {
        Gate::authorize('settings.manage');

        $tenant = app(CurrentTenant::class)->get();

        $token = Str::random(64);

        $apiKey = ApiKey::create([
            'tenant_id' => $tenant->id,
            'name' => $request->input('name', 'SCIM Provisioning'),
            'key_hash' => hash('sha256', $token),
            'key_prefix' => substr($token, 0, 8),
            'abilities' => ['scim'],
            'created_by' => $request->user()->id,
            'expires_at' => now()->addYear(),
        ]);

        AuditLog::record('settings.scim_token_generated', $apiKey);

        return response()->json([
            'token' => $token,
            'prefix' => $apiKey->key_prefix,
            'expires_at' => $apiKey->fresh()->expires_at->toIso8601String(),
            'message' => 'Store this token securely — it will not be shown again.',
        ], 201);
    }

    /**
     * ISO weekday numbers (1 = Monday) the tenant works, Monday to Friday
     * unless it has said otherwise.
     *
     * @return list<int>
     */
    private function workingDays(Tenant $tenant): array
    {
        return WorkingWeek::of($tenant);
    }

    /**
     * The colour map `updateBranding()` writes; a colour cleared there is null.
     * Stated for the API contract, which types an `array`-cast column only as
     * `unknown[]`.
     *
     * @return array<string, mixed>
     *
     * @scramble-return array{primary_color?: string|null, secondary_color?: string|null, accent_color?: string|null}
     */
    private function brandTheme(Tenant $tenant): array
    {
        return $tenant->theme ?? [];
    }

    private function ssoConfig(Tenant $tenant): array
    {
        $sso = $tenant->ssoSetting;

        if (! $sso) {
            return [
                'is_enabled' => false,
                'provider' => 'saml',
                'idp_entity_id' => null,
                'idp_sso_url' => null,
                'default_role' => 'employee',
                'auto_provision' => false,
                'metadata_url' => null,
                'configured' => false,
                'has_certificate' => false,
            ];
        }

        return [
            'is_enabled' => $sso->is_enabled,
            'provider' => $sso->provider ?? 'saml',
            'idp_entity_id' => $sso->idp_entity_id,
            'idp_sso_url' => $sso->idp_sso_url,
            'default_role' => $sso->default_role ?? 'employee',
            'auto_provision' => $sso->auto_provision,
            'metadata_url' => config('app.url').'/api/v1/sso/saml/'.$tenant->subdomain.'/metadata',
            'configured' => app(SsoProviderInterface::class)->isConfigured($tenant) === true,
            'has_certificate' => $sso->getRawOriginal('idp_certificate') !== null,
        ];
    }

    /**
     * Choose how the organisation is reached: `path` (ethr.et/{slug}),
     * `subdomain` ({slug}.ethr.et) or `custom_domain` (its own, verified).
     *
     * The domain may be assigned or cleared in the same save. A choice the
     * deployment cannot honour yet is kept and reported in `effective_mode`,
     * so links keep working at the fallback address and switch on their own
     * once the host serves subdomains or the domain verifies.
     */
    public function updateAddress(UpdateAddressRequest $request, TenantAddressService $addresses): JsonResponse
    {
        Gate::authorize('settings.manage');

        $tenant = app(CurrentTenant::class)->get();

        if ($request->has('custom_domain')) {
            $addresses->assignDomain($tenant, $request->input('custom_domain'), 'settings.domain_changed');
        }

        $addresses->changeMode($tenant, $request->enum('mode', TenantAddressMode::class) ?? TenantAddressMode::PATH, 'settings.address_updated');

        return response()->json([
            'address' => $addresses->describe($tenant->refresh()),
        ]);
    }

    /**
     * Rename the organisation's address: the `{slug}` in ethr.et/{slug} and
     * {slug}.ethr.et. Tenant admins only (`settings.manage`).
     *
     * The old name keeps working and forwards to the new one, and stays
     * reserved for this organisation, so links already sent keep reaching
     * it and no one else can take the name. A name retired earlier can be
     * taken back. People signed in on the organisation's own subdomain sign
     * in again at the new one, since sessions belong to a host. Recorded as
     * `settings.subdomain_changed`.
     */
    public function updateSubdomain(UpdateSubdomainRequest $request, TenantAddressService $addresses): JsonResponse
    {
        Gate::authorize('settings.manage');

        $tenant = app(CurrentTenant::class)->get();

        $addresses->changeSubdomain($tenant, (string) $request->validated('subdomain'), 'settings.subdomain_changed');

        return response()->json([
            'address' => $addresses->describe($tenant->refresh()),
        ]);
    }

    /**
     * Whether a name could become the organisation's address, by the same
     * rules a rename is held to. Always a 200: `available` answers, and
     * `message` says why not, ready to show under the field.
     */
    public function checkSubdomain(Request $request): JsonResponse
    {
        Gate::authorize('settings.manage');

        $tenant = app(CurrentTenant::class)->get();
        $subdomain = strtolower(trim((string) $request->query('subdomain', '')));

        $form = new UpdateSubdomainRequest;
        $validator = Validator::make(['subdomain' => $subdomain], $form->rules(), $form->messages());

        $message = $validator->fails()
            ? $validator->errors()->first('subdomain')
            : (Tenant::slugAvailableFor($subdomain, $tenant) ? null : __('validation.subdomain_taken'));

        return response()->json([
            'subdomain' => $subdomain,
            'available' => $message === null,
            'message' => $message,
        ]);
    }

    /**
     * Check the pending custom domain's DNS records and, if both are in
     * place, make it the organisation's address. A 422 names each record not
     * found, under `txt` and `cname`.
     */
    public function verifyAddress(TenantAddressService $addresses): JsonResponse
    {
        Gate::authorize('settings.manage');

        $tenant = app(CurrentTenant::class)->get();

        $addresses->verifyDomain($tenant, 'settings.domain_verified');

        return response()->json([
            'address' => $addresses->describe($tenant->refresh()),
        ]);
    }
}
