<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function post_string(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : '';
}

function redirect(string $location): never
{
    header('Location: ' . $location, true, 303);
    exit;
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function take_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($flash) ? $flash : null;
}

function site_shell_start(string $title, string $pageClass = ''): void
{
    $user = current_user();
    $flash = take_flash();
    $cartItems = cart_items();
    $cartCount = array_sum(array_map(static fn(array $item): int => (int) $item['quantity'], $cartItems));
    $cartSubtotal = cart_total($cartItems);
    $currentSearch = isset($_GET['search']) && is_string($_GET['search']) ? trim(substr($_GET['search'], 0, 80)) : '';
    $currentCategory = isset($_GET['category']) && is_string($_GET['category']) ? trim(substr($_GET['category'], 0, 60)) : '';
    $navCategories = ['Computing', 'Gaming', 'Audio', 'Wearables', 'Photography', 'Accessories', 'Home'];
    $currentMaxPrice = isset($_GET['max_price']) && is_string($_GET['max_price']) ? trim($_GET['max_price']) : '';
    $popularSearches = ['Laptop', 'Gaming Mouse', 'ANC Headphones', 'OLED Monitor', 'Smart Watch', '4K Drone', 'Keyboard', 'Charging Stand'];
    $cssVersion = @filemtime(CLOUDCART_ROOT . '/assets/css/styles.css') ?: 1;
    $jsVersion = @filemtime(CLOUDCART_ROOT . '/assets/js/store.js') ?: 1;
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0f172a">
    <title><?= e($title) ?> · CloudCart.co.uk</title>
    <link rel="stylesheet" href="assets/css/styles.css?v=<?= (int) $cssVersion ?>">
    <script src="assets/js/store.js?v=<?= (int) $jsVersion ?>" defer></script>
</head>
<body class="store-page <?= e($pageClass) ?>">
    <a class="skip-link" href="#main-content">Skip to content</a>

    <header class="store-header">
        <div class="header-main-bar">
            <div class="header-brand-group">
                <a class="store-brand" href="home.php" aria-label="CloudCart UK home">
                    <span class="brand-main">cloud<span>cart</span><small>.co.uk</small></span>
                    <span class="brand-prime-tag"><i aria-hidden="true">⚡</i> superb tech</span>
                </a>
                <a class="header-location" href="home.php#shop" aria-label="UK Next-Day Delivery">
                    <span class="loc-pin" aria-hidden="true">📍</span>
                    <span>
                        <small>Deliver to Cardiff &amp; UK</small>
                        <strong>FREE Next-Day over £100</strong>
                    </span>
                </a>
            </div>

            <div class="header-search-wrap" data-live-search>
                <form class="header-search-bar" method="get" action="home.php#shop" role="search">
                    <label class="header-search-category">
                        <span class="visually-hidden">Department</span>
                        <select name="category" aria-label="Search department" data-search-category>
                            <option value="">All Tech</option>
                            <?php foreach ($navCategories as $navCat): ?>
                                <option value="<?= e($navCat) ?>" <?= $currentCategory === $navCat ? 'selected' : '' ?>><?= e($navCat) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="header-search-input">
                        <span class="visually-hidden">Search CloudCart.co.uk</span>
                        <input
                            type="search"
                            name="search"
                            value="<?= e($currentSearch) ?>"
                            placeholder="Search laptops, mice, 240Hz monitors, headphones, drones…"
                            autocomplete="off"
                            data-search-input
                            aria-autocomplete="list"
                            aria-controls="header-search-dropdown"
                            aria-expanded="false"
                        >
                    </label>
                    <label class="header-search-budget">
                        <span class="visually-hidden">Max budget</span>
                        <select name="max_price" aria-label="Maximum price" data-search-budget>
                            <option value="">Any £</option>
                            <option value="100" <?= $currentMaxPrice === '100' ? 'selected' : '' ?>>Under £100</option>
                            <option value="200" <?= $currentMaxPrice === '200' ? 'selected' : '' ?>>Under £200</option>
                            <option value="500" <?= $currentMaxPrice === '500' ? 'selected' : '' ?>>Under £500</option>
                        </select>
                    </label>
                    <button class="header-search-submit" type="submit" aria-label="Search CloudCart">
                        <span aria-hidden="true">⌕</span>
                    </button>
                </form>

                <div class="search-dropdown" id="header-search-dropdown" role="listbox" aria-label="Search suggestions" hidden>
                    <div class="search-dropdown-default" data-search-default>
                        <p class="search-dropdown-heading">Popular UK Tech Searches</p>
                        <div class="search-quick-chips">
                            <?php foreach ($popularSearches as $term): ?>
                                <a class="search-quick-chip" href="home.php?search=<?= rawurlencode($term) ?>#shop"><?= e($term) ?></a>
                            <?php endforeach; ?>
                        </div>
                        <p class="search-dropdown-heading">Quick Price Filters</p>
                        <div class="search-quick-chips">
                            <a class="search-quick-chip is-budget" href="home.php?max_price=100#shop">Under £100</a>
                            <a class="search-quick-chip is-budget" href="home.php?max_price=200#shop">Under £200</a>
                            <a class="search-quick-chip is-budget" href="home.php?sort=price-low#shop">Lowest Price First</a>
                            <a class="search-quick-chip is-budget" href="home.php?in_stock=1#shop">In Stock Ready to Ship</a>
                        </div>
                    </div>
                    <div class="search-dropdown-results" data-search-results hidden></div>
                </div>
            </div>

            <button class="mobile-menu-toggle" type="button" aria-expanded="false" aria-controls="primary-navigation">Menu ☰</button>

            <div class="header-actions" id="primary-navigation">
                <?php if ($user !== null): ?>
                    <a class="header-action-item" href="account.php">
                        <small>Hello, <?= e(explode(' ', (string) $user['name'])[0]) ?></small>
                        <strong>Account &amp; Security</strong>
                    </a>
                    <a class="header-action-item" href="account.php#orders-title">
                        <small>Track &amp; Manage</small>
                        <strong>Returns &amp; Orders</strong>
                    </a>
                    <?php if ($user['is_admin']): ?>
                        <a class="header-action-item header-admin-pill" href="admin.php">
                            <small>Admin Studio</small>
                            <strong>Manage Store</strong>
                        </a>
                    <?php endif; ?>
                    <form action="logout.php" method="post" class="inline-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <button class="header-signout-btn" type="submit">Sign out</button>
                    </form>
                <?php else: ?>
                    <a class="header-action-item" href="login.php">
                        <small>Hello, sign in</small>
                        <strong>Account &amp; Lists</strong>
                    </a>
                    <a class="header-action-item" href="register.php">
                        <small>New customer?</small>
                        <strong>Create Account</strong>
                    </a>
                <?php endif; ?>

                <a class="bag-link" href="cart.php" aria-label="Shopping basket, <?= $cartCount ?> items">
                    <span class="bag-icon-wrap">
                        <span class="bag-count"><?= $cartCount ?></span>
                        <span class="bag-svg" aria-hidden="true">🛒</span>
                    </span>
                    <span class="bag-label">
                        <small>Basket</small>
                        <strong><?= money($cartSubtotal) ?></strong>
                    </span>
                </a>
            </div>
        </div>

        <nav class="store-subnav" aria-label="Department navigation">
            <div class="subnav-inner">
                <a class="subnav-link <?= $currentCategory === '' && $currentSearch === '' ? 'is-active' : '' ?>" href="home.php">☰ All Departments</a>
                <a class="subnav-link subnav-deal" href="home.php#deals">🔥 Today’s Lightning Deals</a>
                <?php foreach ($navCategories as $navCat): ?>
                    <a class="subnav-link <?= $currentCategory === $navCat ? 'is-active' : '' ?>" href="home.php?category=<?= rawurlencode($navCat) ?>#shop"><?= e($navCat) ?></a>
                <?php endforeach; ?>
                <span class="subnav-promise">✓ <strong>Superb Tech:</strong> Free Next-Day UK Delivery over £100 &amp; 30-Day Returns</span>
            </div>
        </nav>
    </header>
    <?php if ($flash !== null): ?>
        <div class="flash flash-<?= e($flash['type'] ?? 'info') ?>" role="<?= ($flash['type'] ?? '') === 'error' ? 'alert' : 'status' ?>">
            <?= e($flash['message'] ?? '') ?>
        </div>
    <?php endif; ?>
    <main id="main-content">
<?php
}

