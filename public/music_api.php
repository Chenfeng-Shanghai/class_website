<?php
/**
 * 背景音乐接口
 * 提供「当前音乐配置 + 歌单 + 歌词」，前端播放器只跟本站打交道。
 */
require_once __DIR__ . '/../app/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

if (!file_exists(SQL_CONFIG)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => '站点尚未安装'], JSON_UNESCAPED_UNICODE);
    exit;
}
require SQL_CONFIG;
ensure_schema($conn);

$action = query('action', 'list');

/* ---------- 当前配置 ---------- */
if ($action === 'config') {
    $cfg = online_music_config();
    echo json_encode([
        'ok'       => true,
        'source'   => music_source(),
        'platform' => $cfg['platform'],
        'type'     => $cfg['type'],
        'id'       => $cfg['id'],
        'local_lyric' => setting('music_local_lyric', '1') === '1',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------- 在线歌单 ---------- */
if ($action === 'list') {
    $cfg      = online_music_config();
    $platform = query('platform', $cfg['platform']);
    $type     = query('type', $cfg['type']);
    $id       = query('id', $cfg['id']);

    $songs = online_music_list($platform, $type, $id);
    echo json_encode([
        'ok'       => true,
        'platform' => $platform,
        'type'     => $type,
        'id'       => $id,
        'count'    => count($songs),
        'songs'    => $songs,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------- 在线歌曲歌词 ---------- */
if ($action === 'lyric') {
    $cfg      = online_music_config();
    $platform = query('platform', $cfg['platform']);
    $songId   = query('songId');
    $lyric    = online_music_lyric($platform, $songId);
    echo json_encode([
        'ok'    => true,
        'lyric' => $lyric,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------- 本地音乐按歌名搜歌词 ---------- */
if ($action === 'lyric_local') {
    if (setting('music_local_lyric', '1') !== '1') {
        echo json_encode(['ok' => true, 'lyric' => '']);
        exit;
    }
    $title  = query('title');
    $artist = query('artist');
    $lyric  = online_music_lyric_for_local($title, $artist);
    echo json_encode(['ok' => true, 'lyric' => $lyric], JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------- 搜索（后台预览 / 调试用） ---------- */
if ($action === 'search') {
    $kw = query('q');
    echo json_encode(['ok' => true, 'songs' => online_music_search($kw)], JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'error' => '未知操作'], JSON_UNESCAPED_UNICODE);
