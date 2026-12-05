"use client";

import { useMemo } from "react";
import { useAnnouncement } from "@/features/announcements/api";
import { ReactionBar } from "@/features/announcements/components/reaction-bar";
import { useHydrated } from "@/lib/hooks/useHydrated";
import { readOfflineIdentity } from "@/features/auth/offline-identity";

/**
 * Reactions on a public story, for a reader signed in to this organisation.
 *
 * The page is public and its readers are mostly anonymous, so nothing here may
 * cost them anything: no request is sent unless this browser kept an identity
 * for this very organisation, and any refusal (signed out, session lapsed and
 * not renewable, not addressed, not found) renders nothing and never leaves the
 * page. The kept identity only decides whether to ask; the server decides what
 * the reader may see.
 */
export function StoryReactions({
  publicId,
  organisation,
}: {
  publicId: string;
  /** The organisation this page belongs to, when the address names it. */
  organisation: string | null;
}) {
  const hydrated = useHydrated();
  // localStorage exists only in the browser: read after hydration.
  const signedIn = useMemo(() => {
    if (!hydrated) return false;
    const identity = readOfflineIdentity();
    if (identity === null) return false;
    if (organisation === null) return true;
    return (
      identity.tenant?.subdomain?.toLowerCase() === organisation.toLowerCase()
    );
  }, [hydrated, organisation]);

  const story = useAnnouncement(publicId, { quiet: true, enabled: signedIn });
  if (!signedIn || !story.data) return null;

  return <ReactionBar announcement={story.data} />;
}
