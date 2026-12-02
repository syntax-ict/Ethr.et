<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\Employee;
use App\Models\PayrollRule;
use App\Support\Cents;
use Illuminate\Database\Eloquent\Collection;

/**
 * Resolves tenant-configured allowance rules into concrete per-employee
 * amounts. All arithmetic is in integer cents — percentage allowances are
 * rounded (half up) to the nearest cent.
 */
final class AllowanceService
{
    /** @var array<int, Collection<int, PayrollRule>> */
    private array $rulesByTenant = [];

    /**
     * Compute the active allowances for an employee against a basic salary.
     *
     * Percentage allowances are computed on the (already prorated) basic so
     * they scale with mid-period proration. Fixed allowances are monthly
     * amounts paid for the days of the period the person was employed,
     * $employedDays of $periodDays, as basic is (owner decision 2026-11-04;
     * a hire on the 25th was paid a whole month's transport). Unpaid leave
     * does not reduce them. Non-positive amounts are skipped.
     *
     * Under `daily_rate`, in a period that holds Pagume days, a fixed
     * allowance follows the basic's Pagume rule first (PYR-ALW-07, ruled by the
     * owner through the development session on 2026-12-01; no accountant has
     * signed): its Pagume days at monthly amount x 12 / 365 each, its other
     * days at the monthly amount over the period's days, then the proration
     * above on that figure. `$pagumeDays` is the period's Pagume days and
     * `$pagumeDailyRate` says the organisation pays Pagume by the day.
     *
     * @return array{
     *   items: list<array{name: string, type: string, amount_cents: int, taxable: bool}>,
     *   total_cents: int,
     *   taxable_cents: int,
     *   non_taxable_cents: int,
     * }
     */
    public function resolve(Employee $employee, int $basicSalaryCents, int $employedDays = 1, int $periodDays = 1, int $pagumeDays = 0, bool $pagumeDailyRate = false): array
    {
        // The organisation's allowance rules, read once per instance (one
        // payroll job): a run of 500 read them 500 times (A-Z review I).
        $rules = $this->rulesByTenant[$employee->tenant_id] ??= PayrollRule::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $employee->tenant_id)
            ->where('category', 'allowance')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $items = [];
        $total = 0;
        $taxable = 0;
        $nonTaxable = 0;

        foreach ($rules as $rule) {
            $amount = $this->amountFor($rule, $basicSalaryCents);
            if ($rule->type !== 'percentage' && $pagumeDailyRate && $pagumeDays > 0) {
                $otherDays = $periodDays - $pagumeDays;
                $amount = Cents::mulDiv($amount * 12, $pagumeDays, 365)
                    + ($otherDays > 0 ? Cents::mulDiv($amount, $otherDays, $periodDays) : 0);
            }
            if ($rule->type !== 'percentage' && $employedDays < $periodDays) {
                $amount = Cents::mulDiv($amount, max(0, $employedDays), $periodDays);
            }
            if ($amount <= 0) {
                continue;
            }

            $isTaxable = (bool) $rule->is_taxable;

            $items[] = [
                'name' => (string) $rule->name,
                'type' => (string) $rule->type,
                'amount_cents' => $amount,
                'taxable' => $isTaxable,
            ];

            $total += $amount;
            if ($isTaxable) {
                $taxable += $amount;
            } else {
                $nonTaxable += $amount;
            }
        }

        return [
            'items' => $items,
            'total_cents' => $total,
            'taxable_cents' => $taxable,
            'non_taxable_cents' => $nonTaxable,
        ];
    }

    private function amountFor(PayrollRule $rule, int $basicSalaryCents): int
    {
        $formula = is_array($rule->formula) ? $rule->formula : [];

        return match ($rule->type) {
            'percentage' => Cents::percentOf($basicSalaryCents, is_numeric($formula['percent'] ?? null) ? $formula['percent'] : 0),
            default => (int) ($formula['amount_cents'] ?? 0), // 'fixed'
        };
    }
}
