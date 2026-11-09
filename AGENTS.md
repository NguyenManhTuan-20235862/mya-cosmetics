# Quy tắc làm việc trong dự án

Áp dụng cho toàn repository, cho người phát triển và AI. Đọc thêm [backend/AGENTS.md](backend/AGENTS.md) hoặc [frontend/AGENTS.md](frontend/AGENTS.md) khi làm trong phạm vi tương ứng. File con bổ sung quy tắc chuyên biệt; không chép lại toàn bộ hướng dẫn gốc. Yêu cầu trực tiếp của người dùng được ưu tiên; tận dụng sự cho phép đã có, không hỏi lại cho thao tác đã được duyệt.

## 1. Hiện trạng và phạm vi trước khi sửa

- Đọc hướng dẫn áp dụng, chạy `git branch --show-current`, `git status --short`; xem staged, unstaged và untracked trước khi chỉnh sửa.
- Tìm implementation, service, component, kiểm tra và tài liệu đang có bằng `rg` trước khi tạo file hoặc viết lại chức năng.
- Nêu ngắn gọn mục tiêu và phần sẽ thay đổi. Chỉ hỏi khi thiếu quyết định ảnh hưởng hành vi, quyền, dữ liệu hoặc phạm vi; lựa chọn kỹ thuật nhỏ tự xử lý theo code hiện có.
- Trước khi sửa, xác định hành vi mong đợi và cách kiểm chứng để biết task đã xong. Với task mơ hồ hoặc có quyết định chưa chốt về schema, quyền, phiên, tiền, đơn hàng hay tồn kho, khảo sát mã trước và chốt phương án với người dùng. Khi phạm vi và tiêu chí đã rõ, agent tự triển khai, kiểm tra, review và sửa lỗi thuộc task.
- Giữ thay đổi ngoài nhiệm vụ, kể cả file untracked. Không tự reset, stash, checkout đè file, dọn working tree hoặc định dạng hàng loạt. Không coi mọi file đang dirty là của nhiệm vụ hiện tại.

## 2. Cấu trúc và nguyên tắc triển khai

Monorepo dùng Next.js 15 / App Router / TypeScript / Tailwind, Laravel 13 / PHP 8.3 / Filament 5. Phiên bản chính xác xem lockfile và Dockerfile.

- `frontend/src/app/`: routes; `components/features/`: tính năng; `components/ui/`: điều khiển dùng chung; `lib/`, `services/`, `types/`, `styles/`: hỗ trợ; `frontend/public/`: tài nguyên tĩnh.
- `backend/app/`: controller, service, model, policy, Filament; `backend/database/`: migrations và seeders; `backend/tools/`: kiểm tra tích hợp/công cụ vận hành có thể dùng lại.
- `docker/` và Compose: hạ tầng. Ảnh fixture danh mục/banner tách tại `backend/database/seeders/CategoryImages/` và `CategoryBanners/`; ảnh runtime dùng MinIO local, S3/R2 production.
- Đưa nghiệp vụ ghi vào service; quyền qua policy/middleware và kiểm tra server trong service phù hợp. API và Filament dùng chung nghiệp vụ, không tính lại quy tắc theo từng màn hình.
- Giữ phong cách code gần đó, không refactor ngoài phạm vi. Code mới nhiều dòng ưu tiên PHP bốn dấu cách, TypeScript/CSS hai dấu cách; class/component PascalCase, hàm camelCase, file frontend kebab-case, migration timestamp + snake_case. Không thêm formatter/package chỉ để sửa style.
- Giữ phân tách phiên admin/khách. Checkout không có thanh toán; điểm thưởng chưa bật. Không tự thêm tính năng, tích hợp hoặc package chưa được duyệt.

## 3. Giữ dữ liệu và credentials

- Luôn giữ dữ liệu local đang có. Chỉ seed demo khi người dùng yêu cầu; `make seed-demo` không phải bước mặc định để thử code hoặc sửa lỗi.
- Không chạy `migrate:fresh`, truncate, reset DB, xóa volume hoặc `docker compose down -v` trên môi trường giữ dữ liệu. Không xóa/sửa dữ liệu người dùng để làm test đạt.
- Thao tác có nguy cơ mất dữ liệu phải trình bày tác động, chuẩn bị phương án backup/khôi phục và được người dùng duyệt trước khi thực hiện. Phân biệt rõ môi trường dùng thật với DB/container tạm do chính bài kiểm tra tạo.
- Không lấy dữ liệu khách thật làm fixture. Không chép đè `.env` đang có hoặc đổi password/key để thuận tiện chạy thử.
- Không đưa `.env`, credentials, token, cookies xác thực, dữ liệu khách, logs chứa bí mật hay `.local-backups/` vào Git/tài liệu/đầu ra. Che thông tin nhạy cảm khi báo lỗi. Giữ lockfile, pin phiên bản dependency/image; không dùng tag `latest` cho image upstream.

