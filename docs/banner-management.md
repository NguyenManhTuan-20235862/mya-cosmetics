# Quản lý banner

Vào **Nội dung → Banner → Thêm mới** bằng tài khoản admin. Nhân viên không được quản lý banner.

## Nơi hiển thị

| Lựa chọn | Cách dùng |
| --- | --- |
| Trang chủ | Thay ảnh bên phải khối giới thiệu đầu trang. Nội dung chữ hiện tại được giữ nguyên. |
| Tất cả sản phẩm | Banner ngang dưới tiêu đề/mô tả, trước hàng điều hướng danh mục trên `/products`. Bao gồm khi lọc/sắp xếp tại trang này. |
| Một danh mục cụ thể | Chọn đúng danh mục cha hoặc con. Chỉ hiển thị tại danh mục đó, dưới tiêu đề/mô tả và trước hàng điều hướng danh mục. |

Trang tìm kiếm và các trang nội dung/tài khoản chưa sử dụng banner mới.

## Nhập dữ liệu

- **Tên banner**: dùng để quản lý, không tự chèn chữ lên ảnh.
- **Danh mục áp dụng**: chỉ xuất hiện và bắt buộc khi chọn Một danh mục cụ thể. Danh mục con có tên dạng `Cha › Con`. Mỗi danh mục có banner riêng, không kế thừa từ cha.
- **Ảnh desktop**: bắt buộc. Gợi ý banner cha 1800 × 360px, banner con 1800 × 280px; ảnh trang chủ khoảng 1600 × 1200px.
- **Ảnh mobile**: tùy chọn, thiếu thì dùng desktop. Gợi ý banner ngang 900 × 360px, trang chủ 1080 × 800px.
- Mỗi ảnh tối đa **5 MB và 16 triệu pixel**. Hỗ trợ JPG, PNG, WebP, GIF, AVIF theo bộ giải mã trên server. GIF thành ảnh tĩnh. Server tối ưu, đổi tên và lưu vào S3/MinIO trong `banners/`.
- Ảnh được cắt theo khung (`cover`), nên giữ chủ thể ở giữa, tránh chữ sát mép. Ảnh mobile giúp kiểm soát bố cục tốt hơn.
- **Mô tả ảnh**: nội dung mô tả ngắn, cũng giúp người dùng hiểu đích đến nếu ảnh có liên kết. Để trống dùng tên banner.
- **Link đích**: để trống hoặc đường dẫn nội bộ `/products`, `/categories/<slug>`, hay URL HTTP/HTTPS đầy đủ. Không chấp nhận `javascript:`, URL bắt đầu bằng `//`, dấu cách hoặc dấu gạch chéo ngược. Ảnh có liên kết sẽ điều hướng cùng tab.
- **Hiển thị trên website**: banner hiển thị liên tục đến khi admin tắt hoặc thay banner khác. Không cần đặt ngày bắt đầu/kết thúc hay thứ tự ưu tiên.
- Gợi ý kích thước dưới ô upload tự thay đổi theo nơi hiển thị và danh mục cha/con đang chọn; không bắt buộc đúng kích thước gợi ý.

## Quản lý nhanh theo danh mục

Ở danh sách danh mục có nút **Quản lý banner**. Trong cửa sổ sửa danh mục có nút **Quản lý banner của danh mục này** (mở tab mới để không mất nội dung đang sửa). Các liên kết mở danh sách banner đã lọc đúng danh mục. Khi bấm Thêm mới từ danh sách này, nơi hiển thị và danh mục được chọn sẵn.

Menu Nội dung → Banner có bộ lọc **Nơi hiển thị**, **Danh mục**, **Hiển thị trên website**. Bảng hiển thị ảnh, tên, nơi hiển thị, danh mục và trạng thái Đang hiển thị/Đã tắt.

## Quy tắc hiển thị

Mỗi danh mục chỉ có tối đa một banner đang bật. Trang chủ và Tất cả sản phẩm cũng có tối đa một banner đang bật cho mỗi vị trí. Có thể lưu nhiều bản tắt làm ảnh dự phòng; chưa có slider.

Bật banner mới sẽ tự tắt banner cũ của đúng vị trí/danh mục trong cùng transaction. Lưu lỗi sẽ rollback cả việc tắt banner cũ. Database có unique index để chặn bật trùng. Thao tác tự tắt vẫn được ghi audit khi có admin thực hiện. Banner của danh mục khác không bị ảnh hưởng.

Danh mục con không có banner riêng thì không hiện banner. Danh mục hoặc cha bị tắt thì nhánh không hiển thị trên website.

Không có banner hợp lệ thì trang danh mục/sản phẩm không render khung và không giữ khoảng trống. Trang chủ giữ ảnh placeholder như trước.

Lưu banner hoặc danh mục sẽ vô hiệu cache dữ liệu catalog sau khi transaction hoàn tất. Cần tải lại trang đang mở để lấy nội dung mới.

## Kỹ thuật và kiểm tra

- Migration `2026_10_15_000100_extend_banner_placements` thêm cột, khóa ngoại danh mục và ràng buộc vị trí/danh mục, giữ dữ liệu banner hiện có.
- Migration `2026_10_16_000100_simplify_banner_visibility` giữ tắt các banner đang bật nhưng chưa đến lịch/đã hết hạn, giữ một banner đang hiển thị cho mỗi vị trí theo thứ tự cũ, sau đó bỏ cột lịch và kế thừa. Không xóa ảnh hay bản ghi banner. Rollback migration chỉ phục hồi cấu trúc cột, không phục hồi lịch đã bỏ.
- API `/api/v1/storefront` trả `data.hero` gồm ảnh/mobile/link; API `/api/v1/products` trả thêm `banner` (hoặc `null`), chọn theo tham số `category` hiện có. Không thêm request phía trình duyệt.
- Frontend dùng `picture` cùng `getImageProps` của Next.js để chọn ảnh trước khi tải, không cần JS responsive và không render hai ảnh ẩn/hiện bằng CSS.
- Chạy kiểm tra local: `docker compose exec -T --user www-data php php tools/banner-smoke.php`. Dữ liệu kiểm tra được rollback, ảnh upload thử được xóa.
- Kiểm tra frontend: `cd frontend`, `npm run lint`, `npm run build`.
- Sau khi triển khai môi trường khác: chạy `php artisan migrate --force` trước khi phục vụ code mới. Bucket/CDN cần tiếp tục phục vụ prefix `banners/` theo cấu hình ảnh công khai hiện có.
