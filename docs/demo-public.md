# Demo công khai từ máy local

Dùng khi cần cho khách xem thử shop mà chưa có máy chủ. Stack Docker local đang chạy trên máy bạn được mở ra Internet qua một tên miền HTTPS cố định miễn phí của ngrok, ví dụ `https://ten-cua-ban.ngrok-free.dev`. Khách mở link đó bằng điện thoại hay máy tính ở bất kỳ đâu. Dữ liệu là dữ liệu local hiện có (sản phẩm, ảnh, danh mục, tài khoản), không cần chuyển đi đâu.

Không cần thẻ thanh toán. Không thay đổi `backend/.env` và không đụng tới volume dữ liệu.

## Giới hạn

- Máy phải bật, không ngủ, có mạng và đang chạy stack trong lúc khách xem. Tắt máy hoặc tắt Docker thì link không vào được.
- Gói free của ngrok hiện trang cảnh báo "You are about to visit…" ở lần đầu mỗi trình duyệt mở link. Khách bấm **Visit Site** là vào được. Gói free cũng giới hạn dung lượng truyền mỗi tháng, xem trên dashboard ngrok.
- Đây là bản dùng thử, không phải production: `APP_ENV` vẫn là `local`, ảnh nằm trong MinIO local, không có backup tự động. Đừng nhận đơn thật.
- Trong `/admin`, ảnh xem trước sản phẩm vẫn trỏ tới `localhost:9000`. Bạn mở admin trên chính máy mình thì thấy ảnh, còn người khác mở admin từ xa sẽ không thấy ảnh xem trước. Storefront không bị ảnh hưởng.
- Email vẫn theo cấu hình `MAIL_*` trong `backend/.env`. Nếu đang để `MAIL_MAILER=log`, khách đăng ký sẽ không nhận được email xác minh. Xem [Email](email.md).

## Cách hoạt động

`docker-compose.demo.yml` là file bổ sung cho Compose development:

- `tunnel` (ngrok) giữ tên miền HTTPS và chuyển request vào `edge`.
- `edge` (Caddy, [docker/demo/Caddyfile](../docker/demo/Caddyfile)) gộp mọi thứ về một địa chỉ: `/api`, `/sanctum`, `/admin`, `/livewire`, `/horizon`, `/css`, `/js`, `/fonts` đi tới Nginx/Laravel, còn lại đi tới Next.js. Ảnh đi qua `/media` của Next tới MinIO. Edge xóa header nội bộ `X-Mya-Storefront-Key` từ bên ngoài.
- `frontend` dùng bản build production (nhanh hơn dev) với `NEXT_PUBLIC_API_URL=https://<DEMO_DOMAIN>/api/v1`.
- Laravel nhận thêm biến môi trường cho demo: `APP_DEBUG=false`, `APP_URL`/`FRONTEND_URL`/CORS/Sanctum theo tên miền demo, cookie Secure, `TRUSTED_PROXIES` là dải mạng Docker nội bộ và `STOREFRONT_INTERNAL_KEY`. Các giá trị này chỉ áp dụng khi chạy kèm file demo.

Vì shop và API chung một tên miền nên cookie phiên của khách và admin hoạt động bình thường.

## Các bước

1. Đăng ký ngrok tại https://dashboard.ngrok.com/signup (đăng nhập bằng Google hoặc GitHub được, không cần thẻ).
2. Trên dashboard ngrok, mở **Your Authtoken** và sao chép token.
3. Mở mục **Domains**. Tài khoản free có sẵn một tên miền tĩnh dạng `xxx.ngrok-free.dev` (tài khoản cũ có thể là `.ngrok-free.app`); sao chép tên miền đó (không có `https://`).
4. Thêm vào file `.env` ở thư mục gốc dự án (không phải `backend/.env`):

   ```dotenv
   DEMO_DOMAIN=xxx.ngrok-free.dev
   NGROK_AUTHTOKEN=<token vừa sao chép>
   STOREFRONT_INTERNAL_KEY=<chuỗi ngẫu nhiên, ít nhất 32 ký tự>
   ```

   Tạo chuỗi ngẫu nhiên bằng `openssl rand -hex 32`. Nếu `.env` đã có dòng `STOREFRONT_INTERNAL_KEY=` trống thì điền vào dòng đó, không thêm dòng trùng.

5. Khởi chạy (lần đầu build frontend mất vài phút):

   ```sh
   make demo-up
   ```

   Không có Make: `docker compose -f docker-compose.yml -f docker-compose.demo.yml up -d --build`, rồi `docker compose -f docker-compose.yml -f docker-compose.demo.yml restart nginx edge` (PHP được tạo lại với cấu hình demo, nginx cần khởi động lại để nhận địa chỉ container mới, nếu không sẽ trả 502).

6. Mở `https://<DEMO_DOMAIN>` để kiểm tra: trang chủ có ảnh sản phẩm, thêm giỏ, đăng nhập khách. Admin ở `https://<DEMO_DOMAIN>/admin` (vẫn bắt buộc 2FA).
7. Gửi link `https://<DEMO_DOMAIN>` cho khách.

Xem log khi có lỗi: `make demo-logs`. Nếu ngrok báo lỗi xác thực, kiểm tra lại `NGROK_AUTHTOKEN`; nếu báo tên miền không thuộc tài khoản, kiểm tra `DEMO_DOMAIN`.

## Quay lại chạy local bình thường

```sh
make demo-down
make up
```

`demo-down` không dùng `-v` nên dữ liệu được giữ. `make up` dựng lại stack development với cấu hình trong `backend/.env`.

## Kiểm chứng 20/11/2026

Chạy native trong môi trường cloud (không có Docker build), giả lập ngrok bằng một Caddy kết thúc HTTPS cho `demo.test` trước edge với đúng `docker/demo/Caddyfile`; Laravel bằng `artisan serve`, Next.js bản build standalone với `NEXT_PUBLIC_API_URL=https://demo.test/api/v1`, MinIO, PostgreSQL và Redis local, fixture `tools/seed-storefront-ci.php` cộng một ảnh sản phẩm.

- Chrome headless: trang chủ tải ảnh qua `/_next/image?url=/media/...`, thêm giỏ, đăng nhập khách và về `/tai-khoan`; admin đăng nhập rồi chuyển tới bước bắt buộc cài 2FA. Không có lỗi Console, `pageerror` hoặc response 4xx/5xx.
- Cookie `mya_cosmetics_session_storefront` có Secure, HttpOnly, SameSite=Lax; `MYA-XSRF-TOKEN` có Secure, SameSite=Lax, đọc được bằng JavaScript; cả hai thuộc tên miền demo.
- Gửi `X-Mya-Storefront-Key` đúng từ bên ngoài vẫn bị giới hạn 120 request/phút (request 121 trả 429), tức edge đã xóa header.
- `docker compose ... config` hợp lệ. Chưa chạy thật Docker build, container `caddy`/`ngrok` và kết nối tới ngrok thật; cần kiểm lần đầu trên máy local.
