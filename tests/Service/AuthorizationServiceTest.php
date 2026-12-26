<?php

declare(strict_types=1);

namespace Facile\OpenIDClientTest\Service;

use Facile\OpenIDClient\AuthMethod\AuthMethodFactoryInterface;
use Facile\OpenIDClient\AuthMethod\AuthMethodInterface;
use Facile\OpenIDClient\Client\Client;
use Facile\OpenIDClient\Client\ClientInterface as OpenIDClient;
use Facile\OpenIDClient\Client\Metadata\ClientMetadata;
use Facile\OpenIDClient\Client\Metadata\ClientMetadataInterface;
use Facile\OpenIDClient\Issuer\IssuerInterface;
use Facile\OpenIDClient\Issuer\Metadata\IssuerMetadataInterface;
use Facile\OpenIDClient\Exception\InvalidArgumentException;
use Facile\OpenIDClient\Exception\OAuth2Exception;
use Facile\OpenIDClient\Service\AuthorizationService;
use Facile\OpenIDClient\Session\AuthSession;
use Facile\OpenIDClient\Token\IdTokenVerifierBuilderInterface;
use Facile\OpenIDClient\Token\TokenSetFactory;
use Facile\OpenIDClient\Token\TokenSetFactoryInterface;
use Facile\OpenIDClient\Token\TokenSetInterface;
use Facile\OpenIDClient\Token\TokenVerifierBuilderInterface;
use Facile\OpenIDClientTest\TestCase;
use Prophecy\Argument;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

use function Facile\OpenIDClient\base64url_encode;
use function json_encode;

class AuthorizationServiceTest extends TestCase
{
    public function testGetAuthorizationUri(): void
    {
        $tokenSetFactory = $this->prophesize(TokenSetFactoryInterface::class);
        $client = $this->prophesize(ClientInterface::class);
        $requestFactory = $this->prophesize(RequestFactoryInterface::class);
        $idTokenVerifierBuilder = $this->prophesize(IdTokenVerifierBuilderInterface::class);
        $tokenVerifierBuilder = $this->prophesize(TokenVerifierBuilderInterface::class);

        $service = new AuthorizationService(
            $tokenSetFactory->reveal(),
            $client->reveal(),
            $requestFactory->reveal(),
            $idTokenVerifierBuilder->reveal(),
            $tokenVerifierBuilder->reveal(),
        );

        $openIdClient = $this->prophesize(OpenIDClient::class);
        $clientMetadata = $this->prophesize(ClientMetadataInterface::class);
        $issuer = $this->prophesize(IssuerInterface::class);
        $issuerMetadata = $this->prophesize(IssuerMetadataInterface::class);

        $openIdClient->getIssuer()->willReturn($issuer->reveal());
        $openIdClient->getMetadata()->willReturn($clientMetadata->reveal());
        $openIdClient->getHttpClient()->willReturn(null);
        $clientMetadata->getClientId()->willReturn('clientId');
        $clientMetadata->getResponseTypes()->willReturn(['code']);
        $clientMetadata->getRedirectUris()->willReturn(['redirect_uri_1']);
        $issuer->getMetadata()->willReturn($issuerMetadata);
        $issuerMetadata->getAuthorizationEndpoint()->willReturn('https://foo-endpoint');

        self::assertSame(
            'https://foo-endpoint?client_id=clientId&scope=openid&response_type=code&redirect_uri=redirect_uri_1',
            $service->getAuthorizationUri($openIdClient->reveal()),
        );
    }

