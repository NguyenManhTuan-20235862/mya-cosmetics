import { expect } from '@playwright/test';
import { test } from './isolated-test.mjs';
import { randomInt, randomUUID } from 'node:crypto';
import { isolateCatalogGuest } from './catalog-guest.mjs';

// A fresh receiver phone keeps repeated local runs under the pending-orders-per-phone limit.
const syntheticPhone = () => `09${String(randomInt(100_000_000)).padStart(8, '0')}`;

test('checkout validation returns exactly one request ID', async ({ page, baseURL }) => {
  const apiOrigin = `http://localhost:${process.env.MYA_E2E_API_PORT || '8080'}`;
  const headers = { Origin: baseURL, Accept: 'application/json' };
  const csrf = await page.request.get(`${apiOrigin}/sanctum/csrf-cookie`, { headers });
  expect(csrf.status()).toBe(204);
  const token = (await page.context().cookies()).find(cookie => cookie.name === 'MYA-XSRF-TOKEN');
  const id = randomUUID().replaceAll('-', '');
  for (const supplied of [undefined, id, 'invalid request identifier']) {
    const path = supplied ? 'checkout/quote' : 'checkout';
    const response = await page.request.post(`${apiOrigin}/api/v1/${path}`, {
      headers: { ...headers, 'X-XSRF-TOKEN': decodeURIComponent(token.value), ...(supplied && { 'X-Request-ID': supplied }) },
      data: {},
    });
    expect(response.status()).toBe(422);
    const requestId = response.headers()['x-request-id'];
    expect(requestId).toMatch(/^[a-f0-9]{32}$/);
    if (supplied === id) expect(requestId).toBe(id);
    expect(response.headers()['access-control-expose-headers']).toContain('X-Request-ID');
  }
});

