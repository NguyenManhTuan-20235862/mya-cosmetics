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
| 1 | T0 | Liệt kê trang, component, API hiện có cho M1–M10 (đã biết có Xem nhanh, Đã xem gần đây, gợi ý tìm 5 dòng); đối chiếu 6 mục trong `ke-hoach-sua-loi-review-main.md` với mã. Chỉ đọc, không sửa mã | gpt-6-luna, low | D0 ✅ | ✅ | 31/12/2026 | 31/12/2026 | | Worktree `t0-khao-sat` từ origin/main (4cadbf7), chỉ đọc. Lần 1: báo cáo thiếu chi tiết, phần C dựa vào docs thay vì mã. Lần 2: phần A, A2, B đạt; phần C sai lần 2 (mục 2, 6 đã sửa nhưng ghi chưa sửa; mục 1 nhầm nội dung mục 4). Chủ shop chấp nhận phần A, A2, B; phần C tách sang T0c dùng gpt-6.2-sol |
| 1c | T0c | Đối chiếu 6 mục `ke-hoach-sua-loi-review-main.md` với mã, có `file:dòng` và commit. Chỉ đọc | gpt-6.2-sol, medium | T0 | ✅ | 31/12/2026 | 31/12/2026 | — | Lên một bậc sau khi luna sai phần C hai lần. Kết quả: mục 6 đã sửa, mục 5 đúng chủ đích, mục 2 sửa một phần (thiếu afterCommit, smoke, docs), mục 1, 3, 4 chưa sửa |

### Giai đoạn 2: Dữ liệu và API (không cần Figma)

