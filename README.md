# Mya Cosmetics scaffold

Laravel 13 / PHP 8.3, Filament 5 / Livewire 4, Sanctum, Horizon; Next.js App Router / TypeScript / Tailwind / ESLint. Website có catalog, giỏ hàng, checkout không thanh toán, tài khoản và nội dung dùng API thật. Admin/staff quản lý catalog/kho/đơn/tư vấn, FEFO, hủy/hoàn/in phiếu và báo cáo CSV. Điểm thưởng và OAuth chưa bật. Bắt đầu tại [mục lục tài liệu](docs/README.md), [website](docs/frontend.md) và [quản trị](docs/admin.md).

## Lần đầu

Yêu cầu Docker Desktop đang chạy Linux containers, Docker Compose >= 2.24 và GNU Make (Windows: dùng WSL2 hoặc Git Bash có Make). Clone repository rồi đứng tại thư mục gốc.

```sh
cp .env.example .env
cp backend/.env.example backend/.env
cp frontend/.env.example frontend/.env
```

Điền `DB_PASSWORD`, `REDIS_PASSWORD`, `MINIO_ROOT_USER`, `MINIO_ROOT_PASSWORD` trong `.env`; điền `ADMIN_PASSWORD` ít nhất 12 ký tự trong `backend/.env`. Không commit các file `.env`. Không có mật khẩu mặc định. Compose truyền thông tin DB/Redis/MinIO từ env gốc cho Laravel; không cần điền lặp lại trong backend.

```sh
make up
make install
```

`make up` build/start container. Lần đầu cần `make install` để cài Composer, sinh APP_KEY, publish asset Filament, migrate, seed admin và tạo bucket MinIO. Trước khi install, API có thể trả 500; Horizon đợi marker cài đặt. Cuối install, Compose recreate PHP/Horizon để nạp APP_KEY mới từ env_file (restart đơn thuần không nạp lại env). Các lần sau chỉ `make up`. `make install` chạy lại không đổi password của admin đã có. Nếu không có Make, đọc các lệnh `docker compose` tương ứng trong Makefile.

PowerShell copy env:

```powershell
Copy-Item .env.example .env
Copy-Item backend/.env.example backend/.env
Copy-Item frontend/.env.example frontend/.env
```

## 1. Kiểm tra Docker

```sh
docker compose config --quiet
docker compose ps
docker compose exec php php -m
```

Postgres/Redis phải healthy; PHP phải có pdo_pgsql, redis, zip, opcache, intl, gd, pcntl, posix. Image đều có tag cố định. Named volume giữ dữ liệu khi `make down`; không dùng `down -v` nếu muốn giữ dữ liệu.

## 2. Kiểm tra Laravel

```sh
docker compose exec php php artisan route:list
docker compose exec php php artisan migrate:status
curl -i http://localhost:8080/api/v1/health
docker compose exec php php artisan horizon:status
```

Health trả 200 với `status`, `database`, `redis` là `ok`; lỗi dependency trả 503 và không tiết lộ exception ra response. `/admin` cho admin/staff hoạt động, quyền qua Policy: staff đọc catalog, vận hành đơn và nhập/xuất/hỏng kho; giảm tay/adjust kho chỉ admin. Horizon chỉ admin; chưa đăng nhập/staff/customer nhận 403, kể cả local. Sanctum sẵn sàng cho API token và stateful SPA; chưa tạo endpoint đăng nhập khách.

`make install` gọi `storage:initialize` để tạo bucket ảnh `mya` và bucket xuất CSV riêng tư `mya-exports` trên MinIO local. Lệnh chỉ cấp anonymous GetObject cho các prefix products/, banners/, posts/ của bucket ảnh; ảnh review và bucket CSV luôn private. Không mở anonymous read toàn bucket. Không bật anonymous write. AWS_URL là URL công khai, AWS_ENDPOINT là URL nội bộ container. Chạy `docker compose exec php php tools/smoke.php` để kiểm tra DB/Redis, tài khoản seed, quyền admin và đọc/ghi S3 (object test được xóa).

## 3. Kiểm tra Next.js

```sh
docker compose exec frontend npm run lint
docker compose exec frontend npm run build
```

