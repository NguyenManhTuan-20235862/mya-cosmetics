export type ContactInput = { name: string; phone: string; email: string; message: string };
export type ContactErrors = Partial<Record<keyof ContactInput, string>>;
export function validateContact(input: ContactInput): { value: ContactInput; errors: ContactErrors } {
  const value = { name: input.name.trim(), phone: input.phone.trim().replace(/[\s().-]/g, '').replace(/^\+84/, '0').replace(/^84(?=\d{9}$)/, '0'), email: input.email.trim(), message: input.message.trim() };
  const errors: ContactErrors = {};
  if (!value.name || value.name.length > 150) errors.name = 'Nhập họ tên, tối đa 150 ký tự.';
  if (!value.message || value.message.length > 5000) errors.message = 'Nhập nội dung hỗ trợ, tối đa 5.000 ký tự.';
  if (!value.phone && !value.email) { errors.phone = 'Nhập số điện thoại hoặc email để có kênh phản hồi.'; errors.email = 'Cần ít nhất một kênh liên hệ.'; }
  if (value.phone && !/^0[35789]\d{8}$/.test(value.phone)) errors.phone = 'Nhập số di động Việt Nam hợp lệ, dạng 0 hoặc +84.';
  if (value.email && (value.email.length > 255 || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value.email))) errors.email = 'Nhập địa chỉ email hợp lệ, tối đa 255 ký tự.';
  return { value, errors };
}
