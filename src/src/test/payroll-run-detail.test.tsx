import { describe, it, expect, vi, beforeEach, afterEach } from "vitest";
import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { CalendarProvider } from "@/lib/calendar/calendar-context";
import type { ReactNode } from "react";
import { http, HttpResponse } from "msw";
import { server } from "./msw/server";
import { PayrollRunDetail } from "@/app/(dashboard)/payroll/[id]/payroll-run-detail";

vi.mock("sonner", () => ({
  toast: { success: vi.fn(), error: vi.fn(), info: vi.fn(), warning: vi.fn() },
}));

/** Shaped like PayrollRunResource with its entries loaded. */
const RUN = {
  public_id: "RUN1",
  period_label: "Meskerem 2019",
  period_start: "2026-09-11",
  period_end: "2026-10-10",
  status: "completed",
  employee_count: 1,
  gross_total_cents: 1500000,
  net_total_cents: 1234567,
  tax_total_cents: 200000,
  entries: [
    {
      public_id: "ENT1",
      employee: { public_id: "EMP1", name: "Abebe Kebede" },
      employee_public_id: "EMP1",
      basic_salary_cents: 1500000,
      allowances: [],
      deductions: [],
      gross_cents: 1500000,
      income_tax_cents: 200000,
      employee_pension_cents: 105000,
      employer_pension_cents: 165000,
      other_deductions_cents: 0,
      net_cents: 1234567,
    },
  ],
  processed_at: "2026-10-10T06:00:00Z",
  approved_at: null,
  voided_at: null,
  void_reason: null,
  reprocessed_from_public_id: null,
  created_at: "2026-10-10T06:00:00Z",
};

function me(role: string, permissions: string[]) {
  return http.get("*/api/v1/auth/me", () =>
    HttpResponse.json({
      user: { public_id: "U1", name: "Test User", role },
      tenant: { public_id: "T1", name: "Demo", timezone: "Africa/Addis_Ababa" },
      permissions,
    }),
  );
}

function renderDetail() {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
  });
  const Wrapper = ({ children }: { children: ReactNode }) => (
    <QueryClientProvider client={queryClient}>
      <CalendarProvider>{children}</CalendarProvider>
    </QueryClientProvider>
  );
  return render(<PayrollRunDetail routeId="RUN1" />, { wrapper: Wrapper });
}

let saved: Blob[] = [];

beforeEach(() => {
  saved = [];
  vi.spyOn(URL, "createObjectURL").mockImplementation((blob) => {
    saved.push(blob as Blob);
    return "blob:mock";
  });
  vi.spyOn(HTMLAnchorElement.prototype, "click").mockImplementation(() => {});
  server.use(
    http.get("*/api/v1/payroll/runs/RUN1", () => HttpResponse.json(RUN)),
  );
});

afterEach(() => {
  vi.restoreAllMocks();
});

describe("<PayrollRunDetail> skipped employees", () => {
  // Production QA 2026-10-15 F1: a run that skipped employees for having no
  // salary said nothing about them anywhere.
  it("says how many employees were skipped for having no salary", async () => {
    server.use(me("finance_admin", ["payroll.viewAll"]));
    server.use(
      http.get("*/api/v1/payroll/runs/RUN1", () =>
        HttpResponse.json({ ...RUN, employee_count: 1, skipped_no_salary: 2 }),
      ),
    );
    renderDetail();

    expect(
      await screen.findByText(
        "2 employees were skipped because no salary is set for them",
      ),
    ).toBeInTheDocument();
  });

  it("says nothing when nobody was skipped", async () => {
    server.use(me("finance_admin", ["payroll.viewAll"]));
    server.use(
      http.get("*/api/v1/payroll/runs/RUN1", () =>
        HttpResponse.json({ ...RUN, skipped_no_salary: 0 }),
      ),
    );
    renderDetail();

    await screen.findByText("Meskerem 2019");
    expect(screen.queryByText(/skipped because no salary/)).toBeNull();
  });
});

