// Run with node tools/check-catalog.mjs. Uses installed TypeScript, no test dependency.
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
const scriptDirectory = path.dirname(fileURLToPath(import.meta.url));
import vm from 'node:vm';
import assert from 'node:assert/strict';
import { setImmediate } from 'node:timers/promises';
import ts from 'typescript';
function load(file, dependencies = {}, globals = {}) {
  const source = fs.readFileSync(path.join(scriptDirectory, '../src', file), 'utf8');
  const code = ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020, jsx: ts.JsxEmit.ReactJSX } }).outputText;
  const exports = {};
  vm.runInNewContext(code, { exports, require: name => { if (!(name in dependencies)) throw new Error(`Unexpected dependency: ${name}`); return dependencies[name]; }, URLSearchParams, ...globals });
  return exports;
}
const catalog = load('lib/catalog.ts');
const list = load('lib/catalog-list.ts', { './catalog': catalog });
const { homepagePreview: data } = load('data/homepage-preview.ts');
const tree = load('lib/category-tree.ts');
assert.equal(tree.hasCatalogImage(), false, 'A missing asset is not a campaign image');
assert.equal(tree.hasCatalogImage({ url: '/images/product-placeholder.svg', alt_text: 'Ảnh giữ chỗ' }), false, 'API placeholders are not campaign images');
assert.equal(tree.hasCatalogImage(tree.categoryImage(data.categories[0], 'preview')), true, 'Preview artwork is available for campaigns');
assert.equal(tree.hasCatalogImage({ url: 'https://storage.example.test/categories/son.webp', alt_text: 'Son môi' }), true, 'A stored catalog image is available for campaigns');
const homepage = load('lib/homepage-products.ts', { './category-tree': tree });
const varied = homepage.selectHomepageProducts(data.products, data.categories, ['preview-son-velvet-touch', 'preview-ma-rose-cloud'], 4);
assert.equal(varied.length, 4);
assert.equal(new Set(varied.map(product => product.category.id)).size, 4, 'Homepage should represent different categories first');
assert.ok(varied.every(product => !['preview-son-velvet-touch', 'preview-ma-rose-cloud'].includes(product.id)), 'Offers should not repeat when enough alternatives exist');
assert.equal(homepage.selectHomepageProducts(data.products.slice(0, 3), data.categories, data.products.slice(0, 3).map(product => product.id)).length, 3, 'Small catalogs still show available products');
const defaults = list.parseFilters({});
assert.equal(list.filterCatalog(data.products, data.categories, defaults).length, 8);
assert.equal(list.filterCatalog(data.products, data.categories, { ...defaults, q: '  PHAN   MA ' }).length, 2);
assert.equal(list.filterCatalog(data.products, data.categories, { ...defaults, q: 'VEL-02' }).length, 1);
assert.equal(list.filterCatalog(data.products, data.categories, { ...defaults, q: 'not-found' }).length, 0);
const lipstick = [data.products[0]];
assert.equal(list.filterCatalog(lipstick, data.categories, { ...defaults, q: 'VEL-03', stock: 'in' }).length, 0, 'A SKU search cannot borrow stock from another SKU');
assert.equal(list.filterCatalog(lipstick, data.categories, { ...defaults, q: 'VEL-03', stock: 'out' })[0].variants[0].sku, 'VEL-03');
assert.equal(list.filterCatalog(lipstick, data.categories, { ...defaults, min: 199000, stock: 'in' }).length, 0, 'Price of an out-of-stock SKU must not combine with stock of another SKU');
const out = list.filterCatalog(lipstick, data.categories, { ...defaults, min: 199000, stock: 'out', sale: true });
assert.equal(out[0].variants.length, 1);
assert.equal(catalog.productPricing(out[0]).variant.sku, 'VEL-03');
const ascending = list.filterCatalog(data.products, data.categories, { ...defaults, sort: 'price-asc' }).map(p => catalog.productPricing(p).variant.price);
assert.ok(ascending.every((value, index) => !index || value >= ascending[index - 1]));
const root = { ...data.categories[0], id: 'parent' };
const child = { ...data.categories[1], parent_id: 'parent' };
assert.equal(list.categoryScope([root, child], root).has(child.id), true);
assert.equal(list.categoryScope([root, { ...child, is_active: false }], root).has(child.id), false);
assert.equal(list.parseFilters({ min: '-3', max: 'NaN', page: '-1', sort: 'bestseller' }).min, null);
assert.equal(list.parseFilters({ page: '0' }).page, 1);
const url = new URL(list.queryUrl('/search', { ...defaults, q: 'phấn má', brands: ['brand-a'], sale: true, sort: 'price-desc' }, { page: 2 }), 'https://example.test');
assert.equal(url.searchParams.get('q'), 'phấn má');
assert.equal(url.searchParams.get('brand'), 'brand-a');
assert.equal(url.searchParams.get('sale'), '1');
assert.equal(url.searchParams.get('sort'), 'price-desc');
assert.equal(url.searchParams.get('page'), '2');
const skins = ['Da hỗn hợp, thiên dầu', 'Da "nhạy cảm"'];
const filtersBySkin = { ...defaults, skins, sort: 'newest' };
const skinUrl = new URL(list.queryUrl('/products', filtersBySkin, { page: 2 }), 'https://example.test');
assert.deepEqual(Array.from(list.parseFilters(Object.fromEntries(skinUrl.searchParams)).skins), skins);
assert.equal(skinUrl.searchParams.get('sort'), 'newest');
assert.equal(list.parseFilters({ sort: 'featured' }).sort, 'featured');
assert.equal(list.parseFilters({ skin: 'Khô,khô,Dầu,Hỗn hợp,Thường,Nhạy cảm,Khác' }).skins.length, 5);
const cleared = new URL(list.queryUrl('/products', filtersBySkin, list.CLEAR_CATALOG_FILTERS), 'https://example.test');
assert.equal(cleared.searchParams.has('skin'), false);
assert.equal(cleared.searchParams.get('sort'), 'newest');
const mixed = [{ ...data.products[0], is_featured: false }, { ...data.products[1], is_featured: true }];
assert.equal(list.filterCatalog(mixed, data.categories, { ...defaults, sort: 'featured' })[0].id, mixed[1].id);

