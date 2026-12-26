<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\Plan;

use Facile\OpenIDClient\ConformanceTest\RpTest;

final class HybridCertificationPlan extends AbstractPlanDefinition
{
    public function __construct()
    {
        parent::__construct(
            slug: 'code+id_token-hybrid',
            planName: 'oidcc-client-hybrid-certification-test-plan',
            defaultAlias: 'php-openid-client-hybrid',
            responseType: 'code id_token',
            variant: [
                'client_registration' => 'dynamic_client',
                'request_type' => 'plain_http_request',
            ],
            testClasses: [
                RpTest\ResponseTypeAndResponseMode\RPResponseTypeCodeIdTokenTest::class,
                RpTest\IdToken\RpIdTokenIssuerMismatchTest::class,
                RpTest\IdToken\RpIdTokenSubTest::class,
                RpTest\IdToken\RpIdTokenAudTest::class,
                RpTest\IdToken\RpIdTokenIatTest::class,
                RpTest\IdToken\RpIdTokenKidAbsentSingleJwksTest::class,
                RpTest\IdToken\RpIdTokenKidAbsentMultipleJwksTest::class,
                RpTest\IdToken\RpIdTokenBadCHashTest::class,
                RpTest\IdToken\RpIdTokenMissingCHashTest::class,
                RpTest\IdToken\RpIdTokenSigRS256Test::class,
                RpTest\IdToken\RpIdTokenBadSigRS256Test::class,
                RpTest\UserInfoEndpoint\RpUserInfoBadSubClaimTest::class,
                RpTest\UserInfoEndpoint\RpUserInfoBearerHeaderTest::class,
                RpTest\NonceRequestParameter\RpNonceUnlessCodeFlowTest::class,
                RpTest\NonceRequestParameter\RpNonceInvalidTest::class,
                RpTest\ScopeRequestParameter\RpScopeUserinfoClaimsTest::class,
            ],
        );
    }
}
