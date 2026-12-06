# Toàn bộ database Mya Cosmetics

Cập nhật tài liệu **17/11/2026**, đối chiếu **21 file migration** trong mã nguồn (migration 16/11 chỉ thêm index, không thêm bảng). Sau khi áp dụng đủ migrations, thiết kế có **32 bảng public (kể cả migrations/auth/queue) và 1 view**: 29 bảng ở mốc 12/10 cộng checkout_requests, guest_order_access, contact_requests. Đây là số lượng suy ra từ migrations; lần dọn docs này không kết nối DB hoặc xác nhận migration nào đã chạy trên máy/VPS.

Nguồn chính là [Laravel migrations](../backend/database/migrations). Bản [schema SQL đã xuất](../backend/database/schema/schema_catalog.sql) vẫn là snapshot cũ: chưa chứa ba bảng checkout và các thay đổi mới nhất. Không dùng dump này làm bản schema hiện hành; tạo DB bằng `artisan migrate`, không import SQL gốc từ Downloads đè DB đang chạy. Không sửa migration lịch sử để cập nhật nghiệp vụ.

Tài liệu hợp nhất nội dung cấu trúc, đối chiếu SQL và hướng dẫn migrate/audit trước đây ở database.md và commerce.md. Phần **0** ghi thay đổi sau mốc nền; mục **4–5** giữ mô tả chi tiết của snapshot nền 12/10, phải đọc cùng phần cập nhật này, không coi SQL trích trong đó là schema hiện tại đầy đủ. Không chứa dữ liệu khách hoặc credentials.

## 0. Cấu trúc hiện hành sau mốc nền

### Migrations bổ sung liên quan sau mốc nền

| Migration | Thay đổi |
|---|---|
| 2026_10_13_000100_enable_public_search | Thêm extension unaccent |
| 2026_10_13_000200_storefront_checkout | Thêm orders.shipping_fee_status và ba bảng checkout/guest/contact bên dưới |
| 2026_10_13_000300_storefront_indexes | FK contact_requests.contact_id; index hạn guest và thời gian cập nhật giỏ |
| 2026_10_13_000400_index_normalized_search | search_name trên products/brands/product_variants; search_sku trên product_variants; trigger chuẩn hóa và GIN trigram |
| 2026_10_13_000500_admin_mfa | Hai cột bí mật và recovery codes cho MFA quản trị |
| 2026_10_14_000100_add_category_images_and_hierarchy | Ảnh danh mục; FK cha RESTRICT; trigger chặn cây vượt hai cấp |
| 2026_10_15_000100_extend_banner_placements | FK danh mục, ảnh mobile, alt và CHECK vị trí banner; cột kế thừa tạm thời được bỏ ở migration tiếp theo |
| 2026_10_16_000100_simplify_banner_visibility | Bỏ starts_at/ends_at/inherit_to_children; unique một banner hoạt động/vị trí hoặc danh mục |
| 2026_11_16_000100_index_pending_orders_by_phone | Index một phần orders(receiver_phone, created_at) WHERE status='new' cho giới hạn đơn chờ xác nhận mỗi SĐT (chặn ở service, không phải ràng buộc SQL) |
| 2026_12_06_000100_add_order_shipping_method | Thêm hai cột nullable cho lựa chọn giao hàng. Chạy migration trước khi bật checkout mới. Khi quay lui mã, giữ hai cột để bảo toàn lựa chọn đã lưu. |

### Các bảng checkout và chống gửi trùng

Các timestamp không có NOT NULL trong migration được phép NULL. ID bigint do Laravel/PostgreSQL tự sinh; các hash/fingerprint là chuỗi có giới hạn 64 ký tự, không phải raw secret.

| Bảng | Cột |
|---|---|
| checkout_requests | id bigint PK; principal_hash varchar(64) NOT NULL; request_key uuid NOT NULL; fingerprint varchar(64) NOT NULL; order_id uuid NULL; created_at/updated_at timestamp NULL |
| guest_order_access | id bigint PK; order_id uuid NOT NULL; secret_hash varchar(64) NOT NULL; expires_at timestamptz NOT NULL |
| contact_requests | id bigint PK; principal_hash varchar(64) NOT NULL; request_key uuid NOT NULL; fingerprint varchar(64) NOT NULL; contact_id bigint NOT NULL; created_at/updated_at timestamp NULL |

- checkout_requests: UNIQUE(principal_hash, request_key); order_id → orders.id, xóa RESTRICT. Service dùng fingerprint để phát hiện cùng key nhưng nội dung khác.
- guest_order_access: UNIQUE(order_id, secret_hash); order_id → orders.id, xóa CASCADE; index expires_at phục vụ dọn quyền hết hạn.
- contact_requests: UNIQUE(principal_hash, request_key); contact_id → contact_messages.id, xóa RESTRICT.
- carts thêm index updated_at phục vụ dọn giỏ; việc dọn quyền guest và giỏ chạy qua scheduler. Xem [tích hợp](fe-be-integration.md).

### Các cột và ràng buộc thay đổi

| Bảng | Định nghĩa hiện hành bổ sung/thay thế |
|---|---|
| orders | shipping_method và shipping_method_label nullable, lưu mã và nhãn tại thời điểm đặt. Cả hai cùng null với đơn cũ hoặc đơn không ghi nhận phương thức; CHECK giới hạn mã và buộc có nhãn khi có mã. |
| orders | shipping_fee_status varchar(10) NOT NULL DEFAULT 'final', CHECK IN ('pending','final'); checkout website tạo pending, chủ shop chốt trước confirmed |
| products, brands, product_variants | search_name text NOT NULL DEFAULT ''; trigger tính lower(unaccent(name)); GIN(search_name gin_trgm_ops) |
| product_variants | search_sku text NOT NULL DEFAULT ''; trigger tính lower(unaccent(sku)); GIN(search_sku gin_trgm_ops) |
| users | app_authentication_secret text NULL, app_authentication_recovery_codes text NULL; model xử lý mã hóa, không trả qua API khách |
| categories | image_path varchar(1024) NULL; image_alt varchar(255) NULL; parent_id FK RESTRICT thay SET NULL; trigger categories_two_levels khóa advisory và từ chối cha có cha hoặc đưa danh mục đang có con xuống cấp con |
| banners | category_id bigint NULL FK categories.id RESTRICT; mobile_image_path varchar(1024) NULL; image_alt varchar(255) NULL |

Banner chỉ được gắn category_id khi position='category', và vị trí đó bắt buộc có category_id. Hai partial unique index giữ tối đa một banner is_active=true trên mỗi category_id hoặc mỗi position không có danh mục. CHECK banners_values_check hiện chỉ yêu cầu sort_order >= 0. **starts_at, ends_at, inherit_to_children đã bị xóa**; không còn lịch bật/tắt hoặc kế thừa banner. Xem [banner](banner-management.md) và [danh mục](category-management.md).

Trigger danh mục hiện chặn cây nhiều cấp ở DB, không chỉ model. Những nhận xét về thiếu bảo vệ cây trong bản rà soát 11/10 đã được thay thế bởi migration 14/10. Phần bảng/index/SQL nền ở mục 4–5 không bao gồm các cập nhật trong mục 0 này.

## 1. Phạm vi và kết luận rà soát

Bổ sung 20/11/2026: migration `2026_11_20_000100_add_product_image_purpose` thêm `product_images.purpose VARCHAR(16) NOT NULL DEFAULT 'gallery'`. CHECK chỉ nhận `gallery`/`usage` và bắt buộc ảnh `usage` không gắn `variant_id`. Partial unique index `product_images_one_usage(product_id) WHERE purpose='usage'` giữ tối đa một ảnh sử dụng mỗi sản phẩm, kể cả ghi đồng thời. Ảnh cũ giữ nguyên object key và thuộc gallery. Không tạo bảng, không sửa giá/tồn. Khi rollback schema, ảnh sử dụng trở thành ảnh gallery; không xóa record hay object.

Luồng được thiết kế: **xem sản phẩm → thêm giỏ → nhập người nhận/địa chỉ → đặt hàng → lưu đơn để shop xử lý**. Khách có thể đặt khi có tài khoản hoặc là khách vãng lai. Không có bước chọn phương thức thanh toán, không có giao dịch thanh toán và không tích hợp Zalo.

Cấu trúc có đủ các nhóm dữ liệu nền tảng cho luồng này: tài khoản, địa chỉ, catalog, SKU, kho theo lô, giỏ, yêu thích, coupon, đơn hàng, lịch sử trạng thái, điểm thưởng, đánh giá, nội dung và nhật ký quản trị. Qua đọc schema/migration, chưa thấy mâu thuẫn lớn giữa các nhóm bảng hoặc khóa ngoại khiến luồng trên không thể triển khai.

**Đã có checkout và website dùng API thật**, cùng đơn nội bộ, FEFO, hủy/hoàn, mã giảm giá, tài khoản, giỏ/wishlist, tư vấn và đánh giá. Xem [tích hợp FE–BE](fe-be-integration.md), [đơn hàng](orders.md), [mã giảm giá](promotions.md). Điểm thưởng và OAuth mới có schema, chưa bật nghiệp vụ. Bảng rà soát tiếp theo ghi các giới hạn SQL và lớp bảo vệ ứng dụng; không đồng nghĩa tính năng còn chưa triển khai.

### Những điểm cần lưu ý, chưa tự được DB bảo đảm

| Điểm rà soát | Hiện trạng | Cách xử lý khi viết backend |
|---|---|---|
| Đơn hàng và tổng tiền | DB kiểm tra `total = subtotal - discount_amount + shipping_fee`; `line_total` của từng dòng được tự tính. DB vẫn cho phép đơn không có dòng, hoặc subtotal khác tổng các dòng. | Tạo đơn/dòng hàng trong cùng transaction, bắt buộc ít nhất một dòng, tự lấy giá từ DB và tính tổng. |
| Trạng thái và lịch sử | Các giá trị status đều có CHECK, nhưng chưa có quy tắc chuyển trạng thái; status hiện tại có thể khác bản ghi history cuối. `delivered` chưa bắt buộc có delivered_at; không có CHECK yêu cầu đơn cancelled phải có cancel_reason. | Một service chuyển trạng thái, cập nhật status/mốc thời gian/history cùng transaction và kiểm tra chuyển trạng thái hợp lệ. |
| Tồn kho và đơn | Quantity không âm; movement sale phải âm và có order_id. DB chưa bảo đảm movement dùng đúng SKU của đơn hoặc số lượng bằng số lượng bán. `InventoryService::orderMovement` đã xử lý sale/return/damaged gắn đơn trong transaction. | OrderStatusService và InventoryService khóa đơn/lô, trừ FEFO khi confirmed, cập nhật tồn/ledger cùng transaction; new chưa giữ kho. |
| Coupon | Có giới hạn/counter, FK khớp coupon của đơn, một usage/đơn. DB chưa tự kiểm tra coupon đang hoạt động/còn hạn/min_order, giới hạn từng khách, hoặc used_count bằng số usage. | Khóa coupon khi áp dụng; tính giảm giá phía server, ghi usage và tăng counter cùng transaction. Chốt chính sách khách vãng lai và hoàn lượt khi hủy. |
| Coupon của khách có tài khoản | FK ghép kiểm tra user khi user_id có giá trị, nhưng vì cho phép guest, usage.user_id NULL vẫn có thể đi cùng đơn có user_id. | Lấy user_id từ chính đơn, không nhận chủ sử dụng coupon từ client; giữ usage và order đồng nhất. |
| Điểm thưởng | Balance không âm, ledger có dấu và chủ đơn hợp lệ, nhưng balance chưa tự bằng tổng ledger; chưa chặn thưởng nhiều lần cho một đơn hoặc một review. Lý do review chưa có review_id để truy ngược trực tiếp. | Khóa user; cập nhật số dư/ledger cùng transaction; chống ghi thưởng lặp. Nếu bật thưởng review, bổ sung liên kết review và khóa chống trùng phù hợp. |
| Danh mục và SKU | DB chặn danh mục tự làm cha và trigger hai cấp chặn vòng lặp/cấp sâu; DB chưa bắt buộc sản phẩm có SKU. CatalogService kiểm tra SKU hoạt động. | Dùng luồng quản lý danh mục/sản phẩm thống nhất; bảo đảm không tạo chu trình và sản phẩm bán được có SKU hoạt động. |
| Đánh giá của khách vãng lai | Review bắt buộc user_id thuộc đúng đơn, nên đơn guest không thể có review theo cơ chế hiện tại. | Đây là chính sách hiện tại: chỉ tài khoản mua hàng được đánh giá. Nếu muốn guest đánh giá hoặc nhận đơn về tài khoản, cần thêm quy trình xác minh. |
| OAuth | Có bảng danh tính Google/Facebook nhưng chưa có luồng đăng nhập OAuth. users.password vẫn NOT NULL. | Thiết kế cách tạo tài khoản OAuth tương thích Laravel trước khi tích hợp; không coi bảng OAuth là chức năng đăng nhập đã hoạt động. |
| Thời gian và xác thực | Bảng nghiệp vụ thường dùng timestamptz; users/auth có một số timestamp không timezone theo skeleton Laravel. created_at/updated_at ở nhiều bảng cho phép NULL. Token Sanctum dùng quan hệ polymorphic, không có FK trực tiếp tới users. | Quy ước thời gian UTC, dùng Eloquent ghi timestamps; chuẩn hóa email khi đặt lại mật khẩu và thu hồi token khi vô hiệu hóa/xóa user. |
| Nhật ký và tư vấn | Các model log ngăn sửa/xóa qua model, nhưng SQL trực tiếp vẫn có thể sửa. Role người xử lý tư vấn và handled_at không được DB kiểm tra đầy đủ. | Ghi qua service/model, kiểm tra quyền/assignee và trạng thái, bảo vệ luồng ghi nhật ký. |

