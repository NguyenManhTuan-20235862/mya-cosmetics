# Frontend ↔ backend: triển khai local

Ngày cập nhật: 27/12/2026. Website mặc định đọc và ghi dữ liệu thật. Chưa có payment, Zalo, điểm thưởng hoặc tìm kiếm Meilisearch. Đăng nhập Google đã có (mục bên dưới). Khi bật kết nối Store, giá, tồn và đơn do Store quyết định; xem [Kết nối Store](store-integration.md).

## Những phần đã nối

Cập nhật ảnh sản phẩm 20/11/2026: `GET products/{slug}` trả thêm `usage_image: { url, alt_text } | null`, độc lập `gallery` và gallery theo phiên bản. API danh sách không trả trường này. Không lấy `gallery[1]` làm ảnh sử dụng khi thiếu dữ liệu. Backend chỉ tải thêm quan hệ ảnh sử dụng ở truy vấn chi tiết; partial unique index bảo đảm tối đa một ảnh sử dụng/product. Các client cũ có thể bỏ qua trường mới. Chạy migration `2026_11_20_000100_add_product_image_purpose` trước khi triển khai backend/frontend mới.

| Nhóm | Hoạt động |
|---|---|
| G0 | Fetch theo URL browser/server, Sanctum cookie + CSRF, lỗi JSON, timeout và 204 |
| G1 | Trang chủ, danh mục, danh sách, tìm kiếm không dấu, lọc cùng SKU, chi tiết/ảnh/tồn còn hạn từ DB |
| G2 | Quote server 10 phút, checkout guest/customer, snapshot đơn, phí giao pending, kết quả và quyền đọc đơn |
| G3 | Đăng ký/login/logout, hồ sơ, đổi/quên/reset mật khẩu, địa chỉ mặc định, lịch sử/chi tiết đơn của chính khách |
| G4 | Giỏ DB, hợp nhất guest một lần khi login, wishlist theo customer, coupon customer và consume khi confirmed |
| G5 | Review rating/text/ảnh (tối đa 3) từ đơn đã giao và chờ duyệt |
| G6 | Build/TypeScript/lint, kiểm tra transaction/quyền/session/CSRF và hồi quy admin; scheduler dọn quyền guest/giỏ hết hạn |

Chưa nghiệm thu tương tác toàn bộ website ở mobile/tablet/desktop trong lượt triển khai này: công cụ browser không kết nối localhost sau khi container khởi động lại. Kiểm tra HTTP/SSR và API chạy được. Chưa deploy hoặc xác nhận cấu hình domain/HTTPS/SMTP/R2 của VPS.

Nếu DB chưa có sản phẩm, trạng thái trống là đúng. Dữ liệu demo local có thể được seed riêng có chủ đích; không coi đó là catalog bán hàng thật và không fallback sang fixture khi API lỗi. Nhập sản phẩm, SKU, ảnh và lô còn hạn trong admin để thử mua hàng trên website. `storage:initialize` local chỉ công khai GetObject cho products/, banners/, categories/; không công khai ảnh review hoặc CSV.

## Các trang dành cho khách

| Route | Chức năng trong live mode |
|---|---|
| `/` | Trang chủ, sản phẩm/danh mục và nội dung từ API |
| `/products` | Danh sách phân trang, lọc và sắp xếp |
| `/categories/[slug]` | Sản phẩm thuộc danh mục |
| `/search` | Tìm theo tên/thương hiệu/SKU, hỗ trợ không dấu |
| `/products/[slug]` | Ảnh, chọn SKU, giá/trạng thái tồn, nội dung, đánh giá đã duyệt |
| `/gio-hang` | Giỏ DB, đổi số lượng hoặc xóa SKU |
| `/dat-hang` | Thông tin nhận hàng, quote phía server rồi xác nhận tạo đơn |
| `/dat-hang-thanh-cong?order=<uuid>` | Snapshot và trạng thái đơn, kiểm tra quyền đọc |
| `/tai-khoan` | Hồ sơ, đổi mật khẩu và các tiện ích tài khoản |
| `/tai-khoan/dang-nhap`, `/tai-khoan/dang-ky` | Đăng nhập/đăng ký customer |
| `/tai-khoan/quen-mat-khau`, `/tai-khoan/dat-lai-mat-khau` | Khôi phục mật khẩu; cần SMTP thật khi deploy |
| `/tai-khoan/xac-minh-email` | Mở từ link trong email xác minh, không cần đăng nhập ([email.md](email.md)) |
| `/tai-khoan/dia-chi` | Sổ địa chỉ và địa chỉ mặc định |
| `/tai-khoan/yeu-thich` | Wishlist của customer |
| `/tai-khoan/don-hang`, `/tai-khoan/don-hang/[id]` | Lịch sử/chi tiết đơn của chính customer |
| `/gioi-thieu`, `/chinh-sach-giao-hang`, `/chinh-sach-doi-tra` | Nội dung cần shop duyệt trước public |
| `/health` | Kiểm tra kết nối API/DB/Redis |

