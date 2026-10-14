# Ảnh minh họa trang chủ

Tạo bằng công cụ **image_gen tích hợp**, không dùng CLI/API key. Không có logo, nhãn hiệu thật, chữ giá hoặc tuyên bố thương mại trong ảnh. Các ảnh vẫn dùng ở khối editorial/giới thiệu và fixture preview; ảnh sản phẩm live lấy từ API/MinIO. Thay ảnh minh họa khi shop có asset thật được duyệt; không xóa WebP khi mã vẫn tham chiếu.

## Bộ mô tả tạo ảnh

**Hero:** ảnh chụp sản phẩm trang điểm dạng still life, khung ngang; son môi rose, hộp phấn má mở, kem nền và cọ trang điểm trên các bục rose/hồng nhạt. Ánh sáng ấm, bóng mềm, phong cách editorial dành cho shop trang điểm tầm trung. Không người, không chữ, không watermark, không logo hay nhãn hiệu.

**Bộ ảnh sản phẩm:** contact sheet 3 cột × 2 hàng, gồm sáu ô vuông có nền ivory/blush liền mạch và ánh sáng đồng nhất. Theo thứ tự: son môi, chai kem nền, hộp phấn má, hộp phấn phủ, mascara, bộ cọ. Bao bì mỹ phẩm hư cấu không nhãn; ảnh sản phẩm rõ, cùng phong cách rose với hero. Không chữ, đường kẻ, watermark, logo hoặc nhãn hiệu thật.

## Đường dẫn cuối trong dự án

- `D:/Web Mya Cosmetics/frontend/public/images/makeup-hero.webp` — hero và khối editorial, rộng 1400 px, khoảng 108 KB.
- `D:/Web Mya Cosmetics/frontend/public/images/makeup-products.webp` — contact sheet 1536 × 1024, khoảng 67 KB. `ProductImage` hiển thị từng ô bằng CSS sprite; không lưu sáu bản sao.

Nguồn PNG gốc được giữ tại thư mục ảnh của Codex:

- `C:/Users/ADMIN/.codex/generated_images/01a126f0-1c2e-7540-aff6-05a2cf634f27/exec-adf19a54-3c3e-4561-8e9e-d4e4907b1a13.png`
- `C:/Users/ADMIN/.codex/generated_images/01a126f0-1c2e-7540-aff6-05a2cf634f27/exec-178716c6-7d40-4547-a3d2-ae8ce4986bc5.png`

Đã xem và duyệt cả hai ảnh trước khi sử dụng. Bản WebP được nén/resize bằng sharp đã có trong dependency của Next, không cài thêm package. Dự án chỉ tham chiếu các file WebP bên trong repository; không phụ thuộc vào đường dẫn Codex trên máy phát triển.
