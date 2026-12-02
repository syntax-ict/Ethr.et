import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { apiClient } from "@/api/client";
import type { components, operations } from "@/api/generated";
import type { PaginatedResponse } from "@/api/types";
import { sendInSlices } from "@/features/employees/send-in-slices";
import type { Employee } from "./types";

/**
 * The create and update bodies come from the contract. The hand-written
 * `EmployeeFormData` they replace named the relations `department_public_id`,
 * `branch_public_id` and `position_public_id`; StoreEmployeeRequest reads
 * `department_id`, `branch_id` and `position_id`, so `validated()` dropped all
 * three and every employee created from the form had no department, branch or
 * position — behind a 201 and a success toast.
 */
export type CreateEmployeePayload =
  components["schemas"]["StoreEmployeeRequest"];
export type UpdateEmployeePayload =
  components["schemas"]["UpdateEmployeeRequest"];

/** The list's filters, as `EmployeeController::index` and `export` read them. */
export interface EmployeeFilters {
  /** Only those whose nationality status nobody has confirmed (2026-10-14). */
  nationalityReview?: boolean;
  status?: string;
  departmentId?: string;
  branchId?: string;
  positionId?: string;
  /**
   * Current staff with one gap in their record: `tin`, `bank`,
   * `emergency_contact` or `phone`. The set a Next Steps row counted.
   */
  missing?: string;
  /** Only the people who were archived. Needs `employee.delete`. */
  archived?: boolean;
}

function filterParams(f: EmployeeFilters): Record<string, string | number> {
  const out: Record<string, string | number> = {};
  if (f.nationalityReview) out["filter[nationality_needs_review]"] = 1;
  if (f.missing) out["filter[missing]"] = f.missing;
  if (f.archived) out["filter[archived]"] = 1;
  if (f.status) out["filter[status]"] = f.status;
  if (f.departmentId) out["filter[department_id]"] = f.departmentId;
  if (f.branchId) out["filter[branch_id]"] = f.branchId;
  if (f.positionId) out["filter[position_id]"] = f.positionId;
  return out;
}

export function useEmployees(
  params?: {
    page?: number;
    search?: string;
    per_page?: number;
    sort?: string;
  } & EmployeeFilters,
) {
  return useQuery<PaginatedResponse<Employee>>({
    queryKey: ["employees", params],
    queryFn: async () => {
      const {
        nationalityReview,
        status,
        departmentId,
        branchId,
        positionId,
        missing,
        archived,
        search,
        ...rest
      } = params ?? {};
      const { data } = await apiClient.get("/employees", {
        params: {
          ...rest,
          search: search || undefined,
          ...filterParams({
            nationalityReview,
            status,
            departmentId,
            branchId,
            positionId,
            missing,
            archived,
          }),
        },
      });
      return data;
    },
    staleTime: 2 * 60 * 1000,
  });
}

/** Set the employee's kiosk PIN, or remove it with `null` (audit N62). */
export function useSetKioskPin(publicId: string) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (pin: string | null) => {
      const { data } = await apiClient.put<
        operations["attendance.employeeKioskPin"]["responses"][200]["content"]["application/json"]
      >(`/employees/${publicId}/kiosk-pin`, { pin });
      return data;
    },
    onSuccess: () =>
      qc.invalidateQueries({ queryKey: ["employees", publicId] }),
  });
}

export function useSetAttendanceMode(publicId: string) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (mode: "office" | "field" | "remote") => {
      const { data } = await apiClient.put<
        operations["attendance.employeeAttendanceMode"]["responses"][200]["content"]["application/json"]
      >(`/employees/${publicId}/attendance-mode`, { attendance_mode: mode });
      return data;
    },
    onSuccess: () =>
      qc.invalidateQueries({ queryKey: ["employees", publicId] }),
  });
}

/** Let this employee punch without their registered phone until a date (null ends it). */
export function useSetDeviceExemption(publicId: string) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (until: string | null) => {
      const { data } = await apiClient.put(
        `/employees/${publicId}/attendance-device-exemption`,
        { until },
      );
      return data;
    },
    onSuccess: () =>
      qc.invalidateQueries({ queryKey: ["employees", publicId] }),
  });
}

export function useEmployee(publicId: string) {
  return useQuery<Employee>({
    queryKey: ["employees", publicId],
    queryFn: async () => {
      const { data } = await apiClient.get(`/employees/${publicId}`);
      return data;
    },
    enabled: !!publicId,
    staleTime: 5 * 60 * 1000,
  });
}

