"use client";

import { Alert } from "@/components/ui/alert";
import { useState } from "react";
import {
  reportCutNote,
  reportFieldLabel,
  reportFilterLabel,
  reportSourceLabel,
} from "@/features/reports/field-labels";
import {
  Download,
  Loader2,
  Database,
  Columns3,
  ListFilter,
  Group,
  ArrowDownUp,
  Eye,
  Save,
  Plus,
  X,
  FileSpreadsheet,
} from "lucide-react";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Skeleton } from "@/components/ui/skeleton";
import { Badge } from "@/components/ui/badge";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogFooter,
  DialogDescription,
} from "@/components/ui/dialog";
import {
  downloadReportExcel,
  useReportSources,
  useGenerateReport,
  useSaveReport,
  type ReportConfig,
  type ReportSourceKey,
  type ReportSources,
} from "@/features/reports/api";
import { useT } from "@/lib/i18n/useT";
import { useQueryFilters } from "@/lib/hooks/useQueryFilters";
import { toast } from "sonner";
import { cn } from "@/lib/utils";
import { buildCsv, centsAsAmount, saveCsv } from "@/lib/utils/csv-export";
import { usePlanFeatures } from "@/features/auth/api";
import { usePermissions } from "@/lib/hooks/usePermissions";
import { ReportFilterValue } from "@/features/reports/components/report-filter-value";
import { apiErrorMessage } from "@/lib/api/error-message";
import { ErrorState } from "@/components/shared/error-state";
import { PreviewResult } from "@/features/reports/components/preview-result";

export interface FilterRow {
  field: string;
  value: string;
}

/**
 * What two sets of settings are compared by. The server ignores the order of
 * columns, so ticking one off and on again is not a change.
 */
function settingsKey(config: ReportConfig): string {
  return JSON.stringify({ ...config, columns: config.columns?.slice().sort() });
}

