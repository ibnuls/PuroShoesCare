<?php

namespace App\Livewire;

use App\Services\SuperadminPasswordService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('components.layouts.app')]
class SuperadminForgotPassword extends Component
{
    #[Locked]
    public int $step = 1;

    public string $email = '';

    #[Locked]
    public string $submittedEmail = '';

    public string $otp = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $statusMessage = '';

    public function mount()
    {
        if (auth()->check()) {
            $user = auth()->user();
            if ($user?->isRole('superadmin')) {
                return $this->redirectRoute('staff.security', navigate: true);
            }

            return $this->redirectRoute('staff.dashboard', navigate: true);
        }
    }

    public function sendOtp(SuperadminPasswordService $service): void
    {
        $this->resetValidation();
        $result = $service->requestReset($this->email, (string) request()->ip());

        $this->submittedEmail = $result['email'];
        $this->email = $result['email'];
        $this->step = 2;
        $this->reset('otp', 'password', 'password_confirmation');
        session()->forget('puro_superadmin_verified_reset');

        $this->statusMessage = 'Jika email tersebut terdaftar sebagai Super Admin aktif, kami telah mengirimkan kode OTP (6 digit) dan tautan ganti password ke '
            .$service->maskEmail($this->submittedEmail).'. Berlaku '.$result['expires_minutes'].' menit.';
    }

    public function resendOtp(SuperadminPasswordService $service): void
    {
        $this->resetValidation();
        if ($this->submittedEmail === '') {
            $this->step = 1;

            return;
        }

        $result = $service->requestReset($this->submittedEmail, (string) request()->ip());
        $this->reset('otp');
        session()->forget('puro_superadmin_verified_reset');

        $this->statusMessage = 'Permintaan kirim ulang OTP diproses untuk '
            .$service->maskEmail($this->submittedEmail).'. Berlaku '.$result['expires_minutes'].' menit.';
    }

    public function verifyOtp(SuperadminPasswordService $service): void
    {
        $this->resetValidation();
        if ($this->submittedEmail === '') {
            $this->step = 1;

            return;
        }

        $reset = $service->verifyOtp($this->submittedEmail, $this->otp);
        session([
            'puro_superadmin_verified_reset' => [
                'id' => $reset->id,
                'email' => $this->submittedEmail,
                'expires_at' => $reset->expires_at->timestamp,
            ],
        ]);

        $this->reset('otp', 'password', 'password_confirmation');
        $this->step = 3;
        $this->statusMessage = 'Kode OTP terverifikasi. Buat password baru untuk akun Super Admin Anda.';
    }

    public function savePassword(SuperadminPasswordService $service): void
    {
        $this->resetValidation();
        $proof = session('puro_superadmin_verified_reset');
        if (! is_array($proof)
            || ($proof['email'] ?? '') !== $this->submittedEmail
            || (int) ($proof['expires_at'] ?? 0) < now()->timestamp) {
            session()->forget('puro_superadmin_verified_reset');
            $this->step = 1;
            $this->addError('email', 'Sesi verifikasi OTP sudah kedaluwarsa. Silakan minta kode OTP baru.');

            return;
        }

        $service->completeVerifiedReset(
            (int) $proof['id'],
            $this->submittedEmail,
            $this->password,
            $this->password_confirmation
        );

        session()->forget('puro_superadmin_verified_reset');
        $this->reset('password', 'password_confirmation', 'otp');
        session()->flash('success', 'Password Super Admin berhasil diperbarui. Silakan masuk dengan password baru.');
        $this->redirectRoute('login', navigate: true);
    }

    public function changeEmail(): void
    {
        session()->forget('puro_superadmin_verified_reset');
        $this->reset('otp', 'password', 'password_confirmation', 'statusMessage');
        $this->resetValidation();
        $this->step = 1;
    }

    public function render(SuperadminPasswordService $service)
    {
        $cooldown = $this->submittedEmail !== '' ? $service->resendWaitSeconds($this->submittedEmail) : 0;
        $mailDiag = $service->mailDiagnostics();

        return view('livewire.superadmin-forgot-password', [
            'cooldown' => $cooldown,
            'maskedEmail' => $this->submittedEmail !== '' ? $service->maskEmail($this->submittedEmail) : '',
            'mailWarning' => app()->isLocal() && ! $mailDiag['ready'] ? $mailDiag['message'] : '',
        ])->title('Lupa Password Super Admin · PURO');
    }
}
