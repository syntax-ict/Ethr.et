-- Leave balances above this month's accrual target (IDEM-02, possible past double credits).
--
-- READ ONLY: one SELECT, no temporary table, nothing written. MariaDB 10.2 or newer.
--
-- For every balance of a monthly-accrual leave type in the organisation's current leave
-- year it works out the target LeaveBalanceService::accrueMonthly() tops up to
--   ROUND(yearly entitlement x months employed this leave year / 12, 1)
-- and lists the balances whose entitled_days are above it.
--
-- A row is a candidate, not proof. A balance is also above its target after an imported
-- opening balance made BEFORE the LVR-ACC-10 split was released (an import after it keeps the
-- part above the target in imported_excess_days, so it no longer shows here), a manual adjustment, a termination date recorded after
-- accrual ran (LVR-ACC-06), or a type whose days were lowered. A past double credit of one
-- month's share is absorbed when the next month's target catches up, so only an excess that
-- still stands is listed. "Today" is taken as Addis Ababa time (UTC+3) for every organisation.
--
-- Limits.
-- (a) It reads each organisation's CURRENT leave year only. A double credit in a leave year that
--     has since closed is not listed and may have been carried forward. That is enough today because
--     accrual has only run in production inside the current leave years (live since 2026-10-10; the
--     Gregorian year 2026 and the Ethiopian year 2019, which began on 11 September 2026); it stops
--     being enough when a leave year closes. Balances left under Gregorian year numbers when an
--     organisation moved to the Ethiopian year on 2026-11-02 are not read by the product and are not listed.
-- (b) It does not leave out what accrual skips: a deleted employee, an inactive or deleted leave type,
--     a type restricted to another gender, or a person hired after today. Those balances are not topped
--     up, so they are rarely above target; one that is listed is still a candidate to read.
-- (c) "Today" is Addis Ababa time for every organisation, which matters only on the first day of a
--     month for an organisation in another zone.

SELECT
    z.tenant_id,
    z.organisation,
    z.leave_year_kind,
    z.leave_year,
    z.leave_month,
    z.employee_code,
    z.employee_public_id,
    z.employee_deleted_at,
    z.hire_date,
    z.termination_date,
    z.leave_type,
    z.months_employed,
    z.yearly_entitlement,
    z.target_days,
    z.entitled_days,
    z.entitled_days - z.target_days AS above_target,
    z.used_days,
    z.pending_days,
    z.carried_days,
    z.balance_updated_at
