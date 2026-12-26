<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\Plan;

use Facile\OpenIDClient\ConformanceTest\RpTest;

final class PrivateKeyJwtPlan extends AbstractPlanDefinition
{
    public function __construct()
    {
        parent::__construct(
            slug: 'private_key_jwt',
            planName: 'oidcc-client-test-plan',
            defaultAlias: 'php-openid-client-pkjwt',
            responseType: 'code',
            variant: [
                'client_registration' => 'dynamic_client',
                'request_type' => 'plain_http_request',
                'client_auth_type' => 'private_key_jwt',
                'response_type' => 'code',
                'response_mode' => 'default',
            ],
            testClasses: [
                RpTest\ClientAuthentication\RpTokenEndpointPrivateKeyJwtTest::class,
            ],
        );
    }
}
