# Chi tiết sản phẩm Mya Cosmetics

> **Tài liệu lịch sử — không dùng làm hướng dẫn hiện hành.** Nội dung và kết quả kiểm tra bên dưới thuộc mốc triển khai ghi trong tài liệu, không xác nhận trạng thái hiện tại. Xem [mục lục hiện hành](../README.md), [tích hợp FE–BE](../fe-be-integration.md) và [hướng dẫn quản trị](../admin-usability.md).

Triển khai ngày 13/10/2026. Giao diện tiếp nối trang chủ và catalog trang điểm tông rose, dùng dữ liệu minh họa hiện có. Không thay đổi DB, admin, API hoặc thêm package.

## Xem trang

- `http://localhost:3000/products/son-velvet-touch`
- `http://localhost:3000/products/son-velvet-touch?variant=preview-VEL-03`: Cam đào hết hàng.
- `http://localhost:3000/products/nen-daily-soft`: không giảm giá, có dung tích.
- `http://localhost:3000/products/ma-peach-note`: sản phẩm hết hàng.

Docker frontend dev đang chạy sẽ cập nhật source tự động; dùng `make up` nếu chưa chạy. Nhấn ảnh hoặc tên sản phẩm trên card, hoặc nút **Xem chi tiết sản phẩm** trong xem nhanh để mở trang.

## Đã triển khai

- Breadcrumb theo danh mục; sản phẩm không tồn tại, bị ẩn hoặc không có phiên bản hoạt động trả trang not-found.
- Ảnh chính, phóng to trong dialog; Escape đóng, focus trở về nút mở. Thumbnail và nút chuyển ảnh chỉ xuất hiện khi gallery có nhiều ảnh khác nhau.
- Chọn toàn bộ phiên bản đang hoạt động, cập nhật giá, giá so sánh, giảm giá, SKU, sắc độ, quy cách và trạng thái tồn. Phiên bản hết hàng vẫn xem được.
- Query `variant` nhận ID hoặc SKU; mặc định ưu tiên phiên bản còn hàng, sau đó phiên bản hoạt động đầu tiên. Lựa chọn được lưu bằng replace URL, tải lại giữ lựa chọn mà không thêm một lịch sử cho mỗi lần đổi màu.
- Card và xem nhanh truyền phiên bản khớp bộ lọc/tìm kiếm vào trang chi tiết. Trang chi tiết lấy lại sản phẩm đầy đủ, không giới hạn các phiên bản theo bộ lọc ở danh sách.
- Mô tả; cách dùng, thành phần, xuất xứ và thuộc tính chỉ hiện khi được cung cấp. Nội dung được render như văn bản, không chèn HTML chưa xử lý.
- Khu vực đánh giá có trạng thái chưa có dữ liệu. Sản phẩm cùng danh mục chỉ hiện khi có sản phẩm khác phù hợp; không dựng số sao hoặc số bán.
- Loading, ảnh lỗi và bố cục responsive. Metadata giữ noindex theo toàn bộ bản preview.

## Dữ liệu và giới hạn

`services/homepage.ts` vẫn trả fixture rõ ràng từ `data/homepage-preview.ts`, chưa gọi API catalog. Ảnh, giá và tồn kho không phản ánh hàng thực; chưa có dữ liệu đánh giá. Mỗi sản phẩm mẫu hiện có một ảnh, không dựng thêm ảnh hoặc thumbnail giả. Ảnh chưa thể hiện màu riêng cho từng phiên bản.

Đã bổ sung chọn số lượng và giỏ frontend ở giai đoạn tiếp theo: xem [cart.md](cart.md). Đã có [checkout minh họa](checkout.md) và nút yêu thích dùng [wishlist minh họa](account.md). Chưa có đặt hàng thật, thanh toán, gửi đánh giá, chat, điểm thưởng hoặc chính sách giao/đổi trả chưa được xác nhận. Tồn chưa xác định được biểu diễn bằng `null`, không suy ra hết hàng. Khi nối API, chỉ trả trạng thái có thể bán, không công khai kho lô hoặc giá vốn.

## File chính

- `frontend/src/app/products/[slug]/`: page, loading, not-found.
- `frontend/src/components/features/products/product-detail-info.tsx`: chọn phiên bản và thông tin.
- `product-gallery.tsx`: gallery và phóng to.
- `product-description.tsx`: nội dung mô tả có dữ liệu.
- `frontend/src/lib/product-detail.ts`: lựa chọn, gallery và URL.
- `product-card.tsx`, `quick-view.tsx`: đường dẫn chi tiết.
- `frontend/tools/check-catalog.mjs`: kiểm tra logic catalog/detail.

## Kiểm tra

Từ thư mục `frontend/`:

```sh
npm run lint
npx tsc --noEmit
node tools/check-catalog.mjs
npm run build
```

Đã kiểm tra trên frontend dev Docker: Cam đào cập nhật 199.000 ₫, VEL-03 và hết hàng; reload giữ lựa chọn. Tìm VEL-03 rồi mở xem nhanh/chi tiết giữ SKU và hiện đủ ba phiên bản. Escape đóng ảnh lớn và trả focus. Kem nền không có giảm giá; Peach Note hết hàng; slug không tồn tại có thông báo. Các kích thước 360/390/768/1024/1440 px không tràn ngang, ảnh tải được.

Kiểm tra logic bao gồm SKU/ID, bỏ phiên bản ẩn, lựa chọn mặc định, gallery bỏ trùng và tồn không xác định. Gallery nhiều ảnh và trạng thái tồn null được kiểm tra ở logic; fixture hiện chưa có để xác minh tương tác nhiều ảnh trên browser. Không tuyên bố đã mô phỏng mọi lỗi ảnh/mạng hoặc kiểm tra mua hàng.

## Tiếp theo

Nối API catalog chỉ đọc và ảnh thực; sau đó làm giỏ hàng, địa chỉ và đặt đơn vào admin, không có phương thức thanh toán.
