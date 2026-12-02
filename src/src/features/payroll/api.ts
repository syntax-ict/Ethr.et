import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { apiClient } from "@/api/client";
import { fetchAllPages } from "@/api/fetch-all-pages";
import type { components, operations } from "@/api/generated";
import type { PaginatedResponse } from "@/api/types";
import { csvAmount, csvFromRows } from "@/lib/utils/csv-export";
import { saveBlob } from "@/lib/utils/csv-export";

type Schemas = components["schemas"];

// ── Types ─────────────────────────────────────────────────────────────────────
// Shapes come from the generated contract, so a renamed resource field fails
// tsc here instead of rendering blank. The hand-written types these replace had
// drifted: a payslip `period_label` and loan `employee_name`/`disbursed_at`
// that no resource has ever sent, and a loan create body without the `reason`
// StoreLoanRequest accepts.

/** `entries` carry the corrected `PayrollEntry` below. */
export type PayrollRun = Omit<Schemas["PayrollRunResource"], "entries"> & {
  entries?: PayrollEntry[];
};

export interface CalculationLogStep {
  step: string;
  [key: string]: unknown;
}

/** The `PayrollEngine` trace stored on each entry (Convention #11). */
export interface CalculationLog {
  version: string;
  calculated_at: string;
  inputs: Record<string, unknown>;
  steps: CalculationLogStep[];
  outputs: Record<string, number>;
}

/**
 * Scramble publishes the `array`-cast `calculation_log` as `unknown[]`; it is
 * the object `PayrollEngine` writes, and is sent only with `?include_log=1`.
 */
export type PayrollEntry = Omit<
  Schemas["PayrollEntryResource"],
  "calculation_log"
> & { calculation_log?: CalculationLog | null };

export type Loan = Schemas["EmployeeLoanResource"];

export type CostSharingStatus = Schemas["CostSharingStatus"];

/**
 * An Ethiopian higher-education cost-sharing obligation.
 *
 * `repaid_cents` is derived server-side rather than tracked here: a client-side
 * subtraction would go wrong for a cancelled obligation, where the balance stops
 * moving while money remains unpaid.
 */
export type CostSharing = Schemas["EmployeeCostSharingResource"];

// ── Payroll Runs ──────────────────────────────────────────────────────────────

/**
 * How often to re-check a run that is still computing.
 *
 * Payroll moved off the request and onto the queue — the API now returns 202
 * with the run at `processing`, and a cron-driven worker fills it in. Without
 * polling the UI would show `processing` until the user happened to reload,
 * which is indistinguishable from a run that failed.
 *
 * Only polls while something is actually in flight; a settled list goes back to
 * the normal staleTime and costs nothing.
 */
const PROCESSING_POLL_MS = 3000;

function hasRunInFlight(runs: PayrollRun[] | undefined): boolean {
  return (runs ?? []).some((run) => run.status === "processing");
}

export function usePayrollRuns(
  params?: { page?: number },
  options: { enabled?: boolean } = {},
) {
  return useQuery<PaginatedResponse<PayrollRun>>({
    queryKey: ["payroll", "runs", params],
    queryFn: async () => {
      const { data } = await apiClient.get("/payroll/runs", { params });
      return data;
    },
    staleTime: 5 * 60 * 1000,
    enabled: options.enabled ?? true,
    refetchInterval: (query) =>
      hasRunInFlight(query.state.data?.data) ? PROCESSING_POLL_MS : false,
  });
}

/**
 * Every run, newest period first — for pickers. `GET /payroll/runs` pages at
 * 25, so a picker fed the first page loses every run older than two years.
 */
export function useAllPayrollRuns() {
  return useQuery<PayrollRun[]>({
    queryKey: ["payroll", "runs", "all"],
    queryFn: () => fetchAllPages<PayrollRun>("/payroll/runs"),
    staleTime: 5 * 60 * 1000,
  });
}

