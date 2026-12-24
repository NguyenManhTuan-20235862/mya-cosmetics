import { randomInt, randomUUID } from 'node:crypto';
import { expect } from '@playwright/test';
import { test } from './isolated-test.mjs';
import { readFile } from 'node:fs/promises';

async function auditAccount(page, label) {
  const axePath = process.env.MYA_E2E_AXE_PATH;
  if (!axePath) return;
  const cdp = await page.context().newCDPSession(page);
  try {
    await cdp.send('Page.setBypassCSP', { enabled: true });
    await page.addScriptTag({ content: await readFile(axePath, 'utf8') });
    const results = await page.evaluate(async () => {
      const { violations, incomplete } = await axe.run({ runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'] } });
      return { violations: violations.map(rule => [rule.id, rule.nodes.map(node => node.target)]), incomplete: incomplete.map(rule => rule.id) };
    });
    console.log('Account axe:', page.viewportSize().width, label, JSON.stringify(results));
    expect(results.violations).toEqual([]);
  } finally {
    await cdp.send('Page.setBypassCSP', { enabled: false });
    await cdp.detach();
  }
}

test.beforeEach(async ({ page }, testInfo) => {
  let requests = 0;
  const count = request => { if (new URL(request.url()).pathname.startsWith('/api/v1/')) requests++; };
  page.on('request', count);
  if (process.env.MYA_E2E_CPU_THROTTLE === '4') {
    testInfo.setTimeout(120_000);
    const cdp = await page.context().newCDPSession(page);
    await cdp.send('Emulation.setCPUThrottlingRate', { rate: 4 });
  }
  testInfo.annotations.push({ type: 'quota', description: 'API request counts printed by each account test' });
  page.once('close', () => console.log('Browser API requests:', testInfo.title, requests));
});

test('account entry points return a guest to the requested section', async ({ page }) => {
  const browserErrors = [];
  page.on('pageerror', error => browserErrors.push(error.message));
  await page.setViewportSize({ width: 390, height: 844 });
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.goto('/tai-khoan/xac-minh-email');
  await expect(page.getByRole('region', { name: 'Xác minh email', exact: true }).getByRole('alert'))
    .toHaveText('Liên kết xác minh không đầy đủ. Hãy mở lại liên kết trong email.');
  await page.goto('/tai-khoan');

  const main = page.getByRole('main');
  const menu = main.getByRole('navigation', { name: 'Điều hướng tài khoản' });
  const entry = main.getByRole('region', { name: 'Truy cập tài khoản' });
  await expect(main.getByRole('heading', { name: 'Góc riêng của bạn.', level: 1 })).toBeVisible();
  await expect(menu.getByRole('link', { name: 'Tổng quan' })).toHaveAttribute('aria-current', 'page');
  await expect(entry.getByRole('link', { name: 'Đăng nhập', exact: true })).toHaveAttribute('href', '/tai-khoan/dang-nhap');
  const createAccount = entry.getByRole('link', { name: 'Tạo tài khoản' });
  await expect(createAccount).toHaveCSS('font-size', '14px');
  const createAccountBox = await createAccount.boundingBox();
  expect(createAccountBox.height).toBeGreaterThanOrEqual(44);
  console.log('Create account target:', { width: createAccountBox.width, height: createAccountBox.height });
  await createAccount.click();
  await expect(page.getByRole('region', { name: 'Đăng ký', exact: true })).toBeVisible();

  const email = `account-${randomUUID()}@example.test`;
  const password = randomUUID();
  const sections = [
    ['don-hang', 'Đơn hàng của tôi', /theo dõi đơn hàng/, 'Chưa có đơn hàng'],
    ['dia-chi', 'Sổ địa chỉ', /quản lý địa chỉ nhận hàng/, 'Chưa lưu địa chỉ nào'],
    ['yeu-thich', 'Yêu thích', /sản phẩm bạn đã lưu/, 'Chưa có sản phẩm yêu thích đang bán.'],
  ];

  for (const [index, [segment, title, prompt, empty]] of sections.entries()) {
    const path = `/tai-khoan/${segment}`;
    await page.goto(path);
    await expect(entry.getByText(prompt)).toBeVisible();
    await expect(menu.getByRole('link', { name: title })).toHaveAttribute('aria-current', 'page');
    await expect(main.getByRole('heading', { name: 'Góc riêng của bạn.', level: 1 })).toBeVisible();
    await expect(entry.getByRole('heading', { name: 'Đăng nhập để quản lý tài khoản' })).toBeVisible();
    for (const login of [entry.getByRole('link', { name: 'Đăng nhập', exact: true }), main.getByRole('link', { name: 'Đăng nhập / Đăng ký' })]) {
      await expect(login).toHaveAttribute('href', `/tai-khoan/dang-nhap?from=${encodeURIComponent(path)}`);
    }
    await entry.getByRole('link', { name: 'Đăng nhập', exact: true }).click();
    await expect(page).toHaveURL(url => url.pathname === '/tai-khoan/dang-nhap' && url.searchParams.get('from') === path);

    let form = page.getByRole('region', { name: 'Đăng nhập', exact: true });
    if (index === 0) {
      await form.getByRole('link', { name: 'Đăng ký', exact: true }).click();
      await expect(page).toHaveURL(url => url.pathname === '/tai-khoan/dang-ky' && url.searchParams.get('from') === path);
      form = page.getByRole('region', { name: 'Đăng ký', exact: true });
      await form.getByLabel('Họ và tên').fill('Khách kiểm thử');
      await form.getByLabel('Xác nhận mật khẩu', { exact: true }).fill(password);
    }
    await form.getByLabel('Email', { exact: true }).fill(email);
    await form.getByLabel('Mật khẩu', { exact: true }).fill(password);
    await form.getByRole('button', { name: index === 0 ? 'Đăng ký' : 'Đăng nhập', exact: true }).click();

    await expect(page).toHaveURL(url => url.pathname === path);
    await expect(main.getByText(empty, { exact: true })).toBeVisible({ timeout: 15_000 });
    await expect(menu.getByRole('link', { name: title })).toHaveAttribute('aria-current', 'page');

    if (index === 1) {
      await main.getByRole('button', { name: 'Thêm địa chỉ' }).click();
      const receiver = main.getByLabel(/Họ và tên người nhận/);
      await expect(receiver).toBeFocused();
      await main.getByRole('button', { name: 'Lưu địa chỉ' }).click();
      await expect(receiver).toBeFocused();
      await expect(receiver).toHaveAttribute('aria-invalid', 'true');
      await main.getByRole('button', { name: 'Hủy chỉnh sửa' }).click();
      await expect(main.getByRole('button', { name: 'Thêm địa chỉ' })).toBeFocused();
    }

    if (index < sections.length - 1) {
      await main.getByRole('button', { name: 'Đăng xuất' }).click();
      await expect(entry.getByText(prompt)).toBeVisible({ timeout: 15_000 });
    }
  }

  await menu.getByRole('link', { name: 'Tổng quan' }).click();
  const summary = main.locator('.account-stat-cards');
  const summaryLinks = summary.getByRole('link');
  await expect(menu.getByRole('link')).toHaveCount(4);
  await expect(menu.getByRole('link', { name: 'Đơn hàng của tôi' })).toHaveAttribute('href', '/tai-khoan/don-hang');
  await expect(summaryLinks).toHaveCount(3);
  await expect(summary.locator('.account-stat-value')).toHaveText(['0', '0', '0']);
  await expect(main.getByRole('button', { name: 'Gửi lại email xác minh' })).toBeVisible();
  const favorite = summary.getByRole('link', { name: /Yêu thích/ });
  const discover = main.getByRole('link', { name: 'Khám phá sản phẩm', exact: true });
  await favorite.focus();
  await page.keyboard.press('Tab');
  await expect(discover).toBeFocused();
  await page.keyboard.press('Tab');
  const profile = main.getByRole('region', { name: 'Hồ sơ' });
  const editProfile = profile.getByRole('button', { name: 'Chỉnh sửa' });
  await expect(editProfile).toBeFocused();
  await expect(profile.getByRole('textbox')).toHaveCount(0);
  await editProfile.press('Enter');
  const name = profile.getByLabel('Họ và tên', { exact: true });
  await expect(name).toBeFocused();
  await name.fill('Thay đổi sẽ hủy');
  await profile.getByRole('button', { name: 'Hủy', exact: true }).click();
  await expect(editProfile).toBeFocused();
  await editProfile.click();
  await expect(name).toHaveValue('Khách kiểm thử');
  const save = profile.getByRole('button', { name: 'Lưu thay đổi' });
  await name.fill('');
  await save.click();
  await expect(name).toBeFocused();
  await expect(name).toHaveAttribute('aria-invalid', 'true');
  await name.fill('Khách kiểm thử đã cập nhật');
  await save.click();
  await expect(profile.getByRole('status')).toHaveText('Đã lưu hồ sơ.');
  await expect(editProfile).toBeFocused();
  await expect(profile.getByRole('textbox')).toHaveCount(0);
  await expect(main.getByText('Chào Khách kiểm thử đã cập nhật, chúc bạn một ngày thật đẹp.', { exact: true })).toBeVisible();

  for (const viewport of [{ width: 320, height: 844 }, { width: 1440, height: 900 }]) {
    await page.setViewportSize(viewport);
    await expect(summaryLinks).toHaveCount(3);
    const [first, second] = await Promise.all([summaryLinks.nth(0).boundingBox(), summaryLinks.nth(1).boundingBox()]);
    if (viewport.width === 320) expect(second.y).toBeGreaterThan(first.y);
    else expect(second.x).toBeGreaterThan(first.x);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(viewport.width);
  }

  await main.getByRole('button', { name: 'Đăng xuất' }).click();
  await expect(entry).toBeVisible({ timeout: 15_000 });
  await page.goto('/tai-khoan/dang-nhap?from=checkout');
  const checkoutLogin = main.getByRole('region', { name: 'Đăng nhập', exact: true });
  await checkoutLogin.getByLabel('Email', { exact: true }).fill(email);
  await checkoutLogin.getByLabel('Mật khẩu', { exact: true }).fill(password);
  await checkoutLogin.getByRole('button', { name: 'Đăng nhập', exact: true }).click();
  await expect(page).toHaveURL(url => url.pathname === '/dat-hang');
  expect(browserErrors).toEqual([]);
});
const addressFields = {
  receiver_name: 'Khách thử địa chỉ',
  receiver_phone: '0901234567',
  province: 'Hồ Chí Minh',
  ward: 'Phường kiểm thử',
  street: '1 Đường kiểm thử',
};

function accountApi(page, baseURL) {
  const origin = `http://localhost:${process.env.MYA_E2E_API_PORT || '8080'}`;
  let count = 0;
  page.once('close', () => console.log('Direct API requests:', count));
  return async (method, path, data) => {
    const headers = { Origin: baseURL, Accept: 'application/json' };
    if (method !== 'GET') {
      let csrf = (await page.context().cookies(origin)).find(cookie => cookie.name === 'MYA-XSRF-TOKEN');
      if (!csrf) {
        expect((await page.request.get(`${origin}/sanctum/csrf-cookie`, { headers })).status()).toBe(204);
        csrf = (await page.context().cookies(origin)).find(cookie => cookie.name === 'MYA-XSRF-TOKEN');
      }
      headers['X-XSRF-TOKEN'] = decodeURIComponent(csrf.value);
    }
    count++;
    return page.request.fetch(`${origin}/api/v1/${path}`, { method, headers, data });
  };
}

async function register(api) {
  const email = `account-${randomUUID()}@example.test`;
  const password = randomUUID();
  const response = await api('POST', 'customer/register', {
    name: 'Khách kiểm thử', email, password, password_confirmation: password,
  });
  expect(response.status()).toBe(201);
  return { email, password };
}

test('customer manages addresses and retains exactly one default', async ({ page, baseURL }) => {
  const api = accountApi(page, baseURL);
  await register(api);
  await page.goto('/tai-khoan/dia-chi');
  const main = page.getByRole('main');
  const add = main.getByRole('button', { name: 'Thêm địa chỉ' });
  const save = main.getByRole('button', { name: 'Lưu địa chỉ' });
  const labels = ['Tên gợi nhớ', 'Họ và tên người nhận', 'Số điện thoại', 'Tỉnh / thành phố', 'Phường / xã', 'Số nhà, tên đường'];
  for (const [index, label] of ['Nhà kiểm thử', 'Văn phòng kiểm thử'].entries()) {
    await add.click();
    for (const [fieldIndex, value] of [label, ...Object.values(addressFields)].entries()) {
      await main.getByLabel(labels[fieldIndex]).fill(value);
    }
    const checkbox = main.getByRole('checkbox', { name: 'Địa chỉ mặc định' });
    if (index === 0) await checkbox.check();
    await save.click();
    await expect(main.getByRole('heading', { name: label })).toBeVisible();
    await expect(add).toBeFocused();
  }
  const home = main.getByRole('article').filter({ hasText: 'Nhà kiểm thử' });
  const office = main.getByRole('article').filter({ hasText: 'Văn phòng kiểm thử' });
  const defaultCheckbox = main.getByRole('checkbox', { name: 'Địa chỉ mặc định' });
  await expect(home.getByText('Mặc định', { exact: true })).toBeVisible();
  await office.getByRole('button', { name: 'Sửa Văn phòng kiểm thử' }).click();
  await expect(defaultCheckbox).toBeEnabled();
  await expect(defaultCheckbox).not.toBeChecked();
  await main.getByRole('button', { name: 'Hủy chỉnh sửa' }).click();
  await office.getByRole('button', { name: 'Đặt mặc định' }).click();
  await expect(office.getByText('Mặc định', { exact: true })).toBeVisible();
  await expect(main.getByText('Mặc định', { exact: true })).toHaveCount(1);
  await office.getByRole('button', { name: 'Sửa Văn phòng kiểm thử' }).click();
  await expect(defaultCheckbox).toBeChecked();
  await expect(defaultCheckbox).toBeDisabled();
  await expect(defaultCheckbox).toHaveAccessibleDescription('Để đổi địa chỉ mặc định, chọn “Đặt mặc định” trên một địa chỉ khác.');
  await main.getByLabel('Số nhà, tên đường').fill('2 Đường kiểm thử');
  await save.click();
  await expect(office.getByText(/2 Đường kiểm thử/)).toBeVisible();
  await expect(office.getByText('Mặc định', { exact: true })).toBeVisible();
  await office.getByRole('button', { name: 'Xóa Văn phòng kiểm thử' }).click();
  await expect(office).toHaveCount(0);
  await expect(home.getByText('Mặc định', { exact: true })).toBeVisible();
  const invalid = await api('POST', 'customer/addresses', { ...addressFields, isDefault: 'invalid' });
  expect(invalid.status()).toBe(422);
  expect(invalid.headers()['x-request-id']).toMatch(/^[a-f0-9]{32}$/);
  expect((await invalid.json()).errors.isDefault[0]).toMatch(/địa chỉ mặc định/i);
});

test('populated account, ownership and expired sessions', async ({ page, browser, baseURL, extraHTTPHeaders }) => {
  const api = accountApi(page, baseURL);
  const { password } = await register(api);
  const labels = ['Nhà kiểm thử', 'Văn phòng kiểm thử'];
  const savedAddresses = [];
  for (const [index, label] of labels.entries()) {
    const response = await api('POST', 'customer/addresses', { ...addressFields, label, isDefault: index === 0 });
    expect(response.status()).toBe(200);
    savedAddresses.push((await response.json()).data);
  }

  const products = await Promise.all(['ci-e2e-product', 'ci-catalog-1'].map(async slug => {
    const response = await api('GET', `products/${slug}`);
    expect(response.ok()).toBeTruthy();
    return (await response.json()).data;
  }));
  for (const product of products) {
    expect((await api('PUT', `customer/wishlist/${product.id}`)).ok()).toBeTruthy();
  }
  const sku = products[0].variants.find(variant => variant.sku === 'CI-E2E-01');
  const orders = [];
  const checkoutPhone = `09${String(randomInt(100_000_000)).padStart(8, '0')}`;
  for (let index = 0; index < 2; index++) {
    expect((await api('PUT', `cart/items/${sku.id}`, { quantity: 1 })).ok()).toBeTruthy();
    const data = { ...addressFields, receiver_phone: checkoutPhone, items: [{ variant_id: sku.id, quantity: 1 }] };
    const quote = await api('POST', 'checkout/quote', data);
    expect(quote.ok()).toBeTruthy();
    const confirmed = await api('POST', 'checkout', { ...data, quote_id: (await quote.json()).data.quote_id, request_key: randomUUID() });
    expect(confirmed.status()).toBe(201);
    orders.push((await confirmed.json()).data);
  }
  const other = await browser.newPage({ extraHTTPHeaders });
  try {
    const otherApi = accountApi(other, baseURL);
    await register(otherApi);
    const addressUrl = `customer/addresses/${savedAddresses[0].id}`;
    for (const [method, path, data, status] of [
      ['GET', addressUrl, undefined, 405],
      ['PUT', addressUrl, { ...addressFields, isDefault: false }, 404],
      ['PUT', `${addressUrl}/default`, {}, 404],
      ['DELETE', addressUrl, undefined, 404],
      ['GET', `orders/${orders[0].id}`, undefined, 404],
    ]) {
      expect((await otherApi(method, path, data)).status()).toBe(status);
    }
    expect((await (await otherApi('GET', 'customer/addresses')).json()).data).toEqual([]);
    expect((await (await otherApi('GET', 'customer/orders')).json()).data).toEqual([]);
  } finally {
    await other.close();
  }

  await page.setViewportSize({ width: 390, height: 844 });
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.goto('/tai-khoan');
  const main = page.getByRole('main');
  await expect(main.locator('.account-stat-value')).toHaveText(['2', '2', '2']);
  await expect(main.getByRole('navigation', { name: 'Điều hướng tài khoản' }).getByRole('link', { name: 'Tổng quan' }))
    .toHaveAttribute('aria-current', 'page');

  expect((await api('PUT', `cart/items/${sku.id}`, { quantity: 1 })).ok()).toBeTruthy();
  await page.goto('/dat-hang');
  const addressPicker = main.getByLabel('Điền từ địa chỉ đã lưu');
  await expect(addressPicker.getByRole('option', { name: `${labels[0]} · Mặc định` })).toBeAttached();
  await addressPicker.selectOption(savedAddresses[0].id);
  await expect(main.getByLabel(/Họ và tên người nhận/)).toHaveValue(addressFields.receiver_name);
  await main.getByLabel('Phương thức giao hàng').selectOption({ label: 'Giao tỉnh' });
  await main.getByRole('button', { name: 'Kiểm tra đơn hàng' }).click();
  await expect(main.getByRole('button', { name: 'Xác nhận đặt hàng' })).toBeVisible();

  for (const viewport of [{ width: 390, height: 844 }, { width: 1440, height: 900 }]) {
    await page.setViewportSize(viewport);
    for (const [path, target] of [
      ['', main.getByRole('heading', { name: 'Hồ sơ', exact: true })],
      ['/dia-chi', main.getByRole('heading', { name: labels[0] })],
      ['/don-hang', main.getByRole('link', { name: `${orders[0].order_code} ↗`, exact: true })],
      ['/yeu-thich', main.getByRole('link', { name: products[0].name, exact: true }).first()],
    ]) {
      await page.goto(`/tai-khoan${path}`);
      await expect(target).toBeVisible();
      await expect(page.locator('meta[name="robots"]')).toHaveAttribute('content', /noindex.*nofollow/);
      expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(viewport.width);
      if (path === '/yeu-thich') {
        const cards = main.locator('.wishlist-product');
        await expect(cards).toHaveCount(2);
        const card = cards.filter({ hasText: products[0].name });
        const cardBox = await card.boundingBox();
        const imageBox = await card.locator('.wishlist-product-visual').boundingBox();
        const bodyBox = await card.locator('.wishlist-product-body').boundingBox();
        if (viewport.width === 390) {
          expect(imageBox.width).toBe(96);
          expect(bodyBox.x).toBeGreaterThan(imageBox.x);
        } else {
          expect(cardBox.width).toBeLessThanOrEqual(260);
          const otherBox = await cards.filter({ hasText: products[1].name }).boundingBox();
          expect(otherBox.y).toBe(cardBox.y);
        }
        const variant = card.getByRole('combobox', { name: 'Chọn phiên bản' });
        await variant.focus();
        await expect(variant).toBeFocused();
        await variant.selectOption(sku.id);
        await expect(card.getByRole('button', { name: 'Thêm vào giỏ', exact: true })).toBeVisible();
      }
      await auditAccount(page, path || '/');
    }
  }

  await page.goto('/tai-khoan');
  const passwordForm = main.getByRole('region', { name: 'Bảo mật', exact: true });
  const changePassword = passwordForm.getByRole('button', { name: 'Thay đổi', exact: true });
  await changePassword.click();
  const current = passwordForm.getByLabel('Mật khẩu hiện tại', { exact: true });
  await expect(current).toBeFocused();
  await current.fill('Nội dung tạm cần xóa');
  await passwordForm.getByRole('button', { name: 'Hiện mật khẩu hiện tại', exact: true }).click();
  await passwordForm.getByRole('button', { name: 'Hủy', exact: true }).click();
  await expect(changePassword).toBeFocused();
  await changePassword.click();
  await expect(current).toHaveValue('');
  await expect(current).toHaveAttribute('type', 'password');
  const newPassword = randomUUID();
  await current.fill(randomUUID());
  await passwordForm.getByLabel('Mật khẩu mới', { exact: true }).fill(newPassword);
  await passwordForm.getByLabel('Xác nhận mật khẩu mới', { exact: true }).fill(newPassword);
  await passwordForm.getByRole('button', { name: 'Đổi mật khẩu', exact: true }).click();
  await expect(current).toHaveAttribute('aria-invalid', 'true');
  await current.fill(password);
  await passwordForm.getByRole('button', { name: 'Đổi mật khẩu', exact: true }).click();
  await expect(passwordForm.getByRole('status')).toHaveText('Đã đổi mật khẩu.');
  await expect(changePassword).toBeFocused();
  await expect(passwordForm.locator('input')).toHaveCount(0);

  await page.context().clearCookies({ name: /_storefront$/ });
  await page.goto('/tai-khoan/don-hang');
  await expect(main.getByRole('link', { name: 'Đăng nhập', exact: true })).toBeVisible();
  await expect(main.getByText(orders[0].order_code, { exact: true })).toHaveCount(0);
  await expect(page.locator('.site-header')).toBeVisible();
});

test('account authentication forms pass axe on mobile and desktop', async ({ page, baseURL }) => {
  test.skip(!process.env.MYA_E2E_AXE_PATH, 'Requires the optional axe-core audit script.');
  const viewports = [{ width: 390, height: 844 }, { width: 1440, height: 900 }];
  for (const viewport of viewports) {
    await page.setViewportSize(viewport);
    for (const [slug, title] of [['dang-nhap', 'Đăng nhập'], ['dang-ky', 'Đăng ký']]) {
      await page.goto(`/tai-khoan/${slug}`);
      await expect(page.getByRole('region', { name: title, exact: true }).getByLabel('Email', { exact: true })).toBeVisible();
      await auditAccount(page, slug);
    }
  }
  await register(accountApi(page, baseURL));
  for (const viewport of viewports) {
    await page.setViewportSize(viewport);
    await page.goto('/tai-khoan');
    const profile = page.getByRole('region', { name: 'Hồ sơ', exact: true });
    await profile.getByRole('button', { name: 'Chỉnh sửa' }).click();
    const password = page.getByRole('region', { name: 'Bảo mật', exact: true });
    await password.getByRole('button', { name: 'Thay đổi', exact: true }).click();
    await auditAccount(page, 'doi-mat-khau');
  }
});

test('password change keeps this browser and revokes a second customer session', async ({ page, browser, baseURL }) => {
  const first = accountApi(page, baseURL);
  const secondContext = await browser.newContext();
  try {
    const second = accountApi(await secondContext.newPage(), baseURL);
    const credentials = await register(first);
    expect((await second('POST', 'customer/login', credentials)).status()).toBe(200);
    const password = randomUUID();
    expect((await first('PUT', 'customer/password', {
      current_password: credentials.password, password, password_confirmation: password,
    })).status()).toBe(204);
    expect((await (await first('GET', 'customer/me')).json()).data.password_status).toBe('set');
    expect((await second('GET', 'customer/me')).status()).toBe(401);
  } finally {
    await secondContext.close();
  }
});

test('passwordless and legacy customers can find the correct security action', async ({ page }) => {
  let state = 'unset';
  await page.route('**/api/v1/customer/me', route => route.fulfill({ json: { data: {
    id: 'security-fixture', name: 'Khách kiểm thử', email: 'security@example.test', phone: null,
    password_status: state, login_methods: ['google'],
  } } }));
  for (const width of [390, 1440]) {
    await page.setViewportSize({ width, height: 900 });
    for (state of ['unknown', 'unset']) {
      await page.goto('/tai-khoan');
      const security = page.getByRole('region', { name: 'Bảo mật' });
      const action = security.getByRole('link', { name: state === 'unset' ? 'Tạo mật khẩu qua email' : 'Gửi liên kết qua email', exact: true });
      await action.focus();
      await expect(action).toBeFocused();
      await expect(security.getByLabel('Mật khẩu hiện tại', { exact: true })).toHaveCount(0);
    }
  }
});


test('social sign-in precedes email and unavailable providers cannot navigate', async ({ page }) => {
  const logoRequests = [];
  const isLogo = request => request.url().includes('auth%2F') || request.url().includes('/images/auth/');
  page.on('request', request => { if (isLogo(request)) logoRequests.push('requested'); });
  page.on('response', response => { if (isLogo(response.request())) logoRequests.push(`HTTP ${response.status()}`); });
  page.on('requestfailed', request => { if (isLogo(request)) logoRequests.push(`failed ${request.failure()?.errorText}`); });
  for (const width of [390, 1440]) {
    await page.setViewportSize({ width, height: 900 });
    for (const slug of ['dang-nhap', 'dang-ky']) {
      await page.goto(`/tai-khoan/${slug}`);
      const providers = page.locator('.auth-social');
      const facebook = providers.getByRole('button', { name: 'Tiếp tục với Facebook', exact: true });
      await expect(facebook).toBeDisabled();
      await expect(page.locator('#facebook-unavailable')).toBeVisible();
      await expect(page.locator('.auth-divider')).toHaveText('HOẶC');
      const socialBox = await providers.boundingBox();
      const emailBox = await page.getByLabel('Email', { exact: true }).boundingBox();
      expect(socialBox.y + socialBox.height).toBeLessThan(emailBox.y);
      const logo = providers.locator('img');
      for (const image of await logo.all()) {
        // The first request makes Next optimize the logo, which can outlast the default 5 s on a busy runner.
        // Report what the browser saw: a bare false says nothing about why a logo is missing.
        await expect.poll(async () => {
          const state = await image.evaluate(element => element.complete && element.naturalWidth > 0 ? 'loaded'
            : JSON.stringify({ src: element.currentSrc || element.src, complete: element.complete, width: element.naturalWidth, top: Math.round(element.getBoundingClientRect().top) }));
          return state === 'loaded' ? state : `${state} ${logoRequests.join(', ') || 'no image request'}`;
        }, { timeout: 20_000 }).toBe('loaded');
      }
      const google = providers.getByRole('link', { name: 'Tiếp tục với Google', exact: true });
      if (await google.count()) {
        await expect(google).toHaveAttribute('href', /customer\/oauth\/google\/redirect\?/);
        await google.focus();
        await expect(google).toBeFocused();
      } else {
        await expect(providers.getByRole('button', { name: 'Tiếp tục với Google', exact: true })).toBeDisabled();
      }
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    }
  }
  await page.goto('/tai-khoan/quen-mat-khau');
  await expect(page.locator('.auth-social')).toHaveCount(0);
});
