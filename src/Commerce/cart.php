<?php
declare(strict_types=1);

function cart_items(): array
{
    $cart = $_SESSION['cart'] ?? [];
    if (!is_array($cart)) {
        return [];
    }
    $quantities = [];
    foreach ($cart as $productId => $quantity) {
        $validatedId = filter_var((string) $productId, FILTER_VALIDATE_INT);
        $validatedQuantity = filter_var($quantity, FILTER_VALIDATE_INT);
        if ($validatedId !== false && $validatedId > 0 && $validatedQuantity !== false && $validatedQuantity > 0) {
            $quantities[(int) $validatedId] = (int) $validatedQuantity;
        }
    }
    if ($quantities === []) {
        return [];
    }
    $placeholders = implode(', ', array_fill(0, count($quantities), '?'));
    $products = db()->all(
        'SELECT id, name, description, category, price, stock, image, is_featured, is_active FROM products WHERE id IN (' . $placeholders . ')',
        array_keys($quantities)
    );
    $productsById = [];
    foreach ($products as $product) {
        $productsById[(int) $product['id']] = $product;
    }
    $items = [];
    foreach ($quantities as $productId => $quantity) {
        $product = $productsById[$productId] ?? null;
        if ($product === null || !(bool) $product['is_active'] || (int) $product['stock'] < 1) {
            continue;
        }
        $quantity = max(1, min((int) $quantity, (int) $product['stock']));
        $items[] = [
            'product' => $product,
            'quantity' => $quantity,
            'subtotal' => $quantity * (float) $product['price'],
        ];
    }
    return $items;
}

function cart_count(): int
{
    return array_sum(array_map(static fn(array $item): int => (int) $item['quantity'], cart_items()));
}

function cart_total(array $items): float
{
    return array_sum(array_map(static fn(array $item): float => (float) $item['subtotal'], $items));
}

function money(float $amount): string
{
    return '£' . number_format($amount, 2);
}

function delivery_fee(float $subtotal): float
{
    return $subtotal >= 100 ? 0.0 : 4.95;
}
