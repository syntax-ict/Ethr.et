#!/usr/bin/env bash
#
# ETHR quality gates — the full CLAUDE.md gate list in one command.
#
#   ./scripts/gates.sh             run every gate, report all failures
#   ./scripts/gates.sh backend     Pint + PHPStan + Pest + composer validate
#   ./scripts/gates.sh frontend    i18n + prettier + eslint + tsc + Vitest
#   ./scripts/gates.sh quick       everything except the test suites (~seconds)
#   ./scripts/gates.sh docs        markdown link integrity + operations At a glance blocks
#   ./scripts/gates.sh security    composer audit + npm audit (production deps)
#   ./scripts/gates.sh performance the tests/Performance benchmarks only
#   ./scripts/gates.sh coverage    backend line coverage (needs PCOV or Xdebug)
#   ./scripts/gates.sh mysql       the backend suite against MariaDB, not SQLite
#   ./scripts/gates.sh concurrency punches racing from separate processes, on MariaDB
#   ./scripts/gates.sh accuracy    hand-typed golden cases for attendance, payroll, leave and the calendar, no server needed
#   ./scripts/gates.sh mutation    mutation testing of the calculation core, MUTATION_GROUP and MUTATION_SUITE pick the part (needs PCOV or Xdebug; slow)
#   ./scripts/gates.sh lighthouse  Lighthouse CI over the public pages
#   ./scripts/gates.sh e2e         Playwright over a running stack (desktop Chromium)
#   ./scripts/gates.sh e2e-attendance  the attendance-to-payslip journeys, same stack
#   ./scripts/gates.sh export      the Bronze shared-hosting static export build
#   ./scripts/gates.sh evidence    host-evidence file: what is outstanding, or validate it
#
# The API-contract gate needs both halves, so it only runs in a full sweep.
#
# Provider-neutral on purpose: any CI runner (or a pre-push hook, or a person)
# invokes this one script, so the gate list lives here and not in pipeline YAML.
#
# Runs every gate even after one fails, so a single run reports all the damage
# rather than making you rediscover it one gate at a time. Exits non-zero if any
# gate failed.

set -uo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
API_DIR="$REPO_ROOT/api"
WEB_DIR="$REPO_ROOT/src"

SCOPE="${1:-all}"

FAILED=()
PASSED=()

# Failed gate name -> file holding its captured output. Populated only under
# GitHub Actions, where the job log is unreadable without an account and the
# failure has to be republished somewhere visible. `set -o pipefail` above is
# what makes the capture honest: without it the `| tee` in run_gate would report
# tee's exit status and every gate would pass.
declare -A GATE_OUTPUT=()

run_gate() {
    local name="$1"
    shift
    printf '\n\033[1m━━━ %s ━━━\033[0m\n' "$name"

    # Under GitHub Actions the output is also captured, so a failure can be
    # published where it can actually be read.
    #
    # Job *logs* need a signed-in account even on a public repository — the REST
    # API answers 403, the web log endpoint 404s, and the viewer will not expand
    # steps for a signed-out client. Annotations and the job summary are visible
    # to anyone. Naming the failed gate (below) turned "the Frontend job failed"
    # into "Vitest failed", which was already the difference between guessing and
    # knowing; this turns it into the actual assertion.
    #
    # `tee` keeps the live log identical, so nothing is hidden from someone who
    # *can* read it. Outside Actions this branch is skipped entirely and the gate
    # streams exactly as before.
    if [[ -n "${GITHUB_ACTIONS:-}" ]]; then
        local capture
        capture="$(mktemp)"

        if "$@" 2>&1 | tee "$capture"; then
            PASSED+=("$name")
        else
            FAILED+=("$name")
            printf '\033[31m✗ %s failed\033[0m\n' "$name"
            GATE_OUTPUT["$name"]="$capture"
            return 0
        fi

        rm -f "$capture"
        return 0
    fi

    if "$@"; then
        PASSED+=("$name")
    else
        FAILED+=("$name")
        printf '\033[31m✗ %s failed\033[0m\n' "$name"
    fi
}

# Node binaries are invoked directly rather than through `npm run`: it keeps the
# script working where npm's shell resolution is broken, and skips a process layer.
# `next typegen` first, because tsc cannot pass on a fresh checkout without it.
#
# Next writes `.next/types/*` and `.next/dev/types/*` during a build or a dev
# run, `next-env.d.ts` imports them by path, and tsconfig.json includes
# `next-env.d.ts` — so on a machine that has ever run `next dev` the imports
# resolve and tsc is green, while on a clean clone `.next/` does not exist and
# tsc fails on a file nobody wrote and the repository does not track.
#
# That is exactly how this gate passed locally for months and failed the first
# time CI ever managed to run it (2026-09-16). `typegen` generates those
# definitions without a full build, which is seconds rather than minutes.
tsc_gate() {
    (
        cd "$WEB_DIR" || return 1
        node node_modules/next/dist/bin/next typegen || return 1
        node node_modules/typescript/bin/tsc --noEmit
    )
}
vitest_gate() { (cd "$WEB_DIR" && node node_modules/vitest/vitest.mjs run --reporter=dot); }

# CLAUDE.md lists both of these as mandatory gates, but neither was wired in here
# until 2026-08-24 — which is how F-2 ("prettier --check fails, 36 files") reached
# a release audit at all: the formatting gate existed only as a line in a document,
# so nothing failed when it went red. Cheap to run, and they catch a class of drift
# tsc and Vitest are both blind to.
prettier_gate() { (cd "$WEB_DIR" && node node_modules/prettier/bin/prettier.cjs --check src/); }

# Exits non-zero on errors only. Warnings — 8 as of 2026-09-16 — do not fail the
# gate. Do not add --max-warnings=0 without first reading both groups:
#
#   2x  React-Compiler "Compilation Skipped: Use of incompatible library"
#       on react-hook-form and TanStack Table. Nothing to do here; they go when
#       those libraries ship compiler-compatible releases.
#
#   6x  @next/next/no-location-assign-relative-destination — `window.location
#       .href = "/..."` instead of a router push. The rule is right in general
#       and wrong at four of these five call sites, so do not "fix" them
#       wholesale:
#
#         api/client.ts:70                     -> /login  on a 401
#         features/auth/api.ts:63              -> /login  after logout
#         features/admin/api.ts:165            -> /dashboard on impersonate
#         components/shared/impersonation-banner.tsx:46
#                                              -> /admin or /login on exit
#
#       Every one of those follows a change of *identity*. A full reload is the
#       point: a soft navigation keeps the React tree, and with it cached
#       queries and component state belonging to the previous user. Turning
#       these into router.push() would convert a lint warning into a
#       cross-session data leak.
#
#         app/(dashboard)/devices/[id]/page.tsx:200  -> /devices after delete
#
#       That last one is an ordinary redirect and is a fair candidate for
#       router.push(), if anyone wants the warning count at 7.
#
# The count in this comment was stale once already — it said "currently 2" after
# eslint-config-next moved from 16.2.12 to 16.3.5 and added the rule above. If
# it disagrees with a run, trust the run.
eslint_gate() { (cd "$WEB_DIR" && node node_modules/eslint/bin/eslint.js .); }

