import assert from 'node:assert/strict';
import { test } from 'node:test';

const path = new URL('../src/lib/case-draft.ts', import.meta.url);
const model = await import(path).catch(error => {
  if (error.code === 'ERR_MODULE_NOT_FOUND') return null;
  throw error;
});

test('a fixed case must fill every slot and includes the cover price once', () => {
  assert.ok(model, 'The demo draft model must be implemented');
  const { chooseCaseVariant, summarizeCase } = model;
  const prices = { pink: 189000, rose: 219000, brush: 249000 };
  const first = chooseCaseVariant({}, 'lip', 'pink', false);
  assert.deepEqual(summarizeCase(['lip', 'tool'], first, id => prices[id], 250000, false), {
    filled: 1, count: 1, itemsTotal: 189000, total: 439000, canAdd: false,
  });
  const replaced = chooseCaseVariant(first, 'lip', 'rose', false);
  const complete = chooseCaseVariant(replaced, 'tool', 'brush', false);
  assert.deepEqual(summarizeCase(['lip', 'tool'], complete, id => prices[id], 250000, false), {
    filled: 2, count: 2, itemsTotal: 468000, total: 718000, canAdd: true,
  });
  assert.deepEqual(first, { lip: [{ variantId: 'pink', quantity: 1 }] });
});

test('a flexible case allows gaps and edits without changing a saved pack', () => {
  assert.ok(model, 'The demo draft model must be implemented');
  const { chooseCaseVariant, removeCaseVariant, summarizeCase } = model;
  const first = chooseCaseVariant({}, 'lip', 'pink', true);
  const packed = chooseCaseVariant(first, 'lip', 'rose', true);
  assert.deepEqual(chooseCaseVariant(packed, 'lip', 'rose', true), packed);
  assert.deepEqual(summarizeCase(['lip', 'tool'], packed, () => 189000, 299000, true), {
    filled: 1, count: 2, itemsTotal: 378000, total: 677000, canAdd: true,
  });
  const removed = removeCaseVariant(packed, 'lip', 'pink');
  assert.deepEqual(removed, { lip: [{ variantId: 'rose', quantity: 1 }] });
  assert.deepEqual(packed, { lip: [{ variantId: 'pink', quantity: 1 }, { variantId: 'rose', quantity: 1 }] });
  assert.equal(summarizeCase(['lip', 'tool'], packed, () => undefined, 299000, true).canAdd, false);
});

test('quantities count units, respect the stock limit and preserve an earlier cart snapshot', () => {
  const { setCaseVariantQuantity, chooseCaseVariant, summarizeCase } = model;
  const packed = setCaseVariantQuantity({}, 'lip', 'pink', 3, 2);
  assert.deepEqual(summarizeCase(['lip'], packed, () => 189000, 299000, true), {
    filled: 1, count: 2, itemsTotal: 378000, total: 677000, canAdd: true,
  });
  const changed = setCaseVariantQuantity(packed, 'lip', 'pink', 1, 2);
  assert.deepEqual(chooseCaseVariant(packed, 'lip', 'rose', true, 'pink').lip, [{ variantId: 'rose', quantity: 2 }]);
  assert.equal(changed.lip[0].quantity, 1);
  assert.equal(packed.lip[0].quantity, 2);
});
