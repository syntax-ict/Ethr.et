<?php

declare(strict_types=1);

use App\Enums\DeviceCommandStatus;
use App\Enums\EmployeeStatus;
use App\Enums\UserRole;
use App\Models\AttendanceConflict;
use App\Models\AttendanceIntegrityFlag;
use App\Models\AttendanceRecord;
use App\Models\Branch;
use App\Models\Device;
use App\Models\DeviceCommand;
use App\Models\DeviceInboundPunch;
use App\Models\Employee;
use App\Models\Tenant;
use App\Services\Device\AdmsDeviceResolver;
use App\Services\Device\AdmsProtocol;
use App\Services\Device\DeviceManager;
use Carbon\Carbon;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

/**
 * ZKTeco ADMS (2026-10-14, gap 3). The terminal calls ETHR — which is what
 * makes it usable from a customer LAN to shared hosting — so punches arrive
 * and commands leave on its schedule, authenticated by serial and the
 * device's IP allowlist.
 *
 * Bodies follow the PUSH SDK 2.x text formats; no real terminal has spoken to
 * this yet (field test O1).
 */
const ADMS_SN = 'CQZ7232460001';

/** @return array{0: Tenant, 1: Device, 2: Employee} */
function admsSetup(array $device = []): array
{
    Carbon::setTestNow(Carbon::parse('2026-10-14 18:00:00', 'Africa/Addis_Ababa'));

    $tenant = createTenant(['timezone' => 'Africa/Addis_Ababa']);
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $model = Device::factory()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
        'adapter_type' => 'zkteco_adms',
        'serial_number' => ADMS_SN,
        'connection_config' => ['mode' => 'adms'],
        'webhook_ip_allowlist' => ['127.0.0.1'],
        'commands_enabled' => true,
        'status' => 'pending',
        'last_sync_at' => null,
        ...$device,
    ]);
    $employee = Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
        'badge_number' => '1042',
        'name' => 'Abebe Kebede',
        'status' => EmployeeStatus::CONFIRMED,
    ]);

    return [$tenant, $model->fresh(), $employee];
}

function adms(string $method, string $path, string $body = '', array $query = []): TestResponse
{
    $uri = '/iclock/'.$path.'?'.http_build_query(['SN' => ADMS_SN, ...$query]);

    return test()->call($method, $uri, [], [], [], ['CONTENT_TYPE' => 'text/plain'], $body);
}

afterEach(fn () => Carbon::setTestNow());

it('answers the start-up request with its options, in the device zone', function () {
    [, $device] = admsSetup();

    $response = adms('GET', 'cdata', '', ['options' => 'all', 'pushver' => '2.4.1']);

    $response->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
    expect($response->getContent())
        ->toContain('GET OPTION FROM: '.ADMS_SN)
        ->toContain("TimeZone=3\n")
        ->toContain("Realtime=1\n")
        ->and($device->fresh()->status)->toBe('online')
        ->and($device->fresh()->last_sync_at)->not->toBeNull();
});

it('refuses a serial it does not know, an address off the allowlist, and an empty allowlist', function () {
    [, $device] = admsSetup();

    test()->call('GET', '/iclock/cdata?SN=NOPE')->assertStatus(401);

    $device->update(['webhook_ip_allowlist' => ['10.0.0.1']]);
    adms('GET', 'getrequest')->assertStatus(401);
    expect(AdmsDeviceResolver::lastRejection($device))->toMatchArray(['ip' => '127.0.0.1']);

    $device->update(['webhook_ip_allowlist' => []]);
    adms('GET', 'getrequest')->assertStatus(401);
});

it('does not let a REST ZKTeco with the same serial answer for an ADMS one', function () {
    [$tenant, $device] = admsSetup();
    $device->delete();
    Device::factory()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $device->branch_id,
        'adapter_type' => 'zkteco',
        'serial_number' => ADMS_SN,
        'webhook_ip_allowlist' => ['127.0.0.1'],
    ]);

    adms('GET', 'cdata')->assertStatus(401);
});

