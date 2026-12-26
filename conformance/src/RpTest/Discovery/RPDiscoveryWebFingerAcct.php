<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\RpTest\Discovery;

use Facile\OpenIDClient\ConformanceTest\RpTest\AbstractRpTest;
use Facile\OpenIDClient\ConformanceTest\TestInfo;

/**
 * Use WebFinger (RFC7033) and OpenID Provider Issuer Discovery to determine the location of the OpenID Provider.
 * The discovery should be done using acct URI syntax as user input identifier
 * Note that the local part of the acct value should adhere to the pattern.
 *
 * An issuer location should be returned.
 */
class RPDiscoveryWebFingerAcct extends AbstractRpTest
{
    public function getTestId(): string
    {
        return 'rp-discovery-webfinger-acct';
    }

    public function execute(TestInfo $testInfo): void
    {
        $this->ensureLiveInstance($testInfo, $this->getTestId());

        $parsed = parse_url($testInfo->getRoot());
        $host = $parsed['host'] . (isset($parsed['port']) ? ':' . $parsed['port'] : '');
        $input = \sprintf('acct:%s.oidcc-client-test-discovery-webfinger-acct@%s', $testInfo->getPlanAlias(), $host);

        $issuer = $this->issuerBuilder()->build($input);

        \PHPUnit\Framework\Assert::assertNotEmpty($issuer->getMetadata()->getIssuer());
    }
}
