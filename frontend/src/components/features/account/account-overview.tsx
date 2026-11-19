'use client';
import Link from 'next/link';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { api, ApiError } from '@/lib/api';
import { Icon } from '@/components/ui/icon';
import { useAccountPreview, type Customer } from './account-context';
import { EmailVerificationBanner } from './email-verification';

function fieldErrors(error: unknown): Record<string, string> {
  return error instanceof ApiError ? Object.fromEntries(Object.entries(error.errors).map(([key, values]) => [key, values[0]])) : {};
}
function focusError(form: HTMLFormElement, errors: Record<string, string>) {
  // Do not interpolate server-provided keys into a selector.
  for (const input of Array.from(form.querySelectorAll<HTMLInputElement>('input'))) {
    if (errors[input.name]) { input.focus(); break; }
  }
}

export function LiveOverview() {
  const { user, addresses, wishlist, refresh } = useAccountPreview();
  if (!user) return null;
  const cards = [
    { href: '/tai-khoan/don-hang', count: user.orders_count, label: 'Đơn hàng', action: user.orders_count === 0 ? 'Xem lịch sử đơn hàng' : 'Theo dõi đơn hàng' },
    { href: '/tai-khoan/dia-chi', count: user.addresses_count ?? addresses.length, label: 'Địa chỉ', action: (user.addresses_count ?? addresses.length) === 0 ? 'Thêm địa chỉ đầu tiên' : 'Quản lý địa chỉ' },
    { href: '/tai-khoan/yeu-thich', count: user.wishlist_count ?? wishlist.length, label: 'Yêu thích', action: (user.wishlist_count ?? wishlist.length) === 0 ? 'Xem danh sách yêu thích' : 'Xem sản phẩm đã lưu' },
  ];
  return <section className="account-overview" aria-label="Tổng quan tài khoản">
    <p className="account-greeting">Chào {user.name}, chúc bạn một ngày thật đẹp.</p>
    {user.email_verified === false && <EmailVerificationBanner email={user.email} onVerified={() => { void refresh?.(); }} />}
    <div className="account-shortcuts account-stat-cards">{cards.map(card => <Link key={card.href} href={card.href}>
      <strong className="account-stat-value">{card.count ?? '—'}</strong>
      <span className="account-stat-label">{card.label}</span>
      <span className="account-stat-action">{card.action}<Icon name="chevron" /></span>
    </Link>)}</div>
    {(user.wishlist_count ?? wishlist.length) === 0 && <p className="account-discovery">Chưa có lựa chọn yêu thích? <Link href="/products">Khám phá sản phẩm</Link></p>}
    <div className="account-form-sections">
      <ProfileForm key={user.id} user={user} refresh={refresh} />
      <PasswordForm key={user.id} user={user} refresh={refresh} />
    </div>
  </section>;
}

