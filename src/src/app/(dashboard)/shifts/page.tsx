"use client";

import { Fragment, useState } from "react";
import {
  Clock,
  Plus,
  Pencil,
  Trash2,
  MoreVertical,
  Loader2,
  Star,
  Moon,
  CheckCircle2,
  Copy,
  Info,
} from "lucide-react";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Switch } from "@/components/ui/switch";
import { Skeleton } from "@/components/ui/skeleton";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { PageActions } from "@/components/shared/page-actions";
import { RoleGate } from "@/components/shared/role-gate";
import {
  useCreateShift,
  useDeleteShift,
  useDuplicateShift,
  useShiftUsage,
  useShifts,
  useUpdateShift,
  type Shift,
} from "@/features/shifts/api";
import { parseWorkingDays, toHHMM } from "@/features/shifts/dates";
import {
  formatMinutesAsHours,
  shiftGapMinutes,
  shiftSegments,
  shiftWorkedMinutes,
  validateSplit,
  MIN_SEGMENT_MINUTES,
  type SplitFieldError,
} from "@/features/shifts/segments";
import { usePermissions } from "@/lib/hooks/usePermissions";
import { useT } from "@/lib/i18n/useT";
import { useDateFormatters } from "@/lib/hooks/useTenantTimezone";
import { ClockTimeInput } from "@/components/shared/clock-time-input";
import { useConfirm } from "@/components/shared/use-confirm";
import { toast } from "sonner";
import Link from "next/link";
import { cn } from "@/lib/utils";
import { SettingRow } from "@/components/patterns/SettingRow";
import { FormField } from "@/components/patterns/FormField";
import { fieldErrors } from "@/lib/errors";
import { InputWithUnit } from "@/components/shared/input-with-unit";
import { apiErrorDetail, apiErrorMessage } from "@/lib/api/error-message";
import { ErrorState } from "@/components/shared/error-state";
import { useQueryFilters } from "@/lib/hooks/useQueryFilters";
import { FilterBar } from "@/components/shared/filter-bar";
import { ShiftCoverageCharts } from "@/features/shifts/components/shift-coverage-charts";
import { EmptyState } from "@/components/shared/empty-state";

/** A date on each ISO weekday (1 = Monday), for naming it in the reader's language. */
const WEEKDAY_DATE = (d: number) => `2024-01-0${d}`;
const DEFAULT_WORKING_DAYS = "1,2,3,4,5";

interface ShiftForm {
  name: string;
  name_am: string;
  start_time: string;
  end_time: string;
  crosses_midnight: boolean;
  grace_minutes: number;
  break_minutes: number;
  early_departure_minutes: number;
  /** The second segment: off by default; the two times are sent only while on. */
  split_enabled: boolean;
  split_out_time: string;
  split_in_time: string;
  working_days: string;
  is_default: boolean;
  is_active: boolean;
}

const DEFAULT_SPLIT_OUT = "12:00";
const DEFAULT_SPLIT_IN = "13:00";

const EMPTY_FORM: ShiftForm = {
  name: "",
  name_am: "",
  start_time: "08:30",
  end_time: "17:30",
  crosses_midnight: false,
  grace_minutes: 15,
  break_minutes: 60,
  early_departure_minutes: 15,
  split_enabled: false,
  split_out_time: DEFAULT_SPLIT_OUT,
  split_in_time: DEFAULT_SPLIT_IN,
  working_days: DEFAULT_WORKING_DAYS,
  is_default: false,
  is_active: true,
};

/** Paid hours of a scheduled day: the window less the break and the gap between segments. */
function workedHours(
  shift: {
    start_time: string;
    end_time: string;
    split_out_time?: string | null;
    split_in_time?: string | null;
    crosses_midnight: boolean;
  },
  breakMins: number,
): string {
  return formatMinutesAsHours(shiftWorkedMinutes(shift, breakMins));
}

