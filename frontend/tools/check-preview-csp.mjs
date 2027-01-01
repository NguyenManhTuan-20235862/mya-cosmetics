import assert from 'node:assert/strict';
import { chromium } from '@playwright/test';

const url = new URL(process.argv[2] ?? 'http://127.0.0.1:3187/');
assert(['127.0.0.1', 'localhost'].includes(url.hostname), 'Use a local preview server.');

const browser = await chromium.launch({ executablePath: process.env.MYA_PREVIEW_CHROMIUM });
try {
  const page = await browser.newPage();
  await page.addInitScript(() => {
    window.previewCspViolations = [];
    window.addEventListener('securitypolicyviolation', event => {
      if (event.effectiveDirective.startsWith('script-src') && event.disposition === 'enforce') {
        window.previewCspViolations.push(new URL(event.blockedURI, location.origin).pathname);
      }
    });
  });

  const response = await page.goto(url.href);
  assert.equal(response?.status(), 200);
  const policy = response.headers()['content-security-policy'];
  assert.match(policy, /script-src [^;]*'nonce-[^']+'[^;]*'strict-dynamic'/);
  await page.locator('.preview-notice').filter({ hasText: 'Bản xem trước' }).waitFor();
  await page.getByRole('heading', { level: 1 }).waitFor();
  assert.deepEqual(await page.evaluate(() => window.previewCspViolations), []);

  const serverOnly = await browser.newPage({ javaScriptEnabled: false });
  await serverOnly.goto(url.href);
  await serverOnly.getByRole('heading', { level: 1 }).waitFor();
  await serverOnly.getByRole('search').getByRole('combobox', { name: 'Tìm sản phẩm, thương hiệu hoặc mã SKU' }).waitFor();
  console.log('PASS: preview renders with or without JavaScript and reports no script CSP violations.');
} finally {
  await browser.close();
}
