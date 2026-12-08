<?php
/**
 * 表结构维护
 * 用在「代码升级了但数据库还是旧结构」的场景，保证老站点升级到 3.0.0 后能直接跑。
 */

/** 幂等：建缺失的表、把 password 字段放宽到能容纳哈希 */
function ensure_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $conn->query(
            "CREATE TABLE IF NOT EXISTS site_settings (
                skey   VARCHAR(64) NOT NULL PRIMARY KEY,
                svalue MEDIUMTEXT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    } catch (Throwable $e) {
        // 没有建表权限时忽略，读写会回落到默认值
    }

    try {
        $conn->query(
            "CREATE TABLE IF NOT EXISTS announcements (
                id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                title VARCHAR(200) NOT NULL,
                content MEDIUMTEXT,
                video_url VARCHAR(500) DEFAULT NULL,
                video_type VARCHAR(20) DEFAULT NULL,
                image_url VARCHAR(500) DEFAULT NULL,
                allow_html TINYINT(1) NOT NULL DEFAULT 0,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $conn->query(
            "CREATE TABLE IF NOT EXISTS user_bindings (
                id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT(11) UNSIGNED NOT NULL,
                social_uid VARCHAR(255) NOT NULL,
                oauth_type VARCHAR(20) NOT NULL,
                access_token VARCHAR(500) DEFAULT NULL,
                nickname VARCHAR(100) DEFAULT NULL,
                avatar VARCHAR(500) DEFAULT NULL,
                create_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_user_type (user_id, oauth_type),
                KEY idx_social (social_uid, oauth_type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    } catch (Throwable $e) {
        // 同上：缺表时静默失败，由页面自身提示
    }

    // 用户邮箱（自助找回密码用）
    try {
        $col = $conn->query("SHOW COLUMNS FROM email_codes LIKE 'attempts'");
        if ($col && $col->num_rows === 0) {
            $conn->query("ALTER TABLE email_codes ADD COLUMN attempts INT(11) NOT NULL DEFAULT 0");
        }
    } catch (Throwable $e) {
        // 忽略
    }

    try {
        $col = $conn->query("SHOW COLUMNS FROM users LIKE 'email'");
        $hasEmail = $col && $col->num_rows > 0;
        if (!$hasEmail) {
            $conn->query("ALTER TABLE users ADD COLUMN email VARCHAR(190) NULL AFTER username");
            $conn->query("ALTER TABLE users ADD UNIQUE KEY uniq_email (email)");
        }
    } catch (Throwable $e) {
        // 无权限时忽略
    }

    try {
        $conn->query(
            "CREATE TABLE IF NOT EXISTS login_attempts (
                id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(50) NOT NULL,
                ip VARCHAR(45) NOT NULL,
                success TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_user (username, created_at),
                KEY idx_ip (ip, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    } catch (Throwable $e) {
        // 同上
    }

    try {
        $conn->query(
            "CREATE TABLE IF NOT EXISTS chat_messages (
                id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(50) NOT NULL,
                content TEXT NOT NULL,
                is_admin TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    } catch (Throwable $e) {
        // 同上
    }

    try {
        $conn->query(
            "CREATE TABLE IF NOT EXISTS email_codes (
                id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                email VARCHAR(190) NOT NULL,
                code_hash CHAR(64) NOT NULL,
                purpose VARCHAR(20) NOT NULL DEFAULT 'register',
                expires_at DATETIME NOT NULL,
                used_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_email (email, purpose)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    } catch (Throwable $e) {
        // 同上
    }

    try {
        $conn->query(
            "CREATE TABLE IF NOT EXISTS password_resets (
                id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT(11) UNSIGNED NOT NULL,
                token_hash CHAR(64) NOT NULL,
                expires_at DATETIME NOT NULL,
                used_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_token (token_hash),
                KEY idx_user (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    } catch (Throwable $e) {
        // 同上
    }

    try {
        $col = $conn->query("SHOW COLUMNS FROM users LIKE 'password'");
        if ($col && ($row = $col->fetch_assoc())) {
            $type = strtolower((string) ($row['Type'] ?? ''));
            if (preg_match('/varchar\((\d+)\)/', $type, $m) && (int) $m[1] < 255) {
                $conn->query('ALTER TABLE users MODIFY password VARCHAR(255) NOT NULL');
            }
        }
    } catch (Throwable $e) {
        // 旧库无权限时保持原样，登录仍按明文兼容处理
    }
}

/** 取一个可用的数据库连接；连接已关闭时按 sql.php 的常量重建 */
function db(): ?mysqli
{
    global $conn, $servername, $username_db, $password_db, $dbname;

    if ($conn instanceof mysqli) {
        try {
            if (@$conn->ping()) {
                return $conn;
            }
        } catch (Throwable $e) {
            // 连接已关闭，走下面的重建分支
        }
    }

    if (!isset($servername, $username_db, $dbname)) {
        return null;
    }

    $conn = @new mysqli($servername, $username_db, (string) $password_db, $dbname);
    if ($conn->connect_error) {
        $conn = null;
        return null;
    }
    $conn->set_charset('utf8mb4');
    return $conn;
}
