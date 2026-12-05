"use client";

import { Link as LinkIcon, Send, Share2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { useT } from "@/lib/i18n/useT";
import { useHydrated } from "@/lib/hooks/useHydrated";

/**
 * Where a story can be sent from its public page. The networks are brand
 * names and stay as they are. Each link is named by its visible network name
 * plus a hidden "(opens in a new tab)": the group's own label says these share
 * the story, and a spoken name that wrapped the brand ("በTelegram አጋራ") would
 * no longer contain the visible word, which WCAG 2.5.3 refuses.
 * Every address is built from the story's own absolute URL, encoded, so a
 * title with spaces or Amharic letters cannot break the link.
 */
export function shareTargets(title: string, url: string) {
  const u = encodeURIComponent(url);
  const text = encodeURIComponent(title);
  return [
    { name: "Telegram", href: `https://t.me/share/url?url=${u}&text=${text}` },
    { name: "WhatsApp", href: `https://wa.me/?text=${text}%20${u}` },
    {
      name: "Facebook",
      href: `https://www.facebook.com/sharer/sharer.php?u=${u}`,
    },
    {
      name: "X",
      href: `https://twitter.com/intent/tweet?url=${u}&text=${text}`,
    },
    {
      name: "LinkedIn",
      href: `https://www.linkedin.com/sharing/share-offsite/?url=${u}`,
    },
  ];
}

export function ShareStory({ title, url }: { title: string; url: string }) {
  const { t } = useT();
  // Known only in the browser: reading it during the first render would
  // disagree with the prerendered page.
  const hydrated = useHydrated();
  const canShare = hydrated && "share" in navigator;

  async function share() {
    try {
      await navigator.share({ title, url });
    } catch (error) {
      // Closing the sheet is an answer, not a failure.
      if (error instanceof DOMException && error.name === "AbortError") return;
    }
  }

  async function copy() {
    try {
      await navigator.clipboard.writeText(url);
      toast.success(t("news.link_copied", "Link copied"));
    } catch {
      toast.error(
        t(
          "news.link_copy_failed",
          "The link could not be copied. Copy it from the address bar.",
        ),
      );
    }
  }

  return (
    <div
      role="group"
      aria-label={t("news.share_label", "Share this story")}
      className="mt-8 flex flex-wrap items-center gap-2"
    >
      {canShare && (
        <Button
          type="button"
          size="sm"
          variant="outline"
          onClick={() => void share()}
        >
          <Share2 className="mr-2 h-4 w-4" aria-hidden="true" />
          {t("news.share", "Share")}
        </Button>
      )}
      {shareTargets(title, url).map((target) => (
        <Button key={target.name} asChild size="sm" variant="outline">
          <a href={target.href} target="_blank" rel="noopener noreferrer">
            <Send className="mr-2 h-4 w-4" aria-hidden="true" />
            {target.name}{" "}
            <span className="sr-only">
              {t("news.opens_new_tab", "(opens in a new tab)")}
            </span>
          </a>
        </Button>
      ))}
      <Button
        type="button"
        size="sm"
        variant="outline"
        onClick={() => void copy()}
      >
        <LinkIcon className="mr-2 h-4 w-4" aria-hidden="true" />
        {t("news.copy_link", "Copy link")}
      </Button>
    </div>
  );
}
