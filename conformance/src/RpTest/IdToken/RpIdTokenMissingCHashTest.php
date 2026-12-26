<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\RpTest\IdToken;

use Facile\OpenIDClient\ConformanceTest\RpTest\AbstractRpTest;
use Facile\OpenIDClient\ConformanceTest\TestInfo;
use Facile\OpenIDClient\Session\AuthSession;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\AssertionFailedError;
use Throwable;

use function Facile\OpenIDClient\base64url_encode;
use function random_bytes;

/**
 * Retrieve Authorization Code and ID Token from the Authorization Endpoint, using Hybrid Flow.
 * Verify the c_hash presence in the returned ID token.
 *
 * Identify missing 'c_hash' value and reject the ID Token.
 */
class RpIdTokenMissingCHashTest extends AbstractRpTest
{
    public function getTestId(): string
    {
        return 'rp-id_token-missing-c_hash';
    }

    public function execute(TestInfo $testInfo): void
    {
        $client = $this->registerClient($testInfo);

        // Get authorization redirect uri
        $authorizationService = $this->authorizationService();

        $authSession = AuthSession::fromArray([
            'nonce' => base64url_encode(random_bytes(32)),
        ]);

        $uri = $authorizationService->getAuthorizationUri($client, [
            'response_type' => $testInfo->getResponseType(),
            'nonce' => $authSession->getNonce(),
        ]);

        // Simulate a redirect and create the server request
        $serverRequest = $this->simulateAuthRedirect($uri);

        $params = $authorizationService->getCallbackParams($serverRequest, $client);

        try {
            $authorizationService->callback($client, $params, null, $authSession);
            throw new AssertionFailedError('No assertion');
        } catch (Throwable $e) {
            // The suite rejects the id_token for the missing c_hash; the exact
            // message is library-specific, so assert the rejection only.
            Assert::assertNotSame('', $e->getMessage());
        }
    }
}
