<?php

declare(strict_types=1);

namespace App\Aspects\Core;

use App\Aspects\Attributes\AuditLog;
use App\Aspects\Attributes\AuthorizeRole;
use App\Aspects\Attributes\MonitorPerformance;
use Illuminate\Contracts\Container\Container;
use ReflectionClass;
use ReflectionIntersectionType;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionType;
use ReflectionUnionType;

final class AspectProxyFactory
{
    private const ASPECT_ATTRIBUTES = [
        AuthorizeRole::class,
        AuditLog::class,
        MonitorPerformance::class,
    ];

    /**
     * @param class-string $targetClass
     */
    public static function resolve(string $targetClass, Container $container): object
    {
        $reflection = new ReflectionClass($targetClass);
        $interceptedMethods = [];

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isConstructor() || $method->isStatic() || $method->isFinal()) {
                continue;
            }

            if (self::hasAspectAttributes($method)) {
                $interceptedMethods[] = $method;
            }
        }

        if ($interceptedMethods === []) {
            return $container->build($targetClass);
        }

        $proxyClass = self::compileProxyClass($reflection, $interceptedMethods);
        $instance = $container->build($proxyClass);
        $instance->__setAspectKernel($container->make(AspectKernel::class));

        return $instance;
    }

    private static function hasAspectAttributes(ReflectionMethod $method): bool
    {
        foreach (self::ASPECT_ATTRIBUTES as $attrClass) {
            if ($method->getAttributes($attrClass) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param ReflectionClass<object> $reflection
     * @param array<int, ReflectionMethod> $methods
     * @return class-string
     */
    private static function compileProxyClass(ReflectionClass $reflection, array $methods): string
    {
        $shortName = $reflection->getShortName() . '_AopProxy';
        $namespace = 'App\\Aspects\\Generated';
        $fqcn = $namespace . '\\' . $shortName;

        if (class_exists($fqcn, false)) {
            return $fqcn;
        }

        $cacheDir = storage_path('framework/cache/aop');
        if (! is_dir($cacheDir)) {
            mkdir($cacheDir, 0775, true);
        }

        $sourceFile = (string) $reflection->getFileName();
        $hash = substr(md5($sourceFile . '@' . @filemtime($sourceFile)), 0, 10);
        $proxyFile = "{$cacheDir}/{$shortName}_{$hash}.php";

        if (! file_exists($proxyFile)) {
            $methodsCode = '';
            foreach ($methods as $method) {
                $methodsCode .= self::buildMethodCode($method);
            }

            $parentFqcn = '\\' . ltrim($reflection->getName(), '\\');
            $code = <<<PHP
<?php

declare(strict_types=1);

namespace {$namespace};

use App\Aspects\Core\AspectKernel;

final class {$shortName} extends {$parentFqcn}
{
    private ?AspectKernel \$__aopKernel = null;

    public function __setAspectKernel(AspectKernel \$kernel): void
    {
        \$this->__aopKernel = \$kernel;
    }
{$methodsCode}
}
PHP;
            file_put_contents($proxyFile, $code, LOCK_EX);
        }

        require_once $proxyFile;

        return $fqcn;
    }

    private static function buildMethodCode(ReflectionMethod $method): string
    {
        $name = $method->getName();
        $params = [];

        foreach ($method->getParameters() as $param) {
            $params[] = self::formatParameter($param);
        }

        $paramList = implode(', ', $params);
        $returnType = $method->getReturnType();
        $returnDecl = $returnType ? ': ' . self::formatType($returnType) : '';
        $isVoid = $returnType instanceof ReflectionNamedType && $returnType->getName() === 'void';
        $returnKeyword = $isVoid ? '' : 'return ';
        $voidReturn = $isVoid ? ' return;' : '';

        return <<<PHP

    public function {$name}({$paramList}){$returnDecl}
    {
        \$args = func_get_args();
        if (\$this->__aopKernel === null) {
            {$returnKeyword}parent::{$name}(...\$args);{$voidReturn}
        }

        {$returnKeyword}\$this->__aopKernel->intercept(
            \$this,
            '{$name}',
            \$args,
            fn () => parent::{$name}(...\$args)
        );
    }
PHP;
    }

    private static function formatParameter(ReflectionParameter $param): string
    {
        $part = '';
        if ($param->hasType()) {
            $part .= self::formatType($param->getType()) . ' ';
        }
        if ($param->isPassedByReference()) {
            $part .= '&';
        }
        if ($param->isVariadic()) {
            $part .= '...';
        }
        $part .= '$' . $param->getName();

        if ($param->isOptional() && ! $param->isVariadic() && $param->isDefaultValueAvailable()) {
            $part .= ' = ' . var_export($param->getDefaultValue(), true);
        }

        return $part;
    }

    private static function formatType(?ReflectionType $type): string
    {
        if ($type instanceof ReflectionNamedType) {
            $name = $type->getName();
            $prefix = (! $type->isBuiltin() && ! in_array($name, ['self', 'parent', 'static'], true)) ? '\\' : '';
            $nullable = ($type->allowsNull() && $name !== 'mixed' && $name !== 'null') ? '?' : '';

            return $nullable . $prefix . $name;
        }

        if ($type instanceof ReflectionUnionType) {
            return implode('|', array_map(fn (ReflectionType $t) => self::formatType($t), $type->getTypes()));
        }

        if ($type instanceof ReflectionIntersectionType) {
            return implode('&', array_map(fn (ReflectionType $t) => self::formatType($t), $type->getTypes()));
        }

        return '';
    }
}
