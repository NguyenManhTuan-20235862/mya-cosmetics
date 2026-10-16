# Plan thiết kế trang chủ Mya Cosmetics

> **Tài liệu lịch sử — không dùng làm hướng dẫn hiện hành.** Nội dung và kết quả kiểm tra bên dưới thuộc mốc triển khai ghi trong tài liệu, không xác nhận trạng thái hiện tại. Xem [mục lục hiện hành](../README.md), [tích hợp FE–BE](../fe-be-integration.md) và [hướng dẫn quản trị](../admin-usability.md).

Ngày lập: 13/10/2026. Trạng thái: đã triển khai sau khi người dùng duyệt. Xem kết quả và kiểm tra tại [homepage.md](homepage.md).

## 1. Mục tiêu và các quyết định đã chốt

- Thương hiệu website: **Mya Cosmetics**, theo tên dự án hiện có.
- Ngành hàng giai đoạn đầu: **mỹ phẩm trang điểm**, phân khúc **tầm trung**.
- Phong cách: trẻ trung, nữ tính, hiện đại; hình ảnh rõ và thông tin giá dễ đọc.
- Phạm vi lần này: **trang chủ `/` và các thành phần dùng chung cần thiết** trên Next.js.
- Website hoàn chỉnh sau này có giỏ hàng, nhập địa chỉ và đặt đơn thật vào hệ thống quản trị. Không có phương thức thanh toán; không tích hợp Zalo; điểm thưởng tiếp tục hoãn.
- Trang chủ phải giúp khách nhận biết ngành hàng, tìm nhóm sản phẩm phù hợp và xem thông tin sản phẩm dễ dàng trên điện thoại.
- Plan được duyệt qua yêu cầu “làm theo kế hoạch đi”; triển khai theo phạm vi trang chủ dưới đây.

## 2. Hiện trạng cần giữ

| Thành phần | Hiện trạng và cách xử lý |
|---|---|
| Frontend | Next.js 15.5.27, React 19.1.4, TypeScript 5.9.3, App Router, thư mục `src`, Tailwind CSS 4.1.14, npm/package-lock. Giữ phiên bản và kiến trúc. |
| Trang chủ | Hiện là màn hình health check. Thay bằng giao diện shop; chức năng kiểm tra hạ tầng chuyển khỏi nội dung trang chủ. |
| Backend | Laravel 13, Filament 5 và PostgreSQL đã có catalog, SKU, kho, banner, bài viết, đơn, coupon, review và tư vấn. |
| API công khai | Mới có `/api/v1/health`; chưa có API catalog, giỏ, checkout, đăng nhập khách hoặc tư vấn công khai. |
| Hình ảnh | Cấu hình Next Image và MinIO/R2 đã có. Frontend chưa có thư mục tài nguyên thương hiệu. Kiểm tra ảnh thực tế trước khi chọn nguồn dùng. |
| Quản trị | Giữ các resource, dashboard và nghiệp vụ đã hoàn thành. Trang chủ không thay đổi dữ liệu vận hành hoặc migration. |

Không cài package mới, nâng framework hoặc đổi cấu trúc monorepo trong giai đoạn này.

## 3. Hướng thiết kế

### 3.1. Ý tưởng hình ảnh

Một cửa hàng trang điểm dễ tiếp cận, mang cảm giác biên tập của tạp chí làm đẹp: tiêu đề có cá tính, ảnh sản phẩm nổi bật, bố cục gọn và giá rõ ràng. Điểm nhận diện là mảng hồng nhạt kết hợp chữ mận đậm và các chi tiết màu rose.

- Hero có bố cục lệch nhẹ giữa thông điệp và ảnh, chiều cao vừa đủ để khách sớm thấy nhóm sản phẩm tiếp theo.
- Các khu vực nội dung có nhịp khác nhau: danh mục gọn, sản phẩm dạng lưới, một khối hình ảnh biên tập. Không lặp quá nhiều hàng card.
- Nền chủ yếu trắng ngà; dùng màu hồng ở vùng nhấn và nút chính. Hạn chế gradient, shadow và hiệu ứng trang trí.
- Product card ưu tiên ảnh, tên và giá; badge dùng tiết chế, chỉ xuất hiện khi có dữ liệu tương ứng.

### 3.2. Tokens đề xuất

| Vai trò | Màu dự kiến |
|---|---|
| Nền chính | `#FFFDFB` |
| Nền nhấn blush | `#F8E7EB` |
| Màu thương hiệu rose | `#9E4656` |
| Chữ chính mận đậm | `#35252D` |
| Chữ phụ | `#71616A` |
| Đường phân cách | `#E7DADF` |
| Thành công/còn hàng | `#326B56` |

