# Chốt phạm vi: module, nghiệp vụ, chức năng học từ Sephora

Cập nhật 31/12/2026. Đây là phạm vi làm việc đã chốt để bắt đầu giao task. Tiến độ theo dõi tại [Lịch làm việc](lich-lam-viec-sephora.md). Thay đổi phạm vi thì sửa file này trước, ghi ngày vào mục 8.

Trạng thái chốt:
- **Đã chốt (chủ shop duyệt 27/12/2026):** danh sách module, quy tắc nghiệp vụ và các con số trong file này, những gì không làm, thứ tự ưu tiên (D4), Ưu đãi chỉ hiện mã đánh dấu công khai (D2).
- **Lối vào chatbot (chủ shop chốt 27/12/2026):** nút Chatbot luôn hiện trên header và thanh dưới mobile, bấm vào báo "Sắp ra mắt" cho đến khi chatbot làm thật.
- **Lối vào Xếp cốp ở chế độ live (D6, chủ shop chốt 31/12/2026):** nút Xếp cốp luôn hiện, ở chế độ live bấm vào báo "Sắp ra mắt" giống Chatbot; chế độ preview vẫn mở demo như hiện tại.
- **D1, D3 (chủ shop chốt 27/12/2026):** Xếp cốp và chatbot làm **sau cùng**, khi các module khác đã xong. Đến lúc đó Xếp cốp giữ nguyên giao diện, logic, nghiệp vụ như web hiện tại; chatbot chỉ tách thư mục riêng và dựng khung ban đầu.
- **D5 (chủ shop chốt 27/12/2026):** Figma gửi theo từng giai đoạn. Task giao diện của màn nào chờ link Figma của màn đó.

## 1. Nguồn và cách dùng

Nguồn là báo cáo nghiệp vụ trang chủ Sephora Hoa Kỳ (khách chưa đăng nhập, quan sát 27/12/2026). Báo cáo chỉ ghi những gì hiện trên màn hình, chưa kiểm chứng xử lý máy chủ, giỏ, thanh toán, đổi điểm hay cộng dồn mã.

Vì vậy:
- Origin học **mẫu hiển thị và luồng khách thấy được** của Sephora, giữ gần nhất có thể.
- **Quy tắc tính toán** trong file này là quy tắc của Origin do PM đề xuất, không phải quy tắc Sephora đã xác minh.

## 2. Ràng buộc chung cho mọi module

1. **Store quyết định giá, tồn, đơn khi bật kết nối** ([Kết nối Store](store-integration.md)). Web chỉ hiển thị số từ projection công khai, không tính lại. Hàng thiếu ánh xạ, cũ, tắt hoặc đồng bộ lỗi không được coi là bán được.
2. Web chỉ sửa nội dung trong allowlist `storeWebContentFields()`: sản phẩm (slug, mô tả, cách dùng, thành phần, `attributes`, `skin_types`, `is_featured`, xuất xứ, số công bố), biến thể (`compare_price`), thương hiệu, danh mục (ảnh, slug, thứ tự).
3. Checkout không có thanh toán, điểm thưởng tắt, một mã giảm giá mỗi đơn. Không thêm package hay tích hợp khi chưa duyệt.
4. **Xếp cốp và chatbot là chức năng cố định.** Giữ route `/xep-cop` và mã Xếp cốp hiện có; nút Chatbot luôn hiện, báo "Sắp ra mắt". Nút Xếp cốp luôn hiện; ở chế độ live báo "Sắp ra mắt" (D6), chế độ preview mở demo. Đây là tiêu chí nghiệm thu của mọi task giao diện.
5. Giao diện làm lại theo Figma của chủ shop, gửi theo từng màn khi đến giai đoạn đó; mẫu bố cục Sephora chỉ dùng khi Figma chưa quy định.
6. Làm lại giao diện chung (header, footer, thanh dưới mobile) không được làm mất hay hỏng Xếp cốp hiện tại.

