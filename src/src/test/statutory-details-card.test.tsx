import { describe, expect, it } from "vitest";
import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { http, HttpResponse } from "msw";
import { server } from "./msw/server";
import { StatutoryDetailsCard } from "@/features/payroll/components/statutory-details-card";

/**
 * The header of the monthly tax and pension schedules (2026-10-14): without
 * the employer TIN they still download, but say NOT SET where it belongs.
 */
function serve(payroll: Record<string, unknown> = {}) {
  const saved: Record<string, unknown>[] = [];
  server.use(
    http.get("*/api/v1/settings", () =>
      HttpResponse.json({
        payroll: {
          pay_period: "monthly",
          employer_tin: null,
          tax_center: null,
          pension_scheme: "private",
          pension_agency:
            "Private Organization Employees' Social Security Agency (POESSA)",
          pension_registration_number: null,
          payout_method: null,
          employer_bank_name: null,
          ...payroll,
        },
      }),
    ),
    http.put("*/api/v1/settings", async ({ request }) => {
      const body = (await request.json()) as {
        settings: Record<string, unknown>;
      };
      saved.push(body.settings);
      return HttpResponse.json({});
    }),
  );
  return saved;
}

describe("<StatutoryDetailsCard>", () => {
  it("saves the employer TIN as digits only, the tax centre and the scheme", async () => {
    const saved = serve();
    const client = new QueryClient({
      defaultOptions: { queries: { retry: false } },
    });
    render(
      <QueryClientProvider client={client}>
        <StatutoryDetailsCard />
      </QueryClientProvider>,
    );
    const user = userEvent.setup();

    await user.type(
      await screen.findByLabelText("Employer TIN"),
      "00-1234 5678",
    );
    expect(screen.getByLabelText("Employer TIN")).toHaveAttribute(
      "autocomplete",
      "off",
    );
    expect(screen.getByLabelText("Employer TIN")).toHaveAttribute(
      "spellcheck",
      "false",
    );
    await user.type(screen.getByLabelText("Tax centre"), "Bole Medium");
    await user.click(screen.getByRole("combobox", { name: /pension scheme/i }));
    await user.click(
      await screen.findByRole("option", {
        name: "Public: civil service (PSSSA)",
      }),
    );
    await user.click(screen.getByRole("button", { name: /save/i }));

    await waitFor(() => expect(saved).toHaveLength(1));
    expect(saved[0]).toEqual({
      employer_tin: "0012345678",
      tax_center: "Bole Medium",
      pension_scheme: "public",
      pension_registration_number: null,
      payout_method: null,
      employer_bank_name: null,
      employer_bank_code: null,
    });
  });

  it("names the pension agency, and keeps the scheme out of a save that did not change it", async () => {
    const saved = serve();
    const client = new QueryClient({
      defaultOptions: { queries: { retry: false } },
    });
    render(
      <QueryClientProvider client={client}>
        <StatutoryDetailsCard />
      </QueryClientProvider>,
    );
    const user = userEvent.setup();

    expect(
      await screen.findByText(
        "Your registration with Private Organization Employees' Social Security Agency (POESSA).",
      ),
    ).toBeInTheDocument();
    await user.type(
      screen.getByLabelText("Pension registration number"),
      "P-0042",
    );
    await user.click(
      screen.getByRole("combobox", { name: /how salaries are paid/i }),
    );
    await user.click(
      await screen.findByRole("option", { name: "Bank transfer" }),
    );
    await user.type(
      await screen.findByLabelText("Bank you pay from"),
      "Commercial Bank of Ethiopia",
    );
    await user.click(screen.getByRole("button", { name: /save/i }));

    await waitFor(() => expect(saved).toHaveLength(1));
    expect(saved[0]).toEqual({
      employer_tin: null,
      tax_center: null,
      pension_registration_number: "P-0042",
      payout_method: "bank",
      employer_bank_name: "Commercial Bank of Ethiopia",
      employer_bank_code: null,
    });
  });

  it("keeps the code of a bank picked from the list, and drops it when the name is typed", async () => {
    server.use(
      http.get("*/api/v1/lookups", () =>
        HttpResponse.json({
          version: "abc123abc123",
          items: {
            region: [],
            sub_city: [],
            town: [],
            bank: [
              {
                code: "awash",
                parent_code: null,
                name: "Awash Bank",
                name_am: "አዋሽ ባንክ",
                name_om: "Baankii Awaash",
                meta: {},
              },
            ],
          },
        }),
      ),
    );
    const saved = serve({ payout_method: "bank" });
    const client = new QueryClient({
      defaultOptions: { queries: { retry: false } },
    });
    render(
      <QueryClientProvider client={client}>
        <StatutoryDetailsCard />
      </QueryClientProvider>,
    );
    const user = userEvent.setup();

    await user.click(
      await screen.findByRole("combobox", { name: "Bank you pay from" }),
    );
    await user.click(await screen.findByRole("option", { name: "Awash Bank" }));
    await user.click(screen.getByRole("button", { name: /save/i }));

    await waitFor(() => expect(saved).toHaveLength(1));
    expect(saved[0]).toMatchObject({
      employer_bank_name: "Awash Bank",
      employer_bank_code: "awash",
    });
  });
});
