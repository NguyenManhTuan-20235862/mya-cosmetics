# Kế hoạch quản trị Mya Cosmetics — bản điều chỉnh

> **Tài liệu lịch sử — không dùng làm hướng dẫn hiện hành.** Nội dung và kết quả kiểm tra bên dưới thuộc mốc triển khai ghi trong tài liệu, không xác nhận trạng thái hiện tại. Xem [mục lục hiện hành](../README.md), [tích hợp FE–BE](../fe-be-integration.md) và [hướng dẫn quản trị](../admin-usability.md).

Cập nhật **11/10/2026** theo phản hồi và 6 quyết định đã chốt. Đây là tài liệu thiết kế; trạng thái triển khai ghi riêng ở [admin-progress.md](admin-progress.md). Nguồn cấu trúc: [database-complete.md](../database-complete.md), 28 bảng và 1 view hiện có.

## 1. Tổng quan và tóm tắt để duyệt

### Bản đầu tiên shop dùng được

**Sau giai đoạn 2**, chủ shop và staff có thể tạo đơn nội bộ, gọi khách, xác nhận, đóng gói, gửi, ghi nhận giao, hủy/nhận hàng hoàn và in phiếu giao. Dùng catalog/kho hiện có; **coupon và điểm tắt**, không chờ làm xong mọi resource.

| Quyết định đã chốt | Hành vi triển khai |
|---|---|
| Kho | Trừ lúc `confirmed`, chọn lô gần hết hạn trước — FEFO. `new` không giữ kho; luôn có cảnh báo “Đơn chưa xác nhận chưa bảo đảm còn hàng”. |
| Coupon | Khi bật: `new` chỉ kiểm tra/tính giảm; `confirmed` kiểm lại và tiêu thụ lượt. Chưa xác nhận thì hủy không mất lượt. Đã xác nhận rồi hủy/hoàn không hoàn lượt trong v1. |
| Guest | Đặt hàng được, không coupon và không tích/đổi điểm. Không tự tạo user theo SĐT. |
| Thông tin liên hệ | Danh sách che SĐT/địa chỉ; chi tiết đơn được phép xử lý hiện đầy đủ, audit tự động. Không hỏi lý do, không TTL hiển thị. |
| Hoàn hàng | V1 chỉ hoàn toàn bộ đơn khi hàng thực tế về. Hoàn một phần là hạn chế đã biết, không giả có bảng return/return_items. |
| Framework | Nâng trước, trong giai đoạn nền, trước resource đơn hàng. |

**Điều chỉnh thêm:** admin có action **“Điều chỉnh đơn”** khi đơn còn `new`, sửa SKU/số lượng, phí ship và giảm giá tay qua service; hệ thống tính lại tiền và audit. Staff không chỉnh giá/giảm tay. Khi dùng coupon: giữ giá đã hiển thị; nếu kiểm lại mã lúc xác nhận không còn hợp lệ, chặn xác nhận, không âm thầm bỏ giảm giá. Nhân viên hủy và tạo lại; admin cũng có thể điều chỉnh đơn `new` sau trao đổi với khách.

### Lộ trình ngắn

| Giai đoạn | Kết quả |
|---|---|
| 1. Nền tối thiểu và nâng stack | Framework mới, hai role, policy, tiếng Việt, audit staff, ẩn giá vốn/giá nhập |
| 2. Đơn hàng + kho | **Bản dùng được đầu tiên**, coupon/điểm tắt, badge/thông báo đơn mới, tab trạng thái, phiếu giao |
| 3. Hoàn thiện tài nguyên có sẵn | Catalog/kho cho staff đọc; cảnh báo; nhập sản phẩm CSV; cài đặt ngưỡng |
| 4. Coupon, đánh giá, tư vấn | Bật coupon theo quy tắc đã chốt; duyệt đánh giá; xử lý tư vấn |
| 5. Điểm, Dashboard, báo cáo | Snapshot điểm, cài tỷ lệ, số liệu đơn đã giao, CSV và xuất có quyền |
| 6. Phần phụ trợ | Hồ sơ khách nâng cao, giỏ/wishlist hỗ trợ, OAuth/token, schema, retry Horizon khi có nhu cầu |

Giữ transaction, khóa dòng, `expectedStatus`, FEFO, kiểm quyền phía server và audit. Hoãn HMAC fingerprint, advisory lock cây danh mục, dọn giỏ guest, màn hình OAuth rỗng, schema và retry job. Không xóa bảng đã có; hoãn giao diện/tính năng giá trị thấp.

### 1.1. Phiên bản đã kiểm tra và kế hoạch nâng

Baseline trước nâng (commit `9bf6dfe`): Laravel **11.57.0**, Filament **3.3.56**, Livewire **3.8.10**, PHP **8.3.26**. Hiện [composer.lock](../../backend/composer.lock) đã khóa Laravel **13.35.0**, Filament **5.10.1**, Livewire **4.4.7**, Horizon **5.50.0**, Sanctum **4.3.3**; Docker PHP **8.3.35**, Composer **2.10.3**. Chi tiết nghiệm thu ở tài liệu tiến độ.

