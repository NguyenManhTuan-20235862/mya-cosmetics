import { validateReceiver, type Receiver } from './checkout';
export const ACCOUNT_PREVIEW_KEY = 'mya.account.preview.v1';
export type PreviewAddress = Receiver & { id: string; label: string; isDefault: boolean };
export type AccountPreview = { version: 1; demo: boolean; addresses: PreviewAddress[]; wishlist: string[] };
export const emptyAccount = (): AccountPreview => ({ version: 1, demo: false, addresses: [], wishlist: [] });
export function readAccountPreview(raw: string | null): AccountPreview {
  if (!raw) return emptyAccount();
  const value = JSON.parse(raw) as AccountPreview;
  if (value?.version !== 1 || typeof value.demo !== 'boolean' || !Array.isArray(value.addresses) || value.addresses.length > 20 || !Array.isArray(value.wishlist) || value.wishlist.length > 200 || new Set(value.wishlist).size !== value.wishlist.length || value.wishlist.some(id => typeof id !== 'string' || !id || id.length > 120)) throw new Error('Invalid preview');
  const ids = new Set<string>();
  for (const address of value.addresses) {
    if (!address || typeof address.id !== 'string' || !address.id || address.id.length > 120 || ids.has(address.id) || typeof address.label !== 'string' || address.label.length > 50 || typeof address.isDefault !== 'boolean' || ['receiver_name', 'receiver_phone', 'province', 'ward', 'street', 'customer_note'].some(key => typeof address[key as keyof Receiver] !== 'string') || Object.keys(validateReceiver(address).errors).length) throw new Error('Invalid address');
    ids.add(address.id);
  }
  if (value.addresses.filter(address => address.isDefault).length > 1 || (!value.demo && value.addresses.length)) throw new Error('Invalid defaults');
  return { version: 1, demo: value.demo, addresses: value.addresses.map(address => ({ ...validateReceiver(address).value, id: address.id, label: address.label, isDefault: address.isDefault })), wishlist: [...value.wishlist] };
}
export function savePreviewAddress(addresses: PreviewAddress[], address: PreviewAddress): PreviewAddress[] {
  const exists = addresses.some(row => row.id === address.id);
  const rows = exists ? addresses.map(row => row.id === address.id ? address : row) : [...addresses, address];
  const defaultId = address.isDefault ? address.id : rows.find(row => row.isDefault)?.id ?? rows[0]?.id;
  return rows.map(row => ({ ...row, isDefault: row.id === defaultId }));
}
export function removePreviewAddress(addresses: PreviewAddress[], id: string): PreviewAddress[] {
  const rows = addresses.filter(row => row.id !== id);
  const defaultId = rows.find(row => row.isDefault)?.id ?? rows[0]?.id;
  return rows.map(row => ({ ...row, isDefault: row.id === defaultId }));
}
