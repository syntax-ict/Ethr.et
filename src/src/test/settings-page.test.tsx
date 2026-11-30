import { describe, it, expect, vi, beforeEach } from "vitest";
import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import type { ReactNode } from "react";
import { http, HttpResponse } from "msw";
import { server } from "./msw/server";
import { CalendarProvider } from "@/lib/calendar/calendar-context";
import SettingsPage from "@/app/(dashboard)/settings/page";

vi.mock("sonner", () => ({
  toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() },
}));

let tab = "security";
vi.mock("next/navigation", () => ({
  useSearchParams: () => new URLSearchParams(`tab=${tab}`),
  useRouter: () => ({ push: vi.fn(), replace: vi.fn(), back: vi.fn() }),
  usePathname: () => "/settings",
}));

/** Shaped like `SettingsController::index`. */
const SETTINGS = {
  organization: {
    name: "Abay Textiles",
    subdomain: "abay",
    type: "manufacturing",
    timezone: "Africa/Addis_Ababa",
    locale: "am",
  },
  address: {
    mode: "path",
    effective_mode: "path",
    canonical_url: null,
    entry_url: "https://ethr.et/abay",
    subdomain: "abay",
    subdomain_url: "https://abay.ethr.et",
    retired_subdomains: [],
    subdomains_served: false,
    custom_domain: null,
    custom_domain_status: null,
    custom_domain_allowed: false,
    custom_domain_dns: null,
  },
  branding: {
    logo_url: null,
    assets: { logo_dark: null, mark: null, cover: null },
    theme: [],
  },
  leave: { working_days: [1, 2, 3, 4, 5] },
  payroll: {
    pay_period: "monthly",
    run_day: 25,
    fiscal_year_start_month: 1,
    pagumen_proration_strategy: "full_month",
    retirement_age: 60,
  },
  security: {
    mfa_policy: "required",
    session_timeout_minutes: 30,
    password_policy: {
      min_length: 8,
      require_uppercase: false,
      require_lowercase: false,
      require_number: false,
      require_symbol: false,
    },
    activation_code_hours: 24,
  },
  display: { calendar: "gregorian" },
  employees: { number_format: "EMP-{SEQ:4}", next_code: "EMP-0001" },
  sso: {
    is_enabled: true,
    provider: "saml",
    idp_entity_id: "https://idp.example.et/entity",
    idp_sso_url: "https://idp.example.et/sso",
    default_role: "employee",
    auto_provision: false,
    metadata_url: "https://api.ethr.et/api/v1/sso/saml/abay/metadata",
    configured: true,
    has_certificate: true,
  },
};

function me(permissions: string[], role = "tenant_admin") {
  return http.get("*/api/v1/auth/me", () =>
    HttpResponse.json({
      user: { public_id: "U1", name: "Test User", role },
      tenant: { public_id: "T1", name: "Abay", timezone: "Africa/Addis_Ababa" },
      permissions,
    }),
  );
}

function renderPage() {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
  });
  const Wrapper = ({ children }: { children: ReactNode }) => (
    <QueryClientProvider client={queryClient}>
      <CalendarProvider>{children}</CalendarProvider>
    </QueryClientProvider>
  );
  // The page reads its tab from the address (`useQueryTab`).
  window.history.replaceState(null, "", `/settings?tab=${tab}`);
  return render(<SettingsPage />, { wrapper: Wrapper });
}

beforeEach(() => {
  tab = "security";
});

