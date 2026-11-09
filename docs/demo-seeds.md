# Dữ liệu demo JSON + PHP

Bộ dữ liệu hư cấu để duyệt website và admin. Đã seed vào PostgreSQL/MinIO local; không có payment, Zalo, điểm thưởng, OAuth hoặc Meilisearch. Seed demo tách khỏi `DatabaseSeeder` cài đặt; `make install`/`make seed` không tự đưa hàng demo vào shop.

## File và cách chạy

- Dữ liệu có thể chỉnh: `backend/database/seeders/Demo/data/*.json`.
- Code ghi DB theo service: `backend/database/seeders/Demo/*Seeder.php`.
- Ảnh JPEG nguồn: `backend/database/seeders/Demo/assets/`.
- Cấu hình mật khẩu: `backend/config/demo.php`.
- Kiểm tra: `backend/tools/demo-seed-check.php`.

Không cần Node/Excel để chạy seed. Ảnh được cắt/chuyển JPEG từ bộ minh họa có sẵn, không tải ảnh hoặc gửi email ra bên ngoài. Bộ JSON độc lập với fixture preview Next.js; website ở `STOREFRONT_MODE=live` đọc DB thật.

```powershell
docker compose up -d
# Sau khi cài dự án và khởi tạo bucket MinIO theo README:
docker compose exec -T php php artisan db:seed --class='Database\Seeders\Demo\DemoDatabaseSeeder' --force
docker compose exec -T php php tools/demo-seed-check.php
docker compose exec -T php php tools/demo-http-check.php
```

Nếu có GNU Make: `make seed-demo`. Chỉ chạy trên `APP_ENV=local`, S3 endpoint nội bộ `minio`. Guard vẫn từ chối production kể cả truyền `--force`.

Tài khoản admin hiện có giữ nguyên. Staff/customer demo dùng `DEMO_SEED_PASSWORD` (ít nhất 12 ký tự); khi biến trống/chưa đặt thì dùng `ADMIN_PASSWORD` local. Không có mật khẩu ghi cố định trong PHP/JSON. Nếu đổi env_file Docker cần recreate PHP để nạp biến. Chạy seed lần nữa không đổi mật khẩu tài khoản đã tạo.

| Vai trò | Email | Mục đích |
|---|---|---|
| Admin | `ADMIN_EMAIL` hiện có | Mọi trang admin; password hiện có |
| Staff hoạt động | `demo.staff01@example.test`, `demo.staff02@example.test` | Quyền nhân viên, đơn/kho/tư vấn |
| Staff bị khóa | `demo.staff03@example.test` | Kiểm tra từ chối truy cập |
| Khách chính | `demo.customer01@example.test` | Hồ sơ, 2 địa chỉ, giỏ, wishlist 15 sản phẩm và đơn của chính khách |
| Khách có giỏ lỗi | `demo.customer02@example.test`, `demo.customer03@example.test` | Dòng vượt tồn/SKU không còn bán |
| Khách khác | `demo.customer04@example.test` → `demo.customer20@example.test` | Nhiều lịch sử mua; khách 18–20 chưa có đơn |

