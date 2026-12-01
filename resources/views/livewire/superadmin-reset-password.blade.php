<div class="container page-shell">
    <div class="auth-layout">
        <section class="auth-aside">
            <div>
                <span class="eyebrow auth-kicker">PURO / EMAIL VERIFICATION</span>
                <h2>Ganti password<br>Super Admin<br><span class="accent-word">dengan OTP.</span></h2>
                <p>Masukkan 6 digit kode OTP yang tertera di email beserta password baru akun Super Admin Anda.</p>
            </div>
            <span class="eyebrow">VERIFIKASI DUA LAPIS · TAUTAN EMAIL + KODE OTP</span>
        </section>
        <section class="auth-panel">
            <span class="pill {{ $validLink ? 'green' : 'amber' }}">{{ $validLink ? 'TAUTAN EMAIL VALID' : 'TAUTAN TIDAK VALID' }}</span>
            <h1>Ganti password.</h1>

            @if (! $validLink)
                <div class="notice error" role="alert">
                    <strong>Tautan tidak dapat digunakan.</strong> Tautan ganti password sudah kedaluwarsa, pernah digunakan, atau email tidak sesuai.
                </div>
                <div class="inline-actions">
                    <a href="{{ route('staff.forgot-password') }}" wire:navigate class="btn btn-dark btn-wide">Minta Kode OTP Baru ↗</a>
                </div>
            @else
                <p class="muted">Mengganti password untuk email <strong>{{ $maskedEmail }}</strong>. Masukkan kode OTP dari email yang sama untuk melanjutkan.</p>
                @include('partials.feedback')
                <form wire:submit="submit">
                    <div class="field-wrap">
                        <label for="reset-otp">Kode OTP (6 digit dari email)</label>
                        <input class="field" id="reset-otp" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" wire:model="otp" placeholder="000000" required autofocus>
                    </div>
                    <div class="field-wrap">
                        <label for="reset-new-password">Password baru (minimal 10 karakter)</label>
                        <input class="field" id="reset-new-password" type="password" wire:model="password" autocomplete="new-password" minlength="10" maxlength="100" placeholder="Masukkan password baru" required>
                    </div>
                    <div class="field-wrap">
                        <label for="reset-confirm-password">Konfirmasi password baru</label>
                        <input class="field" id="reset-confirm-password" type="password" wire:model="password_confirmation" autocomplete="new-password" minlength="10" maxlength="100" placeholder="Ulangi password baru" required>
                    </div>
                    <button type="submit" class="btn btn-dark btn-wide" wire:loading.attr="disabled">Ganti Password Sekarang ↗</button>
                </form>
            @endif

            <div class="inline-actions">
                <a href="{{ route('login') }}" wire:navigate class="inline-link">← Kembali ke login staf</a>
            </div>
        </section>
    </div>
</div>
