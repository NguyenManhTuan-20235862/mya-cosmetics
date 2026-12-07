import assert from 'node:assert/strict';
import { chromium, expect } from '@playwright/test';

function localUrl(value) {
  const url = new URL(value);
  assert(['127.0.0.1', 'localhost'].includes(url.hostname), 'Use a local server.');
  return url;
}

const preview = localUrl(process.argv[2] ?? 'http://127.0.0.1:3187/');
const live = process.argv[3] ? localUrl(process.argv[3]) : null;
const browser = await chromium.launch({ executablePath: process.env.MYA_PREVIEW_CHROMIUM });
const problems = [];

function watch(page) {
  page.on('request', request => {
    const url = new URL(request.url());
    if (/^\/(?:api\/v1|sanctum)(?:\/|$)/.test(url.pathname)) problems.push(`Live request ${url.pathname}`);
  });
  page.on('pageerror', error => problems.push(error.message));
  page.on('console', message => {
    const location = message.location().url;
    // Chromium requests the storefront's missing default favicon on every first visit.
    if (message.type() === 'error' && location !== new URL('/favicon.ico', preview).href) problems.push(`${message.text()} (${location})`);
  });
}

function slot(page, name) {
  return page.getByRole('group', { name: 'Các ngăn trong cốp' }).getByRole('button', { name: new RegExp(`^${name}`) });
}

async function pickCase(page, size) {
  const change = page.getByRole('button', { name: 'Đổi mẫu cốp' });
  if (await change.isVisible()) await change.click();
  const mobileTabs = page.getByRole('group', { name: 'Xem kích thước cốp' });
  if (await mobileTabs.isVisible()) await mobileTabs.getByRole('button', { name: `Xem cốp ${size}` }).click();
  await page.getByRole('button', { name: `Chọn cốp ${size}`, exact: true }).click();
  await page.getByRole('button', { name: 'Tiếp tục xếp cốp' }).click();
  await expect(page.getByRole('heading', { name: 'Xếp cốp của bạn' })).toBeFocused();
}

async function selectFirst(page, name) {
  await slot(page, name).click();
  const dialog = page.getByRole('dialog');
  await dialog.getByRole('button', { name: 'Chọn', exact: true }).first().click();
  await expect(dialog).toBeHidden();
}

