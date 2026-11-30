"use client";

import { useEffect, useRef, useState } from "react";
import Link from "next/link";
import { BadgeHelp, Download, Loader2, UserPlus } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { ConfirmDialog } from "@/components/shared/confirm-dialog";
import { HowItWorks } from "@/components/patterns/SettingRow";
import {
  EmployeeSearchSelect,
  type PickedEmployee,
} from "@/components/shared/employee-search-select";
import {
  useDismissUnmatchedBadge,
  useUnmatchedBadges,
  type UnmatchedBadge,
} from "@/features/devices/api";
import { useBringInPunches } from "@/features/devices/bring-in";
import { AssignBadgeDialog } from "@/features/devices/components/assign-badge-dialog";
import { BringInProgress } from "@/features/devices/components/bring-in-progress";
import { fetchEmployeeImportTemplate } from "@/features/employees/api";
import { employeeTemplateText } from "@/features/employees/components/import-column-guide";
import {
  SuggestionLine,
  type Suggested,
} from "@/features/devices/components/suggestion-line";
import { buildTemplate, XLSX_MIME } from "@/features/onboarding/v2/xlsx-grid";
import { apiErrorDetail, apiErrorMessage } from "@/lib/api/error-message";
import { useOptionalCalendar } from "@/lib/calendar/calendar-context";
import {
  useDateFormatters,
  useTenantTimezone,
} from "@/lib/hooks/useTenantTimezone";
import { usePermissions } from "@/lib/hooks/usePermissions";
import { useT } from "@/lib/i18n/useT";
import { saveBlob } from "@/lib/utils/csv-export";
import { todayIn } from "@/lib/utils/date";
import { toast } from "sonner";

/**
 * What a badge has to be to become an employee's badge number: the rule
 * StoreEmployeeRequest applies. The held badge column takes 64 characters of
 * anything, so a badge outside it would be refused on the form it prefills.
 */
const BADGE_NUMBER = /^[A-Za-z0-9-]{1,32}$/;

/**
 * The organisation's date the badge was first held, as `Y-m-d`: the hire
 * date its new record starts from. The server sends the UTC time it was
 * stored. A hire date of today would leave every replayed punch before the
 * person's first expected day.
 */
export function heldSinceDate(firstSeen: string, timeZone: string): string {
  const at = new Date(`${firstSeen.replace(" ", "T")}Z`);
  return Number.isNaN(at.getTime())
    ? firstSeen.slice(0, 10)
    : todayIn(timeZone, at);
}

/**
 * How far before the day ETHR received a punch the terminal's own stamp is
 * trusted for a hire date. A terminal that uploads late is a day or two behind;
 * one whose clock reset (to 2000, say) is years behind, and a hire date taken
 * from it would also silence the hired_after warning that exists to catch it.
 */
const TERMINAL_DAY_WINDOW_DAYS = 7;

/**
 * The hire date a new employee made from a held badge starts with: the day the
 * terminal stamped on the first punch when that is no later than the day ETHR
 * received it and within a week of it, otherwise the day it was received. A
 * terminal that uploads late must not push the hire date past its own punches,
 * and one whose clock runs ahead or far behind must not move it at all. Both
 * days are `Y-m-d`, so string order is date order.
 */
export function heldHireDate(
  receivedDay: string,
  terminalDay: string | null | undefined,
): string {
  if (!terminalDay || terminalDay >= receivedDay) return receivedDay;
  const gap =
    (Date.parse(`${receivedDay}T00:00:00Z`) -
      Date.parse(`${terminalDay}T00:00:00Z`)) /
    86_400_000;
  return gap <= TERMINAL_DAY_WINDOW_DAYS ? terminalDay : receivedDay;
}

/**
 * The first word of the name a terminal sent, to open the picker already
 * searched. The given name alone, because the father's name is where
 * spellings differ most, and the picker's search is one match on the text.
 */
export function givenName(name: string | null | undefined): string | undefined {
  const first = name?.trim().split(/\s+/)[0];
  return first ? first : undefined;
}

