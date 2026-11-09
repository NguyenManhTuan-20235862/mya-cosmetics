import { cpSync } from 'node:fs';

// Next's standalone build omits these assets, just as it does in the Docker build.
cpSync('public', '.next/standalone/public', { recursive: true });
cpSync('.next/static', '.next/standalone/.next/static', { recursive: true });
await import('../../.next/standalone/server.js');
