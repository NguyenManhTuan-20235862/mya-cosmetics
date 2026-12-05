# Coupon, đánh giá và tư vấn — giai đoạn 4

Cập nhật hướng dẫn 14/10/2026. Coupon bật, điểm/thưởng review tắt. Customer đặt đơn, gửi review và form tư vấn qua API website; admin/staff xử lý theo quyền. Cấu trúc hiện hành: [database](database-complete.md); không coi số liệu giai đoạn 4 là tổng DB mới.

| Trang | URL | Quyền |
|---|---|---|
| Coupon | http://localhost:8080/admin/coupons | Admin tạo/sửa/ngừng |
| Lượt coupon | http://localhost:8080/admin/coupon-usages | Admin, chỉ đọc |
| Đánh giá | http://localhost:8080/admin/reviews | Staff/admin duyệt/ẩn/phản hồi |
| Tư vấn | http://localhost:8080/admin/contact-messages | Staff nhận/xử lý của mình; admin toàn bộ |

## Coupon trong đơn

1. Admin tạo mã ở Coupon: phần trăm (tối đa 100, 2 số lẻ) hoặc VND cố định nguyên, ngưỡng đơn/trần giảm, ngày bắt đầu/kết thúc tùy chọn, hạn mức tổng và từng tài khoản. Mã không phân biệt hoa thường, được chuẩn hóa chữ hoa; không nhập used_count.
2. Tạo đơn nội bộ, chọn **tài khoản customer hoạt động** rồi nhập mã. Guest không dùng coupon/điểm; staff nhập được mã vào đơn nhưng không quản lý cấu hình coupon. Không tự tạo tài khoản từ số điện thoại người nhận.
3. Đơn Mới chỉ kiểm điều kiện và tính giảm, **không giữ lượt hoặc trừ kho**. Không cộng giảm tay với coupon. Tiền giảm tính bằng số nguyên/basis points, làm tròn xuống VND, áp trần và không vượt tiền hàng.
4. Xác nhận khóa đơn → khóa coupon → kiểm lại khách/lượt/thời gian/ngưỡng/số giảm → usage/counter/kho/history/audit cùng transaction. Hết lượt, giảm thay đổi hoặc thiếu hàng thì rollback toàn bộ; đơn vẫn Mới, không tiêu lượt dở dang.
5. Mã không còn hợp lệ: staff hủy đơn Mới rồi tạo lại, hoặc admin dùng Điều chỉnh đơn mới để bỏ/đổi mã, xem tổng trước khi lưu. Giá SKU cũ vẫn snapshot; không tự đổi tổng đơn khi xác nhận.
6. Hủy Mới không hoàn lượt vì chưa tiêu. Hủy/hoàn **sau xác nhận giữ usage/used_count**, kể cả kho được hoàn. Mã đã có usage khóa điều kiện giá và hạn mức từng khách; chỉ ngừng hoặc tăng hạn mức tổng, không giảm/đặt lại counter/xóa usage.

Nếu tạm tắt cờ coupon để ngừng áp mới, đơn cũ có coupon vẫn đi qua kiểm/consume khi xác nhận; không tự bỏ coupon hoặc giảm đã báo. Khi điều chỉnh, thiếu field coupon không tự xóa lựa chọn cũ; bỏ mã cần thao tác rõ ràng. Điểm vẫn bị từ chối ở server.

Khi khách đặt trên website, mã giảm giá chỉ dùng được với tài khoản đã xác minh email (`SHOP_COUPONS_REQUIRE_VERIFIED_EMAIL`, mặc định bật); đơn nhân viên tạo trong admin không bị ảnh hưởng. Xem [Email](email.md).

### Bộ mã dùng thử local — 20/11/2026

Đã thêm riêng qua `CouponService::save`, có nhật ký quản trị; không nằm trong `DatabaseSeeder` và không tự xuất hiện khi checkout nhánh hoặc deploy mã nguồn. Đây là dữ liệu local dùng thử, không phải chính sách khuyến mãi production.

