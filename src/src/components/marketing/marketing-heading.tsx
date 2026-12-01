import type { ComponentProps } from "react";
import { cn } from "@/lib/utils";

/**
 * The title at the top of a public page: contact, FAQ, features, pricing,
 * the solution pages and the legal documents. It draws exactly what each of
 * them drew by hand before it was shared. Pass spacing (`mt-2`) through
 * `className`; the type itself is not hand-sized.
 */
export function MarketingHeading({
  className,
  ...props
}: ComponentProps<"h1">) {
  return (
    <h1
      className={cn(
        "text-4xl font-bold tracking-tight text-foreground sm:text-5xl",
        className,
      )}
      {...props}
    />
  );
}
