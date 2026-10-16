# Banner minh họa theo danh mục

Bộ này có **11 banner khác nhau** cho 5 danh mục cha và 6 danh mục con đang hiển thị. Có 14 ảnh PNG: 11 bản desktop và 3 bản mobile riêng cho Son môi/Son lì/Son tint. Các danh mục còn lại dùng cùng ảnh cho desktop và mobile. Danh mục Eyeliner ngừng bán đang tắt, không bị bật hoặc thêm banner bởi bộ này.

Ảnh được tạo bằng công cụ **built-in image_gen**, là minh họa không thương hiệu, không có chữ quảng cáo, không đại diện cho một SKU thật. Nền trắng hồng xám, ánh sáng trung tính. Các bản desktop tập trung chủ thể ở vùng giữa để phù hợp khung banner ngang; frontend vẫn dùng crop responsive hiện có. Prompt được lưu trong `prompts.json`; ảnh cuối nằm trong `assets/`.

## Cấu trúc

- `banners.json`: gán từng slug danh mục vào ảnh, tên quản trị và mô tả ảnh.
- `assets/*.png`: ảnh nguồn cuối được giữ trong dự án; không phụ thuộc thư mục ảnh tạo trên máy.
- `../CategoryBannerSeeder.php`: kiểm tra dữ liệu, tối ưu ảnh bằng dịch vụ hiện có, upload vào `banners/category-banners-v1/` trên MinIO và tạo bản ghi banner.
- `../../../tools/category-banner-check.php`: kiểm tra các banner và ảnh đã lưu.

## Chạy trên Docker local

```sh
docker compose exec -T --user www-data php php artisan db:seed --class=CategoryBannerSeeder --force
docker compose exec -T --user www-data php php tools/category-banner-check.php
```

Seeder chỉ chạy khi `APP_ENV=local` và S3 endpoint là MinIO. Phải có đủ danh mục trong JSON và tài khoản admin đang hoạt động. Không cần mật khẩu để chạy seeder.

Chạy lại sẽ giữ nguyên banner đã tạo, kể cả khi admin sửa, thay ảnh hoặc chủ động tắt. Nếu một danh mục đã có banner khác đang bật, seeder cũng giữ nguyên banner đó. Registry tạo dữ liệu dùng audit log hiện có, không thêm bảng nghiệp vụ. Nếu bản ghi seed bị xóa hẳn, lần chạy sau có thể tạo lại.

Seeder không được gọi tự động từ DatabaseSeeder: chạy chủ động khi cần dữ liệu minh họa. Không thay đổi sản phẩm, trạng thái danh mục hoặc banner trang chủ.

## Sửa ảnh sau này

Vào **Danh mục sản phẩm → Quản lý banner** tại danh mục cần sửa, hoặc **Nội dung → Banner** và lọc danh mục. Các bản ghi có tên `[Minh họa] …`. Có thể thay ảnh, sửa mô tả hoặc bật/tắt bằng form hiện có. Các ảnh giữ cùng tông nhưng có bố cục/sản phẩm riêng cho từng danh mục.