Mở http://localhost:3000 để xem shop trang điểm tông rose. Mặc định `STOREFRONT_MODE=live`: catalog/ảnh/tồn lấy DB, giỏ và đơn lưu thật vào admin. DB chưa có hàng thì hiển thị trống; không fallback fixture khi lỗi. Giữ noindex cho đến khi duyệt phát hành. Xem [hướng dẫn tích hợp](docs/fe-be-integration.md). `/health` kiểm tra DB/Redis.

`lib/api.ts` dùng API_URL cho server, NEXT_PUBLIC_API_URL cho browser. Các biến NEXT_PUBLIC được chốt lúc build production. remotePatterns chỉ cho hostname/path lấy từ NEXT_PUBLIC_STORAGE_URL; đổi sang URL bucket/domain R2 khi deploy. MinIO local đi qua proxy Next tới STORAGE_INTERNAL_URL để optimizer thu nhỏ/chuyển WebP; chỉ proxy products/, banners/, posts/. Font Việt hóa được Next tải lúc build và phục vụ từ ứng dụng; máy build cần truy cập Google Fonts. Xem [tối ưu hiệu năng và số đo](docs/performance.md).

## 4. Tiện ích và URL

Nhóm nội dung/hỗ trợ: `/bai-viet`, `/bai-viet/[slug]`, `/gioi-thieu`, `/lien-he`, `/chinh-sach-giao-hang`, `/chinh-sach-doi-tra`. Bài lấy từ Filament đã xuất bản; tư vấn lưu thật. Chính sách và thông tin cửa hàng cần xác nhận trước public.

Khu vực tài khoản tại http://localhost:3000/tai-khoan: xác thực cookie Sanctum, hồ sơ, đổi/quên mật khẩu, đơn hàng của chính khách, địa chỉ và wishlist lưu DB. Dùng browser/profile khác với admin để thử tài khoản khách.

Trang khám phá: `/products`, `/categories/{slug}`, `/search?q=son`. Chi tiết: `/products/{slug}` theo sản phẩm thật. Giỏ DB tại `/gio-hang`; quote/đặt hàng tại `/dat-hang`; kết quả tại `/dat-hang-thanh-cong?order={uuid}` được bảo vệ theo chủ/cookie guest. Admin chốt phí giao trước khi confirmed. Xem [API, luồng và kiểm tra](docs/fe-be-integration.md); các tài liệu preview cũ giữ làm lịch sử thiết kế.

`make down`, `make install`, `make migrate`, `make seed`, `make logs`, `make shell-php`, `make shell-fe`.

| Service | URL | Tài khoản dev |
|---|---|---|
| Next.js | http://localhost:3000 | Không yêu cầu |
| API health | http://localhost:8080/api/v1/health | Không yêu cầu |
| Filament | http://localhost:8080/admin | ADMIN_EMAIL, mặc định admin@example.test; password do bạn đặt |
| Cảnh báo kho | http://localhost:8080/admin/stock-alerts | Admin/staff |
| Cài đặt | http://localhost:8080/admin/shop-settings | Admin |
| Nhập sản phẩm CSV | http://localhost:8080/admin/import-products | Admin |
| Coupon / lượt dùng | http://localhost:8080/admin/coupons / http://localhost:8080/admin/coupon-usages | Admin |
| Đánh giá | http://localhost:8080/admin/reviews | Admin/staff |
| Horizon | http://localhost:8080/horizon | Dùng session admin từ Filament |
| MinIO S3 | http://localhost:9000 | Credentials từ env gốc |
| MinIO console | http://localhost:9001 | MINIO_ROOT_USER / MINIO_ROOT_PASSWORD |

## Production / VPS

Compose production là file độc lập, không merge development. Không bind mount source, vendor hoặc node_modules. Named volume DB/Redis vẫn cần để lưu dữ liệu. Không chạy MinIO ở production; dùng R2/S3.

