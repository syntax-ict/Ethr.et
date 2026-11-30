"use client";

import { useId, useState, type ReactNode } from "react";
import { AlertTriangle, Loader2 } from "lucide-react";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Button } from "@/components/ui/button";
import { Textarea } from "@/components/ui/textarea";
import { FormField } from "@/components/patterns/FormField";
import { useT } from "@/lib/i18n/useT";

interface ReasonDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: string;
  /** Who will read the reason, and why it matters. */
  description?: string;
  label: string;
  hint?: string;
  placeholder?: string;
  /** The verb that does it ("Reject"). */
  confirmLabel: string;
  loading?: boolean;
  /** The API's own limit for a rejection reason is 1000 characters. */
  maxLength?: number;
  /** Fewest characters (after trimming) that count as a reason. */
  minLength?: number;
  /** A refusal the server sent back for the reason field, shown under it. */
  error?: string;
  /** Red confirm button and warning tint. Off for a change that is not a refusal. */
  destructive?: boolean;
  /** What the action does, in one sentence, shown above the reason. */
  consequence?: string;
  /** Fields of the change itself, above the reason. */
  children?: ReactNode;
  onConfirm: (reason: string) => void;
}

/**
 * Asks why before a refusal is recorded.
 *
 * A refusal reaches the person refused, so "why" is the useful part. Three
 * screens collected a reason each with their own copy of this dialog, and the
 * team leave list collected none: it sent the literal English word
 * "Rejected" for every refusal (FRONTEND_REDESIGN_PLAN.md, problem 2).
 *
 * The reason is required and trimmed, and the confirm button stays off until
 * there is one. The field clears each time the dialog opens, so one person's
 * reason never pre-fills the next refusal.
 */
export function ReasonDialog({
  open,
  onOpenChange,
  title,
  description,
  label,
  hint,
  placeholder,
  confirmLabel,
  loading = false,
  maxLength = 1000,
  minLength = 1,
  error,
  destructive = true,
  consequence,
  children,
  onConfirm,
}: ReasonDialogProps) {
  const { t } = useT();
  const id = useId();
  const [reason, setReason] = useState("");

  // Clear the field each time the dialog opens. Adjusted during render, not in
  // an effect, so the old text never paints for a frame first
  // (https://react.dev/learn/you-might-not-need-an-effect).
  const [wasOpen, setWasOpen] = useState(open);
  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) setReason("");
  }

  const trimmed = reason.trim();

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        if (loading) return;
        onOpenChange(next);
      }}
    >
      <DialogContent
        className="max-h-[90vh] overflow-y-auto"
        {...(description ? {} : { "aria-describedby": undefined })}
      >
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
          {description && <DialogDescription>{description}</DialogDescription>}
        </DialogHeader>

        {children}

        {consequence && (
          <div
            className={
              destructive
                ? "rounded-lg border border-destructive/30 bg-destructive/5 p-3"
                : "rounded-lg border border-border bg-muted p-3"
            }
          >
            <div className="flex items-start gap-2">
              <AlertTriangle
                className={
                  destructive
                    ? "mt-0.5 h-4 w-4 shrink-0 text-destructive"
                    : "mt-0.5 h-4 w-4 shrink-0 text-muted-foreground"
                }
                aria-hidden="true"
              />
              <p className="text-sm text-foreground">{consequence}</p>
            </div>
          </div>
        )}

        <FormField id={id} label={label} required hint={hint} error={error}>
          <Textarea
            rows={3}
            value={reason}
            maxLength={maxLength}
            onChange={(e) => setReason(e.target.value)}
            placeholder={placeholder}
          />
        </FormField>

        <DialogFooter>
          <Button
            variant="outline"
            onClick={() => onOpenChange(false)}
            disabled={loading}
          >
            {t("common.cancel", "Cancel")}
          </Button>
          <Button
            variant={destructive ? "destructive" : "default"}
            onClick={() => onConfirm(trimmed)}
            disabled={loading || trimmed.length < Math.max(1, minLength)}
          >
            {loading && (
              <Loader2
                className="mr-2 h-3 w-3 animate-spin"
                aria-hidden="true"
              />
            )}
            {confirmLabel}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
