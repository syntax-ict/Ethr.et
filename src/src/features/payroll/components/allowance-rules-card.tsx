"use client";

import { useState } from "react";
import { Coins, Loader2, Pencil, Plus, Trash2 } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Switch } from "@/components/ui/switch";
import { SettingRow } from "@/components/patterns/SettingRow";
import { EmptyState } from "@/components/shared/empty-state";
import { SimpleTable } from "@/components/shared/simple-table";
import { useConfirm } from "@/components/shared/use-confirm";
import { QueryBoundary } from "@/components/patterns/QueryBoundary";
import { FormField } from "@/components/patterns/FormField";
import { FormErrorSummary } from "@/components/patterns/FormErrorSummary";
import { Controller } from "react-hook-form";
import { useZodForm } from "@/lib/forms/use-zod-form";
import { rules as rulesLib, fieldMessage } from "@/lib/forms/rules";
import { z } from "zod";
import { useSaveStatus } from "@/components/shared/save-status";
import { useUnsavedChangesWarning } from "@/lib/hooks/useUnsavedChangesWarning";
import { useT } from "@/lib/i18n/useT";
import { usePermissions } from "@/lib/hooks/usePermissions";
import { centsToETB, etbToCents, formatETB } from "@/lib/utils/currency";
import { statusBadgeClass } from "@/lib/utils/status-colors";
import { toast } from "sonner";
import {
  useAllowanceRules,
  useCreateAllowanceRule,
  useDeleteAllowanceRule,
  useUpdateAllowanceRule,
  type AllowanceRule,
  type AllowanceRuleType,
} from "../api";
import { apiErrorMessage } from "@/lib/api/error-message";

interface FormState {
  name: string;
  type: AllowanceRuleType;
  /** ETB for a fixed rule, percent for a percentage rule. */
  value: string;
  is_taxable: boolean;
  is_active: boolean;
  sort_order: string;
}

const EMPTY_FORM: FormState = {
  name: "",
  type: "fixed",
  value: "",
  is_taxable: true,
  is_active: true,
  sort_order: "0",
};

/**
 * `value` means different things depending on `type`, so it is validated
 * against the chosen calculation rather than by one loose numeric rule: a
 * percentage above 100 is nonsense, while a fixed amount above 100 is routine.
 *
 * This replaces a `if (Number.isNaN(numeric)) return;` guard that made Save do
 * nothing at all — no request, no message, no closed dialog — for any
 * unparseable value.
 */
const allowanceSchema = z
  .object({
    name: rulesLib.requiredText(255),
    type: z.enum(["fixed", "percentage"]),
    value: z
      .string()
      .trim()
      .min(1, "validation.required")
      .regex(/^\d+(\.\d{1,2})?$/, "validation.amount"),
    is_taxable: z.boolean(),
    is_active: z.boolean(),
    sort_order: rulesLib.integer({ min: 0, max: 999 }),
  })
  .superRefine((data, ctx) => {
    if (data.type === "percentage" && Number(data.value) > 100) {
      ctx.addIssue({
        code: "custom",
        path: ["value"],
        message: "payroll_config.percent_range",
      });
    }
  });
type AllowanceValues = z.infer<typeof allowanceSchema>;

