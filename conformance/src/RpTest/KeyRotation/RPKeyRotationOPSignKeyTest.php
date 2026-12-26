<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\RpTest\KeyRotation;

use Facile\OpenIDClient\ConformanceTest\RpTest\AbstractRpTest;
use Facile\OpenIDClient\ConformanceTest\TestInfo;
use Facile\OpenIDClient\Session\AuthSession;
use PHPUnit\Framework\Assert;

use function Facile\OpenIDClient\base64url_encode;
use function random_bytes;

/**
 * Request an ID Token and verify its signature.
 * Will have to retrieve new keys from the OP to be able to verify the ID Token.
 *
 * Successfully verify the ID Token signature, fetching the rotated signing keys if the 'kid' claim in the
 * JOSE header is unknown.
 */
class RPKeyRotationOPSignKeyTest extends AbstractRpTest
{
    public function getTestId(): string
    {
        return 'rp-key-rotation-op-sign-key';
    }

    public function execute(TestInfo $testInfo): void
    {
        $client = $this->registerClient($testInfo);

        // Get authorization redirect uri
        $authorizationService = $this->authorizationService();

        $authSession = AuthSession::fromArray([
            'state' => base64url_encode(random_bytes(32)),
            'nonce' => base64url_encode(random_bytes(32)),
        ]);
        $uri = $authorizationService->getAuthorizationUri($client, [
            'state' => $authSession->getState(),
            'nonce' => $authSession->getNonce(),
        ]);

        // Simulate a redirect and create the server request
        $serverRequest = $this->simulateAuthRedirect($uri);

        $params = $authorizationService->getCallbackParams($serverRequest, $client);
        $tokenSet = $authorizationService->callback($client, $params, null, $authSession);

        Assert::assertNotNull($tokenSet->getIdToken());

        if (null !== $tokenSet->getAccessToken()) {
            $userInfo = $this->userInfoService()->getUserInfo($client, $tokenSet);
            Assert::assertArrayHasKey('sub', $userInfo);
        }

        // 2nd id_token: register a fresh client against the existing instance
        // so the second token request carries new Basic credentials without
        // starting a new instance.
        $issuer = $this->issuerBuilder()->build($this->discoveryUrl($testInfo));
        $clientMetadata = \Facile\OpenIDClient\Client\Metadata\ClientMetadata::fromArray(
            $this->registrationService()->register($issuer, [
                'client_name' => 'php-openid-client/v1.x (https://github.com/facile-it/php-openid-client)',
                'redirect_uris' => [$this->redirectUri()],
                'contacts' => ['tvargiu@gmail.com'],
                'grant_types' => ['authorization_code', 'implicit'],
                'response_types' => [$testInfo->getResponseType()],
                'token_endpoint_auth_method' => 'client_secret_basic',
            ]),
        );
        $client = (new \Facile\OpenIDClient\Client\ClientBuilder())
            ->setIssuer($issuer)
            ->setClientMetadata($clientMetadata)
            ->setHttpClient($this->httpClient())
            ->build();

        $uri = $authorizationService->getAuthorizationUri($client, [
            'state' => $authSession->getState(),
            'nonce' => $authSession->getNonce(),
        ]);

        // Simulate a redirect and create the server request
        $serverRequest = $this->simulateAuthRedirect($uri);

        $params = $authorizationService->getCallbackParams($serverRequest, $client);
        $tokenSet = $authorizationService->callback($client, $params, null, $authSession);

        Assert::assertNotNull($tokenSet->getIdToken());

        if (null !== $tokenSet->getAccessToken()) {
            $userInfo = $this->userInfoService()->getUserInfo($client, $tokenSet);
            Assert::assertArrayHasKey('sub', $userInfo);
        }
    }
}
