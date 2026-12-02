"use client";

import { useMemo, useState } from "react";
import dynamic from "next/dynamic";
import { CalendarRange, Download, Mail } from "lucide-react";
import { Skeleton } from "@/components/ui/skeleton";
import { Button } from "@/components/ui/button";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { PageActions } from "@/components/shared/page-actions";
import { RoleGate } from "@/components/shared/role-gate";
import { BranchScopeSelector } from "@/features/dashboard/components/branch-scope-selector";
import { DashboardDigestDialog } from "@/features/dashboard/components/dashboard-digest-dialog";
import {
  useBranchList,
  useExecutiveOverview,
} from "@/features/dashboard/executive-api";
import { downloadCsv } from "@/lib/utils/csv-export";
import { useT } from "@/lib/i18n/useT";
import { usePermissions } from "@/lib/hooks/usePermissions";
import { useQueryFilters } from "@/lib/hooks/useQueryFilters";
import { useQueryTab } from "@/lib/hooks/useQueryTab";
import { useTenantTimezone } from "@/lib/hooks/useTenantTimezone";
import { useCalendar } from "@/lib/calendar/calendar-context";
import {
  PERIOD_PRESETS,
  monthLabel,
  periodFor,
  todayIn,
  type PeriodPreset,
} from "./period";
import { PrintAction } from "@/components/shared/print-action";

const LazyOverviewTab = dynamic(
  () => import("./overview-tab").then((m) => ({ default: m.OverviewTab })),
  { ssr: false, loading: () => <ChartSkeleton /> },
);
const LazyAttendanceTab = dynamic(
  () => import("./attendance-tab").then((m) => ({ default: m.AttendanceTab })),
  { ssr: false, loading: () => <ChartSkeleton /> },
);
const LazyPayrollTab = dynamic(
  () => import("./payroll-tab").then((m) => ({ default: m.PayrollTab })),
  { ssr: false, loading: () => <ChartSkeleton /> },
);
const LazyWorkforceTab = dynamic(
  () => import("./workforce-tab").then((m) => ({ default: m.WorkforceTab })),
  { ssr: false, loading: () => <ChartSkeleton /> },
);

const ANALYTICS_TABS = [
  "overview",
  "attendance",
  "payroll",
  "workforce",
] as const;

