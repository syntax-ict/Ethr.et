import { afterEach, describe, expect, it, vi } from "vitest";
import { act, render, screen } from "@testing-library/react";
import { LazyProblemStory } from "@/components/marketing/landing/lazy-problem-story";
import { HeroStory } from "@/components/marketing/landing/hero-story";

/**
 * The landing's first paint (S16a): the hero is its settled frame until the
 * browser is idle, and the six problem stories are a same-size box until a row
 * is near the viewport, then their own chunk.
 */
type Callback = (entries: Array<{ isIntersecting: boolean }>) => void;

function installObserver(): { trigger: (visible: boolean) => void } {
  let callback: Callback = () => {};
  class FakeObserver {
    constructor(cb: Callback) {
      callback = cb;
    }
    observe() {}
    unobserve() {}
    disconnect() {}
  }
  vi.stubGlobal("IntersectionObserver", FakeObserver);
  return {
    trigger: (visible) => act(() => callback([{ isIntersecting: visible }])),
  };
}

const story = () =>
  document.querySelector<HTMLElement>(".ethr-story") as HTMLElement;

afterEach(() => {
  vi.useRealTimers();
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
});

describe("the problem stories load when near", () => {
  it("is a same-size placeholder with no drawing until the row is near", () => {
    const { trigger } = installObserver();
    render(<LazyProblemStory slug="paper_attendance" />);

    expect(story()).toHaveAttribute("data-scene", "problems/paper_attendance");
    expect(story()).toHaveAttribute("data-loading");
    expect(story().className).toContain("aspect-[8/5]");
    expect(story().querySelector("svg")).toBeNull();

    trigger(false);
    expect(story().querySelector("svg")).toBeNull();
  });

  it("loads the story once the row is near, settled on its last frame", async () => {
    const { trigger } = installObserver();
    render(<LazyProblemStory slug="paper_attendance" />);

    trigger(true);

    await vi.waitFor(() => expect(story().querySelector("svg")).not.toBeNull());
    expect(story()).not.toHaveAttribute("data-loading");
    expect(story()).toHaveAttribute("data-step", "7");
  });

  it("loads at once where IntersectionObserver is missing, and under reduced motion", async () => {
    vi.stubGlobal("IntersectionObserver", undefined);
    vi.stubGlobal(
      "matchMedia",
      vi.fn().mockImplementation((query: string) => ({
        matches: query.includes("reduce"),
        media: query,
        addEventListener() {},
        removeEventListener() {},
      })),
    );
    render(<LazyProblemStory slug="manual_payroll" />);

    await vi.waitFor(() => expect(story().querySelector("svg")).not.toBeNull());
    expect(screen.queryByRole("button")).not.toBeInTheDocument();
  });
});

describe("the hero story starts when the browser is idle", () => {
  it("watches nothing, and shows no controls, until the idle callback runs", () => {
    vi.useFakeTimers();
    const idle: Array<() => void> = [];
    vi.stubGlobal("requestIdleCallback", (task: () => void) => {
      idle.push(task);
      return idle.length;
    });
    vi.stubGlobal("cancelIdleCallback", () => {});
    const { trigger } = installObserver();
    vi.stubGlobal(
      "matchMedia",
      vi.fn().mockImplementation((query: string) => ({
        matches: false,
        media: query,
        addEventListener() {},
        removeEventListener() {},
      })),
    );
    render(<HeroStory />);

    expect(story()).toHaveAttribute("data-step", "7");
    expect(idle).toHaveLength(1);
    expect(screen.queryByRole("button")).not.toBeInTheDocument();

    act(() => idle[0]());
    trigger(true);

    expect(story()).toHaveAttribute("data-playing");
    expect(screen.getByRole("button")).toBeInTheDocument();
  });
});
