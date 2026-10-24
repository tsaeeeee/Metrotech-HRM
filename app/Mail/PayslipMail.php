<?php
namespace App\Mail;
use Illuminate\Mail\Mailable;
class PayslipMail extends Mailable
{
    public function __construct(public string $period, private string $pdf) {}
    public function build(): static
    {
        return $this->from(config('payroll.from'), 'Metrotech HRM')->subject('Metrotech payslip · '.$this->period)
            ->view('payroll.email')->attachData($this->pdf,'payslip-'.$this->period.'.pdf',['mime'=>'application/pdf']);
    }
}
