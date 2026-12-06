/**
 * The layout regression check that `amharic-layout.spec.ts` and
 * `oromo-layout.spec.ts` share.
 *
 * Key parity between the languages is verified elsewhere and says nothing
 * about *layout*: a translation is usually longer than the English it
 * replaces, and Ethiopic also renders taller and wider. A button sized to
 * "Save" or a card label sized to "Pending Approvals" can clip its translated
 * label without any test noticing, because the string is present and correct.
 * It just isn't visible.
 *
 * This renders each route in the language and fails when a text element is
 * actually being cut off: `scrollWidth` exceeds `clientWidth` on an element
 * whose computed style clips (`overflow: hidden` or `text-overflow: ellipsis`).
 *
 * What this does NOT check is whether the translation is any good. That still
 * needs a reader. What it does is separate "the layout is broken", which a
 * machine can see, from "the wording is wrong", which it cannot.
 */
import { test, expect, type Page } from "@playwright/test";
import { api, publicNewsPath, publishPublicStory } from "./helpers";

export interface LayoutLanguage {
  /** The interface language, as `localStorage.locale` and `<html lang>` hold it. */
  locale: "am" | "om";
  /** How the language is named in test titles and failure messages. */
  name: string;
  /** Two paragraphs in the language, for the story the suite publishes. */
  body: string;
}

interface Route {
  path: string;
  role: "admin" | "hr" | "employee";
}

/** Text-dense routes: labels, table headers, buttons, chips. */
const ROUTES: Route[] = [
  { path: "/login", role: "admin" },
  { path: "/dashboard", role: "admin" },
  { path: "/employees", role: "admin" },
  { path: "/employees/new", role: "admin" },
  { path: "/attendance", role: "admin" },
  { path: "/settings/attendance", role: "admin" },
  { path: "/leave", role: "employee" },
  { path: "/payroll", role: "admin" },
  { path: "/approvals", role: "hr" },
  { path: "/settings", role: "admin" },
  { path: "/settings/roles", role: "admin" },
  { path: "/organization", role: "admin" },
  { path: "/billing", role: "admin" },
  { path: "/profile", role: "employee" },
  { path: "/announcements", role: "hr" },
];

/** Narrow enough to expose clipping, wide enough to be a real target. */
const VIEWPORTS = [
  { name: "mobile", width: 375, height: 812 },
  { name: "desktop", width: 1280, height: 900 },
] as const;

interface Clipped {
  text: string;
  scrollWidth: number;
  clientWidth: number;
  selector: string;
}

async function findClippedText(page: Page): Promise<Clipped[]> {
  return page.evaluate(() => {
    const results: Clipped[] = [];

    document.querySelectorAll<HTMLElement>("*").forEach((el) => {
      // Leaf text only: a clipped parent is usually reported by its child, and
      // reporting both buries the actual element in duplicates.
      if (el.children.length > 0) return;

      const text = (el.textContent ?? "").trim();
      if (!text) return;

      const style = getComputedStyle(el);

      // Visually-hidden helpers (`sr-only`) are *deliberately* clipped to 1px:
      // that is how they stay available to screen readers without occupying
      // space. They are the single biggest source of false positives here.
      const isVisuallyHidden =
        el.clientWidth <= 1 ||
        el.clientHeight <= 1 ||
        style.clip === "rect(0px, 0px, 0px, 0px)" ||
        style.clipPath === "inset(50%)";
      if (isVisuallyHidden) return;

      if (style.visibility === "hidden" || style.display === "none") return;

      const clips =
        style.textOverflow === "ellipsis" ||
        style.overflow === "hidden" ||
        style.overflowX === "hidden";
      if (!clips) return;

      // Deliberate truncation of *data* (a long department name in a tree row)
      // is legitimate as long as the full value stays reachable. A `title`
      // makes it so. Note this is about sighted users only: CSS truncation
      // does not alter the accessible text, so assistive tech already reads
      // the whole string either way.
      //
      // This exemption is for display text, not for controls: an interactive
      // element named only by `title` is still a defect (see UX_PHASE_04.md
      // P4-02), and those are caught by the axe run in `ux-audit.spec.ts`.
      const isRecoverable =
        el.hasAttribute("title") ||
        el.closest("[title]") !== null ||
        el.hasAttribute("aria-label");
      if (isRecoverable) return;

      // 1px of slack absorbs sub-pixel rounding, which otherwise reports every
      // fractional-width element in the page.
      if (el.scrollWidth <= el.clientWidth + 1) return;

      const selector =
        el.tagName.toLowerCase() +
        (el.className
          ? `.${String(el.className).split(/\s+/).slice(0, 2).join(".")}`
          : "");

      results.push({
        text: text.slice(0, 60),
        scrollWidth: el.scrollWidth,
        clientWidth: el.clientWidth,
        selector,
      });
    });

    return results;
  });
}

