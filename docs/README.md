# Tài liệu dự án

Cập nhật 16/10/2026. Đây là mục lục hướng dẫn hiện hành. Các kết quả kiểm thử có ngày trong từng tài liệu là lịch sử tại mốc đó; không có bài kiểm thử ứng dụng/DB mới được chạy trong lần dọn docs này.

## Chủ shop và nhân viên

| Cần làm | Tài liệu |
|---|---|
| Xử lý đơn, chốt phí, nhập/xuất kho, thêm sản phẩm | [Hướng dẫn thao tác quản trị](admin-usability.md) |
| Quyền, màn hình quản trị và xử lý lỗi cache Docker | [Quản trị](admin.md) |
| Luồng trạng thái, hủy/hoàn, FEFO và phiếu giao | [Đơn hàng](orders.md) |
| Sản phẩm, lô, cảnh báo tồn/hạn và nhập CSV | [Catalog và kho](catalog.md) |
| Danh mục cha/con và ảnh | [Danh mục](category-management.md) |
| Banner tại trang chủ, danh sách, danh mục | [Banner](banner-management.md) |
| Mã giảm giá, đánh giá và xử lý tư vấn | [Khuyến mãi và hỗ trợ](promotions.md) |
| Chỉ số vận hành và tải CSV | [Báo cáo](reports.md) |

## Phát triển và vận hành

| Cần tra cứu | Tài liệu |
|---|---|
| Cài lần đầu, Docker, URL và cấu hình production | [README dự án](../README.md) |
| API, xác thực khách, giỏ/checkout và dữ liệu thật | [Tích hợp frontend–backend](fe-be-integration.md) |
| Cấu trúc DB, thay đổi mới, đối chiếu SQL và migrate/audit | [Database hợp nhất](database-complete.md) |
| Phạm vi và kết quả kiểm tra DB theo từng mốc | [Tính toàn vẹn DB](database-integrity.md) |
| Bảo mật và chuẩn bị production | [Bảo mật](security.md) |
| Cache, ảnh, bundle và kết quả đo | [Hiệu năng](performance.md) |
| Nguồn bộ ảnh minh họa trong repository | [Ảnh trang chủ](homepage-assets.md) |

## Nghiệm thu còn mở

[Kế hoạch cải thiện trải nghiệm admin](admin-usability-plan.md) còn giữ ở đây vì U5 cần chủ shop dùng thử và kiểm tra trực quan trên mobile/keyboard. U0–U4 đã triển khai; kiểm tra tự động không thay thế nghiệm thu người dùng. Trước public vẫn cần xác nhận chính sách shop và cấu hình VPS/domain/HTTPS/SMTP/R2 thực tế.

## Lịch sử thiết kế

[Kho lưu trữ](archive/README.md) giữ kế hoạch cũ, báo cáo giai đoạn admin, mô tả frontend preview và sáu ảnh chụp minh họa. Các mô tả fixture/sessionStorage/chưa có API trong đó thuộc phiên bản cũ; tra tài liệu hiện hành phía trên khi chạy hoặc phát triển dự án.

database.md và commerce.md đã hợp nhất vào database-complete.md. FILES.md là snapshot source cũ đã bỏ; không phải tài liệu vận hành. Không xóa source, migrations hoặc dữ liệu DB trong lần dọn này.
