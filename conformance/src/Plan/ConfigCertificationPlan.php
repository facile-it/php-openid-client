<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\Plan;

use Facile\OpenIDClient\ConformanceTest\RpTest;

final class ConfigCertificationPlan extends AbstractPlanDefinition
{
    public function __construct()
    {
        parent::__construct(
            slug: 'configuration',
            planName: 'oidcc-client-config-certification-test-plan',
            defaultAlias: 'php-openid-client-configuration',
            responseType: 'code',
            variant: [
                'client_registration' => 'dynamic_client',
                'request_type' => 'plain_http_request',
                'client_auth_type' => 'client_secret_basic',
                'response_mode' => 'default',
            ],
            testClasses: [
                RpTest\Discovery\RPDiscoveryOpenIdConfiguration::class,
                RpTest\Discovery\RPDiscoveryJwksUriKeys::class,
                RpTest\Discovery\RPDiscoveryIssuerNotMatchingConfig::class,
                RpTest\IdToken\RpIdTokenSigNoneTest::class,
                RpTest\KeyRotation\RPKeyRotationOPSignKeyNativeTest::class,
                RpTest\KeyRotation\RPKeyRotationOPSignKeyTest::class,
            ],
        );
    }
}
