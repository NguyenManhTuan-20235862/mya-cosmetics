# Catalog, cảnh báo kho và CSV — giai đoạn 3

**Cập nhật giai đoạn 4:** coupon đã bật trong đơn customer; điểm/thưởng review vẫn tắt. Các ghi chú coupon OFF bên dưới là mốc bàn giao giai đoạn 3; xem [promotions.md](promotions.md) cho trạng thái hiện tại.

Catalog/CSV triển khai 12/10/2026; tài liệu cập nhật 16/10/2026. Dùng PHP fgetcsv, Laravel/Livewire/Filament, không thêm package. Coupon và checkout đã có; điểm chưa bật. Xem [tích hợp](fe-be-integration.md).

## Các trang dùng ngay

| Trang | URL | Quyền |
|---|---|---|
| Cảnh báo kho | http://localhost:8080/admin/stock-alerts | Admin và staff |
| Cài đặt | http://localhost:8080/admin/shop-settings | Admin |
| Nhập sản phẩm CSV | http://localhost:8080/admin/import-products | Admin |
| Sản phẩm | http://localhost:8080/admin/products | Admin ghi, staff xem chi tiết/SKU/ảnh |

Cài đặt mặc định: tồn thấp **5**, cảnh báo hạn trong **30 ngày**. Tồn thấp cho phép 0–100.000; số ngày cho phép 1–365. Khi chưa lưu, dùng defaults; bấm Lưu sẽ ghi DB, audit trước/sau và xóa cache sau commit. Cache đọc có TTL 60 giây. Trang hiển thị lần lưu gần nhất. Staff chỉ đọc ngưỡng trên trang cảnh báo; không được mở Cài đặt hoặc bật coupon/điểm.

Cảnh báo SKU tính tồn của các lô chưa hết hạn theo ngày Việt Nam; loại SKU/sản phẩm/thương hiệu/danh mục đã ngừng bán. Kho đã trừ lúc xác nhận đơn nên lượng dành cho đơn không cộng lại. Trang có hai danh sách phân trang riêng: tồn thấp/hết hàng và lô sắp hết hạn/đã hết hạn còn tồn, tự cập nhật khi đang mở. Không có giá vốn/giá nhập trong dữ liệu cảnh báo.

Danh sách lô thêm badge hạn và lọc hết hạn/sắp hết hạn/còn tồn. Danh sách sản phẩm có khoảng giá SKU hoạt động, tồn lô còn hạn, tìm tên/slug/SKU, lọc thương hiệu/danh mục/loại da/nổi bật/còn hàng. Cột tồn catalog là lượng còn hạn của SKU hoạt động; trạng thái ngừng bán của sản phẩm/thương hiệu/danh mục vẫn phải kiểm riêng khi bán. Không đổi order snapshot khi sửa catalog.

Staff mở **Xem** sản phẩm, SKU và ảnh; các action ghi bị chặn server. Endpoint media chỉ cho staff xem logo/ảnh sản phẩm có record tương ứng trong thư mục brands/products; ảnh banner vẫn admin. Giá vốn không hiện trong form/data serialization cho staff.

Khi tạo hoặc sửa sản phẩm, dùng hai công tắc **Phiên bản giới hạn** và **Chỉ bán online** trong mục **Điểm nổi bật** để bật hoặc gỡ nhãn trên website, kể cả khi bật Store.

## Nhập CSV

1. Vào Nhập sản phẩm CSV, **Tải mẫu CSV**. UTF-8 (có thể BOM), dấu phẩy, tối đa **2 MB / 1000 dòng dữ liệu / 200 sản phẩm**. Số dòng báo lỗi là thứ tự record CSV, gồm header dòng 1; ô nhiều dòng vẫn tính một record.
2. Điền `product_slug,product_name,sku,variant_name,price` bắt buộc. `brand_slug,category_slug,barcode,compare_price,cost_price,weight_gram` tùy chọn. Brand/category phải tồn tại nếu nhập slug; không tự tạo chúng.
3. Cùng product_slug sẽ gom các dòng thành một sản phẩm nhiều SKU. Tên/brand/category phải thống nhất trong nhóm; SKU không trùng trong file hoặc DB. Tiền VND nguyên, không dấu chấm/phẩy phân cách hoặc ký hiệu tiền; giá trước giảm không thấp hơn giá bán.
4. Upload → **Kiểm tra / xem trước**. Chưa ghi DB; xem tên/slug, SKU, giá/giá vốn/mã vạch/khối lượng, số dòng và lỗi theo nhóm.
5. **Xác nhận nhập nhóm hợp lệ**. Mỗi product + toàn bộ SKU một transaction qua CatalogService; nhóm lỗi bị bỏ qua, nhóm khác vẫn nhập. Kiểm lại DB tại bước ghi; dữ liệu vừa được tạo sau preview sẽ báo lỗi thay vì ghi đè.
6. **Tải lỗi CSV**, sửa và gửi file mới chỉ chứa nhóm chưa nhập. Không gửi lại toàn bộ file để cập nhật giá: v1 chỉ tạo mới, không upsert. Muốn đổi giá dùng form SKU.

