import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { http, HttpResponse } from "msw";
import { toast } from "sonner";
import { server } from "./msw/server";
import type { useAuthHostContext } from "@/lib/auth/use-auth-host-context";
import { NewsArticle } from "@/features/news/components/news-article";
import { ShareStory } from "@/features/news/components/share-story";
import { saveOfflineIdentity } from "@/features/auth/offline-identity";
import { refreshSessionQuietly } from "@/api/client";
import type { MeResponse } from "@/features/auth/api";

/**
 * The public story page offers sharing to everyone and reactions to a reader
 * signed in to the organisation. The anonymous reader must cost nothing: no
 * request, no reaction UI, never a redirect to /login.
 */
type HostCtx = ReturnType<typeof useAuthHostContext>;
const hostContextValue = vi.fn<() => HostCtx>();
vi.mock("@/lib/auth/use-auth-host-context", () => ({
  useAuthHostContext: () => hostContextValue(),
}));
vi.mock("next-themes", () => ({
  useTheme: () => ({ resolvedTheme: "light" }),
}));
vi.mock("next/navigation", () => ({ usePathname: () => "/news/A1" }));
vi.mock("@/lib/hooks/useHydrated", () => ({ useHydrated: () => true }));
vi.mock("@/lib/hooks/useOfflineStatus", () => ({
  useOfflineStatus: () => ({ isOnline: true, isOffline: false }),
}));
vi.mock("sonner", () => ({
  toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() },
}));

function organisation(slug: string): HostCtx {
  return {
    context: "tenant",
    tenantSlug: slug,
    tenantName: "Acme Manufacturing",
    tenantLogoPath: null,
    tenantBrand: null,
    tenantLanding: { background: "brand" },
    tenantSignIn: null,
    tenantDefaultLocale: null,
    tenantBillingOnly: false,
    onLanding: true,
    carryOrganisation: slug,
    tenantRequest: { mode: "entry", slug },
    tenantContextLoading: false,
    tenantLookupError: null,
    tenantFieldVisible: false,
  } as HostCtx;
}

// What GET /auth/tenant-landing/announcements/{id} sends.
const PUBLIC_STORY = {
  public_id: "A1",
  title: "Open day",
  excerpt: "Open day in short.",
  category: null,
  featured: false,
  priority: "normal",
  published_at: "2026-10-12T08:00:00Z",
  cover: null,
  attachments: [],
  body: "Come and see the plant.",
  related: [],
};

// What GET /announcements/{id} sends a signed-in reader.
const SIGNED_IN_STORY = {
  public_id: "A1",
  title: "Open day",
  status: "published",
  allow_reactions: true,
  addressed_to_me: true,
  my_reaction: null,
  reactions: { thanks: 2, helpful: 0, congratulations: 1 },
};

function keepIdentity(subdomain: string) {
  saveOfflineIdentity({
    user: {
      public_id: "U1",
      name: "Sara",
      role: "employee",
      status: "active",
      mfa_enabled: false,
      locale: "en",
      preferences: null,
      email: "sara@example.com",
    },
    permissions: [],
    plan_features: null,
    tenant: {
      public_id: "T1",
      name: "Acme Manufacturing",
      subdomain,
      status: "active",
    },
  } as unknown as MeResponse);
}

function renderArticle() {
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  return render(
    <QueryClientProvider client={client}>
      <NewsArticle routeId="__id__" />
    </QueryClientProvider>,
  );
}

let storyCalls: number;
beforeEach(() => {
  localStorage.clear();
  localStorage.setItem("locale", "en");
  window.history.replaceState(null, "", "/news/A1?org=acme");
  hostContextValue.mockReturnValue(organisation("acme"));
  storyCalls = 0;
  server.use(
    http.get("*/auth/tenant-landing/announcements/A1", () =>
      HttpResponse.json(PUBLIC_STORY),
    ),
  );
});
afterEach(() => {
  vi.clearAllMocks();
  Reflect.deleteProperty(navigator, "share");
});

