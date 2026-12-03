import { describe, expect, it, vi, beforeEach } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import Link from "next/link";
import { http, HttpResponse } from "msw";
import { server } from "./msw/server";
import { buildEmployee } from "./msw/handlers";
import { EmployeeDetail } from "@/app/(dashboard)/employees/[id]/employee-detail";
import VacanciesPage from "@/app/(dashboard)/vacancies/page";
import NotificationPreferencesPage from "@/app/(dashboard)/notifications/preferences/page";
import { CalendarProvider } from "@/lib/calendar/calendar-context";

/**
 * Forms that used to lose typed text without a word: the inline employee edit,
 * the vacancy dialog and the notification preferences. Each asks with the
 * app's own dialog, keeps the text on "Keep editing", asks nothing when
 * nothing changed, and asks nothing after a save.
 */
const push = vi.hoisted(() => vi.fn());
vi.mock("next/navigation", () => ({
  usePathname: () => "/employees/EMP1",
  useRouter: () => ({ push, replace: vi.fn(), back: vi.fn() }),
  useSearchParams: () => new URLSearchParams(),
}));

vi.mock("sonner", () => ({
  toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() },
}));

vi.mock("@/lib/hooks/usePermissions", () => ({
  usePermissions: () => ({
    role: "hr_admin",
    isAtLeast: () => true,
    hasRole: () => true,
    hasPermission: () => false,
    can: new Proxy({} as Record<string, boolean>, { get: () => true }),
  }),
}));

vi.mock("@/features/notifications/components/push-toggle", () => ({
  PushToggle: () => null,
}));

const QUESTION = /leave without saving\?/i;

function client() {
  return new QueryClient({
    defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
  });
}

/** A link to another page of the app, as the sidebar is. */
function OtherPage() {
  return <Link href="/somewhere-else">Somewhere else</Link>;
}

beforeEach(() => {
  push.mockReset();
  localStorage.setItem("locale", "en");
});

describe("employee record, inline edit", () => {
  function renderDetail() {
    server.use(
      http.get("*/api/v1/employees/EMP1", () =>
        HttpResponse.json(buildEmployee({ public_id: "EMP1" })),
      ),
      http.put("*/api/v1/employees/EMP1", () =>
        HttpResponse.json(buildEmployee({ public_id: "EMP1" })),
      ),
    );
    return render(
      <QueryClientProvider client={client()}>
        <CalendarProvider>
          <EmployeeDetail routeId="EMP1" />
          <OtherPage />
        </CalendarProvider>
      </QueryClientProvider>,
    );
  }

  async function edit() {
    fireEvent.click(await screen.findByRole("button", { name: /^edit$/i }));
    const name = await screen.findByDisplayValue("Abebe Kebede");
    return name as HTMLInputElement;
  }

  it("closes Cancel without asking when nothing changed", async () => {
    renderDetail();
    await edit();

    fireEvent.click(screen.getByRole("button", { name: /^cancel$/i }));

    expect(screen.queryByText(QUESTION)).toBeNull();
    expect(
      await screen.findByRole("button", { name: /^edit$/i }),
    ).toBeInTheDocument();
  });

  it("asks on Cancel with a change, keeps the text on stay, discards on leave", async () => {
    renderDetail();
    const name = await edit();
    fireEvent.change(name, { target: { value: "Abebe Changed" } });

    fireEvent.click(screen.getByRole("button", { name: /^cancel$/i }));
    expect(await screen.findByText(QUESTION)).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: /keep editing/i }));
    await waitFor(() => expect(screen.queryByText(QUESTION)).toBeNull());
    expect(screen.getByDisplayValue("Abebe Changed")).toBeInTheDocument();

    fireEvent.click(screen.getByRole("button", { name: /^cancel$/i }));
    fireEvent.click(await screen.findByRole("button", { name: /^leave$/i }));
    expect(
      await screen.findByRole("button", { name: /^edit$/i }),
    ).toBeInTheDocument();
  });

  it("stops a link click while changed, and goes on once confirmed", async () => {
    renderDetail();
    const name = await edit();

    // Nothing changed: the link is not stopped.
    const clean = fireEvent.click(screen.getByText("Somewhere else"));
    expect(clean).toBe(true);
    expect(screen.queryByText(QUESTION)).toBeNull();

    fireEvent.change(name, { target: { value: "Abebe Changed" } });
    fireEvent.click(screen.getByText("Somewhere else"));
    expect(await screen.findByText(QUESTION)).toBeInTheDocument();
    expect(push).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole("button", { name: /^leave$/i }));
    await waitFor(() => expect(push).toHaveBeenCalledWith("/somewhere-else"));
  });

  it("asks nothing after a save", async () => {
    renderDetail();
    const name = await edit();
    fireEvent.change(name, { target: { value: "Abebe Changed" } });

    fireEvent.click(screen.getByRole("button", { name: /^save$/i }));
    await screen.findByRole("button", { name: /^edit$/i });

    fireEvent.click(screen.getByText("Somewhere else"));
    expect(screen.queryByText(QUESTION)).toBeNull();
  });
});

