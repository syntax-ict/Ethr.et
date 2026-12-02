<?php

declare(strict_types=1);

use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Services\Admin\PlatformAnalyticsService;
use App\Services\Billing\BillingService;
use App\Support\ReaderDates;

/**
 * VAT on ETHR's invoices.
 *
 * Syntax Technology, which sells ETHR, is VAT-registered, and ETHR's prices
 * exclude VAT (owner, 2026-12-01; docs/legal/LEGAL-REGISTRATION-REGISTER.md
 * L29, L30). An invoice adds 15% VAT once the platform settings carry the
 * seller's VAT registration number, and none before. It names the seller with
 * its TIN and VAT number. It keeps them as they were when it was issued, so
 * editing the settings later does not rewrite it.
 */
function vatSeller(array $overrides = []): void
{
    PlatformSetting::current()->update(array_merge([
        'seller_legal_name' => 'Syntax Technology',
        'seller_tin' => '0000000001',
        'seller_vat_number' => '00000000002',
    ], $overrides));
}

function payingSubscription(int $priceCents = 250000): Subscription
{
    $tenant = createTenant(['status' => TenantStatus::ACTIVE]);
    $plan = Plan::factory()->create(['price_cents' => $priceCents]);

    return Subscription::factory()->create([
        'tenant_id' => $tenant->id,
        'plan_id' => $plan->id,
        'price_cents' => $priceCents,
        'status' => SubscriptionStatus::ACTIVE,
    ]);
}

describe('the monthly invoice', function () {
    it('adds 15% VAT to a price that excludes it, and names the seller', function () {
        vatSeller();
        $subscription = payingSubscription(250000);

        $invoice = app(BillingService::class)->generateMonthlyInvoice($subscription->tenant);

        expect($invoice->amount_cents)->toBe(250000)
            ->and($invoice->tax_cents)->toBe(37500)
            ->and($invoice->total_cents)->toBe(287500)
            ->and($invoice->seller)->toBe([
                'legal_name' => 'Syntax Technology',
                'tin' => '0000000001',
                'vat_number' => '00000000002',
                'vat_rate_bps' => 1500,
            ]);
    });

    it('charges no VAT until a VAT registration number is entered', function () {
        vatSeller(['seller_vat_number' => null]);
        $subscription = payingSubscription(250000);

        $invoice = app(BillingService::class)->generateMonthlyInvoice($subscription->tenant);

        expect($invoice->tax_cents)->toBe(0)
            ->and($invoice->total_cents)->toBe(250000)
            ->and($invoice->seller['vat_rate_bps'])->toBe(0);
    });

    it('charges no VAT and names no seller when nothing is configured', function () {
        $subscription = payingSubscription(250000);

        $invoice = app(BillingService::class)->generateMonthlyInvoice($subscription->tenant);

        expect($invoice->tax_cents)->toBe(0)
            ->and($invoice->total_cents)->toBe(250000)
            ->and($invoice->seller)->toBeNull();
    });

    it('rounds VAT to the nearest cent, half up', function () {
        // 15% of 0.03 ETB is 0.45 of a cent, which rounds down; of 0.10 ETB, 1.5, which rounds up.
        expect(BillingService::taxed(3)['tax_cents'])->toBe(0);

        vatSeller();
        expect(BillingService::taxed(3)['tax_cents'])->toBe(0)
            ->and(BillingService::taxed(10)['tax_cents'])->toBe(2)
            ->and(BillingService::taxed(99999)['total_cents'])->toBe(99999 + 15000);
    });

    it('keeps the seller and the rate it was issued with when the settings change', function () {
        vatSeller();
        $subscription = payingSubscription(250000);
        $invoice = app(BillingService::class)->generateMonthlyInvoice($subscription->tenant);

        vatSeller(['seller_legal_name' => 'Someone Else', 'seller_vat_number' => null]);

        $stored = Invoice::withoutGlobalScopes()->findOrFail($invoice->id);
        expect($stored->seller['legal_name'])->toBe('Syntax Technology')
            ->and($stored->tax_cents)->toBe(37500);
    });
});

describe('the plan change invoice', function () {
    it('adds VAT to the rest of the period as well', function () {
        vatSeller();
        $subscription = payingSubscription(100000);
        $bigger = Plan::factory()->create(['price_cents' => 300000]);

        app(BillingService::class)->changePlan($subscription->tenant, $bigger);

        $proration = Invoice::withoutGlobalScopes()->where('tenant_id', $subscription->tenant_id)->sole();
        expect($proration->amount_cents)->toBeGreaterThan(0)
            ->and($proration->tax_cents)->toBe(intdiv($proration->amount_cents * 1500 + 5000, 10000))
            ->and($proration->total_cents)->toBe($proration->amount_cents + $proration->tax_cents)
            ->and($proration->seller['vat_number'])->toBe('00000000002');
    });
});