describe("<SettingsPage> security tab", () => {
  it("shows the saved MFA policy and session timeout, not the defaults", async () => {
    // Both live under `security` in GET /settings; the page read them from the
    // top level, so it always showed Optional / 480 — an admin who had
    // required MFA was told it was optional.
    server.use(
      me(["settings.manage"]),
      http.get("*/api/v1/settings", () => HttpResponse.json(SETTINGS)),
    );
    renderPage();

    expect(await screen.findByLabelText("Session timeout")).toHaveValue(30);
    expect(screen.getByRole("radio", { name: "Required" })).toBeChecked();
  });

  it("saves an edited timeout as a number under settings", async () => {
    let body: unknown = null;
    server.use(
      me(["settings.manage"]),
      http.get("*/api/v1/settings", () => HttpResponse.json(SETTINGS)),
      http.put("*/api/v1/settings", async ({ request }) => {
        body = await request.json();
        return HttpResponse.json({ message: "Settings updated", settings: {} });
      }),
    );
    const user = userEvent.setup();
    renderPage();

    const timeout = await screen.findByLabelText("Session timeout");
    await user.clear(timeout);
    await user.type(timeout, "45");
    await user.click(
      screen.getByRole("button", { name: "Save security settings" }),
    );

    await waitFor(() => expect(body).not.toBeNull());
    expect(body).toEqual({ settings: { session_timeout_minutes: 45 } });
  });

  it("puts a refused timeout's reason under the field, not in a toast", async () => {
    // The API names the field; the page dropped the message and toasted
    // "Failed to save settings", so the admin could not tell what was wrong.
    server.use(
      me(["settings.manage"]),
      http.get("*/api/v1/settings", () => HttpResponse.json(SETTINGS)),
      http.put("*/api/v1/settings", () =>
        HttpResponse.json(
          {
            type: "https://ethr.et/errors/validation",
            title: "Validation Failed",
            status: 422,
            detail: "The given data was invalid.",
            errors: {
              "settings.session_timeout_minutes": [
                "The session timeout field must be between 5 and 480.",
              ],
            },
          },
          { status: 422 },
        ),
      ),
    );
    const { toast } = await import("sonner");
    const user = userEvent.setup();
    renderPage();

    const timeout = await screen.findByLabelText("Session timeout");
    await user.clear(timeout);
    await user.type(timeout, "60");
    await user.click(
      screen.getByRole("button", { name: "Save security settings" }),
    );

    expect(
      await screen.findByText(
        "The session timeout field must be between 5 and 480.",
      ),
    ).toBeInTheDocument();
    expect(timeout).toHaveAttribute("aria-invalid", "true");
    // The reason first, then the one line of help and the unit.
    expect(timeout).toHaveAccessibleDescription(
      expect.stringMatching(
        /^The session timeout field must be between 5 and 480\. /,
      ),
    );
    expect(toast.error).not.toHaveBeenCalled();
  });

  it("says what is wrong with a timeout out of range, and does not send it", async () => {
    // It used to be dropped from the request while "Settings saved" was
    // toasted and the field reverted.
    let sent = false;
    server.use(
      me(["settings.manage"]),
      http.get("*/api/v1/settings", () => HttpResponse.json(SETTINGS)),
      http.put("*/api/v1/settings", () => {
        sent = true;
        return HttpResponse.json({ message: "ok" });
      }),
    );
    const user = userEvent.setup();
    renderPage();

    const timeout = await screen.findByLabelText("Session timeout");
    await user.clear(timeout);
    await user.type(timeout, "3");

    expect(
      screen.getByText("Enter a whole number from 5 to 480."),
    ).toBeInTheDocument();
    expect(timeout).toHaveAttribute("aria-invalid", "true");
    expect(
      screen.getByRole("button", { name: "Save security settings" }),
    ).toBeDisabled();
    expect(sent).toBe(false);
  });

  it("admits a custom role holding settings.manage", async () => {
    server.use(
      me(["settings.manage"], "employee"),
      http.get("*/api/v1/settings", () => HttpResponse.json(SETTINGS)),
    );
    renderPage();

    expect(await screen.findByLabelText("Session timeout")).toBeInTheDocument();
    expect(screen.queryByTestId("role-gate-denied")).not.toBeInTheDocument();
  });
});

