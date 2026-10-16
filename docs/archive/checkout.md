# Đặt hàng minh họa Mya Cosmetics

> **Tài liệu lịch sử — không dùng làm hướng dẫn hiện hành.** Nội dung và kết quả kiểm tra bên dưới thuộc mốc triển khai ghi trong tài liệu, không xác nhận trạng thái hiện tại. Xem [mục lục hiện hành](../README.md), [tích hợp FE–BE](../fe-be-integration.md) và [hướng dẫn quản trị](../admin-usability.md).

Triển khai ngày 13/10/2026. Hai route:

- http://localhost:3000/dat-hang
- http://localhost:3000/dat-hang-thanh-cong

## Cách dùng

Mở chi tiết sản phẩm, chọn phiên bản còn hàng và thêm vào giỏ. Trong `/gio-hang`, **Tiếp tục đặt hàng** mở form. Điền họ tên, số di động, tỉnh/thành, phường/xã, số nhà–đường; ghi chú không bắt buộc. Rà soát các món và nhấn **Đặt hàng minh họa**.

Không yêu cầu đăng nhập, email, mật khẩu hoặc phương thức thanh toán. Địa chỉ dùng các trường văn bản riêng để tương thích cấu trúc backend; không giả danh sách địa giới. Số di động chấp nhận dạng 0 hoặc +84/84, bỏ khoảng trắng, gạch nối, dấu chấm và ngoặc trước khi kiểm tra. Chuẩn hóa thành 10 số bắt đầu bằng 0. Label, lỗi theo trường và focus về lỗi đầu tiên; lỗi không xóa các ô hợp lệ.

Đã bổ sung lựa chọn điền nhanh từ [sổ địa chỉ tài khoản minh họa](account.md) trong cùng tab. Lựa chọn này không bắt buộc, không đổi snapshot đã tạo và không biến checkout guest thành đơn tài khoản.

## Phạm vi thực tế

Đây là **frontend prototype**, dùng catalog/giỏ preview hiện có. Backend đã có DB và đơn nội bộ nhưng chưa có API checkout guest. Không ghi orders, không gửi thông tin đến shop, không chỉnh admin/DB/backend hoặc cài package.

Trang thành công ghi rõ minh họa, mã tiền tố `DEMO-`, trạng thái mô phỏng Mới/chưa xác nhận. Chưa giữ hoặc trừ kho. Thời điểm là đồng hồ trình duyệt, không phải thời gian máy chủ. Phí giao chưa biết được biểu diễn bằng null và không cộng vào tổng; không giả miễn phí giao hàng hoặc coupon. Điểm thưởng chưa bật.

## Dữ liệu và trình tự lưu

Giỏ vẫn là `CartProvider` ở root layout, không tạo giỏ riêng cho checkout. Mỗi lần gửi, kiểm lại receiver và các dòng từ catalog hiện tại; chặn giỏ rỗng, SKU ẩn/xóa/hết hàng/vượt tồn/tồn chưa xác định, số lượng sai. Tiền dùng cùng hàm định dạng VND và tính từ giá bán, không giảm lần hai từ compare_price.

Lưu một snapshot gần nhất vào `sessionStorage`, key `mya.order.preview.v1`: mã UUID với tiền tố DEMO, thời điểm/hạn, người nhận/địa chỉ/ghi chú, tên/SKU/ảnh/giá/số lượng từng dòng và tổng tiền. Không đưa thông tin liên hệ vào giỏ localStorage hay URL. Mã snapshot không phải mã đơn trong database.

Thời hạn xem snapshot là 30 phút. Khi mở/refresh trang thành công, kiểm version, trạng thái, cấu trúc, tiền, ảnh preview và hạn; dữ liệu sai/hết hạn được loại. Trang đang mở có timer ẩn bản ghi hết hạn. Nếu đã rời trang, việc dọn record hết hạn diễn ra lần đọc tiếp theo; sessionStorage còn chịu quy tắc vòng đời tab của trình duyệt. Có nút xóa bản minh họa. Không tạo đơn khi mở URL hoặc refresh.

