"use client";

import { Fragment, type MouseEvent, type ReactNode } from "react";
import Link from "next/link";
import { Edit, Trash2 } from "lucide-react";
import { Button } from "@/components/ui/button";
import { EmptyState } from "@/components/shared/empty-state";
import { useT } from "@/lib/i18n/useT";
import { useIsPhone } from "@/lib/hooks/useMediaQuery";

/**
 * The shared primitive for the many small, non-paginated tables across the app
 * (settings lists, org structure, config screens). For large, sortable,
 * selectable data grids use `DataTable` instead; this is deliberately lighter.
 *
 * It exists to end the pattern of every screen hand-rolling its own `<table>`
 * with subtly different markup. Accessibility is built in: `scope="col"`
 * headers and accessible names on the icon-only row actions — both of which the
 * hand-rolled copies routinely omitted.
 */
export type ColumnAlign = "left" | "right" | "center";

/** What a column is sorted by, as `aria-sort` states it. */
export type ColumnSort = "ascending" | "descending";

type EmptyProps = Parameters<typeof EmptyState>[0];

/**
 * A mouse click anywhere on a row follows the row's primary control, unless
 * it landed on a control of its own.
 */
function followPrimary(e: MouseEvent<HTMLElement>) {
  const target = e.target as HTMLElement;
  if (target.closest("a, button, input, select, textarea, label")) return;
  e.currentTarget.querySelector<HTMLElement>("[data-row-primary]")?.click();
}

const PRIMARY_CLASS =
  "block w-full rounded-sm text-left text-inherit no-underline hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring";

/**
 * The control that makes a row open. A real link when the row has an `href`
 * (middle-click and Ctrl-click work), a real button otherwise; either one is
 * what the keyboard reaches. The row itself is not a button, because it holds
 * the row's own Edit and Delete buttons (W-16).
 */
function PrimaryControl({
  row,
  children,
}: {
  row: Pick<SimpleTableRow, "href" | "onClick">;
  children: ReactNode;
}) {
  if (row.href) {
    return (
      <Link href={row.href} data-row-primary className={PRIMARY_CLASS}>
        {children}
      </Link>
    );
  }
  if (row.onClick) {
    return (
      <button
        type="button"
        data-row-primary
        onClick={row.onClick}
        className={PRIMARY_CLASS}
      >
        {children}
      </button>
    );
  }
  return <>{children}</>;
}

const ALIGN_CLASS: Record<ColumnAlign, string> = {
  left: "text-left",
  right: "text-right",
  center: "text-center",
};

export interface SimpleTableRow {
  key: string;
  cells: ReactNode[];
  /** Convenience edit/delete actions; rendered in a trailing actions column. */
  onEdit?: () => void;
  onDelete?: () => void;
  /** Fully custom action content, if edit/delete aren't the right verbs. */
  actions?: ReactNode;
  /** Extra classes on the row — e.g. a background tint for an error/flagged row. */
  className?: string;
  /**
   * Opens a detail page. The first cell becomes a real link, so it can be
   * opened in a new tab; the rest of the row follows a mouse click on it.
   */
  href?: string;
  /**
   * Opens something that is not a page. The first cell becomes a real button;
   * the rest of the row follows a mouse click on it.
   */
  onClick?: () => void;
}

export function TableRowActions({
  onEdit,
  onDelete,
}: {
  onEdit?: () => void;
  onDelete?: () => void;
}) {
  const { t } = useT();
  return (
    <div className="flex justify-end gap-1">
      {onEdit && (
        <Button
          size="sm"
          variant="ghost"
          className="h-7 w-7 p-0"
          onClick={onEdit}
        >
          <Edit className="h-3.5 w-3.5" />
          <span className="sr-only">{t("common.edit", "Edit")}</span>
        </Button>
      )}
      {onDelete && (
        <Button
          size="sm"
          variant="ghost"
          className="h-7 w-7 p-0"
          onClick={onDelete}
        >
          <Trash2 className="h-3.5 w-3.5 text-destructive" />
          <span className="sr-only">{t("common.delete", "Delete")}</span>
        </Button>
      )}
    </div>
  );
}

