'use client';
import { useEffect, useRef, useState } from 'react';
import { useAccountPreview } from './account-context';
import { validateReceiver, type Receiver, type ReceiverErrors } from '@/lib/checkout';
import type { PreviewAddress } from '@/lib/account-preview';
const blank = (): PreviewAddress => ({ id: '', label: '', receiver_name: '', receiver_phone: '', province: '', ward: '', street: '', customer_note: '', isDefault: false });
const fields: [keyof Receiver, string, number][] = [['receiver_name', 'Họ và tên người nhận', 150], ['receiver_phone', 'Số điện thoại', 30], ['province', 'Tỉnh / thành phố', 100], ['ward', 'Phường / xã', 100], ['street', 'Số nhà, tên đường', 255]];
const autocomplete: Partial<Record<keyof Receiver, string>> = { receiver_name: 'shipping name', receiver_phone: 'shipping tel', province: 'shipping address-level1', ward: 'shipping address-level2', street: 'shipping address-line1' };
export function AddressBook() {
  const { addresses, saveAddress, removeAddress, setDefault, live } = useAccountPreview();
  const [draft, setDraft] = useState<PreviewAddress | null>(null); const [errors, setErrors] = useState<ReceiverErrors>({});
  const form = useRef<HTMLFormElement>(null);
  const submitting = useRef(false);
  const [busy, setBusy] = useState(false);
  const editing = draft !== null;
  const isSavedDefault = addresses.some(address => address.id === draft?.id && address.isDefault);
  const addButton = useRef<HTMLButtonElement>(null);
  const returnFocus = useRef<HTMLButtonElement | null>(null);
  useEffect(() => {
    if (editing) form.current?.querySelector<HTMLInputElement>('#address-receiver_name')?.focus();
    else { returnFocus.current?.focus(); returnFocus.current = null; }
  }, [editing]);
  return <section><div className="address-heading"><div><p className="eyebrow">ĐỊA CHỈ NHẬN HÀNG</p><h2>Sổ địa chỉ</h2></div><button ref={addButton} className="button" disabled={busy} onClick={() => { returnFocus.current = addButton.current; setDraft(blank()); setErrors({}); }}>Thêm địa chỉ</button></div><p className="account-copy">Địa chỉ đã lưu giúp điền nhanh khi đặt hàng.</p>{draft && <form ref={form} className="address-form" aria-busy={busy} noValidate onSubmit={async event => { event.preventDefault(); if (submitting.current) return; const validated = validateReceiver(draft); setErrors(validated.errors); if (Object.keys(validated.errors).length) { form.current?.querySelector<HTMLInputElement>(`[name="${Object.keys(validated.errors)[0]}"]`)?.focus(); return; } submitting.current = true; setBusy(true); try { if (await saveAddress({ ...draft, ...validated.value, isDefault: isSavedDefault || draft.isDefault, label: draft.label.trim(), id: draft.id || (live ? '' : `demo-${crypto.randomUUID()}`) })) setDraft(null); } finally { submitting.current = false; setBusy(false); } }}><h3>{draft.id ? 'Sửa địa chỉ' : 'Địa chỉ mới'}</h3><fieldset disabled={busy} className="address-fields"><legend className="sr-only">Thông tin địa chỉ</legend><div className="receiver-fields"><div className="checkout-field"><label htmlFor="address-label">Tên gợi nhớ (không bắt buộc)</label><input id="address-label" maxLength={50} value={draft.label} placeholder="Nhà / Văn phòng" onChange={event => setDraft({ ...draft, label: event.target.value })} /></div>{fields.map(([key, label, max]) => <div className={`checkout-field field-${key}`} key={key}><label htmlFor={`address-${key}`}>{label} *</label><input id={`address-${key}`} name={key} type={key === 'receiver_phone' ? 'tel' : 'text'} required autoComplete={autocomplete[key]} maxLength={max} value={draft[key]} aria-invalid={!!errors[key]} aria-describedby={errors[key] ? `address-${key}-error` : undefined} onChange={event => { setDraft({ ...draft, [key]: event.target.value }); setErrors({ ...errors, [key]: undefined }); }} />{errors[key] && <p className="field-error" id={`address-${key}-error`}>{errors[key]}</p>}</div>)}</div>
    <label className="address-default">
      <input
        type="checkbox"
        checked={isSavedDefault || draft.isDefault}
        disabled={isSavedDefault}
        aria-describedby={isSavedDefault ? 'address-default-hint' : undefined}
        onChange={event => setDraft({ ...draft, isDefault: event.target.checked })}
      />
      Địa chỉ mặc định
    </label>
    {isSavedDefault && <p id="address-default-hint" className="address-default-hint">Để đổi địa chỉ mặc định, chọn “Đặt mặc định” trên một địa chỉ khác.</p>}
    <div className="address-actions"><button className="button" type="submit" disabled={busy}>{busy ? 'Đang lưu…' : 'Lưu địa chỉ'}</button><button className="text-link" type="button" onClick={() => setDraft(null)}>Hủy chỉnh sửa</button></div></fieldset></form>}{!addresses.length && !draft && <div className="account-empty"><h3>Chưa lưu địa chỉ nào</h3><p>Lưu địa chỉ để điền nhanh khi đặt hàng.</p></div>}<div className="address-grid">{addresses.map(address => <article className="address-card" key={address.id}><div className="address-card-heading"><h3>{address.label || 'Địa chỉ nhận hàng'}</h3>{address.isDefault && <span>Mặc định</span>}</div><p><strong>{address.receiver_name}</strong><br />{address.receiver_phone}</p><p>{address.street}, {address.ward}, {address.province}</p><div className="address-actions"><button className="text-link" disabled={busy} onClick={event => { returnFocus.current = event.currentTarget; setDraft({ ...address, isDefault: false }); setErrors({}); }}>Sửa {address.label || 'địa chỉ'}</button>{!address.isDefault && <button className="text-link" disabled={busy} onClick={() => setDefault(address.id)}>Đặt mặc định</button>}<button className="text-link" disabled={busy} onClick={() => removeAddress(address.id)}>Xóa {address.label || 'địa chỉ'}</button></div></article>)}</div></section>;
}