| Mã | Mức giảm | Tiền hàng tối thiểu | Giảm tối đa | Tổng lượt | Tình huống |
|---|---|---|---|---|---|
| `MYA10` | 10% | 200.000 ₫ | 50.000 ₫ | 100 | Hợp lệ, kiểm tra trần giảm |
| `MYA30K` | 30.000 ₫ | 300.000 ₫ | 30.000 ₫ | 100 | Hợp lệ, giảm cố định |
| `MYA15` | 15% | 500.000 ₫ | 100.000 ₫ | 10 | Hợp lệ, giới hạn tổng lượt |
| `MYA20K` | 20.000 ₫ | 200.000 ₫ | 20.000 ₫ | 20 | Hết hạn |
| `MYA50K` | 50.000 ₫ | 500.000 ₫ | 50.000 ₫ | 20 | Chưa bắt đầu |
| `MYA05` | 5% | 200.000 ₫ | 30.000 ₫ | 20 | Tạm ngừng (`is_active=false`) |

- Mỗi tài khoản dùng mỗi mã tối đa **1 lần**; cả sáu mã bắt đầu với `used_count=0`, không tạo lịch sử sử dụng giả.
- Theo giờ Việt Nam (`Asia/Ho_Chi_Minh`), ba mã hợp lệ chạy từ **00:00 ngày 20/11/2026 đến 23:59:59 ngày 19/01/2027**. `MYA20K` chạy từ 21/09/2026 đến hết 19/11/2026; `MYA50K` bắt đầu 27/11/2026 và kết thúc cùng ngày với ba mã hợp lệ. `MYA05` có cùng khoảng ngày với ba mã hợp lệ nhưng bị tắt.
- Khi tạo qua CLI, chuyển thời gian Việt Nam sang UTC trước khi truyền cho service, phù hợp timezone của ứng dụng/DB. Admin hiển thị giờ Việt Nam.
- Kiểm tra mẫu: `MYA10` với tiền hàng 200.000 ₫ giảm 20.000 ₫, với 1.000.000 ₫ giảm tối đa 50.000 ₫; `MYA30K` với 300.000 ₫ giảm 30.000 ₫; `MYA15` với 500.000 ₫ giảm 75.000 ₫ và với 1.000.000 ₫ giảm tối đa 100.000 ₫. Nhập thấp hơn ngưỡng, mã sai, hết hạn, chưa bắt đầu hoặc tạm ngừng đều bị từ chối.
- Bộ mã không có điều kiện đơn đầu tiên, thương hiệu hoặc danh mục riêng. Khách vãng lai không được áp mã; khách trên website cần xác minh email như quy tắc phía trên. Các lần quote không tiêu lượt; muốn kiểm tra giới hạn dùng lại phải xác nhận đơn qua đúng luồng.
- Lần kiểm ngày 20/11/2026 dùng tài khoản kiểm tra tạm trong savepoint rồi rollback, không gửi email hay lưu tài khoản đó. Không tạo đơn, không thay đổi giá hoặc tồn kho. Chưa nghiệm thu nhập mã qua trình duyệt; không coi kiểm service là kiểm end-to-end checkout.

## Đánh giá

Staff/admin xem nội dung, ảnh raster private, số sao và chứng cứ đơn/SKU. Chỉ sửa hiển thị/ẩn và phản hồi shop; không đổi rating/content/owner/đơn thay khách, không tạo/xóa đánh giá giả. Có bulk duyệt, mỗi review qua transaction riêng. Danh sách không có email/SĐT khách.

**Phản hồi trên website (18/10/2026):** `GET /api/v1/products/{slug}/reviews` trả thêm `admin_reply: string | null` trong từng đánh giá đã duyệt. Đánh giá đang chờ hoặc bị ẩn không công khai cả nội dung lẫn phản hồi; DTO không thêm tên thật, email, ID khách/đơn hoặc đường dẫn ảnh private. Dữ liệu và metadata phân trang giữ nguyên.

