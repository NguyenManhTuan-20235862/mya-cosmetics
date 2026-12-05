# Hướng dẫn các thao tác quản trị đã đơn giản hóa

Cập nhật 20/11/2026. Mở http://localhost:8080/admin và đăng nhập bằng tài khoản đã được cấp. “Tổng quan” là trang đầu sau đăng nhập. Quyền của nhân viên tiếp tục được giới hạn.

Các bảng đơn hàng, đánh giá, mã giảm giá và lịch sử sử dụng mã hiển thị từng bản ghi có nhãn trên điện thoại. Bấm **Chi tiết**, **Duyệt / phản hồi** hoặc **Sửa** để mở bản ghi; dùng **Quản lý cột** để bật lại các cột phụ. Cột **Được bật** của mã giảm giá chỉ là cờ bật/tắt; mã còn phải thỏa thời hạn, hạn mức và điều kiện đơn hàng.

Các bảng **Yêu cầu tư vấn**, **Banner** và **Bài viết** cũng hiển thị bản ghi có nhãn trên điện thoại. Dùng nút xem/xử lý/sửa tại mỗi bản ghi; cột liên hệ và sản phẩm trong tư vấn, tác giả bài viết có thể bật qua **Quản lý cột**. Bài viết có ba trạng thái: **Bản nháp**, **Hẹn lịch**, **Đang công khai**; bật **Cho phép xuất bản** chỉ công khai bài khi đã đến ngày xuất bản.

Các bảng **Tài khoản quản trị** và **Nhật ký quản trị** có bố cục riêng trên điện thoại. Dùng **Quản lý cột** để bật ngày đăng nhập/ID bản ghi. Nhật ký có bộ lọc người thao tác, nhóm thao tác và khoảng ngày theo giờ hiển thị; mở **Xem** để đối chiếu thời gian, người thao tác, nhãn và mã thao tác gốc. Hồ sơ hướng dẫn nơi cập nhật tên/email; đổi mật khẩu vẫn yêu cầu xác thực như trước.

## Xử lý một đơn khách vừa đặt

1. Vào **Bán hàng → Đơn hàng**, mở đơn mới. Đọc **Việc cần làm tiếp theo** ở đầu trang.
2. Nếu phí giao chưa chốt, chủ shop bấm **Chốt phí giao hàng**, nhập phí và ghi chú. Nhập **0** khi miễn phí giao. Nhân viên cần chờ chủ shop chốt phí.
3. Kiểm tra tổng rồi lưu. Thao tác này giữ nguyên hàng, giá và mức giảm đã ghi trong đơn, dù giá sản phẩm hiện tại đã thay đổi.
4. Bấm **Xác nhận đơn**. Tới bước này hệ thống mới kiểm tra và trừ hàng còn hạn, đồng thời ghi lượt sử dụng mã giảm giá. Đơn mới chưa bảo đảm còn hàng.
5. Tiếp tục **Bắt đầu đóng gói → Đã gửi hàng → Đã giao thành công** theo thực tế. In phiếu giao khi cần.

Bộ lọc **Chưa chốt phí giao** giúp tìm các đơn mới cần chủ shop xử lý. **Điều chỉnh đơn** là thao tác khác, dành cho chủ shop khi đơn còn mới; thay hàng có thể áp dụng giá hiện tại, cần xem lại tổng trước khi lưu. Không dùng thao tác này chỉ để chốt phí.

Khi người khác vừa sửa đơn, tải lại và đối chiếu thay đổi trước khi thao tác tiếp. Hủy/hoàn sau xác nhận không hoàn lượt mã giảm giá. V1 chỉ nhận hoàn toàn bộ đơn; khai báo số hàng mở/hỏng sau khi nhận đủ hàng về shop. Phân bổ lô và lịch sử có thể mở rộng ở cuối trang.

## Nhập hàng, xuất ngoài đơn và hàng hỏng

Bấm **Kho** ở thanh bên, sau đó chọn **Tổng quan tồn kho**, **Hạn dùng**, **Lô hàng** hoặc **Lịch sử kho** ở đầu trang. Trang tổng quan đếm theo SKU và cho lọc kết hợp tình trạng tồn với danh mục cha (gồm các danh mục con). Dùng **Xem lô hàng** ở từng SKU hoặc mở tab **Hạn dùng** để xem lô gần hết hạn hoặc đã hết hạn còn tồn. Bảng **Lô hàng** và **Lịch sử kho** chuyển thành bản ghi có nhãn trên điện thoại. Trong lịch sử, bấm **Xem** để đọc SKU, mã lô, thời gian và người thao tác; các cột đơn hàng/người thao tác có thể bật trong **Quản lý cột**. Lịch sử chỉ cho xem.

