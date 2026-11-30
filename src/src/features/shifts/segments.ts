import { toHHMM } from "./dates";

/**
 * A shift's work segments. An ordinary shift is one, `start_time` to
 * `end_time`. A split shift is two, `start_time` to `split_out_time` and
 * `split_in_time` to `end_time`, and the time between them is not paid.
 *
 * Every screen that prints a shift's hours goes through here, so a split shift
 * reads the same everywhere and an ordinary one is unchanged. The split fields
 * are optional on the input because some payloads (the rotation preview, the
 * timesheet's rules) do not carry them yet; absent reads as an ordinary shift.
 */
export interface ShiftHours {
  start_time: string;
  end_time: string;
  split_out_time?: string | null;
  split_in_time?: string | null;
  crosses_midnight?: boolean;
}

export interface ShiftSegment {
  start: string;
  end: string;
}

export function isSplitShift(shift: ShiftHours): boolean {
  return Boolean(shift.split_out_time) && Boolean(shift.split_in_time);
}

/** The work segments as `HH:MM`, in order. */
export function shiftSegments(shift: ShiftHours): ShiftSegment[] {
  if (!isSplitShift(shift)) {
    return [{ start: toHHMM(shift.start_time), end: toHHMM(shift.end_time) }];
  }

  return [
    { start: toHHMM(shift.start_time), end: toHHMM(shift.split_out_time) },
    { start: toHHMM(shift.split_in_time), end: toHHMM(shift.end_time) },
  ];
}

/**
 * "08:00–12:00, 14:00–18:00" in the reader's clock, or "08:00–18:00" for an
 * ordinary shift. `format` is `formatTimeOfDay` from `useDateFormatters()`;
 * an empty time stays empty rather than being formatted.
 */
export function formatShiftHours(
  shift: ShiftHours,
  format: (time: string) => string,
  dash = "–",
): string {
  return shiftSegments(shift)
    .map(({ start, end }) => `${format(start)}${dash}${format(end)}`)
    .join(", ");
}

function minutesOf(time: string): number {
  const [h, m] = toHHMM(time).split(":").map(Number);
  return h * 60 + m;
}

/** Minutes from `from` to `to` on a clock that may wrap past midnight. */
function minutesBetween(from: string, to: string, wraps: boolean): number {
  let mins = minutesOf(to) - minutesOf(from);
  if (wraps || mins < 0) mins += 24 * 60;
  return mins;
}

/** The unpaid minutes between the two segments; 0 for an ordinary shift. */
export function shiftGapMinutes(shift: ShiftHours): number {
  if (!isSplitShift(shift)) return 0;
  return minutesBetween(
    shift.split_out_time as string,
    shift.split_in_time as string,
    false,
  );
}

/**
 * Paid minutes of a scheduled day: the window, less the break, less the gap
 * between the segments. Mirrors `Shift::scheduledMinutesOn`.
 */
export function shiftWorkedMinutes(
  shift: ShiftHours,
  breakMinutes: number,
): number {
  // Derived from the times, as the server's `Shift::crossesMidnight()` does:
  // an end at or before the start is the next day. The stored flag is not read.
  const wraps = minutesOf(shift.end_time) <= minutesOf(shift.start_time);
  const window = minutesBetween(shift.start_time, shift.end_time, wraps);
  return window - breakMinutes - shiftGapMinutes(shift);
}

/** "8h" or "8h 30m". */
export function formatMinutesAsHours(mins: number): string {
  const h = Math.floor(mins / 60);
  const m = mins % 60;
  return m > 0 ? `${h}h ${m}m` : `${h}h`;
}

export const MIN_SEGMENT_MINUTES = 30;

export type SplitFieldError =
  "both" | "out_outside" | "in_outside" | "segment_short";

export interface SplitErrors {
  split_out_time?: SplitFieldError;
  split_in_time?: SplitFieldError;
}

/**
 * The server's split rules, so a mistake is named before the request:
 * both times or neither; the shift's start, the first segment's end, the
 * second segment's start and the shift's end in that order on a clock
 * unrolled from the start; each segment at least 30 minutes. Mirrors
 * `ShiftRules::validateSplitSegments`; the server stays the authority.
 */
export function validateSplit(shift: {
  start_time: string;
  end_time: string;
  split_out_time: string | null;
  split_in_time: string | null;
}): SplitErrors {
  const out = shift.split_out_time || null;
  const into = shift.split_in_time || null;

  if (out === null && into === null) return {};
  if (out === null) return { split_out_time: "both" };
  if (into === null) return { split_in_time: "both" };
  if (!shift.start_time || !shift.end_time) return {};

  const along = (time: string) =>
    (minutesOf(time) - minutesOf(shift.start_time) + 1440) % 1440;
  const endAlong = along(shift.end_time) === 0 ? 1440 : along(shift.end_time);
  const outAlong = along(out);
  const inAlong = along(into);

  if (outAlong <= 0 || outAlong >= endAlong)
    return { split_out_time: "out_outside" };
  if (inAlong <= outAlong || inAlong >= endAlong)
    return { split_in_time: "in_outside" };
  if (outAlong < MIN_SEGMENT_MINUTES)
    return { split_out_time: "segment_short" };
  if (endAlong - inAlong < MIN_SEGMENT_MINUTES)
    return { split_in_time: "segment_short" };

  return {};
}
