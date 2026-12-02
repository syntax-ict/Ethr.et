import { describe, it, expect } from "vitest";
import { readdirSync, readFileSync, statSync } from "node:fs";
import { join, relative } from "node:path";
import en from "@/lib/i18n/locales/en.json";

/**
 * Two ratchets from docs/FRONTEND_REDESIGN_PLAN.md (Phase 1, 2026-10-20).
 *
 * Each counts something the plan removes over several phases and fails only
 * when the count GROWS. The ceilings are today's measurements; lower them in
 * the same PR that removes instances, never raise them. When a ceiling reaches
 * zero the rule is absolute and the ceiling stays at zero.
 *
 * 1. Text below 12px (any `text-[Npx]` under 12, such as `text-[9px]`,
 *    `text-[10px]`, `text-[11px]`). The type scale's floor is 12px; density
 *    comes from row height and padding, not smaller type. 82 on 2026-11-30,
 *    1 after S5, 0 once `product-flow.tsx` moved to `text-caption`. SVG chart
 *    ticks (chart-theme fontSize 11) are attributes, not classes, and are not measured.
 * 2. Native `confirm()`. It cannot be translated, styled or keyboard-tested,
 *    and six of today's calls are literal English. `ConfirmDialog` (and the
 *    `useConfirm` hook the plan introduces) is the replacement.
 * 3. An `onError` that takes no argument. It can only show a canned message,
 *    so a 403, a 409 or a field's reason never reaches the person. Pass the
 *    error to `apiErrorMessage(err, fallback)` instead. 79 on 2026-10-20, 0 after.
 * 4. A screen that reads `isLoading` and never `isError`. When its request
 *    fails it falls through to its empty branch and states something false
 *    ("Not Checked In", "No attendance this month"). Render `ErrorState`, use
 *    `QueryBoundary`, or, where silence is right, say why in a
 *    `quiet-on-error:` comment. 41 files on 2026-10-21, 0 the same day.
 * 5. A number or name glued to a separately translated word
 *    (`{count} {t("records")}`, `${t("Imported")} ${n}`). English word order
 *    is then fixed in every language: Amharic read "መሳሪያው ነው online". Put the
 *    value in the sentence with a placeholder:
 *    `t("x.count", ":count records", { count })`. Accessible names
 *    ("Delete" and a name) are exempt. 60 on 2026-10-22, 0 the same day.
 * 6. A help line over 120 characters in en.json (a key ending `_desc`, `_help`,
 *    `_hint`, `description` or `_note`). One line says what happens when the
 *    setting is on; the law, the limits and the edge cases go in a `_details`
 *    key, behind SettingRow's "How it works", and `_details` is not counted.
 *    Public page copy is out of scope. 116 on 2026-11-28 (frontend plan S3),
 *    96 after /settings/attendance, 83 after the rest of the settings hub;
 *    it must reach 0.
 * 7. A hand-placed spinner inside a `<Button>` (`Loader2` with `animate-spin`).
 *    `<Button loading>` draws it, sets `aria-busy` and disables the button
 *    (S2, 2026-11-28).
 * 8. A raw `<button className=...>` outside `components/ui`. `<Button>` carries
 *    the focus ring, the 44px phone target and `loading`; a raw button has to
 *    remember each. Counted with a tag parser, because most put `className` on
 *    a later line than `<button` (S2, 2026-11-28).
 * 9. A local status-to-colour map: an object literal outside `lib/status/` and
 *    `components/ui/` whose property values are a soft-container class
 *    (`bg-…-soft`) or a status tint (`bg-status-…/10`), keyed by a status or
 *    a tone. `lib/status/registry.ts` is the one table (S4a, 2026-11-30): add
 *    the domain there and render `<StatusBadge domain=… />`, or read the
 *    classes with `statusClasses()` / `toneClasses()`. 28 object literals in
 *    17 files on 2026-11-30 (main at 4c410cdb57), 2 after. The two are the
 *    priority edges in `announcements-widget.tsx` (urgent, high): a card's
 *    left accent and a 3% wash keyed by a story's priority, not a status
 *    badge. The registry has no accent or wash variant, and adding one for
 *    one card is not worth a new tone API; lower the ceiling if it gets one.
 * 10. A `.tsx` file under `app/(dashboard)/settings/` or
 *    `features/settings/components/` that renders a `<Switch` and does not
 *    import `SettingRow`. A settings switch sits in a labelled row with one
 *    line of help, so its name and its description are wired, not hand-placed
 *    (S3, 2026-11-30). Three remain: `settings/webhooks/page.tsx` (a per-row
 *    toggle in a list, a row action and not a setting), and
 *    `landing-card.tsx` and `showcase-card.tsx` (another slice owns them).
 * 11. A component declared in a page or feature file under one of the names the
 *    shared kit already owns: `Field` (`FormField`), `StatCard`, `StatusCard`,
 *    `Metric`, `Stat`, `Tile` (`StatCard`). 17 on main on 2026-11-30 (S4b), 3
 *    after: the two settings panels called `StatusCard` and the clickable `Stat`
 *    on the phone-registration page, each kept for a reason given in the PR.
 * 12. The distinct class strings on `<h1>` elements, marketing included. Every
 *    page title is `text-title` (`PageTitleBar`, the detail pages) and every
 *    sign-in-side screen draws its heading through `AuthHeading`, so what is
 *    counted is the deliberate exceptions: the marketing heads, the portal
 *    hero, the 404 numeral and the heading of `global-error.tsx`, which has no
 *    stylesheet. A new one-off h1 anywhere in `src/` fails it. 21 distinct class
 *    strings before S5, 9 after (2026-11-30).
 * 13. A hand-made empty state: a `className` literal that is centred
 *    (`text-center`), muted (`text-muted-foreground`), padded (`py-N` or `p-N`)
 *    and not a `font-medium` label. That is how every "nothing here" block was
 *    drawn before `EmptyState` (S4e, 2026-12-01): 24 on main, 6 after. A
 *    real list, table or panel with nothing to show renders `<EmptyState>`
 *    (`size="sm"` inside a card or a popover). The six left are not empties:
 *    the platform-activity "needs two-factor" notice (`admin/page.tsx`), the
 *    scanner's "verifying" line, the device and the redirect "not found"
 *    notices (`device-detail.tsx`, `route-redirect.tsx`), the report builder's
 *    configure hint, which carries bold text in its sentence, and the landing
 *    editor's `{empty}` prop (`landing-card.tsx`, another slice). A weekday
 *    header is a label, which `font-medium` excludes.
 * 14. A hand-written error line: a `<p>` or `<span>` whose className holds
 *    `text-destructive`, outside `components/ui/` and `components/patterns/`.
 *    A message under one input is `FormField`'s `error` prop, so the input gets
 *    `aria-invalid` and `aria-describedby`; a failure of the whole form is
 *    `FormErrorSummary` (S4c, 2026-12-01). 100 on main, 80
 *    after, 78 measured once the callout slice (15) merged with it. 66 on
 *    2026-12-02: `SettingRow` renders its own `error` and wires the control,
 *    so 12 hand-written lines in settings, payroll and device rows went. What
 *    remains: the auth forms (sign-in must not change; they wire
 *    `aria-invalid` by hand), the kiosk screens, required asterisks and
 *    destructive figures, failures inside a table or a tinted box (another
 *    slice), group or status-line errors that name no single control, and
 *    the roles page, which still carries an `id`, `role="alert"` and
 *    `aria-describedby` by hand.
 * 15. A hand-tinted callout: a `div`, `p`, `section`, `aside` or `li` whose
 *    opening tag pairs a soft or status tint (`bg-…-soft`, `bg-destructive/5`,
 *    `bg-status-…/10`) with a `border` or a `rounded-*` corner. A callout is an
 *    `Alert` (variant, `AlertTitle`, `AlertDescription`, `action`, `dismiss`),
 *    which owns the live role, the icon and the edge tokens (S4d, 2026-12-01).
 *    Not counted: `rounded-full` pills, `inline-flex` chips, and the fixed-size
 *    icon tiles (`h-N w-N`), none of which is a message. 91 on 2026-12-01
 *    (main at 4c410cdb57), 13 after. The 13: the sign-in side, which keeps its
 *    own template by owner rule (`login-form.tsx` 3, `mfa-form.tsx` 1,
 *    `otp-form.tsx` 3, `register-form.tsx` 1); the public site
 *    (`contact-content.tsx`, `legal-document.tsx`); `FormErrorSummary`, which
 *    takes focus and is the form lane's; one row per alert in
 *    `compliance-card.tsx`, a list item with a badge, not a banner; and the
 *    wizard's leave prompt in `device-setup-wizard.tsx`, an inline
 *    `alertdialog` with its own buttons, not a message.
 * 16. A form-kit `<Label>` with neither `htmlFor` nor an `id`, whatever else
 *    it carries, a class included (W-14). Clicking its text does nothing and
 *    a screen reader may not name the control beside it. A label for one
 *    control carries `htmlFor` and the control an `id` (or it is a
 *    `FormField`); a label for a group (working days, a row of departments)
 *    carries an `id` and the group `role="group"` with `aria-labelledby`.
 *    About 35 controls on 16 screens on 2026-11-18; 4 after (2026-12-02). The
 *    4: `reconcile-panel.tsx` (period start and end) and `builder-tab.tsx`
 *    (the template name), in files another open pull request is changing,
 *    which get their labels afterwards; and `devices/[id]/device-detail.tsx`,
 *    left on purpose, a caption over a read-only `<code>` address with no
 *    control to tie to. Lower the ceiling to 1 then.
 * 17. A hand-built choice row: the literal text `role="radio"` or
 *    `role="tab"` in a `.tsx` file outside `components/ui/`. A button given
 *    one of those roles has the name but not the behaviour: every option is its
 *    own tab stop and the arrow keys do nothing (W-13 in
 *    `docs/audit/WEB-INTERFACE-GUIDELINES-2026-11-18.md`). One value among a
 *    few is `RadioGroup variant="segmented"` (`variant="cards"` for bordered
 *    cards); panels below a list are `Tabs`.
 *    21 across 15 files on 2026-12-02, 14 across 8 after the first batch. The
 *    eight are the next batch: `login/otp/otp-form.tsx` (sign-in changes only
 *    by the owner's decision), `attendance/mobile/page.tsx` (the punch screen),
 *    `voice/page.tsx` and `voice/insights/page.tsx`, `settings/users/page.tsx`,
 *    `landing-card.tsx`, `portal-preview.tsx` (7) and `industry-config-step.tsx`.
 */

