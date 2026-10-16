# Kiểm thử tính toàn vẹn database

Kiểm thử chạy trên PostgreSQL 16 trong Docker hiện có. Database ứng dụng chỉ được đọc để đếm bất nhất; các thử nghiệm ghi, rollback và cạnh tranh chạy trên database tạm tên mya_schema_check_<GUID>, tự xóa sau khi hoàn tất.

> Kết quả bên dưới là lịch sử kiểm tra theo ngày ghi, không xác nhận lần chạy hiện tại. Cấu trúc hiện hành và cách migrate/audit xem [database-complete.md](database-complete.md). Không chạy kiểm thử DB trong lần dọn docs 16/10/2026.

## Kết quả catalog ngày 11/10/2026, trước khi bổ sung đặt hàng

| Hạng mục | Kết quả |
|---|---|
| Audit DB ứng dụng | PASS: 9 nhóm kiểm tra đều 0 bất nhất; hiện chưa có sản phẩm, variant, lô hoặc yêu cầu tư vấn |
| Khởi tạo / seed / rollback / reapply | PASS; admin được bảo toàn |
| 49 thao tác SQL không hợp lệ | PASS: tất cả bị từ chối đúng SQLSTATE |
| Quy tắc xóa | PASS: RESTRICT, CASCADE, SET NULL theo thiết kế |
| Lỗi ghi movement sau cập nhật tồn | PASS: rollback cả hai bước |
| Hai kết nối cùng xuất 4 từ tồn 5 | PASS: 1 commit, 1 bị từ chối; tồn=1, ledger=1 |
| Hai kết nối cùng xuất 2 từ tồn 5 | PASS: 2 commit; tồn=1, ledger=1 |
| Audit DB thử sau cạnh tranh | PASS: không lệch tồn/ledger, không có bất nhất trong 9 nhóm |
| Dọn DB thử | PASS: xác nhận không còn database mang tên kiểm thử |

Đây là kết quả với dữ liệu giả lập, không phải kiểm chứng dữ liệu bán hàng thực tế. Các giới hạn SQL trực tiếp bên dưới cũng đã được tái hiện và rollback. Không thay đổi schema hoặc dữ liệu ứng dụng trong lần kiểm thử này.

Phạm vi sau đó đã đổi sang shop có giỏ hàng/đơn hàng không thanh toán. Xem [schema commerce và đối chiếu file gốc](database-complete.md). tools/commerce-smoke.php bổ sung kiểm tra đặt hàng, coupon, review, điểm thưởng và snapshots; database-audit.php có thêm kiểm tra tổng dòng đơn, history, lượt coupon và số dư điểm.

## Chạy lại

```powershell
# Chỉ đọc database ứng dụng, không in thông tin khách hoặc credentials.
docker compose exec -T php php tools/database-audit.php

# Tạo DB tạm, migrate/seed, rollback/reapply, kiểm tra SQL và xuất kho đồng thời.
pwsh -NoProfile -File scripts/verify-database.ps1
```

database-integrity.php từ chối chạy nếu DB_DATABASE không có đúng mẫu tên database tạm. Không dùng migrate:fresh hoặc xóa dữ liệu trên database ứng dụng.

## Phạm vi kiểm thử

