import './globals.css';
export const metadata = { title: 'Mya Cosmetics — Infrastructure', description: 'Catalog scaffold' };
export default function Layout({ children }: Readonly<{ children: React.ReactNode }>) {
  return <html lang="vi"><body>{children}</body></html>;
}
