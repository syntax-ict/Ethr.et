"use client";

import { useSyncExternalStore } from "react";

/** Fired after this hook rewrites the address, which `replaceState` does not announce. */
const CHANGE_EVENT = "ethr:query-page";

/**
 * `useQueryTab` and `useQueryFilters` rewrite the same address and announce it
 * with their own events, so this hook listens to those too: a filter change that
 * drops `?page=` must reach the list on the next render.
 */
const EVENTS = [
  "popstate",
  CHANGE_EVENT,
  "ethr:query-tab",
  "ethr:query-filters",
];

function subscribe(onChange: () => void): () => void {
  for (const name of EVENTS) window.addEventListener(name, onChange);
  return () => {
    for (const name of EVENTS) window.removeEventListener(name, onChange);
  };
}

function read(param: string): number {
  const raw = new URLSearchParams(window.location.search).get(param);
  if (raw === null || !/^\d+$/.test(raw)) return 1;
  const page = Number(raw);
  return Number.isSafeInteger(page) && page >= 1 ? page : 1;
}

/**
 * A list's page number, kept in the address as `?page=`.
 *
 * The page lived in component state, so a reload, a shared link and Back all
 * returned to page 1. This reads it from the address and writes a chosen page
 * back with `history.replaceState`: no navigation, and no history entry per
 * page.
 *
 * - Page 1 is left out of the address, so the first page keeps a clean URL.
 * - A value that is not a positive whole number (`0`, `-2`, `1.5`, `abc`, empty)
 *   reads as page 1; the address is left as it was until a page is chosen.
 * - Other query parameters and the hash are kept. Two lists on one route give
 *   themselves different `param` names.
 * - Read through `useSyncExternalStore`, like `useQueryTab`, because the static
 *   export prerenders these pages. The server snapshot is page 1.
 */
export function useQueryPage(param = "page"): [number, (next: number) => void] {
  const page = useSyncExternalStore(
    subscribe,
    () => read(param),
    () => 1,
  );

  return [
    page,
    (next: number) => {
      const target = Number.isSafeInteger(next) && next >= 1 ? next : 1;

      const params = new URLSearchParams(window.location.search);
      if (target === 1) params.delete(param);
      else params.set(param, String(target));

      const query = params.toString();
      const url = `${window.location.pathname}${query ? `?${query}` : ""}${window.location.hash}`;
      const current = `${window.location.pathname}${window.location.search}${window.location.hash}`;
      if (url !== current) {
        // Keep the router's own state object: Next.js reads it on back/forward.
        window.history.replaceState(window.history.state, "", url);
      }
      window.dispatchEvent(new Event(CHANGE_EVENT));
    },
  ];
}