## Chạy và kiểm tra

```powershell
docker compose up -d
docker compose exec -T php php artisan migrate --force
docker compose exec -T php php artisan schedule:list
docker compose exec -T php php artisan storage:initialize
```

URL: shop `http://localhost:3000`, API health `http://localhost:8080/api/v1/health`, admin `http://localhost:8080/admin`, Horizon `http://localhost:8080/horizon`, MinIO console `http://localhost:9001`.

`STOREFRONT_MODE=live` ở env gốc (Compose) và frontend. `preview` là chế độ duyệt fixture tách riêng; không chuyển ID/giỏ/tài khoản DEMO vào DB. Đổi chế độ bằng `docker compose up -d --force-recreate frontend`. Môi trường production cố định live. SSR dùng `API_URL=http://nginx/api/v1`; browser dùng `NEXT_PUBLIC_API_URL=http://localhost:8080/api/v1`.

### Demo Xếp cốp

Trong chế độ `preview`, vào `/xep-cop` hoặc chọn **Xếp cốp** trên thanh điều hướng. Ở bước 1, chọn mẫu S, M hoặc L theo kích thước ngoài và nhóm xe gợi ý, rồi bấm **Tiếp tục xếp cốp**. Trên mobile, các nút S/M/L đổi mẫu đang xem. Nút **Chọn cốp này** xác nhận mẫu và **So sánh cả 3 cốp** mở ảnh cuộn ngang kèm bảng kích thước. Bước 2 có nút **Đổi mẫu cốp**. Bản xếp của mỗi mẫu được giữ riêng khi đổi mẫu. Demo có mẫu 9 ngăn cần xếp đủ và hai mẫu 10, 15 ngăn cho phép xếp nhiều món mỗi ngăn. Giá vỏ, nhóm sản phẩm và tọa độ các ngăn nằm trong [cấu hình mẫu](../frontend/src/data/case-preview.ts). Ảnh WebP nằm trong `frontend/public/images/xep-cop/`. Bản xếp và giỏ demo lưu theo phiên trình duyệt, riêng với giỏ xem trước của catalog. Chế độ live trả 404 cho trang demo.

Với mẫu 10 hoặc 15 ngăn, tích nhiều phiên bản, chỉnh số lượng bằng **− / +** rồi bấm **Thêm sản phẩm vào ngăn** một lần. Chi tiết ngăn cũng cho chỉnh số lượng theo tồn minh họa. Giỏ demo gom các phiên bản của cùng một sản phẩm trong ngăn đó và hiển thị số lượng cùng tiền từng dòng.

Từ thư mục `frontend/`, chạy `node --experimental-strip-types --test tools/check-case-draft.mjs` để kiểm logic. Với preview chạy tại `http://127.0.0.1:3187`, dùng `node tools/check-case-builder.mjs http://127.0.0.1:3187/` để kiểm trên Chromium. Có thể chỉ đường dẫn tới Chromium hoặc Chrome đã cài bằng biến `MYA_PREVIEW_CHROMIUM`.

Admin và customer dùng cookie phiên và CSRF riêng. Có thể kiểm tra hai luồng trong cùng trình duyệt. Endpoint customer không biến admin thành customer hoặc tự logout admin. Không lưu password/token/địa chỉ/order snapshot vào localStorage trong live mode. SessionStorage chỉ giữ request UUID của checkout chưa rõ kết quả; vẫn đọc được bản pending cũ có thêm hash.

Trang tài khoản giữ đích quay lại khi đăng nhập hoặc đăng ký từ Đơn hàng, Sổ địa chỉ và Yêu thích. Chi tiết đơn chỉ nhận ID dạng UUID, checkout tiếp tục dùng `from=checkout`. Các giá trị khác đưa khách về Tổng quan tài khoản. Laravel vẫn kiểm quyền sở hữu khi đọc từng đơn và ghi địa chỉ. Route tài khoản đặt `noindex, nofollow` riêng trong layout.

