import { CategoryInfo, CategorySlug } from '../types';

export const CATEGORIES: CategoryInfo[] = [
  {
    slug: 'electronics',
    name: 'Electronics',
    viName: 'Điện thoại & Thiết bị số',
    domain: 'Điện thoại & Thiết bị điện tử',
    image: 'https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?auto=format&fit=crop&w=300&q=80',
    description: 'Flagship smartphones, laptops & high-performance devices',
    variantLabel: 'Storage',
    topics: [
      {
        name: 'Hiệu năng',
        description: 'hiệu năng, chạy, tốc độ, mượt, lag, giật, đơ, chơi game, chip, nóng, cấu hình, performance, fast, speed',
      },
      {
        name: 'Pin',
        description: 'pin, sạc, thời lượng, hao pin, sạc nhanh, tụt pin, battery, charging',
      },
      {
        name: 'Màn hình',
        description: 'màn hình, hiển thị, độ sáng, cảm ứng, sắc nét, tần số quét, screen, display',
      },
      {
        name: 'Camera',
        description: 'camera, chụp ảnh, chụp, quay video, selfie, lấy nét, đêm, photo',
      },
      {
        name: 'Thiết kế',
        description: 'thiết kế, ngoại hình, cầm, mỏng, nhẹ, titan, sang, hoàn thiện, design, build',
      },
      {
        name: 'Giá & Giao hàng',
        description: 'giá, đắt, rẻ, đáng tiền, giao hàng, đóng gói, shipper, bảo hành, price, delivery, shipping',
      },
    ],
  },
  {
    slug: 'audio',
    name: 'Audio',
    viName: 'Tai nghe & Loa',
    domain: 'Thiết bị âm thanh',
    image: 'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?auto=format&fit=crop&w=300&q=80',
    description: 'Noise-canceling headphones, earbuds & studio speakers',
    variantLabel: 'Edition',
    topics: [
      {
        name: 'Chất âm',
        description: 'chất âm, âm thanh, bass, treble, mid, nghe nhạc, chi tiết, trong, rè, sound, audio',
      },
      {
        name: 'Chống ồn',
        description: 'chống ồn, cách âm, anc, xuyên âm, tiếng ồn, mic, đàm thoại, noise',
      },
      {
        name: 'Pin',
        description: 'pin, sạc, thời lượng, nghe liên tục, hao pin, battery',
      },
      {
        name: 'Độ thoải mái',
        description: 'đeo, đệm tai, êm, đau tai, nóng tai, nhẹ, thoải mái, comfort, fit',
      },
      {
        name: 'Kết nối & Giao hàng',
        description: 'bluetooth, kết nối, chập chờn, giao hàng, đóng gói, giá, đắt, rẻ, shipping',
      },
    ],
  },
  {
    slug: 'bags',
    name: 'Bags',
    viName: 'Balo & Túi du lịch',
    domain: 'Balo & Túi xách',
    image: 'https://images.unsplash.com/photo-1553062407-98eeb64c6a62?auto=format&fit=crop&w=300&q=80',
    description: 'Waterproof travel backpacks, satchels & cabin luggage',
    variantLabel: 'Capacity',
    topics: [
      {
        name: 'Chất liệu & Độ bền',
        description: 'chất liệu, vải, da, chống nước, bền, đường may, khóa kéo, dây kéo, rít, rách, material, zipper',
      },
      {
        name: 'Ngăn chứa',
        description: 'ngăn, sức chứa, rộng, đựng laptop, gọn, kích thước, dung tích, capacity, pocket',
      },
      {
        name: 'Quai đeo & Đệm lưng',
        description: 'quai đeo, đệm lưng, êm, đau vai, thoáng khí, đeo, nặng, nhẹ, strap, back',
      },
      {
        name: 'Thiết kế',
        description: 'thiết kế, kiểu dáng, màu, đẹp, sang, form, design, style',
      },
      {
        name: 'Giao hàng & Giá',
        description: 'giao hàng, đóng gói, ship, giá, đắt, rẻ, đáng tiền, delivery, price',
      },
    ],
  },
  {
    slug: 'watches',
    name: 'Watches',
    viName: 'Đồng hồ đeo tay',
    domain: 'Đồng hồ',
    image: 'https://images.unsplash.com/photo-1524592094714-0f0654e20314?auto=format&fit=crop&w=300&q=80',
    description: 'Chronograph timepieces, automatics & smartwatches',
    variantLabel: 'Size',
    topics: [
      {
        name: 'Thiết kế & Mặt số',
        description: 'mặt đồng hồ, mặt kính, kim, thiết kế, sang, đẹp, cổ điển, trầy, dial, design',
      },
      {
        name: 'Dây đeo',
        description: 'dây da, dây thép, dây, mềm, cứng, đeo, cổ tay, strap, band',
      },
      {
        name: 'Độ chính xác & Pin',
        description: 'chạy, chính xác, sai số, pin, máy, chống nước, nước vào, battery, movement',
      },
      {
        name: 'Đóng gói & Bảo hành',
        description: 'hộp, đóng gói, bảo hành, giao hàng, giá, đắt, rẻ, đáng tiền, box, shipping',
      },
    ],
  },
  {
    slug: 'shoes',
    name: 'Shoes',
    viName: 'Giày thể thao & Da',
    domain: 'Giày dép',
    image: 'https://images.unsplash.com/photo-1542291026-7eec264c27ff?auto=format&fit=crop&w=300&q=80',
    description: 'Running sneakers, cushioned trainers & leather boots',
    variantLabel: 'Size',
    topics: [
      {
        name: 'Độ êm & Đế giày',
        description: 'đế, êm, đệm khí, chạy bộ, đi bộ, đau chân, trơn, bám đường, nhẹ, sole, cushion',
      },
      {
        name: 'Form & Kích cỡ',
        description: 'size, form, vừa chân, chật, rộng, ôm chân, kích cỡ, fit',
      },
      {
        name: 'Chất liệu & Keo',
        description: 'vải, da, keo, đường chỉ, hở keo, bền, thoáng khí, bẩn, quality',
      },
      {
        name: 'Thiết kế',
        description: 'màu, phối màu, đẹp, dáng, trẻ trung, thời trang, design',
      },
      {
        name: 'Giao hàng & Hộp',
        description: 'hộp giày, móp hộp, đóng gói, giao hàng, ship, giá, đắt, rẻ, box, delivery',
      },
    ],
  },
  {
    slug: 'fashion',
    name: 'Fashion',
    viName: 'Thời trang nam nữ',
    domain: 'Thời trang may mặc',
    image: 'https://images.unsplash.com/photo-1445205170230-053b83016050?auto=format&fit=crop&w=300&q=80',
    description: 'Tailored blazers, knitwear & everyday essentials',
    variantLabel: 'Size',
    topics: [
      {
        name: 'Chất vải',
        description: 'vải, chất vải, mềm, mát, mịn, nhăn, xù lông, mỏng, dày, thoáng, fabric',
      },
      {
        name: 'Form dáng & Size',
        description: 'form, dáng, size, vừa, rộng, chật, tôn dáng, chuẩn, fit',
      },
      {
        name: 'Đường may & Màu sắc',
        description: 'đường may, chỉ thừa, màu, chuẩn màu, phai màu, cúc áo, color, stitching',
      },
      {
        name: 'Giao hàng & Giá',
        description: 'giao hàng, đóng gói, giá, đắt, rẻ, đáng tiền, đổi trả, shipping, price',
      },
    ],
  },
  {
    slug: 'office-furniture',
    name: 'Furniture',
    viName: 'Nội thất văn phòng',
    domain: 'Nội thất & Bàn ghế công thái học',
    image: 'https://images.unsplash.com/photo-1505843490538-5133c6c7d0e1?auto=format&fit=crop&w=300&q=80',
    description: 'Ergonomic mesh chairs, standing desks & workspace gear',
    variantLabel: 'Material',
    topics: [
      {
        name: 'Công thái học & Tựa lưng',
        description: 'tựa lưng, đỡ lưng, ngồi, êm, mỏi lưng, tựa đầu, kê tay, lưới, thoáng, ergonomic, lumbar',
      },
      {
        name: 'Khung & Độ chắc chắn',
        description: 'khung, bánh xe, piston, chắc chắn, rung lắc, kêu, cót két, bền, động cơ, frame, sturdy',
      },
      {
        name: 'Lắp ráp',
        description: 'lắp ráp, lắp, ốc vít, hướng dẫn, dễ lắp, khó lắp, thiếu ốc, assembly',
      },
      {
        name: 'Vận chuyển & Giá',
        description: 'giao hàng, vận chuyển, cồng kềnh, trầy xước, đóng gói, giá, đắt, rẻ, shipping, price',
      },
    ],
  },
  {
    slug: 'home-kitchen',
    name: 'Home & Kitchen',
    viName: 'Gia dụng & Nhà bếp',
    domain: 'Thiết bị nhà bếp',
    image: 'https://images.unsplash.com/photo-1556911220-bff31c812dba?auto=format&fit=crop&w=300&q=80',
    description: 'Espresso machines, dual-zone air fryers & cookware',
    variantLabel: 'Capacity',
    topics: [
      {
        name: 'Hiệu quả nấu & Pha chế',
        description: 'nấu, chiên, pha, cà phê, chín đều, giòn, ngon, nhiệt, áp suất, nhanh, chậm, brew, cook',
      },
      {
        name: 'Độ ồn & Vệ sinh',
        description: 'ồn, kêu to, êm, vệ sinh, chùi rửa, chống dính, bong chống dính, mùi nhựa, clean, noise',
      },
      {
        name: 'Thiết kế & Độ bền',
        description: 'thiết kế, gọn, đẹp, inox, chắc chắn, hỏng, lỗi, rò nước, design',
      },
      {
        name: 'Giao hàng & Đóng gói',
        description: 'đóng gói, xốp, móp, vỡ, giao hàng, bảo hành, giá, đắt, rẻ, packaging, delivery',
      },
    ],
  },
  {
    slug: 'beauty',
    name: 'Beauty',
    viName: 'Mỹ phẩm & Chăm sóc da',
    domain: 'Mỹ phẩm & Son môi',
    image: 'https://images.unsplash.com/photo-1596462502278-27bfdc403348?auto=format&fit=crop&w=300&q=80',
    description: 'Velvet lipsticks, brightening serums & skincare sets',
    variantLabel: 'Edition',
    topics: [
      {
        name: 'Chất lượng & Hiệu quả',
        description: 'chất son, mềm, mịn, khô môi, thấm nhanh, sáng da, kích ứng, dưỡng ẩm, lì, texture',
      },
      {
        name: 'Màu sắc & Độ bám',
        description: 'màu, lên màu, chuẩn màu, bám màu, lâu trôi, nhanh trôi, lem, color, lasting',
      },
      {
        name: 'Mùi hương',
        description: 'mùi, hương, thơm, nồng, hắc, dễ chịu, scent',
      },
      {
        name: 'Bao bì & Giao hàng',
        description: 'bao bì, vỏ, lọ, chảy, vỡ, đóng gói, giao hàng, chính hãng, giá, packaging, shipping',
      },
    ],
  },
  {
    slug: 'books',
    name: 'Books',
    viName: 'Sách & Ấn phẩm',
    domain: 'Sách',
    image: 'https://images.unsplash.com/photo-1512820790803-83ca734da794?auto=format&fit=crop&w=300&q=80',
    description: 'Bestselling engineering, productivity & design books',
    variantLabel: 'Edition',
    topics: [
      {
        name: 'Nội dung sách',
        description: 'nội dung, kiến thức, dễ hiểu, thực tế, hay, bổ ích, dịch, bản dịch, lan man, content',
      },
      {
        name: 'Giấy & In ấn',
        description: 'giấy, bìa cứng, in ấn, rõ nét, mờ, lem mực, thơm, chất lượng giấy, print, paper',
      },
      {
        name: 'Đóng gói & Giao hàng',
        description: 'bọc chống sốc, quăn góc, móp góc, rách bìa, đóng gói, giao hàng, nhanh, chậm, giá, shipping',
      },
    ],
  },
];

export const CATEGORY_MAP: Record<CategorySlug, CategoryInfo> = CATEGORIES.reduce(
  (acc, item) => {
    acc[item.slug] = item;
    return acc;
  },
  {} as Record<CategorySlug, CategoryInfo>
);
