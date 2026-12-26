<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\RpTest\ScopeRequestParameter;

use Facile\OpenIDClient\ConformanceTest\RpTest\AbstractRpTest;
use Facile\OpenIDClient\ConformanceTest\TestInfo;
use Facile\OpenIDClient\Session\AuthSession;
use PHPUnit\Framework\Assert;

use function explode;
use function Facile\OpenIDClient\base64url_decode;
use function Facile\OpenIDClient\base64url_encode;
use function json_decode;
use function random_bytes;

class RpScopeUserinfoClaimsTest extends AbstractRpTest
{
    public function getTestId(): string
    {
        return 'rp-scope-userinfo-claims';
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
            'scope' => 'openid email',
            'response_type' => $testInfo->getResponseType(),
            'nonce' => $authSession->getNonce(),
        ]);

        // Simulate a redirect and create the server request
        $serverRequest = $this->simulateAuthRedirect($uri);

        $params = $authorizationService->getCallbackParams($serverRequest, $client);

        $tokenSet = $authorizationService->callback($client, $params, null, $authSession);

        $idToken = $tokenSet->getIdToken();
        $accessToken = $tokenSet->getAccessToken();

        if ($accessToken) {
            $userInfo = $userInfoService->getUserInfo($client, $tokenSet);
        } elseif ($idToken) {
            $userInfo = json_decode(base64url_decode(explode('.', $idToken)[1]), true);
        } else {
            Assert::fail('token set carries neither access_token nor id_token');
        }

        Assert::assertArrayHasKey('email', $userInfo);
    }
}
