import type { CanFlag } from "@/lib/hooks/usePermissions";

export interface RouteMeta {
  label: string;
  description?: string;
  section?: string;
  /**
   * `labelKey` names the parent in the breadcrumb when the parent's own page
   * title would be the wrong word for it: `/settings` is both the hub and the
   * General page, so under it a trail would read "General settings".
   */
  parent?: { label: string; href: string; labelKey?: string };
  /**
   * The registry path this metadata came from, when it is not the URL itself —
   * a record page (`/employees/<ULID>`) borrows `/employees`. Translation keys
   * must be built from this, not from the URL: `route.employees.<ULID>` is in no
   * dictionary, so every record page fell back to English.
   */
  i18nPath?: string;
  /**
   * The same URL for someone without the `unless` ability, when the page then
   * shows only their own records. Its keys are `route.<path>.own.*`.
   */
  own?: { unless: CanFlag; label: string; description?: string };
}

/** The path a route's translation keys are built from. */
export function routeI18nPath(pathname: string, meta: RouteMeta): string {
  return meta.i18nPath ?? pathname;
}

/**
 * Breadcrumb + page-title metadata.
 *
 * `section` must name a section that actually exists in the sidebar
 * (`titleFallback` in lib/navigation/registry.ts). A breadcrumb naming a group
 * the user cannot find in the nav breaks the "you are here" contract it exists
 * to serve. The title bar asks the registry first and reads `section` only for
 * a page with no sidebar row of its own (`sidebarSectionOf`), and the
 * navigation registry test fails on a name the sidebar does not use:
 * Workspace · People · Time & attendance · Finance · Reports & analytics · Communication · Admin.
 */