## 3. Module áp dụng

Mỗi module ghi: Sephora có gì → Origin làm gì → quy tắc → nguồn dữ liệu → task.

### M1. Điều hướng danh mục (A1, A2)
- **Sephora:** mỗi ngành có "Tất cả …", nhóm con, rồi lối theo Mới, Bán chạy, Đồ mini, theo vấn đề da, theo ngân sách ("dưới 15$, 25$…").
- **Origin:** mega menu desktop, menu trượt mobile. Mỗi danh mục cha: "Tất cả", danh mục con, "Mới về", "Bán chạy", "Theo loại da", "Theo ngân sách".
- **Quy tắc:**
  - Hai cấp danh mục như hiện có ([Danh mục](category-management.md)); không thêm cấp ba.
  - "Theo loại da" lọc theo `skin_types`; "Theo vấn đề" lọc theo khóa trong `attributes` (shop điền).
  - Mốc ngân sách cố định: dưới 200.000 ₫, 500.000 ₫, 1.000.000 ₫. Chủ shop đổi trong cấu hình.
- **Dữ liệu:** `/navigation`, `/categories`, bộ lọc giá của `/products`.
- **Task:** N1, U0, U1.

### M2. Thẻ sản phẩm (A3)
- **Sephora:** hình, thương hiệu, tên, giá, giá cũ, khoảng giá, sao và số đánh giá rút gọn, nhãn NEW / LIMITED EDITION / ONLINE ONLY.
- **Origin:** thẻ dùng chung cho mọi danh sách.
- **Quy tắc:**
  - Một biến thể: một giá. Nhiều biến thể khác giá: khoảng "từ … đến …".
  - Giá cũ và % giảm chỉ hiện khi `compare_price > price`; % làm tròn xuống số nguyên.
  - Số đánh giá rút gọn: 1.200 → "1,2K". Lấy từ `product_review_stats`.
  - Nhãn **Mới**: tạo trong 30 ngày (cấu hình). Nhãn **Phiên bản giới hạn**, **Chỉ bán online**: cờ nội dung do shop bật (khóa trong `attributes`).
  - Hết hàng: nút thêm giỏ tắt, ghi "Hết hàng"; không ẩn sản phẩm khỏi danh sách.
- **Task:** N1, U1.

### M3. Xem nhanh (A4)
- **Sephora:** Quicklook trên mọi dải sản phẩm.
- **Hiện có:** `components/features/products/quick-view.tsx`, `lazy-quick-view.tsx`, đã dùng ở trang chủ, danh sách, chi tiết, giỏ.
- **Origin:** giữ modal hiện có, chỉnh theo Figma và đủ: ảnh, chọn biến thể, giá, tồn (`in`/`low`/`out`), thêm giỏ, liên kết trang chi tiết.
- **Quy tắc:** dùng API chi tiết và giỏ có sẵn; giá trả từ server; Escape đóng, focus trở về nút mở. Mobile: mở trang chi tiết thay modal.
- **Task:** U1.

### M4. Tìm kiếm (A5)
- **Sephora:** một ô tìm, cùng hàng với tài khoản và giỏ; mobile giữ cạnh logo.
- **Hiện có:** header gợi ý tối đa 5 sản phẩm khi gõ; trang `/search`; tìm không dấu bằng `LIKE` trên cột chuẩn hóa.
- **Origin:** mở rộng gợi ý thành sản phẩm, thương hiệu, danh mục; chịu lỗi gõ theo [kế hoạch mục 7](ke-hoach-tinh-nang-mo-rong.md); trang kết quả lọc theo thương hiệu, giá, loại da, sắp xếp.
- **Quy tắc:** gợi ý tối đa 8 dòng, gọi sau 250 ms dừng gõ, không cache theo khách. Không tìm thấy thì gợi ý danh mục và từ khóa gần đúng; chỉ gợi ý chatbot khi chatbot đã bật.
- **Task:** N1, U1.

