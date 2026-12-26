<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\RpTest\ResponseTypeAndResponseMode;

use Facile\OpenIDClient\ConformanceTest\RpTest\AbstractRpTest;
use Facile\OpenIDClient\ConformanceTest\TestInfo;
use PHPUnit\Framework\Assert;

class RPResponseTypeCodeTest extends AbstractRpTest
{
    public function getTestId(): string
    {
        return 'rp-response_type-code';
    }

    public function execute(TestInfo $testInfo): void
    {
        $client = $this->registerClient($testInfo);

        Assert::assertSame('code', $testInfo->getResponseType());

        // Get authorization redirect uri
        $authorizationService = $this->authorizationService();
        $uri = $authorizationService->getAuthorizationUri($client, ['response_type' => $testInfo->getResponseType()]);
        // Simulate a redirect and create the server request
        $serverRequest = $this->simulateAuthRedirect($uri);

        $params = $authorizationService->getCallbackParams($serverRequest, $client);

        Assert::assertArrayHasKey('code', $params);

        // Exchange the authorization code for tokens
        $tokenSet = $authorizationService->callback($client, $params);

        Assert::assertNotNull($tokenSet->getAccessToken());

        // The suite expects a userinfo request for the openid scope
        $userInfo = $this->userInfoService()->getUserInfo($client, $tokenSet);

        Assert::assertArrayHasKey('sub', $userInfo);
    }
}
