<x-filament-panels::page>
    <p>Cấu hình ngưỡng cảnh báo kho. Coupon đã bật, điểm thưởng đang tắt; không chỉnh khóa/mật khẩu hệ thống ở đây.</p>
    <p>Lần lưu gần nhất: {{ $this->lastSaved() }}</p>
    <form wire:submit="save">
        {{ $this->form }}
        <div style="margin-top:16px">
            <x-filament::button type="submit" style="min-height:44px">Lưu cài đặt</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