FROM (
    SELECT
        y.*,
        ROUND(y.yearly_entitlement * y.months_employed / 12, 1) AS target_days
    FROM (
        SELECT
            x.*,
            x.default_days + CASE
                WHEN x.seniority_every_years > 0 AND x.seniority_extra_days > 0
                     AND x.hire_date IS NOT NULL AND x.hire_date < x.as_of
                THEN (TIMESTAMPDIFF(YEAR, x.hire_date, x.as_of) DIV x.seniority_every_years) * x.seniority_extra_days
                ELSE 0
            END AS yearly_entitlement
        FROM (
            SELECT
                w.*,
                CASE
                    WHEN w.hire_date IS NOT NULL AND w.hire_year > w.leave_year THEN 0
                    WHEN w.termination_date IS NOT NULL AND w.term_year < w.leave_year THEN 0
                    ELSE GREATEST(0,
                        CASE WHEN w.termination_date IS NOT NULL AND w.term_year = w.leave_year
                             THEN LEAST(w.leave_month, w.term_month) ELSE w.leave_month END
                        - CASE WHEN w.hire_date IS NOT NULL AND w.hire_year = w.leave_year
                               THEN w.hire_month ELSE 1 END
                        + 1)
                END AS months_employed,
                -- The last day of the current leave month: the date the seniority step is read at.
                CASE
                    WHEN w.leave_year_kind = 'gregorian' THEN LAST_DAY(w.today)
                    WHEN w.leave_month >= 12
                        THEN w.today - INTERVAL w.today_n DAY + INTERVAL (364 + (MOD(w.leave_year, 4) = 3)) DAY
                    ELSE w.today - INTERVAL w.today_n DAY + INTERVAL ((w.leave_month - 1) * 30 + 29) DAY
                END AS as_of
            FROM (
                SELECT
                    v.*,
                    -- Ethiopian year, month (Pagume counted in the twelfth) and day of year (from 0)
                    -- of a date, from a = its Julian day number - 1723856.
                    CASE WHEN v.leave_year_kind = 'gregorian' THEN YEAR(v.today)
                         ELSE 4 * (v.a_today DIV 1461) + (MOD(v.a_today, 1461) DIV 365) - (MOD(v.a_today, 1461) DIV 1460)
                    END AS leave_year,
                    CASE WHEN v.leave_year_kind = 'gregorian' THEN MONTH(v.today)
                         ELSE LEAST(12, (MOD(MOD(v.a_today, 1461), 365) + 365 * (MOD(v.a_today, 1461) DIV 1460)) DIV 30 + 1)
                    END AS leave_month,
                    MOD(MOD(v.a_today, 1461), 365) + 365 * (MOD(v.a_today, 1461) DIV 1460) AS today_n,
                    CASE WHEN v.leave_year_kind = 'gregorian' THEN YEAR(v.hire_date)
                         ELSE 4 * (v.a_hire DIV 1461) + (MOD(v.a_hire, 1461) DIV 365) - (MOD(v.a_hire, 1461) DIV 1460)
                    END AS hire_year,
                    CASE WHEN v.leave_year_kind = 'gregorian' THEN MONTH(v.hire_date)
                         ELSE LEAST(12, (MOD(MOD(v.a_hire, 1461), 365) + 365 * (MOD(v.a_hire, 1461) DIV 1460)) DIV 30 + 1)
                    END AS hire_month,
                    CASE WHEN v.leave_year_kind = 'gregorian' THEN YEAR(v.termination_date)
                         ELSE 4 * (v.a_term DIV 1461) + (MOD(v.a_term, 1461) DIV 365) - (MOD(v.a_term, 1461) DIV 1460)
                    END AS term_year,
                    CASE WHEN v.leave_year_kind = 'gregorian' THEN MONTH(v.termination_date)
                         ELSE LEAST(12, (MOD(MOD(v.a_term, 1461), 365) + 365 * (MOD(v.a_term, 1461) DIV 1460)) DIV 30 + 1)
                    END AS term_month
                FROM (
                    SELECT
                        b.id AS balance_id,
                        b.tenant_id,
                        t.name AS organisation,
                        CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(t.settings, '$.leave_year')) = 'gregorian'
                             THEN 'gregorian' ELSE 'ethiopian' END AS leave_year_kind,
                        b.year AS balance_year,
                        b.entitled_days,
                        b.used_days,
                        b.pending_days,
                        b.carried_days,
                        b.updated_at AS balance_updated_at,
                        e.employee_code,
                        e.public_id AS employee_public_id,
                        e.deleted_at AS employee_deleted_at,
                        e.hire_date,
                        e.termination_date,
                        lt.name AS leave_type,
                        lt.default_days,
                        lt.seniority_every_years,
                        lt.seniority_extra_days,
                        d.today,
                        TO_DAYS(d.today) + 1721060 - 1723856 AS a_today,
                        TO_DAYS(e.hire_date) + 1721060 - 1723856 AS a_hire,
                        TO_DAYS(e.termination_date) + 1721060 - 1723856 AS a_term
                    FROM leave_balances b
                    JOIN leave_types lt ON lt.id = b.leave_type_id AND lt.tenant_id = b.tenant_id
                    JOIN employees e ON e.id = b.employee_id AND e.tenant_id = b.tenant_id
                    JOIN tenants t ON t.id = b.tenant_id
                    CROSS JOIN (SELECT DATE(UTC_TIMESTAMP() + INTERVAL 3 HOUR) AS today) d
                    WHERE lt.accrual_type = 'monthly'
                ) v
            ) w
            WHERE w.balance_year = w.leave_year
        ) x
    ) y
) z
WHERE z.entitled_days > z.target_days
ORDER BY z.tenant_id, above_target DESC, z.employee_code;
