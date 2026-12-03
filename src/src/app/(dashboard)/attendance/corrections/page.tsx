"use client";

import { useState } from "react";
import {
  FileEdit,
  Plus,
  Loader2,
  Check,
  X,
  AlertCircle,
  TrendingUp,
  TrendingDown,
  Minus,
} from "lucide-react";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { Label } from "@/components/ui/label";
import { DualCalendarDateInput } from "@/components/shared/dual-calendar-date-input";
import { ClockTimeInput } from "@/components/shared/clock-time-input";
import { Textarea } from "@/components/ui/textarea";
import { Skeleton } from "@/components/ui/skeleton";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { Badge } from "@/components/ui/badge";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogFooter,
} from "@/components/ui/dialog";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { PageActions } from "@/components/shared/page-actions";
import { StatusBadge } from "@/components/shared/status-badge";
import { SimpleTable } from "@/components/shared/simple-table";
import { EmptyState } from "@/components/shared/empty-state";
import { PaginationControls } from "@/components/shared/pagination-controls";
import {
  useApproveCorrection,
  useCorrectionPayrollImpact,
  useCorrections,
  useMyAttendance,
  useMyCorrections,
  usePendingCorrections,
  useRejectCorrection,
  useSubmitCorrection,
  type AttendanceCorrection,
} from "@/features/attendance/api";
import type { PaginatedResponse } from "@/api/types";
import { zonedWallTimeToUtcIso } from "@/features/attendance/time";
import { usePermissions } from "@/lib/hooks/usePermissions";
import { useQueryFilters } from "@/lib/hooks/useQueryFilters";
import { useDateFormatters } from "@/lib/hooks/useTenantTimezone";
import { useT } from "@/lib/i18n/useT";
import { toast } from "sonner";
import { apiErrorMessage } from "@/lib/api/error-message";
import { ErrorState } from "@/components/shared/error-state";
import { ReasonDialog } from "@/components/shared/reason-dialog";

/**
 * Each tab is gated on the ability its endpoint checks.
 *
 * "My Requests" used to call `GET /attendance/corrections` for everyone — an
 * endpoint that requires correction.viewAll and returns every correction in
 * the tenant. An employee got a 403 rendered as "No correction requests"; an
 * HR admin got the whole tenant labelled as their own. It now reads
 * `GET /attendance/corrections/my` (correction.viewOwn), which returns only
 * the caller's own.
 */
export default function CorrectionsPage() {
  const { t } = useT();
  const { can } = usePermissions();
  const [requestOpen, setRequestOpen] = useState(false);
  // `?claim=YYYY-MM-DD` opens the request for that day: the attendance
  // timeline links an absent day here so the employee can say they were at work.
  const address = useQueryFilters({ claim: "" });
  const claimDate = /^\d{4}-\d{2}-\d{2}$/.test(address.values.claim)
    ? address.values.claim
    : "";

  const showOwn = can.viewOwnCorrections;
  const showAll = can.viewAllCorrections;
  const showPending = can.reviewCorrections;

  return (
    <div className="space-y-6">
      <PageActions
        actions={
          <Button onClick={() => setRequestOpen(true)}>
            <Plus className="mr-2 h-4 w-4" />{" "}
            {t("attendance.corrections.request")}
          </Button>
        }
      />

      {(showOwn || showAll || showPending) && (
        <Tabs defaultValue={showPending ? "pending" : showOwn ? "my" : "all"}>
          <TabsList>
            {showOwn && (
              <TabsTrigger value="my">
                {t("attendance.corrections.my_requests")}
              </TabsTrigger>
            )}
            {showPending && (
              <TabsTrigger value="pending">
                {t("attendance.corrections.pending_reviews")}
              </TabsTrigger>
            )}
            {showAll && (
              <TabsTrigger value="all">
                {t("nav.corrections", "Corrections")}
              </TabsTrigger>
            )}
          </TabsList>

          {showOwn && (
            <TabsContent value="my" className="mt-4">
              <MyCorrectionsTab />
            </TabsContent>
          )}
          {showPending && (
            <TabsContent value="pending" className="mt-4">
              <PendingReviewsTab canDecide={can.approveCorrections} />
            </TabsContent>
          )}
          {showAll && (
            <TabsContent value="all" className="mt-4">
              <AllCorrectionsTab />
            </TabsContent>
          )}
        </Tabs>
      )}

      <RequestDialog
        open={requestOpen || !!claimDate}
        initialDate={claimDate}
        onClose={() => {
          setRequestOpen(false);
          if (claimDate) address.clear();
        }}
      />
    </div>
  );
}

