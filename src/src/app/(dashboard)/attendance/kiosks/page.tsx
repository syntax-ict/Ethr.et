"use client";

import { useState } from "react";
import { branchesApi } from "@/features/organization/api";
import {
  Monitor,
  Plus,
  RefreshCw,
  Power,
  PowerOff,
  Trash2,
  Copy,
  Loader2,
  KeyRound,
  MoreVertical,
  CheckCircle2,
  CalendarClock,
} from "lucide-react";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Skeleton } from "@/components/ui/skeleton";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { PageActions } from "@/components/shared/page-actions";
import { RoleGate } from "@/components/shared/role-gate";
import { PaginationControls } from "@/components/shared/pagination-controls";
import {
  useDeleteKiosk,
  useKioskSessions,
  useRegenerateKioskToken,
  useRegisterKiosk,
  useRenewKiosk,
  useSetKioskActive,
} from "@/features/attendance/api";
import { useDateFormatters } from "@/lib/hooks/useTenantTimezone";
import { useT } from "@/lib/i18n/useT";
import { toast } from "sonner";
import { apiErrorMessage } from "@/lib/api/error-message";
import { ErrorState } from "@/components/shared/error-state";
import { useConfirm } from "@/components/shared/use-confirm";
import { KioskLockGuide } from "@/features/kiosk/components/kiosk-lock-guide";
import { EmptyState } from "@/components/shared/empty-state";

