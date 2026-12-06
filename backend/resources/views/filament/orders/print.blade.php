<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>Phiếu giao {{ $order->order_code }}</title>
<style>body{font:15px Arial,sans-serif;max-width:850px;margin:30px auto;color:#111}table{width:100%;border-collapse:collapse}td,th{padding:10px;border:1px solid #bbb;text-align:left}@media print{button{display:none}body{margin:0}}</style></head>
<body><button onclick="window.print()">In phiếu</button><h1>Mya Cosmetics — Phiếu giao hàng</h1>
<p>Mã đơn: {{ $order->order_code }} · {{ \App\Services\OrderService::STATUSES[$order->status] }}</p>
<p>Người nhận: {{ $order->receiver_name }} · {{ $order->receiver_phone }}</p>
<p>Địa chỉ: {{ implode(', ', array_filter([$order->shipping_address['street'], $order->shipping_address['ward'], $order->shipping_address['district'] ?? null, $order->shipping_address['province']])) }}</p>
<p>Phương thức giao: {{ $order->shipping_method_label ?? 'Chưa ghi nhận' }}</p>
<p>Ghi chú khách: {{ $order->customer_note }}</p><p>Vận đơn: {{ $order->carrier }} {{ $order->tracking_code }}</p>
@if ($order->status === 'new')<p>Đơn chưa xác nhận; chưa bảo đảm còn hàng.</p>@endif
<table><thead><tr><th>Hàng mua</th><th>Đơn giá</th><th>SL</th><th>Thành tiền</th></tr></thead><tbody>
@foreach ($items as $row)<tr><td>{{ $row['product_name'] }} / {{ $row['variant_name'] }}<br>{{ $row['sku'] }}</td><td>{{ number_format((int) $row['unit_price']) }} đ</td><td>{{ $row['quantity'] }}</td><td>{{ number_format($row['line_total']) }} đ</td></tr>@endforeach
</tbody></table><p>Tiền hàng: {{ number_format((int) $order->subtotal) }} đ · Giảm: {{ number_format((int) $order->discount_amount) }} đ · Phí giao: {{ $order->shipping_fee_status === 'pending' ? 'Chưa chốt' : number_format((int) $order->shipping_fee).' đ' }}</p>
<p><strong>{{ $order->shipping_fee_status === 'pending' ? 'Tổng dự kiến (chưa gồm phí giao)' : 'Tổng' }}: {{ number_format((int) $order->total) }} đ</strong></p></body></html>
