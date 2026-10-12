<?php
namespace App\Http\Controllers;
class ReviewImageController {
    public function __invoke(\App\Models\Review $review, int $index) {
        \Illuminate\Support\Facades\Gate::authorize('view', $review);
        $path = $review->image_paths[$index] ?? null;
        abort_unless(is_string($path) && preg_match('#^reviews/[a-zA-Z0-9/_\-.]+$#D', $path) && !str_contains($path, '..'), 404);
        $disk = \Illuminate\Support\Facades\Storage::disk('s3'); abort_unless($disk->exists($path), 404);
        $mime = $disk->mimeType($path); abort_unless(in_array($mime, ['image/jpeg','image/png','image/webp','image/gif','image/avif']), 404);
        $stream = $disk->readStream($path); abort_unless(is_resource($stream), 404);
        return response()->stream(function () use ($stream) { try { fpassthru($stream); } finally { fclose($stream); } }, 200,
            ['Content-Type' => $mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
