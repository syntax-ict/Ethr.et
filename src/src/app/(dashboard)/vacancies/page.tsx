"use client";

import { useEffect, useMemo, useState } from "react";
import { focusFirstInvalid } from "@/lib/forms/focus-first-invalid";
import {
  Briefcase,
  CalendarClock,
  ExternalLink,
  Globe,
  Loader2,
  Mail,
  MapPin,
  Pencil,
  Plus,
  Trash2,
  Users,
} from "lucide-react";
import { toast } from "sonner";
import { useT } from "@/lib/i18n/useT";
import { useDateFormatters } from "@/lib/hooks/useTenantTimezone";
import { usePermissions } from "@/lib/hooks/usePermissions";
import { RadioGroup, RadioGroupItem } from "@/components/ui/radio-group";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { StatusBadge } from "@/components/shared/status-badge";
import { Card, CardContent } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { DualCalendarDateInput } from "@/components/shared/dual-calendar-date-input";
import { Label } from "@/components/ui/label";
import { FormField } from "@/components/patterns/FormField";
import { Textarea } from "@/components/ui/textarea";
import { Skeleton } from "@/components/ui/skeleton";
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
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { PageActions } from "@/components/shared/page-actions";
import { EmptyState } from "@/components/shared/empty-state";
import { ConfirmDialog } from "@/components/shared/confirm-dialog";
import { branchesApi, departmentsApi } from "@/features/organization/api";
import {
  EMPLOYMENT_TYPES,
  useCreateVacancy,
  useDeleteVacancy,
  useUpdateVacancy,
  useVacancies,
  type EmploymentType,
  type Vacancy,
  type VacancyPayload,
  type VacancyStatus,
  type VacancyVisibility,
} from "@/features/vacancies/api";
import { apiErrorMessage } from "@/lib/api/error-message";
import { ErrorState } from "@/components/shared/error-state";
import { ApplicantsPanel } from "@/features/recruitment/components/applicants-panel";
import { useQueryFilters } from "@/lib/hooks/useQueryFilters";
import { useLeaveGuard } from "@/lib/hooks/useLeaveGuard";

const NONE = "__none__";

type Filter = "open" | "draft" | "closed";

interface FormState {
  title: string;
  employment_type: EmploymentType;
  description: string;
  requirements: string;
  location: string;
  positions: string;
  visibility: VacancyVisibility;
  status: VacancyStatus;
  closes_on: string;
  apply_email: string;
  apply_url: string;
  department_id: string;
  branch_id: string;
}

const EMPTY_FORM: FormState = {
  title: "",
  employment_type: "full_time",
  description: "",
  requirements: "",
  location: "",
  positions: "1",
  visibility: "internal",
  status: "open",
  closes_on: "",
  apply_email: "",
  apply_url: "",
  department_id: NONE,
  branch_id: NONE,
};

/**
 * Open positions. Employees see what is advertised now - a place to look for
 * the next role inside the organisation before it is filled from outside.
 * Whoever holds `vacancy.manage` posts, edits, closes and reopens them, and
 * chooses which also appear on the organisation's public website.
 */
