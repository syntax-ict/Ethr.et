import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type { components } from "@/api/generated";
import { apiClient } from "@/api/client";
import { useCurrentUser } from "@/features/auth/api";
import { usePermissions } from "@/lib/hooks/usePermissions";
import type { operations } from "@/api/generated";
import type { PaginatedResponse } from "@/api/types";

/**
 * Every endpoint in this module is super-admin only.
 *
 * `RoleGate` guards the *render*, but hooks are called unconditionally at the
 * top of a component — so a tenant admin who opened `/admin` still fired four
 * privileged requests, collected four 403s in the console, and left four
 * authorisation failures in the server log that look indistinguishable from
 * probing. Gating each query on the caller's role stops the request at the
 * source rather than discarding its rejection.
 */
function useIsSuperAdmin(): boolean {
  return usePermissions().isSuperAdmin;
}

export interface AdminTenant {
  public_id: string;
  name: string;
  subdomain: string;
  custom_domain: string | null;
  /** `pending` until Verify finds its DNS records; only `verified` resolves. */
  custom_domain_status: UpdateTenantDomainResult["custom_domain_status"];
  /** The industry. */
  type: string | null;
  /** The kind in law, which decides its statutory payroll rules. */
  organization_type?: string | null;
  /** The kind was guessed at sign-up and has not been confirmed. */
  organization_type_needs_review?: boolean;
  status: string;
  employee_count: number;
  trial_ends_at: string | null;
  created_at: string;
  /** When the organisation agreed to be named on ETHR's website; null if not. */
  showcase_consented_at: string | null;
  /** The platform's veto on naming it there. */
  showcase_hidden: boolean;
  /** Active, or a trial that already has enough people to be named in public. */
  showcase_established?: boolean;
  /** A trial whose end date has passed; its status stays `trial`. */
  trial_expired?: boolean;
  /** Where it is on its journey; null until its first snapshot is computed. */
  stage?: string | null;
  health_state?: string | null;
  health_reasons?: string[];
  readiness_score?: number | null;
  last_activity_at?: string | null;
  journey_computed_at?: string | null;
}

/**
 * The custom domain an organisation is actually reached at, or null.
 *
 * A pending domain is no address: the server resolves nothing on it and builds
 * no link with it, so printing it would send people somewhere that does not
 * answer.
 */
export function verifiedDomain(
  tenant: Pick<AdminTenant, "custom_domain" | "custom_domain_status">,
): string | null {
  return tenant.custom_domain_status === "verified"
    ? tenant.custom_domain
    : null;
}

/**
 * `Omit<..., "employee_count">` is deliberate: only the *list* endpoint returns
 * that field. The detail endpoint reports headcount under `usage.employees`, so
 * inheriting it unchanged made the type claim a field the response never
 * carries — and the detail page duly rendered the string "Undefined" in its
 * Employees tile and profile row, with tsc none the wiser.
 */
