<?php
require_once __DIR__ . '/../../includes/webinar.php';

$token = trim((string)($_GET['token'] ?? ''));
$track_id = $_GET['trackId'] ?? ($_GET['track_id'] ?? '');
$success = $_GET['success'] ?? '';
$status = $_GET['status'] ?? '';

$result = null;
$error = '';
try {
    if ($token === '') {
        throw new Exception('توکن پرداخت نامعتبر است.');
    }
    $result = webinar_handle_callback($pdo, $token, $track_id, $success, $status);
} catch (Throwable $e) {
    $error = $e->getMessage();
}

$ok = is_array($result) && !empty($result['ok']);
$paid_only = is_array($result) && !empty($result['paid']) && empty($result['ok']);
$row = is_array($result) ? ($result['row'] ?? null) : null;
$fulfill = is_array($result) ? ($result['fulfill'] ?? null) : null;
$cfg = webinar_config();
$message = $error !== '' ? $error : (string)($result['message'] ?? '');
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#05070C">
<meta name="color-scheme" content="dark">
<title>نتیجه پرداخت — <?= htmlspecialchars($cfg['title_fa'] ?? 'وبینار', ENT_QUOTES, 'UTF-8') ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;600;700&display=swap" rel="stylesheet">
<style>
:root{
  --lm-blue:#1938B8; --lm-teal:#51B5B2; --lm-bg:#05070C; --lm-panel:#0B1220; --lm-ink:#E8FBFA;
  --muted:rgba(232,251,250,.62); --bad:#fb7185; --ease-out:cubic-bezier(0.23,1,0.32,1);
}
*{box-sizing:border-box}
html,body{
  margin:0;min-height:100dvh;font-family:Vazirmatn,system-ui,sans-serif;color:var(--lm-ink);
  background-color:var(--lm-bg);
  background-image:
    radial-gradient(circle at 15% 12%, rgba(25,56,184,.28), transparent 42%),
    radial-gradient(circle at 88% 88%, rgba(81,181,178,.20), transparent 46%);
  -webkit-tap-highlight-color:transparent; touch-action:manipulation;
}
.wrap{min-height:100dvh;display:grid;place-items:center;padding:max(20px,env(safe-area-inset-top)) 20px max(24px,env(safe-area-inset-bottom))}
.card{
  width:min(440px,100%);
  background:linear-gradient(165deg, rgba(25,56,184,.18), rgba(11,18,32,.92));
  border:1px solid rgba(81,181,178,.22); border-radius:20px; padding:28px 22px;
  box-shadow:0 22px 60px rgba(0,0,0,.35); text-align:center;
}
.badge{display:inline-flex;align-items:center;justify-content:center;width:56px;height:56px;border-radius:16px;margin-bottom:14px;font-size:1.4rem}
.badge.ok{background:linear-gradient(135deg, rgba(25,56,184,.45), rgba(81,181,178,.35)); color:#fff}
.badge.bad{background:rgba(251,113,133,.18); color:var(--bad)}
h1{margin:0 0 8px;font-size:1.25rem;color:#f8fafc}
p{margin:0 0 10px;color:var(--muted);line-height:1.7;font-size:.95rem}
.creds{
  margin-top:16px;padding:14px;border-radius:14px;
  background:rgba(5,7,12,.45); border:1px solid rgba(81,181,178,.28);
  text-align:right;font-size:.92rem;line-height:1.8;color:#f1f5f9
}
.creds bdi{direction:ltr;unicode-bidi:isolate}
a.btn{
  display:inline-flex;align-items:center;justify-content:center;margin-top:18px;
  min-height:48px;padding:0 18px;border-radius:14px;
  background:linear-gradient(90deg,var(--lm-blue),var(--lm-teal)); color:#fff;
  text-decoration:none;font-weight:700;
  transition:transform 140ms var(--ease-out), filter 160ms ease;
  touch-action:manipulation;user-select:none; -webkit-user-select:none;
  box-shadow:0 10px 28px rgba(25,56,184,.35);
}
a.btn:active{transform:scale(0.97)}
@media (hover:hover) and (pointer:fine){a.btn:hover{filter:brightness(1.06)}}
</style>
</head>
<body>
<div class="wrap">
  <div class="card">
    <?php if ($ok): ?>
      <div class="badge ok" aria-hidden="true">✓</div>
      <h1>ثبت‌نام کامل شد</h1>
      <p>پرداخت تایید شد و دسترسی اتاق برایتان فعال شد. مشخصات ورود پیامک شد.</p>
      <?php if (is_array($fulfill)): ?>
        <div class="creds">
          <div>یوزرنیم: <bdi><?= htmlspecialchars((string)$fulfill['username'], ENT_QUOTES, 'UTF-8') ?></bdi></div>
          <div>رمز: <bdi><?= htmlspecialchars((string)$fulfill['password'], ENT_QUOTES, 'UTF-8') ?></bdi></div>
          <div>اتاق: <bdi><?= htmlspecialchars((string)$fulfill['room_link'], ENT_QUOTES, 'UTF-8') ?></bdi></div>
        </div>
        <a class="btn" href="<?= htmlspecialchars((string)$fulfill['room_link'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">ورود به اتاق</a>
      <?php endif; ?>
    <?php elseif ($paid_only): ?>
      <div class="badge ok" aria-hidden="true">✓</div>
      <h1>پرداخت موفق</h1>
      <p><?= htmlspecialchars($message !== '' ? $message : 'پرداخت انجام شد؛ فعال‌سازی دسترسی را پیگیری می‌کنیم.', ENT_QUOTES, 'UTF-8') ?></p>
    <?php else: ?>
      <div class="badge bad" aria-hidden="true">!</div>
      <h1>پرداخت انجام نشد</h1>
      <p><?= htmlspecialchars($message !== '' ? $message : 'تراکنش تایید نشد.', ENT_QUOTES, 'UTF-8') ?></p>
      <a class="btn" href="./">بازگشت به فرم</a>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
