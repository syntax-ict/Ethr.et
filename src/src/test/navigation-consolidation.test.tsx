import fs from "node:fs";
import path from "node:path";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { render, screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { http, HttpResponse } from "msw";
import { server } from "./msw/server";
import { SidebarNav } from "@/components/layouts/sidebar-nav";
import { MobileBottomNav } from "@/components/layouts/mobile-bottom-nav";
import en from "@/lib/i18n/locales/en.json";
import am from "@/lib/i18n/locales/am.json";
import om from "@/lib/i18n/locales/om.json";
import type { CanFlag } from "@/lib/hooks/usePermissions";
import {
  MOBILE_TABS,
  MORE_DESTINATIONS,
  type NavContext,
  mobileTabsFor,
  navSections,
  QUICK_ACTIONS,
  resolveHref,
  SETTINGS_DESTINATIONS,
  visibleDestinations,
} from "@/lib/navigation/registry";
import { ROUTE_META } from "@/lib/route-meta";

/**
 * S15, 2026-11-29: the navigation after consolidation. The phone tabs come
 * from the registry, the sidebar remembers the groups a person opened, the
 * console has four headings, and two section labels were renamed.
 */

const pathnameMock = vi.hoisted(() => ({ value: "/dashboard" }));
vi.mock("next/navigation", () => ({
  usePathname: () => pathnameMock.value,
}));

const enDict = en as Record<string, string>;
const amDict = am as Record<string, string>;
const omDict = om as Record<string, string>;

function context(
  flags: Partial<Record<CanFlag, boolean>> = {},
  rest: Partial<Omit<NavContext, "can">> = {},
): NavContext {
  const can = new Proxy({} as Record<CanFlag, boolean>, {
    get: (_, flag: string) => flags[flag as CanFlag] ?? false,
  });
  return {
    can,
    isSupervisor: false,
    isTenantAdmin: false,
    isSuperAdmin: false,
    settingsLanding: null,
    today: "2026-11-29",
    ...rest,
  };
}

const everything = context(
  new Proxy({} as Record<CanFlag, boolean>, { get: () => true }),
  { isSupervisor: true, isTenantAdmin: true, settingsLanding: "/settings" },
);
const platform = context(
  { viewAdminConsole: true },
  { isSuperAdmin: true, isTenantAdmin: true, isSupervisor: true },
);

// Every address has a page and a title

/** Every `page.tsx` under src/app, as the URL it serves ([id] stays a segment). */
function pageRoutes(): Set<string> {
  const root = path.resolve(__dirname, "../app");
  const found = new Set<string>();
  const walk = (dir: string) => {
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
      const full = path.join(dir, entry.name);
      if (entry.isDirectory()) walk(full);
      else if (entry.name === "page.tsx") {
        const rel = path
          .relative(root, dir)
          .split(path.sep)
          .filter((seg) => !/^\(.*\)$/.test(seg))
          .join("/");
        found.add("/" + rel);
      }
    }
  };
  walk(root);
  return found;
}

function everyHref(): Array<{ from: string; href: string }> {
  const out: Array<{ from: string; href: string }> = [];
  const add = (from: string, href: string | ((c: NavContext) => string)) =>
    out.push({ from, href: resolveHref(href, everything) });
  for (const ctx of [everything, platform]) {
    for (const section of navSections(ctx)) {
      for (const entry of section.entries) {
        if (entry.kind === "leaf") add(`sidebar ${entry.id}`, entry.href);
        else entry.children.forEach((c) => add(`sidebar ${c.id}`, c.href));
      }
    }
  }
  MORE_DESTINATIONS.forEach((d) => add(`more ${d.id}`, d.href));
  SETTINGS_DESTINATIONS.forEach((d) => add(`settings ${d.id}`, d.href));
  QUICK_ACTIONS.forEach((a) => add(`action ${a.id}`, a.href));
  MOBILE_TABS.forEach((t) => add(`tab ${t.id}`, t.href));
  return out;
}

