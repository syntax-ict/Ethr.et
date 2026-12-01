import { describe, it, expect, vi, beforeEach, afterEach } from "vitest";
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
import { toast } from "sonner";
import { server } from "./msw/server";
import { CalendarProvider } from "@/lib/calendar/calendar-context";
import type { components } from "@/api/generated";
import ShiftsPage from "@/app/(dashboard)/shifts/page";
import { DayStrip } from "@/features/attendance/components/mobile/day-strip";
import type { MyShift } from "@/features/attendance/api";
import { buildRoster, entryHours } from "@/features/shifts/roster";
import {
  formatShiftHours,
  shiftWorkedMinutes,
  validateSplit,
} from "@/features/shifts/segments";

vi.mock("sonner", () => ({
  toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() },
}));

vi.mock("next/navigation", () => ({
  useSearchParams: () => new URLSearchParams(""),
  useRouter: () => ({ push: vi.fn(), replace: vi.fn(), back: vi.fn() }),
  usePathname: () => "/shifts",
}));

type Shift = components["schemas"]["ShiftResource"];
type Assignment = components["schemas"]["ShiftAssignmentResource"];

function shift(overrides: Partial<Shift> = {}): Shift {
  return {
    public_id: "01HZSHIFT00000000000000001",
    name: "Morning",
    name_am: null,
    start_time: "08:30:00",
    end_time: "17:30:00",
    split_out_time: null,
    split_in_time: null,
    crosses_midnight: false,
    grace_minutes: 15,
    early_departure_minutes: 15,
    break_minutes: 60,
    working_days: "1,2,3,4,5",
    is_default: false,
    is_active: true,
    assignments_count: 0,
    created_at: "2026-09-01T06:00:00Z",
    updated_at: "2026-09-01T06:00:00Z",
    ...overrides,
  };
}

/** 08:00 to 18:00 with 12:00 to 14:00 unpaid: eight paid hours, not ten. */
const SPLIT = {
  name: "Clinic",
  start_time: "08:00:00",
  end_time: "18:00:00",
  split_out_time: "12:00",
  split_in_time: "14:00",
  break_minutes: 0,
} satisfies Partial<Shift>;

function serve(shifts: Shift[]) {
  server.use(
    http.get("*/api/v1/auth/me", () =>
      HttpResponse.json({
        user: { public_id: "U1", name: "Hana", role: "hr_admin" },
        tenant: {
          public_id: "T1",
          name: "Demo",
          timezone: "Africa/Addis_Ababa",
        },
        permissions: [
          "shift.viewAny",
          "shift.view",
          "shift.create",
          "shift.update",
        ],
      }),
    ),
    http.get("*/api/v1/shifts", () =>
      HttpResponse.json({
        data: shifts,
        meta: {
          current_page: 1,
          last_page: 1,
          per_page: 100,
          total: shifts.length,
        },
        links: {},
      }),
    ),
  );
}

function renderPage(ui: ReactNode) {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  return render(
    <QueryClientProvider client={queryClient}>
      <CalendarProvider>{ui}</CalendarProvider>
    </QueryClientProvider>,
  );
}

beforeEach(() => {
  vi.mocked(toast.error).mockClear();
});

afterEach(() => {
  vi.restoreAllMocks();
});

async function openEdit(
  user: ReturnType<typeof userEvent.setup>,
  name: string,
) {
  await screen.findByText(name);
  await user.click(screen.getByRole("button", { name: "Actions" }));
  await user.click(await screen.findByRole("menuitem", { name: /Edit/ }));
}

function capturePut() {
  const sent: { body: Record<string, unknown> | null } = { body: null };
  server.use(
    http.put("*/api/v1/shifts/:id", async ({ request }) => {
      sent.body = (await request.json()) as Record<string, unknown>;
      return HttpResponse.json(shift());
    }),
  );
  return sent;
}