const SRC = join(process.cwd(), "src");

const SUB_12PX = /\btext-\[(?:\d|1[01])(?:\.\d+)?px\]/g;

// `window.confirm(` or a bare `confirm(` call. Not a method (`.confirm(`), not
// a declaration (`function confirm(`), not a comment line, and not the
// component-style names (`onConfirm`, `useConfirm`, `ConfirmDialog`), which the
// look-behind on a word character already excludes.
const NATIVE_CONFIRM = /(?:\bwindow\.|(?<![\w.$]))confirm\(/;
const COMMENT_LINE = /^\s*(?:\/\/|\*|\/\*)/;
const DECLARATION = /\bfunction\s+confirm\s*\(/;
const DISCARDED_ERROR = /\bonError:\s*\(\s*\)\s*=>/g;
// `{n} {t("…")}`, `{t("…")} {n}`, `${t("…")} ${n}` and `${n} ${t("…")}`.
const GLUED_SENTENCE =
  /(\{[A-Za-z_][\w.?]*\}\s*\{t\(")|(\{t\("[^"]+"[^)]*\)\}\s*\{[A-Za-z_][\w.?]*\})|(\$\{t\([^`]*?\)\}\s+\$\{)|(\$\{[A-Za-z_][\w.]*\}\s+\$\{t\()/;
const ACCESSIBLE_NAME = /aria-label|placeholder=|sr-only/;

/**
 * The index just past the `>` that closes the opening tag starting at `start`
 * (the `<`). Skips `{...}` expressions and quoted strings, so a `>` in an
 * arrow function or a template literal does not end the tag early.
 */
function openingTagEnd(src: string, start: number): number {
  let depth = 0;
  let quote = "";
  for (let i = start + 1; i < src.length; i++) {
    const ch = src[i];
    if (quote) {
      if (ch === "\\" && quote !== "`") i++;
      else if (ch === quote) quote = "";
      continue;
    }
    if (depth > 0) {
      if (ch === '"' || ch === "'" || ch === "`") quote = ch;
      else if (ch === "{") depth++;
      else if (ch === "}") depth--;
      continue;
    }
    if (ch === "{") depth++;
    else if (ch === '"' || ch === "'") quote = ch;
    else if (ch === ">") return i + 1;
  }
  return src.length;
}

/** The text of every `<name ...>` opening tag in `src`, with where it starts and ends. */
function openingTags(
  src: string,
  name: string,
): { text: string; start: number; end: number }[] {
  const out: { text: string; start: number; end: number }[] = [];
  const re = new RegExp(`<${name}(?=[\\s>/])`, "g");
  for (let m = re.exec(src); m; m = re.exec(src)) {
    const end = openingTagEnd(src, m.index);
    out.push({ text: src.slice(m.index, end), start: m.index, end });
  }
  return out;
}

/** Raw `<button>` elements that carry a `className`, outside the UI primitives. */
function countRawButtons(file: string, src: string): number {
  if (/(^|\/)components\/ui\//.test(file)) return 0;
  return openingTags(src, "button").filter((t) =>
    /\bclassName\s*=/.test(t.text),
  ).length;
}

/** `<Loader2 ... animate-spin>` placed inside a `<Button>`'s children. */
function countSpinnersInButtons(src: string): number {
  let count = 0;
  const closing = /<\/Button>|<Button(?=[\s>/])/g;
  for (const open of openingTags(src, "Button")) {
    if (open.text.endsWith("/>")) continue;
    let depth = 1;
    let end = src.length;
    closing.lastIndex = open.end;
    for (let m = closing.exec(src); m; m = closing.exec(src)) {
      if (m[0] === "</Button>") depth--;
      else if (!src.slice(m.index, openingTagEnd(src, m.index)).endsWith("/>"))
        depth++;
      if (depth === 0) {
        end = m.index;
        break;
      }
    }
    const body = src.slice(open.end, end);
    count += openingTags(body, "Loader2").filter((t) =>
      t.text.includes("animate-spin"),
    ).length;
  }
  return count;
}

/** The class string of one `<h1>` opening tag, whitespace collapsed. */
function h1ClassOf(tag: string): string {
  const literal = /\bclassName\s*=\s*"([^"]*)"/.exec(tag);
  if (literal) {
    // Spacing around a heading is placement, not type: mt-4 is not a variant.
    return literal[1]
      .split(/\s+/)
      .filter((c) => c && !/^-?m[trblxy]?-/.test(c))
      .join(" ");
  }
  const expression = /\bclassName\s*=\s*(\{[\s\S]*\})/.exec(tag);
  if (expression) return expression[1].replace(/\s+/g, " ").trim();
  return tag.includes("style=") ? "(inline style)" : "(no class)";
}

/** `<p>` and `<span>` elements whose className holds `text-destructive`. */
function countRawFieldErrors(file: string, src: string): number {
  if (/^components\/(ui|patterns)\//.test(file)) return 0;
  return ["p", "span"].reduce(
    (n, name) =>
      n +
      openingTags(src, name).filter((t) => /text-destructive/.test(t.text))
        .length,
    0,
  );
}

/**
 * A `<Label>` of the form kit (`components/ui/label`) with neither `htmlFor`
 * nor an `id`, whatever other attributes it carries (a class does not tie it to
 * anything). A label that names a control carries `htmlFor`; one that names a
 * group carries an `id` for `aria-labelledby`. A mention in a comment is not a
 * tag, and the SVG `Label` components of the marketing art are another
 * component, so a file that does not import the form kit's is skipped.
 */
const LABEL_ID_ATTRIBUTE = /\sid=/;
function isUntiedLabel(tag: string): boolean {
  return !tag.includes("htmlFor") && !LABEL_ID_ATTRIBUTE.test(tag);
}
function countBareLabels(src: string): number {
  if (!src.includes("@/components/ui/label")) return 0;
  return openingTags(src, "Label").filter((t) => {
    if (!isUntiedLabel(t.text)) return false;
    const lineStart = src.lastIndexOf("\n", t.start) + 1;
    return !COMMENT_LINE.test(src.slice(lineStart, t.end));
  }).length;
}

function tallyFiles(count: (file: string, src: string) => number): {
  total: number;
  byFile: string[];
} {
  const byFile: string[] = [];
  let total = 0;
  for (const file of walk(SRC)) {
    if (!file.endsWith(".tsx")) continue;
    const rel = relative(SRC, file).replace(/\\/g, "/");
    const n = count(rel, readFileSync(file, "utf8"));
    if (n > 0) {
      total += n;
      byFile.push(`${rel}: ${n}`);
    }
  }
  return { total, byFile: byFile.sort() };
}
/**
 * Object literals whose property values pair a soft class or a status tint
 * (`bg-status-…/10`, drawn as text on a tint of itself) with a key. A `className:` property is not a map (it is one element's
 * style), and a ternary (`cond ? "bg-…-soft" : "…"`) is not an object literal.
 * Each literal counts once however many of its properties match.
 */
const MAP_PROPERTY =
  /(?:^|[{,\n])\s*(?:([A-Za-z_$][\w$]*)|"([^"\n]+)"|'([^'\n]+)')\s*:\s*(?:cn\(\s*)?(?:"([^"\n]*)"|'([^'\n]*)'|`([^`]*)`)/g;
const STATUS_COLOUR_CLASS = /\bbg-(?:[a-z]+-soft\b|status-[a-z]+\/)/;
const STYLE_KEYS = new Set(["className", "class", "cn"]);

/** The index of the `{` that opens the literal containing `index`, or -1. */
function enclosingBrace(src: string, index: number): number {
  let depth = 0;
  for (let i = index - 1; i >= 0; i--) {
    const ch = src[i];
    if (ch === "}") depth++;
    else if (ch === "{") {
      if (depth === 0) return i;
      depth--;
    }
  }
  return -1;
}

function countLocalStatusMaps(file: string, src: string): number {
  if (/(^|\/)(lib\/status|components\/ui)\//.test(file)) return 0;
  const literals = new Set<number>();
  MAP_PROPERTY.lastIndex = 0;
  for (let m = MAP_PROPERTY.exec(src); m; m = MAP_PROPERTY.exec(src)) {
    const key = m[1] ?? m[2] ?? m[3];
    const value = m[4] ?? m[5] ?? m[6] ?? "";
    if (STYLE_KEYS.has(key) || !STATUS_COLOUR_CLASS.test(value)) continue;
    literals.add(enclosingBrace(src, m.index + m[0].length));
  }
  return literals.size;
}

const HELP_KEY = /(_desc|_help|_hint|description|_note)$/;
const HELP_MAX_LENGTH = 120;
// Public copy, not settings help: a page's own wording, not a line under a row.
const NOT_APPLICATION_HELP = [
  "marketing",
  "site_content",
  "landing",
  "legal",
  "news",
  "api_reference",
  "pricing",
  "faq",
  "features_page",
  "solutions",
];

const LOCAL_SHARED_COPY =
  /^\s*(?:export\s+)?(?:function|const)\s+(?:Field|StatCard|StatusCard|Metric|Stat|Tile)\b/;

const CEILINGS = {
  sub12pxText: 0,
  nativeConfirm: 0,
  discardedErrors: 0,
  silentLoadFailures: 0,
  gluedSentences: 0,
  rawSpinner: 220,
  rawButton: 104,
  helpTextLength: 0,
  localStatusMaps: 2,
  bareSettingSwitch: 1,
  localSharedCopies: 3,
  h1ClassVariants: 9,
  handMadeEmpty: 6,
  rawFieldError: 66,
  tintedCallouts: 13,
  bareLabel: 4,
  handBuiltRadio: 14,
};

/** `role="radio"` and `role="tab"` written by hand, as plain text. */
function countHandBuiltRadio(file: string, src: string): number {
  if (/(^|\/)components\/ui\//.test(file)) return 0;
  return ['role="radio"', 'role="tab"'].reduce(
    (n, needle) => n + src.split(needle).length - 1,
    0,
  );
}

function walk(dir: string): string[] {
  const out: string[] = [];
  for (const entry of readdirSync(dir)) {
    if (entry === "node_modules" || entry === ".next") continue;
    const full = join(dir, entry);
    if (statSync(full).isDirectory()) {
      if (entry === "test") continue;
      out.push(...walk(full));
    } else if (/\.(tsx?|css)$/.test(entry)) {
      out.push(full);
    }
  }
  return out;
}

function tally(matcher: (line: string) => number): {
  total: number;
  byFile: string[];
} {
  const byFile: string[] = [];
  let total = 0;
  for (const file of walk(SRC)) {
    const count = readFileSync(file, "utf8")
      .split("\n")
      .reduce((n, line) => n + matcher(line), 0);
    if (count > 0) {
      total += count;
      byFile.push(`${relative(SRC, file).replace(/\\/g, "/")}: ${count}`);
    }
  }
  return { total, byFile: byFile.sort() };
}

describe("design ratchets", () => {
  it(`has no more than ${CEILINGS.sub12pxText} text classes below 12px`, () => {
    const { total, byFile } = tally(
      (line) => (line.match(SUB_12PX) ?? []).length,
    );
    expect(
      total,
      `Text below 12px grew past the ceiling of ${CEILINGS.sub12pxText}. Use the type scale (text-xs is the 12px floor) and row height for density. Files:\n${byFile.join("\n")}`,
    ).toBeLessThanOrEqual(CEILINGS.sub12pxText);
  });

  it(`has no more than ${CEILINGS.h1ClassVariants} distinct class strings on <h1>`, () => {
    const variants = new Map<string, Set<string>>();
    tallyFiles((file, src) => {
      for (const tag of openingTags(src, "h1")) {
        const cls = h1ClassOf(tag.text);
        variants.set(cls, (variants.get(cls) ?? new Set()).add(file));
      }
      return 0;
    });
    const listing = [...variants.entries()]
      .map(([cls, files]) => `${cls}  (${[...files].join(", ")})`)
      .sort();
    expect(
      variants.size,
      `There are more h1 class strings than the ceiling of ${CEILINGS.h1ClassVariants}. A page title is text-title (PageTitleBar) and a sign-in-side heading is AuthHeading; do not size an h1 by hand. Variants:\n${listing.join("\n")}`,
    ).toBeLessThanOrEqual(CEILINGS.h1ClassVariants);
  });

  it(`has no more than ${CEILINGS.nativeConfirm} native confirm() calls`, () => {
    const { total, byFile } = tally((line) =>
      !COMMENT_LINE.test(line) &&
      !DECLARATION.test(line) &&
      NATIVE_CONFIRM.test(line)
        ? 1
        : 0,
    );
    expect(
      total,
      `Native confirm() grew past the ceiling of ${CEILINGS.nativeConfirm}. Use ConfirmDialog, which is translated and keyboard-operable. Files:\n${byFile.join("\n")}`,
    ).toBeLessThanOrEqual(CEILINGS.nativeConfirm);
  });

  it(`has no more than ${CEILINGS.discardedErrors} onError handlers that drop the error`, () => {
    const { total, byFile } = tally(
      (line) => (line.match(DISCARDED_ERROR) ?? []).length,
    );
    expect(
      total,
      `An onError that takes no argument cannot show the server's reason. Use (err) => toast.error(apiErrorMessage(err, fallback)). Files:\n${byFile.join("\n")}`,
    ).toBeLessThanOrEqual(CEILINGS.discardedErrors);
  });

  it(`has no more than ${CEILINGS.silentLoadFailures} screens that hide a failed load`, () => {
    // Whole-file rule, over the signed-in app only: the public site and the
    // shared primitives load nothing of their own.
    const roots = ["app/(dashboard)", "features", "components"].map((d) =>
      join(SRC, d),
    );
    const silent = roots
      .flatMap((root) => walk(root))
      .filter((file) => file.endsWith(".tsx"))
      .filter((file) => {
        const text = readFileSync(file, "utf8");
        return (
          text.includes("isLoading") &&
          !/\bisError\b|QueryBoundary|quiet-on-error:/.test(text)
        );
      })
      .map((file) => relative(SRC, file).replace(/\\/g, "/"))
      .sort();
    expect(
      silent.length,
      `A screen that reads isLoading must handle isError too: render <ErrorState onRetry={refetch} />, use QueryBoundary, or explain silence with a quiet-on-error: comment. Files:\n${silent.join("\n")}`,
    ).toBeLessThanOrEqual(CEILINGS.silentLoadFailures);
  });

  it(`has no more than ${CEILINGS.gluedSentences} values glued to a translated word`, () => {
    let previous = "";
    const { total, byFile } = tally((line) => {
      // An accessible name may span the line before (`<span className="sr-only">`).
      const exempt =
        ACCESSIBLE_NAME.test(line) || ACCESSIBLE_NAME.test(previous);
      previous = line;
      return !exempt && GLUED_SENTENCE.test(line) ? 1 : 0;
    });
    expect(
      total,
      `A value glued to a translated word fixes English word order in every language. Use one key with a placeholder: t("x.count", ":count records", { count }). Files:\n${byFile.join("\n")}`,
    ).toBeLessThanOrEqual(CEILINGS.gluedSentences);
  });

  it(`has no more than ${CEILINGS.rawSpinner} hand-placed spinners inside a Button`, () => {
    const { total, byFile } = tallyFiles((_file, src) =>
      countSpinnersInButtons(src),
    );
    expect(
      total,
      `A Loader2 with animate-spin inside a <Button> grew past the ceiling of ${CEILINGS.rawSpinner}. Pass loading to the Button, which draws the spinner, sets aria-busy and disables it. Files:\n${byFile.join("\n")}`,
    ).toBeLessThanOrEqual(CEILINGS.rawSpinner);
  });

  it(`has no more than ${CEILINGS.rawButton} raw <button className> elements outside components/ui`, () => {
    const { total, byFile } = tallyFiles(countRawButtons);
    expect(
      total,
      `A raw <button className=...> grew past the ceiling of ${CEILINGS.rawButton}. Use <Button> (variant, size) so it carries the focus ring and the 44px phone target. Files:\n${byFile.join("\n")}`,
    ).toBeLessThanOrEqual(CEILINGS.rawButton);
  });

  it(`has no more than ${CEILINGS.localStatusMaps} local status-to-colour maps`, () => {
    const byFile: string[] = [];
    let total = 0;
    for (const file of walk(SRC)) {
      if (!/\.tsx?$/.test(file)) continue;
      const rel = relative(SRC, file).replace(/\\/g, "/");
      const n = countLocalStatusMaps(rel, readFileSync(file, "utf8"));
      if (n > 0) {
        total += n;
        byFile.push(`${rel}: ${n}`);
      }
    }
    expect(
      total,
      `A status-to-colour map outside lib/status grew past the ceiling of ${CEILINGS.localStatusMaps}. Add the domain to lib/status/registry.ts and render <StatusBadge domain=... />, or read statusClasses() / toneClasses(). Files:\n${byFile.sort().join("\n")}`,
    ).toBeLessThanOrEqual(CEILINGS.localStatusMaps);
  });

  it(`has no more than ${CEILINGS.bareSettingSwitch} settings files with a Switch outside a SettingRow`, () => {
    const settingsDirs = [
      "app/(dashboard)/settings/",
      "features/settings/components/",
    ];
    const { total, byFile } = tallyFiles((file, src) =>
      settingsDirs.some((dir) => file.startsWith(dir)) &&
      /<Switch\b/.test(src) &&
      !/\bSettingRow\b/.test(src)
        ? 1
        : 0,
    );
    expect(
      total,
      `A settings file renders a <Switch> without SettingRow, past the ceiling of ${CEILINGS.bareSettingSwitch}. Put each setting in <SettingRow> (title, one line of help, "How it works"). A per-row toggle in a list is not a setting. Files:\n${byFile.join("\n")}`,
    ).toBeLessThanOrEqual(CEILINGS.bareSettingSwitch);
  });

  it(`has no more than ${CEILINGS.localSharedCopies} locally declared copies of a shared component`, () => {
    const { byFile } = tally((line) => (LOCAL_SHARED_COPY.test(line) ? 1 : 0));
    const outside = byFile.filter((entry) => !entry.startsWith("components/"));
    const count = outside.reduce(
      (n, entry) => n + Number(entry.split(": ").pop()),
      0,
    );
    expect(
      count,
      `A component named Field, StatCard, StatusCard, Metric, Stat or Tile was declared outside components/ past the ceiling of ${CEILINGS.localSharedCopies}. Use FormField (components/patterns) or StatCard (components/dashboard). Files:\n${outside.join("\n")}`,
    ).toBeLessThanOrEqual(CEILINGS.localSharedCopies);
  });

  it(`has no more than ${CEILINGS.helpTextLength} help lines over ${HELP_MAX_LENGTH} characters`, () => {
    const long = Object.entries(en as Record<string, string>)
      .filter(
        ([key, value]) =>
          HELP_KEY.test(key) &&
          !NOT_APPLICATION_HELP.some((prefix) => key.startsWith(prefix)) &&
          value.length > HELP_MAX_LENGTH,
      )
      .map(([key, value]) => `${key}: ${value.length}`)
      .sort();
    expect(
      long.length,
      `Help text over ${HELP_MAX_LENGTH} characters grew past the ceiling of ${CEILINGS.helpTextLength}. Keep one line in the _help key and move the law, the limits and the edge cases to a _details key, shown behind SettingRow's "How it works". Keys:\n${long.join("\n")}`,
    ).toBeLessThanOrEqual(CEILINGS.helpTextLength);
  });

  it(`has no more than ${CEILINGS.handMadeEmpty} hand-made empty states`, () => {
    const { total, byFile } = tallyFiles(
      (_file, src) =>
        [...src.matchAll(/\bclassName="([^"]*)"/g)].filter(([, classes]) => {
          const has = (re: RegExp) => re.test(classes);
          return (
            has(/(?:^|\s)text-center(?:\s|$)/) &&
            has(/(?:^|\s)text-muted-foreground(?:\s|$)/) &&
            has(/(?:^|\s)p[y]?-\d+(?:\s|$)/) &&
            !has(/(?:^|\s)font-medium(?:\s|$)/)
          );
        }).length,
    );
    expect(
      total,
      `A centred, muted, padded block is how an empty state was drawn by hand, and this grew past the ceiling of ${CEILINGS.handMadeEmpty}. Render <EmptyState title=... /> (size="sm" inside a card or a popover) so the icon, the heading and the action are the same everywhere. Files:\n${byFile.join("\n")}`,
    ).toBeLessThanOrEqual(CEILINGS.handMadeEmpty);
  });

  it(`has no more than ${CEILINGS.rawFieldError} hand-written error lines`, () => {
    const { total, byFile } = tallyFiles(countRawFieldErrors);
    expect(
      total,
      `A <p> or <span> with text-destructive grew past the ceiling of ${CEILINGS.rawFieldError}. A message under one input is FormField's error prop (aria-invalid and aria-describedby come with it); a failed submit is FormErrorSummary. Files:\n${byFile.join("\n")}`,
    ).toBeLessThanOrEqual(CEILINGS.rawFieldError);
  });

  it(`has no more than ${CEILINGS.tintedCallouts} hand-tinted callouts outside components/ui`, () => {
    // The rule is stated in the doc comment (14). A tint is a soft token or a
    // /5, /10 or /15 wash of a status colour; a shape is a border or a rounded
    // corner. Pills, chips and fixed-size icon tiles are not messages.
    const TINT =
      /\bbg-(?:(?:neutral|info|success|warning|destructive|danger)-soft|destructive\/(?:5|10|15)|status-[a-z]+\/(?:5|10|15))/;
    const SHAPE =
      /\bborder\b|\bborder-[a-z]|\brounded(?:-(?:sm|md|lg|xl|2xl|3xl))?\b/;
    const isCallout = (tag: string): boolean =>
      TINT.test(tag) &&
      SHAPE.test(tag) &&
      !/\brounded-full\b|\binline-flex\b/.test(tag) &&
      !(/\bh-\d+\b/.test(tag) && /\bw-\d+\b/.test(tag)) &&
      !/\bborder-0\b/.test(tag);
    const { total, byFile } = tallyFiles((file, src) => {
      if (/(^|\/)components\/ui\//.test(file)) return 0;
      return ["div", "p", "section", "aside", "li"].reduce(
        (n, name) =>
          n + openingTags(src, name).filter((t) => isCallout(t.text)).length,
        0,
      );
    });
    expect(
      total,
      `A tinted box that is a message grew past the ceiling of ${CEILINGS.tintedCallouts}. Render it with <Alert variant=... /> (AlertTitle, AlertDescription, action, dismiss) so it carries the live role, the icon and the edge tokens. Files:\n${byFile.join("\n")}`,
    ).toBeLessThanOrEqual(CEILINGS.tintedCallouts);
  });

  it(`has no more than ${CEILINGS.bareLabel} <Label> elements with no htmlFor and no id`, () => {
    const { total, byFile } = tallyFiles((_file, src) => countBareLabels(src));
    expect(
      total,
      `A <Label> with no htmlFor and no id (a class does not tie it) grew past the ceiling of ${CEILINGS.bareLabel}. One is left on purpose: the caption over a read-only address in devices/[id]/device-detail.tsx. Use FormField, or put htmlFor on the label and a matching id on the control (SelectTrigger for a Select). A label for a group takes an id and the group takes role="group" with aria-labelledby. Files:\n${byFile.join("\n")}`,
    ).toBeLessThanOrEqual(CEILINGS.bareLabel);
  });

  it(`has no more than ${CEILINGS.handBuiltRadio} hand-built radio or tab roles outside components/ui`, () => {
    const { total, byFile } = tallyFiles(countHandBuiltRadio);
    expect(
      total,
      `A role="radio" or role="tab" grew past the ceiling of ${CEILINGS.handBuiltRadio}. Use <RadioGroup variant="segmented"> and <RadioGroupItem> for one value among a few, or Tabs when the choice switches the panel below it: both give one tab stop and the arrow keys. Files:\n${byFile.join("\n")}`,
    ).toBeLessThanOrEqual(CEILINGS.handBuiltRadio);
  });

  it("keeps its own counting patterns intact", () => {
    const self = readFileSync(
      join(SRC, "test", "design-ratchets.test.ts"),
      "utf8",
    );
    const controlBytes = [...self].filter((ch) => {
      const code = ch.charCodeAt(0);
      return code < 32 && ch !== "\n" && ch !== "\r" && ch !== "\t";
    }).length;
    expect(
      controlBytes,
      "This file holds a control byte. A pattern written through a JavaScript string loses its backslashes (a word boundary becomes a backspace), and the ratchet that uses it then counts nothing while still passing.",
    ).toBe(0);
    expect(LOCAL_SHARED_COPY.test("function Field({ label }) {")).toBe(true);
    expect(
      LOCAL_SHARED_COPY.test("  export const StatCard = () => null;"),
    ).toBe(true);
    expect(LOCAL_SHARED_COPY.test("const Fieldset = 1;")).toBe(false);
    const kit = 'import { Label } from "@/components/ui/label";\n';
    expect(countBareLabels(kit + '<Label className="a">x</Label>')).toBe(1);
    expect(countBareLabels(kit + '<Label\n  className="a"\n>x</Label>')).toBe(
      1,
    );
    expect(countBareLabels(kit + '<Label\n  htmlFor="a"\n>x</Label>')).toBe(0);
    expect(countBareLabels(kit + '<Label\n  id="a"\n>x</Label>')).toBe(0);
    expect(countBareLabels(kit + '<Label data-valid="a">x</Label>')).toBe(1);
    expect(countBareLabels("<Label x={1}>svg</Label>")).toBe(0);
  });
});