Đây là bảng màu khởi đầu; kiểm tra tương phản trên tổ hợp chữ/nền thực tế trước khi chốt. Trạng thái luôn có nhãn hoặc biểu tượng, không chỉ dựa vào màu.

- Font nội dung dự kiến: **Be Vietnam Pro**; tiêu đề nhấn: **Playfair Display**, ưu tiên font hỗ trợ đầy đủ tiếng Việt.
- Dùng cơ chế font của Next.js; kiểm tra nguồn và điều kiện tải khi triển khai, không thêm package chỉ để dùng font.
- Khoảng cách theo thang 4/8/12/16/24/32/48/64 px; chiều rộng nội dung khoảng 1.200–1.280 px.
- Bo góc nhỏ ở card sản phẩm, vừa ở input/nút; vùng hình ảnh lớn có thể mềm hơn. Không dùng cùng một mức bo góc cho mọi khối.
- Chuyển động chủ yếu là phản hồi hover/focus và mở menu/modal, tôn trọng `prefers-reduced-motion`.

## 4. Thứ tự nội dung trang chủ

| Thứ tự | Khu vực | Nội dung và tương tác |
|---|---|---|
| 1 | Thanh thông báo ngắn | Giới thiệu ngành hàng hoặc nội dung shop đã xác nhận. Không tự hứa freeship/ưu đãi chưa có chính sách. |
| 2 | Header | Wordmark Mya Cosmetics tạm thời, tìm kiếm, các nhóm trang điểm và menu mobile. Chỉ dùng điều hướng có đích hoạt động. |
| 3 | Hero | Một thông điệp ngắn, ảnh lớn, CTA “Khám phá sản phẩm” cuộn đến khu vực sản phẩm; CTA phụ dẫn đến một danh mục trên cùng trang. |
| 4 | Danh mục nhanh | Son môi, nền/cushion, phấn má, phấn phủ, mắt và dụng cụ. Chọn danh mục cập nhật khu vực khám phá sản phẩm. Đây là danh mục minh họa, không tự seed vào DB. |
| 5 | Sản phẩm nổi bật | Lưới sản phẩm, chọn danh mục đơn giản, giá, biến thể, trạng thái còn hàng và nút “Xem nhanh”. Không gọi là bán chạy nếu chưa có căn cứ. |
| 6 | Khối khám phá theo nhu cầu | Một khối biên tập nhỏ như “Lớp nền hằng ngày” hoặc “Sắc son của bạn”, dẫn đến nhóm sản phẩm minh họa liên quan. |
| 7 | Sản phẩm có giá ưu đãi | Chỉ xuất hiện khi có SKU với `compare_price > price`; phần trăm giảm tính từ cùng SKU. Đây là giá trước giảm, tách biệt với coupon. |
| 8 | Footer | Wordmark, mô tả shop ngắn và điều hướng đang hoạt động. Thông tin liên hệ/chính sách chỉ xuất hiện khi có nội dung xác nhận. |

Không bắt buộc lấp đầy tất cả khu vực nếu dữ liệu/ảnh chưa đủ; ưu tiên một trang ngắn, có nội dung rõ. Không hiển thị đánh giá giả, chứng nhận giả hoặc newsletter chưa có luồng xử lý.

## 5. Tương tác làm trong giai đoạn trang chủ

### 5.1. Menu và điều hướng

- Menu mobile mở/đóng, đóng bằng Escape hoặc khi chọn mục; quản lý focus và khóa cuộn nền khi cần.
- Logo dẫn về đầu trang; các mục danh mục dẫn đến khu vực sản phẩm và chọn đúng nhóm.
- Có skip link và trạng thái focus rõ ràng.
- Chưa có các trang tài khoản/giỏ nên chưa hiển thị nút giả lập đăng nhập hoặc số giỏ giả. Khi các route được triển khai ở giai đoạn sau, bổ sung vào header dùng chung.

### 5.2. Tìm kiếm trên trang chủ

- Tìm theo tên sản phẩm, SKU và thương hiệu trong bộ dữ liệu minh họa; hỗ trợ chữ tiếng Việt có/không dấu.
- Có gợi ý, xóa từ khóa và thông báo không có kết quả.
- Chọn kết quả mở xem nhanh; gửi tìm kiếm cập nhật khu vực khám phá sản phẩm ngay trên trang.
- Chọn danh mục có thể kết hợp với từ khóa; có thao tác đặt lại điều kiện.
- Bộ lọc giá/tồn và sắp xếp đầy đủ triển khai cùng trang danh sách sản phẩm ở bước sau.

