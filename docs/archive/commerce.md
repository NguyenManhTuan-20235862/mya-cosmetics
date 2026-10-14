> **Tài liệu lịch sử.** Nội dung mô tả thời điểm triển khai cũ, không phải hướng dẫn vận hành hiện tại. Xem [mục lục hiện hành](../../README.md).

# Schema đặt hàng không thanh toán

Luồng đúng: chọn sản phẩm → giỏ hàng → nhập người nhận và địa chỉ → đặt hàng → lưu đơn new → shop xử lý. Bước này hoàn thiện database và models; chưa có HTTP checkout hoặc giao diện đặt hàng.

## Đối chiếu file SQL gốc

| File gốc | Hiện tại / lý do |
|---|---|
| users.id UUID; password_hash/full_name/avatar_url | Giữ bigint/name/password/avatar_path tương thích Laravel/Sanctum và tài khoản admin đã có; FK user đều bigint. |
| users.gender/birthday/skin_type/skin_concerns/loyalty_points | Đã bổ sung; số dư điểm/role/is_active không mass assign từ hồ sơ khách. |
| user_oauth_accounts | Đã bổ sung Google/Facebook, không Zalo; chưa tích hợp đăng nhập, không cài package OAuth. |
| user_sessions | Dùng Redis session và Sanctum access token; không tạo bảng refresh/session song song. |
| user_tokens | Password reset dùng password_reset_tokens; xác thực email sẽ dùng signed URL Laravel và email_verified_at, không tạo cơ chế token thứ hai. |
| addresses, carts, cart_items, wishlists, coupons | Đã bổ sung; district nullable để hỗ trợ địa chỉ không dùng quận/huyện. |
| orders, order_items, order_status_history, coupon_usages | Đã bổ sung, bỏ payment_method/is_paid/paid_at. Có khóa idempotency và CHECK tiền/địa chỉ. |
| inventory_movements.order_id và reason sale | Đã bổ sung; sale phải âm và có order_id. |
| loyalty_transactions | Đã bổ sung; chưa triển khai chương trình tích/đổi điểm. |
| reviews.order_id nullable | Order và order_item bắt buộc, FK xác nhận đúng người mua/sản phẩm, trigger yêu cầu delivered lúc tạo hoặc đổi liên kết review. |
| products.rating_avg/rating_count | Dùng view product_review_stats tính từ review đã duyệt, tránh counter bị lệch. |
| image_url/url/image_urls | Lưu object key image_path/storage_path/image_paths, không lưu signed URL hết hạn. |

Bổ sung 12 bảng: user_oauth_accounts, addresses, carts, cart_items, wishlists, coupons, orders, order_items, order_status_history, coupon_usages, loyalty_transactions, reviews; thêm view product_review_stats. Các migrations là 000500..000800; không chỉnh/xóa lịch sử migrations đã áp dụng.

Không tạo payments hoặc cột phương thức/trạng thái thanh toán. Không thực thi SQL gốc trực tiếp vì auth, kiểu ID và các bảng đã tồn tại phải được nối bằng migrations.

## Quy tắc dữ liệu

- Addresses có tối đa một địa chỉ mặc định/user nhờ partial unique index; tên, điện thoại, province/ward/street không rỗng.
- Carts có đúng một chủ: user_id hoặc session_id. session_id lưu SHA-256 của token giỏ ngẫu nhiên, không lưu raw token/cookie. Mỗi user hoặc guest token có tối đa một giỏ. Chuyển/merge giỏ khi đăng nhập là việc của service sau này.
- Cart quantity phải dương; unique (cart_id,variant_id). Wishlist là pivot với khóa chính (user_id,product_id).
- Coupon code CITEXT unique không phân biệt hoa thường. Percent trong (0,100], fixed là VND nguyên dương; hạn dùng, giới hạn, used_count hợp lệ. Một đơn tối đa một coupon_usage và coupon phải trùng coupon_id của đơn.
- Order lưu snapshots người nhận, địa chỉ JSON, tên sản phẩm, tên variant, SKU, giá và object key ảnh. Thay/xóa địa chỉ hoặc đổi giá/tên sản phẩm không làm đổi snapshot.
- shipping_address là object chứa province, ward, street dạng string không rỗng; district có thể thiếu hoặc NULL.
- Tiền VND NUMERIC(12,0), không âm; discount không vượt subtotal; total = subtotal - discount_amount + shipping_fee. discount_amount là tổng giảm giá, gồm coupon/đổi điểm nếu sau này bật.
- order_items.line_total là PostgreSQL GENERATED STORED từ unit_price * quantity, không nhận từ client. Composite FK bảo đảm variant đúng product và batch đúng variant. Có thể có nhiều dòng cùng SKU để phân bổ nhiều lô.
- order_code và idempotency_key unique. Checkout phải giữ cùng key khi retry và trả lại đơn đã tạo; unique chỉ là lớp bảo vệ DB, chưa phải endpoint idempotent.
- Trạng thái đơn/history: new, confirmed, packing, shipping, delivered, cancelled, returned. Nếu có cả shipped_at/delivered_at, ngày giao không được trước ngày gửi.
- Review phải có user, order và order_item, thuộc đúng người mua và sản phẩm trong đơn delivered. Unique product/user/order, rating 1..5. Sau khi tạo review, đơn có thể returned và review vẫn được giữ; chỉ review approved được tính rating.
- Điểm order_completed/redeem phải có đơn và thuộc đúng user của đơn. Reward là số dương, redeem là số âm, adjust có thể hai chiều; không chấp nhận thay đổi bằng 0.
- User có review/lịch sử điểm không xóa cứng; dùng is_active=false. Các FK đơn cho phép giữ snapshot nếu xóa user không có ràng buộc RESTRICT. Coupon/SKU/product/batch đã tham chiếu trong đơn không xóa cứng; tắt hoạt động.
- Models bảo vệ số tiền, counter, lịch sử khỏi mass assignment. Wishlist dùng Pivot do khóa chính ghép. Schema OAuth chưa làm password nullable; khi triển khai OAuth cần tạo password ngẫu nhiên không sử dụng hoặc thiết kế lại auth có kiểm thử.

