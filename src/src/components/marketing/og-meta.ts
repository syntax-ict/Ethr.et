/**
 * Where the social card lives, and how big it is.
 *
 * Separate from `og-card.tsx` because that module imports `next/og`, and these
 * three values are read by `generateMetadata` on every public page — importing
 * them from the card would pull the whole image runtime into the metadata path
 * for no reason.
 *
 * A fixed URL rather than Next's `opengraph-image.tsx` file convention, and the
 * reason is measured rather than stylistic. A file-convention image attaches to
 * the metadata of the segment it sits in and to children that do **not** declare
 * `openGraph` themselves — and every public page here declares one, because each
 * needs its own title and description in its own language. Confirmed against a
 * build: with `opengraph-image.tsx` in `(marketing)/[locale]`, `/en` carried an
 * `og:image` and `/en/pricing` carried none. The alternative was one copy of the
 * file in all eight segments; a single route the pages name explicitly is the
 * smaller thing to keep correct.
 */
export const OG_IMAGE_PATH = "/og.png";
export const OG_IMAGE_ALT = "ETHR: Ethiopian Workforce Operating System";
export const OG_IMAGE_SIZE = { width: 1200, height: 630 };

/**
 * One card per public page, so a link shared on Telegram or LinkedIn names the
 * page and not only the product.
 *
 * Each page has a route handler beside it, `[locale]/<page>/og.png/route.ts`,
 * written out at build time like `app/og.png`, so the card is served at
 * `/<locale>/<page>/og.png`. It sits under the locale segment on purpose: a new
 * top-level entry in `app/` would have to be a reserved name, because
 * `ethr.et/{slug}` shares that namespace with an organisation's slug.
 *
 * The headline is English on every locale: the card is drawn at build time with
 * the default font set, which has no Ethiopic (see `og-card.tsx`). The home page
 * keeps the product card at `OG_IMAGE_PATH`.
 */
export const OG_PAGE_CARDS: Record<
  string,
  { route: string; headline: string }
> = {
  features: { route: "/features", headline: "Features" },
  pricing: { route: "/pricing", headline: "Pricing" },
  contact: { route: "/contact", headline: "Contact us" },
  faq: {
    route: "/faq",
    headline: "Frequently asked questions",
  },
  privacy: { route: "/privacy", headline: "Privacy policy" },
  terms: { route: "/terms", headline: "Terms of service" },
  attendance_system: {
    route: "/attendance-system",
    headline: "Attendance system for Ethiopia",
  },
  leave_management: {
    route: "/leave-management",
    headline: "Leave management for Ethiopia",
  },
  payroll_software: {
    route: "/payroll-software",
    headline: "Payroll software for Ethiopia",
  },
  ethiopian_calendar_hr: {
    route: "/ethiopian-calendar-hr",
    headline: "HR with the Ethiopian calendar",
  },
};

export function ogCardPath(locale: string, route: string): string {
  return `/${locale}${route}/og.png`;
}
