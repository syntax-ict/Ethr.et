"use client";

import { useState, Suspense } from "react";
import { AuthHeading } from "@/features/auth/components/auth-heading";
import Link from "next/link";
import { useSearchParams, useRouter } from "next/navigation";
import { ArrowLeft, CheckCircle2, Loader2, Eye, EyeOff } from "lucide-react";
import { z } from "zod";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import axios from "axios";
import { FormField } from "@/components/patterns/FormField";
import { FormErrorSummary } from "@/components/patterns/FormErrorSummary";
import { useT } from "@/lib/i18n/useT";
import { useHydrated } from "@/lib/hooks/useHydrated";
import { useZodForm } from "@/lib/forms/use-zod-form";
import { rules, fieldMessage } from "@/lib/forms/rules";
import { PasswordStrengthMeter } from "@/components/shared/password-strength";
import {
  queryOrganisation,
  signInHref,
  withOrganisation,
} from "@/lib/auth/entry-organisation";
import { prepareCsrfCookie } from "@/features/auth/sign-in";
import { useAuthHostContext } from "@/lib/auth/use-auth-host-context";
import { OrgMark } from "@/components/shared/org-mark";
import { EthrSymbol } from "@/components/shared/ethr-logo";

const resetSchema = z
  .object({
    password: rules.password(),
    password_confirmation: z.string().min(1, "validation.required"),
  })
  // Reported on the confirmation field, not the password field: the password is
  // the one the user meant, so the mismatch is a defect of the copy they typed
  // second, and that is the box they need to return to.
  .refine((data) => data.password === data.password_confirmation, {
    message: "auth.passwords_no_match",
    path: ["password_confirmation"],
  });
type ResetValues = z.infer<typeof resetSchema>;

