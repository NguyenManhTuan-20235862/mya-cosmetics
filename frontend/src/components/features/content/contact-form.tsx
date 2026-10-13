'use client';
import { useRef, useState } from 'react';
import { validateContact, type ContactInput, type ContactErrors } from '@/lib/contact-preview';
import { api,ApiError } from '@/lib/api';
import { useCart } from '../cart/cart-context';
export function ContactForm() {
  const [input, setInput] = useState<ContactInput>({ name: '', phone: '', email: '', message: '' });
  const [errors, setErrors] = useState<ContactErrors>({});
  const [checked, setChecked] = useState(false);
  const {live}=useCart();const [busy,setBusy]=useState(false);const [notice,setNotice]=useState('');const key=useRef<string|null>(null);const submitted=useRef('');
  const form = useRef<HTMLFormElement>(null);
  function change(key: keyof ContactInput, value: string) { setInput(previous => ({ ...previous, [key]: value })); setErrors(previous => ({ ...previous, [key]: undefined })); setChecked(false); }
  return <form ref={form} className="contact-preview-form" noValidate onSubmit={async event => {
    event.preventDefault(); const result = validateContact(input); setErrors(result.errors); setChecked(false);
    const first = Object.keys(result.errors)[0];
    if (first) { form.current?.querySelector<HTMLInputElement | HTMLTextAreaElement>(`[name="${first}"]`)?.focus(); return; }
    setInput(result.value);
    if(!live){setChecked(true);return;}if(busy)return;setBusy(true);setNotice('');
    const serialized=JSON.stringify(result.value);if(submitted.current!==serialized){key.current=crypto.randomUUID();submitted.current=serialized;}
    try{const response=await api<{message:string}>('contact',{method:'POST',body:JSON.stringify({...result.value,request_key:key.current})});setChecked(true);setNotice(response.message);}catch(e){if(e instanceof ApiError)setErrors(Object.fromEntries(Object.entries(e.errors).map(([k,v])=>[k,v[0]])));setNotice(e instanceof Error ? e.message : 'Chưa rõ yêu cầu đã gửi. Thử lại với cùng nội dung.');}finally{setBusy(false);}
  }}><h2>Bạn muốn được hỗ trợ gì?</h2><p>Họ tên và nội dung là bắt buộc. Nhập ít nhất số điện thoại hoặc email.</p><div className="contact-fields">{(['name', 'phone', 'email', 'message'] as const).map(key => {
    const label = { name: 'Họ và tên *', phone: 'Số điện thoại', email: 'Email', message: 'Nội dung cần hỗ trợ *' }[key];
    const props = { id: `contact-${key}`, name: key, value: input[key], required: key === 'name' || key === 'message', maxLength: { name: 150, phone: 30, email: 255, message: 5000 }[key], 'aria-invalid': !!errors[key], 'aria-describedby': errors[key] ? `contact-${key}-error` : undefined, onChange: (event: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) => change(key, event.target.value) };
    return <div className={`checkout-field contact-${key}`} key={key}><label htmlFor={`contact-${key}`}>{label}</label>{key === 'message' ? <textarea {...props} rows={6} /> : <input {...props} type={key === 'phone' ? 'tel' : key === 'email' ? 'email' : 'text'} autoComplete="off" />}{errors[key] && <p className="field-error" id={`contact-${key}-error`}>{errors[key]}</p>}</div>;
  })}</div><p className="contact-privacy">Thông tin được gửi đến shop để phản hồi yêu cầu của bạn.</p><button className="button" type="submit" disabled={checked || busy}>{busy ? 'Đang gửi…' : 'Gửi yêu cầu ↗'}</button>{!live && checked && <p className="content-disclosure" role="status">Thông tin hợp lệ để thử giao diện. <strong>Yêu cầu chưa gửi đến shop.</strong> Dữ liệu vẫn được giữ trong form để bạn chỉnh sửa.</p>}{notice && <p role="status">{notice}</p>}</form>;
}
