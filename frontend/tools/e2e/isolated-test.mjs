import { test as base } from '@playwright/test';
import { randomInt } from 'node:crypto';

// The isolated Nginx test config can assign a different Laravel client IP
// to each test. The production Nginx config ignores this header.
export const test = base.extend({
  extraHTTPHeaders: async ({ extraHTTPHeaders }, provide, testInfo) => {
    if (!testInfo.config.metadata.isolatedIp) {
      await provide(extraHTTPHeaders);
      return;
    }
    const ip = `198.18.${(workerSubnet + testInfo.workerIndex) % 256}.${++testSequence % 254 + 1}`;
    await provide({ ...extraHTTPHeaders, 'X-Mya-E2E-IP': ip });
  },
});

let testSequence = 0;
const workerSubnet = randomInt(256);
