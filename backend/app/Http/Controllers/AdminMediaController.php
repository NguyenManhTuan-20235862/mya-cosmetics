<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AdminMediaController
{
    public function __invoke(Request $request)
    {
        abort_unless($request->user()?->isAdmin(), 403);
        $path = $request->query('path');
        abort_unless(is_string($path) && preg_match('#^(brands|products|banners|posts)/[a-zA-Z0-9/_\\-.]+$#D', $path) && !str_contains($path, '..'), 404);
        $disk = Storage::disk('s3');
        abort_unless($disk->exists($path), 404);
        $mime = $disk->mimeType($path);
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'], true), 404);
        $stream = $disk->readStream($path);
        abort_unless(is_resource($stream), 404);
        return response()->stream(function () use ($stream) {
            try { fpassthru($stream); } finally { fclose($stream); }
        }, 200, ['Content-Type' => $mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}

