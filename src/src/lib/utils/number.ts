import { intlLocale } from "@/lib/i18n/config";

/**
 * A plain number in the reader's language: grouping and decimal marks follow
 * the page locale (`en`, `am`, `om`), never the browser's. English keeps the
 * `en-ET` tag that `formatETB` uses, so a count and an amount agree.
 */
export function formatNumber(
  value: number,
  locale = "en",
  options?: Intl.NumberFormatOptions,
): string {
  return new Intl.NumberFormat(intlLocale(locale, "en-ET"), options).format(
    value,
  );
}

/** What `toFixed(digits)` printed, in the reader's language. */
export function formatFixed(
  value: number,
  digits: number,
  locale = "en",
): string {
  return formatNumber(value, locale, {
    minimumFractionDigits: digits,
    maximumFractionDigits: digits,
  });
}
