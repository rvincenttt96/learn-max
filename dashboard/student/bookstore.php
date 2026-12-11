<?php
$title = 'Book Store';
$current_page = 'bookstore.php';
require_once 'layout.php';
require_once '../../includes/bookstore.php';
require_once '../../includes/bookstore-internal.php';
require_once '../../includes/zibal.php';

// Self-healing auto-inquiry for any unfinished Zibal bookstore session
try {
    $st_u = $pdo->prepare('SELECT id, full_name, username, phone FROM users WHERE id = ? LIMIT 1');
    $st_u->execute([(int)$user_id]);
    $stu_row = $st_u->fetch(PDO::FETCH_ASSOC) ?: ['id' => $user_id, 'full_name' => $display_name, 'username' => $username, 'phone' => ''];
    zibal_reconcile_student_bookstore_orders($pdo, (int)$user_id, $stu_row);
} catch (Throwable $e) {
    // non-fatal
}

$catalog = bs_student_priced_catalog($pdo);
$postage_fee = bookstore_postage_fee(); // 200,000 Tomans
$orders = bs_student_orders($pdo, (string)$username, (int)$user_id);

$suggested_pkg = '';
$requested_pkg = trim((string)($_GET['pkg'] ?? ''));
if ($requested_pkg !== '' && isset($catalog[$requested_pkg])) {
    $suggested_pkg = $requested_pkg;
} else {
    $sug = bs_student_next_book_suggestion($pdo, (int)$user_id, (string)$username);
    if ($sug && !empty($sug['next_package']) && isset($catalog[$sug['next_package']])) {
        $suggested_pkg = (string)$sug['next_package'];
    }
}

function student_bookstore_badge_class(string $status): string
{
    if ($status === 'awaiting_stock' || $status === 'ordered_supplier' || $status === 'awaiting_receipt') {
        return 'is-wait';
    }
    if ($status === 'returned' || $status === 'cancelled') {
        return 'is-off';
    }
    return 'is-ok';
}