Trong Sổ địa chỉ, khách chọn địa chỉ mặc định khi tạo hoặc dùng nút **Đặt mặc định**. Nếu xóa địa chỉ mặc định, Laravel chọn một địa chỉ còn lại. Checkout đọc nhãn **Mặc định** trong **Điền từ địa chỉ đã lưu** và dùng địa chỉ khách chọn để báo giá.

Khi API trả lỗi, tra `X-Request-ID` trong access log Nginx và sự kiện Laravel `api.response_failed`. Sự kiện chứa mã HTTP, tên hoặc mẫu route đã đăng ký và loại lỗi. Không ghi URL thực, nội dung yêu cầu hoặc dữ liệu người nhận. Khi nghiệm thu staging, gửi yêu cầu lưu địa chỉ giả thiếu trường để đối chiếu lỗi `422` ở hai lớp.

## Luồng đơn website

1. Thêm SKU → giỏ lưu DB. Giỏ guest theo cookie opaque HttpOnly; customer theo user đã xác thực.
2. Nhập người nhận, chọn tỉnh/thành và nhập phường/xã cùng số nhà, tên đường → **Kiểm tra đơn hàng**. Địa chỉ đã lưu vẫn dùng được với tên tỉnh cũ. Server đọc giá/tồn/coupon thật, không tin giá và user ID từ trình duyệt.
   - Website yêu cầu chọn **Giao hỏa tốc**, **Giao nội thành** hoặc **Giao tỉnh**. Gửi mã shipping_method cùng yêu cầu quote và tạo đơn; khi đổi phương thức cần kiểm tra lại đơn. API vẫn nhận payload cũ thiếu trường này. Mã không hợp lệ bị từ chối; nhãn lấy từ máy chủ.
3. Trên mobile, chọn **Xem đơn hàng** để tới tóm tắt. Xem **Tạm tính chưa gồm phí giao hàng** hoặc **Sau giảm giá, chưa gồm phí giao hàng**, rồi chọn **Xác nhận đặt hàng**. Nếu sửa thông tin sau bước kiểm tra, chọn **Kiểm tra đơn hàng** lại.
4. Khách thấy **Đã nhận yêu cầu đặt hàng** và mã đơn. Shop liên hệ qua số điện thoại nhận hàng để báo phí giao và xác nhận. Đơn `new` xuất hiện trong **Bán hàng → Đơn hàng**. Chưa trừ kho hoặc tiêu lượt coupon.
   Nếu đã cấu hình `SHOP_NEW_ORDER_EMAIL`, Horizon gửi email báo đơn mới cho shop sau khi đơn website được lưu. Email chỉ có mã đơn và liên kết admin. Khách nhận xác nhận và mã đơn trên website.
5. Chủ shop mở đơn → **Điều chỉnh / chốt phí giao** → nhập phí, lý do, xem tổng mới rồi lưu. Phí 0 chỉ là miễn phí sau bước chốt này.
6. Staff/admin xác nhận → FEFO trừ kho và coupon consume cùng transaction. Chưa chốt phí hoặc hết kho/lượt mã thì giữ đơn mới, báo lỗi.
7. Khách xem trạng thái ở đơn thành công/lịch sử. Các dòng bị tách theo lô được gộp khi hiển thị. Sau `delivered`, customer gửi đánh giá; staff duyệt ở admin.

Guest không dùng coupon/điểm. Tài khoản mới không tự nhận đơn guest cũ. Đơn guest đọc được bằng cookie đã đặt trong tối đa 7 ngày; cookie `mya_guest` bị xóa khi đăng xuất và sau khi đăng nhập/đăng ký gộp giỏ, nên trên máy dùng chung người sau không xem được giỏ/đơn guest trước đó; mất cookie không thể lấy lại chỉ bằng mã/SĐT. Đây là giới hạn kỹ thuật của v1, chưa có luồng xác minh số điện thoại.

Khóa checkout unique theo chủ + UUID; cùng key/nội dung trả lại đơn đã lưu kể cả quote hết hạn, khác nội dung trả 409. Khi timeout/500, giữ giỏ và cùng key, không tuyên bố chắc chắn thất bại. Khi tải lại checkout, API tra cứu kết quả theo key và chủ. Sau thành công chỉ trừ các lượng đã duyệt khỏi giỏ, giữ lượng thêm sau đó.

