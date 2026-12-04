"use client";

import { CheckCircle2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { useT } from "@/lib/i18n/useT";
import { useDateFormatters } from "@/lib/hooks/useTenantTimezone";
import { useOfflineStatus } from "@/lib/hooks/useOfflineStatus";
import { apiErrorMessage } from "@/lib/api/error-message";
import { useAcknowledgeAnnouncement, type Announcement } from "../api";

/**
 * The reader's acknowledgement of a notice that asks for one. The button
 * waits for the server: an acknowledgement is a record HR may rely on, so it
 * is never shown as given before it is saved, and it needs a connection.
 *
 * It is a record that this person opened this text and said they understood
 * it. It is not a signature, and nothing here calls it one.
 */
export function AcknowledgePanel({
  announcement,
}: {
  announcement: Announcement;
}) {
  const { t } = useT();
  const { formatDateTime } = useDateFormatters();
  const { isOffline } = useOfflineStatus();
  const acknowledge = useAcknowledgeAnnouncement();

  if (!announcement.requires_acknowledgement) return null;
  // A manager reads notices addressed to others; only the people it is
  // addressed to are asked.
  if (!announcement.addressed_to_me) return null;
  // A manager reading a draft or a scheduled notice has nothing to acknowledge yet.
  if (announcement.status !== "published") return null;

  if (announcement.my_acknowledged_at) {
    return (
      <p
        role="status"
        className="mt-6 flex items-center gap-2 rounded-lg border border-border bg-success-soft p-3 text-sm text-success-on-soft"
      >
        <CheckCircle2 className="h-4 w-4 shrink-0" aria-hidden="true" />
        {t("announcements.acknowledged_on", "You acknowledged this on :when", {
          when: formatDateTime(announcement.my_acknowledged_at),
        })}
      </p>
    );
  }

  return (
    <div className="mt-6 rounded-lg border border-border bg-muted/40 p-4">
      <p className="text-sm text-foreground">
        {t(
          "announcements.needs_acknowledgement_note",
          "This notice asks you to confirm that you have read it.",
        )}
      </p>
      <Button
        type="button"
        className="mt-3 h-auto min-h-9 whitespace-normal text-left"
        disabled={isOffline || acknowledge.isPending}
        onClick={() =>
          acknowledge.mutate(announcement.public_id, {
            onError: (error) =>
              toast.error(
                apiErrorMessage(
                  error,
                  t(
                    "announcements.acknowledge_failed",
                    "Your acknowledgement could not be saved. Try again.",
                  ),
                ),
              ),
          })
        }
      >
        {t("announcements.acknowledge", "I have read and understood this")}
      </Button>
      {isOffline && (
        <p className="mt-2 text-xs text-muted-foreground">
          {t(
            "announcements.acknowledge_offline",
            "You need a connection to acknowledge. Try again when you are back online.",
          )}
        </p>
      )}
    </div>
  );
}
