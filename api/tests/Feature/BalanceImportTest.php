<?php

declare(strict_types=1);

use App\Enums\AccrualType;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;

// Opening leave and loan balances from the system an organisation used before.
// Until 2026-10-20 they could only be typed in one at a time (blueprint M4, M5).

function balanceUrl(Tenant $tenant, string $kind, string $step): string
{
    return "http://{$tenant->subdomain}.ethr.test/api/v1/imports/balances/{$kind}/{$step}";
}

function balanceCsv(string $content): UploadedFile
{
    return UploadedFile::fake()->createWithContent('balances.csv', $content);
}

function balanceSetup(): array
{
    $tenant = createTenant();
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'employee_code' => 'E-001', 'name' => 'Abebe Kebede']);
    $annual = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'annual']);

    return [$tenant, $employee, $annual];
}

describe('leave balances', function () {
    it('previews every row and says what is wrong with each', function () {
        [$tenant] = balanceSetup();
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        $csv = "employee_code,leave_type_code,year,entitled_days,used_days,carried_days\n"
            ."E-001,annual,2026,18,4.5,2\n"
            ."E-404,annual,2026,18,0,0\n"
            ."E-001,sabbatical,2026,10,0,0\n"
            ."E-001,annual,2026,10,30,0\n";

        $result = test()->post(balanceUrl($tenant, 'leave', 'preview'), ['file' => balanceCsv($csv)])
            ->assertOk()->json();

        expect($result['valid'])->toBe(1)->and($result['invalid'])->toBe(3)
            ->and($result['rows'][0]['employee_name'])->toBe('Abebe Kebede')
            ->and($result['rows'][1]['errors'])->toBe(['No employee has the code E-404.'])
            ->and($result['rows'][2]['errors'])->toBe(['No leave type has the code sabbatical.'])
            ->and($result['rows'][3]['errors'])->toContain('used_days is more than entitled_days and carried_days together.');
    });

    it('sets the year\'s balance, creating or replacing it, and records the import', function () {
        [$tenant, $employee, $annual] = balanceSetup();
        LeaveBalance::create([
            'tenant_id' => $tenant->id, 'employee_id' => $employee->id, 'leave_type_id' => $annual->id,
            'year' => 2026, 'entitled_days' => 1.3, 'used_days' => 0, 'carried_days' => 0, 'pending_days' => 0,
        ]);
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        $rows = [
            ['employee_code' => 'E-001', 'leave_type_code' => 'annual', 'year' => '2026', 'entitled_days' => '18', 'used_days' => '4.5', 'carried_days' => '2', 'line' => 2],
            ['employee_code' => 'E-001', 'leave_type_code' => 'ANNUAL', 'year' => '2025', 'entitled_days' => '17', 'used_days' => '17', 'carried_days' => '', 'line' => 3],
        ];

        test()->postJson(balanceUrl($tenant, 'leave', 'commit'), ['rows' => $rows])
            ->assertOk()->assertJsonPath('created', 1)->assertJsonPath('updated', 1);

        $b2026 = LeaveBalance::where('employee_id', $employee->id)->where('year', 2026)->sole();
        expect((float) $b2026->entitled_days)->toBe(18.0)
            ->and((float) $b2026->used_days)->toBe(4.5)
            ->and((float) $b2026->carried_days)->toBe(2.0)
            ->and(LeaveBalance::where('employee_id', $employee->id)->where('year', 2025)->exists())->toBeTrue()
            ->and(AuditLog::where('action', 'leave.balances_imported')->exists())->toBeTrue();
    });

    it('changes nothing when any row is invalid, whatever the browser sends', function () {
        [$tenant, $employee] = balanceSetup();
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        test()->postJson(balanceUrl($tenant, 'leave', 'commit'), ['rows' => [
            ['employee_code' => 'E-001', 'leave_type_code' => 'annual', 'year' => '2026', 'entitled_days' => '18', 'line' => 2, 'valid' => true, 'errors' => []],
            ['employee_code' => 'E-001', 'leave_type_code' => 'annual', 'year' => '20x6', 'entitled_days' => '18', 'line' => 3, 'valid' => true, 'errors' => []],
        ]])->assertStatus(422)->assertJsonPath('committed', false);

        expect(LeaveBalance::where('employee_id', $employee->id)->exists())->toBeFalse();
    });

    it('is refused to someone who cannot adjust leave balances', function () {
        [$tenant] = balanceSetup();
        actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);

        test()->getJson(balanceUrl($tenant, 'leave', 'template'))->assertForbidden();
    });
});

