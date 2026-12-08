<?php
// 允许直接 include：确保引导文件已加载
if (!defined('APP_ROOT')) {
    require_once dirname(__DIR__) . '/bootstrap.php';
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!file_exists(SQL_CONFIG)) {
    header("Location: install.php");
    exit();
}

require SQL_CONFIG;
ensure_schema($conn);

if (!isset($_SESSION['username'])) {
    // 游客模式：仅允许访问首页
    $current_page_check = basename($_SERVER['PHP_SELF'], '.php');
    if (!(isset($_SESSION['is_guest']) && $current_page_check === 'index')) {
        header("Location: login.php");
        exit();
    }
}

$is_guest = isset($_SESSION['is_guest']) && $_SESSION['is_guest'] === true;

if (!$is_guest) {
    /* ---------- 实时封禁检查 ---------- */
    $banSql  = "SELECT is_banned FROM users WHERE username = ? LIMIT 1";
    $banStmt = $conn->prepare($banSql);
    if ($banStmt) {
        $banStmt->bind_param('s', $_SESSION['username']);
        $banStmt->execute();
        $banStmt->bind_result($is_banned);
        $banStmt->fetch();
        $banStmt->close();
        if ((int) $is_banned === 1) {
            header('Location: logout.php');
            exit();
        }
    }
    /* ---------- 检查结束 ---------- */
}

$current_page = basename($_SERVER['PHP_SELF'], '.php');

$navSiteName  = setting('site_name', '班级网');
$navTagline   = setting('site_tagline');
$navLogo      = setting('site_logo');
$navUserName  = $_SESSION['username'] ?? '';

$navLinks = [
    ['file' => 'index.php',        'label' => '首页'],
    ['file' => 'class_album.php',  'label' => '班级相册'],
    ['file' => 'class_quotes.php', 'label' => '班级语录'],
];
if (!$is_guest && chat_enabled()) {
    $navLinks[] = ['file' => 'chat.php', 'label' => '聊天室'];
}
if (!$is_guest) {
    $navLinks[] = ['file' => 'my_account.php', 'label' => '我的账号'];
}
?>
<?php ob_start(); ?>
<header class="site-header">
    <div class="site-header-inner">
        <a class="site-brand" href="index.php">
            <?php if ($navLogo !== ''): ?>
                <img class="site-logo" src="<?= e($navLogo) ?>" alt="<?= e($navSiteName) ?>">
            <?php else: ?>
                <span class="site-mark"><?= e(mb_substr($navSiteName, 0, 1)) ?></span>
            <?php endif; ?>
            <span class="site-brand-text">
                <strong><?= e($navSiteName) ?></strong>
                <?php if ($navTagline !== ''): ?><small><?= e($navTagline) ?></small><?php endif; ?>
            </span>
        </a>

        <nav class="site-nav">
            <?php foreach ($navLinks as $link): ?>
                <a class="site-nav-item<?= $current_page === basename($link['file'], '.php') ? ' is-active' : '' ?>"
                   href="<?= e($link['file']) ?>"><?= e($link['label']) ?></a>
            <?php endforeach; ?>
        </nav>

        <div class="site-actions">
            <?php if ($is_guest): ?>
                <span class="chip chip-muted">游客</span>
                <a class="btn btn-primary btn-sm" href="login.php">登录</a>
            <?php else: ?>
                <span class="chip"><?= e($navUserName) ?></span>
            <?php endif; ?>
        </div>
    </div>
</header>
<?php
$GLOBALS['__nav_html'] = ob_get_clean();
