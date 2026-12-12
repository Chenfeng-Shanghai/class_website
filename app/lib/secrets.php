<?php
/**
 * 敏感配置加密存储
 * ------------------------------------------------------------------
 * SMTP 密码、聚合登录 APPKEY 属于凭据，不应该和普通配置一样明文落库。
 * 这里用 AES-256-GCM 加密，密钥放在 app/config/secret.key（web 根之外，0600）。
 *
 * 兼容性：老数据仍是明文，读出来原样返回；下次保存时自动转成密文。
 * 没装 openssl 或密钥文件不可写时自动降级为明文，不阻断使用。
 */

const SECRET_PREFIX = 'enc:v1:';

/** 敏感的设置项 */
function secret_keys(): array
{
    return ['smtp_pass', 'oauth_appkey', 'turnstile_secret'];
}

/** 取得密钥（不存在则生成） */
function secret_key(): ?string
{
    static $key = null;
    if ($key !== null) {
        return $key === '' ? null : $key;
    }

    $file = APP_CONFIG . '/secret.key';

    if (is_file($file)) {
        $raw = trim((string) @file_get_contents($file));
        if (preg_match('/^[a-f0-9]{64}$/', $raw)) {
            $key = $raw;
            return $key;
        }
    }

    // 生成新密钥
    try {
        $raw = bin2hex(random_bytes(32));
    } catch (Throwable $e) {
        $key = '';
        return null;
    }

    if (!is_dir(APP_CONFIG)) {
        @mkdir(APP_CONFIG, 0755, true);
    }
    if (@file_put_contents($file, $raw . "\n") === false) {
        $key = '';
        return null;
    }
    @chmod($file, 0600);

    $key = $raw;
    return $key;
}

/** 是否已加密 */
function secret_is_encrypted(?string $value): bool
{
    return is_string($value) && strncmp($value, SECRET_PREFIX, strlen(SECRET_PREFIX)) === 0;
}

/** 加密；失败或环境不支持时原样返回 */
function secret_encrypt(?string $plain): string
{
    $plain = (string) $plain;
    if ($plain === '' || !function_exists('openssl_encrypt')) {
        return $plain;
    }
    $key = secret_key();
    if ($key === null) {
        return $plain;
    }

    $iv  = random_bytes(12);
    $tag = '';
    $cipher = @openssl_encrypt($plain, 'aes-256-gcm', hex2bin($key), OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) {
        return $plain;
    }
    return SECRET_PREFIX . base64_encode($iv . $tag . $cipher);
}

/** 解密；明文或解密失败时原样返回 */
function secret_decrypt(?string $value): string
{
    $value = (string) $value;
    if (!secret_is_encrypted($value)) {
        return $value;
    }
    if (!function_exists('openssl_decrypt')) {
        return '';
    }
    $key = secret_key();
    if ($key === null) {
        return '';
    }

    $raw = base64_decode(substr($value, strlen(SECRET_PREFIX)), true);
    if ($raw === false || strlen($raw) < 28) {
        return '';
    }
    $iv     = substr($raw, 0, 12);
    $tag    = substr($raw, 12, 16);
    $cipher = substr($raw, 28);

    $plain = @openssl_decrypt($cipher, 'aes-256-gcm', hex2bin($key), OPENSSL_RAW_DATA, $iv, $tag);
    return $plain === false ? '' : $plain;
}