    public function testGetAuthorizationUriWithParameters(): void
    {
        $tokenSetFactory = $this->prophesize(TokenSetFactoryInterface::class);
        $client = $this->prophesize(ClientInterface::class);
        $requestFactory = $this->prophesize(RequestFactoryInterface::class);
        $idTokenVerifierBuilder = $this->prophesize(IdTokenVerifierBuilderInterface::class);
        $tokenVerifierBuilder = $this->prophesize(TokenVerifierBuilderInterface::class);

        $service = new AuthorizationService(
            $tokenSetFactory->reveal(),
            $client->reveal(),
            $requestFactory->reveal(),
            $idTokenVerifierBuilder->reveal(),
            $tokenVerifierBuilder->reveal(),
        );

        $openIdClient = $this->prophesize(OpenIDClient::class);
        $clientMetadata = $this->prophesize(ClientMetadataInterface::class);
        $issuer = $this->prophesize(IssuerInterface::class);
        $issuerMetadata = $this->prophesize(IssuerMetadataInterface::class);

        $openIdClient->getIssuer()->willReturn($issuer->reveal());
        $openIdClient->getMetadata()->willReturn($clientMetadata->reveal());
        $openIdClient->getHttpClient()->willReturn(null);
        $clientMetadata->getClientId()->willReturn('clientId');
        $clientMetadata->getResponseTypes()->willReturn(['code']);
        $clientMetadata->getRedirectUris()->willReturn(['redirect_uri_1']);
        $issuer->getMetadata()->willReturn($issuerMetadata);
        $issuerMetadata->getAuthorizationEndpoint()->willReturn('https://foo-endpoint?param=value');

        self::assertSame(
            'https://foo-endpoint?param=value&client_id=clientId&scope=openid&response_type=code&redirect_uri=redirect_uri_1',
            $service->getAuthorizationUri($openIdClient->reveal()),
        );
    }

    public function testFetchTokenFromCode(): void
    {
        $tokenSetFactory = $this->prophesize(TokenSetFactoryInterface::class);
        $client = $this->prophesize(ClientInterface::class);
        $requestFactory = $this->prophesize(RequestFactoryInterface::class);
        $idTokenVerifierBuilder = $this->prophesize(IdTokenVerifierBuilderInterface::class);
        $tokenVerifierBuilder = $this->prophesize(TokenVerifierBuilderInterface::class);

        $service = new AuthorizationService(
            $tokenSetFactory->reveal(),
            $client->reveal(),
            $requestFactory->reveal(),
            $idTokenVerifierBuilder->reveal(),
            $tokenVerifierBuilder->reveal(),
        );

        $openIdClient = $this->prophesize(OpenIDClient::class);
        $openIdClient->getHttpClient()->willReturn(null);
        $metadata = $this->prophesize(ClientMetadataInterface::class);
        $authMethodFactory = $this->prophesize(AuthMethodFactoryInterface::class);
        $authMethod = $this->prophesize(AuthMethodInterface::class);
        $request = $this->prophesize(RequestInterface::class);
        $tokenRequest1 = $this->prophesize(RequestInterface::class);
        $tokenRequest2 = $this->prophesize(RequestInterface::class);
        $response = $this->prophesize(ResponseInterface::class);
        $stream = $this->prophesize(StreamInterface::class);
        $issuer = $this->prophesize(IssuerInterface::class);
        $issuerMetadata = $this->prophesize(IssuerMetadataInterface::class);

        $claims = [
            'grant_type' => 'authorization_code',
            'code' => 'foo-code',
            'redirect_uri' => 'redirect-uri',
        ];

        $requestFactory->createRequest('POST', 'token-endpoint')
            ->willReturn($request->reveal());
        $request->withHeader('content-type', 'application/x-www-form-urlencoded')
            ->willReturn($tokenRequest1->reveal());
        $openIdClient->getIssuer()->willReturn($issuer->reveal());
        $issuer->getMetadata()->willReturn($issuerMetadata->reveal());
        $issuerMetadata->getTokenEndpoint()->willReturn('token-endpoint');
        $issuerMetadata->get('token_endpoint')->willReturn('token-endpoint');
        $openIdClient->getMetadata()->willReturn($metadata->reveal());
        $openIdClient->getAuthMethodFactory()->willReturn($authMethodFactory->reveal());
        $metadata->getTokenEndpointAuthMethod()->willReturn('auth-method');
        $metadata->get('token_endpoint_auth_method')->willReturn('auth-method');
        $authMethodFactory->create('auth-method')->willReturn($authMethod->reveal());
        $authMethod->createRequest(
            $tokenRequest1->reveal(),
            $openIdClient->reveal(),
            $claims,
        )
            ->willReturn($tokenRequest2->reveal());

        $client->sendRequest($tokenRequest2->reveal())
            ->willReturn($response->reveal());
        $response->getStatusCode()->willReturn(200);
        $response->getBody()->willReturn($stream->reveal());
        $stream->__toString()->willReturn('{"foo":"bar"}');

        $tokenSet = $this->prophesize(TokenSetInterface::class);
        $tokenSetFactory->fromArray(['foo' => 'bar'])->willReturn($tokenSet->reveal());

        self::assertSame($tokenSet->reveal(), $service->grant($openIdClient->reveal(), $claims));
    }

