<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\Provider;

use Facile\OpenIDClient\ConformanceTest\RpTest;
use Facile\OpenIDClient\ConformanceTest\RpTest\RpTestInterface;
use Facile\OpenIDClient\ConformanceTest\TestInfo;
use InvalidArgumentException;
use Psr\Container\ContainerInterface;

use function array_keys;
use function array_map;

class RpProfileTestsProvider
{
    /** @var array<string, string> */
    private static array $responseTypeMap = [
        TestInfo::PROFILE_BASIC_CODE => 'code',
        TestInfo::PROFILE_IMPLICIT_IDTOKEN => 'id_token',
        TestInfo::PROFILE_IMPLICIT_IDTOKEN_TOKEN => 'id_token token',
        TestInfo::PROFILE_HYBRID_CODE_IDTOKEN => 'code id_token',
        TestInfo::PROFILE_HYBRID_CODE_TOKEN => 'code token',
        TestInfo::PROFILE_HYBRID_CODE_IDTOKEN_TOKEN => 'code id_token token',
        TestInfo::PROFILE_CONFIGURATION => 'code',
        TestInfo::PROFILE_DYNAMIC => 'code',
        TestInfo::PROFILE_FORM_POST => 'code',
        TestInfo::PROFILE_CLIENT_SECRET_JWT => 'code',
        TestInfo::PROFILE_PRIVATE_KEY_JWT => 'code',
        TestInfo::PROFILE_IDTOKEN_HS256 => 'code',
        TestInfo::PROFILE_IDTOKEN_ES256 => 'code',
        TestInfo::PROFILE_IDTOKEN_SIGENC => 'code',
        TestInfo::PROFILE_USERINFO_SIG => 'code',
        TestInfo::PROFILE_USERINFO_ENC => 'code',
        TestInfo::PROFILE_CLAIMS => 'code',
        TestInfo::PROFILE_REFRESH_TOKEN => 'code',
    ];

    // Tests that belong to the base certification profiles (client_secret_basic,
    // response_type per profile, response_mode default). Everything else lives in
    // its own dedicated profile below.
    private static array $baseTests = [
        RpTest\ScopeRequestParameter\RpScopeUserinfoClaimsTest::class,
        RpTest\NonceRequestParameter\RpNonceInvalidTest::class,
        RpTest\NonceRequestParameter\RpNonceUnlessCodeFlowTest::class,
        RpTest\ClientAuthentication\RpTokenEndpointClientSecretBasicTest::class,
        RpTest\IdToken\RpIdTokenKidAbsentSingleJwksTest::class,
        RpTest\IdToken\RpIdTokenIatTest::class,
        RpTest\IdToken\RpIdTokenAudTest::class,
        RpTest\IdToken\RpIdTokenKidAbsentMultipleJwksTest::class,
        RpTest\IdToken\RpIdTokenSigNoneTest::class,
        RpTest\IdToken\RpIdTokenSigRS256Test::class,
        RpTest\IdToken\RpIdTokenSubTest::class,
        RpTest\IdToken\RpIdTokenBadSigRS256Test::class,
        RpTest\IdToken\RpIdTokenIssuerMismatchTest::class,
        RpTest\Discovery\RPDiscoveryWebFingerAcct::class,
        RpTest\Discovery\RPDiscoveryWebFingerUrl::class,
        RpTest\Discovery\RPDiscoveryOpenIdConfiguration::class,
        RpTest\Discovery\RPDiscoveryJwksUriKeys::class,
        RpTest\Discovery\RPDiscoveryIssuerNotMatchingConfig::class,
        RpTest\Discovery\RPDiscoveryWebFingerUnknownMember::class,
        RpTest\DynamicClientRegistration\RPRegistrationDynamic::class,
    ];

    // Profiles that also run the shared base certification tests.
    private static array $baseProfiles = [
        TestInfo::PROFILE_BASIC_CODE,
        TestInfo::PROFILE_HYBRID_CODE_IDTOKEN,
        TestInfo::PROFILE_HYBRID_CODE_IDTOKEN_TOKEN,
        TestInfo::PROFILE_HYBRID_CODE_TOKEN,
        TestInfo::PROFILE_IMPLICIT_IDTOKEN,
        TestInfo::PROFILE_IMPLICIT_IDTOKEN_TOKEN,
    ];

