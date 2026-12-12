<?php
/**
 * Cloudflare Turnstile 人机验证
 * ------------------------------------------------------------------
 * 在 Cloudflare 控制台 → Turnstile 创建站点后，把「站点密钥」和「密钥」
 * 填到后台「站点设置 → 人机验证」即可启用。
 * 未配置密钥时整体不生效，不会影响正常使用。
 */

const TURNSTILE_VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

/** 是否已启用且配置完整 */
function turnstile_enabled(): bool
{
    return setting('turnstile_enabled', '0') === '1'
        && setting('turnstile_site_key', '') !== ''
        && setting('turnstile_secret', '') !== '';
}

/** 站点密钥（前端用） */
function turnstile_site_key(): string
{
    return (string) setting('turnstile_site_key', '');
}

/** 前端脚本，启用时由模板注入一次 */
function turnstile_script_tag(): string
{
    if (!turnstile_enabled()) {
        return '';
    }
    return '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>';
}

/** 渲染验证组件 */
function turnstile_widget(string $theme = 'auto'): string
{
    if (!turnstile_enabled()) {
        return '';
    }
    return '<div class="cf-turnstile" data-sitekey="' . e(turnstile_site_key()) . '"'
        . ' data-theme="' . e($theme) . '" data-language="zh-cn"></div>';
}

/** 校验前端提交的 token */
function turnstile_verify(string $token): bool
{
    if (!turnstile_enabled()) {
        return true;   // 没启用就不拦
    }
    $token = trim($token);
    if ($token === '') {
        return false;
    }

    $fields = [
        'secret'   => (string) setting('turnstile_secret', ''),
        'response' => $token,
        'remoteip' => client_ip(),
    ];
    $body = http_build_query($fields);

    if (function_exists('curl_init')) {
        $ch = curl_init(TURNSTILE_VERIFY_URL);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $out = curl_exec($ch);
        curl_close($ch);
    } else {
        $ctx = stream_context_create([
            'http' => [
                'method'  => 'POST',
                'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
                'content' => $body,
                'timeout' => 10,
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $out = @file_get_contents(TURNSTILE_VERIFY_URL, false, $ctx);
    }

    if ($out === false || $out === null) {
        return false;
    }
    $data = json_decode((string) $out, true);
    return is_array($data) && !empty($data['success']);
}

/** 从 POST 里取 token 并校验，失败返回 false */
function turnstile_verify_post(): bool
{
    return turnstile_verify((string) ($_POST['cf-turnstile-response'] ?? ''));
}
