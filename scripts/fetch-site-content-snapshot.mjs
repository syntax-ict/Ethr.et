#!/usr/bin/env node
/**
 * Regenerate the public site's build-time site-content snapshot.
 *
 *   node scripts/fetch-site-content-snapshot.mjs [--api https://www.ethr.et]
 *
 * WHY THIS EXISTS. `/en`, `/am` and `/om` are prerendered static routes, and
 * `useSiteContent()` used to return nothing until hydration plus a fetch of
 * `GET /api/v1/site-content`. So the exported HTML carried no metrics band, no
 * hero badge, no testimonial and no contact details (web interface guidelines
 * review, 2026-11-18, W-11). `src/src/lib/marketing/site-content-snapshot.json`
 * is the seed the hook starts from; the live answer replaces it after hydration.
 *
 * WHY IT IS NOT PART OF `next build`. CI has no Laravel process; a build-time
 * fetch would make the frontend build depend on the backend being up. The
 * snapshot is committed and refreshed deliberately, with the other two
 * (`docs/deployment/PLESK-GO-LIVE.md`, "Every release after this", step 0).
 *
 * The schema below is `SiteContentResource`, a whitelist: the endpoint is
 * unauthenticated and `platform_settings` also holds the bank account every
 * tenant pays into. A field the API starts sending that is not listed here
 * fails the run; a field listed here that the API stops sending is written as
 * null.
 */

import path from "node:path";
import { fileURLToPath } from "node:url";
import {
  apiBase,
  fetchJson,
  makeFail,
  project,
  writeIfChanged,
} from "./lib/snapshot-writer.mjs";

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const OUT = path.join(
  ROOT,
  "src/src/lib/marketing/site-content-snapshot.json",
);

const SITE_CONTENT = {
  fields: [
    "platform_name",
    "platform_name_am",
    "platform_name_om",
    "tagline",
    "tagline_am",
    "tagline_om",
    "logo_url",
    "contact_email",
    "contact_phone",
    "office_address",
    "office_address_am",
    "office_address_om",
    "social_linkedin",
    "social_x",
    "social_facebook",
    "metric_organisations",
    "metric_employees",
    "metric_uptime_note",
    "metric_uptime_note_am",
    "metric_uptime_note_om",
    "testimonial_quote",
    "testimonial_quote_am",
    "testimonial_quote_om",
    "testimonial_author",
    "testimonial_role",
    "testimonial_role_am",
    "testimonial_role_om",
    "testimonial_organisation",
    "product_mark_enabled",
    "product_mark_label",
    "product_mark_label_am",
    "product_mark_label_om",
    "product_mark_url",
  ],
};

const fail = makeFail("fetch-site-content-snapshot");
const API = apiBase();
const url = `${API}/api/v1/site-content`;

const payload = await fetchJson(url, fail);
if (!payload || typeof payload.data !== "object" || payload.data === null) {
  fail(
    `${url} did not return { data: {...} }: got ${JSON.stringify(payload).slice(0, 120)}`,
  );
}

const content = project(payload.data, SITE_CONTENT, fail, "site-content");

// `product_mark_enabled` is a boolean, not a nullable text: `project` turns a
// missing field into null, and null here would read as "off" to no one.
if (typeof content.product_mark_enabled !== "boolean") content.product_mark_enabled = true;

if (
  writeIfChanged(
    OUT,
    url,
    content,
    "fetch-site-content-snapshot",
    "site content",
  )
) {
  console.log(
    `fetch-site-content-snapshot: wrote ${path.relative(ROOT, OUT)}`,
  );
}
