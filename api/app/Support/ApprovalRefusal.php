<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\JsonResponse;

/**
 * Why a decision on a pending request was refused after authorisation passed.
 *
 * The single-item endpoints render it as a problem+json response; the batch
 * approval endpoint renders the same refusal as one failed item. Both read it
 * from the same decision service, so the two paths cannot disagree about when
 * a decision is allowed.
 */
final readonly class ApprovalRefusal
{
    public function __construct(
        public int $status,
        public string $type,
        public string $title,
        public string $detail,
    ) {}

    public static function notPending(string $detail): self
    {
        return new self(422, 'https://ethr.et/errors/invalid-state', 'Invalid State', $detail);
    }

    public static function selfApproval(string $detail): self
    {
        return new self(403, 'https://ethr.et/errors/self-approval', 'Self-Approval Forbidden', $detail);
    }

    /** Authorised for the request, but its current step belongs to someone else. */
    public static function notCurrentApprover(string $detail): self
    {
        return new self(403, 'https://ethr.et/errors/not-current-approver', 'Not the Current Approver', $detail);
    }

    /** Authorised for the request, but this decision needs a permission the approver lacks. */
    public static function missingPermission(string $detail): self
    {
        return new self(403, 'https://ethr.et/errors/forbidden', 'Forbidden', $detail);
    }

    public static function payrollPeriodClosed(string $detail): self
    {
        return new self(422, 'https://ethr.et/errors/payroll-period-closed', 'Payroll period closed', $detail);
    }

    /** A lateness decision that would take the day's deductions past the day's missed minutes. */
    public static function latenessAboveDay(string $detail): self
    {
        return new self(422, 'https://ethr.et/errors/lateness-above-day', 'Lateness above the day', $detail);
    }

    /** Another decision for the same person and work date is being approved at this moment. */
    public static function latenessDayBusy(string $detail): self
    {
        return new self(409, 'https://ethr.et/errors/lateness-day-busy', 'Another decision for this day is being approved', $detail);
    }

    public static function sickSpansProbation(string $detail): self
    {
        return new self(422, 'https://ethr.et/errors/sick-spans-probation', 'Sick leave spans probation', $detail);
    }

    public function toResponse(): JsonResponse
    {
        return response()->json([
            'type' => $this->type,
            'title' => $this->title,
            'status' => $this->status,
            'detail' => $this->detail,
        ], $this->status)->header('Content-Type', 'application/problem+json');
    }
}
