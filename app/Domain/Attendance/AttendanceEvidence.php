<?php

namespace App\Domain\Attendance;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class AttendanceEvidence
{
    /**
     * Re-decode and re-encode image with GD: discard EXIF, GPS metadata and
     * potentially executable payloads. Never trust the browser file name.
     */
    public function store(UploadedFile $upload): array
    {
        $bytes = file_get_contents($upload->getRealPath());
        if ($bytes === false || strlen($bytes) < 100 || strlen($bytes) > 2097152) {
            throw ValidationException::withMessages(['selfie' => 'Photo must be a valid camera image under 2 MB.']);
        }

        $info = @getimagesizefromstring($bytes);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
            throw ValidationException::withMessages(['selfie' => 'Capture a JPEG or PNG camera photo.']);
        }

        [$width, $height] = $info;
        if ($width < 160 || $height < 160 || $width > 3000 || $height > 3000 ||
            $width * $height > 9000000) {
            throw ValidationException::withMessages(['selfie' => 'Invalid photo dimensions. Retake the selfie.']);
        }

        $source = @imagecreatefromstring($bytes);
        if (!$source) {
            throw ValidationException::withMessages(['selfie' => 'Photo cannot be decoded. Retake the selfie.']);
        }

        $scale = min(1, 960 / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));
        $target = imagecreatetruecolor($newWidth, $newHeight);
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        imagedestroy($source);

        ob_start();
        imagejpeg($target, null, 80);
        $clean = ob_get_clean();
        imagedestroy($target);

        if (!$clean || strlen($clean) > 1500000) {
            throw ValidationException::withMessages(['selfie' => 'Could not process the selfie. Retake the photo.']);
        }

        $path = 'attendance/'.now('UTC')->format('Y/m').'/'.bin2hex(random_bytes(24)).'.jpg';
        if (!Storage::disk('local')->put($path, $clean)) {
            throw ValidationException::withMessages(['selfie' => 'Evidence could not be saved securely. Please retry.']);
        }

        return [$path, hash('sha256', $clean)];
    }

    public function delete(string $path): void
    {
        if ($path !== 'expired' && str_starts_with($path, 'attendance/')) {
            Storage::disk('local')->delete($path);
        }
    }
}
