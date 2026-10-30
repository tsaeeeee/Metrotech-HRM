<?php
namespace App\Mail;
use Illuminate\Mail\Mailable;
class PayslipMail extends Mailable
{
    public function __construct(public string $period, private string $pdf, public string $reference, #[\SensitiveParameter] private string $pdfPassword) {}
    public function build(): static
    {
        return $this->from(config('payroll.from'), 'Metrotech HRM')->subject($this->reference.' · Payslip · '.\Carbon\CarbonImmutable::createFromFormat('!Y-m', $this->period)->format('F Y'))
            ->view('payroll.email', ['pdfPassword'=>$this->pdfPassword])->attachData($this->pdf,$this->reference.'.pdf',['mime'=>'application/pdf']);
    }
}