Trang sản phẩm hiển thị phản hồi có nội dung dưới nhãn **Phản hồi từ shop**, trong cùng đánh giá của khách. Phản hồi rỗng/chỉ có khoảng trắng không tạo khối trống. Nội dung là văn bản được escape, giữ xuống dòng và tự ngắt chuỗi dài trên mobile. Sau khi lưu duyệt/ẩn/phản hồi, cache công khai được vô hiệu hóa sau commit theo observer hiện có; khách tải lại trang để xem thay đổi.

DB trigger hiện có yêu cầu review mới thuộc đúng buyer/product/order_item và đơn delivered. Admin resource không mở form tạo review. Đơn returned vẫn giữ review để kiểm duyệt, không tự xóa. View product_review_stats tính rating_count/rating_avg từ review đã duyệt, không đếm lặp do tách lô. Catalog đã hiển thị hai giá trị này; không có điểm thưởng review.

Endpoint ảnh theo review/index yêu cầu staff/admin hoạt động, đọc key `reviews/` từ disk `private_reviews`, chỉ trả MIME ảnh raster, response private/no-store. Không tìm lại ảnh trong bucket công khai nếu object bị thiếu. Không phát URL nội bộ MinIO hoặc credentials. Cột **Ảnh** trong danh sách cho biết số ảnh khách đính kèm; xem ảnh trong form **Duyệt / phản hồi** trước khi bật hiển thị. Export hàng loạt/báo cáo để giai đoạn 5.

**Ảnh trong đánh giá của khách (18/11/2026):** khách đính tối đa 3 ảnh JPG/PNG/WebP, mỗi ảnh tối đa 5 MB. Ảnh được giải mã và mã hóa lại (tối đa 2000 px) rồi lưu vào bucket riêng `private_reviews` dưới key `reviews/{uuid}.{jpg|png|webp}`; DB chỉ giữ key trong `reviews.image_paths`. Ảnh chỉ được xem công khai khi đánh giá **đã duyệt**, qua `GET /api/v1/products/{slug}/reviews/{id}/images/{index}` (`Cache-Control: public, max-age=3600`, không phiên/cookie, giới hạn 300 yêu cầu/phút mỗi client). Đánh giá chờ duyệt hoặc đã ẩn, sản phẩm ngừng bán, index sai hoặc key không có đều trả 404; ảnh đã được trình duyệt/CDN lưu có thể còn hiển thị tới 1 giờ sau khi ẩn. `GET /api/v1/products/{slug}/reviews` trả thêm `images`: danh sách đường dẫn tương đối so với `/api/v1/`, không lộ key lưu trữ. Nếu lưu đánh giá thất bại, các ảnh vừa tải lên được xóa; ảnh mồ côi do tiến trình bị dừng giữa chừng không tự dọn.

**Viết đánh giá trên trang sản phẩm:** nút **Viết đánh giá** ở phần thông tin và ở mục Đánh giá. Khách chưa đăng nhập được đưa tới đăng nhập rồi quay lại đúng sản phẩm. `GET /api/v1/customer/products/{product}/reviewable-orders` trả các đơn **đã giao** của chính khách có sản phẩm này và chưa có đánh giá (tối đa 20), kèm `meta.purchased` để giao diện phân biệt "chưa mua/chưa nhận hàng" với "đã đánh giá hết". Gửi đánh giá dùng `POST customer/orders/{id}/reviews` dạng multipart (`product_id`, `rating`, `content`, `images[]`), giới hạn 10 lần/phút mỗi tài khoản; server kiểm lại đơn đã giao, sản phẩm thuộc đơn và một đánh giá cho mỗi sản phẩm/đơn trước khi lưu. Trình duyệt thu nhỏ ảnh lớn (cạnh dài 1600 px, JPEG) trước khi tải để ảnh chụp từ điện thoại không vượt giới hạn 5 MB.