export function usePayrollRun(publicId: string) {
  return useQuery<PayrollRun>({
    queryKey: ["payroll", "runs", publicId],
    queryFn: async () => {
      const { data } = await apiClient.get(`/payroll/runs/${publicId}`);
      return data;
    },
    enabled: !!publicId,
    staleTime: 5 * 60 * 1000,
    // Stops on its own once the run reaches completed, approved, voided or
    // failed — `failed` matters as much as `completed` here, because a run that
    // crashed must stop being shown as in progress.
    refetchInterval: (query) =>
      query.state.data?.status === "processing" ? PROCESSING_POLL_MS : false,
  });
}

/**
 * The run with every entry's calculation_log (`?include_log=1`), fetched only
 * when someone opens a calculation. Kept apart from usePayrollRun so the run
 * page does not carry every log on every load.
 */
export function usePayrollRunLog(publicId: string, enabled: boolean) {
  return useQuery<PayrollRun>({
    queryKey: ["payroll", "runs", publicId, "log"],
    queryFn: async () =>
      (
        await apiClient.get(`/payroll/runs/${publicId}`, {
          params: { include_log: 1 },
        })
      ).data,
    enabled: enabled && !!publicId,
    staleTime: 10 * 60 * 1000,
  });
}

/** One row of the payroll register (RunRegisterService). */
export interface PayrollRegisterRow {
  employee_public_id: string | null;
  employee_code: string;
  employee_name: string;
  basic_cents: number;
  overtime_cents: number;
  allowances_cents: number;
  gross_cents: number;
  taxable_cents: number;
  income_tax_cents: number;
  employee_pension_cents: number;
  employer_pension_cents: number;
  loan_cents: number;
  cost_sharing_cents: number;
  net_cents: number;
}

export interface PayrollRegister {
  period: string;
  status: string;
  rows: PayrollRegisterRow[];
  totals: Omit<
    PayrollRegisterRow,
    "employee_public_id" | "employee_code" | "employee_name"
  >;
  /** The pension rates the run applied, from its calculation logs. */
  pension_rates?: { employee: number[]; employer: number[] };
  /** Who the run exempted from pension, and why — acknowledged at approval. */
  pension_exemptions?: PensionExemptions;
  /** Who worked overtime past the organisation's or the legal limits; all of it is paid. */
  overtime_limits?: OvertimeLimits;
  /** Who missed workdays with no attendance, leave or holiday on record; pay was not reduced. */
  absences?: PayrollAbsences;
  /** People with serious attendance findings in the period still open; pay is unchanged. */
  integrity?: PayrollIntegrity;
  /** Live: where the period's attendance reconciliation stands now. */
  reconciliation?: RegisterReconciliation;
  /** Payslips whose lateness, loan and cost-sharing deductions pass a third of basic. */
  deduction_ceiling?: DeductionCeiling;
  /** Net pay that moved past the organisation's thresholds since the last released run. */
  pay_changes?: PayChanges;
  /** Two or more people of the run paid into one account. */
  shared_bank_accounts?: SharedBankAccounts;
  /** People paid with no TIN on record. */
  missing_tin?: MissingTin;
  /** People paid who were expected at work and have no attendance at all. */
  no_attendance?: NoAttendance;
  /** People whose loan instalment or cost sharing was not taken in full, because net pay cannot be below zero. */
  deductions_not_taken?: DeductionsNotTaken;
  /** Days of a Pagume next to this run that no live run of the organisation covers (PYR-PAG-06). */
  pagume_gap?: PagumeGap;
}

export interface PayChanges {
  count: number;
  /** The period of the last released run compared with; null for a first run. */
  previous_period: string | null;
  /** People with no entry in that run, so nothing to compare. */
  first_payslip: number;
  percent: number;
  min_cents: number;
  employees: {
    employee_public_id: string | null;
    employee_name: string;
    previous_net_cents: number;
    net_cents: number;
    change_cents: number;
    change_percent: number | null;
    reasons: { part: string; change_cents: number }[];
  }[];
}