/** Proposed punches fall back to the record's own when left unchanged. */
function punchPair(c: AttendanceCorrection) {
  return {
    // A missed-punch claim has no record: its own date is the day.
    date: c.attendance_record?.date ?? c.date ?? null,
    originalIn: c.attendance_record?.check_in ?? null,
    originalOut: c.attendance_record?.check_out ?? null,
    proposedIn: c.proposed_check_in,
    proposedOut: c.proposed_check_out,
  };
}

// ── MY REQUESTS (correction.viewOwn) ───────────────────────────

function MyCorrectionsTab() {
  const [page, setPage] = useState(1);
  const { data, isLoading, isError, refetch } = useMyCorrections({ page });

  return (
    <CorrectionsList
      data={data}
      isLoading={isLoading}
      isError={isError}
      onRetry={() => refetch()}
      onPageChange={setPage}
      showEmployee={false}
    />
  );
}

// ── ALL CORRECTIONS (correction.viewAll) ───────────────────────

function AllCorrectionsTab() {
  const [page, setPage] = useState(1);
  const { data, isLoading, isError, refetch } = useCorrections({ page });

  return (
    <CorrectionsList
      data={data}
      isLoading={isLoading}
      isError={isError}
      onRetry={() => refetch()}
      onPageChange={setPage}
      showEmployee
    />
  );
}

function CorrectionsList({
  data,
  isLoading,
  isError,
  onRetry,
  onPageChange,
  showEmployee,
}: {
  data: PaginatedResponse<AttendanceCorrection> | undefined;
  isLoading: boolean;
  isError: boolean;
  onRetry: () => void;
  onPageChange: (page: number) => void;
  showEmployee: boolean;
}) {
  const { t } = useT();
  const { formatTime, formatDate } = useDateFormatters();

  const corrections = data?.data ?? [];
  const time = (iso: string | null) => (iso ? formatTime(iso) : "—");

  if (isLoading) {
    return (
      <div className="space-y-3">
        {Array.from({ length: 4 }).map((_, i) => (
          <Skeleton key={i} className="h-16 w-full" />
        ))}
      </div>
    );
  }

  if (isError) {
    return <ErrorState onRetry={onRetry} />;
  }

  if (corrections.length === 0) {
    return (
      <EmptyState
        icon={FileEdit}
        title={t("attendance.corrections.empty_title")}
        description={t("attendance.corrections.empty_desc")}
      />
    );
  }

  // The caller's own list drops the employee column — every row is theirs.
  const skip = showEmployee ? 0 : 1;

  return (
    <Card>
      <CardContent className="p-0">
        <SimpleTable
          mobileCards
          caption={t("attendance.corrections.title", "Corrections")}
          headers={[
            t("attendance.employee"),
            t("common.date"),
            t("attendance.corrections.corrected_in"),
            t("attendance.corrections.corrected_out"),
            t("attendance.corrections.reason"),
            t("common.status"),
          ].slice(skip)}
          colClassName={[
            "",
            "",
            "hidden sm:table-cell",
            "hidden sm:table-cell",
            "hidden max-w-xs md:table-cell",
            "",
          ].slice(skip)}
          rows={corrections.map((c) => {
            const p = punchPair(c);
            return {
              key: c.public_id,
              cells: [
                <span key="e" className="font-medium">
                  {c.employee?.name ?? "—"}
                </span>,
                <span key="d" className="text-muted-foreground">
                  {p.date ? formatDate(p.date) : "—"}
                </span>,
                <span key="in" className="tabular-nums text-muted-foreground">
                  {time(p.proposedIn)}
                </span>,
                <span key="out" className="tabular-nums text-muted-foreground">
                  {time(p.proposedOut)}
                </span>,
                <span
                  key="r"
                  className="block max-w-[200px] truncate text-muted-foreground"
                >
                  {c.reason}
                </span>,
                <StatusBadge key="s" status={c.status} />,
              ].slice(skip),
            };
          })}
        />
        <PaginationControls meta={data?.meta} onPageChange={onPageChange} />
      </CardContent>
    </Card>
  );
}

