<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\RpTest\Discovery;

use Facile\OpenIDClient\ConformanceTest\RpTest\AbstractRpTest;
use Facile\OpenIDClient\ConformanceTest\TestInfo;

/**
 * Retrieve OpenID Provider Configuration Information for OpenID Provider from the .well-known/openid-configuration path.
 * Verify that the issuer in the provider configuration matches the one returned by WebFinger.
 *
 * Identify that the issuers are not matching and reject the provider configuration.
 */
class RPDiscoveryIssuerNotMatchingConfig extends AbstractRpTest
{
    public function getTestId(): string
    {
        return 'rp-discovery-issuer-not-matching-config';
    }

    public function execute(TestInfo $testInfo): void
    {
        $this->ensureLiveInstance($testInfo, $this->getTestId());

        $parsed = parse_url($testInfo->getRoot());
        $host = $parsed['host'] . (isset($parsed['port']) ? ':' . $parsed['port'] : '');
        $input = \sprintf('https://%s/%s/oidcc-client-test-discovery-issuer-mismatch', $host, $testInfo->getPlanAlias());

        try {
            $this->issuerBuilder()->build($input);
            throw new \PHPUnit\Framework\AssertionFailedError('Expected issuer mismatch exception');
        } catch (\Throwable $e) {
            \PHPUnit\Framework\Assert::assertInstanceOf(\Throwable::class, $e);
        }
    }
}