# Catches untranslated keys, en/am drift, and interpolated fallbacks — all of which
# fail silently at runtime, so nothing else in this list would notice them.
i18n_gate() { (cd "$WEB_DIR" && node "$REPO_ROOT/scripts/i18n-check.js"); }

# Fails when src/api/generated.ts no longer matches the live routes. tsc cannot
# catch this: it type-checks happily against a stale contract.
api_types_gate() { bash "$REPO_ROOT/scripts/api-types-check.sh"; }

# Every relative markdown link must resolve. Added after Phase 1 found 33 broken
# links that no amount of reading had caught: ten phase documents pointed at
# ENTERPRISE_ROADMAP.md as a sibling when it lives one directory up, and twenty
# cited audit files that are not in the tree and never were. All of it sat in a
# header whose only job was to route readers to current status.
#
# The second check holds docs/operations/ to its standard "At a glance" block, so
# every runbook says whether it varies by organisation type. Both always run, and
# either failing fails the gate.
docs_gate() {
    local rc=0
    (cd "$REPO_ROOT" && node scripts/docs-link-check.cjs) || rc=1
    (cd "$REPO_ROOT" && node scripts/operations-docs-check.cjs) || rc=1
    return $rc
}

# composer.json and composer.lock agree, and the manifest is well-formed.
# --no-check-publish because this is a private application, not a package:
# without it, `name`/`description`/`license` requirements fail the gate for
# no reason.
composer_validate_gate() {
    if have_php; then
        (cd "$API_DIR" && composer validate --no-check-publish --no-interaction)
    else
        no_php_msg
        return 1
    fi
}

# ── Security gates ───────────────────────────────────────────────────────────
#
# Deliberately NOT part of `all`, for the same reason tests/Performance is not:
# a gate that is permanently red stops being read. These depend on the advisory
# databases, so they go red when a new CVE lands rather than when someone breaks
# something, and `all` needs to mean "I broke nothing".
#
# They are blocking in CI (.github/workflows/security.yml), where a red result
# is a notification rather than an obstacle to the next commit.
#
# npm audit runs with --omit=dev on purpose. Dev-only advisories are real but
# they do not ship: as of 2026-09-15 this repository had 27 total and 5 in
# production dependencies, and lumping them together buries the five that
# reach users. Dev findings are printed separately and do not fail the gate.

# `composer audit` prints "No packages - skipping audit." and EXITS 0 when it
# cannot resolve an installed set — which is every machine without `api/vendor`,
# including a fresh clone. Before 2026-09-18 this gate passed that straight
# through, so `./scripts/gates.sh security` printed "All gates passed" having
# audited nothing at all. Measured here on 2026-09-18.
#
# CI is unaffected: security.yml runs `composer install` before this. The hole
# was local, which is worse in one specific way — CLAUDE.md tells a human to run
# this scope BY HAND, and by hand is exactly where vendor/ may be missing.
#
# Same defect class as the Pest undercount this script already guards: a run that
# examines a fraction of what it claims and exits green. A gate that cannot see
# its input must say so, not pass.
# Deliberately NOT a pipeline. `composer audit` exits non-zero when it finds a
# real advisory, and piping it into a checker would return the CHECKER's status
# and swallow that — turning a genuine vulnerability into a pass. Both the exit
# code and the output have to survive, so the output is captured and the status
# read straight from the command.
run_composer_audit() {
    local output status
    output="$("$@" 2>&1)"
    status=$?
    printf '%s\n' "$output"

    # composer prints this and exits 0 when it cannot resolve an installed set.
    if printf '%s' "$output" | grep -qiE 'No packages *- *skipping audit'; then
        {
            printf '\nGATE FAILED: composer audited NOTHING.\n'
            printf '  It reported "No packages - skipping audit", which means it could not\n'
            printf '  resolve an installed dependency set — usually a missing api/vendor.\n'
            printf '  That is not a pass. Run `cd api && composer install` first, then\n'
            printf '  re-run `./scripts/gates.sh security`.\n'
        } >&2
        return 1
    fi

    return "$status"
}

composer_audit_gate() {
    if have_php; then
        (cd "$API_DIR" && run_composer_audit composer audit --no-interaction)
    else
        no_php_msg
        return 1
    fi
}

npm_audit_gate() {
    (
        cd "$WEB_DIR" || return 1
        printf 'Production dependencies (these ship):
'
        npm audit --omit=dev --audit-level=high
        local rc=$?

        printf '
Dev-only dependencies (informational, does not fail this gate):
'
        npm audit --include=dev --audit-level=high 2>&1 | tail -5 || true

        return $rc
    )
}

# PHP tooling runs natively, and only natively. Until 2026-09-30 every PHP gate
# fell back to an `et-api-1` Docker container when no php binary existed; the
# Docker development stack was removed that day, because production is shared
# hosting and so is the one local setup now (scripts/local-production/, on
# XAMPP). CI has always run these natively.
have_php() { command -v php >/dev/null 2>&1; }

no_php_msg() {
    printf 'No php on PATH. Install PHP 8.2+ natively — on Windows, XAMPP\n'
    printf '(C:\\xampp\\php) is what scripts/local-production/ already uses.\n'
}

pint_gate() {
    if have_php; then
        (cd "$API_DIR" && ./vendor/bin/pint --test)
    else
        no_php_msg
        return 1
    fi
}

# History worth keeping: Larastan reads the schema by enumerating migration
# files with RecursiveDirectoryIterator, which returned roughly half of them over
# a Docker Desktop Windows bind mount — ~990 phantom errors (measured
# 2026-08-22). A native run on a local disk sees every migration, which is the
# only way this gate runs now that the Docker stack is gone (2026-09-30).
phpstan_gate() {
    if ! have_php; then
        no_php_msg
        return 1
    fi

    (cd "$API_DIR" && php -d memory_limit=-1 vendor/bin/phpstan analyse --no-progress)
}