export interface SharedBankAccounts {
  count: number;
  /** Accounts of the run's people saved before the check existed, not yet comparable. */
  pending_hashes: number;
  /** True in a support session: an operator is shown no one's account. */
  support_session?: boolean;
  groups: {
    banks: string[];
    employees: { employee_public_id: string | null; employee_name: string }[];
  }[];
}

export interface MissingTin {
  count: number;
  employees: { employee_public_id: string | null; employee_name: string }[];
}

export interface NoAttendance {
  count: number;
  employees: {
    employee_public_id: string | null;
    employee_name: string;
    days: number;
  }[];
}

export interface PagumeGap {
  count: number;
  ethiopian_year: number | null;
  /** The first and last day no run covers; null when nothing is left out. */
  start: string | null;
  end: string | null;
  dates: string[];
}

export interface DeductionsNotTaken {
  count: number;
  total_cents: number;
  employees: {
    employee_public_id: string | null;
    employee_name: string;
    loan_cents: number;
    cost_sharing_cents: number;
    not_taken_cents: number;
  }[];
}

export type DeductionCeiling =
  operations["payroll.register"]["responses"][200]["content"]["application/json"]["deduction_ceiling"];

export type RegisterReconciliation =
  operations["payroll.register"]["responses"][200]["content"]["application/json"]["reconciliation"];

export interface PayrollIntegrity {
  count: number;
  flags: number;
  employees: {
    employee_public_id: string | null;
    employee_name: string | null;
    flags: number;
  }[];
}

export interface PayrollAbsences {
  count: number;
  days: number;
  employees: {
    employee_public_id: string | null;
    employee_name: string;
    days: number;
    dates: string[];
  }[];
}

export interface OvertimeLimits {
  count: number;
  daily_limit_minutes: number | null;
  legal_daily_limit_minutes: number | null;
  legal_weekly_limit_minutes: number | null;
  employees: {
    employee_public_id: string | null;
    employee_name: string;
    overtime_minutes: number;
    days_over_daily_limit: number;
    days_over_legal_daily_limit: number;
    weeks_over_legal_weekly_limit: number;
    longest_week_minutes: number;
    days_over_approved?: number;
  }[];
}

export interface PensionExemptions {
  count: number;
  by_reason: Record<string, number>;
  employees: {
    employee_public_id: string | null;
    employee_name: string;
    reason: string;
  }[];
}

/** The register, as a query: the run page reads its pension exemptions. */
export function usePayrollRegister(publicId: string, enabled = true) {
  return useQuery<PayrollRegister>({
    queryKey: ["payroll", "register", publicId],
    queryFn: () => fetchPayrollRegister(publicId),
    enabled: !!publicId && enabled,
  });
}

/** "7%", "7% / 8%", or "" for a run that did not record its rates. */
export function rateLabel(rates: number[] | undefined): string {
  return (rates ?? []).map((r) => `${r}%`).join(" / ");
}

export async function fetchPayrollRegister(
  publicId: string,
): Promise<PayrollRegister> {
  return (await apiClient.get(`/payroll/runs/${publicId}/register`)).data;
}

export function useProcessPayroll() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (payload: Schemas["ProcessPayrollRequest"]) => {
      const { data } = await apiClient.post("/payroll/process", payload, {
        headers: { "Idempotency-Key": payload.idempotency_key },
      });
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["payroll"] });
    },
  });
}

type PayrollPreviewPage =
  operations["payroll.payrollPreview"]["responses"][200]["content"]["application/json"];

/** A dry run of a period: every payslip, and the rules it was worked out under. */
export type PayrollPreview = Omit<PayrollPreviewPage, "next_after">;
export type PreviewPayslip = PayrollPreview["payslips"][number];

/**
 * Most pages a preview walks. Each page stops at the request budget the host
 * allows (or 100 people), so this covers some thousands of employees.
 */
const PREVIEW_MAX_PAGES = 100;

