import { expect, test } from "@playwright/test";
import { addisDate, as, devicePunch, employeeId, live, minutesAgo, recordsWhen } from "./support";

/**
 * A terminal's punch is recorded when only its token says whose it is.
 *
 * A terminal posts to the address the app gives it, with nothing in the
 * request that names the organisation: no organisation in the host, and a
 * terminal cannot send `X-Tenant`. The token finds the device and the device
 * finds its organisation.
 *
 * Until 2026-11-10 the request was never given that organisation as its
 * context. The engine looked the employee up with none, found nobody (the
 * scope fails closed), and the terminal was answered `processed` with nothing
 * recorded. This journey found it on its first run; the backend tests had
 * always passed, because their helper sets the organisation in the test's own
 * process, where a real request has none
 * (api/tests/Feature/Device/DeviceWebhookTenantContextTest.php now takes it
 * away first).
 *
 * The person is OTH-0002, whom no other journey punches. Until 2026-12-01 it
 * was PAY-0001: in the first hours of a month (Addis time) these punches fell
 * in last month, which month-to-payslip pays, and it found a fourth day.
 */
test("a terminal's punch is recorded when only its token says whose it is", async ({ browser, request }) => {
  const arrived = minutesAgo(200);
  const left = minutesAgo(140);

  expect(await devicePunch(request, "e2e-other", "9202", "check_in", arrived)).toBe(1);
  expect(await devicePunch(request, "e2e-other", "9202", "check_out", left)).toBe(1);

  const admin = await as(browser, "e2e-other", "admin");
  try {
    const person = await employeeId(admin.page, "OTH-0002");
    const rows = await recordsWhen(admin.page, person, addisDate(minutesAgo(1640)), addisDate(new Date()), (found) =>
      live(found).some((row) => row.check_out !== null),
    );

    expect(live(rows)).toHaveLength(1);
    expect(rows[0].source).toBe("biometric");
    expect(Math.abs(new Date(rows[0].check_in!).getTime() - arrived.getTime())).toBeLessThan(2000);
    expect(Math.abs(new Date(rows[0].check_out!).getTime() - left.getTime())).toBeLessThan(2000);
    expect(rows[0].punches.map((punch) => `${punch.kind}:${punch.source}:${punch.outcome}`)).toEqual([
      "check_in:biometric:created",
      "check_out:biometric:applied",
    ]);
  } finally {
    await admin.context.close();
  }
});
