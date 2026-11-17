# Kế hoạch sửa các phát hiện review nhánh main

**Ngày lập:** 17/11/2026 · **Trạng thái:** chưa triển khai · **Nhánh:** `fix/review-main-findings` · **Mốc review:** `main` tại `b0e6eb1`

Kế hoạch xử lý 6 phát hiện của lượt review toàn bộ codebase ngày 17/11/2026. Lượt review đó chỉ đọc mã nguồn và chạy ESLint, TypeScript, `php -l`; chưa chạy smoke test hay browser. Trước khi lập kế hoạch đã khảo sát lại từng điểm. Kết quả khảo sát làm thay đổi cách xử lý hai mục:

- **Mục 1** phải giữ nguyên quy tắc đã ghi trong [Tích hợp frontend–backend](fe-be-integration.md): chỉ bỏ khóa pending khi đã nhận được đơn thành công. Vì vậy chỉ sửa cách hiển thị lỗi, không đổi vòng đời khóa.
- **Mục 5** là hành vi có chủ đích và đã có test (`tools/storefront-abuse-smoke.php`, đoạn "Legacy cart read"). Phân tích lại cho thấy không có lost update. Đề xuất **không sửa code**, chỉ ghi rõ lý do.

## Tóm tắt

| # | Phát hiện | Mức | Kết luận sau khảo sát | Hành động | File chính |
|---|---|---|---|---|---|
| 1 | Lỗi checkout bị ẩn khỏi vùng nút gửi sau lần gửi đơn đầu tiên | Trung bình | Xác nhận | Sửa UI, thêm Playwright | `frontend/src/components/features/checkout/checkout-form.tsx` |
| 2 | Mail quên mật khẩu gửi đồng bộ, lộ tài khoản qua thời gian phản hồi/500 | Thấp | Xác nhận | Đưa mail vào hàng đợi | `backend/app/Models/User.php`, notification mới |
| 3 | Địa chỉ sắp theo UUID: mặc định thay thế và thứ tự danh sách ngẫu nhiên | Thấp | Xác nhận | Sắp theo `created_at` rồi `id` | `CustomerAddressService.php`, `AddressController.php` |
| 4 | Đổi tên/ảnh sản phẩm làm checkout trả 409 "Giá hoặc coupon đã đổi" | Thấp | Xác nhận | Hash chỉ phần quyết định tiền | `backend/app/Services/PublicCheckout.php` |
| 5 | GET giỏ ghi DB không khóa | Thấp | Có chủ đích, không có lost update | Không sửa code; ghi chú lý do | `StorefrontCartService.php` |
| 6 | Tài liệu thiếu prefix công khai `categories/` | Tài liệu | Xác nhận ở 2 tài liệu hiện hành | Sửa README và tài liệu tích hợp | `README.md`, `docs/fe-be-integration.md` |

Ngoài phạm vi: thay đổi schema, đổi vòng đời khóa checkout, dịch nội dung mail đặt lại mật khẩu, tối ưu cache trang catalog, các điểm thiết kế đã nêu trong review (quyền staff với trạng thái đơn, `no-store` của CSP nonce).

## Thứ tự và cách chia commit

Một PR vào `main` từ nhánh `fix/review-main-findings`. Mỗi mục một commit để review và revert riêng được:

1. `docs`: mục 6, sửa tài liệu prefix (không rủi ro, làm trước).
2. `fix(addresses)`: mục 3.
3. `fix(checkout)`: mục 4, backend.
4. `fix(auth)`: mục 2.
5. `fix(checkout-ui)`: mục 1, frontend và Playwright.
6. Mục 5 không có commit code. Nếu chủ dự án đồng ý, chỉ thêm một câu giải thích vào commit tài liệu ở bước 1.

Các mục 2, 3, 4 và 6 độc lập, không chung file. Mục 1 và mục 4 cùng thuộc luồng checkout nhưng khác file (frontend so với backend), có thể làm song song.

## Nơi chạy kiểm tra

- DB local đang giữ dữ liệu (`mya`). Không chạy smoke test ghi dữ liệu, seeder hay Playwright trỏ vào stack này. `tools/customer-address-smoke.php` tự từ chối nếu DB không phải `mya_ci`.
- Chạy được trên stack local hiện có: `npm run lint`, `npx tsc --noEmit`, `node tools/check-api-client.mjs` (dùng API giả lập), `php -l`, và các truy vấn chỉ đọc nêu trong từng mục.
- Smoke test backend và Playwright chạy trong workflow [security.yml](../.github/workflows/security.yml) trên PR. Workflow đó dựng DB `mya_ci`, Redis và MinIO tạm, rồi hủy stack. Muốn chạy trước khi push thì dựng stack cô lập theo đúng các bước của workflow, với Compose project và `.env` riêng. Không dùng `.env` đang có.

