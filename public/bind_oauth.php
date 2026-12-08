<?php
require_once __DIR__ . '/../app/bootstrap.php';
session_start();

// 如果用户未登录，重定向到登录页面
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

if (file_exists(SQL_CONFIG)) {
    require SQL_CONFIG;
ensure_schema($conn);
} else {
    header("Location: install.php");
    exit();
}

// 获取用户已绑定的账号
$user_id = $_SESSION['user_id'];
$bindings_sql = "SELECT * FROM user_bindings WHERE user_id = ? ORDER BY create_time DESC";
$bindings_stmt = $conn->prepare($bindings_sql);

if (!$bindings_stmt) {
    die("数据库查询准备失败");
}

$bindings_stmt->bind_param("i", $user_id);
$bindings_stmt->execute();
$bindings_result = $bindings_stmt->get_result();

$bindings = [];
while ($row = $bindings_result->fetch_assoc()) {
    $bindings[] = $row;
}

// 处理跳过绑定
if (isset($_GET['skip'])) {
    header("Location: index.php");
    exit();
}

// 处理解绑请求
if (isset($_GET['unbind']) && isset($_GET['id'])) {
    $unbind_id = intval($_GET['id']);
    $unbind_sql = "DELETE FROM user_bindings WHERE id = ? AND user_id = ?";
    $unbind_stmt = $conn->prepare($unbind_sql);
    
    if ($unbind_stmt) {
        $unbind_stmt->bind_param("ii", $unbind_id, $user_id);
        
        if ($unbind_stmt->execute()) {
            $message = "解绑成功";
        } else {
            $error = "解绑失败";
        }
        
        $unbind_stmt->close();
        header("Location: bind_oauth.php?message=" . urlencode($message ?? ''));
        exit();
    }
}
?>
<?php require APP_VIEWS . '/nav.php'; ?>
<?php page_open('账号绑定', 'page-inner'); ?>
<?php echo nav_html(); ?>
<div class="bind-container">
        <h2>绑定第三方账号</h2>
        
        <?php if (isset($_GET['login_success'])): ?>
        <div class="welcome-message">
            登录成功！绑定第三方账号后，下次可直接扫码登录。
        </div>
        <?php endif; ?>
        
        <?php if (isset($_GET['bind_success'])): ?>
        <div class="message">绑定成功！下次可以使用该第三方账号直接登录。</div>
        <?php endif; ?>
        
        <?php if (isset($_GET['message'])): ?>
        <div class="message"><?php echo htmlspecialchars($_GET['message']); ?></div>
        <?php endif; ?>
        
        <div class="bindings-list">
            <h3>已绑定的账号：</h3>
            <?php if (!empty($bindings)): ?>
                <?php foreach ($bindings as $binding): ?>
                <div class="binding-item">
                    <div class="binding-info">
                        <div class="binding-icon <?php echo $binding['oauth_type']; ?>">
                            <?php 
                            $icons = [
                                'qq' => 'Q',
                                'wx' => '微',
                                'alipay' => '支',
                                'sina' => '微'
                            ];
                            echo isset($icons[$binding['oauth_type']]) ? $icons[$binding['oauth_type']] : '?';
                            ?>
                        </div>
                        <div class="binding-details">
                            <div class="binding-name">
                                <?php echo htmlspecialchars($binding['nickname'] ?: '未命名账号'); ?>
                            </div>
                            <div class="binding-meta">
                                类型：<?php echo $binding['oauth_type']; ?> | 
                                绑定时间：<?php echo date('Y-m-d H:i', strtotime($binding['create_time'])); ?>
                            </div>
                        </div>
                    </div>
                    <button class="unbind-btn" onclick="if(confirm('确定要解绑吗？')) window.location.href='bind_oauth.php?unbind=1&id=<?php echo $binding['id']; ?>'">
                        解绑
                    </button>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    尚未绑定任何第三方账号
                </div>
            <?php endif; ?>
        </div>
        
        <div class="bind-options">
            <h3>绑定新账号：</h3>
            <div class="oauth-buttons">
                <?php
                $oauth_types = [
                    'qq' => ['name' => 'QQ', 'color' => '#12B7F5'],
                    'wx' => ['name' => '微信', 'color' => '#09BB07'],
                    'alipay' => ['name' => '支付宝', 'color' => '#1678FF'],
                    'sina' => ['name' => '微博', 'color' => '#E6162D']
                ];
                
                foreach ($oauth_types as $type => $info):
                    $is_bound = false;
                    foreach ($bindings as $binding) {
                        if ($binding['oauth_type'] == $type) {
                            $is_bound = true;
                            break;
                        }
                    }
                ?>
                <a href="connect.php?type=<?php echo $type; ?>" 
                   class="oauth-btn <?php echo $is_bound ? ' disabled' : ''; ?>"
                   <?php if ($is_bound) echo 'onclick="return false;"'; ?>>
                    <svg viewBox="0 0 1024 1024" width="32" height="32">
                        <?php
                        $icons_svg = [
                            'qq' => '<path fill="#12B7F5" d="M824.8 613.2c-16-51.4-34.4-94.6-62.7-132.4 34.2-22.2 53.3-54.3 53.3-95.5 0-73.5-61.9-133.3-138.2-133.3C604.6 252 544 312 544 385.4c0 41.2 19.1 73.3 53.3 95.5-28.2 37.8-46.6 81-62.7 132.4-34.8 106-66 225.3-66 255.6 0 17.7 14.3 32 32 32 8.6 0 16.5-3.4 22.3-9.1 29.7-29.7 64.2-56.8 102.9-79.1 30.1 14.7 65.2 22.6 101.1 22.6 35.9 0 71-7.9 101.1-22.6 38.7 22.3 73.2 49.4 102.9 79.1 5.8 5.8 13.7 9.1 22.3 9.1 17.7 0 32-14.3 32-32 0-30.3-31.2-149.7-66-255.6z"/>',
                            'wx' => '<path fill="#09BB07" d="M512 960C265.6 960 64 758.4 64 512S265.6 64 512 64s448 201.6 448 448-201.6 448-448 448z m187.7-531.7c-12.8 0-25.6 12.8-25.6 25.6s12.8 25.6 25.6 25.6 25.6-12.8 25.6-25.6-12.8-25.6-25.6-25.6z m-370.2 0c-12.8 0-25.6 12.8-25.6 25.6s12.8 25.6 25.6 25.6 25.6-12.8 25.6-25.6-12.8-25.6-25.6-25.6z m519.2 152.9c-19.2 54.4-76.8 96-142.4 108.8l38.4 102.4-108.8-64c-25.6 6.4-51.2 12.8-76.8 12.8-25.6 0-51.2-6.4-76.8-12.8l-108.8 64 38.4-102.4c-70.4-12.8-128-54.4-147.2-108.8-6.4-19.2-6.4-38.4 0-57.6 19.2-54.4 76.8-96 147.2-108.8 25.6-6.4 51.2-6.4 76.8 0 70.4 12.8 128 54.4 147.2 108.8 6.4 19.2 6.4 38.4 0 57.6z"/>',
                            'alipay' => '<path fill="#1678FF" d="M789 610.3c-38.7-12.9-90.7-27.9-90.7-27.9s-29.5-11.3-29.5-42.8c0-33.5 38.2-41.7 38.2-41.7S816 503 816 503v307.3S291.5 810 291.5 810l-9.5-9.5 9.5 9.5V399.3S291.5 399 291.5 399l9.5-9.5-9.5 9.5V256.5S291.5 256 291.5 256l9.5-9.5-9.5 9.5V170.5S291.5 170 291.5 170l9.5-9.5-9.5 9.5V96h529v802h-32z"/>',
                            'sina' => '<path fill="#E6162D" d="M512 960C265.6 960 64 758.4 64 512S265.6 64 512 64s448 201.6 448 448-201.6 448-448 448z m-202.7-416c0 44.8 36.3 81.1 81.1 81.1s81.1-36.3 81.1-81.1-36.3-81.1-81.1-81.1-81.1 36.3-81.1 81.1z m215.5 0c0 44.8 36.3 81.1 81.1 81.1s81.1-36.3 81.1-81.1-36.3-81.1-81.1-81.1-81.1 36.3-81.1 81.1z m215.5 0c0 44.8 36.3 81.1 81.1 81.1s81.1-36.3 81.1-81.1-36.3-81.1-81.1-81.1-81.1 36.3-81.1 81.1z"/>'
                        ];
                        echo isset($icons_svg[$type]) ? $icons_svg[$type] : '';
                        ?>
                    </svg>
                    <span><?php echo $info['name']; ?><?php echo $is_bound ? ' (已绑定)' : ''; ?></span>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
        
        <div class="buttons-container">
            <button class="skip-btn" onclick="window.location.href='index.php'">
                跳过，前往首页
            </button>
            <button class="complete-btn" onclick="window.location.href='bind_oauth.php'">
                刷新绑定列表
            </button>
        </div>
    </div>
<?php include APP_VIEWS . '/footer.php'; ?>
<?php page_close(); ?>
<?php
$bindings_stmt->close();
$conn->close();
?>