export default function VacanciesPage() {
  const { t } = useT();
  const { formatDate } = useDateFormatters();
  const { can } = usePermissions();
  const { data, isLoading, isError, refetch } = useVacancies();
  const updateVacancy = useUpdateVacancy();
  const deleteVacancy = useDeleteVacancy();

  const queryFilters = useQueryFilters(
    { status: "open" },
    { status: ["open", "draft", "closed"] },
  );
  const filter = queryFilters.values.status as Filter;
  const [editing, setEditing] = useState<Vacancy | null>(null);
  const [formOpen, setFormOpen] = useState(false);
  const [viewing, setViewing] = useState<Vacancy | null>(null);
  const [pendingDelete, setPendingDelete] = useState<Vacancy | null>(null);
  const [recruiting, setRecruiting] = useState<Vacancy | null>(null);

  const vacancies = useMemo(() => data ?? [], [data]);
  const counts = useMemo(
    () => ({
      open: vacancies.filter((v) => v.status === "open").length,
      draft: vacancies.filter((v) => v.status === "draft").length,
      closed: vacancies.filter((v) => v.status === "closed").length,
    }),
    [vacancies],
  );
  const shown = can.manageVacancies
    ? vacancies.filter((v) => v.status === filter)
    : vacancies;

  function setStatus(v: Vacancy, status: VacancyStatus) {
    updateVacancy.mutate(
      { publicId: v.public_id, payload: { status } },
      {
        onSuccess: () =>
          toast.success(
            status === "closed"
              ? t("vacancies.closed_toast", "Vacancy closed")
              : t("vacancies.opened_toast", "Vacancy is open"),
          ),
        onError: (err) =>
          toast.error(
            apiErrorMessage(
              err,
              t("vacancies.save_failed", "Failed to save vacancy"),
            ),
          ),
      },
    );
  }

  function remove(v: Vacancy) {
    deleteVacancy.mutate(v.public_id, {
      onSuccess: () => {
        setPendingDelete(null);
        toast.success(t("vacancies.deleted", "Vacancy deleted"));
      },
      onError: (err) =>
        toast.error(
          apiErrorMessage(
            err,
            t("vacancies.delete_failed", "Failed to delete vacancy"),
          ),
        ),
    });
  }

  const filters: Array<{ value: Filter; label: string }> = [
    { value: "open", label: t("vacancies.status_open", "Open") },
    { value: "draft", label: t("vacancies.status_draft", "Draft") },
    { value: "closed", label: t("vacancies.status_closed", "Closed") },
  ];

  return (
    <div className="space-y-6">
      <PageActions
        actions={
          can.manageVacancies && (
            <Button
              onClick={() => {
                setEditing(null);
                setFormOpen(true);
              }}
            >
              <Plus className="mr-2 h-4 w-4" />
              {t("vacancies.new", "Post vacancy")}
            </Button>
          )
        }
      />

      {can.manageVacancies && (
        <RadioGroup
          variant="segmented"
          aria-label={t("nav.vacancies", "Vacancies")}
          value={filter}
          onValueChange={(next) => {
            const option = filters.find((f) => f.value === next);
            if (option) queryFilters.set({ status: option.value });
          }}
        >
          {filters.map((f) => (
            <RadioGroupItem key={f.value} value={f.value}>
              {f.label}
              <span className="ml-1.5 tabular-nums text-xs text-muted-foreground">
                {counts[f.value]}
              </span>
            </RadioGroupItem>
          ))}
        </RadioGroup>
      )}

      {isLoading ? (
        <div className="grid gap-3 md:grid-cols-2">
          {Array.from({ length: 4 }).map((_, i) => (
            <Skeleton key={i} className="h-32" />
          ))}
        </div>
      ) : isError ? (
        <ErrorState onRetry={() => refetch()} />
      ) : shown.length === 0 ? (
        <EmptyState
          icon={Briefcase}
          title={t("vacancies.empty_title", "No open positions")}
          description={
            can.manageVacancies
              ? t(
                  "vacancies.empty_manage",
                  "Post a vacancy so employees - and, if you choose, applicants - can see it.",
                )
              : t(
                  "vacancies.empty_desc",
                  "When a position opens, it appears here first.",
                )
          }
        />
      ) : (
        <div className="grid gap-3 md:grid-cols-2">
          {shown.map((v) => (
            <Card
              key={v.public_id}
              className="transition-shadow hover:shadow-sm"
            >
              <CardContent className="flex h-full flex-col p-4">
                <button
                  type="button"
                  onClick={() => setViewing(v)}
                  className="text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring rounded-sm"
                >
                  <div className="flex flex-wrap items-center gap-2">
                    <h3 className="text-sm font-semibold text-foreground">
                      {v.title}
                    </h3>
                    {can.manageVacancies && (
                      <StatusBadge
                        status={v.status}
                        domain="vacancy"
                        label={t(`vacancies.status_${v.status}`, v.status)}
                        dot={false}
                        capitalize={false}
                        className="text-caption font-semibold"
                      />
                    )}
                    {can.manageVacancies && v.visibility === "public" && (
                      <Badge variant="outline" className="gap-1 text-caption">
                        <Globe className="h-3 w-3" aria-hidden="true" />
                        {t("vacancies.visibility_public", "On website")}
                      </Badge>
                    )}
                  </div>
                  <p className="mt-1 text-xs text-muted-foreground">
                    {[
                      t(
                        `vacancies.type_${v.employment_type}`,
                        v.employment_type,
                      ),
                      v.department?.name,
                      v.location ?? v.branch?.name,
                    ]
                      .filter(Boolean)
                      .join(" · ")}
                  </p>
                  <p className="mt-2 line-clamp-2 text-sm text-muted-foreground">
                    {v.description}
                  </p>
                </button>
                <div className="mt-auto flex flex-wrap items-center justify-between gap-2 pt-3">
                  <p className="flex items-center gap-1 text-xs text-muted-foreground">
                    <CalendarClock className="h-3.5 w-3.5" aria-hidden="true" />
                    {v.closes_on
                      ? t("vacancies.closes_on", "Closes :date", {
                          date: formatDate(v.closes_on),
                        })
                      : t("vacancies.open_until_filled", "Open until filled")}
                  </p>
                  {(can.manageVacancies || can.manageRecruitment) && (
                    <div className="flex flex-wrap gap-1">
                      {can.manageRecruitment && (
                        <Button
                          variant="ghost"
                          size="sm"
                          onClick={() => setRecruiting(v)}
                        >
                          <Users className="mr-1 h-4 w-4" aria-hidden="true" />
                          {t("recruitment.applicants", "Applicants")}
                        </Button>
                      )}
                      {can.manageVacancies &&
                        (v.status === "open" ? (
                          <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => setStatus(v, "closed")}
                          >
                            {t("vacancies.close", "Close")}
                          </Button>
                        ) : (
                          <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => setStatus(v, "open")}
                          >
                            {v.status === "draft"
                              ? t("vacancies.publish", "Publish")
                              : t("vacancies.reopen", "Reopen")}
                          </Button>
                        ))}
                      {can.manageVacancies && (
                        <>
                          <Button
                            variant="ghost"
                            size="sm"
                            aria-label={t("common.edit", "Edit")}
                            onClick={() => {
                              setEditing(v);
                              setFormOpen(true);
                            }}
                          >
                            <Pencil className="h-4 w-4 text-muted-foreground" />
                          </Button>
                          <Button
                            variant="ghost"
                            size="sm"
                            aria-label={t("common.delete", "Delete")}
                            onClick={() => setPendingDelete(v)}
                          >
                            <Trash2 className="h-4 w-4 text-muted-foreground" />
                          </Button>
                        </>
                      )}
                    </div>
                  )}
                </div>
              </CardContent>
            </Card>
          ))}
        </div>
      )}

      <VacancyDetail vacancy={viewing} onClose={() => setViewing(null)} />

      <ApplicantsPanel
        vacancy={recruiting}
        onClose={() => setRecruiting(null)}
      />

      {formOpen && (
        <VacancyForm
          vacancy={editing}
          onClose={() => {
            setFormOpen(false);
            setEditing(null);
          }}
        />
      )}

      <ConfirmDialog
        open={pendingDelete !== null}
        onOpenChange={(open) => {
          if (!open) setPendingDelete(null);
        }}
        title={t("vacancies.confirm_delete_title", "Delete vacancy?")}
        description={t(
          "vacancies.confirm_delete_desc",
          "It disappears for employees and from your public website. Close it instead to keep a record.",
        )}
        confirmLabel={t("common.delete", "Delete")}
        variant="destructive"
        loading={deleteVacancy.isPending}
        onConfirm={() => pendingDelete && remove(pendingDelete)}
      />
    </div>
  );
}

