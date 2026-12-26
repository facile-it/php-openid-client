<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\RpTest\ClaimsTypes;

use Facile\OpenIDClient\Claims\AggregateParser;
use Facile\OpenIDClient\ConformanceTest\RpTest\AbstractRpTest;
use Facile\OpenIDClient\ConformanceTest\TestInfo;
use Facile\OpenIDClient\Session\AuthSession;
use PHPUnit\Framework\Assert;

use function Facile\OpenIDClient\base64url_encode;
use function random_bytes;

/**
 * Make a UserInfo Request and read the Aggregated Claims.
 *
 * Understand the aggregated claims in the UserInfo Response.
 */
class RPClaimsAggregatedTest extends AbstractRpTest
{
    public function getTestId(): string
    {
        return 'rp-claims-aggregated';
    }

    public function execute(TestInfo $testInfo): void
    {
        $client = $this->registerClient($testInfo);

        $authorizationService = $this->authorizationService();
        $userInfoService = $this->userInfoService();
        $aggregatedClaims = new AggregateParser(allowUnsecuredClaimSources: true);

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
        $tokenSet = $authorizationService->callback($client, $params, null, $authSession);

        $userInfo = $userInfoService->getUserInfo($client, $tokenSet);
        $aggregated = $aggregatedClaims->unpack($client, $userInfo);

        Assert::assertArrayHasKey('address', $aggregated);
        Assert::assertArrayHasKey('phone_number', $aggregated);

        Assert::assertSame('+1 (310) 123-4567', $aggregated['phone_number']);
        Assert::assertIsArray($aggregated['address']);
        Assert::assertSame('Los Angeles', $aggregated['address']['locality'] ?? null);
    }
}
