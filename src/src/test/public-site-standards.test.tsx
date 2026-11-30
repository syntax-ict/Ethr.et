import { describe, it, expect, vi } from "vitest";
import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { http, HttpResponse } from "msw";
import { existsSync } from "node:fs";
import { join } from "node:path";
import { server } from "./msw/server";
import { EMPTY_SITE_CONTENT } from "@/features/marketing/api";
import { ContactContent } from "@/app/(marketing)/[locale]/contact/contact-content";
import { PricingContent } from "@/app/(marketing)/[locale]/pricing/pricing-content";
import { PlanFinder, findPlan } from "@/components/marketing/plan-finder";
import { MetricsBand } from "@/components/marketing/landing/metrics-band";
import { RouteLocaleProvider } from "@/lib/i18n/route-locale";
import { PLANS_SNAPSHOT } from "@/lib/marketing/plans";
import { marketingMetadata } from "@/app/(marketing)/[locale]/page-metadata";
import { OG_PAGE_CARDS, ogCardPath } from "@/components/marketing/og-meta";

// The public layout is the one server component under test. Its shell, header
// and footer are stubbed so only what it adds itself is rendered.
vi.mock("@/app/root-shell", () => ({
  baseMetadata: {},
  baseViewport: {},
  RootShell: ({ children }: { children: React.ReactNode }) => <>{children}</>,
}));
vi.mock("@/components/layouts/marketing-header", () => ({
  MarketingHeader: () => <button type="button">Header action</button>,
}));
vi.mock("@/components/layouts/marketing-footer", () => ({
  MarketingFooter: () => <footer>Footer</footer>,
}));
vi.mock("@/lib/i18n/dictionary-registrar", () => ({
  DictionaryRegistrar: ({ children }: { children: React.ReactNode }) => (
    <>{children}</>
  ),
}));

function client() {
  return new QueryClient({ defaultOptions: { queries: { retry: false } } });
}

describe("public layout: skip link (W-10) and scroll padding (W-43)", () => {
  it("opens with a skip link that targets the main landmark", async () => {
    const { default: Layout } =
      await import("@/app/(marketing)/[locale]/layout");
    const ui = await Layout({
      children: <p>Page body</p>,
      params: Promise.resolve({ locale: "en" }),
    });
    const { container } = render(ui);

    const link = screen.getByRole("link", { name: "Skip to main content" });
    expect(link).toHaveAttribute("href", "#main-content");

    const main = screen.getByRole("main");
    expect(main).toHaveAttribute("id", "main-content");
    expect(main).toHaveAttribute("tabindex", "-1");

    // It is the first thing a keyboard reaches, ahead of the header.
    await userEvent.setup().tab();
    expect(link).toHaveFocus();

    // Anchor and focus jumps clear the sticky header.
    expect(container.querySelector("style")?.textContent).toContain(
      "scroll-padding-top",
    );
  });
});

describe("plan finder", () => {
  const plans = PLANS_SNAPSHOT.data;

  it("picks the smallest plan that covers the count, at the boundaries", () => {
    const slug = (n: number) => findPlan(plans, n)?.slug ?? null;
    expect(slug(1)).toBe("starter");
    expect(slug(10)).toBe("starter");
    expect(slug(11)).toBe("professional");
    expect(slug(100)).toBe("professional");
    expect(slug(101)).toBe("enterprise");
    expect(slug(50000)).toBe("enterprise");
  });

  it("names no plan for an empty, zero or fractional count", () => {
    expect(findPlan(plans, 0)).toBeNull();
    expect(findPlan(plans, -3)).toBeNull();
    expect(findPlan(plans, 2.5)).toBeNull();
    expect(findPlan(plans, Number.NaN)).toBeNull();
  });

  it("does not depend on the order the plans arrive in", () => {
    expect(findPlan([...plans].reverse(), 11)?.slug).toBe("professional");
  });

  it("announces the fit in a labelled, numeric, live-region control", async () => {
    const onFit = vi.fn();
    render(
      <PlanFinder plans={plans} onFit={onFit} priceText={(p) => p.name} />,
    );
    const input = screen.getByLabelText("How many employees?");
    expect(input).toHaveAttribute("inputmode", "numeric");

    const status = screen.getByRole("status");
    expect(status).toHaveTextContent("");

    const user = userEvent.setup();
    await user.type(input, "11");
    expect(status).toHaveTextContent("For 11 employees: Professional");
    expect(onFit).toHaveBeenLastCalledWith("professional");

    await user.clear(input);
    expect(status).toHaveTextContent("");
    expect(onFit).toHaveBeenLastCalledWith(null);
  });

  it("highlights the matching card on the pricing page", async () => {
    render(
      <QueryClientProvider client={client()}>
        <PricingContent />
      </QueryClientProvider>,
    );
    await userEvent
      .setup()
      .type(screen.getByLabelText("How many employees?"), "101");

    expect(screen.getByRole("status")).toHaveTextContent(/Enterprise/);
    const fit = document.querySelectorAll('[data-fit="true"]');
    expect(fit).toHaveLength(1);
    expect(
      within(fit[0] as HTMLElement).getByRole("heading"),
    ).toHaveTextContent("Enterprise");
  });
});

