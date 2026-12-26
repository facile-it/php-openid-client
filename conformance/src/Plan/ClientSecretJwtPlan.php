<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\Plan;

use Facile\OpenIDClient\ConformanceTest\RpTest;

final class ClientSecretJwtPlan extends AbstractPlanDefinition
{
    public function __construct()
    {
        parent::__construct(
            slug: 'client_secret_jwt',
            planName: 'oidcc-client-test-plan',
            defaultAlias: 'php-openid-client-csjwt',
            responseType: 'code',
            variant: [
                'client_registration' => 'dynamic_client',
                'request_type' => 'plain_http_request',
                'client_auth_type' => 'client_secret_jwt',
                'response_type' => 'code',
                'response_mode' => 'default',
            ],
            testClasses: [
                RpTest\ClientAuthentication\RpTokenEndpointClientSecretJwtTest::class,
            ],
        );
    }
}