Không nhận cột tồn kho, điểm, đơn, mật khẩu hoặc URL ảnh. Ảnh và nhập kho làm từ các mục riêng. Bản xem trước lưu Redis riêng theo tài khoản admin, hết hạn 30 phút; file upload private và được xóa sau preview. File lỗi chỉ tải bởi chủ phiên/admin hợp lệ, có chống công thức Excel ở ô xuất. Audit ghi từng nhóm thành công và kết quả phiên (số nhóm thành công/lỗi), không log file raw. Khi đổi trang, nên hoàn thành trước hoặc upload lại; đây không phải trang lịch sử import.

Khóa phiên chống hai lần xác nhận đồng thời và SKU/slug unique chống ghi trùng. Nếu tiến trình mất kết nối sau commit một nhóm nhưng trước lưu kết quả cache, lần thử lại vẫn không ghi đè; cần đối chiếu SKU đã tạo rồi gửi lại nhóm còn thiếu. Chưa có bảng imports hoặc job import chạy nền.

## Quy tắc catalog

Form tạo mới dùng ProductCreationService điều phối validation qua CatalogService, upload qua StorefrontImage và nhập lô qua InventoryService trong cùng transaction. Form sửa sản phẩm, SKU và CSV tiếp tục dùng CatalogService. Form tạo mới cần thương hiệu/danh mục hoạt động, ảnh và SKU có giá để xuất bản; không siết lại dữ liệu cũ hoặc luồng CSV. Sản phẩm hoạt động cần SKU hoạt động. Tắt SKU cuối tự tắt sản phẩm; bật lại SKU không tự bật sản phẩm, admin kiểm tra rồi bật riêng. SKU đã có lô/đơn không đổi mã/product owner qua service. Không tự bật/tắt sản phẩm khi tắt thương hiệu/danh mục. Staff không tạo brand/category từ picker.

Logo/thương hiệu, cây danh mục/số sản phẩm và nút xem đã bổ sung. Banner có nút xem ảnh; website storefront dùng API; hướng dẫn hoàn thiện sản phẩm ở [admin-usability.md](admin-usability.md). Không bật gallery public hoặc cleanup object cũ tùy ý.

Lô đã có movement vẫn khóa SKU/mã lô/ngày sản xuất/HSD/ngày nhận. Chỉnh hạn của lô có lịch sử cần thiết kế đối soát riêng; chưa thêm action để gia hạn lô qua CRUD. Admin được bổ sung giá nhập.

## DB và kiểm chứng

Migration `2026_10_12_000100_create_shop_settings.php` thêm **shop_settings**: key VARCHAR(100) PK, value JSONB NOT NULL, created_at/updated_at timestamptz. Hai key hiện có là ngưỡng kho/hạn; không lưu secrets. Mốc 12/10 có **29 bảng + 1 view, 12 migration**; cấu trúc sau đủ 20 migrations hiện nay là **32 bảng + 1 view**, xem [DB hiện hành](database-complete.md). Backup trước giai đoạn ở `.local-backups/pre-catalog-20261012.dump`, không Git/Docker build. Snapshot SQL đã xuất thuộc mốc nền, chưa gồm các thay đổi sau đó; dùng migrations để dựng DB hiện tại.

```powershell
docker compose exec php php tools/catalog-smoke.php
docker compose exec php php tools/admin-smoke.php
docker compose exec php php tools/order-smoke.php
docker compose exec php php tools/database-audit.php
```

Đã kiểm chứng bằng Livewire: settings save/whitelist, staff view/SKU không sửa/không giá vốn, tồn/hạn, SKU cuối, upload CSV thật/preview/confirm/nhóm lỗi/retry/race/CSV formula. Resource cũ và luồng đơn PASS. SQL fixtures rollback, cache/file thử tự dọn, không để lại catalog mẫu. Script verify-database.ps1 kiểm migration lên/xuống/áp lại và concurrency trên DB tạm, tự xóa DB tạm. PHP production build đã qua kiểm tra; chưa deploy VPS.
