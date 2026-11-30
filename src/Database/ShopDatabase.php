<?php
declare(strict_types=1);

/**
 * Dual-driver database layer supporting Azure SQL (sqlsrv) with automatic SQLite fallback.
 */
final class ShopDatabase
{
    private ?PDO $pdo = null;
    private $sqlsrv = null;
    private string $driver;
    private bool $pdoTransactionActive = false;

    public function __construct()
    {
        $configuredDriver = strtolower(env_value('DB_DRIVER', env_value('MYSHOP_DB_DRIVER')));
        $server = env_value('DB_SERVER', env_value('SQLSRV_SERVER', 'tcp:mycardiffmet-caleb.database.windows.net,1433'));
        $password = env_value('DB_PASSWORD', env_value('SQLSRV_PWD'));
        $database = env_value('DB_DATABASE', env_value('SQLSRV_DATABASE', 'myDatabase'));
        $username = env_value('DB_USERNAME', env_value('SQLSRV_UID', 'myadmin'));

        $wantsSqlSrv = $configuredDriver === 'sqlsrv' || ($configuredDriver === '' && $server !== '' && $password !== '');
        $sqlsrvBackedOff = (int) ($_SESSION['sqlsrv_unavailable_until'] ?? 0) > time();

        if ($wantsSqlSrv && !$sqlsrvBackedOff) {
            try {
                if (!function_exists('sqlsrv_connect')) {
                    throw new RuntimeException('The PHP SQL Server extension is not available.');
                }
                if ($server === '' || $password === '' || $database === '' || $username === '') {
                    throw new RuntimeException('Set DB_SERVER, DB_DATABASE, DB_USERNAME, and DB_PASSWORD for the Azure SQL connection.');
                }
                $options = [
                    'Database' => $database,
                    'Uid' => $username,
                    'PWD' => $password,
                    'Encrypt' => true,
                    'TrustServerCertificate' => false,
                    'LoginTimeout' => 8,
                ];
                $connection = @sqlsrv_connect($server, $options);
                if ($connection === false) {
                    $this->reportSqlsrvError('Azure SQL connection failed');
                    throw new RuntimeException('The store database is temporarily unavailable.');
                }
                $this->driver = 'sqlsrv';
                $this->sqlsrv = $connection;
                $this->ensureSchema();
                $this->seedProducts();
                $this->one('SELECT TOP 1 id, name, description, category, price, stock, image, is_featured, is_active FROM products');
                $this->one('SELECT TOP 1 id, name, email, password_hash, mfa_secret, mfa_enabled, oauth_subject, is_admin, created_at FROM users');
                unset($_SESSION['sqlsrv_unavailable_until']);
                return;
            } catch (Throwable $exception) {
                error_log('CloudCart SQL Server unavailable, falling back to SQLite: ' . $exception->getMessage());
                if ($this->sqlsrv !== null && $this->sqlsrv !== false && function_exists('sqlsrv_close')) {
                    @sqlsrv_close($this->sqlsrv);
                }
                $this->sqlsrv = null;
                $_SESSION['sqlsrv_unavailable_until'] = time() + 15;
            }
        }

        $this->initSqlite();
    }

    private function initSqlite(): void
    {
        $this->driver = 'sqlite';
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            throw new RuntimeException('Enable PDO SQLite for local development or configure Azure SQL.');
        }

        $candidates = array_values(array_filter([
            env_value('DATA_DIRECTORY'),
            is_dir('/home/site') ? '/home/site/data/cloudcart' : '',
            is_dir('/home/LogFiles') ? '/home/LogFiles/cloudcart' : '',
            CLOUDCART_ROOT . DIRECTORY_SEPARATOR . 'data',
            sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cloudcart',
            env_value('HOME') !== '' ? env_value('HOME') . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'cloudcart' : '',
        ], static fn(string $path): bool => $path !== ''));

