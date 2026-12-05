"use client";

import {
  HandHeart,
  Lightbulb,
  PartyPopper,
  type LucideIcon,
} from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { useT } from "@/lib/i18n/useT";
import { apiErrorMessage } from "@/lib/api/error-message";
import { useOfflineStatus } from "@/lib/hooks/useOfflineStatus";
import {
  ANNOUNCEMENT_REACTIONS,
  announcementReactionLabel,
  type AnnouncementReactionValue,
} from "@/lib/options/announcement";
import { useReactToAnnouncement, type Announcement } from "../api";

const ICONS: Record<AnnouncementReactionValue, LucideIcon> = {
  thanks: HandHeart,
  helpful: Lightbulb,
  congratulations: PartyPopper,
};

/**
 * Three answers to a notice: an icon and a word each, never a glyph. One per
 * person, pressing the chosen one takes it back. The counts are shown to
 * everyone who may open the notice and never say who; a manager it is not
 * addressed to sees the counts and no buttons. Not on cards. On the public
 * news page an anonymous reader sees nothing at all; a reader signed in to the
 * organisation sees the bar there too (`StoryReactions`).
 */
export function ReactionBar({ announcement }: { announcement: Announcement }) {
  const { t } = useT();
  const { isOffline } = useOfflineStatus();
  const react = useReactToAnnouncement(announcement.public_id);

  if (announcement.status !== "published" || !announcement.allow_reactions) {
    return null;
  }
  const counts = announcement.reactions;
  if (!counts) return null;

  if (!announcement.addressed_to_me) {
    const total = ANNOUNCEMENT_REACTIONS.reduce((n, r) => n + counts[r], 0);
    if (total === 0) return null;
    const line = ANNOUNCEMENT_REACTIONS.filter((r) => counts[r] > 0)
      .map((r) =>
        t("announcements.reaction_count", ":label :count", {
          label: announcementReactionLabel(t, r),
          count: counts[r],
        }),
      )
      .join(", ");
    return (
      <p className="mt-6 text-sm text-muted-foreground">
        {t("announcements.reactions_counts", "Reactions: :counts", {
          counts: line,
        })}
      </p>
    );
  }

  const mine = announcement.my_reaction;

  return (
    <div className="mt-6">
      <div
        role="group"
        aria-label={t("announcements.reactions_label", "React to this notice")}
        className="flex flex-wrap gap-2"
      >
        {ANNOUNCEMENT_REACTIONS.map((reaction) => {
          const Icon = ICONS[reaction];
          const selected = mine === reaction;
          return (
            <Button
              key={reaction}
              type="button"
              size="sm"
              variant={selected ? "default" : "outline"}
              aria-pressed={selected}
              disabled={isOffline}
              onClick={() =>
                react.mutate(selected ? null : reaction, {
                  onError: (error) =>
                    toast.error(
                      apiErrorMessage(
                        error,
                        t(
                          "announcements.reaction_failed",
                          "Your reaction could not be saved. Try again.",
                        ),
                      ),
                    ),
                })
              }
            >
              <Icon className="h-4 w-4" aria-hidden="true" />
              {announcementReactionLabel(t, reaction)}
              <span className="tabular-nums">{counts[reaction]}</span>
            </Button>
          );
        })}
      </div>
      {isOffline && (
        <p className="mt-2 text-xs text-muted-foreground">
          {t(
            "announcements.reactions_offline",
            "You need a connection to react. Try again when you are back online.",
          )}
        </p>
      )}
    </div>
  );
}
