<?php

namespace App\Mail;

use App\Models\StaffUser;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SuperadminPasswordResetMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $resetUrl;

    public function __construct(
        public StaffUser $staffUser,
        public string $otp,
        string $token,
        public CarbonInterface $expiresAt,
    ) {
        $this->resetUrl = route('staff.reset-password', [
            'token' => $token,
            'email' => $staffUser->email,
        ]);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Kode OTP & Ganti Password Super Admin · PURO Care',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.superadmin-password-reset',
            text: 'emails.superadmin-password-reset-text',
        );
    }
}