### 5.3. Xem nhanh sản phẩm

- Modal/drawer hiển thị ảnh, tên, thương hiệu, mô tả ngắn và các biến thể mẫu như màu/dung tích.
- Đổi biến thể cập nhật giá, giá trước giảm, ảnh và trạng thái hàng tương ứng.
- Có đóng bằng nút/Escape, focus trap và trả focus về card đã mở.
- Không giả lập đặt hàng thành công, đăng nhập hoặc gửi tư vấn. Nút thêm giỏ sẽ triển khai cùng chức năng giỏ thật ở bước sau.
- Xem nhanh là thành phần hỗ trợ trang chủ; trang chi tiết sản phẩm đầy đủ vẫn là giai đoạn kế tiếp.

## 6. Dữ liệu minh họa và khả năng nối backend

Dùng một bộ dữ liệu minh họa cố định, tách khỏi component và khỏi DB vận hành. Trong bản xem trước, có nhãn rõ cho người duyệt biết ảnh/sản phẩm/giá là minh họa. Không tự tạo sản phẩm, coupon hoặc đơn trong database ứng dụng.

Tạo DTO và một lớp đọc dữ liệu trang chủ để component không phụ thuộc trực tiếp vào fixture. Sau này thay nguồn fixture bằng API Laravel theo cùng hợp đồng dữ liệu. Không âm thầm trả fixture khi API thật bị lỗi.

| Dữ liệu UI | Cách khớp với hệ thống hiện có |
|---|---|
| Sản phẩm | Product: `id`, `slug`, `name`, `short_desc`, category, brand, `is_featured`, trạng thái hoạt động. |
| Biến thể | ProductVariant: `id`, `sku`, `name`, `option_values`, `price`, `compare_price`, trạng thái hoạt động. Giỏ sau này thêm bằng variant ID. |
| Ảnh | ProductImage: `storage_path`, `alt_text`, `sort_order`, có thể gắn variant. API sau này cung cấp URL công khai thích hợp; không dùng URL MinIO nội bộ của Docker trong browser. |
| Tồn | Fixture có tồn minh họa theo SKU; API thật sau này tính từ lô còn hạn. Tồn UI chỉ tham khảo, server vẫn kiểm tra khi tạo/xác nhận đơn. |
| Rating | Chỉ dữ liệu review đã duyệt và `product_review_stats` khi có API thật. Không có review thì bỏ sao và số đánh giá, không gán rating mẫu như dữ liệu thật. |
| Nổi bật/mới/bán chạy | Ưu tiên `is_featured`. Không giả định có cột `isNew`/`isBestSeller`; các nhãn này cần quy tắc và dữ liệu thật khi triển khai. |
| Danh mục | DB có tên/slug/cây danh mục, chưa có cột ảnh danh mục. Icon/ảnh minh họa nhóm trang điểm thuộc tài nguyên frontend, không tự thêm cột. |
| Banner | Có `image_path`, title, link, position, lịch hiển thị và thứ tự. Hero phải có khả năng thay ảnh/nội dung khi nối nguồn này; không tự thêm trường DB. |
| Coupon | Chưa làm thao tác áp mã trong trang chủ. Luồng thật dành cho customer, server tính giảm và tiêu lượt lúc `confirmed`; guest không dùng. |

Tiền VND hiển thị bằng số nguyên và định dạng nhất quán. Giá từ nhiều SKU cần hiển thị “Từ …” khi thích hợp, không ghép giá trước giảm của một SKU với giá bán của SKU khác.

## 7. Tài nguyên hình ảnh

1. Kiểm tra ảnh catalog/banner đang có và quyền sử dụng trước khi chọn.
2. Nếu chưa đủ, dùng ảnh/illustration minh họa có nguồn và điều kiện sử dụng rõ; không bịa URL hoặc nhận diện hàng thật.
3. Nếu cần ảnh sáng tạo cho hero, ưu tiên ảnh tạo riêng phục vụ bản thiết kế; không dùng nó làm bằng chứng sản phẩm thật hay chứng nhận chất lượng.
4. Tạo wordmark chữ Mya Cosmetics tạm thời; logo chính thức có thể thay sau.
5. Ấn định kích thước/tỷ lệ ảnh, alt text và cách crop cho desktop/mobile; tải ưu tiên ảnh hero, ảnh phía dưới tải khi cần.

