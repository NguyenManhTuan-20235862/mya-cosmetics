export const SAVED_COUPON_KEY = 'mya.checkout.saved-coupon.v1';

export function readSavedCoupon() {
  try {
    return sessionStorage.getItem(SAVED_COUPON_KEY);
  } catch {
    return null;
  }
}

export function saveCoupon(code: string) {
  try {
    sessionStorage.setItem(SAVED_COUPON_KEY, code);
    return true;
  } catch {
    return false;
  }
}

export function clearSavedCoupon() {
  try {
    sessionStorage.removeItem(SAVED_COUPON_KEY);
  } catch {
    // Việc dọn mã không được cản trở chuyển trang sau khi đặt hàng.
  }
}