# memory_limit=-1 is required, not cosmetic: the DomPDF payslip tests exhaust the
# default limit and take the whole suite down with them.
#
# The collection guard in front of it is not optional either, and it outlives
# the reason it was written. PHP's recursive directory scan returned incomplete
# results over a Docker Desktop Windows bind mount: measured 2026-08-21, `pest`
# collected 21 of 132 test classes, ran them, and exited 0 with a green summary —
# so the gate reported success while proving almost nothing, for weeks. The
# Docker stack is gone (2026-09-30), but any lossy filesystem (a network share,
# a sync folder) fails the same silent way, and `find` (a native binary) still
# gives the honest count to compare against.
#
# Fail loudly on an undercount rather than quietly passing. If this fires, move
# the checkout to a plain local disk.
pest_gate() {
    if ! have_php; then
        no_php_msg
        return 1
    fi

    (
        cd "$API_DIR" || return 1

        # Only the two directories phpunit.xml declares as testsuites.
        # `tests/Performance` is deliberately outside them (it holds a
        # benchmark, not a gate) — counting it would make this guard fire on a
        # healthy environment.
        local on_disk collected
        on_disk=$(find tests/Unit tests/Feature -name '*Test.php' | wc -l | tr -d '[:space:]')
        collected=$(php -d memory_limit=-1 vendor/bin/pest --list-tests 2>/dev/null \
            | grep -oE '^ - [A-Za-z0-9_\\]+::' | sort -u | wc -l | tr -d '[:space:]')

        if [[ -z "$collected" || "$collected" -lt "$on_disk" ]]; then
            printf '\033[31mTest collection is lossy: %s of %s test classes collected.\033[0m\n' \
                "${collected:-0}" "$on_disk"
            printf 'Running anyway would report a green suite that never ran %s files.\n' \
                "$((on_disk - ${collected:-0}))"
            return 1
        fi

        printf 'collection check: %s/%s test classes\n' "$collected" "$on_disk"

        php -d memory_limit=-1 vendor/bin/pest
    )
}

# The same suite against MySQL/MariaDB instead of SQLite :memory:.
#
# It exists because the two drivers are not interchangeable and the differences
# are not theoretical: the first time this suite was pointed at MariaDB it found
# a search defect that returned nothing in production and passed every test, a
# seeder whose TRUNCATE implicitly committed RefreshDatabase's transaction, and
# five tests that were green only because SQLite reuses low row ids. See
# docs/decisions/DECISIONS.md D-011 and D-012.
#
# **It fails rather than skips when no server is reachable.** That is the whole
# design: a gate that skips reports success, and this repository has already
# been bitten twice by checks that were green because they had not run. If you
# want to run the other gates without a database, ask for a different scope.
pest_mysql_gate() {
    if ! have_php; then
        no_php_msg
        return 1
    fi

    (
        cd "$API_DIR" || return 1

        local host port
        host="${DB_HOST:-127.0.0.1}"
        port="${DB_PORT:-3306}"

        if ! php -r 'exit(@fsockopen($argv[1], (int) $argv[2], $e, $s, 3) ? 0 : 1);' "$host" "$port"; then
            printf '\033[31mNo MySQL/MariaDB reachable at %s:%s.\033[0m\n' "$host" "$port"
            printf 'This gate runs the suite against the driver production uses, so it\n'
            printf 'refuses to pass without one. Start a server and create the database:\n\n'
            printf '  CREATE DATABASE ethr_suite_mysql CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n\n'
            printf 'Override DB_HOST/DB_PORT/DB_USERNAME/DB_PASSWORD if yours differ.\n'
            return 1
        fi

        php -d memory_limit=-1 vendor/bin/pest -c phpunit.mysql.xml
    )
}

# Punches that reach the server in the same instant, from separate PHP
# processes, against MySQL/MariaDB with the database cache store: the only
# place the engine's per-person lock and its transaction are exercised as a
# race rather than as two calls one after the other (tests/Concurrency,
# api/phpunit.concurrency.xml).
#
# Opt-in like `mysql`, and for the same reason: it needs a server. It fails
# rather than skips without one. Its fixtures are committed, so it wants a
# scratch database of its own and refuses a name that does not say so.
concurrency_gate() {
    if ! have_php; then
        no_php_msg
        return 1
    fi

    (
        cd "$API_DIR" || return 1

        local host port
        host="${DB_HOST:-127.0.0.1}"
        port="${DB_PORT:-3306}"

        if ! php -r 'exit(@fsockopen($argv[1], (int) $argv[2], $e, $s, 3) ? 0 : 1);' "$host" "$port"; then
            printf '\033[31mNo MySQL/MariaDB reachable at %s:%s.\033[0m\n' "$host" "$port"
            printf 'This gate races real processes against a real server, so it refuses\n'
            printf 'to pass without one. Start a server and create the scratch database:\n\n'
            printf '  CREATE DATABASE ethr_concurrency CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n\n'
            printf 'Override DB_HOST/DB_PORT/DB_DATABASE/DB_USERNAME/DB_PASSWORD if yours differ.\n'
            return 1
        fi

        php -d memory_limit=-1 vendor/bin/pest -c phpunit.concurrency.xml
    )
}

# The golden cases for attendance, payroll, leave and the calendar (tests/Accuracy,
# api/phpunit.accuracy.xml), and the guards that keep their registers honest. Attendance:
# punches with hand-typed expected values, read back through the engine's own
# functions. Opt-in like `concurrency`, so the collection count of the Unit and
# Feature suites is unchanged, but it needs no server: SQLite and the array
# cache, the same as the backend suite.
accuracy_gate() {
    if ! have_php; then
        no_php_msg
        return 1
    fi

    (
        cd "$API_DIR" || return 1
        php -d memory_limit=-1 vendor/bin/pest -c phpunit.accuracy.xml
    )
}