export const ROUTE_META: Record<string, RouteMeta> = {
  "/dashboard": {
    label: "Dashboard",
    description: "Overview of your workspace activity and key metrics",
  },
  "/setup/guided": {
    label: "Setup Wizard",
    description: "Configure your workspace step by step",
  },

  // One URL, two pages. Whoever may view all attendance gets everyone's
  // records, filed under Operations; everyone else gets their own, filed under
  // Workspace. The page switches on the same ability, and so does its title:
  // an employee was told to "track and manage employee attendance records".
  "/attendance": {
    section: "Time & attendance",
    label: "Attendance",
    description:
      "Everyone's check-ins and check-outs, by day, source and status",
    own: {
      unless: "viewAllAttendance",
      label: "My Attendance",
      description: "Your check-ins, check-outs, and timesheet history",
    },
  },

  // ── Workspace (employee self-service) ──────────────────────────────
  "/attendance/mobile": {
    section: "Workspace",
    parent: { label: "My Attendance", href: "/attendance" },
    label: "Mobile Check-in",
    description: "Check in and out from your mobile device",
  },
  "/leave": {
    section: "Workspace",
    label: "Leave",
    description: "Submit and track leave requests",
  },
  "/payroll/payslips": {
    section: "Workspace",
    label: "My Payslips",
    description: "View and download your payslip history",
  },
  "/approvals": {
    section: "Workspace",
    label: "Approvals",
    description: "Pending requests that need your attention",
  },
  "/announcements": {
    section: "Communication",
    label: "Announcements",
    description: "Company-wide announcements and notices",
  },
  "/vacancies": {
    section: "People",
    label: "Vacancies",
    description: "Open positions in the organisation",
  },
  "/voice": {
    section: "Communication",
    label: "Voice",
    description: "Weekly pulse, speak-up and recognition",
  },
  "/voice/insights": {
    section: "Communication",
    parent: { label: "Voice", href: "/voice" },
    label: "Insights",
    description: "Pulse results and concerns for HR",
  },

  // ── People ───────────────────────────────────────────────────────
  "/employees": {
    section: "People",
    label: "Employees",
    description: "Manage your organisation's workforce",
  },
  "/employees/new": {
    section: "People",
    parent: { label: "Employees", href: "/employees" },
    label: "Add Employee",
    description: "Onboard a new team member",
  },
  "/employees/import": {
    section: "People",
    parent: { label: "Employees", href: "/employees" },
    label: "Import",
    description: "Bulk-import employees from a CSV file",
  },
  "/employees/duplicates": {
    section: "People",
    parent: { label: "Employees", href: "/employees" },
    label: "Possible duplicates",
    description: "Employees who may be one person recorded twice",
  },
  "/organization": {
    section: "People",
    label: "Organisation",
    description: "Manage departments, branches, and positions",
  },
  "/directory": {
    section: "People",
    label: "Directory",
    description: "Browse the employee directory",
  },

  // ── Operations ───────────────────────────────────────────────────
  "/attendance/team": {
    section: "Time & attendance",
    parent: { label: "Attendance", href: "/attendance" },
    label: "Team Attendance",
    description: "View and manage team attendance at a glance",
  },
  "/attendance/overtime-requests": {
    section: "Time & attendance",
    parent: { label: "Attendance", href: "/attendance" },
    label: "Overtime requests",
    description: "Ask to work overtime before the day",
  },
  "/attendance/corrections": {
    section: "Time & attendance",
    parent: { label: "Attendance", href: "/attendance" },
    label: "Corrections",
    description: "Review and approve attendance correction requests",
  },
  "/attendance/conflicts": {
    section: "Time & attendance",
    parent: { label: "Attendance", href: "/attendance" },
    label: "Conflicts",
    description: "Review attendance records that disagree about the same day",
  },
  "/attendance/integrity": {
    section: "Time & attendance",
    parent: { label: "Attendance", href: "/attendance" },
    label: "Integrity",
    description: "Review punches that could not be trusted on their face",
  },
  "/attendance/devices": {
    section: "Time & attendance",
    parent: { label: "Attendance", href: "/attendance" },
    label: "Phones",
    description:
      "The phones people punch with, and the ones waiting for approval",
  },
  "/attendance/visits": {
    section: "Time & attendance",
    parent: { label: "Attendance", href: "/attendance" },
    label: "Visits",
    description: "Stops field staff logged, with where and when",
  },
  "/attendance/photos": {
    section: "Time & attendance",
    parent: { label: "Attendance", href: "/attendance" },
    label: "Photos",
    description: "Review attendance selfies before they are deleted",
  },
  "/attendance/overtime": {
    section: "Time & attendance",
    parent: { label: "Attendance", href: "/attendance" },
    label: "Overtime",
    description: "Track and manage overtime hours and approvals",
  },
  "/attendance/intelligence": {
    section: "Time & attendance",
    parent: { label: "Attendance", href: "/attendance" },
    label: "Anomalies",
    description: "Attendance insights and anomaly detection",
  },
  "/attendance/import": {
    section: "Time & attendance",
    parent: { label: "Attendance", href: "/attendance" },
    label: "Import Records",
    description: "Bulk-import attendance records from a file",
  },
  "/attendance/scan": {
    section: "Time & attendance",
    parent: { label: "Attendance", href: "/attendance" },
    label: "Scan QR",
    description: "Scan employee QR codes for attendance",
  },
  "/attendance/qr": {
    section: "Time & attendance",
    parent: { label: "Attendance", href: "/attendance" },
    label: "QR Codes",
    description: "Generate and manage attendance QR codes",
  },
  "/attendance/kiosks": {
    section: "Time & attendance",
    parent: { label: "Attendance", href: "/attendance" },
    label: "Kiosks",
    description: "Configure self-service attendance kiosks",
  },
  "/shifts": {
    section: "Time & attendance",
    label: "Shifts & Schedules",
    description: "Define and manage work shift schedules",
  },
  "/shifts/roster": {
    section: "Time & attendance",
    parent: { label: "Shifts & Schedules", href: "/shifts" },
    label: "Roster",
    description: "View and manage shift rosters",
  },
  "/shifts/assignments": {
    section: "Time & attendance",
    parent: { label: "Shifts & Schedules", href: "/shifts" },
    label: "Assignments",
    description: "Assign employees to shifts",
  },
  "/shifts/rotations": {
    section: "Time & attendance",
    parent: { label: "Shifts & Schedules", href: "/shifts" },
    label: "Rotations",
    description: "Repeating multi-day shift patterns",
  },
  "/devices": {
    section: "Time & attendance",
    label: "Devices",
    description: "Manage biometric and timeclock devices",
  },
  "/devices/dashboard": {
    section: "Time & attendance",
    parent: { label: "Devices", href: "/devices" },
    label: "Device health",
    description: "Device status and connectivity overview",
  },

  // ── Finance ──────────────────────────────────────────────────────
  "/payroll": {
    section: "Finance",
    label: "Payroll Runs",
    description: "Process payroll runs and view history",
  },
  "/payroll/loans": {
    section: "Finance",
    parent: { label: "Payroll Runs", href: "/payroll" },
    label: "Loans",
    description: "Track and manage employee loans and deductions",
  },
  "/payroll/cost-sharing": {
    section: "Finance",
    parent: { label: "Payroll Runs", href: "/payroll" },
    label: "Cost Sharing",
    description:
      "Track higher-education cost-sharing repayments deducted through payroll",
  },
  "/reports": {
    section: "Reports & analytics",
    label: "Reports",
    description: "Generate and download operational reports",
  },
  "/reports/timesheet": {
    section: "Reports & analytics",
    parent: { label: "Reports", href: "/reports" },
    label: "Monthly timesheet",
    description:
      "Each person's day-by-day attendance for a month, with the figures payroll reads",
  },
  "/analytics": {
    section: "Reports & analytics",
    label: "Analytics",
    description: "Workforce analytics and trend dashboards",
  },

  // ── Admin ────────────────────────────────────────────────────────
  "/settings": {
    section: "Admin",
    label: "General settings",
    description: "Organisation, branding and workspace settings",
  },
  "/settings/attendance": {
    section: "Admin",
    parent: { label: "Settings", href: "/settings", labelKey: "nav.settings" },
    label: "Attendance Rules",
    description: "Configure attendance rules, grace periods, and policies",
  },
  "/settings/leave-types": {
    section: "Admin",
    parent: { label: "Settings", href: "/settings", labelKey: "nav.settings" },
    label: "Leave Types",
    description: "Define leave categories, accrual rules, and balances",
  },
  "/settings/opening-balances": {
    section: "Admin",
    parent: { label: "Settings", href: "/settings", labelKey: "nav.settings" },
    label: "Opening balances",
    description: "Leave and loan balances brought over from a previous system",
  },
  "/settings/approval-chains": {
    section: "Admin",
    parent: { label: "Settings", href: "/settings", labelKey: "nav.settings" },
    label: "Approval chains",
    description:
      "Who approves leave, attendance corrections and profile changes, step by step",
  },
  "/settings/exit-clearance": {
    section: "Admin",
    parent: { label: "Settings", href: "/settings", labelKey: "nav.settings" },
    label: "Exit checklist",
    description: "The lines every exit clearance starts with",
  },
  "/settings/holidays": {
    section: "Admin",
    parent: { label: "Settings", href: "/settings", labelKey: "nav.settings" },
    label: "Holidays",
    description: "Configure public holidays and calendar exceptions",
  },
  "/settings/payroll": {
    section: "Admin",
    parent: { label: "Settings", href: "/settings", labelKey: "nav.settings" },
    label: "Payroll Rules",
    description: "Allowances, income tax brackets, and overtime rates",
  },
  "/settings/roles": {
    section: "Admin",
    parent: { label: "Settings", href: "/settings", labelKey: "nav.settings" },
    label: "Roles & Permissions",
    description: "Manage custom roles and permission assignments",
  },
  "/settings/users": {
    section: "Admin",
    parent: { label: "Settings", href: "/settings", labelKey: "nav.settings" },
    label: "Users & Access",
    description: "Invite people and manage their access",
  },
  "/settings/data-export": {
    section: "Admin",
    parent: { label: "Settings", href: "/settings", labelKey: "nav.settings" },
    label: "Data export",
    description: "Download a copy of all your organisation's data",
  },
  "/settings/scim": {
    section: "Admin",
    parent: { label: "Settings", href: "/settings", labelKey: "nav.settings" },
    label: "SCIM Provisioning",
    description: "Automatic user provisioning from your identity provider",
  },
  "/settings/api-keys": {
    section: "Admin",
    parent: { label: "Settings", href: "/settings", labelKey: "nav.settings" },
    label: "API Keys",
    description: "Generate and manage API keys for external integrations",
  },
  "/settings/api-keys/reference": {
    section: "Admin",
    parent: { label: "API Keys", href: "/settings/api-keys" },
    label: "API reference",
    description:
      "How to call the ETHR API with an API key, and every operation a key can use",
  },
  "/settings/webhooks": {
    section: "Admin",
    parent: { label: "Settings", href: "/settings", labelKey: "nav.settings" },
    label: "Webhooks",
    description: "Configure outgoing webhook endpoints",
  },
  "/settings/accounting": {
    section: "Admin",
    parent: { label: "Settings", href: "/settings", labelKey: "nav.settings" },
    label: "Accounting",
    description: "Chart of accounts and journal entry mappings",
  },
  "/settings/notification-templates": {
    section: "Admin",
    parent: { label: "Settings", href: "/settings", labelKey: "nav.settings" },
    label: "Notification Templates",
    description: "Customise email and notification templates",
  },
  "/settings/audit-logs": {
    section: "Admin",
    parent: { label: "Settings", href: "/settings", labelKey: "nav.settings" },
    label: "Audit Log",
    description: "Immutable record of all system actions",
  },
  "/billing": {
    section: "Admin",
    label: "Billing",
    description: "Manage your subscription and billing details",
  },
  "/admin": {
    section: "Admin",
    label: "Admin Console",
    description: "Platform-wide administration and tenant management",
  },
  "/admin/operations": {
    section: "Admin",
    parent: { label: "Admin Console", href: "/admin" },
    label: "Operations",
    description:
      "Whether background work, email and the deployed release are doing their job",
  },
  "/admin/support": {
    section: "Admin",
    parent: { label: "Admin Console", href: "/admin" },
    label: "Support",
    description: "Help requests organisations passed to ETHR",
  },
  "/admin/tenants": {
    section: "Admin",
    parent: { label: "Admin Console", href: "/admin" },
    label: "Tenants",
    description: "View and manage all tenant organisations",
  },
  // Without these two the segment fallback took over: the heading read
  // "Platform settings" / "Audit" and both inherited /admin's description, so
  // three different console screens described themselves identically.
  "/admin/audit": {
    section: "Admin",
    parent: { label: "Admin Console", href: "/admin" },
    label: "Platform Audit Log",
    description: "Every audited action across all tenants",
  },
  "/admin/platform-settings": {
    section: "Admin",
    parent: { label: "Admin Console", href: "/admin" },
    label: "Platform Settings",
    description: "Bank account and payment instructions shown to every tenant",
  },
  "/admin/sms": {
    section: "Admin",
    parent: { label: "Admin Console", href: "/admin" },
    label: "SMS delivery",
    description: "Gateways, routing and the daily limit for text messages",
  },
  "/admin/backups": {
    section: "Admin",
    parent: { label: "Admin Console", href: "/admin" },
    label: "Backups",
    description:
      "Where nightly backups are copied off the server, and the key that opens them",
  },
  "/admin/features": {
    section: "Admin",
    parent: { label: "Admin Console", href: "/admin" },
    label: "Features",
    description: "Switch a feature on or off for every organisation",
  },
  "/admin/plans": {
    section: "Admin",
    parent: { label: "Admin Console", href: "/admin" },
    label: "Plans",
    description: "Prices, limits and copy the public pricing page reads",
  },
  "/admin/marketing": {
    section: "Admin",
    parent: { label: "Admin Console", href: "/admin" },
    label: "Marketing site",
    description: "Sections, rows and pictures the public landing page reads",
  },

  // ── Profile & Notifications (personal, outside the section tree) ──
  "/profile": {
    label: "My Profile",
    description: "View and update your personal information",
  },
  "/profile/personal": {
    parent: { label: "My Profile", href: "/profile" },
    label: "Personal details",
    description: "Contact details and emergency contacts",
  },
  "/profile/requests": {
    parent: { label: "My Profile", href: "/profile" },
    label: "Change requests",
    description: "Changes to name, birth date, TIN and bank details",
  },
  "/profile/documents": {
    parent: { label: "My Profile", href: "/profile" },
    label: "Documents",
    description: "Your contract, certificates and other documents on file",
  },
  "/employees/letters": {
    section: "People",
    parent: { label: "Employees", href: "/employees" },
    label: "Letter requests",
    description: "Employment letters employees asked for",
  },
  "/employees/exit-clearances": {
    section: "People",
    parent: { label: "Employees", href: "/employees" },
    label: "Exit clearances",
    description: "What leavers still have to return, hand over and settle",
  },
  "/employees/contracts": {
    section: "People",
    parent: { label: "Employees", href: "/employees" },
    label: "Contracts ending",
    description: "Contracts that end soon, or ended without a renewal",
  },
  "/profile/security": {
    parent: { label: "My Profile", href: "/profile" },
    label: "Security",
    description: "Password, two-factor authentication, and active sessions",
  },
  "/profile/preferences": {
    parent: { label: "My Profile", href: "/profile" },
    label: "Preferences",
    description: "Language, theme, and calendar display",
  },
  "/notifications": {
    label: "Notifications",
    description: "Your recent notifications and alerts",
  },
  "/support": {
    label: "Help requests",
    description: "Ask for help and follow the answers",
  },
  "/notifications/preferences": {
    parent: { label: "Notifications", href: "/notifications" },
    label: "Preferences",
    description: "Choose which notifications you receive and how",
  },
};

