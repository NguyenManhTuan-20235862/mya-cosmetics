import Image from 'next/image';
import { CategoryAction } from './categories';
export function Editorial() {
  return (
    <section className="editorial container" aria-labelledby="editorial-title">
      <div className="editorial-image">
        <Image src="/images/makeup-hero.webp" alt="Son môi và phấn má hồng trên bục rose, ảnh minh họa" fill sizes="(max-width: 768px) 100vw, 45vw" />
      </div>
      <div className="editorial-copy">
        <h2 id="editorial-title">Hôm nay, thêm chút <em>hồng</em></h2>
        <p>Một màu son thân thuộc, một chút má hồng. Đôi khi, những điểm nhấn nhỏ là tất cả những gì bạn cần cho một ngày mới.</p>
        <CategoryAction slug="son-moi">Tìm sắc son của bạn</CategoryAction>
      </div>
    </section>
  );
}
