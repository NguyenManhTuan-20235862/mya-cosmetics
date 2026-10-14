# Hướng dẫn làm việc trong dự án

## Quy tắc Git bắt buộc

Mọi thay đổi code phải đi qua một nhánh mới và được người dùng merge vào `main` bằng pull request. Không push trực tiếp vào `main` hoặc `master`.

### Trước khi sửa file

1. Chạy `git branch --show-current` và `git status --short`.
2. Nếu đang ở `main` hoặc `master`, chạy `git pull --ff-only`, rồi tạo nhánh bằng `git checkout -b <tên-nhánh>` trước khi chỉnh sửa bất kỳ file nào. Dùng fast-forward để không tự tạo merge commit trên nhánh chính.
3. Đặt tên nhánh theo dạng `loại/mô-tả-ngắn`, ví dụ `feature/them-mfa-admin`, `fix/loi-load-cham`, `chore/cap-nhat-package`.
4. Nếu đang ở nhánh công việc phù hợp, tiếp tục công việc đó trên nhánh hiện tại. Với công việc mới không liên quan, tạo nhánh riêng từ nền phù hợp; không mang các commit không liên quan vào pull request.
5. Giữ nguyên các thay đổi local có sẵn của người dùng. Nếu pull hoặc chuyển nhánh bị chặn, không tự reset, xóa file hoặc stash các thay đổi đó; báo nguyên nhân và xác định cách xử lý an toàn.

### Khi commit và push

- Chỉ commit trên nhánh công việc, không commit trên `main` hoặc `master`.
- Viết commit message rõ ràng; một commit cho một thay đổi có ý nghĩa.
- Chỉ stage các file thuộc phạm vi công việc được yêu cầu; không đưa thay đổi local không liên quan vào commit.
- Kiểm tra lại nhánh trước khi commit và push.
- Chỉ push nhánh công việc bằng `git push -u origin <tên-nhánh>`.
- Sau khi push, báo tên nhánh và gợi ý người dùng tạo pull request vào `main`. Nếu người dùng yêu cầu mở pull request, có thể tạo pull request; không tự merge.

### Các thao tác bị cấm

- `git push origin main` hoặc `git push origin master`.
- `git push origin HEAD:main`, `HEAD:master` hoặc bất kỳ refspec/lệnh nào đẩy commit vào nhánh chính bằng đường vòng, kể cả `--all` hoặc `--mirror` khi có thể cập nhật nhánh chính.
- `git push --force` hoặc `--force-with-lease` lên `main`/`master`.
- Tự merge nhánh công việc vào `main`/`master` rồi push. Người dùng thực hiện merge qua pull request.

### Khi người dùng yêu cầu push trực tiếp vào main

Không thực hiện yêu cầu push trực tiếp thông thường. Giải thích ngắn gọn rằng quy tắc hiện tại không cho phép và đề xuất tạo nhánh mới cùng pull request.

Chỉ cho phép ngoại lệ khi người dùng nói rõ rằng họ cho phép bỏ qua quy tắc này cho đúng lần thao tác đó. Ngoại lệ chỉ áp dụng cho lần được chỉ định, không thay đổi quy tắc cho những lần sau.
