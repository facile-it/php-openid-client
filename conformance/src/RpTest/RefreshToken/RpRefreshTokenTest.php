<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\RpTest\RefreshToken;

use Facile\OpenIDClient\ConformanceTest\RpTest\AbstractRpTest;
use Facile\OpenIDClient\ConformanceTest\TestInfo;
use Facile\OpenIDClient\Session\AuthSession;
use PHPUnit\Framework\Assert;

use function Facile\OpenIDClient\base64url_encode;
use function random_bytes;

/**
 * Obtain a refresh token, use it to get a new access token, and call userinfo.
 */
class RpRefreshTokenTest extends AbstractRpTest
{
    public function getTestId(): string
    {
        return 'rp-refresh-token';
    }

    public function execute(TestInfo $testInfo): void
    {
        $client = $this->registerClient($testInfo);

        $authorizationService = $this->authorizationService();
        $userInfoService = $this->userInfoService();

        $authSession = AuthSession::fromArray([
            'nonce' => base64url_encode(random_bytes(32)),
        ]);
        $uri = $authorizationService->getAuthorizationUri($client, [
            'scope' => 'openid offline_access',
            'response_type' => $testInfo->getResponseType(),
            'nonce' => $authSession->getNonce(),
        ]);

        $serverRequest = $this->simulateAuthRedirect($uri);
        $params = $authorizationService->getCallbackParams($serverRequest, $client);
        $tokenSet = $authorizationService->callback($client, $params, null, $authSession);

        $refreshToken = $tokenSet->getRefreshToken();
        Assert::assertNotNull($refreshToken, 'Expected refresh_token in token set');

        $refreshed = $authorizationService->refresh($client, $refreshToken);
        Assert::assertNotNull($refreshed->getAccessToken(), 'Expected new access_token from refresh');

        $userInfo = $userInfoService->getUserInfo($client, $refreshed);
        Assert::assertArrayHasKey('sub', $userInfo);
    }
}
