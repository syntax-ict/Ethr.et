import { describe, it, expect, vi } from "vitest";
import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { http, HttpResponse } from "msw";
import { server } from "./msw/server";
import PlatformSettingsPage from "@/app/(dashboard)/admin/platform-settings/page";

/**
 * The seller named on ETHR's invoices, for VAT (2026-12-01).
 *
 * Syntax Technology sells ETHR and is VAT-registered; prices exclude VAT. The
 * console takes its legal name, TIN and VAT number, saves only those, and says
 * whether new invoices add VAT.
 */

vi.mock("next/navigation", () => ({
  usePathname: () => "/admin/platform-settings",
  useRouter: () => ({ push: vi.fn(), replace: vi.fn(), back: vi.fn() }),
}));

vi.mock("@/lib/hooks/usePermissions", () => ({
  usePermissions: () => ({
    role: "super_admin",
    level: 100,
    permissions: [],
    hasPermission: () => true,
    isAtLeast: () => true,
    hasRole: (...roles: string[]) => roles.includes("super_admin"),
    isSuperAdmin: true,
    isTenantAdmin: false,
    isHrAdmin: false,
    isFinanceAdmin: false,
    isSupervisor: false,
    isEmployee: false,
    can: new Proxy({} as Record<string, boolean>, { get: () => true }),
  }),
}));

const STORED = {
  public_id: "01HZPLATFORM00000000000001",
  bank_name: null,
  bank_account_number: null,
  bank_account_name: null,
  payment_instructions: null,
  is_configured: false,
  seller_legal_name: null,
  seller_tin: null,
  seller_vat_number: null,
  charges_vat: false,
};

function renderPage() {
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  render(
    <QueryClientProvider client={client}>
      <PlatformSettingsPage />
    </QueryClientProvider>,
  );
}

describe("the seller on invoices", () => {
  it("saves the legal name, TIN and VAT number, and nothing else", async () => {
    let sent: Record<string, unknown> | null = null;
    server.use(
      http.get("*/api/v1/admin/platform-settings", () =>
        HttpResponse.json({ ...STORED }),
      ),
      http.put("*/api/v1/admin/platform-settings", async ({ request }) => {
        sent = (await request.json()) as Record<string, unknown>;
        return HttpResponse.json({ ...STORED, ...sent, charges_vat: true });
      }),
    );
    renderPage();

    await userEvent.type(
      await screen.findByLabelText(/legal name/i),
      "Syntax Technology",
    );
    await userEvent.type(screen.getByLabelText(/^TIN$/), "0000000001");
    await userEvent.type(
      screen.getByLabelText(/VAT registration number/i),
      "00000000002",
    );

    expect(
      screen.getByText(
        "No VAT is added until a VAT registration number is saved.",
      ),
    ).toBeInTheDocument();

    // The page's second card; each card saves on its own.
    await userEvent.click(
      screen.getAllByRole("button", { name: /save changes/i })[1],
    );

    await waitFor(() => expect(sent).not.toBeNull());
    expect(sent).toEqual({
      seller_legal_name: "Syntax Technology",
      seller_tin: "0000000001",
      seller_vat_number: "00000000002",
    });
  });

  it("says new invoices add VAT once a VAT number is held", async () => {
    server.use(
      http.get("*/api/v1/admin/platform-settings", () =>
        HttpResponse.json({
          ...STORED,
          seller_legal_name: "Syntax Technology",
          seller_tin: "0000000001",
          seller_vat_number: "00000000002",
          charges_vat: true,
        }),
      ),
    );
    renderPage();

    expect(
      await screen.findByText(/New invoices add VAT at 15%\./),
    ).toBeInTheDocument();
  });
});
