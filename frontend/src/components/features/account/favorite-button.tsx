'use client';
import { Icon } from '@/components/ui/icon';
import { useAccountPreview } from './account-context';
export function FavoriteButton({ id, name, compact = false }: { id: string; name: string; compact?: boolean }) {
  const { wishlist, toggleWishlist, ready } = useAccountPreview(); const saved = wishlist.includes(id);
  return <button className={compact ? 'favorite-button' : 'text-link favorite-detail'} disabled={!ready} aria-pressed={saved} aria-label={`${saved ? 'Bỏ yêu thích' : 'Yêu thích'} ${name}`} onClick={() => toggleWishlist(id)}><Icon name="heart" fill={saved ? 'currentColor' : 'none'} />{!compact && (saved ? 'Đã yêu thích trong tab' : 'Lưu vào yêu thích')}</button>;
}
