# Coupon, đánh giá và tư vấn — giai đoạn 4

Cập nhật hướng dẫn 14/10/2026. Coupon bật, điểm/thưởng review tắt. Customer đặt đơn, gửi review và form tư vấn qua API website; admin/staff xử lý theo quyền. Cấu trúc hiện hành: [database](database-complete.md); không coi số liệu giai đoạn 4 là tổng DB mới.

| Trang | URL | Quyền |
|---|---|---|
| Coupon | http://localhost:8080/admin/coupons | Admin tạo/sửa/ngừng |
| Lượt coupon | http://localhost:8080/admin/coupon-usages | Admin, chỉ đọc |
| Đánh giá | http://localhost:8080/admin/reviews | Staff/admin duyệt/ẩn/phản hồi |
| Tư vấn | http://localhost:8080/admin/contact-messages | Staff nhận/xử lý của mình; admin toàn bộ |

## Coupon trong đơn

1. Admin tạo mã ở Coupon: phần trăm (tối đa 100, 2 số lẻ) hoặc VND cố định nguyên, ngưỡng đơn/trần giảm, ngày bắt đầu/kết thúc tùy chọn, hạn mức tổng và từng tài khoản. Mã không phân biệt hoa thường, được chuẩn hóa chữ hoa; không nhập used_count.
2. Tạo đơn nội bộ, chọn **tài khoản customer hoạt động** rồi nhập mã. Guest không dùng coupon/điểm; staff nhập được mã vào đơn nhưng không quản lý cấu hình coupon. Không tự tạo tài khoản từ số điện thoại người nhận.
3. Đơn Mới chỉ kiểm điều kiện và tính giảm, **không giữ lượt hoặc trừ kho**. Không cộng giảm tay với coupon. Tiền giảm tính bằng số nguyên/basis points, làm tròn xuống VND, áp trần và không vượt tiền hàng.
4. Xác nhận khóa đơn → khóa coupon → kiểm lại khách/lượt/thời gian/ngưỡng/số giảm → usage/counter/kho/history/audit cùng transaction. Hết lượt, giảm thay đổi hoặc thiếu hàng thì rollback toàn bộ; đơn vẫn Mới, không tiêu lượt dở dang.
5. Mã không còn hợp lệ: staff hủy đơn Mới rồi tạo lại, hoặc admin dùng Điều chỉnh đơn mới để bỏ/đổi mã, xem tổng trước khi lưu. Giá SKU cũ vẫn snapshot; không tự đổi tổng đơn khi xác nhận.
6. Hủy Mới không hoàn lượt vì chưa tiêu. Hủy/hoàn **sau xác nhận giữ usage/used_count**, kể cả kho được hoàn. Mã đã có usage khóa điều kiện giá và hạn mức từng khách; chỉ ngừng hoặc tăng hạn mức tổng, không giảm/đặt lại counter/xóa usage.

Nếu tạm tắt cờ coupon để ngừng áp mới, đơn cũ có coupon vẫn đi qua kiểm/consume khi xác nhận; không tự bỏ coupon hoặc giảm đã báo. Khi điều chỉnh, thiếu field coupon không tự xóa lựa chọn cũ; bỏ mã cần thao tác rõ ràng. Điểm vẫn bị từ chối ở server.

Khi khách đặt trên website, mã giảm giá chỉ dùng được với tài khoản đã xác minh email (`SHOP_COUPONS_REQUIRE_VERIFIED_EMAIL`, mặc định bật); đơn nhân viên tạo trong admin không bị ảnh hưởng. Xem [Email](email.md).

## Đánh giá

Staff/admin xem nội dung, ảnh raster private, số sao và chứng cứ đơn/SKU. Chỉ sửa hiển thị/ẩn và phản hồi shop; không đổi rating/content/owner/đơn thay khách, không tạo/xóa đánh giá giả. Có bulk duyệt, mỗi review qua transaction riêng. Danh sách không có email/SĐT khách.

**Phản hồi trên website (18/10/2026):** `GET /api/v1/products/{slug}/reviews` trả thêm `admin_reply: string | null` trong từng đánh giá đã duyệt. Đánh giá đang chờ hoặc bị ẩn không công khai cả nội dung lẫn phản hồi; DTO không thêm tên thật, email, ID khách/đơn hoặc đường dẫn ảnh private. Dữ liệu và metadata phân trang giữ nguyên.

Trang sản phẩm hiển thị phản hồi có nội dung dưới nhãn **Phản hồi từ shop**, trong cùng đánh giá của khách. Phản hồi rỗng/chỉ có khoảng trắng không tạo khối trống. Nội dung là văn bản được escape, giữ xuống dòng và tự ngắt chuỗi dài trên mobile. Sau khi lưu duyệt/ẩn/phản hồi, cache công khai được vô hiệu hóa sau commit theo observer hiện có; khách tải lại trang để xem thay đổi.

