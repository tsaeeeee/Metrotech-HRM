<?php
namespace App\Domain\Payroll;

use App\Models\PayrollEntry;
use Symfony\Component\Process\Process;

final class PayslipPdf
{
    public function generate(PayrollEntry $entry): string
    {
        if ($entry->status !== 'paid' || empty($entry->payload['pdf_password'])) throw new \RuntimeException('Payslip is unavailable.');
        // Anonymous, mode-0600 temporary file; automatically closed/unlinked even on errors.
        $file = tmpfile();
        if ($file === false) throw new \RuntimeException('Cannot prepare payslip.');
        try {
            fwrite($file, $this->document($entry));
            $path = stream_get_meta_data($file)['uri'];
            $process = new Process([config('payroll.qpdf'), '@-']);
            // Passwords travel through stdin, never shell interpolation, argv or logs.
            $process->setInput(implode("\n", [$path, '--encrypt', $entry->payload['pdf_password'], bin2hex(random_bytes(32)), '256', '--', '-'])."\n");
            $process->setTimeout(30);
            $process->run();
            if (!$process->isSuccessful() || !str_starts_with($process->getOutput(), '%PDF-')) throw new \RuntimeException('Cannot protect payslip.');
            return $process->getOutput();
        } finally { fclose($file); }
    }

    private function document(PayrollEntry $entry): string
    {
        return app(PayrollForm::class)->render($entry);
    }
}