# Mutation testing of the calculation core (pestphp/pest-plugin-mutate 3.0.5): the
# plugin makes the engine deliberately wrong, one change at a time (a `<=` becomes
# `<`, a `+` becomes `-`), and reruns the tests that cover that line. A mutant no
# test fails on "survived": it is a missing golden case, not a flaky run. Opt-in and
# never part of `all`: it needs a coverage driver, it is slow, and it has no pass
# mark. The workflow .github/workflows/mutation.yml calls this same entry point, one
# group and one suite per job, so the class lists below are the only copy.
#
# Groups. The whole calculation core is 23 classes; one group is a few of them, small
# enough for one job. MUTATION_GROUP names one (unset or `all` is every class):
#   engine, shifts, overtime, days, payroll-engine, payroll-parts, leave, calendar
# MUTATION_CLASSES overrides both with an explicit comma separated list (one class is
# the way to try it quickly). Classes are matched by `--class` against each file's
# `namespace` and `class` text, so a name is also a prefix: `App\Models\Shift` would
# match a `ShiftFoo` in the same namespace.
#
# Suites. MUTATION_SUITE says which tests judge a mutant:
#   accuracy (default)  phpunit.accuracy.xml: golden cases, the independent oracle,
#                       generated months and properties;
#   default             phpunit.mutation.xml: the ordinary attendance and payroll
#                       feature tests plus Unit. It collects no leave or calendar
#                       tests, so the `leave` and `calendar` groups have no default
#                       run in CI. Pest in --parallel mode takes one path, which is
#                       why this is a configuration of its own.
# Each mutant reruns the covering tests, so under the accuracy suite the generated
# months are cut to 12 and the property months to 4 unless ACCURACY_MONTHS and
# ACCURACY_PROPERTY_MONTHS are already set; a full month count would make a mutant
# cost hours.
#
# --covered-only skips a mutant no test reaches. `--path` and `--coverage-filter` are
# not passed: both configurations declare `<source>`, which the plugin reads for the
# files to mutate and for the coverage whitelist, and `--coverage-filter` would also
# keep code coverage switched on for every mutant run, which is slower.
#
# MUTATION_PARALLEL=1 adds `--parallel`, MUTATION_MIN adds `--min`. Output goes to
# api/storage/logs/mutation-<group>-<suite>.log as well as the terminal; the score and
# the surviving ("untested") mutants are re-printed at the end.
#
# Timeouts. The plugin stops a mutant's tests after 1.2 x the initial run and counts
# that mutant as caught. The initial run is serial and the mutants run several at a
# time, so a survivor with many covering tests could hit the limit and hide. The gate
# sets MUTATION_TIMEOUT_FACTOR (default 2, so the limit is 2.4 x the initial run; 1
# restores the plugin's own limit), which tests/Support/MutationTelemetry.php applies,
# and MUTATION_RESULT_LOG (storage/logs/mutation-<group>-<suite>-results.txt), where
# every untested and timeout mutant gets one line with its id, file, line, mutator,
# duration and limit. The summary lists the timeouts and prints the share caught by a
# failing test, which leaves timeouts out. BASELINE section 25cx.
#
# Silent no-test runs. For each mutant the plugin filters the run to the tests that
# covered the mutated line. A line covered by several hundred tests makes a filter
# regular expression too large for PCRE; PHPUnit ignores that, Pest finds no test and
# exits 0, and the mutant is counted as surviving without one test having run. Two
# measures, both in MutationTelemetry.php: lines with more than 50 covering tests are
# collapsed to one filter entry per test class (MUTATION_FILTER_CLASSES=0 turns that
# off to measure the old behaviour), and the results file marks what still goes wrong:
# an untested line ending no-tests-ran, and a tested-without-running line for a tested
# mutant whose command never started. The summary prints those counts and the
# "collapsed" line. A no-tests-ran count above 0 means the untested figure is too high.
MUTATION_GROUP_NAMES=(engine shifts overtime days payroll-engine payroll-parts leave calendar)

MUTATION_GROUP_engine=(
    'App\Services\Attendance\AttendanceEngine'        # worked time, lateness, absence per day
    'App\Support\AttendanceRules'                      # grace, thresholds, rule constants
)
MUTATION_GROUP_shifts=(
    'App\Services\Attendance\ShiftMatcher'            # which shift a punch belongs to
    'App\Services\Shift\ShiftRotationResolver'        # rotating shift per date
    'App\Models\Shift'                                 # shift arithmetic (night spans, breaks)
)
MUTATION_GROUP_overtime=(
    'App\Services\Payroll\OvertimeClassifier'         # which hours are overtime, at which rate class
    'App\Services\Payroll\PeriodOvertime'             # overtime summed over a pay period
    'App\Services\Payroll\OverlappingAttendance'      # overlapping records counted once
    'App\Models\AttendanceRecord'                      # stored day figures and their accessors
)
MUTATION_GROUP_days=(
    'App\Services\Attendance\ExpectedDays'            # days a person is expected to work
    'App\Services\Attendance\TimesheetLedger'         # the one ledger payroll reads
)
MUTATION_GROUP_payroll_engine=(
    'App\Services\Payroll\PayrollEngine'              # gross to net
)
MUTATION_GROUP_payroll_parts=(
    'App\Services\Payroll\TaxCalculator'              # income tax brackets
    'App\Services\Payroll\PensionCalculator'          # employee and employer pension
    'App\Services\Payroll\OvertimeCalculator'         # overtime pay
    'App\Services\Payroll\CostSharingService'         # cost sharing deductions
    'App\Services\Payroll\AllowanceService'           # taxable and exempt allowances
    'App\Support\Cents'                                # integer money arithmetic and rounding
)
MUTATION_GROUP_leave=(
    'App\Services\Leave\LeaveBalanceService'          # accrual and balance
    'App\Services\Leave\LeaveDayCalculator'           # days a leave request consumes
    'App\Services\Leave\SickLeaveTiers'               # sick leave pay tiers
    'App\Services\Leave\LeaveYear'                    # leave year boundaries
)
MUTATION_GROUP_calendar=(
    'App\Services\Calendar\EthiopianCalendar'         # Gregorian and Ethiopian conversion
)

