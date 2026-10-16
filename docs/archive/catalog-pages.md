# Danh sách, danh mục và tìm kiếm sản phẩm

> **Tài liệu lịch sử — không dùng làm hướng dẫn hiện hành.** Nội dung và kết quả kiểm tra bên dưới thuộc mốc triển khai ghi trong tài liệu, không xác nhận trạng thái hiện tại. Xem [mục lục hiện hành](../README.md), [tích hợp FE–BE](../fe-be-integration.md) và [hướng dẫn quản trị](../admin-usability.md).

Triển khai ngày 13/10/2026 cho Mya Cosmetics, ngành hàng trang điểm tầm trung. Đây là frontend minh họa dùng chung bộ dữ liệu và ảnh với trang chủ, không đọc/ghi database.

## URL

- `/products`: toàn bộ sản phẩm.
- `/categories/son-moi`: danh mục theo slug; danh mục không tồn tại/đang ẩn trả trang không tìm thấy.
- `/search?q=phan%20ma`: tìm tên, thương hiệu, danh mục, SKU và tên biến thể, hỗ trợ không dấu, chữ hoa và khoảng trắng thừa.
- `/products?sale=1`: sản phẩm có biến thể giá so sánh lớn hơn giá bán, không liên quan đến coupon đơn hàng.

Header, menu mobile và các nút chọn danh mục trên trang chủ dẫn đến các route thật. Logo về `/`; tìm kiếm header mở `/search`. Footer dẫn đúng danh sách và ưu đãi. Card và dialog xem nhanh dùng lại từ trang chủ; đã có liên kết tới trang chi tiết độc lập, giữ phiên bản khớp bộ lọc. Xem [product-detail.md](product-detail.md).

## Bộ lọc và URL

| Tham số | Ý nghĩa |
|---|---|
| `q` | Từ khóa, tối đa 120 ký tự |
| `brand` | ID thương hiệu, nhiều giá trị phân cách bởi dấu phẩy |
| `min`, `max` | Giá nguyên không âm, VND |
| `sale=1` | Chỉ phiên bản giảm giá |
| `stock=in` | Có phiên bản còn hàng đáp ứng các bộ lọc khác |
| `stock=out` | Có phiên bản hết hàng đáp ứng các bộ lọc khác; không đồng nghĩa toàn bộ sản phẩm hết hàng |
| `sort=price-asc`, `price-desc` | Giá tăng/giảm theo phiên bản rẻ nhất khớp bộ lọc |
| `page` | Trang hiện tại, kích thước 4 sản phẩm để kiểm chứng phân trang với 8 fixture |

Giá, giảm giá và tồn kho phải cùng khớp trên một SKU. Card/dialog nhận các phiên bản khớp bộ lọc, không lấy giá của phiên bản hết hàng để đại diện cho phiên bản còn hàng. Trạng thái tổng trên card tính từ các phiên bản đang hiển thị; chú thích này có trên trang.

Checkbox thương hiệu kết hợp OR; các nhóm bộ lọc kết hợp AND. Bộ lọc có bước Áp dụng, cả desktop và mobile; lựa chọn nháp trong dialog chưa ảnh hưởng kết quả cho đến khi áp dụng. Đóng dialog bỏ lựa chọn nháp. Có chip xóa từng nhóm/lựa chọn, xóa toàn bộ bộ lọc nhưng giữ từ khóa, và liên kết xem tất cả để xóa cả ngữ cảnh tìm kiếm.

Đổi lọc, danh mục hoặc sắp xếp đưa về trang 1. Phân trang giữ các bộ lọc và từ khóa. Tải lại/Back/Forward dựng lại trạng thái từ URL. Nếu trang yêu cầu vượt số trang thực, hiển thị trang cuối còn dữ liệu. Query giá không hợp lệ được bỏ qua; min lớn hơn max cho kết quả rỗng có giải thích. Giá nhập trong form có kiểm tra tính hợp lệ.

Danh mục cha bao gồm con đang hoạt động; breadcrumb đi theo `parent_id`, có chặn vòng lặp. Fixture hiện phẳng, logic danh mục con có kiểm tra độc lập. Không thêm mô tả/banner vào DB; câu giới thiệu được tạo từ tên danh mục hiện có.

