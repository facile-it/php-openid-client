<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\Service;

use Facile\OpenIDClient\Client\ClientInterface as OpenIDClient;
use Facile\OpenIDClient\Exception\InvalidArgumentException;
use Facile\OpenIDClient\Exception\OAuth2Exception;
use Facile\OpenIDClient\Exception\RuntimeException;
use Facile\OpenIDClient\Session\AuthSessionInterface;
use Facile\OpenIDClient\Token\IdTokenVerifierBuilderInterface;
use Facile\OpenIDClient\Token\TokenSetFactoryInterface;
use Facile\OpenIDClient\Token\TokenSetInterface;
use Facile\OpenIDClient\Token\TokenVerifierBuilderInterface;
use JsonSerializable;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;

use function array_filter;
use function array_merge;
use function Facile\OpenIDClient\base64url_decode;
use function Facile\OpenIDClient\get_endpoint_uri;
use function Facile\OpenIDClient\parse_callback_params;
use function Facile\OpenIDClient\parse_metadata_response;
use function http_build_query;
use function json_encode;

/**
 * OAuth 2.0.
 *
 * @see https://tools.ietf.org/html/rfc6749 RFC 6749
 *
 * @psalm-api
 *
 * @psalm-import-type TokenSetAttributesType from TokenSetInterface
 * @psalm-import-type TokenSetClaimsType from TokenSetInterface
 * @psalm-import-type OAuth2ErrorType from OAuth2Exception
 *
 * @psalm-type AuthorizationResponseObjectType = array{}&array{
 *     response: string,
 * }
 * @psalm-type AuthorizationResponseType = array{}&array{
 *     code?: string,
 *     access_token?: string,
 *     token_type?: string,
 *     expires_in?: int,
 *     scope?: string,
 *     state?: string,
 *     code_verifier?: string,
 *     redirect_uri?: string
 * }
 * @psalm-type CallbackParamsType = array<string, mixed>
 */
