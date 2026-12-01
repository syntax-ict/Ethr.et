import type { Metadata, Viewport } from "next";
import { Inter, Manrope, Noto_Sans_Ethiopic } from "next/font/google";
import "@/styles/globals.css";
import { Providers } from "./providers";
import { RouteLocaleProvider } from "@/lib/i18n/route-locale";
import { SITE_URL } from "@/lib/site-url";
import { IS_STATIC_EXPORT } from "@/lib/build-target";
import { FRAME_GUARD_SCRIPT, STATIC_EXPORT_CSP } from "@/lib/static-page-guard";

const inter = Inter({
  subsets: ["latin"],
  variable: "--font-inter",
});

/**
 * The Ethiopic face, actually shipped rather than merely named.
 *
 * `globals.css` already listed "Noto Sans Ethiopic" in `--font-sans`, but as a
 * *local* family name — so it applied only to a visitor who happened to have it
 * installed. Windows and macOS do not, which is the majority of the audience
 * for a site whose default language is Amharic: the text fell through to a
 * generic sans, and on a machine with no Ethiopic face at all it rendered as
 * tofu boxes.
 *
 * Self-hosted by `next/font`, so no request reaches Google at runtime — which
 * also keeps the privacy page's "no data leaves the country" claim true.
 *
 * `preload: false` is the load-bearing option, and it is measured rather than
 * cautious. The Ethiopic subset is **198 KB** against Inter's 48 KB — it covers
 * a syllabary of several hundred glyphs — and `next/font` preloads by default,
 * which emits a `<link rel="preload">` on every page and so fetches it eagerly
 * on `/en/*` and on all 64 dashboard routes, where not one Ethiopic glyph is
 * painted. Without the preload the generated `@font-face` still carries the
 * subset's `unicode-range` (U+1200–137F and the Ethiopic extensions), and a
 * browser requests a face only when a glyph in that range is laid out: English
 * pages never fetch it at all, and Amharic pages fetch it as soon as the
 * stylesheet is parsed. `display: "swap"` covers the gap on those, which is the
 * right side of the trade — a brief fallback on the Amharic pages costs less
 * than 198 KB on every page that has no use for it, on the mobile networks this
 * product is actually used over.
 *
 * The swap gap is covered by the `ETHR Ethiopic Fallback` faces in
 * `globals.css`, which size a local Ebrima to Noto's width so the page does not
 * reflow when the font arrives. Preload stays off on purpose even for Amharic
 * pages: with `display: swap` the text paints at once in the fallback, so a
 * preload would not bring the first paint forward, and one layout module serves
 * all three languages, so `next/font` cannot preload for `/am` alone.
 */
const notoEthiopic = Noto_Sans_Ethiopic({
  subsets: ["ethiopic"],
  variable: "--font-noto-ethiopic",
  display: "swap",
  preload: false,
});

/**
 * The display face for headings and dashboard figures. Not preloaded, for the
 * same reason as the Ethiopic face: a page with no Latin heading never fetches
 * it, and `display: "swap"` covers the gap.
 */
const manrope = Manrope({
  subsets: ["latin"],
  variable: "--font-manrope",
  display: "swap",
  preload: false,
});

/**
 * Everything the old single root layout put in `<head>`, minus the parts a
 * locale changes.
 *
 * There are now several root layouts (see `RootShell` below) and each exports
 * its own `metadata`. Spreading this object rather than restating it is what
 * keeps `metadataBase`, the icons and the manifest identical across all of
 * them — the failure mode being a tree that quietly loses its favicon or, worse,
 * emits relative `og:image` URLs that every chat preview resolves against its
 * own origin.
 */
export const baseMetadata: Metadata = {
  // Absolute URLs for Open Graph and canonical links. Without this Next emits
  // relative og:url and og:image values, which every social and chat preview
  // resolves against its own origin — so a shared link renders a broken card.
  metadataBase: new URL(SITE_URL),
  title: {
    template: "%s | ETHR",
    default: "ETHR | HR and Payroll Software for Ethiopia",
  },
  description:
    "HR, payroll, attendance and leave software for Ethiopian organizations, with Ethiopian income tax, pension and the Ethiopian calendar built in.",
  icons: {
    icon: [
      { url: "/favicon.ico", sizes: "any" },
      { url: "/app-icons/favicon.svg", type: "image/svg+xml" },
    ],
    apple: "/app-icons/apple-touch-icon.png",
  },
  manifest: "/manifest.json",
  appleWebApp: {
    capable: true,
    statusBarStyle: "default",
    title: "ETHR",
  },
};

/**
 * Shared by every root layout, like `baseMetadata`. `themeColor` colours the
 * browser chrome and the installed app's status bar to match the product
 * instead of the default white; `viewportFit: "cover"` lets the installed
 * app draw under a phone's notch, with the safe-area insets applied by the
 * mobile bottom bar.
 */
export const baseViewport: Viewport = {
  width: "device-width",
  initialScale: 1,
  viewportFit: "cover",
  themeColor: [
    { media: "(prefers-color-scheme: light)", color: "#ffffff" },
    { media: "(prefers-color-scheme: dark)", color: "#0f172a" },
  ],
};

/**
 * The `<html>`/`<body>` shell, shared by every root layout.
 *
 * `app/layout.tsx` is gone, and that is the point. A root layout is the only
 * place `<html lang>` can be set, and a file at `app/layout.tsx` sits above
 * every dynamic segment — so it can never know which locale the URL asked for.
 * That is why the prerendered `/pricing` declared `lang="am"` no matter who
 * requested it. Next's answer is multiple root layouts: remove the file, and
 * let the topmost layout of each top-level segment be a root of its own.
 *
 * So `(marketing)/[locale]/layout.tsx` is a root layout that reads `locale`
 * from the URL, while `(root)`, `(auth)`, `(dashboard)`, `kiosk` and `offline`
 * are roots that render `DEFAULT_LOCALE`. None of their URLs changed: route
 * groups are erased from the path.
 *
 * `routeLocale` is passed only by the locale-prefixed tree. Where it is set the
 * language is a fact about the request and `useT` uses it directly; where it is
 * absent `useT` keeps reading the stored preference, which is the only signal
 * the dashboard has.
 */
export function RootShell({
  lang,
  routeLocale,
  children,
}: Readonly<{
  lang: string;
  routeLocale?: string;
  children: React.ReactNode;
}>) {
  const tree = <Providers>{children}</Providers>;

  // The font variables go on <html>, not <body>. `--font-sans` is a theme
  // variable declared on :root as `var(--font-inter), var(--font-noto-ethiopic),
  // …`, and a custom property resolves its var() references where it is
  // declared. With the variables on <body>, both were undefined at :root, the
  // whole of `--font-sans` was invalid there, `.font-sans` fell back to
  // inheritance, and every page rendered in Tailwind's preflight system stack:
  // Inter was preloaded and never used, and the Ethiopic face was never
  // requested (measured 2026-10-04 — every FontFace `unloaded`).
  return (
    <html
      lang={lang}
      className={`${inter.variable} ${manrope.variable} ${notoEthiopic.variable}`}
      suppressHydrationWarning
    >
      {IS_STATIC_EXPORT && (
        <head>
          <meta
            httpEquiv="Content-Security-Policy"
            content={STATIC_EXPORT_CSP}
          />
          <script dangerouslySetInnerHTML={{ __html: FRAME_GUARD_SCRIPT }} />
        </head>
      )}
      <body className="font-sans">
        {routeLocale ? (
          <RouteLocaleProvider locale={routeLocale}>{tree}</RouteLocaleProvider>
        ) : (
          tree
        )}
      </body>
    </html>
  );
}
