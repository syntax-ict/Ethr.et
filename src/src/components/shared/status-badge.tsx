"use client";

import { Badge } from "@/components/ui/badge";
import { cn } from "@/lib/utils";
import { useT } from "@/lib/i18n/useT";
import {
  statusLabelKeyOf,
  statusToneOf,
  toneClasses,
  type StatusDomain,
} from "@/lib/status/registry";

interface StatusBadgeProps {
  status: string;
  /** For a status whose meaning depends on what it describes, such as a payroll run's `completed`. */
  domain?: StatusDomain;
  /** A word more exact than the registry's, such as a story's "Scheduled for :date". */
  label?: string;
  /** Draw the dot before the label. On by default. */
  dot?: boolean;
  /** Extra classes for the dot, such as a pulse for a live device. */
  dotClassName?: string;
  /**
   * Capitalise each word. On by default, for a raw enum value; turn it off
   * when `label` is already a sentence ("Invited, not activated").
   */
  capitalize?: boolean;
  className?: string;
}

/**
 * Statuses arrive as raw enum values from the API (`on_leave`, `terminated`), and
 * this rendered them verbatim — so every status badge in the product read English
 * regardless of locale, across 16 pages. There is no `t()` call at the call sites
 * to notice, which is why the i18n gate could not see it either.
 *
 * Translating here fixes all of them without touching a single caller. The
 * humanised value stays as the fallback, so a status with no key yet still renders
 * readably instead of leaking a bare key like `status.foo` into the UI.
 */
export function StatusBadge({
  status,
  domain,
  label,
  dot: showDot = true,
  dotClassName,
  capitalize = true,
  className,
}: StatusBadgeProps) {
  const { t } = useT();
  // One table for every status colour in the app: lib/status/registry.ts.
  const tone = toneClasses(statusToneOf(status, domain));
  const dot = showDot ? tone.dot : "";
  const humanized = status.replace(/_/g, " ");

  return (
    <Badge
      variant="outline"
      className={cn(
        "border-0 gap-1.5 font-medium",
        capitalize && "capitalize",
        tone.badge,
        className,
      )}
    >
      {dot && (
        <span
          className={cn(
            "inline-block h-1.5 w-1.5 shrink-0 rounded-full",
            dot,
            dotClassName,
          )}
          aria-hidden
        />
      )}
      {label ?? t(statusLabelKeyOf(status, domain), humanized)}
    </Badge>
  );
}
