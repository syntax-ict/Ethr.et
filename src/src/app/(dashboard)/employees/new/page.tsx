"use client";

import {
  NationalityStatusSelect,
  type NationalityStatus,
} from "@/features/employees/components/nationality-status-select";
import {
  Suspense,
  useCallback,
  useEffect,
  useRef,
  useState,
  type ReactNode,
} from "react";
import {
  branchesApi,
  departmentsApi,
  positionsApi,
  teamsApi,
  costCentersApi,
  gradesApi,
} from "@/features/organization/api";
import { useRouter, useSearchParams } from "next/navigation";
import Link from "next/link";
import { AddEmployeeMenu } from "@/features/employees/components/add-employee-menu";
import {
  useAssignUnmatchedBadge,
  useUnmatchedBadges,
} from "@/features/devices/api";
import { isWarningsRefusal } from "@/features/devices/bring-in";
import { apiErrorDetail } from "@/lib/api/error-message";
import { usePermissions } from "@/lib/hooks/usePermissions";
import { Skeleton } from "@/components/ui/skeleton";
import { useConfirm } from "@/components/shared/use-confirm";
import { useTenantTimezone } from "@/lib/hooks/useTenantTimezone";
import { todayIn } from "@/lib/utils/date";
import {
  AlertTriangle,
  BadgeHelp,
  Briefcase,
  Loader2,
  Mail,
  UserRound,
  Wallet,
} from "lucide-react";
import { useT } from "@/lib/i18n/useT";
import { GENDERS, useGenderLabel } from "@/lib/options/gender";
import {
  MARITAL_STATUSES,
  useMaritalStatusLabel,
} from "@/lib/options/marital-status";
import { OptionSelect } from "@/components/shared/option-select";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Stepper, type Step } from "@/components/shared/stepper";
import { Input } from "@/components/ui/input";
import { PhoneInput } from "@/components/shared/phone-input";
import {
  AddressForm,
  EMPTY_ADDRESS,
  addressToPayload,
  type AddressFields,
} from "@/components/shared/address-fields";
import { Checkbox } from "@/components/ui/checkbox";
import { Label } from "@/components/ui/label";
import { CurrencyInput } from "@/components/shared/currency-input";
import { DualCalendarDateInput } from "@/components/shared/dual-calendar-date-input";
import { PageActions } from "@/components/shared/page-actions";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import {
  useCreateEmployee,
  useNextEmployeeCode,
  type CreateEmployeePayload,
} from "@/features/employees/api";

import { useUnsavedChangesWarning } from "@/lib/hooks/useUnsavedChangesWarning";
import { FormField } from "@/components/patterns/FormField";
import { fieldErrors, toastError, type FieldErrors } from "@/lib/errors";
import { toast } from "sonner";
import { useEmployeeOptions } from "@/features/attendance/api";
import { RelationPicker } from "@/features/employees/components/relation-picker";
import { FrameworkExceptionField } from "@/features/employees/components/framework-exception-field";
import { ExistingEmployeeDialog } from "@/features/employees/components/existing-employee-dialog";
import {
  employeeLikeness,
  type EmployeeLikeness,
} from "@/features/employees/likeness";
import {
  validateEmployeeField,
  validateEmployeeForm,
  type ValidatedEmployeeFields,
} from "@/features/employees/new-employee-validation";

/** The fields in the order they appear, so the first message gets the focus. */
const FIELD_ORDER = [
  "name",
  "name_am",
  "date_of_birth",
  "nationality",
  "email",
  "hire_date",
  "probation_end_date",
  "employee_code",
  "badge_number",
  "tin",
  "national_id",
] as const satisfies readonly (keyof ValidatedEmployeeFields)[];

const EMPTY_FORM = {
  name: "",
  name_am: "",
  email: "",
  phone: "",
  employee_code: "",
  badge_number: "",
  gender: "",
  date_of_birth: "",
  nationality: "Ethiopian",
  nationality_status: "ethiopian" as NationalityStatus,
  national_id: "",
  tin: "",
  marital_status: "single",
  hire_date: "",
  probation_end_date: "",
  salary_cents: "",
  // The API's own field names, so a 422's `errors` keys land on these
  // controls. They were `*_public_id`, which StoreEmployeeRequest does not
  // read — the employee was created with no department, branch or position.
  department_id: "",
  branch_id: "",
  position_id: "",
  grade_id: "",
  // No screen set these three, so the reporting chart was flat and teams
  // and cost centres were never assigned (audit N73).
  supervisor_id: "",
  team_id: "",
  cost_center_id: "",
};

type EmployeeForm = typeof EMPTY_FORM;

/**
 * Add an employee (2026-10-15 redesign). Only the name and the hire date are
 * required, as the API has always said: the form also demanded an email, a
 * code and a salary, so an employee with no email could not be added at all.
 * A blank code takes the organisation's next number. Grouped by what the
 * person filling it in knows at once (who, how to reach them, the job, the
 * pay), with the actions in a bar that stays in reach on a long form.
 */
