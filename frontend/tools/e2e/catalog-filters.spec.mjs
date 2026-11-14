import { expect } from '@playwright/test';
import { test } from './isolated-test.mjs';
import { isolateCatalogGuest } from './catalog-guest.mjs';

test.beforeEach(async ({ page }) => { await isolateCatalogGuest(page); });

for (const path of ['/categories/demo-son-li', '/products']) {
  test(`keeps catalog results in sync through apply, reload, clear and Back on ${path}`, async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.goto(path);

    const results = page.getByRole('region', { name: 'Danh sách sản phẩm' });
    const count = results.getByRole('status');
    const filter = results.getByRole('button', { name: 'Bộ lọc', exact: true });
    const dialog = page.getByRole('dialog', { name: 'Bộ lọc sản phẩm' });
    const minimum = '999999999';
    const hasFilter = url => url.pathname === path && url.searchParams.get('min') === minimum;
    const withoutFilter = url => url.pathname === path && !url.searchParams.has('min');

    await expect(count).toHaveText(/^[1-9]\d* sản phẩm$/);
    const originalCount = await count.innerText();
    await filter.click();
    await dialog.getByLabel('Từ', { exact: true }).fill(minimum);
    await dialog.getByRole('button', { name: /Áp dụng bộ lọc/ }).click();
    await expect(page).toHaveURL(hasFilter);
    await expect(count).toHaveText('0 sản phẩm');
    await expect(dialog).toBeHidden();
    await expect(results).toBeFocused();

    await page.reload();
    await expect(page).toHaveURL(hasFilter);
    await expect(count).toHaveText('0 sản phẩm');

    await filter.click();
    await expect(dialog.getByLabel('Từ', { exact: true })).toHaveValue(minimum);
    await dialog.getByRole('button', { name: 'Xóa bộ lọc', exact: true }).click();
    await expect(page).toHaveURL(withoutFilter);
    await expect(count).toHaveText(originalCount);
    await expect(dialog).toBeHidden();
    await expect(results).toBeFocused();

    await page.goBack();
    await expect(page).toHaveURL(hasFilter);
    await expect(count).toHaveText('0 sản phẩm');
    await expect(dialog).toBeHidden();
  });

  test(`paginates within the catalog query on ${path}`, async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(`${path}?min=1`);

    const results = page.getByRole('region', { name: 'Danh sách sản phẩm' });
    const pagination = results.getByRole('navigation', { name: 'Phân trang sản phẩm' });
    const first = results.getByRole('heading', { level: 3 }).first();
    const firstName = await first.innerText();
    await pagination.getByRole('link', { name: 'Trang 2', exact: true }).click();

    await expect(page).toHaveURL(url => url.pathname === path
      && url.searchParams.get('min') === '1' && url.searchParams.get('page') === '2');
    await expect(pagination.getByRole('link', { name: 'Trang 2', exact: true })).toHaveAttribute('aria-current', 'page');
    await expect(first).not.toHaveText(firstName);
    await expect(results).toBeFocused();
  });

  test(`sorts within the catalog query on ${path}`, async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(`${path}?min=1&page=2`);

    const results = page.getByRole('region', { name: 'Danh sách sản phẩm' });
    const sort = results.getByLabel('Sắp xếp');
    await sort.selectOption('price-desc');

    await expect(page).toHaveURL(url => url.pathname === path
      && url.searchParams.get('min') === '1' && url.searchParams.get('sort') === 'price-desc'
      && !url.searchParams.has('page'));
    await expect(sort).toHaveValue('price-desc');
    const prices = results.locator('.product-price strong');
    await expect(prices).toHaveCount(12);
    const values = (await prices.allTextContents()).map(text => Number(text.replace(/\D/g, '')));
    expect(new Set(values).size).toBeGreaterThan(1);
    expect(values).toEqual([...values].sort((a, b) => b - a));
    await expect(results).toBeFocused();
  });
}

test('loads the catalog document when opening offers from the same route', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/products');

  const footer = page.getByRole('navigation', { name: 'Khám phá cuối trang' });
  const documentRequest = page.waitForRequest(request => request.isNavigationRequest()
    && request.method() === 'GET' && new URL(request.url()).searchParams.get('sale') === '1');
  await footer.getByRole('link', { name: 'Giá ưu đãi', exact: true }).click();
  await documentRequest;
  await expect(page).toHaveURL(url => url.pathname === '/products' && url.searchParams.get('sale') === '1');
  await expect(page.getByRole('region', { name: 'Danh sách sản phẩm' })).toBeFocused();
});

test('shows an inverted price range beside both fields when opening a catalog URL', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/categories/demo-son-li?min=300000&max=100000');

  const dialog = page.getByRole('dialog', { name: 'Bộ lọc sản phẩm' });
  const message = 'Giá tối thiểu không được lớn hơn giá tối đa.';
  for (const [label, value] of [['Từ', '300000'], ['Đến', '100000']]) {
    const field = dialog.getByLabel(label, { exact: true });
    await expect(field).toHaveValue(value);
    await expect(field).toHaveAttribute('aria-invalid', 'true');
    await expect(field).toHaveAccessibleDescription(message);
  }
  await expect(dialog.getByRole('alert')).toHaveText(message);
});

test('catalog API rejects an inverted price range with a field error', async ({ request }) => {
  const apiPort = process.env.MYA_E2E_API_PORT || '8080';
  const response = await request.get(`http://localhost:${apiPort}/api/v1/products?min=300000&max=100000`, {
    headers: { Accept: 'application/json' },
  });

  expect(response.status()).toBe(422);
  expect((await response.json()).errors.min).toContain('Giá tối thiểu không được lớn hơn giá tối đa.');
});