export default function KioskSessionsPage() {
  const { t } = useT();
  const { requestConfirm, confirmDialog } = useConfirm();
  const { formatDate, formatDateTime } = useDateFormatters();
  const [page, setPage] = useState(1);
  const [showRegister, setShowRegister] = useState(false);
  const [showToken, setShowToken] = useState<string | null>(null);
  const [copiedToken, setCopiedToken] = useState(false);

  // Register form
  const [regName, setRegName] = useState("");
  const [regBranch, setRegBranch] = useState("");
  const [regPin, setRegPin] = useState("");
  const [regDevice, setRegDevice] = useState("");

  // KioskSessionController::index pages by 25; the page read only the first,
  // so a 26th kiosk could be neither seen nor deactivated.
  const {
    data: sessions,
    isLoading,
    isError,
    refetch,
  } = useKioskSessions({ page });

  const { data: branches } = branchesApi.useList();

  const register = useRegisterKiosk();
  const setActive = useSetKioskActive();
  const regenerate = useRegenerateKioskToken();
  const renew = useRenewKiosk();
  const remove = useDeleteKiosk();

  function handleRegister() {
    register.mutate(
      {
        name: regName,
        branch_public_id: regBranch,
        admin_pin: regPin,
        device_identifier: regDevice || undefined,
      },
      {
        onSuccess: (data) => {
          setShowRegister(false);
          setRegName("");
          setRegBranch("");
          setRegPin("");
          setRegDevice("");
          if (data.token) {
            setShowToken(data.token);
          }
          toast.success(t("attendance.kiosks_page.registered"));
        },
        onError: (err) =>
          toast.error(
            apiErrorMessage(err, t("attendance.kiosks_page.register_failed")),
          ),
      },
    );
  }

  function handleSetActive(publicId: string, active: boolean) {
    setActive.mutate(
      { publicId, active },
      {
        onSuccess: () =>
          toast.success(
            active
              ? t("attendance.kiosks_page.activated")
              : t("attendance.kiosks_page.deactivated"),
          ),
        onError: (err) =>
          toast.error(
            apiErrorMessage(
              err,
              active
                ? t("attendance.kiosks_page.activate_failed")
                : t("attendance.kiosks_page.deactivate_failed"),
            ),
          ),
      },
    );
  }

  async function handleRegenerate(publicId: string, name: string) {
    if (
      !(await requestConfirm({
        title: t(
          "attendance.kiosks_page.regenerate_confirm_title",
          "Regenerate the token for :name?",
          { name },
        ),
        description: t(
          "attendance.kiosks_page.regenerate_confirm_description",
          "The terminal using the current token stops working until the new one is entered on it. The old token cannot be restored.",
        ),
        confirmLabel: t(
          "attendance.kiosks_page.regenerate_confirm",
          "Regenerate token",
        ),
        variant: "destructive",
      }))
    )
      return;
    regenerate.mutate(publicId, {
      onSuccess: (data) => {
        if (data.token) setShowToken(data.token);
        toast.success(t("attendance.kiosks_page.token_regenerated"));
      },
      onError: (err) =>
        toast.error(
          apiErrorMessage(err, t("attendance.kiosks_page.regenerate_failed")),
        ),
    });
  }

  function handleRenew(publicId: string) {
    renew.mutate(publicId, {
      onSuccess: () => toast.success(t("attendance.kiosks_page.renewed")),
      onError: (err) =>
        toast.error(
          apiErrorMessage(err, t("attendance.kiosks_page.renew_failed")),
        ),
    });
  }

  async function handleDelete(publicId: string, name: string) {
    if (
      !(await requestConfirm({
        title: t(
          "attendance.kiosks_page.delete_confirm_title",
          "Delete the kiosk :name?",
          { name },
        ),
        description: t(
          "attendance.kiosks_page.delete_confirm_description",
          "Any terminal using this kiosk stops working. This cannot be undone.",
        ),
        confirmLabel: t(
          "attendance.kiosks_page.delete_confirm",
          "Delete kiosk",
        ),
        variant: "destructive",
      }))
    )
      return;
    remove.mutate(publicId, {
      onSuccess: () => toast.success(t("attendance.kiosks_page.deleted")),
      onError: (err) =>
        toast.error(
          apiErrorMessage(err, t("attendance.kiosks_page.delete_failed")),
        ),
    });
  }

  function copyToken(token: string) {
    navigator.clipboard.writeText(token);
    setCopiedToken(true);
    setTimeout(() => setCopiedToken(false), 2000);
  }

  const list = sessions?.data ?? [];

  return (
    // Every kiosk-session endpoint checks attendance.manage.
    <RoleGate anyPermission={["manageAttendance"]}>
      <div className="space-y-6">
        <PageActions
          actions={
            <Button onClick={() => setShowRegister(true)}>
              <Plus className="mr-2 h-4 w-4" />{" "}
              {t("attendance.kiosks_page.register_kiosk")}
            </Button>
          }
        />

        {isLoading ? (
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {Array.from({ length: 3 }).map((_, i) => (
              <Skeleton key={i} className="h-40" />
            ))}
          </div>
        ) : isError ? (
          <ErrorState onRetry={() => refetch()} />
        ) : list.length === 0 ? (
          <Card>
            <CardContent className="pt-6">
              <EmptyState
                icon={Monitor}
                headingLevel="h2"
                title={t("attendance.kiosks_page.empty")}
                action={
                  <Button onClick={() => setShowRegister(true)}>
                    <Plus className="mr-2 h-4 w-4" />{" "}
                    {t("attendance.kiosks_page.register_first")}
                  </Button>
                }
              />
            </CardContent>
          </Card>
        ) : (
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {list.map((k) => (
              <Card key={k.public_id}>
                <CardHeader className="pb-3">
                  <div className="flex items-start justify-between">
                    <div className="flex items-center gap-2">
                      <div className="flex h-9 w-9 items-center justify-center rounded-lg bg-primary/10">
                        <Monitor className="h-4 w-4 text-primary" />
                      </div>
                      <div>
                        <CardTitle className="text-sm">{k.name}</CardTitle>
                        <p className="text-xs text-muted-foreground">
                          {k.branch?.name ??
                            t("attendance.kiosks_page.no_branch")}
                        </p>
                      </div>
                    </div>
                    <div className="flex items-center gap-1.5">
                      <Badge
                        variant={
                          k.status === "active" ? "success" : "secondary"
                        }
                      >
                        {k.status === "active"
                          ? t("common.active", "Active")
                          : t("common.inactive", "Inactive")}
                      </Badge>
                      <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                          <Button
                            variant="ghost"
                            size="icon"
                            className="h-7 w-7"
                            aria-label={t(
                              "attendance.kiosks_page.row_actions",
                              "Kiosk actions",
                            )}
                          >
                            <MoreVertical className="h-3.5 w-3.5" />
                          </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                          {k.status === "active" ? (
                            <DropdownMenuItem
                              onClick={() =>
                                handleSetActive(k.public_id, false)
                              }
                            >
                              <PowerOff className="mr-2 h-3.5 w-3.5" />{" "}
                              {t("attendance.kiosks_page.deactivate")}
                            </DropdownMenuItem>
                          ) : (
                            <DropdownMenuItem
                              onClick={() => handleSetActive(k.public_id, true)}
                            >
                              <Power className="mr-2 h-3.5 w-3.5" />{" "}
                              {t("attendance.kiosks_page.activate")}
                            </DropdownMenuItem>
                          )}
                          <DropdownMenuItem
                            onClick={() =>
                              handleRegenerate(k.public_id, k.name)
                            }
                          >
                            <RefreshCw className="mr-2 h-3.5 w-3.5" />{" "}
                            {t("attendance.kiosks_page.regenerate_token")}
                          </DropdownMenuItem>
                          <DropdownMenuItem
                            onClick={() => handleRenew(k.public_id)}
                          >
                            <CalendarClock className="mr-2 h-3.5 w-3.5" />{" "}
                            {t("attendance.kiosks_page.renew")}
                          </DropdownMenuItem>
                          <DropdownMenuSeparator />
                          <DropdownMenuItem
                            className="text-destructive"
                            onClick={() => handleDelete(k.public_id, k.name)}
                          >
                            <Trash2 className="mr-2 h-3.5 w-3.5" />{" "}
                            {t("common.delete")}
                          </DropdownMenuItem>
                        </DropdownMenuContent>
                      </DropdownMenu>
                    </div>
                  </div>
                </CardHeader>
                <CardContent className="space-y-2 text-xs text-muted-foreground">
                  {k.device_identifier && (
                    <p>
                      {t("attendance.kiosks_page.device")}:{" "}
                      <span className="font-mono">{k.device_identifier}</span>
                    </p>
                  )}
                  {k.last_activity_at && (
                    <p>
                      {t("attendance.kiosks_page.last_active")}:{" "}
                      {formatDateTime(k.last_activity_at)}
                    </p>
                  )}
                  {k.expires_at && (
                    <p
                      className={
                        new Date(k.expires_at) <= new Date()
                          ? "font-medium text-destructive"
                          : undefined
                      }
                    >
                      {new Date(k.expires_at) <= new Date()
                        ? t("attendance.kiosks_page.expired")
                        : t("attendance.kiosks_page.expires")}
                      : {formatDate(k.expires_at)}
                    </p>
                  )}
                  <p>
                    {t("attendance.kiosks_page.created")}:{" "}
                    {k.created_at ? formatDate(k.created_at) : "—"}
                  </p>
                </CardContent>
              </Card>
            ))}
          </div>
        )}
        <PaginationControls meta={sessions?.meta} onPageChange={setPage} />

        <KioskLockGuide />

        {/* Register Dialog */}
        <Dialog open={showRegister} onOpenChange={setShowRegister}>
          <DialogContent>
            <DialogHeader>
              <DialogTitle>
                {t("attendance.kiosks_page.register_title")}
              </DialogTitle>
              <DialogDescription>
                {t("attendance.kiosks_page.register_desc")}
              </DialogDescription>
            </DialogHeader>
            <div className="space-y-4">
              <div>
                <Label htmlFor="kiosk-name">
                  {t("attendance.kiosks_page.kiosk_name")}
                </Label>
                <Input
                  id="kiosk-name"
                  value={regName}
                  onChange={(e) => setRegName(e.target.value)}
                  placeholder={t(
                    "attendance.kiosks_page.kiosk_name_placeholder",
                  )}
                  className="mt-1"
                />
              </div>
              <div>
                <Label htmlFor="branch">
                  {t("attendance.kiosks_page.branch")}
                </Label>
                <Select value={regBranch} onValueChange={setRegBranch}>
                  <SelectTrigger id="branch" className="mt-1">
                    <SelectValue
                      placeholder={t("attendance.kiosks_page.select_branch")}
                    />
                  </SelectTrigger>
                  <SelectContent>
                    {branches?.data?.map((b) => (
                      <SelectItem key={b.public_id} value={b.public_id}>
                        {b.name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
              <div>
                <Label htmlFor="admin-pin">
                  {t("attendance.kiosks_page.admin_pin")}
                </Label>
                <Input
                  id="admin-pin"
                  type="password"
                  autoComplete="new-password"
                  value={regPin}
                  onChange={(e) =>
                    setRegPin(e.target.value.replace(/\D/g, "").slice(0, 8))
                  }
                  placeholder={t(
                    "attendance.kiosks_page.admin_pin_placeholder",
                  )}
                  maxLength={8}
                  className="mt-1 font-mono tracking-widest"
                />
              </div>
              <div>
                <Label htmlFor="device-identifier">
                  {t("attendance.kiosks_page.device_identifier")}
                </Label>
                <Input
                  id="device-identifier"
                  value={regDevice}
                  onChange={(e) => setRegDevice(e.target.value)}
                  autoComplete="off"
                  spellCheck={false}
                  autoCapitalize="none"
                  placeholder={t(
                    "attendance.kiosks_page.device_identifier_placeholder",
                  )}
                  className="mt-1"
                />
              </div>
            </div>
            <DialogFooter>
              <Button variant="outline" onClick={() => setShowRegister(false)}>
                {t("common.cancel")}
              </Button>
              <Button
                onClick={handleRegister}
                disabled={
                  !regName ||
                  !regBranch ||
                  regPin.length < 4 ||
                  register.isPending
                }
              >
                {register.isPending && (
                  <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                )}
                {t("attendance.kiosks_page.register")}
              </Button>
            </DialogFooter>
          </DialogContent>
        </Dialog>

        {/* Token Display Dialog */}
        <Dialog
          open={!!showToken}
          onOpenChange={(open) => !open && setShowToken(null)}
        >
          <DialogContent>
            <DialogHeader>
              <DialogTitle className="flex items-center gap-2">
                <KeyRound className="h-5 w-5" />{" "}
                {t("attendance.kiosks_page.kiosk_token")}
              </DialogTitle>
              <DialogDescription>
                {t("attendance.kiosks_page.token_desc")}
              </DialogDescription>
            </DialogHeader>
            <div className="relative">
              <Input
                value={showToken ?? ""}
                readOnly
                autoComplete="off"
                spellCheck={false}
                autoCapitalize="none"
                className="font-mono text-xs pr-16"
                onClick={(e) => (e.target as HTMLInputElement).select()}
              />
              <Button
                variant="ghost"
                size="sm"
                className="absolute right-1 top-1 h-7"
                onClick={() => showToken && copyToken(showToken)}
              >
                {copiedToken ? (
                  <>
                    <CheckCircle2 className="mr-1 h-3 w-3 text-success" />{" "}
                    {t("attendance.kiosks_page.copied")}
                  </>
                ) : (
                  <>
                    <Copy className="mr-1 h-3 w-3" />{" "}
                    {t("attendance.kiosks_page.copy")}
                  </>
                )}
              </Button>
            </div>
            <DialogFooter>
              <Button onClick={() => setShowToken(null)}>
                {t("attendance.kiosks_page.done")}
              </Button>
            </DialogFooter>
          </DialogContent>
        </Dialog>
        {confirmDialog}
      </div>
    </RoleGate>
  );
}
