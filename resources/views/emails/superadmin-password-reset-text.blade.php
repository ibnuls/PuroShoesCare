PURO CARE · RESET PASSWORD SUPER ADMIN

Halo {{ $staffUser->full_name }} ({{ '@' . $staffUser->username }}),

Kami menerima permintaan lupa password untuk akun Super Admin PURO Care.

KODE OTP ANDA: {{ $otp }}
Berlaku 10 menit hingga {{ \App\Support\Puro::date($expiresAt) }} WIB.

Masukkan kode OTP tersebut di halaman Lupa Password, atau buka tautan berikut untuk mengganti password Anda:
{{ $resetUrl }}

Demi keamanan, jangan bagikan kode OTP atau tautan ini kepada siapa pun. Jika Anda tidak meminta reset password, abaikan email ini.
