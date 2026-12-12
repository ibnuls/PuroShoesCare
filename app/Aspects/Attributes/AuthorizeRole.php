<?php

declare(strict_types=1);

namespace App\Aspects\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD)]
final readonly class AuthorizeRole
{
    /**
     * @param array<int, string> $roles Kode role: superadmin, admin, tech, qc, courier
     */
    public function __construct(
        public array $roles
    ) {}
}