const liveCatalog = load('lib/live-catalog.ts');
const catalogCalls = [];
const catalogService = load('services/homepage.ts', {
  'server-only': {},
  'react': { cache: callback => callback },
  '@/lib/catalog-list': list,
  '@/lib/live-catalog': liveCatalog,
  '@/lib/server-api': { serverApi: async path => {
    catalogCalls.push(new URL(path, 'https://example.test'));
    return { data: [{ ...data.products[0], badges: ['new', 'limited_edition', 'online_only'] }] };
  } },
});
const catalogResult = await catalogService.getCatalog(Object.fromEntries(skinUrl.searchParams), 'cham-soc-da');
assert.equal(catalogCalls[0].searchParams.get('skin'), skinUrl.searchParams.get('skin'));
assert.equal(catalogCalls[0].searchParams.get('sort'), 'newest');
assert.equal(catalogCalls[0].searchParams.get('page'), '2');
assert.equal(catalogCalls[0].searchParams.get('category'), 'cham-soc-da');
assert.deepEqual(catalogResult.data[0].badges, ['new', 'limited_edition', 'online_only']);

const recentStorage = new Map();
const recent = load('lib/recently-viewed.ts', {}, { window: {
  localStorage: { getItem: key => recentStorage.get(key), setItem: (key, value) => recentStorage.set(key, value) },
} });
for (let i = 1; i <= 13; i++) recent.rememberProductView('live', `product-${i}`);
assert.equal(recent.readRecentlyViewed('live').length, 12);
assert.equal(recent.readRecentlyViewed('live').at(-1), 'product-2');
recent.rememberProductView('live', 'product-2');
assert.equal(recent.readRecentlyViewed('live')[0], 'product-2');
assert.equal(new Set(recent.readRecentlyViewed('live')).size, 12);
assert.equal(recent.readRecentlyViewed('preview').length, 0);
console.log('N1b checks passed: skin CSV and clearing, catalog API parameters, badge payload and twelve recent products.');

