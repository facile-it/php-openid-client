<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\RpTest\Discovery;

use Facile\OpenIDClient\ConformanceTest\RpTest\AbstractRpTest;
use Facile\OpenIDClient\ConformanceTest\TestInfo;
use PHPUnit\Framework\Assert;

/**
 * Retrieve and use the OpenID Provider Configuration Information.
 *
 * Read and use the JSON object returned from the OpenID Connect Provider.
 */
class RPDiscoveryOpenIdConfiguration extends AbstractRpTest
{
    public function getTestId(): string
    {
        return 'rp-discovery-openid-configuration';
    }

    public function execute(TestInfo $testInfo): void
    {
        $this->ensureLiveInstance($testInfo, $this->getTestId());

        $configUri = $this->discoveryUrl($testInfo);
        $issuer = $this->issuerBuilder()->build($configUri);

        // The local suite publishes the plan alias as the issuer of every
        // instance document, so compare against the alias base, not the
        // per-instance path the test fetched.
        $expected = substr($testInfo->getDiscoveryUrl(), 0, -\strlen('/.well-known/openid-configuration'));
        Assert::assertSame(rtrim($expected, '/'), rtrim($issuer->getMetadata()->getIssuer(), '/'));
    }
}
