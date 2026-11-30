/**
 * The one answer to "what colour is this status".
 *
 * Until 2026-10-20 there were two, and they disagreed: `StatusBadge` drew a
 * suspended employee amber and `statusBadgeClass()` drew a suspended
 * organisation red; cancelled was grey in one and red in the other; draft grey
 * and blue. A payroll run that was calculated and still waiting for approval
 * shared its green with one that had been approved
 * (FRONTEND_REDESIGN_PLAN.md, problem 5).
 *
 * The rules this table follows, so the next status lands in the right row:
 * - success: done and good (approved, paid, present, active).
 * - warning: needs someone's attention or action, or is reversible trouble
 *   (pending, late, probation, suspended, trial).
 * - error: failed, refused or terminal and bad (rejected, failed, terminated).
 * - info: in motion, nothing wrong (processing, hired, on leave).
 * - neutral: closed or not started, no judgement (draft, cancelled, retired).
 *
 * Every tone renders with a soft pair from `globals.css`, which
 * `design-token-contrast.test.ts` holds to AA in all three themes. The old
 * `statusBadgeClass()` drew coloured text on a 10% tint of itself, which
 * nothing measured.
 */

export type StatusTone =
  "success" | "warning" | "error" | "info" | "primary" | "neutral";

/** A status whose meaning depends on what it is the status of. */
export type StatusDomain =
  | "payroll_run"
  | "announcement"
  | "integrity_severity"
  | "leave_request"
  | "vacancy"
  | "device"
  | "device_command"
  | "recruitment_stage"
  | "support_request"
  | "voice_concern"
  | "timesheet_code"
  | "timesheet_period"
  | "next_step"
  | "compliance_check"
  | "pay_difference"
  | "data_export"
  | "operations"
  | "webhook_delivery"
  | "sign_in";

const TONES: Record<string, StatusTone> = {
  active: "success",
  approved: "success",
  completed: "success",
  confirmed: "success",
  healthy: "success",
  online: "success",
  paid: "success",
  present: "success",

  early_leave: "warning",
  late: "warning",
  pending: "warning",
  probation: "warning",
  suspended: "warning",
  trial: "warning",
  warning: "warning",

  absent: "error",
  error: "error",
  failed: "error",
  overdue: "error",
  rejected: "error",
  terminated: "error",
  unhealthy: "error",
  voided: "error",

  created: "info",
  hired: "info",
  on_leave: "info",
  processing: "info",

  cancelled: "neutral",
  draft: "neutral",
  offline: "neutral",
  resigned: "neutral",
  retired: "neutral",
  unknown: "neutral",
};

const DOMAIN_TONES: Record<StatusDomain, Record<string, StatusTone>> = {
  // A completed run is calculated and waiting for someone to approve it, so
  // it reads like `pending`, not like the approved run beside it. A completed
  // loan is repaid, which is why this is per domain and not in TONES.
  payroll_run: { completed: "warning" },
  // A story waiting for its time is in motion, a live one is done and good,
  // an archived one is closed. Draft is neutral in the shared table.
  announcement: {
    scheduled: "info",
    published: "success",
    archived: "neutral",
  },
  // How much a flagged punch matters. `low` is information, not a fault.
  integrity_severity: { high: "error", medium: "warning", low: "neutral" },
  // A request still waiting is amber, as it is everywhere else.
  leave_request: { approved: "success", pending: "warning", rejected: "error" },
  // A closed vacancy is paused and can be reopened, so it is not grey.
  vacancy: { open: "success", draft: "neutral", closed: "warning" },
  // `quiet` is a terminal that only sends: heard from today, not in 15 minutes.
  device: {
    online: "success",
    quiet: "info",
    offline: "neutral",
    error: "error",
    pending: "warning",
  },
  device_command: {
    pending: "warning",
    sent: "info",
    done: "success",
    failed: "error",
    cancelled: "neutral",
  },
  // A rejected or withdrawn applicant is closed, not a fault, so it is grey
  // here although `rejected` is red in the shared table; `hired` is the good
  // outcome of the process, where the shared table calls it merely in motion.
  recruitment_stage: {
    applied: "neutral",
    screening: "info",
    interview: "info",
    offer: "warning",
    hired: "success",
    rejected: "neutral",
    withdrawn: "neutral",
  },
  support_request: { open: "info", answered: "warning", resolved: "success" },
  voice_concern: {
    new: "info",
    in_review: "warning",
    resolved: "success",
    closed: "neutral",
  },
  // A timesheet cell: worked is green, a thing to look at amber, a leave blue,
  // a day with no work expected grey.
  timesheet_code: {
    present: "success",
    late: "warning",
    early_leave: "warning",
    missing_punch: "warning",
    absent: "error",
    annual_leave: "info",
    sick_leave: "info",
    maternity_leave: "info",
    other_leave: "info",
    field_duty: "info",
    half_day_leave: "info",
    holiday: "neutral",
    rest_day: "neutral",
  },
  timesheet_period: {
    paid: "success",
    part_paid: "info",
    exceptions: "warning",
    reconciled: "success",
    open: "neutral",
  },
  next_step: { blocker: "error", warning: "warning", info: "info" },
  compliance_check: { ok: "success", warning: "warning", error: "error" },
  pay_difference: {
    pending: "warning",
    open: "info",
    failed: "error",
    settled: "success",
    dismissed: "neutral",
    superseded: "neutral",
  },
  data_export: {
    queued: "info",
    running: "info",
    ready: "success",
    failed: "error",
    expired: "neutral",
  },
  // `unknown` is not a fault, so it stays grey.
  operations: {
    ok: "success",
    warning: "warning",
    critical: "error",
    unknown: "neutral",
  },
  // A delivery attempt: a 2xx answer, any other answer, or no answer at all.
  webhook_delivery: {
    delivered: "success",
    http_error: "warning",
    no_response: "error",
  },
  sign_in: { none: "neutral", invited: "info" },
};

