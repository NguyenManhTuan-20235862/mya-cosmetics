export const MAX_REVIEW_IMAGES = 3;
export const REVIEW_IMAGE_ACCEPT = 'image/jpeg,image/png,image/webp';
const SERVER_LIMIT = 5 * 1024 * 1024;
const MAX_SOURCE = 25 * 1024 * 1024;
const MAX_EDGE = 1600;
const KEEP_AS_IS = 1.5 * 1024 * 1024;

/**
 * Phone photos are often larger than the 5 MB server limit. Large images are scaled down in the browser
 * so they upload faster and are accepted; the server still decodes and re-encodes every file.
 */
export async function prepareReviewImage(file: File): Promise<File> {
  if (!/^image\/(jpeg|png|webp)$/.test(file.type)) throw new Error(`“${file.name}” không phải ảnh JPG, PNG hoặc WebP.`);
  if (file.size > MAX_SOURCE) throw new Error(`“${file.name}” quá lớn (tối đa 25 MB).`);
  const bitmap = await createImageBitmap(file).catch(() => null);
  if (!bitmap) {
    if (file.size > SERVER_LIMIT) throw new Error(`Không đọc được “${file.name}”. Hãy chọn ảnh nhỏ hơn 5 MB.`);
    return file;
  }
  const scale = Math.min(1, MAX_EDGE / Math.max(bitmap.width, bitmap.height));
  if (scale === 1 && file.size <= KEEP_AS_IS) { bitmap.close(); return file; }
  const canvas = document.createElement('canvas');
  canvas.width = Math.max(1, Math.round(bitmap.width * scale));
  canvas.height = Math.max(1, Math.round(bitmap.height * scale));
  const context = canvas.getContext('2d');
  if (!context) { bitmap.close(); if (file.size > SERVER_LIMIT) throw new Error(`Hãy chọn ảnh nhỏ hơn 5 MB cho “${file.name}”.`); return file; }
  context.fillStyle = '#fff';
  context.fillRect(0, 0, canvas.width, canvas.height);
  context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
  bitmap.close();
  const blob = await new Promise<Blob | null>(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.85));
  if (!blob || blob.size > SERVER_LIMIT) {
    if (!blob && file.size <= SERVER_LIMIT) return file;
    throw new Error(`“${file.name}” vẫn quá lớn sau khi thu nhỏ. Hãy chọn ảnh khác.`);
  }
  return new File([blob], `${file.name.replace(/\.[^.]+$/, '') || 'anh'}.jpg`, { type: 'image/jpeg' });
}
