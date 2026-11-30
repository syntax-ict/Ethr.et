"use client";

import { useId } from "react";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Loader2 } from "lucide-react";
import { useT } from "@/lib/i18n/useT";

interface ConfirmDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: string;
  /** Optional: a title that is already the whole question needs no second line. */
  description?: string;
  /**
   * What the action does to data, pay or money, when that needs its own line
   * and must stay visible: shown as an alert under the description.
   */
  consequence?: string;
  /** The confirming button. "Confirm", translated, by default; prefer the verb ("Delete"). */
  confirmLabel?: string;
  /** The dismiss button. "Cancel" by default; say something else when the action itself is a cancellation. */
  cancelLabel?: string;
  variant?: "default" | "destructive";
  loading?: boolean;
  onConfirm: () => void;
}

export function ConfirmDialog({
  open,
  onOpenChange,
  title,
  description,
  consequence,
  confirmLabel,
  cancelLabel,
  variant = "default",
  loading = false,
  onConfirm,
}: ConfirmDialogProps) {
  const { t } = useT();
  const descriptionId = useId();
  const consequenceId = useId();
  // The consequence sits outside the description element, so a screen reader
  // hears it only if aria-describedby names it as well.
  const describedBy =
    [description ? descriptionId : null, consequence ? consequenceId : null]
      .filter(Boolean)
      .join(" ") || undefined;

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      {/* With no description, say so: Radix otherwise warns that the dialog
          points aria-describedby at nothing. */}
      <DialogContent aria-describedby={describedBy}>
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
          {description && (
            <DialogDescription id={descriptionId}>
              {description}
            </DialogDescription>
          )}
        </DialogHeader>
        {consequence && (
          <Alert
            id={consequenceId}
            variant={variant === "destructive" ? "destructive" : "warning"}
          >
            <AlertDescription>{consequence}</AlertDescription>
          </Alert>
        )}
        <DialogFooter>
          <Button
            variant="outline"
            onClick={() => onOpenChange(false)}
            disabled={loading}
          >
            {cancelLabel ?? t("common.cancel", "Cancel")}
          </Button>
          <Button
            variant={variant === "destructive" ? "destructive" : "default"}
            onClick={onConfirm}
            disabled={loading}
          >
            {loading && <Loader2 className="mr-2 h-4 w-4 animate-spin" />}
            {confirmLabel ?? t("common.confirm", "Confirm")}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
