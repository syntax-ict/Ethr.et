import { readFileSync } from "node:fs";
import { join } from "node:path";

import { describe, expect, it } from "vitest";

/**
 * The Ethiopic fallback faces in `globals.css` keep Amharic from reflowing
 * while the web font loads (measured 2026-12-01). Losing one, or the stack
 * entry that names them, brings the layout shift back without any failure.
 */
const css = readFileSync(
  join(__dirname, "..", "styles", "globals.css"),
  "utf8",
);

const faces = [
  ...css.matchAll(/@font-face\s*\{([^}]*"ETHR Ethiopic Fallback"[^}]*)\}/g),
].map((m) => m[1] ?? "");

describe("Ethiopic fallback font", () => {
  it("declares four fallback faces", () => {
    expect(faces).toHaveLength(4);
  });

  it("builds each face on a local Ebrima, sized, and limited to Ethiopic", () => {
    for (const face of faces) {
      expect(face).toMatch(/src:\s*local\("Ebrima( Bold)?"\)/);
      expect(face).toMatch(/size-adjust:\s*[\d.]+%/);
      expect(face).toContain(
        "unicode-range: U+1200-139F, U+2D80-2DDF, U+AB00-AB2F",
      );
    }
  });

  it("uses Ebrima Bold for weights 600 and above", () => {
    const bold = faces.filter((f) =>
      /font-weight:\s*(600|700 900)\s*;/.test(f),
    );
    expect(bold).toHaveLength(2);
    for (const face of bold) expect(face).toContain('local("Ebrima Bold")');
  });

  it.each(["--font-sans", "--font-display"])(
    "lists the fallback right after the web font in %s",
    (name) => {
      const decl = css.match(new RegExp(`${name}:([^;]*);`))?.[1] ?? "";
      expect(decl.replace(/\s+/g, " ")).toContain(
        'var(--font-noto-ethiopic), "ETHR Ethiopic Fallback", "Noto Sans Ethiopic"',
      );
    },
  );
});
