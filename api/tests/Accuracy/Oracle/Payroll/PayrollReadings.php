<?php

declare(strict_types=1);

namespace Tests\Accuracy\Oracle\Payroll;

/** The alternative readings of the register's Waiting-for-a-decision list. */
final class PayrollReadings
{
    /** @param array<string, mixed> $flags */
    public function __construct(private readonly array $flags = []) {}

    /** @return list<array{0: string, 1: self}> */
    public static function alternatives(): array
    {
        return [
            ['PYR-PRO-05', new self(['termination_before_start_pays_nothing' => true])],
            ['PYR-PEN-11', new self(['p9_kind_exempt' => true])],
            ['PYR-PEN-14', new self(['domestic_worker_exempt' => true])],
        ];
    }

    public function flag(string $name): mixed
    {
        return $this->flags[$name] ?? false;
    }
}