/**
 * What a page is called, and its one line, for the person looking. The title
 * bar, the tab title and the header all read this, so they cannot disagree.
 */
export function routeText(
  pathname: string,
  meta: RouteMeta,
  can: Partial<Record<CanFlag, boolean>>,
  t: (key: string, fallback: string) => string,
): { label: string; description?: string } {
  const own = meta.own && !can[meta.own.unless] ? meta.own : null;
  const keyPath = routeI18nPath(pathname, meta) + (own ? "/own" : "");
  const copy = own ?? meta;
  return {
    label: t(routeI18nKey(keyPath, "label"), copy.label),
    description: copy.description
      ? t(routeI18nKey(keyPath, "desc"), copy.description)
      : undefined,
  };
}

export function routeI18nKey(path: string, field: "label" | "desc"): string {
  const slug =
    path.replace(/^\//, "").replace(/-/g, "_").replace(/\//g, ".") ||
    "dashboard";
  return `route.${slug}.${field}`;
}

export function sectionI18nKey(section: string): string {
  const slug = section
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "_")
    .replace(/^_|_$/g, "");
  return `nav.section.${slug}`;
}

/**
 * A path segment that is an opaque identifier rather than a readable route name
 * — a ULID (26 chars, Crockford base32), a UUID, or a bare number.
 *
 * These must never become a page heading. The last segment was previously used
 * as the title unconditionally, so every detail route in the app
 * (`/employees/{ulid}`, `/admin/tenants/{ulid}`, …) rendered a 26-character
 * identifier as its `<h1>` and final breadcrumb.
 */
