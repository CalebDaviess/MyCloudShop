<?php
declare(strict_types=1);

function products(array $filters = [], bool $includeHidden = false): array
{
    $where = $includeHidden ? '1 = 1' : 'is_active = 1';
    $parameters = [];
    if (isset($filters['category']) && $filters['category'] !== '') {
        $where .= ' AND category = ?';
        $parameters[] = (string) $filters['category'];
    }
    if (isset($filters['search']) && $filters['search'] !== '') {
        $where .= ' AND (name LIKE ? OR description LIKE ? OR category LIKE ?)';
        $search = '%' . (string) $filters['search'] . '%';
        array_push($parameters, $search, $search, $search);
    }
    $sort = match ($filters['sort'] ?? 'featured') {
        'price-low' => 'price ASC, name ASC',
        'price-high' => 'price DESC, name ASC',
        'name' => 'name ASC',
        default => 'is_featured DESC, id ASC',
    };
    $limit = db()->isSqlServer() && !$includeHidden ? 'SELECT TOP 100' : 'SELECT';
    $suffix = db()->isSqlServer() || $includeHidden ? '' : ' LIMIT 100';
    return db()->all($limit . ' id, name, description, category, price, stock, image, is_featured, is_active FROM products WHERE ' . $where . ' ORDER BY ' . $sort . $suffix, $parameters);
}

function product_by_id(int $id): ?array
{
    return db()->one('SELECT id, name, description, category, price, stock, image, is_featured, is_active FROM products WHERE id = ?', [$id]);
}

function catalogue_image_options(): array
{
    return [
        'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?auto=format&fit=crop&w=900&q=85' => 'Studio Wireless Headphones (Photo)',
        'https://images.unsplash.com/photo-1608043152269-423dbba4e7e1?auto=format&fit=crop&w=900&q=85' => 'Smart Spatial Speaker (Photo)',
        'https://images.unsplash.com/photo-1523275335684-37898b6baf30?auto=format&fit=crop&w=900&q=85' => 'Titanium Smart Watch (Photo)',
        'https://images.unsplash.com/photo-1507473885765-e6ed057f782c?auto=format&fit=crop&w=900&q=85' => 'Architect LED Desk Light (Photo)',
        'https://images.unsplash.com/photo-1590658268037-6bf12165a8df?auto=format&fit=crop&w=900&q=85' => 'True Wireless Earbuds (Photo)',
        'https://images.unsplash.com/photo-1526170375885-4d8ecf77b99f?auto=format&fit=crop&w=900&q=85' => 'Mirrorless Instant Camera (Photo)',
        'https://images.unsplash.com/photo-1586816879360-004f5b0c51e3?auto=format&fit=crop&w=900&q=85' => '3-in-1 Magnetic Charging Dock (Photo)',
        'https://images.unsplash.com/photo-1587829741301-dc798b83add3?auto=format&fit=crop&w=900&q=85' => 'Mechanical Wireless Keyboard (Photo)',
        'https://images.unsplash.com/photo-1517336714731-489689fd1ca8?auto=format&fit=crop&w=900&q=85' => '14" Creator Pro Laptop (Photo)',
        'https://images.unsplash.com/photo-1527443224154-c4a3942d3acf?auto=format&fit=crop&w=900&q=85' => '34" UltraWide OLED Monitor (Photo)',
        'https://images.unsplash.com/photo-1615663245857-ac93bb7c39e7?auto=format&fit=crop&w=900&q=85' => 'Pro Superlight Gaming Mouse (Photo)',
        'https://images.unsplash.com/photo-1600080972464-8e5f35f63d08?auto=format&fit=crop&w=900&q=85' => 'Wireless Esports Controller (Photo)',
        'https://images.unsplash.com/photo-1507582020474-9a35b7d455d9?auto=format&fit=crop&w=900&q=85' => '4K Foldable Camera Drone (Photo)',
        'https://images.unsplash.com/photo-1597872200969-2b65d56bd16b?auto=format&fit=crop&w=900&q=85' => '2TB NVMe Portable SSD (Photo)',
        'https://images.unsplash.com/photo-1590602847861-f357a9332bbc?auto=format&fit=crop&w=900&q=85' => 'XLR Broadcast Studio Mic (Photo)',
        'https://images.unsplash.com/photo-1622979135225-d2ba269cf1ac?auto=format&fit=crop&w=900&q=85' => '4K Mixed Reality VR Headset (Photo)',
    ];
}

function is_valid_product_image(string $image): bool
{
    if (array_key_exists($image, catalogue_image_options())) {
        return true;
    }
    if (preg_match('#^https://images\.unsplash\.com/photo-[a-zA-Z0-9-]+(\?[a-zA-Z0-9=&_%-]+)?$#', $image) === 1) {
        return true;
    }
    if (preg_match('#^assets/[a-zA-Z0-9._-]+\.(svg|png|jpg|jpeg|webp)$#', $image) === 1) {
        return is_file(CLOUDCART_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $image));
    }
    return false;
}

