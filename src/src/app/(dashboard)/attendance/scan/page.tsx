"use client";

import { Alert } from "@/components/ui/alert";
import { currentFix, punchSignals } from "@/lib/attendance/punch-signals";
import { useEffect, useRef, useState } from "react";
import { useRouter } from "next/navigation";
import {
  Camera,
  CameraOff,
  CheckCircle2,
  Keyboard,
  XCircle,
  ArrowLeft,
  LogIn,
  LogOut,
} from "lucide-react";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import {
  usePunchSigner,
  useAttendanceDevice,
  useMyShift,
  useScanQr,
} from "@/features/attendance/api";
import { DayNote } from "@/features/attendance/components/day-note";
import {
  punchOutcomeText,
  type PunchOutcomeText,
} from "@/features/attendance/punch-outcome";
import { useDateFormatters } from "@/lib/hooks/useTenantTimezone";
import type { DeviceProof } from "@/lib/attendance/passkey";
import { cn } from "@/lib/utils";
import { nextPunch } from "@/lib/attendance/next-punch";
import { useT } from "@/lib/i18n/useT";
import { toast } from "sonner";
import { apiErrorDetail } from "@/lib/api/error-message";

type Status =
  "idle" | "scanning" | "verifying" | "success" | "error" | "camera_denied";

