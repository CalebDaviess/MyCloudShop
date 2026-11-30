<?php
declare(strict_types=1);

function totp_secret(): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $binary = random_bytes(20);
    $bits = '';
    foreach (str_split($binary) as $byte) {
        $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
    }
    $secret = '';
    foreach (str_split($bits, 5) as $chunk) {
        if (strlen($chunk) === 5) {
            $secret .= $alphabet[bindec($chunk)];
        }
    }
    return $secret;
}

function totp_code(string $secret, ?int $timestamp = null): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $secret = strtoupper(rtrim($secret, '='));
    $bits = '';
    foreach (str_split($secret) as $character) {
        $index = strpos($alphabet, $character);
        if ($index === false) {
            return '';
        }
        $bits .= str_pad(decbin($index), 5, '0', STR_PAD_LEFT);
    }
    $binary = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $binary .= chr(bindec($byte));
        }
    }
    $counter = (int) floor(($timestamp ?? time()) / 30);
    $counterBytes = pack('N2', ($counter >> 32) & 0xFFFFFFFF, $counter & 0xFFFFFFFF);
    $hash = hash_hmac('sha1', $counterBytes, $binary, true);
    $offset = ord($hash[19]) & 0x0F;
    $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;
    return str_pad((string) ($number % 1000000), 6, '0', STR_PAD_LEFT);
}

function verify_totp(string $secret, string $code): bool
{
    if (!preg_match('/^\d{6}$/', $code)) {
        return false;
    }
    foreach ([-30, 0, 30] as $drift) {
        if (hash_equals(totp_code($secret, time() + $drift), $code)) {
            return true;
        }
    }
    return false;
}

function base32_label(string $value): string
{
    return rawurlencode($value);
}
