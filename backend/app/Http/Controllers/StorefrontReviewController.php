<?php

namespace App\Http\Controllers;

use App\Http\Requests\SubmitStorefrontReviewRequest;
use App\Services\PublicCatalog;
use App\Services\PublicContentCache;
use App\Services\ReviewService;
use App\Services\StorefrontSession;
use App\Support\PrivateReviewStorage;
use Illuminate\Http\Request;

class StorefrontReviewController extends Controller
{
    private const IMAGE_TYPES = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    public function __construct(
        private readonly StorefrontSession $session,
        private readonly PublicCatalog $catalog,
        private readonly PublicContentCache $cache,
        private readonly ReviewService $reviewService,
    ) {}

    public function reviews(Request $r, string $slug)
    {
        $r->validate(['page' => 'nullable|integer|min:1|max:100000']);
        $page = (int) $r->input('page', 1);

        return $this->cache->remember('catalog', ['reviews' => $slug, 'page' => $page], function () use ($slug, $page) {
            $product = $this->catalog->available()->where('slug', $slug)->firstOrFail();
            $p = $product->reviews()->where('is_approved', true)
                ->select(['id', 'rating', 'content', 'admin_reply', 'created_at', 'image_paths'])
                ->orderByDesc('created_at')->orderBy('id')->paginate(10, ['*'], 'page', $page);

            return [
                'data' => $p->getCollection()->map(fn ($v) => [
                    'id' => $v->id, 'rating' => $v->rating, 'content' => $v->content,
                    'admin_reply' => $v->admin_reply,
                    // Paths relative to the API base; the object keys themselves are never exposed.
                    'images' => array_map(fn ($index) => "products/{$slug}/reviews/{$v->id}/images/{$index}", array_keys($v->image_paths)),
                    'created_at' => $v->created_at->toIso8601String(), 'author' => 'Khách đã mua hàng',
                ])->all(),
                'meta' => ['page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total(), 'per_page' => 10,
                    'summary' => $this->summary($product)],
            ];
        });
    }

    /** Approved reviews only, the same population as product_review_stats. */
    private function summary($product): array
    {
        $totals = $product->reviews()->where('is_approved', true)->selectRaw('rating, COUNT(*) AS total')->groupBy('rating')->pluck('total', 'rating');
        $distribution = [];
        $count = 0;
        $sum = 0;
        foreach ([5, 4, 3, 2, 1] as $stars) {
            $n = (int) ($totals[$stars] ?? 0);
            $distribution[$stars] = $n;
            $count += $n;
            $sum += $stars * $n;
        }

        return ['count' => $count, 'average' => $count ? round($sum / $count, 2) : 0.0, 'distribution' => $distribution];
    }

    /** Public photo of an approved review. The review bucket itself stays private. */
    public function image(Request $r, string $slug, string $review, string $index)
    {
        $product = $this->catalog->available()->where('slug', $slug)->firstOrFail();
        $row = $product->reviews()->where('is_approved', true)->whereKey($review)->firstOrFail();
        $path = $row->image_paths[(int) $index] ?? null;
        abort_unless(is_string($path) && preg_match('#^reviews/[a-zA-Z0-9/_\-.]+$#D', $path) && ! str_contains($path, '..'), 404);
        $mime = self::IMAGE_TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;
        abort_unless($mime !== null, 404);
        try {
            $stream = PrivateReviewStorage::disk()->readStream($path);
        } catch (\Throwable) {
            $stream = null;
        }
        abort_unless(is_resource($stream), 404);
        // Approved review photos are public content; SecurityHeaders keeps the usual no-store for every other API response.
        $r->attributes->set('public_media', true);

        return response()->stream(function () use ($stream) { try { fpassthru($stream); } finally { fclose($stream); } }, 200, [
            'Content-Type' => $mime, 'X-Content-Type-Options' => 'nosniff', 'Content-Disposition' => 'inline',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function reviewableOrders(Request $r, string $product)
    {
        $customer = $this->session->customer($r, true);
        $result = $this->reviewService->reviewableOrders($customer, $product);

        return ['data' => $result['orders'], 'meta' => ['purchased' => $result['purchased']]];
    }

    public function review(SubmitStorefrontReviewRequest $r, string $id)
    {
        $customer = $this->session->customer($r, true);
        $this->reviewService->submitFromStorefront($customer, $id, $r->safe()->except('images'), $r->file('images') ?? []);

        return response()->json(['message' => 'Đánh giá đã gửi và đang chờ duyệt.'], 201);
    }
}
