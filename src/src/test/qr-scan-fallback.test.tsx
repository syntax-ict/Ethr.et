import { describe, it, expect, vi, beforeEach, afterEach } from "vitest";
import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import QrScanPage from "@/app/(dashboard)/attendance/scan/page";
import { apiClient } from "@/api/client";

vi.mock("next/navigation", () => ({
  useRouter: () => ({ push: vi.fn(), back: vi.fn() }),
}));

// html5-qrcode touches real camera APIs that jsdom cannot provide; the scanner
// start is stubbed per-test to simulate granted vs denied camera permission.
const startMock = vi.fn();
vi.mock("html5-qrcode", () => ({
  Html5Qrcode: class {
    start = (...args: unknown[]) => startMock(...args);
    stop = vi.fn().mockResolvedValue(undefined);
    clear = vi.fn();
  },
}));

// The scan goes through a TanStack mutation hook, which needs a client.
function renderPage() {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
  });
  return render(
    <QueryClientProvider client={queryClient}>
      <QrScanPage />
    </QueryClientProvider>,
  );
}

describe("QR scan page — camera fallback (GAP-FIX-7)", () => {
  beforeEach(() => {
    startMock.mockReset();
  });

  afterEach(() => {
    vi.restoreAllMocks();
  });

  it("offers manual entry from the idle screen without requiring the camera", async () => {
    const user = userEvent.setup();
    renderPage();

    // Not shown until the employee asks for it.
    expect(screen.queryByLabelText(/enter qr code manually/i)).toBeNull();

    await user.click(
      screen.getByRole("button", { name: /enter qr code manually/i }),
    );

    expect(
      await screen.findByPlaceholderText(/type or paste the qr code text/i),
    ).toBeInTheDocument();
  });

  it("shows an explanatory message and manual entry when camera access is denied", async () => {
    const user = userEvent.setup();
    startMock.mockRejectedValue(new Error("NotAllowedError"));
    vi.spyOn(console, "error").mockImplementation(() => {});

    renderPage();
    await user.click(screen.getByRole("button", { name: /start scanner/i }));

    expect(
      await screen.findByText(/camera access denied/i),
    ).toBeInTheDocument();
    expect(
      screen.getByText(/allow it for this site in your browser settings/i),
    ).toBeInTheDocument();
    expect(
      screen.getByPlaceholderText(/type or paste the qr code text/i),
    ).toBeInTheDocument();
  });

  it("submits a manually typed token to the attendance endpoint", async () => {
    const user = userEvent.setup();
    const post = vi
      .spyOn(apiClient, "post")
      .mockResolvedValue({ data: { employee: { name: "Abebe Kebede" } } });

    renderPage();
    await user.click(
      screen.getByRole("button", { name: /enter qr code manually/i }),
    );

    await user.type(
      screen.getByPlaceholderText(/type or paste the qr code text/i),
      "QR-TOKEN-123",
    );
    await user.click(screen.getByRole("button", { name: /^submit$/i }));

    await waitFor(() => expect(post).toHaveBeenCalledTimes(1));
    expect(post.mock.calls[0][0]).toBe("/attendance/qr");
    expect(post.mock.calls[0][1]).toMatchObject({
      qr_token: "QR-TOKEN-123",
      type: "check_in",
    });

    expect(await screen.findByText(/Abebe Kebede/)).toBeInTheDocument();
    // The result arrives inside a live region, so it is announced.
    expect(
      screen.getByText(/Abebe Kebede/).closest('[role="status"]'),
    ).not.toBeNull();
  });

  it("announces a refused scan as an alert", async () => {
    const user = userEvent.setup();
    vi.spyOn(apiClient, "post").mockRejectedValue(new Error("refused"));

    renderPage();
    await user.click(
      screen.getByRole("button", { name: /enter qr code manually/i }),
    );
    await user.type(
      screen.getByPlaceholderText(/type or paste the qr code text/i),
      "QR-TOKEN-123",
    );
    await user.click(screen.getByRole("button", { name: /^submit$/i }));

    await waitFor(() =>
      expect(screen.getByRole("alert")).toHaveTextContent(/try again/i),
    );
  });

  it("does not submit an empty manual token", async () => {
    const user = userEvent.setup();
    const post = vi.spyOn(apiClient, "post");

    renderPage();
    await user.click(
      screen.getByRole("button", { name: /enter qr code manually/i }),
    );

    expect(screen.getByRole("button", { name: /^submit$/i })).toBeDisabled();
    expect(post).not.toHaveBeenCalled();
  });
});
