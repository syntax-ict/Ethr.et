import { describe, expect, it, vi } from "vitest";
import { render, screen } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { http, HttpResponse } from "msw";
import { server } from "./msw/server";
import { PushToggle } from "@/features/notifications/components/push-toggle";

vi.mock("@/lib/push/web-push", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/lib/push/web-push")>()),
  pushSupported: () => true,
  currentSubscription: async () => null,
}));
vi.mock("sonner", () => ({
  toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() },
}));

describe("<PushToggle>", () => {
  it("names the switch by its title and describes it with one line", async () => {
    localStorage.setItem("locale", "en");
    server.use(
      http.get("*/api/v1/push/config", () =>
        HttpResponse.json({ enabled: true, public_key: "k" }),
      ),
    );
    const client = new QueryClient({
      defaultOptions: { queries: { retry: false } },
    });
    render(
      <QueryClientProvider client={client}>
        <PushToggle />
      </QueryClientProvider>,
    );

    const toggle = await screen.findByRole("switch", {
      name: "Even when ETHR is closed",
    });
    const help = screen.getByText(/Sends reminders and approvals/);
    expect(help.textContent?.length).toBeLessThanOrEqual(120);
    expect(help).toHaveTextContent("On iPhone, add ETHR to the Home Screen");
    expect(toggle).toHaveAttribute("aria-describedby", help.id);
    expect(
      screen.getByText("They can come a few minutes late.").closest("details"),
    ).not.toHaveAttribute("open");
  });
});