export function AllowanceRulesCard() {
  const { t } = useT();
  const rules = useAllowanceRules();
  const createRule = useCreateAllowanceRule();
  const updateRule = useUpdateAllowanceRule();
  const deleteRule = useDeleteAllowanceRule();
  const { requestConfirm, confirmDialog } = useConfirm();
  // Reading the rules takes `payroll.viewConfig`; adding, editing and deleting
  // take `payroll.manageConfig`.
  const canManage = usePermissions().can.managePayrollConfig;

  const [dialogOpen, setDialogOpen] = useState(false);
  const [editingId, setEditingId] = useState<string | null>(null);

  const {
    register,
    control,
    submit,
    reset,
    watch,
    rootError,
    formState: { errors, isSubmitting, isDirty },
  } = useZodForm<AllowanceValues>({
    schema: allowanceSchema,
    defaultValues: EMPTY_FORM,
  });

  // The dialog is the form. Saving or closing it resets the form, so what is
  // left unsaved is exactly what a reload would lose.
  useUnsavedChangesWarning(dialogOpen && isDirty);
  const { announceSaved, announceError } = useSaveStatus();

  const type = watch("type");

  function openNew() {
    setEditingId(null);
    reset(EMPTY_FORM);
    setDialogOpen(true);
  }

  function openEdit(rule: AllowanceRule) {
    setEditingId(rule.public_id);
    reset({
      name: rule.name,
      type: rule.type,
      value:
        rule.type === "fixed"
          ? String(centsToETB(rule.formula.amount_cents ?? 0))
          : String(rule.formula.percent ?? 0),
      is_taxable: rule.is_taxable,
      is_active: rule.is_active,
      sort_order: String(rule.sort_order),
    });
    setDialogOpen(true);
  }

  async function onSubmit(values: AllowanceValues) {
    const numeric = Number(values.value);

    const payload = {
      name: values.name,
      type: values.type,
      formula:
        values.type === "fixed"
          ? { amount_cents: etbToCents(numeric) }
          : { percent: numeric },
      is_taxable: values.is_taxable,
      is_active: values.is_active,
      sort_order: Number(values.sort_order),
    };

    await (editingId
      ? updateRule.mutateAsync({ publicId: editingId, ...payload })
      : createRule.mutateAsync(payload));

    toast.success(
      editingId
        ? t("payroll_config.allowance_updated", "Allowance updated")
        : t("payroll_config.allowance_created", "Allowance created"),
    );
    announceSaved(
      editingId
        ? t("payroll_config.allowance_updated", "Allowance updated")
        : t("payroll_config.allowance_created", "Allowance created"),
    );
    setDialogOpen(false);
    setEditingId(null);
  }

  async function handleDelete(rule: AllowanceRule) {
    if (
      !(await requestConfirm({
        title: t(
          "payroll_config.delete_allowance_confirm",
          "Remove the allowance :name?",
          { name: rule.name },
        ),
        confirmLabel: t("common.delete", "Delete"),
        variant: "destructive",
      }))
    )
      return;
    deleteRule.mutate(rule.public_id, {
      onSuccess: () => {
        toast.success(
          t("payroll_config.allowance_deleted", "Allowance removed"),
        );
        announceSaved(
          t("payroll_config.allowance_deleted", "Allowance removed"),
        );
      },
      onError: (err) => {
        const message = apiErrorMessage(
          err,
          t(
            "payroll_config.allowance_delete_failed",
            "Could not remove allowance",
          ),
        );
        toast.error(message);
        announceError(err, message);
      },
    });
  }

  return (
    <Card>
      <CardHeader className="flex flex-row items-start justify-between gap-4">
        <div>
          <CardTitle className="text-base">
            {t("payroll_config.allowances", "Allowances")}
          </CardTitle>
          <p className="mt-1 text-sm text-muted-foreground">
            {t(
              "payroll_config.allowances_desc",
              "Earnings added to gross salary on every payroll run.",
            )}
          </p>
        </div>
        {canManage && (
          <Button onClick={openNew} size="sm">
            <Plus className="mr-2 h-4 w-4" />
            {t("payroll_config.add_allowance", "Add allowance")}
          </Button>
        )}
      </CardHeader>

      <CardContent className="p-0">
        <QueryBoundary
          query={rules}
          empty={
            <EmptyState
              icon={Coins}
              title={t("payroll_config.no_allowances", "No allowances yet")}
              description={t(
                "payroll_config.no_allowances_desc",
                "Add a transport, housing, or position allowance to include it in payroll.",
              )}
            />
          }
        >
          {(data) => (
            <SimpleTable
              mobileCards
              caption={t("payroll_config.allowances", "Allowances")}
              headers={[
                t("common.name", "Name"),
                t("payroll_config.amount", "Amount"),
                t("payroll_config.taxable", "Taxable"),
                t("common.status", "Status"),
              ]}
              rows={data.map((rule) => ({
                key: rule.public_id,
                cells: [
                  <span key="n" className="font-medium">
                    {rule.name}
                  </span>,
                  <span key="a" className="font-mono text-muted-foreground">
                    {rule.type === "fixed"
                      ? formatETB(rule.formula.amount_cents ?? 0)
                      : t(
                          "payroll_config.percent_of_basic_value",
                          ":percent% of basic salary",
                          { percent: rule.formula.percent ?? 0 },
                        )}
                  </span>,
                  <span key="t" className="text-muted-foreground">
                    {rule.is_taxable
                      ? t("common.yes", "Yes")
                      : t("common.no", "No")}
                  </span>,
                  <Badge
                    key="s"
                    variant="outline"
                    className={statusBadgeClass(
                      rule.is_active ? "active" : "offline",
                    )}
                  >
                    {rule.is_active
                      ? t("common.active", "Active")
                      : t("common.inactive", "Inactive")}
                  </Badge>,
                ],
                actions: canManage ? (
                  <div className="flex justify-end gap-1">
                    <Button
                      variant="ghost"
                      size="sm"
                      onClick={() => openEdit(rule)}
                      aria-label={t(
                        "payroll_config.edit_allowance_named",
                        "Edit :name",
                        {
                          name: rule.name,
                        },
                      )}
                    >
                      <Pencil className="h-4 w-4" />
                    </Button>
                    <Button
                      variant="ghost"
                      size="sm"
                      className="text-destructive-on-soft hover:bg-destructive-soft"
                      onClick={() => handleDelete(rule)}
                      disabled={deleteRule.isPending}
                      aria-label={t(
                        "payroll_config.delete_allowance_named",
                        "Delete :name",
                        { name: rule.name },
                      )}
                    >
                      <Trash2 className="h-4 w-4" />
                    </Button>
                  </div>
                ) : undefined,
              }))}
            />
          )}
        </QueryBoundary>
      </CardContent>
      {confirmDialog}

      <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>
              {editingId
                ? t("payroll_config.edit_allowance", "Edit allowance")
                : t("payroll_config.add_allowance", "Add allowance")}
            </DialogTitle>
            <DialogDescription>
              {t(
                "payroll_config.allowances_desc",
                "Earnings added to gross salary on every payroll run.",
              )}
            </DialogDescription>
          </DialogHeader>

          <form
            onSubmit={submit(
              onSubmit,
              t(
                "payroll_config.allowance_save_failed",
                "Could not save allowance",
              ),
            )}
            className="space-y-4"
            noValidate
          >
            <FormErrorSummary message={rootError} />

            <FormField
              id="allowance_name"
              label={t("common.name", "Name")}
              required
              error={fieldMessage(t, errors.name?.message)}
            >
              <Input
                {...register("name")}
                placeholder={t(
                  "payroll_config.allowance_name_placeholder",
                  "Transport allowance",
                )}
                className="mt-1"
              />
            </FormField>

            <FormField
              id="allowance_type"
              label={t("payroll_config.calculation", "Calculation")}
              required
            >
              {(control_) => (
                <Controller
                  name="type"
                  control={control}
                  render={({ field }) => (
                    <Select value={field.value} onValueChange={field.onChange}>
                      <SelectTrigger {...control_} className="mt-1">
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="fixed">
                          {t("payroll_config.fixed_amount", "Fixed amount")}
                        </SelectItem>
                        <SelectItem value="percentage">
                          {t(
                            "payroll_config.percent_of_basic",
                            "Percentage of basic salary",
                          )}
                        </SelectItem>
                      </SelectContent>
                    </Select>
                  )}
                />
              )}
            </FormField>

            <FormField
              id="allowance_value"
              label={
                type === "fixed"
                  ? t("payroll_config.amount_etb", "Amount (ETB)")
                  : t("payroll_config.percent", "Percent")
              }
              required
              error={fieldMessage(t, errors.value?.message)}
            >
              <Input
                {...register("value")}
                type="number"
                min="0"
                max={type === "percentage" ? "100" : undefined}
                step="0.01"
                className="mt-1"
              />
            </FormField>

            <Controller
              name="is_taxable"
              control={control}
              render={({ field }) => (
                <SettingRow
                  id="allowance_taxable"
                  className="rounded-md border p-3"
                  title={t("payroll_config.taxable", "Taxable")}
                  description={t(
                    "payroll_config.taxable_hint",
                    "Counts this allowance as taxable income.",
                  )}
                  details={t(
                    "payroll_config.taxable_details",
                    "When off, this allowance is paid without income tax deducted.",
                  )}
                >
                  <Switch
                    checked={field.value}
                    onCheckedChange={field.onChange}
                  />
                </SettingRow>
              )}
            />

            <Controller
              name="is_active"
              control={control}
              render={({ field }) => (
                <SettingRow
                  id="allowance_active"
                  className="rounded-md border p-3"
                  title={t("common.active", "Active")}
                  description={t(
                    "payroll_config.active_hint",
                    "Pays this allowance to every employee in each run.",
                  )}
                  details={t(
                    "payroll_config.active_details",
                    "Inactive allowances are kept but not paid.",
                  )}
                >
                  <Switch
                    checked={field.value}
                    onCheckedChange={field.onChange}
                  />
                </SettingRow>
              )}
            />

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
                {t("common.save", "Save")}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </Card>
  );
}