1. Sau install local, commit `backend/composer.lock` và `frontend/package-lock.json` để cố định dependency. Production Composer install dùng lockfile nếu có.
2. Đặt APP_ENV=production, APP_DEBUG=false, APP_URL HTTPS và APP_KEY riêng trong backend/.env. Đặt CORS_ALLOWED_ORIGINS/SANCTUM_STATEFUL_DOMAINS theo domain thực. LOG_CHANNEL=stderr để không mất log trong container.
3. Đặt AWS_ACCESS_KEY_ID/AWS_SECRET_ACCESS_KEY cho R2, AWS_DEFAULT_REGION=auto, AWS_ENDPOINT=https://<account-id>.r2.cloudflarestorage.com, AWS_BUCKET, AWS_URL là custom/public domain, AWS_USE_PATH_STYLE_ENDPOINT=false. Với S3 dùng region/endpoint phù hợp. Đặt NEXT_PUBLIC_STORAGE_URL ở env gốc cùng public URL.
4. Đặt NEXT_PUBLIC_API_URL ở env gốc bằng URL API công khai HTTPS. Build lại khi đổi URL public. Production không ghi đè credentials R2 bằng credentials MinIO.

5. Tạo bucket R2 riêng tư cho CSV quản trị, đặt `AWS_EXPORT_BUCKET` trong `backend/.env` khác `AWS_BUCKET` ảnh. Không gắn public domain cho bucket CSV; hướng dẫn ở [báo cáo](docs/reports.md).

```sh
docker compose -f docker-compose.prod.yml build
docker compose -f docker-compose.prod.yml up -d postgres redis php
docker compose -f docker-compose.prod.yml exec php php artisan migrate --force
docker compose -f docker-compose.prod.yml up -d
```

Dev seeder không chạy production. Tạo admin bằng `php artisan make:filament-user`, sau đó cấp `role=admin`, `is_active=true` qua SQL có kiểm soát trước khi mở public. TLS terminate bằng reverse proxy trên VPS; chuyển tiếp host/protocol đúng và cấu hình trusted proxies theo địa chỉ proxy thực. Port HTTP production chỉ bind loopback. Scheduler đã có trong Compose; TLS và backup VPS cần cấu hình khi deploy.

Chọn Horizon thay queue:work vì đã yêu cầu dashboard, không chạy thêm worker trùng. Laravel dùng cấu hình mặc định của framework cho app/cache/session/logging; config riêng chỉ cho phần cần override. Chưa cài Scout/Meilisearch. Công cụ npm/Composer kéo dependency bắc cầu cần thiết của các package đã yêu cầu. MinIO Docker Hub/Quay trả access denied khi kiểm tra, nên Dockerfile build release upstream cố định 2025-04-22 bằng Go (chỉ nằm trong build stage, không thêm thư viện ứng dụng). Release này giữ console quản trị bucket cho local.

## Trạng thái kiểm chứng

Laravel được tạo dạng skeleton tối thiểu vì tải archive GitHub không thành công. Hai Compose qua `config --quiet`; Next.js lint/build và frontend production Docker image đã qua kiểm tra. `npm audit --omit=dev` không còn vulnerability; audit đầy đủ còn 5 cảnh báo high trong chuỗi ESLint/fast-glob/micromatch/braces (braces 3.0.3 chưa có bản vá trên npm lúc kiểm tra). Không tự downgrade ESLint config sang Next 14 như audit đề xuất. Không đưa dependency dev vào standalone runtime.

Đã build thành công PHP/MinIO dev và cả PHP/nginx/frontend production. Đã chạy migrate, seed, tạo bucket và smoke check: extension, PostgreSQL, Redis, password admin, quyền Filament/Horizon và đọc/ghi/xóa object S3 đều PASS. HTTP kiểm tra: frontend 200 với DB/Redis ok, API health 200, admin chuyển đến login 200, Horizon chưa đăng nhập 403, console MinIO 200; CORS trả đúng origin frontend. Horizon worker đang chạy. Chưa kiểm tra đăng nhập admin qua thao tác browser; quyền và password đã kiểm tra bằng smoke script.

File `.env` local hiện đã sinh mật khẩu ngẫu nhiên; admin dev là `admin@example.test`, xem `ADMIN_PASSWORD` trong `backend/.env`. Không copy đè `.env` hiện có nếu muốn giữ credentials. Make không có trên host Windows tạo scaffold; đã chạy các lệnh Docker tương đương. Lần đầu Composer trên bind mount NTFS có thể chậm; source nằm trong filesystem WSL2 thường nhanh hơn. Fetch wrapper cho phép timeout 30 giây để health request đầu tiên chịu được cold bootstrap local.

