'use client';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import Link from 'next/link';
import Image from 'next/image';
import { useRouter, useSearchParams } from 'next/navigation';
import { api, ApiError } from '@/lib/api';
import { accountAuthHref, accountReturnPath } from '@/lib/account-navigation';

// Hand off the email once during client navigation, without putting it in the URL or storage.
let resetEmailForLogin: string | null = null;

export function LiveAuth({ mode = 'login' }: { mode?: 'login' | 'register' | 'forgot' | 'reset' }) {
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [notice, setNotice] = useState<{ message: string; success: boolean } | null>(null);
  const [busy, setBusy] = useState(false);
  const [visiblePasswords, setVisiblePasswords] = useState<Record<string, boolean>>({});
  const submitting = useRef(false);
  const pendingFocus = useRef<string | null>(null);
  const formElement = useRef<HTMLFormElement>(null);
  useEffect(() => {
    if (mode !== 'login' || resetEmailForLogin === null || !formElement.current) return;
    const email = formElement.current.querySelector<HTMLInputElement>('input[name="email"]');
    if (email) email.value = resetEmailForLogin;
    resetEmailForLogin = null;
    setNotice({ message: 'Đã đặt lại mật khẩu. Hãy đăng nhập bằng mật khẩu mới.', success: true });
    formElement.current.querySelector<HTMLInputElement>('input[name="password"]')?.focus();
  }, [mode]);
  useEffect(() => {
    if (!busy && pendingFocus.current) {
      formElement.current?.querySelector<HTMLInputElement>(`[name="${pendingFocus.current}"]`)?.focus();
      pendingFocus.current = null;
    }
  }, [busy, errors]);
  const router = useRouter();
  const params = useSearchParams();
  const from = params.get('from');
  const oauth = mode === 'login' ? params.get('oauth') : null;
  const linking = oauth === 'confirm' || oauth === 'link-error';
  const returnPath = oauth
    ? accountReturnPath(params.get('return') === '/dat-hang' ? 'checkout' : params.get('return'))
    : accountReturnPath(from);
  const googleApi = process.env.NEXT_PUBLIC_API_URL;
  const googleHref = process.env.NEXT_PUBLIC_GOOGLE_LOGIN === '1' && googleApi && ['login', 'register'].includes(mode)
    ? `${googleApi.replace(/\/$/, '')}/customer/oauth/google/redirect?${new URLSearchParams({ return: returnPath, ...(linking ? { link: '1' } : {}) })}`
    : null;
  const labels = { login: 'Đăng nhập', register: 'Đăng ký', forgot: 'Quên mật khẩu', reset: 'Đặt lại mật khẩu' };
  const submitLabel = mode === 'forgot' ? 'Gửi hướng dẫn đặt lại mật khẩu' : labels[mode];
  const fields = [
    ...(mode === 'register' ? [{ name: 'name', label: 'Họ và tên', type: 'text', placeholder: 'Nhập họ và tên của bạn' }] : []),
    { name: 'email', label: 'Email', type: 'email', placeholder: 'Nhập email của bạn' },
    ...(mode === 'forgot' ? [] : [{ name: 'password', label: 'Mật khẩu', type: 'password', placeholder: mode === 'login' ? 'Nhập mật khẩu' : 'Tạo mật khẩu' }]),
    ...(['register', 'reset'].includes(mode) ? [{ name: 'password_confirmation', label: 'Xác nhận mật khẩu', type: 'password', placeholder: 'Nhập lại mật khẩu' }] : []),
  ];
  function focusError(form: HTMLFormElement, next: Record<string, string>) {
    const field = fields.find(item => next[item.name]);
    pendingFocus.current = field?.name ?? (mode === 'login' && next.credentials ? 'password' : null);
  }
  function editField(name: string) {
    setErrors(previous => {
      const next = { ...previous };
      delete next[name];
      delete next.credentials;
      if (name === 'password') delete next.password_confirmation;
      return next;
    });
    setNotice(null);
  }
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (submitting.current) return;
    const form = event.currentTarget;
    const body = Object.fromEntries(new FormData(form));
    const next: Record<string, string> = {};
    for (const field of fields) {
      const input = form.elements.namedItem(field.name) as HTMLInputElement;
      const value = String(body[field.name] ?? '');
      if (!value.trim()) next[field.name] = `Vui lòng ${field.placeholder.toLowerCase()}.`;
      else if (input.validity.typeMismatch) next[field.name] = 'Vui lòng nhập email hợp lệ.';
      else if (field.type === 'password' && mode !== 'login' && value.length < 12) next[field.name] = 'Mật khẩu cần ít nhất 12 ký tự.';
      else if (value.length > input.maxLength) next[field.name] = `Tối đa ${input.maxLength} ký tự.`;
    }
    if (body.password_confirmation && body.password_confirmation !== body.password) next.password_confirmation = 'Mật khẩu xác nhận chưa khớp.';
    setErrors(next); setNotice(null);
    if (Object.keys(next).length) { focusError(form, next); return; }
    if (mode === 'reset') body.token = params.get('token') ?? '';
    submitting.current = true; setBusy(true);
    try {
      await api(`customer/${mode}`, { method: 'POST', body: JSON.stringify(body) });
      for (const input of form.querySelectorAll<HTMLInputElement>('input[name=password], input[name=password_confirmation]')) input.value = '';
      setVisiblePasswords({});
      if (mode === 'login' || mode === 'register') {
        window.dispatchEvent(new Event('mya:session'));
        router.replace(oauth === 'link' && googleHref
          ? `/tai-khoan/dang-nhap?${new URLSearchParams({ oauth: 'confirm', return: returnPath })}`
          : returnPath);
      } else if (mode === 'reset') {
        resetEmailForLogin = String(body.email).trim();
        router.replace('/tai-khoan/dang-nhap');
      } else {
        setNotice({
          message: 'Hãy kiểm tra hộp thư. Nếu email này đã đăng ký, bạn sẽ nhận được liên kết đặt lại mật khẩu. Nếu chưa thấy, hãy kiểm tra thư rác.',
          success: true,
        });
      }
    } catch (error) {
      if (error instanceof ApiError) {
        const fieldErrors = Object.fromEntries(Object.entries(error.errors).map(([key, values]) => [key, values[0]]));
        setErrors(fieldErrors);
        focusError(form, fieldErrors);
        if (mode === 'login' && fieldErrors.credentials) return;
      }
      setNotice({ message: error instanceof Error ? error.message : 'Không thể xử lý.', success: false });
    } finally { submitting.current = false; setBusy(false); }
  }
  return <div className="auth-layout">
    <section className="auth-intro">
      <p className="eyebrow">MAKEUP, YOUR WAY</p>
      <h1>Một nơi lưu<br /><em>những điều bạn thích.</em></h1>
      <p>Lưu địa chỉ, theo dõi đơn và chọn những sản phẩm bạn yêu.</p>
    </section>
    <section className="auth-form" aria-labelledby="auth-form-title">
      <h2 id="auth-form-title">{labels[mode]}</h2>
      {oauth === 'link' && <p role="status">Đăng nhập bằng mật khẩu Mya để tiếp tục liên kết Google.</p>}
      {oauth === 'blocked' && <p role="alert">Tài khoản này không thể đăng nhập bằng Google.</p>}
      {oauth === 'error' && <p role="alert">Không thể hoàn tất đăng nhập Google. Vui lòng thử lại.</p>}
      {oauth === 'link-error' && <p role="alert">Không thể liên kết Google. Hãy thử lại với tài khoản Google có cùng email.</p>}
      {googleHref && linking && <div className="auth-demo">
        <p>Chọn tài khoản Google có cùng email để xác nhận liên kết.</p>
        <a className="button secondary" href={googleHref}>Xác nhận liên kết Google</a>
        <Link className="text-link" href={returnPath}>Bỏ qua</Link>
      </div>}
      {(!linking || !googleHref) && <>
      {mode === 'login' && notice?.success && <p className="auth-notice auth-notice--success" role="status">{notice.message}</p>}
      {['login', 'register'].includes(mode) && oauth !== 'link' && <>
        <div className="auth-social" aria-label="Đăng nhập bằng mạng xã hội">
          {googleHref ? <a className="auth-social-button" href={googleHref}>
            <Image src="/images/auth/google.png" alt="" width={20} height={20} />
            <span>Tiếp tục với Google</span>
          </a> : <button className="auth-social-button" type="button" disabled aria-describedby="google-unavailable">
            <Image src="/images/auth/google.png" alt="" width={20} height={20} />
            <span>Tiếp tục với Google</span>
          </button>}
          {!googleHref && <p id="google-unavailable" className="auth-provider-note">Đăng nhập Google hiện chưa khả dụng.</p>}
          <button className="auth-social-button" type="button" disabled aria-describedby="facebook-unavailable">
            <Image src="/images/auth/facebook.png" alt="" width={20} height={20} />
            <span>Tiếp tục với Facebook</span>
          </button>
          <p id="facebook-unavailable" className="auth-provider-note">Đăng nhập Facebook hiện chưa khả dụng.</p>
        </div>
        <div className="auth-divider"><span>HOẶC</span></div>
      </>}
      <form ref={formElement} noValidate onSubmit={submit} aria-busy={busy}>
        {fields.map(field => {
          const hint = field.name === 'password' && mode !== 'login';
          const describedBy = [hint ? 'auth-password-hint' : '', errors[field.name] ? `auth-${field.name}-error` : ''].filter(Boolean).join(' ') || undefined;
          return <div className="checkout-field" key={field.name}>
            <label htmlFor={`auth-${field.name}`}>{field.label}</label>
            <div className={field.type === 'password' ? 'account-password-input' : undefined}>
            <input id={`auth-${field.name}`} name={field.name} type={field.type === 'password' && visiblePasswords[field.name] ? 'text' : field.type} placeholder={field.placeholder} required
              defaultValue={field.name === 'email' && mode === 'reset' ? params.get('email') ?? '' : undefined}
              minLength={field.type === 'password' && mode !== 'login' ? 12 : undefined}
              maxLength={field.type === 'password' ? 72 : field.name === 'name' ? 150 : 255}
              autoComplete={field.type === 'password' ? mode === 'login' ? 'current-password' : 'new-password' : field.name}
              disabled={busy} aria-invalid={!!errors[field.name]} aria-describedby={describedBy} onChange={() => editField(field.name)} />
            {field.type === 'password' && <button type="button" disabled={busy}
              aria-label={`${visiblePasswords[field.name] ? 'Ẩn' : 'Hiện'} ${field.label.toLowerCase()}`}
              aria-controls={`auth-${field.name}`} aria-pressed={Boolean(visiblePasswords[field.name])}
              onClick={() => setVisiblePasswords(previous => ({ ...previous, [field.name]: !previous[field.name] }))}>
              {visiblePasswords[field.name] ? 'Ẩn' : 'Hiện'}
            </button>}
            </div>
            {hint && <p className="auth-hint" id="auth-password-hint">Sử dụng từ 12 đến 72 ký tự cho mật khẩu.</p>}
            {errors[field.name] && <p className="field-error" id={`auth-${field.name}-error`}>{errors[field.name]}</p>}
          </div>;
        })}
        {mode === 'login' && errors.credentials && <p className="field-error" role="alert">{errors.credentials}</p>}
        <button className="button" type="submit" disabled={busy}>{busy ? 'Đang xử lý…' : submitLabel}</button>
      </form>
      </>}
      {notice && !(mode === 'login' && notice.success) && <p className={notice.success ? 'auth-notice auth-notice--success' : 'auth-notice'} role={notice.success ? 'status' : 'alert'}>{notice.message}</p>}
      <div className="auth-actions">
        <div className="auth-secondary-links">
          <Link className="text-link" href={mode === 'login' ? accountAuthHref('register', from) : accountAuthHref('login', mode === 'register' ? from : null)}>{mode === 'login' ? 'Đăng ký' : 'Đã có tài khoản? Đăng nhập'}</Link>
          {mode === 'login' && <Link className="text-link" href="/tai-khoan/quen-mat-khau">Quên mật khẩu</Link>}
        </div>
        <Link className="text-link auth-guest-link" href="/dat-hang">Đặt hàng không cần tài khoản</Link>
      </div>
    </section>
  </div>;
}
