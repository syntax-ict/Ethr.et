import { describe, it, expect, vi, beforeEach } from "vitest";
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import type { ColumnDef } from "@tanstack/react-table";
import { DataTable, type DataTableMeta } from "@/components/patterns/DataTable";

interface Row {
  id: string;
  name: string;
}

const columns: ColumnDef<Row, unknown>[] = [
  { accessorKey: "name", header: "Name" },
];

const rows: Row[] = [
  { id: "1", name: "Abebe Kebede" },
  { id: "2", name: "Sara Tesfaye" },
];

const meta: DataTableMeta = {
  current_page: 1,
  last_page: 3,
  per_page: 25,
  total: 60,
  from: 1,
  to: 25,
};

describe("DataTable", () => {
  beforeEach(() => {
    localStorage.clear();
    localStorage.setItem("locale", "en");
  });

  it("renders skeleton rows while loading, not the row data", () => {
    render(
      <DataTable
        tableId="test-loading"
        columns={columns}
        data={[]}
        isLoading
      />,
    );
    expect(screen.queryByText("Abebe Kebede")).not.toBeInTheDocument();
    expect(screen.getByText("Name")).toBeInTheDocument();
  });

  it("shows the default empty state when there is no data", () => {
    render(<DataTable tableId="test-empty" columns={columns} data={[]} />);
    // The same words are also in the hidden status line, so ask for the
    // visible heading rather than for any text.
    expect(
      screen.getByRole("heading", { name: "No results found" }),
    ).toBeInTheDocument();
  });

  it("renders a custom empty state when provided", () => {
    render(
      <DataTable
        tableId="test-empty-custom"
        columns={columns}
        data={[]}
        emptyState={<div>Nothing here</div>}
      />,
    );
    expect(screen.getByText("Nothing here")).toBeInTheDocument();
  });

  it("renders row data", () => {
    render(<DataTable tableId="test-data" columns={columns} data={rows} />);
    expect(screen.getByText("Abebe Kebede")).toBeInTheDocument();
    expect(screen.getByText("Sara Tesfaye")).toBeInTheDocument();
  });

  it("shows an error state with a working retry button", async () => {
    const onRetry = vi.fn();
    render(
      <DataTable
        tableId="test-error"
        columns={columns}
        data={[]}
        isError
        onRetry={onRetry}
      />,
    );
    await userEvent.click(screen.getByText("Try again"));
    expect(onRetry).toHaveBeenCalledTimes(1);
  });

  it("sorts ascending on first header click", async () => {
    const onSortingChange = vi.fn();
    render(
      <DataTable
        tableId="test-sort"
        columns={columns}
        data={rows}
        sorting={[]}
        onSortingChange={onSortingChange}
      />,
    );
    await userEvent.click(screen.getByText("Name"));
    expect(onSortingChange).toHaveBeenCalledWith([{ id: "name", desc: false }]);
  });

  it("cycles asc -> desc -> cleared across re-renders", async () => {
    const onSortingChange = vi.fn();
    const { rerender } = render(
      <DataTable
        tableId="test-sort-cycle"
        columns={columns}
        data={rows}
        sorting={[{ id: "name", desc: false }]}
        onSortingChange={onSortingChange}
      />,
    );
    await userEvent.click(screen.getByText("Name"));
    expect(onSortingChange).toHaveBeenLastCalledWith([
      { id: "name", desc: true },
    ]);

    rerender(
      <DataTable
        tableId="test-sort-cycle"
        columns={columns}
        data={rows}
        sorting={[{ id: "name", desc: true }]}
        onSortingChange={onSortingChange}
      />,
    );
    await userEvent.click(screen.getByText("Name"));
    expect(onSortingChange).toHaveBeenLastCalledWith([]);
  });

  it("renders pagination and calls onPageChange", async () => {
    const onPageChange = vi.fn();
    render(
      <DataTable
        tableId="test-page"
        columns={columns}
        data={rows}
        meta={meta}
        onPageChange={onPageChange}
      />,
    );
    expect(screen.getByText(/Showing/)).toBeInTheDocument();
    expect(screen.getByText("Previous")).toBeDisabled();
    await userEvent.click(screen.getByText("Next"));
    expect(onPageChange).toHaveBeenCalledWith(2);
  });

  it("persists column visibility toggles to localStorage", async () => {
    const twoColumns: ColumnDef<Row, unknown>[] = [
      { accessorKey: "name", header: "Name" },
      { accessorKey: "id", header: "ID" },
    ];
    render(
      <DataTable tableId="test-visibility" columns={twoColumns} data={rows} />,
    );

    await userEvent.click(screen.getByRole("button", { name: /columns/i }));
    await userEvent.click(screen.getByRole("menuitemcheckbox", { name: "ID" }));

    expect(
      JSON.parse(
        localStorage.getItem("datatable:test-visibility:visibility") ?? "{}",
      ),
    ).toEqual({ id: false });
  });

  it("expands a row to reveal its sub-row content and collapses it again", async () => {
    render(
      <DataTable
        tableId="test-expand"
        columns={columns}
        data={rows}
        renderSubRow={(row) => <div>Details for {row.name}</div>}
      />,
    );

    expect(
      screen.queryByText("Details for Abebe Kebede"),
    ).not.toBeInTheDocument();

    const [firstToggle] = screen.getAllByRole("button", {
      name: /expand row/i,
    });
    await userEvent.click(firstToggle);

    expect(screen.getByText("Details for Abebe Kebede")).toBeInTheDocument();
    expect(
      screen.queryByText("Details for Sara Tesfaye"),
    ).not.toBeInTheDocument();

    await userEvent.click(
      screen.getAllByRole("button", { name: /expand row/i })[0],
    );
    expect(
      screen.queryByText("Details for Abebe Kebede"),
    ).not.toBeInTheDocument();
  });

  it("keeps one name on the expand toggle and states expanded and controls", async () => {
    render(
      <DataTable
        tableId="test-expand-aria"
        columns={columns}
        data={rows}
        getRowId={(row) => row.id}
        renderSubRow={(row) => <div>Details for {row.name}</div>}
      />,
    );

    const [toggle] = screen.getAllByRole("button", { name: "Expand row" });
    expect(toggle).toHaveAttribute("aria-expanded", "false");
    const controls = toggle.getAttribute("aria-controls");
    expect(controls).toBeTruthy();
    expect(document.getElementById(controls as string)).toBeNull();

    await userEvent.click(toggle);

    expect(toggle).toHaveAttribute("aria-expanded", "true");
    expect(toggle).toHaveAccessibleName("Expand row");
    expect(document.getElementById(controls as string)).toHaveTextContent(
      "Details for Abebe Kebede",
    );
  });

  it("states how a column is sorted with aria-sort, on sortable columns only", () => {
    const sortColumns: ColumnDef<Row, unknown>[] = [
      { accessorKey: "name", header: "Name" },
      { accessorKey: "id", header: "ID" },
      { id: "plain", header: "Plain", enableSorting: false },
    ];
    const { rerender } = render(
      <DataTable
        tableId="test-aria-sort"
        columns={sortColumns}
        data={rows}
        sorting={[{ id: "name", desc: false }]}
        onSortingChange={vi.fn()}
      />,
    );
    const th = (label: string) =>
      screen.getByRole("columnheader", { name: label });

    expect(th("Name")).toHaveAttribute("aria-sort", "ascending");
    expect(th("ID")).toHaveAttribute("aria-sort", "none");
    expect(th("Plain")).not.toHaveAttribute("aria-sort");

    rerender(
      <DataTable
        tableId="test-aria-sort"
        columns={sortColumns}
        data={rows}
        sorting={[{ id: "name", desc: true }]}
        onSortingChange={vi.fn()}
      />,
    );
    expect(th("Name")).toHaveAttribute("aria-sort", "descending");
  });

  it("does not put aria-sort on any column when sorting is off", () => {
    render(<DataTable tableId="test-no-sort" columns={columns} data={rows} />);
    expect(
      screen.getByRole("columnheader", { name: "Name" }),
    ).not.toHaveAttribute("aria-sort");
  });

  it("keeps the sort button's name the header text whichever way it is sorted", () => {
    const { rerender } = render(
      <DataTable
        tableId="test-sort-name"
        columns={columns}
        data={rows}
        sorting={[]}
        onSortingChange={vi.fn()}
      />,
    );
    expect(screen.getByRole("button", { name: "Name" })).toBeInTheDocument();

    rerender(
      <DataTable
        tableId="test-sort-name"
        columns={columns}
        data={rows}
        sorting={[{ id: "name", desc: true }]}
        onSortingChange={vi.fn()}
      />,
    );
    expect(screen.getByRole("button", { name: "Name" })).toBeInTheDocument();
  });

  it("names the loading state as a status", () => {
    render(
      <DataTable
        tableId="test-loading-status"
        columns={columns}
        data={[]}
        isLoading
      />,
    );
    expect(
      screen.getByText("Loading...").closest("[role=status]"),
    ).not.toBeNull();
  });

  it("marks its own error state as an alert", () => {
    render(
      <DataTable
        tableId="test-error-alert"
        columns={columns}
        data={[]}
        isError
      />,
    );
    expect(screen.getByRole("alert")).toHaveTextContent(
      "Something went wrong loading this data.",
    );
  });

  it("keeps a hidden status line that is empty with rows and holds the empty title without", () => {
    const { rerender } = render(
      <DataTable tableId="test-status-line" columns={columns} data={rows} />,
    );
    const line = screen.getByRole("status");
    expect(line).toBeEmptyDOMElement();
    expect(line).toHaveClass("sr-only");

    rerender(
      <DataTable tableId="test-status-line" columns={columns} data={[]} />,
    );
    expect(screen.getByRole("status")).toBe(line);
    expect(line).toHaveTextContent("No results found");
  });

  it("announces the title of a caller's empty state element, and nothing for an unreadable node", () => {
    const Empty = ({ title }: { title: string }) => <div>{title}</div>;
    const { rerender } = render(
      <DataTable
        tableId="test-status-node"
        columns={columns}
        data={[]}
        emptyState={<Empty title="Nobody here" />}
      />,
    );
    expect(screen.getByRole("status")).toHaveTextContent("Nobody here");

    rerender(
      <DataTable
        tableId="test-status-node"
        columns={columns}
        data={[]}
        emptyState={<div>Nothing here</div>}
      />,
    );
    expect(screen.getByRole("status")).toBeEmptyDOMElement();
  });

  it("shows a column's meta label in the Columns menu, not its id", async () => {
    const labelled: ColumnDef<Row, unknown>[] = [
      { accessorKey: "name", header: "Name" },
      {
        id: "who",
        header: () => <span>Who</span>,
        meta: { label: "Person" },
      },
    ];
    render(
      <DataTable tableId="test-meta-label" columns={labelled} data={rows} />,
    );
    await userEvent.click(screen.getByRole("button", { name: /columns/i }));
    expect(
      screen.getByRole("menuitemcheckbox", { name: "Person" }),
    ).toBeInTheDocument();
    expect(
      screen.queryByRole("menuitemcheckbox", { name: "who" }),
    ).not.toBeInTheDocument();
  });

  it("only shows the expand toggle for rows where getRowCanExpand returns true", () => {
    render(
      <DataTable
        tableId="test-expand-conditional"
        columns={columns}
        data={rows}
        renderSubRow={(row) => <div>Details for {row.name}</div>}
        getRowCanExpand={(row) => row.id === "1"}
      />,
    );

    expect(screen.getAllByRole("button", { name: /expand row/i })).toHaveLength(
      1,
    );
  });

  it("exports the currently loaded rows as a downloaded CSV file", async () => {
    const clickSpy = vi.fn();
    // jsdom doesn't implement these, so stub them directly rather than spyOn
    // (which requires the property to already exist on the object).
    URL.createObjectURL = vi.fn().mockReturnValue("blob:mock-url");
    URL.revokeObjectURL = vi.fn();
    const createObjectURL = vi.mocked(URL.createObjectURL);
    const revokeObjectURL = vi.mocked(URL.revokeObjectURL);
    const createElementSpy = vi.spyOn(document, "createElement");

    render(
      <DataTable
        tableId="test-export"
        columns={columns}
        data={rows}
        getExportRow={(row) => ({ ID: row.id, Name: row.name })}
        exportFilename="employees"
      />,
    );

    const link = document.createElement("a");
    link.click = clickSpy;
    createElementSpy.mockReturnValueOnce(link);

    await userEvent.click(screen.getByRole("button", { name: /export csv/i }));

    expect(createObjectURL).toHaveBeenCalledTimes(1);
    const [blob] = createObjectURL.mock.calls[0];
    expect((blob as Blob).type).toBe("text/csv;charset=utf-8;");
    expect(link.download).toBe("employees.csv");
    expect(clickSpy).toHaveBeenCalledTimes(1);
    expect(revokeObjectURL).toHaveBeenCalledWith("blob:mock-url");

    createObjectURL.mockRestore();
    revokeObjectURL.mockRestore();
    createElementSpy.mockRestore();
  });

  it("does not render an export button when getExportRow is not provided", () => {
    render(
      <DataTable tableId="test-no-export" columns={columns} data={rows} />,
    );
    expect(
      screen.queryByRole("button", { name: /export csv/i }),
    ).not.toBeInTheDocument();
  });

  it("renders Amharic text without truncation or encoding issues", () => {
    const amharicRows: Row[] = [
      { id: "1", name: "አበበ ከበደ" },
      { id: "2", name: "ሳራ ተስፋዬ" },
    ];
    render(
      <DataTable tableId="test-amharic" columns={columns} data={amharicRows} />,
    );
    expect(screen.getByText("አበበ ከበደ")).toBeInTheDocument();
    expect(screen.getByText("ሳራ ተስፋዬ")).toBeInTheDocument();
  });

  it("applies sticky positioning classes to pinned columns", () => {
    const pinnedColumns: ColumnDef<Row, unknown>[] = [
      {
        accessorKey: "name",
        header: "Name",
        meta: { pinned: "left" },
      },
      { accessorKey: "id", header: "ID" },
    ];
    render(
      <DataTable tableId="test-pin" columns={pinnedColumns} data={rows} />,
    );

    const nameHeader = screen.getByText("Name").closest("th");
    expect(nameHeader).toHaveClass("sticky", "left-0");

    const idHeader = screen.getByText("ID").closest("th");
    expect(idHeader).not.toHaveClass("sticky");
  });
});
