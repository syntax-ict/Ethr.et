"use client";

import { tenantAddress } from "@/lib/tenant-address";
import { AlertTriangle, Building2, RefreshCw, Users } from "lucide-react";
import { Card, CardContent } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectLabel,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { SearchInput } from "@/components/shared/search-input";
import { StatusBadge } from "@/components/shared/status-badge";
import { EmptyState } from "@/components/shared/empty-state";
import { SimpleTable } from "@/components/shared/simple-table";
import { RoleGate } from "@/components/shared/role-gate";
import { useAdminTenants, verifiedDomain } from "@/features/admin/api";
import { useDateFormatters } from "@/lib/hooks/useTenantTimezone";
import { useT } from "@/lib/i18n/useT";
import { cn } from "@/lib/utils";
import { useQueryFilters } from "@/lib/hooks/useQueryFilters";
import { useQueryPage } from "@/lib/hooks/useQueryPage";
import { FilterBar } from "@/components/shared/filter-bar";
import {
  PaginationControls,
  usePageWithinRange,
} from "@/components/shared/pagination-controls";
import { orgTypeLabel } from "@/features/settings/org-type-label";
import { useOrganizationTypes } from "@/features/settings/api";
import {
  groupOrgKinds,
  orgKindGroupLabel,
  orgKindName,
} from "@/features/settings/org-kind";
import { useKindNamer } from "@/features/admin/components/org-kind-name";
import {
  JOURNEY_STAGES,
  isJourneyStage,
  journeyHealth,
} from "@/features/admin/journey";
import { JourneyFunnel } from "@/features/admin/components/journey-funnel";
import { stageLabel } from "@/features/admin/components/journey-labels";
import {
  StateBadge,
  stateLabel,
} from "@/features/admin/components/operations-labels";

function trialDaysLeft(trialEndsAt: string | null): number | null {
  if (!trialEndsAt) return null;
  return Math.ceil((new Date(trialEndsAt).getTime() - Date.now()) / 86_400_000);
}

