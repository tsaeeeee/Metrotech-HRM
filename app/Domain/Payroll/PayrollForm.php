<?php
namespace App\Domain\Payroll;

use App\Models\PayrollEntry;
use Carbon\CarbonImmutable;

/** EMS header/footer with a payslip breakdown from the approved payroll snapshot. */
final class PayrollForm
{
    private const ROW_TOP = 265;
    private const ROW_SPACE = 340;

    public function render(PayrollEntry $entry): string
    {
        $p = $entry->payload;
        $pdf = new PayrollPdfCanvas();
        $groups = ['income'=>[], 'deduction'=>[]];
        foreach ($p['lines'] as $line) {
            $text = $pdf->wrap($line['label'], 144, 9);
            $groups[$line['kind']][] = [
                'line'=>$line, 'text'=>$text,
                'height'=>max(28, 10 + count($text) * 12),
            ];
        }
        $earnings = $this->paginate($groups['income']);
        $deductions = $this->paginate($groups['deduction']);
        $pageCount = max(count($earnings), count($deductions));
        for ($page = 0; $page < $pageCount; $page++) {
            $pdf->page();
            $this->header($pdf, $entry);
            $this->employee($pdf, $entry);
            $pdf->text('Payment Date', 42, 215, 8, true, PayrollPdfCanvas::MUTED);
            $pdf->text(CarbonImmutable::parse($p['payment_date'])->format('d M Y'), 119, 215, 8.5);
            $bottoms = [];
            foreach ([
                [42, 'EARNINGS', $earnings[$page] ?? [], !$groups['income']],
                [308, 'DEDUCTIONS', $deductions[$page] ?? [], !$groups['deduction']],
            ] as [$x, $heading, $rows, $empty]) {
                $pdf->text($heading, $x, 246, 10, true);
                $pdf->text('IDR', $x + 245, 246, 8, false, PayrollPdfCanvas::MUTED, 'right');
                $pdf->line($x, 254, $x + 245, 254);
                $y = self::ROW_TOP;
                if (!$rows) {
                    $pdf->text($empty ? 'None' : 'No further items', $x, $y + 12, 9, false, PayrollPdfCanvas::MUTED);
                    $y += 28;
                }
                foreach ($rows as $row) {
                    foreach ($row['text'] as $i=>$text) {
                        $pdf->text($text, $x, $y + 12 + $i * 12, 9);
                    }
                    $line = $row['line'];
                    $amount = ($line['kind'] === 'deduction' ? '-' : '').number_format($line['amount'], 0, '.', ',');
                    $pdf->text($amount, $x + 245, $y + 12, 9, false, PayrollPdfCanvas::NAVY, 'right');
                    $y += $row['height'];
                }
                $bottoms[] = $y;
            }
            $y = max($bottoms) + 14;
            if ($page === $pageCount - 1) {
                foreach ([[42, 'Total Earnings', $p['income']], [308, 'Total Deductions', $p['deductions']]] as [$x, $label, $amount]) {
                    $pdf->line($x, $y, $x + 245, $y);
                    $pdf->text($label, $x, $y + 20, 9, true);
                    $pdf->text(number_format($amount, 0, '.', ','), $x + 245, $y + 20, 9, true, PayrollPdfCanvas::NAVY, 'right');
                }
                $netTop = $y + 40;
                $pdf->rect(42, $netTop, 511, 52, PayrollPdfCanvas::PALE, null);
                $pdf->text('NET PAY', 56, $netTop + 31, 11, true);
                $pdf->text('IDR '.number_format($p['net'], 0, '.', ','), 539, $netTop + 33, 17, true, PayrollPdfCanvas::NAVY, 'right');
                $pdf->text('This payslip is confidential and intended only for the named employee.', 42, $netTop + 74, 7.5, false, PayrollPdfCanvas::MUTED);
            } else {
                $pdf->text('Continued on next page. Totals appear on the final page.', 42, $y + 16, 8, false, PayrollPdfCanvas::MUTED);
            }
            $this->footer($pdf, $entry, $page + 1, $pageCount);
        }
        return $pdf->finish();
    }

