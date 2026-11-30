"use client";

import { useMemo, useState } from "react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { Menu } from "lucide-react";
import { cn } from "@/lib/utils";
import { useT } from "@/lib/i18n/useT";
import { usePermissions } from "@/lib/hooks/usePermissions";
import { useNavigationBadges } from "@/features/navigation/api";
import { useOnboardingStatus } from "@/features/onboarding/useOnboardingStatus";
import { Sheet } from "@/components/ui/sheet";
import {
  isoToday,
  mobileTabsFor,
  type NavContext,
} from "@/lib/navigation/registry";
import { SidebarNav } from "./sidebar-nav";
import { TenantLogoBadge } from "@/features/branding/TenantBrandingProvider";

// quiet-on-error: the setup dot is a nudge; a failed status request leaves it off rather than putting an error in the navigation.

/**
 * Mobile bottom tab bar per CLAUDE.md's Sidebar Navigation Structure
 * ("Mobile: bottom tab bar (Home, Attendance, Leave, Payslips, More) — not
 * sidebar"). "More" opens the full nav in a slide-in sheet, same pattern as
 * the header's hamburger menu, so every route stays reachable on mobile.
 */
export function MobileBottomNav() {
  const pathname = usePathname();
  const { t } = useT();
  const { can, isTenantAdmin, isSuperAdmin, isSupervisor } = usePermissions();
  // See sidebar-nav: a super admin clears the tenant-admin level check but has
  // no tenant, so onboarding progress does not exist for them.
  const onboarding = useOnboardingStatus(isTenantAdmin && !isSuperAdmin);
  // Same guard as the sidebar's badge: only approvers fetch the queue, and
  // never a super admin, who clears the level check with no tenant to count.
  const { data: badges } = useNavigationBadges(isSupervisor && !isSuperAdmin);
  const approvalCount = badges?.approvals ?? 0;
  const [moreOpen, setMoreOpen] = useState(false);

  const showSetupDot =
    !onboarding.isLoading && !onboarding.isComplete && isTenantAdmin;

  // The tabs are the registry's (lib/navigation/registry.ts, MOBILE_TABS):
  // the same destinations, glyphs and abilities as the sidebar, so a route
  // renamed there cannot stay old here. `can` is rebuilt on every render of
  // usePermissions; its flags are what matter, so the context keys on them.
  const canKey = JSON.stringify(can);
  const tabs = useMemo(() => {
    const ctx: NavContext = {
      can,
      isSupervisor,
      isTenantAdmin,
      isSuperAdmin,
      settingsLanding: null,
      today: isoToday(),
    };
    return mobileTabsFor(ctx);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [canKey, isSupervisor, isTenantAdmin, isSuperAdmin]);

  return (
    <>
      <nav
        // The safe-area inset keeps the tabs clear of a phone's home
        // indicator now that the installed app draws edge to edge
        // (viewportFit: "cover").
        className="fixed inset-x-0 bottom-0 z-40 flex h-[calc(4rem+env(safe-area-inset-bottom))] items-start border-t border-border bg-background/95 pb-[env(safe-area-inset-bottom)] backdrop-blur supports-[backdrop-filter]:bg-background/85 lg:hidden"
        aria-label={t("nav.mobile_navigation", "Mobile navigation")}
      >
        {tabs.map((tab) => {
          const isActive =
            pathname === tab.href || pathname.startsWith(`${tab.href}/`);
          const Icon = tab.icon;
          const label = t(tab.labelKey, tab.labelFallback);
          const badge = tab.badge === "approvals" ? approvalCount : undefined;
          const hasBadge = badge != null && badge > 0;
          return (
            <Link
              key={tab.href}
              prefetch={false}
              href={tab.href}
              aria-current={isActive ? "page" : undefined}
              aria-label={hasBadge ? `${label} (${badge})` : undefined}
              className={cn(
                "flex h-16 flex-1 flex-col items-center justify-center gap-1 text-caption font-medium focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring",
                isActive ? "text-interactive-primary" : "text-muted-foreground",
              )}
            >
              {/* The active tab's icon sits in a pill, the pattern phones
                  use for their own bottom bars; colour alone was a thin cue. */}
              <span
                className={cn(
                  "relative flex h-7 w-14 items-center justify-center rounded-full transition-colors",
                  isActive && "bg-primary-soft",
                )}
              >
                <Icon className="h-5 w-5" aria-hidden="true" />
                {hasBadge && (
                  <span
                    aria-hidden="true"
                    className="absolute -top-0.5 right-2 flex h-4 min-w-4 items-center justify-center rounded-full bg-status-error px-1 text-caption font-semibold tabular-nums leading-none text-text-inverse"
                  >
                    {badge > 99 ? "99+" : badge}
                  </span>
                )}
              </span>
              <span className="max-w-full text-center leading-tight [overflow-wrap:anywhere]">
                {label}
              </span>
            </Link>
          );
        })}
        <button
          type="button"
          onClick={() => setMoreOpen(true)}
          className="relative flex h-16 flex-1 flex-col items-center justify-center gap-1 text-caption font-medium text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring"
        >
          <span className="flex h-7 w-14 items-center justify-center rounded-full">
            <Menu className="h-5 w-5" aria-hidden="true" />
          </span>
          <span className="max-w-full text-center leading-tight [overflow-wrap:anywhere]">
            {t("nav.more", "More")}
          </span>
          {showSetupDot && (
            <span
              aria-hidden="true"
              className="absolute right-1/4 top-1.5 h-2.5 w-2.5 rounded-full bg-brand-accent"
            />
          )}
        </button>
      </nav>

      {/* The drawer rides the sidebar's own surface tokens, so mobile and
          desktop navigation share one identity — on the content background
          the rows' sidebar-foreground text was unreadable in light mode. The
          "touch" density gives phone-sized rows. */}
      <Sheet
        open={moreOpen}
        onOpenChange={setMoreOpen}
        title={t("nav.more_navigation", "More navigation")}
        className="border-sidebar-border bg-sidebar text-sidebar-foreground"
      >
        <div className="flex h-14 shrink-0 items-center gap-2 border-b border-sidebar-border px-6">
          <TenantLogoBadge surface="dark" />
        </div>
        <div className="py-2">
          <SidebarNav size="touch" onNavigate={() => setMoreOpen(false)} />
        </div>
      </Sheet>
    </>
  );
}
