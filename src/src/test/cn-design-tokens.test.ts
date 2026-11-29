import { describe, it, expect } from "vitest";
import { cn } from "@/lib/utils/cn";

/**
 * `cn` runs tailwind-merge, which must know ETHR's own tokens: `text-caption`
 * was read as a text colour and dropped next to `text-muted-foreground`.
 */
describe("cn and the design tokens", () => {
  it("keeps a type token beside a text colour", () => {
    expect(cn("text-caption text-muted-foreground")).toBe(
      "text-caption text-muted-foreground",
    );
    expect(cn("text-label text-destructive")).toBe(
      "text-label text-destructive",
    );
  });

  it("lets the later size win, token or not", () => {
    expect(cn("text-caption text-sm")).toBe("text-sm");
    expect(cn("text-sm text-caption")).toBe("text-caption");
    expect(cn("text-heading text-label")).toBe("text-label");
  });

  it.each([
    ["p-page", "p-4"],
    ["px-page", "px-2"],
    ["space-y-section", "space-y-4"],
    ["gap-stack", "gap-2"],
    ["gap-inline", "gap-4"],
    ["h-row-compact", "h-10"],
    ["h-row-comfortable", "h-10"],
    ["min-h-touch", "min-h-0"],
  ])("lets the later class win over %s", (token, other) => {
    expect(cn(token, other)).toBe(other);
    expect(cn(other, token)).toBe(token);
  });
});