export interface AdminTenantDetail extends Omit<AdminTenant, "employee_count"> {
  /** The two records the organisation publishes; null with no domain. */
  custom_domain_dns: UpdateTenantDomainResult["custom_domain_dns"];
  /** The address the organisation chose: `path`, `subdomain` or `custom_domain`. */
  address_mode: string;
  /** The address links use right now, which differs while the choice cannot be honoured yet. */
  address_mode_effective: string;
  /** The origin links point at; null on the shared host. */
  canonical_url: string | null;
  /** Whether the plan includes the `custom_domain` add-on. */
  custom_domain_allowed: boolean;
  updated_at: string;
  /**
   * The Terms and Privacy Policy version accepted at sign-up, and when.
   * Null for organisations that registered before acceptance was recorded
   * (2026-11-25).
   */
  terms_accepted_version?: string | null;
  terms_accepted_at?: string | null;
  /** A change of kind scheduled for a later date. */
  organization_type_pending?: {
    organization_type: string;
    effective_from: string;
  } | null;
  usage: { employees: number; devices: number } | null;
  subscription: {
    plan_name: string | null;
    status: string | null;
    current_period_end: string | null;
  } | null;
  invoices: Array<{
    public_id: string;
    total_cents: number;
    status: string;
    due_date: string | null;
    paid_at: string | null;
  }>;
  audit_log: Array<{ action: string; created_at: string }>;
  /** When the organisation was deleted; null while it exists. */
  deleted_at: string | null;
  /**
   * Its first active administrator, whom support calls. The phone is
   * unverified until a code confirms it; null when none was given.
   */
  owner: {
    public_id: string;
    name: string;
    email: string | null;
    phone: string | null;
    phone_verified: boolean;
    last_login_at: string | null;
    /** `active` unless the owner has been switched off. */
    status: string;
  } | null;
  /** The organisation's active administrators: who ownership can pass to. */
  admins: Array<{ public_id: string; name: string; email: string | null }>;
  /** Everyone who can administer it: the admin roles and custom roles. */
  administrators: Array<{
    public_id: string;
    name: string;
    email: string | null;
    role: string;
    custom_role: string | null;
    mfa_enabled: boolean;
    status: string;
    last_login_at: string | null;
    is_owner: boolean;
  }>;
  /** Recent actions that change who may do what, or move money, and who did them. */
  privileged_actions: Array<{
    action: string;
    actor: string | null;
    created_at: string;
  }>;
  /** The registration, then every change of owner, newest first. */
  ownership_history: Array<{
    action: string;
    from: string | null;
    to: string | null;
    reason: string | null;
    by_platform: boolean;
    created_at: string;
  }>;
}

export function useAdminTenants(params?: {
  search?: string;
  status?: string;
  /** `trial_expired`: a trial whose end has passed. */
  lifecycle?: string;
  stage?: string;
  health?: string;
  /** A code from `GET /organization-types`. */
  kind?: string;
  page?: number;
  per_page?: number;
}) {
  const isSuperAdmin = useIsSuperAdmin();

  return useQuery<PaginatedResponse<AdminTenant>>({
    queryKey: ["admin", "tenants", params],
    enabled: isSuperAdmin,
    queryFn: async () => {
      const queryParams: Record<string, unknown> = {};
      if (params?.search) queryParams.search = params.search;
      if (params?.status) queryParams["filter[status]"] = params.status;
      if (params?.lifecycle)
        queryParams["filter[lifecycle]"] = params.lifecycle;
      if (params?.stage) queryParams["filter[stage]"] = params.stage;
      if (params?.health) queryParams["filter[health]"] = params.health;
      if (params?.kind) queryParams["filter[organization_type]"] = params.kind;
      if (params?.page) queryParams.page = params.page;
      if (params?.per_page) queryParams.per_page = params.per_page;

      const { data } = await apiClient.get("/admin/tenants", {
        params: queryParams,
      });
      return data;
    },
    staleTime: 2 * 60 * 1000,
  });
}

export function useAdminTenant(publicId: string) {
  return useQuery<AdminTenantDetail>({
    queryKey: ["admin", "tenants", publicId],
    queryFn: async () => {
      const { data } = await apiClient.get(`/admin/tenants/${publicId}`);
      return data;
    },
    enabled: !!publicId,
    staleTime: 2 * 60 * 1000,
  });
}

export function useUpdateTenantStatus() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async ({
      publicId,
      status,
    }: {
      publicId: string;
      status: "active" | "suspended" | "cancelled";
    }) => {
      const { data } = await apiClient.put(
        `/admin/tenants/${publicId}/status`,
        { status },
      );
      return data;
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ["admin", "tenants"] }),
  });
}

export type UpdateTenantDomainResult =
  operations["adminTenant.updateDomain"]["responses"][200]["content"]["application/json"];

/** `custom_domain: null` clears it; the server normalises what it is given. */
export function useUpdateTenantDomain() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async ({
      publicId,
      ...body
    }: {
      publicId: string;
    } & components["schemas"]["UpdateTenantDomainRequest"]) => {
      const { data } = await apiClient.put<UpdateTenantDomainResult>(
        `/admin/tenants/${publicId}/domain`,
        body,
      );
      return data;
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ["admin", "tenants"] }),
  });
}

