import { afterEach, beforeEach, describe, it, expect, vi } from "vitest";
import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import type { ReactNode } from "react";
import { http, HttpResponse } from "msw";
import { server } from "./msw/server";
import { QuickTab } from "@/features/reports/components/quick-tab";
import { reportMonthRange } from "@/features/reports/components/report-month-picker";
import { CalendarProvider } from "@/lib/calendar/calendar-context";

vi.mock("sonner", () => ({
  toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() },
}));

/** `ReportPresets::for()` for a government organisation, recommended first. */
const PRESETS = {
  organisation: { type: "government", workforce_profile: "standard_office" },
  presets: [
    {
      key: "staffing_by_grade",
      source: "employees",
      config: { source: "employees", group_by: "grade" },
      standard: false,
      recommended: true,
    },
    {
      key: "monthly_timesheet",
      source: "timesheet",
      config: { source: "timesheet", sort_by: "employee_name" },
      standard: true,
      recommended: false,
    },
    {
      key: "payroll_by_period",
      source: "payroll",
      config: { source: "payroll", group_by: "period" },
      standard: true,
      recommended: false,
    },
    {
      key: "overtime_by_department",
      source: "timesheet",
      config: { source: "timesheet", group_by: "department" },
      standard: false,
      recommended: false,
    },
  ],
};

afterEach(() => {
  localStorage.removeItem("ethr.calendar");
  window.history.replaceState(null, "", "/");
});

function serve(onGenerate: (body: Record<string, unknown>) => void) {
  server.use(
    http.get("*/api/v1/reports/presets", () => HttpResponse.json(PRESETS)),
    http.post("*/api/v1/reports/generate", async ({ request }) => {
      const body = (await request.json()) as Record<string, unknown>;
      onGenerate(body);
      return HttpResponse.json({
        source: body.source,
        total: 0,
        truncated: false,
        data: [],
        summary: [],
      });
    }),
  );
}

function renderTab() {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
  });
  const wrapper = ({ children }: { children: ReactNode }) => (
    <QueryClientProvider client={queryClient}>
      <CalendarProvider>{children}</CalendarProvider>
    </QueryClientProvider>
  );
  return render(<QuickTab />, { wrapper });
}

/**
 * The Quick reports tab offered the same four cards to every organisation.
 * It now lists the server's presets: those recommended for the organisation's
 * type and working pattern first, then the standard ones, then the rest.
 */
describe("Reports, quick tab", () => {
  it("puts the reports recommended for the organisation first", async () => {
    serve(() => {});
    renderTab();

    const headings = await screen.findAllByRole("heading", { level: 2 });
    expect(headings.map((h) => h.textContent)).toEqual([
      "Recommended for your organisation",
      "Standard reports",
      "More reports",
    ]);

    const recommended = headings[0].closest("section") as HTMLElement;
    expect(
      within(recommended).getByText("Staffing by grade"),
    ).toBeInTheDocument();
    expect(
      within(recommended).queryByText("Monthly timesheet"),
    ).not.toBeInTheDocument();
  });

  // The browser's month input offered only Gregorian months, in English, on a
  // screen set to the Ethiopian calendar (live review, 2026-10-30).
  it("picks the month in the viewer's calendar and sends its dates", async () => {
    localStorage.setItem("ethr.calendar", "ethiopian");
    const bodies: Record<string, unknown>[] = [];
    serve((b) => bodies.push(b));
    const user = userEvent.setup();
    renderTab();

    await user.click(await screen.findByRole("combobox", { name: "Month" }));
    await user.click(await screen.findByRole("option", { name: "Meskerem" }));
    await user.click(screen.getByRole("combobox", { name: "Year" }));
    await user.click(await screen.findByRole("option", { name: "2019" }));

    // In list order: staffing, timesheet, payroll, overtime.
    const run = screen.getAllByRole("button", { name: /Run/ });
    await user.click(run[1]);
    await waitFor(() => expect(bodies).toHaveLength(1));
    // Meskerem 2019 is 11 September to 10 October 2026.
    expect(bodies[0]).toMatchObject({
      source: "timesheet",
      filters: { from: "2026-09-11", to: "2026-10-10" },
    });

    await user.click(run[2]);
    await waitFor(() => expect(bodies).toHaveLength(2));
    expect(bodies[1]).toMatchObject({
      source: "payroll",
      group_by: "period",
      filters: { from: "2026-09-11", to: "2026-10-10" },
    });
  });
});

