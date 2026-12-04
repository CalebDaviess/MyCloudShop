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

/**
 * Normalizes a single search word (basic plural/stem normalization).
 */
function normalize_search_token(string $token): string
{
    $token = strtolower(trim($token));
    $irregular = [
        'mice' => 'mouse',
        'watches' => 'watch',
        'batteries' => 'battery',
        'accessories' => 'accessory',
        'earphones' => 'earbud',
        'earbuds' => 'earbud',
        'airpods' => 'earbud',
        'headphones' => 'headphone',
        'laptops' => 'laptop',
        'computers' => 'computer',
        'keyboards' => 'keyboard',
        'monitors' => 'monitor',
        'screens' => 'screen',
        'displays' => 'display',
        'speakers' => 'speaker',
        'cameras' => 'camera',
        'drones' => 'drone',
        'chargers' => 'charger',
        'controllers' => 'controller',
        'headsets' => 'headset',
        'mics' => 'mic',
        'microphones' => 'mic',
        'lights' => 'light',
        'lamps' => 'lamp',
        'drives' => 'drive',
        'ssds' => 'ssd',
        'phones' => 'phone',
    ];
    if (isset($irregular[$token])) {
        return $irregular[$token];
    }
    if (strlen($token) > 4 && str_ends_with($token, 'ies')) {
        return substr($token, 0, -3) . 'y';
    }
    if (strlen($token) > 3 && str_ends_with($token, 's') && !str_ends_with($token, 'ss')) {
        return substr($token, 0, -1);
    }
    return $token;
}

/**
 * Splits a search query into normalized tokens.
 *
 * @return list<string>
 */
function search_tokens(string $query): array
{
    $clean = strtolower(trim($query));
    if ($clean === '') {
        return [];
    }
    $raw = preg_split('/[^a-z0-9]+/i', $clean, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($raw)) {
        return [];
    }
    $stopWords = ['the', 'and', 'for', 'with', 'best', 'new', 'buy', 'uk', 'cheap', 'good', 'top', 'a', 'an', 'of', 'in', 'to'];
    $tokens = [];
    foreach ($raw as $part) {
        if (in_array($part, $stopWords, true)) {
            continue;
        }
        $normalized = normalize_search_token($part);
        if ($normalized !== '') {
            $tokens[] = $normalized;
        }
    }
    if ($tokens === [] && $raw !== []) {
        $tokens[] = normalize_search_token($raw[0]);
    }
    return array_values(array_unique($tokens));
}

/**
 * Maps arbitrary tech/lifestyle keywords to related CloudCart departments & keywords
 * so searches without exact matches always surface relevant products.
 *
 * @return array{categories: list<string>, keywords: list<string>}
 */