describe("vacancy dialog", () => {
  function renderPage() {
    server.use(
      http.get("*/vacancies", () =>
        HttpResponse.json({
          data: [],
          meta: { current_page: 1, last_page: 1, total: 0 },
        }),
      ),
      http.post("*/vacancies", () =>
        HttpResponse.json(
          {
            public_id: "v9",
            title: "Welder",
            employment_type: "full_time",
            location: null,
            description: "Weld frames.",
            requirements: null,
            positions: 1,
            visibility: "internal",
            status: "open",
            published_at: null,
            closes_on: null,
            apply_email: null,
            apply_url: null,
            department: null,
            branch: null,
            created_at: "2026-10-10T08:00:00Z",
          },
          { status: 201 },
        ),
      ),
    );
    return render(
      <QueryClientProvider client={client()}>
        <VacanciesPage />
        <OtherPage />
      </QueryClientProvider>,
    );
  }

  async function open() {
    fireEvent.click(
      await screen.findByRole("button", { name: /post vacancy/i }),
    );
    return (await screen.findByLabelText(
      /about the role/i,
    )) as HTMLTextAreaElement;
  }

  it("closes without asking when nothing was typed", async () => {
    renderPage();
    await open();

    fireEvent.click(screen.getByRole("button", { name: /^cancel$/i }));

    await waitFor(() =>
      expect(screen.queryByLabelText(/about the role/i)).toBeNull(),
    );
    expect(screen.queryByText(QUESTION)).toBeNull();
  });

  it("asks on Cancel with text, and Escape opens the question and not a second close", async () => {
    renderPage();
    const description = await open();
    fireEvent.change(description, { target: { value: "Weld frames." } });

    fireEvent.click(screen.getByRole("button", { name: /^cancel$/i }));
    expect(await screen.findByText(QUESTION)).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: /keep editing/i }));
    await waitFor(() => expect(screen.queryByText(QUESTION)).toBeNull());
    expect(screen.getByLabelText(/about the role/i)).toHaveValue(
      "Weld frames.",
    );

    // Escape on the form asks; the form is still there behind the question.
    fireEvent.keyDown(screen.getByLabelText(/about the role/i), {
      key: "Escape",
    });
    expect(await screen.findByText(QUESTION)).toBeInTheDocument();
    expect(screen.getByLabelText(/about the role/i)).toBeInTheDocument();

    fireEvent.click(screen.getByRole("button", { name: /^leave$/i }));
    await waitFor(() =>
      expect(screen.queryByLabelText(/about the role/i)).toBeNull(),
    );
  });

  it("asks nothing after a successful save", async () => {
    renderPage();
    const description = await open();
    fireEvent.change(screen.getByLabelText(/^title$/i), {
      target: { value: "Welder" },
    });
    fireEvent.change(description, { target: { value: "Weld frames." } });

    fireEvent.click(screen.getByRole("button", { name: /save vacancy/i }));

    await waitFor(() =>
      expect(screen.queryByLabelText(/about the role/i)).toBeNull(),
    );
    expect(screen.queryByText(QUESTION)).toBeNull();
  });

  it("warns on a tab close while the dialog has changes, not before", async () => {
    renderPage();
    const description = await open();

    const before = new Event("beforeunload", { cancelable: true });
    window.dispatchEvent(before);
    expect(before.defaultPrevented).toBe(false);

    fireEvent.change(description, { target: { value: "Weld frames." } });
    const after = new Event("beforeunload", { cancelable: true });
    window.dispatchEvent(after);
    expect(after.defaultPrevented).toBe(true);
  });
});

describe("notification preferences", () => {
  const TYPES = ["leave_requested", "leave_approved"];
  const prefs = {
    notification_types: TYPES,
    channels: ["in_app", "email"],
    preferences: Object.fromEntries(
      TYPES.map((t) => [t, { in_app: true, email: true }]),
    ),
    channel_availability: { in_app: true, email: true },
    type_channels: Object.fromEntries(
      TYPES.map((t) => [t, ["in_app", "email"]]),
    ),
  };

  function renderPage() {
    server.use(
      http.get("*/notifications/preferences", () => HttpResponse.json(prefs)),
      http.put("*/notifications/preferences", () => HttpResponse.json(prefs)),
    );
    return render(
      <QueryClientProvider client={client()}>
        <NotificationPreferencesPage />
        <OtherPage />
      </QueryClientProvider>,
    );
  }

  it("asks before a link drops an unsaved change, and not after Save", async () => {
    renderPage();
    const box = await screen.findByRole("checkbox", {
      name: /leave requested.*email/i,
    });

    // Untouched: the link goes.
    fireEvent.click(screen.getByText("Somewhere else"));
    expect(screen.queryByText(QUESTION)).toBeNull();

    fireEvent.click(box);
    fireEvent.click(screen.getByText("Somewhere else"));
    expect(await screen.findByText(QUESTION)).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: /keep editing/i }));
    await waitFor(() => expect(screen.queryByText(QUESTION)).toBeNull());
    expect(push).not.toHaveBeenCalled();

    fireEvent.click(screen.getByRole("button", { name: /save changes/i }));
    await waitFor(() =>
      expect(
        screen.getByRole("button", { name: /save changes/i }),
      ).toBeDisabled(),
    );
    fireEvent.click(screen.getByText("Somewhere else"));
    expect(screen.queryByText(QUESTION)).toBeNull();
  });
});
