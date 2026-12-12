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

/* ---------- 登录限速 ---------- */

/** 客户端 IP（取不到就记 0.0.0.0） */
function client_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

/**
 * 是否因失败次数过多被暂时封锁
 * 规则：同一账号或同一 IP，10 分钟内失败 ≥ 5 次即封锁。
 */
function login_throttle_blocked(string $username): bool
{
    $db = db();
    if (!$db) {
        return false;
    }
    $ip  = client_ip();
    $stmt = $db->prepare(
        'SELECT COUNT(*) AS c FROM login_attempts
         WHERE success = 0 AND created_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)
           AND (username = ? OR ip = ?)'
    );
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('ss', $username, $ip);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int) ($row['c'] ?? 0) >= 5;
}

/** 记录一次登录尝试 */
function login_record_attempt(string $username, bool $success): void
{
    $db = db();
    if (!$db) {
        return;
    }
    $ip   = client_ip();
    $flag = $success ? 1 : 0;
    $stmt = $db->prepare('INSERT INTO login_attempts (username, ip, success) VALUES (?, ?, ?)');
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('ssi', $username, $ip, $flag);
    $stmt->execute();
    $stmt->close();

    // 成功登录后清空该账号的失败记录
    if ($success) {
        $del = $db->prepare('DELETE FROM login_attempts WHERE username = ? AND success = 0');
        if ($del) {
            $del->bind_param('s', $username);
            $del->execute();
            $del->close();
        }
    }
}

/* ---------- 受保护账号（演示站专用） ---------- */

/**
 * 读取站点级的受保护账号列表
 * 配置文件不在仓库里，只在需要锁定的站点上创建：
 *   app/config/protected_users.php  →  <?php return ['demo'];
 */
function protected_users(): array
{
    $file = APP_CONFIG . '/protected_users.php';
    if (!is_file($file)) {
        return [];
    }
    $list = @include $file;
    if (!is_array($list)) {
        return [];
    }
    return array_values(array_filter(array_map('strval', $list), static fn($v) => $v !== ''));
}

/** 该账号的密码是否被锁定（演示站用） */
function is_password_locked(string $username): bool
{
    return in_array($username, protected_users(), true);
}

/* ---------- 移动端判断（第三方登录跳转用） ---------- */

/** 是否移动端浏览器 */
function oauth_is_mobile(): bool
{
    $ua = strtolower((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if ($ua === '') {
        return false;
    }
    $keys = ['iphone', 'ipod', 'ipad', 'android', 'mobile', 'harmonyos', 'micromessenger', 'alipayclient', 'weibo'];
    foreach ($keys as $k) {
        if (strpos($ua, $k) !== false) {
            return true;
        }
    }
    return false;
}

/** 给 OAuth 地址补上 display=mobile（QQ / 百度 用这个参数切到 App 授权） */
function oauth_with_mobile_display(string $url): string
{
    if ($url === '') {
        return $url;
    }
    if (preg_match('/[?&]display=[a-z]+/i', $url)) {
        return preg_replace('/([?&])display=[a-z]+/i', '$1display=mobile', $url);
    }
    return $url . (strpos($url, '?') === false ? '?' : '&') . 'display=mobile';
}