Laravel 11 hết vá bảo mật **12/03/2026**; Laravel 13 yêu cầu PHP ≥8.3 và được vá bảo mật đến **17/03/2028**. [Lịch chính thức Laravel](https://laravel.com/framework/docs/13.x/releases). Filament 3 còn vá bảo mật đến **01/01/2028**, dù đã hết vá lỗi thông thường; không đánh đồng với Laravel 11. [Lịch Filament](https://filamentphp.com/docs/5.x/introduction/version-support-policy).

**Mục tiêu nâng:** Laravel 13 + Filament 5 + Livewire 4; dùng bản stable tương thích, chốt số patch cụ thể bằng Composer và khóa trong lockfile khi thực hiện. Filament 5 hỗ trợ Laravel 13 và cần Livewire 4; PHP 8.3 hiện đáp ứng major requirement, nhưng tag PHP/Composer cần cập nhật patch có kiểm chứng. [Yêu cầu Filament 5](https://filamentphp.com/docs/5.x/introduction/installation), [dependency chính thức](https://github.com/filamentphp/filament/blob/5.x/packages/support/composer.json).

1. Trước nâng workspace chưa có Git. Đã kiểm `.gitignore`, tạo baseline `9bf6dfe` và nhánh `upgrade/admin-foundation`; PostgreSQL backup ở `.local-backups/pre-foundation-20261011.dump`, loại khỏi Git/Docker context. Khi nâng lần tiếp theo vẫn kiểm env/vendor/artifacts và backup trước. Không commit bí mật.
2. Nâng tuần tự theo hướng dẫn Laravel 11→12→13, Filament 3→4→5 và Livewire; kiểm tra Composer tương thích Horizon/Sanctum/S3 sau từng bước. Không đổi DB business hoặc rewrite migration lịch sử để nâng framework. [Laravel 12](https://laravel.com/framework/docs/12.x/upgrade), [Laravel 13](https://laravel.com/framework/docs/13.x/upgrade), [Filament 4](https://filamentphp.com/docs/4.x/upgrade-guide), [Filament 5](https://filamentphp.com/docs/5.x/upgrade-guide).
3. Rà form/schema/action API, relation manager, transaction, upload riêng tư, assets và harness test đang có; chưa viết resource đơn hàng cho đến khi 9 resource hiện tại chạy lại đúng. Giữ cách tổ chức thư mục cũ nếu phù hợp, không tái cấu trúc chỉ vì mẫu mới.
4. Công cụ nâng chính thức `filament/upgrade` nếu dùng là dependency dev tạm, phải nằm trong phạm vi nâng đã duyệt và được gỡ sau dùng; không tự thêm công cụ phân tích khác. Không chạy scaffold ghi đè project hiện có.

### 1.2. Nguyên tắc, package và menu

- Một đường ghi cho mỗi nghiệp vụ: action gọi service, service kiểm quyền và transaction. Các service con tham gia cùng transaction; kho/điểm/tổng tiền/counter/status không sửa qua CRUD.
- Quyền native Policy/Gate với `users.role` đủ cho chủ shop và vài staff. Không đổi `isAdmin()` thành admin-or-staff. Quyền staff mở có chọn lọc ở panel/resource/action/relation/media/export; `is_active` kiểm ở mỗi request. Horizon vẫn admin.
- Toàn bộ label/login/filter/badge/lỗi/thông báo/in/xuất bằng tiếng Việt; mã DB vẫn giữ nguyên. Giá VND nguyên; input theo độ dài DB; không trả raw SQL hoặc secrets.
- Ngừng bán/dùng bằng is_active; ẩn bài/review bằng cờ hiện có. Chặn xóa có RESTRICT; không xóa đơn, ledger, history hoặc audit. Không giả có is_active trên lô/địa chỉ/đơn.

| Package | Khi cần và phương án thay thế |
|---|---|
| Không thêm package mặc định | Native policy; CSV bằng PHP; in HTML; polling báo đơn mới. Không WebSocket/bot ở bản đầu. |
| Spatie Permission / Filament Shield | Chỉ khi quyền theo từng nhân viên thay hai role. Cần migration mới, xử lý trùng users.role, chọn bản tương thích stack **sau nâng**; thay thế là native policy. [Spatie](https://spatie.be/docs/laravel-permission/v8/prerequisites), [Shield](https://github.com/bezhanSalleh/filament-shield). |
| Laravel Excel | Nếu cần XLSX nhiều sheet; thay thế CSV hiện đủ, nhập CSV cũng không cần package. Xác minh tương thích Laravel 13 trước chọn version. [Tài liệu](https://docs.laravel-excel.com/3.1/getting-started/installation.html). |
| Laravel Dompdf | Nếu cần PDF tự sinh; thay thế trang in HTML có font tiếng Việt. Không cho PDF tải tài nguyên tùy ý. [Kho chính thức](https://github.com/barryvdh/laravel-dompdf). |

Menu triển khai dần: **Tổng quan → Đơn hàng → Danh mục → Kho → Chăm sóc khách hàng → Khuyến mãi → Khách hàng → Nội dung → Báo cáo → Cài đặt/Hệ thống**. Chỉ hiện trang đã làm và đúng quyền, không hiện menu rỗng.

### 1.3. PII và báo đơn mới ở bản đầu

Danh sách che SĐT/email, chỉ hiện tỉnh/phường, không địa chỉ chi tiết. Staff được phép xử lý đơn thấy đầy đủ người nhận/SĐT/địa chỉ trong chi tiết; server audit `order.contact_viewed` tự động lúc mở, không hỏi lý do và không ghi giá trị PII vào log. Không audit lặp mỗi lần polling hoặc hydrate cùng trang. Admin cũng được log truy cập.

V1 staff xử lý mọi đơn vì orders chưa có assignee; việc giao đơn cho nhân viên riêng là mở rộng sau, không tự thêm orders.assigned_to. Tư vấn dùng assigned_to đã có. Không mở hồ sơ khách/giỏ/điểm cho staff từ link trong đơn. PII response no-store; log chỉ actor/order/thời gian/IP/nhóm dữ liệu, không SĐT hoặc địa chỉ. Xuất hàng loạt PII chỉ admin, cần mục đích và xác nhận lại mật khẩu; file private và kiểm quyền khi tải.

Badge **“Đơn mới (N)”**, tab **Mới / Đã xác nhận / Đóng gói / Đang giao / Đã giao / Hủy / Hoàn**, cập nhật bằng polling khoảng 30 giây khi trang đang hoạt động. Nếu có đơn mới so với mốc đã thấy, hiện toast tiếng Việt và nút mở danh sách; tránh lặp toast, không tự đổi màn hình hoặc ghi đè form đang nhập. Không cần bảng notifications/WebSocket ở v1. Ghi audit/commit đơn trước khi phát tín hiệu nội bộ. Telegram/Zalo không triển khai; tích hợp ngoài chỉ khi được yêu cầu riêng.

## 2. Ma trận phân quyền dễ đọc

Mọi quyền yêu cầu tài khoản hoạt động và được kiểm tra cả server. “Xem” của staff không bao gồm giá vốn/giá nhập/doanh thu tổng/PII ngoài đơn-tư vấn được xử lý.

| Phần | Staff được làm | Admin được làm | Xóa |
|---|---|---|---|
| Đơn hàng/dòng/history | Tạo nội bộ, xem, sửa liên hệ new, đổi trạng thái, hủy/nhận hoàn, in từng đơn | Như staff + điều chỉnh new, giảm giá tay, xuất | Không |
| Brand/category/product/SKU | Chỉ xem | Tạo/sửa/ngừng dùng, nhập CSV | Không mặc định; RESTRICT luôn chặn |
| Ảnh | Xem đúng record | Thêm/sửa/sắp thứ tự/gỡ record | Gỡ record chỉ admin; không xóa object ngay |
| Lô kho | Xem không giá nhập, nhập/xuất/hỏng có lý do | Như staff + adjust/sửa metadata có phát sinh | Không |
| Movement | Chỉ xem/xuất bản vận hành | Xem/xuất | Không |
| Tư vấn | Nhận chưa phân công, xử lý của mình, xem liên hệ tự log | Xử lý/phân công lại toàn bộ | Không |
| Review/rating | Duyệt/ẩn/phản hồi, xem rating | Như staff + xuất | Không |
| Coupon/usage | Nhập mã vào đơn khi tính năng bật; không quản lý mã | Quản lý cấu hình/ngừng dùng/xem usage | Không mặc định |
| Điểm/ledger | Không chỉnh hoặc xem số dư toàn khách | Điều chỉnh có lý do/xem/xuất; system tự tích-trừ theo đơn | Không |
| User/địa chỉ | Không quản lý; lookup tối thiểu để tạo đơn | Hồ sơ, địa chỉ, tài khoản staff/admin, khóa/mở, gán role | User không xóa; địa chỉ riêng admin |
| Giỏ/wishlist/OAuth/token | Không | Hỗ trợ chỉ đọc/thu hồi theo thiết kế giai đoạn 6 | Dọn giỏ/thu hồi token admin, hoãn |
| Banner/post | Không | Tạo/sửa/ẩn/hẹn giờ | Không mặc định |
| Dashboard/báo cáo | Số đếm vận hành, kho, tư vấn | Thêm giá trị đơn đã giao/coupon/điểm/xuất | Không áp dụng |
| Cài đặt | Không | Cấu hình hợp lệ, audit mọi thay đổi | Không |
| Audit/Horizon/failed_jobs/schema | Không | Audit xem; Horizon hiện có; các UI phụ trợ hoãn | Không log/schema; retry chọn lọc sau |

**Action đặc biệt:** staff không adjust kho, giảm giá tay, cấp quyền hoặc export khách hàng. Admin cũng không sửa tổng tiền trực tiếp; action điều chỉnh new tính lại tất cả. Hủy/hoàn cần lý do nghiệp vụ; **xem liên hệ không cần lý do**. Bulk đổi trạng thái chỉ confirmed/packing với transaction từng đơn và kết quả riêng; không bulk delivered/returned. Thu hồi token/gỡ ảnh/xóa địa chỉ kiểm policy và audit; không bulk xóa.

## 3. Chi tiết resource/trang theo phạm vi phát hành

Khuôn giữ thống nhất: mục đích/bảng, danh sách/lọc, form, thao tác, quyền, quy tắc, phụ thuộc. ID/timestamps/counter/tổng hợp chỉ đọc; input tạm và cột đề xuất mới được ghi rõ. Resource hiện có chỉ ghi phần cần bổ sung.

### 3.1. Đơn hàng — bản dùng được đầu tiên

- **Mục đích/bảng:** orders, item/history và kho của đơn; coupon/điểm chưa bật.
- **Danh sách/lọc:** order_code, ngày, status tiếng Việt, receiver_name, SĐT che, tỉnh/phường, số món, total từng đơn; tab nhanh trạng thái, badge new; tìm mã đơn/vận đơn, lọc ngày/guest-SKU. Staff không tổng tiền cuối bảng.
- **Form:** user customer tùy chọn; receiver_name ≤150/phone ≤20 và province/ward ≤100/street ≤255 bắt buộc, district tùy chọn; email đúng định dạng tùy chọn; SKU hoạt động, quantity nguyên >0 trong giới hạn INTEGER; ship ≥0, tiền và tổng không vượt NUMERIC(12,0); note tùy chọn. Giá và tổng server tính; mã/key/status tự sinh. Khi tạo/áp mới, cờ coupon/điểm tắt thì ẩn và server từ chối payload tương ứng, không chỉ ẩn UI. Giới hạn độ dài thành phần địa chỉ JSON là validation ứng dụng.
- **Thao tác:** tạo nội bộ, liên hệ, confirmed/packing/shipping/delivered, hủy/nhận toàn bộ hoàn, in; admin điều chỉnh new. Action điều chỉnh chọn lại SKU/số lượng/ship/giảm tay và lý do; không EditAction chung ghi total. Bulk confirmed/packing có kết quả từng đơn.
- **Quyền:** staff vận hành; admin điều chỉnh/giảm tay/xuất; cả hai thấy giá từng đơn và PII chi tiết tự log.
- **Quy tắc:** ≥1 dòng; total đúng; snapshot giữ nguyên khi catalog đổi. `expectedStatus` và khóa order. Sau confirmed tài chính/dòng/địa chỉ khóa; không xóa đơn. Coupon đã chọn nhưng chưa dùng nếu thất bại lúc confirmed thì chặn, không tự sửa giá.
- **Phụ thuộc:** OrderService, OrderStatusService, InventoryService, audit/policy, M1 phần kho; **không phụ thuộc Coupon/Loyalty resource**.

### 3.2. Dòng hàng và lịch sử — tab trong đơn

- **Mục đích/bảng:** order_items/order_status_history, movement liên quan; không mở CRUD log.
- **Danh sách/lọc:** ảnh/tên/SKU/giá/số lượng/line_total snapshot; batch/HSD ở tab phân bổ; history thời gian/status/changed_by/note, sort created_at rồi id.
- **Form:** chỉ đọc; batch có thể NULL trước confirmed; generated line_total không gửi để ghi. Không giả có returned_at: mốc hoàn lấy history.
- **Thao tác:** mở product/lô đúng quyền, in; không sửa/xóa dòng đã xác nhận hoặc history.
- **Quyền:** theo quyền đơn; staff không nhận cost_price/import_price qua quan hệ.
- **Quy tắc:** confirmed chia dòng nhiều lô nhưng giữ tổng; **màn hình hàng mua/phiếu cho khách gộp theo SKU + snapshot tên/giá**, tổng quantity/line_total. Tab lô riêng cho kho; không gộp SKU khác hoặc giá khác. Có review rồi không chia lại dòng.
- **Phụ thuộc:** phân bổ FEFO và DTO hiển thị từ OrderService; cách gộp dùng lại cho Next.js sau này.

### 3.3. Lô kho — chỉnh resource hiện có tối thiểu rồi bổ sung

- **Mục đích/bảng:** inventory_batches; phần quyền và kho theo đơn làm ngay, cảnh báo nâng cao giai đoạn 3.
- **Danh sách/lọc:** SKU/product/batch_code/quantity/HSD, badge hết-sắp hết hạn, ngày nhập; lọc SKU/còn tồn/HSD; import_price chỉ admin.
- **Form:** giữ SKU/mã lô/hạn dùng/nhập ban đầu; mfg_date tùy chọn ≤expiry_date. Quantity chỉ đọc; initial_quantity là input tạm. SKU/mã lô khóa sau phát sinh; staff không input giá nhập.
- **Thao tác:** nhập/bổ sung/xuất khác/hỏng; admin adjust có lý do; hoàn gắn đơn chỉ từ action đơn, không “Hoàn” tùy ý trên kho.
- **Quyền:** staff vận hành không giá nhập; admin điều chỉnh/metadata; không xóa lô.
- **Quy tắc:** quantity là tồn chưa phân bổ; sau confirmed đã loại hàng dành cho đơn. Lô hết hạn không bán; log/balance cùng transaction. Không giả có reserved_qty/is_active/quarantine.
- **Phụ thuộc:** InventoryService/M1; cài đặt ngưỡng và alert đến sau.

### 3.4. Lịch sử kho — chỉnh resource hiện có

- **Mục đích/bảng:** inventory_movements; bổ sung reason sale, order link và quyền staff.
- **Danh sách/lọc:** thời gian/SKU/lô/change_qty có dấu/reason/order_code/actor/note; lọc lô, đơn, lý do và ngày.
- **Form:** chỉ đọc, không form ghi sale tay hoặc sửa delta.
- **Thao tác:** xem đơn/xuất kho vận hành; không CRUD hoặc bulk sửa log.
- **Quyền:** staff/admin xem; số liệu tài chính không đi kèm bản staff.
- **Quy tắc:** sale âm có order, đúng SKU-lô của dòng đơn, hoàn không quá lượng đã trừ; sửa sai bằng movement bù.
- **Phụ thuộc:** InventoryService, OrderStatusService, audit.

### 3.5. Thương hiệu — chỉnh resource hiện có

- **Mục đích/bảng:** brands; thêm trang xem staff, thumbnail/lọc và tắt/bật.
- **Danh sách/lọc:** name/country/products_count/is_active; tìm name/slug/country, lọc hoạt động.
- **Form:** giữ name ≤150/slug ≤160 unique bắt buộc; logo/country ≤80/description tùy chọn.
- **Thao tác:** admin CRUD cấu hình và ngừng dùng/bulk ngừng; không xóa tham chiếu.
- **Quyền:** staff đọc, admin ghi; không mở tạo brand qua relationship picker cho staff.
- **Quy tắc:** không cascade tắt product âm thầm; bán mới kiểm brand nếu có; upload private.
- **Phụ thuộc:** CatalogService, policy/media; không chờ hoàn thiện mới làm đơn.

### 3.6. Danh mục — chỉnh resource hiện có

- **Mục đích/bảng:** categories; thêm đường dẫn cha/số sản phẩm và đọc staff.
- **Danh sách/lọc:** name/parent/đường dẫn/sort/is_active; tìm name/slug, lọc cha/gốc/hoạt động.
- **Form:** giữ name ≤150/slug ≤160 unique, parent tùy chọn, sort nguyên ≥0; bỏ bản thân/hậu duệ khỏi chọn cha.
- **Thao tác:** admin tạo/sửa/sắp/ngừng; không xóa mặc định.
- **Quyền:** admin ghi, staff đọc.
- **Quy tắc:** giữ kiểm tra cycle nhiều cấp trong service/model; **hoãn advisory lock cây**. V1 chỉ admin sửa, không bulk di chuyển cây; không tuyên bố DB đã chặn mọi thay đổi đồng thời. Nếu nhiều người quản trị cây thì nâng kiểm soát khóa.
- **Phụ thuộc:** CategoryService, policy; không cần migration mới.

### 3.7. Sản phẩm — chỉnh resource hiện có

- **Mục đích/bảng:** products, variants/images, rating view; giữ tạo SKU đầu, thêm staff view và tồn/giá.
- **Danh sách/lọc:** tên/brand/category/số SKU/khoảng giá/tồn bán được/active/featured; rating đến giai đoạn review; lọc brand/category/da/còn hàng, tìm tên/slug/SKU.
- **Form:** giữ name ≤255/slug ≤280, short_desc ≤500, mô tả/cách dùng/thành phần, attributes JSON object/skin_types mảng, xuất xứ/số công bố/toggle; brand/category nullable như DB.
- **Thao tác:** admin tạo/sửa/bật-tắt/nổi bật/CSV; staff xem; không sửa kho hoặc xóa lịch sử.
- **Quyền:** admin ghi, staff đọc; giá vốn không xuất hiện trong staff DTO.
- **Quy tắc:** hoạt động bán phải có SKU hoạt động; tắt SKU cuối thì tắt product; đổi catalog không đổi order snapshot.
- **Phụ thuộc:** CatalogService, media; CSV và alert ở giai đoạn 3.

### 3.8. SKU và ảnh — chỉnh hai relation manager hiện có

- **Mục đích/bảng:** product_variants/product_images; thêm policy theo owner và staff xem.
- **Danh sách/lọc:** SKU/name/barcode/price/tồn/active; ảnh/alt/SKU/sort. Lọc SKU/active/ảnh chung; cost_price chỉ admin.
- **Form:** SKU ≤80 unique/name ≤150/price nguyên ≥0; compare≥price, weight≥0, JSON object; ảnh key server sinh, variant cùng product, alt≤255, sort≥0. Giữ MIME raster/5 MB hiện có.
- **Thao tác:** admin thêm/sửa/tắt SKU, upload/sắp/gỡ ảnh; staff đọc; gỡ là quyền xóa chỉ admin.
- **Quyền:** chặn cả form/action/media ngoài quyền; không phát key URL nội bộ MinIO.
- **Quy tắc:** SKU đã phát sinh khóa mã/product owner mặc định; file tên bất biến, gỡ record không xóa object ngay. Cleanup phải tính cả snapshot ảnh đơn/review.
- **Phụ thuộc:** CatalogService/media; không thêm package ảnh.

### 3.9. Nhập sản phẩm CSV — trang mới giai đoạn 3

- **Mục đích/bảng:** ghi products/product_variants, tham chiếu brands/categories có sẵn; không có bảng imports hiện tại.
- **Danh sách/lọc:** xem trước nhóm sản phẩm và lỗi theo dòng; kết quả thành công/thất bại, không một bảng SQL mới mặc định.
- **Form:** CSV UTF-8 mẫu: product_slug/name, brand_slug/category_slug tùy chọn, SKU/name/price bắt buộc, barcode/compare/cost/weight tùy chọn. Cột CSV ánh xạ hoặc là tên tra cứu, không giả là cột products. Không nhận stock/points/status/order hoặc URL tải ảnh từ xa.
- **Thao tác:** tải mẫu → upload → kiểm tra/xem trước → xác nhận nhập → tải lỗi. V1 **chỉ tạo mới**, không upsert đè giá; SKU/slug đã có hoặc brand/category không biết báo lỗi.
- **Quyền:** chỉ admin, audit tác vụ/số dòng/kết quả.
- **Quy tắc:** giới hạn file/dòng, parse bằng fgetcsv, validate đủ trước ghi; mỗi product + các SKU một transaction qua CatalogService, lỗi riêng từng nhóm, không tạo product thiếu SKU. Không cần Excel package; file/lỗi private và không log file raw.
- **Phụ thuộc:** CatalogService, template validation, ExportService nhỏ cho lỗi; không nằm trên đường phát hành đơn đầu tiên.

### 3.10. Cài đặt — trang mới giai đoạn 3, mở rộng giai đoạn 5

- **Mục đích/bảng:** **đề xuất mới** shop_settings, chưa nằm trong 28 bảng; tỷ lệ điểm/ngưỡng để admin chỉnh UI.
- **Danh sách/lọc:** nhóm Kho, Điểm, tính năng; giá trị hiện tại/lần sửa. Không hiện APP_KEY/password/DB/S3 credentials.
- **Form:** tồn thấp mặc định 5, hạn cảnh báo 30 ngày; rates/redeem cap khi điểm triển khai; các trường số có giới hạn rõ. Flag points/coupon chỉ bật khi phiên bản service/migration tương ứng đã sẵn sàng, không UI mở tính năng chưa làm.
- **Thao tác:** lưu/xem thay đổi; audit before-after không secrets; không “chạy migrate” hoặc sửa env qua web.
- **Quyền:** admin, staff đọc ngưỡng trên cảnh báo chứ không chỉnh.
- **Quy tắc:** validate theo whitelist key và kiểu; cache settings invalidate sau commit; đổi tỷ lệ chỉ áp đơn mới, không sửa snapshot cũ. Điểm vẫn tắt cho đến giai đoạn 5 cấu hình xong.
- **Phụ thuộc:** SettingsService, migration MS, audit; không chặn bản đầu có thể dùng defaults tạm.

### 3.11. Coupon — trang mới giai đoạn 4

- **Mục đích/bảng:** coupons; bật tính năng sau khi đơn-kho đã dùng được.
- **Danh sách/lọc:** code/type/value, min_order/max_discount, thời hạn, used_count/usage_limit, per_user_limit, active; lọc loại/hoạt động/còn hạn/hết lượt.
- **Form:** code ≤50 unique không phân biệt hoa thường; percent >0 và ≤100, fixed VND nguyên >0; các giới hạn nullable nhưng nếu nhập phải >0; min ≥0, max_discount ≥0, ends_at ≥starts_at. used_count chỉ đọc.
- **Thao tác:** admin tạo/sửa/ngừng dùng; không reset counter, không sửa/xóa usage. Mã đã dùng khóa code/type/value/các điều kiện tính tiền; có thể ngừng hoặc tăng hạn mức không dưới số đã dùng. Mã chưa dùng đổi điều kiện phải cảnh báo các đơn new đang tham chiếu.
- **Quyền:** admin quản lý; staff chỉ nhập mã qua form đơn khi bật, không cần mở danh sách coupon.
- **Quy tắc:** guest không dùng. New chỉ báo giá; confirmed khóa coupon, kiểm lại điều kiện/lượt và giảm giá đã báo. Hết lượt hoặc giảm giá tính lại khác thì chặn xác nhận. Không cộng giảm tay với coupon trong v1; muốn đổi cách giảm dùng action điều chỉnh new.
- **Phụ thuộc:** CouponService tích hợp OrderService/OrderStatusService; không cần M2 khi điểm còn tắt.

### 3.12. Lượt dùng coupon — tab chỉ đọc giai đoạn 4

- **Mục đích/bảng:** coupon_usages; một lượt cho mỗi đơn đã xác nhận dùng mã.
- **Danh sách/lọc:** mã đơn/mã coupon/user/thời điểm/status đơn; lọc mã/ngày/trạng thái, đối chiếu used_count.
- **Form:** chỉ đọc; user_id lấy từ order, không chọn lại và không cho NULL khi order có tài khoản.
- **Thao tác:** xem đơn/xuất admin; không CRUD/hoàn lượt tay.
- **Quyền:** admin; staff thấy mã/giảm trong đơn nhưng không xem lịch sử toàn khách.
- **Quy tắc:** new không có usage; confirmed ghi usage + tăng counter trong cùng transaction với kho/status. Hủy/hoàn sau confirmed giữ usage và counter; báo cáo tách lượt tiêu thụ với đơn giao thành công.
- **Phụ thuộc:** CouponService; guard unique order_id hiện có, không migration M7 trong v1.

### 3.13. Đánh giá và thống kê sao — trang mới giai đoạn 4

- **Mục đích/bảng:** reviews và view product_review_stats; không CRUD view.
- **Danh sách/lọc:** product/SKU, rating, content rút gọn, ngày, approved, đơn; lọc sao/chưa duyệt/product/ngày. Không phát liên hệ khách trong danh sách.
- **Form:** xem nội dung/ảnh/chứng cứ mua chỉ đọc; admin_reply textarea, approved toggle qua service. Không sửa rating/content/owner/đơn thay khách; ảnh qua đường dẫn ký có quyền.
- **Thao tác:** duyệt/ẩn/phản hồi; bulk duyệt từng review có kết quả riêng; không xóa hoặc tạo review giả để tăng sao.
- **Quyền:** staff/admin kiểm duyệt, admin xuất; không cấp quyền đọc toàn hồ sơ khách từ review.
- **Quy tắc:** tài khoản mua đúng product và đơn delivered mới được tạo review; guest không đánh giá. Sau returned giữ review để kiểm duyệt, không mặc định xóa. View đếm review approved, không đếm nhiều lần do một SKU chia lô. Thưởng review mặc định tắt.
- **Phụ thuộc:** ReviewService/policy/media, đơn delivered; nếu sau này bật thưởng cần M4 trước, không chặn giai đoạn 4.

### 3.14. Tư vấn — chỉnh resource hiện có giai đoạn 4

- **Mục đích/bảng:** contact_messages; dùng assigned_to hiện có, không tự thêm cột phân công đơn.
- **Danh sách/lọc:** tên/liên hệ che/source/product/SKU/status/assigned_to/thời gian; tab Chưa phân công/Của tôi/Chưa xử lý/Đã xong, tìm thông tin theo quyền.
- **Form:** name ≤150, phone ≤20/email đúng định dạng ít nhất một liên hệ; message có nội dung, source theo chiều dài DB; product/variant khớp nhau; status/note/assigned_to qua action. Nội dung người gửi chỉ đọc sau nhận.
- **Thao tác:** staff nhận yêu cầu chưa có người xử lý, chuyển in_progress/resolved/closed và ghi chú của mình; admin phân công lại/mở lại/xử lý tất cả. Không xóa/bulk đổi người tùy ý.
- **Quyền:** staff xem danh sách tối thiểu và PII của yêu cầu được phép nhận/xử lý; mở chi tiết tự audit, không hỏi lý do. Admin toàn bộ.
- **Quy tắc:** khóa record khi nhận để hai staff không cùng nhận; assignee phải là staff/admin hoạt động. resolved/closed đặt handled_at, mở lại xóa mốc; lưu status + note + assignee + audit cùng transaction.
- **Phụ thuộc:** ConsultationService, scope theo assignee; không phụ thuộc checkout/Next.js.

### 3.15. Khách hàng và địa chỉ — tối thiểu ở giai đoạn 2, mở rộng giai đoạn 6

- **Mục đích/bảng:** users/addresses; giai đoạn 2 chỉ lookup customer tối thiểu cho đơn, hồ sơ riêng admin làm sau.
- **Danh sách/lọc:** tên/email-SĐT che/active/ngày đăng ký; admin thêm số đơn/điểm/last_login, lọc active/tài khoản/khách đã mua. Địa chỉ: label, receiver, tỉnh/phường/default; không bảng PII hàng loạt cho staff.
- **Form:** admin tạo/sửa hồ sơ name ≤255/email unique CITEXT/phone nullable unique/avatar/gender/birthday/skin_type/skin_concerns; khi tạo phải có mật khẩu xác nhận được hash, role cố định customer phía server; balance không nằm form khách. Địa chỉ receiver/phone/province/ward/street bắt buộc, district tùy chọn; is_default qua service.
- **Thao tác:** admin tạo khách hàng khi cần, khóa/mở, sửa hồ sơ, thêm/sửa/xóa địa chỉ có audit; không xóa user. Không tự tạo tài khoản theo SĐT đơn guest hoặc tự gửi email/reset mật khẩu.
- **Quyền:** admin quản lý; staff chỉ lookup có giới hạn, không danh sách/hồ sơ/địa chỉ/ledger toàn khách. Chi tiết đơn dùng snapshot địa chỉ của đơn.
- **Quy tắc:** khóa user khi đổi default để chỉ có một địa chỉ mặc định; không đổi snapshot đơn cũ. Khóa tài khoản phải chặn request/session/token đang dùng, không chỉ login mới. Email reset chuẩn hóa, không log token.
- **Phụ thuộc:** AccountService/AddressService/policy; lịch sử điểm đến giai đoạn 5, OAuth chưa hoạt động.

### 3.16. Tài khoản staff/admin — nền tối thiểu giai đoạn 1

- **Mục đích/bảng:** users; hai role quản trị, không thêm bảng quyền trong phương án mặc định.
- **Danh sách/lọc:** name/email/role/is_active/last_login; chỉ admin, tách khỏi customer.
- **Form:** name/email hợp lệ/role staff-admin/password xác nhận, hash phía server; is_active; không hiện password hash/remember_token. Không có mật khẩu hard-code.
- **Thao tác:** admin tạo nhân viên/đổi role/khóa/mở/đổi mật khẩu có xác nhận lại; không xóa tài khoản hoặc tự khóa/hạ role admin cuối cùng.
- **Quyền:** chỉ admin; staff đổi mật khẩu của mình qua trang riêng có current password, không sửa role/is_active.
- **Quy tắc:** kiểm tra admin cuối cùng trong transaction với khóa các admin hiện có theo thứ tự ổn định; không chỉ kiểm tra ở UI. Sau khóa/hạ quyền, request tiếp theo áp quyền mới, thu hồi token và remember_token phù hợp.
- **Phụ thuộc:** AccountService/Gate/policy; không đợi UserResource đầy đủ để làm đơn.

### 3.17. Điểm thưởng — trang mới giai đoạn 5

- **Mục đích/bảng:** users.loyalty_points/loyalty_transactions; snapshot giảm/thưởng trên orders cần M2 trước bật.
- **Danh sách/lọc:** customer/balance; ledger thời gian/delta có dấu/reason/order, lọc user/đơn/ngày/lý do. Không có cột note/review_id hiện tại.
- **Form:** balance chỉ đọc; action admin nhập delta nguyên khác 0 và lý do bắt buộc là input tạm lưu audit; cấu hình tỷ lệ qua Cài đặt. Không EditAction ghi balance.
- **Thao tác:** admin điều chỉnh/xem/xuất; hệ thống đổi/tích/hoàn/thu hồi theo đơn, không staff cấp điểm hoặc thưởng lại tùy ý.
- **Quyền:** chỉ admin quản lý; staff chỉ thấy phần điểm/giảm đã ghi trên đơn được xử lý, không xem số dư toàn khách.
- **Quy tắc:** guest không điểm. Giữ mặc định kế hoạch cũ: trừ điểm đổi khi tạo new, hoàn khi hủy/returned; tích một lần khi delivered. Điều chỉnh new phải hoàn phần đã đổi rồi tính/trừ phần mới trong cùng transaction; không để dư ledger. Khi hoàn hàng, hoàn điểm đã đổi rồi thu hồi thưởng tối đa balance hiện có; thiếu ghi audit và cảnh báo admin, không làm âm hoặc chặn nhận hàng hoàn. Không giả có cột nợ điểm.
- **Phụ thuộc:** LoyaltyService + OrderService/OrderStatusService, M1 phần điểm/M2/SettingsService. Tỷ lệ và mức trần admin cấu hình trước bật; thưởng review hoãn M4.

### 3.18. Banner và bài viết — chỉnh hai resource hiện có, không chặn đơn

- **Mục đích/bảng:** banners/posts; giữ upload private và quy tắc đã có, bổ sung lọc/xem trước.
- **Danh sách/lọc:** banner title/position/sort/active/start-end; post title/author/published/published_at; lọc vị trí/đang hiển thị/tác giả/ngày.
- **Form:** banner title ≤200, image_path bắt buộc, link/position theo độ dài DB, sort ≥0, ends≥starts; post title/slug ≤280 unique, excerpt/content/thumbnail, author, published/published_at. Không nhận URL ảnh thay object key.
- **Thao tác:** admin tạo/sửa/ngừng banner/ẩn-publish bài/xem trước; không bulk xóa, không staff viết nội dung mặc định.
- **Quyền:** admin; tác giả phải là staff/admin hoạt động khi chọn mới, tác giả cũ vẫn giữ lịch sử.
- **Quy tắc:** bài published cần published_at; hẹn giờ bằng published_at tương lai phải được query công khai kiểm thêm thời gian. Banner hiển thị khi active và trong khoảng ngày; chưa có frontend không coi hẹn giờ là đã chạy trên website. Escape/sanitize nội dung khi render, chặn link javascript và upload thực thi.
- **Phụ thuộc:** ContentService/media; kiểm lại sau nâng ở giai đoạn 1, cải thiện sau MVP trong giai đoạn 3–4.

### 3.19. Audit — chỉnh resource hiện có ngay ở nền

- **Mục đích/bảng:** audit_logs; bổ sung thao tác staff và log truy cập PII, không còn chỉ observer admin.
- **Danh sách/lọc:** created_at/actor/action/entity/entity_id/tóm tắt changes/IP; lọc actor/action/entity/ngày, tìm mã liên quan. Chi tiết JSON đã lọc secrets/PII.
- **Form:** chỉ đọc; actor/action/entity/entity_id/IP do server; không sửa/xóa log.
- **Thao tác:** admin xem/xuất log đã lọc; không staff truy cập, không bulk xóa.
- **Quyền:** admin; cả admin và staff được ghi tự động khi hành động.
- **Quy tắc:** ghi business audit cùng transaction, thất bại thì rollback; không ghi raw request/password/token/email/SĐT/địa chỉ. Mục xem liên hệ ghi actor/order/thời gian/nhóm dữ liệu. Observer và service không tạo hai audit nghiệp vụ trùng nhau; dùng một đường ghi chính.
- **Phụ thuộc:** AuditService dùng lại model chỉ ghi thêm; SQL trực tiếp vẫn ngoài guard model, không tuyên bố DB chống sửa log tuyệt đối.

### 3.20. Dashboard — số đếm sớm, tài chính giai đoạn 5

- **Mục đích/bảng:** orders/items, inventory_batches, products/SKU, contact_messages; truy vấn tổng hợp, không bảng dashboard mới.
- **Danh sách/lọc:** MVP badge/new và số đếm theo status; sau đó tồn thấp/lô sắp hết hạn/tư vấn chưa xử lý. Giai đoạn 5 admin thêm giá trị đơn đã giao theo delivered_at, đơn giao và top sản phẩm; lọc khoảng ngày/múi giờ.
- **Form:** bộ lọc ngày/kho/nhóm sản phẩm chỉ đọc; không field sửa số liệu.
- **Thao tác:** mở danh sách đã lọc; admin xuất số liệu theo quyền. Không bắt làm toàn Dashboard trước đơn hàng.
- **Quyền:** staff số đếm vận hành/cảnh báo/tư vấn được phép; tài chính chỉ admin, query/response staff cũng không có số tài chính.
- **Quy tắc:** chỉ status delivered hiện tại góp giá trị đơn đã giao, returned loại ra; chưa thanh toán nên đây là giá trị đơn đã giao, không sổ thu tiền. Biểu đồ số đơn trả lại dùng history theo mốc hoàn; không suy diễn returned_at. Top bán cộng quantity sau tách lô, không nhân số dòng; tổng hợp riêng từng bảng để tránh join nhân tiền.
- **Phụ thuộc:** ReportService + policy; ngưỡng settings giai đoạn 3; cache theo role/filter, không cache PII.

### 3.21. Báo cáo, CSV và in phiếu — mở rộng sau MVP

- **Mục đích/bảng:** query đơn/items/kho/coupon/điểm/tư vấn; không bảng report mới mặc định.
- **Danh sách/lọc:** admin giá trị đơn đã giao/giảm/ship/SKU/coupon/điểm theo ngày; staff kho vận hành không giá nhập, đơn được xử lý. Không gọi lãi ròng khi chưa có đủ chi phí/thu tiền.
- **Form:** lọc ngày/status/SKU, chọn loại xuất; hàng loạt PII admin nhập mục đích và xác nhận lại mật khẩu; không cho tự nhập SQL/cột nhạy cảm.
- **Thao tác:** MVP in từng phiếu HTML; giai đoạn 5 xuất CSV bằng stream/chunk, file lớn qua queue có giới hạn. Bulk PII private, hết hạn tải và audit tạo/tải; staff không bulk xuất liên hệ.
- **Quyền:** staff in đơn và kho không tài chính; admin báo cáo/xuất tài chính/PII theo action riêng. Download kiểm lại role/is_active, không chỉ URL có chữ ký.
- **Quy tắc:** phiếu cho khách gộp dòng theo 3.2, không giá nhập/ghi chú nội bộ. CSV chống công thức (=,+,-,@ đầu ô chuỗi), escape đúng; số âm thật xuất theo kiểu số. UTC lưu, Asia/Ho_Chi_Minh hiển thị; tiền nguyên và giới hạn numeric DB.
- **Phụ thuộc:** ReportService/ExportService/media/queue; không Excel/PDF package cho v1, CSV nhập là tác vụ riêng 3.9.

### 3.22. Giỏ/yêu thích, OAuth/token và hạ tầng — phạm vi được giữ nhưng hoãn

- **Mục đích/bảng:** carts/cart_items/wishlists, user_oauth_accounts/personal_access_tokens/password_reset_tokens, migrations/failed_jobs; không dựng màn hình trống.
- **Danh sách/lọc:** khi cần: giỏ user/guest/SKU/qty, wishlist product/ngày; OAuth provider/created_at, token name/last_used/expiry, schema tên migration/lần chạy, failed job lỗi đã lọc. Không hiển thị session_hash/token hash/provider_id đầy đủ/payload secrets.
- **Form:** chỉ đọc, wishlist có PK ghép không giả có id; password reset không trang xem token. Thu hồi token chọn đúng user và loại token, không EditAction sửa token.
- **Thao tác:** admin hỗ trợ xem; thu hồi token có audit; dọn guest cart chỉ sau quy tắc tuổi và last activity rõ; retry job sau kiểm chứng idempotency. Không chạy migrate/reset DB qua UI.
- **Quyền:** admin; customer vẫn không được vào panel. Horizon hiện có giữ admin, không mở cho staff.
- **Quy tắc:** giỏ không giữ hàng/bảo đảm giá; OAuth có bảng nhưng chưa đăng nhập hoạt động, password vẫn NOT NULL. Sanctum polymorphic không FK user: service kiểm đúng tokenable. Dọn cart không xóa order; retry không bán/hoàn/thưởng lặp. failed_jobs không phải bảng queue Redis.
- **Phụ thuộc:** chỉ làm giai đoạn 6 khi có nhu cầu, không cài OAuth SDK/Scout/Meilisearch. Thu hồi token khi khóa account vẫn bắt buộc từ nền, không đợi màn hình hỗ trợ.

## 4. Service và logic nghiệp vụ

### 4.1. Một đường ghi, transaction và chống xử lý lặp

Action → service điều phối → các service con → commit → thông báo/queue. Không để Filament observer, job và API tương lai có ba cách trừ kho. OrderService tạo/điều chỉnh; OrderStatusService duy nhất chuyển trạng thái; Inventory/Coupon/Loyalty là thành phần nội bộ tham gia **cùng transaction**, không tự commit một nửa nghiệp vụ.

Đầu vào gồm actor, order ID hoặc idempotency key, dữ liệu đã validate, `expectedStatus` khi chuyển. Service vẫn kiểm quyền/role/is_active và dữ liệu, không tin field ẩn. Kết quả là DTO đúng quyền hoặc lỗi tiếng Việt: đã đổi trạng thái/hết hàng/mã không còn hợp lệ; không raw SQL.

- Tạo đơn nội bộ: UUID idempotency_key sinh khi mở form, giữ khi retry, đổi sau thành công. Unique hiện có là guard cuối; retry trả đơn đã có **chỉ khi actor được phép xem**. Không coi UUID khó đoán là quyền; không lấy user_id từ retry để đổi chủ đơn. Trùng key trả bản ghi trước, không ghi lại. M3 đối chiếu payload ban đầu hoãn tới checkout công khai.
- Chuyển trạng thái: khóa order rồi so expectedStatus. Hai request cùng xác nhận/hủy: một request thành công, request kia thông báo trạng thái đã đổi, không thêm ledger/history. Không dùng updated_at độ chính xác giây làm khóa chống sửa mất dữ liệu.
- Thứ tự khóa thống nhất: order → coupon nếu bật → user nếu dùng điểm → batches theo thứ tự cố định; khóa SKU/lô theo cùng thứ tự giữa mọi command. FEFO chọn phân bổ theo expiry_date, received_at, id **sau khi đã khóa tập lô phù hợp**. Không hai service giữ khóa ngược thứ tự; deadlock retry có giới hạn và dùng lại command key.
- M1 cấp operation_key ổn định cho mỗi movement/ledger của command, gồm loại thao tác + đơn/lô/entry; không sinh key mới mỗi lần retry. Command nhập/adjust kho từ form cũng giữ UUID của lần gửi. Không UNIQUE(order_id) cho kho vì đơn nhiều lô.
- Audit nghiệp vụ ghi trong transaction; tín hiệu/notification/job sau commit. Tắt feature chặn cả giao diện và server, không làm mất tác động đã phát sinh của đơn cũ. Job retry không gửi thông báo hoặc cộng trừ nhiều lần.

### 4.2. OrderService: tạo, sửa liên hệ và điều chỉnh new

**Tạo:** chuẩn hóa người nhận/địa chỉ; chọn guest hoặc customer hoạt động; ≥1 SKU hoạt động, gộp SKU trùng, qty nguyên; lấy giá DB tại lúc tạo, không tin client. Kiểm lô còn dùng được để cảnh báo tham khảo, không reserve và không hứa còn hàng. Ghi order + item snapshot + history new + audit trong transaction. Mã đơn unique có retry collision; total/subtotal/generated line_total khớp, không tính tiền bằng float.

Giai đoạn 2 coupon/points flag=false: coupon_id/coupon_code NULL, points_used=0, không gọi service coupon/điểm; giảm tay chỉ admin qua input VND nguyên, 0≤discount≤subtotal. Nếu staff gửi field giảm tay thì từ chối. Tạo nội bộ và seeder dùng cùng service; không insert đơn mẫu bằng SQL rời.

**Sửa liên hệ:** khóa order, chỉ new; validate người nhận, không thay chủ đơn/tiền/SKU bằng action này. Audit tên field đổi, không raw PII. **Điều chỉnh new:** chỉ admin, lý do bắt buộc; giữ snapshot tên/ảnh/unit_price của SKU còn lại, SKU thêm mới lấy dữ liệu hiện tại; tính lại qty/subtotal/ship/giảm. Có preview số tiền thay đổi để shop xác nhận với khách; không sửa line_total hoặc total từ input. New chưa phân bổ lô nên không tác động kho.

Khi coupon bật: chọn bỏ/đổi mã hoặc giảm tay, không chồng hai hình thức v1. Khi điểm bật sau M2: LoyaltyService khóa user, đảo phần redeem cũ rồi trừ lại theo điều chỉnh, ghi ledger cân bằng cùng transaction; dùng tỷ lệ và giới hạn từ loyalty_policy_snapshot của đơn, tính lại reward hứa theo tiền hàng mới. Điểm giảm sau coupon hoặc giảm tay, không vượt tiền hàng còn lại. Bất kỳ bước nào thất bại đều rollback; không “lưu đơn trước rồi sửa điểm sau”.

### 4.3. OrderStatusService: luồng trạng thái và tác động

| Chuyển | Kho | Coupon khi bật | Điểm khi bật | Thông tin/lịch sử |
|---|---|---|---|---|
| Tạo → new | Không giữ/trừ | Chỉ kiểm/tính giảm, chưa usage | Trừ điểm đổi theo snapshot | Tạo history new, warning chưa giữ hàng |
| new → confirmed | Kiểm còn hàng/hạn, chia lô FEFO và sale âm | Kiểm lại; usage/counter một lần | Không trừ lần nữa | Khóa tài chính/dòng; history + audit |
| confirmed → packing | Không đổi | Không đổi | Không đổi | History + audit |
| packing → shipping | Không đổi | Không đổi | Không đổi | carrier/tracking tùy chọn, shipped_at bắt buộc |
| shipping → delivered | Không đổi | Không đổi | Tích reward một lần | delivered_at ≥shipped_at; history + audit |
| new → cancelled | Không hoàn vì chưa trừ | Không usage để hoàn | Hoàn điểm đổi nếu có | cancel_reason bắt buộc |
| confirmed/packing → cancelled | Hoàn đúng các lô đã sale, một lần | Giữ usage, không trả lượt v1 | Hoàn điểm đổi | cancel_reason/history/audit |
| shipping/delivered → returned | Chỉ khi nhận đủ hàng thực tế về, hoàn theo lô một lần | Giữ usage, không trả lượt v1 | Hoàn điểm đổi, thu hồi phần reward đã cấp | Lý do/ghi chú bắt buộc; mốc lấy history |

Không nhảy new→delivered, không quay cancelled/returned về bán tiếp. Shipping không cancelled vì hàng đã đi; dùng returned sau nhận hàng, chưa về thì ghi internal_note. Không coi returned là hoàn tiền online. Admin cũng theo luồng này, không sửa trực tiếp status.

Xác nhận là một transaction: khóa order → kiểm expectedStatus → coupon/user nếu cần → khóa lô → kiểm đủ hàng/hạn → tách dòng và gắn batch → sale/quantity/usage/counter → status/history/audit → commit. Nếu coupon/hàng hết giữa hai nhân viên, rollback toàn bộ; đơn vẫn new, coupon không mất lượt và không có sale nửa chừng.

Phiếu/hàng mua gộp dòng như 3.2; các item ID phân lô cố định sau confirmed để review/FK không trôi. Hủy/hoàn cộng đúng số đã trừ, không tự chọn lô mới. Hàng về hết hạn/mở/hỏng: vẫn ghi return về lô để đối soát, đồng thời damaged âm bằng số không bán lại; hai movements cùng transaction, tồn bán được không tăng sai. Lô hết hạn luôn loại khỏi tồn khả dụng; không có quarantine mới ở v1. Hàng không xác định được lô phải admin đối soát, không đoán.

### 4.4. InventoryService: mở rộng vừa đủ cho đơn

Giữ nhập/xuất/hỏng/adjust hiện có, thêm phân bổ sale và hoàn **gắn order_id**, kiểm lô/SKU/quantity đúng dòng đơn. Khóa từng lô, quantity và movement cùng transaction; mọi đường ghi dùng chung kiểm dấu và operation_key M1. Sale âm, return dương; note/actor server và lý do bắt buộc cho thao tác ngoài đơn.

Số được hoàn = số đã sale chưa hoàn của order/lô, đối chiếu ledger; không đơn returned lần hai, không gõ return tùy ý để tăng kho. quantity là tồn chưa phân bổ; không dùng nó làm số hàng vật lý đang trong shop. Query tồn khả dụng loại lô hết hạn, SKU/product tắt; không cộng tồn lô vào top bán.

Metadata/mã lô/SKU không được đổi làm sai lịch sử; ngày hết hạn sửa có audit và lý do, không “gia hạn” hàng thực tế đã hết hạn để bán. Staff nhập không thấy giá nhập; với lô mới chưa được admin điền giá thì dùng 0 như giá chưa ghi nhận, báo admin bổ sung, không suy diễn lợi nhuận từ giá 0. Không ép staff nhập giá vốn để nhận hàng.

### 4.5. CouponService: báo giá lúc new, tiêu thụ lúc confirmed

`quote(order draft)` kiểm customer, active, ngày, min_order, hạn mức tổng/từng user; tính percent/fixed bằng số thập phân chính xác, làm tròn xuống VND và cap theo max_discount/subtotal. Quote không ghi usage/counter và không giữ lượt. Lúc confirmed khóa coupon và tính lại trên subtotal snapshot; so số giảm với order, nếu khác hoặc mã hết điều kiện thì báo nhân viên xử lý lại, không tự sửa total.

`consume(order)` chỉ trong transaction xác nhận: user từ order, không NULL, kiểm per_user_limit trên usages, insert usage unique order_id + tăng used_count. Hai đơn tranh lượt cuối phải chỉ một đơn thành công. Counter bằng mọi usage đã tiêu thụ, gồm đơn sau đó cancelled/returned. Nếu flag bị tắt để ngừng đơn mới, đơn đã báo giá coupon vẫn phải được xử lý theo policy có sẵn; không xóa giảm hoặc bỏ consume âm thầm.

### 4.6. LoyaltyService và các service hỗ trợ

Điểm triển khai **sau**, không dependency tạo bản dùng được. Khóa user, kiểm balance, ghi ledger + balance + audit cùng transaction; reward/redeem/refund/revoke có operation_key riêng. Dùng đúng enum hiện có: tích đơn reason=order_completed dương, đổi reason=redeem âm; hoàn điểm đổi và thu hồi thưởng reason=adjust với dấu tương ứng, order_id và loại tác động nằm trong operation_key/audit. Không thêm enum refund/revoke giả. Điểm/tiền từ snapshot M2, không tính lại tỷ lệ hiện tại khi delivered hoặc returned. Admin adjust không làm balance âm, lý do chi tiết lưu audit vì ledger hiện chưa có note.

Tích reward dựa tiền hàng sau các phần giảm, không phí ship; tỷ lệ/mức trần cài trước bật. Trừ/hoàn khi new điều chỉnh giữ quan hệ order-user; khi nhận hoàn không mất log thiếu điểm thu hồi. Có reward review mới dùng M4; ẩn/duyệt lại không thưởng lại. Không dùng ledger điều chỉnh để giấu một lần hoàn trùng.

Các service nhỏ: CatalogService (giá/SKU/CSV/cây), Account/Address (role/active/default), Consultation (nhận/phân công/status), Review (mua thật/duyệt/reply), Content (lịch hiển thị/upload), Settings (whitelist/cache), Report/Export (query/DTO/quyền), Audit/Media (ghi lọc/private URL). Không dựng mọi service trước: viết cùng giai đoạn tính năng, tận dụng logic hiện có và một đường ghi.

### 4.7. Chỗ DB chưa tự bảo đảm → lớp chặn cụ thể

| Khoảng trống ở mục 1 tài liệu DB | Chặn ở đâu |
|---|---|
| Đơn rỗng, subtotal khác tổng dòng | OrderService transaction, ≥1 SKU, giá server, tổng từ item; client không ghi tổng |
| Chuyển status/history/mốc thời gian/cancel_reason | OrderStatusService, expectedStatus + lock, bảng 4.3, history cùng transaction |
| Sale sai SKU/qty/lô, hoàn quá lượng, quantity lệch ledger | InventoryService trong transaction của đơn, đối chiếu item và ledger, M1 chống lặp |
| Coupon active/hạn/min/limit, used_count lệch usage | CouponService quote rồi consume confirmed, khóa coupon/counter + unique usage |
| usage.user_id NULL dù đơn có user | CouponService lấy chủ từ order; guest không dùng, không nhận user_id tùy ý |
| Balance lệch ledger, reward lặp/không truy được review | LoyaltyService khóa user/M1; M2 snapshot, M4 chỉ khi thưởng review |
| Cây nhiều cấp vòng lặp/product không có SKU | CatalogService kiểm hậu duệ, sản phẩm bán cần SKU hoạt động; hoãn advisory lock, không tuyên bố chống mọi SQL/concurrency |
| Guest review, review không đúng mua hàng | ReviewService + trigger/FK hiện có; chỉ tài khoản/đơn delivered, không tự gán guest cho user |
| OAuth có bảng nhưng password NOT NULL | Hoãn tích hợp; AccountService phải thiết kế mật khẩu ngẫu nhiên hash/không login password khi làm OAuth, không tự thêm nullable password |
| Timestamp hỗn hợp/nullable, email reset, token polymorphic | UTC + Eloquent timestamps, AccountService chuẩn hóa/thu hồi token đúng tokenable; không SQL insert bỏ mốc |
| Log sửa được bằng SQL; assignee/handled_at tư vấn | Audit model/service chỉ ghi thêm + policy; ConsultationService kiểm role/active/mốc; SQL vẫn ngoài guard |

Các lớp trên là chặn từ ứng dụng, không đổi nghĩa CHECK/FK hiện có. Truy cập SQL bảo trì phải có quy trình riêng, không khẳng định bất biến DB được bảo vệ tuyệt đối bằng model.

### 4.8. Migration mới — phân theo thời điểm bật tính năng

**Chưa migration nào dưới đây đã được tạo hoặc áp dụng.** Không sửa migration lịch sử, không bổ sung đồng loạt trước MVP.

| Mã | Thay đổi đề xuất, không phải cột hiện có | Làm khi nào/lý do |
|---|---|---|
| M1 kho | inventory_movements.operation_key VARCHAR(160) UNIQUE NOT NULL; backfill log cũ `legacy:inventory:<id>` | Giai đoạn 2, chống nhập/sale/return retry; key mỗi movement, không unique order_id |
| M1 điểm | loyalty_transactions.operation_key tương tự, legacy theo ID | Giai đoạn 5 khi LoyaltyService hoạt động; chưa cần ở MVP |
| M2 | orders thêm coupon_discount_amount, points_discount_amount, **manual_discount_amount**, point_value_vnd NUMERIC(12,0), loyalty_reward_points INTEGER, loyalty_policy_snapshot JSONB object; CHECK không âm và tổng ba phần bằng discount_amount khi snapshot đầy đủ | Trước bật điểm giai đoạn 5; tách giảm tay/coupon/điểm, giữ giá quy đổi/reward và chính sách tỷ lệ/trần/làm tròn cho điều chỉnh new. Tiền đổi = points_used × point_value_vnd; không suy giá trị từ config mới |
| MS | Bảng mới shop_settings: key VARCHAR(100) PK, value JSONB NOT NULL, created_at/updated_at timestamptz; kiểu/giới hạn theo whitelist ở service | Giai đoạn 3 để admin chỉnh ngưỡng, mở rộng key điểm giai đoạn 5. Hiện DB vẫn 28 bảng; chỉ thêm khi triển khai |
| M3 | orders.request_fingerprint CHAR(64) nullable cho legacy, HMAC payload chuẩn hóa ban đầu | **Hoãn** đến public checkout; cần scope chủ đơn, chuẩn hóa dữ liệu, quản lý/đổi khóa HMAC. Không bắt MVP admin dùng |
| M4 | loyalty_transactions.review_id UUID nullable FK reviews RESTRICT, unique partial thưởng review và CHECK reason review có review_id | **Hoãn** cho đến bật thưởng review; backfill/đối soát trước unique, không thêm chỉ vì có ReviewResource |
| M5/M6 | Index theo query đo được / bảng quyền linh hoạt từ package | Chỉ khi dữ liệu hoặc quyền thực tế cần; native hai role chưa cần M6 |
| M7/M8 | Hoàn lượt coupon / returns-return_items cho hoàn một phần | Không làm v1; M7 không cần cho hủy new vì chưa tiêu lượt. M8 chỉ sau phát sinh nhu cầu hoàn một phần |

M2 backfill theo chứng cứ từng đơn, không suy rate từ coupon/config hiện tại; legacy chưa xác định để NULL và báo cáo đánh dấu thiếu snapshot. Không rewrite số tiền/điểm lịch sử. New khi bật điểm bắt buộc đủ snapshot từ service; trước bật phải đối soát các đơn new đang mở để giữ tiền đã báo. M1 không đổi qty/delta đã lưu; down không làm mất ledger. Migration MS tăng số bảng, các phần M1–M4 thêm cột/index; tài liệu DB thực tế chỉ cập nhật **sau** triển khai.

## 5. Lộ trình cho ra bản dùng được sớm

Không có giai đoạn “duyệt 27 câu hỏi” chặn code. Sáu quyết định chính đã chốt; các cấu hình điểm chưa cần ở bản đầu. Phạm vi theo thứ tự dưới đây, không xây hết service rồi mới nối giao diện.

| Giai đoạn | Thứ tự làm và đầu ra | Phụ thuộc | Độ phức tạp |
|---|---|---|---|
| **1 — Nền tối thiểu** | Baseline/backup và nhánh nâng → nâng stack → kiểm lại 9 resource → panel staff/admin, policy tiếng Việt → AccountService nhân viên tối thiểu → audit staff/PII → ẩn giá vốn/giá nhập ở mọi response | Source/DB hiện có, Composer tương thích; không OrderResource mới trước nâng xong | Vừa–cao, do nâng major |
| **2 — Đơn hàng + kho theo đơn** | M1 kho → OrderService/internal form coupon-points OFF → OrderStatusService + FEFO/sale/hoàn → điều chỉnh new admin → badge/tab/toast → phiếu HTML gộp dòng → bàn giao **bản đầu shop dùng được** | Giai đoạn 1; catalog/kho hiện có chỉ chỉnh đủ quyền và service cần dùng | Cao, logic transaction; phạm vi giới hạn |
| **3 — Hoàn thiện phần hiện có** | Catalog đọc staff → cảnh báo tồn/hạn → MS + Cài đặt ngưỡng → CSV tạo product/SKU → chỉnh nội dung/media nếu thiếu | Bản đơn-kho đã chạy; không trì hoãn giai đoạn 2 vì CSV/Settings | Vừa |
| **4 — Coupon, đánh giá, tư vấn** | CouponService quote/consume → CouponResource/usage → bật flag coupon → review moderation/view → scope/nhận/phân công tư vấn | OrderStatusService; đơn delivered cho review; không điểm/M2/M4 | Vừa–cao ở coupon |
| **5 — Điểm, Dashboard, báo cáo** | M1 điểm/M2 → Cài đặt tỷ lệ → LoyaltyService tích/trừ/hoàn/điều chỉnh new → bật điểm → Dashboard tài chính → CSV/export private | Đơn/coupon ổn định, snapshot/legacy đối soát; chỉ bổ sung index sau đo | Cao ở điểm; vừa ở báo cáo |
| **6 — Khi có nhu cầu thực tế** | Hồ sơ/địa chỉ nâng cao → giỏ/wishlist hỗ trợ → OAuth/token hỗ trợ → schema/retry Horizon; M3 lúc public checkout, M4 lúc thưởng review | Tính năng thực tế phát sinh; không bắt buộc để dùng shop | Thấp–vừa từng phần, tích hợp OAuth riêng có thể cao |

Giai đoạn 1 vẫn kiểm lại nội dung/tư vấn/resource hiện có sau nâng để tránh hồi quy; không phải làm hết các cải tiến tương lai của chúng. Horizon hiện có tiếp tục admin-only ngay từ nền; trang retry/schema mới không thuộc đường MVP.

### Tạo đơn thử trước Next.js

Form nội bộ là cách kiểm tra chính: staff chọn SKU, guest hoặc customer, người nhận, địa chỉ, phí ship → thấy preview → tạo new → đi qua các action thực tế. Không API checkout hoặc Next.js ở giai đoạn này.

Seeder phát triển gọi **OrderService và OrderStatusService giống giao diện**, không bypass kho/counter/history; dữ liệu giả và flag coupon/points OFF ở giai đoạn 2. Các kịch bản: đủ hàng một lô, nhiều lô FEFO, thiếu hàng, lô hết hạn, hủy trước/sau confirmed, delivered rồi returned. Thực hiện trên DB dev tách biệt; không seed đơn hoặc reset DB thật. Đến giai đoạn 4–5 mới thêm kịch bản coupon/điểm; review mẫu chỉ tạo sau delivered theo FK/trigger.

## 6. Checklist nghiệm thu theo giai đoạn

Đây là **việc phải kiểm khi triển khai**, chưa phải kết quả test của lượt chỉnh kế hoạch. Kiểm thủ công action thực tế và bổ sung test tích hợp cho tiền/kho/counter/quyền/concurrency; không làm một bộ test lớn cho chỉnh nhãn hoặc trang chỉ đọc.

### Giai đoạn 1 — nền và nâng framework

- [ ] Backup nguồn/DB, baseline Git không chứa secrets; lockfile chốt stack stable, Docker pin tag cụ thể. Không sửa migration lịch sử.
- [ ] 9 resource, relation manager/upload/audit hiện có hoạt động sau nâng; frontend Next.js hiện có vẫn chạy. Sanctum/Horizon/Redis/S3 tương thích.
- [ ] Admin vào panel và Horizon; staff chỉ vào phần được cấp; customer/inactive bị chặn cả URL/Livewire action. Không mở rộng isAdmin().
- [ ] Staff không nhận giá vốn/giá nhập qua table, form state, relationship, JSON, download hoặc export. Label/lỗi/in tiếng Việt.
- [ ] Staff audit đầy đủ; mở chi tiết liên hệ được phép hiện PII và tự log một lần, không reason/TTL; log không secrets/PII raw.
- [ ] Khóa/hạ role áp ngay request tiếp theo; không khóa/hạ admin cuối cùng; account mutation chỉ admin.

### Giai đoạn 2 — bản dùng được đầu tiên

- [ ] Staff tạo new từ form nội bộ, ≥1 SKU; snapshot/tổng tiền/history khớp. Coupon/points OFF bị chặn server, guest tạo được.
- [ ] Gửi lại cùng idempotency key không tạo hai đơn; key có sẵn không bypass policy hoặc làm đổi payload đơn trước.
- [ ] New không giảm kho, luôn warning chưa bảo đảm hàng; badge/toast/tab thấy đơn mới, không lặp toast hoặc mất form đang nhập.
- [ ] Confirmed FEFO qua nhiều lô, loại hết hạn, đủ sale/order_id; hết hàng hoặc hai đơn tranh kho cuối rollback sạch và không âm.
- [ ] Hai action cùng expectedStatus chỉ một tác động; status/history/mốc thời gian đồng bộ; không nhảy trạng thái sai.
- [ ] Hủy new không tăng kho; hủy confirmed/packing hoàn đúng lô một lần; shipping chỉ returned khi hàng về. Return/hàng hỏng không làm tồn bán được tăng sai.
- [ ] Admin điều chỉnh new có preview/lý do/audit; staff không giảm tay/sửa dòng, confirmed khóa tài chính/liên hệ. Không xóa đơn/log.
- [ ] Màn hình hàng mua/phiếu khách gộp SKU cùng snapshot giá; tab kho giữ lô, phiếu không giá nhập/ghi chú nội bộ.
- [ ] Seed dev gọi cùng service và không bypass bất biến; shop dùng được tạo → xác nhận → đóng → gửi → giao, hủy/hoàn/in.

### Giai đoạn 3 — catalog, cảnh báo, CSV và cài đặt

- [ ] Staff chỉ đọc catalog; không tạo brand/category/SKU gián tiếp qua relationship picker hoặc request sửa tay.
- [ ] Cảnh báo loại đúng lô hết hạn; đổi ngưỡng Settings áp sau commit, không chỉnh được secrets/SQL/flag chưa triển khai.
- [ ] CSV duplicate/SKU-slug trùng/brand không biết/encoding sai/giá vượt giới hạn báo đúng dòng; không tạo product thiếu SKU hoặc ghi kho từ CSV.
- [ ] Lỗi một nhóm import không làm nhóm đó ghi một nửa; kết quả thể hiện rõ nhóm đã nhập, retry không tạo trùng; không upsert đè giá.
- [ ] Ảnh private đúng owner/product/SKU, record gỡ không làm hỏng snapshot ảnh đơn; nội dung và cây danh mục giữ validation hiện có.

### Giai đoạn 4 — coupon, review, tư vấn

- [ ] Guest không coupon. New kiểm giá nhưng không usage/counter; hủy new không mất lượt. Confirmed kiểm lại active/hạn/min/tổng/per-user và ghi usage-counter-kho trong một transaction.
- [ ] Hai đơn tranh lượt cuối chỉ một confirmed; hết mã/đổi điều kiện thì chặn, không tự tăng total; admin điều chỉnh new hoặc staff hủy tạo lại.
- [ ] Hủy/returned sau confirmed giữ lượt; used_count bằng usage đã tiêu thụ; mã/cấu hình đã dùng không sửa làm sai lịch sử. Coupon không cộng giảm tay v1.
- [ ] Review đúng user/product/đơn delivered; guest hoặc đơn chưa giao bị chặn; duyệt/ẩn/phản hồi cập nhật view đúng, không có reward review chưa triển khai.
- [ ] Hai staff nhận một tư vấn chỉ một thành công; staff không thấy PII của yêu cầu người khác; admin phân công lại; handled_at đúng status.

### Giai đoạn 5 — điểm, Dashboard và xuất

- [ ] M1 điểm/M2 legacy đối soát, snapshot đầy đủ ở đơn mới; tỷ lệ có cấu hình hợp lệ trước bật. Guest không tích/đổi.
- [ ] Redeem new/refund cancel/earn delivered/revoke returned chỉ một lần, balance khớp ledger; điều chỉnh new đảo/trừ đúng trong cùng transaction.
- [ ] Đổi config không đổi đơn cũ; thiếu balance khi thu hồi reward không âm, có audit/cảnh báo phần thiếu; không dựng số dư nợ giả.
- [ ] Báo cáo status delivered/mốc delivered_at, returned bị loại khỏi giá trị đang tính; FEFO nhiều dòng không nhân tổng hoặc top bán; không gọi số này tiền đã thu/lãi ròng.
- [ ] Staff không truy vấn tài chính/bulk PII; admin bulk PII có lý do + xác nhận mật khẩu, private file và kiểm lại quyền lúc tải.
- [ ] CSV tiếng Việt/chống công thức; export lớn có giới hạn/queue, lỗi và retry không lộ dữ liệu; cache tách role/filter.

### Giai đoạn 6 — chỉ nghiệm thu phần được chọn làm

- [ ] Giỏ/wishlist chỉ hỗ trợ, không reserve hoặc sửa đơn; cart cleanup dựa tuổi hợp lệ, không phá giỏ đang dùng.
- [ ] OAuth triển khai thực tế mới mở UI; token/recovery không hiển thị secrets, đúng tokenable; thu hồi có audit.
- [ ] Retry Horizon qua service có guard/M1, không ghi kho/điểm/coupon lặp; staff vẫn không được vào.
- [ ] M3 trước public checkout, M4 trước thưởng review, M8 trước hoàn một phần nếu bật; không tự thêm mọi migration chỉ để hoàn thành checklist.

## 7. Rủi ro và cách giảm thiểu

| Rủi ro / giới hạn đã biết | Cách xử lý |
|---|---|
| Nâng major làm hỏng resource/upload/actions | Baseline + backup, nâng từng bước, kiểm 9 resource trước đơn; rollback bằng source/image cũ phù hợp DB, không sửa history migration |
| New không giữ kho/lượt coupon | Warning rõ; revalidate confirmed, rollback nguyên đơn khi thiếu; trao đổi lại trước điều chỉnh/cancel-create |
| Staff xem liên hệ như công việc thường ngày | Che list, detail theo quyền, tự audit; không ép reason/TTL; không cấp hồ sơ/PII export hàng loạt |
| V1 mọi staff xử lý mọi đơn, chưa giao đơn riêng | Ghi rõ scope; không giả có assignee; chỉ thêm phân công khi shop cần, bằng migration mới |
| Hủy sau confirmed không hoàn lượt coupon | Điều kiện dùng phải rõ; report phân biệt consumed/delivered; muốn hoàn lượt sau này cần thiết kế lại M7 chống hoàn lặp |
| Đơn chỉ điều chỉnh new, return chỉ toàn bộ | Preview/tổng tính server; sau confirmed không sửa tài chính. Hoàn một phần chưa hỗ trợ, không mô phỏng bằng chỉnh dòng; M8 khi thực tế cần |
| Chia lô gây nhiều dòng, return sai hoặc ảnh mất | Gộp SKU + snapshot giá cho khách, tab lô riêng; đúng lô gốc/ledger; media immutable, cleanup xét mọi reference |
| Inventory quantity không phải hàng vật lý/quarantine | Là tồn chưa phân bổ; movement trả+hỏng khi nhận hàng không bán lại; expired không bán; không công bố stock vật lý chưa có |
| M1/M2 backfill sai, cấu hình điểm đổi sau đặt | Legacy đối soát/nullable khi thiếu chứng cứ; giữ snapshot, không rewrite tiền/ledger; chỉ bật điểm khi đủ cấu hình |
| Thu hồi thưởng thiếu balance | Cap số thu hồi ở balance, audit/cảnh báo thiếu; không âm và không chặn nhận hàng. Chính sách nợ điểm là mở rộng sau |
| CSV/file lớn, công thức nguy hiểm, PII rò | Giới hạn/preflight/transaction từng nhóm, private files/CSV escape/policy download, log không raw file/PII |
| Tree concurrent/SQL bypass model/log | Service validation đủ cho ít admin, không cho bulk tree move; giới hạn còn được ghi rõ, advisory lock khi cần. Không giả model bảo vệ SQL trực tiếp |
| Retry/job hoặc toggle tính năng làm lặp/mất nghiệp vụ cũ | expectedStatus/M1/cùng transaction; job sau commit; ngừng áp mới vẫn xử lý đúng đơn đã có coupon/điểm |

## 8. Các quyết định đã chốt và phần còn để sau

**Sáu câu hỏi trước code đã được bạn trả lời và đã áp dụng ở đầu tài liệu. Không cần duyệt lại.** Không còn câu hỏi chặn giai đoạn 1–2; lượt triển khai tiếp theo bắt đầu từ nền/nâng stack, không phải tạo OrderResource ngay trên Laravel 11.

Những mặc định triển khai chưa phải một yêu cầu đã được bạn chọn được gom tại đây, thay vì rải `[cần xác nhận]`:

| Mặc định của kế hoạch | Lý do / phương án thay thế |
|---|---|
| Native policy, mọi staff xử lý mọi đơn; tư vấn theo assigned_to | Đủ cho vài người, không bảng quyền/assignee mới. Nếu muốn phân công đơn hoặc quyền từng người, đề xuất riêng trước khi mở scope |
| Hủy confirmed/packing; shipping chỉ returned sau hàng về | Kho đã trừ/đã gửi phải đối soát thực tế. Nếu shop cần trạng thái chờ hoàn, thêm thiết kế mới, không giả enum hiện có hỗ trợ |
| Giảm tay chỉ admin/new, không cộng coupon v1 | discount_amount hiện chỉ một tổng, tránh mơ hồ loại giảm. M2 tách ba phần khi bật điểm; chính sách chồng khuyến mãi có thể mở sau |
| Giữ point redeem ở new, earn ở delivered; thiếu điểm thu hồi audit | Đây là mặc định kế hoạch cũ, **chưa bật tính năng**. Có thể chọn redeem confirmed để không giữ điểm ở new, hoặc nợ điểm có schema riêng; quyết định lại khi chủ shop yêu cầu triển khai điểm, không chặn MVP |
| Tỷ lệ điểm/mức trần, tồn thấp 5/hạn 30 ngày | Ngưỡng là defaults admin có thể sửa ở Cài đặt. Điểm tắt cho đến admin cấu hình; không tự coi 1 điểm/10.000 VND và đổi 100 VND là quyết định đã chốt |
| Review chỉ tài khoản mua đúng product, delivered; không reward review | Khớp DB/trigger. Guest review cần xác minh thiết kế riêng, reward cần M4; hoãn đến nhu cầu thực tế |
| CSV tạo mới, phiếu HTML, polling đơn mới | Không thêm package, dùng được sớm. XLSX/PDF/notification ngoài chỉ đề xuất khi có nhu cầu và tương thích stack mới |

Giai đoạn 1–4 đã triển khai: nền, đơn/kho, catalog/CSV/Cài đặt, coupon/đánh giá/tư vấn. Giai đoạn 5 đã triển khai **Dashboard, báo cáo và CSV**; theo yêu cầu chủ shop, **tạm hoãn toàn bộ điểm thưởng**, M1 điểm/M2 snapshot/tỷ lệ/thưởng review vẫn tắt/chưa tạo. Kết quả ở [tiến độ](admin-progress.md) và [hướng dẫn báo cáo](../reports.md). Giao diện bán hàng Next.js làm sau trang quản trị. Lô có lịch sử vẫn khóa ngày/mã lô; chỉnh hạn cần action đối soát riêng thay vì CRUD.
