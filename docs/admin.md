# Hướng dẫn quản trị

Mở http://localhost:8080/admin. Tài khoản dev ban đầu là ADMIN_EMAIL/ADMIN_PASSWORD trong backend/.env; nếu đã đổi mật khẩu ở giao diện thì dùng mật khẩu mới. Staff đọc catalog, vận hành đơn/kho, duyệt review và nhận/xử lý tư vấn của mình; admin quản lý coupon, phân công tư vấn, giảm tay/adjust kho. Horizon và audit vẫn chỉ admin. Xem [website](frontend.md), [đơn hàng](orders.md) và [coupon/review/tư vấn](promotions.md).

Cập nhật 14/10/2026. Xem [mục lục docs](README.md). Các kết quả smoke phía dưới là ghi nhận lịch sử, không phải kiểm thử mới trong lần cập nhật này.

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
| Hồ sơ trong menu tài khoản | Đổi mật khẩu có xác nhận và bật MFA Authenticator tùy chọn; lưu recovery codes an toàn |

## Thao tác lần đầu

1. Tạo thương hiệu và danh mục. Slug tự gợi ý khi rời ô tên nếu ô slug đang trống, vẫn có thể sửa trước khi lưu.
2. Chọn **Sản phẩm → Thêm sản phẩm**. Nhập thông tin và phần **Phiên bản đầu tiên**: SKU duy nhất, tên phiên bản, giá bán. Một sản phẩm đơn giản dùng một SKU “Mặc định”.
3. Sau khi lưu, trang chuyển đến sửa sản phẩm. Thêm các phiên bản khác trong **Phiên bản / SKU** và ảnh trong **Ảnh sản phẩm**. Thứ tự nhỏ hơn xuất hiện trước.
4. Chọn **Lô hàng → Nhập lô mới**, chọn SKU, mã lô, số lượng ban đầu và hạn dùng. Sau đó dùng **Nhập / xuất** để đổi số lượng. Nhập/hoàn là số dương; xuất/hỏng là số âm; điều chỉnh là phần tăng/giảm, không phải số tồn cuối.
5. Form `/lien-he` của website lưu yêu cầu vào mục Tư vấn sau khi API nhận thành công. Admin chỉ sửa trạng thái, người phụ trách, ghi chú; không sửa nội dung khách đã gửi. Đã giải quyết/đã đóng tự đặt handled_at; mở lại xóa handled_at.

## Quyết định triển khai

- 11 Eloquent models mới có quan hệ và casts đúng schema; User bổ sung quan hệ. UUID được sinh bằng HasUuids trong Eloquent, SQL trực tiếp vẫn có default PostgreSQL.
- Dùng form/table và Livewire đi kèm Filament 5. Không thêm package phân quyền, Excel, PDF hay test; dependency bắc cầu theo stack mới trong composer.lock.
- Màn hình đơn giản dùng modal tạo/sửa; sản phẩm dùng trang riêng với hai relation managers để quản lý SKU và ảnh.
- Không có thao tác xóa cứng sản phẩm, SKU, thương hiệu, danh mục hoặc nội dung; tắt trạng thái hoạt động/xuất bản. Lịch sử kho, nhật ký quản trị chỉ đọc. Có thể gỡ bản ghi ảnh khỏi sản phẩm.
- InventoryService khóa lô bằng SELECT FOR UPDATE, kiểm tra số lượng, cập nhật tồn và ghi movement trong cùng transaction. Số lượng lô không được mass assign và không có ô sửa tồn trực tiếp. Với dữ liệu kho cũ nhập bằng SQL, cần đối soát số lượng và lịch sử trước khi sử dụng.
- Các thao tác ghi của Filament dùng transaction. Observer ghi audit cho thao tác của admin, chỉ lấy danh sách trường cho phép; loại tên khách, email, số điện thoại, nội dung tư vấn, token và mật khẩu. Nhật ký chỉ ghi giá trị mới của các trường thay đổi.
- Ảnh JPG/PNG/WebP/GIF/AVIF tối đa 5 MB, tên do hệ thống sinh. Livewire upload tạm qua Laravel vào disk local rồi lưu ảnh lên S3. Chỉ products/banners/posts được đọc công khai theo policy local; logo/review và CSV được bảo vệ. `/admin/media` kiểm quyền và stream ảnh qua Laravel. Ảnh tái mã hóa trước lưu; GIF thành PNG tĩnh, codec máy chủ không hỗ trợ bị từ chối. Xem [security](security.md).
- Gỡ/thay ảnh không xóa object S3 ngay: tránh mất ảnh khi transaction bị rollback hoặc object còn được tham chiếu. Cần bổ sung job dọn object không còn được dùng sau này.
- Bài viết hiện dùng văn bản thuần. Frontend hiện hiển thị nội dung bằng text; rich text cần quy trình làm sạch riêng nếu triển khai sau.
- Models quản lý timestamps; lịch sử không có updated_at. Kiểm tra chu trình danh mục áp dụng khi lưu bằng Eloquent; SQL trực tiếp hoặc thay đổi cây đồng thời vẫn cần được kiểm soát.

## Kiểm tra

Chạy `artisan migrate:status` để kiểm tra, và áp dụng migration còn thiếu theo hướng dẫn cài đặt; MFA có migration riêng. Dev đang bind mount source, nên các resource được nhận ngay; production phải build lại image.

```sh
docker compose exec php php artisan route:list --path=admin
docker compose exec php php artisan view:cache
docker compose exec php php tools/admin-smoke.php
docker compose exec php php tools/database-smoke.php
docker compose exec php php tools/smoke.php
```

admin-smoke dùng Livewire test harness đã có trong dependency Filament, thao tác form/resource thật trong transaction và rollback, tự xóa object ảnh thử. Kiểm tra 10 danh sách resource, catalog/SKU/giá/casts/upload S3, kho atomic, tư vấn/audit/cây danh mục và quyền. `docker compose exec php php tools/foundation-smoke.php` kiểm tài khoản, quyền staff, giá vốn, PII, session bị khóa, admin cuối cùng và đổi mật khẩu; fixture tự tạo mật khẩu ngẫu nhiên, không phụ thuộc mật khẩu seeder hiện còn đúng hay không. Chỉ chạy các script này trên local.

DB và models đã bổ sung địa chỉ/giỏ hàng/đơn/coupon/wishlist/review/điểm thưởng theo phạm vi mới, xem [database](database.md). Admin hiện quản lý đơn, coupon, review, tư vấn và có [Dashboard/báo cáo CSV](reports.md). Điểm thưởng mới có schema, tính năng chưa bật. Website Next.js đã có checkout, tài khoản, giỏ, review và form tư vấn dùng API thật. API public chỉ trả trường cần cho khách, không trả cost_price, import_price, ghi chú nội bộ hay audit log.

Tham khảo API Filament 5: [Resources](https://filamentphp.com/docs/5.x/resources/overview), [File upload](https://filamentphp.com/docs/5.x/forms/file-upload).