| Nhóm | Kiểm tra |
|---|---|
| Migrations | Khởi tạo DB trống, seed admin, rollback/reapply 4 migrations commerce mới nhất và bảo toàn admin |
| Unique | Email không phân biệt hoa thường; tên/slug thương hiệu; slug danh mục, sản phẩm, bài viết; SKU; mã lô trong cùng SKU |
| CHECK / NOT NULL | Giá, giá vốn, giá nhập, khối lượng, thứ tự, số lượng, ngày sản xuất/hạn dùng, lịch banner, trạng thái, liên hệ rỗng, ngày xuất bản |
| Kiểu dữ liệu | Giá vượt NUMERIC(12,0), JSONB phải là object |
| Khóa ngoại | Không tham chiếu bản ghi không tồn tại; SKU trong ảnh/tư vấn phải thuộc đúng sản phẩm |
| Xóa RESTRICT | Không xóa thương hiệu/danh mục đang dùng, variant có kho, lô có lịch sử, sản phẩm có tư vấn |
| Xóa CASCADE / SET NULL | Xóa sản phẩm chưa có dữ liệu cần giữ sẽ xóa SKU/ảnh; xóa variant giữ ảnh/tư vấn chung; xóa user giữ bài viết/tư vấn/audit/lịch sử; xóa danh mục cha giữ danh mục con |
| Transaction kho | Cố tình làm bước ghi movement thất bại bằng FK người thực hiện không tồn tại: tồn kho đã cập nhật phải được rollback |
| Cạnh tranh thiếu tồn | Tồn 5, hai kết nối cùng xuất 4: chỉ một được ghi, một bị từ chối, tồn cuối và tổng ledger cùng bằng 1 |
| Cạnh tranh đủ tồn | Tồn 5, hai kết nối cùng xuất 2: cả hai được ghi, không mất cập nhật, tồn cuối và tổng ledger cùng bằng 1 |
| Audit dữ liệu hiện có | Constraint/index chưa hợp lệ; lệch tồn/ledger; sản phẩm không SKU; ảnh/tư vấn gắn sai SKU; vòng lặp danh mục; người xử lý không hợp lệ cho yêu cầu đang mở; handled_at lệch trạng thái |

Hai worker là hai tiến trình PHP riêng. Tiến trình kiểm tra giữ khóa lô rồi đợi pg_stat_activity xác nhận cả hai worker đang đợi khóa trước khi thả khóa; không dùng hai lời gọi tuần tự để giả lập cạnh tranh. Worker đặt timeout và báo COMMITTED/REJECTED. Xem [cơ chế khóa hàng PostgreSQL 16](https://www.postgresql.org/docs/16/explicit-locking.html).

Hai suite SQL có tổng cộng 49 thao tác ghi không hợp lệ: 13 trong database-smoke.php và 36 trong database-integrity.php. Kết quả không thay thế kiểm thử hiệu năng hoặc mọi lịch thực thi đồng thời có thể xảy ra.

## Giới hạn được kiểm tra riêng

DB đang bảo vệ các ràng buộc được khai báo bằng unique/FK/CHECK/NOT NULL. Một số quy tắc hiện được bảo vệ bởi models, InventoryService và Filament; chúng chưa được bảo vệ hoàn toàn nếu dùng SQL trực tiếp:

- Có thể tạo sản phẩm chưa có SKU.
- Có thể tạo vòng lặp danh mục qua nhiều cấp.
- Có thể sửa quantity hoặc thêm/sửa/xóa movement độc lập, gây lệch tồn kho và lịch sử. Model chỉ đọc và service transaction không ngăn được SQL trực tiếp.
- Có thể phân công tư vấn cho customer hoặc ghi status/handled_at không đồng bộ.

Suite tạo các tình huống này bằng SQL trong transaction rồi rollback để xác nhận giới hạn, không coi chúng là ràng buộc DB đã có. Luồng tạo sản phẩm và xử lý kho qua admin đã có kiểm thử riêng ở tools/admin-smoke.php.

Nếu yêu cầu toàn bộ quy tắc phải được PostgreSQL bảo vệ kể cả khi ghi SQL trực tiếp, cần một bước hardening riêng: thiết kế trigger/constraint phù hợp, kiểm tra cây danh mục đồng thời, và giới hạn quyền ghi bảng lịch sử. Không tự thêm trigger hoặc đổi schema trong lần kiểm thử này.

Audit phân công tư vấn chỉ kiểm tra yêu cầu đang mở; user nghỉ việc hoặc đổi role không được làm mất người xử lý trong lịch sử đã đóng.

## Kết quả commerce đã ghi nhận ngày 11/10/2026

Gộp từ commerce.md: tại mốc đó, migrate/rollback/reapply trên DB tạm đã PASS; 54 ghi commerce không hợp lệ bị chặn, cộng 49 kiểm tra catalog thành 103 thao tác bị từ chối đúng SQLSTATE. Kiểm snapshot guest/user, ratings approved và xuất kho đồng thời PASS; audit 14 nhóm đều 0 bất nhất; DB tạm đã được xóa. Commerce smoke local khi bàn giao cũng PASS và rollback fixtures. Đây là bằng chứng của mốc cũ, trước các migrations checkout/MFA/danh mục/banner, không phải kết quả kiểm toàn bộ cấu trúc hiện nay.
