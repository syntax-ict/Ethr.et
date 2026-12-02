"use client";

import { formatShiftHours } from "@/features/shifts/segments";
import { useMemo, useState } from "react";
import { branchesApi, departmentsApi } from "@/features/organization/api";
import Link from "next/link";
import { CalendarSync, Plus, Loader2, Moon, ArrowLeft } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { DualCalendarDateInput } from "@/components/shared/dual-calendar-date-input";
import { Label } from "@/components/ui/label";
import { FormField } from "@/components/patterns/FormField";
import { HowItWorks } from "@/components/patterns/SettingRow";
import { InputWithUnit } from "@/components/shared/input-with-unit";
import { Switch } from "@/components/ui/switch";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { PageActions } from "@/components/shared/page-actions";
import { RoleGate } from "@/components/shared/role-gate";
import { SimpleTable, TableRowActions } from "@/components/shared/simple-table";
import { QueryBoundary } from "@/components/patterns";
import { useT } from "@/lib/i18n/useT";
import { useConfirm } from "@/components/shared/use-confirm";
import { toast } from "sonner";
import { cn } from "@/lib/utils";
import { useAssignableEmployees, useShifts } from "@/features/shifts/api";
import { addDaysIso, todayIso } from "@/features/shifts/dates";
import { useDateFormatters } from "@/lib/hooks/useTenantTimezone";
import { usePermissions } from "@/lib/hooks/usePermissions";
import {
  useShiftRotations,
  useCreateShiftRotation,
  useUpdateShiftRotation,
  useDeleteShiftRotation,
  useRotationPreview,
  useAssignShiftRotation,
  resizeSteps,
  type ShiftRotation,
  type ShiftRotationStepInput,
} from "@/features/shifts/rotations";
import { apiErrorDetail, apiErrorMessage } from "@/lib/api/error-message";
import { EmptyState } from "@/components/shared/empty-state";

/** Sentinel for the rest-day option: Radix Select cannot hold an empty value. */
const REST = "__rest__";

const DEFAULT_CYCLE = 14;

interface RotationForm {
  name: string;
  name_am: string;
  description: string;
  cycle_days: number;
  is_active: boolean;
  steps: ShiftRotationStepInput[];
}

const EMPTY_FORM: RotationForm = {
  name: "",
  name_am: "",
  description: "",
  cycle_days: DEFAULT_CYCLE,
  is_active: true,
  steps: resizeSteps([], DEFAULT_CYCLE),
};