### M5. Dải bán hàng trên trang chủ (A6, A7, A8)
- **Sephora:** Limited Time Sale, Bestsellers, Just Dropped, Chosen For You.
- **Origin:**
  - **Giảm giá** (`/sale`): sản phẩm có `compare_price > price`.
  - **Mới về:** theo ngày tạo.
  - **Bán chạy:** nếu Store công bố số liệu thì dùng; nếu chưa, dùng `is_featured` và ghi "Shop gợi ý".
  - **Đã xem gần đây:** đã có (`homepage/recently-viewed.tsx`, `lib/recently-viewed.ts`), lưu ở trình duyệt, không gửi server. Giữ, chỉnh tối đa 12 sản phẩm nếu đang khác. Thay cho cá nhân hóa của Sephora.
- **Quy tắc:** dải ẩn khi rỗng; mobile hiện 2 thẻ và lộ mép thẻ thứ 3.
- **Task:** N1, U1.

### M6. Trang Ưu đãi (A9)
- **Sephora:** Beauty Offers gom mọi ưu đãi, mỗi thẻ ghi quyền lợi, điều kiện, hạn, nút Áp dụng.
- **Origin:** trang `/uu-dai` liệt kê mã đang chạy mà shop đánh dấu công khai.
- **Quy tắc:**
  - Thẻ ghi: mức giảm, tiền hàng tối thiểu, giảm tối đa, ngày hết hạn, "cần tài khoản đã xác minh email".
  - Ẩn mã hết hạn, chưa bắt đầu, tắt hoặc hết lượt.
  - Nút "Lưu mã" chỉ lưu mã vào phiên để điền sẵn ở checkout; kiểm tra và tính giảm vẫn ở server lúc checkout như [quy tắc coupon](promotions.md).
  - Không quảng bá ưu đãi điểm, quà tặng, nhân điểm (mục 5).
- **Task:** N2, U4.

### M7. Bộ sản phẩm (A10)
- **Sephora:** giá bộ cạnh "giá trị bộ".
- **Origin:** chỉ hiện khi Store cung cấp cả giá bán và giá tham chiếu của bộ. Không tự cộng giá lẻ thành "giá trị".
- **Task:** chờ Store; chưa xếp lịch.

### M8. Khu vực giao (A13)
- **Sephora:** tách "được xem" khỏi "giao được".
- **Origin:** trang chi tiết có ô chọn tỉnh/quận, báo "Giao được" hoặc "Chưa giao tới khu vực này" theo `checkout/areas`. Không chặn xem hàng.
- **Task:** N3, U2.

### M9. Điều hướng mobile (A11)
- **Sephora:** thanh dưới 6 mục: Home, Shop, Offers, Me, My Store, AI Beauty.
- **Origin:** thanh dưới cố định 6 mục: **Trang chủ, Danh mục, Ưu đãi, Xếp cốp, Chatbot, Tài khoản**. Giỏ giữ ở header. Chatbot báo "Sắp ra mắt"; Xếp cốp ở chế độ live cũng báo "Sắp ra mắt" (D6).
- **Task:** U0.

### M10. Hỗ trợ (A12)
- **Sephora:** FAQ, đổi trả, vận chuyển, liên hệ.
- **Origin:** giữ hai trang chính sách, thêm trang FAQ tĩnh; footer gom các liên kết này.
- **Task:** U4.

## 4. Hai chức năng cố định

Cả hai làm **sau cùng**, khi các module M1–M10 đã xong (D1, D3). Trước đó chỉ cần giữ chúng không bị hỏng.

