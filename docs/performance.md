# Hiệu năng: triển khai, kết quả và kế hoạch

## Baseline G4 local — 09/11/2026

Đo commit `7be073e` bằng image production Next.js 15.5.29, PHP 8.3 và Nginx trên Docker Desktop (12 vCPU, khoảng 7,60 GiB RAM). Dữ liệu cô lập gồm 10.001 sản phẩm, 30.001 biến thể/lô, 1.500 đơn giả lập và ảnh placeholder. Các lượt dựng stack dùng cùng mã và cách tạo dữ liệu. Local chạy HTTP trên loopback. Các kết quả bên dưới tách riêng HTTP trong Docker và render bằng Chrome trên máy host.

### HTTP trong Docker

| Trang hoặc API | Số mẫu | TTFB trung vị [min–max] | Nhận đủ response trung vị [min–max] |
|---|---:|---:|---:|
| Trang chủ | 5 | 59 [54–82] ms | 72 [68–93] ms |
| Danh sách sản phẩm | 5 | 20 [19–31] ms | 85 [69–106] ms |
| Chi tiết sản phẩm | 5 | 17 [14–18] ms | 62 [60–87] ms |
| API danh sách | 5 | 32 [27–37] ms | 35 [30–38] ms |
| API chi tiết | 5 | 32 [18–34] ms | 33 [19–36] ms |
| Giỏ khách | 3 | 38 [36–50] ms | 47 [45–57] ms |
| Đặt hàng khách | 3 | 36 [34–37] ms | 46 [39–50] ms |

Mỗi endpoint được làm nóng trước nhóm đo HTTP. Ở bài thử trì hoãn API liên quan 3 giây, HTML sản phẩm chính đến trước khoảng 2,93–2,98 giây, kể cả khi API liên quan lỗi. Nginx nén JSON catalog bằng gzip. Phản hồi giỏ giữ `private, no-store`. Smoke test về giỏ, checkout, phiên khách/admin, cache, ảnh, báo cáo và render admin đều đạt trên stack tạm.

Chạy lại HTTP bằng `pwsh -File scripts/verify-performance.ps1 -Samples 5`. Có thể thêm `-BrowserSeconds 300` để mở cổng loopback tạm cho DevTools sau khi đo HTTP.

### Chrome lab

Chrome headless 156 với profile tạm. Desktop 1365×768, DPR 1, không throttle. Mobile 390×844, DPR 2, CPU 4× chậm, mô phỏng độ trễ 80 ms, tải xuống 4 Mb/s và tải lên 1 Mb/s. Ba cặp mỗi trang và thiết bị. Xóa browser cache trước lượt lạnh, tải lại ngay để lấy lượt nóng. Redis/PostgreSQL được giữ nguyên trong từng lượt đo. Số liệu quan sát đến khoảng 1,3 giây sau sự kiện load trên desktop và 1,9 giây trên mobile.

| Trang | Desktop LCP lạnh / nóng (giây) | Mobile LCP lạnh / nóng (giây) |
|---|---:|---:|
| Trang chủ | 0,56 [0,28–7,89] / 0,20 [0,20–0,22] | 1,52 [1,32–4,14] / 0,90 [0,78–1,12] |
| Danh sách | 0,74 [0,60–0,82] / 0,40 [0,33–0,40] | 5,05 [4,30–5,07] / 3,62 [2,99–3,85] |
| Chi tiết | 0,38 [0,29–0,56] / 0,40 [0,36–0,47] | 1,56 [1,54–3,50] / 2,31 [2,19–3,85] |

Mỗi ô LCP là trung vị [min–max]. Giữ cả lượt đầu trang chủ desktop mất 7,89 giây. CLS tối đa 0,00031 trong cửa sổ quan sát. Chrome ghi nhận hai phản hồi HTTP lỗi chưa phân loại, không thấy ảnh lỗi hoặc ngoại lệ JavaScript chưa bắt trong các lượt tải đã thu thập. Header của HTML cho thấy gzip, kết nối browser là HTTP/1.1.

| Trang mobile lạnh | Request | Tổng KiB | Font | JS | CSS | Ảnh |
|---|---:|---:|---:|---:|---:|---:|
| Trang chủ | 42 | 341,7 | 165,5 | 141,3 | 10,2 | 0,8 |
| Danh sách | 32 | 289,5 | 117,4 | 134,4 | 12,5 | 0,8 |
| Chi tiết | 42 | 349,8 | 172,9 | 139,2 | 11,1 | 0,8 |

Bảng tài nguyên dùng trung vị ba lượt, gồm các response Chrome quan sát được. KiB là số byte truyền đo bởi DevTools. Trang chủ và chi tiết có LCP là tiêu đề H1. Danh sách có LCP là ảnh placeholder. Trên mobile lạnh, trung vị TTFB danh sách là 48 ms. Ảnh LCP được yêu cầu ở khoảng 0,61 giây và tải xong ở khoảng 0,71 giây, trong khi LCP trung vị là 5,05 giây.

Phép thử thao tác mobile chưa xác nhận mở bộ lọc hoặc thêm vào giỏ qua Chrome. Smoke HTTP giỏ và checkout đã qua. Chưa có thời gian tương tác đại diện từ browser.

### Chọn việc tối ưu theo số đo

- **Ưu tiên trace render danh sách mobile.** LCP còn 3,62 giây với cache nóng, và ảnh placeholder đã tải sớm trong nhóm lạnh. Cần Performance trace/Coverage để tách thời gian xử lý JavaScript, layout và vẽ. Font chiếm khoảng 117–173 KiB ở lượt lạnh. Đối chiếu preload/weight với đoạn chữ tiếng Việt thật trước khi thử giảm tải.
- **Tách chi phí catalog khi cache miss.** Trên 10.001 sản phẩm, năm lượt gọi trực tiếp service bỏ qua cache kết quả, giữ DB cùng trạng thái, cho danh sách trung vị 364 ms [195–674] và tìm kiếm trung vị 838 ms [784–923], mỗi lượt chín query. Count và truy vấn lấy sản phẩm thay nhau chậm nhất. Lượt đầu ngay sau nạp dữ liệu lớn có catalog khoảng 2,50 và 4,24 giây trong hai lần dựng. Đo tiếp hai truy vấn này riêng trên staging trước khi chỉnh query hoặc index.
- **Chưa áp dụng thay đổi runtime.** Baseline dùng ảnh placeholder và chưa có trace chỉ ra tác vụ render cụ thể. Giữ cấu hình ảnh, font, cache và SQL hiện tại cho đến khi có thử nghiệm trước/sau cùng điều kiện.

