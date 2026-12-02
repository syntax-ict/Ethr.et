import { describe, it, expect } from "vitest";
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import {
  ChartCard,
  ChartPicture,
  ChartTable,
} from "@/components/dashboard/chart-card";

/**
 * A chart is a picture; a screen reader or a phone reads its figures better
 * as rows. A card whose children take the view offers "Show as table" and
 * draws a real table with a caption and column headers (dashboard review,
 * 2026-11-03, PR 8). A card with plain children offers nothing new.
 */
const ROWS = [
  { day: "Mon", present: 8, absent: 1 },
  { day: "Tue", present: 7, absent: 2 },
];

describe("<ChartCard>", () => {
  it("offers the figures as a table, and the chart again", async () => {
    const user = userEvent.setup();
    render(
      <ChartCard title="Your team this week">
        {(view) =>
          view === "table" ? (
            <ChartTable
              caption="Your team this week"
              columns={[
                { key: "day", label: "Day" },
                { key: "present", label: "Present", numeric: true },
                { key: "absent", label: "Absent", numeric: true },
              ]}
              rows={ROWS}
            />
          ) : (
            <div data-testid="chart" />
          )
        }
      </ChartCard>,
    );

    expect(screen.getByTestId("chart")).toBeInTheDocument();
    const toggle = screen.getByRole("button", { name: "Show as table" });
    expect(toggle).toHaveAttribute("aria-pressed", "false");

    await user.click(toggle);

    const table = screen.getByRole("table", { name: "Your team this week" });
    expect(table).toBeInTheDocument();
    expect(screen.queryByTestId("chart")).toBeNull();
    expect(
      screen.getAllByRole("columnheader").map((th) => th.textContent),
    ).toEqual(["Day", "Present", "Absent"]);
    expect(screen.getByRole("row", { name: /Tue 7 2/ })).toBeInTheDocument();
    expect(
      screen.getByRole("button", { name: "Show as chart" }),
    ).toHaveAttribute("aria-pressed", "true");

    await user.click(screen.getByRole("button", { name: "Show as chart" }));
    expect(screen.getByTestId("chart")).toBeInTheDocument();
  });

  it("names the drawing by the card's title, and nothing else", async () => {
    const user = userEvent.setup();
    render(
      <ChartCard title="Your team this week">
        {(view) =>
          view === "table" ? (
            <ChartTable
              caption="Your team this week"
              columns={[{ key: "day", label: "Day" }]}
              rows={ROWS}
            />
          ) : (
            <ChartPicture>
              <div data-testid="chart" />
            </ChartPicture>
          )
        }
      </ChartCard>,
    );

    const picture = screen.getByRole("img", { name: "Your team this week" });
    expect(picture).toContainElement(screen.getByTestId("chart"));
    // The card's own controls are not part of the picture.
    expect(
      picture.contains(screen.getByRole("button", { name: "Show as table" })),
    ).toBe(false);
    expect(
      picture.contains(screen.getByRole("heading", { name: /team/i })),
    ).toBe(false);

    await user.click(screen.getByRole("button", { name: "Show as table" }));
    expect(screen.queryByRole("img")).toBeNull();
    expect(
      screen.getByRole("table", { name: "Your team this week" }),
    ).toBeInTheDocument();
  });

  it("names the drawing from the heading when the title is not a string", () => {
    render(
      <ChartCard
        title={
          <>
            Team <em>this week</em>
          </>
        }
      >
        {() => (
          <ChartPicture>
            <div data-testid="chart" />
          </ChartPicture>
        )}
      </ChartCard>,
    );

    expect(
      screen.getByRole("img", { name: "Team this week" }),
    ).toBeInTheDocument();
  });

  it("keeps a given titleId on the heading and points the drawing at it", () => {
    render(
      <ChartCard title={<span>Leave</span>} titleId="leave-title">
        {() => (
          <ChartPicture>
            <div />
          </ChartPicture>
        )}
      </ChartCard>,
    );

    expect(screen.getByRole("heading", { name: "Leave" })).toHaveAttribute(
      "id",
      "leave-title",
    );
    expect(screen.getByRole("img")).toHaveAttribute(
      "aria-labelledby",
      "leave-title",
    );
  });

  it("lets a label override the card's name, for a second drawing", () => {
    render(
      <ChartCard title="Payroll">
        {() => (
          <>
            <ChartPicture>
              <div />
            </ChartPicture>
            <ChartPicture label="Overtime">
              <div />
            </ChartPicture>
          </>
        )}
      </ChartCard>,
    );

    expect(screen.getByRole("img", { name: "Payroll" })).toBeInTheDocument();
    expect(screen.getByRole("img", { name: "Overtime" })).toBeInTheDocument();
  });

  it("is no image at all outside a card without a label", () => {
    render(
      <ChartPicture className="h-10">
        <div data-testid="chart" />
      </ChartPicture>,
    );

    expect(screen.queryByRole("img")).toBeNull();
    expect(screen.getByTestId("chart")).toBeInTheDocument();
  });

  it("keeps an error state and its Retry button out of any image", () => {
    render(
      <ChartCard title="Weekly pulse">
        {() => (
          <div role="alert">
            <button type="button">Retry</button>
          </div>
        )}
      </ChartCard>,
    );

    const retry = screen.getByRole("button", { name: "Retry" });
    expect(retry.closest('[role="img"]')).toBeNull();
    expect(screen.queryByRole("img")).toBeNull();
  });

  it("offers no picture when nothing in the card draws one", () => {
    render(
      <ChartCard title="Leave utilisation">
        <button type="button">Open</button>
      </ChartCard>,
    );

    expect(screen.queryByRole("img")).toBeNull();
  });

  it("offers no toggle when the children are not a function", () => {
    render(
      <ChartCard title="Leave utilisation">
        <div data-testid="content" />
      </ChartCard>,
    );

    expect(screen.getByTestId("content")).toBeInTheDocument();
    expect(screen.queryByRole("button")).toBeNull();
  });
});
