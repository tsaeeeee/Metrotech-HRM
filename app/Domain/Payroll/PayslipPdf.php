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
        $p = $entry->payload;
        $rows = [['METROTECH', ''], ['PAYSLIP · '.$entry->period, ''], [$p['name'], ''], ['NIK '.$p['number'], ''], [$p['position'] ?? '', ''], ['', '']];
        foreach (['income'=>'EARNINGS', 'deduction'=>'DEDUCTIONS'] as $kind=>$heading) {
            $rows[] = [$heading, 'IDR'];
            foreach ($p['lines'] as $line) if ($line['kind'] === $kind) {
                $parts = $this->wrap($line['label'], 720);
                foreach ($parts as $i=>$part) $rows[] = [$part, $i === count($parts)-1 ? number_format($line['amount'],0,',','.') : ''];
            }
            $rows[] = ['Total '.strtolower($heading), number_format($p[$kind === 'income' ? 'income' : 'deductions'],0,',','.')];
            $rows[] = ['', ''];
        }
        $rows[] = ['TAKE HOME PAY', number_format($p['net'],0,',','.')];
        $rows[] = ['Payment date: '.$p['payment_date'], ''];
        $rows[] = ['CONFIDENTIAL · Personal copy', ''];
        // Rasterized Unicode text avoids unsupported-glyph substitutions in PDF core fonts.
        // The authenticated HTML slip remains selectable and accessible.
        $expanded = [];
        foreach ($rows as [$label,$value]) foreach ($this->wrap($label, 760) as $i=>$part) $expanded[] = [$part, $i === 0 ? $value : ''];
        $pages = array_chunk($expanded, 34);
        $objects = [1=>'<< /Type /Catalog /Pages 2 0 R >>', 2=>''];
        $kids = [];
        foreach ($pages as $index=>$pageRows) {
            $im = imagecreatetruecolor(1240,1754);
            try {
                $white = imagecolorallocate($im,255,255,255); $ink = imagecolorallocate($im,26,48,78); $muted = imagecolorallocate($im,100,116,139);
                imagefill($im,0,0,$white);
                foreach ($pageRows as $i=>[$label,$value]) {
                    imagettftext($im,21,0,80,110+$i*44,$ink,config('payroll.font'),$label);
                    if ($value !== '') {
                        $box = imagettfbbox(21,0,config('payroll.font'),$value);
                        imagettftext($im,21,0,1160-($box[2]-$box[0]),110+$i*44,$ink,config('payroll.font'),$value);
                    }
                }
                imagettftext($im,16,0,80,1660,$muted,config('payroll.font'),'Metrotech HRM · '.$entry->period.' · '.($index+1).'/'.count($pages));
                ob_start(); imagejpeg($im,null,90); $jpeg = ob_get_clean();
            } finally { imagedestroy($im); }
            $id = 3+$index*3; $kids[] = "$id 0 R";
            $objects[$id] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /XObject << /Im '.($id+2).' 0 R >> >> /Contents '.($id+1).' 0 R >>';
            $stream = "q 595 0 0 842 0 0 cm /Im Do Q\n";
            $objects[$id+1] = '<< /Length '.strlen($stream).">>\nstream\n".$stream.'endstream';
            $objects[$id+2] = '<< /Type /XObject /Subtype /Image /Width 1240 /Height 1754 /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($jpeg).">>\nstream\n".$jpeg."\nendstream";
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ',$kids).'] /Count '.count($kids).' >>';
        $pdf = "%PDF-1.4\n"; $offsets = [0];
        foreach ($objects as $id=>$object) { $offsets[$id] = strlen($pdf); $pdf .= "$id 0 obj\n$object\nendobj\n"; }
        $xref = strlen($pdf); $pdf .= 'xref'."\n0 ".(count($objects)+1)."\n0000000000 65535 f \n";
        foreach (array_slice($offsets,1) as $offset) $pdf .= sprintf("%010d 00000 n \n",$offset);
        return $pdf.'trailer << /Size '.(count($objects)+1).' /Root 1 0 R >>'."\nstartxref\n$xref\n%%EOF\n";
    }

    private function wrap(string $text, int $width): array
    {
        $text = trim(preg_replace('/[\x00-\x1F\x7F]/u',' ',$text));
        $lines = []; $line = '';
        $fits = function (string $value) use ($width): bool {
            $box = imagettfbbox(21,0,config('payroll.font'),$value);
            return $box[2]-$box[0] <= $width;
        };
        foreach (preg_split('/\s+/u',$text) as $word) {
            $candidate = $line === '' ? $word : $line.' '.$word;
            if ($fits($candidate)) { $line = $candidate; continue; }
            if ($line !== '') { $lines[] = $line; $line = ''; }
            // Split only unusually long unbroken values; ordinary text wraps at words.
            foreach (mb_str_split($word) as $char) {
                if ($line !== '' && !$fits($line.$char)) { $lines[] = $line; $line = ''; }
                $line .= $char;
            }
        }
        $lines[] = $line;
        return $lines;
    }
}