    private static array $testMap = [
        TestInfo::PROFILE_BASIC_CODE => [
            RpTest\ResponseTypeAndResponseMode\RPResponseTypeCodeTest::class,
            RpTest\UserInfoEndpoint\RpUserInfoBadSubClaimTest::class,
            RpTest\UserInfoEndpoint\RpUserInfoBearerHeaderTest::class,
        ],
        TestInfo::PROFILE_HYBRID_CODE_IDTOKEN => [
            RpTest\ResponseTypeAndResponseMode\RPResponseTypeCodeIdTokenTest::class,
            RpTest\IdToken\RpIdTokenMissingCHashTest::class,
            RpTest\IdToken\RpIdTokenBadCHashTest::class,
            RpTest\UserInfoEndpoint\RpUserInfoBadSubClaimTest::class,
            RpTest\UserInfoEndpoint\RpUserInfoBearerHeaderTest::class,
        ],
        TestInfo::PROFILE_HYBRID_CODE_IDTOKEN_TOKEN => [
            RpTest\ResponseTypeAndResponseMode\RPResponseTypeCodeIdTokenTokenTest::class,
            RpTest\IdToken\RpIdTokenMissingCHashTest::class,
            RpTest\IdToken\RpIdTokenMissingAtHashTest::class,
            RpTest\IdToken\RPIdTokenBadAtHashTest::class,
            RpTest\IdToken\RpIdTokenBadCHashTest::class,
            RpTest\UserInfoEndpoint\RpUserInfoBadSubClaimTest::class,
            RpTest\UserInfoEndpoint\RpUserInfoBearerHeaderTest::class,
        ],
        TestInfo::PROFILE_HYBRID_CODE_TOKEN => [
            RpTest\ResponseTypeAndResponseMode\RPResponseTypeCodeTokenTest::class,
            RpTest\UserInfoEndpoint\RpUserInfoBadSubClaimTest::class,
            RpTest\UserInfoEndpoint\RpUserInfoBearerHeaderTest::class,
        ],
        TestInfo::PROFILE_IMPLICIT_IDTOKEN => [
            RpTest\ResponseTypeAndResponseMode\RPResponseTypeIdTokenTest::class,
        ],
        TestInfo::PROFILE_IMPLICIT_IDTOKEN_TOKEN => [
            RpTest\ResponseTypeAndResponseMode\RPResponseTypeIdTokenTokenTest::class,
            RpTest\IdToken\RpIdTokenMissingAtHashTest::class,
            RpTest\IdToken\RPIdTokenBadAtHashTest::class,
            RpTest\UserInfoEndpoint\RpUserInfoBadSubClaimTest::class,
            RpTest\UserInfoEndpoint\RpUserInfoBearerHeaderTest::class,
        ],
        TestInfo::PROFILE_CONFIGURATION => [
            RpTest\Discovery\RPDiscoveryOpenIdConfiguration::class,
            RpTest\Discovery\RPDiscoveryJwksUriKeys::class,
            RpTest\Discovery\RPDiscoveryIssuerNotMatchingConfig::class,
            RpTest\IdToken\RpIdTokenSigNoneTest::class,
            RpTest\KeyRotation\RPKeyRotationOPSignKeyNativeTest::class,
            RpTest\KeyRotation\RPKeyRotationOPSignKeyTest::class,
        ],
        TestInfo::PROFILE_DYNAMIC => [
            RpTest\Discovery\RPDiscoveryWebFingerAcct::class,
            RpTest\Discovery\RPDiscoveryWebFingerUrl::class,
            RpTest\Discovery\RPDiscoveryOpenIdConfiguration::class,
            RpTest\Discovery\RPDiscoveryJwksUriKeys::class,
            RpTest\Discovery\RPDiscoveryIssuerNotMatchingConfig::class,
            RpTest\DynamicClientRegistration\RPRegistrationDynamic::class,
            RpTest\IdToken\RpIdTokenSigNoneTest::class,
            RpTest\UserInfoEndpoint\RPUserInfoSigTest::class,
            RpTest\KeyRotation\RPKeyRotationOPSignKeyNativeTest::class,
            RpTest\KeyRotation\RPKeyRotationOPSignKeyTest::class,
        ],
        TestInfo::PROFILE_FORM_POST => [
            RpTest\ResponseTypeAndResponseMode\RPResponseModeFormPostTest::class,
            RpTest\ResponseTypeAndResponseMode\RPResponseModeFormPostErrorTest::class,
        ],
        TestInfo::PROFILE_CLIENT_SECRET_JWT => [
            RpTest\ClientAuthentication\RpTokenEndpointClientSecretJwtTest::class,
        ],
        TestInfo::PROFILE_PRIVATE_KEY_JWT => [
            RpTest\ClientAuthentication\RpTokenEndpointPrivateKeyJwtTest::class,
        ],
        TestInfo::PROFILE_IDTOKEN_HS256 => [
            RpTest\IdToken\RpIdTokenSigHS256Test::class,
            RpTest\IdToken\RpIdTokenBadSigHS256Test::class,
        ],
        TestInfo::PROFILE_IDTOKEN_ES256 => [
            RpTest\IdToken\RpIdTokenSigES256Test::class,
            RpTest\IdToken\RpIdTokenBadSigES256Test::class,
        ],
        TestInfo::PROFILE_IDTOKEN_SIGENC => [
            RpTest\IdToken\RpIdTokenSigEncTest::class,
            RpTest\IdToken\RpIdTokenSigEncA128KWTest::class,
        ],
        TestInfo::PROFILE_USERINFO_SIG => [
            RpTest\UserInfoEndpoint\RPUserInfoSigTest::class,
            RpTest\UserInfoEndpoint\RpUserInfoBearerHeaderTest::class,
            RpTest\UserInfoEndpoint\RpUserInfoBearerBodyTest::class,
        ],
        TestInfo::PROFILE_USERINFO_ENC => [
            RpTest\UserInfoEndpoint\RPUserInfoEncTest::class,
            RpTest\UserInfoEndpoint\RPUserInfoSigEncTest::class,
        ],
        TestInfo::PROFILE_CLAIMS => [
            RpTest\ClaimsTypes\RPClaimsAggregatedTest::class,
            RpTest\ClaimsTypes\RPClaimsDistributedTest::class,
        ],
        TestInfo::PROFILE_REFRESH_TOKEN => [
            RpTest\RefreshToken\RpRefreshTokenTest::class,
            RpTest\RefreshToken\RpRefreshTokenInvalidIssuerTest::class,
            RpTest\RefreshToken\RpRefreshTokenInvalidSubTest::class,
        ],
    ];