final readonly class AuthorizationService
{
    public function __construct(
        private TokenSetFactoryInterface $tokenSetFactory,
        private ClientInterface $client,
        private RequestFactoryInterface $requestFactory,
        private IdTokenVerifierBuilderInterface $idTokenVerifierBuilder,
        private TokenVerifierBuilderInterface $responseVerifierBuilder,
    ) {}

    /**
     * @param array<string, mixed> $params
     *
     * @psalm-param array<string, mixed> $params
     */
    public function getAuthorizationUri(OpenIDClient $client, array $params = []): string
    {
        $clientMetadata = $client->getMetadata();
        $issuerMetadata = $client->getIssuer()->getMetadata();
        $endpointUri = $issuerMetadata->getAuthorizationEndpoint();

        $params = array_merge([
            'client_id' => $clientMetadata->getClientId(),
            'scope' => 'openid',
            'response_type' => $clientMetadata->getResponseTypes()[0] ?? 'code',
            'redirect_uri' => $clientMetadata->getRedirectUris()[0] ?? null,
        ], $params);

        $params = array_filter($params, static fn($value): bool => null !== $value);

        /**
         * @var mixed $value
         */
        foreach ($params as $key => $value) {
            if (null === $value) {
                unset($params[$key]);
            } elseif ('claims' === $key && (\is_array($value) || $value instanceof JsonSerializable)) {
                $params['claims'] = json_encode($value, \JSON_THROW_ON_ERROR);
            } elseif (! \is_string($value)) {
                $params[$key] = (string) $value;
            }
        }

        if (! \array_key_exists('nonce', $params) && 'code' !== ($params['response_type'] ?? '')) {
            throw new InvalidArgumentException('nonce MUST be provided for implicit and hybrid flows');
        }

        // Support Authorization Endpoint uris with query params
        $splitUrl = explode('?', $endpointUri, 2);
        if (isset($splitUrl[1])) {
            parse_str($splitUrl[1], $existingParameters);
            $params = array_merge($existingParameters, $params);
        }

        return $splitUrl[0] . '?' . http_build_query($params);
    }

    /**
     * @throws OAuth2Exception
     *
     * @return array<string, mixed>
     *
     * @psalm-return TokenSetAttributesType
     */
    public function getCallbackParams(ServerRequestInterface $serverRequest, OpenIDClient $client): array
    {
        return $this->processResponseParams($client, parse_callback_params($serverRequest));
    }

    /**
     * @param array<string, mixed> $params
     *
     * @psalm-param TokenSetAttributesType $params
     */
    public function callback(
        OpenIDClient $client,
        array $params,
        ?string $redirectUri = null,
        ?AuthSessionInterface $authSession = null,
        ?int $maxAge = null,
    ): TokenSetInterface {
        $allowedParams = ['code', 'state', 'token_type', 'access_token', 'id_token', 'refresh_token', 'expires_in', 'code_verifier'];
        /** @psalm-var TokenSetAttributesType $safeParams */
        $safeParams = array_intersect_key(
            $params,
            array_fill_keys($allowedParams, true),
        );

        // RFC 6749 §10.12: the client must mitigate CSRF by comparing the
        // state value returned on the callback with the one it sent. The
        // check is skipped when the session carries no state (applications
        // that manage state themselves).
        $sessionState = $authSession?->getState();
        if (null !== $sessionState && ! hash_equals($sessionState, $safeParams['state'] ?? '')) {
            throw new InvalidArgumentException('State mismatch');
        }

        $tokenSet = $this->tokenSetFactory->fromArray($safeParams);

        $idToken = $tokenSet->getIdToken();

        if (null !== $idToken) {
            /** @psalm-var TokenSetClaimsType $claims */
            $claims = $this->idTokenVerifierBuilder->build($client)
                ->withState($authSession?->getState())
                ->withCode($tokenSet->getCode())
                ->withAccessToken($tokenSet->getAccessToken())
                ->withMaxAge($maxAge)
                ->withNonce($authSession?->getNonce())
                ->verify($idToken);
            $this->assertAtHashPresent($idToken, $claims, $tokenSet->getAccessToken());
            $this->assertCHashPresent($idToken, $claims, $tokenSet->getCode());
            $tokenSet = $tokenSet->withClaims($claims);
        }

        if (null === $tokenSet->getCode()) {
            return $tokenSet;
        }

        // get token
        return $this->fetchToken($client, $tokenSet, $redirectUri, $authSession, $maxAge);
    }

    /**
     * @throws OAuth2Exception
     */
    public function fetchToken(
        OpenIDClient $client,
        TokenSetInterface $tokenSet,
        ?string $redirectUri = null,
        ?AuthSessionInterface $authSession = null,
        ?int $maxAge = null,
    ): TokenSetInterface {
        $code = $tokenSet->getCode();

        if (null === $code) {
            throw new RuntimeException('Unable to fetch token without a code');
        }

        $redirectUri ??= $client->getMetadata()->getRedirectUris()[0] ?? null;

        if (null === $redirectUri) {
            throw new InvalidArgumentException('A redirect_uri should be provided');
        }

        $params = [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
        ];

        if ($authSession instanceof AuthSessionInterface && null !== $authSession->getCodeVerifier()) {
            $params['code_verifier'] = $authSession->getCodeVerifier();
        }

        $tokenSet = $this->grant($client, $params);

        $idToken = $tokenSet->getIdToken();

        if (null !== $idToken) {
            /** @psalm-var TokenSetClaimsType $claims */
            $claims = $this->idTokenVerifierBuilder->build($client)
                ->withState($authSession?->getState())
                ->withAccessToken($tokenSet->getAccessToken())
                ->withMaxAge($maxAge)
                ->withNonce($authSession?->getNonce())
                ->verify($idToken);
            $this->assertAtHashPresent($idToken, $claims, $tokenSet->getAccessToken());
            $tokenSet = $tokenSet->withClaims($claims);
        }

        return $tokenSet;
    }

    /**
     * @param array<string, mixed> $params
     */
    public function refresh(OpenIDClient $client, string $refreshToken, array $params = []): TokenSetInterface
    {
        $tokenSet = $this->grant($client, array_merge($params, [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
        ]));

        $idToken = $tokenSet->getIdToken();

        if (null === $idToken) {
            return $tokenSet;
        }

        $idToken = $tokenSet->getIdToken();

        if (null !== $idToken) {
            /** @psalm-var TokenSetClaimsType $claims */
            $claims = $this->idTokenVerifierBuilder->build($client)
                ->withAccessToken($tokenSet->getAccessToken())
                ->verify($idToken);
            $this->assertAtHashPresent($idToken, $claims, $tokenSet->getAccessToken());
            $tokenSet = $tokenSet->withClaims($claims);
        }

        return $tokenSet;
    }

    /**
     * @param array<string, mixed> $params
     *
     * @throws OAuth2Exception
     */
    public function grant(OpenIDClient $client, array $params = []): TokenSetInterface
    {
        $authMethod = $client->getAuthMethodFactory()
            ->create($client->getMetadata()->getTokenEndpointAuthMethod());

        $endpointUri = get_endpoint_uri($client, 'token_endpoint');

        $tokenRequest = $this->requestFactory->createRequest('POST', $endpointUri)
            ->withHeader('content-type', 'application/x-www-form-urlencoded');

        $tokenRequest = $authMethod->createRequest($tokenRequest, $client, $params);

        $httpClient = $client->getHttpClient() ?? $this->client;

        try {
            $response = $httpClient->sendRequest($tokenRequest);
        } catch (ClientExceptionInterface $e) {
            throw new RuntimeException('Unable to get token response', 0, $e);
        }

        $data = parse_metadata_response($response);
        $params = $this->processResponseParams($client, $data);

        return $this->tokenSetFactory->fromArray($params);
    }

    /**
     * @param array<string, mixed> $params
     *
     * @psalm-param array<string, mixed> $params
     *
     * @psalm-assert-if-true AuthorizationResponseObjectType $params
     */
    private function isAuthorizationResponseObject(array $params): bool
    {
        return \array_key_exists('response', $params);
    }

    /**
     * @param TokenSetClaimsType $claims
     *
     * Note: this defensive check is applied here because facile-it/php-jose-verifier's
     * IdTokenVerifier currently does not enforce at_hash as a mandatory claim when withAccessToken()
     * is provided. Ideally, this requirement should be implemented upstream in php-jose-verifier.
     */
    private function assertAtHashPresent(string $idToken, array $claims, ?string $accessToken): void
    {
        if (null === $accessToken) {
            return;
        }

        $header = explode('.', $idToken)[0] ?? '';
        /** @var array<string, mixed>|null $decoded */
        $decoded = json_decode(base64url_decode($header), true);
        if (\is_array($decoded) && 'none' === ($decoded['alg'] ?? null)) {
            return;
        }

        /** @psalm-suppress RedundantConditionGivenDocblockType */
        if (! \array_key_exists('at_hash', $claims)) {
            throw OAuth2Exception::fromParameters(['error' => 'invalid_token', 'error_description' => 'The id_token is missing the at_hash claim']);
        }
    }

    /**
     * @param TokenSetClaimsType $claims
     *
     * Note: this defensive check is applied here because facile-it/php-jose-verifier's
     * IdTokenVerifier currently does not enforce c_hash as a mandatory claim when withCode()
     * is provided (OIDC Core §3.3.2.11). Ideally, this requirement should be implemented upstream
     * in php-jose-verifier.
     */
    private function assertCHashPresent(string $idToken, array $claims, ?string $code): void
    {
        if (null === $code) {
            return;
        }

        $header = explode('.', $idToken)[0] ?? '';
        /** @var array<string, mixed>|null $decoded */
        $decoded = json_decode(base64url_decode($header), true);
        if (\is_array($decoded) && 'none' === ($decoded['alg'] ?? null)) {
            return;
        }

        /** @psalm-suppress RedundantConditionGivenDocblockType */
        if (! \array_key_exists('c_hash', $claims)) {
            throw OAuth2Exception::fromParameters(['error' => 'invalid_token', 'error_description' => 'The id_token is missing the c_hash claim']);
        }
    }

    /**
     * @param array<string, mixed> $params
     *
     * @psalm-param array<string, mixed> $params
     *
     * @throws OAuth2Exception
     *
     * @return array<string, mixed>
     *
     * @psalm-return TokenSetAttributesType
     */
    private function processResponseParams(OpenIDClient $client, array $params): array
    {
        if ($this->isAuthorizationResponseObject($params)) {
            $params = $this->responseVerifierBuilder->build($client)
                ->verify($params['response']);
        }

        if (OAuth2Exception::isOAuth2Error($params)) {
            throw OAuth2Exception::fromParameters($params);
        }

        /** @psalm-var TokenSetAttributesType $params */
        return $params;
    }
}