function product_image_url(string $image, string $name = ''): string
{
    $legacyMap = [
        'assets/hero-headphones.svg' => 'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?auto=format&fit=crop&w=900&q=85',
        'assets/hero-speaker.svg' => 'https://images.unsplash.com/photo-1608043152269-423dbba4e7e1?auto=format&fit=crop&w=900&q=85',
        'assets/hero-watch.svg' => 'https://images.unsplash.com/photo-1523275335684-37898b6baf30?auto=format&fit=crop&w=900&q=85',
        'assets/hero-lamp.svg' => 'https://images.unsplash.com/photo-1507473885765-e6ed057f782c?auto=format&fit=crop&w=900&q=85',
        'assets/hero-earbuds.svg' => 'https://images.unsplash.com/photo-1590658268037-6bf12165a8df?auto=format&fit=crop&w=900&q=85',
        'assets/hero-camera.svg' => 'https://images.unsplash.com/photo-1526170375885-4d8ecf77b99f?auto=format&fit=crop&w=900&q=85',
        'assets/hero-keyboard.svg' => 'https://images.unsplash.com/photo-1587829741301-dc798b83add3?auto=format&fit=crop&w=900&q=85',
    ];
    if (stripos($name, 'charging') !== false && isset($legacyMap[$image])) {
        return 'https://images.unsplash.com/photo-1586816879360-004f5b0c51e3?auto=format&fit=crop&w=900&q=85';
    }
    if (isset($legacyMap[$image])) {
        return $legacyMap[$image];
    }
    if (is_valid_product_image($image)) {
        return $image;
    }
    return 'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?auto=format&fit=crop&w=900&q=85';
}

function product_meta(array $product): array
{
    $id = max(1, (int) ($product['id'] ?? 1));
    $price = (float) ($product['price'] ?? 99.0);
    $isFeatured = (bool) ($product['is_featured'] ?? false);
    $discounts = [18, 22, 15, 25, 20, 17, 24, 19];
    $discountPct = $discounts[$id % count($discounts)];
    $rrp = ceil(($price / (1 - ($discountPct / 100))) / 5) * 5 - 0.01;
    if ($rrp <= $price) {
        $rrp = $price + 25.00;
    }
    $ratings = [4.8, 4.7, 4.9, 4.6, 4.8, 4.7, 4.9, 4.8];
    $rating = $ratings[$id % count($ratings)];
    $reviews = 180 + (($id * 317) % 2400);
    $claimedPct = 58 + (($id * 13) % 34);

    if ($isFeatured && $id % 2 === 1) {
        $badge = 'Best Seller';
        $badgeClass = 'badge-bestseller';
    } elseif ($isFeatured) {
        $badge = "CloudCart's Choice";
        $badgeClass = 'badge-choice';
    } elseif ($discountPct >= 20) {
        $badge = 'Limited Time Deal';
        $badgeClass = 'badge-deal';
    } else {
        $badge = 'Top Rated Tech';
        $badgeClass = 'badge-top';
    }

    $category = strtolower((string) ($product['category'] ?? 'tech'));
    $specs = match ($category) {
        'audio' => [
            'Hi-Res 24-bit/96kHz acoustic architecture with adaptive room & ear calibration',
            'Ultra-low latency Bluetooth 5.3 + multipoint dual-device pairing',
            'Fast USB-C charging: 10 minutes charge provides up to 6 hours playback',
            'Backed by 2-Year CloudCart UK Protection & 30-Day Free Returns',
        ],
        'computing' => [
            'Engineered for high-throughput creative workflows, coding, and multitasking',
            'Thunderbolt 4 / USB-C connectivity with fast power delivery support',
            'Precision anodised aluminium chassis with silent thermal dissipation',
            'Backed by 2-Year CloudCart UK Protection & Next-Day UK Dispatch',
        ],
        'gaming' => [
            'Tournament-grade 1000Hz+ polling rate for sub-millisecond input response',
            'Ergonomic lightweight construction built for marathon gaming sessions',
            'Customisable profiles, onboard memory, and cross-platform compatibility',
            'Backed by 2-Year CloudCart UK Protection & 30-Day Free Returns',
        ],
        'wearables' => [
            'Sapphire crystal display with 2,000-nit peak outdoor readability',
            '24/7 heart-rate, SpO2, sleep stage, and dual-frequency GPS workout tracking',
            '5ATM water resistance with magnetic fast-charge dock included',
            'Backed by 2-Year CloudCart UK Protection & 30-Day Free Returns',
        ],
        'photography' => [
            'Multi-element glass optics with hardware image stabilisation',
            'High-dynamic-range sensor for crisp low-light photos and 4K video',
            'Instant wireless transfer + USB-C high-speed RAW/JPEG offload',
            'Backed by 2-Year CloudCart UK Protection & 30-Day Free Returns',
        ],
        default => [
            'Premium aluminium and matte soft-touch finish built for daily reliability',
            'Universal compatibility across Windows, macOS, iOS, and Android devices',
            'Integrated over-voltage, thermal, and short-circuit safety protection',
            'Backed by 2-Year CloudCart UK Protection & 30-Day Free Returns',
        ],
    };

    return [
        'rating' => number_format($rating, 1),
        'reviews' => number_format($reviews),
        'rrp' => $rrp,
        'savings' => max(0.0, $rrp - $price),
        'discount_pct' => $discountPct,
        'badge' => $badge,
        'badge_class' => $badgeClass,
        'claimed_pct' => $claimedPct,
        'specs' => $specs,
    ];
}
