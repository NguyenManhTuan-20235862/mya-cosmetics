const accountRoutes = {
  '/tai-khoan/don-hang': { label: 'Đơn hàng', prompt: 'Đăng nhập để xem và theo dõi đơn hàng của bạn.' },
  '/tai-khoan/dia-chi': { label: 'Sổ địa chỉ', prompt: 'Đăng nhập để quản lý địa chỉ nhận hàng đã lưu.' },
  '/tai-khoan/yeu-thich': { label: 'Yêu thích', prompt: 'Đăng nhập để xem các sản phẩm bạn đã lưu.' },
} as const;

export type AccountSection = keyof typeof accountRoutes;
export const accountSections = Object.entries(accountRoutes) as [AccountSection, typeof accountRoutes[AccountSection]][];

export function accountSection(path: string) {
  return accountSections.find(([href]) => path === href || path.startsWith(`${href}/`));
}

export function accountReturnPath(from: string | null) {
  if (from === 'checkout') return '/dat-hang';
  // Returning to the product the customer was reviewing. Slugs are lowercase words joined by hyphens.
  if (from && /^\/products\/[a-z0-9]+(?:-[a-z0-9]+)*$/.test(from)) return from;
  if (from && accountSections.some(([href]) => href === from)) return from;
  if (from && /^\/tai-khoan\/don-hang\/[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i.test(from)) return from;
  return '/tai-khoan';
}

export function accountAuthHref(mode: 'login' | 'register', from: string | null = null) {
  const path = mode === 'login' ? '/tai-khoan/dang-nhap' : '/tai-khoan/dang-ky';
  return from && accountReturnPath(from) !== '/tai-khoan' ? `${path}?from=${encodeURIComponent(from)}` : path;
}
