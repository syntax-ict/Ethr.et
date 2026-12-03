<?php

declare(strict_types=1);

namespace Tests\Support;

use Pest\Mutate\Event\Events\Test\Outcome\Tested;
use Pest\Mutate\Event\Events\Test\Outcome\TestedSubscriber;
use Pest\Mutate\Event\Events\Test\Outcome\Timeout;
use Pest\Mutate\Event\Events\Test\Outcome\TimeoutSubscriber;
use Pest\Mutate\Event\Events\Test\Outcome\Untested;
use Pest\Mutate\Event\Events\Test\Outcome\UntestedSubscriber;
use Pest\Mutate\Event\Events\TestSuite\StartMutationGeneration;
use Pest\Mutate\Event\Events\TestSuite\StartMutationGenerationSubscriber;
use Pest\Mutate\Event\Facade;
use Pest\Mutate\MutationTest;
use Pest\Mutate\Plugins\Mutate;
use Pest\Mutate\Repositories\TelemetryRepository;
use Pest\Support\Container;
use Pest\Support\Coverage;
use ReflectionProperty;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Report\PHP as PhpReport;
use Symfony\Component\Process\Process;

/**
 * Gives pest-plugin-mutate a longer per-mutant time limit and names every mutant
 * it gives up on, without touching vendor. The plugin stops a mutant's tests after
 * 1.2 x the initial run, and counts a stopped mutant as caught. The initial run is
 * serial and the mutants run several at a time, so a survivor with many covering
 * tests ran past that limit and was recorded as caught. Inert unless
 * MUTATION_TIMEOUT_FACTOR is a number of at least 1 (scripts/gates.sh sets it); 1
 * keeps the plugin's limit and only writes the results file.
 * docs/audit/BASELINE.md section 25cx.
 *
 * Two further jobs, both about a mutant that is called survived without one test
 * having run. For each mutant the plugin builds one --filter regular expression with
 * an alternative per test that covered the mutated line. On a line covered by several
 * hundred tests the expression passes about 35 KB, PCRE refuses to compile it,
 * PHPUnit ignores the failure (@preg_match), Pest finds no test, exits 0, and the
 * plugin records the mutant as untested. Mutants killed by hand were listed untested
 * this way.
 *  1. Before mutants are generated, every line covered by more than
 *     COLLAPSE_THRESHOLD tests is rewritten in the coverage report to one entry per
 *     test class ("Class::"), which the plugin turns into the filter "Class::(.*)".
 *     That matches a superset of the covering tests, so a failure it finds is still a
 *     real detection, and a run is never longer than the whole suite. No class is
 *     dropped. MUTATION_FILTER_CLASSES=0 turns this off so the old behaviour can be
 *     measured; unset or 1 leaves it on.
 *  2. The results file marks an untested mutant whose process printed "No tests found"
 *     with a trailing no-tests-ran, and a tested mutant whose command never started
 *     with a tested-without-running line. These change no result; they make the
 *     failure visible.
 *
 * The plugin's classes are extended only inside register(), as anonymous classes, so
 * this file loads on a checkout without the plugin.
 */
final class MutationTelemetry
{
    /** A line covered by more tests than this is collapsed to class level. */
    public const COLLAPSE_THRESHOLD = 50;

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

