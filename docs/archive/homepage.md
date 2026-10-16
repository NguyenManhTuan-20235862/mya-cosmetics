# Trang chủ Mya Cosmetics

> **Tài liệu lịch sử — không dùng làm hướng dẫn hiện hành.** Nội dung và kết quả kiểm tra bên dưới thuộc mốc triển khai ghi trong tài liệu, không xác nhận trạng thái hiện tại. Xem [mục lục hiện hành](../README.md), [tích hợp FE–BE](../fe-be-integration.md) và [hướng dẫn quản trị](../admin-usability.md).

Ngày triển khai: 13/10/2026. Phạm vi: trang chủ bán mỹ phẩm trang điểm phân khúc tầm trung, theo [plan đã duyệt](homepage-plan.md).

## Xem giao diện

- Trang chủ: http://localhost:3000
- Health giao diện: http://localhost:3000/health — gọi API thật để xem DB/Redis.
- Health API: http://localhost:8080/api/v1/health

Nếu Docker đang chạy, frontend dev tự cập nhật code qua bind mount. Nếu chưa chạy, dùng `make up` theo README; lần cài đặt đầu tiên cần `make install`.

## Đã làm

- Header cố định, tìm kiếm và menu danh mục trên điện thoại; không có đường dẫn tới trang chưa làm.
- Hero rose, sáu nhóm trang điểm, lưới tám sản phẩm, khối nội dung biên tập, lưới giá ưu đãi và footer.
- Tìm theo tên, thương hiệu, danh mục, SKU hoặc biến thể; hỗ trợ tiếng Việt không dấu. Gợi ý tối đa năm sản phẩm. Sau khi triển khai nhóm trang catalog, Enter mở `/search`, header và các nút danh mục mở `/categories/[slug]`; xem [catalog-pages.md](catalog-pages.md).
- Giá VND, giá từ khi biến thể khác giá, giá so sánh và phần trăm giảm lấy từ cùng một biến thể. Chỉ tính biến thể đang hoạt động.
- Xem nhanh bằng native dialog: chọn biến thể, cập nhật giá/SKU/quy cách/tồn kho; có trạng thái tồn thấp và hết hàng, Escape, Tab/Shift+Tab và trả focus về nút mở.
- Next Image cho ảnh; font Be Vietnam Pro và Playfair Display hỗ trợ tiếng Việt, được phục vụ từ ứng dụng sau build. Tôn trọng thiết lập giảm chuyển động, có skip link và nhãn tìm kiếm.
- Chuyển health khỏi trang chủ sang `/health`, giữ `lib/api.ts`. Docker production có copy `public` để ảnh hiện được khi deploy.

## Dữ liệu và giới hạn

Trang chủ hiện **chỉ để duyệt thiết kế**. Sản phẩm/thương hiệu/giá/tồn kho đều là fixture hư cấu tại `frontend/src/data/homepage-preview.ts`; không seed hay chỉnh DB. Ảnh do công cụ tạo ảnh sinh riêng, không phải ảnh SKU thật. Sắc độ trong dialog minh họa lựa chọn, ảnh chưa thể hiện màu riêng của từng biến thể.

`services/homepage.ts` là điểm lấy dữ liệu trên server, `types/catalog.ts` là hợp đồng frontend. Chưa có API catalog công khai trong backend nên service trả fixture rõ ràng; không dùng fixture làm fallback che lỗi API thật. Khi nối API, đổi service và ánh xạ dữ liệu thực, thay ảnh/giá, bỏ nhãn preview và đổi metadata `robots` sau khi kiểm tra nội dung.

Đã có trang danh sách, danh mục và tìm kiếm độc lập ở giai đoạn tiếp theo; đã có [chi tiết sản phẩm độc lập](product-detail.md), [giỏ frontend](cart.md), [checkout minh họa](checkout.md) và [tài khoản/wishlist minh họa](account.md). Chưa kết nối API khách hàng hoặc làm điểm thưởng. Không thay đổi DB, Filament hay nghiệp vụ đơn hàng trong các bước giao diện. Không thêm dependency hoặc nâng framework. Ngưỡng tồn thấp 5 trong fixture chỉ để duyệt trạng thái UI; sau này lấy từ cấu hình API và chỉ công khai trạng thái, không trả giá vốn hoặc chi tiết kho.

## Cấu trúc

| Đường dẫn (từ gốc repository) | Vai trò |
|---|---|
| `frontend/src/app/page.tsx` | Server page ghép các khối trang chủ |
| `frontend/src/app/health/page.tsx` | Kiểm tra kết nối API thật |
| `frontend/src/app/layout.tsx`, `globals.css` | Font, metadata và kiểu giao diện responsive |
| `frontend/src/components/features/storefront/` | Header/footer và trạng thái tìm/lọc/xem nhanh |
| `frontend/src/components/features/homepage/` | Hero, danh mục và khối biên tập |
| `frontend/src/components/features/products/` | Card, ảnh, danh sách và dialog sản phẩm |
| `frontend/src/components/ui/` | Icon SVG và dialog dùng chung |
| `frontend/src/lib/catalog.ts` | Tìm không dấu, định dạng giá và trạng thái tồn |
| `frontend/src/services/homepage.ts` | Ranh giới nối dữ liệu catalog sau này |
| `frontend/public/images/` | Hai ảnh WebP minh họa, khoảng 175 KB tổng |

## Kiểm tra đã thực hiện

- `npm run lint`, `npx tsc --noEmit`, `npm run build`: thành công. Build tạo `/` static và `/health` dynamic. Build host Windows cần quyền ngoài sandbox vì SWC không canonicalize được đường dẫn trong sandbox.
- Kiểm tra bằng trình duyệt thật tại 360, 390, 768, 1024, 1440 px: không tràn ngang; mobile hai cột sản phẩm và menu dialog, desktop bốn cột.
- “phan ma” trả hai sản phẩm; “khongtimthay” trả rỗng và có nút khôi phục. Danh mục phấn phủ trả một sản phẩm; son môi trả hai.
- Xem nhanh: chọn Cam đào đổi giá thành 199.000 ₫ và hiện hết hàng; Peach đổi SKU thành BLUSH-02 và hiện tồn thấp. Tab/Shift+Tab giữ focus trong dialog; Escape đóng và trả focus về nút mở.
- Không có lỗi/warning console trong các thao tác đã kiểm tra.
- Health API trả `status/database/redis: ok`; `/health` trả HTTP 200. Tìm SKU `VEL-02` trả một sản phẩm; đóng dialog mở từ gợi ý trả focus về ô tìm kiếm.

Kiểm tra nhanh thủ công: tìm `phan ma`, Enter; xóa lọc; lọc son; mở Velvet Touch và chọn Cam đào; Tab/Shift+Tab rồi Escape; thu cửa sổ xuống khoảng 390 px và dùng menu. Đây là kiểm tra giao diện, chưa xác minh luồng mua hàng vì chưa triển khai.

## Tiếp theo

1. Duyệt bố cục, tên thương hiệu, màu sắc và nội dung trang chủ.
2. API catalog công khai chỉ đọc, ảnh và trạng thái có thể bán; thay fixture bằng dữ liệu thật.
3. Trang danh sách/tìm kiếm và chi tiết đã có; tiếp tục kết nối dữ liệu thật.
4. Giỏ hàng, địa chỉ và đặt đơn vào hệ thống admin, không có phương thức thanh toán.

Nguồn ảnh và mô tả tạo ảnh: [homepage-assets.md](../homepage-assets.md).