describe("<ShareStory>", () => {
  it("links every network with the title and address encoded", () => {
    const title = "Open day ዓመታዊ በዓል & more";
    const url = "https://acme.ethr.et/news/A1?org=acme";
    render(<ShareStory title={title} url={url} />);

    const u = encodeURIComponent(url);
    const text = encodeURIComponent(title);
    const link = (name: RegExp) => screen.getByRole("link", { name });
    expect(link(/Telegram/)).toHaveAttribute(
      "href",
      `https://t.me/share/url?url=${u}&text=${text}`,
    );
    expect(link(/WhatsApp/)).toHaveAttribute(
      "href",
      `https://wa.me/?text=${text}%20${u}`,
    );
    expect(link(/Facebook/)).toHaveAttribute(
      "href",
      `https://www.facebook.com/sharer/sharer.php?u=${u}`,
    );
    expect(link(/^X /)).toHaveAttribute(
      "href",
      `https://twitter.com/intent/tweet?url=${u}&text=${text}`,
    );
    expect(link(/LinkedIn/)).toHaveAttribute(
      "href",
      `https://www.linkedin.com/sharing/share-offsite/?url=${u}`,
    );
    for (const a of screen.getAllByRole("link")) {
      expect(a).toHaveAttribute("target", "_blank");
      expect(a).toHaveAttribute("rel", "noopener noreferrer");
    }
    // The spoken name starts with the visible one (WCAG 2.5.3).
    expect(screen.getByRole("link", { name: /Telegram/ })).toHaveAccessibleName(
      "Telegram (opens in a new tab)",
    );
  });

  it("copies the link and says so, or says it could not", async () => {
    const user = userEvent.setup();
    render(<ShareStory title="Open day" url="https://acme.ethr.et/news/A1" />);

    const writeText = vi
      .spyOn(navigator.clipboard, "writeText")
      .mockResolvedValue();
    await user.click(screen.getByRole("button", { name: "Copy link" }));
    expect(writeText).toHaveBeenCalledWith("https://acme.ethr.et/news/A1");
    expect(toast.success).toHaveBeenCalledWith("Link copied");

    writeText.mockRejectedValue(new Error("denied"));
    await user.click(screen.getByRole("button", { name: "Copy link" }));
    await waitFor(() => expect(toast.error).toHaveBeenCalled());
  });

  it("offers the system Share button only where the browser has one", async () => {
    const view = render(<ShareStory title="Open day" url="https://x.test/a" />);
    expect(screen.queryByRole("button", { name: "Share" })).toBeNull();
    view.unmount();

    const share = vi.fn().mockResolvedValue(undefined);
    Object.defineProperty(navigator, "share", {
      value: share,
      configurable: true,
    });
    render(<ShareStory title="Open day" url="https://x.test/a" />);
    await userEvent.click(await screen.findByRole("button", { name: "Share" }));
    expect(share).toHaveBeenCalledWith({
      title: "Open day",
      url: "https://x.test/a",
    });
  });
});

