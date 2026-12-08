<?php
/**
 * 极简 SMTP 发信
 * ------------------------------------------------------------------
 * 不依赖 composer，直接走 socket 与 SMTP 服务器对话，支持：
 *   - SSL（465 常见）/ STARTTLS（587 常见）/ 不加密（25）
 *   - AUTH LOGIN 账号密码认证
 *   - 中文主题与正文（UTF-8 + base64 编码）
 *
 * SMTP 的登录用户名与发件地址是两个独立参数：
 * 很多邮箱服务商用「企业账号 / 子账号」登录，但发件地址必须是主邮箱，
 * 二者不一致时由 From 头单独指定。
 */

/** 读取 SMTP 配置（来自后台「邮件设置」） */
function smtp_config(): array
{
    $all = settings_all();
    return [
        'enabled'    => ($all['smtp_enabled'] ?? '') === '1',
        'host'       => trim($all['smtp_host'] ?? ''),
        'port'       => (int) ($all['smtp_port'] ?? 465),
        'secure'     => strtolower(trim($all['smtp_secure'] ?? 'ssl')),
        'username'   => trim($all['smtp_user'] ?? ''),
        'password'   => (string) ($all['smtp_pass'] ?? ''),
        'from_email' => trim($all['smtp_from_email'] ?? ''),
        'from_name'  => trim($all['smtp_from_name'] ?? ''),
    ];
}

/** SMTP 是否配置完整（能发信） */
function smtp_ready(?array $cfg = null): bool
{
    $cfg ??= smtp_config();
    return $cfg['enabled']
        && $cfg['host'] !== ''
        && $cfg['from_email'] !== ''
        && filter_var($cfg['from_email'], FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * 发送一封 HTML 邮件
 *
 * @throws RuntimeException 网络或 SMTP 协议错误
 */
function smtp_send(string $to, string $subject, string $html, ?array $cfg = null): void
{
    $cfg ??= smtp_config();

    if (!smtp_ready($cfg)) {
        throw new RuntimeException('邮件服务未配置完整，请到后台「邮件设置」填写 SMTP 信息。');
    }
    if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
        throw new RuntimeException('收件邮箱格式不正确。');
    }

    $host    = $cfg['host'];
    $port    = $cfg['port'] > 0 ? $cfg['port'] : 465;
    $secure  = $cfg['secure'];
    $from    = $cfg['from_email'];
    $fromName = $cfg['from_name'] !== '' ? $cfg['from_name'] : setting('site_name', '班级网');

    $remote = ($secure === 'ssl' ? 'ssl://' : '') . $host . ':' . $port;
    $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $socket = @stream_socket_client($remote, $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $context);
    if (!$socket) {
        throw new RuntimeException("无法连接邮件服务器 {$host}:{$port}（{$errno} {$errstr}）");
    }
    stream_set_timeout($socket, 20);

    $read = static function () use ($socket): string {
        $data = '';
        while (($line = fgets($socket, 1024)) !== false) {
            $data .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        if ($data === '') {
            throw new RuntimeException('邮件服务器无响应。');
        }
        return $data;
    };
    $expect = static function (string $resp, array $codes, string $step) {
        $code = (int) substr($resp, 0, 3);
        if (!in_array($code, $codes, true)) {
            throw new RuntimeException("{$step} 失败：{$resp}");
        }
    };
    $send = static function (string $cmd) use ($socket) {
        fwrite($socket, $cmd . "\r\n");
    };

    try {
        $expect($read(), [220], '连接');
        $send('EHLO ' . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $expect($read(), [250], 'EHLO');

        if ($secure === 'tls') {
            $send('STARTTLS');
            $expect($read(), [220], 'STARTTLS');
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('TLS 握手失败。');
            }
            $send('EHLO ' . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
            $expect($read(), [250], 'EHLO(TLS)');
        }

        if ($cfg['username'] !== '' || $cfg['password'] !== '') {
            $send('AUTH LOGIN');
            $expect($read(), [334], 'AUTH LOGIN');
            $send(base64_encode($cfg['username']));
            $expect($read(), [334], '用户名');
            $send(base64_encode($cfg['password']));
            $expect($read(), [235], '密码');
        }

        $send("MAIL FROM:<{$from}>");
        $expect($read(), [250], 'MAIL FROM');
        $send("RCPT TO:<{$to}>");
        $expect($read(), [250, 251], 'RCPT TO');
        $send('DATA');
        $expect($read(), [354], 'DATA');

        $subjectEnc = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $nameEnc    = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
        $body       = chunk_split(base64_encode($html), 76, "\r\n");

        $headers = [
            "From: {$nameEnc} <{$from}>",
            "To: <{$to}>",
            "Subject: {$subjectEnc}",
            'Date: ' . date('r'),
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            'X-Mailer: ClassSite/' . APP_VERSION,
        ];

        fwrite($socket, implode("\r\n", $headers) . "\r\n\r\n" . $body . "\r\n.\r\n");
        $expect($read(), [250], '发送');
        $send('QUIT');
    } finally {
        if (is_resource($socket)) {
            fclose($socket);
        }
    }
}

/** 渲染邮件正文模板 */
function mail_html(string $title, string $bodyHtml): string
{
    $site = e(setting('site_name', '班级网'));
    return '<div style="font-family:-apple-system,Segoe UI,Helvetica,Arial,sans-serif;max-width:560px;margin:0 auto;padding:24px">'
        . '<h2 style="color:#5b5bd6;margin:0 0 16px">' . e($title) . '</h2>'
        . $bodyHtml
        . '<p style="color:#8b93a7;font-size:12px;margin-top:28px">此邮件由 ' . $site . ' 自动发送，请勿直接回复。</p>'
        . '</div>';
}
