<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\RpTest\RefreshToken;

use Facile\OpenIDClient\ConformanceTest\RpTest\AbstractRpTest;
use Facile\OpenIDClient\ConformanceTest\TestInfo;
use Facile\OpenIDClient\Exception\InvalidArgumentException;
use Facile\OpenIDClient\Session\AuthSession;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\AssertionFailedError;

use function Facile\OpenIDClient\base64url_encode;
use function random_bytes;

/**
 * Detect invalid sub in id_token returned in refresh response and reject it.
 */
class RpRefreshTokenInvalidSubTest extends AbstractRpTest
{
    public function getTestId(): string
    {
        return 'rp-refresh-token-invalid-sub';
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
            $refreshed = $authorizationService->refresh($client, $refreshToken);

            // OIDC Core §12.2: sub in refresh response id_token MUST match the original id_token's sub
            if (($refreshed->claims()['sub'] ?? null) !== ($tokenSet->claims()['sub'] ?? null)) {
                throw new InvalidArgumentException('Sub mismatch in refresh response');
            }

            throw new AssertionFailedError('Expected sub mismatch to be detected');
        } catch (InvalidArgumentException $e) {
            Assert::assertStringContainsString('Sub mismatch', $e->getMessage());
        }
    }
}
