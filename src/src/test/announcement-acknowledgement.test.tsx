import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import type { ReactNode } from "react";
import { http, HttpResponse } from "msw";
import { server } from "./msw/server";
import { AcknowledgePanel } from "@/features/announcements/components/acknowledge-panel";
import { AnnouncementEditor } from "@/features/announcements/components/announcement-editor";
import { ReachPanel } from "@/features/announcements/components/reach-panel";
import { NewsCard } from "@/features/news/components/news-card";
import type { Announcement } from "@/features/announcements/api";
import { isUnread, needsAcknowledgement } from "@/features/announcements/marks";

const mocks = vi.hoisted(() => ({
  offline: { isOnline: true, isOffline: false },
}));
vi.mock("@/lib/hooks/useOfflineStatus", () => ({
  useOfflineStatus: () => mocks.offline,
}));
vi.mock("@/features/auth/api", async (importOriginal) => ({
  ...(await importOriginal<object>()),
  useCurrentUser: () => ({ data: { public_id: "ME1" } }),
}));
vi.mock("sonner", () => ({
  toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() },
}));

/** A published notice that asks for an acknowledgement, as the API answers it. */
const NOTICE = {
  public_id: "ANN2",
  title: "New leave rules",
  body: "Read them.",
  excerpt: "Read them.",
  category: null,
  priority: "normal",
  target_type: "all",
  status: "published",
  show_on_landing: false,
  featured: false,
  addressed_to_me: true,
  requires_acknowledgement: true,
  allow_reactions: true,
  my_read_at: "2026-12-04T06:00:00Z",
  my_acknowledged_at: null,
  cover: null,
  attachments: [],
  author: null,
  published_at: "2026-12-04T05:00:00Z",
  expires_at: null,
  created_at: "2026-12-04T05:00:00Z",
  updated_at: "2026-12-04T05:00:00Z",
} as unknown as Announcement;

function withQuery(ui: ReactNode) {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  return render(
    <QueryClientProvider client={queryClient}>{ui}</QueryClientProvider>,
  );
}

beforeEach(() => {
  mocks.offline = { isOnline: true, isOffline: false };
  localStorage.setItem("locale", "en");
});
afterEach(() => localStorage.setItem("locale", "en"));

describe("the acknowledge button", () => {
  it("waits for the server before it says the notice was acknowledged", async () => {
    let release: () => void = () => {};
    server.use(
      http.post("*/api/v1/announcements/ANN2/acknowledge", async () => {
        await new Promise<void>((resolve) => (release = resolve));
        return HttpResponse.json({
          read_at: "2026-12-04T06:00:00Z",
          acknowledged_at: "2026-12-04T07:00:00Z",
        });
      }),
    );
    const user = userEvent.setup();
    withQuery(<AcknowledgePanel announcement={NOTICE} />);

    await user.click(
      screen.getByRole("button", { name: "I have read and understood this" }),
    );

    expect(screen.queryByText(/You acknowledged this on/)).toBeNull();
    expect(screen.getByRole("button")).toBeDisabled();
    release();
    await waitFor(() => expect(screen.getByRole("button")).toBeEnabled());
  });

  it("says when the person acknowledged, and offers no button", () => {
    withQuery(
      <AcknowledgePanel
        announcement={{ ...NOTICE, my_acknowledged_at: "2026-12-04T07:00:00Z" }}
      />,
    );

    expect(screen.getByRole("status")).toHaveTextContent(
      "You acknowledged this on",
    );
    expect(screen.queryByRole("button")).toBeNull();
  });

  it("is disabled offline and says why", () => {
    mocks.offline = { isOnline: false, isOffline: true };
    withQuery(<AcknowledgePanel announcement={NOTICE} />);

    expect(screen.getByRole("button")).toBeDisabled();
    expect(
      screen.getByText(/You need a connection to acknowledge/),
    ).toBeInTheDocument();
  });

  it("shows nothing to a manager the notice is not addressed to", () => {
    const { container } = withQuery(
      <AcknowledgePanel announcement={{ ...NOTICE, addressed_to_me: false }} />,
    );
    expect(container).toBeEmptyDOMElement();
  });

  it("shows nothing for a notice that does not ask", () => {
    const { container } = withQuery(
      <AcknowledgePanel
        announcement={{ ...NOTICE, requires_acknowledgement: false }}
      />,
    );
    expect(container).toBeEmptyDOMElement();
  });

  it("reads in Amharic", () => {
    localStorage.setItem("locale", "am");
    withQuery(<AcknowledgePanel announcement={NOTICE} />);

    expect(
      screen.getByRole("button", { name: "አንብቤ ተረድቻለሁ" }),
    ).toBeInTheDocument();
  });
});