export function useCreateEmployee() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (payload: CreateEmployeePayload) => {
      const { data } = await apiClient.post("/employees", payload);
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["employees"] });
    },
  });
}

/**
 * Bring back a deleted employee's record (`POST /employees/{id}/restore`).
 * The add form offers it when the person being added is one whose record was
 * deleted and kept.
 */
export function useRestoreEmployee() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (publicId: string) => {
      const { data } = await apiClient.post(`/employees/${publicId}/restore`);
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["employees"] });
    },
  });
}

export function useUpdateEmployee(publicId: string) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (payload: UpdateEmployeePayload) => {
      const { data } = await apiClient.put(`/employees/${publicId}`, payload);
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["employees"] });
    },
  });
}

export interface BulkUpdateEmployeesInput {
  employee_ids: string[];
  department_id?: string;
  branch_id?: string;
  position_id?: string;
  team_id?: string;
  cost_center_id?: string;
  supervisor_id?: string;
  status?: string;
  effective_date?: string;
  reason?: string;
}

/**
 * `updated` counts the employees changed. A status change is checked per
 * employee against the transition rules, so `results` says, for each id,
 * whether it was updated, already in that status, or refused and why.
 */
export type BulkUpdateEmployeesResult =
  operations["employeeBulk.bulkUpdate"]["responses"][200]["content"]["application/json"];

/**
 * People per bulk-update request. The server takes 200 (`BulkUpdateRequest`),
 * but each person is their own transaction with an edit, an audit row and a
 * webhook, so a long selection goes up in slices of half that, one after
 * another, inside the 30-second limit.
 */
export const BULK_UPDATE_SLICE = 100;

/** What a bulk update answered, with the people no request carried. */
export type BulkUpdateRun = BulkUpdateEmployeesResult & {
  /** The ids a failed slice and every slice after it left unsent. */
  unsent: string[];
};

/** The answers of several update slices as one: counts added, results in order. */
export function combineUpdate(
  parts: BulkUpdateEmployeesResult[],
): BulkUpdateEmployeesResult {
  return {
    updated: parts.reduce((n, p) => n + p.updated, 0),
    failed: parts.reduce((n, p) => n + p.failed, 0),
    results: parts.flatMap((p) => p.results),
  };
}

export async function postBulkUpdate(
  input: BulkUpdateEmployeesInput,
): Promise<BulkUpdateEmployeesResult> {
  const { data } = await apiClient.post<BulkUpdateEmployeesResult>(
    "/employees/bulk-update",
    input,
  );
  return data;
}

/**
 * The same change for every id, in slices of `BULK_UPDATE_SLICE`, stopping at
 * the first slice that fails. A failure of the first slice is thrown, so the
 * caller shows the server's own message; a later one comes back as `unsent`,
 * with what did go through, because a retry must send only the rest.
 */
export async function runBulkUpdate(
  input: BulkUpdateEmployeesInput,
): Promise<BulkUpdateRun> {
  const run = await sendInSlices(
    input.employee_ids,
    (slice) => postBulkUpdate({ ...input, employee_ids: slice }),
    BULK_UPDATE_SLICE,
  );

  if (run.results.length === 0 && run.error !== null) {
    throw run.error;
  }

  return { ...combineUpdate(run.results), unsent: run.unsent };
}

export function useBulkUpdateEmployees() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: runBulkUpdate,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["employees"] });
    },
  });
}

// ── Everyone a filter matches ──────────────────────────────────────

export type EmployeeIdsResult =
  operations["employeeBulk.ids"]["responses"][200]["content"]["application/json"];

/**
 * The public ids of everyone the list's search and filters match (at most
 * `cap`; `capped` says there are more). A read only: the ids go to the bulk
 * endpoints, which check each person against the signed-in person's reach.
 */
export async function fetchMatchingEmployeeIds(
  params: { search?: string } & EmployeeFilters,
): Promise<EmployeeIdsResult> {
  const { search, ...filters } = params;
  const { data } = await apiClient.get<EmployeeIdsResult>("/employees/ids", {
    params: { search: search || undefined, ...filterParams(filters) },
  });
  return data;
}

// ── Archive and restore ────────────────────────────────────────────

