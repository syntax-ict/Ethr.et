import { describe, it, expect, vi, beforeEach } from "vitest";
import { render, screen } from "@testing-library/react";
import { ErrorBoundary } from "@/components/shared/error-boundary";

beforeEach(() => {
  localStorage.setItem("locale", "en");
});

function Boom(): never {
  throw new Error("Widget failed");
}

describe("<ErrorBoundary>", () => {
  it("shows the fallback as an alert and puts focus on its heading", () => {
    // React logs the caught render error; it is expected here.
    vi.spyOn(console, "error").mockImplementation(() => {});
    render(
      <ErrorBoundary>
        <Boom />
      </ErrorBoundary>,
    );

    const heading = screen.getByRole("heading", {
      name: "Something went wrong",
    });
    expect(screen.getByRole("alert")).toContainElement(heading);
    expect(heading).toHaveFocus();
    // The retry button is a control, not part of the announcement.
    expect(screen.getByRole("alert")).not.toContainElement(
      screen.getByRole("button", { name: /try again/i }),
    );
    expect(screen.getByText("Widget failed")).toBeInTheDocument();
  });

  it("renders its children when nothing throws", () => {
    render(
      <ErrorBoundary>
        <p>All fine</p>
      </ErrorBoundary>,
    );
    expect(screen.getByText("All fine")).toBeInTheDocument();
    expect(screen.queryByRole("alert")).toBeNull();
  });
});