test('guest cart survives registration from checkout and returns to the receiver form', async ({ page, baseURL }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.goto('/gio-hang');
  await expect(page.getByRole('link', { name: 'Khám phá sản phẩm' })).toHaveAttribute('href', '/products');

  await page.goto('/products/ci-e2e-product');
  await page.getByRole('button', { name: 'Thêm vào giỏ', exact: true }).click();
  await page.getByRole('link', { name: /Xem giỏ hàng/ }).click();
  const subtotal = page.getByRole('complementary', { name: 'Tóm tắt đơn' }).locator('.cart-total dd');
  await expect(subtotal).toHaveText(/100\.000/);
  await page.getByRole('button', { name: /Tăng số lượng/ }).press('Enter');
  await expect(subtotal).toHaveText(/200\.000/);
  const checkout = page.getByRole('button', { name: /Tiếp tục đặt hàng/ });
  await expect(checkout).toBeInViewport();
  await checkout.press('Enter');

  const receiver = page.getByLabel(/Họ và tên người nhận/);
  await page.getByRole('button', { name: 'Kiểm tra đơn hàng' }).click();
  await expect(receiver).toBeFocused();
  await expect(receiver).toHaveAttribute('aria-invalid', 'true');
  await page.getByRole('link', { name: /Xem đơn hàng/ }).press('Enter');
  await expect(page).toHaveURL(/#checkout-summary$/);
  const summary = page.getByRole('heading', { name: 'Đơn hàng của bạn' });
  await expect(summary).toBeInViewport();
  await expect.poll(async () => (await summary.boundingBox()).y
    - (await page.locator('.site-header').boundingBox()).height).toBeGreaterThan(0);
  await expect(page.getByRole('link', { name: /Đăng nhập để dùng mã ưu đãi/ })).toBeVisible();
  await expect(page.getByLabel('Mã ưu đãi', { exact: true })).toHaveCount(0);

  await page.getByRole('link', { name: /Đăng nhập để dùng mã ưu đãi/ }).click();
  await page.getByRole('link', { name: 'Đăng ký', exact: true }).click();
  await expect(page).toHaveURL(/\/tai-khoan\/dang-ky\?from=checkout$/);
  const registration = page.getByRole('region', { name: 'Đăng ký', exact: true });
  const email = `checkout-${randomUUID()}@example.test`;
  const password = randomUUID();
  await registration.getByLabel('Họ và tên').fill('Khách kiểm thử');
  await registration.getByLabel('Email').fill(email);
  await registration.getByLabel('Mật khẩu', { exact: true }).fill(password);
  await registration.getByLabel('Xác nhận mật khẩu', { exact: true }).fill(password);
  const registered = page.waitForResponse(response => new URL(response.url()).pathname === '/api/v1/customer/register'
    && response.request().method() === 'POST');
  await registration.getByRole('button', { name: 'Đăng ký', exact: true }).click();
  expect((await registered).status()).toBe(201);
  await expect(page).toHaveURL(/\/dat-hang$/);
  await expect(page.getByLabel('Mã ưu đãi', { exact: true })).toBeVisible();
  await expect(page.getByLabel('Điền từ địa chỉ đã lưu')).toHaveCount(0);

  const apiOrigin = `http://localhost:${process.env.MYA_E2E_API_PORT || '8080'}`;
  const headers = { Origin: baseURL, Accept: 'application/json' };
  const me = await page.request.get(`${apiOrigin}/api/v1/customer/me`, { headers });
  expect(me.ok()).toBeTruthy();
  expect((await me.json()).data.email).toBe(email);
  const cart = await page.request.get(`${apiOrigin}/api/v1/cart`, { headers });
  expect(cart.ok()).toBeTruthy();
  expect((await cart.json()).data.entries.map(entry => entry.quantity)).toEqual([2]);

  await receiver.fill('Khách kiểm thử');
  await page.getByLabel('Số điện thoại').fill(syntheticPhone());
  await page.getByLabel('Tỉnh / thành phố').selectOption({ label: 'Hồ Chí Minh' });
  await page.getByLabel('Phường / xã').fill('Phường kiểm thử');
  await page.getByLabel('Số nhà, tên đường').fill('1 Đường kiểm thử');
  const shipping = page.getByLabel('Phương thức giao hàng');
  await expect(shipping.locator('option')).toHaveText([
    'Chọn phương thức giao hàng', 'Giao hỏa tốc', 'Giao nội thành', 'Giao tỉnh',
  ]);
  await page.getByRole('button', { name: 'Kiểm tra đơn hàng' }).click();
  await expect(shipping).toBeFocused();
  await expect(shipping).toHaveAttribute('aria-invalid', 'true');
  await shipping.selectOption({ label: 'Giao hỏa tốc' });
  await page.getByRole('button', { name: 'Kiểm tra đơn hàng' }).click();
  await expect(page.getByRole('button', { name: 'Xác nhận đặt hàng' })).toBeVisible();
  await expect(page.getByRole('complementary', { name: 'Đơn hàng của bạn' })
    .getByText('Giao hỏa tốc', { exact: true })).toBeVisible();
  const submitted = page.waitForResponse(response => new URL(response.url()).pathname === '/api/v1/checkout'
    && response.request().method() === 'POST');
  await page.getByRole('button', { name: 'Xác nhận đặt hàng' }).click();
  const order = await submitted;
  expect(order.status()).toBe(201);
  expect((await order.json()).data).toMatchObject({ total: 200000, shipping_fee: null, shipping_method: 'express', shipping_method_label: 'Giao hỏa tốc' });
  await expect(page.getByRole('heading', { name: 'Đã nhận yêu cầu đặt hàng' })).toBeVisible();
  const orders = await page.request.get(`${apiOrigin}/api/v1/customer/orders`, { headers });
  expect(orders.ok()).toBeTruthy();
  expect((await orders.json()).meta.total).toBe(1);
});

test('cart keeps the summary and item controls usable on desktop and mobile', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto('/products/ci-e2e-product');
  await page.getByRole('button', { name: 'Thêm vào giỏ', exact: true }).click();
  await page.getByRole('link', { name: /Xem giỏ hàng/ }).click();

  const summary = page.getByRole('complementary', { name: 'Tóm tắt đơn' });
  const list = page.getByRole('region', { name: 'Sản phẩm trong giỏ' });
  const row = list.getByRole('article');
  const checkout = summary.getByRole('button', { name: 'Tiếp tục đặt hàng' });
  await expect(summary.getByRole('heading', { name: 'Tóm tắt đơn' })).toBeVisible();
  await expect(summary.getByText('Shop sẽ liên hệ xác nhận phí giao')).toBeVisible();
  await expect(row.getByRole('link', { name: 'Sản phẩm kiểm thử CI' })).toBeVisible();
  await expect(row.locator('.cart-line-total')).toContainText('100.000');
  await expect.poll(() => page.locator('.cart-layout').evaluate(layout => {
    const summaryBox = layout.querySelector('aside').getBoundingClientRect();
    const listBox = layout.querySelector('section').getBoundingClientRect();
    return listBox.right <= summaryBox.left;
  })).toBe(true);

  await page.setViewportSize({ width: 390, height: 844 });
  await expect.poll(() => page.locator('.cart-layout').evaluate(layout => {
    const summaryBox = layout.querySelector('aside').getBoundingClientRect();
    const listBox = layout.querySelector('section').getBoundingClientRect();
    return summaryBox.bottom <= listBox.top && layout.scrollWidth <= layout.clientWidth;
  })).toBe(true);
  await expect(checkout).toBeInViewport();
  await row.getByRole('button', { name: /Tăng số lượng/ }).press('Enter');
  await expect(row.locator('.cart-line-total')).toContainText('200.000');
  await expect(summary.locator('.cart-total dd')).toContainText('200.000');
  await row.getByRole('button', { name: /^Xóa/ }).click();
  await expect(page.getByRole('heading', { name: 'Giỏ hàng của bạn đang trống' })).toBeVisible();
  await expect(summary).toHaveCount(0);
});