| STT | Task | Nội dung | Model, effort | Chặn bởi | Trạng thái | Bắt đầu | Xong | Nhánh / commit | Ghi chú |
|---|---|---|---|---|---|---|---|---|---|
| 2 | N1a | Backend: lọc `skin`, sort `newest`/`featured`, `badges` (new 30 ngày, limited_edition, online_only), `GET search/suggest` 8 mục, `budgets`/`skin_types` trong navigation, thêm ca vào `storefront-smoke.php` | gpt-6.2-sol, medium | T0 | ✅ | 31/12/2026 | 31/12/2026 | PR #72 (63ed28a, 4beb9dc), merge 02/01/2027 | Review lần 2 đạt; smoke đạt ở Q1a |
| 2a | Q1a | Chạy `storefront-smoke.php`, `product-creation-smoke.php` của N1a trên Postgres tạm `q1a-n1a-pg` (16.10-alpine), vendor chỉ đọc, dọn sạch sau khi chạy | gpt-6.2-sol, medium | N1a | ✅ | 31/12/2026 | 31/12/2026 | — | Lần 1: migrate đạt, product-creation PASS; storefront dừng ở dòng 27 vì DB tạm chưa có admin. Đã dọn sạch. Lần 2: seed admin + danh mục vào DB tạm, storefront-smoke PASS toàn bộ (gồm ca N1a), dọn sạch |
| 2b | N1b | Frontend trên giao diện hiện tại: gợi ý 8 mục có nhóm, lọc loại da, sort mới, nhãn thẻ, Đã xem gần đây 12 | gpt-6.2-sol, medium | N1a | ✅ | 31/12/2026 | 01/01/2027 | PR #72 (f7a22a6, 4a9ed52), merge 02/01/2027 | Worktree `n1b-fe-catalog` tách từ nhánh N1a. lint, tsc, build (Next 15.5.29 qua npm ci), check-catalog, check-api-client đạt. PM review mã đạt. Browser đạt ở Q1. CI lần đầu lỗi 2 ca e2e tìm kiếm vì ô tìm đổi sang `combobox`; worker cũ sửa selector ở 4a9ed52, CI đạt |
| 3 | N3 | Kiểm khu vực giao trên trang chi tiết (M8), API và hiển thị tối thiểu theo giao diện hiện tại | gpt-6.2-sol, medium | N1 | ✅ | 01/01/2027 | 01/01/2027 | PR #73 (83376c0, 7680c52), merge 02/01/2027 | Review lần 2 đạt; browser chờ Q1. Chỉ chọn tỉnh, mọi tỉnh trong danh mục báo "Giao được", không hiện phí. Worktree `n3-delivery-area` từ origin/main |
| 4 | N2a | Backend ưu đãi: cột `coupons.is_public`, Toggle admin, `GET /offers` (M6), ca trong `promotions-smoke.php` | gpt-6.3-astra, medium | N3 | ✅ | 01/01/2027 | 01/01/2027 | PR #74 (e32e56c, 8f45804), merge 02/01/2027 | Review lần 2 đạt về mã. Có migration, chạm coupon. Worktree `n2a-public-offers` từ origin/main |
| 4a | Q2a | Chạy migration và `promotions-smoke.php` của N2a trên Postgres tạm, dọn sạch | gpt-6.2-sol, medium | N2a | ✅ | 01/01/2027 | 01/01/2027 | — | Trên 8f45804: migrate, rollback, migrate lại, seed đạt; promotions-smoke PASS 4 dòng (gồm ca is_public và /offers). Dọn sạch `q2a-n2a-` |
| 4b | N2b | Frontend: trang `/uu-dai`, nút "Lưu mã", điền sẵn ở checkout, link footer | gpt-6.2-sol, medium | Q2a | ✅ | 01/01/2027 | 01/01/2027 | PR #74 (e361a55, gộp main f7149ba), merge 02/01/2027 | lint, tsc, build, check-catalog, check-api-client đạt; PM review mã đạt; browser chờ Q1. Worktree `n2b-offers-page` tách từ nhánh N2a. Header "Ưu đãi" giữ trỏ hàng giảm giá |
| 5 | Q1 | Kiểm giai đoạn 2: lint, tsc, build, smoke catalog và coupon | gpt-6.2-sol, medium | N2b | ✅ | 01/01/2027 | 01/01/2027 | — | A1, A2 đạt; PM kiểm browser desktop đạt toàn luồng (gợi ý, lọc da, sort, nhãn, khu vực giao, ưu đãi, lưu mã, checkout giảm đúng, đơn tạo được). Mobile chưa kiểm, để giai đoạn Figma. Nhánh tích hợp tạm `q1-stage2-integration` (không push, đã xóa 02/01/2027), môi trường tạm `q1-s2-` cổng 3100/8100 đã dọn |
| 5a | DEP1 | Vá các gói composer có advisory làm CI fail (Livewire critical, power-joins SQL injection và 7 gói khác), chỉ `composer.lock` | gpt-6.2-sol, low → medium | — | ✅ | 01/01/2027 | 01/01/2027 | PR #75 (c106f7e), merge 01/01/2027 | Phát sinh: advisory công bố 26–31/12/2026 làm CI của mọi PR fail. Lần 1 (low) vá 2 gói, dừng đúng khi còn 11 advisory; chủ shop duyệt mở rộng, effort medium. audit 0, smoke đạt, PM kiểm admin browser (đăng nhập, 2FA, sắp xếp, phân trang) đạt |
| 6 | D1t | Cập nhật tài liệu API, catalog, khuyến mãi | gpt-6-luna, low | Q1 | ⬜ | | | | Từng PR đã cập nhật docs liên quan; D1t chỉ rà lại tổng thể |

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
| 31/12/2026 | T0 | Lần 2 đạt phần A, A2, B; phần C sai hai lần cùng lỗi. Chủ shop duyệt lên gpt-6.2-sol cho T0c |
| 31/12/2026 | T0c | Xong, PM kiểm lại mẫu: khớp. Tách N1 thành N1a (backend) và N1b (frontend) |
| 31/12/2026 | N1a | Chủ shop chốt danh sách loại da lấy từ dữ liệu sản phẩm đang bán, chuẩn hóa trim và không phân biệt hoa thường; danh sách chuẩn cố định để sau |
| 31/12/2026 | N1a | Chủ shop chấp nhận N1a sau Q1a; giao N1b (gpt-6.2-sol, medium) |
| 01/01/2027 | N1b | Chủ shop chấp nhận mã N1b; kiểm browser để Q1 |
| 01/01/2027 | N3 | Chủ shop chốt phương án chỉ chọn tỉnh (chưa có dữ liệu khu vực không giao); giao N3 (gpt-6.2-sol, medium) |
| 01/01/2027 | N3 | Chủ shop chấp nhận N3; kiểm browser để Q1 |
| 01/01/2027 | N2 | Chủ shop duyệt tách N2 thành N2a (astra), Q2a, N2b (sol); giao N2a |
| 01/01/2027 | Q2a | Docker dừng, chủ shop tự bật lại; Q2a đạt và dọn sạch |
| 01/01/2027 | N2a | Chủ shop chấp nhận N2a sau Q2a; giao N2b (gpt-6.2-sol, medium) |
| 01/01/2027 | N2b | Chủ shop chấp nhận mã N2b; kiểm browser để Q1 |
| 01/01/2027 | Q1 | Chủ shop chấp nhận Q1. Lỗi gặp đều do môi trường tạm (bucket giả, máy khởi động lại, cache array), không có lỗi mã |
| 01/01/2027 | — | Đổi commit message sang tiếng Việt, push 4 nhánh, tạo PR #71 (docs), #72 (catalog), #73 (khu vực giao), #74 (ưu đãi) |
| 01/01/2027 | DEP1 | CI cả 4 PR fail ở `composer audit` do advisory mới (có Livewire critical). Chủ shop duyệt DEP1; PR #75 đạt CI, merge |
| 01/01/2027 | N1b | Sau update branch, CI #72 lỗi 2 ca e2e tìm kiếm (selector `textbox` cũ); worker N1b sửa, CI đạt (lần chạy lại vượt ca logo Google chập chờn) |
| 02/01/2027 | — | Merge #71, #73, #72; giải conflict bảng API của #74 bằng merge main; merge #74. Giai đoạn 2 xong. Khi deploy cần `make migrate` (cột `coupons.is_public`) |