---

## Mục 1 — Hiển thị lỗi checkout đúng chỗ

### Hiện trạng

- [checkout-form.tsx:261](../frontend/src/components/features/checkout/checkout-form.tsx) gọi `setHasPending(true)` trước khi gửi POST `checkout`. Sau đó không có chỗ nào đặt lại `false`.
- Khung "Khôi phục đơn" ở dòng 312–331 hiện `error`. Vùng lỗi cạnh nút gửi ở dòng 582 chỉ hiện khi `!hasPending`.
- Hệ quả: sau POST đầu tiên, mọi lỗi (409 quote hết hạn sau 10 phút, 422 hết hàng, 422 coupon, 5xx) chỉ hiện ở đầu trang. Trên mobile, khách đang ở cuối trang chỉ thấy nút đổi nhãn thành "Kiểm tra đơn hàng".
- Lỗi field từ API được đưa vào `errors`, nhưng form không có chỗ hiển thị `errors.coupon_code` và không chuyển focus tới field lỗi do API trả về.

### Hành vi mong đợi

- Lỗi của lần bấm nút (kiểm tra đơn hoặc xác nhận đặt hàng) luôn hiện ngay cạnh nút gửi, có `role="alert"`, và được focus hoặc cuộn vào tầm nhìn.
- Khung khôi phục chỉ hiện thông tin và lỗi của việc tra cứu đơn trước (lúc tải trang và khi bấm "Kiểm tra kết quả đơn trước").
- Lỗi coupon hiện dưới ô mã ưu đãi. Lỗi field người nhận từ API được focus như lỗi kiểm tra phía client.
- Không đổi vòng đời khóa pending: vẫn tạo trước khi gửi, chỉ xóa khi nhận được đơn. Không tạo khóa mới khi kết quả chưa rõ.

### Thay đổi

1. Tách state lỗi:
   - `error`: kết quả của `submit()`, hiện cạnh nút gửi.
   - `recoveryError`: kết quả của `checkPendingOrder()` và của khối `catch` lúc mount (dòng 154–159). Chỉ hiện trong khung khôi phục.
   - Thay điều kiện ở dòng 582 thành `error &&`, bỏ `!hasPending`. Ở dòng 329, khung khôi phục đổi sang hiện `recoveryError`.
2. Thêm `submitErrorRef` cho đoạn `<p>` lỗi cạnh nút gửi (`tabIndex={-1}`). Mở rộng effect focus hiện có ở dòng 104–109: khi `!busy`, ưu tiên field lỗi; nếu không có field lỗi nào gắn với input thì focus `submitErrorRef`. Dùng `scrollIntoView({ block: 'center' })` nếu focus không tự cuộn trên Safari iOS.
3. Trong `catch` của `submit()` (dòng 277–284): nếu `failure.errors` có khóa trùng field người nhận thì `setFocusError(khóa đầu tiên)`. Nếu có `coupon_code` thì focus ô coupon.
4. Ô coupon (dòng 550–559): thêm `name="coupon_code"`, `aria-invalid`, `aria-describedby="coupon_code-error"` và đoạn `<p className="field-error" id="coupon_code-error">`. Khi khách sửa ô coupon thì xóa `errors.coupon_code`.
5. Giữ nguyên câu chữ và vị trí khung khôi phục, giữ dòng 261 (`setHasPending(true)`) và toàn bộ `services/checkout.ts`.
6. Một thông báo chỉ hiện ở một chỗ, để trình đọc màn hình không đọc hai `role="alert"` cùng nội dung.

### Rủi ro và tương thích

- Chỉ đổi UI. Không đổi API, khóa idempotency hay sessionStorage, nên không ảnh hưởng chống tạo trùng.
- Khung khôi phục vẫn hiện khi còn khóa pending, đúng quy tắc hiện hành.

### Kiểm chứng

