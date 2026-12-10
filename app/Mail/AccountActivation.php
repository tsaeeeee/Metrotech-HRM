<?php
namespace App\Mail;

use Illuminate\Mail\Mailable;

class AccountActivation extends Mailable
{
    public function __construct(public string $recipientName, public string $activationUrl) {}
    public function build(): static
    {
        return $this->from(config('mail.from.address'), 'Metrotech HRM')
            ->subject('Metrotech HRM · Activate your account')->view('mail.activation');
    }
}
