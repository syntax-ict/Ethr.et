import { publicDate } from "@/lib/calendar/public-calendar";
import { formatFixed, formatNumber } from "@/lib/utils/number";

/**
 * A story's publication date as its reader reads dates: the Ethiopian
 * calendar in Amharic, the Gregorian in English (`publicCalendar`). The day
 * is the one in Addis Ababa, where the organisation published it.
 */
export function newsDate(iso: string, locale: string): string {
  return publicDate(iso, locale);
}

/** A document's size as people read it: "240 KB", "1.2 MB". */
export function fileSize(bytes: number, locale = "en"): string {
  if (bytes < 1024 * 1024)
    return `${formatNumber(Math.max(1, Math.round(bytes / 1024)), locale)} KB`;
  return `${formatFixed(bytes / (1024 * 1024), 1, locale)} MB`;
}

/**
 * A story's text as paragraphs and links, from plain text. The server sends
 * text only (markup is stripped before it leaves); this splits it on blank
 * lines and finds https links, so nothing in a story can become markup on
 * the page. A link keeps its trailing punctuation outside it.
 */
export type Segment =
  { kind: "text"; text: string } | { kind: "link"; href: string };

const URL_PATTERN = /https:\/\/[^\s<>"'`]+/g;
const TRAILING = /[.,;:!?)\]]+$/;

export function paragraphs(body: string): string[] {
  return body
    .replace(/\r\n?/g, "\n")
    .split(/\n{2,}/)
    .map((p) => p.trim())
    .filter(Boolean);
}

export function segments(paragraph: string): Segment[] {
  const out: Segment[] = [];
  let last = 0;
  for (const match of paragraph.matchAll(URL_PATTERN)) {
    const start = match.index ?? 0;
    let href = match[0];
    const trailing = href.match(TRAILING)?.[0] ?? "";
    href = href.slice(0, href.length - trailing.length);
    if (start > last)
      out.push({ kind: "text", text: paragraph.slice(last, start) });
    out.push({ kind: "link", href });
    last = start + href.length;
  }
  if (last < paragraph.length)
    out.push({ kind: "text", text: paragraph.slice(last) });
  return out;
}

/**
 * A story's body as its readers get it: the server's rule, applied to the
 * editor's preview so the preview shows what will be read. It removes an HTML
 * comment, or a tag (`<`, an optional `/`, an ASCII letter, anything but `<`
 * or `>`, then `>`), repeated until nothing changes, so removing one tag
 * cannot leave another behind. A `<` that opens neither stays, as in
 * "Budget<2000 birr". Never use it on what is saved: the server keeps the
 * text as written and cleans it for each reader.
 */
export function withoutMarkup(text: string): string {
  let before: string;
  do {
    before = text;
    text = text
      .replace(/<!--[\s\S]*?-->/g, "")
      .replace(/<\/?[a-zA-Z][^<>]*>/g, "");
  } while (text !== before);
  return text;
}
