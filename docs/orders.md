# Quản lý đơn hàng — giai đoạn 2

**Cập nhật giai đoạn 4:** coupon đã bật cho customer hoạt động, quote lúc new/consume lúc confirmed; guest không dùng, không cộng giảm tay. Các mô tả coupon OFF dưới đây là trạng thái giai đoạn 2; trạng thái hiện tại xem [promotions.md](promotions.md). Điểm vẫn OFF.

Cập nhật 12/10/2026. Trang dùng ngay: http://localhost:8080/admin/orders. Admin và staff hoạt động đều được vận hành đơn. Đã có cả form tạo đơn nội bộ và checkout/API đặt hàng từ Next.js; xem [tích hợp](fe-be-integration.md). Đơn website có thể chờ chủ shop chốt phí giao; hướng dẫn thao tác hiện tại ở [admin-usability.md](admin-usability.md). Không có thanh toán hoặc Zalo.

## Danh mục và điều kiện được bán (18/10/2026)

Catalog, báo giá/đặt hàng website, tạo đơn nội bộ và xác nhận đơn dùng chung `Product::availableForSale()`: sản phẩm và thương hiệu (nếu có) phải hoạt động; danh mục trực tiếp và cha (nếu có) phải hiển thị theo `Category::visibleOnStorefront()`. Cây hiện tại có tối đa hai cấp. Sản phẩm không gắn danh mục/thương hiệu vẫn hợp lệ; SKU phải hoạt động, kho được kiểm tra riêng.

Tắt cha sẽ chặn cả sản phẩm trong danh mục con, kể cả giỏ/báo giá có từ trước. Tắt danh mục con hoặc danh mục gốc cũng chặn tạo mới và xác nhận. Khi bị từ chối, đơn vẫn Mới; transaction hoàn tác toàn bộ phân bổ lô, tồn kho, lượt coupon và lịch sử. Bật lại danh mục cho phép tiếp tục nếu các điều kiện còn lại vẫn hợp lệ.

Điều chỉnh dòng đã có giữ snapshot giá/tên/ảnh cũ; xác nhận luôn kiểm lại điều kiện được bán. Retry bằng cùng khóa và cùng nội dung của đơn website đã lưu vẫn trả đơn cũ dù danh mục hiện đã tắt, để khách khôi phục kết quả mà không tạo thêm đơn. Thay đổi này không cần migration.

## Cách dùng

1. Tạo sản phẩm/SKU và nhập lô ở các mục catalog/kho hiện có. SKU phải hoạt động, có giá; xác nhận đơn cần đủ hàng còn hạn. Staff nhận lô mới không cần biết giá nhập; giá chưa ghi nhận là 0, admin bổ sung sau.
2. Vào **Bán hàng → Đơn hàng → Tạo đơn nội bộ**. Có thể chọn tài khoản customer qua tìm kiếm, hoặc để trống cho guest. Điền người nhận/địa chỉ, SKU, số lượng và phí giao. Giá server lấy từ DB, SKU trùng được gộp, không nhập tổng tiền. Chỉ admin được giảm giá tay.
3. Lưu tạo đơn **Mới**. Đơn chưa giữ hàng, hai đơn mới có thể cùng muốn mua lượng tồn cuối. Danh sách cảnh báo nếu tổng số lượng trong các đơn Mới vượt tồn còn hạn theo SKU. Tab/badge Mới cập nhật; trang danh sách kiểm tra mỗi 20 giây và thông báo khi số đơn mới tăng.
4. Mở chi tiết: liên hệ đầy đủ, hàng mua, tổng tiền, phân bổ lô và lịch sử. Mỗi lần mở trang tự ghi audit truy cập liên hệ; hydrate không ghi lặp. Danh sách che số điện thoại, không có địa chỉ đường đầy đủ.
5. Nhấn **Xác nhận đơn**: kiểm tra đủ hàng còn hạn, trừ kho FEFO theo hạn dùng → thời gian nhận → ID. Nếu thiếu bất kỳ SKU nào, toàn bộ transaction rollback, đơn vẫn Mới. Sau xác nhận khóa liên hệ/dòng/tiền.
6. Tiếp tục **Bắt đầu đóng gói → Đã gửi hàng → Đã giao thành công**. Khi giao có thể nhập đơn vị/mã vận đơn; thời điểm giao/đã giao do server ghi. Không nhảy trạng thái tùy ý.
7. **In phiếu giao** mở trang HTML riêng; bấm In hoặc Ctrl+P. Các dòng cùng SKU và snapshot giá được gộp, không hiển thị giá vốn hoặc ghi chú nội bộ. Phiếu yêu cầu phiên đăng nhập và có audit.

