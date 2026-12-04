<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}

$query = isset($_GET['q']) && is_string($_GET['q']) ? trim(substr($_GET['q'], 0, 80)) : '';
$category = isset($_GET['category']) && is_string($_GET['category']) ? trim(substr($_GET['category'], 0, 60)) : '';
$maxPrice = isset($_GET['max_price']) && is_string($_GET['max_price']) ? trim($_GET['max_price']) : '';

$result = search_catalogue([
    'search' => $query,
    'category' => $category,
    'max_price' => $maxPrice,
    'sort' => 'featured',
]);

$items = array_map(static function (array $product): array {
    return [
        'id' => (int) $product['id'],
        'name' => (string) $product['name'],
        'category' => (string) $product['category'],
        'price' => money((float) $product['price']),
        'stock' => (int) $product['stock'],
        'image' => product_image_url((string) $product['image'], (string) $product['name']),
        'url' => 'product.php?id=' . (int) $product['id'],
    ];
}, array_slice($result['products'], 0, 6));

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode([
    'query' => $query,
    'match_type' => $result['match_type'],
    'reason' => $result['reason'],
    'total' => count($result['products']),
    'items' => $items,
], JSON_THROW_ON_ERROR);
