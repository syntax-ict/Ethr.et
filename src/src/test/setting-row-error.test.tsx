import { describe, it, expect } from "vitest";
import { render, screen } from "@testing-library/react";
import { SettingRow } from "@/components/patterns/SettingRow";

/**
 * A settings row shows its own error and ties it to the control, as
 * FormField does: an alert under the row, aria-invalid on the control, and
 * aria-describedby naming the error first, then the help.
 */

describe("<SettingRow> error", () => {
  it("shows the message as an alert and wires the control to it", () => {
    render(
      <SettingRow
        id="limit"
        title="Daily limit"
        description="Flagged above this."
        error="Enter a whole number from 1 to 10."
      >
        <input type="number" />
      </SettingRow>,
    );

    const alert = screen.getByRole("alert");
    expect(alert).toHaveTextContent("Enter a whole number from 1 to 10.");
    expect(alert).toHaveAttribute("id", "limit-error");
    expect(alert).toHaveClass("text-xs", "font-medium", "text-destructive");

    const control = screen.getByRole("spinbutton");
    expect(control).toHaveAttribute("aria-invalid", "true");
    expect(control).toHaveAttribute(
      "aria-describedby",
      "limit-error limit-desc",
    );
    expect(control).toHaveAccessibleDescription(
      "Enter a whole number from 1 to 10. Flagged above this.",
    );
  });

  it("points only at the error when the row has no help line", () => {
    render(
      <SettingRow id="limit" title="Daily limit" error="Too high.">
        <input type="number" />
      </SettingRow>,
    );
    expect(screen.getByRole("spinbutton")).toHaveAttribute(
      "aria-describedby",
      "limit-error",
    );
  });

  it("adds neither the alert nor the invalid state without an error", () => {
    render(
      <SettingRow id="limit" title="Daily limit" description="Help.">
        <input type="number" />
      </SettingRow>,
    );

    expect(screen.queryByRole("alert")).toBeNull();
    const control = screen.getByRole("spinbutton");
    expect(control).not.toHaveAttribute("aria-invalid");
    expect(control).toHaveAttribute("aria-describedby", "limit-desc");
  });

  it("treats an empty error as no error", () => {
    render(
      <SettingRow id="limit" title="Daily limit" error="">
        <input type="number" />
      </SettingRow>,
    );
    expect(screen.queryByRole("alert")).toBeNull();
    expect(screen.getByRole("spinbutton")).not.toHaveAttribute("aria-invalid");
  });

  it("lets an explicit aria-describedby on the control win", () => {
    render(
      <SettingRow
        id="limit"
        title="Daily limit"
        description="Help."
        error="Too high."
      >
        <input type="number" aria-describedby="custom-note" />
      </SettingRow>,
    );
    expect(screen.getByRole("spinbutton")).toHaveAttribute(
      "aria-describedby",
      "custom-note",
    );
  });
});
