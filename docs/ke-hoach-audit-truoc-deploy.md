# Kế hoạch bảo mật, hiệu năng và network trước khi triển khai

**Ngày lập:** 08/11/2026 · **Trạng thái:** G0–G5 đã có kết quả local từng phần; staging và mở public còn chờ nghiệm thu · **Dự án:** Mya Cosmetics

Mục tiêu: trước khi mở website cho khách, bảo vệ được dữ liệu riêng và tài khoản quản trị, xác nhận kết nối HTTPS từ trình duyệt đến hệ thống, và có số đo để biết cần tối ưu phần nào. Áp dụng cho Next.js, Laravel/Filament, Nginx, PostgreSQL, Redis và MinIO local; production sẽ dùng R2 hoặc S3.

Lần audit ban đầu mới đọc mã nguồn và cấu hình mẫu; hai cổng local không phản hồi HTTP khi Docker Engine không kết nối được. Vì vậy, các phát hiện từ mã nguồn là đầu vào của kế hoạch, không phải bằng chứng production đang lỗi hoặc đã an toàn. Các kết quả sau đó được ghi theo mốc trong tài liệu bảo mật và hiệu năng. Các chỉ số thực tế của staging còn mở.

## Thứ tự triển khai

| Giai đoạn | Thời điểm dự kiến | Kết quả phải có | Phụ thuộc |
|---|---|---|---|
| G0. Chuẩn bị | Ngày 1 | Stack thử riêng, commit và dữ liệu đo được ghi lại | Docker Desktop |
| G1. Ảnh riêng và MFA | Ngày 1–2 | Ảnh review/CSV không truy cập công khai; admin/staff dùng MFA | G0; chưa cần VPS |
| G2. VPS và kết nối | Ngày 2–3 | Domain, HTTPS, proxy, cookie và CORS chạy đúng trên staging | Domain, VPS, phương án storage/CDN |
| G3. Nghiệm thu bảo mật | Ngày 3–4 | Có bằng chứng từ response, browser và audit dependency | G1–G2 |
| G4. Đo và tối ưu | Ngày 4–6 | Baseline, điểm nghẽn và số đo trước/sau | Bản build staging ổn định |
| G5. Mở public | Cuối tuần hoặc khi đủ điều kiện | Bản triển khai kiểm chứng được, có backup và cách quay lại | G1–G4, chủ shop duyệt |

Mốc ngày là thứ tự tham khảo, không tính thời gian chờ domain hoặc VPS. Có thể làm G0/G1 và chuẩn bị mẫu cấu hình song song. Không coi các phép đo cần staging là đã đạt khi mới kiểm local.

## G0 — Chuẩn bị môi trường và cách làm

