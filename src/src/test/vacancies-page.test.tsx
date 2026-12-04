import { describe, it, expect, vi, beforeEach } from "vitest";
import { render, screen, fireEvent, waitFor } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { http, HttpResponse } from "msw";
import { server } from "./msw/server";
import VacanciesPage from "@/app/(dashboard)/vacancies/page";
import { toast } from "sonner";
import type { Vacancy } from "@/features/vacancies/api";

/**
 * Vacancies inside the app: employees read what is open; whoever holds
 * `vacancy.manage` sees every state and can post, close and reopen.
 */
const canManage = vi.fn(() => false);
// Pages that ask before a form with changes is left read the router.
vi.mock("next/navigation", () => ({
  useRouter: () => ({ push: vi.fn() }),
}));

vi.mock("@/lib/hooks/usePermissions", () => ({
  usePermissions: () => ({ can: { manageVacancies: canManage() } }),
}));

vi.mock("sonner", () => ({
  toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() },
}));

function vacancy(overrides: Partial<Vacancy>): Vacancy {
  return {
    public_id: "v1",
    title: "Machine operator",
    employment_type: "full_time",
    location: null,
    description: "Run the line.",
    requirements: null,
    positions: 1,
    visibility: "internal",
    status: "open",
    published_at: "2026-10-10T08:00:00Z",
    closes_on: null,
    apply_email: null,
    apply_url: null,
    department: null,
    branch: null,
    created_at: "2026-10-10T08:00:00Z",
    ...overrides,
  };
}

function page(rows: Vacancy[]) {
  return {
    data: rows,
    meta: { current_page: 1, last_page: 1, total: rows.length },
  };
}

function renderPage() {
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
  });
  return render(
    <QueryClientProvider client={client}>
      <VacanciesPage />
    </QueryClientProvider>,
  );
}

beforeEach(() => {
  canManage.mockReturnValue(false);
  localStorage.setItem("locale", "en");
});

