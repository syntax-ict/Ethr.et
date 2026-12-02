"use client";

import { Alert } from "@/components/ui/alert";
import { useCallback, useState } from "react";
import { Loader2 } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Switch } from "@/components/ui/switch";
import { FormField } from "@/components/patterns/FormField";
import { HowItWorks, SettingRow } from "@/components/patterns/SettingRow";
import { Textarea } from "@/components/ui/textarea";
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
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import type { Device, DeviceUpdate } from "@/features/devices/api";
import {
  buildDevicePayload,
  canAcceptCommands,
  canSendToEthr,
  connectionModeFor,
  EMPTY_DEVICE_FORM,
  isIpAdapter,
  MIN_SYNC_INTERVAL_MINUTES,
  SIMULATOR_IN_FORM,
  type ConnectionMode,
  type DeviceFormData,
  type DevicePayload,
} from "@/features/devices/payload";
import { useT } from "@/lib/i18n/useT";

/**
 * The one form for registering and for editing a biometric device, used by the
 * device list (Register and Edit) and by the device's own page (Edit). It is
 * built from four sections, each exported so a guided setup can place them:
 * identity, connection (by how the terminal reaches ETHR), people and
 * commands, and advanced.
 */

export type Branch = { public_id: string; name: string };

/** The state every section reads and writes. */
export interface DeviceFormState {
  form: DeviceFormData;
  patch: (changes: Partial<DeviceFormData>) => void;
  mode: "create" | "edit";
  connection: ConnectionMode;
  /** The stored device, on edit. */
  device?: Device;
}

/** What an edit starts from. The stored address and credentials are never returned, so they start blank. */
export function deviceToForm(device: Device): DeviceFormData {
  return {
    ...EMPTY_DEVICE_FORM,
    name: device.name,
    adapter_type: device.adapter_type,
    serial_number: device.serial_number ?? "",
    branch_public_id: device.branch_public_id ?? "",
    // Blank, not "80": a pre-filled default would silently replace the stored
    // port whenever only the IP is changed.
    port: "",
    auto_sync: device.auto_sync,
    sends_to_ethr:
      canSendToEthr(device.adapter_type) && device.receives_only === true,
    location_description: device.location_description ?? "",
    commands_enabled: device.commands_enabled,
    sync_interval_minutes: String(
      Math.max(MIN_SYNC_INTERVAL_MINUTES, device.sync_interval_minutes),
    ),
    timezone: device.timezone ?? "",
    webhook_ip_allowlist: (device.webhook_ip_allowlist ?? []).join("\n"),
  };
}

/**
 * How the form's terminal reaches ETHR. A stored ZKTeco or Suprema terminal
 * with no address only sends, and the server says so (`connection_mode`); the
 * form keeps it that way until an address is typed, which is how it is given
 * one. Everything else follows the adapter and the office-network switch.
 */
export function connectionOf(
  form: DeviceFormData,
  device?: Device,
): ConnectionMode {
  if (
    device &&
    device.adapter_type === form.adapter_type &&
    device.connection_mode === "push" &&
    !canSendToEthr(form.adapter_type) &&
    isIpAdapter(form.adapter_type) &&
    form.ip.trim() === ""
  ) {
    return "push";
  }
  return connectionModeFor(form);
}

/**
 * The form's state, for this form and for the guided setup that places its
 * sections. An organisation with one branch has nothing to choose, so it is
 * filled in here and Register is not held back by a question with one answer.
 */
export function useDeviceFormState(
  mode: "create" | "edit",
  device: Device | undefined,
  branches: Branch[] = [],
): DeviceFormState & { branchMissing: boolean } {
  const [form, setForm] = useState<DeviceFormData>(() =>
    device ? deviceToForm(device) : { ...EMPTY_DEVICE_FORM },
  );
  const patch = useCallback(
    (changes: Partial<DeviceFormData>) =>
      setForm((p) => ({ ...p, ...changes })),
    [],
  );

  // Derived, not copied into state by an effect: the select shows it and
  // Register sends it from the same value. An effect that filled the field
  // raced a branch list arriving after the form mounted, and the e2e wizard
  // journey saw the select show the branch while Register sent "" and was
  // refused "The branch field is required".
  const onlyBranch = branches.length === 1 ? branches[0].public_id : null;
  const effective =
    mode === "create" && onlyBranch && form.branch_public_id === ""
      ? { ...form, branch_public_id: onlyBranch }
      : form;

  // With no branch to offer the field is not drawn, and the server says why.
  const branchMissing =
    mode === "create" &&
    branches.length > 0 &&
    effective.branch_public_id === "";

  return {
    form: effective,
    patch,
    mode,
    connection: connectionOf(effective, device),
    device,
    branchMissing,
  };
}