describe('the receipt', function () {
    it('shows the seller, its TIN and VAT number, the subtotal, the VAT and the total', function () {
        vatSeller();
        $subscription = payingSubscription(250000);
        $invoice = app(BillingService::class)->generateMonthlyInvoice($subscription->tenant);

        $html = view('receipts.invoice', [
            'invoice' => $invoice,
            'tenant' => $subscription->tenant,
            'address' => 'example',
            'line_items' => $invoice->line_items ?? [],
            'dates' => ReaderDates::for(null, 'en'),
        ])->render();

        expect($html)->toContain('Syntax Technology')
            ->toContain('TIN: 0000000001')
            ->toContain('VAT Reg. No: 00000000002')
            ->toContain('Subtotal (excluding VAT)')
            ->toContain('2,500.00 ETB')
            ->toContain('VAT (15%)')
            ->toContain('375.00 ETB')
            ->toContain('2,875.00 ETB')
            ->toContain('This is a statement of account, not a tax invoice. Syntax Technology issues the VAT invoice from its registered sales system.');
    });

    it('shows no VAT line on an invoice that charged none', function () {
        $subscription = payingSubscription(250000);
        $invoice = app(BillingService::class)->generateMonthlyInvoice($subscription->tenant);

        $html = view('receipts.invoice', [
            'invoice' => $invoice,
            'tenant' => $subscription->tenant,
            'address' => 'example',
            'line_items' => $invoice->line_items ?? [],
            'dates' => ReaderDates::for(null, 'en'),
        ])->render();

        expect($html)->not->toContain('VAT (')
            ->not->toContain('TIN:')
            ->not->toContain('not a tax invoice');
    });
});

describe('the platform settings', function () {
    beforeEach(function () {
        actingAsUser(['role' => UserRole::SUPER_ADMIN, 'mfa_enabled' => true], createTenant());
    });

    it('lets a super admin enter the seller details, audited', function () {
        $this->putJson('/api/v1/admin/platform-settings', [
            'seller_legal_name' => 'Syntax Technology',
            'seller_tin' => '0000000001',
            'seller_vat_number' => '00000000002',
        ])->assertOk()
            ->assertJsonPath('seller_legal_name', 'Syntax Technology')
            ->assertJsonPath('seller_tin', '0000000001')
            ->assertJsonPath('charges_vat', true);

        $audit = AuditLog::withoutGlobalScopes()->where('action', 'platform.settings.updated')->latest('id')->firstOrFail();
        expect($audit->payload['changes'])->toHaveKeys(['seller_legal_name', 'seller_tin', 'seller_vat_number']);
    });

    it('refuses a TIN that is not ten digits, and a VAT number with letters', function () {
        $this->putJson('/api/v1/admin/platform-settings', [
            'seller_legal_name' => 'Syntax Technology',
            'seller_tin' => '12345',
            'seller_vat_number' => 'VAT-123',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['seller_tin', 'seller_vat_number']);
    });

    it('refuses a VAT number without the legal name and TIN an invoice must show with it', function () {
        $this->putJson('/api/v1/admin/platform-settings', [
            'seller_vat_number' => '00000000002',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['seller_legal_name', 'seller_tin']);
    });
});

describe('the billing page', function () {
    it('says what VAT rate is added to the plan price', function () {
        vatSeller();
        $subscription = payingSubscription(250000);

        expect(app(BillingService::class)->dashboard($subscription->tenant)['vat_rate_bps'])->toBe(1500);

        vatSeller(['seller_vat_number' => null]);
        expect(app(BillingService::class)->dashboard($subscription->tenant)['vat_rate_bps'])->toBe(0);
    });
});

describe('the platform revenue figures', function () {
    it('count what was paid before VAT, because VAT is owed to the Ministry and is not revenue', function () {
        Invoice::factory()->paid()->create([
            'tenant_id' => createTenant()->id,
            'amount_cents' => 100000,
            'tax_cents' => 15000,
            'total_cents' => 115000,
        ]);

        $revenue = app(PlatformAnalyticsService::class)->revenue();

        expect($revenue['collected_this_month_cents'])->toBe(100000)
            ->and(end($revenue['monthly_trend'])['revenue_cents'])->toBe(100000);
    });
});