const jsx = (type, props) => ({ type, props });
const state = [];
const hooks = [];
let slot = 0;
let searchText = '';
let headerTree;
let timer;
const requested = [];
const opened = [];
const mockReact = {
  useId: () => 'suggestion-list',
  useRef: () => ({ current: null }),
  useState(initial) {
    const index = slot++;
    if (!(index in state)) state[index] = initial;
    return [state[index], value => { state[index] = typeof value === 'function' ? value(state[index]) : value; }];
  },
  useEffect(effect, dependencies) {
    const index = slot++;
    if (hooks[index]?.dependencies.every((value, i) => value === dependencies[i])) return;
    hooks[index]?.cleanup?.();
    hooks[index] = { dependencies, cleanup: effect() };
  },
};
function headerElements(predicate, node = headerTree) {
  if (Array.isArray(node)) return node.flatMap(child => headerElements(predicate, child ?? false));
  if (!node?.props) return [];
  return [...(predicate(node.props) ? [node.props] : []), ...headerElements(predicate, node.props.children ?? false)];
}
const { Header } = load('components/features/storefront/header.tsx', {
  react: mockReact,
  'react/jsx-runtime': { jsx, jsxs: jsx },
  'next/link': { default: 'link' },
  '../products/catalog-navigation-link': { CatalogNavigationLink: 'catalog-link' },
  '@/components/ui/icon': {}, '@/components/ui/modal': {}, '@/lib/catalog': catalog,
  '../products/product-image': {}, './category-navigation': {}, './mobile-categories': {},
  '../cart/cart-context': { useCart: () => ({ entries: [], ready: true }) },
  './storefront-context': { useStorefront: () => ({
    data: { source: 'live' }, searchText, setSearchText: value => { searchText = value; },
  }) },
  '@/lib/api': { searchSuggestions: (query, signal) => new Promise((resolve, reject) => {
    requested.push({ query, signal, resolve, reject });
  }) },
}, {
  AbortSignal, AbortController,
  setTimeout(callback, ms) { assert.equal(ms, 250); timer = callback; return callback; },
  clearTimeout(callback) { if (timer === callback) timer = undefined; },
  document: { getElementById: id => ({
    scrollIntoView() {},
    click() {
      const [option] = headerElements(props => props.id === id);
      opened.push(option.href);
      option.onClick();
    },
  }) },
});
function renderHeader() { slot = 0; headerTree = Header({}); }
function typeSearch(value) {
  headerElements(props => props.role === 'combobox')[0].onChange({ target: { value } });
  renderHeader();
}
function pressSearch(key, role = 'combobox') {
  headerElements(props => props.role === role)[0].onKeyDown({ key, nativeEvent: {}, preventDefault() {} });
  renderHeader();
}
renderHeader();
typeSearch('s');
typeSearch('son');
assert.equal(requested.length, 0);
assert.equal(headerElements(props => props.role === 'status')[0].children, 'Đang tìm…');
const oldResult = timer();
typeSearch('son tint');
const groupedResult = timer();
assert.deepEqual(requested.map(request => request.query), ['son', 'son tint']);
assert.equal(requested[0].signal.aborted, true);
const brand = { type: 'brand', slug: 'mya', name: 'Mya' };
const category = { type: 'category', slug: 'son', name: 'Son môi' };
const sampleProducts = Array.from({ length: 7 }, (_, index) => ({ type: 'product', slug: `son-${index}`, name: `Son ${index}`, brand: null }));
requested[1].resolve({ data: [brand, category, ...sampleProducts] });
await groupedResult;
requested[0].resolve({ data: [] });
await oldResult;
renderHeader();
assert.equal(headerElements(props => props.role === 'option').length, 8);
assert.deepEqual(Array.from(headerElements(props => props.role === 'group'), props => props['aria-label']), ['Sản phẩm', 'Thương hiệu', 'Danh mục']);
typeSearch('son tint ');
assert.equal(headerElements(props => props.role === 'option').length, 8);
pressSearch('ArrowDown');
pressSearch('ArrowUp');
pressSearch('Enter');
assert.deepEqual(opened, ['/categories/son']);
assert.equal(headerElements(props => props.role === 'combobox')[0]['aria-expanded'], false);
typeSearch('không có');
const failedResult = timer();
requested[2].reject(new Error('Synthetic request failure'));
await failedResult;
renderHeader();
assert.equal(headerElements(props => props.role === 'alert').length, 1);
headerElements(props => props.children === 'Thử lại')[0].onClick();
renderHeader();
const emptyResult = timer();
requested[3].resolve({ data: [] });
await emptyResult;
renderHeader();
assert.equal(headerElements(props => props.className === 'search-all')[0].href, '/products');
pressSearch('Escape', 'search');
assert.equal(headerElements(props => props.role === 'combobox')[0]['aria-expanded'], false);
console.log('Search suggestion checks passed: debounce, stale responses, groups, row limit, keyboard, error/retry and empty state.');
const detail = load('lib/product-detail.ts');
assert.equal(detail.initialVariant(data.products[0], 'VEL-03').sku, 'VEL-03');
assert.equal(detail.initialVariant(data.products[0], 'bad-id').sku, 'VEL-01');
assert.equal(detail.initialVariant({ ...data.products[0], variants: [{ ...data.products[0].variants[0], is_active: false }, data.products[0].variants[1]] }, 'VEL-01').sku, 'VEL-02');
const firstImage = data.products[0].variants[0].image;
assert.equal(detail.variantGallery({ ...data.products[0], gallery: [firstImage, { ...firstImage, sprite_index: 1 }] }, data.products[0].variants[0]).length, 2, 'Same sprite sheet can contain distinct product photos; duplicate cells must be removed');
assert.equal(detail.variantGallery(data.products[0], data.products[0].variants[0])[1], undefined, 'Single-image products have no secondary illustration');
const secondImage = { ...firstImage, sprite_index: 1, alt_text: 'Ảnh chi tiết bổ sung' };
assert.equal(detail.productIllustration({ ...data.products[0], gallery: [firstImage, secondImage] }), undefined, 'A second gallery image must not become a usage illustration');
assert.equal(detail.productIllustration({ ...data.products[0], usage_image: secondImage }), secondImage, 'Usage illustration has its own source');
assert.equal(detail.productIllustration({ ...data.products[0], usage_image: null }), undefined);
assert.equal(detail.variantGallery({ ...data.products[0], gallery: [firstImage, secondImage] }, data.products[0].variants[0])[1].alt_text, 'Ảnh chi tiết bổ sung');
assert.equal(new URL(detail.productUrl(data.products[0], data.products[0].variants[2]), 'https://example.test').searchParams.get('variant'), 'preview-VEL-03');
assert.equal(catalog.stockLabel(null), 'Chưa xác định tồn kho');
assert.equal(list.filterCatalog([{ ...data.products[0], variants: [{ ...data.products[0].variants[0], stock_status: null }] }], data.categories, { ...defaults, stock: 'out' }).length, 0, 'Unknown stock is not out-of-stock');
console.log('Catalog/detail checks passed: search, same-SKU filters, variant selection, gallery, unknown stock and URL state.');