Lưu snapshot trước rồi mới hoàn tất giỏ. Hoàn tất giỏ đọc dữ liệu đang lưu, trừ đúng số lượng đã rà soát; giữ món hoặc số lượng thêm sau đó. Ghi giỏ thành công trước khi đổi state. Nếu snapshot không lưu được, giỏ không bị xóa; nếu ghi giỏ thất bại, cố gắng xóa snapshot chưa hoàn tất và giữ form/giỏ để thử lại. Hai loại browser storage không cung cấp transaction chung; tính nguyên tử và idempotency bền vững cần backend khi làm đơn thật.

Khóa bằng ref ngay khi gửi, vô hiệu hóa nút/form trong lúc xử lý; giữ request UUID khi thử lại trong cùng form. Thành công dùng replace điều hướng để giảm khả năng quay lại gửi form cũ. Đây là chống thao tác lặp cho prototype, không thay thế idempotency trên server.

## File chính

- `frontend/src/app/dat-hang/page.tsx`, `dat-hang-thanh-cong/page.tsx`: routes/metadata.
- `frontend/src/components/features/checkout/checkout-shell.tsx`: header/footer và nhãn preview.
- `checkout-form.tsx`: form, lỗi và gửi minh họa.
- `order-success.tsx`: đọc snapshot, TTL, trạng thái rỗng và xóa bản ghi.
- `order-items.tsx`: danh sách dùng chung cho rà soát và thành công.
- `frontend/src/lib/checkout.ts`: validate, tạo/đọc/lưu snapshot và trừ giỏ.
- Cart context thêm `complete`, cart page đổi nút sang `/dat-hang`, globals.css thêm giao diện.

## Kiểm chứng

Từ `frontend/`:

```sh
npm run lint
npx tsc --noEmit
node tools/check-catalog.mjs
npm run build
```

Browser Docker dev: vào thành công khi chưa có record hiển thị trạng thái rỗng; checkout khi giỏ trống có đường khám phá. Thêm VEL-01 rồi mở checkout; gửi trống có lỗi và focus họ tên. Số điện thoại 123 bị chặn, các ô khác giữ nguyên; +84 90-123-4567 được chuẩn hóa thành 0901234567. Ghi chú bỏ trống hợp lệ. Nhấn đúp tạo một snapshot, tổng 189.000 ₫ và giỏ về 0. Reload thành công giữ đúng mã/snapshot. Hai trang được đo ở 360/390/768/1024/1440 px, không tràn ngang.

Logic kiểm tra: validate/trim, giỏ rỗng/SKU hết hàng, snapshot độc lập catalog, tổng tiền, record hỏng/hết hạn, ảnh không hợp lệ, chỉ trừ món đã rà soát, lỗi lưu snapshot không hoàn tất giỏ, lỗi hoàn tất giỏ gỡ snapshot. TTL và lỗi storage được kiểm tra bằng dữ liệu/adapter riêng, không tuyên bố đã chờ 30 phút hoặc thay cấu hình trình duyệt để mô phỏng. Chưa kiểm tra đơn thật trong admin.

Ảnh kết quả: `docs/archive/checkout-preview.jpg`, `docs/archive/order-success-preview.jpg`; thông tin người nhận trong ảnh là dữ liệu kiểm tra minh họa.

## Khi nối backend

Đổi catalog từ fixture sang API chỉ đọc/SKU UUID thật, thống nhất giới hạn số dòng, chốt phí giao chưa xác định. Tạo checkout guest với validation và server tính giá, lưu snapshots/history/new cùng transaction, khóa idempotency gắn yêu cầu và cơ chế truy cập đơn guest. Không cấp quyền admin/staff cho khách hoặc gọi service nội bộ bằng tài khoản admin. Chỉ thông báo đã gửi shop sau phản hồi lưu thành công; không tự bỏ nhãn preview trước khi nối hoàn chỉnh.