describe("<PayrollRunDetail> actions", () => {
  it("offers Approve to a role holding payroll.approve, whatever its tier", async () => {
    // PayrollRunPolicy checks `payroll.approve`; the page asked for the
    // tenant-admin tier, so a finance-tier custom role granted the permission
    // never saw the button.
    server.use(me("finance_admin", ["payroll.viewAll", "payroll.approve"]));
    renderDetail();

    expect(
      await screen.findByRole("button", { name: /Approve Payroll/ }),
    ).toBeInTheDocument();
    expect(
      screen.queryByRole("button", { name: /Void Payroll/ }),
    ).not.toBeInTheDocument();
  });

  it("hides Approve from a role without payroll.approve", async () => {
    server.use(me("tenant_admin", ["payroll.viewAll", "payroll.void"]));
    renderDetail();

    expect(
      await screen.findByRole("button", { name: /Void Payroll/ }),
    ).toBeInTheDocument();
    expect(
      screen.queryByRole("button", { name: /Approve Payroll/ }),
    ).not.toBeInTheDocument();
  });
});

describe("<PayrollRunDetail> exports", () => {
  it("offers no bank transfer file before the run is approved", async () => {
    server.use(me("finance_admin", ["payroll.viewAll"]));
    const user = userEvent.setup();
    renderDetail();

    await user.click(await screen.findByRole("button", { name: /Export/ }));
    expect(
      await screen.findByRole("menuitem", { name: /Payroll Register/i }),
    ).toBeInTheDocument();
    expect(
      screen.queryByRole("menuitem", { name: /Bank Transfer/i }),
    ).not.toBeInTheDocument();
  });

  it("writes the bank transfer file with each amount in one column", async () => {
    server.use(
      me("finance_admin", ["payroll.viewAll"]),
      http.get("*/api/v1/payroll/runs/RUN1", () =>
        HttpResponse.json({ ...RUN, status: "approved" }),
      ),
      http.get("*/api/v1/payroll/runs/RUN1/export/bank", () =>
        HttpResponse.json({
          period: "Meskerem 2019",
          total_entries: 1,
          total_amount_cents: 1234567,
          rows: [
            {
              employee_name: "Abebe Kebede",
              employee_code: "E001",
              bank_name: "Commercial Bank of Ethiopia",
              branch_name: "Bole",
              account_number: "1000123456789",
              net_amount_cents: 1234567,
            },
          ],
        }),
      ),
    );
    const user = userEvent.setup();
    renderDetail();

    await user.click(await screen.findByRole("button", { name: /Export/ }));
    await user.click(
      await screen.findByRole("menuitem", { name: /Bank Transfer/i }),
    );

    await waitFor(() => expect(saved).toHaveLength(1));
    expect((await saved[0].text()).split("\n")).toEqual([
      "Employee Name,Employee Code,Bank,Branch,Account Number,Net Amount (ETB)",
      "Abebe Kebede,E001,Commercial Bank of Ethiopia,Bole,1000123456789,12345.67",
    ]);
  });

  it("names the people the bank file cannot pay", async () => {
    // A-Z review F-02: a run where some employees have no account number
    // downloaded with "Bank transfer file downloaded" and nothing else; the
    // audit run's file had 25 blank account numbers.
    const row = {
      bank_name: "",
      branch_name: "",
      account_number: "",
      net_amount_cents: 100000,
    };
    server.use(
      me("finance_admin", ["payroll.viewAll"]),
      http.get("*/api/v1/payroll/runs/RUN1", () =>
        HttpResponse.json({ ...RUN, status: "approved" }),
      ),
      http.get("*/api/v1/payroll/runs/RUN1/export/bank", () =>
        HttpResponse.json({
          period: "Meskerem 2019",
          total_entries: 3,
          total_amount_cents: 300000,
          rows: [
            { ...row, employee_name: "Abebe Kebede", employee_code: "E001" },
            {
              ...row,
              employee_name: "Sara Alemu",
              employee_code: "E002",
              bank_name: "Awash Bank",
              account_number: "0123456789",
            },
            { ...row, employee_name: "Hana Tesfaye", employee_code: "E003" },
          ],
        }),
      ),
    );
    const { toast } = await import("sonner");
    const user = userEvent.setup();
    renderDetail();

    await user.click(await screen.findByRole("button", { name: /Export/ }));
    await user.click(
      await screen.findByRole("menuitem", { name: /Bank Transfer/i }),
    );

    await waitFor(() => expect(saved).toHaveLength(1));
    expect(toast.success).not.toHaveBeenCalledWith(
      "Bank transfer file downloaded",
    );
    expect(toast.warning).toHaveBeenCalledWith(
      "Bank transfer file downloaded. 2 people have no account number and cannot be paid from it: Abebe Kebede (E001), Hana Tesfaye (E003).",
      expect.anything(),
    );
  });

  it("writes the same journal file as the Accounting page", async () => {
    server.use(
      me("finance_admin", ["payroll.viewAll"]),
      http.get("*/api/v1/accounting/journal/RUN1", () =>
        HttpResponse.json({
          period: "Meskerem 2019",
          date: "2026-10-10",
          reference: "PAYROLL-RUN1",
          entries: [
            {
              account_code: "5100",
              account_name: "Salary Expense",
              debit_cents: 1500000,
              credit_cents: 0,
            },
          ],
          total_debits_cents: 1500000,
          total_credits_cents: 1500000,
          is_balanced: true,
        }),
      ),
    );
    const user = userEvent.setup();
    renderDetail();

    await user.click(await screen.findByRole("button", { name: /Export/ }));
    await user.click(await screen.findByRole("menuitem", { name: /Journal/i }));

    await waitFor(() => expect(saved).toHaveLength(1));
    expect((await saved[0].text()).split("\n")).toEqual([
      "Reference,Period,Date,Account Code,Account Name,Debit (ETB),Credit (ETB)",
      "PAYROLL-RUN1,Meskerem 2019,2026-10-10,5100,Salary Expense,15000.00,",
      ",TOTALS,,,,15000.00,15000.00",
    ]);
  });
});

