<?php
require_once __DIR__ . '/../../app/bootstrap.php';
session_start();

if (!file_exists(SQL_CONFIG)) {
    header("Location: ../install.php");
    exit();
}
require SQL_CONFIG;
ensure_schema($conn);

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit();
}

// 处理表单提交
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (isset($_POST['add_announcement'])) {
        $title = trim($_POST['title']);
        $content = trim($_POST['content']);
        $video_url = trim($_POST['video_url']);
        $allow_html = isset($_POST['allow_html']) ? 1 : 0;
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        
        // 自动检测视频类型
        $video_type = null;
        if (!empty($video_url)) {
            if (strpos($video_url, 'bilibili.com') !== false) {
                $video_type = 'bilibili';
            } elseif (strpos($video_url, 'youtube.com') !== false || strpos($video_url, 'youtu.be') !== false) {
                $video_type = 'youtube';
            } elseif (strpos($video_url, 'youku.com') !== false) {
                $video_type = 'youku';
            } elseif (strpos($video_url, 'v.qq.com') !== false) {
                $video_type = 'qqvideo';
            }
        }
        
        $sql = "INSERT INTO announcements (title, content, video_url, video_type, allow_html, is_active) VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssssii", $title, $content, $video_url, $video_type, $allow_html, $is_active);
        
        if ($stmt->execute()) {
            $success = "公告添加成功！";
        } else {
            $error = "添加失败: " . $conn->error;
        }
        $stmt->close();
        
    } elseif (isset($_POST['edit_announcement'])) {
        $id = $_POST['announcement_id'];
        $title = trim($_POST['title']);
        $content = trim($_POST['content']);
        $video_url = trim($_POST['video_url']);
        $allow_html = isset($_POST['allow_html']) ? 1 : 0;
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        
        // 自动检测视频类型
        $video_type = null;
        if (!empty($video_url)) {
            if (strpos($video_url, 'bilibili.com') !== false) {
                $video_type = 'bilibili';
            } elseif (strpos($video_url, 'youtube.com') !== false || strpos($video_url, 'youtu.be') !== false) {
                $video_type = 'youtube';
            } elseif (strpos($video_url, 'youku.com') !== false) {
                $video_type = 'youku';
            } elseif (strpos($video_url, 'v.qq.com') !== false) {
                $video_type = 'qqvideo';
            }
        }
        
        $sql = "UPDATE announcements SET title = ?, content = ?, video_url = ?, video_type = ?, allow_html = ?, is_active = ? WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssssiii", $title, $content, $video_url, $video_type, $allow_html, $is_active, $id);
        
        if ($stmt->execute()) {
            $success = "公告更新成功！";
        } else {
            $error = "更新失败: " . $conn->error;
        }
        $stmt->close();
        
    } elseif (isset($_POST['delete_announcement'])) {
        $id = $_POST['announcement_id'];
        
        $sql = "DELETE FROM announcements WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $id);
        
        if ($stmt->execute()) {
            $success = "公告删除成功！";
        } else {
            $error = "删除失败: " . $conn->error;
        }
        $stmt->close();
    }
    
    // 刷新页面
    $query_string = '';
    if (isset($success)) {
        $query_string = "?success=" . urlencode($success);
    } elseif (isset($error)) {
        $query_string = "?error=" . urlencode($error);
    }
    header("Location: manage_announcements.php" . $query_string);
    exit();
}

// 获取所有公告
$sql = "SELECT * FROM announcements ORDER BY created_at DESC";
$result = $conn->query($sql);

// 获取活动中的公告
$active_sql = "SELECT COUNT(*) as count FROM announcements WHERE is_active = 1";
$active_result = $conn->query($active_sql);
$active_count = $active_result->fetch_assoc()['count'];


?>

