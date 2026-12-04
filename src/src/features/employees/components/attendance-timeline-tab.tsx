"use client";

import { useRef, useState, type KeyboardEvent } from "react";
import { X, CalendarRange, Clock as ClockIcon } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { DualCalendarDateInput } from "@/components/shared/dual-calendar-date-input";
import { Skeleton } from "@/components/ui/skeleton";
import { QueryBoundary } from "@/components/patterns/QueryBoundary";
import { cn } from "@/lib/utils";
import { useT } from "@/lib/i18n/useT";
import { formatFixed } from "@/lib/utils/number";
import { useDateFormatters } from "@/lib/hooks/useTenantTimezone";
import { todayIn } from "@/lib/utils/date";
import { toneClasses } from "@/lib/status/registry";
import {
  useEmployeeAttendanceTimeline,
  type AttendanceTimelineDay as TimelineDay,
} from "../api";

const STATUS_BG: Record<string, string> = {
  present: "bg-success hover:bg-success",
  late: "bg-warning hover:bg-warning",
  absent: "bg-destructive hover:bg-destructive",
  holiday: "bg-status-info hover:bg-status-info",
  on_leave: "bg-primary/60 hover:bg-primary/60",
  weekend: "bg-muted hover:bg-muted-foreground/20",
};

/** A Monday to Sunday run of dates, for naming the grid's rows. */
const WEEK_OF_DATES = [
  "2024-01-01",
  "2024-01-02",
  "2024-01-03",
  "2024-01-04",
  "2024-01-05",
  "2024-01-06",
  "2024-01-07",
];

/** `Y-m-d`, `days` before another `Y-m-d`. */
function daysBefore(day: string, days: number): string {
  const [y, m, d] = day.split("-").map(Number);
  return new Date(Date.UTC(y, m - 1, d - days)).toISOString().slice(0, 10);
}

/**
 * The timeline sends a punch as a bare `H:i:s` read in UTC, the server's
 * zone. Put it back on its day as an instant so it shows in the tenant's zone
 * and the reader's clock rather than as a UTC wall time.
 */
function punchInstant(date: string, time: string): string {
  return `${date}T${time.length === 5 ? `${time}:00` : time}Z`;
}

/**
 * Where an arrow key takes the heat map's focus. The grid is laid out in week
 * columns, Monday at the top, so Up and Down step a day within the column (and
 * on into the neighbouring week), and Left and Right step a week, to the same
 * weekday. `null` when the key does nothing or the move would leave the grid.
 */
function nextDayIndex(key: string, index: number, count: number) {
  const target =
    key === "ArrowDown"
      ? index + 1
      : key === "ArrowUp"
        ? index - 1
        : key === "ArrowRight"
          ? index + 7
          : key === "ArrowLeft"
            ? index - 7
            : key === "Home"
              ? 0
              : key === "End"
                ? count - 1
                : null;
  return target !== null && target >= 0 && target < count ? target : null;
}

/** A blank cell padding the grid out to whole Monday-to-Sunday weeks. */
const PADDING_DAY: TimelineDay = {
  date: "",
  status: "weekend",
  check_in: null,
  check_out: null,
  worked_minutes: null,
  source: null,
  late_minutes: null,
  is_weekend: true,
};