test('authentication ignores an external checkout return target', async ({ page, baseURL }) => {
  const external = 'https://example.invalid/checkout';
  const escapedRequests = [];
  await page.route('https://example.invalid/**', route => {
    escapedRequests.push(route.request().url());
    return route.abort();
  });

  await page.goto(`/tai-khoan/dang-nhap?from=${encodeURIComponent(external)}`);
  const login = page.getByRole('region', { name: 'Đăng nhập' });
  await expect(login.getByRole('link', { name: 'Đăng ký', exact: true })).toHaveAttribute('href', '/tai-khoan/dang-ky');
  await login.getByLabel('Email', { exact: true }).fill('storefront-ci@example.test');
  await login.getByLabel('Mật khẩu', { exact: true }).fill(process.env.MYA_E2E_PASSWORD);
  await login.getByRole('button', { name: 'Đăng nhập', exact: true }).click();
  await expect(page).toHaveURL(`${baseURL}/tai-khoan`);
  expect(escapedRequests).toEqual([]);
});

test('mobile product detail shows price before the gallery and restores zoom focus', async ({ page }) => {
  await isolateCatalogGuest(page);
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/products/ci-e2e-product');

  const detail = page.getByRole('region', { name: 'Sản phẩm kiểm thử CI' });
  const heading = detail.getByRole('heading', { level: 1 });
  const rating = detail.locator('.detail-heading').getByRole('link', { name: /đánh giá được duyệt/ });
  const price = detail.locator('.detail-price');
  const gallery = detail.locator('.gallery-stage');
  const zoom = detail.getByRole('button', { name: /Phóng to ảnh/ });

  await expect(heading).toBeInViewport({ ratio: 1 });
  await expect(rating).toBeInViewport({ ratio: 1 });
  await expect(price).toBeInViewport({ ratio: 1 });
  await expect(gallery).toBeInViewport({ ratio: 0.7 });
  expect((await price.boundingBox()).y).toBeLessThan((await gallery.boundingBox()).y);
  await expect(page.getByRole('navigation', { name: 'Đường dẫn sản phẩm' }).getByRole('link')).toHaveAttribute('href', '/categories/demo-son-li');
  const description = page.getByRole('region', { name: 'Thông tin sản phẩm', exact: true });
  await expect(description.locator('.detail-story-image')).toHaveCount(0);
  await expect(description).toHaveCSS('display', 'block');

  await zoom.press('Enter');
  const dialog = page.getByRole('dialog', { name: 'Sản phẩm kiểm thử CI' });
  const close = dialog.getByRole('button', { name: 'Đóng cửa sổ' });
  await expect(close).toBeFocused();
  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(zoom).toBeFocused();

  await rating.press('Enter');
  await expect(page).toHaveURL(/#product-reviews$/);
  const reviews = page.getByRole('region', { name: 'Đánh giá sản phẩm' });
  await expect(reviews).toBeFocused();
  await expect(reviews.locator('.product-review-list')).toBeAttached({ timeout: 15_000 });
  const reviewHeading = reviews.getByRole('heading', { name: 'Đánh giá sản phẩm' });
  await expect(reviewHeading).toBeInViewport({ ratio: 1 });
  expect((await reviewHeading.boundingBox()).y).toBeGreaterThan((await page.locator('.site-header').boundingBox()).height);
});

test('product gallery controls and expandable information work with the keyboard', async ({ page }) => {
  await isolateCatalogGuest(page);
  await page.goto('/products/ci-e2e-product');
  const gallery = page.locator('.gallery-stage');
  const previous = gallery.getByRole('button', { name: 'Ảnh trước' });
  const next = gallery.getByRole('button', { name: 'Ảnh sau' });
  await expect(previous).toBeDisabled();
  const firstPhoto = gallery.getByRole('img', { name: 'Ảnh kiểm thử 1' });
  await expect.poll(() => firstPhoto.evaluate(image => image.complete && image.naturalWidth > 0)).toBe(true);
  await next.press('Enter');
  const secondPhoto = gallery.getByRole('img', { name: 'Ảnh kiểm thử 2' });
  await expect.poll(() => secondPhoto.evaluate(image => image.complete && image.naturalWidth > 0)).toBe(true);
  await expect(next).toBeDisabled();
  await expect(next).toBeFocused();

  const allPhotos = page.getByRole('button', { name: 'Xem tất cả 2 ảnh' });
  await allPhotos.press('Enter');
  const zoom = page.getByRole('dialog', { name: 'Sản phẩm kiểm thử CI' });
  await expect(zoom.getByRole('group', { name: 'Chọn ảnh sản phẩm' })).toHaveCSS('flex-direction', 'row');
  await zoom.getByRole('button', { name: /Xem ảnh 1 của/ }).click();
  await expect(zoom.getByRole('img', { name: 'Ảnh kiểm thử 1' })).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(zoom).toBeHidden();
  await expect(allPhotos).toBeFocused();
  await expect(gallery.getByRole('img', { name: 'Ảnh kiểm thử 1' })).toBeVisible();

  const details = page.getByRole('region', { name: 'Thông tin sản phẩm' });
  await expect(details.getByText('Mô tả dành cho kiểm thử.', { exact: true })).toBeVisible();
  for (const [title, text] of [
    ['Thành phần', 'Thành phần dành cho kiểm thử.'],
    ['Cách sử dụng', 'Cách dùng dành cho kiểm thử.'],
  ]) {
    const paragraph = details.getByText(text, { exact: true });
    const toggle = details.locator('summary').filter({ hasText: title });
    await expect(paragraph).toBeHidden();
    await toggle.press('Enter');
    await expect(paragraph).toBeVisible();
    await toggle.press('Enter');
    await expect(paragraph).toBeHidden();
  }
});

test('product information groups available data and expands only a long description', async ({ page }) => {
  await isolateCatalogGuest(page);
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto('/products/ci-e2e-product');

  const information = page.getByRole('region', { name: 'Thông tin sản phẩm', exact: true });
  const highlights = information.getByRole('region', { name: 'Điểm nổi bật' });
  const about = information.getByRole('region', { name: 'Giới thiệu sản phẩm' });
  const details = about.getByText('Đây là đoạn cuối chỉ xuất hiện khi mở mô tả đầy đủ.', { exact: false });
  const summary = about.getByRole('button', { name: 'Xem thêm' });

  await expect(highlights.getByText('Hiệu ứng lì')).toBeVisible();
  await expect(about.getByText('Mô tả dành cho kiểm thử.', { exact: true })).toBeVisible();
  await expect(details).toBeHidden();
  await summary.press('Enter');
  await expect(about.getByRole('button', { name: 'Thu gọn' })).toHaveAttribute('aria-expanded', 'true');
  await expect(details).toBeVisible();
  await about.getByRole('button', { name: 'Thu gọn' }).press('Enter');
  await expect(summary).toBeFocused();
  await expect(details).toBeHidden();

  // Measure both boxes in one browser evaluation: focus can still be scrolling the page.
  await expect.poll(() => about.evaluate(element => {
    const skuBox = element.querySelector('.detail-specification dd').getBoundingClientRect();
    const copyBox = element.querySelector('.detail-about-copy').getBoundingClientRect();
    return skuBox.left < copyBox.left;
  })).toBe(true);
  await page.setViewportSize({ width: 390, height: 844 });
  await expect.poll(() => about.evaluate(element => {
    const skuBox = element.querySelector('.detail-specification dd').getBoundingClientRect();
    const copyBox = element.querySelector('.detail-about-copy').getBoundingClientRect();
    return skuBox.top < copyBox.top;
  })).toBe(true);
  await expect.poll(() => information.evaluate(element => element.scrollWidth)).toBeLessThanOrEqual(390);

  await page.goto('/products/ci-catalog-1');
  await expect(information.getByText('Mô tả ngắn cho sản phẩm phân trang.', { exact: true })).toBeVisible();
  await expect(highlights).toHaveCount(0);
  await expect(information.getByRole('button', { name: 'Xem thêm' })).toHaveCount(0);
  await expect(information.locator('summary')).toHaveCount(0);
});

test('foundation comparison aligns two products and supports retry on a narrow screen', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await isolateCatalogGuest(page);
  const hydrationErrors = [];
  const recordHydrationError = message => {
    if (/hydration|server rendered HTML|Minified React error #(?:418|423|425)\b/i.test(message)) {
      hydrationErrors.push(message);
    }
  };
  page.on('console', message => {
    if (message.type() === 'error') recordHydrationError(message.text());
  });
  page.on('pageerror', error => recordHydrationError(error.message));
  await page.goto('/products/ci-foundation-base');
  const trigger = page.getByRole('button', { name: 'So sánh với Kem nền kiểm thử B' });
  await expect(trigger).toBeVisible();
  const relatedFavorite = page.getByRole('button', { name: 'Đăng nhập để lưu yêu thích Kem nền kiểm thử B' });
  await expect(relatedFavorite).toBeEnabled();
  expect(hydrationErrors).toEqual([]);

  let failOnce = true;
  await page.route(url => url.pathname === '/api/v1/products/ci-foundation-alternative', route => {
    if (!failOnce) return route.continue();
    failOnce = false;
    return route.abort();
  });
  await trigger.press('Enter');
  const dialog = page.getByRole('dialog', { name: 'So sánh sản phẩm' });
  await expect(dialog.getByRole('alert')).toContainText('Chưa tải được thông tin so sánh');
  await dialog.getByRole('button', { name: 'Thử lại' }).press('Enter');
  const table = dialog.getByRole('table');
  await expect(table.getByRole('columnheader', { name: /Kem nền kiểm thử A/ })).toBeVisible();
  await expect(table.getByRole('columnheader', { name: /Kem nền kiểm thử B/ })).toBeVisible();
  await expect(table.getByRole('row', { name: /Giá/ })).toContainText('160.000');
  await expect(table.getByRole('row', { name: /Độ che phủ/ })).toContainText('Chưa cập nhật');
  await expect(table.getByRole('row', { name: /Độ che phủ/ })).toContainText('Trung bình');
  await expect(table.getByRole('row', { name: /Dung tích/ })).toHaveCount(0);
  await expect(table.getByRole('link', { name: 'Chọn phiên bản Kem nền kiểm thử B' }))
    .toHaveAttribute('href', '/products/ci-foundation-alternative');
  expect(await dialog.evaluate(element => element.scrollWidth)).toBeLessThanOrEqual(390);
  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(trigger).toBeFocused();

  await page.goto('/products/ci-e2e-product');
  await expect(page.getByRole('button', { name: /So sánh với/ })).toHaveCount(0);
});