export default function ShiftsPage() {
  const { t } = useT();
  const { formatTimeOfDay, formatWeekday, clock } = useDateFormatters();
  const { requestConfirm, confirmDialog } = useConfirm();
  const { hasPermission } = usePermissions();
  // Deleting is `shift.delete`, a tenant-admin grant; this page admits HR
  // admins, who hold create/update but not delete. The item was offered to
  // them anyway and answered with a 403.
  const canDelete = hasPermission("shift.delete");
  const canCreate = hasPermission("shift.create");
  const [showDialog, setShowDialog] = useState(false);
  const [editing, setEditing] = useState<Shift | null>(null);
  const [form, setForm] = useState<ShiftForm>(EMPTY_FORM);
  // The API's own reason for a refused field, shown under it until it is edited.
  const [serverErrors, setServerErrors] = useState<Record<string, string>>({});
  const filters = useQueryFilters({ q: "" });
  const search = filters.values.q;

  const { data, isLoading, isError, refetch } = useShifts();
  const createShift = useCreateShift();
  const updateShift = useUpdateShift();
  const deleteShift = useDeleteShift();
  const duplicateShift = useDuplicateShift();
  const saving = createShift.isPending || updateShift.isPending;
  // What ShiftController::update refuses once a shift has attendance. While the
  // usage is loading nothing is locked: the server still refuses, and its
  // field errors show as before.
  const usage = useShiftUsage(editing?.public_id ?? null);
  const attendanceRecords = editing ? (usage.data?.attendance_records ?? 0) : 0;
  const segmentsLocked = attendanceRecords > 0;
  const wasSplit = Boolean(editing?.split_out_time && editing?.split_in_time);
  const boundsLocked = segmentsLocked && wasSplit;

  const shifts = data?.data ?? [];
  const filtered = search
    ? shifts.filter((s) => s.name.toLowerCase().includes(search.toLowerCase()))
    : shifts;

  function onSaveError(err: unknown) {
    const fields = fieldErrors(err);
    if (fields.split_out_time || fields.split_in_time) {
      setServerErrors(fields);
      return;
    }
    toast.error(apiErrorMessage(err, t("shifts_page.save_failed")));
  }

  // The preview's hours and the words after them come from one shift, so what
  // is named as taken off is exactly what was taken off.
  const previewShift = {
    ...form,
    split_out_time: form.split_enabled ? form.split_out_time : null,
    split_in_time: form.split_enabled ? form.split_in_time : null,
  };
  const previewGap = shiftGapMinutes(previewShift);
  const previewBreak = Number(form.break_minutes) || 0;
  let previewTakenOff: string | null = null;
  if (previewBreak > 0 && previewGap > 0) {
    previewTakenOff = t(
      "shifts_page.after_break_and_gap",
      "after a :break min break and a :gap min unpaid gap",
      { break: previewBreak, gap: previewGap },
    );
  } else if (previewGap > 0) {
    previewTakenOff = t(
      "shifts_page.after_gap",
      "after a :count min unpaid gap",
      { count: previewGap },
    );
  } else if (previewBreak > 0) {
    previewTakenOff = t("shifts_page.after_break", "after a :count min break", {
      count: previewBreak,
    });
  }

  const splitErrors = form.split_enabled
    ? validateSplit({
        start_time: form.start_time,
        end_time: form.end_time,
        split_out_time: form.split_out_time || null,
        split_in_time: form.split_in_time || null,
      })
    : {};

  function splitMessage(code: SplitFieldError | undefined): string | undefined {
    switch (code) {
      case "both":
        return t(
          "shifts_page.split_error_both",
          "Set both the end of the first segment and the start of the second.",
        );
      case "out_outside":
        return t(
          "shifts_page.split_error_out",
          "The first segment must end after the shift starts and before it ends.",
        );
      case "in_outside":
        return t(
          "shifts_page.split_error_in",
          "The second segment must start after the first ends and before the shift ends.",
        );
      case "segment_short":
        return t(
          "shifts_page.split_error_short",
          "Each segment must be at least :minutes minutes long.",
          { minutes: MIN_SEGMENT_MINUTES },
        );
      default:
        return undefined;
    }
  }

  const splitOutClient = splitMessage(splitErrors.split_out_time);
  const splitInClient = splitMessage(splitErrors.split_in_time);
  const splitOutError = splitOutClient ?? serverErrors.split_out_time;
  const splitInError = splitInClient ?? serverErrors.split_in_time;

  function save() {
    const { split_enabled, split_out_time, split_in_time, ...rest } = form;
    const body = {
      ...rest,
      split_out_time: split_enabled ? split_out_time : null,
      split_in_time: split_enabled ? split_in_time : null,
      name_am: form.name_am || null,
      grace_minutes: Number(form.grace_minutes),
      break_minutes: Number(form.break_minutes),
      early_departure_minutes: Number(form.early_departure_minutes),
    };

    if (editing) {
      updateShift.mutate(
        { publicId: editing.public_id, payload: body },
        {
          onSuccess: () => {
            setShowDialog(false);
            toast.success(t("shifts_page.updated"));
          },
          onError: onSaveError,
        },
      );
      return;
    }

    createShift.mutate(body, {
      onSuccess: () => {
        setShowDialog(false);
        toast.success(t("shifts_settings_page.created"));
      },
      onError: onSaveError,
    });
  }

  async function remove(shift: Shift) {
    if (
      !(await requestConfirm({
        title: t("shifts_settings_page.delete_confirm"),
        confirmLabel: t("common.delete", "Delete"),
        variant: "destructive",
      }))
    )
      return;

    deleteShift.mutate(shift.public_id, {
      onSuccess: () => toast.success(t("shifts_settings_page.deleted")),
      // The API's own sentence, whatever the reason: 403 for permission, or
      // 409 while the shift has a current or upcoming assignment or is a
      // rotation step — its `detail` says which, and how many.
      onError: (err: unknown) => {
        toast.error(
          apiErrorDetail(err) ?? t("shifts_settings_page.delete_failed"),
        );
      },
    });
  }

  function openCreate() {
    setServerErrors({});
    setEditing(null);
    setForm(EMPTY_FORM);
    setShowDialog(true);
  }

  function openEdit(s: Shift) {
    setServerErrors({});
    setEditing(s);
    setForm({
      name: s.name,
      name_am: s.name_am ?? "",
      // The API returns `HH:MM:SS` from MariaDB but accepts only `HH:MM`, so
      // echoing the value back unchanged made every edit a 422.
      start_time: toHHMM(s.start_time),
      end_time: toHHMM(s.end_time),
      crosses_midnight: s.crosses_midnight,
      grace_minutes: s.grace_minutes,
      break_minutes: s.break_minutes,
      early_departure_minutes: s.early_departure_minutes,
      split_enabled: Boolean(s.split_out_time && s.split_in_time),
      split_out_time: s.split_out_time
        ? toHHMM(s.split_out_time)
        : DEFAULT_SPLIT_OUT,
      split_in_time: s.split_in_time
        ? toHHMM(s.split_in_time)
        : DEFAULT_SPLIT_IN,
      working_days: s.working_days,
      is_default: s.is_default,
      is_active: s.is_active,
    });
    setShowDialog(true);
  }

  function toggleDay(day: number) {
    const days = parseWorkingDays(form.working_days);
    const next = days.includes(day)
      ? days.filter((d) => d !== day)
      : [...days, day].sort();
    setForm((f) => ({ ...f, working_days: next.join(",") }));
  }

  const activeDays = parseWorkingDays(form.working_days);

  return (
    <RoleGate minRole="hr_admin">
      <div className="space-y-6">
        <PageActions
          actions={
            <div className="flex gap-2">
              <Link href="/shifts/roster">
                <Button variant="outline">
                  {t("shifts_page.view_roster")}
                </Button>
              </Link>
              <Link href="/shifts/assignments">
                <Button variant="outline">
                  {t("shifts_page.assignments")}
                </Button>
              </Link>
              <Link href="/shifts/rotations">
                <Button variant="outline">
                  {t("shifts_page.rotations", "Rotations")}
                </Button>
              </Link>
              <Button onClick={openCreate}>
                <Plus className="mr-2 h-4 w-4" /> {t("shifts_page.new_shift")}
              </Button>
            </div>
          }
        />

        <FilterBar activeCount={filters.activeCount} onClear={filters.clear}>
          <Input
            placeholder={t("shifts_page.search_placeholder")}
            aria-label={t("shifts_page.search_placeholder")}
            value={search}
            onChange={(e) => filters.set({ q: e.target.value })}
            className="max-w-xs"
          />
        </FilterBar>

        <ShiftCoverageCharts shifts={shifts} />

        {/* Shift list */}
        {isLoading ? (
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {Array.from({ length: 6 }).map((_, i) => (
              <Skeleton key={i} className="h-40" />
            ))}
          </div>
        ) : isError ? (
          <ErrorState onRetry={() => refetch()} />
        ) : filtered.length === 0 ? (
          <Card>
            <CardContent className="pt-6">
              <EmptyState
                icon={Clock}
                headingLevel="h2"
                title={
                  search
                    ? t("shifts_page.no_match")
                    : t("shifts_page.no_shifts_yet")
                }
                description={
                  search ? undefined : t("shifts_page.create_first_hint")
                }
                action={
                  !search && (
                    <Button onClick={openCreate}>
                      <Plus className="mr-2 h-4 w-4" />{" "}
                      {t("shifts_page.create_shift")}
                    </Button>
                  )
                }
              />
            </CardContent>
          </Card>
        ) : (
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            {filtered.map((shift) => (
              <Card
                key={shift.public_id}
                className={cn(
                  "shadow-xs transition-shadow hover:shadow-md",
                  !shift.is_active && "opacity-60",
                )}
              >
                <CardContent className="p-5">
                  <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0 flex-1">
                      <div className="flex items-center gap-1.5 flex-wrap">
                        <p className="font-semibold truncate">{shift.name}</p>
                        {shift.is_default && (
                          <Badge
                            variant="secondary"
                            className="text-xs shrink-0"
                          >
                            <Star className="mr-1 h-2.5 w-2.5" />{" "}
                            {t("shifts_settings_page.default")}
                          </Badge>
                        )}
                        {shift.crosses_midnight && (
                          <Badge variant="outline" className="text-xs shrink-0">
                            <Moon className="mr-1 h-2.5 w-2.5" />{" "}
                            {t("shifts_page.night")}
                          </Badge>
                        )}
                      </div>
                      <p className="mt-2 whitespace-nowrap text-xl font-semibold tabular-nums tracking-tight text-foreground">
                        {shiftSegments(shift).map((seg, i) => (
                          <Fragment key={i}>
                            {i > 0 && ", "}
                            {formatTimeOfDay(seg.start)}
                            <span
                              className="mx-1.5 text-muted-foreground"
                              aria-hidden="true"
                            >
                              –
                            </span>
                            {formatTimeOfDay(seg.end)}
                          </Fragment>
                        ))}
                      </p>
                      <p className="text-xs text-muted-foreground mt-0.5">
                        {workedHours(shift, shift.break_minutes)}{" "}
                        {t("shifts_page.worked")}
                        {shift.break_minutes > 0 &&
                          ` · ${t("shifts_page.break_minutes", ":minutes min break", { minutes: shift.break_minutes })}`}
                        {shiftGapMinutes(shift) > 0 &&
                          ` · ${t("shifts_page.unpaid_between", ":time unpaid between", { time: formatMinutesAsHours(shiftGapMinutes(shift)) })}`}
                        {` · ${t("shifts_page.grace_minutes", ":minutes min grace", { minutes: shift.grace_minutes })}`}
                      </p>
                    </div>
                    <DropdownMenu>
                      <DropdownMenuTrigger asChild>
                        <Button
                          variant="ghost"
                          size="icon"
                          className="h-7 w-7 shrink-0"
                          aria-label={t("common.actions", "Actions")}
                        >
                          <MoreVertical className="h-4 w-4" />
                        </Button>
                      </DropdownMenuTrigger>
                      <DropdownMenuContent align="end">
                        <DropdownMenuItem onClick={() => openEdit(shift)}>
                          <Pencil className="mr-2 h-3.5 w-3.5" />{" "}
                          {t("common.edit")}
                        </DropdownMenuItem>
                        {canCreate && (
                          <DropdownMenuItem
                            disabled={duplicateShift.isPending}
                            onClick={() =>
                              duplicateShift.mutate(shift.public_id, {
                                onSuccess: (copy) =>
                                  toast.success(
                                    t(
                                      "shifts_page.duplicated",
                                      "Created :name. Edit it, then assign it.",
                                      { name: copy.name },
                                    ),
                                  ),
                                onError: onSaveError,
                              })
                            }
                          >
                            <Copy className="mr-2 h-3.5 w-3.5" />{" "}
                            {t("common.duplicate", "Duplicate")}
                          </DropdownMenuItem>
                        )}
                        <DropdownMenuItem asChild>
                          <Link
                            href={`/shifts/assignments?shift=${shift.public_id}`}
                          >
                            <CheckCircle2 className="mr-2 h-3.5 w-3.5" />{" "}
                            {t("shifts_settings_page.assign")}
                          </Link>
                        </DropdownMenuItem>
                        {canDelete && (
                          <>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem
                              className="text-destructive"
                              onClick={() => remove(shift)}
                            >
                              <Trash2 className="mr-2 h-3.5 w-3.5" />{" "}
                              {t("common.delete")}
                            </DropdownMenuItem>
                          </>
                        )}
                      </DropdownMenuContent>
                    </DropdownMenu>
                  </div>

                  {/* Working days pills */}
                  <div className="mt-3 flex gap-1 flex-wrap">
                    {[1, 2, 3, 4, 5, 6, 7].map((d) => {
                      const active = parseWorkingDays(
                        shift.working_days,
                      ).includes(d);
                      return (
                        <span
                          key={d}
                          className={cn(
                            "rounded px-1.5 py-0.5 text-xs font-medium",
                            active
                              ? "bg-primary-soft text-primary-on-soft"
                              : "bg-muted text-muted-foreground",
                          )}
                        >
                          {formatWeekday(WEEKDAY_DATE(d))}
                        </span>
                      );
                    })}
                    <ShiftReach shift={shift} />
                  </div>
                </CardContent>
              </Card>
            ))}
          </div>
        )}

        {/* Create / Edit Dialog */}
        <Dialog open={showDialog} onOpenChange={setShowDialog}>
          <DialogContent className="max-w-lg">
            <DialogHeader>
              <DialogTitle>
                {editing
                  ? t("shifts_page.edit_shift")
                  : t("shifts_page.create_shift")}
              </DialogTitle>
              <DialogDescription>
                {editing
                  ? t("shifts_page.update_hint")
                  : t("shifts_page.define_hint")}
              </DialogDescription>
            </DialogHeader>

            <div className="space-y-4">
              {editing && <ShiftUsageNotice publicId={editing.public_id} />}

              {/* Name */}
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <Label htmlFor="name-english">
                    {t("shifts_page.name_english")}
                  </Label>
                  <Input
                    id="name-english"
                    value={form.name}
                    onChange={(e) =>
                      setForm((f) => ({ ...f, name: e.target.value }))
                    }
                    placeholder={t(
                      "shifts_page.name_english_placeholder",
                      "Morning Shift",
                    )}
                    className="mt-1"
                  />
                </div>
                <div>
                  <Label htmlFor="name-amharic">
                    {t("shifts_page.name_amharic")}
                  </Label>
                  <Input
                    id="name-amharic"
                    value={form.name_am}
                    onChange={(e) =>
                      setForm((f) => ({ ...f, name_am: e.target.value }))
                    }
                    placeholder="የጠዋት ፈረቃ"
                    className="mt-1"
                  />
                </div>
              </div>

              {/* Times, in the order the day runs. The Ethiopian clock's hour, minute and period need a full row. */}
              <div
                className={cn(
                  "grid gap-3",
                  clock === "24h" &&
                    (form.split_enabled
                      ? "grid-cols-2 sm:grid-cols-4"
                      : "grid-cols-2"),
                )}
              >
                <div>
                  <Label htmlFor="start-time-required">
                    {t("shifts_page.start_time_required")}
                  </Label>
                  <ClockTimeInput
                    id="start-time-required"
                    aria-label={t("shifts_page.start_time_required")}
                    value={form.start_time}
                    onChange={(v) => setForm((f) => ({ ...f, start_time: v }))}
                    disabled={boundsLocked}
                    className="mt-1"
                  />
                </div>
                {form.split_enabled && (
                  <>
                    <FormField
                      id="split-out-time"
                      label={t(
                        "shifts_page.split_out_time",
                        "First segment ends",
                      )}
                      error={splitOutError}
                    >
                      <ClockTimeInput
                        id="split-out-time"
                        aria-label={t(
                          "shifts_page.split_out_time",
                          "First segment ends",
                        )}
                        value={form.split_out_time}
                        disabled={segmentsLocked}
                        onChange={(v) => {
                          setServerErrors({});
                          setForm((f) => ({ ...f, split_out_time: v }));
                        }}
                      />
                    </FormField>
                    <FormField
                      id="split-in-time"
                      label={t(
                        "shifts_page.split_in_time",
                        "Second segment starts",
                      )}
                      error={splitInError}
                    >
                      <ClockTimeInput
                        id="split-in-time"
                        aria-label={t(
                          "shifts_page.split_in_time",
                          "Second segment starts",
                        )}
                        value={form.split_in_time}
                        disabled={segmentsLocked}
                        onChange={(v) => {
                          setServerErrors({});
                          setForm((f) => ({ ...f, split_in_time: v }));
                        }}
                      />
                    </FormField>
                  </>
                )}
                <div>
                  <Label htmlFor="end-time-required">
                    {t("shifts_page.end_time_required")}
                  </Label>
                  <ClockTimeInput
                    id="end-time-required"
                    aria-label={t("shifts_page.end_time_required")}
                    value={form.end_time}
                    onChange={(v) => setForm((f) => ({ ...f, end_time: v }))}
                    disabled={boundsLocked}
                    className="mt-1"
                  />
                </div>
              </div>

              {/* Duration preview */}
              {form.start_time && form.end_time && (
                <p className="text-sm text-muted-foreground -mt-2">
                  {t("shifts_page.worked_label")}:{" "}
                  <strong>
                    {workedHours(previewShift, form.break_minutes)}
                  </strong>
                  {previewTakenOff && ` (${previewTakenOff})`}
                </p>
              )}

              {/* Second segment */}
              <div className="space-y-3 rounded-lg border p-3">
                <SettingRow
                  id="second-segment"
                  title={t("shifts_page.second_segment", "Second segment")}
                  description={t(
                    "shifts_page.second_segment_help",
                    "Split the day in two, with unpaid time between.",
                  )}
                  details={t(
                    "shifts_page.second_segment_details",
                    "The first segment runs from the start time to the time you set here, and the second from its own start to the end time. People check out at the end of the first and back in at the start of the second. Arriving late for the second segment counts as late, as for the first.",
                  )}
                  warning={
                    segmentsLocked
                      ? undefined
                      : t(
                          "shifts_page.second_segment_warning",
                          "The time between the segments is not paid.",
                        )
                  }
                >
                  <Switch
                    disabled={segmentsLocked}
                    checked={form.split_enabled}
                    onCheckedChange={(v) => {
                      setServerErrors({});
                      setForm((f) => ({ ...f, split_enabled: v }));
                    }}
                  />
                </SettingRow>
                {segmentsLocked && (
                  <div
                    role="note"
                    className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-warning-edge bg-warning-soft p-3 text-sm text-warning-on-soft"
                  >
                    <p className="min-w-0 flex-1">
                      {attendanceRecords === 1
                        ? t(
                            "shifts_page.segments_locked_one",
                            "This shift has 1 attendance record, so its segments cannot change. To change them, duplicate the shift and assign the copy.",
                          )
                        : t(
                            "shifts_page.segments_locked_many",
                            "This shift has :count attendance records, so its segments cannot change. To change them, duplicate the shift and assign the copy.",
                            { count: attendanceRecords },
                          )}
                    </p>
                    {canCreate && editing && (
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={duplicateShift.isPending}
                        onClick={() =>
                          duplicateShift.mutate(editing.public_id, {
                            onSuccess: (copy) => {
                              setShowDialog(false);
                              toast.success(
                                t(
                                  "shifts_page.duplicated",
                                  "Created :name. Edit it, then assign it.",
                                  { name: copy.name },
                                ),
                              );
                            },
                            onError: onSaveError,
                          })
                        }
                      >
                        <Copy className="mr-2 h-3.5 w-3.5" />{" "}
                        {t("shifts_page.duplicate_shift", "Duplicate shift")}
                      </Button>
                    )}
                  </div>
                )}
              </div>

              {/* Minutes */}
              <div className="grid grid-cols-3 gap-3">
                <div>
                  <Label htmlFor="grace-min">
                    {t("shifts_page.grace", "Grace period")}
                  </Label>
                  <InputWithUnit
                    id="grace-min"
                    unit={t("common.unit_min", "min")}
                    type="number"
                    value={form.grace_minutes}
                    onChange={(e) =>
                      setForm((f) => ({
                        ...f,
                        grace_minutes: Number(e.target.value),
                      }))
                    }
                    min={0}
                    max={120}
                    className="mt-1 w-full"
                  />
                </div>
                <div>
                  <Label htmlFor="break-min">
                    {t("shifts_page.break_length", "Break length")}
                  </Label>
                  <InputWithUnit
                    id="break-min"
                    unit={t("common.unit_min", "min")}
                    type="number"
                    value={form.break_minutes}
                    onChange={(e) =>
                      setForm((f) => ({
                        ...f,
                        break_minutes: Number(e.target.value),
                      }))
                    }
                    min={0}
                    max={180}
                    aria-describedby={
                      form.split_enabled ? "break-min-hint" : undefined
                    }
                    className="mt-1 w-full"
                  />
                  {form.split_enabled && (
                    <p
                      id="break-min-hint"
                      className="mt-1 text-xs text-muted-foreground"
                    >
                      {t(
                        "shifts_page.break_hint_split",
                        "Taken once a day, besides the unpaid time between the segments.",
                      )}
                    </p>
                  )}
                </div>
                <div>
                  <Label htmlFor="early-leave-min">
                    {t("shifts_page.early_leave", "Early leave")}
                  </Label>
                  <InputWithUnit
                    id="early-leave-min"
                    unit={t("common.unit_min", "min")}
                    type="number"
                    value={form.early_departure_minutes}
                    onChange={(e) =>
                      setForm((f) => ({
                        ...f,
                        early_departure_minutes: Number(e.target.value),
                      }))
                    }
                    min={0}
                    max={120}
                    className="mt-1 w-full"
                  />
                </div>
              </div>

              {/* Working days */}
              <div>
                <Label id="shift-working-days-label">
                  {t("shifts_page.working_days")}
                </Label>
                <div
                  role="group"
                  aria-labelledby="shift-working-days-label"
                  className="mt-2 flex gap-2 flex-wrap"
                >
                  {[1, 2, 3, 4, 5, 6, 7].map((d) => (
                    <button
                      key={d}
                      type="button"
                      onClick={() => toggleDay(d)}
                      className={cn(
                        "w-12 rounded-md py-1.5 text-xs font-medium transition-colors border",
                        activeDays.includes(d)
                          ? "bg-primary text-primary-foreground border-primary"
                          : "bg-background text-muted-foreground border-input hover:bg-muted",
                      )}
                    >
                      {formatWeekday(WEEKDAY_DATE(d))}
                    </button>
                  ))}
                </div>
              </div>

              {/* Toggles */}
              <div className="space-y-3 rounded-lg border p-3">
                <SettingRow
                  id="crosses-midnight"
                  title={t("shifts_page.crosses_midnight")}
                  description={t("shifts_page.crosses_midnight_desc")}
                >
                  <Switch
                    checked={form.crosses_midnight}
                    onCheckedChange={(v) =>
                      setForm((f) => ({ ...f, crosses_midnight: v }))
                    }
                  />
                </SettingRow>
                <SettingRow
                  id="default-shift"
                  title={t("shifts_page.default_shift")}
                  description={t("shifts_page.default_shift_desc")}
                >
                  <Switch
                    checked={form.is_default}
                    onCheckedChange={(v) =>
                      setForm((f) => ({ ...f, is_default: v }))
                    }
                  />
                </SettingRow>
                <SettingRow
                  id="active"
                  title={t("shifts_page.active")}
                  description={t("shifts_page.active_desc")}
                >
                  <Switch
                    checked={form.is_active}
                    onCheckedChange={(v) =>
                      setForm((f) => ({ ...f, is_active: v }))
                    }
                  />
                </SettingRow>
              </div>
            </div>

            <DialogFooter>
              <Button variant="outline" onClick={() => setShowDialog(false)}>
                {t("common.cancel")}
              </Button>
              <Button
                onClick={save}
                disabled={
                  !form.name ||
                  !form.start_time ||
                  !form.end_time ||
                  Boolean(splitOutClient || splitInClient) ||
                  saving
                }
              >
                {saving && <Loader2 className="mr-2 h-4 w-4 animate-spin" />}
                {editing
                  ? t("leave_types_page.save_changes")
                  : t("shifts_page.create_shift")}
              </Button>
            </DialogFooter>
          </DialogContent>
        </Dialog>
      </div>
      {confirmDialog}
    </RoleGate>
  );
}

