# Bảo mật dự án

## Thay đổi đã thực hiện

- Sanctum kiểm tra dấu mật khẩu trong session; phiên cũ bị từ chối sau đổi/reset mật khẩu. Phiên đổi mật khẩu hiện tại được giữ; reset làm phiên đang đăng nhập hết hiệu lực ở request tiếp theo. Phiên legacy thiếu dấu mật khẩu và tài khoản bị khóa phải đăng nhập lại. Token đã cấp bị thu hồi khi đổi/reset mật khẩu.
- CSP website dùng nonce mới cho từng request, cấm object/iframe và framing từ website khác. HTML/RSC dùng `private, no-store`; các trang render động để nonce khớp script. Cache dữ liệu công khai trong Laravel vẫn hoạt động. CSP admin cần `unsafe-inline`/`unsafe-eval` cho Filament/Livewire/Alpine; không tuyên bố CSP admin đã loại bỏ mọi rủi ro XSS.
- Có nosniff, DENY framing, referrer policy, permissions policy; bỏ X-Powered-By frontend và ẩn phiên bản nginx. API/admin/Horizon không cache công khai.
- Ảnh upload được giải mã và tái mã hóa, giới hạn 5 MB/16 triệu pixel, loại bỏ metadata/payload dư; GIF chuyển thành PNG tĩnh, codec GD không hỗ trợ bị từ chối.
- Production PHP/FPM, Horizon, scheduler chạy `www-data`; frontend chạy `node`.
- Admin có MFA ứng dụng Authenticator tùy chọn, dùng khả năng Filament đã cài, không thêm package. Bật trong Hồ sơ; lưu recovery codes ngoài trình duyệt ở nơi an toàn. Secret mã hóa bằng APP_KEY, recovery codes được Filament hash và mã hóa khi lưu; không hiện trong JSON/audit. Chưa ép mọi tài khoản bật MFA để không khóa tài khoản hiện tại.
- Production tách tài khoản DB runtime chỉ DML khỏi owner/migration. Không đổi tài khoản hay dữ liệu local đang sử dụng.
- Redis production tắt user default, ứng dụng đăng nhập user `app`, chỉ truy cập key `mya_*`; chặn nhóm lệnh admin/dangerous (ACL/CONFIG/FLUSHALL). Cache DB 1, session/queue DB 0 có prefix riêng. Không cấp quyền `KEYS`/flush cho ứng dụng; thao tác vận hành đặc biệt thực hiện ngoài app. Local giữ cấu hình Redis cũ.
- Export cho phép credentials riêng, bucket export riêng tư riêng. Phân quyền tải file vẫn kiểm tra tài khoản hiện tại.
- CI kiểm tra secrets trong file tracked, lint/type/build, Composer audit và npm audit production; tạo credentials ngẫu nhiên cho Docker/DB test riêng, chạy HTTP/security/foundation smoke rồi dọn môi trường CI. Audit dev báo riêng, không bị coi là đã sạch chỉ vì production sạch. Scanner secrets là kiểm tra mẫu cơ bản, không thay thế quét lịch sử Git.

## Chuẩn bị production

