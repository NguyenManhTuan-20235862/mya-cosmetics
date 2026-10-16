# Quản lý danh mục và ảnh

Một menu **Danh mục sản phẩm**, hai tab **Danh mục cha** / **Danh mục con**. Cả hai dùng bảng `categories`; cha có `parent_id = null`, con trỏ tới cha. Chỉ hỗ trợ hai cấp, giữ nguyên ID, slug và liên kết sản phẩm. Cha có thể chứa sản phẩm trực tiếp. Không xóa cha còn con; admin hiện dùng bật/tắt thay cho xóa.

## Thêm ảnh

Admin → Danh mục → Danh mục sản phẩm → chọn tab → Thêm/Sửa → **Ảnh đại diện danh mục** → chọn ảnh → Lưu. Mỗi danh mục có ảnh riêng, tối đa 5 MB; khuyến nghị ảnh vuông 800 × 800px, chủ thể nằm ở giữa để vừa khung bo vòm. Mô tả ảnh có thể để trống, website sẽ dùng tên danh mục. Chưa có ảnh thì hiển thị placeholder.

Ảnh được giải mã, tối ưu và lưu trong `categories/` trên disk S3: MinIO local, S3/R2 production. Không lưu URL tùy ý hoặc file ảnh vào database. Ảnh danh mục là ảnh công khai của cửa hàng; review và CSV vẫn riêng tư. Thay ảnh tạo tên file mới để tránh cache ảnh cũ.

## Website

- Header chỉ hiện cha. Rê chuột/focus để mở dropdown; tên cha dẫn tới trang cha, nút mũi tên mở/đóng. ArrowDown đưa focus vào dropdown, Escape đóng, Tab chuyển qua liên kết. Dropdown nằm ngoài vùng cuộn ngang.
- Menu mobile có tên cha và nút mở danh mục con dạng accordion.
- Trang chủ chỉ hiện ảnh cha. Trang danh mục cha hiển thị ảnh các con; URL `/categories/{slug}` được giữ nguyên.
- Trang cha lọc sản phẩm trực tiếp và sản phẩm của con. Tắt cha ẩn toàn bộ nhánh và sản phẩm của nhánh đó khỏi catalog công khai.
- Cache catalog được vô hiệu hóa sau khi lưu thành công. Tải lại trang website để thấy thay đổi; không polling liên tục.

## Cập nhật local

```sh
docker compose exec -T php php artisan migrate --force
docker compose exec -T php php artisan storage:initialize
docker compose restart frontend
```

Production: chạy migration theo quy trình deploy, rebuild frontend; cấu hình S3/R2 phục vụ công khai ảnh trong prefix `categories/` cùng các prefix catalog hiện có. Không công khai ảnh review hay bucket export. `storage:initialize` chỉ dành cho MinIO local.

## Kiểm tra

```sh
docker compose exec -T --user www-data php php tools/category-hierarchy-smoke.php
docker compose exec -T --user www-data php php tools/storefront-media-smoke.php
```

Các fixture DB của kiểm tra được rollback; file ảnh probe được xóa sau khi chạy. Dữ liệu thật không được tự sắp xếp lại.

Kiểm tra upload phải chạy bằng user PHP `www-data`, tránh tạo thư mục `storage/app/private/livewire-tmp` thuộc root với quyền 700. Nếu thư mục này đã do root tạo, cần sửa owner về `www-data:www-data`; không cần mở quyền 777.
