<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;

class UploadController
{
    private const MIME_BY_EXTENSION = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'pdf' => 'application/pdf',
    ];

    public function store(Request $request): JsonResponse
    {
        $file = $request->file('file');
        if ($file === null) {
            return response()->json(['error' => 'No file provided'], 400);
        }
        if ($file->getClientOriginalName() === '') {
            return response()->json(['error' => 'No file selected'], 400);
        }
        $extension = strtolower($file->getClientOriginalExtension());
        $expectedMime = self::MIME_BY_EXTENSION[$extension] ?? null;
        if ($expectedMime === null) {
            $allowed = implode(', ', ['.jpg', '.jpeg', '.png', '.gif', '.webp', '.pdf']);

            return response()->json(['error' => "File type .{$extension} not allowed. Allowed: {$allowed}"], 400);
        }
        $path = $file->getRealPath();
        $mime = $path === false ? false : (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if ($mime !== $expectedMime || ! $this->hasValidSignature($path, $extension)) {
            return response()->json(['error' => 'Invalid file content type'], 400);
        }

        $ownerId = (string) $request->attributes->get('current_user')['id'];
        $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $safeName = Str::slug($originalName) ?: 'upload';
        $safeName .= '.'.$extension;
        $storedPath = Storage::disk($this->uploadDisk())->putFileAs($ownerId, $file, $safeName, ['visibility' => 'private']);
        if (! is_string($storedPath) || $storedPath === '') {
            return response()->json(['error' => 'File upload failed'], 500);
        }

        return response()->json(['url' => '/uploads/'.$storedPath]);
    }

    public function show(Request $request, string $path): BinaryFileResponse|RedirectResponse|JsonResponse
    {
        $normalized = str_replace('\\', '/', $path);
        $parts = explode('/', $normalized);
        $ownerId = $parts[0];
        $user = $request->attributes->get('current_user');
        if (str_contains($normalized, '..') || $ownerId !== (string) $user['id'] && ! in_array($user['role'], ['manager', 'admin', 'superadmin'], true)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }
        $diskName = $this->uploadDisk();
        $disk = Storage::disk($diskName);
        if (! $disk->exists($normalized)) {
            return response()->json(['error' => 'Not found'], 404);
        }
        if ($diskName === 's3') {
            return redirect()->away($disk->temporaryUrl($normalized, now()->addMinute()));
        }

        $absolutePath = $disk->path($normalized);

        return response()->file($absolutePath, ['Cache-Control' => 'private, max-age=60', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function uploadDisk(): string
    {
        return config('filesystems.disks.s3.bucket') ? 's3' : 'local';
    }

    private function hasValidSignature(string|false $path, string $extension): bool
    {
        if ($path === false) {
            return false;
        }
        $header = file_get_contents($path, false, null, 0, 20);
        if ($header === false) {
            return false;
        }

        return match ($extension) {
            'jpg', 'jpeg' => str_starts_with($header, "\xFF\xD8\xFF"),
            'png' => str_starts_with($header, "\x89PNG\r\n\x1a\n"),
            'gif' => str_starts_with($header, 'GIF87a') || str_starts_with($header, 'GIF89a'),
            'webp' => str_starts_with($header, 'RIFF') && substr($header, 8, 4) === 'WEBP',
            'pdf' => str_starts_with($header, '%PDF-'),
            default => false,
        };
    }
}
