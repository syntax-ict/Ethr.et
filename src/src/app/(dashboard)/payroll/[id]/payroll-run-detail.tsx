"use client";

import { Alert } from "@/components/ui/alert";
import { useState } from "react";
import Link from "next/link";
import { useEntityTitle } from "@/components/layouts/page-actions-slot";
import {
  Calculator,
  Download,
  CheckCircle,
  Loader2,
  FileSpreadsheet,
  FileText,
  Landmark,
  BookOpen,
  Ban,
  RotateCcw,
  Wallet,
  Banknote,
  Users,
  BadgeCheck,
} from "lucide-react";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { Textarea } from "@/components/ui/textarea";
import { Label } from "@/components/ui/label";
import { Input } from "@/components/ui/input";
import { DualCalendarDateInput } from "@/components/shared/dual-calendar-date-input";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogDescription,
  DialogFooter,
} from "@/components/ui/dialog";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { StatusBadge } from "@/components/shared/status-badge";
import { PrintAction } from "@/components/shared/print-action";
import { Stepper, type Step } from "@/components/shared/stepper";
import { ConfirmDialog } from "@/components/shared/confirm-dialog";
import { CurrencyDisplay } from "@/components/shared/currency-display";
import { StatCard, type StatTone } from "@/components/dashboard/stat-card";
import { formatETBCompact } from "@/lib/utils/currency";
import { SimpleTable } from "@/components/shared/simple-table";
import {
  bankTransferCsv,
  fetchBankTransferExport,
  downloadStatutorySchedule,
  fetchPayrollRegister,
  rateLabel,
  fetchStatutoryCheck,
  type StatutorySchedule,
  usePayrollRun,
  useApprovePayroll,
  usePayrollRegister,
  useVoidPayroll,
  useMarkPayrollPaid,
  useReprocessPayroll,
  type PayrollEntry,
  problemOf,
} from "@/features/payroll/api";
import { CalculationLogDialog } from "@/features/payroll/components/calculation-log-dialog";
import { OvertimeLimitsBanner } from "@/features/payroll/components/overtime-limits-banner";
import { AbsencesBanner } from "@/features/payroll/components/absences-banner";
import { ReconciliationBanner } from "@/features/payroll/components/reconciliation-banner";
import { DeductionCeilingBanner } from "@/features/payroll/components/deduction-ceiling-banner";
import { IntegrityBanner } from "@/features/payroll/components/integrity-banner";
import {
  MissingTinBanner,
  DeductionsNotTakenBanner,
  NoAttendanceBanner,
  PagumeGapBanner,
  PayChangesBanner,
  SharedBankAccountsBanner,
} from "@/features/payroll/components/pre-approval-checks";
import { PayDifferencesApprovalDialog } from "@/features/payroll/components/pay-differences-approval-dialog";
import { PensionExemptionsBanner } from "@/features/payroll/components/pension-exemptions-banner";
import {
  fetchPayrollJournal,
  journalCsv,
  journalFilename,
} from "@/features/accounting/api";
import { csvAmount, csvFromRows, saveCsv } from "@/lib/utils/csv-export";
import { usePermissions } from "@/lib/hooks/usePermissions";
import { useTenantTimezone } from "@/lib/hooks/useTenantTimezone";
import { todayIn } from "@/lib/utils/date";
import { useRouteId } from "@/lib/hooks/useRouteId";
import { useT } from "@/lib/i18n/useT";
import { toast } from "sonner";
import { usePlanFeatures } from "@/features/auth/api";
import { apiErrorDetail } from "@/lib/api/error-message";
import { useCalendar } from "@/lib/calendar/calendar-context";
import { dateFromIso } from "@/lib/calendar/date-from-iso";
import { localizedPeriodLabel } from "@/lib/calendar/period-label";
import { ErrorState } from "@/components/shared/error-state";

/**
 * Where a run stands: calculated, then reviewed, then approved, then paid. A
 * completed run and an approved one used to look alike, so a run nobody had
 * approved read as finished (FRONTEND_REDESIGN_PLAN.md, Phase 3).
 */