## Sửa, hủy và hoàn

- Đơn website ghi nhận phương thức khách chọn và hiển thị trong thông tin nhận hàng và phiếu in. Shop xác nhận cách giao khi liên hệ chốt phí. Đơn cũ hiển thị **Chưa ghi nhận**.
- Khi đơn Mới: staff/admin được sửa liên hệ; admin có action **Điều chỉnh đơn** để đổi SKU/số lượng/phí giao/giảm tay, bắt buộc lý do. Bấm **Xem tổng tiền mới**, đối chiếu rồi lưu. SKU đã có giữ snapshot giá/tên/ảnh cũ; SKU thêm lấy giá hiện tại. Nếu đơn bị người khác sửa, từ chối lưu form cũ.
- Ghi chú nội bộ tách khỏi action sửa liên hệ và khỏi phiếu khách, dùng được ở mọi trạng thái.
- Hủy Mới: cần lý do, không hoàn kho vì chưa trừ. Hủy Đã xác nhận/Đang đóng gói: hoàn đúng lô đã trừ. Không hủy đơn đã gửi đi.
- Hoàn Đang giao/Đã giao: phải xác nhận **đã nhận đủ toàn bộ hàng về shop**, có lý do. V1 chỉ hoàn toàn bộ đơn. Nhập số đã mở/hỏng theo từng lô để loại khỏi tồn bán lại; hàng hết hạn tự ghi return và damaged cùng transaction. Hàng chưa về chỉ ghi chú, không nhấn nhận hoàn.
- Xác nhận/đóng gói hàng loạt có transaction riêng cho mỗi đơn, báo số thành công và lỗi từng mã đơn. Không bulk giao thành công hoặc nhận hoàn.
- Không xóa đơn, sửa log, CRUD tổng tiền hay gõ return/sale tùy ý từ kho. Nhập/xuất/hỏng dùng action kho, adjust kho chỉ admin.
- Lô đã phát sinh khóa SKU/mã lô/ngày sản xuất/hạn dùng/ngày nhận; admin vẫn bổ sung giá nhập. Chỉnh ngày của lô có lịch sử cần action đối soát riêng ở bước hoàn thiện kho, tránh gia hạn hàng hết hạn qua CRUD.

## Cấu trúc và giới hạn

Migration mới duy nhất: `2026_10_12_000000_add_inventory_operation_key.php` thêm `inventory_movements.operation_key VARCHAR(160) UNIQUE NOT NULL`, backfill cũ bằng `legacy:inventory:<id>`. Không thay đổi lượng tồn/delta cũ, không thêm bảng. DB vẫn **28 bảng, 1 view**, tổng **11 migration**. Bản sao lưu trước giai đoạn này nằm ở `.local-backups/pre-orders-20261012.dump`, không commit.

Đây là số liệu cuối giai đoạn 2. Giai đoạn 3 thêm shop_settings thành 29 bảng/1 view; hiện có 20 file migrations, thiết kế sau áp dụng đủ là 32 bảng/1 view. Xem [database-complete.md](database-complete.md).

OrderService tạo/sửa/điều chỉnh; OrderStatusService chuyển trạng thái; InventoryService ghi movement và tồn cùng transaction. Tạo có idempotency UUID, serialize cùng key trước insert; chuyển có expectedStatus và row lock. Các command trừ/hoàn kho dùng operation_key ổn định. Form kho giữ key cho retry; nhập lô mới từ UI yêu cầu số lượng tối thiểu 1.

Khóa lô theo ID ổn định rồi mới chọn FEFO; không dùng float tính tiền. Snapshot ảnh dùng endpoint có quyền theo đơn/item, không phát credentials hay URL MinIO nội bộ. Phiếu và chi tiết escape nội dung. Audit ghi thay đổi tài chính before/after và field liên hệ, không log PII hoặc mật khẩu.

Mã giảm giá đã triển khai cho customer hoạt động: quote khi new, tiêu lượt khi confirmed, không hoàn lượt sau xác nhận. Guest không dùng mã; điểm vẫn tắt. Đơn legacy có điểm cần đối soát, không tự bỏ điểm. Xem [promotions.md](promotions.md).

Danh sách đơn dùng badge/tab và toast khi đang mở. Khi cấu hình email nhận thông báo, đơn mới từ website còn được gửi qua Horizon sau khi lưu. Tab **Mới** là nơi kiểm tra các đơn chờ xử lý. Hoàn từng phần và bảng returns chưa triển khai. Checkout Next.js và báo cáo/CSV đã có. Xem [cấu hình email và tích hợp](fe-be-integration.md) và [báo cáo](reports.md).