## 4. Kiểm thử và tác động ngoài database

- Chọn kiểm tra theo phần sửa và rủi ro; ưu tiên kiểm tra hiện có. Không tạo test chỉ lặp lại implementation hoặc soi từng chuỗi chữ cho chỉnh sửa nhỏ.
- Trước khi chạy script, đọc điều kiện môi trường, fixtures, tác động và cleanup. Không dựa riêng vào tên `smoke`, chú thích “read-only” hoặc việc có `DB::rollBack()`.
- Kiểm tra có ghi ưu tiên DB tạm riêng. Chỉ dùng DB local đang giữ dữ liệu khi đã xác minh rollback và dọn được toàn bộ tác động, không sửa dữ liệu cũ. Test gửi HTTP có thể ghi qua kết nối khác nên không được coi là đã rollback theo transaction của tiến trình gọi.
- Rollback DB không hoàn tác MinIO/S3, Redis, queue, session hoặc file. Mỗi bài phải có định danh fixture riêng, dọn đúng tài nguyên mình tạo kể cả khi lỗi; không xóa prefix/bucket/key/record chung theo phạm vi rộng.
- Không mặc định chạy script đặc quyền, provisioning, seeder hoặc công cụ in credential như một test. Không cài PHPUnit/Pest hoặc package test khác khi chưa được duyệt.
- Chạy bộ kiểm tra phù hợp một lần; chỉ mở rộng/chạy lại khi có thay đổi, thất bại hoặc rủi ro chưa giải quyết. Sửa UI cần kiểm desktop/mobile, bàn phím và Console nếu có thể; ghi rõ phần chưa xác minh nếu browser không hoạt động.

## 5. File mới, file tạm và tài liệu

- Trước khi tạo file, xác định đó là source, công cụ/test dùng lại, tài liệu hay file tạm. Ưu tiên mở rộng đúng nơi đang có; không để các implementation song song cho cùng chức năng.
- Không tạo bản `final`, `v2`, `new`, `backup` hoặc snapshot toàn bộ source như `FILES.md`, trừ khi có yêu cầu cụ thể.
- Script khám phá, screenshot và báo cáo tạm dùng thư mục tạm của hệ điều hành; khi cần chạy trong container, dùng thư mục storage đã được ignore và có scope riêng của nhiệm vụ. Dọn sau công việc; không thêm toàn bộ kết quả build/log vào Git. Chỉ giữ artifact nếu người dùng yêu cầu hoặc có giá trị tài liệu rõ ràng, với một vị trí và tên có nghĩa.
- Giữ kiểm tra dùng lại và công cụ vận hành dù ít dùng. Không xóa file cũ chỉ vì không được gọi trong lần làm hiện tại; kiểm tra reference và mục đích trước khi đề xuất bỏ.
- `docs/README.md` là mục lục hiện hành. Cập nhật tài liệu chính trước khi tạo mới; không tạo báo cáo/plan riêng cho mọi thay đổi nhỏ. Plan hoàn thành chuyển archive khi không còn nghiệm thu mở, kèm nhãn lịch sử và sửa liên kết.
- Thay đổi schema, API, cấu hình hoặc quy trình chạy phải cập nhật hướng dẫn tương ứng. Phân biệt mã có sẵn, kết quả đã chạy và việc chưa kiểm; kết quả cũ ghi mốc thời gian, không biến thành kết quả của lần hiện tại. Di chuyển/xóa docs phải kiểm tra file đích và liên kết.

## 6. Git và pull request

