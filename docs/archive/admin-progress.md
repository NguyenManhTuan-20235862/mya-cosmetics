# Tiến độ xây trang quản trị Mya Cosmetics

> **Tài liệu lịch sử — không dùng làm hướng dẫn hiện hành.** Nội dung và kết quả kiểm tra bên dưới thuộc mốc triển khai ghi trong tài liệu, không xác nhận trạng thái hiện tại. Xem [mục lục hiện hành](../README.md), [tích hợp FE–BE](../fe-be-integration.md) và [hướng dẫn quản trị](../admin-usability.md).

Cập nhật 12/10/2026. Thực hiện theo [admin-plan.md](admin-plan.md), giữ 6 quyết định đã chốt. Dự án đang trên nhánh `upgrade/admin-foundation`; baseline trước nâng là `9bf6dfe`, nền giai đoạn 1 lưu ở `b30cb5f`.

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

Quyền chỉ đọc ở trên là kết quả giai đoạn 1. Giai đoạn 2 đã mở vận hành đơn và nhập/xuất/hỏng kho cho staff; không mở giảm tay, adjust kho, audit, Horizon hoặc quản lý tài khoản. Tư vấn/review đến giai đoạn 4.

## Giai đoạn 2 — đơn hàng và kho theo đơn

Đã hoàn thành tại http://localhost:8080/admin/orders; xem [hướng dẫn sử dụng và giới hạn](../orders.md).

- OrderService tạo nội bộ, giữ snapshot, chống retry, sửa liên hệ new, admin preview/điều chỉnh new; kiểm revision để không ghi đè đơn người khác vừa sửa.
- OrderStatusService chuyển theo luồng, expectedStatus/row lock, FEFO confirmed, sale và hủy/hoàn cùng transaction; full return, hàng hỏng/hết hạn không bán lại.
- OrderResource có tab/badge new, lọc mã/vận đơn/SKU/ngày/guest, polling/toast, bulk confirmed/packing từng transaction. Chi tiết tự audit liên hệ, ảnh snapshot có quyền; phiếu HTML gộp dòng và có audit.
- M1 kho đã thêm operation_key unique/not-null và backfill legacy, không đổi tồn/delta cũ. DB vẫn 28 bảng/1 view, nay 11 migration. SQL schema và tài liệu DB đã cập nhật. Backup trước bước này ở `.local-backups/pre-orders-20261012.dump`.
- Staff nhập/xuất/hỏng kho, không adjust hoặc return/sale tự do; lô phát sinh khóa ngày/mã lô để bảo vệ lịch sử, action đối soát metadata làm khi hoàn thiện kho. Coupon/points vẫn OFF, chưa có checkout công khai hoặc payment/Zalo.
- Smoke đơn, resource cũ, nền quyền và audit DB thật đã PASS; build PHP production PASS. Migration up/down/reapply và constraints đã qua kiểm chứng DB tạm. Hai process xác nhận cùng tranh 5 hàng đã thực sự chờ lock đồng thời: một thành công, một bị từ chối, không oversell hoặc ghi dở dang; audit DB tạm 14 nhóm đều 0, DB tạm đã được xóa. Không để lại đơn mẫu trên DB thật.

## Giai đoạn 3 — catalog, cảnh báo và CSV

Đã triển khai Cài đặt (`/admin/shop-settings`), Cảnh báo kho (`/admin/stock-alerts`), Nhập CSV (`/admin/import-products`) và staff view sản phẩm/SKU/ảnh. Xem [hướng dẫn](../catalog.md).