/**
 * Badges a device sent that no employee matched, with the punches held for
 * them. Until 2026-10-20 those punches were dropped; now assigning the badge
 * replays them, and dismissing drops them. Shown only when there are some.
 *
 * Each badge says what the server makes of it now (2026-11-12): whose it is
 * since someone was imported or given the number, whose it may be, or that
 * nobody has it, when it can become a new employee. Replaying is always a
 * click, never automatic: badge numbers are not unique on an import, and a
 * typo must not record a week of someone else's punches.
 */
export function UnmatchedBadgesCard() {
  const { t } = useT();
  const { data } = useUnmatchedBadges();
  const { hasPermission } = usePermissions();
  const canManage = hasPermission("attendance.manage");
  const canCreate = canManage && hasPermission("employee.create");
  const calendar = useOptionalCalendar()?.calendar ?? "gregorian";
  const [downloading, setDownloading] = useState(false);
  const shown = !!data && data.length > 0;

  // The Employees menu links to /devices#unmatched. The card renders nothing
  // until its badges arrive, so the browser's own jump to the anchor finds
  // no element and leaves the reader at the top of the page. Once the card
  // exists, go to it, once.
  const scrolled = useRef(false);
  useEffect(() => {
    if (!shown || scrolled.current) return;
    scrolled.current = true;
    if (window.location.hash !== "#unmatched") return;
    document.getElementById("unmatched")?.scrollIntoView({ block: "start" });
  }, [shown]);

  if (!shown) return null;

  // The template with the Badge column filled, one row per badge: names are
  // typed in Excel and the file goes through the import, which shows every
  // person, and anyone they look like, before adding them.
  async function downloadList(rows: UnmatchedBadge[]) {
    setDownloading(true);
    try {
      const spec = await fetchEmployeeImportTemplate();
      const workbook = await buildTemplate(
        spec,
        calendar,
        employeeTemplateText(t),
        rows.map((row) => ({
          badge_number: row.badge,
          // What the terminal calls this number, typed over or kept.
          ...(row.name_on_device ? { name: row.name_on_device } : {}),
        })),
      );
      saveBlob(
        "ethr-unrecognised-badges.xlsx",
        new Blob([workbook], { type: XLSX_MIME }),
      );
    } catch (err) {
      toast.error(
        apiErrorMessage(
          err,
          t(
            "devices_page.unmatched.download_failed",
            "The list could not be made.",
          ),
        ),
      );
    } finally {
      setDownloading(false);
    }
  }

  const addable = data.filter(
    (row) => row.match?.outcome !== "matched" && BADGE_NUMBER.test(row.badge),
  );

  return (
    <Card id="unmatched" className="scroll-mt-20 border-status-warning/40">
      <CardHeader>
        <CardTitle className="flex items-center gap-2 text-base">
          <BadgeHelp className="h-4 w-4 text-status-warning" />
          {t("devices_page.unmatched.title")}
        </CardTitle>
        <p className="text-sm text-muted-foreground">
          {t("devices_page.unmatched.card_help")}
        </p>
        <HowItWorks>
          <p>{t("devices_page.unmatched.card_details")}</p>
          <p>{t("devices_page.unmatched.number_details")}</p>
        </HowItWorks>
        {canCreate && addable.length > 0 && (
          <div>
            <Button
              size="sm"
              variant="outline"
              onClick={() => downloadList(addable)}
              disabled={downloading}
            >
              {downloading ? (
                <Loader2 className="mr-2 h-4 w-4 animate-spin" />
              ) : (
                <Download className="mr-2 h-4 w-4" aria-hidden="true" />
              )}
              {t(
                "devices_page.unmatched.download",
                "Download these badges as a list",
              )}
            </Button>
          </div>
        )}
      </CardHeader>
      <CardContent>
        <ul className="divide-y">
          {data.map((row) => (
            <UnmatchedRow
              key={`${row.device_public_id}:${row.badge}`}
              row={row}
              canManage={canManage}
              canCreate={canCreate}
            />
          ))}
        </ul>
      </CardContent>
    </Card>
  );
}