/**
 * POST /payroll/preview, page after page until everyone is worked out. It
 * writes nothing: no run, no payslip, no balance. Committing is
 * `useProcessPayroll`, and approving the run that makes stays final.
 */
export function usePayrollPreview() {
  return useMutation({
    mutationFn: async (period: {
      period_start: string;
      period_end: string;
    }): Promise<PayrollPreview> => {
      let after: string | null = null;
      let result: PayrollPreview | null = null;

      for (let page = 0; page < PREVIEW_MAX_PAGES; page++) {
        const response: { data: PayrollPreviewPage } = await apiClient.post(
          "/payroll/preview",
          { ...period, ...(after ? { after } : {}) },
        );
        const { next_after, ...rest } = response.data;
        result = result
          ? { ...rest, payslips: [...result.payslips, ...rest.payslips] }
          : rest;
        if (!next_after) break;
        after = next_after;
      }

      if (!result) throw new Error("preview returned nothing");
      return result;
    },
  });
}

export function useApprovePayroll() {
  const queryClient = useQueryClient();

  return useMutation({
    // A run that exempts anyone from pension is approved only with that
    // count acknowledged; the server refuses any other number.
    // Open pay differences are acknowledged the same way, once the server
    // has said how many there are.
    mutationFn: async (vars: {
      publicId: string;
      acknowledgedPensionExemptions?: number;
      acknowledgedPayDifferences?: number;
    }) => {
      const { data } = await apiClient.put(
        `/payroll/runs/${vars.publicId}/approve`,
        {
          ...(vars.acknowledgedPensionExemptions
            ? {
                acknowledged_pension_exemptions:
                  vars.acknowledgedPensionExemptions,
              }
            : {}),
          ...(vars.acknowledgedPayDifferences
            ? {
                acknowledged_pay_differences: vars.acknowledgedPayDifferences,
              }
            : {}),
        },
      );
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["payroll"] });
    },
  });
}

export function useVoidPayroll() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({
      publicId,
      reason,
      acknowledgedSettledPayDifferences,
    }: {
      publicId: string;
      reason: string;
      acknowledgedSettledPayDifferences?: number;
    }) => {
      const { data } = await apiClient.post(`/payroll/runs/${publicId}/void`, {
        reason,
        ...(acknowledgedSettledPayDifferences
          ? {
              acknowledged_settled_pay_differences:
                acknowledgedSettledPayDifferences,
            }
          : {}),
      });
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["payroll"] });
    },
  });
}

/**
 * Record that an approved run has been paid: the date the money left and the
 * bank's reference. A paid run cannot be voided; a mistake is corrected in the
 * next run.
 */
export function useMarkPayrollPaid() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({
      publicId,
      paidOn,
      reference,
      note,
    }: {
      publicId: string;
      paidOn: string;
      reference?: string;
      note?: string;
    }) => {
      const { data } = await apiClient.put(`/payroll/runs/${publicId}/paid`, {
        paid_on: paidOn,
        payment_reference: reference || null,
        payment_note: note || null,
      });
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["payroll"] });
    },
  });
}

export function useReprocessPayroll() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({
      publicId,
      idempotency_key,
    }: {
      publicId: string;
      idempotency_key: string;
    }) => {
      const { data } = await apiClient.post(
        `/payroll/runs/${publicId}/reprocess`,
        { idempotency_key },
        { headers: { "Idempotency-Key": idempotency_key } },
      );
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["payroll"] });
    },
  });
}

// ── Payslips ──────────────────────────────────────────────────────────────────

export function useMyPayslips(params?: { page?: number }) {
  return useQuery<PaginatedResponse<PayrollEntry>>({
    queryKey: ["payroll", "payslips", "my", params],
    queryFn: async () => {
      const { data } = await apiClient.get("/payroll/payslips/my", { params });
      return data;
    },
    staleTime: 5 * 60 * 1000,
  });
}

// ── Loans ─────────────────────────────────────────────────────────────────────

