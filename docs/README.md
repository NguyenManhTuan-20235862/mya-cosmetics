# Tài liệu dự án

Cập nhật 27/12/2026. Đây là mục lục hướng dẫn hiện hành. Kết quả kiểm thử có mốc và phạm vi trong từng tài liệu; không suy kết quả cũ thành nghiệm thu cho thay đổi mới.

## Chủ shop và nhân viên

| Cần làm | Tài liệu |
|---|---|
| Xử lý đơn, chốt phí, nhập/xuất kho, thêm sản phẩm | [Hướng dẫn thao tác quản trị](admin-usability.md) |
| Quyền, màn hình quản trị và xử lý lỗi cache Docker | [Quản trị](admin.md) |
| Luồng trạng thái, hủy/hoàn, FEFO và phiếu giao | [Đơn hàng](orders.md) |
| Sản phẩm, lô, cảnh báo tồn/hạn và nhập CSV | [Catalog và kho](catalog.md) |
| Danh mục cha/con và ảnh | [Danh mục](category-management.md) |
| Banner tại trang chủ, danh sách, danh mục | [Banner](banner-management.md) |
| Mã giảm giá và đánh giá | [Khuyến mãi và hỗ trợ](promotions.md) |
| Chỉ số vận hành và tải CSV | [Báo cáo](reports.md) |

## Phạm vi đang làm

| Cần tra cứu | Tài liệu |
|---|---|
| Module, nghiệp vụ, chức năng học từ Sephora; Xếp cốp và chatbot | [Chốt phạm vi Sephora](chot-viec-sephora.md) |
| Thứ tự task, model, trạng thái, quyết định và dữ liệu chờ | [Lịch làm việc](lich-lam-viec-sephora.md) |

## Phát triển và vận hành

| Cần tra cứu | Tài liệu |
|---|---|
| Cài lần đầu, Docker, URL và cấu hình production | [README dự án](../README.md) |
| API, xác thực khách, giỏ/checkout và dữ liệu thật | [Tích hợp frontend–backend](fe-be-integration.md) |
| Nạp admin và danh mục local | [Dữ liệu khởi tạo](demo-seeds.md) |
| Kết nối Store: đồng bộ, đặt đơn, chặn ghi legacy, khóa quyền DB (mặc định tắt) | [Kết nối Store](store-integration.md) |
| Cấu trúc DB, thay đổi mới, đối chiếu SQL và migrate/audit | [Database hợp nhất](database-complete.md) |
| Phạm vi và kết quả kiểm tra DB theo từng mốc | [Tính toàn vẹn DB](database-integrity.md) |
| Cho khách xem thử shop qua link công khai chạy từ máy local (ngrok) | [Demo công khai](demo-public.md) |
| Bảo mật và chuẩn bị production | [Bảo mật](security.md) |
| Cấu hình SMTP, email thử và xác minh email khách | [Email](email.md) |
| Kế hoạch thực hiện audit bảo mật, hiệu năng và network trước deploy | [Kế hoạch audit trước deploy](ke-hoach-audit-truoc-deploy.md) |
| Kế hoạch sửa 6 phát hiện của lượt review nhánh main ngày 17/11/2026 | [Kế hoạch sửa lỗi review main](ke-hoach-sua-loi-review-main.md) |
| Kế hoạch 8 tính năng mở rộng ngoài báo giá (Turnstile, email đơn cho khách, tìm kiếm chịu lỗi gõ…; đăng nhập Google đã làm) | [Kế hoạch tính năng mở rộng](ke-hoach-tinh-nang-mo-rong.md) |
| Triển khai H0–H7, cache, ảnh, bundle và cách kiểm trên stack tạm | [Hiệu năng](performance.md) |
| Nguồn bộ ảnh minh họa trong repository | [Ảnh trang chủ](homepage-assets.md) |

## Nghiệm thu còn mở

[Hiệu năng](performance.md) đã có thay đổi backend/local, SSR, giỏ, gzip, ảnh và kiểm trên dữ liệu tổng hợp cô lập trong đợt 16–17/10. Đã có baseline LCP và CLS trên Docker local. Còn mở phép đo INP, kiểm thử trình duyệt với ảnh thật và benchmark trên staging/VPS. Bảng kết quả phân biệt HTTP server, browser và mục tiêu dự kiến.

[Kế hoạch audit trước deploy](ke-hoach-audit-truoc-deploy.md) còn mở G2–G5: domain/HTTPS/proxy, MFA thật, đo trên staging và quyết định mở public; kết quả local không thay thế các bước này. [Kế hoạch sửa lỗi review main](ke-hoach-sua-loi-review-main.md) chưa triển khai.

[Kế hoạch cải thiện trải nghiệm admin](admin-usability-plan.md) còn giữ ở đây vì U5 cần chủ shop dùng thử và kiểm tra trực quan trên mobile/keyboard. U0–U4 đã triển khai; kiểm tra tự động không thay thế nghiệm thu người dùng. Trước public vẫn cần xác nhận chính sách shop và cấu hình VPS/domain/HTTPS/SMTP/R2 thực tế.
