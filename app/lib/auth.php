<?php
/**
 * 密码存储
 * ------------------------------------------------------------------
 * 3.0.0 起使用 PHP 的 password_hash()（bcrypt）存储，不再存明文。
 * 旧站点的明文密码仍可登录，登录成功时会自动升级为哈希。
 */

/** 生成哈希 */
function pw_hash(string $plain): string
{
    return password_hash($plain, PASSWORD_DEFAULT);
}

/**
 * 校验密码，兼容旧版明文存储。
 *
 * @return array{0: bool, 1: bool} [是否通过, 是否需要重新哈希]
 */
function pw_check(string $plain, string $stored): array
{
    if ($stored === '') {
        return [false, false];
    }
    if (preg_match('/^\$(2[aby]|argon2)/', $stored)) {
        $ok = password_verify($plain, $stored);
        return [$ok, $ok && password_needs_rehash($stored, PASSWORD_DEFAULT)];
    }
    // 3.0.0 之前的明文密码
    return [hash_equals($stored, $plain), true];
}

/** 把某个用户的密码写回为哈希 */
function pw_upgrade(mysqli $conn, string $username, string $plain): void
{
    ensure_schema($conn);
    $hash = pw_hash($plain);
    $stmt = $conn->prepare('UPDATE users SET password = ? WHERE username = ?');
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('ss', $hash, $username);
    $stmt->execute();
    $stmt->close();
}

/** 生成随机初始密码（后台重置密码用） */
function random_password(int $length = 12): string
{
    $alphabet = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $max = strlen($alphabet) - 1;
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $alphabet[random_int(0, $max)];
    }
    return $out;
}
