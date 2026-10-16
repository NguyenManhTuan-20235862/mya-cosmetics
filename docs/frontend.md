# Website khách hàng

Cập nhật 14/10/2026. Mở http://localhost:3000 sau khi chạy/cài theo [README](../README.md). Website hướng đến đồ trang điểm phân khúc tầm trung, dùng Next.js App Router/TypeScript/Tailwind; admin là Filament trong Laravel.

## Các trang hiện có

| Route | Chức năng trong live mode |
|---|---|
| `/` | Trang chủ, sản phẩm/danh mục và nội dung từ API |
| `/products` | Danh sách phân trang, lọc và sắp xếp |
| `/categories/[slug]` | Sản phẩm thuộc danh mục |
| `/search` | Tìm theo tên/thương hiệu/SKU, hỗ trợ không dấu |
| `/products/[slug]` | Ảnh, chọn SKU, giá/tồn, nội dung, đánh giá đã duyệt |
| `/gio-hang` | Giỏ DB, đổi số lượng hoặc xóa SKU |
| `/dat-hang` | Thông tin nhận hàng, quote phía server rồi xác nhận tạo đơn |
| `/dat-hang-thanh-cong?order=<uuid>` | Snapshot và trạng thái đơn, kiểm tra quyền đọc |
| `/tai-khoan` | Hồ sơ, đổi mật khẩu và các tiện ích tài khoản |
| `/tai-khoan/dang-nhap`, `/tai-khoan/dang-ky` | Đăng nhập/đăng ký customer |
| `/tai-khoan/quen-mat-khau`, `/tai-khoan/dat-lai-mat-khau` | Khôi phục mật khẩu; cần SMTP thật khi deploy |
| `/tai-khoan/dia-chi` | Sổ địa chỉ và địa chỉ mặc định |
| `/tai-khoan/yeu-thich` | Wishlist của customer |
| `/tai-khoan/don-hang`, `/tai-khoan/don-hang/[id]` | Lịch sử/chi tiết đơn của chính customer |
| `/bai-viet`, `/bai-viet/[slug]` | Bài đã xuất bản; nội dung văn bản thuần |
| `/lien-he` | Gửi tư vấn vào admin, chống gửi trùng |
| `/gioi-thieu`, `/chinh-sach-giao-hang`, `/chinh-sach-doi-tra` | Nội dung cần shop duyệt trước public |
| `/health` | Kiểm tra kết nối API/DB/Redis |

Các thao tác yêu thích và coupon cần tài khoản customer; guest đặt đơn được nhưng không dùng coupon hoặc gửi review. Review chỉ từ customer có đơn đã giao, chờ admin/staff duyệt. Không có payment, điểm thưởng, OAuth, Zalo hoặc hoàn một phần đơn.

## Live, preview và dữ liệu demo

- `STOREFRONT_MODE=live` là mặc định: đọc/ghi API thật. API lỗi không tự thay bằng sản phẩm giả; catalog trống khi DB không có sản phẩm bán được.
- `preview` dành cho duyệt fixture giao diện; giỏ/tài khoản/đơn minh họa không ghi thành đơn thật.
- [Demo seeds](demo-seeds.md) tạo dữ liệu hư cấu vào DB/MinIO local để thử website ở **live**. Không dùng thông tin người mẫu để giao hàng, không đưa demo vào production.
- SSR dùng `API_URL` nội bộ Docker; browser dùng `NEXT_PUBLIC_API_URL`. API tính tiền, kiểm giá/tồn và quyền; không tin tổng tiền hoặc user ID từ browser.

## Thử luồng mua hàng

1. Nhập sản phẩm/SKU/ảnh và lô còn hạn trong [admin](admin.md), hoặc chạy seed demo theo hướng dẫn riêng.
2. Chọn SKU, thêm giỏ, mở checkout và nhập người nhận/địa chỉ.
3. Nhấn kiểm tra để nhận quote, rồi xác nhận đặt hàng. Chỉ báo thành công sau khi API lưu đơn.
4. Mở **Bán hàng → Đơn hàng** trong admin, chốt phí giao, xác nhận và xử lý trạng thái.
5. Xem kết quả với đúng customer/cookie guest; guest mất cookie không lấy lại đơn bằng mã/SĐT.

Đơn `new` chưa giữ hàng. Phí giao pending nghĩa là chưa biết phí, không phải miễn phí. Coupon chỉ tiêu lượt khi `confirmed`; kho trừ FEFO cùng transaction. V1 hoàn toàn bộ đơn khi nhận hàng về. Luồng, API và retry chi tiết: [FE–BE](fe-be-integration.md), [đơn hàng](orders.md).

## Nội dung cần shop xác nhận

- Số điện thoại/email/địa chỉ, giờ hỗ trợ và phương thức phản hồi.
- Hồ sơ thương hiệu, nguồn gốc hàng và chứng nhận được phép công bố.
- Khu vực giao, thời gian xử lý/vận chuyển, phí, theo dõi đơn và giao thất bại.
- Điều kiện/thời hạn đổi trả, hàng mở hộp/đã dùng, phí gửi lại và cách xử lý.

Không công bố cam kết giao nhanh/hoàn tiền/chất lượng khi chưa được duyệt. `shop_settings` hiện giữ ngưỡng tồn/hạn; không phải CMS đầy đủ cho chính sách. Bài viết quản lý trong Filament, còn chính sách/giới thiệu vẫn cần cập nhật nội dung nguồn.

## Bảo mật, hiệu năng và kiểm tra

Frontend có CSP nonce theo request, response HTML không cache công khai; script cần nonce khớp khi render. API cá nhân/checkout không cache công khai; Redis cache DTO catalog riêng. Session admin và storefront được tách cookie trong mã hiện tại; cấu hình triển khai theo [security](security.md). Không lưu password/token/order snapshot vào browser storage ở live mode.

```sh
cd frontend
npm run lint
npx tsc --noEmit
npm run build
```

Đây là hướng dẫn kiểm tra, không phải báo cáo mới rằng các lệnh đã chạy trong lần dọn docs. Nghiệm thu browser cần kiểm mobile/tablet/desktop, đăng nhập admin/customer cùng trình duyệt, lỗi mạng, hết quote/stock, submit lặp và tải lại kết quả. Giữ noindex đến khi shop duyệt public. Xem [performance](performance.md), [security](security.md), [nguồn ảnh](homepage-assets.md).
