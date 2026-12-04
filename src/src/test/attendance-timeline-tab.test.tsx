import { describe, it, expect, afterEach } from "vitest";
import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import type { ReactNode } from "react";
import { http, HttpResponse } from "msw";
import { server } from "./msw/server";
import { switchTo } from "./switch-locale";
import { AttendanceTimelineTab } from "@/features/employees/components/attendance-timeline-tab";
import { CalendarProvider } from "@/lib/calendar/calendar-context";
import { setLocale } from "@/lib/i18n/translations";

const EMPLOYEE_ID = "01HZEMPLOYEE0000000000001";
const TIMELINE_URL = `*/api/v1/employees/${EMPLOYEE_ID}/attendance/timeline`;

/** The shape `EmployeeAttendanceTimelineController` returns. */
function buildTimeline() {
  return {
    employee: { public_id: EMPLOYEE_ID, name: "Abebe Kebede" },
    range: { from: "2026-01-05", to: "2026-01-06" },
    totals: {
      present: 1,
      late: 0,
      absent: 1,
      on_leave: 0,
      total_minutes_worked: 480,
    },
    days: [
      {
        date: "2026-01-05",
        status: "present",
        check_in: "08:00:00",
        check_out: "16:00:00",
        worked_minutes: 480,
        source: "biometric",
        late_minutes: null,
        is_weekend: false,
      },
      {
        date: "2026-01-06",
        status: "absent",
        check_in: null,
        check_out: null,
        worked_minutes: null,
        source: null,
        late_minutes: null,
        is_weekend: false,
      },
    ],
  };
}

function renderTab() {
  localStorage.setItem("ethr.calendar", "gregorian");
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  const Wrapper = ({ children }: { children: ReactNode }) => (
    <QueryClientProvider client={queryClient}>
      <CalendarProvider>{children}</CalendarProvider>
    </QueryClientProvider>
  );
  return render(<AttendanceTimelineTab employeeId={EMPLOYEE_ID} />, {
    wrapper: Wrapper,
  });
}

/**
 * Ten days from Wednesday 7 Jan 2026: two blank cells pad the first week
 * column. The statuses cover a translated one, a raw-code one and a rest day.
 */
function buildLongTimeline() {
  const base = buildTimeline();
  const statuses = [
    "present",
    "absent",
    "late",
    "half_day",
    "weekend",
    "weekend",
    "present",
    "present",
    "on_leave",
    "present",
  ];
  return {
    ...base,
    range: { from: "2026-01-07", to: "2026-01-16" },
    days: statuses.map((status, i) => ({
      date: `2026-01-${String(7 + i).padStart(2, "0")}`,
      status,
      check_in: null,
      check_out: null,
      worked_minutes: null,
      source: null,
      late_minutes: null,
      is_weekend: status === "weekend",
    })),
  };
}

async function renderLongGrid() {
  server.use(
    http.get(TIMELINE_URL, () => HttpResponse.json(buildLongTimeline())),
  );
  renderTab();
  const grid = await screen.findByRole("group", {
    name: "Attendance Timeline",
  });
  return { grid, days: within(grid).getAllByRole("button") };
}

describe("<AttendanceTimelineTab> heat map", () => {
  it("names the two range inputs", async () => {
    await renderLongGrid();

    expect(screen.getByLabelText("From")).toBeInTheDocument();
    expect(screen.getByLabelText("To")).toBeInTheDocument();
  });

  it("names each day by its date and the status words the legend uses", async () => {
    const { days } = await renderLongGrid();

    expect(days).toHaveLength(10);
    expect(
      screen.getByRole("button", { name: "07 Jan 2026: Present" }),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("button", { name: "08 Jan 2026: Absent" }),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("button", { name: "15 Jan 2026: On leave" }),
    ).toBeInTheDocument();
    // No translated label for it: the code, without its underscore.
    expect(
      screen.getByRole("button", { name: "10 Jan 2026: half day" }),
    ).toBeInTheDocument();
  });

  it("leaves padding cells out of the buttons and out of the accessibility tree", async () => {
    const { grid, days } = await renderLongGrid();

    // Two cells before Wednesday, and two after the 16th (a Friday).
    const padding = grid.querySelectorAll("span[aria-hidden='true']");
    expect(padding).toHaveLength(2 + 2);
    for (const cell of Array.from(padding)) {
      expect(cell.tagName).toBe("SPAN");
      expect(days).not.toContain(cell);
    }
  });

  it("marks the selected day with aria-pressed", async () => {
    const user = userEvent.setup();
    const { days } = await renderLongGrid();
    for (const day of days)
      expect(day).toHaveAttribute("aria-pressed", "false");

    await user.click(screen.getByRole("button", { name: /^08 Jan 2026/ }));

    expect(
      screen.getByRole("button", { name: /^08 Jan 2026/ }),
    ).toHaveAttribute("aria-pressed", "true");
    expect(
      screen.getByRole("button", { name: /^07 Jan 2026/ }),
    ).toHaveAttribute("aria-pressed", "false");
  });

  it("is one tab stop: the last day with data, then the selected day", async () => {
    const user = userEvent.setup();
    const { days } = await renderLongGrid();
    const stops = () => days.filter((d) => d.tabIndex === 0);

    expect(stops()).toHaveLength(1);
    expect(stops()[0]).toHaveAccessibleName(/^16 Jan 2026/);

    await user.click(screen.getByRole("button", { name: /^09 Jan 2026/ }));
    expect(stops()).toHaveLength(1);
    expect(stops()[0]).toHaveAccessibleName(/^09 Jan 2026/);
  });

  it("moves between days with the arrow keys, following the week columns", async () => {
    const user = userEvent.setup();
    await renderLongGrid();
    await user.click(screen.getByRole("button", { name: /^09 Jan 2026/ }));

    // Down is the next day in the column, Right the same weekday a week on.
    await user.keyboard("{ArrowDown}");
    expect(screen.getByRole("button", { name: /^10 Jan 2026/ })).toHaveFocus();
    await user.keyboard("{ArrowUp}");
    expect(screen.getByRole("button", { name: /^09 Jan 2026/ })).toHaveFocus();
    await user.keyboard("{ArrowRight}");
    expect(screen.getByRole("button", { name: /^16 Jan 2026/ })).toHaveFocus();
    await user.keyboard("{ArrowLeft}");
    expect(screen.getByRole("button", { name: /^09 Jan 2026/ })).toHaveFocus();
    await user.keyboard("{End}");
    expect(screen.getByRole("button", { name: /^16 Jan 2026/ })).toHaveFocus();
    await user.keyboard("{Home}");
    expect(screen.getByRole("button", { name: /^07 Jan 2026/ })).toHaveFocus();
    // Off the edge: stays put.
    await user.keyboard("{ArrowUp}");
    expect(screen.getByRole("button", { name: /^07 Jan 2026/ })).toHaveFocus();

    const stops = within(
      screen.getByRole("group", { name: "Attendance Timeline" }),
    )
      .getAllByRole("button")
      .filter((d) => d.tabIndex === 0);
    expect(stops).toHaveLength(1);
    expect(stops[0]).toHaveFocus();
  });
});