1. Vào **Kho → Lô hàng**, tìm bằng tên sản phẩm, màu hoặc mã hàng.
2. Mở **Nhập / xuất**, đối chiếu tên/màu, mã lô và hạn dùng.
3. Chọn **Nhập thêm hàng**, **Xuất ngoài đơn** hoặc **Hàng hỏng**; luôn nhập số lượng dương. Ví dụ xuất 5 từ tồn 20: điền **5**, tồn dự kiến **20 → 15**.
4. Nhập ghi chú và lưu. Thông báo cho biết tồn thực tế sau lưu; con số xem trước chỉ tham khảo vì người khác có thể đang thao tác cùng lô.

Đơn bán hàng đã tự trừ kho khi xác nhận, không xuất tay thêm lần nữa. **Điều chỉnh tăng / giảm** chỉ dành cho chủ shop; nhập phần chênh lệch, không phải số tồn cuối cùng. Hoàn hàng của đơn xử lý tại đơn đó.

## Thêm sản phẩm và màu/phiên bản

1. Vào **Sản phẩm → Tạo**. Form tạo mới ưu tiên desktop: nội dung, ảnh và bảng phiên bản ở cột chính; trạng thái và phân loại ở cột bên.
2. Nhập tên, kéo thả nhiều ảnh và đổi thứ tự nếu cần; ảnh đầu tiên là ảnh chính. Tối đa 20 ảnh, mỗi ảnh 5 MB và 16 triệu pixel. Trong bảng phiên bản, nhập màu/quy cách, giá và chọn ảnh; để trống SKU để tự sinh theo đường dẫn. Sản phẩm chỉ một loại dùng dòng “Mặc định”.
3. **Thêm phiên bản**, **Nhân bản phiên bản** và **Áp dụng giá cho tất cả** giúp nhập nhiều màu cùng lượt. Nhân bản không sao chép SKU hoặc yêu cầu nhập kho. Nút **Nhập kho / thông tin thêm** ở mỗi dòng mở mã lô, số lượng, hạn dùng, giá nhập, barcode, giá vốn, khối lượng và thuộc tính. **Áp dụng vào phiên bản** chỉ giữ dữ liệu trên form, chưa ghi kho.
4. Mô tả, cách dùng và thành phần tách thành tab; đường dẫn và số công bố ở **Thông tin bổ sung**. **Lưu nháp** chỉ cần tên nếu chưa điền phiên bản. **Lưu và xuất bản** yêu cầu thương hiệu/danh mục đang bật, ít nhất một ảnh và một phiên bản hoạt động có giá. Chưa nhập tồn vẫn được xuất bản, website hiển thị hết hàng. Sản phẩm, ảnh, SKU, lô và lịch sử nhập được lưu cùng một lượt; nếu lỗi thì không để lại sản phẩm hoặc lô dở dang. Gửi lại lượt đã lưu sẽ báo đã lưu, không tạo thêm sản phẩm.
5. Bấm **Xem trên website** để kiểm tra. Nếu thương hiệu/danh mục đang tắt hoặc chưa có phiên bản hoạt động, sửa nguyên nhân tương ứng; bật riêng sản phẩm chưa đủ.

**Điểm nổi bật** có trên cả trang tạo và sửa. Nhập **Hiệu ứng**, **Độ che phủ** hoặc **Dung tích** nếu phù hợp. Dữ liệu đã lưu cho ba mục này tự hiện trong các ô tương ứng. Có thể xóa một giá trị bằng cách để trống ô rồi lưu. Với dung tích thay đổi theo phiên bản, để trống Dung tích của sản phẩm và điền quy cách ở từng phiên bản. Các thuộc tính khác vẫn nhập ở **Thông số bổ sung**.

Trang sửa vẫn giữ **Hoàn tất sản phẩm**, **Quản lý phiên bản**, **Thêm ảnh** và **Nhập hàng** cho các lần cập nhật sau. Checklist ở trang sửa phản ánh dữ liệu đã lưu; thiếu ảnh ở sản phẩm cũ là nhắc hoàn thiện, không thay đổi điều kiện bán của dữ liệu cũ. Hết hàng là trạng thái riêng. Ô chọn hàng trong đơn/kho/ảnh tìm bằng tên, màu hoặc mã, có ảnh nhỏ, giá và tồn còn hạn.