export type BulkArchiveResult =
  operations["employeeBulk.bulkArchive"]["responses"][200]["content"]["application/json"];

export type BulkRestoreResult =
  operations["employeeBulk.bulkRestore"]["responses"][200]["content"]["application/json"];

/** The most people one archive or restore request carries (`BulkArchiveRequest`). */
export const ARCHIVE_SLICE = 200;

/**
 * People per request when archiving for real. Each one is re-checked for use
 * under a row lock (about 35 queries), so 200 in one request would be several
 * thousand queries against a 30-second limit; the import undo chunks at 50 too.
 * A preview writes nothing and keeps ARCHIVE_SLICE.
 */
export const ARCHIVE_CONFIRM_SLICE = 50;

/**
 * One request: what archiving these people would do (`confirm` false, which
 * writes nothing), or doing it.
 */
export async function postBulkArchive(
  ids: string[],
  confirm: boolean,
): Promise<BulkArchiveResult> {
  const { data } = await apiClient.post<BulkArchiveResult>(
    "/employees/bulk-archive",
    { employee_ids: ids, confirm },
  );
  return data;
}

export async function postBulkRestore(
  ids: string[],
): Promise<BulkRestoreResult> {
  const { data } = await apiClient.post<BulkRestoreResult>(
    "/employees/bulk-restore",
    { employee_ids: ids },
  );
  return data;
}

/** The answers of several archive slices as one, in the order they came. */
export function combineArchive(parts: BulkArchiveResult[]): BulkArchiveResult {
  return {
    confirmed: parts.every((p) => p.confirmed),
    archive_count: parts.reduce((n, p) => n + p.archive_count, 0),
    keep_count: parts.reduce((n, p) => n + p.keep_count, 0),
    already_archived: parts.reduce((n, p) => n + p.already_archived, 0),
    failed: parts.reduce((n, p) => n + p.failed, 0),
    results: parts.flatMap((p) => p.results),
  };
}

/** The answers of several restore slices as one, in the order they came. */
export function combineRestore(parts: BulkRestoreResult[]): BulkRestoreResult {
  return {
    restored: parts.reduce((n, p) => n + p.restored, 0),
    failed: parts.reduce((n, p) => n + p.failed, 0),
    results: parts.flatMap((p) => p.results),
  };
}

// ── Export ─────────────────────────────────────────────────────────

export type EmployeeExport =
  operations["employeeBulk.export"]["responses"][200]["content"]["application/json"];

/**
 * Every employee the list is showing, as one CSV the server builds from the
 * whole filtered set — not the page on screen. A one-shot download, so a plain
 * function rather than a query. It sends the list's search, sort and
 * nationality filter; it sent only the search, so a filtered list exported
 * everyone.
 */
/** Every employee the list's search and filters match, not only the page on screen. */
export async function exportEmployees(
  params: {
    search?: string;
    sort?: string;
  } & EmployeeFilters,
): Promise<EmployeeExport> {
  const { search, sort, ...filters } = params;
  const { data } = await apiClient.get<EmployeeExport>("/employees/export", {
    params: {
      search: search || undefined,
      sort: sort || undefined,
      ...filterParams(filters),
    },
  });
  return data;
}

// ── Employee numbers ───────────────────────────────────────────────

export type NextEmployeeCode =
  operations["employee.nextCode"]["responses"][200]["content"]["application/json"];

/**
 * The code a new employee gets when the form leaves it blank. A preview: the
 * save may take the one after if someone else adds an employee first. Under
 * `["employees", …]`, so every create refreshes it.
 */
export function useNextEmployeeCode() {
  return useQuery<NextEmployeeCode>({
    queryKey: ["employees", "next-code"],
    queryFn: async () => (await apiClient.get("/employees/next-code")).data,
    staleTime: 0,
  });
}

// ── CSV import (template → preview → commit) ──────────────────────

export type EmployeeImportTemplate =
  operations["employeeImport.template"]["responses"][200]["content"]["application/json"];

/** The blank CSV template. The endpoint reads no body; it is only a POST. */
export async function fetchEmployeeImportTemplate(): Promise<EmployeeImportTemplate> {
  const { data } = await apiClient.post<EmployeeImportTemplate>(
    "/employees/import/template",
  );
  return data;
}

/**
 * The template's spec, for a screen that lists its columns. The columns do not
 * change while a page is open, and a person's own departments only matter to
 * the workbook, so it is read once and kept.
 */
