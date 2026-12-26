<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\RpTest\Discovery;

use Facile\OpenIDClient\ConformanceTest\RpTest\AbstractRpTest;
use Facile\OpenIDClient\ConformanceTest\TestInfo;

/**
 * Use WebFinger (RFC7033) and OpenID Provider Issuer Discovery to determine the location of the OpenID Provider.
 * The discovery should be done using URL syntax as user input identifier.
 *
 * An issuer location should be returned.
 */
class RPDiscoveryWebFingerUrl extends AbstractRpTest
{
    public function getTestId(): string
    {
        return 'rp-discovery-webfinger-url';
    }

    public function execute(TestInfo $testInfo): void
    {
        $this->ensureLiveInstance($testInfo, $this->getTestId());

        $parsed = parse_url($testInfo->getRoot());
        $host = $parsed['host'] . (isset($parsed['port']) ? ':' . $parsed['port'] : '');
        $input = \sprintf('https://%s/%s/oidcc-client-test-discovery-webfinger-url', $host, $testInfo->getPlanAlias());

        $issuer = $this->issuerBuilder()->build($input);

        \PHPUnit\Framework\Assert::assertNotEmpty($issuer->getMetadata()->getIssuer());
    }
}
