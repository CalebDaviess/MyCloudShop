<?php
declare(strict_types=1);

define('CLOUDCART_ROOT', __DIR__);

require_once CLOUDCART_ROOT . '/src/Bootstrap/env.php';
require_once CLOUDCART_ROOT . '/src/Bootstrap/session.php';
require_once CLOUDCART_ROOT . '/src/Bootstrap/headers.php';

require_once CLOUDCART_ROOT . '/src/Database/ShopDatabase.php';

require_once CLOUDCART_ROOT . '/src/Security/csrf.php';
require_once CLOUDCART_ROOT . '/src/Security/auth.php';
require_once CLOUDCART_ROOT . '/src/Security/totp.php';
require_once CLOUDCART_ROOT . '/src/Security/entra.php';

require_once CLOUDCART_ROOT . '/src/Commerce/catalogue.php';
require_once CLOUDCART_ROOT . '/src/Commerce/cart.php';
require_once CLOUDCART_ROOT . '/src/Commerce/orders.php';

require_once CLOUDCART_ROOT . '/src/View/Layout.php';
