# Lịch làm việc: phạm vi Sephora, Xếp cốp, chatbot

Cập nhật 31/12/2026. Theo dõi tiến độ các task trong [Chốt phạm vi Sephora](chot-viec-sephora.md). Mỗi lần trạng thái đổi thì sửa dòng tương ứng và ghi ngày.

## Cách đọc

| Trạng thái | Nghĩa |
|---|---|
| ⬜ Chưa bắt đầu | Chưa giao worker |
| ⛔ Chặn | Chờ quyết định, dữ liệu hoặc Figma ghi ở cột "Chặn bởi" |
| 🔄 Đang làm | Worker đang sửa mã |
| 👀 Chờ review | Worker xong, PM đọc diff và kết quả test |
| 🔁 Sửa sau review | Chủ shop đồng ý, đã gửi lại cho đúng worker cũ |
| ✅ Xong | Đã review đạt, chủ shop duyệt; ghi commit hoặc nhánh |
| 💤 Đợt sau | Ngoài đợt này, chỉ làm khi chủ shop yêu cầu |

Quy tắc chung:
- Mỗi lúc chỉ **một** worker `codex` sửa mã, trong worktree riêng tách từ `origin/main`.
- Task sau chỉ bắt đầu khi task trước đã ✅ hoặc chủ shop cho phép.
- Không push, tạo PR, merge hay deploy khi chủ shop chưa đồng ý.
- Model nhỏ sai hai lần cùng một lỗi thì báo chủ shop và đề xuất lên một bậc. Không dùng max, ultra hay Fast.
- Mọi task phải giữ Xếp cốp hiện tại chạy được (chế độ preview); sau U0, nút Xếp cốp (live) và Chatbot báo "Sắp ra mắt".
- Task giao diện của màn nào chờ link Figma của màn đó; PM báo trước khi đến lượt.

## Quyết định

| # | Quyết định | Trạng thái | Ngày chốt | Kết quả |
|---|---|---|---|---|
| D0 | Duyệt file chốt phạm vi và lịch này | ✅ | 27/12/2026 | Duyệt, chuẩn bị giao T0 |
| D1 | Xếp cốp | ✅ | 27/12/2026 | Làm sau cùng; giữ nguyên giao diện, logic, nghiệp vụ như web hiện tại |
| D2 | Trang Ưu đãi hiện mã nào | ✅ | 27/12/2026 | Chỉ mã đánh dấu công khai |
| D3 | Chatbot | ✅ | 27/12/2026 | Làm sau cùng; chỉ tách thư mục riêng và dựng khung ban đầu |
| D4 | Thứ tự ưu tiên và các con số | ✅ | 27/12/2026 | Theo mục 6 file chốt; giữ mốc ngân sách 200k/500k/1tr, nhãn Mới 30 ngày, gợi ý 8 dòng |
| D5 | Figma | ✅ | 27/12/2026 | Chủ shop gửi link theo từng màn khi đến giai đoạn |
| D7 | Nút Chatbot trước khi có chatbot | ✅ | 27/12/2026 | Luôn hiện, bấm vào báo "Sắp ra mắt" |
| D6 | Lối vào Xếp cốp ở chế độ live (hiện trả 404, link ẩn) | ✅ | 31/12/2026 | Nút luôn hiện, ở live báo "Sắp ra mắt"; preview mở demo |

## Figma cần gửi theo giai đoạn

| # | Màn / component | Dùng cho | Trạng thái | Ngày nhận |
|---|---|---|---|---|
| F1 | Design tokens, header, footer, thanh dưới mobile | U0 | ⬜ | |
| F2 | Trang chủ, danh mục, danh sách, thẻ sản phẩm, Xem nhanh, kết quả tìm kiếm | U1 | ⬜ | |
| F3 | Chi tiết sản phẩm, giỏ, checkout, tài khoản | U2 | ⬜ | |
| F4 | Trang tĩnh, FAQ, Ưu đãi | U4 | ⬜ | |

## Thứ tự task

Cột "Nhánh / commit" ghi khi task xong. Cột "Ghi chú" ghi lỗi review, số lần sửa, đổi model.

### Giai đoạn 1: Khảo sát

| STT | Task | Nội dung | Model, effort | Chặn bởi | Trạng thái | Bắt đầu | Xong | Nhánh / commit | Ghi chú |
|---|---|---|---|---|---|---|---|---|---|
| 1 | T0 | Liệt kê trang, component, API hiện có cho M1–M10 (đã biết có Xem nhanh, Đã xem gần đây, gợi ý tìm 5 dòng); đối chiếu 6 mục trong `ke-hoach-sua-loi-review-main.md` với mã. Chỉ đọc, không sửa mã | gpt-6-luna, low | D0 ✅ | ⬜ | | | | |

### Giai đoạn 2: Dữ liệu và API (không cần Figma)

| STT | Task | Nội dung | Model, effort | Chặn bởi | Trạng thái | Bắt đầu | Xong | Nhánh / commit | Ghi chú |
|---|---|---|---|---|---|---|---|---|---|
| 2 | N1 | API điều hướng, nhãn sản phẩm, `/sale`, gợi ý tìm, lọc loại da, ngân sách (M1, M2, M4, M5) | gpt-6.2-sol, medium | T0 | ⬜ | | | | |
| 3 | N3 | Kiểm khu vực giao trên trang chi tiết (M8), API và hiển thị tối thiểu theo giao diện hiện tại | gpt-6.2-sol, medium | N1 | ⬜ | | | | |
| 4 | N2 | Ưu đãi: cờ coupon công khai, API liệt kê (M6) | gpt-6.3-astra, medium | N3 | ⬜ | | | | Có migration, chạm coupon |
| 5 | Q1 | Kiểm giai đoạn 2: lint, tsc, build, smoke catalog và coupon | gpt-6.2-sol, medium | N2 | ⬜ | | | | |
| 6 | D1t | Cập nhật tài liệu API, catalog, khuyến mãi | gpt-6-luna, low | Q1 | ⬜ | | | | |