// Exercise the selection and fetch behavior without browser or backend requests.
function mountDeliveryArea(source, stored, responses = [], supportsObserver = true) {
  const storage = new Map(stored);
  const state = [];
  const refs = [];
  const mountEffects = [];
  const area = { focus() {} };
  let stateIndex = 0;
  let refIndex = 0;
  let mounted = false;
  let requests = 0;
  let onIntersection;
  let disconnects = 0;
  class Observer {
    constructor(callback) { onIntersection = callback; }
    observe(target) { assert.equal(target, area); }
    disconnect() { disconnects++; }
  }
  const element = (type, props) => ({ type, props });
  const { DeliveryArea } = load('components/features/products/delivery-area.tsx', {
    react: {
      useId: () => 'delivery',
      useCallback: callback => callback,
      useEffect: effect => { if (!mounted) mountEffects.push(effect); },
      useRef(initial) { return refs[refIndex++] ??= { current: initial }; },
      useState(initial) {
        const index = stateIndex++;
        state[index] ??= typeof initial === 'function' ? initial() : initial;
        return [state[index], value => { state[index] = value; }];
      },
    },
    'react/jsx-runtime': { jsx: element, jsxs: element },
    '@/data/vietnam-provinces': load('data/vietnam-provinces.ts'),
    '@/lib/api': { async api(path) {
      assert.equal(path, 'checkout/areas');
      const response = responses[requests++];
      if (response instanceof Error) throw response;
      return { data: response };
    } },
  }, {
    IntersectionObserver: supportsObserver ? Observer : undefined,
    window: { localStorage: {
      getItem: key => storage.get(key),
      setItem: (key, value) => storage.set(key, value),
      removeItem: key => storage.delete(key),
    } },
  });
  function render() {
    stateIndex = 0;
    refIndex = 0;
    const { props } = DeliveryArea({ source });
    props.ref.current = area;
    const [label, select, result, retry] = props.children;
    assert.equal(label.props.htmlFor, select.props.id);
    assert.equal(result.props['aria-live'], 'polite');
    return { select: select.props, result: result.props.children, retry };
  }
  render();
  assert.equal(requests, 0, 'Render must not start a request');
  mounted = true;
  mountEffects.forEach(effect => effect());
  return {
    render,
    storage,
    requests: () => requests,
    observing: () => Boolean(onIntersection),
    intersect: isIntersecting => onIntersection([{ isIntersecting }]),
    disconnects: () => disconnects,
  };
}

