/**
 * Afaan Oromoo layout regression check.
 *
 * Afaan Oromoo is written in Latin letters, so it does not grow taller, but a
 * label is often half as long again as the English: "Pending Approvals" was
 * "Raggaasisa Eegamaa Jiru", and the dashboard card cut it off unseen,
 * because only the Amharic layout was tested. This renders the same routes,
 * the announcement reading panel and the public news pages in Afaan Oromoo and
 * fails when a text element is actually being cut off. What it checks, what
 * it exempts and what it cannot see are described in `layout-suite.ts`, which
 * `amharic-layout.spec.ts` shares.
 *
 *     npx playwright test oromo-layout.spec.ts --project=chromium-desktop
 */
import { declareLayoutSuite } from "./layout-suite";

declareLayoutSuite({
  locale: "om",
  name: "Afaan Oromoo",
  body: "Keeyyata jalqabaa.\n\nKeeyyata lammaffaa, kan tarreen guutummaatti hin agarsiifne.",
});
