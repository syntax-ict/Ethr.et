/**
 * Amharic layout regression check.
 *
 * Ethiopic renders taller and, word for word, usually wider than the English
 * it replaces. This renders the text-dense routes, the announcement reading
 * panel and the public news pages in Amharic and fails when a text element is
 * actually being cut off. What it checks, what it exempts and what it cannot
 * see are described in `layout-suite.ts`, which `oromo-layout.spec.ts` shares.
 *
 *     npx playwright test amharic-layout.spec.ts --project=chromium-desktop
 */
import { declareLayoutSuite } from "./layout-suite";

declareLayoutSuite({
  locale: "am",
  name: "Amharic",
  body: "የመጀመሪያው አንቀጽ።\n\nሁለተኛው አንቀጽ፣ ዝርዝሩ ሙሉ በሙሉ የማያሳየው።",
});
