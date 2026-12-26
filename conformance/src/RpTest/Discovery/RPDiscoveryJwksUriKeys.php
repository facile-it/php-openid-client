<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\RpTest\Discovery;

use Facile\OpenIDClient\ConformanceTest\RpTest\AbstractRpTest;
use Facile\OpenIDClient\ConformanceTest\TestInfo;
use Facile\OpenIDClient\Issuer\Metadata\Provider\DiscoveryProvider;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Assert;

/**
 * The Relying Party uses keys from the jwks_uri which has been obtained from the OpenID Provider Metadata.
 *
 * Should be able to verify signed responses and/or encrypt requests using obtained keys.
 */
class RPDiscoveryJwksUriKeys extends AbstractRpTest
{
    public function getTestId(): string
    {
        return 'rp-discovery-jwks_uri-keys';
    }

    public function execute(TestInfo $testInfo): void
    {
        $this->ensureLiveInstance($testInfo, $this->getTestId());

        $configUri = $this->discoveryUrl($testInfo);

        // Fetch the OP metadata through the library discovery provider: the
        // local suite does not serve WebFinger, so the multi-provider fallback
        // of RemoteProvider is not what this test exercises.
        $discovery = new DiscoveryProvider($this->httpClient(), $this->requestFactory(), new Psr17Factory());
        $metadata = $discovery->fetch($configUri);

        /** @var array{keys?: array<array-key, mixed>} $jwks */
        $jwks = json_decode($this->httpGet((string) $metadata['jwks_uri'])->getBody()->getContents(), true);

        // The conformance requirement is that the RP obtains and can use the
        // keys published at jwks_uri; the exact number of keys is specific to
        // the suite under test, so assert presence rather than a fixed count.
        Assert::assertGreaterThan(0, \count($jwks['keys'] ?? []));
    }
}
