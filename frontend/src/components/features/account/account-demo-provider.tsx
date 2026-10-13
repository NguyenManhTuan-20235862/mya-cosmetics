'use client';
import { useEffect,useRef,useState,type ReactNode } from 'react';
import { AccountContext as Context } from './account-context';
import { ACCOUNT_PREVIEW_KEY,emptyAccount,readAccountPreview,removePreviewAddress,savePreviewAddress,type AccountPreview } from '@/lib/account-preview';
export default function DemoAccountProvider({ children }: { children: ReactNode }) {
  const [state, setState] = useState(emptyAccount);
  const current = useRef(state);
  const [ready, setReady] = useState(false);
  const [message, setMessage] = useState('');
  useEffect(() => {
    try { const restored = readAccountPreview(sessionStorage.getItem(ACCOUNT_PREVIEW_KEY)); current.current = restored; setState(restored); }
    catch { setMessage('Không thể đọc dữ liệu minh họa đã lưu. Bắt đầu phiên trống.'); }
    setReady(true);
  }, []);
  function commit(next: AccountPreview, notice: string): boolean {
    if (!ready) return false;
    try { const clean = readAccountPreview(JSON.stringify(next)); sessionStorage.setItem(ACCOUNT_PREVIEW_KEY, JSON.stringify(clean)); current.current = clean; setState(clean); setMessage(notice); return true; }
    catch { setMessage('Không thể lưu thay đổi trong tab này. Dữ liệu trước đó vẫn được giữ.'); return false; }
  }
  return <Context.Provider value={{ ...state, ready, message,
    enterDemo: () => commit({ ...current.current, demo: true }, 'Đã mở chế độ trải nghiệm, chưa đăng nhập tài khoản thật.'),
    exitDemo: () => commit({ ...current.current, demo: false, addresses: [] }, 'Đã thoát demo và xóa địa chỉ minh họa. Giỏ và yêu thích trong tab vẫn được giữ.'),
    toggleWishlist: id => { const saved = current.current.wishlist.includes(id); if (!saved && current.current.wishlist.length >= 200) { setMessage('Tối đa 200 sản phẩm yêu thích trong bản minh họa.'); return; } commit({ ...current.current, wishlist: saved ? current.current.wishlist.filter(value => value !== id) : [...current.current.wishlist, id] }, saved ? 'Đã bỏ yêu thích trong tab này.' : 'Đã lưu yêu thích trong tab này, chưa đồng bộ tài khoản.'); },
    saveAddress: address => { if (!current.current.demo) return false; if (current.current.addresses.length >= 20 && !current.current.addresses.some(row => row.id === address.id)) { setMessage('Tối đa 20 địa chỉ minh họa.'); return false; } return commit({ ...current.current, addresses: savePreviewAddress(current.current.addresses, address) }, 'Đã lưu địa chỉ minh họa trong tab này.'); },
    removeAddress: id => { if (current.current.demo) commit({ ...current.current, addresses: removePreviewAddress(current.current.addresses, id) }, 'Đã xóa địa chỉ minh họa.'); },
    setDefault: id => { if (current.current.demo && current.current.addresses.some(row => row.id === id)) commit({ ...current.current, addresses: current.current.addresses.map(row => ({ ...row, isDefault: row.id === id })) }, 'Đã đổi địa chỉ mặc định minh họa.'); },
  }}>{children}</Context.Provider>;
}