**Danh sách đánh giá trên trang sản phẩm:** hiển thị khoảng 3–4 đánh giá, cuộn trong khung và tải thêm khi cuộn gần cuối. Rê chuột hoặc focus vào một đánh giá thì ảnh của nó hiện ở cột trái dưới tiêu đề (ẩn trên điện thoại); bấm vào đánh giá hoặc **Xem chi tiết** để đọc đầy đủ kèm ảnh lớn. CSP của website thêm origin API vào `img-src` để tải ảnh này.

**Điểm sao (18/11/2026):** chỉ tính đánh giá đã duyệt (cùng nguồn với `product_review_stats`). Quy tắc hiển thị nằm ở `frontend/src/lib/rating.ts`: chưa có đánh giá thì không hiện dòng sao; có 1–2 đánh giá chỉ ghi **Mới có N đánh giá**, không hiện điểm; từ **3 đánh giá** trở lên hiện sao và điểm trung bình một chữ số thập phân, dấu phẩy (ví dụ `★★★★☆ 4,2 (18)`). Quy tắc này áp dụng ở thẻ sản phẩm (trang chủ, danh mục, tìm kiếm), dòng điểm ở trang chi tiết và khối tổng hợp. Khối tổng hợp ở cột trái mục Đánh giá gồm điểm lớn, hàng sao và 5 thanh phân bố 5★ → 1★ kèm số lượng; dữ liệu lấy từ `meta.summary` của `GET /api/v1/products/{slug}/reviews` (`count`, `average`, `distribution` theo sao). Duyệt hoặc ẩn đánh giá làm điểm đổi theo sau tối đa 30 giây do cache công khai.

### Bốn đánh giá dùng thử local — 20/11/2026

Theo yêu cầu riêng của chủ dự án, đã tạo dữ liệu qua form khách hàng trên website local. Đây là nội dung thử giao diện, có nhãn **[Dùng thử giao diện]**, không phải nhận xét sử dụng thực tế. Không có seeder/script tự nạp lại trong repository; merge tài liệu không tạo tài khoản, đơn, đánh giá hoặc ảnh ở môi trường khác.

| Sản phẩm | Khách mẫu | Điểm | Trạng thái cuối | Ảnh | Phản hồi shop |
|---|---|---|---|---|---|
| CLIO Kill Cover Mesh Glow Essential Cushion Foundation | Minh Anh, đơn đã giao từ đợt trước | 5 sao | Đã duyệt | 2 | Có |
| Cùng sản phẩm cushion CLIO | Minh Anh, đơn bổ sung | 4 sao | Đã duyệt | 1 | Không |
| Cùng sản phẩm cushion CLIO | Hoàng Nam, đơn bổ sung | 4 sao | Đã duyệt | 0 | Không |
| innisfree Silky Powder Blush | Minh Anh, đơn đã giao từ đợt trước | 4 sao | Chờ duyệt | 1 | Không |

