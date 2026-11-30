import { describe, it, expect } from "vitest";
import { render, screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { useConfirm } from "@/components/shared/use-confirm";
import { FormField } from "@/components/patterns/FormField";
import { Input } from "@/components/ui/input";
import { NoAttendanceBanner } from "@/features/payroll/components/pre-approval-checks";

/**
 * S3 parts 5 and 6: a line of help stays short, the edge cases sit behind a
 * closed "How it works", and what a dialog does to data, pay or money stays
 * on screen.
 */
function Ask({ consequence }: { consequence: string }) {
  const { requestConfirm, confirmDialog } = useConfirm();
  return (
    <>
      <button
        onClick={() =>
          requestConfirm({
            title: "Void this run?",
            description: "Two differences were settled by hand.",
            consequence,
            variant: "destructive",
            confirmLabel: "Void",
          })
        }
      >
        Ask
      </button>
      {confirmDialog}
    </>
  );
}

describe("a confirmation's consequence", () => {
  it("is on screen when the dialog opens, with nothing to expand", async () => {
    render(<Ask consequence="The new run pays those months a second time." />);
    await userEvent.click(screen.getByRole("button", { name: "Ask" }));
    const dialog = await screen.findByRole("dialog");
    expect(
      within(dialog).getByText("The new run pays those months a second time."),
    ).toBeVisible();
    expect(within(dialog).queryByText("How it works")).not.toBeInTheDocument();
  });

  it("is part of the dialog's accessible description", async () => {
    render(<Ask consequence="The new run pays those months a second time." />);
    await userEvent.click(screen.getByRole("button", { name: "Ask" }));
    const dialog = await screen.findByRole("dialog");
    expect(dialog).toHaveAccessibleDescription(
      "Two differences were settled by hand. The new run pays those months a second time.",
    );
  });
});

describe("FormField details", () => {
  it("shows the hint and keeps the details closed", () => {
    render(
      <FormField
        id="badge"
        label="Badge number"
        hint="The number this person uses on attendance terminals."
        details="ZKTeco terminals take digits only."
      >
        <Input />
      </FormField>,
    );
    expect(
      screen.getByText("The number this person uses on attendance terminals."),
    ).toBeVisible();
    const summary = screen.getByText("How it works");
    const disclosure = summary.closest("details");
    expect(disclosure).not.toHaveAttribute("open");
    expect(disclosure).toContainElement(
      screen.getByText("ZKTeco terminals take digits only."),
    );
  });
});

describe("the no-attendance check", () => {
  it("states the check in one line and puts the causes behind How it works", () => {
    render(
      <NoAttendanceBanner
        none={{
          count: 1,
          employees: [
            { employee_public_id: null, employee_name: "Abebe", days: 3 },
          ],
        }}
      />,
    );
    expect(
      screen.getByText(
        "They were expected at work and nobody recorded them. Check each before approving.",
      ),
    ).toBeVisible();
    const disclosure = screen.getByText("How it works").closest("details");
    expect(disclosure).not.toHaveAttribute("open");
    expect(disclosure).toHaveTextContent("work away from site");
  });
});
