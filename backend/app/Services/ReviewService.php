<?php
namespace App\Services;
use App\Models\{Order, Review, User};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\ValidationException;
class ReviewService
{
    public function moderate(User $actor, string $id, array $input): Review {
        abort_unless(User::find($actor->id)?->isBackoffice(), 403);
        return DB::transaction(function () use ($actor, $id, $input) {
            $row = Review::lockForUpdate()->findOrFail($id);
            $data = Validator::make($input, ['is_approved' => 'required|boolean', 'admin_reply' => 'nullable|string|max:5000'])->validate();
            $row->forceFill($data)->save();
            app(AuditService::class)->record($actor, 'review.moderated', $row, ['fields' => array_keys($data), 'is_approved' => $row->is_approved]);
            return $row;
        });
    }

    /**
     * Delivered orders of this customer that contain the product and have no review for it yet.
     * `purchased` counts every delivered order with the product so the UI can tell "never bought" from "already reviewed".
     *
     * @return array{orders: list<array{id: string, order_code: string, delivered_at: ?string}>, purchased: int}
     */
    public function reviewableOrders(User $u, string $productId): array
    {
        $delivered = $u->orders()->where('status', 'delivered')
            ->whereHas('items', fn ($items) => $items->where('product_id', $productId));
        $purchased = (clone $delivered)->count();
        $orders = $delivered->whereNotExists(fn ($q) => $q->selectRaw('1')->from('reviews')
                ->whereColumn('reviews.order_id', 'orders.id')->where('reviews.user_id', $u->id)->where('reviews.product_id', $productId))
            ->orderByDesc('delivered_at')->orderBy('id')->limit(20)->get(['id', 'order_code', 'delivered_at']);

        return ['orders' => $orders->map(fn (Order $o) => ['id' => $o->id, 'order_code' => $o->order_code,
            'delivered_at' => $o->delivered_at?->toIso8601String()])->all(), 'purchased' => $purchased];
    }

    /** @param list<UploadedFile> $images */
    public function submitFromStorefront(User $u, string $id, array $v, array $images = []): void
    {
        $v = \Illuminate\Support\Arr::except($v, ['images']);
        $this->assertEligible($u, $id, $v['product_id'], false);
        $paths = [];
        try {
            // Uploads happen outside the order lock; the locked check below stays authoritative.
            foreach ($images as $image) { $paths[] = app(StorefrontImage::class)->storeReview($image); }
            DB::transaction(function () use ($u, $v, $id, $paths) {
                $o = $this->assertEligible($u, $id, $v['product_id'], true);
                $review = (new Review)->forceFill($v + ['user_id' => $u->id, 'order_id' => $id, 'image_paths' => $paths,
                    'order_item_id' => $o->items()->where('product_id', $v['product_id'])->orderBy('id')->firstOrFail()->id, 'is_approved' => false]);
                $review->save();
            }, 3);
        } catch (\Throwable $error) {
            // Nothing references these objects when the review was not saved.
            app(StorefrontImage::class)->deleteReview($paths);
            throw $error;
        }
    }

    private function assertEligible(User $u, string $id, string $productId, bool $lock): Order
    {
        $query = $u->orders()->whereKey($id);
        $o = ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
        abort_unless($o->status === 'delivered', 422, 'Chỉ đánh giá đơn đã giao.');
        abort_unless($o->items()->where('product_id', $productId)->exists(), 404);
        if (Review::where('user_id', $u->id)->where('order_id', $id)->where('product_id', $productId)->exists()) {
            throw ValidationException::withMessages(['product_id' => 'Bạn đã đánh giá sản phẩm trong đơn này.']);
        }
        return $o;
    }
}