    public function testCallbackShouldNotProcessUnknownParams(): void
    {
        $tokenSetFactory = $this->prophesize(TokenSetFactoryInterface::class);
        $client = $this->prophesize(ClientInterface::class);
        $requestFactory = $this->prophesize(RequestFactoryInterface::class);
        $idTokenVerifierBuilder = $this->prophesize(IdTokenVerifierBuilderInterface::class);
        $tokenVerifierBuilder = $this->prophesize(TokenVerifierBuilderInterface::class);

        $service = new AuthorizationService(
            $tokenSetFactory->reveal(),
            $client->reveal(),
            $requestFactory->reveal(),
            $idTokenVerifierBuilder->reveal(),
            $tokenVerifierBuilder->reveal(),
        );

        $issuer = $this->prophesize(IssuerInterface::class);
        $clientMetadata = ClientMetadata::fromArray([
            'client_id' => 'foobar',
            'client_secret' => 'secret',
            'redirect_uris' => [
                'http://localhost/callback',
            ],
        ]);
        $client = new Client(
            $issuer->reveal(),
            $clientMetadata,
        );

        $tokenSet = $this->prophesize(TokenSetInterface::class);
        $tokenSetFactory->fromArray([])->shouldBeCalled()->willReturn($tokenSet->reveal());

        // Build poc request
        $body = 'claims[iss]=foobar&claims[sub]=adminuser1'; // forge arbitrary claims
        $headers = ['test' => 'test'];
        $serverRequest = new \GuzzleHttp\Psr7\ServerRequest('POST', 'http://127.0.0.1:8082', $headers, $body);

        $callbackParams = $service->getCallbackParams($serverRequest, $client);
        $tokenSetResult = $service->callback($client, $callbackParams); // tokenSet contains forged claims

        $this->assertSame($tokenSetResult, $tokenSet->reveal());
    }

    /**
     * Builds an AuthorizationService wired for the authorization-code
     * callback flow: the token endpoint answers with a token set that has
     * no id_token, so callback() ends after fetchToken() without touching
     * the ID token verifier.
     *
     * @return array{AuthorizationService, OpenIDClient, AuthSession}
     */
    private function prepareCodeFlowCallback(): array
    {
        $tokenSetFactory = $this->prophesize(TokenSetFactoryInterface::class);
        $httpClient = $this->prophesize(ClientInterface::class);
        $requestFactory = $this->prophesize(RequestFactoryInterface::class);

        $service = new AuthorizationService(
            $tokenSetFactory->reveal(),
            $httpClient->reveal(),
            $requestFactory->reveal(),
            $this->prophesize(IdTokenVerifierBuilderInterface::class)->reveal(),
            $this->prophesize(TokenVerifierBuilderInterface::class)->reveal(),
        );

        $openIdClient = $this->prophesize(OpenIDClient::class);
        $clientMetadata = $this->prophesize(ClientMetadataInterface::class);
        $issuer = $this->prophesize(IssuerInterface::class);
        $issuerMetadata = $this->prophesize(IssuerMetadataInterface::class);
        $authMethodFactory = $this->prophesize(AuthMethodFactoryInterface::class);
        $authMethod = $this->prophesize(AuthMethodInterface::class);
        $request = $this->prophesize(RequestInterface::class);
        $body = $this->prophesize(StreamInterface::class);
        $response = $this->prophesize(ResponseInterface::class);
        $responseBody = $this->prophesize(StreamInterface::class);

        $openIdClient->getIssuer()->willReturn($issuer->reveal());
        $openIdClient->getMetadata()->willReturn($clientMetadata->reveal());
        $openIdClient->getHttpClient()->willReturn($httpClient->reveal());
        $openIdClient->getAuthMethodFactory()->willReturn($authMethodFactory->reveal());
        $clientMetadata->getClientId()->willReturn('clientId');
        $clientMetadata->getTokenEndpointAuthMethod()->willReturn('none');
        $clientMetadata->get('token_endpoint_auth_method')->willReturn('none');
        $issuer->getMetadata()->willReturn($issuerMetadata->reveal());
        $issuerMetadata->get('token_endpoint')->willReturn('https://op/token');
        $authMethodFactory->create('none')->willReturn($authMethod->reveal());

        $requestFactory->createRequest('POST', 'https://op/token')->willReturn($request->reveal());
        $request->withHeader('content-type', 'application/x-www-form-urlencoded')->willReturn($request->reveal());
        $request->getBody()->willReturn($body->reveal());
        $body->write(Argument::any())->willReturn(null);
        $authMethod->createRequest($request->reveal(), $openIdClient->reveal(), Argument::type('array'))->willReturn($request->reveal());

        $response->getStatusCode()->willReturn(200);
        $response->getBody()->willReturn($responseBody->reveal());
        $responseBody->__toString()->willReturn('{"access_token": "the-access-token","token_type":"Bearer","expires_in":3600}');
        $httpClient->sendRequest($request->reveal())->willReturn($response->reveal());

        $tokenSetFactory->fromArray(Argument::type('array'))->will(
            static fn(array $args): TokenSetInterface => (new TokenSetFactory())->fromArray($args[0]),
        );

        return [$service, $openIdClient->reveal(), new AuthSession()];
    }

