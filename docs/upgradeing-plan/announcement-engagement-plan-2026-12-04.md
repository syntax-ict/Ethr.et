# Announcements: acknowledgement, read receipts, reactions

**Plan, 2026-12-04.** Minimum scope, decided. Checked against remote `main` at `b5a1d3e00e`.
Reference organisation: Raya Kobo Woreda (`/announcements`), a pitch contact, not a customer.

This builds PR 4 of `docs/audit/ETHR communication upgrade plan.md`, which was specified but never built. It adds reactions, and two rules the code check below turned up.

## 1. Decision

The goal is to prove which employees received, read and acknowledged a notice. Reactions are second. ETHR does not become a social feed.

| What the owner asked for | Built | How |
|---|---|---|
| Acknowledge | **Yes, PR 1** | "I have read and understood this", only on notices marked as needing it |
| Read receipts | **Yes, PR 1** | Recorded when the person opens the notice |
| Accountability for HR | **Yes, PR 1** | "Read by X of Y · Acknowledged Z", and who is pending, read or acknowledged |
| Appreciate | **Yes, PR 2** | Three reactions, one per person, in the app only |
| Respond (comments, replies) | No | Needs moderation, reporting and someone to look after each thread |
| Participate (RSVP, polls, surveys, registration) | No | A separate product |
| Bookmarks, reminders, analytics dashboard, approval workflow, topic subscriptions | No | Not needed to prove reach |

**The first follow-up, if the measure in section 7 stays low:** a reminder to people who have not acknowledged, then a CSV export of the readers list.

## 2. What exists and is reused, not rebuilt

| Piece | Where | Used for |
|---|---|---|
| Who may read a notice | `Announcement::scopeReadableBy()` (published, not expired, `visibleTo`) | Every new endpoint re-runs it |
| Who a notice was sent to | `NotifyAnnouncementAudienceJob::resolveAudience()` (private) | Moved into the model as `audienceOf()`, the "Y" in reach |
| Reading pane | `features/announcements/components/announcement-reading-pane.tsx` | The Acknowledge button, reactions, the manager's reach line |
| Shared card | `features/news/components/news-card.tsx` | Two optional marks, in the app only |
| Story contract | `AnnouncementResource` + `App\Support\Story` | New fields |
| Support-session block | `BlockImpersonatedActions::BLOCKED_ACTIONS` | The person's own actions |
| API-key limits | `App\Support\ApiKeyAbilities` | Refuses the person's own actions to every key |
| Audit | `AuditLog::record()` | Acknowledge and the edit lock |
| Closed lists | `api/app/Enums/` + `src/src/lib/options/` | `AnnouncementReaction` |
| Cross-tenant sweep | `tests/Support/ParameterizedFixtures.php` already has `announcement` | New routes covered with no new fixture |
| Tables | `simple-table.tsx` | The readers list |

There is no reads, reactions or comments table on `main` today.

**The parked audience work.** Team audiences and sub-departments sit uncommitted in worktree `.claude/worktrees/announcement-audience` (branch `feat/announcement-audience`, last touched 2026-11-24).
- This plan does not build there and does not depend on it.
- That branch already names its method `audienceOf()`. If it resumes, it rebases onto PR 1 and extends the same method.

## 3. Rules this must respect (ETHR tenant isolation and business logic)

### Tenant isolation

- **`announcement_reads` uses `BelongsToTenant`** (fail-closed scope) and states `tenant_id` with an FK.
  - Every request here has a resolved tenant, so **no `withoutGlobalScope` is added**.
  - `TenantIsolationTest` discovers the new model by itself.
- **`audienceOf()` runs under the tenant scope.** The job already calls `$currentTenant->set()` before it resolves the audience. Moving the query into the model therefore drops the job's second bypass (`User::withoutGlobalScopes()`):
  - The inventory goes down by one, from 206/80 to 205/80. Recount with the tokeniser, never by hand.
  - Update `tests/Feature/Security/tenant-scope-bypasses.php`, the count line in `CLAUDE.md` and `docs/CLAUDE.md`, and BASELINE §25.
  - The job's root lookup keeps its bypass and its stated `tenant_id`.
  - `audienceOf()` keeps today's filter: `status = active`. A removed user is set inactive and soft-deleted (`UserController::destroy`), so they leave the audience.
- **A notice the caller cannot read gets the same 404 body as `show()`**:
  - another organisation's notice;
  - a draft, scheduled, expired or out-of-audience notice;
  - throw `ModelNotFoundException` built the same way. A distinguishable answer would confirm a `public_id` across the line.
- **`CrossTenantRouteSweepTest`** must show 403 or 404 for every new route, called as organisation B's admin.
- **Erasure needs no change.** `OrganisationErasure` finds tables by their `tenant_id` column. Confirm with its existing test.

