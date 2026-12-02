"use client";

import { Alert } from "@/components/ui/alert";
import { useState } from "react";
import Link from "next/link";
import { AddEmployeeMenu } from "@/features/employees/components/add-employee-menu";
import {
  Plus,
  Users,
  Download,
  FileSpreadsheet,
  Upload,
  Loader2,
  FileSignature,
  CalendarClock,
  ClipboardCheck,
  UsersRound,
} from "lucide-react";
import { useMutation } from "@tanstack/react-query";
import type {
  ColumnDef,
  SortingState,
  VisibilityState,
} from "@tanstack/react-table";
import { Button } from "@/components/ui/button";
import { PrintAction } from "@/components/shared/print-action";
import { PrintScope } from "@/components/shared/print-scope";
import { EmployeeAvatar } from "@/components/shared/employee-avatar";
import { PageActions } from "@/components/shared/page-actions";
import { RoleGate } from "@/components/shared/role-gate";
import { SearchInput } from "@/components/shared/search-input";
import { StatusBadge } from "@/components/shared/status-badge";
import { EmptyState } from "@/components/shared/empty-state";
import { SavedViewsMenu } from "@/components/shared/saved-views-menu";
import { FilterBar } from "@/components/shared/filter-bar";
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { DataTable } from "@/components/patterns/DataTable";
import { ArchivedBulkBar } from "@/features/employees/components/archived-bulk-bar";
import { BulkActionsBar } from "@/features/employees/components/bulk-actions-bar";
import { BulkResultDialog } from "@/features/employees/components/bulk-result-dialog";
import { SignInBadge } from "@/features/employees/components/sign-in-badge";
import { HeadcountCharts } from "@/features/employees/components/headcount-charts";
import {
  exportEmployees,
  fetchMatchingEmployeeIds,
  type BulkUpdateRun,
  fetchEmployeeImportTemplate,
  useEmployees,
} from "@/features/employees/api";
import {
  buildCompleteWorkbook,
  COMPLETE_FILE,
  TooManyToComplete,
} from "@/features/employees/complete-workbook";
import { employeeTemplateText } from "@/features/employees/components/import-column-guide";
import { MAX_PEOPLE } from "@/features/onboarding/v2/parse-people";
import { saveBlob, saveCsv } from "@/lib/utils/csv-export";
import { XLSX_MIME } from "@/features/onboarding/v2/xlsx-grid";
import {
  branchesApi,
  departmentsApi,
  positionsApi,
} from "@/features/organization/api";
import { useQueryFilters } from "@/lib/hooks/useQueryFilters";
import { usePageWithinRange } from "@/components/shared/pagination-controls";
import { useQueryPage } from "@/lib/hooks/useQueryPage";
import { usePermissions } from "@/lib/hooks/usePermissions";
import { useDateFormatters } from "@/lib/hooks/useTenantTimezone";
import { toast } from "sonner";
import { useT } from "@/lib/i18n/useT";
import { useLocalStorage } from "@/lib/hooks/useLocalStorage";
import { useSavedViews } from "@/lib/hooks/useSavedViews";
import type { Employee } from "@/features/employees/types";
import { apiErrorMessage } from "@/lib/api/error-message";

interface EmployeesViewState {
  search: string;
  sort?: string;
  columnVisibility: VisibilityState;
  // Views saved before 2026-10-22 have none of these, and read as "all".
  status?: string;
  department?: string;
  branch?: string;
  position?: string;
}

/** `EmployeeStatus`, in the order a person moves through them. */
const STATUSES = [
  "hired",
  "probation",
  "confirmed",
  "suspended",
  "resigned",
  "terminated",
  "retired",
] as const;

/**
 * The Archived view is one more choice of the status filter, set apart from
 * the statuses because an archived person has none shown: they were taken out
 * of the list, not moved through it. It is sent as `filter[archived]=1`.
 */
const ARCHIVED = "archived";

/** The columns the API sorts by (`EmployeeController::index`). */
const SORTS = ["name", "employee_code", "status"].flatMap((s) => [s, `-${s}`]);

