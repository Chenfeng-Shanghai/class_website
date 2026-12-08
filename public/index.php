<?php
require_once __DIR__ . '/../app/bootstrap.php';
require APP_VIEWS . '/nav.php';

$siteName = setting('site_name', '班级网');
$tagline  = setting('site_tagline');
$notice   = setting('home_notice');
$music    = setting('bg_music');
if ($music === '') {
    // 兼容旧版「管理音乐」上传的记录
    $musicRes = $conn->query('SELECT music_path FROM music ORDER BY id DESC LIMIT 1');
    if ($musicRes && ($musicRow = $musicRes->fetch_assoc())) {
        $music = (string) $musicRow['music_path'];
    }
}
// 文件名可能含中文或空格，逐段编码后再放进 src
$musicUrl = $music === '' ? '' : implode('/', array_map('rawurlencode', explode('/', $music)));
?>
<?php page_open('首页', 'page-home'); ?>
<?php echo nav_html(); ?>

<main class="page">
    <?php if ($notice !== ''): ?>
        <div class="notice-bar"><span class="notice-dot"></span><?= e($notice) ?></div>
    <?php endif ?>

    <section class="hero">
        <p class="eyebrow"><?= e($siteName) ?></p>
        <h1><?= e($tagline !== '' ? $tagline : '欢迎来到' . $siteName) ?></h1>
        <p class="hero-sub">相册、语录、公告与班级大事件，都在这里。</p>
        <div class="hero-actions">
            <a class="btn btn-primary" href="class_album.php">看看相册</a>
            <a class="btn" href="class_quotes.php">班级语录</a>
        </div>
    </section>

    <section class="countdown-card" id="countdownCard">
        <p class="countdown-label">下一个班级大事件</p>
        <h2 id="event-name">加载中…</h2>
        <p id="countdown" class="countdown-value">—</p>
    </section>
</main>

<div id="announcementModal" class="modal announcement-center-modal hidden">
    <div class="modal-content announcement-center-content">
        <div class="announcement-header">
            <h3 id="announcementTitle">系统公告</h3>
            <span class="close-modal" id="closeAnnouncement">&times;</span>
        </div>
        <div id="announcementContent" class="announcement-body"></div>
        <div class="announcement-actions">
            <label class="dont-show-label">
                <input type="checkbox" id="dontShowAgain">
                <span>今天不再显示此公告</span>
            </label>
            <button id="confirmAnnouncement" class="btn btn-primary btn-sm">我知道了</button>
        </div>
    </div>
</div>

<?php if ($musicUrl !== ''): ?>
    <audio id="bgMusic" loop preload="auto">
        <source src="<?= e($musicUrl) ?>" type="audio/mpeg">
    </audio>
    <button id="musicToggle" class="music-toggle" type="button" title="背景音乐 开/关" aria-label="背景音乐">♪</button>
<?php endif ?>

<script>
        /* 倒计时功能 */
        function updateCountdown() {
            fetch('get_event_date.php')
                .then(response => response.json())
                .then(data => {
                    const eventDate = new Date(data.event_date);
                    const eventName = data.event_name;
                    const currentDate = new Date();
                    const diffTime = eventDate - currentDate;
                    const diffDays = Math.floor(diffTime / (1000 * 60 * 60 * 24));
                    const diffHours = Math.floor((diffTime % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
                    const diffMinutes = Math.floor((diffTime % (1000 * 60 * 60)) / (1000 * 60));
                    const diffSeconds = Math.floor((diffTime % (1000 * 60)) / 1000);

                    document.getElementById('event-name').textContent = eventName;

                    if (diffDays < 0) {
                        document.getElementById('countdown').textContent = '已到达';
                    } else {
                        document.getElementById('countdown').textContent =
                            `距离事件还有: ${diffDays}天 ${diffHours}小时 ${diffMinutes}分钟 ${diffSeconds}秒`;
                    }
                })
                .catch(error => console.error('Error fetching event date:', error));

            setTimeout(updateCountdown, 1000);
        }

        /* 公告弹窗功能 */
        function checkAnnouncement() {
            const today = new Date().toDateString();
            const lastClosed = localStorage.getItem('announcementLastClosed');
            
            if (lastClosed === today) {
                return;
            }
            
            fetch('get_announcement.php')
                .then(response => response.json())
                .then(data => {
                    if (data.hasAnnouncement) {
                        const modal = document.getElementById('announcementModal');
                        const closeBtn = document.getElementById('closeAnnouncement');
                        const confirmBtn = document.getElementById('confirmAnnouncement');
                        const dontShowCheckbox = document.getElementById('dontShowAgain');
                        
                        document.getElementById('announcementTitle').textContent = data.title;
                        document.getElementById('announcementContent').innerHTML = data.content;
                        
                        // 显示弹窗
                        modal.classList.remove('hidden');
                        
                        function closeAnnouncement() {
                            modal.classList.add('hidden');
                            if (dontShowCheckbox.checked) {
                                localStorage.setItem('announcementLastClosed', today);
                            }
                        }
                        
                        closeBtn.onclick = closeAnnouncement;
                        confirmBtn.onclick = closeAnnouncement;
                        
                        modal.onclick = function(event) {
                            if (event.target === modal) {
                                closeAnnouncement();
                            }
                        };
                        
                        modal.querySelector('.announcement-center-content').onclick = function(event) {
                            event.stopPropagation();
                        };
                    }
                })
                .catch(error => console.error('获取公告失败:', error));
        }

        /* 页面加载完成后启动 */
        window.onload = function () {
            updateCountdown();
            checkAnnouncement();

            const bg  = document.getElementById('bgMusic');
            const btn = document.getElementById('musicToggle');
            if (bg && btn) {
                const sync = () => btn.classList.toggle('is-playing', !bg.paused);
                bg.addEventListener('play', sync);
                bg.addEventListener('pause', sync);

                // 现代浏览器默认拦截自动播放，先尝试一次，失败就等用户交互
                bg.play().then(sync).catch(sync);

                btn.addEventListener('click', e => {
                    e.stopPropagation();
                    if (bg.paused) { bg.play().then(sync).catch(sync); } else { bg.pause(); sync(); }
                });

                document.body.addEventListener('click', () => {
                    if (bg.paused) { bg.play().then(sync).catch(sync); }
                }, { once: true });
            }
        };
    </script>

<?php include APP_VIEWS . '/footer.php'; ?>
<?php page_close(); ?>
