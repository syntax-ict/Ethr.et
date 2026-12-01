import type { ReactNode } from "react";
import { Inbox } from "lucide-react";
import { cn } from "@/lib/utils";

interface EmptyStateProps {
  icon?: React.ComponentType<{ className?: string }>;
  title: string;
  description?: string;
  action?: ReactNode;
  /** The title's heading level: `h2` straight under a page title, `h3` (the default) inside a card. */
  headingLevel?: "h2" | "h3" | "h4";
  /**
   * `sm` is for a card, a popover or a panel that sits among other content:
   * a smaller tile, a 14px title and half the vertical room. The default is
   * for a page or a table that has nothing else on it.
   */
  size?: "default" | "sm";
}

export function EmptyState({
  icon: Icon = Inbox,
  title,
  description,
  action,
  headingLevel: Heading = "h3",
  size = "default",
}: EmptyStateProps) {
  const small = size === "sm";
  return (
    <div
      className={cn(
        "flex flex-col items-center justify-center text-center",
        small ? "py-8" : "py-16",
      )}
    >
      <div
        className={cn(
          "flex items-center justify-center bg-muted/80",
          small ? "h-10 w-10 rounded-xl" : "h-14 w-14 rounded-2xl",
        )}
      >
        <Icon
          className={cn(
            "text-muted-foreground/80",
            small ? "h-5 w-5" : "h-6 w-6",
          )}
        />
      </div>
      <Heading
        className={cn(
          "font-semibold text-foreground",
          small ? "mt-3 text-sm" : "mt-4 text-base",
        )}
      >
        {title}
      </Heading>
      {description && (
        <p
          className={cn(
            "mt-1.5 max-w-sm leading-relaxed text-muted-foreground",
            small ? "text-xs" : "text-sm",
          )}
        >
          {description}
        </p>
      )}
      {action && <div className={small ? "mt-4" : "mt-6"}>{action}</div>}
    </div>
  );
}
