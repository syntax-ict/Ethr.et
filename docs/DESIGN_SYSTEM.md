# ETHR Design System (v2.1)

**The code is the authority.** Tokens live in `src/src/styles/globals.css` (the `@theme` block, `:root`, `.dark`, `.high-contrast`). Components live in `src/src/components/{ui,patterns,shared,dashboard,layouts}`. When this file and the code disagree, the code is right and this file is stale. It was last reconciled with `main` on 2026-11-30 (frontend upgrade plan, slice S13: [`audit/frontend/FRONTEND-UPGRADE-PLAN-2026-11-28.md`](audit/frontend/FRONTEND-UPGRADE-PLAN-2026-11-28.md)). Anything described here that does not exist is marked "not built".

## Design Philosophy

ETHR is an Ethiopian enterprise product. It must project visual authority and cultural identity while maintaining the information density that HR professionals need. It is not a consumer app and it is not a generic SaaS template.

Three principles guide every design decision:

1. **Density over decoration.** HR power users manage hundreds of employees. Every pixel of whitespace must earn its place.
2. **Ethiopian identity, not Ethiopian kitsch.** One cultural element (tibeb pattern), Sunrise accent, and Amharic typography. No flags, no coffee imagery, no maps.
3. **Mobile-first for employees, desktop-first for admins.** Employees check attendance on their phones. HR managers process payroll on desktops. Design for both realities.

---

## Color System

### Brand Colors

| Name | Hex | Carried by | Usage |
|---|---|---|---|
| Primary (ETHR Blue) | `#0F4C75` | `--interactive-primary` in light | Primary buttons, links, focus ring, the logo tile |
| Midnight | `#0A2540` | `--surface-sidebar`, `--text-primary`, `--interactive-hover` in light | Sidebar background, text, hover |
| Sky | `#4A9FD8` | `--interactive-primary` and `--interactive-focus` in dark | The interactive blue on dark surfaces. It replaced `#3282B8`, which measured below AA |
| Sunrise | `#E8A838` | `--brand-accent` (`#FBBF24` in dark, `#B8860B` in high contrast) | Fills, badges, highlights, chart series 3. **Never text on white** (2.08:1). Text that must read as brand uses `--brand-on-soft` |
| Paper | `#F7F5F0` | `--surface-paper` | Marketing ground only. In dark and high contrast it is the page surface |

**`--color-accent` is not Sunrise.** In the shadcn bridge, `--accent` (utilities `bg-accent`, `hover:bg-accent`) is `--surface-secondary`: a quiet hover and selected surface, with `--accent-foreground` set to `--text-primary`. The brand accent is `--brand-accent` (utilities `bg-brand-accent`, `text-brand-accent-foreground`). Sunrise is a light colour in every theme, so a fill on it takes `--brand-accent-foreground`, never `text-foreground`.

The palette and its contrast figures are in [`brand/README.md`](brand/README.md).

### Themes

There are three: light (`:root`), dark (`.dark`) and high contrast (`.high-contrast`, light-based, black on white, 3px focus outline). `src/src/app/providers.tsx` configures next-themes with `attribute="class"`, `defaultTheme="system"`, `enableSystem` and `themes={["light", "dark", "high-contrast"]}`. The theme is therefore a **class on `<html>`**, not a `data-theme` attribute, and nothing in the code selects on `data-theme`. The picker is in the header menu (`components/layouts/app-header.tsx`) and under Profile, Preferences.

`globals.css` declares `@custom-variant dark (&:where(.dark, .dark *))`, so every `dark:` utility follows the theme picker and not the operating system. That variant matches `.dark` only: under `.high-contrast` a `dark:` utility does not fire, which is one more reason to use semantic tokens (they repaint in all three themes) and not `dark:` pairs. `@media print` resets all three themes to light values, so a payslip printed from dark mode prints dark ink on white.

### Status Colors

| Token | Light Mode | Dark Mode | Usage |
|---|---|---|---|
| `--status-success` | `#047857` | `#34D399` | Confirmed, approved, present |
| `--status-warning` | `#92400E` | `#FBBF24` | Late, pending, expiring |
| `--status-error` | `#B91C1C` | `#F87171` | Rejected, absent, failed |
| `--status-info` | `#0369A1` | `#38BDF8` | Informational, on leave |

### Neutral Scale

These are reference values, not tokens: the semantic tokens below use them. Write the semantic token, never the shade.

| Shade | Light Mode | Dark Mode |
|---|---|---|
| Neutral 50 | `#F8FAFC` | `#0F172A` |
| Neutral 100 | `#F1F5F9` | `#1E293B` |
| Neutral 200 | `#E2E8F0` | `#334155` |
| Neutral 300 | `#CBD5E1` | `#475569` |
| Neutral 500 | `#64748B` | `#94A3B8` |
| Neutral 700 | `#334155` | `#CBD5E1` |
| Neutral 900 | `#0F172A` | `#F1F5F9` |

### Semantic Token Map

