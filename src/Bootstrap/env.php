<?php
declare(strict_types=1);

/**
 * Reads a trimmed environment variable with a fallback default.
 */
function env_value(string $name, string $fallback = ''): string
{
    $value = getenv($name);
    return $value === false ? $fallback : trim($value);
}

/**
 * Determines whether the current request arrived over HTTPS (directly or via proxy).
 */
function is_https_request(): bool
{
    return (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
    );
}

set_exception_handler(static function (Throwable $exception): void {
    error_log('CloudCart unhandled exception: ' . $exception->getMessage() . ' in ' . $exception->getFile() . ':' . $exception->getLine());
    if (!headers_sent()) {
        http_response_code(200);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
    }
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>CloudCart</title><link rel="stylesheet" href="assets/css/styles.css"></head><body class="store-page"><main id="main-content" style="max-width:42rem;margin:6rem auto;padding:2rem;text-align:center;"><h1>We’ll be right back.</h1><p>CloudCart is refreshing its store connection. Please try again in a moment.</p><p><a class="button button-dark" href="home.php">Reload store</a></p></main></body></html>';
});
