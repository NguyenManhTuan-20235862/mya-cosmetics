# Dữ liệu khởi tạo local

Seeder hiện chỉ nạp admin và cây danh mục đang sử dụng. Bộ dữ liệu demo sản phẩm, khách hàng, nhân viên, tồn kho, đơn hàng, đánh giá, coupon, banner và bài viết đã được gỡ theo yêu cầu reset.

## Nạp dữ liệu ban đầu

```sh
docker compose exec -T php php artisan db:seed
```

- `DatabaseSeeder` tạo admin từ cấu hình `ADMIN_*` khi tài khoản chưa tồn tại. Chạy lại giữ mật khẩu và cấu hình 2FA của tài khoản đang có.
- `CategorySeeder` đọc `backend/database/seeders/data/categories.json`, nạp cha trước con và chỉ thêm slug còn thiếu. Các chỉnh sửa danh mục đã có được giữ.
- `CategoryImageSeeder` và `CategoryImages/` giữ fixture ảnh danh mục. Khi cần khôi phục ảnh sau khi tạo đủ danh mục, chạy riêng lệnh dưới đây. Ảnh đang có được giữ.

```sh
docker compose exec -T php php artisan db:seed --class=CategoryImageSeeder
```

Các seeder này chỉ chạy local. Tạo sản phẩm, khách hàng và dữ liệu kinh doanh mới qua giao diện quản trị hoặc luồng website. Lệnh `make seed-demo` đã được gỡ.

Kiểm tra seeder danh mục bằng `docker compose exec -T php php tools/category-seed-check.php`. Công cụ dùng bảng PostgreSQL tạm riêng, rollback sau kiểm tra.

Các công cụ `demo-seed-check.php`, `demo-http-check.php` và `demo-guest-cookie.php` còn được giữ như công cụ lịch sử nhưng sẽ dừng với thông báo bộ fixture cũ đã gỡ.
