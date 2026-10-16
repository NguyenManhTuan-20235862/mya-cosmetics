# Kế hoạch nối toàn bộ frontend và backend — Mya Cosmetics

> **Tài liệu lịch sử — không dùng làm hướng dẫn hiện hành.** Nội dung và kết quả kiểm tra bên dưới thuộc mốc triển khai ghi trong tài liệu, không xác nhận trạng thái hiện tại. Xem [mục lục hiện hành](../README.md), [tích hợp FE–BE](../fe-be-integration.md) và [hướng dẫn quản trị](../admin-usability.md).

Ngày đối chiếu mã nguồn: 13/10/2026. API, migration và các nhóm trang G0–G5 đã triển khai; kiểm tra tự động G6 đã chạy. Tình trạng nghiệm thu browser/VPS và hướng dẫn hiện hành: [fe-be-integration.md](../fe-be-integration.md). Các phần dưới giữ lại thiết kế ban đầu để đối chiếu.

## 1. Bản tóm tắt để duyệt

Mục tiêu: khách xem sản phẩm từ DB, đăng ký/đăng nhập, lưu địa chỉ và yêu thích, quản lý giỏ, đặt hàng thành công vào Filament, xem lịch sử đơn; bài viết lấy từ admin và yêu cầu tư vấn được lưu thật.

Giữ giao diện đã làm. Thay dữ liệu và các thao tác demo bằng API theo từng nhóm, không viết lại toàn bộ website cùng lúc. Khi API lỗi phải hiển thị lỗi/thử lại, không lấy fixture để giả hệ thống vẫn hoạt động.

| Giai đoạn | Kết quả có thể dùng/kiểm tra |
|---|---|
| G0 — Nền API | Hợp đồng dữ liệu, lỗi, CSRF/session và môi trường thống nhất |
| G1 — Catalog thật | Admin sửa sản phẩm/ảnh → shop hiển thị dữ liệu thật |
| G2 — Checkout guest | Khách không đăng nhập đặt đơn → admin nhận và xử lý đơn thật |
| G3 — Tài khoản | Đăng ký/đăng nhập, hồ sơ, địa chỉ, lịch sử đơn của chính khách |
| G4 — Giỏ, wishlist, coupon | Giỏ đồng bộ DB, hợp nhất khi đăng nhập, coupon cho customer |
| G5 — Nội dung, tư vấn, đánh giá | Bài xuất bản, nhận tư vấn, đánh giá từ đơn đã giao |
| G6 — Hoàn thiện phát hành | Kiểm thử xuyên suốt, xóa demo khỏi luồng thật, kiểm tra VPS |

Đưa checkout guest lên G2 để shop sớm tiếp nhận được đơn, không chờ hoàn thành tài khoản/coupon. G2 sử dụng giỏ local với UUID thật, G4 chuyển giỏ sang DB. Cùng một checkout service xử lý cả guest và customer khi G3/G4 hoàn thành.

Phạm vi giữ nguyên: đồ trang điểm tầm trung, không payment, không Zalo, không điểm thưởng, không OAuth, không Meilisearch/Scout. Không cài package mới ngoài phạm vi đã thống nhất. Admin tiếp tục xác nhận/trừ kho FEFO; v1 chỉ hoàn toàn bộ đơn.

## 2. Hiện trạng thực tế và những điểm phải sửa