export function useEmployeeImportTemplate() {
  return useQuery<EmployeeImportTemplate>({
    queryKey: ["employees", "import-template"],
    queryFn: fetchEmployeeImportTemplate,
    staleTime: 5 * 60 * 1000,
    retry: false,
  });
}

// ── Personnel actions (employment history) ─────────────────────────

export type PersonnelActionType =
  | "appointment"
  | "promotion"
  | "demotion"
  | "transfer"
  | "re_designation"
  | "salary_step_increment"
  | "acting_assignment"
  | "delegation"
  | "secondment"
  | "reassignment";

/** A `{from, to}` pair as stored in the immutable action snapshot. */
export interface PersonnelActionChange {
  from: string | number | null;
  to: string | number | null;
}

export interface PersonnelAction {
  public_id: string;
  type: PersonnelActionType;
  is_temporary: boolean;
  /** Dated after today: held until its effective date, and cancellable until then. */
  is_scheduled: boolean;
  effective_date: string;
  end_date: string | null;
  reference_number: string | null;
  reason: string | null;
  remarks: string | null;
  changes: Partial<Record<string, PersonnelActionChange>>;
  recorded_by?: string | null;
  created_at: string;
}

export interface RecordPersonnelActionInput {
  type: PersonnelActionType;
  effective_date: string;
  end_date?: string | null;
  reference_number?: string | null;
  reason?: string | null;
  remarks?: string | null;
  position_public_id?: string | null;
  grade_public_id?: string | null;
  department_public_id?: string | null;
  branch_public_id?: string | null;
  new_salary_cents?: number | null;
  salary_step?: number | null;
}

export function useEmployeePersonnelActions(publicId: string) {
  return useQuery<PersonnelAction[]>({
    queryKey: ["employees", publicId, "personnel-actions"],
    queryFn: async () => {
      const { data } = await apiClient.get<PersonnelAction[]>(
        `/employees/${publicId}/personnel-actions`,
      );
      return data;
    },
  });
}

export function useRecordPersonnelAction(publicId: string) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (input: RecordPersonnelActionInput) => {
      const { data } = await apiClient.post<PersonnelAction>(
        `/employees/${publicId}/personnel-actions`,
        input,
      );
      return data;
    },
    onSuccess: () => {
      // A permanent action changes the employee record, so refresh both.
      queryClient.invalidateQueries({
        queryKey: ["employees", publicId, "personnel-actions"],
      });
      queryClient.invalidateQueries({ queryKey: ["employees", publicId] });
    },
  });
}

export function useCancelPersonnelAction(publicId: string) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (actionId: string) => {
      await apiClient.delete(
        `/employees/${publicId}/personnel-actions/${actionId}`,
      );
    },
    onSuccess: () => {
      queryClient.invalidateQueries({
        queryKey: ["employees", publicId, "personnel-actions"],
      });
    },
  });
}

// ── Disciplinary cases (offence → investigation → decision → sanction → appeal) ──

export type DisciplinaryCategory =
  | "misconduct"
  | "absenteeism"
  | "insubordination"
  | "negligence"
  | "policy_violation"
  | "financial_irregularity"
  | "harassment"
  | "other";

export type DisciplinaryCaseStatus =
  "reported" | "investigating" | "decided" | "appealed" | "closed";

export type DisciplinaryDecision = "guilty" | "not_guilty" | "inconclusive";

export type DisciplinarySanctionType =
  | "verbal_warning"
  | "written_warning"
  | "suspension"
  | "demotion"
  | "salary_deduction"
  | "termination";

export type DisciplinaryAppealStatus = "pending" | "upheld" | "denied";

export interface DisciplinaryInvestigationNote {
  note: string;
  by_name: string | null;
  at: string;
}

export interface DisciplinaryCase {
  public_id: string;
  reference_number: string | null;
  category: DisciplinaryCategory;
  description: string;
  incident_date: string;
  status: DisciplinaryCaseStatus;
  reported_by?: string | null;
  investigation_notes: DisciplinaryInvestigationNote[];

  decision: DisciplinaryDecision | null;
  decision_notes: string | null;
  decided_at: string | null;
  decided_by?: string | null;

  sanction_type: DisciplinarySanctionType | null;
  sanction_details: string | null;
  sanction_effective_date: string | null;

