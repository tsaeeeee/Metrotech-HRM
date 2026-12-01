<?php
namespace App\Domain\Workflows;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class PrivateDocument
{
    /** Save only server-typed PDF/JPEG/PNG to the private disk. Never use a client filename. */
    public static function store(?UploadedFile $file): ?string
    {
        if (!$file) return null;
        $ext=match ($file->getMimeType()) {'application/pdf'=>'pdf','image/png'=>'png','image/jpeg'=>'jpg',default=>null};
        if (!$ext || $file->getSize()>5*1024*1024) WorkflowGuard::reject('Use a PDF, JPEG or PNG under 5 MB.');
        $path=$file->storeAs('hr-documents',bin2hex(random_bytes(24)).'.'.$ext,'local');
        if (!$path) throw new RuntimeException('Unable to store supporting document.');
        return $path;
    }

    public static function download(?string $path)
    {
        abort_unless($path && preg_match('~^hr-documents/[a-f0-9]{48}\.(pdf|png|jpg)$~D',$path) && Storage::disk('local')->exists($path),404);
        return Storage::disk('local')->download($path,'supporting-document.'.pathinfo($path,PATHINFO_EXTENSION),
            ['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff','Content-Type'=>'application/octet-stream']);
    }
}
