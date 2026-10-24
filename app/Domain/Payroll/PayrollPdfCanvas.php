<?php
namespace App\Domain\Payroll;

/** Small A4 vector canvas; top-left coordinates match the approved EMS form. */
final class PayrollPdfCanvas
{
    public const NAVY = [0.035, 0.2, 0.39];
    public const PALE = [0.95, 0.97, 0.99];
    public const BORDER = [0.70, 0.76, 0.84];
    public const MUTED = [0.35, 0.40, 0.48];
    private array $pages = [];
    private array $images = [];
    private array $widths;

    public function __construct() { $this->widths = json_decode(file_get_contents(resource_path('pdf/helvetica-widths.json')),true,512,JSON_THROW_ON_ERROR); }
    public function page(): void { $this->pages[] = ''; }
    private function add(string $value): void { $this->pages[array_key_last($this->pages)] .= $value."\n"; }
    private function rgb(array $color): string { return implode(' ', $color); }
    private function encoded(string $value): string|false { return @iconv('UTF-8','Windows-1252',$value); }
    public function width(string $value, float $size, bool $bold = false): float
    {
        $encoded = $this->encoded($value);
        if ($encoded !== false) {
            $units = 0;
            foreach (str_split($encoded) as $char) $units += $this->widths[$bold ? 'Helvetica-Bold' : 'Helvetica'][ord($char)];
            return $units * $size / 1000;
        }
        $box = imagettfbbox($size*3,0,config('payroll.font'),$value);
        return ($box[2]-$box[0])/4;
    }
    public function wrap(string $value, float $width, float $size, bool $bold = false): array
    {
        $value = trim(preg_replace('/[\x00-\x1f\x7f]/u',' ',$value));
        if ($value === '') return [''];
        $lines = []; $line = '';
        foreach (preg_split('/\s+/u',$value) as $word) {
            $candidate = $line === '' ? $word : $line.' '.$word;
            if ($this->width($candidate,$size,$bold) <= $width) { $line = $candidate; continue; }
            if ($line !== '') { $lines[] = $line; $line = ''; }
            foreach (mb_str_split($word) as $char) {
                if ($line !== '' && $this->width($line.$char,$size,$bold) > $width) { $lines[] = $line; $line = ''; }
                $line .= $char;
            }
        }
        $lines[] = $line;
        return $lines;
    }
    public function text(string $value, float $x, float $baseline, float $size = 8, bool $bold = false, array $color = self::NAVY, string $align = 'left'): void
    {
        $value = preg_replace('/[\x00-\x1f\x7f]/u',' ',$value);
        $width = $this->width($value,$size,$bold);
        if ($align === 'right') $x -= $width;
        elseif ($align === 'center') $x -= $width/2;
        $encoded = $this->encoded($value);
        if ($encoded === false) {
            // Unicode names outside WinAnsi use the existing Unicode font at 4x resolution.
            $box = imagettfbbox($size*3,0,config('payroll.font'),$value);
            $left = min($box[0],$box[6]); $top = min($box[5],$box[7]);
            $w = max(1,max($box[2],$box[4])-$left+4); $h = max(1,max($box[1],$box[3])-$top+4);
            $im = imagecreatetruecolor($w,$h); imagefill($im,0,0,imagecolorallocate($im,255,255,255));
            $ink = imagecolorallocate($im,(int)($color[0]*255),(int)($color[1]*255),(int)($color[2]*255));
            imagettftext($im,$size*3,0,2-$left,2-$top,$ink,config('payroll.font'),$value);
            ob_start(); imagejpeg($im,null,95); $jpeg=ob_get_clean(); imagedestroy($im);
            $this->jpeg($jpeg,$x,$baseline+$top/4,$w/4,$h/4);
            return;
        }
        $font = $bold ? 'F2' : 'F1'; $hex = bin2hex($encoded); $y = 842-$baseline;
        $this->add('q '.$this->rgb($color)." rg BT /$font $size Tf 1 0 0 1 $x $y Tm <$hex> Tj ET Q");
    }
    public function rect(float $x,float $top,float $width,float $height,?array $fill = null,?array $stroke = self::BORDER): void
    {
        $y = 842-$top-$height;
        $this->add('q 0.45 w '.($fill ? $this->rgb($fill).' rg ' : '').($stroke ? $this->rgb($stroke).' RG ' : '')."$x $y $width $height re ".($fill && $stroke ? 'B' : ($fill ? 'f' : 'S')).' Q');
    }
    public function line(float $x1,float $y1,float $x2,float $y2): void { $this->add('q 0.45 w '.$this->rgb(self::BORDER).' RG '.$x1.' '.(842-$y1).' m '.$x2.' '.(842-$y2).' l S Q'); }
    public function polygon(array $points,array $color): void
    {
        $commands = [];
        foreach ($points as $i=>[$x,$top]) $commands[] = $x.' '.(842-$top).' '.($i === 0 ? 'm' : 'l');
        $this->add('q '.$this->rgb($color).' rg '.implode(' ',$commands).' h f Q');
    }
    public function jpeg(string $bytes,float $x,float $top,float $width,float $height): void
    {
        $key = hash('sha256',$bytes);
        if (!isset($this->images[$key])) { $info=getimagesizefromstring($bytes); $this->images[$key]=['name'=>'Im'.count($this->images),'width'=>$info[0],'height'=>$info[1],'bytes'=>$bytes]; }
        $name=$this->images[$key]['name'];
        $this->add('q '.$width.' 0 0 '.$height.' '.$x.' '.(842-$top-$height).' cm /'.$name.' Do Q');
    }
    public function finish(): string
    {
        $objects = [1=>'<< /Type /Catalog /Pages 2 0 R >>',2=>'',3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',4=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>'];
        $resources = '';
        foreach ($this->images as $im) {
            $id = count($objects)+1; $resources .= '/'.$im['name'].' '.$id.' 0 R ';
            $objects[$id]='<< /Type /XObject /Subtype /Image /Width '.$im['width'].' /Height '.$im['height'].' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($im['bytes']).">>\nstream\n".$im['bytes']."\nendstream";
        }
        $kids = [];
        foreach ($this->pages as $stream) {
            $id = count($objects)+1; $kids[]="$id 0 R";
            $objects[$id]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> /XObject << '.$resources.'>> >> /Contents '.($id+1).' 0 R >>';
            $objects[$id+1]='<< /Length '.strlen($stream).">>\nstream\n".$stream.'endstream';
        }
        $objects[2]='<< /Type /Pages /Kids ['.implode(' ',$kids).'] /Count '.count($kids).' >>';
        $pdf="%PDF-1.4\n"; $offsets=[];
        foreach ($objects as $id=>$object) { $offsets[]=strlen($pdf); $pdf.="$id 0 obj\n$object\nendobj\n"; }
        $xref=strlen($pdf); $pdf.='xref'."\n0 ".(count($objects)+1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) $pdf.=sprintf("%010d 00000 n \n",$offset);
        return $pdf.'trailer << /Size '.(count($objects)+1).' /Root 1 0 R >>'."\nstartxref\n$xref\n%%EOF\n";
    }
}
