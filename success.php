<?php
require_once __DIR__ . '/app.php';
$user = require_user();
$orderId = filter_var($_GET['order'] ?? null, FILTER_VALIDATE_INT);
$order = $orderId === false || $orderId === null
    ? null
    : db()->one(
        'SELECT id, status, total, payment_reference FROM orders WHERE id = ? AND user_id = ?',
        [(int) $orderId, (int) $user['id']]
    );
if ($order === null) {
    redirect('account.php');
}
$items = db()->all(
    'SELECT product_name, quantity FROM order_items WHERE order_id = ?',
    [(int) $order['id']]
);
$receipt = order_receipt_for((int) $order['id']);
$receiptLines = is_array($receipt) && isset($receipt['lines']) && is_array($receipt['lines']) ? $receipt['lines'] : [];
site_shell_start('Your order is on its way', 'success-page');
?>
    <section class="confirmation-card" aria-labelledby="confirmation-title">
        <span class="confirmation-mark" aria-hidden="true">✓</span>
        <p class="section-eyebrow">ALL NICE AND NEAT</p>
        <h1 id="confirmation-title">It’s in the<br><em>works.</em></h1>
        <p class="confirmation-message">Your demo order is safely recorded. This was a simulated checkout — no payment was taken.</p>
        <div class="confirmation-summary">
            <div><span>Order</span><strong>CC-<?= e(str_pad((string) $order['id'], 6, '0', STR_PAD_LEFT)) ?></strong></div>
            <div><span>What’s on its way</span><strong><?= e(implode(', ', array_map(static fn(array $item): string => (int) $item['quantity'] . ' × ' . $item['product_name'], $items))) ?></strong></div>
            <div><span>Demo total</span><strong><?= money((float) $order['total']) ?></strong></div>
            <div><span>First update</span><strong><?= e($order['status']) ?></strong></div>
        </div>
        <?php if ($receipt !== null): ?>
            <div class="function-receipt-card" aria-labelledby="receipt-title">
                <div class="function-receipt-header">
                    <div>
                        <p class="section-eyebrow">SERVERLESS DIGITAL RECEIPT</p>
                        <h2 id="receipt-title"><?= e((string) ($receipt['receipt_number'] ?? 'Verified')) ?></h2>
                    </div>
                    <span class="function-receipt-badge">Azure Function verified</span>
                </div>
                <div class="function-receipt-grid">
                    <div>
                        <span>Dispatch tier</span>
                        <strong><?= e((string) ($receipt['dispatch_tier'] ?? 'Standard Tracked UK Dispatch')) ?></strong>
                    </div>
                    <div>
                        <span>Estimated dispatch</span>
                        <strong><?= e((string) ($receipt['estimated_dispatch'] ?? 'Next business day')) ?></strong>
                    </div>
                    <div>
                        <span>Included UK VAT (20%)</span>
                        <strong><?= money((float) ($receipt['vat_included'] ?? 0)) ?></strong>
                    </div>
                    <div>
                        <span>Processed (UTC)</span>
                        <strong><?= e((string) ($receipt['processed_at'] ?? '')) ?></strong>
                    </div>
                </div>
                <?php if ($receiptLines !== []): ?>
                    <ul class="function-receipt-lines">
                        <?php foreach ($receiptLines as $line): ?>
                            <?php if (is_array($line)): ?>
                                <li>
                                    <span><?= (int) ($line['quantity'] ?? 1) ?> × <?= e((string) ($line['name'] ?? '')) ?></span>
                                    <strong><?= money((float) ($line['line_total'] ?? 0)) ?></strong>
                                </li>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <div class="confirmation-actions">
            <a class="button button-dark" href="account.php">Follow your order <span aria-hidden="true">↗</span></a>
            <a class="text-link" href="home.php#shop">Keep exploring <span aria-hidden="true">↗</span></a>
        </div>
    </section>
<?php site_shell_end(); ?>