export function AttendanceTimelineTab({ employeeId }: { employeeId: string }) {
  const { t, locale } = useT();
  const { timeZone, formatDate, formatTime, formatWeekday } =
    useDateFormatters();
  // Today where the organisation is, not in the browser's zone or UTC.
  const [range, setRange] = useState<{ from: string; to: string }>(() => {
    const to = todayIn(timeZone);
    return { from: daysBefore(to, 90), to };
  });
  const [selectedDay, setSelectedDay] = useState<TimelineDay | null>(null);
  // The one day in the grid that is a tab stop; the arrow keys move it.
  const [activeDate, setActiveDate] = useState<string | null>(null);
  const dayButtons = useRef(new Map<string, HTMLButtonElement>());

  const query = useEmployeeAttendanceTimeline(employeeId, range);
  const { data } = query;

  // Until there is data, QueryBoundary decides between the skeleton and an
  // error with a retry. This used to be `isLoading || !data` → skeleton, so a
  // failed request (or a range the server rejected) was a skeleton forever,
  // with the range pickers that could have undone it no longer on screen.
  if (!data) {
    return (
      <Card>
        <CardContent className="p-6">
          <QueryBoundary
            query={query}
            loading={
              <>
                <Skeleton className="h-8 w-48 mb-4" />
                <Skeleton className="h-40 w-full" />
              </>
            }
          >
            {() => null}
          </QueryBoundary>
        </CardContent>
      </Card>
    );
  }

  const weeks: TimelineDay[][] = [];
  let currentWeek: TimelineDay[] = [];
  const firstDate = new Date(data.days[0]?.date ?? range.from);
  const firstDow = (firstDate.getUTCDay() + 6) % 7;
  for (let i = 0; i < firstDow; i++) {
    currentWeek.push(PADDING_DAY);
  }
  for (const day of data.days) {
    currentWeek.push(day);
    if (currentWeek.length === 7) {
      weeks.push(currentWeek);
      currentWeek = [];
    }
  }
  if (currentWeek.length > 0) {
    while (currentWeek.length < 7) {
      currentWeek.push(PADDING_DAY);
    }
    weeks.push(currentWeek);
  }

  const totalHoursWorked = formatFixed(
    data.totals.total_minutes_worked / 60,
    1,
    locale,
  );

  // The words the legend already uses, so a day's name matches its colour key.
  const statusLabels: Record<string, string> = {
    present: t("employee.attendance.present", "Present"),
    late: t("employee.attendance.late", "Late"),
    absent: t("employee.attendance.absent", "Absent"),
    holiday: t("employee.attendance.holiday", "Holiday"),
    on_leave: t("employee.attendance.on_leave", "On leave"),
    weekend: t("employee.attendance.weekend", "Rest day / no data"),
    upcoming: t("shift_assignments_page.upcoming", "Upcoming"),
    not_tracked: t("employee.attendance.not_recorded", "Not recorded"),
    not_employed: t("reports_page.timesheet.code.not_employed", "Not employed"),
  };
  const statusLabel = (status: string) =>
    statusLabels[status] ?? status.replace("_", " ");

  const hasDay = (date: string | null | undefined) =>
    date != null && data.days.some((d) => d.date === date);
  const lastWithData =
    [...data.days].reverse().find((d) => d.status !== "weekend") ??
    data.days[data.days.length - 1];
  const tabStopDate = hasDay(activeDate)
    ? activeDate
    : hasDay(selectedDay?.date)
      ? selectedDay?.date
      : lastWithData?.date;

  const onDayKeyDown = (event: KeyboardEvent, index: number) => {
    const next = nextDayIndex(event.key, index, data.days.length);
    if (next === null) return;
    event.preventDefault();
    const date = data.days[next].date;
    setActiveDate(date);
    dayButtons.current.get(date)?.focus();
  };

  return (
    <Card>
      <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <CardTitle className="text-base flex items-center gap-2">
            <CalendarRange className="h-4 w-4" />{" "}
            {t("employee.attendance.timeline_title", "Attendance Timeline")}
          </CardTitle>
          <p className="mt-1 text-xs text-muted-foreground">
            {t("employee.attendance.range", ":from to :to", {
              from: formatDate(data.range.from),
              to: formatDate(data.range.to),
            })}
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          <DualCalendarDateInput
            value={range.from}
            onChange={(v) => setRange((r) => ({ ...r, from: v }))}
            aria-label={t("audit_logs_page.from", "From")}
            className="w-80 max-w-full"
          />
          <DualCalendarDateInput
            value={range.to}
            onChange={(v) => setRange((r) => ({ ...r, to: v }))}
            aria-label={t("audit_logs_page.to", "To")}
            className="w-80 max-w-full"
          />
        </div>
      </CardHeader>
      <CardContent>
        <div className="mb-6 grid gap-3 sm:grid-cols-4">
          <TotalChip
            color="green"
            label={t("employee.attendance.present", "Present")}
            value={data.totals.present}
          />
          <TotalChip
            color="amber"
            label={t("employee.attendance.late", "Late")}
            value={data.totals.late}
          />
          <TotalChip
            color="red"
            label={t("employee.attendance.absent", "Absent")}
            value={data.totals.absent}
          />
          <TotalChip
            color="blue"
            label={t("employee.attendance.hours_worked", "Hours Worked")}
            value={totalHoursWorked}
            suffix="h"
          />
        </div>

        <div className="overflow-x-auto pb-2">
          <div className="flex gap-2">
            <div className="flex flex-col gap-1 pt-0">
              {WEEK_OF_DATES.map((d) => (
                <div
                  key={d}
                  className="h-4 text-caption font-medium text-muted-foreground leading-none flex items-center w-8"
                >
                  {formatWeekday(d)}
                </div>
              ))}
            </div>
            <div
              className="flex gap-1"
              role="group"
              aria-label={t(
                "employee.attendance.timeline_title",
                "Attendance Timeline",
              )}
            >
              {weeks.map((week, wi) => (
                <div key={wi} className="flex flex-col gap-1">
                  {week.map((day, di) => {
                    if (day.date === "") {
                      return (
                        <span
                          key={di}
                          aria-hidden="true"
                          className="h-4 w-4 rounded-sm bg-transparent"
                        />
                      );
                    }
                    const name = `${formatDate(day.date)}: ${statusLabel(day.status)}`;
                    const index = data.days.indexOf(day);
                    return (
                      <button
                        key={di}
                        type="button"
                        ref={(el) => {
                          if (el) dayButtons.current.set(day.date, el);
                          else dayButtons.current.delete(day.date);
                        }}
                        onClick={() => {
                          setSelectedDay(day);
                          setActiveDate(day.date);
                        }}
                        onFocus={() => setActiveDate(day.date)}
                        onKeyDown={(e) => onDayKeyDown(e, index)}
                        tabIndex={day.date === tabStopDate ? 0 : -1}
                        aria-pressed={selectedDay?.date === day.date}
                        aria-label={name}
                        title={name}
                        className={cn(
                          "h-4 w-4 rounded-sm transition-colors",
                          STATUS_BG[day.status] ?? "bg-muted",
                          "cursor-pointer ring-offset-1 hover:ring-2 hover:ring-primary focus-visible:ring-2 focus-visible:ring-primary",
                        )}
                      />
                    );
                  })}
                </div>
              ))}
            </div>
          </div>
        </div>

        <div className="mt-6 flex flex-wrap items-center gap-4 text-xs">
          <span className="text-muted-foreground">
            {t("employee.attendance.legend", "Legend:")}
          </span>
          <LegendDot
            color="green"
            label={t("employee.attendance.present", "Present")}
          />
          <LegendDot
            color="amber"
            label={t("employee.attendance.late", "Late")}
          />
          <LegendDot
            color="red"
            label={t("employee.attendance.absent", "Absent")}
          />
          <LegendDot
            color="blue"
            label={t("employee.attendance.holiday", "Holiday")}
          />
          <LegendDot
            color="leave"
            label={t("employee.attendance.on_leave", "On leave")}
          />
          <LegendDot
            color="gray"
            label={t("employee.attendance.weekend", "Rest day / no data")}
          />
        </div>

        {selectedDay && (
          <div className="mt-6 rounded-lg border p-4">
            <div className="flex items-start justify-between gap-2">
              <div>
                <p className="font-semibold text-foreground">
                  {formatDate(selectedDay.date)}
                </p>
                <p className="text-xs text-muted-foreground capitalize">
                  {statusLabel(selectedDay.status)}
                  {selectedDay.source && ` · ${selectedDay.source}`}
                </p>
              </div>
              <Button
                size="sm"
                variant="ghost"
                onClick={() => setSelectedDay(null)}
                aria-label={t("common.close", "Close")}
              >
                <X className="h-3 w-3" aria-hidden="true" />
              </Button>
            </div>
            {selectedDay.check_in && (
              <div className="mt-3 grid gap-2 sm:grid-cols-3 text-sm">
                <div className="flex items-center gap-2">
                  <ClockIcon className="h-3 w-3 text-status-success" />
                  <span className="text-muted-foreground">
                    {t("employee.attendance.in", "In:")}
                  </span>
                  <span className="font-mono">
                    {formatTime(
                      punchInstant(selectedDay.date, selectedDay.check_in),
                    )}
                  </span>
                </div>
                <div className="flex items-center gap-2">
                  <ClockIcon className="h-3 w-3 text-status-warning" />
                  <span className="text-muted-foreground">
                    {t("employee.attendance.out", "Out:")}
                  </span>
                  <span className="font-mono">
                    {selectedDay.check_out
                      ? formatTime(
                          punchInstant(selectedDay.date, selectedDay.check_out),
                        )
                      : "—"}
                  </span>
                </div>
                {selectedDay.worked_minutes != null && (
                  <div className="flex items-center gap-2">
                    <CalendarRange className="h-3 w-3 text-status-info" />
                    <span className="text-muted-foreground">
                      {t("employee.attendance.worked", "Worked:")}
                    </span>
                    <span className="font-mono">
                      {formatFixed(selectedDay.worked_minutes / 60, 1, locale)}h
                    </span>
                  </div>
                )}
              </div>
            )}
          </div>
        )}
      </CardContent>
    </Card>
  );
}

