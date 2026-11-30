"use client";

import { useState } from "react";
import { Loader2, Wand2 } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Badge } from "@/components/ui/badge";
import { QueryBoundary } from "@/components/patterns/QueryBoundary";
import { HowItWorks } from "@/components/patterns/SettingRow";
import { FormField } from "@/components/patterns/FormField";
import { FormErrorSummary } from "@/components/patterns/FormErrorSummary";
import { useUnsavedChangesWarning } from "@/lib/hooks/useUnsavedChangesWarning";
import { useSaveStatus } from "@/components/shared/save-status";
import { useT } from "@/lib/i18n/useT";
import { usePermissions } from "@/lib/hooks/usePermissions";
import { apiErrorMessage } from "@/lib/api/error-message";
import { toast } from "sonner";
import {
  useOvertimeRates,
  useUpdateOvertimeRates,
  type OvertimeRates,
} from "../api";

type RateKey = keyof OvertimeRates;

const ORDER: RateKey[] = [
  "normal",
  "night",
  "rest_day",
  "holiday",
  "holiday_night",
];

export function OvertimeRatesCard() {
  const { t } = useT();
  const query = useOvertimeRates();
  // The statutory minimums (Labour Proclamation 1156/2019 Art. 68(1)), as the
  // API resolves them for this organisation: `overtime.minimum_rates`. The
  // API also rejects anything below them; no copy of the law is kept here.
  const minimum = (key: RateKey): number => query.data?.defaults[key] ?? 0;
  const updateRates = useUpdateOvertimeRates();
  const { announceSaved, announceError } = useSaveStatus();
  // Reading the rates takes `payroll.viewConfig`; saving takes
  // `payroll.manageConfig`.
  const canManage = usePermissions().can.managePayrollConfig;

  const [form, setForm] = useState<Record<RateKey, string> | null>(null);
  const [errors, setErrors] = useState<Partial<Record<RateKey, string>>>({});
  const [summary, setSummary] = useState<string | null>(null);

  // Seed the inputs once the saved rates arrive, and whenever they change
  // underneath us (another tab, a refetch after save). Adjusting state during
  // render avoids an extra effect commit — see
  // https://react.dev/learn/you-might-not-need-an-effect.
  const rates = query.data?.rates;
  const [prevRates, setPrevRates] = useState(rates);
  if (rates && rates !== prevRates) {
    setPrevRates(rates);
    setForm({
      normal: String(rates.normal),
      night: String(rates.night),
      rest_day: String(rates.rest_day),
      holiday: String(rates.holiday),
      holiday_night: String(rates.holiday_night),
    });
  }

  // Differs from the saved rates, not merely touched. A save refetches the
  // rates, which reseeds the form above, so it is clean again afterwards.
  useUnsavedChangesWarning(
    form !== null &&
      rates !== undefined &&
      ORDER.some((key) => form[key] !== String(rates[key])),
  );

  const labels: Record<RateKey, string> = {
    normal: t("payroll_config.ot_normal", "Ordinary day"),
    night: t("payroll_config.ot_night", "Night (22:00 to 06:00)"),
    rest_day: t("payroll_config.ot_rest_day", "Weekly rest day"),
    holiday: t("payroll_config.ot_holiday", "Public holiday"),
    holiday_night: t("payroll_config.ot_holiday_night", "Holiday night"),
  };

  function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    if (!form) return;

    // The minimums are the statutory multipliers, not house preference: a rate
    // below them underpays overtime and is a labour-law problem, not a typo.
    // The `min` attribute alone left that to a browser bubble that is not
    // translated, not styled, and gone the moment the field is touched.
    const next: Partial<Record<RateKey, string>> = {};
    for (const key of ORDER) {
      const value = Number(form[key]);
      if (form[key] === "" || Number.isNaN(value)) {
        next[key] = t("validation.required", "This field is required");
      } else if (value < minimum(key)) {
        next[key] = t(
          "payroll_config.rate_below_minimum",
          "Cannot be below the statutory minimum of :min×",
          { min: minimum(key) },
        );
      } else if (value > 10) {
        next[key] = t("payroll_config.rate_above_max", "Cannot be above 10×");
      }
    }

    setErrors(next);
    const invalid = Object.keys(next).length > 0;
    setSummary(
      invalid
        ? t(
            "payroll_config.rates_invalid",
            "Check the highlighted rates before saving.",
          )
        : null,
    );
    if (invalid) return;

    updateRates.mutate(
      {
        normal: Number(form.normal),
        night: Number(form.night),
        rest_day: Number(form.rest_day),
        holiday: Number(form.holiday),
        holiday_night: Number(form.holiday_night),
      },
      {
        onSuccess: () => {
          toast.success(t("payroll_config.ot_saved", "Overtime rates updated"));
          announceSaved(t("payroll_config.ot_saved", "Overtime rates updated"));
        },
        onError: (err) => {
          const message = apiErrorMessage(
            err,
            t("payroll_config.ot_save_failed", "Could not save rates"),
          );
          toast.error(message);
          announceError(err, message);
        },
      },
    );
  }

  // Only fills the form: nothing is saved until Save is pressed, and the
  // button and toast say so ("Reset to defaults" read as if it had already
  // happened).
  function fillDefaults() {
    const defaults = query.data?.defaults;
    if (!defaults) return;

    setForm({
      normal: String(defaults.normal),
      night: String(defaults.night),
      rest_day: String(defaults.rest_day),
      holiday: String(defaults.holiday),
      holiday_night: String(defaults.holiday_night),
    });
    setErrors({});
    setSummary(null);
    toast.info(
      t(
        "payroll_config.defaults_filled",
        "Defaults filled in. Save to apply them.",
      ),
    );
  }

  return (
    <Card>
      <CardHeader>
        <div className="flex flex-wrap items-center gap-2">
          <CardTitle className="text-base">
            {t("payroll_config.overtime_rates", "Overtime rates")}
          </CardTitle>
          {query.data && !query.data.is_customized && (
            <Badge variant="outline">
              {t("payroll_config.using_defaults", "Using defaults")}
            </Badge>
          )}
        </div>
        <p className="mt-1 text-sm text-muted-foreground">
          {t(
            "payroll_config.overtime_rates_desc",
            "Multipliers applied to the hourly rate.",
          )}
        </p>
        <HowItWorks className="mt-1">
          {t(
            "payroll_config.overtime_rates_details",
            "The Labour Proclamation minimums cannot be reduced.",
          )}
        </HowItWorks>
      </CardHeader>

      <CardContent>
        <QueryBoundary query={query} isEmpty={() => false}>
          {() =>
            form && (
              <form onSubmit={handleSubmit} className="space-y-4" noValidate>
                <FormErrorSummary message={summary} />

                <div className="grid gap-4 sm:grid-cols-2">
                  {ORDER.map((key) => (
                    <FormField
                      key={key}
                      id={`ot_${key}`}
                      label={labels[key]}
                      required
                      hint={t("payroll_config.minimum_rate", "Minimum :rate×", {
                        rate: minimum(key),
                      })}
                      error={errors[key]}
                    >
                      <Input
                        type="number"
                        step="0.05"
                        min={minimum(key)}
                        max="10"
                        value={form[key]}
                        onChange={(e) => {
                          const value = e.target.value;
                          setForm((p) => (p ? { ...p, [key]: value } : p));
                          // Clear this field's error on edit; the rest are
                          // independent, so nothing else needs re-checking
                          // until the next submit.
                          setErrors((p) =>
                            p[key] ? { ...p, [key]: undefined } : p,
                          );
                        }}
                        className="mt-1 font-mono"
                        disabled={!canManage}
                      />
                    </FormField>
                  ))}
                </div>

                {canManage && (
                  <div className="flex justify-end gap-2">
                    <Button
                      type="button"
                      variant="outline"
                      onClick={fillDefaults}
                    >
                      <Wand2 className="mr-2 h-4 w-4" />
                      {t(
                        "payroll_config.fill_defaults",
                        "Fill in the defaults",
                      )}
                    </Button>
                    <Button type="submit" disabled={updateRates.isPending}>
                      {updateRates.isPending && (
                        <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                      )}
                      {t("common.save", "Save")}
                    </Button>
                  </div>
                )}
              </form>
            )
          }
        </QueryBoundary>
      </CardContent>
    </Card>
  );
}
