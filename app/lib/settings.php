<?php
/**
 * 站点设置
 * ------------------------------------------------------------------
 * 后台「站点设置」与「聚合登录」写入 site_settings 表，
 * 模板通过 setting() 读取。密钥类字段只存在数据库里，不进代码、不进仓库。
 */

/** 默认值：数据库没有记录时使用 */
function settings_defaults(): array
{
    return [
        'site_name'      => '班级网',
        'site_tagline'   => '记录我们在一起的每一天',
        'site_logo'      => '',
        'footer_text'    => '',
        'contact'        => '',
        'icp'            => '',
        'home_notice'    => '',
        'oauth_apiurl'   => '',
        'oauth_appid'    => '',
        'oauth_appkey'   => '',
        'oauth_callback' => '',

        // 邮件发送（SMTP）
        'smtp_enabled'    => '0',
        'smtp_host'       => '',
        'smtp_port'       => '465',
        'smtp_secure'     => 'ssl',
        'smtp_user'       => '',   // 登录用户名，可与发件地址不同
        'smtp_pass'       => '',
        'smtp_from_email' => '',   // 发件地址
        'smtp_from_name'  => '',

        // 音乐来源：local（本站文件） | online（在线歌单）
        'music_source'    => 'local',
        'music_platform'  => 'netease',
        'music_api_type'  => 'top',
        'music_api_id'    => '3778678',
        'music_local_lyric' => '1',

        // 上传限制（MB），照片与视频分开
        'upload_photo_max_mb' => '15',
        'upload_video_max_mb' => '100',

        // 人机验证（Cloudflare Turnstile）
        'turnstile_enabled'  => '0',
        'turnstile_site_key' => '',
        'turnstile_secret'   => '',

        // 界面风格：default | apple
        'ui_theme'        => 'default',

        // 在线聊天室
        'chat_enabled'    => '1',

        // 注册
        'reg_enabled'     => '0',   // 总开关
        'reg_email'       => '1',   // 允许邮箱验证码注册
        'reg_oauth'       => '1',   // 允许第三方一键注册

        // 自助重置密码
        'reset_enabled'   => '1',
        'reset_ttl'       => '30',  // 链接有效期（分钟）
    ];
}

/** 读取全部设置（进程内缓存） */
function settings_all(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $cache = settings_defaults();
    $rows = settings_fetch_rows();
    $secretKeys = secret_keys();
    $db = db();
    foreach ($rows as $key => $value) {
        if (array_key_exists($key, $cache)) {
            if (in_array($key, $secretKeys, true)) {
                // 老数据是明文：首次读取时顺手加密迁移，之后只存密文
                if ($value !== '' && !secret_is_encrypted($value) && $db) {
                    $enc = secret_encrypt($value);
                    if ($enc !== $value) {
                        $up = $db->prepare('UPDATE site_settings SET svalue = ? WHERE skey = ?');
                        if ($up) {
                            $up->bind_param('ss', $enc, $key);
                            $up->execute();
                            $up->close();
                        }
                    }
                }
                $cache[$key] = secret_decrypt($value);
            } else {
                $cache[$key] = $value;
            }
        }
    }

    if ($cache['footer_text'] === '') {
        $cache['footer_text'] = '© ' . date('Y') . ' ' . $cache['site_name'];
    }

    return $cache;
}

/** 读取单项设置 */
function setting(string $key, string $default = ''): string
{
    $all = settings_all();
    $value = $all[$key] ?? '';
    return $value === '' ? $default : $value;
}

/** 批量写入设置 */
function settings_save(array $values): void
{
    global $conn;
    if (!($conn instanceof mysqli)) {
        throw new RuntimeException('数据库未连接，无法保存设置');
    }
    ensure_schema($conn);

    $stmt = $conn->prepare(
        'INSERT INTO site_settings (skey, svalue) VALUES (?, ?) '
        . 'ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)'
    );
    if (!$stmt) {
        throw new RuntimeException('无法准备保存语句: ' . $conn->error);
    }

    $secretKeys = secret_keys();
    foreach ($values as $key => $value) {
        $key = (string) $key;
        $value = (string) $value;
        if (in_array($key, $secretKeys, true)) {
            $value = secret_encrypt($value);
        }
        $stmt->bind_param('ss', $key, $value);
        $stmt->execute();
    }
    $stmt->close();
}

