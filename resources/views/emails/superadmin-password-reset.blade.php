<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kode OTP &amp; Ganti Password Super Admin · PURO Care</title>
</head>
<body style="margin:0;padding:24px;background:#f5f6f0;color:#141813;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;line-height:1.6;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #d9ddd0;border-radius:14px;overflow:hidden;">
        <tr>
            <td style="background:#111612;color:#ffffff;padding:24px 28px;">
                <div style="font-size:11px;font-weight:700;letter-spacing:.12em;color:#e8ff00;text-transform:uppercase;">PURO CARE · SUPER ADMIN</div>
                <h1 style="margin:8px 0 0;font-size:22px;line-height:1.3;color:#ffffff;">Reset Password Super Admin</h1>
            </td>
        </tr>
        <tr>
            <td style="padding:28px;">
                <p style="margin:0 0 14px;">Halo <strong>{{ $staffUser->full_name }}</strong> (<code>{{ '@' . $staffUser->username }}</code>),</p>
                <p style="margin:0 0 18px;">Kami menerima permintaan lupa password untuk akun Super Admin PURO Care. Gunakan kode OTP di bawah ini untuk memverifikasi dan mengganti password Anda.</p>

                <div style="background:#f3f6ea;border:1px solid #cfd6c2;border-radius:10px;padding:18px;text-align:center;margin:20px 0;">
                    <div style="font-size:11px;font-weight:700;letter-spacing:.1em;color:#4f5949;text-transform:uppercase;margin-bottom:8px;">Kode OTP Verifikasi</div>
                    <div style="font-size:34px;font-weight:800;letter-spacing:.28em;color:#111612;font-family:'Courier New',Courier,monospace;">{{ $otp }}</div>
                    <div style="font-size:12px;color:#4f5949;margin-top:8px;">Berlaku 10 menit hingga {{ \App\Support\Puro::date($expiresAt) }} WIB</div>
                </div>

                <p style="margin:0 0 18px;">Anda dapat memasukkan kode OTP tersebut langsung pada halaman Lupa Password yang sedang terbuka, atau klik tombol di bawah ini untuk langsung membuka halaman ganti password:</p>

                <div style="text-align:center;margin:24px 0;">
                    <a href="{{ $resetUrl }}" style="display:inline-block;background:#111612;color:#ffffff;text-decoration:none;font-weight:700;font-size:14px;padding:13px 24px;border-radius:9px;">Ganti Password Sekarang &rarr;</a>
                </div>

                <p style="margin:0 0 10px;font-size:12px;color:#5a6255;">Jika tombol tidak berfungsi, salin dan buka tautan berikut di browser:</p>
                <p style="margin:0 0 18px;font-size:12px;word-break:break-all;background:#f8f9f5;padding:10px 12px;border-radius:6px;border:1px solid #e1e4d9;">
                    <a href="{{ $resetUrl }}" style="color:#1b4d2e;">{{ $resetUrl }}</a>
                </p>

                <hr style="border:none;border-top:1px solid #e3e6dc;margin:20px 0;">
                <p style="margin:0;font-size:12px;color:#626a5e;">Demi keamanan, jangan bagikan kode OTP maupun tautan ini kepada siapa pun. Jika Anda tidak merasa meminta reset password, abaikan email ini dan segera periksa keamanan akun Anda.</p>
            </td>
        </tr>
    </table>
</body>
</html>
