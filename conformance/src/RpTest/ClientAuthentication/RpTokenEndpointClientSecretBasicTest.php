<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\RpTest\ClientAuthentication;

use Facile\OpenIDClient\ConformanceTest\RpTest\AbstractRpTest;
use Facile\OpenIDClient\ConformanceTest\TestInfo;
use PHPUnit\Framework\Assert;

use function Facile\OpenIDClient\base64url_encode;
use function random_bytes;

/**
 * Use the 'client_secret_basic' method to authenticate at the Authorization Server when using the token endpoint.
 *
 * A Token Response, containing an ID token.
 */
class RpTokenEndpointClientSecretBasicTest extends AbstractRpTest
{
    public function getTestId(): string
    {
        return 'rp-token_endpoint-client_secret_basic';
    }

    public function execute(TestInfo $testInfo): void
    {
        $client = $this->registerClient($testInfo, [
            'token_endpoint_auth_method' => 'client_secret_basic',
        ]);

        $authorizationService = $this->authorizationService();

        $uri = $authorizationService->getAuthorizationUri($client, [
            'response_type' => $testInfo->getResponseType(),
            'nonce' => base64url_encode(random_bytes(32)),
        ]);

        // Simulate a redirect and create the server request
        $serverRequest = $this->simulateAuthRedirect($uri);

        $params = $authorizationService->getCallbackParams($serverRequest, $client);

        $tokenSet = $authorizationService->callback($client, $params);

        Assert::assertNotNull($tokenSet->getIdToken());

        // The suite module waits for a userinfo request before it can finish
        $userInfo = $this->userInfoService()->getUserInfo($client, $tokenSet);

        Assert::assertArrayHasKey('sub', $userInfo);
    }
}
