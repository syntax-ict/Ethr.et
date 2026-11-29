<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\PayrollRun;

/**
 * What one call to PayrollEngine::computeEntries() did to a run.
 *
 * `completedHere` is true only for the call that flipped the run from
 * `processing` to `completed`. Two callers can reach the end of the same run;
 * exactly one of them is told it finished it, and only that one announces it.
 */
final readonly class PayrollEntriesResult
{
    public function __construct(
        public PayrollRun $run,
        public bool $completedHere = false,
    ) {}
}
