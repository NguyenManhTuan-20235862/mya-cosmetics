<?php
namespace App\Services;
use App\Models\{Coupon, CouponUsage, Order, User};
use Illuminate\Support\Facades\{DB, Validator, Schema};
use Illuminate\Validation\{Rule, ValidationException};
class CouponService
{
    private function fail(string $message): never { throw ValidationException::withMessages(['coupon_code' => $message]); }
    public function save(User $actor, array $input, ?Coupon $coupon = null): Coupon {
        abort_unless(User::find($actor->id)?->isAdmin(), 403);
        return DB::transaction(function () use ($actor, $input, $coupon) {
            $row = $coupon ? Coupon::lockForUpdate()->findOrFail($coupon->id) : new Coupon();
            $input['code'] = strtoupper(trim((string) ($input['code'] ?? '')));
            $data = Validator::make($input, [
                'code' => ['required', 'string', 'max:50', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/D', Rule::unique('coupons', 'code')->ignore($row->id)],
                'type' => ['required', Rule::in(['percent', 'fixed'])], 'value' => 'required|numeric|decimal:0,2|gt:0|max:9999999999.99',
                'max_discount' => 'nullable|integer|min:0|max:999999999999', 'min_order' => 'required|integer|min:0|max:999999999999',
                'usage_limit' => 'nullable|integer|min:1|max:2147483647', 'per_user_limit' => 'required|integer|min:1|max:2147483647',
                'starts_at' => 'nullable|date', 'ends_at' => 'nullable|date', 'is_active' => 'required|boolean',
                'is_public' => 'boolean',
            ])->validate();
            if (!$row->exists) {
                $data['is_public'] ??= false;
            }
            if (filled($data['starts_at'] ?? null) && filled($data['ends_at'] ?? null) && \Carbon\Carbon::parse($data['ends_at'])->lt(\Carbon\Carbon::parse($data['starts_at']))) { $this->fail('Kết thúc không được trước bắt đầu.'); }
            if (($data['type'] === 'percent' && (float) $data['value'] > 100) ||
                ($data['type'] === 'fixed' && !preg_match('/^\d+(?:\.0{1,2})?$/D', (string) $data['value']))) { $this->fail('Phần trăm tối đa 100; giảm cố định phải là VND nguyên.'); }
            if ($row->exists && ($row->used_count > 0 || $row->usages()->exists() || (Schema::hasTable('store_coupon_holds') && DB::table('store_coupon_holds')->where('coupon_id',$row->id)->where('state','HELD')->exists()))) {
                $candidate = clone $row; $candidate->fill($data);
                foreach (['code', 'type', 'value', 'max_discount', 'min_order', 'per_user_limit', 'starts_at', 'ends_at'] as $field) {
                    if ($candidate->isDirty($field)) { $this->fail('Mã đã dùng: khóa điều kiện tính giá, chỉ đổi trạng thái, hiển thị hoặc tăng hạn mức.'); }
                }
                $limit = $data['usage_limit'] ?? null;
                if ($limit !== null && ($row->usage_limit === null || $limit < $row->usage_limit || $limit < $row->used_count)) {
                    $this->fail('Không được giảm hạn mức của mã đã dùng.');
                }
            }
            $row->fill($data)->save();
            app(AuditService::class)->record($actor, 'coupon.saved', $row, ['fields' => array_keys($data)]);
            return $row;
        });
    }
    public function quote(string $code, ?int $userId, int $subtotal, bool $lock = false): array {
        if (!$userId || !User::whereKey($userId)->where('role', 'customer')->where('is_active', true)->exists()) { $this->fail('Coupon chỉ dành cho khách có tài khoản đang hoạt động.'); }
        $query = Coupon::where('code', trim($code)); if ($lock) { $query->lockForUpdate(); }
        $coupon = $query->first();
        if (!$coupon || !$coupon->is_active || ($coupon->starts_at && now()->lt($coupon->starts_at)) ||
            ($coupon->ends_at && now()->gt($coupon->ends_at)) || $subtotal < (int) $coupon->min_order) { $this->fail('Mã không hợp lệ, hết hạn hoặc đơn chưa đủ điều kiện.'); }
        $held=0;$storeUser=0;if(Schema::hasTable('store_coupon_holds')){
            $held=DB::table('store_coupon_holds')->where('coupon_id',$coupon->id)->where('state','HELD')->count();
            $storeUser=DB::table('store_coupon_holds')->where('coupon_id',$coupon->id)->where('user_id',$userId)->whereIn('state',['HELD','CONSUMED'])->count();
        }
        if (($coupon->usage_limit !== null && $coupon->used_count+$held >= $coupon->usage_limit) ||
            $coupon->usages()->where('user_id', $userId)->count()+$storeUser >= $coupon->per_user_limit) { $this->fail('Mã đã hết lượt tổng hoặc lượt của khách.'); }
        // NUMERIC(12,0) × basis points remains within 64-bit integer range; no money floats.
        $discount = $coupon->type === 'percent' ? intdiv($subtotal * (int) str_replace('.', '', $coupon->value), 10000) : (int) $coupon->value;
        $discount = min($discount, $subtotal, $coupon->max_discount === null ? $subtotal : (int) $coupon->max_discount);
        return ['coupon_id' => $coupon->id, 'coupon_code' => $coupon->code, 'discount_amount' => $discount];
    }
    public function consume(Order $order): void {
        if (!$order->coupon_id) { return; }
        if ($order->status !== 'new') { $this->fail('Chỉ tiêu lượt trong bước xác nhận đơn mới.'); }
        if (DB::transactionLevel() < 1) { throw new \LogicException('Coupon consumption requires the order transaction.'); }
        $quote = $this->quote($order->coupon_code, $order->user_id, (int) $order->subtotal, true);
        if ($quote['coupon_id'] !== $order->coupon_id || $quote['discount_amount'] !== (int) $order->discount_amount) {
            $this->fail('Điều kiện/giảm giá đã thay đổi. Không tự đổi tổng đơn; điều chỉnh đơn mới hoặc hủy rồi tạo lại.');
        }
        if ($order->couponUsage()->exists()) { $this->fail('Đơn đã có lượt dùng, cần đối soát trước khi xác nhận.'); }
        (new CouponUsage())->forceFill(['coupon_id' => $order->coupon_id, 'user_id' => $order->user_id, 'order_id' => $order->id, 'used_at' => now()])->save();
        Coupon::whereKey($order->coupon_id)->increment('used_count');
    }
}