test('a single-variant product shows its version without a selector', async ({ page }) => {
  await isolateCatalogGuest(page);
  await page.goto('/products/ci-catalog-1');

  const detail = page.getByRole('region', { name: 'Sản phẩm phân trang CI 1' });
  await expect(detail.getByText('Phiên bản Mặc định', { exact: true })).toBeVisible();
  await expect(detail.getByRole('group', { name: /Chọn phiên bản/ })).toHaveCount(0);
  await expect(detail.getByText('Phiên bản này tạm hết hàng.', { exact: true })).toBeVisible();
  await expect(detail.getByRole('button', { name: 'Thêm vào giỏ', exact: true })).toBeDisabled();
});

test('product detail keeps variant selection and Laravel rejects invalid cart quantities', async ({ page, baseURL }) => {
  await isolateCatalogGuest(page);
  const apiOrigin = `http://localhost:${process.env.MYA_E2E_API_PORT || '8080'}`;
  const headers = { Origin: baseURL, Accept: 'application/json' };
  const response = await page.request.get(`${apiOrigin}/api/v1/products/ci-e2e-product`, { headers });
  expect(response.ok()).toBeTruthy();
  const { data: product } = await response.json();
  const red = product.variants.find(variant => variant.sku === 'CI-E2E-RED');
  const out = product.variants.find(variant => variant.sku === 'CI-E2E-OUT');

  await page.goto(`/products/ci-e2e-product?variant=${product.variants.find(variant => variant.sku === 'CI-E2E-01').id}`);
  const detail = page.getByRole('region', { name: product.name, exact: true });
  const price = detail.locator('.detail-price strong:visible');
  const specification = page.getByRole('region', { name: 'Thông tin sản phẩm', exact: true });
  const skuRow = specification.locator('.detail-specification > div').filter({
    has: page.getByText('Mã SKU', { exact: true }),
  });
  const sku = skuRow.locator('dd:visible');
  const redButton = page.getByRole('button', { name: 'Đỏ gạch', exact: true });
  const buy = page.getByRole('button', { name: 'Thêm vào giỏ', exact: true });
  const quantity = page.getByRole('status', { name: 'Số lượng thêm', exact: true });
  const stockError = 'SKU ngừng bán hoặc không đủ tồn hiện tại.';
  const itemUrl = id => `${apiOrigin}/api/v1/cart/items/${id}?summary=1`;

  await redButton.press('Enter');
  await expect(redButton).toHaveAttribute('aria-pressed', 'true');
  await expect(page).toHaveURL(url => url.searchParams.get('variant') === red.id);
  await expect(page.getByRole('status').filter({ hasText: 'Đã chọn Đỏ gạch' })).toHaveCount(1);
  await expect(price).toHaveText(/119\.000/);
  await expect(sku).toHaveText(red.sku);
  await page.reload();
  await expect(redButton).toHaveAttribute('aria-pressed', 'true');
  await expect(price).toHaveText(/119\.000/);
  await expect(sku).toHaveText(red.sku);

  await page.getByRole('button', { name: 'Cam đào', exact: true }).press('Enter');
  await expect(buy).toBeDisabled();
  await expect(page.getByText(/Phiên bản này tạm hết hàng/)).toBeVisible();

  const csrf = await page.request.get(`${apiOrigin}/sanctum/csrf-cookie`, { headers });
  expect(csrf.status()).toBe(204);
  const cookies = await page.context().cookies(apiOrigin);
  const token = cookies.find(cookie => cookie.name === 'MYA-XSRF-TOKEN');
  const writeHeaders = { ...headers, 'X-XSRF-TOKEN': decodeURIComponent(token.value) };
  for (const [variant, count] of [[out, 1], [red, 1000]]) {
    const rejected = await page.request.put(itemUrl(variant.id), { headers: writeHeaders, data: { quantity: count } });
    expect(rejected.status()).toBe(422);
    const { errors } = await rejected.json();
    expect(errors.quantity.length).toBeGreaterThan(0);
    if (variant === out) expect(errors.quantity).toContain(stockError);
  }

  await redButton.press('Enter');
  await expect(buy).toBeEnabled();
  const increase = page.getByRole('button', { name: 'Tăng số lượng thêm' });
  await increase.click();
  await increase.click();
  await expect(quantity).toHaveText('3');
  const put = response => response.url() === itemUrl(red.id) && response.request().method() === 'PUT';
  const failed = page.waitForResponse(put);
  await buy.click();
  expect((await failed).status()).toBe(422);
  await expect(page.locator('.detail-purchase .cart-help').filter({ hasText: stockError })).toBeVisible();

  await page.getByRole('button', { name: 'Giảm số lượng thêm' }).click();
  const saved = page.waitForResponse(put);
  await buy.click();
  const success = await saved;
  expect(success.status()).toBe(200);
  expect((await success.json()).data.entries).toEqual([{ variantId: red.id, quantity: 2 }]);
  await expect(page.getByRole('link', { name: /Xem giỏ hàng/ })).toBeVisible();
  const cleanup = await page.request.delete(itemUrl(red.id), { headers: writeHeaders });
  expect(cleanup.ok()).toBeTruthy();
});

