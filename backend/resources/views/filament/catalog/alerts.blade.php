<x-filament-panels::page>
    @if(\App\Services\StoreOwnedWrites::enabled())
        <x-filament::section><p>Kho hiện hành và cảnh báo nhập hàng được quản lý trong Store. Tab Lô hàng và Lịch sử kho chỉ chứa chứng từ Origin cũ.</p></x-filament::section>
    @else
    @php
        $alerts = $this->alerts();
        $category = $alerts['selectedCategory']?->slug ?? '';
        $status = $alerts['status'];
        $summary = $alerts['summary'];
        $layout = $alerts['layout'];
        $countKey = $status === '' ? 'total' : $status;
        $filterUrl = fn ($category, $status, $view = null) => $this::getUrl(array_filter([
            'category' => $category, 'stockStatus' => $status, 'sort' => $alerts['sort'], 'view' => $view ?? $layout,
        ]));
        $statuses = [
            '' => ['Tất cả SKU', $summary->total],
            'available' => ['Còn hàng', $summary->available],
            'low' => ['Sắp hết hàng', $summary->low],
            'empty' => ['Hết hàng', $summary->empty],
        ];
    @endphp
    <style>
        .inventory-alert-link { display:inline-flex; align-items:center; min-height:44px; padding:8px 12px; border:1px solid currentColor; border-radius:8px; color:#92400e; font-weight:600; }
        .inventory-alert-link:hover { text-decoration:underline; }
        .inventory-alert-link:focus-visible { outline:3px solid currentColor; outline-offset:3px; }
        .dark .inventory-alert-link { color:#fcd34d; }
        .inventory-filters { display:grid; gap:12px; margin-bottom:16px; padding-bottom:16px; border-bottom:1px solid #e4e4e7; }
        .inventory-filter-label { font-size:.875rem; font-weight:600; }
        .dark .inventory-filters { border-color:#3f3f46; }
        .inventory-status-grid { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:12px; }
        .inventory-status-card { display:grid; gap:4px; min-width:0; overflow-wrap:anywhere; padding:14px; border:1px solid #d1d5db; border-radius:12px; background:#fff; }
        .inventory-status-card strong { font-size:clamp(1.35rem,3vw,1.85rem); line-height:1.2; }
        .inventory-status-card span { font-size:.875rem; font-weight:600; }
        .inventory-status-card[data-status="low"] strong { color:#92400e; }
        .inventory-status-card[data-status="empty"] strong { color:#b91c1c; }
        .dark .inventory-status-card[data-status="low"] strong { color:#fcd34d; }
        .dark .inventory-status-card[data-status="empty"] strong { color:#fca5a5; }
        .inventory-controls { display:flex; flex-wrap:wrap; align-items:center; gap:10px 16px; }
        .inventory-controls label { display:grid; gap:4px; min-width:0; max-width:100%; }
        .inventory-controls select, .inventory-view-toggle a { min-height:44px; padding:8px 12px; border:1px solid #d1d5db; border-radius:8px; font-size:.875rem; }
        .inventory-controls select { max-width:100%; background:#fff; color:inherit; }
        .inventory-view-toggle { display:flex; flex-wrap:wrap; gap:4px; margin-inline-start:auto; }
        .inventory-view-toggle a { display:inline-flex; align-items:center; }
        .inventory-view-toggle a[aria-current] { border-color:#4338ca; background:#eef2ff; color:#312e81; }
        .inventory-controls :is(select,a):focus-visible { outline:3px solid currentColor; outline-offset:2px; }
        .inventory-status-card[aria-current] { border-color:#4338ca; background:#eef2ff; color:#312e81; }
        .inventory-status-card:hover { text-decoration:underline; }
        .inventory-status-card:focus-visible { outline:3px solid currentColor; outline-offset:2px; }
        .inventory-table-wrap { container-type:inline-size; min-width:0; max-width:100%; }
        .inventory-table { width:100%; table-layout:fixed; text-align:left; border-collapse:collapse; }
        .inventory-table th, .inventory-table td { padding:10px 12px; border-bottom:1px solid #e4e4e7; overflow-wrap:anywhere; }
        .inventory-table th { background:#f4f4f5; font-size:.8125rem; font-weight:600; }
        .dark .inventory-table th { background:#27272a; }
        .inventory-table th:first-child { width:34%; }
        .inventory-table tbody tr:last-child td { border-bottom:0; }
        .inventory-table small { display:block; margin-top:4px; color:#52525b; }
        .dark .inventory-table small { color:#d4d4d8; }
        .inventory-table-label { display:none; }
        .inventory-pill { display:inline-block; max-width:100%; border-radius:999px; padding:2px 9px; font-weight:600; }
        .inventory-pill-available { background:#dcfce7; color:#166534; }
        .inventory-pill-low { background:#fef3c7; color:#92400e; }
        .inventory-pill-empty { background:#fee2e2; color:#991b1b; }
        .dark .inventory-status-card { background:#18181b; }
        .dark .inventory-status-card, .dark .inventory-table th, .dark .inventory-table td { border-color:#52525b; }
        .dark .inventory-status-card[aria-current] { border-color:#a5b4fc; background:#312e81; color:#eef2ff; }
        .dark .inventory-controls select { background:#18181b; border-color:#52525b; }
        .dark .inventory-view-toggle a { border-color:#52525b; }
        .dark .inventory-view-toggle a[aria-current] { border-color:#a5b4fc; background:#312e81; color:#eef2ff; }
        @media (max-width:640px) {
            .inventory-status-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
            .inventory-view-toggle { margin-inline-start:0; }
        }
        @container (max-width:680px) {
            .inventory-table, .inventory-table tbody { display:block; }
            .inventory-table thead { position:absolute; width:1px; height:1px; padding:0; margin:-1px; overflow:hidden; clip-path:inset(50%); white-space:nowrap; }
            .inventory-table tbody tr { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:10px 12px; border-bottom:1px solid #d1d5db; padding-block:14px; }
            .inventory-table tbody tr:last-child { border-bottom:0; }
            .inventory-table td { display:block; min-width:0; padding:0; border-bottom:0; }
            .inventory-table td:first-child, .inventory-table td:last-child { grid-column:1/-1; }
            .inventory-table-label { display:block; font-size:.75rem; font-weight:600; margin-bottom:4px; }
            .dark .inventory-table tbody tr { border-color:#52525b; }
        }
        .inventory-table--grid { display:block; }
        .inventory-table--grid thead { position:absolute; width:1px; height:1px; overflow:hidden; clip-path:inset(50%); }
        .inventory-table--grid tbody { display:grid; grid-template-columns:repeat(auto-fill,minmax(min(100%,230px),1fr)); gap:12px; }
        .inventory-table--grid tbody tr { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:10px 12px; padding:14px; border:1px solid #d1d5db; border-radius:12px; }
        .inventory-table--grid tbody tr:has(td[colspan]) { grid-column:1/-1; }
        .inventory-table--grid tbody td { display:block; padding:0; min-width:0; border:0; }
        .inventory-table--grid td:first-child, .inventory-table--grid td:last-child { grid-column:1/-1; }
        .inventory-table--grid .inventory-table-label { display:block; font-size:.75rem; font-weight:600; margin-bottom:4px; }
        .dark .inventory-table--grid tbody tr { border-color:#52525b; }
    </style>
    <nav class="inventory-status-grid" aria-label="Lọc theo tình trạng tồn kho">
        @foreach ($statuses as $key => [$label, $count])
            <a class="inventory-status-card" data-status="{{ $key }}" href="{{ $filterUrl($category, $key) }}" wire:click.prevent="$set('stockStatus', '{{ $key }}')" @if ($status === $key) aria-current="true" @endif>
                <span>{{ $label }}</span><strong>{{ number_format($count, 0, ',', '.') }}</strong>
            </a>
        @endforeach
    </nav>
    <x-filament::section heading="Tồn kho theo SKU" class="inventory-results">
    <x-slot name="description">
        Tồn bán được đã loại trừ lô hết hạn. Ngưỡng sắp hết: {{ $alerts['settings']['low_stock_threshold'] }} món/SKU.
    </x-slot>
    <x-slot name="afterHeader">
        <x-filament::button type="button" color="gray" icon="heroicon-o-arrow-path" wire:click="$refresh">Làm mới</x-filament::button>
    </x-slot>
    <div class="inventory-filters">
    <div class="inventory-controls">
        <label>
            <span class="inventory-filter-label">Danh mục</span>
            <select wire:model.change="category">
                <option value="">Tất cả danh mục ({{ number_format($alerts['totals']->{$countKey}, 0, ',', '.') }})</option>
                @foreach ($alerts['categories'] as $item)
                    <option value="{{ $item->slug }}">{{ $item->name }} ({{ number_format($alerts['counts']->get($item->id)?->{$countKey} ?? 0, 0, ',', '.') }})</option>
                @endforeach
            </select>
        </label>
        <label>
            <span class="inventory-filter-label">Sắp xếp</span>
            <select wire:model.change="sort">
                <option value="">Mặc định · Tồn thấp trước</option>
                <option value="stock-desc">Tồn cao trước</option>
                <option value="sku-asc">SKU A–Z</option>
                <option value="sku-desc">SKU Z–A</option>
            </select>
        </label>
        <nav class="inventory-view-toggle" aria-label="Kiểu hiển thị tồn kho">
            <a href="{{ $filterUrl($category, $status, '') }}" wire:click.prevent="$set('viewMode', '')" @if ($layout === '') aria-current="true" @endif>Danh sách</a>
            <a href="{{ $filterUrl($category, $status, 'grid') }}" wire:click.prevent="$set('viewMode', 'grid')" @if ($layout === 'grid') aria-current="true" @endif>Lưới</a>
        </nav>
    </div>
    </div>
        <div class="inventory-table-wrap">
        <table @class(['inventory-table', 'inventory-table--grid' => $layout === 'grid']) role="table" aria-label="Tồn kho theo SKU">
            <thead role="rowgroup"><tr role="row"><th role="columnheader" scope="col">Sản phẩm / SKU</th><th role="columnheader" scope="col">Danh mục</th><th role="columnheader" scope="col">Tình trạng</th><th role="columnheader" scope="col">Tồn bán được</th><th role="columnheader" scope="col">Thao tác</th></tr></thead>
            <tbody role="rowgroup">
            @forelse ($alerts['stock'] as $sku)
                @php
                    $quantity = (int) $sku->sellable_stock;
                    $rowStatus = $quantity === 0 ? 'empty' : ($quantity <= $alerts['settings']['low_stock_threshold'] ? 'low' : 'available');
                @endphp
                <tr role="row">
                    <td role="cell"><strong>{{ $sku->product->name }}</strong><small>{{ $sku->name }} · {{ $sku->sku }}</small></td>
                    <td role="cell"><span class="inventory-table-label" aria-hidden="true">Danh mục</span>{{ $sku->product->category?->name ?? 'Chưa phân loại' }}</td>
                    <td role="cell"><span class="inventory-table-label" aria-hidden="true">Tình trạng</span><span class="inventory-pill inventory-pill-{{ $rowStatus }}">{{ $statuses[$rowStatus][0] }}</span></td>
                    <td role="cell"><span class="inventory-table-label" aria-hidden="true">Tồn bán được</span>{{ number_format($quantity, 0, ',', '.') }}</td>
                    <td role="cell"><a class="inventory-alert-link" href="{{ \App\Filament\Resources\InventoryBatchResource::getUrl('index', ['search' => $sku->sku]) }}" aria-label="Xem lô hàng của SKU {{ $sku->sku }}">Xem lô hàng</a></td>
                </tr>
            @empty
                <tr role="row"><td role="cell" colspan="5">Không có SKU phù hợp với bộ lọc.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
        @include('filament.catalog.inventory-pagination', ['paginator' => $alerts['stock'], 'label' => 'Phân trang tồn kho theo SKU'])
    </x-filament::section>
    @endif
</x-filament-panels::page>