export type VerifyTenantDomainResult =
  operations["adminTenant.verifyDomain"]["responses"][200]["content"]["application/json"];

/**
 * Checks the pending domain's TXT token and CNAME. A 422 carries one message
 * per check that failed, under `errors.txt` and `errors.cname`.
 */
export function useVerifyTenantDomain() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (publicId: string) => {
      const { data } = await apiClient.post<VerifyTenantDomainResult>(
        `/admin/tenants/${publicId}/domain/verify`,
      );
      return data;
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ["admin", "tenants"] }),
  });
}

/** Confirms an organisation's invoice paid; the provider receives the transfer. */
export function useMarkTenantInvoicePaid(tenantPublicId: string) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (invoicePublicId: string) => {
      const { data } = await apiClient.put(
        `/admin/tenants/${tenantPublicId}/invoices/${invoicePublicId}/mark-paid`,
      );
      return data;
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ["admin", "tenants"] }),
  });
}

/** Hide an organisation from the public "Trusted by" list, or show it again. */
export function useUpdateTenantShowcase() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async ({
      publicId,
      hidden,
    }: {
      publicId: string;
      hidden: boolean;
    }) => {
      const { data } = await apiClient.put(
        `/admin/tenants/${publicId}/showcase`,
        { hidden },
      );
      return data;
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ["admin", "tenants"] }),
  });
}

/** ETHR hands an organisation to another of its active administrators, with a reason. */
export function useTransferTenantOwnership() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async ({
      publicId,
      userPublicId,
      reason,
    }: {
      publicId: string;
      userPublicId: string;
      reason: string;
    }) => {
      const { data } = await apiClient.post(
        `/admin/tenants/${publicId}/ownership`,
        { user_public_id: userPublicId, reason },
      );
      return data;
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ["admin", "tenants"] }),
  });
}

export function useExtendTrial() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async ({
      publicId,
      days,
    }: {
      publicId: string;
      days: number;
    }) => {
      const { data } = await apiClient.post(
        `/admin/tenants/${publicId}/extend-trial`,
        { days },
      );
      return data;
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ["admin", "tenants"] }),
  });
}

export type ImpersonateResult =
  operations["adminTenant.impersonate"]["responses"][200]["content"]["application/json"];

/**
 * Only an absolute http(s) URL is followed. Both URLs this module navigates to
 * come from the API, but a navigation target is the one place a `javascript:`
 * scheme would execute, so the check costs nothing and closes that door.
 */
export function isNavigableUrl(value: unknown): value is string {
  if (typeof value !== "string") return false;
  try {
    const { protocol } = new URL(value);
    return protocol === "https:" || protocol === "http:";
  } catch {
    return false;
  }
}

/**
 * Start an impersonation session. The server answers in one of two shapes:
 *
 * - **Hostname mode** (production): a `handoff_url` on the tenant's own host,
 *   carrying a single-use, 30-second nonce in its fragment. The session cookie
 *   is host-only, so nothing here can sign the browser in over there — the
 *   tenant host's claim page does that, and sets the banner flag on *its*
 *   origin. So this origin's storage is left alone: writing `impersonating`
 *   here would put the banner on the admin console instead (audit N19).
 * - **Single host** (local development): console and tenant app share an
 *   origin. The server has already put the token in the httpOnly session
 *   cookie; the `token` in the body is for API clients that send a bearer
 *   header, which this app does not. The localStorage entries carry the tenant
 *   header and the banner flag.
 *
 * Either way a full navigation, not a router push: the identity behind every
 * cached query just changed, so the client cache has to be dropped wholesale.
 */
export function useImpersonateTenant() {
  return useMutation<
    ImpersonateResult,
    unknown,
    { publicId: string; code: string }
  >({
    mutationFn: async ({ publicId, code }) => {
      const { data } = await apiClient.post(
        `/admin/tenants/${publicId}/impersonate`,
        { code },
      );
      return data;
    },
    onSuccess: (data) => {
      if ("handoff_url" in data) {
        if (isNavigableUrl(data.handoff_url)) {
          window.location.assign(data.handoff_url);
        }
        return;
      }

      const currentTenant = localStorage.getItem("tenant");
      if (currentTenant) localStorage.setItem("original_tenant", currentTenant);

      localStorage.setItem("tenant", data.tenant);
      localStorage.setItem("impersonating", "true");

      window.location.href = "/dashboard";
    },
  });
}

