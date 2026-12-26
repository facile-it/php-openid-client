<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\Plan;

use Facile\OpenIDClient\ConformanceTest\RpTest;

final class RefreshTokenPlan extends AbstractPlanDefinition
{
    public function __construct()
    {
        parent::__construct(
            slug: 'refresh_token',
            planName: 'oidcc-client-refreshtoken-test-plan',
            defaultAlias: 'php-openid-client-refresh-token',
            responseType: 'code',
            variant: [
                'client_registration' => 'dynamic_client',
                'request_type' => 'plain_http_request',
                'client_auth_type' => 'client_secret_basic',
                'response_type' => 'code',
                'response_mode' => 'default',
            ],
            testClasses: [
                RpTest\RefreshToken\RpRefreshTokenTest::class,
                RpTest\RefreshToken\RpRefreshTokenInvalidIssuerTest::class,
                RpTest\RefreshToken\RpRefreshTokenInvalidSubTest::class,
            ],
        );
    }
}
