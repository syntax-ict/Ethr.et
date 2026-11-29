import { describe, it, expect, vi } from "vitest";
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { SimpleTable } from "@/components/shared/simple-table";

describe("SimpleTable", () => {
  it("renders headers as column scopes and one row per entry", () => {
    render(
      <SimpleTable
        headers={["Name", "Code"]}
        rows={[
          { key: "a", cells: ["Engineering", "ENG"] },
          { key: "b", cells: ["Finance", "FIN"] },
        ]}
      />,
    );

    const headers = screen.getAllByRole("columnheader");
    expect(headers.map((h) => h.textContent)).toEqual(["Name", "Code"]);
    expect(headers[0]).toHaveAttribute("scope", "col");
    expect(screen.getByText("Engineering")).toBeInTheDocument();
    expect(screen.getByText("Finance")).toBeInTheDocument();
  });

  it("applies per-column alignment to header and cells", () => {
    render(
      <SimpleTable
        headers={["Name", "Days"]}
        align={["left", "right"]}
        rows={[{ key: "a", cells: ["Annual", "20"] }]}
      />,
    );
    const [nameHeader, daysHeader] = screen.getAllByRole("columnheader");
    expect(nameHeader.className).toContain("text-left");
    expect(daysHeader.className).toContain("text-right");
    expect(screen.getByText("20").className).toContain("text-right");
  });

  it("applies per-column extra classes to header and cells", () => {
    render(
      <SimpleTable
        headers={["Name", "Created"]}
        colClassName={["", "hidden md:table-cell"]}
        rows={[{ key: "a", cells: ["Key", "2026-01-01"] }]}
      />,
    );
    const [, createdHeader] = screen.getAllByRole("columnheader");
    expect(createdHeader.className).toContain("hidden md:table-cell");
    expect(screen.getByText("2026-01-01").className).toContain(
      "hidden md:table-cell",
    );
  });

  it("applies a per-row className for flagged/error rows", () => {
    render(
      <SimpleTable
        headers={["Name"]}
        rows={[
          { key: "a", cells: ["Bad row"], className: "bg-destructive-soft" },
          { key: "b", cells: ["Good row"] },
        ]}
      />,
    );
    const badRow = screen.getByText("Bad row").closest("tr");
    const goodRow = screen.getByText("Good row").closest("tr");
    expect(badRow?.className).toContain("bg-destructive-soft");
    expect(goodRow?.className).not.toContain("bg-destructive-soft");
  });

  it("makes a row clickable and keyboard-activatable when onClick is given", async () => {
    const onClick = vi.fn();
    const user = userEvent.setup();
    render(
      <SimpleTable
        headers={["Name"]}
        rows={[{ key: "a", cells: ["Acme Corp"], onClick }]}
      />,
    );

    // The row is not a button (W-16): its first cell holds the real button.
    const button = screen.getByRole("button", { name: /acme corp/i });
    expect(button.tagName).toBe("BUTTON");
    expect(button.closest("tr")).not.toHaveAttribute("role");

    await user.click(button);
    expect(onClick).toHaveBeenCalledTimes(1);

    button.focus();
    await user.keyboard("{Enter}");
    expect(onClick).toHaveBeenCalledTimes(2);
  });

  it("follows a mouse click on the rest of the row, but not one on the row's own buttons", async () => {
    const onClick = vi.fn();
    const onEdit = vi.fn();
    const user = userEvent.setup();
    render(
      <SimpleTable
        headers={["Name", "Code"]}
        rows={[{ key: "a", cells: ["Acme", "ACM"], onClick, onEdit }]}
      />,
    );

    await user.click(screen.getByText("ACM"));
    expect(onClick).toHaveBeenCalledTimes(1);

    await user.click(screen.getByRole("button", { name: "Edit" }));
    expect(onEdit).toHaveBeenCalledTimes(1);
    expect(onClick).toHaveBeenCalledTimes(1);

    // Enter on the row's own Edit button does not open the row either.
    screen.getByRole("button", { name: "Edit" }).focus();
    await user.keyboard("{Enter}");
    expect(onEdit).toHaveBeenCalledTimes(2);
    expect(onClick).toHaveBeenCalledTimes(1);
  });

  it("makes the first cell a real link when the row has an href", () => {
    render(
      <SimpleTable
        headers={["Name"]}
        rows={[{ key: "a", cells: ["Acme Corp"], href: "/admin/tenants/t1" }]}
      />,
    );
    const link = screen.getByRole("link", { name: "Acme Corp" });
    expect(link).toHaveAttribute("href", "/admin/tenants/t1");
    expect(screen.queryByRole("button")).toBeNull();
  });

  it("renders the empty state in place of the rows when there are none", () => {
    render(
      <SimpleTable
        headers={["Name", "Code"]}
        rows={[]}
        empty={{ title: "No departments yet" }}
      />,
    );
    expect(
      screen.getByRole("heading", { name: "No departments yet" }),
    ).toBeInTheDocument();
  });

  it("does not render the empty state when there are rows", () => {
    render(
      <SimpleTable
        headers={["Name"]}
        rows={[{ key: "a", cells: ["Finance"] }]}
        empty={{ title: "No departments yet" }}
      />,
    );
    expect(screen.queryByText("No departments yet")).toBeNull();
  });

  it("right-aligns numeric columns with tabular figures", () => {
    render(
      <SimpleTable
        headers={["Name", "Days"]}
        numeric={[false, true]}
        rows={[{ key: "a", cells: ["Annual", "20"] }]}
      />,
    );
    const [nameHeader, daysHeader] = screen.getAllByRole("columnheader");
    expect(nameHeader.className).not.toContain("tabular-nums");
    expect(daysHeader.className).toContain("text-right");
    expect(daysHeader.className).toContain("tabular-nums");
    expect(screen.getByText("20").className).toContain("tabular-nums");
    expect(screen.getByText("20").className).toContain("text-right");
  });

  it("states the sort on the sorted header with aria-sort", () => {
    render(
      <SimpleTable
        headers={["Name", "Days"]}
        sorted={[undefined, "descending"]}
        rows={[{ key: "a", cells: ["Annual", "20"] }]}
      />,
    );
    const [nameHeader, daysHeader] = screen.getAllByRole("columnheader");
    expect(nameHeader).not.toHaveAttribute("aria-sort");
    expect(daysHeader).toHaveAttribute("aria-sort", "descending");
  });

  it("sticks the header and bounds the height when maxHeight is given", () => {
    render(
      <SimpleTable
        headers={["Name"]}
        rows={[{ key: "a", cells: ["X"] }]}
        maxHeight="200px"
      />,
    );
    const wrapper = screen.getByText("X").closest("table")?.parentElement;
    expect(wrapper).toHaveStyle({ maxHeight: "200px", overflowY: "auto" });
    const thead = screen.getByText("Name").closest("thead");
    expect(thead?.className).toContain("sticky");
  });

  it("renders a footer row when footerCells is given", () => {
    render(
      <SimpleTable
        headers={["Account", "Debit", "Credit"]}
        rows={[{ key: "a", cells: ["Cash", "100.00", "—"] }]}
        footerCells={["Totals", "100.00", "0.00"]}
      />,
    );
    const foot = screen.getByText("Totals").closest("tfoot");
    expect(foot).not.toBeNull();
    expect(foot).toHaveTextContent("Totals");
    expect(foot).toHaveTextContent("100.00");
  });

  it("omits the actions column when no row has actions", () => {
    render(
      <SimpleTable headers={["Name"]} rows={[{ key: "a", cells: ["X"] }]} />,
    );
    // Only the single data column header — no trailing Actions header.
    expect(screen.getAllByRole("columnheader")).toHaveLength(1);
    expect(screen.queryByText("Actions")).not.toBeInTheDocument();
  });

  it("renders accessible edit/delete actions that fire their handlers", async () => {
    const onEdit = vi.fn();
    const onDelete = vi.fn();
    const user = userEvent.setup();

    render(
      <SimpleTable
        headers={["Name"]}
        rows={[{ key: "a", cells: ["X"], onEdit, onDelete }]}
      />,
    );

    // The icon-only buttons carry an accessible name (the hand-rolled tables
    // this replaces did not).
    await user.click(screen.getByRole("button", { name: /edit/i }));
    await user.click(screen.getByRole("button", { name: /delete/i }));
    expect(onEdit).toHaveBeenCalledOnce();
    expect(onDelete).toHaveBeenCalledOnce();
  });
});