export default function AdminTenantsPage() {
  const { t, locale } = useT();
  const kindName = useKindNamer();
  const kinds = useOrganizationTypes();
  // A platform-admin surface reads other tenants' data, so "the tenant
  // timezone" here is the operator's own — one consistent clock across every
  // row rather than a different zone per tenant, which would make the trial
  // dates in this table incomparable. A platform admin with no tenant of their
  // own falls back to the product default, Africa/Addis_Ababa.
  const { formatDate } = useDateFormatters();
  const filters = useQueryFilters(
    { q: "", status: "all", stage: "all", health: "all", kind: "all" },
    {
      status: [
        "all",
        "trial",
        "trial_expired",
        "active",
        "suspended",
        "cancelled",
        "deleted",
      ],
      stage: ["all", ...JOURNEY_STAGES],
      health: ["all", "ok", "warning", "critical", "unknown"],
    },
  );
  const search = filters.values.q;
  const status = filters.values.status;
  const stage = filters.values.stage;
  const health = filters.values.health;
  const kind = filters.values.kind;
  const [page, setPage] = useQueryPage();

  const { data, isLoading, isError, refetch } = useAdminTenants({
    search: search || undefined,
    status: status === "all" || status === "trial_expired" ? undefined : status,
    lifecycle: status === "trial_expired" ? "trial_expired" : undefined,
    stage: stage === "all" ? undefined : stage,
    health: health === "all" ? undefined : health,
    kind: kind === "all" ? undefined : kind,
    page,
    per_page: 25,
  });

  // The empty state replaces the pager, so a page past the end is stepped
  // back here, and reads as loading until the list is fetched again.
  const pastEnd = usePageWithinRange(data?.meta, setPage);

  const tenants = data?.data ?? [];

  return (
    <RoleGate minRole="super_admin">
      <div className="space-y-6">
        <JourneyFunnel
          stage={isJourneyStage(stage) ? stage : null}
          onStage={(next) => {
            filters.set({ stage: next ?? "all" });
            setPage(1);
          }}
        />

        <FilterBar
          activeCount={filters.activeCount}
          onClear={() => {
            filters.clear();
            setPage(1);
          }}
        >
          <div className="w-full max-w-sm">
            <SearchInput
              value={search}
              onChange={(v) => {
                filters.set({ q: v });
                setPage(1);
              }}
              placeholder={t(
                "admin_tenants_page.search_placeholder",
                "Search tenants...",
              )}
            />
          </div>
          <Select
            value={status}
            onValueChange={(v) => {
              filters.set({ status: v });
              setPage(1);
            }}
          >
            {/* The trigger's only content is the selected value, so it has no
                accessible name of its own and announced as an unnamed button —
                the user hears the current value with no idea what it filters. */}
            <SelectTrigger
              className="w-full sm:w-48"
              aria-label={t(
                "admin_tenants_page.filter_by_status",
                "Filter by status",
              )}
            >
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">
                {t("admin_tenants_page.all_statuses", "All statuses")}
              </SelectItem>
              <SelectItem value="trial">
                {t("admin_console_page.trial", "Trial")}
              </SelectItem>
              <SelectItem value="trial_expired">
                {t("admin_tenant_journey.trial_expired", "Trial expired")}
              </SelectItem>
              <SelectItem value="active">
                {t("admin_console_page.active_label", "Active")}
              </SelectItem>
              <SelectItem value="suspended">
                {t("admin_console_page.suspended", "Suspended")}
              </SelectItem>
              <SelectItem value="cancelled">
                {t("admin_console_page.cancelled", "Cancelled")}
              </SelectItem>
              <SelectItem value="deleted">
                {t("admin_tenants_page.deleted", "Deleted")}
              </SelectItem>
            </SelectContent>
          </Select>
          <Select
            value={health}
            onValueChange={(v) => {
              filters.set({ health: v });
              setPage(1);
            }}
          >
            <SelectTrigger
              className="w-full sm:w-48"
              aria-label={t(
                "admin_tenant_journey.filter_by_health",
                "Filter by health",
              )}
            >
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">
                {t("admin_tenant_journey.all_health", "All health states")}
              </SelectItem>
              {(["ok", "warning", "critical", "unknown"] as const).map((h) => (
                <SelectItem key={h} value={h}>
                  {stateLabel(t, h)}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          <Select
            value={kind}
            onValueChange={(v) => {
              filters.set({ kind: v });
              setPage(1);
            }}
          >
            <SelectTrigger
              className="w-full sm:w-56"
              aria-label={t(
                "admin_tenants_page.filter_by_kind",
                "Filter by kind of organisation",
              )}
            >
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">
                {t("admin_tenants_page.all_kinds", "All kinds")}
              </SelectItem>
              {groupOrgKinds(kinds.data ?? []).map((section) => (
                <SelectGroup key={section.group}>
                  <SelectLabel>
                    {orgKindGroupLabel(section.group, t)}
                  </SelectLabel>
                  {section.kinds.map((k) => (
                    <SelectItem key={k.code} value={k.code}>
                      {orgKindName(k, locale)}
                    </SelectItem>
                  ))}
                </SelectGroup>
              ))}
            </SelectContent>
          </Select>
        </FilterBar>

        {isLoading || pastEnd ? (
          <div className="space-y-3">
            {Array.from({ length: 5 }).map((_, i) => (
              <Skeleton key={i} className="h-16 w-full" />
            ))}
          </div>
        ) : isError ? (
          <div className="flex flex-col items-center justify-center gap-2 rounded-xl border border-dashed py-16 text-center">
            <AlertTriangle className="h-8 w-8 text-status-error" />
            <p className="text-sm font-medium text-foreground">
              {t("admin_tenants_page.load_failed", "Couldn't load tenants")}
            </p>
            <Button variant="outline" size="sm" onClick={() => refetch()}>
              <RefreshCw className="mr-1.5 h-3 w-3" />
              {t("common.retry", "Try again")}
            </Button>
          </div>
        ) : tenants.length === 0 ? (
          <EmptyState
            icon={Building2}
            title={t("admin_tenants_page.no_tenants", "No tenants found")}
            description={
              search
                ? t(
                    "admin_tenants_page.try_different_search",
                    "Try a different search term",
                  )
                : t(
                    "admin_tenants_page.no_tenants_match",
                    "No tenants match the selected filter",
                  )
            }
          />
        ) : (
          <>
            <Card>
              <CardContent className="p-0">
                <SimpleTable
                  mobileCards
                  caption={t("admin_tenants_page.title", "Tenants")}
                  headers={[
                    t("admin_tenants_page.tenant", "Tenant"),
                    t("admin_tenant_journey.column_stage", "Stage"),
                    t("admin_tenant_journey.column_health", "Health"),
                    t("admin_tenants_page.subdomain", "Subdomain"),
                    t("admin_tenants_page.employees", "Employees"),
                    t("admin_tenants_page.trial_ends", "Trial Ends"),
                    t("admin_tenants_page.created", "Created"),
                    t("common.status", "Status"),
                  ]}
                  align={[
                    "left",
                    "left",
                    "left",
                    "left",
                    "right",
                    "left",
                    "left",
                    "left",
                  ]}
                  colClassName={[
                    "",
                    "hidden md:table-cell",
                    "",
                    "hidden sm:table-cell",
                    "hidden md:table-cell",
                    "hidden lg:table-cell",
                    "hidden lg:table-cell",
                    "",
                  ]}
                  rows={tenants.map((tenant) => {
                    const days = trialDaysLeft(tenant.trial_ends_at);
                    const expiringSoon = days !== null && days > 0 && days <= 7;
                    const expired = days !== null && days <= 0;
                    return {
                      key: tenant.public_id,
                      href: `/admin/tenants/${tenant.public_id}`,
                      cells: [
                        <div key="n">
                          <span className="text-sm font-medium text-foreground">
                            {tenant.name}
                          </span>
                          {(tenant.organization_type || tenant.type) && (
                            <p className="text-xs text-muted-foreground">
                              {tenant.organization_type
                                ? kindName(tenant.organization_type)
                                : null}
                              {tenant.organization_type && tenant.type
                                ? " · "
                                : null}
                              {tenant.type
                                ? (orgTypeLabel(tenant.type, t) ?? tenant.type)
                                : null}
                            </p>
                          )}
                          {tenant.organization_type_needs_review === true && (
                            <Badge variant="warning" className="mt-1">
                              {t(
                                "admin_tenant_detail_page.kind_needs_review",
                                "Needs confirming",
                              )}
                            </Badge>
                          )}
                        </div>,
                        <span key="g" className="text-muted-foreground">
                          {tenant.stage && isJourneyStage(tenant.stage)
                            ? stageLabel(t, tenant.stage)
                            : "—"}
                        </span>,
                        <StateBadge
                          key="h"
                          state={journeyHealth(tenant.health_state ?? null)}
                          t={t}
                        />,
                        <span
                          key="s"
                          className="font-mono text-muted-foreground"
                        >
                          {tenantAddress(
                            tenant.subdomain,
                            verifiedDomain(tenant),
                          )}
                        </span>,
                        <span
                          key="e"
                          className="inline-flex items-center gap-1 tabular-nums text-muted-foreground"
                        >
                          <Users className="h-3 w-3" /> {tenant.employee_count}
                        </span>,
                        tenant.trial_ends_at ? (
                          <div key="t" className="flex items-center gap-1.5">
                            <span
                              className={cn(
                                "tabular-nums",
                                expiringSoon && "text-status-warning",
                                expired && "text-status-error",
                                !expiringSoon &&
                                  !expired &&
                                  "text-muted-foreground",
                              )}
                            >
                              {formatDate(tenant.trial_ends_at)}
                            </span>
                            {expiringSoon && (
                              <Badge
                                variant="outline"
                                className="border-status-warning/30 text-caption text-status-warning"
                              >
                                {days}d
                              </Badge>
                            )}
                            {expired && (
                              <Badge
                                variant="outline"
                                className="border-status-error/30 text-caption text-status-error"
                              >
                                {t("admin_tenants_page.expired", "Expired")}
                              </Badge>
                            )}
                          </div>
                        ) : (
                          <span key="t" className="text-muted-foreground">
                            —
                          </span>
                        ),
                        <span key="c" className="text-muted-foreground">
                          {formatDate(tenant.created_at)}
                        </span>,
                        <StatusBadge key="st" status={tenant.status} />,
                      ],
                    };
                  })}
                />
              </CardContent>
            </Card>

            <PaginationControls meta={data?.meta} onPageChange={setPage} />
          </>
        )}
      </div>
    </RoleGate>
  );
}
