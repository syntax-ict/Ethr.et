import { describe, it, expect, vi } from "vitest";
import {
  render,
  screen,
  fireEvent,
  waitFor,
  within,
} from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { http, HttpResponse } from "msw";
import { server } from "./msw/server";
import { switchTo } from "./switch-locale";
import { AlertThresholdsDialog } from "@/features/dashboard/components/alert-thresholds-dialog";

vi.mock("sonner", () => ({
  toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() },
}));

function renderDialog(onClose = vi.fn()) {
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
  });
  return render(
    <QueryClientProvider client={client}>
      <AlertThresholdsDialog open onClose={onClose} />
    </QueryClientProvider>,
  );
}

describe("<AlertThresholdsDialog>", () => {
  it("shows an empty state with no rules configured", async () => {
    server.use(
      http.get("*/dashboard/alert-thresholds", () =>
        HttpResponse.json({ thresholds: [] }),
      ),
    );
    renderDialog();

    expect(await screen.findByText("No alert rules yet")).toBeInTheDocument();
  });

  it("lists an existing rule with its metric, operator, and value", async () => {
    server.use(
      http.get("*/dashboard/alert-thresholds", () =>
        HttpResponse.json({
          thresholds: [
            {
              public_id: "01HZALERT0000000000000001",
              metric: "turnover_rate",
              operator: "gt",
              threshold_value: 5,
              severity: "warning",
            },
          ],
        }),
      ),
    );
    renderDialog();

    // Query the rule's own text, not the metric name. "Turnover rate" is also
    // what the metric <Select> trigger displays, so `findByText(/Turnover
    // rate/)` resolves against the form control on the very first poll and
    // never waits for the list — leaving the following assertion to race the
    // query. That is why this test passed on Node 22/24 and failed on Node 20,
    // where CI is fast enough to lose the race (BASELINE §12d).
    const row = (await screen.findByText(/exceeds 5/)).parentElement!;

    // The row carries metric, operator, value and severity together, which is
    // what this test claims to check.
    expect(row).toHaveTextContent("Turnover rate");
    expect(row).toHaveTextContent("exceeds 5");
    expect(row).toHaveTextContent("Warning");
  });

  it("removes a rule only after the question is confirmed", async () => {
    let deleted = 0;
    server.use(
      http.get("*/dashboard/alert-thresholds", () =>
        HttpResponse.json({
          thresholds: [
            {
              public_id: "01HZALERT0000000000000001",
              metric: "turnover_rate",
              operator: "gt",
              threshold_value: 5,
              severity: "warning",
            },
          ],
        }),
      ),
      http.delete(
        "*/dashboard/alert-thresholds/01HZALERT0000000000000001",
        () => {
          deleted += 1;
          return new HttpResponse(null, { status: 204 });
        },
      ),
    );
    renderDialog();

    fireEvent.click(await screen.findByRole("button", { name: "Remove" }));
    const confirm = (await screen.findAllByRole("dialog")).at(-1)!;
    expect(deleted).toBe(0);
    fireEvent.click(
      within(confirm).getByRole("button", { name: "Remove rule" }),
    );

    await waitFor(() => expect(deleted).toBe(1));
  });

  it("creates a new rule with the entered value", async () => {
    server.use(
      http.get("*/dashboard/alert-thresholds", () =>
        HttpResponse.json({ thresholds: [] }),
      ),
    );

    let posted: Record<string, unknown> | null = null;
    server.use(
      http.post("*/dashboard/alert-thresholds", async ({ request }) => {
        posted = (await request.json()) as Record<string, unknown>;
        return HttpResponse.json(
          {
            public_id: "01HZALERT0000000000000002",
            ...posted,
          },
          { status: 201 },
        );
      }),
    );

    renderDialog();
    await screen.findByText("No alert rules yet");

    const valueInput = screen.getByPlaceholderText("5");
    expect(screen.getByLabelText("Value")).toBe(valueInput);
    expect(screen.getByLabelText("Severity")).toBeInTheDocument();
    fireEvent.change(valueInput, { target: { value: "12" } });
    fireEvent.click(screen.getByText("Add rule"));

    await waitFor(() => expect(posted).not.toBeNull());
    expect(posted).toMatchObject({
      metric: "turnover_rate",
      operator: "gt",
      threshold_value: 12,
      severity: "warning",
    });
  });
});

describe("<AlertThresholdsDialog> in a translated language (W-25)", () => {
  it("names a rule's severity in the reader's language", async () => {
    server.use(
      http.get("*/dashboard/alert-thresholds", () =>
        HttpResponse.json({
          thresholds: [
            {
              public_id: "01HZALERT0000000000000002",
              metric: "turnover_rate",
              operator: "gt",
              threshold_value: 5,
              severity: "critical",
            },
          ],
        }),
      ),
    );
    renderDialog();
    const row = (await screen.findByText(/exceeds 5/)).parentElement!;
    expect(row).toHaveTextContent("Critical");

    const om = switchTo("om");

    expect(row).toHaveTextContent(om["alert_dialog.severity_critical"]);
    expect(row).not.toHaveTextContent("critical");
  });
});
