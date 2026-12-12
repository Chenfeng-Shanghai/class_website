<?php
require_once __DIR__ . '/../../app/bootstrap.php';
if (!file_exists(SQL_CONFIG)) {
    header('Location: ../install.php');
    exit;
}
require SQL_CONFIG;
ensure_schema($conn);
if (session_status() === PHP_SESSION_NONE) {
    session_boot();
}

if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    redirect('index.php');
}

$error = '';

if (is_post()) {
    csrf_verify();

    $adminUsername = post('username');
    $adminPassword = (string) ($_POST['password'] ?? '');

    if (login_throttle_blocked($adminUsername)) {
        $error = '失败次数过多，请 10 分钟后再试。';
    } elseif (!turnstile_verify_post()) {
        $error = '人机验证未通过，请重试。';
    } else {
        $stmt = $conn->prepare('SELECT id, username, password FROM users WHERE username = ? AND is_admin = 1 LIMIT 1');
        $stmt->bind_param('s', $adminUsername);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($row) {
            [$ok, $needsRehash] = pw_check($adminPassword, (string) $row['password']);
            login_record_attempt($adminUsername, $ok);
            if ($ok) {
                if ($needsRehash) {
                    pw_upgrade($conn, (string) $row['username'], $adminPassword);
                }
                session_regenerate_id(true);
                $_SESSION['admin_logged_in'] = true;
                $_SESSION['admin_username'] = (string) $row['username'];
                $_SESSION['admin_id'] = (int) $row['id'];
                redirect('index.php');
            }
        } else {
            login_record_attempt($adminUsername, false);
        }
        $error = '用户名或密码不正确。';
    }
}
?>
<?php page_open('后台登录', 'page-center', '../assets/'); ?>
<div class="auth-card auth-card-admin">
    <p class="eyebrow">管理后台</p>
    <h1>登录</h1>
    <p class="auth-sub"><?= e(setting('site_name', '班级网')) ?> · v<?= e(APP_VERSION) ?></p>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif ?>

    <form method="post" class="form">
        <?= csrf_field() ?>
        <label class="field">
            <span>管理员账号</span>
            <input type="text" name="username" autocomplete="username" required autofocus>
        </label>
        <label class="field">
            <span>密码</span>
            <input type="password" name="password" autocomplete="current-password" required>
        </label>
        <?= turnstile_widget() ?>
        <button type="submit" class="btn btn-primary btn-block">进入后台</button>
    </form>

    <p class="auth-foot"><a href="../index.php">← 返回站点首页</a></p>
</div>
<?php page_close(); ?>
