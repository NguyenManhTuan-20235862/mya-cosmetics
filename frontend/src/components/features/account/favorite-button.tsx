'use client';
import { useSyncExternalStore } from 'react';
import { Icon } from '@/components/ui/icon';
import { useAccountPreview } from './account-context';

const subscribeToHydration = () => () => {};
const clientSnapshot = () => true;
const serverSnapshot = () => false;

export function FavoriteButton({ id, name, compact = false }: { id: string; name: string; compact?: boolean }) {
  const { wishlist, toggleWishlist, ready, live, user } = useAccountPreview();
  // Suspense can hydrate this button after the account provider has already updated.
  const hydrated = useSyncExternalStore(subscribeToHydration, clientSnapshot, serverSnapshot);
  const available = hydrated && ready;
  const saved = hydrated && wishlist.includes(id);
  if (compact && !available) return null;

  const needsLogin = live && available && !user;
  const label = needsLogin ? 'Đăng nhập để lưu yêu thích' : saved ? 'Bỏ yêu thích' : 'Lưu vào yêu thích';
  return (
    <button className={compact ? 'favorite-button' : 'text-link favorite-detail'}
      disabled={!available} aria-pressed={needsLogin ? undefined : saved}
      aria-label={`${label} ${name}`} onClick={() => toggleWishlist(id)}>
      <Icon name="heart" fill={saved ? 'currentColor' : 'none'} />
      {!compact && (saved ? 'Bỏ yêu thích' : label)}
    </button>
  );
}