function VacancyDetail({
  vacancy,
  onClose,
}: {
  vacancy: Vacancy | null;
  onClose: () => void;
}) {
  const { t } = useT();
  const { formatDate } = useDateFormatters();

  return (
    <Dialog open={vacancy !== null} onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-lg">
        {vacancy && (
          <>
            <DialogHeader>
              <DialogTitle>{vacancy.title}</DialogTitle>
              <DialogDescription>
                {[
                  t(
                    `vacancies.type_${vacancy.employment_type}`,
                    vacancy.employment_type,
                  ),
                  vacancy.department?.name,
                ]
                  .filter(Boolean)
                  .join(" · ")}
              </DialogDescription>
            </DialogHeader>
            <div className="space-y-4 text-sm">
              <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                {(vacancy.location || vacancy.branch) && (
                  <span className="inline-flex items-center gap-1">
                    <MapPin className="h-3.5 w-3.5" aria-hidden="true" />
                    {vacancy.location ?? vacancy.branch?.name}
                  </span>
                )}
                <span className="inline-flex items-center gap-1">
                  <Users className="h-3.5 w-3.5" aria-hidden="true" />
                  {t("vacancies.positions_count", ":count position(s)", {
                    count: vacancy.positions,
                  })}
                </span>
                <span className="inline-flex items-center gap-1">
                  <CalendarClock className="h-3.5 w-3.5" aria-hidden="true" />
                  {vacancy.closes_on
                    ? t("vacancies.closes_on", "Closes :date", {
                        date: formatDate(vacancy.closes_on),
                      })
                    : t("vacancies.open_until_filled", "Open until filled")}
                </span>
              </div>
              <p className="whitespace-pre-line">{vacancy.description}</p>
              {vacancy.requirements && (
                <div>
                  <h3 className="mb-1 font-semibold">
                    {t("vacancies.requirements", "Requirements")}
                  </h3>
                  <p className="whitespace-pre-line text-muted-foreground">
                    {vacancy.requirements}
                  </p>
                </div>
              )}
              {(vacancy.apply_url || vacancy.apply_email) && (
                <div className="flex flex-wrap gap-2 border-t pt-4">
                  {vacancy.apply_url && (
                    <Button asChild size="sm">
                      <a
                        href={vacancy.apply_url}
                        target="_blank"
                        rel="noopener noreferrer nofollow"
                      >
                        <ExternalLink className="mr-2 h-3.5 w-3.5" />
                        {t("vacancies.apply_online", "Apply online")}
                      </a>
                    </Button>
                  )}
                  {vacancy.apply_email && (
                    <Button asChild size="sm" variant="outline">
                      <a
                        href={`mailto:${vacancy.apply_email}?subject=${encodeURIComponent(vacancy.title)}`}
                      >
                        <Mail className="mr-2 h-3.5 w-3.5" />
                        {t("vacancies.apply_email", "Apply by e-mail")}
                      </a>
                    </Button>
                  )}
                </div>
              )}
            </div>
          </>
        )}
      </DialogContent>
    </Dialog>
  );
}