describe("Shift form, second segment", () => {
  it("is off by default, and an ordinary shift saves both fields as null", async () => {
    serve([shift()]);
    const sent = capturePut();
    const user = userEvent.setup();
    renderPage(<ShiftsPage />);

    await openEdit(user, "Morning");

    expect(
      screen.getByRole("switch", { name: "Second segment" }),
    ).not.toBeChecked();
    expect(
      screen.queryByLabelText("First segment ends"),
    ).not.toBeInTheDocument();

    await user.click(screen.getByRole("button", { name: "Save changes" }));
    await waitFor(() => expect(sent.body).not.toBeNull());
    expect(sent.body).toMatchObject({
      split_out_time: null,
      split_in_time: null,
    });
    expect(sent.body).not.toHaveProperty("split_enabled");
  });

  it("states the consequence on pay without opening anything", async () => {
    serve([shift()]);
    const user = userEvent.setup();
    renderPage(<ShiftsPage />);

    await openEdit(user, "Morning");

    expect(
      screen.getByText(/The time between the segments is not paid/),
    ).toBeVisible();
  });

  it("turning it on sends both times", async () => {
    serve([shift()]);
    const sent = capturePut();
    const user = userEvent.setup();
    renderPage(<ShiftsPage />);

    await openEdit(user, "Morning");
    await user.click(screen.getByRole("switch", { name: "Second segment" }));
    fireEvent.change(screen.getByLabelText("First segment ends"), {
      target: { value: "12:30" },
    });
    fireEvent.change(screen.getByLabelText("Second segment starts"), {
      target: { value: "13:30" },
    });
    await user.click(screen.getByRole("button", { name: "Save changes" }));

    await waitFor(() => expect(sent.body).not.toBeNull());
    expect(sent.body).toMatchObject({
      start_time: "08:30",
      end_time: "17:30",
      split_out_time: "12:30",
      split_in_time: "13:30",
    });
  });

  it("turning it off on a split shift sends nulls, and an existing split loads on", async () => {
    serve([shift(SPLIT)]);
    const sent = capturePut();
    const user = userEvent.setup();
    renderPage(<ShiftsPage />);

    await openEdit(user, "Clinic");

    const toggle = screen.getByRole("switch", { name: "Second segment" });
    expect(toggle).toBeChecked();
    expect(screen.getByLabelText("First segment ends")).toHaveValue("12:00");
    expect(screen.getByLabelText("Second segment starts")).toHaveValue("14:00");

    await user.click(toggle);
    await user.click(screen.getByRole("button", { name: "Save changes" }));

    await waitFor(() => expect(sent.body).not.toBeNull());
    expect(sent.body).toMatchObject({
      split_out_time: null,
      split_in_time: null,
    });
  });

  it("names a mistake before the request and holds Save", async () => {
    serve([shift()]);
    const sent = capturePut();
    const user = userEvent.setup();
    renderPage(<ShiftsPage />);

    await openEdit(user, "Morning");
    await user.click(screen.getByRole("switch", { name: "Second segment" }));

    // After the shift ends.
    fireEvent.change(screen.getByLabelText("First segment ends"), {
      target: { value: "18:00" },
    });
    expect(
      await screen.findByText(
        "The first segment must end after the shift starts and before it ends.",
      ),
    ).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Save changes" })).toBeDisabled();

    // Second segment starts before the first ends.
    fireEvent.change(screen.getByLabelText("First segment ends"), {
      target: { value: "13:00" },
    });
    fireEvent.change(screen.getByLabelText("Second segment starts"), {
      target: { value: "12:00" },
    });
    expect(
      await screen.findByText(
        "The second segment must start after the first ends and before the shift ends.",
      ),
    ).toBeInTheDocument();

    // A segment under 30 minutes.
    fireEvent.change(screen.getByLabelText("First segment ends"), {
      target: { value: "08:40" },
    });
    fireEvent.change(screen.getByLabelText("Second segment starts"), {
      target: { value: "13:00" },
    });
    expect(
      await screen.findByText("Each segment must be at least 30 minutes long."),
    ).toBeInTheDocument();
    expect(sent.body).toBeNull();
  });

  it("shows the API refusal under the field, not only in a toast", async () => {
    serve([shift(SPLIT)]);
    server.use(
      http.put("*/api/v1/shifts/:id", () =>
        HttpResponse.json(
          {
            type: "about:blank",
            title: "Unprocessable Entity",
            status: 422,
            detail: "The given data was invalid.",
            errors: {
              split_out_time: [
                "This shift already has attendance records, so its second segment cannot be set, changed or removed.",
              ],
            },
          },
          { status: 422 },
        ),
      ),
    );
    const user = userEvent.setup();
    renderPage(<ShiftsPage />);

    await openEdit(user, "Clinic");
    fireEvent.change(screen.getByLabelText("First segment ends"), {
      target: { value: "12:30" },
    });
    await user.click(screen.getByRole("button", { name: "Save changes" }));

    const alert = await screen.findByRole("alert");
    expect(
      within(alert).getByText(/already has attendance records/),
    ).toBeInTheDocument();
    expect(screen.getByLabelText("First segment ends")).toHaveAttribute(
      "aria-invalid",
      "true",
    );
    expect(toast.error).not.toHaveBeenCalled();
  });
});

describe("Shift hours on screen", () => {
  it("lists both segments and counts eight paid hours, not ten", async () => {
    serve([shift(SPLIT)]);
    renderPage(<ShiftsPage />);

    expect(
      await screen.findByText(
        (_, el) =>
          el?.tagName === "P" &&
          el.textContent?.trim() === "08:00–12:00, 14:00–18:00",
      ),
    ).toBeInTheDocument();
    expect(screen.getByText(/8h\s+worked/)).toBeInTheDocument();
  });
});