function site_shell_end(): void
{
    ?>
    </main>
    <footer class="store-footer">
        <a class="footer-back-top" href="#main-content">Back to top ↑</a>
        <div class="footer-grid">
            <div class="footer-col">
                <a class="store-brand footer-logo" href="home.php">
                    <span class="brand-main">cloud<span>cart</span><small>.co.uk</small></span>
                </a>
                <p>The UK’s flagship destination for high-performance computing, spatial audio, esports hardware, and creator gear.</p>
                <div class="footer-badges">
                    <span>⚡ Next-Day UK Dispatch</span>
                    <span>🔒 256-Bit TLS &amp; TOTP MFA</span>
                    <span>☁️ Powered by Microsoft Azure</span>
                </div>
            </div>
            <div class="footer-col">
                <h3>Shop Departments</h3>
                <ul>
                    <li><a href="home.php?category=Computing#shop">Laptops &amp; OLED Monitors</a></li>
                    <li><a href="home.php?category=Gaming#shop">PC &amp; Console Gaming</a></li>
                    <li><a href="home.php?category=Audio#shop">ANC Headphones &amp; Hi-Fi</a></li>
                    <li><a href="home.php?category=Wearables#shop">Smartwatches &amp; Fitness</a></li>
                    <li><a href="home.php?category=Photography#shop">Cameras &amp; 4K Drones</a></li>
                </ul>
            </div>
            <div class="footer-col">
                <h3>Your Account &amp; Orders</h3>
                <ul>
                    <li><a href="account.php">Track Your Orders</a></li>
                    <li><a href="account.php#favourites">Saved Wish List</a></li>
                    <li><a href="account.php#security">Authenticator MFA &amp; Security</a></li>
                    <li><a href="cart.php">View Shopping Basket</a></li>
                    <li><a href="login.php">Sign In / Register</a></li>
                </ul>
            </div>
            <div class="footer-col">
                <h3>CloudCart Guarantee</h3>
                <ul>
                    <li><a href="home.php#deals">Today’s Lightning Deals</a></li>
                    <li><a href="home.php#shop">Free UK Delivery Over £100</a></li>
                    <li><a href="home.php#shop">30-Day Money-Back Guarantee</a></li>
                    <li><a href="home.php#shop">2-Year UK Hardware Warranty</a></li>
                </ul>
            </div>
        </div>
        <div class="footer-bottom">
            <p>© <?= date('Y') ?> CloudCart.co.uk · Multi-Tier Cloud E-Commerce Demonstrator (Azure App Service + Azure SQL + Azure Functions)</p>
            <span>Simulated Demo Checkout · No Real Payment Is Taken</span>
        </div>
    </footer>
</body>
</html>
<?php
}
