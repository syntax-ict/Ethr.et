# ETHR — go live through Plesk Git and the Laravel Toolkit

**The route:** local → GitHub `main` → the *Plesk release* workflow → the `production`
branch → Plesk Git deploys it into `<APP_ROOT>` (`~/ethr/`), whose **`api/public` is the
document root**. Artisan runs from Plesk's **Laravel Toolkit**.

> **Placeholders — HARD RULE 2**, [`SHARED-HOSTING-CONTRACT.md`](SHARED-HOSTING-CONTRACT.md):
> `<APP_DOMAIN>`, `<PANEL_URL>`, `<DB_HOST>`, `<DB_NAME>`, `<DB_USER>`. Fill them from the
> panel. *Written 2026-10-04, re-routed 2026-10-06* by
> [`OWNER-DECISION-LARAVEL-TOOLKIT.md`](../decisions/OWNER-DECISION-LARAVEL-TOOLKIT.md).
> The first host deploy showed that Plesk Git's deployment action runs in a chrooted
> shell with **no PHP**, so artisan cannot run there. On 2026-10-09 the Laravel Toolkit
> attached no application either, so the release steps run through a token-guarded
> endpoint — [`OWNER-DECISION-MAINTENANCE-ENDPOINT.md`](../decisions/OWNER-DECISION-MAINTENANCE-ENDPOINT.md).
> **Steps not marked as measured are procedure, not record.**

This supersedes the "installation has no route" banner in
[`PLESK-HOSTING-GUIDE.md`](PLESK-HOSTING-GUIDE.md) Part C,
[`shared-hosting/DEPLOYMENT.md`](shared-hosting/DEPLOYMENT.md) §3–4, and that guide's A4
("do not change the document root"). **This route changes it on purpose, to one exact
value.**

---

## What GitHub already provides

| Piece | Where | What it does |
|---|---|---|
| `production` branch | published by [`release.yml`](../../.github/workflows/release.yml) | The finished release: `api/` with `vendor/` (no dev packages, no tests, **no `.env`**). `api/public/` holds Laravel's own `index.php`, the static export, the rendered `.htaccess` and `.user.ini` |
| Build | [`scripts/shared-hosting/build-release.sh`](../../scripts/shared-hosting/build-release.sh) | Builds from **committed** files only, then refuses a tree holding an `.env`, a config cache, dev packages or a modified `index.php` |
| Rehearsal | [`scripts/shared-hosting/rehearse-release.sh`](../../scripts/shared-hosting/rehearse-release.sh) | Runs the Toolkit sequence on a throwaway copy, serves `api/public` and calls `/api/v1/ping`, checks `release.json` names the release, then redeploys and checks `.env` and `APP_KEY` survive |
| Release tags | `release.yml` | Every published release commit is tagged `vYYYY.MM.DD.N`; the `release-tags` ruleset keeps tags from moving |
| Status | [`scripts/release-status.sh`](../../scripts/release-status.sh) | Local vs GitHub `main` vs `production` vs the live site's `/release.json`, with the next action for anything out of step |
| PHP limits | [`scripts/shared-hosting/user.ini`](../../scripts/shared-hosting/user.ini) → `api/public/.user.ini` | 256M / 120 / 10M / 12M. The panel shows these read-only on this account; `.htaccess` refuses to serve the file |
| Scheduler | [`cron.yml`](../../.github/workflows/cron.yml) | Drives `/cron/schedule` and `/cron/queue` every 5 minutes once its two secrets exist; dormant until then |

`production` moves only after **Quality gates** pass on `main` (or on a manual run of the
workflow). It never deploys by itself — pressing **Deploy** in Plesk does.

---

## Part 1 — GitHub settings (once)

