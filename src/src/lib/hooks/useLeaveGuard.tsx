"use client";

import { useCallback } from "react";
import { useRouter } from "next/navigation";
import { useConfirm } from "@/components/shared/use-confirm";
import { useT } from "@/lib/i18n/useT";
import { useUnsavedChangesWarning } from "./useUnsavedChangesWarning";

/**
 * Asks before a form with unsaved changes is left: a tab close or refresh (the
 * browser's own prompt), a click on a link to another page (the app's dialog),
 * and, through `askDiscard`, a Cancel or close the form handles itself.
 *
 *   const { askDiscard, confirmDialog } = useLeaveGuard(dirty);
 *   async function cancel() { if (!dirty || (await askDiscard())) close(); }
 *   return <>{...}{confirmDialog}</>;
 *
 * `dirty` must be false once nothing differs from what was loaded or saved,
 * so a route change made in code after a save is never asked about.
 */
export function useLeaveGuard(dirty: boolean) {
  const { t } = useT();
  const router = useRouter();
  const { requestConfirm, confirmDialog } = useConfirm();

  /** Resolves true when the person chose to lose their changes. */
  const askDiscard = useCallback(
    () =>
      requestConfirm({
        title: t("common.unsaved_title", "Leave without saving?"),
        description: t("common.unsaved_desc", "What you changed will be lost."),
        confirmLabel: t("common.unsaved_leave", "Leave"),
        cancelLabel: t("common.unsaved_stay", "Keep editing"),
      }),
    [requestConfirm, t],
  );

  const leaveTo = useCallback(
    async (href: string) => {
      if (await askDiscard()) router.push(href);
    },
    [askDiscard, router],
  );
  useUnsavedChangesWarning(dirty, leaveTo);

  return { askDiscard, confirmDialog };
}
