# Tài liệu dự án Mya Cosmetics

Cập nhật 14/10/2026 theo migrations và mã trong working tree. Website bán đồ trang điểm phân khúc tầm trung; khách đặt hàng để shop xử lý, không có thanh toán trực tuyến hoặc Zalo. Điểm thưởng và OAuth mới có schema, chưa bật tính năng.

| Cần đọc gì? | Tài liệu hiện hành |
|---|---|
| Cài và chạy dự án | [README gốc](../README.md) |
| Các trang website, cách thử mua hàng | [Frontend](frontend.md) |
| API, checkout và tích hợp FE–BE | [Tích hợp](fe-be-integration.md) |
| Tổng quan DB, đối chiếu SQL gốc | [Database](database.md) |
| Các bảng/cột/ràng buộc | [Database đầy đủ](database-complete.md) |
| Phạm vi kiểm tra DB và lệnh chạy lại | [Tính toàn vẹn DB](database-integrity.md) |
| Vận hành admin | [Admin](admin.md) |
| Catalog, kho, nhập CSV | [Catalog](catalog.md) |
| Xử lý đơn, FEFO, hủy/hoàn | [Đơn hàng](orders.md) |
| Coupon, đánh giá, tư vấn | [Khuyến mãi và hỗ trợ](promotions.md) |
| Dashboard và xuất CSV | [Báo cáo](reports.md) |
| Dữ liệu thử riêng cho local | [Demo seeds](demo-seeds.md) |
| Hiệu năng và giới hạn số đo | [Performance](performance.md) |
| Bảo mật và cấu hình production | [Security](security.md) |
| Nguồn ảnh minh họa đang dùng | [Ảnh](homepage-assets.md) |

Tài liệu mô tả mã nguồn; không bảo đảm DB trên mọi máy đã chạy đủ migration hoặc VPS đã triển khai. Kiểm tra `artisan migrate:status` tại môi trường cần dùng. Kết quả kiểm thử cũ có ngày/phạm vi riêng, không thay thế lần kiểm tra sau thay đổi.

Kế hoạch và hướng dẫn prototype nằm trong [archive](archive/README.md). Chế độ `preview` vẫn có thể dùng fixture; dữ liệu demo seed trong DB là một cơ chế khác, chạy ở chế độ `live`.