export type ExitImpersonationResult =
  operations["adminTenant.exitImpersonation"]["responses"][200]["content"]["application/json"];

/**
 * The one call in this module a super admin does not make: it is sent from
 * the impersonation session itself (the tenant admin's identity) and is
 * authorised by that session's `impersonation` token ability. It lives at
 * `/auth/impersonation/exit`, not under `/admin`, because the platform API
 * 404s on a tenant host — which is where an impersonated session lives in
 * production. The server revokes the token and either names a `return_url`
 * on the platform host (hostname mode) or re-issues the super admin's session
 * here and names the tenant to send as X-Tenant (single host). A one-shot call
 * followed by a full navigation, so a plain function rather than a mutation
 * hook.
 */
export async function exitImpersonation(): Promise<ExitImpersonationResult> {
  return (await apiClient.post("/auth/impersonation/exit")).data;
}

/** Same resource as the tenant audit log — never numeric ids (convention 4). */
export type AdminAuditLog = components["schemas"]["AuditLogResource"];

/**
 * Delete an organisation. The server keeps every record and only closes it:
 * the organisation stops resolving, its sessions end, and `useRestoreTenant`
 * brings it back. It must be cancelled first, and the call carries the reason,
 * checked again on the server and kept in the audit log.
 */
export function useDeleteTenant() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async ({
      publicId,
      reason,
    }: {
      publicId: string;
      reason: string;
    }) => {
      // POST, not DELETE: the reason travels in a body, which some
      // proxies drop from a DELETE, and never in the URL.
      const { data } = await apiClient.post(
        `/admin/tenants/${publicId}/delete`,
        { reason },
      );
      return data as { public_id: string; deleted_at: string | null };
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ["admin", "tenants"] }),
  });
}

/** Undo a deletion. The organisation comes back cancelled, as it was. */
export function useRestoreTenant() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (publicId: string) => {
      const { data } = await apiClient.post(
        `/admin/tenants/${publicId}/restore`,
      );
      return data as { public_id: string; status: string };
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ["admin", "tenants"] }),
  });
}

export function useTenantBackup() {
  return useMutation({
    mutationFn: async (publicId: string) => {
      const { data } = await apiClient.post(
        `/admin/tenants/${publicId}/backup`,
      );
      return data;
    },
  });
}

export interface FailedJob {
  uuid: string;
  connection: string;
  queue: string;
  payload: string;
  exception: string;
  failed_at: string;
}

export function useFailedJobs(params?: { page?: number }) {
  const isSuperAdmin = useIsSuperAdmin();

  return useQuery<PaginatedResponse<FailedJob>>({
    queryKey: ["admin", "failed-jobs", params],
    enabled: isSuperAdmin,
    queryFn: async () => {
      const { data } = await apiClient.get("/admin/failed-jobs", {
        params: { page: params?.page ?? 1 },
      });
      return data;
    },
  });
}

export function useRetryFailedJob() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (uuid: string) => {
      const { data } = await apiClient.post(`/admin/failed-jobs/${uuid}/retry`);
      return data;
    },
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ["admin", "failed-jobs"] });
      qc.invalidateQueries({ queryKey: ["admin", "health"] });
    },
  });
}

/**
 * Drop a failed job without re-running it — for the ones that can never
 * succeed. Without this the console's "Attention Required" banner could only
 * ever grow, and an operator learns to ignore a counter that never clears.
 */
export function useDismissFailedJob() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (uuid: string) => {
      await apiClient.delete(`/admin/failed-jobs/${uuid}`);
    },
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ["admin", "failed-jobs"] });
      qc.invalidateQueries({ queryKey: ["admin", "health"] });
    },
  });
}

