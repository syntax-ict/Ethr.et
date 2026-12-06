import { addDaysIso } from "@/features/shifts/dates";
import type { ShiftAssignment } from "@/features/shifts/api";

/**
 * Which assignments another one has taken over, worked out from the list the
 * page already holds. It follows ShiftMatcher::governing(): within one level
 * (employee, department or branch) the assignment with the latest
 * `effective_from` in force on a day decides that day, so a later start
 * replaces an earlier one for the same assignee. Different levels never
 * replace each other here; priority between them is a different rule.
 */

type Span = Pick<ShiftAssignment, "effective_from" | "effective_to">;

export interface Replacement {
  by: ShiftAssignment;
  /** The replacing assignment has already begun, so it governs today. */
  started: boolean;
  /**
   * Set when the replacing assignment has a last day and this one runs past
   * it: this one governs again afterwards, so it is covered, not over.
   */
  until: string | null;
}

/** An assignment points at something the engine will use: ShiftMatcher::candidates() drops the rest. */
export function pointsAtActive(a: ShiftAssignment): boolean {
  return a.shift ? a.shift.is_active : (a.rotation?.is_active ?? false);
}

/** Last day not yet past: open-ended, or ending today or later. */
export function notFinished(a: Span, today: string): boolean {
  return !a.effective_to || a.effective_to >= today;
}

export function sameAssignee(
  a: Pick<ShiftAssignment, "assignee">,
  type: string,
  publicId: string,
): boolean {
  return a.assignee.type === type && a.assignee.public_id === publicId;
}

/** `from` takes over from `x` when it starts later and `x` is still running that day. */
function overtakes(x: Span, from: string): boolean {
  return (
    !!x.effective_from &&
    from > x.effective_from &&
    (!x.effective_to || x.effective_to >= from)
  );
}

/**
 * The assignment that takes `x` over, if any: the earliest later start for the
 * same assignee that points at something active and has not already finished
 * (one that ended in the past leaves `x` governing again).
 */
export function replacementOf(
  x: ShiftAssignment,
  all: ShiftAssignment[],
  today: string,
): Replacement | null {
  const { type, public_id } = x.assignee;
  if (!type || !public_id) return null;

  const by = all
    .filter(
      (y) =>
        y !== x &&
        y.effective_from !== null &&
        sameAssignee(y, type, public_id) &&
        pointsAtActive(y) &&
        notFinished(y, today) &&
        overtakes(x, y.effective_from),
    )
    .sort((a, b) =>
      (a.effective_from ?? "").localeCompare(b.effective_from ?? ""),
    )[0];

  if (!by) return null;

  const covered =
    !!by.effective_to && (!x.effective_to || x.effective_to > by.effective_to);

  return {
    by,
    started: (by.effective_from ?? "") <= today,
    until: covered ? by.effective_to : null,
  };
}

export interface PlannedChange {
  /** Existing assignments the new one takes over; each can end the day before. */
  replaced: { assignment: ShiftAssignment; endOn: string }[];
  /** Existing ones that start on or after the new first day, which cannot end before it. */
  blocked: ShiftAssignment[];
}

/**
 * What a new assignment starting `from` for this assignee would do to the ones
 * already in the list. `newIsActive` is false when the chosen shift is switched
 * off, which replaces nothing.
 */
export function planAssignment(
  all: ShiftAssignment[],
  assignee: { type: string; publicId: string },
  from: string,
  to: string,
  today: string,
  newIsActive: boolean,
): PlannedChange {
  const none: PlannedChange = { replaced: [], blocked: [] };
  if (!newIsActive || !assignee.publicId || !from) return none;

  const mine = all.filter(
    (a) =>
      sameAssignee(a, assignee.type, assignee.publicId) &&
      a.effective_from !== null &&
      notFinished(a, today),
  );

  return {
    replaced: mine
      .filter((a) => overtakes(a, from))
      .map((assignment) => ({ assignment, endOn: addDaysIso(from, -1) })),
    blocked: mine.filter(
      (a) =>
        (a.effective_from ?? "") >= from &&
        // A new assignment with a last day only meets the ones starting before it ends.
        (!to || (a.effective_from ?? "") <= to),
    ),
  };
}