describe("every registry address", () => {
  const pages = pageRoutes();

  it("is served by a page.tsx", () => {
    const missing = everyHref()
      .map(({ from, href }) => ({ from, path: href.split("?")[0] }))
      .filter(({ path: p }) => !pages.has(p))
      .map(({ from, path: p }) => `${from}: ${p}`);
    expect(missing).toEqual([]);
  });

  it("has an entry in route-meta, which titles the page and builds its breadcrumb", () => {
    const missing = everyHref()
      .map(({ from, href }) => ({ from, path: href.split("?")[0] }))
      .filter(({ path: p }) => ROUTE_META[p] === undefined)
      .map(({ from, path: p }) => `${from}: ${p}`);
    expect(missing).toEqual([]);
  });
});

// One glyph per address

describe("icons", () => {
  it("gives one address one icon wherever the sidebar, the palette and the phone draw it", () => {
    // Quick actions are tasks, not destinations ("Run Payroll" is a Play, the
    // Payroll group a Wallet), so they keep their own glyphs.
    const byHref = new Map<string, Map<unknown, string[]>>();
    const note = (href: string, icon: unknown, who: string) => {
      const forHref = byHref.get(href) ?? new Map<unknown, string[]>();
      forHref.set(icon, [...(forHref.get(icon) ?? []), who]);
      byHref.set(href, forHref);
    };
    const destinations = [
      ...visibleDestinations(everything),
      ...visibleDestinations(platform),
    ];
    for (const d of destinations) {
      const href = resolveHref(d.href, everything);
      // The Settings row leads to the hub; General is its first page.
      if (d.id === "settings") continue;
      note(href, d.icon, d.id);
    }
    for (const t of MOBILE_TABS) note(t.href, t.icon, `tab ${t.id}`);
    const disagreements = [...byHref]
      .filter(([, icons]) => icons.size > 1)
      .map(([href, icons]) => `${href}: ${[...icons.values()].flat()}`);
    expect(disagreements).toEqual([]);
  });
});

// The phone tabs come from the registry