/** What a correction asks for, when it is not a plain change of times. */
function KindBadge({ kind }: { kind: AttendanceCorrection["kind"] }) {
  const { t } = useT();
  if (kind === "missed_punch") {
    return (
      <Badge variant="secondary" className="text-xs">
        {t("attendance.corrections.kind_missed_punch")}
      </Badge>
    );
  }
  if (kind === "lateness") {
    return (
      <Badge variant="secondary" className="text-xs">
        {t("attendance.corrections.kind_lateness")}
      </Badge>
    );
  }
  return null;
}

// ── PAYROLL IMPACT BADGE ────────────────────────────────────────

function PayrollImpactBadge({ correctionId }: { correctionId: string }) {
  const { t } = useT();
  const { data, isLoading } = useCorrectionPayrollImpact(correctionId);

  if (isLoading || !data) return null;

  const diffMin = data.difference_minutes;
  const impactEtb = Math.abs(data.estimated_impact_cents) / 100;
  const isNeutral = diffMin === 0;
  const isPositive = diffMin > 0;

  const Icon = isNeutral ? Minus : isPositive ? TrendingUp : TrendingDown;
  const colorClass = isNeutral
    ? "text-muted-foreground"
    : isPositive
      ? "text-status-success"
      : "text-status-error";
  const label = isNeutral
    ? t("attendance.corrections.no_payroll_impact", "No payroll impact")
    : `${isPositive ? "+" : "−"} ${impactEtb.toLocaleString("en-ET", { minimumFractionDigits: 2 })} ETB`;

  return (
    <div
      className={`flex items-center gap-1 text-caption font-medium ${colorClass}`}
    >
      <Icon className="h-3 w-3" />
      <span>{label}</span>
      {!isNeutral && (
        <span className="text-muted-foreground font-normal">
          (
          {t("attendance.punch.duration_min", ":minutes min", {
            minutes: Math.abs(diffMin),
          })}
          )
        </span>
      )}
    </div>
  );
}

// ── PENDING REVIEWS (correction.viewPending) ───────────────────

