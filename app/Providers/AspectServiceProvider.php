<?php

declare(strict_types=1);

namespace App\Providers;

use App\Aspects\Core\AspectProxyFactory;
use App\Services\Workflow;
use Illuminate\Support\ServiceProvider;

final class AspectServiceProvider extends ServiceProvider
{
    /**
     * Daftar service operasional yang di-weave oleh AOP Proxy.
     *
     * @var array<int, class-string>
     */
    private array $weavableServices = [
        Workflow::class,
    ];

    public function register(): void
    {
        foreach ($this->weavableServices as $serviceClass) {
            $this->app->bind($serviceClass, function ($app) use ($serviceClass) {
                return AspectProxyFactory::resolve($serviceClass, $app);
            });
        }
    }
}