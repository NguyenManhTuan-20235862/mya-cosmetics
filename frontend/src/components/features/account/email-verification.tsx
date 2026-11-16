'use client';
import { useEffect, useRef, useState } from 'react';
import Link from 'next/link';
import { useSearchParams } from 'next/navigation';
import { api } from '@/lib/api';

type Status = 'working' | 'done' | 'failed';

/** Opens from the link in the verification email. Works whether or not the customer is signed in. */
export function VerifyEmail() {
  const params = useSearchParams();
  const [status, setStatus] = useState<Status>('working');
  const [message, setMessage] = useState('');
  const started = useRef(false);
  useEffect(() => {
    if (started.current) return;
    started.current = true;
    const body = Object.fromEntries(['id', 'hash', 'expires', 'signature'].map(key => [key, params.get(key) ?? '']));
    if (Object.values(body).some(value => !value)) {
      setStatus('failed');
      setMessage('Liên kết xác minh không đầy đủ. Hãy mở lại liên kết trong email.');
      return;
    }
    api('customer/verify', { method: 'POST', body: JSON.stringify(body) })
      .then(() => { setStatus('done'); window.dispatchEvent(new Event('mya:session')); })
      .catch(error => { setStatus('failed'); setMessage(error instanceof Error ? error.message : 'Không thể xác minh email.'); });
  }, [params]);
  return <div className="auth-layout">
    <section className="auth-intro">
      <p className="eyebrow">MAKEUP, YOUR WAY</p>
      <h1>Xác minh<br /><em>email của bạn.</em></h1>
      <p>Email đã xác minh giúp bạn nhận lại mật khẩu và dùng mã giảm giá.</p>
    </section>
    <section className="auth-form" aria-labelledby="verify-title" aria-busy={status === 'working'}>
      <h2 id="verify-title">Xác minh email</h2>
      {status === 'working' && <p role="status">Đang xác minh…</p>}
      {status === 'done' && <p className="auth-notice auth-notice--success" role="status">Email đã được xác minh. Cảm ơn bạn!</p>}
      {status === 'failed' && <>
        <p className="auth-notice" role="alert">{message}</p>
        <p className="auth-hint">Đăng nhập rồi bấm “Gửi lại email xác minh” trong trang Tài khoản để nhận liên kết mới.</p>
      </>}
      {status !== 'working' && <div className="auth-actions"><div className="auth-secondary-links">
        <Link className="text-link" href="/tai-khoan">Đến trang tài khoản</Link>
        <Link className="text-link" href="/products">Tiếp tục mua sắm</Link>
      </div></div>}
    </section>
  </div>;
}

/** Shown in the account overview while the customer's email is unverified. */
export function EmailVerificationBanner({ email, onVerified }: { email: string; onVerified?: () => void }) {
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState<{ text: string; success: boolean } | null>(null);
  async function resend() {
    if (busy) return;
    setBusy(true); setNotice(null);
    try {
      const { message, data } = await api<{ message: string; data: { email_verified: boolean } }>('customer/email/verification-notification', { method: 'POST' });
      setNotice({ text: message, success: true });
      if (data.email_verified) onVerified?.();
    } catch (error) {
      setNotice({ text: error instanceof Error ? error.message : 'Không thể gửi email xác minh.', success: false });
    } finally { setBusy(false); }
  }
  return <section className="account-verify-banner" aria-labelledby="verify-banner-title">
    <h2 id="verify-banner-title">Xác minh email của bạn</h2>
    <p>Chúng tôi đã gửi liên kết xác minh tới <strong>{email}</strong>. Bạn cần xác minh email trước khi dùng mã giảm giá.</p>
    <button type="button" className="button" onClick={resend} disabled={busy}>{busy ? 'Đang gửi…' : 'Gửi lại email xác minh'}</button>
    {notice && <p className={notice.success ? 'auth-notice auth-notice--success' : 'auth-notice'} role={notice.success ? 'status' : 'alert'}>{notice.text}</p>}
  </section>;
}