- `docker compose exec -T frontend npm run lint` và `npx tsc --noEmit`.
- `docker compose exec -T frontend node tools/check-api-client.mjs`: hồi quy luồng pending (service không đổi, chạy để chắc chắn).
- Thêm vào `frontend/tools/e2e/storefront.spec.mjs` các case giả lập response bằng `page.route` cho `POST **/api/v1/checkout`, nên không tạo đơn:
  - Viewport 390×844, sau "Kiểm tra đơn hàng" thì trả 409 `{message, code: 'CONFLICT'}`. Kỳ vọng: alert cạnh nút gửi hiện, nằm trong viewport và đang được focus; nút trở lại "Kiểm tra đơn hàng".
  - Trả 422 `errors.items`. Kỳ vọng: thông báo hiện cạnh nút gửi.
  - Trả 500. Kỳ vọng: câu "Chưa rõ đơn đã được lưu hay chưa…" hiện cạnh nút, khung khôi phục vẫn hiện, sessionStorage vẫn giữ đúng khóa cũ.
  - Phần quote vẫn gọi backend thật trên DB `mya_ci` trong CI, giống bài checkout hiện có.
- Kiểm tay trên stack cô lập: desktop 1280×720 và mobile 390×844, dùng bàn phím (Tab, Enter), Console không lỗi.

### Tài liệu

Bổ sung một câu vào đoạn khôi phục checkout trong [fe-be-integration.md](fe-be-integration.md): lỗi của lần gửi hiện cạnh nút gửi; khung khôi phục chỉ dành cho tra cứu đơn trước. Ghi mốc ngày và phạm vi đã kiểm.

### Hoàn thành khi

Ba case Playwright đạt trong CI; lint và types đạt; đã kiểm tay mobile/desktop, hoặc ghi rõ phần chưa kiểm.

---

## Mục 2 — Mail đặt lại mật khẩu qua hàng đợi

### Hiện trạng

- [CustomerAccountService.php:122](../backend/app/Services/CustomerAccountService.php) gọi `Password::sendResetLink` khi email thuộc khách đang hoạt động.
- `User` không override `sendPasswordResetNotification`, nên dùng `Illuminate\Auth\Notifications\ResetPassword`. Class này không implement `ShouldQueue`, nên request chờ SMTP.
- Hệ quả: email có tài khoản phản hồi chậm hơn rõ rệt; SMTP lỗi thì trả 500 thay vì thông báo chung. Rate limit `customer-auth` giảm được tốc độ dò nhưng không xóa được khác biệt này.
- Filament panel không bật `passwordReset()`, nên broker mật khẩu hiện chỉ phục vụ khách.

### Hành vi mong đợi

- `POST customer/forgot` trả cùng status và nội dung cho mọi email hợp lệ về định dạng. Không chờ SMTP; lỗi SMTP không làm request lỗi.
- Mail được đưa vào hàng đợi Redis/Horizon sau khi transaction commit, retry giống mail xác minh email.
- Link trong mail vẫn mở trang storefront `/tai-khoan/dat-lai-mat-khau?token=…&email=…`.

### Thay đổi

1. Tạo `backend/app/Notifications/ResetCustomerPassword.php`:
   - `extends Illuminate\Auth\Notifications\ResetPassword implements ShouldQueue`, `use Queueable`.
   - `public int $tries = 3; public array $backoff = [30, 120];`, cùng mẫu với `VerifyCustomerEmail`.
   - Constructor gọi `parent::__construct($token)` rồi `$this->afterCommit()`.
   - Không override `toMail`. URL tiếp tục đi qua `ResetPassword::createUrlUsing` trong `AppServiceProvider`: thuộc tính static của lớp cha dùng chung cho lớp con, sẽ được kiểm ở bước kiểm chứng.
2. Trong `User` thêm `sendPasswordResetNotification($token): void { $this->notify(new \App\Notifications\ResetCustomerPassword($token)); }`.
3. Không đổi `forgot()`, `reset()` hay rate limit.

### Rủi ro và tương thích

- **Phụ thuộc Horizon:** trước đây mail reset vẫn gửi được khi Horizon dừng; sau thay đổi sẽ chờ trong hàng đợi. Checklist deploy và `email.md` phải ghi Horizon là bắt buộc cho mail reset.
- **Token nằm trong payload job:** token thô có trong Redis tới khi job xong, và job lỗi được giữ 7 ngày theo `trim.failed` của Horizon. Token tự hết hạn theo `auth.passwords.users.expire` (mặc định 60 phút) và bị xóa khi đặt lại thành công. Dashboard Horizon đã giới hạn cho admin có MFA (`HorizonServiceProvider`). Chấp nhận rủi ro này, ghi vào [Bảo mật](security.md).
- **Thời gian xử lý còn chênh nhẹ:** tạo token và đẩy job Redis chỉ xảy ra với email có tài khoản, mất vài mili giây. Mức chênh này nhỏ hơn nhiều so với chờ SMTP.
- Nếu sau này bật reset mật khẩu cho Filament: Filament gửi notification riêng của nó, nên override này không ảnh hưởng.