## 8. Tổ chức code dự kiến

```text
frontend/src/
  app/
    page.tsx                  # Trang chủ, ưu tiên Server Component
    layout.tsx                # Metadata, font và khung chung
    globals.css               # Tokens và style nền tảng
  components/
    ui/                       # Button, input, modal, các trạng thái
    features/
      storefront/             # Header, menu, footer
      homepage/               # Hero, danh mục, các khu vực nội dung
      products/               # Card, xem nhanh, tìm kiếm/khám phá
  services/
    homepage.ts               # Lớp đọc dữ liệu trang chủ
  types/
    catalog.ts                # Hợp đồng Product/Variant/Category UI
  data/
    homepage-preview.ts       # Fixture có nhãn minh họa, chỉ cho bản xem trước
frontend/public/
  images/                     # Tài nguyên cục bộ đã xác minh
```

Giữ `src/lib/api.ts` làm wrapper API hiện có. Client Component chỉ dùng ở nơi cần trạng thái/tương tác; không biến toàn bộ trang thành Client Component. Không thêm thư viện UI, state manager hoặc animation cho các tương tác có thể xử lý bằng React/CSS.

## 9. Thứ tự thực hiện sau khi duyệt plan

| Bước | Kết quả bàn giao |
|---|---|
| 1. Nền thiết kế | Tokens, font, DTO, fixture, tài nguyên ảnh và các component UI cần thiết. |
| 2. Khung và hero | Header/menu/footer + hero desktop/mobile; CTA điều hướng hoạt động. |
| 3. Danh mục và sản phẩm | Card, danh mục nhanh, khu vực khám phá và giá ưu đãi nhất quán. |
| 4. Tương tác | Tìm kiếm, chọn danh mục, xem nhanh, chọn biến thể và các trạng thái trống. |
| 5. Hoàn thiện | Responsive, bàn phím/accessibility, ảnh/metadata, lint/type-check/build và kiểm tra trình duyệt. |

Không sửa backend trong giai đoạn trang chủ. Các API đọc catalog/banner và API ghi giỏ/checkout/auth sẽ được triển khai trong các bước tích hợp tiếp theo, trước khi website hoạt động với dữ liệu thật.

## 10. Tiêu chí nghiệm thu

- Trang chủ thể hiện đúng **Mya Cosmetics**, ngành hàng trang điểm, phân khúc tầm trung và bảng màu rose nhất quán.
- Header, menu mobile, CTA, tìm kiếm, chọn danh mục và xem nhanh đều có hành vi đã mô tả; không có liên kết dẫn tới route chưa tồn tại.
- Product card/quick view giữ đúng liên hệ product–variant–giá–ảnh–tồn; không tự dựng số giảm giá hoặc nhãn bán chạy.
- Người duyệt nhận biết được đây là dữ liệu minh họa; không có thông báo đặt hàng thành công giả hoặc claim thương mại chưa xác nhận.
- Kiểm tra tại 360, 390, 768, 1024 và 1440 px; không tràn ngang ngoài chủ đích, chữ/giá/nút không bị cắt.
- Điều hướng bàn phím được; input có label, modal quản lý focus, trạng thái có tên rõ và tương phản được kiểm tra.
- `npm run lint`, `npx tsc --noEmit`, `npm run build` đạt. Kiểm tra trực quan trong browser nếu công cụ truy cập được localhost; nếu không, ghi rõ giới hạn.
- Không thêm package, migration hoặc thay đổi dữ liệu quản trị. Không đưa secrets và trường giá vốn/giá nhập vào DTO frontend.

## 11. Sau trang chủ

1. Danh sách sản phẩm/danh mục/tìm kiếm đầy đủ, nối API catalog chỉ đọc.
2. Trang chi tiết sản phẩm, nối biến thể/ảnh/tồn/rating thực tế.
3. Giỏ hàng, nối API giỏ guest/customer và các thao tác số lượng.
4. Nhập địa chỉ → đặt đơn thật → trang thành công, đơn xuất hiện trong Filament; không có bước thanh toán.
5. Tài khoản khách, đơn của tôi, địa chỉ, wishlist và coupon cho người đã đăng nhập.
6. Bài viết, form tư vấn, giới thiệu và nội dung chính sách đã được shop xác nhận.

Đến bước checkout công khai, bổ sung kiểm soát retry/idempotency và chống lạm dụng cần thiết ở backend; không coi một form frontend là đủ để hoàn thành đặt hàng.