export default function AnalyticsPage() {
  const { t, locale } = useT();
  const { calendar } = useCalendar();
  const timeZone = useTenantTimezone();
  const [tab, setTab] = useQueryTab(ANALYTICS_TABS, "overview");
  const [digestOpen, setDigestOpen] = useState(false);
  // The period and the branch live in the address, so a reload or a shared
  // link keeps them. `?period=junk` falls back to this month.
  const view = useQueryFilters(
    { period: "this_month", branch: "" },
    { period: [...PERIOD_PRESETS] },
  );
  const preset = view.values.period as PeriodPreset;
  const { can } = usePermissions();
  const branches = useBranchList(can.viewExecutiveDashboard);
  // An id that matches no branch (a stale link, a typo) means all branches,
  // and so does one that cannot be checked yet: it is never sent unchecked.
  const branchPublicId = branches.data?.branches.some(
    (b) => b.public_id === view.values.branch,
  )
    ? view.values.branch
    : undefined;
  const setBranchPublicId = (next: string | undefined) =>
    view.set({ branch: next ?? "" });

  // Until 2026-10-30 every figure was this month with no way to change it,
  // and nothing on the page said which month.
  const period = useMemo(
    () => periodFor(preset, calendar, todayIn(timeZone)),
    [preset, calendar, timeZone],
  );
  const presetLabels: Record<PeriodPreset, string> = {
    this_month: t("analytics_page.period_this_month", "This month"),
    last_month: t("analytics_page.period_last_month", "Last month"),
    last_3_months: t("analytics_page.period_last_3_months", "Last 3 months"),
    last_12_months: t("analytics_page.period_last_12_months", "Last 12 months"),
  };
  const periodLabel =
    period.first.year === period.last.year &&
    period.first.month === period.last.month
      ? monthLabel(period.last, calendar, locale)
      : t("analytics_page.period_range", ":from to :to", {
          from: monthLabel(period.first, calendar, locale),
          to: monthLabel(period.last, calendar, locale),
        });

  // Shared with the Overview tab's own query — same key, same cache entry, so
  // this doesn't cost a second request. Exports the tenant-level summary
  // regardless of which tab is active, since that's what a CEO/HR Director
  // hands off in a meeting: the headline numbers, not one chart's raw rows.
  const overview = useExecutiveOverview({
    branchPublicId,
    ...period.current,
  });

  function handleExport() {
    const data = overview.data;
    if (!data) return;

    downloadCsv(
      `ethr-executive-summary-${new Date().toISOString().slice(0, 10)}.csv`,
      [
        { metric: "Period from", value: period.current.from },
        { metric: "Period to", value: period.current.to },
        {
          metric: "Headcount (active)",
          value: data.headcount.active,
        },
        {
          metric: "Headcount (total)",
          value: data.headcount.total,
        },
        {
          metric: "Attendance rate today (%)",
          value: data.attendance_rate.today,
        },
        {
          metric: "Attendance rate in period (%)",
          value: data.attendance_rate.period,
        },
        {
          metric: "Payroll net (ETB cents)",
          value: data.payroll_summary.net_cents,
        },
        {
          metric: "Turnover rate (%)",
          value: data.turnover.rate,
        },
        {
          metric: "Leave utilization (%)",
          value: data.leave_utilization.utilization_rate,
        },
        ...data.headcount.by_department.map((d) => ({
          metric: `Headcount: ${d.department}`,
          value: d.count,
        })),
      ],
    );
  }

  return (
    <RoleGate
      anyPermission={["viewExecutiveDashboard", "viewRegionalDashboard"]}
    >
      <div className="space-y-6">
        <PageActions
          actions={
            <div className="flex flex-wrap items-center gap-2">
              <Select
                value={preset}
                onValueChange={(v) => {
                  const match = PERIOD_PRESETS.find((p) => p === v);
                  if (match) view.set({ period: match });
                }}
              >
                <SelectTrigger
                  className="w-full sm:w-48"
                  aria-label={t("analytics_page.period", "Period")}
                >
                  <CalendarRange
                    className="mr-1.5 h-3.5 w-3.5 text-muted-foreground"
                    aria-hidden="true"
                  />
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {PERIOD_PRESETS.map((p) => (
                    <SelectItem key={p} value={p}>
                      {presetLabels[p]}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              <span className="text-sm text-muted-foreground">
                {periodLabel}
              </span>
              <BranchScopeSelector
                value={branchPublicId}
                onChange={setBranchPublicId}
              />
              <Button
                variant="outline"
                size="sm"
                onClick={handleExport}
                disabled={!overview.data}
              >
                <Download className="mr-2 h-4 w-4" />
                {t("executive_dashboard.export_csv", "Export CSV")}
              </Button>
              <Button
                variant="outline"
                size="sm"
                onClick={() => setDigestOpen(true)}
              >
                <Mail className="mr-2 h-4 w-4" />
                {t("digest_dialog.trigger", "Email digest")}
              </Button>
              <PrintAction />
            </div>
          }
        />

        {digestOpen && (
          <DashboardDigestDialog
            open={digestOpen}
            onClose={() => setDigestOpen(false)}
            branchPublicId={branchPublicId}
          />
        )}

        <Tabs value={tab} onValueChange={setTab}>
          <TabsList>
            <TabsTrigger value="overview">
              {t("analytics_page.overview")}
            </TabsTrigger>
            <TabsTrigger value="attendance">{t("nav.attendance")}</TabsTrigger>
            <TabsTrigger value="payroll">{t("nav.payroll")}</TabsTrigger>
            <TabsTrigger value="workforce">
              {t("analytics_page.workforce")}
            </TabsTrigger>
          </TabsList>

          <TabsContent value="overview" className="mt-4">
            <LazyOverviewTab
              branchPublicId={branchPublicId}
              period={period}
              periodLabel={periodLabel}
            />
          </TabsContent>
          <TabsContent value="attendance" className="mt-4">
            <LazyAttendanceTab
              branchPublicId={branchPublicId}
              range={period.current}
            />
          </TabsContent>
          <TabsContent value="payroll" className="mt-4">
            <LazyPayrollTab
              branchPublicId={branchPublicId}
              range={period.current}
            />
          </TabsContent>
          <TabsContent value="workforce" className="mt-4">
            <LazyWorkforceTab branchPublicId={branchPublicId} />
          </TabsContent>
        </Tabs>
      </div>
    </RoleGate>
  );
}

function ChartSkeleton() {
  return (
    <div className="space-y-6">
      <div className="grid gap-4 sm:grid-cols-4">
        {Array.from({ length: 4 }).map((_, i) => (
          <Skeleton key={i} className="h-28" />
        ))}
      </div>
      <Skeleton className="h-80 w-full" />
    </div>
  );
}
