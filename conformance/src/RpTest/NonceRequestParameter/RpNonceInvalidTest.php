<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\RpTest\NonceRequestParameter;

use Facile\OpenIDClient\ConformanceTest\RpTest\AbstractRpTest;
use Facile\OpenIDClient\ConformanceTest\TestInfo;
use Facile\OpenIDClient\Session\AuthSession;
use PHPUnit\Framework\Assert;
use Facile\JoseVerifier\Exception\InvalidTokenExceptionInterface;
use PHPUnit\Framework\AssertionFailedError;
use Throwable;

use function Facile\OpenIDClient\base64url_encode;
use function random_bytes;

class RpNonceInvalidTest extends AbstractRpTest
{
    public function getTestId(): string
    {
        return 'rp-nonce-invalid';
    }

    public function execute(TestInfo $testInfo): void
    {
        $client = $this->registerClient($testInfo);

        $authorizationService = $this->authorizationService();
        $userInfoService = $this->userInfoService();
        $nonce = base64url_encode(random_bytes(32));
        $authSession = AuthSession::fromArray(['nonce' => $nonce]);

        $uri = $authorizationService->getAuthorizationUri($client, [
            'response_type' => $testInfo->getResponseType(),
            'nonce' => $nonce,
        ]);
        // Simulate a redirect and create the server request
        $serverRequest = $this->simulateAuthRedirect($uri);

        try {
            $params = $authorizationService->getCallbackParams($serverRequest, $client);
            $tokenSet = $authorizationService->callback($client, $params, null, $authSession);
            $accessToken = $tokenSet->getAccessToken();

            if ($accessToken) {
                $userInfoService->getUserInfo($client, $tokenSet);
            }

            throw new AssertionFailedError('No assertion');
        } catch (Throwable $e) {
            Assert::assertInstanceOf(InvalidTokenExceptionInterface::class, $e);
        }
    }
}