| Thành phần | Đang có | Việc cần làm |
|---|---|---|
| API | `/api/v1/health` | Thêm API catalog, customer, checkout, nội dung |
| Auth | Sanctum, stateful middleware, CORS credentials, user roles | Endpoint customer, CSRF fetch, session, lỗi 401/419 |
| FE | Trang đầy đủ, service đọc fixture, provider giỏ/tài khoản demo | Chuyển service/provider sang dữ liệu thật theo từng giai đoạn |
| Catalog | Models/resource/ảnh S3 và kho lô | Public serializer và truy vấn chỉ đọc, tính tồn bán được |
| Đơn hàng | `OrderService`, `OrderStatusService`, lịch sử, FEFO | Tách lõi tạo đơn dùng chung và lối vào checkout công khai |
| Coupon | Quote/consume; dùng lượt tại confirmed | Nối cho customer; rà lỗi giữ coupon lúc tạo đơn |
| Address/cart/wishlist | Đã có bảng/model, chưa có API customer | Service theo chủ sở hữu, khóa cạnh tranh và hợp nhất |
| CMS/tư vấn | `PostResource`, `ContactMessageResource`, dịch vụ backoffice | API đọc bài đã xuất bản và tiếp nhận liên hệ |
| Review | Ràng buộc mua hàng, đã giao, duyệt admin, view thống kê | API đọc review đã duyệt và gửi review text từ customer |
| Nội dung chính sách | File mẫu, chưa có nội dung chính thức | Chủ shop xác nhận; giữ file cấu hình có phiên bản, chưa cần CMS mới |

Các khác biệt đã xác định từ source:

1. `OrderService::create()` gọi kiểm tra backoffice; không thể đưa customer/guest vào endpoint này hoặc mượn admin seed làm actor.
2. Quote nội bộ bắt buộc `shipping_fee` nguyên không âm; DB cũng không nhận NULL. FE hiện ghi phí chưa xác định. Phải có trạng thái phí riêng trước khi nhận đơn thật.
3. `create()` đang ghi đè `coupon_id`/`coupon_code` thành NULL sau khi quote đã tính giảm giá. Đây là lỗi cần kiểm chứng và sửa ở lõi tạo đơn: đơn giảm theo coupon phải giữ snapshot mã, rồi consume khi confirmed. Không bật coupon công khai trước kiểm tra này.
4. FE catalog đang giả brand/category luôn có, ID luôn string, tiền luôn number, ảnh sprite; DB cho phép brand/category NULL, ID danh mục/thương hiệu là integer, UUID cho sản phẩm/SKU và decimal thường serialize thành string. Cần adapter/hợp đồng mới.
5. Giỏ, account và order DEMO có khóa storage riêng, ID mẫu; `readOrderPreview()` còn kiểm tra ảnh fixture cụ thể. Không dùng nó để đọc đơn thật, không tự chuyển DEMO thành đơn DB.
6. `Address.phone` khác tên `receiver_phone` của checkout; district nullable. Chuẩn hóa adapter và validation điện thoại trên server.
7. `history()` hiện yêu cầu `User`; guest cần ghi lịch sử với `changed_by=NULL` hoặc actor hệ thống có kiểu rõ ràng, không giả danh admin. Audit cũng phải xử lý guest đúng kiểu.

## 3. Kiến trúc và nguyên tắc chung

```mermaid
flowchart LR
  Browser[Browser / Next.js] -->|Public reads + session CSRF| API[Laravel /api/v1]
  Next[Next server / public SSR] -->|API_URL nội bộ| API
  API --> Service[Application services / transaction]
  Service --> DB[(PostgreSQL)]
  Service --> Redis[(Redis session / cache / queue)]
  Admin[Filament admin] --> Service
  API --> Media[S3 / MinIO / R2]
```

- Controller mỏng → FormRequest → service → transaction → API Resource. Giữ policy/service của admin và ràng buộc DB.
- Public response có whitelist; không trả model nguyên. Không lộ cost_price, lô/hạn nhập, internal_note, staff identity, audit, token hoặc đường dẫn object riêng tư.
- ID trong JSON thống nhất string; tiền VND nguyên an toàn, không dùng float tính tiền. Decimal backend chuyển có kiểm soát; số lượng public giới hạn 1–999/SKU, tối đa 100 SKU/checkout. Giỏ quá giới hạn không được lặng lẽ bỏ dòng.
- Collections: `{ data, meta: { page, per_page, total, last_page }, links }`. Single: `{ data }`. Validation Laravel giữ `{ message, errors }`; lỗi xung đột thêm `code` ổn định. API client hỗ trợ 204 không đọc JSON.
- `401` chưa đăng nhập/hết session; `403` không đúng vai trò; `404` không có hoặc không sở hữu; `409` quote/dữ liệu đã đổi; `419` CSRF; `422` lỗi field; `429` quá nhiều yêu cầu; `503` dependency chưa sẵn sàng. Không đưa stack trace ra FE.
- Không tự retry POST tạo đơn/tạo liên hệ bằng key mới. Đơn retry dùng lại key cũ và cùng nội dung. FE hiển thị trạng thái chưa rõ kết quả khi timeout, không tuyên bố thất bại hay xóa giỏ ngay.
- G0/G1 bắt đầu `no-store`; cache catalog ngắn và invalidation làm khi cần sau đo đạc. Không cache response customer/guest order dùng chung giữa người dùng.