// Approving releases every payslip in the run and cannot be undone from this
// screen, yet one click did it (found in the browser, 2026-10-08). Void already
// asked; approve and reprocess now ask through the same ConfirmDialog.
describe("<PayrollRunDetail> confirmation before approving", () => {
  it("sends nothing until the approval is confirmed, then approves", async () => {
    const approvals: string[] = [];
    server.use(
      me("finance_admin", ["payroll.viewAll", "payroll.approve"]),
      http.put("*/api/v1/payroll/runs/RUN1/approve", () => {
        approvals.push("approve");
        return HttpResponse.json({ ...RUN, status: "approved" });
      }),
    );
    renderDetail();

    await userEvent.click(
      await screen.findByRole("button", { name: /Approve Payroll/ }),
    );

    // The click opened a question, not a request.
    const dialog = await screen.findByRole("dialog");
    expect(approvals).toEqual([]);

    await userEvent.click(
      within(dialog).getByRole("button", { name: /Approve|Confirm/ }),
    );

    await waitFor(() => expect(approvals).toEqual(["approve"]));
  });

  it("says in the open that approving cannot be undone from here", async () => {
    server.use(me("finance_admin", ["payroll.viewAll", "payroll.approve"]));
    renderDetail();

    await userEvent.click(
      await screen.findByRole("button", { name: /Approve Payroll/ }),
    );

    const dialog = await screen.findByRole("dialog");
    expect(
      within(dialog).getByText(/This cannot be undone from here/),
    ).toBeVisible();
    expect(within(dialog).queryByText("How it works")).not.toBeInTheDocument();
  });
});

