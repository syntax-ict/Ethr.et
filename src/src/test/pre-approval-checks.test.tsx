import { describe, it, expect } from "vitest";
import { fireEvent, render, screen } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import type { ReactNode } from "react";
import { CalendarProvider } from "@/lib/calendar/calendar-context";
import {
  DeductionsNotTakenBanner,
  MissingTinBanner,
  NoAttendanceBanner,
  PagumeGapBanner,
  PayChangesBanner,
  SharedBankAccountsBanner,
} from "@/features/payroll/components/pre-approval-checks";

function wrapper({ children }: { children: ReactNode }) {
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
}

const ABEBE = {
  employee_public_id: "01HZEMP0000000000000000001",
  employee_name: "Abebe Kebede",
};
const SARA = { employee_public_id: null, employee_name: "Sara Tesfaye" };

function ethiopian({ children }: { children: ReactNode }) {
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  return (
    <QueryClientProvider client={client}>
      <CalendarProvider>{children}</CalendarProvider>
    </QueryClientProvider>
  );
}

describe("checks before approval", () => {
  it("says whose net pay moved, by how much, and what moved most", () => {
    render(
      <PayChangesBanner
        changes={{
          count: 1,
          previous_period: "September 2026",
          first_payslip: 0,
          percent: 20,
          min_cents: 50_000,
          employees: [
            {
              ...ABEBE,
              previous_net_cents: 900_000,
              net_cents: 1_250_000,
              change_cents: 350_000,
              change_percent: 38.9,
              reasons: [
                { part: "basic_cents", change_cents: 500_000 },
                { part: "income_tax_cents", change_cents: 150_000 },
              ],
            },
          ],
        }}
      />,
    );

    expect(
      screen.getByText(/at least 20% and .*500.* away from September 2026/),
    ).toBeInTheDocument();
    const item = screen.getByRole("listitem");
    expect(item).toHaveTextContent(
      "9,000.00 ETB to 12,500.00 ETB (+3,500.00 ETB, +38.9%)",
    );
    expect(item).toHaveTextContent(
      "Moved most: Basic +5,000.00 ETB, Income tax +1,500.00 ETB",
    );
    expect(screen.getByRole("link", { name: "Abebe Kebede" })).toHaveAttribute(
      "href",
      "/employees/01HZEMP0000000000000000001",
    );
  });

  it("names the people who share an account and the banks, never a number", () => {
    render(
      <SharedBankAccountsBanner
        shared={{
          count: 1,
          pending_hashes: 0,
          groups: [{ banks: ["CBE"], employees: [ABEBE, SARA] }],
        }}
      />,
    );

    expect(
      screen.getByText(
        "1 bank account(s) receive the pay of more than one employee.",
      ),
    ).toBeInTheDocument();
    expect(screen.getByRole("listitem")).toHaveTextContent(
      "Abebe Kebede, Sara Tesfaye (CBE)",
    );
  });

  it("says the accounts are not shown in a support session", () => {
    render(
      <SharedBankAccountsBanner
        shared={{
          count: 0,
          pending_hashes: 0,
          support_session: true,
          groups: [],
        }}
      />,
    );

    expect(
      screen.getByText(/not shown in a support session/),
    ).toBeInTheDocument();
  });

  it("says when some accounts cannot be compared yet", () => {
    render(
      <SharedBankAccountsBanner
        shared={{ count: 0, pending_hashes: 3, groups: [] }}
      />,
    );

    expect(
      screen.getByText(/3 employee\(s\) are still being prepared/),
    ).toBeInTheDocument();
  });

  it("lists people paid with no TIN and people paid with no attendance", () => {
    render(
      <>
        <MissingTinBanner missing={{ count: 1, employees: [SARA] }} />
        <NoAttendanceBanner
          none={{ count: 1, employees: [{ ...ABEBE, days: 21 }] }}
        />
      </>,
    );

    expect(screen.getByText(/have no TIN on record/)).toBeInTheDocument();
    expect(screen.getByText("Sara Tesfaye")).toBeInTheDocument();
    expect(
      screen.getByText(/no attendance at all in the period/),
    ).toBeInTheDocument();
    expect(screen.getAllByRole("listitem")[1]).toHaveTextContent(
      "Abebe Kebede: 21 expected workday(s)",
    );
  });

  it("shows ten names of a long list and the rest on request", () => {
    const employees = Array.from({ length: 150 }, (_, i) => ({
      employee_public_id: null,
      employee_name: `Person ${i + 1}`,
    }));
    render(<MissingTinBanner missing={{ count: 150, employees }} />);

    expect(screen.getAllByRole("listitem")).toHaveLength(10);
    fireEvent.click(screen.getByRole("button", { name: "Show all 150" }));
    expect(screen.getAllByRole("listitem")).toHaveLength(150);
    expect(screen.getByRole("button", { name: "Show fewer" })).toHaveAttribute(
      "aria-expanded",
      "true",
    );
  });

  it("says who was not taken in full, how much, and that it stays on the balance", () => {
    render(
      <DeductionsNotTakenBanner
        notTaken={{
          count: 1,
          total_cents: 36_000,
          employees: [
            {
              ...ABEBE,
              loan_cents: 36_000,
              cost_sharing_cents: 0,
              not_taken_cents: 36_000,
            },
          ],
        }}
      />,
    );

    expect(
      screen.getByText(
        /1 employee\(s\) have a loan instalment or cost sharing/,
      ),
    ).toHaveTextContent("360.00 ETB in all");
    expect(
      screen.getByText(/The rest stays on the balance/),
    ).toBeInTheDocument();
    expect(screen.getByRole("listitem")).toHaveTextContent(
      "360.00 ETB not taken (loan 360.00 ETB, cost sharing 0.00 ETB)",
    );
    expect(screen.getByRole("link", { name: "Abebe Kebede" })).toHaveAttribute(
      "href",
      "/employees/01HZEMP0000000000000000001",
    );
  });

  it("names the days no run covers, in the Gregorian calendar", () => {
    localStorage.setItem("ethr.calendar", "gregorian");
    render(
      <PagumeGapBanner
        gap={{
          count: 2,
          ethiopian_year: 2018,
          start: "2026-09-09",
          end: "2026-09-10",
          dates: ["2026-09-09", "2026-09-10"],
        }}
      />,
      { wrapper },
    );
    localStorage.removeItem("ethr.calendar");

    expect(
      screen.getByRole("region", { name: "Pagume not covered by any run" }),
    ).toBeInTheDocument();
    const text = screen.getByText(/^No run covers /).textContent ?? "";
    expect(text).toMatch(
      /^No run covers .+ to .+\. These days are unpaid unless this run or the next one includes them\.$/,
    );
    expect(text).not.toContain("(");
  });

  it("prints the Ethiopian month name once per date and never doubles Pagume", () => {
    render(
      <PagumeGapBanner
        gap={{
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
        }}
      />,
      { wrapper: ethiopian },
    );

    const text = screen.getByText(/^No run covers /).textContent ?? "";
    expect(text).toBe(
      "No run covers Pagume 1, 2018 to Pagume 5, 2018. These days are unpaid unless this run or the next one includes them.",
    );
    expect(text).not.toContain("Pagume Pagume");
  });

  it("lists a single day by its date", () => {
    render(
      <PagumeGapBanner
        gap={{
          count: 1,
          ethiopian_year: 2018,
          start: "2026-09-10",
          end: "2026-09-10",
          dates: ["2026-09-10"],
        }}
      />,
      { wrapper: ethiopian },
    );

    const text = screen.getByText(/^No run covers /).textContent ?? "";
    expect(text).toBe(
      "No run covers these days: Pagume 5, 2018. They are unpaid unless this run or the next one includes them.",
    );
  });

  it("lists the days one by one when the gap has a hole", () => {
    render(
      <PagumeGapBanner
        gap={{
          count: 3,
          ethiopian_year: 2018,
          start: "2026-09-06",
          end: "2026-09-10",
          dates: ["2026-09-06", "2026-09-07", "2026-09-10"],
        }}
      />,
      { wrapper: ethiopian },
    );

    const text = screen.getByText(/^No run covers /).textContent ?? "";
    expect(text).toBe(
      "No run covers these days: Pagume 1, 2018, Pagume 2, 2018, Pagume 5, 2018. They are unpaid unless this run or the next one includes them.",
    );
  });

  it("shows nothing when every list is empty", () => {
    const { container } = render(
      <>
        <PayChangesBanner
          changes={{
            count: 0,
            previous_period: null,
            first_payslip: 0,
            percent: 20,
            min_cents: 50_000,
            employees: [],
          }}
        />
        <SharedBankAccountsBanner
          shared={{ count: 0, pending_hashes: 0, groups: [] }}
        />
        <MissingTinBanner missing={{ count: 0, employees: [] }} />
        <NoAttendanceBanner none={{ count: 0, employees: [] }} />
        <DeductionsNotTakenBanner
          notTaken={{ count: 0, total_cents: 0, employees: [] }}
        />
        <PagumeGapBanner
          gap={{
            count: 0,
            ethiopian_year: null,
            start: null,
            end: null,
            dates: [],
          }}
        />
      </>,
    );

    expect(container).toBeEmptyDOMElement();
  });
});
