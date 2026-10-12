<x-filament-panels::page>
    <p>Cấu hình ngưỡng cảnh báo kho. Coupon đã bật, điểm thưởng đang tắt; không chỉnh khóa/mật khẩu hệ thống ở đây.</p>
    <p>Lần lưu gần nhất: {{ $this->lastSaved() }}</p>
    <form wire:submit="save">{{ $this->form }}<x-filament::button type="submit" class="mt-4">Lưu cài đặt</x-filament::button></form>
</x-filament-panels::page>
