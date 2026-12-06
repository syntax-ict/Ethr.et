import { readFileSync } from "node:fs";
import { join } from "node:path";
import { describe, expect, it } from "vitest";

import am from "@/lib/i18n/locales/am.json";
import en from "@/lib/i18n/locales/en.json";
import om from "@/lib/i18n/locales/om.json";

// The attendance page keeps its source values in one list; read it from the
// source rather than keeping a second copy here.
const page = readFileSync(
  join(__dirname, "../app/(dashboard)/attendance/page.tsx"),
  "utf8",
);
const block = /const SOURCES = \[([\s\S]*?)\] as const;/.exec(page);
const sources = [...(block?.[1] ?? "").matchAll(/"([a-z_]+)"/g)]
  .map((m) => m[1])
  .filter((value) => value !== "all");

describe("attendance source labels", () => {
  it("finds the source list on the attendance page", () => {
    expect(sources).toContain("offline_mobile");
  });

  for (const [name, dict] of [
    ["en", en],
    ["am", am],
    ["om", om],
  ] as const) {
    it(`${name} has a label for every attendance source`, () => {
      const keys = dict as Record<string, string>;
      const missing = sources.filter(
        (value) => !keys[`attendance.source_${value}`],
      );
      expect(missing).toEqual([]);
    });
  }
});
