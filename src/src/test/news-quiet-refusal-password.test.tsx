import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { render, screen, waitFor } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { http, HttpResponse } from "msw";
import { server } from "./msw/server";
import type { useAuthHostContext } from "@/lib/auth/use-auth-host-context";
import { NewsArticle } from "@/features/news/components/news-article";
import { saveOfflineIdentity } from "@/features/auth/offline-identity";
import type { MeResponse } from "@/features/auth/api";

/**
 * One refusal per file: `client.ts` remembers that it has already sent the
 * reader to enrol (`redirectingToEnrolment`), so cases sharing a module
 * registry would hide each other. A file has its own.
 *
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

describe("a quiet story request refused for a starting password", () => {
  let assign: ReturnType<typeof vi.fn>;
  const original = window.location;
  beforeEach(() => {
    assign = vi.fn();
    Object.defineProperty(window, "location", {
      configurable: true,
      value: { ...original, assign, pathname: "/news/A1" },
    });
  });
  afterEach(() => {
    Object.defineProperty(window, "location", {
      configurable: true,
      value: original,
    });
  });

  const problem = (type: string) =>
    HttpResponse.json(
      { type, title: "Refused", status: 403 },
      { status: 403, headers: { "Content-Type": "application/problem+json" } },
    );

  it("never moves the reader off a public story", async () => {
    keepIdentity("acme");
    server.use(
      http.get("*/api/v1/announcements/A1", () => {
        storyCalls += 1;
        return problem("https://ethr.et/errors/password-change-required");
      }),
    );
    renderArticle();

    await screen.findByRole("group", { name: "Share this story" });
    await waitFor(() => expect(storyCalls).toBe(1));
    await new Promise((r) => setTimeout(r, 50));
    expect(screen.queryByRole("button", { name: /Thanks/ })).toBeNull();
    expect(assign).not.toHaveBeenCalled();
  });
});
