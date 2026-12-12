<?php

declare(strict_types=1);

namespace App\Aspects;

use App\Aspects\Attributes\AuditLog;
use App\Models\AuditLog as AuditLogModel;
use App\Models\Order;
use App\Models\StaffUser;
use Illuminate\Support\Facades\Auth;

final class AuditLogAspect
{
    /**
     * @param array<int, mixed> $arguments
     */
    public function afterReturning(
        AuditLog $attribute,
        string $className,
        string $method,
        array $arguments,
        mixed $result
    ): void {
        $actor = $this->resolveStaffUser($arguments);
        $entityKey = $this->resolveEntityKey($arguments, $result);
        $branchId = $this->resolveBranchId($actor, $result);

        $summary = $attribute->summary !== ''
            ? $attribute->summary
            : "[AOP] {$className}::{$method} dieksekusi pada {$attribute->entityType} #{$entityKey}.";

        AuditLogModel::create([
            'actor_id'     => $actor?->id,
            'branch_id'    => $branchId,
            'actor_role'   => $actor?->role?->code ?? 'SYSTEM',
            'entity_type'  => $attribute->entityType,
            'entity_key'   => (string) $entityKey,
            'action'       => $attribute->action,
            'safe_summary' => mb_substr($summary, 0, 500),
        ]);
    }

    /**
     * @param array<int, mixed> $arguments
     */
    private function resolveStaffUser(array $arguments): ?StaffUser
    {
        foreach ($arguments as $arg) {
            if ($arg instanceof StaffUser) {
                return $arg;
            }
        }

        $authUser = Auth::guard('staff')->user() ?? Auth::user();

        return $authUser instanceof StaffUser ? $authUser : null;
    }

    /**
     * @param array<int, mixed> $arguments
     */
    private function resolveEntityKey(array $arguments, mixed $result): string|int
    {
        if ($result instanceof Order) {
            return $result->id;
        }

        foreach ($arguments as $arg) {
            if (is_int($arg)) {
                return $arg;
            }
        }

        return '0';
    }

    private function resolveBranchId(?StaffUser $actor, mixed $result): ?int
    {
        if ($result instanceof Order && $result->branch_id) {
            return (int) $result->branch_id;
        }

        return $actor?->branch_id ? (int) $actor->branch_id : null;
    }
}
