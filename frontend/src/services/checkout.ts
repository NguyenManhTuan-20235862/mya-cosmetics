import { api, ApiError } from '@/lib/api';
import type { StoreOrder } from '@/types/storefront';

export const CHECKOUT_PENDING_KEY = 'mya.checkout.pending.v1';
type CheckoutStorage = Pick<Storage, 'getItem' | 'setItem'>;

export function pendingCheckoutKey(storage: CheckoutStorage): string | null {
  const raw = storage.getItem(CHECKOUT_PENDING_KEY);
  if (raw === null) return null;
  const pending: unknown = JSON.parse(raw);
  if (!pending || typeof pending !== 'object' || !('key' in pending) ||
      typeof pending.key !== 'string' || !/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/i.test(pending.key)) {
    throw new Error('Không đọc được yêu cầu đặt hàng trước. Vui lòng liên hệ shop trước khi đặt lại.');
  }
  return pending.key;
}

export async function findCheckoutResult(key: string): Promise<StoreOrder | null> {
  try {
    return (await api<{ data: StoreOrder }>(`checkout/requests/${encodeURIComponent(key)}`)).data;
  } catch (error) {
    // A 404 may race an unfinished POST. It never releases the pending key.
    if (error instanceof ApiError && error.status === 404) return null;
    throw error;
  }
}

export async function sendCheckout(input: Record<string, unknown>, quoteId: string, storage: CheckoutStorage): Promise<StoreOrder> {
  let key = pendingCheckoutKey(storage);
  if (!key) {
    key = crypto.randomUUID();
    // Persist before sending. Never store the receiver's address or order body.
    storage.setItem(CHECKOUT_PENDING_KEY, JSON.stringify({ key }));
  }
  try {
    return (await api<{ data: StoreOrder }>('checkout', {
      method: 'POST', body: JSON.stringify({ ...input, quote_id: quoteId, request_key: key }),
    })).data;
  } catch (error) {
    // The original request may have committed after the preflight lookup,
    // including a 409 when the receiver was edited. Recover that same order.
    const order = await findCheckoutResult(key).catch(() => null);
    if (order) return order;
    throw error;
  }
}
