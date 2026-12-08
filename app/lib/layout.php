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


/**
 * 全站背景音乐播放器
 * ------------------------------------------------------------------
 * 多页应用里每次跳转都会重建 <audio>，所以把播放位置与播放状态存进
 * localStorage，新页面加载后按记录续播——换页时只会有极短的缓冲间隙，
 * 但音轨位置是连续的，暂停后换页也能接着放。
 */
function music_player_html(): string
{
    $url = music_url();
    if ($url === '') {
        return '';
    }

    $script = <<<'JS'
<script>
(function () {
    var audio = document.getElementById('bgMusic');
    var btn = document.getElementById('musicToggle');
    if (!audio || !btn) return;

    var KEY = 'classsite:bgm';
    var state = { src: '', time: 0, intent: '' };
    try { state = Object.assign(state, JSON.parse(localStorage.getItem(KEY) || '{}')); } catch (e) {}

    // intent 只由用户操作决定：页面卸载时浏览器会强制暂停，不能据此判断
    var intent = state.intent || '';
    var sameTrack = function () { return !!audio.currentSrc && state.src === audio.currentSrc; };
    var sync = function () { btn.classList.toggle('is-playing', !audio.paused); };
    var save = function () {
        try {
            localStorage.setItem(KEY, JSON.stringify({
                src: audio.currentSrc,
                time: audio.currentTime || 0,
                intent: intent
            }));
        } catch (e) {}
    };

    audio.addEventListener('loadedmetadata', function () {
        if (sameTrack() && state.time > 0.5 && state.time < audio.duration - 0.5) {
            audio.currentTime = state.time;
        }
        if (intent === 'play') {
            // 之前是播放状态：续播
            audio.play().then(sync).catch(function () { markBlocked(); });
        } else if (intent === '') {
            // 首次访问：先尝试自动播放，被浏览器拦截再提示
            audio.play().then(function () { intent = 'play'; save(); sync(); })
                        .catch(function () { markBlocked(); });
        }
        sync();
    });

    var lastSec = -1;
    audio.addEventListener('timeupdate', function () {
        var sec = Math.floor(audio.currentTime);
        if (sec !== lastSec) { lastSec = sec; save(); }
    });
    audio.addEventListener('play', sync);
    audio.addEventListener('pause', sync);
    window.addEventListener('pagehide', save);
    window.addEventListener('beforeunload', save);

    btn.addEventListener('click', function (e) {
        e.stopPropagation();
        if (audio.paused) {
            intent = 'play';
            audio.play().then(function () { sync(); save(); }).catch(sync);
        } else {
            intent = 'pause';
            audio.pause();
            save();
        }
    });

    // 换页后浏览器可能拦截自动续播：标记出来，任意交互立即恢复
    var blocked = false;
    var markBlocked = function () {
        blocked = true;
        btn.classList.add('is-blocked');
        btn.title = '点击继续播放';
    };
    var resume = function () {
        if (!blocked) return;
        blocked = false;
        btn.classList.remove('is-blocked');
        audio.play().then(function () { sync(); save(); }).catch(function () { markBlocked(); });
    };

    if (intent === 'play') {
        audio.play().catch(function () { if (intent === 'play') markBlocked(); });
    }

    ['pointerdown', 'keydown', 'touchstart', 'wheel', 'scroll'].forEach(function (ev) {
        window.addEventListener(ev, resume, { passive: true });
    });

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') save();
    });
})();
</script>
JS;

    return '<audio id="bgMusic" loop preload="auto"><source src="' . e($url) . '" type="audio/mpeg"></audio>'
        . '<button id="musicToggle" class="music-toggle" type="button" title="背景音乐 开/关" aria-label="背景音乐">♪</button>'
        . $script;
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
    echo music_player_html();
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
        'chat.php'               => ['聊天室', '💬'],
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