Sửa khôi phục checkout ngày 18/10/2026: frontend tra cứu pending trước mỗi lần kiểm tra/gửi lại đơn, kể cả khách đã sửa người nhận hoặc quote đã hết hạn. Không thay khóa pending khi sửa nội dung hoặc tính lại quote. GET kết quả trả 404 chỉ có nghĩa chưa thấy đơn ở thời điểm đó, không phải bằng chứng request trước chắc chắn thất bại; lần POST tiếp theo vẫn dùng khóa cũ. Nếu request trước commit muộn, backend giữ nguyên quy tắc 409 khi nội dung khác; frontend tra cứu lại để mở đúng đơn cũ thay vì tạo yêu cầu với khóa mới. Chỉ bỏ pending sau khi nhận được đơn thành công; lỗi làm mới giỏ không biến đơn đã lưu thành thất bại. Có nút **Kiểm tra kết quả đơn trước** khi còn pending, cả lúc giỏ đã trống. Đơn khôi phục giữ thông tin đã lưu trên server; sửa form sau timeout không sửa ngược đơn cũ.

Kiểm tra hồi quy frontend dùng API/storage giả lập, không gửi request hoặc ghi DB: `docker compose exec -T frontend node tools/check-api-client.mjs`. Bao gồm timeout → sửa địa chỉ → quote mới → 404/409 do commit muộn, retry cùng khóa khi chưa có đơn, pending định dạng cũ, tải lại/giỏ trống, lỗi storage/network và lỗi refresh giỏ sau thành công. Kiểm tra này không thay thế nghiệm thu xuyên suốt với backend hoặc thao tác timeout trên browser thật.

CI chạy hai bài kiểm tra frontend bằng Node và bộ Playwright Chromium với backend thật trên PostgreSQL/Redis tạm. Các bài kiểm tra bao gồm lọc/tìm kiếm catalog trên build production, kiểm tra khoảng giá đảo ngược, điều hướng và địa chỉ trong tài khoản (kể cả kiểm tra axe trên form đăng nhập), giỏ khách sau khi đăng ký từ checkout, bỏ qua đích quay lại bên ngoài, và đăng nhập rồi gửi hai POST đồng thời cùng khóa checkout để xác nhận chỉ trả về một ID đơn. Bài catalog giả lập hai lượt đọc giỏ và phiên khách của header để không dùng chung quota với bài checkout. Truy vấn catalog và toàn bộ bài checkout vẫn gọi Laravel thật. Workflow tự tạo fixture trong DB `mya_ci`, dùng mật khẩu ngẫu nhiên cho mỗi lượt và hủy stack sau khi xong. Đừng chạy bộ Playwright trỏ vào môi trường có dữ liệu thật. Để thử trên stack cô lập, xem các bước của [workflow](../.github/workflows/security.yml).

Trong CI, mỗi bài Playwright có IP trình duyệt riêng. Các request catalog do Next.js gửi từ server dùng khóa nội bộ ngẫu nhiên của lượt chạy CI. Trước khi chạy Playwright, workflow kiểm tra Laravel trả đúng hạn mức công khai 120 yêu cầu/phút và hạn mức nội bộ 1.200 yêu cầu/phút.

Ngày 18/10/2026: bộ kiểm trên, `check-catalog.mjs`, ESLint, TypeScript và build production trong image tạm đều đạt. Browser kiểm trang checkout giỏ trống ở 1280×720 và 390×844 không thấy tràn ngang/lỗi Console; banner khôi phục và tình huống timeout được kiểm bằng component/API giả lập, chưa thử xuyên suốt browser + backend. Không tạo đơn thử trên DB local.

Không sửa tiền/tồn/điểm bằng CRUD công khai. Tổng của đơn pending là dự kiến chưa gồm phí giao; trang admin, phiếu in và CSV ghi rõ trạng thái phí. Nội dung chính sách và thông tin cửa hàng vẫn cần chủ shop duyệt trước public.

## API chính

Khi đăng nhập với thông tin không đúng, API trả HTTP 422 với `errors.credentials`. Lỗi kiểm tra định dạng vẫn gắn với từng trường.

### Đăng nhập Google cho khách hàng

