import { type ClassValue, clsx } from "clsx";
import { extendTailwindMerge } from "tailwind-merge";

/**
 * The design tokens declared in `styles/globals.css` `@theme`. tailwind-merge
 * knows only Tailwind's own scales, so without these it read `text-caption`
 * as a text colour and dropped it in favour of `text-muted-foreground`: a help
 * line asked for 12px and rendered at 16px. Keep this list in step with the
 * `--text-*` sizes and the `--spacing-*` names there.
 */
const TYPE_TOKENS = [
  "display",
  "title",
  "heading",
  "body",
  "label",
  "caption",
  "numeric",
];
const SPACING_TOKENS = [
  "page",
  "section",
  "stack",
  "inline",
  "row-compact",
  "row-comfortable",
  "touch",
];

const twMerge = extendTailwindMerge({
  extend: {
    theme: { spacing: SPACING_TOKENS },
    classGroups: { "font-size": [{ text: TYPE_TOKENS }] },
  },
});

export function cn(...inputs: ClassValue[]): string {
  return twMerge(clsx(inputs));
}
