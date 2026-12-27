# Lịch làm việc: đề xuất Sephora, Xếp cốp, chatbot

Cập nhật 27/12/2026. Theo dõi tiến độ các task trong [Chốt phạm vi Sephora](chot-viec-sephora.md). Mỗi lần trạng thái đổi thì sửa dòng tương ứng và ghi ngày.

## Cách đọc

| Trạng thái | Nghĩa |
|---|---|
| ⬜ Chưa bắt đầu | Chưa giao worker |
| ⛔ Chặn | Chờ quyết định hoặc dữ liệu ghi ở cột "Chặn bởi" |
| 🔄 Đang làm | Worker đang sửa mã |
| 👀 Chờ review | Worker xong, PM đọc diff và kết quả test |
| 🔁 Sửa sau review | Chủ shop đồng ý, đã gửi lại cho đúng worker cũ |
| ✅ Xong | Đã review đạt, chủ shop duyệt; ghi commit hoặc nhánh |

Quy tắc chung:
- Mỗi lúc chỉ **một** worker `codex` sửa mã, trong worktree riêng tách từ `origin/main`.
- Task sau chỉ bắt đầu khi task trước đã ✅ hoặc chủ shop cho phép.
- Không push, tạo PR, merge hay deploy khi chủ shop chưa đồng ý.
- Model nhỏ sai hai lần cùng một lỗi thì báo chủ shop và đề xuất lên một bậc. Không dùng max, ultra hay Fast.
- Mọi task phải còn route `/xep-cop` và lối vào chatbot.

## Bước 0: Quyết định trước khi giao việc

| # | Quyết định | Người quyết | Trạng thái | Ngày chốt | Kết quả |
|---|---|---|---|---|---|
| D0 | Duyệt file chốt phạm vi và lịch này | Chủ shop | ⬜ | | |
| D1 | Vỏ cốp có là sản phẩm trong Store không; khi nào shop gửi kích thước và giá cốp | Chủ shop | ⬜ | | |
| D2 | Trang Ưu đãi hiện mọi mã đang chạy hay chỉ mã đánh dấu công khai | Chủ shop | ✅ tạm | 27/12/2026 | Chỉ mã đánh dấu công khai (đề xuất PM, chủ shop đổi được) |
| D3 | Chatbot: nhà cung cấp LLM, cách thêm SDK, trần chi phí, dữ liệu được gửi ra ngoài | Chủ shop | ⬜ | | |
| D4 | Mục A1–A13 nào bỏ hoặc hoãn; thứ tự ưu tiên | Chủ shop | ✅ tạm | 27/12/2026 | Theo mục 6 file chốt (đề xuất PM, chủ shop đổi được) |
| D5 | Link Figma hoặc ảnh export các frame | Chủ shop | ⬜ | | |

## Dữ liệu shop cần gửi

| # | Dữ liệu | Dùng cho | Trạng thái | Ngày nhận |
|---|---|---|---|---|
| S1 | Kích thước sản phẩm và từng mẫu cốp, giá vỏ cốp | X1, U3 | ⬜ | |
| S2 | Bộ tri thức tư vấn chatbot: loại da, thành phần, cách dùng, FAQ, giọng điệu | Giai đoạn 6 | ⬜ | |
| S3 | Quy tắc từ chối y tế, câu mở đầu, kênh chuyển cho nhân viên | Giai đoạn 6 | ⬜ | |
| S4 | Bộ câu hỏi mẫu để nghiệm thu chatbot | Giai đoạn 6 | ⬜ | |

## Thứ tự task

Cột "Nhánh / commit" ghi khi task xong. Cột "Ghi chú" ghi lỗi review, số lần sửa, đổi model.

### Giai đoạn 1: Khảo sát

| STT | Task | Nội dung | Model, effort | Chặn bởi | Trạng thái | Bắt đầu | Xong | Nhánh / commit | Ghi chú |
|---|---|---|---|---|---|---|---|---|---|
| 1 | T0 | Liệt kê trang, component, API hiện có cho A1–A13, Xếp cốp, chatbot. Chỉ đọc, không sửa mã | gpt-6-luna, low | D0 | ⬜ | | | | |

### Giai đoạn 2: Dữ liệu và API đọc

| STT | Task | Nội dung | Model, effort | Chặn bởi | Trạng thái | Bắt đầu | Xong | Nhánh / commit | Ghi chú |
|---|---|---|---|---|---|---|---|---|---|
| 2 | N1 | API navigation, nhãn sản phẩm, `/sale`, gợi ý tìm, lọc loại da, ngân sách (A1–A3, A5–A7) | gpt-6.2-sol, medium | T0, D4 | ⬜ | | | | |
| 3 | N3 | Báo khu vực giao trên trang chi tiết (A13) | gpt-6.2-sol, medium | N1 | ⬜ | | | | |
| 4 | Q1 | Kiểm giai đoạn 2: lint, tsc, build, smoke catalog | gpt-6.2-sol, medium | N3 | ⬜ | | | | |
| 5 | D1t | Cập nhật tài liệu API và catalog | gpt-6-luna, low | Q1 | ⬜ | | | | |

