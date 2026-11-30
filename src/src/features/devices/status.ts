import { statusClasses } from "@/lib/status/registry";

/**
 * What a device's stored status looks like, once, for the list, the device page
 * and the health dashboard, which each kept their own copy and had drifted
 * (offline was grey on two pages and muted on the third).
 *
 * `quiet` is a terminal that only sends, heard from in the last day but not
 * the last 15 minutes. It is not an alarm, so it takes the info tone, which
 * neither of the states it sits between (success, neutral) uses for a device.
 * The colours are the registry's `device` domain; this file keeps the words.
 */
export type DeviceStatusKey =
  "online" | "quiet" | "offline" | "error" | "pending";

const LABEL_KEYS: Record<DeviceStatusKey, string> = {
  online: "devices_page.online",
  quiet: "devices_page.quiet",
  offline: "devices_page.offline",
  error: "devices_page.error",
  pending: "devices_page.pending",
};

function known(status: string): status is DeviceStatusKey {
  return Object.prototype.hasOwnProperty.call(LABEL_KEYS, status);
}

/** The dictionary key of the label, or null for a status this build does not know. */
export function deviceStatusLabelKey(status: string): string | null {
  return known(status) ? LABEL_KEYS[status] : null;
}

export function deviceStatusBadgeClass(status: string): string {
  return known(status)
    ? `border-0 ${statusClasses(status, "device").badge}`
    : "";
}

export function deviceStatusDotClass(status: string): string {
  if (!known(status)) return "bg-muted-foreground";
  const { solid } = statusClasses(status, "device");
  // A terminal that is sending right now pulses; the others sit still.
  return status === "online" ? `${solid} animate-pulse` : solid;
}
