import { act } from "@testing-library/react";
import am from "@/lib/i18n/locales/am.json";
import om from "@/lib/i18n/locales/om.json";
import { registerLocale, setLocale } from "@/lib/i18n/translations";

const DICTIONARIES = { am, om } as Record<string, Record<string, string>>;

/**
 * Switches the running page to Amharic or Afaan Oromoo and returns that
 * dictionary, so a test can look for the real translated text. The setup file
 * puts the locale back to English before each test. Switching after the
 * screen is up lets a test use the English labels to get there.
 */
export function switchTo(code: "am" | "om"): Record<string, string> {
  registerLocale(code, DICTIONARIES[code]);
  act(() => setLocale(code));
  return DICTIONARIES[code];
}

/** A dictionary entry with its `:name` placeholders filled in. */
export function filled(
  text: string,
  values: Record<string, string> = {},
): string {
  return Object.entries(values).reduce(
    (out, [name, value]) => out.replaceAll(`:${name}`, value),
    text,
  );
}