## Phạm vi giữ lại cho giai đoạn sau

Không thêm giỏ hàng, account, wishlist, checkout, chat hoặc điểm thưởng. Không dựng đánh giá/số bán/ngày tạo giả. Chỉ có sắp xếp mặc định và giá; mới nhất/bán chạy/đánh giá cao đợi dữ liệu phù hợp. Không cần video cho màn hình khám phá; giữ ảnh hiện có để trang nhẹ và tập trung vào sản phẩm.

Không cài package, thay framework, migration hoặc chỉnh admin. `services/homepage.ts` vẫn là ranh giới lấy dữ liệu preview rõ ràng; khi nối API catalog thật, thay service và ánh xạ DTO. Không dùng fixture làm fallback che lỗi API.

## Các file chính

- `frontend/src/app/products/`, `categories/[slug]/`, `search/`: các route, loading và category not-found.
- `frontend/src/app/error.tsx`: màn hình lỗi có thử lại, không tiết lộ exception.
- `frontend/src/components/features/products/catalog-page.tsx`: bố cục chung, breadcrumb, danh mục, kết quả, chip và phân trang, xử lý trên server.
- `catalog-controls.tsx`: form lọc, sort và dialog mobile.
- `frontend/src/lib/catalog-list.ts`: parse/query URL, phạm vi danh mục, lọc SKU và sắp xếp.
- Header/footer/context được điều chỉnh điều hướng; `product-image.tsx` thêm trạng thái ảnh lỗi.
- `frontend/tools/check-catalog.mjs`: kiểm tra logic không cần thư viện test mới.

## Lệnh kiểm tra

Chạy từ `frontend/`:

```sh
npm run lint
npx tsc --noEmit
node tools/check-catalog.mjs
npm run build
```

Kiểm tra thủ công: tìm `phan ma`, áp dụng thương hiệu/giá/giảm giá, đổi sort, xóa chip, phân trang rồi reload/Back/Forward. Mở danh mục son; chọn giá từ 199.000 và còn hàng phải không có Velvet Touch (giá này thuộc Cam đào hết hàng). Trên mobile mở bộ lọc, thay đổi nhưng đóng để hủy nháp, mở lại rồi áp dụng. Dialog hỗ trợ Tab/Shift+Tab/Escape.

Build/type check và kiểm tra logic đã đạt. Kiểm tra trình duyệt production:

- Danh sách phân trang 1–4 và 5–8, reload/Back/Forward phục hồi đúng kết quả.
- Tìm `phan ma` có hai kết quả; thương hiệu Éclat Studio + giảm giá còn một. Tìm không có kết quả hiển thị trạng thái rỗng và liên kết khôi phục.
- Son môi + giá từ 199.000 + còn hàng trả rỗng; chuyển hết hàng có Velvet Touch với giá 199.000, tương ứng Cam đào.
- Trên build standalone cuối, tìm `VEL-03` hiển thị đúng 199.000; thêm lọc còn hàng trả rỗng, không lấy tồn của SKU khác.
- Chọn nhiều thương hiệu, đổi sort và reload giữ đúng URL/lựa chọn. Xem nhanh dùng lại dialog đang hoạt động.
- Mobile đóng dialog bỏ nháp; áp dụng cập nhật kết quả; Tab ở trong dialog, Escape đóng. 360/390/768/1024/1440 px không tràn ngang ngoài thanh danh mục có chủ đích.
- Logo và danh mục trang chủ dẫn đúng route. Không có lỗi/warning console trong các luồng đã kiểm tra.

Docker Desktop chưa chạy lúc bắt đầu kiểm tra, nên frontend production được chạy tạm trên host (bao gồm server standalone và ảnh public/static) rồi dừng sau kiểm tra để không chiếm port 3000 khi chạy Docker. Để xem lại, mở Docker Desktop và chạy `make up` từ gốc dự án. Chưa kiểm tra kết nối backend trong giai đoạn này. Loading, ảnh lỗi và error boundary có xử lý trong code; không tuyên bố đã mô phỏng mọi lỗi mạng/ảnh trên browser.