### Who may act

- **Only the person themself can read, acknowledge or react.**
  - **Support sessions:** add `read`, `acknowledge` and `react` to `BlockImpersonatedActions::BLOCKED_ACTIONS`, as #820 did for pay. An operator acknowledging as an employee would forge the record this feature exists to prove.
  - **API keys:** today a key with `write` could call these routes as its creator. Add `#^announcements/[^/]+/(read|acknowledge|reaction)$#` to a person-only list in `ApiKeyAbilities`, refused to every key.
- **Readers list and reach:** `Gate::authorize('announcement.manage')`, like `index(manage)`.
- **No Gate call on read, acknowledge and react.** They are allowed because the notice is readable by the caller, so pin each in `routes-without-authorization.php` with that reason. `ControllerAuthorizationInventoryTest` fails otherwise.
- **Who can acknowledge:**
  - A person with no employee record (an HR-only login) is in an "all" audience. They can acknowledge it.
  - They are never in a department or branch audience, because targeting joins through employees.
  - Keep that as it is.

### The evidence must survive

- **Edit lock (how "tied to the version" is met without a versions table).**
  - Once one acknowledgement exists, `update` refuses a change to the title or body with a 422: "People have acknowledged this text. Take it down and post a new one."
  - Other fields stay editable.
  - Write the refusal to `AuditLog`.
- **Delete lock (found in this check).**
  - `destroy()` hard-deletes the notice, and the FK cascade would silently erase every acknowledgement.
  - Once acknowledgements exist, `destroy()` returns 422 and says to archive instead (set expiry to now).
  - Notices with no acknowledgements delete as today.
- **Removed people:**
  - The reads row cascades only on a hard delete of the user, which happens only in erasure.
  - A soft-deleted or inactive user's acknowledgement stays and is still listed.
  - Reach counts only the current audience, so the read count never exceeds the audience count.
- **`acknowledged_at` is set once and never moves.** A second press answers 200 with the first time.
- **Timestamps:** stored in UTC and shown in EAT, in the person's calendar setting through the existing date formatter.
- **Wording:** an acknowledgement is never called a signature or a legally binding consent, in any language.

### House rules

- **API conventions:**
  - The readers list caps `per_page` at 100.
  - Errors are RFC-7807.
  - Never expose a numeric id.
- **Validation:** FormRequests only. The reaction is `Rule::enum(AnnouncementReaction::class)`, and the option list lives once in `src/src/lib/options/`.
- **Scramble:** never put a comment above a key in `AnnouncementResource` or above a `return`.
- **Strings:**
  - en, am and om keys under `announcements.*`.
  - Owner's copy style: no dashes, no emoji, no exclamation marks.
  - The owner reads the Amharic once per PR.
- **Optimistic UI:**
  - Yes for a reaction, which is like marking a notification read.
  - **No for acknowledge.** It is a record, so wait for the server.
- **Offline:**
  - The offline queue is attendance-only.
  - Acknowledge is disabled offline, with the reason given.
  - A read that fails to send is sent the next time the notice opens. No new queue.
- **Idempotency:** both write endpoints are idempotent by their unique key, so no `Idempotency-Key` header is needed (that rule covers attendance, payroll and field data).
- **Plan gating:** none. Announcements are not behind `FeatureGate` today.

## 4. One migration, shared by both PRs

The owner runs `migrate` once. Deploy and migrate are one step.

```
announcements.requires_acknowledgement  boolean  default false
announcements.allow_reactions           boolean  default true

announcement_reads
  id, tenant_id (FK cascade), announcement_id (FK cascade), user_id (FK cascade)
  read_at           timestamp
  acknowledged_at   timestamp null
  reaction          varchar(20) null     -- AnnouncementReaction enum
  timestamps
  unique (announcement_id, user_id)
  index  (tenant_id, announcement_id, acknowledged_at)
```

- **Before the PR:** run up, then down, then up, on scratch MariaDB.
- **Why one row, not three tables:**
  - Reading, acknowledging and reacting are facts about the same person and the same notice.
  - One unique key makes every write idempotent.
  - One join builds the readers list.

## 5. PR 1: accountability (`feat/announcements-acknowledgement`)

**Status, 2026-12-04: built** on `feat/announcements-acknowledgement`, not yet merged. Written down against the plan: "pending" means not acknowledged for a notice that asks for it and not opened for any other; the Acknowledged tab appears only for a notice that asks; reach and the readers list count the current audience only, so someone who has left keeps their stored record but is not listed; the Scramble-safe `reach` object is on the single read only. PR 2 (reactions) is not started.

### Backend

- **Model**
  - `AnnouncementRead` model.
  - `Announcement::audienceOf()`, taken from the job; the job calls it.
  - `Announcement::reads()`.
