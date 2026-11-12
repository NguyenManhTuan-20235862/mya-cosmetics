'use client';
import { Icon } from '@/components/ui/icon';
import { useAccountPreview } from './account-context';
export function FavoriteButton({ id, name, compact = false }: { id: string; name: string; compact?: boolean }) {
  const { wishlist, toggleWishlist, ready, live, user } = useAccountPreview();
  const saved = wishlist.includes(id);
  if (compact && !ready) return null;

  const needsLogin = live && ready && !user;
  const label = needsLogin ? 'Đăng nhập để lưu yêu thích' : saved ? 'Bỏ yêu thích' : 'Lưu vào yêu thích';
  return (
    <button className={compact ? 'favorite-button' : 'text-link favorite-detail'}
      disabled={!ready} aria-pressed={needsLogin ? undefined : saved}
      aria-label={`${label} ${name}`} onClick={() => toggleWishlist(id)}>
      <Icon name="heart" fill={saved ? 'currentColor' : 'none'} />
      {!compact && (saved ? 'Bỏ yêu thích' : label)}
    </button>
  );
}
