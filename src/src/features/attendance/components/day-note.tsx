"use client";

import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { CalendarOff, Gift, PartyPopper, Plane } from "lucide-react";
import { localizedName } from "@/lib/i18n/localizedName";
import { useT } from "@/lib/i18n/useT";
import { useDateFormatters } from "@/lib/hooks/useTenantTimezone";

/**
 * What the day is, as the API says it (`day` on `GET /attendance/my-shift` and
 * on every punch answer): a public holiday and its name, the weekend, another
 * rest day, approved leave. A working day says nothing.
 *
 * One component for every way of punching, so the web page, the phone, the QR
 * scan and the kiosk tell a person the same thing about the same day.
 */
export interface DayInfo {
  kind: string;
  weekend: boolean;
  holiday: { name: string; name_am?: string | null } | null;
}

type Translate = (
  key: string,
  fallback?: string,
  replacements?: Record<string, string | number>,
) => string;

export interface DayNoteText {
  kind: "holiday" | "weekend" | "day_off" | "on_leave";
  title: string;
  hint: string;
  /** A whole sentence of its own, shown after the hint. */
  checkedIn?: string;
}

/** The sentence for a day, or null on a working day (and where unknown). */
export function dayNoteText(
  day: DayInfo | null | undefined,
  t: Translate,
  locale: string,
  checkedIn?: { at?: string | null; formatTime: (iso: string) => string },
): DayNoteText | null {
  if (!day) return null;

  // A holiday or rest day on which the person is already checked in: say so,
  // so the note does not read as if nobody were at work.
  const checkedInSentence = checkedIn?.at
    ? t("attendance.punch.day_checked_in_at", "You checked in at :time.", {
        time: checkedIn.formatTime(checkedIn.at),
      })
    : undefined;

  const noShift = t(
    "attendance.punch.day_no_shift",
    "No shift is expected today.",
  );

  if (day.kind === "holiday") {
    return {
      kind: "holiday",
      title: t("attendance.punch.day_holiday", "Today is :name", {
        name: localizedName(day.holiday, locale) || "-",
      }),
      hint: t(
        "attendance.punch.day_holiday_hint",
        "A public holiday. No shift is expected today.",
      ),
      checkedIn: checkedInSentence,
    };
  }

  if (day.kind === "rest_day") {
    return day.weekend
      ? {
          kind: "weekend",
          title: t("attendance.punch.day_weekend", "Happy weekend"),
          hint: noShift,
          checkedIn: checkedInSentence,
        }
      : {
          kind: "day_off",
          title: t("attendance.punch.day_off", "Today is your day off"),
          hint: noShift,
          checkedIn: checkedInSentence,
        };
  }

  if (day.kind === "on_leave") {
    return {
      kind: "on_leave",
      title: t(
        "attendance.punch.day_on_leave",
        "You are on approved leave today",
      ),
      hint: noShift,
    };
  }

  return null;
}

const ICONS = {
  holiday: Gift,
  weekend: PartyPopper,
  day_off: CalendarOff,
  on_leave: Plane,
} as const;

interface DayNoteProps {
  day: DayInfo | null | undefined;
  /** When the person checked in today, if they are checked in now. */
  checkedInAt?: string | null;
  className?: string;
}

/**
 * The time formatter needs the tenant's zone (a query), so only a note that
 * has a check-in time to show pays for it: every other call, the kiosk
 * included, renders without it.
 */
function CheckedInDayNote(props: DayNoteProps) {
  const { formatTime } = useDateFormatters();
  return <DayNoteBody {...props} formatTime={formatTime} />;
}

export function DayNote(props: DayNoteProps) {
  return props.checkedInAt ? (
    <CheckedInDayNote {...props} />
  ) : (
    <DayNoteBody {...props} />
  );
}

function DayNoteBody({
  day,
  checkedInAt,
  formatTime,
  className,
}: DayNoteProps & { formatTime?: (iso: string) => string }) {
  const { t, locale } = useT();
  const note = dayNoteText(
    day,
    t,
    locale,
    formatTime ? { at: checkedInAt, formatTime } : undefined,
  );

  if (!note) return null;

  const Icon = ICONS[note.kind];

  return (
    <Alert
      variant="info"
      icon={false}
      role="status"
      data-day-kind={note.kind}
      className={className}
    >
      <div className="flex items-start gap-3">
        <Icon className="mt-0.5 h-5 w-5 shrink-0" aria-hidden="true" />
        <div className="min-w-0">
          <AlertTitle className="mb-0 text-base">{note.title}</AlertTitle>
          <AlertDescription className="opacity-90">
            {note.hint}
            {note.checkedIn ? (
              <span className="mt-1 block">{note.checkedIn}</span>
            ) : null}
          </AlertDescription>
        </div>
      </div>
    </Alert>
  );
}