### Giai đoạn 3: Giao diện theo Figma (từng màn khi có link)

| STT | Task | Nội dung | Model, effort | Chặn bởi | Trạng thái | Bắt đầu | Xong | Nhánh / commit | Ghi chú |
|---|---|---|---|---|---|---|---|---|---|
| 7 | U0 | Design tokens, header, footer, thanh dưới mobile (M9); nút Chatbot "Sắp ra mắt"; nút Xếp cốp ở live "Sắp ra mắt", preview mở demo | gpt-6.1-terra, medium | F1 | ⛔ | | | | Chờ Figma F1 |
| 8 | U1 | Trang chủ, danh mục, danh sách, thẻ sản phẩm, Xem nhanh, tìm kiếm (M1–M5) | gpt-6.1-terra, medium | U0, F2, N1 | ⛔ | | | | Chờ Figma F2 |
| 9 | U2 | Chi tiết sản phẩm, giỏ, checkout, tài khoản (M8) | gpt-6.1-terra, medium | U1, F3 | ⛔ | | | | Chờ Figma F3 |
| 10 | U4 | Trang tĩnh, FAQ, Ưu đãi (M6, M10) | gpt-6.1-terra, low | U0, F4, N2 | ⛔ | | | | Chờ Figma F4 |
| 11 | Q1 | Kiểm giao diện: desktop, mobile, bàn phím, Console, build; Xếp cốp vẫn chạy | gpt-6.2-sol, medium | U0–U4 | ⬜ | | | | |
| 12 | D1t | Cập nhật tài liệu giao diện | gpt-6-luna, low | Q1 | ⬜ | | | | |

### Giai đoạn 4 (sau cùng): Xếp cốp và chatbot

| STT | Task | Nội dung | Model, effort | Chặn bởi | Trạng thái | Bắt đầu | Xong | Nhánh / commit | Ghi chú |
|---|---|---|---|---|---|---|---|---|---|
| 13 | X0 | Xếp cốp giữ nguyên giao diện, logic, nghiệp vụ; chỉ kiểm lại sau khi đổi header, footer, layout và sửa chỗ vỡ. Chạy `check-case-draft`, `check-case-builder` | gpt-6.2-sol, medium | Giai đoạn 3 | ⬜ | | | | |
| 14 | C0 | Chatbot: tách thư mục riêng backend và frontend, dựng khung ban đầu (cờ tắt, chỗ đặt cấu hình, README thư mục). Không gọi nhà cung cấp, không thêm package, không route chạy thật | gpt-6.2-sol, medium | X0 | ⬜ | | | | |
| 15 | D1t | Cập nhật tài liệu Xếp cốp, chatbot | gpt-6-luna, low | C0 | ⬜ | | | | |

### Đợt sau (chỉ làm khi chủ shop yêu cầu)

| Task | Nội dung | Model, effort | Cần trước | Trạng thái |
|---|---|---|---|---|
| X1 | Xếp cốp lấy sản phẩm, giá, tồn từ API; thêm cả bộ vào giỏ | gpt-6.2-sol, medium (tách Astra nếu chạm giá/giỏ) | Vỏ cốp trong Store, dữ liệu S1 | 💤 |
| C1 | Chatbot lõi: endpoint, công cụ đọc sản phẩm, lọc dữ liệu cá nhân, giới hạn, trần chi phí | gpt-6.3-astra, medium | Nhà cung cấp LLM, SDK, trần chi phí | 💤 |
| C2 | Bộ kiểm chatbot bằng dữ liệu giả | gpt-6.2-sol, medium | C1 | 💤 |
| C3 | Nạp tri thức shop, prompt, quy tắc từ chối | gpt-6.3-astra, medium | C1, dữ liệu shop S2, S3 | 💤 |
| C4 | Chạy bộ câu hỏi nghiệm thu | gpt-6.2-sol, medium | C3, S4 | 💤 |
| U3 | Giao diện Xếp cốp mới và khung chat theo Figma | gpt-6.1-terra, medium | X1, C1, Figma | 💤 |
| M7 | Bộ sản phẩm | — | Store cung cấp giá bộ | 💤 |

Dữ liệu shop cho đợt sau: S1 kích thước sản phẩm, cốp, giá vỏ; S2 tri thức tư vấn; S3 quy tắc từ chối y tế, giọng điệu; S4 bộ câu hỏi nghiệm thu.

## Nhật ký

| Ngày | Task | Sự kiện |
|---|---|---|
| 27/12/2026 | — | Tạo đề xuất và lịch làm việc |
| 27/12/2026 | — | Gộp đề xuất vào file chốt phạm vi; D2, D4 chốt tạm theo đề xuất PM |
| 27/12/2026 | — | Chủ shop chốt D1, D3 (Xếp cốp, chatbot làm sau cùng), D5 (Figma theo từng màn). Sắp lại thứ tự task |
| 27/12/2026 | — | Duyệt D0, D2, D4, D7 (Chatbot "Sắp ra mắt"). Mở D6: Xếp cốp ở live hiện trả 404 |
| 31/12/2026 | — | Chốt D6: nút Xếp cốp ở live báo "Sắp ra mắt". Không còn quyết định mở |