function UnmatchedRow({
  row,
  canManage,
  canCreate,
}: {
  row: UnmatchedBadge;
  canManage: boolean;
  canCreate: boolean;
}) {
  const { t } = useT();
  const { formatDate } = useDateFormatters();
  const timeZone = useTenantTimezone();
  // Who the row will be assigned to, and the name its picker shows. A
  // suggestion fills it without asking the server for anyone.
  const [employee, setEmployee] = useState<PickedEmployee | null>(null);
  const [confirmDismiss, setConfirmDismiss] = useState(false);
  // Who the open confirmation is about. Assign is never one click: replaying writes attendance.
  const [confirming, setConfirming] = useState<string | null>(null);
  const bringIn = useBringInPunches();
  const dismiss = useDismissUnmatchedBadge();
  const assigning = bringIn.state.phase === "running";
  const carrying =
    bringIn.state.phase === "stopped" || bringIn.state.phase === "failed";
  const toldDone = useRef(false);
  const target = { device_public_id: row.device_public_id, badge: row.badge };

  const match = row.match ?? null;
  const candidates = match?.candidates ?? [];
  // Whose it is, when the server is sure and the viewer may open them.
  const holder =
    match?.outcome === "matched" && match.employee_public_id
      ? candidates.find(
          (c) => c.employee_public_id === match.employee_public_id,
        )
      : undefined;
  // Who it may be: the resolver's people with their reasons, then the people
  // the terminal's name fits that it did not name, each with who they are and
  // what speaks against them. A person a person decides on, never the server.
  const nameFits = !holder ? (row.name_matches ?? []) : [];
  const possible: Suggested[] = [
    ...(!holder && match && match.outcome !== "new" ? candidates : []).map(
      (c): Suggested => {
        const fit = nameFits.find(
          (p) => p.employee_public_id === c.employee_public_id,
        );
        return {
          public_id: c.employee_public_id,
          name: c.employee_name,
          score: c.score,
          reasons: c.reasons,
          fit: fit?.fit,
          identity: c.identity ?? fit?.identity,
        };
      },
    ),
    ...nameFits
      .filter(
        (p) =>
          !(match?.outcome !== "new" ? candidates : []).some(
            (c) => c.employee_public_id === p.employee_public_id,
          ),
      )
      .map((p): Suggested => ({
        public_id: p.employee_public_id,
        name: p.employee_name,
        fit: p.fit ?? "same",
        identity: p.identity,
        department: p.department,
      })),
  ];
  const isNew = match?.outcome === "new";
  const canBeBadgeNumber = BADGE_NUMBER.test(row.badge);

  function onAssign(employeePublicId: string, acceptWarnings: boolean) {
    toldDone.current = false;
    setConfirming(null);
    bringIn.start([
      {
        ...target,
        employee_public_id: employeePublicId,
        punches: row.punches,
        acceptWarnings,
      },
    ]);
  }

  // Said once, with the totals over every call, when the last one is in.
  useEffect(() => {
    if (bringIn.state.phase !== "done" || toldDone.current) return;
    toldDone.current = true;
    if (bringIn.state.needsCheck > 0) return;
    toast.success(
      t("devices_page.unmatched.assigned", undefined, {
        count: bringIn.state.replayed,
      }),
    );
  }, [
    bringIn.state.phase,
    bringIn.state.replayed,
    bringIn.state.needsCheck,
    t,
  ]);

  const hireDate = heldHireDate(
    heldSinceDate(row.first_seen, timeZone),
    row.first_day,
  );
  const newEmployeeHref = `/employees/new?${new URLSearchParams({
    badge: row.badge,
    device: row.device_public_id,
    hire_date: hireDate,
  }).toString()}`;

  return (
    <li className="flex flex-col gap-3 py-3 lg:flex-row lg:items-center">
      <div className="min-w-0 flex-1 space-y-1">
        <p className="text-sm font-medium">
          {t("devices_page.unmatched.badge", undefined, { badge: row.badge })}
        </p>
        <p className="text-xs text-muted-foreground">
          {t("devices_page.unmatched.detail", undefined, {
            device: row.device_name,
            count: row.punches,
            date: formatDate(row.last_seen),
          })}
        </p>
        {canManage && row.name_on_device && (
          <p className="text-xs text-muted-foreground">
            {t(
              "devices_page.unmatched.name_on_device",
              "The terminal calls this person :name",
              { name: row.name_on_device },
            )}
          </p>
        )}
        {canManage && holder && (
          <p className="text-sm text-status-success">
            {t("devices_page.unmatched.this_is", "This is :name", {
              name: holder.employee_name,
            })}
          </p>
        )}
        {canManage && holder && row.recording_itself && (
          <p className="text-xs text-muted-foreground">
            {t("devices_page.unmatched.recording_itself")}
          </p>
        )}
        {canManage && possible.length > 0 && (
          <ul className="space-y-1.5 text-xs text-muted-foreground">
            {possible.map((person) => (
              <SuggestionLine
                key={person.public_id}
                person={person}
                onChoose={() =>
                  setEmployee({
                    public_id: person.public_id,
                    name: person.name,
                  })
                }
              />
            ))}
          </ul>
        )}
        {canCreate && isNew && !canBeBadgeNumber && (
          <p className="text-xs text-muted-foreground">
            {t(
              "devices_page.unmatched.not_a_badge_number",
              "This badge cannot be saved as a badge number, which takes up to 32 letters, digits and hyphens. Give it to someone below, or dismiss it.",
            )}
          </p>
        )}
        <BringInProgress
          state={bringIn.state}
          onStop={bringIn.stop}
          onCarryOn={bringIn.carryOn}
        />
        {bringIn.state.needsCheck > 0 && (
          <p className="text-sm text-foreground" role="status">
            {t(
              "devices_page.unmatched.changed_since_check",
              "Something changed since the check. Open Assign again to read the warnings.",
            )}
          </p>
        )}
      </div>
      {canManage && (
        <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
          {holder ? (
            <Button
              size="sm"
              onClick={() => setConfirming(holder.employee_public_id)}
              disabled={assigning || carrying}
            >
              {assigning && <Loader2 className="mr-1 h-4 w-4 animate-spin" />}
              {t(
                "devices_page.unmatched.assign_replay",
                "Assign and replay :count punches",
                { count: row.punches },
              )}
            </Button>
          ) : (
            <>
              {canCreate && isNew && canBeBadgeNumber && (
                <Button size="sm" variant="outline" asChild>
                  <Link href={newEmployeeHref}>
                    <UserPlus className="mr-1 h-4 w-4" aria-hidden="true" />
                    {t(
                      "devices_page.unmatched.add_new",
                      "Add as a new employee",
                    )}
                  </Link>
                </Button>
              )}
              <div className="w-full sm:w-64">
                <EmployeeSearchSelect
                  id={`unmatched-${row.device_public_id}-${row.badge}`}
                  value={employee}
                  onChange={setEmployee}
                  initialSearch={givenName(row.name_on_device)}
                />
              </div>
              <Button
                size="sm"
                onClick={() => employee && setConfirming(employee.public_id)}
                disabled={employee === null || assigning || carrying}
              >
                {assigning && <Loader2 className="mr-1 h-4 w-4 animate-spin" />}
                {t("devices_page.unmatched.assign")}
              </Button>
            </>
          )}
          {confirming !== null && (
            <AssignBadgeDialog
              open
              onOpenChange={(open) => !open && setConfirming(null)}
              badge={row.badge}
              deviceName={row.device_name}
              devicePublicId={row.device_public_id}
              employeePublicId={confirming}
              onConfirm={(accept) => onAssign(confirming, accept)}
            />
          )}
          <Button
            size="sm"
            variant="ghost"
            onClick={() => setConfirmDismiss(true)}
          >
            {t("devices_page.unmatched.dismiss")}
          </Button>
          <ConfirmDialog
            open={confirmDismiss}
            onOpenChange={setConfirmDismiss}
            title={t("devices_page.unmatched.dismiss_title", undefined, {
              badge: row.badge,
            })}
            description={t(
              "devices_page.unmatched.dismiss_description",
              undefined,
              {
                count: row.punches,
              },
            )}
            confirmLabel={t("devices_page.unmatched.dismiss")}
            variant="destructive"
            loading={dismiss.isPending}
            onConfirm={() =>
              dismiss.mutate(target, {
                onSuccess: () => setConfirmDismiss(false),
                onError: (err: unknown) =>
                  toast.error(
                    apiErrorDetail(err) ||
                      t("devices_page.unmatched.dismiss_failed"),
                  ),
              })
            }
          />
        </div>
      )}
    </li>
  );
}