function ProfileForm({ user, refresh }: { user: Customer; refresh?: () => Promise<void> }) {
  const [editing, setEditing] = useState(false);
  const editButton = useRef<HTMLButtonElement>(null);
  const formRef = useRef<HTMLFormElement>(null);
  const wasEditing = useRef(false);
  const [name, setName] = useState(user.name);
  const [phone, setPhone] = useState(user.phone ?? '');
  const [baseline, setBaseline] = useState({ name: user.name, phone: user.phone ?? '' });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [notice, setNotice] = useState('');
  const [busy, setBusy] = useState(false);
  const submitting = useRef(false);
  const changed = name.trim() !== baseline.name || phone.trim() !== baseline.phone;
  useEffect(() => {
    if (editing) formRef.current?.querySelector<HTMLInputElement>('[name="name"]')?.focus();
    else if (wasEditing.current) editButton.current?.focus();
    wasEditing.current = editing;
  }, [editing]);
  useEffect(() => {
    if (formRef.current) focusError(formRef.current, errors);
  }, [errors]);
  const [emailName, emailDomain] = user.email.split('@');
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (submitting.current || !changed) return;
    const form = event.currentTarget;
    const next: Record<string, string> = {};
    if (!name.trim()) next.name = 'Vui lòng nhập họ và tên.';
    else if (name.trim().length > 150) next.name = 'Họ và tên tối đa 150 ký tự.';
    if (phone.trim() && !/^(0[35789][0-9]{8}|\+84[35789][0-9]{8})$/.test(phone.trim())) next.phone = 'Nhập số điện thoại Việt Nam hợp lệ, không có dấu cách. Ví dụ: 0901234567.';
    setErrors(next); setNotice('');
    if (Object.keys(next).length) { focusError(form, next); return; }
    submitting.current = true; setBusy(true);
    try {
      const { data } = await api<{ data: Customer }>('customer/me', { method: 'PATCH', body: JSON.stringify({ name: name.trim(), phone: phone.trim() || null }) });
      setName(data.name); setPhone(data.phone ?? ''); setBaseline({ name: data.name, phone: data.phone ?? '' });
      setNotice('Đã lưu hồ sơ.');
      await refresh?.();
      setEditing(false);
    } catch (error) {
      const next = fieldErrors(error); setErrors(next);
      setNotice(error instanceof Error ? error.message : 'Không thể lưu hồ sơ.');
    } finally { submitting.current = false; setBusy(false); }
  }
  return <section className="account-form-section" aria-labelledby="profile-title">
    <div className="account-section-heading">
      <h2 id="profile-title">Hồ sơ</h2>
      <button ref={editButton} type="button" className="text-link account-edit-button" aria-expanded={editing} aria-controls="profile-editor" disabled={busy} onClick={() => {
        setName(user.name); setPhone(user.phone ?? '');
        setBaseline({ name: user.name, phone: user.phone ?? '' });
        setErrors({}); setNotice(''); setEditing(true);
      }}>Chỉnh sửa</button>
    </div>
    <p className="account-section-description">Thông tin liên hệ của bạn.</p>
    {!editing && <dl className="account-profile-summary">
      <div><dt>Họ và tên</dt><dd>{baseline.name}</dd></div>
      <div><dt>Số điện thoại</dt><dd>{baseline.phone || 'Chưa bổ sung'}</dd></div>
      <div><dt>Email</dt><dd>{emailName.slice(0, 1)}•••@{emailDomain}</dd></div>
    </dl>}
    <div id="profile-editor" hidden={!editing}>
      {editing && <form ref={formRef} noValidate onSubmit={submit} aria-busy={busy} className="account-profile-form">
        <div className="checkout-field">
          <label htmlFor="profile-name">Họ và tên</label>
          <input id="profile-name" name="name" value={name} onChange={event => { setName(event.target.value); setErrors(previous => { const next = { ...previous }; delete next.name; return next; }); setNotice(''); }} placeholder="Nhập họ và tên của bạn" autoComplete="name" required maxLength={150} disabled={busy} aria-invalid={!!errors.name} aria-describedby={errors.name ? 'profile-name-error' : undefined} />
          {errors.name && <p id="profile-name-error" className="field-error">{errors.name}</p>}
        </div>
        <div className="checkout-field">
          <label htmlFor="profile-phone">Số điện thoại <span>(không bắt buộc)</span></label>
          <input id="profile-phone" name="phone" type="tel" inputMode="tel" value={phone} onChange={event => { setPhone(event.target.value); setErrors(previous => { const next = { ...previous }; delete next.phone; return next; }); setNotice(''); }} placeholder="Ví dụ: 0901234567" autoComplete="tel" maxLength={20} disabled={busy} aria-invalid={!!errors.phone} aria-describedby={errors.phone ? 'profile-phone-error' : undefined} />
          {errors.phone && <p id="profile-phone-error" className="field-error">{errors.phone}</p>}
        </div>
        <div className="checkout-field account-profile-email">
          <span className="account-email-label">Email</span>
          <p className="account-email-value">{user.email}</p>
          <p id="profile-email-hint" className="account-field-hint">Email dùng để đăng nhập và không thể thay đổi tại đây.</p>
        </div>
        <div className="account-form-actions">
          <button type="submit" className="button" disabled={busy || !changed}>{busy ? 'Đang lưu…' : 'Lưu thay đổi'}</button>
          <button type="button" className="text-link account-edit-button" disabled={busy} onClick={() => {
            setName(baseline.name); setPhone(baseline.phone); setErrors({}); setNotice(''); setEditing(false);
          }}>Hủy</button>
        </div>
      </form>}
    </div>
    <p role={Object.keys(errors).length ? 'alert' : 'status'} className="account-form-notice">{notice}</p>
  </section>;
}