    /**
     * Regression test for the missing state validation in callback().
     *
     * RFC 6749 §10.12 (Cross-Site Request Forgery): the client mitigates the
     * attack by comparing the `state` value returned on the callback with
     * the one it sent; OpenID Connect Core 1.0 §3.1.2.1 defines `state` as
     * the opaque value that maintains state between the request and the
     * callback. AuthorizationService::callback() stores the response state
     * in the token set but never compares it with AuthSession::getState(),
     * so a forged callback (login CSRF) is accepted whenever no
     * id_token/nonce check intervenes.
     */
    public function testCallbackRejectsStateMismatch(): void
    {
        [$service, $openIdClient, $session] = $this->prepareCodeFlowCallback();
        $session->setState('session-state');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('State mismatch');

        $service->callback($openIdClient, ['code' => 'the-code', 'state' => 'other-state'], 'https://app/callback', $session);
    }

    /**
     * Guard test: a callback whose state matches the session state is
     * accepted (this must keep working after the fix).
     */
    public function testCallbackAcceptsMatchingState(): void
    {
        [$service, $openIdClient, $session] = $this->prepareCodeFlowCallback();
        $session->setState('same-state');

        $tokenSet = $service->callback($openIdClient, ['code' => 'the-code', 'state' => 'same-state'], 'https://app/callback', $session);

        self::assertSame('the-access-token', $tokenSet->getAccessToken());
    }

    /**
     * Guard test: when the session carries no state (applications not using
     * SessionCookieMiddleware manage state themselves), the check is skipped
     * and the callback is not rejected.
     */
    public function testCallbackSkipsStateCheckWhenSessionHasNoState(): void
    {
        [$service, $openIdClient, $session] = $this->prepareCodeFlowCallback();

        $tokenSet = $service->callback($openIdClient, ['code' => 'the-code', 'state' => 'whatever'], 'https://app/callback', $session);

        self::assertSame('the-access-token', $tokenSet->getAccessToken());
    }

