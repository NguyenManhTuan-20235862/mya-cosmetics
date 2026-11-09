<?php
namespace App\Services;
use App\Models\{Review, User};
use Illuminate\Support\Facades\{DB, Validator};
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

    public function submitFromStorefront(User $u, string $id, array $v): void
    {
        DB::transaction(function () use ($u, $v, $id) {
            $o = $u->orders()->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($o->status === 'delivered', 422, 'Chỉ đánh giá đơn đã giao.');
            abort_unless($o->items()->where('product_id', $v['product_id'])->exists(), 404);
            if (Review::where('user_id', $u->id)->where('order_id', $id)->where('product_id', $v['product_id'])->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['product_id' => 'Bạn đã đánh giá sản phẩm trong đơn này.']);
            }
            $review = (new Review)->forceFill($v + ['user_id' => $u->id, 'order_id' => $id, 'order_item_id' => $o->items()->where('product_id', $v['product_id'])->orderBy('id')->firstOrFail()->id, 'is_approved' => false]);
            $review->save();
        }, 3);
    }
}
