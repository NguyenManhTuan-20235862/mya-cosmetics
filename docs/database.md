# Tổng quan database

Cập nhật 14/10/2026 theo **17 migration**, tương ứng **32 bảng public (kể cả migrations) và 1 view** khi áp dụng đầy đủ. Đây là đối chiếu mã nguồn, không phải một lần migrate/audit DB mới.

Nguồn chuẩn là [migrations](../backend/database/migrations). [database-complete.md](database-complete.md) mô tả cột, ràng buộc và bổ sung hiện hành. `schema_catalog.sql` là snapshot xuất cũ đến giai đoạn shop_settings: thiếu các bổ sung checkout/search/MFA; không dùng để khởi tạo cấu trúc mới thay cho migrate.

| Nhóm | Bảng/view |
|---|---|
| Tài khoản/auth | users, password_reset_tokens, personal_access_tokens, user_oauth_accounts |
| Địa chỉ/giỏ/wishlist | addresses, carts, cart_items, wishlists |
| Catalog | brands, categories, products, product_variants, product_images |
| Kho | inventory_batches, inventory_movements |
| Đơn/coupon | orders, order_items, order_status_history, coupons, coupon_usages |
| Retry và quyền guest | checkout_requests, guest_order_access, contact_requests |
| Điểm/review | loyalty_transactions, reviews, product_review_stats (view) |
| Nội dung/admin | banners, posts, contact_messages, audit_logs, shop_settings |
| Kỹ thuật | migrations, failed_jobs |

## Đối chiếu SQL gốc và phạm vi

- Giữ `users.id` bigint và `name/password/avatar_path` tương thích Laravel; các FK user thống nhất bigint. Email CITEXT unique không phân biệt hoa thường.
- Không tạo `user_sessions`/refresh-token riêng: session Redis; password reset và Sanctum dùng cấu trúc framework. Bảng OAuth chỉ cho Google/Facebook, chức năng đăng nhập OAuth chưa bật.
- Có giỏ/đơn/coupon/wishlist/review; không bỏ các bảng này chỉ vì không thanh toán. Không có bảng payment hoặc trường phương thức/trạng thái thanh toán.
- Ảnh lưu object key; rating dùng view từ review duyệt; địa chỉ district nullable. Trạng thái dùng varchar + CHECK, không PostgreSQL ENUM.
- Điểm thưởng mới có schema, chưa có luồng tích/đổi điểm. Guest đặt hàng được nhưng không coupon/điểm/review.
- Bổ sung retry checkout/contact, quyền xem đơn guest, pending phí giao, tìm kiếm chuẩn hóa và trường MFA mã hóa.

Chi tiết đối chiếu nằm trong mục 8 của [DB đầy đủ](database-complete.md); quyết định ban đầu được giữ ở [archive commerce](archive/commerce.md).

## Quy tắc ứng dụng đang thực hiện

- Server tính giá/tổng, ghi order/items/history trong transaction, lưu snapshot người nhận/giá/SKU. Retry cùng key/nội dung trả lại đơn cũ.
- `new` không giữ kho. Chốt phí giao trước `confirmed`; FEFO trừ kho và tiêu lượt coupon khi xác nhận. Hủy/hoàn sau xác nhận không hoàn lượt coupon trong v1.
- InventoryService và OrderStatusService khóa bản ghi, cập nhật tồn và ledger trong transaction. Không sửa trực tiếp tồn/tổng tiền bằng form CRUD.
- Review thuộc đúng customer/sản phẩm của đơn đã giao; chỉ review duyệt xuất hiện công khai. Ghi tư vấn/giỏ/địa chỉ đều kiểm chủ và validation.
- Một sản phẩm dùng một danh mục chính và cần SKU hoạt động để bán. SQL trực tiếp vẫn có thể bỏ qua một số quy tắc nghiệp vụ; CHECK/FK không thay thế services/policies.

## Kiểm tra và cập nhật

```sh
docker compose exec -T php php artisan migrate:status
docker compose exec -T php php tools/database-audit.php
docker compose exec -T php php tools/database-smoke.php
docker compose exec -T php php tools/commerce-smoke.php
```

Audit chỉ đọc khác với smoke dùng fixture rollback. Chỉ chạy smoke trong môi trường local theo guard của script. Phạm vi/kết quả lịch sử: [database-integrity](database-integrity.md). Không dùng `migrate:fresh`, import SQL gốc hoặc sửa migration đã áp dụng trên DB đang có dữ liệu. Production dùng role migration riêng, xem [security](security.md). Lần dọn docs không chạy migration hoặc thay đổi dữ liệu.