/**
 * Every loan, all pages. The loans page has no pager, and `GET /payroll/loans`
 * pages at 25, so the 26th loan and every later one could not be seen.
 */
export function useLoans() {
  return useQuery<Loan[]>({
    queryKey: ["payroll", "loans"],
    queryFn: () => fetchAllPages<Loan>("/payroll/loans"),
    staleTime: 5 * 60 * 1000,
  });
}

export function useCreateLoan() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (payload: Schemas["StoreLoanRequest"]) => {
      const { data } = await apiClient.post("/payroll/loans", payload);
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["payroll", "loans"] });
    },
  });
}

// ── Cost sharing ──────────────────────────────────────────────────────────────

/**
 * Every cost-sharing obligation, all pages: the page has no pager and the API
 * pages at 25.
 */
export function useCostSharingList(params?: { status?: CostSharingStatus }) {
  return useQuery<CostSharing[]>({
    queryKey: ["payroll", "cost-sharing", params],
    queryFn: () =>
      // The API filters via `filter[status]`, not a bare `status` param —
      // sending the wrong shape returns the unfiltered list, which looks like
      // the filter silently doing nothing.
      fetchAllPages<CostSharing>(
        "/payroll/cost-sharing",
        params?.status ? { "filter[status]": params.status } : {},
      ),
    staleTime: 5 * 60 * 1000,
  });
}

export function useCreateCostSharing() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (payload: Schemas["StoreCostSharingRequest"]) => {
      const { data } = await apiClient.post("/payroll/cost-sharing", payload);
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["payroll", "cost-sharing"] });
    },
  });
}

/**
 * Note the absent balance fields: the outstanding amount is owned by payroll and
 * the API ignores any attempt to set it. Correcting a wrong balance is
 * cancel-and-recreate, which keeps both rows in the audit trail.
 */
export function useUpdateCostSharing() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({
      publicId,
      ...payload
    }: Schemas["UpdateCostSharingRequest"] & { publicId: string }) => {
      const { data } = await apiClient.put(
        `/payroll/cost-sharing/${publicId}`,
        payload,
      );
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["payroll", "cost-sharing"] });
    },
  });
}

// ── Payroll Configuration ─────────────────────────────────────────────────────

export type AllowanceRulePayload = Schemas["StorePayrollRuleRequest"];
export type AllowanceRuleType = AllowanceRulePayload["type"];

/**
 * `type` and `formula` are free columns to Scramble (`string`, an `array` cast).
 * `/payroll/rules` lists allowance rules only, and StorePayrollRuleRequest
 * admits nothing but these two types and their one-key formulas:
 * `{ amount_cents }` for a fixed rule, `{ percent }` for a percentage one.
 */
export type AllowanceRule = Omit<
  Schemas["PayrollRuleResource"],
  "type" | "formula"
> & {
  type: AllowanceRuleType;
  formula: AllowanceRulePayload["formula"];
};

/** `max_amount_cents` is null on the final, open-ended band. */
export type TaxBracket = Schemas["TaxBracketResource"];

/** `rates` carries the same five multipliers as `defaults`. */
export type OvertimeRatesResponse =
  operations["overtimeRate.show"]["responses"][200]["content"]["application/json"];

export type OvertimeRates = OvertimeRatesResponse["defaults"];

/**
 * Every allowance rule, all pages. Rules past the 25th still applied in payroll
 * but could not be seen or edited, because the card read only the first page.
 */
export function useAllowanceRules() {
  return useQuery<AllowanceRule[]>({
    queryKey: ["payroll", "rules"],
    queryFn: () => fetchAllPages<AllowanceRule>("/payroll/rules"),
  });
}

export function useCreateAllowanceRule() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (payload: AllowanceRulePayload) => {
      const { data } = await apiClient.post("/payroll/rules", payload);
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["payroll", "rules"] });
    },
  });
}