function related_search_targets(array $tokens): array
{
    $intentMap = [
        // Computing & Peripherals
        'mouse' => ['categories' => ['Gaming', 'Computing', 'Accessories'], 'keywords' => ['mouse', 'keyboard', 'laptop', 'monitor']],
        'mousepad' => ['categories' => ['Gaming', 'Computing', 'Accessories'], 'keywords' => ['mouse', 'keyboard', 'desk']],
        'trackpad' => ['categories' => ['Computing', 'Gaming', 'Accessories'], 'keywords' => ['mouse', 'laptop', 'keyboard']],
        'computer' => ['categories' => ['Computing', 'Gaming', 'Accessories'], 'keywords' => ['laptop', 'monitor', 'keyboard', 'mouse', 'ssd']],
        'pc' => ['categories' => ['Computing', 'Gaming', 'Accessories'], 'keywords' => ['laptop', 'monitor', 'keyboard', 'mouse', 'ssd']],
        'desktop' => ['categories' => ['Computing', 'Gaming', 'Home'], 'keywords' => ['monitor', 'keyboard', 'mouse', 'desk']],
        'macbook' => ['categories' => ['Computing', 'Accessories'], 'keywords' => ['laptop', 'ssd', 'monitor']],
        'mac' => ['categories' => ['Computing', 'Accessories'], 'keywords' => ['laptop', 'monitor', 'keyboard']],
        'notebook' => ['categories' => ['Computing'], 'keywords' => ['laptop']],
        'laptop' => ['categories' => ['Computing', 'Accessories'], 'keywords' => ['laptop', 'ssd', 'monitor', 'keyboard']],
        'gpu' => ['categories' => ['Computing', 'Gaming'], 'keywords' => ['monitor', 'laptop', 'gaming']],
        'cpu' => ['categories' => ['Computing', 'Gaming'], 'keywords' => ['laptop', 'monitor']],
        'ram' => ['categories' => ['Computing', 'Accessories'], 'keywords' => ['laptop', 'ssd']],
        'screen' => ['categories' => ['Computing', 'Gaming'], 'keywords' => ['monitor', 'oled', 'laptop']],
        'display' => ['categories' => ['Computing', 'Gaming'], 'keywords' => ['monitor', 'oled', 'laptop']],
        'monitor' => ['categories' => ['Computing', 'Gaming'], 'keywords' => ['monitor', 'laptop']],
        'tv' => ['categories' => ['Computing', 'Audio'], 'keywords' => ['monitor', 'speaker', 'oled']],
        'keyboard' => ['categories' => ['Computing', 'Gaming'], 'keywords' => ['keyboard', 'mouse', 'desk']],
        'keycap' => ['categories' => ['Computing', 'Gaming'], 'keywords' => ['keyboard']],
        'workstation' => ['categories' => ['Computing', 'Home', 'Accessories'], 'keywords' => ['laptop', 'monitor', 'desk', 'keyboard']],
        'office' => ['categories' => ['Computing', 'Home', 'Accessories'], 'keywords' => ['laptop', 'desk', 'keyboard', 'headphone']],
        'coding' => ['categories' => ['Computing', 'Audio'], 'keywords' => ['laptop', 'monitor', 'keyboard', 'headphone']],

        // Gaming & VR
        'game' => ['categories' => ['Gaming', 'Computing', 'Audio'], 'keywords' => ['gaming', 'controller', 'mouse', 'vr', 'monitor']],
        'gaming' => ['categories' => ['Gaming', 'Computing', 'Audio'], 'keywords' => ['gaming', 'controller', 'mouse', 'vr', 'monitor']],
        'gamer' => ['categories' => ['Gaming', 'Computing', 'Audio'], 'keywords' => ['controller', 'mouse', 'vr', 'monitor']],
        'esport' => ['categories' => ['Gaming', 'Computing'], 'keywords' => ['mouse', 'controller', 'monitor']],
        'ps5' => ['categories' => ['Gaming', 'Audio'], 'keywords' => ['controller', 'vr', 'headphone']],
        'playstation' => ['categories' => ['Gaming', 'Audio'], 'keywords' => ['controller', 'vr', 'headphone']],
        'xbox' => ['categories' => ['Gaming', 'Audio'], 'keywords' => ['controller', 'headphone', 'monitor']],
        'console' => ['categories' => ['Gaming', 'Audio'], 'keywords' => ['controller', 'vr', 'headphone']],
        'nintendo' => ['categories' => ['Gaming', 'Accessories'], 'keywords' => ['controller', 'headphone']],
        'switch' => ['categories' => ['Gaming', 'Computing'], 'keywords' => ['controller', 'keyboard']],
        'gamepad' => ['categories' => ['Gaming'], 'keywords' => ['controller']],
        'joystick' => ['categories' => ['Gaming'], 'keywords' => ['controller']],
        'controller' => ['categories' => ['Gaming', 'Computing'], 'keywords' => ['controller', 'mouse', 'vr']],
        'vr' => ['categories' => ['Gaming', 'Computing'], 'keywords' => ['vr', 'headset']],
        'quest' => ['categories' => ['Gaming'], 'keywords' => ['vr', 'headset']],
        'headset' => ['categories' => ['Audio', 'Gaming'], 'keywords' => ['headphone', 'vr', 'mic']],
        'stream' => ['categories' => ['Audio', 'Gaming', 'Photography'], 'keywords' => ['mic', 'camera', 'headphone']],
        'streaming' => ['categories' => ['Audio', 'Gaming', 'Photography'], 'keywords' => ['mic', 'camera', 'headphone']],
        'twitch' => ['categories' => ['Audio', 'Gaming'], 'keywords' => ['mic', 'headphone', 'mouse']],

        // Audio
        'audio' => ['categories' => ['Audio', 'Gaming'], 'keywords' => ['headphone', 'speaker', 'earbud', 'mic']],
        'music' => ['categories' => ['Audio'], 'keywords' => ['headphone', 'speaker', 'earbud']],
        'sound' => ['categories' => ['Audio'], 'keywords' => ['speaker', 'headphone', 'earbud']],
        'headphone' => ['categories' => ['Audio'], 'keywords' => ['headphone', 'earbud', 'speaker']],
        'earbud' => ['categories' => ['Audio', 'Accessories'], 'keywords' => ['earbud', 'headphone', 'charging']],
        'pod' => ['categories' => ['Audio'], 'keywords' => ['earbud', 'headphone']],
        'beat' => ['categories' => ['Audio'], 'keywords' => ['headphone', 'earbud', 'speaker']],
        'sony' => ['categories' => ['Audio', 'Photography', 'Gaming'], 'keywords' => ['headphone', 'camera', 'controller']],
        'bose' => ['categories' => ['Audio'], 'keywords' => ['headphone', 'speaker', 'earbud']],
        'speaker' => ['categories' => ['Audio', 'Home'], 'keywords' => ['speaker', 'headphone']],
        'bluetooth' => ['categories' => ['Audio', 'Computing', 'Gaming'], 'keywords' => ['wireless', 'headphone', 'speaker', 'earbud']],
        'wireless' => ['categories' => ['Audio', 'Computing', 'Gaming', 'Accessories'], 'keywords' => ['wireless', 'charging', 'earbud', 'mouse']],
        'anc' => ['categories' => ['Audio'], 'keywords' => ['headphone', 'earbud']],
        'noise' => ['categories' => ['Audio'], 'keywords' => ['headphone', 'earbud', 'mic']],
        'podcast' => ['categories' => ['Audio', 'Computing'], 'keywords' => ['mic', 'headphone']],
        'mic' => ['categories' => ['Audio', 'Gaming'], 'keywords' => ['mic', 'headphone']],
        'xlr' => ['categories' => ['Audio'], 'keywords' => ['mic']],

        // Phones, Charging & Storage
        'phone' => ['categories' => ['Accessories', 'Wearables', 'Audio'], 'keywords' => ['charging', 'watch', 'earbud']],
        'iphone' => ['categories' => ['Accessories', 'Wearables', 'Audio'], 'keywords' => ['charging', 'magsafe', 'watch', 'earbud']],
        'samsung' => ['categories' => ['Accessories', 'Wearables', 'Audio', 'Computing'], 'keywords' => ['charging', 'watch', 'earbud', 'monitor']],
        'android' => ['categories' => ['Accessories', 'Wearables', 'Audio'], 'keywords' => ['charging', 'watch', 'earbud']],
        'pixel' => ['categories' => ['Accessories', 'Wearables', 'Audio'], 'keywords' => ['charging', 'watch', 'earbud']],
        'ipad' => ['categories' => ['Computing', 'Accessories'], 'keywords' => ['laptop', 'keyboard', 'charging']],
        'tablet' => ['categories' => ['Computing', 'Accessories'], 'keywords' => ['laptop', 'keyboard', 'charging']],
        'charger' => ['categories' => ['Accessories', 'Home'], 'keywords' => ['charging', 'dock', 'qi2']],
        'charging' => ['categories' => ['Accessories', 'Home'], 'keywords' => ['charging', 'dock', 'qi2']],
        'magsafe' => ['categories' => ['Accessories', 'Audio'], 'keywords' => ['charging', 'earbud']],
        'qi' => ['categories' => ['Accessories'], 'keywords' => ['charging', 'qi2']],
        'qi2' => ['categories' => ['Accessories'], 'keywords' => ['charging']],
        'powerbank' => ['categories' => ['Accessories'], 'keywords' => ['charging', 'ssd']],
        'battery' => ['categories' => ['Accessories', 'Wearables'], 'keywords' => ['charging', 'watch']],
        'cable' => ['categories' => ['Accessories', 'Computing'], 'keywords' => ['charging', 'ssd', 'usb']],
        'usb' => ['categories' => ['Accessories', 'Computing'], 'keywords' => ['ssd', 'mic', 'monitor']],
        'dock' => ['categories' => ['Accessories', 'Computing'], 'keywords' => ['charging', 'laptop']],
        'ssd' => ['categories' => ['Accessories', 'Computing'], 'keywords' => ['ssd', 'nvme', 'laptop']],
        'storage' => ['categories' => ['Accessories', 'Computing'], 'keywords' => ['ssd', 'nvme', 'laptop']],
        'drive' => ['categories' => ['Accessories', 'Computing'], 'keywords' => ['ssd', 'nvme']],
        'hdd' => ['categories' => ['Accessories', 'Computing'], 'keywords' => ['ssd', 'nvme']],
        'backup' => ['categories' => ['Accessories', 'Computing'], 'keywords' => ['ssd', 'nvme']],

        // Wearables & Fitness
        'watch' => ['categories' => ['Wearables', 'Accessories'], 'keywords' => ['watch', 'smartwatch', 'charging']],
        'smartwatch' => ['categories' => ['Wearables', 'Accessories'], 'keywords' => ['watch', 'charging']],
        'apple' => ['categories' => ['Computing', 'Wearables', 'Accessories', 'Audio'], 'keywords' => ['laptop', 'watch', 'charging', 'earbud']],
        'garmin' => ['categories' => ['Wearables'], 'keywords' => ['watch', 'gps']],
        'fitbit' => ['categories' => ['Wearables'], 'keywords' => ['watch']],
        'fitness' => ['categories' => ['Wearables', 'Audio'], 'keywords' => ['watch', 'earbud']],
        'running' => ['categories' => ['Wearables', 'Audio'], 'keywords' => ['watch', 'earbud']],
        'health' => ['categories' => ['Wearables'], 'keywords' => ['watch']],

        // Photography & Video
        'camera' => ['categories' => ['Photography', 'Computing'], 'keywords' => ['camera', 'drone']],
        'photo' => ['categories' => ['Photography', 'Computing'], 'keywords' => ['camera', 'drone']],
        'photography' => ['categories' => ['Photography'], 'keywords' => ['camera', 'drone']],
        'polaroid' => ['categories' => ['Photography'], 'keywords' => ['camera', 'instant']],
        'instant' => ['categories' => ['Photography'], 'keywords' => ['camera']],
        'film' => ['categories' => ['Photography'], 'keywords' => ['camera', 'drone']],
        'lens' => ['categories' => ['Photography'], 'keywords' => ['camera', 'drone']],
        'dslr' => ['categories' => ['Photography'], 'keywords' => ['camera', 'drone']],
        'mirrorless' => ['categories' => ['Photography'], 'keywords' => ['camera']],
        'webcam' => ['categories' => ['Photography', 'Audio', 'Computing'], 'keywords' => ['camera', 'mic', 'laptop']],
        'video' => ['categories' => ['Photography', 'Audio', 'Computing'], 'keywords' => ['drone', 'camera', 'mic', 'monitor']],
        'vlog' => ['categories' => ['Photography', 'Audio'], 'keywords' => ['camera', 'drone', 'mic']],
        'youtube' => ['categories' => ['Photography', 'Audio', 'Computing'], 'keywords' => ['mic', 'camera', 'drone', 'laptop']],
        'creator' => ['categories' => ['Computing', 'Photography', 'Audio'], 'keywords' => ['laptop', 'monitor', 'camera', 'mic', 'drone']],
        'drone' => ['categories' => ['Photography'], 'keywords' => ['drone', 'camera']],
        'dji' => ['categories' => ['Photography'], 'keywords' => ['drone', 'camera']],
        'gopro' => ['categories' => ['Photography'], 'keywords' => ['camera', 'drone']],
        'gimbal' => ['categories' => ['Photography'], 'keywords' => ['drone', 'camera']],

        // Home & Desk Setup
        'lamp' => ['categories' => ['Home', 'Accessories'], 'keywords' => ['light', 'desk']],
        'light' => ['categories' => ['Home', 'Accessories'], 'keywords' => ['light', 'desk']],
        'lighting' => ['categories' => ['Home', 'Photography'], 'keywords' => ['light', 'desk']],
        'led' => ['categories' => ['Home', 'Computing'], 'keywords' => ['light', 'monitor']],
        'desk' => ['categories' => ['Home', 'Computing', 'Accessories'], 'keywords' => ['desk', 'light', 'keyboard', 'monitor', 'charging']],
        'setup' => ['categories' => ['Computing', 'Home', 'Gaming'], 'keywords' => ['monitor', 'keyboard', 'mouse', 'light', 'mic']],
        'home' => ['categories' => ['Home', 'Audio', 'Accessories'], 'keywords' => ['light', 'speaker', 'charging']],
        'smart' => ['categories' => ['Wearables', 'Audio', 'Home'], 'keywords' => ['watch', 'speaker', 'light']],
    ];

    $categories = [];
    $keywords = [];
    foreach ($tokens as $token) {
        if (isset($intentMap[$token])) {
            foreach ($intentMap[$token]['categories'] as $cat) {
                $categories[] = $cat;
            }
            foreach ($intentMap[$token]['keywords'] as $kw) {
                $keywords[] = $kw;
            }
            continue;
        }
        // Prefix / close fuzzy match against intent keys (e.g., "mous" -> "mouse", "keyb" -> "keyboard")
        if (strlen($token) >= 3) {
            foreach ($intentMap as $key => $target) {
                if (str_starts_with($key, $token) || str_starts_with($token, $key) || (strlen($token) >= 4 && levenshtein($token, $key) <= 1)) {
                    foreach ($target['categories'] as $cat) {
                        $categories[] = $cat;
                    }
                    foreach ($target['keywords'] as $kw) {
                        $keywords[] = $kw;
                    }
                }
            }
        }
    }

    return [
        'categories' => array_values(array_unique($categories)),
        'keywords' => array_values(array_unique($keywords)),
    ];
}

