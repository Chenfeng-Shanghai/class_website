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
/** 尽早应用深浅色，避免刷新时闪一下 */
function theme_boot_script(): string
{
    return '<script>(function(){try{'
        . 'var k="classsite:theme",v=localStorage.getItem(k);'
        . 'if(v!=="dark"&&v!=="light"){'
        . 'v=window.matchMedia&&window.matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light";'
        . '}'
        . 'document.documentElement.setAttribute("data-theme",v);'
        . '}catch(e){}})();</script>';
}

/** 左下角的深浅色切换按钮 */
function theme_toggle_html(): string
{
    $sun  = '<svg class="ti-sun" viewBox="0 0 24 24" width="17" height="17" aria-hidden="true">'
        . '<circle cx="12" cy="12" r="4.2" fill="currentColor"/>'
        . '<g stroke="currentColor" stroke-width="1.7" stroke-linecap="round">'
        . '<path d="M12 3.2v2.1M12 18.7v2.1M3.2 12h2.1M18.7 12h2.1M5.8 5.8l1.5 1.5M16.7 16.7l1.5 1.5M18.2 5.8l-1.5 1.5M7.3 16.7l-1.5 1.5"/>'
        . '</g></svg>';
    $moon = '<svg class="ti-moon" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true">'
        . '<path d="M20.4 14.6A8.6 8.6 0 0 1 9.4 3.6a8.6 8.6 0 1 0 11 11z" fill="currentColor"/>'
        . '</svg>';

    return '<button class="theme-toggle" id="themeToggle" type="button"'
        . ' aria-label="切换深浅色" title="切换深浅色">' . $sun . $moon . '</button>';
}

