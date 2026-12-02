<?php

declare(strict_types=1);

namespace Tests\Support;

use Pest\Mutate\Event\Events\Test\Outcome\Timeout;
use Pest\Mutate\Event\Events\Test\Outcome\TimeoutSubscriber;
use Pest\Mutate\Event\Events\Test\Outcome\Untested;
use Pest\Mutate\Event\Events\Test\Outcome\UntestedSubscriber;
use Pest\Mutate\Event\Facade;
use Pest\Mutate\MutationTest;
use Pest\Mutate\Plugins\Mutate;
use Pest\Mutate\Repositories\TelemetryRepository;
use Pest\Support\Container;
use ReflectionProperty;

/**
 * Gives pest-plugin-mutate a longer per-mutant time limit and names every mutant
 * it gives up on, without touching vendor. The plugin stops a mutant's tests after
 * 1.2 x the initial run, and counts a stopped mutant as caught. The initial run is
 * serial and the mutants run several at a time, so a survivor with many covering
 * tests ran past that limit and was recorded as caught. Inert unless
 * MUTATION_TIMEOUT_FACTOR is a number of at least 1 (scripts/gates.sh sets it); 1
 * keeps the plugin's limit and only writes the results file.
 * docs/audit/BASELINE.md section 25cu.
 *
 * The plugin's classes are extended only inside register(), as anonymous classes, so
 * this file loads on a checkout without the plugin.
 */
final class MutationTelemetry
{
    public static function register(): void
    {
        $factor = getenv('MUTATION_TIMEOUT_FACTOR');
        if ($factor === false || ! is_numeric($factor) || (float) $factor < 1) {
            return;
        }
        if (! class_exists(TelemetryRepository::class) || getenv(Mutate::ENV_MUTATION_TESTING) !== false) {
            return;
        }

        // A factor of exactly 1 keeps the plugin's own limit but still writes the results file.
        if ((float) $factor > 1) {
            Container::getInstance()->add(TelemetryRepository::class, new class((float) $factor) extends TelemetryRepository
            {
                public function __construct(private readonly float $factor) {}

                public function getInitialTestSuiteDuration(): float
                {
                    return parent::getInitialTestSuiteDuration() * $this->factor;
                }
            });
        }

        $log = getenv('MUTATION_RESULT_LOG');
        if ($log === false || $log === '') {
            return;
        }

        Facade::instance()->registerSubscriber(new class($log) implements TimeoutSubscriber
        {
            public function __construct(private readonly string $log) {}

            public function notify(Timeout $event): void
            {
                MutationTelemetry::append($this->log, 'timeout', $event->test);
            }
        });
        Facade::instance()->registerSubscriber(new class($log) implements UntestedSubscriber
        {
            public function __construct(private readonly string $log) {}

            public function notify(Untested $event): void
            {
                MutationTelemetry::append($this->log, 'untested', $event->test);
            }
        });
    }

    public static function append(string $log, string $kind, MutationTest $test): void
    {
        $start = (new ReflectionProperty(MutationTest::class, 'start'))->getValue($test);
        $duration = is_float($start) ? microtime(true) - $start : 0.0;

        $initial = Container::getInstance()->get(TelemetryRepository::class)->getInitialTestSuiteDuration(); // @phpstan-ignore-line
        $limit = (int) ($initial + max(5, $initial * 0.2));

        $file = str_replace('\\', '/', $test->mutation->file->getRealPath());
        $root = str_replace('\\', '/', (string) getcwd()).'/';
        if (str_starts_with($file, $root)) {
            $file = substr($file, strlen($root));
        }
        $mutator = basename(str_replace('\\', '/', $test->mutation->mutator));

        file_put_contents($log, sprintf(
            "%s %s %s:%d %s %.1fs limit %ds\n",
            $kind,
            $test->getId(),
            $file,
            $test->mutation->startLine,
            $mutator,
            $duration,
            $limit,
        ), FILE_APPEND | LOCK_EX);
    }
}
