<?php
/**
 * 增强版 JSON 日志器
 * 所有日志累积写入 <项目根>/data/*.json
 * 调用：
 *   log_login($user);
 *   log_chgpass($user,$newPass);
 *   log_upload_img($user,$backupPath);
 *   log_upload_quote($user,$quoteText);
 */

function _logFile(string $type): string
{
    // 日志写入项目根的 data/，不在 Web 根之下，避免被直接下载
    $dir = defined('APP_DATA') ? APP_DATA : dirname(__DIR__, 2) . '/data';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $map = ['login'=>'login.json','pass'=>'chgpass.json',
            'img'=>'upload_img.json','quote'=>'upload_quote.json'];
    return $dir . '/' . ($map[$type] ?? 'unknown.json');
}

function _write(string $file, array $data): void
{
    $fp = fopen($file, 'c+');
    if (!$fp) return;
    flock($fp, LOCK_EX);
    $raw = stream_get_contents($fp) ?: '[]';
    $arr = json_decode($raw, true) ?: [];
    $arr[] = $data;
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($arr, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    flock($fp, LOCK_UN);
    fclose($fp);
}

function _base(string $user): array
{
    return ['user'=>$user, 'time'=>date('Y-m-d H:i:s'),
            'ip'=>$_SERVER['HTTP_X_REAL_IP'] ??
                 $_SERVER['HTTP_X_FORWARDED_FOR'] ??
                 $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'];
}

/* ---- 对外 4 个函数 ---- */
function log_login(string $user): void
    { _write(_logFile('login'), _base($user)); }

function log_chgpass(string $user, string $newPass): void
    { _write(_logFile('pass'), array_merge(_base($user), ['new_password'=>$newPass])); }

function log_upload_img(string $user, string $backupPath): void
    { _write(_logFile('img'), array_merge(_base($user), ['backup_path'=>$backupPath])); }

function log_upload_quote(string $user, string $quoteText): void
    { _write(_logFile('quote'), array_merge(_base($user), ['quote'=>$quoteText])); }