- Mọi thay đổi đi qua nhánh công việc và PR vào `main`. Tạo nhánh mới cho công việc mới theo `feature/<mo-ta>`, `fix/<mo-ta>` hoặc `chore/<mo-ta>`; tái dùng đúng nhánh đang tiếp tục công việc đó.
- Nếu đang ở `main`/`master`, cập nhật bằng `git pull` rồi `git checkout -b <nhanh>` trước khi sửa. Nếu dirty/conflict cản trở, giữ nguyên thay đổi và giải quyết tình trạng Git trước, không ép reset để pull.
- **Review trước khi commit.** Đọc diff và toàn bộ nội dung file mới thuộc task. Đối chiếu với tiêu chí hoàn thành, kiểm các bên gọi bị ảnh hưởng, lỗi và retry, quyền và dữ liệu theo rủi ro. Tự sửa phát hiện trong phạm vi, xem lại phần đã sửa và chạy lại các kiểm tra bị ảnh hưởng. Báo rõ phát hiện còn mở hoặc kiểm tra bắt buộc chưa đạt và dừng trước commit/push.
- **Kiểm đúng nội dung sẽ commit.** Khi đã được yêu cầu commit, chỉ stage phần thuộc task, kể cả khi một file có thay đổi từ việc khác. Đọc `git diff --cached`, chạy `git diff --cached --check` và đối chiếu trạng thái file untracked. Commit message rõ, một commit cho một thay đổi có nghĩa.
- **Kiểm đúng nội dung sẽ push.** Khi đã được yêu cầu push, xác nhận nhánh và đích `origin`, rồi xem danh sách commit và diff sắp gửi so với nhánh đích. Nếu là lần push đầu, đối chiếu các commit sẽ vào PR với `origin/main`. Dừng nếu có commit ngoài phạm vi hoặc không xác định được phần sắp gửi. Nếu người dùng yêu cầu duyệt bản thay đổi trước, gửi tóm tắt diff và kết quả kiểm tra rồi chờ duyệt trước thao tác Git tương ứng. Khi thao tác đã được yêu cầu và các bước review đều đạt, agent tự thực hiện.
- Chỉ push nhánh công việc bằng `git push -u origin <nhanh>`; báo tên nhánh và đề nghị PR vào `main`. Không push trực tiếp/gián tiếp, force push hoặc tự merge rồi push vào `main`/`master`.
- Nếu người dùng yêu cầu push main, nhắc quy tắc và đề xuất nhánh/PR; chỉ thực hiện khác khi họ cho phép ngoại lệ rõ ràng cho đúng lần đó.
- PR mô tả vấn đề, hành vi cuối cùng, kiểm chứng, ảnh UI khi phù hợp, tác động migration/cấu hình và giới hạn còn lại. Không tự mở PR, merge hoặc deploy ngoài phạm vi đã được cho phép.

## 7. Lệnh và bàn giao

URLs local: `http://localhost:3000`, `http://localhost:8080/admin`, API `/api/v1`. Production Compose chạy độc lập, không merge file dev. Các lệnh sau có mục đích khác nhau; chọn đúng lệnh, không chạy cả danh sách như một bước kiểm tra:

```sh
make up       # Build/start local, cần Docker Desktop Linux containers
make install  # Lần đầu: cài dependency, key nếu thiếu, migrate, seed admin, storage
make migrate  # Áp dụng migration pending; chỉ khi thuộc phạm vi đã duyệt
make logs     # Đọc log, không đưa bí mật vào báo cáo
```

- CLI PHP/render/test chạy bằng user mặc định `www-data` trong Docker để dùng chung quyền cache với FPM. Composer/assets có thể cần `--user root`; chỉ thao tác quyền trong storage/bootstrap/cache theo quy trình Makefile, không chạy toàn bộ ứng dụng/test bằng root để né lỗi.
- Trước khi báo hoàn thành: xem diff và file mới, dọn debug/artifact tạm của mình, chạy kiểm tra phù hợp và `git diff --check`; kiểm tra link khi sửa docs. Hướng dẫn kiểm tra chuyên biệt xem file AGENTS của từng phần.
- Bàn giao ngắn gọn: **đã đổi gì → kết quả review và kiểm tra đạt/thất bại/chưa chạy → giới hạn hoặc việc còn lại → nhánh và trạng thái commit/push**. Không tuyên bố browser, CI, production hoặc luồng xuyên suốt đã đạt nếu chưa xác minh.
- Đây là hướng dẫn làm việc, không tự động thêm enforcement vào CI. CI hiện có lint/type/build, PHP syntax, secrets, dependency audit và kiểm tra tích hợp; chỉ thay đổi CI/Makefile khi thuộc yêu cầu được duyệt.