export function useUpdateAllowanceRule() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({
      publicId,
      ...payload
    }: AllowanceRulePayload & { publicId: string }) => {
      const { data } = await apiClient.put(
        `/payroll/rules/${publicId}`,
        payload,
      );
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["payroll", "rules"] });
    },
  });
}

export function useDeleteAllowanceRule() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (publicId: string) => {
      await apiClient.delete(`/payroll/rules/${publicId}`);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["payroll", "rules"] });
    },
  });
}

export function useTaxBrackets() {
  return useQuery<{ data: TaxBracket[] }>({
    queryKey: ["payroll", "tax-brackets"],
    queryFn: async () => {
      const { data } = await apiClient.get("/payroll/tax-brackets");
      return data;
    },
  });
}

export function useOvertimeRates() {
  return useQuery<OvertimeRatesResponse>({
    queryKey: ["payroll", "overtime-rates"],
    queryFn: async () => {
      const { data } = await apiClient.get("/payroll/overtime-rates");
      return data;
    },
  });
}

export function useUpdateOvertimeRates() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (payload: Schemas["UpdateOvertimeRatesRequest"]) => {
      const { data } = await apiClient.put("/payroll/overtime-rates", payload);
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({
        queryKey: ["payroll", "overtime-rates"],
      });
    },
  });
}

// ── Bank transfer file ────────────────────────────────────────────────────────

export type BankTransferExport =
  operations["payroll.bankExport"]["responses"][200]["content"]["application/json"];

/**
 * The run's net pay per employee with their primary bank account, from
 * `GET /payroll/runs/{run}/export/bank` (audit-logged as `payroll.bank_export`).
 *
 * The file is built from this JSON rather than downloaded from `/export/bank-csv`:
 * that CSV has no branch column, and its `csvEscape` quotes delimiters but does
 * not neutralise formulas, so an employee named `=HYPERLINK(...)` is evaluated
 * by the spreadsheet a finance officer opens it in. `csvFromRows` does both.
 */
export async function fetchBankTransferExport(
  publicId: string,
): Promise<BankTransferExport> {
  return (await apiClient.get(`/payroll/runs/${publicId}/export/bank`)).data;
}

export function bankTransferCsv(file: BankTransferExport): string {
  return csvFromRows(
    [
      "Employee Name",
      "Employee Code",
      "Bank",
      "Branch",
      "Account Number",
      "Net Amount (ETB)",
    ],
    file.rows.map((r) => [
      r.employee_name,
      r.employee_code,
      r.bank_name,
      r.branch_name,
      r.account_number,
      csvAmount(r.net_amount_cents),
    ]),
  );
}

/** The payslip PDF the server renders, saved under the entry's id. */
export async function downloadPayslip(entryPublicId: string): Promise<void> {
  const { data } = await apiClient.get<Blob>(
    `/payroll/payslips/${entryPublicId}/pdf`,
    { responseType: "blob" },
  );
  saveBlob(`payslip-${entryPublicId}.pdf`, data);
}

// ── Statutory schedules ──────────────────────────────────────────────────────

export type StatutorySchedule = "income-tax" | "pension";
export type StatutoryCheck =
  operations["payroll.statutory"]["responses"][200]["content"]["application/json"];

/** The schedule's totals and who is missing a TIN, without the TINs. */
export async function fetchStatutoryCheck(
  publicId: string,
  schedule: StatutorySchedule,
): Promise<StatutoryCheck> {
  return (
    await apiClient.get(`/payroll/runs/${publicId}/statutory/${schedule}`)
  ).data;
}

/** The schedule file, with every TIN — the server audits each download. */
export async function downloadStatutorySchedule(
  publicId: string,
  schedule: StatutorySchedule,
  format: "csv" | "pdf",
  filename: string,
): Promise<void> {
  const { data } = await apiClient.get(
    `/payroll/runs/${publicId}/statutory/${schedule}/download`,
    { params: { format }, responseType: "blob" },
  );
  saveBlob(filename, data);
}

// ── Pension rules (Settings → Payroll) ───────────────────────────────────────

