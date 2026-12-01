<div>
    <div class="dashboard-intro">
        <div>
            <span class="eyebrow">SUPER ADMIN / SECURITY</span>
            <h1>Keamanan &amp; Password Super Admin.</h1>
            <p>Atur email pemulihan owner untuk fitur lupa password OTP dan perbarui password akun <code>{{ '@' . $actor->username }}</code>.</p>
        </div>
        <span class="pill {{ $actor->email ? 'green' : 'amber' }}">
            {{ $actor->email ? 'EMAIL TERDAFTAR' : 'EMAIL BELUM DIATUR' }}
        </span>
    </div>

    @if (! $actor->email)
        <div class="notice warn" role="status">
            <strong>Email pemulihan belum diatur.</strong> Daftarkan email owner di panel kiri agar fitur <em>Lupa Password via OTP</em> dapat mengirim kode OTP ke email Anda.
        </div>
    @endif

    @if (! $mailStatus['ready'])
        <div class="notice warn" role="status">
            <strong>Server email belum siap mengirim ke inbox nyata.</strong> {{ $mailStatus['message'] }}
        </div>
    @endif

    @include('partials.feedback')

    <div class="settings-grid">
        <section class="panel panel-pad">
            <h2>Email Pemulihan Owner</h2>
            <p class="muted">Email ini dipakai saat Super Admin memilih <strong>Lupa password</strong> di halaman login. Hanya akun Super Admin yang memiliki email pemulihan.</p>
            @if ($emailNotice !== '')
                <div class="notice success" role="status">{{ $emailNotice }}</div>
            @endif
            @if ($mailTestNotice !== '')
                <div class="notice success" role="status">{{ $mailTestNotice }}</div>
            @endif
            <form wire:submit="saveEmail" class="stacked-admin-form">
                <div class="field-wrap">
                    <label for="security-email">Email Super Admin</label>
                    <input class="field" id="security-email" type="email" wire:model="email" autocomplete="email" maxlength="150" placeholder="contoh: owner@puroshoescare.com" required>
                </div>
                <div class="field-wrap">
                    <label for="security-email-password">Password saat ini (konfirmasi)</label>
                    <input class="field" id="security-email-password" type="password" wire:model="email_current_password" autocomplete="current-password" placeholder="Masukkan password saat ini" required>
                </div>
                <div class="admin-inline-actions">
                    <button class="btn btn-dark" type="submit" wire:loading.attr="disabled">Simpan Email Pemulihan ↗</button>
                    @if ($actor->email)
                        <button class="btn btn-ghost" type="button" wire:click="sendTestEmail" wire:loading.attr="disabled">Kirim Email Tes</button>
                    @endif
                </div>
            </form>
        </section>

        <section class="panel panel-pad">
            <h2>Ganti Password Super Admin</h2>
            <p class="muted">Gunakan password minimal 10 karakter yang berbeda dari password sebelumnya. Sesi di perangkat lain akan otomatis dikeluarkan.</p>
            @if ($passwordNotice !== '')
                <div class="notice success" role="status">{{ $passwordNotice }}</div>
            @endif
            <form wire:submit="savePassword" class="stacked-admin-form">
                <div class="field-wrap">
                    <label for="security-current-password">Password saat ini</label>
                    <input class="field" id="security-current-password" type="password" wire:model="current_password" autocomplete="current-password" placeholder="Masukkan password saat ini" required>
                </div>
                <div class="field-wrap">
                    <label for="security-new-password">Password baru (minimal 10 karakter)</label>
                    <input class="field" id="security-new-password" type="password" wire:model="new_password" autocomplete="new-password" minlength="10" maxlength="100" placeholder="Minimal 10 karakter" required>
                </div>
                <div class="field-wrap">
                    <label for="security-confirm-password">Konfirmasi password baru</label>
                    <input class="field" id="security-confirm-password" type="password" wire:model="new_password_confirmation" autocomplete="new-password" minlength="10" maxlength="100" placeholder="Ulangi password baru" required>
                </div>
                <div class="admin-inline-actions">
                    <button class="btn btn-dark" type="submit" wire:loading.attr="disabled">Ganti Password ↗</button>
                </div>
            </form>
        </section>
    </div>
</div>
