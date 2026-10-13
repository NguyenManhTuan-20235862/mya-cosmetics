export type Article = {
  slug: string; title: string; excerpt: string; image: string; imageAlt: string;
  sections: { heading: string; text: string; tips?: string[] }[];
};
// Editorial fixtures, not published posts from the shop. No invented dates or authors.
export const articles: Article[] = [
  {
    slug: 'chon-mau-son-cho-moi-ngay', title: 'Một màu son, nhiều cách là bạn.',
    excerpt: 'Bắt đầu từ sắc độ bạn thấy thoải mái, rồi thử một cách tô khác cho ngày mới.',
    image: '/images/makeup-hero.webp', imageAlt: 'Hình minh họa trang điểm tông hồng của Mya',
    sections: [
      { heading: 'Chọn từ cảm giác của bạn', text: 'Một màu son dễ dùng là màu bạn muốn mang theo mỗi ngày. Thử màu trong ánh sáng tự nhiên và quan sát cùng tổng thể gương mặt, thay vì chỉ nhìn màu trên màn hình.' },
      { heading: 'Thay đổi cách tô trước khi đổi màu', text: 'Cùng một thỏi son có thể tạo nhiều cảm giác khi thay đổi lượng son và độ rõ của viền môi.', tips: ['Tán một lớp mỏng để thử sắc độ nhẹ.', 'Tô từ giữa môi rồi tán ra ngoài để viền mềm hơn.', 'Thử riêng trên môi sạch; màu nền môi có thể làm kết quả khác ảnh.'] },
      { heading: 'Thử, quan sát, chọn lại', text: 'Màu hiển thị và cảm nhận chất son có thể khác giữa các thiết bị và từng người. Bài viết này là nội dung minh họa, không thay thế thông tin hướng dẫn của sản phẩm cụ thể.' },
    ],
  },
  {
    slug: 'lop-nen-mong-nhe', title: 'Lớp nền nhẹ, bắt đầu từ một chút.',
    excerpt: 'Thử từng lớp mỏng để tìm mức che phủ vừa đủ cho cách trang điểm của bạn.',
    image: '/images/makeup-hero.webp', imageAlt: 'Ảnh minh họa bộ trang điểm trong ánh sáng dịu',
    sections: [
      { heading: 'Đừng vội phủ cả gương mặt', text: 'Bắt đầu với lượng nhỏ, tán đều và quan sát kết quả trước khi thêm. Cách này giúp bạn kiểm soát lượng sản phẩm và nhận ra vùng nào thực sự cần thêm độ che phủ.' },
      { heading: 'Quan sát dưới nhiều ánh sáng', text: 'Kiểm tra màu ở vùng gần đường hàm trong ánh sáng tự nhiên. Ánh đèn và màn hình có thể làm sắc độ trông khác thực tế.' },
      { heading: 'Giữ dụng cụ sạch', text: 'Làm sạch dụng cụ theo hướng dẫn của nhà sản xuất và để khô trước khi sử dụng. Nếu sản phẩm gây khó chịu, ngừng sử dụng và tìm tư vấn phù hợp.' },
    ],
  },
  {
    slug: 'phan-ma-va-sac-son', title: 'Phấn má & sắc son: một cuộc phối màu nhỏ.',
    excerpt: 'Không cần một quy tắc cứng. Hãy bắt đầu với một điểm nhấn và cân bằng phần còn lại.',
    image: '/images/makeup-hero.webp', imageAlt: 'Ảnh minh họa sắc hồng trong bộ trang điểm',
    sections: [
      { heading: 'Một điểm nhấn trước', text: 'Nếu chọn môi làm điểm nhấn, bạn có thể thử phấn má nhẹ hơn. Khi muốn nhấn vào má, hãy quan sát tổng thể trước khi tăng độ đậm của son.' },
      { heading: 'Thêm màu từng chút', text: 'Lấy ít sản phẩm, tán nhẹ rồi kiểm tra ở ánh sáng bạn thường gặp trong ngày. Đây là gợi ý thử nghiệm, không phải quy tắc dành cho mọi gương mặt.' },
    ],
  },
  {
    slug: 'tui-trang-diem-vua-du', title: 'Một túi trang điểm vừa đủ.',
    excerpt: 'Chọn theo thói quen dùng thực tế, thay vì cố mang theo mọi thứ.',
    image: '/images/makeup-hero.webp', imageAlt: 'Ảnh minh họa sản phẩm cho túi trang điểm',
    sections: [{ heading: 'Nhìn lại những món hay dùng', text: 'Bắt đầu từ những sản phẩm bạn đã biết cách dùng và cảm thấy thoải mái. Kiểm tra hạn dùng, tình trạng sản phẩm và hướng dẫn bảo quản trước khi mang theo.' }, { heading: 'Chừa chỗ cho sở thích mới', text: 'Bạn có thể thử một sắc son hoặc một cách nhấn mắt khác. Không cần thay cả bộ trang điểm chỉ để có một cảm giác mới.' }],
  },
];

export const shippingSections = [
  { heading: 'Phạm vi giao hàng', text: 'Cần cửa hàng xác nhận khu vực phục vụ và các địa chỉ có thể tiếp nhận đơn.' },
  { heading: 'Xử lý đơn & vận chuyển', text: 'Chưa công bố thời gian xử lý hoặc thời gian giao dự kiến. Không có cam kết giao nhanh trong bản xem trước này.' },
  { heading: 'Phí vận chuyển', text: 'Phí giao hàng chưa xác định, phù hợp với checkout minh họa hiện tại. Tổng dự kiến ở checkout chưa bao gồm phí giao hàng. Cần xác nhận cách tính phí trước khi triển khai đặt hàng thật.' },
  { heading: 'Theo dõi đơn & giao không thành công', text: 'Chưa có theo dõi vận chuyển công khai. Cần cửa hàng xác nhận cách thông báo tình trạng đơn và xử lý khi giao không thành công.' },
];
export const returnSections = [
  { heading: 'Phạm vi & điều kiện áp dụng', text: 'Cần cửa hàng xác nhận điều kiện đổi trả theo từng loại sản phẩm. Chưa công bố quy tắc cho sản phẩm đã mở hộp hoặc đã sử dụng.' },
  { heading: 'Thời hạn & thông tin cần cung cấp', text: 'Chưa xác nhận thời hạn tiếp nhận. Cửa hàng cần quy định thông tin đơn hàng và hình ảnh cần cung cấp khi có yêu cầu.' },
  { heading: 'Hàng hư hỏng hoặc giao sai', text: 'Quy trình tiếp nhận, kiểm tra và phương án xử lý cần được cửa hàng xác nhận. Bản xem trước không đưa ra cam kết đổi mới hoặc hoàn tiền.' },
  { heading: 'Các bước xử lý tiếp theo', text: 'Chưa có form yêu cầu đổi trả trực tuyến hoặc luồng hoàn một phần đơn. Phí, cách gửi lại hàng và phương án xử lý chưa được công bố.' },
];
