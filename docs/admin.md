# Quản trị catalog

Chủ shop bắt đầu từ [hướng dẫn thao tác quản trị](admin-usability.md): xử lý đơn, chốt phí giao, nhập/xuất kho, hoàn thiện sản phẩm và tải báo cáo.

## Khi admin báo lỗi cache hoặc 504 trên Docker dev

PHP web và CLI mặc định chạy bằng `www-data` để cùng sở hữu Blade cache. Cài Composer/assets cần `--user root`, sau đó trả quyền `storage` và `bootstrap/cache` cho `www-data` như `make install`. Không chạy `view:cache` hoặc smoke render bằng root vì có thể tạo file cache mà PHP web không sửa được timestamp.

Nếu log có `touch(): Utime failed: Operation not permitted`, khôi phục cache local bằng:

```sh
docker compose exec -T --user root php sh -c 'chown -R www-data:www-data storage/framework/views bootstrap/cache'
docker compose exec -T php php artisan view:clear
docker compose restart php
docker compose restart nginx
docker compose exec -T php php tools/admin-page-smoke.php
```

Script biên dịch Blade bằng CLI rồi kiểm tra trang đích của /admin qua Nginx/PHP-FPM. Với admin chưa đăng ký MFA, script kiểm tra trang thiết lập và việc chặn các URL riêng tư. Session thử được dọn sau khi chạy. Chỉ chạy local. Không dùng `migrate:fresh` hoặc xóa dữ liệu để sửa lỗi cache giao diện.

## Đăng nhập quản trị với Authenticator