describe("Vacancies page", () => {
  it("shows an employee the open positions, without managing controls", async () => {
    server.use(
      http.get("*/vacancies", () => HttpResponse.json(page([vacancy({})]))),
    );

    renderPage();

    expect(await screen.findByText("Machine operator")).toBeInTheDocument();
    expect(
      screen.queryByRole("button", { name: /post vacancy/i }),
    ).not.toBeInTheDocument();
    expect(screen.queryByRole("radio")).not.toBeInTheDocument();
  });

  it("lets HR filter by state and close an open vacancy", async () => {
    canManage.mockReturnValue(true);
    let body: Record<string, unknown> | null = null;
    server.use(
      http.get("*/vacancies", () =>
        HttpResponse.json(
          page([
            vacancy({}),
            vacancy({
              public_id: "v2",
              title: "Draft role",
              status: "draft",
              published_at: null,
            }),
          ]),
        ),
      ),
      http.put("*/vacancies/v1", async ({ request }) => {
        body = (await request.json()) as Record<string, unknown>;
        return HttpResponse.json(vacancy({ status: "closed" }));
      }),
    );

    renderPage();

    expect(await screen.findByText("Machine operator")).toBeInTheDocument();
    expect(screen.queryByText("Draft role")).not.toBeInTheDocument();

    fireEvent.click(screen.getByRole("radio", { name: /draft/i }));
    expect(screen.getByText("Draft role")).toBeInTheDocument();

    fireEvent.click(screen.getByRole("radio", { name: /open/i }));
    fireEvent.click(screen.getByRole("button", { name: /^close$/i }));
    await waitFor(() => expect(body).toEqual({ status: "closed" }));
  });

  it("lets HR put a vacancy on the public website, and marks the ones that are", async () => {
    canManage.mockReturnValue(true);
    let body: Record<string, unknown> | null = null;
    server.use(
      http.get("*/vacancies", () =>
        HttpResponse.json(
          page([
            vacancy({ visibility: "public" }),
            vacancy({ public_id: "v2", title: "Shift lead" }),
          ]),
        ),
      ),
      http.post("*/vacancies", async ({ request }) => {
        body = (await request.json()) as Record<string, unknown>;
        return HttpResponse.json(
          vacancy({ public_id: "v3", title: "Welder", visibility: "public" }),
          { status: 201 },
        );
      }),
    );

    renderPage();

    expect(await screen.findByText("Machine operator")).toBeInTheDocument();
    // Only the public one carries the mark.
    expect(screen.getAllByText("On website")).toHaveLength(1);

    fireEvent.click(screen.getByRole("button", { name: /post vacancy/i }));
    fireEvent.change(await screen.findByLabelText(/^title$/i), {
      target: { value: "Welder" },
    });
    fireEvent.change(screen.getByLabelText(/about the role/i), {
      target: { value: "Weld frames." },
    });
    fireEvent.click(screen.getByRole("combobox", { name: /who can see it/i }));
    fireEvent.click(
      await screen.findByRole("option", {
        name: "Employees and the organisation's public website",
      }),
    );
    expect(
      screen.getByText(/anyone can read it under open positions/i),
    ).toBeInTheDocument();

    fireEvent.click(screen.getByRole("button", { name: /save vacancy/i }));
    await waitFor(() =>
      expect(body).toMatchObject({ title: "Welder", visibility: "public" }),
    );
  });

  // After a refused save focus stayed on the Save button, so a keyboard user
  // was not told which field was refused.
  it("moves focus to the first refused field, in form order, after a refused save", async () => {
    canManage.mockReturnValue(true);
    server.use(
      http.get("*/vacancies", () => HttpResponse.json(page([vacancy({})]))),
      http.post("*/vacancies", () =>
        HttpResponse.json(
          {
            type: "validation_error",
            title: "Validation Failed",
            status: 422,
            detail: "The given data was invalid.",
            // Listed out of form order on purpose: the form draws the title
            // before the description and the apply e-mail.
            errors: {
              apply_email: ["The apply email must be a valid email."],
              description: ["The description is too short."],
              title: ["The title has already been taken."],
            },
          },
          { status: 422 },
        ),
      ),
    );

    renderPage();
    await screen.findByText("Machine operator");
    fireEvent.click(screen.getByRole("button", { name: /post vacancy/i }));
    fireEvent.change(await screen.findByLabelText(/^title$/i), {
      target: { value: "Welder" },
    });
    fireEvent.change(screen.getByLabelText(/about the role/i), {
      target: { value: "Weld." },
    });
    fireEvent.click(screen.getByRole("button", { name: /save vacancy/i }));

    const title = await screen.findByLabelText(/^title$/i);
    await waitFor(() => expect(title).toHaveFocus());
    expect(title).toHaveAttribute("aria-invalid", "true");
  });

  it("leaves focus alone when the refusal names no field the form shows", async () => {
    canManage.mockReturnValue(true);
    server.use(
      http.get("*/vacancies", () => HttpResponse.json(page([vacancy({})]))),
      http.post("*/vacancies", () =>
        HttpResponse.json(
          {
            type: "validation_error",
            title: "Validation Failed",
            status: 422,
            detail: "The given data was invalid.",
            errors: { slug: ["The slug is taken."] },
          },
          { status: 422 },
        ),
      ),
    );

    renderPage();
    await screen.findByText("Machine operator");
    fireEvent.click(screen.getByRole("button", { name: /post vacancy/i }));
    fireEvent.change(await screen.findByLabelText(/^title$/i), {
      target: { value: "Welder" },
    });
    fireEvent.change(screen.getByLabelText(/about the role/i), {
      target: { value: "Weld." },
    });
    const save = screen.getByRole("button", { name: /save vacancy/i });
    save.focus();
    fireEvent.click(save);

    await waitFor(() => expect(toast.error).toHaveBeenCalled());
    expect(screen.getByLabelText(/^title$/i)).not.toHaveFocus();
    expect(screen.getByLabelText(/about the role/i)).not.toHaveFocus();
  });
});