Form tạo mới không thêm migration hoặc biến môi trường. Rollback mã bằng bản triển khai trước, giữ nguyên sản phẩm/lô đã tạo vì dùng schema hiện có. Kiểm tra tạo nhiều SKU/ảnh, nhập lô, quyền, validation, gửi lặp và rollback bằng `MYA_PRODUCT_CREATION_TEST=1 php tools/product-creation-smoke.php` **trên DB cô lập**; bài dùng storage tạm riêng và tự dọn. CI đã khai báo bài này trong stack dữ liệu dùng một lần; không dùng cờ kiểm thử trên môi trường thật.

## Ảnh thư viện và ảnh swatch / khi sử dụng

Form tạo có phần **Ảnh swatch / khi sử dụng** riêng (không bắt buộc), tối đa một ảnh. Ở trang sửa, mở tab **Ảnh swatch / khi sử dụng** để thêm/sửa/gỡ và ghi rõ màu hoặc phiên bản được minh họa. Ảnh trong tab **Ảnh sản phẩm** tiếp tục là thư viện, sắp xếp theo thứ tự. Thêm ảnh thứ hai vào thư viện không tự làm ảnh đó xuất hiện cạnh thông tin sản phẩm. Chưa có ảnh sử dụng thì vùng này ẩn; không lấy ảnh khác làm thay thế. Có thể dùng cùng ảnh cho gallery và ảnh sử dụng bằng hai liên kết tới cùng object; gỡ một liên kết không xóa object đang được dùng.

Đợt dữ liệu local ngày 20/11: 24 sản phẩm có tổng 64 ảnh gallery (2–4 ảnh mỗi sản phẩm); 17 sản phẩm có ảnh sử dụng đã đối chiếu nguồn, 7 sản phẩm chưa gán. Đây là dữ liệu phục vụ demo với giá/tồn mẫu đã được duyệt, không phải xác nhận tồn kho bán hàng thật.

Triển khai cần chạy migration vai trò ảnh **trước** mã mới; bản cũ vẫn đọc được schema có thêm cột. Rollback mã trước rồi mới rollback schema nếu cần; không xóa object để rollback. Regression backend nằm trong `product-creation-smoke.php` (DB cô lập, storage giả lập); frontend nằm trong `tools/check-catalog.mjs`. Ảnh sử dụng và thumbnails dùng tối ưu Next Image, không ưu tiên tải ảnh sử dụng; hộp ảnh lớn tiếp tục tải code khi mở. Chưa có số đo Lighthouse cho thay đổi này.

## Tư vấn, đánh giá, mã giảm giá và nội dung

- Tư vấn: **Nhận tư vấn**, sau đó **Xem và xử lý** để đọc nội dung, ghi chú và cập nhật trạng thái. Nhân viên chỉ xử lý yêu cầu được giao theo quyền hiện có.
- Đánh giá: **Duyệt / phản hồi**. Bật hiển thị để khách thấy đánh giá; phản hồi shop xuất hiện cùng đánh giá đã duyệt. Cột **Ảnh** cho biết khách có đính ảnh không; xem ảnh trong form trước khi duyệt vì ảnh hiện công khai ngay khi đánh giá được duyệt. Không sửa sao/nội dung thay khách.
- **Mã giảm giá**: chọn giảm theo phần trăm hoặc số tiền; đọc ví dụ giảm trên đơn 200.000 đ. Trần giảm, đơn tối thiểu, giới hạn tổng và mỗi khách là các điều kiện khác nhau. Khách chưa đăng nhập không dùng mã.
- Banner: chọn **Mở một sản phẩm**, **Mở một danh mục**, **Nhập đường dẫn** hoặc **Chỉ xem ảnh**. Chọn bằng tên, hệ thống tự tạo đường dẫn. Banner cũ khi mở sửa vẫn giữ đường dẫn hiện có. Bật banner sẽ thay banner đang hoạt động tại cùng vị trí/danh mục.

## Báo cáo và nhập CSV

Tổng quan/báo cáo có nút **Hôm nay**, **7 ngày**, **Tháng này**, tính theo giờ Việt Nam. “7 ngày” gồm hôm nay và sáu ngày trước. Chỉ số hiện tại và giá trị đơn đã giao theo kỳ có ý nghĩa khác nhau; không phải tiền đã thu hay lợi nhuận.