- **Read:** `POST /announcements/{a}/read` uses `firstOrCreate` and answers the caller's state.
- **Acknowledge:** `POST /announcements/{a}/acknowledge`
  - 422 unless `requires_acknowledgement`.
  - Sets `acknowledged_at` once.
  - Writes `announcement.acknowledged` to `AuditLog`.
- **Readers:** `GET /announcements/{a}/readers?state=pending|read|acknowledged`
  - Managers only, paged up to 100.
  - Built as `audienceOf()` left-joined to reads.
  - Each row has the name, department, read time and acknowledged time.
- **`AnnouncementResource`** gains:
  - `requires_acknowledgement`;
  - `my_read_at` and `my_acknowledged_at`, from one `addSelect` subquery on the list (no query per row);
  - for managers only, `reach: {audience, read, acknowledged}`.
- **Store and update requests** accept `requires_acknowledgement`.
- **Edit lock and delete lock**, as in section 3.
- **`AnnouncementNotification`:** says "Needs your acknowledgement" when the notice requires it. No new notification type.
- **Regenerate the contract:** `npm run generate:api`.

### Screen

- **Reading pane, for every reader:**
  - Calls `/read` once when it opens.
  - Shows "I have read and understood this" when the notice needs it.
  - Once pressed, shows "You acknowledged this on [date, time]".
- **Card:** optional `unread` and `needsAcknowledgement` marks on `NewsCard`, used by the list and the dashboard widget, never by public news.
- **Editor:** an "Ask people to acknowledge" switch.
- **Reading pane, managers only:**
  - The line "Read by X of Y · Acknowledged Z".
  - A readers list with Pending, Read and Acknowledged tabs, on `simple-table`.

### Tests

- **Pest:**
  - read is idempotent;
  - acknowledge returns 422 when the notice does not require it;
  - a second acknowledge keeps the first time;
  - 404 for another organisation, a draft, an expired notice and someone outside the audience;
  - support session refused;
  - API key with `write` refused;
  - edit lock;
  - delete lock;
  - reach after a reader leaves the audience;
  - readers list is manager-only;
  - query budget on the list and on the readers list;
  - the bypass inventory at its new count.
- **Vitest:** the pane's button states, the marks and the manager's line, including an Amharic string.
- **Playwright:** one journey asserted on the API read-back: open, acknowledge, then "Read by 1 of N".

## 6. PR 2: reactions (`feat/announcements-reactions`), cut after PR 1 merges

**Status, 2026-12-04: built** on `feat/announcements-reactions`, cut from the PR 1 branch (not yet merged). As planned, with one addition: the counts are also returned by the `PUT` itself, and a notice's own `my_reaction` comes from the row `loadMyReads()` already reads. BASELINE 25db.

- **`AnnouncementReaction` enum** with three values: `thanks`, `helpful`, `congratulations`.
  - Nothing that duplicates acknowledgement, so no "seen" or "noted".
  - In the UI each is an icon plus the translated word, never an emoji glyph.
- **`PUT /announcements/{a}/reaction {reaction: value|null}`**
  - Writes the same row: one reaction per person, which they can change or clear.
  - 422 when `allow_reactions` is off.
  - Not DELETE, which support sessions are refused wholesale and which needs no special case.
- **Counts** sit in the reading pane only, never on cards: no feed feel and no query per row.
  - Managers see the counts, not the names.
  - The public news page shows nothing, because its readers are anonymous.
- **Editor:** an "Allow reactions" switch, on by default. HR turns it off for a condolence or a disciplinary notice.
- **Tests:**
  - one per person;
  - change and clear;
  - 422 when off;
  - 404 and refusal on PR 1's rules;
  - the enum's labels in en, am and om (`option-lists.test.ts`).

## 7. Delivery

| | PR 1 | PR 2 |
|---|---|---|
| Size | about one day with review | about half a day |
| Migration | yes (the shared one) | none |
| Queue drain | not needed: the job's constructor does not change | not needed |

- **Order:** PR 1 merges and is released before PR 2 is cut, because stacked PRs conflict after a squash merge.
- **Model rule (owner, 2026-11-12):**
  - Opus wrote this plan.
  - Sonnet implements.
  - Opus reviews the diff (`/code-review` high or an Opus agent).
  - Sonnet fixes the verified findings.
  - E2E runs, then merge and release with `migrate`.
- **Gates:** `./scripts/gates.sh` with the collection count checked, then `gates.sh mysql` in CI.
- **Docs in the same PR:**
  - `docs/operations/ORGANISATION-NEWS.md`;
  - the Amharic admin guide;
  - QA cases ANN-010 onwards;
  - BASELINE §25;
  - this file marked built.
- **Measure after release:** "Read by X of Y" on a real QA Audit notice. If it stays near zero, build reminders next.