/** 拼装聚合登录配置 */
function oauth_config(): array
{
    $all = settings_all();
    return [
        'apiurl'   => trim($all['oauth_apiurl']),
        'appid'    => trim($all['oauth_appid']),
        'appkey'   => trim($all['oauth_appkey']),
        'callback' => trim($all['oauth_callback']),
    ];
}

/** 聚合登录是否已配置完整 */
function oauth_is_configured(?array $config = null): bool
{
    $config ??= oauth_config();
    return $config['apiurl'] !== '' && $config['appid'] !== '' && $config['appkey'] !== '';
}

/**
 * 读取 site_settings 全部记录。
 * 有些页面在渲染模板前就关闭了连接，这里检测到连接不可用会按 sql.php
 * 里的常量重建一次，保证站点名称、Logo 等设置不会退回默认值。
 */
function settings_fetch_rows(): array
{
    global $conn, $servername, $username_db, $password_db, $dbname;

    for ($attempt = 0; $attempt < 2; $attempt++) {
        if ($conn instanceof mysqli) {
            try {
                ensure_schema($conn);
                $res = $conn->query('SELECT skey, svalue FROM site_settings');
                if ($res) {
                    $rows = [];
                    while ($row = $res->fetch_assoc()) {
                        $rows[$row['skey']] = (string) $row['svalue'];
                    }
                    return $rows;
                }
            } catch (Throwable $e) {
                // 连接已关闭或表不可用，走下面的重连分支
            }
        }

        if (!isset($servername, $username_db, $dbname)) {
            return [];
        }

        $conn = @new mysqli($servername, $username_db, (string) $password_db, $dbname);
        if ($conn->connect_error) {
            $conn = null;
            return [];
        }
        $conn->set_charset('utf8mb4');
    }

    return [];
}

/**
 * 全站背景音乐地址（相对 public/ 的路径）
 * 优先取站点设置，读不到则回落到旧版「管理音乐」上传的最新一条。
 */
function site_music(): string
{
    $conn = db();
    if (!$conn) {
        return '';
    }

    try {
        $res = $conn->query('SELECT music_path FROM music ORDER BY id DESC LIMIT 1');
        if ($res && ($row = $res->fetch_assoc())) {
            return (string) $row['music_path'];
        }
    } catch (Throwable $e) {
        // 表不存在或连接已关闭
    }

    return '';
}

/** 音乐地址转成可直接放进 src 的 URL（中文与空格需逐段编码） */
function music_url(): string
{
    $music = site_music();
    if ($music === '') {
        return '';
    }
    return implode('/', array_map('rawurlencode', explode('/', $music)));
}

/** 全部背景音乐（按上传顺序），供播放列表使用 */
function music_tracks(): array
{
    $conn = db();
    if (!$conn) {
        return [];
    }
    try {
        $res = $conn->query('SELECT music_path FROM music ORDER BY id ASC');
        $out = [];
        while ($res && ($row = $res->fetch_assoc())) {
            $out[] = (string) $row['music_path'];
        }
        return $out;
    } catch (Throwable $e) {
        return [];
    }
}

/** 全部曲目转成可直接放进 src 的 URL */
function music_tracks_url(): array
{
    return array_map(
        static fn(string $path): string => implode('/', array_map('rawurlencode', explode('/', $path))),
        music_tracks()
    );
}

/** 当前界面风格：default | apple */
function ui_theme(): string
{
    $v = setting('ui_theme', 'default');
    return in_array($v, ['default', 'apple'], true) ? $v : 'default';
}

/** 音乐来源：local | online */
function music_source(): string
{
    $v = setting('music_source', 'local');
    return in_array($v, ['local', 'online'], true) ? $v : 'local';
}

/** 当前在线歌单配置 */
function online_music_config(): array
{
    return [
        'platform' => setting('music_platform', 'netease'),
        'type'     => setting('music_api_type', 'top'),
        'id'       => setting('music_api_id', '3778678'),
    ];
}
