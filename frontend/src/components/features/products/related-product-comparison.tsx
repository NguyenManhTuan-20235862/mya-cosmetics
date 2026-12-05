'use client';

import Link from 'next/link';
import { useEffect, useState } from 'react';
import { Modal } from '@/components/ui/modal';
import { api } from '@/lib/api';
import { formatPrice, stockLabel } from '@/lib/catalog';
import { adaptProduct, type PublicProduct } from '@/lib/live-catalog';
import { initialVariant, productUrl } from '@/lib/product-detail';
import type { Product } from '@/types/catalog';
import { ProductCard } from './product-card';
import { ProductImage } from './product-image';

function comparisonColumn(product: Product) {
  const variants = product.variants.filter(variant => variant.is_active);
  const image = initialVariant(product).image;
  const prices = variants.map(variant => variant.price);
  const min = Math.min(...prices);
  const max = Math.max(...prices);
  const status = variants.some(variant => variant.stock_status === 'in') ? 'in'
    : variants.some(variant => variant.stock_status === 'low') ? 'low'
    : variants.some(variant => variant.stock_status === null) ? null : 'out';
  const sizes = Array.from(new Set(variants.flatMap(variant => variant.option_values.size?.trim() || [])));
  return {
    product,
    image,
    price: min === max ? formatPrice(min) : `${formatPrice(min)} – ${formatPrice(max)}`,
    stock: stockLabel(status),
    options: String(variants.length),
    coverage: product.attributes?.coverage?.trim(),
    finish: product.attributes?.finish?.trim(),
    volume: product.attributes?.volume?.trim() || sizes.join(', '),
  };
}

const rows = [
  ['price', 'Giá'],
  ['stock', 'Tình trạng hàng'],
  ['options', 'Số phiên bản'],
  ['coverage', 'Độ che phủ'],
  ['finish', 'Hiệu ứng'],
  ['volume', 'Dung tích'],
] as const;

function ComparisonTable({ product, alternative, onClose }: {
  product: Product;
  alternative: Product;
  onClose: () => void;
}) {
  const columns = [comparisonColumn(product), comparisonColumn(alternative)];

  return <table className="compare-table" aria-labelledby="compare-title">
    <colgroup><col className="compare-label-column" /><col /><col /></colgroup>
    <thead>
      <tr>
        <th scope="col"><span className="sr-only">Tiêu chí</span></th>
        {columns.map(column => <th key={column.product.id} scope="col">
          <ProductImage image={{ ...column.image, alt_text: '' }} fit="contain"
            sizes="(max-width: 680px) 33vw, 160px" />
          {column.product.brand.id && <span className="compare-brand">{column.product.brand.name}</span>}
          <span className="compare-product-name">{column.product.name}</span>
        </th>)}
      </tr>
    </thead>
    <tbody>
      {rows.filter(([key]) => columns.some(column => column[key])).map(([key, label]) => <tr key={key}>
        <th scope="row">{label}</th>
        {columns.map(column => <td key={column.product.id}>{column[key] || 'Chưa cập nhật'}</td>)}
      </tr>)}
    </tbody>
    <tfoot>
      <tr>
        <th scope="row"><span className="sr-only">Xem sản phẩm</span></th>
        {columns.map(({ product: item }) => <td key={item.id}>
          <Link href={productUrl(item)} className="button" onClick={onClose}
            aria-label={`Chọn phiên bản ${item.name}`}>Chọn phiên bản</Link>
        </td>)}
      </tr>
    </tfoot>
  </table>;
}

type ComparisonState = { status: 'loading' | 'error' } | { status: 'ready'; alternative: Product };

function ComparisonDialog({ product, alternative, preview, onClose }: {
  product: Product;
  alternative: Product;
  preview: boolean;
  onClose: () => void;
}) {
  const [state, setState] = useState<ComparisonState>({ status: 'loading' });
  const [attempt, setAttempt] = useState(0);
  const categoryId = product.category.id;
  const slug = alternative.slug;

  useEffect(() => {
    if (preview) return;
    const controller = new AbortController();
    const signal = AbortSignal.any([controller.signal, AbortSignal.timeout(15000)]);
    api<{ data: PublicProduct }>(`products/${encodeURIComponent(slug)}`, { signal })
      .then(({ data }) => {
        if (controller.signal.aborted) return;
        const item = adaptProduct(data);
        if (item.category.id !== categoryId || !item.is_active || !initialVariant(item)) {
          setState({ status: 'error' });
          return;
        }
        setState({ status: 'ready', alternative: item });
      })
      .catch(() => {
        if (!controller.signal.aborted) setState({ status: 'error' });
      });
    return () => controller.abort();
  }, [attempt, categoryId, preview, slug]);

  const compared = preview ? alternative : state.status === 'ready' ? state.alternative : null;
  return <Modal titleId="compare-title" className="compare-dialog" onClose={onClose}>
    <h2 id="compare-title">So sánh sản phẩm</h2>
    {compared ? <ComparisonTable product={product} alternative={compared} onClose={onClose} />
      : state.status === 'error' ? <div className="compare-status">
        <p role="alert">Chưa tải được thông tin so sánh.</p>
        <button type="button" className="button" onClick={() => {
          setState({ status: 'loading' });
          setAttempt(current => current + 1);
        }}>Thử lại</button>
      </div> : <p className="compare-status" role="status">Đang tải thông tin so sánh…</p>}
  </Modal>;
}

export function RelatedProductComparison({ product, related, preview }: {
  product: Product;
  related: Product[];
  preview: boolean;
}) {
  const [selected, setSelected] = useState<Product | null>(null);
  return <>
    <div className="product-grid">
      {related.map(item => <ProductCard key={item.id} product={item}
        onCompare={item.category.id === product.category.id ? () => setSelected(item) : undefined} />)}
    </div>
    {selected && <ComparisonDialog key={selected.id} product={product} alternative={selected}
      preview={preview} onClose={() => setSelected(null)} />}
  </>;
}
