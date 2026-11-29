<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Events\PayrollProcessed;
use App\Events\PayrollRunFailed;
use App\Models\AuditLog;
use App\Models\PayrollEntry;
use App\Models\PayrollRun;
use App\Models\Tenant;
use App\Services\CurrentTenant;
use App\Services\Payroll\PayrollEngine;
use App\Support\RequestBudget;
use App\Traits\DispatchesWebhooks;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Computes a payroll run that PayrollController reserved.
 *
 * Payroll used to run inline in the HTTP request: PayrollEngine chunks over
 * every active employee, computing tax, pension, overtime, loans, allowances and
 * cost-sharing per row, with no job wrapper and no set_time_limit.
 *
 * The project's own budget says that is already too slow. docs/CLAUDE.md:858
 * targets "payroll calculation (500 employees) < 30s" — on dedicated hardware.
 * A shared host's max_execution_time is typically 30–120s with a FastCGI read
 * timeout behind it, so the documented best case sits at or past the limit
 * before any contention. The failure mode was a 504 with the run left mid-flight
 * at status `processing` and no way to tell whether the entries were written.
 *
 * Master plan §20: request creates the job and returns a status ID, cron worker
 * processes it, client polls. §20 also says preserve idempotency, calculation
 * logs, auditability and retry safety — which is why this wraps the engine
 * rather than reimplementing any of it.
 */
class ProcessPayrollJob implements ShouldQueue
{
    use Dispatchable, DispatchesWebhooks, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * One attempt, deliberately.
     *
     * Idempotency (convention 10) protects against a *client* replaying the
     * request: PayrollEngine::begin() returns the existing run for a known key.
     * It does not protect against this job running twice on the same run, which
     * would append a second set of entries to a run that already has them.
     *
     * A failed payroll run should be inspected and re-submitted by a human, not
     * silently retried by a worker.
     */
    public int $tries = 1;

    /**
     * Longer than every other job except BackupTenantJob, because this one
     * scales with headcount.
     *
     * tests/Feature/QueueRetryAfterInvariantTest.php asserts the queue's
     * retry_after exceeds this — otherwise a run still computing at the
     * retry_after mark is re-reserved and executed a second time, which is
     * exactly the duplication $tries = 1 exists to prevent.
     */
    public int $timeout = 900;

    /**
     * `$tenantId` is required, as of the §11j drain.
     *
     * It was nullable with a default from §11g until 2026-09-23, so that jobs
     * serialized before that deploy still unserialized — `unserialize()` does
     * not run the constructor, and an absent property takes the declared
     * default instead of staying uninitialized. That window is closed: the
     * queue is drained before this deploys (`docs/DEPLOYMENT.md` → *Draining
     * the queue before an upgrade*), so no payload without a tenant id can
     * still be in flight, and a conditional predicate is not a predicate the
     * query states.
     */
    public function __construct(
        public readonly int $payrollRunId,
        public readonly int $tenantId,
    ) {}

    public function handle(PayrollEngine $engine): void
    {
        // The engine states tenant_id on its own queries, but services it
        // calls rely on the tenant scope — ShiftMatcher reading rotation rest
        // days, for one (audit N20) — and a worker resolves no tenant, so they
        // found nothing and fell back without a word. CurrentTenant is a
        // scoped binding, flushed between jobs, so this cannot leak into the
        // next one.
        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant !== null) {
            app(CurrentTenant::class)->set($tenant);
        }

        // Jobs carry no HTTP tenant context, so the global scope would resolve
        // to `whereRaw('0 = 1')` and find nothing. The predicate now comes from
        // the dispatcher rather than from the row this query is fetching: the
        // old comment said "scoped by the run's own tenant_id", but a predicate
        // read off the row you just fetched proves nothing about which row you
        // were entitled to fetch. This job computes and writes payroll, so the
        // wrong run is the most expensive mistake in the codebase.
        $run = PayrollRun::withoutGlobalScopes()
            ->where('tenant_id', $this->tenantId)
            ->find($this->payrollRunId);

        if ($run === null) {
            Log::warning('ProcessPayrollJob: run no longer exists', ['id' => $this->payrollRunId]);

            return;
        }

        if ($run->status !== 'processing') {
            // Already finished, voided, or picked up elsewhere. Re-computing
            // would append a duplicate set of entries.
            Log::info('ProcessPayrollJob: run is not processing, skipping', [
                'id' => $run->id,
                'status' => $run->status,
            ]);

            return;
        }

        $result = $engine->computeEntries($run, $this->deadline());
        $run = $result->run;

