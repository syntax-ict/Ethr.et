"use client";

import { lazy, Suspense } from "react";
import { useLoadNear } from "@/lib/hooks/useLoadNear";

/**
 * The ledger's six stories are 1,900 lines of drawing, and a reader sees them
 * only after scrolling past the hero. They load as their own chunk, when a
 * row is within a screen of view, so the first paint and hydration do not pay
 * for pictures nobody can see yet.
 *
 * Until the story is there, the row shows a box of the same shape: the story's
 * picture is width-driven over a 480 by 300 view box, so `aspect-[8/5]` is its
 * exact height at every width and nothing moves when it arrives. The stories
 * are decorative (`aria-hidden`), so nothing a reader or a crawler needs is
 * missing from the HTML meanwhile.
 */
const ProblemStory = lazy(() =>
  import("./problem-stories").then((module) => ({
    default: module.ProblemStory,
  })),
);

function StoryPlaceholder({ slug }: { slug: string }) {
  return (
    <div
      className="ethr-story relative aspect-[8/5] w-full overflow-hidden rounded-2xl bg-card shadow-sm ring-1 ring-white/10"
      data-scene={`problems/${slug}`}
      data-loading=""
      aria-hidden="true"
    />
  );
}

export function LazyProblemStory({ slug }: { slug: string }) {
  const { ref, near } = useLoadNear<HTMLDivElement>();

  return (
    <div ref={ref}>
      {near ? (
        <Suspense fallback={<StoryPlaceholder slug={slug} />}>
          <ProblemStory slug={slug} />
        </Suspense>
      ) : (
        <StoryPlaceholder slug={slug} />
      )}
    </div>
  );
}
