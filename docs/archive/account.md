# Khu vực tài khoản khách hàng — bản xem trước

> **Tài liệu lịch sử — không dùng làm hướng dẫn hiện hành.** Nội dung và kết quả kiểm tra bên dưới thuộc mốc triển khai ghi trong tài liệu, không xác nhận trạng thái hiện tại. Xem [mục lục hiện hành](../README.md), [tích hợp FE–BE](../fe-be-integration.md) và [hướng dẫn quản trị](../admin-usability.md).

Thiết kế theo thương hiệu Mya Cosmetics, đồng bộ header/footer và giao diện sản phẩm hiện có. Chỉ triển khai frontend để duyệt giao diện; không thay đổi Laravel, database, quyền admin hoặc dependency.

## Các trang

| Đường dẫn | Nội dung |
|---|---|
| `/tai-khoan` | Tổng quan tài khoản minh họa, liên kết tới địa chỉ, yêu thích và đơn hàng |
| `/tai-khoan/dang-nhap` | Form email/mật khẩu, kiểm tra dữ liệu nhập |
| `/tai-khoan/dang-ky` | Form tên/email/mật khẩu/xác nhận mật khẩu |
| `/tai-khoan/don-hang` | Trạng thái chưa kết nối lịch sử đơn hàng |
| `/tai-khoan/don-hang/[id]` | Trạng thái chưa kết nối chi tiết đơn, không hiển thị thông tin khách |
| `/tai-khoan/dia-chi` | Thêm, sửa, xóa địa chỉ minh họa; chọn địa chỉ mặc định |
| `/tai-khoan/yeu-thich` | Sản phẩm đã đánh dấu yêu thích, chọn phiên bản rồi thêm vào giỏ |

Mở http://localhost:3000/tai-khoan rồi chọn **Xem tài khoản minh họa**. Đây là nút riêng, không phải kết quả đăng nhập thành công. Hồ sơ cố định `Khách trải nghiệm Mya / demo@example.test` là dữ liệu mẫu.

## Hành vi và giới hạn

- Form đăng nhập/đăng ký chỉ kiểm tra giao diện và báo rõ chưa kết nối API. Không gửi hoặc lưu mật khẩu; mật khẩu được xóa khỏi ô nhập sau khi form hợp lệ. Không tạo tài khoản, cookie đăng nhập hoặc token.
- Địa chỉ và wishlist dùng `sessionStorage`, khóa `mya.account.preview.v1`, trong tab hiện tại. Tối đa 20 địa chỉ và 200 sản phẩm yêu thích. Reload cùng tab giữ dữ liệu; các tab không đồng bộ trực tiếp.
- Chỉ nhập dữ liệu mẫu để thử. Thoát demo xóa địa chỉ và trạng thái demo, giữ giỏ hàng và danh sách yêu thích. Không có thông tin cá nhân thật được tải từ backend.
- Sổ địa chỉ yêu cầu tên người nhận, số điện thoại, tỉnh/thành phố, phường/xã, số nhà/tên đường. Dùng validation điện thoại của checkout. Danh sách có tối đa một địa chỉ mặc định; địa chỉ đầu tiên tự làm mặc định, xóa mặc định sẽ chọn một địa chỉ còn lại.
- Checkout có lựa chọn điền từ địa chỉ demo đã lưu. Người dùng phải chủ động chọn; vẫn có thể nhập địa chỉ trực tiếp và đặt hàng demo dưới dạng khách vãng lai. Không sửa snapshot của đơn demo đã tạo trước đó.
- Nút trái tim có ở thẻ sản phẩm và chi tiết sản phẩm. Wishlist lưu theo sản phẩm; phải chọn phiên bản trước khi thêm giỏ. Phiên bản hết hàng bị chặn bởi chức năng giỏ hiện có.
- Lịch sử và chi tiết đơn hiển thị trạng thái rỗng. Không tạo lịch sử mua hàng giả, không nhận đơn guest DEMO thành đơn của tài khoản và không gửi đơn frontend vào admin.
- Chưa có điểm thưởng, thanh toán, đăng nhập OAuth, quên mật khẩu hoặc gửi đánh giá. Chế độ demo chỉ phục vụ giao diện, không phải cơ chế xác thực hay phân quyền.

## Mã nguồn

- `frontend/src/app/tai-khoan/`: layout và bảy trang.
- `frontend/src/components/features/account/`: context, khung tài khoản, form, sổ địa chỉ, wishlist và nút yêu thích.
- `frontend/src/lib/account-preview.ts`: đọc/kiểm tra dữ liệu lưu, xử lý địa chỉ mặc định.
- Root layout kết nối provider với giỏ hiện có; header thêm liên kết tài khoản. Checkout dùng lựa chọn địa chỉ demo, các trang sản phẩm dùng nút yêu thích chung.

## Kiểm chứng

Chạy trong `frontend/`:

```sh
npm run lint
npx tsc --noEmit
node tools/check-catalog.mjs
npm run build
```

Các lệnh trên đã PASS. Kiểm tra logic gồm dữ liệu lưu hỏng, địa chỉ không hợp lệ, trùng sản phẩm yêu thích, nhiều địa chỉ mặc định, lưu/đọc dữ liệu và chọn lại mặc định sau khi xóa.

Đã thử trình duyệt: validation đăng ký, mật khẩu xác nhận, vào/thoát demo, thêm/sửa địa chỉ và reload, đánh dấu/bỏ yêu thích, chọn SKU thêm giỏ, chặn SKU hết hàng, điền địa chỉ vào checkout, trạng thái rỗng của danh sách/chi tiết đơn. Kiểm tra bố cục 360–1440 px không tràn ngang; không ghi nhận lỗi/cảnh báo console trong lần kiểm tra. Chưa kiểm chứng xác thực hoặc đặt hàng thật vì chưa có API khách hàng.

Ảnh xem trước: [account-preview.jpg](account-preview.jpg).

## Bước nối backend

Thiết kế API khách hàng Sanctum cho đăng ký/đăng nhập/đăng xuất, hồ sơ, địa chỉ, wishlist và đơn hàng. Backend phải tự kiểm tra chủ sở hữu dữ liệu và quyền truy cập; không tin trạng thái demo hoặc ID gửi từ browser. Chốt luồng khôi phục mật khẩu và liên kết checkout tài khoản trước khi bật chức năng thật. Chỉ bỏ nhãn minh họa khi toàn bộ luồng đã kết nối và kiểm chứng.
