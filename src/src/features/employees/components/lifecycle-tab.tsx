"use client";

import { Alert } from "@/components/ui/alert";
import { useState } from "react";
import { Loader2, GitCommit, ArrowRight } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { DualCalendarDateInput } from "@/components/shared/dual-calendar-date-input";
import { Label } from "@/components/ui/label";
import { RadioGroup, RadioGroupItem } from "@/components/ui/radio-group";
import { Skeleton } from "@/components/ui/skeleton";
import { Textarea } from "@/components/ui/textarea";
import { Badge } from "@/components/ui/badge";
import { cn } from "@/lib/utils";
import { statusClasses } from "@/lib/status/registry";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogFooter,
} from "@/components/ui/dialog";
import { FormField } from "@/components/patterns/FormField";
import { FormErrorSummary } from "@/components/patterns/FormErrorSummary";
import { QueryBoundary } from "@/components/patterns/QueryBoundary";
import { Controller } from "react-hook-form";
import { usePermissions } from "@/lib/hooks/usePermissions";
import { useT } from "@/lib/i18n/useT";
import { useDateFormatters } from "@/lib/hooks/useTenantTimezone";
import { todayIn } from "@/lib/utils/date";
import { useZodForm } from "@/lib/forms/use-zod-form";
import { rules, fieldMessage } from "@/lib/forms/rules";
import { z } from "zod";
import { toast } from "sonner";
import {
  useEmployeeTransitions,
  useTransitionEmployee,
  type TransitionPayload,
} from "../api";
import { PaidMonthNotice } from "./paid-month-notice";
import { EmptyState } from "@/components/shared/empty-state";

// ── LIFECYCLE TAB ──────────────────────────────────────────────

const ALLOWED_TRANSITIONS: Record<string, string[]> = {
  hired: ["probation", "confirmed"],
  probation: ["confirmed", "terminated"],
  confirmed: ["suspended", "resigned", "terminated", "retired"],
  suspended: ["confirmed", "terminated"],
  resigned: [],
  terminated: [],
  retired: [],
};

/** The status's solid colour, from the registry; nothing for a status it does not name. */
function statusDot(status: string | null | undefined): string | undefined {
  return status && status in STATUS_LABEL
    ? statusClasses(status).solid
    : undefined;
}

const STATUS_LABEL: Record<string, string> = {
  hired: "Hired",
  probation: "Probation",
  confirmed: "Confirmed",
  suspended: "Suspended",
  resigned: "Resigned",
  terminated: "Terminated",
  retired: "Retired",
};

const transitionSchema = z.object({
  // The choice is made by clicking a status card, so there is no control to
  // blur — an empty value can only be caught on submit, which is exactly when
  // the message below appears.
  to_status: z.string().min(1, "employee.lifecycle.status_required"),
  reason: rules.text(1000),
  effective_date: rules.date(),
});
type TransitionValues = z.infer<typeof transitionSchema>;

// Today where the organisation is: `toISOString()` is the UTC date, which
// is yesterday in Addis Ababa until 03:00.
const emptyTransition = (timeZone: string): TransitionValues => ({
  to_status: "",
  reason: "",
  effective_date: todayIn(timeZone),
});

