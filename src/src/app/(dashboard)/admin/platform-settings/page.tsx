"use client";

import { useId, useState } from "react";
import { Globe, Landmark, PanelLeft, ReceiptText, Save } from "lucide-react";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import { Switch } from "@/components/ui/switch";
import { EthrLogoTile } from "@/components/shared/ethr-logo";
import { DualCalendarDateInput } from "@/components/shared/dual-calendar-date-input";
import { ReferenceSelect } from "@/components/shared/reference-select";
import { pickLocalised } from "@/features/marketing/site-content";
import { SITE_URL } from "@/lib/site-url";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { Skeleton } from "@/components/ui/skeleton";
import { RoleGate } from "@/components/shared/role-gate";
import { QueryBoundary } from "@/components/patterns/QueryBoundary";
import { FormField } from "@/components/patterns/FormField";
import { HowItWorks } from "@/components/patterns/SettingRow";
import {
  usePlatformSettings,
  useUpdatePlatformSettings,
  type PlatformSettings,
} from "@/features/admin/api";
import { useT } from "@/lib/i18n/useT";
import { apiErrorMessage } from "@/lib/api/error-message";

/**
 * Super-admin editor for the bank account tenants pay ETHR into.
 *
 * These three fields are rendered verbatim on every tenant's billing page, so a
 * typo here silently sends customer payments somewhere else. That is why the
 * backend audits every change and validates the account number shape, and why
 * the form makes the blast radius explicit rather than looking like ordinary
 * settings.
 */
export default function PlatformSettingsPage() {
  const query = usePlatformSettings();

  return (
    <RoleGate minRole="super_admin">
      <div className="space-y-6">
        <QueryBoundary
          query={query}
          loading={<Skeleton className="h-96 w-full" />}
          isEmpty={() => false}
        >
          {(settings) => (
            <div className="space-y-6">
              <PaymentForm settings={settings} />
              <SellerForm settings={settings} />
              <SiteContentForm settings={settings} />
              <ProductMarkForm settings={settings} />
            </div>
          )}
        </QueryBoundary>
      </div>
    </RoleGate>
  );
}

/**
 * A form's local state, refreshed from the server only while it holds no
 * unsaved edits.
 *
 * Both forms used to re-seed whenever the query delivered new data, so a save
 * elsewhere would not be overwritten by stale local state. But either form's
 * save is new data for both: saving the payment details re-seeded the public
 * profile too and silently dropped whatever had been typed there and not yet
 * saved — the owner filled in the profile, saved the payment section, saved
 * the profile, and found one field stored (production, 2026-10-12). Adjusting
 * state during render rather than in an effect avoids an extra commit — see
 * https://react.dev/learn/you-might-not-need-an-effect.
 */
function useSeededForm<T extends Record<string, string>>(
  settings: PlatformSettings,
  seed: (s: PlatformSettings) => T,
) {
  const [form, setForm] = useState(() => seed(settings));
  const [prevSettings, setPrevSettings] = useState(settings);

  if (settings !== prevSettings) {
    setPrevSettings(settings);
    if (sameValues(form, seed(prevSettings))) {
      setForm(seed(settings));
    }
  }

  return [form, setForm] as const;
}

function sameValues(a: Record<string, string>, b: Record<string, string>) {
  const keys = new Set([...Object.keys(a), ...Object.keys(b)]);
  return [...keys].every((key) => a[key] === b[key]);
}