1. **Repository variable** `ETHR_ADMIN_HOST` = `admin.<APP_DOMAIN>`. *(Set 2026-10-04.)*
2. **Scheduler environment** — *Settings → Environments → New environment* `production`, with
   two secrets ([`shared-hosting/cron-caller.md`](shared-hosting/cron-caller.md)):
   `ETHR_CRON_BASE_URL` = `https://<APP_DOMAIN>` (no trailing slash) and `ETHR_CRON_TOKEN` =
   the same value as `CRON_TOKEN` in `.env` (32+ random characters). **Do this after Part 5.**

## Part 2 — Panel prerequisites

1. **Files → `httpdocs`** — the old probe `p-*.php` is gone *(owner, 2026-10-06)*.
2. **PHP Settings** — PHP **8.3** and the extensions in
   [`PLESK-HOSTING-GUIDE.md`](PLESK-HOSTING-GUIDE.md) A1 (`gd` above all). The four limits are
   read-only here and come from the shipped `.user.ini` instead.
3. **Databases → User Management → `<DB_USER>`** — a **new password**, and Access control →
   **Allow remote connections from** the web server's address only. **Not** *local
   connections only*: the database is on its own server (`<DB_HOST>`), and "local" refuses
   the web server. The refusal names the address:
   `Access denied for user '<DB_USER>'@'<web server address>'`. *(Measured 2026-10-06: set,
   and **Trigger** is among the user's privileges.)*

## Part 3 — Plesk Git

**Websites & Domains → `<APP_DOMAIN>` → Git**. Measured 2026-10-06 as already set:

| Field | Value |
|---|---|
| Repository | `https://github.com/syntax-ict/Ethr.et.git` (public — no key) |
| Branch | **`production`** — never `main`, which has no `vendor/` and no build |
| Deployment mode | **Manual** |
| Deployment path | **`/ethr`** — *found set to `/ethr/api/public` on 2026-10-09, which deployed a whole copy of the release inside the public directory; corrected, and the copy moved to the Recycle Bin. Check it before every first deploy* |
| Post deployment actions | **Untick "Enable post deployment actions".** The shell they run in has no PHP |

Then **Pull now → Deploy now**. That writes the release into `~/ethr/`, which nothing serves
yet.

## Part 4 — Document root

**Websites & Domains → `<APP_DOMAIN>` → Hosting & DNS → Hosting** → *Document root*:

```
ethr/api/public
```

**Read it back character by character before saving.** `ethr` or `ethr/api` would serve
`.env` with the database password and `APP_KEY`. `ethr/api/public` holds only the front
controller and the static site. Plesk keeps `.well-known/` working for certificate renewal
in whichever directory is the document root.

The site switches over the moment you save. It will show errors until Part 5 is done.

## Part 5 — `.env`, then the release steps

1. **Files → `ethr/api/`** — copy `.env.shared-hosting.example` to **`.env`** and edit it
   (**Edit in Text Editor**):

   | Key | Value |
   |---|---|
   | `APP_KEY` | leave **empty** — step 3 generates it |
   | `APP_URL` / `APP_DOMAIN` | as the template says, for `<APP_DOMAIN>` |
   | `DB_CONNECTION` | `mysql` (the panel reports MySQL 8.0.32) |
   | `DB_HOST` | `<DB_HOST>` from *Databases* — **not** `localhost`; the database is on its own server |
   | `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | `<DB_NAME>` / `<DB_USER>` / the user's password, **in double quotes** — in `.env` a `#` starts a comment and a space ends the value |
   | `MAIL_*` | the mailbox ETHR sends from. `MAIL_HOST` must be a name **on the SMTP server's certificate**, not merely one that resolves to it; and if the provider omits its intermediate certificate, set `MAIL_CA_FILE` (below) |
   | `CRON_TOKEN` | 32+ random characters |
   | `MAINTENANCE_TOKEN` | 32+ random characters — **only while running step 3**, see below |

   *(Measured 2026-10-09: the 2026-10-06 `.env` had `DB_HOST=localhost`, the template's old
   value, and the log said `Access denied for user '<DB_USER>'@'localhost'`. After the host
   was fixed the same error named the web server's address, `'<DB_USER>'@'<web server
   address>'`, which meant a password that did not match — not access control.)*

2. **Laravel (sidebar) → Scan.** If it attaches the application at `ethr/api`, use its
   **Artisan** tab for step 3, with the commands in the right-hand column below. On this
   account it does not: *"Attached 0 application(s)"*, measured 2026-10-09. Then use the
   maintenance endpoint, the left-hand column
   ([`OWNER-DECISION-MAINTENANCE-ENDPOINT.md`](../decisions/OWNER-DECISION-MAINTENANCE-ENDPOINT.md)).

3. **The release steps, in this order.** Each endpoint call is a `POST` to
   `https://<HOST>/api/v1/maintenance/<task>` with the header `X-Maintenance-Token`, where
   `<HOST>` is the address the site answers on **without a redirect**. If *Hosting Settings →
   Preferred domain* is `www.<APP_DOMAIN>`, use that: a 301 turns a `POST` into a `GET`.

   | Endpoint task | Toolkit Artisan | What it does |
   |---|---|---|
   | `key` | `key:generate --force` | **Once, on the first deploy only.** The endpoint refuses (409) once a key is set; the Toolkit does not, and a second key makes every encrypted column unreadable |
   | `migrate` | `migrate --force` | Stops by design if the database user lacks `TRIGGER` (G0-F) |
   | `seed` | `db:seed --class=ProductionSeeder --force` | Permissions, plans, Ethiopian tax brackets and organisation templates. **Without it every role gets 403.** Idempotent; creates no accounts |
   | `create-admin` | `ethr:create-admin --email=… --password=… --force` | The platform super admin. Body `{"email": "…", "password": "…"}`, 12+ characters. Then sign in and change the password on the Security page |
   | `optimize` | `config:cache`, `route:cache`, `view:cache` | Run last on the first install, and after a `clear`. A later release no longer needs it: see *Every release after this* |
   | `backups` | — | Lists the backups on the host, newest first. Read-only |
   | `backup` | `ethr:backup --label=manual` | A backup now. Take one before a release that migrates |
   | `restore` | `ethr:restore <name> --force` | Body `{"name": "…", "confirm": "…"}`, the same backup name twice. Takes a `pre-restore` backup first, then checks `audit_log` is still append-only. See [`BACKUP-RESTORE.md`](BACKUP-RESTORE.md) |

   From a terminal on your own machine, with the token typed into a variable rather than
   into the command:

   ```bash
   read -rs TOKEN   # paste MAINTENANCE_TOKEN, then Enter
   for task in key migrate seed; do
     curl -sS -X POST "https://<HOST>/api/v1/maintenance/$task" --data '' \
       -H "X-Maintenance-Token: $TOKEN" -H "Accept: application/json"; echo
   done
   ```

   Each answer is JSON with `"status": "ok"` and the command's output. Stop at the first
   that is not `ok` and read its `output`. Then `create-admin` (with a JSON body and
   `-H "Content-Type: application/json"`) and `optimize` the same way.

   **Keep `--data ''`.** The host's web firewall refuses a `POST` that has no
   `Content-Length` with its own static 403 page (`Server: nginx`, an HTML body), and the
   application never sees it. Measured 2026-10-09: no body gives 403 from the server;
   `--data ''` gives the application's JSON answer. A burst of those 403s then got the
   caller's address banned from ports 80 and 443 for about ten minutes, while the panel on
   8443 still answered. So an HTML 403 here means *the request never arrived*, not *wrong
   token*: a wrong or missing token is a JSON 404.

   **From Windows PowerShell, send `--data '{}'` with `-H 'Content-Type: application/json'`
   instead.** Windows PowerShell 5.1 drops an empty argument to a native program, so
   `curl.exe ... --data '' -H "X-Maintenance-Token: ..."` leaves `--data` to swallow the
   `-H` that follows: the token header is never sent, and the answer is the JSON 404 of a
   wrong token with `curl: (3) URL rejected` printed beside it. Nothing ran. Measured
   2026-11-28 against a local echo server: with `''` the body arrived as `-H` and no token
   header; with `'{}'` both arrived. `backups`, `migrate` and `seed` answered 200 on the host
   that day with `{}` as the body.

   **If the site says a reset email was sent but none arrives, the send failed.** Password
   reset, MFA reset and account activation still answer success, log the failure at `error`
   level (*"Sign-in email failed; retrying from the queue"* in `storage/logs`), and — since
   2026-10-14 — queue an encrypted retry over the next few hours instead of dropping the email.
   `/health` → `mail_detail` shows when mail last left, when it last failed, and whether the
   connection was `verified` or `pinned`. Measured 2026-10-10:
   `certificate verify failed` on port 465. The provider's certificate did not list the
   `smtp.` host name that resolved to it, and the server did not send its intermediate
   certificate. The fix that keeps the server verified is to set `MAIL_HOST` to a name the
   certificate lists, and `MAIL_CA_FILE=resources/certs/globalsign-gcc-r3-ev-tls-ca-2025.pem`.
   Then run `clear` and `optimize`. Do not set `verify_peer=0` in `MAIL_URL`: mail would still
   be encrypted, but to a server nobody checked, with the mailbox password in it.

   **To see what the SMTP port actually presents, run the `mail-probe` task.** It connects as
   the mailer does, sends nothing, and prints the chain and whether it verifies. The port may
   answer only inside the provider's network, so nothing outside can see it. Measured
   2026-10-10: the SMTP port served a certificate that **expired on 2026-02-11**, from an older
   intermediate than the renewed one on the webmail port. No CA file can make an expired
   certificate verify. The stopgap is `MAIL_PEER_FINGERPRINT=<the SHA-256 the probe prints>`,
   which accepts that one certificate and refuses every other. Report the expiry to the
   provider. **Since 2026-10-14 a renewal no longer breaks mail:** the mailer tries a verified
   connection first and uses the pin only when that fails, so once the provider renews, mail
   simply starts verifying, `mail_detail.tls` reads `verified`, and the log says
   *"MAIL_PEER_FINGERPRINT can be removed"*. Remove it then, at leisure.

   **If `migrate` fails on a first install, empty the database before running it again.**
   MySQL cannot roll back `CREATE TABLE`, so the tables a failed migration made before its
   error stay behind, unrecorded, and the next run stops on *"table already exists"*. On a
   first install nothing is in them: drop every table in *Databases → phpMyAdmin* (select
   all, **Drop**), then run `migrate` again. *(Measured 2026-10-10: the first `migrate`
   failed with `1067 Invalid default value for 'expires_at'` inside the very first
   migration and left nine empty tables. The cause: this server runs
   `explicit_defaults_for_timestamp` OFF and the `mysql` connection is strict, so a
   `NOT NULL` timestamp needs a stated default. `MigrationTimestampDefaultsTest` now
   requires one. A failing step now reports the exception in its JSON `output`.)*

4. **Empty `MAINTENANCE_TOKEN` in `.env` and save.** The routes answer 404 again at once,
   cached configuration or not: with a cached config the token is read from the file on
   each request. A token left set is a standing credential that can migrate the database
   and create a platform administrator.
5. **Download `ethr/api/.env` and keep it offline.** It holds `APP_KEY`.

**After any later edit to `.env`**, run `clear` and then `optimize`: a cached configuration
ignores the file until it is rebuilt. Set `MAINTENANCE_TOKEN` for that, and empty it after.

## Part 6 — Verify

```bash
curl -s https://<APP_DOMAIN>/api/v1/ping
curl -s https://<APP_DOMAIN>/api/v1/health
scripts/release-status.sh https://<APP_DOMAIN>    # from a local checkout
```

The last command reads `https://<APP_DOMAIN>/release.json`, which every release
carries, and compares it with the `production` branch and its `vYYYY.MM.DD.N` tag. It
ends *"…in step"* when the site runs the latest release. If it reports an older one
instead, Plesk Git did not deploy the newest `production` commit. Press **Deploy**
again.

It also reads `schema_detail.pending_migrations` from `/api/v1/health` and is not in
step while that is above zero: the code is live and its `migrate` has not run. Run the
release steps (Part 5). A release from before the check reports nothing there, which
the script shows as unknown. *(On 2026-11-04 a release went live at 05:33Z without its
steps; `release.json` alone read in step for five hours while the schema was behind.)*

CI never drives the static export Apache serves, so the offline shell is checked here,
against the live site, with the network cut by the browser (about three minutes, signed
out, read-only):

```bash
cd src && npm run test:e2e:production:offline
```

Then open `https://<APP_DOMAIN>/login`, sign in, and run
[`shared-hosting/deploy-checklist.md`](shared-hosting/deploy-checklist.md). Now do Part 1
step 2 so the scheduler starts.

## Part 7 — Subdomains (M3)

Set the document root of `admin.<APP_DOMAIN>`, and of a wildcard `*.<APP_DOMAIN>` subdomain,
to the same **`ethr/api/public`**, and serve the `*.<APP_DOMAIN>` certificate on both. Until
then, tenant hosts land on the Plesk login. The apex (`/login`, *Find your organisation*)
works without it.

**Done 2026-10-11, in this order, each measured:** `admin.<APP_DOMAIN>`'s document root set to
`ethr/api/public` (it then answered the console: `/` → 302 `/admin/`, `/release.json` 200, and
`www.<APP_DOMAIN>/admin` still 403). Then *Add Subdomain* with the name `*` and the same
document root. Plesk's certificate tool refuses to run on the wildcard site itself ("Domain
\*.ethr.et is a wildcard. SslIt extension is not available."); the route is the **main domain's**
certificate page → *Reissue Certificate* → *Install a free basic certificate provided by Let's
Encrypt* → tick *Secure the wildcard domain* (validated through Plesk's own DNS, which is
authoritative for the zone). Then the wildcard site's Hosting Settings → *Certificate* → *Lets
Encrypt <APP_DOMAIN> (\*.<APP_DOMAIN>)*. The web server picked it up about a minute after the save:
`{slug}.<APP_DOMAIN>` then presented `CN=<APP_DOMAIN>` with `*.<APP_DOMAIN>` in its names and
served the release, and `/api/v1/auth/tenant-context` resolved each organisation from the
hostname (an unknown slug: *Tenant Not Found*).

**Then, and only then, turn subdomains on in both places at once:** `TENANCY_SUBDOMAINS=true`
in `.env` (then `clear` and `optimize`), and `NEXT_PUBLIC_ROOT_DOMAIN=<APP_DOMAIN>` in the
frontend build (`src/.env.production`, so a release). The flag says only what the host serves:
each organisation chooses its own address in **Settings → Address** — the shared
`ethr.et/{slug}`, its subdomain, or its own verified domain — and a chosen subdomain takes
effect on its own once the flag is true. Nothing per organisation needs touching. *(Both
switched on 2026-10-11, the frontend first as a release, then the host's `.env`. One thing the
frontend had to learn first: with a root domain set it used to send every apex sign-in to
`{slug}.<APP_DOMAIN>` and stop sending `X-Tenant` on the apex, which would have signed an
organisation on the shared address into empty pages; it now leaves the hand-off to the
server's 409 and sends the header wherever the hostname names no organisation.)*

## Phone notifications (web push), optional

Without these keys web push is off: nothing is sent and nothing fails, and
the in-app reminders still work while ETHR is open. With them, every in-app
notification and the punch reminders also reach phones where ETHR is closed.

1. In the **Laravel Toolkit**, run `ethr:webpush-keys`. It prints two lines
   and changes nothing.
2. Add both lines to `/ethr/api/.env` (`WEBPUSH_PUBLIC_KEY=...`,
   `WEBPUSH_PRIVATE_KEY=...`), then run `optimize`.
3. Check `GET /api/v1/push/config` signed in: `"enabled": true`.

Never rotate the pair casually: every phone subscribed with the old public
key stops receiving notifications until its owner turns them on again. The
private key is a secret like `APP_KEY`; keep it out of chats and tickets.

## Every release after this

0. Refresh the three build-time snapshots from production and commit whichever changed, before
   merging to `main`:

   ```bash
   node scripts/fetch-marketing-snapshot.mjs --api https://www.ethr.et
   node scripts/fetch-plans-snapshot.mjs --api https://www.ethr.et
   node scripts/fetch-site-content-snapshot.mjs --api https://www.ethr.et
   ```

   The frontend is a static export: each page's HTML is built once from these files, so a
   crawler and a first visitor see whatever they held at build time until the live API answers
   in the browser. Once the landing page, the plan catalog, or the site content (metrics, hero
   badge, testimonial, contact details) is edited in the console, the next release must carry it (`docs/operations/MARKETING-SITE.md`).

   **A plan edited in the console also needs `PlanSeeder` changed to match**, in the same PR.
   `PricingSnapshotFreshnessTest` requires the plans snapshot to describe exactly what
   `PlanSeeder` writes, so a refreshed snapshot carrying a console price fails every backend
   job until the seeder says the same. Changing the seeder does not touch production: it uses
   `firstOrCreate`, so `seed` never overwrites a plan that exists. *(Measured 2026-10-27:
   Enterprise had been raised to 8,999 ETB in the console while the seeder said 2,999, and the
   refreshed snapshot failed four backend checks on PR #444.)*
1. Run the end-to-end suite before merging, and say what it answered — step 5 of the model
   hard rule ([`../MODEL-ROUTING.md`](../MODEL-ROUTING.md) → *Owner decision*):

   ```bash
   ./scripts/gates.sh e2e-attendance
   ```

   It needs a running stack and `php artisan queue:work` against the same database. A release
   that could not run it is recorded as **not run**, never as passing; CI's own sweep does not
   include it.
2. Merge to `main`, and wait for **Plesk release** to go green.
3. Plesk Git → **Pull now**, then reload the page so the commit card is current. **Before
   pressing Deploy**, run `scripts/release-status.sh https://<APP_DOMAIN>` from a local
   checkout: it lists the commits Deploy would add and says whether the release adds a
   migration. If it does, set `MAINTENANCE_TOKEN` first (step 4), so `migrate` can run the
   moment the deploy lands. Then **Deploy now**. *(On 2026-11-23 and 2026-11-24 a release
   went live with its migration unrun. Both had been checked when they were built, and the
   `production` branch had moved on to a release with a migration by the time Deploy was
   pressed. Run the script at the button, not earlier.)*
4. Set `MAINTENANCE_TOKEN` in `.env`, then run `migrate`, `seed` (it picks up permissions a
   release adds), as in Part 5 step 3 — or the Toolkit's Artisan, if it ever
   attaches the application. `optimize` is not needed: the first request after the deploy drops a
   config or route cache older than `public/release.json`'s `built_at`, and the next scheduler tick
   (every 5 minutes) rebuilds both. Run `optimize` only right after a `clear`, or to rebuild at once.
   Empty the token again afterwards. **Never generate the key again** (the endpoint refuses; the
   Toolkit would not).

Rolling back is a revert on `main`, which produces a new release. A deploy does not undo
migrations. See [`shared-hosting/rollback.md`](shared-hosting/rollback.md).

## Still open after go-live

M1 (whether the host honours `[F,L]`), M2 (the probe with database credentials, which
also proves `.user.ini` took), M6 (a restore rehearsal on the host) and the Amharic review
stay as [`CUTOVER-CHECKLIST.md`](CUTOVER-CHECKLIST.md) records them. The Toolkit's Artisan
does not work on this account (2026-10-09: Scan attaches no application); the maintenance
endpoint runs the release steps instead.
