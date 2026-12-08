<?php
/**
 * 上传处理
 * 只按真实内容判断类型，扩展名由程序决定，不信任用户文件名。
 */

/** 生成随机文件名 */
function upload_random_name(string $ext): string
{
    return bin2hex(random_bytes(8)) . '.' . $ext;
}

/**
 * 上传图片，返回相对 public/ 的路径（如 uploads/abcd.png）
 *
 * @throws RuntimeException
 */
function upload_image(string $field, string $prefix = 'img', int $maxBytes = 3145728): ?string
{
    $file = $_FILES[$field] ?? null;
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('图片上传失败（错误码 ' . $file['error'] . '）');
    }
    if ($file['size'] > $maxBytes) {
        throw new RuntimeException('图片不能超过 ' . round($maxBytes / 1048576, 1) . ' MB');
    }

    $info = @getimagesize($file['tmp_name']);
    $allowed = [
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_GIF  => 'gif',
        IMAGETYPE_WEBP => 'webp',
    ];
    if (!$info || !isset($allowed[$info[2]])) {
        throw new RuntimeException('只支持 PNG / JPG / GIF / WEBP 图片');
    }

    if (!is_dir(APP_UPLOADS)) {
        mkdir(APP_UPLOADS, 0755, true);
    }
    $name = $prefix . '-' . upload_random_name($allowed[$info[2]]);
    if (!move_uploaded_file($file['tmp_name'], APP_UPLOADS . '/' . $name)) {
        throw new RuntimeException('图片保存失败，请检查 public/uploads 目录权限');
    }
    return 'uploads/' . $name;
}

/**
 * 上传音频，返回相对 public/ 的路径（如 music/abcd.mp3）
 *
 * @throws RuntimeException
 */
function upload_audio(string $field, int $maxBytes = 20971520): ?string
{
    $file = $_FILES[$field] ?? null;
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('音频上传失败（错误码 ' . $file['error'] . '）');
    }
    if ($file['size'] > $maxBytes) {
        throw new RuntimeException('音频不能超过 ' . round($maxBytes / 1048576) . ' MB');
    }

    $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['mp3', 'wav', 'ogg', 'm4a'], true)) {
        throw new RuntimeException('只支持 MP3 / WAV / OGG / M4A');
    }

    if (!is_dir(APP_MUSIC)) {
        mkdir(APP_MUSIC, 0755, true);
    }
    $name = upload_random_name($ext);
    if (!move_uploaded_file($file['tmp_name'], APP_MUSIC . '/' . $name)) {
        throw new RuntimeException('音频保存失败，请检查 public/music 目录权限');
    }
    return 'music/' . $name;
}

/** 删除记录里的旧文件（只允许仓库内的相对路径） */
function delete_uploaded(?string $relative): void
{
    if (!$relative) {
        return;
    }
    $relative = str_replace('..', '', $relative);
    $full = APP_PUBLIC . '/' . ltrim($relative, '/');
    if (is_file($full)) {
        @unlink($full);
    }
}