Staging vẫn cần ảnh catalog/banner thực, HTTPS và mạng tương đương người dùng, Coverage, trace lọc/chọn biến thể/thêm giỏ, và cache lạnh/nóng qua CDN nếu có. Kết quả ở đây là số đo lab. Chưa có Lighthouse, INP hoặc p75 từ người dùng thực tế. [Web Vitals](https://web.dev/articles/vitals)

## Triển khai hiện hành — 16–17/10/2026

Thực hiện kế hoạch H0–H7 bên dưới trên nhánh `fix/toi-uu-hieu-nang`, từ commit `e3895a9` cùng các thay đổi chưa commit. Không thêm package, migration, demo vào dữ liệu shop hoặc thay đổi CI. Phần ngày 13/10 ở cuối là lịch sử.

### Những phần đã thay đổi và kiểm chứng

| Nhóm | Kết quả |
|---|---|
| H0–H1: backend/local | Dependency PHP chuyển sang named volume `phpvendor`, dùng chung PHP/Horizon/scheduler; source giữ bind mount để phát triển. Cùng 300 file vendor: đọc metadata ở Windows mất 4.367,6 ms, filesystem Linux 13,9 ms trong lượt đối chứng. Chi phí I/O được xác nhận; không suy tỷ lệ tăng tốc toàn ứng dụng từ phép đo file. |
| H2: SSR | Sản phẩm liên quan là Server Component với Suspense riêng; lấy 5 ứng viên, hiển thị tối đa 4. Kiểm HTTP stream khi API liên quan chậm 3 giây hoặc lỗi 503: nội dung sản phẩm chính xuất hiện trước response liên quan; metadata/page dùng chung một lần đọc chi tiết. |
| H3: request/giỏ | GET/DELETE giỏ chưa tồn tại không tạo bản ghi hoặc cookie `mya_guest`. Không tạo giỏ tài khoản rỗng khi login mà không có giỏ guest. Định danh ở lần thêm đầu ổn định theo phiên CSRF để hai request chưa nhận cookie giỏ vẫn dùng chung một giỏ. Giữ khóa, merge, CSRF và idempotency; kiểm hai tiến trình ghi chồng lấn. Middleware vẫn có thể tạo session/CSRF cookie. |
| H4: cache/truyền dữ liệu | Gzip JSON catalog/nội dung công khai tại Nginx, có `Vary: Accept-Encoding`. Cart/checkout/account giữ private/no-store, không áp dụng quy tắc nén này. Kiểm cache nóng, invalidation sau commit, rollback và cách ly dữ liệu qua các kiểm tra hiện có; không thêm ISR/cache HTML chứa nonce. |
| H5: tài nguyên | Chỉnh `sizes` của hero, danh mục, lưới sản phẩm, gallery và gợi ý tìm kiếm theo layout. Giữ pipeline ảnh, next/font, CSS và lazy Quick View/zoom/reviews hiện có. Báo cáo bundle chạy sau build production; không có dependency mới. |
| H6: DB/admin | Profile catalog 1.000/10.000 sản phẩm, EXPLAIN trên SELECT, kiểm số query theo số dòng, dashboard và xuất CSV với dữ liệu tổng hợp riêng. Không có bằng chứng cần thêm index hoặc Meilisearch trong lượt này. Trang admin đã render HTTP 200 qua Nginx/FPM sau khi CLI biên dịch Blade. |
| H7: hồi quy | Thêm runner Docker cô lập và công cụ profile dùng lại; kiểm frontend lint/types/build, HTTP SSR, API/client/session/cart/checkout/cache/ảnh/report theo phạm vi. Kiểm mẫu desktop/mobile và bàn phím đã làm; các chỉ số browser/VPS còn mở được ghi bên dưới. |

Local sau khi đổi volume dependency, 10 lượt HTTP sau làm nóng: health median **663 ms** (550–1.724), danh sách 12 sản phẩm **648 ms** (540–1.135), đăng nhập admin **743 ms** (629–1.116). Dữ liệu hiện có 36 sản phẩm/90 biến thể/120 lô; PHP vẫn chạy dev, source Windows. Baseline nhiều giây của ngày 16/10 bên dưới có ít mẫu hơn và khác trạng thái dịch vụ/cache, chỉ dùng để nhận biết vấn đề; không công bố tỷ lệ tăng tốc chính xác. Trong lúc khởi động đã phải recreate container PostgreSQL/Redis do địa chỉ mạng Docker lỗi, giữ nguyên volume dữ liệu.

### Kết quả stack production cô lập — 17/10/2026

Project thử `mya-performance-2ea6d4f26afb`: Docker Desktop có 12 CPU và khoảng 7,60 GiB RAM, chạy PHP/Next/Nginx bằng image production, không bind mount source/dependency Windows. APP_DEBUG=false, OPcache production; sau fixture chạy Laravel optimize với APP_ENV=production. HTTP nội bộ Docker, cache nóng sau lượt làm nóng, không TLS/throttling mạng. Bộ cuối có 10.001 sản phẩm, 30.001 biến thể/lô và 1.500 đơn tổng hợp (5 đơn đã giao). Các sản phẩm tổng hợp đơn giản, không mô phỏng tải ảnh/JS hoặc dữ liệu khách thật.

| HTTP API, 10 lượt tuần tự mỗi endpoint | Median nhận đủ response | Min–max |
|---|---:|---:|
| Health | 31 ms | 24–34 ms |
| Danh sách 12 sản phẩm, cache nóng | 19 ms | 17–22 ms |
| Chi tiết sản phẩm, cache nóng | 21 ms | 19–26 ms |

| Frontend nhận đủ HTML, không phải LCP/paint | Số lượt | Median / min–max |
|---|---:|---:|
| Trang chủ | 10 | 49 / 40–84 ms |
| Danh sách | 10 | 61 / 53–98 ms |
| Chi tiết | 10 | 49 / 42–124 ms |
| Danh mục | 3 | 62 / 62–70 ms |
| Tìm kiếm | 3 | 50 / 46–63 ms |
| Giỏ guest | 3 | 29 / 27–30 ms |
| Đặt hàng guest | 3 | 28 / 27–29 ms |
| Tài khoản khi chưa đăng nhập | 3 | 41 / 41–53 ms |

Khi chủ động làm chậm/lỗi API liên quan 3 giây trong proxy thử, HTML sản phẩm chính đến trước response liên quan lần lượt khoảng 2.942 / 2.983 ms. Không lấy TTFB của loading shell làm số đo hoàn tất trang. HTTP không chạy hydration hoặc tải ảnh/font như browser.

Đây là số đo stack và cache khác với dev ở trên, không dùng phép chia hai bảng để khẳng định hiệu quả riêng của một thay đổi code. Không có baseline production toàn stack trước đợt sửa để công bố tỷ lệ tăng tốc tương ứng.

| Profile trong một tiến trình PHP, không cache DTO | Thời gian / truy vấn |
|---|---|
| Catalog 1.000 → 10.000 sản phẩm | 46,99 → 204,28 ms, đều 9 query |
| Search 1.000 → 10.000 sản phẩm | 70,33 → 391,36 ms, đều 9 query |
| Lọc danh mục/giá/tồn 1.000 → 10.000 | 74,80 → 278,68 ms, đều 12 query |
| Lấy 1 so với 12 sản phẩm ở bộ lớn | 171,01 / 184,28 ms, đều 9 query |
| Chi tiết sau cache nóng | 0,85 ms, 0 query; chưa gồm bootstrap/HTTP |
| Dashboard với 1.500 đơn | 277,61 ms, 13 query |
| Xuất CSV 300 / 1.500 dòng | 46,3 / 54,8 ms; tăng đỉnh cấp phát PHP 2 / 0 MiB so với ngay trước mỗi export |

Các số profile là từng lượt, không phải phân vị. CSV đi qua service thật, file private và đọc lô 500 dòng; kết quả 0 MiB ở lượt sau có thể do allocator dùng lại vùng nhớ, không có nghĩa export không dùng RAM. Chưa kiểm tới giới hạn 50.000 dòng, queue chờ hoặc chạy nhiều export đồng thời. EXPLAIN có execution time/buffer hits trong đầu ra công cụ; không ép planner dùng index và không thêm migration trong lượt này.

Gzip kiểm riêng trên JSON 12 sản phẩm local: HTTP 200 cả hai, **23.168 bytes không nén → 2.893 bytes gzip (giảm khoảng 87,5%)**. Đây là bytes nhận qua HTTP, không phải kích thước DTO suy từ code. Stack tạm cũng xác nhận `Content-Encoding: gzip`, `Vary` và cart private/no-store không bị quy tắc này nén.

Bundle manifest sau gzip: chủ 127.661 bytes JS / 9.053 CSS; danh sách 128.215 / 10.650; chi tiết 129.315 / 10.085; giỏ 129.960 / 9.994; tài khoản 128.211 / 9.907. JS vẫn trong khoảng 125–127 KiB, không có mức tăng vượt ngân sách 5%; không tuyên bố giảm JS ở lượt này. Tổng artifact font 206.828 bytes, 8 file preload 73.084 bytes, giữ nguyên. Đây là số manifest production, không phải tổng transfer browser.

Frontend lint/types/build, kiểm client CSRF/coalescing, PHP syntax, Compose/Nginx syntax và secret scan (cả file mới) đã đạt. Trên DB tạm: storefront HTTP/session/cart/checkout, cache/ảnh, reports và admin render đạt; hai tiến trình ghi chồng lấn giữ đủ hai món trong một giỏ, cả khi có cookie cũ lẫn khi chỉ có phiên CSRF chưa nhận cookie giỏ.

Runner cuối kết thúc thành công, gồm burst 1/5/10 lượt đọc không lỗi (median 383/92/89 ms; lượt đầu sau khoảng nghỉ có cache khác các lượt sau, không so như một đường công suất). Đã xác nhận không còn container/volume/image tag `mya-performance-*` của các lượt thử; dịch vụ local vẫn chạy, API local trả 200. Không commit/push hoặc deploy trong đợt này.

### Cách kiểm lại và vận hành

```powershell
# Profile DB chỉ đọc; không sinh fixture. Có thể ghi cache công khai theo ứng dụng.
docker compose exec -T php php tools/performance-profile.php

# PowerShell 7 + Docker Desktop: build và kiểm trên stack tạm hoàn toàn riêng.
pwsh -File scripts/verify-performance.ps1

# Tùy chọn giữ stack tạm 180 giây sau benchmark để kiểm bằng browser.
pwsh -File scripts/verify-performance.ps1 -BrowserSeconds 180
```

Runner cần image MinIO `mya-minio:2025.04.22` đã build bởi `make up`; nó chỉ tái dùng image, tạo container và dữ liệu MinIO riêng. Runner không đọc `.env` dự án: dùng env/config, credentials ngẫu nhiên, project/DB/Redis/storage/network/ports riêng. Migrate và seed admin chỉ trên DB mới; bộ dữ liệu tổng hợp chỉ nằm ở đó. Cuối cùng dọn đúng stack/volume/image tag tạm, kể cả khi kiểm tra thất bại. `--scale` của profile bị chặn ngoài DB tạm có định danh phù hợp; không chạy nó trực tiếp trên dữ liệu local. Các kiểm tra HTTP có ghi chỉ chạy trong stack cô lập này. Thời gian nghỉ 60 giây giữa các pha nhằm giữ rate limit hiện có, không tắt bảo vệ để lấy số đẹp.

Khi cập nhật local từ bản dùng `backend/vendor`: `make up`, rồi `make install-php` để cài lockfile vào volume dependency mới; không cần `make install`, seed hay reset. Sau khi đổi lockfile, chạy lại `make install-php` và recreate PHP/Horizon/scheduler theo [README](../README.md). Composer/PHP CLI chạy trong container; vendor trên máy host cũ không bị xóa. Với production image thử cùng MinIO, truyền `STORAGE_INTERNAL_URL` lúc build lẫn runtime vì rewrite Next được tạo khi build; R2/S3 qua public domain không dùng rewrite này.

### Giới hạn và nghiệm thu còn mở

- Browser đã kiểm mẫu ở desktop 1280×720 và mobile 390×844: font tải được, không thấy tràn ngang hoặc lỗi Console mới; menu và zoom đóng bằng Escape, menu trả focus. Thêm hàng trên DB tạm cập nhật số lượng giỏ. Chưa kiểm lại toàn bộ checkout/admin tương tác bằng browser; HTTP smoke không thay thế phần này.
- Ảnh thật trên local chọn hero 750px ở desktop và 384px ở mobile; ảnh danh mục 256px và 128px tương ứng. Đây là quan sát `currentSrc` ở cấu hình màn hình đã ghi, không áp dụng cho mọi DPR/ảnh. Ảnh fixture đơn sắc trong smoke nén rất mạnh, không dùng tỷ lệ đó để quảng bá ảnh mỹ phẩm thật.
- Công cụ browser hiện có không cung cấp phép đo Lighthouse/Performance entries dùng được trong lượt này. **Chưa có LCP, INP, CLS hoặc kết luận Core Web Vitals đạt**; vẫn cần đo mạng chậm/cache lạnh và bộ luồng UI đầy đủ khi công cụ phù hợp có sẵn.
- Chưa deploy/đo VPS, HTTPS, R2/CDN hoặc lượng truy cập người dùng thật. Burst 1/5/10 lượt đọc chỉ là kiểm nhỏ, không phải kiểm tải kéo dài hay cam kết công suất; 10 mẫu không đủ để công bố p95 tin cậy. Polling/badge admin giữ nguyên vì chưa có bằng chứng cần đổi.
- Hiện chưa thêm gate theo mili giây vào CI. Font/CSS/lazy loading và cấu trúc query hiện có được giữ khi kiểm chứng phù hợp; không refactor chỉ để mọi nhóm đều có thay đổi code.

## Kế hoạch được duyệt — 16/10/2026

Phần dưới giữ căn cứ, thứ tự và tiêu chí đã duyệt để đối chiếu. Kết quả hiện hành nằm phía trên; mục tiêu và các việc có điều kiện không tự trở thành kết quả đạt.

### Tóm tắt để duyệt

Thứ tự: **đo chuẩn → xử lý backend/local → render nội dung chính → giảm request và tác động của phiên khách → kiểm cache → tài nguyên frontend → DB/admin khi dữ liệu lớn → nghiệm thu**. Ưu tiên thời gian khách thực sự nhìn thấy và thao tác được với sản phẩm. Không dành giai đoạn đầu để giảm thêm vài KiB CSS khi API còn mất nhiều giây.

| Giai đoạn | Mức ưu tiên / công sức tương đối | Kết quả mong muốn |
|---|---|---|
| H0. Chuẩn hóa phép đo | Làm đầu tiên / nhỏ | Có số đo lặp lại được, phân biệt dev, production, cache lạnh/nóng |
| H1. Backend và Docker local | Cao nhất / vừa đến lớn, tùy nguyên nhân | Giải thích và loại bỏ phần độ trễ nhiều giây đã đo được |
| H2. Server rendering | Cao / vừa | Nội dung sản phẩm chính không phải đợi khối sản phẩm liên quan |
| H3. Request, giỏ và phiên khách | Cao / vừa | Khách xem hàng không tự tạo giỏ; không tăng request thừa |
| H4. Cache và truyền dữ liệu | Vừa / vừa | Giảm tải server nhưng giá, tồn, quyền và dữ liệu khách vẫn đúng |
| H5. Ảnh, font, JS, CSS | Vừa / nhỏ đến vừa | Tài nguyên phù hợp màn hình, tải phần cần trước, giữ giao diện |
| H6. DB và quản trị | Sau điểm nghẽn chính / vừa | Truy vấn, bảng admin và xuất CSV vẫn hợp lý khi dữ liệu tăng |
| H7. Nghiệm thu và kiểm tra dùng lại | Bắt buộc trước kết thúc / vừa | Có bảng trước/sau, kiểm chức năng và giới hạn đo rõ ràng |

Công sức trên là tương đối, chưa phải cam kết thời gian. Kết quả H0–H1 có thể thay đổi phạm vi các bước sau. Chỉ sửa tối ưu có bằng chứng hoặc cần bảo vệ tính đúng; mục đã tốt có thể được đóng bằng kiểm chứng, không bắt buộc tạo diff.

### Căn cứ hiện có

Ngày 16/10, đo HTTP chỉ đọc trên local, với dữ liệu có sẵn: 36 sản phẩm, 90 biến thể, 120 lô. Frontend production được build/chạy trong thư mục tạm riêng trong container, vẫn gọi backend development đang chạy. Build tạm đã dọn; không tạo sản phẩm/đơn/giỏ thử. Các lượt đo này không phải benchmark VPS hoặc kiểm tải đồng thời.

| Phép đo | Kết quả ngày 16/10 |
|---|---|
| API health, lượt đo riêng sau khi build dừng | 9,94 giây tổng HTTP |
| API 12 sản phẩm, lượt đo riêng sau khi build dừng | 12,85 giây tổng HTTP |
| Trang chủ / danh sách / chi tiết, frontend production tạm | Trung vị 17,50 / 6,19 / 17,91 giây nhận đủ HTML, ba lượt mỗi trang |
| Trang đăng nhập admin, dev | Trung vị 19,69 giây tổng HTTP, ba lượt |
| Danh sách 1 so với 12 sản phẩm, gọi service không cache | Đều 9 truy vấn; tổng thời gian SQL tương ứng 34,2 / 57,1 ms trong lượt đo này |
| Controller catalog đã có cache, sau khi ứng dụng đã bootstrap | 0 truy vấn, khoảng 0,7–4,1 ms; đây không phải độ trễ toàn HTTP |
| Banner mẫu ở chiều rộng tối ưu 640px | JPEG 158.162 bytes → WebP 21.230 bytes; MISS 536 ms, HIT 16 ms trong Docker |
| JS/CSS gzip các route được kiểm | Khoảng 124–127 KiB JS, 8,8–10,4 KiB CSS; số manifest, không phải Network browser |
| Font | 206.828 bytes tổng artifact; 8 file preload, 73.084 bytes; không đồng nghĩa browser tải toàn bộ font |

SQL đang nhanh trên catalog nhỏ; phần độ trễ chủ yếu nằm ngoài thời gian SQL đã đo. Bootstrap Laravel, autoload, middleware và I/O bind mount Windows là hướng điều tra, chưa phải nguyên nhân đã được chứng minh. Lượt CLI bootstrap khoảng 19,5 giây có OPcache CLI tắt; không so trực tiếp nó với PHP-FPM có OPcache bật. TTFB thấp của route có loading shell cũng không có nghĩa nội dung sản phẩm đã sẵn sàng. Chưa có số Lighthouse, LCP, INP hoặc CLS mới.

### H0. Chuẩn hóa cách đo

- Chọn các trang: chủ, danh sách, danh mục, tìm kiếm, chi tiết, giỏ, đặt hàng, tài khoản; thêm đăng nhập admin, danh sách đơn và dashboard bằng tài khoản fixture trong môi trường tạm.
- Tận dụng `frontend/tools/performance-report.mjs`, các công cụ backend hiện có và HTTP timing. Đọc tác động trước khi chạy; `backend/tools/performance-smoke.php` có ghi fixture nên chỉ chạy trên DB tạm đã chuẩn bị cleanup.
- Ghi commit, cấu hình CPU/RAM Docker, mode ứng dụng, lượng dữ liệu, nơi chạy request, tốc độ mạng và cách nén. Không build hoặc chạy tác vụ nặng khác trong lúc lấy mẫu nghiệm thu.
- Đo riêng lần đầu, cache lạnh và cache nóng; không flush Redis/DB chung để tạo cache lạnh. Làm nóng rồi lấy ít nhất 10 lượt tuần tự cho nhóm endpoint chính, báo median và khoảng dao động; chỉ báo p95 có ý nghĩa khi mẫu kiểm tải đủ lớn.
- Dựng bản production local riêng ở cổng/project/volume khác để so sánh cả PHP lẫn Next, không chỉ Next production + PHP dev. Dùng dữ liệu tổng hợp ở DB tạm, cấu hình tách Redis/session/queue/storage để không chạm dịch vụ local đang giữ dữ liệu. So sánh I/O với tập dữ liệu tổng hợp tương đương; không sao chép dữ liệu khách thật làm fixture.
- Đo browser desktop/mobile khi công cụ truy cập được: Network, Performance, lỗi Console, tài nguyên và thời điểm nội dung chính xuất hiện. Lighthouse dùng công cụ sẵn có; không tự cài package/runner mới.

**Nghiệm thu:** có baseline phân biệt đầy đủ dev/production và thời gian server/trình duyệt; ghi rõ phép đo chưa làm được. Đóng H0 trước khi khẳng định nguyên nhân hoặc tỷ lệ cải thiện.

### H1. Điều tra và xử lý backend/local

- Đo các lớp riêng: kết nối tới Nginx, chờ PHP-FPM, autoload/bootstrap/providers, middleware/session/cache, service và SQL. Chỉ ghi thời gian/số lượng, không ghi cookies, payload khách hoặc SQL bindings chứa dữ liệu riêng.
- Kiểm tài nguyên và hàng chờ PHP-FPM, OPcache thực tế qua FPM, cache hits/misses và trạng thái config/routes/views. Không dùng kết quả CLI OPcache tắt để kết luận FPM hỏng.
- So sánh source bind mount Windows với source/dependency nằm trong filesystem Linux/image tạm. Kiểm chi phí đọc file và polling; chỉ đề xuất WSL2/native volume nếu phép so sánh xác nhận lợi ích. Không tự di chuyển repository, `.env` hoặc dữ liệu hiện có.
- Production đã có Composer optimize-autoloader và OPcache riêng: kiểm chứng cấu hình thực sự được nạp, áp dụng cache Laravel sau khi có env runtime phù hợp, kiểm đường ghi storage/cache và user `www-data`. Không tạo config cache chứa env local trong build image.
- Chỉ sửa middleware/provider/tác vụ đồng bộ hoặc tuning FPM khi profiling chỉ ra vấn đề. Giữ kiểm quyền, CSRF, rate limit, session admin/khách và audit cần thiết.
- Giữ cách phát triển có hot reload; hướng dẫn riêng cách chạy/đo production. Nếu cần đổi Compose/Makefile, giới hạn ở việc tái hiện bottleneck đã xác nhận và cập nhật hướng dẫn chạy.

**Nghiệm thu:** chỉ rõ lớp gây chậm, có trước/sau cùng điều kiện và không còn độ trễ nhiều giây không được giải thích. API, admin và session hoạt động; không đổi dữ liệu hoặc quyền để đạt tốc độ. Nếu chưa đạt ngân sách mục tiêu ở dưới, ghi phần chậm còn lại trước khi chuyển công sức sang giảm CSS/font.

### H2. Render nội dung chính trước

- Ở `frontend/src/app/products/[slug]/page.tsx`, tách phần sản phẩm liên quan đang chờ sau API chi tiết thành Server Component với Suspense/loading riêng. Khối chính không bị lỗi hoặc chậm của khối liên quan chặn lại.
- Chỉ lấy số sản phẩm cần để hiển thị, tính cả việc loại chính sản phẩm đang xem. Mở rộng service/parameter hiện có trước khi tạo endpoint mới.
- Giữ request độc lập chạy song song và React cache cho metadata/page. Kiểm waterfall tương tự trên trang chủ, danh sách, nội dung và layout.
- Skeleton giữ kích thước hợp lý; dữ liệu chính vẫn SSR, title/404/variant theo URL vẫn đúng. Không đẩy toàn bộ trang sang client hoặc dùng `ssr:false` cho nội dung chính chỉ để giảm số đo server.

**Nghiệm thu:** mô phỏng API liên quan chậm/lỗi trong môi trường tạm vẫn nhận được nội dung sản phẩm chính; không có request chi tiết trùng hoặc CLS mới. Đo cả nội dung thực và thời gian nhận đủ stream, không chỉ TTFB của loading shell.

### H3. Giảm request và tác động của phiên khách

- Dùng service/wrapper hiện có, giữ coalescing request, CSRF handshake và retry cùng idempotency key.
- Chuyển đọc giỏ guest chưa tồn tại sang trả giỏ rỗng; chỉ tạo bản ghi khi thực sự thêm hàng. Thay `StorefrontSession` và các bên gọi trong cùng phạm vi, không xóa giỏ cũ và không làm mất merge giỏ khi đăng nhập.
- Kiểm đồng thời hai lần thêm hàng đầu tiên, giới hạn số lượng, session hết hạn và chuyển giữa summary/detail để tránh tạo giỏ trùng hoặc bỏ mất món.
- Kiểm `customer/me`, giỏ, wishlist và địa chỉ theo Network: gộp/tránh lần đọc lại không cần, giữ trạng thái cập nhật khi login/logout/chuyển trang/quay lại tab. Chỉ trì hoãn request khi header, checkout và quyền hiển thị vẫn chính xác.
- Đặt ngân sách request theo từng thao tác sau H0; khách chưa đăng nhập không tải wishlist/địa chỉ. Tránh tăng prefetch hàng loạt cho catalog động nếu backend phải render lại từng trang.

**Nghiệm thu:** khách mới chỉ xem hàng không tạo record giỏ; thêm hàng, giỏ cũ, merge login, hai tab và checkout vẫn đúng. Không có request cùng mục đích chạy trùng ngoài nhu cầu đã ghi rõ. Kiểm các luồng có ghi trên môi trường tạm.

### H4. Cache và truyền dữ liệu

| Dữ liệu | Chính sách cần giữ/kiểm |
|---|---|
| Ảnh có object key mới, JS/CSS có hash | Cache dài theo khả năng của nguồn; không đánh dấu immutable cho URL có thể đổi nội dung |
| Catalog, danh mục, banner, thương hiệu, bài công khai | Redis có version, invalidation sau commit; trước mắt giữ TTL hiện tại, chỉ tách scope/đổi TTL khi số đo chứng minh cần |
| Giá/tồn trên màn hình xem | Có thể là snapshot công khai; quote/create/confirmed vẫn kiểm lại server, không dùng snapshot làm quyết định ghi |
| Tài khoản, địa chỉ, giỏ, wishlist, đơn, quote/checkout | Private/no-store; không cache công khai hoặc chia sẻ giữa khách |
| HTML/RSC chứa CSP nonce | Giữ dynamic và private/no-store theo thiết kế hiện có; không bật ISR/cache HTML chung như thay đổi tối ưu mặc định |

- Đo cache hit/miss và chi phí gọi Redis; giữ chống stampede, rollback không publish, invalidation sau commit. Tăng TTL không giải quyết chi phí bootstrap PHP nên làm sau H1.
- Cân nhắc cache dữ liệu công khai phía Next chỉ khi còn bottleneck và có phương án invalidation/độ trễ được chấp nhận. Không cache hai tầng chỉ vì có sẵn API cache.
- Nén JSON công khai đủ lớn tại reverse proxy bằng gzip hiện có; kiểm `Vary: Accept-Encoding`, kích thước và CPU trước/sau. Không áp dụng nén hàng loạt cho response phản chiếu secret hoặc dữ liệu phiên. Chưa cần thêm Brotli/module/package.
- Kiểm payload list/detail, cắt trường/quan hệ không dùng khi có bằng chứng; sửa type/adapter/bên gọi cùng lúc nếu hợp đồng đổi. Giữ thông báo timeout rõ và không retry mutation thiếu idempotency.

**Nghiệm thu:** cập nhật catalog thấy đúng theo chính sách, không rò dữ liệu qua cache, cùng khách không dùng lại dữ liệu sau logout; rollback và quyền vẫn đúng. Cache nóng giảm công việc server, nén giảm byte thực tế và không tăng latency đáng kể.

### H5. Các tối ưu frontend còn lại

| Nhóm | Việc cần làm | Cách chấp nhận |
|---|---|---|
| Image optimization | Kiểm đủ banner desktop/mobile, ảnh sản phẩm/biến thể, danh mục, bài viết và zoom; `sizes` theo kích thước render; kiểm srcset, DPR và đường MinIO/R2 | Browser tải đúng biến thể ảnh; ảnh chính không bị lazy nhầm; ảnh dưới màn hình không tranh ưu tiên; không đổi ảnh cũ hàng loạt |
| Image cache | Kiểm MISS/HIT, object key mới khi thay ảnh, resize/upload hiện có và bộ nhớ/CPU optimizer | So sánh vài ảnh thật trong dự án, không suy tỷ lệ nén từ một mẫu; không làm lộ ảnh riêng tư |
| Font loading | Kiểm font/subset/weight thực sự dùng và preload 71,4 KiB hiện tại; chỉ giảm preload/weight nếu không đổi thiết kế và kết quả tốt hơn | Tiếng Việt có dấu đúng, không tải font trùng, không xuất hiện dịch chuyển layout rõ rệt |
| JS bundle | Đối chiếu build manifest và Network; giữ preview ngoài live, kiểm import/libraries và Client Component có thể thu nhỏ phạm vi | JS không tăng ngoài ngân sách được giải thích; không thêm library chỉ để phân tích bundle |
| CSS | Kiểm CSS dùng chung/theo route, phần thực sự dư, thứ tự layers và responsive | Không mất style khi chuyển trang, modal, validation, admin hoặc mobile; không xóa theo kết quả quét tĩnh đơn lẻ |
| Lazy loading | Giữ Quick View/zoom theo tương tác, review gần viewport; cân nhắc phần nặng khác dựa trên Network/Performance | Có loading/error/focus đúng; nội dung chính, SEO và ảnh LCP không bị tải trễ |
| Code splitting | Kiểm chunk theo route/tính năng và khả năng tái sử dụng; tránh quá nhiều chunk nhỏ tạo request nối tiếp | Giảm tải ban đầu có đo; mở tính năng không bị chậm hơn đáng kể |

**Nghiệm thu:** giữ giao diện và thao tác desktop/mobile, bàn phím, không có lỗi Console mới. Nhóm đã đạt chỉ cần ghi kết quả kiểm chứng; không ép giảm mọi file bằng mọi giá.

### H6. DB, quản trị và khả năng tăng dữ liệu

- Giữ phân trang/eager loading và DTO gọn. Dùng `EXPLAIN (ANALYZE, BUFFERS)` cho các SELECT catalog/search/tồn/đơn/báo cáo trên DB tạm có dữ liệu tổng hợp lớn hơn; không ép dùng index khi planner chọn Seq Scan hợp lý trên bảng nhỏ.
- Thử quy mô tăng dần, ví dụ 1.000 rồi 10.000 sản phẩm cùng biến thể/lô và tập đơn tổng hợp phù hợp. Chốt số lượng cụ thể theo tài nguyên H0; chỉ sinh dữ liệu trong DB tạm, không tự thêm demo vào local.
- Chỉ thêm migration index khi thấy query/plan cần; kiểm index trùng, chi phí ghi, kích thước và lock. Không cài Scout/Meilisearch ở lượt tối ưu này.
- Profile dashboard, bảng sản phẩm/đơn, badge và polling 20 giây. Giảm query trùng, giới hạn kết quả; chỉ đổi tần suất polling nếu vẫn đáp ứng nhu cầu báo đơn mới của shop.
- Kiểm xuất CSV tiếp tục chạy queue, đọc theo luồng/batch và giới hạn hiện có; bộ nhớ không tăng theo toàn bộ số dòng. Không thử bằng cách xuất dữ liệu khách thật.
- Kiểm vài mức đồng thời nhỏ trên môi trường tạm, ví dụ 1 → 5 → 10 người đọc; theo dõi response time, lỗi, FPM queue, DB connections, CPU/RAM và cache stampede. Dừng khi chạm giới hạn đã đặt; chưa gọi đây là cam kết tải production.

**Nghiệm thu:** số query không tăng theo từng dòng do N+1; tìm kiếm/lọc/phân trang và báo cáo đúng; không lỗi do hết worker/connection ở mức tải đã công bố. Chưa đủ dữ liệu thì ghi giới hạn, không kết luận hệ thống chịu tải lớn.

### H7. Nghiệm thu, ngân sách mục tiêu và bàn giao

Ngân sách dưới đây là **mục tiêu ban đầu để duyệt**, chưa phải kết quả đạt hoặc cam kết cho mọi cấu hình máy. H0 cố định cấu hình đo; nếu cần đổi ngân sách phải ghi lý do, không âm thầm hạ tiêu chí.

| Chỉ số | Mục tiêu dự kiến |
|---|---|
| API đọc công khai, cache nóng, ít tải | Median ≤ 300 ms, p95 ≤ 800 ms khi có đủ mẫu trên stack production local cô lập |
| API catalog khi cache lạnh | Median ≤ 1 giây ở bộ dữ liệu nghiệm thu đã ghi rõ |
| Nội dung chính của trang chủ/list/detail | Server nhận đủ phần HTML chính ≤ 1,5 giây trong điều kiện ít tải đã cố định; không lấy loading shell làm kết quả |
| JS/CSS ban đầu | Không tăng quá 5% so với baseline H0 cùng route/cách đo nếu không có lý do tính năng rõ; ưu tiên giảm khi thực sự ảnh hưởng |
| Core Web Vitals | Hướng tới LCP ≤ 2,5 giây, INP ≤ 200 ms, CLS ≤ 0,1; xác nhận thực tế cần dữ liệu người dùng ở phân vị 75, tách mobile/desktop |

Ngưỡng Core Web Vitals tham khảo [Google Web Vitals](https://web.dev/articles/vitals). Local/DevTools/Lighthouse giúp chẩn đoán và kiểm hồi quy; không thay thế số đo người dùng thật. Lighthouse không trực tiếp đo INP khi không có tương tác; không báo một lần chạy Lighthouse là đã đạt INP hoặc Core Web Vitals ngoài thực tế.

- Mỗi thay đổi có baseline và đo lại cùng điều kiện; tách bảng kết quả khỏi mục tiêu. Kiểm desktop/mobile, mạng chậm, cache lạnh/nóng và lỗi API. Ghi cả hiệu năng lẫn hành vi, không chỉ điểm Lighthouse.
- Kiểm hồi quy phù hợp phần đã sửa: login/logout và tách session, giỏ/merge, quote, checkout giữ cùng key khi retry, phí giao, giá/tồn/coupon hiện hành và quyền staff/admin. Kiểm có ghi chạy trên DB/session/queue/storage tạm và dọn đúng tài nguyên.
- Frontend: lint/type/build khi phạm vi yêu cầu; backend: PHP syntax và script tích hợp liên quan đã đọc tác động. Không chạy mọi smoke script mặc định hoặc cài test package mới.
- Cập nhật phần hiện hành của tài liệu này với kết quả cuối; giữ mốc lịch sử. Ưu tiên mở rộng công cụ dùng lại hiện có; script/screenshot/log điều tra tạm phải dọn. Chỉ thêm kiểm performance vào CI khi người dùng duyệt phạm vi CI riêng, tránh gate theo mili giây dễ nhiễu trên runner.
- Trước kết thúc xem diff, file mới và `git diff --check`. Mỗi nhóm sửa là commit có nghĩa khi được yêu cầu; nhánh công việc qua PR vào `main`, không tự commit/push/merge/deploy.

### Sau khi có VPS và khi lượng truy cập tăng

- Đo lại stack production với domain/HTTPS, vị trí VPS, R2/S3 và tài nguyên thật; kiểm DNS/TLS, nén, cache asset và đường đi ảnh. Chưa triển khai VPS/CDN trong kế hoạch sửa local.
- VPS mục tiêu (báo giá 11/2026) là 4 vCPU, 5 GB RAM, 75 GB NVMe, nhỏ hơn máy đo baseline (12 vCPU, khoảng 7,60 GiB RAM), nên các số đo local không áp dụng trực tiếp. Bảy dịch vụ cùng chạy trên một máy: PHP, Horizon, scheduler, Nginx, Next.js, PostgreSQL và Redis. Compose production hiện chỉ giới hạn bộ nhớ Redis (`REDIS_MAXMEMORY`, mặc định 512 MB); Horizon cấu hình tối đa 2 tiến trình, mỗi tiến trình 128 MB. Chưa đặt giới hạn bộ nhớ cho các container còn lại. Khi có VPS, đo RAM từng dịch vụ lúc tải thường và lúc build/CSV, rồi mới quyết định giới hạn container, số tiến trình PHP-FPM và cấu hình PostgreSQL.
- Cân nhắc CDN, giám sát độ trễ thực tế và cảnh báo chậm khi có baseline production; không gửi PII hoặc token trong telemetry, không tự thêm dịch vụ/package.
- Chỉ mở rộng tài nguyên, cache phức tạp, Meilisearch hoặc tách dịch vụ khi số đo chứng minh nhu cầu. Các việc này là backlog có điều kiện, không phải yêu cầu bắt buộc trước khi shop dùng được.

### Phạm vi được giữ

Giữ dữ liệu local và `.env`; không seed demo, reset DB/Redis, xóa volume hoặc chuyển repo sang WSL tự động. Không bật thanh toán/điểm thưởng, thay thiết kế, làm lại kiến trúc hoặc thêm package. Không tắt CSP/CSRF, giảm kiểm quyền hoặc dùng cache chung cho dữ liệu khách để đạt số đo. Chạy production thử phải cô lập và dọn; thao tác di chuyển dữ liệu hoặc thay đổi bảo mật cần được trình bày riêng theo quy tắc repository.

## Triển khai trước đây — 13/10/2026

Đã triển khai cho website live và hạ tầng hiện có. Giữ thiết kế, quyền khách/admin, luồng đặt hàng không thanh toán và tính tiền phía server. Không thêm package npm/Composer.

### Những phần đã làm

| Nhóm | Thay đổi |
|---|---|
| Ảnh | Bật Next Image cho ảnh MinIO local qua proxy nội bộ; WebP, sizes theo vị trí, thumbnail 80px. Banner/ảnh chính ưu tiên tải; ảnh khác lazy theo Next Image. |
| Upload | JPEG/PNG mới upload qua Filament được giới hạn cạnh dài 2.000px, nén, sửa EXIF orientation, giữ alpha PNG. Giới hạn 5 MB/16 triệu pixel. Tên UUID mới và Cache-Control immutable. |
| Font | next/font phục vụ font từ ứng dụng, display swap. Bỏ weight Playfair không dùng; font trang trí không preload để ưu tiên font nội dung. |
| JS | Tách provider/dữ liệu preview khỏi đường tải live; Quick View, zoom ảnh và đánh giá thành chunk tải khi cần. |
| CSS | Tách stylesheet nội dung/catalog/chi tiết/giỏ/checkout/tài khoản. Giữ phần dùng chung ở globals và thứ tự cascade bằng CSS layers. |
| Server rendering | Root layout không đọc toàn bộ storefront. Trang cần dữ liệu render theo request, API_URL lấy lúc container chạy; build không cần backend đang chạy. |
| Cache | Redis lưu DTO công khai 30 giây, khóa chống nhiều request cùng dựng cache. Version key đổi sau commit; đọc trong transaction bỏ qua cache. |
| Database | Eager load items/history của danh sách đơn; list không đọc mô tả dài, ảnh giới hạn theo sản phẩm/SKU. Thêm cột tìm kiếm chuẩn hóa và GIN trigram indexes. |
| API | Endpoint navigation nhẹ, giỏ summary, wishlist summary/pagination. Chỉ đọc địa chỉ/wishlist khi trang cần. React cache gộp lần đọc metadata/page trong cùng render. |
| CSRF | Dùng lại token hiện có, gộp handshake song song; 419 làm mới token và retry đúng một lần với cùng body/request key. |
| Production | Next standalone, Composer optimize-autoloader hiện có; OPcache không kiểm timestamp source immutable, 192 MB/20.000 files. Nginx nén và cache CSS/JS/SVG admin một giờ. |

GIF giữ nguyên để không mất animation; WebP/AVIF upload giữ nguyên vì GD hiện có chỉ encode JPEG/PNG. Ảnh cũ không bị sửa hàng loạt: Next Image vẫn thu nhỏ/chuyển WebP khi phục vụ. Proxy local chỉ có products/, banners/, posts/; không có route cho reviews/ hoặc exports/. Production dùng domain R2/S3 trong NEXT_PUBLIC_STORAGE_URL.

### Cache và dữ liệu đúng thời điểm

Observer cho sản phẩm, SKU, ảnh, danh mục, thương hiệu, lô kho, banner, review và cài đặt làm đổi version catalog sau commit. Bài viết dùng scope posts riêng. Nhập/xuất kho và import CSV hiện đi qua Eloquent nên được cập nhật. Cache có TTL 30 giây; ngày Việt Nam nằm trong key để tồn hết hạn không đi qua mốc nửa đêm. Banner hiện bật/tắt thủ công, không còn lịch bắt đầu/kết thúc; xem [quản lý banner](banner-management.md).

Request đang dựng cache cũ chỉ ghi vào version cũ. Rollback không đổi version và không đưa dữ liệu chưa commit vào Redis. Khi sửa query builder/SQL trực tiếp trong tương lai, cần gọi invalidation sau commit nếu muốn thấy ngay; model observer không chạy cho SQL trực tiếp.

Tài khoản, địa chỉ, giỏ, wishlist, đơn và checkout không nằm trong cache công khai. Quote/create/confirmed vẫn đọc và kiểm tra giá/tồn/coupon hiện tại. Không bật cache HTML/ISR cho trang nghiệp vụ; SSR dùng Redis để giảm DB và giữ cập nhật admin trên request tiếp theo. React cache chỉ gộp dữ liệu trong một render, không giữ dữ liệu cá nhân giữa các khách.

### Số đo trước/sau

Đo trên cùng máy và dependency, bằng production build và `tools/performance-report.mjs`. Đơn vị KiB (1.024 bytes); JS/CSS là tổng các file manifest của route sau gzip, không phải Lighthouse hoặc số byte chính xác trên một lần truy cập browser.

| Route | JS gzip trước → sau | CSS gzip trước → sau |
|---|---|---|
| Trang chủ | 125,35 → 122,01 KiB | 10,90 → 6,69 KiB (−38,6%) |
| Danh sách sản phẩm | 125,77 → 122,53 KiB | 10,90 → 8,21 KiB (−24,7%) |
| Chi tiết sản phẩm | 127,23 → 123,60 KiB | 10,90 → 8,06 KiB (−26,1%) |
| Giỏ hàng | 123,15 → 124,17 KiB | 10,90 → 7,97 KiB (−26,9%) |
| Tài khoản | 125,92 → 123,17 KiB | 10,90 → 7,88 KiB (−27,7%) |

JS giỏ tăng khoảng 1 KiB để xử lý trạng thái chi tiết/summary và đồng bộ khi chuyển trang; không khẳng định mọi bundle đều giảm. Tổng file font trong build: 286.224 → 206.828 bytes (−27,7%). Browser chỉ tải những font/subset cần cho nội dung, không tải toàn bộ con số này mỗi lần.

Kiểm tra với fixture tạm:

- Chi tiết catalog: cache lạnh 5 truy vấn, cache nóng **0 truy vấn**. Giá/tồn mới sau commit thấy ngay; rollback không làm bẩn cache; gỡ bài đã xuất bản không còn trả nội dung cache.
- 8 đơn cùng items/history: **3 truy vấn**, không tăng theo từng đơn khi dựng DTO.
- DTO card 591 bytes, detail 10.709 bytes với mô tả dài trong fixture. Đây là ví dụ tải trọng, không đại diện mọi sản phẩm.
- JPEG 3.200×1.600: upload thành 2.000×1.000, 80.690 → 32.189 bytes; Next phục vụ 384px WebP. Ảnh thử một màu có WebP 256 bytes, không dùng tỷ lệ này để dự đoán ảnh chụp thực.
- GIN index tồn tại; PostgreSQL chọn Seq Scan trên catalog rất nhỏ hiện tại. Cần EXPLAIN ANALYZE trên dữ liệu thật để đo lợi ích tìm kiếm; không ép planner dùng index.

### Kiểm tra đã qua

Next lint/TypeScript/production build; build image PHP/nginx/frontend production; SSR từ image standalone; OPcache production; gzip asset admin. Các script kiểm tra storefront, HTTP session/CSRF/summary/wishlist, media riêng tư và performance đều qua.

`performance-smoke.php` tạo sản phẩm/lô/bài tạm có commit để kiểm tra invalidation, rồi dọn đúng các record/object đó. Các script storefront dùng transaction rollback. Không giữ tài khoản hoặc đơn thử.

```powershell
docker compose exec -T php php artisan migrate --force
docker compose exec -T php php tools/performance-smoke.php
docker compose exec -T php php tools/storefront-smoke.php
docker compose exec -T php php tools/storefront-http-smoke.php
docker compose exec -T php php tools/storefront-media-smoke.php
cd frontend
node tools/check-api-client.mjs
npm run lint
npm run build
node tools/performance-report.mjs
```

Migration `2026_10_13_000400_index_normalized_search.php` thêm cột/trigger/index, không đổi dữ liệu nghiệp vụ. Đã chạy trên local. Với bảng lớn, bước backfill/index có thể giữ lock; chạy migration khi ít truy cập và thử trên bản sao trước khi deploy.

### Áp dụng và đo tiếp

Local hiện đã áp dụng migration, env frontend mới và reload Nginx. Máy khác chạy `docker compose up -d --build`, migrate như trên; nếu đổi env cần recreate frontend. `STORAGE_INTERNAL_URL=http://minio:9000/mya` dùng trong Docker; nếu chạy Next trực tiếp trên host thì đổi thành `http://localhost:9000/mya`. R2 không dùng proxy MinIO local. NEXT_PUBLIC_STORAGE_URL cần đúng lúc build image.

Khi deploy VPS, dùng Compose production riêng, R2/S3/HTTPS và API_URL runtime đúng. Chạy `php artisan optimize` trong PHP container sau khi cấu hình env/migrate và trước khi mở traffic; không tạo config cache chứa env local trong bước build. Source production cần rebuild/recreate khi thay code vì OPcache tắt kiểm timestamp. Không deploy VPS trong lượt này.

Chưa đo Lighthouse/LCP/INP/CLS và chưa nghiệm thu layout trên browser/mobile: công cụ browser trong phiên chưa truy cập được localhost. Cần đo trên bản production với catalog/ảnh thật để quyết định bước tiếp theo; hiện không có bằng chứng để cam kết điểm 100 hoặc tối ưu tuyệt đối. Không cài bundle analyzer, Scout, Meilisearch, CDN hay thư viện mới.