export default function QrScanPage() {
  const { t } = useT();
  const { formatTime } = useDateFormatters();
  const { data: shift } = useMyShift();
  const router = useRouter();
  // Starts on the punch the day is waiting for, as the phone screen does:
  // someone checked in on the phone this morning scans to check out. The
  // selector still overrides it.
  const [chosen, setType] = useState<"check_in" | "check_out" | null>(null);
  const type =
    chosen ?? (nextPunch(shift) === "check_out" ? "check_out" : "check_in");
  const [status, setStatus] = useState<Status>("idle");
  const [message, setMessage] = useState("");
  // What the punch came to: late, early, or already on record by another method.
  const [outcome, setOutcome] = useState<PunchOutcomeText | null>(null);
  const [manualToken, setManualToken] = useState("");
  const [showManual, setShowManual] = useState(false);
  const readerRef = useRef<HTMLDivElement | null>(null);
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  const scannerRef = useRef<any>(null);
  const scan = useScanQr();
  const { data: deviceState } = useAttendanceDevice();
  const signPunch = usePunchSigner(deviceState);
  // Signed when the person taps to scan: the phone shows its prompt only after
  // a tap, and the camera finding the code is not one. The challenge lasts
  // three minutes, long enough to point the camera.
  const proofRef = useRef<DeviceProof | undefined>(undefined);

  async function signFirst(): Promise<boolean> {
    const signed = await signPunch();
    proofRef.current = signed.proof;
    if (signed.stop) {
      toast.error(
        t(
          "device.sign_cancelled",
          "Unlock your phone when it asks, to confirm it is you.",
        ),
      );
    }
    return !signed.stop;
  }

  // Teardown reads the ref directly instead of calling the component-scoped
  // `stopScanner()` declared further down. That worked only through function
  // hoisting, which the compiler cannot see as safe ("Cannot access variable
  // before it is declared") — and an unmount cleanup cannot await a promise
  // anyway, so the async helper was never the right shape here.
  useEffect(() => {
    return () => {
      const scanner = scannerRef.current;
      if (!scanner) return;

      scannerRef.current = null;

      Promise.resolve(scanner.stop())
        .catch(() => {
          /* already stopped, or the camera track is gone */
        })
        .finally(() => {
          try {
            scanner.clear();
          } catch {
            /* the reader node is unmounted; nothing to clear */
          }
        });
    };
  }, []);

  async function startScanner() {
    if (!(await signFirst())) return;
    setStatus("scanning");
    try {
      const { Html5Qrcode } = await import("html5-qrcode");
      if (!readerRef.current) return;
      const scanner = new Html5Qrcode("qr-reader");
      scannerRef.current = scanner;
      await scanner.start(
        { facingMode: "environment" },
        { fps: 10, qrbox: { width: 250, height: 250 } },
        async (decodedText: string) => {
          await stopScanner();
          await verifyToken(decodedText);
        },
        () => {
          /* ignore per-frame failures */
        },
      );
    } catch (err) {
      console.error(err);
      toast.error(t("attendance.scan_page.camera_unavailable"));
      setStatus("camera_denied");
    }
  }

  async function stopScanner() {
    if (scannerRef.current) {
      try {
        await scannerRef.current.stop();
        scannerRef.current.clear();
      } catch {
        /* ignore */
      }
      scannerRef.current = null;
    }
  }

  async function handleManualSubmit(e: React.FormEvent) {
    e.preventDefault();
    const token = manualToken.trim();
    if (!token) return;
    if (!(await signFirst())) return;
    await verifyToken(token);
  }

  async function verifyToken(qrToken: string) {
    setStatus("verifying");
    try {
      // Where the code was scanned: a photographed or forwarded code works
      // from anywhere until it expires, so the phone's own location is what
      // shows it was scanned at the branch. Sent when the phone gives one.
      const fix = await currentFix();
      const data = await scan.mutateAsync({
        qr_token: qrToken,
        type,
        idempotency_key: crypto.randomUUID(),
        ...(fix
          ? {
              latitude: fix.latitude,
              longitude: fix.longitude,
              accuracy: fix.accuracy,
            }
          : {}),
        ...punchSignals(fix),
        ...(proofRef.current ? { device_proof: proofRef.current } : {}),
      });
      proofRef.current = undefined;
      const empName = data.employee?.name ?? t("attendance.employee");
      setOutcome(punchOutcomeText(data.outcome, t, formatTime));
      setStatus("success");
      setMessage(
        `${type === "check_in" ? t("attendance.scan_page.welcome") : t("attendance.scan_page.goodbye")}, ${empName}!`,
      );
      setTimeout(() => router.push("/attendance"), 3000);
    } catch (err: unknown) {
      setMessage(
        apiErrorDetail(err) ?? t("attendance.scan_page.invalid_or_expired"),
      );
      setStatus("error");
    }
  }

  const manualEntryForm = (
    <div className="space-y-3">
      <label
        htmlFor="qr-manual-token"
        className="flex items-center gap-2 text-sm font-medium"
      >
        <Keyboard className="h-4 w-4" />
        {t("attendance.scan_page.manual_entry_label")}
      </label>
      <form onSubmit={handleManualSubmit} className="flex gap-2">
        <Input
          id="qr-manual-token"
          value={manualToken}
          onChange={(e) => setManualToken(e.target.value)}
          placeholder={t("attendance.scan_page.manual_entry_placeholder")}
          className="flex-1 font-mono"
        />
        <Button type="submit" disabled={!manualToken.trim()}>
          {t("attendance.scan_page.submit")}
        </Button>
      </form>
    </div>
  );

  return (
    <div className="space-y-6">
      <div className="mx-auto max-w-md space-y-4">
        {shift && !shift.policy.qr_enabled && (
          <Alert variant="warning" role="status">
            {t(
              "attendance.punch.qr_off",
              "QR check-in is turned off where you work. Use the check-in your organisation provides.",
            )}
          </Alert>
        )}
        <DayNote
          day={shift?.day}
          checkedInAt={
            shift?.attendance.status === "checked_in"
              ? shift.attendance.check_in
              : null
          }
        />
        {/* Type selector */}
        <div className="flex rounded-xl border-2 p-1">
          <button
            onClick={() => setType("check_in")}
            disabled={status === "verifying" || status === "success"}
            className={cn(
              "flex-1 rounded-lg py-2 font-semibold transition-all flex items-center justify-center gap-2",
              type === "check_in"
                ? "bg-success text-success-foreground"
                : "text-muted-foreground",
            )}
          >
            <LogIn className="h-4 w-4" /> {t("common.check_in")}
          </button>
          <button
            onClick={() => setType("check_out")}
            disabled={status === "verifying" || status === "success"}
            className={cn(
              "flex-1 rounded-lg py-2 font-semibold transition-all flex items-center justify-center gap-2",
              type === "check_out"
                ? "bg-warning text-warning-foreground"
                : "text-muted-foreground",
            )}
          >
            <LogOut className="h-4 w-4" /> {t("common.check_out")}
          </button>
        </div>

        {/* Result states. The two wrappers stay mounted so the result is text
            arriving inside a live region, which a screen reader announces;
            `empty:mb-0` keeps an empty one from adding a gap. */}
        <div role="status" className="empty:mb-0">
          {status === "success" && (
            <Card className="border-success-edge">
              <CardContent className="p-8 text-center space-y-3">
                <CheckCircle2 className="mx-auto h-16 w-16 text-success animate-in zoom-in" />
                <p className="text-xl font-bold">{message}</p>
                {outcome && (
                  <div className="space-y-1">
                    <p className="font-medium">{outcome.title}</p>
                    {outcome.hint && (
                      <p className="text-sm text-muted-foreground">
                        {outcome.hint}
                      </p>
                    )}
                  </div>
                )}
                <p className="text-xs text-muted-foreground">
                  {t("attendance.mobile_page.redirecting")}
                </p>
              </CardContent>
            </Card>
          )}
        </div>

        <div role="alert" className="empty:mb-0">
          {status === "error" && (
            <Card className="border-destructive-edge">
              <CardContent className="p-8 text-center space-y-3">
                <XCircle className="mx-auto h-16 w-16 text-destructive animate-in zoom-in" />
                <p className="font-semibold">{message}</p>
                <Button
                  variant="outline"
                  size="sm"
                  onClick={() => {
                    setStatus("idle");
                    setMessage("");
                  }}
                >
                  {t("attendance.scan_page.try_again")}
                </Button>
              </CardContent>
            </Card>
          )}
        </div>

        {status === "camera_denied" && (
          <Card className="border-warning-edge">
            <CardContent className="p-6 space-y-4">
              <div className="flex flex-col items-center text-center space-y-3">
                <div className="flex h-16 w-16 items-center justify-center rounded-2xl bg-warning-soft">
                  <CameraOff className="h-8 w-8 text-warning" />
                </div>
                <p className="font-semibold">
                  {t("attendance.scan_page.camera_denied_title")}
                </p>
                <p className="text-sm text-muted-foreground max-w-xs">
                  {t("attendance.scan_page.camera_denied_description")}
                </p>
              </div>

              <div className="border-t pt-4">{manualEntryForm}</div>

              <Button
                variant="outline"
                size="sm"
                onClick={() => {
                  setStatus("idle");
                  setManualToken("");
                }}
                className="w-full"
              >
                <Camera className="mr-2 h-4 w-4" />
                {t("attendance.scan_page.retry_camera")}
              </Button>
            </CardContent>
          </Card>
        )}

        {(status === "idle" ||
          status === "scanning" ||
          status === "verifying") && (
          <Card>
            <CardContent className="p-4">
              <div
                id="qr-reader"
                ref={readerRef}
                className={cn(
                  "w-full overflow-hidden rounded-lg",
                  status !== "scanning" && "hidden",
                )}
              />
              {status === "idle" && (
                <div className="flex flex-col items-center justify-center py-12 text-center space-y-4">
                  <div className="flex h-20 w-20 items-center justify-center rounded-2xl bg-primary/10">
                    <Camera className="h-10 w-10 text-primary" />
                  </div>
                  <p className="text-sm text-muted-foreground max-w-xs">
                    {t("attendance.scan_page.tap_to_start")}
                  </p>
                  <Button onClick={startScanner}>
                    <Camera className="mr-2 h-4 w-4" />{" "}
                    {t("attendance.scan_page.start_scanner")}
                  </Button>
                  <Button
                    variant="ghost"
                    size="sm"
                    onClick={() => setShowManual((v) => !v)}
                    aria-expanded={showManual}
                    aria-controls="qr-manual-entry"
                  >
                    <Keyboard className="mr-2 h-4 w-4" />
                    {t("attendance.scan_page.manual_entry_label")}
                  </Button>
                </div>
              )}
              {status === "idle" && showManual && (
                <div id="qr-manual-entry" className="border-t pt-4">
                  {manualEntryForm}
                </div>
              )}
              <div role="status">
                {status === "verifying" && (
                  <p className="text-center text-sm text-muted-foreground py-4">
                    {t("attendance.scan_page.verifying")}
                  </p>
                )}
              </div>
            </CardContent>
          </Card>
        )}

        <Button
          variant="ghost"
          size="sm"
          onClick={() => router.back()}
          className="w-full"
        >
          <ArrowLeft className="mr-2 h-4 w-4" /> {t("common.back")}
        </Button>
      </div>
    </div>
  );
}
