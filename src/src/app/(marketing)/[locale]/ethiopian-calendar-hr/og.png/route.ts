import { ogCardRoute } from "@/components/marketing/og-route";

export const dynamic = "force-static";
export { generateStaticParams } from "@/components/marketing/og-route";
export const GET = ogCardRoute("ethiopian_calendar_hr");
