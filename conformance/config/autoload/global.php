<?php

declare(strict_types=1);

use Laminas\Di\Container;
use Laminas\ServiceManager\Factory\InvokableFactory;
use Http\Client\Curl\Client as CurlClient;
use Psr\Http\Client\ClientInterface as HttpClient;

return [
    'dependencies' => [
        'abstract_factories' => [
            Container\ServiceManager\AutowireFactory::class
        ],
        'aliases' => [
            \Psr\Http\Message\ServerRequestInterface::class => \Laminas\Diactoros\ServerRequestFactory::class,
            \Psr\Http\Message\RequestFactoryInterface::class => \Laminas\Diactoros\RequestFactory::class,
            \Psr\Http\Message\ResponseFactoryInterface::class => \Laminas\Diactoros\ResponseFactory::class,
            \Psr\Http\Message\UriFactoryInterface::class => \Laminas\Diactoros\UriFactory::class,
            \Psr\Http\Message\StreamFactoryInterface::class => \Laminas\Diactoros\StreamFactory::class,
        ],
        'factories' => [
            \Laminas\Diactoros\ServerRequestFactory::class => InvokableFactory::class,
            \Laminas\Diactoros\RequestFactory::class => InvokableFactory::class,
            \Laminas\Diactoros\ResponseFactory::class => InvokableFactory::class,
            \Laminas\Diactoros\UriFactory::class => InvokableFactory::class,
            \Laminas\Diactoros\StreamFactory::class => InvokableFactory::class,
            // PSR-18 client for the suite.
            \Facile\OpenIDClient\ConformanceTest\Provider\PlanProvider::class => static function (\Psr\Container\ContainerInterface $container): \Facile\OpenIDClient\ConformanceTest\Provider\PlanProvider {
                $provider = new \Facile\OpenIDClient\ConformanceTest\Provider\PlanProvider($container);
                $provider->registerPlan(new \Facile\OpenIDClient\ConformanceTest\Plan\BasicCertificationPlan());
                $provider->registerPlan(new \Facile\OpenIDClient\ConformanceTest\Plan\ImplicitCertificationPlan());
                $provider->registerPlan(new \Facile\OpenIDClient\ConformanceTest\Plan\ImplicitIdTokenTokenPlan());
                $provider->registerPlan(new \Facile\OpenIDClient\ConformanceTest\Plan\HybridCertificationPlan());
                $provider->registerPlan(new \Facile\OpenIDClient\ConformanceTest\Plan\HybridCodeTokenPlan());
                $provider->registerPlan(new \Facile\OpenIDClient\ConformanceTest\Plan\HybridCodeIdTokenTokenPlan());
                $provider->registerPlan(new \Facile\OpenIDClient\ConformanceTest\Plan\ConfigCertificationPlan());
                $provider->registerPlan(new \Facile\OpenIDClient\ConformanceTest\Plan\DynamicCertificationPlan());
                $provider->registerPlan(new \Facile\OpenIDClient\ConformanceTest\Plan\FormPostPlan());
                $provider->registerPlan(new \Facile\OpenIDClient\ConformanceTest\Plan\ClientSecretJwtPlan());
                $provider->registerPlan(new \Facile\OpenIDClient\ConformanceTest\Plan\PrivateKeyJwtPlan());
                $provider->registerPlan(new \Facile\OpenIDClient\ConformanceTest\Plan\ClaimsPlan());
                $provider->registerPlan(new \Facile\OpenIDClient\ConformanceTest\Plan\RefreshTokenPlan());

                return $provider;
            },
            HttpClient::class => static function (): HttpClient {
                $verify = (getenv('CONFORMANCE_TLS_VERIFY') ?: '1') !== '0';
                $token = getenv('CONFORMANCE_TOKEN') ?: '';

                $client = new CurlClient(null, null, [
                    CURLOPT_SSL_VERIFYPEER => $verify,
                    CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
                ]);

                if ($token === '') {
                    return $client;
                }

                return new class($client, $token) implements HttpClient {
                    public function __construct(private readonly HttpClient $inner, private readonly string $token) {}

                    public function sendRequest(Psr\Http\Message\RequestInterface $request): Psr\Http\Message\ResponseInterface
                    {
                        // The Bearer token authenticates the suite API only;
                        // OP endpoints (authorize/token/register/discovery) must
                        // keep the client's own Authorization header.
                        if (str_starts_with($request->getUri()->getPath(), '/api/')) {
                            $request = $request->withHeader('Authorization', 'Bearer ' . $this->token);
                        }

                        return $this->inner->sendRequest($request);
                    }
                };
            },
        ],
        'auto' => [
            'types' => [

            ],
        ],
    ],
];
