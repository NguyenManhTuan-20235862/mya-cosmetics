# Mya Cosmetics

Laravel 13 / PHP 8.3, Filament 5 / Livewire 4, Sanctum, Horizon; Next.js App Router / TypeScript / Tailwind / ESLint. Website dùng API và dữ liệu thật cho catalog, giỏ, checkout không thanh toán, tài khoản, wishlist, bài viết, tư vấn và đánh giá. Quản trị có đơn hàng, kho FEFO, mã giảm giá, báo cáo/CSV và phân quyền admin/staff. Điểm thưởng, OAuth và Meilisearch chưa bật. Bắt đầu từ [mục lục tài liệu](docs/README.md), [hướng dẫn chủ shop](docs/admin-usability.md) hoặc [tích hợp FE–BE](docs/fe-be-integration.md).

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

Dependency PHP local nằm trong named volume `phpvendor` dùng chung PHP/Horizon/scheduler để giảm I/O bind mount Windows; source vẫn có hot reload. Khi cập nhật từ bản cũ dùng `backend/vendor`, chạy `make up` rồi `make install-php` để cài đúng lockfile vào volume mới, không migrate/seed. Không cần xóa thư mục vendor cũ hoặc volume dữ liệu. Tương đương PowerShell: `docker compose exec --user root php composer install --prefer-dist --no-interaction`, sau đó `docker compose exec --user root php sh -c 'chown -R www-data:www-data storage bootstrap/cache'`. Khi đổi `composer.lock`, chạy lại `make install-php` rồi `docker compose up -d --force-recreate php horizon scheduler` để các tiến trình dùng dependency mới; Composer/PHP CLI chạy trong container.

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

Health trả 200 với `status`, `database`, `redis` là `ok`; lỗi dependency trả 503 và không tiết lộ exception ra response. `/admin` cho admin/staff hoạt động, quyền qua Policy: staff đọc catalog, vận hành đơn và nhập/xuất/hỏng kho; giảm tay/adjust kho chỉ admin. Horizon chỉ admin; chưa đăng nhập/staff/customer nhận 403, kể cả local. Khách đăng ký/đăng nhập bằng session cookie Sanctum qua các endpoint customer; xem hướng dẫn tích hợp.

`make install` gọi `storage:initialize` để tạo bucket ảnh catalog và hai bucket riêng tư cho ảnh review/CSV trên MinIO local. Bucket catalog chỉ cấp anonymous GetObject cho `products/`, `banners/`, `posts/`, `categories/`; không mở cả bucket hoặc cho phép anonymous write. Với local đã cài, sau khi cập nhật code, chạy `docker compose exec -T php php artisan storage:initialize` để tạo bucket review còn thiếu; kiểm kê ảnh cũ trước và không tự sao chép/xóa object. `AWS_URL` là URL công khai, `AWS_ENDPOINT` là URL nội bộ container. Xem [hướng dẫn storage riêng tư](docs/security.md).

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
4. Đặt NEXT_PUBLIC_API_URL ở env gốc bằng URL API công khai HTTPS. Build lại khi đổi URL public. Production không ghi đè credentials R2 bằng credentials MinIO. Khi thử production image với MinIO local, `STORAGE_INTERNAL_URL` cần đúng cả lúc build vì rewrite được tạo lúc build; Compose production đã truyền build arg này. Với public domain R2/S3, rewrite MinIO không được tạo.