it('records pushed punches in the device zone, acknowledges every line, and dedupes a resend', function () {
    [, , $employee] = admsSetup();
    $body = "1042\t2026-10-14 08:01:22\t0\t1\t0\t0\t0\n"
        ."1042\t2026-10-14 17:05:00\t1\t1\t0\t0\t0\n"
        ."9999\t2026-10-14 09:00:00\t0\t1\t0\t0\t0\n";

    adms('POST', 'cdata', $body, ['table' => 'ATTLOG', 'Stamp' => '9999'])->assertOk()->assertSeeText('OK: 3');
    adms('POST', 'cdata', $body, ['table' => 'ATTLOG', 'Stamp' => '9999'])->assertOk()->assertSeeText('OK: 3');

    $records = AttendanceRecord::where('employee_id', $employee->id)->get();
    expect($records)->toHaveCount(1)
        // The device sent 08:01:22; the record is stored cut to the minute (AR-CLOCK-06, ruled 2026-12-01).
        ->and($records->first()->check_in->setTimezone('Africa/Addis_Ababa')->format('H:i:s'))->toBe('08:01:00')
        ->and($records->first()->check_out->setTimezone('Africa/Addis_Ababa')->format('H:i'))->toBe('17:05');
});

it('acknowledges logs it does not store', function () {
    admsSetup();

    adms('POST', 'cdata', "USER PIN=1\tName=A\nOPLOG 4\t0\t2026-10-14 08:00:00\n", ['table' => 'OPERLOG'])
        ->assertOk()->assertSeeText('OK: 2');
});

it('hands the device its waiting commands once, and the clock setting', function () {
    [, $device, $employee] = admsSetup();
    $employee->update(['name' => 'Abebe K. Tadesse']);

    $first = adms('GET', 'getrequest')->assertOk()->getContent();
    $upsert = $device->commands()->where('type', 'upsert_user')->where('status', 'sent')->firstOrFail();
    $clock = $device->commands()->where('type', 'set_time')->firstOrFail();

    expect($first)
        ->toContain("C:{$upsert->id}:DATA UPDATE USERINFO PIN=1042\tName=Abebe K. Tadesse\tPri=0")
        ->toContain("C:{$clock->id}:SET OPTION DateTime=")
        ->and(adms('GET', 'getrequest')->getContent())->toBe('OK');
});

it('marks a command done, or tries again, from what the device reports', function () {
    [, $device, $employee] = admsSetup();
    $employee->update(['status' => EmployeeStatus::TERMINATED]);
    adms('GET', 'getrequest');
    $delete = $device->commands()->where('type', 'delete_user')->firstOrFail();
    $clock = $device->commands()->where('type', 'set_time')->firstOrFail();

    adms('POST', 'devicecmd', "ID={$delete->id}&Return=0&CMD=DATA\nID={$clock->id}&Return=-1&CMD=SET OPTION\n")
        ->assertOk()->assertSeeText('OK');

    expect($delete->fresh()->status)->toBe(DeviceCommandStatus::DONE)
        ->and($clock->fresh()->status)->toBe(DeviceCommandStatus::PENDING)
        ->and($clock->fresh()->last_error)->toContain('-1');
});

it('offers an unconfirmed command again after half an hour, and gives up after three sends', function () {
    [, $device] = admsSetup(['commands_enabled' => true]);
    adms('GET', 'getrequest');
    $clock = $device->commands()->where('type', 'set_time')->firstOrFail();

    foreach ([2, 3] as $attempt) {
        Carbon::setTestNow(now()->addMinutes(31));
        expect(adms('GET', 'getrequest')->getContent())->toContain("C:{$clock->id}:")
            ->and($clock->fresh()->attempts)->toBe($attempt);
    }

    Carbon::setTestNow(now()->addMinutes(31));
    adms('GET', 'getrequest');
    expect($clock->fresh()->status)->toBe(DeviceCommandStatus::FAILED);
});

it('sends nothing while commands are off', function () {
    [, $device] = admsSetup(['commands_enabled' => false]);

    expect(adms('GET', 'getrequest')->getContent())->toBe('OK')
        ->and(DeviceCommand::where('device_id', $device->id)->count())->toBe(0);
});

it('reads the device clock off a punch, and flags a device that runs ahead', function () {
    [, $device, $employee] = admsSetup();

    // 18:05 on the device at 18:00 on the server: five minutes ahead.
    adms('POST', 'cdata', "1042\t2026-10-14 18:05:00\t0\t1\t0\t0\t0\n", ['table' => 'ATTLOG'])->assertOk();

    expect($device->fresh()->clock_offset_seconds)->toBe(300);
    $record = AttendanceRecord::where('employee_id', $employee->id)->firstOrFail();
    expect(AttendanceIntegrityFlag::where('attendance_record_id', $record->id)->pluck('type')->all())
        ->toContain('device_clock_ahead');
});

