<?php
declare(strict_types=1);

function password_hash_secure(string $password): string
{
    $algorithm = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    $hash = password_hash($password, $algorithm);
    if ($hash === false) {
        throw new RuntimeException('The account password could not be secured.');
    }
    return $hash;
}

function current_user(): ?array
{
    $userId = $_SESSION['user_id'] ?? null;
    if (!is_int($userId) && !ctype_digit((string) $userId)) {
        return null;
    }
    $user = db()->one('SELECT id, name, email, mfa_enabled, is_admin FROM users WHERE id = ?', [(int) $userId]);
    if ($user === null) {
        unset($_SESSION['user_id'], $_SESSION['mfa_verified']);
        return null;
    }
    $adminEmail = strtolower(env_value('ADMIN_EMAIL'));
    if ($adminEmail !== '' && strtolower((string) $user['email']) === $adminEmail && !(bool) $user['is_admin']) {
        db()->run('UPDATE users SET is_admin = 1 WHERE id = ?', [(int) $user['id']]);
        $user['is_admin'] = 1;
    }
    $user['is_admin'] = (bool) $user['is_admin'];
    $user['mfa_enabled'] = (bool) $user['mfa_enabled'];
    $user['mfa_verified'] = !$user['mfa_enabled'] || ($_SESSION['mfa_verified'] ?? false) === true;
    return $user;
}

function require_user(): array
{
    $user = current_user();
    if ($user === null) {
        set_flash('info', 'Sign in to continue to your account.');
        redirect('login.php');
    }
    if (!$user['mfa_verified']) {
        unset($_SESSION['user_id']);
        set_flash('error', 'Complete multi-factor verification before continuing.');
        redirect('login.php');
    }
    return $user;
}

function require_admin(): array
{
    $user = require_user();
    if (!$user['is_admin']) {
        http_response_code(403);
        exit('This page is available to store administrators only.');
    }
    return $user;
}
