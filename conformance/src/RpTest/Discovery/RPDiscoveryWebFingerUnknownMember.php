<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\RpTest\Discovery;

use Facile\OpenIDClient\ConformanceTest\RpTest\AbstractRpTest;
use Facile\OpenIDClient\ConformanceTest\TestInfo;

/**
 * The webfinger response will contain a member that the client doesn't recognize.
 *
 * An issuer location should be returned.
 */
class RPDiscoveryWebFingerUnknownMember extends AbstractRpTest
{
    public function getTestId(): string
    {
        return 'rp-discovery-webfinger-unknown-member';
    }

    public function execute(TestInfo $testInfo): void
    {
        $this->ensureLiveInstance($testInfo, $this->getTestId());

        $parsed = parse_url($testInfo->getRoot());
        $host = $parsed['host'] . (isset($parsed['port']) ? ':' . $parsed['port'] : '');
        $input = \sprintf('https://%s/%s/oidcc-client-test-discovery-webfinger-unknown-member', $host, $testInfo->getPlanAlias());

        $issuer = $this->issuerBuilder()->build($input);

        \PHPUnit\Framework\Assert::assertNotEmpty($issuer->getMetadata()->getIssuer());
    }
}
