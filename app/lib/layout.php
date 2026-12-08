<?php
/**
 * 页面骨架
 * 统一输出 <head>、后台侧边栏、页脚，避免每个页面各写一份。
 */

/** 取出已渲染的导航 HTML（由 app/views/nav.php 准备） */
function nav_html(): string
{
    return $GLOBALS['__nav_html'] ?? '';
}

/** 前台独立页（登录、找回密码、安装）的头部 */
function page_open(string $title, string $bodyClass = 'page-center', string $assetPrefix = 'assets/'): void
{
    $site = setting('site_name', '班级网');
    echo '<!DOCTYPE html>' . "\n";
    echo '<html lang="zh-CN">' . "\n<head>\n";
    echo '<meta charset="UTF-8">' . "\n";
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n";
    echo '<title>' . e($title) . ' · ' . e($site) . '</title>' . "\n";
    echo '<link rel="stylesheet" href="' . e($assetPrefix) . 'style.css?v=' . e(asset_version('assets/style.css')) . '">' . "\n";
    echo '</head>' . "\n";
    echo '<body class="' . e($bodyClass) . '">' . "\n";
}

/** 前台独立页的收尾 */
function page_close(): void
{
    echo '</body>' . "\n</html>\n";
}

/** 后台侧边栏菜单：文件名 => [标题, 图标] */
function admin_nav_items(): array
{
    return [
        'index.php'              => ['仪表盘', '◧'],
        'manage_announcements.php' => ['公告管理', '✎'],
        'manage_events.php'      => ['大事件', '★'],
        'manage_album.php'       => ['相册管理', '▣'],
        'manage_quotes.php'      => ['语录管理', '❝'],
        'manage_music.php'       => ['背景音乐', '♪'],
        'manage_users.php'       => ['用户管理', '☺'],
        'settings.php'           => ['站点设置', '⚙'],
        'oauth.php'              => ['聚合登录', '⇄'],
    ];
}

/** 后台页面头部：侧边栏 + 顶栏 */
function admin_header(string $title, string $actions = ''): void
{
    $site = setting('site_name', '班级网');
    $logo = setting('site_logo');
    $current = basename($_SERVER['PHP_SELF'] ?? '');
    $adminName = $_SESSION['admin_username'] ?? '管理员';

    echo '<!DOCTYPE html>' . "\n";
    echo '<html lang="zh-CN">' . "\n<head>\n";
    echo '<meta charset="UTF-8">' . "\n";
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n";
    echo '<title>' . e($title) . ' · ' . e($site) . ' 后台</title>' . "\n";
    echo '<link rel="stylesheet" href="../assets/style.css?v=' . e(asset_version('assets/style.css')) . '">' . "\n";
    echo '</head>' . "\n";
    echo '<body class="admin-body">' . "\n";
    echo '<div class="admin-shell">' . "\n";

    echo '<aside class="admin-sidebar">' . "\n";
    echo '  <a class="admin-brand" href="index.php">';
    if ($logo !== '') {
        echo '<img src="../' . e($logo) . '" alt="" class="admin-brand-logo">';
    } else {
        echo '<span class="admin-brand-mark">' . e(mb_substr($site, 0, 1)) . '</span>';
    }
    echo '<span class="admin-brand-text"><strong>' . e($site) . '</strong><small>管理后台</small></span></a>' . "\n";

    echo '  <nav class="admin-nav">' . "\n";
    foreach (admin_nav_items() as $file => [$label, $icon]) {
        $active = $file === $current ? ' is-active' : '';
        echo '    <a class="admin-nav-item' . $active . '" href="' . e($file) . '">'
            . '<span class="admin-nav-icon">' . e($icon) . '</span>'
            . '<span>' . e($label) . '</span></a>' . "\n";
    }
    echo '  </nav>' . "\n";

    echo '  <div class="admin-sidebar-foot">' . "\n";
    echo '    <span class="admin-version">v' . e(APP_VERSION) . '</span>' . "\n";
    echo '    <a class="admin-logout" href="logout.php">退出</a>' . "\n";
    echo '  </div>' . "\n";
    echo '</aside>' . "\n";

    echo '<main class="admin-main">' . "\n";
    echo '  <header class="admin-topbar">' . "\n";
    echo '    <div><h1>' . e($title) . '</h1>';
    echo '<p class="admin-topbar-user">当前登录：' . e($adminName) . '</p></div>' . "\n";
    if ($actions !== '') {
        echo '    <div class="admin-topbar-actions">' . $actions . '</div>' . "\n";
    }
    echo '  </header>' . "\n";
    echo '  <div class="admin-content">' . "\n";
    echo render_flashes();
}

/** 后台页面收尾 */
function admin_footer(): void
{
    echo '  </div>' . "\n";
    echo '</main>' . "\n";
    echo '</div>' . "\n";
    echo '</body>' . "\n</html>\n";
}
