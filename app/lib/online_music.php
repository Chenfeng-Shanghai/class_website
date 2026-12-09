<?php
/**
 * 在线歌单（小枫音乐播放器 XF API）
 * ------------------------------------------------------------------
 * 上游接口：
 *   榜单   GET https://music.api.xfyun.club/api/v1/music/top?platform=netease&topId=3778678
 *   歌单   GET https://music.api.xfyun.club/api/v1/music/playlist-songs?platform=netease&playlistId=3778678
 *   歌词   GET https://music.api.xfyun.club/api/v1/music/lyric?platform=netease&songId=287398
 *   搜索   GET https://music.api.xfyun.club/api/v1/music/search?platform=netease&keyword=...
 * 这里统一在服务端请求并做短时缓存，前端只跟本站打交道。
 */

const ONLINE_MUSIC_API = 'https://music.api.xfyun.club/api/v1/music';
const ONLINE_MUSIC_TTL = 600; // 缓存秒数

/** 支持的平台 */
function online_music_platforms(): array
{
    return [
        'netease' => '网易云音乐',
        'qq'      => 'QQ 音乐',
    ];
}

/** 网易云常见榜单 */
function online_music_netease_charts(): array
{
    return [
        '3778678'  => '热歌榜',
        '19723756' => '飙升榜',
        '2884035'  => '原创榜',
        '3779629'  => '新歌榜',
    ];
}

/** 请求上游 JSON（带文件缓存） */
function online_music_fetch(string $path, array $query): ?array
{
    $url = ONLINE_MUSIC_API . $path . '?' . http_build_query($query);

    $cacheDir = APP_DATA . '/cache/music';
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }
    $cacheFile = $cacheDir . '/' . md5($url) . '.json';

    if (is_file($cacheFile) && (time() - (int) filemtime($cacheFile)) < ONLINE_MUSIC_TTL) {
        $cached = json_decode((string) @file_get_contents($cacheFile), true);
        if (is_array($cached)) {
            return $cached;
        }
    }

    $body = online_music_http($url);
    if ($body === null) {
        return null;
    }
    $data = json_decode($body, true);
    if (!is_array($data)) {
        return null;
    }
    @file_put_contents($cacheFile, $body);
    return $data;
}

/** 极简 HTTP 客户端（优先 curl，退回 file_get_contents） */
function online_music_http(string $url): ?string
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT      => 'ClassSite/' . APP_VERSION,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);
        $out = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($out === false || $code >= 400) {
            return null;
        }
        return (string) $out;
    }

    $ctx = stream_context_create([
        'http' => ['timeout' => 12, 'header' => "Accept: application/json\r\n"],
        'ssl'  => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);
    $out = @file_get_contents($url, false, $ctx);
    return $out === false ? null : (string) $out;
}

/** 规范化一首歌，供前端使用 */
function online_music_song(array $s): array
{
    return [
        'id'       => (string) ($s['id'] ?? ''),
        'title'    => (string) ($s['title'] ?? '未知歌曲'),
        'artist'   => (string) ($s['artist'] ?? ''),
        'album'    => (string) ($s['album'] ?? ''),
        'cover'    => (string) ($s['cover'] ?? ''),
        'src'      => (string) ($s['src'] ?? ''),
        'duration' => (int) ($s['duration'] ?? 0),
        'pay'      => (bool) ($s['pay'] ?? false),
    ];
}

/**
 * 拉取在线歌单
 * @param string $type top（歌榜）| playlist（用户歌单）
 */
function online_music_list(string $platform, string $type, string $id): array
{
    if (!isset(online_music_platforms()[$platform])) {
        $platform = 'netease';
    }
    $type = $type === 'playlist' ? 'playlist' : 'top';
    $id   = preg_replace('/[^0-9]/', '', $id);
    if ($id === '') {
        $id = $platform === 'qq' ? '26' : '3778678';
    }

    $path  = $type === 'playlist' ? '/playlist-songs' : '/top';
    $query = $type === 'playlist'
        ? ['platform' => $platform, 'playlistId' => $id]
        : ['platform' => $platform, 'topId' => $id];

    $resp = online_music_fetch($path, $query);
    if (!$resp || (int) ($resp['code'] ?? 0) !== 200) {
        return [];
    }

    $out = [];
    foreach ((array) ($resp['data'] ?? []) as $item) {
        if (!is_array($item) || empty($item['src'])) {
            continue;
        }
        $out[] = online_music_song($item);
    }
    return $out;
}

/** 取歌词（LRC 文本），没有则返回空串 */
function online_music_lyric(string $platform, string $songId): string
{
    $songId = preg_replace('/[^A-Za-z0-9_-]/', '', $songId);
    if ($songId === '') {
        return '';
    }
    $resp = online_music_fetch('/lyric', ['platform' => $platform, 'songId' => $songId]);
    if (!$resp || (int) ($resp['code'] ?? 0) !== 200) {
        return '';
    }
    return (string) ($resp['data']['lyric'] ?? '');
}

/** 按歌名/歌手搜索，返回 [{id,title,artist,album,cover}, ...] */
function online_music_search(string $keyword, string $platform = 'netease'): array
{
    $keyword = trim($keyword);
    if ($keyword === '') {
        return [];
    }
    $resp = online_music_fetch('/search', ['platform' => $platform, 'keyword' => $keyword]);
    if (!$resp || (int) ($resp['code'] ?? 0) !== 200) {
        return [];
    }
    $out = [];
    foreach ((array) ($resp['data'] ?? []) as $item) {
        if (!is_array($item)) {
            continue;
        }
        $out[] = [
            'id'     => (string) ($item['id'] ?? ''),
            'title'  => (string) ($item['title'] ?? ''),
            'artist' => (string) ($item['artist'] ?? ''),
            'album'  => (string) ($item['album'] ?? ''),
            'cover'  => (string) ($item['cover'] ?? ''),
        ];
    }
    return $out;
}

/**
 * 给本地音乐找歌词：先按「歌名 歌手」搜，再退化为歌名，取第一条有歌词的
 */
function online_music_lyric_for_local(string $title, string $artist = ''): string
{
    $title  = trim($title);
    $artist = trim($artist);
    if ($title === '') {
        return '';
    }

    $querys = [];
    if ($artist !== '') {
        $querys[] = $title . ' ' . $artist;
    }
    $querys[] = $title;

    foreach ($querys as $q) {
        foreach (online_music_search($q) as $hit) {
            if ($hit['id'] === '') {
                continue;
            }
            $lyric = online_music_lyric('netease', $hit['id']);
            if (trim($lyric) !== '') {
                return $lyric;
            }
        }
    }
    return '';
}
