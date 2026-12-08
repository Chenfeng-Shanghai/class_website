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

// 处理语录作者修改
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_quote_author'])) {
    $quoteId = $_POST['quote_id'];
    $newAuthor = $_POST['new_author'];

    $sql = "UPDATE quotes SET author = ? WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("si", $newAuthor, $quoteId);

    if ($stmt->execute()) {
        echo "<script>alert('语录作者更新成功！'); window.location.href='manage_quotes.php';</script>";
    } else {
        echo "<script>alert('更新失败: " . $conn->error . "'); window.location.href='manage_quotes.php';</script>";
    }

    $stmt->close();
}

// 处理语录删除
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_quote'])) {
    $quoteId = $_POST['quote_id'];

    $sql = "DELETE FROM quotes WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $quoteId);

    if ($stmt->execute()) {
        echo "<script>alert('语录删除成功！'); window.location.href='manage_quotes.php';</script>";
    } else {
        echo "<script>alert('删除失败: " . $conn->error . "'); window.location.href='manage_quotes.php';</script>";
    }

    $stmt->close();
}

// 获取所有语录
$sql = "SELECT * FROM quotes ORDER BY add_date DESC";
$result = $conn->query($sql);

?>

<?php admin_header('语录管理'); ?>
<div class="admin-container">

        <div class="back-to-dashboard">
            <a href="index.php">返回后台首页</a>
        </div>

        <h2>管理班级语录</h2>

        <div class="quotes-list">
            <?php
            if ($result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    echo "<div class='quote-item'>";
                    echo "<p class='quote-text'>" . $row["quote"] . "</p>";
                    echo "<p class='quote-author'>-- " . $row["author"] . "</p>";
                    echo "<p class='quote-date'>添加时间: " . date("Y-m-d", strtotime($row["add_date"])) . "</p>";
                    
                    // 添加编辑作者表单
                    echo "<div class='update-author-form'>";
                    echo "<form action='' method='post' style='display: flex;'>";
                    echo "<input type='hidden' name='quote_id' value='" . $row["id"] . "'>";
                    echo "<input type='text' name='new_author' placeholder='新作者名' required>";
                    echo "<button type='submit' name='update_quote_author'>更新作者</button>";
                    echo "</form>";
                    echo "</div>";

                    echo "<div class='quote-actions'>";
                    echo "<form action='' method='post' style='display: inline-block;'>";
                    echo "<input type='hidden' name='quote_id' value='" . $row["id"] . "'>";
                    echo "<button type='submit' name='delete_quote'>删除</button>";
                    echo "</form>";
                    echo "</div>";
                    echo "</div>";
                }
            } else {
                echo "<p>暂无语录</p>";
            }
            ?>
        </div>
    </div>
<?php admin_footer(); ?>