### Kiểm chứng

- `php -l` cho hai file.
- Bổ sung `tools/email-verification-smoke.php` hoặc `tools/security-smoke.php` (chọn file có sẵn hàm HTTP và `Notification::fake()`; hiện là `email-verification-smoke.php`). Dữ liệu tạo trong transaction và rollback:
  - Khách tồn tại: `POST /api/v1/customer/forgot` trả 200. `Notification::sent($u, ResetCustomerPassword::class)` có đúng 1, và notification là `ShouldQueue`.
  - Email không tồn tại và email của staff: trả 200 với cùng body, không gửi notification.
  - `toMail($u)->actionUrl` bắt đầu bằng `FRONTEND_URL/tai-khoan/dat-lai-mat-khau?`.
  - Lấy token từ notification đã fake, gọi `POST customer/reset` trả 200, rồi đăng nhập bằng mật khẩu mới trả 200.
- Chạy trong CI (workflow đã gọi `email-verification-smoke.php`). Không gửi mail thật; không chạy `shop:mail-test` như một test.

### Tài liệu

- [email.md](email.md): thêm dòng "Đặt lại mật khẩu | Khách bấm Quên mật khẩu | Hàng đợi (Horizon)" vào bảng loại mail; ghi Horizon phải chạy.
- [security.md](security.md): một đoạn ngắn về token trong payload job và thời hạn.

### Hoàn thành khi

Smoke test mới đạt trong CI; tài liệu đã cập nhật; đã ghi rõ chưa kiểm gửi SMTP thật.

---

## Mục 3 — Thứ tự địa chỉ theo thời gian tạo

### Hiện trạng

- `addresses.id` là UUID ngẫu nhiên (`gen_random_uuid()`); bảng có `created_at` (`timestampsTz`, độ chính xác giây).
- [CustomerAddressService.php:50](../backend/app/Services/CustomerAddressService.php): khi xóa địa chỉ mặc định, lấy `orderBy('id')->first()` làm mặc định mới, tức là ngẫu nhiên.
- [AddressController.php:25](../backend/app/Http/Controllers/AddressController.php): danh sách sắp `is_default desc, id`, nên thứ tự không theo lúc thêm.

### Hành vi mong đợi

- Xóa địa chỉ mặc định thì địa chỉ cũ nhất còn lại trở thành mặc định.
- Sổ địa chỉ và ô chọn địa chỉ ở checkout: địa chỉ mặc định đầu tiên, sau đó theo thứ tự thêm từ cũ đến mới.

### Thay đổi

- Thay `orderBy('id')` bằng `orderBy('created_at')->orderBy('id')` ở hai chỗ trên. `id` chỉ còn để phá thế hòa khi hai địa chỉ tạo trong cùng một giây.
- Không thêm index: mỗi khách tối đa 20 địa chỉ, truy vấn đã lọc theo `user_id`.
- Không đổi schema và dữ liệu.

### Kiểm tra dữ liệu trước khi sửa (chỉ đọc)

```sh
docker compose exec -T postgres psql -U <user> -d mya -c "SELECT count(*) FROM addresses WHERE created_at IS NULL"
```

Nếu có dòng `NULL`, PostgreSQL xếp chúng cuối khi sắp tăng dần. Ghi số lượng vào PR, không cập nhật dữ liệu.

### Kiểm chứng

- Mở rộng `tools/customer-address-smoke.php` (đã chạy trong CI trên `mya_ci`):
  - Tạo 3 địa chỉ, sau đó gán `created_at` bằng `forceFill` theo **thứ tự ngược với thứ tự UUID**. Nhờ vậy test chắc chắn thất bại với code cũ, không phụ thuộc may rủi.
  - Đặt địa chỉ mới nhất làm mặc định rồi xóa nó. Kỳ vọng: mặc định chuyển sang địa chỉ có `created_at` nhỏ nhất.
  - Gọi `GET /api/v1/customer/addresses` hoặc truy vấn tương đương của controller. Kỳ vọng thứ tự: mặc định, rồi các địa chỉ khác theo `created_at`.