  appeal_status: DisciplinaryAppealStatus | null;
  appeal_grounds: string | null;
  appeal_filed_at: string | null;
  appeal_decision_notes: string | null;
  appeal_decided_at: string | null;
  appeal_decided_by?: string | null;

  closed_at: string | null;
  created_at: string;
}

export interface OpenDisciplinaryCaseInput {
  category: DisciplinaryCategory;
  description: string;
  incident_date: string;
  reference_number?: string | null;
}

export interface RecordDisciplinaryDecisionInput {
  decision: DisciplinaryDecision;
  decision_notes?: string | null;
  sanction_type?: DisciplinarySanctionType | null;
  sanction_details?: string | null;
  sanction_effective_date?: string | null;
}

function disciplinaryCasesKey(publicId: string) {
  return ["employees", publicId, "disciplinary-cases"];
}

export function useEmployeeDisciplinaryCases(publicId: string) {
  return useQuery<DisciplinaryCase[]>({
    queryKey: disciplinaryCasesKey(publicId),
    queryFn: async () => {
      const { data } = await apiClient.get<DisciplinaryCase[]>(
        `/employees/${publicId}/disciplinary-cases`,
      );
      return data;
    },
  });
}

function useDisciplinaryCaseMutation<TInput>(
  publicId: string,
  path: (caseId: string) => string,
) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({
      caseId,
      input,
    }: {
      caseId: string;
      input: TInput;
    }) => {
      const { data } = await apiClient.post<DisciplinaryCase>(
        `/employees/${publicId}/disciplinary-cases/${path(caseId)}`,
        input,
      );
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({
        queryKey: disciplinaryCasesKey(publicId),
      });
    },
  });
}

export function useOpenDisciplinaryCase(publicId: string) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (input: OpenDisciplinaryCaseInput) => {
      const { data } = await apiClient.post<DisciplinaryCase>(
        `/employees/${publicId}/disciplinary-cases`,
        input,
      );
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({
        queryKey: disciplinaryCasesKey(publicId),
      });
    },
  });
}

export function useAddDisciplinaryNote(publicId: string) {
  return useDisciplinaryCaseMutation<{ note: string }>(
    publicId,
    (caseId) => `${caseId}/notes`,
  );
}

export function useRecordDisciplinaryDecision(publicId: string) {
  return useDisciplinaryCaseMutation<RecordDisciplinaryDecisionInput>(
    publicId,
    (caseId) => `${caseId}/decision`,
  );
}

export function useFileDisciplinaryAppeal(publicId: string) {
  return useDisciplinaryCaseMutation<{ grounds: string }>(
    publicId,
    (caseId) => `${caseId}/appeal`,
  );
}

export function useResolveDisciplinaryAppeal(publicId: string) {
  return useDisciplinaryCaseMutation<{
    outcome: "upheld" | "denied";
    decision_notes?: string | null;
  }>(publicId, (caseId) => `${caseId}/appeal-decision`);
}

export function useCloseDisciplinaryCase(publicId: string) {
  return useDisciplinaryCaseMutation<{ notes?: string | null }>(
    publicId,
    (caseId) => `${caseId}/close`,
  );
}

// ── Employee contracts ──────────────────────────────────────────────

export type ContractType = components["schemas"]["ContractType"];

export type ContractStatus = components["schemas"]["ContractStatus"];

export type EmployeeContract =
  components["schemas"]["EmployeeContractResource"];

export interface ContractInput {
  contract_type: ContractType;
  reference_number?: string | null;
  start_date: string;
  end_date?: string | null;
  salary_cents?: number | null;
  terms?: string | null;
}

function contractsKey(publicId: string) {
  return ["employees", publicId, "contracts"];
}

/** Every contract list a change to one contract can move. */
const EXPIRING_CONTRACTS_KEY = ["employees", "contracts-expiring"] as const;

export type ExpiringContractsPage =
  operations["employeeContract.expiring"]["responses"][200]["content"]["application/json"];

/**
 * `GET /employees/contracts/expiring`: active contracts ending within `days`,
 * and ones past their end date that nobody renewed or ended, soonest first,
 * for the employees the reader's scope reaches.
 */
export function useExpiringContracts(
  days: number,
  options: { enabled?: boolean; perPage?: number } = {},
) {
  const perPage = options.perPage ?? 100;
  return useQuery<ExpiringContractsPage>({
    queryKey: [...EXPIRING_CONTRACTS_KEY, days, perPage],
    queryFn: async () =>
      (
        await apiClient.get<ExpiringContractsPage>(
          "/employees/contracts/expiring",
          { params: { days, per_page: perPage } },
        )
      ).data,
    enabled: options.enabled ?? true,
  });
}

