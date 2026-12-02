"use client";

import { useState } from "react";
import {
  CalendarDays,
  Plus,
  Loader2,
  Check,
  X,
  List,
  LayoutGrid,
  ChevronLeft,
  ChevronRight,
} from "lucide-react";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { DualCalendarDateInput } from "@/components/shared/dual-calendar-date-input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { Skeleton } from "@/components/ui/skeleton";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogFooter,
} from "@/components/ui/dialog";
import { PageActions } from "@/components/shared/page-actions";
import {
  PaginationControls,
  usePageWithinRange,
} from "@/components/shared/pagination-controls";
import { StatusBadge } from "@/components/shared/status-badge";
import { SimpleTable } from "@/components/shared/simple-table";
import { EmptyState } from "@/components/shared/empty-state";
import { Badge } from "@/components/ui/badge";
import {
  useLeaveBalance,
  useMyLeaveRequests,
  useRequestableLeaveTypes,
  useSubmitLeave,
  useTeamLeaveRequests,
  useApproveLeave,
  useRejectLeave,
  useRecallLeave,
  useCancelLeave,
  type LeaveBalance,
  type SickLeaveStanding,
  type LeaveRequest,
} from "@/features/leave/api";
import { sickNextTierLabel } from "@/features/leave/sick-leave";
import { cn } from "@/lib/utils";
import { statusClasses } from "@/lib/status/registry";
import { StatCard } from "@/components/dashboard/stat-card";
import { usePermissions } from "@/lib/hooks/usePermissions";
import { useT } from "@/lib/i18n/useT";
import { useDateFormatters } from "@/lib/hooks/useTenantTimezone";
import { todayIn } from "@/lib/utils/date";
import {
  ethiopianMonthName,
  formatEthiopian,
  toEthiopian,
} from "@/lib/calendar/ethiopian";
import { useConfirm } from "@/components/shared/use-confirm";
import { ReasonDialog } from "@/components/shared/reason-dialog";
import { ChangeLeaveDialog } from "@/features/leave/components/change-leave-dialog";
import { useCurrentUser } from "@/features/auth/api";
import { useQueryPage } from "@/lib/hooks/useQueryPage";
import { useQueryTab } from "@/lib/hooks/useQueryTab";
import { LeaveCharts } from "@/features/leave/components/leave-charts";
import { toast } from "sonner";
import { apiErrorDetail, apiErrorMessage } from "@/lib/api/error-message";
import { ErrorState } from "@/components/shared/error-state";
import { intlLocale } from "@/lib/i18n/config";
import { PrintAction } from "@/components/shared/print-action";

function leaveTypeName(
  lt: LeaveBalance["leave_type"],
  unknown: string,
): string {
  if (typeof lt === "string") return lt;
  return lt?.name ?? unknown;
}

