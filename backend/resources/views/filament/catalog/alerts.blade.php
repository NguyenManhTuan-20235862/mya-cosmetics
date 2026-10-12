<x-filament-panels::page>
    @php($alerts = $this->alerts())
    <p wire:poll.30s>Cảnh báo tồn ≤ {{ $alerts['settings']['low_stock_threshold'] }}; hạn dùng ≤ {{ $alerts['settings']['expiry_warning_days'] }} ngày. Tồn bán được đã loại lô hết hạn và hàng dành cho đơn xác nhận.</p>
    <x-filament::section heading="SKU sắp hết / hết hàng">
        @forelse ($alerts['stock'] as $sku)<p class="py-2">{{ $sku->product->name }} · {{ $sku->sku }} · Tồn bán được: {{ $sku->sellable_stock ?? 0 }}</p>@empty<p>Không có cảnh báo tồn thấp.</p>@endforelse
        {{ $alerts['stock']->links() }}
    </x-filament::section>
    <x-filament::section heading="Lô gần hết hạn / đã hết hạn còn tồn">
        @forelse ($alerts['expiry'] as $batch)<p class="py-2">{{ $batch->variant->sku }} · {{ $batch->batch_code }} · {{ $batch->quantity }} món · HSD {{ $batch->expiry_date->format('d/m/Y') }}
            {{ $batch->expiry_date->toDateString() < \App\Services\InventoryAlerts::today() ? '— ĐÃ HẾT HẠN, không bán' : '— SẮP HẾT HẠN' }}</p>@empty<p>Không có lô cần cảnh báo.</p>@endforelse
        {{ $alerts['expiry']->links() }}
    </x-filament::section>
</x-filament-panels::page>
