<?php
require_once __DIR__ . '/../../app/bootstrap.php';
if (!file_exists(SQL_CONFIG)) {
    header('Location: ../install.php');
    exit;
}
require SQL_CONFIG;
ensure_schema($conn);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['admin_logged_in'])) {
    redirect('login.php');
}

$stats = [
    '用户总数'  => (int) $conn->query('SELECT COUNT(*) AS c FROM users')->fetch_assoc()['c'],
    '相片总数'  => (int) $conn->query('SELECT COUNT(*) AS c FROM photos')->fetch_assoc()['c'],
    '语录总数'  => (int) $conn->query('SELECT COUNT(*) AS c FROM quotes')->fetch_assoc()['c'],
    '被封禁'    => (int) $conn->query('SELECT COUNT(*) AS c FROM users WHERE is_banned = 1')->fetch_assoc()['c'],
];

$oauthReady = oauth_is_configured();

$quickLinks = [
    ['manage_announcements.php', '发布公告', '在这里发布班级通知，首页会以弹窗展示。'],
    ['manage_events.php',        '大事件',   '设置下一个班级大事件，首页显示倒计时。'],
    ['manage_album.php',         '相册',     '查看、删除同学上传的照片与视频。'],
    ['manage_quotes.php',        '语录',     '审核与清理班级语录。'],
    ['manage_users.php',         '用户',     '新增成员、重置密码、封禁账号。'],
    ['settings.php',             '站点设置', '站点名称、Logo、页脚与背景音乐。'],
];
?>
<?php admin_header('仪表盘', '<a class="btn btn-sm" href="../index.php" target="_blank" rel="noreferrer">打开站点</a>'); ?>

<section class="stat-grid">
    <?php foreach ($stats as $label => $value): ?>
        <div class="stat-card">
            <span class="stat-label"><?= e($label) ?></span>
            <strong class="stat-value"><?= $value ?></strong>
        </div>
    <?php endforeach ?>
</section>

<?php if (!$oauthReady): ?>
    <section class="panel panel-notice">
        <h2 class="panel-title">聚合登录尚未配置</h2>
        <p class="hint">登录页的第三方登录按钮在配置前不可用。</p>
        <a class="btn btn-primary btn-sm" href="oauth.php">去配置</a>
    </section>
<?php endif ?>

<section class="panel">
    <h2 class="panel-title">快捷操作</h2>
    <div class="quick-grid">
        <?php foreach ($quickLinks as [$href, $title, $desc]): ?>
            <a class="quick-card" href="<?= e($href) ?>">
                <strong><?= e($title) ?></strong>
                <span><?= e($desc) ?></span>
            </a>
        <?php endforeach ?>
    </div>
</section>

<section class="panel">
    <h2 class="panel-title">运行信息</h2>
    <dl class="info-grid">
        <div><dt>程序版本</dt><dd>v<?= e(APP_VERSION) ?></dd></div>
        <div><dt>PHP</dt><dd><?= e(PHP_VERSION) ?></dd></div>
        <div><dt>数据库</dt><dd><?= e($conn->server_info ?? '') ?></dd></div>
        <div><dt>站点名称</dt><dd><?= e(setting('site_name', '班级网')) ?></dd></div>
    </dl>
</section>

<?php admin_footer(); ?>
