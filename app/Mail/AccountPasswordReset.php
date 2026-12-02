<?php
namespace App\Mail;
use Illuminate\Mail\Mailable;

class AccountPasswordReset extends Mailable
{
    public function __construct(public string $recipientName, public string $resetUrl) {}
    public function build(): static
    {
        return $this->from(config('mail.from.address'),'Metrotech HRM')->subject('Metrotech HRM · Reset your password')->view('mail.password-reset');
    }
}
