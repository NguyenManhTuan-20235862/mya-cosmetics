import type { CartEntry } from './cart';

export type CaseDraft = Record<string, CartEntry[]>;

export function setCaseVariantQuantity(draft: CaseDraft, slotId: string, variantId: string, quantity: number, limit: number): CaseDraft {
  if (!Number.isSafeInteger(quantity) || quantity < 1 || limit < 1) return draft;
  const previous = draft[slotId] ?? [];
  const entry = { variantId, quantity: Math.min(quantity, limit) };
  const choices = previous.some(item => item.variantId === variantId)
    ? previous.map(item => item.variantId === variantId ? entry : item)
    : [...previous, entry];
  return { ...draft, [slotId]: choices };
}

export function chooseCaseVariant(
  draft: CaseDraft, slotId: string, variantId: string, multiple: boolean, replacing?: string,
): CaseDraft {
  const previous = draft[slotId] ?? [];
  if (!multiple) return { ...draft, [slotId]: [{ variantId, quantity: 1 }] };
  if (previous.some(item => item.variantId === variantId)) return draft;
  const choices = replacing
    ? previous.map(item => item.variantId === replacing ? { ...item, variantId } : item)
    : [...previous, { variantId, quantity: 1 }];
  return { ...draft, [slotId]: choices };
}

export function removeCaseVariant(draft: CaseDraft, slotId: string, variantId: string): CaseDraft {
  return { ...draft, [slotId]: (draft[slotId] ?? []).filter(item => item.variantId !== variantId) };
}

export function summarizeCase(
  slotIds: string[], draft: CaseDraft, getPrice: (variantId: string) => number | undefined,
  coverPrice: number, multiple: boolean,
) {
  let filled = 0;
  let count = 0;
  let itemsTotal = 0;
  for (const slotId of slotIds) {
    let units = 0;
    for (const { variantId, quantity } of draft[slotId] ?? []) {
      const price = getPrice(variantId);
      if (price === undefined) continue;
      units += quantity;
      itemsTotal += price * quantity;
    }
    if (units) filled += 1;
    count += units;
  }
  const canAdd = multiple ? count > 0 : slotIds.length > 0 && filled === slotIds.length;
  return { filled, count, itemsTotal, total: coverPrice + itemsTotal, canAdd };
}
