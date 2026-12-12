<?php

declare(strict_types=1);

namespace App\Aspects\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD)]
final readonly class MonitorPerformance
{
    public function __construct(
        public float $slowThresholdMs = 500.0
    ) {}
}