Ở **Báo cáo và xuất CSV**, chọn loại và khoảng ngày rồi **Tạo báo cáo CSV**. Chờ mục file gần đây chuyển sang sẵn sàng và tải file để mở bằng Excel. Nếu tạo file thất bại, kiểm tra lựa chọn rồi tạo yêu cầu mới. Xuất thông tin liên hệ vẫn cần lý do và xác nhận mật khẩu; quyền và thời hạn tải không thay đổi.

Ở **Nhập sản phẩm CSV**, làm theo hướng dẫn: tải mẫu → điền dữ liệu → tải lên → kiểm tra → nhập. Các quy định định dạng/giới hạn nằm trong phần hướng dẫn chi tiết. Đây là luồng tạo mới, không phải cập nhật sản phẩm cũ.

## Kiểm chứng form tạo sản phẩm ngày 20/11/2026

`product-creation-smoke.php` và `admin-smoke.php` đạt trên DB PostgreSQL cô lập; ảnh dùng disk local tạm thay S3. Đã kiểm Livewire upload, nhiều SKU, nhập kho, nhân bản, áp giá, validation, quyền, gửi lặp, rollback và hồi quy trang sửa. PHP syntax, biên dịch Blade và quét secret cho file đã được Git theo dõi đạt.

Đã kiểm Chrome ở 1920, 1440 và 390 px: không tràn ngang trang; bảng phiên bản cuộn riêng trên màn hình hẹp. Thao tác nhân bản, áp giá, mở/đóng modal bằng Escape, Tab, lỗi thiếu tên và lưu nháp qua trình duyệt đạt. Chưa chạy CI đầy đủ/build image production, axe/Safari hoặc upload tới MinIO thật trong lượt này. Các kết quả bên dưới là lịch sử, không phải các bài vừa chạy lại.

## Ghi chú kỹ thuật và kiểm chứng ngày 16/10/2026

Thực hiện trên nhánh `feature/admin-de-su-dung`. Không thêm package, migration hay thay đổi cấu trúc DB. Không bật điểm thưởng, thanh toán hoặc luồng liên hệ ngoài hệ thống.

- `OrderService::settleShipping`: kiểm quyền admin hiện tại, khóa đơn mới, kiểm revision, chỉ đổi phí/trạng thái phí/tổng, ghi lịch sử và audit; giữ snapshot, giảm giá, kho và lượt mã.
- `InventoryService::moveUnits`: xác thực số lượng dương và hướng thao tác phía server, gọi luồng kho có khóa/chống trùng hiện có.
- `CatalogChoices`: tìm tối đa 30 kết quả, tải trước quan hệ và ảnh đại diện, escape tên khi hiển thị HTML; ảnh dùng endpoint quản trị có quyền.
- `BannerDestination`: xác thực đối tượng/URL trước khi lưu `link_url`. Hai ô lựa chọn hỗ trợ không tạo cột DB mới.

Các lệnh kiểm tra local (dữ liệu thử được rollback; ảnh thử được dọn):

```sh
docker compose exec -T php php tools/admin-usability-smoke.php
docker compose exec -T php php tools/admin-smoke.php
docker compose exec -T php php tools/order-smoke.php
docker compose exec -T php php tools/catalog-smoke.php
docker compose exec -T php php tools/promotions-smoke.php
docker compose exec -T php php tools/reports-smoke.php
docker compose exec -T php php tools/admin-page-smoke.php
```

Đã chạy đạt các bộ kiểm tra đơn hàng, catalog/CSV, mã giảm giá/tư vấn/đánh giá, báo cáo và form quản trị. Bộ UX riêng kiểm snapshot phí, phí 0, revision cũ, quyền staff, thao tác trùng, tồn âm, chọn hàng có ký tự HTML, checklist public, banner và lối tắt ngày.

**Chưa nghiệm thu bằng người dùng thật hoặc bố cục mobile/keyboard.** Trình duyệt tự động bị timeout ở môi trường này. Kiểm tra render/Livewire và HTTP không thay thế kiểm tra trực quan. Dùng các tình huống U5 ở [kế hoạch](admin-usability-plan.md#9-nghiệm-thu-và-kiểm-thử) để chủ shop dùng thử, ghi các điểm phải hỏi hoặc khó tìm.