- SettingsService whitelist ngưỡng 5/30 mặc định, audit before/after, cache invalidation sau commit. Migration MS thêm shop_settings, nay **29 bảng/1 view, 12 migration**; backup `.local-backups/pre-catalog-20261012.dump`.
- CatalogService dùng chung UI/CSV, product không thiếu SKU, khóa mã SKU có lịch sử và tắt product khi tắt SKU cuối. Catalog thêm giá/tồn/lọc/tìm SKU; lô có cảnh báo và bộ lọc HSD; media staff chỉ catalog.
- CSV UTF-8 2 MB/1000 dòng/200 nhóm, preview riêng tư, chỉ tạo mới, transaction từng nhóm, validate lại khi ghi, lỗi theo nhóm/download, audit counts, chống formula CSV; không package hoặc bảng imports mới.
- Smoke catalog mới, resource cũ và luồng đơn đều PASS; migration up/down/reapply và hai đơn tranh hàng trên DB tạm PASS, audit 14 nhóm đều 0 và DB tạm đã dọn. PHP production build PASS. Không viết checkout hoặc bật coupon/points.

## Giai đoạn 4 — coupon, đánh giá và tư vấn

Đã triển khai và bật coupon; hướng dẫn ở [promotions.md](../promotions.md). CouponResource/usage chỉ admin, staff nhập mã vào đơn customer. New chỉ quote, confirmed consume cùng transaction kho; quota/điều kiện đổi thì chặn, hủy sau confirmed không hoàn lượt. Guest không coupon; điểm vẫn OFF.

ReviewResource cho staff/admin duyệt/ẩn/phản hồi, giữ rating/content/buyer bất biến; ảnh có quyền, rating view hiện ở catalog. Không mở tạo review giả hoặc thưởng điểm. Tư vấn có scope staff của mình/chưa phân công, nhận có lock, detail auto PII audit, service kiểm trạng thái/người phụ trách; admin reassign/mở lại.

Smoke promotion/review/tư vấn, resource cũ và nền quyền đã PASS. Hai đơn tranh lượt coupon cuối trên DB tạm: một consume, một bị chặn; audit 14 nhóm đều 0, DB tạm đã dọn. Không migration/package mới, DB vẫn 29 bảng/1 view, 12 migration. Backup `.local-backups/pre-promotions-20261012.dump`.

## Giai đoạn 5 — Dashboard, báo cáo, CSV; tạm hoãn điểm

Đã làm Dashboard số đếm vận hành cho staff/admin và giá trị đơn đã giao theo ngày/10 SKU/số hoàn/coupon cho admin. CSV `/admin/reports` chạy qua Horizon: admin được xuất đơn/giá trị giao, liên hệ với mục đích+mật khẩu, kho, review, coupon, audit; staff chỉ xuất kho không giá nhập. File riêng tư, kiểm lại quyền khi tải, audit yêu cầu/tải và hết hạn 30 phút. [Hướng dẫn và giới hạn](../reports.md).

Smoke dữ liệu rollback và xóa file thử đã PASS: tài chính/FEFO/hoàn, staff DTO và UI, chống công thức CSV, reauth, chủ file và hết hạn. Không migration/package mới; vẫn 29 bảng/1 view, 12 migration. Theo yêu cầu, điểm thưởng không làm trong giai đoạn này và feature flag vẫn OFF.

## Phần tiếp theo

| Giai đoạn | Trạng thái |
|---|---|
| 2. Đơn hàng + kho theo đơn | Đã hoàn thành và kiểm chứng; coupon/điểm tắt |
| 3. Hoàn thiện catalog/kho | Đã triển khai và kiểm chứng; xem catalog.md |
| 4. Coupon, review, tư vấn | Đã triển khai và bật coupon; điểm tắt, export đến giai đoạn 5 |
| 5. Dashboard, báo cáo, xuất | Đã làm và kiểm chứng; điểm/M1 điểm/M2/tỷ lệ hoãn theo yêu cầu |
| 6. Phụ trợ | Hoãn; M3/M4, OAuth, schema, retry UI theo nhu cầu |

Tiếp theo là public checkout Next.js/API hoặc các phần phụ trợ theo nhu cầu. Điểm thưởng chỉ bắt đầu khi chốt chính sách tích/đổi điểm; hiện vẫn tắt.
