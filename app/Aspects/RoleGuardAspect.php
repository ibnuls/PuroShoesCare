<?php

declare(strict_types=1);

namespace App\Aspects;

use App\Aspects\Attributes\AuthorizeRole;
use App\Models\StaffUser;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;

final class RoleGuardAspect
{
    /**
     * @param array<int, mixed> $arguments
     */
    public function before(AuthorizeRole $attribute, string $method, array $arguments): void
    {
        $actor = $this->resolveStaffUser($arguments);

        if (! $actor || ! $actor->active) {
            throw new AuthorizationException(
                "AOP Security Guard: Akun staf tidak aktif atau belum terautentikasi untuk [{$method}]."
            );
        }

        foreach ($attribute->roles as $allowedRole) {
            if ($actor->isRole($allowedRole)) {
                return;
            }
        }

        $currentRole = $actor->role?->code ?? 'unknown';
        throw new AuthorizationException(
            "AOP Security Guard: Role [{$currentRole}] tidak diizinkan menjalankan [{$method}]."
        );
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
}
