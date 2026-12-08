<?php
/**
 * 通用小工具
 */

/** 把文本里的 {version} 换成当前版本号 */
function version_tags(string $text): string
{
    return str_replace('{version}', APP_VERSION, $text);
}

/** 站点副标题（支持 {version}） */
function tagline_text(): string
{
    return version_tags((string) setting('site_tagline', ''));
}

/** HTML 转义 */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** 确保会话已启动（全站统一入口，避免页面忘记 session_start） */
function session_boot(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

/** 302 跳转并结束请求（用 void 以兼容 PHP 7.4） */
function redirect(string $location): void
{
    header('Location: ' . $location);
    exit;
}

/** 写入一次性提示，供下一次页面渲染读取 */
function flash(string $message, string $type = 'success'): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_boot();
    }
    $_SESSION['_flash'][] = ['message' => $message, 'type' => $type];
}

/** 取出并清空所有提示 */
function take_flashes(): array
{
    if (session_status() === PHP_SESSION_NONE) {
        session_boot();
    }
    $list = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $list;
}

/** 将提示渲染成 HTML */
function render_flashes(): string
{
    $html = '';
    foreach (take_flashes() as $item) {
        $html .= '<div class="alert alert-' . e($item['type']) . '" role="status">'
            . e($item['message']) . '</div>';
    }
    return $html;
}

/** 当前请求是否 POST */
function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** 读取 POST 字符串 */
function post(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

/** 读取 GET 字符串 */
function query(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

/** 当前会话的 CSRF token */
function csrf_token(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_boot();
    }
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['_csrf'];
}

/** 输出隐藏域 */
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/** 校验 CSRF，失败直接终止 */
function csrf_verify(): void
{
    $sent = $_POST['_csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        exit('页面已过期，请刷新后重试。');
    }
}

/* ---------- mbstring 缺失时的 UTF-8 降级实现 ----------
   部分环境没装 mbstring，这里用 PCRE 的 /u 模式提供等价能力，
   避免中文被按字节截断。 */
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $string, ?string $encoding = null): int
    {
        return (int) preg_match_all('/./us', $string);
    }
}

if (!function_exists('mb_substr')) {
    function mb_substr(string $string, int $start, ?int $length = null, ?string $encoding = null): string
    {
        $chars = preg_split('//u', $string, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === false) {
            return substr($string, $start, $length ?? PHP_INT_MAX);
        }
        return implode('', array_slice($chars, $start, $length));
    }
}

/** 静态资源版本号：取文件修改时间，改了就自动失效缓存 */
function asset_version(string $relativePath): string
{
    $full = APP_PUBLIC . '/' . ltrim($relativePath, '/');
    $mtime = @filemtime($full);
    return APP_VERSION . ($mtime ? '.' . $mtime : '');
}
