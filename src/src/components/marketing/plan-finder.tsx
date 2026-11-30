"use client";

import { useId, useState } from "react";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { intlLocale } from "@/lib/i18n/config";
import { useT } from "@/lib/i18n/useT";
import type { Plan } from "@/features/billing/plans";

/**
 * The smallest plan whose employee limit covers `count`.
 *
 * Plans are cut by employee count, so one number answers "which one". A plan
 * with no `max_employees` has no ceiling and is the top tier: it fits anything
 * the others cannot. Returns null for a count that is not a positive whole
 * number, so an empty or half-typed field names no plan.
 */
export function findPlan(plans: Plan[], count: number): Plan | null {
  if (!Number.isInteger(count) || count < 1) return null;

  const ordered = [...plans].sort(
    (a, b) =>
      (a.max_employees ?? Number.POSITIVE_INFINITY) -
      (b.max_employees ?? Number.POSITIVE_INFINITY),
  );

  return (
    ordered.find((p) => p.max_employees === null || count <= p.max_employees) ??
    null
  );
}

export function PlanFinder({
  plans,
  priceText,
  onFit,
}: {
  plans: Plan[];
  /** The plan's price as the cards print it, e.g. "999 ETB/month" or "Free". */
  priceText: (plan: Plan) => string;
  /** Called with the fitting plan's slug, or null when none is named. */
  onFit: (slug: string | null) => void;
}) {
  const { t, locale } = useT();
  const inputId = useId();
  const [value, setValue] = useState("");

  const count = value === "" ? 0 : Number(value);
  const plan = findPlan(plans, count);

  return (
    <div className="mx-auto mb-10 max-w-md text-center">
      <Label htmlFor={inputId} className="text-sm font-medium">
        {t("marketing.pricing_page.finder_label", "How many employees?")}
      </Label>
      <Input
        id={inputId}
        type="text"
        inputMode="numeric"
        autoComplete="off"
        maxLength={7}
        value={value}
        onChange={(e) => {
          const digits = e.target.value.replace(/\D/g, "");
          setValue(digits);
          onFit(
            findPlan(plans, digits === "" ? 0 : Number(digits))?.slug ?? null,
          );
        }}
        className="mx-auto mt-2 h-11 w-40 text-center"
      />
      <p role="status" aria-live="polite" className="mt-3 min-h-6 text-sm">
        {plan
          ? t(
              "marketing.pricing_page.finder_result",
              "For :count employees: :plan, :price",
              {
                count: new Intl.NumberFormat(
                  intlLocale(locale, "en-ET"),
                ).format(count),
                plan: t(`marketing.pricing_page.${plan.slug}`, plan.name),
                price: priceText(plan),
              },
            )
          : ""}
      </p>
    </div>
  );
}
