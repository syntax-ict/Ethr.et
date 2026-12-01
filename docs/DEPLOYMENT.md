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

- **2026-12-02, the seniority reading per leave type** ([`audit/BASELINE.md`](audit/BASELINE.md) §25cm). Two migrations: `2026_12_02_000001` adds `leave_types.seniority_first_step_after_years` (default 0) and `seniority_first_step_changes_from_year`, and `2026_12_02_000002` raises current-year rows of annual-accrual types once, never lowering one, and writes one log line per organisation (`leave.seniority.mid_year_step_raise`) with the rows it left for HR. The leave type resource and the leave type form read the new column, so migrate in the same step as Deploy. No queued job's constructor changed, so no queue drain is needed.
