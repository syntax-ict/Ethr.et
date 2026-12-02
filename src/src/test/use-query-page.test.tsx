import { describe, it, expect, beforeEach, afterEach, vi } from "vitest";
import { act, render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { useQueryPage } from "@/lib/hooks/useQueryPage";
import { useQueryFilters } from "@/lib/hooks/useQueryFilters";

/**
 * A list's page number was `useState(1)`, so a reload, a shared link and Back
 * all returned to page 1 (WEB-INTERFACE-GUIDELINES-2026-11-18, W-12).
 */
function Harness({ param }: { param?: string }) {
  const [page, setPage] = useQueryPage(param);
  return (
    <>
      <output aria-label="page">{page}</output>
      <button onClick={() => setPage(3)}>three</button>
      <button onClick={() => setPage(1)}>one</button>
    </>
  );
}

/** A list the way the pages build one: a filter and a page side by side. */
function List() {
  const filters = useQueryFilters({ q: "" });
  const [page, setPage] = useQueryPage();
  return (
    <>
      <output aria-label="page">{page}</output>
      <button onClick={() => setPage(4)}>four</button>
      <button
        onClick={() => {
          filters.set({ q: "abay" });
          setPage(1);
        }}
      >
        search
      </button>
    </>
  );
}

function at(url: string) {
  window.history.replaceState(null, "", url);
}

beforeEach(() => at("/"));
afterEach(() => at("/"));

describe("useQueryPage", () => {
  it("reads ?page=3", () => {
    at("/employees?page=3");
    render(<Harness />);
    expect(screen.getByLabelText("page")).toHaveTextContent("3");
  });

  it("is page 1 when the address carries none", () => {
    at("/employees");
    render(<Harness />);
    expect(screen.getByLabelText("page")).toHaveTextContent("1");
  });

  it.each(["0", "-2", "1.5", "abc", "", "2e1", "99999999999999999999"])(
    "reads %j as page 1 and leaves the address alone",
    (junk) => {
      at(`/employees?page=${junk}`);
      render(<Harness />);
      expect(screen.getByLabelText("page")).toHaveTextContent("1");
      expect(window.location.search).toBe(`?page=${junk}`);
    },
  );

  it("writes the chosen page with replaceState, keeping other parameters and the hash", async () => {
    at("/employees?q=abay#top");
    const replace = vi.spyOn(window.history, "replaceState");
    const push = vi.spyOn(window.history, "pushState");
    render(<Harness />);
    await userEvent.click(screen.getByRole("button", { name: "three" }));
    expect(screen.getByLabelText("page")).toHaveTextContent("3");
    const params = new URLSearchParams(window.location.search);
    expect(params.get("page")).toBe("3");
    expect(params.get("q")).toBe("abay");
    expect(window.location.hash).toBe("#top");
    expect(window.location.pathname).toBe("/employees");
    expect(replace).toHaveBeenCalled();
    expect(push).not.toHaveBeenCalled();
    replace.mockRestore();
    push.mockRestore();
  });

  it("leaves page 1 out of the address", async () => {
    at("/employees?q=abay&page=3#top");
    render(<Harness />);
    await userEvent.click(screen.getByRole("button", { name: "one" }));
    expect(screen.getByLabelText("page")).toHaveTextContent("1");
    expect(window.location.search).toBe("?q=abay");
    expect(window.location.hash).toBe("#top");
  });

  it("follows Back/Forward to an entry with another ?page=", () => {
    at("/employees?page=3");
    render(<Harness />);
    act(() => {
      at("/employees?page=5");
      window.dispatchEvent(new PopStateEvent("popstate"));
    });
    expect(screen.getByLabelText("page")).toHaveTextContent("5");
  });

  it("uses the parameter name it is given, and leaves ?page= alone", async () => {
    at("/leave?page=2");
    render(<Harness param="team_page" />);
    expect(screen.getByLabelText("page")).toHaveTextContent("1");
    await userEvent.click(screen.getByRole("button", { name: "three" }));
    const params = new URLSearchParams(window.location.search);
    expect(params.get("team_page")).toBe("3");
    expect(params.get("page")).toBe("2");
  });

  it("follows another hook that rewrites the address", async () => {
    at("/employees");
    render(<List />);
    await userEvent.click(screen.getByRole("button", { name: "four" }));
    expect(screen.getByLabelText("page")).toHaveTextContent("4");

    // A filter change that does not touch the page still leaves it in place.
    act(() => {
      at("/employees?page=4&q=x");
      window.dispatchEvent(new Event("ethr:query-filters"));
    });
    expect(screen.getByLabelText("page")).toHaveTextContent("4");

    // A rewrite that drops ?page= (a clear) reaches the list on the event alone.
    act(() => {
      at("/employees");
      window.dispatchEvent(new Event("ethr:query-filters"));
    });
    expect(screen.getByLabelText("page")).toHaveTextContent("1");

    act(() => {
      at("/employees?page=2");
      window.dispatchEvent(new Event("ethr:query-tab"));
    });
    expect(screen.getByLabelText("page")).toHaveTextContent("2");
  });

  it("a search that resets the page leaves no stale ?page=", async () => {
    at("/employees");
    render(<List />);
    await userEvent.click(screen.getByRole("button", { name: "four" }));
    expect(window.location.search).toBe("?page=4");
    await userEvent.click(screen.getByRole("button", { name: "search" }));
    expect(screen.getByLabelText("page")).toHaveTextContent("1");
    expect(window.location.search).toBe("?q=abay");
  });
});