        foreach ($candidates as $dataDirectory) {
            try {
                if (!is_dir($dataDirectory) && !@mkdir($dataDirectory, 0770, true) && !is_dir($dataDirectory)) {
                    continue;
                }
                if (!is_writable($dataDirectory)) {
                    continue;
                }
                $this->pdo = new PDO('sqlite:' . $dataDirectory . DIRECTORY_SEPARATOR . 'myshop.sqlite');
                $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
                $this->pdo->exec('PRAGMA foreign_keys = ON');
                $this->pdo->exec('PRAGMA busy_timeout = 5000');
                $this->ensureSchema();
                $this->seedProducts();
                return;
            } catch (Throwable $exception) {
                error_log('CloudCart SQLite initialization failed in ' . $dataDirectory . ': ' . $exception->getMessage());
                $this->pdo = null;
            }
        }

        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->exec('PRAGMA foreign_keys = ON');
        $this->ensureSchema();
        $this->seedProducts();
    }

    public function isSqlServer(): bool
    {
        return $this->driver === 'sqlsrv';
    }

    private function reportSqlsrvError(string $context): void
    {
        $errors = function_exists('sqlsrv_errors') ? sqlsrv_errors(SQLSRV_ERR_ALL) : [];
        error_log($context . ': ' . json_encode($errors, JSON_UNESCAPED_SLASHES));
    }

    private function execute(string $sql, array $parameters = [])
    {
        if ($this->pdo !== null) {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($parameters);
            return $statement;
        }

        $statement = sqlsrv_query($this->sqlsrv, $sql, $parameters);
        if ($statement === false) {
            $this->reportSqlsrvError('Azure SQL query failed');
            throw new RuntimeException('The store database request failed.');
        }
        return $statement;
    }

    public function all(string $sql, array $parameters = []): array
    {
        $statement = $this->execute($sql, $parameters);
        if ($statement instanceof PDOStatement) {
            return $statement->fetchAll();
        }

        $rows = [];
        while (($row = sqlsrv_fetch_array($statement, SQLSRV_FETCH_ASSOC)) !== null) {
            if ($row === false) {
                break;
            }
            foreach ($row as $key => $value) {
                if ($value instanceof DateTimeInterface) {
                    $row[$key] = $value->format('Y-m-d H:i:s');
                }
            }
            $rows[] = $row;
        }
        sqlsrv_free_stmt($statement);
        return $rows;
    }

    public function one(string $sql, array $parameters = []): ?array
    {
        $rows = $this->all($sql, $parameters);
        return $rows[0] ?? null;
    }

    public function run(string $sql, array $parameters = []): int
    {
        $statement = $this->execute($sql, $parameters);
        if ($statement instanceof PDOStatement) {
            return $statement->rowCount();
        }
        $affected = sqlsrv_rows_affected($statement);
        sqlsrv_free_stmt($statement);
        return $affected === false ? 0 : $affected;
    }

    public function insert(string $table, array $values): int
    {
        $columns = array_keys($values);
        $columnList = implode(', ', $columns);
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $sql = 'INSERT INTO ' . $table . ' (' . $columnList . ') VALUES (' . $placeholders . ')';

        if ($this->pdo !== null) {
            $this->execute($sql, array_values($values));
            return (int) $this->pdo->lastInsertId();
        }

        $statement = $this->execute(
            'INSERT INTO ' . $table . ' (' . $columnList . ') OUTPUT INSERTED.id VALUES (' . $placeholders . ')',
            array_values($values)
        );
        $row = sqlsrv_fetch_array($statement, SQLSRV_FETCH_ASSOC);
        sqlsrv_free_stmt($statement);
        return (int) ($row['id'] ?? 0);
    }

    public function begin(): void
    {
        if ($this->pdo !== null) {
            $this->pdo->exec('BEGIN IMMEDIATE');
            $this->pdoTransactionActive = true;
            return;
        }
        if (!sqlsrv_begin_transaction($this->sqlsrv)) {
            $this->reportSqlsrvError('Azure SQL transaction could not start');
            throw new RuntimeException('The checkout could not be started.');
        }
    }

    public function commit(): void
    {
        if ($this->pdo !== null) {
            $this->pdo->exec('COMMIT');
            $this->pdoTransactionActive = false;
            return;
        }
        if (!sqlsrv_commit($this->sqlsrv)) {
            $this->reportSqlsrvError('Azure SQL transaction could not be committed');
            throw new RuntimeException('The checkout could not be completed.');
        }
    }

    public function rollback(): void
    {
        if ($this->pdo !== null) {
            if ($this->pdoTransactionActive) {
                $this->pdo->exec('ROLLBACK');
                $this->pdoTransactionActive = false;
            }
            return;
        }
        sqlsrv_rollback($this->sqlsrv);
    }

    private function ensureSchema(): void
    {
        if ($this->pdo !== null) {
            $statements = [
                'CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NOT NULL COLLATE NOCASE UNIQUE, password_hash TEXT NOT NULL, mfa_secret TEXT NULL, mfa_enabled INTEGER NOT NULL DEFAULT 0, oauth_subject TEXT NULL, is_admin INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)',
                'CREATE UNIQUE INDEX IF NOT EXISTS ux_users_oauth_subject ON users(oauth_subject) WHERE oauth_subject IS NOT NULL',
                'CREATE TABLE IF NOT EXISTS products (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, description TEXT NOT NULL, category TEXT NOT NULL, price REAL NOT NULL, stock INTEGER NOT NULL DEFAULT 0, image TEXT NOT NULL, is_featured INTEGER NOT NULL DEFAULT 0, is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)',
                'CREATE INDEX IF NOT EXISTS ix_products_catalogue ON products(is_active, category, is_featured, id)',
                'CREATE TABLE IF NOT EXISTS orders (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, status TEXT NOT NULL, total REAL NOT NULL, delivery_fee REAL NOT NULL DEFAULT 0, payment_reference TEXT NOT NULL UNIQUE, delivery_name TEXT NOT NULL, delivery_address TEXT NOT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (user_id) REFERENCES users(id))',
                'CREATE INDEX IF NOT EXISTS ix_orders_user_created ON orders(user_id, created_at DESC, id DESC)',
                'CREATE TABLE IF NOT EXISTS order_items (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER NOT NULL, product_id INTEGER NOT NULL, product_name TEXT NOT NULL, quantity INTEGER NOT NULL, unit_price REAL NOT NULL, FOREIGN KEY (order_id) REFERENCES orders(id), FOREIGN KEY (product_id) REFERENCES products(id))',
                'CREATE TABLE IF NOT EXISTS wishlist_items (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, product_id INTEGER NOT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE (user_id, product_id), FOREIGN KEY (user_id) REFERENCES users(id), FOREIGN KEY (product_id) REFERENCES products(id))',
            ];
            foreach ($statements as $statement) {
                $this->pdo->exec($statement);
            }
            return;
        }

        $statements = [
            "IF OBJECT_ID(N'dbo.users', N'U') IS NULL CREATE TABLE dbo.users (id INT IDENTITY(1,1) NOT NULL PRIMARY KEY, name NVARCHAR(120) NOT NULL, email NVARCHAR(254) NOT NULL, password_hash NVARCHAR(255) NOT NULL, mfa_secret NVARCHAR(64) NULL, mfa_enabled BIT NOT NULL DEFAULT 0, oauth_subject NVARCHAR(160) NULL, is_admin BIT NOT NULL DEFAULT 0, created_at DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(), CONSTRAINT uq_users_email UNIQUE (email))",
            "IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = N'ux_users_oauth_subject' AND object_id = OBJECT_ID(N'dbo.users')) CREATE UNIQUE INDEX ux_users_oauth_subject ON dbo.users(oauth_subject) WHERE oauth_subject IS NOT NULL",
            "IF OBJECT_ID(N'dbo.products', N'U') IS NULL CREATE TABLE dbo.products (id INT IDENTITY(1,1) NOT NULL PRIMARY KEY, name NVARCHAR(120) NOT NULL, description NVARCHAR(1000) NOT NULL, category NVARCHAR(60) NOT NULL, price DECIMAL(10,2) NOT NULL, stock INT NOT NULL DEFAULT 0, image NVARCHAR(255) NOT NULL, is_featured BIT NOT NULL DEFAULT 0, is_active BIT NOT NULL DEFAULT 1, created_at DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME())",
            "IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = N'ix_products_catalogue' AND object_id = OBJECT_ID(N'dbo.products')) CREATE INDEX ix_products_catalogue ON dbo.products(is_active, category, is_featured, id)",
            "IF OBJECT_ID(N'dbo.orders', N'U') IS NULL CREATE TABLE dbo.orders (id BIGINT IDENTITY(1,1) NOT NULL PRIMARY KEY, user_id INT NOT NULL, status NVARCHAR(30) NOT NULL, total DECIMAL(10,2) NOT NULL, delivery_fee DECIMAL(10,2) NOT NULL DEFAULT 0, payment_reference NVARCHAR(40) NOT NULL UNIQUE, delivery_name NVARCHAR(120) NOT NULL, delivery_address NVARCHAR(300) NOT NULL, created_at DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(), updated_at DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(), CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES dbo.users(id))",
            "IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = N'ix_orders_user_created' AND object_id = OBJECT_ID(N'dbo.orders')) CREATE INDEX ix_orders_user_created ON dbo.orders(user_id, created_at DESC, id DESC)",
            "IF OBJECT_ID(N'dbo.order_items', N'U') IS NULL CREATE TABLE dbo.order_items (id BIGINT IDENTITY(1,1) NOT NULL PRIMARY KEY, order_id BIGINT NOT NULL, product_id INT NOT NULL, product_name NVARCHAR(120) NOT NULL, quantity INT NOT NULL, unit_price DECIMAL(10,2) NOT NULL, CONSTRAINT fk_items_order FOREIGN KEY (order_id) REFERENCES dbo.orders(id), CONSTRAINT fk_items_product FOREIGN KEY (product_id) REFERENCES dbo.products(id))",
            "IF OBJECT_ID(N'dbo.wishlist_items', N'U') IS NULL CREATE TABLE dbo.wishlist_items (id INT IDENTITY(1,1) NOT NULL PRIMARY KEY, user_id INT NOT NULL, product_id INT NOT NULL, created_at DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(), CONSTRAINT uq_wishlist_user_product UNIQUE (user_id, product_id), CONSTRAINT fk_wishlist_user FOREIGN KEY (user_id) REFERENCES dbo.users(id), CONSTRAINT fk_wishlist_product FOREIGN KEY (product_id) REFERENCES dbo.products(id))",
        ];
        foreach ($statements as $statement) {
            $this->execute($statement);
        }
    }

    private function seedProducts(): void
    {
        $catalogue = [
            ['Aero headphones', 'Studio-grade wireless ANC over-ear headphones with 40mm beryllium drivers, spatial audio tracking, and 45-hour battery life.', 'Audio', 189.00, 24, 'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?auto=format&fit=crop&w=900&q=85', 1],
            ['Orbit speaker', '360-degree Hi-Res smart wireless speaker with dual passive radiators, room-filling acoustic calibration, and Wi-Fi/Bluetooth 5.3.', 'Audio', 129.00, 18, 'https://images.unsplash.com/photo-1608043152269-423dbba4e7e1?auto=format&fit=crop&w=900&q=85', 0],
            ['Pulse smart watch', 'Aerospace-grade titanium smartwatch with sapphire crystal AMOLED display, dual-frequency GPS, ECG, and 7-day battery life.', 'Wearables', 219.00, 15, 'https://images.unsplash.com/photo-1523275335684-37898b6baf30?auto=format&fit=crop&w=900&q=85', 1],
            ['Halo desk light', 'Precision CNC-machined aluminium architect desk light with CRI 98+ daylight spectrum, wireless rotary dimmer, and ambient sensor.', 'Home', 89.00, 32, 'https://images.unsplash.com/photo-1507473885765-e6ed057f782c?auto=format&fit=crop&w=900&q=85', 0],
            ['Echo wireless buds', 'Adaptive hybrid ANC true wireless earbuds with 6-mic AI call clarity, lossless spatial audio, and MagSafe wireless charging case.', 'Audio', 99.00, 42, 'https://images.unsplash.com/photo-1590658268037-6bf12165a8df?auto=format&fit=crop&w=900&q=85', 0],
            ['Frame instant camera', 'Retro-modern hybrid mirrorless instant camera with f/1.8 glass lens, OLED viewfinder, raw SD capture, and instant film print.', 'Photography', 149.00, 9, 'https://images.unsplash.com/photo-1526170375885-4d8ecf77b99f?auto=format&fit=crop&w=900&q=85', 0],
            ['Cloud charging stand', '3-in-1 Qi2 15W magnetic fast wireless charging dock in weighted aluminium for phone, watch, and wireless earbuds.', 'Accessories', 59.00, 50, 'https://images.unsplash.com/photo-1586816879360-004f5b0c51e3?auto=format&fit=crop&w=900&q=85', 0],
            ['Studio keyboard', 'Gasket-mounted 75% wireless mechanical keyboard with hot-swappable tactile switches, PBT keycaps, and multi-host Bluetooth/2.4GHz.', 'Computing', 109.00, 21, 'https://images.unsplash.com/photo-1587829741301-dc798b83add3?auto=format&fit=crop&w=900&q=85', 1],
            ['NovaBook Pro 14" Laptop', 'Ultra-thin creator laptop with 14.2" 120Hz Mini-LED display, 12-core processor, 16GB unified memory, 1TB NVMe SSD, and 18-hour battery.', 'Computing', 1149.00, 11, 'https://images.unsplash.com/photo-1517336714731-489689fd1ca8?auto=format&fit=crop&w=900&q=85', 1],
            ['Apex 34" Curved OLED Monitor', '34-inch WQHD (3440x1440) 240Hz curved QD-OLED gaming and creator monitor with 0.03ms response time and 90W USB-C PD.', 'Computing', 649.00, 8, 'https://images.unsplash.com/photo-1527443224154-c4a3942d3acf?auto=format&fit=crop&w=900&q=85', 1],
            ['Vortex Pro Superlight Mouse', '54g ultra-lightweight wireless esports gaming mouse with 32,000 DPI optical sensor, optical switches, and 90-hour battery life.', 'Gaming', 84.00, 36, 'https://images.unsplash.com/photo-1615663245857-ac93bb7c39e7?auto=format&fit=crop&w=900&q=85', 0],
            ['DualSense Edge Pro Controller', 'Pro wireless gaming controller with hall-effect thumbsticks, remappable alloy back paddles, adjustable trigger stops, and carrying case.', 'Gaming', 169.00, 19, 'https://images.unsplash.com/photo-1600080972464-8e5f35f63d08?auto=format&fit=crop&w=900&q=85', 1],
            ['SkyVision Mini 4K Pro Drone', 'Sub-249g foldable camera drone with 1/1.3" CMOS 4K/60fps HDR sensor, 3-axis mechanical gimbal, omnidirectional sensing, and 38-min flight.', 'Photography', 429.00, 7, 'https://images.unsplash.com/photo-1507582020474-9a35b7d455d9?auto=format&fit=crop&w=900&q=85', 1],
            ['HyperDrive 2TB NVMe SSD', 'Pocket-sized IP65 water- and drop-resistant USB 3.2 Gen 2x2 portable NVMe SSD delivering up to 2,000 MB/s read and write speeds.', 'Accessories', 139.00, 29, 'https://images.unsplash.com/photo-1597872200969-2b65d56bd16b?auto=format&fit=crop&w=900&q=85', 0],
            ['StreamCast XLR Studio Mic', 'Broadcast-grade dynamic USB-C and XLR studio microphone with onboard DSP noise suppression, tap-to-mute halo, and metal boom mount.', 'Audio', 159.00, 14, 'https://images.unsplash.com/photo-1590602847861-f357a9332bbc?auto=format&fit=crop&w=900&q=85', 0],
            ['VisionVR Mixed Reality Headset', 'Standalone 4K+ pancake-optics wireless mixed reality headset with full-colour passthrough, spatial audio, and precision hand tracking.', 'Gaming', 479.00, 12, 'https://images.unsplash.com/photo-1622979135225-d2ba269cf1ac?auto=format&fit=crop&w=900&q=85', 1],
        ];

        $existingProduct = $this->isSqlServer()
            ? $this->one('SELECT TOP 1 id FROM products')
            : $this->one('SELECT id FROM products LIMIT 1');

        if ($existingProduct === null) {
            $this->begin();
            $checkAgain = $this->isSqlServer()
                ? $this->one('SELECT TOP 1 id FROM products WITH (UPDLOCK, HOLDLOCK)')
                : $this->one('SELECT id FROM products LIMIT 1');
            if ($checkAgain === null) {
                foreach ($catalogue as $product) {
                    $this->insert('products', [
                        'name' => $product[0],
                        'description' => $product[1],
                        'category' => $product[2],
                        'price' => $product[3],
                        'stock' => $product[4],
                        'image' => $product[5],
                        'is_featured' => $product[6],
                    ]);
                }
            }
            $this->commit();
            $_SESSION['catalogue_upgraded_v2'] = true;
            return;
        }

        if (($_SESSION['catalogue_upgraded_v2'] ?? false) === true) {
            return;
        }

        try {
            foreach ($catalogue as $product) {
                $existing = $this->one('SELECT id, image FROM products WHERE name = ?', [$product[0]]);
                if ($existing === null) {
                    $this->insert('products', [
                        'name' => $product[0],
                        'description' => $product[1],
                        'category' => $product[2],
                        'price' => $product[3],
                        'stock' => $product[4],
                        'image' => $product[5],
                        'is_featured' => $product[6],
                    ]);
                } elseif (str_starts_with((string) $existing['image'], 'assets/hero-')) {
                    $this->run(
                        'UPDATE products SET image = ?, description = ?, category = ? WHERE id = ?',
                        [$product[5], $product[1], $product[2], (int) $existing['id']]
                    );
                }
            }
            $_SESSION['catalogue_upgraded_v2'] = true;
        } catch (Throwable $exception) {
            error_log('CloudCart non-destructive catalogue upgrade skipped: ' . $exception->getMessage());
        }
    }
}

function db(): ShopDatabase
{
    static $database;
    if (!$database instanceof ShopDatabase) {
        $database = new ShopDatabase();
    }
    return $database;
}
