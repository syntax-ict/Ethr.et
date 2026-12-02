import { render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import { MarketingHeading } from "@/components/marketing/marketing-heading";

describe("MarketingHeading", () => {
  it("renders an h1 with the shared type and merges className", () => {
    render(<MarketingHeading className="mt-2">Contact Us</MarketingHeading>);
    const h1 = screen.getByRole("heading", { level: 1, name: "Contact Us" });
    expect(h1).toHaveClass(
      "mt-2",
      "text-4xl",
      "font-bold",
      "tracking-tight",
      "text-foreground",
      "sm:text-5xl",
    );
  });
});
