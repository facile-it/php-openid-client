<?php

declare(strict_types=1);

namespace Facile\OpenIDClientTest\Claims;

use Facile\OpenIDClient\Claims\DistributedParser;
use Facile\OpenIDClient\Client\ClientInterface;
use Facile\OpenIDClient\Exception\RuntimeException;
use Facile\OpenIDClient\Issuer\IssuerBuilderInterface;
use Facile\OpenIDClient\Issuer\IssuerInterface;
use Facile\OpenIDClientTest\TestCase;
use Jose\Component\Core\AlgorithmManager;
use Jose\Component\Signature\JWSVerifier;
use Psr\Http\Client\ClientInterface as HttpClient;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use PHPUnit\Framework\Attributes\DataProvider;

use function Facile\OpenIDClient\base64url_encode;
use function implode;
use function json_encode;

class DistributedClaimsTest extends TestCase
{
    public function testUnpackAggregatedClaimsWithNoClaimSources(): void
    {
        $JWSVerifier = $this->prophesize(JWSVerifier::class);
        $issuerBuilder = $this->prophesize(IssuerBuilderInterface::class);
        $httpClient = $this->prophesize(HttpClient::class);
        $requestFactory = $this->prophesize(RequestFactoryInterface::class);
        $client = $this->prophesize(ClientInterface::class);

        $service = new DistributedParser(
            $issuerBuilder->reveal(),
            $httpClient->reveal(),
            $requestFactory->reveal(),
            new AlgorithmManager([]),
            $JWSVerifier->reveal(),
        );

        $claims = [
            'sub' => 'foo',
            '_claim_names' => [
                'age' => 'src1',
            ],
        ];

        $distributed = $service->fetch($client->reveal(), $claims);

        self::assertSame($claims, $distributed);
    }

    public function testUnpackAggregatedClaimsWithNoClaimNames(): void
    {
        $JWSVerifier = $this->prophesize(JWSVerifier::class);
        $issuerBuilder = $this->prophesize(IssuerBuilderInterface::class);
        $httpClient = $this->prophesize(HttpClient::class);
        $requestFactory = $this->prophesize(RequestFactoryInterface::class);
        $client = $this->prophesize(ClientInterface::class);

        $service = new DistributedParser(
            $issuerBuilder->reveal(),
            $httpClient->reveal(),
            $requestFactory->reveal(),
            new AlgorithmManager([]),
            $JWSVerifier->reveal(),
        );

        $claims = [
            'sub' => 'foo',
            '_claim_sources' => [
                'src1' => [
                    'endpoint' => 'https://endpoint.url/claims',
                    'access_token' => 'access-token',
                ],
            ],
        ];

        $distributed = $service->fetch($client->reveal(), $claims);

        self::assertSame($claims, $distributed);
    }

    #[DataProvider('unsecuredJwtProvider')]
    public function testUnpackDistributedClaimsRejectsUnsecuredJWTByDefault(string $jwt): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unable to fetch distributed claim for "src1"');

        $JWSVerifier = $this->prophesize(JWSVerifier::class);
        $issuerBuilder = $this->prophesize(IssuerBuilderInterface::class);
        $httpClient = $this->prophesize(HttpClient::class);
        $requestFactory = $this->prophesize(RequestFactoryInterface::class);
        $client = $this->prophesize(ClientInterface::class);
        $issuer = $this->prophesize(IssuerInterface::class);
        $request = $this->prophesize(RequestInterface::class);
        $response = $this->prophesize(ResponseInterface::class);
        $stream = $this->prophesize(StreamInterface::class);

        $requestFactory->createRequest('GET', 'https://endpoint.url/claims')
            ->willReturn($request->reveal());
        $request->withHeader('accept', 'application/jwt')
            ->willReturn($request->reveal());
        $response->getStatusCode()->willReturn(201);
        $response->getBody()->willReturn($stream->reveal());
        $stream->__toString()->willReturn($jwt);
        $httpClient->sendRequest($request->reveal())
            ->willReturn($response->reveal());
        $client->getIssuer()->willReturn($issuer->reveal());

