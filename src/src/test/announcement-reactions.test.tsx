import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import type { ReactNode } from "react";
import { http, HttpResponse } from "msw";
import { toast } from "sonner";
import { server } from "./msw/server";
import { ReactionBar } from "@/features/announcements/components/reaction-bar";
import type { Announcement } from "@/features/announcements/api";

const mocks = vi.hoisted(() => ({
  offline: { isOnline: true, isOffline: false },
}));
vi.mock("@/lib/hooks/useOfflineStatus", () => ({
  useOfflineStatus: () => mocks.offline,
}));
vi.mock("sonner", () => ({
  toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() },
}));

const NOTICE = {
  public_id: "ANN3",
  title: "Well done, Habru team",
  body: "A good quarter.",
  excerpt: "A good quarter.",
  category: null,
  priority: "normal",
  target_type: "all",
  status: "published",
  show_on_landing: false,
  featured: false,
  addressed_to_me: true,
  requires_acknowledgement: false,
  allow_reactions: true,
  my_read_at: "2026-12-04T06:00:00Z",
  my_acknowledged_at: null,
  my_reaction: null,
  reactions: { thanks: 2, helpful: 0, congratulations: 1 },
  cover: null,
  attachments: [],
  author: null,
  published_at: "2026-12-04T05:00:00Z",
  expires_at: null,
  created_at: "2026-12-04T05:00:00Z",
  updated_at: "2026-12-04T05:00:00Z",
} as unknown as Announcement;

/** The pane re-reads the notice as the API answers it, so the bar is fed from the cache. */
function renderBar(notice: Announcement) {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  queryClient.setQueryData(["announcements", "one", notice.public_id], notice);

  function Bar(): ReactNode {
    const data = queryClient.getQueryData<Announcement>([
      "announcements",
      "one",
      notice.public_id,
    ]);
    return <ReactionBar announcement={data ?? notice} />;
  }
  const ui = () => (
    <QueryClientProvider client={queryClient}>
      <Bar />
    </QueryClientProvider>
  );
  const view = render(ui());
  return {
    queryClient,
    container: view.container,
    unmount: view.unmount,
    rerender: () => view.rerender(ui()),
  };
}

beforeEach(() => {
  mocks.offline = { isOnline: true, isOffline: false };
  localStorage.setItem("locale", "en");
  vi.mocked(toast.error).mockClear();
});
afterEach(() => localStorage.setItem("locale", "en"));

describe("the reaction bar", () => {
  it("shows an icon, a word and a count for each of the three, no emoji", () => {
    renderBar(NOTICE);

    const thanks = screen.getByRole("button", { name: /Thanks/ });
    expect(thanks).toHaveTextContent("2");
    expect(thanks).toHaveAttribute("aria-pressed", "false");
    expect(screen.getByRole("button", { name: /Helpful/ })).toHaveTextContent(
      "0",
    );
    expect(
      screen.getByRole("button", { name: /Congratulations/ }),
    ).toHaveTextContent("1");
    expect(screen.getAllByRole("button")).toHaveLength(3);
  });

  it("sends the reaction, marks it pressed and counts it", async () => {
    let sent: unknown = null;
    server.use(
      http.put("*/api/v1/announcements/ANN3/reaction", async ({ request }) => {
        sent = await request.json();
        return HttpResponse.json({
          my_reaction: "helpful",
          reactions: { thanks: 2, helpful: 1, congratulations: 1 },
        });
      }),
    );
    const user = userEvent.setup();
    const { queryClient, rerender } = renderBar(NOTICE);

    await user.click(screen.getByRole("button", { name: /Helpful/ }));
    await waitFor(() =>
      expect(
        queryClient.getQueryData<Announcement>(["announcements", "one", "ANN3"])
          ?.my_reaction,
      ).toBe("helpful"),
    );
    rerender();

    expect(sent).toEqual({ reaction: "helpful" });
    const pressed = screen.getByRole("button", { name: /Helpful/ });
    expect(pressed).toHaveAttribute("aria-pressed", "true");
    expect(pressed).toHaveTextContent("1");
  });

  it("clears the reaction when the chosen one is pressed again", async () => {
    let sent: unknown = null;
    server.use(
      http.put("*/api/v1/announcements/ANN3/reaction", async ({ request }) => {
        sent = await request.json();
        return HttpResponse.json({
          my_reaction: null,
          reactions: { thanks: 1, helpful: 0, congratulations: 1 },
        });
      }),
    );
    const user = userEvent.setup();
    renderBar({ ...NOTICE, my_reaction: "thanks" } as Announcement);

    const thanks = screen.getByRole("button", { name: /Thanks/ });
    expect(thanks).toHaveAttribute("aria-pressed", "true");
    await user.click(thanks);

    await waitFor(() => expect(sent).toEqual({ reaction: null }));
  });

  it("puts the reaction back and says so when the save fails", async () => {
    server.use(
      http.put(
        "*/api/v1/announcements/ANN3/reaction",
        () => new HttpResponse(null, { status: 500 }),
      ),
    );
    const user = userEvent.setup();
    const { queryClient } = renderBar(NOTICE);

    await user.click(screen.getByRole("button", { name: /Thanks/ }));

    await waitFor(() => expect(toast.error).toHaveBeenCalled());
    expect(
      queryClient.getQueryData<Announcement>(["announcements", "one", "ANN3"])
        ?.my_reaction,
    ).toBeNull();
  });

  it("is disabled offline and says why", () => {
    mocks.offline = { isOnline: false, isOffline: true };
    renderBar(NOTICE);

    for (const button of screen.getAllByRole("button")) {
      expect(button).toBeDisabled();
    }
    expect(
      screen.getByText(/You need a connection to react/),
    ).toBeInTheDocument();
  });

  it("is absent when reactions are off, the notice is not published or has no counts", () => {
    for (const notice of [
      { ...NOTICE, allow_reactions: false },
      { ...NOTICE, status: "draft" },
      { ...NOTICE, reactions: undefined },
    ] as Announcement[]) {
      const { container, unmount: done } = renderBar(notice);
      expect(container).toBeEmptyDOMElement();
      done();
    }
  });

  it("gives a manager it is not addressed to the counts and no buttons", () => {
    renderBar({ ...NOTICE, addressed_to_me: false } as Announcement);

    expect(screen.queryByRole("button")).toBeNull();
    expect(
      screen.getByText(/Reactions: Thanks 2, Congratulations 1/),
    ).toBeInTheDocument();
  });

  it("reads in Amharic", () => {
    localStorage.setItem("locale", "am");
    renderBar(NOTICE);

    expect(screen.getByRole("button", { name: /አመሰግናለሁ/ })).toBeInTheDocument();
    expect(
      screen.getByRole("group", { name: "ለዚህ ማስታወቂያ ምላሽ ይስጡ" }),
    ).toBeInTheDocument();
  });
});