function student_bookstore_render_order(array $order): void
{
    $status = (string)($order['status'] ?? '');
    $statusLabel = (string)($order['status_label'] ?? bs_order_status_label($status));
    $tracking = (string)($order['tracking_code'] ?? '');
    $pickupCode = (string)($order['pickup_code'] ?? '');
    $items = is_array($order['items'] ?? null) ? $order['items'] : [];
    $isActivePickup = !in_array($status, ['delivered', 'returned'], true) && $pickupCode !== '';
    ?>
    <article class="bookstore-order" id="order-<?= htmlspecialchars($tracking, ENT_QUOTES, 'UTF-8') ?>">
        <div class="bookstore-order-head">
            <h3><?= htmlspecialchars((string)($order['title'] ?? 'سفارش کتاب'), ENT_QUOTES, 'UTF-8') ?></h3>
            <span class="bookstore-badge <?= student_bookstore_badge_class($status) ?>"><?= htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <?php if ($pickupCode !== ''): ?>
            <div class="bs-pickup-box <?= $isActivePickup ? 'is-active' : 'is-used' ?>">
                <div class="bs-pickup-label"><?= $isActivePickup ? 'کد ۵ رقمی تحویل کتاب (ارائه به پذیرش):' : 'کد تحویل ۵ رقمی:' ?></div>
                <bdi class="bs-pickup-code" dir="ltr"><?= htmlspecialchars($pickupCode, ENT_QUOTES, 'UTF-8') ?></bdi>
            </div>
        <?php endif; ?>
        <p class="bookstore-meta">
            کد سفارش: <bdi dir="ltr"><?= htmlspecialchars($tracking !== '' ? $tracking : '—', ENT_QUOTES, 'UTF-8') ?></bdi><br>
            تحویل: <?= htmlspecialchars((string)($order['delivery_label'] ?? ''), ENT_QUOTES, 'UTF-8') ?><br>
            کتاب‌ها: <span class="bs-num"><?= htmlspecialchars((string)($order['sell_total_label'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></span><br>
            هزینه پست: <span class="bs-num"><?= htmlspecialchars((string)($order['postage_label'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></span><br>
            جمع پرداختی: <span class="bs-num"><?= htmlspecialchars((string)($order['grand_total_label'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></span>
            <?php if (!empty($order['delivered_at'])): ?>
                <br>زمان تحویل: <bdi dir="ltr"><?= htmlspecialchars((string)$order['delivered_at'], ENT_QUOTES, 'UTF-8') ?></bdi>
            <?php elseif (!empty($order['created_at'])): ?>
                <br><bdi dir="ltr"><?= htmlspecialchars((string)$order['created_at'], ENT_QUOTES, 'UTF-8') ?></bdi>
            <?php endif; ?>
        </p>
        <?php if ($items): ?>
            <ul class="bookstore-items">
                <?php foreach ($items as $item): ?>
                    <li dir="ltr"><?= htmlspecialchars((string)($item['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </article>
    <?php
}
?>
<link href="../../assets/css/student/student-bookstore.css?v=bs4" rel="stylesheet">
<style>
.bs-num { font-variant-numeric: tabular-nums; }
.bs-pickup-box {
    display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;
    margin: 10px 0 12px; padding: 10px 14px; border-radius: 12px;
    background: rgba(16, 185, 129, 0.14); border: 1px dashed rgba(52, 211, 153, 0.55);
}
.bs-pickup-box.is-used {
    background: rgba(148, 163, 184, 0.1); border-color: rgba(148, 163, 184, 0.3); opacity: 0.8;
}
.bs-pickup-label { font-size: 0.82rem; color: #e2e8f0; }
.bs-pickup-code {
    font-size: 1.25rem; font-weight: 800; letter-spacing: 0.22em; color: #34d399;
    font-variant-numeric: tabular-nums; padding: 2px 10px; border-radius: 8px;
    background: rgba(0, 0, 0, 0.28);
}
.bs-pickup-box.is-used .bs-pickup-code { color: #cbd5e1; }
.bs-avail-pill {
    font-size: 0.72rem; font-weight: 600; padding: 2px 8px; border-radius: 999px; white-space: nowrap;
}
.bs-avail-pill.is-now {
    background: rgba(16, 185, 129, 0.16); color: #6ee7b7; border: 1px solid rgba(52, 211, 153, 0.32);
}
.bs-avail-pill.is-48h {
    background: rgba(245, 158, 11, 0.16); color: #fcd34d; border: 1px solid rgba(251, 191, 36, 0.32);
}
.bookstore-book-main {
    display: flex; flex-direction: column; gap: 4px; flex: 1 1 auto; min-width: 0; align-items: flex-start;
}
</style>

<div class="bookstore-page">
    <section class="bookstore-pay">
        <h2>خرید آنلاین کتاب</h2>
        <p class="bookstore-lead">سطح کلاس و کتاب‌های مورد نیازتان را انتخاب کنید و مستقیم از طریق درگاه پرداخت آنلاین زیبال پرداخت کنید. نیازی به کارت‌به‌کارت یا ارسال عکس رسید نیست.</p>
        <dl>
            <dt>تحویل از آموزشگاه</dt>
            <dd>رایگان (فقط مبلغ کتاب‌ها)</dd>
            <dt>ارسال با پست</dt>
            <dd><?= htmlspecialchars(bookstore_format_toman($postage_fee), ENT_QUOTES, 'UTF-8') ?></dd>
        </dl>
    </section>

    <div class="bookstore-grid">
        <section class="bookstore-panel" aria-labelledby="bookstoreFormTitle">
            <h2 id="bookstoreFormTitle">فرم سفارش آنلاین</h2>
            <div class="bookstore-steps" aria-hidden="true">
                <span class="bookstore-step is-on" data-step="1">۱. سطح</span>
                <span class="bookstore-step" data-step="2">۲. کتاب‌ها</span>
                <span class="bookstore-step" data-step="3">۳. تحویل و پرداخت</span>
            </div>
            <label for="bookstorePackageSelect">سطح کلاس</label>
            <?php if ($suggested_pkg !== ''): ?>
                <div style="margin:0 0 8px;padding:7px 12px;border-radius:10px;background:rgba(16,185,129,0.14);border:1px solid rgba(52,211,153,0.38);color:#6ee7b7;font-size:0.8rem;font-weight:700;">
                    پیشنهاد خودکار بر اساس سطح ترم بعد شما: <bdi dir="ltr"><?= htmlspecialchars($suggested_pkg, ENT_QUOTES, 'UTF-8') ?></bdi>
                </div>
            <?php endif; ?>
            <select id="bookstorePackageSelect">
                <option value="">انتخاب کنید</option>
                <?php foreach ($catalog as $package_code => $package_meta): ?>
                    <option value="<?= htmlspecialchars($package_code, ENT_QUOTES, 'UTF-8') ?>"<?= ($suggested_pkg === $package_code) ? ' selected' : '' ?>><?= htmlspecialchars($package_meta['title'], ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
            </select>
            <div class="bookstore-mode" id="bookstoreMode" hidden>
                <button type="button" class="bookstore-mode-btn is-active" data-mode="all" id="bookstoreModeAll">همه کتاب‌ها</button>
                <button type="button" class="bookstore-mode-btn" data-mode="custom" id="bookstoreModeCustom">فقط بعضی‌ها</button>
            </div>
            <div class="bookstore-books" id="bookstoreBooks" hidden>
                <span class="bookstore-books-label">کتاب‌ها و قیمت فروش</span>
                <div id="bookstoreBookList"></div>
            </div>
            <div class="bookstore-total is-soft" id="bookstoreBooksTotal" hidden>
                <span>جمع کتاب‌ها</span>
                <strong id="bookstoreBooksTotalValue">—</strong>
            </div>
            <div class="bookstore-total is-soft" id="bookstorePostage" hidden>
                <span>هزینه پست</span>
                <strong id="bookstorePostageValue">—</strong>
            </div>
            <div class="bookstore-total is-soft" id="bookstoreGatewayFee" hidden>
                <span>کارمزد درگاه بانکی زیبال</span>
                <strong id="bookstoreGatewayFeeValue">—</strong>
            </div>
            <div class="bookstore-total" id="bookstoreTotal" hidden>
                <span>مبلغ نهایی قابل پرداخت آنلاین</span>
                <strong id="bookstoreTotalValue">—</strong>
            </div>
            <div class="bookstore-delivery" id="bookstoreDelivery" hidden>
                <span class="bookstore-books-label">چطور تحویل بگیرید؟</span>
                <div class="bookstore-mode">
                    <button type="button" class="bookstore-mode-btn is-active" data-delivery="pickup" id="bookstoreDeliveryPickup">تحویل از آموزشگاه</button>
                    <button type="button" class="bookstore-mode-btn" data-delivery="post" id="bookstoreDeliveryPost">ارسال با پست (+ ۲۰۰٬۰۰۰ تومان)</button>
                </div>
            </div>
            <div class="bookstore-post-fields" id="bookstorePostFields" hidden>
                <label for="bookstoreAddress">آدرس کامل</label>
                <textarea id="bookstoreAddress" rows="3" placeholder="استان، شهر، خیابان، پلاک، واحد"></textarea>
                <label for="bookstorePostal">کد پستی ده‌رقمی</label>
                <input id="bookstorePostal" class="bookstore-input" dir="ltr" inputmode="numeric" maxlength="10" placeholder="1234567890" autocomplete="postal-code">
            </div>
            <button type="button" class="bookstore-submit" id="bookstoreSubmitBtn" hidden>پرداخت آنلاین با درگاه زیبال</button>
            <p class="bookstore-status" id="bookstoreStatus" hidden></p>
        </section>

        <section class="bookstore-panel" id="history">
            <h2>تاریخچه سفارش‌ها</h2>
            <div class="bookstore-history" id="bookstoreHistory">
                <?php if (!$orders): ?>
                    <div class="bookstore-empty">هنوز سفارشی ندارید. فرم را پر کنید و آنلاین پرداخت کنید تا اینجا دیده شود.</div>
                <?php else: ?>
                    <?php foreach ($orders as $order): ?>
                        <?php student_bookstore_render_order($order); ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>

<script>
(function () {
    var select = document.getElementById('bookstorePackageSelect');
    var submitBtn = document.getElementById('bookstoreSubmitBtn');
    var statusEl = document.getElementById('bookstoreStatus');
    var modeBox = document.getElementById('bookstoreMode');
    var booksBox = document.getElementById('bookstoreBooks');
    var bookList = document.getElementById('bookstoreBookList');
    var modeAll = document.getElementById('bookstoreModeAll');
    var modeCustom = document.getElementById('bookstoreModeCustom');
    var booksTotalBox = document.getElementById('bookstoreBooksTotal');
    var booksTotalValue = document.getElementById('bookstoreBooksTotalValue');
    var postageBox = document.getElementById('bookstorePostage');
    var postageValue = document.getElementById('bookstorePostageValue');
    var gatewayFeeBox = document.getElementById('bookstoreGatewayFee');
    var gatewayFeeValue = document.getElementById('bookstoreGatewayFeeValue');
    var totalBox = document.getElementById('bookstoreTotal');
    var totalValue = document.getElementById('bookstoreTotalValue');
    var pickupBtn = document.getElementById('bookstoreDeliveryPickup');
    var postBtn = document.getElementById('bookstoreDeliveryPost');
    var postFields = document.getElementById('bookstorePostFields');
    var addressEl = document.getElementById('bookstoreAddress');
    var postalEl = document.getElementById('bookstorePostal');
    var deliveryBox = document.getElementById('bookstoreDelivery');
    var catalog = <?= json_encode($catalog, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    var postageFee = <?= (int)$postage_fee ?>;
    var mode = 'all';
    var delivery = 'pickup';
    var root = document.querySelector('.bookstore-page');
    if (!root || !select) return;

    function setStatus(message, kind) {
        if (!statusEl) return;
        statusEl.hidden = !message;
        statusEl.textContent = message || '';
        statusEl.classList.remove('is-ok', 'is-err');
        if (kind) statusEl.classList.add(kind);
    }

    function bookTitle(book) {
        if (typeof book === 'string') return book;
        return (book && book.title) ? book.title : '';
    }

    function formatToman(amount) {
        if (amount === null || amount === undefined || amount === '') return '—';
        return Number(amount).toLocaleString('en-US') + ' تومان';
    }

    function currentBooks() {
        var code = (select && select.value) || '';
        return (catalog[code] && (catalog[code].items || catalog[code].books)) ? (catalog[code].items || catalog[code].books) : [];
    }

    function setDelivery(next) {
        delivery = next === 'post' ? 'post' : 'pickup';
        if (pickupBtn) pickupBtn.classList.toggle('is-active', delivery === 'pickup');
        if (postBtn) postBtn.classList.toggle('is-active', delivery === 'post');
        if (postFields) postFields.hidden = delivery !== 'post';
        setStep((select && select.value) ? 3 : 1);
        updateTotal();
    }

    function digitsOnly(value) {
        return String(value || '').replace(/[۰-۹٠-٩]/g, function (ch) {
            var map = {
                '۰':'0','۱':'1','۲':'2','۳':'3','۴':'4','۵':'5','۶':'6','۷':'7','۸':'8','۹':'9',
                '٠':'0','١':'1','٢':'2','٣':'3','٤':'4','٥':'5','٦':'6','٧':'7','٨':'8','٩':'9'
            };
            return map[ch] || ch;
        }).replace(/\D+/g, '');
    }

    function selectedRows() {
        var books = currentBooks();
        if (mode !== 'custom' || books.length <= 1) {
            return books.slice();
        }
        var picked = [];
        if (!bookList) return picked;
        bookList.querySelectorAll('input[type="checkbox"]:checked').forEach(function (el) {
            for (var i = 0; i < books.length; i++) {
                if (bookTitle(books[i]) === el.value) {
                    picked.push(books[i]);
                    break;
                }
            }
        });
        return picked;
    }

    function selectedBooks() {
        return selectedRows().map(bookTitle).filter(Boolean);
    }

    function calcZibalFee(base) {
        if (!base || base <= 0) return 0;
        var fee = Math.ceil(base / 0.99) - base;
        if (fee < 2000) fee = 2000;
        if (fee > 20000) fee = 20000;
        return fee;
    }

    function updateTotal() {
        var rows = selectedRows();
        var sum = 0;
        var priced = 0;
        rows.forEach(function (book) {
            if (book && book.sell_price != null) {
                sum += Number(book.sell_price) || 0;
                priced++;
            }
        });
        var postage = delivery === 'post' ? (Number(postageFee) || 0) : 0;
        var baseTotal = sum + postage;
        var gwFee = priced ? calcZibalFee(baseTotal) : 0;
        var postageText = delivery === 'post' ? formatToman(postage) : 'رایگان (تحویل از آموزشگاه)';
        if (booksTotalBox) booksTotalBox.hidden = rows.length === 0;
        if (booksTotalValue) booksTotalValue.textContent = priced ? formatToman(sum) : '—';
        if (postageBox) postageBox.hidden = rows.length === 0;
        if (postageValue) postageValue.textContent = postageText;
        if (gatewayFeeBox) gatewayFeeBox.hidden = rows.length === 0 || !priced;
        if (gatewayFeeValue) gatewayFeeValue.textContent = priced ? formatToman(gwFee) : '—';
        if (totalBox) totalBox.hidden = rows.length === 0;
        if (totalValue) totalValue.textContent = priced ? formatToman(baseTotal + gwFee) : '—';
    }

    function syncChecks() {
        if (!bookList) return;
        var custom = mode === 'custom' && currentBooks().length > 1;
        bookList.querySelectorAll('input[type="checkbox"]').forEach(function (el) {
            el.disabled = !custom;
            if (!custom) el.checked = true;
        });
        updateTotal();
    }

    function setMode(next) {
        mode = next === 'custom' ? 'custom' : 'all';
        if (modeAll) modeAll.classList.toggle('is-active', mode === 'all');
        if (modeCustom) modeCustom.classList.toggle('is-active', mode === 'custom');
        syncChecks();
    }

    function setStep(n) {
        root.querySelectorAll('.bookstore-step').forEach(function (el) {
            el.classList.toggle('is-on', Number(el.getAttribute('data-step')) <= n);
        });
    }

    function renderBooks() {
        var books = currentBooks();
        var hasPkg = !!(select && select.value);
        var canChoose = books.length > 1;
        if (modeBox) modeBox.hidden = !canChoose;
        if (booksBox) booksBox.hidden = !hasPkg || books.length === 0;
        if (deliveryBox) deliveryBox.hidden = !hasPkg;
        if (submitBtn) submitBtn.hidden = !hasPkg;
        if (!hasPkg && postFields) postFields.hidden = true;
        setStep(hasPkg ? (delivery === 'post' ? 3 : 2) : 1);
        if (!canChoose) mode = 'all';
        if (!bookList) return;
        bookList.innerHTML = '';
        books.forEach(function (book) {
            var title = bookTitle(book);
            var label = document.createElement('label');
            label.className = 'bookstore-book';
            var input = document.createElement('input');
            input.type = 'checkbox';
            input.name = 'bookstore-book';
            input.value = title;
            input.checked = true;
            var mainWrap = document.createElement('span');
            mainWrap.className = 'bookstore-book-main';
            var titleEl = document.createElement('span');
            titleEl.className = 'bookstore-book-title';
            titleEl.dir = 'ltr';
            titleEl.textContent = title;
            mainWrap.appendChild(titleEl);
            if (book && book.availability_label) {
                var availEl = document.createElement('span');
                availEl.className = 'bs-avail-pill ' + (book.in_stock ? 'is-now' : 'is-48h');
                availEl.textContent = book.availability_label;
                mainWrap.appendChild(availEl);
            }
            var priceEl = document.createElement('span');
            priceEl.className = 'bookstore-book-price bs-num';
            priceEl.textContent = (book && book.sell_label) ? book.sell_label : formatToman(book && book.sell_price);
            label.appendChild(mainWrap);
            label.appendChild(priceEl);
            label.appendChild(input);
            bookList.appendChild(label);
        });
        setMode(canChoose ? mode : 'all');
        updateTotal();
    }

    if (select) select.addEventListener('change', renderBooks);
    if (modeAll) modeAll.addEventListener('click', function () { setMode('all'); });
    if (modeCustom) modeCustom.addEventListener('click', function () { setMode('custom'); });
    if (pickupBtn) pickupBtn.addEventListener('click', function () { setDelivery('pickup'); });
    if (postBtn) postBtn.addEventListener('click', function () { setDelivery('post'); });
    if (bookList) bookList.addEventListener('change', updateTotal);
    renderBooks();
    setDelivery('pickup');

    if (submitBtn) {
        submitBtn.addEventListener('click', function () {
            var packageCode = (select.value || '').trim();
            if (!packageCode) {
                setStatus('لطفاً یک سطح انتخاب کنید.', 'is-err');
                select.focus();
                return;
            }
            var books = selectedBooks();
            if (mode === 'custom' && currentBooks().length > 1 && books.length === 0) {
                setStatus('حداقل یک کتاب را انتخاب کنید.', 'is-err');
                return;
            }
            var address = addressEl ? addressEl.value.trim() : '';
            var postal = digitsOnly(postalEl ? postalEl.value : '');
            if (delivery === 'post') {
                if (address.length < 8) {
                    setStatus('برای ارسال پستی، آدرس کامل را وارد کنید.', 'is-err');
                    if (addressEl) addressEl.focus();
                    return;
                }
                if (!/^\d{10}$/.test(postal)) {
                    setStatus('کد پستی باید ۱۰ رقم باشد.', 'is-err');
                    if (postalEl) postalEl.focus();
                    return;
                }
            }
            submitBtn.disabled = true;
            setStatus('در حال انتقال به درگاه پرداخت زیبال…', '');
            fetch('bookstore-pay.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    package: packageCode,
                    books: books,
                    delivery_type: delivery,
                    address: delivery === 'post' ? address : '',
                    postal_code: delivery === 'post' ? postal : ''
                })
            }).then(function (res) {
                return res.json().then(function (data) {
                    return { ok: res.ok, data: data || {} };
                }).catch(function () {
                    return { ok: false, data: { error: 'پاسخ نامعتبر بود.' } };
                });
            }).then(function (result) {
                if (result.ok && result.data.ok && result.data.redirect_url) {
                    window.location.href = result.data.redirect_url;
                    return;
                }
                setStatus(result.data.error || 'اتصال به درگاه انجام نشد.', 'is-err');
                submitBtn.disabled = false;
            }).catch(function () {
                setStatus('ارتباط با سرور برقرار نشد.', 'is-err');
                submitBtn.disabled = false;
            });
        });
    }
})();
</script>
<?php require_once 'layout-end.php'; ?>
