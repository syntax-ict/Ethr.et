import { describe, it, expect, vi, beforeEach, afterEach } from "vitest";
import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import type { ReactNode } from "react";
import { http, HttpResponse } from "msw";
import { toast } from "sonner";
import { server } from "./msw/server";
import { buildEmployee } from "./msw/handlers";
import { CalendarProvider } from "@/lib/calendar/calendar-context";
import type { components } from "@/api/generated";
import ShiftAssignmentsPage from "@/app/(dashboard)/shifts/assignments/page";
import { planAssignment, replacementOf } from "@/features/shifts/replaced";

vi.mock("sonner", () => ({
  toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() },
}));

vi.mock("next/navigation", () => ({
  useSearchParams: () => new URLSearchParams(""),
  useRouter: () => ({ push: vi.fn(), replace: vi.fn(), back: vi.fn() }),
  usePathname: () => "/shifts/assignments",
}));

type Shift = components["schemas"]["ShiftResource"];
type Assignment = components["schemas"]["ShiftAssignmentResource"];

const MORNING = "01HZSHIFT00000000000000001";
const NIGHT = "01HZSHIFT00000000000000002";

function shift(publicId: string, name: string, over: Partial<Shift> = {}) {
  return {
    public_id: publicId,
    name,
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
    ...over,
  } as Shift;
}

const morning = () => shift(MORNING, "Morning");
const night = (over: Partial<Shift> = {}) => shift(NIGHT, "Night", over);

function assignment(over: Partial<Assignment> = {}): Assignment {
  return {
    public_id: "01HZASSIGNMENT000000000001",
    shift: morning(),
    rotation: null,
    is_rotation: false,
    anchor_date: null,
    assignable_type: "Employee",
    assignee: {
      type: "employee",
      public_id: "01HZEMPLOYEE0000000000001",
      name: "Abebe Kebede",
    },
    effective_from: "2026-09-01",
    effective_to: null,
    created_at: "2026-09-01T06:00:00Z",
    ...over,
  };
}

/** The later assignment that takes the first one over. */
const later = (over: Partial<Assignment> = {}) =>
  assignment({
    public_id: "01HZASSIGNMENT000000000002",
    shift: night(),
    effective_from: "2026-10-01",
    ...over,
  });

const HR_ADMIN = [
  "shift.viewAny",
  "shift.view",
  "shift.create",
  "shift.update",
  "employee.viewAny",
];

function paged<T>(rows: T[]) {
  return HttpResponse.json({
    data: rows,
    meta: {
      current_page: 1,
      last_page: 1,
      per_page: 100,
      total: rows.length,
    },
    links: {},
  });
}

