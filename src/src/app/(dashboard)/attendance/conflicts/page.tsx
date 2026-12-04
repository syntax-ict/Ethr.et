"use client";

import { useEffect, useRef, useState } from "react";
import { useDateFormatters } from "@/lib/hooks/useTenantTimezone";
import {
  AlertTriangle,
  GitMerge,
  Link2,
  Loader2,
  ShieldCheck,
} from "lucide-react";
import { toast } from "sonner";
import {
  useAttendanceConflicts,
  useResolveConflict,
  type AttendanceConflict,
  type AttendanceRecord,
  type ConflictResolution,
} from "@/features/attendance/api";
import { useT } from "@/lib/i18n/useT";
import { usePermissions } from "@/lib/hooks/usePermissions";
import { useCurrentUser } from "@/features/auth/api";
import { JoinProgress } from "@/features/attendance/components/join-progress";
import { useJoinSplitDays } from "@/features/attendance/join-split-days";
import { isSplitDayPair } from "@/features/attendance/split-day";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { Checkbox } from "@/components/ui/checkbox";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Skeleton } from "@/components/ui/skeleton";
import { Textarea } from "@/components/ui/textarea";
import { EmptyState } from "@/components/shared/empty-state";
import { PageActions } from "@/components/shared/page-actions";
import { PaginationControls } from "@/components/shared/pagination-controls";
import { apiErrorMessage } from "@/lib/api/error-message";
import { useQueryFilters } from "@/lib/hooks/useQueryFilters";

/**
 * Attendance conflict review.
 *
 * The whole subsystem — `AttendanceConflict`, `ConflictResolver`,
 * `GET /attendance/conflicts`, `PUT /attendance/conflicts/{id}/resolve` — was
 * built and tested with no way to reach it from the product, so a supervisor
 * could never actually see or resolve one. This is that surface.
 *
 * Resolving is a destructive-ish action (keeping one record voids the other),
 * so it is never optimistic and always goes through an explicit dialog, per the
 * project's optimistic-UI policy.
 */

type Conflict = AttendanceConflict;
type ResolutionValue = ConflictResolution;