1. Tạo OAuth client kiểu **Web application** trong Google Cloud. Thêm callback local `http://localhost:8080/api/v1/customer/oauth/google/callback` hoặc callback HTTPS trên host API của môi trường tương ứng.
2. Cấu hình `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` và `GOOGLE_REDIRECT_URI` trong môi trường backend. Callback phải trùng chính xác với URI trong Google Cloud. Giữ secret trong cấu hình riêng của môi trường và dùng cùng host API khi bắt đầu đăng nhập và nhận callback để giữ cookie phiên.
3. Đặt `NEXT_PUBLIC_GOOGLE_LOGIN=1` trong môi trường frontend (chỉ để hiện nút), nạp lại cấu hình backend và khởi động lại frontend local hoặc build lại image production. Đăng nhập Google chạy khi backend có đủ ba biến ở bước 2; thiếu một biến thì khách bấm nút sẽ quay về trang đăng nhập kèm thông báo lỗi. Không còn cờ thứ hai cho việc tạo khách mới. Bắt đầu với tài khoản thử trên staging.
4. Thử tạo khách mới, đăng nhập lại, email trùng, hủy tại Google và trở về checkout. Email trùng cần đăng nhập bằng mật khẩu Mya rồi bấm xác nhận liên kết trong vòng 10 phút. Gmail của khách mới được đánh dấu đã xác minh, các email khác dùng quy trình xác minh Mya.

Hai route GET `customer/oauth/google/redirect` và `customer/oauth/google/callback` dùng phiên storefront, kiểm tra state và PKCE. Liên kết lưu trong bảng `user_oauth_accounts` hiện có. Để tắt, bỏ cấu hình Google ở backend và đặt lại cờ frontend về `0` khi build. Các liên kết đã lưu được giữ lại.

Tất cả path bên dưới nằm trong `/api/v1`.

| Method | Path | Quyền |
|---|---|---|
| GET | storefront, navigation, categories, brands, products, products/{slug} | Public, DTO cache Redis 30 giây, invalidation sau commit |
| GET | search/suggest | Công khai, dùng hạn mức catalog, không cache |
| GET | offers | Công khai, không phiên, throttle catalog, HTTP cache 30 giây. Tối đa 50 [mã đang chạy và còn lượt](promotions.md), không cache Redis. |
| POST | catalog/hydrate | Chỉ đọc SKU công khai, giới hạn 100 IDs |
| GET / PUT / DELETE | cart; cart/items/{variant} | Session guest/customer, PUT số lượng tuyệt đối |
| POST | checkout/quote; checkout | Session, CSRF, rate limit, kiểm tra chủ/giỏ/quote |
| GET | orders/{uuid}; checkout/requests/{key} | Chính customer hoặc guest có cookie quyền |
| POST | customer/register, login, logout, forgot, reset | Cookie/CSRF; role customer do server đặt |
| POST | customer/verify | Link xác minh ký HMAC, hết hạn sau `AUTH_VERIFICATION_EXPIRE` phút; không cần đăng nhập |
| POST | customer/email/verification-notification | Chính customer; 3 lần/10 phút mỗi tài khoản |
| GET / PATCH | customer/me | Chính customer; có `email_verified` |
| PUT | customer/password | Mật khẩu hiện tại + confirmation |
| GET / POST | customer/addresses | Chính customer |
| PUT / DELETE | customer/addresses/{id} | Scope chủ trước khi thao tác |
| PUT | customer/addresses/{id}/default | Transaction + khóa user, một default |
| GET | customer/orders; customer/wishlist | Chính customer |
| PUT / DELETE | customer/wishlist/{product} | Chính customer |
| GET | products/{slug}/reviews | Chỉ review đã duyệt |
| GET | products/{slug}/reviews | `meta.summary`: `count`, `average` (2 chữ số), `distribution` theo sao 1–5, chỉ tính review đã duyệt; ngưỡng hiển thị điểm do frontend quyết định (3 đánh giá) |
| GET | products/{slug}/reviews/{id}/images/{index} | Công khai nhưng chỉ ảnh của review đã duyệt; cache công khai 1 giờ, không cookie |
| GET | customer/products/{product}/reviewable-orders | Chính customer; đơn đã giao có sản phẩm, chưa đánh giá |
| POST | customer/orders/{id}/reviews | Chủ đơn đã giao, sản phẩm thuộc đơn, một review/product/order; multipart tối đa 3 ảnh, 10 lần/phút |