describe("Shift hours helpers", () => {
  const ordinary = {
    start_time: "08:30:00",
    end_time: "17:30:00",
    split_out_time: null,
    split_in_time: null,
  };

  it("an ordinary shift reads as one range", () => {
    expect(formatShiftHours(ordinary, (t) => t)).toBe("08:30–17:30");
    expect(shiftWorkedMinutes(ordinary, 60)).toBe(480);
  });

  it("a split shift reads as two, and loses the gap and the break", () => {
    const split = { ...ordinary, start_time: "08:00", end_time: "18:00" };
    const both = { ...split, split_out_time: "12:00", split_in_time: "14:00" };
    expect(formatShiftHours(both, (t) => t, " – ")).toBe(
      "08:00 – 12:00, 14:00 – 18:00",
    );
    expect(shiftWorkedMinutes(both, 0)).toBe(480);
    expect(shiftWorkedMinutes(both, 30)).toBe(450);
  });

  it("derives the overnight wrap from the times, not the crosses_midnight flag", () => {
    const flagged = {
      start_time: "08:00",
      end_time: "17:00",
      crosses_midnight: true,
    };
    expect(shiftWorkedMinutes(flagged, 0)).toBe(540);
    // The server's rule: an end at or before the start is the next day.
    const overnight = {
      start_time: "22:00",
      end_time: "06:00",
      crosses_midnight: false,
    };
    expect(shiftWorkedMinutes(overnight, 0)).toBe(480);
  });

  it("a payload without the split fields reads as ordinary", () => {
    expect(
      formatShiftHours({ start_time: "08:00", end_time: "17:00" }, (t) => t),
    ).toBe("08:00–17:00");
  });

  it("validates as the server does", () => {
    const base = {
      start_time: "08:00",
      end_time: "18:00",
      split_out_time: "12:00" as string | null,
      split_in_time: "14:00" as string | null,
    };
    expect(validateSplit(base)).toEqual({});
    expect(validateSplit({ ...base, split_in_time: null })).toEqual({
      split_in_time: "both",
    });
    expect(
      validateSplit({ ...base, split_out_time: null, split_in_time: null }),
    ).toEqual({});
    expect(validateSplit({ ...base, split_out_time: "08:00" })).toEqual({
      split_out_time: "out_outside",
    });
    expect(validateSplit({ ...base, split_in_time: "12:00" })).toEqual({
      split_in_time: "in_outside",
    });
    expect(validateSplit({ ...base, split_in_time: "17:45" })).toEqual({
      split_in_time: "segment_short",
    });
    // A night shift is compared on a clock unrolled from its start.
    expect(
      validateSplit({
        start_time: "22:00",
        end_time: "06:00",
        split_out_time: "01:00",
        split_in_time: "02:00",
      }),
    ).toEqual({});
  });

  it("the roster carries both segments", () => {
    const a = {
      public_id: "A1",
      shift: shift(SPLIT),
      rotation: null,
      is_rotation: false,
      anchor_date: null,
      assignable_type: "Employee",
      assignee: { type: "employee", public_id: "E1", name: "Abebe" },
      effective_from: "2026-09-07",
      effective_to: null,
      created_at: null,
    } as Assignment;
    const roster = buildRoster([a], "2026-09-07", "2026-09-07");
    const entry = roster["2026-09-07"][0];

    expect(formatShiftHours(entryHours(entry), (t) => t)).toBe(
      "08:00–12:00, 14:00–18:00",
    );

    // An ordinary shift's entry keeps exactly the shape it had.
    const plain = buildRoster(
      [{ ...a, shift: shift() }],
      "2026-09-07",
      "2026-09-07",
    )["2026-09-07"][0];
    expect(plain).toEqual({
      name: "Morning",
      start: "08:30",
      end: "17:30",
      type: "Employee",
    });
  });
});

describe("Phone day strip", () => {
  function myShift(over: Record<string, unknown>): MyShift {
    return {
      date: "2026-09-07",
      timezone: "Africa/Addis_Ababa",
      working_day: true,
      holiday: null,
      on_leave: false,
      shift: {
        public_id: "S1",
        name: "Clinic",
        start_time: "08:00",
        end_time: "18:00",
        split_out_time: null,
        split_in_time: null,
        crosses_midnight: false,
        grace_minutes: 15,
        early_departure_minutes: 15,
        starts_at: "2026-09-07T05:00:00Z",
        ends_at: "2026-09-07T15:00:00Z",
        ...over,
      },
      attendance: {
        status: "not_checked_in",
        record_public_id: null,
        check_in: null,
        check_out: null,
        status_label: null,
        auto_checked_out: false,
      },
    } as unknown as MyShift;
  }

  function strip(shiftData: MyShift) {
    return renderPage(
      <DayStrip
        dateLine="Mon"
        clock="08:00"
        shift={shiftData}
        shiftLoading={false}
        timeOf={(iso) => String(iso)}
        formatTimeOfDay={(t) => t}
        now={new Date("2026-09-07T04:00:00Z")}
      />,
    );
  }

  it("shows both segments of a split shift", () => {
    strip(myShift({ split_out_time: "12:00", split_in_time: "14:00" }));
    expect(screen.getByText("08:00–12:00, 14:00–18:00")).toBeInTheDocument();
  });

  it("shows an ordinary shift as one range, as before", () => {
    strip(myShift({}));
    expect(screen.getByText("08:00–18:00")).toBeInTheDocument();
  });
});