<?php admin_header('公告管理'); ?>
<div class="admin-container">

        <div class="back-to-dashboard">
            <a href="index.php">返回后台首页</a>
        </div>

        <h2>公告管理</h2>
        
        <?php
        if (isset($_GET['success'])) {
            echo '<div class="message">' . htmlspecialchars($_GET['success']) . '</div>';
        }
        if (isset($_GET['error'])) {
            echo '<div class="error">' . htmlspecialchars($_GET['error']) . '</div>';
        }
        ?>
        
        <div class="announcement-stats">
            <div class="stat-card">
                <h3>公告总数</h3>
                <div class="stat-value"><?php echo $result->num_rows; ?></div>
            </div>
            <div class="stat-card">
                <h3>活动中公告</h3>
                <div class="stat-value"><?php echo $active_count; ?></div>
            </div>
        </div>

        <!-- 新增公告表单 -->
        <div class="announcement-form">
            <h3>添加新公告</h3>
            <form action="" method="post">
        <?= csrf_field() ?>
                <div class="form-group">
                    <label for="title">公告标题 *</label>
                    <input type="text" id="title" name="title" required placeholder="请输入公告标题">
                </div>
                
                <div class="form-group">
                    <label for="content">公告内容 *</label>
                    <textarea id="content" name="content" required placeholder="请输入公告内容..."></textarea>
                </div>
                
                <div class="form-group">
                    <label for="video_url">视频链接（可选）</label>
                    <input type="text" id="video_url" name="video_url" 
                           placeholder="例如：https://www.bilibili.com/video/BV1xx411c7mD">
                    <div class="form-help">支持：B站、YouTube、优酷、腾讯视频。系统会自动识别并嵌入播放器。</div>
                </div>
                
                <div class="checkbox-group">
                    <input type="checkbox" id="allow_html" name="allow_html" value="1">
                    <label for="allow_html">允许在内容中使用基本HTML标签</label>
                </div>
                
                <div class="checkbox-group">
                    <input type="checkbox" id="is_active" name="is_active" value="1" checked>
                    <label for="is_active">立即启用（在首页显示）</label>
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="add_announcement" class="btn btn-primary">发布公告</button>
                </div>
            </form>
        </div>

        <!-- 公告列表 -->
        <div class="announcements-list">
            <h3>公告列表</h3>
            
            <?php if ($result->num_rows > 0): ?>
                <?php while ($row = $result->fetch_assoc()): ?>
                    <div class="announcement-item <?php echo $row['is_active'] ? '' : 'inactive'; ?>">
                        <div class="announcement-header">
                            <h4 class="announcement-title"><?php echo htmlspecialchars($row['title']); ?></h4>
                            <span class="announcement-status <?php echo $row['is_active'] ? 'active' : 'inactive'; ?>">
                                <?php echo $row['is_active'] ? '活动中' : '已停用'; ?>
                            </span>
                        </div>
                        
                        <div class="announcement-content" id="content-<?php echo (int) $row['id']; ?>">
                            <?php 
                            // 显示内容预览
                            $content_preview = strip_tags($row['content']);
                            if (mb_strlen($content_preview, 'UTF-8') > 200) {
                                echo htmlspecialchars(mb_substr($content_preview, 0, 200, 'UTF-8')) . '...';
                            } else {
                                echo htmlspecialchars($content_preview);
                            }
                            ?>
                        </div>
                        
                        <?php if (mb_strlen(strip_tags($row['content']), 'UTF-8') > 200): ?>
                            <span class="toggle-content" onclick="toggleContent(<?php echo (int) $row['id']; ?>)">显示完整内容</span>
                        <?php endif; ?>
                        
                        <?php if (!empty($row['video_url'])): ?>
                            <div class="video-preview">
                                <h4>📹 视频内容</h4>
                                <div class="video-info">
                                    链接：<a href="<?php echo htmlspecialchars($row['video_url']); ?>" target="_blank">
                                        <?php echo htmlspecialchars($row['video_url']); ?>
                                    </a><br>
                                    类型：<?php echo htmlspecialchars($row['video_type'] ?? '自动识别'); ?>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <div class="announcement-meta">
                            <span>创建时间：<?php echo date('Y-m-d H:i:s', strtotime($row['created_at'])); ?></span>
                            <span>最后更新：<?php echo date('Y-m-d H:i:s', strtotime($row['updated_at'])); ?></span>
                        </div>
                        
                        <!-- 编辑表单 -->
                        <div class="announcement-actions">
                            <form action="" method="post" style="width: 100%;">
        <?= csrf_field() ?>
                                <input type="hidden" name="announcement_id" value="<?php echo (int) $row['id']; ?>">
                                
                                <div class="form-group" style="margin-bottom: 10px;">
                                    <input type="text" name="title" value="<?php echo htmlspecialchars($row['title']); ?>" required>
                                </div>
                                
                                <div class="form-group" style="margin-bottom: 10px;">
                                    <textarea name="content" required style="min-height: 100px;"><?php echo htmlspecialchars($row['content']); ?></textarea>
                                </div>
                                
                                <div class="form-group" style="margin-bottom: 10px;">
                                    <input type="text" name="video_url" 
                                           value="<?php echo htmlspecialchars($row['video_url'] ?? ''); ?>"
                                           placeholder="视频链接（可选）">
                                </div>
                                
                                <div class="checkbox-group" style="margin-bottom: 10px;">
                                    <input type="checkbox" id="allow_html_<?php echo (int) $row['id']; ?>" 
                                           name="allow_html" value="1" <?php echo $row['allow_html'] ? 'checked' : ''; ?>>
                                    <label for="allow_html_<?php echo (int) $row['id']; ?>">允许HTML</label>
                                </div>
                                
                                <div class="checkbox-group" style="margin-bottom: 10px;">
                                    <input type="checkbox" id="is_active_<?php echo (int) $row['id']; ?>" 
                                           name="is_active" value="1" <?php echo $row['is_active'] ? 'checked' : ''; ?>>
                                    <label for="is_active_<?php echo (int) $row['id']; ?>">启用显示</label>
                                </div>
                                
                                <div class="form-actions" style="margin-top: 10px;">
                                    <button type="submit" name="edit_announcement" class="btn btn-primary">更新公告</button>
                                    <button type="submit" name="delete_announcement" class="btn btn-sm btn-danger"
                                            data-confirm-click="确定要删除这个公告吗？">删除公告</button>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p>暂无公告，请添加第一条公告。</p>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        function toggleContent(id) {
            const contentDiv = document.getElementById('content-' + id);
            const toggleBtn = contentDiv.nextElementSibling;
            
            if (contentDiv.classList.contains('expanded')) {
                contentDiv.classList.remove('expanded');
                toggleBtn.textContent = '显示完整内容';
                
                // 还原预览文本
                const fullContent = contentDiv.getAttribute('data-full');
                if (fullContent && fullContent.length > 200) {
                    contentDiv.textContent = fullContent.substring(0, 200) + '...';
                }
            } else {
                // 获取完整内容
                if (!contentDiv.getAttribute('data-full')) {
                    // 这里应该通过AJAX获取完整内容，但为简化，我们直接展开
                    contentDiv.classList.add('expanded');
                    toggleBtn.textContent = '收起内容';
                }
            }
        }
        
        // 视频链接输入提示
        document.addEventListener('DOMContentLoaded', function() {
            const videoUrlInputs = document.querySelectorAll('input[name="video_url"]');
            videoUrlInputs.forEach(input => {
                input.addEventListener('input', function() {
                    const url = this.value;
                    const parentForm = this.closest('form');
                    const videoPreview = parentForm.querySelector('.video-info-preview');
                    
                    if (!videoPreview && url) {
                        const preview = document.createElement('div');
                        preview.className = 'video-info-preview form-help';
                        preview.textContent = '支持：B站(BV号)、YouTube、优酷、腾讯视频';
                        this.parentNode.appendChild(preview);
                    }
                });
            });
        });
    </script>
<?php admin_footer(); ?>
