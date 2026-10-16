<x-filament-panels::page>
    <p><strong>1. Tải mẫu → 2. Điền dữ liệu → 3. Tải lên → 4. Kiểm tra → 5. Xác nhận nhập.</strong></p>
    <p>Chỉ thêm sản phẩm mới, không cập nhật hàng đã có. Xem lỗi từng nhóm trước khi xác nhận; chỉ gửi lại nhóm chưa nhập.</p>
    <details><summary>Hướng dẫn định dạng và giới hạn file</summary>    <p>CSV UTF-8, dấu phẩy, tối đa 2 MB / 1000 dòng / 200 sản phẩm. Chỉ tạo mới; mỗi sản phẩm và các SKU cùng transaction. Không nhập tồn kho hoặc ảnh URL. Nhóm lỗi không được ghi; nhóm hợp lệ có thể nhập riêng.</p></details>
    <x-filament::button wire:click="template">Tải mẫu CSV</x-filament::button>
    <form wire:submit="preview" class="space-y-3">
        <input type="file" wire:model="csv" accept=".csv,.txt" aria-label="CSV sản phẩm">
        @error('csv')<p class="text-red-600">{{ $message }}</p>@enderror
        <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="csv,preview">Kiểm tra / xem trước</x-filament::button>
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
</x-filament-panels::page>