function PasswordForm({ user, refresh }: { user: Customer; refresh?: () => Promise<void> }) {
  const setup = user.password_status === 'unset';
  const verified = !!(setup && user.google_setup_enabled && user.google_setup_verified);
  const canEdit = user.password_status === 'set' || verified;
  const label = setup ? 'Thiết lập mật khẩu' : 'Đổi mật khẩu';
  const setupHref = process.env.NEXT_PUBLIC_API_URL?.replace(/\/$/, '') + '/customer/oauth/google/redirect?purpose=password_setup';
  // Coming back from the Google confirmation opens the editor straight away.
  const [editing, setEditing] = useState(verified);
  const editButton = useRef<HTMLButtonElement>(null);
  const formRef = useRef<HTMLFormElement>(null);
  const wasEditing = useRef(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [notice, setNotice] = useState('');
  const [busy, setBusy] = useState(false);
  const [visible, setVisible] = useState<Record<string, boolean>>({});
  const submitting = useRef(false);
  useEffect(() => {
    if (new URLSearchParams(window.location.search).get('security') === 'retry') {
      setNotice('Chưa xác nhận được tài khoản Google. Hãy thử lại hoặc nhận liên kết qua email.');
    }
  }, []);
  useEffect(() => {
    if (editing) formRef.current?.querySelector<HTMLInputElement>('input')?.focus();
    else if (wasEditing.current) editButton.current?.focus();
    wasEditing.current = editing;
  }, [editing]);
  useEffect(() => {
    if (formRef.current) focusError(formRef.current, errors);
  }, [errors]);
  const fields = [
    ...(setup ? [] : [{ name: 'current_password', label: 'Mật khẩu hiện tại', placeholder: 'Nhập mật khẩu hiện tại' }]),
    { name: 'password', label: 'Mật khẩu mới', placeholder: 'Tạo mật khẩu mới' },
    { name: 'password_confirmation', label: 'Xác nhận mật khẩu mới', placeholder: 'Nhập lại mật khẩu mới' },
  ];
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (submitting.current) return;
    const form = event.currentTarget;
    const body = Object.fromEntries(new FormData(form));
    const next: Record<string, string> = {};
    for (const field of fields) {
      const value = String(body[field.name] ?? '');
      if (!value) next[field.name] = `Vui lòng ${field.placeholder.toLowerCase()}.`;
      else if (value.length > 72 || (field.name !== 'current_password' && value.length < 12)) next[field.name] = 'Mật khẩu cần từ 12 đến 72 ký tự.';
    }
    if (body.password_confirmation && body.password !== body.password_confirmation) next.password_confirmation = 'Mật khẩu xác nhận chưa khớp.';
    setErrors(next); setNotice('');
    if (Object.keys(next).length) { focusError(form, next); return; }
    submitting.current = true; setBusy(true);
    try {
      await api(setup ? 'customer/password/setup' : 'customer/password', { method: setup ? 'POST' : 'PUT', body: JSON.stringify(body) });
      form.reset(); setVisible({}); setNotice(setup ? 'Đã thiết lập mật khẩu.' : 'Đã đổi mật khẩu.');
      setEditing(false);
      await refresh?.();
    } catch (error) {
      setErrors(fieldErrors(error)); setNotice(error instanceof Error ? error.message : 'Không thể cập nhật mật khẩu.');
      if (setup) await refresh?.();
    } finally { submitting.current = false; setBusy(false); }
  }
  return <section className="account-form-section account-password-section" aria-labelledby="password-title">
    <div className="account-section-heading">
      <h2 id="password-title">Bảo mật</h2>
      {canEdit && <button ref={editButton} type="button" className="text-link account-edit-button" aria-expanded={editing} aria-controls="password-editor" disabled={busy} onClick={() => {
        setErrors({}); setNotice(''); setVisible({}); setEditing(true);
      }}>{setup ? 'Thiết lập' : 'Thay đổi'}</button>}
    </div>
    {!!user.login_methods?.length && <p className="account-section-description">Phương thức đăng nhập: {user.login_methods.map(method => method === 'password' ? 'Email và mật khẩu' : method === 'google' ? 'Google' : method).join(', ')}</p>}
    {user.password_status === 'set' && <p className="account-section-description">Dùng mật khẩu riêng cho tài khoản này.</p>}
    {setup && <p className="account-section-description">Bạn đang đăng nhập bằng Google. Bạn có thể tạo mật khẩu để đăng nhập bằng email.</p>}
    {setup && !verified && user.google_setup_enabled && process.env.NEXT_PUBLIC_API_URL && <a className="button" href={setupHref}>Thiết lập mật khẩu</a>}
    {user.password_status === 'unknown' && <p className="account-section-description">Xác minh qua email để đặt mật khẩu cho tài khoản này.</p>}
    <Link className="text-link" href="/tai-khoan/quen-mat-khau">{user.password_status === 'set' ? 'Quên mật khẩu' : 'Gửi liên kết qua email'}</Link>
    {canEdit && <div id="password-editor" hidden={!editing}>
      {editing && <form ref={formRef} noValidate onSubmit={submit} aria-busy={busy} className="account-password-form">
        {fields.map(field => <div className="checkout-field" key={field.name}>
          <label htmlFor={`account-${field.name}`}>{field.label}</label>
          <div className="account-password-input">
            <input id={`account-${field.name}`} name={field.name} type={visible[field.name] ? 'text' : 'password'} placeholder={field.placeholder} required maxLength={72} minLength={field.name === 'current_password' ? undefined : 12} autoComplete={field.name === 'current_password' ? 'current-password' : 'new-password'} disabled={busy} aria-invalid={!!errors[field.name]} aria-describedby={[field.name === 'password' ? 'account-password-hint' : '', errors[field.name] ? `account-${field.name}-error` : ''].filter(Boolean).join(' ') || undefined} />
            <button type="button" disabled={busy} aria-label={`${visible[field.name] ? 'Ẩn' : 'Hiện'} ${field.label.toLocaleLowerCase('vi')}`} aria-pressed={!!visible[field.name]} aria-controls={`account-${field.name}`} onClick={() => setVisible(previous => ({ ...previous, [field.name]: !previous[field.name] }))}>{visible[field.name] ? 'Ẩn' : 'Hiện'}</button>
          </div>
          {field.name === 'password' && <p id="account-password-hint" className="account-field-hint">Sử dụng từ 12 đến 72 ký tự. Không dùng lại mật khẩu của tài khoản khác.</p>}
          {errors[field.name] && <p id={`account-${field.name}-error`} className="field-error">{errors[field.name]}</p>}
        </div>)}
        <div className="account-form-actions">
          <button type="submit" className="button account-secondary-button" disabled={busy}>{busy ? 'Đang cập nhật…' : label}</button>
          <button type="button" className="text-link account-edit-button" disabled={busy} onClick={() => {
            formRef.current?.reset(); setVisible({}); setErrors({}); setNotice(''); setEditing(false);
          }}>Hủy</button>
        </div>
      </form>}
    </div>}
    <p role={Object.keys(errors).length ? 'alert' : 'status'} className="account-form-notice">{notice}</p>
  </section>;
}
