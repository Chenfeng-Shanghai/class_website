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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $eventDescription = $_POST['event_description'];
    $eventDate = $_POST['event_date'];
    $eventTime = $_POST['event_time'];
    $eventDateTime = $eventDate . ' ' . $eventTime . ':00';

    $checkSql = "SELECT COUNT(*) as count FROM big_events";
    $checkResult = $conn->query($checkSql);
    $count = $checkResult->fetch_assoc()['count'];

    if ($count == 0) {
        $sql = "INSERT INTO big_events (event_description, event_date) VALUES (?, ?)";
    } else {
        $sql = "UPDATE big_events SET event_description = ?, event_date = ? ORDER BY id DESC LIMIT 1";
    }

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ss", $eventDescription, $eventDateTime);

    if ($stmt->execute()) {
        header("Location: ../admin/manage_events.php?success=1");
        exit();
    } else {
        echo "<script>alert('更新失败: " . $conn->error . "'); window.location.href='../manage_events.php';</script>";
        exit();
    }

    $stmt->close();
    
    exit();
}

$eventSql = "SELECT * FROM big_events ORDER BY id DESC LIMIT 1";
$eventResult = $conn->query($eventSql);
$event = $eventResult->num_rows > 0 ? $eventResult->fetch_assoc() : null;

?>

<?php admin_header('大事件'); ?>
<div class="event-management">

        <div class="back-to-dashboard">
            <a href="index.php">返回后台首页</a>
        </div>

        <h2>大事件管理</h2>

        <div class="current-event">
            <h3>当前大事件</h3>
            <div class="event-details">
                <div class="event-detail-item">
                    <strong>事件描述</strong>
                    <p><?= $event ? e($event['event_description']) : '暂无事件' ?></p>
                </div>
                <div class="event-detail-item">
                    <strong>事件日期</strong>
                    <p><?= $event ? date('Y年m月d日 H:i', strtotime($event['event_date'])) : '暂无日期' ?></p>
                </div>
                <div class="event-detail-item">
                    <strong>剩余天数</strong>
                    <p id="days-left">正在计算...</p>
                </div>
            </div>
        </div>

        <form class="event-form" method="post" action="process_event.php">
        <?= csrf_field() ?>
            <h3>修改大事件</h3>
            <div class="form-group">
                <label for="event-description">事件描述</label>
                <input type="text" id="event-description" name="event_description" required value="<?= $event ? e($event['event_description']) : '' ?>">
            </div>
            <div class="form-group">
                <label for="event-date">事件日期 (YYYY-MM-DD)</label>
                <input type="date" id="event-date" name="event_date" required value="<?= $event ? date('Y-m-d', strtotime($event['event_date'])) : date('Y-m-d', strtotime('+1 month')) ?>">
            </div>
            <div class="form-group">
                <label for="event-time">事件时间 (HH:MM)</label>
                <input type="time" id="event-time" name="event_time" required value="<?= $event ? date('H:i', strtotime($event['event_date'])) : '00:00' ?>">
            </div>
            <button type="submit" class="btn btn-primary">保存修改</button>
        </form>
    </div>

    <script>
        function calculateDaysLeft() {
            <?php
            if ($event) {
                echo "const eventDate = new Date('" . $event['event_date'] . "');";
            } else {
                echo "const eventDate = new Date();";
            }
            ?>
            const currentDate = new Date();
            const diffTime = eventDate - currentDate;
            const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
            
            document.getElementById('days-left').textContent = diffDays + '天';
        }

        window.onload = calculateDaysLeft;
    </script>
<?php admin_footer(); ?>