1. Mở [trang quản trị local](http://localhost:8080/admin), đăng nhập bằng email và mật khẩu của bạn. Lần đầu, chọn thiết lập ứng dụng Authenticator và dùng điện thoại quét mã QR.
2. Nhập mã 6 số đang hiện trong ứng dụng, lưu recovery codes ở nơi riêng tư rồi tiếp tục vào trang quản trị.
3. Khi đăng nhập lại bằng mật khẩu, nhập mã mới từ Authenticator. Nếu mất điện thoại, chọn dùng recovery code. Mỗi mã khôi phục chỉ dùng một lần. Để chuyển sang điện thoại mới, mở Hồ sơ và xác nhận tắt Authenticator bằng mật khẩu kèm OTP hoặc một recovery code chưa dùng. Thiết lập ngay trên máy mới và lưu bộ mã mới trước khi đăng xuất.

Tài khoản dev ban đầu là ADMIN_EMAIL/ADMIN_PASSWORD trong backend/.env; nếu đã đổi mật khẩu ở giao diện thì dùng mật khẩu mới. Staff đọc catalog, vận hành đơn/kho, duyệt review và nhận/xử lý tư vấn của mình; admin quản lý coupon, phân công tư vấn, giảm tay/adjust kho. Horizon và audit vẫn chỉ admin. Xem [hướng dẫn thao tác](admin-usability.md), [đơn hàng](orders.md) và [coupon/review/tư vấn](promotions.md).

## Các màn hình

| Menu | Chức năng |
|---|---|
| Coupon / lượt coupon | Admin quản lý, counter/usage chỉ đọc; staff nhập mã trong đơn customer |
| Đánh giá | Staff/admin duyệt/ẩn/phản hồi; không sửa nội dung/sao thay khách |
| Tư vấn giai đoạn 4 | Staff nhận mới/xử lý của mình, admin phân công/mở lại, detail tự audit |
| Cảnh báo kho | Staff/admin xem SKU tồn thấp, lô sắp/đã hết hạn; không giá vốn |
| Cài đặt | Admin lưu ngưỡng kho/hạn có audit, không chỉnh secrets hoặc bật coupon/điểm |
| Nhập sản phẩm CSV | Admin xem trước, nhập nhóm hợp lệ tạo mới, tải lỗi; xem catalog.md |
| Đơn hàng | Tạo nội bộ, xem liên hệ/lịch sử, xác nhận FEFO, đóng/giao/hủy/nhận hoàn, in phiếu; admin điều chỉnh new |
| Thương hiệu | Thêm/sửa tên, slug, logo, quốc gia, trạng thái |
| Danh mục sản phẩm | Thêm/sửa danh mục cha, thứ tự; chặn cây danh mục tạo vòng lặp |
| Sản phẩm | Thêm/sửa nội dung, thương hiệu, danh mục, loại da, thuộc tính |
| Phiên bản / SKU trong trang sửa sản phẩm | Giá VND, giá so sánh, giá vốn, thuộc tính phiên bản, trạng thái |
| Ảnh sản phẩm trong trang sửa sản phẩm | Upload ảnh riêng tư lên S3/MinIO, gắn SKU thuộc cùng sản phẩm, thứ tự ảnh, gỡ liên kết ảnh |
| Lô hàng | Nhập lô mới, sửa thông tin lô, thực hiện nhập/xuất/hoàn/hỏng/điều chỉnh |
| Lịch sử kho | Xem nhật ký, người thực hiện, lọc loại thay đổi; không sửa/xóa |
| Yêu cầu tư vấn | Xem thông tin khách, phân công admin/staff đang hoạt động, đổi trạng thái, ghi chú nội bộ |
| Banner | Upload ảnh desktop/mobile, chọn từng danh mục hoặc vị trí, URL đích, bật/tắt thủ công; tự thay banner cũ cùng vị trí. Xem [hướng dẫn banner](banner-management.md). |
| Bài viết | Tiêu đề, slug, nội dung văn bản, ảnh, tác giả, trạng thái và ngày xuất bản |
| Nhật ký quản trị | Xem thao tác tạo/sửa và gỡ ảnh, các trường thay đổi; không sửa/xóa |
| Tài khoản quản trị | Admin tạo/sửa staff hoặc admin, khóa/mở, cần mật khẩu hiện tại; chặn hạ/khóa admin cuối cùng |
| Hồ sơ trong menu tài khoản | Đổi mật khẩu của chính mình, cần mật khẩu hiện tại; tên/email chỉ đọc, không sửa role |

## Thao tác lần đầu

1. Tạo thương hiệu và danh mục. Slug tự gợi ý khi rời ô tên nếu ô slug đang trống, vẫn có thể sửa trước khi lưu.
2. Chọn **Sản phẩm → Thêm sản phẩm**. Nhập thông tin và phần **Phiên bản đầu tiên**: SKU duy nhất, tên phiên bản, giá bán. Một sản phẩm đơn giản dùng một SKU “Mặc định”.
3. Sau khi lưu, trang chuyển đến sửa sản phẩm. Thêm các phiên bản khác trong **Phiên bản / SKU** và ảnh trong **Ảnh sản phẩm**. Thứ tự nhỏ hơn xuất hiện trước.
4. Chọn **Lô hàng → Nhập lô mới**, chọn SKU, mã lô, số lượng ban đầu và hạn dùng. Sau đó dùng **Nhập / xuất** để đổi số lượng. Nhập/hoàn là số dương; xuất/hỏng là số âm; điều chỉnh là phần tăng/giảm, không phải số tồn cuối.
5. Yêu cầu tư vấn sẽ xuất hiện khi API nhận form được bổ sung. Admin chỉ sửa trạng thái, người phụ trách, ghi chú; không sửa nội dung khách đã gửi. Đã giải quyết/đã đóng tự đặt handled_at; mở lại xóa handled_at.

## Quyết định triển khai

- 11 Eloquent models mới có quan hệ và casts đúng schema; User bổ sung quan hệ. UUID được sinh bằng HasUuids trong Eloquent, SQL trực tiếp vẫn có default PostgreSQL.
- Dùng form/table và Livewire đi kèm Filament 5. Không thêm package phân quyền, Excel, PDF hay test; dependency bắc cầu theo stack mới trong composer.lock.
- Màn hình đơn giản dùng modal tạo/sửa; sản phẩm dùng trang riêng với hai relation managers để quản lý SKU và ảnh.
- Không có thao tác xóa cứng sản phẩm, SKU, thương hiệu, danh mục hoặc nội dung; tắt trạng thái hoạt động/xuất bản. Lịch sử kho, nhật ký quản trị chỉ đọc. Có thể gỡ bản ghi ảnh khỏi sản phẩm.
- InventoryService khóa lô bằng SELECT FOR UPDATE, kiểm tra số lượng, cập nhật tồn và ghi movement trong cùng transaction. Số lượng lô không được mass assign và không có ô sửa tồn trực tiếp. Với dữ liệu kho cũ nhập bằng SQL, cần đối soát số lượng và lịch sử trước khi sử dụng.
- Các thao tác ghi của Filament dùng transaction. Observer ghi audit cho thao tác của admin, chỉ lấy danh sách trường cho phép; loại tên khách, email, số điện thoại, nội dung tư vấn, token và mật khẩu. Nhật ký chỉ ghi giá trị mới của các trường thay đổi.
- Ảnh JPG/PNG/WebP/GIF/AVIF tối đa 5 MB, tên do hệ thống sinh. Livewire upload tạm qua Laravel vào disk local rồi lưu ảnh lên S3. Bucket vẫn riêng tư. /admin/media kiểm tra admin đang hoạt động và stream ảnh qua Laravel, dùng được cả MinIO trong Docker và R2. Không cần public bucket hay signed URL chứa hostname nội bộ.
- Gỡ/thay ảnh không xóa object S3 ngay: tránh mất ảnh khi transaction bị rollback hoặc object còn được tham chiếu. Cần bổ sung job dọn object không còn được dùng sau này.
- Bài viết hiện dùng văn bản thuần, website hiển thị bằng text; rich text cần quy trình xử lý an toàn riêng khi được bổ sung.
- Models quản lý timestamps; lịch sử không có updated_at. Danh mục được kiểm ở model và trigger DB hai cấp, có khóa để bảo vệ thay đổi cây đồng thời.

## Kiểm tra

Đợt chỉnh trải nghiệm admin không thêm migration; checkout/MFA/danh mục/banner có các migrations riêng cần áp dụng khi cập nhật dự án. Xem [DB hiện hành](database-complete.md). Dev bind mount source; production cần build lại image.

```sh
docker compose exec php php artisan route:list --path=admin
docker compose exec php php artisan view:cache
docker compose exec php php tools/admin-smoke.php
docker compose exec php php tools/database-smoke.php
docker compose exec php php tools/smoke.php
```

admin-smoke dùng Livewire test harness đã có trong dependency Filament, thao tác form/resource thật trong transaction và rollback, tự xóa object ảnh thử. Kiểm tra 10 danh sách resource, catalog/SKU/giá/casts/upload S3, kho atomic, tư vấn/audit/cây danh mục và quyền. `docker compose exec php php tools/foundation-smoke.php` kiểm tài khoản, quyền staff, giá vốn, PII, session bị khóa, admin cuối cùng và đổi mật khẩu; fixture tự tạo mật khẩu ngẫu nhiên, không phụ thuộc mật khẩu seeder hiện còn đúng hay không. Chỉ chạy các script này trên local.

DB và models đã bổ sung địa chỉ/giỏ hàng/đơn/coupon/wishlist/review/điểm thưởng theo phạm vi mới, xem [database](database-complete.md). Admin hiện quản lý đơn, coupon, review, tư vấn và có [Dashboard/báo cáo CSV](reports.md). Điểm thưởng mới có schema, tính năng chưa bật. Đã có API checkout, nhận tư vấn và website Next.js đọc/ghi dữ liệu thật; xem [tích hợp FE–BE](fe-be-integration.md). API công khai chỉ trả trường cần cho khách, không trả cost_price, import_price, ghi chú nội bộ hay audit log.

Tham khảo API Filament 5: [Resources](https://filamentphp.com/docs/5.x/resources/overview), [File upload](https://filamentphp.com/docs/5.x/forms/file-upload).
