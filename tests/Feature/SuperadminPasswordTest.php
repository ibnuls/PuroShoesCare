<?php

namespace Tests\Feature;

use App\Livewire\Management;
use App\Livewire\StaffLogin;
use App\Livewire\SuperadminForgotPassword;
use App\Livewire\SuperadminResetPassword;
use App\Livewire\SuperadminSecurity;
use App\Mail\SuperadminPasswordResetMail;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\StaffUser;
use App\Models\SuperadminPasswordReset;
use App\Services\Masters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class SuperadminPasswordTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function actor(string $username = 'superadmin'): StaffUser
    {
        return StaffUser::where('username', $username)->firstOrFail();
    }

    public function test_login_and_forgot_password_pages_render_and_enforce_guest_redirects(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Lupa password Super Admin?')
            ->assertSee(route('staff.forgot-password'));

        $this->get(route('staff.forgot-password'))
            ->assertOk()
            ->assertSee('Masukkan email owner.')
            ->assertDontSee('puro-assistant');

        $this->actingAs($this->actor('superadmin'))
            ->get(route('staff.forgot-password'))
            ->assertRedirect(route('staff.security'));

        $this->actingAs($this->actor('admin01'))
            ->get(route('staff.forgot-password'))
            ->assertRedirect(route('staff.dashboard'));
    }

    public function test_security_page_is_restricted_to_active_superadmin(): void
    {
        $this->get(route('staff.security'))->assertRedirect(route('login'));

        foreach (['admin01', 'teknisi01', 'qc01', 'kurir01'] as $username) {
            $this->actingAs($this->actor($username))
                ->get(route('staff.security'))
                ->assertForbidden();
        }

        $this->actingAs($this->actor('superadmin'))
            ->get(route('staff.security'))
            ->assertOk()
            ->assertSee('EMAIL BELUM DIATUR')
            ->assertSee('Keamanan Akun');
    }

    public function test_superadmin_can_configure_recovery_email_and_change_password(): void
    {
        $superadmin = $this->actor('superadmin');
        $otherRoot = StaffUser::create([
            'role_id' => Role::where('code', 'superadmin')->value('id'),
            'username' => 'owner2',
            'email' => 'taken@puro.test',
            'full_name' => 'Second Owner',
            'password_hash' => Hash::make('AnotherPass123!'),
            'active' => true,
        ]);
        $this->assertNotNull($otherRoot);

        $this->actingAs($superadmin);

        // Wrong confirmation password when updating email is rejected
        Livewire::test(SuperadminSecurity::class)
            ->set('email', 'Owner@PuroCare.test')
            ->set('email_current_password', 'WrongPass123!')
            ->call('saveEmail')
            ->assertHasErrors('email_current_password');

        $this->assertNull($superadmin->fresh()->email);

        // Duplicate email is rejected
        Livewire::test(SuperadminSecurity::class)
            ->set('email', 'TAKEN@PURO.TEST')
            ->set('email_current_password', 'Demo123!')
            ->call('saveEmail')
            ->assertHasErrors('email');

        // Valid email update persists normalized lowercase email and writes audit log
        Livewire::test(SuperadminSecurity::class)
            ->set('email', '  Owner@PuroCare.test ')
            ->set('email_current_password', 'Demo123!')
            ->call('saveEmail')
            ->assertHasNoErrors()
            ->assertSet('email', 'owner@purocare.test');

        $this->assertSame('owner@purocare.test', $superadmin->fresh()->email);
        $this->assertTrue(AuditLog::where('action', 'UPDATE_EMAIL')->where('actor_id', $superadmin->id)->exists());

        // Same password or weak password or wrong current password is rejected
        Livewire::test(SuperadminSecurity::class)
            ->set('current_password', 'WrongCurrent123!')
            ->set('new_password', 'NewStrongPass123!')
            ->set('new_password_confirmation', 'NewStrongPass123!')
            ->call('savePassword')
            ->assertHasErrors('current_password');

        Livewire::test(SuperadminSecurity::class)
            ->set('current_password', 'Demo123!')
            ->set('new_password', 'Demo123!')
            ->set('new_password_confirmation', 'Demo123!')
            ->call('savePassword')
            ->assertHasErrors('new_password');

        Livewire::test(SuperadminSecurity::class)
            ->set('current_password', 'Demo123!')
            ->set('new_password', 'short')
            ->set('new_password_confirmation', 'short')
            ->call('savePassword')
            ->assertHasErrors('new_password');

        // Valid password change updates hash, clears remember token, and logs audit
        $superadmin->forceFill(['remember_token' => 'old-remember-token'])->save();

        Livewire::test(SuperadminSecurity::class)
            ->set('current_password', 'Demo123!')
            ->set('new_password', 'NewOwnerPass123!')
            ->set('new_password_confirmation', 'NewOwnerPass123!')
            ->call('savePassword')
            ->assertHasNoErrors()
            ->assertSet('passwordNotice', 'Password Super Admin berhasil diperbarui. Sesi perangkat lain telah dikeluarkan.');

        $fresh = $superadmin->fresh();
        $this->assertTrue(Hash::check('NewOwnerPass123!', $fresh->password_hash));
        $this->assertFalse(Hash::check('Demo123!', $fresh->password_hash));
        $this->assertNull($fresh->remember_token);
        $this->assertTrue(AuditLog::where('action', 'CHANGE_PASSWORD')->where('actor_id', $superadmin->id)->exists());

        // Re-login works only with new password
        auth()->logout();
        Livewire::test(StaffLogin::class)
            ->set('username', 'superadmin')
            ->set('password', 'Demo123!')
            ->call('login')
            ->assertHasErrors('username');

        Livewire::test(StaffLogin::class)
            ->set('username', 'superadmin')
            ->set('password', 'NewOwnerPass123!')
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('staff.dashboard'));
    }

    public function test_forgot_password_does_not_send_mail_or_leak_for_unknown_or_inactive_accounts(): void
    {
        Mail::fake();

        $superadmin = $this->actor('superadmin');
        $superadmin->update(['email' => 'owner@puro.test', 'active' => false]);

        Livewire::test(SuperadminForgotPassword::class)
            ->set('email', 'unknown@puro.test')
            ->call('sendOtp')
            ->assertHasNoErrors()
            ->assertSet('step', 2);

        Livewire::test(SuperadminForgotPassword::class)
            ->set('email', 'owner@puro.test')
            ->call('sendOtp')
            ->assertHasNoErrors()
            ->assertSet('step', 2);

        Mail::assertNothingSent();
        $this->assertSame(0, SuperadminPasswordReset::count());
    }

    public function test_forgot_password_otp_flow_sends_email_verifies_otp_and_resets_password(): void
    {
        Mail::fake();

        $superadmin = $this->actor('superadmin');
        $superadmin->update([
            'email' => 'owner@purocare.test',
            'remember_token' => 'existing-remember-token',
        ]);

        $capturedOtp = null;
        $capturedUrl = null;

        $component = Livewire::test(SuperadminForgotPassword::class)
            ->set('email', 'Owner@PuroCare.test')
            ->call('sendOtp')
            ->assertHasNoErrors()
            ->assertSet('step', 2);

        Mail::assertSent(SuperadminPasswordResetMail::class, function (SuperadminPasswordResetMail $mail) use (&$capturedOtp, &$capturedUrl, $superadmin) {
            $capturedOtp = $mail->otp;
            $capturedUrl = $mail->resetUrl;

            return $mail->hasTo($superadmin->email)
                && preg_match('/^\d{6}$/', $mail->otp) === 1
                && str_contains($mail->render(), $mail->otp)
                && str_contains($mail->render(), $mail->resetUrl);
        });

        $reset = SuperadminPasswordReset::sole();
        $this->assertNotSame($capturedOtp, $reset->otp_hash);
        $this->assertTrue(Hash::check($capturedOtp, $reset->otp_hash));

        // Audit log must never leak OTP or URL token
        $audit = AuditLog::where('action', 'PASSWORD_RESET_REQUESTED')->latest('id')->firstOrFail();
        $this->assertStringNotContainsString($capturedOtp, $audit->safe_summary);

        // Tampering session without verifying OTP cannot complete reset
        $component->set('password', 'HackedPass123!')
            ->set('password_confirmation', 'HackedPass123!')
            ->call('savePassword')
            ->assertHasErrors('email')
            ->assertSet('step', 1);

        // Request fresh OTP after cooldown
        $this->travel(61)->seconds();
        $component->set('email', 'owner@purocare.test')
            ->call('sendOtp')
            ->assertHasNoErrors()
            ->assertSet('step', 2);

        Mail::assertSent(SuperadminPasswordResetMail::class, 2);
        $latestMailOtp = null;
        Mail::assertSent(SuperadminPasswordResetMail::class, function (SuperadminPasswordResetMail $mail) use (&$latestMailOtp) {
            $latestMailOtp = $mail->otp;

            return true;
        });

        // Old OTP must no longer work
        $component->set('otp', $capturedOtp === $latestMailOtp ? '999998' : $capturedOtp)
            ->call('verifyOtp')
            ->assertHasErrors('otp')
            ->assertSet('step', 2);

        // Valid OTP advances to step 3 and completes password change
        $component->set('otp', $latestMailOtp)
            ->call('verifyOtp')
            ->assertHasNoErrors()
            ->assertSet('step', 3)
            ->set('password', 'OwnerBaruPass123!')
            ->set('password_confirmation', 'OwnerBaruPass123!')
            ->call('savePassword')
            ->assertHasNoErrors()
            ->assertRedirect(route('login'));

        $fresh = $superadmin->fresh();
        $this->assertTrue(Hash::check('OwnerBaruPass123!', $fresh->password_hash));
        $this->assertFalse(Hash::check('Demo123!', $fresh->password_hash));
        $this->assertNull($fresh->remember_token);
        $this->assertNotNull(SuperadminPasswordReset::orderByDesc('id')->first()->used_at);
        $this->assertTrue(AuditLog::where('action', 'PASSWORD_RESET_COMPLETED')->where('actor_id', $superadmin->id)->exists());

        // Login with new password succeeds
        Livewire::test(StaffLogin::class)
            ->set('username', 'superadmin')
            ->set('password', 'OwnerBaruPass123!')
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('staff.dashboard'));
    }

    public function test_reset_link_from_email_requires_otp_and_is_single_use(): void
    {
        Mail::fake();

        $superadmin = $this->actor('superadmin');
        $superadmin->update(['email' => 'owner-link@puro.test']);

        Livewire::test(SuperadminForgotPassword::class)
            ->set('email', 'owner-link@puro.test')
            ->call('sendOtp')
            ->assertHasNoErrors();

        $capturedOtp = '';
        $capturedUrl = '';
        Mail::assertSent(SuperadminPasswordResetMail::class, function (SuperadminPasswordResetMail $mail) use (&$capturedOtp, &$capturedUrl) {
            $capturedOtp = $mail->otp;
            $capturedUrl = $mail->resetUrl;

            return true;
        });

        $parts = parse_url($capturedUrl);
        parse_str($parts['query'] ?? '', $query);
        $token = basename($parts['path'] ?? '');

        $this->get($capturedUrl)
            ->assertOk()
            ->assertSee('TAUTAN EMAIL VALID')
            ->assertSee('Ganti password.');

        // Wrong OTP is rejected
        Livewire::withQueryParams(['email' => $query['email'] ?? ''])
            ->test(SuperadminResetPassword::class, ['token' => $token])
            ->assertSet('validLink', true)
            ->set('otp', $capturedOtp === '000000' ? '111111' : '000000')
            ->set('password', 'NewLinkPass123!')
            ->set('password_confirmation', 'NewLinkPass123!')
            ->call('submit')
            ->assertHasErrors('otp');

        // Correct OTP + password resets password and redirects to login
        Livewire::withQueryParams(['email' => $query['email'] ?? ''])
            ->test(SuperadminResetPassword::class, ['token' => $token])
            ->set('otp', $capturedOtp)
            ->set('password', 'NewLinkPass123!')
            ->set('password_confirmation', 'NewLinkPass123!')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('NewLinkPass123!', $superadmin->fresh()->password_hash));

        // Same link from email cannot be reused
        $this->get($capturedUrl)
            ->assertOk()
            ->assertSee('TAUTAN TIDAK VALID');
    }

    public function test_otp_locks_out_after_five_wrong_attempts_and_expires_after_ten_minutes(): void
    {
        Mail::fake();

        $superadmin = $this->actor('superadmin');
        $superadmin->update(['email' => 'lockout@puro.test']);

        $component = Livewire::test(SuperadminForgotPassword::class)
            ->set('email', 'lockout@puro.test')
            ->call('sendOtp')
            ->assertHasNoErrors();

        $otp = '';
        Mail::assertSent(SuperadminPasswordResetMail::class, function (SuperadminPasswordResetMail $mail) use (&$otp) {
            $otp = $mail->otp;

            return true;
        });
        $wrongOtp = $otp === '000000' ? '111111' : '000000';

        for ($i = 1; $i <= 5; $i++) {
            $component->set('otp', $wrongOtp)
                ->call('verifyOtp')
                ->assertHasErrors('otp');
        }

        $reset = SuperadminPasswordReset::sole();
        $this->assertSame(5, $reset->attempts);
        $this->assertNotNull($reset->used_at);

        // Even the real OTP is now rejected because the code was invalidated
        $component->set('otp', $otp)
            ->call('verifyOtp')
            ->assertHasErrors('otp');

        // Request another OTP after cooldown and verify 10-minute expiration
        $this->travel(61)->seconds();
        $component->call('resendOtp')->assertHasNoErrors();

        $newOtp = '';
        Mail::assertSent(SuperadminPasswordResetMail::class, function (SuperadminPasswordResetMail $mail) use (&$newOtp) {
            $newOtp = $mail->otp;

            return true;
        });

        $this->travel(11)->minutes();
        $component->set('otp', $newOtp)
            ->call('verifyOtp')
            ->assertHasErrors('otp');
    }

    public function test_resend_cooldown_is_enforced(): void
    {
        Mail::fake();

        $this->actor('superadmin')->update(['email' => 'cooldown@puro.test']);

        $component = Livewire::test(SuperadminForgotPassword::class)
            ->set('email', 'cooldown@puro.test')
            ->call('sendOtp')
            ->assertHasNoErrors();

        $component->call('resendOtp')->assertHasErrors('email');
        Mail::assertSent(SuperadminPasswordResetMail::class, 1);

        $this->travel(61)->seconds();
        $component->call('resendOtp')->assertHasNoErrors();
        Mail::assertSent(SuperadminPasswordResetMail::class, 2);
    }

    public function test_management_accounts_and_artisan_command_support_superadmin_email(): void
    {
        $root = $this->actor('superadmin');
        $this->actingAs($root);

        Livewire::test(Management::class, ['tab' => 'accounts'])
            ->call('edit', $root->id)
            ->set('d.email', 'owner-via-ui@puro.test')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('owner-via-ui@puro.test', $root->fresh()->email);

        // Admin cabang cannot set email or create superadmin
        $adminRoleId = Role::where('code', 'admin')->value('id');
        app(Masters::class)->account($root, $this->actor('admin01')->id, [
            'username' => 'admin01',
            'email' => 'ignored@puro.test',
            'full_name' => 'Admin Cabang 01',
            'role_id' => $adminRoleId,
            'branch_id' => $this->actor('admin01')->branch_id,
            'active' => true,
            'password' => '',
        ]);
        $this->assertNull($this->actor('admin01')->fresh()->email);

        $this->artisan('puro:admin-email', [
            'username' => 'superadmin',
            'email' => 'OwnerCLI@Puro.test',
        ])->assertExitCode(0);

        $this->assertSame('ownercli@puro.test', $root->fresh()->email);

        Mail::fake();
        Livewire::test(SuperadminSecurity::class)
            ->call('sendTestEmail')
            ->assertHasNoErrors()
            ->assertSet('mailTestNotice', 'Email uji coba berhasil dikirim ke ownercli@puro.test. Periksa kotak masuk atau folder Spam.');

        config(['mail.default' => 'log']);
        Livewire::test(SuperadminSecurity::class)
            ->call('sendTestEmail')
            ->assertHasErrors('mail')
            ->assertSee('Server email belum siap mengirim ke inbox nyata.');

        auth()->logout();
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.username' => 'ownercli@puro.test', 'mail.mailers.smtp.password' => '']);
        Livewire::test(SuperadminForgotPassword::class)
            ->set('email', 'ownercli@puro.test')
            ->call('sendOtp')
            ->assertHasErrors('email');
    }

    public function test_multiple_superadmins_with_different_emails_receive_isolated_otps_and_reset_independently(): void
    {
        Mail::fake();

        $ownerOne = $this->actor('superadmin');
        $ownerOne->update(['email' => 'owner1@puro.test']);

        $ownerTwo = StaffUser::create([
            'role_id' => Role::where('code', 'superadmin')->value('id'),
            'username' => 'owner2',
            'email' => 'owner2@gmail.com',
            'full_name' => 'Owner Kedua',
            'password_hash' => Hash::make('SecondOwner123!'),
            'active' => true,
        ]);

        $flowTwo = Livewire::test(SuperadminForgotPassword::class)
            ->set('email', 'owner2@gmail.com')
            ->call('sendOtp')
            ->assertHasNoErrors()
            ->assertSet('step', 2);

        $otpTwo = '';
        Mail::assertSent(SuperadminPasswordResetMail::class, function (SuperadminPasswordResetMail $mail) use (&$otpTwo, $ownerTwo) {
            if (! $mail->hasTo($ownerTwo->email)) {
                return false;
            }
            $otpTwo = $mail->otp;

            return str_contains($mail->render(), '@owner2')
                && ! str_contains($mail->render(), '@superadmin');
        });
        Mail::assertNotSent(SuperadminPasswordResetMail::class, fn (SuperadminPasswordResetMail $mail) => $mail->hasTo($ownerOne->email));

        $flowOne = Livewire::test(SuperadminForgotPassword::class)
            ->set('email', 'owner1@puro.test')
            ->call('sendOtp')
            ->assertHasNoErrors()
            ->assertSet('step', 2);

        $otpOne = '';
        Mail::assertSent(SuperadminPasswordResetMail::class, function (SuperadminPasswordResetMail $mail) use (&$otpOne, $ownerOne) {
            if (! $mail->hasTo($ownerOne->email)) {
                return false;
            }
            $otpOne = $mail->otp;

            return str_contains($mail->render(), '@superadmin');
        });

        // OTP milik owner1 tidak berlaku untuk owner2
        $flowTwo->set('otp', $otpOne === $otpTwo ? '000000' : $otpOne)
            ->call('verifyOtp')
            ->assertHasErrors('otp');

        // OTP milik owner2 hanya mengganti password owner2, tidak mengubah owner1
        $flowTwo->set('otp', $otpTwo)
            ->call('verifyOtp')
            ->assertHasNoErrors()
            ->assertSet('step', 3)
            ->set('password', 'Owner2Baru123!')
            ->set('password_confirmation', 'Owner2Baru123!')
            ->call('savePassword')
            ->assertHasNoErrors()
            ->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('Owner2Baru123!', $ownerTwo->fresh()->password_hash));
        $this->assertTrue(Hash::check('Demo123!', $ownerOne->fresh()->password_hash));
        $this->assertNotNull($flowOne);
    }
}