Mở customer bằng browser/profile khác với admin. Không seed secret MFA hoặc tắt kiểm tra MFA hiện có. Staff/admin phải [đăng ký Authenticator](admin.md#đăng-nhập-quản-trị-với-authenticator) khi đăng nhập lần đầu.

## Số lượng và tình huống

| Nhóm | Số lượng |
|---|---:|
| Staff/customer | 3 / 20 |
| Địa chỉ | 30, mỗi khách đúng 1 mặc định |
| Thương hiệu / danh mục | 8 / 12, có cây cha–con và mục ngừng bán |
| Sản phẩm / SKU | 36 / 90; 33 sản phẩm đủ điều kiện xuất hiện trên web |
| Bản ghi ảnh | 100; có ảnh chung, ảnh SKU, gallery và sản phẩm thiếu ảnh |
| Lô kho | 120; có tồn cao/thấp, hết tồn, hết hạn, gần hết hạn |
| Banner / bài viết | 4 / 15; 12 bài công khai, 2 nháp, 1 hẹn lịch |
| Coupon | 8, có hết hạn/chưa bắt đầu/tắt/hết lượt và giới hạn mỗi khách |
| Đơn | 60 đơn thường + 1 đơn mua lô kiểm tra FEFO |
| Chi tiết / lịch sử trạng thái / biến động kho | 142 / 203 / 314 |
| Review | 24: 18 đã duyệt, 6 chờ duyệt; có phản hồi của shop |
| Tư vấn | 20: mỗi trạng thái 5 yêu cầu, có phân công staff |
| Giỏ / lượt wishlist | 10 (8 customer + 2 guest) / 50 |

Các đơn thường gồm 12 mới, 8 confirmed, 6 packing, 6 shipping, 20 delivered, 5 cancelled, 3 returned. Đơn FEFO thêm 1 confirmed, mua 42 món từ 2 lô của một SKU để nhìn thấy cách admin phân lô và website gộp dòng. Tổng 61 đơn, trong đó 20 guest và 41 customer; 8 đơn mới chưa chốt phí giao.

Đơn/histories trải khoảng 90 ngày. Ngày gốc được lưu ở audit `demo.seed.anchor`; chạy lại không đẩy lịch sử sang ngày mới. Các coupon hoạt động đủ dài để xác nhận đơn lịch sử. `DEMO-LIMIT` có đúng 3 lượt đã tiêu, `DEMO-ONE` có một khách đã dùng hết lượt cá nhân; `DEMO10`, `DEMO30K` còn dùng được với khách phù hợp. Có 16 lượt coupon đã tiêu qua service.

Đơn được tính tiền bằng `OrderService`, chuyển trạng thái bằng `OrderStatusService`, trừ/hoàn kho qua `InventoryService`, review được gửi bằng controller kiểm tra mua hàng rồi duyệt qua `ReviewService`. Giỏ cố ý có dòng vượt tồn/ngừng bán như trường hợp giỏ hợp lệ trước đó bị thay đổi tồn. Không seed tổng tiền, tồn hoặc lượt coupon bằng con số rời rạc.

## Chạy lại và chỉnh JSON

Seed chỉ tạo dữ liệu chưa có. Registry dùng audit `demo.seed.created` + scope `mya-demo-v1:*`; không thêm bảng nghiệp vụ. Prefix `demo-*`, SKU `DEMO-*`, email `example.test` giúp phân biệt. Nếu trùng khóa tự nhiên với record không thuộc registry, seed báo lỗi và rollback toàn bộ DB, không nhận record đó làm demo.

Chạy lại không thêm đơn, không trừ kho thêm, không tạo lại wishlist đã bỏ, không reset mật khẩu và không ghi đè sửa đổi trong admin. Record demo bị xóa thủ công sẽ làm seed dừng thay vì tự tái chạy giao dịch kho/đơn. Muốn sửa dữ liệu đã tạo, chỉnh trong admin; chỉnh JSON chỉ áp dụng cho lần tạo mới hoặc thêm key mới. Không đổi key/SKU của các record có lịch sử.

Toàn bộ phần DB nằm trong transaction và khóa chống hai lượt seed chạy đồng thời. Upload S3 không rollback cùng DB; nếu DB lỗi, ảnh demo dưới prefix `*/demo-v1/` có thể còn lại và được dùng lại lần sau. Tên asset có hash nội dung, không ghi đè object khác. Cài đặt cửa hàng chỉ được khởi tạo khi thiếu, giữ ngưỡng đã có.

```powershell
# Chạy lại seed và so hash dữ liệu trước/sau; dùng khi chưa sửa bộ demo trong admin:
docker compose exec -T php php tools/demo-seed-check.php --repeat
```

Script kiểm tra bộ mặc định: counts, tiền đơn, lịch sử trạng thái, sổ kho, FEFO 2 lô, lượt coupon, quyền review, catalog live và quyền guest. Nếu bạn chủ động sửa/xóa dữ liệu demo, các assert số lượng mặc định có thể không còn đúng.

## Guest, job và những trang cần thao tác thực

Hai giỏ guest và 20 đơn guest có cookie quyền riêng. Không mở quyền đọc đơn guest cho mọi browser. Token ngẫu nhiên được mã hóa trong `backend/storage/app/private/demo/`, được Git bỏ qua. Nếu cần mở fixture guest trên browser local:

```powershell
docker compose exec -T php php tools/demo-guest-cookie.php 1
# Hoặc guest 2
```

Lệnh này chỉ khi gọi mới in credential cookie và URL đơn. Dùng browser guest riêng, mở shop tạo cookie trước, rồi sửa giá trị `mya_guest` trong DevTools → Application → Cookies của localhost: Path `/`, HttpOnly, SameSite Lax. Reload `/gio-hang` hoặc URL đơn được in. Không gửi/commit output credential. Quyền đơn hết hạn 30 ngày; cần giữ folder token riêng cùng DB nếu backup bộ demo.

Đặt hàng mới, hợp nhất giỏ guest khi login, đổi/quên mật khẩu, form tư vấn, gửi review và export CSV vẫn phải thao tác để xem phản hồi thực. Seed giúp có sẵn đầu vào; không giả lập thành công các request đó. Có thể vào **Báo cáo & xuất CSV**, yêu cầu export rồi xem job thật trong Horizon và file private trong MinIO. Không seed bảng nội bộ Horizon; lịch sử job chỉ có sau khi job thực chạy. Mail local ghi log, không gửi đến địa chỉ email hư cấu.

Trang giới thiệu/chính sách dùng nội dung hiện có trong code, không được thay bằng seed. Chính sách và catalog demo cần thay bằng nội dung thật trước khi public website.

## Dựng lại bộ nguồn (tùy chọn)

`tools/generate-demo-fixtures.cjs` dùng sharp đã có trong dependency frontend để dựng JSON/JPEG. Các file kết quả đã có sẵn; không cần chạy công cụ này khi seed. Chạy lại generator sẽ **ghi đè JSON/asset đã chỉnh**, nên chỉ dùng khi chủ động muốn khôi phục bộ fixture mặc định:

```powershell
node tools/generate-demo-fixtures.cjs
```
