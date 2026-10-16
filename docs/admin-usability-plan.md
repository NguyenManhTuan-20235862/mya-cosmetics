# Kế hoạch làm phần quản trị dễ dùng hơn

Ngày lập: **16/10/2026**. Trạng thái: **đã triển khai U0–U4; U5 đã kiểm tra tự động, còn nghiệm thu trực tiếp với chủ shop và bố cục mobile**. Trình duyệt đánh giá bị timeout, chưa xác minh bố cục thực tế trên mobile. Hướng dẫn và kết quả kiểm tra tại [admin-usability.md](admin-usability.md). Các tài liệu plan admin trước đây là lịch sử, không thay thế kế hoạch trải nghiệm này.

## 1. Bản tóm tắt dành cho chủ shop

Mục tiêu: người không biết IT nhìn thấy việc cần làm, hiểu tác động trước khi bấm và hoàn thành các việc thường ngày mà không cần nhớ thuật ngữ hoặc quy tắc nhập số kỹ thuật.

| Thứ tự | Phần sửa | Kết quả chủ shop nhận được |
|---|---|---|
| U0 | Thống nhất câu chữ và cách trình bày | Dùng các tên dễ hiểu; nút ghi việc sẽ thực hiện |
| U1 | Đơn hàng | Biết đơn đang chờ gì; chốt phí giao riêng; có nút bước tiếp theo |
| U2 | Kho | Nhập số lượng dương, thấy tồn trước/sau, không phải tự nhập số âm |
| U3 | Sản phẩm và chọn hàng | Tìm bằng tên/ảnh/màu; biết sản phẩm còn thiếu ảnh, giá hay hàng |
| U4 | Tư vấn, đánh giá, mã giảm giá, báo cáo, banner/CSV | Ít thuật ngữ, có hướng dẫn và thông báo rõ ràng |
| U5 | Kiểm tra bằng tình huống thực tế | Thử bằng tài khoản chủ shop/nhân viên và người chưa dùng hệ thống |

**Mốc có ích đầu tiên:** sau U1–U2, shop xử lý đơn và nhập/xuất kho dễ hơn. Không chờ hoàn thiện toàn bộ trang quản trị mới bàn giao.

Phần triển khai vẫn nằm trong **Laravel/Filament**, không cần dựng trang admin bằng Next.js. Dự kiến không thêm package, migration, bảng hoặc cột; nếu phát hiện yêu cầu vượt phạm vi này thì ghi thành đề xuất riêng trước khi thực hiện.

## 2. Nguyên tắc và phạm vi

- Giữ thứ tự nhóm sidebar: Danh mục → Bán hàng → Kho → Tư vấn → Nội dung → Hệ thống. Giữ nút đóng/mở sidebar và biểu đồ đang có.
- Chủ shop có quyền admin; nhân viên vẫn bị giới hạn như hiện tại. Hiển thị nút hoặc ẩn trường không thay thế kiểm tra quyền phía server.
- Đơn `new` chưa giữ hàng; `confirmed` trừ FEFO và tiêu coupon trong transaction. Không tự động xác nhận khi lưu phí giao.
- Guest không coupon/điểm/review; coupon đã tiêu không hoàn lượt khi hủy/hoàn sau xác nhận. Không bật điểm, payment, Zalo, OAuth hay hoàn một phần.
- Không sửa trực tiếp tồn kho, tổng tiền, lịch sử hoặc counter bằng CRUD. Các action gọi service, giữ khóa bản ghi, revision/status và key chống thao tác trùng.
- Bớt trường hiện ra lúc đầu nhưng không bỏ dữ liệu tùy chọn hoặc làm mất nội dung cũ khi lưu. Chỉ dấu bắt buộc cho trường thật sự bắt buộc.
- Thông báo lỗi chỉ rõ ô nào cần sửa và cách tiếp tục; giữ dữ liệu vừa nhập. Thông báo thành công mô tả kết quả, không chỉ ghi “Đã lưu”.
- Không đưa tên Redis/Horizon, SQL, transaction, DTO hoặc version kỹ thuật vào hướng dẫn thao tác của chủ shop. Thông tin vận hành kỹ thuật để trong docs.
- Chưa commit/push/merge trong bước lập plan. Khi triển khai: kiểm tra Git, dùng nhánh công việc; push nhánh và PR theo quy tắc người dùng, không đẩy vào main.