describe("the manager's reach", () => {
  const reachNotice = {
    ...NOTICE,
    reach: { audience: 12, read: 7, acknowledged: 4 },
  } as unknown as Announcement;

  it("states how far the notice reached", async () => {
    server.use(
      http.get("*/api/v1/announcements/ANN2/readers", () =>
        HttpResponse.json({
          data: [
            {
              public_id: "U9",
              name: "Dawit Alemu",
              department: "Sales",
              read_at: null,
              acknowledged_at: null,
            },
          ],
          meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
          links: {},
        }),
      ),
    );
    withQuery(<ReachPanel announcement={reachNotice} />);

    expect(
      screen.getByText("Read by 7 of 12 · Acknowledged 4"),
    ).toBeInTheDocument();
    expect(await screen.findByText("Dawit Alemu")).toBeInTheDocument();
    expect(screen.getByRole("tab", { name: "Pending" })).toBeInTheDocument();
    expect(screen.getByRole("tab", { name: "Read" })).toBeInTheDocument();
    expect(
      screen.getByRole("tab", { name: "Acknowledged" }),
    ).toBeInTheDocument();
  });

  it("says You on the signed-in person's own row, with or without a name", async () => {
    server.use(
      http.get("*/api/v1/announcements/ANN2/readers", () =>
        HttpResponse.json({
          data: [
            {
              public_id: "ME1",
              name: null,
              department: null,
              read_at: null,
              acknowledged_at: null,
            },
            {
              public_id: "ME2",
              name: null,
              department: null,
              read_at: null,
              acknowledged_at: null,
            },
          ],
          meta: { current_page: 1, last_page: 1, per_page: 25, total: 2 },
          links: {},
        }),
      ),
    );
    withQuery(<ReachPanel announcement={reachNotice} />);

    expect(await screen.findByText("You")).toBeInTheDocument();
    expect(screen.getByText("No name on record")).toBeInTheDocument();
  });

  it("adds (you) to the signed-in person's own name", async () => {
    server.use(
      http.get("*/api/v1/announcements/ANN2/readers", () =>
        HttpResponse.json({
          data: [
            {
              public_id: "ME1",
              name: "Hana Bekele",
              department: null,
              read_at: null,
              acknowledged_at: null,
            },
          ],
          meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
          links: {},
        }),
      ),
    );
    withQuery(<ReachPanel announcement={reachNotice} />);
    expect(await screen.findByText("Hana Bekele (you)")).toBeInTheDocument();
  });

  it("draws nothing for a reader who is not a manager", () => {
    const { container } = withQuery(<ReachPanel announcement={NOTICE} />);
    expect(container).toBeEmptyDOMElement();
  });
});