Các điểm này phân biệt giới hạn SQL, lớp bảo vệ đã có và phần chưa bật như điểm/OAuth, không phải lý do bỏ các bảng đã có. Không cần thêm bảng payment để giải quyết chúng.

## 2. Quy ước đọc tài liệu

- `PRIMARY KEY`/PK: khóa chính nhận diện một dòng; `FOREIGN KEY`/FK: liên kết tới dòng của bảng khác.
- `UNIQUE`: không cho dữ liệu trùng theo cột hoặc tổ hợp cột. Partial unique chỉ áp dụng các dòng thỏa điều kiện WHERE.
- `CHECK`: quy tắc DB kiểm tra khi ghi dữ liệu. Không thay thế kiểm tra quyền truy cập hoặc toàn bộ nghiệp vụ.
- Trong cột **Định nghĩa PostgreSQL**, có `NOT NULL` là bắt buộc; nếu không có `NOT NULL` thì được phép NULL. `DEFAULT` là giá trị tự điền khi bỏ qua cột lúc INSERT.
- UUID thường tự sinh bằng `gen_random_uuid()`. Bigint ID có sequence tự tăng; default sequence được ghi ngay trong bảng mô tả bên dưới.
- Tiền dùng VND nguyên, thường là `numeric(12,0)`. Coupon phần trăm dùng `numeric(12,2)` để hỗ trợ tỷ lệ lẻ; backend phải thống nhất cách làm tròn giảm giá về VND.
- `*_path`/`storage_path`/`image_paths` lưu object key trong S3/MinIO/R2, không lưu URL ký tạm thời. Giữ object key không tự bảo đảm file ảnh còn tồn tại hoặc không bị ghi đè.
- `created_at`/`updated_at` do Eloquent quản lý khi model có timestamps; SQL trực tiếp không tự cập nhật updated_at. Các log thường chỉ có created_at.
- `CASCADE`: xóa dữ liệu con; `SET NULL`: giữ dữ liệu con, bỏ liên kết; `RESTRICT`: chặn xóa khi còn dữ liệu tham chiếu. FK không kiểm tra is_active, quyền truy cập hoặc trình tự nghiệp vụ.
- Mỗi bảng bên dưới có mô tả đầy đủ các cột. Mục chi tiết SQL chứa CHECK, PK, UNIQUE, FK và index hiện có để tra cứu chính xác; đó là trích đoạn tham chiếu, không phải script migration/import độc lập.

## 3. Danh sách bảng nền

Bảng dưới giữ 29 bảng của mốc nền 12/10. Ba bảng bổ sung checkout_requests, guest_order_access và contact_requests được mô tả đầy đủ tại mục 0; tổng sau đủ migrations là 32 bảng và 1 view.

| Nhóm | Các bảng |
|---|---|
| Tài khoản và địa chỉ | users, user_oauth_accounts, addresses |
| Xác thực kỹ thuật | password_reset_tokens, personal_access_tokens |
| Danh mục sản phẩm | brands, categories, products, product_variants, product_images |
| Kho | inventory_batches, inventory_movements |
| Cài đặt | shop_settings (mới ở giai đoạn 3) |
| Giỏ và yêu thích | carts, cart_items, wishlists |
| Coupon | coupons, coupon_usages |
| Đơn hàng | orders, order_items, order_status_history |
| Điểm và đánh giá | loyalty_transactions, reviews |
| Nội dung, tư vấn, quản trị | banners, posts, contact_messages, audit_logs |
| Hạ tầng Laravel | migrations, failed_jobs |
| View, không phải bảng | product_review_stats |

### Quan hệ chính

```mermaid
erDiagram
    users ||--o{ addresses : owns
    users o|--o{ orders : places
    users o|--o| carts : owns
    carts ||--o{ cart_items : contains
    products ||--o{ product_variants : has
    product_variants ||--o{ cart_items : selected
    product_variants ||--o{ inventory_batches : stocked
    inventory_batches ||--o{ inventory_movements : records
    orders ||--o{ order_items : contains
    product_variants ||--o{ order_items : purchased
    orders ||--o{ order_status_history : records
    coupons o|--o{ orders : applied
    orders ||--o| coupon_usages : records
    users ||--o{ loyalty_transactions : records
    users ||--o{ reviews : writes
    order_items ||--o{ reviews : verifies
    products ||--o{ reviews : receives
```

Sơ đồ mô tả quan hệ chính; các FK ghép và trường nullable được giải thích ở từng bảng. Bảng orders có thể chưa có dòng ở mức DB, dù nghiệp vụ checkout sẽ bắt buộc có.

## 4. Chi tiết bảng nền — snapshot 12/10/2026

### 4.1. `users`

Tài khoản, hồ sơ khách hàng và quyền quản trị.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `bigint NOT NULL DEFAULT nextval('public.users_id_seq'::regclass)` | Định danh dòng. |
| `name` | `character varying(255) NOT NULL` | Tên tài khoản, dùng thay full_name của SQL gốc. |
| `email` | `public.citext NOT NULL` | Địa chỉ email. |
| `email_verified_at` | `timestamp(0) without time zone` | Thời điểm xác thực email, nullable. |
| `password` | `character varying(255) NOT NULL` | Hash Laravel. Sau migration 2026_11_19, khách Google có thể để NULL. |
| `remember_token` | `character varying(100)` | Token phục vụ nhớ đăng nhập Laravel, nullable. |
| `created_at` | `timestamp(0) without time zone` | Thời điểm tạo. |
| `updated_at` | `timestamp(0) without time zone` | Thời điểm cập nhật gần nhất. |
| `role` | `character varying(20) DEFAULT 'customer'::character varying NOT NULL` | customer/staff/admin; nguồn phân quyền duy nhất. |
| `is_active` | `boolean DEFAULT true NOT NULL` | Cờ cho phép hoạt động; không phải cơ chế soft delete. |
| `phone` | `character varying(20)` | Số điện thoại. |
| `avatar_path` | `character varying(1024)` | Object key avatar. |
| `last_login_at` | `timestamp(0) with time zone` | Thời điểm đăng nhập gần nhất. |
| `gender` | `character varying(10)` | female/male/other hoặc NULL. |
| `birthday` | `date` | Ngày sinh. |
| `skin_type` | `character varying(30)` | Loại da trong hồ sơ, văn bản tự do hiện chưa có enum. |
| `loyalty_points` | `integer DEFAULT 0 NOT NULL` | Số dư điểm hiện tại, không âm; phải đồng bộ với ledger. |
| `skin_concerns` | `text[] DEFAULT '{}'::text[] NOT NULL` | Mối quan tâm về da, PostgreSQL TEXT[]. |

**Quan hệ và quy tắc:** Email unique không phân biệt hoa/thường; phone unique khi có giá trị. Role chỉ customer/staff/admin; admin/staff hoạt động vào Filament theo Policy, Horizon chỉ admin hoạt động (nền phân quyền cập nhật 11/10/2026, không đổi schema). Gender có CHECK, loyalty_points >= 0. Không dùng is_admin song song. User có review hoặc ledger điểm không xóa cứng được; dùng is_active=false.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của users</summary>

```sql
CONSTRAINT users_gender_check CHECK (((gender IS NULL) OR ((gender)::text = ANY ((ARRAY['female'::character varying, 'male'::character varying, 'other'::character varying])::text[]))));
CONSTRAINT users_points_check CHECK ((loyalty_points >= 0));
CONSTRAINT users_role_check CHECK (((role)::text = ANY ((ARRAY['customer'::character varying, 'staff'::character varying, 'admin'::character varying])::text[])));
ADD CONSTRAINT users_email_unique UNIQUE (email);
ADD CONSTRAINT users_phone_unique UNIQUE (phone);
ADD CONSTRAINT users_pkey PRIMARY KEY (id);
CREATE INDEX users_role_index ON public.users USING btree (role);
``` 

</details>

### 4.2. `user_oauth_accounts`

Liên kết tài khoản với danh tính Google/Facebook.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `uuid DEFAULT gen_random_uuid() NOT NULL` | Định danh dòng. |
| `user_id` | `bigint NOT NULL` | Tài khoản liên quan. |
| `provider` | `character varying(30) NOT NULL` | Nhà cung cấp OAuth: google hoặc facebook. |
| `provider_id` | `character varying(150) NOT NULL` | Định danh người dùng tại nhà cung cấp OAuth. |
| `created_at` | `timestamp(0) with time zone` | Thời điểm tạo. |
| `updated_at` | `timestamp(0) with time zone` | Thời điểm cập nhật gần nhất. |