/**
 * Soft-container families rather than `bg-status-x/10 text-status-x`. Tinting
 * a colour and then setting text in that same colour is contrast-neutral by
 * construction — the same defect corrected in `Badge` and the avatar chips
 * (see UX_PHASE_F.md F-19). These pairs are verified in all three themes.
 */
const COLOR_TONE = {
  green: "success",
  amber: "warning",
  red: "error",
  blue: "info",
} as const;

function TotalChip({
  color,
  label,
  value,
  suffix,
}: {
  color: keyof typeof COLOR_TONE;
  label: string;
  value: string | number;
  suffix?: string;
}) {
  return (
    <div className={cn("rounded-lg p-3", toneClasses(COLOR_TONE[color]).badge)}>
      <p className="text-xs uppercase tracking-wider opacity-70">{label}</p>
      <p className="mt-1 text-2xl font-bold">
        {value}
        {suffix && <span className="text-sm ml-1">{suffix}</span>}
      </p>
    </div>
  );
}

/** The four status colours come from the registry; leave and gray are not statuses. */
function legendDot(color: string): string {
  if (color === "leave") return "bg-primary/60";
  if (color === "gray") return "bg-muted";
  return toneClasses(COLOR_TONE[color as keyof typeof COLOR_TONE]).dot;
}

function LegendDot({ color, label }: { color: string; label: string }) {
  return (
    <span className="flex items-center gap-1.5">
      <span className={cn("h-3 w-3 rounded-sm", legendDot(color))} />
      <span className="text-muted-foreground">{label}</span>
    </span>
  );
}