export function SimpleTable({
  headers,
  rows,
  align,
  colClassName,
  caption,
  maxHeight,
  footerCells,
  mobileCards = false,
  empty,
  numeric,
  sorted,
}: {
  /** Column headers. Usually plain text, but a matrix-style table (e.g. a
   *  preference grid) can pass richer content — an icon + label stacked
   *  vertically, a badge, etc. */
  headers: ReactNode[];
  rows: SimpleTableRow[];
  /** Per-column text alignment (defaults to left). The actions column is always right. */
  align?: ColumnAlign[];
  /** Per-column extra classes on both header and cells — e.g. `hidden sm:table-cell`. */
  colClassName?: string[];
  /** Screen-reader label for the table; visually hidden. */
  caption?: string;
  /** Bounds the table to a scrollable height with a sticky header — for large,
   *  ad-hoc result grids (e.g. a generated report) where the row count isn't
   *  paginated. Accepts any CSS height, e.g. `"calc(100vh-280px)"`. */
  maxHeight?: string;
  /** A trailing `<tfoot>` row — e.g. totals for a financial/journal table.
   *  One cell per column (any actions column is left blank automatically). */
  footerCells?: ReactNode[];
  /**
   * Below the `sm` breakpoint, draw each row as a card instead of a table row:
   * the first cell is the card's title and every other cell is a labelled
   * line, with its header as the label. For lists people read on a phone,
   * where a wide table scrolled sideways (FRONTEND_REDESIGN_PLAN.md, problem
   * 4). Leave it off for matrix-style grids, which read better as a table.
   */
  mobileCards?: boolean;
  /** Shown in place of the rows when there are none. */
  empty?: EmptyProps;
  /**
   * Per-column: figures. Right-aligned (unless `align` says otherwise) and
   * `tabular-nums`, so the digits line up.
   */
  numeric?: boolean[];
  /** Per-column: which column the rows are sorted by, and which way, as `aria-sort`. */
  sorted?: (ColumnSort | undefined)[];
}) {
  const { t } = useT();
  const isPhone = useIsPhone();
  const hasActions = rows.some((r) => r.onEdit || r.onDelete || r.actions);
  const alignClass = (i: number) =>
    ALIGN_CLASS[align?.[i] ?? (numeric?.[i] ? "right" : "left")];
  const colClass = (i: number) =>
    `${colClassName?.[i] ?? ""}${numeric?.[i] ? " tabular-nums" : ""}`;
  const showEmpty = Boolean(empty) && rows.length === 0;

  const table = (
    <div
      // `relative` is load-bearing, not cosmetic. Tailwind's `sr-only` is
      // `position: absolute`, and an absolutely-positioned element is clipped
      // by a scroll container only if that container is its containing block.
      // Without `relative` here, the `sr-only` labels inside the row action
      // buttons resolved against `<html>` instead — so on a table wider than
      // the viewport they sat at the table's full width (x=467 on a 375px
      // screen), escaped this scroller, and gave the whole *page* a horizontal
      // scrollbar. `ui/table.tsx` already gets this right.
      className="relative overflow-x-auto"
      style={maxHeight ? { maxHeight, overflowY: "auto" } : undefined}
    >
      <table className="w-full">
        {caption && <caption className="sr-only">{caption}</caption>}
        <thead className={maxHeight ? "sticky top-0 z-10 bg-muted" : undefined}>
          <tr className="border-b bg-muted/50">
            {headers.map((h, i) => (
              <th
                key={i}
                scope="col"
                aria-sort={sorted?.[i]}
                className={`px-4 py-3 text-xs font-medium text-muted-foreground ${alignClass(i)} ${colClass(i)}`}
              >
                {h}
              </th>
            ))}
            {hasActions && (
              <th
                scope="col"
                className="px-4 py-3 text-right text-xs font-medium text-muted-foreground"
              >
                {t("common.actions", "Actions")}
              </th>
            )}
          </tr>
        </thead>
        <tbody>
          {showEmpty && empty && (
            <tr>
              <td colSpan={headers.length + (hasActions ? 1 : 0)}>
                <EmptyState {...empty} />
              </td>
            </tr>
          )}
          {rows.map((row) => (
            <tr
              key={row.key}
              // Not role="button" (W-16): the row holds its own buttons, and
              // Enter on one of them must not open the row. A mouse click
              // anywhere on it follows the first cell's real link or button,
              // which is what the keyboard reaches.
              onClick={row.href || row.onClick ? followPrimary : undefined}
              className={`border-b last:border-0 hover:bg-muted/30 ${row.href || row.onClick ? "cursor-pointer" : ""} ${row.className ?? ""}`}
            >
              {row.cells.map((c, i) => (
                <td
                  key={i}
                  className={`px-4 py-3 text-sm text-foreground ${alignClass(i)} ${colClass(i)}`}
                >
                  {i === 0 ? <PrimaryControl row={row}>{c}</PrimaryControl> : c}
                </td>
              ))}
              {hasActions && (
                <td className="px-4 py-3 text-right">
                  {row.actions ?? (
                    <TableRowActions
                      onEdit={row.onEdit}
                      onDelete={row.onDelete}
                    />
                  )}
                </td>
              )}
            </tr>
          ))}
        </tbody>
        {footerCells && (
          <tfoot className="border-t bg-muted/50 font-medium">
            <tr>
              {footerCells.map((c, i) => (
                <td
                  key={i}
                  className={`px-4 py-3 text-sm text-foreground ${alignClass(i)} ${colClass(i)}`}
                >
                  {c}
                </td>
              ))}
              {hasActions && <td />}
            </tr>
          </tfoot>
        )}
      </table>
    </div>
  );

  // One layout at a time, chosen by the window width. These lists render after
  // their data arrives in the browser, so the width is already known and no
  // table flashes before the cards.
  if (!mobileCards || !isPhone) return table;

  const card = (
    cells: ReactNode[],
    key: string,
    extra?: Partial<SimpleTableRow>,
  ) => (
    <li
      key={key}
      onClick={extra?.href || extra?.onClick ? followPrimary : undefined}
      className={`rounded-lg border border-border bg-card p-3 ${extra?.href || extra?.onClick ? "cursor-pointer" : ""} ${extra?.className ?? ""}`}
    >
      <div className="text-sm font-medium text-foreground">
        {extra ? (
          <PrimaryControl row={extra}>{cells[0]}</PrimaryControl>
        ) : (
          cells[0]
        )}
      </div>
      {cells.length > 1 && (
        <dl className="mt-2 grid grid-cols-[minmax(0,auto)_minmax(0,1fr)] gap-x-3 gap-y-1 text-sm">
          {cells.slice(1).map((c, i) => (
            <Fragment key={i}>
              <dt className="text-muted-foreground">{headers[i + 1]}</dt>
              <dd className="min-w-0 break-words text-foreground">{c}</dd>
            </Fragment>
          ))}
        </dl>
      )}
      {extra && (extra.actions || extra.onEdit || extra.onDelete) && (
        <div className="mt-2 flex justify-end border-t border-border pt-2">
          {extra.actions ?? (
            <TableRowActions onEdit={extra.onEdit} onDelete={extra.onDelete} />
          )}
        </div>
      )}
    </li>
  );

  if (showEmpty && empty) return <EmptyState {...empty} />;

  return (
    <ul className="space-y-2" aria-label={caption}>
      {rows.map((row) => card(row.cells, row.key, row))}
      {footerCells &&
        card(footerCells, "__footer", { className: "bg-muted/50" })}
    </ul>
  );
}