test('quick view adds the selected SKU and quantity and restores focus when closed', async ({ page, baseURL }) => {
  await isolateCatalogGuest(page);
  await page.setViewportSize({ width: 1440, height: 1000 });
  const apiOrigin = `http://localhost:${process.env.MYA_E2E_API_PORT || '8080'}`;
  const headers = { Origin: baseURL, Accept: 'application/json' };
  const productResponse = await page.request.get(`${apiOrigin}/api/v1/products/ci-e2e-product`, { headers });
  expect(productResponse.ok()).toBeTruthy();
  const { data: product } = await productResponse.json();
  const red = product.variants.find(variant => variant.sku === 'CI-E2E-RED');
  const itemUrl = `${apiOrigin}/api/v1/cart/items/${red.id}?summary=1`;

  await page.goto(`/search?q=${encodeURIComponent(product.name)}`);
  const open = page.getByRole('button', { name: `Xem nhanh ${product.name}`, exact: true });
  await open.press('Enter');
  const dialog = page.getByRole('dialog', { name: product.name, exact: true });
  await expect(dialog.getByRole('button', { name: 'Đóng cửa sổ' })).toBeFocused();
  const buy = dialog.getByRole('button', { name: 'Thêm vào giỏ', exact: true });
  await dialog.getByRole('button', { name: /Cam đào/ }).click();
  await expect(buy).toBeDisabled();
  await expect(dialog.getByText('Tạm hết hàng', { exact: true })).toBeVisible();

  const pickRed = dialog.getByRole('button', { name: 'Đỏ gạch', exact: true });
  await pickRed.click();
  await expect(pickRed).toHaveAttribute('aria-pressed', 'true');
  await expect(dialog.locator('.product-price strong')).toHaveText(/119\.000/);
  await expect(dialog.getByRole('link', { name: /Xem chi tiết sản phẩm/ })).toHaveAttribute('href', `/products/${product.slug}?variant=${red.id}`);
  await dialog.getByRole('button', { name: 'Tăng số lượng thêm' }).click();
  const saved = page.waitForResponse(response => response.url() === itemUrl && response.request().method() === 'PUT');
  await buy.click();
  const success = await saved;
  expect(success.status()).toBe(200);
  expect((await success.json()).data.entries).toEqual([{ variantId: red.id, quantity: 2 }]);
  await expect(dialog.getByRole('link', { name: /Xem giỏ hàng/ })).toHaveAttribute('href', '/gio-hang');

  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(open).toBeFocused();
  const csrf = await success.request().headerValue('x-xsrf-token');
  const cleanup = await page.request.delete(itemUrl, { headers: { ...headers, 'X-XSRF-TOKEN': csrf } });
  expect(cleanup.ok()).toBeTruthy();
});

