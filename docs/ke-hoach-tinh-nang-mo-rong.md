# Kế hoạch 8 tính năng mở rộng

**Ngày lập:** 17/11/2026 · **Trạng thái (27/12/2026):** mục 6 Đăng nhập Google đã làm (PR #51, #55); các mục còn lại chưa có commit triển khai; phạm vi báo giá riêng (sheet "Ngoài phạm vi và đầu vào" của báo giá) · **Mốc khảo sát:** `main` tại `b0e6eb1`

## Context

Chủ dự án hỏi 8 tính năng mà báo giá hiện xếp vào "ngoài phạm vi". Kết quả khảo sát code ngày 17/11/2026: chưa có mục nào hoàn chỉnh. Plan này mô tả cách làm từng mục trên nền code hiện có, để báo giá riêng và triển khai theo từng PR.

Quyết định đã chốt với người dùng:

- **Báo đơn về điện thoại:** dùng Gmail, tận dụng email báo đơn cho shop đã có. Không dùng Telegram/Zalo/Web Push.
- **Đăng nhập mạng xã hội:** Google trước, Facebook làm sau ở đợt riêng.
- **Theo dõi lỗi / báo động web sập:** **hoãn**, chỉ ghi chú cho đợt sau.
- **Turnstile:** đặt ở 4 form: đặt hàng, liên hệ, đăng ký, quên mật khẩu. Đăng nhập dựa vào rate limit hiện có.

Đính chính so với trả lời trước: header **đã có gợi ý khi gõ** (`frontend/src/components/features/storefront/header.tsx:25`, debounce 250 ms, 5 sản phẩm từ `products?q=`). Mục 7 chỉ còn phần tìm được khi gõ sai, tìm theo từng từ và điều hướng bằng bàn phím.

## Tổng quan

| # | Mục | Package mới | Schema | Ước lượng | Nhánh |
|---|---|---|---|---|---|
| 5 | Báo đơn mới qua Gmail | Không | Không | 0,5 ngày | `chore/shop-order-gmail` |
| 1 | Cloudflare Turnstile | Không (gọi HTTP) | Không | 1–1,5 ngày | `feature/turnstile` |
| 4 | Email đơn hàng cho khách | Không | Không (`receiver_email` đã có) | 2 ngày | `feature/customer-order-emails` |
| 7 | Tìm kiếm chịu lỗi gõ | Không (`pg_trgm` đã bật) | Không | 1,5–2 ngày | `feature/fuzzy-search` |
| 8 | Sản phẩm thường mua cùng | Không | Bảng mới `product_recommendations` | 1,5 ngày | `feature/bought-together` |
| 6 | Đăng nhập Google (**đã làm**, PR #51) | **`laravel/socialite`, cần duyệt** | Không (bảng `user_oauth_accounts` đã có) | 2 ngày | `feature/google-login` |
| 3 | HSTS | Không | Không | 0,5 ngày, làm lúc deploy | `chore/enable-hsts` |
| 2 | Giám sát lỗi | — | — | Hoãn | — |

**Thứ tự đề xuất:** 5 → 1 → 4 → 7 → 8 → 6. Mục 3 làm trong bước G2 của `docs/ke-hoach-audit-truoc-deploy.md`, khi đã có domain và TLS.

- Mục 1 và 4 cùng sửa `checkout-form.tsx` và `PublicCheckout.php`, nên làm **tuần tự**.
- Plan sửa lỗi review (`docs/ke-hoach-sua-loi-review-main.md`, mục 1) cũng sửa `checkout-form.tsx`, nên merge plan đó trước.
- Mỗi mục một nhánh từ `main` và một PR, theo `AGENTS.md`.

**Bước 0 sau khi duyệt:** chép plan này vào `docs/ke-hoach-tinh-nang-mo-rong.md`, thêm vào `docs/README.md`, và ghi rõ đây là phạm vi báo giá riêng.

---

## Mục 5 — Báo đơn mới về điện thoại qua Gmail

**Hiện có:** `backend/app/Jobs/SendNewWebsiteOrderEmail.php` gửi email sau khi commit cho mọi đơn website, tới `config('order-notifications.shop_email')` (env `SHOP_NEW_ORDER_EMAIL`). Job có khóa Cache chống gửi trùng, được dispatch từ `PublicCheckout::create()` qua `DB::afterCommit`.

**Thay đổi code (nhỏ):**

1. `SHOP_NEW_ORDER_EMAIL` nhận danh sách phân tách bằng dấu phẩy (chủ shop và nhân viên). Trong job: `explode` → `trim` → lọc `FILTER_VALIDATE_EMAIL` → `->to([...])`.
2. Nội dung dễ đọc trên thông báo điện thoại:
   - Subject: `Đơn mới MYA-XXXX · 450.000 ₫ · 3 sản phẩm`.
   - Body: tạm tính (chưa gồm phí giao), số dòng hàng, khách có tài khoản hay vãng lai, thời gian đặt, link admin.
   - Không đưa SĐT/địa chỉ vào email; xem trong admin. Đọc thêm `subtotal`, `discount_amount`, `total`, `user_id`, `created_at` và `items()->count()` trong `handle()`.

**Cấu hình (không phải code), ghi vào `docs/email.md`:**

- Gửi qua Brevo SMTP với domain đã có SPF/DKIM, để Gmail không đưa vào Spam.
- **Trên Gmail:** tạo bộ lọc cho người gửi `no-reply@<domain>` và tiêu đề chứa "Đơn mới":
  - chọn Không bao giờ gửi vào Spam;
  - đánh dấu Quan trọng;
  - gắn nhãn "Đơn mới".
- **Trên điện thoại:**
  - Android: bật thông báo cho nhãn đó.
  - iOS (Gmail app): chọn "Tất cả thư mới" hoặc "Chỉ ưu tiên cao".

**Rủi ro:** độ trễ vài giây đến khoảng 1 phút (Horizon + SMTP). **Horizon dừng thì không có email và không ai biết**, vì mục 2 đang hoãn. Ghi rõ rủi ro này trong tài liệu và mô tả PR.

**Kiểm chứng:**

- Cập nhật smoke đang kiểm `SendNewWebsiteOrderEmail` (tìm bằng `rg SendNewWebsiteOrderEmail backend/tools`), dùng `Mail::fake`: nhiều người nhận, subject có mã đơn, body không có SĐT.
- Trên staging: `php artisan shop:mail-test <gmail>`, rồi đặt một đơn thử và đo thời gian từ lúc bấm đặt đến khi điện thoại báo.

---

## Mục 1 — Cloudflare Turnstile cho 4 form

**Backend:**

- `backend/config/turnstile.php`:
  - `secret` ← `TURNSTILE_SECRET_KEY`;
  - `enabled` = `filled(secret)`, để local không có key thì tắt;
  - `timeout` 5 giây.
- `backend/app/Services/TurnstileVerifier.php`, hàm `verify(Request $r, string $action, ?string $idempotencyKey = null): void`:
  - `Http::asForm()->timeout(5)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [secret, response => $r->input('turnstile_token'), remoteip => $r->ip(), idempotency_key])`.
  - Kiểm `success`, `action` đúng tên form, và `hostname` khớp host của `config('app.frontend_url')`.
  - Token sai: `ValidationException` field `turnstile`, thông báo "Vui lòng xác nhận bạn không phải robot rồi thử lại."
  - Cloudflare không phản hồi (timeout/5xx): **cho qua và ghi log cảnh báo**. Rate limit, trần 120 đơn vãng lai mỗi giờ và giới hạn 3 đơn chờ mỗi SĐT vẫn chặn. Nhờ vậy sự cố của Cloudflare không chặn bán hàng.
- **Điểm gọi:**
  - `PublicCheckout::create()`:
    - Gọi sau khi validate `request_key`, trước transaction.
    - Bỏ qua nếu đã có dòng `checkout_requests` cho cùng principal + key (gửi lại thì trả đơn cũ).
    - Truyền `request_key` làm `idempotency_key`, để hai POST đồng thời cùng token đều hợp lệ. Bài e2e "simultaneous checkout submissions" cần điều này.
  - `StorefrontContactController::contact()`: tương tự, dùng `request_key` và bỏ qua khi `contact_requests` đã có.
  - `CustomerAuthController::register()` và `forgot()`: gọi trước service.
  - Không gọi ở `checkout/quote` (không tạo đơn) và `login`.
- `turnstile_token` **không** nằm trong `PublicCheckout::input()`. Hàm này chỉ trả các field có rule, nên fingerprint idempotency không đổi.
- `/api/v1/health`: thêm `turnstile_config` vào chi tiết nội bộ, theo mẫu `internal_key_config`; là `error` khi môi trường production mà thiếu secret.

**Frontend:**

- `frontend/src/components/ui/turnstile.tsx` (client):
  - Chèn script `https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit` một lần bằng `document.createElement`. CSP đang dùng `'strict-dynamic'`, nên script do bundle có nonce chèn vào vẫn được phép.
  - Render widget với `sitekey` từ `NEXT_PUBLIC_TURNSTILE_SITE_KEY`, `action`, `language: 'vi'`, `appearance: 'interaction-only'`.
  - Có callback, expired-callback và hàm `reset()`.
  - Không có site key thì không render gì.
- **Gắn vào:**
  - `checkout-form.tsx`: gửi token trong POST `checkout`. Giữ token khi retry cùng `request_key`; reset widget khi thành công hoặc khi tạo key mới.
  - `content/contact-form.tsx`.
  - `account/live-auth.tsx`, chế độ `register` và `forgot`.
  - Lỗi field `turnstile` hiện cạnh nút gửi.
- `frontend/src/middleware.ts` (CSP): thêm `https://challenges.cloudflare.com` vào `script-src`, `connect-src`, và đổi `frame-src 'none'` thành `frame-src https://challenges.cloudflare.com`.

**Env và tài liệu:**

- `TURNSTILE_SECRET_KEY` vào `backend/.env.example`; `NEXT_PUBLIC_TURNSTILE_SITE_KEY` vào `.env.example` và build args của frontend trong `docker-compose.prod.yml`.
- Cập nhật `docs/security.md`, `docs/fe-be-integration.md` (field mới) và README.
- Trang chính sách nên nhắc Cloudflare xử lý địa chỉ IP.

**Kiểm chứng:**

- Smoke backend dùng `Http::fake` cho siteverify:
  - thành công;
  - `success:false`;
  - sai `action`/`hostname`;
  - timeout thì cho qua và có log;
  - gửi lại cùng key thì không gọi siteverify;
  - secret rỗng thì không kiểm.
- CI và e2e dùng key thử nghiệm công khai của Cloudflare (sitekey/secret luôn qua), để widget thật chạy trong Playwright.
- Kiểm tay: mobile và desktop, bàn phím, Console không có lỗi CSP.

---

## Mục 4 — Email xác nhận đơn và cập nhật trạng thái cho khách

**Người nhận:**

- Đơn có `user_id`: gửi email tài khoản.
- Đơn khách vãng lai: gửi `receiver_email` nếu khách có nhập.
- Không có email thì không gửi.

**Checkout:** form hiện **chưa có ô email**; backend đã nhận và lưu `receiver_email`.

- Thêm ô "Email nhận thông báo đơn hàng (không bắt buộc)" cho khách vãng lai (`type=email`, `autocomplete="email"`), validate trong `frontend/src/lib/checkout.ts` (`Receiver`, `validateReceiver`).
- Khách đã đăng nhập: ẩn ô này và dùng email tài khoản.

**Sự kiện gửi email:**

| Sự kiện | Nơi phát | Nội dung chính |
|---|---|---|
| `received` | `PublicCheckout::create()` | Mã đơn, sản phẩm, tạm tính/giảm giá, "shop sẽ liên hệ chốt phí giao", đơn chưa giữ hàng |
| `fee_settled` | `OrderService::settleShipping()` | Phí giao và tổng cuối |
| `adjusted` | `OrderService::adjust()` | Sản phẩm và tổng mới sau điều chỉnh |
| `confirmed`, `shipping`, `delivered`, `cancelled`, `returned` | `OrderStatusService::transition()` | Trạng thái mới. Thêm đơn vị giao và mã vận đơn khi `shipping`, lời mời đánh giá khi `delivered` (chỉ khách có tài khoản). Khi `cancelled` dùng câu chung, **không** gửi `cancel_reason` (ghi chú do nhân viên nhập). |

**Triển khai:**

- `backend/app/Services/CustomerOrderNotifier.php`, hàm `queue(Order $order, string $event, array $context = [])`:
  - Xác định người nhận; trả về ngay nếu không có, hoặc nếu tắt bằng `config('order-notifications.customer_emails')` (env `SHOP_CUSTOMER_ORDER_EMAILS`, mặc định bật).
  - Dispatch bằng `DB::afterCommit` với try/`report()`, giống `PublicCheckout.php` ở đoạn dispatch `SendNewWebsiteOrderEmail`.
- `backend/app/Jobs/SendCustomerOrderEmail.php`:
  - Chép khung của `SendNewWebsiteOrderEmail`: `tries 3`, `backoff [30,120]`, khóa Cache.
  - Key idempotency `customer-order-email:{order}:{event}`; với `fee_settled` và `adjusted` thêm `total` vào key.
  - Nội dung dùng `MailMessage` tiếng Việt, giống `VerifyCustomerEmail`. Chỉ nêu tên người nhận và phường/tỉnh; không có SĐT đầy đủ, `internal_note` hay giá vốn.
  - Link: khách có tài khoản dùng `FRONTEND_URL/tai-khoan/don-hang/{id}`. Khách vãng lai không có link; ghi "xem lại trên trình duyệt đã đặt trong 7 ngày hoặc liên hệ shop".
- Bổ sung `backend/lang/vi.json` cho các chuỗi mặc định của layout mail Laravel, như dòng "If you're having trouble clicking…".
- **Quota:** khoảng 7 email mỗi đơn (6 cho khách + 1 cho shop), tức gói Brevo free 300 email/ngày đủ cho khoảng 40 đơn/ngày. Ghi vào `docs/email.md` và báo giá.

**Kiểm chứng:**

- Mở rộng `tools/order-smoke.php` (đã có trong CI) với `Bus::fake`:
  - Tạo đơn website thì dispatch đúng 1 job `received` sau khi commit; rollback thì không dispatch.
  - Mỗi lần chuyển trạng thái dispatch đúng sự kiện.
  - Khách vãng lai không có email thì không gửi.
  - Chạy job hai lần thì chỉ gửi 1 email.
  - Mail có mã đơn, không có `cancel_reason` hay `internal_note`.
- e2e: cập nhật `storefront.spec.mjs` cho ô email không bắt buộc.
- Tài liệu: `docs/email.md` (bảng loại mail); `docs/orders.md` (cảnh báo nhân viên rằng mỗi lần đổi trạng thái sẽ gửi email cho khách); `docs/fe-be-integration.md`.

---

## Mục 7 — Tìm kiếm chịu lỗi gõ

**Hiện có:**

- Tìm kiếm trong `PublicCatalog::products()` (`backend/app/Services/PublicCatalog.php`) dùng một `LIKE` cho **cả cụm từ** trên `search_name` (sản phẩm, thương hiệu, biến thể) và `search_sku`, đã qua `lower(unaccent)`.
- Có index GIN `gin_trgm_ops`, tạo trong `2026_10_13_000400_index_normalized_search.php`.
- Kết quả tìm kiếm không được cache.

**Backend:**

1. **Tìm theo từng từ:** tách từ khóa thành các từ (tối đa 6). Mỗi từ phải `LIKE` khớp ít nhất một trong các field: tên sản phẩm, tên thương hiệu, tên biến thể, SKU. Nhờ vậy "son đỏ" tìm ra "Son kem lì màu đỏ".
2. **Chịu lỗi gõ (chỉ chạy khi bước 1 ra 0 kết quả và từ khóa ≥ 3 ký tự):**
   - Truy vấn thứ hai, bọc trong một `DB::transaction` nhỏ.
   - Gọi `SELECT set_config('pg_trgm.word_similarity_threshold','0.45',true)`, rồi lọc bằng `lower(unaccent(?)) <% search_name`; toán tử này dùng được index GIN có sẵn.
   - Sắp theo `greatest(word_similarity(...))` giảm dần trên các field.
3. **Hợp đồng API:** thêm `meta.match` (`exact` | `fuzzy`) và `meta.suggestion` (tên sản phẩm hoặc thương hiệu khớp nhất khi `fuzzy`). Cập nhật `frontend/src/types/catalog.ts` và `docs/fe-be-integration.md`.

**Frontend:**

- `header.tsx`: chuyển ô tìm thành combobox chuẩn.
  - Role và thuộc tính: `role="combobox"`, `aria-expanded`, `aria-controls`, `listbox`/`option`, `aria-activedescendant`.
  - Bàn phím: ↑, ↓, Enter, Escape.
  - Chỉ gọi API khi đủ 2 ký tự; giữ debounce 250 ms và `AbortController` hiện có.
  - Gợi ý thêm danh mục khớp, lọc phía client từ dữ liệu navigation đã tải.
  - Khi `fuzzy`, hiện dòng "Có phải bạn muốn tìm: …".
- `catalog-page.tsx` (`/search`): khi `fuzzy` hiện "Không có kết quả chính xác cho '…'. Đang hiển thị kết quả gần đúng."

**Kiểm chứng:**

- Smoke backend với fixture:
  - gõ sai như "serun" vẫn ra "Serum";
  - tìm theo từng từ;
  - escape `%` và `_`;
  - từ khóa ngắn không chạy bước chịu lỗi.
- Cập nhật `frontend/tools/check-catalog.mjs` và `e2e/catalog-search.spec.mjs`: thêm case gõ sai trên fixture `seed-storefront-ci.php`, case điều hướng bàn phím, và axe.
- Hiệu năng: chạy `EXPLAIN ANALYZE` để xác nhận truy vấn dùng index; chạy `tools/performance-profile.php` trên stack cô lập với dữ liệu 10.000 sản phẩm theo `docs/performance.md`. Mục tiêu p95 dưới 150 ms cho gợi ý.

---

## Mục 8 — "Sản phẩm thường mua cùng"

**Dữ liệu:**

- Lấy các cặp sản phẩm cùng xuất hiện trong `order_items` của đơn ở trạng thái `confirmed`, `packing`, `shipping` hoặc `delivered`, trong 365 ngày gần nhất.
- **Ngưỡng riêng tư:** chỉ giữ cặp có ít nhất 3 đơn khác nhau và ít nhất 2 SĐT người nhận khác nhau, để không lộ giỏ hàng của một khách. Cấu hình bằng `shop.bought_together_min_orders`.

**Schema:** migration mới `product_recommendations`:

- `product_id`, `related_product_id`: uuid, FK tới `products`, xóa CASCADE;
- `score` integer, `computed_at` timestamptz;
- PK (`product_id`, `related_product_id`), CHECK hai id khác nhau.

Cập nhật `docs/database-complete.md`.

**Tính toán:**

- Lệnh `catalog:refresh-bought-together` trong `backend/routes/console.php`, lên lịch 03:00 giờ Việt Nam với `withoutOverlapping()`, chạy sau `storefront:cleanup` lúc 02:00.
- Một câu SQL `INSERT … SELECT` có `GROUP BY` và `HAVING`, giữ tối đa 8 sản phẩm cho mỗi sản phẩm bằng window function. Xóa rồi ghi lại trong cùng một transaction.
- Sau đó gọi `PublicContentCache::invalidate('catalog')`, vì SQL thô không kích hoạt observer.

**API:** `GET /api/v1/products/{slug}/bought-together`:

- Nhóm `throttle:catalog`; cache qua `PublicContentCache::remember('catalog', …)` giống endpoint reviews.
- Lọc sản phẩm qua `PublicCatalog::available()`, định dạng bằng `load(…, false)` và `product(…, false)`.
- Trả tối đa 4 sản phẩm.

**Frontend:**

- `frontend/src/components/features/products/bought-together.tsx` là server component theo mẫu `related-products.tsx` (Suspense, skeleton, lỗi thì ẩn section).
- Đặt trên trang `products/[slug]/page.tsx` trước "Sản phẩm liên quan"; tiêu đề "Thường được mua cùng".
- Hàm `getBoughtTogether(slug)` trong `frontend/src/services/homepage.ts`.
- Chưa đủ dữ liệu thì ẩn section; "Sản phẩm liên quan" theo danh mục vẫn hiện.

**Kiểm chứng:**

- Smoke có fixture đơn ở nhiều trạng thái:
  - đúng ngưỡng 3 đơn và 2 SĐT;
  - sản phẩm ngừng bán không xuất hiện;
  - chạy lại thì kết quả không đổi;
  - cache được làm mới.
- Chạy trên stack cô lập; muốn thêm vào CI thì cần duyệt riêng.
- Tài liệu: `docs/catalog.md` mô tả cách tính và ngưỡng.

---

## Mục 6 — Đăng nhập bằng Google (Facebook làm đợt sau)

**Cần duyệt:** package `laravel/socialite`, theo quy tắc không tự thêm package của `AGENTS.md`.

**Chuẩn bị Google Cloud:**

- OAuth consent screen loại External, scope `openid email profile` (không nhạy cảm).
- Tạo client ID/secret, redirect URI `https://api.<domain>/api/v1/customer/oauth/google/callback`.
- Env: `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`.

**Route** trong `backend/routes/api.php`, nhóm `v1`:

- `GET customer/oauth/{provider}/redirect` và `GET customer/oauth/{provider}/callback`, với `provider` giới hạn trong danh sách bật (`google`).
- **Session:** callback đi từ `accounts.google.com`, nên Sanctum không coi là request stateful và không khởi tạo session.
  - Hai route này phải gắn thẳng `EncryptCookies`, `AddQueuedCookiesToResponse`, `StartSession`.
  - Tên cookie phiên khách vẫn được `IsolateStorefrontSession` tách riêng, vì path là `api/*`.
  - Không gắn `RequireStorefrontSession`.
  - Chống CSRF bằng tham số `state` của Socialite. Cookie `SameSite=lax` vẫn được gửi khi Google chuyển hướng về bằng GET.
- Limiter mới `customer-oauth`: 20 request/phút mỗi IP, dùng hàm `$client` trong `AppServiceProvider`.

**`backend/app/Services/SocialLoginService.php`** (callback):

1. `Socialite::driver('google')->enablePKCE()->user()`. Người dùng từ chối hoặc state sai: chuyển về `FRONTEND_URL/tai-khoan/dang-nhap?oauth=error`.
2. Bắt buộc có email và `email_verified = true`.
3. Trong transaction, lấy advisory lock theo `provider_id` và email:
   - Đã có `user_oauth_accounts` → đăng nhập user tương ứng.
   - Email trùng tài khoản **admin hoặc staff**, hoặc khách bị khóa → từ chối (`?oauth=blocked`).
   - Email trùng khách đang hoạt động → liên kết tài khoản và đặt `email_verified_at` nếu đang trống.
   - Email chưa có → tạo khách mới: mật khẩu ngẫu nhiên đã hash, `email_verified_at = now()`, rồi ghi `user_oauth_accounts`.
   - Không lưu access token của Google.
4. `Auth::guard('web')->login()` → `StorefrontSession::merge()` → regenerate session, theo đúng thứ tự trong `CustomerAccountService::login()`. Ghi audit qua `AuditService`.
5. Chuyển về frontend theo `from` đã lưu trong session lúc redirect. Chỉ chấp nhận `checkout`, các mục tài khoản và `/tai-khoan/don-hang/{uuid}`, cùng danh sách cho phép như `frontend/src/lib/account-navigation.ts`.

- Bắt đầu đăng nhập khi đang có phiên khách: trả 409, giống `LoginCustomerRequest`.
- Tài khoản chỉ đăng nhập bằng Google: tạo mật khẩu qua luồng Quên mật khẩu hiện có.
  - `customer/me` trả thêm `oauth_providers`.
  - Form đổi mật khẩu hiện gợi ý đó cho các tài khoản này.

**Frontend:**

- `live-auth.tsx`, chế độ `login` và `register`: nút "Tiếp tục với Google" là `<a>` điều hướng tới `${NEXT_PUBLIC_API_URL}/customer/oauth/google/redirect?from=…`.
  - Chỉ hiện khi `NEXT_PUBLIC_GOOGLE_LOGIN=1`.
  - Theo hướng dẫn thương hiệu của Google.
  - Đọc `?oauth=error|blocked` để hiện thông báo.
- Không cần sửa CSP (chỉ là điều hướng trang).

**Facebook (đợt sau):**

- Dùng lại service với provider `facebook`. Cần Meta App, xác minh doanh nghiệp và App Review cho quyền `email`.
- **Không** tự liên kết tài khoản có sẵn theo email. Khách đăng nhập bằng mật khẩu rồi liên kết trong trang tài khoản, vì vậy cần thêm luồng "Liên kết tài khoản".
- Facebook không trả email: báo lỗi rõ ràng.

**Kiểm chứng:**

- Smoke mock `Socialite::driver()` bằng Mockery, mỗi case một kỳ vọng:
  - email chưa có → tạo khách mới đã xác minh;
  - email trùng khách → liên kết;
  - email của admin/staff → bị từ chối;
  - khách bị khóa → bị từ chối;
  - `email_verified = false` → bị từ chối;
  - đăng nhập lại → dùng dòng OAuth đã có;
  - giỏ vãng lai được gộp; session được regenerate;
  - `from` ngoài danh sách cho phép → bị bỏ qua.
- Staging: thử bằng tài khoản Google thật ở chế độ "Testing" của consent screen.
- Tài liệu: `docs/fe-be-integration.md` (route và chính sách liên kết), `docs/security.md`, README (env), `docs/database-complete.md` (`user_oauth_accounts` đã được dùng).

---

## Mục 3 — Bật HSTS (khi deploy, bước G2)

**Điều kiện trước:**

- Đã có domain và chứng chỉ Let's Encrypt.
- `certbot renew --dry-run` chạy đạt.
- Cả host shop và host api đều chạy HTTPS; chuyển hướng 308 từ HTTP đã có trong `docker/nginx/vps.conf.example`.

**Thay đổi:**

- Bỏ comment `add_header Strict-Transport-Security "max-age=300" always;` ở cả hai server block trong `vps.conf.example`.
- Tăng dần: 300 → 86400 (sau khoảng 1 tuần ổn định) → 31536000.
- Chỉ thêm `includeSubDomains` khi mọi subdomain đều đã HTTPS; chưa đăng ký preload.
- Nếu bật proxy Cloudflare (đám mây cam), chỉ đặt HSTS ở **một** nơi: nginx hoặc Cloudflare Edge Certificates.

**Kiểm chứng:**

- `curl -sI https://shop.<domain>` và `https://api.<domain>` có header `Strict-Transport-Security`; truy cập HTTP bị chuyển 308.
- Cookie vẫn có cờ `Secure`.

**Quay lại:** đặt `max-age=0`. Trình duyệt đã nhận header vẫn giữ tới khi hết hạn, vì vậy phải tăng max-age từng bước.

**Tài liệu:** `docs/security.md` và checklist G2 trong `docs/ke-hoach-audit-truoc-deploy.md`.

---

## Mục 2 — Theo dõi lỗi và báo động (hoãn)

Chỉ ghi lại để làm sau:

- **Uptime ngoài:** UptimeRobot hoặc Healthchecks.io gọi `/api/v1/health` (endpoint đã trả 503 khi DB hoặc Redis lỗi) và trang chủ.
- **Heartbeat:** scheduler gửi tín hiệu định kỳ để phát hiện Horizon hoặc scheduler dừng.
- **Lỗi job:** báo khi job thất bại qua `Queue::failing`.
- **Ghi lỗi tập trung:** Sentry nếu được duyệt package.

Vì mục 5 phụ thuộc Horizon, mục này nên làm trước khi mở bán thật.

---

## Kiểm chứng chung cho mỗi PR

- Chạy `npm run lint`, `npx tsc --noEmit`, `node tools/check-api-client.mjs` và `node tools/check-catalog.mjs` trong container frontend; `php -l` các file PHP đã sửa.
- Smoke backend và Playwright chạy trong workflow `.github/workflows/security.yml` trên DB `mya_ci`. Smoke không có trong CI thì chạy trên stack cô lập; **không** chạy trên DB local `mya`.
- Mục có giao diện: kiểm desktop 1280 px và mobile 390 px, bàn phím, Console và Network.
- Mục có email: kiểm bằng `MAIL_MAILER=log` ở local, rồi bằng Brevo/Gmail thật trên staging.
- Đọc diff, chạy `git diff --check`, cập nhật tài liệu tương ứng, và mô tả PR ghi rõ phần đã kiểm và phần chưa kiểm.

## Env mới (tổng hợp)

| Biến | Nơi đặt | Mục |
|---|---|---|
| `SHOP_NEW_ORDER_EMAIL` (danh sách) | backend | 5 |
| `TURNSTILE_SECRET_KEY` | backend | 1 |
| `NEXT_PUBLIC_TURNSTILE_SITE_KEY` | gốc, build frontend | 1 |
| `SHOP_CUSTOMER_ORDER_EMAILS` | backend | 4 |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` | backend | 6 |
| `NEXT_PUBLIC_GOOGLE_LOGIN` | gốc, build frontend | 6 |
