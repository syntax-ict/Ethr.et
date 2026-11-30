import { describe, it, expect } from "vitest";
import { render, screen } from "@testing-library/react";
import {
  KNOWN_STATUSES,
  domainStatuses,
  statusClasses,
  statusToneOf,
  toneClasses,
  type StatusDomain,
  type StatusTone,
} from "@/lib/status/registry";
import type { components } from "@/api/generated";
import type { ApplicationStage } from "@/features/recruitment/api";
import type { OperationsState } from "@/features/admin/operations";
import type { IntegrityStatus } from "@/features/attendance/api";
import { SUPPORT_STATUSES } from "@/features/support/api";
import { CONCERN_STATUSES } from "@/features/voice/api";
import { TIMESHEET_CODES } from "@/features/reports/timesheet/codes";
import { statusBadgeClass } from "@/lib/utils/status-colors";
import { StatusBadge } from "@/components/shared/status-badge";

/**
 * Two status tables disagreed until 2026-10-20 (FRONTEND_REDESIGN_PLAN.md,
 * problem 5). These pin the single table and the decisions that ended the
 * disagreement, so a third table cannot quietly start again.
 */
describe("status registry", () => {
  it.each<[string, StatusTone]>([
    // Reversible trouble: amber in both places now, red in one before.
    ["suspended", "warning"],
    // Closed without judgement: grey, not red.
    ["cancelled", "neutral"],
    // Not started: grey, not blue.
    ["draft", "neutral"],
  ])("draws %s as %s everywhere", (status, tone) => {
    expect(statusToneOf(status)).toBe(tone);
    expect(statusBadgeClass(status)).toContain(toneClasses(tone).badge);
  });

  it("separates a calculated payroll run from an approved one", () => {
    expect(statusToneOf("completed", "payroll_run")).toBe("warning");
    expect(statusToneOf("approved", "payroll_run")).toBe("success");
    // A completed loan is repaid, which is good news.
    expect(statusToneOf("completed")).toBe("success");
  });

  it("falls back to neutral for a status it has never seen", () => {
    expect(statusToneOf("something_new")).toBe("neutral");
  });

  it("reads a status in any case", () => {
    expect(statusToneOf("ACTIVE")).toBe("success");
  });

  it("draws every tone with a soft pair, which the contrast test holds to AA", () => {
    for (const status of KNOWN_STATUSES) {
      const { badge } = toneClasses(statusToneOf(status));
      expect(badge, status).toMatch(/^bg-[a-z]+-soft text-[a-z]+-on-soft$/);
    }
  });

  it("gives StatusBadge the same colour the helper gives", () => {
    render(<StatusBadge status="suspended" />);
    const badge = screen.getByText(/suspended/i).closest("div, span")!;
    expect(badge.className).toContain(toneClasses("warning").badge);
  });

  it("lets a payroll run badge use its own meaning of completed", () => {
    render(<StatusBadge status="completed" domain="payroll_run" />);
    // Calculated and waiting: "Completed" read as finished.
    const badge = screen.getByText("Awaiting approval").closest("div, span")!;
    expect(badge.className).toContain(toneClasses("warning").badge);
  });

  it("keeps the plain word for a completed status elsewhere", () => {
    render(<StatusBadge status="completed" />);
    expect(screen.getByText("Completed")).toBeInTheDocument();
  });

  describe("domains", () => {
    type Schemas = components["schemas"];
    // A `Record` over the API's union fails to compile when the API adds a
    // value the registry has not seen, which a list of strings would not.
    const stages: Record<ApplicationStage, true> = {
      applied: true,
      screening: true,
      interview: true,
      offer: true,
      hired: true,
      rejected: true,
      withdrawn: true,
    };
    const operations: Record<OperationsState, true> = {
      ok: true,
      warning: true,
      critical: true,
      unknown: true,
    };
    const severities: Record<Schemas["NextStepSeverity"], true> = {
      blocker: true,
      warning: true,
      info: true,
    };
    const vacancies: Record<
      NonNullable<Schemas["VacancyResource"]["status"]>,
      true
    > = { draft: true, open: true, closed: true };
    const integrityStatuses: Record<IntegrityStatus, true> = {
      open: true,
      accepted: true,
      rejected: true,
    };

    // Where an enum exists in code, the registry must name every value.
    const expected: Partial<Record<StatusDomain, readonly string[]>> = {
      recruitment_stage: Object.keys(stages),
      operations: Object.keys(operations),
      next_step: Object.keys(severities),
      vacancy: Object.keys(vacancies),
      support_request: SUPPORT_STATUSES,
      voice_concern: CONCERN_STATUSES,
      timesheet_code: TIMESHEET_CODES.map((c) => c.code),
      integrity_severity: ["high", "medium", "low"],
      leave_request: ["approved", "pending", "rejected"],
      device: ["online", "quiet", "offline", "error", "pending"],
      device_command: ["pending", "sent", "done", "failed", "cancelled"],
      data_export: ["queued", "running", "ready", "failed", "expired"],
      pay_difference: [
        "pending",
        "open",
        "failed",
        "settled",
        "dismissed",
        "superseded",
      ],
      timesheet_period: [
        "paid",
        "part_paid",
        "exceptions",
        "reconciled",
        "open",
      ],
      compliance_check: ["ok", "warning", "error"],
      webhook_delivery: ["delivered", "http_error", "no_response"],
      sign_in: ["none", "invited"],
    };

    it.each(Object.entries(expected))(
      "names every status of %s",
      (domain, statuses) => {
        const named = domainStatuses(domain as StatusDomain);
        for (const status of statuses ?? []) {
          expect(named, `${domain}: ${status}`).toContain(status);
        }
      },
    );

    it("keeps the integrity review statuses out of the severity domain", () => {
      // `rejected` is a review decision, not a severity.
      expect(Object.keys(integrityStatuses)).toContain("rejected");
      expect(domainStatuses("integrity_severity")).not.toContain("rejected");
    });

    it("draws every status of every domain with a soft pair", () => {
      const domains = Object.keys(expected) as StatusDomain[];
      for (const domain of domains) {
        for (const status of domainStatuses(domain)) {
          expect(
            statusClasses(status, domain).badge,
            `${domain}: ${status}`,
          ).toMatch(/^bg-[a-z]+-soft text-[a-z]+-on-soft$/);
        }
      }
    });

    it.each<[StatusDomain, string, StatusTone]>([
      // A rejected or withdrawn applicant is closed, not a fault.
      ["recruitment_stage", "rejected", "neutral"],
      ["recruitment_stage", "hired", "success"],
      // Only the platform's own word for a delivery that got no answer is red.
      ["webhook_delivery", "no_response", "error"],
      ["webhook_delivery", "http_error", "warning"],
      // `unknown` is not a fault.
      ["operations", "unknown", "neutral"],
      ["operations", "critical", "error"],
      ["device", "quiet", "info"],
    ])("draws %s %s as %s", (domain, status, tone) => {
      expect(statusToneOf(status, domain)).toBe(tone);
    });

    it("gives a dot a solid colour even for a neutral tone", () => {
      expect(toneClasses("neutral").solid).not.toBe("");
      expect(toneClasses("success").solid).toBe("bg-status-success");
    });
  });
});
