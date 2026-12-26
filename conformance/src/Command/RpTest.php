<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\Command;

use DateTimeImmutable;
use Facile\OpenIDClient\ConformanceTest\Helper\RPLogsHelper;
use Facile\OpenIDClient\ConformanceTest\Provider\PlanProvider;
use Facile\OpenIDClient\ConformanceTest\Provider\RpProfileTestsProvider;
use Facile\OpenIDClient\ConformanceTest\RpTest\RpTestInterface;
use Facile\OpenIDClient\ConformanceTest\Runner\RpTestResult;
use Facile\OpenIDClient\ConformanceTest\Runner\RpTestRunner;
use Facile\OpenIDClient\ConformanceTest\TestInfo;
use Facile\OpenIDClient\ConformanceTest\Runner\SkippedTestException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

use function array_filter;
use function fnmatch;
use function getenv;
use function str_repeat;

class RpTest extends Command
{
    public function __construct(
        private readonly RpTestRunner $testRunner,
        private readonly RpProfileTestsProvider $testsProvider,
        private readonly RPLogsHelper $logsHelper,
        private readonly ?PlanProvider $planProvider = null,
    ) {
        parent::__construct('test');
    }

    protected function configure(): void
    {
        $profiles = $this->planProvider?->getAvailableProfileSlugs() ?? $this->testsProvider->getAvailableProfiles();

        $this->setName('test')
            ->addOption('profile', 'p', InputOption::VALUE_OPTIONAL | InputOption::VALUE_IS_ARRAY, 'Profile', $profiles)
            ->addOption('test-id', 't', InputOption::VALUE_OPTIONAL | InputOption::VALUE_IS_ARRAY, 'Filter test to execute')
            ->addOption('show-implementation', 'i', InputOption::VALUE_NONE, 'Whether to show implementation')
            ->addOption('show-environment', 'e', InputOption::VALUE_NONE, 'Whether to show environment')
            ->addOption('show-remote-logs', 'l', InputOption::VALUE_NONE, 'Whether to show remote logs')
            ->addOption('keep-logs', 'k', InputOption::VALUE_NONE, 'Whether to keep server logs')
            ->addOption('ignore-errors', null, InputOption::VALUE_NONE, 'Whether to stops on errors')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $profiles = $input->getOption('profile');
        $testIds = $input->getOption('test-id');
        $showImplementation = (bool) $input->getOption('show-implementation');
        $showEnvironment = (bool) $input->getOption('show-environment');
        $showRemoteLogs = (bool) $input->getOption('show-remote-logs');
        $keepLogs = (bool) $input->getOption('keep-logs');
        $ignoreErrors = (bool) $input->getOption('ignore-errors');

        $retries = 2;

        $counters = [
            'executed' => [],
            'success' => [],
            'skipped' => [],
            'errors' => [],
        ];

        foreach ($profiles as $profile) {
            $planDef = $this->planProvider?->getPlanBySlug($profile);

            if ($planDef instanceof \Facile\OpenIDClient\ConformanceTest\Plan\PlanDefinitionInterface) {
                $tests = $this->planProvider->getTestsForPlan($planDef);
                $responseType = $planDef->getResponseType();
                $defaultAlias = $planDef->getDefaultAlias();
            } else {
                $tests = $this->testsProvider->getTests($profile);
                $responseType = $this->testsProvider->getResponseTypeForProfile($profile);
                $defaultAlias = 'php-openid-client-basic';
            }

            $testInfo = new TestInfo(
                $profile,
                $responseType,
                getenv('CONFORMANCE_RP_ID') ?: 'facile_php-openid-client',
                getenv('CONFORMANCE_ROOT') ?: 'https://www.certification.openid.net',
                getenv('CONFORMANCE_PLAN_ALIAS') ?: $defaultAlias,
            );

            if (! $keepLogs) {
                $this->logsHelper->clearLogs($testInfo->getRoot(), $testInfo->getRpId());
            }

            if (\count($testIds) > 0) {
                $tests = array_filter($tests, static function (RpTestInterface $test) use ($testIds): bool {
                    foreach ($testIds as $testId) {
                        if (fnmatch($testId, $test->getTestId())) {
                            return true;
                        }
                    }

                    return false;
                    // return \in_array($test->getTestId(), $testIds, true);
                });
            }

            foreach ($tests as $test) {
                $testName = $test->getTestId() . ' @' . $testInfo->getProfile();
                $counters['executed'][] = $testName;

                $startTime = new DateTimeImmutable();
                $output->writeln("<comment>Test started at:</comment> <info>{$startTime->format(DateTimeImmutable::RFC3339)}</info>", OutputInterface::VERBOSITY_DEBUG);
                $output->writeln('Executing test ' . $testName . '...', OutputInterface::VERBOSITY_DEBUG);

                $count = 0;

                do {
                    $result = $this->testRunner->run($test, $testInfo);
                    $exception = $result->getException();
                } while ($exception instanceof Throwable
                    && ! $exception instanceof SkippedTestException
                    && ++$count < $retries);

                $output->writeln("<comment>Test:</comment> <info>{$testName}</info>", OutputInterface::VERBOSITY_NORMAL);

                if ($count > 1) {
                    $output->writeln("<comment>Attempts:</comment> <info>{$count}</info>", OutputInterface::VERBOSITY_NORMAL);
                }

                if ($showEnvironment) {
                    $output->writeln('');
                    $this->printEnvironment($result, $output);
                }

                if ($showImplementation) {
                    $output->writeln('');
                    $this->printImplementation($result, $output);
                }

                if ($showRemoteLogs) {
                    $output->writeln('');
                    $this->printRemoteLog($result, $output);
                }

                if (($exception = $result->getException()) instanceof SkippedTestException) {
                    $counters['skipped'][] = $testName;
                    $output->writeln('<comment>Result:</comment> <comment>Test skipped!</comment>', OutputInterface::VERBOSITY_NORMAL);
                } elseif ($exception instanceof Throwable) {
                    $counters['errors'][] = $testName;
                    $output->writeln('<comment>Result:</comment> <error>Test failed!</error>', OutputInterface::VERBOSITY_NORMAL);
                    $output->writeln((string) $exception, OutputInterface::VERBOSITY_NORMAL);
                } else {
                    $counters['success'][] = $testName;
                    $output->writeln('<comment>Result:</comment> <info>Test OK</info>', OutputInterface::VERBOSITY_NORMAL);
                }

                $this->printSeparator($output, OutputInterface::VERBOSITY_NORMAL);

                if (! $ignoreErrors && $result->getException() instanceof \Throwable && ! $result->getException() instanceof SkippedTestException) {
                    return 1;
                }
            }
        }

        $output->writeln('<info>--- SUMMARY ---</info>', OutputInterface::VERBOSITY_NORMAL);
        $output->writeln(\sprintf('<comment>Executed:</comment> <info>%d</info>', \count($counters['executed'])), OutputInterface::VERBOSITY_NORMAL);
        $output->writeln(\sprintf('<comment>Success:</comment> <info>%d</info>', \count($counters['success'])), OutputInterface::VERBOSITY_NORMAL);
        $output->writeln(\sprintf('<comment>Skipped:</comment> <info>%d</info>', \count($counters['skipped'])), OutputInterface::VERBOSITY_NORMAL);
        $output->writeln(\sprintf('<comment>Errors:</comment> <info>%d</info>', \count($counters['errors'])), OutputInterface::VERBOSITY_NORMAL);

        if (\count($counters['errors'])) {
            $this->printSeparator($output, OutputInterface::VERBOSITY_NORMAL);
            $output->writeln('<info>Failed tests</info>', OutputInterface::VERBOSITY_NORMAL);

            foreach ($counters['errors'] as $testName) {
                $output->writeln(\sprintf('  - <comment>%s</comment>', $testName), OutputInterface::VERBOSITY_NORMAL);
            }
        }

        if (\count($counters['errors'])) {
            return 1;
        }

        return 0;
    }

    private function printSeparator(OutputInterface $output, int $options = 0): void
    {
        $output->writeln(str_repeat('-', 80), $options);
    }

    private function printRemoteLog(RpTestResult $result, OutputInterface $output): void
    {
        $testInfo = $result->getTestInfo();
        $body = (string) $this->logsHelper->getLog(
            $testInfo->getRoot(),
            $testInfo->getRpId(),
            $result->getTest()->getTestId(),
        )
            ->getBody();
        $output->writeln('<comment>Remote Log:</comment>');
        $output->writeln("<info>{$body}</info>");
    }

    private function printEnvironment(RpTestResult $result, OutputInterface $output): void
    {
        $testInfo = $result->getTestInfo();
        $output->writeln('<comment>Environment:</comment>');
        $output->writeln("<info>RP ID: {$testInfo->getRpId()}</info>");
        $output->writeln("<info>response_type: {$testInfo->getResponseType()}</info>");
    }

    private function printImplementation(RpTestResult $result, OutputInterface $output): void
    {
        $output->writeln('<comment>Implementation:</comment>');
        $output->writeln('');
        $output->writeln('<info>' . $result->getImplementation() . '</info>');
    }
}