export function LifecycleTab({
  employeeId,
  currentStatus,
}: {
  employeeId: string;
  currentStatus: string;
}) {
  const { t } = useT();
  const { formatDate, timeZone } = useDateFormatters();
  const { can } = usePermissions();
  const canTransition = can.manageEmployees;
  const [dialogOpen, setDialogOpen] = useState(false);

  const {
    register,
    control,
    submit,
    reset,
    watch,
    setValue,
    rootError,
    formState: { errors, isSubmitting },
  } = useZodForm<TransitionValues>({
    schema: transitionSchema,
    defaultValues: emptyTransition(timeZone),
  });

  const selectedStatus = watch("to_status");
  // Resigned, terminated and retired set the leaving date, which moves what
  // every month from it was owed.
  const setsLeavingDate = ["resigned", "terminated", "retired"].includes(
    selectedStatus,
  );

  // Through QueryBoundary, so a failed load is not reported as "No
  // transitions yet. Employee is in initial state."
  const query = useEmployeeTransitions(employeeId);
  const transitionMut = useTransitionEmployee(employeeId);

  // The server enforces the same state machine `ALLOWED_TRANSITIONS` mirrors,
  // and it is the authority on whether this particular employee can move — a
  // rejection propagates out of here into `submit()`, so its refusal stays on
  // screen in the dialog instead of in a toast that outlives the closed form.
  async function onTransition(values: TransitionValues) {
    await transitionMut.mutateAsync({
      ...values,
      // A string in the form, picked only from ALLOWED_TRANSITIONS' values.
      to_status: values.to_status as TransitionPayload["to_status"],
    });
    toast.success(t("employee.lifecycle.transitioned", "Status transitioned"));
    setDialogOpen(false);
    reset(emptyTransition(timeZone));
  }

  const allowed = ALLOWED_TRANSITIONS[currentStatus] ?? [];
  const isTerminal = allowed.length === 0;

  return (
    <Card>
      <CardHeader className="flex flex-row items-center justify-between">
        <CardTitle className="text-base">
          {t("employee.lifecycle.title", "Employment Lifecycle")}
        </CardTitle>
        {!isTerminal && canTransition && (
          <Button size="sm" onClick={() => setDialogOpen(true)}>
            <GitCommit className="mr-2 h-3 w-3" />{" "}
            {t("employee.lifecycle.transition_btn", "Transition Status")}
          </Button>
        )}
      </CardHeader>
      <CardContent>
        {isTerminal && (
          <Alert variant="warning" className="mb-4">
            <div>
              <p className="text-sm font-medium">
                {t(
                  "employee.lifecycle.terminal_title",
                  "Employee is in a terminal status",
                )}
              </p>
              <p className="text-xs text-muted-foreground">
                Status &ldquo;{STATUS_LABEL[currentStatus]}&rdquo; cannot be
                transitioned further. Re-hire would require a new employee
                record.
              </p>
            </div>
          </Alert>
        )}

        <div className="space-y-4">
          {/* Current status as the top of the timeline */}
          <div className="flex items-center gap-3 rounded-lg border-2 border-primary bg-primary/5 p-3">
            <div
              className={cn("h-3 w-3 rounded-full", statusDot(currentStatus))}
            />
            <div className="flex-1">
              <p className="text-sm font-semibold">
                {t("employee.lifecycle.currently", "Currently:")}{" "}
                {STATUS_LABEL[currentStatus] ?? currentStatus}
              </p>
              <p className="text-xs text-muted-foreground">
                {t("employee.lifecycle.active_status", "Active status")}
              </p>
            </div>
          </div>

          <QueryBoundary
            query={query}
            loading={
              <div className="space-y-2">
                {Array.from({ length: 2 }).map((_, i) => (
                  <Skeleton key={i} className="h-16 w-full" />
                ))}
              </div>
            }
            empty={
              <EmptyState
                size="sm"
                title={t(
                  "employee.lifecycle.no_transitions",
                  "No transitions yet. Employee is in initial state.",
                )}
              />
            }
          >
            {(transitions) => (
              <div className="space-y-3">
                <p className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                  {t("employee.lifecycle.history", "History")}
                </p>
                <div className="relative space-y-3">
                  {/* Vertical line through the timeline */}
                  <div className="absolute left-[7px] top-3 bottom-3 w-px bg-border" />
                  {transitions
                    .slice()
                    .sort(
                      (a, b) =>
                        new Date(b.effective_date ?? 0).getTime() -
                        new Date(a.effective_date ?? 0).getTime(),
                    )
                    .map((tr) => (
                      <div
                        key={tr.public_id}
                        className="relative flex gap-3 pl-0"
                      >
                        <div
                          className={cn(
                            "z-10 mt-1 h-3.5 w-3.5 shrink-0 rounded-full ring-2 ring-background",
                            statusDot(tr.to_status),
                          )}
                        />
                        <div className="flex-1 min-w-0 rounded-lg border p-3">
                          <div className="flex flex-wrap items-center gap-2">
                            <Badge
                              variant="outline"
                              className="text-caption font-mono"
                            >
                              {STATUS_LABEL[tr.from_status ?? ""] ??
                                tr.from_status}
                            </Badge>
                            <ArrowRight className="h-3 w-3 text-muted-foreground" />
                            <Badge
                              variant="outline"
                              className={cn(
                                "text-caption font-mono border-0",
                                statusDot(tr.to_status),
                                "text-text-inverse",
                              )}
                            >
                              {STATUS_LABEL[tr.to_status ?? ""] ?? tr.to_status}
                            </Badge>
                            <span className="ml-auto text-xs text-muted-foreground">
                              {tr.effective_date
                                ? formatDate(tr.effective_date)
                                : ""}
                            </span>
                          </div>
                          {tr.reason && (
                            <p className="mt-2 text-sm text-foreground">
                              {tr.reason}
                            </p>
                          )}
                          {/* EmployeeSummaryResource over the approving User: a
                            name, never an email. */}
                          {tr.approved_by && (
                            <p className="mt-1 text-xs text-muted-foreground">
                              by {tr.approved_by.name}
                            </p>
                          )}
                        </div>
                      </div>
                    ))}
                </div>
              </div>
            )}
          </QueryBoundary>
        </div>
      </CardContent>

      <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>
              {t(
                "employee.lifecycle.transition_title",
                "Transition Employee Status",
              )}
            </DialogTitle>
          </DialogHeader>
          <form
            onSubmit={submit(
              onTransition,
              t("employee.lifecycle.transition_failed", "Transition failed"),
            )}
            className="space-y-4"
            noValidate
          >
            <FormErrorSummary message={rootError} />
            <div className="rounded-lg border bg-muted/30 p-3 text-sm">
              <p className="text-xs text-muted-foreground">
                {t("employee.lifecycle.current_status_label", "Current status")}
              </p>
              <p className="mt-0.5 font-medium capitalize">
                {STATUS_LABEL[currentStatus] ?? currentStatus}
              </p>
            </div>
            <div>
              <Label id="transition_status_label">
                {t("employee.lifecycle.new_status", "New Status")} *
              </Label>
              <RadioGroup
                variant="segmented"
                aria-labelledby="transition_status_label"
                aria-invalid={errors.to_status ? true : undefined}
                value={selectedStatus ?? ""}
                onValueChange={(next) => {
                  const status = allowed.find((s) => s === next);
                  if (status)
                    setValue("to_status", status, { shouldValidate: true });
                }}
                className="mt-2 grid min-h-0 w-full items-stretch justify-stretch gap-2 rounded-none bg-transparent p-0 text-foreground sm:grid-cols-2"
              >
                {allowed.map((status) => (
                  <RadioGroupItem
                    key={status}
                    value={status}
                    className="justify-start gap-2 whitespace-normal rounded-lg border-2 border-border p-3 text-left hover:border-primary/50 data-[state=checked]:border-primary data-[state=checked]:bg-primary/5 data-[state=checked]:shadow-none"
                  >
                    <div
                      className={cn(
                        "h-2.5 w-2.5 rounded-full",
                        statusDot(status),
                      )}
                    />
                    <span className="text-sm font-medium">
                      {STATUS_LABEL[status]}
                    </span>
                  </RadioGroupItem>
                ))}
              </RadioGroup>
              {errors.to_status?.message && (
                <p
                  role="alert"
                  className="mt-1.5 text-xs font-medium text-destructive"
                >
                  {fieldMessage(t, errors.to_status.message)}
                </p>
              )}
            </div>

            <FormField
              id="transition_effective_date"
              label={t("employee.lifecycle.effective_date", "Effective Date")}
              required
              error={fieldMessage(t, errors.effective_date?.message)}
            >
              {(control_) => (
                <Controller
                  name="effective_date"
                  control={control}
                  render={({ field }) => (
                    <DualCalendarDateInput
                      {...control_}
                      value={field.value}
                      onChange={field.onChange}
                      className="mt-1"
                    />
                  )}
                />
              )}
            </FormField>

            <PaidMonthNotice
              employeeId={employeeId}
              from={watch("effective_date")}
              enabled={setsLeavingDate}
            />

            <FormField
              id="transition_reason"
              label={t("employee.lifecycle.reason", "Reason")}
              error={fieldMessage(t, errors.reason?.message)}
            >
              <Textarea
                {...register("reason")}
                placeholder={t(
                  "employee.lifecycle.reason_placeholder",
                  "Optional: context for the transition",
                )}
                rows={3}
                className="mt-1"
              />
            </FormField>
            <DialogFooter>
              <Button
                type="button"
                variant="outline"
                onClick={() => setDialogOpen(false)}
              >
                {t("common.cancel", "Cancel")}
              </Button>
              <Button type="submit" disabled={isSubmitting}>
                {isSubmitting && (
                  <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                )}
                {t("employee.lifecycle.apply_transition", "Apply Transition")}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </Card>
  );
}
