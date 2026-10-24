<?php
namespace App\Domain\Payroll;

use App\Models\PayrollEntry;
use Carbon\CarbonImmutable;

/** EMS form geometry, populated exclusively from the payroll's approved snapshot. */
final class PayrollForm
{
    public function render(PayrollEntry $entry): string
    {
        $p=$entry->payload; $pdf=new PayrollPdfCanvas();
        $pages=[[]]; $used=0;
        foreach ($p['lines'] as $i=>$line) {
            $text=$pdf->wrap($line['label'],204,7.3);
            $height=max(20,10+count($text)*10);
            if ($used+$height>320) { $pages[]=[]; $used=0; }
            $pages[array_key_last($pages)][]=['number'=>$i+1,'line'=>$line,'text'=>$text,'height'=>$height];
            $used+=$height;
        }
        $approval=$p['form_actors'] ?? []; // Old records never acquire invented reviewer names.
        foreach ($pages as $page=>$rows) {
            $pdf->page();
            $this->header($pdf,$entry);
            $info=['Name'=>$p['name'],'Employee ID'=>$p['number'],'Department'=>$p['department'] ?? '-', 'Position'=>$p['position'] ?? '-', 'Payroll Period'=>CarbonImmutable::createFromFormat('!Y-m',$entry->period)->format('F Y')];
            $pdf->rect(42,77,511,20,PayrollPdfCanvas::NAVY,null);
            $pdf->text('EMPLOYEE INFORMATION',52,91,8,true,[1,1,1]);
            $y=97;
            foreach ($info as $label=>$value) {
                $pdf->rect(42,$y,511,20); $pdf->rect(42,$y,120,20,PayrollPdfCanvas::PALE);
                $pdf->text($label,51,$y+14,7.5,true,PayrollPdfCanvas::MUTED);
                $parts=$pdf->wrap((string)($value ?: '-'),369,8.5);
                // Fit long master-data values into the fixed EMS identity rows without clipping.
                $size=8.5;
                while (count($parts)>2 && $size>3) { $size-=0.5; $parts=$pdf->wrap((string)$value,369,$size); }
                foreach ($parts as $k=>$part) $pdf->text($part,173,$y+(count($parts)>1 ? 8 : 14)+$k*9,$size);
                $y+=20;
            }
            $pdf->rect(42,218,511,24,PayrollPdfCanvas::NAVY,null);
            foreach ([[47,'No.'],[75,'Type'],[175,'Salary Component'],[389,'Payment Date'],[464,'Amount (IDR)']] as [$x,$label]) $pdf->text($label,$x,234,7,true,[1,1,1]);
            $y=242;
            foreach ($rows as $row) {
                $this->grid($pdf,$y,$row['height']);
                $line=$row['line'];
                $pdf->text((string)$row['number'],51,$y+14,7.5,false,PayrollPdfCanvas::MUTED);
                $pdf->text($line['kind']==='income' ? 'Income' : 'Deduction',75,$y+14,7.3);
                foreach ($row['text'] as $i=>$text) $pdf->text($text,175,$y+14+$i*10,7.3);
                $pdf->text(CarbonImmutable::parse($p['payment_date'])->format('d-M-y'),389,$y+14,7.2);
                $pdf->text(($line['kind']==='deduction' ? '-' : '').'Rp'.number_format($line['amount'],0,',','.'),464,$y+14,7.1);
                $y+=$row['height'];
            }
            while ($y<562) { $height=min(20,562-$y); $this->grid($pdf,$y,$height); $y+=$height; }
            if ($page===count($pages)-1) {
                foreach (['TOTAL INCOME'=>$p['income'],'TOTAL DEDUCTIONS'=>$p['deductions'],'NET PAY'=>$p['net']] as $label=>$amount) {
                    $pdf->rect(42,$y,417,23,PayrollPdfCanvas::PALE); $pdf->rect(459,$y,94,23);
                    $pdf->text($label,449,$y+16,8,true,PayrollPdfCanvas::NAVY,'right');
                    $pdf->text('Rp'.number_format($amount,0,',','.'),465,$y+16,8,true); $y+=23;
                }
                foreach (['prepared'=>'Prepared By','reviewed'=>'Reviewed By','approved'=>'Approved By'] as $i=>$label) {
                    $column=array_search($i,['prepared','reviewed','approved'],true); $x=42+$column*(511/3);
                    $pdf->rect($x,684,511/3,86); $pdf->rect($x,684,511/3,20,PayrollPdfCanvas::PALE);
                    $pdf->text($label,$x+8,698,7.5,true);
                    $actor=$approval[$i] ?? null;
                    if ($actor) {
                        $pdf->text($i==='reviewed' ? 'Submitted for approval' : ($i==='approved' ? 'Approved in HRM' : 'Prepared in HRM'),$x+85.166,723,7,false,PayrollPdfCanvas::MUTED,'center');
                        $pdf->text(CarbonImmutable::parse($actor['at'])->setTimezone('Asia/Jakarta')->format('d-M-Y H:i').' WIB',$x+85.166,735,6.5,false,PayrollPdfCanvas::MUTED,'center');
                    }
                    $pdf->line($x+24,750,$x+146,750);
                    $name=$actor['name'] ?? '-'; $size=7;
                    while (count($pdf->wrap($name,150,$size))>2 && $size>3) $size-=0.5;
                    foreach ($pdf->wrap($name,150,$size) as $k=>$part) $pdf->text($part,$x+85.166,760+$k*7,$size,false,PayrollPdfCanvas::NAVY,'center');
                }
            } else {
                $pdf->rect(42,562,511,23,PayrollPdfCanvas::PALE);
                $pdf->text('Continued on next page',543,578,8,false,PayrollPdfCanvas::NAVY,'right');
            }
            $pdf->text('Payroll period: '.$entry->period.'  |  '.$entry->reference,42,789,6.5,false,PayrollPdfCanvas::MUTED);
            $pdf->text('Page '.($page+1).' of '.count($pages),553,789,6.5,false,PayrollPdfCanvas::MUTED,'right');
            $pdf->polygon([[42,800],[439,800],[447,808],[42,808]],PayrollPdfCanvas::NAVY);
            $pdf->polygon([[457,800],[553,800],[553,808],[465,808]],[0.98,0.73,0.08]);
        }
        return $pdf->finish();
    }
    private function header(PayrollPdfCanvas $pdf,PayrollEntry $entry): void
    {
        $pdf->jpeg(base64_decode(trim(file_get_contents(resource_path('pdf/metrotech-logo.jpg.b64'))),true),42,40.1333,112,15.8667);
        $size=16.5;
        while ($pdf->width('SLIP GAJI',$size,true)>232) $size-=0.25;
        $pdf->text('SLIP GAJI',289,47,$size,true,PayrollPdfCanvas::NAVY,'center');
        $pdf->text('Payroll',289,63,7.8,false,PayrollPdfCanvas::MUTED,'center');
        $pdf->rect(414,29,139,38,PayrollPdfCanvas::PALE); $pdf->line(414,48,553,48);
        $pdf->text('Issued Date',421,41,6.3,true,PayrollPdfCanvas::MUTED);
        $pdf->text($entry->paid_at->setTimezone('Asia/Jakarta')->format('d-M-y'),546,41,7.2,false,PayrollPdfCanvas::NAVY,'right');
        $pdf->text('Ref No',421,60,6.3,true,PayrollPdfCanvas::MUTED);
        $pdf->text($entry->reference,546,60,6.3,true,PayrollPdfCanvas::NAVY,'right');
    }
    private function grid(PayrollPdfCanvas $pdf,float $y,float $height): void
    {
        foreach ([[42,28],[70,100],[170,214],[384,75],[459,94]] as [$x,$width]) $pdf->rect($x,$y,$width,$height);
    }
}
