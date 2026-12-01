<?php

namespace App\Livewire;

use App\Models\StaffUser;
use App\Services\SuperadminPasswordService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.app')]
class SuperadminSecurity extends Component
{
    public string $email = '';

    public string $email_current_password = '';

    public string $current_password = '';

    public string $new_password = '';

    public string $new_password_confirmation = '';

    public string $emailNotice = '';

    public string $passwordNotice = '';

    public string $mailTestNotice = '';

    private function guard(): StaffUser
    {
        $user = auth()->user()?->fresh();
        abort_unless($user && $user->active && $user->isRole('superadmin'), 403);

        return $user;
    }

    public function mount(): void
    {
        $user = $this->guard();
        $this->email = (string) ($user->email ?? '');
    }

    public function saveEmail(SuperadminPasswordService $service): void
    {
        $user = $this->guard();
        $this->reset('emailNotice', 'passwordNotice', 'mailTestNotice');
        $this->resetValidation();

        try {
            $updated = $service->updateEmail($user, $this->email, $this->email_current_password);
        } catch (ValidationException $e) {
            $errors = $e->errors();
            if (isset($errors['current_password'])) {
                $errors['email_current_password'] = $errors['current_password'];
                unset($errors['current_password']);
            }
            $this->email_current_password = '';
            throw ValidationException::withMessages($errors);
        }

        Auth::setUser($updated);
        $this->email = (string) $updated->email;
        $this->email_current_password = '';
        $this->emailNotice = 'Email pemulihan Super Admin berhasil disimpan. Fitur Lupa Password akan mengirim OTP ke email ini.';
    }

    public function sendTestEmail(SuperadminPasswordService $service): void
    {
        $user = $this->guard();
        $this->reset('emailNotice', 'passwordNotice', 'mailTestNotice');
        $this->resetValidation();

        $service->sendTestEmail($user);
        $this->mailTestNotice = 'Email uji coba berhasil dikirim ke '.$user->email.'. Periksa kotak masuk atau folder Spam.';
    }

    public function savePassword(SuperadminPasswordService $service): void
    {
        $user = $this->guard();
        $this->reset('emailNotice', 'passwordNotice', 'mailTestNotice');
        $this->resetValidation();

        try {
            $updated = $service->changePassword(
                $user,
                $this->current_password,
                $this->new_password,
                $this->new_password_confirmation,
                session()->getId()
            );
        } catch (ValidationException $e) {
            $this->reset('current_password', 'new_password', 'new_password_confirmation');
            throw $e;
        }

        Auth::setUser($updated);
        session()->regenerate();
        $this->reset('current_password', 'new_password', 'new_password_confirmation');
        $this->passwordNotice = 'Password Super Admin berhasil diperbarui. Sesi perangkat lain telah dikeluarkan.';
    }

    public function render(SuperadminPasswordService $service)
    {
        $actor = $this->guard();

        return view('livewire.superadmin-security', [
            'actor' => $actor,
            'mailStatus' => $service->mailDiagnostics(),
        ])->title('Keamanan Super Admin · PURO');
    }
}