## 3. U0 — Câu chữ và mẫu tương tác dùng chung

Thực hiện nền tối thiểu trước U1; phần còn lại áp dụng khi sửa từng màn hình, không dành một giai đoạn dài chỉ để đổi chữ.

| Hiện tại | Cách gọi đề xuất |
|---|---|
| Dashboard | Tổng quan |
| Coupon / lượt coupon | Mã giảm giá / Lịch sử sử dụng mã |
| SKU | Mã hàng (SKU); giải thích là mã riêng cho từng màu/phiên bản |
| Slug | Đường dẫn; gợi ý tự điền từ tên, có ví dụ, không ép người mới tự đặt |
| Tạo file CSV | Tải báo cáo CSV; giải thích có thể mở bằng Excel |
| Chứng cứ mua | Sản phẩm và đơn hàng đã mua |
| Sửa (yêu cầu tư vấn) | Xem và xử lý |

- Nút tạo mới có đối tượng: Thêm thương hiệu, Thêm mã giảm giá, Thêm banner; tránh “Thêm mới” ở nơi không rõ ngữ cảnh.
- Thống nhất hiển thị ngày `dd/mm/yyyy`, giờ Việt Nam, tiền có phân cách và đơn vị ₫; parse/validate vẫn là tiền VND nguyên phía server.
- Có trạng thái đang xử lý, khóa submit trong lúc gửi và giữ key khi retry. Không giả thành công trước khi service lưu xong.
- Thao tác thông thường ít xác nhận lặp; xác nhận trừ kho/hủy/hoàn/xử lý hàng loạt phải nói rõ hậu quả và số bản ghi.
- Dùng nhãn chữ cùng màu/icon; không chỉ dùng màu để phân biệt trạng thái. Lỗi xuất hiện gần trường và có tóm tắt khi form dài.

Nghiệm thu: chủ shop hiểu mã hàng, giá bán, phí giao và thao tác trên nút mà không cần xem tài liệu kỹ thuật. Đổi nhãn không đổi route, status, enum hoặc tên cột DB.

## 4. U1 — Đơn hàng là luồng ưu tiên

### 4.1. Đơn chờ gì và bước tiếp theo

- Đầu chi tiết hiển thị mã đơn, trạng thái, thời gian, tổng tiền và trạng thái phí giao; hàng mua/người nhận là thông tin chính.
- Một khu vực “Việc cần làm tiếp theo”, với nút chính theo trạng thái; các thao tác phụ như ghi chú/in phiếu/sửa liên hệ đặt ở nhóm riêng.
- Giữ tab và badge số đơn đã có. Bổ sung lối lọc đơn mới chưa chốt phí để chủ shop tìm việc cần làm.

| Tình trạng | Nút chính/giải thích |
|---|---|
| Mới, phí pending, admin | Chốt phí giao hàng |
| Mới, phí pending, staff | Cần chủ shop chốt phí giao trước khi xác nhận; không mở quyền tài chính cho staff |
| Mới, phí final | Xác nhận đơn |
| Confirmed | Bắt đầu đóng gói |
| Packing | Đã gửi hàng |
| Shipping | Đã giao thành công |
| Delivered/cancelled/returned | Hiển thị kết quả, không tạo bước tiếp theo giả; các action ngoại lệ theo quyền/luồng cũ |

Không làm người dùng hiểu nút vô hiệu hóa là hệ thống lỗi: ghi rõ thiếu phí, thiếu hàng hoặc đơn vừa thay đổi; việc kiểm tồn/quota quyết định vẫn diễn ra lúc server xác nhận.

