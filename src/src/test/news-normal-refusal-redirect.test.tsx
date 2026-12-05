import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { http, HttpResponse } from "msw";
import { server } from "./msw/server";
import { apiClient } from "@/api/client";

/**
 * Pins the behaviour the quiet-request guard must leave alone: an ordinary
 * request refused for a starting password still sends the reader to change it.
 * Alone in its file because `client.ts` remembers it has already redirected.
 */
describe("a normal request refused for a starting password", () => {
  const assign = vi.fn();
  const original = window.location;
  beforeEach(() => {
    Object.defineProperty(window, "location", {
      configurable: true,
      value: { ...original, assign, pathname: "/dashboard" },
    });
  });
  afterEach(() => {
    Object.defineProperty(window, "location", {
      configurable: true,
      value: original,
    });
  });

  it("still sends the reader to the password change", async () => {
    server.use(
      http.get("*/api/v1/anything", () =>
        HttpResponse.json(
          {
            type: "https://ethr.et/errors/password-change-required",
            title: "Refused",
            status: 403,
          },
          {
            status: 403,
            headers: { "Content-Type": "application/problem+json" },
          },
        ),
      ),
    );
    await apiClient.get("/anything").catch(() => undefined);
    expect(assign).toHaveBeenCalledWith("/login/change-password");
  });
});