Response single `{data}`; danh sách paginated `{data,meta}`. Tiền VND nguyên; ID JSON là string. Không trả giá vốn/lô hàng, ghi chú nội bộ, identity staff, khóa request hoặc model dump. `401/403/404/409/419/422/429` có ý nghĩa riêng; lỗi 5xx không đưa stack trace ra FE.

`GET /api/v1/offers` trả `data` là mảng các mục gồm `code`, `type` (`percent` hoặc `fixed`), `value` (chuỗi thập phân), `max_discount` (chuỗi VND hoặc null), `min_order` (chuỗi VND), `ends_at` (ISO 8601 hoặc null) và `per_user_limit` (số nguyên). Dùng `meta.requires_account` (luôn true) và `meta.requires_verified_email` (theo cấu hình) để hiển thị điều kiện. Khi tính năng tắt, `data` là `[]`. Checkout kiểm tra lại mã và tính giảm.

Catalog trả HTTP 422 với `errors.min` khi có cả hai cận giá và `min > max`. Storefront hiển thị lỗi cạnh cặp ô giá nếu mở trực tiếp URL có khoảng đảo ngược. Áp dụng, xóa, sắp xếp và phân trang dùng GET toàn trang và trỏ về vùng kết quả. Link Tất cả sản phẩm, Giá ưu đãi và việc đổi từ khóa trên trang tìm kiếm cũng dùng GET toàn trang khi đích nằm trên cùng route. Đây là giải pháp tạm cho lỗi transition RSC không commit, chờ bản Next.js ổn định vượt qua E2E production của các thao tác catalog.

- `GET /products?sort=newest` xếp theo ngày tạo giảm dần, hòa thì theo ID tăng dần. `sort=featured` ưu tiên sản phẩm nổi bật, hòa thì theo ID tăng dần như `default`. `price-asc` và `price-desc` vẫn xếp theo giá biến thể thấp nhất khớp bộ lọc.
- `GET /products?skin=...` nhận tối đa 5 giá trị cách nhau bằng dấu phẩy và trả sản phẩm khớp ít nhất một giá trị. Nếu một nhãn chứa dấu phẩy, bọc nhãn trong dấu nháy kép theo CSV và mã hóa tham số URL. Khoảng trắng ở hai đầu được bỏ qua, so khớp không phân biệt hoa thường. Giá trị ngoài danh sách `navigation.skin_types` hoặc vượt giới hạn trả 422 với `errors.skin`.
- Danh sách, chi tiết và hydrate sản phẩm trả `badges: string[]`. `new` áp dụng trong số ngày cấu hình bởi `SHOP_CATALOG_NEW_BADGE_DAYS` (mặc định 30, đặt 0 để tắt). `limited_edition` và `online_only` yêu cầu giá trị boolean `true` tại khóa tương ứng trong `attributes`.
- `GET /search/suggest?q=...` nhận từ khóa từ 1 đến 120 ký tự, trả 422 nếu thiếu, rỗng hoặc quá dài. `data` có tối đa 8 mục, gồm tối đa 5 sản phẩm đang bán được, 2 thương hiệu hoạt động và 2 danh mục công khai. Khi vượt 8, giảm số sản phẩm trước. Mỗi mục có `type` (`product`, `brand` hoặc `category`), `name`, `slug`. Sản phẩm có thêm `image`, `brand` (có thể là `null`), `price` và `price_max` là hai cận giá VND nguyên của biến thể khớp đang bán được. `compare_price` là giá so sánh của biến thể rẻ nhất, hoặc `null` khi không lớn hơn giá bán. Khi bật Store, giá và điều kiện còn hàng lấy qua projection Store.
- `GET /navigation` trả `data.budgets: int[]` từ `shop.catalog_budgets` và `data.skin_types: string[]`. Các mốc VND mặc định là 200.000, 500.000 và 1.000.000. Danh sách loại da lấy từ sản phẩm công khai có biến thể đủ điều kiện hiển thị, kể cả khi hết hàng. Khi bật Store, điều kiện hiển thị biến thể lấy qua projection Store. API bỏ khoảng trắng ở hai đầu và gộp nhãn khác nhau về hoa thường, chọn dạng hiển thị nhỏ nhất theo thứ tự byte. Bộ lọc `skin` dùng chung danh sách và cache của navigation, đọc trực tiếp khi bật Store.

