"use client";

import {
  NationalityStatusSelect,
  useNationalityStatusLabel,
} from "@/features/employees/components/nationality-status-select";
import { useEffect, useState } from "react";
import Link from "next/link";
import {
  Fingerprint,
  Mail,
  Phone,
  Calendar,
  Building2,
  Briefcase,
  Pencil,
  Save,
  X,
  Loader2,
} from "lucide-react";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { PhoneInput } from "@/components/shared/phone-input";
import {
  AddressForm,
  EMPTY_ADDRESS,
  addressFromRecord,
  addressToPayload,
  useFormatAddress,
  type AddressFields,
} from "@/components/shared/address-fields";
import { Label } from "@/components/ui/label";
import { Skeleton } from "@/components/ui/skeleton";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { useEntityTitle } from "@/components/layouts/page-actions-slot";
import { StatusBadge } from "@/components/shared/status-badge";
import { CurrencyDisplay } from "@/components/shared/currency-display";
import { useEmployee, useUpdateEmployee } from "@/features/employees/api";
import { EmployeeHistoryTab } from "@/features/employees/components/employee-history-tab";
import { DisciplinaryCasesTab } from "@/features/employees/components/disciplinary-cases-tab";
import { ContractsTab } from "@/features/employees/components/contracts-tab";
import { RetirementTab } from "@/features/employees/components/retirement-tab";
import { ExitClearanceTab } from "@/features/offboarding/components/exit-clearance-tab";
import { EducationTab } from "@/features/employees/components/education-tab";
import { DocumentsTab } from "@/features/employees/components/documents-tab";
import { BankDetailsTab } from "@/features/employees/components/bank-details-tab";
import { EmergencyContactsTab } from "@/features/employees/components/emergency-contacts-tab";
import { AttendanceTimelineTab } from "@/features/employees/components/attendance-timeline-tab";
import { LifecycleTab } from "@/features/employees/components/lifecycle-tab";
import { InfoRow } from "@/features/employees/components/info-row";
import { useRouteId } from "@/lib/hooks/useRouteId";
import { useLeaveGuard } from "@/lib/hooks/useLeaveGuard";
import { useT } from "@/lib/i18n/useT";
import { useGenderLabel } from "@/lib/options/gender";
import { useDateFormatters } from "@/lib/hooks/useTenantTimezone";
import { useQueryTab } from "@/lib/hooks/useQueryTab";
import { toast } from "sonner";
import { apiErrorMessage } from "@/lib/api/error-message";
import { fieldErrors, type FieldErrors } from "@/lib/errors";
import { focusFirstInvalid } from "@/lib/forms/focus-first-invalid";
import { AttendanceModeCard } from "@/features/employees/components/attendance-mode-card";
import { IdentitiesCard } from "@/features/employees/components/identities-card";
import { KioskPinCard } from "@/features/employees/components/kiosk-pin-card";
import { InviteToEthrButton } from "@/features/employees/components/invite-to-ethr-button";
import { IssueActivationCodeButton } from "@/features/employees/components/issue-activation-code-button";
import { EnrolOnDevicesButton } from "@/features/devices/components/enrol-on-devices-button";
import { usePermissions } from "@/lib/hooks/usePermissions";
import { useEmployeeOptions } from "@/features/attendance/api";
import { costCentersApi, teamsApi } from "@/features/organization/api";
import { RelationPicker } from "@/features/employees/components/relation-picker";
import { FrameworkExceptionField } from "@/features/employees/components/framework-exception-field";
import { ErrorState } from "@/components/shared/error-state";
import { EmployeeAvatar } from "@/components/shared/employee-avatar";
import { PrintAction } from "@/components/shared/print-action";
import { usePrintTitle } from "@/components/layouts/print-title";
import { formatPhone } from "@/lib/phone";
import { HowItWorks } from "@/components/patterns/SettingRow";

/** A 404 means the record is gone; anything else means the request failed. */
/** The error line `FormField` draws, for the inline edit's own labelled inputs. */
function EditError({ id, message }: { id: string; message?: string }) {
  if (!message) return null;
  return (
    <p
      id={id}
      role="alert"
      className="mt-1.5 text-xs font-medium text-destructive"
    >
      {message}
    </p>
  );
}

function isNotFound(error: unknown): boolean {
  return (
    (error as { response?: { status?: number } } | null)?.response?.status ===
    404
  );
}

