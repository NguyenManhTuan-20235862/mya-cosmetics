# Quy tắc backend

Áp dụng cho `backend/`, bổ sung [quy tắc chung](../AGENTS.md). Laravel/Filament dùng cùng service nghiệp vụ; không xây thêm lớp hoặc package chỉ để đáp ứng một mẫu kiến trúc.

## 1. Điểm vào, quyền và nghiệp vụ

- Controller xác thực/validate request, gọi service và trả dữ liệu cần thiết. Filament action gọi cùng service, không ghi trực tiếp số tiền, tồn, counter hoặc trạng thái để bỏ qua quy tắc.
- Quyền phải được kiểm ở server bằng policy/middleware và trong các service quan trọng. Không dựa vào nút ẩn, trường disabled hoặc role gửi từ client; với thao tác nhạy cảm, đọc lại trạng thái/quyền actor khi thực thi theo mẫu service hiện có.
- Không mass assign role, is_active, số dư điểm, giá trị tổng đơn, người sở hữu, counter hoặc lịch sử từ payload khách. Không trả giá vốn/giá nhập, ghi chú nội bộ, audit hoặc secret cho storefront/staff ngoài quyền đã có.
- Giữ riêng session admin và khách. Customer API không được vô tình đăng xuất hoặc thay đổi phiên admin. Áp dụng CSRF, rate limit và scope chủ dữ liệu theo middleware/service hiện có.

## 2. Tiền, đơn và kho

- Giá VND nguyên; phần trăm giảm có thể có số lẻ theo CouponService. Không dùng float tính tiền nghiệp vụ; thống nhất giới hạn, làm tròn và công thức tổng phía server.
- `new` chưa giữ/trừ hàng; checkout website lưu phí giao `pending`. Chủ shop chốt phí trước xác nhận; chốt riêng phí giữ nguyên snapshot sản phẩm/giá/mức giảm.
- `confirmed` kiểm lại kho và coupon, trừ FEFO và ghi lượt dùng trong transaction. Guest không coupon/điểm/review; điểm thưởng vẫn tắt; không tự thêm payment, OAuth hoặc hoàn một phần.
- Coupon đã tiêu khi xác nhận không hoàn lượt sau hủy/hoàn. Hủy/hoàn ghi movement bù đúng lô; không xóa/sửa movement hoặc dòng audit để làm số liệu cân bằng.
- Giữ transaction, khóa bản ghi theo thứ tự ổn định, kiểm expected status/revision và khóa chống trùng của luồng hiện có. Cùng key/cùng nội dung không tạo thêm tác động; khác nội dung không được trả nhầm kết quả cũ.
- Cập nhật tồn và ledger cùng transaction qua InventoryService. UI dùng số lượng dương và loại/hướng; dấu delta được xác thực ở server. Không tự nhập/xuất tay lần nữa cho đơn đã có luồng kho.
- Kiểm payload, bản ghi không còn hoạt động, giới hạn số lượng, thiếu hàng, hết coupon và cạnh tranh ở điểm ghi quyết định; con số preview/cache không là nguồn quyết định cuối cùng.

## 3. Schema và dữ liệu thêm mới

- Thêm migration mới; không sửa migration đã áp dụng hoặc ALTER trực tiếp rồi quên ghi migration. Không dùng snapshot `schema_catalog.sql` cũ thay chuỗi migrations hiện hành.
- Migration thay kiểu, xóa cột/bảng hoặc thay dữ liệu phải phân tích dữ liệu cũ, FK/CHECK/index, khả năng rollback và mất dữ liệu; theo quy tắc backup/duyệt ở gốc. Không coi down() là đã phục hồi dữ liệu bị xóa.
- Thay DB cập nhật `docs/database-complete.md`; thay API/quy trình cập nhật tài liệu tương ứng. Phân biệt ràng buộc SQL với chặn ở service; không tuyên bố DB tự bảo vệ quy tắc chỉ được app kiểm.
- Thêm dữ liệu nghiệp vụ qua service đã có. Seeder demo chỉ chạy khi được yêu cầu, local có guard, không tự gọi từ install/default seeder; nhận diện rõ dữ liệu tạo và chạy lại không nhân đôi/ghi đè dữ liệu đã tồn tại.
- Giữ nguyên password/role và bản ghi cũ khi seed lại. Không bỏ qua tiền/kho/quyền để tạo fixture demo đẹp mắt. Tách ảnh và JSON mapping đúng thư mục fixture hiện có.
- Ngoại lệ ghi SQL trực tiếp chỉ cho migration, provisioning được yêu cầu hoặc kiểm thử ràng buộc trong môi trường cô lập; không biến ngoại lệ test thành đường ghi nghiệp vụ mới.