export function useRetryAllFailedJobs() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async () => {
      const { data } = await apiClient.post("/admin/failed-jobs/retry-all");
      return data;
    },
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ["admin", "failed-jobs"] });
      qc.invalidateQueries({ queryKey: ["admin", "health"] });
    },
  });
}

// ── Platform analytics hooks ─────────────────────────────────────────────────

export interface AdminRevenue {
  /** What active subscriptions are billed per month, free plans included at 0. */
  mrr_cents: number;
  /** Paid invoices this calendar month: cash in, not recurring revenue. */
  collected_this_month_cents: number;
  total_tenants: number;
  active_tenants: number;
  /** Active organisations whose subscription costs more than nothing. */
  paying_tenants: number;
  trial_tenants: number;
  suspended_tenants: number;
  cancelled_tenants: number;
  conversion_rate: number;
  monthly_trend: Array<{ month: string; revenue_cents: number }>;
}

export function useAdminRevenue() {
  const isSuperAdmin = useIsSuperAdmin();

  return useQuery<AdminRevenue>({
    queryKey: ["admin", "revenue"],
    queryFn: async () => {
      const { data } = await apiClient.get("/admin/revenue");
      return data;
    },
    staleTime: 5 * 60 * 1000,
    enabled: isSuperAdmin,
  });
}

export interface AdminHealthService {
  status: string;
  response_ms?: number;
  error?: string;
  note?: string;
}

/**
 * The services the console should raise an alert for: `unhealthy` only.
 *
 * `disabled` is a service this deployment does not run on purpose (Reverb,
 * with BROADCAST_CONNECTION=null on shared hosting), and SystemHealthService
 * says it is the correct answer. Counting it raised a permanent "Attention
 * Required" in production, which trains operators to ignore it (audit N52).
 * `unknown` means not measured, which is not a fault either.
 */
export function servicesNeedingAttention(
  services: Record<string, AdminHealthService>,
): [string, AdminHealthService][] {
  return Object.entries(services).filter(([, s]) => s.status === "unhealthy");
}

export interface AdminHealth {
  services: Record<string, AdminHealthService>;
  queue: Record<string, { depth: number | null; error?: string }>;
  failed_jobs: number;
  resources?: {
    php_memory_mb: number;
    php_peak_memory_mb: number;
    /** PHP's `memory_limit`; null when there is none. */
    php_memory_limit_mb: number | null;
    disk_free_gb: number | null;
  };
}

export function useAdminHealth() {
  const isSuperAdmin = useIsSuperAdmin();

  return useQuery<AdminHealth>({
    queryKey: ["admin", "health"],
    queryFn: async () => {
      const { data } = await apiClient.get("/admin/health");
      return data;
    },
    refetchInterval: 30_000,
    enabled: isSuperAdmin,
  });
}

export function useAdminAuditLog(params?: {
  action?: string;
  from?: string;
  to?: string;
  page?: number;
}) {
  const isSuperAdmin = useIsSuperAdmin();
  // The platform audit lists people from every organisation, so the API reads
  // it only for an operator with two-factor on (RequirePlatformMfa, A-Z review
  // H-11) and answers 403 otherwise. Ask only when it can be answered; the
  // screens say why it is closed (`admin_console_page.audit_needs_mfa`).
  const { data: me } = useCurrentUser();

  return useQuery<PaginatedResponse<AdminAuditLog>>({
    queryKey: ["admin", "audit", params],
    enabled: isSuperAdmin && me?.mfa_enabled === true,
    queryFn: async () => {
      const queryParams: Record<string, unknown> = { per_page: 50 };
      if (params?.action) queryParams["filter[action]"] = params.action;
      if (params?.from) queryParams["filter[from]"] = params.from;
      if (params?.to) queryParams["filter[to]"] = params.to;
      if (params?.page) queryParams.page = params.page;

      const { data } = await apiClient.get("/admin/audit", {
        params: queryParams,
      });
      return data;
    },
  });
}

/**
 * Platform-wide settings, super admin only.
 *
 * The bank account here is what every tenant's billing page tells them to pay
 * into, so a mistake routes real money to the wrong place — hence the audit
 * entry on the backend and the confirmation step in the UI.
 */
