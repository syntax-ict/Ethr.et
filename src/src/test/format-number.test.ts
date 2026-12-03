import { describe, expect, it } from "vitest";
import { formatFixed, formatNumber } from "@/lib/utils/number";

describe("formatNumber", () => {
  it("groups thousands in English, Amharic and Afaan Oromoo", () => {
    expect(formatNumber(1234567.5, "en")).toBe("1,234,567.5");
    expect(formatNumber(1234567.5, "am")).toBe("1,234,567.5");
    expect(formatNumber(1234567.5, "om")).toBe("1,234,567.5");
  });

  it("defaults to English and to a locale it does not know", () => {
    expect(formatNumber(1500)).toBe("1,500");
    expect(formatNumber(1500, "xx")).toBe("1,500");
  });

  it("passes Intl options through, in the page language", () => {
    const compact = { notation: "compact", maximumFractionDigits: 1 } as const;
    expect(formatNumber(2_800_000, "en", compact)).toBe("2.8M");
    expect(formatNumber(2_800_000, "am", compact)).toMatch(/^2\.8\s*ሚ$/);
  });
});

describe("formatFixed", () => {
  it("keeps the digits toFixed printed", () => {
    expect(formatFixed(3, 1)).toBe("3.0");
    expect(formatFixed(2.25, 1, "am")).toBe("2.3");
    expect(formatFixed(1234.5, 1, "om")).toBe("1,234.5");
    expect(formatFixed(0, 2, "en")).toBe("0.00");
  });
});
