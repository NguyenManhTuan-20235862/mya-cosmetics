export type Health = { status: 'ok' | 'degraded'; database: 'ok' | 'error'; redis: 'ok' | 'error'; trusted_proxy_config: 'ok' | 'error' };