# Prints the classes of one group, or of every group, comma separated. Exit 1 on an
# unknown group name.
mutation_classes_of() {
    local want="$1" g ref list=()
    for g in "${MUTATION_GROUP_NAMES[@]}"; do
        if [[ "$want" == "all" || "$want" == "$g" ]]; then
            ref="MUTATION_GROUP_${g//-/_}[@]"
            list+=("${!ref}")
        fi
    done
    [[ ${#list[@]} -gt 0 ]] || return 1
    (IFS=,; printf '%s' "${list[*]}")
}

mutation_gate() {
    local group="${MUTATION_GROUP:-all}" suite="${MUTATION_SUITE:-accuracy}" config classes

    # Checked before anything else: a typo must not quietly mutate something else.
    case "$suite" in
        accuracy) config="phpunit.accuracy.xml" ;;
        default) config="phpunit.mutation.xml" ;;
        *)
            printf '\033[31mUnknown MUTATION_SUITE "%s". Use accuracy or default.\033[0m\n' "$suite"
            return 1 ;;
    esac
    if ! mutation_classes_of "$group" >/dev/null; then
        printf '\033[31mUnknown MUTATION_GROUP "%s". Use all or one of: %s.\033[0m\n' "$group" "${MUTATION_GROUP_NAMES[*]}"
        return 1
    fi

    if ! have_php; then
        no_php_msg
        return 1
    fi

    if ! php -r 'exit(extension_loaded("pcov") || extension_loaded("xdebug") ? 0 : 1);'; then
        printf '\033[31mNo coverage driver loaded: install PCOV or Xdebug, mutation testing needs one.\033[0m\n'
        return 1
    fi

    if [[ -n "${MUTATION_CLASSES:-}" ]]; then
        classes="$MUTATION_CLASSES"
        group="custom"
    else
        classes="$(mutation_classes_of "$group")"
    fi

    local args=(--mutate --covered-only "--class=$classes")
    [[ "${MUTATION_PARALLEL:-}" == "1" ]] && args+=(--parallel)
    [[ -n "${MUTATION_MIN:-}" ]] && args+=("--min=$MUTATION_MIN")

    if [[ "$suite" == "accuracy" ]]; then
        export ACCURACY_MONTHS="${ACCURACY_MONTHS:-12}"
        export ACCURACY_PROPERTY_MONTHS="${ACCURACY_PROPERTY_MONTHS:-4}"
    fi

    (
        cd "$API_DIR" || return 1
        mkdir -p storage/logs
        local log="storage/logs/mutation-${group}-${suite}.log" rc
        local results="storage/logs/mutation-${group}-${suite}-results.txt"
        export MUTATION_TIMEOUT_FACTOR="${MUTATION_TIMEOUT_FACTOR:-2}"
        export MUTATION_RESULT_LOG="$results"
        : > "$results"
        printf 'Mutation: group %s, suite %s (%s)\n' "$group" "$suite" "$config"
        php -d memory_limit=-1 vendor/bin/pest -c "$config" "${args[@]}" 2>&1 | tee "$log"
        rc=${PIPESTATUS[0]}

        local plain pat='^[[:space:]]*(Mutations:|Score:|Duration:)'
        plain="$(sed 's/\x1b\[[0-9;]*m//g' "$log")"
        printf '\n--- mutation result (%s, %s) ---\n' "$group" "$suite"
        printf '%s\n' "$plain" | grep -E "$pat" || printf 'No score line found, read the log above.\n'

        # Every count comes from the plugin's own Mutations line; the results file
        # supplies the timeout lines to show.
        local mline tested untested timeouts n pct summary
        mline="$(printf '%s\n' "$plain" | grep -E '^[[:space:]]*Mutations:' | tail -1)"
        tested="$(printf '%s' "$mline" | sed -nE 's/.*[^0-9]([0-9]+) tested.*/\1/p')"
        untested="$(printf '%s' "$mline" | sed -nE 's/.*[^0-9]([0-9]+) untested.*/\1/p')"
        timeouts="$(printf '%s' "$mline" | sed -nE 's/.*[^0-9]([0-9]+) timeout.*/\1/p')"
        : "${tested:=0}" "${untested:=0}" "${timeouts:=0}"
        n=$((tested + untested + timeouts))
        pct="n/a"
        [[ $n -gt 0 ]] && pct="$(awk -v t="$tested" -v n="$n" 'BEGIN { printf "%.1f%%", 100 * t / n }')"
        summary="$(
            printf 'Timeout factor: %s (limit %s x the initial run; MUTATION_TIMEOUT_FACTOR=1 is the plugin default)\n' \
                "$MUTATION_TIMEOUT_FACTOR" "$(awk -v f="$MUTATION_TIMEOUT_FACTOR" 'BEGIN { printf "%.1f", 1.2 * f }')"
            printf 'Results file: %s: %s timeout lines, %s untested lines\n' "$results" \
                "$(grep -c '^timeout ' "$results" 2>/dev/null || true)" "$(grep -c '^untested ' "$results" 2>/dev/null || true)"
            printf 'Silent no-test runs: %s untested lines marked no-tests-ran (each one a survivor that ran no test), %s tested-without-running lines\n' \
                "$(grep -c '^untested .* no-tests-ran$' "$results" 2>/dev/null || true)" "$(grep -c '^tested-without-running ' "$results" 2>/dev/null || true)"
            grep '^collapsed ' "$results" 2>/dev/null || printf 'No collapsed line: class-level filtering did not run (MUTATION_FILTER_CLASSES=0, or no coverage report).\n'
            printf 'Caught by a failing test: %s of %s = %s (timeouts are not survivors and not counted as caught here)\n' "$tested" "$n" "$pct"
            if grep -q '^timeout ' "$results" 2>/dev/null; then
                printf 'Timeouts, each one a mutant the tests did not finish on:\n'
                grep '^timeout ' "$results"
            fi
        )"
        printf '%s\n' "$summary"
        if [[ -n "${GITHUB_STEP_SUMMARY:-}" ]]; then
            {
                printf '### Accuracy mutation: %s, %s suite\n\n```\n' "$group" "$suite"
                printf '%s\n' "$plain" | grep -E "$pat" || printf 'No score line found.\n'
                printf '%s\n' "$summary"
                printf '```\n'
            } >> "$GITHUB_STEP_SUMMARY"
        fi
        return "$rc"
    )
}

lighthouse_gate() {
    (
        cd "$WEB_DIR" || return 1

        local base
        base="${LHCI_BASE_URL:-http://demo.localhost:3000}"

        # Same posture as the MySQL gate: refuse rather than skip. A Lighthouse
        # run that silently measures nothing is worse than no run, because the
        # report still renders and still looks like evidence.
        if ! node -e '
            const { get } = require("http");
            const req = get(process.argv[1], (res) => process.exit(res.statusCode < 500 ? 0 : 1));
            req.on("error", () => process.exit(1));
            req.setTimeout(3000, () => process.exit(1));
        ' "$base"; then
            printf '\033[31mNothing serving at %s.\033[0m\n' "$base"
            printf 'Lighthouse measures a running build, so this gate refuses to pass\n'
            printf 'without one:\n\n'
            printf '  cd src && npm run build && npm run start\n\n'
            printf 'Override the origin with LHCI_BASE_URL.\n'
            return 1
        fi

        node node_modules/@lhci/cli/src/cli.js autorun --config=.lighthouserc.cjs
    )
}

