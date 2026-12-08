<?php
require_once __DIR__ . '/../app/bootstrap.php';
require APP_VIEWS . '/nav.php';

$username = (string) ($_SESSION['username'] ?? '');
$stmt = $conn->prepare('SELECT username, is_banned, can_upload, is_admin FROM users WHERE username = ? LIMIT 1');
$stmt->bind_param('s', $username);
$stmt->execute();
$me = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$me) {
    redirect('logout.php');
}

// 绑定数量（老站点可能没有 user_bindings 表）
$bindCount = 0;
try {
    $bs = $conn->prepare('SELECT COUNT(*) AS c FROM user_bindings WHERE user_id = (SELECT id FROM users WHERE username = ?)');
    $bs->bind_param('s', $username);
    $bs->execute();
    $bindCount = (int) ($bs->get_result()->fetch_assoc()['c'] ?? 0);
    $bs->close();
} catch (Throwable $e) {
    $bindCount = 0;
}

$conn->close();
?>
<?php page_open('我的账号'); ?>
<?php include APP_VIEWS . '/nav.php'; ?>

<main class="page">
    <section class="card">
        <header class="card-head">
            <h1>我的账号</h1>
            <span class="chip"><?= e($me['username']) ?></span>
        </header>

        <dl class="info-grid">
            <div>
                <dt>账号状态</dt>
                <dd><?= (int) $me['is_banned'] === 1
                        ? '<span class="badge badge-danger">已封禁</span>'
                        : '<span class="badge badge-ok">正常</span>' ?></dd>
            </div>
            <div>
                <dt>上传权限</dt>
                <dd><?= (int) $me['can_upload'] === 1
                        ? '<span class="badge badge-ok">已开启</span>'
                        : '<span class="badge">已关闭</span>' ?></dd>
            </div>
            <div>
                <dt>管理权限</dt>
                <dd><?= (int) $me['is_admin'] === 1
                        ? '<span class="badge badge-ok">管理员</span>'
                        : '<span class="badge">普通成员</span>' ?></dd>
            </div>
            <div>
                <dt>已绑定第三方</dt>
                <dd><span class="badge"><?= $bindCount ?> 个</span></dd>
            </div>
        </dl>

        <div class="actions-row">
            <a class="btn btn-primary" href="change_password.php">修改密码</a>
            <a class="btn" href="bind_oauth.php">账号绑定</a>
            <a class="btn btn-ghost" href="logout.php">退出登录</a>
        </div>
    </section>
</main>

<?php include APP_VIEWS . '/footer.php'; ?>
<?php page_close(); ?>
