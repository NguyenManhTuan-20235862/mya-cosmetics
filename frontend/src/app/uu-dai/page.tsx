import type { Metadata } from 'next';
import Link from 'next/link';
import { Suspense } from 'react';
import { CheckoutShell } from '@/components/features/checkout/checkout-shell';
import { ContentBreadcrumb } from '@/components/features/content/content-ui';
import { SavedOfferProvider, SaveOfferButton } from '@/components/features/offers/save-offer';
import { formatPrice } from '@/lib/catalog';
import { getPublicOffers } from '@/services/offers';
import type { PublicOffer } from '@/types/offers';
import '@/styles/content.css';
import '@/styles/offers.css';

export const metadata: Metadata = { title: 'Ưu đãi — Mya Cosmetics' };

const percent = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 2 });
const expiry = new Intl.DateTimeFormat('vi-VN', {
  timeZone: 'Asia/Ho_Chi_Minh',
  day: '2-digit',
  month: '2-digit',
  year: 'numeric',
  hour: '2-digit',
  minute: '2-digit',
  hourCycle: 'h23',
});

function formatExpiry(date: string) {
  const parts = Object.fromEntries(expiry.formatToParts(new Date(date)).map(({ type, value }) => [type, value]));
  return `${parts.day}/${parts.month}/${parts.year} ${parts.hour}:${parts.minute}`;
}

function OfferCard({ offer, verifiedEmail }: { offer: PublicOffer; verifiedEmail: boolean }) {
  const value = Number(offer.value);
  const discount = offer.type === 'percent' ? `${percent.format(value)}%` : formatPrice(value);
  const minOrder = Number(offer.min_order);

  return (
    <li className="offer-card">
      <h2>Giảm {discount}</h2>
      <code className="offer-code">{offer.code}</code>
      <ul className="offer-terms">
        {minOrder > 0 && <li>Đơn từ {formatPrice(minOrder)}</li>}
        {offer.max_discount !== null && <li>Giảm tối đa {formatPrice(Number(offer.max_discount))}</li>}
        <li>{offer.ends_at
          ? <>Hạn đến <time dateTime={offer.ends_at}>{formatExpiry(offer.ends_at)}</time></>
          : 'Không giới hạn thời gian'}
        </li>
        <li>Mỗi tài khoản dùng {offer.per_user_limit} lần</li>
        <li>{verifiedEmail ? 'Cần đăng nhập và đã xác minh email' : 'Cần đăng nhập'}</li>
      </ul>
      <SaveOfferButton code={offer.code} />
    </li>
  );
}

async function OfferList() {
  const offers = await getPublicOffers();
  if (!offers) return null;

  if (!offers.data.length) {
    return (
      <div className="content-disclosure">
        <p>Hiện chưa có ưu đãi công khai.</p>
        <Link className="text-link" href="/products">Xem sản phẩm</Link>
      </div>
    );
  }

  return (
    <SavedOfferProvider>
      <ul className="offers-grid">
        {offers.data.map(offer => (
          <OfferCard key={offer.code} offer={offer} verifiedEmail={offers.meta.requires_verified_email} />
        ))}
      </ul>
    </SavedOfferProvider>
  );
}

export default function OffersPage() {
  return (
    <CheckoutShell notice="Ưu đãi sẽ hiển thị khi kết nối dữ liệu cửa hàng.">
      <div className="container content-page">
        <ContentBreadcrumb label="Ưu đãi" />
        <header className="content-heading"><h1>Ưu đãi</h1></header>
        <Suspense fallback={<p role="status">Đang tải ưu đãi…</p>}>
          <OfferList />
        </Suspense>
      </div>
    </CheckoutShell>
  );
}
