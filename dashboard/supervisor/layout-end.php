        </div> <!-- .main-content -->
        </div> <!-- .main-content-wrapper -->
    </div> <!-- .dashboard-layout -->

<link href="/assets/css/liquid-glass.css?v=lm-theme3" rel="stylesheet">
<link href="/assets/css/panel-theme.css?v=lm-theme3" rel="stylesheet">
<link href="/assets/css/supervisor/supervisor-ai.css?v=a7" rel="stylesheet">
<script src="/assets/js/liquid-glass.js?v=lm-theme3"></script>
<script src="/assets/js/panel-theme.js?v=lm-theme3"></script>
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