function PaymentForm({ settings }: { settings: PlatformSettings }) {
  const { t } = useT();
  const update = useUpdatePlatformSettings();

  const seed = (s: PlatformSettings) => ({
    bank_name: s.bank_name ?? "",
    bank_code: s.bank_code ?? "",
    bank_account_number: s.bank_account_number ?? "",
    bank_account_name: s.bank_account_name ?? "",
    payment_instructions: s.payment_instructions ?? "",
    payment_instructions_am: s.payment_instructions_am ?? "",
    payment_instructions_om: s.payment_instructions_om ?? "",
  });

  const [form, setForm] = useSeededForm(settings, seed);

  const set = (key: keyof typeof form) => (value: string) =>
    setForm((prev) => ({ ...prev, [key]: value }));

  // Both textareas rendered a <Label> that was never associated with them (no
  // htmlFor/id pair), so screen readers announced two unlabelled text boxes.
  // The Input fields above escaped the same bug only because a placeholder
  // acts as a last-resort accessible name — see the Field helper below.
  const bankId = useId();
  const instructionsEnId = useId();
  const instructionsAmId = useId();
  const instructionsOmId = useId();

  function save() {
    update.mutate(form, {
      onSuccess: () =>
        toast.success(t("platform_settings.saved", "Payment details updated")),
      onError: (err) =>
        toast.error(
          apiErrorMessage(
            err,
            t("platform_settings.save_failed", "Could not save changes"),
          ),
        ),
    });
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2 text-base">
          <Landmark className="h-4 w-4 text-status-info" />
          {t("platform_settings.bank_account", "Bank Account")}
        </CardTitle>
        <p className="text-sm text-muted-foreground">
          {t(
            "platform_settings.bank_account_desc",
            "Shown to every tenant as the destination for subscription payments. Changes are recorded in the audit log.",
          )}
        </p>
      </CardHeader>
      <CardContent className="space-y-4">
        <div className="grid gap-4 sm:grid-cols-3">
          <div className="space-y-1.5">
            <Label className="text-xs" htmlFor={bankId}>
              {t("billing.bank", "Bank")}
            </Label>
            <ReferenceSelect
              id={bankId}
              kind="bank"
              value={{
                code: form.bank_code || null,
                text: form.bank_name,
              }}
              onChange={(next) =>
                setForm((prev) => ({
                  ...prev,
                  bank_name: next.text,
                  bank_code: next.code ?? "",
                }))
              }
            />
          </div>
          <TextField
            label={t("billing.account_number", "Account Number")}
            value={form.bank_account_number}
            onChange={set("bank_account_number")}
            placeholder="1000 0000 0000 00"
            mono
          />
          <TextField
            label={t("billing.account_name", "Account Name")}
            value={form.bank_account_name}
            onChange={set("bank_account_name")}
            placeholder="ETHR Technologies PLC"
          />
        </div>

        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <div className="space-y-1.5">
            <Label className="text-xs" htmlFor={instructionsEnId}>
              {t("platform_settings.instructions_en", "Instructions (English)")}
            </Label>
            <Textarea
              id={instructionsEnId}
              rows={3}
              value={form.payment_instructions}
              onChange={(e) => set("payment_instructions")(e.target.value)}
            />
          </div>
          <div className="space-y-1.5">
            <Label className="text-xs" htmlFor={instructionsAmId}>
              {t("platform_settings.instructions_am", "Instructions (Amharic)")}
            </Label>
            <Textarea
              id={instructionsAmId}
              rows={3}
              value={form.payment_instructions_am}
              onChange={(e) => set("payment_instructions_am")(e.target.value)}
            />
          </div>
          <div className="space-y-1.5">
            <Label className="text-xs" htmlFor={instructionsOmId}>
              {t(
                "platform_settings.instructions_om",
                "Instructions (Afaan Oromo)",
              )}
            </Label>
            <Textarea
              id={instructionsOmId}
              rows={3}
              value={form.payment_instructions_om}
              onChange={(e) => set("payment_instructions_om")(e.target.value)}
            />
          </div>
        </div>

        <div className="flex items-center justify-between border-t pt-4">
          <p className="text-xs text-muted-foreground">
            {settings.is_configured
              ? t(
                  "platform_settings.visible_to_tenants",
                  "Visible to all tenants",
                )
              : t(
                  "platform_settings.incomplete",
                  "Tenants see no payment details until all three fields are filled.",
                )}
          </p>
          <Button onClick={save} disabled={update.isPending}>
            <Save className="mr-2 h-4 w-4" />
            {t("common.save_changes", "Save Changes")}
          </Button>
        </div>
      </CardContent>
    </Card>
  );
}

/**
 * The seller named on ETHR's invoices, for VAT.
 *
 * ETHR's prices exclude VAT. Once a VAT registration number is saved, every new
 * invoice adds VAT at 15% and names the seller with its TIN and VAT number; an
 * invoice already issued keeps what it was issued with. Blank fields are sent as
 * null, so clearing the VAT number stops VAT on the next invoice.
 */
