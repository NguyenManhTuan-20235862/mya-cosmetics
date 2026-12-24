# Bảo mật dự án

## Thay đổi đã thực hiện

- Sanctum kiểm tra dấu mật khẩu trong session; phiên cũ bị từ chối sau đổi/reset mật khẩu. Phiên đổi mật khẩu hiện tại được giữ; reset làm phiên đang đăng nhập hết hiệu lực ở request tiếp theo. Phiên legacy thiếu dấu mật khẩu và tài khoản bị khóa phải đăng nhập lại. Token đã cấp bị thu hồi khi đổi/reset mật khẩu.
- CSP website dùng nonce mới cho từng request, cấm object/iframe và framing từ website khác. HTML/RSC dùng `private, no-store`; các trang render động để nonce khớp script. Cache dữ liệu công khai trong Laravel vẫn hoạt động. CSP admin cần `unsafe-inline`/`unsafe-eval` cho Filament/Livewire/Alpine; không tuyên bố CSP admin đã loại bỏ mọi rủi ro XSS.
- Chống spam đơn: rate limit tính IPv6 theo dải /64; checkout khách có thêm trần chung `SHOP_GUEST_CHECKOUTS_PER_HOUR` (mặc định 120 đơn/giờ; chỉ đếm đơn khách tạo thành công nên request lỗi/rác không làm cạn trần; khách đã đăng nhập không bị chặn); mỗi SĐT người nhận tối đa `SHOP_PENDING_ORDERS_PER_PHONE` đơn `new` trong 24 giờ (mặc định 3, `+84…` và `0…` tính chung); mỗi SKU trong giỏ tối đa `SHOP_MAX_QTY_PER_SKU` (mặc định 30) để không dò được tồn chính xác; số lượng vượt trần (khi thêm vào giỏ, gộp giỏ lúc đăng nhập, giỏ cũ lưu từ trước, gửi đơn) được tự hạ về trần thay vì báo lỗi. Chưa có CAPTCHA.
- Các route admin ngoài panel Filament (`/admin/media`, in phiếu, ảnh đơn/đánh giá, tải báo cáo) dùng chung nhóm middleware `auth` + `AuthenticateSession` + `EnsureBackofficeUser` + `RequireBackofficeMfa`; đổi mật khẩu kết thúc phiên cũ trên cả các route này.
- Có nosniff, DENY framing, referrer policy, permissions policy; bỏ X-Powered-By frontend và ẩn phiên bản nginx. API/admin/Horizon không cache công khai.
- Ảnh upload được giải mã và tái mã hóa, giới hạn 5 MB/16 triệu pixel, loại bỏ metadata/payload dư; GIF chuyển thành PNG tĩnh, codec GD không hỗ trợ bị từ chối.
- Production PHP/FPM, Horizon, scheduler chạy `www-data`; frontend chạy `node`.
- Admin và staff phải thiết lập MFA bằng Authenticator trước khi vào panel. URL trực tiếp cho ảnh quản trị, báo cáo, phiếu giao và Horizon cũng kiểm tra MFA đã được thiết lập. Horizon chỉ dành cho admin. Filament mã hóa secret bằng APP_KEY, hash và mã hóa recovery codes khi lưu. Secret và mã khôi phục được ẩn khỏi JSON và audit.
- Production tách tài khoản DB runtime chỉ DML khỏi owner/migration. Không đổi tài khoản hay dữ liệu local đang sử dụng.
- Redis production tắt user default, ứng dụng đăng nhập user `app`, chỉ truy cập key `mya_*`; chặn nhóm lệnh admin/dangerous (ACL/CONFIG/FLUSHALL). Cache DB 1, session/queue DB 0 có prefix riêng. Không cấp quyền `KEYS`/flush cho ứng dụng; thao tác vận hành đặc biệt thực hiện ngoài app. Local giữ cấu hình Redis cũ.
- Export cho phép credentials riêng, bucket export riêng tư riêng. Phân quyền tải file vẫn kiểm tra tài khoản hiện tại.
- CI kiểm tra secrets trong file tracked, lint/type/build, Composer audit và npm audit production; tạo credentials ngẫu nhiên cho Docker/DB test riêng, chạy HTTP/security/foundation smoke rồi dọn môi trường CI. Audit dev báo riêng, không bị coi là đã sạch chỉ vì production sạch. Scanner secrets là kiểm tra mẫu cơ bản, không thay thế quét lịch sử Git.

## Chuẩn bị production