describe("the public story page", () => {
  it("shares for everyone, and asks nothing of an anonymous reader", async () => {
    server.use(
      http.get("*/api/v1/announcements/A1", () => {
        storyCalls += 1;
        return new HttpResponse(null, { status: 401 });
      }),
      http.post("*/api/v1/auth/refresh", () => {
        storyCalls += 1;
        return new HttpResponse(null, { status: 401 });
      }),
    );
    const before = window.location.href;
    renderArticle();

    await screen.findByRole("heading", { level: 1, name: "Open day" });
    const group = await screen.findByRole("group", {
      name: "Share this story",
    });
    expect(group).toBeInTheDocument();
    expect(screen.getByRole("link", { name: /Telegram/ })).toHaveAttribute(
      "href",
      expect.stringContaining(
        encodeURIComponent(`${window.location.origin}/news/A1?org=acme`),
      ),
    );
    // Let any stray request happen before asserting there was none.
    await new Promise((r) => setTimeout(r, 50));
    expect(storyCalls).toBe(0);
    expect(screen.queryByRole("button", { name: /Thanks/ })).toBeNull();
    expect(window.location.href).toBe(before);
  });

  it("does not ask for a reader kept for another organisation", async () => {
    keepIdentity("globex");
    server.use(
      http.get("*/api/v1/announcements/A1", () => {
        storyCalls += 1;
        return HttpResponse.json(SIGNED_IN_STORY);
      }),
    );
    renderArticle();

    await screen.findByRole("group", { name: "Share this story" });
    await new Promise((r) => setTimeout(r, 50));
    expect(storyCalls).toBe(0);
    expect(screen.queryByRole("button", { name: /Thanks/ })).toBeNull();
  });

  it("shows the reactions to a signed-in reader the story is addressed to, and saves one", async () => {
    keepIdentity("acme");
    let sent: unknown = null;
    server.use(
      http.get("*/api/v1/announcements/A1", () =>
        HttpResponse.json(SIGNED_IN_STORY),
      ),
      http.put("*/api/v1/announcements/A1/reaction", async ({ request }) => {
        sent = await request.json();
        return HttpResponse.json({
          my_reaction: "helpful",
          reactions: { thanks: 2, helpful: 1, congratulations: 1 },
        });
      }),
    );
    const user = userEvent.setup();
    renderArticle();

    const thanks = await screen.findByRole("button", { name: /Thanks/ });
    expect(thanks).toHaveTextContent("2");
    await user.click(screen.getByRole("button", { name: /Helpful/ }));
    await waitFor(() => expect(sent).toEqual({ reaction: "helpful" }));
    await waitFor(() =>
      expect(screen.getByRole("button", { name: /Helpful/ })).toHaveAttribute(
        "aria-pressed",
        "true",
      ),
    );
    expect(screen.getByRole("button", { name: /Helpful/ })).toHaveTextContent(
      "1",
    );
  });

  it("shows nothing, and goes nowhere, when the session cannot be renewed", async () => {
    keepIdentity("acme");
    server.use(
      http.get("*/api/v1/announcements/A1", () => {
        storyCalls += 1;
        return new HttpResponse(null, { status: 401 });
      }),
      http.post(
        "*/api/v1/auth/refresh",
        () => new HttpResponse(null, { status: 401 }),
      ),
    );
    const before = window.location.href;
    renderArticle();

    await screen.findByRole("group", { name: "Share this story" });
    await waitFor(() => expect(storyCalls).toBe(1));
    await new Promise((r) => setTimeout(r, 50));
    expect(screen.queryByRole("button", { name: /Thanks/ })).toBeNull();
    expect(window.location.href).toBe(before);
    // The kept identity is not cleared by a quiet failure.
    expect(localStorage.getItem("ethr.offline-identity")).not.toBeNull();
    expect(toast.error).not.toHaveBeenCalled();
  });

  it("renews a lapsed session once and then shows the reactions", async () => {
    keepIdentity("acme");
    let refreshed = false;
    const seen: Array<number> = [];
    server.use(
      http.get("*/api/v1/announcements/A1", () => {
        if (!refreshed) {
          seen.push(401);
          return new HttpResponse(null, { status: 401 });
        }
        seen.push(200);
        return HttpResponse.json(SIGNED_IN_STORY);
      }),
      http.post("*/api/v1/auth/refresh", () => {
        refreshed = true;
        return HttpResponse.json({});
      }),
    );
    renderArticle();

    expect(
      await screen.findByRole("button", { name: /Congratulations/ }),
    ).toHaveTextContent("1");
    expect(seen).toEqual([401, 200]);
  });
});

describe("refreshSessionQuietly", () => {
  it("shares one refresh between concurrent callers", async () => {
    let posts = 0;
    server.use(
      http.post("*/api/v1/auth/refresh", async () => {
        posts += 1;
        await new Promise((r) => setTimeout(r, 30));
        return HttpResponse.json({});
      }),
    );

    const results = await Promise.all([
      refreshSessionQuietly(),
      refreshSessionQuietly(),
      refreshSessionQuietly(),
    ]);

    expect(results).toEqual([true, true, true]);
    expect(posts).toBe(1);
  });

  it("answers false on failure and touches nothing", async () => {
    keepIdentity("acme");
    server.use(
      http.post(
        "*/api/v1/auth/refresh",
        () => new HttpResponse(null, { status: 401 }),
      ),
    );
    expect(await refreshSessionQuietly()).toBe(false);
    expect(localStorage.getItem("ethr.offline-identity")).not.toBeNull();
  });
});