### 4.1 Xếp cốp
- **Đến lúc làm:** giữ nguyên giao diện, logic và nghiệp vụ như web hiện tại. Phần "mục tiêu" bên dưới là hướng nâng cấp, chỉ làm khi chủ shop yêu cầu thêm.
- **Hiện trạng:** demo chỉ chạy ở chế độ preview. Ở chế độ live (web thật), `app/xep-cop/page.tsx` trả 404 và link trong `header.tsx`, `category-navigation.tsx` bị ẩn. Cấu hình mẫu S/M/L, ngăn, giá vỏ, tồn minh họa nằm trong `frontend/src/data/case-preview.ts`; giỏ demo lưu trong phiên trình duyệt.
- **D6 (đã chốt):** ở chế độ live, nút Xếp cốp hiện và báo "Sắp ra mắt"; không mở `/xep-cop` (vẫn 404 ở live). Làm trong U0.
- **Mục tiêu:** chạy ở chế độ live.
  - Sản phẩm trong ngăn lấy từ API công khai; giá và tồn là số Store, lấy lại ở server khi thêm giỏ.
  - "Thêm cả bộ vào giỏ" gọi API giỏ có sẵn cho từng biến thể. Không có luồng đơn riêng, trình duyệt không gửi giá.
  - Thiếu hàng ở một món: báo rõ món nào, không thêm nửa bộ khi khách chưa đồng ý.
- **Khi nâng cấp mới cần:** biết vỏ cốp có là sản phẩm trong Store không (nếu không, giá vỏ không vào được đơn Store), kích thước sản phẩm, kích thước cốp, giá vỏ (S1).
- **Giữ nguyên:** route `/xep-cop`, `frontend/tools/check-case-draft.mjs`, `frontend/tools/check-case-builder.mjs`.
- **Task:** X0 trong đợt này; X1, U3 để đợt sau.

### 4.2 Chatbot tìm kiếm (LLM)
- **Đã chốt:** dùng LLM. Dữ liệu tư vấn do shop gửi. Đến lúc làm (sau cùng) chỉ **tách thư mục riêng và dựng khung ban đầu** (task C0). Các bước dưới đây là thiết kế cho đợt làm thật sau đó.
- **Đợt làm thật (sau C0, khi chủ shop yêu cầu):**
  1. Cờ cấu hình, mặc định tắt. Khi bật thì nút mở khung chat thay cho thông báo "Sắp ra mắt".
  2. Endpoint server `POST /api/v1/chat`: giới hạn tần suất, giới hạn độ dài, trần chi phí ngày và phiên.
  3. Công cụ cho mô hình: tìm sản phẩm, đọc chi tiết, đọc giá và tồn từ API công khai. Mô hình không tự nêu giá hay tồn.
  4. Lọc dữ liệu cá nhân trước khi gửi: không gửi tên, số điện thoại, email, địa chỉ, đơn hàng.
  5. Không lưu hội thoại gắn tài khoản khi chưa có chính sách.
  6. Bộ kiểm bằng dữ liệu giả: không bịa sản phẩm, không nêu giá ngoài dữ liệu, từ chối ngoài phạm vi.
- **Quyết định khi bắt đầu đợt làm thật:** nhà cung cấp mô hình (PM đề xuất Claude API, gọi từ backend, khóa trong `.env`), cách thêm SDK, trần chi phí.
- **C0 trong đợt này:** tạo thư mục riêng cho chatbot ở backend và frontend, cờ cấu hình mặc định tắt, README thư mục ghi thiết kế ở trên. Không gọi nhà cung cấp, không thêm package, không thêm route chạy thật.
- **Chờ dữ liệu shop (S2–S4):** tri thức tư vấn, quy tắc từ chối y tế, giọng điệu, bộ câu hỏi nghiệm thu.
- **Task:** C0 trong đợt này; C1–C4 để đợt sau.

## 5. Không làm trong đợt này