const previewAreaKey = 'mya.delivery-area.preview.v1';
const liveAreaKey = 'mya.delivery-area.live.v1';
const savedAreas = [[previewAreaKey, 'Hà Nội'], [liveAreaKey, 'Tỉnh cũ']];
const previewArea = mountDeliveryArea('preview', savedAreas);
const previewPicker = previewArea.render();
assert.match(previewPicker.result, /^Giao được tới Hà Nội\./);
assert.equal(previewPicker.select.disabled, false);
assert.equal(previewArea.observing(), false);
assert.equal(previewArea.requests(), 0);

const liveArea = mountDeliveryArea('live', savedAreas, [new Error('Offline'), { enabled: true, provinces: [['test', 'Đà Nẵng']], wards: [['ward', 'test', 'Phường thử']] }]);
const unopenedPicker = liveArea.render();
assert.equal(unopenedPicker.select.value, 'Tỉnh cũ');
assert.equal(unopenedPicker.select.disabled, true);
assert.match(unopenedPicker.result, /Đang tải/);
liveArea.intersect(false);
assert.equal(liveArea.requests(), 0);
liveArea.intersect(true);
assert.equal(liveArea.requests(), 1);
assert.equal(liveArea.disconnects(), 1);
assert.equal(liveArea.render().select.disabled, true);
assert.match(liveArea.render().result, /Đang tải/);
await setImmediate();
const failedPicker = liveArea.render();
assert.match(failedPicker.result, /Chưa tải được danh sách khu vực/);
assert.equal(failedPicker.select.disabled, true);
liveArea.intersect(true);
assert.equal(liveArea.requests(), 1);
failedPicker.retry.props.onClick();
await setImmediate();
const readyPicker = liveArea.render();
assert.equal(readyPicker.select.disabled, false);
assert.match(readyPicker.result, /Chưa giao tới khu vực này/);
assert.deepEqual(Array.from(readyPicker.select.children[2], option => option.props.value), ['Đà Nẵng']);
readyPicker.select.onChange({ target: { value: 'Đà Nẵng' } });
assert.match(liveArea.render().result, /^Giao được tới Đà Nẵng\./);
assert.equal(liveArea.storage.get(liveAreaKey), 'Đà Nẵng');
assert.equal(liveArea.storage.get(previewAreaKey), 'Hà Nội');

const returningArea = mountDeliveryArea('live', [[liveAreaKey, 'Đà Nẵng']], [{ enabled: true, provinces: [['test', 'Đà Nẵng']] }]);
returningArea.intersect(true);
await setImmediate();
assert.match(returningArea.render().result, /^Giao được tới Đà Nẵng\./);

const fallbackArea = mountDeliveryArea('live', [[liveAreaKey, 'Đà Nẵng']], [{ enabled: false }], false);
assert.equal(fallbackArea.requests(), 1);
await setImmediate();
assert.match(fallbackArea.render().result, /^Giao được tới Đà Nẵng\./);
console.log('Delivery area checks passed: preview, viewport load, disabled picker, retry, saved selection, province-only options and observer fallback.');

