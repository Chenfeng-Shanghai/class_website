<?php
require_once __DIR__ . '/../app/bootstrap.php';
session_start();

if (!file_exists(SQL_CONFIG)) {
    header("Location: install.php");
    exit();
}
require SQL_CONFIG;
ensure_schema($conn);

// 游客可浏览，不可上传
$is_guest_quotes = isset($_SESSION['is_guest']) && $_SESSION['is_guest'] === true;
if (!isset($_SESSION['username']) && !$is_guest_quotes) {
    header("Location: login.php");
    exit();
}


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($is_guest_quotes) { echo "<script>alert('游客无权添加语录'); window.location.href='class_quotes.php';</script>"; exit(); }
    $quote = $_POST['quote'];
    $author = $_SESSION['username'];
    $sql = "INSERT INTO quotes (quote, author, add_date) VALUES (?, ?, NOW())";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ss", $quote, $author);

    if ($stmt->execute()) {
        /* ===== 记日志 ===== */
        require_once APP_LIB . '/logger.php';
        log_upload_quote($author, $quote);   // 带语录原文
        header("Location: class_quotes.php");
    } else {
        echo "<script>alert('添加失败: " . $conn->error . "'); window.location.href='class_quotes.php';</script>";
    }

    $stmt->close();
    $conn->close();
    exit();
}

$sql = "SELECT * FROM quotes ORDER BY add_date DESC";
$result = $conn->query($sql);
$conn->close();
?>
<?php require APP_VIEWS . '/nav.php'; ?>
<?php page_open('班级语录', 'page-inner'); ?>
<?php echo nav_html(); ?>
<div class="quotes-container">
        <h2>班级语录</h2>

        <!-- 添加语录表单 -->
        <form class="add-quote-form" action="class_quotes.php" method="post">
            <textarea name="quote" placeholder="分享你的语录..."></textarea>
            <button type="submit">添加语录</button>
        </form>

        <!-- 语录展示区域 -->
        <div class="quotes-list">
            <?php
            if ($result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    echo "<div class='quote-item'>";
                    echo "<p class='quote-text'>" . $row["quote"] . "</p>";
                    echo "<p class='quote-author'>-- " . $row["author"] . "</p>";
                    echo "<p class='quote-date'>添加时间: " . date("Y-m-d H:i:s", strtotime($row["add_date"])) . "</p>";

                    // 删除按钮（仅作者）
                    if (isset($_SESSION['username']) && $_SESSION['username'] === $row["author"]) {
                        echo "<form action='delete_quote.php' method='post' style='margin-top:10px;'>";
                        echo "<input type='hidden' name='quote_id' value='" . $row["id"] . "'>";
                        echo "<button type='submit' class='delete-btn'>删除</button>";
                        echo "</form>";
                    }
                    echo "</div>";
                }
            } else {
                echo "<p>暂无语录，分享一些吧！</p>";
            }
            ?>
        </div>
    </div><?php include APP_VIEWS . '/footer.php'; ?>
<?php page_close(); ?>