function invalidateContracts(
  queryClient: ReturnType<typeof useQueryClient>,
  publicId: string,
) {
  queryClient.invalidateQueries({ queryKey: contractsKey(publicId) });
  queryClient.invalidateQueries({ queryKey: EXPIRING_CONTRACTS_KEY });
}

export function useEmployeeContracts(publicId: string) {
  return useQuery<EmployeeContract[]>({
    queryKey: contractsKey(publicId),
    queryFn: async () => {
      const { data } = await apiClient.get<EmployeeContract[]>(
        `/employees/${publicId}/contracts`,
      );
      return data;
    },
  });
}

export function useCreateContract(publicId: string) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (input: ContractInput) => {
      const { data } = await apiClient.post<EmployeeContract>(
        `/employees/${publicId}/contracts`,
        input,
      );
      return data;
    },
    onSuccess: () => {
      invalidateContracts(queryClient, publicId);
    },
  });
}

export function useRenewContract(publicId: string) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({
      contractId,
      input,
    }: {
      contractId: string;
      input: ContractInput;
    }) => {
      const { data } = await apiClient.post<EmployeeContract>(
        `/employees/${publicId}/contracts/${contractId}/renew`,
        input,
      );
      return data;
    },
    onSuccess: () => {
      invalidateContracts(queryClient, publicId);
    },
  });
}

export function useEndContract(publicId: string) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({
      contractId,
      input,
    }: {
      contractId: string;
      input: {
        status: "expired" | "terminated_early";
        end_notes?: string | null;
      };
    }) => {
      const { data } = await apiClient.post<EmployeeContract>(
        `/employees/${publicId}/contracts/${contractId}/end`,
        input,
      );
      return data;
    },
    onSuccess: () => {
      invalidateContracts(queryClient, publicId);
    },
  });
}

// ── Retirement cases (initiated → reviewed → approved/rejected → finalized) ──

export type RetirementType = "mandatory" | "voluntary" | "early";

export type RetirementCaseStatus =
  | "initiated"
  | "under_review"
  | "approved"
  | "rejected"
  | "finalized"
  | "cancelled";

export type RetirementDecision = "approved" | "rejected";

export interface RetirementCase {
  public_id: string;
  retirement_type: RetirementType;
  status: RetirementCaseStatus;
  service_years: number;
  eligible_retirement_date: string | null;
  reason: string | null;
  notes: string | null;
  initiated_by?: string | null;

  decision: RetirementDecision | null;
  decision_notes: string | null;
  decided_at: string | null;
  decided_by?: string | null;

  finalized_at: string | null;
  created_at: string;
}

export interface InitiateRetirementCaseInput {
  retirement_type: RetirementType;
  reason?: string | null;
}

export interface DecideRetirementCaseInput {
  decision: RetirementDecision;
  decision_notes?: string | null;
}

function retirementCasesKey(publicId: string) {
  return ["employees", publicId, "retirement-cases"];
}

export function useEmployeeRetirementCases(publicId: string) {
  return useQuery<RetirementCase[]>({
    queryKey: retirementCasesKey(publicId),
    queryFn: async () => {
      const { data } = await apiClient.get<RetirementCase[]>(
        `/employees/${publicId}/retirement-cases`,
      );
      return data;
    },
  });
}

function useRetirementCaseMutation<TInput>(
  publicId: string,
  path: (caseId: string) => string,
) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({
      caseId,
      input,
    }: {
      caseId: string;
      input: TInput;
    }) => {
      const { data } = await apiClient.post<RetirementCase>(
        `/employees/${publicId}/retirement-cases/${path(caseId)}`,
        input,
      );
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({
        queryKey: retirementCasesKey(publicId),
      });
    },
  });
}

export function useInitiateRetirementCase(publicId: string) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (input: InitiateRetirementCaseInput) => {
      const { data } = await apiClient.post<RetirementCase>(
        `/employees/${publicId}/retirement-cases`,
        input,
      );
      return data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({
        queryKey: retirementCasesKey(publicId),
      });
    },
  });
}