# The Bronze shared-hosting production artifact.
#
# This is the build the deployment target actually serves, and until 2026-09-27 no
# gate ran it. `frontend` above runs i18n, Prettier, ESLint, tsc and Vitest — none
# of which invoke `next build` — so `output: "export"` was verified exactly once,
# by hand, on one Windows machine (docs/audit/BASELINE.md §20g), while
# src/lib/build-target.ts claimed the ETHR_TARGET switch made it "runnable in CI,
# which is what turns 'verified once by hand' into something a gate can check".
#
# It found a defect on its first run: .htaccess group 1 served the entity-detail
# shell for six static sibling routes (/employees/new, /payroll/payslips and four
# more), because its only guard was `!-f` and the exporter writes `new.html` while
# the request is for `new`. §21d's 20-of-20 matrix never fetched one.
#
# `npm run build:shared-hosting` sets ETHR_TARGET itself and then runs the
# verifier, so a wrong-target build cannot pass quietly.
export_gate() {
    (cd "$WEB_DIR" && node scripts/build-shared-hosting.mjs)
}

# The host-evidence file.
#
# With no file it prints which mandatory gates are outstanding and what closes each
# — which is its normal mode today and the reason it is useful before any host
# session rather than only after one. With a file it validates the RECORD: it
# refuses a 404 filed as a pass, a gate silently omitted, a host gate whose method
# is CI, a composite gate that stopped at its first green, and a file claiming
# cutover_ready it has not earned.
#
# It cannot tell whether a reading was true. Nothing local can. What it stops is a
# measurement being written down as something it was not, which is the failure this
# repository keeps recording.
evidence_gate() {
    php "$REPO_ROOT/scripts/hosting-verification/validate-host-evidence.php"
}

# `quick` is the pre-push scope: every gate that does not run a test suite.
# Seconds rather than ten minutes, which is the difference between a hook people
# keep and a hook people learn to pass --no-verify to. The suites run in CI, and
# `all` is still there for anyone who wants the lot locally.
if [[ "$SCOPE" == "quick" ]]; then
    run_gate "Composer (manifest)"   composer_validate_gate
    run_gate "Pint (format)"         pint_gate
    run_gate "i18n (keys + en/am)"   i18n_gate
    run_gate "Prettier (format)"     prettier_gate
    run_gate "ESLint (frontend)"     eslint_gate
    run_gate "TypeScript (tsc)"      tsc_gate
    run_gate "Docs (link integrity)" docs_gate
fi

if [[ "$SCOPE" == "all" || "$SCOPE" == "backend" ]]; then
    run_gate "Composer (manifest)" composer_validate_gate
    run_gate "Pint (format)"       pint_gate
    run_gate "PHPStan (level 6)"   phpstan_gate
    run_gate "Pest (backend)"      pest_gate
fi

if [[ "$SCOPE" == "all" || "$SCOPE" == "frontend" ]]; then
    run_gate "i18n (keys + en/am)" i18n_gate
    run_gate "Prettier (format)"   prettier_gate
    run_gate "ESLint (frontend)"   eslint_gate
    run_gate "TypeScript (tsc)"    tsc_gate
    run_gate "Vitest (frontend)"   vitest_gate
fi

if [[ "$SCOPE" == "all" || "$SCOPE" == "docs" ]]; then
    run_gate "Docs (link integrity)" docs_gate
fi

# IN `all`, unlike `security` and `performance`, and the distinction is the one
# this script already draws: those two go red when a third party publishes an
# advisory or a machine is loaded — reasons that are not your change — and a gate
# that is permanently red stops being read. This one goes red only when the
# production artifact is broken. It costs a couple of minutes; a silently wrong
# frontend on the deployment target costs more.
#
# Out of `quick` deliberately: the pre-push hook has to stay in seconds.
if [[ "$SCOPE" == "all" || "$SCOPE" == "export" ]]; then
    run_gate "Static export (Bronze)" export_gate
fi

# Reachable by name, and NOT in `all`. Its normal output today is "here is what the
# host still owes you", which is information rather than a pass/fail — putting that
# in the blocking sweep would print eleven outstanding gates on every run and teach
# people to scroll past it. The Pest suite covers the validator's logic, so `all`
# does exercise the rules; this scope is for reading the state.
if [[ "$SCOPE" == "evidence" ]]; then
    run_gate "Host evidence (record check)" evidence_gate
fi

# Needs both halves of the stack, so it only runs in a full sweep.
if [[ "$SCOPE" == "all" ]]; then
    run_gate "API types (contract)" api_types_gate
fi

# Opt-in, never part of `all`: it needs a database server, and `all` has to stay
# runnable on a fresh clone. CI does have one, so the workflow calls this scope
# by name — which is why it fails rather than skips when the server is missing.
if [[ "$SCOPE" == "mysql" ]]; then
    run_gate "Pest (backend, MySQL)" pest_mysql_gate
fi

# Opt-in for the same reason, and never part of `mysql`: it commits its
# fixtures, so it must not share that suite's database.
if [[ "$SCOPE" == "concurrency" ]]; then
    run_gate "Pest (attendance, concurrent punches)" concurrency_gate
fi

# Opt-in for the same reason: it keeps the Unit and Feature collection count
# unchanged. Needs no server.
if [[ "$SCOPE" == "accuracy" ]]; then
    run_gate "Pest (accuracy: attendance, payroll, leave, calendar)" accuracy_gate
fi

# Opt-in, slow, needs PCOV or Xdebug; started by hand (CI: mutation.yml).
if [[ "$SCOPE" == "mutation" ]]; then
    run_gate "Pest (mutation: calculation core)" mutation_gate
fi

# Opt-in, never part of `all` — see the comment above composer_audit_gate.
if [[ "$SCOPE" == "security" ]]; then
    run_gate "Composer audit (backend deps)" composer_audit_gate
    run_gate "npm audit (production deps)"   npm_audit_gate
fi

# Opt-in, never part of `all`. These assert the CLAUDE.md "Performance Targets"
# wall-clock budgets, and they run against SQLite rather than MariaDB, so they are
# a regression guard rather than a production benchmark — timing-sensitive enough
# that a loaded machine can redden them without a code change. They stay out of the
# blocking sweep for that reason, but they are reachable by name now: audit finding
# F-6 was "ResponseTimeTest is not wired into any suite", and running it exactly
# once by hand closed the measurement without closing the hole.
#
# Native only. This once delegated unconditionally to a Docker container, so
# `gates.sh performance` was unrunnable on every CI runner and on any machine
# with Docker stopped — the same defect that left PHPStan unable to pass in CI
# for fifty runs, and why BASELINE §13e read "no performance baseline exists".
performance_gate() {
    if ! have_php; then
        no_php_msg
        return 1
    fi

    (cd "$API_DIR" && php -d memory_limit=-1 vendor/bin/pest tests/Performance)
}

