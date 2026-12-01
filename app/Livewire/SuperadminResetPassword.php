<?php

namespace App\Livewire;

use App\Services\SuperadminPasswordService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('components.layouts.app')]
class SuperadminResetPassword extends Component
{
    #[Locked]
    public string $token = '';

    #[Locked]
    public string $email = '';

    #[Locked]
    public bool $validLink = false;

    public string $otp = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(string $token, SuperadminPasswordService $service): void
    {
        $this->token = trim($token);
        $this->email = $service->normalizeEmail((string) request()->query('email', ''));
        $this->validLink = $service->findActiveResetByToken($this->token, $this->email) !== null;
    }

    public function submit(SuperadminPasswordService $service): void
    {
        $this->resetValidation();
        $this->validLink = $service->findActiveResetByToken($this->token, $this->email) !== null;
        if (! $this->validLink) {
            $this->addError('otp', 'Tautan ganti password sudah kedaluwarsa atau telah digunakan. Silakan minta kode OTP baru.');

            return;
        }

        $service->resetPassword(
            $this->email,
            $this->otp,
            $this->password,
            $this->password_confirmation,
            $this->token
        );

        if (auth()->check()) {
            Auth::logout();
            request()->session()->invalidate();
            request()->session()->regenerateToken();
        }

        $this->reset('otp', 'password', 'password_confirmation');
        session()->flash('success', 'Password Super Admin berhasil diperbarui. Silakan masuk dengan password baru.');
        $this->redirectRoute('login', navigate: true);
    }

    public function render(SuperadminPasswordService $service)
    {
        return view('livewire.superadmin-reset-password', [
            'maskedEmail' => $this->email !== '' ? $service->maskEmail($this->email) : '',
        ])->title('Ganti Password via Email · PURO');
    }
}
