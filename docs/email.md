# Email: SMTP và xác minh email khách hàng

## Email nào cần SMTP

| Email | Khi nào gửi | Gửi qua |
| --- | --- | --- |
| Xác minh email | Ngay sau khi khách đăng ký, hoặc khi khách bấm "Gửi lại email xác minh" | Hàng đợi (Horizon) |
| Đặt lại mật khẩu | Khách dùng `/tai-khoan/quen-mat-khau` | Gửi ngay trong request |
| Báo đơn mới cho shop | Có đơn mới và đã đặt `SHOP_NEW_ORDER_EMAIL` | Hàng đợi (Horizon) |

Local mặc định dùng `MAIL_MAILER=log`: email được ghi vào `backend/storage/logs/laravel.log`, không gửi ra ngoài. Mở log để lấy link xác minh khi thử ở máy local.

## Cấu hình SMTP

Đặt các biến sau trong `backend/.env` (đừng commit file này):

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=smtp        # smtps khi dùng cổng 465
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=no-reply@your-domain.example
MAIL_FROM_NAME="Mya Cosmetics"
FRONTEND_URL=https://shop.your-domain.example
```

Ví dụ nhà cung cấp:

- **Gmail** (thử nghiệm, khoảng 500 email/ngày): `smtp.gmail.com`, cổng 587. Bật xác minh 2 bước cho tài khoản Google rồi tạo *App Password* 16 ký tự để làm `MAIL_PASSWORD`. `MAIL_FROM_ADDRESS` phải là chính địa chỉ Gmail đó.
- **Brevo** (gói miễn phí 300 email/ngày): `smtp-relay.brevo.com`, cổng 587, login và SMTP key lấy trong mục SMTP & API. Xác minh domain gửi (SPF/DKIM) trong Brevo trước khi chạy thật.
- **Amazon SES / Postmark / Mailgun**: dùng thông tin SMTP do dịch vụ cấp. Nên xác minh domain và cấu hình SPF, DKIM, DMARC để email không vào Spam.

Sau khi đổi biến, nạp lại cấu hình và khởi động lại worker:

```sh
docker compose exec -T php php artisan config:clear
docker compose exec -T php php artisan horizon:terminate   # Horizon tự chạy lại với cấu hình mới
docker compose exec -T php php artisan shop:mail-test you@example.com
```

`shop:mail-test` gửi một email thử ngay lập tức (không qua hàng đợi) và in mailer, host, cổng đang dùng. Nếu lệnh báo lỗi xác thực, kiểm tra lại username/password; nếu bị timeout, kiểm tra firewall của VPS có chặn cổng 587/465 không.

## Luồng xác minh email

1. Khách đăng ký. Tài khoản tạo ra với `email_verified_at = null` và một email "Xác minh email tài khoản" được đưa vào hàng đợi sau khi transaction commit.
2. Link trong email trỏ tới `FRONTEND_URL/tai-khoan/xac-minh-email?id=&hash=&expires=&signature=`.
   - `hash` là `sha1(email)`.
   - `signature` là HMAC-SHA256 của `id`, `hash`, `expires` với `APP_KEY`, nên không sửa được tham số nào.
   - Link hết hạn sau `AUTH_VERIFICATION_EXPIRE` phút (mặc định 60).
3. Trang đó gọi `POST /api/v1/customer/verify`. Không cần đăng nhập, nên khách mở link trên điện thoại khác vẫn được. API chỉ chấp nhận tài khoản customer đang hoạt động; link của tài khoản quản trị bị từ chối. Mở lại link đã dùng vẫn trả thành công.
4. `GET /api/v1/customer/me` trả thêm `email_verified`. Trang Tài khoản hiện khung nhắc xác minh và nút gửi lại cho tới khi xác minh xong.
5. `POST /api/v1/customer/email/verification-notification` gửi lại email, cần đăng nhập, giới hạn 3 lần/10 phút mỗi tài khoản và 10 lần/phút mỗi IP.

Khách chưa xác minh vẫn đăng nhập, đặt hàng và theo dõi đơn bình thường. Chỉ việc **dùng mã giảm giá** khi đặt hàng trên website cần email đã xác minh (`SHOP_COUPONS_REQUIRE_VERIFIED_EMAIL=true`, mặc định). Đơn nhân viên tạo trong admin không bị ảnh hưởng.

Tài khoản khách đã có trước khi bật tính năng có `email_verified_at = null`, nên họ sẽ thấy khung nhắc xác minh và cần xác minh trước khi dùng coupon. Không có thay đổi schema: cột `email_verified_at` đã có sẵn.

## Kiểm tra

```sh
docker compose exec -T php php tools/email-verification-smoke.php
```

Smoke kiểm tra: đăng ký gửi email, link sai chữ ký/hết hạn/sai email/kéo dài hạn bị từ chối, tài khoản quản trị bị từ chối, link đúng xác minh được mà không cần đăng nhập, coupon bị chặn trước và mở sau khi xác minh, gửi lại không gửi thêm khi đã xác minh, khách chưa đăng nhập không gửi lại được, và `shop:mail-test` chạy được. Mọi dữ liệu được rollback.
