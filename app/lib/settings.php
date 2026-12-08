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
        'bg_music'       => '',
        'home_notice'    => '',
        'oauth_apiurl'   => '',
        'oauth_appid'    => '',
        'oauth_appkey'   => '',
        'oauth_callback' => '',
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
    global $conn;
    if (!($conn instanceof mysqli)) {
        return $cache;
    }

    ensure_schema($conn);
    try {
        $res = $conn->query('SELECT skey, svalue FROM site_settings');
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                if (array_key_exists($row['skey'], $cache)) {
                    $cache[$row['skey']] = (string) $row['svalue'];
                }
            }
        }
    } catch (Throwable $e) {
        // 连接已关闭或表不可用：退回默认值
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

    foreach ($values as $key => $value) {
        $key = (string) $key;
        $value = (string) $value;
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