1. Điền `.env` gốc: `DB_USERNAME`/`DB_PASSWORD` là owner đã khởi tạo DB; `DB_APP_USERNAME` là tên mới (ví dụ `mya_app`), `DB_APP_PASSWORD` là mật khẩu riêng mạnh. Không đổi POSTGRES_USER của volume cũ để mong nó tự tạo user.
2. Trong `backend/.env`: APP_ENV=production, APP_DEBUG=false, APP_KEY riêng môi trường; APP_URL/FRONTEND_URL/AWS_ENDPOINT/AWS_URL dùng HTTPS; MAIL_MAILER và SMTP thực tế (xem [email.md](email.md), kiểm bằng `php artisan shop:mail-test`); SESSION_SECURE_COOKIE=true, SESSION_HTTP_ONLY=true, SESSION_SAME_SITE=lax. Hai domain shop/API cần chung parent domain; SESSION_DOMAIN=.your-domain.example, CORS_ALLOWED_ORIGINS=https://shop.your-domain.example, SANCTUM_STATEFUL_DOMAINS=shop.your-domain.example,api.your-domain.example. Nếu khác site cần thiết kế lại cookie/CORS.
3. Credentials media chỉ được đọc/ghi/xóa trong bucket media, không dùng root R2/MinIO. Export dùng AWS_EXPORT_ACCESS_KEY_ID/AWS_EXPORT_SECRET_ACCESS_KEY riêng và bucket export không có public domain/policy. Local có thể dùng credential MinIO sẵn để phát triển.
4. Tạo bucket riêng cho ảnh review, khác cả catalog và CSV; không bật public domain, public development URL hoặc anonymous read. Ảnh review đã duyệt được phục vụ qua API (`products/{slug}/reviews/{id}/images/{index}`) chứ không mở bucket; bucket local do `storage:initialize` tạo, trên production phải tạo thủ công trước khi bật tải ảnh. Điền `AWS_REVIEW_BUCKET`, `AWS_REVIEW_ACCESS_KEY_ID`, `AWS_REVIEW_SECRET_ACCESS_KEY` bằng credential riêng giới hạn ở bucket này. Ứng dụng từ chối trùng bucket, thiếu hoặc dùng chung credential production. Nếu có object `reviews/` cũ, sao lưu, sao chép giữ nguyên key sang bucket private, đối chiếu và thử quyền trước khi đổi phiên bản. Không có migration DB hay tự động xóa object. Nếu quay lại bản cũ, giữ ảnh private và tạm tắt đường xem nếu cần.
5. Thiết lập reverse proxy, chứng chỉ và cookie theo [hướng dẫn Nginx và HTTPS](#edge-nginx-và-https-trên-vps).

Sau backup, chạy từ root dự án (file production độc lập):

```sh
docker compose -f docker-compose.prod.yml build
docker compose -f docker-compose.prod.yml up -d postgres redis
docker compose -f docker-compose.prod.yml --profile tools run --rm db-provision
docker compose -f docker-compose.prod.yml --profile tools run --rm migrate
docker compose -f docker-compose.prod.yml up -d php nginx horizon scheduler frontend
```

Chạy db-provision lại sau khi đổi mật khẩu runtime. Migration dùng owner qua service tools; không cấp DDL cho tài khoản runtime để chạy migration. Tool từ chối role runtime đang sở hữu bảng/schema hoặc kế thừa role khác. Tool thu hồi quyền CREATE schema public/TEMP database từ PUBLIC; cần đánh giá nếu database dùng chung ứng dụng khác.

Không publish PostgreSQL/Redis ra host; frontend/API bind 127.0.0.1, chỉ host proxy mở 80/443. Chỉ mở SSH theo nguồn quản trị cần thiết; SSH key, tắt password/root login sau khi kiểm tra phiên quản trị thay thế hoạt động.

## Chặng 164.2 — khóa quyền Store ở PostgreSQL và chính sách cookie

**Chưa triển khai thật.** Chỉ thực hiện sau backup, migration hiện hành và quyền Go. Dừng nhận đơn/ghi nghiệp vụ, PHP/FPM, Horizon, scheduler trước khi đổi ACL. Giữ owner ở service tools; không đưa owner vào các tiến trình runtime. Xác nhận chỉ một tài khoản ứng dụng đang được sử dụng. Nếu đổi tên role, vô hiệu login role cũ theo quy trình quản trị trước cutover.

Chạy bằng owner từ root repo trên môi trường được duyệt:

~~~sh
# Migration owner, gồm 2026_12_24_000100_allow_readonly_legacy_reviews
docker compose -f docker-compose.prod.yml --profile tools run --rm migrate
docker compose -f docker-compose.prod.yml --profile tools run --rm db-provision php tools/provision-db-role.php --lock-store
# Sau deploy/migration hoặc đổi mật khẩu app: vẫn giữ lock nếu đã bật.
docker compose -f docker-compose.prod.yml --profile tools run --rm db-provision
~~~

Công cụ báo Store lock ACTIVE khi commit thành công. Nếu thất bại, ACL và trạng thái rollback cùng transaction. Metadata một dòng mya_runtime_security.store_lock thuộc owner, không ở schema public và app không có quyền đọc/ghi. Provision lại áp dụng ACL trước khi commit; không dùng cờ tích hợp để tự mở khóa. Backup toàn DB phải giữ schema này. Sau phục hồi owner chạy provision và xác minh ACL, không chỉ dựa vào restore data.

| Dữ liệu | Quyền app khi khóa |
|---|---|
| inventory_batches, inventory_movements, orders, order_items, order_status_history | SELECT; không INSERT/UPDATE/DELETE/TRUNCATE/REFERENCES/TRIGGER hoặc sử dụng sequence ghi thuộc bảng |
| products, product_variants, categories, brands | SELECT; UPDATE chỉ cột từ storeWebContentFields() và updated_at. Không INSERT/DELETE. Cột mới mặc định không được UPDATE. |
| users | Đăng ký, cập nhật, vô hiệu hóa bình thường; không DELETE vì FK ON DELETE SET NULL có thể sửa lịch sử đơn/kho |
| store_* và các bảng nội dung web khác | Giữ quyền DML hiện có; projection và nội dung web vẫn cập nhật |
| mya_runtime_security | Chỉ owner; app không thay đổi chế độ khóa được |

Khóa SQL không thay guard ứng dụng: bật cờ tích hợp Origin theo quy trình Store và khởi động tiến trình bằng role app, xác nhận không có quyền owner và phân tách phiên khách/admin. Không thêm quyền tạm để chạy qua lỗi. Kiểm bằng fixture riêng; không chạy thử SQL ghi dữ liệu thật.

**Quay lui:** dừng người ghi và nhận đơn, đối soát đơn đã được Store chấp nhận/cọc/coupon trước; không tự bật lại ghi kho legacy nếu chưa có quyết định chuyển nguồn. Tắt cờ tích hợp theo quy trình đã duyệt, chạy lệnh sau bằng owner và xác nhận Store lock INACTIVE; chỉ bật dịch vụ khi owner xác nhận dữ liệu và phương án quay lui.

~~~sh
docker compose -f docker-compose.prod.yml --profile tools run --rm db-provision php tools/provision-db-role.php --unlock-store
~~~

Mở khóa phục hồi DML legacy, không quay ngược nghiệp vụ, không cấp DDL. Migration review tương thích ACL cũ/mới; không rollback migration review khi vẫn khóa vì trigger cũ cần FOR SHARE trên orders. Khi bảo trì owner, không sửa lịch sử đóng băng trong lúc runtime phục vụ đánh giá.

**CORS/cookie:** production ép HttpOnly/Secure/SameSite=Lax trong Compose, CORS giới hạn đúng HTTPS FRONTEND_URL, dù CORS_ALLOWED_ORIGINS nhầm wildcard hoặc chứa domain khác. Không có origin HTTPS hợp lệ thì fail-closed. Local/test vẫn cho danh sách origin HTTP/HTTPS cụ thể. XSRF cookie riêng cần JavaScript đọc, không phải session cookie.

**Bằng chứng local 24/12/2026:** PostgreSQL 16.10 và PHP Docker image đã có, DB mới mya164_origin_perm_test với credentials ngẫu nhiên. Migration chain + migration mới đạt. STORE_DB_ROLE_SMOKE=1 php tools/store-db-role-smoke.php (DB _test đã migrate, chưa có marker provision) PASS 151 kiểm tra: login thật bằng runtime, quyền đọc/ghi, nội dung web Eloquent lưu được, đánh giá đơn legacy đã giao thành công, đơn chưa giao/trùng bị chặn, SQL trigger chặn đánh giá trực tiếp chưa giao, re-provision giữ khóa, mở khóa phục hồi DML và không cấp DDL. tools/store-cors-cookie-smoke.php với Laravel production config giả https://shop.example.test, array session xác nhận cookie HttpOnly/Secure/SameSite=Lax, CORS hợp lệ cho storefront và các origin khác (domain khác, giả suffix, null) không có header cho phép đọc. Đây là kiểm HTTP kernel, không thay HTTPS browser/edge staging. Workflow có bước test DB riêng; CI và TEST-07 hai hệ thống là bằng chứng riêng.

**Phụ thuộc và lịch sử Git (24/12/2026):** lock dùng filament/actions 5.12.4, openspout 4.32.0; metadata [Packagist](https://repo.packagist.org/p2/filament/actions.json) mới nhất filament/actions 5.12.7 vẫn yêu cầu ^4.23. Advisory [PKSA-fzw3-cjhk-3239](https://github.com/openspout/openspout/security/advisories/GHSA-84qc-g7hh-cwgg) ảnh hưởng 3.4.0–5.16.0, bản vá 5.16.1 ngoài dải. composer audit --locked --no-interaction exit 0 nhưng có **1 advisory High đang được bỏ qua** (reader XLSX/ODS DoS), không phải 0 lỗ hổng. Giữ ignore vì ứng dụng không đọc spreadsheet bằng openspout; kiểm lại khi Filament cho 5.16.1+ hoặc khi thêm luồng đọc file. Không ép major upgrade.

python tools/scan-secrets.py --history: 1.983 blob văn bản riêng trên mọi ref Git local, 53 blob nhị phân/quá 2 MB bỏ qua, 0 vị trí nghi ngờ theo mẫu. Không in giá trị, chỉ loại/đường dẫn/blob/line. Quét mẫu có giới hạn, không chứng minh không bao giờ có bí mật trong lịch sử/remote ref chưa có local. Nếu phát hiện credential, thu hồi/rotate và xử lý lịch sử theo quyết định riêng; không tự rewrite Git.

## Edge Nginx và HTTPS trên VPS

Mẫu [Nginx VPS](../docker/nginx/vps.conf.example) dành cho host chạy Nginx từ 1.25.1 có module SSL và HTTP/2. Hai host dùng cùng parent domain. Shop đi tới Next.js, API và `/admin` đi tới Laravel qua Nginx trong Compose. Nginx VPS là điểm public duy nhất. Cổng upstream 3000 và 8080 của Compose chỉ bind loopback.

1. Thay mọi `shop.example.com` và `api.example.com` trong mẫu. Cài fullchain và khóa riêng của chứng chỉ có SAN cho cả hai host. Nếu VPS đã có default vhost trên cổng 80/443, giữ đúng một default cho mỗi địa chỉ và cổng. Lưu bản cấu hình cũ trước khi thay, chạy `sudo nginx -t` rồi mới `sudo systemctl reload nginx`.
2. Với VPS kết nối trực tiếp, edge dùng địa chỉ TCP client để ghi đè `X-Forwarded-For` và `X-Real-IP`. Đặt `TRUSTED_PROXIES` theo địa chỉ peer Nginx trong Compose thực sự chuyển tới PHP qua `REMOTE_ADDR`. Địa chỉ này có thể là gateway Docker. Xác minh từ mạng khác rằng log ứng dụng ghi đúng IP khách và header tự gửi không thay được IP đó. Nếu có CDN, cấu hình real IP theo CIDR chính thức của CDN trước khi nhận địa chỉ client từ header của họ, xác thực TLS tới origin và giới hạn đường vào origin theo sơ đồ đã chốt.
3. Để HSTS tắt trong lần chạy đầu. Khi cả hai host và quy trình gia hạn chứng chỉ đã được xác minh, bật dòng HSTS ở cả hai vhost HTTPS với `max-age=300` rồi tăng dần sau khi theo dõi (gợi ý 300 → 86400 → 31536000). Giữ phạm vi từng host tới khi rà hết các subdomain. Khi quay lại cấu hình trước, giữ một đường HTTPS hoạt động cho trình duyệt đã ghi nhớ HSTS.

Ví dụ giá trị staging, dùng hostname thực trước khi build:

```dotenv
# .env gốc (Docker Compose)
NEXT_PUBLIC_API_URL=https://api.example.com/api/v1
NEXT_PUBLIC_STORAGE_URL=https://media.example.com
STORAGE_INTERNAL_URL=

# backend/.env (Laravel)
APP_URL=https://api.example.com
FRONTEND_URL=https://shop.example.com
AWS_URL=https://media.example.com
SANCTUM_STATEFUL_DOMAINS=shop.example.com,api.example.com
SESSION_DOMAIN=.example.com
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
CORS_ALLOWED_ORIGINS=https://shop.example.com
```

Điền `AWS_ENDPOINT` theo nhà cung cấp S3/R2 qua HTTPS. Giữ `API_URL` nội bộ của frontend theo Compose. Sau khi đổi biến `NEXT_PUBLIC_*`, build lại frontend và cập nhật container trước khi kiểm browser. Chỉ đặt cookie ở parent domain dùng chung với các subdomain do shop quản lý.

### Kiểm lại trên staging

```sh
curl -sSI 'http://shop.example.com/san-pham?q=son'
curl -sSI 'http://api.example.com/api/v1/health'
curl -sS -o /dev/null -w 'DNS=%{time_namelookup} TCP=%{time_connect} TLS=%{time_appconnect} HTTP=%{http_version} redirects=%{num_redirects}\n' 'https://api.example.com/api/v1/health'
openssl s_client -connect api.example.com:443 -servername api.example.com -verify_hostname api.example.com -verify_return_error -alpn h2 -tls1_2 </dev/null
openssl s_client -connect api.example.com:443 -servername api.example.com -verify_hostname api.example.com -verify_return_error -alpn h2 -tls1_3 </dev/null
for host in shop.example.com api.example.com; do
  for record in A AAAA CNAME; do dig "$host" "$record" +noall +answer +stats; done
done
curl -si -X OPTIONS 'https://api.example.com/api/v1/customer/login' \
  -H 'Origin: https://shop.example.com' \
  -H 'Access-Control-Request-Method: POST' \
  -H 'Access-Control-Request-Headers: content-type,x-xsrf-token'
```

- Mỗi URL HTTP trả 308 một lần sang HTTPS đúng hostname, giữ path/query. Host lạ qua HTTP bị từ chối, SNI lạ qua TLS bị từ chối. Kiểm tra chain, SAN, cipher và ALPN trên cả hai host. Lưu TTL từ kết quả dig và phân biệt mốc tích lũy của curl khi tính thời gian từng chặng. Nếu dùng CDN, kiểm cả đường tới CDN và từ CDN tới origin theo hạ tầng thực tế.
- Lặp preflight với một origin ngoài allowlist. Origin hợp lệ nhận đúng `Access-Control-Allow-Origin` và `Access-Control-Allow-Credentials: true`. Origin ngoài allowlist không được trình duyệt cấp quyền. Khi allowlist chỉ có một origin, phản hồi có thể vẫn trả hostname shop cố định. Giá trị đó phải khác origin ngoài allowlist.
- Trên cùng trình duyệt, dùng tài khoản thử để đăng nhập admin và khách, thêm giỏ, đặt đơn thử rồi đăng xuất từng bên. Phiên admin và khách phải độc lập. Hai cookie phiên có Secure, HttpOnly, SameSite=Lax. `MYA-XSRF-TOKEN` có Secure, SameSite=Lax và JavaScript cần đọc được. Kiểm Console/Network để phát hiện mixed content. Khi ghi kết quả, giữ tên và cờ cookie, loại bỏ giá trị.

## Giới hạn request storefront

- Tạo `STOREFRONT_INTERNAL_KEY` ngẫu nhiên riêng cho mỗi môi trường, tối thiểu 32 ký tự (ví dụ dùng `openssl rand -hex 32`). Đặt trong `.env` gốc của Compose production. Next.js và Laravel cần nhận cùng giá trị. Không đặt vào biến `NEXT_PUBLIC_*`, URL hoặc log. Khi đổi khóa, triển khai lại cả hai container cùng đợt.
- Catalog công khai giữ 120 request/phút/IP. GET nội bộ đã xác thực có trần 1200 request/phút cho cả nhóm SSR. Edge Nginx xóa header `X-Mya-Storefront-Key` từ bên ngoài. Nếu dùng edge khác, cấu hình tương đương và đo 429 trên staging trước khi mở public.
- Login và quên mật khẩu giới hạn riêng theo IP, email chuẩn hóa + IP và email trên nhiều IP. Các khóa giới hạn theo email dùng HMAC để không ghi địa chỉ thô vào cache.
- `/api/v1/health` công khai chỉ trả `status` (200 `ok` hoặc 503 `degraded`) và bị giới hạn theo throttle `catalog`. Chi tiết `database`, `redis`, `trusted_proxy_config`, `internal_key_config` chỉ trả khi request gửi đúng header `X-Mya-Storefront-Key`.
- Health production trả 503 (chi tiết `trusted_proxy_config: error`) nếu không có danh sách IP/CIDR hợp lệ, và 503 (`internal_key_config: error`) nếu `STOREFRONT_INTERNAL_KEY` ngắn hơn 32 ký tự. Wildcard và CIDR `/0` bị bỏ qua. Kiểm thêm IP khách thực tế từ mạng bên ngoài vì health chỉ xác minh cấu hình.

## Triển khai MFA cho trang quản trị

1. Giới hạn truy cập trang quản trị trong lúc đăng ký. Cho ít nhất một admin đăng ký Authenticator, cất recovery codes ở nơi an toàn và thử đăng nhập lại bằng OTP trước khi mở quản trị. Cho từng staff đăng ký trên thiết bị riêng.
2. Trên staging, thử đăng ký mới, đăng nhập bằng OTP và dùng recovery code một lần cho cả hai vai trò. Thử URL quản trị trực tiếp và kiểm tra phiên khách vẫn hoạt động độc lập. Giữ QR, OTP và recovery codes ngoài log, HAR, ảnh chụp và Git.
3. Nếu nâng từ bản MFA tùy chọn đã có người dùng, đăng xuất các phiên quản trị cũ và thu hồi trạng thái ghi nhớ đăng nhập của các tài khoản quản trị trong đợt chuyển đổi. Các phiên đã có từ trước có thể được Filament tiếp tục dùng nếu tài khoản đã đăng ký MFA. Yêu cầu đăng nhập lại trước khi mở truy cập từ Internet.
4. Nếu mất điện thoại, dùng một recovery code để đăng nhập và một mã chưa dùng khác để [thay Authenticator trong Hồ sơ](admin.md#đăng-nhập-quản-trị-với-authenticator). Nếu thiếu mã, liên hệ admin dự phòng hoặc người vận hành đã được xác minh danh tính. Xác nhận quy trình khôi phục trên staging trước khi mở Internet.

## Kiểm tra

```sh
docker compose exec -T php php tools/storefront-http-smoke.php
docker compose exec -T php php tools/storefront-abuse-smoke.php
docker compose exec -T php php tools/security-smoke.php
docker compose exec -T php php tools/email-verification-smoke.php
docker compose exec -T php php tools/admin-route-session-smoke.php
docker compose exec -T php php tools/admin-page-smoke.php
docker compose exec -T php composer audit
cd frontend
npm audit --omit=dev
npm audit
npm run lint
npm run build
```

HTTP smoke dùng fixtures rollback, kiểm tra CSRF/ownership và hai phiên đổi/reset mật khẩu. Security smoke cấp role tạm trong transaction rồi rollback, xác minh DML được phép còn DDL/CREATE ROLE/TEMP bị từ chối, ảnh giả/payload bị loại. Không chạy smoke local trên production.

## G5 — Quyết định mở public và khôi phục

**Trạng thái 09/11/2026: chưa mở public.** CI đã qua trên commit nền `7be073e`. Quyết định cuối cần kiểm đúng commit, image và cấu hình sẽ chạy sau khi tích hợp các thay đổi. [CI của bản nền](https://github.com/NguyenManhTuan-20235862/mya-cosmetics/actions/runs/42552552747)

| Điều kiện | Bằng chứng hiện có | Việc cần chốt trước khi mở |
|---|---|---|
| Ảnh review, CSV và MFA | Local đã có kiểm tra từng phần ở G1.1–G3. G1.1 và G1.2 vẫn ở nhánh riêng. | Tích hợp, kiểm URL đối tượng private và tài khoản admin/staff trên staging, gồm thử khôi phục MFA. |
| Domain và hạ tầng | G2/G3 đã chạy với hostname mẫu và Docker tạm. | Xác minh chứng chỉ/gia hạn, HTTPS/HSTS, header/CSP, proxy, CORS/cookie và quyền R2/S3 trên domain thật. |
| Luồng bán hàng và hiệu năng | Smoke giỏ/checkout đã qua. Baseline G4 có LCP danh sách mobile 5,05 giây cache lạnh và 3,62 giây cache nóng với ảnh placeholder. | Thử từ catalog tới quản trị xử lý đơn trên staging. Đo lại mobile với ảnh thật, dùng trace để xác nhận nguyên nhân chậm và kiểm hồi quy sau thay đổi. |
| Sao lưu và quay lại | Diễn tập restore PostgreSQL và object giả lập đã qua trong Docker local. | Chốt nơi lưu, mã hóa, retention, RPO/RTO và thử lại từ bản lưu ngoài VPS trên staging. Ghi digest image cùng cấu hình có thể quay lại. |
| Người phụ trách | Phân vai theo chức năng bên dưới. | Chốt tên chủ shop duyệt mở public, người kỹ thuật trực đợt mở và kênh báo lỗi. |

### Sao lưu và thử khôi phục

1. **Ghi mốc sao lưu.** Ghi thời điểm, commit, digest image, migration, phiên bản PostgreSQL, phiên bản cấu hình và secret ID. Chốt mức mất dữ liệu chấp nhận được (RPO), thời gian khôi phục (RTO), lịch chạy và retention trước khi dùng thật.
2. **Sao lưu DB và object cùng mốc.** Dùng tài khoản owner với `pg_dump --format=custom --no-owner --no-privileges`. Lưu bản mã hóa ngoài VPS và xác minh checksum. `pg_dump` sao lưu một database. Giữ quy trình tạo role/quyền riêng. Lưu manifest object theo bucket/key, phiên bản hoặc checksum. Giữ versioning hoặc phối hợp khoảng dừng ghi nếu cần một mốc nhất quán giữa DB và object. Tách các bucket catalog, ảnh review riêng tư và CSV riêng tư theo cấu hình triển khai. Lưu `APP_KEY` và các key giải mã cũ đang dùng trong kho bí mật tách biệt, ghi tham chiếu trong manifest. [Tài liệu PostgreSQL 16 về pg_dump](https://www.postgresql.org/docs/16/app-pgdump.html)
3. **Khôi phục trong môi trường cô lập.** Xác nhận đúng database đích trống và bucket đích riêng. Giải mã và kiểm checksum bản lưu. Dùng `pg_restore --no-owner --no-privileges --single-transaction --exit-on-error` vào DB đích rồi cấp lại quyền runtime theo quy trình production. Khôi phục object theo manifest, giữ key/MIME, áp lại policy theo vai trò và đối chiếu checksum. Dùng đúng key giải mã trước khi thử MFA hoặc trường mã hóa. Bật worker, scheduler và tích hợp gửi mail sau khi đã xác minh chúng trỏ đúng môi trường. [Tài liệu PostgreSQL 16 về pg_restore](https://www.postgresql.org/docs/16/app-pgrestore.html)
4. **Kiểm và ghi thời gian thực tế.** Chạy audit DB chỉ đọc, so số đơn/tổng tiền, lịch sử trạng thái, tồn/ledger và tham chiếu ảnh. Kiểm ảnh public đọc được, bucket private từ chối anonymous và người có quyền lấy đúng dữ liệu qua ứng dụng. Ghi thời gian từ lúc lấy bản lưu đến khi phục hồi dịch vụ. Chỉ dùng môi trường diễn tập để đo.

### Diễn tập local ngày 09/11/2026

Dùng PostgreSQL 16.10, MinIO, Redis và image PHP của commit nền trong Docker cô lập. Dùng service ứng dụng tạo giỏ khách, đặt đơn, chốt phí và xác nhận qua luồng quản trị. Sau đó dump custom-format và restore vào DB đích mới, trên cùng PostgreSQL tạm. Đối chiếu trạng thái, tổng tiền, lịch sử, khóa chống trùng, tồn/ledger FEFO, tham chiếu ảnh và giải mã bí mật MFA bằng cùng khóa thử. Audit DB trả 0 bất nhất ở 14 nhóm.

Sao lưu một ảnh catalog và một CSV giả lập vào thư mục tạm, sau đó phục hồi sang hai bucket đích riêng. Cả hai khớp SHA-256 và MIME. Truy cập trực tiếp không xác thực nhận 200 với ảnh catalog và 403 với CSV. Dump, tạo DB đích và restore mất khoảng 1,66 giây với bộ dữ liệu nhỏ. Chưa đo RTO thực tế. Chưa thử kho sao lưu ngoài VPS, quy trình giải mã bản sao thật, R2/S3 thật hoặc giao diện admin trên staging. Tài nguyên thử đã được dọn.

### Theo dõi và điều kiện quay lại

- **Chủ shop** xác nhận luồng đặt đơn và xử lý đơn trên staging, quyết định mở public. **Người vận hành** ghi tên người trực, commit/digest đang chạy, bản có thể quay lại, mốc backup, đường dẫn dashboard và nơi nhận cảnh báo. Giữ các giá trị bí mật trong kho bí mật.
- Theo dõi sát trong 30 phút đầu sau khi mở. Kiểm health, tỷ lệ 5xx, TTFB, đăng nhập/checkout, lỗi tải ảnh và queue. Sau đó theo dõi Web Vitals theo mobile/desktop, cache CDN nếu có, hạn chứng chỉ, dung lượng và lần backup thành công gần nhất. Ngưỡng 5xx và độ trễ cần chốt từ baseline staging cùng khối lượng request đủ để phân biệt dao động.
- **Dừng public ngay khi phát hiện dữ liệu riêng truy cập được trái quyền.** Cô lập đường truy cập và xác minh cache CDN trước khi mở lại. Với lỗi login/checkout tái hiện hoặc 5xx tăng liên tiếp vượt ngưỡng đã chốt, dừng rollout và dùng image/config đã xác minh nếu tương thích với schema. Nếu cần khôi phục DB, cô lập bản hiện tại, đánh giá dữ liệu phát sinh sau backup rồi thực hiện theo quyết định được duyệt. Sau khi quay lại, kiểm health, luồng mua hàng và quyền truy cập trước khi mở.

## Còn phụ thuộc môi trường thật

- TLS, quyền R2 thực tế, SSH/firewall và cảnh báo đăng nhập cần xác minh trên VPS. Từng admin/staff phải tự đăng ký MFA và lưu recovery codes; mã QR/OTP cần nghiệm thu trên trình duyệt thật. Redis ACL dùng prefix cố định `mya_` trong production; không đổi prefix nếu chưa đổi ACL tương ứng.
- Backup: tạo pg_dump custom-format bằng owner, mã hóa trước lưu ngoài VPS, khóa truy cập và đặt retention; thử pg_restore vào database riêng rồi kiểm tra ứng dụng. Không restore đè DB thật để thử. APP_KEY cần backup riêng có kiểm soát. Chưa có đích backup/khóa mã hóa nên chưa cấu hình lịch sao lưu thật.
- Docker logs cần rotation (production Compose đã đặt giới hạn); bổ sung cảnh báo dung lượng, lỗi queue, DB và HTTP.
- Secret scanner có chế độ tracked và lịch sử Git hữu hạn theo mục 164.2; quét định kỳ, nếu tìm thấy secret thì thu hồi/rotate trước khi xử lý lịch sử có kế hoạch.
- Audit 2026-10-13: production npm và Composer không báo advisory; toàn bộ npm còn advisory GHSA-vfj7-8cjw-p6xm (`braces` qua ESLint), chưa có phiên bản vá. Không chạy glob/pattern do khách cung cấp trong công cụ dev, không đưa node_modules dev vào image runtime, CI PR không có deployment secrets. Theo dõi bản vá; không downgrade framework theo đề xuất tự động `npm audit fix --force`.
- Cần kiểm tra bằng trình duyệt thật sau deploy: CSP không chặn form đăng nhập/upload, nonce khớp script hydration, headers HTTPS/HSTS, cookie Secure và việc chặn truy cập admin trái quyền. Build/HTTP checks không thay thế browser QA hay pentest.

## Session storefront hiện tại

Cập nhật tài liệu 14/10/2026 theo working tree: middleware IsolateStorefrontSession đặt cookie riêng cho api/* và sanctum/csrf-cookie trước khi session bắt đầu; admin giữ cookie riêng. Cần nghiệm thu admin/customer cùng trình duyệt và CORS/cookie trên domain thực tế. Đây là ghi nhận mã hiện tại, không báo đã deploy hoặc kiểm thử mới trong lần dọn docs.

Container PHP hiện chạy PHP-FPM. `IsolateStorefrontSession` đổi tên cookie session và middleware CSRF trong request storefront, rồi khôi phục cấu hình trong `finally`. Trước khi chuyển sang Laravel Octane hoặc runtime tái sử dụng worker, cần nghiệm thu xen kẽ admin/storefront trên cùng worker: từng phiên phải dùng đúng cookie và CSRF, đăng xuất một bên không ảnh hưởng bên kia, và request sau lỗi vẫn dùng cấu hình đúng.

## Nghiệm thu bảo mật G3 local — 09/11/2026

Phạm vi: commit nền `7be073e`, build image production PHP, Nginx và Next.js. Kiểm tra qua edge theo mẫu G2 trên Docker cô lập với hai hostname mẫu và CA thử. Stack dùng DB, Redis và tài khoản giả lập riêng. Kết quả áp dụng cho bản nền đã thử. Thay đổi G1.1 và G1.2 nằm ở nhánh riêng, cần kiểm lại sau khi tích hợp.

| Kiểm tra | Kết quả |
|---|---|
| Header và lỗi HTTP | Trang chủ, chi tiết sản phẩm, API health, trang đăng nhập admin và các URL 404 mẫu trả CSP, chặn nhúng khung, `nosniff`, Referrer-Policy và Permissions-Policy. Lỗi API 500 có thông báo công khai chung. Edge ẩn phiên bản Nginx và giữ HSTS tắt trong cấu hình thử. |
| Nội dung public trong image | Kiểm kê `public` và `_next/static` không thấy source map, file môi trường, bản backup hoặc lockfile trong các thư mục được phục vụ. Request mẫu tới `/.env` bị từ chối hoặc trả 404. |
| Nonce, script và cache | Nonce trong HTML khớp CSP và thay đổi giữa các lần tải. RSC có nonce mới trong header và `no-store`. HTML mẫu không chứa thẻ script trỏ sang origin ngoài. Asset Next.js có hash trả `public, immutable`. API tài khoản, giỏ và đơn thử trả `private, no-store`. Hai phiên khách thử truy cập cùng URL đơn hàng, chủ đơn nhận 200 và khách còn lại nhận 404. Yêu cầu ảnh review và CSV khi chưa đăng nhập không nhận nội dung và không được cache. |
| Kiểm tra backend có ghi | `security-smoke.php` trên PostgreSQL tạm xác nhận role ứng dụng có quyền DML và bị từ chối DDL, pipeline loại payload đính kèm và SVG, bí mật MFA được mã hóa, recovery code chỉ dùng được một lần. Đây là kiểm tra cơ chế MFA hiện có tại commit nền. |
| Audit backend | `composer audit --locked` không ghi nhận advisory hoặc package bị đánh dấu bỏ duy trì. Lockfile dùng Symfony HttpFoundation/HtmlSanitizer `7.4.23` và Livewire `4.4.8`. |
| Audit frontend | `npm audit --omit=dev` báo 0. `npm audit` báo 6 mục Trung bình từ một advisory ở `minimatch@10.2.6` qua `@typescript-eslint/typescript-estree@8.71.1`. Gói bị báo thuộc dependency phát triển của frontend dùng Next.js `15.5.29`. [GHSA-g3hv-75wg-m249](https://github.com/advisories/GHSA-g3hv-75wg-m249) |

`minimatch` bị báo nằm trong chuỗi ESLint/TypeScript và không có trong dependency runtime theo audit production. Bản vá công bố là `11.0.1`, ngoài dải `^10.2.2` mà bản `typescript-estree` hiện tại yêu cầu. Tiếp tục giữ công cụ lint trong build/CI, không đưa glob từ khách vào công cụ đó và theo dõi bản cập nhật tương thích. Không ép đổi major dependency bằng `npm audit fix --force`.

### Còn nghiệm thu trên staging

- Giữ CSP admin hiện tại trong lúc thử policy chặt hơn qua `Content-Security-Policy-Report-Only`. Dùng điểm nhận báo cáo do shop kiểm soát, bật `Reporting-Endpoints` và `report-to` trong thời gian thử. Kiểm đăng nhập, MFA, upload và form chính của Filament/Livewire. Chỉ thay policy thực thi sau khi đã kiểm luồng; lưu các vi phạm cần xử lý mà không lưu dữ liệu khách, OTP hoặc recovery codes. [CSP Report-Only](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Content-Security-Policy-Report-Only)
- Kiểm lại HTTPS/HSTS trên hostname thật theo cấu hình triển khai. Nếu dùng CDN, xác nhận không cache chung HTML/RSC và các URL tài khoản, giỏ, đơn, admin, ảnh review và CSV. Dùng hai tài khoản giả lập. Đo cache lạnh/nóng của ảnh và asset công khai, kiểm URL đổi khi thay ảnh. Kiểm Console và Network để phát hiện mixed content và tài nguyên phát sinh từ script.
