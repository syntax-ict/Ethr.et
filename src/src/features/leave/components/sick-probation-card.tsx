"use client";

import { Stethoscope } from "lucide-react";
import { toast } from "sonner";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { Switch } from "@/components/ui/switch";
import { ErrorState } from "@/components/shared/error-state";
import { SettingRow } from "@/components/patterns/SettingRow";
import { useSaveStatus } from "@/components/shared/save-status";
import { useSettings, useUpdateSettings } from "@/features/settings/api";
import { apiErrorMessage } from "@/lib/api/error-message";
import { usePermissions } from "@/lib/hooks/usePermissions";
import { useT } from "@/lib/i18n/useT";

/**
 * Whether sick leave taken in probation is paid. Off (the default): it is paid
 * as an ordinary Art. 85 request. On: a request inside probation is unpaid and
 * is not counted as Art. 85 sick leave. The API writes the day it was switched
 * on, so days approved before stay paid.
 */
export function SickProbationCard() {
  const { t } = useT();
  const { can } = usePermissions();
  const { data, isLoading, isError, refetch } = useSettings();
  const save = useUpdateSettings();
  const { announceSaved, announceError } = useSaveStatus();

  const on = data?.leave?.sick_probation_unpaid ?? false;

  function change(checked: boolean) {
    save.mutate(
      { sick_leave_probation_unpaid: checked },
      {
        onSuccess: () => {
          const message = t("leave_types_page.sick_probation_saved", "Saved");
          toast.success(message);
          announceSaved(message);
        },
        onError: (err) => {
          const message = apiErrorMessage(
            err,
            t(
              "leave_types_page.sick_probation_save_failed",
              "Could not save this setting",
            ),
          );
          toast.error(message);
          announceError(err, message);
        },
      },
    );
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle className="text-base flex items-center gap-2">
          <Stethoscope className="h-4 w-4" aria-hidden="true" />
          {t("leave_types_page.sick_probation_card", "Sick leave")}
        </CardTitle>
      </CardHeader>
      <CardContent>
        {isLoading ? (
          <Skeleton className="h-16 w-full" />
        ) : isError ? (
          <ErrorState compact onRetry={() => refetch()} />
        ) : (
          <SettingRow
            id="sick_leave_probation_unpaid"
            title={t(
              "leave_types_page.sick_probation_title",
              "Sick leave in probation is unpaid",
            )}
            description={t(
              "leave_types_page.sick_probation_help",
              "Off: sick days in probation are paid. On: they are unpaid and not counted as Art. 85 sick leave.",
            )}
            details={t(
              "leave_types_page.sick_probation_details",
              "Probation ends on the person's 60th working day or their probation date, whichever comes first. A request that runs across that day is refused: file it as two. The setting counts from the day you switch it on, so days approved before stay paid.",
            )}
          >
            <Switch
              checked={on}
              onCheckedChange={change}
              disabled={!can.manageSettings || save.isPending}
            />
          </SettingRow>
        )}
        {!can.manageSettings && (
          <p className="mt-2 text-xs text-muted-foreground">
            {t(
              "leave_types_page.sick_probation_admin_only",
              "Only an organisation admin can change this.",
            )}
          </p>
        )}
      </CardContent>
    </Card>
  );
}
