"use client";

import { useSyncExternalStore } from "react";

const QUERY = "(prefers-reduced-motion: reduce)";

function mediaList(): MediaQueryList | null {
  if (typeof window === "undefined" || typeof window.matchMedia !== "function")
    return null;
  return window.matchMedia(QUERY);
}

function subscribe(onChange: () => void): () => void {
  const list = mediaList();
  list?.addEventListener?.("change", onChange);
  return () => list?.removeEventListener?.("change", onChange);
}

function getSnapshot(): boolean {
  return mediaList()?.matches ?? false;
}

function getServerSnapshot(): boolean {
  return false;
}

/**
 * True while the reader has asked for reduced motion. Follows the setting
 * live. The server and the first render say false, so nothing changes for a
 * reader who has not asked.
 *
 * For motion that JavaScript drives (chart series, counters), which the
 * `prefers-reduced-motion` rule in `globals.css` cannot reach.
 */
export function usePrefersReducedMotion(): boolean {
  return useSyncExternalStore(subscribe, getSnapshot, getServerSnapshot);
}