if [[ "$SCOPE" == "performance" ]]; then
    run_gate "Pest (performance budgets)" performance_gate
fi

# Opt-in, never part of `all`, and for a reason the other opt-ins do not share:
# it needs a PHP *extension*. `all` has to stay runnable on a fresh clone, and a
# stock PHP has neither PCOV nor Xdebug.
#
# It REFUSES rather than reporting 0%. That is the whole point of the check
# below. php-code-coverage dropped the PHPDBG driver in v10 and this project is
# on 11.x, so with no driver loaded the run does not error in any obvious way --
# docs/audit/BASELINE.md 12e records the twenty minutes that costs, because Pest
# reports `Coverage not found in path: .../coverage.php`, which reads like a Pest
# bug and is not one. A coverage gate that answers "0%" when the instrument is
# missing is worse than one that does not run: it is the same class of green lie
# this repository keeps finding.
#
# --min=85, set 2026-09-23 against a measured baseline of 86.7%.
#
# There was deliberately no threshold when this gate was added: the number did
# not exist, and picking a floor before measuring one would have been inventing
# it. 86.7% was then measured twice -- on the PR and again on main -- so the
# floor rests on a reading rather than on a preference.
#
# 85 leaves 1.7 points of headroom. That is a ratchet against regression, not a
# target: it fails when coverage DROPS, and says nothing about whether 86.7% is
# enough. Raising it is a decision for whoever has a reason, and the honest way
# to raise it is to measure again first.
#
# It still prints what it measured, like `performance` does, so the output stays
# a baseline to compare against and not merely a pass/fail.
coverage_gate() {
    if ! have_php; then
        no_php_msg
        return 1
    fi

    if ! php -r 'exit(extension_loaded("pcov") || extension_loaded("xdebug") ? 0 : 1);'; then
        printf '\033[31mNo coverage driver loaded.\033[0m\n'
        printf 'phpunit/php-code-coverage 11.x ships exactly two drivers, PCOV and\n'
        printf 'Xdebug. phpdbg is NOT a third one -- the driver was removed in v10, and\n'
        printf 'the failure it produces names Pest rather than the missing extension.\n'
        printf 'See docs/audit/BASELINE.md 12e.\n\n'
        printf 'Install one:  pecl install pcov     (fast, coverage only)\n'
        printf '              pecl install xdebug   (slower, loaded into every run)\n'
        return 1
    fi

    # phpunit.xml already declares <source><include>app</include></source>, so
    # the report covers application code and not vendor/.
    (cd "$API_DIR" && php -d memory_limit=-1 vendor/bin/pest --coverage --min=85)
}

if [[ "$SCOPE" == "coverage" ]]; then
    run_gate "Pest (backend coverage)" coverage_gate
fi

# Opt-in, never part of `all`, for the same reason as `mysql`: it needs a built
# app on a running server, and `all` has to stay runnable on a fresh clone. The
# public pages are the ones this measures — they are the only ones Lighthouse can
# reach without a session, which the config's own header explains at length.
if [[ "$SCOPE" == "lighthouse" ]]; then
    run_gate "Lighthouse CI (public pages)" lighthouse_gate
fi

# Playwright over a stack that is already running: `php artisan serve` plus
# `npm run dev`, the shared-hosting rehearsal, or anything else at BASE_URL.
# Opt-in for the same reason as `mysql` and `lighthouse`: it needs servers, and
# `all` has to stay runnable on a fresh clone.
#
# E2E_REQUIRE_SUPER_ADMIN=1 makes global-setup fail when it cannot sign the super
# admin in. Without it the admin specs SKIP, which is right for a person reading
# the warning and wrong for CI, where a skip is a pass nobody reads.
e2e_gate() {
    (
        cd "$WEB_DIR" || return 1

        local base
        base="${BASE_URL:-http://demo.localhost:3000}"

        # *.localhost is loopback by RFC 6761, and browsers and curl treat it so,
        # but Node on Windows cannot resolve it (getaddrinfo ENOTFOUND). Connect
        # to 127.0.0.1 and send the real Host instead, so the probe does not
        # report "nothing serving" for a stack that is up.
        if ! node -e '
            const { get } = require("http");
            const u = new URL(process.argv[1]);
            const loop = u.hostname === "localhost" || u.hostname.endsWith(".localhost");
            const req = get({
                host: loop ? "127.0.0.1" : u.hostname,
                port: u.port || 80,
                path: u.pathname,
                headers: { Host: u.host },
            }, (res) => process.exit(res.statusCode < 500 ? 0 : 1));
            req.on("error", () => process.exit(1));
            req.setTimeout(5000, () => process.exit(1));
        ' "$base/login"; then
            printf '[31mNothing serving at %s.[0m
' "$base"
            printf 'The E2E suite drives a running stack, so this gate refuses to pass
'
            printf 'without one:

'
            printf '  (cd api && php artisan serve) & (cd src && npm run dev)

'
            printf 'Override the origin with BASE_URL (and API_URL). Check what answers on
'
            printf 'the port first: a leftover container can hold :3000 with older code.
'
            return 1
        fi

        # The functional suite. Two groups are left out, on evidence from the
        # first full local run (2026-09-30, 339 tests):
        #  - "UX audit" sweeps every page x theme x breakpoint and fails on any
        #    console line. Under `next dev` it trips on dev-server chunk and font
        #    requests aborted mid-navigation, so it measures the dev server as
        #    much as the app. Run it deliberately: npm run test:e2e:ux.
        #  - "PWA & Offline" needs the service worker's production precache,
        #    which `next dev` does not provide reliably; it flipped between one
        #    and three failures on identical code.
        # E2E_ALL=1 runs everything.
        if [[ -n "${E2E_ALL:-}" ]]; then
            npx playwright test --project=chromium-desktop
        else
            npx playwright test --project=chromium-desktop --grep-invert "UX audit|PWA & Offline"
        fi
    )
}

if [[ "$SCOPE" == "e2e" ]]; then
    run_gate "Playwright (E2E, desktop Chromium)" e2e_gate
fi

