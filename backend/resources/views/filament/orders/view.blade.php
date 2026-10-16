<x-filament-panels::page>
    @php
        $order = $this->getRecord();
        $groups = app(\App\Services\OrderService::class)->groupedItems($order);
    @endphp
    <x-filament::section heading="Việc cần làm tiếp theo">
        @if($order->status==='new' && $order->shipping_fee_status==='pending')
            <p>Đơn này chưa chốt phí giao. {{ auth()->user()->isAdmin() ? 'Chọn “Chốt phí giao hàng” ở phía trên trước khi xác nhận đơn.' : 'Cần chủ shop chốt phí giao trước khi bạn xác nhận đơn.' }}</p>
        @else
            <p>{{ ['new'=>'Chọn “Xác nhận đơn” để kiểm tra và trừ kho.', 'confirmed'=>'Chọn “Bắt đầu đóng gói” để chuẩn bị hàng.', 'packing'=>'Chọn “Đã gửi hàng” khi bàn giao cho đơn vị vận chuyển.', 'shipping'=>'Chọn “Đã giao thành công” sau khi xác minh khách đã nhận.', 'delivered'=>'Đơn đã giao. Chỉ nhận hoàn khi hàng thực tế về shop.', 'cancelled'=>'Đơn đã hủy.', 'returned'=>'Đơn đã nhận hoàn.'][$order->status] }}</p>
        @endif
    </x-filament::section>
    <x-filament::section heading="Thông tin đơn hàng">
        <p><strong>{{ $order->order_code }}</strong> — {{ \App\Services\OrderService::STATUSES[$order->status] }}</p>
        @if ($order->status === 'new')
            <p>Đơn chưa giữ hàng, chưa bảo đảm còn hàng. Xác nhận sẽ kiểm tra tồn và phân bổ lô.</p>
        @endif
        <p>Người nhận: {{ $order->receiver_name }} · {{ $order->receiver_phone }} · {{ $order->receiver_email }}</p>
        <p>Địa chỉ: {{ implode(', ', array_filter([$order->shipping_address['street'], $order->shipping_address['ward'], $order->shipping_address['district'] ?? null, $order->shipping_address['province']])) }}</p>
        <p>Ghi chú khách: {{ $order->customer_note }}</p>
        <p>Ghi chú nội bộ: {{ $order->internal_note }}</p>
        <p>Giao hàng: {{ $order->carrier }} · {{ $order->tracking_code }}</p>
        <p>Mã giảm giá: {{ $order->coupon_code ?? 'Không dùng' }} (tiêu lượt khi xác nhận, không hoàn lượt sau xác nhận)</p>
        @if ($order->cancel_reason)<p>Lý do hủy: {{ $order->cancel_reason }}</p>@endif
    </x-filament::section>
    <x-filament::section heading="Hàng khách đặt">
        <div class="overflow-x-auto"><table class="w-full text-left">
            <thead><tr><th>Sản phẩm / Mã hàng</th><th>Đơn giá</th><th>Số lượng</th><th>Thành tiền</th></tr></thead>
            <tbody>@foreach ($groups as $row)<tr>
                <td class="py-3">@if ($row['image_path'])<img src="{{ route('admin.orders.image', ['order' => $order->id, 'item' => $row['item_id']]) }}" alt="{{ $row['product_name'] }}" width="56" loading="lazy">@endif
                    {{ $row['product_name'] }} / {{ $row['variant_name'] }}<br>{{ $row['sku'] }}</td>
                <td>{{ number_format((int) $row['unit_price']) }} đ</td><td>{{ $row['quantity'] }}</td><td>{{ number_format($row['line_total']) }} đ</td>
            </tr>@endforeach</tbody>
        </table></div>
        <p>Tiền hàng {{ number_format((int) $order->subtotal) }} đ · Giảm {{ number_format((int) $order->discount_amount) }} đ · Phí giao {{ $order->shipping_fee_status === 'pending' ? 'Chưa chốt' : number_format((int) $order->shipping_fee).' đ' }}</p>
        <p><strong>{{ $order->shipping_fee_status === 'pending' ? 'Tổng dự kiến (chưa gồm phí giao)' : 'Tổng' }}: {{ number_format((int) $order->total) }} đ</strong></p>
    </x-filament::section>
    <x-filament::section heading="Phân bổ kho theo lô" collapsible collapsed>
        @foreach ($order->items()->with('batch')->get() as $item)
            <p>{{ $item->sku }} · {{ $item->quantity }} món · {{ $item->batch?->batch_code ?? 'Chưa phân bổ' }} · HSD {{ $item->batch?->expiry_date?->format('d/m/Y') }}</p>
        @endforeach
    </x-filament::section>
    <x-filament::section heading="Lịch sử đơn" collapsible collapsed>
        @foreach ($order->statusHistory()->with('changedBy')->get() as $history)
            <p>{{ $history->created_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s') }} · {{ \App\Services\OrderService::STATUSES[$history->status] }} · {{ $history->changedBy?->name }} · {{ $history->note }}</p>
        @endforeach
    </x-filament::section>
</x-filament-panels::page>
