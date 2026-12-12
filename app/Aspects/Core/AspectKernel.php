<?php

declare(strict_types=1);

namespace App\Aspects\Core;

use App\Aspects\Attributes\AuditLog;
use App\Aspects\Attributes\AuthorizeRole;
use App\Aspects\Attributes\MonitorPerformance;
use App\Aspects\AuditLogAspect;
use App\Aspects\PerformanceMonitorAspect;
use App\Aspects\RoleGuardAspect;
use Closure;
use Illuminate\Contracts\Container\Container;
use ReflectionMethod;

final class AspectKernel
{
    public function __construct(
        private readonly Container $container
    ) {}

    /**
     * @param array<int, mixed> $arguments
     */
    public function intercept(object $target, string $method, array $arguments, Closure $proceed): mixed
    {
        $parentClass = get_parent_class($target) ?: $target::class;
        $reflection = new ReflectionMethod($parentClass, $method);

        // 1. BEFORE ADVICE: Role Guard
        foreach ($reflection->getAttributes(AuthorizeRole::class) as $attr) {
            $this->container->make(RoleGuardAspect::class)->before(
                $attr->newInstance(),
                $method,
                $arguments
            );
        }

        // 2. AROUND ADVICE: Performance Monitor + Target Execution
        $pipeline = $proceed;
        foreach ($reflection->getAttributes(MonitorPerformance::class) as $attr) {
            $instance = $attr->newInstance();
            $next = $pipeline;
            $pipeline = fn () => $this->container->make(PerformanceMonitorAspect::class)->around(
                $instance,
                $parentClass,
                $method,
                $next
            );
        }

        $result = $pipeline();

        // 3. AFTER-RETURNING ADVICE: Audit Log
        foreach ($reflection->getAttributes(AuditLog::class) as $attr) {
            $this->container->make(AuditLogAspect::class)->afterReturning(
                $attr->newInstance(),
                $parentClass,
                $method,
                $arguments,
                $result
            );
        }

        return $result;
    }
}
