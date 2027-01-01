# Dữ liệu khởi tạo local

Seeder hiện chỉ nạp admin và cây danh mục đang sử dụng. Bộ fixture demo cũ cho sản phẩm, khách hàng, nhân viên, tồn kho, đơn hàng, đánh giá, coupon, banner và bài viết đã được gỡ khỏi seeder theo yêu cầu reset. Các dữ liệu local được tạo riêng sau đó không nằm trong seeder mặc định và không tự được chuyển sang môi trường khác khi push/merge mã nguồn.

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

Các công cụ kiểm tra bộ fixture demo cũ (`demo-seed-check.php`, `demo-http-check.php`, `demo-guest-cookie.php`) đã xóa ngày 27/12/2026 vì bộ fixture không còn. Xem lại trong lịch sử Git nếu cần.

## Khách hàng và địa chỉ dùng thử local — 20/11/2026

Theo yêu cầu riêng của chủ dự án, đã tạo hai tài khoản khách hoạt động và bốn địa chỉ giả:

| Tài khoản | Email thử | Địa chỉ | Mặc định ban đầu |
|---|---|---|---|
| Minh Anh | `minhanh@example.test` | Nhà, Văn phòng, Người thân | Nhà |
| Hoàng Nam | `hoangnam@example.test` | Nhà | Nhà |

- Tạo qua `CustomerAccountService::register`, cập nhật hồ sơ qua `updateProfile`; địa chỉ được kiểm tra theo rules của `SaveCustomerAddressRequest` rồi lưu qua `CustomerAddressService`. Tỉnh lấy từ danh sách của frontend; phường/xã vẫn là trường văn bản theo giao diện hiện hành, chưa có kiểm tra quan hệ tỉnh–phường bằng danh mục địa giới ở server.
- Hai tài khoản có mật khẩu riêng, lưu ngoài Git tại `.local-backups/customer-demo-20261120/credentials.json`; không chép mật khẩu vào tài liệu, log hoặc PR. Manifest ID bản ghi vừa tạo được giữ tại `backend/storage/app/customer-demo-20261120/created-records.json` trong storage local đang được mount.
- Email `.test`, tên, điện thoại và địa chỉ là dữ liệu giả, không dùng giao hàng hay liên lạc. Các dòng địa chỉ ghi rõ “không giao hàng”. Không ghi đè tài khoản có email trùng hoặc đổi mật khẩu/role của tài khoản cũ.
- Xác minh sẵn bằng chữ ký và `CustomerAccountService::verifyEmail` dành riêng local, có audit; thông báo xác minh được chặn trong tiến trình tạo fixture, không gửi email hay tạo job gửi thư. Điều này không nghiệm thu việc gửi/nhận email thật và không thay đổi cấu hình xác minh của ứng dụng.
- Mỗi khách có đúng một địa chỉ mặc định. Checkout hiện đánh dấu địa chỉ mặc định trong bộ chọn **Điền từ địa chỉ đã lưu**; người dùng vẫn phải chọn một địa chỉ để điền form, chưa tự điền khi mở trang.
- Chưa tạo đơn, dùng coupon, thêm yêu thích hoặc đánh giá trong đợt này. Món được thêm tạm vào giỏ của khách mới để kiểm chọn địa chỉ checkout được xóa sau bài kiểm. Bộ mã giảm giá local được ghi riêng trong [Khuyến mãi](promotions.md).
- Không có migration hoặc thay đổi mã ứng dụng. Hoàn tác tài liệu không xóa tài khoản; nếu cần dọn dữ liệu, đối chiếu đúng ID trong manifest và các dữ liệu phát sinh trước khi thao tác. Không reset DB hoặc chạy lại bộ seed cũ.

Kiểm chứng local ngày 20/11/2026: Chrome headless ở 1440 × 900 và 390 × 844 đạt 45/45 phép kiểm đăng nhập, danh sách địa chỉ, đổi mặc định và giữ sau tải lại, focus khi mở/hủy form, điền checkout và quay về checkout sau đăng nhập. Sáu thao tác sửa/xóa/đặt mặc định địa chỉ khách khác bị từ chối 404 theo cả hai chiều; danh sách chỉ trả địa chỉ của chính khách. Bốn phép kiểm bổ sung xác nhận hồ sơ khách chính hiển thị đúng tên, email, điện thoại mà không lưu chỉnh sửa. Không gặp lỗi JavaScript dạng `pageerror`, 429 hoặc 5xx trong bài kiểm. Audit DB đạt 14/14 nhóm; đối chiếu cuối giữ nguyên 24 sản phẩm, tồn 480, một đơn cũ, không lượt coupon và không món còn lại trong giỏ của hai khách. Không chạy lại lint/build/CI vì chỉ thay đổi dữ liệu local và tài liệu. Chưa kiểm Safari iOS, gửi/nhận email thật, đặt đơn hoặc sử dụng coupon end-to-end trong đợt này.
