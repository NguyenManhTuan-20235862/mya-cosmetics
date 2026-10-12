<?php
namespace App\Http\Controllers;

use App\Models\{Order, OrderItem};
use Illuminate\Support\Facades\{Gate, Storage};

class OrderImageController
{
    public function __invoke(Order $order, OrderItem $item)
    {
        Gate::authorize('view', $order);
        abort_unless($item->order_id === $order->id, 404);
        $path = $item->image_path;
        abort_unless(is_string($path) && preg_match('#^products/[a-zA-Z0-9/_\-.]+$#D', $path) && !str_contains($path, '..'), 404);
        $disk = Storage::disk('s3');
        abort_unless($disk->exists($path), 404);
        $mime = $disk->mimeType($path);
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'], true), 404);
        $stream = $disk->readStream($path); abort_unless(is_resource($stream), 404);
        return response()->stream(function () use ($stream) { try { fpassthru($stream); } finally { fclose($stream); } },
            200, ['Content-Type' => $mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