    private function paginate(array $rows): array
    {
        $pages = [[]];
        $used = 0;
        foreach ($rows as $row) {
            if ($used + $row['height'] > self::ROW_SPACE && $used > 0) {
                $pages[] = [];
                $used = 0;
            }
            $pages[array_key_last($pages)][] = $row;
            $used += $row['height'];
        }
        return $pages;
    }

    private function employee(PayrollPdfCanvas $pdf, PayrollEntry $entry): void
    {
        $p = $entry->payload;
        $info = [
            'Name'=>$p['name'], 'Employee ID'=>$p['number'],
            'Department'=>$p['department'] ?? '-', 'Position'=>$p['position'] ?? '-',
            'Payroll Period'=>CarbonImmutable::createFromFormat('!Y-m', $entry->period)->format('F Y'),
        ];
        $pdf->rect(42, 77, 511, 20, PayrollPdfCanvas::NAVY, null);
        $pdf->text('EMPLOYEE INFORMATION', 52, 91, 8, true, [1,1,1]);
        $y = 97;
        foreach ($info as $label=>$value) {
            $pdf->rect(42, $y, 511, 20);
            $pdf->rect(42, $y, 120, 20, PayrollPdfCanvas::PALE);
            $pdf->text($label, 51, $y + 14, 7.5, true, PayrollPdfCanvas::MUTED);
            $parts = $pdf->wrap((string)($value ?: '-'), 369, 8.5);
            $size = 8.5;
            while (count($parts) > 2 && $size > 3) {
                $size -= 0.5;
                $parts = $pdf->wrap((string)$value, 369, $size);
            }
            foreach ($parts as $k=>$part) {
                $pdf->text($part, 173, $y + (count($parts) > 1 ? 8 : 14) + $k * 9, $size);
            }
            $y += 20;
        }
    }

    private function header(PayrollPdfCanvas $pdf, PayrollEntry $entry): void
    {
        $pdf->jpeg(base64_decode(trim(file_get_contents(resource_path('pdf/metrotech-logo.jpg.b64'))), true), 42, 40.1333, 112, 15.8667);
        $pdf->text('PAYSLIP', 289, 47, 16.5, true, PayrollPdfCanvas::NAVY, 'center');
        $pdf->text('Payroll', 289, 63, 7.8, false, PayrollPdfCanvas::MUTED, 'center');
        $pdf->rect(414, 29, 139, 38, PayrollPdfCanvas::PALE);
        $pdf->line(414, 48, 553, 48);
        $pdf->text('Issued Date', 421, 41, 6.3, true, PayrollPdfCanvas::MUTED);
        $pdf->text($entry->paid_at->setTimezone('Asia/Jakarta')->format('d-M-y'), 546, 41, 7.2, false, PayrollPdfCanvas::NAVY, 'right');
        $pdf->text('Ref No', 421, 60, 6.3, true, PayrollPdfCanvas::MUTED);
        $pdf->text($entry->reference, 546, 60, 6.3, true, PayrollPdfCanvas::NAVY, 'right');
    }

    private function footer(PayrollPdfCanvas $pdf, PayrollEntry $entry, int $page, int $count): void
    {
        $pdf->text('Payroll period: '.$entry->period.'  |  '.$entry->reference, 42, 789, 6.5, false, PayrollPdfCanvas::MUTED);
        $pdf->text('Page '.$page.' of '.$count, 553, 789, 6.5, false, PayrollPdfCanvas::MUTED, 'right');
        $pdf->polygon([[42,800],[439,800],[447,808],[42,808]], PayrollPdfCanvas::NAVY);
        $pdf->polygon([[457,800],[553,800],[553,808],[465,808]], [0.98,0.73,0.08]);
    }
}
