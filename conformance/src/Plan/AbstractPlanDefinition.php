<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\Plan;

use Facile\OpenIDClient\ConformanceTest\RpTest\RpTestInterface;

abstract class AbstractPlanDefinition implements PlanDefinitionInterface
{
    /**
     * @param array<string, mixed> $variant
     * @param list<class-string<RpTestInterface>> $testClasses
     */
    public function __construct(
        protected readonly string $slug,
        protected readonly string $planName,
        protected readonly string $defaultAlias,
        protected readonly string $responseType,
        protected readonly array $variant,
        protected readonly array $testClasses,
    ) {}

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getPlanName(): string
    {
        return $this->planName;
    }

    public function getDefaultAlias(): string
    {
        return $this->defaultAlias;
    }

    public function getResponseType(): string
    {
        return $this->responseType;
    }

    public function getVariant(): array
    {
        return $this->variant;
    }

    public function getTestClasses(): array
    {
        return $this->testClasses;
    }
}
