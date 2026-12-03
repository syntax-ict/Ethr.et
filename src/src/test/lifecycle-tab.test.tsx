import { describe, it, expect } from "vitest";
import {
  fireEvent,
  render,
  screen,
  waitFor,
  within,
} from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import type { ReactNode } from "react";
import { http, HttpResponse } from "msw";
import { server } from "./msw/server";
import { filled, switchTo } from "./switch-locale";
import { LifecycleTab } from "@/features/employees/components/lifecycle-tab";
import { CalendarProvider } from "@/lib/calendar/calendar-context";

const EMPLOYEE_ID = "01HZEMPLOYEE0000000000001";
const TRANSITIONS_URL = `*/api/v1/employees/${EMPLOYEE_ID}/transitions`;
const TRANSITION_URL = `*/api/v1/employees/${EMPLOYEE_ID}/transition`;

/** The shape `EmployeeTransitionResource` renders — nothing more. */
function buildTransition(overrides: Record<string, unknown> = {}) {
  return {
    public_id: "01HZTRANSITION00000000001",
    from_status: "hired",
    to_status: "probation",
    reason: "Started probation period",
    effective_date: "2026-01-05",
    approved_by: {
      public_id: "01HZUSER00000000000000001",
      name: "Hiwot Tadesse",
      employee_code: null,
      photo_path: null,
      photo_url: null,
      photo_thumb_url: null,
    },
    created_at: "2026-01-05T08:00:00Z",
    ...overrides,
  };
}

function hrAdmin() {
  return http.get("*/api/v1/auth/me", () =>
    HttpResponse.json({
      user: { public_id: "U1", name: "HR Admin", role: "hr_admin" },
      tenant: { public_id: "T1", name: "Demo", timezone: "Africa/Addis_Ababa" },
      permissions: ["employee.create", "employee.view"],
    }),
  );
}

function renderTab(currentStatus = "probation") {
  // The effective-date field is a DualCalendarDateInput, which defaults to
  // Ethiopian entry mode unless a preference is stored.
  localStorage.setItem("ethr.calendar", "gregorian");
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  const Wrapper = ({ children }: { children: ReactNode }) => (
    <QueryClientProvider client={queryClient}>
      <CalendarProvider>{children}</CalendarProvider>
    </QueryClientProvider>
  );
  return render(
    <LifecycleTab employeeId={EMPLOYEE_ID} currentStatus={currentStatus} />,
    { wrapper: Wrapper },
  );
}

describe("<LifecycleTab>", () => {
  it("lists the history with who approved each move", async () => {
    server.use(
      hrAdmin(),
      http.get(TRANSITIONS_URL, () => HttpResponse.json([buildTransition()])),
    );
    renderTab();

    expect(
      await screen.findByText("Started probation period"),
    ).toBeInTheDocument();
    expect(screen.getByText("by Hiwot Tadesse")).toBeInTheDocument();
  });

  it("reports a failed load instead of claiming there is no history", async () => {
    // Regression: an error fell through to "No transitions yet. Employee is
    // in initial state." — a claim about the employee, made on a 500.
    server.use(
      hrAdmin(),
      http.get(TRANSITIONS_URL, () => new HttpResponse(null, { status: 500 })),
    );
    renderTab();

    expect(await screen.findByText("Couldn't load this")).toBeInTheDocument();
    expect(screen.queryByText(/No transitions yet/)).not.toBeInTheDocument();
  });

  it("posts the chosen status and refreshes the history", async () => {
    let listCalls = 0;
    const bodies: Array<Record<string, unknown>> = [];
    server.use(
      hrAdmin(),
      http.get(TRANSITIONS_URL, () => {
        listCalls++;
        return HttpResponse.json([]);
      }),
      http.post(TRANSITION_URL, async ({ request }) => {
        bodies.push((await request.json()) as Record<string, unknown>);
        return HttpResponse.json(
          buildTransition({ from_status: "probation", to_status: "confirmed" }),
          { status: 201 },
        );
      }),
    );

    const user = userEvent.setup();
    renderTab("probation");

    await user.click(
      await screen.findByRole("button", { name: /Transition Status/ }),
    );
    const dialog = await screen.findByRole("dialog");
    await user.click(within(dialog).getByRole("radio", { name: "Confirmed" }));
    await user.type(
      within(dialog).getByLabelText("Reason"),
      "Completed probation",
    );
    await user.click(
      within(dialog).getByRole("button", { name: "Apply Transition" }),
    );

    await waitFor(() => expect(bodies).toHaveLength(1));
    expect(bodies[0]).toMatchObject({
      to_status: "confirmed",
      reason: "Completed probation",
    });
    expect(bodies[0].effective_date).toMatch(/^\d{4}-\d{2}-\d{2}$/);
    await waitFor(() => expect(listCalls).toBe(2));
  });

  it("makes the new-status choice one tab stop, and the arrow keys move and check it", async () => {
    server.use(
      hrAdmin(),
      http.get(TRANSITIONS_URL, () => HttpResponse.json([])),
    );

    const user = userEvent.setup();
    renderTab("probation");

    await user.click(
      await screen.findByRole("button", { name: /Transition Status/ }),
    );
    const dialog = await screen.findByRole("dialog");
    const group = within(dialog).getByRole("radiogroup", {
      name: /New Status/,
    });
    const radios = within(group).getAllByRole("radio");
    expect(radios).toHaveLength(2);
    expect(radios.filter((r) => r.tabIndex === 0)).toHaveLength(1);

    await user.click(within(group).getByRole("radio", { name: "Confirmed" }));
    expect(
      within(group).getByRole("radio", { name: "Confirmed" }),
    ).toBeChecked();

    // Radix moves focus a tick after keydown and checks the option that
    // receives it only while the arrow key is still down; user.keyboard()
    // releases the key first, so hold it for the length of the check.
    const confirmed = within(group).getByRole("radio", { name: "Confirmed" });
    fireEvent.keyDown(confirmed, { key: "ArrowRight" });
    await waitFor(() =>
      expect(
        within(group).getByRole("radio", { name: "Terminated" }),
      ).toBeChecked(),
    );
    fireEvent.keyUp(document.activeElement ?? confirmed, { key: "ArrowRight" });
    expect(
      within(group).getByRole("radio", { name: "Confirmed" }),
    ).not.toBeChecked();
    expect(
      within(group)
        .getAllByRole("radio")
        .filter((r) => r.tabIndex === 0),
    ).toHaveLength(1);
  });
});

describe("<LifecycleTab> in a translated language (W-25)", () => {
  it.each(["am", "om"] as const)(
    "names statuses and the approver through the dictionary in %s",
    async (code) => {
      server.use(
        hrAdmin(),
        http.get(TRANSITIONS_URL, () => HttpResponse.json([buildTransition()])),
      );
      renderTab("terminated");
      expect(
        await screen.findByText("Started probation period"),
      ).toBeInTheDocument();

      const words = switchTo(code);

      expect(
        screen.getByText(
          filled(words["employee.lifecycle.terminal_body"], {
            status: words["status.terminated"],
          }),
        ),
      ).toBeInTheDocument();
      expect(
        screen.getByText(
          filled(words["employee.lifecycle.approved_by"], {
            name: "Hiwot Tadesse",
          }),
        ),
      ).toBeInTheDocument();
      expect(screen.getByText(words["status.probation"])).toBeInTheDocument();
      expect(screen.getByText(words["status.hired"])).toBeInTheDocument();
    },
  );
});