/**
 * Sorts an array of products according to user selection while preserving relevance order when requested.
 */
function sort_product_list(array $list, string $sort, array $scores = []): array
{
    usort($list, static function (array $left, array $right) use ($sort, $scores): int {
        if ($sort === 'price-low') {
            $cmp = (float) $left['price'] <=> (float) $right['price'];
            return $cmp !== 0 ? $cmp : strcmp((string) $left['name'], (string) $right['name']);
        }
        if ($sort === 'price-high') {
            $cmp = (float) $right['price'] <=> (float) $left['price'];
            return $cmp !== 0 ? $cmp : strcmp((string) $left['name'], (string) $right['name']);
        }
        if ($sort === 'name') {
            return strcmp((string) $left['name'], (string) $right['name']);
        }
        $leftScore = $scores[(int) $left['id']] ?? 0;
        $rightScore = $scores[(int) $right['id']] ?? 0;
        if ($leftScore !== $rightScore) {
            return $rightScore <=> $leftScore;
        }
        $feat = (int) ($right['is_featured'] ?? 0) <=> (int) ($left['is_featured'] ?? 0);
        return $feat !== 0 ? $feat : ((int) $left['id'] <=> (int) $right['id']);
    });
    return $list;
}

/**
 * Smart catalogue search with normalization, fuzzy typo tolerance, price/stock filters,
 * and automatic related-product fallback when no exact match exists.
 *
 * @return array{products: list<array>, match_type: string, reason: ?string, related_categories: list<string>, total_catalogue: int}
 */
