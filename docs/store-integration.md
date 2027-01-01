# Kết nối Store

Khi bật kết nối, giá, tồn và đơn do Store quyết định. Các mục 158.2–158.4 bên dưới giữ nguyên văn bản gốc tiếng Anh vì chứa hợp đồng kỹ thuật; phần sau review và 158.5 viết tiếng Việt.

## Hợp đồng và đồng bộ (158.2)

Store contract baseline 97721b7 (ADR 0016 / OpenAPI / stage-157-handoff). Runtime remains **off by default** in Origin. Never set actual credentials in Git or use a browser token. Use confidential Keycloak client_credentials, separate per environment, TLS only except expressly enabled local/test fixtures. Environment keys are documented in backend/.env.example; shipping fees must be explicitly configured for each method; missing is not free. Keycloak and Store URL must not contain credentials or query strings. Token cached server-side only, refreshed early, one refresh on 401; 429 and transport/5xx retry at most three attempts with identical idempotency key and payload, bounded retry-after handling. Return sanitized status/code to callers, not raw body.

Mapping is explicit: store_variant_mappings pairs verified Origin variant UUID with a unique Store SKU UUID; never auto-match by SKU/name. Catalog and order projections preserve exact decimal strings/numeric(18,0), monotonic version, public allowlist (no cost, quantity or PII), and legacy Origin tables remain unchanged. Missing mapping, unknown, disabled, stale or failed sync must not be treated as sellable. Caller adapters are 158.3/158.4.

Start by polling a complete snapshot, stage all pages (bounded), atomically replace eligible catalog view and save opaque eventCursor/deltaCursor from final page; never treat sequence as cursor. Apply event projection + inbox + cursor in one transaction, version/idempotency safe, only one poll process (PostgreSQL advisory lock), poll every 20 seconds, drain pages immediately, fail closed on error and stale >60s. 410 loads fresh snapshot and looks up all known/confirmed orders; missing/regressed accepted Store order is a recovery error and requires operator reconciliation, never recreate it automatically. Unknown outbound order recovery belongs to 158.4. Manifest hashes follow Store sorted top-level catalog projection JSON and fixed-order exact totals JSON.

Commands (isolated fixture or subsequently approved deployment): php artisan store:poll; php artisan store:reconcile. Schedule Laravel worker required; nightly reconciliation at 02:00 Vietnam time writes immutable run with discrepancy list and safe warning with count; does not repair. Snapshot tombstone absent local retained history may produce drift for manual resolution. Only comparable fresh equal watermark and row versions yield verified comparison; otherwise inconclusive. On-demand diagnostic runs are immutable and do not replace nightly. Drift/lag observation is not acceptance or production cutover. Data mapping must be verified before enable. No real data, token or runtime service was read or changed in preparation.

A complete snapshot temporarily clears freshness while staging. Same-version historical events cannot reactivate a SKU absent from the latest full snapshot; only a new version or authoritative full snapshot can re-prove it. Nightly runs remain unique per day; `php artisan store:reconcile --on-demand` records a separate immutable diagnostic with actual captured time. Comparing requires fresh local state and the exact same published watermark; conflicting versions (possibly pending relay) or stale state are inconclusive and no MATCHED/DRIFT report is created. Retry after the poll catches up. No repair or source mutation.
## 158 verification and release gate

Local actual PHP Origin + Store API/worker + disposable PostgreSQL/Redis/MinIO/Keycloak proof on Origin ced12a9 (subsequent changes test harness only) and Store scenario 988684c: seven coherent HTTP phases PASS, including stable UUID rename/price/tombstone, concurrent final item, guest isolation, dropped accepted response with same-key replay, persistent outage no accepted order, cancellation, delivered COD and return, and immutable reconciliation drift without repair. Guard smoke denies 33 legacy write paths, preserves flag-off and web content/history; catalog/projection smoke passed. Separate coupon fixture (f64f71f test-only resolver correction) PASS exit 0: held/consumed/released once and cart after Store proof. Exact locked Next dependencies lint/typecheck/build passed. No actual production or real data, browser checkout UAT, external CI or owner acceptance verified.