function format(items: Clipped[]): string {
  return items
    .map(
      (c) =>
        `    • "${c.text}" clipped — needs ${c.scrollWidth}px, has ${c.clientWidth}px  (${c.selector})`,
    )
    .join("\n");
}

/** Sets the reader's language before any page script runs. */
async function readIn(page: Page, locale: string): Promise<void> {
  await page.addInitScript((chosen) => {
    localStorage.setItem("locale", chosen);
    localStorage.setItem("theme", "light");
  }, locale);
}

/**
 * The dictionary loads asynchronously; measuring before it lands would size
 * every element against the English fallback and report nothing useful.
 */
async function dictionaryLanded(page: Page, locale: string): Promise<void> {
  await page
    .waitForFunction(
      (chosen) => document.documentElement.lang === chosen,
      locale,
      { timeout: 5000 },
    )
    .catch(() => {});
}

/** Declares the three layout suites for one language. Call it once per spec file. */
export function declareLayoutSuite(language: LayoutLanguage): void {
  const { locale, name, body } = language;
  const title = `renders ${name} without clipping text`;

  /**
   * The reading panel, at both widths.
   *
   * The route loop below cannot reach it: the panel exists only once a story
   * has been published and opened, and a translation is where a panel built
   * around English labels gives way first.
   */
  test.describe(`${name} layout: the announcement reading panel`, () => {
    test.use({ storageState: "e2e/.auth/hr.json" });

    test(title, async ({ page }) => {
      await readIn(page, locale);

      await page.goto("/dashboard");
      const created = await api<{
        public_id?: string;
        data?: { public_id: string };
      }>(page, "POST", "/announcements", {
        title: `QA ${locale} ${Date.now()}`,
        body,
        priority: "high",
        publish_now: true,
      });
      expect(created.status).toBe(201);
      const publicId =
        created.data.public_id ?? created.data.data?.public_id ?? "";

      const failures: string[] = [];
      try {
        for (const vp of VIEWPORTS) {
          await page.setViewportSize({ width: vp.width, height: vp.height });
          await page.goto(`/announcements?read=${publicId}`);
          await dictionaryLanded(page, locale);
          await expect(page.getByRole("dialog")).toBeVisible({
            timeout: 15000,
          });

          const clipped = await findClippedText(page);
          if (clipped.length > 0) {
            failures.push(`  ${vp.width}px:\n${format(clipped)}`);
          }
        }
      } finally {
        if (publicId) await api(page, "DELETE", `/announcements/${publicId}`);
      }

      expect(failures.join("\n"), `the reading panel clips ${name} text`).toBe(
        "",
      );
    });
  });

  /**
   * The public news pages, signed out, at both widths. They are public routes,
   * so the route loop below (which signs in) cannot reach them, and a story
   * card is the densest piece of translated text on the public site.
   */
  test.describe(`${name} layout: the public news pages`, () => {
    test.use({ storageState: "e2e/.auth/hr.json" });

    test(title, async ({ page, browser }) => {
      const publicId = await publishPublicStory(
        page,
        `QA ${locale} news ${Date.now()}`,
        { body },
      );
      const visitor = await browser.newContext();
      const failures: string[] = [];
      try {
        const reader = await visitor.newPage();
        await readIn(reader, locale);

        for (const vp of VIEWPORTS) {
          await reader.setViewportSize({ width: vp.width, height: vp.height });
          for (const path of [publicNewsPath(), publicNewsPath(publicId)]) {
            await reader.goto(path);
            await expect(reader.getByRole("heading", { level: 1 })).toBeVisible(
              { timeout: 15000 },
            );
            await reader.waitForLoadState("networkidle");
            await dictionaryLanded(reader, locale);

            const clipped = await findClippedText(reader);
            if (clipped.length > 0) {
              failures.push(`  ${path} at ${vp.width}px:\n${format(clipped)}`);
            }
          }
        }
      } finally {
        await visitor.close();
        await api(page, "DELETE", `/announcements/${publicId}`);
      }

      expect(
        failures.join("\n"),
        `the public news pages clip ${name} text`,
      ).toBe("");
    });
  });

  test.describe(`${name} layout`, () => {
    for (const route of ROUTES) {
      test.describe(route.path, () => {
        test.use({ storageState: `e2e/.auth/${route.role}.json` });

        test(title, async ({ page }) => {
          await readIn(page, locale);

          const failures: string[] = [];

          for (const vp of VIEWPORTS) {
            await page.setViewportSize({ width: vp.width, height: vp.height });
            await page.goto(route.path);
            await page.waitForLoadState("networkidle");
            await dictionaryLanded(page, locale);

            const clipped = await findClippedText(page);
            if (clipped.length > 0) {
              failures.push(`  ${vp.width}px:\n${format(clipped)}`);
            }
          }

          expect(failures.join("\n"), `${route.path} clips ${name} text`).toBe(
            "",
          );
        });
      });
    }
  });
}