Giỏ và wishlist hỗ trợ `?summary=1` để đọc ID/số lượng, không tải toàn bộ thông tin sản phẩm cho header. Wishlist đầy đủ phân trang 12 sản phẩm; hồ sơ có số đếm địa chỉ/yêu thích. API cá nhân và checkout không cache công khai. Chi tiết thay đổi, giới hạn và kiểm tra hiệu năng: [performance.md](performance.md).

Từ đợt tối ưu 16–17/10: GET giỏ chưa tồn tại trả `entries: []`, `products: []`, `detailed` theo chế độ summary/full, không tạo record giỏ hoặc cookie định danh `mya_guest`. DELETE trên giỏ chưa tồn tại cũng trả rỗng. Laravel vẫn có thể ghi session/CSRF cookie theo middleware. Giỏ chỉ được tạo khi thêm hàng; định danh khách lần đầu ổn định theo phiên CSRF để hai request cùng phiên chưa nhận cookie giỏ không tạo hai giỏ khác nhau. Đăng nhập không tạo giỏ tài khoản rỗng nếu không có giỏ guest để hợp nhất. Khóa chống tạo trùng, giỏ cũ và merge khi đăng nhập được giữ.

Chi tiết sản phẩm SSR phần chính trước, sản phẩm liên quan tải độc lập bằng Suspense với tối đa 5 ứng viên để hiển thị 4 món khác. Lỗi ở khối liên quan không chặn sản phẩm chính. Nginx nén JSON của catalog công khai; response phiên khách/checkout và HTML chứa nonce vẫn private/no-store.

Next.js cache dữ liệu navigation công khai trong 30 giây. API catalog, giỏ và danh sách yêu thích chỉ trả `stock_status` (`in`, `low`, `out`) theo biến thể thay cho `sellable_stock`. Số lượng thực được kiểm ở backend khi tăng giỏ, báo giá và xác nhận đơn. Triển khai frontend và backend cùng bản vì hợp đồng DTO thay đổi.

## DB và bảo trì

