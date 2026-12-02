"use client";

import { useState } from "react";
import Link from "next/link";
import {
  BookOpen,
  Webhook,
  Plus,
  Trash2,
  Copy,
  Send,
  Loader2,
  History,
  Pencil,
} from "lucide-react";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { Badge } from "@/components/ui/badge";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
  DialogFooter,
} from "@/components/ui/dialog";
import { Checkbox } from "@/components/ui/checkbox";
import { Label } from "@/components/ui/label";
import { PageActions } from "@/components/shared/page-actions";
import { EmptyState } from "@/components/shared/empty-state";
import { RoleGate } from "@/components/shared/role-gate";
import { WebhookDeliveriesDialog } from "@/features/webhooks/webhook-deliveries-dialog";
import { FormField } from "@/components/patterns/FormField";
import { FormErrorSummary } from "@/components/patterns/FormErrorSummary";
import { QueryBoundary } from "@/components/patterns/QueryBoundary";
import { ConfirmDialog } from "@/components/shared/confirm-dialog";
import {
  WEBHOOK_EVENTS,
  type WebhookEvent,
  useCreateWebhook,
  useDeleteWebhook,
  useUpdateWebhook,
  useTestWebhook,
  useWebhooks,
  type Webhook as WebhookEntry,
} from "@/features/webhooks/api";
import { usePermissions } from "@/lib/hooks/usePermissions";
import { useDateFormatters } from "@/lib/hooks/useTenantTimezone";
import { useSaveStatus } from "@/components/shared/save-status";
import { useUnsavedChangesWarning } from "@/lib/hooks/useUnsavedChangesWarning";
import { useT } from "@/lib/i18n/useT";
import { useZodForm } from "@/lib/forms/use-zod-form";
import { rules, fieldMessage } from "@/lib/forms/rules";
import { statusBadgeClass } from "@/lib/utils/status-colors";
import { toast } from "sonner";
import { z } from "zod";
import { PlanFeatureNotice } from "@/components/shared/plan-feature-notice";
import { usePlanFeatures } from "@/features/auth/api";
import { Switch } from "@/components/ui/switch";
import { apiErrorMessage } from "@/lib/api/error-message";

const webhookSchema = z.object({
  url: rules.url(),
  // A webhook subscribed to nothing is silently inert: it is created, listed as
  // Active, and never fires. The server rejects an empty list; without this the
  // user only found out via a toast that named no field.
  events: z
    .array(z.enum(WEBHOOK_EVENTS))
    .min(1, "webhooks_page.events_required"),
});
type WebhookValues = z.infer<typeof webhookSchema>;

