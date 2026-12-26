<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\Runner;

use Facile\OpenIDClient\ConformanceTest\Client\ConformanceApiClient;
use PHPUnit\Framework\AssertionFailedError;

use function usleep;

final readonly class RemoteInstanceVerifier
{
    public function __construct(
        private ConformanceApiClient $apiClient,
        private int $maxRetries = 20,
        private int $retryDelayUs = 500_000,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function verifyInstance(string $instanceId): array
    {
        $info = [];

        for ($i = 0; $i < $this->maxRetries; ++$i) {
            $info = $this->apiClient->getInstanceInfo($instanceId);
            $status = (string) ($info['status'] ?? '');

            if (\in_array($status, ['FINISHED', 'INTERRUPTED'], true)) {
                break;
            }

            usleep($this->retryDelayUs);
        }

        $status = (string) ($info['status'] ?? '');
        $result = (string) ($info['result'] ?? '');

        if (\in_array($result, ['FAILED', 'FAILURE'], true) || $status === 'INTERRUPTED') {
            $log = $this->apiClient->getInstanceLog($instanceId);
            $errorMsg = 'Remote test failed';

            foreach ($log as $entry) {
                if (($entry['result'] ?? '') === 'FAILURE' || isset($entry['error'])) {
                    $errorMsg = (string) ($entry['msg'] ?? $entry['error'] ?? $errorMsg);
                }
            }

            throw new AssertionFailedError(\sprintf(
                'Remote test instance %s failed on suite: result=%s, status=%s. Details: %s',
                $instanceId,
                $result,
                $status,
                $errorMsg,
            ));
        }

        return $info;
    }
}