function SellerForm({ settings }: { settings: PlatformSettings }) {
  const { t } = useT();
  const update = useUpdatePlatformSettings();

  const seed = (s: PlatformSettings) => ({
    seller_legal_name: s.seller_legal_name ?? "",
    seller_tin: s.seller_tin ?? "",
    seller_vat_number: s.seller_vat_number ?? "",
  });

  const [form, setForm] = useSeededForm(settings, seed);

  const set = (key: keyof typeof form) => (value: string) =>
    setForm((prev) => ({ ...prev, [key]: value }));

  function save() {
    update.mutate(
      {
        seller_legal_name: form.seller_legal_name.trim() || null,
        seller_tin: form.seller_tin.trim() || null,
        seller_vat_number: form.seller_vat_number.trim() || null,
      },
      {
        onSuccess: () =>
          toast.success(
            t("platform_settings.seller_saved", "Invoice seller updated"),
          ),
        onError: (err) =>
          toast.error(
            apiErrorMessage(
              err,
              t("platform_settings.save_failed", "Could not save changes"),
            ),
          ),
      },
    );
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2 text-base">
          <ReceiptText className="h-4 w-4 text-status-info" />
          {t("platform_settings.seller_title", "Seller on invoices")}
        </CardTitle>
        <p className="text-sm text-muted-foreground">
          {t(
            "platform_settings.seller_desc",
            "The business that sells ETHR, as its invoices name it. Prices exclude VAT: once a VAT registration number is saved, every new invoice adds VAT at 15%. Invoices already issued keep the details they were issued with. Changes are recorded in the audit log.",
          )}
        </p>
      </CardHeader>
      <CardContent className="space-y-4">
        <div className="grid gap-4 sm:grid-cols-3">
          <TextField
            label={t("platform_settings.seller_legal_name", "Legal name")}
            value={form.seller_legal_name}
            onChange={set("seller_legal_name")}
          />
          <TextField
            label={t("platform_settings.seller_tin", "TIN")}
            value={form.seller_tin}
            onChange={set("seller_tin")}
            placeholder="0000000000"
            mono
          />
          <TextField
            label={t(
              "platform_settings.seller_vat_number",
              "VAT registration number",
            )}
            value={form.seller_vat_number}
            onChange={set("seller_vat_number")}
            mono
          />
        </div>

        <div className="flex items-center justify-between border-t pt-4">
          <p className="text-xs text-muted-foreground">
            {settings.charges_vat
              ? t(
                  "platform_settings.seller_charges_vat",
                  "New invoices add VAT at 15%.",
                )
              : t(
                  "platform_settings.seller_no_vat",
                  "No VAT is added until a VAT registration number is saved.",
                )}
          </p>
          <Button onClick={save} disabled={update.isPending}>
            <Save className="mr-2 h-4 w-4" />
            {t("common.save_changes", "Save Changes")}
          </Button>
        </div>
      </CardContent>
    </Card>
  );
}

/**
 * The facts the public marketing site states about ETHR.
 *
 * Same row, same permission and same audit entry as the bank details above —
 * these are columns on `platform_settings` rather than a new table precisely so
 * they inherit all of it.
 *
 * The metric fields are the reason this card exists in the shape it does. The
 * landing page claims "500+ organisations" and "99.9% uptime" and nothing can
 * substantiate either; leaving these blank now renders no badge at all, which
 * is the honest state rather than a missing feature.
 */
