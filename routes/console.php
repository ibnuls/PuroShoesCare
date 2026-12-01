<?php

use App\Models\Role;
use App\Models\StaffUser;
use App\Services\Knowledge;
use App\Services\SuperadminPasswordService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

Artisan::command('puro:knowledge-sync {--embed : Kirim chunk baru ke Gemini embedding}', function (Knowledge $knowledge) {
    try {
        $result = $knowledge->sync((bool) $this->option('embed'));
        $this->info("Dokumen: {$result['documents']}; chunk baru di-embed: {$result['embedded']}.");
    } catch (Throwable $e) {
        $this->error($e->getMessage());

        return 1;
    }
})->purpose('Impor Markdown, TXT, PDF teks dan perbarui indeks RAG');
Artisan::command('puro:create-admin {username}', function () {
    $username = strtolower($this->argument('username'));
    if (! preg_match('/^[a-z0-9._-]{3,40}$/', $username)) {
        $this->error('Username 3–40 huruf kecil, angka, titik, garis bawah atau minus.');

        return 1;
    }
    if (StaffUser::where('username', $username)->exists()) {
        $this->error('Username sudah digunakan.');

        return 1;
    }
    $name = $this->ask('Nama lengkap');
    $emailInput = trim((string) $this->ask('Email pemulihan Super Admin (opsional, untuk Lupa Password)'));
    $email = $emailInput !== '' ? mb_strtolower($emailInput) : null;
    if ($email !== null) {
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            $this->error('Format email tidak valid.');

            return 1;
        }
        if (StaffUser::whereRaw('lower(email) = ?', [$email])->exists()) {
            $this->error('Email sudah digunakan oleh akun lain.');

            return 1;
        }
    }
    $password = $this->secret('Password baru (minimal 10 karakter)');
    $confirmation = $this->secret('Ulangi password');
    if (! $name || strlen($password ?? '') < 10 || $password !== $confirmation) {
        $this->error('Nama/password tidak valid atau konfirmasi berbeda.');

        return 1;
    }
    $role = Role::where('code', 'superadmin')->firstOrFail();
    StaffUser::create(['username' => $username, 'email' => $email, 'full_name' => $name, 'password_hash' => Hash::make($password), 'role_id' => $role->id, 'active' => true]);
    $this->info('Super Admin dibuat. Masuk melalui /staff/login.');
})->purpose('Buat Super Admin dengan password tersembunyi');

Artisan::command('puro:admin-email {username} {email}', function () {
    $username = strtolower(trim($this->argument('username')));
    $email = mb_strtolower(trim($this->argument('email')));
    if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        $this->error('Format email tidak valid.');

        return 1;
    }
    $user = StaffUser::where('username', $username)
        ->whereNull('archived_at')
        ->whereHas('role', fn ($q) => $q->where('code', 'superadmin'))
        ->first();
    if (! $user) {
        $this->error('Akun Super Admin tidak ditemukan.');

        return 1;
    }
    if (StaffUser::whereRaw('lower(email) = ?', [$email])->where('id', '<>', $user->id)->exists()) {
        $this->error('Email sudah digunakan oleh akun lain.');

        return 1;
    }
    $user->update(['email' => $email]);
    $this->info("Email pemulihan untuk @{$user->username} berhasil diatur ke {$email}.");
})->purpose('Atur atau perbarui email pemulihan Super Admin');

Artisan::command('puro:test-mail {email?}', function (SuperadminPasswordService $service) {
    $diag = $service->mailDiagnostics();
    if (! $diag['ready']) {
        $this->error($diag['message']);

        return 1;
    }

    $target = mb_strtolower(trim((string) ($this->argument('email') ?: StaffUser::whereHas('role', fn ($q) => $q->where('code', 'superadmin'))->whereNotNull('email')->value('email'))));
    if (! filter_var($target, FILTER_VALIDATE_EMAIL)) {
        $this->error('Tentukan email tujuan atau atur email pemulihan Super Admin terlebih dahulu.');

        return 1;
    }

    try {
        Mail::raw("Tes pengiriman email dari PURO Care ke {$target}.", fn ($m) => $m->to($target)->subject('Tes SMTP · PURO Care'));
        $this->info("Email tes berhasil dikirim ke {$target} menggunakan mailer '{$diag['mailer']}'.");
    } catch (Throwable $e) {
        $this->error('Gagal mengirim email via SMTP: '.$e->getMessage());

        return 1;
    }
})->purpose('Uji pengiriman email SMTP ke email Super Admin');
