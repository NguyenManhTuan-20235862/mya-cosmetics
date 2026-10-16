# Tối ưu hiệu năng — 13/10/2026

Đã triển khai cho website live và hạ tầng hiện có. Giữ thiết kế, quyền khách/admin, luồng đặt hàng không thanh toán và tính tiền phía server. Không thêm package npm/Composer.

## Những phần đã làm

| Nhóm | Thay đổi |
|---|---|
| Ảnh | Bật Next Image cho ảnh MinIO local qua proxy nội bộ; WebP, sizes theo vị trí, thumbnail 80px. Banner/ảnh chính ưu tiên tải; ảnh khác lazy theo Next Image. |
| Upload | Ảnh mới upload qua Filament được giới hạn cạnh dài 2.000px, nén, sửa EXIF orientation, giữ alpha PNG. Giới hạn 5 MB/16 triệu pixel. Security cập nhật tái mã hóa mọi định dạng được hỗ trợ; GIF chuyển PNG tĩnh, codec không hỗ trợ bị từ chối. Tên UUID mới và Cache-Control immutable. |
| Font | next/font phục vụ font từ ứng dụng, display swap. Bỏ weight Playfair không dùng; font trang trí không preload để ưu tiên font nội dung. |
| JS | Tách provider/dữ liệu preview khỏi đường tải live; Quick View, zoom ảnh và đánh giá thành chunk tải khi cần. |
| CSS | Tách stylesheet nội dung/catalog/chi tiết/giỏ/checkout/tài khoản. Giữ phần dùng chung ở globals và thứ tự cascade bằng CSS layers. |
| Server rendering | Root layout không đọc toàn bộ storefront; sau security dùng render động để nonce CSP mới theo request. API_URL lấy lúc container chạy; build không cần backend đang chạy. |
| Cache | Redis lưu DTO công khai 30 giây, khóa chống nhiều request cùng dựng cache. Version key đổi sau commit; đọc trong transaction bỏ qua cache. |
| Database | Eager load items/history của danh sách đơn; list không đọc mô tả dài, ảnh giới hạn theo sản phẩm/SKU. Thêm cột tìm kiếm chuẩn hóa và GIN trigram indexes. |
| API | Endpoint navigation nhẹ, giỏ summary, wishlist summary/pagination. Chỉ đọc địa chỉ/wishlist khi trang cần. React cache gộp lần đọc metadata/page trong cùng render. |
| CSRF | Dùng lại token hiện có, gộp handshake song song; 419 làm mới token và retry đúng một lần với cùng body/request key. |
| Production | Next standalone, Composer optimize-autoloader hiện có; OPcache không kiểm timestamp source immutable, 192 MB/20.000 files. Nginx nén và cache CSS/JS/SVG admin một giờ. |

GIF giữ nguyên để không mất animation; WebP/AVIF upload giữ nguyên vì GD hiện có chỉ encode JPEG/PNG. Ảnh cũ không bị sửa hàng loạt: Next Image vẫn thu nhỏ/chuyển WebP khi phục vụ. Proxy local chỉ có products/, banners/, posts/; không có route cho reviews/ hoặc exports/. Production dùng domain R2/S3 trong NEXT_PUBLIC_STORAGE_URL.

## Cache và dữ liệu đúng thời điểm

Observer cho sản phẩm, SKU, ảnh, danh mục, thương hiệu, lô kho, banner, review và cài đặt làm đổi version catalog sau commit. Bài viết dùng scope posts riêng. Nhập/xuất kho và import CSV hiện đi qua Eloquent nên được cập nhật. TTL giới hạn thay đổi theo lịch banner/bài viết tối đa 30 giây; ngày Việt Nam nằm trong key để tồn hết hạn không đi qua mốc nửa đêm.

Request đang dựng cache cũ chỉ ghi vào version cũ. Rollback không đổi version và không đưa dữ liệu chưa commit vào Redis. Khi sửa query builder/SQL trực tiếp trong tương lai, cần gọi invalidation sau commit nếu muốn thấy ngay; model observer không chạy cho SQL trực tiếp.

Tài khoản, địa chỉ, giỏ, wishlist, đơn và checkout không nằm trong cache công khai. Quote/create/confirmed vẫn đọc và kiểm tra giá/tồn/coupon hiện tại. Không bật cache HTML/ISR cho trang nghiệp vụ; SSR dùng Redis để giảm DB và giữ cập nhật admin trên request tiếp theo. React cache chỉ gộp dữ liệu trong một render, không giữ dữ liệu cá nhân giữa các khách.

## Số đo trước/sau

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

## Kiểm tra đã qua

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

## Áp dụng và đo tiếp

Local hiện đã áp dụng migration, env frontend mới và reload Nginx. Máy khác chạy `docker compose up -d --build`, migrate như trên; nếu đổi env cần recreate frontend. `STORAGE_INTERNAL_URL=http://minio:9000/mya` dùng trong Docker; nếu chạy Next trực tiếp trên host thì đổi thành `http://localhost:9000/mya`. R2 không dùng proxy MinIO local. NEXT_PUBLIC_STORAGE_URL cần đúng lúc build image.

Khi deploy VPS, dùng Compose production riêng, R2/S3/HTTPS và API_URL runtime đúng. Chạy `php artisan optimize` trong PHP container sau khi cấu hình env/migrate và trước khi mở traffic; không tạo config cache chứa env local trong bước build. Source production cần rebuild/recreate khi thay code vì OPcache tắt kiểm timestamp. Không deploy VPS trong lượt này.

Chưa đo Lighthouse/LCP/INP/CLS và chưa nghiệm thu layout trên browser/mobile: công cụ browser trong phiên chưa truy cập được localhost. Cần đo trên bản production với catalog/ảnh thật để quyết định bước tiếp theo; hiện không có bằng chứng để cam kết điểm 100 hoặc tối ưu tuyệt đối. Không cài bundle analyzer, Scout, Meilisearch, CDN hay thư viện mới.

## Bổ sung sau security và session

Cập nhật tài liệu 14/10/2026: root layout render động để CSP nonce mới cho mỗi HTML; HTML/RSC private/no-store, Redis cache dữ liệu công khai vẫn riêng biệt. Không coi số đo trước security là benchmark hiện tại. API wrapper gộp các GET cart/me đang chạy, không lưu cache response đã hoàn tất. Session storefront tách khỏi admin trong mã hiện tại. Chưa có phép đo Lighthouse mới trong lần dọn docs. Xem [security](security.md) và [tích hợp](fe-be-integration.md).
