<x-filament-panels::page>
    <style>
        .mya-csv { display: grid; gap: 1rem; max-width: 52rem; }
        .mya-csv__panel { display: grid; gap: .85rem; padding: 1.25rem; border: 1px solid #897780; border-radius: .8rem; background: #fff; }
        .dark .mya-csv__panel { background: #18181b; border-color: #a58f9b; }
        .mya-csv__label { font-weight: 600; }
        .mya-csv__hint { font-size: .875rem; line-height: 1.6; }
        .mya-csv__upload { position: relative; display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; min-height: 44px; padding: .75rem; border: 1px dashed #897780; border-radius: .5rem; }
        .mya-csv__upload input { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer; }
        .mya-csv__upload:focus-within { outline: 3px solid #9e4656; outline-offset: 3px; }
        .dark .mya-csv__upload { border-color: #a58f9b; }
        .dark .mya-csv__upload:focus-within { outline-color: #f3a7b5; }
        .mya-csv__filename { overflow-wrap: anywhere; }
        .mya-csv__actions { display: flex; flex-wrap: wrap; gap: .75rem; }
        .mya-csv button, .mya-csv summary { min-height: 44px; }
        .mya-csv summary { cursor: pointer; }
        .mya-csv__error { color: #b32638; font-weight: 600; }
        .dark .mya-csv__error { color: #ffadb9; }
    </style>
    <div class="mya-csv">
    <p><strong>1. Tải mẫu → 2. Điền dữ liệu → 3. Tải lên → 4. Kiểm tra → 5. Xác nhận nhập.</strong></p>
    <p>Chỉ thêm sản phẩm mới, không cập nhật hàng đã có. Xem lỗi từng nhóm trước khi xác nhận; chỉ gửi lại nhóm chưa nhập.</p>
    <details><summary>Hướng dẫn định dạng và giới hạn file</summary>    <p>CSV UTF-8, dấu phẩy, tối đa 2 MB / 1000 dòng / 200 sản phẩm. Chỉ tạo mới; mỗi sản phẩm và các SKU cùng transaction. Không nhập tồn kho hoặc ảnh URL. Nhóm lỗi không được ghi; nhóm hợp lệ có thể nhập riêng.</p></details>
    <div class="mya-csv__actions"><x-filament::button wire:click="template" color="gray">Tải mẫu CSV</x-filament::button></div>
    <form wire:submit="preview" class="mya-csv__panel" aria-label="Kiểm tra file CSV sản phẩm">
        <label for="product-csv" class="mya-csv__label">Chọn file CSV sản phẩm</label>
        <p id="csv-hint" class="mya-csv__hint">CSV hoặc TXT mã hóa UTF-8, tối đa 2 MB. Chọn file rồi kiểm tra dữ liệu trước khi xác nhận nhập.</p>
        <div class="mya-csv__upload">
            <span aria-hidden="true">Chọn file CSV</span>
            <span class="mya-csv__filename">{{ $csv instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile ? $csv->getClientOriginalName() : 'Chưa chọn file' }}</span>
            <input id="product-csv" type="file" wire:model="csv" accept=".csv,.txt"
                aria-invalid="{{ $errors->has('csv') ? 'true' : 'false' }}"
                aria-describedby="csv-hint{{ $errors->has('csv') ? ' csv-error' : '' }}">
        </div>
        @error('csv')<p id="csv-error" class="mya-csv__error" role="alert">{{ $message }}</p>@enderror
        <p class="mya-csv__hint" wire:loading wire:target="csv">Đang tải file lên…</p>
        <div class="mya-csv__actions"><x-filament::button type="submit" wire:loading.attr="disabled" wire:target="csv,preview">Kiểm tra / xem trước</x-filament::button></div>
    </form>
    @if ($draftToken)
        <p>Bản xem trước riêng tư, hết hạn sau 30 phút. Kiểm tra số dòng/SKU và lỗi từng nhóm trước khi xác nhận.</p>
        <div class="overflow-x-auto"><table class="w-full text-left"><thead><tr><th>Đường dẫn / tên</th><th>Dòng</th><th>Số phiên bản</th><th>Kết quả</th></tr></thead><tbody>
        @foreach ($this->results() as $row)<tr><td class="py-3">{{ $row['slug'] }} / {{ $row['name'] }}
            @foreach ($row['variants'] as $variant)<p>{{ $variant['sku'] }} / {{ $variant['name'] }} — Giá {{ $variant['price'] }} VND; giá trước giảm {{ $variant['compare_price'] ?? '—' }}; giá vốn {{ $variant['cost_price'] ?? '—' }}; mã vạch {{ $variant['barcode'] ?? '—' }}; {{ $variant['weight_gram'] ?? '—' }} g</p>@endforeach
            </td><td>{{ implode(', ', $row['lines']) }}</td><td>{{ $row['sku_count'] }}</td>
            <td>{{ ['ready' => 'Hợp lệ, chưa nhập', 'error' => 'Lỗi, không nhập', 'imported' => 'Đã nhập'][$row['status']] ?? $row['status'] }}
            @foreach ($row['errors'] as $error)<p>{{ $error }}</p>@endforeach</td></tr>@endforeach
        </tbody></table></div>
        <x-filament::button wire:click="confirm" wire:confirm="Nhập các nhóm hợp lệ? Không ghi đè sản phẩm/SKU đã có." wire:loading.attr="disabled">Xác nhận nhập nhóm hợp lệ</x-filament::button>
        <x-filament::button wire:click="downloadErrors" color="gray">Tải lỗi CSV</x-filament::button>
    @endif
    </div>
</x-filament-panels::page>
