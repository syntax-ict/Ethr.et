import { describe, it, expect } from "vitest";
import { render, screen } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { http, HttpResponse } from "msw";
import { server } from "./msw/server";
import { CalendarProvider } from "@/lib/calendar/calendar-context";
import { CalendarWidget } from "@/features/dashboard/components/calendar-widget";
import { todayEthiopian, toGregorian } from "@/lib/calendar/ethiopian";

/**
 * The month arrows are the smallest controls on the dashboard. jsdom lays
 * nothing out, so the phone size is pinned by the classes that make it: 44 px
 * (the `touch` token, WCAG 2.5.8) below `sm`, the tighter header size above.
 */
function renderWidget(upcomingHolidays: unknown[] = []) {
  server.use(
    http.get("*/api/v1/dashboard/employee", () =>
      HttpResponse.json({
        attendance_today: { status: "not_checked_in" },
        leave_balances: [],
        latest_payslip: null,
        upcoming_holidays: upcomingHolidays,
        pending_approvals: 0,
      }),
    ),
  );
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  return render(
    <QueryClientProvider client={client}>
      <CalendarProvider>
        <CalendarWidget />
      </CalendarProvider>
    </QueryClientProvider>,
  );
}

describe("<CalendarWidget>", () => {
  // Under the Ethiopian month the Gregorian one read "ኦክቶ 2026", abbreviated
  // (dashboard review, 2026-11-03, PR 10). The full name, in the reader's
  // language, for the Gregorian day the Ethiopian month starts on.
  it("names the secondary Gregorian month in full", async () => {
    localStorage.setItem("locale", "am");
    localStorage.setItem("ethr.calendar", "ethiopian");
    try {
      renderWidget();
      const today = todayEthiopian();
      const expected = new Intl.DateTimeFormat("am", {
        month: "long",
        year: "numeric",
      }).format(toGregorian(today.year, today.month, 1));
      expect(await screen.findByText(expected)).toBeInTheDocument();
    } finally {
      localStorage.setItem("locale", "en");
      localStorage.removeItem("ethr.calendar");
    }
  });

  // A day with no handler was a focus stop that did nothing, 28 to 31 of them
  // per month (W-15). Only the header controls are buttons now.
  for (const calendar of ["gregorian", "ethiopian"]) {
    it(`draws no day as a button and marks today, in the ${calendar} month`, async () => {
      localStorage.setItem("ethr.calendar", calendar);
      try {
        renderWidget();
        await screen.findByRole("button", { name: "Next month" });

        const names = screen
          .getAllByRole("button")
          .map((b) => b.getAttribute("aria-label"));
        expect(names).toEqual(["Previous month", "Next month"]);
        const todayCells = document.querySelectorAll('[aria-current="date"]');
        expect(todayCells).toHaveLength(1);
        expect(todayCells[0].tagName).not.toBe("BUTTON");
      } finally {
        localStorage.removeItem("ethr.calendar");
      }
    });
  }

  it("keeps a holiday's name reachable without a mouse, as hidden text in its day", async () => {
    localStorage.setItem("ethr.calendar", "gregorian");
    try {
      const now = new Date();
      const date = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, "0")}-15`;
      renderWidget([{ date, name: "Test Holiday", name_am: null }]);

      await screen.findAllByText("Test Holiday");
      // A separator keeps it from being read against the day number.
      const inDay = screen.getByText(", Test Holiday");
      expect(inDay).toHaveClass("sr-only");
      expect(inDay?.parentElement).toHaveAttribute("title", "Test Holiday");
    } finally {
      localStorage.removeItem("ethr.calendar");
    }
  });

  it("gives the month arrows a 44 px target on a phone and the header size from sm", async () => {
    renderWidget();

    const previous = await screen.findByRole("button", {
      name: "Previous month",
    });
    const next = screen.getByRole("button", { name: "Next month" });
    for (const arrow of [previous, next]) {
      expect(arrow).toHaveClass("h-touch", "w-touch", "sm:h-7", "sm:w-7");
    }
  });
});
