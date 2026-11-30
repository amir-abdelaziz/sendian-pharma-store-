<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Registration documents and transfer receipts. Stored on a non-public disk
 * under generated keys; only served through authorised controller actions.
 */
class PrivateFiles
{
    public const ALLOWED = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

    /** @return array{path: string, mime: string, size: int, sha256: string, original_name: string} */
    public function store(UploadedFile $file, string $folder): array
    {
        $mime = $this->detectMime($file);
        $ext = self::ALLOWED[$mime] ?? null;
        abort_if($ext === null, 422, __('The file type is not allowed.'));
        $path = trim($folder, '/').'/'.Str::uuid()->toString().'.'.$ext;
        Storage::disk($this->disk())->put($path, file_get_contents($file->getRealPath()));

        return [
            'path' => $path,
            'mime' => $mime,
            'size' => (int) $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
            'original_name' => Str::limit(preg_replace('/[^\p{L}\p{N}._ -]/u', '_', $file->getClientOriginalName()) ?? 'file', 150, ''),
        ];
    }

    /** Content sniffing — never trust the client-supplied type or extension. */
    public function detectMime(UploadedFile $file): string
    {
        return (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
    }

    public function isAllowed(UploadedFile $file): bool
    {
        return isset(self::ALLOWED[$this->detectMime($file)]);
    }

    public function download(string $path, string $name, string $mime, bool $inline = false): StreamedResponse
    {
        abort_unless(Storage::disk($this->disk())->exists($path), 404);
        $inline = $inline && in_array($mime, array_keys(self::ALLOWED), true);

        return Storage::disk($this->disk())->response($path, $name, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
            'Cache-Control' => 'private, no-store',
        ], $inline ? 'inline' : 'attachment');
    }

    public function disk(): string
    {
        return (string) config('sendian.uploads.private_disk');
    }
}
