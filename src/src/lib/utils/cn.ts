import { type ClassValue, clsx } from "clsx";
import { extendTailwindMerge } from "tailwind-merge";

/**
 * The type scale's tokens (`--text-*` in styles/globals.css) are font sizes.
 * tailwind-merge does not know them, so it read `text-heading` as a text
 * COLOUR: `cn("text-heading", "text-primary")` dropped the size, and
 * `cn("text-heading", "text-base")` kept both and left the winner to CSS
 * order. Naming them as a font-size group makes a caller's `text-base` replace
 * the default and a colour leave it alone.
 */
const twMerge = extendTailwindMerge({
  extend: {
    classGroups: {
      "font-size": [
        {
          text: [
            "display",
            "title",
            "heading",
            "body",
            "label",
            "caption",
            "numeric",
          ],
        },
      ],
    },
  },
});

export function cn(...inputs: ClassValue[]): string {
  return twMerge(clsx(inputs));
}