function serve(schedule: Assignment[], permissions = HR_ADMIN) {
  server.use(
    http.get("*/api/v1/auth/me", () =>
      HttpResponse.json({
        user: { public_id: "U1", name: "Hana", role: "hr_admin" },
        tenant: {
          public_id: "T1",
          name: "Demo",
          timezone: "Africa/Addis_Ababa",
        },
        permissions,
      }),
    ),
    http.get("*/api/v1/shifts", () => paged([morning(), night()])),
    http.get("*/api/v1/shifts/schedule", () => paged(schedule)),
    http.get("*/api/v1/employees", () => paged([buildEmployee()])),
    http.get("*/api/v1/organization/departments", () => paged([])),
    http.get("*/api/v1/organization/branches", () => paged([])),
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

/** 10:00 in Addis on 2026-10-07. */
function today() {
  vi.useFakeTimers({ toFake: ["Date"] });
  vi.setSystemTime(new Date("2026-10-07T07:00:00Z"));
}

beforeEach(() => {
  vi.mocked(toast.error).mockClear();
  vi.mocked(toast.success).mockClear();
});

afterEach(() => {
  vi.restoreAllMocks();
  vi.useRealTimers();
});

/** The card that shows `shiftName`'s assignment starting `from`-ish: by its row. */
async function cardOf(name: string) {
  return (await screen.findByText(name)).closest("div.flex-1") as HTMLElement;
}

describe("replacementOf", () => {
  const T = "2026-10-07";

  it("needs a later start for the same assignee that still runs", () => {
    const x = assignment();
    expect(replacementOf(x, [x, later()], T)).toMatchObject({ started: true });
    expect(
      replacementOf(x, [x, later({ effective_from: "2026-11-01" })], T),
    ).toMatchObject({ started: false });
    // Earlier start, same start, another assignee, already finished.
    expect(
      replacementOf(x, [x, later({ effective_from: "2026-08-01" })], T),
    ).toBeNull();
    expect(
      replacementOf(x, [x, later({ effective_from: "2026-09-01" })], T),
    ).toBeNull();
    expect(
      replacementOf(
        x,
        [
          x,
          later({
            assignee: { type: "employee", public_id: "OTHER", name: "B" },
          }),
        ],
        T,
      ),
    ).toBeNull();
    expect(
      replacementOf(
        x,
        [
          x,
          later({ effective_from: "2026-09-10", effective_to: "2026-09-20" }),
        ],
        T,
      ),
    ).toBeNull();
  });

  it("is covered, not replaced, when the later one ends inside this one's span", () => {
    const x = assignment();
    const y = later({ effective_to: "2026-10-31" });
    expect(replacementOf(x, [x, y], T)).toMatchObject({
      started: true,
      until: "2026-10-31",
    });
    const bounded = assignment({ effective_to: "2026-12-31" });
    expect(replacementOf(bounded, [bounded, y], T)?.until).toBe("2026-10-31");
  });

  it("is replaced when the later one ends on or after this one ends", () => {
    const x = assignment({ effective_to: "2026-10-31" });
    expect(
      replacementOf(x, [x, later({ effective_to: "2026-10-31" })], T)?.until,
    ).toBeNull();
    expect(
      replacementOf(x, [x, later({ effective_to: "2026-12-31" })], T)?.until,
    ).toBeNull();
  });

  it("ignores a replacement that starts after this one has ended", () => {
    const x = assignment({ effective_to: "2026-09-30" });
    expect(replacementOf(x, [x, later()], T)).toBeNull();
    const y = assignment({ effective_to: "2026-10-01" });
    expect(replacementOf(y, [y, later()], T)).not.toBeNull();
  });

  it("ignores a replacement whose shift or rotation is switched off", () => {
    const x = assignment();
    expect(
      replacementOf(x, [x, later({ shift: night({ is_active: false }) })], T),
    ).toBeNull();
    const rota = {
      public_id: "R1",
      name: "Ward rota",
      is_active: false,
    } as Assignment["rotation"];
    expect(
      replacementOf(
        x,
        [x, later({ shift: null, rotation: rota, is_rotation: true })],
        T,
      ),
    ).toBeNull();
    expect(
      replacementOf(
        x,
        [
          x,
          later({
            shift: null,
            rotation: { ...rota!, is_active: true },
            is_rotation: true,
          }),
        ],
        T,
      ),
    ).not.toBeNull();
  });
});

describe("planAssignment", () => {
  const who = { type: "employee", publicId: "01HZEMPLOYEE0000000000001" };

  it("ends the day before, and blocks one that starts on or after", () => {
    const x = assignment();
    const same = assignment({ public_id: "S", effective_from: "2026-10-10" });
    const plan = planAssignment(
      [x, same],
      who,
      "2026-10-10",
      "",
      "2026-10-07",
      true,
    );
    expect(plan.replaced.map((r) => [r.assignment.public_id, r.endOn])).toEqual(
      [[x.public_id, "2026-10-09"]],
    );
    expect(plan.blocked.map((b) => b.public_id)).toEqual(["S"]);
  });

  it("replaces nothing for an inactive shift or an unchosen person", () => {
    const x = assignment();
    expect(
      planAssignment([x], who, "2026-10-10", "", "2026-10-07", false).replaced,
    ).toEqual([]);
    expect(
      planAssignment(
        [x],
        { type: "employee", publicId: "" },
        "2026-10-10",
        "",
        "2026-10-07",
        true,
      ).replaced,
    ).toEqual([]);
  });
});

describe("Shift assignments page: replaced", () => {
  it("marks the earlier assignment Replaced once the later one has started", async () => {
    today();
    serve([assignment(), later()]);
    renderPage(<ShiftAssignmentsPage />);

    const old = await cardOf("Morning");
    expect(within(old).getByText("Replaced")).toBeInTheDocument();
    expect(within(old).queryByText("Active")).not.toBeInTheDocument();
    expect(within(old).getByText(/^By Night from /)).toBeInTheDocument();

    const current = await cardOf("Night");
    expect(within(current).getByText("Active")).toBeInTheDocument();
    expect(within(current).queryByText("Replaced")).not.toBeInTheDocument();
  });

  it("keeps Active and says it is covered while a dated assignment runs", async () => {
    today();
    serve([assignment(), later({ effective_to: "2026-10-31" })]);
    renderPage(<ShiftAssignmentsPage />);

    const old = await cardOf("Morning");
    expect(within(old).getByText("Active")).toBeInTheDocument();
    expect(within(old).queryByText("Replaced")).not.toBeInTheDocument();
    expect(
      within(old).getByText(/^Covered by Night from .+ to /),
    ).toBeInTheDocument();
  });

  it("keeps Active and says when a later start will replace it", async () => {
    today();
    serve([assignment(), later({ effective_from: "2026-11-01" })]);
    renderPage(<ShiftAssignmentsPage />);

    const old = await cardOf("Morning");
    expect(within(old).getByText("Active")).toBeInTheDocument();
    expect(within(old).queryByText("Replaced")).not.toBeInTheDocument();
    expect(
      within(old).getByText(/^Replaced by Night from /),
    ).toBeInTheDocument();
  });

  it("is not replaced by an assignment whose shift is switched off", async () => {
    today();
    serve([assignment(), later({ shift: night({ is_active: false }) })]);
    renderPage(<ShiftAssignmentsPage />);

    const old = await cardOf("Morning");
    expect(within(old).getByText("Active")).toBeInTheDocument();
    expect(within(old).queryByText(/Replaced/)).not.toBeInTheDocument();
  });

  it("names a rotation that replaces it", async () => {
    today();
    serve([
      assignment(),
      later({
        shift: null,
        is_rotation: true,
        rotation: {
          public_id: "R1",
          name: "Ward rota",
          name_am: null,
          description: null,
          cycle_days: 8,
          is_active: true,
          created_at: null,
          updated_at: null,
        },
      }),
    ]);
    renderPage(<ShiftAssignmentsPage />);

    const old = await cardOf("Morning");
    expect(within(old).getByText(/^By Ward rota from /)).toBeInTheDocument();
  });
});

describe("Shift assignments page: assigning over an existing one", () => {
  async function openAndPick(user: ReturnType<typeof userEvent.setup>) {
    await user.click(
      (await screen.findAllByRole("button", { name: /Assign/ }))[0],
    );
    const dialog = await screen.findByRole("dialog");
    await user.click(within(dialog).getByRole("combobox", { name: /Shift/ }));
    await user.click(await screen.findByRole("option", { name: /Night/ }));
    await user.click(
      within(dialog).getByRole("combobox", { name: /Employee/ }),
    );
    await user.click(await screen.findByRole("option", { name: /Abebe/ }));
    return dialog;
  }

  function capture() {
    const posted: unknown[] = [];
    const ended: { id: string; body: unknown }[] = [];
    server.use(
      http.post("*/api/v1/shifts/assign", async ({ request }) => {
        posted.push(await request.json());
        return HttpResponse.json(later());
      }),
      http.patch(
        "*/api/v1/shifts/assignments/:id",
        async ({ params, request }) => {
          ended.push({ id: String(params.id), body: await request.json() });
          return HttpResponse.json(assignment());
        },
      ),
    );
    return { posted, ended };
  }

  it("offers to end the one it replaces, ticked, and ends it the day before", async () => {
    today();
    serve([assignment()]);
    const { posted, ended } = capture();
    const user = userEvent.setup();
    renderPage(<ShiftAssignmentsPage />);

    const dialog = await openAndPick(user);
    const box = within(dialog).getByRole("checkbox", {
      name: /^End Morning on /,
    });
    expect(box).toBeChecked();

    // The new one starts today (2026-10-07), so the old one ends 2026-10-06.
    await user.click(
      within(dialog).getByRole("button", { name: "Assign Shift" }),
    );

    await waitFor(() => expect(ended).toHaveLength(1));
    expect(ended[0]).toEqual({
      id: "01HZASSIGNMENT000000000001",
      body: { effective_to: "2026-10-06" },
    });
    expect(posted).toHaveLength(1);
  });

  it("leaves the old one alone when the box is unticked", async () => {
    today();
    serve([assignment()]);
    const { posted, ended } = capture();
    const user = userEvent.setup();
    renderPage(<ShiftAssignmentsPage />);

    const dialog = await openAndPick(user);
    await user.click(
      within(dialog).getByRole("checkbox", { name: /^End Morning on / }),
    );
    await user.click(
      within(dialog).getByRole("button", { name: "Assign Shift" }),
    );

    await waitFor(() => expect(posted).toHaveLength(1));
    await waitFor(() => expect(toast.success).toHaveBeenCalled());
    expect(ended).toEqual([]);
  });

  it("keeps the new assignment and reports the error when ending fails", async () => {
    today();
    serve([assignment()]);
    const { posted } = capture();
    server.use(
      http.patch("*/api/v1/shifts/assignments/:id", () =>
        HttpResponse.json(
          {
            type: "https://ethr.et/errors/x",
            title: "Refused",
            status: 422,
            detail: "That assignment cannot end then.",
          },
          { status: 422 },
        ),
      ),
    );
    const user = userEvent.setup();
    renderPage(<ShiftAssignmentsPage />);

    const dialog = await openAndPick(user);
    await user.click(
      within(dialog).getByRole("button", { name: "Assign Shift" }),
    );

    await waitFor(() => expect(toast.error).toHaveBeenCalled());
    expect(posted).toHaveLength(1);
    expect(toast.success).toHaveBeenCalledWith("Shift assigned successfully");
  });

  it("offers no checkbox for one that starts on the same day or later", async () => {
    today();
    serve([assignment({ effective_from: "2026-10-07" })]);
    const user = userEvent.setup();
    renderPage(<ShiftAssignmentsPage />);

    const dialog = await openAndPick(user);
    expect(within(dialog).queryByRole("checkbox")).not.toBeInTheDocument();
    expect(
      within(dialog).getByText(
        "'Morning' starts on the same day or later. End or remove it in the list.",
      ),
    ).toBeInTheDocument();
  });

  it("shows the replaced one as text only without shift.update", async () => {
    today();
    serve([assignment()], ["shift.viewAny", "shift.view", "employee.viewAny"]);
    const user = userEvent.setup();
    renderPage(<ShiftAssignmentsPage />);

    // Without shift.update there is no assign button either way; open it the
    // way the empty state does not, through the header action.
    const dialog = await openAndPick(user);
    expect(within(dialog).queryByRole("checkbox")).not.toBeInTheDocument();
    expect(within(dialog).getByText(/^End Morning on /)).toBeInTheDocument();
  });
});