describe("the marks on a card", () => {
  const item = {
    public_id: "ANN2",
    title: "New leave rules",
    excerpt: "Read them.",
    published_at: "2026-12-04T05:00:00Z",
    priority: "normal",
  };

  it("marks an unread notice that needs an acknowledgement", () => {
    const unread = { ...NOTICE, my_read_at: null };
    expect(isUnread(unread)).toBe(true);
    expect(needsAcknowledgement(unread)).toBe(true);

    render(
      <NewsCard item={item} unread needsAcknowledgement density="compact" />,
    );
    expect(screen.getByText("New")).toBeInTheDocument();
    expect(screen.getByText("Needs your acknowledgement")).toBeInTheDocument();
  });

  it("draws no mark by default, as on the public pages", () => {
    render(<NewsCard item={item} density="compact" />);
    expect(screen.queryByText("New")).toBeNull();
    expect(screen.queryByText("Needs your acknowledgement")).toBeNull();
  });

  it("marks nothing on a notice addressed to someone else", () => {
    const notMine = { ...NOTICE, my_read_at: null, addressed_to_me: false };
    expect(isUnread(notMine)).toBe(false);
    expect(needsAcknowledgement(notMine)).toBe(false);
  });

  it("clears both once read and acknowledged", () => {
    const done = {
      ...NOTICE,
      my_acknowledged_at: "2026-12-04T07:00:00Z",
    };
    expect(isUnread(done)).toBe(false);
    expect(needsAcknowledgement(done)).toBe(false);
  });

  it("says it in Amharic", () => {
    localStorage.setItem("locale", "am");
    render(<NewsCard item={item} needsAcknowledgement density="compact" />);
    expect(screen.getByText("ማረጋገጫዎን ይፈልጋል")).toBeInTheDocument();
  });
});

describe("the editor once the text has been acknowledged", () => {
  const HINT =
    "People have acknowledged this text, so it can no longer change. Take the notice down and post a new one.";

  /** The list row: it carries no `reach`, only the notice's own endpoint does. */
  function open(acknowledged: number | null) {
    const requests: string[] = [];
    server.use(
      http.get("*/api/v1/announcements/ANN2", () => {
        requests.push("detail");
        return HttpResponse.json({
          ...NOTICE,
          reach:
            acknowledged === null
              ? undefined
              : { audience: 12, read: 7, acknowledged },
        });
      }),
    );
    withQuery(<AnnouncementEditor editing={NOTICE} onClose={() => {}} />);
    return requests;
  }

  it("locks the title and content, read from the notice's own reach", async () => {
    expect(NOTICE).not.toHaveProperty("reach");
    open(3);
    const title = screen.getByLabelText("Title");
    const body = screen.getByLabelText("Content");
    await waitFor(() => expect(title).toHaveAttribute("readonly"));
    expect(body).toHaveAttribute("readonly");
    expect(title).toHaveAttribute("aria-readonly", "true");
    expect(body).toHaveAttribute("aria-readonly", "true");
    expect(screen.getByText(HINT)).toBeInTheDocument();
    expect(title.getAttribute("aria-describedby")).toContain(
      "announcement-text-locked",
    );
    expect(body.getAttribute("aria-describedby")).toContain(
      "announcement-text-locked",
    );
  });

  it("leaves them editable when nobody has acknowledged", async () => {
    const requests = open(0);
    await waitFor(() => expect(requests).toHaveLength(1));
    expect(screen.getByLabelText("Title")).not.toHaveAttribute("readonly");
    expect(screen.getByLabelText("Content")).not.toHaveAttribute("readonly");
    expect(screen.queryByText(HINT)).not.toBeInTheDocument();
  });

  it("leaves them editable when the reach is not sent", async () => {
    const requests = open(null);
    await waitFor(() => expect(requests).toHaveLength(1));
    expect(screen.getByLabelText("Title")).not.toHaveAttribute("readonly");
    expect(screen.queryByText(HINT)).not.toBeInTheDocument();
  });

  it("stays editable while the notice is still loading", () => {
    server.use(
      http.get("*/api/v1/announcements/ANN2", () => new Promise(() => {})),
    );
    withQuery(<AnnouncementEditor editing={NOTICE} onClose={() => {}} />);
    expect(screen.getByLabelText("Title")).not.toHaveAttribute("readonly");
  });

  it("makes no detail request for a new notice", async () => {
    const requests: string[] = [];
    server.use(
      http.get("*/api/v1/announcements/*", () => {
        requests.push("detail");
        return HttpResponse.json(NOTICE);
      }),
    );
    withQuery(<AnnouncementEditor editing={null} onClose={() => {}} />);
    await new Promise((r) => setTimeout(r, 50));
    expect(requests).toHaveLength(0);
    expect(screen.getByLabelText("Title")).not.toHaveAttribute("readonly");
  });
});