function isOpaqueId(segment: string): boolean {
  return (
    /^[0-9A-HJKMNP-TV-Z]{26}$/i.test(segment) ||
    /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(
      segment,
    ) ||
    /^\d+$/.test(segment)
  );
}

/**
 * The metadata for a path, with or without a trailing slash.
 *
 * The production build is a static export served by Apache, where a page is a
 * directory: loaded directly, `/admin/audit` arrives as `/admin/audit/`. The
 * exact-match lookup missed every such path and fell back to the parent, so in
 * production the audit page was titled "Audit" and Tenants, Plans and Audit all
 * carried the console's generic description (console QA F14). The normalised
 * path also becomes `i18nPath`, so translated titles resolve the same way.
 */
export function getRouteMeta(pathname: string): RouteMeta | null {
  const path =
    pathname.length > 1 ? pathname.replace(/\/+$/, "") || "/" : pathname;
  const meta = lookupRouteMeta(path);

  if (meta === null || path === pathname) return meta;

  return { ...meta, i18nPath: meta.i18nPath ?? path };
}

function lookupRouteMeta(pathname: string): RouteMeta | null {
  if (ROUTE_META[pathname]) return ROUTE_META[pathname];

  const segments = pathname.split("/").filter(Boolean);
  if (segments.length >= 2) {
    const parentPath = "/" + segments.slice(0, -1).join("/");
    if (ROUTE_META[parentPath]) {
      const last = segments[segments.length - 1];

      // The record's own name lives in the page body, which is where a reader
      // looks for it; the bar keeps the section it belongs to.
      if (isOpaqueId(last)) {
        return { ...ROUTE_META[parentPath], i18nPath: parentPath };
      }

      const fallbackLabel = last.replace(/-/g, " ");
      return {
        ...ROUTE_META[parentPath],
        parent: { label: ROUTE_META[parentPath].label, href: parentPath },
        label: fallbackLabel.charAt(0).toUpperCase() + fallbackLabel.slice(1),
      };
    }
  }

  const last = segments[segments.length - 1];

  // Same rule with no known parent to fall back to: a bare identifier is not a
  // page name, so say nothing rather than print the id.
  if (!last || isOpaqueId(last)) return null;

  const fallback = last.replace(/-/g, " ");
  return {
    label: fallback.charAt(0).toUpperCase() + fallback.slice(1),
  };
}
