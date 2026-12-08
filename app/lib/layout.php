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
    var btn   = document.getElementById('musicToggle');
    var bar   = document.getElementById('musicBar');
    var fill  = document.getElementById('musicFill');
    var thumb = document.getElementById('musicThumb');
    var cur   = document.getElementById('musicCur');
    var dur   = document.getElementById('musicDur');
    var title = document.getElementById('musicTitle');
    if (!audio || !btn) return;

    var KEY = 'classsite:bgm';
    var state = { src: '', time: 0, intent: '' };
    try { state = Object.assign(state, JSON.parse(localStorage.getItem(KEY) || '{}')); } catch (e) {}

    var intent = state.intent || '';
    var sameTrack = function () { return !!audio.currentSrc && state.src === audio.currentSrc; };
    var sync = function () {
        btn.classList.toggle('is-playing', !audio.paused);
        document.getElementById('musicPlayer').classList.toggle('is-playing', !audio.paused);
    };
    var save = function () {
        try {
            localStorage.setItem(KEY, JSON.stringify({
                src: audio.currentSrc,
                time: audio.currentTime || 0,
                intent: intent
            }));
        } catch (e) {}
    };

    /* ---------- 进度条渲染 ---------- */
    function fmt(sec) {
        sec = Math.max(0, Math.floor(sec || 0));
        var m = Math.floor(sec / 60), s = sec % 60;
        return m + ':' + (s < 10 ? '0' : '') + s;
    }
    function trackName() {
        if (!audio.currentSrc) return '背景音乐';
        var name = decodeURIComponent(audio.currentSrc.split('/').pop() || '');
        return name.replace(/\.[^.]+$/, '').replace(/_/g, ' ') || '背景音乐';
    }
    function render() {
        var d = audio.duration || 0;
        var p = d > 0 ? Math.min(1, Math.max(0, audio.currentTime / d)) : 0;
        fill.style.width = (p * 100) + '%';
        thumb.style.left = (p * 100) + '%';
        if (cur) cur.textContent = fmt(audio.currentTime);
        if (dur) dur.textContent = fmt(d);
        if (bar) bar.setAttribute('aria-valuenow', String(Math.round(p * 100)));
    }
    function seekToRatio(ratio) {
        if (!audio.duration || !isFinite(audio.duration)) return;
        ratio = Math.min(1, Math.max(0, ratio));
        audio.currentTime = ratio * audio.duration;
        render();
        save();
    }
    function ratioFromEvent(e) {
        var r = bar.getBoundingClientRect();
        var x = (e.touches ? e.touches[0].clientX : e.clientX) - r.left;
        return r.width ? x / r.width : 0;
    }

    if (bar) {
        var dragging = false;
        bar.addEventListener('pointerdown', function (e) {
            dragging = true;
            try { bar.setPointerCapture(e.pointerId); } catch (err) {}
            seekToRatio(ratioFromEvent(e));
        });
        bar.addEventListener('pointermove', function (e) { if (dragging) seekToRatio(ratioFromEvent(e)); });
        bar.addEventListener('pointerup', function () { dragging = false; });
        bar.addEventListener('pointercancel', function () { dragging = false; });
        bar.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowLeft')  { seekToRatio((audio.currentTime - 5) / (audio.duration || 1)); e.preventDefault(); }
            if (e.key === 'ArrowRight') { seekToRatio((audio.currentTime + 5) / (audio.duration || 1)); e.preventDefault(); }
        });
    }

    /* ---------- 恢复播放位置 ---------- */
    var metaDone = false;
    function onMeta() {
        if (metaDone) return;
        metaDone = true;
        if (sameTrack() && state.time > 0.5 && state.time < audio.duration - 0.5) {
            audio.currentTime = state.time;
        }
        if (title) title.textContent = trackName();
        render();
        if (intent === 'play') {
            audio.play().then(sync).catch(function () { markBlocked(); });
        } else if (intent === '') {
            audio.play().then(function () { intent = 'play'; save(); sync(); })
                        .catch(function () { markBlocked(); });
        }
        sync();
    }
    // 脚本可能在元数据已就绪后才执行，两种时机都要覆盖
    if (audio.readyState >= 1) {
        onMeta();
    } else {
        audio.addEventListener('loadedmetadata', onMeta, { once: true });
    }

    var lastSec = -1;
    audio.addEventListener('timeupdate', function () {
        render();
        var sec = Math.floor(audio.currentTime);
        if (sec !== lastSec) { lastSec = sec; save(); }
    });
    audio.addEventListener('play', sync);
    audio.addEventListener('pause', sync);
    audio.addEventListener('durationchange', render);
    window.addEventListener('pagehide', save);
    window.addEventListener('beforeunload', save);
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') save();
    });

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

    /* ---------- 自动播放被拦时 ---------- */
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
    ['pointerdown', 'keydown', 'touchstart', 'wheel', 'scroll'].forEach(function (ev) {
        window.addEventListener(ev, resume, { passive: true });
    });

    render();
})();
</script>
JS;

    $bar = '<div class="music-bar" id="musicBar" role="slider" tabindex="0" aria-label="播放进度"'
        . ' aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">'
        . '<div class="music-bar-fill" id="musicFill"></div>'
        . '<div class="music-bar-thumb" id="musicThumb"></div>'
        . '</div>';

    $times = '<div class="music-times"><span id="musicCur">0:00</span><span id="musicDur">0:00</span></div>';

    return '<audio id="bgMusic" loop preload="auto"><source src="' . e($url) . '" type="audio/mpeg"></audio>'
        . '<div class="music-player" id="musicPlayer">'
        .   '<div class="music-row">'
        .     '<button id="musicToggle" class="music-toggle" type="button" title="背景音乐 开/关" aria-label="背景音乐">♪</button>'
        .     '<span class="music-title" id="musicTitle">背景音乐</span>'
        .   '</div>'
        .   $bar
        .   $times
        . '</div>'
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
