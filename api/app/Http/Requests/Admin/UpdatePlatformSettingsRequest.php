<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\PlatformSetting;
use App\Rules\ReferenceCode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdatePlatformSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('admin.manage') ?? false;
    }

    /**
     * Validation is the registry here: there is no key/value store to guard, so
     * what these rules accept is the whole of what an operator can put on the
     * public site.
     *
     * Notes are kept out of the rule array because Scramble turns a comment
     * beside a rule into that field's published API description:
     *
     *   logo_url, social_*  `url:https` rather than `url`. Every consumer
     *                       renders these straight into an <img src> or an
     *                       <a href> on an HTTPS page, so an http:// value is
     *                       a mixed-content warning at best and a blocked
     *                       image at worst. The CSP already allows
     *                       `img-src https:`.
     *   metric_*            Nullable with no default. "No figure published"
     *                       and "zero customers" are different statements, and
     *                       these columns exist so the first one is
     *                       expressible — the landing page's "500+
     *                       organisations" is currently neither.
     *   metric_uptime_note  Free text, not a percentage. The honest answer is
     *                       that no SLA exists, which the terms page already
     *                       says; a number column invites 99.9 back.
     *   testimonial_*       `required_with:testimonial_quote` on the author and
     *                       the consent date is the rule that matters. The page
     *                       used to carry an invented quote from a person who
     *                       does not exist; a quote nobody is named for is an
     *                       anonymous claim, and one with no recorded consent
     *                       cannot be shown to have been given. Entering a
     *                       quote alone is now a validation error rather than a
     *                       half-filled draft that renders. `before_or_equal:
     *                       today` because consent given in the future is not
     *                       consent.
     *
     *                       Those two carry no `sometimes`, unlike every other
     *                       field here, and that is not an oversight.
     *                       `sometimes` means "validate only when the key is
     *                       present", which silently cancels the
     *                       `required_with` beside it — the rule that exists
     *                       precisely to fire when the field is missing. With
     *                       both, a payload carrying a quote and nothing else
     *                       returned 200. Absence is still safe without it:
     *                       `required_with` fires only when
     *                       `testimonial_quote` is present, and an absent key
     *                       never reaches `validated()`, so updating some
     *                       unrelated field cannot blank these.
     *   product_mark_*      The sidebar's "Powered by ETHR" mark in every
     *                       organisation. A blank label or link is stored as
     *                       null and means the built-in wording and the public
     *                       site, not an empty mark. 60 characters because the
     *                       label shares one sidebar row with the collapse
     *                       button; `url:https` for the reason the logo has it.
     *
     * @return array<string, list<string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'bank_name' => ['nullable', 'required_with:bank_code', 'string', 'max:255'],
            'bank_code' => ['nullable', 'string', 'max:60', new ReferenceCode(['bank'])],
            // Ethiopian bank account numbers are digits, commonly written with
            // spaces or dashes for readability. Anything else is a typo on a field
            // that decides where customers send money, so reject it rather than
            // silently storing it.
            'bank_account_number' => ['nullable', 'string', 'max:50', 'regex:/^[0-9][0-9 \-]*[0-9]$/'],
            'bank_account_name' => ['nullable', 'string', 'max:255'],
            'seller_legal_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'seller_tin' => ['sometimes', 'nullable', 'string', 'regex:/^[0-9]{10}$/'],
            'seller_vat_number' => ['sometimes', 'nullable', 'string', 'regex:/^[0-9]{8,15}$/'],
            'payment_instructions' => ['nullable', 'string', 'max:2000'],
            'payment_instructions_am' => ['nullable', 'string', 'max:2000'],
            'payment_instructions_om' => ['nullable', 'string', 'max:2000'],

            'platform_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'platform_name_am' => ['sometimes', 'nullable', 'string', 'max:255'],
            'platform_name_om' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tagline' => ['sometimes', 'nullable', 'string', 'max:300'],
            'tagline_am' => ['sometimes', 'nullable', 'string', 'max:300'],
            'tagline_om' => ['sometimes', 'nullable', 'string', 'max:300'],

            'logo_url' => ['sometimes', 'nullable', 'url:https', 'max:500'],

            'contact_email' => ['sometimes', 'nullable', 'email:rfc', 'max:255'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'office_address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'office_address_am' => ['sometimes', 'nullable', 'string', 'max:500'],
            'office_address_om' => ['sometimes', 'nullable', 'string', 'max:500'],

            'social_linkedin' => ['sometimes', 'nullable', 'url:https', 'max:500'],
            'social_x' => ['sometimes', 'nullable', 'url:https', 'max:500'],
            'social_facebook' => ['sometimes', 'nullable', 'url:https', 'max:500'],

            'metric_organisations' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000'],
            'metric_employees' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000000'],
            'metric_uptime_note' => ['sometimes', 'nullable', 'string', 'max:200'],
            'metric_uptime_note_am' => ['sometimes', 'nullable', 'string', 'max:200'],
            'metric_uptime_note_om' => ['sometimes', 'nullable', 'string', 'max:200'],

            'testimonial_quote' => ['sometimes', 'nullable', 'string', 'max:500'],
            'testimonial_quote_am' => ['sometimes', 'nullable', 'string', 'max:500'],
            'testimonial_quote_om' => ['sometimes', 'nullable', 'string', 'max:500'],
            'testimonial_author' => ['nullable', 'required_with:testimonial_quote', 'string', 'max:120'],
            'testimonial_role' => ['sometimes', 'nullable', 'string', 'max:150'],
            'testimonial_role_am' => ['sometimes', 'nullable', 'string', 'max:150'],
            'testimonial_role_om' => ['sometimes', 'nullable', 'string', 'max:150'],
            'testimonial_organisation' => ['sometimes', 'nullable', 'string', 'max:150'],
            'testimonial_consented_on' => ['nullable', 'required_with:testimonial_quote', 'date', 'before_or_equal:today'],
            'google_maps_key' => ['sometimes', 'nullable', 'string', 'max:120', 'regex:/^AIza[0-9A-Za-z_\-]{30,}$/'],

            'product_mark_enabled' => ['sometimes', 'boolean'],
            'product_mark_label' => ['sometimes', 'nullable', 'string', 'max:60'],
            'product_mark_label_am' => ['sometimes', 'nullable', 'string', 'max:60'],
            'product_mark_label_om' => ['sometimes', 'nullable', 'string', 'max:60'],
            'product_mark_url' => ['sometimes', 'nullable', 'url:https', 'max:500'],
        ];
    }

    /**
     * A VAT registration number charges VAT on every invoice from then on, and an
     * invoice that charges VAT must name the seller and its TIN. So once a VAT
     * number is held, after this request, the legal name and TIN must be held
     * too: sent with it, or already saved. Checked against the saved values,
     * because each field is `sometimes` and may be absent from the request.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $saved = PlatformSetting::current();
            $value = fn (string $key): mixed => $this->exists($key) ? $this->input($key) : $saved->getAttribute($key);

            if (! filled($value('seller_vat_number'))) {
                return;
            }

            foreach (['seller_legal_name', 'seller_tin'] as $key) {
                if (! filled($value($key)) && ! $validator->errors()->has($key)) {
                    $validator->errors()->add($key, __('validation.required_with', [
                        'attribute' => str_replace('_', ' ', $key),
                        'values' => 'seller vat number',
                    ]));
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'bank_account_number.regex' => __('validation.custom.bank_account_number.digits'),
            'seller_tin.regex' => __('validation.custom.seller_tin.digits'),
            'seller_vat_number.regex' => __('validation.custom.seller_vat_number.digits'),
        ];
    }
}
