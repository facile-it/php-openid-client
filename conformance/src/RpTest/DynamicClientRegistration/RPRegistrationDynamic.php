<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\RpTest\DynamicClientRegistration;

use Facile\OpenIDClient\ConformanceTest\RpTest\AbstractRpTest;
use Facile\OpenIDClient\ConformanceTest\TestInfo;
use PHPUnit\Framework\Assert;

/**
 * Use the client registration endpoint in order to dynamically register the Relying Party.
 *
 * Get a Client Registration Response.
 */
class RPRegistrationDynamic extends AbstractRpTest
{
    public function getTestId(): string
    {
        return 'rp-registration-dynamic';
    }

    public function execute(TestInfo $testInfo): void
    {
        $this->ensureLiveInstance($testInfo, $this->getTestId());

        $clientRegistrationService = $this->registrationService();

        $configUri = $this->discoveryUrl($testInfo);
        $issuer = $this->issuerBuilder()->build($configUri);

        $metadata = $clientRegistrationService->register($issuer, [
            'client_name' => $testInfo->getRpId() . '/' . $this->getTestId(),
            'redirect_uris' => [
                'https://example.com/callback',
            ],
            'contacts' => [
                'foo@example.com',
            ],
        ]);

        Assert::assertArrayHasKey('client_id', $metadata);
        if (\array_key_exists('client_secret', $metadata)) {
            Assert::assertArrayHasKey('client_secret_expires_at', $metadata);
        }
    }
}
