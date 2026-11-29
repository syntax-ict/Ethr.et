# Navigation and information architecture: acceptance document (S15)

Written 2026-11-29 for slice S15 of [`FRONTEND-UPGRADE-PLAN-2026-11-28.md`](FRONTEND-UPGRADE-PLAN-2026-11-28.md). Frontend only: no URL, route, API or permission changes. Everything below was measured from the code at `0bc73a29cd` (before) and from the branch (after). Where a figure could not be measured it says so.

**At a glance**

- **Verdict kept:** the tree's structure stays. Six changes: the phone tabs move into the registry, open groups are remembered, the console gets four headings, two section labels are renamed, duplicates are fixed or listed, one icon per address.
- **126 `page.tsx` files; 68 distinct addresses are carried by a registry row; 58 pages are reached only from inside a feature** (listed below).
- **No role gained or lost a sidebar row.** Two palette rows were removed for the platform account only (see D5).
- **am and om text for the six new labels is machine-assisted and owes a native read.**

## 1. Sources

| Question | Where it was read |
|---|---|
| What the sidebar, palette and settings nav offer | `src/src/lib/navigation/registry.ts` (`navSections`, `visibleDestinations`, `MORE_DESTINATIONS`, `SETTINGS_GROUPS`, `QUICK_ACTIONS`, `MOBILE_TABS`) |
| What a role holds | `usePermissions.ts` (`CAN_ABILITIES`, role levels) and the grants in `api/database/seeders/PermissionSeeder.php` (read only) |
| Page titles and breadcrumbs | `src/src/lib/route-meta.ts` |
| Pages on disk | every `page.tsx` under `src/src/app`, route groups removed |

The per-role trees were produced by running the registry's own `show` functions against each role's ability set, parsed from the seeder (a throwaway test, not committed). They are not read from role names.

## 2. Where a role's abilities come from

- **The six built-in roles** (`employee`, `supervisor`, `dept_admin`, `finance_admin`, `hr_admin`, `tenant_admin`) get cumulative grants from `PermissionSeeder::roleGrants()`, stored in `role_permissions`. `finance_admin` and `hr_admin` share level 70 and hold different abilities; the sidebar reads abilities, so the difference shows.
- **`super_admin`** has no `role_permissions` rows. `User::permissionNames()` returns every ability in the catalogue (`Permission::allNames()`), including `admin.manage`, which is `Permission::PLATFORM_ONLY` and can never be given to a custom role.
- **A custom role** adds abilities through `custom_role_permissions`; its holder keeps a base role, and the base role's level decides `isSupervisor` and `isTenantAdmin`. The matrix column "cust" is an example: base `employee` plus `payroll.viewAll`, `payroll.process`, `report.generate`.
- **The browser** receives the list from `/auth/me` and `usePermissions` turns it into `can.*` flags and the two level checks. Hiding a row is not authorisation; the API decides.

## 3. Route inventory

126 `page.tsx` files (one is the root `/`).

| Group | Pages | Notes |
|---|---|---|
| Carried by a registry row | 68 | 33 sidebar-only rows, 6 sidebar and quick action, 7 quick action only, 4 More (`/profile`, `/notifications`, `/support`, `/employees/contracts`), 15 settings pages, `/settings/users`, `/settings` and `/shifts` (settings and sidebar) |
| Marketing and public | 20 | `/[locale]` and its 10 sub-pages, `/contact`, `/faq`, `/features`, `/pricing`, `/privacy`, `/terms`, `/news`, `/news/[id]`, the root `/` |
| Sign-in and system | 13 | `/login` and its 8 sub-pages, `/register`, `/impersonate/claim`, `/offline`, `/kiosk` |
| Redirects kept for old links | 3 | `/attendance/settings` to `/settings/attendance`, `/settings/shifts` to `/shifts`, `/setup` to `/setup/guided` |
| Reached only from inside a feature | 22 | below |

Pages reached only from inside a feature, with the page that links to them (checked with a search of the source):