function SiteContentForm({ settings }: { settings: PlatformSettings }) {
  const { t } = useT();
  const update = useUpdatePlatformSettings();

  const seed = (s: PlatformSettings) => ({
    platform_name: s.platform_name ?? "",
    platform_name_am: s.platform_name_am ?? "",
    platform_name_om: s.platform_name_om ?? "",
    tagline: s.tagline ?? "",
    tagline_am: s.tagline_am ?? "",
    tagline_om: s.tagline_om ?? "",
    logo_url: s.logo_url ?? "",
    contact_email: s.contact_email ?? "",
    contact_phone: s.contact_phone ?? "",
    office_address: s.office_address ?? "",
    office_address_am: s.office_address_am ?? "",
    office_address_om: s.office_address_om ?? "",
    social_linkedin: s.social_linkedin ?? "",
    social_x: s.social_x ?? "",
    social_facebook: s.social_facebook ?? "",
    metric_organisations:
      s.metric_organisations === null ? "" : String(s.metric_organisations),
    metric_employees:
      s.metric_employees === null ? "" : String(s.metric_employees),
    metric_uptime_note: s.metric_uptime_note ?? "",
    metric_uptime_note_am: s.metric_uptime_note_am ?? "",
    metric_uptime_note_om: s.metric_uptime_note_om ?? "",
    testimonial_quote: s.testimonial_quote ?? "",
    testimonial_quote_am: s.testimonial_quote_am ?? "",
    testimonial_quote_om: s.testimonial_quote_om ?? "",
    testimonial_author: s.testimonial_author ?? "",
    testimonial_role: s.testimonial_role ?? "",
    testimonial_role_am: s.testimonial_role_am ?? "",
    testimonial_role_om: s.testimonial_role_om ?? "",
    testimonial_organisation: s.testimonial_organisation ?? "",
    testimonial_consented_on: s.testimonial_consented_on ?? "",
    google_maps_key: s.google_maps_key ?? "",
  });

  const [form, setForm] = useSeededForm(settings, seed);

  const set = (key: keyof typeof form) => (value: string) =>
    setForm((prev) => ({ ...prev, [key]: value }));

  /**
   * Blank means "not published", which the API stores as null.
   *
   * Sending "" would fail integer validation, and sending 0 would publish the
   * claim that ETHR has zero customers — a different statement from making no
   * claim at all, and the whole reason these columns are nullable.
   */
  const metric = (raw: string): number | null => {
    const trimmed = raw.trim();
    if (trimmed === "") return null;
    const value = Number(trimmed);
    return Number.isFinite(value) && value >= 0 ? Math.round(value) : null;
  };

  function save() {
    update.mutate(
      {
        ...form,
        // Empty strings become null so a cleared field is cleared rather than
        // stored as "".
        platform_name: form.platform_name || null,
        platform_name_am: form.platform_name_am || null,
        platform_name_om: form.platform_name_om || null,
        tagline: form.tagline || null,
        tagline_am: form.tagline_am || null,
        tagline_om: form.tagline_om || null,
        logo_url: form.logo_url || null,
        contact_email: form.contact_email || null,
        contact_phone: form.contact_phone || null,
        office_address: form.office_address || null,
        office_address_am: form.office_address_am || null,
        office_address_om: form.office_address_om || null,
        social_linkedin: form.social_linkedin || null,
        social_x: form.social_x || null,
        social_facebook: form.social_facebook || null,
        metric_organisations: metric(form.metric_organisations),
        metric_employees: metric(form.metric_employees),
        metric_uptime_note: form.metric_uptime_note || null,
        metric_uptime_note_am: form.metric_uptime_note_am || null,
        metric_uptime_note_om: form.metric_uptime_note_om || null,
        testimonial_quote: form.testimonial_quote || null,
        testimonial_quote_am: form.testimonial_quote_am || null,
        testimonial_quote_om: form.testimonial_quote_om || null,
        testimonial_author: form.testimonial_author || null,
        testimonial_role: form.testimonial_role || null,
        testimonial_role_am: form.testimonial_role_am || null,
        testimonial_role_om: form.testimonial_role_om || null,
        testimonial_organisation: form.testimonial_organisation || null,
        testimonial_consented_on: form.testimonial_consented_on || null,
        google_maps_key: form.google_maps_key || null,
      },
      {
        onSuccess: () =>
          toast.success(t("site_content.saved", "Public site content updated")),
        onError: (err) =>
          toast.error(
            apiErrorMessage(
              err,
              t("site_content.save_failed", "Could not save the site content"),
            ),
          ),
      },
    );
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2 text-base">
          <Globe className="h-4 w-4 text-status-info" />
          {t("site_content.title", "Public Site")}
        </CardTitle>
        <p className="text-sm text-muted-foreground">
          {t(
            "site_content.description",
            "Contact details, brand and figures shown on the public marketing pages. Changes are recorded in the audit log.",
          )}
        </p>
      </CardHeader>
      <CardContent className="space-y-4">
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <TextField
            label={t("site_content.platform_name", "Name")}
            value={form.platform_name}
            onChange={set("platform_name")}
            placeholder="ETHR"
          />
          <TextField
            label={t("site_content.platform_name_am", "Name (Amharic)")}
            value={form.platform_name_am}
            onChange={set("platform_name_am")}
          />
          <TextField
            label={t("site_content.platform_name_om", "Name (Afaan Oromo)")}
            value={form.platform_name_om}
            onChange={set("platform_name_om")}
          />
          <TextField
            label={t("site_content.tagline", "Tagline")}
            value={form.tagline}
            onChange={set("tagline")}
          />
          <TextField
            label={t("site_content.tagline_am", "Tagline (Amharic)")}
            value={form.tagline_am}
            onChange={set("tagline_am")}
          />
          <TextField
            label={t("site_content.tagline_om", "Tagline (Afaan Oromo)")}
            value={form.tagline_om}
            onChange={set("tagline_om")}
          />
        </div>

        <TextField
          label={t("site_content.logo_url", "Logo URL (https)")}
          value={form.logo_url}
          onChange={set("logo_url")}
          placeholder="https://example.com/logo.png"
        />

        <div className="grid gap-4 sm:grid-cols-2">
          <TextField
            label={t("site_content.contact_email", "Contact email")}
            value={form.contact_email}
            onChange={set("contact_email")}
          />
          <TextField
            label={t("site_content.contact_phone", "Contact phone")}
            value={form.contact_phone}
            onChange={set("contact_phone")}
            placeholder="+251 920 273 166, +251 920 212 200"
          />
          <TextField
            label={t("site_content.office_address", "Office address")}
            value={form.office_address}
            onChange={set("office_address")}
          />
          <TextField
            label={t(
              "site_content.office_address_am",
              "Office address (Amharic)",
            )}
            value={form.office_address_am}
            onChange={set("office_address_am")}
          />
          <TextField
            label={t(
              "site_content.office_address_om",
              "Office address (Afaan Oromo)",
            )}
            value={form.office_address_om}
            onChange={set("office_address_om")}
          />
        </div>

        <div className="grid gap-4 sm:grid-cols-3">
          <TextField
            label={t("site_content.social_linkedin", "LinkedIn URL")}
            value={form.social_linkedin}
            onChange={set("social_linkedin")}
          />
          <TextField
            label={t("site_content.social_x", "X URL")}
            value={form.social_x}
            onChange={set("social_x")}
          />
          <TextField
            label={t("site_content.social_facebook", "Facebook URL")}
            value={form.social_facebook}
            onChange={set("social_facebook")}
          />
        </div>

        <div className="space-y-2">
          <TextField
            label={t(
              "site_content.google_maps_key",
              "Google Maps key (optional)",
            )}
            value={form.google_maps_key}
            onChange={set("google_maps_key")}
          />
          <p className="text-xs text-muted-foreground">
            {t(
              "site_content.google_maps_key_hint",
              "With a Maps JavaScript API key, every map picker offers Google Maps beside OpenStreetMap. Restrict the key to this site's address in Google Cloud. Leave it empty and nothing is sent to Google.",
            )}
          </p>
        </div>

        <div className="rounded-lg border border-border/60 bg-muted/30 p-4">
          <p className="text-xs text-muted-foreground">
            {t(
              "site_content.metrics_note",
              "Leave a figure blank and the site shows nothing in its place. Publish only what you can stand behind.",
            )}
          </p>
          <div className="mt-3 grid gap-4 sm:grid-cols-2">
            <TextField
              label={t("site_content.metric_organisations", "Organisations")}
              value={form.metric_organisations}
              onChange={set("metric_organisations")}
            />
            <TextField
              label={t("site_content.metric_employees", "Employees")}
              value={form.metric_employees}
              onChange={set("metric_employees")}
            />
          </div>
        </div>

        <div className="rounded-lg border border-border/60 bg-muted/30 p-4">
          <p className="text-xs text-muted-foreground">
            {t(
              "site_content.testimonial_note",
              "A quote from a real customer who has agreed to be quoted. The author and the date they agreed are both required. Without them the quote is not published, and the landing page shows nothing in its place.",
            )}
          </p>
          <div className="mt-3 space-y-4">
            <TextField
              label={t("site_content.testimonial_quote", "Quote")}
              value={form.testimonial_quote}
              onChange={set("testimonial_quote")}
            />
            <TextField
              label={t("site_content.testimonial_quote_am", "Quote (Amharic)")}
              value={form.testimonial_quote_am}
              onChange={set("testimonial_quote_am")}
            />
            <TextField
              label={t(
                "site_content.testimonial_quote_om",
                "Quote (Afaan Oromo)",
              )}
              value={form.testimonial_quote_om}
              onChange={set("testimonial_quote_om")}
            />
            <div className="grid gap-4 sm:grid-cols-2">
              <TextField
                label={t("site_content.testimonial_author", "Author")}
                value={form.testimonial_author}
                onChange={set("testimonial_author")}
              />
              <TextField
                label={t(
                  "site_content.testimonial_organisation",
                  "Organisation",
                )}
                value={form.testimonial_organisation}
                onChange={set("testimonial_organisation")}
              />
              <TextField
                label={t("site_content.testimonial_role", "Role")}
                value={form.testimonial_role}
                onChange={set("testimonial_role")}
              />
              <TextField
                label={t("site_content.testimonial_role_am", "Role (Amharic)")}
                value={form.testimonial_role_am}
                onChange={set("testimonial_role_am")}
              />
              <TextField
                label={t(
                  "site_content.testimonial_role_om",
                  "Role (Afaan Oromo)",
                )}
                value={form.testimonial_role_om}
                onChange={set("testimonial_role_om")}
              />
            </div>
            <TextField
              type="date"
              label={t(
                "site_content.testimonial_consented_on",
                "Date they agreed to be quoted",
              )}
              value={form.testimonial_consented_on}
              onChange={set("testimonial_consented_on")}
            />
          </div>
        </div>

        <div className="flex items-center justify-between border-t pt-4">
          <p className="text-xs text-muted-foreground">
            {settings.has_published_metrics
              ? t("site_content.metrics_live", "Figures are live on the site.")
              : t(
                  "site_content.metrics_empty",
                  "No figures published. The site states none.",
                )}
          </p>
          <Button onClick={save} disabled={update.isPending}>
            <Save className="mr-2 h-4 w-4" />
            {t("common.save_changes", "Save Changes")}
          </Button>
        </div>
      </CardContent>
    </Card>
  );
}

