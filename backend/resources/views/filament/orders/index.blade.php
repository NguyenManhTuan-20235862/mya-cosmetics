<x-filament-panels::page>
    @if(\App\Services\StoreOwnedWrites::enabled())
        <x-filament::section><p>Lịch sử đơn Origin (chỉ đọc). Xử lý đơn mới và tồn kho tại Store.</p></x-filament::section>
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