export default function ShiftRotationsPage() {
  const { t } = useT();
  const { requestConfirm, confirmDialog } = useConfirm();
  const { hasPermission } = usePermissions();
  // ShiftRotationPolicy::delete checks `shift.delete`, a tenant-admin grant;
  // HR admins reach this page but cannot delete, so they are not offered it.
  const canDelete = hasPermission("shift.delete");
  const [showDialog, setShowDialog] = useState(false);
  const [editing, setEditing] = useState<ShiftRotation | null>(null);
  const [form, setForm] = useState<RotationForm>(EMPTY_FORM);
  const [previewOf, setPreviewOf] = useState<ShiftRotation | null>(null);
  const [assigning, setAssigning] = useState<ShiftRotation | null>(null);

  const rotationsQuery = useShiftRotations();
  const { data: shiftsData } = useShifts();
  const shifts = useMemo(() => shiftsData?.data ?? [], [shiftsData]);

  const create = useCreateShiftRotation();
  const update = useUpdateShiftRotation(editing?.public_id ?? "");
  const destroy = useDeleteShiftRotation();
  const saving = create.isPending || update.isPending;

  function openCreate() {
    setEditing(null);
    setForm(EMPTY_FORM);
    setShowDialog(true);
  }

  function openEdit(rotation: ShiftRotation) {
    setEditing(rotation);
    setForm({
      name: rotation.name,
      name_am: rotation.name_am ?? "",
      description: rotation.description ?? "",
      cycle_days: rotation.cycle_days,
      is_active: rotation.is_active,
      steps: resizeSteps(
        (rotation.steps ?? []).map((s) => ({
          day_offset: s.day_offset,
          shift_id: s.shift?.public_id ?? null,
        })),
        rotation.cycle_days,
      ),
    });
    setShowDialog(true);
  }

  function setCycleDays(next: number) {
    // Steps are regenerated rather than merely appended to: shrinking the cycle
    // must drop the now-unreachable tail, which the API rejects outright.
    setForm((f) => ({
      ...f,
      cycle_days: next,
      steps: resizeSteps(f.steps, next),
    }));
  }

  function setStepShift(offset: number, shiftId: string | null) {
    setForm((f) => ({
      ...f,
      steps: f.steps.map((s) =>
        s.day_offset === offset ? { ...s, shift_id: shiftId } : s,
      ),
    }));
  }

  function save() {
    const payload = {
      name: form.name,
      name_am: form.name_am || null,
      description: form.description || null,
      cycle_days: form.cycle_days,
      is_active: form.is_active,
      steps: form.steps,
    };

    const callbacks = {
      onSuccess: () => {
        toast.success(
          editing
            ? t("rotations_page.updated", "Rotation updated")
            : t("rotations_page.created", "Rotation created"),
        );
        setShowDialog(false);
      },
      onError: (err: unknown) => {
        toast.error(
          apiErrorMessage(
            err,
            t("rotations_page.save_failed", "Could not save rotation"),
          ),
        );
      },
    };

    if (editing) update.mutate(payload, callbacks);
    else create.mutate(payload, callbacks);
  }

  async function remove(rotation: ShiftRotation) {
    if (
      !(await requestConfirm({
        title: t(
          "rotations_page.delete_confirm_title",
          "Delete the rotation :name?",
          { name: rotation.name },
        ),
        description: t(
          "rotations_page.delete_confirm_description",
          "The rotation is removed from the list. This cannot be undone.",
        ),
        confirmLabel: t("rotations_page.delete_confirm", "Delete rotation"),
        variant: "destructive",
      }))
    )
      return;
    destroy.mutate(rotation.public_id, {
      onSuccess: () =>
        toast.success(t("rotations_page.deleted", "Rotation deleted")),
      // A 409 means the rotation still has a current or upcoming assignment;
      // the API's `detail` says how many, which the generic line cannot.
      onError: (err: unknown) => {
        toast.error(
          apiErrorDetail(err) ??
            t("rotations_page.delete_failed", "Could not delete rotation"),
        );
      },
    });
  }

  // Gated at the same tier as the shifts page it sits beside: a rotation is a
  // way of scheduling shifts, so the same people manage both.
  return (
    <RoleGate minRole="hr_admin">
      <div className="space-y-6">
        <PageActions
          actions={
            <div className="flex gap-2">
              <Link href="/shifts">
                <Button variant="outline">
                  <ArrowLeft className="mr-2 h-4 w-4" />
                  {t("rotations_page.back_to_shifts", "Shifts")}
                </Button>
              </Link>
              <Button onClick={openCreate}>
                <Plus className="mr-2 h-4 w-4" />
                {t("rotations_page.new_rotation", "New rotation")}
              </Button>
            </div>
          }
        />

        <QueryBoundary
          query={rotationsQuery}
          isEmpty={(d) => (d?.data?.length ?? 0) === 0}
          empty={
            <Card>
              <CardContent className="pt-6">
                <EmptyState
                  icon={CalendarSync}
                  size="sm"
                  headingLevel="h2"
                  title={t(
                    "rotations_page.empty",
                    "No rotations yet. Create one to schedule teams that cycle through shifts.",
                  )}
                  action={
                    <Button onClick={openCreate}>
                      <Plus className="mr-2 h-4 w-4" />
                      {t("rotations_page.new_rotation", "New rotation")}
                    </Button>
                  }
                />
              </CardContent>
            </Card>
          }
        >
          {(data) => (
            <Card>
              <CardContent className="pt-6">
                <SimpleTable
                  mobileCards
                  caption={t("rotations_page.title", "Shift Rotations")}
                  headers={[
                    t("rotations_page.name", "Name"),
                    t("rotations_page.cycle", "Cycle"),
                    t("rotations_page.pattern", "Pattern"),
                    t("rotations_page.status", "Status"),
                  ]}
                  align={["left", "right", "left", "left"]}
                  colClassName={["", "", "hidden md:table-cell", ""]}
                  rows={data.data.map((rotation) => ({
                    key: rotation.public_id,
                    cells: [
                      <span key="n" className="font-medium">
                        {rotation.name}
                      </span>,
                      t("rotations_page.n_days", ":count days", {
                        count: rotation.cycle_days,
                      }),
                      <span key="p" className="text-muted-foreground">
                        {
                          (rotation.steps ?? []).filter((s) => !s.is_rest_day)
                            .length
                        }{" "}
                        {t("rotations_page.working_days", "working")} ·{" "}
                        {
                          (rotation.steps ?? []).filter((s) => s.is_rest_day)
                            .length
                        }{" "}
                        {t("rotations_page.rest_days", "rest")}
                      </span>,
                      <Badge
                        key="s"
                        variant={rotation.is_active ? "default" : "secondary"}
                      >
                        {rotation.is_active
                          ? t("common.active", "Active")
                          : t("common.inactive", "Inactive")}
                      </Badge>,
                    ],
                    actions: (
                      <div className="flex justify-end gap-1">
                        <Button
                          size="sm"
                          variant="ghost"
                          onClick={() => setPreviewOf(rotation)}
                        >
                          {t("rotations_page.preview", "Preview")}
                        </Button>
                        <Button
                          size="sm"
                          variant="ghost"
                          onClick={() => setAssigning(rotation)}
                        >
                          {t("rotations_page.assign", "Assign")}
                        </Button>
                        {/* Rendered here, not as the row's onEdit/onDelete:
                            SimpleTable shows `actions` *instead of* those, so
                            passing both left a rotation impossible to edit or
                            delete from this page. */}
                        <TableRowActions
                          onEdit={() => openEdit(rotation)}
                          onDelete={
                            canDelete ? () => remove(rotation) : undefined
                          }
                        />
                      </div>
                    ),
                  }))}
                />
              </CardContent>
            </Card>
          )}
        </QueryBoundary>
      </div>

      <Dialog open={showDialog} onOpenChange={setShowDialog}>
        <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
          <DialogHeader>
            <DialogTitle>
              {editing
                ? t("rotations_page.edit_title", "Edit rotation")
                : t("rotations_page.new_rotation", "New rotation")}
            </DialogTitle>
            <DialogDescription>
              {t(
                "rotations_page.dialog_description",
                "Choose a shift for each day of the cycle. Days left as Rest are days off.",
              )}
            </DialogDescription>
          </DialogHeader>

          <div className="space-y-4">
            <div className="grid gap-4 sm:grid-cols-2">
              <div className="space-y-2">
                <Label htmlFor="rotation-name">
                  {t("rotations_page.name", "Name")}
                </Label>
                <Input
                  id="rotation-name"
                  value={form.name}
                  onChange={(e) =>
                    setForm((f) => ({ ...f, name: e.target.value }))
                  }
                />
              </div>
              <div className="space-y-2">
                <Label htmlFor="rotation-cycle">
                  {t("rotations_page.cycle_length", "Cycle length")}
                </Label>
                <InputWithUnit
                  id="rotation-cycle"
                  unit={t("common.unit_days", "days")}
                  type="number"
                  min={1}
                  max={366}
                  value={form.cycle_days}
                  onChange={(e) => setCycleDays(Number(e.target.value) || 1)}
                />
                <p className="text-xs text-muted-foreground">
                  {t(
                    "rotations_page.cycle_hint",
                    "7 for weekly, 14 for fortnightly, 8 for four-on-four-off.",
                  )}
                </p>
              </div>
            </div>

            <div className="space-y-2">
              <Label id="rotation-pattern-label">
                {t("rotations_page.pattern", "Pattern")}
              </Label>
              <div
                role="group"
                aria-labelledby="rotation-pattern-label"
                className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4"
              >
                {form.steps.map((step) => (
                  <div
                    key={step.day_offset}
                    className={cn(
                      "rounded-md border p-2",
                      step.shift_id === null && "bg-muted/50",
                    )}
                  >
                    <div className="mb-1 flex items-center justify-between">
                      <span className="text-xs font-medium text-muted-foreground">
                        {t("rotations_page.day", "Day")} {step.day_offset + 1}
                      </span>
                      {step.shift_id === null && (
                        <Moon
                          className="h-3 w-3 text-muted-foreground"
                          aria-hidden="true"
                        />
                      )}
                    </div>
                    <Select
                      value={step.shift_id ?? REST}
                      onValueChange={(v) =>
                        setStepShift(step.day_offset, v === REST ? null : v)
                      }
                    >
                      <SelectTrigger
                        aria-label={`${t("rotations_page.day", "Day")} ${step.day_offset + 1}`}
                      >
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value={REST}>
                          {t("rotations_page.rest", "Rest")}
                        </SelectItem>
                        {shifts.map((s) => (
                          <SelectItem key={s.public_id} value={s.public_id}>
                            {s.name}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </div>
                ))}
              </div>
            </div>

            <div className="flex items-center gap-2">
              <Switch
                aria-label={t("shifts.rotation_active", "Rotation active")}
                id="rotation-active"
                checked={form.is_active}
                onCheckedChange={(v) =>
                  setForm((f) => ({ ...f, is_active: v }))
                }
              />
              <Label htmlFor="rotation-active">
                {t("common.active", "Active")}
              </Label>
            </div>
          </div>

          <DialogFooter>
            <Button variant="outline" onClick={() => setShowDialog(false)}>
              {t("common.cancel", "Cancel")}
            </Button>
            <Button onClick={save} disabled={saving || !form.name}>
              {saving && <Loader2 className="mr-2 h-4 w-4 animate-spin" />}
              {t("common.save", "Save")}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <RotationPreviewDialog
        rotation={previewOf}
        onClose={() => setPreviewOf(null)}
      />

      <RotationAssignDialog
        rotation={assigning}
        onClose={() => setAssigning(null)}
      />
      {confirmDialog}
    </RoleGate>
  );
}

function RotationAssignDialog({
  rotation,
  onClose,
}: {
  rotation: ShiftRotation | null;
  onClose: () => void;
}) {
  const { t } = useT();
  const [type, setType] = useState<"employee" | "department" | "branch">(
    "employee",
  );
  const [targetId, setTargetId] = useState("");
  const [effectiveFrom, setEffectiveFrom] = useState(todayIso());
  const [effectiveTo, setEffectiveTo] = useState("");
  const [anchorDate, setAnchorDate] = useState("");

  const assign = useAssignShiftRotation();

  // Only the list actually being chosen from is fetched, matching the shift
  // assignments page — three eager lists would be three requests for two the
  // user will never open.
  const { data: employees } = useAssignableEmployees(
    rotation !== null && type === "employee",
  );
  const { data: departments } = departmentsApi.useList();
  const { data: branches } = branchesApi.useList();

  const options: { public_id: string; name: string }[] =
    type === "employee"
      ? (employees?.data ?? [])
      : type === "department"
        ? (departments?.data ?? [])
        : (branches?.data ?? []);

  function submit() {
    if (!rotation) return;

    assign.mutate(
      {
        rotation_id: rotation.public_id,
        assignable_type: type,
        assignable_id: targetId,
        effective_from: effectiveFrom,
        effective_to: effectiveTo || null,
        // Omitted rather than sent equal to effective_from: the API already
        // defaults it, and sending it explicitly would hide a later change to
        // that default.
        anchor_date: anchorDate || null,
      },
      {
        onSuccess: () => {
          toast.success(t("rotations_page.assigned", "Rotation assigned"));
          setTargetId("");
          setAnchorDate("");
          onClose();
        },
        onError: (err: unknown) => {
          toast.error(
            apiErrorMessage(
              err,
              t("rotations_page.assign_failed", "Could not assign rotation"),
            ),
          );
        },
      },
    );
  }

  return (
    <Dialog open={rotation !== null} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>
            {t("rotations_page.assign_title", "Assign rotation")}
            {rotation ? ` · ${rotation.name}` : ""}
          </DialogTitle>
          <DialogDescription>
            {t(
              "rotations_page.assign_description",
              "Put an employee, department or branch onto this pattern.",
            )}
          </DialogDescription>
        </DialogHeader>

        <div className="space-y-4">
          <div className="grid gap-4 sm:grid-cols-2">
            <div className="space-y-2">
              <Label htmlFor="assign-type">
                {t("rotations_page.assign_to", "Assign to")}
              </Label>
              <Select
                value={type}
                onValueChange={(v) => {
                  setType(v as typeof type);
                  // The previous selection belongs to a different list.
                  setTargetId("");
                }}
              >
                <SelectTrigger id="assign-type">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="employee">
                    {t("shifts_settings_page.employee", "Employee")}
                  </SelectItem>
                  <SelectItem value="department">
                    {t("shifts_settings_page.department", "Department")}
                  </SelectItem>
                  <SelectItem value="branch">
                    {t("shifts_settings_page.branch", "Branch")}
                  </SelectItem>
                </SelectContent>
              </Select>
            </div>

            <div className="space-y-2">
              <Label htmlFor="assign-target">
                {t("rotations_page.target", "Who")}
              </Label>
              <Select value={targetId} onValueChange={setTargetId}>
                <SelectTrigger id="assign-target">
                  <SelectValue placeholder={t("common.select", "Select...")} />
                </SelectTrigger>
                <SelectContent>
                  {options.map((o) => (
                    <SelectItem key={o.public_id} value={o.public_id}>
                      {o.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <div className="space-y-2">
              <Label htmlFor="assign-from">
                {t("rotations_page.effective_from", "Effective from")}
              </Label>
              <DualCalendarDateInput
                id="assign-from"
                value={effectiveFrom}
                onChange={setEffectiveFrom}
              />
            </div>
            <div className="space-y-2">
              <Label htmlFor="assign-to">
                {t("rotations_page.effective_to", "Effective to (optional)")}
              </Label>
              <DualCalendarDateInput
                id="assign-to"
                value={effectiveTo}
                onChange={setEffectiveTo}
              />
            </div>
          </div>

          <div className="space-y-1">
            <FormField
              id="assign-anchor"
              label={t("rotations_page.anchor_date", "Cycle start (optional)")}
              hint={t(
                "rotations_page.anchor_help",
                "The date that counts as day 1 of the pattern.",
              )}
            >
              {(control) => (
                <DualCalendarDateInput
                  {...control}
                  value={anchorDate}
                  onChange={setAnchorDate}
                />
              )}
            </FormField>
            <HowItWorks>
              {t(
                "rotations_page.anchor_details",
                "Leave it empty to start at the effective date. Set it only when someone joins a team already part-way through its cycle.",
              )}
            </HowItWorks>
          </div>
        </div>

        <DialogFooter>
          <Button variant="outline" onClick={onClose}>
            {t("common.cancel", "Cancel")}
          </Button>
          <Button
            onClick={submit}
            disabled={assign.isPending || !targetId || !effectiveFrom}
          >
            {assign.isPending && (
              <Loader2 className="mr-2 h-4 w-4 animate-spin" />
            )}
            {t("rotations_page.assign", "Assign")}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function RotationPreviewDialog({
  rotation,
  onClose,
}: {
  rotation: ShiftRotation | null;
  onClose: () => void;
}) {
  const { t } = useT();
  const { formatDate, formatTimeOfDay } = useDateFormatters();
  const [anchor, setAnchor] = useState(todayIso());

  // Two cycles, so the repeat itself is visible rather than inferred.
  const span = rotation ? Math.min(rotation.cycle_days * 2, 60) : 14;
  const preview = useRotationPreview(
    rotation?.public_id ?? "",
    { from: anchor, to: addDaysIso(anchor, span - 1), anchor_date: anchor },
    rotation !== null,
  );

  return (
    <Dialog open={rotation !== null} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
        <DialogHeader>
          <DialogTitle>
            {t("rotations_page.preview_title", "Preview")}
            {rotation ? ` · ${rotation.name}` : ""}
          </DialogTitle>
          <DialogDescription>
            {t(
              "rotations_page.preview_description",
              "The resolved pattern, calculated by the server so it matches what attendance will apply.",
            )}
          </DialogDescription>
        </DialogHeader>

        <div className="space-y-2">
          <Label htmlFor="preview-anchor">
            {t("rotations_page.start_date", "Start date")}
          </Label>
          <DualCalendarDateInput
            id="preview-anchor"
            value={anchor}
            onChange={setAnchor}
          />
        </div>

        {rotation && (
          <QueryBoundary query={preview}>
            {(data) => (
              <SimpleTable
                mobileCards
                caption={t("rotations_page.preview_title", "Preview")}
                headers={[
                  t("rotations_page.date", "Date"),
                  t("rotations_page.shift", "Shift"),
                ]}
                maxHeight="45vh"
                rows={data.days.map((day) => ({
                  key: day.date,
                  className: day.is_rest_day ? "bg-muted/40" : undefined,
                  cells: [
                    formatDate(day.date),
                    day.is_rest_day ? (
                      <span
                        key="r"
                        className="flex items-center gap-1 text-muted-foreground"
                      >
                        <Moon className="h-3 w-3" aria-hidden="true" />
                        {t("rotations_page.rest", "Rest")}
                      </span>
                    ) : (
                      <span key="s">
                        {day.shift?.name}{" "}
                        <span className="text-xs text-muted-foreground">
                          {day.shift
                            ? formatShiftHours(day.shift, formatTimeOfDay)
                            : ""}
                        </span>
                      </span>
                    ),
                  ],
                }))}
              />
            )}
          </QueryBoundary>
        )}

        <DialogFooter>
          <Button variant="outline" onClick={onClose}>
            {t("common.close", "Close")}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
