# Ảnh đại diện danh mục

11 ảnh vuông riêng cho 5 danh mục cha và 6 danh mục con đang hiển thị. Đây là ảnh đại diện trong các ô danh mục ở trang chủ/trang danh mục cha; banner được quản lý riêng. Danh mục Eyeliner ngừng bán đang tắt được giữ nguyên.

Ảnh được tạo bằng **built-in image_gen**, minh họa sản phẩm không thương hiệu, không chữ, nền hồng xám sáng. Không phải ảnh của SKU thật. Ảnh nguồn cuối lưu trong `assets/`; toàn bộ prompt nằm trong `prompts.json`; `images.json` gán ảnh và mô tả cho từng slug danh mục.

## Chạy local

```sh
docker compose exec -T --user www-data php php artisan db:seed --class=CategoryImageSeeder --force
docker compose exec -T --user www-data php php tools/category-image-check.php
```

Seeder chỉ chạy với `APP_ENV=local` và endpoint MinIO. Dùng dịch vụ tối ưu ảnh hiện có, tải lên `categories/category-images-v1/`, cập nhật `image_path` và `image_alt`, ghi audit. Không tạo danh mục mới, không đổi banner hoặc trạng thái hiển thị. Không được gọi tự động bởi DatabaseSeeder.

Chạy lại không ghi đè ảnh đã có. Nếu admin thay ảnh hoặc chủ động gỡ ảnh sau lần seed đầu, seeder cũng giữ nguyên thao tác đó nhờ audit registry.

Để thay ảnh: **Danh mục sản phẩm → danh mục cha/con → Sửa → Ảnh đại diện danh mục**. Khuyến nghị ảnh vuông khoảng 800 × 800 px, tối đa 5 MB. Website tiếp tục dùng API và component ảnh hiện có, không hardcode ảnh trong frontend.
