import type { Category, HomepageData, Product, ProductVariant } from '@/types/catalog';

const image = (index: number, alt: string) => ({ url: '/images/makeup-products.webp', alt_text: alt, sprite_index: index });
const category = (slug: string, name: string, index: number): Category => ({ id: `preview-${slug}`, slug, name, image_index: index, is_active: true });
const categories = [category('son-moi', 'Son môi', 0), category('nen-cushion', 'Nền & cushion', 1), category('phan-ma', 'Phấn má', 2), category('phan-phu', 'Phấn phủ', 3), category('trang-diem-mat', 'Trang điểm mắt', 4), category('dung-cu', 'Dụng cụ', 5)];
const variant = (sku: string, name: string, price: number, comparePrice: number | null, stock: number, index: number, options: Record<string, string> = {}): ProductVariant => ({
  id: `preview-${sku}`, sku, name, price, compare_price: comparePrice, stock_status: stock === null ? null : stock === 0 ? 'out' : stock <= 5 ? 'low' : 'in', previewStock: stock ?? undefined, is_active: true,
  option_values: options, image: image(index, `${name} — hình sản phẩm minh họa`),
});
const product = (slug: string, name: string, categoryIndex: number, brand: string, description: string, variants: ProductVariant[], featured = false): Product => ({
  id: `preview-${slug}`, slug, name, short_desc: description, category: categories[categoryIndex],
  brand: { id: `preview-${brand}`, name: brand }, variants, is_active: true, is_featured: featured,
});

// Fixed fictional fixtures for design review. Never inserted into the shop database.
export const homepagePreview: HomepageData = {
  source: 'preview', low_stock_threshold: 5, categories,
  hero: { image: '/images/makeup-hero.webp', alt: 'Bố cục son rose, phấn má, kem nền và cọ trang điểm trên nền hồng nhạt; ảnh minh họa được tạo riêng' },
  products: [
    product('son-velvet-touch', 'Son lì Velvet Touch', 0, 'Éclat Studio', 'Một sắc son làm điểm nhấn cho phong cách hằng ngày. Xem các màu minh họa và chọn sắc độ bạn yêu thích.', [
      variant('VEL-01', '01 · Hồng đất', 189000, 229000, 18, 0, { shade: 'Hồng đất', color: '#AC6270' }),
      variant('VEL-02', '02 · Đỏ gạch', 189000, 229000, 4, 0, { shade: 'Đỏ gạch', color: '#9F483B' }),
      variant('VEL-03', '03 · Cam đào', 199000, 239000, 0, 0, { shade: 'Cam đào', color: '#D18469' }),
    ], true),
    product('nen-daily-soft', 'Kem nền Daily Soft', 1, 'Daily Muse', 'Gợi ý lớp nền cho những ngày trang điểm nhẹ nhàng. Các sắc độ và dung tích dưới đây là dữ liệu minh họa.', [
      variant('BASE-01', '01 · Light / 30 ml', 329000, null, 12, 1, { shade: 'Light', color: '#E6C4A6', size: '30 ml' }),
      variant('BASE-02', '02 · Natural / 30 ml', 329000, null, 10, 1, { shade: 'Natural', color: '#CBA487', size: '30 ml' }),
    ], true),
    product('ma-rose-cloud', 'Phấn má Rose Cloud', 2, 'Éclat Studio', 'Một chút hồng trên gò má cho tổng thể hài hòa. Khám phá các tông màu trong bản xem trước này.', [
      variant('BLUSH-01', '01 · Rose / 5 g', 219000, 269000, 14, 2, { shade: 'Rose', color: '#BF7480', size: '5 g' }),
      variant('BLUSH-02', '02 · Peach / 5 g', 219000, 269000, 3, 2, { shade: 'Peach', color: '#DBA18A', size: '5 g' }),
    ], true),
    product('phan-air-finish', 'Phấn phủ Air Finish', 3, 'Daily Muse', 'Gợi ý hoàn thiện lớp trang điểm với phấn phủ dạng nén. Thông tin sản phẩm đang dùng cho việc duyệt thiết kế.', [
      variant('POWDER-01', 'Natural · 8 g', 259000, 299000, 3, 3, { shade: 'Natural', color: '#DABF9D', size: '8 g' }),
    ]),
    product('mascara-fine-line', 'Mascara Fine Line', 4, 'Form Beauty', 'Một điểm nhấn dành cho đôi mắt trong bộ trang điểm hằng ngày. Mẫu hiển thị với màu đen cơ bản.', [
      variant('MASC-01', 'Black · 7 ml', 179000, null, 16, 4, { shade: 'Black', color: '#302529', size: '7 ml' }),
    ], true),
    product('bo-co-soft-edit', 'Bộ cọ Soft Edit', 5, 'Form Beauty', 'Bộ ba cọ minh họa để khám phá nhóm dụng cụ trang điểm: cọ phủ, cọ má và cọ nhỏ.', [
      variant('BRUSH-SET', 'Bộ 3 cọ', 249000, 299000, 8, 5, { size: 'Bộ 3 cọ' }),
    ]),
    product('son-satin-mood', 'Son Satin Mood', 0, 'Daily Muse', 'Những sắc màu thân thuộc cho một diện mạo theo ý bạn. Chọn biến thể để xem mức giá và tình trạng hàng mẫu.', [
      variant('SATIN-01', '01 · Rosewood', 169000, null, 9, 0, { shade: 'Rosewood', color: '#955563' }),
      variant('SATIN-02', '02 · Nude peach', 179000, null, 5, 0, { shade: 'Nude peach', color: '#C88877' }),
    ]),
    product('ma-peach-note', 'Phấn má Peach Note', 2, 'Form Beauty', 'Tông đào ấm để tham khảo khi phối màu trang điểm. Mẫu này giúp kiểm tra giao diện sản phẩm tạm hết hàng.', [
      variant('PEACH-01', 'Soft peach · 5 g', 199000, null, 0, 2, { shade: 'Soft peach', color: '#D39484', size: '5 g' }),
    ]),
  ],
};