        $service = new DistributedParser(
            $issuerBuilder->reveal(),
            $httpClient->reveal(),
            $requestFactory->reveal(),
            new AlgorithmManager([]),
            $JWSVerifier->reveal(),
        );

        $service->fetch($client->reveal(), [
            '_claim_names' => [
                'age' => 'src1',
            ],
            '_claim_sources' => [
                'src1' => [
                    'endpoint' => 'https://endpoint.url/claims',
                ],
            ],
        ]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsecuredJwtProvider(): iterable
    {
        yield 'empty signature' => [
            implode('.', [
                base64url_encode((string) json_encode(['alg' => 'none'])),
                base64url_encode((string) json_encode(['age' => 30])),
                '',
            ]),
        ];
        yield 'non-empty signature' => [
            implode('.', [
                base64url_encode((string) json_encode(['alg' => 'none'])),
                base64url_encode((string) json_encode(['age' => 30])),
                'signature',
            ]),
        ];
    }

    public function testUnpackDistributedClaimsWithOptIn(): void
    {
        $jwt = implode('.', [
            base64url_encode((string) json_encode(['alg' => 'none'])),
            base64url_encode((string) json_encode(['age' => 30])),
            '.',
        ]);

        $JWSVerifier = $this->prophesize(JWSVerifier::class);
        $issuerBuilder = $this->prophesize(IssuerBuilderInterface::class);
        $httpClient = $this->prophesize(HttpClient::class);
        $requestFactory = $this->prophesize(RequestFactoryInterface::class);
        $client = $this->prophesize(ClientInterface::class);
        $issuer = $this->prophesize(IssuerInterface::class);
        $request = $this->prophesize(RequestInterface::class);
        $response = $this->prophesize(ResponseInterface::class);
        $stream = $this->prophesize(StreamInterface::class);

        $requestFactory->createRequest('GET', 'https://endpoint.url/claims')
            ->willReturn($request->reveal());

        $request->withHeader('accept', 'application/jwt')
            ->willReturn($request->reveal());
        $request->withHeader('authorization', 'Bearer access-token')
            ->willReturn($request->reveal());

        $response->getStatusCode()->willReturn(201);
        $response->getBody()->willReturn($stream->reveal());
        $stream->__toString()->willReturn($jwt);

        $httpClient->sendRequest($request->reveal())
            ->willReturn($response->reveal());

        $client->getIssuer()->willReturn($issuer->reveal());

        $service = new DistributedParser(
            $issuerBuilder->reveal(),
            $httpClient->reveal(),
            $requestFactory->reveal(),
            new AlgorithmManager([]),
            $JWSVerifier->reveal(),
            null,
            true,
        );

        $claims = [
            'sub' => 'foo',
            '_claim_names' => [
                'age' => 'src1',
            ],
            '_claim_sources' => [
                'src1' => [
                    'endpoint' => 'https://endpoint.url/claims',
                    'access_token' => 'access-token',
                ],
            ],
        ];

        $unpacked = $service->fetch($client->reveal(), $claims);

        self::assertSame(30, $unpacked['age'] ?? null);
        self::assertArrayNotHasKey('_claim_names', $unpacked);
        self::assertArrayNotHasKey('_claim_sources', $unpacked);
    }

    public function testUnpackAggregatedClaimsWithResourceError(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unable to fetch distributed claim for "src1"');

        $jwt = implode('.', [
            base64url_encode((string) json_encode(['alg' => 'none'])),
            base64url_encode((string) json_encode(['age' => 30])),
            '.',
        ]);

        $JWSVerifier = $this->prophesize(JWSVerifier::class);
        $issuerBuilder = $this->prophesize(IssuerBuilderInterface::class);
        $httpClient = $this->prophesize(HttpClient::class);
        $requestFactory = $this->prophesize(RequestFactoryInterface::class);
        $client = $this->prophesize(ClientInterface::class);
        $issuer = $this->prophesize(IssuerInterface::class);
        $request = $this->prophesize(RequestInterface::class);
        $response = $this->prophesize(ResponseInterface::class);
        $stream = $this->prophesize(StreamInterface::class);

        $requestFactory->createRequest('GET', 'https://endpoint.url/claims')
            ->willReturn($request->reveal());

        $request->withHeader('accept', 'application/jwt')
            ->willReturn($request->reveal());
        $request->withHeader('authorization', 'Bearer access-token')
            ->willReturn($request->reveal());

        $response->getReasonPhrase()->willReturn('foo');
        $response->getStatusCode()->willReturn(401);
        $response->getBody()->willReturn($stream->reveal());
        $stream->__toString()->willReturn($jwt);

        $httpClient->sendRequest($request->reveal())
            ->willReturn($response->reveal());

        $client->getIssuer()->willReturn($issuer->reveal());

        $service = new DistributedParser(
            $issuerBuilder->reveal(),
            $httpClient->reveal(),
            $requestFactory->reveal(),
            new AlgorithmManager([]),
            $JWSVerifier->reveal(),
        );

        $claims = [
            'sub' => 'foo',
            '_claim_names' => [
                'age' => 'src1',
            ],
            '_claim_sources' => [
                'src1' => [
                    'endpoint' => 'https://endpoint.url/claims',
                    'access_token' => 'access-token',
                ],
            ],
        ];

        $unpacked = $service->fetch($client->reveal(), $claims);

        self::assertSame($claims, $unpacked);
    }

    /**
     * Regression test for the SSRF surface in DistributedParser::fetch().
     *
     * OpenID Connect Core 1.0 §5.6.2 (Aggregated and Distributed Claims):
     * the `_claim_sources` endpoint is controlled by the OP and is fetched
     * server-side by the client, so it is an SSRF surface; the endpoint must
     * use https, the same policy WebFingerProvider enforces on the
     * discovered issuer. Currently any scheme is fetched, including http
     * and internal addresses, and the source access token is sent there.
     * The test fails today because the http endpoint is actually requested
     * (sendRequest is called); after the fix the parser must reject the
     * endpoint before any request is made.
     */
    public function testFetchRejectsNonHttpsClaimSourceEndpoint(): void
    {
        $this->expectException(RuntimeException::class);

        $JWSVerifier = $this->prophesize(JWSVerifier::class);
        $issuerBuilder = $this->prophesize(IssuerBuilderInterface::class);
        $httpClient = $this->prophesize(HttpClient::class);
        $requestFactory = $this->prophesize(RequestFactoryInterface::class);
        $client = $this->prophesize(ClientInterface::class);
        $issuer = $this->prophesize(IssuerInterface::class);
        $request = $this->prophesize(RequestInterface::class);
        $response = $this->prophesize(ResponseInterface::class);
        $stream = $this->prophesize(StreamInterface::class);

        $requestFactory->createRequest('GET', 'http://endpoint.url/claims')
            ->willReturn($request->reveal());
        $request->withHeader('accept', 'application/jwt')
            ->willReturn($request->reveal());
        $response->getStatusCode()->willReturn(201);
        $response->getBody()->willReturn($stream->reveal());
        $stream->__toString()->willReturn(implode('.', [
            base64url_encode((string) json_encode(['alg' => 'none'])),
            base64url_encode((string) json_encode(['age' => 30])),
            '',
        ]));
        $httpClient->sendRequest($request->reveal())->willReturn($response->reveal());
        $httpClient->sendRequest($request->reveal())->shouldNotBeCalled();
        $client->getIssuer()->willReturn($issuer->reveal());

        $service = new DistributedParser(
            $issuerBuilder->reveal(),
            $httpClient->reveal(),
            $requestFactory->reveal(),
            new AlgorithmManager([]),
            $JWSVerifier->reveal(),
        );

        $service->fetch($client->reveal(), [
            '_claim_names' => [
                'age' => 'src1',
            ],
            '_claim_sources' => [
                'src1' => [
                    'endpoint' => 'http://endpoint.url/claims',
                ],
            ],
        ]);
    }
}
