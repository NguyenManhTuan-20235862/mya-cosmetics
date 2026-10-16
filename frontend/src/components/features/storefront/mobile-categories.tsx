'use client';
import { useId, useState } from 'react';
import Link from 'next/link';
import type { Category } from '@/types/catalog';
import { categoryGroups } from '@/lib/category-tree';
import { Icon } from '@/components/ui/icon';

export function MobileCategories({ categories, onNavigate }: { categories: Category[]; onNavigate: () => void }) {
  const [open, setOpen] = useState<string | null>(null);
  const id = useId();
  return <div className="mobile-category-tree">{categoryGroups(categories).map(({ category, children }) => <div key={category.id}>
    <div className="mobile-category-parent">
      <Link href={`/categories/${category.slug}`} onClick={onNavigate}>{category.name}</Link>
      {children.length > 0 && <button type="button" aria-label={`${open === category.id ? 'Đóng' : 'Mở'} danh mục con của ${category.name}`} aria-expanded={open === category.id} aria-controls={`${id}-${category.id}`} onClick={() => setOpen(open === category.id ? null : category.id)}><Icon name="chevron" /></button>}
    </div>
    {children.length > 0 && <ul id={`${id}-${category.id}`} hidden={open !== category.id}>{children.map(child => <li key={child.id}><Link href={`/categories/${child.slug}`} onClick={onNavigate}>{child.name}</Link></li>)}</ul>}
  </div>)}</div>;
}
