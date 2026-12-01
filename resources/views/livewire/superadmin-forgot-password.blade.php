<div class="container page-shell">
    <div class="auth-layout">
        <section class="auth-aside">
            <div>
                <span class="eyebrow auth-kicker">PURO / SUPER ADMIN RECOVERY</span>
                <h2>Reset akses<br>owner<br><span class="accent-word">via OTP email.</span></h2>
                <p>Pemulihan password khusus Super Admin (Owner). Kode OTP dan tautan ganti password dikirim langsung ke email pemulihan terdaftar.</p>
            </div>
            <span class="eyebrow">LANGKAH {{ $step }} DARI 3 · BERLAKU 10 MENIT</span>
        </section>
        <section class="auth-panel">
            <span class="pill neutral">LUPA PASSWORD SUPER ADMIN</span>
            <h1>
                @if ($step === 1)
                    Masukkan email owner.
                @elseif ($step === 2)
                    Verifikasi kode OTP.
                @else
                    Buat password baru.
                @endif
            </h1>
            <p class="muted">
                @if ($step === 1)
                    Masukkan email yang terdaftar pada akun Super Admin untuk menerima kode OTP 6 digit dan tautan ganti password.
                @elseif ($step === 2)
                    Masukkan 6 digit kode OTP yang dikirim ke <strong>{{ $maskedEmail }}</strong>, atau klik tautan ganti password di dalam email tersebut.
                @else
                    Kode OTP sudah terverifikasi untuk <strong>{{ $maskedEmail }}</strong>. Gunakan minimal 10 karakter untuk password baru.
                @endif
            </p>

            @if ($mailWarning !== '')
                <div class="notice warn" role="status"><strong>Info Server Email Lokal:</strong> {{ $mailWarning }}</div>
            @endif
            @if ($statusMessage !== '')
                <div class="notice success" role="status">{{ $statusMessage }}</div>
            @endif
            @include('partials.feedback')

            @if ($step === 1)
                <form wire:submit="sendOtp">
                    <div class="field-wrap">
                        <label for="forgot-email">Email Super Admin</label>
                        <input class="field" id="forgot-email" type="email" wire:model="email" placeholder="contoh: owner@domain.com" autocomplete="email" maxlength="150" required autofocus>
                    </div>
                    <button type="submit" class="btn btn-dark btn-wide" wire:loading.attr="disabled">Kirim Kode OTP ke Email ↗</button>
                </form>
            @elseif ($step === 2)
                <form wire:submit="verifyOtp">
                    <div class="field-wrap">
                        <label for="forgot-otp">Kode OTP (6 digit)</label>
                        <input class="field" id="forgot-otp" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" wire:model="otp" placeholder="000000" required autofocus>
                    </div>
                    <button type="submit" class="btn btn-dark btn-wide" wire:loading.attr="disabled">Verifikasi Kode OTP ↗</button>
                </form>
                <div class="inline-actions">
                    <button type="button" class="btn btn-ghost btn-sm" wire:click="resendOtp" wire:loading.attr="disabled">
                        {{ $cooldown > 0 ? "Kirim ulang ({$cooldown} dtk)" : 'Kirim ulang kode OTP' }}
                    </button>
                    <button type="button" class="btn btn-ghost btn-sm" wire:click="changeEmail">Ganti email lain</button>
                </div>
            @else
                <form wire:submit="savePassword">
                    <div class="field-wrap">
                        <label for="forgot-new-password">Password baru (minimal 10 karakter)</label>
                        <input class="field" id="forgot-new-password" type="password" wire:model="password" autocomplete="new-password" minlength="10" maxlength="100" placeholder="Masukkan password baru" required autofocus>
                    </div>
                    <div class="field-wrap">
                        <label for="forgot-confirm-password">Konfirmasi password baru</label>
                        <input class="field" id="forgot-confirm-password" type="password" wire:model="password_confirmation" autocomplete="new-password" minlength="10" maxlength="100" placeholder="Ulangi password baru" required>
                    </div>
                    <button type="submit" class="btn btn-dark btn-wide" wire:loading.attr="disabled">Simpan Password Baru ↗</button>
                </form>
            @endif

            <div class="inline-actions">
                <a href="{{ route('login') }}" wire:navigate class="inline-link">← Kembali ke login staf</a>
            </div>
        </section>
    </div>
</div>
