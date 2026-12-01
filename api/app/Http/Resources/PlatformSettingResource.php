<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\PlatformSetting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PlatformSetting
 */
class PlatformSettingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'bank_name' => $this->bank_name,
            'bank_code' => $this->bank_code,
            'bank_account_number' => $this->bank_account_number,
            'bank_account_name' => $this->bank_account_name,
            'payment_instructions' => $this->payment_instructions,
            'payment_instructions_am' => $this->payment_instructions_am,
            'payment_instructions_om' => $this->payment_instructions_om,
            'is_configured' => $this->hasPaymentDetails(),
            'seller_legal_name' => $this->seller_legal_name,
            'seller_tin' => $this->seller_tin,
            'seller_vat_number' => $this->seller_vat_number,
            'charges_vat' => filled($this->seller_vat_number),

            'platform_name' => $this->platform_name,
            'platform_name_am' => $this->platform_name_am,
            'platform_name_om' => $this->platform_name_om,
            'tagline' => $this->tagline,
            'tagline_am' => $this->tagline_am,
            'tagline_om' => $this->tagline_om,
            'logo_url' => $this->logo_url,
            'contact_email' => $this->contact_email,
            'contact_phone' => $this->contact_phone,
            'office_address' => $this->office_address,
            'office_address_am' => $this->office_address_am,
            'office_address_om' => $this->office_address_om,
            'social_linkedin' => $this->social_linkedin,
            'social_x' => $this->social_x,
            'social_facebook' => $this->social_facebook,
            'metric_organisations' => $this->metric_organisations,
            'metric_employees' => $this->metric_employees,
            'metric_uptime_note' => $this->metric_uptime_note,
            'metric_uptime_note_am' => $this->metric_uptime_note_am,
            'metric_uptime_note_om' => $this->metric_uptime_note_om,
            'testimonial_quote' => $this->testimonial_quote,
            'testimonial_quote_am' => $this->testimonial_quote_am,
            'testimonial_quote_om' => $this->testimonial_quote_om,
            'testimonial_author' => $this->testimonial_author,
            'testimonial_role' => $this->testimonial_role,
            'testimonial_role_am' => $this->testimonial_role_am,
            'testimonial_role_om' => $this->testimonial_role_om,
            'testimonial_organisation' => $this->testimonial_organisation,
            // Published here and not by SiteContentResource: the operator has to
            // see and edit the consent date, a visitor has no use for it, and
            // this endpoint is behind admin.manage while that one is open.
            'testimonial_consented_on' => $this->testimonial_consented_on,
            'has_published_metrics' => $this->hasPublishedMetrics(),
            'google_maps_key' => $this->google_maps_key,
            'product_mark_enabled' => (bool) $this->product_mark_enabled,
            'product_mark_label' => $this->product_mark_label,
            'product_mark_label_am' => $this->product_mark_label_am,
            'product_mark_label_om' => $this->product_mark_label_om,
            'product_mark_url' => $this->product_mark_url,

            'updated_at' => $this->updated_at,
        ];
    }
}
