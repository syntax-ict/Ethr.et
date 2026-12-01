-- Leave requests a holiday recount (LVR-DAYS-10, Reading B, item 23) would lower if requests
-- already on file were included. Run on production BEFORE the recount is deployed.
--
-- READ ONLY: one SELECT, no temporary table, nothing written. MariaDB 10.2 or newer, or
-- MySQL 8 (common table expressions). The sample keeps the first 10 with SUBSTRING_INDEX,
-- because GROUP_CONCAT ... LIMIT exists only from MariaDB 10.3.3 and not in MySQL.
--
-- A request is counted when it is pending or approved, not deleted, of a type not counted in
-- calendar days, and an ACTIVE holiday (organisation-wide or on the person's branch) whose row
-- was created after the request lies on a day of its span that is in the organisation's working
-- week, with no active holiday created on or before the request on that same date. The days
-- given back are those dates, each counted once (duplicate holiday rows exist: there is no unique
-- index on tenant, date, branch), never more than the request's stored days.
--
-- Limits.
-- (a) An upper bound measured on the organisation's week (tenants.settings.working_days,
--     Monday to Friday when absent). The product counts the person's own shift or rotation
--     (LeaveDayCalculator, since 2026-11-04): a late holiday on a rest day gives back nothing there.
-- (b) The branch is the person's branch today, not when they filed.
-- (c) Holiday rows record nothing about who made them. hand_added_only counts requests whose late
--     dates all come from rows with recurring = 0, which neither the monthly run nor auto-detect
--     ever writes: those are HR's own single holidays, which LVR-DAYS-06 says change no stored
--     count. A row with recurring = 1 may be either.
-- (d) A holiday edited in place (date moved) or deactivated and reactivated keeps its old
--     created_at and is not seen as late.
-- (e) "Today" is Addis Ababa time (UTC+3) for every organisation. Suspended or closed
--     organisations are not left out.
-- (f) Unverified when written: the JSON shape of tenants.settings.working_days (integer or string
--     members are both accepted below), and the payroll_entries and payroll_runs columns used.

