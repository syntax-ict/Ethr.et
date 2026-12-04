import type { Announcement } from "./api";

/**
 * A published story the signed-in reader has not opened. Only for one
 * addressed to them: a manager's list holds every notice, and "New" on one
 * meant for another department would be a false prompt.
 */
export function isUnread(a: Announcement): boolean {
  return a.status === "published" && a.addressed_to_me && !a.my_read_at;
}

/** A published story that asks for an acknowledgement the reader has not given. */
export function needsAcknowledgement(a: Announcement): boolean {
  return (
    a.status === "published" &&
    a.addressed_to_me &&
    a.requires_acknowledgement &&
    !a.my_acknowledged_at
  );
}