export default function AttendanceConflictsPage() {
  const { t } = useT();
  const { can } = usePermissions();
  const { data: me } = useCurrentUser();

  // In the address, so "all conflicts" can be opened from a link.
  const filters = useQueryFilters(
    { status: "pending" },
    { status: ["pending", "all"] },
  );
  const status = filters.values.status as "pending" | "all";
  // The endpoint pages by 25 and this page read only the first: the 26th
  // conflict could not be reviewed until 25 others were resolved, and with
  // "All conflicts" selected nothing older than the latest 25 was reachable.
  const [page, setPage] = useState(1);
  const [resolving, setResolving] = useState<Conflict | null>(null);
  const [resolution, setResolution] = useState<ResolutionValue | "">("");
  const [notes, setNotes] = useState("");
  // Conflicts ticked for "Join split days". Only those on the page being read.
  const [selected, setSelected] = useState<Set<string>>(new Set());
  const toldDone = useRef(false);

  const { data, isLoading, isError, refetch } = useAttendanceConflicts({
    pendingOnly: status === "pending",
    page,
  });

  const resolve = useResolveConflict();
  const joinDays = useJoinSplitDays();
  const joining = joinDays.state.phase === "running";

  // Said once, with the totals over every call, when the last one is in.
  useEffect(() => {
    if (joinDays.state.phase !== "done" || toldDone.current) return;
    toldDone.current = true;
    setSelected(new Set());
    toast.success(
      t(
        "attendance.conflicts.join_result",
        "Days joined: :joined. Left as they were: :left.",
        { joined: joinDays.state.joined, left: joinDays.state.left },
      ),
    );
  }, [joinDays.state.phase, joinDays.state.joined, joinDays.state.left, t]);

  function startJoin(target: Parameters<typeof joinDays.start>[0]) {
    toldDone.current = false;
    joinDays.start(target);
  }

  function toggle(publicId: string, on: boolean) {
    setSelected((current) => {
      const next = new Set(current);
      if (on) next.add(publicId);
      else next.delete(publicId);
      return next;
    });
  }

  function submitResolution() {
    if (!resolving || resolution === "") return;
    resolve.mutate(
      {
        publicId: resolving.public_id,
        payload: {
          resolution,
          resolution_notes: notes.trim() === "" ? null : notes.trim(),
        },
      },
      {
        onSuccess: () => {
          toast.success(
            t("attendance.conflicts.resolved", "Conflict resolved"),
          );
          closeDialog();
        },
        onError: (err) =>
          toast.error(
            apiErrorMessage(
              err,
              t(
                "attendance.conflicts.resolve_failed",
                "Failed to resolve conflict",
              ),
            ),
          ),
      },
    );
  }

  function closeDialog() {
    setResolving(null);
    setResolution("");
    setNotes("");
  }

  const conflicts: Conflict[] = data?.data ?? [];
  const ownId = me?.employee_public_id;
  const selectable = conflicts.filter(
    (c) =>
      c.resolution === "pending" && !(ownId && c.employee_public_id === ownId),
  );
  const canJoin = can.resolveAttendanceConflicts && selectable.length > 0;
  const allSelected =
    selectable.length > 0 && selectable.every((c) => selected.has(c.public_id));
  // Wording only: the server decides whether a pair is a split day.
  const resolvingSplit = resolving ? isSplitDayPair(resolving) : false;

  return (
    <div className="space-y-6">
      <PageActions
        actions={
          <Select
            value={status}
            onValueChange={(v) => {
              filters.set({ status: v });
              setPage(1);
            }}
          >
            <SelectTrigger className="w-44" aria-label={t("common.status")}>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="pending">
                {t("attendance.conflicts.filter_pending", "Pending only")}
              </SelectItem>
              <SelectItem value="all">
                {t("attendance.conflicts.filter_all", "All conflicts")}
              </SelectItem>
            </SelectContent>
          </Select>
        }
      />

      {canJoin && (
        <div className="flex flex-wrap items-center gap-3">
          <label className="flex items-center gap-2 text-sm">
            <Checkbox
              checked={allSelected}
              disabled={joining}
              onCheckedChange={(on) =>
                setSelected(
                  on === true
                    ? new Set(selectable.map((c) => c.public_id))
                    : new Set(),
                )
              }
            />
            {t(
              "attendance.conflicts.select_all",
              "Select every conflict on this page",
            )}
          </label>
          <Button
            size="sm"
            variant="outline"
            disabled={selected.size === 0 || joining}
            onClick={() => startJoin({ conflictIds: [...selected] })}
          >
            <Link2 className="mr-1 h-3 w-3" />
            {t(
              "attendance.conflicts.join_selected",
              "Join split days (:count)",
              { count: selected.size },
            )}
          </Button>
          <JoinProgress
            state={joinDays.state}
            onStop={joinDays.stop}
            onCarryOn={joinDays.carryOn}
          />
        </div>
      )}

      {isLoading ? (
        <div className="space-y-3">
          {Array.from({ length: 3 }).map((_, i) => (
            <Skeleton key={i} className="h-40 w-full" />
          ))}
        </div>
      ) : isError ? (
        <EmptyState
          icon={AlertTriangle}
          title={t(
            "attendance.conflicts.error_title",
            "Could not load conflicts",
          )}
          description={t(
            "attendance.conflicts.error_desc",
            "Something went wrong while loading attendance conflicts.",
          )}
          action={
            <Button variant="outline" onClick={() => refetch()}>
              {t("common.retry", "Retry")}
            </Button>
          }
        />
      ) : conflicts.length === 0 ? (
        <EmptyState
          icon={ShieldCheck}
          title={t(
            "attendance.conflicts.empty_title",
            "No conflicts to review",
          )}
          description={t(
            "attendance.conflicts.empty_desc",
            "Attendance records from devices, kiosk, and mobile all agree right now.",
          )}
        />
      ) : (
        <div className="space-y-4">
          {conflicts.map((conflict) => (
            <ConflictCard
              key={conflict.public_id}
              conflict={conflict}
              canResolve={can.resolveAttendanceConflicts}
              busy={joining}
              checked={selected.has(conflict.public_id)}
              onCheckedChange={(on) => toggle(conflict.public_id, on)}
              onJoinPerson={() =>
                startJoin({ employeePublicId: conflict.employee_public_id })
              }
              // The API refuses a conflict on the caller's own attendance
              // (AttendanceConflictPolicy::resolve), so the button only led
              // to a 403 (audit N84).
              isOwn={
                !!me?.employee_public_id &&
                conflict.employee_public_id === me.employee_public_id
              }
              onResolve={() => {
                setResolving(conflict);
                setResolution("");
                setNotes("");
              }}
            />
          ))}
          <PaginationControls meta={data?.meta} onPageChange={setPage} />
        </div>
      )}

      <Dialog
        open={!!resolving}
        onOpenChange={(open) => {
          if (!open) closeDialog();
        }}
      >
        <DialogContent>
          <DialogHeader>
            <DialogTitle>
              {t("attendance.conflicts.resolve_title", "Resolve conflict")}
            </DialogTitle>
            <DialogDescription>
              {t(
                "attendance.conflicts.resolve_desc",
                "Keeping one record voids the other. This is recorded in the audit log and cannot be undone from here.",
              )}
            </DialogDescription>
          </DialogHeader>

          <div className="space-y-4">
            <div>
              <Label htmlFor="conflict-resolution">
                {t("attendance.conflicts.decision", "Decision")}
              </Label>
              <Select
                value={resolution}
                onValueChange={(v) => setResolution(v as ResolutionValue)}
              >
                <SelectTrigger id="conflict-resolution" className="mt-1">
                  <SelectValue
                    placeholder={t(
                      "attendance.conflicts.choose_decision",
                      "Choose a decision",
                    )}
                  />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="keep_a">
                    {t("attendance.conflicts.keep_a", "Keep record A (void B)")}
                  </SelectItem>
                  <SelectItem value="keep_b">
                    {t("attendance.conflicts.keep_b", "Keep record B (void A)")}
                  </SelectItem>
                  <SelectItem value="merged">
                    {resolvingSplit
                      ? t(
                          "attendance.conflicts.join_into_one",
                          "Join into one day",
                        )
                      : t("attendance.conflicts.merged", "Merged manually")}
                  </SelectItem>
                  <SelectItem value="dismissed">
                    {t(
                      "attendance.conflicts.dismissed",
                      "Dismiss: not a conflict",
                    )}
                  </SelectItem>
                </SelectContent>
              </Select>
              {resolvingSplit && resolution === "merged" && (
                <p className="mt-2 text-xs text-muted-foreground">
                  {t(
                    "attendance.conflicts.join_into_one_desc",
                    "The two records become one day, with the gap kept as a break.",
                  )}
                </p>
              )}
            </div>

            <div>
              <Label htmlFor="conflict-notes">
                {t("attendance.conflicts.notes", "Notes (optional)")}
              </Label>
              <Textarea
                id="conflict-notes"
                value={notes}
                onChange={(e) => setNotes(e.target.value)}
                rows={3}
                maxLength={1000}
                className="mt-1"
                placeholder={t(
                  "attendance.conflicts.notes_placeholder",
                  "Why this decision was made",
                )}
              />
            </div>
          </div>

          <DialogFooter>
            <Button variant="outline" onClick={closeDialog}>
              {t("common.cancel", "Cancel")}
            </Button>
            <Button
              onClick={submitResolution}
              disabled={resolution === "" || resolve.isPending}
            >
              {resolve.isPending && (
                <Loader2 className="mr-2 h-4 w-4 animate-spin" />
              )}
              {t("attendance.conflicts.confirm_resolve", "Resolve conflict")}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}

function ConflictCard({
  conflict,
  canResolve,
  busy,
  checked,
  onCheckedChange,
  onJoinPerson,
  isOwn,
  onResolve,
}: {
  conflict: Conflict;
  canResolve: boolean;
  busy: boolean;
  checked: boolean;
  onCheckedChange: (on: boolean) => void;
  onJoinPerson: () => void;
  isOwn: boolean;
  onResolve: () => void;
}) {
  const { t } = useT();
  const { formatDate, formatWeekday } = useDateFormatters();
  const isPending = conflict.resolution === "pending";
  // Both records are on one working day; the card named the person and two
  // times but never the day, so a reviewer could not tell which (2026-10-09).
  const day = conflict.record_a?.date ?? conflict.record_b?.date ?? null;

  return (
    <Card>
      <CardContent className="p-4">
        <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
          {isPending && canResolve && !isOwn && (
            <Checkbox
              className="mt-1"
              checked={checked}
              disabled={busy}
              onCheckedChange={(on) => onCheckedChange(on === true)}
              aria-label={t(
                "attendance.conflicts.select_row",
                "Select the conflict of :name",
                { name: conflict.employee?.name ?? "" },
              )}
            />
          )}
          <div className="min-w-0 flex-1">
            <div className="flex flex-wrap items-center gap-2">
              <p className="font-semibold text-foreground">
                {conflict.employee?.name ?? t("common.employee", "Employee")}
              </p>
              {day && (
                <span className="text-xs text-muted-foreground">
                  {formatWeekday(day)} {formatDate(day)}
                </span>
              )}
              {conflict.employee?.employee_code && (
                <Badge variant="outline" className="font-mono text-caption">
                  {conflict.employee.employee_code}
                </Badge>
              )}
              <Badge variant="warning" className="text-caption">
                {conflictTypeLabel(conflict.conflict_type, t)}
              </Badge>
              <Badge
                variant={isPending ? "secondary" : "success"}
                className="text-caption"
              >
                {resolutionLabel(conflict.resolution, t)}
              </Badge>
            </div>

            <div className="mt-3 grid gap-2 sm:grid-cols-2">
              <RecordSummary
                label={t("attendance.conflicts.record_a", "Record A")}
                record={conflict.record_a}
              />
              <RecordSummary
                label={t("attendance.conflicts.record_b", "Record B")}
                record={conflict.record_b}
              />
            </div>

            {conflict.resolution_notes && (
              <p className="mt-2 rounded-lg bg-muted/30 p-2 text-xs text-foreground">
                {conflict.resolution_notes}
              </p>
            )}
          </div>

          {isPending && canResolve && isOwn && (
            <p className="text-xs text-muted-foreground sm:max-w-40">
              {t(
                "attendance.conflicts.own_hint",
                "Your own attendance. Someone else reviews this.",
              )}
            </p>
          )}

          {isPending && canResolve && !isOwn && (
            <div className="flex gap-2 sm:flex-col">
              <Button size="sm" variant="outline" onClick={onResolve}>
                <GitMerge className="mr-1 h-3 w-3" />
                {t("attendance.conflicts.review", "Review")}
              </Button>
              <Button
                size="sm"
                variant="ghost"
                disabled={busy}
                onClick={onJoinPerson}
              >
                <Link2 className="mr-1 h-3 w-3" />
                {t(
                  "attendance.conflicts.join_person",
                  "Join all of this person's split days",
                )}
              </Button>
            </div>
          )}
        </div>
      </CardContent>
    </Card>
  );
}

function RecordSummary({
  label,
  record,
}: {
  label: string;
  record?: AttendanceRecord | null;
}) {
  const { t } = useT();
  // Punch times render in the tenant's timezone, not the browser's (§12g),
  // in the reader's clock and calendar.
  const { formatTime, formatDate } = useDateFormatters();
  // A conflict record can carry a missing or malformed punch.
  const timeOf = (iso: string | null | undefined) =>
    iso && !Number.isNaN(new Date(iso).getTime()) ? formatTime(iso) : "—";

  if (!record) {
    return (
      <div className="rounded-lg border border-dashed p-3 text-xs text-muted-foreground">
        <p className="font-medium">{label}</p>
        <p className="mt-1">
          {t("attendance.conflicts.no_record", "No record on this side")}
        </p>
      </div>
    );
  }

  return (
    <div className="rounded-lg border p-3 text-xs">
      <div className="flex items-center justify-between gap-2">
        <p className="font-medium text-foreground">{label}</p>
        {record.source_label && (
          <Badge variant="outline" className="text-caption">
            {record.source_label}
          </Badge>
        )}
      </div>
      <p className="mt-1 font-mono text-foreground">
        {timeOf(record.check_in)} → {timeOf(record.check_out)}
      </p>
      <p className="mt-1 text-muted-foreground">
        {record.date ? formatDate(record.date) : "—"}
        {typeof record.worked_minutes === "number" && (
          <>
            {" · "}
            {t("attendance.conflicts.worked", ":n min", {
              n: record.worked_minutes,
            })}
          </>
        )}
      </p>
      {typeof record.overtime_counted_on === "string" && (
        <p className="mt-1 text-muted-foreground">
          {t(
            "attendance.conflicts.counted_on",
            "Overtime 0 min, counted on the other record",
          )}
        </p>
      )}
    </div>
  );
}

/**
 * Literal keys rather than `attendance.conflicts.type_${value}` — the i18n gate
 * only checks string-literal keys, so a template would never be verified.
 */
function conflictTypeLabel(
  value: string,
  t: (k: string, f: string) => string,
): string {
  switch (value) {
    case "time_overlap":
      return t("attendance.conflicts.type_time_overlap", "Overlapping times");
    case "missing_check_out":
      return t(
        "attendance.conflicts.type_missing_check_out",
        "Missing check-out",
      );
    case "missing_check_in":
      return t(
        "attendance.conflicts.type_missing_check_in",
        "Missing check-in",
      );
    case "duplicate_source":
      return t("attendance.conflicts.type_duplicate_source", "Duplicate entry");
    case "multi_source_far":
      return t("attendance.conflicts.type_multi_source_far", "Distant sources");
    case "retroactive":
      return t("attendance.conflicts.type_retroactive", "Retroactive change");
    default:
      return value;
  }
}

function resolutionLabel(
  value: string,
  t: (k: string, f: string) => string,
): string {
  switch (value) {
    case "pending":
      return t("attendance.conflicts.status_pending", "Pending");
    case "keep_a":
      return t("attendance.conflicts.status_keep_a", "Kept A");
    case "keep_b":
      return t("attendance.conflicts.status_keep_b", "Kept B");
    case "merged":
      return t("attendance.conflicts.status_merged", "Merged");
    case "dismissed":
      return t("attendance.conflicts.status_dismissed", "Dismissed");
    default:
      return value;
  }
}
