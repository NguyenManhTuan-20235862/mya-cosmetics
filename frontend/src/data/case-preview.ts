import { homepagePreview } from '@/data/homepage-preview';
import type { Product, ProductVariant } from '@/types/catalog';
import type { CaseDraft } from '@/lib/case-draft';

type Group = 'base' | 'powder' | 'blush' | 'palette' | 'mascara' | 'liner' | 'brow' | 'lip' | 'tools'
  | 'primer' | 'gloss' | 'highlight' | 'contour' | 'sponge' | 'curler';
export type CaseSlot = {
  id: string;
  name: string;
  group: Group;
  x: number;
  y: number;
  width: number;
  height: number;
};
export type CaseTemplate = {
  id: string;
  name: string;
  coverPrice: number;
  fit: {
    size: 'S' | 'M' | 'L';
    dimensions: readonly [width: number, depth: number, height: number];
    description: string;
    vehicles: string[];
  };
  multiple: boolean;
  image: { src: string; width: number; height: number };
  slots: CaseSlot[];
};

type RowSlot = readonly [name: string, group: Group, x: number, width: number];
function row(y: number, height: number, slots: readonly RowSlot[]): CaseSlot[] {
  return slots.map(([name, group, x, width]) => ({ id: name, name, group, x, y, width, height }));
}

const face = [
  ['Kem nền', 'base', 10, 25], ['Phấn phủ', 'powder', 38, 23], ['Má hồng', 'blush', 64, 26],
] as const;
const fourAcross = [10, 31, 52, 73];

export const caseTemplates: CaseTemplate[] = [
  {
    id: '9', name: 'Cốp 9 ngăn', coverPrice: 250000, multiple: false,
    fit: { size: 'S', dimensions: [26, 18, 10], description: 'Gọn nhẹ, đủ bộ cơ bản dùng hằng ngày.', vehicles: ['Xe số', 'Xe tay ga nhỏ'] },
    image: { src: '/images/xep-cop/cop-9-ngan.webp', width: 780, height: 500 },
    slots: [
      ...row(24, 19, face),
      ...row(47.5, 18, [
        ['Bảng phấn mắt', 'palette', 10, 39], ['Mascara', 'mascara', 52, 11],
        ['Kẻ mắt', 'liner', 66, 10], ['Chì mày', 'brow', 79, 10],
      ]),
      ...row(70, 18.5, [['Son môi', 'lip', 10, 19], ['Cọ và dụng cụ', 'tools', 32, 57]]),
    ],
  },
  {
    id: '10', name: 'Cốp 10 ngăn', coverPrice: 299000, multiple: true,
    fit: { size: 'M', dimensions: [36, 24, 14], description: 'Cân bằng giữa gọn và đầy đủ.', vehicles: ['Xe tay ga phổ thông', 'Xe tay ga cỡ vừa'] },
    image: { src: '/images/xep-cop/cop-10-ngan.webp', width: 1400, height: 700 },
    slots: [
      ...row(16, 20, [['Kem nền', 'base', 10, 22], ['Phấn phủ', 'powder', 36, 28], ['Má hồng', 'blush', 68, 22]]),
      ...row(41.5, 19.5, [
        ['Bảng phấn mắt', 'palette', 10, 17], ['Mascara', 'mascara', 31, 17],
        ['Kẻ mắt', 'liner', 52, 17], ['Chì mày', 'brow', 73, 17],
      ]),
      ...row(66, 20, [['Son môi', 'lip', 10, 16], ['Cọ và dụng cụ', 'tools', 30, 40], ['Son bóng', 'gloss', 74, 16]]),
    ],
  },
  {
    id: '15', name: 'Cốp 15 ngăn', coverPrice: 379000, multiple: true,
    fit: { size: 'L', dimensions: [48, 32, 19], description: 'Nhiều chỗ cho bộ trang điểm đầy đủ.', vehicles: ['Ô tô', 'Xe tay ga cỡ lớn'] },
    image: { src: '/images/xep-cop/cop-15-ngan.webp', width: 1400, height: 700 },
    slots: [
      ...row(16, 15, [
        ['Kem nền', 'base', fourAcross[0], 18], ['Phấn phủ', 'powder', fourAcross[1], 18],
        ['Má hồng', 'blush', fourAcross[2], 17], ['Kem lót', 'primer', fourAcross[3], 17],
      ]),
      ...row(35.5, 14, [
        ['Bảng phấn mắt', 'palette', fourAcross[0], 18], ['Mascara', 'mascara', fourAcross[1], 18],
        ['Kẻ mắt', 'liner', fourAcross[2], 17], ['Chì mày', 'brow', fourAcross[3], 17],
      ]),
      ...row(54, 14, [
        ['Son môi', 'lip', fourAcross[0], 18], ['Son bóng', 'gloss', fourAcross[1], 18],
        ['Phấn bắt sáng', 'highlight', fourAcross[2], 17], ['Phấn tạo khối', 'contour', fourAcross[3], 17],
      ]),
      ...row(72.5, 15, [['Mút tán nền', 'sponge', 10, 17], ['Cọ và dụng cụ', 'tools', 31, 37], ['Kẹp mi', 'curler', 74, 16]]),
    ],
  },
];