function search_catalogue(array $filters = []): array
{
    $search = trim((string) ($filters['search'] ?? ''));
    $category = trim((string) ($filters['category'] ?? ''));
    $sort = (string) ($filters['sort'] ?? 'featured');
    $maxPrice = isset($filters['max_price']) && is_numeric($filters['max_price']) && (float) $filters['max_price'] > 0
        ? (float) $filters['max_price']
        : null;
    $inStockOnly = !empty($filters['in_stock']);

    $allProducts = products(['sort' => 'featured']);
    $totalCatalogue = count($allProducts);

    $applyBasicFilters = static function (array $items, bool $useCategory, bool $useBudget, bool $useStock) use ($category, $maxPrice, $inStockOnly): array {
        return array_values(array_filter($items, static function (array $product) use ($category, $maxPrice, $inStockOnly, $useCategory, $useBudget, $useStock): bool {
            if ($useCategory && $category !== '' && strcasecmp((string) $product['category'], $category) !== 0) {
                return false;
            }
            if ($useBudget && $maxPrice !== null && (float) $product['price'] > $maxPrice) {
                return false;
            }
            if ($useStock && $inStockOnly && (int) $product['stock'] < 1) {
                return false;
            }
            return true;
        }));
    };

    if ($search === '') {
        $filtered = $applyBasicFilters($allProducts, true, true, true);
        if ($filtered === [] && ($maxPrice !== null || $inStockOnly)) {
            $relaxed = $applyBasicFilters($allProducts, true, false, false);
            return [
                'products' => sort_product_list($relaxed !== [] ? $relaxed : $allProducts, $sort),
                'match_type' => 'related',
                'reason' => 'No items matched that exact filter combination — showing the closest available tech instead.',
                'related_categories' => $category !== '' ? [$category] : [],
                'total_catalogue' => $totalCatalogue,
            ];
        }
        return [
            'products' => sort_product_list($filtered, $sort),
            'match_type' => 'all',
            'reason' => null,
            'related_categories' => [],
            'total_catalogue' => $totalCatalogue,
        ];
    }

    $queryLower = strtolower($search);
    $tokens = search_tokens($search);

    $scoreProducts = static function (array $pool) use ($queryLower, $tokens): array {
        $matched = [];
        $scores = [];
        foreach ($pool as $product) {
            $nameLower = strtolower((string) $product['name']);
            $descLower = strtolower((string) $product['description']);
            $catLower = strtolower((string) $product['category']);
            $nameWords = preg_split('/[^a-z0-9]+/i', $nameLower, -1, PREG_SPLIT_NO_EMPTY) ?: [];

            $score = 0;
            if (str_contains($nameLower, $queryLower)) {
                $score += 100;
            } elseif (str_contains($catLower, $queryLower)) {
                $score += 70;
            } elseif (str_contains($descLower, $queryLower)) {
                $score += 35;
            }

            foreach ($tokens as $token) {
                if (str_contains($nameLower, $token)) {
                    $score += 45;
                } elseif (str_contains($catLower, $token)) {
                    $score += 30;
                } elseif (str_contains($descLower, $token)) {
                    $score += 15;
                } elseif (strlen($token) >= 4) {
                    foreach ($nameWords as $word) {
                        $normWord = normalize_search_token($word);
                        if (strlen($normWord) >= 4 && levenshtein($token, $normWord) <= 1) {
                            $score += 25;
                            break;
                        }
                    }
                }
            }

            if ($score > 0) {
                $matched[] = $product;
                $scores[(int) $product['id']] = $score;
            }
        }
        return [$matched, $scores];
    };

    // 1. Direct match within selected filters
    $primaryPool = $applyBasicFilters($allProducts, true, true, true);
    [$directMatches, $directScores] = $scoreProducts($primaryPool);
    if ($directMatches !== []) {
        return [
            'products' => sort_product_list($directMatches, $sort, $directScores),
            'match_type' => 'exact',
            'reason' => null,
            'related_categories' => [],
            'total_catalogue' => $totalCatalogue,
        ];
    }

    // 2. If user narrowed to a single department or budget, try direct match across ALL departments
    if ($category !== '' || $maxPrice !== null) {
        $widerPool = $applyBasicFilters($allProducts, false, false, $inStockOnly);
        [$widerMatches, $widerScores] = $scoreProducts($widerPool);
        if ($widerMatches !== []) {
            $scopeNote = $category !== ''
                ? 'No exact matches for “' . $search . '” in ' . $category . ' — showing matching products from all departments.'
                : 'No exact matches for “' . $search . '” within that budget — showing matching products across all prices.';
            return [
                'products' => sort_product_list($widerMatches, $sort, $widerScores),
                'match_type' => 'related',
                'reason' => $scopeNote,
                'related_categories' => array_values(array_unique(array_column($widerMatches, 'category'))),
                'total_catalogue' => $totalCatalogue,
            ];
        }
    }

    // 3. Semantic related-product fallback (e.g., "mousepad"/"pc" -> Gaming & Computing, "iphone" -> Accessories & Wearables)
    $targets = related_search_targets($tokens);
    $relatedPool = $applyBasicFilters($allProducts, false, true, $inStockOnly);
    if ($relatedPool === []) {
        $relatedPool = $allProducts;
    }

    $relatedMatches = [];
    $relatedScores = [];
    if ($targets['categories'] !== [] || $targets['keywords'] !== []) {
        foreach ($relatedPool as $product) {
            $score = 0;
            $catIndex = array_search((string) $product['category'], $targets['categories'], true);
            if ($catIndex !== false) {
                $score += max(20, 60 - ($catIndex * 15));
            }
            $haystack = strtolower((string) $product['name'] . ' ' . (string) $product['description']);
            foreach ($targets['keywords'] as $kw) {
                if (str_contains($haystack, $kw)) {
                    $score += 25;
                }
            }
            if ($score > 0) {
                $relatedMatches[] = $product;
                $relatedScores[(int) $product['id']] = $score;
            }
        }
    }

    // Also try relaxed fuzzy match (edit distance <= 2 on words >= 5 chars)
    if ($relatedMatches === []) {
        foreach ($relatedPool as $product) {
            $words = preg_split('/[^a-z0-9]+/i', strtolower((string) $product['name'] . ' ' . (string) $product['category']), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $best = 0;
            foreach ($tokens as $token) {
                if (strlen($token) < 4) {
                    continue;
                }
                foreach ($words as $word) {
                    if (strlen($word) < 4) {
                        continue;
                    }
                    $dist = levenshtein($token, $word);
                    if ($dist <= 2) {
                        $best = max($best, 30 - ($dist * 10));
                    }
                }
            }
            if ($best > 0) {
                $relatedMatches[] = $product;
                $relatedScores[(int) $product['id']] = $best;
            }
        }
    }

    if ($relatedMatches !== []) {
        $sortedRelated = sort_product_list($relatedMatches, $sort, $relatedScores);
        $matchedCats = array_values(array_unique(array_column($sortedRelated, 'category')));
        $catSummary = implode(' & ', array_slice($matchedCats, 0, 2));
        return [
            'products' => $sortedRelated,
            'match_type' => 'related',
            'reason' => 'No exact matches for “' . $search . '” — showing related ' . $catSummary . ' tech you might like.',
            'related_categories' => $matchedCats,
            'total_catalogue' => $totalCatalogue,
        ];
    }

    // 4. Universal graceful fallback: show popular/featured items so search never hits a dead end
    $fallbackPool = $applyBasicFilters($allProducts, false, true, true);
    if ($fallbackPool === []) {
        $fallbackPool = $allProducts;
    }
    $fallbackList = array_slice(sort_product_list($fallbackPool, $sort), 0, 8);
    return [
        'products' => $fallbackList,
        'match_type' => 'fallback',
        'reason' => 'No exact matches for “' . $search . '” — explore our most popular UK tech instead.',
        'related_categories' => [],
        'total_catalogue' => $totalCatalogue,
    ];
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
        'assets/images/hero-charger.svg' => '3-in-1 Qi2 Magnetic Charging Dock (Artwork)',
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
    if (preg_match('#^assets/(?:images/)?[a-zA-Z0-9._-]+\.(svg|png|jpg|jpeg|webp)$#', $image) === 1) {
        return is_file(CLOUDCART_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $image));
    }
    return false;
}

function product_image_url(string $image, string $name = ''): string
{
    if (str_contains($image, 'photo-1586816879360-004f5b0c51e3') || $image === 'assets/hero-charger.svg') {
        return 'assets/images/hero-charger.svg';
    }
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
        return 'assets/images/hero-charger.svg';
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
