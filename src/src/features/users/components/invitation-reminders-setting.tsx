"use client";

import { toast } from "sonner";
import { Card, CardContent } from "@/components/ui/card";
import { Switch } from "@/components/ui/switch";
import { SettingRow } from "@/components/patterns/SettingRow";
import { useSettings, useUpdateSettings } from "@/features/settings/api";
import { toastError } from "@/lib/errors";
import { usePermissions } from "@/lib/hooks/usePermissions";
import { useT } from "@/lib/i18n/useT";

/**
 * The organisation's choice to remind people who have not activated: another
 * invitation three days after the last one, at most twice. On unless turned off.
 */
export function InvitationRemindersSetting() {
  const { t } = useT();
  const { can } = usePermissions();
  const settings = useSettings();
  const update = useUpdateSettings();

  if (!can.manageSettings || !settings.data) {
    return null;
  }

  const enabled = settings.data.employees.invitation_reminders;

  function change(checked: boolean) {
    update.mutate(
      { invitation_reminders: checked },
      {
        onSuccess: () =>
          toast.success(
            checked
              ? t("users_page.reminders_on", "Reminders turned on")
              : t("users_page.reminders_off", "Reminders turned off"),
          ),
        onError: (e) =>
          toastError(e, t("common.error", "Something went wrong")),
      },
    );
  }

  return (
    <Card>
      <CardContent className="p-4">
        <SettingRow
          id="invitation-reminders"
          title={t("users_page.reminders", "Invitation reminders")}
          description={t(
            "users_page.reminders_hint",
            "Re-invites people who have not activated, three days after the last invitation.",
          )}
          details={t(
            "users_page.reminders_details",
            "At most twice. Only people invited in the last 30 days are reminded, and only after an invitation was sent.",
          )}
        >
          <Switch
            checked={enabled}
            disabled={update.isPending}
            onCheckedChange={change}
          />
        </SettingRow>
      </CardContent>
    </Card>
  );
}
