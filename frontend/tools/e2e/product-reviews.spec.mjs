import { expect } from '@playwright/test';
import { test } from './isolated-test.mjs';

// Review UI checks. Review and account responses are mocked, so nothing is written to the database or storage.
const slug = 'ci-e2e-product';
const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j9e0AAAAASUVORK5CYII=', 'base64');
const reviewId = n => `00000000-0000-4000-8000-${String(n).padStart(12, '0')}`;
const reviews = Array.from({ length: 12 }, (_, index) => {
  const n = index + 1;
  const photos = n % 3 === 1 ? 3 : n % 3 === 2 ? 1 : 0;
  return {
    id: reviewId(n), rating: 1 + (n % 5), content: `Nhận xét số ${n}`, admin_reply: n === 1 ? 'Cảm ơn bạn đã ủng hộ shop' : null,
    created_at: new Date(Date.UTC(2026, 10, 1) - n * 86_400_000).toISOString(), author: 'Khách đã mua hàng',
    images: Array.from({ length: photos }, (_, k) => `products/${slug}/reviews/${reviewId(n)}/images/${k}`),
  };
});

async function mockReviews(page) {
  await page.route('**/api/v1/products/*/reviews?*', route => {
    const number = Number(new URL(route.request().url()).searchParams.get('page') || 1);
    return route.fulfill({ json: { data: reviews.slice((number - 1) * 10, number * 10), meta: { page: number, last_page: 2, total: 12, per_page: 10 } } });
  });
  await page.route('**/api/v1/products/*/reviews/*/images/*', route => route.fulfill({ body: png, contentType: 'image/png' }));
}

async function mockCustomer(page) {
  await page.route('**/api/v1/customer/me', route => route.fulfill({ json: { data: { id: '1', name: 'Khách kiểm thử', email: 'review@example.test', phone: null, email_verified: true, orders_count: 1, addresses_count: 0, wishlist_count: 0 } } }));
  await page.route('**/api/v1/customer/wishlist*', route => route.fulfill({ json: { data: { ids: [], products: [] } } }));
}

async function openReviews(page) {
  await page.goto(`/products/${slug}`);
  // Role queries ignore the hidden copy of the page that Next streaming leaves in the DOM.
  await page.getByRole('region', { name: 'Đánh giá sản phẩm' }).scrollIntoViewIfNeeded();
}

test('review list scrolls, previews photos on hover and opens the full review', async ({ page }) => {
  await mockReviews(page);
  await openReviews(page);
  const list = page.getByRole('region', { name: /Danh sách đánh giá/ });
  await expect(list.locator('.product-review-card')).toHaveCount(10);
  // About four reviews fit; the rest scroll inside the list.
  const box = await list.boundingBox();
  expect(box.height).toBeLessThan(560);
  expect(await list.evaluate(element => element.scrollHeight > element.clientHeight)).toBe(true);

  // The first review with photos is previewed until another review is pointed at.
  const preview = page.locator('.review-preview');
  await expect(preview.locator('.review-preview-main img')).toHaveAttribute('alt', /đánh giá 2 sao/);
  await expect(preview.locator('.review-preview-thumbs li')).toHaveCount(2);
  const second = list.locator('.product-review-card').nth(1);
  await second.hover();
  await expect(preview.locator('.review-preview-main img')).toHaveAttribute('alt', /đánh giá 3 sao/);
  await expect(preview.locator('.review-preview-thumbs li')).toHaveCount(0);
  await list.locator('.product-review-card').nth(2).hover();
  await expect(preview.getByText('Đánh giá này không có ảnh.')).toBeVisible();

  // Clicking a review opens its details; Escape returns to the list.
  await second.click();
  const dialog = page.getByRole('dialog');
  await expect(dialog).toContainText('Nhận xét số 2');
  await expect(dialog.locator('.review-modal-photos img')).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();

  // Scrolling to the end loads the next page once.
  await list.evaluate(element => { element.scrollTop = element.scrollHeight; });
  await expect(list.locator('.product-review-card')).toHaveCount(12);
});

test('guest is sent to sign in and comes back to the product', async ({ page }) => {
  await mockReviews(page);
  await openReviews(page);
  const login = page.getByRole('link', { name: 'Đăng nhập để viết đánh giá' });
  await expect(login).toHaveAttribute('href', `/tai-khoan/dang-nhap?from=${encodeURIComponent(`/products/${slug}`)}`);
  await page.getByRole('button', { name: 'Viết đánh giá', exact: true }).first().click();
  await expect(page).toHaveURL(new RegExp(`/tai-khoan/dang-nhap\\?from=${encodeURIComponent(`/products/${slug}`)}$`));
});

test('customer attaches up to three photos and submits the review', async ({ page }) => {
  await mockReviews(page);
  await mockCustomer(page);
  const orderId = '11111111-1111-4111-8111-111111111111';
  await page.route('**/api/v1/customer/products/*/reviewable-orders', route => route.fulfill({ json: { data: [{ id: orderId, order_code: 'MYA-E2E', delivered_at: null }], meta: { purchased: 1 } } }));
  let posted;
  await page.route('**/api/v1/customer/orders/*/reviews', route => {
    posted = { url: route.request().url(), body: route.request().postDataBuffer().toString('latin1') };
    return route.fulfill({ status: 201, json: { message: 'Đã nhận đánh giá của bạn.' } });
  });
  await openReviews(page);
  await page.getByRole('button', { name: 'Viết đánh giá', exact: true }).first().click();
  const dialog = page.getByRole('dialog', { name: 'Đánh giá sản phẩm' });
  await expect(dialog.getByText('Bạn chấm mấy sao?')).toBeVisible();
  await dialog.getByLabel('4 sao').check();
  await dialog.getByLabel(/Chia sẻ trải nghiệm/).fill('Màu đẹp, bám tốt');
  const photo = name => ({ name, mimeType: 'image/png', buffer: png });
  await dialog.locator('.review-photo-add input').setInputFiles([photo('a.png'), photo('b.png'), photo('c.png'), photo('d.png')]);
  await expect(dialog.locator('.review-photos li img')).toHaveCount(3);
  await expect(dialog.getByRole('alert')).toContainText('tối đa 3 ảnh');
  await dialog.getByRole('button', { name: 'Bỏ ảnh 3' }).click();
  await expect(dialog.locator('.review-photos li img')).toHaveCount(2);

  await dialog.getByRole('button', { name: 'Gửi đánh giá' }).click();
  await expect(dialog.getByRole('status')).toContainText('Đã nhận đánh giá của bạn.');
  expect(posted.url).toContain(`/customer/orders/${orderId}/reviews`);
  expect(posted.body.match(/name="images\[\]"/g)).toHaveLength(2);
  expect(posted.body).toContain('name="rating"');
  expect(posted.body).toContain('name="product_id"');
  expect(posted.body).toContain('name="content"');
});

test('customer without a delivered purchase is told why they cannot review', async ({ page }) => {
  await mockReviews(page);
  await mockCustomer(page);
  await page.route('**/api/v1/customer/products/*/reviewable-orders', route => route.fulfill({ json: { data: [], meta: { purchased: 0 } } }));
  await openReviews(page);
  await page.getByRole('button', { name: 'Viết đánh giá', exact: true }).first().click();
  await expect(page.getByRole('dialog')).toContainText('Chỉ khách đã nhận hàng mới đánh giá được');
  await expect(page.getByRole('dialog').getByRole('button', { name: 'Gửi đánh giá' })).toHaveCount(0);
});