/**
 * A badge a terminal sent that nobody has, opened from Unrecognised badges
 * on Devices: `?badge=&device=&hire_date=`. Read inside a Suspense boundary,
 * which the static export needs for search params.
 */
interface BadgeOrigin {
  badge: string;
  device: string;
  hireDate: string;
}

function FromBadgeParams() {
  const params = useSearchParams();
  const badge = params.get("badge");
  const device = params.get("device");
  const hireDate = params.get("hire_date") ?? "";
  const origin =
    badge && device
      ? {
          badge,
          device,
          hireDate: /^\d{4}-\d{2}-\d{2}$/.test(hireDate) ? hireDate : "",
        }
      : null;

  return <NewEmployeeForm origin={origin} />;
}

export default function NewEmployeePage() {
  return (
    <Suspense fallback={<Skeleton className="h-96" />}>
      <FromBadgeParams />
    </Suspense>
  );
}

function NewEmployeeForm({ origin }: { origin: BadgeOrigin | null }) {
  const { t } = useT();
  const genderText = useGenderLabel();
  const maritalText = useMaritalStatusLabel();
  const router = useRouter();
  const createEmployee = useCreateEmployee();
  const nextCode = useNextEmployeeCode();
  const { hasPermission, can } = usePermissions();
  // Salary and TIN are pay data: `EmployeeController::store` refuses them
  // with a 403 unless the caller holds `employee.updateFinancial`, so a role
  // without it is not offered them, and a blank one is never sent.
  const canPay = can.updateEmployeeFinancial === true;
  const timeZone = useTenantTimezone();
  // The held punches are replayed by whoever may assign a badge, the same
  // check the assign endpoint makes.
  const canReplay = origin !== null && hasPermission("attendance.manage");
  const assignBadge = useAssignUnmatchedBadge();
  const { data: heldBadges } = useUnmatchedBadges(
    origin !== null && hasPermission("device.viewAny"),
  );
  const held = origin
    ? heldBadges?.find(
        (b) => b.badge === origin.badge && b.device_public_id === origin.device,
      )
    : undefined;
  // Spent once the badge has been given to someone, so "Save and add
  // another" does not move it to the next person.
  const [badgeUsed, setBadgeUsed] = useState(false);
  const fromBadge = origin !== null && !badgeUsed ? origin : null;

  const { data: depts } = departmentsApi.useList();
  const { data: branches } = branchesApi.useList();
  const { data: positions } = positionsApi.useList();
  const { data: teams } = teamsApi.useList();
  const { data: costCenters } = costCentersApi.useList();
  const { data: grades } = gradesApi.useList();
  const { data: employeeOptions } = useEmployeeOptions();

  const [form, setForm] = useState<EmployeeForm>(() =>
    origin
      ? {
          ...EMPTY_FORM,
          badge_number: origin.badge,
          hire_date: origin.hireDate,
        }
      : EMPTY_FORM,
  );
  // Bumped by "Save and add another" so every control, including the ones
  // that keep their own text, starts empty.
  const [formKey, setFormKey] = useState(0);
  const [address, setAddress] = useState<AddressFields>(EMPTY_ADDRESS);
  const afterSave = useRef<"open" | "another">("open");

  // The name the terminal calls the badge starts an empty name field, once,
  // when the held list arrives. It comes from that list and not from the
  // address, which a web server writes to its access log. Anything the person
  // has typed, or cleared, is never overwritten.
  const nameFilled = useRef(false);
  const nameTouched = useRef(false);
  const nameOnDevice = held?.name_on_device ?? null;
  useEffect(() => {
    if (nameFilled.current || !nameOnDevice) return;
    nameFilled.current = true;
    if (nameTouched.current) return;
    setForm((prev) =>
      prev.name === "" ? { ...prev, name: nameOnDevice } : prev,
    );
  }, [nameOnDevice]);

  // Whether the person gets an ETHR login with this record. The API always
  // supported it (`create_login`) and no screen sent it, so in a new
  // organisation no employee could sign in — nobody could request leave or see
  // a payslip (production QA 2026-10-11, P15). Off by default: on would email
  // every person entered, which an admin keying in records may not intend.
  const [sendLogin, setSendLogin] = useState(false);
  const [outsideFramework, setOutsideFramework] = useState(false);
  const [frameworkNote, setFrameworkNote] = useState("");

  const [hasUnsavedChanges, setHasUnsavedChanges] = useState(false);
  // Also asks before a link inside the app (Cancel, the sidebar) drops a form
  // that has input in it; Next's router gives no other hook for that.
  const { requestConfirm, confirmDialog } = useConfirm();
  const leaveTo = useCallback(
    async (href: string) => {
      const leave = await requestConfirm({
        title: t("employee.leave_unsaved_title", "Leave without saving?"),
        description: t(
          "employee.leave_unsaved_desc",
          "This employee has not been saved. What you entered will be lost.",
        ),
        confirmLabel: t("employee.leave_unsaved_leave", "Leave"),
        cancelLabel: t("employee.leave_unsaved_stay", "Keep editing"),
      });
      if (leave) router.push(href);
    },
    [requestConfirm, router, t],
  );
  useUnsavedChangesWarning(hasUnsavedChanges, leaveTo);

  /** Per-field messages from the API's RFC-7807 `errors` map. */
  const [errors, setErrors] = useState<FieldErrors>({});

  // The API's answer when this person looks like someone already here, and
  // the form as it was sent, so "Add as a new person" sends the same thing.
  const [likeness, setLikeness] = useState<EmployeeLikeness | null>(null);
  const sent = useRef<CreateEmployeePayload | null>(null);
  const errorCount = Object.keys(errors).length;

  // An organisation with one branch has only one answer; it was a required
  // trip to a dropdown on every employee.
  const branchList = branches?.data ?? [];
  const onlyBranch =
    branchList.length === 1 ? (branchList[0]?.public_id ?? "") : "";
  const branchId = form.branch_id || onlyBranch;

  function updateField(field: keyof EmployeeForm, value: string) {
    if (field === "name") nameTouched.current = true;
    setForm((prev) => ({ ...prev, [field]: value }));
    setHasUnsavedChanges(true);
    // Clear this field's error as soon as the user edits it — leaving a stale
    // message under a field they have already corrected reads as broken.
    // The hire date moves what two other dates are checked against, so a
    // message under either is re-read against the new one.
    const next = { ...form, [field]: value };
    setErrors((prev) => {
      const rest = { ...prev };
      delete rest[field];
      if (field === "hire_date") {
        for (const dependent of [
          "date_of_birth",
          "probation_end_date",
        ] as const) {
          if (!prev[dependent]) continue;
          const message = validateEmployeeField(dependent, next, t);
          if (message) rest[dependent] = message;
          else delete rest[dependent];
        }
      }
      const same =
        Object.keys(rest).length === Object.keys(prev).length &&
        Object.keys(rest).every((k) => rest[k] === prev[k]);
      return same ? prev : rest;
    });
  }

  /** The API's rule for a field, shown when the person leaves it. */
  function checkOnBlur(e: React.FocusEvent<HTMLElement>) {
    const id = e.target.id as keyof ValidatedEmployeeFields;
    if (!(FIELD_ORDER as readonly string[]).includes(id)) return;
    // Only ever adds a message: one already showing (a required field left
    // empty, a server answer) goes when the person edits the field.
    const message = validateEmployeeField(id, form, t);
    if (!message) return;
    setErrors((prev) =>
      prev[id] === message ? prev : { ...prev, [id]: message },
    );
  }

  function startNext(savedName: string) {
    // The next person is usually hired with this one: keep where and when.
    setForm({
      ...EMPTY_FORM,
      hire_date: form.hire_date,
      branch_id: form.branch_id,
      department_id: form.department_id,
      position_id: form.position_id,
      grade_id: form.grade_id,
    });
    // An address is the person's own, not where the next hire starts.
    setAddress(EMPTY_ADDRESS);
    setSendLogin(false);
    setOutsideFramework(false);
    setFrameworkNote("");
    setHasUnsavedChanges(false);
    setFormKey((k) => k + 1);
    toast.success(
      t("employee.saved_add_another", "Saved :name. Add the next one.", {
        name: savedName,
      }),
    );
    requestAnimationFrame(() => document.getElementById("name")?.focus());
  }

  function handleSubmit(e: React.FormEvent) {
    e.preventDefault();

    // The two fields the API requires are checked here first, so a missing
    // one is named under its field, in its section, without a round trip.
    // The API's other rules a person can break while typing are read here
    // too, with the same messages they get on leaving a field.
    const missing: FieldErrors = {};
    for (const [field, message] of Object.entries(
      validateEmployeeForm(form, t),
    )) {
      if (message) missing[field] = message;
    }
    if (!form.name.trim()) missing.name = t("validation.required");
    if (!form.hire_date) missing.hire_date = t("validation.required");
    if (Object.keys(missing).length > 0) {
      setErrors(missing);
      const first = FIELD_ORDER.find((f) => missing[f]);
      if (first) document.getElementById(first)?.focus();
      return;
    }
    setErrors({});

    const payload: CreateEmployeePayload = {
      name: form.name,
      name_am: form.name_am || null,
      email: form.email || null,
      phone: form.phone || null,
      employee_code: form.employee_code.trim() || null,
      badge_number: form.badge_number || null,
      gender: (form.gender || null) as CreateEmployeePayload["gender"],
      date_of_birth: form.date_of_birth || null,
      nationality: form.nationality || null,
      nationality_status: form.nationality_status,
      national_id: form.national_id || null,
      ...(canPay && form.tin.trim() ? { tin: form.tin } : {}),
      marital_status: (form.marital_status ||
        null) as CreateEmployeePayload["marital_status"],
      ...addressToPayload(address),
      hire_date: form.hire_date,
      probation_end_date: form.probation_end_date || null,
      // Reminders and the dashboard read status, not the date alone, so a
      // probation that has not ended starts the person on probation. Any
      // other case sends no status and the server records hired.
      ...(form.probation_end_date &&
      form.probation_end_date >= todayIn(timeZone)
        ? { status: "probation" as const }
        : {}),
      // Already integer cents — CurrencyInput does the ETB conversion, so
      // this page no longer hand-rolls it (`parseInt` once turned 5000.50
      // into 500000). Left out when blank, as an API call that omits it:
      // the server stores 0 either way, and only a key that is present asks
      // for the pay permission.
      ...(canPay && Number(form.salary_cents) > 0
        ? { salary_cents: Number(form.salary_cents) }
        : {}),
      department_id: form.department_id || null,
      branch_id: branchId || null,
      position_id: form.position_id || null,
      grade_id: form.grade_id || null,
      supervisor_id: form.supervisor_id || null,
      team_id: form.team_id || null,
      cost_center_id: form.cost_center_id || null,
      ...(outsideFramework
        ? {
            outside_employment_framework: true,
            employment_framework_note: frameworkNote.trim() || null,
          }
        : {}),
      ...(sendLogin && (form.email || !form.phone)
        ? { create_login: true, user_role: "employee" as const }
        : {}),
    };

    sent.current = payload;
    save(payload);
  }

  /**
   * Give the badge to the person just added, which records its held punches
   * through the same endpoint the Devices card uses. A failure leaves the
   * employee in place and the badge on the card, where it now shows whose it
   * is and offers the replay again.
   */
  async function replayHeldPunches(origin: BadgeOrigin, employeeId: string) {
    setBadgeUsed(true);
    try {
      const result = await assignBadge.mutateAsync({
        device_public_id: origin.device,
        badge: origin.badge,
        employee_public_id: employeeId,
      });
      if (result.remaining > 0) {
        // One request replays for a few seconds. The badge is theirs now, and
        // the Devices card carries on from where this stopped.
        toast.warning(
          t(
            "employee.badge_replayed_part",
            ":replayed held punches were recorded for them. :remaining more are waiting. Open Devices, under Unrecognised badges, to bring them in.",
            { replayed: result.replayed, remaining: result.remaining },
          ),
        );
      } else if (result.refused > 0) {
        toast.warning(
          t(
            "employee.badge_replayed_some",
            ":replayed held punches were recorded for them. :refused were refused, and are listed on their attendance.",
            { replayed: result.replayed, refused: result.refused },
          ),
        );
      } else {
        toast.success(
          t(
            "employee.badge_replayed",
            ":count held punches were recorded for them.",
            { count: result.replayed },
          ),
        );
      }
    } catch (err) {
      // The server holds a badge back until its warnings are read, which this
      // page cannot show. Nothing failed: the employee is saved and the
      // punches wait on Devices.
      if (isWarningsRefusal(err)) {
        toast.info(
          t(
            "employee.badge_replay_needs_check",
            "The employee was saved. The badge's punches are still held on the Devices page, where its warnings can be checked before they are assigned.",
          ),
        );
        return;
      }
      toast.error(
        apiErrorDetail(err) ||
          t(
            "employee.badge_replay_failed",
            "The employee was added, but the held punches were not recorded. The badge is still under Unrecognised badges on Devices, where they can be recorded.",
          ),
      );
    }
  }

  function save(payload: CreateEmployeePayload) {
    createEmployee.mutate(payload, {
      onSuccess: async (created: {
        public_id?: string;
        name?: string;
        meta?: { login_invited?: boolean };
      }) => {
        setHasUnsavedChanges(false);
        setLikeness(null);

        // Only when the badge saved is the one that was held: a person who
        // changed or cleared it has said this is not that badge.
        if (
          fromBadge &&
          canReplay &&
          created?.public_id &&
          payload.badge_number === fromBadge.badge
        ) {
          await replayHeldPunches(fromBadge, created.public_id);
        }

        if (afterSave.current === "another") {
          startNext(created?.name ?? form.name);
          return;
        }

        toast.success(
          created?.meta?.login_invited
            ? t(
                "employee.created_and_invited",
                "Employee created, and a login invitation was sent",
              )
            : t("employee.created", "Employee created successfully"),
        );
        // To the record just made, where documents, shifts and a photo are
        // added next; the list was one more search away from it.
        router.push(
          created?.public_id ? `/employees/${created.public_id}` : "/employees",
        );
      },
      onError: (err: unknown) => {
        // Someone already here, or someone who may be: a dialog that names
        // them and says what can be done, not a toast that is gone in
        // seconds.
        const like = employeeLikeness(err);
        if (like) {
          setLikeness(like);
          return;
        }
        setLikeness(null);

        const fields = fieldErrors(err);
        setErrors(fields);

        // A validation failure now renders under the offending inputs, so the
        // toast would be redundant noise; anything else still needs one.
        toastError(
          err,
          t("employee.create_failed", "Failed to create employee"),
          { skipValidation: true },
        );

        // Move focus to the first invalid control so keyboard and screen
        // reader users are not left at the submit button with the errors
        // scrolled off above them (WCAG 3.3.1).
        const firstField = Object.keys(fields)[0];
        if (firstField) {
          document.getElementById(firstField)?.focus();
        }
      },
    });
  }

  /** Each section's fields, as the API names them. */
  const SECTIONS: {
    id: string;
    label: string;
    fields: (keyof EmployeeForm)[];
    required: (keyof EmployeeForm)[];
  }[] = [
    {
      id: "section-person",
      label: t("employee.section_person", "Person"),
      fields: [
        "name",
        "name_am",
        "gender",
        "date_of_birth",
        "marital_status",
        "nationality",
        "nationality_status",
      ],
      required: ["name"],
    },
    {
      id: "section-contact",
      label: t("employee.section_contact", "Contact and sign-in"),
      fields: ["email", "phone"],
      required: [],
    },
    {
      id: "section-job",
      label: t("employee.section_job", "Job"),
      fields: [
        "hire_date",
        "probation_end_date",
        "employee_code",
        "branch_id",
        "department_id",
        "position_id",
        "grade_id",
        "supervisor_id",
        "team_id",
        "cost_center_id",
        "badge_number",
      ],
      required: ["hire_date"],
    },
    {
      id: "section-pay",
      label: t("employee.section_pay", "Pay and identity"),
      fields: canPay ? ["salary_cents", "tin", "national_id"] : ["national_id"],
      required: [],
    },
  ];
  const sectionSteps: Step[] = SECTIONS.map((section) => {
    const hasError = section.fields.some((f) => errors[f]);
    const touched = section.fields.some((f) => form[f] !== EMPTY_FORM[f]);
    const requiredDone = section.required.every(
      (f) => String(form[f] ?? "").trim() !== "",
    );
    const done = section.required.length > 0 ? requiredDone : touched;
    return {
      key: section.id,
      label: section.label,
      href: `#${section.id}`,
      state: hasError ? "error" : done ? "complete" : "upcoming",
      description: hasError
        ? t("employee.section_needs_change", "Needs a change")
        : section.required.length > 0 && !requiredDone
          ? t("employee.section_required", "Has a required field")
          : section.required.length === 0
            ? t("common.optional", "optional")
            : undefined,
    };
  });

  const codeHint = nextCode.data?.employee_code
    ? t("employee.code_auto_hint", "Leave blank and ETHR assigns :code.", {
        code: nextCode.data.employee_code,
      })
    : t(
        "employee.code_auto_hint_generic",
        "Leave blank and ETHR assigns the next number.",
      );

  return (
    <>
      <PageActions actions={<AddEmployeeMenu variant="others" />} />

      <form onSubmit={handleSubmit} noValidate className="space-y-6">
        <p className="text-sm text-muted-foreground">
          {t("employee.required_note", "Fields marked * are required.")}
        </p>

        {fromBadge && (
          <div
            role="status"
            className="flex items-start gap-2 rounded-md border border-border bg-muted/40 px-4 py-3 text-sm"
          >
            <BadgeHelp
              className="mt-0.5 h-4 w-4 shrink-0 text-muted-foreground"
              aria-hidden="true"
            />
            <p>
              {held
                ? t(
                    "employee.from_badge_held",
                    "Badge :badge from :device, with :count punches held.",
                    {
                      badge: fromBadge.badge,
                      device: held.device_name,
                      count: held.punches,
                    },
                  )
                : t("employee.from_badge", "Badge :badge from a terminal.", {
                    badge: fromBadge.badge,
                  })}{" "}
              {canReplay
                ? t(
                    "employee.from_badge_replay",
                    "Its held punches are recorded for this person when you save.",
                  )
                : t(
                    "employee.from_badge_no_replay",
                    "Someone who manages attendance can record its held punches from Devices once the person is added.",
                  )}
            </p>
          </div>
        )}

        {errorCount > 0 && (
          <div
            role="alert"
            className="flex items-start gap-3 rounded-lg border border-destructive-edge bg-destructive-soft p-3 text-sm text-destructive-on-soft"
          >
            <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
            <p>
              {t(
                "employee.errors_summary",
                "Some fields need a change. Each one says what below it.",
              )}
            </p>
          </div>
        )}

        {/* A guide to the four sections: where each stands, and a link to
            it. The form stays one page so people keying in many employees
            with "Save and add another" do not click through steps
            (FRONTEND_REDESIGN_PLAN.md, Phase 4). */}
        <Stepper
          label={t("employee.sections_label", "Sections of the form")}
          steps={sectionSteps}
          className="hidden rounded-xl border border-border bg-card p-4 sm:flex"
        />

        {/* Every control's `id` is the API field name so a 422's `errors` key
            maps straight onto it — that is also what lets the submit handler
            focus the first invalid field. */}
        <div key={formKey} className="space-y-6" onBlur={checkOnBlur}>
          <Section
            id="section-person"
            icon={<UserRound className="h-4 w-4" />}
            title={t("employee.section_person", "Person")}
            description={t(
              "employee.section_person_desc",
              "Who they are. Only the name is required here.",
            )}
          >
            <FormField
              id="name"
              label={t("employee.full_name", "Full Name")}
              required
              error={errors.name}
            >
              <Input
                value={form.name}
                onChange={(e) => updateField("name", e.target.value)}
                autoComplete="off"
              />
            </FormField>

            <FormField
              id="name_am"
              label={t("employee.name_am", "Name in Amharic")}
              error={errors.name_am}
            >
              <Input
                value={form.name_am}
                onChange={(e) => updateField("name_am", e.target.value)}
                lang="am"
                autoComplete="off"
              />
            </FormField>

            <FormField
              id="gender"
              label={t("employee.gender", "Gender")}
              error={errors.gender}
            >
              <OptionSelect
                id="gender"
                value={form.gender}
                onChange={(v) => updateField("gender", v)}
                options={GENDERS}
                getLabel={genderText}
                placeholder={t("employee.select_gender", "Select gender")}
              />
            </FormField>

            <FormField
              id="date_of_birth"
              label={t("employee.date_of_birth", "Date of Birth")}
              error={errors.date_of_birth}
            >
              <DualCalendarDateInput
                value={form.date_of_birth}
                onChange={(v) => updateField("date_of_birth", v)}
              />
            </FormField>

            <FormField
              id="marital_status"
              label={t("employee.marital_status", "Marital Status")}
              error={errors.marital_status}
            >
              <OptionSelect
                id="marital_status"
                value={form.marital_status}
                onChange={(v) => updateField("marital_status", v)}
                options={MARITAL_STATUSES}
                getLabel={maritalText}
              />
            </FormField>

            <FormField
              id="nationality"
              label={t("employee.nationality", "Nationality")}
              error={errors.nationality}
            >
              <Input
                value={form.nationality}
                onChange={(e) => updateField("nationality", e.target.value)}
              />
            </FormField>

            <FormField
              id="nationality_status"
              label={t("employee.nationality_status")}
              hint={t("employee.nationality_status_hint")}
              details={t("employee.nationality_status_details")}
              error={errors.nationality_status}
              className="sm:col-span-2"
            >
              <NationalityStatusSelect
                id="nationality_status"
                value={form.nationality_status}
                onChange={(v) => updateField("nationality_status", v)}
              />
            </FormField>
          </Section>

          <Section
            id="section-contact"
            icon={<Mail className="h-4 w-4" />}
            title={t("employee.section_contact", "Contact and sign-in")}
            description={t(
              "employee.section_contact_desc",
              "How to reach them, and whether they get an ETHR login.",
            )}
          >
            <FormField
              id="email"
              label={t("common.email", "Email")}
              error={errors.email}
            >
              <Input
                type="email"
                value={form.email}
                onChange={(e) => updateField("email", e.target.value)}
                autoComplete="off"
              />
            </FormField>

            <FormField
              id="phone"
              label={t("common.phone", "Phone")}
              error={errors.phone}
            >
              <PhoneInput
                international
                value={form.phone}
                onChange={(v) => updateField("phone", v)}
              />
            </FormField>

            <fieldset className="space-y-3 sm:col-span-2">
              <legend className="text-sm font-medium">
                {t("address.title", "Address")}
              </legend>
              <AddressForm
                value={address}
                onChange={(next) => {
                  setAddress(next);
                  setHasUnsavedChanges(true);
                  setErrors((prev) =>
                    Object.keys(prev).some((k) => k.startsWith("address_"))
                      ? Object.fromEntries(
                          Object.entries(prev).filter(
                            ([k]) => !k.startsWith("address_"),
                          ),
                        )
                      : prev,
                  );
                }}
                errors={errors}
              />
            </fieldset>

            <div className="flex items-start gap-3 rounded-md border border-border-default p-4 sm:col-span-2">
              <Checkbox
                id="send_login"
                checked={sendLogin && (!!form.email || !form.phone)}
                onCheckedChange={(v) => {
                  setSendLogin(v === true);
                  setHasUnsavedChanges(true);
                }}
                disabled={!form.email && !!form.phone}
                aria-describedby="send_login-hint"
              />
              <div className="space-y-1">
                <Label htmlFor="send_login" className="text-sm font-medium">
                  {form.email || form.phone
                    ? t(
                        "employee.send_login",
                        "Send a login invitation to this email",
                      )
                    : t(
                        "employee.create_login_in_person",
                        "Create a login to activate in person",
                      )}
                </Label>
                <p
                  id="send_login-hint"
                  className="text-xs text-muted-foreground"
                >
                  {form.email
                    ? t(
                        "employee.send_login_hint",
                        "They set a password from the email and can then request leave, see payslips and check in.",
                      )
                    : !form.phone
                      ? t(
                          "employee.create_login_in_person_hint",
                          "With no email or phone, nothing can be sent. HR activates the login in person with a one-time code from their profile.",
                        )
                      : t(
                          "employee.login_needs_email",
                          "Add an email to send a login invitation.",
                        )}
                </p>
              </div>
            </div>
          </Section>

          <Section
            id="section-job"
            icon={<Briefcase className="h-4 w-4" />}
            title={t("employee.section_job", "Job")}
            description={t(
              "employee.section_job_desc",
              "When they start, where they work and who they report to.",
            )}
          >
            <FormField
              id="hire_date"
              label={t("employee.hire_date", "Hire Date")}
              required
              error={errors.hire_date}
              hint={
                fromBadge?.hireDate && form.hire_date > fromBadge.hireDate
                  ? t(
                      "employee.hire_after_badge",
                      "The badge was first seen before this date. Punches before the hire date fall outside this person's expected days.",
                    )
                  : undefined
              }
            >
              <DualCalendarDateInput
                value={form.hire_date}
                onChange={(v) => updateField("hire_date", v)}
                required
              />
            </FormField>

            <FormField
              id="probation_end_date"
              label={t("employee.probation_end_date", "Probation end date")}
              hint={t(
                "employee.probation_end_hint",
                "With a date that has not passed, the person starts on probation and HR is reminded before it ends.",
              )}
              error={errors.probation_end_date}
            >
              <DualCalendarDateInput
                value={form.probation_end_date}
                onChange={(v) => updateField("probation_end_date", v)}
              />
            </FormField>

            <FormField
              id="employee_code"
              label={t("employee.code", "Employee Code")}
              hint={codeHint}
              error={errors.employee_code}
            >
              <Input
                value={form.employee_code}
                onChange={(e) => updateField("employee_code", e.target.value)}
                placeholder={nextCode.data?.employee_code ?? "EMP-0001"}
                maxLength={30}
                className="font-mono"
                autoComplete="off"
              />
            </FormField>

            <FormField
              id="branch_id"
              label={t("common.branch", "Branch")}
              error={errors.branch_id}
            >
              <Select
                value={branchId}
                onValueChange={(v) => updateField("branch_id", v)}
              >
                <SelectTrigger id="branch_id">
                  <SelectValue
                    placeholder={t("employee.select_branch", "Select branch")}
                  />
                </SelectTrigger>
                <SelectContent>
                  {branchList.map((b: { public_id: string; name: string }) => (
                    <SelectItem key={b.public_id} value={b.public_id}>
                      {b.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </FormField>

            <FormField
              id="department_id"
              label={t("common.department", "Department")}
              error={errors.department_id}
            >
              <Select
                value={form.department_id}
                onValueChange={(v) => updateField("department_id", v)}
              >
                <SelectTrigger id="department_id">
                  <SelectValue
                    placeholder={t(
                      "employee.select_department",
                      "Select department",
                    )}
                  />
                </SelectTrigger>
                <SelectContent>
                  {depts?.data?.map(
                    (d: { public_id: string; name: string }) => (
                      <SelectItem key={d.public_id} value={d.public_id}>
                        {d.name}
                      </SelectItem>
                    ),
                  )}
                </SelectContent>
              </Select>
            </FormField>

            <FormField
              id="position_id"
              label={t("common.position", "Position")}
              error={errors.position_id}
            >
              <Select
                value={form.position_id}
                onValueChange={(v) => updateField("position_id", v)}
              >
                <SelectTrigger id="position_id">
                  <SelectValue
                    placeholder={t(
                      "employee.select_position",
                      "Select position",
                    )}
                  />
                </SelectTrigger>
                <SelectContent>
                  {positions?.data?.map(
                    (p: { public_id: string; title: string }) => (
                      <SelectItem key={p.public_id} value={p.public_id}>
                        {p.title}
                      </SelectItem>
                    ),
                  )}
                </SelectContent>
              </Select>
            </FormField>

            {(grades?.data?.length ?? 0) > 0 && (
              <FormField
                id="grade_id"
                label={t("employee.grade", "Grade")}
                error={errors.grade_id}
              >
                <RelationPicker
                  id="grade_id"
                  value={form.grade_id}
                  options={(grades?.data ?? []).map((g) => ({
                    value: g.public_id,
                    label: g.name,
                  }))}
                  onChange={(v) => updateField("grade_id", v)}
                />
              </FormField>
            )}

            <FormField
              id="supervisor_id"
              label={t("employee.supervisor", "Supervisor")}
              error={errors.supervisor_id}
            >
              <RelationPicker
                id="supervisor_id"
                value={form.supervisor_id}
                options={(employeeOptions ?? []).map((e) => ({
                  value: e.public_id,
                  label: e.name,
                }))}
                onChange={(v) => updateField("supervisor_id", v)}
              />
            </FormField>

            <FormField
              id="team_id"
              label={t("employee.team", "Team")}
              error={errors.team_id}
            >
              <RelationPicker
                id="team_id"
                value={form.team_id}
                options={(teams?.data ?? []).map((x) => ({
                  value: x.public_id,
                  label: x.name,
                }))}
                onChange={(v) => updateField("team_id", v)}
              />
            </FormField>

            <FormField
              id="cost_center_id"
              label={t("employee.cost_center", "Cost centre")}
              error={errors.cost_center_id}
            >
              <RelationPicker
                id="cost_center_id"
                value={form.cost_center_id}
                options={(costCenters?.data ?? []).map((x) => ({
                  value: x.public_id,
                  label: x.name,
                }))}
                onChange={(v) => updateField("cost_center_id", v)}
              />
            </FormField>

            <FrameworkExceptionField
              idPrefix="create"
              outside={outsideFramework}
              note={frameworkNote}
              onOutsideChange={(v) => {
                setOutsideFramework(v);
                setHasUnsavedChanges(true);
              }}
              onNoteChange={(v) => {
                setFrameworkNote(v);
                setHasUnsavedChanges(true);
              }}
              className="sm:col-span-2"
            />

            <FormField
              id="badge_number"
              label={t("employee.badge_number")}
              hint={t("employee.badge_number_hint")}
              details={t("employee.badge_number_details")}
              error={errors.badge_number}
              className="sm:col-span-2"
            >
              <Input
                value={form.badge_number}
                maxLength={32}
                onChange={(e) => updateField("badge_number", e.target.value)}
                className="font-mono"
                autoComplete="off"
              />
            </FormField>
          </Section>

          <Section
            id="section-pay"
            icon={<Wallet className="h-4 w-4" />}
            title={t("employee.section_pay", "Pay and identity")}
            description={t(
              "employee.section_pay_desc",
              "Used by payroll and the statutory schedules. You can add these later.",
            )}
          >
            {canPay ? (
              <>
                <FormField
                  id="salary_cents"
                  label={t("employee.monthly_salary", "Monthly Salary (ETB)")}
                  hint={t(
                    "employee.salary_optional_hint",
                    "Monthly gross pay. Leave it empty if you set pay later.",
                  )}
                  error={errors.salary_cents}
                >
                  <CurrencyInput
                    value={Number(form.salary_cents) || 0}
                    onChange={(cents) =>
                      updateField("salary_cents", cents ? String(cents) : "")
                    }
                    placeholder="5000.00"
                  />
                </FormField>

                <FormField
                  id="tin"
                  label={t("employee.tin", "TIN")}
                  hint={t(
                    "employee.tin_hint",
                    "Taxpayer identification number. The tax schedule needs it.",
                  )}
                  error={errors.tin}
                >
                  <Input
                    value={form.tin}
                    onChange={(e) => updateField("tin", e.target.value)}
                    inputMode="numeric"
                    maxLength={20}
                    className="font-mono"
                    autoComplete="off"
                  />
                </FormField>
              </>
            ) : (
              <p className="text-sm text-muted-foreground sm:col-span-2">
                {t(
                  "employee.pay_added_by_pay_manager",
                  "Salary and TIN are added by someone who manages pay.",
                )}
              </p>
            )}

            <FormField
              id="national_id"
              label={t("employee.national_id", "National ID")}
              error={errors.national_id}
              hint={t(
                "employee.national_id_hint",
                "Stored encrypted. Used to prevent duplicate records during import and device sync.",
              )}
              className="sm:col-span-2"
            >
              <Input
                value={form.national_id}
                onChange={(e) => updateField("national_id", e.target.value)}
                placeholder="ETH-123-456"
                className="font-mono"
                autoComplete="off"
              />
            </FormField>
          </Section>
        </div>

        {/* In reach at any scroll position; the form is four cards long. On
            a phone the two saves share one row and Cancel is the breadcrumb,
            so the bar does not take a third of the screen. */}
        <div className="sticky bottom-[calc(4rem+env(safe-area-inset-bottom))] z-10 -mx-4 flex gap-2 border-t border-border-default bg-background/95 px-4 py-3 backdrop-blur sm:justify-end sm:gap-3 md:-mx-6 md:px-6 lg:bottom-0">
          <Button
            variant="ghost"
            type="button"
            asChild
            className="hidden sm:inline-flex"
          >
            <Link href="/employees">{t("common.cancel", "Cancel")}</Link>
          </Button>
          <Button
            variant="outline"
            type="submit"
            className="flex-1 sm:flex-none"
            disabled={createEmployee.isPending}
            onClick={() => {
              afterSave.current = "another";
            }}
          >
            {t("employee.save_and_add_another", "Save and add another")}
          </Button>
          <Button
            type="submit"
            className="flex-1 sm:flex-none"
            disabled={createEmployee.isPending}
            onClick={() => {
              afterSave.current = "open";
            }}
          >
            {createEmployee.isPending && (
              <Loader2 className="mr-2 h-4 w-4 animate-spin" />
            )}
            {t("employee.save", "Save employee")}
          </Button>
        </div>
      </form>

      {confirmDialog}

      <ExistingEmployeeDialog
        likeness={likeness}
        adding={createEmployee.isPending}
        onAddAnyway={() =>
          sent.current && save({ ...sent.current, confirm_new: true })
        }
        onClose={() => setLikeness(null)}
      />
    </>
  );
}

function Section({
  id,
  icon,
  title,
  description,
  children,
}: {
  id: string;
  icon: ReactNode;
  title: string;
  description: string;
  children: ReactNode;
}) {
  return (
    <Card id={id} className="scroll-mt-24">
      <CardHeader className="pb-4">
        <CardTitle className="flex items-center gap-2 text-base">
          <span className="text-muted-foreground" aria-hidden="true">
            {icon}
          </span>
          {title}
        </CardTitle>
        <p className="text-sm text-muted-foreground">{description}</p>
      </CardHeader>
      <CardContent className="grid gap-4 sm:grid-cols-2">
        {children}
      </CardContent>
    </Card>
  );
}
