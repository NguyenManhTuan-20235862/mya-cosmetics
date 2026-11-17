'use client';
import '@/styles/reviews.css';
import { useEffect, useId, useRef, useState, type FormEvent } from 'react';
import { api, ApiError } from '@/lib/api';
import { MAX_REVIEW_IMAGES, REVIEW_IMAGE_ACCEPT, prepareReviewImage } from '@/lib/review-images';

type Picked = { id: string; file: File; url: string };

/** One review for one purchased product, with up to three photos. */
export function ReviewForm({ orderId, products, onSubmitted }: {
  orderId: string;
  products: { id: string; name: string }[];
  onSubmitted?: (message: string) => void;
}) {
  const uid = useId();
  const [productId, setProductId] = useState(products[0]?.id ?? '');
  const [rating, setRating] = useState(5);
  const [content, setContent] = useState('');
  const [images, setImages] = useState<Picked[]>([]);
  const [busy, setBusy] = useState(false);
  const [preparing, setPreparing] = useState(false);
  const [problems, setProblems] = useState<string[]>([]);
  const [done, setDone] = useState('');
  const submitting = useRef(false);
  const urls = useRef<string[]>([]);
  const fileInput = useRef<HTMLInputElement>(null);
  const problemRef = useRef<HTMLDivElement>(null);

  useEffect(() => () => { urls.current.forEach(url => URL.revokeObjectURL(url)); }, []);
  useEffect(() => { if (problems.length) problemRef.current?.focus(); }, [problems]);

  async function addFiles(list: FileList | null) {
    const chosen = Array.from(list ?? []);
    if (fileInput.current) fileInput.current.value = '';
    if (!chosen.length) return;
    const room = MAX_REVIEW_IMAGES - images.length;
    const notes: string[] = [];
    if (chosen.length > room) notes.push(`Chỉ đính kèm tối đa ${MAX_REVIEW_IMAGES} ảnh.`);
    setPreparing(true);
    const added: Picked[] = [];
    for (const file of chosen.slice(0, Math.max(0, room))) {
      try {
        const prepared = await prepareReviewImage(file);
        const url = URL.createObjectURL(prepared);
        urls.current.push(url);
        added.push({ id: crypto.randomUUID(), file: prepared, url });
      } catch (error) { notes.push(error instanceof Error ? error.message : 'Không đọc được ảnh.'); }
    }
    setImages(previous => [...previous, ...added].slice(0, MAX_REVIEW_IMAGES));
    setProblems(notes);
    setPreparing(false);
  }

  function removeImage(id: string) {
    setImages(previous => {
      const gone = previous.find(image => image.id === id);
      if (gone) { URL.revokeObjectURL(gone.url); urls.current = urls.current.filter(url => url !== gone.url); }
      return previous.filter(image => image.id !== id);
    });
    setProblems([]);
    fileInput.current?.focus();
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (submitting.current || preparing) return;
    submitting.current = true; setBusy(true); setProblems([]);
    const body = new FormData();
    body.set('product_id', productId);
    body.set('rating', String(rating));
    if (content.trim()) body.set('content', content.trim());
    images.forEach(image => body.append('images[]', image.file, image.file.name));
    try {
      const reply = await api<{ message: string }>(`customer/orders/${encodeURIComponent(orderId)}/reviews`, {
        method: 'POST', body, signal: AbortSignal.timeout(120000),
      });
      setDone(reply.message);
      onSubmitted?.(reply.message);
    } catch (error) {
      if (error instanceof ApiError) {
        const fields = Object.values(error.errors).flat();
        setProblems(fields.length ? [...new Set(fields)] : [error.message]);
      } else setProblems([error instanceof Error && error.name !== 'TimeoutError' ? error.message : 'Gửi đánh giá quá lâu. Kiểm tra kết nối rồi thử lại; ảnh và nội dung bạn nhập vẫn được giữ.']);
    } finally { submitting.current = false; setBusy(false); }
  }

  if (done) return <p className="review-form-done" role="status">{done}</p>;
  return <form className="review-form" onSubmit={submit} aria-busy={busy} noValidate>
    {products.length > 1
      ? <div className="checkout-field">
        <label htmlFor={`${uid}-product`}>Sản phẩm</label>
        <select id={`${uid}-product`} value={productId} disabled={busy} onChange={event => setProductId(event.target.value)}>
          {products.map(product => <option key={product.id} value={product.id}>{product.name}</option>)}
        </select>
      </div>
      : <p className="review-form-product">{products[0]?.name}</p>}
    <fieldset className="review-rating" disabled={busy}>
      <legend>Bạn chấm mấy sao?</legend>
      <div>
        {[1, 2, 3, 4, 5].map(value => <label key={value} className={value <= rating ? 'is-on' : undefined}>
          <input type="radio" name={`${uid}-rating`} value={value} checked={rating === value} onChange={() => setRating(value)} />
          <span aria-hidden="true">★</span><span className="sr-only">{value} sao</span>
        </label>)}
      </div>
      <p aria-live="polite">{['', 'Rất tệ', 'Chưa tốt', 'Bình thường', 'Tốt', 'Rất tốt'][rating]}</p>
    </fieldset>
    <div className="checkout-field">
      <label htmlFor={`${uid}-content`}>Chia sẻ trải nghiệm <span>(không bắt buộc)</span></label>
      <textarea id={`${uid}-content`} rows={4} maxLength={2000} value={content} disabled={busy} placeholder="Màu sắc, chất son, độ bền, cảm nhận của bạn…" onChange={event => setContent(event.target.value)} />
    </div>
    <div className="review-photos">
      <p className="review-photos-title" id={`${uid}-photos`}>Ảnh thực tế <span>(tối đa {MAX_REVIEW_IMAGES} ảnh, JPG/PNG/WebP)</span></p>
      <ul aria-labelledby={`${uid}-photos`}>
        {images.map((image, index) => <li key={image.id}>
          {/* Object URL of a file the customer just picked; next/image cannot optimize it. */}
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img src={image.url} alt={`Ảnh đã chọn ${index + 1}`} width={88} height={88} />
          <button type="button" className="review-photo-remove" disabled={busy} aria-label={`Bỏ ảnh ${index + 1}`} onClick={() => removeImage(image.id)}>×</button>
        </li>)}
        {images.length < MAX_REVIEW_IMAGES && <li>
          <label className="review-photo-add">
            <input ref={fileInput} type="file" accept={REVIEW_IMAGE_ACCEPT} multiple disabled={busy || preparing} onChange={event => void addFiles(event.target.files)} />
            <span>{preparing ? 'Đang xử lý…' : '+ Thêm ảnh'}</span>
          </label>
        </li>}
      </ul>
    </div>
    {problems.length > 0 && <div className="field-error review-form-error" role="alert" tabIndex={-1} ref={problemRef}>
      {problems.map(problem => <p key={problem}>{problem}</p>)}
    </div>}
    <button className="button" type="submit" disabled={busy || preparing || !productId}>{busy ? 'Đang gửi…' : 'Gửi đánh giá'}</button>
    <p className="review-form-note">Đánh giá được shop duyệt trước khi hiển thị trên website.</p>
  </form>;
}