Ngày 11/10/2026 đã nâng nền lên Laravel 13.35.0, Filament 5.10.1, Livewire 4.4.7; lockfile giữ phiên bản dependency. PHP image pin 8.3.35-fpm-bookworm, Composer 2.10.3. Không sửa migration lịch sử hoặc thêm bảng trong bước nâng. Next.js 15.5.27 giữ nguyên; PostCSS/sharp override trước đó giữ nguyên. Hướng dẫn nâng và kết quả kiểm tra: [tiến độ admin](docs/archive/admin-progress.md).

## Tiếp theo

Bộ dữ liệu demo JSON + PHP đã có: 36 sản phẩm/90 SKU, 120 lô, 61 đơn, 24 review và dữ liệu tài khoản/nội dung/tư vấn. Chạy riêng bằng `make seed-demo` hoặc `docker compose exec -T php php artisan db:seed --class='Database\Seeders\Demo\DemoDatabaseSeeder' --force`. Chỉ local MinIO; chạy lại giữ dữ liệu đã tạo. Tài khoản thử, cách chỉnh JSON và kiểm tra: [demo-seeds.md](docs/demo-seeds.md).

Kế hoạch nối toàn bộ frontend với backend: [fe-be-integration-plan.md](docs/archive/fe-be-integration-plan.md). Lộ trình G0–G6 ưu tiên catalog thật và checkout guest vào admin trước, sau đó tài khoản, giỏ/wishlist/coupon, nội dung/tư vấn/đánh giá và nghiệm thu phát hành. Các nhóm trang và API đã triển khai. Xem [hướng dẫn tích hợp hiện hành](docs/fe-be-integration.md) để chạy live, đặt đơn vào admin và chốt phí giao hàng.

Giai đoạn 4 đã bật coupon (customer, tiêu lượt confirmed), duyệt đánh giá và nhận/phân công tư vấn cho staff; xem [hướng dẫn](docs/promotions.md). Giai đoạn 5 đã có Dashboard tại `/admin` và báo cáo/CSV tại `/admin/reports`; xem [hướng dẫn](docs/reports.md). Điểm thưởng tạm hoãn theo yêu cầu.

Giai đoạn 3 đã có Cài đặt, cảnh báo tồn/hạn và nhập CSV tạo mới, staff xem chi tiết catalog/SKU/ảnh. Xem [hướng dẫn catalog](docs/catalog.md). DB có 32 bảng/1 view và 17 migration theo mã, gồm checkout/search/MFA; xem [tổng quan DB](docs/database.md). Giai đoạn 4 đã bật coupon và thêm review/tư vấn; điểm thưởng hiện tạm hoãn.

DB đã bổ sung địa chỉ, giỏ hàng, đơn hàng/chi tiết/lịch sử, coupon/lượt dùng, wishlist, review, điểm thưởng và OAuth theo file SQL gốc; xem [đối chiếu và thiết kế](docs/database.md). Không có phương thức hoặc giao dịch thanh toán, không tích hợp Zalo. Checkout/API và giao diện đã nối dữ liệu thật; xem [hướng dẫn tích hợp](docs/fe-be-integration.md) và [admin hiện có](docs/admin.md). Thêm Meilisearch/Scout khi được duyệt; cấu hình domain, HTTPS, backup PostgreSQL/R2 và CI trước deploy VPS.

## Bảo mật

Các thay đổi bảo mật, biến production mới và thứ tự cấp quyền DB/migration được ghi trong [docs/security.md](docs/security.md). Production cần `DB_APP_USERNAME` và `DB_APP_PASSWORD` riêng; không dùng tài khoản owner cho ứng dụng.

## Tài liệu

Bắt đầu tại [mục lục docs](docs/README.md). Hướng dẫn [website](docs/frontend.md), [DB](docs/database.md) và [admin](docs/admin.md) là tài liệu hiện hành; plan/prototype giữ ở [archive](docs/archive/README.md).
