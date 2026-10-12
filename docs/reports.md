# Giai đoạn 5: Dashboard, báo cáo và CSV (điểm thưởng hoãn)

Đăng nhập `/admin`. Dashboard tại `/admin` hiển thị số đơn theo trạng thái hiện tại, SKU tồn thấp, lô sắp/hết hạn và tư vấn đang chờ trong quyền của người xem. Admin còn có tổng **giá trị đơn đang ở trạng thái `delivered`**, tổng giảm giá, phí giao, bảng theo ngày giao, số đơn hoàn theo lịch sử và 10 SKU giao nhiều nhất. Số lượng SKU cộng các dòng bị tách theo lô. Đơn đã chuyển `returned` bị loại khỏi giá trị giao; lượt coupon tiêu thụ vẫn được thống kê dù đơn sau đó hủy/hoàn. Dữ liệu này không đại diện tiền thực thu hay lợi nhuận vì hệ thống không có thanh toán/chi phí đầy đủ.

Admin chọn khoảng ngày trên Dashboard theo giờ Việt Nam. Giá trị dùng `delivered_at`, còn đơn hoàn dùng mốc trong `order_status_history`. Tối đa 366 ngày. Các số đếm vận hành không đổi theo bộ lọc ngày. Staff chỉ nhận số đếm vận hành; query và dữ liệu tài chính không được gửi cho staff.

Vào `/admin/reports` để xuất CSV. Admin có: đơn đã giao theo ngày giao, toàn bộ đơn theo ngày tạo, đơn kèm liên hệ, lịch sử kho, đánh giá, lượt coupon và nhật ký quản trị. Staff chỉ xuất lịch sử kho vận hành, không có giá nhập/vốn. Bộ lọc ngày dùng ngày tạo cho đơn thường/review/kho/audit, ngày giao cho đơn đã giao, ngày tiêu thụ cho coupon. Lọc trạng thái áp dụng cho đơn thường, SKU áp dụng cho đơn/kho. File tối đa **50.000 dòng hoặc 50 MiB**, khoảng ngày tối đa 366 ngày. Với tập lớn hơn, chia khoảng ngày hoặc SKU.

Xuất nhiều thông tin liên hệ chỉ admin làm được, phải nhập mục đích ít nhất 10 ký tự và mật khẩu hiện tại; hệ thống ghi audit lúc yêu cầu và lúc tải. Các CSV khác cũng ghi audit. Form không lưu mật khẩu. Mọi cột chuỗi có thể bị Excel hiểu là công thức đều được thêm dấu nháy đơn ở đầu; số lượng âm thực vẫn là kiểu số. CSV UTF-8 BOM, giờ Việt Nam. Không xuất ghi chú nội bộ, giá vốn/nhập, điểm thưởng hoặc khóa bí mật.

Horizon xử lý file ở hàng đợi. Chỉ tài khoản yêu cầu, còn đang hoạt động và còn quyền của loại xuất, mới xem/tải được; đường tải cần session admin, kiểm tra lại quyền trên từng request, stream qua Laravel, không có URL object trực tiếp. File ở disk `private_exports` và job xóa sau 30 phút kể từ lúc hoàn tất. Nếu job dọn thất bại, nên đặt lifecycle tự xóa object prefix `exports/` sau 1 ngày ở bucket. MinIO local dùng bucket `mya-exports` riêng tư, tạo bằng `make install` hoặc `docker compose exec php php artisan storage:initialize`. **Production phải cấu hình `AWS_EXPORT_BUCKET` là bucket riêng, không gắn public domain**, khác `AWS_BUCKET` ảnh; ứng dụng từ chối tạo export nếu hai bucket trùng nhau. Cấp quyền private read/write/delete cho bucket export, tạo bucket trước khi chạy. Không mở public bucket hoặc link tải bằng chữ ký.

Thử trên local:

```sh
docker compose exec -T php php artisan route:list --path=admin/report
docker compose exec -T php php artisan view:cache
docker compose exec -T php php tools/reports-smoke.php
```

Smoke dùng transaction rollback cho dữ liệu DB và xóa object CSV thử. Nó kiểm đơn giao/hoàn, tách lô, quyền staff/admin, render Filament, CSV chống công thức, mật khẩu, quyền tải và hết hạn. Giai đoạn này **không thêm migration, bảng hoặc package**: DB giữ 29 bảng, 1 view, 12 migration. `users.loyalty_points` và `loyalty_transactions` chỉ là schema; chưa cộng/trừ điểm, chưa có cấu hình tỷ lệ/M1 điểm/M2 snapshot. Public Next.js checkout vẫn là việc sau.