describe("<PayrollRunDetail> pension exemptions", () => {
  const exemptions = {
    count: 3,
    by_reason: { non_national: 2, ethiopian_origin_unconfirmed: 1 },
    employees: [
      {
        employee_public_id: "E1",
        employee_name: "Liam Otieno",
        reason: "non_national",
      },
      {
        employee_public_id: "E2",
        employee_name: "Amina Yusuf",
        reason: "non_national",
      },
      {
        employee_public_id: "E3",
        employee_name: "Sara Haile",
        reason: "ethiopian_origin_unconfirmed",
      },
    ],
  };

  function register() {
    return http.get("*/api/v1/payroll/runs/RUN1/register", () =>
      HttpResponse.json({
        period: "Meskerem 2019",
        status: "completed",
        rows: [],
        totals: {},
        pension_exemptions: exemptions,
      }),
    );
  }

  it("lists every exempt employee with the reason, linked to the profile", async () => {
    server.use(me("finance_admin", ["payroll.viewAll"]), register());
    renderDetail();

    expect(
      await screen.findByText(
        "3 employee(s) exempt from pension: 2 non-national, 1 Ethiopian origin (unconfirmed).",
      ),
    ).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Sara Haile" })).toHaveAttribute(
      "href",
      "/employees/E3",
    );
  });

  it("asks the approver to confirm the count, and sends it", async () => {
    const bodies: unknown[] = [];
    server.use(
      me("finance_admin", ["payroll.viewAll", "payroll.approve"]),
      register(),
      http.put("*/api/v1/payroll/runs/RUN1/approve", async ({ request }) => {
        bodies.push(await request.json());
        return HttpResponse.json({ ...RUN, status: "approved" });
      }),
    );
    const user = userEvent.setup();
    renderDetail();

    await screen.findByText(/exempt from pension/);
    await user.click(screen.getByRole("button", { name: /Approve Payroll/ }));
    const dialog = await screen.findByRole("dialog");
    expect(
      within(dialog).getByText(/exempts 3 employee\(s\) from pension/),
    ).toBeInTheDocument();
    await user.click(
      within(dialog).getByRole("button", {
        name: "Approve with 3 pension exemption(s)",
      }),
    );

    await waitFor(() => expect(bodies).toHaveLength(1));
    expect(bodies[0]).toEqual({ acknowledged_pension_exemptions: 3 });
  });
});

// A completed run and an approved one looked alike, so a run nobody had
// approved read as finished (FRONTEND_REDESIGN_PLAN.md, Phase 3).
describe("<PayrollRunDetail> progress", () => {
  function stepNamed(steps: HTMLElement, name: RegExp) {
    return within(steps)
      .getAllByRole("listitem")
      .find((li) => name.test(li.querySelector("p")?.textContent ?? ""))!;
  }

  it("marks review as the current step while the run awaits approval", async () => {
    server.use(me("finance_admin", ["payroll.viewAll", "payroll.approve"]));
    renderDetail();

    const steps = await screen.findByRole("list", {
      name: "Payroll run progress",
    });
    expect(stepNamed(steps, /^Calculate/)).toHaveTextContent("Done");
    expect(stepNamed(steps, /^Review/)).toHaveAttribute("aria-current", "step");
    expect(stepNamed(steps, /^Approve/)).toHaveTextContent("Not started");
    expect(screen.getByText("Awaiting approval")).toBeInTheDocument();
  });

  it("tells someone who cannot approve that the run is waiting", async () => {
    server.use(me("hr_admin", ["payroll.viewAll"]));
    renderDetail();

    expect(
      await screen.findByText("Waiting for someone who can approve payroll."),
    ).toBeInTheDocument();
  });

  it("leaves only the payment to confirm once the run is approved", async () => {
    server.use(me("finance_admin", ["payroll.viewAll"]));
    server.use(
      http.get("*/api/v1/payroll/runs/RUN1", () =>
        HttpResponse.json({
          ...RUN,
          status: "approved",
          approved_at: "2026-10-11T06:00:00Z",
        }),
      ),
    );
    renderDetail();

    const steps = await screen.findByRole("list", {
      name: "Payroll run progress",
    });
    const items = within(steps).getAllByRole("listitem");
    for (const li of items.slice(0, -1)) {
      expect(li).toHaveTextContent("Done");
      expect(li).not.toHaveAttribute("aria-current");
    }
    expect(items[items.length - 1]).toHaveTextContent(
      "Confirm the payment once the bank has sent it.",
    );
    expect(screen.queryByText("Awaiting approval")).toBeNull();
  });

  it("shows every step done once the run is paid", async () => {
    server.use(me("finance_admin", ["payroll.viewAll"]));
    server.use(
      http.get("*/api/v1/payroll/runs/RUN1", () =>
        HttpResponse.json({
          ...RUN,
          status: "paid",
          approved_at: "2026-10-11T06:00:00Z",
          paid_on: "2026-10-12",
        }),
      ),
    );
    renderDetail();

    const steps = await screen.findByRole("list", {
      name: "Payroll run progress",
    });
    for (const li of within(steps).getAllByRole("listitem")) {
      expect(li).toHaveTextContent("Done");
      expect(li).not.toHaveAttribute("aria-current");
    }
  });

  it("marks the calculation failed on a failed run", async () => {
    server.use(me("finance_admin", ["payroll.viewAll"]));
    server.use(
      http.get("*/api/v1/payroll/runs/RUN1", () =>
        HttpResponse.json({ ...RUN, status: "failed", processed_at: null }),
      ),
    );
    renderDetail();

    const steps = await screen.findByRole("list", {
      name: "Payroll run progress",
    });
    expect(stepNamed(steps, /^Calculate/)).toHaveTextContent(
      "The calculation failed",
    );
  });

  it("leaves a voided run to its notice", async () => {
    server.use(me("finance_admin", ["payroll.viewAll"]));
    server.use(
      http.get("*/api/v1/payroll/runs/RUN1", () =>
        HttpResponse.json({
          ...RUN,
          status: "voided",
          void_reason: "Wrong rates",
        }),
      ),
    );
    renderDetail();

    await screen.findByText("Wrong rates");
    expect(
      screen.queryByRole("list", { name: "Payroll run progress" }),
    ).toBeNull();
  });
});

