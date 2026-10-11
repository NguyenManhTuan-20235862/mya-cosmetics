# Tiến độ xây trang quản trị Mya Cosmetics

Cập nhật 11/10/2026. Thực hiện theo [admin-plan.md](admin-plan.md), giữ 6 quyết định đã chốt. Dự án đang trên nhánh `upgrade/admin-foundation`; baseline trước nâng là `9bf6dfe`.

## Giai đoạn 1 — nền tối thiểu

Đã hoàn thành. Stack: Laravel **13.35.0**, Filament **5.10.1**, Livewire **4.4.7**, PHP **8.3.35**, Composer **2.10.3**. Có lockfile, Docker tag cố định; không cài Shield/Spatie Permission, Excel, PDF hoặc package test riêng.

- Nâng lần lượt Laravel 11→12→13, Filament 3→4→5; chuyển form sang Schema, Get/Set và Section mới, action vào Filament Actions, sửa state/mount action trong harness.
- Native Policy/Gate: admin đầy đủ theo resource; staff chỉ đọc danh sách catalog/kho hiện có ở nền. Staff không tạo/sửa/gỡ catalog, điều chỉnh kho, quản lý tài khoản/nội dung/tư vấn/audit hoặc truy cập Horizon.
- `isAdmin()` vẫn chỉ admin hoạt động. `canAccessPanel()` mở staff riêng; middleware kiểm lại tài khoản ở mỗi request và Livewire update, response quản trị no-store.
- Menu **Hệ thống → Tài khoản quản trị**: tạo/sửa/khóa staff/admin qua AccountService trong transaction; cần mật khẩu hiện tại, chặn khóa/hạ admin cuối cùng; thu hồi token khi đổi quyền/password hoặc khóa.
- Menu tài khoản **Hồ sơ**: staff/admin đổi mật khẩu mình, cần mật khẩu cũ, tên/email chỉ đọc; đi qua cùng AccountService. Mật khẩu tối thiểu 12 ký tự, giới hạn phù hợp bcrypt, không lưu plaintext/audit password.
- AuditService và observer ghi admin/staff, lọc secrets/PII; thao tác tài khoản không ghi hai log trùng. Danh sách tư vấn che liên hệ; mở chi tiết có quyền tự ghi log, không hỏi lý do/TTL và không log lặp khi hydrate.
- Giá vốn/giá nhập chỉ admin; staff query lô không lấy import_price, serialization SKU/lô bỏ cost/import_price, không chỉ giấu nhãn.
- Tiếng Việt cho panel/auth/validation; DB thời gian UTC, hiển thị Asia/Ho_Chi_Minh.

### Kiểm tra đã chạy

| Kiểm tra | Kết quả |
|---|---|
| Baseline Git/env secrets, dump PostgreSQL custom đọc được | PASS; dump ở `.local-backups/pre-foundation-20261011.dump`, không Git/Docker build |
| Laravel 12 và Laravel 13: PHP extensions/DB/Redis/S3/Horizon policy | PASS |
| Resource/action sau Filament 4 và Filament 5 | PASS; cả tạo/sửa sản phẩm/SKU/upload thực/kho/tư vấn, rollback dữ liệu và xóa ảnh thử |
| Nhân viên/quyền: tạo qua form, chống ghi từ staff/URL trực tiếp, loại giá vốn | PASS |
| Audit/PII, last-admin, token/session và đổi password | PASS; lỗi chặn admin cuối cùng hiển thị đúng trên form; fixture rollback, không tạo tài khoản mẫu lưu lâu dài |
| Composer lockfile và audit lúc cập nhật dependency | Hợp lệ; không advisory Composer được báo khi cập nhật. Còn warning metadata license chưa khai báo |
| HTTP API health / admin login / Next.js / MinIO console | 200; health DB/Redis ok, login tiếng Việt |
| Horizon không đăng nhập / worker | 403 / worker chạy bằng image mới |
| Build PHP production, chưa deploy | PASS với toàn bộ source cuối cùng, gồm helper hiển thị lỗi form |

Lệnh chạy lại trên **local**:

```sh
docker compose exec php php tools/smoke.php
docker compose exec php php tools/admin-smoke.php
docker compose exec php php tools/foundation-smoke.php
docker compose exec php php artisan migrate:status
docker compose exec php php artisan horizon:status
```

Không cần chạy migrate để nâng nền; cả 10 migration cũ đã Ran. Không sửa migration lịch sử, không thêm bảng/cột; DB vẫn 28 bảng và 1 view. Script kiểm thử dùng transaction/rollback; ID sequence có thể có khoảng trống, đây không phải mất dữ liệu. Đăng nhập lại nếu session cũ bị vô hiệu sau nâng.

### Dùng phần mới

Mở [admin](http://localhost:8080/admin), đăng nhập admin hiện có; tạo staff ở **Tài khoản quản trị** bằng mật khẩu do bạn chọn. Không có mật khẩu staff mặc định. `ADMIN_PASSWORD` trong env chỉ dùng khởi tạo; đổi mật khẩu UI không tự ghi lại env và seeder không ghi đè.

Staff hiện đọc catalog/kho; thao tác vận hành đơn/kho theo đơn thêm ở giai đoạn 2, tư vấn/review ở giai đoạn 4. Không hiểu quyền vào panel là toàn quyền, hoặc coi bảng orders đã có là chức năng xử lý đơn đã xong.

## Phần tiếp theo

| Giai đoạn | Trạng thái |
|---|---|
| 2. Đơn hàng + kho theo đơn | Chưa làm: M1 kho, tạo nội bộ, FEFO confirmed, luồng trạng thái/hủy/hoàn, điều chỉnh new, badge/tab/thông báo/in phiếu; coupon/điểm tắt |
| 3. Hoàn thiện catalog/kho | Quyền đọc đã làm sớm; CSV, cảnh báo và Cài đặt MS chưa làm |
| 4. Coupon, review, tư vấn | Chưa làm phần bổ sung; tư vấn hiện có vẫn admin xử lý |
| 5. Điểm, Dashboard, báo cáo | Chưa làm; M2/điểm/tỷ lệ chưa bật |
| 6. Phụ trợ | Hoãn; M3/M4, OAuth, schema, retry UI theo nhu cầu |

Nền đã sẵn để bắt đầu OrderService/OrderStatusService; không viết checkout Next.js, payment hoặc Zalo trong bước này.