// Cart persistence and authoritative preview catalog calculations.
const cart = load('lib/cart.ts');
const stored = JSON.stringify({ version: 1, items: [{ variantId: 'preview-VEL-01', quantity: 2 }, { variantId: 'preview-VEL-02', quantity: 1 }] });
const entries = cart.readCart(stored);
assert.equal(entries.length, 2);
assert.equal(entries.map(r => cart.cartRow(r, data.products)).reduce((sum, r) => sum + r.amount, 0), 567000);
for (const invalid of ['{', JSON.stringify({version: 2, items: []}), JSON.stringify({version: 1, items: [{variantId: 'x', quantity: 0}]}), JSON.stringify({version: 1, items: [{variantId: 'x', quantity: 1.5}]}), JSON.stringify({version: 1, items: [{variantId: 'x', quantity: 1}, {variantId: 'x', quantity: 2}]})]) assert.throws(() => cart.readCart(invalid));
const missing = cart.cartRow({variantId: 'removed', quantity: 1}, data.products);
assert.ok(missing.reason); assert.equal(missing.amount, 0);
assert.ok(cart.cartRow({variantId: 'preview-VEL-03', quantity: 1}, data.products).reason);
assert.ok(cart.cartRow({variantId: 'preview-VEL-02', quantity: 5}, data.products).reason);
assert.equal(cart.cartRow({variantId: 'preview-VEL-02', quantity: 4}, data.products).reason, null);
const unknownCartData = structuredClone(data.products); unknownCartData[0].variants[0].stock_status = null;
assert.ok(cart.cartRow({variantId: 'preview-VEL-01', quantity: 1}, unknownCartData).reason);
const hiddenCartData = structuredClone(data.products); hiddenCartData[0].is_active = false;
assert.equal(cart.cartRow({variantId: 'preview-VEL-01', quantity: 1}, hiddenCartData).amount, 0);
const changedCartData = structuredClone(data.products); changedCartData[0].variants[0].price = 200000;
assert.equal(cart.cartRow(entries[0], changedCartData).amount, 400000);
console.log('Cart checks passed: versioned storage, invalid quantities, duplicate rows, current prices, hidden/missing SKU, stock limits and unknown stock.');

// Checkout snapshot validation, expiration, contact normalization and selective cart clearing.
const checkout = load('lib/checkout.ts', {'./cart': cart});
const receiver = { receiver_name: '  Khach Minh Hoa  ', receiver_phone: '+84 90-123-4567', province: 'Tinh minh hoa', ward: 'Phuong minh hoa', street: 'So 1 Duong mau', customer_note: '' };
const time = 1000000;
const preview = checkout.createOrderPreview(entries, data.products, receiver, '12345678-1234-4234-9234-123456789abc', time);
assert.equal(preview.receiver.receiver_name, 'Khach Minh Hoa');
assert.equal(preview.receiver.receiver_phone, '0901234567');
assert.equal(preview.total, 567000); assert.equal(preview.shippingFee, null); assert.equal(preview.status, 'new');
assert.equal(checkout.readOrderPreview(JSON.stringify(preview), time + 1).code, preview.code);
assert.equal(checkout.readOrderPreview(JSON.stringify(preview), preview.expiresAt), null);
assert.equal(checkout.readOrderPreview('{broken', time), null);
assert.equal(checkout.readOrderPreview(JSON.stringify({...preview, total: 1}), time), null);
assert.equal(checkout.readOrderPreview(JSON.stringify({...preview, receiver: {...receiver, receiver_phone: '123'}}), time), null);
assert.equal(checkout.readOrderPreview(JSON.stringify({...preview, items: [{...preview.items[0], image: {url: 'https://example.com/private', alt_text: 'x'}}]}), time), null);
assert.ok(checkout.validateReceiver({...receiver, receiver_name: '   ', street: '', receiver_phone: '123'}).errors.receiver_name);
assert.throws(() => checkout.createOrderPreview([], data.products, receiver, '12345678-1234-4234-9234-123456789abc', time));
assert.throws(() => checkout.createOrderPreview([{variantId: 'preview-VEL-03', quantity: 1}], data.products, receiver, '12345678-1234-4234-9234-123456789abc', time));
const remaining = checkout.remainingCart([{variantId: 'preview-VEL-01', quantity: 4}, {variantId: 'preview-VEL-02', quantity: 1}, {variantId: 'new', quantity: 2}], entries);
assert.equal(remaining.length, 2); assert.equal(remaining[0].quantity, 2); assert.equal(remaining[1].variantId, 'new');
changedCartData[0].variants[0].price = 999000;
assert.equal(preview.items[0].unitPrice, 189000, 'Saved snapshot stays independent of subsequent catalog changes');
console.log('Checkout checks passed: contact validation, mobile phone normalization, snapshot totals, expiration, invalid storage, unavailable SKU and selective cart clearing.');
let completeCalls = 0;
const sessionValues = new Map();
const sessionAdapter = {setItem: (key, value) => sessionValues.set(key, value), removeItem: key => sessionValues.delete(key)};
checkout.persistOrderPreview(preview, sessionAdapter, () => { completeCalls++; });
assert.equal(completeCalls, 1); assert.ok(sessionValues.has(checkout.ORDER_PREVIEW_KEY));
assert.throws(() => checkout.persistOrderPreview(preview, {setItem: () => {throw new Error('Storage full');}, removeItem: () => {}}, () => {completeCalls++;}));
assert.equal(completeCalls, 1, 'Failed snapshot write must not clear the cart');
assert.throws(() => checkout.persistOrderPreview(preview, sessionAdapter, () => {throw new Error('Cart persistence denied');}));
assert.equal(sessionValues.has(checkout.ORDER_PREVIEW_KEY), false, 'Failed cart completion removes the unsuccessful snapshot');
console.log('Checkout storage failure checks passed.');