// LVR-ACC-10, Reading B (ruled 2026-11-30): an opening balance for a monthly type, in the
// current leave year, above this month's target is split: entitled becomes the target and
// the rest is kept as the person's own days. The clock stands at 10 March 2026 (month 3,
// target 16 x 3 / 12 = 4.0) and the organisation keeps the Gregorian leave year.
function importExcessSetup(array $employee = []): array
{
    Carbon::setTestNow(Carbon::parse('2026-03-10 09:00:00', 'UTC'));

    $tenant = createTenant(['settings' => ['leave_year' => 'gregorian']]);
    $person = Employee::factory()->create([
        'tenant_id' => $tenant->id, 'employee_code' => 'E-001', 'name' => 'Abebe Kebede',
        'hire_date' => '2020-01-01', 'gender' => 'male', ...$employee,
    ]);
    $monthly = LeaveType::factory()->create([
        'tenant_id' => $tenant->id, 'code' => 'monthly', 'default_days' => 16, 'accrual_type' => AccrualType::MONTHLY,
        'seniority_every_years' => 0, 'seniority_extra_days' => 0, 'is_active' => true, 'gender_restriction' => null,
    ]);

    return [$tenant, $person, $monthly];
}

function importExcessRow(string $type, string $year, string $entitled, array $more = []): array
{
    return ['employee_code' => 'E-001', 'leave_type_code' => $type, 'year' => $year, 'entitled_days' => $entitled, 'used_days' => '0', 'carried_days' => '', 'line' => 2, ...$more];
}

function importExcessBalance(Employee $person, LeaveType $type, int $year): LeaveBalance
{
    return LeaveBalance::query()->where('employee_id', $person->id)->where('leave_type_id', $type->id)->where('year', $year)->sole();
}