export interface PlatformSettings {
  public_id: string;
  bank_name: string | null;
  /** The bank list entry the name came from; null when it was typed. */
  bank_code: string | null;
  bank_account_number: string | null;
  bank_account_name: string | null;
  payment_instructions: string | null;
  payment_instructions_am: string | null;
  payment_instructions_om: string | null;
  is_configured: boolean;

  /**
   * Who sells ETHR, as its invoices name it. Once a VAT registration number is
   * held, every new invoice adds VAT at 15%, and the legal name and TIN must be
   * held too. Each invoice keeps a copy of these as they were when it was issued.
   */
  seller_legal_name: string | null;
  seller_tin: string | null;
  seller_vat_number: string | null;
  charges_vat: boolean;

  // The facts the public marketing site states about ETHR. Same row and same
  // permission as the bank details above — see the migration for why these are
  // columns here rather than a new table.
  platform_name: string | null;
  platform_name_am: string | null;
  platform_name_om: string | null;
  tagline: string | null;
  tagline_am: string | null;
  tagline_om: string | null;
  logo_url: string | null;
  contact_email: string | null;
  contact_phone: string | null;
  office_address: string | null;
  office_address_am: string | null;
  office_address_om: string | null;
  social_linkedin: string | null;
  social_x: string | null;
  social_facebook: string | null;
  metric_organisations: number | null;
  metric_employees: number | null;
  metric_uptime_note: string | null;
  metric_uptime_note_am: string | null;
  metric_uptime_note_om: string | null;
  has_published_metrics: boolean;

  // A customer quote, and the provenance that makes it one. The public endpoint
  // refuses to publish the quote unless the author and the consent date are
  // both present, so all three travel together or the landing page shows
  // nothing. `testimonial_consented_on` is admin-only — the public resource
  // never emits it.
  testimonial_quote: string | null;
  testimonial_quote_am: string | null;
  testimonial_quote_om: string | null;
  testimonial_author: string | null;
  testimonial_role: string | null;
  testimonial_role_am: string | null;
  testimonial_role_om: string | null;
  testimonial_organisation: string | null;
  testimonial_consented_on: string | null;
  // A browser key for the map pickers (Google's design: restricted by
  // referrer, not secret). Empty means OpenStreetMap only.
  google_maps_key: string | null;
  // The "Powered by ETHR" mark at the foot of every organisation's sidebar.
  // On unless turned off here; a null label or link means the built-in
  // wording and the public site.
  product_mark_enabled: boolean;
  product_mark_label: string | null;
  product_mark_label_am: string | null;
  product_mark_label_om: string | null;
  product_mark_url: string | null;

  updated_at: string | null;
}

export function usePlatformSettings() {
  const isSuperAdmin = useIsSuperAdmin();

  return useQuery<PlatformSettings>({
    queryKey: ["admin", "platform-settings"],
    queryFn: async () => {
      const { data } = await apiClient.get("/admin/platform-settings");
      return data;
    },
    enabled: isSuperAdmin,
  });
}

export function useUpdatePlatformSettings() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (payload: Partial<PlatformSettings>) => {
      const { data } = await apiClient.put("/admin/platform-settings", payload);
      return data;
    },
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ["admin", "platform-settings"] });
      // Tenants read these values on their billing page.
      qc.invalidateQueries({ queryKey: ["billing", "dashboard"] });
      // And the public marketing site reads the contact details and metrics
      // from the same row.
      qc.invalidateQueries({ queryKey: ["site-content"] });
    },
  });
}

/**
 * A catalog plan as the admin console sees it — every column, including the
 * ones the public endpoint withholds.
 *
 * Distinct from `Plan` in `features/billing/api.ts`, which is the *public*
 * shape: that one has no `is_active`/`is_public` because the pricing page never
 * receives them. Reusing it here would have meant widening the public type with
 * fields the public endpoint does not send — the class of untruth that put
 * `is_active` into the generated contract for months.
 */
