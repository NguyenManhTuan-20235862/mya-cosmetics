<x-filament-panels::page>
    @if(\App\Services\StoreOwnedWrites::enabled())
        <x-filament::section>
            <h2 class="font-semibold">Đơn website từ Store (chỉ đọc, tối đa 50 bản cập nhật gần nhất)</h2>
            <p>Xử lý đơn mới và tồn kho tại Store. Dữ liệu phản ánh lần đồng bộ gần nhất; không phải thao tác vận hành.</p>
            @php($mapped = $this->mappedStoreOrders())
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <caption class="sr-only">Đơn website đã đồng bộ</caption>
                    <thead><tr><th scope="col">Mã đơn web</th><th scope="col">Phiếu đặt Store</th><th scope="col">Trạng thái</th><th scope="col">Tổng (VND)</th><th scope="col">Phiên bản</th><th scope="col">Đồng bộ</th></tr></thead>
                    <tbody>@forelse($mapped as $row)
                        <tr>
                            <td>{{ $row['id'] }}</td><td><span title="{{ $row['store_booking_id'] }}">{{ $row['booking_code'] ?? 'N/A' }}</span></td>
                            <td>{{ ['PENDING_CONFIRMATION'=>'Chờ xác nhận','PREPARING'=>'Đang chuẩn bị','SHIPPING'=>'Đang giao','DELIVERED'=>'Đã giao','CANCELLED'=>'Đã hủy','RETURNED'=>'Hoàn trả'][$row['status'] ?? ''] ?? 'N/A – chưa xác minh' }}</td>
                            <td>{{ $row['total_vnd'] ?? 'N/A' }}</td><td>{{ $row['version'] }}</td>
                            <td>{{ $row['refreshed_at'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6">Chưa có projection đơn website; kiểm tra đồng bộ tại Store.</td></tr>
                    @endforelse</tbody>
                </table>
            </div>
        </x-filament::section>
        <p class="font-semibold">Lịch sử đơn Origin (chỉ đọc, không phải đơn đang vận hành).</p>
    @else
    <p wire:poll.20s="checkNewOrders">Đơn mới chưa giữ hàng. Xác nhận để kiểm tra tồn và trừ kho theo hạn dùng.</p>
    @php($shortages = $this->pendingStockShortages())
    @if ($shortages > 0)
        <x-filament::badge color="warning">
            {{ $shortages }} SKU có tổng số lượng trong đơn Mới vượt tồn còn hạn. Kiểm tra kho trước khi xác nhận.
        </x-filament::badge>
    @endif
    @endif
    {{ $this->content }}
</x-filament-panels::page>