1. Điền `.env` gốc: `DB_USERNAME`/`DB_PASSWORD` là owner đã khởi tạo DB; `DB_APP_USERNAME` là tên mới (ví dụ `mya_app`), `DB_APP_PASSWORD` là mật khẩu riêng mạnh. Không đổi POSTGRES_USER của volume cũ để mong nó tự tạo user.
2. Trong `backend/.env`: APP_ENV=production, APP_DEBUG=false, APP_KEY riêng môi trường; APP_URL/FRONTEND_URL/AWS_ENDPOINT/AWS_URL dùng HTTPS; MAIL_MAILER và SMTP thực tế; SESSION_SECURE_COOKIE=true, SESSION_HTTP_ONLY=true, SESSION_SAME_SITE=lax. Hai domain shop/API cần chung parent domain; SESSION_DOMAIN=.your-domain.example, CORS_ALLOWED_ORIGINS=https://shop.your-domain.example, SANCTUM_STATEFUL_DOMAINS=shop.your-domain.example,api.your-domain.example. Nếu khác site cần thiết kế lại cookie/CORS.
3. Credentials media chỉ được đọc/ghi/xóa trong bucket media, không dùng root R2/MinIO. Export dùng AWS_EXPORT_ACCESS_KEY_ID/AWS_EXPORT_SECRET_ACCESS_KEY riêng và bucket export không có public domain/policy. Local có thể dùng credential MinIO sẵn để phát triển.
4. Đặt IP/CIDR proxy thực tế trong TRUSTED_PROXIES, không dùng `*`. Host proxy phải ghi đè X-Forwarded-For/Proto; không tin header IP từ khách. Có mẫu `docker/nginx/vps.conf.example`; thay domain/certificate. Khi dùng Cloudflare, chọn Full (strict), cấu hình chứng chỉ origin và firewall theo IP Cloudflare thực tế; không tự tin CF-Connecting-IP từ Internet.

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

## Kiểm tra

```sh
docker compose exec -T php php tools/storefront-http-smoke.php
docker compose exec -T php php tools/security-smoke.php
docker compose exec -T php composer audit
cd frontend
npm audit --omit=dev
npm audit
npm run lint
npm run build
```

HTTP smoke dùng fixtures rollback, kiểm tra CSRF/ownership và hai phiên đổi/reset mật khẩu. Security smoke cấp role tạm trong transaction rồi rollback, xác minh DML được phép còn DDL/CREATE ROLE/TEMP bị từ chối, ảnh giả/payload bị loại. Không chạy smoke local trên production.

## Còn phụ thuộc môi trường thật

- TLS, quyền R2 thực tế, SSH/firewall và cảnh báo đăng nhập cần xác minh trên VPS. Từng admin/staff phải tự đăng ký MFA và lưu recovery codes; mã QR/OTP cần nghiệm thu trên trình duyệt thật. Redis ACL dùng prefix cố định `mya_` trong production; không đổi prefix nếu chưa đổi ACL tương ứng.
- Backup: tạo pg_dump custom-format bằng owner, mã hóa trước lưu ngoài VPS, khóa truy cập và đặt retention; thử pg_restore vào database riêng rồi kiểm tra ứng dụng. Không restore đè DB thật để thử. APP_KEY cần backup riêng có kiểm soát. Chưa có đích backup/khóa mã hóa nên chưa cấu hình lịch sao lưu thật.
- Docker logs cần rotation (production Compose đã đặt giới hạn); bổ sung cảnh báo dung lượng, lỗi queue, DB và HTTP.
- Secret scanner chỉ xem file tracked hiện tại. Nếu có secret trong lịch sử, thu hồi/rotate trước rồi xử lý lịch sử có kế hoạch.
- Audit 2026-10-13: production npm và Composer không báo advisory; toàn bộ npm còn advisory GHSA-vfj7-8cjw-p6xm (`braces` qua ESLint), chưa có phiên bản vá. Không chạy glob/pattern do khách cung cấp trong công cụ dev, không đưa node_modules dev vào image runtime, CI PR không có deployment secrets. Theo dõi bản vá; không downgrade framework theo đề xuất tự động `npm audit fix --force`.
- Cần kiểm tra bằng trình duyệt thật sau deploy: CSP không chặn form đăng nhập/upload, nonce khớp script hydration, headers HTTPS/HSTS, cookie Secure và việc chặn truy cập admin trái quyền. Build/HTTP checks không thay thế browser QA hay pentest.

## Session storefront hiện tại

Cập nhật tài liệu 14/10/2026 theo working tree: middleware IsolateStorefrontSession đặt cookie riêng cho api/* và sanctum/csrf-cookie trước khi session bắt đầu; admin giữ cookie riêng. Cần nghiệm thu admin/customer cùng trình duyệt và CORS/cookie trên domain thực tế. Đây là ghi nhận mã hiện tại, không báo đã deploy hoặc kiểm thử mới trong lần dọn docs.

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