DB trigger hiện có yêu cầu review mới thuộc đúng buyer/product/order_item và đơn delivered. Admin resource không mở form tạo review. Đơn returned vẫn giữ review để kiểm duyệt, không tự xóa. View product_review_stats tính rating_count/rating_avg từ review đã duyệt, không đếm lặp do tách lô. Catalog đã hiển thị hai giá trị này; không có điểm thưởng review.

Endpoint ảnh theo review/index yêu cầu staff/admin hoạt động, đọc key `reviews/` từ disk `private_reviews`, chỉ trả MIME ảnh raster, response private/no-store. Không tìm lại ảnh trong bucket công khai nếu object bị thiếu. Không phát URL nội bộ MinIO hoặc credentials. Upload ảnh đánh giá/submit của khách làm cùng API website sau; resource chỉ đọc ảnh đã có. Export hàng loạt/báo cáo để giai đoạn 5.

## Tư vấn

- Tab **Chưa phân công / Của tôi / Chưa xử lý / Đã xong**. Staff chỉ thấy yêu cầu Mới chưa phân công hoặc yêu cầu mình phụ trách; người khác không nằm trong query. Danh sách che SĐT/email, không trả message/internal_note hoặc số liên hệ đầy đủ trong projection staff.
- Bấm **Nhận tư vấn** để nhận một yêu cầu mới; row lock đảm bảo chỉ một người nhận. Sau nhận thành Đang xử lý, phụ trách là actor phía server.
- Mở Sửa của yêu cầu mình: liên hệ/nội dung đầy đủ, tự ghi audit lần mở; không hỏi lý do/TTL, hydrate không log lặp. Tên/liên hệ/nội dung khách gửi chỉ đọc.
- Staff xử lý sang Đã giải quyết/Đã đóng và ghi chú của mình; không đổi phụ trách hoặc mở lại. Admin phân công/reassign/mở lại/xử lý toàn bộ; người được chọn mới phải staff/admin hoạt động. Đang xử lý cần phụ trách.
- Service kiểm expectedStatus + expectedAssignee, khóa record, ghi status/note/assignee/audit cùng transaction. Thay người/trạng thái trong lúc form mở thì từ chối lưu. Hoàn tất đặt handled_at; mở lại xóa mốc. Staff cũ mất quyền mở chi tiết sau reassign.
- Audit không ghi raw nội dung liên hệ/ghi chú. Không xóa/bulk phân công tùy ý. Chưa có form tư vấn public Next.js; không tạo yêu cầu giả từ admin.

## Kiểm chứng

**Kiểm tra phản hồi shop ngày 18/10/2026:** mã cũ tái hiện thiếu phản hồi ở cả API và component. Sau sửa, PHP syntax, `tools/storefront-smoke.php`, `tools/promotions-smoke.php`, `frontend/tools/check-api-client.mjs`, ESLint và TypeScript đều đạt. Đã thử phản hồi null/trống/xuống dòng/chứa HTML, cập nhật/ẩn đánh giá, DTO chỉ chứa field công khai, phân trang và lỗi/thử lại. Kiểm tra riêng bằng dữ liệu đã commit xác nhận approve/reply/edit/hide làm mới cache; đọc cache nóng không truy vấn DB.

Browser đã xác minh dữ liệu API thật hiển thị trên trang sản phẩm, bố cục desktop và mobile 375 px không tràn ngang khi phản hồi dài, phân trang bằng bàn phím; console không có lỗi/cảnh báo. Tất cả dùng container, PostgreSQL và Redis tạm riêng, không ghi DB/Redis/MinIO của shop. Môi trường và fixtures tạm đã dọn sau kiểm tra. Không chạy production build/CI trong lần này. Các kết quả và lệnh giai đoạn 4 phía dưới là thông tin lịch sử/hướng dẫn, không phải toàn bộ đã chạy lại ngày 18/10.

```powershell
docker compose exec php php tools/promotions-smoke.php
docker compose exec php php tools/admin-smoke.php
docker compose exec php php tools/foundation-smoke.php
docker compose exec php php tools/order-smoke.php
docker compose exec php php tools/database-audit.php
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/verify-database.ps1 -CouponOnly
```

Smoke Livewire và services: coupon create/order, precision/CITEXT, guest/staff policy, quota global/từng khách, new chưa tiêu, thiếu hàng rollback usage/counter, thay quote chặn xác nhận, hủy giữ lượt, giữ coupon cũ khi flag tắt; review bất biến/duyệt/ẩn/returned/rating view; tư vấn scope/nhận/xử lý/reassign/PII audit. Fixtures SQL rollback. Kiểm tra lượt coupon cuối dùng DB tạm: hai process thật cùng chờ lock, chỉ một thành công; audit 14 nhóm đều 0, DB tạm tự xóa. Build PHP production và các resource cũ đã PASS, chưa deploy VPS.
