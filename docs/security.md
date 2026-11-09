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
- Secret scanner chỉ xem file tracked hiện tại. Nếu có secret trong lịch sử, thu hồi/rotate trước rồi xử lý lịch sử có kế hoạch.
- Audit 2026-10-13: production npm và Composer không báo advisory; toàn bộ npm còn advisory GHSA-vfj7-8cjw-p6xm (`braces` qua ESLint), chưa có phiên bản vá. Không chạy glob/pattern do khách cung cấp trong công cụ dev, không đưa node_modules dev vào image runtime, CI PR không có deployment secrets. Theo dõi bản vá; không downgrade framework theo đề xuất tự động `npm audit fix --force`.
- Cần kiểm tra bằng trình duyệt thật sau deploy: CSP không chặn form đăng nhập/upload, nonce khớp script hydration, headers HTTPS/HSTS, cookie Secure và việc chặn truy cập admin trái quyền. Build/HTTP checks không thay thế browser QA hay pentest.

## Session storefront hiện tại

Cập nhật tài liệu 14/10/2026 theo working tree: middleware IsolateStorefrontSession đặt cookie riêng cho api/* và sanctum/csrf-cookie trước khi session bắt đầu; admin giữ cookie riêng. Cần nghiệm thu admin/customer cùng trình duyệt và CORS/cookie trên domain thực tế. Đây là ghi nhận mã hiện tại, không báo đã deploy hoặc kiểm thử mới trong lần dọn docs.
