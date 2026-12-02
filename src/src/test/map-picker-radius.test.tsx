import { describe, it, expect, vi } from "vitest";
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { useState } from "react";

vi.mock("next/dynamic", () => ({ default: () => () => null }));

import {
  MapPicker,
  type PlaceValue,
} from "@/components/shared/map-picker/map-picker";

function Harness({ onCommit }: { onCommit: (r: number) => void }) {
  const [value, setValue] = useState<PlaceValue>({
    latitude: null,
    longitude: null,
    radius: 100,
  });
  return (
    <MapPicker
      value={value}
      onChange={(v) => {
        onCommit(v.radius);
        setValue(v);
      }}
    />
  );
}

describe("MapPicker announcements", () => {
  it("shows the address search result inside a live region", async () => {
    const user = userEvent.setup();
    vi.stubGlobal(
      "fetch",
      vi.fn().mockResolvedValue({ ok: true, json: async () => [] }),
    );
    try {
      render(<Harness onCommit={() => {}} />);
      await user.type(
        screen.getByRole("textbox", { name: /search an address/i }),
        "Bole road",
      );
      await user.click(
        screen.getByRole("button", { name: /search an address/i }),
      );

      // The empty case is announced by a hidden status line; the visible
      // list item is not itself a live region.
      const both = await screen.findAllByText("Nothing found.");
      expect(both).toHaveLength(2);
      expect(
        both.filter((el) => el.closest('[role="status"]') !== null),
      ).toHaveLength(1);
    } finally {
      vi.unstubAllGlobals();
    }
  });

  it("shows the location result inside a live region", async () => {
    const user = userEvent.setup();
    Object.defineProperty(navigator, "geolocation", {
      configurable: true,
      value: {
        getCurrentPosition: (_ok: unknown, fail: (e: unknown) => void) =>
          fail(new Error("denied")),
      },
    });
    try {
      render(<Harness onCommit={() => {}} />);
      await user.click(
        screen.getByRole("button", { name: /use my current location/i }),
      );

      const note = await screen.findByText(/location was not shared/i);
      expect(note.closest('[role="status"]')).not.toBeNull();
    } finally {
      Reflect.deleteProperty(navigator, "geolocation");
    }
  });
});

describe("MapPicker radius", () => {
  it("lets 50 be typed past the minimum and commits it on blur", async () => {
    const user = userEvent.setup();
    const commits: number[] = [];
    render(<Harness onCommit={(r) => commits.push(r)} />);
    const field = screen.getByLabelText(/area radius/i);

    await user.clear(field);
    await user.type(field, "50");
    expect(field).toHaveValue(50);
    expect(commits).toEqual([]);

    await user.tab();
    expect(commits).toEqual([50]);
    expect(field).toHaveValue(50);
  });

  it("commits the minimum when a smaller number is left in the field", async () => {
    const user = userEvent.setup();
    const commits: number[] = [];
    render(<Harness onCommit={(r) => commits.push(r)} />);
    const field = screen.getByLabelText(/area radius/i);

    await user.clear(field);
    await user.type(field, "5");
    await user.tab();

    expect(commits).toEqual([10]);
    expect(field).toHaveValue(10);
  });
});