# The attendance-to-payslip journeys (src/e2e/attendance-payroll): punches by
# several methods, driven through the real stack and read back from the API.
# A scope of its own because it blocks a merge on its own account (required on
# `main` since 2026-11-23), and because it signs in to organisations of its own.
#
# It seeds those organisations first (E2eAttendanceSeeder, local and testing
# only), into whichever database DB_* names, so every run starts with nobody
# checked in. That must be the database the running API reads: export DB_* to
# match, or set E2E_SKIP_SEED=1 and seed it yourself.
#
# E2E_ORIGIN is the address pattern, `{tenant}` standing for the organisation.
e2e_attendance_gate() {
    if ! have_php; then
        no_php_msg
        return 1
    fi

    local pattern probe
    pattern="${E2E_ORIGIN:-http://\{tenant\}.localhost:3000}"
    probe="${pattern//\{tenant\}/e2e-att}"

    if ! node -e '
        const { get } = require("http");
        const u = new URL(process.argv[1]);
        const loop = u.hostname === "localhost" || u.hostname.endsWith(".localhost");
        const req = get({
            host: loop ? "127.0.0.1" : u.hostname,
            port: u.port || 80,
            path: u.pathname,
            headers: { Host: u.host },
        }, (res) => process.exit(res.statusCode < 500 ? 0 : 1));
        req.on("error", () => process.exit(1));
        req.setTimeout(5000, () => process.exit(1));
    ' "$probe/login"; then
        printf '\033[31mNothing serving at %s.\033[0m\n' "$probe"
        printf 'These journeys drive a running stack, so this gate refuses to pass\n'
        printf 'without one:\n\n'
        printf '  (cd api && php artisan serve) & (cd src && npm run dev)\n\n'
        printf 'Override the address pattern with E2E_ORIGIN, e.g.\n'
        printf '  E2E_ORIGIN="http://{tenant}.localhost:3230"\n'
        return 1
    fi

    if [[ -z "${E2E_SKIP_SEED:-}" ]]; then
        (cd "$API_DIR" && php artisan db:seed --class=E2eAttendanceSeeder --force) || return 1
    fi

    (cd "$WEB_DIR" && E2E_ORIGIN="$pattern" npx playwright test -c playwright.attendance.config.ts)
}

if [[ "$SCOPE" == "e2e-attendance" ]]; then
    run_gate "Playwright (attendance to payslip)" e2e_attendance_gate
fi

printf '\n\033[1m━━━ summary ━━━\033[0m\n'
for gate in "${PASSED[@]:-}"; do
    [[ -n "$gate" ]] && printf '\033[32m✓\033[0m %s\n' "$gate"
done
for gate in "${FAILED[@]:-}"; do
    [[ -n "$gate" ]] && printf '\033[31m✗\033[0m %s\n' "$gate"
done

if [[ ${#FAILED[@]} -gt 0 ]]; then
    printf '\n\033[31m%d gate(s) failed.\033[0m\n' "${#FAILED[@]}"

    # Name the failed gates as GitHub Actions annotations, not just in stdout.
    #
    # This is not decoration. A workflow job's log is readable only by someone
    # signed in with access, and on 2026-09-16 that made a Frontend failure
    # undiagnosable from outside: the job said "Process completed with exit
    # code 1" and nothing else, while the step that failed — one of five run by
    # this script — stayed inside a log nobody could open. Four hypotheses were
    # tested locally and all four were wrong; see docs/audit/BASELINE.md §12d.
    #
    # Annotations are visible on the run page without signing in. Emitting one
    # per failed gate turns "the Frontend job failed" into "ESLint failed",
    # which is the difference between guessing and knowing.
    #
    # Deliberately only the gate *names*, which this script already knows. The
    # workflow still calls `gates.sh` rather than restating the gate list, so
    # the two cannot drift — the same reason .github/workflows/gates.yml gives
    # in its own header.
    if [[ -n "${GITHUB_ACTIONS:-}" ]]; then
        # The failure text goes in the annotation itself, not only the job
        # summary. Run #62 wrote a summary and nothing rendered on the run page,
        # while the annotations from the same run rendered fine — so annotations
        # are the channel that is actually known to work for a signed-out reader.
        # The summary block below is kept as well; it costs nothing and is
        # pleasanter to read when it does show up.
        #
        # Actions requires newlines in an annotation to be escaped as %0A, and a
        # literal % as %25. Escape % first or it eats the escapes that follow.
        for gate in "${FAILED[@]:-}"; do
            [[ -z "$gate" ]] && continue

            local_capture="${GATE_OUTPUT[$gate]:-}"

            if [[ -n "$local_capture" && -f "$local_capture" ]]; then
                # The failing test NAMES first, then the tail.
                #
                # A blind tail is the wrong shape for these reporters. Run #63
                # reported "3 failed" and the 25-line tail showed one of them,
                # because Vitest prints the rendered DOM on a query failure and a
                # single dump swallowed the window. Grepping the failure lines
                # gives every failure in a few lines; the tail then adds the
                # detail for whichever one came last.
                printf '::error title=Gate failed: %s::%s%%0A%%0A%s%%0A%%0A--- tail ---%%0A%s\n' \
                    "$gate" \
                    "$gate" \
                    "$(sed 's/\x1b\[[0-9;]*m//g' "$local_capture" \
                        | grep -aE '(FAIL|✕|×|⨯|⨉)|Tests:|Test Files' \
                        | head -n 40 \
                        | sed 's/%/%25/g' \
                        | sed ':a;N;$!ba;s/\n/%0A/g')" \
                    "$(tail -n 20 "$local_capture" \
                        | sed 's/\x1b\[[0-9;]*m//g' \
                        | sed 's/%/%25/g' \
                        | sed ':a;N;$!ba;s/\n/%0A/g')"
            else
                printf '::error title=Gate failed::%s\n' "$gate"
            fi
        done

        # And the actual output, in the job summary — which renders on the run
        # page for anyone, signed in or not. The tail rather than the whole
        # thing: a Pest or Vitest run is tens of thousands of lines and the
        # failures are at the end, where both reporters print their summary.
        if [[ -n "${GITHUB_STEP_SUMMARY:-}" ]]; then
            {
                printf '## Failed gates\n\n'
                for gate in "${FAILED[@]:-}"; do
                    [[ -z "$gate" ]] && continue
                    printf '### %s\n\n' "$gate"
                    local_capture="${GATE_OUTPUT[$gate]:-}"
                    if [[ -n "$local_capture" && -f "$local_capture" ]]; then
                        printf '```\n'
                        # Strip ANSI so the summary renders as text rather than
                        # escape soup.
                        tail -n 60 "$local_capture" | sed 's/\x1b\[[0-9;]*m//g'
                        printf '```\n\n'
                    else
                        printf '_No output captured._\n\n'
                    fi
                done
            } >> "$GITHUB_STEP_SUMMARY"
        fi
    fi

    exit 1
fi

printf '\n\033[32mAll gates passed.\033[0m\n'