describe("MOBILE_TABS", () => {
  const employee = context();
  const approver = context({}, { isSupervisor: true });
  const superAdmin = context(
    { viewAdminConsole: true },
    { isSuperAdmin: true, isTenantAdmin: true, isSupervisor: true },
  );
  const hrefs = (ctx: NavContext) => mobileTabsFor(ctx).map((t) => t.href);

  it("keeps the tab sets exactly: employees get payslips, approvers the queue, platform the console", () => {
    expect(hrefs(employee)).toEqual([
      "/dashboard",
      "/attendance",
      "/leave",
      "/payroll/payslips",
    ]);
    expect(hrefs(approver)).toEqual([
      "/dashboard",
      "/attendance",
      "/leave",
      "/approvals",
    ]);
    expect(hrefs(superAdmin)).toEqual([
      "/admin",
      "/admin/tenants",
      "/admin/audit",
      "/admin/platform-settings",
      "/admin/plans",
    ]);
  });

  it("points every tab at a destination the sidebar draws, with that destination's icon", () => {
    // My Attendance is for people who cannot see everyone's, so an employee
    // and an approver are asked too.
    const rows = [
      ...visibleDestinations(everything),
      ...visibleDestinations(employee),
      ...visibleDestinations(approver),
      ...visibleDestinations(platform),
    ];
    for (const tab of MOBILE_TABS) {
      const row = rows.find(
        (d) => d.id === tab.id && resolveHref(d.href, everything) === tab.href,
      );
      expect(
        row,
        `tab ${tab.id} has no sidebar row at ${tab.href}`,
      ).toBeDefined();
      expect(row!.icon).toBe(tab.icon);
    }
  });

  it("is what the component draws, and the component keeps no list of its own", async () => {
    const source = fs.readFileSync(
      path.resolve(__dirname, "../components/layouts/mobile-bottom-nav.tsx"),
      "utf8",
    );
    expect(source).toContain("mobileTabsFor");
    expect(source).not.toMatch(/href:\s*["'`]\//);
    expect(source).not.toContain("LayoutDashboard");

    signedInAs("supervisor", ["attendance.viewTeam"]);
    renderWith(<MobileBottomNav />);
    const bar = screen.getByRole("navigation", { name: /mobile navigation/i });
    await screen.findByRole("link", { name: /approvals/i });
    expect(
      within(bar)
        .getAllByRole("link")
        .map((a) => a.getAttribute("href")),
    ).toEqual(["/dashboard", "/attendance", "/leave", "/approvals"]);
  });
});

// Sections and labels

describe("section labels", () => {
  it("names the two renamed sections in every language", () => {
    expect(enDict["nav.section.time_attendance"]).toBe("Time & attendance");
    expect(enDict["nav.section.reports_analytics"]).toBe("Reports & analytics");
    // Attendance is መገኘት in the glossary.
    expect(amDict["nav.section.time_attendance"]).toContain("መገኘት");
    for (const dict of [enDict, amDict, omDict]) {
      expect(dict["nav.section.operations"]).toBeUndefined();
      expect(dict["nav.section.insights"]).toBeUndefined();
      expect(dict["nav.section.time_attendance"]).toBeTruthy();
      expect(dict["nav.section.reports_analytics"]).toBeTruthy();
    }
    expect(omDict["nav.section.time_attendance"]).toMatch(/argama/i);
  });

  it("names the tenant sections, with Finance and Admin left alone", () => {
    expect(navSections(everything).map((s) => s.titleFallback)).toEqual([
      "Workspace",
      "People",
      "Time & attendance",
      "Finance",
      "Reports & analytics",
      "Communication",
      "Admin",
    ]);
  });

  it("splits the console's eleven rows under four headings, each row once", () => {
    const sections = navSections(platform);
    expect(sections.map((s) => s.titleFallback)).toEqual([
      "Overview and tenants",
      "Operations",
      "Trust",
      "Public site and settings",
    ]);
    const rows = sections.map((s) =>
      s.entries.map((e) => (e.kind === "leaf" ? e.href : "")),
    );
    expect(rows).toEqual([
      ["/admin", "/admin/tenants", "/admin/plans", "/admin/features"],
      ["/admin/operations", "/admin/backups", "/admin/sms"],
      ["/admin/audit", "/admin/support"],
      ["/admin/marketing", "/admin/platform-settings"],
    ]);
    expect(new Set(rows.flat()).size).toBe(11);
    for (const s of sections) {
      for (const dict of [enDict, amDict, omDict]) {
        expect(dict[s.titleKey!], s.titleKey).toBeTruthy();
      }
    }
  });

  it("draws the console's headings in the sidebar", async () => {
    signedInAs("super_admin", ["admin.manage"]);
    renderWith(<SidebarNav />);
    await screen.findByRole("link", { name: /^plans$/i });
    const nav = screen.getByRole("navigation");
    const titles = Array.from(nav.querySelectorAll("p")).map((p) =>
      p.textContent?.trim(),
    );
    expect(titles).toEqual([
      "Overview and tenants",
      "Operations",
      "Trust",
      "Public site and settings",
    ]);
  });

  it("offers a platform account no task that opens a tenant page", () => {
    const everyAbility = context(
      new Proxy({} as Record<CanFlag, boolean>, { get: () => true }),
      { isSuperAdmin: true, isTenantAdmin: true, isSupervisor: true },
    );
    expect(QUICK_ACTIONS.filter((a) => a.show(everyAbility))).toEqual([]);
    // Nor a page: the platform account holds every ability in the catalogue,
    // and the palette still offers it the eleven console rows and no more.
    expect(
      visibleDestinations(everyAbility).map((d) =>
        resolveHref(d.href, everyAbility),
      ),
    ).toHaveLength(11);
  });
});

// Who sees what, from abilities and not from role names

describe("what each person's sidebar holds", () => {
  const sidebarHrefs = (ctx: NavContext) =>
    navSections(ctx).flatMap((s) =>
      s.entries.flatMap((e) => {
        if (!e.show(ctx)) return [];
        if (e.kind === "leaf") return [resolveHref(e.href, ctx)];
        return e.children
          .filter((c) => c.show(ctx))
          .map((c) => resolveHref(c.href, ctx));
      }),
    );

  it("gives an employee their own day and the shared pages, nothing administrative", () => {
    expect(sidebarHrefs(context())).toEqual([
      "/dashboard",
      "/attendance",
      "/leave",
      "/payroll/payslips",
      "/vacancies",
      "/directory",
      "/announcements",
      "/voice",
    ]);
  });

  it("gives a custom payroll role Payroll and Reports by its abilities, not by a role name", () => {
    const clerk = context({
      viewPayrollRuns: true,
      processPayroll: true,
      viewReports: true,
    });
    const hrefs = sidebarHrefs(clerk);
    expect(hrefs).toEqual(
      expect.arrayContaining([
        "/payroll",
        "/payroll/loans",
        "/payroll/cost-sharing",
        "/reports",
        "/attendance",
      ]),
    );
    expect(hrefs).not.toContain("/employees");
    expect(hrefs).not.toContain("/attendance/team");
  });

  it("gives finance the payroll group and HR the people group, as the abilities say", () => {
    const finance = sidebarHrefs(
      context({
        viewPayrollRuns: true,
        viewReports: true,
        viewAllAttendance: true,
      }),
    );
    expect(finance).toContain("/payroll");
    expect(finance).not.toContain("/employees");
    const hr = sidebarHrefs(
      context({
        manageEmployees: true,
        manageOrg: true,
        viewAllAttendance: true,
      }),
    );
    expect(hr).toContain("/employees");
    expect(hr).not.toContain("/payroll");
  });
});

// The sidebar remembers the groups a person opened

describe("sidebar expansion", () => {
  beforeEach(() => {
    window.localStorage.removeItem("ethr.nav.expanded");
    pathnameMock.value = "/dashboard";
  });

  const stored = () =>
    JSON.parse(window.localStorage.getItem("ethr.nav.expanded") ?? "[]");

  it("keeps an opened group open after a reload", async () => {
    signedInAs("finance_admin", ["payroll.viewAll"]);
    const user = userEvent.setup();
    const first = renderWith(<SidebarNav />);

    const group = await screen.findByRole("button", { name: /^payroll$/i });
    expect(group).toHaveAttribute("aria-expanded", "false");
    await user.click(group);
    expect(group).toHaveAttribute("aria-expanded", "true");
    expect(stored()).toEqual(["fin-payroll"]);

    first.unmount();
    renderWith(<SidebarNav />);
    expect(
      await screen.findByRole("button", { name: /^payroll$/i }),
    ).toHaveAttribute("aria-expanded", "true");
  });

  it("keeps a group closed that the person closed", async () => {
    window.localStorage.setItem("ethr.nav.expanded", '["fin-payroll"]');
    signedInAs("finance_admin", ["payroll.viewAll"]);
    const user = userEvent.setup();
    renderWith(<SidebarNav />);

    const group = await screen.findByRole("button", { name: /^payroll$/i });
    expect(group).toHaveAttribute("aria-expanded", "true");
    await user.click(group);
    expect(group).toHaveAttribute("aria-expanded", "false");
    expect(stored()).toEqual([]);
  });

  it("always opens the group of the page in view, and does not write it down", async () => {
    pathnameMock.value = "/payroll/loans";
    signedInAs("finance_admin", ["payroll.viewAll"]);
    renderWith(<SidebarNav />);

    expect(
      await screen.findByRole("button", { name: /^payroll$/i }),
    ).toHaveAttribute("aria-expanded", "true");
    expect(stored()).toEqual([]);
  });

  it("starts with every group closed when storage holds nothing usable", async () => {
    window.localStorage.setItem("ethr.nav.expanded", '{"not":"a list"}');
    signedInAs("finance_admin", ["payroll.viewAll"]);
    renderWith(<SidebarNav />);

    expect(
      await screen.findByRole("button", { name: /^payroll$/i }),
    ).toHaveAttribute("aria-expanded", "false");
  });
});

// helpers

function signedInAs(role: string, permissions: string[]) {
  server.use(
    http.get("*/api/v1/auth/me", () =>
      HttpResponse.json({
        user: { public_id: "U1", name: "Test", role },
        tenant: {
          public_id: "T1",
          name: "Demo",
          timezone: "Africa/Addis_Ababa",
        },
        permissions,
      }),
    ),
  );
}

function renderWith(ui: React.ReactElement) {
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  return render(
    <QueryClientProvider client={client}>{ui}</QueryClientProvider>,
  );
}
