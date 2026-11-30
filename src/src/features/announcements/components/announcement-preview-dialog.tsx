"use client";

import { useT } from "@/lib/i18n/useT";
import { HowItWorks } from "@/components/patterns/SettingRow";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import {
  ArticleView,
  type StoryArticle,
} from "@/features/news/components/article-view";

/**
 * How a story reads on the organisation's news page, drawn by the same
 * `ArticleView` the public page uses, so what an editor previews is exactly
 * what the public will read.
 */
export function AnnouncementPreviewDialog({
  article,
  onClose,
}: {
  article: StoryArticle | null;
  onClose: () => void;
}) {
  const { t } = useT();

  return (
    <Dialog open={article !== null} onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="max-w-2xl">
        <DialogHeader>
          <DialogTitle>{t("announcements.preview", "Preview")}</DialogTitle>
          <DialogDescription>
            {t(
              "announcements.preview_desc",
              "This is how the story reads on your organisation's news page.",
            )}
          </DialogDescription>
          <HowItWorks>
            {t(
              "announcements.preview_details",
              "Only stories marked for the website and published appear there.",
            )}
          </HowItWorks>
        </DialogHeader>
        {article && (
          <div className="@container rounded-lg border border-border p-5">
            <ArticleView article={article} headingLevel={3} />
          </div>
        )}
      </DialogContent>
    </Dialog>
  );
}
