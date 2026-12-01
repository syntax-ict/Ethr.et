import { describe, it, expect, vi } from "vitest";
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { Button } from "@/components/ui/button";
import { Card, CardTitle } from "@/components/ui/card";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogTitle,
} from "@/components/ui/dialog";
import { Sheet } from "@/components/ui/sheet";
import { Alert } from "@/components/ui/alert";
import { EmptyState } from "@/components/shared/empty-state";
import { cn } from "@/lib/utils";

describe("Button loading", () => {
  it("disables the button, marks it busy and shows a hidden spinner", async () => {
    const onClick = vi.fn();
    const user = userEvent.setup();
    render(
      <Button loading onClick={onClick}>
        Save
      </Button>,
    );
    const button = screen.getByRole("button", { name: "Save" });
    expect(button).toBeDisabled();
    expect(button).toHaveAttribute("aria-busy", "true");
    const spinner = button.querySelector("svg");
    expect(spinner).not.toBeNull();
    expect(spinner).toHaveClass("animate-spin");
    expect(spinner).toHaveAttribute("aria-hidden", "true");
    await user.click(button);
    expect(onClick).not.toHaveBeenCalled();
  });

  it("has no spinner and no aria-busy when not loading", () => {
    render(<Button>Save</Button>);
    const button = screen.getByRole("button", { name: "Save" });
    expect(button).toBeEnabled();
    expect(button).not.toHaveAttribute("aria-busy");
    expect(button.querySelector("svg")).toBeNull();
  });

  it("stays disabled when disabled is passed, loading or not", () => {
    render(<Button disabled>Save</Button>);
    expect(screen.getByRole("button")).toBeDisabled();
  });

  it("is at least 44px tall below sm and unchanged from sm up", () => {
    render(<Button>Save</Button>);
    const button = screen.getByRole("button");
    expect(button).toHaveClass(
      "max-sm:min-h-touch",
      "h-9",
      "touch-manipulation",
    );
  });

  it("renders a single child with asChild", () => {
    render(
      <Button asChild loading>
        <a href="https://example.test/x">Go</a>
      </Button>,
    );
    const link = screen.getByRole("link", { name: "Go" });
    expect(link).toHaveAttribute("aria-busy", "true");
  });
});

describe("CardTitle", () => {
  it("is a level-two heading by default", () => {
    render(
      <Card>
        <CardTitle>Leave balance</CardTitle>
      </Card>,
    );
    expect(
      screen.getByRole("heading", { level: 2, name: "Leave balance" }),
    ).toBeInTheDocument();
  });

  it("keeps its as prop", () => {
    render(<CardTitle as="h3">Inner</CardTitle>);
    expect(screen.getByRole("heading", { level: 3 })).toBeInTheDocument();
    render(<CardTitle as="div">Plain</CardTitle>);
    expect(screen.queryByRole("heading", { name: "Plain" })).toBeNull();
  });

  it("uses the heading token, which text-base and a colour each treat correctly", () => {
    render(<CardTitle>A</CardTitle>);
    const title = screen.getByRole("heading", { name: "A" });
    expect(title).toHaveClass("text-heading");
    expect(title.className).not.toContain("leading-none");
    // cn() knows the type tokens are font sizes.
    expect(cn("text-heading", "text-base")).toBe("text-base");
    expect(cn("text-heading", "text-primary")).toBe(
      "text-heading text-primary",
    );
  });
});

describe("EmptyState heading level", () => {
  it("is an h3 by default and takes another level", () => {
    const { rerender } = render(<EmptyState title="Nothing here" />);
    expect(
      screen.getByRole("heading", { level: 3, name: "Nothing here" }),
    ).toBeInTheDocument();
    rerender(<EmptyState title="Nothing here" headingLevel="h2" />);
    expect(
      screen.getByRole("heading", { level: 2, name: "Nothing here" }),
    ).toBeInTheDocument();
  });
});

describe("EmptyState size", () => {
  it("is the full page block by default and a compact one for a card", () => {
    const { container, rerender } = render(<EmptyState title="Nothing here" />);
    expect(container.firstElementChild).toHaveClass("py-16");
    rerender(<EmptyState title="Nothing here" size="sm" />);
    expect(container.firstElementChild).toHaveClass("py-8");
    expect(container.firstElementChild).not.toHaveClass("py-16");
    expect(screen.getByRole("heading", { name: "Nothing here" })).toHaveClass(
      "text-sm",
    );
  });

  it("keeps the sentence, the description and the action when compact", () => {
    render(
      <EmptyState
        size="sm"
        title="No rotations yet"
        description="Create one to start."
        action={<button type="button">New rotation</button>}
      />,
    );
    expect(screen.getByText("No rotations yet")).toBeInTheDocument();
    expect(screen.getByText("Create one to start.")).toBeInTheDocument();
    expect(
      screen.getByRole("button", { name: "New rotation" }),
    ).toBeInTheDocument();
  });
});

describe("Dialog on a phone", () => {
  function open(props?: { mobileSheet?: boolean }) {
    render(
      <Dialog open>
        <DialogContent {...props}>
          <DialogTitle>Edit</DialogTitle>
          <DialogDescription>Change it</DialogDescription>
        </DialogContent>
      </Dialog>,
    );
    return screen.getByRole("dialog");
  }

  it("docks to the bottom below sm as a scrolling sheet", () => {
    const dialog = open();
    expect(dialog).toHaveClass(
      "max-sm:bottom-0",
      "max-sm:inset-x-0",
      "max-sm:rounded-t-xl",
      "max-sm:pb-[calc(1.5rem+env(safe-area-inset-bottom))]",
      "max-sm:max-h-[90dvh]",
      "max-sm:data-[state=open]:slide-in-from-bottom",
      "overflow-y-auto",
      "overscroll-contain",
    );
  });

  it("stays the centred dialog from sm up", () => {
    const dialog = open();
    expect(dialog).toHaveClass(
      "left-[50%]",
      "top-[50%]",
      "max-w-lg",
      "sm:rounded-lg",
    );
  });

  it("can opt out of the sheet", () => {
    const dialog = open({ mobileSheet: false });
    expect(dialog.className).not.toContain("max-sm:bottom-0");
  });
});

describe("Sheet side bottom", () => {
  it("docks to the bottom edge, full width, rounded top", () => {
    render(
      <Sheet open onOpenChange={() => {}} title="Filters" side="bottom">
        <p>Body</p>
      </Sheet>,
    );
    const sheet = screen.getByRole("dialog");
    expect(sheet).toHaveClass(
      "bottom-0",
      "inset-x-0",
      "w-full",
      "rounded-t-xl",
      "max-h-[90dvh]",
      "pb-[env(safe-area-inset-bottom)]",
    );
    expect(sheet.className).not.toContain("inset-y-0");
  });
});

describe("Alert slots", () => {
  it("renders an action and a dismiss button that calls back", async () => {
    const dismiss = vi.fn();
    const user = userEvent.setup();
    render(
      <Alert
        variant="warning"
        action={<Button size="sm">Review</Button>}
        dismiss={dismiss}
      >
        Check this
      </Alert>,
    );
    expect(screen.getByRole("button", { name: "Review" })).toBeInTheDocument();
    await user.click(screen.getByRole("button", { name: "Close" }));
    expect(dismiss).toHaveBeenCalledTimes(1);
  });

  it("has neither slot unless asked", () => {
    render(<Alert>Plain</Alert>);
    expect(screen.queryByRole("button")).toBeNull();
  });
});
