# Giai đoạn 5: Dashboard, báo cáo và CSV (điểm thưởng hoãn)

Đăng nhập `/admin`. Dashboard tại `/admin` hiển thị số đơn theo trạng thái hiện tại, SKU tồn thấp, lô sắp/hết hạn và tư vấn đang chờ trong quyền của người xem. Admin còn có tổng **giá trị đơn đang ở trạng thái `delivered`**, tổng giảm giá, phí giao, bảng theo ngày giao, số đơn hoàn theo lịch sử và 10 SKU giao nhiều nhất. Số lượng SKU cộng các dòng bị tách theo lô. Đơn đã chuyển `returned` bị loại khỏi giá trị giao; lượt coupon tiêu thụ vẫn được thống kê dù đơn sau đó hủy/hoàn. Dữ liệu này không đại diện tiền thực thu hay lợi nhuận vì hệ thống không có thanh toán/chi phí đầy đủ.

Admin và staff chọn khoảng ngày trên Dashboard theo giờ Việt Nam (tối đa 366 ngày). Biểu đồ diễn biến đơn đếm lượt ghi trong `order_status_history` cho các trạng thái mới, xác nhận, giao và hoàn; một đơn có thể được đếm ở nhiều trạng thái trong cùng kỳ. Khoảng tối đa 31 ngày hiển thị theo ngày, 32–120 ngày theo tuần, dài hơn theo tháng. Số đếm đơn chờ xử lý và hai biểu đồ cảnh báo kho là ảnh chụp trạng thái hiện tại nên không đổi theo bộ lọc ngày. Kho chỉ tính tồn còn hạn của SKU đang bán; lô đã hết hạn được tách khỏi lô sắp hết hạn.

Admin còn thấy biểu đồ giá trị đơn đã giao theo `delivered_at` và biểu đồ top 10 SKU theo số lượng `order_items` đã giao; các dòng tách lô được cộng lại theo SKU. Đơn đã chuyển `returned` bị loại khỏi giá trị giao và top SKU. Staff chỉ nhận dữ liệu vận hành, không nhận query/DTO giá trị đơn, bảng theo ngày giao hoặc top SKU. Các biểu đồ dùng HTML/CSS/SVG sẵn có, không thêm thư viện biểu đồ hay dữ liệu mẫu.

Vào `/admin/reports` để xuất CSV. Admin có: đơn đã giao theo ngày giao, toàn bộ đơn theo ngày tạo, đơn kèm liên hệ, lịch sử kho, đánh giá, lượt coupon và nhật ký quản trị. Staff chỉ xuất lịch sử kho vận hành, không có giá nhập/vốn. Bộ lọc ngày dùng ngày tạo cho đơn thường/review/kho/audit, ngày giao cho đơn đã giao, ngày tiêu thụ cho coupon. Lọc trạng thái áp dụng cho đơn thường, SKU áp dụng cho đơn/kho. File tối đa **50.000 dòng hoặc 50 MiB**, khoảng ngày tối đa 366 ngày. Với tập lớn hơn, chia khoảng ngày hoặc SKU.

Xuất nhiều thông tin liên hệ chỉ admin làm được, phải nhập mục đích ít nhất 10 ký tự và mật khẩu hiện tại; hệ thống ghi audit lúc yêu cầu và lúc tải. Các CSV khác cũng ghi audit. Form không lưu mật khẩu. Mọi cột chuỗi có thể bị Excel hiểu là công thức đều được thêm dấu nháy đơn ở đầu; số lượng âm thực vẫn là kiểu số. CSV UTF-8 BOM, giờ Việt Nam. Không xuất ghi chú nội bộ, giá vốn/nhập, điểm thưởng hoặc khóa bí mật.

Horizon xử lý file ở hàng đợi. Chỉ tài khoản yêu cầu, còn đang hoạt động và còn quyền của loại xuất, mới xem/tải được; đường tải cần session admin, kiểm tra lại quyền trên từng request, stream qua Laravel, không có URL object trực tiếp. File ở disk `private_exports` và job xóa sau 30 phút kể từ lúc hoàn tất. Nếu job dọn thất bại, nên đặt lifecycle tự xóa object prefix `exports/` sau 1 ngày ở bucket. MinIO local dùng bucket `mya-exports` riêng tư, tạo bằng `make install` hoặc `docker compose exec php php artisan storage:initialize`. **Production phải cấu hình `AWS_EXPORT_BUCKET` là bucket riêng, không gắn public domain**, khác `AWS_BUCKET` ảnh; ứng dụng từ chối tạo export nếu hai bucket trùng nhau. Cấp quyền private read/write/delete cho bucket export, tạo bucket trước khi chạy. Không mở public bucket hoặc link tải bằng chữ ký.

Thử trên local:

```sh
docker compose exec -T php php artisan route:list --path=admin/report
docker compose exec -T php php artisan view:cache
docker compose exec -T php php tools/reports-smoke.php
```

Smoke dùng transaction rollback cho dữ liệu DB và xóa object CSV thử. Nó kiểm đơn giao/hoàn, tách lô, quyền staff/admin, render Filament, CSV chống công thức, mật khẩu, quyền tải và hết hạn. Giai đoạn này **không thêm migration, bảng hoặc package**: Đây là số liệu lúc triển khai báo cáo; tổng cấu trúc hiện hành nằm ở [database](database-complete.md). `users.loyalty_points` và `loyalty_transactions` chỉ là schema; chưa cộng/trừ điểm, chưa có cấu hình tỷ lệ/M1 điểm/M2 snapshot. Checkout website đã nối API; phí giao pending phải chốt trước confirmed, và CSV ghi rõ phí chưa xác định.