describe('an import above the accrual target', function () {
    afterEach(fn () => Carbon::setTestNow());

    it('splits a monthly type in the current year: entitled is the target, the rest is kept', function () {
        [$tenant, $person, $monthly] = importExcessSetup();
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        test()->postJson(balanceUrl($tenant, 'leave', 'commit'), ['rows' => [importExcessRow('monthly', '2026', '10')]])->assertOk();

        $balance = importExcessBalance($person, $monthly, 2026);
        expect((float) $balance->entitled_days)->toBe(4.0)
            ->and((float) $balance->imported_excess_days)->toBe(6.0)
            ->and($balance->remainingDays())->toBe(10.0);
    });

    it('writes a figure at or below the target as given, with no excess', function () {
        [$tenant, $person, $monthly] = importExcessSetup();
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        test()->postJson(balanceUrl($tenant, 'leave', 'commit'), ['rows' => [importExcessRow('monthly', '2026', '4')]])->assertOk();

        $balance = importExcessBalance($person, $monthly, 2026);
        expect((float) $balance->entitled_days)->toBe(4.0)->and((float) $balance->imported_excess_days)->toBe(0.0);
    });

    it('keeps the whole figure as excess for a person hired later in the year (target 0)', function () {
        [$tenant, $person, $monthly] = importExcessSetup(['hire_date' => '2026-06-01']);
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        test()->postJson(balanceUrl($tenant, 'leave', 'commit'), ['rows' => [importExcessRow('monthly', '2026', '10')]])->assertOk();

        $balance = importExcessBalance($person, $monthly, 2026);
        expect((float) $balance->entitled_days)->toBe(0.0)->and((float) $balance->imported_excess_days)->toBe(10.0);
    });

    it('does not split an annual type, a past or future year, or a type the person cannot have', function () {
        [$tenant, $person, $monthly] = importExcessSetup();
        $annual = LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'annual', 'accrual_type' => AccrualType::ANNUAL, 'default_days' => 16]);
        $women = LeaveType::factory()->create([
            'tenant_id' => $tenant->id, 'code' => 'women', 'accrual_type' => AccrualType::MONTHLY, 'default_days' => 16, 'gender_restriction' => 'female',
        ]);
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        test()->postJson(balanceUrl($tenant, 'leave', 'commit'), ['rows' => [
            importExcessRow('annual', '2026', '10'),
            importExcessRow('monthly', '2025', '10', ['line' => 3]),
            importExcessRow('monthly', '2027', '10', ['line' => 4]),
            importExcessRow('women', '2026', '10', ['line' => 5]),
        ]])->assertOk()->assertJsonPath('created', 4);

        foreach ([[$annual, 2026], [$monthly, 2025], [$monthly, 2027], [$women, 2026]] as [$type, $year]) {
            $balance = importExcessBalance($person, $type, $year);
            expect((float) $balance->entitled_days)->toBe(10.0)->and((float) $balance->imported_excess_days)->toBe(0.0);
        }
    });

    it('does not split a type that is switched off', function () {
        [$tenant, $person, $monthly] = importExcessSetup();
        $monthly->update(['is_active' => false]);
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        test()->postJson(balanceUrl($tenant, 'leave', 'commit'), ['rows' => [importExcessRow('monthly', '2026', '10')]])->assertOk();

        expect((float) importExcessBalance($person, $monthly, 2026)->imported_excess_days)->toBe(0.0);
    });

    it('clears an old excess when the balance is imported again below the target', function () {
        [$tenant, $person, $monthly] = importExcessSetup();
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        test()->postJson(balanceUrl($tenant, 'leave', 'commit'), ['rows' => [importExcessRow('monthly', '2026', '10')]])->assertOk();
        test()->postJson(balanceUrl($tenant, 'leave', 'commit'), ['rows' => [importExcessRow('monthly', '2026', '3')]])->assertOk()->assertJsonPath('updated', 1);

        $balance = importExcessBalance($person, $monthly, 2026);
        expect((float) $balance->entitled_days)->toBe(3.0)->and((float) $balance->imported_excess_days)->toBe(0.0);
    });

    it('gives the same result when the same file is committed twice', function () {
        [$tenant, $person, $monthly] = importExcessSetup();
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);
        $rows = [importExcessRow('monthly', '2026', '10')];

        test()->postJson(balanceUrl($tenant, 'leave', 'commit'), ['rows' => $rows])->assertOk()->assertJsonPath('created', 1);
        test()->postJson(balanceUrl($tenant, 'leave', 'commit'), ['rows' => $rows])->assertOk()->assertJsonPath('updated', 1);

        $balance = importExcessBalance($person, $monthly, 2026);
        expect((float) $balance->entitled_days)->toBe(4.0)
            ->and((float) $balance->imported_excess_days)->toBe(6.0)
            ->and(LeaveBalance::where('employee_id', $person->id)->count())->toBe(1);
    });

    it('works the split out again at commit and ignores the figures the browser sends back', function () {
        [$tenant, $person, $monthly] = importExcessSetup();
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        test()->postJson(balanceUrl($tenant, 'leave', 'commit'), ['rows' => [
            importExcessRow('monthly', '2026', '10', ['split_entitled_days' => '10.0', 'split_excess_days' => '0.0', 'imported_excess_days' => '99']),
        ]])->assertOk();

        $balance = importExcessBalance($person, $monthly, 2026);
        expect((float) $balance->entitled_days)->toBe(4.0)->and((float) $balance->imported_excess_days)->toBe(6.0);
    });

    it('shows the split in the preview, on the rows that are split only', function () {
        [$tenant] = importExcessSetup();
        LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'annual', 'accrual_type' => AccrualType::ANNUAL]);
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        $csv = "employee_code,leave_type_code,year,entitled_days,used_days,carried_days\n"
            ."E-001,monthly,2026,10,0,0\n"
            ."E-001,annual,2026,10,0,0\n";

        $rows = test()->post(balanceUrl($tenant, 'leave', 'preview'), ['file' => balanceCsv($csv)])->assertOk()->json('rows');

        expect($rows[0]['split_entitled_days'])->toBe('4.0')
            ->and($rows[0]['split_excess_days'])->toBe('6.0')
            ->and($rows[1])->not->toHaveKey('split_excess_days');
    });

    it('warns, without refusing, when a split row looks like the whole year entitlement', function () {
        [$tenant, $person, $monthly] = importExcessSetup();
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        $csv = "employee_code,leave_type_code,year,entitled_days,used_days,carried_days\n"
            ."E-001,monthly,2026,16,0,0\n";

        $result = test()->post(balanceUrl($tenant, 'leave', 'preview'), ['file' => balanceCsv($csv)])->assertOk()->json();

        expect($result['valid'])->toBe(1)
            ->and($result['rows'][0]['warnings'])->toHaveCount(1)
            ->and($result['rows'][0]['warnings'][0])->toContain('16.0')
            ->and($result['rows'][0]['split_excess_days'])->toBe('12.0');

        test()->postJson(balanceUrl($tenant, 'leave', 'commit'), ['rows' => $result['rows']])->assertOk();

        expect((float) importExcessBalance($person, $monthly, 2026)->imported_excess_days)->toBe(12.0);
    });

    it('gives no warning to a figure below the year entitlement, or to a row that is not split', function () {
        [$tenant] = importExcessSetup();
        LeaveType::factory()->create(['tenant_id' => $tenant->id, 'code' => 'annual', 'accrual_type' => AccrualType::ANNUAL, 'default_days' => 16]);
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        $csv = "employee_code,leave_type_code,year,entitled_days,used_days,carried_days\n"
            ."E-001,monthly,2026,10,0,0\n"
            ."E-001,annual,2026,16,0,0\n";

        $rows = test()->post(balanceUrl($tenant, 'leave', 'preview'), ['file' => balanceCsv($csv)])->assertOk()->json('rows');

        expect($rows[0]['warnings'])->toBe([])->and($rows[1]['warnings'])->toBe([]);
    });

    it('records the rows split and the days kept in the audit log', function () {
        [$tenant] = importExcessSetup();
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        test()->postJson(balanceUrl($tenant, 'leave', 'commit'), ['rows' => [
            importExcessRow('monthly', '2026', '10'),
            importExcessRow('monthly', '2025', '10', ['line' => 3]),
        ]])->assertOk();

        $entry = AuditLog::where('action', 'leave.balances_imported')->latest('id')->firstOrFail();
        expect($entry->payload)->toMatchArray(['rows' => 2, 'created' => 2, 'rows_split' => 1, 'excess_days' => 6.0]);
    });

    it('leaves another organisation balances untouched', function () {
        [$tenant, $person, $monthly] = importExcessSetup();
        $other = createTenant(['settings' => ['leave_year' => 'gregorian']]);
        $theirPerson = Employee::factory()->create(['tenant_id' => $other->id, 'employee_code' => 'E-001', 'hire_date' => '2020-01-01']);
        $theirType = LeaveType::factory()->create([
            'tenant_id' => $other->id, 'code' => 'monthly', 'default_days' => 16, 'accrual_type' => AccrualType::MONTHLY,
        ]);
        $theirs = LeaveBalance::create([
            'tenant_id' => $other->id, 'employee_id' => $theirPerson->id, 'leave_type_id' => $theirType->id,
            'year' => 2026, 'entitled_days' => 7, 'used_days' => 1, 'carried_days' => 2, 'pending_days' => 0, 'imported_excess_days' => 3,
        ]);
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        test()->postJson(balanceUrl($tenant, 'leave', 'commit'), ['rows' => [importExcessRow('monthly', '2026', '10')]])->assertOk();

        $theirs->refresh();
        expect((float) $theirs->entitled_days)->toBe(7.0)
            ->and((float) $theirs->imported_excess_days)->toBe(3.0)
            ->and((float) importExcessBalance($person, $monthly, 2026)->imported_excess_days)->toBe(6.0);
    });
});

