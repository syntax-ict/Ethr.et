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
 * Each is a static route handler of its own (`app/og-<page>.png/route.tsx`),
 * written out at build time like `og.png`. Two choices follow from the static
 * export. There is no dynamic `[page]` handler, because a path such as
 * `/og/pricing.png` would add a top-level `og` segment that a tenant slug could
 * collide with, and a param ending in `.png` is not something to trust without
 * a build to read. And the headline is English on every locale: the card is
 * drawn at build time with the default font set, which has no Ethiopic, so an
 * Amharic headline would render as boxes (see `og-card.tsx`).
 *
 * The home page keeps the product card at `OG_IMAGE_PATH`.
 */
export const OG_PAGE_CARDS: Record<string, { path: string; headline: string }> =
  {
    features: { path: "/og-features.png", headline: "Features" },
    pricing: { path: "/og-pricing.png", headline: "Pricing" },
    contact: { path: "/og-contact.png", headline: "Contact us" },
    faq: {
      path: "/og-faq.png",
      headline: "Frequently asked questions",
    },
    privacy: { path: "/og-privacy.png", headline: "Privacy policy" },
    terms: { path: "/og-terms.png", headline: "Terms of service" },
    attendance_system: {
      path: "/og-attendance-system.png",
      headline: "Attendance system for Ethiopia",
    },
    leave_management: {
      path: "/og-leave-management.png",
      headline: "Leave management for Ethiopia",
    },
    payroll_software: {
      path: "/og-payroll-software.png",
      headline: "Payroll software for Ethiopia",
    },
    ethiopian_calendar_hr: {
      path: "/og-ethiopian-calendar-hr.png",
      headline: "HR with the Ethiopian calendar",
    },
  };