/**
 * What a card says about who a shift reaches: the default shift's reach, then
 * the assignment count and, from the usage endpoint, the people it comes to.
 * Usage is asked only for a card with assignments; while it loads, or if it
 * fails, the count stands alone.
 */
function ShiftReach({ shift }: { shift: Shift }) {
  const { t } = useT();
  const count = shift.assignments_count;
  const usage = useShiftUsage(count && count > 0 ? shift.public_id : null);
  const people = usage.data?.people_up_to ?? 0;

  const parts: string[] = [];
  if (shift.is_default) {
    parts.push(
      t(
        "shifts_page.default_for_everyone",
        "Default for everyone without a shift of their own",
      ),
    );
  }
  if (count !== undefined && (count > 0 || !shift.is_default)) {
    parts.push(
      `${count} ${
        count === 1
          ? t("shifts_page.assignment_singular")
          : t("shifts_page.assignment_plural")
      }`,
    );
    if (people > 0) {
      parts.push(
        people === 1
          ? t("shifts_page.people_up_to_one", "up to 1 person")
          : t("shifts_page.people_up_to_many", "up to :count people", {
              count: people,
            }),
      );
    }
  }
  if (parts.length === 0) return null;

  return (
    <span className="ml-auto text-right text-xs text-muted-foreground">
      {parts.join(" · ")}
    </span>
  );
}

