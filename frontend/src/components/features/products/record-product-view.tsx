'use client';

import { useEffect } from 'react';
import { rememberProductView } from '@/lib/recently-viewed';
import type { HomepageData } from '@/types/catalog';

export function RecordProductView({ source, slug }: { source: HomepageData['source']; slug: string }) {
  useEffect(() => rememberProductView(source, slug), [source, slug]);
  return null;
}
