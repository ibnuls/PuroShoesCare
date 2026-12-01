<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SuperadminPasswordReset extends Record
{
    protected $table = 'superadmin_password_resets';

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $hidden = ['otp_hash', 'token_hash'];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'verified_at' => 'datetime',
            'used_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function staffUser(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'staff_user_id');
    }

    public function isActive(): bool
    {
        return $this->used_at === null && $this->expires_at !== null && $this->expires_at->isFuture();
    }
}