it('never reads a clock as behind from a punch, which may only have been kept through an outage', function () {
    [, $device, $employee] = admsSetup();

    // Three minutes old and a day old look the same as a clock that is behind.
    adms('POST', 'cdata', "1042\t2026-10-14 17:57:00\t0\t1\t0\t0\t0\n", ['table' => 'ATTLOG']);
    adms('POST', 'cdata', "1042\t2026-10-13 09:00:00\t0\t1\t0\t0\t0\n", ['table' => 'ATTLOG']);

    expect($device->fresh()->clock_offset_seconds)->toBeNull()
        ->and($device->fresh()->clock_checked_at)->toBeNull()
        ->and(AttendanceIntegrityFlag::where('employee_id', $employee->id)->where('type', 'device_clock_ahead')->exists())->toBeFalse();
});

it('packs the time the way the firmware reads it', function () {
    expect(AdmsProtocol::encodeTime(Carbon::parse('2026-10-14 08:00:00')))->toBe(860918400);
});

it('is online while it keeps checking in', function () {
    [, $device] = admsSetup();
    adms('GET', 'getrequest');

    $status = app(DeviceManager::class)->adapter($device->fresh())->getStatus($device->fresh());
    expect($status['online'])->toBeTrue();

    // The shared push window (PushDeviceStatus): 15 minutes, as for every terminal that only sends.
    Carbon::setTestNow(now()->addMinutes(14));
    expect(app(DeviceManager::class)->adapter($device->fresh())->getStatus($device->fresh())['online'])->toBeTrue();

    Carbon::setTestNow(now()->addMinutes(2));
    expect(app(DeviceManager::class)->adapter($device->fresh())->getStatus($device->fresh())['online'])->toBeFalse();
});

describe('registering one', function () {
    it('takes an address range for the allowlist, but not one wide enough to admit anyone', function () {
        [$tenant, $device] = admsSetup();
        actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
        $url = "http://{$tenant->subdomain}.ethr.test/api/v1/devices/{$device->public_id}";

        test()->putJson($url, ['webhook_ip_allowlist' => ['196.188.0.0/16', '10.0.0.7']])->assertOk();
        test()->putJson($url, ['webhook_ip_allowlist' => ['0.0.0.0/0']])->assertUnprocessable();
        test()->putJson($url, ['webhook_ip_allowlist' => ['10.0.0.0/7']])->assertUnprocessable();
    });

    it('needs a serial and no address, and tells the admin where to point it', function () {
        [$tenant, $device] = admsSetup();
        actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);
        $url = "http://{$tenant->subdomain}.ethr.test/api/v1/devices";

        test()->postJson($url, [
            'name' => 'Gate',
            'adapter_type' => 'zkteco_adms',
            'branch_public_id' => $device->branch->public_id,
            'connection_config' => ['mode' => 'adms'],
        ])->assertUnprocessable()->assertJsonValidationErrors('serial_number');

        test()->postJson($url, [
            'name' => 'Gate',
            'adapter_type' => 'zkteco_adms',
            'serial_number' => 'CQZ7232460002',
            'branch_public_id' => $device->branch->public_id,
            'connection_config' => ['mode' => 'adms'],
            'webhook_ip_allowlist' => ['196.188.0.0/16'],
        ])->assertCreated()
            ->assertJsonPath('adms.server', parse_url((string) config('app.url'), PHP_URL_HOST))
            ->assertJsonPath('accepts_commands', true);
    });
});

describe('on the organisation\'s own address', function () {
    beforeEach(fn () => config(['app.domain' => 'ethr.test', 'tenancy.subdomains' => true]));

    function admsAt(string $host): TestResponse
    {
        return test()->call('GET', "http://{$host}/iclock/cdata?SN=".ADMS_SN);
    }

    it('admits the terminal only when it calls the organisation\'s own subdomain', function () {
        [$tenant] = admsSetup();
        $other = createTenant();

        admsAt("{$tenant->subdomain}.ethr.test")->assertOk();
        admsAt('ethr.test')->assertStatus(401);
        admsAt("{$other->subdomain}.ethr.test")->assertStatus(401);
    });

    it('admits it on the organisation\'s verified custom domain, and not on a pending one', function () {
        [$tenant] = admsSetup();
        $tenant->forceFill(['custom_domain' => 'hr.acme.test', 'custom_domain_verified_at' => now()])->save();

        admsAt('hr.acme.test')->assertOk();

        $tenant->forceFill(['custom_domain_verified_at' => null])->save();
        admsAt('hr.acme.test')->assertStatus(401);
    });

    it('shows the refused address only for a terminal that called the organisation\'s own address', function () {
        [$tenant, $device] = admsSetup(['webhook_ip_allowlist' => ['10.0.0.1']]);

        admsAt('ethr.test')->assertStatus(401);
        expect(AdmsDeviceResolver::lastRejection($device))->toBeNull();

        admsAt("{$tenant->subdomain}.ethr.test")->assertStatus(401);
        expect(AdmsDeviceResolver::lastRejection($device)['ip'] ?? null)->toBe('127.0.0.1');
    });

    it('tells the admin to enter the organisation\'s own address on the terminal', function () {
        [$tenant, $device] = admsSetup();
        actingAsUser(['role' => UserRole::TENANT_ADMIN], $tenant);

        test()->getJson("http://{$tenant->subdomain}.ethr.test/api/v1/devices/{$device->public_id}")
            ->assertOk()
            ->assertJsonPath('adms.server', "{$tenant->subdomain}.ethr.test");
    });
});