describe("<SettingsPage> general tab — organisation calendar", () => {
  // Audit N33: "Calendar system" read as an organisation setting but called
  // the browser-local setCalendar() and nothing else — it showed this
  // browser's calendar, and saving it reached nobody else.
  beforeEach(() => {
    tab = "general";
    localStorage.setItem("ethr.calendar", "ethiopian");
  });

  it("shows the organisation's calendar, not this browser's", async () => {
    server.use(
      me(["settings.manage"]),
      http.get("*/api/v1/settings", () => HttpResponse.json(SETTINGS)),
    );
    renderPage();

    expect(await screen.findByLabelText("Calendar system")).toHaveTextContent(
      "Gregorian calendar (GC)",
    );
  });

  it("saves a new choice to the organisation through PUT /settings", async () => {
    let body: unknown = null;
    server.use(
      me(["settings.manage"]),
      http.get("*/api/v1/settings", () => HttpResponse.json(SETTINGS)),
      http.put("*/api/v1/settings", async ({ request }) => {
        body = await request.json();
        return HttpResponse.json({ message: "Settings updated", settings: {} });
      }),
    );
    const user = userEvent.setup();
    renderPage();

    await user.click(await screen.findByLabelText("Calendar system"));
    await user.click(
      await screen.findByRole("option", { name: "Ethiopian calendar (EC)" }),
    );

    await waitFor(() =>
      expect(body).toEqual({ settings: { calendar: "ethiopian" } }),
    );
  });
});

describe("<SettingsPage> SSO tab", () => {
  it("names the metadata URL's copy button", async () => {
    tab = "sso";
    server.use(
      me(["settings.manage"]),
      http.get("*/api/v1/settings", () => HttpResponse.json(SETTINGS)),
    );
    renderPage();

    expect(
      await screen.findByText(SETTINGS.sso.metadata_url),
    ).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Copy" })).toBeInTheDocument();
  });

  it("says Enabled when SSO is on and complete", async () => {
    tab = "sso";
    server.use(
      me(["settings.manage"]),
      http.get("*/api/v1/settings", () => HttpResponse.json(SETTINGS)),
    );
    renderPage();

    expect(await screen.findByText("Enabled")).toBeInTheDocument();
    expect(screen.queryByText("Not ready")).not.toBeInTheDocument();
  });

  it("says Not ready, and what is missing, when SSO is on but cannot work", async () => {
    tab = "sso";
    server.use(
      me(["settings.manage"]),
      http.get("*/api/v1/settings", () =>
        HttpResponse.json({
          ...SETTINGS,
          sso: {
            ...SETTINGS.sso,
            idp_entity_id: null,
            idp_sso_url: null,
            configured: false,
            has_certificate: false,
          },
        }),
      ),
    );
    renderPage();

    expect(await screen.findByText("Not ready")).toBeInTheDocument();
    expect(screen.queryByText("Enabled")).not.toBeInTheDocument();
    expect(screen.getByRole("status")).toHaveTextContent(
      "Still missing: IdP entity ID, IdP SSO URL, IdP certificate (PEM).",
    );
  });

  it("names only the certificate when it is the one thing missing", async () => {
    tab = "sso";
    server.use(
      me(["settings.manage"]),
      http.get("*/api/v1/settings", () =>
        HttpResponse.json({
          ...SETTINGS,
          sso: { ...SETTINGS.sso, configured: false, has_certificate: false },
        }),
      ),
    );
    renderPage();

    expect(await screen.findByRole("status")).toHaveTextContent(
      "Still missing: IdP certificate (PEM).",
    );
  });

  it("says Disabled, not Not ready, when SSO is off and incomplete", async () => {
    tab = "sso";
    server.use(
      me(["settings.manage"]),
      http.get("*/api/v1/settings", () =>
        HttpResponse.json({
          ...SETTINGS,
          sso: {
            ...SETTINGS.sso,
            is_enabled: false,
            configured: false,
            has_certificate: false,
          },
        }),
      ),
    );
    renderPage();

    expect(await screen.findByText("Disabled")).toBeInTheDocument();
    expect(screen.queryByText("Not ready")).not.toBeInTheDocument();
  });
});

