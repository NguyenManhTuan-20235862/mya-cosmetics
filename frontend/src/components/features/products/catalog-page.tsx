import Link from 'next/link';
import { StoreBanner } from '../storefront/store-banner';
import '@/styles/catalog.css';
import { getNavigationData, getBrands, getCatalog } from '@/services/homepage';
import { ApiError } from '@/lib/api';
import {
  CATALOG_RESULTS_ID, CLEAR_CATALOG_FILTERS, PRICE_RANGE_ERROR, PAGE_SIZE, catalogResultsUrl,
  filterCatalog, hasInvertedPriceRange, parseFilters, queryUrl, type Query,
} from '@/lib/catalog-list';
import { notFound } from 'next/navigation';
import { StorefrontProvider } from '../storefront/storefront-context';
import { Header } from '../storefront/header';
import { categoryGroups, categoryImage } from '@/lib/category-tree';
import { ProductImage } from './product-image';
import { Footer } from '../storefront/footer';
import { ProductCard } from './product-card';
import { LazyQuickView as QuickView } from './lazy-quick-view';
import { CatalogFiltersPanel, CatalogToolbar } from './catalog-controls';
import { CatalogNavigationLink } from './catalog-navigation-link';

export async function CatalogPage({ mode, slug, query }: { mode: 'products' | 'category' | 'search'; slug?: string; query: Query }) {
  const live=process.env.STOREFRONT_MODE!=='preview';
  const filters = parseFilters(query);
  const invalidPrice = hasInvertedPriceRange(filters);
  const [data, result, allBrands] = await Promise.all([
    getNavigationData(),
    live && !invalidPrice ? getCatalog(query, mode === 'category' ? slug : undefined).catch((error: unknown) => {
      if (error instanceof ApiError && error.status === 422 && error.errors.skin?.length) return 'invalid-skin' as const;
      throw error;
    }) : null,
    live ? getBrands() : null,
  ]);
  const invalidSkin = result === 'invalid-skin';
  const catalog = invalidSkin ? null : result;
  const skinTypes = data.skin_types ?? [];
  const category = mode === 'category' ? data.categories.find(c => c.slug === slug && c.is_active) : undefined;
  if (mode === 'category' && !category) notFound();
  const path = mode === 'category' ? `/categories/${category!.slug}` : mode === 'search' ? '/search' : '/products';
  const products = filterCatalog(data.products, data.categories, filters, category);
  const size=catalog?.meta.per_page ?? PAGE_SIZE; const total=catalog?.meta.total ?? products.length;
  const pages=catalog?.meta.last_page ?? Math.max(1, Math.ceil(total / size)); const page=catalog?.meta.page ?? Math.min(filters.page, pages);
  const visible = catalog?.data ?? products.slice((page - 1) * size, page * size);
  const brands = allBrands ?? Array.from(new Map(data.products.filter(p => p.is_active).map(p => [p.brand.id, p.brand])).values());
  const pageHref = (nextPage: number) => catalogResultsUrl(path, filters, { page: nextPage });
  const clear = catalogResultsUrl(path, filters, CLEAR_CATALOG_FILTERS);
  const clearPrice = catalogResultsUrl(path, filters, { min: null, max: null, page: 1 });
  const chips: { name: string; href: string }[] = filters.brands.map(id => ({ name: brands.find(b => b.id === id)?.name ?? id, href: catalogResultsUrl(path, filters, { brands: filters.brands.filter(b => b !== id), page: 1 }) }));
  for (const skin of filters.skins) chips.push({ name: `Loại da ${skin}`, href: catalogResultsUrl(path, filters, { skins: filters.skins.filter(item => item !== skin), page: 1 }) });
  if (filters.min !== null || filters.max !== null) chips.push({ name: `Giá: ${filters.min?.toLocaleString('vi-VN') ?? '0'} – ${filters.max?.toLocaleString('vi-VN') ?? '∞'} ₫`, href: catalogResultsUrl(path, filters, { min: null, max: null, page: 1 }) });
  if (filters.sale) chips.push({ name: 'Đang giảm giá', href: catalogResultsUrl(path, filters, { sale: false, page: 1 }) });
  if (filters.stock) chips.push({ name: filters.stock === 'in' ? 'Còn hàng' : 'Có phiên bản hết hàng', href: catalogResultsUrl(path, filters, { stock: '', page: 1 }) });
  const ancestors = []; const seen = new Set<string>(); let parentId = category?.parent_id;
  while (parentId && !seen.has(parentId)) { seen.add(parentId); const parent = data.categories.find(c => c.id === parentId && c.is_active); if (!parent) break; ancestors.unshift(parent); parentId = parent.parent_id; }
  const groups = categoryGroups(data.categories);
  const parent = ancestors.at(-1);
  const activeCategories = data.categories.filter(item => item.is_active);
  const childCategories = category ? activeCategories.filter(item => item.parent_id === category.id) : [];
  const siblings = parent ? activeCategories.filter(item => item.parent_id === parent.id) : [];
  const categoryHref = (slug: string) => queryUrl(`/categories/${slug}`, filters, { page: 1 });
  const title = category?.name ?? (mode === 'search' ? 'Tìm kiếm sản phẩm' : filters.sale ? 'Sản phẩm ưu đãi' : 'Tất cả sản phẩm');
  return <StorefrontProvider key={`${path}:${JSON.stringify(filters)}`} data={data} initialSearch={filters.q} initialCategory={category?.id}>
    <div id="top" />
    <a className="skip-link" href="#main-content">Bỏ qua điều hướng</a>
    <Header compactMobile={Boolean(category)} />
    <main id="main-content">
      {!live && <div className="preview-notice">Bản xem trước / Sản phẩm, ảnh & giá minh họa</div>}
      <div className={`container catalog-page${category ? ' catalog-page--category' : ''}`}>
        <nav className="breadcrumb" aria-label="Breadcrumb">
          <Link href="/">Trang chủ</Link><span aria-hidden="true">/</span>
          {category ? <>
            <Link href="/products">Sản phẩm</Link>
            {ancestors.map(item => <span key={item.id}><span aria-hidden="true">/ </span><Link href={categoryHref(item.slug)}>{item.name}</Link></span>)}
            <span aria-hidden="true">/</span><span aria-current="page">{category.name}</span>
          </> : <span aria-current="page">{mode === 'search' ? 'Tìm kiếm' : 'Sản phẩm'}</span>}
        </nav>
        <section className="catalog-intro">
          <h1>{title}</h1>
          {mode === 'search' && <p>{filters.q
            ? <>Kết quả cho <strong>“{filters.q}”</strong></>
            : 'Nhập tên sản phẩm, thương hiệu hoặc mã SKU vào ô tìm kiếm.'}</p>}
        </section>
        {childCategories.length > 0 && <nav className="catalog-child-categories" aria-label="Danh mục con">
          <div className="catalog-child-grid">
            {childCategories.map(child => <Link key={child.id} href={categoryHref(child.slug)}>
              <div aria-hidden="true">
                <ProductImage image={{ ...categoryImage(child, data.source), alt_text: '' }} sizes="(max-width: 480px) 140px, 184px" />
              </div>
              <span>{child.name}<span aria-hidden="true">↗</span></span>
            </Link>)}
          </div>
        </nav>}
        {mode !== 'search' && <StoreBanner banner={catalog?.banner} compact={Boolean(category)} />}
        {parent && siblings.length > 1 && <nav className="catalog-sibling-links" aria-label={`Các nhóm trong ${parent.name}`}>
          <Link href={categoryHref(parent.slug)}>Tất cả {parent.name.toLocaleLowerCase('vi')}</Link>
          {siblings.map(item => <CatalogNavigationLink key={item.id} href={categoryHref(item.slug)} aria-current={item.id === category?.id ? 'page' : undefined}>{item.name}</CatalogNavigationLink>)}
        </nav>}
        {!category && <nav className="catalog-category-links" aria-label="Khám phá danh mục">
          <CatalogNavigationLink href={queryUrl('/products', filters, { page: 1 })} aria-current={mode === 'products' ? 'page' : undefined}>Tất cả sản phẩm</CatalogNavigationLink>
          {groups.map(({ category: item }) => <Link key={item.id} href={categoryHref(item.slug)}>{item.name}</Link>)}
        </nav>}
        <div className="catalog-layout">
          <CatalogFiltersPanel path={path} filters={filters} brands={brands} skinTypes={skinTypes} />
          <section id={CATALOG_RESULTS_ID} tabIndex={-1} className="catalog-results" aria-label="Danh sách sản phẩm">
            <CatalogToolbar path={path} filters={filters} brands={brands} skinTypes={skinTypes} live={live} invalidSkin={invalidSkin} total={invalidPrice || invalidSkin ? null : total} />
            {invalidPrice ? <div className="empty-state">
              <h2>Kiểm tra khoảng giá</h2>
              <p>{PRICE_RANGE_ERROR}</p>
              <a className="button" href={clearPrice}>Xóa khoảng giá</a>
            </div> : invalidSkin ? <div className="empty-state">
              <h2>Kiểm tra loại da</h2>
              <p>Loại da đã chọn không còn hợp lệ. Hãy xóa hoặc chọn lại trong bộ lọc.</p>
              <a className="button" href={catalogResultsUrl(path, filters, { skins: [], page: 1 })}>Xóa lọc loại da</a>
            </div> : <>
              {chips.length > 0 && <div className="filter-chips">
                {chips.map(c => <a key={c.name} href={c.href} aria-label={'Xóa lọc ' + c.name}>{c.name}<span aria-hidden="true">×</span></a>)}
                <a className="text-link" href={clear}>Xóa bộ lọc</a>
              </div>}
              {visible.length ? <>
                <div className="product-grid">
                  {visible.map((product, index) => <ProductCard
                    key={product.id}
                    product={product}
                    priority={!catalog?.banner && index === 0}
                    imageSizes="(max-width: 390px) calc((100vw - 44px) / 2), (max-width: 768px) calc((100vw - 52px) / 2), (max-width: 1000px) calc((100vw - 298px) / 2), (max-width: 1199px) calc((100vw - 342px) / 3), (max-width: 1300px) calc((100vw - 348px) / 4), 238px"
                  />)}
                </div>
                <div className="catalog-page-summary">Hiển thị {(page - 1) * size + 1}–{Math.min(page * size, total)} / {total} sản phẩm</div>
                {pages > 1 && <nav className="pagination" aria-label="Phân trang sản phẩm">
                  {page > 1 && <a href={pageHref(page - 1)} aria-label="Trang trước">←</a>}
                  {Array.from({ length: pages }, (_, index) => index + 1)
                    .filter(number => number === 1 || number === pages || Math.abs(number - page) <= 2)
                    .map(number => <a key={number} href={pageHref(number)} aria-current={number === page ? 'page' : undefined} aria-label={'Trang ' + number}>{number}</a>)}
                  {page < pages && <a href={pageHref(page + 1)} aria-label="Trang sau">→</a>}
                </nav>}
              </> : <div className="empty-state">
                <p className="eyebrow">THỬ MỘT LỰA CHỌN KHÁC</p>
                <h2>Chưa tìm thấy sản phẩm.</h2>
                <p>Đổi từ khóa hoặc bỏ bớt bộ lọc để khám phá thêm.</p>
                <a className="button" href={clear}>Xóa bộ lọc</a>
                <CatalogNavigationLink className="text-link" href="/products">Xem tất cả sản phẩm ↗</CatalogNavigationLink>
              </div>}
              <p className="catalog-preview-footnote">Sản phẩm có nhiều phiên bản: giá và tình trạng hiển thị theo các phiên bản khớp bộ lọc.</p>
            </>}
          </section>
        </div>
      </div>
    </main>
    <Footer />
    <QuickView />
  </StorefrontProvider>;
}
