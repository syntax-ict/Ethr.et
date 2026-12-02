import { describe, it, expect, vi } from "vitest";
import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import type { ReactNode } from "react";
import { http, HttpResponse } from "msw";
import { server } from "./msw/server";
import ApiKeysPage from "@/app/(dashboard)/settings/api-keys/page";

vi.mock("sonner", () => ({
  toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() },
}));

/** One row of `ApiKeyController::index`'s `keys` array. */
const KEY = {
  public_id: "KEY1",
  name: "Payroll export",
  key_prefix: "ethr_abcdefg",
  abilities: ["read", "payroll"],
  last_used_at: null,
  expires_at: null,
  is_active: true,
  created_at: "2026-09-01T06:00:00Z",
};

function me(permissions: string[], role = "tenant_admin") {
  return http.get("*/api/v1/auth/me", () =>
    HttpResponse.json({
      user: { public_id: "U1", name: "Test User", role },
      tenant: { public_id: "T1", name: "Demo", timezone: "Africa/Addis_Ababa" },
      permissions,
    }),
  );
}

function renderPage() {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
  });
  const Wrapper = ({ children }: { children: ReactNode }) => (
    <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>
  );
  return render(<ApiKeysPage />, { wrapper: Wrapper });
}

describe("<ApiKeysPage>", () => {
  it("revokes a key only after it is confirmed", async () => {
    // Revoking is immediate and permanent; it used to happen on one click of
    // the row's icon.
    let deletes = 0;
    server.use(
      me(["apikey.manage"]),
      http.get("*/api/v1/api-keys", () =>
        HttpResponse.json({ keys: deletes ? [] : [KEY] }),
      ),
      http.delete("*/api/v1/api-keys/KEY1", () => {
        deletes++;
        return new HttpResponse(null, { status: 204 });
      }),
    );
    const user = userEvent.setup();
    renderPage();

    const row = (await screen.findByText("Payroll export")).closest("tr")!;
    await user.click(
      within(row).getByRole("button", { name: "Revoke Payroll export" }),
    );

    const dialog = await screen.findByRole("dialog");
    expect(deletes).toBe(0);

    await user.click(within(dialog).getByRole("button", { name: "Revoke" }));
    await waitFor(() => expect(deletes).toBe(1));
  });

  it("says the list failed to load rather than that there are no keys", async () => {
    server.use(
      me(["apikey.manage"]),
      http.get("*/api/v1/api-keys", () =>
        HttpResponse.json({ title: "Server Error" }, { status: 500 }),
      ),
    );
    renderPage();

    expect(await screen.findByText("Couldn't load this")).toBeInTheDocument();
    expect(screen.queryByText("No API keys")).not.toBeInTheDocument();
  });

  it("offers the API docs only to whom the server serves them", async () => {
    // /api/docs is behind the super-admin-only `viewApiDocs` gate; a tenant
    // admin who followed the link got a bare 403 (production, 2026-10-14).
    server.use(
      me(["apikey.manage"]),
      http.get("*/api/v1/api-keys", () => HttpResponse.json({ keys: [KEY] })),
    );
    const { unmount } = renderPage();

    expect(await screen.findByText("Payroll export")).toBeInTheDocument();
    expect(
      screen.queryByRole("link", { name: /API docs/ }),
    ).not.toBeInTheDocument();
    unmount();

    server.use(me(["apikey.manage"], "super_admin"));
    renderPage();

    expect(
      await screen.findByRole("link", { name: /API docs/ }),
    ).toHaveAttribute("href", "/api/docs");
  });

  it("admits a custom role holding apikey.manage", async () => {
    server.use(
      me(["apikey.manage"], "employee"),
      http.get("*/api/v1/api-keys", () => HttpResponse.json({ keys: [KEY] })),
    );
    renderPage();

    expect(await screen.findByText("Payroll export")).toBeInTheDocument();
    expect(screen.queryByTestId("role-gate-denied")).not.toBeInTheDocument();
  });

  it("shows a new key once, with a named copy button", async () => {
    let posted: unknown = null;
    server.use(
      me(["apikey.manage"]),
      http.get("*/api/v1/api-keys", () => HttpResponse.json({ keys: [] })),
      http.post("*/api/v1/api-keys", async ({ request }) => {
        posted = await request.json();
        return HttpResponse.json(
          {
            public_id: "KEY2",
            name: "Reporting",
            key: "ethr_plainsecretvalue",
            abilities: ["read"],
            expires_at: null,
            created_at: "2026-10-01T06:00:00Z",
          },
          { status: 201 },
        );
      }),
    );
    const user = userEvent.setup();
    renderPage();

    // The header and the empty state both offer "Create key"; either opens
    // the same dialog.
    await user.click(
      (await screen.findAllByRole("button", { name: "Create key" }))[0],
    );
    await user.type(
      await screen.findByRole("textbox", { name: /Key name/ }),
      "Reporting",
    );
    await user.click(screen.getByRole("button", { name: "Create" }));

    expect(
      await screen.findByText("ethr_plainsecretvalue"),
    ).toBeInTheDocument();
    // A live region says that a key was made, and never holds the key.
    const announcer = screen
      .getAllByRole("status")
      .find((el) => el.textContent?.includes("Save this key now"));
    expect(announcer).toBeDefined();
    expect(announcer).toHaveTextContent(
      "Save this key now. It will not be shown again.",
    );
    expect(announcer).not.toHaveTextContent("ethr_plainsecretvalue");
    expect(
      screen.getByText("ethr_plainsecretvalue").closest('[role="status"]'),
    ).toBeNull();
    // A new key expires in 90 days unless the admin chooses otherwise; the
    // form had no expiry at all (API/webhook end-to-end test, 2026-10-14, D5).
    const { expires_at, ...rest } = posted as {
      expires_at: string;
      name: string;
      abilities: string[];
    };
    expect(rest).toEqual({ name: "Reporting", abilities: ["read"] });
    const days = (new Date(expires_at).getTime() - Date.now()) / 86_400_000;
    expect(days).toBeGreaterThan(89.9);
    expect(days).toBeLessThan(90.1);
    expect(screen.getByRole("button", { name: "Copy" })).toBeInTheDocument();
  });
});