## Checkout service cần làm sau

Một transaction phải kiểm tra chủ giỏ, SKU và số lượng; lấy giá từ DB; tạo đơn có ít nhất một dòng; subtotal đúng tổng line_total; lưu history new và snapshots; chỉ xóa giỏ khi thành công. Không tin giá/discount/tổng tiền từ trình duyệt.

Khóa coupon khi kiểm tra giới hạn và tăng used_count/ghi usage; per_user_limit áp dụng tài khoản, chính sách guest cần được chốt riêng. Khóa user khi dùng điểm, cập nhật balance và ledger cùng lúc. Số lần dùng coupon hiện được tính theo các bản ghi coupon_usages; chính sách hoàn lượt khi hủy sẽ làm ở bước nghiệp vụ.

Đã chốt và triển khai giai đoạn 2: trừ kho lúc confirmed theo FEFO; new không giữ hàng. OrderStatusService khóa order/lô và ghi sale, hủy/hoàn bằng movement bù cùng transaction. M1 operation_key chống ghi lặp đã áp dụng; xem [quản lý đơn](../orders.md). Coupon/điểm vẫn tắt, các quyết định đã chốt nằm trong admin-plan.md; public checkout chưa triển khai.

DB chưa tự bảo đảm đơn có dòng/subtotal bằng tổng dòng, trạng thái cuối bằng history, used_count bằng usages hoặc loyalty_points bằng ledger. database-audit.php kiểm tra các bất nhất này. Các giới hạn SQL trực tiếp về cây danh mục/tồn kho trong báo cáo cũ vẫn còn; bước này không thêm trigger xử lý toàn bộ nghiệp vụ.

## Kiểm tra

```sh
docker compose exec php php artisan migrate:status
docker compose exec php php tools/commerce-smoke.php
docker compose exec php php tools/database-audit.php
```

```powershell
pwsh -NoProfile -File scripts/verify-database.ps1
```

Commerce smoke dùng transaction rồi rollback, kiểm tra khách vãng lai/có tài khoản đặt đơn không thanh toán, snapshots, các FK/unique/CHECK, review verified purchase và view ratings. Script PowerShell tạo/xóa DB tạm, migrate/seed/rollback/reapply, chạy cả kiểm tra catalog và kho đồng thời. Không dùng migrate:fresh trên DB ứng dụng.

Kiểm chứng DB tạm ngày 11/10/2026: toàn bộ migrations lên/xuống/áp dụng lại PASS; 54 ghi commerce không hợp lệ bị chặn, cộng 49 kiểm tra catalog là 103 thao tác bị từ chối đúng SQLSTATE. Đơn guest/user và snapshots PASS, ratings approved PASS, xuất kho đồng thời PASS; audit 14 nhóm đều 0 bất nhất. DB tạm đã được xóa.

Đã áp dụng bốn migrations vào DB local (batch 3), giữ nguyên admin hiện có. Commerce smoke trên DB local cũng PASS và rollback toàn bộ dữ liệu thử; audit 14 nhóm đều 0 bất nhất. File backend/database/schema/schema_catalog.sql đã được xuất lại, hiện chứa đầy đủ 28 bảng public (kể cả auth/queue/migrations), view ratings và constraints/trigger mới; không có dữ liệu khách hoặc credentials.

Kiểm tra hồi quy admin-smoke.php và smoke.php đều PASS: 9 resource hiện có, tạo/sửa sản phẩm, upload ảnh riêng tư, kho, tư vấn, quyền Filament/Horizon và DB/Redis/S3. Các fixtures và ảnh thử đã được dọn.