## Kiểm chứng

**Lần kiểm tra 18/10/2026 — điều kiện danh mục:** chạy trên image PHP build từ nhánh sửa, PostgreSQL 16.10 và Redis 7.4.6 tạm riêng, không dùng DB/Redis ứng dụng. Mã trước sửa tái hiện lỗi chấp nhận báo giá khi cha tắt. Sau sửa, PHP syntax của 5 file thay đổi và `tools/storefront-smoke.php`, `tools/order-smoke.php`, `tools/storefront-http-smoke.php` đều đạt. Đã kiểm cha/con/gốc tắt, báo giá cũ, tạo nội bộ, xác nhận, rollback đơn nhiều SKU, bật lại, snapshot và retry đơn đã lưu. Fixtures rollback; container/network/volume và image test được dọn sau chạy. Không kiểm browser/production trong lần này.

Các lệnh và kết quả còn lại trong mục này là hướng dẫn/kết quả từ giai đoạn 2, không phải toàn bộ lệnh đã chạy lại ngày 18/10. Khi kiểm tra có ghi, ưu tiên môi trường tạm riêng theo [quy tắc backend](../backend/AGENTS.md).

```powershell
docker compose exec php php tools/order-smoke.php
docker compose exec php php tools/admin-smoke.php
docker compose exec php php tools/foundation-smoke.php
docker compose exec php php artisan migrate:status
```

Smoke dùng transaction/rollback, không để lại đơn mẫu. Đã kiểm tra form Livewire tạo/xác nhận/sửa liên hệ/preview/điều chỉnh/bulk; giá snapshot, FEFO nhiều lô, thiếu hàng rollback, chống retry, hủy/hoàn/hỏng/hết hạn, quyền và PII audit, phiếu qua HTTP có đăng nhập. Test dùng harness có sẵn, không cài package.

`scripts/verify-database.ps1` tạo DB tạm tên ngẫu nhiên, migrate/rollback/reapply, kiểm constraints và hai process xác nhận tranh 5 hàng; hai command phải cùng bị chặn ở lock rồi mới được thả. Script từ chối DB thật và tự dọn DB tạm. Không chạy migrate:fresh/rollback trên DB ứng dụng.

Seeder đơn mẫu đã được gỡ. Tạo đơn mới qua website hoặc giao diện quản trị sau khi có sản phẩm và tồn kho.

## Sáu đơn dùng thử local — 20/11/2026

Đã tạo riêng qua trình duyệt tại `http://localhost:3000/dat-hang`: thêm giỏ, chọn địa chỉ đã lưu, kiểm tra đơn rồi xác nhận. Phí ban đầu là `pending`; sau đó dùng `OrderService::settleShipping` và `OrderStatusService::transition` với actor admin để chốt phí/chuyển trạng thái, không ghi trực tiếp trạng thái, tổng tiền hoặc tồn kho vào DB.

| Mã đơn | Khách mẫu | Trạng thái cuối | Mã ưu đãi | Phí giao | Tổng tiền |
|---|---|---|---|---|---|
| `MYA-413107A436E34F10863B36E1` | Minh Anh | Mới | Không | Chưa chốt | 358.000 ₫, chưa gồm phí giao |
| `MYA-81AB6847D1F8D6E61ECA3A94` | Minh Anh | Đã xác nhận | `MYA10`, giảm 50.000 ₫ | 20.000 ₫ | 518.000 ₫ |
| `MYA-07F4D8C9F9489E8DE3A8F5CE` | Hoàng Nam | Đang đóng gói | `MYA30K`, giảm 30.000 ₫ | 30.000 ₫ | 468.000 ₫ |
| `MYA-EB0CA48AEBE85C70AA12EC98` | Hoàng Nam | Đang giao | Không | 30.000 ₫ | 548.000 ₫ |
| `MYA-31AF5BD231836B2AEAEDE894` | Minh Anh | Đã giao | `MYA15`, giảm 100.000 ₫ | 20.000 ₫ | 967.000 ₫ |
| `MYA-5E5D261A457F7F05852397D5` | Hoàng Nam | Đã hủy sau xác nhận | `MYA10`, giảm 50.000 ₫ | 30.000 ₫ | 538.000 ₫, chỉ giữ snapshot đơn hủy |

