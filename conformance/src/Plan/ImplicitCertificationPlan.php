<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\Plan;

use Facile\OpenIDClient\ConformanceTest\RpTest;

final class ImplicitCertificationPlan extends AbstractPlanDefinition
{
    public function __construct()
    {
        parent::__construct(
            slug: 'id_token-implicit',
            planName: 'oidcc-client-implicit-certification-test-plan',
            defaultAlias: 'php-openid-client-implicit',
            responseType: 'id_token',
            variant: [
                'client_registration' => 'dynamic_client',
                'request_type' => 'plain_http_request',
            ],
            testClasses: [
                RpTest\ResponseTypeAndResponseMode\RPResponseTypeIdTokenTest::class,
                RpTest\IdToken\RpIdTokenIssuerMismatchTest::class,
                RpTest\IdToken\RpIdTokenSubTest::class,
                RpTest\IdToken\RpIdTokenAudTest::class,
                RpTest\IdToken\RpIdTokenIatTest::class,
                RpTest\IdToken\RpIdTokenKidAbsentSingleJwksTest::class,
                RpTest\IdToken\RpIdTokenKidAbsentMultipleJwksTest::class,
                RpTest\IdToken\RpIdTokenSigRS256Test::class,
                RpTest\IdToken\RpIdTokenBadSigRS256Test::class,
                RpTest\NonceRequestParameter\RpNonceUnlessCodeFlowTest::class,
                RpTest\NonceRequestParameter\RpNonceInvalidTest::class,
            ],
        );
    }
}
