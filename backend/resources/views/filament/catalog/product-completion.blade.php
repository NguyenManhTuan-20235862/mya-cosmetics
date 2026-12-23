@if(\App\Services\StoreOwnedWrites::enabled())
    <p>Nội dung website, ảnh và cách trình bày có thể chỉnh tại đây; danh mục, giá bán, trạng thái và tồn hiện hành do Store quản lý.</p>
@else
<div class="space-y-3">
    <p><strong>{{ \App\Filament\Resources\ProductResource::storefrontStatus($product) }}</strong></p>
    <ul class="space-y-2">
        <li>{{ $product->variants_min_price !== null ? '✓ Đã có phiên bản hoạt động và giá bán.' : 'Cần bật ít nhất một phiên bản có giá bán.' }}</li>
        <li>{{ $product->images->isNotEmpty() ? '✓ Đã có ảnh.' : 'Khuyến nghị: thêm ảnh ở phần “Ảnh sản phẩm” cuối trang. Chưa có ảnh không tự chặn bán.' }}</li>
        <li>{{ (int)$product->sellable_stock>0 ? '✓ Có hàng còn hạn: '.(int)$product->sellable_stock : 'Chưa có hàng còn hạn; dùng nút “Nhập hàng” để tạo lô.' }}</li>
    </ul>
    <p>Thêm màu/phiên bản và ảnh trong các bảng cuối trang sửa sản phẩm. Checklist dựa trên dữ liệu đã lưu; lưu thay đổi trước khi kiểm tra lại.</p>
</div>
@endif