### 4.2. Tách chốt phí khỏi điều chỉnh đơn

Hiện `adjust()` gọi lại quote và thay dòng hàng, nên không dùng nguyên action này cho thao tác chỉ nhập phí ship.

- Action **Chốt phí giao hàng** chỉ có phí, ghi chú/lý do và tổng tiền xem trước. Phí 0 là lựa chọn miễn phí rõ ràng, không tự coi pending là miễn phí.
- Bổ sung phương thức riêng trong OrderService: kiểm admin đang hoạt động, khóa đơn `new`, kiểm expected revision; đọc tiền/dòng hiện có, cập nhật shipping_fee, shipping_fee_status=final và total theo công thức hiện hành.
- Giữ nguyên items, snapshot đơn giá, subtotal, mã và mức giảm đang lưu; không tự áp giá catalog mới, tạo usage coupon hoặc trừ kho khi chốt phí.
- Lưu lịch sử/audit theo whitelist, ghi phí/tổng trước–sau; không log PII. Lưu lại cùng phí không tạo chuyển trạng thái hoặc tác động kho/coupon lặp.
- Nút **Điều chỉnh đơn** vẫn là thao tác admin khi new, có kiểm revision, preview và xác nhận thay hàng/giá hiện hành. Việc sửa phí sau khi đã chốt vẫn tuân điều kiện new/quyền admin, không mở sửa đơn đã xác nhận.
- Khi confirmed, giữ nguyên toàn bộ kiểm tra tồn/coupon hiện tại. Nếu mã không còn hợp lệ, giải thích cần chủ shop xem lại đơn; không tự bỏ mã hoặc tăng tiền âm thầm.

### 4.3. Xác nhận, hủy và hoàn

- Hộp xác nhận nêu rõ: xác nhận sẽ trừ kho; hủy new chưa có kho để hoàn; hủy sau xác nhận hoàn hàng theo quy tắc; coupon đã tiêu không được hoàn lượt.
- “Nhận hoàn toàn bộ đơn” tách khỏi hủy, bắt xác nhận đã nhận hàng; nhập số đã mở/hỏng theo từng lô, không bỏ bước đối soát lô mỹ phẩm.
- Sửa ghi chú hoặc chốt phí thành công hiện thông báo cụ thể; đơn đã bị người khác đổi thì yêu cầu tải lại, giữ phần nhập để người dùng đối chiếu nhưng không tự submit lại lên revision mới.
- In phiếu ghi đúng phí pending/final. Phân bổ lô và lịch sử đặt trong phần có thể thu gọn; sản phẩm mua vẫn gộp dễ đọc.

Nghiệm thu U1: người mới xử lý đơn new đến shipping bằng nút tiếp theo; staff hiểu khi nào cần admin; sửa phí không đổi giá/dòng hàng; thiếu kho, hết coupon, request trùng và thao tác hai người không gây sai dữ liệu.

## 5. U2 — Nhập/xuất kho không cần hiểu dấu âm

- Thay ô nhập delta có dấu bằng **Loại thao tác + Số lượng** dương cho nhập thêm, xuất ngoài đơn và hàng hỏng.
- Adapter phía server xác thực loại/số lượng rồi đổi sang delta phù hợp trước khi gọi InventoryService; không tin delta tùy ý gửi từ browser.
- Điều chỉnh kho chỉ admin: chọn Tăng/Giảm và lượng dương; vẫn là phần chênh lệch, không tự chuyển sang “ghi đè tồn thực tế”. Nhân viên không được thấy hoặc gọi action điều chỉnh.
- Form ghi rõ tên sản phẩm, màu/phiên bản, mã hàng, mã lô và hạn dùng. Ví dụ “Tồn hiện tại 20 → Sau thao tác dự kiến 15”.
- Preview chỉ tham khảo trước khi lưu; service khóa lô, đọc lại tồn và kiểm không âm. Kết quả lưu hiển thị tồn thật; không dựa vào con số cũ trên form để ghi đè.
- Phân biệt “Xuất ngoài đơn” với xuất bán: xử lý đơn đã có luồng tự trừ kho, không hướng dẫn xuất tay thêm một lần.
- Hoàn hàng của đơn tiếp tục làm tại trang đơn. Giữ lý do/ghi chú và operation_key ổn định khi retry.

