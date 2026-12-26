<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\Provider;

use Facile\OpenIDClient\ConformanceTest\Plan\PlanDefinitionInterface;
use Facile\OpenIDClient\ConformanceTest\RpTest\RpTestInterface;
use InvalidArgumentException;
use Psr\Container\ContainerInterface;

final class PlanProvider
{
    /**
     * @var array<string, PlanDefinitionInterface>
     */
    private array $plansBySlug = [];

    /**
     * @var array<string, PlanDefinitionInterface>
     */
    private array $plansByAlias = [];

    /**
     * @param iterable<PlanDefinitionInterface> $plans
     */
    public function __construct(
        private readonly ContainerInterface $container,
        iterable $plans = [],
    ) {
        foreach ($plans as $plan) {
            $this->plansBySlug[$plan->getSlug()] = $plan;
            $this->plansByAlias[$plan->getDefaultAlias()] = $plan;
        }
    }

    public function registerPlan(PlanDefinitionInterface $plan): void
    {
        $this->plansBySlug[$plan->getSlug()] = $plan;
        $this->plansByAlias[$plan->getDefaultAlias()] = $plan;
    }

    /**
     * @return list<string>
     */
    public function getAvailableProfileSlugs(): array
    {
        return array_keys($this->plansBySlug);
    }

    public function getPlanBySlug(string $slug): ?PlanDefinitionInterface
    {
        return $this->plansBySlug[$slug] ?? null;
    }

    public function getPlanByAlias(string $alias): ?PlanDefinitionInterface
    {
        return $this->plansByAlias[$alias] ?? null;
    }

    /**
     * @return list<RpTestInterface>
     */
    public function getTestsForPlan(PlanDefinitionInterface $plan): array
    {
        $tests = [];

        foreach ($plan->getTestClasses() as $class) {
            if (! $this->container->has($class)) {
                throw new InvalidArgumentException('Test class not found in container: ' . $class);
            }

            /** @var RpTestInterface $test */
            $test = $this->container->get($class);
            $tests[] = $test;
        }

        return $tests;
    }
}