### Giai đoạn 3: Khung chatbot (chưa có dữ liệu shop)

| STT | Task | Nội dung | Model, effort | Chặn bởi | Trạng thái | Bắt đầu | Xong | Nhánh / commit | Ghi chú |
|---|---|---|---|---|---|---|---|---|---|
| 6 | C1 | Endpoint chat, công cụ đọc sản phẩm, giá, tồn từ API công khai, lọc dữ liệu cá nhân, giới hạn tần suất, trần chi phí, cờ mặc định tắt | gpt-6.3-astra, medium | D3 | ⛔ | | | | Chờ D3 |
| 7 | C2 | Khung kiểm chatbot bằng dữ liệu giả, không gọi nhà cung cấp thật | gpt-6.2-sol, medium | C1 | ⬜ | | | | |
| 8 | D1t | Cập nhật tài liệu chatbot, cấu hình `.env.example` | gpt-6-luna, low | C2 | ⬜ | | | | |

### Giai đoạn 4: Ưu đãi và Xếp cốp

| STT | Task | Nội dung | Model, effort | Chặn bởi | Trạng thái | Bắt đầu | Xong | Nhánh / commit | Ghi chú |
|---|---|---|---|---|---|---|---|---|---|
| 9 | N2 | Trang Ưu đãi: cờ coupon công khai, API liệt kê (A9) | gpt-6.3-astra, medium | D2 | ⬜ | | | | |
| 10 | X1 | Xếp cốp lấy sản phẩm, giá, tồn từ API; thêm cả bộ vào giỏ qua API có sẵn | gpt-6.2-sol, medium | D1, S1 | ⛔ | | | | Chờ D1, S1. Đụng giá/giỏ thì tách task Astra |
| 11 | Q1 | Kiểm giai đoạn 4: smoke coupon, `check-case-draft`, `check-case-builder` | gpt-6.2-sol, medium | N2, X1 | ⬜ | | | | |
| 12 | D1t | Cập nhật tài liệu Ưu đãi, Xếp cốp | gpt-6-luna, low | Q1 | ⬜ | | | | |

### Giai đoạn 5: Giao diện theo Figma

| STT | Task | Nội dung | Model, effort | Chặn bởi | Trạng thái | Bắt đầu | Xong | Nhánh / commit | Ghi chú |
|---|---|---|---|---|---|---|---|---|---|
| 13 | U0 | Design tokens, header, footer, thanh dưới mobile (có Xếp cốp, Chatbot) | gpt-6.1-terra, medium | D5 | ⛔ | | | | Chờ Figma |
| 14 | U1 | Trang chủ, danh mục, danh sách, thẻ sản phẩm, Quick look | gpt-6.1-terra, medium | U0, N1 | ⬜ | | | | |
| 15 | U2 | Chi tiết sản phẩm, giỏ, checkout, tài khoản | gpt-6.1-terra, medium | U1 | ⬜ | | | | |
| 16 | U3 | Giao diện Xếp cốp và khung chat | gpt-6.1-terra, medium | U0, X1, C1 | ⬜ | | | | |
| 17 | U4 | Trang tĩnh, FAQ, Ưu đãi | gpt-6.1-terra, low | U0, N2 | ⬜ | | | | |
| 18 | Q1 | Kiểm giao diện: desktop, mobile, bàn phím, Console, build | gpt-6.2-sol, medium | U1–U4 | ⬜ | | | | |
| 19 | D1t | Cập nhật tài liệu giao diện, ảnh | gpt-6-luna, low | Q1 | ⬜ | | | | |

### Giai đoạn 6: Chatbot dùng dữ liệu thật

| STT | Task | Nội dung | Model, effort | Chặn bởi | Trạng thái | Bắt đầu | Xong | Nhánh / commit | Ghi chú |
|---|---|---|---|---|---|---|---|---|---|
| 20 | C3 | Nạp tri thức shop, prompt hệ thống, quy tắc từ chối | gpt-6.3-astra, medium | C1, S2, S3 | ⛔ | | | | Chờ dữ liệu shop |
| 21 | C4 | Chạy bộ câu hỏi mẫu, báo kết quả đạt/không đạt | gpt-6.2-sol, medium | C3, S4 | ⛔ | | | | |
| 22 | — | Chủ shop dùng thử, quyết định bật cờ | Chủ shop | C4 | ⬜ | | | | |

## Nhật ký

Ghi một dòng mỗi khi có thay đổi đáng chú ý: duyệt, chặn, lỗi review, đổi model.

| Ngày | Task | Sự kiện |
|---|---|---|
| 27/12/2026 | — | Tạo đề xuất và lịch làm việc |
| 27/12/2026 | — | Gộp đề xuất vào file chốt phạm vi; D2, D4 chốt tạm theo đề xuất PM |