**Quan hệ và quy tắc:** Unique (provider,provider_id) và (user_id,provider). Provider_id không rỗng; chỉ google/facebook. Xóa user xóa các liên kết. Luồng Google dùng bảng này khi được cấu hình. Facebook chưa có luồng đăng nhập. Xem [cấu hình Google](fe-be-integration.md#đăng-nhập-google-cho-khách-hàng).

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của user_oauth_accounts</summary>

```sql
CONSTRAINT oauth_provider_check CHECK ((((provider)::text = ANY ((ARRAY['google'::character varying, 'facebook'::character varying])::text[])) AND (btrim((provider_id)::text) <> ''::text)));
ADD CONSTRAINT user_oauth_accounts_pkey PRIMARY KEY (id);
ADD CONSTRAINT user_oauth_accounts_provider_provider_id_unique UNIQUE (provider, provider_id);
ADD CONSTRAINT user_oauth_accounts_user_id_provider_unique UNIQUE (user_id, provider);
ADD CONSTRAINT user_oauth_accounts_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;
``` 

</details>

### 4.3. `addresses`

Sổ địa chỉ của tài khoản.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `uuid DEFAULT gen_random_uuid() NOT NULL` | Định danh dòng. |
| `user_id` | `bigint NOT NULL` | Tài khoản liên quan. |
| `label` | `character varying(50)` | Nhãn địa chỉ, ví dụ Nhà riêng/Công ty. |
| `receiver_name` | `character varying(150) NOT NULL` | Tên người nhận. |
| `phone` | `character varying(20) NOT NULL` | Số điện thoại. |
| `province` | `character varying(100) NOT NULL` | Tỉnh/thành phố dạng văn bản. |
| `district` | `character varying(100)` | Quận/huyện, tùy chọn. |
| `ward` | `character varying(100) NOT NULL` | Phường/xã dạng văn bản. |
| `street` | `character varying(255) NOT NULL` | Số nhà/đường/chi tiết địa chỉ. |
| `is_default` | `boolean DEFAULT false NOT NULL` | Địa chỉ mặc định của tài khoản. |
| `created_at` | `timestamp(0) with time zone` | Thời điểm tạo. |
| `updated_at` | `timestamp(0) with time zone` | Thời điểm cập nhật gần nhất. |

**Quan hệ và quy tắc:** Tối đa một địa chỉ is_default=true mỗi user; không bắt buộc phải có địa chỉ mặc định. Tên/phone/province/ward/street không rỗng; district nullable nhưng nếu có không rỗng. Xóa user xóa sổ địa chỉ. Đơn dùng snapshot, không có address_id FK nên thay/xóa địa chỉ không sửa địa chỉ trong đơn.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của addresses</summary>

```sql
CONSTRAINT addresses_content_check CHECK (((btrim((receiver_name)::text) <> ''::text) AND (btrim((phone)::text) <> ''::text) AND (btrim((province)::text) <> ''::text) AND (btrim((ward)::text) <> ''::text) AND (btrim((street)::text) <> ''::text) AND ((district IS NULL) OR (btrim((district)::text) <> ''::text))));
ADD CONSTRAINT addresses_pkey PRIMARY KEY (id);
ADD CONSTRAINT addresses_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;
CREATE UNIQUE INDEX addresses_one_default_idx ON public.addresses USING btree (user_id) WHERE is_default;
CREATE INDEX addresses_user_id_index ON public.addresses USING btree (user_id);
``` 

</details>

### 4.4. `password_reset_tokens`

Token đặt lại mật khẩu của Laravel.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `email` | `character varying(255) NOT NULL` | Email nhận yêu cầu đặt lại mật khẩu; khóa chính, chưa phải CITEXT. |
| `token` | `character varying(255) NOT NULL` | Hash token; không lưu token bí mật gốc. |
| `created_at` | `timestamp(0) without time zone` | Thời điểm tạo. |

**Quan hệ và quy tắc:** PK email: một token đang lưu cho mỗi email. Không có user_id FK hoặc cột expires_at; Laravel kiểm tra thời hạn dựa created_at và cấu hình password broker. Chuẩn hóa email nhất quán do users.email là CITEXT còn cột này là varchar.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của password_reset_tokens</summary>

```sql
ADD CONSTRAINT password_reset_tokens_pkey PRIMARY KEY (email);
``` 

</details>

### 4.5. `personal_access_tokens`

Token API Sanctum.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `bigint NOT NULL DEFAULT nextval('public.personal_access_tokens_id_seq'::regclass)` | Định danh dòng. |
| `tokenable_type` | `character varying(255) NOT NULL` | Tên lớp model sở hữu token Sanctum. |
| `tokenable_id` | `bigint NOT NULL` | ID model sở hữu token Sanctum. |
| `name` | `character varying(255) NOT NULL` | Tên/nhãn nhận diện token. |
| `token` | `character varying(64) NOT NULL` | Hash token; không lưu token bí mật gốc. |
| `abilities` | `text` | Các quyền token Sanctum dạng JSON trong cột text. |
| `last_used_at` | `timestamp(0) without time zone` | Lần dùng token gần nhất. |
| `expires_at` | `timestamp(0) without time zone` | Thời điểm token hết hạn, nullable. |
| `created_at` | `timestamp(0) without time zone` | Thời điểm tạo. |
| `updated_at` | `timestamp(0) without time zone` | Thời điểm cập nhật gần nhất. |

**Quan hệ và quy tắc:** Token hash unique; tokenable_type/tokenable_id là quan hệ polymorphic có index, không phải FK trực tiếp. Cần thu hồi/xóa token qua auth service khi cần, DB không cascade token theo users. TTL/quyền truy cập do Sanctum và cấu hình auth kiểm tra.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của personal_access_tokens</summary>

```sql
ADD CONSTRAINT personal_access_tokens_pkey PRIMARY KEY (id);
ADD CONSTRAINT personal_access_tokens_token_unique UNIQUE (token);
CREATE INDEX personal_access_tokens_expires_at_index ON public.personal_access_tokens USING btree (expires_at);
CREATE INDEX personal_access_tokens_tokenable_type_tokenable_id_index ON public.personal_access_tokens USING btree (tokenable_type, tokenable_id);
``` 

</details>

### 4.6. `brands`

Thương hiệu sản phẩm.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `bigint NOT NULL DEFAULT nextval('public.brands_id_seq'::regclass)` | Định danh dòng. |
| `name` | `character varying(150) NOT NULL` | Tên hiển thị. |
| `slug` | `character varying(160) NOT NULL` | Định danh URL dễ đọc. |
| `logo_path` | `character varying(1024)` | Object key logo thương hiệu. |
| `country` | `character varying(80)` | Quốc gia thương hiệu. |
| `description` | `text` | Mô tả chi tiết. |
| `is_active` | `boolean DEFAULT true NOT NULL` | Cờ cho phép hoạt động; không phải cơ chế soft delete. |
| `created_at` | `timestamp(0) with time zone` | Thời điểm tạo. |
| `updated_at` | `timestamp(0) with time zone` | Thời điểm cập nhật gần nhất. |

**Quan hệ và quy tắc:** Name và slug unique. Product tham chiếu brand bằng RESTRICT: còn sản phẩm thì không xóa brand. Có thể tắt is_active.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của brands</summary>

```sql
ADD CONSTRAINT brands_name_unique UNIQUE (name);
ADD CONSTRAINT brands_pkey PRIMARY KEY (id);
ADD CONSTRAINT brands_slug_unique UNIQUE (slug);
``` 

</details>

### 4.7. `categories`

Danh mục phân cấp; mỗi sản phẩm hiện có một danh mục chính.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `bigint NOT NULL DEFAULT nextval('public.categories_id_seq'::regclass)` | Định danh dòng. |
| `parent_id` | `bigint` | Danh mục cha, NULL là danh mục gốc. |
| `name` | `character varying(150) NOT NULL` | Tên hiển thị. |
| `slug` | `character varying(160) NOT NULL` | Định danh URL dễ đọc. |
| `sort_order` | `integer DEFAULT 0 NOT NULL` | Thứ tự hiển thị, số nhỏ đứng trước. |
| `is_active` | `boolean DEFAULT true NOT NULL` | Cờ cho phép hoạt động; không phải cơ chế soft delete. |
| `created_at` | `timestamp(0) with time zone` | Thời điểm tạo. |
| `updated_at` | `timestamp(0) with time zone` | Thời điểm cập nhật gần nhất. |

**Quan hệ và quy tắc:** Slug unique, sort_order >= 0; parent_id khác chính id. Xóa cha đưa parent_id các danh mục con về NULL. Còn product tham chiếu thì chặn xóa danh mục. Chu trình nhiều cấp phải được kiểm soát ở backend; không có pivot đa danh mục.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của categories</summary>

```sql
CONSTRAINT categories_parent_check CHECK (((parent_id IS NULL) OR (parent_id <> id)));
CONSTRAINT categories_sort_check CHECK ((sort_order >= 0));
ADD CONSTRAINT categories_pkey PRIMARY KEY (id);
ADD CONSTRAINT categories_slug_unique UNIQUE (slug);
ADD CONSTRAINT categories_parent_id_foreign FOREIGN KEY (parent_id) REFERENCES public.categories(id) ON DELETE SET NULL;
CREATE INDEX categories_parent_id_sort_order_index ON public.categories USING btree (parent_id, sort_order);
``` 

</details>

### 4.8. `products`

Thông tin chung của sản phẩm; giá bán nằm ở SKU.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `uuid DEFAULT gen_random_uuid() NOT NULL` | Định danh dòng. |
| `brand_id` | `bigint` | Thương hiệu chính, có thể NULL. |
| `category_id` | `bigint` | Danh mục chính, có thể NULL; chưa có đa danh mục. |
| `name` | `character varying(255) NOT NULL` | Tên hiển thị. |
| `slug` | `character varying(280) NOT NULL` | Định danh URL dễ đọc. |
| `short_desc` | `character varying(500)` | Mô tả ngắn. |
| `description` | `text` | Mô tả chi tiết. |
| `how_to_use` | `text` | Hướng dẫn sử dụng. |
| `ingredients_raw` | `text` | Thành phần dạng văn bản. |
| `attributes` | `jsonb DEFAULT '{}'::jsonb NOT NULL` | Thuộc tính mở rộng JSONB object. |
| `origin_country` | `character varying(80)` | Xuất xứ sản phẩm. |
| `cosmetic_reg_no` | `character varying(100)` | Số đăng ký/công bố mỹ phẩm. |
| `is_active` | `boolean DEFAULT true NOT NULL` | Cờ cho phép hoạt động; không phải cơ chế soft delete. |
| `is_featured` | `boolean DEFAULT false NOT NULL` | Cờ sản phẩm nổi bật. |
| `created_at` | `timestamp(0) with time zone` | Thời điểm tạo. |
| `updated_at` | `timestamp(0) with time zone` | Thời điểm cập nhật gần nhất. |
| `skin_types` | `text[] DEFAULT '{}'::text[] NOT NULL` | Danh sách loại da phù hợp, PostgreSQL TEXT[]. |

**Quan hệ và quy tắc:** Slug unique; attributes phải là JSON object. Brand/category tùy chọn nhưng có FK. Có GIN index cho tên theo trigram, attributes và skin_types. Product có dòng đơn/review/tư vấn không xóa cứng được; cascade variant/ảnh khi xóa chỉ thành công nếu không vướng các FK bảo vệ. Không có CHECK yêu cầu ít nhất một SKU.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của products</summary>

```sql
CONSTRAINT products_attributes_check CHECK ((jsonb_typeof(attributes) = 'object'::text));
ADD CONSTRAINT products_pkey PRIMARY KEY (id);
ADD CONSTRAINT products_slug_unique UNIQUE (slug);
ADD CONSTRAINT products_brand_id_foreign FOREIGN KEY (brand_id) REFERENCES public.brands(id) ON DELETE RESTRICT;
ADD CONSTRAINT products_category_id_foreign FOREIGN KEY (category_id) REFERENCES public.categories(id) ON DELETE RESTRICT;
CREATE INDEX products_attributes_idx ON public.products USING gin (attributes);
CREATE INDEX products_brand_id_index ON public.products USING btree (brand_id);
CREATE INDEX products_category_id_index ON public.products USING btree (category_id);
CREATE INDEX products_is_active_is_featured_index ON public.products USING btree (is_active, is_featured);
CREATE INDEX products_name_trgm_idx ON public.products USING gin (name public.gin_trgm_ops);
CREATE INDEX products_skin_types_idx ON public.products USING gin (skin_types);
``` 

</details>

### 4.9. `product_variants`

SKU/biến thể là đơn vị định giá và theo dõi kho.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `uuid DEFAULT gen_random_uuid() NOT NULL` | Định danh dòng. |
| `product_id` | `uuid NOT NULL` | Sản phẩm liên quan. |
| `sku` | `character varying(80) NOT NULL` | Mã SKU. |
| `barcode` | `character varying(50)` | Mã vạch, có index nhưng không unique. |
| `name` | `character varying(150) NOT NULL` | Tên hiển thị. |
| `option_values` | `jsonb DEFAULT '{}'::jsonb NOT NULL` | Lựa chọn SKU dạng JSONB object, ví dụ dung tích/màu. |
| `price` | `numeric(12,0) NOT NULL` | Giá bán VND hiện tại. |
| `compare_price` | `numeric(12,0)` | Giá tham chiếu, nếu có phải từ price trở lên. |
| `cost_price` | `numeric(12,0)` | Giá vốn tham khảo VND. |
| `weight_gram` | `integer` | Khối lượng theo gram. |
| `is_active` | `boolean DEFAULT true NOT NULL` | Cờ cho phép hoạt động; không phải cơ chế soft delete. |
| `created_at` | `timestamp(0) with time zone` | Thời điểm tạo. |
| `updated_at` | `timestamp(0) with time zone` | Thời điểm cập nhật gần nhất. |

**Quan hệ và quy tắc:** SKU unique; option_values phải là JSON object. Price/cost/weight không âm, compare_price >= price nếu có. Barcode không unique. Có UNIQUE(id,product_id) phục vụ FK ghép ảnh, tư vấn và dòng đơn. SKU được giỏ, lô hoặc dòng đơn tham chiếu không xóa cứng được.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của product_variants</summary>

```sql
CONSTRAINT variants_options_check CHECK ((jsonb_typeof(option_values) = 'object'::text));
CONSTRAINT variants_values_check CHECK (((price >= (0)::numeric) AND ((compare_price IS NULL) OR (compare_price >= price)) AND ((cost_price IS NULL) OR (cost_price >= (0)::numeric)) AND ((weight_gram IS NULL) OR (weight_gram >= 0))));
ADD CONSTRAINT product_variants_pkey PRIMARY KEY (id);
ADD CONSTRAINT product_variants_sku_unique UNIQUE (sku);
ADD CONSTRAINT variants_id_product_unique UNIQUE (id, product_id);
ADD CONSTRAINT product_variants_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE CASCADE;
CREATE INDEX product_variants_barcode_index ON public.product_variants USING btree (barcode);
CREATE INDEX product_variants_product_id_index ON public.product_variants USING btree (product_id);
``` 

</details>

### 4.10. `product_images`

Ảnh của sản phẩm, tùy chọn gắn một SKU cụ thể.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `uuid DEFAULT gen_random_uuid() NOT NULL` | Định danh dòng. |
| `product_id` | `uuid NOT NULL` | Sản phẩm liên quan. |
| `variant_id` | `uuid` | SKU/biến thể sản phẩm liên quan. |
| `storage_path` | `character varying(1024) NOT NULL` | Object key ảnh sản phẩm/SKU. |
| `alt_text` | `character varying(255)` | Mô tả ảnh cho khả năng truy cập. |
| `sort_order` | `integer DEFAULT 0 NOT NULL` | Thứ tự hiển thị, số nhỏ đứng trước. |
| `created_at` | `timestamp(0) with time zone` | Thời điểm tạo. |
| `updated_at` | `timestamp(0) with time zone` | Thời điểm cập nhật gần nhất. |

**Quan hệ và quy tắc:** Sort_order >= 0. FK ghép bảo đảm variant thuộc product. Xóa variant chỉ đưa variant_id về NULL, giữ ảnh/product; xóa product cascade ảnh nếu việc xóa product được phép. Xóa record không tự xóa object S3.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của product_images</summary>

```sql
CONSTRAINT images_sort_check CHECK ((sort_order >= 0));
ADD CONSTRAINT product_images_pkey PRIMARY KEY (id);
ADD CONSTRAINT images_variant_product_fk FOREIGN KEY (variant_id, product_id) REFERENCES public.product_variants(id, product_id) ON DELETE SET NULL (variant_id);
ADD CONSTRAINT product_images_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE CASCADE;
CREATE INDEX product_images_product_id_sort_order_index ON public.product_images USING btree (product_id, sort_order);
CREATE INDEX product_images_variant_id_index ON public.product_images USING btree (variant_id);
``` 

</details>

### 4.11. `inventory_batches`

Lô tồn kho cho SKU, có hạn sử dụng.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `uuid DEFAULT gen_random_uuid() NOT NULL` | Định danh dòng. |
| `variant_id` | `uuid NOT NULL` | SKU/biến thể sản phẩm liên quan. |
| `batch_code` | `character varying(80) NOT NULL` | Mã lô, duy nhất trong cùng SKU. |
| `quantity` | `integer DEFAULT 0 NOT NULL` | Số lượng tồn hiện tại của lô, >= 0; cập nhật cùng movement. |
| `mfg_date` | `date` | Ngày sản xuất, tùy chọn. |
| `expiry_date` | `date NOT NULL` | Hạn sử dụng, bắt buộc. |
| `import_price` | `numeric(12,0)` | Giá nhập trên đơn vị của lô. |
| `received_at` | `timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL` | Thời điểm nhận lô. |
| `created_at` | `timestamp(0) with time zone` | Thời điểm tạo. |
| `updated_at` | `timestamp(0) with time zone` | Thời điểm cập nhật gần nhất. |

**Quan hệ và quy tắc:** Unique (variant_id,batch_code); quantity >= 0, import_price >= 0 nếu có, expiry_date >= mfg_date nếu có ngày sản xuất. Expiry_date bắt buộc. UNIQUE(id,variant_id) phục vụ FK ghép dòng đơn. Lô có movement/dòng đơn không xóa cứng được. Việc loại lô hết hạn và chọn FEFO chưa tự xảy ra trong DB.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của inventory_batches</summary>

```sql
CONSTRAINT batches_values_check CHECK (((quantity >= 0) AND ((import_price IS NULL) OR (import_price >= (0)::numeric)) AND ((mfg_date IS NULL) OR (expiry_date >= mfg_date))));
ADD CONSTRAINT batches_id_variant_unique UNIQUE (id, variant_id);
ADD CONSTRAINT inventory_batches_pkey PRIMARY KEY (id);
ADD CONSTRAINT inventory_batches_variant_id_batch_code_unique UNIQUE (variant_id, batch_code);
ADD CONSTRAINT inventory_batches_variant_id_foreign FOREIGN KEY (variant_id) REFERENCES public.product_variants(id) ON DELETE RESTRICT;
CREATE INDEX inventory_batches_variant_id_expiry_date_index ON public.inventory_batches USING btree (variant_id, expiry_date);
``` 

</details>

### 4.12. `inventory_movements`

Nhật ký biến động số lượng theo lô, có thể liên kết đơn.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `bigint NOT NULL DEFAULT nextval('public.inventory_movements_id_seq'::regclass)` | Định danh dòng. |
| `batch_id` | `uuid NOT NULL` | Lô kho liên quan. |
| `change_qty` | `integer NOT NULL` | Biến động kho có dấu: dương cộng, âm trừ. |
| `reason` | `character varying(30) NOT NULL` | import/export/sale/return/damaged/adjust. |
| `note` | `text` | Ghi chú. |
| `created_by` | `bigint` | User thực hiện biến động kho, có thể NULL. |
| `created_at` | `timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL` | Thời điểm tạo. |
| `order_id` | `uuid` | Đơn hàng liên quan. |
| `operation_key` | `character varying(160) NOT NULL` | Khóa chống ghi movement lặp; UNIQUE inventory_operation_unique. Log cũ backfill legacy:inventory:&lt;id&gt;. |

**Quan hệ và quy tắc:** Change_qty khác 0; import/return dương, export/sale/damaged âm, adjust hai chiều. Sale bắt buộc order_id. Batch/order RESTRICT, actor SET NULL khi xóa user. Không có order_item_id: không tự xác minh SKU/lô thuộc dòng đơn và không tự cập nhật quantity. Model hạn chế sửa/xóa nhưng raw SQL vẫn sửa được.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của inventory_movements</summary>

```sql
CONSTRAINT movements_qty_check CHECK (((change_qty <> 0) AND (((reason)::text <> ALL ((ARRAY['import'::character varying, 'return'::character varying])::text[])) OR (change_qty > 0)) AND (((reason)::text <> ALL ((ARRAY['export'::character varying, 'sale'::character varying, 'damaged'::character varying])::text[])) OR (change_qty < 0))));
CONSTRAINT movements_reason_check CHECK (((reason)::text = ANY ((ARRAY['import'::character varying, 'export'::character varying, 'sale'::character varying, 'return'::character varying, 'damaged'::character varying, 'adjust'::character varying])::text[])));
CONSTRAINT movements_sale_order_check CHECK ((((reason)::text <> 'sale'::text) OR (order_id IS NOT NULL)));
ADD CONSTRAINT inventory_movements_pkey PRIMARY KEY (id);
ADD CONSTRAINT inventory_operation_unique UNIQUE (operation_key);
ADD CONSTRAINT inventory_movements_batch_id_foreign FOREIGN KEY (batch_id) REFERENCES public.inventory_batches(id) ON DELETE RESTRICT;
ADD CONSTRAINT inventory_movements_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;
ADD CONSTRAINT inventory_movements_order_id_foreign FOREIGN KEY (order_id) REFERENCES public.orders(id) ON DELETE RESTRICT;
CREATE INDEX inventory_movements_batch_id_created_at_index ON public.inventory_movements USING btree (batch_id, created_at);
CREATE INDEX inventory_movements_created_by_index ON public.inventory_movements USING btree (created_by);
CREATE INDEX inventory_movements_order_id_index ON public.inventory_movements USING btree (order_id);
``` 

</details>

### 4.13. `carts`

Giỏ của tài khoản hoặc khách vãng lai.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `uuid DEFAULT gen_random_uuid() NOT NULL` | Định danh dòng. |
| `user_id` | `bigint` | Chủ giỏ có tài khoản; NULL nếu giỏ guest. |
| `session_id` | `character varying(64)` | Hash SHA-256 của token giỏ guest; không phải phiên đăng nhập Laravel. |
| `created_at` | `timestamp(0) with time zone` | Thời điểm tạo. |
| `updated_at` | `timestamp(0) with time zone` | Thời điểm cập nhật gần nhất. |

**Quan hệ và quy tắc:** Đúng một chủ: user_id hoặc session_id, không được cả hai/không có cả hai. Partial unique bảo đảm tối đa một giỏ/user hoặc hash guest. Session_id là 64 ký tự hex thường SHA-256, không phải raw cookie. Xóa user cascade giỏ và dòng giỏ. Merge/đổi chủ khi đăng nhập phải làm ở service.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của carts</summary>

```sql
CONSTRAINT carts_owner_check CHECK (((user_id IS NOT NULL) <> (session_id IS NOT NULL)));
CONSTRAINT carts_session_check CHECK (((session_id IS NULL) OR ((session_id)::text ~ '^[a-f0-9]{64}$'::text)));
ADD CONSTRAINT carts_pkey PRIMARY KEY (id);
ADD CONSTRAINT carts_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;
CREATE UNIQUE INDEX carts_one_guest_idx ON public.carts USING btree (session_id) WHERE (session_id IS NOT NULL);
CREATE UNIQUE INDEX carts_one_user_idx ON public.carts USING btree (user_id) WHERE (user_id IS NOT NULL);
``` 

</details>

### 4.14. `cart_items`

Các SKU và số lượng trong giỏ.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `uuid DEFAULT gen_random_uuid() NOT NULL` | Định danh dòng. |
| `cart_id` | `uuid NOT NULL` | Giỏ hàng chứa dòng này. |
| `variant_id` | `uuid NOT NULL` | SKU/biến thể sản phẩm liên quan. |
| `quantity` | `integer NOT NULL` | Số lượng khách muốn mua; > 0; giỏ không tự giữ kho. |
| `created_at` | `timestamp(0) with time zone` | Thời điểm tạo. |
| `updated_at` | `timestamp(0) with time zone` | Thời điểm cập nhật gần nhất. |

**Quan hệ và quy tắc:** Quantity > 0; unique (cart_id,variant_id). Xóa giỏ cascade dòng giỏ; SKU đang ở giỏ bị chặn xóa. Không lưu giá, không tự kiểm tra SKU hoạt động/tồn kho, không giữ kho: checkout đọc lại giá và kiểm tra khả dụng.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của cart_items</summary>

```sql
CONSTRAINT cart_items_qty_check CHECK ((quantity > 0));
ADD CONSTRAINT cart_items_cart_id_variant_id_unique UNIQUE (cart_id, variant_id);
ADD CONSTRAINT cart_items_pkey PRIMARY KEY (id);
ADD CONSTRAINT cart_items_cart_id_foreign FOREIGN KEY (cart_id) REFERENCES public.carts(id) ON DELETE CASCADE;
ADD CONSTRAINT cart_items_variant_id_foreign FOREIGN KEY (variant_id) REFERENCES public.product_variants(id) ON DELETE RESTRICT;
CREATE INDEX cart_items_variant_id_index ON public.cart_items USING btree (variant_id);
``` 

</details>

### 4.15. `wishlists`

Sản phẩm yêu thích của tài khoản.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `user_id` | `bigint NOT NULL` | Tài khoản liên quan. |
| `product_id` | `uuid NOT NULL` | Sản phẩm liên quan. |
| `created_at` | `timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL` | Thời điểm tạo. |

**Quan hệ và quy tắc:** PK ghép (user_id,product_id), không có id riêng/updated_at. Xóa user hoặc product cascade các yêu thích. Không dùng wishlist guest ở schema hiện tại.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của wishlists</summary>

```sql
ADD CONSTRAINT wishlists_pkey PRIMARY KEY (user_id, product_id);
ADD CONSTRAINT wishlists_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE CASCADE;
ADD CONSTRAINT wishlists_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;
CREATE INDEX wishlists_product_id_index ON public.wishlists USING btree (product_id);
``` 

</details>

### 4.16. `coupons`

Cấu hình mã giảm giá, một mã trên mỗi đơn hiện tại.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `bigint NOT NULL DEFAULT nextval('public.coupons_id_seq'::regclass)` | Định danh dòng. |
| `code` | `public.citext NOT NULL` | Mã coupon, CITEXT không phân biệt hoa/thường. |
| `type` | `character varying(10) NOT NULL` | Loại giảm giá percent hoặc fixed. |
| `value` | `numeric(12,2) NOT NULL` | Tỷ lệ phần trăm hoặc số VND tùy type. |
| `max_discount` | `numeric(12,0)` | Trần giảm giá nếu cấu hình. |
| `min_order` | `numeric(12,0) DEFAULT '0'::numeric NOT NULL` | Giá trị hàng tối thiểu để áp coupon; backend kiểm tra. |
| `usage_limit` | `integer` | Tổng lượt tối đa, NULL là không giới hạn. |
| `per_user_limit` | `integer DEFAULT 1 NOT NULL` | Lượt tối đa mỗi tài khoản; backend kiểm tra. |
| `used_count` | `integer DEFAULT 0 NOT NULL` | Counter lượt sử dụng, phải đồng bộ với coupon_usages. |
| `starts_at` | `timestamp(0) with time zone` | Thời điểm bắt đầu hiệu lực, có thể không giới hạn. |
| `ends_at` | `timestamp(0) with time zone` | Thời điểm kết thúc hiệu lực, có thể không giới hạn. |
| `is_active` | `boolean DEFAULT true NOT NULL` | Cờ cho phép hoạt động; không phải cơ chế soft delete. |
| `created_at` | `timestamp(0) with time zone` | Thời điểm tạo. |
| `updated_at` | `timestamp(0) with time zone` | Thời điểm cập nhật gần nhất. |

**Quan hệ và quy tắc:** Code CITEXT unique và không rỗng. Percent > 0 tới 100; fixed là VND nguyên > 0. Min_order/max_discount không âm, các giới hạn dương, used_count từ 0 và không quá usage_limit nếu có. Ends_at >= starts_at khi cả hai có giá trị. CHECK không kiểm tra hiện tại còn hạn hoặc số usage thực tế. Coupon đã gắn đơn/usage bị RESTRICT khi xóa.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của coupons</summary>

```sql
CONSTRAINT coupons_dates_check CHECK (((starts_at IS NULL) OR (ends_at IS NULL) OR (ends_at >= starts_at)));
CONSTRAINT coupons_values_check CHECK (((btrim((code)::text) <> ''::text) AND ((type)::text = ANY ((ARRAY['percent'::character varying, 'fixed'::character varying])::text[])) AND (value > (0)::numeric) AND (((type)::text <> 'percent'::text) OR (value <= (100)::numeric)) AND (((type)::text <> 'fixed'::text) OR (value = trunc(value))) AND (min_order >= (0)::numeric) AND ((max_discount IS NULL) OR (max_discount >= (0)::numeric)) AND ((usage_limit IS NULL) OR (usage_limit > 0)) AND (per_user_limit > 0) AND (used_count >= 0) AND ((usage_limit IS NULL) OR (used_count <= usage_limit))));
ADD CONSTRAINT coupons_code_unique UNIQUE (code);
ADD CONSTRAINT coupons_pkey PRIMARY KEY (id);
CREATE INDEX coupons_is_active_ends_at_index ON public.coupons USING btree (is_active, ends_at);
``` 

</details>

### 4.17. `orders`

Đơn đặt hàng không có phương thức hoặc trạng thái thanh toán.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `uuid DEFAULT gen_random_uuid() NOT NULL` | Định danh dòng. |
| `order_code` | `character varying(30) NOT NULL` | Mã đơn hiển thị, duy nhất. |
| `user_id` | `bigint` | Tài khoản đặt đơn; NULL với guest hoặc tài khoản bị xóa theo FK. |
| `coupon_id` | `bigint` | Coupon liên quan. |
| `coupon_code` | `character varying(50)` | Snapshot mã coupon lúc đặt đơn. |
| `status` | `character varying(20) DEFAULT 'new'::character varying NOT NULL` | Trạng thái xử lý. |
| `receiver_name` | `character varying(150) NOT NULL` | Snapshot tên người nhận lúc đặt hàng. |
| `receiver_phone` | `character varying(20) NOT NULL` | Snapshot điện thoại người nhận. |
| `receiver_email` | `character varying(255)` | Snapshot email người nhận, tùy chọn. |
| `shipping_address` | `jsonb NOT NULL` | Snapshot địa chỉ JSONB: province/ward/street bắt buộc; district tùy chọn. |
| `customer_note` | `text` | Ghi chú khách hàng khi đặt đơn. |
| `subtotal` | `numeric(12,0) NOT NULL` | Tổng tiền hàng trước giảm, phải bằng tổng line_total ở service. |
| `discount_amount` | `numeric(12,0) DEFAULT '0'::numeric NOT NULL` | Tổng giảm giá VND, có thể gồm coupon và đổi điểm sau này. |
| `shipping_fee` | `numeric(12,0) DEFAULT '0'::numeric NOT NULL` | Phí vận chuyển VND. |
| `points_used` | `integer DEFAULT 0 NOT NULL` | Số điểm dùng cho đơn, mặc định 0. |
| `total` | `numeric(12,0) NOT NULL` | Giá trị đơn sau giảm và cộng vận chuyển; không phải trạng thái thanh toán. |
| `idempotency_key` | `uuid NOT NULL` | UUID của một lần đặt hàng, giữ nguyên khi retry. |
| `carrier` | `character varying(50)` | Đơn vị vận chuyển. |
| `tracking_code` | `character varying(80)` | Mã vận đơn. |
| `shipped_at` | `timestamp(0) with time zone` | Thời điểm gửi hàng. |
| `delivered_at` | `timestamp(0) with time zone` | Thời điểm giao hàng. |
| `cancel_reason` | `text` | Lý do hủy đơn. |
| `internal_note` | `text` | Ghi chú nội bộ. |
| `created_at` | `timestamp(0) with time zone` | Thời điểm tạo. |
| `updated_at` | `timestamp(0) with time zone` | Thời điểm cập nhật gần nhất. |

**Quan hệ và quy tắc:** Có snapshot người nhận/địa chỉ, coupon_code; user_id nullable cho guest. Order_code và idempotency_key unique. Status chỉ new/confirmed/packing/shipping/delivered/cancelled/returned. Địa chỉ JSON object phải có province/ward/street là chuỗi không rỗng; district tùy chọn/null. Tiền không âm, discount <= subtotal, points_used >= 0 và total=subtotal-discount+shipping. Có cả hai mốc giao thì delivered_at >= shipped_at. Idempotency còn cần service kiểm tra chủ đơn và nội dung khi retry, không chỉ dựa UNIQUE.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của orders</summary>

```sql
CONSTRAINT orders_address_check CHECK (((jsonb_typeof(shipping_address) = 'object'::text) AND jsonb_exists_all(shipping_address, ARRAY['province'::text, 'ward'::text, 'street'::text]) AND (jsonb_typeof((shipping_address -> 'province'::text)) = 'string'::text) AND (btrim((shipping_address ->> 'province'::text)) <> ''::text) AND (jsonb_typeof((shipping_address -> 'ward'::text)) = 'string'::text) AND (btrim((shipping_address ->> 'ward'::text)) <> ''::text) AND (jsonb_typeof((shipping_address -> 'street'::text)) = 'string'::text) AND (btrim((shipping_address ->> 'street'::text)) <> ''::text) AND ((NOT jsonb_exists(shipping_address, 'district'::text)) OR ((shipping_address -> 'district'::text) = 'null'::jsonb) OR ((jsonb_typeof((shipping_address -> 'district'::text)) = 'string'::text) AND (btrim((shipping_address ->> 'district'::text)) <> ''::text)))));
CONSTRAINT orders_content_check CHECK (((btrim((order_code)::text) <> ''::text) AND (btrim((receiver_name)::text) <> ''::text) AND (btrim((receiver_phone)::text) <> ''::text) AND ((coupon_id IS NULL) OR (NULLIF(btrim((coupon_code)::text), ''::text) IS NOT NULL))));
CONSTRAINT orders_money_check CHECK (((subtotal >= (0)::numeric) AND (discount_amount >= (0)::numeric) AND (discount_amount <= subtotal) AND (shipping_fee >= (0)::numeric) AND (points_used >= 0) AND (total = ((subtotal - discount_amount) + shipping_fee)) AND (total >= (0)::numeric)));
CONSTRAINT orders_shipping_dates_check CHECK (((shipped_at IS NULL) OR (delivered_at IS NULL) OR (delivered_at >= shipped_at)));
CONSTRAINT orders_status_check CHECK (((status)::text = ANY ((ARRAY['new'::character varying, 'confirmed'::character varying, 'packing'::character varying, 'shipping'::character varying, 'delivered'::character varying, 'cancelled'::character varying, 'returned'::character varying])::text[])));
ADD CONSTRAINT orders_id_coupon_unique UNIQUE (id, coupon_id);
ADD CONSTRAINT orders_id_user_unique UNIQUE (id, user_id);
ADD CONSTRAINT orders_idempotency_key_unique UNIQUE (idempotency_key);
ADD CONSTRAINT orders_order_code_unique UNIQUE (order_code);
ADD CONSTRAINT orders_pkey PRIMARY KEY (id);
ADD CONSTRAINT orders_coupon_id_foreign FOREIGN KEY (coupon_id) REFERENCES public.coupons(id) ON DELETE RESTRICT;
ADD CONSTRAINT orders_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;
CREATE INDEX orders_coupon_id_index ON public.orders USING btree (coupon_id);
CREATE INDEX orders_receiver_phone_index ON public.orders USING btree (receiver_phone);
CREATE INDEX orders_status_created_at_index ON public.orders USING btree (status, created_at);
CREATE INDEX orders_user_id_created_at_index ON public.orders USING btree (user_id, created_at);
``` 

</details>

### 4.18. `order_items`

Dòng hàng và snapshot thông tin/giá mua.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `uuid DEFAULT gen_random_uuid() NOT NULL` | Định danh dòng. |
| `order_id` | `uuid NOT NULL` | Đơn hàng liên quan. |
| `product_id` | `uuid NOT NULL` | Sản phẩm liên quan. |
| `variant_id` | `uuid NOT NULL` | SKU/biến thể sản phẩm liên quan. |
| `batch_id` | `uuid` | Lô dùng để phân bổ dòng hàng; có thể chưa được phân bổ lúc tạo đơn. |
| `product_name` | `character varying(255) NOT NULL` | Snapshot tên sản phẩm lúc đặt đơn. |
| `variant_name` | `character varying(150) NOT NULL` | Snapshot tên SKU lúc đặt đơn. |
| `sku` | `character varying(80) NOT NULL` | Snapshot mã SKU lúc đặt đơn. |
| `image_path` | `character varying(1024)` | Snapshot object key ảnh lúc đặt đơn; không sao chép file ảnh. |
| `unit_price` | `numeric(12,0) NOT NULL` | Snapshot giá một đơn vị lúc đặt đơn. |
| `quantity` | `integer NOT NULL` | Số lượng. |
| `line_total` | `numeric(12,0) GENERATED ALWAYS AS ((unit_price * (quantity)::numeric)) STORED NOT NULL` | DB tự tính unit_price * quantity; không ghi từ client. |
| `created_at` | `timestamp(0) with time zone` | Thời điểm tạo. |
| `updated_at` | `timestamp(0) with time zone` | Thời điểm cập nhật gần nhất. |

**Quan hệ và quy tắc:** Quantity > 0, unit_price >= 0, tên/SKU không rỗng. Line_total GENERATED STORED unit_price*quantity. FK ghép variant/product và batch/variant ngăn liên kết sai. Có thể chia cùng SKU thành nhiều dòng để dùng nhiều lô; batch nullable khi chưa phân bổ. RESTRICT giữ product/SKU/lô đã bán. Snapshot không tự thay theo catalog nhưng raw SQL vẫn có thể sửa dòng đơn; backend phải khóa việc sửa sau khi chốt theo chính sách.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của order_items</summary>

```sql
CONSTRAINT order_items_values_check CHECK (((unit_price >= (0)::numeric) AND (quantity > 0) AND (btrim((product_name)::text) <> ''::text) AND (btrim((variant_name)::text) <> ''::text) AND (btrim((sku)::text) <> ''::text)));
ADD CONSTRAINT order_items_pkey PRIMARY KEY (id);
ADD CONSTRAINT order_items_purchase_unique UNIQUE (id, order_id, product_id);
ADD CONSTRAINT order_items_batch_variant_fk FOREIGN KEY (batch_id, variant_id) REFERENCES public.inventory_batches(id, variant_id) ON DELETE RESTRICT;
ADD CONSTRAINT order_items_order_id_foreign FOREIGN KEY (order_id) REFERENCES public.orders(id) ON DELETE CASCADE;
ADD CONSTRAINT order_items_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE RESTRICT;
ADD CONSTRAINT order_items_variant_product_fk FOREIGN KEY (variant_id, product_id) REFERENCES public.product_variants(id, product_id) ON DELETE RESTRICT;
CREATE INDEX order_items_batch_id_index ON public.order_items USING btree (batch_id);
CREATE INDEX order_items_order_id_index ON public.order_items USING btree (order_id);
CREATE INDEX order_items_product_id_index ON public.order_items USING btree (product_id);
CREATE INDEX order_items_variant_id_index ON public.order_items USING btree (variant_id);
``` 

</details>

### 4.19. `order_status_history`

Lịch sử các lần chuyển trạng thái đơn.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `bigint NOT NULL DEFAULT nextval('public.order_status_history_id_seq'::regclass)` | Định danh dòng. |
| `order_id` | `uuid NOT NULL` | Đơn hàng liên quan. |
| `status` | `character varying(20) NOT NULL` | Trạng thái xử lý. |
| `note` | `text` | Ghi chú. |
| `changed_by` | `bigint` | User chuyển trạng thái, NULL nếu tác vụ hệ thống hoặc user đã xóa. |
| `created_at` | `timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL` | Thời điểm tạo. |

**Quan hệ và quy tắc:** Tập status giống orders. Chỉ có created_at; changed_by nullable. Xóa đơn cascade history nếu đơn không bị các bảng khác chặn xóa. Model hướng tới append-only; DB không tự thêm history khi orders.status đổi và không tự kiểm tra thứ tự chuyển trạng thái.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của order_status_history</summary>

```sql
CONSTRAINT order_history_status_check CHECK (((status)::text = ANY ((ARRAY['new'::character varying, 'confirmed'::character varying, 'packing'::character varying, 'shipping'::character varying, 'delivered'::character varying, 'cancelled'::character varying, 'returned'::character varying])::text[])));
ADD CONSTRAINT order_status_history_pkey PRIMARY KEY (id);
ADD CONSTRAINT order_status_history_changed_by_foreign FOREIGN KEY (changed_by) REFERENCES public.users(id) ON DELETE SET NULL;
ADD CONSTRAINT order_status_history_order_id_foreign FOREIGN KEY (order_id) REFERENCES public.orders(id) ON DELETE CASCADE;
CREATE INDEX order_status_history_changed_by_index ON public.order_status_history USING btree (changed_by);
CREATE INDEX order_status_history_order_id_created_at_index ON public.order_status_history USING btree (order_id, created_at);
``` 

</details>

### 4.20. `coupon_usages`

Lịch sử một lần dùng coupon trong một đơn.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `bigint NOT NULL DEFAULT nextval('public.coupon_usages_id_seq'::regclass)` | Định danh dòng. |
| `coupon_id` | `bigint NOT NULL` | Coupon liên quan. |
| `user_id` | `bigint` | Tài khoản liên quan. |
| `order_id` | `uuid NOT NULL` | Đơn hàng liên quan. |
| `used_at` | `timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL` | Thời điểm dùng coupon. |

**Quan hệ và quy tắc:** Unique order_id: tối đa một usage/đơn. Coupon phải đúng coupon_id của order; user phải đúng user của order khi user_id có giá trị. FK user ghép được kiểm tra lúc cuối transaction (DEFERRABLE INITIALLY DEFERRED), hỗ trợ SET NULL khi xóa user. NULL vẫn bỏ qua so sánh FK ghép; service cần đồng bộ user. Có usage thì không xóa cứng đơn/coupon được. Không tự tăng used_count.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của coupon_usages</summary>

```sql
ADD CONSTRAINT coupon_usages_order_id_unique UNIQUE (order_id);
ADD CONSTRAINT coupon_usages_pkey PRIMARY KEY (id);
ADD CONSTRAINT coupon_usage_order_coupon_fk FOREIGN KEY (order_id, coupon_id) REFERENCES public.orders(id, coupon_id) ON DELETE RESTRICT;
ADD CONSTRAINT coupon_usage_order_user_fk FOREIGN KEY (order_id, user_id) REFERENCES public.orders(id, user_id) DEFERRABLE INITIALLY DEFERRED;
ADD CONSTRAINT coupon_usages_coupon_id_foreign FOREIGN KEY (coupon_id) REFERENCES public.coupons(id) ON DELETE RESTRICT;
ADD CONSTRAINT coupon_usages_order_id_foreign FOREIGN KEY (order_id) REFERENCES public.orders(id) ON DELETE RESTRICT;
ADD CONSTRAINT coupon_usages_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;
CREATE INDEX coupon_usages_coupon_id_user_id_index ON public.coupon_usages USING btree (coupon_id, user_id);
CREATE INDEX coupon_usages_user_id_index ON public.coupon_usages USING btree (user_id);
``` 

</details>

### 4.21. `loyalty_transactions`

Ledger cộng/trừ điểm của tài khoản.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `bigint NOT NULL DEFAULT nextval('public.loyalty_transactions_id_seq'::regclass)` | Định danh dòng. |
| `user_id` | `bigint NOT NULL` | Tài khoản liên quan. |
| `points` | `integer NOT NULL` | Biến động điểm có dấu. |
| `reason` | `character varying(40) NOT NULL` | order_completed/redeem/review/adjust. |
| `order_id` | `uuid` | Đơn hàng liên quan. |
| `created_at` | `timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL` | Thời điểm tạo. |

**Quan hệ và quy tắc:** Points khác 0; order_completed/review dương, redeem âm, adjust hai chiều. Order_completed/redeem bắt buộc order_id; nếu có order_id phải đúng user đơn. User/order RESTRICT. Không tự cập nhật balance, không có unique chống thưởng lặp; review reward chưa liên kết review_id và order_completed chưa được trigger kiểm tra delivered.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của loyalty_transactions</summary>

```sql
CONSTRAINT loyalty_values_check CHECK (((points <> 0) AND ((reason)::text = ANY ((ARRAY['order_completed'::character varying, 'redeem'::character varying, 'review'::character varying, 'adjust'::character varying])::text[])) AND (((reason)::text <> 'redeem'::text) OR (points < 0)) AND (((reason)::text <> ALL ((ARRAY['order_completed'::character varying, 'review'::character varying])::text[])) OR (points > 0)) AND (((reason)::text <> ALL ((ARRAY['order_completed'::character varying, 'redeem'::character varying])::text[])) OR (order_id IS NOT NULL))));
ADD CONSTRAINT loyalty_transactions_pkey PRIMARY KEY (id);
ADD CONSTRAINT loyalty_order_user_fk FOREIGN KEY (order_id, user_id) REFERENCES public.orders(id, user_id) ON DELETE RESTRICT;
ADD CONSTRAINT loyalty_transactions_order_id_foreign FOREIGN KEY (order_id) REFERENCES public.orders(id) ON DELETE RESTRICT;
ADD CONSTRAINT loyalty_transactions_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE RESTRICT;
CREATE INDEX loyalty_transactions_order_id_index ON public.loyalty_transactions USING btree (order_id);
CREATE INDEX loyalty_transactions_user_id_created_at_index ON public.loyalty_transactions USING btree (user_id, created_at);
``` 

</details>

### 4.22. `reviews`

Đánh giá của tài khoản đã mua đúng sản phẩm và đã nhận hàng.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `uuid DEFAULT gen_random_uuid() NOT NULL` | Định danh dòng. |
| `product_id` | `uuid NOT NULL` | Sản phẩm liên quan. |
| `user_id` | `bigint NOT NULL` | Tài khoản liên quan. |
| `order_id` | `uuid NOT NULL` | Đơn hàng liên quan. |
| `order_item_id` | `uuid NOT NULL` | Dòng mua hàng dùng để xác minh review. |
| `rating` | `smallint NOT NULL` | Điểm đánh giá từ 1 đến 5. |
| `content` | `text` | Nội dung đánh giá, có thể chỉ chấm sao. |
| `is_approved` | `boolean DEFAULT false NOT NULL` | Đã được duyệt; chỉ review duyệt tham gia thống kê rating. |
| `admin_reply` | `text` | Phản hồi của quản trị viên. |
| `created_at` | `timestamp(0) with time zone` | Thời điểm tạo. |
| `updated_at` | `timestamp(0) with time zone` | Thời điểm cập nhật gần nhất. |
| `image_paths` | `text[] DEFAULT '{}'::text[] NOT NULL` | Danh sách object key ảnh đánh giá, PostgreSQL TEXT[]. |

**Quan hệ và quy tắc:** Rating 1..5; FK ghép xác minh user của order và order_item của đúng order/product. Order/order_item bắt buộc. Trigger bắt buộc delivered khi tạo hoặc đổi liên kết mua; sửa nội dung/duyệt review vẫn được sau khi đơn returned. Unique(product,user,order): một đánh giá mỗi sản phẩm trong mỗi đơn, kể cả sản phẩm có nhiều SKU. User/product/đơn/dòng mua đã tham chiếu bị RESTRICT. Guest không thể đánh giá trực tiếp theo schema này.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của reviews</summary>

```sql
CONSTRAINT reviews_rating_check CHECK (((rating >= 1) AND (rating <= 5)));
ADD CONSTRAINT reviews_pkey PRIMARY KEY (id);
ADD CONSTRAINT reviews_product_id_user_id_order_id_unique UNIQUE (product_id, user_id, order_id);
ADD CONSTRAINT reviews_order_user_fk FOREIGN KEY (order_id, user_id) REFERENCES public.orders(id, user_id) ON DELETE RESTRICT;
ADD CONSTRAINT reviews_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE RESTRICT;
ADD CONSTRAINT reviews_purchase_product_fk FOREIGN KEY (order_item_id, order_id, product_id) REFERENCES public.order_items(id, order_id, product_id) ON DELETE RESTRICT;
ADD CONSTRAINT reviews_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE RESTRICT;
CREATE INDEX reviews_approved_product_idx ON public.reviews USING btree (product_id) WHERE is_approved;
CREATE INDEX reviews_order_id_index ON public.reviews USING btree (order_id);
CREATE INDEX reviews_order_item_id_index ON public.reviews USING btree (order_item_id);
CREATE INDEX reviews_user_id_index ON public.reviews USING btree (user_id);
``` 

</details>

### 4.23. `banners`

Banner theo vị trí và lịch hiển thị.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `bigint NOT NULL DEFAULT nextval('public.banners_id_seq'::regclass)` | Định danh dòng. |
| `title` | `character varying(200)` | Tiêu đề. |
| `image_path` | `character varying(1024) NOT NULL` | Object key ảnh. |
| `link_url` | `text` | URL đích của banner. |
| `position` | `character varying(40) DEFAULT 'home_hero'::character varying NOT NULL` | Vị trí hiển thị banner. |
| `sort_order` | `integer DEFAULT 0 NOT NULL` | Thứ tự hiển thị, số nhỏ đứng trước. |
| `starts_at` | `timestamp(0) with time zone` | Thời điểm bắt đầu hiệu lực, có thể không giới hạn. |
| `ends_at` | `timestamp(0) with time zone` | Thời điểm kết thúc hiệu lực, có thể không giới hạn. |
| `is_active` | `boolean DEFAULT true NOT NULL` | Cờ cho phép hoạt động; không phải cơ chế soft delete. |
| `created_at` | `timestamp(0) with time zone` | Thời điểm tạo. |
| `updated_at` | `timestamp(0) with time zone` | Thời điểm cập nhật gần nhất. |

**Quan hệ và quy tắc:** Sort_order >= 0; nếu có cả starts_at/ends_at thì ends_at >= starts_at. Position là chuỗi, chưa có CHECK danh sách vị trí. Image_path bắt buộc; backend lọc is_active và khung thời gian khi hiển thị.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của banners</summary>

```sql
CONSTRAINT banners_values_check CHECK (((sort_order >= 0) AND ((starts_at IS NULL) OR (ends_at IS NULL) OR (ends_at >= starts_at))));
ADD CONSTRAINT banners_pkey PRIMARY KEY (id);
CREATE INDEX banners_position_is_active_sort_order_index ON public.banners USING btree ("position", is_active, sort_order);
``` 

</details>

### 4.24. `posts`

Bài viết/nội dung website.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `uuid DEFAULT gen_random_uuid() NOT NULL` | Định danh dòng. |
| `title` | `character varying(280) NOT NULL` | Tiêu đề. |
| `slug` | `character varying(280) NOT NULL` | Định danh URL dễ đọc. |
| `excerpt` | `text` | Đoạn giới thiệu bài viết. |
| `content` | `text NOT NULL` | Nội dung. |
| `thumbnail_path` | `character varying(1024)` | Object key ảnh đại diện bài viết. |
| `author_id` | `bigint` | User tác giả. |
| `is_published` | `boolean DEFAULT false NOT NULL` | Cờ xuất bản. |
| `published_at` | `timestamp(0) with time zone` | Mốc xuất bản; phải có khi is_published=true. |
| `created_at` | `timestamp(0) with time zone` | Thời điểm tạo. |
| `updated_at` | `timestamp(0) with time zone` | Thời điểm cập nhật gần nhất. |

**Quan hệ và quy tắc:** Slug unique; is_published=true phải có published_at. Xóa tác giả SET NULL để giữ bài. CHECK không yêu cầu published_at <= hiện tại; backend chọn cách hỗ trợ lịch xuất bản.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của posts</summary>

```sql
CONSTRAINT posts_published_check CHECK (((NOT is_published) OR (published_at IS NOT NULL)));
ADD CONSTRAINT posts_pkey PRIMARY KEY (id);
ADD CONSTRAINT posts_slug_unique UNIQUE (slug);
ADD CONSTRAINT posts_author_id_foreign FOREIGN KEY (author_id) REFERENCES public.users(id) ON DELETE SET NULL;
CREATE INDEX posts_author_id_index ON public.posts USING btree (author_id);
CREATE INDEX posts_is_published_published_at_index ON public.posts USING btree (is_published, published_at);
``` 

</details>

### 4.25. `contact_messages`

Tin tư vấn hoặc liên hệ, độc lập với quy trình đặt hàng.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `bigint NOT NULL DEFAULT nextval('public.contact_messages_id_seq'::regclass)` | Định danh dòng. |
| `user_id` | `bigint` | Tài khoản liên quan. |
| `product_id` | `uuid` | Sản phẩm liên quan. |
| `variant_id` | `uuid` | SKU/biến thể sản phẩm liên quan. |
| `name` | `character varying(150) NOT NULL` | Tên khách gửi tư vấn. |
| `phone` | `character varying(20)` | Số điện thoại. |
| `email` | `character varying(255)` | Địa chỉ email. |
| `message` | `text NOT NULL` | Nội dung tư vấn khách gửi. |
| `source` | `character varying(30) DEFAULT 'website'::character varying NOT NULL` | Nguồn tiếp nhận, mặc định website. |
| `status` | `character varying(20) DEFAULT 'new'::character varying NOT NULL` | Trạng thái xử lý. |
| `assigned_to` | `bigint` | User được phân công xử lý. |
| `handled_at` | `timestamp(0) with time zone` | Thời điểm xử lý tư vấn. |
| `internal_note` | `text` | Ghi chú nội bộ. |
| `created_at` | `timestamp(0) with time zone` | Thời điểm tạo. |
| `updated_at` | `timestamp(0) with time zone` | Thời điểm cập nhật gần nhất. |

**Quan hệ và quy tắc:** Tên/message không rỗng; phải có ít nhất phone hoặc email không rỗng. Status new/in_progress/resolved/closed. Variant nếu có phải thuộc product được chọn. Xóa user/assignee SET NULL; product RESTRICT; xóa variant bỏ liên kết variant và giữ product. Không có tích hợp Zalo. Backend kiểm tra format liên hệ/quyền assignee/chống spam và đồng bộ handled_at.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của contact_messages</summary>

```sql
CONSTRAINT contacts_content_check CHECK (((btrim((name)::text) <> ''::text) AND (btrim(message) <> ''::text)));
CONSTRAINT contacts_reachable_check CHECK (((NULLIF(btrim((phone)::text), ''::text) IS NOT NULL) OR (NULLIF(btrim((email)::text), ''::text) IS NOT NULL)));
CONSTRAINT contacts_status_check CHECK (((status)::text = ANY ((ARRAY['new'::character varying, 'in_progress'::character varying, 'resolved'::character varying, 'closed'::character varying])::text[])));
CONSTRAINT contacts_variant_check CHECK (((variant_id IS NULL) OR (product_id IS NOT NULL)));
ADD CONSTRAINT contact_messages_pkey PRIMARY KEY (id);
ADD CONSTRAINT contact_messages_assigned_to_foreign FOREIGN KEY (assigned_to) REFERENCES public.users(id) ON DELETE SET NULL;
ADD CONSTRAINT contact_messages_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE RESTRICT;
ADD CONSTRAINT contact_messages_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;
ADD CONSTRAINT contacts_variant_product_fk FOREIGN KEY (variant_id, product_id) REFERENCES public.product_variants(id, product_id) ON DELETE SET NULL (variant_id);
CREATE INDEX contact_messages_assigned_to_status_index ON public.contact_messages USING btree (assigned_to, status);
CREATE INDEX contact_messages_phone_index ON public.contact_messages USING btree (phone);
CREATE INDEX contact_messages_product_id_index ON public.contact_messages USING btree (product_id);
CREATE INDEX contact_messages_status_created_at_index ON public.contact_messages USING btree (status, created_at);
CREATE INDEX contact_messages_user_id_index ON public.contact_messages USING btree (user_id);
CREATE INDEX contact_messages_variant_id_index ON public.contact_messages USING btree (variant_id);
``` 

</details>

### 4.26. `audit_logs`

Nhật ký thao tác quản trị.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `bigint NOT NULL DEFAULT nextval('public.audit_logs_id_seq'::regclass)` | Định danh dòng. |
| `user_id` | `bigint` | Tài khoản liên quan. |
| `action` | `character varying(60) NOT NULL` | Tên hành động quản trị. |
| `entity` | `character varying(60) NOT NULL` | Loại đối tượng được thao tác. |
| `entity_id` | `character varying(80) NOT NULL` | ID đối tượng dưới dạng chuỗi; không có FK đa bảng. |
| `changes` | `jsonb` | Dữ liệu thay đổi dạng JSONB; không ghi password/token/secrets. |
| `ip_address` | `inet` | Địa chỉ IP. |
| `created_at` | `timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL` | Thời điểm tạo. |

**Quan hệ và quy tắc:** Entity/entity_id lưu dạng chuỗi, không có FK đa bảng. User SET NULL khi xóa để giữ lịch sử. Model hạn chế sửa/xóa, observer hiện ghi các thao tác quản trị được hỗ trợ; không phải trigger ghi mọi thay đổi SQL. Không ghi bí mật vào changes.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của audit_logs</summary>

```sql
ADD CONSTRAINT audit_logs_pkey PRIMARY KEY (id);
ADD CONSTRAINT audit_logs_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;
CREATE INDEX audit_logs_created_at_index ON public.audit_logs USING btree (created_at);
CREATE INDEX audit_logs_entity_entity_id_index ON public.audit_logs USING btree (entity, entity_id);
CREATE INDEX audit_logs_user_id_created_at_index ON public.audit_logs USING btree (user_id, created_at);
``` 

</details>

### 4.27. `failed_jobs`

Job queue thất bại do Laravel ghi vào PostgreSQL.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `bigint NOT NULL DEFAULT nextval('public.failed_jobs_id_seq'::regclass)` | Định danh dòng. |
| `uuid` | `character varying(255) NOT NULL` | Mã UUID của job thất bại. |
| `connection` | `text NOT NULL` | Tên kết nối queue. |
| `queue` | `text NOT NULL` | Tên queue. |
| `payload` | `text NOT NULL` | Payload job thất bại. |
| `exception` | `text NOT NULL` | Chi tiết ngoại lệ của job thất bại. |
| `failed_at` | `timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL` | Thời điểm job thất bại. |

**Quan hệ và quy tắc:** Uuid unique. Queue đang dùng Redis/Horizon nên không có bảng jobs/job_batches trong scaffold hiện tại. Payload/exception chỉ được đọc bởi quản trị phù hợp, không trả ra API công khai.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của failed_jobs</summary>

```sql
ADD CONSTRAINT failed_jobs_pkey PRIMARY KEY (id);
ADD CONSTRAINT failed_jobs_uuid_unique UNIQUE (uuid);
``` 

</details>

### 4.28. `migrations`

Lịch sử migration của Laravel, không phải dữ liệu nghiệp vụ.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `id` | `integer NOT NULL DEFAULT nextval('public.migrations_id_seq'::regclass)` | Định danh dòng. |
| `migration` | `character varying(255) NOT NULL` | Tên migration đã áp dụng. |
| `batch` | `integer NOT NULL` | Số batch chạy migration, không phải lô hàng. |

**Quan hệ và quy tắc:** ID tự tăng, tên migration và batch bắt buộc. Laravel dùng bảng này quyết định migration nào đã chạy. Không tự sửa/xóa các dòng để thay thế việc viết migration.

<details>
<summary>Chi tiết SQL: CHECK, khóa và index của migrations</summary>

```sql
ADD CONSTRAINT migrations_pkey PRIMARY KEY (id);
``` 

</details>

### 4.29. `shop_settings` — mới giai đoạn 3

Lưu ngưỡng cảnh báo kho/hạn; không chứa credentials. Không có khóa ngoại.

| Cột | Định nghĩa PostgreSQL | Ý nghĩa |
|---|---|---|
| `key` | `character varying(100) NOT NULL PRIMARY KEY` | Tên cài đặt, hiện low_stock_threshold và expiry_warning_days. |
| `value` | `jsonb NOT NULL` | Giá trị JSON; hai key hiện tại dùng số nguyên. |
| `created_at` | `timestamp(0) with time zone` | Thời điểm tạo. |
| `updated_at` | `timestamp(0) with time zone` | Thời điểm lưu gần nhất. |

SettingsService kiểm whitelist và giới hạn (tồn 0–100000, hạn 1–365 ngày), chỉ admin được ghi. Nếu chưa có record, dùng defaults 5/30. Lưu và audit cùng transaction, cache đọc bị xóa sau commit. Raw SQL không có CHECK nghiệp vụ cho từng key; không tự coi mọi JSON là hợp lệ. Không lưu coupon/points flag, APP_KEY hoặc password vào bảng này. Model/policy không mở CRUD chung.

```sql
CREATE TABLE public.shop_settings (
    key character varying(100) NOT NULL,
    value jsonb NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);
ALTER TABLE ONLY public.shop_settings ADD CONSTRAINT shop_settings_pkey PRIMARY KEY (key);
```

## 5. View và trigger nền — snapshot 12/10/2026

### product_review_stats — thống kê đánh giá được duyệt

View là kết quả truy vấn, không phải bảng lưu counter riêng. Mỗi sản phẩm có một dòng, kể cả chưa có review:

| Cột | Kiểu kết quả | Ý nghĩa |
|---|---|---|
| product_id | UUID | Sản phẩm |
| rating_avg | NUMERIC(3,2) | Trung bình rating của review is_approved=true, làm tròn 2 chữ số; 0 nếu chưa có |
| rating_count | INTEGER | Số review được duyệt; 0 nếu chưa có |

Điểm/count thay đổi theo dữ liệu review khi truy vấn; không có products.rating_avg/rating_count lưu trùng. Order chuyển returned không tự gỡ duyệt review đã có.

```sql
CREATE VIEW public.product_review_stats AS
 SELECT p.id AS product_id,
    (COALESCE(round(avg(r.rating), 2), (0)::numeric))::numeric(3,2) AS rating_avg,
    (count(r.id))::integer AS rating_count
   FROM (public.products p
     LEFT JOIN public.reviews r ON (((r.product_id = p.id) AND r.is_approved)))
  GROUP BY p.id;
```

### validate_review_delivery / reviews_delivery_guard

Trigger chạy trước INSERT hoặc UPDATE review. Khi tạo hoặc đổi product/user/order/order_item, đọc đơn với khóa FOR SHARE và yêu cầu delivered. Việc sửa nội dung/ảnh/duyệt mà không đổi liên kết mua không đòi đơn còn delivered.

```sql
CREATE FUNCTION public.validate_review_delivery() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
DECLARE purchase_status text;
BEGIN
    IF TG_OP = 'INSERT' OR NEW.order_id IS DISTINCT FROM OLD.order_id
       OR NEW.order_item_id IS DISTINCT FROM OLD.order_item_id
       OR NEW.user_id IS DISTINCT FROM OLD.user_id OR NEW.product_id IS DISTINCT FROM OLD.product_id THEN
        SELECT status INTO purchase_status FROM orders WHERE id=NEW.order_id FOR SHARE;
        IF purchase_status IS DISTINCT FROM 'delivered' THEN
            RAISE EXCEPTION 'Review requires a delivered purchase' USING ERRCODE='23514';
        END IF;
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER reviews_delivery_guard BEFORE INSERT OR UPDATE ON public.reviews FOR EACH ROW EXECUTE FUNCTION public.validate_review_delivery();
```

## 6. Trạng thái và luồng dữ liệu

### Trạng thái đơn

| Giá trị | Ý nghĩa |
|---|---|
| new | Khách đã đặt; shop chưa xác nhận |
| confirmed | Shop xác nhận đơn |
| packing | Đang chuẩn bị hàng |
| shipping | Đã gửi/đang vận chuyển |
| delivered | Đã giao |
| cancelled | Đã hủy |
| returned | Đã hoàn hàng |

Trình tự thông thường là new → confirmed → packing → shipping → delivered. OrderStatusService kiểm chuyển trạng thái/hủy/hoàn, khóa đơn và ghi lịch sử trong transaction. CHECK ở DB chỉ giới hạn tên trạng thái, không tự chặn nhảy bước nếu bỏ qua service.

### Luồng đặt hàng đã triển khai

1. Đọc giỏ đúng chủ, kiểm tra SKU đang bán và lấy giá hiện tại; giỏ không phải nguồn giá cố định.
2. Lấy thông tin người nhận/địa chỉ, sao chép thành snapshot của orders. Guest không cần record users hoặc addresses.
3. Tính tổng và kiểm SKU/giá/tồn/mã giảm giá phía server; không tin số tiền và user_id gửi từ trình duyệt. Guest không dùng mã; điểm thưởng đang tắt.
4. Trong một transaction: tạo orders, order_items, history new và lưu kết quả chống trùng. Checkout website tạo phí giao pending. Chủ shop chốt phí trước confirmed; chỉ confirmed mới trừ kho FEFO và tiêu lượt mã giảm giá.
5. Giữ idempotency_key khi retry, kiểm tra quyền sở hữu và payload để tránh tạo trùng hoặc trả nhầm đơn cho khách khác; chỉ dọn giỏ khi transaction thành công.

Đã có endpoint quote/checkout và luồng xử lý đơn; xem [hướng dẫn tích hợp](fe-be-integration.md). total chỉ là giá trị đơn, không đại diện cho đã/chưa thanh toán.

## 7. Quy tắc xóa và bảo toàn lịch sử

| Đối tượng | Hành vi hiện tại |
|---|---|
| User | Cascade địa chỉ/OAuth/giỏ/wishlist; SET NULL các liên kết cho phép ở đơn, tư vấn, audit, tác giả, người thao tác. Review hoặc loyalty ledger có thể chặn xóa user. Sanctum token không có FK cascade. |
| Địa chỉ | Xóa không làm đổi snapshot địa chỉ của đơn. |
| Giỏ | Xóa cascade cart_items, không liên quan việc xóa orders. |
| Brand/category | Còn sản phẩm tham chiếu thì RESTRICT. Category cha còn con hoặc có banner tham chiếu cũng bị RESTRICT; không tự chuyển con thành cha mới. |
| Product/SKU | Product có thể cascade ảnh/SKU, nhưng FK từ đơn, review, tư vấn, kho hoặc giỏ có thể chặn toàn bộ việc xóa. Nên tắt is_active khi ngừng bán. |
| Variant | Ảnh/tư vấn chỉ mất variant_id; kho/giỏ/dòng đơn có thể chặn xóa. |
| Batch | Movement hoặc dòng đơn tham chiếu thì RESTRICT. |
| Coupon | Đơn hoặc usage tham chiếu thì RESTRICT; tắt is_active thay vì xóa. |
| Order | Dòng đơn/history dùng CASCADE, nhưng coupon usage, movement, ledger hoặc review có thể chặn xóa order. Không nên dùng xóa đơn để biểu diễn hủy. |
| Ảnh trong S3 | FK không quản lý object storage; xóa dòng không tự xóa file, giữ dòng không tự ngăn file bị xóa/ghi đè. |

DB hiện không dùng deleted_at/SoftDeletes. is_active là cờ hoạt động riêng, không thay thế mọi quy tắc xóa.

## 8. Đối chiếu với file SQL ban đầu

Không phải bản sao 1:1 của `C:/Users/ADMIN/Downloads/schema_full_no_payment.sql`; cấu trúc đã được điều chỉnh cho Laravel và phạm vi đã chốt.

| SQL gốc | Dự án hiện tại |
|---|---|
| users UUID, full_name, password_hash, avatar_url | Bigint ID; name/password/avatar_path theo Laravel; tất cả FK user dùng bigint đồng nhất. Mật khẩu nullable cho khách OAuth. |
| user_sessions | Không tạo bảng riêng; session đăng nhập dùng Redis, API token dùng Sanctum. session_id trong carts chỉ là hash token giỏ guest. |
| user_tokens | Password reset dùng password_reset_tokens; có email_verified_at. Xác minh email khách dùng cột `users.email_verified_at` và link ký HMAC (`POST customer/verify`), không cần bảng token riêng; xem [email.md](email.md). |
| user_oauth_accounts có thể chứa zalo | Schema cho Google/Facebook. Storefront tích hợp Google. |
| payment_method / is_paid / paid_at trong orders | Đã bỏ toàn bộ; không có payments/payment_transactions. |
| Các bảng giỏ/đơn/coupon/wishlist/review/điểm | Đã có; không bỏ vì website không thanh toán. |
| Rating cache trong products | Thay bằng view product_review_stats. |
| URL ảnh | Thay bằng object key path, URL được sinh từ storage khi dùng. |
| district bắt buộc | Nullable ở addresses và tùy chọn/null trong shipping_address. |
| PostgreSQL ENUM | Dùng varchar + CHECK cho role/status/gender/loại coupon, dễ thay bằng migration sau. |
| Review chỉ có order_id nullable | Bắt buộc order và order_item, xác minh đúng người mua/sản phẩm, yêu cầu delivered khi tạo. |
| contact_messages.is_handled | Thay bằng status + assigned_to + handled_at + internal_note; thêm liên kết product/variant và source. |
| Giá/SKU snapshot dòng đơn | Bổ sung product_id/sku, FK ghép batch/variant, line_total tự tính. |
| Kho chỉ ghi lý do/biến động | Thêm order_id và sale để nối bán hàng với đơn. |
| Chưa có bảo vệ retry đặt đơn | Thêm orders.idempotency_key unique. |
| Timestamp và metadata tối giản | Thêm timestamps/cờ hoạt động ở nhiều bảng; không tự điền timestamps khi SQL raw bỏ qua trường không có default. |

Các thay đổi về auth, review, ảnh, kiểu ID, ràng buộc xóa và timestamp là quyết định triển khai; không nên gọi là giống hoàn toàn từng cột trong file gốc.

## 9. Phần kỹ thuật ngoài PostgreSQL

| Thành phần | Vai trò |
|---|---|
| PostgreSQL 16 | 32 bảng public và 1 view theo đủ 20 migrations; mục 0 bổ sung snapshot nền |
| citext extension | Email và coupon code không phân biệt hoa/thường |
| pg_trgm + unaccent | Tìm kiếm không dấu qua cột chuẩn hóa, trigger và GIN trigram |
| Redis | Cache, session, queue; dữ liệu này không cần các bảng sessions/cache/jobs tương ứng |
| Horizon | Giám sát worker Redis; chỉ admin hoạt động được truy cập |
| MinIO local / S3 hoặc R2 | Lưu object ảnh; PostgreSQL lưu object key |
| Meilisearch | Chưa chạy/tích hợp; chưa có Scout, không phải phần DB hiện tại |

PostgreSQL 16 có sẵn gen_random_uuid(); schema hiện dùng citext/pg_trgm và không cần pgcrypto chỉ để sinh UUID.

## 10. Trạng thái triển khai và vị trí mã nguồn

- **Migrations/schema:** đã tạo toàn bộ các nhóm bảng trên; bản schema SQL là schema-only, không chứa dữ liệu hoặc tài khoản bí mật.
- **Eloquent:** có model/quan hệ cho các bảng nghiệp vụ; Wishlist dùng pivot cho PK ghép, ProductReviewStat ánh xạ view. Laravel tự quản lý các bảng kỹ thuật theo framework.
- **Filament đã có:** catalog/SKU/ảnh, kho, đơn hàng, mã giảm giá/lượt dùng, tư vấn, đánh giá, banner, bài viết, audit, cài đặt, báo cáo/CSV và quyền admin/staff.
- **API/website:** đã có catalog, checkout guest/customer, giỏ, tài khoản/địa chỉ, wishlist, bài viết, tư vấn và review. **Chưa bật:** điểm thưởng, OAuth, thanh toán, Meilisearch.
- **Admin:** DatabaseSeeder tạo admin ở local từ biến môi trường. Email/password thực tế lấy từ `backend/.env`; không chép mật khẩu vào tài liệu.

| Đường dẫn trong dự án | Nội dung |
|---|---|
| backend/database/migrations/0001_01_01_000000_create_users_table.php | Users, password reset, failed jobs |
| backend/database/migrations/0001_01_01_000001_create_personal_access_tokens_table.php | Sanctum |
| backend/database/migrations/2026_10_11_000100_add_user_roles.php | Role, trạng thái, profile cơ bản, CITEXT email |
| backend/database/migrations/2026_10_11_000200_create_catalog_tables.php | Brand/category/product/SKU/ảnh |
| backend/database/migrations/2026_10_11_000300_create_inventory_tables.php | Lô và movement kho |
| backend/database/migrations/2026_10_11_000400_create_consultation_cms_audit_tables.php | Tư vấn, banner, post, audit |
| backend/database/migrations/2026_10_11_000500_add_customer_profiles_and_accounts.php | Profile còn lại, OAuth, địa chỉ |
| backend/database/migrations/2026_10_11_000600_create_cart_wishlist_coupon_tables.php | Giỏ, wishlist, coupon |
| backend/database/migrations/2026_10_11_000700_create_order_tables.php | Đơn, dòng đơn, history, usage, nối kho/đơn |
| backend/database/migrations/2026_10_11_000800_create_loyalty_and_review_tables.php | Ledger điểm, review, trigger và view |
| backend/database/migrations/2026_10_12_000000_add_inventory_operation_key.php | M1 kho: operation_key và backfill lịch sử |
| backend/database/migrations/2026_10_12_000100_create_shop_settings.php | MS: cài đặt ngưỡng kho/hạn |
| backend/database/schema/schema_catalog.sql | Snapshot schema nền cũ; thiếu cập nhật mục 0, không dùng thay migrations hiện tại |
| backend/app/Models | Model và quan hệ |
| backend/app/Services/InventoryService.php | Cập nhật tồn/ledger cho thao tác kho hiện có |

Nguồn triển khai chính là migration; khi cần cập nhật cấu trúc, thêm migration mới và cập nhật tài liệu này. Không import SQL gốc đè lên DB đang chạy hoặc sửa lịch sử migration đã áp dụng để bổ sung nghiệp vụ.

## 11. Migrate, audit và kiểm tra an toàn

Nguồn chính luôn là migrations. Không dùng migrate:fresh hoặc rollback trên database ứng dụng để kiểm tra. Không import SQL gốc hoặc snapshot cũ vào DB hiện có. Thay đổi cấu trúc cần migration mới, backup và thử trên bản sao trước khi áp dụng production.

```sh
make migrate
docker compose exec -T php php artisan migrate:status
# Chỉ đọc, không in dữ liệu khách hoặc credentials:
docker compose exec -T php php tools/database-audit.php
```

Các smoke SQL sau ghi fixtures trong transaction rồi rollback; chỉ chạy local khi cần kiểm chứng ràng buộc:

```sh
docker compose exec -T php php tools/database-smoke.php
docker compose exec -T php php tools/commerce-smoke.php
```

Kiểm tra vòng migrate/seed/rollback/reapply và cạnh tranh kho trên DB tạm riêng:

```powershell
pwsh -NoProfile -File scripts/verify-database.ps1
```

Script tạo tên DB ngẫu nhiên và tự dọn DB thử. Xem [phạm vi và kết quả kiểm thử theo từng mốc](database-integrity.md); lần dọn tài liệu này không chạy lại các bài kiểm thử DB.

Quy ước cấu trúc giữ từ thiết kế ban đầu: users.id bigint tương thích Laravel/Sanctum, UUID cho sản phẩm/SKU/đơn và các bảng nghiệp vụ tương ứng, CITEXT cho email/mã giảm giá; varchar + CHECK cho trạng thái. Redis giữ session/cache/queue, không tạo hệ session/refresh token song song. Một danh mục chính/sản phẩm, ít nhất một SKU trong luồng CatalogService. Giá VND nguyên; ảnh chỉ lưu object key. OAuth có bảng google/facebook nhưng chưa có luồng đăng nhập; schema điểm không đồng nghĩa tính năng đã bật. Không có payments hoặc cột phương thức thanh toán.

Migration 2026_11_19 bổ sung password_status (set, unset, unknown), local_password_set_at nullable và auth_version bắt đầu từ 1. Phiên khách lưu phiên bản để kiểm tra thu hồi.
