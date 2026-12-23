<x-filament-panels::page>
    @if(\App\Services\StoreOwnedWrites::enabled())<x-filament::section>Chứng từ lịch sử Origin (chỉ đọc). Vận hành đơn tại Store.</x-filament::section>@endif
    @php
        $order = $this->getRecord();
        $groups = app(\App\Services\OrderService::class)->groupedItems($order);
        $status = \App\Services\OrderService::STATUSES[$order->status];
        $shippingPending = $order->shipping_fee_status === 'pending';
    @endphp
    <style>
        .order-detail-overview { display: grid; gap: 16px; }
        .order-detail-status { margin-bottom: 8px; }
        .order-detail-totals { display: grid; gap: 8px; font-variant-numeric: tabular-nums; }
        .order-detail-totals > div { display: flex; justify-content: space-between; align-items: baseline; gap: 8px 16px; }
        .order-detail-totals dd { flex-shrink: 0; margin: 0; }
        .order-detail-total { padding-top: 10px; border-top: 1px solid #d4d4d8; font-weight: 600; }
        .order-detail-items { width: 100%; border-collapse: collapse; text-align: start; }
        .order-detail-items :is(th, td) { padding: 8px; text-align: start; }
        .order-detail-items :is(th, td):first-child { padding-inline-start: 0; overflow-wrap: anywhere; }
        .order-detail-items :is(th, td):not(:first-child) { text-align: end; font-variant-numeric: tabular-nums; }
        .order-detail-items td:not(:first-child) { white-space: nowrap; }
        .order-detail-items tbody tr { border-top: 1px solid #e4e4e7; }
        .order-detail-disclosure > summary { cursor: pointer; padding-block: 4px; font-weight: 600; }
        .order-detail-disclosure > summary:focus-visible { outline: 2px solid currentColor; outline-offset: 3px; }
        .order-detail-disclosure[open] > summary { margin-bottom: 12px; }
        .dark :is(.order-detail-total, .order-detail-items tbody tr) { border-color: #52525b; }
        @media (min-width: 900px) {
            .order-detail-overview { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); align-items: start; }
        }
        @media (max-width: 480px) {
            .order-detail-items { font-size: .8125rem; }
            .order-detail-items :is(th, td) { padding-inline: 4px; }
        }
    </style>
    <div class="order-detail-overview">
    <x-filament::section heading="Việc cần làm tiếp theo">
        <div class="order-detail-status"><x-filament::badge color="gray">{{ $status }}</x-filament::badge></div>
        @if(\App\Services\StoreOwnedWrites::enabled())
            <p>Trạng thái được lưu trước tích hợp Store, không dùng làm trạng thái vận hành hiện hành.</p>
        @elseif($order->status==='new' && $shippingPending)
            <p>Đơn này chưa chốt phí giao. {{ auth()->user()->isAdmin() ? 'Chọn “Chốt phí giao hàng” ở phía trên trước khi xác nhận đơn.' : 'Cần chủ shop chốt phí giao trước khi bạn xác nhận đơn.' }}</p>
        @else
            <p>{{ ['new'=>'Chọn “Xác nhận đơn” để kiểm tra và trừ kho.', 'confirmed'=>'Chọn “Bắt đầu đóng gói” để chuẩn bị hàng.', 'packing'=>'Chọn “Đã gửi hàng” khi bàn giao cho đơn vị vận chuyển.', 'shipping'=>'Chọn “Đã giao thành công” sau khi xác minh khách đã nhận.', 'delivered'=>'Đơn đã giao. Chỉ nhận hoàn khi hàng thực tế về shop.', 'cancelled'=>'Đơn đã hủy.', 'returned'=>'Đơn đã nhận hoàn.'][$order->status] }}</p>
        @endif
    </x-filament::section>
    <x-filament::section heading="Tóm tắt tiền đơn">
        <dl class="order-detail-totals">
            <div><dt>Tiền hàng</dt><dd>{{ number_format((int) $order->subtotal) }} ₫</dd></div>
            <div><dt>Giảm giá</dt><dd>{{ number_format((int) $order->discount_amount) }} ₫</dd></div>
            <div><dt>Phí giao hàng</dt><dd>{{ $shippingPending ? 'Chưa chốt' : number_format((int) $order->shipping_fee).' ₫' }}</dd></div>
            <div class="order-detail-total">
                <dt>{{ $shippingPending ? 'Sau giảm, chưa gồm phí giao' : 'Tổng tiền' }}</dt>
                <dd>{{ number_format((int) $order->total) }} ₫</dd>
            </div>
        </dl>
    </x-filament::section>
    </div>
    <x-filament::section heading="Hàng khách đặt">
        @if ($order->status === 'new')
            <p>Đơn chưa giữ hàng. Shop sẽ kiểm tra tồn và phân bổ lô khi xác nhận.</p>
        @endif
        <div style="overflow-x: auto"><table class="order-detail-items">
            <thead><tr><th scope="col">Sản phẩm / Mã hàng</th><th scope="col">Đơn giá</th><th scope="col">Số lượng</th><th scope="col">Thành tiền</th></tr></thead>
            <tbody>@foreach ($groups as $row)<tr>
                <td class="py-3">@if ($row['image_path'])<img src="{{ route('admin.orders.image', ['order' => $order->id, 'item' => $row['item_id']]) }}" alt="{{ $row['product_name'] }}" width="56" loading="lazy">@endif
                    {{ $row['product_name'] }} / {{ $row['variant_name'] }}<br>{{ $row['sku'] }}</td>
                <td>{{ number_format((int) $row['unit_price']) }} đ</td><td>{{ $row['quantity'] }}</td><td>{{ number_format($row['line_total']) }} đ</td>
            </tr>@endforeach</tbody>
        </table></div>
    </x-filament::section>
    <x-filament::section heading="Thông tin nhận hàng">
        <p>Người nhận: {{ implode(' · ', array_filter([$order->receiver_name, $order->receiver_phone, $order->receiver_email])) }}</p>
        <p>Địa chỉ: {{ implode(', ', array_filter([$order->shipping_address['street'], $order->shipping_address['ward'], $order->shipping_address['district'] ?? null, $order->shipping_address['province']])) }}</p>
        <p>Phương thức giao khách chọn: {{ $order->shipping_method_label ?? 'Chưa ghi nhận' }}</p>
        @if ($order->customer_note)<p>Ghi chú khách: {{ $order->customer_note }}</p>@endif
        @if ($order->internal_note)<p>Ghi chú nội bộ: {{ $order->internal_note }}</p>@endif
        @if ($order->carrier || $order->tracking_code)
            <p>Giao hàng: {{ implode(' · ', array_filter([$order->carrier, $order->tracking_code])) }}</p>
        @endif
        @if ($order->coupon_code)
            <p>Mã giảm giá: {{ $order->coupon_code }} (tiêu lượt khi xác nhận, không hoàn lượt sau xác nhận)</p>
        @endif
        @if ($order->cancel_reason)<p>Lý do hủy: {{ $order->cancel_reason }}</p>@endif
    </x-filament::section>
    <x-filament::section>
        <details class="order-detail-disclosure">
        <summary>Phân bổ kho theo lô</summary>
        @foreach ($order->items()->with('batch')->get() as $item)
            <p>{{ $item->sku }} · {{ $item->quantity }} món · {{ $item->batch?->batch_code ?? 'Chưa phân bổ' }}@if($item->batch?->expiry_date) · HSD {{ $item->batch->expiry_date->format('d/m/Y') }}@endif</p>
        @endforeach
        </details>
    </x-filament::section>
    <x-filament::section>
        <details class="order-detail-disclosure">
        <summary>Lịch sử đơn</summary>
        @foreach ($order->statusHistory()->with('changedBy')->get() as $history)
            <p>{{ $history->created_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s') }} · {{ \App\Services\OrderService::STATUSES[$history->status] }} · {{ $history->changedBy?->name }} · {{ $history->note }}</p>
        @endforeach
        </details>
    </x-filament::section>
</x-filament-panels::page>
