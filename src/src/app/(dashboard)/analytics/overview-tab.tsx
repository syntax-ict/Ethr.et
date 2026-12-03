"use client";

import { useState } from "react";
import { useT } from "@/lib/i18n/useT";
import { monthKeyLabel } from "./axis-format";
import { Users, TrendingUp, Wallet, UserCheck } from "lucide-react";
import { Skeleton } from "@/components/ui/skeleton";
import { QueryBoundary } from "@/components/patterns/QueryBoundary";
import {
  BarChart,
  Bar,
  XAxis,
  YAxis,
  CartesianGrid,
  Tooltip,
  ResponsiveContainer,
} from "recharts";
import {
  axisProps,
  gridProps,
  lineTooltipProps,
  seriesColor,
  tooltipProps,
  useSeriesMotion,
} from "@/components/dashboard/chart-theme";
import {
  ChartCard,
  ChartPicture,
  ChartTable,
} from "@/components/dashboard/chart-card";
import { useMediaQuery } from "@/lib/hooks/useMediaQuery";
import { StatCard } from "@/components/dashboard/stat-card";
import { CompactCurrency } from "@/components/shared/currency-display";
import { useExecutiveOverview } from "@/features/dashboard/executive-api";
import { ComplianceCard } from "@/features/dashboard/components/compliance-card";
import { DepartmentDrillDownDialog } from "@/features/dashboard/components/department-drilldown-dialog";
import type { Period } from "./period";

/** One decimal, so a change of rate reads as 2.4 rather than 2.4000000001. */
function oneDecimal(value: number): number {
  return Math.round(value * 10) / 10;
}