function runSteps(
  run: {
    status: string;
    processed_at?: string | null;
    approved_at?: string | null;
    paid_on?: string | null;
  },
  {
    canApprove,
    t,
    formatWhen,
    formatDay,
  }: {
    canApprove: boolean;
    formatDay: (iso: string) => string;
    t: (
      key: string,
      fallback?: string,
      replacements?: Record<string, string | number>,
    ) => string;
    formatWhen: (iso: string) => string;
  },
): Step[] {
  const { status } = run;
  const paid = status === "paid";
  const approved = status === "approved" || paid;
  const calculated = status === "completed" || approved;
  return [
    {
      key: "calculate",
      label: t("payroll_detail_page.step_calculate", "Calculate"),
      state:
        status === "failed" ? "error" : calculated ? "complete" : "current",
      description:
        status === "failed"
          ? t(
              "payroll_detail_page.step_calculate_failed",
              "The calculation failed",
            )
          : calculated && run.processed_at
            ? formatWhen(run.processed_at)
            : undefined,
    },
    {
      key: "review",
      label: t("payroll_detail_page.step_review", "Review"),
      state: approved
        ? "complete"
        : status === "completed"
          ? "current"
          : "upcoming",
      description:
        status === "completed"
          ? canApprove
            ? t(
                "payroll_detail_page.step_review_approver",
                "Check the totals and the register, then approve.",
              )
            : t(
                "payroll_detail_page.step_review_waiting",
                "Waiting for someone who can approve payroll.",
              )
          : undefined,
    },
    {
      key: "approve",
      label: t("payroll_detail_page.step_approve", "Approve"),
      state: approved ? "complete" : "upcoming",
      description:
        approved && run.approved_at ? formatWhen(run.approved_at) : undefined,
    },
    {
      key: "paid",
      label: t("payroll_detail_page.step_paid", "Paid"),
      state: paid ? "complete" : status === "approved" ? "current" : "upcoming",
      description:
        paid && run.paid_on
          ? formatDay(run.paid_on)
          : status === "approved"
            ? t(
                "payroll_detail_page.step_paid_waiting",
                "Confirm the payment once the bank has sent it.",
              )
            : undefined,
    },
  ];
}

/** A 404 means the record is gone; anything else means the request failed. */
function isNotFound(error: unknown): boolean {
  return (
    (error as { response?: { status?: number } } | null)?.response?.status ===
    404
  );
}

