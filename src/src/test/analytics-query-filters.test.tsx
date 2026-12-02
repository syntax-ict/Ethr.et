import { beforeEach, describe, expect, it, vi } from "vitest";
import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { http, HttpResponse } from "msw";
import { server } from "./msw/server";
import { CalendarProvider } from "@/lib/calendar/calendar-context";

vi.mock("next/navigation", () => ({
  usePathname: () => "/",
  useRouter: () => ({ push: vi.fn(), replace: vi.fn(), back: vi.fn() }),
  useSearchParams: () => new URLSearchParams(),
}));

vi.mock("@/lib/hooks/usePermissions", () => ({
  usePermissions: () => ({
    role: "tenant_admin",
    hasPermission: () => true,
    isAtLeast: () => true,
    hasRole: () => true,
    can: new Proxy({} as Record<string, boolean>, { get: () => true }),
  }),
}));

import AnalyticsPage from "@/app/(dashboard)/analytics/page";

/** What the page asked the overview endpoint for, newest last. */
const asked: { branch: string | null; from: string | null }[] = [];

beforeEach(() => {
  window.history.replaceState(null, "", "/");
  asked.length = 0;
  server.use(
    http.get("*/api/v1/analytics/branches", () =>
      HttpResponse.json({
        branches: [{ public_id: "BR-HABRU", name: "Habru" }],
      }),
    ),
    http.get("*/api/v1/dashboard/executive", ({ request }) => {
      const url = new URL(request.url);
      asked.push({
        branch: url.searchParams.get("branch"),
        from: url.searchParams.get("from"),
      });
      return HttpResponse.json({ message: "no" }, { status: 500 });
    }),
  );
});

function renderPage(path: string) {
  window.history.replaceState(null, "", path);
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  return render(
    <QueryClientProvider client={client}>
      <CalendarProvider>
        <AnalyticsPage />
      </CalendarProvider>
    </QueryClientProvider>,
  );
}

// The period and the branch were lost on reload and could not be sent in a
// link (W-12).
describe("analytics period and branch in the address", () => {
  it("reads the period from ?period=", async () => {
    renderPage("/analytics?period=last_3_months");

    expect(
      await screen.findByRole("combobox", { name: "Period" }),
    ).toHaveTextContent("Last 3 months");
  });

  it("writes a chosen period, adds no history entry, and leaves the default out", async () => {
    const user = userEvent.setup();
    renderPage("/analytics");

    await user.click(await screen.findByRole("combobox", { name: "Period" }));
    await user.click(await screen.findByRole("option", { name: "Last month" }));
    expect(window.location.search).toBe("?period=last_month");
    expect(window.history.length).toBe(1);

    await user.click(screen.getByRole("combobox", { name: "Period" }));
    await user.click(await screen.findByRole("option", { name: "This month" }));
    expect(window.location.search).toBe("");
  });

  it("keeps the tab in the address beside the period", async () => {
    renderPage("/analytics?tab=payroll&period=last_month");

    const tab = await screen.findByRole("tab", { selected: true });
    expect(tab.getAttribute("aria-controls")).toMatch(/payroll/);
    expect(screen.getByRole("combobox", { name: "Period" })).toHaveTextContent(
      "Last month",
    );
  });

  it("falls back to this month for a period it does not know", async () => {
    renderPage("/analytics?period=junk");

    expect(
      await screen.findByRole("combobox", { name: "Period" }),
    ).toHaveTextContent("This month");
  });

  it("scopes the report to a branch named in ?branch= that exists", async () => {
    renderPage("/analytics?branch=BR-HABRU");

    await waitFor(() =>
      expect(asked.some((a) => a.branch === "BR-HABRU")).toBe(true),
    );
    expect(
      screen.getByRole("combobox", { name: "Filter by branch" }),
    ).toHaveTextContent("Habru");
  });

  it("treats a branch that matches none as all branches, never sending it", async () => {
    renderPage("/analytics?branch=BR-GONE");

    await waitFor(() => expect(asked.length).toBeGreaterThan(0));
    // Let the branch list arrive and the page settle.
    await screen.findByRole("combobox", { name: "Filter by branch" });
    await new Promise((resolve) => setTimeout(resolve, 50));
    expect(asked.every((a) => a.branch === null)).toBe(true);
    expect(
      screen.getByRole("combobox", { name: "Filter by branch" }),
    ).toHaveTextContent("All branches");
  });

  it("writes a chosen branch", async () => {
    const user = userEvent.setup();
    renderPage("/analytics");

    await user.click(
      await screen.findByRole("combobox", { name: "Filter by branch" }),
    );
    await user.click(await screen.findByRole("option", { name: "Habru" }));
    expect(window.location.search).toBe("?branch=BR-HABRU");
  });
});
