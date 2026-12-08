<?php
require_once __DIR__ . '/../app/bootstrap.php';
if (!file_exists(SQL_CONFIG)) {
    header('Location: install.php');
    exit;
}
require SQL_CONFIG;
ensure_schema($conn);
date_default_timezone_set('Asia/Shanghai');

// 获取最新的活动公告（增加 image_url 字段）
$sql = "SELECT title, content, video_url, video_type, image_url, allow_html 
        FROM announcements 
        WHERE is_active = 1 
        ORDER BY created_at DESC 
        LIMIT 1";
$result = $conn->query($sql);

if ($result->num_rows > 0) {
    $announcement = $result->fetch_assoc();
    
    // ========== 1. 安全HTML过滤 ==========
    function safe_html($html) {
        if (empty($html)) return '';
        $allowed_tags = '<b><strong><i><em><u><br><p><div><span><h1><h2><h3><h4><h5><h6><ul><ol><li>';
        $html = strip_tags($html, $allowed_tags);
        $html = preg_replace('/on\w+\s*=\s*["\'][^"\']*["\']/i', '', $html);
        $html = preg_replace('/javascript\s*:/i', '', $html);
        $html = preg_replace('/data\s*:/i', '', $html);
        return $html;
    }
    
    // ========== 2. 视频嵌入 ==========
    function generateVideoEmbed($video_url, $video_type = null) {
        if (empty($video_url)) return '';
        
        if (!$video_type) {
            if (strpos($video_url, 'bilibili.com') !== false) $video_type = 'bilibili';
            elseif (strpos($video_url, 'youtube.com') !== false || strpos($video_url, 'youtu.be') !== false) $video_type = 'youtube';
            elseif (strpos($video_url, 'youku.com') !== false) $video_type = 'youku';
            elseif (strpos($video_url, 'v.qq.com') !== false) $video_type = 'qqvideo';
        }
        
        $embed = '';
        switch ($video_type) {
            case 'bilibili':
                if (preg_match('/BV[a-zA-Z0-9]+/', $video_url, $m)) {
                    $bvid = $m[0];
                    $embed = '<div class="video-embed bilibili-video"><iframe src="https://player.bilibili.com/player.html?bvid='.$bvid.'&page=1&high_quality=1&danmaku=1" width="100%" height="450" frameborder="0" allowfullscreen scrolling="no" sandbox="allow-same-origin allow-scripts allow-popups allow-presentation" referrerpolicy="no-referrer"></iframe></div>';
                }
                break;
            case 'youtube':
                if (preg_match('/(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/\s]{11})/', $video_url, $m)) {
                    $vid = $m[1];
                    $embed = '<div class="video-embed youtube-video"><iframe src="https://www.youtube.com/embed/'.$vid.'" width="100%" height="450" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen sandbox="allow-same-origin allow-scripts allow-popups" referrerpolicy="no-referrer"></iframe></div>';
                }
                break;
            case 'youku':
                if (preg_match('/id_([a-zA-Z0-9=]+)/', $video_url, $m)) {
                    $vid = $m[1];
                    $embed = '<div class="video-embed youku-video"><iframe src="https://player.youku.com/embed/'.$vid.'" width="100%" height="450" frameborder="0" allowfullscreen sandbox="allow-same-origin allow-scripts allow-popups" referrerpolicy="no-referrer"></iframe></div>';
                }
                break;
            case 'qqvideo':
                if (preg_match('/vid=([a-zA-Z0-9]+)/', $video_url, $m)) {
                    $vid = $m[1];
                    $embed = '<div class="video-embed qqvideo-video"><iframe src="https://v.qq.com/txp/iframe/player.html?vid='.$vid.'" width="100%" height="450" frameborder="0" allowfullscreen sandbox="allow-same-origin allow-scripts allow-popups" referrerpolicy="no-referrer"></iframe></div>';
                }
                break;
        }
        return $embed;
    }
    
    // ========== 3. 图片嵌入（新增） ==========
    function generateImageEmbed($image_url) {
        if (empty($image_url)) return '';
        $image_url = filter_var($image_url, FILTER_SANITIZE_URL);
        if (!filter_var($image_url, FILTER_VALIDATE_URL)) return '';
        
        return '<div class="image-embed">
                    <img src="'.htmlspecialchars($image_url).'" alt="公告图片" loading="lazy" 
                         onerror="this.style.display=\'none\'; this.nextElementSibling.style.display=\'block\';">
                    <div class="image-error" style="display:none; color:#e74c3c; padding:10px; background:#fde8e8; border-radius:4px;">
                        图片加载失败，请检查链接
                    </div>
                </div>';
    }
    
    // ========== 4. 内容组装 ==========
    // 文本内容
    $text_content = '';
    if (!empty($announcement['content'])) {
        $text_content = $announcement['allow_html'] 
            ? safe_html($announcement['content']) 
            : nl2br(htmlspecialchars($announcement['content']));
    }
    
    // 视频
    $video_html = generateVideoEmbed($announcement['video_url'] ?? '', $announcement['video_type'] ?? null);
    
    // 图片（新增）
    $image_html = generateImageEmbed($announcement['image_url'] ?? '');
    
    // 组合顺序：图片 → 视频 → 文字
    $final_content = '';
    if (!empty($image_html)) $final_content .= $image_html;
    if (!empty($video_html)) $final_content .= $video_html;
    if (!empty($text_content)) $final_content .= '<div class="announcement-text">'.$text_content.'</div>';
    
    $response = [
        'hasAnnouncement' => true,
        'title' => htmlspecialchars($announcement['title']),
        'content' => $final_content,
        'hasImage' => !empty($image_html),
        'hasVideo' => !empty($video_html),
        'hasText' => !empty($text_content)
    ];
} else {
    $response = ['hasAnnouncement' => false];
}

$conn->close();
header('Content-Type: application/json');
echo json_encode($response, JSON_UNESCAPED_UNICODE);
?>