export function useAddRetirementNote(publicId: string) {
  return useRetirementCaseMutation<{ note: string }>(
    publicId,
    (caseId) => `${caseId}/notes`,
  );
}

export function useDecideRetirementCase(publicId: string) {
  return useRetirementCaseMutation<DecideRetirementCaseInput>(
    publicId,
    (caseId) => `${caseId}/decision`,
  );
}

export function useFinalizeRetirementCase(publicId: string) {
  return useRetirementCaseMutation<{ effective_date: string }>(
    publicId,
    (caseId) => `${caseId}/finalize`,
  );
}

export function useCancelRetirementCase(publicId: string) {
  return useRetirementCaseMutation<{ notes?: string | null }>(
    publicId,
    (caseId) => `${caseId}/cancel`,
  );
}

// ── Profile sub-resources (bank, documents, education, emergency contacts) ──
//
// Every index below is a bare array: AppServiceProvider calls
// `JsonResource::withoutWrapping()`, so a non-paginated resource collection has
// no `data` key. The tabs these replace read `data.data` and rendered their
// empty state no matter what was on file.
//
// Toasts stay with the component, passed as `mutate(vars, { onError })`; a
// hook owns only the request and what it invalidates.

export type BankDetail = components["schemas"]["BankDetailResource"];
export type BankDetailPayload = components["schemas"]["StoreBankDetailRequest"];

export type EmployeeDocument =
  components["schemas"]["EmployeeDocumentResource"];

/** `file` is a `File` on the wire; the contract can only call it a string. */
export type DocumentUpload = Omit<
  components["schemas"]["StoreDocumentRequest"],
  "file"
> & { file: File };

export type EducationRecord = components["schemas"]["EducationResource"];
export type EducationPayload = components["schemas"]["StoreEducationRequest"];

export type EmergencyContact =
  components["schemas"]["EmergencyContactResource"];
export type EmergencyContactPayload =
  components["schemas"]["StoreEmergencyContactRequest"];

function subResourceKey(publicId: string, resource: string) {
  return ["employees", publicId, resource];
}

function useSubResourceList<T>(publicId: string, resource: string) {
  return useQuery<T[]>({
    queryKey: subResourceKey(publicId, resource),
    queryFn: async () =>
      (await apiClient.get<T[]>(`/employees/${publicId}/${resource}`)).data,
    enabled: !!publicId,
  });
}

/**
 * A write to `/employees/{id}/{resource}`. Invalidates that list, plus any
 * query outside the employee tree that reads the same rows.
 */
function useSubResourceWrite<TVars, TData>(
  publicId: string,
  resource: string,
  mutationFn: (vars: TVars) => Promise<TData>,
  alsoInvalidate: readonly (readonly string[])[] = [],
) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn,
    onSuccess: () => {
      queryClient.invalidateQueries({
        queryKey: subResourceKey(publicId, resource),
      });
      for (const queryKey of alsoInvalidate) {
        queryClient.invalidateQueries({ queryKey });
      }
    },
  });
}

export function useEmployeeBankDetails(publicId: string) {
  return useSubResourceList<BankDetail>(publicId, "bank-details");
}

export function useAddBankDetail(publicId: string) {
  return useSubResourceWrite(
    publicId,
    "bank-details",
    async (payload: BankDetailPayload) =>
      (
        await apiClient.post<BankDetail>(
          `/employees/${publicId}/bank-details`,
          payload,
        )
      ).data,
  );
}

export function useDeleteBankDetail(publicId: string) {
  return useSubResourceWrite(publicId, "bank-details", async (id: string) => {
    await apiClient.delete(`/employees/${publicId}/bank-details/${id}`);
  });
}

/**
 * The executive compliance card counts expiring documents, so a document
 * upload or deletion refreshes it too.
 */
const COMPLIANCE_KEY = ["dashboard", "executive", "compliance"] as const;

export function useEmployeeDocuments(publicId: string) {
  return useSubResourceList<EmployeeDocument>(publicId, "documents");
}

export function useUploadEmployeeDocument(publicId: string) {
  return useSubResourceWrite(
    publicId,
    "documents",
    async (upload: DocumentUpload) => {
      const fd = new FormData();
      fd.append("file", upload.file);
      fd.append("title", upload.title);
      fd.append("type", upload.type);
      if (upload.expiry_date) fd.append("expiry_date", upload.expiry_date);
      return (
        await apiClient.post<EmployeeDocument>(
          `/employees/${publicId}/documents`,
          fd,
          { headers: { "Content-Type": "multipart/form-data" } },
        )
      ).data;
    },
    [COMPLIANCE_KEY],
  );
}

