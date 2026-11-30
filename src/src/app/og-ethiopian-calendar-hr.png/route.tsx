import { renderOgCard } from "@/components/marketing/og-card";
import { OG_PAGE_CARDS } from "@/components/marketing/og-meta";

/** The social card for one public page; see `OG_PAGE_CARDS`. */
export const dynamic = "force-static";

export function GET() {
  return renderOgCard(OG_PAGE_CARDS.ethiopian_calendar_hr!.headline);
}