try {
  const desktop = await browser.newPage({ viewport: { width: 1440, height: 900 } });
  watch(desktop);
  assert.equal((await desktop.goto(preview.href))?.status(), 200);
  await desktop.getByRole('link', { name: 'Xếp cốp', exact: true }).click();
  await expect(desktop.getByRole('heading', { name: 'Chọn cốp phù hợp với xe của bạn' })).toBeVisible();
  const continueButton = desktop.getByRole('button', { name: 'Tiếp tục xếp cốp' });
  await expect(continueButton).toBeDisabled();
  await expect(desktop.getByRole('group', { name: 'Các mẫu cốp' }).getByRole('button')).toHaveCount(3);
  await expect(desktop.getByText('Xe tay ga cỡ vừa')).toBeVisible();
  await expect(desktop.getByText(/Rộng 36 × Sâu 24 × Cao 14 cm/)).toBeVisible();
  const mediumPhoto = desktop.getByRole('button', { name: 'Chọn cốp M trên ảnh' });
  await mediumPhoto.hover();
  await expect(continueButton).toBeDisabled();
  await mediumPhoto.focus();
  await desktop.keyboard.press('Enter');
  await expect(desktop.getByRole('button', { name: 'Chọn cốp M', exact: true })).toHaveAttribute('aria-pressed', 'true');
  await expect(continueButton).toBeEnabled();
  for (const [size, count] of [['M', 10], ['L', 15], ['S', 9]]) {
    await pickCase(desktop, size);
    await expect(desktop.getByRole('group', { name: 'Các ngăn trong cốp' }).getByRole('button')).toHaveCount(count);
    const photo = desktop.getByRole('img', { name: new RegExp(`${count} ngăn`) });
    await expect.poll(() => photo.evaluate(img => img.naturalWidth)).toBeGreaterThan(0);
  }

  const add = desktop.getByRole('button', { name: 'Thêm cả cốp vào giỏ' });
  await expect(add).toBeDisabled();
  await slot(desktop, 'Kem nền').click();
  const board = desktop.getByRole('img', { name: /9 ngăn/ });
  const sidePanel = desktop.getByRole('dialog');
  await expect.poll(async () => {
    const photo = await board.boundingBox();
    const panel = await sidePanel.boundingBox();
    return photo && panel && Math.abs(panel.x + panel.width - 1440) < 2
      ? photo.x + photo.width <= panel.x : false;
  }).toBe(true);
  await desktop.keyboard.press('Escape');
  const names = ['Kem nền', 'Phấn phủ', 'Má hồng', 'Bảng phấn mắt', 'Mascara', 'Kẻ mắt', 'Chì mày', 'Son môi', 'Cọ và dụng cụ'];
  for (const name of names.slice(0, -1)) await selectFirst(desktop, name);
  await expect(add).toBeDisabled();
  await selectFirst(desktop, names.at(-1));
  await expect(add).toBeEnabled();
  await expect(desktop.getByRole('progressbar')).toHaveAttribute('aria-valuenow', '9');
  await add.click();
  await expect(desktop.getByRole('status')).toContainText('Đã thêm cốp');
  await desktop.getByRole('button', { name: 'Xem giỏ demo' }).last().click();
  let cart = desktop.getByRole('dialog', { name: 'Giỏ demo' });
  await expect(cart.getByRole('heading', { name: /9 ngăn/ })).toBeVisible();
  await expect(cart.getByText(/250\.000/)).toBeVisible();
  await expect(cart.getByText(/2\.191\.000/).first()).toBeVisible();
  await desktop.keyboard.press('Escape');

  await pickCase(desktop, 'M');
  await expect(add).toBeDisabled();
  await slot(desktop, 'Son môi').click();
  let picker = desktop.getByRole('dialog');
  const confirm = picker.getByRole('button', { name: /^Thêm .* vào ngăn$/ });
  await expect(confirm).toBeDisabled();
  await picker.getByRole('searchbox').fill('zzzdemo');
  await expect(picker.getByText(/Không tìm thấy/)).toBeVisible();
  await picker.getByRole('searchbox').fill('velvet');
  await expect(picker.getByRole('checkbox', { name: /Cam đào/ })).toBeDisabled();
  await picker.getByRole('checkbox', { name: /Hồng đất/ }).check();
  await picker.getByRole('button', { name: /Tăng số lượng.*Hồng đất/ }).click();
  await picker.getByRole('checkbox', { name: /Đỏ gạch/ }).check();
  await picker.getByRole('searchbox').fill('satin');
  await picker.getByRole('checkbox', { name: /Rosewood/ }).check();
  await expect(confirm).toHaveText('Thêm 4 sản phẩm vào ngăn');
  await confirm.click();
  await expect(picker).toBeHidden();
  await expect(add).toBeEnabled();
  await slot(desktop, 'Son môi').click();
  const detail = desktop.getByRole('dialog', { name: /Son môi/ });
  await expect(detail).toHaveAccessibleName(/4 sản phẩm/);
  const velvet = detail.getByRole('listitem').filter({ hasText: 'Son lì Velvet Touch' });
  await expect(velvet).toHaveCount(1);
  await expect(velvet.getByText(/Hồng đất/)).toBeVisible();
  await expect(velvet.getByText(/Đỏ gạch/)).toBeVisible();
  await expect(velvet.getByText(/378\.000/)).toBeVisible();
  await velvet.getByRole('button', { name: /Tăng số lượng.*Đỏ gạch/ }).click();
  await expect(detail).toHaveAccessibleName(/5 sản phẩm/);
  await velvet.getByRole('button', { name: /Giảm số lượng.*Đỏ gạch/ }).click();
  await expect(detail).toHaveAccessibleName(/4 sản phẩm/);
  await detail.getByRole('button', { name: 'Thêm sản phẩm' }).click();
  picker = desktop.getByRole('dialog');
  await expect(picker.getByRole('searchbox')).toBeFocused();
  await expect(picker.getByRole('checkbox', { name: /Hồng đất/ })).toBeDisabled();
  await picker.getByRole('checkbox', { name: /Nude peach/ }).check();
  await picker.getByRole('button', { name: /Về chi tiết ngăn/ }).click();
  const satin = detail.getByRole('listitem').filter({ hasText: 'Son Satin Mood' });
  await expect(satin.getByText(/Nude peach/)).toHaveCount(0);
  await satin.getByRole('button', { name: /Đổi màu/ }).click();
  await expect(detail.getByRole('combobox', { name: 'Phiên bản' })).toBeFocused();
  await detail.getByRole('combobox', { name: 'Phiên bản' }).selectOption({ label: '02 · Nude peach' });
  await detail.getByRole('button', { name: 'Lưu' }).click();
  await expect(satin.getByText(/Nude peach/)).toBeVisible();
  await expect(satin.getByRole('button', { name: /Đổi màu/ })).toBeFocused();
  await satin.getByRole('button', { name: 'Bỏ' }).click();
  await expect(desktop.getByRole('dialog').getByText('Son Satin Mood')).toHaveCount(0);
  await desktop.getByRole('dialog').getByRole('button', { name: 'Xong' }).click();
  await add.click();
  await slot(desktop, 'Son môi').click();
  await desktop.getByRole('dialog', {name: /Son môi/}).getByRole('button', {name: 'Bỏ'}).first().click();
  await desktop.getByRole('dialog', {name: /Son môi/}).getByRole('button', {name: 'Bỏ'}).click();
  await desktop.keyboard.press('Escape');
  await expect(add).toBeDisabled();
  await desktop.reload();
  await desktop.getByRole('button', { name: /Giỏ demo/ }).first().click();
  cart = desktop.getByRole('dialog', { name: 'Giỏ demo' });
  await expect(cart.getByRole('heading', { name: /10 ngăn/ })).toBeVisible();
  await expect(cart.getByText('Son lì Velvet Touch', { exact: true })).toHaveCount(2);
  await expect(cart.getByRole('article').filter({ hasText: 'Cốp 10 ngăn' }).getByText('Son lì Velvet Touch', { exact: true })).toHaveCount(1);
  await expect(cart.getByText(/Hồng đất/).first()).toBeVisible();
  await expect(cart.getByText(/Đỏ gạch/)).toBeVisible();
  await expect(cart.getByText(/Hồng đất · SL 2/)).toBeVisible();
  await expect(cart.getByText(/866\.000/).first()).toBeVisible();
  await cart.getByRole('button', { name: /Bỏ cốp 10 ngăn/ }).click();
  await expect(cart.getByRole('heading', { name: /10 ngăn/ })).toHaveCount(0);
  await expect(cart.getByRole('heading', { name: /9 ngăn/ })).toBeVisible();
  await desktop.keyboard.press('Escape');
  await pickCase(desktop, 'L');
  for (const [name, product] of [['Kem lót', 'Kem lót Blur Base'], ['Son bóng', 'Son bóng Glass Veil'], ['Phấn bắt sáng', 'Phấn bắt sáng Pearl Glow'],
    ['Phấn tạo khối', 'Phấn tạo khối Soft Sculpt'], ['Mút tán nền', 'Mút tán nền Velvet Puff'], ['Kẹp mi', 'Kẹp mi Soft Lift']]) {
    await slot(desktop, name).click();
    await expect(desktop.getByRole('dialog').getByRole('heading', { name: product })).toBeVisible();
    await desktop.keyboard.press('Escape');
  }
  await desktop.close();

  const mobile = await browser.newPage({ viewport: { width: 375, height: 812 }, isMobile: true, hasTouch: true, reducedMotion: 'reduce' });
  watch(mobile);
  assert.equal((await mobile.goto(preview.href))?.status(), 200);
  await mobile.getByRole('link', { name: 'Xếp cốp', exact: true }).click();
  await expect(mobile.getByRole('heading', { name: 'Chọn cốp phù hợp với xe của bạn' })).toBeVisible();
  assert(await mobile.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), 'Mobile case selection overflows');
  const mobileTabs = mobile.getByRole('group', { name: 'Xem kích thước cốp' });
  const mobileContinue = mobile.getByRole('button', { name: 'Tiếp tục xếp cốp' });
  await expect(mobileTabs.getByRole('button', { name: 'Xem cốp S' })).toHaveAttribute('aria-pressed', 'true');
  await expect(mobile.getByRole('group', { name: 'Các mẫu cốp' }).getByRole('button')).toHaveCount(1);
  await mobileTabs.getByRole('button', { name: 'Xem cốp M' }).tap();
  await expect(mobileContinue).toBeDisabled();
  const mediumMobilePhoto = mobile.getByRole('button', { name: 'Chọn cốp M trên ảnh' }).locator('img');
  await expect(mediumMobilePhoto).toBeVisible();
  await expect.poll(() => mediumMobilePhoto.evaluate(image => image.naturalWidth)).toBeGreaterThan(0);
  await mobile.getByRole('button', { name: 'Chọn cốp M', exact: true }).tap();
  await expect(mobileContinue).toBeEnabled();
  const compare = mobile.getByRole('button', { name: 'So sánh cả 3 cốp' });
  await compare.tap();
  await expect(mobile.getByRole('heading', { name: 'So sánh 3 cốp' })).toBeFocused();
  const track = mobile.getByRole('region', { name: 'Ảnh so sánh kích thước' });
  await expect.poll(() => track.evaluate(element => element.scrollWidth > element.clientWidth)).toBe(true);
  await mobile.getByRole('button', { name: /Cốp L · 15 ngăn/ }).tap();
  await expect.poll(() => track.evaluate(element => element.scrollLeft / element.clientWidth)).toBeGreaterThan(1.5);
  await mobile.getByRole('button', { name: 'Đóng so sánh' }).tap();
  await expect(compare).toBeFocused();
  await expect(mobileTabs.getByRole('button', { name: 'Xem cốp M' })).toHaveAttribute('aria-pressed', 'true');
  await expect(mobileContinue).toBeEnabled();
  await pickCase(mobile, 'L');
  assert(await mobile.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), 'Mobile page overflows');
  const firstSlot = slot(mobile, 'Kem nền').first();
  await firstSlot.focus();
  await mobile.keyboard.press('Enter');
  await expect(mobile.getByRole('dialog')).toBeVisible();
  await mobile.keyboard.press('Escape');
  await expect(firstSlot).toBeFocused();
  await firstSlot.tap();
  const mobilePicker = mobile.getByRole('dialog');
  await mobilePicker.getByRole('checkbox', { name: /01 · Light/ }).check();
  await mobilePicker.getByRole('button', { name: /Tăng số lượng.*01 · Light/ }).tap();
  await mobilePicker.getByRole('checkbox', { name: /02 · Natural/ }).check();
  await mobilePicker.getByRole('button', { name: 'Thêm 3 sản phẩm vào ngăn' }).tap();
  await expect(firstSlot).toHaveAccessibleName(/3 sản phẩm/);
  await mobile.close();

  const legacy = await browser.newPage();
  await legacy.addInitScript(() => {
    const draft = { 'Son môi': ['preview-VEL-01'] };
    sessionStorage.setItem('mya.case-preview.v1', JSON.stringify({
      templateId: '10', drafts: { 10: draft }, cart: [{ id: 'legacy', templateId: '10', draft }],
    }));
  });
  await legacy.goto(new URL('/xep-cop', preview).href);
  await pickCase(legacy, 'M');
  await expect(slot(legacy, 'Son môi')).toHaveAccessibleName(/1 sản phẩm/);
  await legacy.getByRole('button', { name: /Giỏ demo/ }).first().click();
  await expect(legacy.getByRole('dialog').getByText(/Hồng đất · SL 1/)).toBeVisible();
  await legacy.close();

  const stock = await browser.newPage({ viewport: { width: 1440, height: 900 } });
  watch(stock);
  await stock.addInitScript(() => {
    sessionStorage.setItem('mya.case-preview.v1', JSON.stringify({
      templateId: '10', drafts: { 10: { 'Son môi': [{ variantId: 'preview-VEL-01', quantity: 4 }] } }, cart: [],
    }));
  });
  await stock.goto(new URL('/xep-cop', preview).href);
  await pickCase(stock, 'M');
  await slot(stock, 'Son môi').click();
  const editShade = stock.getByRole('dialog', { name: /Son môi/ });
  await editShade.getByRole('button', { name: /Đổi màu.*Hồng đất/ }).click();
  await editShade.getByRole('combobox', { name: 'Phiên bản' }).selectOption({ label: '02 · Đỏ gạch' });
  const saveShade = editShade.getByRole('button', { name: 'Lưu' });
  await editShade.getByRole('button', { name: /Tăng số lượng.*Hồng đất/ }).click();
  await expect(saveShade).toBeDisabled();
  await expect(editShade.getByRole('status').filter({ hasText: 'Màu đã chọn không đủ hàng' })).toBeVisible();
  await editShade.getByRole('button', { name: /Giảm số lượng.*Hồng đất/ }).click();
  await expect(saveShade).toBeEnabled();
  await saveShade.click();
  await expect(editShade.getByText(/Đỏ gạch/)).toBeVisible();
  await expect(editShade).toHaveAccessibleName(/4 sản phẩm/);
  await stock.close();

  assert.deepEqual(problems, []);
  console.log('PASS: three cases, quantities, totals, prior demo data, isolated cart, shade stock limits, mobile keyboard and no live API or console errors.');

  if (live) {
    const page = await browser.newPage();
    const response = await page.goto(new URL('/xep-cop', live).href);
    assert.equal(response?.status(), 404);
    await expect(page.getByRole('heading', { name: 'Xếp cốp của bạn' })).toHaveCount(0);
    console.log('PASS: live mode returns 404 for the demo route.');
  }
} finally {
  await browser.close();
}