function ResetForm() {
  const params = useSearchParams();
  const router = useRouter();
  const { t } = useT();
  const hydrated = useHydrated();

  const token = params.get("token") ?? "";
  const email = params.get("email") ?? "";
  const tenant = params.get("tenant") ?? "";
  // Keeps the organisation on "Back to sign in" and "request a new link".
  const carryOrganisation = queryOrganisation(params.toString());

  const [showPassword, setShowPassword] = useState(false);
  const [done, setDone] = useState(false);
  // The organisation's own mark wherever the page is its, as on sign-in.
  const { context, tenantName, tenantBrand } = useAuthHostContext();
  const organisationName = context === "tenant" ? tenantName : null;
  const organisationLogo = tenantBrand?.logo_url;

  const {
    register,
    submit,
    watch,
    rootError,
    formState: { errors, isSubmitting },
  } = useZodForm<ResetValues>({
    schema: resetSchema,
    defaultValues: { password: "", password_confirmation: "" },
  });

  const password = watch("password");

  if (!token || !email || !tenant) {
    return (
      <div className="w-full max-w-sm text-center">
        <AuthHeading>
          {t("auth.reset_invalid_link_title", "Invalid reset link")}
        </AuthHeading>
        <p className="mt-2 text-sm text-muted-foreground">
          {t(
            "auth.reset_invalid_link_body",
            "This link is missing required information. Please request a new reset link.",
          )}
        </p>
        <Button asChild className="mt-6 w-full">
          <Link
            prefetch={false}
            href={withOrganisation("/login/forgot", carryOrganisation)}
          >
            {t("auth.reset_request_new_link", "Request new link")}
          </Link>
        </Button>
      </div>
    );
  }

  async function onSubmit(data: ResetValues) {
    // Sanctum refuses a signed-out POST with no XSRF cookie (419). This page
    // is often the first one a browser opens -- a link from an email, or a
    // bookmark -- so nothing has fetched the cookie yet. Until 2026-10-09 it
    // did not ask, and every reset and account activation opened from an
    // email failed with "Reset failed." The login and SMS forms always did.
    await prepareCsrfCookie();
    await axios.post(
      "/api/v1/auth/password/reset",
      {
        token,
        email,
        password: data.password,
        password_confirmation: data.password_confirmation,
        tenant,
      },
      {
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-Tenant": tenant,
        },
      },
    );
    setDone(true);
    setTimeout(() => router.push("/login"), 2500);
  }

  if (done) {
    return (
      <div className="w-full max-w-sm text-center">
        <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-success-soft">
          <CheckCircle2 className="h-7 w-7 text-success" />
        </div>
        <AuthHeading className="mt-4">
          {t("auth.reset_done_title", "Password reset")}
        </AuthHeading>
        <p className="mt-2 text-sm text-muted-foreground">
          {t("auth.reset_done_body", "Redirecting you to sign in…")}
        </p>
      </div>
    );
  }

  return (
    <div className="w-full max-w-sm">
      <div className="mb-8 text-center">
        {organisationName ? (
          <OrgMark
            name={organisationName}
            logoUrl={organisationLogo}
            className="mx-auto h-12 w-12"
            initialClassName="text-lg"
          />
        ) : (
          <EthrSymbol className="mx-auto h-12 w-12" />
        )}
        <AuthHeading className="mt-4">
          {t("auth.reset_title", "Set a new password")}
        </AuthHeading>
        <p className="mt-1 text-sm text-muted-foreground">
          {t("auth.reset_for_email", "For :email", { email })}
        </p>
      </div>

      <form
        method="post"
        onSubmit={submit(onSubmit, t("auth.reset_failed", "Reset failed."))}
        className="space-y-4"
        noValidate
      >
        <FormErrorSummary message={rootError} />

        <FormField
          id="password"
          label={t("auth.reset_new_password", "New password")}
          required
          error={fieldMessage(t, errors.password?.message)}
        >
          {(control) => (
            <div className="relative">
              <Input
                {...register("password")}
                {...control}
                type={showPassword ? "text" : "password"}
                autoComplete="new-password"
                autoFocus
                className="pr-10"
              />
              <button
                type="button"
                onClick={() => setShowPassword(!showPassword)}
                className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                tabIndex={-1}
                aria-label={
                  showPassword
                    ? t("auth.hide_password", "Hide password")
                    : t("auth.show_password", "Show password")
                }
              >
                {showPassword ? (
                  <EyeOff className="h-4 w-4" />
                ) : (
                  <Eye className="h-4 w-4" />
                )}
              </button>
            </div>
          )}
        </FormField>

        <div className="space-y-2">
          <PasswordStrengthMeter password={password} />
        </div>

        <FormField
          id="password_confirmation"
          label={t("auth.reset_confirm_password", "Confirm password")}
          required
          error={fieldMessage(t, errors.password_confirmation?.message)}
        >
          <Input
            {...register("password_confirmation")}
            type={showPassword ? "text" : "password"}
            autoComplete="new-password"
          />
        </FormField>

        <Button
          type="submit"
          className="w-full"
          disabled={!hydrated || isSubmitting}
        >
          {isSubmitting ? (
            <>
              <Loader2 className="mr-2 h-4 w-4 animate-spin" />{" "}
              {t("auth.reset_resetting", "Resetting…")}
            </>
          ) : (
            t("auth.reset_submit", "Reset password")
          )}
        </Button>

        <Link
          prefetch={false}
          href={signInHref(carryOrganisation)}
          className="block text-center text-sm text-muted-foreground hover:text-foreground"
        >
          <ArrowLeft className="inline h-3 w-3 mr-1" />{" "}
          {t("auth.back_to_sign_in", "Back to sign in")}
        </Link>
      </form>
    </div>
  );
}

/**
 * `useSearchParams` forces a Suspense boundary, so the inner `ResetForm` holds
 * the real form and this wrapper supplies the fallback.
 */
export function ResetPasswordForm() {
  return (
    <Suspense fallback={<ResetFormFallback />}>
      <ResetForm />
    </Suspense>
  );
}

function ResetFormFallback() {
  const { t } = useT();
  return (
    <div className="text-sm text-muted-foreground">
      {t("common.loading", "Loading...")}
    </div>
  );
}