export interface AdminPlan {
  public_id: string;
  name: string;
  slug: string;
  description: string | null;
  description_am: string | null;
  description_om: string | null;
  price_cents: number;
  currency: string;
  billing_interval: string;
  max_employees: number | null;
  max_branches: number | null;
  max_devices: number | null;
  features: string[] | null;
  marketing_features: string[] | null;
  marketing_features_am: string[] | null;
  marketing_features_om: string[] | null;
  is_active: boolean;
  is_public: boolean;
  is_popular: boolean;
  sort_order: number;
}

export function useAdminPlans() {
  const isSuperAdmin = useIsSuperAdmin();

  return useQuery<AdminPlan[]>({
    queryKey: ["admin", "plans"],
    queryFn: async () => {
      const { data } = await apiClient.get("/admin/plans");
      return data.data;
    },
    enabled: isSuperAdmin,
  });
}

/**
 * Invalidates the *public* catalog too, not only this screen.
 *
 * `/pricing` reads `usePlans()` under the `["plans"]` key. Without this an
 * operator would save a price, watch the admin table update, open the public
 * page in the next tab and see the old figure — and reasonably conclude the
 * save had not worked.
 */
function invalidatePlanCaches(qc: ReturnType<typeof useQueryClient>): void {
  qc.invalidateQueries({ queryKey: ["admin", "plans"] });
  qc.invalidateQueries({ queryKey: ["plans"] });
}

export function useUpdateAdminPlan() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async ({
      publicId,
      ...payload
    }: Partial<AdminPlan> & { publicId: string }) => {
      const { data } = await apiClient.put(`/admin/plans/${publicId}`, payload);
      return data.data as AdminPlan;
    },
    onSuccess: () => invalidatePlanCaches(qc),
  });
}

/** `POST /admin/plans` had no screen; plans were added by hand (audit N101). */
export function useCreateAdminPlan() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (
      payload: Pick<
        AdminPlan,
        "name" | "slug" | "price_cents" | "is_public"
      > & {
        features: string[];
      },
    ) => {
      const { data } = await apiClient.post("/admin/plans", payload);
      return data.data as AdminPlan;
    },
    onSuccess: () => invalidatePlanCaches(qc),
  });
}

export function useRetireAdminPlan() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (publicId: string) => {
      const { data } = await apiClient.delete(`/admin/plans/${publicId}`);
      return data.data as AdminPlan;
    },
    onSuccess: () => invalidatePlanCaches(qc),
  });
}

export type UpdateTenantAddressModeResult =
  operations["adminTenant.updateAddressMode"]["responses"][200]["content"]["application/json"];

/** Sets the organisation's address mode on its behalf: `path`, `subdomain` or `custom_domain`. */
export function useUpdateTenantAddressMode() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async ({
      publicId,
      mode,
    }: {
      publicId: string;
    } & components["schemas"]["UpdateTenantAddressModeRequest"]) => {
      const { data } = await apiClient.put<UpdateTenantAddressModeResult>(
        `/admin/tenants/${publicId}/address-mode`,
        { mode },
      );
      return data;
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ["admin", "tenants"] }),
  });
}

// ── The public landing page's sections and rows ───────────────────────────

export type AdminMarketingSection =
  components["schemas"]["AdminMarketingSectionResource"];
export type AdminMarketingItem =
  components["schemas"]["AdminMarketingItemResource"];
export type AdminMarketingSpec = AdminMarketingSection["spec"];

export interface AdminMarketingContent {
  sections: AdminMarketingSection[];
  icons: string[];
}

/** Where a landing-page picture belongs: a row, or the hero section. */
export type MarketingImageOwner =
  { type: "item"; publicId: string } | { type: "section"; kind: string };

export function useAdminMarketing() {
  const isSuperAdmin = useIsSuperAdmin();

  return useQuery<AdminMarketingContent>({
    queryKey: ["admin", "marketing"],
    queryFn: async () => {
      const { data } = await apiClient.get("/admin/marketing");
      return data.data as AdminMarketingContent;
    },
    enabled: isSuperAdmin,
  });
}