/**
 * Before an edit is saved: who it reaches, and what it does not touch.
 * Attendance is rated when it is punched and approved payroll is never
 * recalculated, so the change applies from the next punch onwards.
 */
function ShiftUsageNotice({ publicId }: { publicId: string }) {
  const { t } = useT();
  const usage = useShiftUsage(publicId);
  const u = usage.data;

  if (!u) return null;

  const inUse =
    u.people_up_to > 0 ||
    u.rotations.length > 0 ||
    u.is_default ||
    u.attendance_records > 0;

  if (!inUse) return null;

  return (
    <div
      role="note"
      className="flex gap-2 rounded-lg border border-l-4 border-l-primary bg-card p-3 text-sm"
    >
      <Info
        className="mt-0.5 h-4 w-4 shrink-0 text-primary"
        aria-hidden="true"
      />
      <div className="space-y-1 text-muted-foreground">
        {u.people_up_to > 0 && (
          <p className="text-foreground">
            {t(
              "shifts_page.usage_people",
              "This shift is assigned to up to :n people now or from a future date.",
              { n: u.people_up_to },
            )}
          </p>
        )}
        {u.is_default && (
          <p>
            {t(
              "shifts_page.usage_default",
              "It is the default shift for everyone without one of their own.",
            )}
          </p>
        )}
        {u.rotations.length > 0 && (
          <p>
            {t(
              "shifts_page.usage_rotations",
              "Used in the rotations: :names.",
              {
                names: u.rotations.join(", "),
              },
            )}
          </p>
        )}
        <p>
          {t(
            "shifts_page.usage_history",
            "Changes apply from the next check-in. Attendance already recorded and approved payroll are not recalculated.",
          )}
        </p>
      </div>
    </div>
  );
}
