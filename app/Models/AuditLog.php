<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

class AuditLog extends Record
{
    protected $table = 'audit_logs';

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Audit log bersifat permanen dan tidak dapat diubah.');
        });

        static::deleting(function () {
            throw new LogicException('Audit log bersifat permanen dan tidak dapat dihapus.');
        });
    }

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function actor()
    {
        return $this->belongsTo(StaffUser::class, 'actor_id');
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function scopeVisibleTo(Builder $query, StaffUser $user): Builder
    {
        if (! $user->active) {
            return $query->whereRaw('1=0');
        }

        if ($user->isRole('superadmin')) {
            return $query;
        }

        $roleCode = $user->role?->code;
        if (! $roleCode || ! $user->branch_id) {
            return $query->whereRaw('1=0');
        }

        return $query->where('branch_id', $user->branch_id)
            ->where('actor_role', $roleCode);
    }
}