test('home remembers recently viewed products in recency order without duplicates', async ({ page, baseURL }) => {
  await isolateCatalogGuest(page);
  await page.setViewportSize({ width: 390, height: 844 });
  const apiOrigin = `http://localhost:${process.env.MYA_E2E_API_PORT || '8080'}`;
  const headers = { Origin: baseURL, Accept: 'application/json' };
  const [catalogResponse, homeResponse] = await Promise.all([
    page.request.get(`${apiOrigin}/api/v1/products?per_page=48`, { headers }),
    page.request.get(`${apiOrigin}/api/v1/storefront`, { headers }),
  ]);
  expect(catalogResponse.ok()).toBeTruthy();
  expect(homeResponse.ok()).toBeTruthy();
  const { data: catalog } = await catalogResponse.json();
  const { data: { products: featured } } = await homeResponse.json();
  const outsideHome = catalog.find(product => !featured.some(item => item.slug === product.slug));
  const other = featured.find(product => product.slug !== outsideHome?.slug);
  expect(outsideHome).toBeDefined();
  expect(other).toBeDefined();

  await page.goto('/');
  const history = page.getByRole('region', { name: 'Đã xem gần đây', exact: true });
  await expect(history).toHaveCount(0);

  for (const product of [outsideHome, other, outsideHome]) {
    await page.goto(`/products/${product.slug}`);
    await page.getByRole('button', { name: /Phóng to ảnh/ }).press('Enter');
    await expect(page.getByRole('dialog')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.getByRole('dialog')).toBeHidden();
  }

  const loadedProduct = page.waitForResponse(response => response.url() === `${apiOrigin}/api/v1/products/${outsideHome.slug}`);
  await page.goto('/');
  expect((await loadedProduct).ok()).toBeTruthy();
  const names = [outsideHome.name, other.name];
  await expect(history.getByRole('heading', { level: 3 })).toHaveText(names);
  const productLink = history.getByRole('link', { name: names[0], exact: true });
  expect(await productLink.getAttribute('href')).toContain(`/products/${outsideHome.slug}?variant=`);
  await page.reload();
  await expect(history.getByRole('heading', { level: 3 })).toHaveText(names);
});

