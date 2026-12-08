<?php
/* =========================
   站点页脚
   ========================= */
$footText = setting('footer_text', '© ' . date('Y') . ' ' . setting('site_name', '班级网'));
$footIcp  = setting('icp');
?>
<footer class="site-footer">
    <div class="site-footer-inner">
        <p class="site-footer-text"><?= e($footText) ?></p>
        <?php if ($footIcp !== ''): ?>
            <p class="site-footer-meta"><?= e($footIcp) ?></p>
        <?php endif; ?>
        <p class="site-footer-meta">
            Powered by <?= e(setting('site_name', '班级网')) ?> · v<?= e(APP_VERSION) ?>
        </p>
    </div>
</footer>