/**
 * On a phone a wide table scrolled sideways (FRONTEND_REDESIGN_PLAN.md,
 * problem 4). With `mobileCards`, each row is a card whose lines are labelled
 * by the column headers.
 */
describe("SimpleTable on a phone", () => {
  function asPhone(matches: boolean) {
    vi.stubGlobal(
      "matchMedia",
      vi.fn((query: string) => ({
        matches,
        media: query,
        addEventListener: vi.fn(),
        removeEventListener: vi.fn(),
      })),
    );
  }

  const props = {
    caption: "Holidays",
    headers: ["Name", "Date", "Recurring"],
    rows: [
      {
        key: "h1",
        cells: ["Meskel", "27 Sep", "Yes"],
        onEdit: vi.fn(),
        onDelete: vi.fn(),
      },
    ],
  };

  it("draws a card per row, each line labelled by its header", () => {
    asPhone(true);
    render(<SimpleTable {...props} mobileCards />);

    expect(screen.queryByRole("table")).not.toBeInTheDocument();
    const list = screen.getByRole("list", { name: "Holidays" });
    expect(list).toHaveTextContent("Meskel");
    expect(screen.getByText("Date")).toBeInTheDocument();
    expect(screen.getByText("27 Sep")).toBeInTheDocument();
    // The row's actions come with it.
    expect(screen.getByRole("button", { name: "Edit" })).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Delete" })).toBeInTheDocument();
    vi.unstubAllGlobals();
  });

  it("stays a table on a wider screen", () => {
    asPhone(false);
    render(<SimpleTable {...props} mobileCards />);
    expect(screen.getByRole("table")).toBeInTheDocument();
    vi.unstubAllGlobals();
  });

  it("stays a table on a phone when cards were not asked for", () => {
    asPhone(true);
    render(<SimpleTable {...props} />);
    expect(screen.getByRole("table")).toBeInTheDocument();
    vi.unstubAllGlobals();
  });
});
