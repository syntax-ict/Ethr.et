"use client";

import { Skeleton } from "@/components/ui/skeleton";
import { QueryBoundary } from "@/components/patterns/QueryBoundary";
import {
  useExecutivePayroll,
  useExecutiveForecast,
} from "@/features/dashboard/executive-api";
import { useT } from "@/lib/i18n/useT";
import { useOptionalCalendar } from "@/lib/calendar/calendar-context";
import { storedPeriodLabel } from "@/lib/calendar/stored-period-label";
import { Wallet } from "lucide-react";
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
  ChartLegend,
  axisProps,
  gridProps,
  seriesColor,
  tooltipProps,
  useSeriesMotion,
} from "@/components/dashboard/chart-theme";
import {
  ChartCard,
  ChartPicture,
  ChartTable,
} from "@/components/dashboard/chart-card";
import { StatCard } from "@/components/dashboard/stat-card";
import { CompactCurrency } from "@/components/shared/currency-display";
import { birrTick, birrTooltip } from "./axis-format";
import { formatETB } from "@/lib/utils/currency";
import type { DateRange } from "./period";

export function PayrollTab({
  branchPublicId,
  range,
}: {
  branchPublicId?: string;
  range: DateRange;
}) {
  const { t, locale } = useT();
  const calendar = useOptionalCalendar()?.calendar ?? "gregorian";
  // Each point is a run's stored English label ("October 2026"); the axis
  // names the month in the reader's calendar and language instead.
  const periodName = (stored: string) =>
    storedPeriodLabel(stored, calendar, locale);
  const query = useExecutivePayroll({ branchPublicId, ...range });
  const forecast = useExecutiveForecast(branchPublicId);
  const motion = useSeriesMotion();

  // isEmpty is disabled: each chart below hides itself when it has no rows, so
  // the tab as a whole is never "empty".
  return (
    <QueryBoundary
      query={query}
      loading={
        <div className="space-y-6">
          <div className="grid gap-4 sm:grid-cols-3">
            {Array.from({ length: 3 }).map((_, i) => (
              <Skeleton key={i} className="h-32 rounded-xl" />
            ))}
          </div>
          <Skeleton className="h-80 w-full rounded-xl" />
        </div>
      }
      isEmpty={() => false}
    >
      {(data) => (
        <div className="space-y-6">
          {data.totals && (
            <div className="print-grid grid gap-4 [--print-cols:3] sm:grid-cols-3">
              <StatCard
                icon={Wallet}
                label={t("analytics_page.total_gross")}
                value={
                  <CompactCurrency cents={data.totals.total_gross_cents} />
                }
                tone="primary"
              />
              <StatCard
                icon={Wallet}
                label={t("analytics_page.total_net")}
                value={<CompactCurrency cents={data.totals.total_net_cents} />}
                tone="success"
              />
              <StatCard
                icon={Wallet}
                label={t("payroll_detail_page.total_tax")}
                value={<CompactCurrency cents={data.totals.total_tax_cents} />}
                tone="warning"
              />
            </div>
          )}

          {/* Net and deductions stack to the gross, so one bar per month
              reads as the cost and its split; two bars side by side read
              as two costs (charts upgrade, 2026-11-04). */}
          {data.monthly_trend && data.monthly_trend.length > 0 && (
            <ChartCard
              title={t("analytics_page.monthly_payroll_cost")}
              description={
                (forecast.data?.payroll_gross.projected.length ?? 0) > 0
                  ? t(
                      "executive_dashboard.forecast_subtitle",
                      "Dashed bars are a simple trend projection, not a guarantee.",
                    )
                  : undefined
              }
            >
              {(view) =>
                view === "table" ? (
                  <ChartTable
                    caption={t("analytics_page.monthly_payroll_cost")}
                    columns={[
                      { key: "period", label: t("common.month", "Month") },
                      {
                        key: "gross",
                        label: t("analytics_page.gross", "Gross"),
                        numeric: true,
                      },
                      {
                        key: "net",
                        label: t("analytics_page.net", "Net"),
                        numeric: true,
                      },
                      {
                        key: "deductions",
                        label: t("analytics_page.deductions", "Deductions"),
                        numeric: true,
                      },
                      {
                        key: "projected",
                        label: t(
                          "executive_dashboard.projected_gross",
                          "Projected gross",
                        ),
                        numeric: true,
                      },
                    ]}
                    rows={[
                      ...data.monthly_trend.map((m) => ({
                        period: periodName(m.period),
                        gross: formatETB(m.gross_cents),
                        net: formatETB(m.net_cents),
                        deductions: formatETB(m.gross_cents - m.net_cents),
                        projected: "",
                      })),
                      ...(forecast.data?.payroll_gross.projected ?? []).map(
                        (p) => ({
                          period: periodName(p.label),
                          gross: "",
                          net: "",
                          deductions: "",
                          projected: formatETB(p.value),
                        }),
                      ),
                    ]}
                  />
                ) : (
                  <>
                    <ChartLegend
                      className="mb-3"
                      items={[
                        {
                          label: t("analytics_page.net", "Net"),
                          color: seriesColor(1),
                        },
                        {
                          label: t("analytics_page.deductions", "Deductions"),
                          color: seriesColor(0),
                        },
                        ...((forecast.data?.payroll_gross.projected.length ??
                          0) > 0
                          ? [
                              {
                                label: t(
                                  "executive_dashboard.projected_gross",
                                  "Projected gross",
                                ),
                                color: `color-mix(in srgb, ${seriesColor(0)} 35%, transparent)`,
                              },
                            ]
                          : []),
                      ]}
                    />
                    <ChartPicture>
                      <ResponsiveContainer width="100%" height={300}>
                        <BarChart
                          barGap={4}
                          data={[
                            ...data.monthly_trend.map((m) => ({
                              period: periodName(m.period),
                              Net: m.net_cents / 100,
                              Deductions: (m.gross_cents - m.net_cents) / 100,
                            })),
                            ...(
                              forecast.data?.payroll_gross.projected ?? []
                            ).map((p) => ({
                              period: periodName(p.label),
                              Projected: p.value / 100,
                            })),
                          ]}
                        >
                          <CartesianGrid {...gridProps} />
                          <XAxis dataKey="period" {...axisProps} />
                          <YAxis
                            {...axisProps}
                            tickFormatter={(v: number) => birrTick(v, locale)}
                            width={48}
                          />
                          <Tooltip {...tooltipProps} formatter={birrTooltip} />
                          <Bar
                            dataKey="Net"
                            name={t("analytics_page.net", "Net")}
                            stackId="cost"
                            fill={seriesColor(1)}
                            maxBarSize={28}
                            {...motion}
                          />
                          <Bar
                            dataKey="Deductions"
                            name={t("analytics_page.deductions", "Deductions")}
                            stackId="cost"
                            fill={seriesColor(0)}
                            radius={[4, 4, 0, 0]}
                            maxBarSize={28}
                            {...motion}
                          />
                          <Bar
                            dataKey="Projected"
                            name={t(
                              "executive_dashboard.projected_gross",
                              "Projected gross",
                            )}
                            fill={seriesColor(0)}
                            fillOpacity={0.35}
                            radius={[4, 4, 0, 0]}
                            maxBarSize={28}
                            {...motion}
                          />
                        </BarChart>
                      </ResponsiveContainer>
                    </ChartPicture>
                  </>
                )
              }
            </ChartCard>
          )}

          {data.overtime_trend && data.overtime_trend.length > 0 && (
            <ChartCard title={t("analytics_page.overtime_trend")}>
              {(view) =>
                view === "table" ? (
                  <ChartTable
                    caption={t("analytics_page.overtime_trend")}
                    columns={[
                      { key: "period", label: t("common.month", "Month") },
                      {
                        key: "overtime",
                        label: t("analytics_page.overtime_trend"),
                        numeric: true,
                      },
                    ]}
                    rows={data.overtime_trend.map((o) => ({
                      period: periodName(o.period),
                      overtime: formatETB(o.overtime_cents),
                    }))}
                  />
                ) : (
                  <ChartPicture>
                    <ResponsiveContainer width="100%" height={300}>
                      <BarChart
                        data={data.overtime_trend.map((o) => ({
                          period: periodName(o.period),
                          Overtime: o.overtime_cents / 100,
                        }))}
                      >
                        <CartesianGrid {...gridProps} />
                        <XAxis dataKey="period" {...axisProps} />
                        <YAxis
                          {...axisProps}
                          tickFormatter={(v: number) => birrTick(v, locale)}
                          width={48}
                        />
                        <Tooltip {...tooltipProps} formatter={birrTooltip} />
                        <Bar
                          dataKey="Overtime"
                          name={t("analytics_page.overtime_trend")}
                          fill={seriesColor(2)}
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

          <div className="grid gap-6 lg:grid-cols-2">
            {data.by_department && data.by_department.length > 0 && (
              <ChartCard title={t("analytics_page.payroll_by_department")}>
                {(view) =>
                  view === "table" ? (
                    <ChartTable
                      caption={t("analytics_page.payroll_by_department")}
                      columns={[
                        {
                          key: "name",
                          label: t("analytics_page.payroll_by_department"),
                        },
                        {
                          key: "gross",
                          label: t("analytics_page.gross", "Gross"),
                          numeric: true,
                        },
                      ]}
                      rows={data.by_department.map((d) => ({
                        name: d.department,
                        gross: formatETB(d.total_gross_cents),
                      }))}
                    />
                  ) : (
                    <ChartPicture>
                      <ResponsiveContainer width="100%" height={300}>
                        <BarChart
                          layout="vertical"
                          data={data.by_department.map((d) => ({
                            name: d.department,
                            value: d.total_gross_cents / 100,
                          }))}
                        >
                          <CartesianGrid {...gridProps} />
                          <XAxis
                            type="number"
                            {...axisProps}
                            tickFormatter={(v: number) => birrTick(v, locale)}
                          />
                          <YAxis
                            type="category"
                            dataKey="name"
                            {...axisProps}
                            width={110}
                          />
                          <Tooltip {...tooltipProps} formatter={birrTooltip} />
                          <Bar
                            dataKey="value"
                            name={t("analytics_page.gross", "Gross")}
                            fill={seriesColor(0)}
                            radius={[0, 4, 4, 0]}
                            maxBarSize={22}
                            {...motion}
                          />
                        </BarChart>
                      </ResponsiveContainer>
                    </ChartPicture>
                  )
                }
              </ChartCard>
            )}

            {data.by_cost_center && data.by_cost_center.length > 0 && (
              <ChartCard title={t("analytics_page.payroll_by_cost_center")}>
                {(view) =>
                  view === "table" ? (
                    <ChartTable
                      caption={t("analytics_page.payroll_by_cost_center")}
                      columns={[
                        {
                          key: "name",
                          label: t("analytics_page.payroll_by_cost_center"),
                        },
                        {
                          key: "gross",
                          label: t("analytics_page.gross", "Gross"),
                          numeric: true,
                        },
                      ]}
                      rows={data.by_cost_center.map((d) => ({
                        name: d.cost_center,
                        gross: formatETB(d.total_gross_cents),
                      }))}
                    />
                  ) : (
                    <ChartPicture>
                      <ResponsiveContainer width="100%" height={300}>
                        <BarChart
                          layout="vertical"
                          data={data.by_cost_center.map((c) => ({
                            name: c.cost_center,
                            value: c.total_gross_cents / 100,
                          }))}
                        >
                          <CartesianGrid {...gridProps} />
                          <XAxis
                            type="number"
                            {...axisProps}
                            tickFormatter={(v: number) => birrTick(v, locale)}
                          />
                          <YAxis
                            type="category"
                            dataKey="name"
                            {...axisProps}
                            width={110}
                          />
                          <Tooltip {...tooltipProps} formatter={birrTooltip} />
                          <Bar
                            dataKey="value"
                            name={t("analytics_page.gross", "Gross")}
                            fill={seriesColor(3)}
                            radius={[0, 4, 4, 0]}
                            maxBarSize={22}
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
        </div>
      )}
    </QueryBoundary>
  );
}
