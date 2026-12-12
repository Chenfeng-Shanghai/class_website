<?php
require_once __DIR__ . '/../app/bootstrap.php';
session_boot();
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
                                'microsoft' => 'M'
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
                    <a class="btn btn-sm btn-danger" href="bind_oauth.php?unbind=1&id=<?php echo $binding['id']; ?>"
                       data-confirm-click="确定要解绑这个第三方账号吗？">解绑</a>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    尚未绑定任何第三方账号
                </div>
            <?php endif; ?>
        </div>
        
        <div class="bind-options">
            <h3>绑定新账号</h3>
            <?php
                $oauthTypes = [
                    'qq'     => ['QQ',     '#1EBAFC'],
                    'wx'     => ['微信',   '#07C160'],
                    'alipay' => ['支付宝', '#1677FF'],
                    'microsoft' => ['微软', '#0078D4'],
                ];
                $oauthBound = [];
                foreach ($bindings as $b) {
                    $oauthBound[$b['oauth_type']] = true;
                }
                include APP_VIEWS . '/oauth-buttons.php';
            ?>
        </div>

        <div class="buttons-container">
            <a class="btn" href="index.php">跳过，前往首页</a>
            <a class="btn btn-primary" href="bind_oauth.php">刷新绑定列表</a>
        </div>
    </div>
<?php include APP_VIEWS . '/footer.php'; ?>
<?php page_close(); ?>
<?php
$bindings_stmt->close();
$conn->close();
?>