function music_player_html(): string
{
    $source = music_source();
    $tracks = music_tracks_url();

    // 在线模式即使没有本地文件也要显示播放器
    if ($source === 'local' && !$tracks) {
        return '';
    }

    $count = count($tracks);
    $json  = json_encode($tracks, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $iconPlay  = '<svg class="mp-icon mp-play" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M8 5.2v13.6L19.4 12z" fill="currentColor"/></svg>';
    $iconPause = '<svg class="mp-icon mp-pause" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><rect x="6.8" y="5" width="3.8" height="14" rx="1.2" fill="currentColor"/><rect x="13.4" y="5" width="3.8" height="14" rx="1.2" fill="currentColor"/></svg>';
    $iconPrev  = '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><rect x="5" y="5.5" width="2.4" height="13" rx="1" fill="currentColor"/><path d="M18.6 5.5v13L9.2 12z" fill="currentColor"/></svg>';
    $iconNext  = '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><rect x="16.6" y="5.5" width="2.4" height="13" rx="1" fill="currentColor"/><path d="M5.4 5.5v13L14.8 12z" fill="currentColor"/></svg>';
    $iconList  = '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h10" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/></svg>';

    $controls = '<div class="music-controls">'
        . '<button class="music-nav" id="musicPrev" type="button" title="上一首" aria-label="上一首">' . $iconPrev . '</button>'
        . '<button class="music-toggle" id="musicToggle" type="button" title="播放 / 暂停" aria-label="播放 / 暂停">' . $iconPlay . $iconPause . '</button>'
        . '<button class="music-nav" id="musicNext" type="button" title="下一首" aria-label="下一首">' . $iconNext . '</button>'
        . '</div>';

    $bar = '<div class="music-bar" id="musicBar" role="slider" tabindex="0" aria-label="播放进度"'
        . ' aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">'
        . '<div class="music-bar-fill" id="musicFill"></div>'
        . '<div class="music-bar-thumb" id="musicThumb"></div>'
        . '</div>';

    $times = '<div class="music-times"><span id="musicCur">0:00</span><span id="musicDur">0:00</span></div>';

    $iconLyric = '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path d="M5 6h14M5 11h9M5 16h11" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/></svg>';

    $extra = '<div class="music-actions">'
        . '<button type="button" class="music-list-btn" id="musicListBtn" title="歌单">' . $iconList . '<span>歌单</span></button>'
        . '<button type="button" class="music-list-btn" id="musicLyricBtn" title="显示 / 隐藏歌词">' . $iconLyric . '<span>歌词</span></button>'
        . '</div>'
        . '<div class="music-list hidden" id="musicList"></div>';

    $script = <<<'JS'
<script>
(function () {
    var audio   = document.getElementById('bgMusic');
    var player  = document.getElementById('musicPlayer');
    var fab     = document.getElementById('musicFab');
    var panel   = document.getElementById('musicPanel');
    var ring    = document.getElementById('musicRing');
    var btn     = document.getElementById('musicToggle');
    var prevBtn = document.getElementById('musicPrev');
    var nextBtn = document.getElementById('musicNext');
    var bar     = document.getElementById('musicBar');
    var fill    = document.getElementById('musicFill');
    var thumb   = document.getElementById('musicThumb');
    var curEl   = document.getElementById('musicCur');
    var durEl   = document.getElementById('musicDur');
    var titleEl = document.getElementById('musicTitle');
    var listBtn = document.getElementById('musicListBtn');
    var listEl  = document.getElementById('musicList');
    var lyricBar= document.getElementById('lyricsBar');
    if (!audio || !btn) return;

    var RING_LEN = 2 * Math.PI * 20;
    var KEY = 'classsite:bgm';
    var saved = { idx: 0, time: 0, intent: '' };
    try { saved = Object.assign(saved, JSON.parse(localStorage.getItem(KEY) || '{}')); } catch (e) {}

    var MODE = window.MUSIC_MODE || 'local';
    var queue = [];            // [{src,title,artist,songId,cover,local}]
    var n = 0;
    var idx = 0;
    var intent = saved.intent || '';
    var lastLyricIdx = -1;
    var lyricTimer = null;

    /* ---------- 展开 / 折叠 ---------- */
    function openPanel() {
        player.classList.add('is-open');
        player.classList.remove('is-collapsed');
        fab.setAttribute('aria-expanded', 'true');
        render();
    }
    function closePanel() {
        player.classList.remove('is-open');
        player.classList.add('is-collapsed');
        fab.setAttribute('aria-expanded', 'false');
    }
    fab.addEventListener('click', function (e) {
        e.stopPropagation();
        player.classList.contains('is-open') ? closePanel() : openPanel();
    });
    panel.addEventListener('click', function (e) { e.stopPropagation(); });
    document.addEventListener('click', function (e) {
        if (player.classList.contains('is-open') && !player.contains(e.target)) closePanel();
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closePanel(); });

    /* ---------- 工具 ---------- */
    function fmt(sec) {
        sec = Math.max(0, Math.floor(sec || 0));
        var m = Math.floor(sec / 60), s = sec % 60;
        return m + ':' + (s < 10 ? '0' : '') + s;
    }
    function trackName(i) {
        var it = queue[i];
        if (!it) return '背景音乐';
        if (it.title) return it.artist ? it.title + ' - ' + it.artist : it.title;
        var name = decodeURIComponent((it.src || '').split('/').pop() || '');
        return name.replace(/\.[^.]+$/, '').replace(/_/g, ' ') || '背景音乐';
    }
    function sync() {
        var playing = !audio.paused;
        btn.classList.toggle('is-playing', playing);
        fab.classList.toggle('is-playing', playing);
        player.classList.toggle('is-playing', playing);
    }
    function save() {
        try {
            localStorage.setItem(KEY, JSON.stringify({ idx: idx, time: audio.currentTime || 0, intent: intent }));
        } catch (e) {}
    }
    function render() {
        var d = audio.duration || 0;
        var p = d > 0 ? Math.min(1, Math.max(0, audio.currentTime / d)) : 0;
        fill.style.width = (p * 100) + '%';
        thumb.style.left = (p * 100) + '%';
        if (curEl) curEl.textContent = fmt(audio.currentTime);
        if (durEl) durEl.textContent = fmt(d);
        if (bar) bar.setAttribute('aria-valuenow', String(Math.round(p * 100)));
        if (ring) ring.style.strokeDashoffset = String(RING_LEN * (1 - p));
    }

    var blocked = false;
    function markBlocked() {
        blocked = true;
        fab.classList.add('is-blocked');
        btn.classList.add('is-blocked');
        fab.title = '点击继续播放';
    }
    function clearBlocked() {
        blocked = false;
        fab.classList.remove('is-blocked');
        btn.classList.remove('is-blocked');
        fab.title = '打开播放器';
    }
    function playNow() {
        return audio.play().then(function () { clearBlocked(); sync(); save(); })
                           .catch(function () { markBlocked(); });
    }

    /* ---------- 歌单 ---------- */
    function renderList() {
        if (!listEl) return;
        listEl.innerHTML = '';
        queue.forEach(function (it, i) {
            var row = document.createElement('button');
            row.type = 'button';
            row.className = 'music-list-item' + (i === idx ? ' is-current' : '');
            var num = document.createElement('span');
            num.className = 'music-list-num';
            num.textContent = i + 1;
            var name = document.createElement('span');
            name.className = 'music-list-name';
            name.textContent = trackName(i);
            row.appendChild(num);
            row.appendChild(name);
            row.addEventListener('click', function (e) {
                e.stopPropagation();
                loadTrack(i, true);
            });
            listEl.appendChild(row);
        });
    }
    if (listBtn && listEl) {
        listBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            listEl.classList.toggle('hidden');
            if (!listEl.classList.contains('hidden')) {
                renderList();
                var cur = listEl.querySelector('.is-current');
                if (cur) cur.scrollIntoView({ block: 'center' });
            }
        });
    }

    /* ---------- 歌词 ---------- */
    var LYRIC_OFF = 'classsite:lyrics-off';
    var LYRIC_POS = 'classsite:lyrics-bottom';
    var lyricsOff = false;
    try { lyricsOff = localStorage.getItem(LYRIC_OFF) === '1'; } catch (e) {}

    var lyricBtn = document.getElementById('musicLyricBtn');

    function syncLyricBtn() {
        if (!lyricBtn) return;
        lyricBtn.classList.toggle('is-off', lyricsOff);
        lyricBtn.title = lyricsOff ? '显示歌词' : '隐藏歌词';
    }

    function applyLyricVisibility() {
        syncLyricBtn();
        if (!lyricBar) return;
        if (lyricsOff) {
            lyricBar.classList.remove('is-visible');
        } else {
            lyricBar.style.display = '';
        }
    }

    if (lyricBtn) {
        lyricBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            lyricsOff = !lyricsOff;
            try { localStorage.setItem(LYRIC_OFF, lyricsOff ? '1' : '0'); } catch (e) {}
            applyLyricVisibility();
            if (!lyricsOff) { lastLyricIdx = -1; showLyrics(); }
        });
    }

    // 歌词条位置：默认贴着页脚上方，长按可拖动
    function currentPos() {
        return {
            left: parseFloat(getComputedStyle(lyricBar).left) || 0,
            bottom: parseFloat(getComputedStyle(lyricBar).bottom) || 0
        };
    }
    function applyPos(pos) {
        var w = lyricBar.offsetWidth || 0;
        var h = lyricBar.offsetHeight || 0;
        var maxLeft = Math.max(0, window.innerWidth - w);
        var maxBottom = Math.max(0, window.innerHeight - h);
        lyricBar.style.left = Math.min(maxLeft, Math.max(0, pos.left)) + 'px';
        lyricBar.style.bottom = Math.min(maxBottom, Math.max(0, pos.bottom)) + 'px';
    }
    var lyricUserMoved = false;

    // 页脚高度 + 间距，作为默认底部位置（不遮住页脚）
    function footerTopOffset() {
        var f = document.querySelector('.site-footer') || document.querySelector('footer');
        var h = f ? f.offsetHeight : 0;
        return (h > 0 ? h + 10 : 16);
    }
    function defaultLyricPos() {
        var w = lyricBar.offsetWidth || 0;
        return { left: Math.max(0, (window.innerWidth - w) / 2), bottom: footerTopOffset() };
    }
    function initLyricPosition() {
        if (!lyricBar) return;
        var saved = null;
        try { saved = JSON.parse(localStorage.getItem(LYRIC_POS) || 'null'); } catch (e) {}
        if (saved && typeof saved.left === 'number' && typeof saved.bottom === 'number') {
            lyricUserMoved = true;
            applyPos(saved);
            return;
        }
        applyPos(defaultLyricPos());
    }

    if (lyricBar) {
        lyricBar.style.pointerEvents = 'auto';
        var holdTimer = null, dragging = false;
        var startX = 0, startY = 0, startLeft = 0, startBottom = 0;

        lyricBar.addEventListener('pointerdown', function (e) {
            if (lyricsOff) return;
            var p0 = currentPos();
            startX = e.clientX;
            startY = e.clientY;
            startLeft = p0.left;
            startBottom = p0.bottom;
            holdTimer = setTimeout(function () {
                dragging = true;
                lyricBar.classList.add('is-dragging');
                try { lyricBar.setPointerCapture(e.pointerId); } catch (err) {}
            }, 350);
        });
        lyricBar.addEventListener('pointermove', function (e) {
            if (!dragging) return;
            applyPos({
                left: startLeft + (e.clientX - startX),
                bottom: startBottom + (startY - e.clientY)
            });
        });
        function endDrag() {
            if (holdTimer) { clearTimeout(holdTimer); holdTimer = null; }
            if (dragging) {
                dragging = false;
                lyricUserMoved = true;
                lyricBar.classList.remove('is-dragging');
                var pp = currentPos();
                try { localStorage.setItem(LYRIC_POS, JSON.stringify({ left: Math.round(pp.left), bottom: Math.round(pp.bottom) })); } catch (e) {}
            }
        }
        lyricBar.addEventListener('pointerup', endDrag);
        lyricBar.addEventListener('pointercancel', endDrag);
        lyricBar.addEventListener('pointerleave', function () { if (!dragging) { if (holdTimer) { clearTimeout(holdTimer); holdTimer = null; } } });
    }

    function parseLrc(text) {
        var out = [];
        (text || '').split('\n').forEach(function (line) {
            var re = /\[(\d{1,2}):(\d{1,2})(?:[.:](\d{1,3}))?\]/g;
            var m, time = null;
            while ((m = re.exec(line)) !== null) {
                var frac = m[3] ? parseInt(m[3], 10) / (m[3].length === 3 ? 1000 : 100) : 0;
                time = parseInt(m[1], 10) * 60 + parseInt(m[2], 10) + frac;
            }
            if (time === null) return;
            var txt = line.replace(/\[[^\]]*\]/g, '').trim();
            if (txt) out.push({ time: time, text: txt });
        });
        out.sort(function (a, b) { return a.time - b.time; });
        return out;
    }

    /* 歌词缓存：在线按 songId，本地按 歌名|歌手；并预加载下一首 */
    var lyricCache = {};
    function cacheKey(it) {
        if (!it) return '';
        return it.local ? ('l:' + (it.title || '') + '|' + (it.artist || ''))
                        : ('o:' + (it.id || ''));
    }
    function lyricUrl(it) {
        if (!it) return '';
        if (it.local) {
            return 'music_api.php?action=lyric_local&title=' + encodeURIComponent(it.title || '') +
                   '&artist=' + encodeURIComponent(it.artist || '');
        }
        return 'music_api.php?action=lyric&platform=' + encodeURIComponent(MODE_PLATFORM) +
               '&songId=' + encodeURIComponent(it.id || '');
    }
    function fetchLyric(it) {
        var key = cacheKey(it);
        if (!key) return Promise.resolve([]);
        if (lyricCache[key]) return Promise.resolve(lyricCache[key]);
        return fetch(lyricUrl(it), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                var lines = (d && d.ok && d.lyric) ? parseLrc(d.lyric) : [];
                lyricCache[key] = lines;
                return lines;
            })
            .catch(function () {
                lyricCache[key] = [];
                return [];
            });
    }
    function prefetchLyrics(i) {
        if (i < 0 || i >= n) return;
        if (cacheKey(queue[i])) { fetchLyric(queue[i]); }
    }

    var lyrics = [];
    function showLyrics() {
        if (!lyricBar || lyricsOff) return;
        if (!lyrics.length) { lyricBar.classList.remove('is-visible'); return; }
        var now = audio.currentTime || 0;
        var i = -1;
        for (var k = 0; k < lyrics.length; k++) {
            if (lyrics[k].time <= now + 0.12) i = k; else break;
        }
        if (i === lastLyricIdx) return;
        lastLyricIdx = i;
        lyricBar.innerHTML = '';
        [i - 1, i, i + 1].forEach(function (li, pos) {
            if (li < 0 || li >= lyrics.length) return;
            var d = document.createElement('div');
            d.className = 'lyric-line' + (pos === 1 ? ' is-active' : '');
            d.textContent = lyrics[li].text;
            lyricBar.appendChild(d);
        });
        lyricBar.classList.toggle('is-visible', i >= 0);
    }
    function loadLyrics(it) {
        lyrics = [];
        lastLyricIdx = -1;
        if (lyricBar) lyricBar.innerHTML = '';
        if (!it) return;
        var key = cacheKey(it);
        if (lyricCache[key]) {
            lyrics = lyricCache[key];
            lastLyricIdx = -1;
            showLyrics();
        }
        fetchLyric(it).then(function (lines) {
            if (cacheKey(it) !== key) return;   // 已经切歌
            lyrics = lines;
            lastLyricIdx = -1;
            showLyrics();
        });
    }

    // 用 requestAnimationFrame 驱动，比 timeupdate（约 4Hz）灵敏得多
    var rafId = null;
    function tick() {
        if (!audio.paused) { showLyrics(); }
        rafId = requestAnimationFrame(tick);
    }
    rafId = requestAnimationFrame(tick);

    /* ---------- 曲目切换 ---------- */
    function loadTrack(i, autoplay) {
        if (!n) return;
        idx = ((i % n) + n) % n;
        var it = queue[idx];
        audio.src = it.src;
        audio.load();
        if (titleEl) titleEl.textContent = trackName(idx);
        render();
        renderList();
        loadLyrics(it);
        prefetchLyrics(idx + 1);
        if (autoplay) { intent = 'play'; playNow(); } else { save(); }
    }

    audio.loop = false;

    /* ---------- 进度条 ---------- */
    function seekToRatio(ratio) {
        if (!audio.duration || !isFinite(audio.duration)) return;
        audio.currentTime = Math.min(1, Math.max(0, ratio)) * audio.duration;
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

    /* ---------- 事件 ---------- */
    var metaDone = false;
    function onMeta() {
        if (metaDone) return;
        metaDone = true;
        if (saved.idx === idx && saved.time > 0.5 && saved.time < audio.duration - 0.5) {
            audio.currentTime = saved.time;
        }
        if (titleEl) titleEl.textContent = trackName(idx);
        render();
        if (intent === 'play' || intent === '') { playNow(); }
        sync();
    }
    audio.addEventListener('loadedmetadata', onMeta, { once: true });

    var lastSec = -1;
    audio.addEventListener('timeupdate', function () {
        render();
        showLyrics();
        var sec = Math.floor(audio.currentTime);
        if (sec !== lastSec) { lastSec = sec; save(); }
    });
    audio.addEventListener('play', sync);
    audio.addEventListener('pause', sync);
    audio.addEventListener('durationchange', render);
    audio.addEventListener('ended', function () { if (n > 1) { metaDone = false; loadTrack(idx + 1, true); } });

    window.addEventListener('pagehide', save);
    window.addEventListener('beforeunload', save);
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') save();
    });

    btn.addEventListener('click', function (e) {
        e.stopPropagation();
        if (audio.paused) { intent = 'play'; playNow(); }
        else { intent = 'pause'; audio.pause(); save(); }
    });
    if (prevBtn) prevBtn.addEventListener('click', function (e) { e.stopPropagation(); metaDone = false; loadTrack(idx - 1, true); });
    if (nextBtn) nextBtn.addEventListener('click', function (e) { e.stopPropagation(); metaDone = false; loadTrack(idx + 1, true); });

    function resume() {
        if (!blocked) return;
        intent = 'play';
        playNow();
    }
    ['pointerdown', 'keydown', 'touchstart', 'wheel', 'scroll'].forEach(function (ev) {
        window.addEventListener(ev, resume, { passive: true });
    });

    /* ---------- 启动 ---------- */
    var MODE_PLATFORM = window.MUSIC_PLATFORM || 'netease';

    function bootLocal() {
        queue = (window.MUSIC_TRACKS || []).map(function (src) {
            // 文件名通常是「歌手 - 歌名.mp3」，拆出来才能匹配在线歌词
            var name = decodeURIComponent((src || '').split('/').pop() || '')
                .replace(/\.[^.]+$/, '').replace(/_/g, ' ');
            var title = name, artist = '';
            var parts = name.split(' - ');
            if (parts.length >= 2) {
                artist = parts[0].trim();
                title  = parts.slice(1).join(' - ').trim();
            }
            return { src: src, local: true, title: title, artist: artist, id: '' };
        });
        n = queue.length;
        if (!n) return;
        if (saved.idx >= 0 && saved.idx < n) idx = saved.idx; else idx = 0;
        audio.src = queue[idx].src;
        if (titleEl) titleEl.textContent = trackName(idx);
        render();
        if (audio.readyState >= 1) onMeta();
        audio.load();
        loadLyrics(queue[idx]);
    }

    var CLIST = 'classsite:online-list';
    function applyOnline(d) {
        if (!d || !d.ok || !d.songs || !d.songs.length) {
            if (titleEl) titleEl.textContent = '在线歌单为空';
            return;
        }
        queue = d.songs.map(function (s) {
                    return { src: s.src, title: s.title, artist: s.artist, id: s.id, cover: s.cover, local: false };
        });
        n = queue.length;
        idx = (saved.idx >= 0 && saved.idx < n) ? saved.idx : 0;
        audio.src = queue[idx].src;
        if (titleEl) titleEl.textContent = trackName(idx);
        render();
        renderList();
        loadLyrics(queue[idx]);
        prefetchLyrics(idx + 1);
        audio.load();
        if (audio.readyState >= 1) onMeta();
    }

    function bootOnline() {
        // 同一会话内复用歌单，避免每次翻页都拉 200 首
        try {
            var cached = JSON.parse(sessionStorage.getItem(CLIST) || 'null');
            if (cached && (Date.now() - cached.t) < 600000 && cached.d && cached.d.songs) {
                applyOnline(cached.d);
                return;
            }
        } catch (e) {}

        fetch('music_api.php?action=list', { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                try { sessionStorage.setItem(CLIST, JSON.stringify({ t: Date.now(), d: d })); } catch (e) {}
                applyOnline(d);
            })
            .catch(function () {
                if (titleEl) titleEl.textContent = '在线歌单加载失败';
            });
    }

    initLyricPosition();
    applyLyricVisibility();

    function relayoutLyrics() {
        if (!lyricBar) return;
        applyPos(lyricUserMoved ? currentPos() : defaultLyricPos());
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', relayoutLyrics);
    } else {
        relayoutLyrics();
    }
    window.addEventListener('load', relayoutLyrics);
    window.addEventListener('resize', relayoutLyrics);

    if (MODE === 'online') { bootOnline(); } else { bootLocal(); }
})();
</script>
JS;

    $dataScript = '<script>'
        . 'window.MUSIC_MODE = ' . json_encode($source) . ';'
        . 'window.MUSIC_TRACKS = ' . $json . ';'
        . 'window.MUSIC_PLATFORM = ' . json_encode(online_music_config()['platform']) . ';'
        . '</script>';

    return '<audio id="bgMusic" preload="auto"></audio>'
        . '<div class="music-player is-collapsed" id="musicPlayer" data-count="' . $count . '" data-mode="' . e($source) . '">'
        .   '<button class="music-fab" id="musicFab" type="button" aria-expanded="false" aria-label="打开播放器" title="打开播放器">'
        .     '<svg class="music-ring" viewBox="0 0 44 44" aria-hidden="true">'
        .       '<circle class="music-ring-bg" cx="22" cy="22" r="20"></circle>'
        .       '<circle class="music-ring-fg" id="musicRing" cx="22" cy="22" r="20"></circle>'
        .     '</svg>'
        .     '<span class="music-fab-icon">♪</span>'
        .   '</button>'
        .   '<div class="music-panel" id="musicPanel">'
        .     '<div class="music-title" id="musicTitle">背景音乐</div>'
        .     $controls
        .     $bar
        .     $times
        .     $extra
        .   '</div>'
        . '</div>'
        . '<div class="lyrics-bar" id="lyricsBar" aria-live="polite"></div>'
        . $dataScript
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
    if (ui_theme() === 'apple') {
        echo '<link rel="stylesheet" href="' . e($assetPrefix) . 'theme-apple.css?v=' . e(asset_version('assets/theme-apple.css')) . '">' . "\n";
    }
    echo '<script defer src="' . e($assetPrefix) . 'app.js?v=' . e(asset_version('assets/app.js')) . '"></script>' . "\n";
    echo theme_boot_script() . "\n";
    echo turnstile_script_tag() . "\n";
    echo '</head>' . "\n";
    echo '<body class="' . e($bodyClass) . '">' . "\n";
    echo theme_toggle_html() . "\n";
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
    if (ui_theme() === 'apple') {
        echo '<link rel="stylesheet" href="../assets/theme-apple.css?v=' . e(asset_version('assets/theme-apple.css')) . '">' . "\n";
    }
    echo '<script defer src="../assets/app.js?v=' . e(asset_version('assets/app.js')) . '"></script>' . "\n";
    echo theme_boot_script() . "\n";
    echo turnstile_script_tag() . "\n";
    echo '</head>' . "\n";
    echo '<body class="admin-body">' . "\n";
    echo theme_toggle_html() . "\n";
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
    echo '  <div class="admin-credit" id="authorCredit">' . e(attribution_text()) . '</div>' . "\n";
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
