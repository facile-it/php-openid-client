<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\RpTest;

use Facile\JoseVerifier\JWK\JwksProviderBuilder;
use Facile\JoseVerifier\JWK\MemoryJwksProvider;
use Facile\OpenIDClient\Client\ClientBuilder;
use Facile\OpenIDClient\Client\ClientInterface;
use Facile\OpenIDClient\Client\Metadata\ClientMetadata;
use Facile\OpenIDClient\ConformanceTest\Runner\SkippedTestException;
use Facile\OpenIDClient\ConformanceTest\TestInfo;
use Facile\OpenIDClient\Exception\OAuth2Exception;
use Facile\OpenIDClient\Exception\RemoteException;
use Facile\OpenIDClient\Issuer\IssuerBuilder;
use Facile\OpenIDClient\Issuer\Metadata\Provider\MetadataProviderBuilder;
use Facile\OpenIDClient\Service\AuthorizationService;
use Facile\OpenIDClient\Service\Builder\AuthorizationServiceBuilder;
use Facile\OpenIDClient\Service\Builder\RegistrationServiceBuilder;
use Facile\OpenIDClient\Service\Builder\UserInfoServiceBuilder;
use Facile\OpenIDClient\Service\RegistrationService;
use Facile\OpenIDClient\Service\UserInfoService;
use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Jose\Component\Core\JWKSet;
use Laminas\Diactoros\ServerRequestFactory;
use Psr\Container\ContainerInterface;
use Psr\Http\Client\ClientInterface as HttpClient;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function array_merge;
use function getenv;
use function json_decode;
use function json_encode;

use const PHP_EOL;

abstract class AbstractRpTest implements RpTestInterface
{
    protected ?string $liveInstanceUrl = null;

    protected ?string $liveInstanceId = null;

    protected ?string $liveInstanceRoot = null;

    protected const REDIRECT_URI = 'https://rp.test/callback';

    public function __construct(
        private readonly ContainerInterface $container,
    ) {}

    public function getContainer(): ContainerInterface
    {
        return $this->container;
    }

    protected function httpClient(): HttpClient
    {
        return $this->container->has(HttpClient::class)
            ? $this->container->get(HttpClient::class)
            : Psr18ClientDiscovery::find();
    }

    protected function requestFactory(): RequestFactoryInterface
    {
        return $this->container->has(RequestFactoryInterface::class)
            ? $this->container->get(RequestFactoryInterface::class)
            : Psr17FactoryDiscovery::findRequestFactory();
    }

    protected function redirectUri(): string
    {
        return getenv('CONFORMANCE_REDIRECT_URI') ?: static::REDIRECT_URI;
    }

    protected function authorizationService(): AuthorizationService
    {
        return (new AuthorizationServiceBuilder())
            ->setHttpClient($this->httpClient())
            ->setRequestFactory($this->requestFactory())
            ->build();
    }

    protected function registrationService(): RegistrationService
    {
        return (new RegistrationServiceBuilder())
            ->setHttpClient($this->httpClient())
            ->setRequestFactory($this->requestFactory())
            ->build();
    }

    protected function userInfoService(): UserInfoService
    {
        return (new UserInfoServiceBuilder())
            ->setHttpClient($this->httpClient())
            ->setRequestFactory($this->requestFactory())
            ->build();
    }

