<x-filament-panels::page>
    <p wire:poll.20s="checkNewOrders">Đơn mới chưa giữ hàng. Xác nhận để kiểm tra tồn và trừ kho theo hạn dùng.</p>
    {{ $this->content }}
</x-filament-panels::page>
