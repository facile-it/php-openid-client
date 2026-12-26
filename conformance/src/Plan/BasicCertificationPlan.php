<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\Plan;

use Facile\OpenIDClient\ConformanceTest\RpTest;

final class BasicCertificationPlan extends AbstractPlanDefinition
{
    public function __construct()
    {
        parent::__construct(
            slug: 'code-basic',
            planName: 'oidcc-client-basic-certification-test-plan',
            defaultAlias: 'php-openid-client-basic',
            responseType: 'code',
            variant: [
                'client_registration' => 'dynamic_client',
                'request_type' => 'plain_http_request',
            ],
            testClasses: [
                RpTest\ResponseTypeAndResponseMode\RPResponseTypeCodeTest::class,
                RpTest\IdToken\RpIdTokenIssuerMismatchTest::class,
                RpTest\IdToken\RpIdTokenSubTest::class,
                RpTest\IdToken\RpIdTokenAudTest::class,
                RpTest\IdToken\RpIdTokenIatTest::class,
                RpTest\IdToken\RpIdTokenKidAbsentSingleJwksTest::class,
                RpTest\IdToken\RpIdTokenKidAbsentMultipleJwksTest::class,
                RpTest\IdToken\RpIdTokenSigRS256Test::class,
                RpTest\IdToken\RpIdTokenSigNoneTest::class,
                RpTest\IdToken\RpIdTokenBadSigRS256Test::class,
                RpTest\UserInfoEndpoint\RpUserInfoBadSubClaimTest::class,
                RpTest\NonceRequestParameter\RpNonceInvalidTest::class,
                RpTest\ScopeRequestParameter\RpScopeUserinfoClaimsTest::class,
                RpTest\ClientAuthentication\RpTokenEndpointClientSecretBasicTest::class,
            ],
        );
    }
}
