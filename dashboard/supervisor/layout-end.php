        </div> <!-- .main-content -->
        </div> <!-- .main-content-wrapper -->
    </div> <!-- .dashboard-layout -->

<link href="/assets/css/liquid-glass.css?v=lg30" rel="stylesheet">
<link href="/assets/css/supervisor/supervisor-landscape.css?v=s3" rel="stylesheet">
<?php if (!empty($wall) && !empty($wall['css'])): ?>
<link href="<?= htmlspecialchars($wall['css']) ?>" rel="stylesheet">
<?php endif; ?>
<link href="/assets/css/supervisor/supervisor-ai.css?v=a7" rel="stylesheet">
<script src="/assets/js/liquid-glass.js?v=lg23"></script>
<?php if (($current_page ?? '') !== 'ai-assistance.php'): ?>
<?php
$sai_mode = 'dock';
require __DIR__ . '/supervisor-ai-chat.php';
?>
<?php endif; ?>
<script src="/assets/js/supervisor-ai.js?v=a7"></script>
<script src="/assets/js/mobile-nav.js?v=mn3"></script>
</body>
</html>