function fromVacancy(v: Vacancy): FormState {
  return {
    title: v.title,
    employment_type: v.employment_type as EmploymentType,
    description: v.description,
    requirements: v.requirements ?? "",
    location: v.location ?? "",
    positions: String(v.positions),
    visibility: v.visibility as VacancyVisibility,
    status: v.status as VacancyStatus,
    closes_on: v.closes_on ?? "",
    apply_email: v.apply_email ?? "",
    apply_url: v.apply_url ?? "",
    department_id: v.department?.public_id ?? NONE,
    branch_id: v.branch?.public_id ?? NONE,
  };
}

/** The fields that show a server error, in the order the form draws them. */
const FIELD_ORDER = [
  { key: "title", id: "vacancy-title" },
  { key: "department_id", id: "vacancy-department" },
  { key: "branch_id", id: "vacancy-branch" },
  { key: "description", id: "vacancy-description" },
  { key: "positions", id: "vacancy-positions" },
  { key: "closes_on", id: "vacancy-closes" },
  { key: "apply_email", id: "vacancy-apply-email" },
  { key: "apply_url", id: "vacancy-apply-url" },
] as const;

function VacancyForm({
  vacancy,
  onClose,
}: {
  vacancy: Vacancy | null;
  onClose: () => void;
}) {
  const { t } = useT();
  const createVacancy = useCreateVacancy();
  const updateVacancy = useUpdateVacancy();
  const { data: departments } = departmentsApi.useList();
  const { data: branches } = branchesApi.useList();
  const [form, setForm] = useState<FormState>(
    vacancy ? fromVacancy(vacancy) : EMPTY_FORM,
  );
  const [errors, setErrors] = useState<Record<string, string>>({});
  const pending = createVacancy.isPending || updateVacancy.isPending;
  const [opened] = useState(() => JSON.stringify(form));
  const dirty = JSON.stringify(form) !== opened;
  const { askDiscard, confirmDialog } = useLeaveGuard(dirty);

  /** Every way of closing without saving: the X, Escape, outside, Cancel. */
  async function requestClose() {
    if (!dirty || (await askDiscard())) onClose();
  }

  // After a refused save the first refused field, in form order, takes focus.
  // An effect keyed on `errors` runs once they are rendered; a field the form
  // does not show is skipped, and none at all leaves focus where it is.
  useEffect(() => {
    focusFirstInvalid(
      FIELD_ORDER.filter((field) => errors[field.key]).map((f) => f.id),
    );
  }, [errors]);

  function set<K extends keyof FormState>(key: K, value: FormState[K]) {
    setForm((prev) => ({ ...prev, [key]: value }));
  }

  const blank = (v: string) => (v.trim() === "" ? null : v.trim());

  function submit() {
    setErrors({});
    const payload: VacancyPayload = {
      title: form.title.trim(),
      employment_type: form.employment_type,
      description: form.description.trim(),
      requirements: blank(form.requirements),
      location: blank(form.location),
      positions: Math.max(1, Number.parseInt(form.positions, 10) || 1),
      visibility: form.visibility,
      status: form.status,
      closes_on: blank(form.closes_on),
      apply_email: blank(form.apply_email),
      apply_url: blank(form.apply_url),
      department_id: form.department_id === NONE ? null : form.department_id,
      branch_id: form.branch_id === NONE ? null : form.branch_id,
    };
    const options = {
      onSuccess: () => {
        toast.success(t("vacancies.saved", "Vacancy saved"));
        onClose();
      },
      onError: (error: unknown) => {
        const fieldErrors = (
          error as {
            response?: { data?: { errors?: Record<string, string[]> } };
          }
        ).response?.data?.errors;
        if (fieldErrors) {
          setErrors(
            Object.fromEntries(
              Object.entries(fieldErrors).map(([k, v]) => [k, v[0] ?? ""]),
            ),
          );
        }
        toast.error(t("vacancies.save_failed", "Failed to save vacancy"));
      },
    };

    if (vacancy) {
      updateVacancy.mutate({ publicId: vacancy.public_id, payload }, options);
    } else {
      createVacancy.mutate(payload, options);
    }
  }

  return (
    <Dialog open onOpenChange={(open) => !open && void requestClose()}>
      <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>
            {vacancy
              ? t("vacancies.edit", "Edit vacancy")
              : t("vacancies.new", "Post vacancy")}
          </DialogTitle>
        </DialogHeader>
        <form
          onSubmit={(e) => {
            e.preventDefault();
            submit();
          }}
          className="space-y-4"
        >
          <FormField
            id="vacancy-title"
            label={t("common.title", "Title")}
            error={errors.title}
          >
            <Input
              value={form.title}
              maxLength={150}
              required
              onChange={(e) => set("title", e.target.value)}
            />
          </FormField>

          <div className="grid gap-4 sm:grid-cols-3">
            <FormField
              id="vacancy-type"
              label={t("vacancies.employment_type", "Employment type")}
            >
              {(c) => (
                <Select
                  value={form.employment_type}
                  onValueChange={(v) =>
                    set("employment_type", v as EmploymentType)
                  }
                >
                  <SelectTrigger {...c}>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {EMPLOYMENT_TYPES.map((type) => (
                      <SelectItem key={type} value={type}>
                        {t(`vacancies.type_${type}`, type)}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              )}
            </FormField>
            <FormField
              id="vacancy-department"
              label={t("common.department", "Department")}
              error={errors.department_id}
            >
              {(c) => (
                <Select
                  value={form.department_id}
                  onValueChange={(v) => set("department_id", v)}
                >
                  <SelectTrigger {...c}>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value={NONE}>
                      {t("vacancies.any", "Not specified")}
                    </SelectItem>
                    {departments?.data.map((d) => (
                      <SelectItem key={d.public_id} value={d.public_id}>
                        {d.name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              )}
            </FormField>
            <FormField
              id="vacancy-branch"
              label={t("common.branch", "Branch")}
              error={errors.branch_id}
            >
              {(c) => (
                <Select
                  value={form.branch_id}
                  onValueChange={(v) => set("branch_id", v)}
                >
                  <SelectTrigger {...c}>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value={NONE}>
                      {t("vacancies.any", "Not specified")}
                    </SelectItem>
                    {branches?.data.map((b) => (
                      <SelectItem key={b.public_id} value={b.public_id}>
                        {b.name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              )}
            </FormField>
          </div>

          <FormField
            id="vacancy-description"
            label={t("vacancies.role_description", "About the role")}
            error={errors.description}
          >
            <Textarea
              value={form.description}
              maxLength={5000}
              required
              rows={5}
              onChange={(e) => set("description", e.target.value)}
            />
          </FormField>
          <div>
            <Label htmlFor="vacancy-requirements">
              {t("vacancies.requirements", "Requirements")}
            </Label>
            <Textarea
              id="vacancy-requirements"
              value={form.requirements}
              maxLength={5000}
              rows={3}
              onChange={(e) => set("requirements", e.target.value)}
              className="mt-1"
            />
          </div>

          <div className="grid gap-4 sm:grid-cols-3">
            <FormField
              id="vacancy-location"
              label={t("vacancies.location", "Location")}
            >
              <Input
                value={form.location}
                maxLength={120}
                onChange={(e) => set("location", e.target.value)}
              />
            </FormField>
            <FormField
              id="vacancy-positions"
              label={t("vacancies.positions", "Positions")}
              error={errors.positions}
            >
              <Input
                type="number"
                min={1}
                max={999}
                value={form.positions}
                onChange={(e) => set("positions", e.target.value)}
              />
            </FormField>
            <FormField
              id="vacancy-closes"
              label={t("vacancies.closes_label", "Applications close")}
              error={errors.closes_on}
            >
              <DualCalendarDateInput
                value={form.closes_on}
                onChange={(iso) => set("closes_on", iso)}
              />
            </FormField>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <FormField
              id="vacancy-apply-email"
              label={t("vacancies.apply_email_label", "Apply by e-mail to")}
              error={errors.apply_email}
            >
              <Input
                type="email"
                value={form.apply_email}
                onChange={(e) => set("apply_email", e.target.value)}
              />
            </FormField>
            <FormField
              id="vacancy-apply-url"
              label={t(
                "vacancies.apply_url_label",
                "Or apply online at (https)",
              )}
              error={errors.apply_url}
            >
              <Input
                type="url"
                inputMode="url"
                pattern="https://.*"
                value={form.apply_url}
                onChange={(e) => set("apply_url", e.target.value)}
              />
            </FormField>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <Label htmlFor="vacancy-visibility">
                {t("vacancies.visibility", "Who can see it")}
              </Label>
              <Select
                value={form.visibility}
                onValueChange={(v) => set("visibility", v as VacancyVisibility)}
              >
                <SelectTrigger id="vacancy-visibility" className="mt-1">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="internal">
                    {t("vacancies.visibility_internal_long", "Employees only")}
                  </SelectItem>
                  <SelectItem value="public">
                    {t(
                      "vacancies.visibility_public_long",
                      "Employees and the organisation's public website",
                    )}
                  </SelectItem>
                </SelectContent>
              </Select>
              {form.visibility === "public" && (
                <p className="mt-1 text-xs text-muted-foreground">
                  {t(
                    "vacancies.visibility_public_hint",
                    "Anyone can read it under Open positions on your public website while it is open.",
                  )}
                </p>
              )}
            </div>
            <div>
              <Label htmlFor="vacancy-status">
                {t("common.status", "Status")}
              </Label>
              <Select
                value={form.status}
                onValueChange={(v) => set("status", v as VacancyStatus)}
              >
                <SelectTrigger id="vacancy-status" className="mt-1">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="draft">
                    {t("vacancies.status_draft", "Draft")}
                  </SelectItem>
                  <SelectItem value="open">
                    {t("vacancies.status_open", "Open")}
                  </SelectItem>
                  <SelectItem value="closed">
                    {t("vacancies.status_closed", "Closed")}
                  </SelectItem>
                </SelectContent>
              </Select>
            </div>
          </div>

          <DialogFooter>
            <Button
              type="button"
              variant="outline"
              onClick={() => void requestClose()}
            >
              {t("common.cancel", "Cancel")}
            </Button>
            <Button type="submit" disabled={pending}>
              {pending && <Loader2 className="mr-2 h-4 w-4 animate-spin" />}
              {t("vacancies.save", "Save vacancy")}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
      {confirmDialog}
    </Dialog>
  );
}
