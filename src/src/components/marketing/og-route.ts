import { AVAILABLE_LOCALES } from "@/lib/i18n/config";
import { renderOgCard } from "./og-card";
import { OG_PAGE_CARDS } from "./og-meta";

/** One build per available locale, like the layout above every page. */
export function generateStaticParams() {
  return AVAILABLE_LOCALES.map((locale) => ({ locale }));
}

/** The GET handler for one page's card; see `OG_PAGE_CARDS`. */
export function ogCardRoute(page: string) {
  return () => renderOgCard(OG_PAGE_CARDS[page]!.headline);
}