Các migration checkout ban đầu thêm `unaccent`; `orders.shipping_fee_status`, `checkout_requests`, `guest_order_access`, `contact_requests`; FK/index phục vụ kết quả tư vấn và cleanup. Đơn cũ backfill `final` qua default, không thay đổi tiền hay trạng thái. Bảng contact_requests đã được gỡ theo [migration loại bỏ tư vấn và bài viết](database-complete.md#go-tu-van-va-bai-viet).

Bước hiệu năng bổ sung migration `2026_10_13_000400_index_normalized_search.php`: cột tìm kiếm chuẩn hóa bằng trigger và GIN trigram indexes. Đã áp dụng local; giữ nguyên cấu trúc nghiệp vụ.

Scheduler chạy `storefront:cleanup` lúc 02:00 giờ Việt Nam: chỉ xóa quyền guest hết hạn và giỏ guest không hoạt động 30 ngày. Không xóa đơn, giỏ customer, hoặc request idempotency. Quote tự hết hạn ở Redis sau 10 phút. Không rollback/drop các bảng có request/order live khi triển khai.

## Kiểm tra đã thực hiện

```powershell
docker compose exec -T php php tools/storefront-smoke.php
docker compose exec -T php php tools/storefront-http-smoke.php
docker compose exec -T php php tools/storefront-media-smoke.php
docker compose exec -T php php tools/order-smoke.php
docker compose exec -T php php tools/promotions-smoke.php
docker compose exec -T php php tools/reports-smoke.php
cd frontend
npx tsc --noEmit
npm run lint
npm run build
```

Script storefront kiểm tra search/filter, DTO không lộ dữ liệu, giá/tồn, replay/ownership, fee gate/FEFO, cart/merge, địa chỉ/wishlist, contact, bài/review; script HTTP đi qua Sanctum, Redis session và CSRF thật; script media kiểm tra GetObject công khai đúng prefix và chặn ảnh review/CSV. Fixture DB được rollback; không giữ tài khoản/đơn kiểm tra. Các script chỉ cho chạy local.

## Nội dung cần shop xác nhận

- Số điện thoại/email/địa chỉ, giờ hỗ trợ và phương thức phản hồi.
- Hồ sơ thương hiệu, nguồn gốc hàng và chứng nhận được phép công bố.
- Khu vực giao, thời gian xử lý/vận chuyển, phí, theo dõi đơn và giao thất bại.
- Điều kiện/thời hạn đổi trả, hàng mở hộp/đã dùng, phí gửi lại và cách xử lý.

Không công bố cam kết giao nhanh/hoàn tiền/chất lượng khi chưa được duyệt. `shop_settings` hiện giữ ngưỡng tồn/hạn; không phải CMS đầy đủ cho chính sách. Chính sách và giới thiệu được cập nhật trong mã nguồn.

## Trước khi lên VPS

- Domain frontend/API cùng parent domain, HTTPS, `SESSION_DOMAIN=.your-domain`, secure cookie, Sanctum hosts, CORS origin cụ thể. Chuyển tiếp Host/protocol và chỉ tin proxy thực.
- Cấu hình SMTP (`MAIL_MAILER=smtp`, host/port/credentials/from) và `FRONTEND_URL` để link đặt lại mật khẩu và link xác minh email đúng shop, rồi chạy `php artisan shop:mail-test <email>`. Hướng dẫn chi tiết trong [email.md](email.md). Local mail dùng log.
- Đặt `SHOP_NEW_ORDER_EMAIL` trong `backend/.env` để bật email báo đơn mới. Đặt `APP_URL` thành địa chỉ backend mà nhân viên dùng để mở admin. Nạp lại cấu hình và khởi động lại Horizon sau khi đổi các biến này. Tác vụ gửi thử tối đa 3 lần và dùng cache để tránh gửi lại sau khi mailer báo thành công. Nếu không đưa được tác vụ vào hàng đợi, lỗi được ghi log và đơn vẫn nằm trong tab **Mới**. Với lỗi gửi hết lượt thử, kiểm tra failed jobs của Horizon và thử lại sau khi xử lý nguyên nhân.
- R2/public ảnh và bucket riêng private cho CSV/ảnh review; không gắn public domain cho bucket có ảnh review riêng tư; endpoint/public URL/browser remotePatterns đúng domain. Backup PostgreSQL, thử migration trên bản sao, kiểm tra Horizon/scheduler.
- Chủ shop nhập catalog thật, duyệt chính sách/địa chỉ/kênh liên hệ. Nghiệm thu browser với tài khoản customer và admin riêng, kiểm tra layout mobile và tình huống mất mạng.
- Giữ robots noindex đến khi duyệt phát hành. Chưa nâng cấp SEO/cache/notifications/payment ngoài phạm vi.

### Thiết lập mật khẩu khách hàng

Sao lưu PostgreSQL và thử khôi phục trước migration 2026_11_19. Kiểm kê số lượng khách có bằng chứng đặt lại/đổi mật khẩu trong audit và số còn thiếu lịch sử. Migration giữ hash cũ, chỉ đánh dấu set khi có bằng chứng. Đăng nhập bằng mật khẩu thành công xác nhận bản ghi unknown.

Triển khai schema rồi cập nhật đồng bộ API, worker và frontend. **Mọi khách đang đăng nhập bị đăng xuất đúng một lần** khi bản này chạy, vì phiên cũ chưa lưu phiên bản tài khoản (khách chỉ cần đăng nhập lại; giỏ hàng lưu trên server được giữ). Nên triển khai ngoài giờ cao điểm. Refresh config và worker sau khi thay đổi. Khi tắt Google (bỏ cấu hình backend và đặt lại cờ frontend), tài khoản đã liên kết vẫn đăng nhập bằng mật khẩu nếu đã có, còn khách Google chưa có mật khẩu đặt mật khẩu qua email. Giữ schema khi rollback. Theo dõi callback lỗi, 401 sau đăng nhập và job email lỗi.

GET /api/v1/customer/me trả password_status (set, unset, unknown) và login_methods. Khách có mật khẩu đổi bằng PUT customer/password (cần mật khẩu hiện tại). Khách đăng nhập bằng Google chưa có mật khẩu (unset) và tài khoản cũ chưa rõ lịch sử (unknown) đặt mật khẩu qua liên kết email ở trang Bảo mật, vì liên kết chứng minh họ kiểm soát hộp thư; Google không cung cấp thời điểm đăng nhập (auth_time) nên không dùng bước xác nhận lại qua Google. Reset qua email kết thúc mọi phiên khách. Thư thông báo thay đổi gửi qua queue.

Nghiệm thu bằng hai trình duyệt, OAuth client thật và hộp thư thử. Kiểm thử tự động chạy tools/google-login-check.php và tools/customer-password-check.php trên database CI riêng.