const account = load('lib/account-preview.ts', {'./checkout': checkout});
assert.equal(account.readAccountPreview(null).demo, false);
const address1 = {...receiver, receiver_phone: '0901234567', id: 'demo-a', label: 'Home', isDefault: false};
const address2 = {...address1, id: 'demo-b', label: 'Office', isDefault: true};
let addressRows = account.savePreviewAddress([], address1);
assert.equal(addressRows[0].isDefault, true);
addressRows = account.savePreviewAddress(addressRows, address2);
assert.equal(addressRows.filter(row => row.isDefault).length, 1); assert.equal(addressRows[1].isDefault, true);
addressRows = account.removePreviewAddress(addressRows, 'demo-b'); assert.equal(addressRows[0].isDefault, true);
const accountState = {version: 1, demo: true, addresses: addressRows, wishlist: ['preview-son-velvet-touch']};
assert.equal(account.readAccountPreview(JSON.stringify(accountState)).addresses.length, 1);
assert.throws(() => account.readAccountPreview(JSON.stringify({...accountState, demo: false})));
assert.throws(() => account.readAccountPreview(JSON.stringify({...accountState, wishlist: ['x','x']})));
assert.throws(() => account.readAccountPreview(JSON.stringify({...accountState, addresses: [{...address1, isDefault: true}, address2]})));
assert.throws(() => account.readAccountPreview('{'));
console.log('Account preview checks passed: empty session, invalid persistence, address validation and unique default.');
const rating = load('lib/rating.ts');
assert.equal(rating.ratingDisplay(0, 0).kind, 'none');
assert.equal(rating.ratingDisplay(undefined, undefined).kind, 'none');
assert.equal(rating.ratingDisplay(5, -2).kind, 'none');
assert.equal(rating.ratingDisplay(1, 1).kind, 'few');
assert.equal(rating.ratingDisplay(1.5, 2).count, 2);
assert.equal(rating.ratingDisplay(NaN, 9).kind, 'few', 'Unknown average never shows a score');
assert.equal(rating.ratingDisplay(4.25, 3).label, '4,3');
assert.equal(rating.ratingDisplay(4.2, 18).label, '4,2');
assert.equal(rating.ratingDisplay(7, 10).average, 5, 'Average is clamped to five stars');
assert.equal(rating.ratingDisplay(5, 3).kind, 'score');
assert.equal(rating.MIN_RATINGS_FOR_SCORE, 3);
console.log('Rating checks passed: no line without reviews, count only under three, comma score from three, clamped average.');