Two private repositories require scoped cross-repo read-only checkout access plus verified CI image/vendor/network before full TEST-07 can be automated there. User owns review/merge. DATA-02 provides verified mappings, PM19 real data policy, 160/161 runtime role/staging securities and UAT; do not enable integration before 162 owner Go.

## Sau review 158

- **Tra cứu không đặt đơn.** `GET checkout/requests/{key}` chỉ hỏi Store. Chỉ `POST checkout` cùng khóa mới gửi lại đơn.
- **Đơn chờ kết quả.** Sau mỗi lượt `store:poll`, việc nền hỏi Store theo lô về các đơn `PENDING_RESULT` quá 20 giây. Store có đơn thì chốt như bình thường. Store không có đơn và đã 3 phút không gửi thì chuyển `REJECTED` với mã `STORE_NOT_RECEIVED`, nhả lượt coupon và để khách đặt lại.
- **Hủy lại.** Khách mở lại trang có khóa mới vẫn hủy được. Cùng phiên bản đơn thì dùng lại khóa đã gửi Store.
- **Đồng bộ lại** tra 200 đơn mỗi lượt (`POST /orders/lookup`), cần Store từ bản sửa review 157.
- **Ghép hàng.** `php artisan store:unmapped` liệt kê hàng Store đang bán chưa có trên web. `php artisan store:map <mã hàng Store> <mã biến thể web>` ghép với biến thể có sẵn; thêm `--create` và bỏ mã biến thể để tạo sản phẩm web mới. Sau khóa SQL 164.2, không chạy tạo mới bằng role runtime (xem đối chiếu bên dưới). Sản phẩm mới hiện ngay trên web khi Store còn bán, nên bổ sung ảnh và mô tả liền sau đó. Không tự ghép theo SKU hay tên.
- **Đánh giá.** Đơn do Store xử lý được đánh giá khi Store báo đã giao; đơn đã hoàn trả thì không.


## Đối chiếu SQL khi khóa Store (164.2a)

| Luồng | Bảng ghi thực tế / giới hạn |
|---|---|
| Đồng bộ và đối soát | StoreSynchronizer, StoreProjection ghi store_catalog_projections, store_catalog_snapshot_rows, store_integration_state, store_order_projections, store_event_inbox và store_reconciliation_runs; chỉ đọc catalog legacy để render. |
| Đặt đơn/hủy/khôi phục | StoreCheckout ghi store_checkout_requests, store_order_projections, giỏ; không INSERT orders/order_items. |
| Mã giảm giá | StoreCouponLifecycle ghi store_coupon_holds, coupons.used_count theo kết quả Store; không ghi lịch sử kho/đơn legacy. |
| Đánh giá | Store order: đọc projection/request có khóa, INSERT reviews. Đơn legacy: khi runtime có UPDATE orders, giữ FOR UPDATE/FOR SHARE; khi khóa, đọc đơn đóng băng và đồng bộ advisory lock với provision. Trigger vẫn xác minh giao thành công, FK/unique kiểm người mua, mặt hàng và chống trùng. Không nới UPDATE orders. |
| Đơn cũ / nội dung website | CheckoutController đọc orders, items, history; guard StoreOwnedWrites chặn điều chỉnh, trừ kho, hủy/chuyển trạng thái. Filament sửa đúng cột nội dung; SQL thực thi allowlist storeWebContentFields(). |
| Ghép biến thể có sẵn | store:map với Store UUID và Origin variant UUID chỉ SELECT/lock biến thể và ghi store_variant_mappings. Biến thể còn quyền UPDATE compare_price/updated_at, đủ cho khóa đọc. |
| Ghép hàng mới | **Chưa cho runtime:** store:map --create tạo products/product_variants bằng SQL; bị ACL từ chối khi chạy bằng role app đã khóa. Chuẩn bị mapping trước cutover hoặc để owner chạy riêng trong cửa sổ bảo trì sau kiểm tra dữ liệu. Không cấp thêm INSERT cho app, không tự mở khóa; owner không dùng cho web/worker. Đây là bước cần DATA-02/owner duyệt. |

