// Public /health returns only status; component details need the internal storefront key.
export type Health = { status: 'ok' | 'degraded'; database?: 'ok' | 'error'; redis?: 'ok' | 'error'; trusted_proxy_config?: 'ok' | 'error'; internal_key_config?: 'ok' | 'error' };