export function useDeleteEmployeeDocument(publicId: string) {
  return useSubResourceWrite(
    publicId,
    "documents",
    async (id: string) => {
      await apiClient.delete(`/employees/${publicId}/documents/${id}`);
    },
    [COMPLIANCE_KEY],
  );
}

export function useEmployeeEducation(publicId: string) {
  return useSubResourceList<EducationRecord>(publicId, "education");
}

export function useAddEducation(publicId: string) {
  return useSubResourceWrite(
    publicId,
    "education",
    async (payload: EducationPayload) =>
      (
        await apiClient.post<EducationRecord>(
          `/employees/${publicId}/education`,
          payload,
        )
      ).data,
  );
}

export function useDeleteEducation(publicId: string) {
  return useSubResourceWrite(publicId, "education", async (id: string) => {
    await apiClient.delete(`/employees/${publicId}/education/${id}`);
  });
}

export function useEmployeeEmergencyContacts(publicId: string) {
  return useSubResourceList<EmergencyContact>(publicId, "emergency-contacts");
}

export function useAddEmergencyContact(publicId: string) {
  return useSubResourceWrite(
    publicId,
    "emergency-contacts",
    async (payload: EmergencyContactPayload) =>
      (
        await apiClient.post<EmergencyContact>(
          `/employees/${publicId}/emergency-contacts`,
          payload,
        )
      ).data,
  );
}

export function useDeleteEmergencyContact(publicId: string) {
  return useSubResourceWrite(
    publicId,
    "emergency-contacts",
    async (id: string) => {
      await apiClient.delete(`/employees/${publicId}/emergency-contacts/${id}`);
    },
  );
}

// ── Status transitions (lifecycle) ──────────────────────────────────

export type EmployeeTransition =
  components["schemas"]["EmployeeTransitionResource"];
export type TransitionPayload =
  components["schemas"]["TransitionEmployeeRequest"];

export function useEmployeeTransitions(publicId: string) {
  return useSubResourceList<EmployeeTransition>(publicId, "transitions");
}

/**
 * A transition changes the employee's status, which every employee query and
 * every dashboard headcount reads, so this refreshes both trees rather than
 * only the history list.
 */
export function useTransitionEmployee(publicId: string) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (payload: TransitionPayload) =>
      (
        await apiClient.post<EmployeeTransition>(
          `/employees/${publicId}/transition`,
          payload,
        )
      ).data,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["employees"] });
      queryClient.invalidateQueries({ queryKey: ["dashboard"] });
    },
  });
}

// ── Attendance timeline ─────────────────────────────────────────────

export type AttendanceTimeline =
  operations["employee.employeeAttendanceTimeline"]["responses"][200]["content"]["application/json"];
export type AttendanceTimelineDay = AttendanceTimeline["days"][number];

export function useEmployeeAttendanceTimeline(
  publicId: string,
  range: { from: string; to: string },
) {
  return useQuery<AttendanceTimeline>({
    queryKey: [...subResourceKey(publicId, "attendance-timeline"), range],
    queryFn: async () =>
      (
        await apiClient.get<AttendanceTimeline>(
          `/employees/${publicId}/attendance/timeline`,
          { params: range },
        )
      ).data,
    enabled: !!publicId,
  });
}

/** A full `YYYY-MM-DD`, the only value worth asking the server about. */
export function isFullDate(value: string): boolean {
  return /^\d{4}-\d{2}-\d{2}$/.test(value);
}

export type PaidMonths =
  operations["employee.employeePaidMonths"]["responses"][200]["content"]["application/json"]["data"];

/**
 * The released payroll months a change dated `from` reaches for this person
 * (the same set the server records a pay difference for). Asked once a full
 * date is in the field.
 */
export function usePaidMonths(publicId: string, from: string, enabled = true) {
  return useQuery<PaidMonths>({
    queryKey: [...subResourceKey(publicId, "paid-months"), from],
    queryFn: async () =>
      (
        await apiClient.get<{ data: PaidMonths }>(
          `/employees/${publicId}/paid-months`,
          { params: { from } },
        )
      ).data.data,
    enabled: enabled && !!publicId && isFullDate(from),
    staleTime: 30_000,
  });
}
