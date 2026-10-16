# Nội dung & hỗ trợ — frontend minh họa

> **Tài liệu lịch sử — không dùng làm hướng dẫn hiện hành.** Nội dung và kết quả kiểm tra bên dưới thuộc mốc triển khai ghi trong tài liệu, không xác nhận trạng thái hiện tại. Xem [mục lục hiện hành](../README.md), [tích hợp FE–BE](../fe-be-integration.md) và [hướng dẫn quản trị](../admin-usability.md).

Triển khai cho Mya Cosmetics, đồ trang điểm phân khúc tầm trung. Dùng header, footer, font và màu hiện có. Không thêm dependency, CMS, bảng database hoặc API Laravel.

## Trang đã có

| Route | Nội dung |
|---|---|
| `/bai-viet` | Cẩm nang, bốn bài mẫu, phân trang ba bài/trang qua `?page=` |
| `/bai-viet/[slug]` | Bài chi tiết, nội dung đọc và hai bài liên quan |
| `/gioi-thieu` | Định hướng đã chọn cho dự án, hình minh họa và liên kết sản phẩm/liên hệ |
| `/lien-he` | Form tư vấn minh họa và vị trí thông tin cửa hàng chưa xác nhận |
| `/chinh-sach-giao-hang` | Khung chính sách, mục lục, các nội dung cần xác nhận |
| `/chinh-sach-doi-tra` | Khung điều kiện/quy trình đổi trả cần xác nhận |

Footer toàn shop có các liên kết này. Slug bài không tồn tại dùng `notFound()` với thông báo tiếng Việt và liên kết quay lại cẩm nang. Không thêm kênh Zalo, widget, số liệu thành tích hoặc liên hệ giả.

## Dữ liệu và form

`frontend/src/data/content-preview.ts` chứa bài mẫu và nội dung khung chính sách; `frontend/src/services/content.ts` là lớp đọc fixture để sau này thay bằng API. Không dùng bài chưa xuất bản trong DB làm nội dung công khai. Bài không có ngày đăng/tác giả giả và không giả tính năng danh mục bài viết. Hình ảnh dùng lại asset minh họa local của shop, ghi rõ không phải ảnh cửa hàng thực tế.

Form yêu cầu tên (150 ký tự), nội dung (5.000 ký tự) và ít nhất số di động Việt Nam hoặc email (255 ký tự). Số điện thoại chuẩn hóa dạng 0/+84/84 về 10 số. Nếu nhập cả hai, cả hai phải hợp lệ. Hiển thị lỗi cạnh ô, focus lỗi đầu tiên, giữ dữ liệu. Khi hợp lệ, báo rõ **chưa gửi đến shop**, khóa nút kiểm tra tới khi có chỉnh sửa; không gửi request, lưu storage hoặc tạo yêu cầu trong admin. Không giả loading/success gửi mạng khi không có thao tác mạng. Giới hạn nội dung 5.000 là giới hạn của prototype, chưa phải validation API.

Backend đã có `posts`/`PostResource` và `contact_messages`/quản trị tư vấn, nhưng chưa có API công khai đọc bài hoặc tạo liên hệ. Không gọi service xử lý tư vấn của admin bằng danh tính khách. Nội dung Filament hiện là văn bản thuần; các section bài mẫu chỉ phục vụ duyệt bố cục, chưa phải định dạng CMS mới. Không render HTML tùy ý.

## Những nội dung cần cửa hàng xác nhận

- Số điện thoại, email, địa chỉ, giờ hỗ trợ và cách phản hồi yêu cầu.
- Hồ sơ thương hiệu, nguồn gốc hàng, thông tin/chứng nhận có thể công bố.
- Khu vực giao, thời gian xử lý/vận chuyển, phí và cách theo dõi đơn, xử lý giao thất bại.
- Điều kiện và thời hạn đổi trả, thông tin cần cung cấp, hàng mở hộp/đã dùng, phí gửi lại và phương án xử lý.

Phí giao vẫn **chưa xác định**, tổng checkout mẫu chưa gồm phí này. Không cam kết hoàn tiền, giao nhanh hoặc tự thêm yêu cầu đổi trả/hoàn một phần. `shop_settings` hiện chỉ lưu ngưỡng kho/hạn dùng; nội dung trên chỉnh bằng file trong giai đoạn prototype.

## File tạo/sửa

- `frontend/src/app/(noi-dung)/`: layout dùng shell chung, sáu trang và not-found.
- `frontend/src/components/features/content/content-ui.tsx`: breadcrumb, tiêu đề, card bài và khung chính sách.
- `frontend/src/components/features/content/contact-form.tsx`: form client, validation và thông báo minh họa.
- `frontend/src/lib/contact-preview.ts`: quy tắc validation liên hệ.
- `frontend/src/data/content-preview.ts`, `frontend/src/services/content.ts`: nội dung và lớp đọc dữ liệu.
- `frontend/src/app/globals.css`, `frontend/src/components/features/storefront/footer.tsx`: bố cục responsive và liên kết chung.
- `frontend/tools/check-catalog.mjs`: kiểm tra kênh liên hệ, chuẩn hóa số và trường sai; giữ kiểm tra catalog/giỏ/checkout/tài khoản trước đó.
- `README.md`, tài liệu này và ảnh xem trước.

## Kiểm tra

Trong `frontend/`: `npm run lint`, `npx tsc --noEmit`, `node tools/check-catalog.mjs`, `npm run build`.

Trình duyệt: mở các route trên; thử trang 2 bài viết, mở card, slug không tồn tại, gửi form trống và form chỉ có email; xem lỗi, dữ liệu được giữ và thông báo chưa gửi. Kiểm tra ở mobile 375–390, tablet 768 và desktop 1440; các trang cũ vẫn có thể truy cập từ header/footer. Không kiểm thử tích hợp CMS hoặc nhận yêu cầu thật vì chưa có API.

Đã PASS lint, TypeScript, kiểm tra logic và build production. Đã thử các thao tác trên bằng trình duyệt; bố cục không tràn ngang sau khi trang tải xong. Kiểm tra nhanh `/products`, `/gio-hang`, `/dat-hang`, `/tai-khoan` vẫn hiển thị. Đã sửa cảnh báo ưu tiên ảnh trên cẩm nang, lần kiểm tra mới không ghi nhận lỗi/cảnh báo console. Ảnh xem trước: [content-support-preview.jpg](content-support-preview.jpg).

## Nối hệ thống thật sau này

Mở API chỉ đọc bài đã xuất bản (`is_published`, `published_at` không ở tương lai), phân trang và xử lý slug không có. Thống nhất chuyển văn bản thuần thành đoạn hiển thị hoặc nâng biên tập nội dung ở bước riêng nếu cần. Tạo API tiếp nhận liên hệ với validation server, giới hạn tần suất và chống tạo trùng; server tự đặt nguồn/trạng thái, không nhận quyền hay ghi chú nội bộ từ khách. Chỉ báo gửi thành công sau khi lưu thật. Chốt nội dung chính sách trước khi bỏ nhãn minh họa.