    /**
     * ProfileTestsProvider constructor.
     */
    public function __construct(
        private readonly ContainerInterface $container,
    ) {}

    public function getAvailableProfiles(): array
    {
        return array_keys(self::$testMap);
    }

    public function getResponseTypeForProfile(string $profile): string
    {
        $responseType = self::$responseTypeMap[$profile] ?? null;

        if (null === $responseType) {
            throw new InvalidArgumentException('No response type for profile ' . $profile);
        }

        return $responseType;
    }

    /**
     * @return RpTestInterface[]
     */
    // Tests that do not apply to a given profile even though they are in the
    // shared base set (e.g. sig-none and access-token tests are code-flow only).
    private static array $excludedForProfile = [
        TestInfo::PROFILE_BASIC_CODE => [
            RpTest\NonceRequestParameter\RpNonceUnlessCodeFlowTest::class,
        ],
        TestInfo::PROFILE_CONFIGURATION => [
            RpTest\NonceRequestParameter\RpNonceUnlessCodeFlowTest::class,
        ],
        TestInfo::PROFILE_DYNAMIC => [
            RpTest\NonceRequestParameter\RpNonceUnlessCodeFlowTest::class,
        ],
        TestInfo::PROFILE_HYBRID_CODE_IDTOKEN => [
            RpTest\IdToken\RpIdTokenSigNoneTest::class,
        ],
        TestInfo::PROFILE_HYBRID_CODE_TOKEN => [
            RpTest\IdToken\RpIdTokenSigNoneTest::class,
        ],
        TestInfo::PROFILE_HYBRID_CODE_IDTOKEN_TOKEN => [
            RpTest\IdToken\RpIdTokenSigNoneTest::class,
        ],
        TestInfo::PROFILE_IMPLICIT_IDTOKEN => [
            RpTest\IdToken\RpIdTokenSigNoneTest::class,
            RpTest\ScopeRequestParameter\RpScopeUserinfoClaimsTest::class,
            RpTest\ClientAuthentication\RpTokenEndpointClientSecretBasicTest::class,
        ],
        TestInfo::PROFILE_IMPLICIT_IDTOKEN_TOKEN => [
            RpTest\IdToken\RpIdTokenSigNoneTest::class,
        ],
    ];

    public function getTests(string $profile): array
    {
        $classes = self::$testMap[$profile] ?? [];

        if (\in_array($profile, self::$baseProfiles, true)) {
            $classes = array_merge($classes, self::$baseTests);
        }

        $exclude = self::$excludedForProfile[$profile] ?? [];
        if ($exclude !== []) {
            $classes = array_values(array_diff($classes, $exclude));
        }

        return array_map($this->container->get(...), $classes);
    }
}
