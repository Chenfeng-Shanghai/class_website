<?php
require_once __DIR__ . '/../app/bootstrap.php';
if (file_exists(SQL_CONFIG)) {
    require SQL_CONFIG;
    ensure_schema($conn);
}

$contact      = setting('contact');
$mailReady    = smtp_ready();
$resetEnabled = setting('reset_enabled', '1') === '1' && $mailReady;

$sent  = false;
$error = '';

if (is_post()) {
    csrf_verify();
    $email = post('email');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = '请输入有效的邮箱地址。';
    } elseif (!$resetEnabled) {
        $error = '本站未开启邮箱自助找回，请联系管理员。';
    } else {
        $ttlMinutes = max(5, (int) setting('reset_ttl', '30'));

        // 查用户（被封禁的账号不给重置）
        $user = null;
        $stmt = $conn->prepare('SELECT id, username, is_banned FROM users WHERE email = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }

        if ($user && (int) $user['is_banned'] === 0) {
            // 60 秒内只允许发一次，避免被刷
            $recent = null;
            $q = $conn->prepare('SELECT id FROM password_resets WHERE user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 60 SECOND) LIMIT 1');
            if ($q) {
                $q->bind_param('i', $user['id']);
                $q->execute();
                $recent = $q->get_result()->fetch_assoc();
                $q->close();
            }

            if (!$recent) {
                $token = bin2hex(random_bytes(32));
                $hash  = hash('sha256', $token);
                $expires = date('Y-m-d H:i:s', time() + $ttlMinutes * 60);

                $ins = $conn->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, ?)');
                $ins->bind_param('iss', $user['id'], $hash, $expires);
                $ins->execute();
                $ins->close();

                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $dir    = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');

                // 只用站点自身配置的域名，绝不用 Host 头（防 Host 注入）
                $host = (string) ($_SERVER['SERVER_NAME'] ?? '');
                if ($host === '' || filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
                    $host = 'localhost';
                }
                $link = $scheme . '://' . $host . $dir . '/reset_password.php?token=' . $token;

                $body = '<p>你好，<strong>' . e($user['username']) . '</strong>：</p>'
                    . '<p>我们收到了重置密码的请求。点击下面的按钮设置新密码，链接 ' . $ttlMinutes . ' 分钟内有效。</p>'
                    . '<p style="margin:24px 0"><a href="' . e($link) . '" '
                    . 'style="background:#5b5bd6;color:#fff;padding:12px 22px;border-radius:10px;text-decoration:none">设置新密码</a></p>'
                    . '<p style="color:#8b93a7;font-size:13px">如果按钮无法点击，请把下面的地址复制到浏览器打开：<br>' . e($link) . '</p>'
                    . '<p style="color:#8b93a7;font-size:13px">不是你本人操作？忽略这封邮件即可，密码不会改变。</p>';

                try {
                    smtp_send($email, '重置 ' . setting('site_name', '班级网') . ' 的登录密码', mail_html('重置密码', $body));
                    $sent = true;
                } catch (Throwable $e) {
                    $error = '邮件发送失败，请稍后重试或联系管理员。';
                }
            } else {
                $sent = true; // 已发过，按成功处理，避免暴露
            }
        } else {
            $sent = true; // 邮箱不存在也按成功处理，避免探测账号
        }
    }
}
?>
<?php page_open('找回密码', 'page-center'); ?>
<div class="auth-card">
    <p class="eyebrow"><?= e(setting('site_name', '班级网')) ?></p>
    <h1>找回密码</h1>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif ?>

    <?php if ($sent): ?>
        <div class="alert alert-success">
            如果该邮箱对应本站账号，重置链接已发送，请查收邮件（也看一眼垃圾箱）。
        </div>
        <p class="hint">链接 <?= (int) setting('reset_ttl', '30') ?> 分钟内有效，过期请重新申请。</p>
        <a class="btn btn-block" href="login.php">返回登录</a>
    <?php elseif ($resetEnabled): ?>
        <p class="auth-sub">输入账号绑定的邮箱，我们会发送一封重置链接。</p>
        <form method="post" class="form">
            <?= csrf_field() ?>
            <label class="field">
                <span>邮箱地址</span>
                <input type="email" name="email" autocomplete="email" required autofocus>
            </label>
            <button type="submit" class="btn btn-primary btn-block">发送重置链接</button>
        </form>
        <p class="auth-foot"><a href="login.php">返回登录</a></p>
    <?php else: ?>
        <p class="auth-sub">
            <?= $mailReady ? '本站未开启邮箱自助找回。' : '本站尚未配置邮件服务。' ?>
            请联系管理员重置密码。
        </p>
        <?php if ($contact !== ''): ?>
            <div class="contact-box">
                <span>管理员联系方式</span>
                <strong><?= e($contact) ?></strong>
            </div>
        <?php else: ?>
            <p class="hint">管理员还没有在后台填写联系方式。</p>
        <?php endif ?>
        <a class="btn btn-block" href="login.php">返回登录</a>
    <?php endif ?>
</div>
<?php page_close(); ?>
