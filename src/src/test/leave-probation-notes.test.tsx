import { describe, it, expect, vi } from "vitest";
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { http, HttpResponse } from "msw";
import { server } from "./msw/server";
import LeavePage from "@/app/(dashboard)/leave/page";

vi.mock("next/navigation", () => ({
  usePathname: () => "/leave",
  useRouter: () => ({ push: vi.fn(), replace: vi.fn(), back: vi.fn() }),
  useSearchParams: () => new URLSearchParams(),
}));

vi.mock("@/lib/hooks/usePermissions", () => ({
  usePermissions: () => ({
    role: "supervisor",
    level: 50,
    permissions: [],
    hasPermission: () => true,
    isAtLeast: () => true,
    hasRole: () => false,
    isSuperAdmin: false,
    isTenantAdmin: false,
    isHrAdmin: false,
    isFinanceAdmin: false,
    isSupervisor: true,
    isEmployee: false,
    can: new Proxy({} as Record<string, boolean>, { get: () => true }),
  }),
}));

function pending(name: string, extra: Record<string, unknown>) {
  return {
    public_id: `01HZPROB${name.toUpperCase().slice(0, 4)}`,
    employee: { public_id: `01HZEMP${name.toUpperCase().slice(0, 4)}`, name },
    leave_type: { name: "Sick", code: "sick", public_id: "01HZLT02" },
    start_date: "2027-03-10",
    end_date: "2027-03-12",
    days: 3,
    reason: null,
    status: "pending",
    created_at: "2027-03-01T00:00:00Z",
    ...extra,
  };
}

function serve(rows: unknown[]) {
  const page = (data: unknown[]) => ({
    data,
    meta: { current_page: 1, last_page: 1, per_page: 25, total: data.length },
    links: { first: null, last: null, prev: null, next: null },
  });
  server.use(
    http.get("*/api/v1/leave/balance", () => HttpResponse.json([])),
    http.get("*/api/v1/leave/my", () => HttpResponse.json(page([]))),
    http.get("*/api/v1/leave/team", () => HttpResponse.json(page(rows))),
    http.get("*/api/v1/leave-types", () => HttpResponse.json(page([]))),
  );
}

async function openTeam(rows: unknown[]) {
  serve(rows);
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  render(
    <QueryClientProvider client={client}>
      <LeavePage />
    </QueryClientProvider>,
  );
  await userEvent.click(await screen.findByRole("tab", { name: /team/i }));
}

/*
 * LVR-SICK-11 (ruled by the owner through the development session on 2026-12-01; no counsel or
 * accountant has signed): the approver is told what the days will be.
 */
describe("the approver of a sick request in probation", () => {
  it("is told the days are unpaid when the request is tagged probation_sick", async () => {
    await openTeam([
      pending("Abebe Kebede", {
        statutory_tag: "probation_sick",
        probation_unknown: false,
      }),
    ]);

    expect(
      await screen.findByText("Unpaid: these sick days are in probation."),
    ).toBeInTheDocument();
    expect(
      screen.queryByText(/No probation end date is recorded/),
    ).not.toBeInTheDocument();
  });

  it("is told when no probation end date is recorded", async () => {
    await openTeam([
      pending("Sara Tesfaye", { statutory_tag: null, probation_unknown: true }),
    ]);

    expect(
      await screen.findByText(
        "No probation end date is recorded, so these sick days are paid. Set the date on the employee to change that.",
      ),
    ).toBeInTheDocument();
    expect(
      screen.queryByText(/Unpaid: these sick days/),
    ).not.toBeInTheDocument();
  });

  it("is told nothing on an ordinary request", async () => {
    await openTeam([
      pending("Kebede Alemu", {
        statutory_tag: null,
        probation_unknown: false,
      }),
    ]);

    await screen.findByText("Kebede Alemu");
    expect(
      screen.queryByText(/Unpaid: these sick days/),
    ).not.toBeInTheDocument();
    expect(screen.queryByText(/No probation end date/)).not.toBeInTheDocument();
  });
});
