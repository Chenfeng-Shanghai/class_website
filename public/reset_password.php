<?php
require_once __DIR__ . '/../app/bootstrap.php';
if (!file_exists(SQL_CONFIG)) {
    redirect('install.php');
}
require SQL_CONFIG;
ensure_schema($conn);

// token 可能来自链接（GET）或表单提交（POST）
$token = query('token');
if ($token === '') {
    $token = post('token');
}
$error = '';
$record = null;

if ($token !== '' && preg_match('/^[a-f0-9]{64}$/', $token)) {
    $hash = hash('sha256', $token);
    $stmt = $conn->prepare('SELECT r.id, r.user_id, r.expires_at, r.used_at, u.username, u.is_banned
                            FROM password_resets r JOIN users u ON u.id = r.user_id
                            WHERE r.token_hash = ? LIMIT 1');
    $stmt->bind_param('s', $hash);
    $stmt->execute();
    $record = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$lockedUser = $record ? is_password_locked((string) $record['username']) : false;

$valid = $record
    && !$lockedUser
    && $record['used_at'] === null
    && strtotime((string) $record['expires_at']) > time()
    && (int) $record['is_banned'] === 0;

if (!$valid) {
    page_open('链接已失效', 'page-center');
    echo '<div class="auth-card">';
    if ($lockedUser) {
        echo '<h1>该账号不支持自助重置</h1>';
        echo '<p class="auth-sub">演示账号的密码由站长统一维护，如需调整请联系管理员。</p>';
        echo '<p class="auth-foot"><a href="login.php">返回登录</a></p>';
        echo '</div>';
        page_close();
        exit;
    }
    echo '<h1>链接无效或已过期</h1>';
    echo '<p class="auth-sub">重置链接有效期有限，且只能使用一次。</p>';
    echo '<a class="btn btn-primary btn-block" href="forgot_password.php">重新申请</a>';
    echo '</div>';
    page_close();
    exit;
}

if (is_post()) {
    csrf_verify();
    $next    = (string) ($_POST['new_password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    if (mb_strlen($next) < 6) {
        $error = '新密码至少 6 位。';
    } elseif ($next !== $confirm) {
        $error = '两次输入的密码不一致。';
    } else {
        $hash = pw_hash($next);
        $up = $conn->prepare('UPDATE users SET password = ? WHERE id = ?');
        $up->bind_param('si', $hash, $record['user_id']);
        $up->execute();
        $up->close();

        // 该用户其他未用的重置链接一并作废
        $used = $conn->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL');
        $used->bind_param('i', $record['user_id']);
        $used->execute();
        $used->close();

        require_once APP_LIB . '/logger.php';
        log_chgpass((string) $record['username'], '');

        flash('密码已重置，请用新密码登录。');
        redirect('login.php');
    }
}
?>
<?php page_open('设置新密码', 'page-center'); ?>
<div class="auth-card">
    <p class="eyebrow"><?= e(setting('site_name', '班级网')) ?></p>
    <h1>设置新密码</h1>
    <p class="auth-sub">账号：<?= e($record['username']) ?></p>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif ?>

    <form method="post" action="reset_password.php?token=<?= e($token) ?>" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <label class="field">
            <span>新密码</span>
            <input type="password" name="new_password" minlength="6" autocomplete="new-password" required autofocus>
        </label>
        <label class="field">
            <span>确认新密码</span>
            <input type="password" name="confirm_password" minlength="6" autocomplete="new-password" required>
        </label>
        <button type="submit" class="btn btn-primary btn-block">保存并登录</button>
    </form>
</div>
<?php page_close(); ?>
