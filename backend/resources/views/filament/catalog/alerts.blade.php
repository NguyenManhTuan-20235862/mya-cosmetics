<x-filament-panels::page>
    @php($alerts = $this->alerts())
    <style>
        .inventory-alert-list { list-style:none; padding:0; margin:0; }
        .inventory-alert-item { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; padding:16px 0; border-bottom:1px solid #d1d5db; }
        .inventory-alert-item:last-child { border-bottom:0; }
        .inventory-alert-copy { flex:1 1 240px; min-width:0; overflow-wrap:anywhere; line-height:1.6; }
        .inventory-alert-copy p { margin:4px 0 0; }
        .inventory-alert-link { display:inline-flex; align-items:center; min-height:44px; padding:8px 12px; border:1px solid currentColor; border-radius:8px; color:#92400e; font-weight:600; }
        .inventory-alert-link:hover { text-decoration:underline; }
        .inventory-alert-link:focus-visible { outline:3px solid currentColor; outline-offset:3px; }
        .dark .inventory-alert-item { border-color:#4b5563; }
        .dark .inventory-alert-link { color:#fcd34d; }
    </style>
    <p wire:poll.30s>Cảnh báo tồn ≤ {{ $alerts['settings']['low_stock_threshold'] }}; hạn dùng ≤ {{ $alerts['settings']['expiry_warning_days'] }} ngày. Tồn bán được đã loại lô hết hạn và hàng dành cho đơn xác nhận.</p>
    <x-filament::section heading="SKU sắp hết / hết hàng">
        <ul class="inventory-alert-list">
            @forelse ($alerts['stock'] as $sku)
                <li class="inventory-alert-item">
                    <div class="inventory-alert-copy">
                        <strong>{{ $sku->product->name }}</strong>
                        <p>SKU: {{ $sku->sku }} · Tồn bán được: {{ $sku->sellable_stock ?? 0 }}</p>
                    </div>
                    <a class="inventory-alert-link" href="{{ \App\Filament\Resources\InventoryBatchResource::getUrl('index', ['search' => $sku->sku]) }}" aria-label="Xem lô hàng của SKU {{ $sku->sku }}">Xem lô hàng</a>
                </li>
            @empty
                <li>Không có cảnh báo tồn thấp.</li>
            @endforelse
        </ul>
        {{ $alerts['stock']->links() }}
    </x-filament::section>
    <x-filament::section heading="Lô gần hết hạn / đã hết hạn còn tồn">
        <ul class="inventory-alert-list">
            @forelse ($alerts['expiry'] as $batch)
                <li class="inventory-alert-item">
                    <div class="inventory-alert-copy">
                        <strong>SKU: {{ $batch->variant->sku }} · Lô: {{ $batch->batch_code }}</strong>
                        <p>Tồn: {{ $batch->quantity }} món · HSD: {{ $batch->expiry_date->format('d/m/Y') }}</p>
                        <p>{{ $batch->expiry_date->toDateString() < \App\Services\InventoryAlerts::today() ? 'Đã hết hạn — không bán' : 'Sắp hết hạn' }}</p>
                    </div>
                    <a class="inventory-alert-link" href="{{ \App\Filament\Resources\InventoryBatchResource::getUrl('index', ['search' => $batch->batch_code]) }}" aria-label="Tìm lô {{ $batch->batch_code }} của SKU {{ $batch->variant->sku }}">Tìm lô hàng</a>
                </li>
            @empty
                <li>Không có lô cần cảnh báo.</li>
            @endforelse
        </ul>
        {{ $alerts['expiry']->links() }}
    </x-filament::section>
</x-filament-panels::page>