Lệnh khóa/mở/re-provision, bằng chứng và điều kiện staging xem [bảo mật 164.2](security.md#chặng-1642--khóa-quyền-store-ở-postgresql-và-chính-sách-cookie). CI kết hợp Store/Origin là bằng chứng riêng, không coi kiểm role local là toàn bộ TEST-07.

## Chặn ghi legacy khi bật Store (158.5)

Gộp từ `stage-158-5-store-owned-guards.md` ngày 27/12/2026. Khi `config('store-integration.enabled')` bật, Store quyết định các trường thương mại của sản phẩm (tên, mã định danh, thuộc tính sản phẩm/biến thể, danh mục/thương hiệu, giá chung, trạng thái bán), tồn kho và đơn vận hành. Bản ghi Origin cũ giữ làm lịch sử. Mặc định tắt; chưa đổi cờ production.

- **Service:** trả 409 `STORE_OWNED_WRITE_BLOCKED` trước mọi ghi legacy: nhập/chuyển/sửa kho, movement theo đơn; báo giá, tạo, điều chỉnh, chốt phí, liên hệ, ghi chú, trạng thái, FEFO, lịch sử đơn; tạo sản phẩm; xem trước/xác nhận CSV. Checkout Store và projection đồng bộ chỉ ghi bảng riêng.
- **Model và builder:** chặn cả lưu ngầm, update/delete/insert/upsert/increment hàng loạt, nên ẩn nút hay gọi repository cũ không vượt được. Không tạo/xóa sản phẩm, biến thể, thương hiệu, danh mục. Chỉ cho sửa nội dung website trong allowlist: sản phẩm (slug, mô tả, thông tin da/cách dùng/điểm nổi bật, cờ nổi bật), biến thể (`compare_price`), thương hiệu (logo, mô tả, slug), danh mục (ảnh, alt, slug, thứ tự hiển thị). Không sửa giá, giá vốn, barcode, SKU, trạng thái bán, danh mục cha, tên catalog hay quan hệ.
- **Filament:** đơn và kho legacy chỉ đọc; form khóa các trường Store quản lý. Đơn, lịch sử, phiếu in cũ vẫn xem được theo quyền. Dashboard và cảnh báo tồn hướng việc vận hành sang Store; file xuất local ghi là lịch sử. Nội dung website, SEO, ảnh vẫn sửa được.
- **Giới hạn:** các công cụ ghi SQL trực tiếp đã biết đều bị chặn khi bật cờ. Đây là rào ở tầng ứng dụng, không phải tường lửa SQL: SQL trực tiếp, migration hoặc query builder cấp thấp vẫn có thể vượt. Phần khóa quyền ở PostgreSQL xem [bảo mật 164.2](security.md#chặng-1642--khóa-quyền-store-ở-postgresql-và-chính-sách-cookie). Không xóa lịch sử hay dữ liệu, không bật cờ production.
- **Đánh giá:** đánh giá cho đơn Store xem mục "Sau review 158" phía trên. Không tạo đơn legacy giả để mở đánh giá.
- **Kiểm tra (mốc 158.5, lịch sử):** lint PHP 40 file đạt. `backend/tools/store-owned-guards-smoke.php` dùng fixture `*_test` tạm, kiểm cờ tắt giữ nguyên service cũ, cờ bật trả 409 ở model/bulk/service, các sửa nội dung được phép, dữ liệu lịch sử không đổi và quyền Filament.
