import { Product } from '../types';

export const INITIAL_PRODUCTS: Product[] = [
  // 1. Travel Backpack (Flagship)
  {
    id: 'p-travel-backpack',
    sku: 'BAG-TP40',
    name: 'Urban Peak Waterproof Travel Backpack',
    brand: 'PeakGear',
    category: 'bags',
    price: 89.0,
    originalPrice: 129.0,
    isFeatured: true,
    isNew: false,
    soldCount: 1420,
    stock: 48,
    images: [
      'https://images.unsplash.com/photo-1553062407-98eeb64c6a62?auto=format&fit=crop&w=900&q=80',
      'https://images.unsplash.com/photo-1622560480605-d83c853bc5c3?auto=format&fit=crop&w=900&q=80',
      'https://images.unsplash.com/photo-1581605405669-fcdf81165afa?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      'Carry-on compliant 900D ballistic nylon travel backpack with padded 16" laptop vault, airflow back panel and TSA clamshell opening.',
    description:
      'Engineered for commuters and international travelers, the Urban Peak Travel Backpack combines water-repellent 900D Cordura fabric with ergonomic S-curve shoulder straps. Opens 180° like a suitcase for effortless packing while protecting electronics inside a suspended velvet compartment.',
    specifications: {
      Material: '900D Waterproof Ballistic Nylon + YKK Zippers',
      Dimensions: '52 × 33 × 22 cm (Cabin Approved)',
      Weight: '1.18 kg',
      'Laptop Compartment': 'Up to 16-inch MacBook Pro',
      Warranty: '5 Years International Warranty',
    },
    features: [
      '180° clamshell main compartment with compression straps',
      'Hidden RFID-blocking passport & wallet back pocket',
      '3D breathable honeycomb mesh back padding reduces shoulder fatigue',
      'External USB-C pass-through & expandable magnetic water bottle sleeve',
    ],
    colors: [
      { name: 'Obsidian Black', hex: '#1F2937' },
      { name: 'Olive Ranger', hex: '#4B5320' },
      { name: 'Sandstone Cream', hex: '#D6C7B2' },
    ],
    variantType: 'Capacity',
    variantOptions: ['28L Commuter', '35L Weekender', '40L Pro Carry-On'],
  },

  // 2. iPhone 15 Pro Max (Flagship)
  {
    id: 'p-iphone-15-pro-max',
    sku: 'ELEC-IP15PM',
    name: 'iPhone 15 Pro Max Titanium',
    brand: 'Apple',
    category: 'electronics',
    price: 1099.0,
    originalPrice: 1249.0,
    isFeatured: true,
    isNew: true,
    soldCount: 2890,
    stock: 34,
    images: [
      'https://images.unsplash.com/photo-1695048133142-1a20484d2569?auto=format&fit=crop&w=900&q=80',
      'https://images.unsplash.com/photo-1510557880182-3d4d3cba35a5?auto=format&fit=crop&w=900&q=80',
      'https://images.unsplash.com/photo-1592750475338-74b7b21085ab?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      'Aerospace-grade Grade 5 titanium design, A17 Pro 3nm chip, 5x Tetraprism optical zoom camera and 120Hz ProMotion OLED display.',
    description:
      'Forged in lightweight titanium with contoured edges and a customizable Action button. Powered by the A17 Pro chip for console-level gaming performance alongside an advanced 48MP main camera system and USB-C 10Gbps data transfer.',
    specifications: {
      Display: '6.7" Super Retina XDR OLED, 120Hz ProMotion',
      Processor: 'Apple A17 Pro (3nm, 6-core GPU)',
      Camera: '48MP Main + 12MP Ultra Wide + 12MP 5x Telephoto',
      Battery: '4422 mAh, MagSafe & 27W USB-C PD',
      Frame: 'Grade 5 Brushed Titanium, IP68',
    },
    features: [
      'A17 Pro hardware-accelerated ray tracing for smooth gaming',
      '5x optical zoom at 120mm focal length with 3D sensor-shift OIS',
      'ProRes 4K60 Log recording directly to external USB-C SSD',
      'Ceramic Shield front cover & all-day battery management',
    ],
    colors: [
      { name: 'Natural Titanium', hex: '#A8A29E' },
      { name: 'Blue Titanium', hex: '#334155' },
      { name: 'Black Titanium', hex: '#18181B' },
      { name: 'White Titanium', hex: '#F5F5F4' },
    ],
    variantType: 'Storage',
    variantOptions: ['256GB', '512GB', '1TB'],
  },

  // 3. Sony WH-1000XM5 (Flagship)
  {
    id: 'p-sony-wh1000xm5',
    sku: 'AUD-XM5',
    name: 'Sony WH-1000XM5 Wireless ANC Headphones',
    brand: 'Sony',
    category: 'audio',
    price: 328.0,
    originalPrice: 399.0,
    isFeatured: true,
    isNew: false,
    soldCount: 1940,
    stock: 60,
    images: [
      'https://images.unsplash.com/photo-1618366712010-f4ae9c647dcb?auto=format&fit=crop&w=900&q=80',
      'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?auto=format&fit=crop&w=900&q=80',
      'https://images.unsplash.com/photo-1546435770-a3e426bf472b?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      'Industry-leading 8-microphone active noise cancellation, 30-hour battery life, LDAC Hi-Res Wireless audio and ultra-soft synthetic leather.',
    description:
      'Dual processors control 8 microphones for unprecedented noise cancellation across mid and high frequencies. Specially designed 30mm carbon fiber composite drivers deliver rich bass and crystal-clear vocals.',
    specifications: {
      Driver: '30mm Carbon Fiber Composite Dome',
      'Noise Canceling': 'Integrated Processor V1 + HD QN1 (8 Mics)',
      'Battery Life': '30 Hours (ANC On) / 3-min charge = 3 hours',
      Codecs: 'LDAC, AAC, SBC, Multipoint Bluetooth 5.2',
      Weight: '250g Ultra-lightweight',
    },
    features: [
      'Auto NC Optimizer adapts noise canceling to barometric pressure',
      'Precise Voice Pickup with AI wind-noise reduction during calls',
      'Speak-to-Chat automatically pauses music when you start talking',
      'Simultaneous multipoint pairing across laptop and smartphone',
    ],
    colors: [
      { name: 'Midnight Black', hex: '#171717' },
      { name: 'Platinum Silver', hex: '#D6D3D1' },
      { name: 'Smoky Midnight Blue', hex: '#1E3A5F' },
    ],
    variantType: 'Edition',
    variantOptions: ['Standard Box', 'Travel Case Bundle'],
  },

  // 4. Fossil Grant Watch (Flagship)
  {
    id: 'p-fossil-grant-watch',
    sku: 'WAT-FSL44',
    name: 'Fossil Grant Chronograph Leather Watch',
    brand: 'Fossil',
    category: 'watches',
    price: 119.0,
    originalPrice: 165.0,
    isFeatured: true,
    isNew: false,
    soldCount: 870,
    stock: 42,
    images: [
      'https://images.unsplash.com/photo-1524592094714-0f0654e20314?auto=format&fit=crop&w=900&q=80',
      'https://images.unsplash.com/photo-1522312346375-d1a52e2b99b3?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      'Classic Roman numeral dial with three chronograph sub-eyes, stainless steel case and genuine stitched saddle leather strap.',
    description:
      'Modeled after vintage clocks, the Fossil Grant Chronograph features sculpted Roman numerals that give the dial rich depth and readability. Quick-release 22mm leather pins allow effortless strap swapping in seconds.',
    specifications: {
      Movement: 'Japanese Quartz Chronograph',
      'Case Diameter': '44mm Stainless Steel',
      'Strap Material': '22mm Genuine Calfskin Leather',
      'Water Resistance': '5 ATM (50 Meters)',
      Crystal: 'Scratch-Resistant Hardened Mineral',
    },
    features: [
      '30-minute stopwatch, 60-second timer and 24-hour sub-dial',
      'Quick-release spring bars for tool-free strap replacement',
      'Luminous hour and minute hands for low-light legibility',
      'Delivered in collector Fossil vintage tin gift box',
    ],
    colors: [
      { name: 'Navy & Saddle Brown', hex: '#7C2D12' },
      { name: 'Black & Rose Gold', hex: '#27272A' },
      { name: 'Cream & Espresso', hex: '#451A03' },
    ],
    variantType: 'Size',
    variantOptions: ['40mm Classic', '44mm Chronograph'],
  },

  // 5. Nike Air Max 270 (Flagship)
  {
    id: 'p-nike-air-max-270',
    sku: 'SHO-AM270',
    name: 'Nike Air Max 270 React Sneakers',
    brand: 'Nike',
    category: 'shoes',
    price: 138.0,
    originalPrice: 170.0,
    isFeatured: true,
    isNew: true,
    soldCount: 2150,
    stock: 75,
    images: [
      'https://images.unsplash.com/photo-1542291026-7eec264c27ff?auto=format&fit=crop&w=900&q=80',
      'https://images.unsplash.com/photo-1608231387042-66d1773070a5?auto=format&fit=crop&w=900&q=80',
      'https://images.unsplash.com/photo-1595950653106-6c9ebd614d3a?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      '270-degree Max Air heel unit paired with breathable engineered mesh upper and dual-density foam midsole for all-day bounce.',
    description:
      'Nike’s first lifestyle Air Max brings energy return to every stride with a 32mm Max Air heel unit. Seamless woven mesh keeps feet cool during workouts and daily city commutes.',
    specifications: {
      Upper: 'Engineered Breathable Knit Mesh',
      Midsole: 'Dual-Density Foam + 270 Max Air Unit',
      Outsole: 'High-Abrasion Waffle Rubber',
      'Heel-to-Toe Drop': '10 mm',
      Weight: '310g (Men US 9)',
    },
    features: [
      'Stretchy inner neoprene bootie delivers a snug, sock-like fit',
      'Large-volume Max Air heel absorbs impact on concrete surfaces',
      'Reinforced rubber toe tip enhances durability',
      'Pull tabs on heel and tongue for easy slip-on entry',
    ],
    colors: [
      { name: 'Crimson Red / White', hex: '#DC2626' },
      { name: 'Triple Black', hex: '#18181B' },
      { name: 'Pure Platinum / Volt', hex: '#E5E7EB' },
    ],
    variantType: 'Size',
    variantOptions: ['EU 40', 'EU 41', 'EU 42', 'EU 43', 'EU 44'],
  },

  // 6. Modern Office Chair (Flagship)
  {
    id: 'p-modern-office-chair',
    sku: 'FUR-CHAIR01',
    name: 'ErgoFlow Modern Mesh Office Chair',
    brand: 'ErgoFlow',
    category: 'office-furniture',
    price: 249.0,
    originalPrice: 329.0,
    isFeatured: true,
    isNew: false,
    soldCount: 760,
    stock: 29,
    images: [
      'https://images.unsplash.com/photo-1505843490538-5133c6c7d0e1?auto=format&fit=crop&w=900&q=80',
      'https://images.unsplash.com/photo-1580480055273-228ff5388ef8?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      'Dynamic 4D lumbar support, breathable Korean elastomeric mesh, 135° synchro-tilt recline and silent PU hardwood casters.',
    description:
      'Designed for 8+ hour coding and creative sessions, the ErgoFlow Modern Office Chair automatically adapts to spine curvature while maintaining cool airflow throughout humid summers.',
    specifications: {
      Backrest: 'High-Tensile Breathable Mesh + 3D Headrest',
      Armrests: '4D Adjustable Soft-Touch PU Pads',
      Cylinder: 'SGS Certified Class-4 Gas Lift (150kg Load)',
      Base: 'Die-Cast Aluminum 5-Star Base + Silent PU Wheels',
      Recline: '90° – 135° Multi-Lock Synchro-Tilt',
    },
    features: [
      'Independent adaptive lower-back lumbar zone eliminates slouching',
      'Seat depth slider accommodates heights from 155cm to 192cm',
      'Scratch-free silent PU casters glide smoothly on wood and tile',
      '15-minute assembly with pre-aligned hex bolts included',
    ],
    colors: [
      { name: 'Graphite Charcoal', hex: '#374151' },
      { name: 'Cloud Grey / White Frame', hex: '#D1D5DB' },
    ],
    variantType: 'Material',
    variantOptions: ['Full Breathable Mesh', 'Mesh Back + Foam Seat'],
  },

  // 7. MacBook Air M3 15"
  {
    id: 'p-macbook-air-m3',
    sku: 'ELEC-MBA15',
    name: 'MacBook Air 15" M3 Liquid Retina',
    brand: 'Apple',
    category: 'electronics',
    price: 1199.0,
    originalPrice: 1349.0,
    isFeatured: true,
    isNew: true,
    soldCount: 920,
    stock: 25,
    images: [
      'https://images.unsplash.com/photo-1517336714731-489689fd1ca8?auto=format&fit=crop&w=900&q=80',
      'https://images.unsplash.com/photo-1496181133206-80ce9b88a853?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      'Fanless 11.5mm thin aluminum unibody with Apple M3 chip, 18-hour battery life, 6-speaker Spatial Audio and Wi-Fi 6E.',
    description:
      'Blazing M3 performance in a silent fanless enclosure weighing just 1.51 kg. Supports dual external displays when lid is closed and features a crisp 1080p FaceTime HD camera.',
    specifications: {
      Chip: 'Apple M3 (8-core CPU, 10-core GPU, 16-core Neural Engine)',
      Display: '15.3" Liquid Retina IPS, 500 nits, P3 Wide Color',
      Memory: '16GB Unified Memory',
      Ports: 'MagSafe 3, 2x Thunderbolt / USB 4, 3.5mm Audio',
    },
    features: [
      'Zero fan noise even under heavy compilation and multitasking',
      'Up to 18 hours video playback on a single charge',
      'Backlit Magic Keyboard with full-height Touch ID sensor',
    ],
    colors: [
      { name: 'Midnight', hex: '#1E293B' },
      { name: 'Starlight', hex: '#E7E5E4' },
      { name: 'Space Gray', hex: '#6B7280' },
    ],
    variantType: 'Storage',
    variantOptions: ['16GB / 256GB SSD', '16GB / 512GB SSD', '24GB / 1TB SSD'],
  },

  // 8. Samsung Galaxy S24 Ultra
  {
    id: 'p-galaxy-s24-ultra',
    sku: 'ELEC-S24U',
    name: 'Samsung Galaxy S24 Ultra 5G',
    brand: 'Samsung',
    category: 'electronics',
    price: 1049.0,
    originalPrice: 1299.0,
    isFeatured: true,
    soldCount: 1640,
    stock: 41,
    images: [
      'https://images.unsplash.com/photo-1610945415295-d9bbf067e59c?auto=format&fit=crop&w=900&q=80',
      'https://images.unsplash.com/photo-1598327105666-5b89351aff97?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      'Flat 6.8" QHD+ Gorilla Armor anti-reflective display, built-in S Pen, 200MP quad-tele camera and Snapdragon 8 Gen 3.',
    description:
      'Built with a titanium exterior and Corning Gorilla Armor that cuts screen glare by 75%. Integrated Galaxy AI live translation and precision S Pen note-taking.',
    specifications: {
      Display: '6.8" Dynamic AMOLED 2X QHD+, 1–120Hz, 2600 nits',
      Processor: 'Snapdragon 8 Gen 3 for Galaxy',
      Camera: '200MP Main + 50MP 5x Periscope + 10MP 3x + 12MP UW',
      Battery: '5000 mAh, 45W Super Fast Charging',
    },
    features: [
      'Anti-reflective Gorilla Armor glass stays readable under direct sun',
      'Built-in 2.8ms ultra-low latency Bluetooth S Pen',
      '7 years of OS and security updates guaranteed',
    ],
    colors: [
      { name: 'Titanium Gray', hex: '#78716C' },
      { name: 'Titanium Violet', hex: '#5B21B6' },
      { name: 'Titanium Black', hex: '#171717' },
    ],
    variantType: 'Storage',
    variantOptions: ['256GB', '512GB', '1TB'],
  },

  // 9. Marshall Acton III Bluetooth Speaker
  {
    id: 'p-marshall-acton3',
    sku: 'AUD-MARSH3',
    name: 'Marshall Acton III Home Bluetooth Speaker',
    brand: 'Marshall',
    category: 'audio',
    price: 239.0,
    originalPrice: 279.0,
    isFeatured: true,
    soldCount: 680,
    stock: 33,
    images: [
      'https://images.unsplash.com/photo-1545454675-3531b543be5d?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      'Iconic textured vinyl cabinet with brass analog bass/treble knobs, outward-angled tweeters and Bluetooth 5.2.',
    description:
      'Re-engineered with a wider stereo soundstage and Dynamic Loudness tonal balance so music sounds rich at every volume level.',
    specifications: {
      Amplifiers: '30W Class D Woofer + 2x 15W Class D Tweeters',
      Connectivity: 'Bluetooth 5.2 + 3.5mm Aux Input',
      Dimensions: '260 × 170 × 150 mm',
    },
    features: [
      'Tactile brass top-panel knobs for instant bass & treble tuning',
      'PVC-free build with 70% recycled plastic and vegan materials',
    ],
    colors: [
      { name: 'Classic Black', hex: '#18181B' },
      { name: 'Vintage Cream', hex: '#F5EFE6' },
    ],
    variantType: 'Edition',
    variantOptions: ['EU/VN Plug 220V', 'Universal Plug'],
  },

  // 10. AirPods Pro (2nd Gen USB-C)
  {
    id: 'p-airpods-pro-2',
    sku: 'AUD-APP2',
    name: 'AirPods Pro (2nd Gen) MagSafe USB-C',
    brand: 'Apple',
    category: 'audio',
    price: 199.0,
    originalPrice: 249.0,
    isFeatured: true,
    soldCount: 3100,
    stock: 85,
    images: [
      'https://images.unsplash.com/photo-1600294037681-c80b4cb5b434?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      'H2 chip Adaptive Audio, 2x stronger Active Noise Cancellation, Personalized Spatial Audio and IP54 dust/sweat resistance.',
    description:
      'Seamlessly blends Transparency and ANC based on your surroundings, complete with Precision Finding speaker on the USB-C MagSafe case.',
    specifications: {
      Chip: 'Apple H2 Headphone Chip + U1 Case Chip',
      Battery: '6 Hours Earbuds / 30 Hours with MagSafe Case',
      Protection: 'IP54 Dust, Sweat & Water Resistant',
    },
    features: [
      'Conversation Awareness lowers media volume automatically',
      'Four silicone ear tip sizes (XS, S, M, L) included',
    ],
    colors: [{ name: 'Gloss White', hex: '#F8FAFC' }],
    variantType: 'Edition',
    variantOptions: ['USB-C MagSafe Case'],
  },

  // 11. Tailored Linen Oversized Blazer
  {
    id: 'p-linen-blazer',
    sku: 'FSH-BLZ01',
    name: 'Tailored European Linen Relaxed Blazer',
    brand: 'Atelier Nord',
    category: 'fashion',
    price: 112.0,
    originalPrice: 149.0,
    isFeatured: true,
    isNew: true,
    soldCount: 540,
    stock: 50,
    images: [
      'https://images.unsplash.com/photo-1591047139829-d91aecb6caea?auto=format&fit=crop&w=900&q=80',
      'https://images.unsplash.com/photo-1445205170230-053b83016050?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      '100% breathable flax linen blazer with half-canvas drape, horn buttons and lightweight cotton voile sleeve lining.',
    description:
      'Crafted from pre-washed Belgian flax linen for effortless tropical breathability across office and smart-casual evenings.',
    specifications: {
      Fabric: '100% European Flax Linen (210 GSM)',
      Fit: 'Relaxed Tailored Fit',
      Care: 'Dry Clean or Gentle Cold Machine Wash',
    },
    features: [
      'Pre-washed finish minimizes shrinkage and softens with wear',
      'Two front welt pockets plus interior chest smartphone pocket',
    ],
    colors: [
      { name: 'Oatmeal Sand', hex: '#D6C7B2' },
      { name: 'Charcoal Slate', hex: '#334155' },
      { name: 'Terracotta Rust', hex: '#C2410C' },
    ],
    variantType: 'Size',
    variantOptions: ['S', 'M', 'L', 'XL'],
  },

  // 12. Merino Wool Knit Polo
  {
    id: 'p-merino-polo',
    sku: 'FSH-POLO2',
    name: 'Fine Merino Wool Breathable Knit Polo',
    brand: 'Atelier Nord',
    category: 'fashion',
    price: 68.0,
    originalPrice: 89.0,
    soldCount: 830,
    stock: 64,
    images: [
      'https://images.unsplash.com/photo-1618354691373-d851c5c3a990?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      '19.5-micron Australian extra-fine Merino wool polo that regulates body temperature and resists odor.',
    description:
      'Ultra-soft knit construction with a crisp Johnny collar and ribbed hem that pairs cleanly with chinos or denim.',
    specifications: {
      Fabric: '100% Extra-Fine Australian Merino Wool',
      Gauge: '14-Gauge Lightweight Knit',
    },
    features: [
      'Naturally wrinkle-resistant and breathable',
      'Reinforced shoulder seams prevent hanger stretching',
    ],
    colors: [
      { name: 'Espresso Brown', hex: '#451A03' },
      { name: 'Forest Navy', hex: '#1E3A8A' },
      { name: 'Ivory Cream', hex: '#F5F5F4' },
    ],
    variantType: 'Size',
    variantOptions: ['S', 'M', 'L', 'XL'],
  },

  // 13. Adidas Ultraboost Light Running Shoes
  {
    id: 'p-ultraboost-light',
    sku: 'SHO-UBL24',
    name: 'Adidas Ultraboost Light Marathon Trainers',
    brand: 'Adidas',
    category: 'shoes',
    price: 145.0,
    originalPrice: 190.0,
    soldCount: 1290,
    stock: 52,
    images: [
      'https://images.unsplash.com/photo-1608231387042-66d1773070a5?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      '30% lighter BOOST midsole foam with Primeknit+ adaptive upper and Continental Natural Performance rubber outsole.',
    description:
      'Responsive Linear Energy Push torsion system works with Continental rubber grip for wet and dry road confidence.',
    specifications: {
      Upper: 'Primeknit+ Recycled Yarn',
      Outsole: 'Continental All-Weather Rubber',
      Weight: '293g',
    },
    features: [
      '数百 energy capsules cushion high-mileage daily training',
      'Molded external heel counter locks Achilles securely',
    ],
    colors: [
      { name: 'Cloud White / Core Black', hex: '#F3F4F6' },
      { name: 'Solar Orange', hex: '#EA580C' },
    ],
    variantType: 'Size',
    variantOptions: ['EU 39', 'EU 40', 'EU 41', 'EU 42', 'EU 43'],
  },

  // 14. Handcrafted Chelsea Leather Boots
  {
    id: 'p-chelsea-boots',
    sku: 'SHO-CHEL09',
    name: 'Goodyear Welted Leather Chelsea Boots',
    brand: 'Cavalier',
    category: 'shoes',
    price: 159.0,
    originalPrice: 210.0,
    soldCount: 410,
    stock: 27,
    images: [
      'https://images.unsplash.com/photo-1638247025967-b4e38f787b76?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      'Full-grain Italian calfskin leather Chelsea boots with cork footbed and Dainite studded rubber outsole.',
    description:
      'Resoleable Goodyear storm-welt construction molds naturally to your foot footprint over time.',
    specifications: {
      Leather: 'Full-Grain Calfskin + Calf Lining',
      Construction: '360° Goodyear Welt',
    },
    features: [
      'High-density elastic side gussets retain shape for years',
      'Shock-absorbing cork midsole layer',
    ],
    colors: [
      { name: 'Chestnut Tan', hex: '#9A3412' },
      { name: 'Onyx Black', hex: '#171717' },
    ],
    variantType: 'Size',
    variantOptions: ['EU 40', 'EU 41', 'EU 42', 'EU 43', 'EU 44'],
  },

  // 15. Seiko Presage Cocktail Automatic Watch
  {
    id: 'p-seiko-presage',
    sku: 'WAT-SKP01',
    name: 'Seiko Presage Sunburst Automatic Dress Watch',
    brand: 'Seiko',
    category: 'watches',
    price: 349.0,
    originalPrice: 425.0,
    isFeatured: true,
    soldCount: 620,
    stock: 19,
    images: [
      'https://images.unsplash.com/photo-1522312346375-d1a52e2b99b3?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      'In-house 4R35 23-jewel automatic mechanical movement with exhibition caseback and box-shaped Hardlex crystal.',
    description:
      'Seven-layer gloss sunburst dial catches ambient light beautifully while offering 41 hours of mechanical power reserve.',
    specifications: {
      Movement: 'Caliber 4R35 Automatic with Manual Winding',
      'Power Reserve': '41 Hours (21,600 vph)',
      'Case Size': '40.5mm × 11.8mm',
    },
    features: [
      'See-through screw-down exhibition glass caseback',
      'Deployment clasp with push-button release',
    ],
    colors: [
      { name: 'Ice Blue Dial', hex: '#93C5FD' },
      { name: 'Emerald Green Dial', hex: '#065F46' },
    ],
    variantType: 'Size',
    variantOptions: ['40.5mm Leather', '40.5mm Steel Bracelet'],
  },

  // 16. Garmin Venu 3 AMOLED GPS Smartwatch
  {
    id: 'p-garmin-venu3',
    sku: 'WAT-GMV3',
    name: 'Garmin Venu 3 AMOLED Fitness GPS Watch',
    brand: 'Garmin',
    category: 'watches',
    price: 399.0,
    originalPrice: 449.0,
    isNew: true,
    soldCount: 740,
    stock: 31,
    images: [
      'https://images.unsplash.com/photo-1579586337278-3befd40fd17a?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      '14-day battery AMOLED smartwatch with sleep coach, HRV status, dual-band GPS and wrist Bluetooth calling.',
    description:
      'Tracks 30+ indoor and outdoor sports with detailed recovery metrics and multi-day battery endurance.',
    specifications: {
      Display: '1.4" AMOLED Gorilla Glass 3',
      Battery: 'Up to 14 Days Smartwatch Mode / 26h GPS',
      Waterproof: '5 ATM Swim-Ready',
    },
    features: [
      'Built-in speaker & microphone for on-wrist calls',
      'Nap detection and Body Battery energy monitoring',
    ],
    colors: [
      { name: 'Slate Black', hex: '#1F2937' },
      { name: 'Whitestone Silver', hex: '#E5E7EB' },
    ],
    variantType: 'Size',
    variantOptions: ['41mm Venu 3S', '45mm Venu 3'],
  },

  // 17. Vintage Leather Messenger Satchel
  {
    id: 'p-leather-messenger',
    sku: 'BAG-MSG15',
    name: 'Full-Grain Leather Laptop Messenger Bag',
    brand: 'PeakGear',
    category: 'bags',
    price: 134.0,
    originalPrice: 175.0,
    soldCount: 490,
    stock: 36,
    images: [
      'https://images.unsplash.com/photo-1548036328-c9fa89d128fa?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      'Vegetable-tanned buffalo leather briefcase satchel with antique brass buckles and luggage trolley strap.',
    description:
      'Develops a rich patina with daily wear while keeping your 15" laptop, charger and A4 documents neatly organized.',
    specifications: {
      Material: '100% Full-Grain Vegetable-Tanned Leather',
      Dimensions: '40 × 29 × 11 cm',
    },
    features: [
      'Magnetic quick-snap closures hidden beneath classic buckles',
      'Detachable padded leather shoulder strap',
    ],
    colors: [
      { name: 'Cognac Brown', hex: '#92400E' },
      { name: 'Dark Espresso', hex: '#3E2723' },
    ],
    variantType: 'Capacity',
    variantOptions: ['14-inch Compact', '16-inch Executive'],
  },

  // 18. Polycarbonate Hardside Cabin Carry-On
  {
    id: 'p-cabin-luggage',
    sku: 'BAG-LUG20',
    name: 'AeroShell Polycarbonate 20" Cabin Suitcase',
    brand: 'PeakGear',
    category: 'bags',
    price: 149.0,
    originalPrice: 199.0,
    soldCount: 615,
    stock: 22,
    images: [
      'https://images.unsplash.com/photo-1565026057447-bc90a3dceb87?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      'German Makrolon polycarbonate shell with Hinomoto 360° silent spinner wheels and integrated TSA combination lock.',
    description:
      'Featherlight 2.9kg hardshell flexes under impact without cracking and glides effortlessly across airport terminals.',
    specifications: {
      Shell: '100% Makrolon Polycarbonate',
      Wheels: 'Hinomoto Silent-Run 360° Double Spinners',
    },
    features: [
      '4-stage telescopic aircraft-grade aluminum handle',
      'Removable interior compression pad with wet pocket',
    ],
    colors: [
      { name: 'Matte Graphite', hex: '#374151' },
      { name: 'Champagne Sand', hex: '#D6C7B2' },
    ],
    variantType: 'Capacity',
    variantOptions: ['20" Cabin (38L)', '24" Check-In (65L)'],
  },

  // 19. Barista Pro Espresso Coffee Machine
  {
    id: 'p-espresso-machine',
    sku: 'HK-ESP15',
    name: 'Barista Pro 15-Bar Espresso & Latte Machine',
    brand: 'BrewCraft',
    category: 'home-kitchen',
    price: 389.0,
    originalPrice: 499.0,
    isFeatured: true,
    soldCount: 810,
    stock: 20,
    images: [
      'https://images.unsplash.com/photo-1517668808822-9ebb02f2a0e6?auto=format&fit=crop&w=900&q=80',
      'https://images.unsplash.com/photo-1556911220-bff31c812dba?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      'Integrated conical burr grinder with 30 grind settings, PID digital temperature control and commercial steam wand.',
    description:
      'ThermoJet heating reaches optimal extraction temperature in 3 seconds, delivering café-grade crema and silky microfoam.',
    specifications: {
      Pump: '15-Bar Italian ULKA Pump + PID Control',
      Grinder: 'Stainless Conical Burr (30 Settings)',
      'Water Tank': '2.0L BPA-Free Removable Tank',
    },
    features: [
      '3-second instant heat-up from cold start',
      '54mm stainless portafilter with single & dual wall baskets',
    ],
    colors: [
      { name: 'Brushed Stainless', hex: '#9CA3AF' },
      { name: 'Matte Truffle Black', hex: '#1F2937' },
    ],
    variantType: 'Capacity',
    variantOptions: ['Standard 2.0L', 'Barista Pitcher Kit'],
  },

  // 20. DualZone 8L Smart Air Fryer
  {
    id: 'p-air-fryer-8l',
    sku: 'HK-AIR8L',
    name: 'CrispMax DualZone 8L Digital Air Fryer',
    brand: 'BrewCraft',
    category: 'home-kitchen',
    price: 129.0,
    originalPrice: 169.0,
    soldCount: 1730,
    stock: 58,
    images: [
      'https://images.unsplash.com/photo-1585515320310-259814833e62?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      'Two independent 4L ceramic-coated baskets with Smart Finish sync, viewing window and 85% less oil.',
    description:
      'Cook crispy fries and roasted salmon simultaneously at different temperatures and finish both at the exact same minute.',
    specifications: {
      Capacity: '8.0 Liters (2 × 4.0L Independent Baskets)',
      Power: '2400W Rapid Cyclonic Air',
      Coating: 'PFAS-Free Ceramic Non-Stick',
    },
    features: [
      'Sync Finish matches completion time across two zones',
      'Dishwasher-safe crisper plates for 30-second cleanup',
    ],
    colors: [{ name: 'Obsidian & Copper', hex: '#27272A' }],
    variantType: 'Capacity',
    variantOptions: ['6L Single Basket', '8L DualZone'],
  },

  // 21. Velvet Cloud Matte Lipstick Trio
  {
    id: 'p-velvet-lipstick',
    sku: 'BTY-LIP03',
    name: 'Velvet Cloud Hydrating Matte Lipstick',
    brand: 'Lumière Beauty',
    category: 'beauty',
    price: 32.0,
    originalPrice: 42.0,
    isFeatured: true,
    isNew: true,
    soldCount: 2480,
    stock: 110,
    images: [
      'https://images.unsplash.com/photo-1586495777744-4413f21062fa?auto=format&fit=crop&w=900&q=80',
      'https://images.unsplash.com/photo-1596462502278-27bfdc403348?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      'Weightless soft-blur matte lipstick infused with hyaluronic spheres and camellia oil for 10-hour plush color.',
    description:
      'Glides on like a balm and sets to a powdery velvet finish without settling into lip lines or drying lips.',
    specifications: {
      Finish: 'Soft-Focus Velvet Matte',
      KeyIngredients: 'Hyaluronic Acid, Camellia Seed Oil, Vitamin E',
      NetWeight: '3.8g Magnetic Metal Case',
    },
    features: [
      'One-swipe rich pigment coverage',
      'Vegan, cruelty-free and paraben-free formula',
    ],
    colors: [
      { name: '01 Cinnamon Brick', hex: '#B91C1C' },
      { name: '02 Dusty Rose', hex: '#BE185D' },
      { name: '03 Terracotta Peach', hex: '#EA580C' },
    ],
    variantType: 'Edition',
    variantOptions: ['Single Tube (3.8g)', '3-Shade Gift Set'],
  },

  // 22. 15% Vitamin C + Ferulic Glow Serum
  {
    id: 'p-vitc-serum',
    sku: 'BTY-VITC30',
    name: '15% Pure Vitamin C + E + Ferulic Radiance Serum',
    brand: 'Lumière Beauty',
    category: 'beauty',
    price: 44.0,
    originalPrice: 56.0,
    soldCount: 1560,
    stock: 74,
    images: [
      'https://images.unsplash.com/photo-1620916566398-39f1143ab7be?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      'Stabilized L-Ascorbic Acid antioxidant serum in airless UV-amber glass bottle to brighten dark spots.',
    description:
      'Fast-absorbing water-light texture layers cleanly under sunscreen without stickiness or oxidation.',
    specifications: {
      Actives: '15% L-Ascorbic Acid + 0.5% Ferulic + 1% Tocopherol',
      pH: '3.2 – 3.4 Dermatologist Tested',
    },
    features: [
      'Airless pump prevents premature yellowing oxidation',
      'Fragrance-free formula safe for sensitive skin',
    ],
    colors: [{ name: 'Amber UV Glass', hex: '#D97706' }],
    variantType: 'Capacity',
    variantOptions: ['30ml Standard', '50ml Value Size'],
  },

  // 23. Dual-Motor Standing Desk Pro
  {
    id: 'p-standing-desk',
    sku: 'FUR-DESK140',
    name: 'Dual-Motor Solid Bamboo Standing Desk',
    brand: 'ErgoFlow',
    category: 'office-furniture',
    price: 379.0,
    originalPrice: 469.0,
    soldCount: 430,
    stock: 18,
    images: [
      'https://images.unsplash.com/photo-1593062096033-9a26b09da705?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      'Whisper-quiet (<45dB) dual motors, 120kg lift capacity, 4 memory presets, anti-collision sensor and cable tray.',
    description:
      'Transitions smoothly between sitting (62cm) and standing (127cm) at 38mm/s without wobbling dual monitors.',
    specifications: {
      Desktop: '25mm Carbonized Solid Bamboo',
      LiftCapacity: '120 kg Dual-Motor 3-Stage Legs',
      HeightRange: '62 cm – 127 cm',
    },
    features: [
      'Built-in 20W USB-C + USB-A port on OLED memory keypad',
      'Under-desk steel cable management tray included',
    ],
    colors: [
      { name: 'Natural Bamboo / Black Frame', hex: '#D97706' },
      { name: 'Walnut Dark / Black Frame', hex: '#451A03' },
    ],
    variantType: 'Size',
    variantOptions: ['120 × 60 cm', '140 × 70 cm', '160 × 80 cm'],
  },

  // 24. Atomic Habits Collector Hardcover
  {
    id: 'p-book-atomic-habits',
    sku: 'BOK-AH01',
    name: 'Atomic Habits — Hardcover Illustrated Edition',
    brand: 'Penguin Random House',
    category: 'books',
    price: 21.0,
    originalPrice: 28.0,
    soldCount: 4120,
    stock: 140,
    images: [
      'https://images.unsplash.com/photo-1544947950-fa07a98d237f?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      'Proven framework for building good habits and breaking bad ones through tiny 1% daily improvements.',
    description:
      'Sewn smyth-bound hardcover printed on cream 100gsm acid-free paper that lies flat on your desk.',
    specifications: {
      Format: 'Hardcover, 320 Pages, 100gsm Cream Paper',
      Language: 'Bilingual Edition Options (EN / VI)',
    },
    features: [
      'Includes habit tracker templates and chapter summary diagrams',
      'Shrink-wrapped + bubble-protected corner packaging',
    ],
    colors: [{ name: 'Gold Foil Linen Cover', hex: '#F59E0B' }],
    variantType: 'Edition',
    variantOptions: ['English Hardcover', 'Bản Tiếng Việt Bìa Cứng'],
  },

  // 25. Designing Data-Intensive Applications
  {
    id: 'p-book-ddia',
    sku: 'BOK-DDIA',
    name: 'Designing Data-Intensive Applications (O’Reilly)',
    brand: 'O’Reilly Media',
    category: 'books',
    price: 42.0,
    originalPrice: 55.0,
    soldCount: 1890,
    stock: 65,
    images: [
      'https://images.unsplash.com/photo-1512820790803-83ca734da794?auto=format&fit=crop&w=900&q=80',
    ],
    shortDescription:
      'The definitive engineering guide to distributed systems, replication, partitioning, consensus and stream processing.',
    description:
      'Essential reading for backend architects and open-source engineers building scalable, fault-tolerant data systems.',
    specifications: {
      Format: 'Paperback / Hardcover, 616 Pages',
      Author: 'Martin Kleppmann',
    },
    features: [
      'Full-color architectural concept maps at every chapter start',
      'Comprehensive bibliography and real-world database trade-offs',
    ],
    colors: [{ name: 'Classic O’Reilly Crimson', hex: '#991B1B' }],
    variantType: 'Edition',
    variantOptions: ['Paperback', 'Collector Hardcover'],
  },
];
