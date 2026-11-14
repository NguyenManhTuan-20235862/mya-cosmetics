import { defineConfig } from '@playwright/test';

if (process.env.MYA_E2E_ISOLATED !== '1' || !process.env.MYA_E2E_PASSWORD) {
  throw new Error('Start the isolated CI fixture before running storefront E2E.');
}

const webPort = process.env.MYA_E2E_WEB_PORT || '3000';
const apiPort = process.env.MYA_E2E_API_PORT || '8080';
const baseURL = `http://localhost:${webPort}`;

export default defineConfig({
  metadata: { isolatedIp: process.env.MYA_E2E_ISOLATED_IP === '1' },
  testDir: './tools/e2e',
  workers: 1,
  timeout: 60_000,
  reporter: 'list',
  use: { baseURL, browserName: 'chromium' },
  webServer: {
    command: 'node tools/e2e/start-standalone.mjs',
    url: `${baseURL}/products/ci-e2e-product`,
    timeout: 60_000,
    reuseExistingServer: false,
    env: {
      API_URL: `http://localhost:${apiPort}/api/v1`,
      STOREFRONT_MODE: 'live',
      HOSTNAME: '127.0.0.1',
      PORT: webPort,
    },
  },
});
