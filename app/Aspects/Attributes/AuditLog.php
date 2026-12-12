<?php

declare(strict_types=1);

namespace App\Aspects\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD)]
final readonly class AuditLog
{
    public function __construct(
        public string $action,
        public string $entityType = 'order',
        public string $summary = ''
    ) {}
}