describe('loan balances', function () {
    it('creates loans with their remaining balance, once', function () {
        [$tenant, $employee] = balanceSetup();
        actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);

        $rows = [[
            'employee_code' => 'E-001', 'principal_etb' => '30000', 'remaining_etb' => '12500.50',
            'monthly_deduction_etb' => '2500', 'start_date' => '2025-01-01', 'reason' => 'Housing loan', 'line' => 2,
        ]];

        test()->postJson(balanceUrl($tenant, 'loans', 'commit'), ['rows' => $rows])->assertOk()->assertJsonPath('created', 1);
        test()->postJson(balanceUrl($tenant, 'loans', 'commit'), ['rows' => $rows])->assertOk()->assertJsonPath('skipped', 1);

        $loan = EmployeeLoan::where('employee_id', $employee->id)->sole();
        expect($loan->amount_cents)->toBe(3_000_000)
            ->and($loan->remaining_cents)->toBe(1_250_050)
            ->and($loan->monthly_deduction_cents)->toBe(250_000)
            ->and($loan->status)->toBe('active')
            ->and($loan->reason)->toBe('Housing loan');
    });

    it('refuses a remaining balance above the principal', function () {
        [$tenant] = balanceSetup();
        actingAsUser(['role' => UserRole::FINANCE_ADMIN], $tenant);

        $csv = "employee_code,principal_etb,remaining_etb,monthly_deduction_etb,start_date,reason\n"
            ."E-001,1000,2000,100,2025-01-01,\n";

        test()->post(balanceUrl($tenant, 'loans', 'preview'), ['file' => balanceCsv($csv)])
            ->assertOk()
            ->assertJsonPath('rows.0.errors', ['remaining_etb is more than principal_etb.']);
    });

    it('is refused to someone who cannot manage loans', function () {
        [$tenant] = balanceSetup();
        actingAsUser(['role' => UserRole::HR_ADMIN], $tenant);

        test()->getJson(balanceUrl($tenant, 'loans', 'template'))->assertForbidden();
    });
});

it('never matches an employee code from another organisation', function () {
    [$tenant] = balanceSetup();
    $other = createTenant();
    actingAsUser(['role' => UserRole::HR_ADMIN], $other);
    LeaveType::factory()->create(['tenant_id' => $other->id, 'code' => 'annual']);

    $csv = "employee_code,leave_type_code,year,entitled_days\nE-001,annual,2026,16\n";

    test()->post(balanceUrl($other, 'leave', 'preview'), ['file' => balanceCsv($csv)])
        ->assertOk()
        ->assertJsonPath('rows.0.errors', ['No employee has the code E-001.']);
});