WITH
d AS (
    SELECT DATE(UTC_TIMESTAMP() + INTERVAL 3 HOUR) AS today
),
r AS (
    SELECT
        lr.id, lr.public_id, lr.tenant_id, lr.employee_id, lr.status,
        lr.start_date, lr.end_date, lr.days, lr.created_at,
        e.branch_id, COALESCE(e.employee_code, '?') AS employee_code,
        lt.code AS leave_type, lt.is_paid, lt.follows_art85,
        COALESCE(JSON_EXTRACT(t.settings, '$.working_days'), '[1,2,3,4,5]') AS working_days
    FROM leave_requests lr
    JOIN leave_types lt ON lt.id = lr.leave_type_id AND lt.tenant_id = lr.tenant_id
    JOIN employees e ON e.id = lr.employee_id AND e.tenant_id = lr.tenant_id
    JOIN tenants t ON t.id = lr.tenant_id
    WHERE lr.deleted_at IS NULL
      AND lr.status IN ('pending', 'approved')
      AND lt.counts_calendar_days = 0
),
late AS (
    SELECT
        r.id AS request_id,
        h.date AS holiday_date,
        MAX(h.recurring) AS any_recurring,
        GROUP_CONCAT(DISTINCT h.name ORDER BY h.name SEPARATOR ' + ') AS holiday_names
    FROM r
    JOIN holidays h
      ON h.tenant_id = r.tenant_id
     AND h.is_active = 1
     AND (h.branch_id IS NULL OR h.branch_id = r.branch_id)
     AND h.date BETWEEN r.start_date AND r.end_date
     AND h.created_at > r.created_at
    WHERE (JSON_CONTAINS(r.working_days, CAST(WEEKDAY(h.date) + 1 AS CHAR))
           OR JSON_CONTAINS(r.working_days, CONCAT('"', WEEKDAY(h.date) + 1, '"')))
      AND NOT EXISTS (
          SELECT 1
          FROM holidays h0
          WHERE h0.tenant_id = r.tenant_id
            AND h0.is_active = 1
            AND (h0.branch_id IS NULL OR h0.branch_id = r.branch_id)
            AND h0.date = h.date
            AND h0.created_at <= r.created_at)
    GROUP BY r.id, h.date
),
late_per AS (
    SELECT
        request_id,
        COUNT(*) AS late_dates,
        MAX(any_recurring) AS any_recurring,
        GROUP_CONCAT(CONCAT(holiday_date, ' ', COALESCE(holiday_names, '')) ORDER BY holiday_date SEPARATOR ', ') AS late_holidays
    FROM late
    GROUP BY request_id
),
p AS (
    SELECT
        r.*,
        LEAST(r.days, lp.late_dates) AS give_back,
        lp.any_recurring,
        lp.late_holidays,
        CASE WHEN r.start_date > dd.today THEN 1 ELSE 0 END AS future,
        CASE WHEN EXISTS (
            SELECT 1
            FROM payroll_entries pe
            JOIN payroll_runs pr ON pr.id = pe.payroll_run_id AND pr.tenant_id = pe.tenant_id
            WHERE pe.tenant_id = r.tenant_id
              AND pe.employee_id = r.employee_id
              AND pr.status IN ('approved', 'paid')
              AND pr.period_start <= r.end_date
              AND pr.period_end >= r.start_date) THEN 1 ELSE 0 END AS in_released_run,
        CASE WHEN EXISTS (
            SELECT 1
            FROM payroll_entries pe
            JOIN payroll_runs pr ON pr.id = pe.payroll_run_id AND pr.tenant_id = pe.tenant_id
            WHERE pe.tenant_id = r.tenant_id
              AND pe.employee_id = r.employee_id
              AND pr.status IN ('processing', 'completed')
              AND pr.period_start <= r.end_date
              AND pr.period_end >= r.start_date) THEN 1 ELSE 0 END AS in_unapproved_run
    FROM r
    JOIN late_per lp ON lp.request_id = r.id
    CROSS JOIN d dd
)
SELECT
    p.tenant_id,
    t.name AS organisation,
    COUNT(*) AS requests,
    SUM(p.give_back) AS days_given_back,
    SUM(p.future) AS future_requests,
    SUM(CASE WHEN p.future = 1 THEN p.give_back ELSE 0 END) AS future_days_given_back,
    SUM(1 - p.future) AS started_requests,
    SUM(p.status = 'approved') AS approved_requests,
    SUM(p.is_paid = 0 AND p.follows_art85 = 0) AS unpaid_type_requests,
    SUM(p.follows_art85 = 1) AS art85_sick_requests,
    SUM(p.in_released_run) AS in_released_payroll_run,
    SUM(p.in_unapproved_run) AS in_unapproved_payroll_run,
    SUM(p.give_back >= p.days) AS recount_to_zero,
    SUM(p.any_recurring = 0) AS hand_added_only,
    MIN(YEAR(p.start_date)) AS first_start_year,
    MAX(YEAR(p.start_date)) AS last_start_year,
    SUBSTRING_INDEX(GROUP_CONCAT(
        CONCAT(p.public_id, ' ', p.employee_code, ' ', p.leave_type, ' ', p.status, ' ',
               p.start_date, '..', p.end_date, ' filed ', DATE(p.created_at), ': ',
               p.days, ' -> ', p.days - p.give_back, ' [', COALESCE(p.late_holidays, ''), ']')
        ORDER BY p.give_back DESC, p.start_date, p.id
        SEPARATOR ' | '
    ), ' | ', 10) AS sample
FROM p
JOIN tenants t ON t.id = p.tenant_id
GROUP BY p.tenant_id, t.name
ORDER BY days_given_back DESC, p.tenant_id;
