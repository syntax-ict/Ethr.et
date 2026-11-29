import type { ReactNode } from "react";
import { Inbox } from "lucide-react";

interface EmptyStateProps {
  icon?: React.ComponentType<{ className?: string }>;
  title: string;
  description?: string;
  action?: ReactNode;
  /** The title's heading level: `h2` straight under a page title, `h3` (the default) inside a card. */
  headingLevel?: "h2" | "h3" | "h4";
}

export function EmptyState({
  icon: Icon = Inbox,
  title,
  description,
  action,
  headingLevel: Heading = "h3",
}: EmptyStateProps) {
  return (
    <div className="flex flex-col items-center justify-center py-16 text-center">
      <div className="flex h-14 w-14 items-center justify-center rounded-2xl bg-muted/80">
        <Icon className="h-6 w-6 text-muted-foreground/80" />
      </div>
      <Heading className="mt-4 text-base font-semibold text-foreground">
        {title}
      </Heading>
      {description && (
        <p className="mt-1.5 max-w-sm text-sm leading-relaxed text-muted-foreground">
          {description}
        </p>
      )}
      {action && <div className="mt-6">{action}</div>}
    </div>
  );
}
