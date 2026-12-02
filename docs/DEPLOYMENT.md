# Deployment

**ETHR deploys to Ethio Telecom Plesk shared hosting.** The route is
[`deployment/PLESK-GO-LIVE.md`](deployment/PLESK-GO-LIVE.md): GitHub `main` → the *Plesk
release* workflow → the `production` branch → Plesk Git → the Laravel Toolkit. What the
deployment may and may not depend on is [`deployment/SHARED-HOSTING-CONTRACT.md`](deployment/SHARED-HOSTING-CONTRACT.md),
and whether it can go live today is [`deployment/CUTOVER-CHECKLIST.md`](deployment/CUTOVER-CHECKLIST.md).

The guide that used to live at this path described the VPS stack (`docker-compose.prod.yml`,
nginx, Redis, MinIO, a worker and a Reverb daemon). Those assets were removed on 2026-09-26
([`deployment/VPS-DECOMMISSION.md`](deployment/VPS-DECOMMISSION.md)) and the Docker
development stack on 2026-09-30. The guide is kept as a record at
[`archive/vps/DEPLOYMENT.md`](archive/vps/DEPLOYMENT.md); nothing in it is a procedure any more.

## Releases that carry a migration

A release that adds a column the code reads is **Deploy plus migrate, one step**: code that reads a column its migration has not created returns 500 ([`audit/BASELINE.md`](audit/BASELINE.md) §25f). The Plesk Git page deploys the code and does not migrate; the migration runs through the token-guarded maintenance route ([`deployment/PLESK-GO-LIVE.md`](deployment/PLESK-GO-LIVE.md)), and `scripts/release-status.sh https://<site>` says right before Deploy whether the release carries one.

- **2026-12-02, the seniority reading per leave type** ([`audit/BASELINE.md`](audit/BASELINE.md) §25cp). Two migrations: `2026_12_02_000001` adds `leave_types.seniority_first_step_after_years` (default 0) and `seniority_first_step_changes_from_year`, and `2026_12_02_000002` raises current-year rows of annual-accrual types once, never lowering one, and writes one log line per organisation (`leave.seniority.mid_year_step_raise`) with the rows it left for HR. Between Deploy and migrate nothing that reads fails (the missing column reads as null, then 0), but every leave type insert does: creating a leave type, and provisioning a new organisation (the sign-up wizard, which creates the annual type), return 500 until `migrate` has run. Deploy and migrate are one step. No queued job's constructor changed, so no queue drain is needed.
- **2026-12-03, a month of sick pay and sick leave in probation** ([`audit/BASELINE.md`](audit/BASELINE.md) §25ct). One migration, `2026_12_03_000001`: the table `sick_leave_periods`, the column `leave_requests.statutory_tag`, and two dated platform rows `leave.sick.month_rule` (`payroll_days` to 2026-12-31, `weekly_days` from 2027-01-01). Between Deploy and migrate these return 500: filing a leave request (the insert names `statutory_tag`), approving one (the update does), **every payroll run that is processed** (processing writes the month of each person's sick periods, so it reads the new table for every person, with sick leave or without), preview and approval of a run for a person who has sick leave, the Sick card on the leave balance (even for a person with no sick days), the kiosk and the dashboard cards, and the request check for a sick type. Every other screen, and the preview and approval of a run for people with no sick leave, are unaffected. Deploy and migrate are one step. No queued job's constructor changed, so no queue drain is needed. Approved payslips do not change; a period that began before 2027-01-01 keeps 22 days; from 2027-01-01 pay changes only where a month is not 22 (more than five scheduled days a week, or a type counted in calendar days). The setting `sick_leave_probation_unpaid` is off. Both rulings are ruled by the owner through the development session on 2026-12-01; no counsel or accountant has signed.
