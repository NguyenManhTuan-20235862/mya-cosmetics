# Giỏ hàng frontend Mya Cosmetics

> **Tài liệu lịch sử — không dùng làm hướng dẫn hiện hành.** Nội dung và kết quả kiểm tra bên dưới thuộc mốc triển khai ghi trong tài liệu, không xác nhận trạng thái hiện tại. Xem [mục lục hiện hành](../README.md), [tích hợp FE–BE](../fe-be-integration.md) và [hướng dẫn quản trị](../admin-usability.md).

Ngày triển khai: 13/10/2026. URL: http://localhost:3000/gio-hang.

## Phạm vi

Giỏ minh họa có tương tác thật, đồng bộ giữa trang chi tiết, header và trang giỏ. Chưa nối bảng `carts/cart_items`, API catalog hoặc hệ thống tạo đơn. Không chỉnh backend/DB/admin, không cài package. Không có phương thức thanh toán, coupon hoặc điểm thưởng trên frontend.

Từ chi tiết sản phẩm, chọn phiên bản và số lượng rồi nhấn **Thêm vào giỏ**. Header có biểu tượng giỏ và tổng số đơn vị. Cùng biến thể được cộng số lượng; khác biến thể được tách dòng. Xem nhanh dẫn tới chi tiết để thêm, tránh thêm nhầm phiên bản.

## Lưu trữ và tính tiền

`CartProvider` nằm ở root layout, không bị tạo lại khi chuyển các trang storefront. Lưu `localStorage` với key `mya.cart.preview.v1`, cấu trúc `{ version: 1, items: [{ variantId, quantity }] }`. Không lưu giá, tên hoặc thông tin người nhận. Các tab cùng origin cập nhật qua sự kiện storage; nếu storage không truy cập được, giỏ vẫn dùng trong phiên và thông báo không thể lưu.

Server và lần render client đầu đều có giỏ chưa tải để tránh hydration mismatch. Sau mount mới đọc storage. Dữ liệu lỗi/sai version/trùng ID/số lượng không nguyên hoặc ngoài 1–999 được bỏ và có thông báo. Tối đa 200 phiên bản là giới hạn kỹ thuật của bản preview, không phải quy tắc kho.

Giá và thông tin được lấy lại từ catalog hiện tại. Tạm tính là tổng giá bán nhân số lượng; không trừ thêm chênh lệch giá so sánh. Phí vận chuyển chưa xác định không được cộng. Không giả áp mã giảm giá. Phiên bản bị xóa/ẩn không được tính tiền và vẫn hiện dòng cảnh báo để khách xóa; vượt tồn/hết hàng/tồn null chặn tiếp tục. Có thể giảm dần số lượng vượt tồn, không tự sửa số lượng hoặc xóa dòng âm thầm.

Giỏ không giữ hoặc trừ kho. Khi làm đặt hàng thật, server cần xác thực chủ giỏ, SKU/số lượng, tính lại giá và tạo đơn qua nghiệp vụ phù hợp. ID fixture không thể dùng trực tiếp cho DB. Kho vẫn trừ tại confirmed theo luồng admin hiện có.

## Bước tiếp theo

**Tiếp tục đặt hàng** hiện mở `/dat-hang`. Hai trang đặt hàng/thành công đã có luồng minh họa và snapshot riêng; xem [checkout.md](checkout.md). Chưa gửi đơn đến backend.

## File chính

- `frontend/src/app/gio-hang/page.tsx`: route và shell storefront.
- `frontend/src/components/features/cart/cart-context.tsx`: trạng thái dùng chung và persistence.
- `cart-page.tsx`: danh sách, số lượng, xóa, empty state và tổng kết.
- `add-to-cart.tsx`: thao tác trên trang chi tiết.
- `frontend/src/lib/cart.ts`: parse dữ liệu lưu và resolve giá/khả dụng.
- Root layout, header, product-detail-info, icon và globals.css: tích hợp chung.
- `frontend/tools/check-catalog.mjs`: kiểm tra logic.

## Kiểm tra

Từ `frontend/`: `npm run lint`, `npx tsc --noEmit`, `node tools/check-catalog.mjs`, `npm run build`.

Đã kiểm tra trình duyệt Docker dev: VEL-01 thêm hai lần gộp số lượng 2; thêm VEL-02 tách dòng, tổng 567.000 ₫. Tăng VEL-01 lên 3 thành 756.000 ₫, giảm phục hồi tổng; reload giữ giỏ. VEL-02 tăng tới tồn 4 thì nút tăng bị khóa. Xóa từng dòng, xóa cuối có empty state. Nút tiếp tục hiển thị thông báo chưa tạo đơn. Các kích thước 360/390/768/1024/1440 px không tràn ngang.

Kiểm tra logic bao gồm storage hỏng/sai version/số lượng/trùng dòng, giá thay đổi, SKU bị ẩn/xóa, vượt tồn, hết hàng và tồn null. Các tình huống catalog thay đổi dùng dữ liệu kiểm tra riêng; không sửa fixture/DB để mô phỏng trên browser. Chưa kiểm tra mua hàng thật. Ảnh xem trước: `docs/archive/cart-preview.jpg`.