const [velvet, base, blush, powder, mascara, brushes, satin, peach] = homepagePreview.products;

function demoProduct(reference: Product, id: string, name: string, price: number, options: string[]): Product {
  return {
    ...reference, id, slug: id, name, short_desc: '',
    variants: options.map((option, index) => ({
      ...reference.variants[0], id: `${id}-${index}`, sku: `${id}-${index}`, name: option,
      price, compare_price: null, option_values: {}, image: { url: '/images/product-placeholder.svg', alt_text: 'Ảnh sản phẩm minh họa' },
    })),
  };
}

export const slotProducts: Record<Group, Product[]> = {
  base: [base, demoProduct(base, 'case-base-skin', 'Kem nền Satin Skin', 349000, ['Light', 'Natural'])],
  powder: [powder],
  blush: [blush, peach],
  palette: [demoProduct(mascara, 'case-palette', 'Bảng mắt Soft Edit', 229000, ['Hồng nâu', 'Nâu ấm'])],
  mascara: [mascara],
  liner: [demoProduct(mascara, 'case-liner', 'Kẻ mắt Fine Line', 139000, ['Đen', 'Nâu'])],
  brow: [demoProduct(mascara, 'case-brow', 'Chì mày Soft Brow', 149000, ['Nâu tự nhiên', 'Nâu xám'])],
  lip: [velvet, satin],
  tools: [brushes],
  primer: [demoProduct(base, 'case-primer', 'Kem lót Blur Base', 209000, ['Trong suốt', 'Hồng nhạt'])],
  gloss: [demoProduct(satin, 'case-gloss', 'Son bóng Glass Veil', 159000, ['Hồng trong', 'Cam đào'])],
  highlight: [demoProduct(blush, 'case-highlight', 'Phấn bắt sáng Pearl Glow', 199000, ['Champagne', 'Hồng ngọc trai'])],
  contour: [demoProduct(blush, 'case-contour', 'Phấn tạo khối Soft Sculpt', 219000, ['Nâu lạnh', 'Nâu ấm'])],
  sponge: [demoProduct(brushes, 'case-sponge', 'Mút tán nền Velvet Puff', 79000, ['Màu hồng', 'Màu kem'])],
  curler: [demoProduct(brushes, 'case-curler', 'Kẹp mi Soft Lift', 119000, ['Màu vàng hồng'])],
};

type CaseOption = { product: Product; variant: ProductVariant };
export type CaseItem = CaseOption & { quantity: number };
const choices = Object.values(slotProducts).flatMap(products => products.flatMap(product => (
  product.variants.map(variant => [variant.id, { product, variant }] as const)
)));
export const caseItems = new Map<string, CaseOption>(choices);

export function itemsInSlot(draft: CaseDraft, slot: CaseSlot) {
  return (draft[slot.id] ?? []).flatMap(({ variantId, quantity }) => {
    const item = caseItems.get(variantId);
    return item ? [{ ...item, quantity }] : [];
  });
}

export function groupCaseItems(items: CaseItem[]) {
  const groups = new Map<string, { product: Product; variants: Pick<CaseItem, 'variant' | 'quantity'>[] }>();
  for (const { product, variant, quantity } of items) {
    const group = groups.get(product.id);
    if (group) group.variants.push({ variant, quantity });
    else groups.set(product.id, { product, variants: [{ variant, quantity }] });
  }
  return [...groups.values()];
}
