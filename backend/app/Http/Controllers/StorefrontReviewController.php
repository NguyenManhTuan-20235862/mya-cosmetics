<?php

namespace App\Http\Controllers;

use App\Http\Requests\SubmitStorefrontReviewRequest;
use App\Services\PublicCatalog;
use App\Services\PublicContentCache;
use App\Services\ReviewService;
use App\Services\StorefrontSession;
use Illuminate\Http\Request;

class StorefrontReviewController extends Controller
{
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
                ->select(['id', 'rating', 'content', 'admin_reply', 'created_at'])
                ->orderByDesc('created_at')->orderBy('id')->paginate(10, ['*'], 'page', $page);

            return [
                'data' => $p->getCollection()->map(fn ($v) => [
                    'id' => $v->id, 'rating' => $v->rating, 'content' => $v->content,
                    'admin_reply' => $v->admin_reply,
                    'created_at' => $v->created_at->toIso8601String(), 'author' => 'Khách đã mua hàng',
                ])->all(),
                'meta' => ['page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total(), 'per_page' => 10],
            ];
        });
    }

    public function review(SubmitStorefrontReviewRequest $r, string $id)
    {
        $customer = $this->session->customer($r, true);
        $this->reviewService->submitFromStorefront($customer, $id, $r->validated());

        return response()->json(['message' => 'Đánh giá đã gửi và đang chờ duyệt.'], 201);
    }
}
