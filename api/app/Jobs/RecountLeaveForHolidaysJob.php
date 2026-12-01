<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Tenant;
use App\Services\CurrentTenant;
use App\Services\Leave\LeaveHolidayRecount;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Counts again the leave requests of one year after HR's "detect holidays"
 * created rows for it (LVR-DAYS-10). The monthly roll-forward does the same
 * from inside HolidayService::rollForward(); this is the other way rows for a
 * year appear, kept off the request that created them.
 *
 * The tenant travels in the payload, as a required `int`, and this job sets the
 * tenant context itself: a worker resolves none, and `CurrentTenant` is flushed
 * between jobs.
 */
class RecountLeaveForHolidaysJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(
        private readonly int $tenantId,
        private readonly int $year,
    ) {}

    public function handle(CurrentTenant $currentTenant, LeaveHolidayRecount $recount): void
    {
        $tenant = Tenant::find($this->tenantId);
        if (! $tenant) {
            return;
        }

        $currentTenant->set($tenant);

        $summary = $recount->forYear($this->tenantId, $this->year);

        Log::info('RecountLeaveForHolidays: complete', [
            'tenant_id' => $this->tenantId,
            'year' => $this->year,
            'changed' => count($summary['changed']),
            'skipped' => count($summary['skipped']),
            'started' => count($summary['started']),
        ]);
    }

    public function failed(Throwable $exception): void
    {
        // Safe to leave: a request not recounted keeps its marker, and it is counted when HR
        // presses Detect holidays for the year again (the monthly run does it for next year).
        Log::error('RecountLeaveForHolidaysJob failed', [
            'tenant_id' => $this->tenantId,
            'year' => $this->year,
            'error' => $exception->getMessage(),
        ]);
    }
}
