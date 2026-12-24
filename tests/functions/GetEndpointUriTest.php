<?php

declare(strict_types=1);

namespace Facile\OpenIDClientTest\functions;

use Facile\OpenIDClient\Client\ClientInterface as OpenIDClient;
use Facile\OpenIDClient\Client\Metadata\ClientMetadataInterface;
use Facile\OpenIDClient\Issuer\IssuerInterface;
use Facile\OpenIDClient\Issuer\Metadata\IssuerMetadataInterface;
use Facile\OpenIDClientTest\TestCase;

use function Facile\OpenIDClient\get_endpoint_uri;

/**
 * Regression tests for get_endpoint_uri() mTLS endpoint alias lookup.
 *
 * RFC 8705 §5 (mtls_endpoint_aliases): an OAuth client intending to do
 * mutual TLS MUST use the alias URL of the endpoint within
 * "mtls_endpoint_aliases", in preference to the endpoint URL of the same
 * name at the top level of the metadata; when the endpoint is not present
 * in the aliases, the client uses the conventional endpoint URL.
 *
 * get_endpoint_uri() read the auth method from the per-endpoint metadata
 * key but looked the alias up with the hard-coded 'token_endpoint' key, so
 * for introspection and revocation endpoints configured with a
 * tls_client_auth method the request was sent to the token endpoint alias
 * (or, when that alias was missing, silently to the plain endpoint).
 */
final class GetEndpointUriTest extends TestCase
{
    /**
     * @param array<string, mixed> $aliases
     */
    private function client(string $endpoint, string $authMethod, array $aliases, string $plainUri): OpenIDClient
    {
        $clientMetadata = $this->prophesize(ClientMetadataInterface::class);
        $clientMetadata->get($endpoint . '_auth_method')->willReturn($authMethod);

        $issuerMetadata = $this->prophesize(IssuerMetadataInterface::class);
        $issuerMetadata->getMtlsEndpointAliases()->willReturn($aliases);
        $issuerMetadata->get($endpoint)->willReturn($plainUri);

        $issuer = $this->prophesize(IssuerInterface::class);
        $issuer->getMetadata()->willReturn($issuerMetadata->reveal());

        $client = $this->prophesize(OpenIDClient::class);
        $client->getMetadata()->willReturn($clientMetadata->reveal());
        $client->getIssuer()->willReturn($issuer->reveal());

        return $client->reveal();
    }

    public function testIntrospectionEndpointUsesItsOwnMtlsAlias(): void
    {
        $client = $this->client(
            'introspection_endpoint',
            'tls_client_auth',
            [
                'token_endpoint' => 'https://mlts.op.example.com/token',
                'introspection_endpoint' => 'https://mlts.op.example.com/introspect',
            ],
            'https://op.example.com/introspect',
        );

        self::assertSame('https://mlts.op.example.com/introspect', get_endpoint_uri($client, 'introspection_endpoint'));
    }

    public function testRevocationEndpointUsesItsOwnMtlsAlias(): void
    {
        $client = $this->client(
            'revocation_endpoint',
            'tls_client_auth',
            [
                'token_endpoint' => 'https://mlts.op.example.com/token',
                'revocation_endpoint' => 'https://mlts.op.example.com/revoke',
            ],
            'https://op.example.com/revoke',
        );

        self::assertSame('https://mlts.op.example.com/revoke', get_endpoint_uri($client, 'revocation_endpoint'));
    }

    public function testTokenEndpointStillUsesItsOwnMtlsAlias(): void
    {
        $client = $this->client(
            'token_endpoint',
            'tls_client_auth',
            ['token_endpoint' => 'https://mlts.op.example.com/token'],
            'https://op.example.com/token',
        );

        self::assertSame('https://mlts.op.example.com/token', get_endpoint_uri($client, 'token_endpoint'));
    }

    public function testMissingAliasFallsBackToConventionalEndpoint(): void
    {
        $client = $this->client(
            'introspection_endpoint',
            'tls_client_auth',
            ['token_endpoint' => 'https://mlts.op.example.com/token'],
            'https://op.example.com/introspect',
        );

        self::assertSame('https://op.example.com/introspect', get_endpoint_uri($client, 'introspection_endpoint'));
    }

    public function testNonTlsAuthMethodUsesConventionalEndpoint(): void
    {
        $client = $this->client(
            'introspection_endpoint',
            'client_secret_basic',
            ['introspection_endpoint' => 'https://mlts.op.example.com/introspect'],
            'https://op.example.com/introspect',
        );

        self::assertSame('https://op.example.com/introspect', get_endpoint_uri($client, 'introspection_endpoint'));
    }
}