export function BuilderTab() {
  const { t } = useT();
  const canSaveTemplates = usePlanFeatures().has("custom_reports");
  const {
    data: sourcesData,
    isLoading: sourcesLoading,
    isError: sourcesError,
    refetch: refetchSources,
  } = useReportSources();
  const generate = useGenerateReport();
  // Only the data source is in the address (`?source=`), so a reload or a
  // shared link opens the same one. The filter rows and the chosen columns stay
  // in component state on purpose: a filter value can be a person's name or
  // number, and personal data does not belong in an address.
  const [options, setConfig] = useState<Omit<ReportConfig, "source">>({});
  const [filters, setFilters] = useState<FilterRow[]>([]);
  const [saveOpen, setSaveOpen] = useState(false);
  // The settings the preview on screen was run with. Saving and the CSV act
  // on the screen, so they are only offered while the settings still match.
  const [previewedWith, setPreviewedWith] = useState<string | null>(null);
  const [excelBusy, setExcelBusy] = useState(false);

  const { hasPermission } = usePermissions();
  // The server refuses the payroll source without payroll.viewAll and drops
  // salary without employee.viewFinancial, so neither is offered here.
  const sources: Partial<ReportSources> = Object.fromEntries(
    Object.entries(sourcesData?.sources ?? {}).filter(
      ([key]) => key !== "payroll" || hasPermission("payroll.viewAll"),
    ),
  );
  // Until the sources load nothing is allowed, so the default holds; a source
  // the server does not offer this user falls back to it as well.
  const address = useQueryFilters(
    { source: "employees" },
    { source: Object.keys(sources) },
  );
  const config: ReportConfig = {
    ...options,
    source: address.values.source as ReportSourceKey,
  };
  const sourceMeta = sources[config.source];
  const availableFields: string[] = (sourceMeta?.fields ?? []).filter(
    (field: string) =>
      field !== "salary_cents" || hasPermission("employee.viewFinancial"),
  );
  // Filters are not columns: only these keys reach the query.
  const filterFields: string[] = sourceMeta?.filters ?? [];
  // A period is a window the server resolves and it wins over From and To, so
  // the picker never offers both: a row of one kind hides the other kind.
  // The row being changed does not count against itself.
  const offered = (row?: number) => {
    const others = filters.filter((_, i) => i !== row);
    const hasPeriod = others.some((f) => f.field === "period");
    const hasDates = others.some((f) => f.field === "from" || f.field === "to");
    return filterFields.filter(
      (f) =>
        !(
          (f === "period" && hasDates) ||
          ((f === "from" || f === "to") && hasPeriod)
        ),
    );
  };
  const selectedColumns = config.columns ?? [];

  function toggleColumn(field: string) {
    const current = selectedColumns.includes(field);
    const next = current
      ? selectedColumns.filter((f) => f !== field)
      : [...selectedColumns, field];
    setConfig((p) => ({ ...p, columns: next.length > 0 ? next : undefined }));
  }

  function selectAllColumns() {
    setConfig((p) => ({ ...p, columns: availableFields }));
  }

  function clearColumns() {
    setConfig((p) => ({ ...p, columns: undefined }));
  }

  function addFilter() {
    const field = offered()[0];
    if (!field) return;
    setFilters((p) => [...p, { field, value: "" }]);
  }

  function updateFilter(i: number, patch: Partial<FilterRow>) {
    setFilters((p) => p.map((f, idx) => (idx === i ? { ...f, ...patch } : f)));
  }

  function removeFilter(i: number) {
    setFilters((p) => p.filter((_, idx) => idx !== i));
  }

  // The Select only offers the keys of `sources`.
  function changeSource(source: string) {
    setConfig({});
    setFilters([]);
    address.set({ source });
  }

  function buildPayload(): ReportConfig {
    const payload: ReportConfig = { source: config.source };
    if (config.columns?.length) payload.columns = config.columns;
    if (config.group_by) payload.group_by = config.group_by;
    if (config.sort_by) {
      payload.sort_by = config.sort_by;
      payload.sort_dir = config.sort_dir ?? "asc";
    }
    const validFilters = filters.filter((f) => f.field && f.value);
    if (validFilters.length > 0) {
      // `year` is a number in the contract; every other filter is text.
      payload.filters = Object.fromEntries(
        validFilters.map((f) => [
          f.field,
          f.field === "year" && Number.isFinite(Number(f.value))
            ? Number(f.value)
            : f.value,
        ]),
      ) as ReportConfig["filters"];
    }
    return payload;
  }

  function handlePreview() {
    const payload = buildPayload();
    generate.mutate(payload, {
      onSuccess: () => setPreviewedWith(JSON.stringify(payload)),
      onError: (err) =>
        toast.error(apiErrorMessage(err, t("reports_page.generate_failed"))),
    });
  }

  function downloadCsv() {
    const result = generate.data;
    if (!result?.data?.length) return;
    saveCsv(
      `${result.source}-report-${new Date().toISOString().split("T")[0]}.csv`,
      // Columns read as on screen, in the reader's language, and money as
      // birr: the file had API field names and raw cents.
      buildCsv(result.data, {
        label: (key) => reportFieldLabel(t, key),
        value: centsAsAmount,
        note: reportCutNote(t, result),
      }),
    );
  }

  async function downloadExcel() {
    const result = generate.data;
    if (!result?.data?.length || previewedWith === null) return;
    setExcelBusy(true);
    try {
      await downloadReportExcel(
        { ...(JSON.parse(previewedWith) as ReportConfig), format: "xlsx" },
        `${result.source}-report-${new Date().toISOString().split("T")[0]}.xlsx`,
      );
    } catch (err) {
      toast.error(apiErrorMessage(err, t("reports_page.excel_failed")));
    } finally {
      setExcelBusy(false);
    }
  }

  const previewStale =
    Boolean(generate.data) &&
    (previewedWith === null ||
      settingsKey(JSON.parse(previewedWith)) !== settingsKey(buildPayload()));

  if (sourcesLoading) return <Skeleton className="h-96 w-full" />;
  // Without the sources the builder drew with nothing to choose from.
  if (sourcesError) return <ErrorState onRetry={() => refetchSources()} />;

  return (
    <div className="grid gap-6 lg:grid-cols-[320px_1fr]">
      {/* Configuration sidebar */}
      <div className={cn("space-y-4", generate.data && "print:hidden")}>
        <Card>
          <CardHeader className="pb-3">
            <CardTitle className="flex items-center gap-2 text-base">
              <Database className="h-4 w-4" /> {t("reports_page.data_source")}
            </CardTitle>
          </CardHeader>
          <CardContent>
            <Select value={config.source} onValueChange={changeSource}>
              <SelectTrigger aria-label={t("reports_page.data_source")}>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {Object.keys(sources).map((key) => (
                  <SelectItem key={key} value={key}>
                    {reportSourceLabel(t, key)}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            <p className="mt-2 text-xs text-muted-foreground">
              {t(
                "reports_page.available_fields_count",
                ":count available fields",
                {
                  count: availableFields.length,
                },
              )}
            </p>
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="pb-3 flex flex-row items-center justify-between">
            <CardTitle className="flex items-center gap-2 text-base">
              <Columns3 className="h-4 w-4" /> {t("reports_page.columns")}
              <Badge variant="outline" className="ml-1 text-caption">
                {selectedColumns.length || t("reports_page.all")}
              </Badge>
            </CardTitle>
            <div className="flex gap-1">
              <Button
                size="sm"
                variant="ghost"
                className="h-6 text-xs px-2"
                onClick={selectAllColumns}
              >
                {t("reports_page.all")}
              </Button>
              <Button
                size="sm"
                variant="ghost"
                className="h-6 text-xs px-2"
                onClick={clearColumns}
              >
                {t("reports_page.clear")}
              </Button>
            </div>
          </CardHeader>
          <CardContent>
            <div className="max-h-56 space-y-1 overflow-y-auto pr-1">
              {availableFields.map((field) => (
                <label
                  key={field}
                  className="flex cursor-pointer items-center gap-2 rounded px-2 py-1.5 text-sm hover:bg-muted/50"
                >
                  <input
                    type="checkbox"
                    checked={
                      selectedColumns.length === 0 ||
                      selectedColumns.includes(field)
                    }
                    onChange={() => toggleColumn(field)}
                    className="h-3.5 w-3.5 rounded"
                  />
                  <span className="text-xs">{reportFieldLabel(t, field)}</span>
                </label>
              ))}
            </div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="pb-3 flex flex-row items-center justify-between">
            <CardTitle className="flex items-center gap-2 text-base">
              <ListFilter className="h-4 w-4" /> {t("reports_page.filters")}
            </CardTitle>
            <Button
              size="sm"
              variant="ghost"
              className="h-6 px-2"
              onClick={addFilter}
              disabled={offered().length === 0}
              aria-label={t("reports_page.add_filter", "Add filter")}
            >
              <Plus className="h-3 w-3" />
            </Button>
          </CardHeader>
          <CardContent className="space-y-2">
            {filterFields.length === 0 ? (
              <p className="text-xs text-muted-foreground">
                {t(
                  "reports_page.source_not_filterable",
                  "This data source cannot be filtered.",
                )}
              </p>
            ) : filters.length === 0 ? (
              <p className="text-xs text-muted-foreground">
                {t("reports_page.no_filters")}
              </p>
            ) : (
              filters.map((f, i) => (
                <div key={i} className="flex gap-1">
                  <Select
                    value={f.field}
                    onValueChange={(v) =>
                      updateFilter(i, { field: v, value: "" })
                    }
                  >
                    <SelectTrigger
                      className="h-8 flex-1"
                      aria-label={t(
                        "reports_page.filter_field",
                        "Filter field",
                      )}
                    >
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      {offered(i).map((field) => (
                        <SelectItem key={field} value={field}>
                          {reportFilterLabel(t, field)}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                  <ReportFilterValue
                    source={config.source}
                    field={f.field}
                    value={f.value}
                    onChange={(value) => updateFilter(i, { value })}
                    label={`${t("reports_page.value")}: ${reportFilterLabel(t, f.field)}`}
                  />
                  <Button
                    size="sm"
                    variant="ghost"
                    className="h-8 w-8 p-0"
                    onClick={() => removeFilter(i)}
                    aria-label={[
                      t("reports_page.remove_filter", "Remove filter"),
                      f.field ? reportFilterLabel(t, f.field) : "",
                    ]
                      .filter(Boolean)
                      .join(": ")}
                  >
                    <X className="h-3 w-3" aria-hidden="true" />
                  </Button>
                </div>
              ))
            )}
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="pb-3">
            <CardTitle className="flex items-center gap-2 text-base">
              <Group className="h-4 w-4" /> {t("reports_page.group_by")}
            </CardTitle>
          </CardHeader>
          <CardContent>
            <Select
              value={config.group_by ?? "__none__"}
              onValueChange={(v) =>
                setConfig((p) => ({
                  ...p,
                  group_by: v === "__none__" ? undefined : v,
                }))
              }
            >
              <SelectTrigger aria-label={t("reports_page.group_by")}>
                <SelectValue placeholder={t("reports_page.no_grouping")} />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="__none__">
                  {t("reports_page.no_grouping")}
                </SelectItem>
                {availableFields.map((field) => (
                  <SelectItem key={field} value={field}>
                    {reportFieldLabel(t, field)}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="pb-3">
            <CardTitle className="flex items-center gap-2 text-base">
              <ArrowDownUp className="h-4 w-4" /> {t("reports_page.sort")}
            </CardTitle>
          </CardHeader>
          <CardContent className="space-y-2">
            <Select
              value={config.sort_by ?? "__none__"}
              onValueChange={(v) =>
                setConfig((p) => ({
                  ...p,
                  sort_by: v === "__none__" ? undefined : v,
                }))
              }
            >
              <SelectTrigger aria-label={t("reports_page.sort")}>
                <SelectValue placeholder={t("reports_page.no_sorting")} />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="__none__">
                  {t("reports_page.no_sorting")}
                </SelectItem>
                {availableFields.map((field) => (
                  <SelectItem key={field} value={field}>
                    {reportFieldLabel(t, field)}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            {config.sort_by && (
              <Select
                value={config.sort_dir ?? "asc"}
                onValueChange={(v) =>
                  setConfig((p) => ({ ...p, sort_dir: v as "asc" | "desc" }))
                }
              >
                <SelectTrigger
                  aria-label={t(
                    "reports_page.sort_direction",
                    "Sort direction",
                  )}
                >
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="asc">
                    {t("reports_page.ascending")}
                  </SelectItem>
                  <SelectItem value="desc">
                    {t("reports_page.descending")}
                  </SelectItem>
                </SelectContent>
              </Select>
            )}
          </CardContent>
        </Card>

        <div className="flex flex-col gap-2">
          <Button onClick={handlePreview} disabled={generate.isPending}>
            {generate.isPending ? (
              <Loader2 className="mr-2 h-4 w-4 animate-spin" />
            ) : (
              <Eye className="mr-2 h-4 w-4" />
            )}
            {t("reports_page.run_preview")}
          </Button>
          {generate.data && (
            <>
              <Button
                variant="outline"
                onClick={downloadCsv}
                disabled={previewStale}
              >
                <Download className="mr-2 h-4 w-4" />{" "}
                {t("reports_page.download_csv")}
              </Button>
              <Button
                variant="outline"
                onClick={downloadExcel}
                disabled={previewStale || excelBusy}
              >
                <FileSpreadsheet className="mr-2 h-4 w-4" />{" "}
                {t("reports_page.download_excel")}
              </Button>
              {canSaveTemplates && (
                <Button
                  variant="outline"
                  onClick={() => setSaveOpen(true)}
                  disabled={previewStale}
                >
                  <Save className="mr-2 h-4 w-4" />{" "}
                  {t("reports_page.save_as_template")}
                </Button>
              )}
            </>
          )}
        </div>
      </div>

      {/* Preview area */}
      <div>
        {!generate.data && !generate.isPending && (
          <Card>
            <CardContent className="p-12 text-center text-muted-foreground">
              <FileSpreadsheet className="mx-auto h-12 w-12 opacity-30" />
              <p className="mt-4 text-sm">
                {t("reports_page.configure_hint")}{" "}
                <span className="font-semibold">
                  {t("reports_page.run_preview")}
                </span>
              </p>
            </CardContent>
          </Card>
        )}

        {/* The run's progress and result, as one short line. It stays mounted
            so changed text is announced, and it never holds the rows. A failed
            run raises a toast, which is announced already. */}
        <p role="status" className="sr-only">
          {generate.isPending
            ? t("reports_page.generating")
            : generate.data
              ? t("reports_page.generated_count", "Generated :count records", {
                  count: generate.data.total,
                })
              : ""}
        </p>

        {generate.isPending && (
          <Card>
            <CardContent className="p-12 text-center">
              <Loader2 className="mx-auto h-10 w-10 animate-spin text-primary" />
              <p className="mt-3 text-sm text-muted-foreground">
                {t("reports_page.generating")}
              </p>
            </CardContent>
          </Card>
        )}

        {generate.data && previewStale && (
          <Alert variant="warning" role="status" className="mb-4 print:hidden">
            {t(
              "reports_page.preview_stale",
              "The settings have changed since this preview. Run the preview again before saving or downloading.",
            )}
          </Alert>
        )}

        {generate.data && (
          <PreviewResult
            result={generate.data}
            config={previewedWith ? JSON.parse(previewedWith) : undefined}
          />
        )}
      </div>

      <SaveReportDialog
        open={saveOpen}
        onClose={() => setSaveOpen(false)}
        config={buildPayload()}
      />
    </div>
  );
}

export function SaveReportDialog({
  open,
  onClose,
  config,
}: {
  open: boolean;
  onClose: () => void;
  config: ReportConfig;
}) {
  const { t } = useT();
  const [name, setName] = useState("");
  const save = useSaveReport();

  function handleSave() {
    if (!name.trim()) return;
    save.mutate(
      { name: name.trim(), config },
      {
        onSuccess: () => {
          toast.success(t("reports_page.template_saved"));
          setName("");
          onClose();
        },
        onError: (err) =>
          toast.error(
            apiErrorMessage(err, t("reports_page.save_template_failed")),
          ),
      },
    );
  }

  return (
    <Dialog open={open} onOpenChange={onClose}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{t("reports_page.save_report_template")}</DialogTitle>
          <DialogDescription>
            {t("reports_page.save_template_desc")}
          </DialogDescription>
        </DialogHeader>
        <div className="space-y-3">
          <div>
            <Label htmlFor="report-template-name">
              {t("reports_page.template_name")}
            </Label>
            <Input
              id="report-template-name"
              value={name}
              onChange={(e) => setName(e.target.value)}
              placeholder={t("reports_page.template_name_placeholder")}
              className="mt-1"
              autoFocus
            />
          </div>
          <div className="rounded-lg border bg-muted/30 p-3">
            <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
              {t("reports_page.configuration")}
            </p>
            <div className="mt-2 space-y-1 text-xs">
              <p>
                <span className="text-muted-foreground">
                  {t("reports_page.source")}:
                </span>{" "}
                <span>{reportSourceLabel(t, config.source)}</span>
              </p>
              {config.columns && (
                <p>
                  <span className="text-muted-foreground">
                    {t("reports_page.columns")}:
                  </span>{" "}
                  {config.columns.length}
                </p>
              )}
              {config.filters && (
                <p>
                  <span className="text-muted-foreground">
                    {t("reports_page.filters")}:
                  </span>{" "}
                  {Object.keys(config.filters).length}
                </p>
              )}
              {config.group_by && (
                <p>
                  <span className="text-muted-foreground">
                    {t("reports_page.group_by")}:
                  </span>{" "}
                  <span>{reportFieldLabel(t, config.group_by)}</span>
                </p>
              )}
              {config.sort_by && (
                <p>
                  <span className="text-muted-foreground">
                    {t("reports_page.sort")}:
                  </span>{" "}
                  <span>
                    {reportFieldLabel(t, config.sort_by)},{" "}
                    {config.sort_dir === "desc"
                      ? t("reports_page.descending")
                      : t("reports_page.ascending")}
                  </span>
                </p>
              )}
            </div>
          </div>
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>
            {t("common.cancel")}
          </Button>
          <Button
            onClick={handleSave}
            disabled={save.isPending || !name.trim()}
          >
            {save.isPending && (
              <Loader2 className="mr-2 h-4 w-4 animate-spin" />
            )}
            {t("reports_page.save_template")}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

// ── QUICK REPORTS TAB ──────────────────────────────────────────
