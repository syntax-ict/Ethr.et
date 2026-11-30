"use client";

import { StatusBadge } from "@/components/shared/status-badge";
import { useT } from "@/lib/i18n/useT";
import { isCurrentStaff } from "../sign-in";
import type { Employee } from "../types";

/**
 * A quiet note beside a person who cannot sign in yet: nobody has given them
 * a way to, or they were invited and have not finished. Nothing for anyone
 * else, and nothing when the list did not say (`sign_in` is only on the
 * employees list).
 */
export function SignInBadge({
  state,
  status,
}: {
  state: Employee["sign_in"];
  status?: string | null;
}) {
  const { t } = useT();

  // Someone who has left needs no way in, so the note would only be noise.
  if (!isCurrentStaff(status)) return null;

  if (state === "none") {
    return (
      <StatusBadge
        status="none"
        domain="sign_in"
        label={t("employees.sign_in.none", "No sign-in")}
        dot={false}
        capitalize={false}
        className="font-normal"
      />
    );
  }

  if (state === "invited") {
    return (
      <StatusBadge
        status="invited"
        domain="sign_in"
        label={t("employees.sign_in.invited", "Invited, not activated")}
        dot={false}
        capitalize={false}
        className="font-normal"
      />
    );
  }

  return null;
}
