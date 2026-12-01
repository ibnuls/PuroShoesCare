<?php

namespace App\Services;

use App\Mail\SuperadminPasswordResetMail;
use App\Models\StaffUser;
use App\Models\SuperadminPasswordReset;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SuperadminPasswordService
{
    public const OTP_TTL_MINUTES = 10;

    public const MAX_OTP_ATTEMPTS = 5;

    public const RESEND_COOLDOWN_SECONDS = 60;

    public function __construct(private Workflow $workflow) {}

    /**
     * @return array{ready: bool, mailer: string, message: string}
     */
    public function mailDiagnostics(): array
    {
        $mailer = (string) config('mail.default', 'log');
        if ($mailer === 'log') {
            return [
                'ready' => false,
                'mailer' => $mailer,
                'message' => 'Pengiriman email masih memakai MAIL_MAILER=log (email tidak dikirim ke inbox Gmail). Ubah MAIL_MAILER=smtp dan isi MAIL_PASSWORD (App Password Google) di .env.local (untuk Mulai-PURO.cmd) atau .env, lalu restart server.',
            ];
        }

        if ($mailer === 'smtp') {
            $host = trim((string) config('mail.mailers.smtp.host', ''));
            $username = trim((string) config('mail.mailers.smtp.username', ''));
            $password = trim((string) config('mail.mailers.smtp.password', ''));
            if ($host === '' || $username === '' || $password === '') {
                return [
                    'ready' => false,
                    'mailer' => $mailer,
                    'message' => 'Konfigurasi SMTP belum lengkap: pastikan MAIL_HOST, MAIL_USERNAME, dan MAIL_PASSWORD (App Password) sudah diisi di .env.local atau .env, lalu restart server.',
                ];
            }
        }

        return [
            'ready' => true,
            'mailer' => $mailer,
            'message' => 'Konfigurasi pengiriman email aktif.',
        ];
    }

    public function sendTestEmail(StaffUser $actor): void
    {
        $user = $actor->fresh();
        if (! $user || ! $user->active || ! $user->isRole('superadmin')) {
            throw new AuthorizationException('Akses Super Admin diperlukan.');
        }

        if (blank($user->email)) {
            throw ValidationException::withMessages([
                'mail' => 'Simpan Email Pemulihan Owner terlebih dahulu sebelum mengirim email tes.',
            ]);
        }

        $diag = $this->mailDiagnostics();
        if (! $diag['ready']) {
            throw ValidationException::withMessages(['mail' => $diag['message']]);
        }

        try {
            Mail::raw(
                "Ini adalah email uji coba dari PURO Care.\n\nJika Anda menerima pesan ini di {$user->email}, konfigurasi SMTP sudah aktif dan fitur OTP Lupa Password Super Admin siap digunakan.",
                function ($message) use ($user) {
                    $message->to($user->email)
                        ->subject('Tes Pengiriman Email OTP · PURO Care');
                }
            );
        } catch (\Throwable $e) {
            Log::error('Gagal mengirim email tes Super Admin.', [
                'staff_user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'mail' => 'Gagal mengirim email tes via SMTP: '.$e->getMessage(),
            ]);
        }
    }

    public function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public function normalizeOtp(string $otp): string
    {
        return preg_replace('/\D/', '', trim($otp)) ?? '';
    }

    public function maskEmail(string $email): string
    {
        $normalized = $this->normalizeEmail($email);
        if (! str_contains($normalized, '@')) {
            return $normalized;
        }
        [$local, $domain] = explode('@', $normalized, 2);
        $len = mb_strlen($local);
        $visible = $len <= 2 ? mb_substr($local, 0, 1) : mb_substr($local, 0, 2);

        return $visible.str_repeat('*', max(2, $len - mb_strlen($visible))).'@'.$domain;
    }

    public function findActiveSuperadminByEmail(string $email): ?StaffUser
    {
        $normalized = $this->normalizeEmail($email);
        if ($normalized === '') {
            return null;
        }

        return StaffUser::query()
            ->where('active', true)
            ->whereNull('archived_at')
            ->where('username', '<>', '__system')
            ->whereRaw('lower(email) = ?', [$normalized])
            ->whereHas('role', fn ($q) => $q->where('code', 'superadmin'))
            ->first();
    }

    public function resendWaitSeconds(string $email): int
    {
        $key = 'forgot-pw:cooldown:'.hash('sha256', $this->normalizeEmail($email));

        return RateLimiter::tooManyAttempts($key, 1) ? RateLimiter::availableIn($key) : 0;
    }

    /**
     * Request a password reset OTP and email link for an active Super Admin.
     *
     * @return array{email: string, expires_minutes: int}
     */
    public function requestReset(string $email, string $ip): array
    {
        $normalized = $this->normalizeEmail($email);
        Validator::make(
            ['email' => $normalized],
            ['email' => 'required|email:rfc|max:150'],
            [
                'email.required' => 'Masukkan email Super Admin.',
                'email.email' => 'Format email tidak valid.',
                'email.max' => 'Email maksimal 150 karakter.',
            ]
        )->validate();

        $ipKey = 'forgot-pw:ip:'.hash('sha256', $ip);
        if (RateLimiter::tooManyAttempts($ipKey, 15)) {
            $seconds = RateLimiter::availableIn($ipKey);
            throw ValidationException::withMessages([
                'email' => "Terlalu banyak permintaan dari perangkat ini. Coba lagi dalam {$seconds} detik.",
            ]);
        }

        $cooldownKey = 'forgot-pw:cooldown:'.hash('sha256', $normalized);
        if (RateLimiter::tooManyAttempts($cooldownKey, 1)) {
            $seconds = RateLimiter::availableIn($cooldownKey);
            throw ValidationException::withMessages([
                'email' => "Tunggu {$seconds} detik sebelum meminta kode OTP baru.",
            ]);
        }

        $emailKey = 'forgot-pw:email:'.hash('sha256', $normalized);
        if (RateLimiter::tooManyAttempts($emailKey, 5)) {
            $seconds = RateLimiter::availableIn($emailKey);
            throw ValidationException::withMessages([
                'email' => "Terlalu banyak permintaan untuk email ini. Coba lagi dalam {$seconds} detik.",
            ]);
        }

        RateLimiter::hit($ipKey, 600);
        RateLimiter::hit($cooldownKey, self::RESEND_COOLDOWN_SECONDS);
        RateLimiter::hit($emailKey, 900);

        $user = $this->findActiveSuperadminByEmail($normalized);
        if (! $user) {
            return [
                'email' => $normalized,
                'expires_minutes' => self::OTP_TTL_MINUTES,
            ];
        }

        if (config('mail.default') === 'smtp') {
            $diag = $this->mailDiagnostics();
            if (! $diag['ready']) {
                RateLimiter::clear($cooldownKey);
                throw ValidationException::withMessages(['email' => $diag['message']]);
            }
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $token = bin2hex(random_bytes(32));
        $expiresAt = now()->addMinutes(self::OTP_TTL_MINUTES);

        $reset = DB::transaction(function () use ($user, $normalized, $otp, $token, $expiresAt) {
            $locked = StaffUser::query()->lockForUpdate()->findOrFail($user->id);
            SuperadminPasswordReset::query()
                ->where('staff_user_id', $locked->id)
                ->whereNull('used_at')
                ->update(['used_at' => $this->dbNow()]);

            $record = SuperadminPasswordReset::create([
                'staff_user_id' => $locked->id,
                'email' => $normalized,
                'otp_hash' => Hash::make($otp),
                'token_hash' => hash('sha256', $token),
                'attempts' => 0,
                'expires_at' => $expiresAt,
                'created_at' => now(),
            ]);

            $this->workflow->audit(
                $locked,
                'staff',
                $locked->id,
                'PASSWORD_RESET_REQUESTED',
                'Permintaan OTP reset password Super Admin dikirim ke email.'
            );

            return $record;
        });

        try {
            Mail::to($user->email)->send(new SuperadminPasswordResetMail($user, $otp, $token, $expiresAt));
        } catch (\Throwable $e) {
            $reset->update(['used_at' => now()]);
            RateLimiter::clear($cooldownKey);
            Log::error('Gagal mengirim email reset password Super Admin.', [
                'staff_user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'email' => 'Gagal mengirim email OTP. Periksa konfigurasi MAIL_* / SMTP server di .env.',
            ]);
        }

        return [
            'email' => $normalized,
            'expires_minutes' => self::OTP_TTL_MINUTES,
        ];
    }

    public function verifyOtp(string $email, string $otp): SuperadminPasswordReset
    {
        $normalizedEmail = $this->normalizeEmail($email);
        $normalizedOtp = $this->normalizeOtp($otp);

        Validator::make(
            ['email' => $normalizedEmail, 'otp' => $normalizedOtp],
            ['email' => 'required|email:rfc|max:150', 'otp' => 'required|digits:6'],
            [
                'email.required' => 'Email Super Admin diperlukan.',
                'email.email' => 'Format email tidak valid.',
                'otp.required' => 'Masukkan kode OTP 6 digit.',
                'otp.digits' => 'Kode OTP harus 6 digit angka.',
            ]
        )->validate();

        $outcome = DB::transaction(function () use ($normalizedEmail, $normalizedOtp) {
            $user = $this->findActiveSuperadminByEmail($normalizedEmail);
            if (! $user) {
                return ['error' => 'Kode OTP tidak valid atau sudah kedaluwarsa.'];
            }

            $reset = SuperadminPasswordReset::query()
                ->where('staff_user_id', $user->id)
                ->whereRaw('lower(email) = ?', [$normalizedEmail])
                ->whereNull('used_at')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if (! $reset || ! $reset->expires_at->isFuture()) {
                return ['error' => 'Kode OTP tidak valid atau sudah kedaluwarsa. Silakan minta kode baru.'];
            }

            if ($error = $this->checkOtpAndTrackAttempts($reset, $normalizedOtp)) {
                return ['error' => $error];
            }

            if ($reset->verified_at === null) {
                $reset->verified_at = now();
                $reset->save();
            }

            return ['reset' => $reset];
        });

        if (isset($outcome['error'])) {
            throw ValidationException::withMessages(['otp' => $outcome['error']]);
        }

        return $outcome['reset'];
    }

    public function findActiveResetByToken(string $token, string $email): ?SuperadminPasswordReset
    {
        $normalizedEmail = $this->normalizeEmail($email);
        $token = trim($token);
        if ($normalizedEmail === '' || ! preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }

        $user = $this->findActiveSuperadminByEmail($normalizedEmail);
        if (! $user) {
            return null;
        }

        $tokenHash = hash('sha256', $token);
        $reset = SuperadminPasswordReset::query()
            ->where('staff_user_id', $user->id)
            ->whereRaw('lower(email) = ?', [$normalizedEmail])
            ->where('token_hash', $tokenHash)
            ->whereNull('used_at')
            ->where('expires_at', '>', $this->dbNow())
            ->first();

        if (! $reset || ! hash_equals($reset->token_hash, $tokenHash)) {
            return null;
        }

        return $reset;
    }

    public function completeVerifiedReset(int $resetId, string $email, string $password, string $passwordConfirmation): StaffUser
    {
        $normalizedEmail = $this->normalizeEmail($email);
        $this->validateNewPasswordPayload($password, $passwordConfirmation);

        $outcome = DB::transaction(function () use ($resetId, $normalizedEmail, $password) {
            $user = $this->lockActiveSuperadminByEmail($normalizedEmail);
            if (! $user) {
                return ['field' => 'password', 'error' => 'Sesi verifikasi reset password tidak valid atau sudah kedaluwarsa.'];
            }

            $reset = SuperadminPasswordReset::query()
                ->whereKey($resetId)
                ->where('staff_user_id', $user->id)
                ->whereRaw('lower(email) = ?', [$normalizedEmail])
                ->whereNotNull('verified_at')
                ->whereNull('used_at')
                ->lockForUpdate()
                ->first();

            if (! $reset || ! $reset->expires_at->isFuture()) {
                return ['field' => 'password', 'error' => 'Sesi verifikasi OTP sudah kedaluwarsa. Silakan ulangi proses lupa password.'];
            }

            if (Hash::check($password, $user->password_hash)) {
                return ['field' => 'password', 'error' => 'Password baru harus berbeda dari password saat ini.'];
            }

            $this->applyResetPassword($user, $reset, $password);

            return ['user' => $user];
        });

        if (isset($outcome['error'])) {
            throw ValidationException::withMessages([$outcome['field'] => $outcome['error']]);
        }

        return $outcome['user'];
    }

    public function resetPassword(string $email, string $otp, string $password, string $passwordConfirmation, ?string $urlToken = null): StaffUser
    {
        $normalizedEmail = $this->normalizeEmail($email);
        $normalizedOtp = $this->normalizeOtp($otp);
        $urlToken = $urlToken !== null ? trim($urlToken) : null;

        Validator::make(
            ['email' => $normalizedEmail, 'otp' => $normalizedOtp],
            ['email' => 'required|email:rfc|max:150', 'otp' => 'required|digits:6'],
            [
                'otp.required' => 'Masukkan kode OTP 6 digit.',
                'otp.digits' => 'Kode OTP harus 6 digit angka.',
            ]
        )->validate();

        $this->validateNewPasswordPayload($password, $passwordConfirmation);

        if ($urlToken !== null && ! preg_match('/^[a-f0-9]{64}$/', $urlToken)) {
            throw ValidationException::withMessages([
                'otp' => 'Tautan reset password tidak valid atau sudah kedaluwarsa.',
            ]);
        }

        $outcome = DB::transaction(function () use ($normalizedEmail, $normalizedOtp, $password, $urlToken) {
            $user = $this->lockActiveSuperadminByEmail($normalizedEmail);
            if (! $user) {
                return ['field' => 'otp', 'error' => 'Permintaan reset tidak valid atau sudah kedaluwarsa.'];
            }

            $query = SuperadminPasswordReset::query()
                ->where('staff_user_id', $user->id)
                ->whereRaw('lower(email) = ?', [$normalizedEmail])
                ->whereNull('used_at');

            if ($urlToken !== null) {
                $query->where('token_hash', hash('sha256', $urlToken));
            } else {
                $query->orderByDesc('id');
            }

            $reset = $query->lockForUpdate()->first();

            if (! $reset || ! $reset->expires_at->isFuture()) {
                return ['field' => 'otp', 'error' => 'Kode OTP atau tautan reset sudah kedaluwarsa. Silakan minta ulang.'];
            }

            if ($urlToken !== null && ! hash_equals($reset->token_hash, hash('sha256', $urlToken))) {
                return ['field' => 'otp', 'error' => 'Tautan reset password tidak valid.'];
            }

            if ($error = $this->checkOtpAndTrackAttempts($reset, $normalizedOtp)) {
                return ['field' => 'otp', 'error' => $error];
            }

            if (Hash::check($password, $user->password_hash)) {
                return ['field' => 'password', 'error' => 'Password baru harus berbeda dari password saat ini.'];
            }

            $this->applyResetPassword($user, $reset, $password);

            return ['user' => $user];
        });

        if (isset($outcome['error'])) {
            throw ValidationException::withMessages([$outcome['field'] => $outcome['error']]);
        }

        return $outcome['user'];
    }

    public function updateEmail(StaffUser $actor, string $email, string $currentPassword): StaffUser
    {
        $user = $actor->fresh();
        if (! $user || ! $user->active || ! $user->isRole('superadmin')) {
            throw new AuthorizationException('Akses Super Admin diperlukan.');
        }

        $normalized = $this->normalizeEmail($email);
        Validator::make(
            ['email' => $normalized, 'current_password' => $currentPassword],
            ['email' => 'required|email:rfc|max:150', 'current_password' => 'required|string|max:100'],
            [
                'email.required' => 'Email Super Admin wajib diisi.',
                'email.email' => 'Format email tidak valid.',
                'email.max' => 'Email maksimal 150 karakter.',
                'current_password.required' => 'Masukkan password saat ini untuk konfirmasi.',
            ]
        )->validate();

        if (! Hash::check($currentPassword, $user->password_hash)) {
            throw ValidationException::withMessages(['current_password' => 'Password saat ini tidak sesuai.']);
        }

        return DB::transaction(function () use ($user, $normalized) {
            DB::select('SELECT pg_advisory_xact_lock(3002)');
            $locked = StaffUser::query()->whereNull('archived_at')->lockForUpdate()->findOrFail($user->id);

            $duplicate = StaffUser::query()
                ->whereRaw('lower(email) = ?', [$normalized])
                ->where('id', '<>', $locked->id)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages(['email' => 'Email ini sudah digunakan oleh akun lain.']);
            }

            if ($locked->email !== $normalized) {
                $locked->email = $normalized;
                $locked->save();

                SuperadminPasswordReset::query()
                    ->where('staff_user_id', $locked->id)
                    ->whereNull('used_at')
                    ->update(['used_at' => $this->dbNow()]);

                $this->workflow->audit(
                    $locked,
                    'staff',
                    $locked->id,
                    'UPDATE_EMAIL',
                    'Email pemulihan Super Admin diperbarui.'
                );
            }

            return $locked;
        });
    }

    public function changePassword(
        StaffUser $actor,
        string $currentPassword,
        string $newPassword,
        string $newPasswordConfirmation,
        ?string $currentSessionId = null,
    ): StaffUser {
        $user = $actor->fresh();
        if (! $user || ! $user->active || ! $user->isRole('superadmin')) {
            throw new AuthorizationException('Akses Super Admin diperlukan.');
        }

        Validator::make(
            [
                'current_password' => $currentPassword,
                'new_password' => $newPassword,
                'new_password_confirmation' => $newPasswordConfirmation,
            ],
            [
                'current_password' => 'required|string|max:100',
                'new_password' => 'required|string|min:10|max:100|confirmed',
            ],
            [
                'current_password.required' => 'Masukkan password saat ini.',
                'new_password.required' => 'Masukkan password baru.',
                'new_password.min' => 'Password baru minimal 10 karakter.',
                'new_password.max' => 'Password baru maksimal 100 karakter.',
                'new_password.confirmed' => 'Konfirmasi password baru tidak sesuai.',
            ]
        )->validate();

        if (! Hash::check($currentPassword, $user->password_hash)) {
            throw ValidationException::withMessages(['current_password' => 'Password saat ini tidak sesuai.']);
        }

        if (Hash::check($newPassword, $user->password_hash)) {
            throw ValidationException::withMessages(['new_password' => 'Password baru harus berbeda dari password saat ini.']);
        }

        return DB::transaction(function () use ($user, $newPassword, $currentSessionId) {
            DB::select('SELECT pg_advisory_xact_lock(3002)');
            $locked = StaffUser::query()->whereNull('archived_at')->lockForUpdate()->findOrFail($user->id);

            $locked->password_hash = Hash::make($newPassword);
            $locked->remember_token = null;
            $locked->save();

            SuperadminPasswordReset::query()
                ->where('staff_user_id', $locked->id)
                ->whereNull('used_at')
                ->update(['used_at' => $this->dbNow()]);

            $this->invalidateUserSessions($locked->id, $currentSessionId);

            $this->workflow->audit(
                $locked,
                'staff',
                $locked->id,
                'CHANGE_PASSWORD',
                'Password Super Admin diperbarui.'
            );

            return $locked;
        });
    }

    private function lockActiveSuperadminByEmail(string $normalizedEmail): ?StaffUser
    {
        return StaffUser::query()
            ->where('active', true)
            ->whereNull('archived_at')
            ->where('username', '<>', '__system')
            ->whereRaw('lower(email) = ?', [$normalizedEmail])
            ->whereHas('role', fn ($q) => $q->where('code', 'superadmin'))
            ->lockForUpdate()
            ->first();
    }

    private function checkOtpAndTrackAttempts(SuperadminPasswordReset $reset, string $normalizedOtp): ?string
    {
        if ($reset->attempts >= self::MAX_OTP_ATTEMPTS) {
            $reset->update(['used_at' => now()]);

            return 'Terlalu banyak percobaan OTP salah. Silakan minta kode OTP baru.';
        }

        if (! Hash::check($normalizedOtp, $reset->otp_hash)) {
            $attempts = $reset->attempts + 1;
            $reset->attempts = $attempts;
            if ($attempts >= self::MAX_OTP_ATTEMPTS) {
                $reset->used_at = now();
            }
            $reset->save();

            return $attempts >= self::MAX_OTP_ATTEMPTS
                ? 'Terlalu banyak percobaan OTP salah. Silakan minta kode OTP baru.'
                : 'Kode OTP tidak sesuai. Sisa percobaan: '.(self::MAX_OTP_ATTEMPTS - $attempts).'.';
        }

        return null;
    }

    private function validateNewPasswordPayload(string $password, string $passwordConfirmation): void
    {
        Validator::make(
            [
                'password' => $password,
                'password_confirmation' => $passwordConfirmation,
            ],
            [
                'password' => 'required|string|min:10|max:100|confirmed',
            ],
            [
                'password.required' => 'Masukkan password baru.',
                'password.min' => 'Password baru minimal 10 karakter.',
                'password.max' => 'Password baru maksimal 100 karakter.',
                'password.confirmed' => 'Konfirmasi password baru tidak sesuai.',
            ]
        )->validate();
    }

    private function applyResetPassword(StaffUser $user, SuperadminPasswordReset $reset, string $password): void
    {
        $user->password_hash = Hash::make($password);
        $user->remember_token = null;
        $user->save();

        $reset->verified_at ??= now();
        $reset->used_at = now();
        $reset->save();

        SuperadminPasswordReset::query()
            ->where('staff_user_id', $user->id)
            ->whereNull('used_at')
            ->update(['used_at' => $this->dbNow()]);

        $this->invalidateUserSessions($user->id);

        $this->workflow->audit(
            $user,
            'staff',
            $user->id,
            'PASSWORD_RESET_COMPLETED',
            'Password Super Admin berhasil direset melalui OTP email.'
        );
    }

    private function dbNow(): string
    {
        return now()->utc()->format('Y-m-d H:i:sP');
    }

    private function invalidateUserSessions(int $userId, ?string $exceptSessionId = null): void
    {
        if (config('session.driver') === 'database' && Schema::hasTable('sessions')) {
            DB::table('sessions')
                ->where('user_id', $userId)
                ->when($exceptSessionId, fn ($q) => $q->where('id', '<>', $exceptSessionId))
                ->delete();
        }
    }
}
