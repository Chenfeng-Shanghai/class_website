<?php
require_once __DIR__ . '/../app/bootstrap.php';
if (!file_exists(SQL_CONFIG)) {
    header('Location: install.php');
    exit;
}
require SQL_CONFIG;
ensure_schema($conn);
if (session_status() === PHP_SESSION_NONE) {
    session_boot();
}

if (!isset($_SESSION['username'])) {
    redirect('login.php');
}

$username = (string) $_SESSION['username'];
$error = '';

if (is_post() && is_password_locked($username)) {
    csrf_verify();
    $error = '演示账号的密码由站长统一维护，不支持修改。';
}

if (is_post() && !is_password_locked($username)) {
    csrf_verify();
    $current = (string) ($_POST['current_password'] ?? '');
    $next    = (string) ($_POST['new_password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    if ($current === '' || $next === '' || $confirm === '') {
        $error = '请把三个密码框都填写完整。';
    } elseif (mb_strlen($next) < 6) {
        $error = '新密码至少 6 位。';
    } elseif ($next !== $confirm) {
        $error = '两次输入的新密码不一致。';
    } else {
        $stmt = $conn->prepare('SELECT password FROM users WHERE username = ? LIMIT 1');
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        [$ok] = pw_check($current, (string) ($row['password'] ?? ''));
        if (!$ok) {
            $error = '当前密码不正确。';
        } else {
            $hash = pw_hash($next);
            $update = $conn->prepare('UPDATE users SET password = ? WHERE username = ?');
            $update->bind_param('ss', $hash, $username);
            $update->execute();
            $update->close();
            $conn->close();

            // 只记录「谁在什么时候改了密码」，不记录密码本身
            require_once APP_LIB . '/logger.php';
            log_chgpass($username, '');

            flash('密码已更新，下次请使用新密码登录。');
            redirect('my_account.php');
        }
    }
}
?>
<?php page_open('修改密码'); ?>
<div class="auth-card">
    <h1>修改密码</h1>
    <p class="auth-sub"><?= e($username) ?></p>

    <?php if (is_password_locked($username)): ?>
        <div class="alert alert-info" role="status">演示账号的密码由站长统一维护，不支持修改。</div>
    <?php endif ?>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif ?>

    <form method="post" class="form" <?= is_password_locked($username) ? 'onsubmit="return false"' : '' ?>>
        <?= csrf_field() ?>
        <label class="field">
            <span>当前密码</span>
            <input type="password" name="current_password" autocomplete="current-password" required>
        </label>
        <label class="field">
            <span>新密码</span>
            <input type="password" name="new_password" minlength="6" autocomplete="new-password" required>
        </label>
        <label class="field">
            <span>确认新密码</span>
            <input type="password" name="confirm_password" minlength="6" autocomplete="new-password" required>
        </label>
        <button type="submit" class="btn btn-primary btn-block">保存新密码</button>
    </form>

    <p class="auth-foot"><a href="my_account.php">返回我的账号</a></p>
</div>
<?php page_close(); ?>
