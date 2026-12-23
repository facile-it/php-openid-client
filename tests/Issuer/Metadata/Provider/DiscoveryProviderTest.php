<?php

declare(strict_types=1);

namespace Facile\OpenIDClientTest\Issuer\Metadata\Provider;

use Facile\OpenIDClient\Issuer\Metadata\Provider\DiscoveryProvider;
use Facile\OpenIDClientTest\TestCase;
use Prophecy\Prophecy\ObjectProphecy;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UriFactoryInterface;
use Psr\Http\Message\UriInterface;

use PHPUnit\Framework\Attributes\DataProvider;

class DiscoveryProviderTest extends TestCase
{
    /** @var ClientInterface|ObjectProphecy */
    private ObjectProphecy $client;

    /** @var RequestFactoryInterface|ObjectProphecy */
    private ObjectProphecy $requestFactory;

    /** @var UriFactoryInterface|ObjectProphecy */
    private ObjectProphecy $uriFactory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = $this->prophesize(ClientInterface::class);
        $this->requestFactory = $this->prophesize(RequestFactoryInterface::class);
        $this->uriFactory = $this->prophesize(UriFactoryInterface::class);
    }

    private function prepareForDiscovery(string $uri, string $baseUri = ''): void
    {
        $client = $this->client;
        $requestFactory = $this->requestFactory;
        $uriFactory = $this->uriFactory;

        $request1 = $this->prophesize(RequestInterface::class);
        $request2 = $this->prophesize(RequestInterface::class);
        $response = $this->prophesize(ResponseInterface::class);
        $stream = $this->prophesize(StreamInterface::class);

        $response->getBody()->willReturn($stream->reveal());
        $response->getStatusCode()->willReturn(200);
        $stream->__toString()->willReturn('{"issuer":"https://openid-uri' . $baseUri . '"}');

        $request1->withHeader('accept', 'application/json')
            ->shouldBeCalled()
            ->willReturn($request2->reveal());

        $uri1 = $this->prophesize(UriInterface::class);

        $uri1->getPath()->willReturn($baseUri . '/.well-known/openid-configuration');

        $uri1->__toString()->willReturn('https://example.com' . $baseUri . '/.well-known/openid-configuration');

        $requestFactory->createRequest('GET', 'https://example.com' . $baseUri . '/.well-known/openid-configuration')
            ->willReturn($request1->reveal());

        $client->sendRequest($request2->reveal())
            ->willReturn($response->reveal());

        $uriFactory->createUri($uri)->willReturn($uri1->reveal());
    }

    public function testDiscovery(): void
    {
        $client = $this->client;
        $requestFactory = $this->requestFactory;
        $uriFactory = $this->uriFactory;

        $uri = 'https://example.com';
        $provider = new DiscoveryProvider(
            $client->reveal(),
            $requestFactory->reveal(),
            $uriFactory->reveal(),
        );

        $uri2 = $this->prophesize(UriInterface::class);
        $uri2->__toString()->willReturn('https://example.com');
        $uri2->getPath()->willReturn('/');

        $uriFactory->createUri('https://example.com')
            ->willReturn($uri2->reveal());

        $uriOpenid = $this->prophesize(UriInterface::class);
        $uriOpenid->__toString()->willReturn('https://example.com/.well-known/openid-configuration');
        $uri2->withPath('/.well-known/openid-configuration')
            ->willReturn($uriOpenid->reveal());

        $uriOAuth = $this->prophesize(UriInterface::class);
        $uriOAuth->__toString()->willReturn('https://example.com/.well-known/openid-configuration');
        $uri2->withPath('/.well-known/oauth-authorization-server')
            ->willReturn($uriOAuth->reveal());

        $this->prepareForDiscovery('https://example.com/.well-known/openid-configuration');

        self::assertSame(['issuer' => 'https://openid-uri'], $provider->discovery($uri));
    }

    public function testDiscoveryWithBaseUri(): void
    {
        $client = $this->client;
        $requestFactory = $this->requestFactory;
        $uriFactory = $this->uriFactory;

        $baseUri = '/realms/office';
        $uri = 'https://example.com' . $baseUri;
        $provider = new DiscoveryProvider(
            $client->reveal(),
            $requestFactory->reveal(),
            $uriFactory->reveal(),
        );

        $uri2 = $this->prophesize(UriInterface::class);
        $uri2->__toString()->willReturn('https://example.com' . $baseUri);
        $uri2->getPath()->willReturn($baseUri);

        $uriFactory->createUri('https://example.com' . $baseUri)
            ->willReturn($uri2->reveal());

        $uriOpenid = $this->prophesize(UriInterface::class);
        $uriOpenid->__toString()->willReturn('https://example.com' . $baseUri . '/.well-known/openid-configuration');
        $uri2->withPath($baseUri . '/.well-known/openid-configuration')
            ->willReturn($uriOpenid->reveal());

        $uriOAuth = $this->prophesize(UriInterface::class);
        $uriOAuth->__toString()->willReturn('https://example.com' . $baseUri . '/.well-known/openid-configuration');
        $uri2->withPath($baseUri . '/.well-known/oauth-authorization-server')
            ->willReturn($uriOAuth->reveal());

        $this->prepareForDiscovery('https://example.com' . $baseUri . '/.well-known/openid-configuration', $baseUri);

        self::assertSame(['issuer' => 'https://openid-uri' . $baseUri], $provider->discovery($uri));
    }

    public function testDiscoveryWithWellKnown(): void
    {
        $client = $this->client;
        $requestFactory = $this->requestFactory;
        $uriFactory = $this->uriFactory;

        $uri = 'https://example.com/.well-known/openid-configuration';
        $provider = new DiscoveryProvider(
            $client->reveal(),
            $requestFactory->reveal(),
            $uriFactory->reveal(),
        );

        $this->prepareForDiscovery('https://example.com/.well-known/openid-configuration');

        self::assertSame(['issuer' => 'https://openid-uri'], $provider->discovery($uri));
    }

    /**
     * Regression test for the unanchored scheme check in
     * DiscoveryProvider::isAllowedUri().
     *
     * OpenID Connect Discovery 1.0 defines the issuer identifier as a URI
     * whose scheme component MUST be https, and the OP Metadata `issuer`
     * value as an https URL. The current check `preg_match('/https?:\/\//')`
     * is not anchored (it matches anywhere in the string) and accepts http,
     * so metadata can be fetched over plaintext (MITM can inject endpoint
     * values) and strings like "javascript:https://x" pass the filter.
     *
     * @return iterable<string, array{string, bool}>
     */
    public static function allowedUriProvider(): iterable
    {
        yield 'https issuer' => ['https://example.com', true];
        yield 'https issuer with path' => ['https://example.com/realms/office', true];
        yield 'http issuer' => ['http://example.com', false];
        yield 'scheme hidden in string' => ['javascript:https://example.com', false];
        yield 'no scheme' => ['example.com', false];
    }

    #[DataProvider('allowedUriProvider')]
    public function testIsAllowedUriRequiresAnchoredHttps(string $uri, bool $expected): void
    {
        $provider = new DiscoveryProvider(
            $this->client->reveal(),
            $this->requestFactory->reveal(),
            $this->uriFactory->reveal(),
        );

        self::assertSame($expected, $provider->isAllowedUri($uri));
    }
}
