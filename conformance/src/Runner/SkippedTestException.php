<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\Runner;

use RuntimeException;

/**
 * Thrown by a test that cannot run against the suite under test (for example
 * a feature the local suite does not serve). The runner reports it as skipped
 * rather than as a failure.
 */
class SkippedTestException extends RuntimeException {}