All components reference semantic tokens, never raw hex values. Each token is declared as `--name` on `:root`, `.dark` and `.high-contrast`, and exposed to Tailwind as `--color-name` in `@theme`, so the utilities are `bg-surface-secondary`, `text-text-secondary`, `border-border-default` and so on.

| Token | Purpose | Light | Dark |
|---|---|---|---|
| `--surface-primary` | Page background | `#FFFFFF` | `#0F172A` |
| `--surface-secondary` | Muted and secondary surface | `#F8FAFC` | `#1E293B` |
| `--surface-elevated` | Modal and dropdown background | `#FFFFFF` | `#1E293B` |
| `--surface-paper` | Marketing ground | `#F7F5F0` | the page surface |
| `--surface-sidebar` | Sidebar | `#0A2540` | `#020617` |
| `--text-primary` | Headings, body | `#0A2540` | `#F1F5F9` |
| `--text-secondary` | Labels, captions | `#475569` | `#94A3B8` |
| `--text-inverse` | Text on a primary fill | `#FFFFFF` | `#0F172A` |
| `--border-default` | Card and input borders | `#E2E8F0` | `#334155` |
| `--interactive-primary` | Buttons, links | `#0F4C75` | `#4A9FD8` |
| `--interactive-hover` | Hover states | `#0A2540` | `#60A5FA` |

A card is `--card`, which is `--surface-primary` in light and `--surface-secondary` in dark. The shadcn names (`--background`, `--primary`, `--muted`, `--border`, and the rest) are derived from these tokens in each theme, so the primitives in `components/ui` repaint with them. For any value not listed here, read `globals.css`; this table names the ones worth remembering and does not copy the block, because a copied block is how this file drifted.

### Status Soft Containers

Tinted alert banners, KPI tiles and status badges use a three-token set per family
instead of raw palette shades. Each token repaints per theme, so **consumers never
write a `dark:` variant** for status colour.

| Utility | Purpose |
|---|---|
| `bg-{family}-soft` | Tinted container background |
| `text-{family}-on-soft` | Text/icon colour that sits on that tint |
| `border-{family}-edge` | Border of the tinted container |

Families: `success`, `warning`, `destructive`, `info`, `primary`, `brand` (Sunrise),
`neutral`. `design-token-contrast.test.ts` holds the pairs to WCAG AA in Light, Dark
and High Contrast.

```tsx
// before
<div className="border border-amber-300 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/30">
  <p className="text-amber-900 dark:text-amber-300">Offline</p>
</div>

// after
<div className="border border-warning-edge bg-warning-soft">
  <p className="text-warning-on-soft">Offline</p>
</div>
```

For a *solid* status fill (dots, pills, selected toggles) use `bg-success` /
`bg-warning` / `bg-destructive` / `bg-info` / `bg-brand-accent` with the matching
`text-{family}-foreground`, or `text-text-inverse`. Never `text-white`, which
inverts wrongly once the status colour lightens in dark mode.

**Rule:** `text-blue-600` or `bg-slate-100` is banned in components. Use the semantic
utilities above (or `text-[var(--color-interactive-primary)]`). Enforced by
`src/src/test/semantic-color-tokens.test.ts`, which fails the suite if any raw Tailwind
palette class reappears under `src/`.

---

## Typography

### Font Stack

What `src/src/app/root-shell.tsx` actually loads, through `next/font/google`, self-hosted so no request reaches Google at runtime:

| Role | Family | Where it applies | Notes |
|---|---|---|---|
| Display | Manrope | `h1` to `h3` (base layer) and `font-display` | Not preloaded; Latin only. Amharic headings fall through per glyph to the Ethiopic face |
| Body | Inter | `font-sans`, the page default | Latin subset, preloaded |
| Amharic | Noto Sans Ethiopic | Any Ethiopic glyph, through `--font-sans` and `--font-display` | Not preloaded (198 KB against Inter's 48 KB). The `unicode-range` makes a browser fetch it only when an Ethiopic glyph is laid out |
| Mono | **System monospace** | `font-mono` | Nothing loads a mono face. `--font-mono` still names "JetBrains Mono" first, so it applies only on a device that happens to have it installed; otherwise it resolves to `ui-monospace`, SF Mono, Cascadia Code, Menlo, Consolas. Pair with `tabular-nums` |

The frontend upgrade plan (decision 3) decided **not** to load JetBrains Mono: another font costs mobile LCP, which is already slow. The leftover name in the `--font-mono` stack has not been removed yet; do not read it as a loaded font.

### Type Scale

Defined as tokens in `src/src/styles/globals.css` (`@theme`). Each utility sets size and line height, and the headline steps set a weight too.

| Utility | Size / line height | Weight token | Usage |
|---|---|---|---|
| `text-display` | 30 / 36px | 600 | Marketing hero only |
| `text-title` | 22 / 28px | 600 | The page `h1` |
| `text-heading` | 17 / 24px | 600 | Card and section titles |
| `text-body` | 14 / 20px | none | Default operational text |
| `text-label` | 13 / 18px | 500 | Form labels, table headers |
| `text-caption` | 12 / 16px | none | Metadata and help lines. **The floor: no readable text under 12px** |
| `text-numeric` | 14 / 20px | none | Amounts, codes, times; pair with `font-mono tabular-nums` |

The scale's own weights top out at 600. `font-bold` is not banned and still appears (89 lines under `src/src` contain `font-bold` or `font-extrabold`); no test holds it. `design-ratchets.test.ts` holds `text-[10px]` and `text-[11px]` at a falling ceiling (see [The ratchets](#the-ratchets)). `--leading-amharic` (1.7) is applied to running text under `:lang(am)`.

### `cn()` and the tokens

`cn()` (in `src/src/lib/utils/cn.ts`) is `clsx` plus `tailwind-merge`, and tailwind-merge knows only Tailwind's own scales. ETHR's type tokens (`display`, `title`, `heading`, `body`, `label`, `caption`, `numeric`) and its spacing tokens (`page`, `section`, `stack`, `inline`, `row-compact`, `row-comfortable`, `touch`) are registered in `cn.ts` through `extendTailwindMerge`. Without that, `cn("text-caption", "text-muted-foreground")` read `text-caption` as a colour and dropped it, and a help line asked for 12px and rendered at 16px. **When you add a type or spacing token to `@theme`, add its name to the matching list in `cn.ts` in the same change**, or `cn()` will silently drop it next to a colour class or a Tailwind size.

### Amharic Typography Rules

- **Line height:** 1.6 to 1.8 for Amharic text (characters clip at 1.5). Applied as `--leading-amharic` (1.7) to running text under `:lang(am)`; sized utilities keep their own line height
- **One key per sentence:** a value goes inside its sentence through a placeholder, `t("x.count", ":count records", { count })`, never glued to a separately translated word. Amharic word order differs from English; `design-ratchets` counts glued sentences and fails if they grow
- **Column widths:** Amharic characters are wider than Latin. Allow 120% width for Amharic columns in DataTable
- **Truncation:** `text-overflow: ellipsis` works but test with actual Amharic data
- **Word break:** Amharic does not hyphenate. Use `overflow-wrap: break-word`, not `word-break: break-all`
- **Sorting:** MariaDB `utf8mb4_unicode_ci` collation handles Amharic sorting
- **Search:** FULLTEXT index tokenizes Amharic correctly (test and verify)
- **Number formatting:** Ethiopia uses comma as thousands separator and period for decimal (same as US): `1,234.56 ETB`

---

## Spacing

Base unit: 4px, Tailwind's default scale (`p-4` is 16px, and so on). On top of it, `globals.css` defines these rhythm tokens and sizes:

| Utility | Value | Usage |
|---|---|---|
| `p-page` | 24px, 16px under 640px | Page padding |
| `space-y-section` | 32px | Between sections of a page |
| `gap-stack` | 16px | Between stacked components |
| `gap-inline` | 8px | Between inline items, icon gaps |
| `h-row-compact` | 36px | Table rows on operational pages |
| `h-row-comfortable` | 48px | Rows on marketing, auth and the kiosk |
| `min-h-touch`, `min-w-touch` | **44px** (`--spacing-touch`) | Anything tapped on a phone |

**Touch targets are 44px, not 48px.** `Button` is at least 44px tall below the `sm` breakpoint (640px) in every size, and the icon size is also at least 44px wide; the `link` variant is exempt because it sits inside running text. From `sm` up the heights are unchanged: default 36px, `sm` 32px, `lg` 40px, icon 36px. A control that is not a `Button` (a raw `<button>`, a link) has to carry `min-h-touch` itself; `design-ratchets` counts raw buttons for that reason.

**Density** is set once on a page container, never per component: `data-density="compact"` (the default: 36px rows, 32px controls, 8px gaps) or `data-density="comfortable"` (48px rows, 44px controls, 16px gaps). Components read `--density-row`, `--density-control` and `--density-gap`.

---

## Elevation (Shadows)

`@theme` defines the Tailwind shadow scale, coloured by `--shadow-color`, which is set per theme (a blue-grey in light, near black in dark, black in high contrast). There is no separate "reduce by 50% in dark" rule: the colour is darker and the opacities below are the same in every theme.

| Utility | Value (opacity in the theme's shadow colour) | Used by |
|---|---|---|
| `shadow-2xs` | 0 1px 2px, 4% | |
| `shadow-xs` | 0 1px 2px, 6% | |
| `shadow-sm` | 0 1px 2px 6% and 0 1px 3px 8% | `Button` outline, secondary and destructive |
| `shadow` | 0 1px 2px -1px 8% and 0 2px 4px 8% | `Card`, `Button` default |
| `shadow-md` | 0 2px 4px -2px 8% and 0 4px 8px -1px 10% | |
| `shadow-lg` | 0 4px 6px -4px 8% and 0 8px 16px -2px 12% | `Dialog` and `Sheet` content |
| `shadow-xl` | 0 8px 10px -6px 10% and 0 16px 32px -4px 14% | |
| `shadow-2xl` | 0 24px 48px -12px, 24% | |

---

## Border Radius

| Token | Value | Used by |
|---|---|---|
| `radius-sm` | 4px | Base focus outline |
| `radius-md` (`rounded-md`) | 6px | `Input`, `Button`, `Select` |
| `radius-lg` (`rounded-lg`) | 8px | `Alert`, centred `Dialog` from `sm` up |
| `radius-xl` (`rounded-xl`) | 12px | `Card`, the phone bottom sheet's top corners |
| `rounded-full` | 9999px | Pills, badges, avatars |

---

## Signature Element: Ethiopian Tibeb Pattern

A geometric border pattern derived from Ethiopian traditional textile weaving (tilf). It is drawn in CSS, not as an SVG, in three places: a 2px strip at the foot of the sidebar (`components/layouts/app-sidebar.tsx`, a repeating gradient of the sidebar foreground at 25% and `--brand-accent` at 60%); a band at the bottom of the auth layout, the sign-in and register pages (`app/(auth)/auth-layout-client.tsx`); and a stripe above the footer of the organisation portal (`features/auth/components/portal-chrome.tsx`). The social share image carries the same band as flat rectangles (`components/marketing/og-card.tsx`). It must stay subtle: a cultural whisper, not a shout.

The marketing section dividers and the payslip header border that earlier versions of this file listed were not found in the code; check a page before assuming one.

---

## Component Library

Every status below is checked against `src/src/components` on `main` (2026-11-30). A row marked "not built" has no component of that name; where something does the same job under another name, the row says so.

### Layout Components

| Component | Description | Mobile Behavior |
|---|---|---|
| Dashboard shell (`app/(dashboard)/layout.tsx`, `dashboard-shell.tsx`) | `AppSidebar` + `AppHeader` + `PageTitleBar` + content. There is no component called `DashboardLayout` | Below `lg` (1024px) the sidebar is hidden, the header shows the organisation logo and a search button, and `mobile-bottom-nav.tsx` draws the tab bar |
| `MobileBottomNav` (`components/layouts/mobile-bottom-nav.tsx`) | Bottom tab bar. The tabs are `MOBILE_TABS` in `lib/navigation/registry.ts`: Home, Attendance, Leave, then Approvals for approvers or Payslips for everyone else, then More (opens the full navigation in a `Sheet`). There is no component called `MobileTabBar` | `lg:hidden`: shown on every signed-in page below 1024px, for every role |
| Auth, marketing, kiosk layouts | Route-level `layout.tsx` files (`app/(auth)`, `app/(marketing)/[locale]`, `app/kiosk`) with `marketing-header` and `marketing-footer`. There are no components called `AuthLayout`, `MarketingLayout`, `KioskLayout` or `OnboardingLayout` | The marketing menu collapses below `md` |
| `PageTitleBar` + `PageActions` | The one page title, breadcrumb and action slot; see Navigation Components | |

### Data Display

| Component | Props | Notes |
|---|---|---|
| `DataTable` (`patterns/DataTable.tsx`) | columns, data, meta, selection, expansion, export | TanStack Table v8. Sorting, a column-visibility menu, row selection, row expansion, CSV export, skeleton rows, an empty state, columns pinned left or right (`meta.pinned`) and hidden below a breakpoint (`meta.hideBelow`). **Not built:** virtual scroll, column resizing, inline edit, cell keyboard navigation. It is the employees grid only; every other list uses `SimpleTable`. It does not yet set `aria-sort` (finding W-31 of the web interface audit) |
| `StatCard` (`dashboard/stat-card.tsx`) | label, value, icon, tone, hint, delta, spark, href, loading | The one KPI tile. `delta` carries direction, value and whether up is good; `spark` is a small trend line (two points or more) |
| `StatusBadge` (`shared/status-badge.tsx`) | status, domain, label, dot, dotClassName, capitalize | A soft-container pill. **The colour comes from `lib/status/registry.ts`**, the one table for every status in the product. Pass `domain` when a status means different things in different places (see below). Do not write a local status-to-colour map: `design-ratchets` counts them |
| `ChartCard` (`dashboard/chart-card.tsx`) | title, description, action, footer, children | The chart frame, with a "show as table" alternative (`ChartTableColumn`). Theme colours come from `dashboard/chart-theme.tsx`. There is no component called `ChartWrapper` |
| `ProgressRing` (`dashboard/progress-ring.tsx`) | | Exists and is used by `summary-band.tsx` |
| `Sparkline`, `Heatmap` (`dashboard/`) | | Exist |
| `Timeline`, `ApprovalChain`, `ComparisonCard`, `AvatarGroup` | | **Not built.** No component of these names exists. Approval chains are a settings page, not a display component |
| `CurrencyDisplay` (`shared/currency-display.tsx`) | cents, className | Formats integer cents as `1,234.56 ETB` |
| `CompactCurrency` (same file) | cents | An amount fitted to a tile (`2.59M ETB`), the exact figure as its tooltip |
| `EmployeeAvatar` | name, photoThumbUrl, photoUrl, className, fallbackClassName | The only way to render a person. Falls back thumbnail, full-size, initials. Initials split on grapheme boundaries so Amharic syllables stay intact. Never hand-roll `name.split(" ").map(n => n[0])` |
| `SimpleTable` (`shared/simple-table.tsx`) | headers, rows, align, colClassName, caption, maxHeight, footerCells, mobileCards, **empty**, **numeric**, **sorted** | The light table for lists and settings. `colClassName` hides a column below a breakpoint (`hidden sm:table-cell`); `mobileCards` draws each row as a card on a phone, the first cell as its title (leave it off for grids). `empty` renders an `EmptyState` in place of the rows (table and card layouts). `numeric` is per column: right-aligned with `tabular-nums`. `sorted` is per column, `"ascending"` or `"descending"`, drawn as `aria-sort`. A row is no longer `role="button"`: a row with `href` gets a real link in its first cell, a row with `onClick` a real button, and a click elsewhere on the row follows it unless it landed on the row's own buttons |
| `PaginationControls` | meta, onPageChange | The one pager. Says "Showing 1 to 25 of 120" when the API sends `from`/`to` |
| `Stepper` | steps, label | Where a process stands: calculate, review, approve. Each step states its state in words for screen readers; the current one carries `aria-current="step"`. A step may carry an `href` to its part of a page |

#### Status registry domains

`StatusDomain` in `lib/status/registry.ts` is: `payroll_run`, `announcement`, `integrity_severity`, `leave_request`, `vacancy`, `device`, `device_command`, `recruitment_stage`, `support_request`, `voice_concern`, `timesheet_code`, `timesheet_period`, `next_step`, `compliance_check`, `pay_difference`, `data_export`, `operations`, `webhook_delivery`, `sign_in`. A status with no domain row falls back to the shared table, then to neutral. Tones are `success`, `warning`, `error`, `info`, `primary`, `neutral`. Read classes without a badge with `statusClasses()` or `toneClasses()` (which also gives a `solid` fill for dots). To add a status, add it to the registry; never colour it at the page.

### Form Components

| Component | Props | Notes |
|---|---|---|
| `FormField` (`patterns/FormField.tsx`) | id, label, required, hint, error, children | Label, control, hint and error with the ARIA wiring done once (`aria-invalid`, `aria-required`, `aria-describedby`, an error with `role="alert"`). A function child receives the wiring for composite controls. Use with `useZodForm` and `FormErrorSummary` |
| `CurrencyInput` | value, onChange | ETB input that works in integer cents, with an `ETB` prefix |
| `PhoneInput` | value, onChange | The value is `+251` plus nine digits. A pasted `09...`, `+251...` or `251...` is normalised to that, not cut |
| `DualCalendarDateInput` | | Gregorian and Ethiopian date entry. The name `DualCalendarPicker` is not built |
| `AddressForm` (`shared/address-fields.tsx`) | value, onChange, errors | Ethiopian address over the shared pick lists: region, then a sub-city in Addis Ababa or a zone and town elsewhere, then woreda, kebele, house number. Each pick clears. Also `addressToPayload` and `useFormatAddress` |
| `FileUpload`, `FilePreview` | | **Not built** as shared components. Uploads are per feature (`brand-image-upload`, `logo-upload`, `marketing-image-upload`, the announcement editor) |
| `SearchInput` | value, onChange, placeholder, debounceMs | Debounced (300 ms by default), a clear button, and a screen-reader label (`label`, defaulting to the placeholder) |
| `InputWithUnit` (`shared/input-with-unit.tsx`) | unit, plus every `Input` prop | An input with its unit as a visible suffix, `inputMode="numeric"`, and the unit linked through `aria-describedby`. The unit never goes in the label |
| `RadioGroup`, `RadioGroupItem` (`ui/radio-group.tsx`) | `variant="segmented"` | `default` is a column of round radios. `segmented` is the pill look of `ui/tabs` for 2 to 4 short options in a row, with real radio semantics (arrow keys, "2 of 3"). Built on `@radix-ui/react-radio-group`, a direct dependency since 2026-11-29 (#950) |
| `SettingRow`, `HowItWorks` (`patterns/SettingRow.tsx`) | id, title, description, details, badge, warning, error, stacked | One labelled setting; see [Writing settings](#writing-settings) |
| `SettingsSection` (`patterns/SettingsSection.tsx`) | title, icon, intro, details | A `Card` with an `h2`, a one-line intro and `SettingRow` children. It has no save of its own: the page keeps its one Save and its save-status announcement |
| `CrudSection`, `useCrudSection` | crud, title, query, form | A list with an add and edit dialog and a confirmed delete. The hook owns the dialog state and the two requests, and shows the server's reason when a save is refused; the page owns its fields and rows |
| `CrudField`, `CrudFieldRow` | label, required | A label that wraps its control, so it names and focuses it; rows stack on a phone |
| `ReasonDialog` (`shared/reason-dialog.tsx`) | open, onOpenChange, title, description, label, hint, placeholder, confirmLabel, loading, maxLength (default 1000), onConfirm(reason) | Asks why before a refusal. The reason is required and trimmed; confirm stays off until one is typed; the field clears each time the dialog opens. The component takes one reason string; whether a caller applies it to a batch is the caller's choice |

### Feedback Components

| Component | Props | Notes |
|---|---|---|
| `QueryBoundary` (`patterns/QueryBoundary.tsx`) | query, loading, empty, error, isEmpty, children | Wraps a TanStack Query result and renders skeleton, error, empty or success. **Required on every data-fetching component** (or the screen handles `isError` itself; `design-ratchets` holds silent failures at 0). The default skeleton is `role="status"` with a screen-reader "Loading" text, so loading is announced. The default empty is `EmptyState`; the old private `DefaultEmpty` is gone |
| `EmptyState` (`shared/empty-state.tsx`) | icon, title, description, action, **headingLevel** | The title is an `h3` by default; pass `headingLevel="h2"` straight under a page title and `"h4"` where it nests deeper. A call to action goes in `action` |
| `ErrorState` | onRetry, compact, title, hint | A failed load says so, with Try again. Never let a failed list fall through to its empty state |
| `Skeleton` (`ui/skeleton.tsx`), `ListPageSkeleton`, `DashboardPageSkeleton`, `DetailPageSkeleton`, `SettingsPageSkeleton` (`patterns/PageSkeleton.tsx`) | | The loading shapes. There is no component called `LoadingSkeleton` |
| `ConfirmDialog`, `useConfirm` | title, description, confirmLabel, cancelLabel, variant, loading | Confirmation before an irreversible action. **`variant` is `"default"` or `"destructive"`**, not `danger` or `warning`. Prefer `useConfirm()`; native `confirm()` is banned (ratchet at 0) |
| `Alert`, `AlertTitle`, `AlertDescription` (`ui/alert.tsx`) | variant (`info`, `success`, `warning`, `destructive`, `neutral`), icon, **action**, **dismiss**, dismissLabel | Inline status that is part of the page, on the soft-container tokens. `action` is a control at the trailing edge (a "Retry" button); `dismiss` makes it dismissable with a named close button, and the caller hides it. Only `destructive` is `role="alert"`; the rest are `role="status"`. For a transient confirmation use a toast; for a blocking question use `ConfirmDialog` |
| `Button` (`ui/button.tsx`) | variant, size, asChild, **loading** | `loading` shows a spinner, sets `aria-busy` and disables the button, so it cannot be pressed twice. Use it instead of placing a `Loader2` inside a button (ratchet). With `asChild` there is no room for a spinner, so only `aria-busy` is set |
| `Card`, `CardTitle` (`ui/card.tsx`) | `CardTitle as` | `CardTitle` renders an **`h2` by default** so a page's cards appear in the heading outline. Under a page's own `h2` section pass `as="h3"`; pass `as="div"` where the title is not a heading. The look is the same |
| `Dialog`, `DialogContent` (`ui/dialog.tsx`) | mobileSheet | **A bottom sheet below `sm`** (640px): full width, rounded top, at most 90dvh tall, scrolling inside, with bottom padding that clears the home indicator (`env(safe-area-inset-bottom)`). From `sm` up it is the centred dialog. Pass `mobileSheet={false}` for a dialog that must stay at the top (the command palette does, so its list sits under the keyboard's input) |
| `Sheet` (`ui/sheet.tsx`) | side (`left`, `right`, `bottom`), title, showTitle, description | A modal panel on Radix Dialog with a required accessible name. `side="bottom"` docks to the bottom edge, full width, at most 90dvh, and clears the home indicator. The navigation sheets are `left` |
| `UndoToast` | | **Not built.** There is no undo toast; results use `AppToaster` (sonner), settings use `SaveStatus` inline, and irreversible actions ask first with `ConfirmDialog` |
| `OfflineBanner` | none | Persistent banner when offline. Not a disappearing toast. A polite live region that stays mounted, so it is announced when it appears |

### Navigation Components

| Component | Props | Notes |
|---|---|---|
| `CommandPalette` | none | Ctrl+K or Cmd+K, or the header search. Search employees and pages, quick actions. Reads the same registry as the sidebar, so it never offers a page the sidebar would hide |
| `PageActions` | actions | A page's action buttons, drawn on the right of the shell's title bar. The title, description and breadcrumb come from `lib/route-meta.ts`, not from the page |
| `PrintAction` (`shared/print-action.tsx`) | | The print and PDF control. There is no component called `PrintButton`. Printing resets every theme to light through `@media print` |
| `FilterBar`, `useQueryFilters` | activeCount, onClear | A list's search and filters, kept in the address (`?status=...`), so a reload keeps them and a link shares them. Defaults stay out of the address; unknown values fall back |
| `RouteRedirect` | to | A page that moved. The static export has no server redirects, so the old address replaces itself with the new one and keeps its query |

---

## Writing settings

Every settings screen follows one standard, so a person can scan, compare and decide without reading paragraphs. It is the convention of Stripe, Linear, GitHub and Google Workspace settings, in ETHR's house copy style (sentence case, no long dash, no emoji, no exclamation mark). Build it from `SettingsSection`, `SettingRow`, `InputWithUnit` and the segmented `RadioGroup`; do not hand-assemble the shape.

| Part | Rule | Example |
|---|---|---|
| Label | A noun phrase of 2 to 4 words, sentence case. No unit in brackets | Daily overtime limit |
| Unit | A suffix inside the input (`InputWithUnit`), never in the label | `120` min, `70` %, `100` m, `7` days |
| One-line help | What happens **when it is on**, in the present tense, **12 words at most** (about 90 characters in English). A switch's help starts with a verb | Refuses phone check-ins from outside the branch area. |
| Details (optional) | Behind a closed "How it works" disclosure (the `details` prop): the law, the limits and the edge cases. Nothing is deleted; it moves out of the way | Proclamation 1156/2019 Art. 59; a third of basic pay at most |
| Effect tag (optional) | A small neutral badge (the `badge` prop) when the setting changes records or pay | Writes attendance, Affects pay, Needs consent |
| Warning | Shown only when it applies, as an inline `Alert` (the `warning` prop), not as prose | Tell your staff in writing before you turn this on. |
| Choice of 2 to 4 options | A segmented control (`RadioGroup variant="segmented"`) that shows the selected option's one-line effect, not one paragraph describing all of them | Off, Advisory, Required |
| Section intro | One sentence, two lines at most (the `intro` prop of `SettingsSection`); anything more goes behind its own "How it works" | Each punch gets a risk score. A score never refuses a punch. |
| On or off | A `Switch` always sits inside a `SettingRow`, never alone, so it has a name and a description | |

`SettingRow` wires `aria-labelledby` to the title and `aria-describedby` to the **one-line help only**, so the details are not read out on every focus. That is a second reason the visible line must carry what matters.

**The rule the reviews established: a consequence that deletes data or changes pay stays on the visible line or in the row's `warning`, never only behind "How it works".** Someone who does not open the disclosure must still learn that the setting deletes selfies after a number of days, or deducts pay, before they turn it on. Moving the law and the edge cases into details is the point of the standard; moving the consequence is a defect. In the same way, **a view-only note keeps how to get access on the visible line**: say what permission to ask for and of whom, because a person who cannot change the setting needs that sentence more than anyone.

**Accuracy rule.** A shorter sentence that changes the behaviour, the law or a number is a defect. Check each rewrite against the code path it describes (the `PayrollEngine`, `TenantSecurityPolicy`, the command that sends reminders), not only against the old text.

**What holds it.** Two tests in `src/src/test/design-ratchets.test.ts`:

- **`helpTextLength`** counts help keys in `en.json` (keys ending `_desc`, `_help`, `_hint`, `_note` or `description`, with marketing and public-page prefixes excluded) that are **over 120 characters**. Its ceiling is in `CEILINGS` and must reach 0. Put the law and the limits in a `_details` key, which is not counted. The test reads English only; the 12-word writing rule above is stricter than the 120-character gate and is held by review, and the other languages are not length-checked by it.
- **`bareSettingSwitch`** counts `.tsx` files under `app/(dashboard)/settings/` and `features/settings/components/` that render a `<Switch` without importing `SettingRow`. The files it still allows are `settings/webhooks/page.tsx` (a per-row toggle in a list, a row action and not a setting), `landing-card.tsx` and `showcase-card.tsx` (another slice owns them).

`copy-style.test.ts` guards the house copy style. The standard is rolled out one area per pull request; the settings hub and `/settings/attendance` follow it, and the rest of the list (shifts, devices, the platform console, onboarding, the employee forms) is in the frontend upgrade plan, S3.

---

## The ratchets

`src/src/test/design-ratchets.test.ts` holds counts that may fall and may not grow. A ceiling is lowered in the same pull request that removes instances and is never raised. When it reaches 0 the rule is absolute and the ceiling stays at 0. The current ceilings live in `CEILINGS` in that file and are not repeated here.

| Name | What it counts | Goal |
|---|---|---|
| `sub12pxText` | `text-[10px]` and `text-[11px]` classes (the floor is 12px) | 0 |
| `nativeConfirm` | Native `confirm()` calls; use `ConfirmDialog` or `useConfirm` | 0 (absolute) |
| `discardedErrors` | An `onError: () =>` that takes no argument and so cannot show the server's reason | 0 (absolute) |
| `silentLoadFailures` | Signed-in screens that read `isLoading` and never `isError`, `QueryBoundary` or a `quiet-on-error:` comment | 0 (absolute) |
| `gluedSentences` | A value glued to a separately translated word (`{n} {t("records")}`) | 0 (absolute) |
| `rawSpinner` | A hand-placed `Loader2` with `animate-spin` inside a `<Button>`; use `<Button loading>` | 0 |
| `rawButton` | A raw `<button className=...>` outside `components/ui`; use `<Button>` | 0 |
| `helpTextLength` | Application help keys over 120 characters in `en.json` | 0 |
| `localStatusMaps` | A status-to-colour object literal outside `lib/status/` and `components/ui/`; use the registry. The remaining ones are the priority edges in `announcements-widget.tsx` | 0 |
| `bareSettingSwitch` | Settings files with a `<Switch` and no `SettingRow` | 0 |

Neighbouring guards that are not ceilings: `semantic-color-tokens.test.ts` (no raw Tailwind palette class under `src/`), `design-token-contrast.test.ts` (the soft-container and status pairs hold AA in all three themes), `copy-style.test.ts` (house copy style), `navigation-registry.test.ts` and `navigation-consolidation.test.tsx` (the registry, the palette and the phone tabs agree).

---

## Mobile Patterns

### Employee Mobile Experience (below 1024px)

- **Navigation:** `MobileBottomNav` bottom tabs (Home, Attendance, Leave, then Approvals or Payslips, then More). It is shown below `lg` (1024px), not below 768px
- **Modals:** below `sm` (640px) a `Dialog` is a bottom sheet and `Sheet` has a `bottom` side; both clear the home indicator
- **Touch targets:** minimum **44px** (`min-h-touch`) on `Button` below `sm`
- **Haptics:** built for the phone punch screen only (`lib/attendance/haptics.ts`, called from the punch button). It uses the Vibration API, so it works on Android browsers and does nothing on iPhone Safari; nothing on the screen depends on it
- **Pull-to-refresh and swipe actions on approval items:** not built. The kiosk lock only suppresses the browser's own pull-to-refresh
- **Offline:** persistent `OfflineBanner` when disconnected (not a disappearing toast)
- **Install:** the PWA install prompt is captured at startup (`listenForInstallPrompt`) and offered by `install-app.tsx`; the "after the 3rd visit" rule is not verified in code

### Breakpoints

Tailwind's defaults: `sm` 640px, `md` 768px, `lg` 1024px, `xl` 1280px.

| Width | What changes |
|---|---|
| Below 640px (`sm`) | Page padding 16px. Dialogs are bottom sheets. Buttons are at least 44px tall. Rows stack in `SettingRow` and `SimpleTable mobileCards` |
| Below 1024px (`lg`) | No sidebar. The header shows the organisation logo and a search button; `MobileBottomNav` is shown, and its More tab opens the full navigation in a left `Sheet` |
| 1024px and up | The sidebar is shown, 256px wide (`w-64`), or 64px (`w-16`, icons only) when the person collapses it with the header toggle or Ctrl+B. The collapse is the person's choice, not a breakpoint |
| 1280px and up (`xl`) | More of the header is shown (for example the account name beside the avatar) |

---

## Dark Mode

### Implementation

- Switch: next-themes sets the `dark` **class** on `<html>` (`attribute="class"`). The choice is System, Light, Dark or High contrast, made in the header menu or under Profile, Preferences. `data-theme` is not used
- `dark:` utilities follow that class through `@custom-variant dark`; they do not fire under `.high-contrast`
- All components use semantic tokens (never raw colors), which repaint in all three themes with no `dark:` variant
- Charts: `ChartCard` and `chart-theme.tsx` read the `--chart-*` tokens, which have a dark set
- The browser's address-bar colour follows the resolved theme (`ThemeColorSync`)
- Print: `@media print` resets light, dark and high contrast to light values

### Dark Mode Checklist (Per Component)

- [ ] Text readable against dark surface
- [ ] Borders visible (use `--border-default`)
- [ ] Status badges use the registry, which draws the soft-container pairs
- [ ] Form inputs: borders visible, placeholder readable
- [ ] No hardcoded colors anywhere
- [ ] Charts render with the `--chart-*` tokens

---

## Accessibility (WCAG 2.1 AA)

### Keyboard

- All interactive elements focusable
- Tab order matches visual order
- Focus ring: a 2px outline in `--ring` with a 2px offset (3px wide in high contrast), drawn on every `:focus-visible` by the base layer; a component that sets `focus-visible:outline-none` must draw its own ring
- Skip navigation link (hidden until focused) on the dashboard shell. The public site does not have one yet
- DataTable: cell-level arrow-key navigation is not built
- Modal/drawer: focus trapped, Escape closes
- Command palette: full keyboard navigation

### ARIA

- `aria-label` on icon-only buttons
- `aria-live="polite"` on notification toast container
- `aria-live="assertive"` on error messages
- `aria-expanded` on collapsible elements
- `aria-selected` on tabs
- `aria-current="page"` on active nav item
- `role="alert"` on form error summaries

### Color

- Contrast ratio: 4.5:1 for normal text, 3:1 for large text
- Status never conveyed by color alone (always paired with icon or text)
- Charts include text alternatives (data tables or descriptions)

### Language

- `lang` attribute on `<html>` switches with locale
- `lang="am"` on inline Amharic text when page is in English mode
