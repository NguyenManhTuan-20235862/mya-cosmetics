import Image from 'next/image';
import { CategoryAction } from './categories';
export function Editorial() {
  return (
    <section className="editorial container" aria-labelledby="editorial-title">
      <div className="editorial-image">
        <Image src="/images/makeup-hero.webp" alt="Son môi và phấn má hồng trên bục rose, ảnh minh họa" fill sizes="(max-width: 768px) 100vw, 45vw" />
        <span className="editorial-stamp">THE<br /><em>rose</em><br />EDIT</span>
      </div>
      <div className="editorial-copy">
        <p className="eyebrow">HÔM NAY, THÊM CHÚT HỒNG</p>
        <h2 id="editorial-title">Banner <em>cảm hứng</em></h2>
        <p>Một màu son thân thuộc, một chút má hồng. Đôi khi, những điểm nhấn nhỏ là tất cả những gì bạn cần cho một ngày mới.</p>
        <CategoryAction slug="son-moi">Tìm sắc son của bạn</CategoryAction>
      </div>
    </section>
  );
}
