'use client';
export default function GlobalError({reset}:{reset:()=>void}){
  return <html lang="vi"><body style={{margin:0,background:'#fffaf8',color:'#392b2f',fontFamily:'sans-serif'}}><main style={{maxWidth:640,margin:'12vh auto',padding:24}}><p>MYA COSMETICS</p><h1>Chưa kết nối được cửa hàng.</h1><p role="alert">Hệ thống tạm thời chưa sẵn sàng. Vui lòng thử tải lại.</p><button onClick={reset} style={{padding:'12px 24px',cursor:'pointer'}}>Thử lại</button></main></body></html>;
}
