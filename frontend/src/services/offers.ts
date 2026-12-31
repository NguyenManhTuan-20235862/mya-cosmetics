import 'server-only';
import { cache } from 'react';
import { serverApi } from '@/lib/server-api';
import type { PublicOffersResponse } from '@/types/offers';

export const getPublicOffers = cache(async () => {
  if (process.env.STOREFRONT_MODE === 'preview') return null;

  return serverApi<PublicOffersResponse>('offers');
});
