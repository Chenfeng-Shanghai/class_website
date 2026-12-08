<?php
require_once __DIR__ . '/../app/bootstrap.php';

// 已安装则直接回首页
if (file_exists(SQL_CONFIG)) {
    $existing = @include SQL_CONFIG;
    if (isset($conn) && !$conn->connect_error) {
        $conn->close();
        redirect('index.php');
    }
}

$error = '';
$done  = false;

/* ---------- 环境自检 ---------- */
$checks = [
    'PHP 版本 ≥ 7.4'        => version_compare(PHP_VERSION, '7.4.0', '>='),
    'mysqli 扩展'           => extension_loaded('mysqli'),
    'app/config 可写'       => is_writable(APP_CONFIG),
    'public/uploads 可写'   => is_writable(APP_UPLOADS),
    'data 目录可写'         => is_writable(APP_DATA),
];
$ready = !in_array(false, $checks, true);

// 仅作提示，不阻止安装
$optional = [
    'gd 扩展（生成缩略图时才需要）' => extension_loaded('gd'),
];

if (is_post() && $ready) {
    csrf_verify();
    $servername  = post('servername', 'localhost');
    $username_db = post('username_db');
    $password_db = (string) ($_POST['password_db'] ?? '');
    $dbname      = post('dbname');

    $mysqli = @new mysqli($servername, $username_db, $password_db, $dbname);
    if ($mysqli->connect_error) {
        $error = '数据库连接失败：' . $mysqli->connect_error;
    } else {
        $mysqli->set_charset('utf8mb4');

        $schema = [
            "CREATE TABLE IF NOT EXISTS users (
                id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(50) NOT NULL,
                email VARCHAR(190) NULL,
                password VARCHAR(255) NOT NULL,
                is_banned TINYINT(1) NOT NULL DEFAULT 0,
                can_upload TINYINT(1) NOT NULL DEFAULT 1,
                is_admin TINYINT(1) NOT NULL DEFAULT 0,
                UNIQUE KEY uniq_username (username),
                UNIQUE KEY uniq_email (email)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS chat_messages (
                id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(50) NOT NULL,
                content TEXT NOT NULL,
                is_admin TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS login_attempts (
                id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(50) NOT NULL,
                ip VARCHAR(45) NOT NULL,
                success TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_user (username, created_at),
                KEY idx_ip (ip, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS email_codes (
                id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                email VARCHAR(190) NOT NULL,
                code_hash CHAR(64) NOT NULL,
                purpose VARCHAR(20) NOT NULL DEFAULT 'register',
                expires_at DATETIME NOT NULL,
                used_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_email (email, purpose)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS password_resets (
                id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT(11) UNSIGNED NOT NULL,
                token_hash CHAR(64) NOT NULL,
                expires_at DATETIME NOT NULL,
                used_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_token (token_hash),
                KEY idx_user (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS photos (
                id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                photo_path VARCHAR(255) NOT NULL,
                uploader VARCHAR(50) NOT NULL,
                caption TEXT,
                upload_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS quotes (
                id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                quote TEXT NOT NULL,
                author VARCHAR(50) NOT NULL,
                add_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS big_events (
                id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                event_description TEXT NOT NULL,
                event_date DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS music (
                id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                music_path VARCHAR(255) NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS site_settings (
                skey   VARCHAR(64) NOT NULL PRIMARY KEY,
                svalue MEDIUMTEXT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        ];

        $failed = '';
        foreach ($schema as $ddl) {
            if (!$mysqli->query($ddl)) {
                $failed = $mysqli->error;
                break;
            }
        }

        if ($failed !== '') {
            $error = '建表失败：' . $failed;
        } else {
            // 写入数据库配置（用 var_export 防止引号注入）
            if (!is_dir(APP_CONFIG)) {
                mkdir(APP_CONFIG, 0755, true);
            }
            $sql = "<?php\n"
                . '$servername  = ' . var_export($servername, true) . ";\n"
                . '$username_db = ' . var_export($username_db, true) . ";\n"
                . '$password_db = ' . var_export($password_db, true) . ";\n"
                . '$dbname      = ' . var_export($dbname, true) . ";\n\n"
                . "\$conn = new mysqli(\$servername, \$username_db, \$password_db, \$dbname);\n"
                . "if (\$conn->connect_error) {\n"
                . "    die('数据库连接失败: ' . \$conn->connect_error);\n"
                . "}\n"
                . "\$conn->set_charset('utf8mb4');\n";
            file_put_contents(SQL_CONFIG, $sql);
            @chmod(SQL_CONFIG, 0644);

            // 创建管理员（密码使用哈希）
            $adminUser = 'admin';
            $adminPass = '123456';
            $hash = pw_hash($adminPass);
            $stmt = $mysqli->prepare('INSERT INTO users (username, password, is_admin) VALUES (?, ?, 1)');
            $stmt->bind_param('ss', $adminUser, $hash);
            $stmt->execute();
            $stmt->close();

            // 初始化站点名称
            $defaultName = '班级网';
            $seed = $mysqli->prepare('INSERT INTO site_settings (skey, svalue) VALUES (?, ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)');
            $key = 'site_name';
            $seed->bind_param('ss', $key, $defaultName);
            $seed->execute();
            $seed->close();

            $mysqli->close();
            $done = true;
        }
    }
}
?>
<?php page_open('安装向导'); ?>
<div class="auth-card auth-card-wide">
    <p class="eyebrow">安装向导</p>
    <h1>班级网 <?= e(APP_VERSION) ?></h1>
    <p class="auth-sub">填写数据库信息后会自动建表并创建管理员账号。</p>

    <?php if ($done): ?>
        <div class="alert alert-success">
            安装完成！管理员账号 <strong>admin</strong>，初始密码 <strong>123456</strong>。
            请立即登录后台修改密码，并删除 <code>public/install.php</code>。
        </div>
        <a class="btn btn-primary btn-block" href="index.php">进入站点</a>
    <?php else: ?>
        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif ?>

        <ul class="check-list">
            <?php foreach ($checks as $label => $ok): ?>
                <li class="<?= $ok ? 'is-ok' : 'is-bad' ?>">
                    <span class="check-mark"><?= $ok ? '✓' : '✕' ?></span><?= e($label) ?>
                </li>
            <?php endforeach ?>
            <?php foreach ($optional as $label => $ok): ?>
                <li class="is-ok">
                    <span class="check-mark">·</span><?= e($label) ?>（<?= $ok ? '已安装' : '未安装，不影响使用' ?>）
                </li>
            <?php endforeach ?>
        </ul>

        <form method="post" class="form">
            <?= csrf_field() ?>
            <label class="field">
                <span>数据库地址</span>
                <input type="text" name="servername" value="localhost" required>
            </label>
            <label class="field">
                <span>数据库用户名</span>
                <input type="text" name="username_db" required>
            </label>
            <label class="field">
                <span>数据库密码</span>
                <input type="password" name="password_db">
            </label>
            <label class="field">
                <span>数据库名称</span>
                <input type="text" name="dbname" required>
            </label>
            <button type="submit" class="btn btn-primary btn-block" <?= $ready ? '' : 'disabled' ?>>
                <?= $ready ? '开始安装' : '请先解决上方未通过的检查项' ?>
            </button>
        </form>
    <?php endif ?>
</div>
<?php page_close(); ?>