Nghiệm thu U2: nhập 10, xuất 5, hỏng 2 đều điền số dương và có tồn trước/sau; từ chối lượng 0/sai kiểu/xuất quá tồn; retry không nhân đôi movement; staff không chỉnh kho trái quyền.

## 6. U3 — Thêm sản phẩm và chọn hàng bằng tên/ảnh

### 6.1. Lộ trình hoàn tất sản phẩm

Tổ chức lại màn hình theo các phần: **Thông tin → Giá/màu/phiên bản → Ảnh → Nhập hàng → Xem trên website**.

- Giai đoạn đầu dùng các section/tab và hướng dẫn sau lưu trên resource hiện có; không viết một wizard lớn lưu SKU/ảnh/kho cùng lúc.
- Phần chính: tên, thương hiệu, danh mục, mô tả, giá và phiên bản đầu tiên. Thông số key/value, loại da, xuất xứ, số công bố, barcode/khối lượng/giá vốn đặt trong phần bổ sung phù hợp; không làm mất giá trị cũ khi section thu gọn.
- SKU vẫn bắt buộc theo service; nhãn là “Mã hàng (SKU)”, có ví dụ. Không tự phát sinh mã mới hàng loạt hoặc đổi mã đã có trong đợt này.
- Sản phẩm chỉ một loại dùng “Mặc định”; loại nhiều màu dùng tên như “Đỏ gạch”, “Cam đào”, thuộc tính có ví dụ rõ ràng.
- Sau lưu có nút Thêm ảnh, Quản lý phiên bản, Nhập hàng, Xem trên website. Nút nhập hàng chỉ mở luồng kho đúng quyền, không tự tạo lô. SKU/lô tiếp tục lưu bằng service hiện có.
- Checklist phân biệt **đủ điều kiện bán theo API** và **khuyến nghị hoàn thiện nội dung**. Chưa có ảnh là nhắc bổ sung, không tự chặn bán nếu nghiệp vụ hiện tại cho phép.
- Toggle dùng “Bật hiển thị sản phẩm”; thông báo riêng nếu thương hiệu/danh mục tắt, không có SKU hoạt động hoặc hết hàng. Không gán “Đang bán” chỉ từ is_active=true; đối chiếu logic public catalog hiện tại.
- Danh sách có thumbnail, tên, khoảng giá/tồn còn hạn/trạng thái; các cột phụ có thể bật thêm, giữ quyền ẩn giá vốn.

### 6.2. Chọn sản phẩm dùng chung

- Các ô chọn trong đơn, kho và ảnh tìm bằng tên sản phẩm, tên phiên bản và mã hàng. Khi mở lại form, nhãn đầy đủ vẫn hiện, không tụt về chỉ một mã.
- Kết quả ưu tiên “Son ABC — Đỏ gạch”, dưới là mã/giá/tồn khi phù hợp. Ảnh nhỏ lấy qua endpoint có quyền; không mở public ảnh riêng tư để phục vụ picker.
- Truy vấn giới hạn số kết quả, eager load dữ liệu cần thiết, không preload toàn bộ catalog. Không đổi quy tắc SKU nào được phép chọn trong từng nghiệp vụ.
- Danh mục dùng tên đầy đủ theo cấp; giữ cách quản lý danh mục cha/con đang có và không viết lại cây danh mục ngoài phạm vi.

Nghiệm thu U3: người mới tạo sản phẩm có hai màu, thêm ảnh và nhập hàng theo hướng dẫn; tìm sản phẩm không cần nhớ mã; lưu form không mất trường cũ; staff không mở được action ghi hoặc xem giá vốn qua picker.