// The month was lost on reload and could not be sent in a link (W-12).
describe("Reports, quick tab, month in the address", () => {
  beforeEach(() => {
    window.history.replaceState(null, "", "/");
    localStorage.setItem("ethr.calendar", "gregorian");
  });

  it("reads the month from ?month= and sends its dates", async () => {
    window.history.replaceState(null, "", "/reports?month=2026-02");
    const bodies: Record<string, unknown>[] = [];
    serve((b) => bodies.push(b));
    const user = userEvent.setup();
    renderTab();

    const run = await screen.findAllByRole("button", { name: /Run/ });
    await user.click(run[1]);
    await waitFor(() => expect(bodies).toHaveLength(1));
    expect(bodies[0]).toMatchObject({
      source: "timesheet",
      filters: { from: "2026-02-01", to: "2026-02-28" },
    });
  });

  it("writes the picked month, and leaves this month out", async () => {
    serve(() => {});
    const user = userEvent.setup();
    renderTab();

    await user.click(await screen.findByRole("combobox", { name: "Month" }));
    await user.click(await screen.findByRole("option", { name: "January" }));
    expect(window.location.search).toMatch(/^\?month=\d{4}-01$/);
    expect(window.history.length).toBe(1);

    const now = new Date();
    await user.click(screen.getByRole("combobox", { name: "Month" }));
    await user.click(
      await screen.findByRole("option", {
        name: now.toLocaleString("en", { month: "long" }),
      }),
    );
    expect(window.location.search).toBe("");
  });

  it("keeps an Ethiopian month in the address under that calendar", async () => {
    localStorage.setItem("ethr.calendar", "ethiopian");
    window.history.replaceState(null, "", "/reports?month=et-2019-02");
    const bodies: Record<string, unknown>[] = [];
    serve((b) => bodies.push(b));
    const user = userEvent.setup();
    renderTab();

    const run = await screen.findAllByRole("button", { name: /Run/ });
    await user.click(run[1]);
    await waitFor(() => expect(bodies).toHaveLength(1));
    expect(bodies[0]).toMatchObject({
      filters: { from: "2026-10-11", to: "2026-11-09" },
    });
  });

  it.each(["junk", "2026-13", "2026-00", "et-2019-14", "2026-2", "et-2019-02"])(
    "falls back to this month for %s",
    async (raw) => {
      window.history.replaceState(null, "", `/reports?month=${raw}`);
      const bodies: Record<string, unknown>[] = [];
      serve((b) => bodies.push(b));
      const user = userEvent.setup();
      renderTab();

      const run = await screen.findAllByRole("button", { name: /Run/ });
      await user.click(run[1]);
      await waitFor(() => expect(bodies).toHaveLength(1));
      const expected = reportMonthRange({
        calendar: "gregorian",
        year: new Date().getFullYear(),
        month: new Date().getMonth() + 1,
      });
      expect(bodies[0]).toMatchObject({ filters: expected });
    },
  );
});

describe("reportMonthRange", () => {
  it("gives an Ethiopian month's Gregorian dates, Pagume included", () => {
    expect(
      reportMonthRange({ calendar: "ethiopian", year: 2019, month: 2 }),
    ).toEqual({ from: "2026-10-11", to: "2026-11-09" });
    expect(
      reportMonthRange({ calendar: "ethiopian", year: 2018, month: 13 }),
    ).toEqual({ from: "2026-09-06", to: "2026-09-10" });
  });

  it("gives a Gregorian month's first and last day", () => {
    expect(
      reportMonthRange({ calendar: "gregorian", year: 2028, month: 2 }),
    ).toEqual({ from: "2028-02-01", to: "2028-02-29" });
  });
});