describe("<PayrollRunDetail> confirming payment", () => {
  // Upgrade 3 of the payroll plan: an approved run's last state is paid,
  // recorded with the day the money left and the bank's reference.
  it("records the payment of an approved run, with its date and reference", async () => {
    let sent: unknown = null;
    server.use(
      me("finance_admin", ["payroll.viewAll", "payroll.markPaid"]),
      http.get("*/api/v1/payroll/runs/RUN1", () =>
        HttpResponse.json({ ...RUN, status: "approved" }),
      ),
      http.put("*/api/v1/payroll/runs/RUN1/paid", async ({ request }) => {
        sent = await request.json();
        return HttpResponse.json({ ...RUN, status: "paid" });
      }),
    );
    const user = userEvent.setup();
    renderDetail();

    await user.click(
      await screen.findByRole("button", { name: /Confirm payment/ }),
    );
    const dialog = await screen.findByRole("dialog");
    // The reader's calendar is Ethiopian by default, so the date is entered
    // as one: 9 October 2026 is Meskerem 29, 2019.
    const year = within(dialog).getByRole("spinbutton", {
      name: "Date paid, Ethiopian year",
    });
    await user.clear(year);
    await user.type(year, "2019");
    await user.click(
      within(dialog).getByRole("combobox", {
        name: "Date paid, Ethiopian month",
      }),
    );
    await user.click(screen.getByRole("option", { name: "Meskerem" }));
    await user.click(
      within(dialog).getByRole("combobox", {
        name: "Date paid, Ethiopian day",
      }),
    );
    await user.click(screen.getByRole("option", { name: "29" }));
    await user.type(
      within(dialog).getByLabelText("Bank reference"),
      "CBE-BATCH-0042",
    );
    await user.click(
      within(dialog).getByRole("button", { name: /Confirm payment/ }),
    );

    await waitFor(() =>
      expect(sent).toEqual({
        paid_on: "2026-10-09",
        payment_reference: "CBE-BATCH-0042",
        payment_note: null,
      }),
    );
  });

  it("defaults the date paid to today where the organisation is, not where the browser is", async () => {
    // 22:00 UTC on 9 October is already 10 October in Addis Ababa. A browser in
    // UTC used to offer the 9th, a day before the organisation's own today.
    const zone = process.env.TZ;
    process.env.TZ = "UTC";
    vi.useFakeTimers({ toFake: ["Date"] });
    vi.setSystemTime(new Date("2026-10-09T22:00:00Z"));
    let sent: { paid_on?: string } | null = null;
    server.use(
      me("finance_admin", ["payroll.viewAll", "payroll.markPaid"]),
      http.get("*/api/v1/payroll/runs/RUN1", () =>
        HttpResponse.json({ ...RUN, status: "approved" }),
      ),
      http.put("*/api/v1/payroll/runs/RUN1/paid", async ({ request }) => {
        sent = (await request.json()) as { paid_on?: string };
        return HttpResponse.json({ ...RUN, status: "paid" });
      }),
    );
    try {
      const user = userEvent.setup();
      renderDetail();

      await user.click(
        await screen.findByRole("button", { name: /Confirm payment/ }),
      );
      const dialog = await screen.findByRole("dialog");
      await user.click(
        within(dialog).getByRole("button", { name: /Confirm payment/ }),
      );

      await waitFor(() => expect(sent?.paid_on).toBe("2026-10-10"));
    } finally {
      vi.useRealTimers();
      if (zone === undefined) delete process.env.TZ;
      else process.env.TZ = zone;
    }
  });

  it("does not offer it without payroll.markPaid", async () => {
    server.use(
      me("tenant_admin", ["payroll.viewAll", "payroll.void"]),
      http.get("*/api/v1/payroll/runs/RUN1", () =>
        HttpResponse.json({ ...RUN, status: "approved" }),
      ),
    );
    renderDetail();

    expect(
      await screen.findByRole("button", { name: /Void Payroll/ }),
    ).toBeInTheDocument();
    expect(
      screen.queryByRole("button", { name: /Confirm payment/ }),
    ).not.toBeInTheDocument();
  });

  it("offers no void on a paid run, and shows the bank reference", async () => {
    server.use(
      me("tenant_admin", [
        "payroll.viewAll",
        "payroll.void",
        "payroll.markPaid",
      ]),
      http.get("*/api/v1/payroll/runs/RUN1", () =>
        HttpResponse.json({
          ...RUN,
          status: "paid",
          paid_on: "2026-10-09",
          payment_reference: "CBE-BATCH-0042",
        }),
      ),
    );
    renderDetail();

    expect(await screen.findByText("CBE-BATCH-0042")).toBeInTheDocument();
    expect(
      screen.queryByRole("button", { name: /Void Payroll/ }),
    ).not.toBeInTheDocument();
    expect(
      screen.queryByRole("button", { name: /Confirm payment/ }),
    ).not.toBeInTheDocument();
  });
});

