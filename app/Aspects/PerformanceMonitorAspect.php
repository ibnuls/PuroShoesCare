<?php

declare(strict_types=1);

namespace App\Aspects;

use App\Aspects\Attributes\MonitorPerformance;
use Closure;
use Illuminate\Support\Facades\Log;

final class PerformanceMonitorAspect
{
    public function around(
        MonitorPerformance $attribute,
        string $className,
        string $method,
        Closure $proceed
    ): mixed {
        $start = hrtime(true);

        try {
            return $proceed();
        } finally {
            $elapsedMs = round((hrtime(true) - $start) / 1_000_000, 2);
            $level = $elapsedMs >= $attribute->slowThresholdMs ? 'warning' : 'debug';

            Log::{$level}("[AOP Performance] {$className}::{$method} selesai dalam {$elapsedMs} ms");
        }
    }
}