function PendingReviewsTab({ canDecide }: { canDecide: boolean }) {
  const { t } = useT();
  const { formatTime, formatDate } = useDateFormatters();
  const [page, setPage] = useState(1);
  const [rejectFor, setRejectFor] = useState<AttendanceCorrection | null>(null);

  const { data, isLoading, isError, refetch } = usePendingCorrections({
    page,
  });
  const approveMut = useApproveCorrection();
  const rejectMut = useRejectCorrection();

  const time = (iso: string | null) => (iso ? formatTime(iso) : "—");

  function approve(publicId: string) {
    approveMut.mutate(publicId, {
      onSuccess: () => toast.success(t("attendance.corrections.approved")),
      onError: (err) =>
        toast.error(
          apiErrorMessage(err, t("attendance.corrections.approve_failed")),
        ),
    });
  }

  function reject(reason: string) {
    if (!rejectFor) return;
    rejectMut.mutate(
      { publicId: rejectFor.public_id, reason },
      {
        onSuccess: () => {
          toast.success(t("attendance.corrections.rejected"));
          setRejectFor(null);
        },
        onError: (err) =>
          toast.error(
            apiErrorMessage(err, t("attendance.corrections.reject_failed")),
          ),
      },
    );
  }

  const items = data?.data ?? [];

  if (isLoading) {
    return (
      <div className="space-y-3">
        {Array.from({ length: 3 }).map((_, i) => (
          <Skeleton key={i} className="h-20" />
        ))}
      </div>
    );
  }

  // A failed load read "all caught up", so a manager would stop looking
  // while requests were waiting.
  if (isError) {
    return <ErrorState onRetry={() => refetch()} />;
  }

  if (items.length === 0) {
    return (
      <EmptyState
        icon={Check}
        title={t("attendance.corrections.caught_up")}
        description={t("attendance.corrections.no_pending")}
      />
    );
  }

  return (
    <>
      <div className="space-y-3">
        {items.map((c) => {
          const p = punchPair(c);
          const isProcessing =
            (approveMut.isPending && approveMut.variables === c.public_id) ||
            (rejectMut.isPending &&
              rejectMut.variables?.publicId === c.public_id);
          return (
            <Card key={c.public_id}>
              <CardContent className="p-4">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                  <div className="flex-1 min-w-0">
                    <div className="flex flex-wrap items-center gap-2">
                      <p className="font-semibold text-foreground">
                        {c.employee?.name ?? t("common.employee", "Employee")}
                      </p>
                      {c.employee?.employee_code && (
                        <Badge
                          variant="outline"
                          className="text-caption font-mono"
                        >
                          {c.employee.employee_code}
                        </Badge>
                      )}
                      {p.date && (
                        <Badge variant="outline" className="text-caption">
                          {formatDate(p.date)}
                        </Badge>
                      )}
                      <KindBadge kind={c.kind} />
                    </div>
                    <div className="mt-2 grid gap-2 text-xs sm:grid-cols-2">
                      <div className="flex items-baseline gap-2">
                        <span className="text-muted-foreground">
                          {t("attendance.corrections.original")}:
                        </span>
                        <span className="font-mono">
                          {time(p.originalIn)} → {time(p.originalOut)}
                        </span>
                      </div>
                      {c.kind === "lateness" ? (
                        <div className="flex items-baseline gap-2">
                          <span className="text-muted-foreground">
                            {t("attendance.corrections.deduct")}:
                          </span>
                          <span className="font-mono font-medium text-foreground">
                            {t(
                              "attendance.corrections.deduct_minutes",
                              undefined,
                              { minutes: String(c.deduct_minutes ?? 0) },
                            )}
                          </span>
                        </div>
                      ) : (
                        <div className="flex items-baseline gap-2">
                          <span className="text-muted-foreground">
                            {t("attendance.corrections.requested")}:
                          </span>
                          <span className="font-mono font-medium text-foreground">
                            {time(p.proposedIn)} → {time(p.proposedOut)}
                          </span>
                        </div>
                      )}
                    </div>
                    <div className="mt-2 flex items-start gap-2 rounded-lg bg-muted/30 p-2">
                      <AlertCircle className="mt-0.5 h-3 w-3 shrink-0 text-muted-foreground" />
                      <p className="text-xs text-foreground">{c.reason}</p>
                    </div>
                    <div className="mt-2">
                      <PayrollImpactBadge correctionId={c.public_id} />
                    </div>
                  </div>
                  {canDecide && (
                    <div className="flex gap-2 sm:flex-col sm:items-stretch">
                      <Button
                        size="sm"
                        variant="outline"
                        className="text-success-on-soft hover:bg-success-soft"
                        onClick={() => approve(c.public_id)}
                        disabled={isProcessing}
                      >
                        {approveMut.isPending &&
                        approveMut.variables === c.public_id ? (
                          <Loader2 className="h-3 w-3 animate-spin" />
                        ) : (
                          <>
                            <Check className="mr-1 h-3 w-3" />{" "}
                            {t("common.approve")}
                          </>
                        )}
                      </Button>
                      <Button
                        size="sm"
                        variant="outline"
                        className="text-destructive-on-soft hover:bg-destructive-soft"
                        onClick={() => setRejectFor(c)}
                        disabled={isProcessing}
                      >
                        <X className="mr-1 h-3 w-3" /> {t("common.reject")}
                      </Button>
                    </div>
                  )}
                </div>
              </CardContent>
            </Card>
          );
        })}
      </div>
      <PaginationControls meta={data?.meta} onPageChange={setPage} />

      <ReasonDialog
        open={!!rejectFor}
        onOpenChange={(open) => {
          if (!open) setRejectFor(null);
        }}
        title={t("attendance.corrections.reject_title")}
        description={
          rejectFor?.employee?.name
            ? t("attendance.corrections.reject_desc", undefined, {
                name: rejectFor.employee.name,
              })
            : t("attendance.corrections.reject_desc_unnamed")
        }
        label={t("attendance.corrections.reason")}
        placeholder={t("attendance.corrections.reject_reason_placeholder")}
        confirmLabel={t("attendance.corrections.reject_correction")}
        loading={rejectMut.isPending}
        onConfirm={reject}
      />
    </>
  );
}