- `php -l` cho các file đã sửa.

### Hoàn thành khi

Smoke test mở rộng đạt trong CI.

---

## Mục 4 — 409 checkout chỉ khi giá, giảm giá hoặc số lượng đổi

### Hiện trạng

- `PublicCheckout::quote()` lưu `snapshot => hash($quote)`. `$quote['rows']` gồm `product_name`, `variant_name`, `sku`, `image_path`, `unit_price`, `quantity`, `product_id`, `variant_id`.
- `create()` ở [PublicCheckout.php:150](../backend/app/Services/PublicCheckout.php) so sánh hash toàn bộ. Admin chỉ đổi ảnh hoặc tên trong 10 phút hiệu lực của quote cũng khiến khách nhận 409 "Giá hoặc coupon đã đổi".

### Hành vi mong đợi

- Vẫn trả 409 khi một trong các giá trị sau khác với lúc quote: `unit_price` hoặc `quantity` từng SKU, `subtotal`, `discount_amount`, `total`, `coupon_id`, `coupon_code`.
- Thay đổi tên, SKU hiển thị hay ảnh không chặn đặt hàng. Đơn được tạo từ snapshot tại thời điểm xác nhận, như hiện nay.
- SKU ngừng bán hoặc không đủ tồn vẫn trả 422 từ `quoteData()`, không đổi.

### Thay đổi

1. Thêm hàm private trong `PublicCheckout`:

   ```php
   /** Only values that decide what the customer pays; display fields may change during the quote. */
   private function pricing(array $quote): array
   {
       return [
           'rows' => array_map(fn ($row) => [$row['variant_id'], (int) $row['quantity'], (int) $row['unit_price']], $quote['rows']),
           'subtotal' => (int) $quote['subtotal'],
           'discount_amount' => (int) $quote['discount_amount'],
           'total' => (int) $quote['total'],
           'coupon_id' => $quote['coupon_id'] ?? null,
           'coupon_code' => $quote['coupon_code'] ?? null,
       ];
   }
   ```

2. `quote()` lưu `'snapshot' => $this->hash($this->pricing($quote))`; `create()` so sánh với `$this->hash($this->pricing($quote))`.
3. `rows` đã được sắp theo `variant_id` trong `OrderService::quote()` (`ksort`), nên thứ tự ổn định.

### Rủi ro và tương thích

- Quote tạo trước lúc deploy (tối đa 10 phút) mang hash định dạng cũ và sẽ trả 409 một lần. Frontend đã xử lý 409 bằng cách xóa quote và yêu cầu kiểm tra lại. Nên deploy vào giờ ít đơn.
- Khách có thể xác nhận đơn với tên hoặc ảnh mới hơn bản đã xem. Giá và tổng tiền không đổi, đơn lưu snapshot lúc xác nhận.

### Kiểm chứng

- Bổ sung vào `tools/storefront-smoke.php`. File này đã gọi thẳng `PublicCheckout::quote()` / `create()` với SKU fixture và có sẵn các case 409 (khoảng dòng 43 và 65). Toàn bộ chạy trong transaction rollback:
  - Quote, đổi `products.name` và `product_images.storage_path` của fixture, rồi `create()`: thành công, đơn có tên mới.
  - Quote, đổi `product_variants.price`, rồi `create()`: trả 409 với thông báo "Giá hoặc coupon đã đổi".
  - Giữ nguyên các case cũ: cùng khóa, cùng nội dung thì trả đơn cũ; khác nội dung thì 409.
- **Lưu ý nơi chạy:** `storefront-smoke.php` **không** có trong workflow CI. Nó chỉ chặn môi trường khác `local`, nên vẫn chạy được trên DB `mya` đang giữ dữ liệu. Quote cũng được ghi vào Redis, và rollback không xóa phần đó. Vì vậy chỉ chạy file này trên stack cô lập (`mya_ci`), không chạy trên stack local hiện có. Muốn thêm file vào workflow thì cần chủ dự án duyệt riêng (thay đổi CI).
- `php -l`.

### Hoàn thành khi

Hai case mới và các case cũ đạt trên stack cô lập; kết quả ghi vào bảng Kết quả kèm mốc ngày.

---

## Mục 5 — GET giỏ hạ số lượng vượt mức (không sửa code)