    /**
     * The suite serves the OP endpoints of a plan alias only through the test
     * module instance scheduled for the test: create an instance of the
     * module under test and wait for its own per-instance path to serve the
     * discovery document, then point the test at that path instead of the
     * alias, so the fetch never lands on the previous instance.
     */
    protected function ensureLiveInstance(TestInfo $testInfo, string $testId): void
    {
        $root = rtrim($testInfo->getRoot(), '/');

        $planId = self::planIdForAlias($root, $this->httpClient(), $this->requestFactory(), $testInfo->getPlanAlias());

        if (null === $planId) {
            return;
        }

        $plan = self::planForId($root, $this->httpClient(), $this->requestFactory(), $planId);

        $resolved = $this->resolveModule($plan, $testId, $testInfo->getResponseType());

        if (null === $resolved) {
            throw new SkippedTestException(\sprintf('module for "%s" is not scheduled in the local plan', $testId));
        }

        [$module, $variant] = $resolved;

        $response = $this->httpClient()->sendRequest(
            $this->requestFactory()->createRequest(
                'POST',
                $root . '/api/runner?test=' . urlencode($module)
                    . '&plan=' . urlencode($planId)
                    . '&variant=' . urlencode(json_encode($variant)),
            ),
        );

        $instanceId = json_decode((string) $response->getBody(), true)['id'] ?? null;

        if (null === $instanceId) {
            return;
        }

        $this->liveInstanceUrl = $root . '/test/' . $instanceId;
        $this->liveInstanceId = $instanceId;
        $this->liveInstanceRoot = $root;

        // Wait for the instance to reach RUNNING/WAITING before using it: the
        // suite rejects requests against an instance still INTERRUPTED or
        // FINISHED with "Illegal test state change".
        for ($i = 0; $i < 40; ++$i) {
            $status = $this->instanceStatus($root, $instanceId);

            if (\in_array($status, ['RUNNING', 'WAITING'], true)) {
                return;
            }

            usleep(500_000);
        }
    }

    private function instanceStatus(string $root, string $instanceId): string
    {
        $info = json_decode((string) $this->httpClient()->sendRequest(
            $this->requestFactory()->createRequest('GET', $root . '/api/info/' . $instanceId),
        )->getBody(), true);

        return (string) ($info['status'] ?? '');
    }

    public function verifyRemoteInstanceResult(): void
    {
        if (null === $this->liveInstanceId || null === $this->liveInstanceRoot) {
            return;
        }

        // Wait up to 10 seconds for the remote instance to reach a terminal state
        // (negative tests have a 5-second waitTimeoutSeconds before transitioning to FINISHED).
        $info = [];
        for ($i = 0; $i < 20; ++$i) {
            $info = json_decode((string) $this->httpClient()->sendRequest(
                $this->requestFactory()->createRequest('GET', $this->liveInstanceRoot . '/api/info/' . $this->liveInstanceId),
            )->getBody(), true);

            $status = (string) ($info['status'] ?? '');
            if (\in_array($status, ['FINISHED', 'INTERRUPTED'], true)) {
                break;
            }

            usleep(500_000);
        }

        $result = (string) ($info['result'] ?? '');
        $status = (string) ($info['status'] ?? '');

        if (\in_array($result, ['FAILED', 'FAILURE'], true) || $status === 'INTERRUPTED') {
            // Fetch error message from log
            $log = json_decode((string) $this->httpClient()->sendRequest(
                $this->requestFactory()->createRequest('GET', $this->liveInstanceRoot . '/api/log/' . $this->liveInstanceId),
            )->getBody(), true);

            $errorMsg = 'Remote test failed';
            if (\is_array($log)) {
                foreach ($log as $entry) {
                    if (($entry['result'] ?? '') === 'FAILURE' || isset($entry['error'])) {
                        $errorMsg = (string) ($entry['msg'] ?? $entry['error'] ?? $errorMsg);
                    }
                }
            }

            throw new \PHPUnit\Framework\AssertionFailedError(\sprintf(
                'Remote test instance %s failed on suite: result=%s, status=%s. Details: %s',
                $this->liveInstanceId,
                $result,
                $status,
                $errorMsg,
            ));
        }
    }

    /**
     * Discovery document of the instance scheduled for the test when there is
     * one, the plan alias document otherwise.
     */
    protected function discoveryUrl(TestInfo $testInfo): string
    {
        if ($this->liveInstanceUrl !== null) {
            return $this->liveInstanceUrl . '/.well-known/openid-configuration';
        }

        return $testInfo->getDiscoveryUrl();
    }

    /**
     * @var array<string, string|null>
     */
    private static array $planIdCache = [];

    /**
     * @var array<string, array<string, mixed>>
     */
    private static array $planCache = [];

