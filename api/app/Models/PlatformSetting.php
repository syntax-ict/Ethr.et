<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Singleton row of platform-wide settings, managed by the super admin.
 *
 * Global by design — no tenant scope. See the migration for why, and
 * TenantIsolationTest::GLOBAL_MODELS for the allow-list entry that makes it
 * a reviewed decision.
 *
 * @property string|null $bank_code
 */
class PlatformSetting extends Model
{
    use HasPublicId;

    /**
     * Ethiopia's standard VAT rate, 15%, in basis points. Proclamation No.
     * 1341/2024 (class 2: docs/legal/LEGAL-REGISTRATION-REGISTER.md L30).
     */
    public const VAT_RATE_BPS = 1500;

    protected $fillable = [
        'bank_name',
        'bank_code',
        'bank_account_number',
        'bank_account_name',
        'payment_instructions',
        'payment_instructions_am',
        'payment_instructions_om',
        'platform_name',
        'platform_name_am',
        'platform_name_om',
        'tagline',
        'tagline_am',
        'tagline_om',
        'logo_url',
        'contact_email',
        'contact_phone',
        'office_address',
        'office_address_am',
        'office_address_om',
        'social_linkedin',
        'social_x',
        'social_facebook',
        'metric_organisations',
        'metric_employees',
        'metric_uptime_note',
        'metric_uptime_note_am',
        'metric_uptime_note_om',
        'testimonial_quote',
        'testimonial_quote_am',
        'testimonial_quote_om',
        'testimonial_author',
        'testimonial_role',
        'testimonial_role_am',
        'testimonial_role_om',
        'testimonial_organisation',
        'testimonial_consented_on',
        'google_maps_key',
        'product_mark_enabled',
        'product_mark_label',
        'product_mark_label_am',
        'product_mark_label_om',
        'product_mark_url',
        'seller_legal_name',
        'seller_tin',
        'seller_vat_number',
    ];

    protected $hidden = [
        'id',
    ];

    /**
     * Mirrors the column default. `current()` creates the row on first read,
     * and a model that was just inserted holds only what it was given, so
     * without this the first response would report the mark as null rather
     * than on.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'product_mark_enabled' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'product_mark_enabled' => 'boolean',
        ];
    }

    /**
     * Cache key for the public site content.
     *
     * The first cache on this model, so it also sets the pattern. A fixed key
     * and an integer-second TTL, invalidated from the model's own `saved` hook
     * rather than from each writer — matching Tenant.php, and for the same
     * reason: any code path that writes this row invalidates it, including a
     * tinker session or a future admin screen nobody has written yet.
     *
     * Never Cache::tags(): Redis was removed for the shared-hosting target, and
     * the file and database stores do not support tagging.
     */
    public const PUBLIC_CACHE_KEY = 'platform.site_content';

    /** Seconds. Long enough to matter on a marketing page, short enough that an
     * operator editing contact details does not file a bug about it. */
    public const PUBLIC_CACHE_TTL = 300;

    protected static function booted(): void
    {
        // Covers update(), save(), firstOrCreate() and anything else that
        // persists the row. Forgetting rather than re-warming: the next public
        // request pays for one query, which is cheaper than being wrong.
        static::saved(function (): void {
            Cache::forget(self::PUBLIC_CACHE_KEY);
        });
    }

    /**
     * The one row, created on first read so callers never handle a null.
     */
    public static function current(): self
    {
        return static::query()->firstOrCreate([]);
    }

    /**
     * True once an operator has filled in enough for a tenant to actually pay.
     *
     * The billing page uses this to distinguish "not configured yet" from a
     * configured account — showing half-empty payment fields on the screen that
     * tells customers where to send money is worse than showing none.
     */
    /**
     * Who sells ETHR, as an invoice must name it: the legal name, TIN and VAT
     * registration number, and the VAT rate charged. Null until a legal name is
     * entered. The rate is zero until a VAT registration number is: a seller
     * that is not VAT-registered must not charge VAT.
     *
     * @return array{legal_name: string, tin: string|null, vat_number: string|null, vat_rate_bps: int}|null
     */
    public function seller(): ?array
    {
        if (! filled($this->seller_legal_name)) {
            return null;
        }

        $vatNumber = filled($this->seller_vat_number) ? (string) $this->seller_vat_number : null;

        return [
            'legal_name' => (string) $this->seller_legal_name,
            'tin' => filled($this->seller_tin) ? (string) $this->seller_tin : null,
            'vat_number' => $vatNumber,
            'vat_rate_bps' => $vatNumber !== null ? self::VAT_RATE_BPS : 0,
        ];
    }

    public function hasPaymentDetails(): bool
    {
        return filled($this->bank_name)
            && filled($this->bank_account_number)
            && filled($this->bank_account_name);
    }

    /**
     * True once an operator has published a headline figure.
     *
     * The landing page states "500+ organisations", "50,000+ employees" and
     * "99.9% uptime" today, and none of it can be substantiated — there is no
     * production deployment. These columns start null so the metrics band
     * renders nothing at all rather than a number somebody invented, and this
     * is what the page asks before rendering it.
     */
    public function hasPublishedMetrics(): bool
    {
        return $this->metric_organisations !== null
            || $this->metric_employees !== null
            || filled($this->metric_uptime_note);
    }

    /**
     * Whether there is a customer quote that can honestly be published.
     *
     * All three parts or none. A quote with no name is an anonymous claim, a
     * quote with no consent date is one nobody can show a customer agreed to,
     * and either of those is how the invented testimonial this replaces would
     * come back — half-filled by someone in a hurry and rendered anyway.
     *
     * `testimonial_consented_on` is deliberately not cast to a date. Nothing
     * here does date arithmetic on it — it is read as a string by the admin
     * form's <input type="date">, which wants exactly the YYYY-MM-DD the column
     * already returns — and a cast is what makes Larastan resolve a property to
     * its raw backing type and report comparisons against it as always-false.
     * Not adding one avoids that trap rather than working around it.
     */
    public function hasPublishedTestimonial(): bool
    {
        return filled($this->testimonial_quote)
            && filled($this->testimonial_author)
            && filled($this->testimonial_consented_on);
    }
}
