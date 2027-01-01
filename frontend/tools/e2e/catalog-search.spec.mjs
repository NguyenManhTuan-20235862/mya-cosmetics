import { expect } from '@playwright/test';
import { test } from './isolated-test.mjs';
import { isolateCatalogGuest } from './catalog-guest.mjs';

test.beforeEach(async ({ page }) => { await isolateCatalogGuest(page); });

for (const start of ['/products', '/search?q=S%E1%BA%A3n+ph%E1%BA%A9m']) {
  test(`updates search results from ${start}`, async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(start);

    const results = page.getByRole('region', { name: 'Danh sách sản phẩm' });
    const first = results.getByRole('heading', { level: 3 }).first();
    const originalCount = await results.getByRole('status').innerText();
    const query = await first.innerText();
    const search = page.getByRole('search').getByRole('combobox', { name: 'Tìm sản phẩm, thương hiệu hoặc mã SKU' });
    await search.fill(query);
    await expect(search).toHaveAttribute('aria-expanded', 'true');
    await expect(search).not.toHaveAttribute('aria-activedescendant', /.+/);
    await search.press('Enter');

    await expect(page).toHaveURL(url => url.pathname === '/search' && url.searchParams.get('q') === query);
    await expect(results.getByRole('heading', { name: query, exact: true })).toBeVisible();
    await expect(results.getByRole('status')).not.toHaveText(originalCount);
  });
}