## 4. Truy vấn, cache, jobs và storage

- Dùng Eloquent/query có tham số; không nối input khách vào SQL. Với danh sách/picker, giới hạn kết quả, phân trang và eager load quan hệ cần thiết; staff không tải giá vốn rồi chỉ ẩn cột.
- Cache công khai chỉ chứa dữ liệu công khai. Không cache lẫn tài khoản/giỏ/checkout/đơn giữa khách. Giữ invalidation sau commit; thay SQL/query-builder phải xem observer có chạy hay cần invalidate rõ ràng.
- Thao tác trả kết quả đặt đơn/kho quyết định vẫn đồng bộ. Tác vụ chậm như CSV dùng job hiện có; job có thể retry nên phải tránh tác động lặp và không chạy với trạng thái chưa commit.
- DB lưu object key, không lưu signed URL làm dữ liệu lâu dài. Ảnh công khai và CSV/review riêng tư giữ phạm vi quyền hiện có; không mở anonymous read cả bucket để sửa lỗi ảnh.
- File upload kiểm loại/dung lượng/nội dung theo helper hiện có. Dọn object cũ chỉ khi xác định sở hữu và không còn tham chiếu; rollback DB không dọn object thay bạn.

## 5. Chọn và chạy kiểm tra

Backend hiện dùng script standalone trong `tools/`, không có PHPUnit/Pest hoặc ngưỡng coverage đã cấu hình. Các nhóm dưới đây là gợi ý chọn, không phải danh sách chạy mặc định; luôn đọc tác động/cleanup trước khi chạy theo quy tắc gốc.

| Phần sửa | Kiểm tra hiện có để cân nhắc |
|---|---|
| Đơn, kho, phí giao | `tools/order-smoke.php`, `tools/admin-usability-smoke.php`; cạnh tranh qua `scripts/verify-database.ps1 -OrdersOnly` trên DB tạm |
| Catalog/CSV/cài đặt | `tools/catalog-smoke.php`, `tools/admin-smoke.php` |
| Mã giảm giá/tư vấn/review | `tools/promotions-smoke.php`; cạnh tranh lượt qua `scripts/verify-database.ps1 -CouponOnly` |
| Dashboard/CSV | `tools/reports-smoke.php` |
| Auth/quyền/session | `tools/foundation-smoke.php`, `tools/security-smoke.php`, các kiểm tra storefront session phù hợp |
| Danh mục/banner | `tools/category-hierarchy-smoke.php`, `tools/banner-smoke.php` |
| Render admin/nginx/FPM | `tools/admin-page-smoke.php` |
| Chỉ đọc tính toàn vẹn DB | `tools/database-audit.php`; không coi audit đạt là thay thế thử transaction/cạnh tranh |

- Chạy trong container: `docker compose exec -T php php tools/<script>.php`. Script PowerShell trong bảng nằm ở gốc repo, không phải backend; xem [kiểm tra DB](../docs/database-integrity.md).
- Sửa logic tiền/quyền/kho phải kiểm thành công và bị từ chối; khi liên quan thêm retry, revision cũ, thiếu hàng, dữ liệu người khác và rollback. Không chỉ kiểm HTTP 200.
- Bổ sung bài mới khi có ranh giới/rủi ro chưa được phủ. Fixture có tên/key riêng, `try/finally` dọn đúng dữ liệu mình tạo. Không sửa fixture chung để che lỗi hoặc để test phụ thuộc thứ tự chạy.
- Phân biệt check chỉ đọc, check ghi rồi rollback, check seed lưu lại, công cụ provisioning/in credential. Không tự chạy `demo-seed-check.php --repeat`, seeders, `demo-guest-cookie.php` hoặc `provision-db-role.php` chỉ vì đang kiểm tra backend.
- Thay đổi cấu hình/route PHP cần lint các file liên quan. Đổi tài liệu/nhãn nhỏ không tự thêm test chỉ để so chuỗi; sửa UI admin kiểm bằng render và browser khi có thể.
