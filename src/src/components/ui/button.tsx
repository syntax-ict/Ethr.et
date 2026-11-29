import * as React from "react";
import { Slot } from "@radix-ui/react-slot";
import { Loader2 } from "lucide-react";
import { cva, type VariantProps } from "class-variance-authority";
import { cn } from "@/lib/utils";

const buttonVariants = cva(
  "inline-flex touch-manipulation items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0",
  {
    variants: {
      variant: {
        default:
          "bg-primary text-primary-foreground shadow hover:bg-primary/90",
        destructive:
          "bg-destructive text-destructive-foreground shadow-sm hover:bg-destructive/90",
        outline:
          "border border-input bg-background shadow-sm hover:bg-accent hover:text-accent-foreground",
        secondary:
          "bg-secondary text-secondary-foreground shadow-sm hover:bg-secondary/80",
        ghost: "hover:bg-accent hover:text-accent-foreground",
        link: "text-primary underline-offset-4 hover:underline",
      },
      size: {
        // Below `sm` every size is at least 44px tall (`min-h-touch`), the
        // phone tap-target floor. From `sm` up the sizes are unchanged.
        default: "h-9 px-4 py-2 max-sm:min-h-touch",
        sm: "h-8 rounded-md px-3 text-xs max-sm:min-h-touch",
        lg: "h-10 rounded-md px-8 max-sm:min-h-touch",
        icon: "h-9 w-9 max-sm:min-h-touch max-sm:min-w-touch",
      },
    },
    compoundVariants: [
      // A link-styled button sits inside running text, where a 44px box would
      // break the line.
      { variant: "link", className: "max-sm:min-h-0 max-sm:min-w-0" },
    ],
    defaultVariants: {
      variant: "default",
      size: "default",
    },
  },
);

export interface ButtonProps
  extends
    React.ButtonHTMLAttributes<HTMLButtonElement>,
    VariantProps<typeof buttonVariants> {
  asChild?: boolean;
  /**
   * A request is in flight. Shows a spinner, sets `aria-busy` and disables the
   * button, so it cannot be pressed twice. Replaces a hand-placed `Loader2`.
   * With `asChild` there is no room for the spinner, so only `aria-busy`
   * is set.
   */
  loading?: boolean;
}

const Button = React.forwardRef<HTMLButtonElement, ButtonProps>(
  (
    {
      className,
      variant,
      size,
      asChild = false,
      loading = false,
      disabled,
      children,
      ...props
    },
    ref,
  ) => {
    const classes = cn(buttonVariants({ variant, size, className }));
    if (asChild) {
      return (
        <Slot
          className={classes}
          ref={ref}
          aria-busy={loading || undefined}
          {...(disabled === undefined
            ? {}
            : ({ disabled } as React.HTMLAttributes<HTMLElement>))}
          {...props}
        >
          {children}
        </Slot>
      );
    }
    return (
      <button
        className={classes}
        ref={ref}
        aria-busy={loading || undefined}
        disabled={disabled || loading}
        {...props}
      >
        {loading && <Loader2 className="animate-spin" aria-hidden="true" />}
        {children}
      </button>
    );
  },
);
Button.displayName = "Button";

export { Button, buttonVariants };