export type PensionRule = Schemas["PensionRuleResource"];
export type PensionRules =
  operations["pensionRule.index"]["responses"][200]["content"]["application/json"];

export function usePensionRules() {
  return useQuery<PensionRules>({
    queryKey: ["payroll", "pension-rules"],
    queryFn: async () => (await apiClient.get("/payroll/pension-rules")).data,
  });
}

// ── Statutory rules ─────────────────────────────────────────────────────────

export type StatutoryRulesResponse =
  operations["statutoryRule.index"]["responses"][200]["content"]["application/json"];

/**
 * One statutory rule as payroll applies it today, with where it came from.
 * `value` is whatever the law states: a number, a word, or a small map
 * (overtime multipliers, sick-leave months), so it is read as unknown.
 */
export type StatutoryRule = Omit<
  StatutoryRulesResponse["data"][number],
  "value" | "default_value"
> & { value: unknown; default_value: unknown };

export const STATUTORY_RULES_KEY = ["payroll", "statutory-rules"] as const;

export function useStatutoryRules() {
  return useQuery<
    Omit<StatutoryRulesResponse, "data"> & { data: StatutoryRule[] }
  >({
    queryKey: STATUTORY_RULES_KEY,
    queryFn: async () => (await apiClient.get("/payroll/statutory-rules")).data,
  });
}

/**
 * Ends the organisation's own tax ladder and pension rules, saved before both
 * became the law's alone; payroll applies the law's from today, and periods
 * already paid keep what they were paid under.
 */
export function useEndOwnRates() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async () =>
      (await apiClient.post("/payroll/statutory-rules/use-law")).data,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["payroll"] });
      queryClient.invalidateQueries({ queryKey: ["dashboard", "next-steps"] });
    },
  });
}

/** Back to the value the organisation's profile gives: deletes its own row. */
export function useResetStatutoryRule() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (code: string) =>
      (
        await apiClient.delete(
          `/payroll/statutory-rules/${encodeURIComponent(code)}`,
        )
      ).data,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: STATUTORY_RULES_KEY });
      queryClient.invalidateQueries({ queryKey: ["settings"] });
    },
  });
}

// ── Pay differences ──────────────────────────────────────────────────────────

export type PayDifference = Schemas["PayrollPayDifferenceResource"];
export type PayDifferenceStatus =
  "pending" | "open" | "failed" | "settled" | "dismissed" | "superseded";
export type PayDifferences =
  operations["payDifference.index"]["responses"][200]["content"]["application/json"];

/**
 * The pay differences a change back-dated into a paid month left. With no
 * status the server returns the live ones: pending, open and failed.
 */
export function usePayDifferences(
  filters: { status?: PayDifferenceStatus; page?: number } = {},
  enabled = true,
) {
  return useQuery<PayDifferences>({
    queryKey: ["payroll", "pay-differences", filters],
    enabled,
    queryFn: async () =>
      (
        await apiClient.get("/payroll/pay-differences", {
          params: {
            ...(filters.status ? { status: filters.status } : {}),
            ...(filters.page ? { page: filters.page } : {}),
            per_page: 100,
          },
        })
      ).data,
  });
}

/** Settle or dismiss an open difference. Both need a note. */
export function useClosePayDifference() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (vars: {
      publicId: string;
      action: "settle" | "dismiss";
      note: string;
    }) => {
      const { data } = await apiClient.post(
        `/payroll/pay-differences/${vars.publicId}/${vars.action}`,
        { note: vars.note },
      );
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["payroll"] });
    },
  });
}

/**
 * The problem type of a refused request, and one of its counts. The approval
 * and void refusals are 422 problems whose `type` says which acknowledgement
 * is missing and whose body carries the count to send back.
 */
export function problemOf(
  err: unknown,
): { type?: string; [key: string]: unknown } | undefined {
  return (
    err as { response?: { data?: { type?: string; [key: string]: unknown } } }
  )?.response?.data;
}