    private static function planIdForAlias(string $root, HttpClient $client, RequestFactoryInterface $factory, string $alias): ?string
    {
        if (\array_key_exists($alias, self::$planIdCache)) {
            return self::$planIdCache[$alias];
        }

        $response = $client->sendRequest(
            $factory->createRequest('GET', $root . '/api/plan?start=0&length=1000'),
        );

        $plans = json_decode((string) $response->getBody(), true);

        if (\is_array($plans)) {
            foreach ($plans['data'] ?? $plans as $plan) {
                if (($plan['config']['alias'] ?? null) === $alias) {
                    return self::$planIdCache[$alias] = $plan['_id'];
                }
            }
        }

        return self::$planIdCache[$alias] = null;
    }

    private static function planForId(string $root, HttpClient $client, RequestFactoryInterface $factory, string $planId): array
    {
        if (isset(self::$planCache[$planId])) {
            return self::$planCache[$planId];
        }

        $response = $client->sendRequest(
            $factory->createRequest('GET', $root . '/api/plan/' . $planId),
        );

        if ($response->getStatusCode() === 401) {
            throw new \RuntimeException('Suite API returned HTTP 401 Unauthorized: CONFORMANCE_TOKEN is expired or invalid');
        }

        $plan = json_decode((string) $response->getBody(), true);
        if (! \is_array($plan)) {
            throw new \RuntimeException('Suite API returned unexpected response for plan ' . $planId . ': HTTP ' . $response->getStatusCode());
        }

        return self::$planCache[$planId] = $plan;
    }

    /**
     * The plan modules carry a summary naming the equivalent old-suite test
     * id; use it to schedule the instance of the module under test, with the
     * variant values the module requires. Returns null when no module of the
     * plan covers the test, so the caller can skip it.
     *
     * @return null|array{0: string, 1: array<string, string>}
     */
    private function resolveModule(array $plan, string $testId, string $responseType): ?array
    {
        $planVariant = (array) ($plan['variant'] ?? []);

        // Direct 1:1 match with OIDF test module name
        foreach ($plan['modules'] ?? [] as $module) {
            if ($module['testModule'] === $testId) {
                $variant = array_merge($planVariant, (array) ($module['variant'] ?? []));
                if (isset($module['variant']['response_type']) && $module['variant']['response_type'] !== $responseType) {
                    continue;
                }

                return [(string) $module['testModule'], $variant];
            }
        }

        foreach ($plan['modules'] ?? [] as $module) {
            $summary = (string) ($module['testSummary'] ?? '');
            if ((bool) preg_match('/(?<![a-zA-Z0-9_-])' . preg_quote($testId, '/') . '(?![a-zA-Z0-9_-])/', $summary)) {
                $variant = array_merge($planVariant, (array) ($module['variant'] ?? []));
                if (isset($module['variant']['response_type']) && $module['variant']['response_type'] !== $responseType) {
                    continue;
                }

                return [(string) $module['testModule'], $variant];
            }
        }

        foreach ($plan['modules'] ?? [] as $module) {
            $variant = (array) ($module['variant'] ?? $planVariant);

            if (str_contains($testId, 'rp-response_type-')
                && ($variant['response_type'] ?? null) === $responseType) {
                return [(string) $module['testModule'], $variant];
            }
        }

        // Official-suite layout: modules are named oidcc-client-test[-suffix]
        // and their summary is a description, not the old test id. Match the
        // module whose suffix equals the test id tail after the flow prefix.
        $core = preg_replace('/^rp-[a-z_]+-/', '', $testId) ?? $testId;
        $core = str_replace('_', '-', $core);
        $testWords = array_filter(explode('-', str_replace(['rp-', '_'], ['', '-'], $testId)));
        foreach ($plan['modules'] ?? [] as $module) {
            $name = (string) $module['testModule'];
            $suffix = preg_replace('/^oidcc-client-test-/', '', $name);
            if ($suffix === $name) {
                continue; // base module, no suffix
            }
            $variant = array_merge($planVariant, (array) ($module['variant'] ?? []));
            if (isset($module['variant']['response_type']) && $module['variant']['response_type'] !== $responseType) {
                continue;
            }
            $suffix = str_replace('_', '-', $suffix);
            if ($suffix === $core || str_ends_with($core, '-' . $suffix) || str_ends_with($suffix, '-' . $core)) {
                return [$name, $variant];
            }
            $suffixWords = array_filter(explode('-', $suffix));
            if ($testWords !== [] && empty(array_diff($testWords, $suffixWords))) {
                return [$name, $variant];
            }
        }

        // Fall back to the base module only for generic response_type / response_mode / auth_method flows.
        if (! str_starts_with($testId, 'rp-response_type-')
            && ! str_starts_with($testId, 'rp-response_mode-')
            && ! str_starts_with($testId, 'rp-token_endpoint-client_secret_jwt')
            && ! str_starts_with($testId, 'rp-token_endpoint-private_key_jwt')
        ) {
            return null;
        }

        foreach ($plan['modules'] ?? [] as $module) {
            $name = (string) $module['testModule'];
            if ($name !== 'oidcc-client-test') {
                continue;
            }
            $variant = array_merge($planVariant, (array) ($module['variant'] ?? []));
            if (($variant['response_type'] ?? null) === $responseType) {
                return [$name, $variant];
            }
        }

        return null;
    }