### Xác thực được chọn

Sanctum SPA bằng session cookie, không lưu bearer token trong localStorage. Trước mutation lấy `/sanctum/csrf-cookie`; fetch có `credentials: include`, mutation gửi `X-XSRF-TOKEN` được decode từ cookie. [Tài liệu Sanctum chính thức](https://laravel.com/framework/docs/13.x/sanctum).

Local browser gọi `localhost:8080`; Next server đọc public API qua URL nội bộ Docker. Production ưu tiên frontend và API dưới cùng miền gốc với HTTPS, origin whitelist và session domain cụ thể. Không đoán domain VPS hoặc dùng wildcard credentials. Cấu hình CSRF/session cookie không tắt để chữa lỗi.

Trang tài khoản tải dữ liệu riêng qua browser sau kiểm tra `/me`; public catalog SSR không mang cookie khách. Nếu cần SSR riêng tư về sau phải forward đúng cookie/origin có kiểm soát; không suy ra session browser từ fetch server.

V1 giữ guard `web` hiện có để đơn giản: customer login chỉ cho role customer active; nếu browser đang có session admin/staff thì từ chối đổi danh tính tự động. Không gọi logout admin để thử đăng nhập customer. Khi kiểm tra hai vai trò dùng browser profile riêng. Nếu cần admin và customer đăng nhập đồng thời trong cùng profile, tách guard/session/cookie ở bước riêng trước khi bật tính năng đó; không làm nửa vời.

## 4. G0 — Nền kết nối

**Backend:** thống nhất namespace API v1, Resource/FormRequest, JSON exceptions, pagination và limiter. Xác minh config Sanctum hiện dùng mặc định framework, CORS, session Redis và route CSRF hoạt động.

**Frontend:** nâng `lib/api.ts` thành lỗi có status/code/field errors, timeout/abort, credentials/CSRF cho browser, xử lý 204. Service tách public read với customer mutation; tiếp tục dùng fetch có sẵn, chưa thêm Axios/query library.

Thiết lập chế độ `preview`/`live` phía server có chủ ý; không để client tự bật fixture fallback. Demo và live có storage namespace tách biệt. Mỗi module có mốc bỏ nhãn demo; trong thời gian chuyển đổi ghi rõ phần nào đang thật.

**Nghiệm thu:** health giữ hoạt động; lỗi 422 gắn đúng ô; 401/419 không vòng lặp; origin lạ bị từ chối; không đọc credentials env ra UI. G0 phải PASS trước mở mutation công khai.

## 5. G1 — Catalog, danh mục, tìm kiếm, ảnh, trang chủ

| API | Mục đích |
|---|---|
| `GET /api/v1/storefront` | Hero/banner hợp lệ, danh mục và nhóm sản phẩm giới hạn cho trang chủ |
| `GET /api/v1/categories` | Danh mục active và cây điều hướng |
| `GET /api/v1/brands` | Thương hiệu active cho filter |
| `GET /api/v1/products` | Filter/search/sort/pagination phía server |
| `GET /api/v1/products/{slug}` | Chi tiết public, SKU, ảnh, nội dung và trạng thái hàng |

- Query tương thích FE: `q`, `category`, `brand`, `min`, `max`, `sale`, `stock`, `sort`, `page`, `per_page`; whitelist sort, cap per_page, trim và giới hạn q. Tìm kiếm không dấu bằng khả năng PostgreSQL hiện có hoặc biểu thức normalize; kiểm tra extension trước, migration nếu thiếu, không cần Scout.
- Các filter giá/stock/sale phải cùng khớp một SKU, giữ hành vi hiện tại. Tie-break ID để phân trang ổn định. Danh mục con được xử lý theo cùng quy tắc FE; không coi sản phẩm mất category/brand là lỗi render.
- Sản phẩm/SKU tắt không public; brand/category có nhưng tắt áp dụng quy tắc ngừng bán đã có. SKU chưa có lô bán được trả stock=0; lỗi truy vấn kho trả lỗi API, không giả stock NULL để cho mua.
- Tồn tổng hợp giống confirmed FEFO: lô còn hạn theo Asia/Ho_Chi_Minh, quantity>0; không lộ từng lô. Tồn là thông tin hiện tại, chưa giữ hàng ở new.
- Banner chỉ active và trong thời gian hiệu lực; kiểm tra link URL chỉ cho scheme/domain hợp lệ. Không có banner thì hero chữ/ảnh placeholder trung tính, không dựng chương trình ưu đãi giả.
- URL ảnh từ public S3/R2 cấu hình; ảnh thiếu dùng placeholder ghi rõ. Bỏ sprite_index khỏi dữ liệu thật. Không public bucket export hoặc ảnh review chưa duyệt.
- Refactor `getHomepageData`, ProductPage/Header/QuickView và CartProvider: không tải toàn catalog vào root layout. Header suggestion đọc API debounce; detail đọc SKU cần thiết, giỏ hydrate SKU bằng endpoint kiểm tra dòng ở G2. State không giữ toàn bộ hàng hóa làm nguồn giá.

**Nghiệm thu:** tạo/sửa/tắt sản phẩm/ảnh ở Filament thể hiện ở shop; search không dấu, filter cùng SKU, category con, pagination PASS; nullable metadata/ảnh thiếu không vỡ UI; không có giá vốn trong JSON/HTML. Chưa xuất bản lên mạng nếu catalog vẫn chứa dữ liệu thử.

## 6. G2 — Checkout guest thật, đơn vào admin

### 6.1. Xử lý phí giao chưa xác định

Đề xuất đơn website có `shipping_fee_status=pending|final`. Khi pending, DB vẫn giữ `shipping_fee=0` để bảo toàn công thức hiện có, nhưng API/FE phải trả và hiển thị rõ **phí chưa xác định**, tổng chỉ là dự kiến. Số 0 này không phải cam kết miễn phí.

Migration thêm trạng thái; đơn cũ/nội bộ mặc định final. Đơn website pending chưa được confirmed. Admin cập nhật phí qua action/service có revision/transaction, chuyển final (có thể final=0 nếu shop thực sự chọn miễn phí), rồi mới confirmed. In phiếu/báo cáo/CSV và API phân biệt đơn pending; không tính tổng pending là số phải thu cuối cùng. Không tự thêm mức phí/miễn phí chưa được shop xác nhận. Nếu shop cung cấp quy tắc phí trước G2 thì có thể tính final trên server và bỏ bước pending cho các đơn tính được.

### 6.2. API và luồng

| API | Mục đích |
|---|---|
| `POST /api/v1/cart/quote` | Kiểm tra danh sách UUID/số lượng, trả dòng hiện tại, lỗi SKU và tổng |
| `POST /api/v1/checkout/quote` | Tính báo giá theo giỏ/địa chỉ/customer, trả quote_id có TTL |
| `POST /api/v1/orders` | Tạo đơn theo quote đã duyệt, cùng idempotency key |
| `GET /api/v1/guest-orders/{id}` | Xem đơn guest khi có cookie chứng minh quyền truy cập |

Quote_id lưu phía server (Redis, TTL cấu hình), gắn chủ yêu cầu và fingerprint input/giá/phí/coupon. Quote không giữ kho. Submit tính lại; nếu khác báo giá khách đã thấy trả 409, yêu cầu duyệt lại, không âm thầm thay tổng. Quote mới do khách đổi dữ liệu phải tạo lần đặt/key mới; retry mạng giữ nguyên quote/key. Replay yêu cầu đã thành công tra request record trước khi kiểm tra quote đã hết TTL.

Tách `OrderCreationService`/calculator dùng chung: admin wrapper giữ actor/quyền giảm tay; `CheckoutService` chỉ nhận allowlist public. Server quyết định price, snapshots, discount, shipping, status=new, user_id từ session; reject `user_id`, `cost_price`, `discount_amount`, `internal_note`, `points_used`, status và total do khách gửi. G2 coupon tắt ở checkout, không làm tắt coupon admin đang có.

Kiểm tra số lượng, trạng thái SKU và tồn ngay lúc quote/tạo; new chưa trừ hoặc giữ kho. Shop vẫn kiểm tra lại khi confirmed. Dùng transaction ghi orders/items/history; guest changed_by=NULL, actor_type/source audit rõ ràng. Không tạo tài khoản bằng thông tin người nhận. Snapshot địa chỉ độc lập với sổ địa chỉ sau này.

Idempotency cho public cần bảng `checkout_requests` với unique `(principal_hash, request_key)`, fingerprint nội dung chuẩn hóa, result_order_id và thời gian. Principal là customer identity hoặc guest secret server cấp, không phải user_id do client khai. Khóa request trước ghi; cùng key/cùng body trả cùng đơn, khác body trả 409. Khi tạo public mới sinh UUID nội bộ cho `orders.idempotency_key` để không xung đột với khóa admin; không lấy request key công khai làm quyền xem đơn. Không dùng cache Redis làm bảo đảm duy nhất chống trùng sau restart. Giữ bản ghi theo thời gian retry đã công bố, không dọn khi còn cần bảo vệ.

Guest cookie secret ngẫu nhiên đủ mạnh, HttpOnly/SameSite, Secure production; DB chỉ lưu hash. Bảng `guest_order_access` liên kết order với hash principal/expiry, ghi cùng transaction. Browser chỉ gửi cookie, không đưa token vào URL/localStorage; GET guest chỉ trả response whitelist tối thiểu. Mã đơn/SĐT/email không đủ quyền xem. Mất cookie không thể tự lấy lại đơn; chưa mở tra cứu bằng SĐT không xác minh. Customer login không tự gán đơn guest vào tài khoản.

FE chuyển success page sang GET đơn thật được cấp quyền; chỉ xóa đúng lượng giỏ đã đặt sau phản hồi chắc chắn, không xóa món mới thêm lúc chờ request. Chặn double click nhưng vẫn có bảo đảm server. Timeout không làm mất form/key. Không giữ bản đơn có PII trong localStorage; đọc lại server khi reload. DEMO storage không nhập vào DB.

**Nghiệm thu:** guest đặt đơn → Filament thấy đúng contact/items/tổng/phí pending/new; xác nhận sau chốt phí mới trừ FEFO; retry/concurrent submit chỉ một đơn; fingerprint khác không replay; người khác biết mã đơn vẫn không đọc được. Nếu thiếu kho tại confirmed transaction rollback, không tiêu coupon/trừ kho nửa chừng.

## 7. G3 — Đăng ký, đăng nhập và tài khoản

| API | Mục đích |
|---|---|
| `POST /api/v1/auth/register`, `/auth/login`, `/auth/logout` | Customer session |
| `GET/PATCH /api/v1/me` | Hồ sơ với allowlist |
| `POST /api/v1/auth/forgot-password`, `/auth/reset-password` | Laravel password broker |
| `GET/POST /api/v1/me/addresses` | List/create địa chỉ |
| `PATCH/DELETE /api/v1/me/addresses/{id}` | Sửa/xóa địa chỉ của mình |
| `PUT /api/v1/me/addresses/{id}/default` | Chọn mặc định |
| `GET /api/v1/me/orders`, `/me/orders/{id}` | Đơn customer, phân trang, chi tiết |

- Email/password; email chuẩn hóa/unique, password hash framework, regenerate session khi login/register; logout invalidate/recreate CSRF. Server gán role customer active, không nhận role/is_active/points từ client.
- Customer active middleware áp dụng mọi request private; khóa tài khoản trong admin có hiệu lực cả session còn sống. Không dùng `tokenCan` thay policy/owner check.
- `/me` v1 chỉ cho sửa name/phone; email readonly để không mở thêm đổi email chưa xác minh. Overview dùng user thật. Bổ sung trang quên/đặt lại mật khẩu và chính sách bảo mật; password reset token không ghi log, generic response chống dò email. Bảng password_reset_tokens đã có, không tạo trùng.
- Mail local dùng log driver, production cần SMTP đã cấu hình và kiểm tra gửi/queue retry. Không công bố khôi phục mật khẩu dùng được nếu chưa gửi mail thực. V1 chưa bắt verified email để checkout; không hiển thị badge email đã xác minh. Bật xác minh email là mở rộng riêng.
- Address mapping phone/receiver_phone; tối đa 20 địa chỉ. Khóa user/địa chỉ khi đổi mặc định, tắt default cũ trước bật mới, giữ partial unique index. Chọn lại khi xóa mặc định. Không sửa snapshot order.
- Order query luôn scope theo auth user. DTO gộp dòng cùng SKU/snapshot giá sau split FEFO; không lộ batch/internal note/nhân viên. Không gộp các dòng có giá snapshot khác nhau. Thống nhất DTO dùng chung admin print/customer ở phần public thích hợp.
- Customer đặt đơn dùng cùng CheckoutService từ G2, gán ownership từ session. Không cho customer tùy ý confirmed/cancelled/returned hoặc gửi phí tay. V1 khách liên hệ shop để yêu cầu sửa/hủy, admin dùng action đã có.

**Nghiệm thu:** đăng ký rồi đặt đơn có user_id đúng, history chỉ có đơn của mình; thay ID địa chỉ/đơn của người khác trả 404; customer không mở admin/Horizon; khóa user chặn truy cập; quên/reset và CSRF/session hết hạn PASS. Demo profile/địa chỉ không tự nhập sang customer thật.

## 8. G4 — Giỏ DB, wishlist và coupon

| API | Mục đích |
|---|---|
| `GET /api/v1/cart` | Giỏ guest/customer, hydrate thông tin public hiện tại |
| `PUT /api/v1/cart/items/{variantId}` | Đặt số lượng tuyệt đối; tránh cộng lặp khi retry |
| `DELETE /api/v1/cart/items/{variantId}` | Xóa một SKU |
| `POST /api/v1/cart/merge` | Hợp nhất guest với giỏ customer một lần |
| `GET /api/v1/me/wishlist` | Wishlist theo sản phẩm, phân trang |
| `PUT/DELETE /api/v1/me/wishlist/{productId}` | Thêm/bỏ idempotent |
| `POST /api/v1/checkout/quote` với coupon_code | Tính coupon trong quote chung, không API tiêu lượt riêng |

Guest carts dùng hash secret cookie, đúng `carts.session_id` hiện có; một user hoặc một guest owner theo constraint. Khi chuyển từ G2 local sang DB: chỉ nhập SKU thật theo luồng import một lần có xác nhận, không tự import fixture; không reset giỏ thật vì version storage đổi.

Merge transaction khóa carts theo thứ tự, cộng số lượng trùng rồi kiểm tra cap/stock, trả rõ dòng bị giới hạn hoặc không còn bán. Không lặng lẽ làm mất hàng trong giỏ. Guest cart được đánh dấu/tiêu thụ một lần để retry không cộng tiếp; có thể cần merge marker migration. Chuyển wishlist local guest thật chỉ khi khách đồng ý; demo favorites không chuyển.

Với giỏ DB, checkout submit dùng cart revision/quote + line quantities, xử lý snapshot mua và xóa đúng dòng/quantity trong cùng transaction; PUT giỏ khóa cùng hàng để không mất thay đổi đồng thời. Giá giỏ luôn đọc từ server, không lấy từ storage. Giỏ thất bại không khóa toàn shop; thông báo retry rõ.

Coupon chỉ customer active, guest bị từ chối; quote/tạo new chưa tiêu lượt. Giữ coupon_id/code/discount trên order; confirmed kiểm tra lại và consume cùng transaction với kho. Hết lượt/điều kiện thay đổi thì admin xử lý đơn mới bằng điều chỉnh hợp lệ hoặc hủy, không âm thầm sửa tổng. Không cộng giảm tay với coupon, không có điểm thưởng. Chính sách không hoàn lượt sau khi đã confirmed giữ hành vi hiện có, cần shop duyệt nếu muốn thay đổi sau.

**Nghiệm thu:** cùng customer thấy giỏ trên hai thiết bị; guest merge retry không nhân đôi; stock thay đổi được phản ánh; wishlist không truy cập chéo; admin confirmed mới tăng used_count; coupon rollback nếu kho lỗi; đơn new giảm giá không mất coupon_id.

## 9. G5 — Nội dung, tư vấn, review

| API | Mục đích |
|---|---|
| `GET /api/v1/posts`, `/posts/{slug}` | Bài đã xuất bản, phân trang |
| `POST /api/v1/contact-messages` | Yêu cầu tư vấn guest/customer |
| `GET /api/v1/products/{slug}/reviews` | Review đã duyệt và thống kê thật |
| `POST /api/v1/me/order-items/{id}/reviews` | Review text/rating sau giao hàng |

Posts chỉ is_published=true và published_at<=now. Render văn bản thuần thành đoạn an toàn như admin hiện có; chưa có category/featured hay rich editor. Slug thiếu/unpublished trả 404. Ảnh URL public hợp lệ.

Contact name/message + ít nhất phone/email, validation server khớp UI (nội dung tối đa 5.000). Server tự source=website, status=new; user_id chỉ từ session customer, product/variant optional kiểm tra quan hệ. Không nhận assigned_to/status/internal_note. Rate limit + request key/fingerprint retry, DB unique record chống trùng (bảng request nhỏ riêng nếu cần; không suy ra trùng từ cùng phone). Lưu xong mới báo thành công; thất bại giữ form. Filament staff nhận/phân công/xử lý theo service hiện có; không tự gửi email/Zalo/Telegram cho người khác.

Review dựa đơn delivered thuộc customer và order_item đúng product, tối đa một review/product/customer/order theo unique đã có. Pending khi tạo; khách không tự approve/reply. Admin duyệt mới hiện/rating_stats đổi. FE hiển thị form từ đơn hợp lệ, product page không giả rating. V1 chỉ text/rating; ảnh review/upload khách chưa có UI, hoãn để không mở thêm luồng media công khai chưa cần. Không lấy ảnh review riêng tư qua admin route cho khách.

Giới thiệu, thông tin liên hệ và chính sách giữ trong file nội dung có phiên bản được shop duyệt; không bắt buộc đọc DB nếu DB chưa có mô hình CMS tương ứng. Khi chưa có thông tin thì ghi chưa công bố. Chính sách bảo mật cần mô tả đúng dữ liệu thu thập, mục đích và cách liên hệ; chưa công bố cam kết pháp lý hoặc thời hạn lưu chưa xác nhận.

**Nghiệm thu:** publish/unpublish bài đổi frontend; contact xuất hiện một lần ở admin khi retry; review chưa duyệt không public; review người khác/đơn chưa delivered bị chặn; phí/chính sách nhất quán checkout. Không tạo kênh hỗ trợ giả.

## 10. Migration đề xuất, không sửa lịch sử DB

| Mốc | Thay đổi đề xuất | Lý do |
|---|---|---|
| G2 | orders.shipping_fee_status + CHECK pending/final | Phân biệt chưa xác định với miễn phí |
| G2 | checkout_requests: principal hash, request UUID, fingerprint, order FK, timestamps | Chống trùng durable + replay đúng chủ |
| G2 | guest_order_access: order FK, principal hash, expiry | Guest xem đơn theo quyền, không dùng mã/SĐT |
| G4 | Marker hợp nhất guest cart nếu không thể chứng minh retry từ bảng hiện có | Chống merge cộng lặp |
| G5 | Contact request idempotency record, unique scope/key và result FK | Retry form không tạo nhiều yêu cầu |

Mọi migration có backfill dữ liệu cũ và rollback kỹ thuật; không rollback phá hủy đơn/yêu cầu live. Kiểm tra index và constraints hiện có trước thêm. HMAC/fingerprint secret cấu hình env, không hard-code; đổi secret cần kế hoạch tương thích cho request còn hiệu lực. TTL guest/quote/limiter là cấu hình kỹ thuật, không ghi thành cam kết kinh doanh.

Không cần tạo lại users/products/orders/addresses/carts/wishlists/reviews/posts. Không thêm bảng payment. Không cài package chỉ để làm hash, validate hay session vì framework đã có.

## 11. G6 — Nghiệm thu xuyên suốt và chuẩn bị VPS

Các test quan trọng chạy bằng công cụ hiện có; thêm test ở ranh giới quyền, tiền, transaction, concurrency và retry, không viết test chỉ sao chép implementation.

1. Admin nhập sản phẩm/SKU/ảnh/lô → customer tìm → chọn SKU → giỏ → quote → đặt đơn → admin chốt phí/confirmed → FE thấy trạng thái mới → delivered → review → admin duyệt.
2. Guest đặt đơn và refresh success vẫn đọc được bằng cookie; browser khác không đọc được; login sau đó không tự nhận ownership guest.
3. Sửa tiền/user_id/role/status/địa chỉ ID/coupon trong request không vượt quyền; admin session không bị endpoint customer đăng xuất âm thầm.
4. Hai submit song song/key giống chỉ một đơn; khác body trả xung đột; timeout sau commit replay được; guest principal khác không đọc kết quả request.
5. Hai confirmed cạnh tranh kho/lượt mã không âm hoặc vượt lượt; lỗi transaction không để kho/coupon/order/history lệch. Kiểm tra ngày hết hạn cùng quy tắc FEFO.
6. Giỏ đa tab/thiết bị, merge và checkout không làm mất lượng mới thêm; SKU tắt/giá đổi có thông báo duyệt lại.
7. Địa chỉ default cạnh tranh vẫn duy nhất; order snapshot không đổi khi sửa/xóa địa chỉ. Dòng đơn split lô được gộp hiển thị đúng.
8. Live mode không còn profile/đơn/giá/stock/rating DEMO, không fallback fixture; outage hiện lỗi rõ. Demo mode chỉ dùng để duyệt riêng.
9. Lint/TypeScript/build, kiểm tra browser mobile/tablet/desktop, Next SSR public với API_URL nội bộ; health/admin/Horizon tiếp tục hoạt động.
10. Trước public: backup PostgreSQL, migration dry run trên bản sao, HTTPS/cookies/CORS, SMTP, R2/public ảnh/private export, queue/Horizon/scheduler và cleanup kỹ thuật; không deploy khi chưa xác nhận chính sách/thông tin liên hệ.

Tắt robots noindex hiện tại chỉ khi chuẩn bị xuất bản thật; lúc đó cập nhật metadata URL canonical/sitemap cho sản phẩm/bài công khai và giữ noindex tài khoản/checkout/order. Không lấy URL localhost làm canonical production. Không cần thêm thư viện SEO.

## 12. Trình tự triển khai và cách báo cáo

- Mỗi giai đoạn: làm backend + test boundary trước → adapter frontend → thử browser → cập nhật tài liệu. G1 phải có SKU/ảnh thật để G2 không dùng ID fixture.
- G2 hoàn thành là mốc shop có thể nhận đơn guest; G3/G4 mở dần tiện ích customer; G5/G6 hoàn tất mọi nhóm trang đang có.
- Sau mỗi giai đoạn báo: API đã mở, trang đã dùng dữ liệu thật, thay đổi DB, test PASS/FAIL, phần còn demo và điều kiện chưa đủ để public.
- Không triển khai tất cả giai đoạn trong một thay đổi lớn. Không tự mở public/deploy chỉ vì local PASS.

Các giả định mặc định để không phải hỏi lại nhiều: session Sanctum, guest checkout giữ lại, pending phí được chốt trong admin, đơn new chưa giữ hàng, customer coupon consume confirmed, text-only review, nội dung chính sách file có duyệt. Đây là quyết định của plan; có thể đổi trước khi viết phần tương ứng. Domain/SMTP và nội dung kinh doanh thật chỉ cần cung cấp khi đến bước cấu hình/phát hành, không chặn G0/G1.