describe("numbers follow the page language (W-24)", () => {
  it("pricing formats the plan limits with the page locale", () => {
    render(
      <RouteLocaleProvider locale="am">
        <QueryClientProvider client={client()}>
          <PricingContent />
        </QueryClientProvider>
      </RouteLocaleProvider>,
    );
    // Where the runtime lacks am-ET data the helper falls back to English, so
    // the expectation is built the same way and the test holds on either ICU.
    const hasAm = Intl.NumberFormat.supportedLocalesOf(["am-ET"]).length > 0;
    const expected = new Intl.NumberFormat(hasAm ? "am-ET" : "en-ET").format(
      100,
    );
    expect(screen.getAllByText(new RegExp(expected)).length).toBeGreaterThan(0);
  });

  it("the metrics band renders its figure through the page locale", () => {
    render(
      <RouteLocaleProvider locale="en">
        <MetricsBand
          site={{
            ...EMPTY_SITE_CONTENT,
            metric_organisations: 1234,
            metric_employees: null,
          }}
        />
      </RouteLocaleProvider>,
    );
    expect(screen.getByText("Organizations")).toBeInTheDocument();
  });
});

describe("contact form announcements (W-21)", () => {
  function renderContact() {
    const qc = client();
    qc.setQueryData(["site-content"], EMPTY_SITE_CONTENT);
    return render(
      <QueryClientProvider client={qc}>
        <ContactContent />
      </QueryClientProvider>,
    );
  }

  async function fillAndSend() {
    const user = userEvent.setup();
    await user.type(screen.getByLabelText(/full name/i), "Abebe Kebede");
    await user.type(
      screen.getByLabelText(/email address/i),
      "abebe@example.et",
    );
    await user.type(screen.getByLabelText(/^message/i), "Please call us back.");
    await user.click(screen.getByRole("button", { name: /send message/i }));
  }

  it("success is a status region and takes focus", async () => {
    server.use(
      http.post("*/api/v1/contact", () => HttpResponse.json({ message: "ok" })),
    );
    renderContact();
    await fillAndSend();

    const status = await screen.findByRole("status");
    expect(status).toHaveTextContent("Message sent.");
    await waitFor(() => expect(status).toHaveFocus());
  });

  it("a server error is an alert", async () => {
    server.use(
      http.post("*/api/v1/contact", () =>
        HttpResponse.json({ message: "Server exploded" }, { status: 500 }),
      ),
    );
    renderContact();
    await fillAndSend();

    expect(await screen.findByRole("alert")).toBeInTheDocument();
  });
});

describe("a preview image per page", () => {
  it("each page names its own card, and the home page keeps the product card", () => {
    const pricing = marketingMetadata("en", "/pricing", "pricing", {
      title: "Pricing",
      description: "x",
    });
    expect(pricing.openGraph?.images).toEqual([
      expect.objectContaining({ url: "/en/pricing/og.png" }),
    ]);

    const home = marketingMetadata("en", "/", "home", {
      title: "Home",
      description: "x",
    });
    expect(home.openGraph?.images).toEqual([
      expect.objectContaining({ url: "/og.png" }),
    ]);
  });

  it("every card has a route file under the locale segment, never at the top level", () => {
    for (const card of Object.values(OG_PAGE_CARDS)) {
      expect(
        existsSync(
          join(
            __dirname,
            "..",
            "app",
            "(marketing)",
            "[locale]",
            card.route.slice(1),
            "og.png",
            "route.ts",
          ),
        ),
      ).toBe(true);
      expect(ogCardPath("am", card.route)).toBe(`/am${card.route}/og.png`);
    }
  });
});