    protected function issuerBuilder(): IssuerBuilder
    {
        return (new IssuerBuilder())
            ->setMetadataProviderBuilder(
                (new MetadataProviderBuilder())->setHttpClient($this->httpClient()),
            )
            ->setJwksProviderBuilder(
                (new JwksProviderBuilder())->withHttpClient($this->httpClient()),
            );
    }

    public function registerClient(TestInfo $testInfo, array $metadata = [], ?JWKSet $jwks = null): ClientInterface
    {
        $this->ensureLiveInstance($testInfo, $this->getTestId());

        $issuer = $this->issuerBuilder()->build($this->discoveryUrl($testInfo));

        $registrationService = $this->registrationService();

        $defaultAuthMethod = 'client_secret_basic';
        if (str_contains($testInfo->getResponseType(), 'token') && ! str_contains($testInfo->getResponseType(), 'code')) {
            $defaultAuthMethod = 'none';
        }

        $metadata = array_merge([
            'client_name' => 'php-openid-client/v1.x (https://github.com/facile-it/php-openid-client)',
            'redirect_uris' => [$this->redirectUri()],
            'contacts' => [
                'tvargiu@gmail.com',
            ],
            'grant_types' => [
                'authorization_code',
                'implicit',
            ],
            'response_types' => [
                $testInfo->getResponseType(),
            ],
            'token_endpoint_auth_method' => $defaultAuthMethod,
        ], $metadata);

        try {
            $clientMetadata = ClientMetadata::fromArray($registrationService->register($issuer, $metadata));
        } catch (OAuth2Exception $e) {
            echo \sprintf('%s (%s)', $e->getMessage(), $e->getDescription()) . PHP_EOL;
            throw $e;
        } catch (RemoteException $e) {
            echo $e->getResponse()->getBody() . PHP_EOL;
            throw $e;
        }

        return (new ClientBuilder())
            ->setIssuer($issuer)
            ->setClientMetadata($clientMetadata)
            ->setHttpClient($this->httpClient())
            ->setJwksProvider(new MemoryJwksProvider(json_decode(json_encode($jwks ?? ['keys' => []]), true)))
            ->build();
    }

    protected function httpGet(string $uri, array $headers = []): ResponseInterface
    {
        $request = $this->requestFactory()->createRequest('GET', $uri);

        foreach ($headers as $key => $value) {
            $request = $request->withHeader($key, $value);
        }

        return $this->httpClient()->sendRequest($request);
    }

    protected function simulateAuthRedirect(string $uri, string $accept = 'application/json'): ServerRequestInterface
    {
        $response = $this->httpGet($uri, ['accept' => $accept]);

        $serverRequestFactory = new ServerRequestFactory();

        /** @var string $location */
        $location = $response->getHeader('location')[0] ?? null;

        return $serverRequestFactory->createServerRequest('GET', $location);
    }
}
