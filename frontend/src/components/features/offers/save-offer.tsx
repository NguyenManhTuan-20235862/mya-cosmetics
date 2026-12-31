'use client';

import { createContext, useContext, useEffect, useState, type ReactNode } from 'react';
import { readSavedCoupon, saveCoupon } from '@/lib/saved-coupon';

const SavedOfferContext = createContext<{
  code: string | null;
  save: (code: string) => boolean;
}>({ code: null, save: () => false });

export function SavedOfferProvider({ children }: { children: ReactNode }) {
  const [code, setCode] = useState<string | null>(null);

  useEffect(() => {
    setCode(readSavedCoupon());
  }, []);

  function save(nextCode: string) {
    if (!saveCoupon(nextCode)) return false;
    setCode(nextCode);
    return true;
  }

  return (
    <SavedOfferContext.Provider value={{ code, save }}>
      {children}
    </SavedOfferContext.Provider>
  );
}

export function SaveOfferButton({ code }: { code: string }) {
  const saved = useContext(SavedOfferContext);
  const [saveFailed, setSaveFailed] = useState(false);
  const isSaved = code === saved.code;
  const label = isSaved ? 'Đã lưu' : 'Lưu mã';

  return (
    <div className="offer-action">
      <button
        className="button secondary"
        type="button"
        aria-label={`${label} ${code}`}
        onClick={() => setSaveFailed(!saved.save(code))}
      >
        {label}
      </button>
      <p className="offer-notice" aria-live="polite">
        {saveFailed
          ? 'Chưa lưu được mã. Bạn có thể sao chép mã để nhập khi đặt hàng.'
          : isSaved && 'Mã sẽ được điền sẵn khi đặt hàng.'}
      </p>
    </div>
  );
}
