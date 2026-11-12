import { expect, test } from '@playwright/test';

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

  await page.getByRole('link', { name: /Tìm theo danh mục/ }).press('Enter');
  const categoryHeading = page.getByRole('heading', { name: 'Danh mục', exact: true });
  await expect.poll(async () => (await categoryHeading.boundingBox()).y - (await header.boundingBox()).height)
    .toBeGreaterThan(0);

  await page.getByRole('link', { name: 'Khám phá sản phẩm', exact: true }).first().press('Enter');
  const featured = page.getByRole('region', { name: 'Sản phẩm nổi bật' });
  await expect(featured.getByRole('heading', { level: 2 })).toBeInViewport();
  const firstCard = featured.getByRole('article').first();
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
  await page.getByLabel('Số điện thoại').fill('0901234567');
  await page.getByLabel('Tỉnh / thành phố').selectOption({ label: 'Hồ Chí Minh' });
  await page.getByLabel('Phường / xã').fill('Phường kiểm thử');
  await page.getByLabel('Số nhà, tên đường').fill('1 Đường kiểm thử');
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