describe("<PayrollRunDetail> Pagume gap", () => {
  const GAP = {
    count: 5,
    ethiopian_year: 2018,
    start: "2026-09-06",
    end: "2026-09-10",
    dates: [
      "2026-09-06",
      "2026-09-07",
      "2026-09-08",
      "2026-09-09",
      "2026-09-10",
    ],
  };

  function serve(status: string) {
    server.use(
      me("finance_admin", ["payroll.viewAll"]),
      http.get("*/api/v1/payroll/runs/RUN1", () =>
        HttpResponse.json({ ...RUN, status }),
      ),
      http.get("*/api/v1/payroll/runs/RUN1/register", () =>
        HttpResponse.json({
          period: "Nehase 2018",
          status,
          rows: [],
          totals: {},
          pagume_gap: GAP,
        }),
      ),
    );
  }

  it("warns while the run awaits approval", async () => {
    serve("completed");
    renderDetail();

    expect(
      await screen.findByRole("region", {
        name: "Pagume not covered by any run",
      }),
    ).toBeInTheDocument();
  });

  it.each(["approved", "paid", "voided"])(
    "does not warn on a %s run",
    async (status) => {
      serve(status);
      renderDetail();

      await screen.findAllByText(/Meskerem 2019/);
      await waitFor(() =>
        expect(
          screen.queryByRole("region", {
            name: "Pagume not covered by any run",
          }),
        ).not.toBeInTheDocument(),
      );
    },
  );
});
