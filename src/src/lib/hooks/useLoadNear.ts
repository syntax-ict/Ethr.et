"use client";

import { useEffect, useRef, useState } from "react";

/**
 * True once the element is within `margin` of the viewport, for loading
 * something that is not worth fetching until the reader is about to see it.
 *
 * False in the prerendered HTML and while hydrating, so the first client
 * render is the prerendered one. It is not `useRevealOnce`, and the
 * difference is the point: an element already on screen at load needs this
 * to fire, and a reader who prefers reduced motion still gets the picture
 * (only its movement is withheld). Where `IntersectionObserver` is missing it
 * turns true at once, because a picture that never loads is worse than one
 * that loads early. It never turns false again.
 */
export function useLoadNear<T extends HTMLElement>(
  margin = "600px 0px",
): { ref: React.RefObject<T | null>; near: boolean } {
  const ref = useRef<T | null>(null);
  const [near, setNear] = useState(false);

  useEffect(() => {
    const element = ref.current;
    if (!element) return;
    if (typeof IntersectionObserver === "undefined") {
      const timer = setTimeout(() => setNear(true), 0);
      return () => clearTimeout(timer);
    }
    const observer = new IntersectionObserver(
      (entries) => {
        if (entries.some((entry) => entry.isIntersecting)) {
          setNear(true);
          observer.disconnect();
        }
      },
      { rootMargin: margin },
    );
    observer.observe(element);
    return () => observer.disconnect();
  }, [margin]);

  return { ref, near };
}