5. Tạo bucket R2 riêng tư cho CSV quản trị, đặt `AWS_EXPORT_BUCKET` trong `backend/.env` khác `AWS_BUCKET` ảnh. Dùng bucket riêng thứ ba cho ảnh review: `AWS_REVIEW_BUCKET`, `AWS_REVIEW_ACCESS_KEY_ID`, `AWS_REVIEW_SECRET_ACCESS_KEY`. Không gắn public domain cho bucket CSV/review; xem [bảo mật](docs/security.md) và [báo cáo](docs/reports.md).
6. Đặt `STOREFRONT_INTERNAL_KEY` ngẫu nhiên trong `.env` gốc và `TRUSTED_PROXIES` trong `backend/.env`. Cập nhật cấu hình edge để loại header nội bộ từ request công khai. Xem [giới hạn request storefront](docs/security.md#giới-hạn-request-storefront).

```sh
docker compose -f docker-compose.prod.yml build
docker compose -f docker-compose.prod.yml up -d postgres redis php
docker compose -f docker-compose.prod.yml exec php php artisan migrate --force
docker compose -f docker-compose.prod.yml up -d
```

Dev seeder không chạy production. Tạo admin bằng `php artisan make:filament-user`, sau đó cấp `role=admin`, `is_active=true` qua SQL có kiểm soát trước khi mở public. Thiết lập TLS, trusted proxies và kiểm tra cookie/CORS theo [hướng dẫn Nginx và HTTPS](docs/security.md#edge-nginx-và-https-trên-vps). Cổng HTTP của ứng dụng chỉ bind loopback. Scheduler đã có trong Compose; TLS và backup VPS cần cấu hình khi deploy.

Chọn Horizon thay queue:work vì đã yêu cầu dashboard, không chạy thêm worker trùng. Laravel dùng cấu hình mặc định của framework cho app/cache/session/logging; config riêng chỉ cho phần cần override. Chưa cài Scout/Meilisearch. Công cụ npm/Composer kéo dependency bắc cầu cần thiết của các package đã yêu cầu. MinIO Docker Hub/Quay trả access denied khi kiểm tra, nên Dockerfile build release upstream cố định 2025-04-22 bằng Go (chỉ nằm trong build stage, không thêm thư viện ứng dụng). Release này giữ console quản trị bucket cho local.

## Lịch sử kiểm chứng hạ tầng

Các kết quả trong mục này thuộc các lần triển khai trước, không phải lần kiểm tra mới khi dọn docs. Trạng thái tính năng hiện tại xem [hướng dẫn tích hợp](docs/fe-be-integration.md); phiên bản thực tế tra lockfile.

Laravel được tạo dạng skeleton tối thiểu vì tải archive GitHub không thành công. Hai Compose qua `config --quiet`; Next.js lint/build và frontend production Docker image đã qua kiểm tra. `npm audit --omit=dev` không còn vulnerability; audit đầy đủ còn 5 cảnh báo high trong chuỗi ESLint/fast-glob/micromatch/braces (braces 3.0.3 chưa có bản vá trên npm lúc kiểm tra). Không tự downgrade ESLint config sang Next 14 như audit đề xuất. Không đưa dependency dev vào standalone runtime.

Đã build thành công PHP/MinIO dev và cả PHP/nginx/frontend production. Đã chạy migrate, seed, tạo bucket và smoke check: extension, PostgreSQL, Redis, password admin, quyền Filament/Horizon và đọc/ghi/xóa object S3 đều PASS. HTTP kiểm tra: frontend 200 với DB/Redis ok, API health 200, admin chuyển đến login 200, Horizon chưa đăng nhập 403, console MinIO 200; CORS trả đúng origin frontend. Horizon worker đang chạy. Chưa kiểm tra đăng nhập admin qua thao tác browser; quyền và password đã kiểm tra bằng smoke script.

File `.env` local hiện đã sinh mật khẩu ngẫu nhiên; admin dev là `admin@example.test`, xem `ADMIN_PASSWORD` trong `backend/.env`. Không copy đè `.env` hiện có nếu muốn giữ credentials. Make không có trên host Windows tạo scaffold; đã chạy các lệnh Docker tương đương. Lần đầu Composer trên bind mount NTFS có thể chậm; source nằm trong filesystem WSL2 thường nhanh hơn. Fetch wrapper cho phép timeout 30 giây để health request đầu tiên chịu được cold bootstrap local.

Ngày 11/10/2026 đã nâng nền lên Laravel 13.35.0, Filament 5.10.1, Livewire 4.4.7; lockfile giữ phiên bản dependency. PHP image pin 8.3.35-fpm-bookworm, Composer 2.10.3. Không sửa migration lịch sử hoặc thêm bảng trong bước nâng. Next.js 15.5.27 giữ nguyên; PostCSS/sharp override trước đó giữ nguyên. Hướng dẫn nâng và kết quả kiểm tra: [tiến độ admin](docs/archive/admin-progress.md).

## Tiếp theo

Các nhóm trang và API đã nối dữ liệu thật. Xem [hướng dẫn tích hợp hiện hành](docs/fe-be-integration.md) để chạy live, đặt đơn vào admin và chốt phí giao hàng. [Kế hoạch G0–G6 cũ](docs/archive/fe-be-integration-plan.md) được giữ để tra cứu lịch sử; không dùng làm danh sách tính năng chưa triển khai.

Giai đoạn 4 đã bật coupon (customer, tiêu lượt confirmed), duyệt đánh giá và nhận/phân công tư vấn cho staff; xem [hướng dẫn](docs/promotions.md). Giai đoạn 5 đã có Dashboard tại `/admin` và báo cáo/CSV tại `/admin/reports`; xem [hướng dẫn](docs/reports.md). Điểm thưởng tạm hoãn theo yêu cầu.

Giai đoạn 3 đã có Cài đặt, cảnh báo tồn/hạn và nhập CSV tạo mới, staff xem chi tiết catalog/SKU/ảnh. Xem [hướng dẫn catalog](docs/catalog.md). Mốc giai đoạn 3 thêm shop_settings; hiện mã nguồn có 20 migrations, cấu trúc sau áp dụng đủ là 32 bảng/1 view; xem tài liệu DB. Giai đoạn 4 đã bật coupon và thêm review/tư vấn; điểm thưởng hiện tạm hoãn.

DB đã bổ sung địa chỉ, giỏ hàng, đơn hàng/chi tiết/lịch sử, coupon/lượt dùng, wishlist, review, điểm thưởng và OAuth theo file SQL gốc; xem [đối chiếu và thiết kế](docs/database-complete.md). Không có phương thức hoặc giao dịch thanh toán, không tích hợp Zalo. Checkout/API và giao diện đã nối dữ liệu thật; xem [hướng dẫn tích hợp](docs/fe-be-integration.md) và [admin hiện có](docs/admin.md). Thêm Meilisearch/Scout khi được duyệt; cấu hình domain, HTTPS, backup PostgreSQL/R2 và CI trước deploy VPS.
# Bảo mật

Các thay đổi bảo mật, biến production mới và thứ tự cấp quyền DB/migration được ghi trong [docs/security.md](docs/security.md). Production cần `DB_APP_USERNAME` và `DB_APP_PASSWORD` riêng; không dùng tài khoản owner cho ứng dụng.
