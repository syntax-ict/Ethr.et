import { describe, expect, it } from "vitest";
import { render, screen } from "@testing-library/react";

import { FormField } from "@/components/patterns/FormField";
import { OptionSelect } from "@/components/shared/option-select";
import { PhoneInput } from "@/components/shared/phone-input";
import { IconPicker } from "@/features/admin/marketing/icon-picker";

/**
 * S4c: a message under one input is FormField's `error`, so the control is
 * `aria-invalid` and `aria-describedby` points at the message. These cover the
 * controls that took the wiring through the function-child form.
 */
function expectAnnounced(control: HTMLElement, message: string) {
  const alert = screen.getByRole("alert");
  expect(alert).toHaveTextContent(message);
  expect(control).toHaveAttribute("aria-invalid", "true");
  expect(control.getAttribute("aria-describedby")).toContain(alert.id);
}

describe("converted field errors are announced", () => {
  it("a select inside FormField", () => {
    render(
      <FormField id="pick" label="Relationship" error="Required">
        {(c) => (
          <OptionSelect
            {...c}
            value=""
            onChange={() => {}}
            options={["spouse"]}
            getLabel={(v) => v}
          />
        )}
      </FormField>,
    );
    expectAnnounced(screen.getByRole("combobox"), "Required");
  });

  it("a phone input inside FormField", () => {
    render(
      <FormField id="tel" label="Phone" error="Not a phone number">
        {(c) => <PhoneInput {...c} value="" onChange={() => {}} />}
      </FormField>,
    );
    expectAnnounced(screen.getByLabelText("Phone"), "Not a phone number");
  });

  it("the icon picker takes an error", () => {
    render(
      <IconPicker
        id="icon"
        value={null}
        icons={["bell"]}
        onChange={() => {}}
        error="Unknown icon"
      />,
    );
    expectAnnounced(screen.getByRole("combobox"), "Unknown icon");
  });

  it("nothing is announced when there is no error", () => {
    render(
      <FormField id="pick" label="Relationship">
        {(c) => (
          <OptionSelect
            {...c}
            value=""
            onChange={() => {}}
            options={["spouse"]}
            getLabel={(v) => v}
          />
        )}
      </FormField>,
    );
    expect(screen.queryByRole("alert")).toBeNull();
    expect(screen.getByRole("combobox")).not.toHaveAttribute("aria-invalid");
  });
});