| Address | Linked from |
|---|---|
| `/attendance/scan`, `/attendance/intelligence`, `/attendance/kiosks`, `/attendance/qr`, `/attendance/import` | the Attendance records page (`attendance/page.tsx`) |
| `/devices/dashboard` | the Devices page |
| `/employees/from-device` | the add-employee menu, the device workforce dialogs |
| `/employees/letters` | the Employees page |
| `/profile/documents`, `/profile/preferences` | the profile layout's tabs |
| `/notifications/preferences` | the app header, profile preferences |
| `/reports/timesheet` | the Reports quick tab |
| `/settings/api-keys/reference` | the API keys page |
| `/shifts/roster`, `/shifts/assignments`, `/shifts/rotations` | the Shifts page |
| `/voice/insights` | the Voice page |
| `/devices/[id]`, `/employees/[id]`, `/payroll/[id]`, `/admin/tenants/[id]` | record pages, opened from their lists (links not traced one by one) |
| `/setup/guided` | the target of the `/setup` redirect; entry points not traced |

Not every one of these is a sidebar candidate. They are tabs, detail pages or tasks, and the plan's rule stands: the sidebar is the shortcut layer and the page's own tabs are the complete set.

## 4. The tree

### 4.1 Before (`0bc73a29cd`)

Tenant sections: Workspace, People, **Operations**, Finance, **Insights**, Communication, Admin (Settings, Billing, Platform for platform admins only). Platform console: one section, "Platform", with eleven flat rows. Phone tabs: hard-coded in `mobile-bottom-nav.tsx` (4 or 5 tabs of its own, with its own icons). Open groups: component state, lost on reload.

### 4.2 After

```
WORKSPACE          Dashboard, Approvals, My Attendance, Leave, My Payslips
PEOPLE             Employees, Organisation, Exit clearances, Vacancies, Directory
TIME & ATTENDANCE  Attendance (group of ten), Shifts & Schedules, Devices
FINANCE            Payroll (group: Runs, Loans, Cost Sharing)
REPORTS & ANALYTICS  Reports, Analytics
COMMUNICATION      Announcements, Voice
ADMIN              Settings, Billing

Platform console (platform super admin only):
OVERVIEW AND TENANTS         Admin Console, Tenants, Plans, Features
OPERATIONS                   Operations, Backups, SMS delivery
TRUST                        Audit Log, Support
PUBLIC SITE AND SETTINGS     Marketing site, Platform Settings
```

Phone tabs, unchanged in content: employees Home, Attendance, Leave, Payslips; approvers Approvals in place of Payslips; platform five (Admin Console, Tenants, Audit Log, Settings, Plans). Each is now a `MOBILE_TABS` entry that points at a destination the sidebar has and draws that destination's icon.

## 5. Role to navigation matrix

Sidebar rows by role, from the registry's `show` functions. Columns: emp = employee, sup = supervisor, dept = dept_admin, hr = hr_admin, fin = finance_admin, ten = tenant_admin, cust = custom payroll role (example above), super = super_admin. Row labels are the sidebar's. "Settings" leads to the first settings page the person may open, so it is `/settings/attendance` for HR, `/settings/payroll` for finance, `/settings/accounting` for the example custom role and `/settings` for the tenant admin.

| Section / row | Address | emp | sup | dept | hr | fin | ten | cust | super |
|---|---|---|---|---|---|---|---|---|---|
| Workspace: Dashboard | `/dashboard` | yes | yes | yes | yes | yes | yes | yes |  |
| Workspace: Approvals | `/approvals` |  | yes | yes | yes | yes | yes |  |  |
| Workspace: My Attendance | `/attendance` | yes | yes | yes |  |  |  | yes |  |
| Workspace: Leave | `/leave` | yes | yes | yes | yes | yes | yes | yes |  |
| Workspace: My Payslips | `/payroll/payslips` | yes | yes | yes | yes | yes | yes | yes |  |
| People: Employees | `/employees` |  |  |  | yes |  | yes |  |  |
| People: Organisation | `/organization` |  |  |  | yes |  | yes |  |  |
| People: Exit clearances | `/employees/exit-clearances` |  |  |  | yes | yes | yes |  |  |
| People: Vacancies, Directory | `/vacancies`, `/directory` | yes | yes | yes | yes | yes | yes | yes |  |
| Time & attendance: Records | `/attendance` |  |  |  | yes | yes | yes |  |  |
| Time & attendance: Team Attendance | `/attendance/team` |  | yes | yes | yes | yes | yes |  |  |
| Time & attendance: Corrections | `/attendance/corrections` |  | yes | yes | yes | yes | yes |  |  |
| Time & attendance: Overtime requests | `/attendance/overtime-requests` |  | yes | yes | yes | yes | yes |  |  |
| Time & attendance: Conflicts, Integrity, Phones | `/attendance/conflicts`, `/integrity`, `/devices` |  |  |  | yes |  | yes |  |  |
| Time & attendance: Overtime, Visits | `/attendance/overtime`, `/visits` |  |  |  | yes | yes | yes |  |  |
| Time & attendance: Photos | `/attendance/photos` |  |  | yes | yes |  | yes |  |  |
| Time & attendance: Shifts & Schedules, Devices | `/shifts`, `/devices` |  |  |  | yes |  | yes |  |  |
| Finance: Runs, Loans, Cost Sharing | `/payroll`, `/loans`, `/cost-sharing` |  |  |  |  | yes | yes | yes |  |
| Reports & analytics: Reports | `/reports` |  |  |  | yes | yes | yes | yes |  |
| Reports & analytics: Analytics | `/analytics` |  |  |  | yes | yes | yes |  |  |
| Communication: Announcements, Voice | `/announcements`, `/voice` | yes | yes | yes | yes | yes | yes | yes |  |
| Admin: Settings | first settings page held |  |  |  | yes | yes | yes | yes |  |
| Admin: Billing | `/billing` |  |  |  |  |  | yes |  |  |
| Platform console (11 rows) | `/admin/*` |  |  |  |  |  |  |  | yes |

