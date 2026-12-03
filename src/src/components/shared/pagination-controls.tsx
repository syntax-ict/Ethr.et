"use client";

import { useEffect } from "react";
import { ChevronLeft, ChevronRight } from "lucide-react";
import { Button } from "@/components/ui/button";
import { useT } from "@/lib/i18n/useT";

export interface PaginationMeta {
  current_page: number;
  last_page: number;
  per_page?: number;
  total?: number;
  /** First and last record on this page, when the API sends them. */
  from?: number | null;
  to?: number | null;
}

/**
 * Steps a page past the last one back to the last page (a stale `?page=99`
 * link, rows deleted under the reader), and says whether that is happening.
 *
 * `PaginationControls` calls this itself, but a screen draws its empty state
 * INSTEAD of the table and pager when a page is empty, so the pager never
 * mounts and its safeguard never runs: `/employees?page=5` kept showing "No
 * employees found" over a list of 13. A list that keeps its page in the
 * address calls this at the top level of its screen, with the meta of its own
 * query, so it runs whichever of table, empty state or skeleton is drawn.
 *
 * Returns true while the page asked for is past the end, so a screen can treat
 * that one request as loading instead of flashing "no records yet".
 */
export function usePageWithinRange(
  meta: PaginationMeta | undefined,
  onPageChange: (page: number) => void,
): boolean {
  const currentPage = meta?.current_page;
  const lastPage = meta ? Math.max(1, meta.last_page) : undefined;
  const pastEnd =
    currentPage !== undefined &&
    lastPage !== undefined &&
    currentPage > lastPage;
  useEffect(() => {
    if (lastPage !== undefined && pastEnd) {
      onPageChange(lastPage);
    }
    // `onPageChange` is usually an inline closure; the clamp depends on the page.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [currentPage, lastPage]);
  return pastEnd;
}

/**
 * Prev/next controls for the lists that render a raw `<table>` rather than
 * `DataTable` (which has its own built-in pagination).
 *
 * Several such lists held `const [page, setPage] = useState(1)`, passed `page`
 * to the query, and then never rendered anything that could call `setPage` —
 * so every record past the first page was unreachable. ESLint surfaced them as
 * "'setPage' is assigned a value but never used".
 *
 * Renders nothing for a single page, so it can be dropped in unconditionally.
 *
 * A page past the last one (a stale `?page=99` link, rows deleted under the
 * reader) steps back to the last page, so the list never shows "Page 99 of 3".
 *
 * The one pager in the app (FRONTEND_REDESIGN_PLAN.md, Phase 3). Seven lists
 * drew their own, with five different sets of Previous/Next labels; some
 * said "1–25 of 140" and others "Page 1 of 6". This says the range when the
 * API sends `from`, `to` and `total`, and the page otherwise.
 */
export function PaginationControls({
  meta,
  onPageChange,
  disabled = false,
}: {
  meta: PaginationMeta | undefined;
  onPageChange: (page: number) => void;
  disabled?: boolean;
}) {
  const { t } = useT();

  usePageWithinRange(meta, onPageChange);

  if (!meta || meta.last_page <= 1) return null;

  const { current_page: current, last_page: last } = meta;

  return (
    <nav
      aria-label={t("common.pagination", "Pagination")}
      className="print-keep flex items-center justify-between gap-4 border-t border-border-default px-4 py-3"
    >
      <p className="text-xs text-muted-foreground">
        {meta.from != null && meta.to != null && meta.total != null
          ? t("common.showing_range", "Showing :from to :to of :total", {
              from: meta.from,
              to: meta.to,
              total: meta.total,
            })
          : t("common.page_of", "Page {current} of {last}")
              .replace("{current}", String(current))
              .replace("{last}", String(last))}
      </p>
      <div className="flex gap-2">
        <Button
          type="button"
          variant="outline"
          size="sm"
          disabled={disabled || current <= 1}
          onClick={() => onPageChange(current - 1)}
        >
          <ChevronLeft className="mr-1 h-3 w-3" />
          {t("common.previous", "Previous")}
        </Button>
        <Button
          type="button"
          variant="outline"
          size="sm"
          disabled={disabled || current >= last}
          onClick={() => onPageChange(current + 1)}
        >
          {t("common.next", "Next")}
          <ChevronRight className="ml-1 h-3 w-3" />
        </Button>
      </div>
    </nav>
  );
}