## 7. U4 — Các tiện ích còn lại

| Khu vực | Sửa trải nghiệm | Tiêu chí nghiệm thu |
|---|---|---|
| Tổng quan | Giữ thẻ/tab/biểu đồ, thêm lối tắt đúng quyền tới đơn mới, tư vấn và kho; lọc ngày nhanh Hôm nay/7 ngày/Tháng này | Phân biệt rõ chỉ số hiện tại với báo cáo theo kỳ; không gọi giá trị đơn đã giao là tiền đã thu/lợi nhuận |
| Tư vấn | Nút Xem và xử lý; hiển thị người phụ trách và hành động Nhận xử lý/Đánh dấu đã giải quyết theo luồng cũ | Giữ scope nhân viên, audit tự động và thông tin liên hệ được bảo vệ |
| Đánh giá | Nút Duyệt/ẩn/phản hồi, giải thích nội dung nào sẽ xuất hiện trên web | Không sửa nội dung/sao thay khách, không hiển thị review chưa duyệt |
| Mã giảm giá | Nhãn “Giảm theo %/Giảm số tiền”, ví dụ và xem trước điều kiện; giải thích giới hạn tổng/mỗi khách | Không làm đổi quota/consume/chính sách guest; không ngầm sửa điều kiện mã đã dùng |
| Báo cáo | Tên báo cáo dễ hiểu, ngày nhanh, “Hệ thống đang tạo file”; giải thích CSV mở bằng Excel và hạn tải | Giữ CSV, không thêm XLSX/PDF; lỗi có cách tạo yêu cầu mới đúng quyền, không bật retry job tùy ý; giữ xác nhận khi xuất PII |
| Nhập CSV | Tải mẫu → Điền dữ liệu → Tải lên → Kiểm tra → Nhập; chi tiết kỹ thuật đặt trong mục Hướng dẫn | Giữ UTF-8/dấu phẩy/giới hạn/tạo mới, chỉ rõ nhóm lỗi nào chưa nhập và không tạo trùng khi gửi lại |
| Banner | Giữ chọn vị trí/danh mục và ảnh desktop/mobile hiện có; thêm chọn đích đến bằng tên sản phẩm/danh mục hoặc nhập URL | Chỉ lưu link_url từ loại đích đã xác thực; chống URL nguy hiểm; giải thích bật banner sẽ thay banner đang hiện cùng vị trí |

Banner không thêm lại lịch hiển thị hoặc sửa cơ chế một banner hoạt động/vị trí đã có. Ảnh có đề xuất kích thước và ví dụ; không bắt chủ shop hiểu object key hay đường dẫn MinIO.

## 8. Các file dự kiến tác động khi triển khai

| Nhóm | Điểm sửa chính |
|---|---|
| Đơn hàng | OrderResource, Pages/ViewOrder, Pages/ManageOrders, views/filament/orders, OrderService |
| Kho | InventoryBatchResource, InventoryService nếu cần bổ sung dữ liệu trả về; giữ chữ ký/luồng cũ cho caller hiện có |
| Sản phẩm | ProductResource, Pages/CreateProduct/EditProduct/ViewProduct, RelationManagers, Support/VariantFields và helper chọn SKU |
| Câu chữ/sidebar | Panel provider, từng resource/page/view; label hỗ trợ dùng chung, không đổi nhóm sidebar |
| Nội dung/hỗ trợ | ContactMessageResource, ReviewResource, CouponResource, CouponUsageResource, BannerResource |
| Báo cáo/CSV | Pages/Reports/ImportProducts/Dashboard và views/filament/reports/catalog |
| Tài liệu/kiểm chứng | Hướng dẫn admin, tools/order-smoke.php, catalog-smoke.php, reports-smoke.php và smoke đúng phần thay đổi |