- Hai đơn bổ sung được tạo qua checkout thật tại localhost, mỗi đơn một SKU `MYA-0016`, giá 549.000 ₫, không coupon. Đơn `MYA-EB4FE72927B9CAC0145807EF` của Minh Anh có phí mẫu 20.000 ₫, tổng 569.000 ₫; đơn `MYA-5A6D5442F3D832C6030E927D` của Hoàng Nam có phí mẫu 30.000 ₫, tổng 579.000 ₫. Sau đó chốt phí và chuyển đủ các bước đến Đã giao qua `OrderService`/`OrderStatusService` với actor admin; không sửa trực tiếp trạng thái hoặc tồn. Không gửi email hay giao hàng thực tế.
- Các đánh giá gửi qua form multipart đều bắt đầu chờ duyệt. Ba đánh giá cushion được duyệt bằng `ReviewService::moderate`, có audit; tác giả, nội dung, điểm, đơn và sản phẩm không bị đổi khi duyệt. Phản hồi shop là nội dung dùng thử, không thay nhận xét của khách.
- Theo quy tắc một đánh giá cho mỗi sản phẩm/đơn, ba đánh giá cushion thuộc ba đơn đã giao của **hai** tài khoản. Điểm 5/4/4 cho trung bình **4,33**, giao diện hiển thị **4,3/5**, phân bố 5 sao: 1 và 4 sao: 2. Đánh giá phấn má chờ duyệt không được tính vào điểm hay trả trong danh sách công khai.
- Bốn ảnh JPEG lấy từ thư viện tương ứng của hai sản phẩm, đã kiểm tra hình và ghi nguồn/hash vào manifest. Nội dung đánh giá có ảnh ghi rõ đây là ảnh minh họa từ thư viện, không phải ảnh do khách sử dụng sản phẩm chụp. Upload qua pipeline hiện có tạo **bốn object mới trong bucket private**; ảnh thư viện gốc giữ nguyên. Ba ảnh thuộc review đã duyệt phục vụ qua API công khai, ảnh chờ duyệt vẫn bị chặn. Không mở quyền anonymous cho bucket.
- Sau đợt này DB local có **9 đơn**, **3 đơn đã giao**, **4 đánh giá** (3 duyệt/1 chờ), **1 phản hồi**, tồn **469** (giảm 2 so với 471), **4 lượt coupon** giữ nguyên, hai khách/bốn địa chỉ và giỏ khách trống. Các đơn đã có trước đợt này giữ nguyên; không phát điểm thưởng.
- Manifest ID bản ghi, nguồn ảnh và kết quả kiểm được giữ ngoài Git tại storage đang mount `backend/storage/app/review-demo-20261120/` và `.local-backups/review-demo-20261120/`. Hoàn tác tài liệu không hoàn tác dữ liệu; việc dọn/khôi phục đơn, tồn, review và object ảnh cần phương án được duyệt riêng, không reset DB hoặc xóa tài nguyên theo prefix chung.

Kiểm chứng local ngày 20/11/2026:

- Hai đơn tạo qua UI đạt **14/14** phép kiểm; xử lý giao qua service và đối chiếu bất biến đạt **30/30**. Gửi bốn đánh giá qua UI, xem preview và thông báo chờ duyệt đạt **26/26**; duyệt/đối chiếu nội dung, điểm, audit và dữ liệu cũ đạt **37/37**.
- Trước duyệt, hai danh sách công khai đều rỗng; bốn ảnh pending trả 404 qua API và bốn object trực tiếp trả 403 (**10/10** phép kiểm). Sau duyệt, API trả đúng ba review, một phản hồi, điểm/phân bố đúng, ba ảnh trả 200 với JPEG hợp lệ; review/ảnh pending vẫn ẩn, DTO không trả user/order/email/đường dẫn storage và object trực tiếp vẫn 403 (**25/25**).
- Chrome ở 1440 × 900 và 390 × 844 đạt **35/35** phép kiểm: điểm/số review trên trang và thẻ sản phẩm, phân bố, phản hồi, preview desktop, dialog ảnh, đổi ảnh, Tab/Escape và khôi phục focus, không tràn ngang; pending không hiện. Không có `pageerror`, 429 hoặc 5xx trong lượt UI này.
- Năm yêu cầu không hợp lệ bị từ chối: hai đánh giá trùng 422, hai yêu cầu đánh giá đơn khách khác 404 và một đơn chưa giao 422. Các phản hồi đều có `X-Request-ID`; kiểm thêm danh sách đủ điều kiện sau khi đã gửi đạt tổng **13/13**. Năm yêu cầu này không kèm ảnh, không tạo review/object mới; chưa kiểm rollback ảnh khi upload hoặc lưu DB lỗi trong đợt này.
- Audit DB đạt **14/14** nhóm. Không chạy lại lint/type/build/CI vì chỉ thay đổi dữ liệu local và tài liệu, không có migration hoặc mã ứng dụng mới. Chưa kiểm browser admin khi duyệt/phản hồi (đã dùng service quản trị), Safari iOS, tải đồng thời, email hoặc việc duyệt/ẩn lại ảnh sau khi trình duyệt/CDN đã cache.

