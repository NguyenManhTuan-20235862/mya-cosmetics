'use client';

import Link from 'next/link';
import { usePathname } from 'next/navigation';
import type { ComponentPropsWithRef } from 'react';
import { catalogDocumentHref } from '@/lib/catalog-list';

type Props = ComponentPropsWithRef<'a'> & { href: string };

export function CatalogNavigationLink({ href, ...props }: Props) {
  const pathname = usePathname();
  return href.split('?', 1)[0] === pathname
    ? <a {...props} href={catalogDocumentHref(href)} />
    : <Link {...props} href={href} />;
}