test('desktop home scroll controls move the featured product row and return to the start', async ({ page }) => {
  await isolateCatalogGuest(page);
  await page.setViewportSize({ width: 1440, height: 1000 });
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.goto('/');

  const row = page.getByRole('region', { name: 'Gợi ý dành cho bạn', exact: true });
  const track = row.getByRole('region', { name: 'Sản phẩm gợi ý có thể cuộn ngang' });
  const previous = row.getByRole('button', { name: 'Sản phẩm gợi ý trước', exact: true });
  const next = row.getByRole('button', { name: 'Sản phẩm gợi ý tiếp theo', exact: true });

  await expect(previous).toBeDisabled();
  await expect(next).toBeEnabled();
  await next.press('Enter');
  await expect.poll(() => track.evaluate(element => element.scrollLeft)).toBeGreaterThan(0);
  await expect(next).toBeFocused();
  await expect(previous).toBeEnabled();
  await previous.press('Enter');
  await expect.poll(() => track.evaluate(element => element.scrollLeft)).toBe(0);
  await expect(previous).toBeDisabled();
});

test('mobile home exposes featured products and restores focus after closing categories', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.goto('/');

  const header = page.locator('.site-header');
  const mobileNav = header.getByRole('navigation', { name: 'Danh mục chính' });
  const categories = mobileNav.getByRole('button', { name: 'Danh mục', exact: true });
  await expect(mobileNav.getByRole('link', { name: 'Tất cả sản phẩm' })).toHaveAttribute('href', '/products');
  await expect(mobileNav.getByRole('link', { name: 'Ưu đãi' })).toHaveAttribute('href', '/products?sale=1');
  await categories.press('Enter');
  await expect(page.getByRole('dialog', { name: 'Khám phá Mya' })).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(categories).toBeFocused();

  const campaigns = page.getByRole('region', { name: 'Khám phá sản phẩm và ưu đãi' });
  await expect(campaigns.getByRole('link', { name: 'Xem sản phẩm' })).toHaveAttribute('href', '/products');
  const featured = page.getByRole('region', { name: 'Gợi ý dành cho bạn' });
  await expect(page.getByRole('heading', { name: 'Mua sắm theo danh mục' })).toBeVisible();
  expect(await featured.evaluate(section =>
    Boolean(section.compareDocumentPosition(document.querySelector('#categories')) & Node.DOCUMENT_POSITION_FOLLOWING)
  )).toBeTruthy();
  await featured.getByRole('heading', { level: 2 }).scrollIntoViewIfNeeded();
  await expect(featured.getByRole('heading', { level: 2 })).toBeInViewport();
  const firstCard = featured.getByRole('article').first();
  await firstCard.scrollIntoViewIfNeeded();
  await expect(firstCard.getByRole('heading', { level: 3 })).toBeInViewport();
  await expect(firstCard.locator('.product-price')).toBeInViewport();
  await expect(featured.getByRole('link', { name: 'Xem tất cả sản phẩm' })).toHaveAttribute('href', '/products');

  await firstCard.getByRole('button', { name: /^Đăng nhập để lưu yêu thích/ }).click();
  await expect(page).toHaveURL(/\/tai-khoan\/dang-nhap$/);
});