describe("<AttendanceTimelineTab> days with no record", () => {
  afterEach(() => setLocale("en"));

  /** A future workday, a past one nobody tracked, and one before hiring. */
  async function renderUnrecordedDays() {
    const base = buildLongTimeline();
    server.use(
      http.get(TIMELINE_URL, () =>
        HttpResponse.json({
          ...base,
          days: base.days.slice(0, 3).map((day, i) => ({
            ...day,
            status: ["upcoming", "not_tracked", "not_employed"][i],
          })),
        }),
      ),
    );
    renderTab();
    return within(await screen.findByRole("group")).getAllByRole("button");
  }

  it("names a future day with the dictionary label, not the raw code", async () => {
    const days = await renderUnrecordedDays();

    expect(days.map((d) => d.getAttribute("aria-label"))).toEqual([
      "07 Jan 2026: Upcoming",
      "08 Jan 2026: Not recorded",
      "09 Jan 2026: Not employed",
    ]);
  });

  it("names it in Amharic too", async () => {
    setLocale("am");
    const days = await renderUnrecordedDays();

    const names = days.map((d) => d.getAttribute("aria-label") ?? "");
    expect(names[0]).toMatch(/: መጪ$/);
    expect(names[1]).toMatch(/: አልተመዘገበም$/);
    expect(names[2]).toMatch(/: ያልተቀጠረ$/);
  });
});

describe("<AttendanceTimelineTab>", () => {
  it("asks for the selected range and shows its totals", async () => {
    const seen: URLSearchParams[] = [];
    server.use(
      http.get(TIMELINE_URL, ({ request }) => {
        seen.push(new URL(request.url).searchParams);
        return HttpResponse.json(buildTimeline());
      }),
    );
    renderTab();

    expect(await screen.findByText("8.0")).toBeInTheDocument();
    expect(screen.getByText("05 Jan 2026 to 06 Jan 2026")).toBeInTheDocument();
    await waitFor(() => expect(seen).toHaveLength(1));
    expect(seen[0].get("from")).toMatch(/^\d{4}-\d{2}-\d{2}$/);
    expect(seen[0].get("to")).toMatch(/^\d{4}-\d{2}-\d{2}$/);
  });

  it("reports a failed load and retries it, instead of a skeleton forever", async () => {
    // Regression: `isLoading || !data` rendered the skeleton, and after a
    // failure `data` never arrives — so the tab looked like it was loading
    // indefinitely, with no message and no retry.
    let calls = 0;
    server.use(
      http.get(TIMELINE_URL, () => {
        calls++;
        return calls === 1
          ? new HttpResponse(null, { status: 500 })
          : HttpResponse.json(buildTimeline());
      }),
    );
    const user = userEvent.setup();
    renderTab();

    await user.click(await screen.findByRole("button", { name: /Try again/ }));
    expect(await screen.findByText("8.0")).toBeInTheDocument();
  });
});

describe("<AttendanceTimelineTab> in a translated language (W-25)", () => {
  it("names the selected day's status in the reader's language", async () => {
    const user = userEvent.setup();
    await renderLongGrid();
    await user.click(
      screen.getByRole("button", { name: "15 Jan 2026: On leave" }),
    );
    const detail = document.querySelector("p.capitalize");
    expect(detail).toHaveTextContent("On leave");

    const om = switchTo("om");

    expect(detail).toHaveTextContent(om["employee.attendance.on_leave"]);
    expect(detail).not.toHaveTextContent("On leave");
  });
});
