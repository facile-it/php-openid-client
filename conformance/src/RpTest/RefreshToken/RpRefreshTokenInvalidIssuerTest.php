<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\RpTest\RefreshToken;

use Facile\JoseVerifier\Exception\InvalidTokenExceptionInterface;
use Facile\OpenIDClient\ConformanceTest\RpTest\AbstractRpTest;
use Facile\OpenIDClient\ConformanceTest\TestInfo;
use Facile\OpenIDClient\Session\AuthSession;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\AssertionFailedError;
use Throwable;

use function Facile\OpenIDClient\base64url_encode;
use function random_bytes;

/**
 * Detect invalid iss in id_token returned in refresh response and reject it.
 */
class RpRefreshTokenInvalidIssuerTest extends AbstractRpTest
{
    public function getTestId(): string
    {
        return 'rp-refresh-token-invalid-issuer';
    }

    public function execute(TestInfo $testInfo): void
    {
        $client = $this->registerClient($testInfo);

        $authorizationService = $this->authorizationService();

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
        Assert::assertNotNull($refreshToken);

        try {
            $authorizationService->refresh($client, $refreshToken);
            throw new AssertionFailedError('Expected invalid issuer to be rejected');
        } catch (Throwable $e) {
            Assert::assertInstanceOf(InvalidTokenExceptionInterface::class, $e);
        }
    }
}
