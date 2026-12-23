<x-filament-panels::page>
    @if(\App\Services\StoreOwnedWrites::enabled())
        <x-filament::section><p>Hạn dùng trên Origin là dữ liệu lịch sử, không phải cảnh báo vận hành sau tích hợp Store.</p></x-filament::section>
    @else
    @php
        $expiry = $this->expiryBatches();
        $today = \App\Services\InventoryAlerts::today();
    @endphp
    <style>
        .inventory-alert-list { list-style:none; padding:0; margin:0; }
        .inventory-alert-item { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; padding:16px 0; border-bottom:1px solid #d1d5db; }
        .inventory-alert-item:last-child { border-bottom:0; }
        .inventory-alert-copy { flex:1 1 240px; min-width:0; overflow-wrap:anywhere; line-height:1.6; }
        .inventory-alert-copy p { margin:4px 0 0; font-size:.875rem; color:#52525b; }
        .inventory-alert-state { display:inline-block; margin-bottom:6px; padding:2px 9px; border-radius:999px; background:#fef3c7; color:#92400e; font-size:.8125rem; font-weight:600; }
        .inventory-alert-state[data-expired] { background:#fee2e2; color:#991b1b; }
        .inventory-alert-link { display:inline-flex; align-items:center; min-height:44px; padding:8px 12px; border:1px solid currentColor; border-radius:8px; color:#92400e; font-size:.875rem; font-weight:600; }
        .inventory-alert-link:hover { text-decoration:underline; }
        .inventory-alert-link:focus-visible { outline:3px solid currentColor; outline-offset:3px; }
        .dark .inventory-alert-item { border-color:#4b5563; }
        .dark .inventory-alert-copy p { color:#d4d4d8; }
        .dark .inventory-alert-link { color:#fcd34d; }
    </style>
    <x-filament::section heading="Lô cần theo dõi" description="Các lô sắp hết hạn hoặc đã hết hạn nhưng vẫn còn tồn.">
        <ul class="inventory-alert-list">
            @forelse ($expiry as $batch)
                @php($expired = $batch->expiry_date->toDateString() < $today)
                <li class="inventory-alert-item">
                    <div class="inventory-alert-copy">
                        <span class="inventory-alert-state" @if ($expired) data-expired @endif>{{ $expired ? 'Đã hết hạn' : 'Sắp hết hạn' }}</span>
                        <div><strong>Lô {{ $batch->batch_code }}</strong> · SKU {{ $batch->variant->sku }}</div>
                        <p>HSD {{ $batch->expiry_date->format('d/m/Y') }} · Còn {{ $batch->quantity }} món</p>
                    </div>
                    <a class="inventory-alert-link" href="{{ \App\Filament\Resources\InventoryBatchResource::getUrl('index', ['search' => $batch->batch_code]) }}" aria-label="Tìm lô {{ $batch->batch_code }} của SKU {{ $batch->variant->sku }}">Tìm lô hàng</a>
                </li>
            @empty
                <li>Không có lô cần cảnh báo.</li>
            @endforelse
        </ul>
        @include('filament.catalog.inventory-pagination', ['paginator' => $expiry, 'label' => 'Phân trang cảnh báo hạn dùng'])
    </x-filament::section>
    @endif
</x-filament-panels::page>