const EMPLOYEE_TABS = [
  "info",
  "employment",
  "documents",
  "bank",
  "emergency",
  "education",
  "lifecycle",
  "contracts",
  "history",
  "discipline",
  "retirement",
  "exit",
  "attendance",
] as const;

/** Resigned, terminated or retired: the statuses with an exit clearance. */
const LEAVING_STATUSES = ["resigned", "terminated", "retired"];

/** The edit fields that show a server error, in the order they are drawn. */
const EDIT_FIELDS = [
  { key: "name", id: "edit-name" },
  { key: "email", id: "edit-email" },
  { key: "phone", id: "edit-phone" },
] as const;

export function EmployeeDetail({ routeId }: { routeId: string }) {
  // `?tab=attendance` is how search opens this record on its attendance.
  const [tab, setTab] = useQueryTab(EMPLOYEE_TABS, "info");
  const id = useRouteId(routeId) ?? "";
  const { t } = useT();
  const genderText = useGenderLabel();
  const { formatDate } = useDateFormatters();
  const {
    data: employee,
    isLoading,
    isError,
    error,
    refetch,
  } = useEmployee(id);
  const nationalityLabel = useNationalityStatusLabel();
  useEntityTitle(employee?.name);
  // The paper is named for the person, not for the page.
  usePrintTitle(
    employee
      ? [employee.name, employee.employee_code].filter(Boolean).join(" · ")
      : null,
  );
  const canManageAttendance =
    usePermissions().hasPermission("attendance.manage");
  const [editing, setEditing] = useState(false);
  const updateEmployee = useUpdateEmployee(id);
  // Options load only once editing starts.
  const { data: employeeOptions } = useEmployeeOptions({ enabled: editing });
  const { data: teams } = teamsApi.useList();
  const { data: costCenters } = costCentersApi.useList();
  const [editForm, setEditForm] = useState<Record<string, string>>({});
  const [editAddress, setEditAddress] = useState<AddressFields>(EMPTY_ADDRESS);
  // Present only for someone who may update the employee (the server leaves
  // both fields out for everyone else, and for a record loaded in part).
  const frameworkVisible = employee?.outside_employment_framework !== undefined;
  const [editOutside, setEditOutside] = useState(false);
  const [editFrameworkNote, setEditFrameworkNote] = useState("");
  const formatAddress = useFormatAddress();
  // What the server refused in the three fields that show an error line, by
  // field name. Empty for a refusal that names none of them.
  const [editErrors, setEditErrors] = useState<FieldErrors>({});
  // What the edit opened with, to tell a change from a form only looked at.
  const [editBaseline, setEditBaseline] = useState("");
  const editDirty =
    editing &&
    JSON.stringify([editForm, editAddress, editOutside, editFrameworkNote]) !==
      editBaseline;
  const { askDiscard, confirmDialog } = useLeaveGuard(editDirty);

  async function cancelEdit() {
    if (!editDirty || (await askDiscard())) setEditing(false);
  }

  // After a refused save the first refused field takes focus. The effect runs
  // once the error lines have rendered, so the control is marked invalid.
  useEffect(() => {
    focusFirstInvalid(
      EDIT_FIELDS.filter((f) => editErrors[f.key]).map((f) => f.id),
    );
  }, [editErrors]);

  function startEdit() {
    if (!employee) return;
    setEditErrors({});
    const address = addressFromRecord(employee);
    const outside = employee.outside_employment_framework === true;
    const note = employee.employment_framework_note ?? "";
    setEditAddress(address);
    setEditOutside(outside);
    setEditFrameworkNote(note);
    const form = {
      name: employee.name ?? "",
      email: employee.email ?? "",
      phone: employee.phone ?? "",
      // The id terminals know the person by; a change goes to the branch's
      // devices that take commands (DeviceCommandQueue).
      badge_number: employee.badge_number ?? "",
      // Decides pension coverage; saving it clears a "check nationality" flag.
      nationality_status: employee.nationality_status ?? "ethiopian",
      // Settable nowhere else: no screen assigned a supervisor, team or cost
      // centre, so the reporting chart was flat (audit N73). Empty clears it.
      supervisor_id: employee.supervisor?.public_id ?? "",
      team_id: employee.team?.public_id ?? "",
      cost_center_id: employee.cost_center?.public_id ?? "",
    };
    setEditForm(form);
    setEditBaseline(JSON.stringify([form, address, outside, note]));
    setEditing(true);
    // The form lives on the Info tab; from any other tab Edit appeared to
    // do nothing (FRONTEND_REDESIGN_PLAN.md, employee detail).
    setTab("info");
  }

  // The fields come only to someone who may update the employee, and are sent
  // only when they changed: a support session is refused the whole request
  // that names them, so an operator fixing a phone number must not carry them.
  function exemptionChanges() {
    if (!employee || !frameworkVisible) return {};
    const note = editOutside ? editFrameworkNote.trim() || null : null;
    const changed =
      editOutside !== (employee.outside_employment_framework === true) ||
      note !== (employee.employment_framework_note ?? null);
    return changed
      ? {
          outside_employment_framework: editOutside,
          employment_framework_note: note,
        }
      : {};
  }

  function handleSave() {
    setEditErrors({});
    updateEmployee.mutate(
      {
        ...editForm,
        ...addressToPayload(editAddress),
        ...exemptionChanges(),
      },
      {
        onSuccess: () => {
          toast.success(t("employee.detail.updated", "Employee updated"));
          setEditing(false);
        },
        // The server's reason, so a badge already taken says so.
        onError: (err) => {
          setEditErrors(fieldErrors(err));
          toast.error(
            apiErrorMessage(
              err,
              t("employee.detail.update_failed", "Failed to update employee"),
            ),
          );
        },
      },
    );
  }

  if (!id || isLoading) {
    return (
      <div className="space-y-6">
        <Skeleton className="h-8 w-48" />
        <div className="grid gap-6 md:grid-cols-2">
          <Skeleton className="h-64" />
          <Skeleton className="h-64" />
        </div>
      </div>
    );
  }

  // Every failure used to read "Employee not found", which sent people to
  // look for a record that was there all along.
  if (isError && !isNotFound(error)) {
    return <ErrorState onRetry={() => refetch()} />;
  }

  if (!employee) {
    return (
      <div className="flex flex-col items-center justify-center py-20">
        <p className="text-lg font-medium text-foreground">
          {t("employee.detail.not_found", "Employee not found")}
        </p>
        <Button variant="outline" className="mt-4" asChild>
          <Link href="/employees">
            {t("employee.detail.back_to_list", "Back to list")}
          </Link>
        </Button>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div className="flex items-center gap-4">
          {/* The shared avatar shows the employee's photo; this drew initials
              by hand, so a photo uploaded on the profile never appeared. */}
          <EmployeeAvatar
            name={employee.name}
            photoThumbUrl={employee.photo_thumb_url}
            photoUrl={employee.photo_url}
            className="h-14 w-14 shrink-0 ring-1 ring-border"
            fallbackClassName="bg-primary-soft text-lg font-semibold text-primary-on-soft"
          />
          <div>
            <h1 className="text-title text-foreground">{employee.name}</h1>
            <p className="text-sm text-muted-foreground">
              {employee.employee_code}
            </p>
          </div>
        </div>
        <div className="flex items-center gap-2">
          <StatusBadge status={employee.status} />
          {!editing && (
            <InviteToEthrButton
              employeeId={employee.public_id}
              email={employee.email}
            />
          )}
          {!editing && (
            <IssueActivationCodeButton
              employeeId={employee.public_id}
              employeeName={employee.name}
              email={employee.email}
              phone={employee.phone}
            />
          )}
          {!editing && <EnrolOnDevicesButton employeeId={employee.public_id} />}
          {!editing && <PrintAction size="sm" />}
          {!editing && (
            <Button variant="outline" size="sm" onClick={startEdit}>
              <Pencil className="mr-2 h-3 w-3" />
              {t("common.edit", "Edit")}
            </Button>
          )}
        </div>
      </div>

      <Tabs value={tab} onValueChange={setTab} className="w-full">
        <TabsList variant="underline">
          <TabsTrigger value="info">
            {t("employee.detail.tab.info", "Information")}
          </TabsTrigger>
          <TabsTrigger value="employment">
            {t("employee.detail.tab.employment", "Employment")}
          </TabsTrigger>
          <TabsTrigger value="documents">
            {t("employee.detail.tab.documents", "Documents")}
          </TabsTrigger>
          <TabsTrigger value="bank">
            {t("employee.detail.tab.bank", "Bank Details")}
          </TabsTrigger>
          <TabsTrigger value="emergency">
            {t("employee.detail.tab.emergency", "Emergency Contacts")}
          </TabsTrigger>
          <TabsTrigger value="education">
            {t("employee.detail.tab.education", "Education")}
          </TabsTrigger>
          <TabsTrigger value="lifecycle">
            {t("employee.detail.tab.lifecycle", "Lifecycle")}
          </TabsTrigger>
          <TabsTrigger value="contracts">
            {t("employee.detail.tab.contracts", "Contracts")}
          </TabsTrigger>
          <TabsTrigger value="history">
            {t("employee.detail.tab.history", "History")}
          </TabsTrigger>
          <TabsTrigger value="discipline">
            {t("employee.detail.tab.discipline", "Discipline")}
          </TabsTrigger>
          <TabsTrigger value="retirement">
            {t("employee.detail.tab.retirement", "Retirement")}
          </TabsTrigger>
          {LEAVING_STATUSES.includes(employee.status ?? "") && (
            <TabsTrigger value="exit">
              {t("employee.detail.tab.exit", "Exit clearance")}
            </TabsTrigger>
          )}
          <TabsTrigger value="attendance">
            {t("employee.detail.tab.attendance", "Attendance")}
          </TabsTrigger>
        </TabsList>

        <TabsContent value="info" className="mt-4">
          <div className="grid gap-6 md:grid-cols-2">
            <Card>
              <CardHeader className="flex flex-row items-center justify-between pb-2">
                <CardTitle className="text-base">
                  {t("employee.detail.personal_info", "Personal Information")}
                </CardTitle>
                {editing && (
                  <div className="flex gap-1">
                    <Button
                      size="sm"
                      variant="ghost"
                      onClick={cancelEdit}
                      aria-label={t("common.cancel", "Cancel")}
                    >
                      <X className="h-3 w-3" aria-hidden="true" />
                    </Button>
                    <Button
                      size="sm"
                      onClick={handleSave}
                      disabled={updateEmployee.isPending}
                    >
                      {updateEmployee.isPending ? (
                        <Loader2 className="h-3 w-3 animate-spin" />
                      ) : (
                        <Save className="mr-1 h-3 w-3" />
                      )}
                      {t("common.save", "Save")}
                    </Button>
                  </div>
                )}
              </CardHeader>
              <CardContent className="space-y-4">
                {editing ? (
                  <>
                    <div>
                      <Label htmlFor="edit-name">
                        {t("common.name", "Name")}
                      </Label>
                      <Input
                        id="edit-name"
                        value={editForm.name}
                        onChange={(e) =>
                          setEditForm((p) => ({ ...p, name: e.target.value }))
                        }
                        aria-invalid={editErrors.name ? true : undefined}
                        aria-describedby={
                          editErrors.name ? "edit-name-error" : undefined
                        }
                        className="mt-1"
                      />
                      <EditError
                        id="edit-name-error"
                        message={editErrors.name}
                      />
                    </div>
                    <div>
                      <Label htmlFor="edit-email">
                        {t("common.email", "Email")}
                      </Label>
                      <Input
                        id="edit-email"
                        type="email"
                        value={editForm.email}
                        onChange={(e) =>
                          setEditForm((p) => ({ ...p, email: e.target.value }))
                        }
                        aria-invalid={editErrors.email ? true : undefined}
                        aria-describedby={
                          editErrors.email ? "edit-email-error" : undefined
                        }
                        className="mt-1"
                      />
                      <EditError
                        id="edit-email-error"
                        message={editErrors.email}
                      />
                    </div>
                    <div>
                      <Label htmlFor="edit-phone">
                        {t("common.phone", "Phone")}
                      </Label>
                      <PhoneInput
                        id="edit-phone"
                        international
                        value={editForm.phone}
                        onChange={(v) =>
                          setEditForm((p) => ({ ...p, phone: v }))
                        }
                        aria-invalid={editErrors.phone ? true : undefined}
                        aria-describedby={
                          editErrors.phone ? "edit-phone-error" : undefined
                        }
                        className="mt-1"
                      />
                      <EditError
                        id="edit-phone-error"
                        message={editErrors.phone}
                      />
                    </div>
                    <div>
                      <Label htmlFor="edit-badge">
                        {t("employee.badge_number")}
                      </Label>
                      <Input
                        id="edit-badge"
                        value={editForm.badge_number}
                        maxLength={32}
                        onChange={(e) =>
                          setEditForm((p) => ({
                            ...p,
                            badge_number: e.target.value,
                          }))
                        }
                        className="mt-1 font-mono"
                      />
                      <p className="mt-1 text-xs text-muted-foreground">
                        {t("employee.badge_number_hint")}
                      </p>
                      <HowItWorks className="mt-1">
                        {t("employee.badge_number_details")}
                      </HowItWorks>
                    </div>
                    <div>
                      <Label htmlFor="edit-nationality-status">
                        {t("employee.nationality_status")}
                      </Label>
                      <NationalityStatusSelect
                        id="edit-nationality-status"
                        value={editForm.nationality_status}
                        onChange={(v) =>
                          setEditForm((p) => ({ ...p, nationality_status: v }))
                        }
                      />
                      <p className="mt-1 text-xs text-muted-foreground">
                        {t("employee.nationality_status_hint")}
                      </p>
                      <HowItWorks className="mt-1">
                        {t("employee.nationality_status_details")}
                      </HowItWorks>
                    </div>
                    <fieldset className="space-y-3">
                      <legend className="text-sm font-medium">
                        {t("address.title", "Address")}
                      </legend>
                      <AddressForm
                        idPrefix="edit-address"
                        value={editAddress}
                        onChange={setEditAddress}
                      />
                    </fieldset>
                    <RelationPicker
                      id="edit-supervisor"
                      label={t("employee.supervisor", "Supervisor")}
                      value={editForm.supervisor_id}
                      options={(employeeOptions ?? [])
                        .filter((e) => e.public_id !== employee.public_id)
                        .map((e) => ({ value: e.public_id, label: e.name }))}
                      onChange={(v) =>
                        setEditForm((p) => ({ ...p, supervisor_id: v }))
                      }
                    />
                    <RelationPicker
                      id="edit-team"
                      label={t("employee.team", "Team")}
                      value={editForm.team_id}
                      options={(teams?.data ?? []).map((x) => ({
                        value: x.public_id,
                        label: x.name,
                      }))}
                      onChange={(v) =>
                        setEditForm((p) => ({ ...p, team_id: v }))
                      }
                    />
                    <RelationPicker
                      id="edit-cost-center"
                      label={t("employee.cost_center", "Cost centre")}
                      value={editForm.cost_center_id}
                      options={(costCenters?.data ?? []).map((x) => ({
                        value: x.public_id,
                        label: x.name,
                      }))}
                      onChange={(v) =>
                        setEditForm((p) => ({ ...p, cost_center_id: v }))
                      }
                    />
                    {frameworkVisible && (
                      <FrameworkExceptionField
                        idPrefix="edit"
                        outside={editOutside}
                        note={editFrameworkNote}
                        onOutsideChange={setEditOutside}
                        onNoteChange={setEditFrameworkNote}
                      />
                    )}
                  </>
                ) : (
                  <>
                    <InfoRow
                      icon={Mail}
                      label={t("common.email", "Email")}
                      value={employee.email ?? "—"}
                    />
                    <InfoRow
                      icon={Phone}
                      label={t("common.phone", "Phone")}
                      value={employee.phone ? formatPhone(employee.phone) : "—"}
                    />
                    <InfoRow
                      label={t("address.title", "Address")}
                      value={formatAddress(employee) || "—"}
                    />
                    <InfoRow
                      icon={Calendar}
                      label={t("employee.detail.hire_date", "Hire Date")}
                      value={
                        employee.hire_date
                          ? formatDate(employee.hire_date)
                          : "—"
                      }
                    />
                    <InfoRow
                      icon={Fingerprint}
                      label={t("employee.badge_number")}
                      value={employee.badge_number ?? "—"}
                    />
                    <InfoRow
                      label={t("employee.nationality_status")}
                      value={
                        <span className="inline-flex flex-wrap items-center gap-2">
                          {nationalityLabel(employee.nationality_status)}
                          {employee.nationality_needs_review && (
                            <Badge className="border-0 bg-warning-soft text-warning-on-soft">
                              {t("employee.nationality_needs_review")}
                            </Badge>
                          )}
                        </span>
                      }
                    />
                    {employee.outside_employment_framework && (
                      <InfoRow
                        label={t(
                          "employee.detail.employment_law",
                          "Employment law",
                        )}
                        value={[
                          t(
                            "employee.outside_framework",
                            "Not covered by the organisation's employment law",
                          ),
                          employee.employment_framework_note,
                        ]
                          .filter(Boolean)
                          .join(" · ")}
                      />
                    )}
                    {employee.gender && (
                      <InfoRow
                        label={t("employee.detail.gender", "Gender")}
                        value={genderText(employee.gender)}
                      />
                    )}
                  </>
                )}
              </CardContent>
            </Card>

            <Card>
              <CardHeader>
                <CardTitle className="text-base">
                  {t("employee.detail.organization", "Organization")}
                </CardTitle>
              </CardHeader>
              <CardContent className="space-y-4">
                <InfoRow
                  icon={Building2}
                  label={t("common.department", "Department")}
                  value={employee.department?.name ?? "—"}
                />
                <InfoRow
                  icon={Briefcase}
                  label={t("common.position", "Position")}
                  value={employee.position?.title ?? "—"}
                />
                <InfoRow
                  label={t("employee.supervisor", "Supervisor")}
                  value={employee.supervisor?.name ?? "—"}
                />
                <InfoRow
                  label={t("employee.team", "Team")}
                  value={employee.team?.name ?? "—"}
                />
                <InfoRow
                  label={t("employee.cost_center", "Cost centre")}
                  value={employee.cost_center?.name ?? "—"}
                />
                <InfoRow
                  label={t("employee.detail.branch", "Branch")}
                  value={employee.branch?.name ?? "—"}
                />
                {employee.salary_cents !== undefined && (
                  <div className="flex items-center justify-between">
                    <span className="text-sm text-muted-foreground">
                      {t("employee.detail.salary", "Salary")}
                    </span>
                    <CurrencyDisplay
                      cents={employee.salary_cents}
                      className="text-sm font-medium"
                    />
                  </div>
                )}
              </CardContent>
            </Card>
          </div>
        </TabsContent>

        <TabsContent value="employment" className="mt-4 space-y-4">
          <Card>
            <CardHeader>
              <CardTitle className="text-base">
                {t(
                  "employee.detail.employment_timeline",
                  "Employment Timeline",
                )}
              </CardTitle>
            </CardHeader>
            <CardContent>
              <div className="space-y-4">
                <div className="flex items-center gap-4">
                  <div className="h-3 w-3 rounded-full bg-success" />
                  <div>
                    <p className="text-sm font-medium">
                      {t("employee.detail.hired", "Hired")}
                    </p>
                    <p className="text-xs text-muted-foreground">
                      {employee.hire_date
                        ? formatDate(employee.hire_date)
                        : "—"}
                    </p>
                  </div>
                </div>
                <div className="flex items-center gap-4">
                  <div className="h-3 w-3 rounded-full bg-primary" />
                  <div>
                    <p className="text-sm font-medium">
                      {t("employee.detail.current_status", "Current Status")}
                    </p>
                    <StatusBadge status={employee.status} />
                  </div>
                </div>
              </div>
            </CardContent>
          </Card>
          <IdentitiesCard employeeId={id} />
        </TabsContent>

        <TabsContent value="documents" className="mt-4">
          <DocumentsTab employeeId={id} />
        </TabsContent>

        <TabsContent value="bank" className="mt-4">
          <BankDetailsTab employeeId={id} />
        </TabsContent>

        <TabsContent value="emergency" className="mt-4">
          <EmergencyContactsTab employeeId={id} />
        </TabsContent>

        <TabsContent value="education" className="mt-4">
          <EducationTab employeeId={id} />
        </TabsContent>

        <TabsContent value="lifecycle" className="mt-4">
          <LifecycleTab employeeId={id} currentStatus={employee.status} />
        </TabsContent>

        <TabsContent value="contracts" className="mt-4">
          <ContractsTab employeeId={id} />
        </TabsContent>

        <TabsContent value="history" className="mt-4">
          <EmployeeHistoryTab employeeId={id} />
        </TabsContent>

        <TabsContent value="discipline" className="mt-4">
          <DisciplinaryCasesTab employeeId={id} />
        </TabsContent>

        <TabsContent value="retirement" className="mt-4">
          <RetirementTab employeeId={id} />
        </TabsContent>

        <TabsContent value="exit" className="mt-4">
          <ExitClearanceTab employeeId={id} />
        </TabsContent>

        <TabsContent value="attendance" className="mt-4 space-y-4">
          {canManageAttendance && <AttendanceModeCard employee={employee} />}
          {canManageAttendance && <KioskPinCard employee={employee} />}
          <AttendanceTimelineTab employeeId={id} />
        </TabsContent>
      </Tabs>
      {confirmDialog}
    </div>
  );
}