Đường dẫn lớp nằm trong `backend/app`; view trong `backend/resources/views`. Đây là dự kiến, kiểm tra lại working tree trước mỗi phase. Không sửa FE khách hàng hoặc file demo không liên quan chỉ để làm đẹp admin.

## 9. Nghiệm thu và kiểm thử

### 9.1. Kiểm tra kỹ thuật theo rủi ro

- U1: chốt phí pending/0/có phí; giữ nguyên snapshot/items/giảm giá; từ chối staff/đơn không new/revision cũ; confirmed kiểm kho/coupon; bulk vẫn đúng khi lẫn đơn chưa chốt phí.
- U2: nhập/xuất/hỏng/adjust đúng dấu ở server, giới hạn số lượng, không âm, chống trùng; hai thao tác cạnh tranh không ghi đè tồn.
- U3: tìm tên/mã/màu; cùng tên phiên bản không chọn nhầm; ảnh/giá vốn theo quyền; dữ liệu cũ không mất khi đổi form; checklist khớp public catalog.
- U4: mốc ngày theo giờ Việt Nam, file CSV đúng scope/hết hạn, import chỉ tạo mới, banner URL/đích đến hợp lệ, nội dung tư vấn/review không rò quyền.
- Reuse smoke/Livewire/service checks hiện có, chỉ bổ sung test cho thay đổi có rủi ro. Đổi nhãn đơn thuần kiểm bằng render/browser, không viết test soi mọi chuỗi chữ.
- Thử trạng thái rỗng/lỗi/đang gửi/thành công; tab bàn phím, focus lỗi, nhãn chữ, không cắt mất nút chính ở 390px/768px/desktop. Không tuyên bố đạt WCAG nếu chưa audit riêng.

### 9.2. Chủ shop dùng thử không có người chỉ từng nút

| Tình huống | Dấu hiệu đạt |
|---|---|
| Thêm một sản phẩm son có hai màu và nhập 10 sản phẩm | Biết tạo ở đâu, thêm ảnh/phiên bản, chọn đúng mã để nhập và biết tình trạng hiển thị |
| Xử lý một đơn website mới | Biết cần chốt phí, xác nhận, đóng gói và gửi hàng; hiểu khi nào kho bị trừ |
| Ghi nhận hai sản phẩm hỏng trong một lô | Không phải đoán dấu âm; thấy tồn dự kiến và kết quả đúng |
| Tạo mã giảm 10% tối đa 30.000 đ | Phân biệt mức giảm, trần, đơn tối thiểu và số lượt; biết guest không dùng |
| Nhận một tư vấn và tải báo cáo | Tìm được việc cần làm, biết file đang xử lý và tải ở đâu |

Ghi lại số lần phải hỏi, điểm dừng, nhập sai và khả năng tự sửa lỗi. Mục tiêu là hoàn thành đúng ba luồng cốt lõi mà không cần hướng dẫn kỹ thuật; đây là tiêu chí cần kiểm chứng, chưa phải kết quả đo.

## 10. Cách triển khai và bàn giao

1. Chốt phạm vi theo plan này; không cần thêm bộ câu hỏi dài để bắt đầu U0–U1.
2. Làm lần lượt U0 tối thiểu → U1 → U2 → U3 → U4 → U5; mỗi phần có thể review độc lập.
3. Sau mỗi phần báo trang/action đã đổi, cách thử, kết quả kiểm tra và giới hạn; cập nhật hướng dẫn thao tác tương ứng.
4. Commit theo thay đổi có ý nghĩa; push nhánh khi được yêu cầu, không tự merge vào main.
5. Nếu browser không truy cập được, báo rõ kiểm tra mã/render đã qua phần nào và để nghiệm thu tương tác ở trạng thái chưa hoàn tất.

Ngoài đợt này: thiết kế lại toàn bộ theme admin, thêm báo cáo/biểu đồ lớn, tích hợp vận chuyển, XLSX/PDF, thông báo ngoài ứng dụng, hoàn một phần, sửa DB cho tính năng mới hoặc mở rộng quyền staff.
