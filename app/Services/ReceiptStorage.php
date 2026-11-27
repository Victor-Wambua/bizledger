<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/** Validated, private receipt storage. Magic-byte check, size cap, image re-encode (strips EXIF). */
class ReceiptStorage
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    private const ALLOWED = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];

    /** @return array{path:string,mime:string,size:int,sha256:string,original_name:string} */
    public function store(UploadedFile $file, int $businessId): array
    {
        $path = $file->getRealPath();
        $size = filesize($path);
        if ($size === 0 || $size > self::MAX_BYTES) {
            throw new InvalidArgumentException('Receipt must be between 1 byte and 5 MB.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (! isset(self::ALLOWED[$mime])) {
            throw new InvalidArgumentException('Receipt must be a JPEG, PNG or PDF file.');
        }
        $data = file_get_contents($path);
        if ($mime !== 'application/pdf') {
            $img = @imagecreatefromstring($data);
            if (! $img) {
                throw new InvalidArgumentException('The image could not be read.');
            }
            ob_start();
            $mime === 'image/png' ? imagepng($img) : imagejpeg($img, null, 88);
            $data = ob_get_clean();
            imagedestroy($img);
        } elseif (str_contains(substr($data, 0, 2048), '/JavaScript') || str_contains($data, '/JS ')) {
            throw new InvalidArgumentException('PDFs with embedded scripts are not accepted.');
        }
        $rel = "receipts/{$businessId}/".bin2hex(random_bytes(16)).'.'.self::ALLOWED[$mime];
        Storage::disk('private')->put($rel, $data);

        return ['path' => $rel, 'mime' => $mime, 'size' => strlen($data), 'sha256' => hash('sha256', $data), 'original_name' => mb_substr(preg_replace('/[^\w.\- ]+/u', '_', $file->getClientOriginalName()), 0, 120)];
    }
}