function Section({
  title,
  children,
}: {
  title: string;
  children: React.ReactNode;
}) {
  return (
    <section className="space-y-4 rounded-lg border p-4">
      <h3 className="text-xs font-medium text-muted-foreground uppercase">
        {title}
      </h3>
      {children}
    </section>
  );
}

function SwitchRow({
  id,
  label,
  hint,
  details,
  warning,
  checked,
  onChange,
}: {
  id: string;
  label: string;
  hint: string;
  details?: string;
  warning?: string;
  checked: boolean;
  onChange: (value: boolean) => void;
}) {
  return (
    <SettingRow
      id={id}
      title={label}
      description={hint}
      details={details}
      warning={warning}
      className="rounded-lg border p-3"
    >
      <Switch checked={checked} onCheckedChange={onChange} />
    </SettingRow>
  );
}

/** One line of help, with what it leaves out closed behind "How it works". */
function HelpLine({ help, details }: { help: string; details?: string }) {
  return (
    <div className="space-y-1">
      <p className="text-sm text-muted-foreground">{help}</p>
      {details && <HowItWorks>{details}</HowItWorks>}
    </div>
  );
}

export function DeviceIdentitySection({
  state,
  branches,
  lockAdapter = false,
}: {
  state: DeviceFormState;
  branches: Branch[];
  /** The guided setup has already chosen the adapter, and Details must not undo it. */
  lockAdapter?: boolean;
}) {
  const { t } = useT();
  const { form, patch, mode } = state;
  const branchRequired = mode === "create";

  return (
    <Section title={t("device_form.section_identity")}>
      <FormField id="device-name" label={t("devices_page.device_name")}>
        <Input
          value={form.name}
          onChange={(e) => patch({ name: e.target.value })}
          required
          placeholder={t("devices_page.device_name_placeholder")}
        />
      </FormField>
      <FormField
        id="location-description"
        label={t("device_detail_page.location_description")}
      >
        <Input
          value={form.location_description}
          onChange={(e) => patch({ location_description: e.target.value })}
          placeholder={t("device_detail_page.location_placeholder")}
        />
      </FormField>
      <div className={lockAdapter ? "grid gap-4" : "grid grid-cols-2 gap-4"}>
        {!lockAdapter && (
          <FormField id="adapter-type" label={t("devices_page.adapter_type")}>
            {(control) => (
              <Select
                value={form.adapter_type}
                onValueChange={(v) => patch({ adapter_type: v })}
              >
                <SelectTrigger {...control}>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="hikvision">Hikvision</SelectItem>
                  <SelectItem value="zkteco">ZKTeco</SelectItem>
                  <SelectItem value="zkteco_adms">
                    {t("devices_page.zkteco_adms")}
                  </SelectItem>
                  <SelectItem value="suprema">Suprema</SelectItem>
                  {(SIMULATOR_IN_FORM || form.adapter_type === "mock") && (
                    <SelectItem value="mock">
                      {t("devices_page.mock_simulator")}
                    </SelectItem>
                  )}
                </SelectContent>
              </Select>
            )}
          </FormField>
        )}
        <FormField id="serial-number" label={t("devices_page.serial_number")}>
          <Input
            value={form.serial_number}
            onChange={(e) => patch({ serial_number: e.target.value })}
            autoComplete="off"
            spellCheck={false}
            autoCapitalize="none"
            placeholder={
              form.adapter_type === "zkteco_adms"
                ? t("devices_page.serial_required")
                : t("leave_page.optional")
            }
          />
        </FormField>
      </div>
      {branches.length > 0 && (
        <FormField
          id="branch"
          label={
            branchRequired
              ? t("attendance.kiosks_page.branch")
              : t("attendance.kiosks_page.branch").replace(" *", "")
          }
        >
          {(control) => (
            <Select
              value={form.branch_public_id}
              onValueChange={(v) => patch({ branch_public_id: v })}
            >
              <SelectTrigger
                {...control}
                aria-required={branchRequired || undefined}
              >
                <SelectValue
                  placeholder={t("attendance.kiosks_page.select_branch")}
                />
              </SelectTrigger>
              <SelectContent>
                {branches.map((bn) => (
                  <SelectItem key={bn.public_id} value={bn.public_id}>
                    {bn.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          )}
        </FormField>
      )}
    </Section>
  );
}

/** Whether the address and credentials are asked for: a terminal ETHR calls, or one with no address yet. */
function showsAddress(state: DeviceFormState): boolean {
  const { connection, form } = state;
  return (
    connection === "pull" ||
    (connection === "push" && !canSendToEthr(form.adapter_type))
  );
}

/**
 * Whether the address fields must be filled: always on register, and on edit
 * when the stored connection no longer fits (another vendor, or a terminal
 * that sent to ETHR and now has to be called).
 */
export function addressIsRequired(state: DeviceFormState): boolean {
  const { mode, device, form } = state;
  if (mode === "create" || !device) return true;
  if (device.adapter_type !== form.adapter_type) return true;
  if (state.connection === "push" && !canSendToEthr(form.adapter_type)) {
    return false;
  }
  return (
    canSendToEthr(device.adapter_type) &&
    device.receives_only === true &&
    !form.sends_to_ethr
  );
}

export function DeviceConnectionSection({
  state,
  hideReach = false,
}: {
  state: DeviceFormState;
  /** The guided setup has already asked whether the terminal is on the office network. */
  hideReach?: boolean;
}) {
  const { t } = useT();
  const { form, patch, connection } = state;
  const addressRequired = addressIsRequired(state);

  return (
    <Section title={t("device_form.section_connection")}>
      {connection === "adms" && (
        <HelpLine
          help={t(
            "devices_page.adms_help",
            "The terminal calls ETHR, so no address is needed.",
          )}
          details={t(
            "devices_page.adms_details",
            "It works from any office network. After registering, the device page shows what to enter on it. ETHR accepts it only from an allowed address, listed under Advanced.",
          )}
        />
      )}

      {form.adapter_type === "mock" && (
        <Alert variant="warning">
          <div className="space-y-1">
            <p>
              {t(
                "devices_page.mock_help",
                "Simulates a device locally, so no real hardware is needed.",
              )}
            </p>
            <HowItWorks>
              {t(
                "devices_page.mock_details",
                "When you pull records, it generates test attendance events from your employees.",
              )}
            </HowItWorks>
          </div>
        </Alert>
      )}

      {canSendToEthr(form.adapter_type) && !hideReach && (
        <SwitchRow
          id="device-sends-to-ethr"
          label={t("devices_page.sends_to_ethr", "On our office network")}
          hint={t(
            "devices_page.sends_to_ethr_help",
            "Sends each punch to ETHR, so no address is needed.",
          )}
          details={t(
            "devices_page.sends_to_ethr_details",
            "After registering, the device page shows what to enter on the terminal. ETHR cannot read its enrolled users, set its clock or fetch punches it missed.",
          )}
          checked={form.sends_to_ethr}
          onChange={(v) => patch({ sends_to_ethr: v })}
        />
      )}

      {isIpAdapter(form.adapter_type) && showsAddress(state) && (
        <div className="space-y-4">
          <HelpLine
            help={t(
              "devices_page.public_address_help",
              "ETHR connects to this address over the internet, so it must be public.",
            )}
            details={t(
              "devices_page.public_address_details",
              "An office-network address such as 192.168.1.100 is refused, unless this installation is configured to allow private addresses.",
            )}
          />
          {!addressRequired && (
            <HelpLine
              help={t(
                "devices_page.keep_connection_help",
                "Leave the address blank to keep the current connection settings.",
              )}
              details={t(
                "devices_page.keep_connection_details",
                "A username, password or API key changes only if you enter a new one.",
              )}
            />
          )}
          <div className="grid grid-cols-3 gap-3">
            <FormField
              id="ip-address"
              label={t("devices_page.ip_address")}
              className="col-span-2"
            >
              <Input
                value={form.ip}
                onChange={(e) => patch({ ip: e.target.value })}
                autoComplete="off"
                spellCheck={false}
                autoCapitalize="none"
                required={addressRequired}
                placeholder="203.0.113.10"
              />
            </FormField>
            <FormField id="port" label={t("devices_page.port")}>
              <Input
                value={form.port}
                onChange={(e) => patch({ port: e.target.value })}
                autoComplete="off"
                spellCheck={false}
                required={addressRequired || form.ip.trim() !== ""}
                type="number"
                min={1}
                max={65535}
              />
            </FormField>
          </div>
          <div className="grid grid-cols-2 gap-3">
            <FormField id="username" label={t("devices_page.username")}>
              <Input
                value={form.username}
                onChange={(e) => patch({ username: e.target.value })}
                autoComplete="off"
                spellCheck={false}
                autoCapitalize="none"
                placeholder={t("leave_page.optional")}
              />
            </FormField>
            <FormField id="password" label={t("auth.password")}>
              <Input
                type="password"
                value={form.password}
                onChange={(e) => patch({ password: e.target.value })}
                autoComplete="new-password"
                placeholder={t("leave_page.optional")}
              />
            </FormField>
          </div>
          {form.adapter_type === "suprema" && (
            <FormField id="api-key" label={t("devices_page.api_key")}>
              <Input
                value={form.api_key}
                onChange={(e) => patch({ api_key: e.target.value })}
                autoComplete="off"
                spellCheck={false}
                autoCapitalize="none"
                placeholder={t("devices_page.api_key_placeholder")}
              />
            </FormField>
          )}
        </div>
      )}

      {connection === "pull" && (
        <SwitchRow
          id="device-auto-sync"
          label={t("device_detail_page.auto_sync")}
          hint={t("device_detail_page.auto_sync_hint")}
          checked={form.auto_sync}
          onChange={(v) => patch({ auto_sync: v })}
        />
      )}
    </Section>
  );
}

/** Whether the commands switch is offered for what the form describes. */
export function offersCommands(state: DeviceFormState): boolean {
  const { mode, device, form } = state;
  if (mode === "edit" && device && device.adapter_type === form.adapter_type) {
    return device.accepts_commands;
  }
  return canAcceptCommands(form.adapter_type);
}

export function DevicePeopleSection({ state }: { state: DeviceFormState }) {
  const { t } = useT();
  const { form, patch } = state;

  if (!offersCommands(state)) return null;

  return (
    <Section title={t("device_form.section_people")}>
      <SwitchRow
        id="device-commands-enabled"
        label={t("device_commands.enable")}
        hint={t("device_commands.enable_help")}
        warning={t("device_commands.enable_warning")}
        checked={form.commands_enabled}
        onChange={(v) => patch({ commands_enabled: v })}
      />
    </Section>
  );
}

export function DeviceAdvancedSection({ state }: { state: DeviceFormState }) {
  const { t } = useT();
  const { form, patch, connection } = state;
  const isAdms = connection === "adms";

  return (
    <Section title={t("device_form.section_advanced")}>
      {connection === "pull" && form.auto_sync && (
        <div className="space-y-1">
          <FormField
            id="sync-interval"
            label={t("device_detail_page.sync_interval")}
            hint={t(
              "device_detail_page.sync_interval_help",
              "ETHR pulls from this terminal at most this often, and sometimes later.",
            )}
          >
            {(control) => (
              <Select
                value={form.sync_interval_minutes}
                onValueChange={(v) => patch({ sync_interval_minutes: v })}
              >
                <SelectTrigger {...control}>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="5">
                    {t("device_detail_page.every_5_min")}
                  </SelectItem>
                  <SelectItem value="10">
                    {t("device_detail_page.every_10_min")}
                  </SelectItem>
                  <SelectItem value="15">
                    {t("device_detail_page.every_15_min")}
                  </SelectItem>
                  <SelectItem value="30">
                    {t("device_detail_page.every_30_min")}
                  </SelectItem>
                  <SelectItem value="60">
                    {t("device_detail_page.every_1_hour")}
                  </SelectItem>
                </SelectContent>
              </Select>
            )}
          </FormField>
          <HowItWorks>
            {t(
              "device_detail_page.sync_interval_details",
              "It pulls when its scheduler runs. A late pull loses nothing: each punch keeps the time it happened. Use :action when you need them at once.",
              { action: t("devices_page.pull") },
            )}
          </HowItWorks>
        </div>
      )}

      <FormField
        id="device-timezone"
        label={t("device_detail_page.clock_zone", "Device clock time zone")}
        hint={t(
          "device_detail_page.clock_zone_hint",
          "The zone the device's own clock is set to. Its punch times are read in it.",
        )}
      >
        {(control) => (
          <Select
            value={form.timezone || "__org__"}
            onValueChange={(v) => patch({ timezone: v === "__org__" ? "" : v })}
          >
            <SelectTrigger {...control}>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="__org__">
                {t(
                  "device_detail_page.clock_zone_org",
                  "Same as the organisation",
                )}
              </SelectItem>
              <SelectItem value="Africa/Addis_Ababa">
                Africa/Addis_Ababa (EAT)
              </SelectItem>
              <SelectItem value="UTC">UTC</SelectItem>
            </SelectContent>
          </Select>
        )}
      </FormField>

      <div className="space-y-1">
        <FormField
          id="device-allowlist"
          label={
            isAdms
              ? t("device_form.allowlist_optional")
              : t(
                  "device_detail_page.ip_allowlist",
                  "Webhook allowed IP addresses",
                )
          }
          hint={
            isAdms
              ? t(
                  "device_form.allowlist_adms_help",
                  "One per line. This can be left empty for now.",
                )
              : t(
                  "device_detail_page.ip_allowlist_hint",
                  "One per line. A device without a webhook token is accepted only from these addresses.",
                )
          }
        >
          <Textarea
            value={form.webhook_ip_allowlist}
            onChange={(e) => patch({ webhook_ip_allowlist: e.target.value })}
            rows={2}
            autoComplete="off"
            spellCheck={false}
            autoCapitalize="none"
            placeholder="203.0.113.7"
            className="font-mono"
          />
        </FormField>
        {isAdms && (
          <HowItWorks>
            {t(
              "device_form.allowlist_adms_details",
              "With the list empty, the terminal's first call is refused. The device page then shows the address it came from, with an Allow button.",
            )}
          </HowItWorks>
        )}
      </div>
    </Section>
  );
}

interface DeviceFormCommon {
  branches: Branch[];
  isPending: boolean;
  submitLabel: string;
  onCancel: () => void;
}

/** Register sends a whole new device; Edit sends only what it changes. */
export type DeviceFormProps = DeviceFormCommon &
  (
    | {
        mode: "create";
        device?: undefined;
        onSubmit: (payload: DevicePayload) => void;
      }
    | {
        mode: "edit";
        device: Device;
        onSubmit: (payload: DeviceUpdate) => void;
      }
  );

export function DeviceForm(props: DeviceFormProps) {
  const { mode, device, branches, isPending, submitLabel, onCancel } = props;
  const { t } = useT();
  const state = useDeviceFormState(mode, device, branches);
  const { form, branchMissing } = state;

  function submit(e: React.FormEvent) {
    e.preventDefault();
    if (props.mode === "create") {
      props.onSubmit(buildDevicePayload(form, "create"));
      return;
    }
    props.onSubmit(
      buildDevicePayload(form, "edit", {
        acceptsCommands: offersCommands(state),
        sendsAllowlist: props.device.webhook_ip_allowlist !== undefined,
        adapterChanged: props.device.adapter_type !== form.adapter_type,
      }),
    );
  }

  return (
    <form onSubmit={submit} className="space-y-4">
      <DeviceIdentitySection state={state} branches={branches} />
      <DeviceConnectionSection state={state} />
      <DevicePeopleSection state={state} />
      <DeviceAdvancedSection state={state} />
      <DialogFooter>
        <Button type="button" variant="outline" onClick={onCancel}>
          {t("common.cancel")}
        </Button>
        <Button type="submit" disabled={isPending || branchMissing}>
          {isPending && <Loader2 className="mr-2 h-4 w-4 animate-spin" />}
          {submitLabel}
        </Button>
      </DialogFooter>
    </form>
  );
}

export function DeviceFormDialog({
  open,
  onOpenChange,
  title,
  ...formProps
}: Omit<DeviceFormProps, "onCancel"> & {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: string;
}) {
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-w-lg">
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
        </DialogHeader>
        <DeviceForm
          {...({
            ...formProps,
            onCancel: () => onOpenChange(false),
          } as DeviceFormProps)}
        />
      </DialogContent>
    </Dialog>
  );
}