What the matrix shows:

- **Employees and supervisors see no administration.** A supervisor adds the team's attendance, corrections and overtime requests, and Approvals.
- **HR and finance differ by ability, not by level.** HR has people and attendance administration and no Payroll group; finance has the Payroll group, Records, Overtime and Visits, and no Employees row. Both see Reports, Analytics and Exit clearances (finance through `payroll.manageLoan`).
- **The tenant admin holds everything the two hold, plus Billing and `/settings`.** Billing is gated on the level check `isTenantAdmin`, not on an ability.
- **A custom role is read by its abilities.** The example gets the Payroll group, Reports and a Settings row, and nothing of People.
- **A platform super admin gets the console only.** The tenant rows are absent (the registry returns a different tree), and the middleware bounces a tenant address back to `/admin`; that bounce was not exercised here.
- **Not verified here:** direct URL access by role (the plan's Playwright strand 1 matrix), and the 375px phone and am/om label checks. They need a running stack.

## 6. Duplicate findings

Each finding is either fixed in this PR or kept with a reason.

| # | Finding | Decision |
|---|---|---|
| D1 | **The eleven console rows were defined once and drawn twice**: in the platform section and in a tenant "Admin > Platform" group. The group's gate is `admin.manage`, which only a super admin holds, and a super admin is always given the platform tree, so the group could never draw. | **Fixed.** The group is removed; the console is drawn once. |
| D2 | **The phone tabs repeated hrefs, labels and icons** the registry already had. | **Fixed** (change 1). |
| D3 | `/attendance` had two icons: a clock for My Attendance and the phone tab, a checklist for Records. | **Fixed.** Records uses the clock. |
| D4 | `/shifts` had two icons: a calendar for the sidebar row, a stopwatch for Settings > Shift Rules. | **Fixed.** Both use the calendar. |
| D5 | **A platform super admin holds every ability**, so the palette offered them "Contracts ending" and eight quick actions (add employee, who is absent, import, run payroll, and so on). Each opens a tenant page the middleware sends back to `/admin`. | **Fixed.** Those rows now also test `!isSuperAdmin`, as the rows with no ability test already did. |
| D6 | `/shifts` is two rows: "Shifts & Schedules" in the sidebar and "Shift Rules" in the settings hub. | **Kept.** The settings hub is a complete list of configuration; the palette already shows one row per address. The old second screen, `/settings/shifts`, is a redirect. |
| D7 | `/settings` is several rows (Settings, General, Branding, Security, SSO) and its title bar says "General settings". | **Kept.** The sidebar row is the hub, the others are its tabs (`?tab=`), and the title is deliberate (`parent.labelKey`). |
| D8 | `/attendance` is titled "Attendance" while the sidebar says "Records" (admins) or "My Attendance" (everyone else). | **Kept.** The group names it in the sidebar and palette; the title bar has an `own` variant for the person's own record. |
| D9 | `/attendance/team` is "Team Attendance" in the sidebar and palette and "Team" in the title bar. `/shifts` is "Shifts & Schedules" and "Shifts". `/payroll` is "Runs" under the Payroll group and "Payroll" in the title bar. | **Kept, listed.** The title bar's words are in the route dictionaries for three languages; changing them is a copy change of its own. The group heading carries the missing word in the sidebar. |
| D10 | Quick actions share glyphs with destinations (Review pending approvals, Request Leave, Correct an attendance record). | **Kept.** Tasks, not destinations; same address, same glyph, so no conflict. |
| D11 | Different addresses share a glyph (for example Clock for My Attendance and Overtime requests; ListChecks for Runs and Leave Types). | **Kept, listed.** It does not break "one icon per address" and a new glyph set is a design decision. |
| D12 | Platform rows keep their own labels: "Admin Console" is the plan's "Overview", "Features" its "Feature controls". | **Kept.** A rename touches the phone tab, three dictionaries and the existing console tests for no change in behaviour. |

## 7. Routes that must not move

- **Every URL in section 3.** No `page.tsx` was added, moved or renamed.
- **The reserved top-level slugs in `Tenant::RESERVED_SUBDOMAINS`** (analytics, announcements, approvals, attendance, billing, contact, dashboard, devices, directory, employees, faq, features, impersonate, kiosk, leave, login, logout, news, notifications, offline, organization, payroll, pricing, privacy, profile, register, reports, settings, setup, shifts, terms, vacancies, voice and the locale codes). A tenant lives at `ethr.et/{slug}` and shares one namespace with these.
- **`RouteRedirect` pages**: `/attendance/settings`, `/settings/shifts`, `/setup`. They exist because the onboarding readiness check and old links point at them.
- **Deep links from email and the offline shell** into `/login/*`, `/impersonate/claim`, `/offline`, `/attendance/mobile` and the kiosk.

## 8. Migration mapping

| Was | Now | Where it shows |
|---|---|---|
| Section "Operations" (`nav.section.operations`) | "Time & attendance" (`nav.section.time_attendance`) | sidebar heading, breadcrumb, `ROUTE_META.section` of 21 routes |
| Section "Insights" (`nav.section.insights`) | "Reports & analytics" (`nav.section.reports_analytics`) | sidebar heading, breadcrumb, 3 routes |
| Section "Platform" (`nav.section.platform`) with 11 rows | four sections, keys `nav.section.platform_overview`, `_operations`, `_trust`, `_site` | sidebar, More sheet, breadcrumb for console pages |
| Tenant "Admin > Platform" group | removed (D1) | nothing, it never drew |
| Hard-coded phone tabs | `MOBILE_TABS`, `mobileTabsFor(ctx)` | phone bar |
| `expanded` component state | `ethr.nav.expanded` in `localStorage`, via `useLocalStorage` | sidebar groups |
| Records icon, Shift Rules icon | clock, calendar | sidebar, settings nav, palette |

The old section keys are removed from en, am and om, not kept as aliases, because nothing else reads them.

**Labels for native review (am and om):**

| Key | en | am | om |
|---|---|---|---|
| `nav.section.time_attendance` | Time & attendance | ጊዜና መገኘት | Yeroo fi argama |
| `nav.section.reports_analytics` | Reports & analytics | ሪፖርቶችና ትንታኔ | Gabaasaalee fi xiinxala |
| `nav.section.platform_overview` | Overview and tenants | አጠቃላይ እይታና ተከራዮች | Ilaalcha waliigalaa fi dhaabbilee |
| `nav.section.platform_operations` | Operations | ኦፕሬሽኖች | Hojmaata |
| `nav.section.platform_trust` | Trust | እምነት | Amanamummaa |
| `nav.section.platform_site` | Public site and settings | ይፋዊ ድረ ገጽና ቅንብሮች | Weebsaayitii ifaa fi qindaa'ina |

Attendance is መገኘት (Argama in Afaan Oromoo), as in the existing glossary. **am/om native read owed.** The long Amharic labels were not checked at 375px.

## 9. Tests

`src/src/test/navigation-consolidation.test.tsx`:

- every registry address (tree, platform, More, settings, quick actions, phone tabs) has a `page.tsx` and a `ROUTE_META` entry;
- one address has one icon across the sidebar, the palette and the tabs;
- `MOBILE_TABS` keeps the three tab sets, points at sidebar destinations with their icons, and the component holds no list of its own;
- the new labels in three dictionaries, the old keys gone, the tenant section order, the console's four headings and eleven rows, and no tenant task offered to a platform account;
- three ability-based sidebar checks (employee, custom role, finance against HR);
- expansion persists across a remount, a closed group stays closed, the active group opens and is not written down, bad storage is ignored.

Existing tests updated for the new words and order: `navigation-registry.test.ts`, `sidebar-structure.test.tsx`.
