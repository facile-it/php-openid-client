<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\Plan;

use Facile\OpenIDClient\ConformanceTest\RpTest;

final class HybridCodeTokenPlan extends AbstractPlanDefinition
{
    public function __construct()
    {
        parent::__construct(
            slug: 'code+token-hybrid',
            planName: 'oidcc-client-test-plan',
            defaultAlias: 'php-openid-client-hybrid-code-token',
            responseType: 'code token',
            variant: [
                'client_registration' => 'dynamic_client',
                'request_type' => 'plain_http_request',
                'client_auth_type' => 'client_secret_basic',
                'response_type' => 'code token',
                'response_mode' => 'default',
            ],
            testClasses: [
                RpTest\ResponseTypeAndResponseMode\RPResponseTypeCodeTokenTest::class,
                RpTest\UserInfoEndpoint\RpUserInfoBadSubClaimTest::class,
                RpTest\UserInfoEndpoint\RpUserInfoBearerHeaderTest::class,
                RpTest\ScopeRequestParameter\RpScopeUserinfoClaimsTest::class,
                RpTest\NonceRequestParameter\RpNonceInvalidTest::class,
                RpTest\NonceRequestParameter\RpNonceUnlessCodeFlowTest::class,
                RpTest\ClientAuthentication\RpTokenEndpointClientSecretBasicTest::class,
                RpTest\IdToken\RpIdTokenKidAbsentSingleJwksTest::class,
                RpTest\IdToken\RpIdTokenIatTest::class,
                RpTest\IdToken\RpIdTokenAudTest::class,
                RpTest\IdToken\RpIdTokenKidAbsentMultipleJwksTest::class,
                RpTest\IdToken\RpIdTokenSigRS256Test::class,
                RpTest\IdToken\RpIdTokenSubTest::class,
                RpTest\IdToken\RpIdTokenBadSigRS256Test::class,
                RpTest\IdToken\RpIdTokenIssuerMismatchTest::class,
                RpTest\Discovery\RPDiscoveryWebFingerAcct::class,
                RpTest\Discovery\RPDiscoveryWebFingerUrl::class,
                RpTest\Discovery\RPDiscoveryOpenIdConfiguration::class,
                RpTest\Discovery\RPDiscoveryJwksUriKeys::class,
                RpTest\Discovery\RPDiscoveryIssuerNotMatchingConfig::class,
                RpTest\DynamicClientRegistration\RPRegistrationDynamic::class,
            ],
        );
    }
}