        if (getenv('MUTATION_FILTER_CLASSES') !== '0') {
            Facade::instance()->registerSubscriber(new class($log) implements StartMutationGenerationSubscriber
            {
                public function __construct(private readonly string $log) {}

                public function notify(StartMutationGeneration $event): void
                {
                    MutationTelemetry::collapseCoverageReport($this->log);
                }
            });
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
                MutationTelemetry::append($this->log, 'untested', $event->test, MutationTelemetry::noTestsRan($event->test));
            }
        });
        Facade::instance()->registerSubscriber(new class($log) implements TestedSubscriber
        {
            public function __construct(private readonly string $log) {}

            public function notify(Tested $event): void
            {
                MutationTelemetry::noteNotStarted($this->log, $event->test);
            }
        });
    }

    /**
     * Replaces the test list of every line with more than $threshold entries by one
     * "Class::" entry per distinct class, in order of first appearance. Lines with
     * $threshold tests or fewer, and lines with none, are returned unchanged.
     *
     * @param  array<int, array<int, string>|null>  $lineCoverage
     * @return array<int, array<int, string>|null>
     */
    public static function collapseLineCoverage(array $lineCoverage, int $threshold): array
    {
        foreach ($lineCoverage as $line => $tests) {
            if (! is_array($tests) || count($tests) <= $threshold) {
                continue;
            }
            $classes = [];
            foreach ($tests as $id) {
                $classes[explode('::', (string) $id, 2)[0].'::'] = true;
            }
            $lineCoverage[$line] = array_keys($classes);
        }

        return $lineCoverage;
    }

    /**
     * Rewrites the coverage report the plugin reads next, and writes one "collapsed"
     * line to the results file.
     */
    public static function collapseCoverageReport(string $log): void
    {
        if (! Coverage::isAvailable() || ! file_exists($path = Coverage::getPath())) {
            return;
        }

        /** @var CodeCoverage $coverage */
        $coverage = require $path;
        $data = $coverage->getData();
        $files = $data->lineCoverage();

        $lines = 0;
        $before = 0;
        $after = 0;
        $classes = 0;
        foreach ($files as $file => $perLine) {
            $collapsed = self::collapseLineCoverage($perLine, self::COLLAPSE_THRESHOLD);
            foreach ($collapsed as $line => $tests) {
                if ($tests !== $perLine[$line]) {
                    $lines++;
                    $before += count($perLine[$line] ?? []);
                    $classes += count($tests ?? []);
                }
            }
            $files[$file] = $collapsed;
        }
        $after = $classes;

        if ($lines > 0) {
            $data->setLineCoverage($files);
            $coverage->setData($data);
            (new PhpReport)->process($coverage, $path);
        }

        file_put_contents($log, sprintf("collapsed %d lines, %d test ids into %d classes\n", $lines, $before, $after), FILE_APPEND | LOCK_EX);
    }

    public static function noTestsRan(MutationTest $test): bool
    {
        $process = self::processOf($test);

        return $process !== null && str_contains($process->getOutput().$process->getErrorOutput(), 'No tests found');
    }

    public static function noteNotStarted(string $log, MutationTest $test): void
    {
        $process = self::processOf($test);
        if ($process === null) {
            return;
        }
        $code = $process->getExitCode();
        $text = $process->getOutput().$process->getErrorOutput();
        $notStarted = in_array($code, [126, 127], true)
            || str_contains($text, 'Argument list too long')
            || str_contains($text, 'is not recognized as an internal or external command');
        if (! $notStarted) {
            return;
        }

        file_put_contents($log, sprintf(
            "tested-without-running %s %s:%d %s exit %s\n",
            $test->getId(),
            self::relativeFile($test),
            $test->mutation->startLine,
            basename(str_replace('\\', '/', $test->mutation->mutator)),
            (string) $code,
        ), FILE_APPEND | LOCK_EX);
    }

    public static function append(string $log, string $kind, MutationTest $test, bool $noTestsRan = false): void
    {
        $start = (new ReflectionProperty(MutationTest::class, 'start'))->getValue($test);
        $duration = is_float($start) ? microtime(true) - $start : 0.0;

        $initial = Container::getInstance()->get(TelemetryRepository::class)->getInitialTestSuiteDuration(); // @phpstan-ignore-line
        $limit = (int) ($initial + max(5, $initial * 0.2));

        $mutator = basename(str_replace('\\', '/', $test->mutation->mutator));

        file_put_contents($log, sprintf(
            "%s %s %s:%d %s %.1fs limit %ds%s\n",
            $kind,
            $test->getId(),
            self::relativeFile($test),
            $test->mutation->startLine,
            $mutator,
            $duration,
            $limit,
            $noTestsRan ? ' no-tests-ran' : '',
        ), FILE_APPEND | LOCK_EX);
    }

    private static function processOf(MutationTest $test): ?Process
    {
        $property = new ReflectionProperty(MutationTest::class, 'process');

        return $property->isInitialized($test) ? $property->getValue($test) : null;
    }

    private static function relativeFile(MutationTest $test): string
    {
        $file = str_replace('\\', '/', $test->mutation->file->getRealPath());
        $root = str_replace('\\', '/', (string) getcwd()).'/';

        return str_starts_with($file, $root) ? substr($file, strlen($root)) : $file;
    }
}
