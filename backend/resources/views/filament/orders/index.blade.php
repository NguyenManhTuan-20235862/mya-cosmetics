<x-filament-panels::page>
    <p wire:poll.20s="checkNewOrders">Đơn mới chưa giữ hàng. Xác nhận để kiểm tra tồn và trừ kho theo hạn dùng.</p>
    @php($shortages = $this->pendingStockShortages())
    @if ($shortages > 0)
        <x-filament::badge color="warning">
            {{ $shortages }} SKU có tổng số lượng trong đơn Mới vượt tồn còn hạn. Kiểm tra kho trước khi xác nhận.
        </x-filament::badge>
    @endif
    {{ $this->content }}
</x-filament-panels::page>
