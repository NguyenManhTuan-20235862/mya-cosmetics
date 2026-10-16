> **Tài liệu lịch sử.** Nội dung mô tả thời điểm triển khai cũ, không phải hướng dẫn vận hành hiện tại. Xem [mục lục hiện hành](../../README.md).

# Database giai đoạn đầu

Nguồn chính là Laravel migrations trong `backend/database/migrations`. Không import SQL từ Downloads vào DB đang chạy: bảng users/auth đã tồn tại. Bản SQL schema-only được xuất vào `backend/database/schema/schema_catalog.sql` để đọc hoặc khởi tạo DB PostgreSQL trống bằng quy trình riêng; không dùng SQL dump thay thế luồng `artisan migrate` của ứng dụng.

Phạm vi đã chốt lại: shop có địa chỉ, giỏ hàng và đặt hàng thành công, lưu đơn để shop xử lý; có coupon, wishlist, review và điểm thưởng theo file SQL gốc. Không có phương thức/giao dịch thanh toán hoặc tích hợp Zalo. Xem [đối chiếu SQL gốc và schema đặt hàng](commerce.md).

| Bảng | Vai trò |
|---|---|
| users | Tài khoản, role customer/staff/admin, trạng thái hoạt động |
| password_reset_tokens, personal_access_tokens | Auth Laravel / Sanctum |
| failed_jobs | Queue Laravel |
| brands | Thương hiệu |
| categories | Danh mục phân cấp |
| products | Thông tin sản phẩm, thành phần, cách dùng, thuộc tính |
| product_variants | SKU, lựa chọn, giá niêm yết, giá so sánh, giá vốn |
| product_images | Object key S3/R2, ảnh theo sản phẩm hoặc variant |
| inventory_batches | Lô hàng, số lượng hiện tại, ngày sản xuất, hạn sử dụng |
| inventory_movements | Nhật ký thay đổi kho theo lô |
| contact_messages | Khách cần tư vấn, sản phẩm quan tâm, trạng thái và người xử lý |
| banners, posts | Nội dung website |
| audit_logs | Nhật ký thao tác quản trị |
| user_oauth_accounts | Danh tính Google/Facebook; mới có schema |
| addresses | Sổ địa chỉ, một địa chỉ mặc định/user |
| carts, cart_items | Giỏ khách có tài khoản hoặc vãng lai |
| wishlists | Sản phẩm yêu thích |
| coupons, coupon_usages | Mã giảm giá và lịch sử dùng theo đơn |
| orders, order_items, order_status_history | Đơn không thanh toán, snapshots và lịch sử trạng thái |
| loyalty_transactions | Lịch sử điểm thưởng |
| reviews | Đánh giá từ đúng người mua/sản phẩm của đơn đã giao |
| product_review_stats (VIEW) | rating_avg/rating_count từ đánh giá đã duyệt |

## Quyết định cấu trúc

- Giữ users.id bigint, name/password/remember_token tương thích Laravel và Sanctum hiện tại. Mọi FK tới users đều bigint. Không thêm bảng session/refresh token riêng; session dùng Redis.
- Email dùng CITEXT để unique không phân biệt hoa thường. Migration chuyển admin cũ từ is_admin sang role=admin, rồi bỏ is_admin để tránh hai nguồn phân quyền. Chỉ admin đang hoạt động được vào Filament/Horizon; quyền staff sẽ định nghĩa khi viết nghiệp vụ. Role/is_active không được mass assign từ thông tin hồ sơ thông thường.
- Products, variants, images, batches, posts dùng UUID do PostgreSQL 16 sinh. Brands/categories và các bảng log/tư vấn dùng bigint để đơn giản.
- Trạng thái dùng varchar + CHECK thay PostgreSQL ENUM, dễ mở rộng bằng migration sau. Cài extension citext/pg_trgm trong DB; không cần thêm Composer package. Migration rollback không gỡ extension vì có thể được dùng chung.
- Mỗi sản phẩm có một danh mục chính; chưa có pivot đa danh mục. Mỗi sản phẩm cần ít nhất một variant để có giá, kể cả loại không có lựa chọn. Yêu cầu này sẽ được bảo đảm trong service tạo/publish sản phẩm, vì FK không bảo đảm cha có ít nhất một con.
- Giá là VND nguyên, NUMERIC(12,0), không âm. compare_price nếu có phải >= price. Ảnh đại diện là ảnh đầu theo sort_order, rồi id nếu trùng thứ tự.
- Chỉ lưu object key S3/R2 (storage_path, logo_path, image_path, thumbnail_path, avatar_path). Sinh URL từ cấu hình disk; không lưu signed URL có hạn sử dụng.