## Tư vấn

- Tab **Chưa phân công / Của tôi / Chưa xử lý / Đã xong**. Staff chỉ thấy yêu cầu Mới chưa phân công hoặc yêu cầu mình phụ trách; người khác không nằm trong query. Danh sách che SĐT/email, không trả message/internal_note hoặc số liên hệ đầy đủ trong projection staff.
- Bấm **Nhận tư vấn** để nhận một yêu cầu mới; row lock đảm bảo chỉ một người nhận. Sau nhận thành Đang xử lý, phụ trách là actor phía server.
- Mở Sửa của yêu cầu mình: liên hệ/nội dung đầy đủ, tự ghi audit lần mở; không hỏi lý do/TTL, hydrate không log lặp. Tên/liên hệ/nội dung khách gửi chỉ đọc.
- Staff xử lý sang Đã giải quyết/Đã đóng và ghi chú của mình; không đổi phụ trách hoặc mở lại. Admin phân công/reassign/mở lại/xử lý toàn bộ; người được chọn mới phải staff/admin hoạt động. Đang xử lý cần phụ trách.
- Service kiểm expectedStatus + expectedAssignee, khóa record, ghi status/note/assignee/audit cùng transaction. Thay người/trạng thái trong lúc form mở thì từ chối lưu. Hoàn tất đặt handled_at; mở lại xóa mốc. Staff cũ mất quyền mở chi tiết sau reassign.
- Audit không ghi raw nội dung liên hệ/ghi chú. Không xóa/bulk phân công tùy ý. Chưa có form tư vấn public Next.js; không tạo yêu cầu giả từ admin.

## Kiểm chứng

**Kiểm tra phản hồi shop ngày 18/10/2026:** mã cũ tái hiện thiếu phản hồi ở cả API và component. Sau sửa, PHP syntax, `tools/storefront-smoke.php`, `tools/promotions-smoke.php`, `frontend/tools/check-api-client.mjs`, ESLint và TypeScript đều đạt. Đã thử phản hồi null/trống/xuống dòng/chứa HTML, cập nhật/ẩn đánh giá, DTO chỉ chứa field công khai, phân trang và lỗi/thử lại. Kiểm tra riêng bằng dữ liệu đã commit xác nhận approve/reply/edit/hide làm mới cache; đọc cache nóng không truy vấn DB.

Browser đã xác minh dữ liệu API thật hiển thị trên trang sản phẩm, bố cục desktop và mobile 375 px không tràn ngang khi phản hồi dài, phân trang bằng bàn phím; console không có lỗi/cảnh báo. Tất cả dùng container, PostgreSQL và Redis tạm riêng, không ghi DB/Redis/MinIO của shop. Môi trường và fixtures tạm đã dọn sau kiểm tra. Không chạy production build/CI trong lần này. Các kết quả và lệnh giai đoạn 4 phía dưới là thông tin lịch sử/hướng dẫn, không phải toàn bộ đã chạy lại ngày 18/10.

```powershell
docker compose exec php php tools/promotions-smoke.php
docker compose exec php php tools/admin-smoke.php
docker compose exec php php tools/foundation-smoke.php
docker compose exec php php tools/order-smoke.php
docker compose exec php php tools/database-audit.php
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/verify-database.ps1 -CouponOnly
```

Smoke Livewire và services: coupon create/order, precision/CITEXT, guest/staff policy, quota global/từng khách, new chưa tiêu, thiếu hàng rollback usage/counter, thay quote chặn xác nhận, hủy giữ lượt, giữ coupon cũ khi flag tắt; review bất biến/duyệt/ẩn/returned/rating view; tư vấn scope/nhận/xử lý/reassign/PII audit. Fixtures SQL rollback. Kiểm tra lượt coupon cuối dùng DB tạm: hai process thật cùng chờ lock, chỉ một thành công; audit 14 nhóm đều 0, DB tạm tự xóa. Build PHP production và các resource cũ đã PASS, chưa deploy VPS.
