<?php
namespace Database\Seeders;

use App\Models\{Order, ProductVariant, User};
use App\Services\OrderService;
use Illuminate\Database\Seeder;

class OrderDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local')) { throw new \RuntimeException('Chỉ tạo đơn mẫu ở local.'); }
        $actor = User::where('role', 'admin')->where('is_active', true)->firstOrFail();
        $variant = ProductVariant::where('is_active', true)->whereHas('product', fn ($query) => $query->where('is_active', true))->firstOrFail();
        $order = app(OrderService::class)->create($actor, [
            'idempotency_key' => '6de549d0-5e72-4ab6-a481-b622bc87f388',
            'receiver_name' => 'Khách mẫu — không giao hàng', 'receiver_phone' => '0000000000',
            'province' => 'Tỉnh mẫu', 'ward' => 'Phường mẫu', 'street' => 'Địa chỉ mẫu',
            'customer_note' => 'ĐƠN MẪU LOCAL — không giao hàng', 'shipping_fee' => 0,
            'items' => [['variant_id' => $variant->id, 'quantity' => 1]],
        ]);
        $this->command?->info('Đơn mẫu new: ' . $order->order_code . ' (chưa trừ kho).');
    }
}
