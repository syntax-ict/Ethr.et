import type { ComponentProps } from "react";
import { cn } from "@/lib/utils";

/**
 * The page heading on every sign-in-side screen: sign-in, forgot password,
 * reset, MFA, activation, invitation and the dead-end states between them.
 * It draws exactly what the sign-in heading drew before it was shared, so
 * those screens read as one flow. Pass spacing (`mt-4`) through `className`;
 * the type itself is not hand-sized.
 */
export function AuthHeading({ className, ...props }: ComponentProps<"h1">) {
  return (
    <h1
      className={cn(
        "min-w-0 text-title text-balance text-foreground",
        className,
      )}
      {...props}
    />
  );
}