- [x] **Dev:** dùng worktree sạch dựa trên `origin/main` cho công việc mới. Giữ các thay đổi đang làm dở ở checkout chính, đặc biệt phần admin kho và checkout. Không gộp chúng vào PR audit.
- [x] **Dev:** khởi động lại Docker Desktop, xác nhận `docker compose ps` hoạt động và kiểm tra storefront/API/admin trên stack đã cài. Nếu cần dựng từ đầu, dùng stack thử riêng theo [README](../README.md), không chạy seed/demo trên database đang sử dụng.
- [x] **Dev/Ops (local):** chạy bản thử cô lập từ [Compose production](../docker-compose.prod.yml) với DB, Redis, MinIO và credentials riêng; DB/Redis không publish cổng host. Staging có domain và TLS thực tế để sang G2.
- [ ] **Chủ shop/Ops:** chốt domain storefront/API/admin, chọn R2 hay S3, vị trí terminate TLS và có dùng CDN hay không. Ghi sơ đồ đơn giản: trình duyệt → edge/Nginx → Next.js/Laravel → storage. Nếu chưa có các thông tin này, tiếp tục G1 local và đánh dấu G2 chưa nghiệm thu. Định hướng đã chốt ngày 17/11/2026: dùng Cloudflare R2 (nhiều bucket riêng, xem G1.1) và Cloudflare làm DNS, proxy, TLS phía khách; còn chốt tên miền từng host và loại chứng chỉ origin (Cloudflare Origin hoặc Let's Encrypt). VPS mục tiêu 4 vCPU, 5 GB RAM, 75 GB NVMe.
- [x] **Dev/Ops (G0):** ghi commit, phạm vi build, route và kết quả HTTP bên dưới. Điều kiện thiết bị/mạng, cache và số đo hiệu năng được ghi khi thực hiện G4.

**Nghiệm thu:** bản build và môi trường thử xác định được; storefront, API và admin mở được; test ghi chỉ chạm dữ liệu giả lập. Nếu môi trường thử lỗi, xử lý trước khi chạy tiếp; không dùng DB thật để thay thế.

### Kết quả G0 local — 09/11/2026

| Phạm vi | Kiểm tra đã thực hiện | Kết quả |
|---|---|---|
| Mã nguồn | Worktree tài liệu dựa trên `origin/main` tại commit `820e0d19d97c3d90cf4de4bb4aae0bdae7a5e0e5`. Nội dung ứng dụng trong worktree trùng commit này. | Checkout chính và thay đổi đang làm dở được giữ riêng. |
| Stack local hiện có | Bật Docker Desktop và khởi động lại các container PostgreSQL, Redis, MinIO, PHP, Nginx và Next.js. GET trang chủ, API health và trang đăng nhập admin. | Cả ba trả HTTP 200; health xác nhận DB/Redis OK. Next.js cần hoàn tất lần biên dịch đầu. Không migrate/seed DB đang dùng, không chủ động bật scheduler/Horizon. |
| Bản build thử | Dùng Compose production và override tạm riêng: image PHP/Nginx/Next.js/Redis được build từ commit trên; tạo DB, Redis và MinIO cô lập với credentials thử; storefront/API/MinIO chỉ bind loopback. | Validate Compose và build đều đạt. DB/Redis không publish cổng host. |
| Khởi động bản build thử | Tạo role runtime DB, migrate DB tạm, khởi tạo bucket ảnh và bucket CSV riêng trong MinIO tạm, tạo một admin fixture. | Storefront, API health, `/api/v1/storefront` và `/admin/login` đều HTTP 200; DB/Redis OK. Chỉ kiểm tra render trang login, chưa kiểm đăng nhập hoặc MFA. |
| Dọn stack thử | Dọn container, network, volume, tag image và cấu hình tạm của đúng Compose project G0. | Local chính vẫn được giữ nguyên. Stack thử không để chạy thường trực. |

**Phạm vi còn mở:** chủ shop chọn tiếp tục local; domain, VPS, R2/S3, CDN/TLS và staging HTTPS để sang G2. Lần này chỉ xác nhận khởi động và kết nối; không thu số đo hiệu năng và không nghiệm thu TLS, quyền R2/S3, browser hoặc CI.

## G1 — Bảo vệ ảnh riêng và tài khoản quản trị

### G1.1 — Tách ảnh review khỏi bucket public (Cao nếu deploy bucket public có ảnh riêng)

**Hiện trạng:** [ReviewImageController](../backend/app/Http/Controllers/ReviewImageController.php) đọc ảnh review bằng disk `s3`, cùng disk ảnh công khai. [Cấu hình storage](../backend/config/filesystems.php) đã có `private_exports` cho CSV. Chưa có bằng chứng ảnh bị lộ. Rủi ro xuất hiện nếu cấu hình bucket public đồng thời chứa object riêng tư: request trực tiếp vào storage có thể không đi qua kiểm quyền Laravel.

- [x] Kiểm kê object `reviews/` và tham chiếu `image_paths`; rà đường đọc, nhập/ghi và dọn ảnh. Ghi số lượng tổng hợp, không đưa dữ liệu khách vào báo cáo. Nếu chưa có ảnh review thì bỏ bước di chuyển dữ liệu.
- [x] Cấu hình disk `private_reviews` với bucket riêng tư và credential chỉ có quyền cần thiết. Cập nhật biến mẫu và hướng dẫn; tránh fallback sang disk public nếu thiếu cấu hình hoặc object. Chặn cấu hình trùng bucket public ở production. Giữ CSV tại `private_exports` và kiểm tra lại quyền tương tự.
- [x] Đổi controller sang disk riêng, giữ policy và kiểm MIME, giữ `Cache-Control: private, no-store`. Mọi đường nhập/ghi ảnh review về sau phải dùng cùng disk; không tạo proxy Next.js công khai cho ảnh review/CSV.
- [ ] Nếu có object cũ: lưu manifest và backup có kiểm soát → sao chép sang bucket private, ưu tiên giữ object key → đối chiếu số lượng và checksum có thể xác minh → thử đọc đúng quyền → chuyển cấu hình/đường đọc. Chỉ lên kế hoạch xử lý bản nguồn sau khi đã kiểm chứng và được duyệt. Nếu object riêng từng vào CDN public, đánh giá việc vô hiệu hóa đường public và purge đúng cache liên quan.
- [x] Mở rộng kiểm tra hiện có tại [storefront-media-smoke.php](../backend/tools/storefront-media-smoke.php) nếu phù hợp. Dùng fixture riêng để kiểm: staff/admin đúng quyền đọc được qua Laravel; khách/người chưa đăng nhập bị từ chối; truy cập trực tiếp không xác thực vào object private thử không nhận nội dung; ảnh catalog public vẫn tải được. Dọn đúng fixture dù kiểm tra thất bại.

**Nghiệm thu:** không lấy được nội dung ảnh review hoặc CSV qua URL công khai; người có quyền vẫn đọc được; ảnh catalog không lỗi.

**Quay lại:** giữ backup và khả năng đọc từ storage riêng tư. Nếu phải quay lại phiên bản cũ không hỗ trợ disk riêng, tạm tắt chức năng xem ảnh review đến khi khôi phục được đường đọc an toàn. Không bật public cho ảnh riêng để khắc phục lỗi truy cập.

### Kết quả G1.1 local — 09/11/2026

- Nhánh triển khai: `fix/tach-anh-review-rieng-tu`. Ứng dụng đọc ảnh review từ `private_reviews`, từ chối bucket trùng catalog/CSV và credential production thiếu hoặc dùng chung; không có đường đọc fallback.
- Kiểm kê chỉ đọc trên local chính: 0 review có ảnh, 0 tham chiếu và 0 object trong prefix `reviews/` của bucket catalog. Bước sao chép object không áp dụng cho local hiện tại; chưa thay đổi dữ liệu hay cấu hình local chính.
- Đã build PHP, chạy lint PHP và bài kiểm tra media trên MinIO cô lập: ảnh catalog đọc anonymous được; ảnh review/CSV trực tiếp trả 403; controller và policy từ chối khách, người chưa đăng nhập và tài khoản bị khóa; admin/staff đọc đúng bytes với `private, no-store` và `nosniff`. Object chỉ có ở catalog, sai MIME hoặc sai key trả 404. Guard cấu hình được kiểm với cấu hình giả lập production. Fixtures và stack tạm đã được dọn.
- Khi áp dụng nhánh vào local đã cài, dùng lệnh `storage:initialize` theo README để tạo bucket review nếu thiếu. Bước nghiệm thu quyền bucket R2/S3 và kiểm kê/di chuyển ảnh ở môi trường khác (nếu có) vẫn để mở cho staging/G2. Lượt này chưa kiểm browser, toàn bộ luồng HTTP route qua Nginx hoặc CI.

### G1.2 — Bắt buộc MFA cho admin/staff (Cao khi admin mở Internet)

- [x] Bật `isRequired: true` tại [AdminPanelProvider.php](../backend/app/Providers/Filament/AdminPanelProvider.php), giữ Authenticator và recovery codes.
- [ ] Test staging bằng tài khoản giả lập: tài khoản chưa đăng ký MFA phải hoàn thành thiết lập trước khi vào panel; tài khoản đã đăng ký phải qua xác thực; recovery code dùng được và không dùng lại được; truy cập trực tiếp URL admin vẫn qua kiểm soát. Kiểm riêng tài khoản admin và staff, đồng thời xác nhận phiên khách không đổi.
- [ ] Trước khi áp dụng lên môi trường thật: có ít nhất một admin đã cấu hình MFA; recovery codes cất an toàn, có quy trình khôi phục quyền truy cập khi mất thiết bị. Không lưu OTP/recovery codes trong Git, log hoặc HAR.

**Nghiệm thu:** admin và staff đều bị yêu cầu MFA; quy trình khôi phục đã thử trên staging.

**Quay lại:** nếu luồng thiết lập lỗi, giữ admin giới hạn truy cập và dùng quy trình khôi phục đã thử. Không mở admin ra Internet với MFA bắt buộc bị tắt.

## G2 — Cấu hình VPS, HTTPS, cookie và network

- [x] Sửa [mẫu Nginx VPS](../docker/nginx/vps.conf.example): vhost mặc định từ chối hostname ngoài danh sách; vhost hợp lệ redirect bằng hostname cố định, giữ path/query; không có vòng lặp hoặc chuỗi redirect thừa. Ẩn thông tin phiên bản ở edge. Kiểm tra cấu hình Nginx trước khi reload.
- [ ] Certificate khớp các hostname thực tế, chain đủ và có cơ chế gia hạn. Xác nhận TLS 1.2/1.3 và cipher/ALPN thực sự đàm phán. Chỉ bật HSTS sau khi HTTPS đã ổn định; chưa bật `includeSubDomains`/preload khi chưa rà các subdomain. Kiểm tra Console/Network để loại mixed content.
- [ ] Xác định proxy đáng tin cậy và cấu hình `TRUSTED_PROXIES` theo địa chỉ thực, không dùng wildcard. Edge ghi đè các header chuyển tiếp từ khách. Nếu dùng CDN, xác thực TLS CDN → origin, kiểm đúng IP khách trong log và ngăn đường truy cập trực tiếp vào origin nếu chính sách yêu cầu đi qua CDN.
- [ ] Đặt `APP_URL`, `FRONTEND_URL`, `NEXT_PUBLIC_API_URL`, URL ảnh, `SANCTUM_STATEFUL_DOMAINS`, cookie domain và CORS allowlist theo domain staging. Build lại Next.js nếu đổi biến public. Kiểm cookie phiên có Secure/HttpOnly/SameSite phù hợp; kiểm `MYA-XSRF-TOKEN` riêng vì JavaScript cần đọc token này.
- [ ] Trong cùng browser staging, thử login admin và khách, thêm giỏ, đặt đơn giả lập và đăng xuất. Kiểm phiên admin/khách độc lập; origin hợp lệ hoạt động, origin ngoài allowlist không nhận quyền CORS với credentials. Giữ header CORS chính xác, không chuyển allowlist thành wildcard.
- [ ] Ghi record DNS (A/AAAA/CNAME nếu dùng), TTL, thời gian resolve, TCP, TLS và protocol tại điểm khách kết nối. Nếu edge là Nginx và chưa có HTTP/2, bật theo phiên bản/module hỗ trợ. Nếu có CDN, kiểm cả phía khách → CDN và CDN → origin; HTTP/3 là việc cân nhắc theo số liệu, không phải điều kiện bắt buộc.

- [ ] **Cloudflare proxy:** đặt chế độ SSL Full (strict) và cài chứng chỉ origin hợp lệ trên Nginx VPS. Đặt `TRUSTED_PROXIES` theo dải IP Cloudflare công bố, không dùng wildcard. Xác minh IP khách thật trong log Laravel và rate limit. Chặn truy cập trực tiếp vào IP origin (chỉ nhận từ dải Cloudflare). Kiểm cookie phiên và `MYA-XSRF-TOKEN` đi qua proxy.
- [ ] **Sao lưu tự động:** hiện repo chỉ có hướng dẫn thủ công trong [Bảo mật](security.md), chưa có script hoặc lịch chạy. Thiết lập sao lưu hằng ngày cơ sở dữ liệu và object lên bucket R2 riêng (mã hóa, giữ 14 ngày), rồi thử khôi phục vào DB tạm. Ghi kết quả có mốc ngày.

**Nghiệm thu:** mọi host đi đúng HTTPS, cookie/CORS và IP khách đã xác minh bằng luồng thật trên staging; không có mixed content.

**Quay lại:** giữ bản cấu hình edge trước đó và thông số DNS. Nếu certificate/redirect lỗi, quay lại bản HTTPS đã hoạt động; không chuyển khách sang HTTP để chữa nhanh.

## G3 — Nghiệm thu bảo mật

Xem [kết quả kiểm thử G3 local](security.md#nghiệm-thu-bảo-mật-g3-local--09112026). Các mục dưới đây dùng để nghiệm thu trên staging.

- [ ] Lấy response cho trang chủ, chi tiết sản phẩm, API công khai, admin login và một URL không tồn tại. So CSP, HSTS, `frame-ancestors`/`X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` và `Permissions-Policy`. Ghi khác biệt giữa app và edge nếu có. Không đánh dấu đạt chỉ vì header có trong repo.
- [ ] Với [CSP admin](../backend/app/Http/Middleware/SecurityHeaders.php), thử policy chặt hơn bằng `Content-Security-Policy-Report-Only` trên staging. Rà các vi phạm từ Filament/Livewire; nghiệm thu login, MFA, upload và các form chính trước khi cân nhắc bỏ `unsafe-inline`/`unsafe-eval`. Nếu còn cần, ghi rõ lý do, phạm vi ảnh hưởng và biện pháp hạn chế truy cập.
- [ ] Kiểm kê file thực sự được publish trong image/web root: source map, file backup, `.env` và artefact nội bộ. Rà cài đặt tắt debug, lỗi thông thường và thông tin phiên bản. Thông báo công khai phải gọn; chi tiết chỉ nằm trong log được kiểm soát. Không dò hàng loạt URL nhạy cảm.
- [ ] Chạy `npm audit --omit=dev`, `npm audit` ở frontend và `composer audit --locked` ở backend; ghi commit, ngày, advisory, package/version và khả năng ảnh hưởng runtime. Sửa hoặc có biện pháp giảm thiểu theo bằng chứng. Không dùng `npm audit fix --force` để bỏ qua đánh giá.
- [ ] Kiểm kê script bên thứ ba chạy trên browser. Nếu có, xác nhận mục đích, domain, phiên bản và dữ liệu script có thể truy cập. Chỉ dùng SRI cho script tĩnh phù hợp; kiểm lại CSP và hành vi sau thay đổi.
- [ ] Xác minh HTML/RSC chứa nonce và phản hồi tài khoản, giỏ, đơn, admin, ảnh review, CSV không bị cache chung tại edge. Dùng hai tài khoản giả lập nếu có CDN; kiểm tệp tĩnh và ảnh public ở lần lạnh/nóng, và URL đổi khi thay ảnh. Giữ Redis cache cho dữ liệu công khai theo cơ chế hiện tại.

**Nghiệm thu:** có bằng chứng HTTP/browser và audit dependency mới; không có lỗi Nghiêm trọng/Cao chưa xử lý hoặc chưa được chấp nhận rõ ràng.

**Quay lại:** nếu policy CSP mới chặn nghiệp vụ, trả về CSP đã hoạt động và giữ bản siết ở Report-Only. Nếu cache riêng tư có dấu hiệu rò rỉ, tắt rule cache liên quan, cô lập luồng bị ảnh hưởng và xử lý trước khi mở public.

## G4 — Đo tốc độ và tối ưu theo bằng chứng

Xem [baseline G4 local](performance.md#baseline-g4-local--09112026) để đối chiếu khi đo trên staging.

### G4.1 — Baseline trước khi sửa

- [ ] Dùng bản production build trên staging. Đo trang chủ, danh sách, chi tiết sản phẩm; dùng giỏ/checkout giả lập để kiểm hồi quy. Giữ cùng dữ liệu, phiên bản, viewport, mức throttle và thiết bị cho từng cặp trước/sau.
- [ ] Tách cache lạnh/nóng; chạy nhiều lượt, ghi số mẫu, median và khoảng dao động. Không flush Redis/DB chung để tạo cache lạnh. Đọc phạm vi và tác động của [script kiểm tra hiệu năng](../scripts/verify-performance.ps1) trước khi chạy, chỉ dùng trên môi trường cô lập.
- [ ] Lighthouse/DevTools: lưu TTFB, LCP, CLS, ảnh hoặc phần tử LCP, số request, bytes truyền theo ảnh/font/JS/CSS, render blocking và Coverage. Dùng Performance trace với thao tác lọc/chọn biến thể/thêm giỏ để tìm tương tác chậm; điểm Lighthouse không xác nhận INP thực tế.
- [ ] Network waterfall: ghi DNS/TTL, TCP/TLS, protocol, redirect, thời điểm bắt đầu tải ảnh/font, encoding và cache hit/miss. Nếu có CDN, tách số đo origin và edge khi có thể. HAR chia sẻ phải loại cookie, token, payload checkout, URL chứa dữ liệu riêng và các header xác thực.

### G4.2 — Chọn thay đổi theo điểm nghẽn

| Tín hiệu đo được | Việc thực hiện | Kiểm tra lại |
|---|---|---|
| TTFB cao hoặc trang chủ chờ `/storefront` | Tách thời gian Next SSR, Laravel, Redis và DB; nếu payload đầu trang là nguyên nhân, tách nội dung cần sớm và phần phụ. Giữ `no-store` cho HTML/RSC có nonce. | SSR/API lạnh và nóng, thời điểm hiện banner/sản phẩm, trạng thái lỗi API. |
| Ảnh LCP nặng hoặc bắt đầu tải muộn | Chỉnh `sizes`, nguồn ảnh mobile và ưu tiên đúng ảnh LCP. Giữ Next Image/WebP và lazy loading ảnh ngoài vùng nhìn. | Kích thước tệp thực tải, LCP và chất lượng ảnh desktop/mobile. |
| Font/JS/CSS chặn render hoặc bundle có phần thừa | Dùng waterfall và Coverage để bỏ weight/subset hoặc mã thật sự không dùng; hoãn tính năng ngoài vùng nhìn khi trace chứng minh có lợi. | Số request/bytes, chữ tiếng Việt, tải banner, Quick View và zoom. |
| Tương tác chậm hoặc giao diện nhảy | Tìm long task hoặc phần tử dịch chuyển trong trace, giảm xử lý main thread và dành sẵn khung ảnh/banner. | Lọc/chọn biến thể/thêm giỏ, layout trên mobile và CLS. |
| Redirect/TLS/preflight lặp hoặc thiếu nén | Rút redirect, xác minh HTTP/2 và Brotli/gzip tại edge. Nếu có nhiều CORS preflight lặp, thử `max_age: 600` giữ allowlist; chỉ thêm preconnect/preload khi trace chỉ ra độ trễ có thể giảm. | Số OPTIONS, header CORS/encoding, protocol và kết quả đăng nhập/checkout. |
| Tệp tĩnh/ảnh công khai có cache hit thấp | Rà `Cache-Control`, `Age`, cache key và cache status; cache asset có hash và ảnh public có URL theo phiên bản. | Lần lạnh/nóng, đổi ảnh sinh URL mới và phản hồi riêng tư không bị cache. |

**Nghiệm thu:** mỗi tối ưu có số đo trước/sau cùng điều kiện và không làm hỏng luồng mua hàng. Khi có dữ liệu người dùng thật, mục tiêu p75 tách mobile/desktop: **LCP ≤ 2,5 giây, INP ≤ 200 ms, CLS ≤ 0,1**. Trước đó, báo số đo lab/staging và ghi p75 là chưa đủ dữ liệu. [web.dev: Web Vitals](https://web.dev/articles/vitals)

**Quay lại:** nếu số đo không cải thiện hoặc chức năng bị hồi quy, hoàn tác riêng thay đổi đó. Không đổi cache policy bảo mật để đạt điểm Lighthouse.

## G5 — Quyết định mở public và theo dõi

Xem [checklist G5 và kết quả diễn tập local](security.md#g5--quyết-định-mở-public-và-khôi-phục). Quyết định mở public cần kết quả nghiệm thu trên staging.

**Chủ shop và Dev/Ops kiểm tra trước khi mở public:**

- [ ] Ảnh review và CSV private, MFA admin/staff và khôi phục tài khoản đã thử.
- [ ] HTTPS, header, redirect, cookie/CORS, proxy và quyền storage đã xác minh trên domain staging; không còn lỗi Nghiêm trọng/Cao chưa xử lý hoặc chưa được chấp nhận rõ ràng.
- [ ] Luồng catalog → giỏ → đặt đơn → admin xử lý đạt trên staging. Có baseline mobile, các tối ưu đã đo lại và không có hồi quy rõ ràng.
- [ ] Robots và canonical đúng theo môi trường. Kiểm HTML trả về và header `X-Robots-Tag` trên storefront staging và public, với cả `/products/[slug]` và URL có `?variant=`. Staging phải có `noindex`. Trang sản phẩm được phép index trên public phải có canonical tuyệt đối dùng HTTPS và host public, trỏ về URL sản phẩm gốc khi các biến thể dùng chung nội dung. URL biến thể vẫn phải mở đúng lựa chọn, và các trang cần giữ riêng tiếp tục có `noindex`.
- [ ] Có backup DB/object và cấu hình cần thiết; đã thử restore trong môi trường riêng; xác định image/config có thể quay lại. Giữ `APP_KEY` và credential theo quy trình bảo mật, không gửi kèm báo cáo.
- [ ] Ghi người chịu trách nhiệm theo dõi, bản đang chạy và điều kiện quay lại: rò rỉ dữ liệu riêng, lỗi login/checkout có thể lặp lại, hoặc lỗi 5xx tăng rõ so với baseline. Chưa đạt một điều kiện trên thì giữ staging và xử lý mục còn mở.

**Sau khi mở public:** theo dõi lỗi 4xx/5xx, TTFB, Web Vitals, cache hit, lỗi ảnh, hạn certificate, backup và kết quả audit dependency. Đo từ mạng gần nhóm khách mục tiêu. Xem xét HTTP/3, CDN hoặc cache bổ sung khi số đo cho thấy lợi ích.

## Lệnh kiểm chứng và hồ sơ bàn giao

Các lệnh dưới đây là **lệnh dự kiến**, chưa chạy khi lập file. Thay domain mẫu bằng domain được phép kiểm tra. Chỉ dùng request thông thường, không khai thác, quét chủ động hoặc thử tải phá hoại.

```powershell
docker compose ps
curl.exe -I http://localhost:3000/
curl.exe -I http://localhost:8080/admin/login

curl.exe -sS -I -L --max-redirs 5 http://shop.example.com/
curl.exe -sS --compressed -o NUL -w "HTTP=%{http_version} DNS=%{time_namelookup}s TCP-ready=%{time_connect}s TLS-ready=%{time_appconnect}s TTFB=%{time_starttransfer}s Total=%{time_total}s\n" https://shop.example.com/
Resolve-DnsName shop.example.com -Type A | Select-Object Name, IPAddress, TTL
```

Các mốc curl tính từ lúc bắt đầu request; không diễn giải `TLS-ready` là thời gian bắt tay riêng. Dùng SSL Labs hoặc `openssl s_client` để kiểm certificate/TLS/ALPN trên staging được phép. Kiểm cả AAAA/CNAME nếu cấu hình thực tế có dùng.

| Hồ sơ | Tối thiểu cần ghi |
|---|---|
| Bảo mật | Route, HTTP status, header đã che giá trị nhạy cảm, kết quả MFA/media riêng, audit dependency và ngày chạy |
| Hiệu năng | Commit/image, route, mobile/desktop, điều kiện mạng/cache, số lượt, baseline và số đo sau sửa |
| Network | Domain, DNS/TTL, protocol, redirect, DNS/TCP/TLS/TTFB, encoding, cache status nếu có |
| Vận hành | Cấu hình đang dùng, phạm vi backup/restore đã thử, người phụ trách, mục còn mở và quyết định go/no-go |

**Thứ tự PR đề xuất:** ảnh riêng → MFA → mẫu VPS/cấu hình staging → sửa bảo mật theo kết quả → từng nhóm tối ưu có số đo. Mỗi PR ghi hành vi, cách kiểm, tác động cấu hình/dữ liệu và cách quay lại. Commit/push/deploy theo phạm vi được duyệt; không push thẳng `main`.

Tài liệu liên quan: [Bảo mật](security.md), [Hiệu năng](performance.md), [Tích hợp frontend–backend](fe-be-integration.md) và [mục lục](README.md).

## Checklist nghiệm thu catalog và tài khoản trên staging

Dùng dữ liệu và tài khoản thử, ghi commit hoặc image digest, giờ chạy, người kiểm và bằng chứng đã che thông tin nhạy cảm. Chỉ mở public sau khi tất cả mục dưới đây đạt.

Thay đổi category-discovery không thêm hoặc sửa migration. Trước khi triển khai, lưu digest đang chạy của storefront và Laravel cùng cấu hình tương ứng. Nếu cần rollback, triển khai lại hai image từ release trước, giữ nguyên DB và volume, rồi kiểm health, trang danh mục, lọc và đăng nhập bằng tài khoản thử. Tiêu chí đạt là health trả `200` và các luồng này hoạt động sau rollback.

| Mục | Cách kiểm | Tiêu chí đạt |
|---|---|---|
| Khóa nội bộ từng môi trường | Kiểm bằng công cụ quản lý secret rằng staging và production dùng hai khóa khác nhau, mỗi khóa dài tối thiểu 32 ký tự. So sánh kết quả khớp khóa giữa Next và Laravel trong từng môi trường dưới dạng đúng/sai. Gọi catalog qua SSR và qua edge công khai; kiểm header hạn mức và thử gửi header nội bộ giả từ client. | SSR dùng bucket 1.200/phút. Client công khai vẫn dùng 120/phút/IP. Khóa không xuất hiện trong bundle, URL, log hoặc báo cáo. |
| `TRUSTED_PROXIES` và IP khách | Từ hai mạng có IP khác nhau, gọi cùng endpoint qua đúng chuỗi CDN/edge. So IP quan sát ở Laravel với IP public nguồn. Gửi `X-Forwarded-For` giả và đối chiếu log đã che IP nếu cần. | Hai nguồn có bucket IP riêng. Laravel nhận IP thật qua peer trong allowlist; header do client tự gửi không thay được IP. Không có wildcard proxy. |
| Tải và HTTP 429 | Chốt mức tải đỉnh dự kiến trước khi chạy. Chạy 15 phút ở mức đó với cache nóng và một lượt cache lạnh, gồm danh sách, lọc, sắp xếp, phân trang, tìm kiếm và báo giá checkout. Tính request/phút theo lượt xem và từng bucket; đối chiếu cả phút cao nhất. Thử vượt hạn mức riêng bằng client thử. | **0% 429 ở mức tải đỉnh dự kiến** cho request hợp lệ. Trong bài cố tình vượt hạn mức, chỉ bucket thử vượt ngưỡng nhận 429, bucket khác tiếp tục trả 200 và bucket thử phục hồi khi hết cửa sổ. |
| Theo dõi HTTP 429 trong lúc chạy tải | Đếm từ access log của Nginx trước Laravel hoặc dashboard dùng chính log đó. Ghi thời điểm, method, đường dẫn bỏ query, status, nhóm SSR/công khai và các response header `X-RateLimit-Limit`, `X-RateLimit-Remaining`, `Retry-After`. Dùng nhãn nguồn từ proxy tin cậy, không lưu giá trị khóa, cookie hoặc payload. Theo dõi mỗi phút và toàn cửa sổ `số 429 / tổng request` theo nhóm, cùng 5xx, p95 và cache hit. Tách riêng thời gian cố tình bão hòa. | Tại tải dự kiến, đặt cảnh báo hoặc đánh dấu ngay khi nhóm nào có `429`; dashboard/log phải chỉ ra route, phút và nhóm chịu ảnh hưởng để đối chiếu với số lượt từ trình tạo tải. |
| Safari iOS | Dùng iPhone thật và Safari, kiểm hai route Son lì và danh sách sản phẩm ở portrait, rồi thử tìm kiếm tại chỗ. Thực hiện Áp dụng → tải lại → Xóa → Back, sắp xếp, phân trang và nhập URL khoảng giá sai. | URL và danh sách đồng bộ. Drawer đóng khi điều hướng, focus vào vùng kết quả và header không che vùng đó. Back giữ bộ lọc, lỗi giá đọc được cạnh hai ô. |
| Đăng nhập với backend thật | Dùng tài khoản thử staging. Thử sai mật khẩu, đăng nhập đúng từ trang tài khoản và từ checkout, sau đó tải lại. | Lỗi sai mật khẩu rõ, đăng nhập thành công chuyển đúng trang, phiên còn hiệu lực sau tải lại và không lẫn phiên admin. |
| Truy vết lỗi tạo đơn | Chạy `nginx -t` rồi triển khai cấu hình edge và image Nginx/Laravel cùng phiên bản. Gửi checkout thiếu trường để lấy `422`, đối chiếu `X-Request-ID` ở phản hồi, access log edge, Nginx nội bộ và Laravel. Kiểm `5xx` bằng lỗi giả lập chỉ trên stack cô lập. | Cùng một ID ở mọi lớp, gồm cả phản hồi lỗi. Log Laravel chỉ có ID, status và loại exception nếu có. Access log edge bỏ URL, Nginx nội bộ dùng nhãn thao tác cố định. Cookie, payload, email, điện thoại và địa chỉ không xuất hiện trong các log được kiểm. |
| Đặt lại mật khẩu với backend thật | Yêu cầu reset cho tài khoản thử, mở thư qua inbox thử, đặt mật khẩu mới, thử dùng lại link, rồi đăng nhập bằng mật khẩu cũ và mới. | Link về đúng host staging và chỉ dùng được một lần. Mật khẩu cũ bị từ chối, mật khẩu mới đăng nhập được. |
| Lưu tim với backend thật | Thử bấm tim khi chưa đăng nhập, rồi đăng nhập, lưu và bỏ lưu cùng sản phẩm. Tải lại và mở danh sách yêu thích trên cùng tài khoản thử. | Khách chưa đăng nhập vào trang đăng nhập. Thêm/xóa được ghi đúng một lần cho tài khoản thử, trạng thái thẻ khớp danh sách sau tải lại. |

Khi lập kịch bản 15 phút, nhân số lượt xem/phút của mỗi route với số request mỗi lượt cho từng bucket, rồi cộng request từ thao tác như tìm kiếm gợi ý, thêm vào giỏ và báo giá. Với catalog, đối chiếu công khai theo từng IP với 120/phút và SSR trên toàn hệ thống với 1.200/phút. Với giỏ, phiên khách và checkout, kiểm thêm bucket `storefront` 60/phút/IP. Báo giá đồng thời chịu bucket `checkout-quote` 15/phút/IP. Theo dõi riêng các IP dùng chung qua NAT và đối chiếu lại theo cửa sổ 60 giây có lưu lượng cao nhất.

### Số request tham chiếu trước khi thử tải

Đo bằng Chromium trên build production `54ca8c3`, qua Nginx và Laravel cô lập, không mock API. Mỗi dòng là một mẫu với viewport desktop mặc định. Đếm từ lúc mở trang hoặc thao tác đến khi mạng yên rồi chờ thêm 850 ms. Số đo gồm request tải trước trong cửa sổ này và phản ánh cache điều hướng tại thời điểm chạy. Đo lại trên staging với cache lạnh, cache nóng và thiết bị thực.

| Lượt xem hoặc thao tác | SSR catalog 1.200/phút | Catalog trình duyệt 120/phút/IP | Storefront 60/phút/IP | Tổng HTTP tới API |
|---|---:|---:|---:|---:|
| Trang chủ `/` | 2 | 0 | 2 | 4 |
| `/products` hoặc Son lì | 5 | 0 | 2 | 7 |
| `/products` hoặc Son lì sau lọc và sắp xếp | 5 | 0 | 2 | 7 |
| Trang 2 của `/products` hoặc Son lì | 3 | 0 | 2 | 5 |
| Mở `/search` có `q` | 5 | 1 | 2 | 8 |
| Đổi `q` ngay trên `/search` | 3 | 1 | 2 | 6 |
| Chi tiết sản phẩm | 2 | 0 | 2 | 4 |
| Bấm thêm giỏ ở trang chi tiết | 0 | 0 | 1 | 1–3 |
| Giỏ hàng | 1 | 0 | 2 | 3 |
| Mở trang đặt hàng với giỏ có hàng | 0 | 0 | 2 | 2 |
| Bấm kiểm tra đơn hàng | 0 | 0 | 1 | 2 |
| Mở trang đăng nhập | 2 | 0 | 2 | 4 |

Hai request nền trên mỗi lượt mở trang là `GET /api/v1/cart` và `GET /api/v1/customer/me`. Thao tác kiểm tra đơn hàng có một `OPTIONS` không tính vào bucket và một `POST` tính vào cả `storefront` lẫn `checkout-quote`. Với IP dùng chung, riêng 30 lượt mở trang kiểu này trong 60 giây đã đủ dùng hết bucket `storefront` trước khi gửi báo giá. Khi đo lại, ghi riêng lượt tải toàn trang và lượt chuyển trang client để tránh áp cùng số request cho hai luồng.

Với trang chi tiết, cộng hai lượt đọc nền trên mỗi lần tải toàn trang và một `PUT /api/v1/cart/items/{variant}` cho mỗi lần thêm giỏ, kể cả lần bị từ chối. Nếu cần khởi tạo CSRF hoặc CORS preflight, đếm riêng `GET /sanctum/csrf-cookie` và `OPTIONS`. Hai request đó nằm ngoài bucket `storefront`. Khoảng 1–3 HTTP ở bảng áp dụng cho lần thêm thông thường, chưa tính retry sau `419`. Ví dụ 20 lượt mở trang và 20 lần thêm giỏ từ cùng IP đã dùng đủ 60 lượt/phút trước khi tính trang khác hoặc báo giá. Khi thử tải, thống kê riêng số lần thêm, từ chối và retry để so với log Nginx.