// A-Z review D-07 (2026-11-04). Every failure to store a punch was swallowed
// and the terminal told "OK", so it deleted punches nobody had stored. A
// database failure is now answered 503, which the terminal retries (punches
// already stored dedupe on their key); a refusal is still acknowledged, and
// any other error is reported and skipped so one bad punch cannot block the
// terminal's queue for good.
it('stores a punch before the engine runs, so a database failure there never loses it', function () {
    Queue::fake();
    [, , $employee] = admsSetup();

    // The engine's work is the queue's now (ProcessDeviceInboundPunchesJob);
    // a failure there leaves the row pending and is retried (HikvisionInboxTest).
    adms('POST', 'cdata', '1042	2026-10-14 08:01:22	0	1	0	0	0
', ['table' => 'ATTLOG'])
        ->assertOk()->assertSeeText('OK: 1');

    expect(DeviceInboundPunch::withoutGlobalScopes()->whereNull('processed_at')->count())->toBe(1)
        ->and(AttendanceRecord::where('employee_id', $employee->id)->exists())->toBeFalse();
});

it('acknowledges a punch it refuses, and reports and skips one that fails otherwise', function () {
    Exceptions::fake();
    [, , $employee] = admsSetup();

    // Dated ahead of the server's clock: refused, never stored, never retried.
    adms('POST', 'cdata', "1042\t2026-10-14 19:30:00\t0\t1\t0\t0\t0\n", ['table' => 'ATTLOG'])
        ->assertOk()->assertSeeText('OK: 1');

    AttendanceRecord::creating(function () {
        throw new RuntimeException('Unexpected');
    });
    adms('POST', 'cdata', "1042\t2026-10-14 08:01:22\t0\t1\t0\t0\t0\n", ['table' => 'ATTLOG'])
        ->assertOk()->assertSeeText('OK: 1');

    Exceptions::assertReported(RuntimeException::class);
    expect(AttendanceRecord::where('employee_id', $employee->id)->exists())->toBeFalse();
});

// A-Z review D-06 (2026-11-04). The break buttons were sent as a check-out and
// a check-in: the break-out closed the morning's record as an early leave,
// and the break-in opened a second record, rated late against the shift's
// start and logged as a conflict. A break is now noted on the day's record,
// which it never opens or closes.
it('notes a break on the day\'s record instead of closing it and opening another', function () {
    [, , $employee] = admsSetup();
    $day = "1042\t2026-10-14 08:25:00\t0\t1\t0\t0\t0\n"
        ."1042\t2026-10-14 12:30:00\t2\t1\t0\t0\t0\n"
        ."1042\t2026-10-14 13:30:00\t3\t1\t0\t0\t0\n"
        ."1042\t2026-10-14 17:35:00\t1\t1\t0\t0\t0\n";

    adms('POST', 'cdata', $day, ['table' => 'ATTLOG'])->assertOk();
    // A terminal resends a batch it was not sure we took.
    adms('POST', 'cdata', $day, ['table' => 'ATTLOG'])->assertOk();

    $record = AttendanceRecord::where('employee_id', $employee->id)->sole();
    expect($record->check_in->setTimezone('Africa/Addis_Ababa')->format('H:i'))->toBe('08:25')
        ->and($record->check_out->setTimezone('Africa/Addis_Ababa')->format('H:i'))->toBe('17:35')
        ->and(collect($record->metadata['breaks'] ?? [])->pluck('type')->all())->toBe(['out', 'in'])
        ->and(AttendanceConflict::withoutGlobalScopes()->where('employee_id', $employee->id)->exists())->toBeFalse();
});

it('keeps a break punch made with no record open as an ordinary punch', function () {
    [, , $employee] = admsSetup();

    adms('POST', 'cdata', "1042\t2026-10-14 13:30:00\t3\t1\t0\t0\t0\n", ['table' => 'ATTLOG'])->assertOk();

    expect(AttendanceRecord::where('employee_id', $employee->id)->sole()->check_in->setTimezone('Africa/Addis_Ababa')->format('H:i'))
        ->toBe('13:30');
});
