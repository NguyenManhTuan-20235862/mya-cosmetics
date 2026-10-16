# Quy tắc frontend

Áp dụng cho `frontend/`, bổ sung [quy tắc chung](../AGENTS.md). Dùng Next.js App Router/TypeScript/Tailwind và thành phần hiện có; trang quản trị nằm trong Laravel/Filament, không tạo admin Next.js song song.

## 1. Tổ chức và tái sử dụng

- Route/layout đặt trong `src/app/`; tính năng trong `src/components/features/`; điều khiển dùng chung trong `src/components/ui/`. Dùng lại `lib/`, `services/`, `types/`, `styles/` và patterns lân cận trước khi thêm file.
- Không tạo nhiều component/service cùng chức năng hoặc copy một màn hình chỉ để đổi ít nội dung. Chỉ tách dùng chung khi có trách nhiệm rõ hoặc nhu cầu tái sử dụng thực tế.
- Giữ giao diện tiếng Việt dễ hiểu, thuật ngữ/định dạng nhất quán. Bám thiết kế hiện có; không tự đổi toàn bộ theme, cấu trúc route hoặc thêm thư viện UI ngoài phạm vi.
- Phân biệt Server Component và Client Component; chỉ dùng `use client` khi cần tương tác/browser. Không đẩy cả trang sang client vì một nút nhỏ.

## 2. API, dữ liệu và phiên đăng nhập

- Dùng `src/lib/api.ts`, `src/lib/server-api.ts` và service/adapter hiện có. Kiểu dữ liệu phản ánh đúng API; không dùng `any` hoặc ép kiểu để bỏ qua sai hợp đồng.
- Request phía server dùng `API_URL` nội bộ; browser dùng `NEXT_PUBLIC_API_URL`. Không hard-code host/port production hoặc đưa secret vào `NEXT_PUBLIC_*`.
- Thay field, kiểu ID, phân trang, lỗi hoặc cấu trúc response phải kiểm mọi bên gọi và cập nhật backend/type/adapter trong cùng phạm vi thay đổi. Không đổi API im lặng chỉ để một màn hình chạy.
- Luồng cookie Sanctum/CSRF theo wrapper hiện có. Giữ session admin và customer riêng; không đổi credentials/cookie settings tùy tiện để chữa lỗi đăng nhập.
- Backend là nguồn giá, mức giảm, chủ đơn, quyền và trạng thái kho cuối cùng. UI chỉ xem trước; không tin tiền hoặc user_id do browser tạo để ghi đơn.
- Live mode không fallback fixture/demo khi API lỗi. Không seed DB để che trạng thái trống. Không coi ảnh/bài/sản phẩm demo là dữ liệu thật khi báo kết quả.
- Giữ cùng request/idempotency key cho retry cùng thao tác; không tự retry đặt đơn bằng key mới khi timeout chưa rõ kết quả. Sau ghi thành công, cập nhật/làm mới đúng trạng thái giỏ/đơn/tài khoản theo luồng hiện có.

## 3. Trạng thái giao diện và thao tác

- Request cần có loading, empty, error/retry và success phù hợp. Không giả thông báo đặt hàng/lưu thành công trước response server; lỗi phải chỉ rõ cách tiếp tục và giữ dữ liệu hợp lệ đã nhập.
- Khóa submit khi đang gửi, tránh nhấn trùng. Xử lý dữ liệu thay đổi/hết hàng/phiên hết hạn theo lỗi API; không tự bỏ coupon hoặc đổi tổng đơn mà khách chưa thấy.
- Dùng phần tử semantic, label gắn input, nút có tên rõ; tab bàn phím/focus/Escape cho modal/menu. Trạng thái không chỉ phân biệt bằng màu; không tuyên bố đạt accessibility đầy đủ nếu chưa audit.
- Không thay ảnh thật bằng placeholder để che API/storage lỗi không được xử lý. Ảnh cần alt phù hợp, kích thước ổn định và pipeline tối ưu hiện có; chỉ ưu tiên tải ảnh thật sự quan trọng ở đầu trang.

## 4. Hiệu năng và quyền riêng tư

- Tái dùng fetch/server adapter, tránh request trùng hoặc fetch lặp mỗi render. Không preload cả catalog để phục vụ picker; dùng phân trang/tìm kiếm theo API.
- Không bật cache công khai/ISR cho dữ liệu tài khoản, giỏ, checkout hoặc đơn. Không đưa cookies, token, địa chỉ/điện thoại khách vào cache chung, URL, log, screenshot hoặc fixture commit.
- Không thêm dependency, tải SDK lớn hoặc tạo abstraction phức tạp cho việc đã làm được bằng nền hiện có. Giữ lazy loading/code splitting phù hợp; không gọi việc tối ưu là đã cải thiện khi chưa có đo hoặc bằng chứng.
- Static assets trong `public/` phải có mục đích runtime rõ. Screenshot thử và bundle/build output là artifact tạm, không mặc định đưa vào source.

## 5. Kiểm tra và bàn giao

Lệnh chạy từ gốc repository, trong container frontend:

```sh
docker compose exec -T frontend npm run lint
docker compose exec -T frontend npx tsc --noEmit
docker compose exec -T frontend npm run build
```

- Chọn theo phạm vi: sửa TypeScript/API/component kiểm lint và types; đổi route/SSR/build config/dependency hoặc tích hợp nhiều trang cần build. CSS/nhãn đơn thuần ưu tiên lint/render/browser liên quan; không lặp build nếu không có rủi ro hay thay đổi mới.
- Dùng browser kiểm luồng thực tế và trạng thái trống/lỗi, desktop/mobile, bàn phím, Console và Network khi có thể. Lint/type/build đạt không đồng nghĩa đặt đơn hoặc bố cục mobile đã đạt.
- Thử đăng nhập/đặt hàng/form liên hệ trên môi trường dữ liệu cô lập hoặc fixture có cleanup đã xác minh. Không dùng thử bằng dữ liệu thật rồi xóa tùy tiện; HTTP có thể tạo audit/session/giỏ ngay cả khi chỉ mở trang.
- Nếu browser hoặc dịch vụ không chạy, ghi rõ phần chưa xác minh và kiểm tra thay thế đã dùng. Không cài package/browser runner mới hoặc tạo script kiểm tra thường trực chỉ để né giới hạn công cụ khi chưa được duyệt.
- Bổ sung kiểm tra tái sử dụng khi có logic/rủi ro mới, ưu tiên công cụ sẵn có. Dọn screenshot/script/report tạm của nhiệm vụ theo quy tắc gốc; giữ tài liệu và artifact có chủ đích khi được yêu cầu.
