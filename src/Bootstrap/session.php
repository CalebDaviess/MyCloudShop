<?php
declare(strict_types=1);

$isHttps = is_https_request();
$redisConfigured = false;
$redisHost = env_value('REDIS_HOST');

if ($redisHost !== '') {
    $redisPort = filter_var(env_value('REDIS_PORT', '6380'), FILTER_VALIDATE_INT);
    if (!extension_loaded('redis')) {
        error_log('CloudCart Redis session skipped: the PHP Redis extension is not loaded.');
    } elseif ($redisPort === false || $redisPort < 1 || $redisPort > 65535) {
        error_log('CloudCart Redis session skipped: REDIS_PORT must be a valid port number.');
    } else {
        $redisScheme = filter_var(env_value('REDIS_TLS', '1'), FILTER_VALIDATE_BOOLEAN) ? 'tls' : 'tcp';
        $redisOptions = ['database=0', 'prefix=cloudcart:'];
        $redisPassword = env_value('REDIS_PASSWORD');
        if ($redisPassword !== '') {
            $redisOptions[] = 'auth=' . rawurlencode($redisPassword);
        }
        $handlerChanged = @ini_set('session.save_handler', 'redis');
        $pathChanged = @ini_set('session.save_path', $redisScheme . '://' . $redisHost . ':' . $redisPort . '?' . implode('&', $redisOptions));
        @ini_set('session.gc_maxlifetime', '7200');
        $redisConfigured = $handlerChanged !== false && $pathChanged !== false;
    }
}

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);

if (session_status() !== PHP_SESSION_ACTIVE) {
    if (!$redisConfigured) {
        $currentSavePath = session_save_path();
        if ($currentSavePath === '' || !is_dir($currentSavePath) || !is_writable($currentSavePath)) {
            $fallbackSessionDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cloudcart_sessions';
            if (!is_dir($fallbackSessionDir)) {
                @mkdir($fallbackSessionDir, 0770, true);
            }
            if (is_dir($fallbackSessionDir) && is_writable($fallbackSessionDir)) {
                @session_save_path($fallbackSessionDir);
            } else {
                @session_save_path(sys_get_temp_dir());
            }
        }
    }
    if (!@session_start()) {
        @ini_set('session.save_handler', 'files');
        @session_save_path(sys_get_temp_dir());
        @session_start();
    }
}