export default function WebhooksPage() {
  const { t } = useT();
  const { formatDateTime } = useDateFormatters();
  const [createOpen, setCreateOpen] = useState(false);
  const [newSecret, setNewSecret] = useState<string | null>(null);
  const [deliveriesFor, setDeliveriesFor] = useState<WebhookEntry | null>(null);
  const [deleting, setDeleting] = useState<WebhookEntry | null>(null);
  // The webhook being edited; null while the dialog creates one.
  const [editing, setEditing] = useState<WebhookEntry | null>(null);

  const {
    register,
    submit,
    reset,
    watch,
    setValue,
    rootError,
    formState: { errors, isSubmitting, isDirty },
  } = useZodForm<WebhookValues>({
    schema: webhookSchema,
    defaultValues: { url: "", events: [] },
  });

  // The dialog is the form. Saving or closing it resets the form, so what is
  // left unsaved is exactly what a reload would lose.
  useUnsavedChangesWarning(createOpen && isDirty);
  const { announceSaved, announceError } = useSaveStatus();

  const selectedEvents = watch("events");

  const webhooksQuery = useWebhooks();
  const createWebhook = useCreateWebhook();
  // Creating and editing webhooks needs the plan's `webhooks` feature (N66).
  const hasWebhooks = usePlanFeatures().has("webhooks");
  const { can } = usePermissions();
  const deleteWebhook = useDeleteWebhook();
  const updateWebhook = useUpdateWebhook();
  const testWebhook = useTestWebhook();

  // No `onError` toast: `submit` reports a failed create inside the dialog —
  // inline on the offending field for a 422, in the summary otherwise. A toast
  // would duplicate it and then vanish, which is what previously left the user
  // with a dialog full of rejected input and no explanation.
  async function create(values: WebhookValues) {
    if (editing) {
      await updateWebhook.mutateAsync({
        publicId: editing.public_id,
        ...values,
      });
      closeDialog();
      toast.success(t("webhooks_page.updated", "Webhook updated"));
      announceSaved(t("webhooks_page.updated", "Webhook updated"));
      return;
    }
    const created = await createWebhook.mutateAsync(values);
    setNewSecret(created.secret);
    closeDialog();
    toast.success(t("webhooks_page.created"));
    announceSaved(t("webhooks_page.created"));
  }

  function openEdit(webhook: WebhookEntry) {
    setEditing(webhook);
    reset({ url: webhook.url, events: webhook.events as WebhookEvent[] });
    setCreateOpen(true);
  }

  function closeDialog() {
    setCreateOpen(false);
    setEditing(null);
    reset({ url: "", events: [] });
  }

  // Re-enabling is the recovery after a receiver's outage: the delivery job
  // switches a webhook off after repeated failures (audit N71).
  function setActive(webhook: WebhookEntry, isActive: boolean) {
    updateWebhook.mutate(
      { publicId: webhook.public_id, is_active: isActive },
      {
        onSuccess: () => {
          toast.success(
            isActive
              ? t("webhooks_page.enabled", "Webhook enabled")
              : t("webhooks_page.disabled", "Webhook disabled"),
          );
          announceSaved(
            isActive
              ? t("webhooks_page.enabled", "Webhook enabled")
              : t("webhooks_page.disabled", "Webhook disabled"),
          );
        },
        onError: (err) => {
          const message = apiErrorMessage(err, t("common.action_failed"));
          toast.error(message);
          announceError(err, message);
        },
      },
    );
  }

  // Deleting stops deliveries to the endpoint for good, so it is confirmed —
  // it used to fire on one click of the row's icon, silently on failure.
  function confirmDelete() {
    if (!deleting) return;
    deleteWebhook.mutate(deleting.public_id, {
      onSuccess: () => {
        toast.success(t("webhooks_page.deleted"));
        announceSaved(t("webhooks_page.deleted"));
        setDeleting(null);
      },
      onError: (err) => {
        const message = apiErrorMessage(err, t("common.action_failed"));
        toast.error(message);
        announceError(err, message);
      },
    });
  }

  function sendTest(publicId: string) {
    testWebhook.mutate(publicId, {
      onSuccess: () => {
        toast.success(t("webhooks_page.test_dispatched"));
        announceSaved(t("webhooks_page.test_dispatched"));
      },
      onError: (err) => {
        const message = apiErrorMessage(err, t("webhooks_page.test_failed"));
        toast.error(message);
        announceError(err, message);
      },
    });
  }

  function toggleEvent(event: WebhookEvent) {
    const next = selectedEvents.includes(event)
      ? selectedEvents.filter((e) => e !== event)
      : [...selectedEvents, event];
    // `shouldValidate` so ticking the first box clears the "choose at least
    // one" error immediately, rather than leaving it up until the next submit.
    setValue("events", next, { shouldValidate: true, shouldDirty: true });
  }

  function copySecret() {
    if (!newSecret) return;
    navigator.clipboard.writeText(newSecret).then(
      () => toast.success(t("webhooks_page.secret_copied")),
      () => toast.error(t("common.action_failed")),
    );
  }

  return (
    <RoleGate anyPermission={["manageWebhooks"]}>
      <div className="space-y-6">
        <PageActions
          actions={
            <>
              {/* The reference is served to holders of apikey.manage. */}
              {can.manageApiKeys && (
                <Button variant="outline" asChild>
                  <Link href="/settings/api-keys/reference#webhooks">
                    <BookOpen className="mr-2 h-4 w-4" aria-hidden="true" />{" "}
                    {t("webhooks_page.reference")}
                  </Link>
                </Button>
              )}
              {hasWebhooks && (
                <Button onClick={() => setCreateOpen(true)}>
                  <Plus className="mr-2 h-4 w-4" aria-hidden="true" />{" "}
                  {t("webhooks_page.add_webhook", "Add webhook")}
                </Button>
              )}
            </>
          }
        />

        {!hasWebhooks && <PlanFeatureNotice feature="webhooks" />}

        {/* Announces THAT a secret was made, never the secret: the live
            region holds only the hint, and it is visually hidden and out of
            flow. */}
        <p role="status" className="sr-only">
          {newSecret ? t("webhooks_page.save_secret_hint") : ""}
        </p>

        {newSecret && (
          <Card className="border-warning-edge bg-warning-soft">
            <CardContent className="p-4">
              <p className="mb-2 text-sm font-semibold text-warning-on-soft">
                {t("webhooks_page.save_secret_hint")}
              </p>
              <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                <code className="block min-w-0 flex-1 rounded bg-background px-3 py-2 text-xs font-mono break-all">
                  {newSecret}
                </code>
                <Button
                  size="sm"
                  variant="outline"
                  onClick={copySecret}
                  aria-label={t("common.copy")}
                >
                  <Copy className="h-4 w-4" aria-hidden="true" />
                </Button>
                <Button
                  size="sm"
                  variant="ghost"
                  onClick={() => {
                    setNewSecret(null);
                    createWebhook.reset();
                  }}
                >
                  {t("api_keys_page.dismiss")}
                </Button>
              </div>
            </CardContent>
          </Card>
        )}

        <QueryBoundary
          query={webhooksQuery}
          loading={
            <div className="space-y-3">
              {Array.from({ length: 3 }).map((_, i) => (
                <Skeleton key={i} className="h-24" />
              ))}
            </div>
          }
          empty={
            <EmptyState
              icon={Webhook}
              title={t("webhooks_page.no_webhooks")}
              // Without the plan feature there is no Add button, so the
              // description must not send the reader looking for one.
              description={
                hasWebhooks
                  ? t(
                      "webhooks_page.no_webhooks_desc",
                      "Add a webhook and ETHR will notify your system when employees, leave, attendance or payroll change.",
                    )
                  : t(
                      "webhooks_page.no_webhooks_desc_plan",
                      "With webhooks, ETHR notifies your system when employees, leave, attendance or payroll change.",
                    )
              }
            />
          }
        >
          {(webhooks) => (
            <div className="space-y-3">
              {webhooks.map((w) => (
                <Card key={w.public_id}>
                  <CardContent className="p-4">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                      <div className="min-w-0 flex-1 space-y-2">
                        <code className="block min-w-0 break-all font-mono text-sm text-foreground">
                          {w.url}
                        </code>
                        <div className="flex flex-wrap items-center gap-2">
                          <Badge
                            variant="outline"
                            className={
                              w.is_active
                                ? statusBadgeClass("active")
                                : statusBadgeClass("offline")
                            }
                          >
                            {w.is_active
                              ? t("webhooks_page.active")
                              : t("roles_page.inactive")}
                          </Badge>
                          {w.failure_count > 0 && (
                            <Badge
                              variant="outline"
                              className={statusBadgeClass("error")}
                            >
                              {t(
                                "webhooks_page.failures_count",
                                "Failures: :count",
                                {
                                  count: w.failure_count,
                                },
                              )}
                            </Badge>
                          )}
                        </div>
                        <div className="flex flex-wrap gap-1">
                          {w.events.map((e) => (
                            <Badge
                              key={e}
                              variant="outline"
                              className="text-caption"
                            >
                              {e}
                            </Badge>
                          ))}
                        </div>
                        {w.last_triggered_at && (
                          <p className="text-xs text-muted-foreground">
                            {t("webhooks_page.last_triggered")}:{" "}
                            {formatDateTime(w.last_triggered_at)}
                          </p>
                        )}
                      </div>
                      {/* Pending states are per webhook: one mutation object
                          serves every row, so reading `isPending` alone
                          disabled every Test button while one was sending. */}
                      <div className="flex flex-wrap items-center gap-1">
                        <Button
                          variant="ghost"
                          size="sm"
                          onClick={() => setDeliveriesFor(w)}
                          title={t("webhooks_page.deliveries_title")}
                        >
                          <History className="h-4 w-4" aria-hidden="true" />
                          <span className="sr-only">
                            {t("webhooks_page.deliveries_title")}
                          </span>
                        </Button>
                        <Button
                          variant="ghost"
                          size="sm"
                          onClick={() => sendTest(w.public_id)}
                          disabled={
                            testWebhook.isPending &&
                            testWebhook.variables === w.public_id
                          }
                          title={t("webhooks_page.send_test")}
                        >
                          {testWebhook.isPending &&
                          testWebhook.variables === w.public_id ? (
                            <Loader2
                              className="h-4 w-4 animate-spin"
                              aria-hidden="true"
                            />
                          ) : (
                            <Send className="h-4 w-4" aria-hidden="true" />
                          )}
                          <span className="sr-only">
                            {t("webhooks_page.send_test")}
                          </span>
                        </Button>
                        {hasWebhooks && (
                          <>
                            <Switch
                              checked={w.is_active}
                              onCheckedChange={(on) => setActive(w, on)}
                              disabled={
                                updateWebhook.isPending &&
                                updateWebhook.variables?.publicId ===
                                  w.public_id
                              }
                              aria-label={t(
                                "webhooks_page.active_toggle",
                                "Deliver to this webhook",
                              )}
                              className="mx-1"
                            />
                            <Button
                              variant="ghost"
                              size="sm"
                              onClick={() => openEdit(w)}
                              title={t("common.edit", "Edit")}
                            >
                              <Pencil className="h-4 w-4" aria-hidden="true" />
                              <span className="sr-only">
                                {t("common.edit", "Edit")}
                              </span>
                            </Button>
                          </>
                        )}
                        <Button
                          variant="ghost"
                          size="sm"
                          onClick={() => setDeleting(w)}
                          title={t("common.delete")}
                        >
                          <Trash2
                            className="h-4 w-4 text-destructive"
                            aria-hidden="true"
                          />
                          <span className="sr-only">{t("common.delete")}</span>
                        </Button>
                      </div>
                    </div>
                  </CardContent>
                </Card>
              ))}
            </div>
          )}
        </QueryBoundary>

        <ConfirmDialog
          open={!!deleting}
          onOpenChange={(open) => !open && setDeleting(null)}
          title={t(
            "webhooks_page.delete_confirm_title",
            "Delete this webhook?",
          )}
          description={t(
            "webhooks_page.delete_confirm_desc",
            "Deliveries to :url stop immediately. This cannot be undone.",
            { url: deleting?.url ?? "" },
          )}
          confirmLabel={t("common.delete")}
          variant="destructive"
          loading={deleteWebhook.isPending}
          onConfirm={confirmDelete}
        />

        <WebhookDeliveriesDialog
          webhookId={deliveriesFor?.public_id ?? null}
          webhookUrl={deliveriesFor?.url}
          open={!!deliveriesFor}
          onClose={() => setDeliveriesFor(null)}
        />

        <Dialog
          open={createOpen}
          onOpenChange={(open) => (open ? setCreateOpen(true) : closeDialog())}
        >
          <DialogContent className="max-w-md">
            <DialogHeader>
              <DialogTitle>
                {editing
                  ? t("webhooks_page.edit_webhook", "Edit webhook")
                  : t("webhooks_page.create_webhook", "New webhook")}
              </DialogTitle>
              <DialogDescription>
                {t(
                  "webhooks_page.create_desc",
                  "ETHR will POST a signed JSON payload to this URL each time a chosen event happens.",
                )}
              </DialogDescription>
            </DialogHeader>
            <form
              onSubmit={submit(
                create,
                t(
                  "webhooks_page.create_failed",
                  "The webhook could not be saved.",
                ),
              )}
              className="space-y-4"
              noValidate
            >
              <FormErrorSummary message={rootError} />

              <FormField
                id="webhook-url"
                label={t("webhooks_page.url")}
                required
                hint={t(
                  "webhooks_page.url_help",
                  "Must be https and reachable from the internet.",
                )}
                error={fieldMessage(t, errors.url?.message)}
              >
                <Input
                  {...register("url")}
                  type="url"
                  autoComplete="off"
                  spellCheck={false}
                  autoCapitalize="none"
                  placeholder="https://example.com/webhook"
                  className="mt-1"
                />
              </FormField>

              <FormField
                id="webhook-events"
                label={t("webhooks_page.events")}
                required
                error={fieldMessage(t, errors.events?.message)}
              >
                {(control) => (
                  // `role="group"` rather than a cloned control: the checkboxes
                  // are the input here, and there is no single element for the
                  // label to point at.
                  <div
                    {...control}
                    role="group"
                    aria-label={t("webhooks_page.events")}
                    className="mt-2 max-h-60 space-y-1 overflow-y-auto rounded-lg border p-2"
                  >
                    {WEBHOOK_EVENTS.map((event) => (
                      <div
                        key={event}
                        className="flex items-center gap-2 rounded p-1 hover:bg-muted/50"
                      >
                        <Checkbox
                          id={`webhook-event-${event}`}
                          checked={selectedEvents.includes(event)}
                          onCheckedChange={() => toggleEvent(event)}
                        />
                        <Label
                          htmlFor={`webhook-event-${event}`}
                          className="cursor-pointer font-mono text-sm font-normal"
                        >
                          {event}
                        </Label>
                      </div>
                    ))}
                  </div>
                )}
              </FormField>

              <DialogFooter>
                <Button type="button" variant="outline" onClick={closeDialog}>
                  {t("common.cancel")}
                </Button>
                {/* No longer disabled on an empty event list: a button that is
                    dead with no message next to it is indistinguishable from a
                    broken one. Submitting now says why. */}
                <Button type="submit" disabled={isSubmitting}>
                  {isSubmitting && (
                    <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                  )}
                  {editing
                    ? t("common.save", "Save")
                    : t("api_keys_page.create")}
                </Button>
              </DialogFooter>
            </form>
          </DialogContent>
        </Dialog>
      </div>
    </RoleGate>
  );
}