### Hiện trạng

[StorefrontCartService.php:33](../backend/app/Services/StorefrontCartService.php) chạy `UPDATE cart_items SET quantity = max WHERE cart_id = ? AND quantity > max` khi đọc giỏ, không có transaction hay khóa.

### Kết luận sau khảo sát

- **Có chủ đích:** comment ngay trên dòng này nêu mục đích là cho phép sửa và đặt hàng với giỏ lưu trước khi có giới hạn. `tools/storefront-abuse-smoke.php` (chạy trong CI) kiểm tra GET giỏ phải ghi số lượng bằng mức trần vào DB.
- **Không có lost update:** đây là một câu `UPDATE` đơn có điều kiện. Ở mức READ COMMITTED, PostgreSQL đánh giá lại `WHERE` trên phiên bản mới nhất của dòng nếu có ghi đồng thời. Câu lệnh chỉ hạ được những dòng *vẫn còn* vượt mức trần, không thể ghi đè một giá trị nhỏ hơn vừa được `putCart` ghi. `putCart`, gộp giỏ khi đăng nhập và checkout đều tự giới hạn số lượng.
- **Đổi sang chỉ giới hạn trong response thì có hệ quả xấu hơn:** checkout trừ giỏ theo số lượng đã duyệt. Giỏ còn 35 trong DB mà khách đặt 30 sẽ để lại 5 sản phẩm trong giỏ sau khi đặt.

### Hành động

Không sửa code. Cập nhật kết luận này trong báo cáo review và mô tả PR.

Phương án dự phòng, chỉ làm nếu chủ dự án vẫn muốn đổi: bọc phần hạ số lượng trong `DB::transaction` cùng `findCart($r, true)` (advisory lock giống `putCart`). Chỉ vào transaction khi đã thấy có dòng vượt mức, để GET bình thường không phải khóa. Giữ nguyên assertion "Legacy cart read".

---

## Mục 6 — Tài liệu prefix ảnh công khai

### Hiện trạng

Code công khai bốn prefix: `products/`, `banners/`, `posts/`, `categories/` (policy trong `backend/routes/console.php` và rewrite trong `frontend/next.config.ts`, từ commit `a67ccc7` ngày 16/10/2026). Tài liệu hiện hành chỉ ghi ba:

- [README.md](../README.md), đoạn `lib/api.ts`: "chỉ proxy products/, banners/, posts/".
- [fe-be-integration.md](fe-be-integration.md), đoạn trạng thái trống: "`storage:initialize` local chỉ công khai GetObject cho products/, banners/, posts/".

[performance.md](performance.md) cũng có câu tương tự nhưng thuộc mục lịch sử "Triển khai trước đây — 13/10/2026", ghi đúng thời điểm đó. Không sửa mục này.

### Thay đổi

Thêm `categories/` vào hai câu hiện hành. Giữ ý không công khai `reviews/` và `exports/`.

### Kiểm chứng

Kiểm link tương đối trong hai file; `git diff --check`.

---

## Bàn giao

Trước khi commit:

- [ ] Đọc toàn bộ diff và file mới; đối chiếu với tiêu chí hoàn thành của từng mục.
- [ ] `docker compose exec -T frontend npm run lint`, `npx tsc --noEmit`, `node tools/check-api-client.mjs`.
- [ ] `php -l` các file PHP đã sửa hoặc thêm.
- [ ] `git diff --check`; chỉ stage file thuộc task.

Sau khi push nhánh và mở PR vào `main`:

- [ ] Workflow security đạt: `customer-address-smoke`, `email-verification-smoke`, `storefront-abuse-smoke` và Playwright.
- [ ] `storefront-smoke.php` (mục 4) đạt trên stack cô lập, vì file này không nằm trong CI.
- [ ] Mô tả PR có: vấn đề, hành vi mới, kết quả kiểm, ảnh checkout mobile khi có lỗi, tác động deploy (Horizon bắt buộc cho mail reset; quote cũ trả 409 một lần trong 10 phút), kết luận mục 5.
- [ ] Ghi kết quả có mốc ngày vào bảng dưới; sau khi merge và không còn nghiệm thu mở thì chuyển tài liệu này sang archive theo quy tắc ở [mục lục](README.md).

## Kết quả

| Mục | Ngày | Kiểm tra | Kết quả |
|---|---|---|---|
| — | — | Chưa triển khai | — |