    public function testCallbackRejectsMissingCHashWhenCodeAndIdTokenPresent(): void
    {
        $tokenSetFactory = $this->prophesize(TokenSetFactoryInterface::class);
        $httpClient = $this->prophesize(ClientInterface::class);
        $requestFactory = $this->prophesize(RequestFactoryInterface::class);
        $idTokenVerifierBuilder = $this->prophesize(IdTokenVerifierBuilderInterface::class);
        $idTokenVerifier = $this->prophesize(\Facile\JoseVerifier\IdTokenVerifierInterface::class);

        $service = new AuthorizationService(
            $tokenSetFactory->reveal(),
            $httpClient->reveal(),
            $requestFactory->reveal(),
            $idTokenVerifierBuilder->reveal(),
            $this->prophesize(TokenVerifierBuilderInterface::class)->reveal(),
        );

        $openIdClient = $this->prophesize(OpenIDClient::class);
        $tokenSetFactory->fromArray(Argument::type('array'))->will(
            static fn(array $args): TokenSetInterface => (new TokenSetFactory())->fromArray($args[0]),
        );

        $header = base64url_encode((string) json_encode(['alg' => 'RS256']));
        $payload = base64url_encode((string) json_encode(['sub' => 'user123', 'iss' => 'https://op']));
        $fakeIdToken = $header . '.' . $payload . '.signature';

        $idTokenVerifierBuilder->build($openIdClient->reveal())->willReturn($idTokenVerifier->reveal());
        $idTokenVerifier->withState(Argument::any())->willReturn($idTokenVerifier->reveal());
        $idTokenVerifier->withCode('the-code')->willReturn($idTokenVerifier->reveal());
        $idTokenVerifier->withAccessToken(Argument::any())->willReturn($idTokenVerifier->reveal());
        $idTokenVerifier->withMaxAge(Argument::any())->willReturn($idTokenVerifier->reveal());
        $idTokenVerifier->withNonce(Argument::any())->willReturn($idTokenVerifier->reveal());
        $idTokenVerifier->verify($fakeIdToken)->willReturn(['sub' => 'user123', 'iss' => 'https://op']);

        $this->expectException(OAuth2Exception::class);
        $this->expectExceptionMessage('The id_token is missing the c_hash claim');

        $service->callback($openIdClient->reveal(), ['code' => 'the-code', 'id_token' => $fakeIdToken]);
    }

    public function testCallbackAllowsMissingCHashWhenAlgIsNone(): void
    {
        $tokenSetFactory = $this->prophesize(TokenSetFactoryInterface::class);
        $httpClient = $this->prophesize(ClientInterface::class);
        $requestFactory = $this->prophesize(RequestFactoryInterface::class);
        $idTokenVerifierBuilder = $this->prophesize(IdTokenVerifierBuilderInterface::class);
        $idTokenVerifier = $this->prophesize(\Facile\JoseVerifier\IdTokenVerifierInterface::class);

        $service = new AuthorizationService(
            $tokenSetFactory->reveal(),
            $httpClient->reveal(),
            $requestFactory->reveal(),
            $idTokenVerifierBuilder->reveal(),
            $this->prophesize(TokenVerifierBuilderInterface::class)->reveal(),
        );

        $openIdClient = $this->prophesize(OpenIDClient::class);
        $tokenSetFactory->fromArray(Argument::type('array'))->will(
            static fn(array $args): TokenSetInterface => (new TokenSetFactory())->fromArray($args[0]),
        );

        $header = base64url_encode((string) json_encode(['alg' => 'none']));
        $payload = base64url_encode((string) json_encode(['sub' => 'user123', 'iss' => 'https://op']));
        $fakeIdToken = $header . '.' . $payload . '.';

        $idTokenVerifierBuilder->build($openIdClient->reveal())->willReturn($idTokenVerifier->reveal());
        $idTokenVerifier->withState(Argument::any())->willReturn($idTokenVerifier->reveal());
        $idTokenVerifier->withCode(null)->willReturn($idTokenVerifier->reveal());
        $idTokenVerifier->withAccessToken(Argument::any())->willReturn($idTokenVerifier->reveal());
        $idTokenVerifier->withMaxAge(Argument::any())->willReturn($idTokenVerifier->reveal());
        $idTokenVerifier->withNonce(Argument::any())->willReturn($idTokenVerifier->reveal());
        $idTokenVerifier->verify($fakeIdToken)->willReturn(['sub' => 'user123', 'iss' => 'https://op']);

        $tokenSet = $service->callback($openIdClient->reveal(), ['id_token' => $fakeIdToken]);

        self::assertSame($fakeIdToken, $tokenSet->getIdToken());
    }
}