| Sephora | Lý do |
|---|---|
| Beauty Insider, đổi điểm, nhân điểm, hạng VIB/Rouge | Điểm thưởng tắt; cần chính sách shop |
| Quà tặng theo ngưỡng chi, mua 3 tặng 1, giảm theo hãng | Đổi lõi giá/đơn do Store quyết định; cần hợp đồng Store mới |
| Cộng dồn nhiều mã | Giữ một mã mỗi đơn |
| Auto-Replenish, thẻ tín dụng, trả sau, thẻ quà tặng | Cần thanh toán |
| Giao trong ngày, mua theo cửa hàng, tồn theo điểm bán | Chỉ có một nguồn tồn là Store |
| Đặt lịch trang điểm, sự kiện | Cần lịch, nhân sự, quy tắc hủy |
| Đăng ký nhận tin email/SMS | Cần bảng, đồng ý nhận tin, hủy đăng ký; làm sau |
| Bài hướng dẫn mua | Bài viết đã gỡ (migration 07/12/2026); thiết kế riêng nếu bật lại |
| Chọn thị trường, đa quốc gia | Chỉ bán trong nước |
| Cá nhân hóa theo hành vi | Thay bằng "Đã xem gần đây" |

## 6. Thứ tự ưu tiên

1. M4 Tìm kiếm, M2 Thẻ sản phẩm, M1 Điều hướng (N1).
2. M8 Khu vực giao (N3).
3. M6 Ưu đãi (N2).
4. Giao diện theo Figma (U0–U4), từng màn khi có link, kèm M3, M5, M9, M10.
5. Sau cùng: Xếp cốp giữ như hiện tại (X0 kiểm lại sau đổi giao diện), chatbot tách thư mục và dựng khung (C0).
6. Để đợt sau: Xếp cốp nâng cấp (X1), chatbot làm thật (C1–C4), M7 Bộ sản phẩm khi Store sẵn sàng.

Model cho từng task, trạng thái và ngày xem trong [Lịch làm việc](lich-lam-viec-sephora.md).

## 7. Quy tắc giao việc

- Mỗi lúc một worker `codex`, worktree riêng tách từ `origin/main`. Chọn model nhỏ nhất làm được việc; luna cho tài liệu và tìm kiếm, terra cho giao diện, sol cho API và test, astra cho tiền, đơn, tồn, quyền, đồng bộ Store, migration, lõi chatbot.
- Model nhỏ sai hai lần cùng một lỗi thì báo chủ shop và đề xuất lên một bậc. Không dùng max, ultra, Fast.
- Mỗi task ghi: mục tiêu, file đọc và sửa, điều không được làm, cách kiểm tra.
- Điều không được làm chung: không sửa `.env` hay dữ liệu local; không `migrate:fresh`, seed; không thêm package; không ghi `orders`, `order_items` legacy; không đổi session admin và khách; không đổi hợp đồng Store; không bỏ Xếp cốp, chatbot.
- Kiểm tra theo [backend/AGENTS.md](../backend/AGENTS.md) và [frontend/AGENTS.md](../frontend/AGENTS.md); giao diện kiểm desktop, mobile, bàn phím, Console.
- Không push, tạo PR, merge, deploy khi chủ shop chưa đồng ý.

## 8. Lịch sử thay đổi phạm vi

| Ngày | Thay đổi |
|---|---|
| 27/12/2026 | Chốt phạm vi lần đầu; gộp từ bản đề xuất cùng ngày. D2, D4 chốt theo đề xuất PM |
| 27/12/2026 | Chủ shop chốt D1, D3: Xếp cốp và chatbot làm sau cùng, Xếp cốp giữ như hiện tại, chatbot chỉ tách thư mục và dựng khung. D5: Figma gửi theo từng màn |
| 27/12/2026 | Chủ shop chốt nút Chatbot báo "Sắp ra mắt", giữ các con số, duyệt D2, D4. Ghi hiện trạng có sẵn (Xem nhanh, Đã xem gần đây, gợi ý tìm). Mở D6 về Xếp cốp ở chế độ live |
| 31/12/2026 | Chủ shop chốt D6: nút Xếp cốp ở chế độ live báo "Sắp ra mắt" |
