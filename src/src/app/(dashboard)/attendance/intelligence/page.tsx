"use client";

import { StatCard, type StatTone } from "@/components/dashboard/stat-card";
import { useState } from "react";
import { useDateFormatters } from "@/lib/hooks/useTenantTimezone";
import { useCalendar } from "@/lib/calendar/calendar-context";
import { dateFromIso } from "@/lib/calendar/date-from-iso";
import {
  Activity,
  Clock,
  LogOut,
  AlertCircle,
  AlertTriangle,
} from "lucide-react";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { DualCalendarDateInput } from "@/components/shared/dual-calendar-date-input";
import { Label } from "@/components/ui/label";
import { Skeleton } from "@/components/ui/skeleton";
import { QueryBoundary } from "@/components/patterns/QueryBoundary";
import { Badge } from "@/components/ui/badge";
import { PageActions } from "@/components/shared/page-actions";
import { EmptyState } from "@/components/shared/empty-state";
import { SimpleTable } from "@/components/shared/simple-table";
import { RoleGate } from "@/components/shared/role-gate";
import { useAttendanceIntelligence } from "@/features/attendance/api";
import { useT } from "@/lib/i18n/useT";
import { todayIn } from "@/lib/utils/date";

export default function AttendanceIntelligencePage() {
  // Punch times render in the tenant's timezone, not the browser's — see
  // BASELINE §12g.
  const { formatTime, formatTimeOfDay, timeZone } = useDateFormatters();
  const { t, locale } = useT();
  const { formatDate } = useCalendar();
  // Today where the organisation is, not in UTC.
  const [date, setDate] = useState(() => todayIn(timeZone));

  const query = useAttendanceIntelligence(date);

  const data = query.data;

  return (
    // AttendanceIntelligenceController checks attendance.viewAll, which a
    // custom role can hold without the HR-admin tier (or lack within it).
    <RoleGate anyPermission={["viewAllAttendance"]}>
      <div className="space-y-6">
        <PageActions
          actions={
            <div className="flex flex-wrap items-center gap-2">
              {/* `htmlFor` + `id`: the caption read as a label but bound to
                  nothing, so the date control had no accessible name — a
                  critical axe violation on every theme (UX audit, 2026-10-08). */}
              <Label htmlFor="intelligence-date" className="text-xs">
                {t("attendance.intelligence_page.date_label")}:
              </Label>
              <DualCalendarDateInput
                id="intelligence-date"
                value={date}
                onChange={setDate}
                className="max-w-80 min-w-0 flex-1"
              />
            </div>
          }
        />

        <QueryBoundary
          query={query}
          loading={
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
              {Array.from({ length: 4 }).map((_, i) => (
                <Skeleton key={i} className="h-32 rounded-xl" />
              ))}
            </div>
          }
          isEmpty={() => false}
        >
          {() => (
            <>
              <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <Kpi
                  icon={AlertTriangle}
                  title={t("attendance.intelligence_page.anomalies")}
                  value={data?.anomalies?.count ?? 0}
                  color="danger"
                />
                <Kpi
                  icon={Clock}
                  title={t("attendance.intelligence_page.late_arrivals")}
                  value={data?.late_arrivals?.count ?? 0}
                  color="warning"
                />
                <Kpi
                  icon={LogOut}
                  title={t("attendance.intelligence_page.early_departures")}
                  value={data?.early_departures?.count ?? 0}
                  color="brand"
                />
                <Kpi
                  icon={AlertCircle}
                  title={t("attendance.intelligence_page.missing_punches")}
                  value={data?.missing_punches?.count ?? 0}
                  color="danger"
                />
              </div>

              <Card>
                <CardHeader>
                  <CardTitle className="text-base flex items-center gap-2">
                    <AlertTriangle className="h-4 w-4 text-destructive" />{" "}
                    {t("attendance.intelligence_page.anomalies")}
                  </CardTitle>
                </CardHeader>
                <CardContent className="p-0">
                  {(data?.anomalies?.records ?? []).length === 0 ? (
                    <EmptyState
                      icon={Activity}
                      title={t("attendance.intelligence_page.no_anomalies")}
                      description={t(
                        "attendance.intelligence_page.everyone_normal",
                      )}
                    />
                  ) : (
                    <SimpleTable
                      mobileCards
                      caption={t("attendance.intelligence_page.anomalies")}
                      headers={[
                        t("attendance.employee"),
                        t("attendance.intelligence_page.anomaly_types"),
                        t("attendance.intelligence_page.explanation"),
                      ]}
                      align={["left", "left", "left"]}
                      rows={data!.anomalies.records.map((r, i) => ({
                        key: r.employee_public_id || String(i),
                        cells: [
                          <span key="n" className="font-medium">
                            {r.employee_name}
                          </span>,
                          <div key="t" className="flex flex-wrap gap-1">
                            {r.types.map((type) => (
                              <Badge
                                key={type}
                                variant="outline"
                                className="bg-destructive-soft text-destructive-on-soft border-0"
                              >
                                {t(
                                  `attendance.intelligence_page.anomaly_${type}`,
                                  type,
                                )}
                              </Badge>
                            ))}
                          </div>,
                          <span
                            key="e"
                            className="text-muted-foreground text-xs"
                          >
                            {r.types.includes("excessive_hours") &&
                              t(
                                "attendance.intelligence_page.worked_explanation",
                                "Worked :worked (threshold :threshold)",
                                {
                                  worked: formatMinutes(r.worked_minutes),
                                  threshold: formatMinutes(
                                    data!.anomalies.thresholds
                                      .excessive_hours_minutes,
                                  ),
                                },
                              )}
                            {r.types.includes("excessive_hours") &&
                              r.types.includes("excessive_overtime") &&
                              " · "}
                            {r.types.includes("excessive_overtime") &&
                              t(
                                "attendance.intelligence_page.overtime_explanation",
                                "Overtime :overtime (threshold :threshold)",
                                {
                                  overtime: formatMinutes(r.overtime_minutes),
                                  threshold: formatMinutes(
                                    data!.anomalies.thresholds
                                      .excessive_overtime_minutes,
                                  ),
                                },
                              )}
                          </span>,
                        ],
                      }))}
                    />
                  )}
                </CardContent>
              </Card>

              <Card>
                <CardHeader>
                  <CardTitle className="text-base flex items-center gap-2">
                    <Clock className="h-4 w-4 text-warning" />{" "}
                    {t("attendance.intelligence_page.late_arrivals")}
                  </CardTitle>
                </CardHeader>
                <CardContent className="p-0">
                  {(data?.late_arrivals?.records ?? []).length === 0 ? (
                    <EmptyState
                      icon={Activity}
                      title={t("attendance.intelligence_page.no_late_arrivals")}
                      description={t(
                        "attendance.intelligence_page.everyone_on_time",
                      )}
                    />
                  ) : (
                    <SimpleTable
                      mobileCards
                      caption={t("attendance.intelligence_page.late_arrivals")}
                      headers={[
                        t("attendance.employee"),
                        t("attendance.intelligence_page.check_in_col"),
                        t("attendance.intelligence_page.shift_start"),
                        t("attendance.intelligence_page.late_by"),
                      ]}
                      align={["left", "left", "left", "right"]}
                      rows={data!.late_arrivals.records.map((r, i) => ({
                        key: String(i),
                        cells: [
                          <span key="n" className="font-medium">
                            {r.employee_name}
                          </span>,
                          <span key="ci" className="text-muted-foreground">
                            {r.check_in ? formatTime(r.check_in) : "—"}
                          </span>,
                          <span key="ss" className="text-muted-foreground">
                            {r.shift_start
                              ? formatTimeOfDay(r.shift_start)
                              : "—"}
                          </span>,
                          <Badge
                            key="m"
                            variant="outline"
                            className="bg-warning-soft text-warning-on-soft border-0"
                          >
                            +{r.minutes_late}{" "}
                            {t("attendance.intelligence_page.min")}
                          </Badge>,
                        ],
                      }))}
                    />
                  )}
                </CardContent>
              </Card>

              <div className="grid gap-6 lg:grid-cols-2">
                <Card>
                  <CardHeader>
                    <CardTitle className="text-base flex items-center gap-2">
                      <LogOut className="h-4 w-4 text-warning" />{" "}
                      {t("attendance.intelligence_page.early_departures")}
                    </CardTitle>
                  </CardHeader>
                  <CardContent>
                    {(data?.early_departures?.records ?? []).length === 0 ? (
                      <EmptyState
                        size="sm"
                        title={t(
                          "attendance.intelligence_page.no_early_departures",
                        )}
                      />
                    ) : (
                      <div className="space-y-1">
                        {data!.early_departures.records.map((r) => (
                          <div
                            key={r.public_id}
                            className="flex items-center justify-between rounded-lg border p-2 text-sm"
                          >
                            <span className="font-medium">
                              {r.employee?.name ?? "—"}
                            </span>
                            <span className="text-xs text-muted-foreground">
                              {r.check_out ? formatTime(r.check_out) : "—"}
                            </span>
                          </div>
                        ))}
                      </div>
                    )}
                  </CardContent>
                </Card>

                <Card>
                  <CardHeader>
                    <CardTitle className="text-base flex items-center gap-2">
                      <AlertCircle className="h-4 w-4 text-destructive" />{" "}
                      {t("attendance.intelligence_page.missing_punches")}
                    </CardTitle>
                  </CardHeader>
                  <CardContent>
                    {(data?.missing_punches?.records ?? []).length === 0 ? (
                      <EmptyState
                        size="sm"
                        title={t(
                          "attendance.intelligence_page.no_missing_punches",
                        )}
                      />
                    ) : (
                      <div className="space-y-1">
                        {data!.missing_punches.records.map((r) => (
                          <div
                            key={r.public_id}
                            className="flex items-center justify-between rounded-lg border p-2 text-sm"
                          >
                            <span className="font-medium">
                              {r.employee?.name ?? "—"}
                            </span>
                            <Badge variant="outline" className="text-caption">
                              {r.date
                                ? formatDate(dateFromIso(r.date), locale)
                                : "—"}
                            </Badge>
                          </div>
                        ))}
                      </div>
                    )}
                  </CardContent>
                </Card>
              </div>
            </>
          )}
        </QueryBoundary>
      </div>
    </RoleGate>
  );
}

/** The local colour names, as `StatCard` tones. */
const TONE: Record<string, StatTone> = {
  info: "info",
  success: "success",
  warning: "warning",
  neutral: "neutral",
  danger: "error",
  brand: "brand",
};

function formatMinutes(minutes: number): string {
  const hours = Math.floor(minutes / 60);
  const mins = minutes % 60;
  return `${hours}h ${mins}m`;
}

function Kpi({
  icon,
  title,
  value,
  color,
}: {
  icon: React.ComponentType<{ className?: string }>;
  title: string;
  value: number;
  color: string;
}) {
  return (
    <StatCard
      icon={icon}
      tone={TONE[color] ?? "primary"}
      label={title}
      value={value}
    />
  );
}
