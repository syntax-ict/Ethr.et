"use client";

import { Alert } from "@/components/ui/alert";
import Link from "next/link";
import { HowItWorks } from "@/components/patterns/SettingRow";
import { useDateFormatters } from "@/lib/hooks/useTenantTimezone";
import { useT } from "@/lib/i18n/useT";
import type { Device } from "@/features/devices/api";
import { AllowAddressButton } from "@/features/devices/components/allow-address-button";

/**
 * What a terminal that only sends can honestly say about itself: when ETHR
 * last heard from it, or that it has not yet. Such a terminal is never probed,
 * so a Test button would only repeat this. A quiet one (heard from today, not
 * just now) says why ETHR cannot tell more.
 */
export function DeviceHeardLine({
  device,
  showSetupLink = false,
}: {
  device: Pick<Device, "last_sync_at" | "public_id" | "status">;
  /** On the list card the setup steps are one click away, on the device page. */
  showSetupLink?: boolean;
}) {
  const { t } = useT();
  const { timeAgo } = useDateFormatters();

  if (!device.last_sync_at) {
    return (
      <div className="space-y-1">
        <p>{t("devices_page.never_heard")}</p>
        <p>{t("devices_page.never_heard_help")}</p>
        <HowItWorks>{t("devices_page.never_heard_details")}</HowItWorks>
        {showSetupLink && (
          <Link
            href={`/devices/${device.public_id}`}
            className="font-medium text-foreground underline"
          >
            {t("devices_page.show_setup")}
          </Link>
        )}
      </div>
    );
  }

  if (device.status === "quiet") {
    return (
      <p>
        {t("devices_page.quiet_hint", undefined, {
          time: timeAgo(device.last_sync_at),
        })}
      </p>
    );
  }

  return (
    <p>
      {t("devices_page.last_heard", undefined, {
        time: timeAgo(device.last_sync_at),
      })}
    </p>
  );
}

/** Shown only when the terminal has been seen posting while nobody used it. */
export function DeviceKeepAliveLine({
  lastKeepaliveAt,
}: {
  lastKeepaliveAt: string | null | undefined;
}) {
  const { t } = useT();
  const { timeAgo } = useDateFormatters();

  if (!lastKeepaliveAt) return null;

  return (
    <p className="text-xs">
      {t("devices_page.keepalive_seen", undefined, {
        time: timeAgo(lastKeepaliveAt),
      })}
    </p>
  );
}

const REJECTION_REASONS = [
  "token_retired",
  "token_truncated",
  "token_missing",
  "ip_not_allowed",
] as const;

/**
 * The terminal called and was refused, traced to this device by the server:
 * it sent a token this device had before, the start of its token, or no
 * token. Absent once the terminal has been heard from since.
 */
export function WebhookRejectedLine({
  rejected,
  devicePublicId,
}: {
  rejected: Device["webhook_rejected"];
  /** Given, a refusal for an address not on the allowlist offers to add it. */
  devicePublicId?: string;
}) {
  const { t } = useT();
  const { timeAgo } = useDateFormatters();

  if (
    !rejected ||
    !(REJECTION_REASONS as readonly string[]).includes(rejected.reason)
  ) {
    return null;
  }

  return (
    <Alert variant="warning" role="status" className="mt-2">
      <div className="space-y-1">
        <p className="font-medium">
          {t("devices_page.rejected.title", undefined, {
            time: timeAgo(rejected.at),
          })}
        </p>
        <p>
          {t(`devices_page.rejected.${rejected.reason}`, undefined, {
            ip: rejected.ip ?? "?",
          })}
        </p>
        {rejected.reason === "ip_not_allowed" && devicePublicId && (
          <AllowAddressButton
            devicePublicId={devicePublicId}
            ip={rejected.ip}
          />
        )}
      </div>
    </Alert>
  );
}

/** Why a pull failed, in the reader's language: the advice for a coded cause. */
const HINTED_CODES = [
  "sdk_port",
  "refused",
  "timeout",
  "dns",
  "auth",
  "http",
  "unreachable",
] as const;

/**
 * Causes after which a Hikvision terminal may simply be on an office network
 * ETHR cannot reach, which only that vendor has a setting for.
 */
const OFFICE_NETWORK_CODES = [
  "sdk_port",
  "refused",
  "timeout",
  "auth",
  "unreachable",
];

/**
 * The dictionary keys of a cause's advice, in reading order: the
 * vendor-neutral hint, then what is true of a Hikvision terminal only (ETHR
 * signs in with Basic while many need Digest; the office network setting).
 * Empty when there is nothing to advise.
 */
export function syncErrorHintKeys(
  code: string | null | undefined,
  adapterType: string | null | undefined,
): string[] {
  if (!code || !(HINTED_CODES as readonly string[]).includes(code)) {
    return [];
  }
  const keys = [`device_error.hint.${code}`];
  if (adapterType === "hikvision") {
    if (code === "auth") keys.push("device_error.hikvision.digest");
    if (OFFICE_NETWORK_CODES.includes(code)) {
      keys.push("device_error.hikvision.office_network");
    }
  }
  return keys;
}

export function SyncErrorHint({
  code,
  adapterType,
}: {
  code: string | null | undefined;
  adapterType: string | null | undefined;
}) {
  const { t } = useT();
  const keys = syncErrorHintKeys(code, adapterType);

  return keys.length > 0 ? <>{keys.map((k) => t(k)).join(" ")}</> : null;
}