export default function LeavePage() {
  const { t } = useT();
  const [dialogOpen, setDialogOpen] = useState(false);
  const { isSupervisor } = usePermissions();
  // `?tab=team` is how search opens a colleague's request.
  const [tab, setTab] = useQueryTab(
    isSupervisor ? (["my-leave", "team"] as const) : (["my-leave"] as const),
    "my-leave",
  );
  const { data: leaveTypes } = useRequestableLeaveTypes();

  const [leaveForm, setLeaveForm] = useState({
    leave_type_public_id: "",
    start_date: "",
    end_date: "",
    reason: "",
  });
  const submitLeave = useSubmitLeave();

  function handleSubmitLeave(e: React.FormEvent) {
    e.preventDefault();
    submitLeave.mutate(leaveForm, {
      onSuccess: () => {
        toast.success(t("leave_page.submitted"));
        setDialogOpen(false);
        setLeaveForm({
          leave_type_public_id: "",
          start_date: "",
          end_date: "",
          reason: "",
        });
      },
      onError: (err: unknown) => {
        toast.error(apiErrorDetail(err) || t("leave_page.submit_failed"));
      },
    });
  }

  return (
    <div className="space-y-6">
      <PageActions
        actions={
          <div className="flex flex-wrap gap-2">
            <PrintAction />
            <Button onClick={() => setDialogOpen(true)}>
              <Plus className="mr-2 h-4 w-4" /> {t("common.apply_leave")}
            </Button>
          </div>
        }
      />

      <Tabs value={tab} onValueChange={setTab}>
        <TabsList>
          <TabsTrigger value="my-leave">{t("leave_page.my_leave")}</TabsTrigger>
          {isSupervisor && (
            <TabsTrigger value="team">{t("leave_page.team_leave")}</TabsTrigger>
          )}
        </TabsList>

        <TabsContent value="my-leave" className="mt-4 space-y-6">
          <MyLeaveTab />
        </TabsContent>

        {isSupervisor && (
          <TabsContent value="team" className="mt-4">
            <TeamLeaveTab />
          </TabsContent>
        )}
      </Tabs>

      <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{t("common.apply_leave")}</DialogTitle>
          </DialogHeader>
          <form onSubmit={handleSubmitLeave} className="space-y-4">
            <div>
              <Label htmlFor="leave-type">{t("leave_page.leave_type")}</Label>
              <Select
                value={leaveForm.leave_type_public_id}
                onValueChange={(v) =>
                  setLeaveForm((p) => ({ ...p, leave_type_public_id: v }))
                }
              >
                <SelectTrigger id="leave-type" className="mt-1">
                  <SelectValue
                    placeholder={t("leave_page.select_leave_type")}
                  />
                </SelectTrigger>
                <SelectContent>
                  {leaveTypes?.map((lt) => (
                    <SelectItem key={lt.public_id} value={lt.public_id}>
                      {lt.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <div className="grid grid-cols-2 gap-4">
              <div>
                <Label htmlFor="leave-start-date">
                  {t("leave_page.start_date")}
                </Label>
                <DualCalendarDateInput
                  id="leave-start-date"
                  value={leaveForm.start_date}
                  onChange={(v) =>
                    setLeaveForm((p) => ({ ...p, start_date: v }))
                  }
                  required
                  className="mt-1"
                />
              </div>
              <div>
                <Label htmlFor="leave-end-date">
                  {t("leave_page.end_date")}
                </Label>
                <DualCalendarDateInput
                  id="leave-end-date"
                  value={leaveForm.end_date}
                  onChange={(v) => setLeaveForm((p) => ({ ...p, end_date: v }))}
                  required
                  className="mt-1"
                />
              </div>
            </div>
            <div>
              <Label htmlFor="leave-reason">
                {t("attendance.corrections.reason")}
              </Label>
              <Textarea
                id="leave-reason"
                value={leaveForm.reason}
                onChange={(e) =>
                  setLeaveForm((p) => ({ ...p, reason: e.target.value }))
                }
                placeholder={t("leave_page.optional")}
                className="mt-1"
              />
            </div>
            <DialogFooter>
              <Button
                type="button"
                variant="outline"
                onClick={() => setDialogOpen(false)}
              >
                {t("common.cancel")}
              </Button>
              <Button type="submit" disabled={submitLeave.isPending}>
                {submitLeave.isPending && (
                  <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                )}
                {t("common.submit")}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}

/**
 * Art. 85 sick leave is six months within twelve, not the 30-day entitlement,
 * so the card counts the days taken in the current twelve months and says
 * what the next sick day pays, as SickLeaveTiers decides it (K-50).
 */
function SickLeaveCard({
  label,
  standing,
}: {
  label: string;
  standing: SickLeaveStanding;
}) {
  const { t } = useT();
  const { formatDate } = useDateFormatters();
  const { days_taken: taken, days_allowed: allowed } = standing;
  const width = allowed > 0 ? Math.min(100, (taken / allowed) * 100) : 0;
  const next = sickNextTierLabel(t, standing.next_tier);

  return (
    <StatCard
      icon={CalendarDays}
      tone="success"
      label={label}
      value={
        <span>
          {taken}
          <span className="ml-1.5 text-sm font-normal text-muted-foreground">
            {t("leave_page.sick_days_taken")}
          </span>
        </span>
      }
      hint={
        <span className="block space-y-1.5">
          <span className="block">
            {standing.period_start
              ? t("leave_page.sick_period", undefined, {
                  taken,
                  allowed,
                  start: formatDate(standing.period_start),
                })
              : t("leave_page.sick_no_period", undefined, { allowed })}
          </span>
          {standing.month_days ? (
            <span className="block">
              {t("leave_page.sick_month", undefined, {
                n: standing.month_days,
              })}
            </span>
          ) : null}
          <span className="block">{next}</span>
          <span
            className="block h-1.5 overflow-hidden rounded-full bg-muted"
            aria-hidden="true"
          >
            <span
              className="block h-full rounded-full bg-status-success"
              style={{ width: `${width}%` }}
            />
          </span>
        </span>
      }
    />
  );
}

function MyLeaveTab() {
  const { t } = useT();
  const { formatDate } = useDateFormatters();
  const { requestConfirm, confirmDialog } = useConfirm();
  const [page, setPage] = useQueryPage();
  const {
    data: balances,
    isLoading: balancesLoading,
    isError: balancesError,
    refetch: refetchBalances,
  } = useLeaveBalance();
  const {
    data: requests,
    isLoading: requestsLoading,
    isError: requestsError,
    refetch: refetchRequests,
  } = useMyLeaveRequests({
    page,
  });
  // The empty state replaces the pager, so a page past the end is stepped
  // back here, and reads as loading until the list is fetched again.
  const pastEnd = usePageWithinRange(requests?.meta, setPage);
  const cancelLeave = useCancelLeave();

  return (
    <>
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {balancesLoading ? (
          Array.from({ length: 4 }).map((_, i) => (
            <StatCard key={i} label="" value="" loading />
          ))
        ) : balancesError ? (
          // Without this the balance cards simply did not appear.
          <ErrorState
            compact
            onRetry={() => refetchBalances()}
            className="col-span-full rounded-xl border border-border bg-card"
          />
        ) : balances && Array.isArray(balances) ? (
          balances.map((b, i) => {
            if (b.sick_leave) {
              return (
                <SickLeaveCard
                  key={i}
                  label={leaveTypeName(b.leave_type, t("leave_page.unknown"))}
                  standing={b.sick_leave}
                />
              );
            }
            // What the person has to draw on: this year's entitlement, the days
            // carried in, and any imported days kept above the accrual target.
            // The last two are shown together as carried days.
            const carried =
              Number(b.carried_days ?? 0) + Number(b.imported_excess_days ?? 0);
            const total = Number(b.entitled_days) + carried;
            const used =
              total > 0 ? Math.min(100, (b.used_days / total) * 100) : 0;
            return (
              <StatCard
                key={i}
                icon={CalendarDays}
                tone="success"
                label={leaveTypeName(b.leave_type, t("leave_page.unknown"))}
                value={
                  <span>
                    {Math.max(0, b.remaining_days)}
                    <span className="ml-1.5 text-sm font-normal text-muted-foreground">
                      {t("common.days", "days")}
                    </span>
                  </span>
                }
                hint={
                  <span className="block space-y-1.5">
                    <span className="block">
                      {t(
                        "leave_page.used_of_entitled",
                        ":used used of :entitled",
                        {
                          used: b.used_days,
                          entitled: total,
                        },
                      )}
                    </span>
                    {carried > 0 && (
                      <span className="block">
                        {t("leave_page.includes_carried", ":carried carried", {
                          carried,
                        })}
                      </span>
                    )}
                    <span
                      className="block h-1.5 overflow-hidden rounded-full bg-muted"
                      aria-hidden="true"
                    >
                      <span
                        className="block h-full rounded-full bg-status-success"
                        style={{ width: `${used}%` }}
                      />
                    </span>
                  </span>
                }
              />
            );
          })
        ) : null}
      </div>

      {balances && Array.isArray(balances) && (
        <LeaveCharts balances={balances} />
      )}

      <Card>
        <CardHeader>
          <CardTitle>{t("leave_page.my_requests")}</CardTitle>
        </CardHeader>
        <CardContent className="p-0">
          {requestsLoading || pastEnd ? (
            <div className="space-y-3 p-4">
              {Array.from({ length: 3 }).map((_, i) => (
                <Skeleton key={i} className="h-12 w-full" />
              ))}
            </div>
          ) : requestsError ? (
            <ErrorState onRetry={() => refetchRequests()} />
          ) : !requests?.data?.length ? (
            <EmptyState
              icon={CalendarDays}
              title={t("leave_page.no_requests")}
              description={t("leave_page.no_requests_desc")}
            />
          ) : (
            <div>
              <SimpleTable
                mobileCards
                caption={t("leave_page.my_requests")}
                headers={[
                  t("leave_page.type"),
                  t("leave_page.dates"),
                  t("leave_page.days"),
                  t("common.status"),
                ]}
                colClassName={["", "", "hidden sm:table-cell", ""]}
                rows={requests.data.map((req) => ({
                  key: req.public_id,
                  cells: [
                    <span key="ty" className="font-medium">
                      {leaveTypeName(req.leave_type, t("leave_page.unknown"))}
                    </span>,
                    <span key="d" className="text-muted-foreground">
                      {t("leave_page.date_range", ":from to :to", {
                        from: formatDate(req.start_date),
                        to: formatDate(req.end_date),
                      })}
                    </span>,
                    <span key="days" className="text-muted-foreground">
                      {req.days}
                    </span>,
                    <StatusBadge key="s" status={req.status} />,
                  ],
                  actions: req.status === "pending" && (
                    <Button
                      size="sm"
                      variant="ghost"
                      className="h-7 text-muted-foreground hover:text-destructive"
                      onClick={async () => {
                        if (
                          await requestConfirm({
                            title: t("leave_page.withdraw_confirm"),
                            confirmLabel: t("leave_page.withdraw"),
                            variant: "destructive",
                          })
                        ) {
                          cancelLeave.mutate(req.public_id, {
                            onSuccess: () =>
                              toast.success(t("leave_page.withdrawn")),
                            onError: (err) =>
                              toast.error(
                                apiErrorMessage(
                                  err,
                                  t("leave_page.withdraw_failed"),
                                ),
                              ),
                          });
                        }
                      }}
                      disabled={cancelLeave.isPending}
                      aria-label={t("leave_page.withdraw")}
                    >
                      <X className="h-3 w-3" />
                    </Button>
                  ),
                }))}
              />
              {/* Without this the `page` state below was write-only: it was sent
                  to the API but nothing could ever change it, so any request past
                  the first page was unreachable. */}
              <PaginationControls
                meta={requests?.meta}
                onPageChange={setPage}
                disabled={requestsLoading}
              />
            </div>
          )}
        </CardContent>
      </Card>
      {confirmDialog}
    </>
  );
}

function TeamLeaveTab() {
  const { t } = useT();
  const { formatDate } = useDateFormatters();
  const [page, setPage] = useQueryPage("team_page");
  const [view, setView] = useState<"list" | "calendar">("list");
  const { data, isLoading, isError, refetch } = useTeamLeaveRequests({
    page,
    per_page: 100,
  } as {
    page: number;
  });
  // The empty state replaces the pager, so a page past the end is stepped
  // back here, and reads as loading until the list is fetched again.
  const pastEnd = usePageWithinRange(data?.meta, setPage);
  const approveLeave = useApproveLeave();
  const rejectLeave = useRejectLeave();
  const recallLeave = useRecallLeave();
  const { can } = usePermissions();
  const { data: me } = useCurrentUser();
  // The request awaiting a reason. Rejecting used to send the literal word
  // "Rejected", so the employee never learned why.
  const [rejecting, setRejecting] = useState<(typeof requests)[number] | null>(
    null,
  );

  const requests = data?.data ?? [];
  // The approved request HR is cancelling or ending early (A-Z review E-02).
  const [changing, setChanging] = useState<(typeof requests)[number] | null>(
    null,
  );

  function confirmChange({
    endDate,
    reason,
  }: {
    endDate: string | null;
    reason: string;
  }) {
    if (!changing) return;
    recallLeave.mutate(
      { publicId: changing.public_id, endDate, reason },
      {
        onSuccess: () => {
          toast.success(
            endDate === null
              ? t("leave_page.change_cancelled", "Leave cancelled")
              : t("leave_page.change_shortened", "Leave now ends earlier"),
          );
          setChanging(null);
        },
        onError: (err) =>
          toast.error(
            apiErrorMessage(
              err,
              t("leave_page.change_failed", "The leave could not be changed"),
            ),
          ),
      },
    );
  }

  function confirmReject(reason: string) {
    if (!rejecting) return;
    rejectLeave.mutate(
      { publicId: rejecting.public_id, reason },
      {
        onSuccess: () => {
          toast.success(t("leave_page.rejected", "Leave request rejected"));
          setRejecting(null);
        },
        onError: (err) =>
          toast.error(
            apiErrorMessage(
              err,
              t("leave_page.reject_failed", "Reject failed"),
            ),
          ),
      },
    );
  }

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-between">
        <h3 className="text-sm font-medium text-muted-foreground">
          {requests.length}{" "}
          {requests.length !== 1
            ? t("leave_page.requests_plural")
            : t("leave_page.requests_singular")}
        </h3>
        <div className="flex rounded-lg border p-0.5">
          <Button
            variant={view === "list" ? "secondary" : "ghost"}
            size="sm"
            className="h-7 px-2"
            onClick={() => setView("list")}
            aria-label={t("leave_page.view_list", "List view")}
            aria-pressed={view === "list"}
          >
            <List className="h-3 w-3" aria-hidden="true" />
          </Button>
          <Button
            variant={view === "calendar" ? "secondary" : "ghost"}
            size="sm"
            className="h-7 px-2"
            onClick={() => setView("calendar")}
            aria-label={t("leave_page.view_calendar", "Calendar view")}
            aria-pressed={view === "calendar"}
          >
            <LayoutGrid className="h-3 w-3" aria-hidden="true" />
          </Button>
        </div>
      </div>

      {view === "calendar" ? (
        <TeamLeaveCalendar requests={requests} />
      ) : (
        <Card>
          <CardHeader>
            <CardTitle className="text-base">
              {t("leave_page.team_requests")}
            </CardTitle>
          </CardHeader>
          <CardContent className="p-0">
            {isLoading || pastEnd ? (
              <div className="space-y-3 p-4">
                {Array.from({ length: 3 }).map((_, i) => (
                  <Skeleton key={i} className="h-12 w-full" />
                ))}
              </div>
            ) : isError ? (
              <ErrorState onRetry={() => refetch()} />
            ) : requests.length === 0 ? (
              <EmptyState
                icon={CalendarDays}
                title={t("leave_page.no_team_requests")}
                description={t("leave_page.no_team_requests_desc")}
              />
            ) : (
              <div>
                <SimpleTable
                  mobileCards
                  caption={t("leave_page.team_requests")}
                  headers={[
                    t("attendance.employee"),
                    t("leave_page.type"),
                    t("leave_page.dates"),
                    t("common.status"),
                  ]}
                  colClassName={["", "", "hidden sm:table-cell", ""]}
                  rows={requests.map((req) => ({
                    key: req.public_id,
                    cells: [
                      <span key="e" className="font-medium">
                        {req.employee?.name ?? "—"}
                      </span>,
                      <span key="ty" className="text-muted-foreground">
                        {leaveTypeName(req.leave_type, t("leave_page.unknown"))}
                      </span>,
                      <span key="d" className="text-muted-foreground">
                        {t("leave_page.date_range", ":from to :to", {
                          from: formatDate(req.start_date),
                          to: formatDate(req.end_date),
                        })}
                      </span>,
                      <div key="s" className="flex flex-col items-start gap-1">
                        <StatusBadge status={req.status} />
                        {req.statutory_tag === "probation_sick" && (
                          <Badge
                            variant="warning"
                            className="whitespace-normal text-left font-normal"
                          >
                            {t(
                              "leave_page.probation_unpaid",
                              "Unpaid: these sick days are in probation.",
                            )}
                          </Badge>
                        )}
                        {req.probation_unknown === true && (
                          <Badge
                            variant="info"
                            className="whitespace-normal text-left font-normal"
                          >
                            {t(
                              "leave_page.probation_unknown",
                              "No probation end date is recorded, so these sick days are paid. Set the date on the employee to change that.",
                            )}
                          </Badge>
                        )}
                      </div>,
                    ],
                    actions:
                      req.status === "approved"
                        ? can.adjustLeaveBalance &&
                          req.employee?.public_id !==
                            me?.employee_public_id && (
                            <div className="flex justify-end">
                              <Button
                                size="sm"
                                variant="ghost"
                                className="h-7"
                                onClick={() => setChanging(req)}
                                disabled={recallLeave.isPending}
                              >
                                {t("leave_page.change", "Change")}
                              </Button>
                            </div>
                          )
                        : req.status === "pending" && (
                            <div className="flex justify-end gap-1">
                              <Button
                                size="sm"
                                variant="ghost"
                                className="h-7 text-status-success"
                                onClick={() =>
                                  approveLeave.mutate(req.public_id)
                                }
                                disabled={approveLeave.isPending}
                                aria-label={t("common.approve")}
                              >
                                <Check className="h-3 w-3" />
                              </Button>
                              <Button
                                size="sm"
                                variant="ghost"
                                className="h-7 text-destructive"
                                onClick={() => setRejecting(req)}
                                disabled={rejectLeave.isPending}
                                aria-label={t("common.reject")}
                              >
                                <X className="h-3 w-3" />
                              </Button>
                            </div>
                          ),
                  }))}
                />
                <PaginationControls
                  meta={data?.meta}
                  onPageChange={setPage}
                  disabled={isLoading}
                />
              </div>
            )}
          </CardContent>
        </Card>
      )}
      <ReasonDialog
        open={rejecting !== null}
        onOpenChange={(open) => {
          if (!open) setRejecting(null);
        }}
        title={t("approvals.reject_title", "Reject request")}
        description={t(
          "approvals.reject_description",
          "This will be recorded and shown to :name. Explain why so they know what to do next.",
          { name: rejecting?.employee?.name ?? "" },
        )}
        label={t("approvals.reject_reason", "Reason for rejection")}
        hint={t("approvals.reject_reason_hint", "Visible to the employee.")}
        placeholder={t(
          "approvals.reject_reason_placeholder",
          "e.g. Team is already at minimum cover for those dates.",
        )}
        confirmLabel={t("common.reject", "Reject")}
        loading={rejectLeave.isPending}
        onConfirm={confirmReject}
      />
      <ChangeLeaveDialog
        request={changing}
        onOpenChange={(open) => {
          if (!open) setChanging(null);
        }}
        loading={recallLeave.isPending}
        onConfirm={confirmChange}
      />
    </div>
  );
}

const WEEKDAY_KEYS = [
  { key: "weekday.mon", fallback: "Mon" },
  { key: "weekday.tue", fallback: "Tue" },
  { key: "weekday.wed", fallback: "Wed" },
  { key: "weekday.thu", fallback: "Thu" },
  { key: "weekday.fri", fallback: "Fri" },
  { key: "weekday.sat", fallback: "Sat" },
  { key: "weekday.sun", fallback: "Sun" },
];

function TeamLeaveCalendar({ requests }: { requests: LeaveRequest[] }) {
  const { t, locale } = useT();
  const { calendar, timeZone, formatDate } = useDateFormatters();
  // Today where the organisation is: the browser's own date is a day out for
  // anyone viewing from another zone near midnight.
  const todayStr = todayIn(timeZone);
  const [month, setMonth] = useState(() => {
    const [y, m] = todayStr.split("-").map(Number);
    return { year: y, month: m - 1 };
  });

  const firstDay = new Date(month.year, month.month, 1);
  const lastDay = new Date(month.year, month.month + 1, 0);
  const startOffset = (firstDay.getDay() + 6) % 7; // Monday-based
  const daysInMonth = lastDay.getDate();
  const ethiopian = calendar === "ethiopian";
  const ethiopianDay = (day: number) =>
    toEthiopian(month.year, month.month + 1, day);

  function dateStr(day: number): string {
    return `${month.year}-${String(month.month + 1).padStart(2, "0")}-${String(day).padStart(2, "0")}`;
  }

  function leavesOnDay(day: number) {
    const d = dateStr(day);
    // Only leave that is happening or may happen: a cancelled request used
    // to stay on the calendar, since the filter dropped `rejected` alone.
    return requests.filter(
      (r) =>
        (r.status === "pending" || r.status === "approved") &&
        r.start_date <= d &&
        r.end_date >= d,
    );
  }

  function prevMonth() {
    setMonth((m) =>
      m.month === 0
        ? { year: m.year - 1, month: 11 }
        : { year: m.year, month: m.month - 1 },
    );
  }

  function nextMonth() {
    setMonth((m) =>
      m.month === 11
        ? { year: m.year + 1, month: 0 }
        : { year: m.year, month: m.month + 1 },
    );
  }

  // Deliberately no `timeZone`, and not a candidate for the tenant-timezone
  // migration. `firstDay` is `new Date(month.year, month.month, 1)` -- a local
  // midnight built from this component's own paging state, not a value from the
  // API -- and `startOffset` and `daysInMonth` read it back with the local
  // `getDay()`/`getDate()`. Formatting it in another zone would desynchronise
  // the label from the grid beneath it and, for any zone behind the host, name
  // the previous month. Construction and formatting have to agree; they do.
  //
  // The grid stays a Gregorian month. On the Ethiopian calendar the heading is
  // the Ethiopian range it covers, "Tikimt 22 – Hidar 21, 2019", with the year
  // on both ends when Meskerem 1 falls inside it.
  const monthLabel = ethiopian
    ? (() => {
        const from = ethiopianDay(1);
        const to = ethiopianDay(daysInMonth);
        return t("leave_page.calendar_range", ":from – :to", {
          from:
            from.year === to.year
              ? `${ethiopianMonthName(from.month, locale)} ${from.day}`
              : formatEthiopian(from, locale),
          to: formatEthiopian(to, locale),
        });
      })()
    : firstDay.toLocaleDateString(intlLocale(locale), {
        month: "long",
        year: "numeric",
      });

  const cells: (number | null)[] = [];
  for (let i = 0; i < startOffset; i++) cells.push(null);
  for (let d = 1; d <= daysInMonth; d++) cells.push(d);
  while (cells.length % 7 !== 0) cells.push(null);

  return (
    <Card>
      <CardHeader className="flex-row items-center justify-between space-y-0 pb-4">
        <CardTitle className="text-base">{monthLabel}</CardTitle>
        <div className="flex items-center gap-1">
          <Button
            variant="outline"
            size="icon"
            className="h-7 w-7"
            aria-label={t("calendar.previous_month", "Previous month")}
            onClick={prevMonth}
          >
            <ChevronLeft className="h-4 w-4" />
          </Button>
          <Button
            variant="outline"
            size="icon"
            className="h-7 w-7"
            aria-label={t("calendar.next_month", "Next month")}
            onClick={nextMonth}
          >
            <ChevronRight className="h-4 w-4" />
          </Button>
        </div>
      </CardHeader>
      <CardContent className="p-0 pb-4 px-4">
        <div className="grid grid-cols-7 gap-px rounded-lg border bg-muted/50 overflow-hidden">
          {WEEKDAY_KEYS.map((wd) => (
            <div
              key={wd.key}
              className="bg-muted px-1 py-2 text-center text-xs font-medium text-muted-foreground"
            >
              {t(wd.key, wd.fallback)}
            </div>
          ))}
          {cells.map((day, i) => {
            if (day === null) {
              return (
                <div
                  key={`empty-${i}`}
                  className="min-h-[4.5rem] bg-background"
                />
              );
            }
            const leaves = leavesOnDay(day);
            const isToday = dateStr(day) === todayStr;
            const isWeekend = i % 7 >= 5;
            const eth = ethiopian ? ethiopianDay(day) : null;

            return (
              <div
                key={day}
                className={cn(
                  "min-h-[4.5rem] p-1 bg-background",
                  isWeekend && "bg-muted/30",
                )}
              >
                <span
                  className={cn(
                    "inline-flex h-5 w-5 items-center justify-center rounded-full text-xs",
                    isToday && "bg-primary text-primary-foreground font-bold",
                  )}
                  title={formatDate(dateStr(day))}
                >
                  {eth ? eth.day : day}
                </span>
                {eth?.day === 1 && (
                  <span className="ml-1 text-xs font-medium text-muted-foreground">
                    {ethiopianMonthName(eth.month, locale)}
                  </span>
                )}
                <div className="mt-0.5 space-y-0.5">
                  {leaves.slice(0, 3).map((leave, j) => {
                    const name = leave.employee?.name ?? "?";
                    const firstName = name.split(" ")[0];
                    return (
                      <Badge
                        key={j}
                        variant="outline"
                        className={cn(
                          "block truncate px-1 py-0 text-caption leading-4 border-0 font-normal",
                          statusClasses(leave.status, "leave_request").badge,
                        )}
                        title={`${name}: ${leaveTypeName(leave.leave_type, t("leave_page.unknown"))} (${leave.status})`}
                      >
                        {firstName}
                      </Badge>
                    );
                  })}
                  {leaves.length > 3 && (
                    <span className="block text-caption text-muted-foreground px-1">
                      +{leaves.length - 3} {t("leave_page.more")}
                    </span>
                  )}
                </div>
              </div>
            );
          })}
        </div>
        <div className="mt-3 flex flex-wrap gap-3 text-xs">
          <span className="flex items-center gap-1">
            <span className="inline-block h-2.5 w-2.5 rounded-sm bg-status-success/30" />{" "}
            {t("leave_page.approved")}
          </span>
          <span className="flex items-center gap-1">
            <span className="inline-block h-2.5 w-2.5 rounded-sm bg-status-warning/30" />{" "}
            {t("leave_page.pending")}
          </span>
        </div>
      </CardContent>
    </Card>
  );
}