export function PayrollRunDetail({ routeId }: { routeId: string }) {
  const { t, locale } = useT();
  const { calendar, formatDate } = useCalendar();
  const id = useRouteId(routeId) ?? "";
  const { data: run, isLoading, isError, error, refetch } = usePayrollRun(id);
  const periodTitle = run
    ? localizedPeriodLabel(
        run.period_label,
        run.period_start,
        run.period_end,
        calendar,
        locale,
      )
    : undefined;
  // Ends the title bar's breadcrumb with this run; it had a separate "Back"
  // button instead.
  useEntityTitle(periodTitle);
  // Each action is its own permission server-side (`PayrollRunPolicy`). The
  // page asked for the tenant-admin role instead, so a custom role granted
  // `payroll.approve` never saw the button.
  const { hasPermission } = usePermissions();
  // And the plan's `payroll` feature, which the API also requires (N66).
  const hasPayroll = usePlanFeatures().has("payroll");
  const canApprove = hasPayroll && hasPermission("payroll.approve");
  const canVoid = hasPayroll && hasPermission("payroll.void");
  const canReprocess = hasPayroll && hasPermission("payroll.reprocess");
  const canMarkPaid = hasPayroll && hasPermission("payroll.markPaid");
  const approvePayroll = useApprovePayroll();
  // The pension exemptions, shown before approval and acknowledged by count.
  const { data: register, isLoading: registerLoading } = usePayrollRegister(
    id,
    !!id,
  );
  const exemptionCount = register?.pension_exemptions?.count ?? 0;
  const voidPayroll = useVoidPayroll();
  const reprocessPayroll = useReprocessPayroll();
  const markPaid = useMarkPayrollPaid();
  const timeZone = useTenantTimezone();
  // Recording payment is its own step after approval: the date the money
  // left and the bank's batch reference, which the run then keeps.
  const [paidDialogOpen, setPaidDialogOpen] = useState(false);
  const [paidOn, setPaidOn] = useState("");
  const [paymentReference, setPaymentReference] = useState("");
  const [paymentNote, setPaymentNote] = useState("");
  const [voidDialogOpen, setVoidDialogOpen] = useState(false);
  const [calcEntry, setCalcEntry] = useState<{
    id: string;
    name: string;
  } | null>(null);
  const [voidReason, setVoidReason] = useState("");
  // Approving releases every payslip in the run to its employee and cannot be
  // taken back from this screen; reprocessing creates a whole new run. Both
  // went through on one click (approve) or a native confirm() (reprocess),
  // found in the 2026-10-08 browser pass. Void already used a dialog.
  const [approveDialogOpen, setApproveDialogOpen] = useState(false);
  const [reprocessDialogOpen, setReprocessDialogOpen] = useState(false);

  // What the server asked of an approval or a void beyond the pension count:
  // acknowledge the open pay differences, wait for pending ones, or (void)
  // acknowledge the settled ones. Each is its own 422 problem type.
  const [payDifferenceAsk, setPayDifferenceAsk] = useState<{
    mode: "unacknowledged" | "pending";
    count: number;
    failed: number;
  } | null>(null);
  const [settledAsk, setSettledAsk] = useState<number | null>(null);

  function approve(acknowledgedPayDifferences?: number) {
    approvePayroll.mutate(
      {
        publicId: id,
        acknowledgedPensionExemptions: exemptionCount,
        acknowledgedPayDifferences,
      },
      {
        onSuccess: () => {
          setPayDifferenceAsk(null);
          toast.success(t("payroll_detail_page.approved_success"));
        },
        onError: (err: unknown) => {
          const problem = problemOf(err);
          if (
            problem?.type ===
            "https://ethr.et/errors/pay-differences-unacknowledged"
          ) {
            setPayDifferenceAsk({
              mode: "unacknowledged",
              count: Number(problem.pay_differences) || 0,
              failed: Number(problem.pay_differences_failed) || 0,
            });
            return;
          }
          if (
            problem?.type === "https://ethr.et/errors/pay-differences-pending"
          ) {
            setPayDifferenceAsk({ mode: "pending", count: 0, failed: 0 });
            return;
          }
          setPayDifferenceAsk(null);
          toast.error(
            apiErrorDetail(err) || t("payroll_detail_page.approve_failed"),
          );
        },
      },
    );
  }

  function handleVoid(e?: React.FormEvent, acknowledgedSettled?: number) {
    e?.preventDefault();
    voidPayroll.mutate(
      {
        publicId: id,
        reason: voidReason,
        acknowledgedSettledPayDifferences: acknowledgedSettled,
      },
      {
        onSuccess: () => {
          toast.success(t("payroll_detail_page.voided_success"));
          setVoidDialogOpen(false);
          setSettledAsk(null);
          setVoidReason("");
        },
        onError: (err: unknown) => {
          const problem = problemOf(err);
          if (
            problem?.type ===
            "https://ethr.et/errors/settled-pay-differences-unacknowledged"
          ) {
            setVoidDialogOpen(false);
            setSettledAsk(Number(problem.settled_pay_differences) || 0);
            return;
          }
          setSettledAsk(null);
          toast.error(
            apiErrorDetail(err) || t("payroll_detail_page.void_failed"),
          );
        },
      },
    );
  }

  function openPaidDialog() {
    setPaidOn(todayIn(timeZone));
    setPaidDialogOpen(true);
  }

  function handleMarkPaid(e: React.FormEvent) {
    e.preventDefault();
    markPaid.mutate(
      {
        publicId: id,
        paidOn,
        reference: paymentReference.trim(),
        note: paymentNote.trim(),
      },
      {
        onSuccess: () => {
          toast.success(
            t("payroll_detail_page.paid_success", "Payment recorded"),
          );
          setPaidDialogOpen(false);
          setPaymentReference("");
          setPaymentNote("");
        },
        onError: (err: unknown) => {
          toast.error(
            apiErrorDetail(err) ||
              t(
                "payroll_detail_page.paid_failed",
                "Could not record the payment",
              ),
          );
        },
      },
    );
  }

  function handleReprocess() {
    reprocessPayroll.mutate(
      { publicId: id, idempotency_key: crypto.randomUUID() },
      {
        onSuccess: () =>
          toast.success(t("payroll_detail_page.reprocessed_success")),
        onError: (err: unknown) => {
          toast.error(
            apiErrorDetail(err) || t("payroll_detail_page.reprocess_failed"),
          );
        },
      },
    );
  }

  // Every export goes through the shared CSV helpers: amounts as plain
  // "12345.67" (a grouped "12,345.67" split into two columns when joined
  // unquoted — the bank transfer file included), cells quoted and
  // formula-safe.
  //
  // The register comes from the server's RunRegisterService, whose totals
  // tie to the run and to the accounting journal. It was assembled here from
  // the run's entries, without overtime, allowances, taxable income, the
  // deduction breakdown or a totals row — not a file an accountant could
  // reconcile (payroll proof pack, 2026-10-14).
  // The monthly filings (StatutorySchedules on the server). The check runs
  // first so a missing employer TIN or employee TIN is said before the file
  // is handed over, not discovered at the tax office.
  async function exportStatutory(
    schedule: StatutorySchedule,
    format: "csv" | "pdf",
  ) {
    if (!run) return;
    try {
      const check = await fetchStatutoryCheck(run.public_id, schedule);
      if (!check.header.employer_tin) {
        toast.warning(t("statutory.no_employer_tin"));
      }
      if (check.missing_tin.length > 0) {
        toast.warning(
          t("statutory.missing_tin", undefined, {
            count: check.missing_tin.length,
            names: check.missing_tin.slice(0, 3).join(", "),
          }),
        );
      }
      await downloadStatutorySchedule(
        run.public_id,
        schedule,
        format,
        `${schedule}-schedule-${run.period_label?.replace(/\s/g, "-")}.${format}`,
      );
    } catch (err) {
      toast.error(apiErrorDetail(err) ?? t("statutory.failed"));
    }
  }

  async function exportPayrollRegister() {
    if (!run) return;
    try {
      const register = await fetchPayrollRegister(run.public_id);
      const columns = [
        "basic_cents",
        "overtime_cents",
        "allowances_cents",
        "gross_cents",
        "taxable_cents",
        "income_tax_cents",
        "employee_pension_cents",
        "employer_pension_cents",
        "loan_cents",
        "cost_sharing_cents",
        "net_cents",
      ] as const;
      const headers = [
        t("payroll_register.employee_code", "Employee Code"),
        t("payroll_register.employee", "Employee"),
        t("payroll_register.basic", "Basic"),
        t("payroll_register.overtime", "Overtime"),
        t("payroll_register.allowances", "Allowances"),
        t("payroll_register.gross", "Gross"),
        t("payroll_register.taxable", "Taxable"),
        t("payroll_register.income_tax", "Income Tax"),
        // The rates this run applied, never a constant (2026-10-14).
        t("payroll_register.employee_pension", "Employee Pension :rate", {
          rate: rateLabel(register.pension_rates?.employee),
        }).trim(),
        t("payroll_register.employer_pension", "Employer Pension :rate", {
          rate: rateLabel(register.pension_rates?.employer),
        }).trim(),
        t("payroll_register.loan", "Loan"),
        t("payroll_register.cost_sharing", "Cost Sharing"),
        t("payroll_register.net_pay", "Net Pay"),
      ];
      const rows = register.rows.map((r) => [
        r.employee_code,
        r.employee_name,
        ...columns.map((c) => csvAmount(r[c])),
      ]);
      rows.push([
        t("payroll_register.total", "TOTAL"),
        String(register.rows.length),
        ...columns.map((c) => csvAmount(register.totals[c])),
      ]);
      saveCsv(
        `payroll-register-${run.period_label?.replace(/\s/g, "-")}.csv`,
        csvFromRows(headers, rows),
      );
      toast.success(t("payroll_detail_page.register_downloaded"));
    } catch {
      toast.error(
        t(
          "payroll_detail_page.register_failed",
          "Couldn't download the payroll register",
        ),
      );
    }
  }

  // Both files are built here from the API's JSON rather than downloaded from
  // the server's CSV endpoints: `/export/bank-csv` has no branch column and
  // does not neutralise formulas, and `/accounting/export/{run}` groups
  // amounts with commas. The builders say why in full.
  async function exportBankFile() {
    try {
      const file = await fetchBankTransferExport(id);
      saveCsv(
        `bank-transfer-${file.period.replace(/\s/g, "-")}.csv`,
        bankTransferCsv(file),
        // Uploaded to the bank, whose importer may refuse a byte-order mark.
        { byteOrderMark: false },
      );
      // The file keeps every row so its total ties to the run, but a row
      // with no account number pays nobody: finance has to hear who before
      // uploading it (A-Z review F-02).
      const missing = file.rows.filter((r) => !r.account_number?.trim());
      if (missing.length === 0) {
        toast.success(t("payroll_detail_page.bank_file_downloaded"));
        return;
      }
      const names = missing
        .slice(0, 5)
        .map((r) => `${r.employee_name} (${r.employee_code})`)
        .join(", ");
      const more =
        missing.length > 5
          ? ` ${t("payroll_detail_page.bank_file_and_more", "and :count more", { count: missing.length - 5 })}`
          : "";
      toast.warning(
        t(
          missing.length === 1
            ? "payroll_detail_page.bank_file_missing_account_one"
            : "payroll_detail_page.bank_file_missing_accounts",
          undefined,
          { count: missing.length, names: names + more },
        ),
        { duration: 20000 },
      );
    } catch {
      toast.error(t("payroll_detail_page.bank_file_failed"));
    }
  }

  async function exportJournal() {
    try {
      const journal = await fetchPayrollJournal(id);
      if (!journal.entries.length) {
        toast.error(t("payroll_detail_page.no_journal_entries"));
        return;
      }
      // The same file the Accounting settings page exports.
      saveCsv(journalFilename(journal), journalCsv(journal), {
        byteOrderMark: false,
      });
      toast.success(t("payroll_detail_page.journal_downloaded"));
    } catch {
      toast.error(t("payroll_detail_page.journal_failed"));
    }
  }

  if (!id || isLoading) {
    return (
      <div className="space-y-6">
        <Skeleton className="h-8 w-48" />
        <div className="grid gap-4 sm:grid-cols-4">
          {Array.from({ length: 4 }).map((_, i) => (
            <Skeleton key={i} className="h-24" />
          ))}
        </div>
        <Skeleton className="h-64 w-full" />
      </div>
    );
  }

  if (isError && !isNotFound(error)) {
    return <ErrorState onRetry={() => refetch()} />;
  }

  if (!run) {
    return (
      <div className="py-16 text-center">
        <p className="text-muted-foreground">
          {t("payroll_detail_page.run_not_found")}
        </p>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <div className="flex items-center gap-3">
            <h1 className="text-title text-foreground">{periodTitle}</h1>
            <StatusBadge status={run.status} domain="payroll_run" />
          </div>
          <p className="mt-1 text-sm text-muted-foreground">
            {run.period_start
              ? formatDate(dateFromIso(run.period_start), locale)
              : ""}{" "}
            {t("payroll_detail_page.to")}{" "}
            {run.period_end
              ? formatDate(dateFromIso(run.period_end), locale)
              : ""}{" "}
            &middot; {run.employee_count}{" "}
            {t("payroll_detail_page.employees_lc")}
          </p>
          {(run.skipped_no_salary ?? 0) > 0 && (
            <p className="mt-1 text-sm text-status-warning">
              {t(
                "payroll_detail_page.skipped_no_salary",
                ":count employees were skipped because no salary is set for them",
                { count: run.skipped_no_salary },
              )}
            </p>
          )}
        </div>
        <div className="flex items-center gap-2">
          {run.status === "completed" && canApprove && (
            <Button
              size="sm"
              onClick={() => setApproveDialogOpen(true)}
              disabled={approvePayroll.isPending || registerLoading}
            >
              {approvePayroll.isPending ? (
                <Loader2 className="mr-2 h-4 w-4 animate-spin" />
              ) : (
                <CheckCircle className="mr-2 h-4 w-4" />
              )}
              {t("payroll_detail_page.approve_payroll")}
            </Button>
          )}
          {run.status === "approved" && canMarkPaid && (
            <Button size="sm" onClick={openPaidDialog}>
              <BadgeCheck className="mr-2 h-4 w-4" />
              {t("payroll_detail_page.confirm_payment", "Confirm payment")}
            </Button>
          )}
          {/* A paid run is not voided: the money is in employees' accounts,
              so a mistake is corrected in the next run. */}
          {(run.status === "completed" || run.status === "approved") &&
            canVoid && (
              <Button
                size="sm"
                variant="outline"
                onClick={() => setVoidDialogOpen(true)}
              >
                <Ban className="mr-2 h-4 w-4 text-destructive" />
                {t("payroll_detail_page.void_payroll")}
              </Button>
            )}
          {run.status === "voided" && canReprocess && (
            <Button
              size="sm"
              variant="outline"
              onClick={() => setReprocessDialogOpen(true)}
              disabled={reprocessPayroll.isPending}
            >
              {reprocessPayroll.isPending ? (
                <Loader2 className="mr-2 h-4 w-4 animate-spin" />
              ) : (
                <RotateCcw className="mr-2 h-4 w-4" />
              )}
              {t("payroll_detail_page.reprocess_payroll")}
            </Button>
          )}
          <PrintAction size="sm" />
          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <Button variant="outline" size="sm">
                <Download className="mr-2 h-4 w-4" />
                {t("common.export")}
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
              <DropdownMenuItem onClick={exportPayrollRegister}>
                <FileSpreadsheet className="mr-2 h-4 w-4" />
                {t("payroll_detail_page.export_register")}
              </DropdownMenuItem>
              {/* A bank file is an instruction to pay, so the server builds
                  one only for an approved run, and again for a paid one. */}
              {(run.status === "approved" || run.status === "paid") && (
                <DropdownMenuItem onClick={exportBankFile}>
                  <Landmark className="mr-2 h-4 w-4" />
                  {t("payroll_detail_page.export_bank")}
                </DropdownMenuItem>
              )}
              <DropdownMenuItem onClick={exportJournal}>
                <BookOpen className="mr-2 h-4 w-4" />
                {t("payroll_detail_page.export_journal")}
              </DropdownMenuItem>
              <DropdownMenuSeparator />
              <DropdownMenuLabel className="text-xs text-muted-foreground">
                {t("statutory.menu_label")}
              </DropdownMenuLabel>
              {(["income-tax", "pension"] as const).map((schedule) =>
                (["csv", "pdf"] as const).map((format) => (
                  <DropdownMenuItem
                    key={`${schedule}-${format}`}
                    onClick={() => exportStatutory(schedule, format)}
                  >
                    <FileText className="mr-2 h-4 w-4" />
                    {t(`statutory.${schedule}_${format}`)}
                  </DropdownMenuItem>
                )),
              )}
            </DropdownMenuContent>
          </DropdownMenu>
        </div>
      </div>

      {/* A voided run says so in the notice below instead. */}
      {run.status !== "voided" && (
        <Stepper
          label={t("payroll_detail_page.steps_label", "Payroll run progress")}
          steps={runSteps(run, {
            canApprove,
            t,
            formatWhen: (iso) => formatDate(new Date(iso), locale),
            formatDay: (iso) => formatDate(dateFromIso(iso), locale),
          })}
          className="rounded-xl border border-border bg-card p-4"
        />
      )}

      {run.status === "paid" && (run.payment_reference || run.payment_note) && (
        <div className="rounded-lg border bg-muted/30 p-3 text-sm">
          {run.payment_reference && (
            <p>
              <span className="text-muted-foreground">
                {t("payroll_detail_page.payment_reference", "Bank reference")}
                {": "}
              </span>
              <span className="font-medium">{run.payment_reference}</span>
            </p>
          )}
          {run.payment_note && (
            <p className="mt-1 text-muted-foreground">{run.payment_note}</p>
          )}
        </div>
      )}

      {run.status === "voided" && (
        <Alert variant="destructive" role="status">
          <p className="font-semibold text-destructive">
            {t("payroll_detail_page.voided_notice")}
          </p>
          {run.void_reason && (
            <p className="mt-1 text-muted-foreground">{run.void_reason}</p>
          )}
        </Alert>
      )}

      {register?.pension_exemptions && run.status !== "voided" && (
        <PensionExemptionsBanner exemptions={register.pension_exemptions} />
      )}

      {register?.reconciliation && run.status === "completed" && (
        <ReconciliationBanner reconciliation={register.reconciliation} />
      )}

      {register?.overtime_limits && run.status !== "voided" && (
        <OvertimeLimitsBanner limits={register.overtime_limits} />
      )}

      {register?.absences && run.status !== "voided" && (
        <AbsencesBanner absences={register.absences} />
      )}
      {register?.deduction_ceiling && run.status !== "voided" && (
        <DeductionCeilingBanner ceiling={register.deduction_ceiling} />
      )}
      {register?.integrity && run.status !== "voided" && (
        <IntegrityBanner integrity={register.integrity} />
      )}
      {register?.pay_changes && run.status !== "voided" && (
        <PayChangesBanner changes={register.pay_changes} />
      )}
      {register?.shared_bank_accounts && run.status !== "voided" && (
        <SharedBankAccountsBanner shared={register.shared_bank_accounts} />
      )}
      {register?.missing_tin && run.status !== "voided" && (
        <MissingTinBanner missing={register.missing_tin} />
      )}
      {register?.no_attendance && run.status !== "voided" && (
        <NoAttendanceBanner none={register.no_attendance} />
      )}
      {register?.deductions_not_taken && run.status !== "voided" && (
        <DeductionsNotTakenBanner notTaken={register.deductions_not_taken} />
      )}
      {register?.pagume_gap && run.status === "completed" && (
        <PagumeGapBanner gap={register.pagume_gap} />
      )}

      {run.reprocessed_from_public_id && (
        <div className="rounded-lg border bg-muted/30 p-3 text-sm text-muted-foreground">
          {t("payroll_detail_page.reprocessed_from_notice")}{" "}
          <Link
            href={`/payroll/${run.reprocessed_from_public_id}`}
            className="font-medium text-primary hover:underline"
          >
            {run.reprocessed_from_public_id}
          </Link>
        </div>
      )}

      <div className="print-grid grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <SummaryCard
          icon={Wallet}
          tone="primary"
          label={t("payroll_detail_page.gross_total")}
          cents={run.gross_total_cents}
        />
        <SummaryCard
          icon={Banknote}
          tone="success"
          label={t("payroll_detail_page.net_total")}
          cents={run.net_total_cents}
        />
        <SummaryCard
          icon={Landmark}
          tone="warning"
          label={t("payroll_detail_page.total_tax")}
          cents={run.tax_total_cents}
        />
        <StatCard
          icon={Users}
          tone="neutral"
          label={t("payroll_detail_page.employees")}
          value={run.employee_count}
        />
      </div>

      {run.entries && run.entries.length > 0 && (
        <Card>
          <CardHeader>
            <CardTitle className="text-base">
              {t("payroll_detail_page.payroll_entries")}
            </CardTitle>
          </CardHeader>
          <CardContent className="p-0">
            <SimpleTable
              caption={t("payroll_detail_page.payroll_entries")}
              headers={[
                t("attendance.employee"),
                t("payroll_detail_page.basic"),
                t("payroll_page.payslips_page.gross"),
                t("payroll_detail_page.tax"),
                t("payroll_detail_page.pension"),
                t("payroll_detail_page.net"),
              ]}
              align={["left", "right", "right", "right", "right", "right"]}
              // Amounts no longer wrap, so the row is wider: Basic and Pension
              // join from xl, keeping Net — the column a run is checked by —
              // on screen at 1024px.
              colClassName={[
                "",
                "hidden xl:table-cell",
                "hidden md:table-cell",
                "hidden sm:table-cell",
                "hidden xl:table-cell",
                "",
              ]}
              rows={run.entries.map((entry: PayrollEntry) => ({
                key: entry.public_id,
                actions: (
                  <Button
                    variant="ghost"
                    size="sm"
                    onClick={() =>
                      setCalcEntry({
                        id: entry.public_id,
                        name: entry.employee?.name ?? "",
                      })
                    }
                  >
                    <Calculator className="h-4 w-4" aria-hidden="true" />
                    <span className="sr-only">
                      {t(
                        "payroll_detail_page.calc_open",
                        "How this pay was calculated",
                      )}
                      {entry.employee?.name ? `: ${entry.employee.name}` : ""}
                    </span>
                  </Button>
                ),
                cells: [
                  <span key="e" className="font-medium">
                    {entry.employee?.name ?? "—"}
                  </span>,
                  <CurrencyDisplay
                    key="b"
                    cents={entry.basic_salary_cents}
                    className="text-muted-foreground"
                  />,
                  <CurrencyDisplay
                    key="g"
                    cents={entry.gross_cents}
                    className="text-muted-foreground"
                  />,
                  <CurrencyDisplay
                    key="t"
                    cents={entry.income_tax_cents}
                    className="text-muted-foreground"
                  />,
                  <CurrencyDisplay
                    key="p"
                    cents={entry.employee_pension_cents}
                    className="text-muted-foreground"
                  />,
                  <CurrencyDisplay
                    key="n"
                    cents={entry.net_cents}
                    className="font-semibold text-foreground"
                  />,
                ],
              }))}
            />
          </CardContent>
        </Card>
      )}

      {run && (
        <CalculationLogDialog
          runId={run.public_id}
          entryId={calcEntry?.id ?? null}
          employeeName={calcEntry?.name ?? ""}
          onOpenChange={(open) => {
            if (!open) setCalcEntry(null);
          }}
        />
      )}

      <ConfirmDialog
        open={approveDialogOpen}
        onOpenChange={setApproveDialogOpen}
        title={t("payroll_detail_page.approve_confirm_title")}
        consequence={t("payroll_detail_page.approve_confirm_consequence")}
        description={
          exemptionCount > 0
            ? t("payroll_detail_page.approve_confirm_exemptions", undefined, {
                count: exemptionCount,
              })
            : t("payroll_detail_page.approve_confirm_description")
        }
        confirmLabel={
          exemptionCount > 0
            ? t("payroll_detail_page.approve_with_exemptions", undefined, {
                count: exemptionCount,
              })
            : t("payroll_detail_page.approve_payroll")
        }
        onConfirm={() => {
          setApproveDialogOpen(false);
          approve();
        }}
      />

      <PayDifferencesApprovalDialog
        mode={payDifferenceAsk?.mode ?? null}
        count={payDifferenceAsk?.count ?? 0}
        failedCount={payDifferenceAsk?.failed ?? 0}
        loading={approvePayroll.isPending}
        onConfirm={() => approve(payDifferenceAsk?.count)}
        onClose={() => setPayDifferenceAsk(null)}
      />

      <ConfirmDialog
        open={settledAsk !== null}
        onOpenChange={(open) => {
          if (!open) setSettledAsk(null);
        }}
        title={t("pay_differences.void_title")}
        description={t("pay_differences.void_description", undefined, {
          count: settledAsk ?? 0,
        })}
        consequence={t("pay_differences.void_consequence")}
        confirmLabel={t("pay_differences.void_confirm", undefined, {
          count: settledAsk ?? 0,
        })}
        variant="destructive"
        loading={voidPayroll.isPending}
        onConfirm={() => handleVoid(undefined, settledAsk ?? undefined)}
      />

      <ConfirmDialog
        open={reprocessDialogOpen}
        onOpenChange={setReprocessDialogOpen}
        title={t("payroll_detail_page.reprocess_confirm_title")}
        description={t("payroll_detail_page.reprocess_confirm")}
        confirmLabel={t("payroll_detail_page.reprocess_payroll")}
        onConfirm={() => {
          setReprocessDialogOpen(false);
          handleReprocess();
        }}
      />

      <Dialog open={paidDialogOpen} onOpenChange={setPaidDialogOpen}>
        <DialogContent>
          <form onSubmit={handleMarkPaid}>
            <DialogHeader>
              <DialogTitle>
                {t("payroll_detail_page.confirm_payment", "Confirm payment")}
              </DialogTitle>
              <DialogDescription>
                {t(
                  "payroll_detail_page.confirm_payment_description",
                  "Record the day the bank paid this run. A paid run cannot be voided; correct a mistake in the next payroll run.",
                )}
              </DialogDescription>
            </DialogHeader>
            <div className="space-y-4 py-4">
              <div>
                <Label htmlFor="paid-on">
                  {t("payroll_detail_page.paid_on", "Date paid")}
                </Label>
                <DualCalendarDateInput
                  id="paid-on"
                  className="mt-1"
                  required
                  max={todayIn(timeZone)}
                  value={paidOn}
                  onChange={setPaidOn}
                />
              </div>
              <div>
                <Label htmlFor="payment-reference">
                  {t("payroll_detail_page.payment_reference", "Bank reference")}
                </Label>
                <Input
                  id="payment-reference"
                  className="mt-1"
                  maxLength={120}
                  value={paymentReference}
                  onChange={(e) => setPaymentReference(e.target.value)}
                />
              </div>
              <div>
                <Label htmlFor="payment-note">
                  {t("payroll_detail_page.payment_note", "Note")}
                </Label>
                <Textarea
                  id="payment-note"
                  className="mt-1"
                  maxLength={500}
                  value={paymentNote}
                  onChange={(e) => setPaymentNote(e.target.value)}
                />
              </div>
            </div>
            <DialogFooter>
              <Button
                type="button"
                variant="outline"
                onClick={() => setPaidDialogOpen(false)}
              >
                {t("common.cancel")}
              </Button>
              <Button type="submit" disabled={markPaid.isPending || !paidOn}>
                {markPaid.isPending && (
                  <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                )}
                {t("payroll_detail_page.confirm_payment", "Confirm payment")}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <Dialog open={voidDialogOpen} onOpenChange={setVoidDialogOpen}>
        <DialogContent>
          <form onSubmit={(e) => handleVoid(e)}>
            <DialogHeader>
              <DialogTitle>{t("payroll_detail_page.void_payroll")}</DialogTitle>
              <DialogDescription>
                {t("payroll_detail_page.void_dialog_description")}
              </DialogDescription>
            </DialogHeader>
            <div className="py-4">
              <Label htmlFor="void-reason">
                {t("payroll_detail_page.void_reason_label")}
              </Label>
              <Textarea
                id="void-reason"
                className="mt-1"
                required
                maxLength={500}
                value={voidReason}
                onChange={(e) => setVoidReason(e.target.value)}
              />
            </div>
            <DialogFooter>
              <Button
                type="button"
                variant="outline"
                onClick={() => setVoidDialogOpen(false)}
              >
                {t("common.cancel")}
              </Button>
              <Button
                type="submit"
                variant="destructive"
                disabled={voidPayroll.isPending}
              >
                {voidPayroll.isPending && (
                  <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                )}
                {t("payroll_detail_page.void_payroll")}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}

/**
 * A run total: the headline compact (`2.59M ETB`), the exact figure under it.
 * The exact amount at tile size wrapped onto two lines in a four-column row.
 */
function SummaryCard({
  icon,
  tone,
  label,
  cents,
}: {
  icon: React.ComponentType<{ className?: string }>;
  tone: StatTone;
  label: string;
  cents: number;
}) {
  return (
    <StatCard
      icon={icon}
      tone={tone}
      label={label}
      value={formatETBCompact(cents)}
      hint={<CurrencyDisplay cents={cents} />}
    />
  );
}