- Dùng 12 SKU khác nhau từ bốn thương hiệu, tổng 13 đơn vị trong sáu đơn. Phí 20.000–30.000 ₫ chỉ là phí mẫu trên từng đơn, không thay chính sách/bảng phí của shop. Ghi chú người nhận và vận chuyển đều là dữ liệu dùng thử, không gửi hàng, không tích hợp đơn vị vận chuyển hoặc thanh toán. Không gửi thông báo email: cấu hình người nhận đơn mới của shop đang trống tại lúc tạo.
- Tạo đơn Mới chưa trừ kho/tiêu mã. Năm đơn được xác nhận ghi xuất tổng 11 đơn vị; đơn hủy hoàn đúng hai đơn vị. Tồn giảm ròng **480 → 471**, khớp từng lô và movement. Một đơn cũ giữ nguyên; tổng DB sau đợt này là bảy đơn, mỗi khách mẫu có ba đơn.
- Ghi bốn lượt mã thật qua bước xác nhận: `MYA10` hai lượt (mỗi khách một), `MYA30K` một và `MYA15` một. Hủy sau xác nhận giữ lượt đã tiêu. Vì hạn mức mỗi khách là một, nhập lại `MYA10` bằng hai khách này sẽ bị từ chối đúng quy tắc; Minh Anh còn có thể thử `MYA30K`, Hoàng Nam còn có thể thử `MYA15` nếu đạt ngưỡng đơn.
- Đơn Đã giao có hai sản phẩm và hiển thị form đánh giá; chưa gửi đánh giá trong đợt này. `ReportService` ngày 20/11 trả một đơn đã giao, giá trị 967.000 ₫, bốn lượt mã và hai SKU trong danh sách giao nhiều nhất. Đây là giá trị đơn mẫu đã giao, không phải tiền thanh toán thực nhận.
- Manifest trước/sau và ID bản ghi được giữ ngoài Git trong storage đang mount tại `backend/storage/app/order-demo-20261120/` và `.local-backups/order-demo-20261120/`. Không có seeder/script nạp lại trong repository; merge mã nguồn không tạo các đơn này ở môi trường khác. Hoàn tác tài liệu không hoàn tác dữ liệu; không xóa đơn, movement hay lượt coupon để đưa số liệu về cũ. Việc dọn/khôi phục dữ liệu cần phương án được duyệt riêng và giữ lịch sử nghiệp vụ.

Kiểm chứng ngày 20/11/2026:

- Chrome checkout desktop đạt **96/96** phép kiểm, tạo sáu đơn 201 và mở đúng trang xác nhận; quote đối chiếu đúng mức giảm/trần giảm, tiền hàng và phí pending của sáu đơn. Không gặp lỗi JavaScript hoặc phản hồi API lỗi.
- Kiểm service đạt **103/103** phép kiểm: chặn xác nhận khi chưa chốt phí, chốt lại cùng phí không thêm lịch sử, xác nhận lặp không trừ kho/tiêu mã lần hai, hoàn đủ kho khi hủy và giữ lượt mã; đối chiếu snapshot, history, từng lô và đơn cũ.
- Kiểm hiển thị sau chuyển trạng thái ở 390 × 844 và 1440 × 900 đạt **60/60**: mỗi khách thấy đúng ba đơn, trạng thái/tổng/ảnh/lịch sử khớp, truy cập đơn khách khác trả 404 theo cả hai chiều, không tràn ngang, không có `pageerror`, 429 hoặc 5xx. Phép kiểm ảnh đầu tiên đọc trước khi ảnh tải lười vào màn hình; kiểm lại có cuộn và chờ ảnh tải thì đạt, không sửa mã ứng dụng.
- Audit DB đạt **14/14** nhóm; giỏ của hai khách trống sau checkout. Không chạy lại lint/type/build/CI vì chỉ đổi dữ liệu local và tài liệu, không có migration.
- Chưa kiểm thao tác chốt phí/chuyển trạng thái bằng trình duyệt admin (đã thực hiện qua service quản trị), Safari iOS, email thật, gửi/duyệt đánh giá, hoàn sau giao hoặc thao tác đồng thời trong đợt này.

Điểm UX còn mở: chốt phí ghi thêm một history `new` với ghi chú chốt phí, nhưng DTO khách chỉ trả trạng thái/thời gian, nên năm đơn đã chốt phí hiện hai dòng “Mới, chờ xác nhận”. Dữ liệu không bị tạo trùng đơn hoặc tiêu lượt hai lần. Chưa sửa giao diện/API trong đợt thêm dữ liệu; có thể bổ sung nhãn sự kiện công khai cho bước chốt phí hoặc gộp mốc trạng thái lặp, không công khai ghi chú nội bộ.