export function OverviewTab({
  branchPublicId,
  period,
  periodLabel,
}: {
  branchPublicId?: string;
  period: Period;
  periodLabel: string;
}) {
  const { t, locale } = useT();
  const query = useExecutiveOverview({ branchPublicId, ...period.current });
  // The same figures for the period before, to compare with. Its failure
  // only hides the comparisons, so it has no boundary of its own.
  const previous = useExecutiveOverview({
    branchPublicId,
    ...period.previous,
  }).data;
  const [drilldownDept, setDrilldownDept] = useState<string | null>(null);
  // Under 480 px the department bars are drawn sideways, with the names on
  // the left: upright, every name was forced onto the axis (`interval={0}`)
  // and they overlapped at 375 px (dashboard review, 2026-11-03, PR 8).
  const narrow = useMediaQuery("(max-width: 479px)");
  const motion = useSeriesMotion();
  const versus = t("analytics_page.vs_previous_period", "vs previous period");
  const points = ` ${t("analytics_page.points", "pts")}`;

  // isEmpty is disabled: each section below decides for itself whether it has
  // anything to show, so the dashboard as a whole is never "empty".
  return (
    <QueryBoundary
      query={query}
      loading={<OverviewSkeleton />}
      isEmpty={() => false}
    >
      {(data) => (
        <div className="space-y-6">
          <div className="print-grid grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
              icon={Users}
              label={t("analytics_page.headcount")}
              value={data.headcount.active}
              hint={t("analytics_page.headcount_total", ":count total", {
                count: data.headcount.total,
              })}
              tone="primary"
            />
            {/* The period's rate, against the days people were expected;
                null when no one was. Today's rate is the line underneath. */}
            <StatCard
              icon={UserCheck}
              label={t("analytics_page.attendance_rate")}
              value={
                data.attendance_rate.period == null
                  ? t("analytics_page.no_one_scheduled", "No one scheduled")
                  : `${data.attendance_rate.period}%`
              }
              hint={
                data.attendance_rate.today == null
                  ? t(
                      "analytics_page.no_one_scheduled_today",
                      "No one scheduled today",
                    )
                  : t("analytics_page.today_rate", "Today :rate%", {
                      rate: data.attendance_rate.today,
                    })
              }
              delta={
                data.attendance_rate.period != null &&
                previous?.attendance_rate.period != null
                  ? {
                      value: oneDecimal(
                        data.attendance_rate.period -
                          previous.attendance_rate.period,
                      ),
                      unit: points,
                      label: versus,
                    }
                  : undefined
              }
              tone="success"
            />
            {/* Payroll and exits are counts, so a period still running is
                not compared with a finished one. */}
            <StatCard
              icon={Wallet}
              label={t("analytics_page.payroll_net")}
              value={
                data.payroll_summary.net_cents > 0 ? (
                  <CompactCurrency cents={data.payroll_summary.net_cents} />
                ) : (
                  t("dashboard.payroll_not_run", "Not run yet")
                )
              }
              hint={periodLabel}
              delta={
                period.complete &&
                data.payroll_summary.net_cents > 0 &&
                (previous?.payroll_summary.net_cents ?? 0) > 0 &&
                previous
                  ? {
                      value: oneDecimal(
                        ((data.payroll_summary.net_cents -
                          previous.payroll_summary.net_cents) /
                          previous.payroll_summary.net_cents) *
                          100,
                      ),
                      label: versus,
                    }
                  : undefined
              }
              tone="info"
            />
            <StatCard
              icon={TrendingUp}
              label={t("analytics_page.turnover")}
              value={`${data.turnover.rate}%`}
              hint={t("analytics_page.exits_count", ":count exits", {
                count: data.turnover.exits,
              })}
              delta={
                period.complete && previous
                  ? {
                      value: oneDecimal(
                        data.turnover.rate - previous.turnover.rate,
                      ),
                      unit: points,
                      label: versus,
                      positiveIsGood: false,
                    }
                  : undefined
              }
              tone="warning"
            />
          </div>

          <div className="grid gap-6 lg:grid-cols-2">
            {data.headcount.by_department.length > 0 && (
              <ChartCard
                title={t("analytics_page.headcount_by_department")}
                description={t(
                  "executive_dashboard.click_to_drill_down",
                  "Click a bar for department detail",
                )}
              >
                {(view) =>
                  view === "table" ? (
                    <ChartTable
                      caption={t("analytics_page.headcount_by_department")}
                      columns={[
                        {
                          key: "department",
                          label: t("common.department", "Department"),
                        },
                        {
                          key: "count",
                          label: t("analytics_page.headcount"),
                          numeric: true,
                        },
                      ]}
                      rows={data.headcount.by_department.map((d) => ({
                        // The bar's drill-down, reachable without a mouse.
                        department: d.department_public_id ? (
                          <button
                            type="button"
                            className="rounded-sm text-left underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            onClick={() =>
                              setDrilldownDept(d.department_public_id ?? null)
                            }
                          >
                            {d.department}
                          </button>
                        ) : (
                          d.department
                        ),
                        count: d.count,
                      }))}
                    />
                  ) : (
                    <ResponsiveContainer
                      width="100%"
                      height={
                        narrow
                          ? Math.max(
                              260,
                              data.headcount.by_department.length * 32,
                            )
                          : 260
                      }
                    >
                      <BarChart
                        data={data.headcount.by_department.map((d) => ({
                          name: d.department,
                          value: d.count,
                          publicId: d.department_public_id,
                        }))}
                        layout={narrow ? "vertical" : "horizontal"}
                        margin={
                          narrow
                            ? { top: 0, right: 16, left: 0, bottom: 0 }
                            : undefined
                        }
                      >
                        <CartesianGrid
                          {...gridProps}
                          horizontal={!narrow}
                          vertical={narrow}
                        />
                        {narrow ? (
                          <>
                            <XAxis
                              type="number"
                              {...axisProps}
                              allowDecimals={false}
                            />
                            <YAxis
                              type="category"
                              dataKey="name"
                              {...axisProps}
                              width={104}
                              tickFormatter={(v: string) =>
                                v.length > 14 ? `${v.slice(0, 13)}…` : v
                              }
                            />
                          </>
                        ) : (
                          <>
                            <XAxis dataKey="name" {...axisProps} interval={0} />
                            <YAxis
                              {...axisProps}
                              allowDecimals={false}
                              width={36}
                            />
                          </>
                        )}
                        <Tooltip {...tooltipProps} />
                        <Bar
                          dataKey="value"
                          name={t("analytics_page.headcount")}
                          fill={seriesColor(0)}
                          radius={narrow ? [0, 6, 6, 0] : [6, 6, 0, 0]}
                          maxBarSize={narrow ? 22 : 48}
                          cursor="pointer"
                          {...motion}
                          onClick={(bar: {
                            payload?: { publicId?: string | null };
                          }) => {
                            const publicId = bar.payload?.publicId;
                            if (publicId) setDrilldownDept(publicId);
                          }}
                        />
                      </BarChart>
                    </ResponsiveContainer>
                  )
                }
              </ChartCard>
            )}

            {data.workforce_growth && (
              <ChartCard title={t("analytics_page.hires_over_time")}>
                {(view) =>
                  view === "table" ? (
                    <ChartTable
                      caption={t("analytics_page.hires_over_time")}
                      columns={[
                        { key: "month", label: t("common.month", "Month") },
                        {
                          key: "hires",
                          label: t("analytics_page.hires", "Hires"),
                          numeric: true,
                        },
                      ]}
                      rows={data.workforce_growth.map((m) => ({
                        month: monthKeyLabel(m.month, locale),
                        hires: m.hires,
                      }))}
                    />
                  ) : (
                    <ChartPicture>
                      <ResponsiveContainer width="100%" height={260}>
                        {/* Hires are whole numbers per month: bars. As an area
                      chart a month with no figure broke the line, and the
                      chart read as scattered dots (QA 2026-10-13). */}
                        <BarChart
                          data={data.workforce_growth}
                          margin={{ top: 8, right: 8, left: 0, bottom: 0 }}
                        >
                          <CartesianGrid {...gridProps} />
                          <XAxis
                            dataKey="month"
                            {...axisProps}
                            tickFormatter={(value) =>
                              monthKeyLabel(value, locale, "short")
                            }
                          />
                          <YAxis
                            {...axisProps}
                            allowDecimals={false}
                            width={36}
                          />
                          <Tooltip
                            {...lineTooltipProps}
                            labelFormatter={(label) =>
                              monthKeyLabel(label, locale)
                            }
                          />
                          <Bar
                            dataKey="hires"
                            name={t("analytics_page.hires", "Hires")}
                            fill={seriesColor(1)}
                            radius={[4, 4, 0, 0]}
                            maxBarSize={36}
                            {...motion}
                          />
                        </BarChart>
                      </ResponsiveContainer>
                    </ChartPicture>
                  )
                }
              </ChartCard>
            )}
          </div>

          {data.leave_utilization && (
            <ChartCard title={t("analytics_page.leave_utilization")}>
              <div className="grid grid-cols-1 gap-3 py-2 sm:grid-cols-3">
                <StatCard
                  label={t("analytics_page.entitled_days")}
                  value={data.leave_utilization.entitled_days}
                />
                <StatCard
                  label={t("analytics_page.used_days")}
                  value={data.leave_utilization.used_days}
                />
                <StatCard
                  label={t("analytics_page.utilization")}
                  value={
                    <span className="text-primary">
                      {data.leave_utilization.utilization_rate}%
                    </span>
                  }
                />
              </div>
            </ChartCard>
          )}

          <ComplianceCard branchPublicId={branchPublicId} />

          <DepartmentDrillDownDialog
            departmentPublicId={drilldownDept}
            branchPublicId={branchPublicId}
            onOpenChange={(open) => {
              if (!open) setDrilldownDept(null);
            }}
          />
        </div>
      )}
    </QueryBoundary>
  );
}

function OverviewSkeleton() {
  return (
    <div className="space-y-6">
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {Array.from({ length: 4 }).map((_, i) => (
          <Skeleton key={i} className="h-32 rounded-xl" />
        ))}
      </div>
      <div className="grid gap-6 lg:grid-cols-2">
        <Skeleton className="h-80 rounded-xl" />
        <Skeleton className="h-80 rounded-xl" />
      </div>
    </div>
  );
}