/**
 * The "Powered by ETHR" mark at the foot of every organisation's sidebar.
 *
 * The platform's mark inside organisations that do not own it, so it is
 * decided here and nowhere an organisation can reach. Blank wording and a
 * blank link mean the built-in "Powered by ETHR", in the reader's language,
 * and the public site, so an operator who only wants it off never has to type
 * either.
 */
function ProductMarkForm({ settings }: { settings: PlatformSettings }) {
  const { t, locale } = useT();
  const update = useUpdatePlatformSettings();
  const switchId = useId();

  const seed = (s: PlatformSettings) => ({
    // A string, like every other field here, so the unsaved-edits check in
    // useSeededForm compares it the same way. Anything but "off" is on, which
    // is also what a payload from before this column existed means.
    product_mark_enabled: s.product_mark_enabled === false ? "off" : "on",
    product_mark_label: s.product_mark_label ?? "",
    product_mark_label_am: s.product_mark_label_am ?? "",
    product_mark_label_om: s.product_mark_label_om ?? "",
    product_mark_url: s.product_mark_url ?? "",
  });

  const [form, setForm] = useSeededForm(settings, seed);

  const set = (key: keyof typeof form) => (value: string) =>
    setForm((prev) => ({ ...prev, [key]: value }));

  const enabled = form.product_mark_enabled !== "off";
  const defaultLabel = t("auth.powered_by", "Powered by ETHR");
  const previewLabel =
    pickLocalised(
      locale,
      form.product_mark_label_am.trim() || null,
      form.product_mark_label.trim() || null,
      form.product_mark_label_om.trim() || null,
    ) ?? defaultLabel;

  function save() {
    update.mutate(
      {
        product_mark_enabled: enabled,
        product_mark_label: form.product_mark_label.trim() || null,
        product_mark_label_am: form.product_mark_label_am.trim() || null,
        product_mark_label_om: form.product_mark_label_om.trim() || null,
        product_mark_url: form.product_mark_url.trim() || null,
      },
      {
        onSuccess: () =>
          toast.success(
            t("product_mark.saved", "Sidebar product mark updated"),
          ),
        onError: (err) =>
          toast.error(
            apiErrorMessage(
              err,
              t("product_mark.save_failed", "Could not save the product mark"),
            ),
          ),
      },
    );
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2 text-base">
          <PanelLeft className="h-4 w-4 text-status-info" />
          {t("product_mark.title", "Sidebar product mark")}
        </CardTitle>
        <p className="text-sm text-muted-foreground">
          {t(
            "product_mark.description",
            "The ETHR mark at the foot of every organisation's sidebar. Organisations cannot change it.",
          )}
        </p>
        <HowItWorks>
          {t(
            "product_mark.description_details",
            "Changes are recorded in the audit log.",
          )}
        </HowItWorks>
      </CardHeader>
      <CardContent className="space-y-4">
        <div className="flex items-center justify-between gap-4 rounded-lg border border-border/60 p-4">
          <div className="space-y-1">
            <Label htmlFor={switchId} className="text-sm font-medium">
              {t("product_mark.show", "Show the mark")}
            </Label>
            <p className="text-xs text-muted-foreground">
              {enabled
                ? t(
                    "product_mark.shown_hint",
                    "Shown in every organisation, expanded and on the collapsed rail.",
                  )
                : t(
                    "product_mark.hidden_hint",
                    "Hidden in every organisation. The sidebar keeps only its collapse button.",
                  )}
            </p>
          </div>
          <Switch
            id={switchId}
            checked={enabled}
            onCheckedChange={(checked) =>
              set("product_mark_enabled")(checked ? "on" : "off")
            }
          />
        </div>

        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <TextField
            label={t("product_mark.label", "Wording")}
            value={form.product_mark_label}
            onChange={set("product_mark_label")}
            placeholder="Powered by ETHR"
          />
          <TextField
            label={t("product_mark.label_am", "Wording (Amharic)")}
            value={form.product_mark_label_am}
            onChange={set("product_mark_label_am")}
            placeholder="በETHR የሚሰራ"
          />
          <TextField
            label={t("product_mark.label_om", "Wording (Afaan Oromo)")}
            value={form.product_mark_label_om}
            onChange={set("product_mark_label_om")}
          />
        </div>
        <TextField
          label={t("product_mark.url", "Link (https)")}
          value={form.product_mark_url}
          onChange={set("product_mark_url")}
          placeholder={SITE_URL}
        />
        <p className="text-xs text-muted-foreground">
          {t(
            "product_mark.blank_hint",
            "Leave the wording or the link blank to use the standard wording, in the reader's language, and the public site.",
          )}
        </p>

        <div className="space-y-2">
          <p className="text-xs font-medium text-muted-foreground">
            {t("product_mark.preview", "Preview")}
          </p>
          {/* The sidebar's own surface and the same tile, so the operator
              sees the mark as organisations will, not on the console's page
              colour. */}
          <div className="flex items-center gap-3 rounded-lg bg-sidebar p-2 text-sidebar-foreground">
            {enabled ? (
              <>
                <div className="flex h-9 min-w-0 flex-1 items-center gap-2.5 px-2">
                  <EthrLogoTile
                    logoUrl={settings.logo_url}
                    className="h-5 w-5 rounded ring-1 ring-sidebar-foreground/25"
                    small
                  />
                  <span className="min-w-0 flex-1 truncate text-xs font-medium text-sidebar-foreground/75">
                    {previewLabel}
                  </span>
                </div>
                <div className="flex h-9 w-9 shrink-0 items-center justify-center">
                  <EthrLogoTile
                    logoUrl={settings.logo_url}
                    className="h-6 w-6 ring-1 ring-sidebar-foreground/25"
                    small
                  />
                </div>
              </>
            ) : (
              <p className="px-2 py-2.5 text-xs text-sidebar-foreground/75">
                {t(
                  "product_mark.preview_hidden",
                  "No mark. Organisations see only the collapse button here.",
                )}
              </p>
            )}
          </div>
        </div>

        <div className="flex items-center justify-end border-t pt-4">
          <Button onClick={save} disabled={update.isPending}>
            <Save className="mr-2 h-4 w-4" />
            {t("common.save_changes", "Save Changes")}
          </Button>
        </div>
      </CardContent>
    </Card>
  );
}

function TextField({
  label,
  value,
  onChange,
  placeholder,
  mono,
  type,
}: {
  label: string;
  value: string;
  onChange: (v: string) => void;
  placeholder?: string;
  mono?: boolean;
  type?: string;
}) {
  const id = useId();

  return (
    <FormField id={id} label={<span className="text-xs">{label}</span>}>
      {(control) =>
        type === "date" ? (
          <DualCalendarDateInput
            id={control.id}
            value={value}
            onChange={onChange}
          />
        ) : (
          <Input
            {...control}
            type={type}
            value={value}
            onChange={(e) => onChange(e.target.value)}
            placeholder={placeholder}
            className={mono ? "font-mono" : undefined}
          />
        )
      }
    </FormField>
  );
}