test('customer logs in, adds a SKU and receives one order for simultaneous checkout submissions', async ({ page }) => {
  await page.goto('/tai-khoan/dang-nhap');
  const login = page.getByRole('region', { name: 'Đăng nhập' });
  await login.getByLabel('Email', { exact: true }).fill('storefront-ci@example.test');
  const password = login.getByLabel('Mật khẩu', { exact: true });
  await password.fill('wrong-ci-password');
  await login.getByRole('button', { name: 'Đăng nhập', exact: true }).click();
  await expect(login.getByRole('alert')).toHaveText('Email hoặc mật khẩu không đúng.');
  await expect(password).toBeFocused();
  await expect(login.getByLabel('Email', { exact: true })).not.toHaveAttribute('aria-invalid', 'true');
  await password.fill(process.env.MYA_E2E_PASSWORD);
  await login.getByRole('button', { name: 'Đăng nhập', exact: true }).click();
  await expect(page).toHaveURL(/\/tai-khoan$/);

  await page.goto('/products/ci-e2e-product');
  await expect(page.getByRole('heading', { name: 'Sản phẩm kiểm thử CI', exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Thêm vào giỏ', exact: true }).click();
  await page.getByRole('link', { name: 'Xem giỏ hàng' }).click();
  await expect(page.getByRole('heading', { name: 'Sản phẩm kiểm thử CI', exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Tiếp tục đặt hàng' }).click();

  await page.getByLabel('Họ và tên người nhận').fill('Khách kiểm thử CI');
  await page.getByLabel('Số điện thoại').fill(syntheticPhone());
  await page.getByLabel('Tỉnh / thành phố').selectOption({ label: 'Hồ Chí Minh' });
  await page.getByLabel('Phường / xã').fill('Phường kiểm thử');
  await page.getByLabel('Số nhà, tên đường').fill('1 Đường kiểm thử');
  await page.getByLabel('Phương thức giao hàng').selectOption({ label: 'Giao nội thành' });
  await page.getByRole('button', { name: 'Kiểm tra đơn hàng' }).click();

  let submissions;
  await page.route('**/api/v1/checkout', async route => {
    if (route.request().method() !== 'POST') return route.continue();
    const [first, second] = await Promise.all([route.fetch(), route.fetch()]);
    submissions = await Promise.all([first, second].map(async response => ({
      status: response.status(),
      id: response.ok() ? (await response.json()).data.id : null,
    })));
    await route.fulfill({ response: first });
  });
  await page.getByRole('button', { name: 'Xác nhận đặt hàng' }).click();
  await expect.poll(() => submissions?.map(result => result.status)).toEqual([201, 201]);
  expect(submissions[0].id).toBeTruthy();
  expect(submissions[1].id).toBe(submissions[0].id);
  await expect(page.getByRole('heading', { name: 'Đã nhận yêu cầu đặt hàng' })).toBeVisible();

  const apiPort = process.env.MYA_E2E_API_PORT || '8080';
  const orders = await page.request.get(`http://localhost:${apiPort}/api/v1/customer/orders`, {
    headers: { Origin: new URL(page.url()).origin, Accept: 'application/json' },
  });
  expect(orders.ok()).toBeTruthy();
  const history = await orders.json();
  expect(history.meta.total).toBe(1);
  expect(history.data[0].id).toBe(submissions[0].id);
});


test('retired articles and consultation are unavailable while store policies remain accessible', async ({ page }) => {
  await isolateCatalogGuest(page);
  await page.goto('/gioi-thieu');
  await expect(page.getByRole('link', { name: /xem chính sách giao hàng/i })).toBeVisible();
  await expect(page.locator('a[href^="/bai-viet"], a[href^="/lien-he"]')).toHaveCount(0);

  for (const path of ['/bai-viet', '/bai-viet/previous-article', '/lien-he']) {
    expect((await page.goto(path))?.status()).toBe(404);
  }
  for (const [path, title] of [
    ['/chinh-sach-giao-hang', 'Chính sách giao hàng'],
    ['/chinh-sach-doi-tra', 'Chính sách đổi trả'],
  ]) {
    expect((await page.goto(path))?.status()).toBe(200);
    await expect(page.getByRole('heading', { name: title, exact: true, level: 1 })).toBeVisible();
  }
});
