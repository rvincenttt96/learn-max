<?php
require_once __DIR__ . '/../../includes/webinar.php';
if (!function_exists('jalali_from_gregorian')) {
    require_once __DIR__ . '/../../includes/jalali.php';
}
$cfg = webinar_config();
$title = (string)($cfg['title_fa'] ?? 'وبینار');
$subtitle = (string)($cfg['subtitle'] ?? '');
$price = webinar_price_meta($cfg);
$amount_label = $price['amount_label'];
$list_price_label = $price['list_price_label'];
$has_discount = !empty($price['has_discount']);
$age_groups = webinar_age_groups();
[$jy] = jalali_from_gregorian((int)date('Y'), (int)date('n'), (int)date('j'));
$year_end = max(1400, (int)$jy - 16);
$year_start = $year_end - 60;
$logo = '/assets/learn-max-logo.png';
if (!is_file($_SERVER['DOCUMENT_ROOT'] . $logo) && is_file(__DIR__ . '/../../assets/learn-max-logo.png')) {
    $logo = '../../assets/learn-max-logo.png';
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#05070C">
<meta name="color-scheme" content="dark">
<meta name="description" content="<?= htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8') ?>">
<meta property="og:title" content="<?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?>">
<meta property="og:description" content="<?= htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8') ?>">
<meta property="og:url" content="<?= htmlspecialchars((string)($cfg['share_url'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
<title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?> | LearnMax</title>
<link rel="icon" type="image/png" href="<?= htmlspecialchars($logo, ENT_QUOTES, 'UTF-8') ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
:root{
  --lm-blue:#1938B8;
  --lm-teal:#51B5B2;
  --lm-bg:#05070C;
  --lm-panel:#0B1220;
  --lm-ink:#E8FBFA;
  --muted:rgba(232,251,250,.62);
  --line:rgba(81,181,178,.22);
  --danger:#fb7185;
  --ease-out:cubic-bezier(0.23, 1, 0.32, 1);
  --ease-in-out:cubic-bezier(0.77, 0, 0.175, 1);
}
*{box-sizing:border-box}
html,body{
  margin:0; min-height:100dvh;
  font-family:Vazirmatn,system-ui,sans-serif;
  color:var(--lm-ink);
  background-color:var(--lm-bg);
  background-image:
    radial-gradient(circle at 15% 12%, rgba(25,56,184,.28), transparent 42%),
    radial-gradient(circle at 88% 88%, rgba(81,181,178,.20), transparent 46%),
    radial-gradient(circle, rgba(11,18,32,.92), transparent);
  background-attachment:fixed;
  -webkit-tap-highlight-color:transparent;
  overscroll-behavior:none;
  touch-action:manipulation;
}
body{display:flex;flex-direction:column}
.shell{
  width:min(460px,100%);
  margin:0 auto;
  min-height:100dvh;
  padding: max(18px, env(safe-area-inset-top)) 18px max(22px, env(safe-area-inset-bottom));
  display:flex; flex-direction:column; gap:16px;
}
.brand{
  display:flex; align-items:center; justify-content:space-between; gap:12px;
}
.brand-mark{
  display:flex; align-items:center; gap:10px; min-width:0;
}
.brand-mark img{
  width:36px; height:36px; border-radius:10px;
  object-fit:contain; background:rgba(255,255,255,.04);
  border:1px solid rgba(81,181,178,.2);
}
.brand strong{display:block; font-size:.95rem; letter-spacing:-.01em}
.brand span{font-size:.78rem; color:var(--muted)}
.brand .tag{
  flex-shrink:0;
  font-size:.72rem; font-weight:700; letter-spacing:.04em;
  color:var(--lm-teal);
  border:1px solid rgba(81,181,178,.35);
  border-radius:999px; padding:6px 10px;
  background:rgba(81,181,178,.08);
}
.progress{
  height:6px; border-radius:999px; background:rgba(232,251,250,.08); overflow:hidden;
}
.progress > i{
  display:block; height:100%; width:0%;
  background:linear-gradient(90deg, var(--lm-blue), var(--lm-teal));
  border-radius:inherit;
  transition: width 220ms var(--ease-out);
}
.stage{flex:1; display:flex; align-items:center}
.card{
  width:100%;
  background:linear-gradient(165deg, rgba(25,56,184,.18), rgba(11,18,32,.92));
  border:1px solid var(--line);
  border-radius:22px;
  padding:26px 20px 20px;
  box-shadow:0 22px 60px rgba(0,0,0,.35);
  position:relative;
  overflow:hidden;
  backdrop-filter:blur(10px);
}
.eyebrow{
  margin:0 0 8px; color:var(--lm-teal); font-size:.78rem; font-weight:700; letter-spacing:.04em;
}
h1{margin:0 0 8px; font-size:1.35rem; line-height:1.35; letter-spacing:-.02em; color:#f8fafc}
.lead{margin:0 0 22px; color:var(--muted); font-size:.95rem; line-height:1.7}
.step{
  display:none;
  opacity:0;
  transform: translateY(10px) scale(0.98);
}
.step.is-active{
  display:block;
  animation: stepIn 220ms var(--ease-out) both;
}
@keyframes stepIn{
  from{opacity:0; transform:translateY(12px) scale(0.97)}
  to{opacity:1; transform:none}
}
@media (prefers-reduced-motion:reduce){
  .step.is-active{animation:none; opacity:1; transform:none}
  .progress > i, .btn, .field input, .field select, .field textarea, .chip{transition:none !important}
}
.label{display:block; margin:0 0 10px; font-size:.92rem; font-weight:600; color:#f1f5f9}
.field input,.field select,.field textarea{
  width:100%;
  min-height:52px;
  border:1px solid rgba(81,181,178,.28);
  border-radius:14px;
  padding:14px 14px;
  font: inherit;
  font-size:16px;
  color:#f8fafc;
  background:rgba(5,7,12,.55);
  outline:none;
  transition: border-color 160ms var(--ease-out), box-shadow 160ms var(--ease-out);
  touch-action:manipulation;
}
.field textarea{min-height:110px; resize:vertical; line-height:1.6}
.field input::placeholder,.field textarea::placeholder{color:rgba(232,251,250,.35)}
.field select option{background:#0B1220; color:#f8fafc}
.field input:focus,.field select:focus,.field textarea:focus{
  border-color: rgba(91,141,239,.75);
  box-shadow:0 0 0 4px rgba(25,56,184,.28);
}
.row3{display:grid; grid-template-columns:1.1fr .8fr .8fr; gap:10px}
.hint{margin:10px 0 0; color:var(--muted); font-size:.82rem}
.err{
  display:none; margin-top:12px; color:var(--danger); font-size:.88rem; line-height:1.5;
}
.err.show{display:block}
.chips{
  display:grid; gap:10px;
}
.chip{
  appearance:none; width:100%;
  min-height:52px; padding:12px 16px;
  border-radius:14px;
  border:1px solid rgba(81,181,178,.28);
  background:rgba(5,7,12,.45);
  color:#f8fafc;
  font:inherit; font-size:16px; font-weight:600;
  text-align:right;
  cursor:pointer;
  display:flex; align-items:center; justify-content:space-between; gap:12px;
  transition: transform 140ms var(--ease-out), border-color 160ms var(--ease-out), background-color 160ms ease, box-shadow 160ms var(--ease-out);
  touch-action:manipulation; user-select:none; -webkit-user-select:none;
}
.chip:active{transform:scale(0.97)}
.chip .tick{
  width:22px; height:22px; border-radius:7px;
  border:1.5px solid rgba(81,181,178,.4);
  display:grid; place-items:center;
  color:transparent; font-size:.78rem; font-weight:800;
  transition: background-color 160ms ease, border-color 160ms var(--ease-out), color 160ms ease;
}
.chip.is-on{
  border-color:rgba(81,181,178,.7);
  background:linear-gradient(90deg, rgba(25,56,184,.45), rgba(81,181,178,.22));
  box-shadow:0 0 0 1px rgba(81,181,178,.18);
}
.chip.is-on .tick{
  background:linear-gradient(135deg, var(--lm-blue), var(--lm-teal));
  border-color:transparent;
  color:#fff;
}
@media (hover:hover) and (pointer:fine){
  .chip:hover{border-color:rgba(91,141,239,.55)}
}
.actions{display:flex; gap:10px; margin-top:22px}
.btn{
  appearance:none; border:0; cursor:pointer;
  min-height:50px; padding:0 18px; border-radius:14px;
  font:inherit; font-weight:700; font-size:.95rem;
  transition: transform 140ms var(--ease-out), opacity 160ms var(--ease-out), filter 160ms ease, box-shadow 160ms var(--ease-out);
  touch-action:manipulation; user-select:none; -webkit-user-select:none;
}
.btn:active{transform:scale(0.97)}
.btn[disabled]{opacity:.55; cursor:not-allowed}
.btn-primary{
  flex:1; color:#fff;
  background:linear-gradient(90deg, var(--lm-blue), var(--lm-teal));
  box-shadow:0 10px 28px rgba(25,56,184,.35);
}
.btn-ghost{
  background:transparent; color:var(--muted);
  border:1px solid rgba(81,181,178,.28);
}
@media (hover:hover) and (pointer:fine){
  .btn-primary:hover{filter:brightness(1.06)}
  .btn-ghost:hover{color:#f8fafc}
}
.paybox{
  border:1px solid rgba(81,181,178,.28);
  background:linear-gradient(180deg, rgba(25,56,184,.22), rgba(11,18,32,.55));
  border-radius:16px; padding:16px; margin-top:8px;
}
.paybox .line{display:flex; justify-content:space-between; gap:12px; margin:6px 0; color:var(--muted); font-size:.92rem; align-items:center}
.paybox .total{margin-top:4px; color:#f8fafc; font-weight:700; font-size:1.08rem}
.price-now{color:#f8fafc; font-weight:700}
.price-old{color:var(--muted); text-decoration:line-through; text-decoration-thickness:1.5px; font-weight:500; font-size:.92em; margin-inline-start:8px}
.coupon{
  margin-top:14px; display:grid; gap:8px;
}
.coupon-row{
  display:flex; gap:8px; align-items:stretch;
}
.coupon-row .field{flex:1; margin:0}
.coupon-row input{
  width:100%; min-height:50px; font-size:16px; letter-spacing:.02em;
}
.btn-coupon{
  flex:0 0 auto; min-width:96px; min-height:50px; padding:0 14px;
  border-radius:14px; border:1px solid rgba(81,181,178,.35);
  background:rgba(81,181,178,.12); color:#e8f7f6; font:inherit; font-weight:600;
  cursor:pointer; touch-action:manipulation;
  transition: transform 140ms var(--ease-out), opacity 160ms var(--ease-out), border-color 160ms var(--ease-out);
}
.btn-coupon:active{transform:scale(0.97)}
@media (hover:hover) and (pointer:fine){
  .btn-coupon:hover{border-color:rgba(91,141,239,.55)}
}
.coupon-msg{
  margin:0; font-size:.84rem; color:var(--lm-teal); min-height:1.2em;
  opacity:0; transform:translateY(4px);
  transition: opacity 180ms var(--ease-out), transform 180ms var(--ease-out);
}
.coupon-msg.show{opacity:1; transform:translateY(0)}
.coupon-msg.is-err{color:#fca5a5}
@media (prefers-reduced-motion:reduce){
  .coupon-msg{transition:none; transform:none}
}
.summary{margin:0 0 14px; padding:0; list-style:none; display:grid; gap:8px}
.summary li{display:flex; justify-content:space-between; gap:12px; font-size:.9rem; color:var(--muted)}
.summary b{color:#f8fafc; font-weight:600; text-align:left}
.foot{text-align:center; color:var(--muted); font-size:.78rem}
.loading{
  position:absolute; inset:0; display:none; place-items:center;
  background:rgba(5,7,12,.62); backdrop-filter:blur(4px);
}
.loading.on{display:grid}
.spinner{
  width:34px; height:34px; border-radius:50%;
  border:3px solid rgba(81,181,178,.2); border-top-color:var(--lm-teal);
  animation: spin 700ms linear infinite;
}
@keyframes spin{to{transform:rotate(360deg)}}
@media (prefers-reduced-motion:reduce){.spinner{animation:none; border-top-color:var(--lm-teal)}}
</style>
</head>
<body>
<div class="shell">
  <div class="brand">
    <div class="brand-mark">
      <img src="<?= htmlspecialchars($logo, ENT_QUOTES, 'UTF-8') ?>" alt="LearnMax" width="36" height="36">
      <div>
        <strong>LearnMax Academy</strong>
        <span><?= htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8') ?></span>
      </div>
    </div>
    <span class="tag" dir="ltr">Inside The Book</span>
  </div>
  <div class="progress" aria-hidden="true"><i id="bar"></i></div>
  <div class="stage">
    <div class="card" id="card">
      <div class="loading" id="loading"><div class="spinner" aria-label="در حال بارگذاری"></div></div>

      <section class="step is-active" data-step="0">
        <p class="eyebrow">وبینار معلمان</p>
        <h1><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h1>
        <p class="lead">چند سؤال کوتاه، بعد پرداخت امن، و دسترسی اتاق آنلاین برایتان فعال می‌شود.</p>
        <div class="actions"><button type="button" class="btn btn-primary" data-next>شروع ثبت‌نام</button></div>
      </section>

      <section class="step" data-step="1">
        <p class="eyebrow">۱ از ۸</p>
        <h1>نام شما چیست؟</h1>
        <p class="lead">فقط نام کوچک کافی است.</p>
        <label class="label" for="first_name">نام</label>
        <div class="field"><input id="first_name" name="first_name" autocomplete="given-name" inputmode="text" maxlength="50"></div>
        <p class="err" data-err></p>
        <div class="actions">
          <button type="button" class="btn btn-ghost" data-back>قبلی</button>
          <button type="button" class="btn btn-primary" data-next>ادامه</button>
        </div>
      </section>

      <section class="step" data-step="2">
        <p class="eyebrow">۲ از ۸</p>
        <h1>نام خانوادگی؟</h1>
        <label class="label" for="last_name">نام خانوادگی</label>
        <div class="field"><input id="last_name" name="last_name" autocomplete="family-name" maxlength="50"></div>
        <p class="err" data-err></p>
        <div class="actions">
          <button type="button" class="btn btn-ghost" data-back>قبلی</button>
          <button type="button" class="btn btn-primary" data-next>ادامه</button>
        </div>
      </section>

      <section class="step" data-step="3">
        <p class="eyebrow">۳ از ۸</p>
        <h1>شماره موبایل</h1>
        <p class="lead">برای پیامک اطلاعات ورود به اتاق استفاده می‌شود.</p>
        <label class="label" for="phone">موبایل</label>
        <div class="field"><input id="phone" name="phone" autocomplete="tel" inputmode="numeric" maxlength="11" placeholder="09xxxxxxxxx" dir="ltr"></div>
        <p class="err" data-err></p>
        <div class="actions">
          <button type="button" class="btn btn-ghost" data-back>قبلی</button>
          <button type="button" class="btn btn-primary" data-next>ادامه</button>
        </div>
      </section>

      <section class="step" data-step="4">
        <p class="eyebrow">۴ از ۸</p>
        <h1>کد ملی</h1>
        <label class="label" for="national_id">کد ملی</label>
        <div class="field"><input id="national_id" name="national_id" inputmode="numeric" maxlength="10" dir="ltr"></div>
        <p class="err" data-err></p>
        <div class="actions">
          <button type="button" class="btn btn-ghost" data-back>قبلی</button>
          <button type="button" class="btn btn-primary" data-next>ادامه</button>
        </div>
      </section>

      <section class="step" data-step="5">
        <p class="eyebrow">۵ از ۸</p>
        <h1>تاریخ تولد</h1>
        <label class="label">سال / ماه / روز</label>
        <div class="row3">
          <div class="field">
            <select id="birth_year" aria-label="سال">
              <option value="">سال</option>
              <?php for ($y = $year_end; $y >= $year_start; $y--): ?>
                <option value="<?= $y ?>"><?= $y ?></option>
              <?php endfor; ?>
            </select>
          </div>
          <div class="field">
            <select id="birth_month" aria-label="ماه">
              <option value="">ماه</option>
              <?php for ($m = 1; $m <= 12; $m++): ?>
                <option value="<?= $m ?>"><?= $m ?></option>
              <?php endfor; ?>
            </select>
          </div>
          <div class="field">
            <select id="birth_day" aria-label="روز">
              <option value="">روز</option>
              <?php for ($d = 1; $d <= 31; $d++): ?>
                <option value="<?= $d ?>"><?= $d ?></option>
              <?php endfor; ?>
            </select>
          </div>
        </div>
        <p class="err" data-err></p>
        <div class="actions">
          <button type="button" class="btn btn-ghost" data-back>قبلی</button>
          <button type="button" class="btn btn-primary" data-next>ادامه</button>
        </div>
      </section>

      <section class="step" data-step="6">
        <p class="eyebrow">۶ از ۸</p>
        <h1>سابقه تدریس</h1>
        <p class="lead">چند سال سابقه دارید؟ عدد بنویسید.</p>
        <label class="label" for="teaching_years">سال</label>
        <div class="field"><input id="teaching_years" name="teaching_years" inputmode="numeric" maxlength="2" placeholder="مثلاً ۵" dir="ltr"></div>
        <p class="err" data-err></p>
        <div class="actions">
          <button type="button" class="btn btn-ghost" data-back>قبلی</button>
          <button type="button" class="btn btn-primary" data-next>ادامه</button>
        </div>
      </section>

      <section class="step" data-step="7">
        <p class="eyebrow">۷ از ۸</p>
        <h1>گروه سنی ترجیحی</h1>
        <p class="lead">می‌توانید چند مورد را انتخاب کنید.</p>
        <div class="chips" id="age_chips" role="group" aria-label="گروه سنی ترجیحی برای تدریس">
          <?php foreach ($age_groups as $k => $label): ?>
            <button type="button" class="chip" data-age="<?= htmlspecialchars($k, ENT_QUOTES, 'UTF-8') ?>" aria-pressed="false">
              <span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
              <span class="tick" aria-hidden="true">✓</span>
            </button>
          <?php endforeach; ?>
        </div>
        <p class="hint">حداقل یک مورد را انتخاب کنید.</p>
        <p class="err" data-err></p>
        <div class="actions">
          <button type="button" class="btn btn-ghost" data-back>قبلی</button>
          <button type="button" class="btn btn-primary" data-next>ادامه</button>
        </div>
      </section>

      <section class="step" data-step="8">
        <p class="eyebrow">۸ از ۸ · اختیاری</p>
        <h1>طریقه آشنایی</h1>
        <p class="lead">اگر دوست دارید بگویید از کجا با ما آشنا شدید. می‌توانید رد شوید.</p>
        <label class="label" for="referral">توضیح</label>
        <div class="field"><textarea id="referral" name="referral" maxlength="240" placeholder="اینستاگرام، معرفی دوستان، ..."></textarea></div>
        <p class="err" data-err></p>
        <div class="actions">
          <button type="button" class="btn btn-ghost" data-back>قبلی</button>
          <button type="button" class="btn btn-primary" data-next>مشاهده مبلغ</button>
        </div>
      </section>

      <section class="step" data-step="9">
        <p class="eyebrow">پرداخت</p>
        <h1>تایید و پرداخت</h1>
        <p class="lead">اگر اطلاعات درست است، پرداخت را شروع کنید.</p>
        <ul class="summary" id="summary"></ul>
        <div class="paybox">
          <div class="line total">
            <span>مبلغ قابل پرداخت</span>
            <strong>
              <span class="price-now" id="sumAmount"><?= htmlspecialchars($amount_label, ENT_QUOTES, 'UTF-8') ?></span><span class="price-old" id="sumList" <?= $has_discount ? '' : 'hidden' ?>><?= htmlspecialchars($list_price_label, ENT_QUOTES, 'UTF-8') ?></span>
            </strong>
          </div>
          <div class="coupon">
            <label class="label" for="discount_code">کد تخفیف</label>
            <div class="coupon-row">
              <div class="field"><input id="discount_code" name="discount_code" type="text" inputmode="text" autocomplete="off" maxlength="32" placeholder="مثلاً LearnMax20" style="font-size:16px"></div>
              <button type="button" class="btn-coupon" id="applyCodeBtn">اعمال</button>
            </div>
            <p class="coupon-msg" id="couponMsg" aria-live="polite"></p>
          </div>
        </div>
        <p class="err" data-err></p>
        <div class="actions">
          <button type="button" class="btn btn-ghost" data-back>قبلی</button>
          <button type="button" class="btn btn-primary" id="payBtn">پرداخت</button>
        </div>
      </section>
    </div>
  </div>
  <p class="foot">پرداخت امن از طریق زیبال · LearnMax Academy</p>
</div>
<script>
(() => {
  const TOTAL = 9;
  let step = 0;
  let token = '';
  let busy = false;
  const bar = document.getElementById('bar');
  const loading = document.getElementById('loading');
  const steps = [...document.querySelectorAll('.step')];
  const ageLabels = <?= json_encode($age_groups, JSON_UNESCAPED_UNICODE) ?>;
  const ageOrder = Object.keys(ageLabels);

  const state = {
    first_name:'', last_name:'', phone:'', national_id:'',
    birth_date:'', teaching_years:'', age_groups:[], referral:'',
    discount_code:''
  };

  function setCouponMsg(msg, isErr){
    const el = document.getElementById('couponMsg');
    if (!el) return;
    el.textContent = msg || '';
    el.classList.toggle('is-err', !!isErr);
    el.classList.toggle('show', !!msg);
  }

  function updatePrice(reg, listLabel){
    if (!reg) return;
    document.getElementById('sumAmount').textContent = reg.amount_label || '';
    const listEl = document.getElementById('sumList');
    if (listEl) {
      const label = listLabel || reg.list_price_label || '';
      listEl.textContent = label;
      const show = !!(reg.has_discount && label);
      if (show) listEl.removeAttribute('hidden');
      else listEl.setAttribute('hidden', '');
    }
    state.discount_code = reg.discount_code || '';
    const input = document.getElementById('discount_code');
    if (input && state.discount_code && input.value.trim() === '') {
      input.value = state.discount_code;
    }
  }

  function setBusy(on){
    busy = !!on;
    loading.classList.toggle('on', busy);
  }

  function selectedAges(){
    return [...document.querySelectorAll('.chip.is-on')].map(el => el.dataset.age);
  }

  function syncChips(){
    document.querySelectorAll('.chip').forEach(btn => {
      const on = state.age_groups.includes(btn.dataset.age);
      btn.classList.toggle('is-on', on);
      btn.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
  }

  function showStep(n){
    step = Math.max(0, Math.min(TOTAL, n));
    steps.forEach(s => s.classList.toggle('is-active', Number(s.dataset.step) === step));
    const pct = step === 0 ? 6 : Math.round((step / TOTAL) * 100);
    bar.style.width = pct + '%';
    const active = steps.find(s => Number(s.dataset.step) === step);
    const err = active && active.querySelector('[data-err]');
    if (err){ err.textContent=''; err.classList.remove('show'); }
    if (step === 7) syncChips();
    if (step === 9) renderSummary();
    const focusable = active && active.querySelector('input,select,textarea,button.chip');
    if (focusable) setTimeout(() => focusable.focus(), 220);
  }

  function activeErr(msg){
    const active = steps.find(s => Number(s.dataset.step) === step);
    const err = active && active.querySelector('[data-err]');
    if (!err) return;
    err.textContent = msg || '';
    err.classList.toggle('show', !!msg);
  }

  function nationalOk(code){
    if (!/^\d{10}$/.test(code)) return false;
    if (/^(\d)\1{9}$/.test(code)) return false;
    let sum = 0;
    for (let i=0;i<9;i++) sum += Number(code[i]) * (10-i);
    const r = sum % 11;
    const c = Number(code[9]);
    return (r < 2 && c === r) || (r >= 2 && c === 11 - r);
  }

  function readStep(){
    if (step === 1) {
      state.first_name = (document.getElementById('first_name').value || '').trim();
      if (state.first_name.length < 2) throw new Error('نام را وارد کنید.');
    }
    if (step === 2) {
      state.last_name = (document.getElementById('last_name').value || '').trim();
      if (state.last_name.length < 2) throw new Error('نام خانوادگی را وارد کنید.');
    }
    if (step === 3) {
      state.phone = (document.getElementById('phone').value || '').replace(/\D+/g,'');
      if (!/^09\d{9}$/.test(state.phone)) throw new Error('موبایل را به‌صورت 09xxxxxxxxx وارد کنید.');
    }
    if (step === 4) {
      state.national_id = (document.getElementById('national_id').value || '').replace(/\D+/g,'');
      if (!nationalOk(state.national_id)) throw new Error('کد ملی معتبر نیست.');
    }
    if (step === 5) {
      const y = document.getElementById('birth_year').value;
      const m = document.getElementById('birth_month').value;
      const d = document.getElementById('birth_day').value;
      if (!y || !m || !d) throw new Error('تاریخ تولد را کامل انتخاب کنید.');
      state.birth_date = y + '/' + m + '/' + d;
    }
    if (step === 6) {
      const v = (document.getElementById('teaching_years').value || '').trim();
      if (!/^\d{1,2}$/.test(v) || Number(v) > 60) throw new Error('سابقه تدریس را عددی بین ۰ تا ۶۰ وارد کنید.');
      state.teaching_years = String(Number(v));
    }
    if (step === 7) {
      const picked = selectedAges();
      if (!picked.length) throw new Error('حداقل یک گروه سنی را انتخاب کنید.');
      state.age_groups = ageOrder.filter(k => picked.includes(k));
    }
    if (step === 8) {
      state.referral = (document.getElementById('referral').value || '').trim();
    }
  }

  function renderSummary(){
    const el = document.getElementById('summary');
    const ageText = state.age_groups.map(k => ageLabels[k] || k).join('، ');
    const rows = [
      ['نام', state.first_name + ' ' + state.last_name],
      ['موبایل', state.phone],
      ['کد ملی', state.national_id],
      ['تاریخ تولد', state.birth_date],
      ['سابقه تدریس', state.teaching_years + ' سال'],
      ['گروه سنی', ageText],
    ];
    if (state.referral) rows.push(['آشنایی', state.referral]);
    el.innerHTML = rows.map(([k,v]) => `<li><span>${k}</span><b>${v}</b></li>`).join('');
  }

  async function api(action, body={}){
    const res = await fetch('./api.php', {
      method:'POST',
      headers:{'Content-Type':'application/json'},
      body: JSON.stringify(Object.assign({action}, body))
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.ok) throw new Error(data.message || 'خطا در ارتباط با سرور');
    return data;
  }

  async function ensureBoot(){
    if (token) return;
    setBusy(true);
    try {
      const data = await api('boot');
      token = data.registration.token;
    } finally {
      setBusy(false);
    }
  }

  async function goNext(){
    if (busy) return;
    try {
      activeErr('');
      if (step === 0) {
        await ensureBoot();
        showStep(1);
        return;
      }
      readStep();
      if (step === 8) {
        setBusy(true);
        const payload = Object.assign({token}, state, {
          age_group: state.age_groups.join(',')
        });
        const data = await api('save', payload);
        updatePrice(data.registration, data.list_price_label);
        setCouponMsg('');
        setBusy(false);
        showStep(9);
        return;
      }
      showStep(step + 1);
    } catch (e) {
      setBusy(false);
      activeErr(e.message || 'خطا');
    }
  }

  function goBack(){
    if (busy) return;
    if (step > 0) showStep(step - 1);
  }

  async function applyCode(){
    if (busy) return;
    try {
      activeErr('');
      setCouponMsg('');
      await ensureBoot();
      setBusy(true);
      const code = (document.getElementById('discount_code').value || '').trim();
      const data = await api('apply_code', {token, discount_code: code});
      updatePrice(data.registration, data.list_price_label);
      setCouponMsg(data.message || (code ? 'کد اعمال شد.' : 'کد برداشته شد.'), false);
    } catch (e) {
      setCouponMsg(e.message || 'اعمال کد ناموفق بود.', true);
    } finally {
      setBusy(false);
    }
  }

  async function pay(){
    if (busy) return;
    try {
      activeErr('');
      setBusy(true);
      const data = await api('pay', {token});
      window.location.href = data.payment.start_url;
    } catch (e) {
      setBusy(false);
      activeErr(e.message || 'شروع پرداخت ناموفق بود.');
    }
  }

  document.querySelectorAll('[data-next]').forEach(btn => btn.addEventListener('click', goNext));
  document.querySelectorAll('[data-back]').forEach(btn => btn.addEventListener('click', goBack));
  document.getElementById('payBtn').addEventListener('click', pay);
  document.getElementById('applyCodeBtn').addEventListener('click', applyCode);
  document.getElementById('discount_code').addEventListener('keydown', (ev) => {
    if (ev.key === 'Enter') { ev.preventDefault(); applyCode(); }
  });
  document.querySelectorAll('.chip').forEach(btn => {
    btn.addEventListener('click', () => {
      btn.classList.toggle('is-on');
      btn.setAttribute('aria-pressed', btn.classList.contains('is-on') ? 'true' : 'false');
      state.age_groups = ageOrder.filter(k => selectedAges().includes(k));
      activeErr('');
    });
  });

  ['first_name','last_name','phone','national_id','teaching_years','referral'].forEach(id => {
    const el = document.getElementById(id);
    if (!el) return;
    el.addEventListener('keydown', (ev) => {
      if (ev.key === 'Enter' && id !== 'referral') { ev.preventDefault(); goNext(); }
    });
  });

  showStep(0);
})();
</script>
</body>
</html>
