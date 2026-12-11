<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\Test\Errored;
use PHPUnit\Event\Test\ErroredSubscriber;
use PHPUnit\Event\Test\Failed;
use PHPUnit\Event\Test\FailedSubscriber;
use PHPUnit\Event\Test\MarkedIncomplete;
use PHPUnit\Event\Test\MarkedIncompleteSubscriber;
use PHPUnit\Event\Test\Passed;
use PHPUnit\Event\Test\PassedSubscriber;
use PHPUnit\Event\Test\Skipped;
use PHPUnit\Event\Test\SkippedSubscriber;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;

/**
 * Streams Collision-style live test progress (class headers + checkmarks)
 * instead of PHPUnit's default dot progress output.
 */
final class PrettyPrinterExtension implements Extension
{
    public function bootstrap(
        Configuration $configuration,
        Facade $facade,
        ParameterCollection $parameters,
    ): void {
        if ($configuration->noOutput() || $configuration->noProgress()) {
            return;
        }

        $facade->replaceProgressOutput();

        $printer = new class($configuration->colors()) {
            private bool $colors;
            private ?string $currentClass = null;

            public function __construct(bool $colors)
            {
                $this->colors = $colors;
            }

            public function writeResult(TestMethod $test, string $status): void
            {
                $className = $test->className();
                if ($this->currentClass !== $className) {
                    $this->currentClass = $className;
                    $this->writeClassHeader($className);
                }

                $label = $this->formatTestName($test);

                switch ($status) {
                    case 'pass':
                        $icon = $this->color('✓', '32');
                        $text = $this->color($label, '2');
                        break;
                    case 'fail':
                        $icon = $this->color('✗', '31;1');
                        $text = $this->color($label, '31');
                        break;
                    case 'error':
                        $icon = $this->color('⨯', '31;1');
                        $text = $this->color($label, '31');
                        break;
                    default:
                        $icon = $this->color('-', '33');
                        $text = $this->color($label, '33');
                        break;
                }

                fwrite(STDOUT, "  {$icon} {$text}\n");
            }

            private function writeClassHeader(string $className): void
            {
                $badge = $this->color(' RUN ', '42;30;1');
                $name = $this->color($className, '1');
                fwrite(STDOUT, "\n{$badge} {$name}\n");
            }

            private function formatTestName(TestMethod $test): string
            {
                $name = $test->name();
                $name = preg_replace('/^test_?/', '', $name) ?? $name;
                $name = str_replace('_', ' ', $name);
                $name = preg_replace('/(?<!^)([A-Z])/', ' $1', $name) ?? $name;
                $name = strtolower(trim(preg_replace('/\s+/', ' ', $name) ?? $name));

                if ($test->testData()->hasDataFromDataProvider()) {
                    $dataSet = $test->testData()->dataFromDataProvider()->dataSetName();
                    $name .= " ({$dataSet})";
                }

                return $name;
            }

            private function color(string $text, string $code): string
            {
                return $this->colors ? "\033[{$code}m{$text}\033[0m" : $text;
            }
        };

        $facade->registerSubscribers(
            new class($printer) implements PassedSubscriber {
                public function __construct(private object $printer) {}
                public function notify(Passed $event): void
                {
                    if ($event->test() instanceof TestMethod) {
                        $this->printer->writeResult($event->test(), 'pass');
                    }
                }
            },
            new class($printer) implements FailedSubscriber {
                public function __construct(private object $printer) {}
                public function notify(Failed $event): void
                {
                    if ($event->test() instanceof TestMethod) {
                        $this->printer->writeResult($event->test(), 'fail');
                    }
                }
            },
            new class($printer) implements ErroredSubscriber {
                public function __construct(private object $printer) {}
                public function notify(Errored $event): void
                {
                    if ($event->test() instanceof TestMethod) {
                        $this->printer->writeResult($event->test(), 'error');
                    }
                }
            },
            new class($printer) implements SkippedSubscriber {
                public function __construct(private object $printer) {}
                public function notify(Skipped $event): void
                {
                    if ($event->test() instanceof TestMethod) {
                        $this->printer->writeResult($event->test(), 'skip');
                    }
                }
            },
            new class($printer) implements MarkedIncompleteSubscriber {
                public function __construct(private object $printer) {}
                public function notify(MarkedIncomplete $event): void
                {
                    if ($event->test() instanceof TestMethod) {
                        $this->printer->writeResult($event->test(), 'skip');
                    }
                }
            },
        );
    }
}
