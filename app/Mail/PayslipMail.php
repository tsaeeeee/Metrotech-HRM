<?php
namespace App\Mail;
use Illuminate\Mail\Mailable;
class PayslipMail extends Mailable
{
    public function __construct(public string $period, private string $pdf, public string $reference) {}
    public function build(): static
    {
        return $this->from(config('payroll.from'), 'Metrotech HRM')->subject($this->reference.' · Slip Gaji '.$this->period)
            ->view('payroll.email')->attachData($this->pdf,$this->reference.'.pdf',['mime'=>'application/pdf']);
    }
}