/**
 * Invalidates the public landing page too, not only this screen: `/en` and
 * `/am` read `useMarketingContent()` under `["marketing-content"]`, and an
 * operator who saves a heading and opens the public page in the next tab
 * should see it there.
 */
function invalidateMarketingCaches(
  qc: ReturnType<typeof useQueryClient>,
): void {
  qc.invalidateQueries({ queryKey: ["admin", "marketing"] });
  qc.invalidateQueries({ queryKey: ["marketing-content"] });
}

export type UpdateMarketingSectionPayload = Partial<
  Pick<
    AdminMarketingSection,
    | "heading"
    | "heading_am"
    | "heading_om"
    | "subheading"
    | "subheading_am"
    | "subheading_om"
    | "is_published"
  >
> & {
  image_alt?: string | null;
  image_alt_am?: string | null;
  image_alt_om?: string | null;
};

export function useUpdateMarketingSection() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async ({
      kind,
      ...payload
    }: UpdateMarketingSectionPayload & { kind: string }) => {
      const { data } = await apiClient.put(
        `/admin/marketing/sections/${kind}`,
        payload,
      );
      return data.data as AdminMarketingSection;
    },
    onSuccess: () => invalidateMarketingCaches(qc),
  });
}

export type MarketingItemPayload = Partial<
  Pick<
    AdminMarketingItem,
    | "title"
    | "title_am"
    | "body"
    | "body_am"
    | "detail"
    | "detail_am"
    | "title_om"
    | "body_om"
    | "detail_om"
    | "icon"
    | "link_path"
    | "is_published"
  >
> & {
  image_alt?: string | null;
  image_alt_am?: string | null;
  image_alt_om?: string | null;
};

export function useCreateMarketingItem() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async ({
      kind,
      ...payload
    }: MarketingItemPayload & { kind: string; slug: string }) => {
      const { data } = await apiClient.post(
        `/admin/marketing/sections/${kind}/items`,
        payload,
      );
      return data.data as AdminMarketingItem;
    },
    onSuccess: () => invalidateMarketingCaches(qc),
  });
}

export function useUpdateMarketingItem() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async ({
      publicId,
      ...payload
    }: MarketingItemPayload & { publicId: string }) => {
      const { data } = await apiClient.put(
        `/admin/marketing/items/${publicId}`,
        payload,
      );
      return data.data as AdminMarketingItem;
    },
    onSuccess: () => invalidateMarketingCaches(qc),
  });
}

export function useDeleteMarketingItem() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (publicId: string) => {
      await apiClient.delete(`/admin/marketing/items/${publicId}`);
    },
    onSuccess: () => invalidateMarketingCaches(qc),
  });
}

export function useReorderMarketingItems() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async ({ kind, order }: { kind: string; order: string[] }) => {
      const { data } = await apiClient.put(
        `/admin/marketing/sections/${kind}/order`,
        { order },
      );
      return data.data as AdminMarketingSection;
    },
    onSuccess: () => invalidateMarketingCaches(qc),
  });
}

function marketingImagePath(owner: MarketingImageOwner): string {
  return owner.type === "item"
    ? `/admin/marketing/items/${owner.publicId}/image`
    : `/admin/marketing/sections/${owner.kind}/image`;
}

/**
 * Upload a picture for a row or the hero. The server re-encodes it and
 * serves it at a URL that changes with every upload.
 */
export function useUploadMarketingImage() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async ({
      owner,
      file,
    }: {
      owner: MarketingImageOwner;
      file: File;
    }) => {
      const body = new FormData();
      body.append("image", file);
      const { data } = await apiClient.post(marketingImagePath(owner), body, {
        headers: { "Content-Type": "multipart/form-data" },
      });
      return data.data as AdminMarketingItem | AdminMarketingSection;
    },
    onSuccess: () => invalidateMarketingCaches(qc),
  });
}

export function useRemoveMarketingImage() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (owner: MarketingImageOwner) => {
      const { data } = await apiClient.delete(marketingImagePath(owner));
      return data.data as AdminMarketingItem | AdminMarketingSection;
    },
    onSuccess: () => invalidateMarketingCaches(qc),
  });
}
