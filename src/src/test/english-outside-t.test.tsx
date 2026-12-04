import { describe, expect, it, vi } from "vitest";
import { render, screen, waitFor } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { http, HttpResponse } from "msw";
import { toast } from "sonner";
import { server } from "./msw/server";
import { switchTo } from "./switch-locale";
import { CalendarProvider } from "@/lib/calendar/calendar-context";
import { RecentActivity } from "@/features/dashboard/components/recent-activity";
import { ReverbProvider } from "@/components/providers/reverb-provider";
import OfflinePage from "@/app/offline/page";

/**
 * Audit W-25 (2026-11-18): English that reached the screen without going
 * through t(), so an Amharic or Afaan Oromoo reader saw it as English. Each
 * test switches the page to a translated language and looks for the
 * dictionary's own words.
 */
const echo = vi.hoisted(() => ({
  listener: null as null | ((event: unknown) => void),
}));

vi.mock("sonner", () => ({
  toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() },
}));

vi.mock("@/lib/echo", () => ({
  initEcho: async () => ({
    private: () => ({
      listen: (_event: string, callback: (event: unknown) => void) => {
        echo.listener = callback;
      },
      stopListening: () => {},
    }),
  }),
  disconnectEcho: () => {},
}));

function client() {
  return new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
}

describe("W-25: English outside t()", () => {
  it("the activity feed names a notification that carries no text", async () => {
    server.use(
      http.get("*/api/v1/notifications", () =>
        HttpResponse.json({
          data: [
            {
              id: "N1",
              type: "LeaveApprovedNotification",
              data: {},
              read_at: null,
              created_at: new Date().toISOString(),
            },
          ],
          meta: { current_page: 1, last_page: 1, per_page: 15, total: 1 },
          links: {},
        }),
      ),
    );
    render(
      <QueryClientProvider client={client()}>
        <CalendarProvider>
          <RecentActivity />
        </CalendarProvider>
      </QueryClientProvider>,
    );
    expect(await screen.findByText("New notification")).toBeInTheDocument();

    const am = switchTo("am");

    expect(screen.getByText(am["common.new_notification"])).toBeInTheDocument();
    expect(screen.queryByText("LeaveApprovedNotification")).toBeNull();
  });

  it("a pushed notification with no message toasts in the reader's language", async () => {
    const am = switchTo("am");
    render(
      <QueryClientProvider client={client()}>
        <ReverbProvider userId="U1" />
      </QueryClientProvider>,
    );
    await waitFor(() => expect(echo.listener).not.toBeNull());

    echo.listener?.({ data: {} });

    expect(toast.info).toHaveBeenCalledWith(am["common.new_notification"], {
      duration: 5000,
    });
  });

  it("the offline page marks its Amharic line as Amharic", () => {
    render(<OfflinePage />);

    const line = screen.getByText("ከኢንተርኔት ጋር ግንኙነት የለም። ኔትወርክዎን ያረጋግጡ።");
    expect(line).toHaveAttribute("lang", "am");
  });
});