/**
 * Search, filters and sort live in the address, so a reload keeps them and a
 * filtered list can be sent to a colleague (FRONTEND_REDESIGN_PLAN.md,
 * Phase 4). `all` is the empty choice of each filter.
 */
const FILTER_DEFAULTS = {
  q: "",
  status: "all",
  department: "all",
  branch: "all",
  position: "all",
  review: "",
  missing: "",
  sort: "name",
};

/** The record gaps a Next Steps row opens the list for (`EmployeeGaps`). */
const MISSING = [
  "tin",
  "bank",
  "emergency_contact",
  "phone",
  "department",
  "position",
  "gender",
  "sign_in",
] as const;

function parseSort(sort?: string): SortingState {
  if (!sort) return [];
  const desc = sort.startsWith("-");
  return [{ id: desc ? sort.slice(1) : sort, desc }];
}

export default function EmployeesPage() {
  const { t } = useT();
  const { can } = usePermissions();
  const { formatDate } = useDateFormatters();
  const filters = useQueryFilters(FILTER_DEFAULTS, {
    status: ["all", ...STATUSES, ARCHIVED],
    review: ["", "1"],
    missing: ["", ...MISSING],
    sort: SORTS,
  });
  const search = filters.values.q;
  // Seeing who was archived is the permission to restore them. Someone who
  // opens a link to the view without it sees the ordinary list.
  const archivedView =
    filters.values.status === ARCHIVED && can.deleteEmployees;
  const status = archivedView
    ? ARCHIVED
    : filters.values.status === ARCHIVED
      ? "all"
      : filters.values.status;
  const department = filters.values.department;
  const branch = filters.values.branch;
  const sort = filters.values.sort;
  const [page, setPage] = useQueryPage();
  // The "check nationality" list: people the 2026-10-14 backfill could not
  // confirm as Ethiopian from their free-text nationality.
  const reviewOnly = filters.values.review === "1";
  // The "records to fix" list: current staff with one gap in their record.
  const missing = filters.values.missing;
  const { data: departments } = departmentsApi.useList();
  const { data: branches } = branchesApi.useList();
  const { data: positions } = positionsApi.useList();
  // A position the address names that the organisation does not have (a
  // stale link, a deleted position) is "all", for the request and the
  // dropdown alike. Until the list has loaded the address is taken as it is.
  const position =
    filters.values.position !== "all" &&
    positions?.data &&
    !positions.data.some((p) => p.public_id === filters.values.position)
      ? "all"
      : filters.values.position;

  /** Any change of search, filter or sort starts again at page 1. */
  function setFilters(patch: Partial<typeof FILTER_DEFAULTS>) {
    filters.set(patch);
    setPage(1);
  }
  const { data: reviewData } = useEmployees({
    per_page: 1,
    nationalityReview: true,
  });
  const reviewCount = reviewData?.meta.total ?? 0;
  const sorting = parseSort(sort);
  // Bumped after a bulk action succeeds to remount DataTable and clear its
  // (internally-managed) row selection — column visibility survives the
  // remount because it's now lifted to this page (see below), not internal.
  const [selectionResetKey, setSelectionResetKey] = useState(0);
  // The people the list names. Changing any of these remounts the table too, so
  // a ticked row, or "select all matching", cannot outlive the filter it was
  // made under. Sort and page do not change who matches, so they are left out.
  const selectionFilterKey = JSON.stringify([
    search,
    status,
    department,
    branch,
    position,
    reviewOnly,
    missing,
  ]);
  // What a bulk update did to each person it did not simply change. Held here,
  // not in the bar, because clearing the selection removes the bar.
  const [bulkResult, setBulkResult] = useState<BulkUpdateRun | null>(null);
  // Same key DataTable would use internally, so existing persisted
  // visibility carries over now that saved views need to read/apply it.
  const [columnVisibility, setColumnVisibility] =
    useLocalStorage<VisibilityState>("datatable:employees:visibility", {});
  const {
    views,
    save: saveView,
    remove: removeView,
  } = useSavedViews<EmployeesViewState>("datatable:employees:views");

  const isFiltered =
    search !== "" ||
    reviewOnly ||
    missing !== "" ||
    status !== "all" ||
    department !== "all" ||
    branch !== "all" ||
    position !== "all";

  const listFilters = {
    nationalityReview: reviewOnly,
    missing: missing || undefined,
    status: status === "all" || archivedView ? undefined : status,
    archived: archivedView || undefined,
    departmentId: department === "all" ? undefined : department,
    branchId: branch === "all" ? undefined : branch,
    positionId: position === "all" ? undefined : position,
  };

  function applyView(state: EmployeesViewState) {
    setFilters({
      q: state.search,
      sort: state.sort ?? "name",
      status: state.status ?? "all",
      department: state.department ?? "all",
      branch: state.branch ?? "all",
      position: state.position ?? "all",
    });
    setColumnVisibility(state.columnVisibility);
  }

  const { data, isLoading, isError, refetch } = useEmployees({
    page,
    search,
    per_page: 25,
    sort,
    ...listFilters,
  });
  // The empty state replaces the table's own pager, so a page past the end
  // (a stale ?page=5) is stepped back here; until the list is fetched again
  // it reads as loading, not as "no employees yet".
  const pastEnd = usePageWithinRange(data?.meta, setPage);

  // It sent only the search, so a list filtered to one department exported
  // every department.
  const exportCsv = useMutation({
    mutationFn: () => exportEmployees({ search, sort, ...listFilters }),
    onSuccess: (data) => {
      saveCsv(
        `employees-${new Date().toISOString().split("T")[0]}.csv`,
        data.csv,
      );
      toast.success(
        t("employees.exported", "Exported :count employees", {
          count: data.count,
        }),
      );
    },
    onError: (err) =>
      toast.error(
        apiErrorMessage(err, t("employees.export_failed", "Export failed")),
      ),
  });

  // The people the list is showing, as a workbook to fill in and bring back
  // under Import. One file takes at most MAX_PEOPLE, so a longer list is
  // asked to be narrowed and nothing is built from part of it.
  const total = data?.meta.total ?? 0;
  const downloadToComplete = useMutation({
    mutationFn: async () => {
      if (total > MAX_PEOPLE) throw new TooManyToComplete(total);
      const [exported, spec] = await Promise.all([
        exportEmployees({ search, sort, ...listFilters }),
        fetchEmployeeImportTemplate(),
      ]);
      const workbook = await buildCompleteWorkbook(
        exported,
        spec,
        employeeTemplateText(t),
      );
      saveBlob(COMPLETE_FILE, new Blob([workbook], { type: XLSX_MIME }));
    },
    onSuccess: () =>
      toast.success(
        t(
          "employees.complete_downloaded",
          "Saved. Fill in the blanks, then bring the file back under Import and choose Complete people who are already here.",
        ),
      ),
    onError: (err) =>
      toast.error(
        err instanceof TooManyToComplete
          ? t(
              "employees.complete_too_many",
              "This list has :count people and one file takes at most :max. Narrow the list with a filter, then download again.",
              { count: err.count, max: err.max },
            )
          : apiErrorMessage(
              err,
              t("employees.complete_failed", "Could not build the workbook"),
            ),
      ),
  });

  const columns: ColumnDef<Employee, unknown>[] = [
    {
      accessorKey: "name",
      header: t("common.name", "Employee"),
      cell: ({ row }) => {
        const employee = row.original;

        const who = (
          <>
            <EmployeeAvatar
              name={employee.name}
              photoThumbUrl={employee.photo_thumb_url}
              photoUrl={employee.photo_url}
              className="h-8 w-8"
              fallbackClassName="bg-primary-soft text-xs font-semibold text-primary-on-soft"
            />
            <div>
              <p
                className={
                  archivedView
                    ? "text-sm font-medium text-foreground"
                    : "text-sm font-medium text-foreground hover:text-primary hover:underline"
                }
              >
                {employee.name}
              </p>
              <p className="text-xs text-muted-foreground">{employee.email}</p>
              {!archivedView &&
                (employee.sign_in === "none" ||
                  employee.sign_in === "invited") && (
                  <div className="mt-1">
                    <SignInBadge
                      state={employee.sign_in}
                      status={employee.status}
                    />
                  </div>
                )}
            </div>
          </>
        );

        // An archived person has no page: the detail route serves the people
        // who are here, so their name is text, not a link.
        return archivedView ? (
          <div className="flex items-center gap-3">{who}</div>
        ) : (
          <Link
            href={`/employees/${employee.public_id}`}
            className="flex items-center gap-3"
          >
            {who}
          </Link>
        );
      },
    },
    {
      accessorKey: "employee_code",
      header: t("employee.code", "Code"),
      meta: { hideBelow: "md" },
      cell: ({ getValue }) => (
        <span className="whitespace-nowrap rounded bg-muted px-2 py-0.5 font-mono text-xs text-muted-foreground">
          {getValue<string | null>() ?? "—"}
        </span>
      ),
    },
    {
      id: "department",
      header: t("common.department", "Department"),
      meta: { hideBelow: "sm" },
      enableSorting: false,
      cell: ({ row }) => (
        <span className="text-sm text-muted-foreground">
          {row.original.department?.name ?? "—"}
        </span>
      ),
    },
    {
      id: "position",
      header: t("common.position", "Position"),
      // From xl: at 1024px with the sidebar open, Position pushed Status
      // (the column a list of people is scanned for) off the right edge.
      meta: { hideBelow: "xl" },
      enableSorting: false,
      cell: ({ row }) => (
        <span className="text-sm text-muted-foreground">
          {row.original.position?.title ?? "—"}
        </span>
      ),
    },
    {
      accessorKey: "status",
      header: t("common.status", "Status"),
      cell: ({ getValue }) => <StatusBadge status={getValue<string>()} />,
    },
    ...(archivedView
      ? [
          {
            id: "archived_at",
            header: t("employees.archive.col_archived", "Archived"),
            enableSorting: false,
            cell: ({ row }) => (
              <span className="whitespace-nowrap text-sm text-muted-foreground">
                {row.original.archived_at
                  ? formatDate(row.original.archived_at)
                  : "—"}
              </span>
            ),
          } satisfies ColumnDef<Employee, unknown>,
        ]
      : []),
  ];

  // The same flag the sidebar shows this page under (`employee.create`). It
  // gated on `minRole="hr_admin"`, so a custom role holding the permission
  // was offered the link and then shown "Access Denied".
  return (
    <RoleGate anyPermission={["manageEmployees"]}>
      <div className="space-y-6">
        <PageActions
          actions={
            <>
              <AddEmployeeMenu />
              <PrintAction />
              <Button
                variant="outline"
                size="icon"
                onClick={() => exportCsv.mutate()}
                disabled={exportCsv.isPending || archivedView}
                title={t("common.export", "Export")}
                aria-label={t("common.export", "Export")}
              >
                {exportCsv.isPending ? (
                  <Loader2 className="h-4 w-4 animate-spin" />
                ) : (
                  <Download className="h-4 w-4" />
                )}
              </Button>
              <Button
                variant="outline"
                size="icon"
                onClick={() => downloadToComplete.mutate()}
                disabled={downloadToComplete.isPending || archivedView}
                title={t("employees.complete_download", "Download to complete")}
                aria-label={t(
                  "employees.complete_download",
                  "Download to complete",
                )}
              >
                {downloadToComplete.isPending ? (
                  <Loader2 className="h-4 w-4 animate-spin" />
                ) : (
                  <FileSpreadsheet className="h-4 w-4" />
                )}
              </Button>
              <Button
                variant="outline"
                size="icon"
                asChild
                title={t("common.import", "Import")}
                aria-label={t("common.import", "Import")}
              >
                <Link href="/employees/import">
                  <Upload className="h-4 w-4" />
                </Link>
              </Button>
              <Button
                variant="outline"
                size="icon"
                asChild
                title={t("duplicates.title", "Possible duplicates")}
                aria-label={t("duplicates.title", "Possible duplicates")}
              >
                <Link href="/employees/duplicates">
                  <UsersRound className="h-4 w-4" />
                </Link>
              </Button>
              <Button
                variant="outline"
                size="icon"
                asChild
                title={t("letters.hr_title")}
                aria-label={t("letters.hr_title")}
              >
                <Link href="/employees/letters">
                  <FileSignature className="h-4 w-4" />
                </Link>
              </Button>
              <Button
                variant="outline"
                size="icon"
                asChild
                title={t("nav.exit_clearances", "Exit clearances")}
                aria-label={t("nav.exit_clearances", "Exit clearances")}
              >
                <Link href="/employees/exit-clearances">
                  <ClipboardCheck className="h-4 w-4" />
                </Link>
              </Button>
              <Button
                variant="outline"
                size="icon"
                asChild
                title={t("nav.contracts_ending", "Contracts ending")}
                aria-label={t("nav.contracts_ending", "Contracts ending")}
              >
                <Link href="/employees/contracts">
                  <CalendarClock className="h-4 w-4" />
                </Link>
              </Button>
            </>
          }
        />

        <PrintScope
          items={[
            { label: t("common.search", "Search"), value: search },
            {
              label: t("common.status", "Status"),
              value:
                status === "all"
                  ? ""
                  : archivedView
                    ? t("employees.filter_archived", "Archived")
                    : t(`status.${status}`, status),
            },
            {
              label: t("common.department", "Department"),
              value:
                department === "all"
                  ? ""
                  : (departments?.data?.find((d) => d.public_id === department)
                      ?.name ?? ""),
            },
            {
              label: t("org.field.branch", "Branch"),
              value:
                branch === "all"
                  ? ""
                  : (branches?.data?.find((b) => b.public_id === branch)
                      ?.name ?? ""),
            },
            {
              label: t("common.position", "Position"),
              value:
                position === "all"
                  ? ""
                  : (positions?.data?.find((p) => p.public_id === position)
                      ?.title ?? ""),
            },
          ]}
        />

        <HeadcountCharts />

        {(reviewCount > 0 || reviewOnly) && (
          <Alert variant="warning" className="no-print">
            <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
              <p>
                {t("employees.nationality_review_banner", undefined, {
                  count: reviewCount,
                })}
              </p>
              <Button
                size="sm"
                variant="outline"
                onClick={() => setFilters({ review: reviewOnly ? "" : "1" })}
              >
                {reviewOnly
                  ? t("employees.nationality_review_show_all")
                  : t("employees.nationality_review_show")}
              </Button>
            </div>
          </Alert>
        )}

        {missing !== "" && (
          <Alert variant="info" className="no-print">
            <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
              <p>
                {missing === "sign_in"
                  ? t("employees.missing_banner_sign_in")
                  : t("employees.missing_banner", undefined, {
                      gap: t(`employees.missing.${missing}`),
                    })}
              </p>
              <Button
                size="sm"
                variant="outline"
                onClick={() => setFilters({ missing: "" })}
              >
                {t("employees.missing_show_all")}
              </Button>
            </div>
          </Alert>
        )}

        <FilterBar
          activeCount={filters.activeCount - (sort !== "name" ? 1 : 0)}
          onClear={() => {
            // Clearing the filters keeps the sort; it is not a filter.
            setFilters({ ...FILTER_DEFAULTS, sort });
          }}
        >
          <div className="w-full sm:max-w-xs">
            <SearchInput
              value={search}
              onChange={(v) => setFilters({ q: v })}
              placeholder={t(
                "employees.search_placeholder",
                "Search by name, email, or code...",
              )}
            />
          </div>
          <Select
            value={status}
            onValueChange={(v) => setFilters({ status: v })}
          >
            <SelectTrigger
              className="w-full sm:w-44"
              aria-label={t("common.status", "Status")}
            >
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">
                {t("employees.filter_all_statuses", "All statuses")}
              </SelectItem>
              {STATUSES.map((s) => (
                <SelectItem key={s} value={s}>
                  {t(`status.${s}`, s)}
                </SelectItem>
              ))}
              {can.deleteEmployees && (
                <SelectGroup className="mt-1 border-t border-border pt-1">
                  <SelectItem value={ARCHIVED}>
                    {t("employees.filter_archived", "Archived")}
                  </SelectItem>
                </SelectGroup>
              )}
            </SelectContent>
          </Select>
          <Select
            value={department}
            onValueChange={(v) => setFilters({ department: v })}
          >
            <SelectTrigger
              className="w-full sm:w-48"
              aria-label={t("common.department", "Department")}
            >
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">
                {t("employees.filter_all_departments", "All departments")}
              </SelectItem>
              {departments?.data?.map((d) => (
                <SelectItem key={d.public_id} value={d.public_id}>
                  {d.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          <Select
            value={branch}
            onValueChange={(v) => setFilters({ branch: v })}
          >
            <SelectTrigger
              className="w-full sm:w-44"
              aria-label={t("org.field.branch", "Branch")}
            >
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">
                {t("employees.filter_all_branches", "All branches")}
              </SelectItem>
              {branches?.data?.map((b) => (
                <SelectItem key={b.public_id} value={b.public_id}>
                  {b.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          <Select
            value={position}
            onValueChange={(v) => setFilters({ position: v })}
          >
            <SelectTrigger
              className="w-full sm:w-48"
              aria-label={t("common.position", "Position")}
            >
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">
                {t("employees.filter_all_positions", "All positions")}
              </SelectItem>
              {positions?.data?.map((p) => (
                <SelectItem key={p.public_id} value={p.public_id}>
                  {p.title}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </FilterBar>

        <DataTable
          key={`${selectionResetKey}-${archivedView ? "archived" : "live"}-${selectionFilterKey}`}
          tableId="employees"
          columns={columns}
          data={data?.data ?? []}
          meta={data?.meta}
          getRowId={(row) => row.public_id}
          isLoading={isLoading || pastEnd}
          isError={isError}
          onRetry={() => refetch()}
          sorting={sorting}
          onSortingChange={(next) => {
            const first = next[0];
            setFilters({
              sort: first ? `${first.desc ? "-" : ""}${first.id}` : "name",
            });
          }}
          columnVisibility={columnVisibility}
          onColumnVisibilityChange={setColumnVisibility}
          onPageChange={setPage}
          toolbarStart={
            data?.meta && (
              <p className="text-sm text-muted-foreground">
                {t("employees.total_count", ":count employees", {
                  count: data.meta.total,
                })}
              </p>
            )
          }
          toolbarExtra={
            <SavedViewsMenu
              views={views}
              onApply={applyView}
              onSave={(name) =>
                saveView(name, {
                  search,
                  sort,
                  columnVisibility,
                  status,
                  department,
                  branch,
                  position,
                })
              }
              onDelete={removeView}
            />
          }
          selectable
          bulkActions={(selectedIds) =>
            archivedView ? (
              <ArchivedBulkBar
                selectedIds={selectedIds}
                onComplete={() => setSelectionResetKey((k) => k + 1)}
              />
            ) : (
              <BulkActionsBar
                selectedIds={selectedIds}
                people={data?.data ?? []}
                totalMatching={total}
                fetchAllMatching={() =>
                  fetchMatchingEmployeeIds({ search, ...listFilters })
                }
                onComplete={(result) => {
                  setSelectionResetKey((k) => k + 1);
                  if (result) setBulkResult(result);
                }}
              />
            )
          }
          // No `getExportRow`: the table's own "Export CSV" downloads only the
          // 25 rows on screen, beside the header's Export that downloads every
          // employee matching the search. Two buttons, one of them silently
          // partial, is how an HR export ends up 25 rows long.
          emptyState={
            <EmptyState
              icon={Users}
              title={
                archivedView
                  ? t("employees.archive.empty_title", "Nobody is archived")
                  : t("employees.none_found", "No employees found")
              }
              description={
                archivedView
                  ? t(
                      "employees.archive.empty_desc",
                      "People you archive appear here, and can be restored.",
                    )
                  : isFiltered
                    ? t(
                        "employees.try_different_filters",
                        "Try a different search or clear the filters",
                      )
                    : t(
                        "employees.add_first",
                        "Add your first employee to get started",
                      )
              }
              action={
                !isFiltered ? (
                  <Button asChild>
                    <Link href="/employees/new">
                      <Plus className="mr-2 h-4 w-4" />
                      {t("employees.add", "Add Employee")}
                    </Link>
                  </Button>
                ) : undefined
              }
            />
          }
        />
        {bulkResult && (
          <BulkResultDialog
            result={bulkResult}
            onClose={() => setBulkResult(null)}
          />
        )}
      </div>
    </RoleGate>
  );
}