## Ràng buộc và vòng đời

- Composite FK bảo đảm ảnh/tư vấn chọn variant thuộc đúng product. Xóa variant chỉ làm variant_id của ảnh/tư vấn thành NULL, giữ product_id và lịch sử.
- Sản phẩm có tư vấn hoặc variant có kho không được xóa cứng; dùng is_active=false. Lô có nhật ký kho không được xóa cứng. Xóa user giữ nhật ký/tư vấn, đưa FK người thực hiện về NULL.
- Kho không âm, hạn sử dụng >= ngày sản xuất khi có ngày sản xuất. Movement không được có change_qty=0; import/return là dương, export/damaged là âm, adjust có thể cả hai chiều.
- DB không tự cộng/trừ quantity theo movement. InventoryService hiện cập nhật quantity và thêm movement trong cùng transaction, khóa lô khi cập nhật; không ghi độc lập hai bảng.
- Form tư vấn phải có ít nhất điện thoại hoặc email không rỗng, tên/message không rỗng. Format email/điện thoại, chống spam, người được phân công phải là staff/admin, handled_at và chuyển trạng thái sẽ được kiểm tra ở API/service.
- Trạng thái tư vấn: new, in_progress, resolved, closed; source mặc định website. Không có endpoint nhận form trong bước này.
- TimestampsTz cho các bảng mới thường chỉnh sửa; Eloquent sẽ quản lý updated_at khi có models. SQL raw không tự cập nhật updated_at. Audit/movements chỉ có created_at và dự kiến là log append-only ở tầng nghiệp vụ. Khi viết audit logger, phải loại password/token/secrets khỏi changes.
- CHECK categories chặn parent_id=id; việc ngăn chu trình qua nhiều cấp phải được thực hiện khi quản lý cây danh mục.

## Kiểm tra

```sh
make migrate
docker compose exec php php artisan migrate:status
docker compose exec php php tools/database-smoke.php
docker compose exec php php tools/smoke.php
```

Database smoke tạo dữ liệu thử trong transaction rồi rollback, kiểm tra ràng buộc giá/kho/hạn dùng, FK variant, form liên hệ, email unique và bảo toàn admin. Không tạo sản phẩm demo trong database thật. Không dùng `migrate:fresh` trên DB hiện có.

PowerShell kiểm tra cả vòng migrate/seed/rollback/reapply trên DB tạm độc lập (tự xóa DB tạm sau khi chạy):

```powershell
pwsh -NoProfile -File scripts/verify-database.ps1
```

Script hiện kiểm tra thêm unique/FK/CHECK, quy tắc xóa, rollback khi ghi movement lỗi và hai kết nối cùng xuất kho. Có thể audit chỉ đọc database ứng dụng bằng `docker compose exec php php tools/database-audit.php`. Xem [phạm vi và giới hạn kiểm thử](../database-integrity.md).

Schema catalog trước đây đã qua 49 kiểm tra SQL và kiểm thử kho đồng thời, xem [báo cáo](../database-integrity.md). Bốn migrations 000500..000800 bổ sung 12 bảng commerce và một view. Script hiện rollback/reapply bốn migrations commerce, chạy thêm tools/commerce-smoke.php. Chưa có API checkout hoặc resource xử lý đơn/coupon/review; xem [hướng dẫn quản trị hiện có](../admin.md).