/** The statuses a domain names, for tests and documentation. */
export function domainStatuses(domain: StatusDomain): string[] {
  return Object.keys(DOMAIN_TONES[domain]);
}

export interface ToneClasses {
  /** Background and text for a badge or pill. */
  badge: string;
  /** The small dot drawn before the label; empty for neutral. */
  dot: string;
  /** A solid fill for a dot or a swatch; unlike `dot`, never empty. */
  solid: string;
  bg: string;
  text: string;
  border: string;
}

const CLASSES: Record<StatusTone, ToneClasses> = {
  success: {
    badge: "bg-success-soft text-success-on-soft",
    dot: "bg-status-success",
    solid: "bg-status-success",
    bg: "bg-success-soft",
    text: "text-success-on-soft",
    border: "border-success-edge",
  },
  warning: {
    badge: "bg-warning-soft text-warning-on-soft",
    dot: "bg-status-warning",
    solid: "bg-status-warning",
    bg: "bg-warning-soft",
    text: "text-warning-on-soft",
    border: "border-warning-edge",
  },
  error: {
    badge: "bg-destructive-soft text-destructive-on-soft",
    dot: "bg-status-error",
    solid: "bg-status-error",
    bg: "bg-destructive-soft",
    text: "text-destructive-on-soft",
    border: "border-destructive-edge",
  },
  info: {
    badge: "bg-info-soft text-info-on-soft",
    dot: "bg-status-info",
    solid: "bg-status-info",
    bg: "bg-info-soft",
    text: "text-info-on-soft",
    border: "border-info-edge",
  },
  primary: {
    badge: "bg-primary-soft text-primary-on-soft",
    dot: "bg-interactive-primary",
    solid: "bg-interactive-primary",
    bg: "bg-primary-soft",
    text: "text-primary-on-soft",
    border: "border-primary-edge",
  },
  neutral: {
    badge: "bg-neutral-soft text-neutral-on-soft",
    dot: "",
    solid: "bg-muted-foreground",
    bg: "bg-neutral-soft",
    text: "text-neutral-on-soft",
    border: "border-neutral-edge",
  },
};

/**
 * A status whose word depends on what it describes. A payroll run's
 * `completed` means calculated and waiting for approval; "Completed" read as
 * finished, beside an approved run that is.
 */
const DOMAIN_LABEL_KEYS: Partial<Record<StatusDomain, Record<string, string>>> =
  {
    payroll_run: { completed: "status.payroll_run.completed" },
    announcement: {
      draft: "announcements.status_draft",
      published: "announcements.status_published",
      archived: "announcements.status_archived",
      // The plain word, not `announcements.status_scheduled` ("Scheduled for
      // :date"): a key this table names is rendered with no replacements, so a
      // placeholder would reach the reader as the literal `:date`. A caller that
      // has the date passes `StatusBadge`'s `label` instead, as the
      // announcements page does.
      scheduled: "announcements.scheduled",
    },
  };

/** The translation key for a status's label. */
export function statusLabelKeyOf(
  status: string,
  domain?: StatusDomain,
): string {
  return (
    (domain && DOMAIN_LABEL_KEYS[domain]?.[status.toLowerCase()]) ||
    `status.${status}`
  );
}

export function statusToneOf(
  status: string,
  domain?: StatusDomain,
): StatusTone {
  const key = status.toLowerCase();
  return (domain && DOMAIN_TONES[domain][key]) || TONES[key] || "neutral";
}

export function toneClasses(tone: StatusTone): ToneClasses {
  return CLASSES[tone];
}

/** The classes for a status, in one call: `statusToneOf` then `toneClasses`. */
export function statusClasses(
  status: string,
  domain?: StatusDomain,
): ToneClasses {
  return CLASSES[statusToneOf(status, domain)];
}

/** Every status the table names, for tests and documentation. */
export const KNOWN_STATUSES: readonly string[] = Object.keys(TONES);