        // Out of time with people still to pay: the rest goes to a new job,
        // which skips whoever has an entry. Delayed, so the worker that ran
        // this one finds nothing waiting and ends, and the next request carries
        // on with a fresh budget. Completion is announced once, by the job
        // that finishes the run.
        if ($run->status === 'processing') {
            static::dispatch($this->payrollRunId, $this->tenantId)->delay(now()->addSeconds(5));

            return;
        }

        // Another handle of this run finished it (or it was failed or voided)
        // while this one was working. That caller announces it, not this one.
        if (! $result->completedHere) {
            Log::info('ProcessPayrollJob: run was finished by another caller, not announcing', [
                'id' => $run->id,
                'status' => $run->status,
            ]);

            return;
        }

        AuditLog::record('payroll.processed', $run, [
            'period' => $run->period_label,
            'employees' => $run->employee_count,
        ]);

        $this->webhook($run->tenant_id, 'payroll.processed', [
            'public_id' => $run->public_id,
            'period' => $run->period_label,
            'employee_count' => $run->employee_count,
        ]);

        PayrollProcessed::dispatch($run);
    }

    /**
     * The `microtime(true)` this job must stop at, or null to run to the end
     * (App\Support\RequestBudget, shared with the dry-run preview).
     */
    private function deadline(): ?float
    {
        return RequestBudget::deadline();
    }

    /**
     * Mark the run failed so the UI can say so.
     *
     * Without this a crashed run sits at `processing` forever and is
     * indistinguishable from one still working — the same ambiguity the 504 used
     * to produce, which is half the reason this job exists.
     */
    public function failed(Throwable $e): void
    {
        // This can run in a worker that never ran handle(): a job whose worker
        // was stopped is failed by the next one, after its reservation lapses.
        // The entries below are read and removed through the tenant scope, so
        // the tenant is set here as handle() sets it.
        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant !== null) {
            app(CurrentTenant::class)->set($tenant);
        }

        // Same predicate as handle(), deliberately: the two halves of a job
        // that disagree about how much to state is the shape root CLAUDE.md
        // records for DispatchWebhookJob. This one marks a run `failed`, so
        // picking the wrong row would write a wrong status into another
        // tenant's payroll.
        $run = PayrollRun::withoutGlobalScopes()
            ->where('tenant_id', $this->tenantId)
            ->find($this->payrollRunId);

        if ($run === null || $run->status !== 'processing') {
            return;
        }

        // A run that stops for good leaves no entries, as when it was one
        // transaction: a batch written before the failure is not a payslip, and
        // under a failed run it would read as one. Only a run still being
        // computed reaches here, never an approved one, whose entries the
        // database refuses to change. Through the query builder, which the
        // model's NeverDelete does not cover, and scoped to this run.
        //
        // The order is lock, check, delete, update. A batch in
        // PayrollEngine::computeEntries() locks the run row first and writes
        // entries second; taking the entries first here would meet it from the
        // other side and deadlock. Checking the status only after the lock is
        // held means a handle that completed since the read above is seen as
        // `completed` and left alone, instead of having its entries deleted and
        // its status overwritten. tenant_id is stated on the lock query.
        // Three attempts: a deadlock here would otherwise leave the run at
        // `processing` with no job left to move it, and a retry locks and
        // checks the status again.
        $marked = DB::transaction(function () use ($run): bool {
            $status = DB::table('payroll_runs')
                ->where('tenant_id', $this->tenantId)
                ->where('id', $this->payrollRunId)
                ->lockForUpdate()
                ->value('status');

            if ($status !== 'processing') {
                return false;
            }

            PayrollEntry::query()
                ->where('tenant_id', $run->tenant_id)
                ->where('payroll_run_id', $run->id)
                ->delete();

            $run->update(['status' => 'failed']);

            return true;
        }, 3);

        if (! $marked) {
            return;
        }

        Log::error('Payroll run failed', [
            'payroll_run_id' => $run->id,
            'tenant_id' => $run->tenant_id,
            'period' => $run->period_label,
            'error' => $e->getMessage(),
        ]);

        AuditLog::record('payroll.failed', $run, [
            'period' => $run->period_label,
            'error' => $e->getMessage(),
        ]);

        // Dispatched last, and only inside this block, so it fires exactly when
        // this call is the one that marked the run `failed`. The early return
        // above means a run already failed or completed does not notify twice.
        //
        // An event rather than an inline send: the admin lookup needs a
        // tenant-scope bypass, which belongs in a listener beside the other
        // three rather than in a job's failure handler, and a notification
        // transport that throws here must not cost the AuditLog written above.
        PayrollRunFailed::dispatch($run, $e->getMessage());
    }
}
