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

        $store = $this->storeDelivered($u, $productId);
        $purchased += (clone $store)->count();
        $storeOrders = $store->whereNotExists(fn ($q) => $q->selectRaw('1')->from('reviews')
                ->whereColumn('reviews.store_order_id', 'c.origin_order_id')->where('reviews.user_id', $u->id)->where('reviews.product_id', $productId))
            ->orderByDesc('c.confirmed_at')->orderBy('c.origin_order_id')->limit(20)
            ->get(['c.origin_order_id as id', DB::raw("c.local_snapshot->>'order_code' as order_code")]);

        // Store chưa gửi giờ giao nên delivered_at để trống, không lấy tạm giờ khác.
        return ['orders' => [...$storeOrders->map(fn ($o) => ['id' => $o->id, 'order_code' => $o->order_code, 'delivered_at' => null])->all(),
            ...$orders->map(fn (Order $o) => ['id' => $o->id, 'order_code' => $o->order_code,
                'delivered_at' => $o->delivered_at?->toIso8601String()])->all()], 'purchased' => $purchased];
    }

    /** Đơn do Store xử lý: thuộc đúng tài khoản, có sản phẩm này và Store báo đã giao. */
    private function storeDelivered(User $u, string $productId): \Illuminate\Database\Query\Builder
    {
        return DB::table('store_checkout_requests as c')
            ->join('store_order_projections as p', fn ($join) => $join->on('p.origin_order_id', '=', DB::raw('c.origin_order_id::text')))
            ->where('c.user_id', $u->id)->where('c.state', 'CONFIRMED')->where('p.web_status', 'DELIVERED')->where('p.verified', true)
            ->whereRaw("c.local_snapshot->'items' @> ?::jsonb", [json_encode([['product_id' => $productId]])]);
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
                $source = $o ? ['order_id' => $id, 'order_item_id' => $o->items()->where('product_id', $v['product_id'])->orderBy('id')->firstOrFail()->id]
                    : ['store_order_id' => $id];
                $review = (new Review)->forceFill($v + $source + ['user_id' => $u->id, 'image_paths' => $paths, 'is_approved' => false]);
                $review->save();
            }, 3);
        } catch (\Throwable $error) {
            // Nothing references these objects when the review was not saved.
            app(StorefrontImage::class)->deleteReview($paths);
            throw $error;
        }
    }

    /** @return Order|null null khi đơn do Store xử lý */
    private function assertEligible(User $u, string $id, string $productId, bool $lock): ?Order
    {
        $request = DB::table('store_checkout_requests')->where('origin_order_id', $id)->where('user_id', $u->id)->where('state', 'CONFIRMED');
        if (($lock ? $request->lockForUpdate() : $request)->first()) {
            abort_unless(DB::table('store_order_projections')->where('origin_order_id', $id)->where('verified', true)->value('web_status') === 'DELIVERED', 422, 'Chỉ đánh giá đơn đã giao.');
            abort_unless($this->storeDelivered($u, $productId)->where('c.origin_order_id', $id)->exists(), 404);
            $this->assertNotReviewed($u, 'store_order_id', $id, $productId);
            return null;
        }
        $query = $u->orders()->whereKey($id);
        // The locked Store runtime cannot take FOR UPDATE on a read-only legacy order.
        // Coordinate with the owner-side privilege transition; retain the original row lock
        // whenever legacy order writes are still possible for this account.
        if ($lock) {
            DB::selectOne('SELECT pg_advisory_xact_lock_shared(164, 2)');
            if (DB::selectOne("SELECT has_table_privilege('public.orders', 'UPDATE') AS permitted")->permitted) {
                $query->lockForUpdate();
            }
        }
        $o = $query->firstOrFail();
        abort_unless($o->status === 'delivered', 422, 'Chỉ đánh giá đơn đã giao.');
        abort_unless($o->items()->where('product_id', $productId)->exists(), 404);
        $this->assertNotReviewed($u, 'order_id', $id, $productId);
        return $o;
    }

    private function assertNotReviewed(User $u, string $column, string $id, string $productId): void
    {
        if (Review::where('user_id', $u->id)->where($column, $id)->where('product_id', $productId)->exists()) {
            throw ValidationException::withMessages(['product_id' => 'Bạn đã đánh giá sản phẩm trong đơn này.']);
        }
    }
}
