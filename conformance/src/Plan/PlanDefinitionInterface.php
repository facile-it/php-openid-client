<?php

declare(strict_types=1);

namespace Facile\OpenIDClient\ConformanceTest\Plan;

use Facile\OpenIDClient\ConformanceTest\RpTest\RpTestInterface;

interface PlanDefinitionInterface
{
    public function getSlug(): string;

    public function getPlanName(): string;

    public function getDefaultAlias(): string;

    public function getResponseType(): string;

    /**
     * @return array<string, mixed>
     */
    public function getVariant(): array;

    /**
     * @return list<class-string<RpTestInterface>>
     */
    public function getTestClasses(): array;
}