// ── REQUEST DIALOG ─────────────────────────────────────────────

const EMPTY_FORM = {
  date: "",
  check_in: "",
  check_out: "",
  reason: "",
  record_public_id: "",
};

/**
 * A correction targets one of the caller's own attendance records, or, for a
 * day with no record at all, claims the employee was at work (a missed-punch
 * claim: approving it creates the record). The dialog
 * posted `{date, corrected_check_in, corrected_check_out, reason}`, but
 * StoreCorrectionRequest requires `attendance_record_public_id` and reads
 * `proposed_check_in`/`proposed_check_out` — so every request was a 422 and no
 * employee could ever submit one. The date now looks up the record, and the
 * times are sent as the UTC instants they mean in the tenant's timezone.
 */
function RequestDialog({
  open,
  initialDate = "",
  onClose,
}: {
  open: boolean;
  initialDate?: string;
  onClose: () => void;
}) {
  const { t } = useT();
  const { timeZone, formatTime, clock } = useDateFormatters();
  const [form, setForm] = useState(EMPTY_FORM);
  // A day handed in by the address fills the form once, when it changes.
  const [seededDate, setSeededDate] = useState("");
  if (initialDate && initialDate !== seededDate) {
    setSeededDate(initialDate);
    setForm({ ...EMPTY_FORM, date: initialDate });
  }

  const dayRecords = useMyAttendance(
    { date_from: form.date, date_to: form.date },
    { enabled: open && !!form.date },
  );
  const records = dayRecords.data?.data ?? [];
  const recordId = form.record_public_id || records[0]?.public_id || "";
  const noRecord = !!form.date && dayRecords.isSuccess && records.length === 0;

  const submit = useSubmitCorrection();

  function handleSubmit() {
    if (!recordId && !noRecord) return;

    const proposedIn = form.check_in
      ? zonedWallTimeToUtcIso(form.date, form.check_in, timeZone)
      : null;
    // A check-out at or before the check-in belongs to the next day (a night
    // shift) rather than to an impossible negative shift. With no check-in
    // typed, the check-in is the one the record already has: a night worker
    // who only forgot to check out types just the check-out.
    const record = records.find((r) => r.public_id === recordId);
    const checkIn = proposedIn ?? record?.check_in ?? null;
    const sameDayOut = form.check_out
      ? zonedWallTimeToUtcIso(form.date, form.check_out, timeZone)
      : null;
    const proposedOut =
      sameDayOut && checkIn && Date.parse(sameDayOut) <= Date.parse(checkIn)
        ? zonedWallTimeToUtcIso(nextDay(form.date), form.check_out, timeZone)
        : sameDayOut;

    submit.mutate(
      noRecord
        ? {
            kind: "missed_punch",
            date: form.date,
            proposed_check_in: proposedIn,
            proposed_check_out: proposedOut,
            reason: form.reason,
          }
        : {
            attendance_record_public_id: recordId,
            proposed_check_in: proposedIn,
            proposed_check_out: proposedOut,
            reason: form.reason,
          },
      {
        onSuccess: () => {
          toast.success(t("attendance.corrections.submitted"));
          onClose();
          setForm(EMPTY_FORM);
        },
        onError: (err) =>
          toast.error(
            apiErrorMessage(err, t("attendance.corrections.submit_failed")),
          ),
      },
    );
  }

  return (
    <Dialog open={open} onOpenChange={onClose}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{t("attendance.corrections.request_title")}</DialogTitle>
        </DialogHeader>
        <form
          onSubmit={(e) => {
            e.preventDefault();
            handleSubmit();
          }}
          className="space-y-4"
        >
          <div>
            <Label htmlFor="correction-date">
              {t("attendance.date_required")}
            </Label>
            <DualCalendarDateInput
              id="correction-date"
              value={form.date}
              onChange={(v) =>
                setForm((p) => ({ ...p, date: v, record_public_id: "" }))
              }
              required
              className="mt-1"
            />
            {noRecord && (
              <p role="status" className="mt-1 text-xs text-muted-foreground">
                {t("attendance.corrections.missed_punch_hint")}
              </p>
            )}
          </div>
          {records.length > 1 && (
            <Select
              value={recordId}
              onValueChange={(v) =>
                setForm((p) => ({ ...p, record_public_id: v }))
              }
            >
              <SelectTrigger aria-label={t("attendance.title", "Attendance")}>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {records.map((r) => (
                  <SelectItem key={r.public_id} value={r.public_id}>
                    {r.check_in ? formatTime(r.check_in) : "—"} →{" "}
                    {r.check_out ? formatTime(r.check_out) : "—"}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          )}
          {/* The Ethiopian clock's hour, minute and period need a full row. */}
          <div
            className={
              clock === "24h" ? "grid grid-cols-2 gap-4" : "grid gap-4"
            }
          >
            <div>
              <Label htmlFor="correct-check-in">
                {t("attendance.corrections.correct_check_in")}
              </Label>
              <ClockTimeInput
                id="correct-check-in"
                aria-label={t("attendance.corrections.correct_check_in")}
                value={form.check_in}
                onChange={(v) => setForm((p) => ({ ...p, check_in: v }))}
                required={noRecord}
                className="mt-1"
              />
            </div>
            <div>
              <Label htmlFor="correct-check-out">
                {t("attendance.corrections.correct_check_out")}
              </Label>
              <ClockTimeInput
                id="correct-check-out"
                aria-label={t("attendance.corrections.correct_check_out")}
                value={form.check_out}
                onChange={(v) => setForm((p) => ({ ...p, check_out: v }))}
                className="mt-1"
              />
            </div>
          </div>
          <div>
            <Label htmlFor="reason-required">
              {t("attendance.reason_required")}
            </Label>
            <Textarea
              id="reason-required"
              value={form.reason}
              onChange={(e) =>
                setForm((p) => ({ ...p, reason: e.target.value }))
              }
              required
              placeholder={t("attendance.corrections.reason_placeholder")}
              className="mt-1"
            />
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose}>
              {t("common.cancel")}
            </Button>
            <Button
              type="submit"
              disabled={submit.isPending || (!recordId && !noRecord)}
            >
              {submit.isPending && (
                <Loader2 className="mr-2 h-4 w-4 animate-spin" />
              )}
              {t("attendance.corrections.submit_request")}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

function nextDay(date: string): string {
  const d = new Date(`${date}T00:00:00Z`);
  d.setUTCDate(d.getUTCDate() + 1);
  return d.toISOString().slice(0, 10);
}