// The settings and help-text standard (frontend plan S3): one line of help,
// the rest behind a closed "How it works", the unit inside the field.
// Radix moves focus a tick after the keydown and selects only while the arrow
// is still held, so hold the key across that tick as a person's finger does.
async function pressArrow(
  user: ReturnType<typeof userEvent.setup>,
  key: "ArrowRight" | "ArrowLeft",
) {
  await user.keyboard(`{${key}>}`);
  await new Promise((resolve) => setTimeout(resolve, 20));
  await user.keyboard(`{/${key}}`);
}

describe("<SettingsPage> help standard", () => {
  it("moves the two-factor policy with the arrow keys and saves the same payload", async () => {
    let body: unknown = null;
    server.use(
      me(["settings.manage"]),
      http.get("*/api/v1/settings", () => HttpResponse.json(SETTINGS)),
      http.put("*/api/v1/settings", async ({ request }) => {
        body = await request.json();
        return HttpResponse.json({});
      }),
    );
    const user = userEvent.setup();
    renderPage();

    const group = await screen.findByRole("radiogroup", {
      name: "Two-factor authentication",
    });
    expect(within(group).getAllByRole("radio")).toHaveLength(3);
    expect(screen.getByRole("radio", { name: "Required" })).toBeChecked();
    expect(
      screen.getByText("Everyone sets it up before using ETHR."),
    ).toBeVisible();

    await user.click(screen.getByRole("radio", { name: "Required" }));
    await pressArrow(user, "ArrowLeft");
    expect(screen.getByRole("radio", { name: "Optional" })).toBeChecked();
    expect(
      screen.getByText("Each person decides whether to set it up."),
    ).toBeVisible();
    expect(
      screen.queryByText("Everyone sets it up before using ETHR."),
    ).toBeNull();

    await pressArrow(user, "ArrowLeft");
    expect(screen.getByRole("radio", { name: "Disabled" })).toBeChecked();
    expect(
      screen.getByText("Stops new set-ups. Existing ones are kept."),
    ).toBeVisible();

    await user.click(
      screen.getByRole("button", { name: "Save security settings" }),
    );
    await waitFor(() => expect(body).not.toBeNull());
    expect(body).toEqual({ settings: { mfa_policy: "disabled" } });
  });

  it("puts the timeout's unit in the field and its range behind How it works", async () => {
    server.use(
      me(["settings.manage"]),
      http.get("*/api/v1/settings", () => HttpResponse.json(SETTINGS)),
    );
    const user = userEvent.setup();
    renderPage();

    const timeout = await screen.findByRole("spinbutton", {
      name: "Session timeout",
    });
    expect(timeout).toHaveAccessibleDescription(
      "Signs people out after this long without activity. min",
    );
    const range = screen.getByText("Choose from 5 to 480 minutes.");
    expect(range).not.toBeVisible();
    const summary = range.closest("details")?.querySelector("summary");
    await user.click(summary as HTMLElement);
    expect(range).toBeVisible();
  });

  it("labels the SSO switches and saves the same payload", async () => {
    tab = "sso";
    let body: unknown = null;
    server.use(
      me(["settings.manage"]),
      http.get("*/api/v1/settings", () => HttpResponse.json(SETTINGS)),
      http.put("*/api/v1/settings/sso", async ({ request }) => {
        body = await request.json();
        return HttpResponse.json({});
      }),
    );
    const user = userEvent.setup();
    renderPage();

    const enable = await screen.findByRole("switch", { name: "Enable SSO" });
    expect(enable).toHaveAccessibleDescription(
      "Lets people sign in with your identity provider.",
    );
    expect(
      screen.getByRole("switch", { name: "Auto-provision" }),
    ).toHaveAccessibleDescription(
      "Creates an account the first time someone signs in through SSO.",
    );
    expect(
      screen.getByRole("textbox", { name: "IdP certificate (PEM)" }),
    ).toHaveAccessibleDescription(
      "Paste the X.509 certificate from your identity provider.",
    );

    await user.click(screen.getByRole("switch", { name: "Auto-provision" }));
    await user.click(screen.getByRole("button", { name: "Save SSO settings" }));
    await waitFor(() => expect(body).not.toBeNull());
    expect(body).toEqual({ auto_provision: true });
  });
});
