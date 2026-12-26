<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\Client;

use Facile\OpenIDClient\Exception\RemoteException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;

use function getenv;
use function http_build_query;
use function json_decode;
use function json_encode;
use function rtrim;

final readonly class ConformanceApiClient
{
    private string $baseUrl;

    private ?string $token;

    public function __construct(
        private ClientInterface $httpClient,
        private RequestFactoryInterface $requestFactory,
        ?string $baseUrl = null,
        ?string $token = null,
    ) {
        $this->baseUrl = rtrim($baseUrl ?? 'https://www.certification.openid.net', '/');
        $this->token = $token ?? (getenv('CONFORMANCE_TOKEN') ?: null);
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPlan(string $planId): array
    {
        /** @var array<string, mixed> */
        return $this->request('GET', '/api/plan/' . $planId);
    }

    /**
     * @param array<string, mixed> $variant
     */
    public function createPlan(string $planName, array $variant, string $alias): string
    {
        $vstr = (string) json_encode($variant);
        $query = http_build_query([
            'planName' => $planName,
            'variant' => $vstr,
        ]);

        $data = $this->request('POST', '/api/plan?' . $query, ['alias' => $alias]);

        /** @var string $id */
        $id = $data['id'] ?? $data['_id'] ?? '';

        return $id;
    }

    public function deletePlan(string $planId): void
    {
        $this->request('DELETE', '/api/plan/' . $planId);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listPlans(int $start = 0, int $length = 1_000): array
    {
        $query = http_build_query(['start' => $start, 'length' => $length]);
        $data = $this->request('GET', '/api/plan?' . $query);

        /** @var list<array<string, mixed>> $list */
        $list = $data['data'] ?? (\is_array($data) ? $data : []);

        return $list;
    }

    /**
     * @param array<string, mixed> $variant
     *
     * @return array<string, mixed>
     */
    public function startTest(string $testModule, string $planId, array $variant): array
    {
        $query = http_build_query([
            'test' => $testModule,
            'plan' => $planId,
            'variant' => (string) json_encode($variant),
        ]);

        /** @var array<string, mixed> */
        return $this->request('POST', '/api/runner?' . $query);
    }

    /**
     * @return array<string, mixed>
     */
    public function getInstanceInfo(string $instanceId): array
    {
        /** @var array<string, mixed> */
        return $this->request('GET', '/api/info/' . $instanceId);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getInstanceLog(string $instanceId): array
    {
        /** @var list<array<string, mixed>> */
        return $this->request('GET', '/api/log/' . $instanceId);
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $body = null): array
    {
        $url = $this->baseUrl . $path;
        $request = $this->requestFactory->createRequest($method, $url);

        if (null !== $this->token && '' !== $this->token) {
            $request = $request->withHeader('Authorization', 'Bearer ' . $this->token);
        }

        if (null !== $body) {
            $request = $request->withHeader('Content-Type', 'application/json');
            $request->getBody()->write((string) json_encode($body));
        }

        $response = $this->httpClient->sendRequest($request);

        if ($response->getStatusCode() === 204) {
            return [];
        }

        if ($response->getStatusCode() >= 400) {
            throw new RemoteException(\sprintf('Remote API error (%d): %s', $response->getStatusCode(), (string) $response->getBody()), $response);
        }

        /** @var array<string, mixed>|null $data */
        $data = json_decode((string) $response->getBody(), true);

        return \is_array($data) ? $data : [];
    }
}
