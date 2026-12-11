(function () {
  var origFetch = window.fetch;
  var active = false;
  var root = null;
  var activeTab = 'orders'; // 'orders' | 'restock' | 'packages' | 'inventory' | 'next_term'
  var orderFilter = 'all';
  var orderSearch = '';
  var invFilter = 'in_stock'; // 'in_stock' | 'all' | 'low' | 'zero'
  var invSearch = '';
  var pkgSearch = '';
  var forecast = null;
  var forecastLoading = false;
  var forecastFilter = 'pending'; // 'pending' | 'all'
  var forecastPkg = '';
  var forecastSelected = {};
  var loading = false;
  var data = {
    books: [],
    orders: [],
    packages: {},
    restock: { pending_order: [], ordered_in_transit: [], low_stock: [] },
    summary: { order_count: 0, books_count: 0, sales_total: 0, buy_total: 0, net_profit: 0, postage_total: 0, pending_pickup: 0, warehouse_copies: 0, warehouse_buy_value: 0, warehouse_sell_value: 0 },
    mm_channel_id: '',
    last_digest_date: '',
    last_supplier_order_at: '',
    last_price_sync_at: ''
  };
  var confirmKey = '';
  var confirmTimer = 0;

  var NAV_BASE = 'w-full flex items-center gap-4 px-5 py-3.5 rounded-2xl transition-colors duration-200 cursor-pointer';
  var NAV_ON = NAV_BASE + ' bg-gradient-to-r from-red-600 to-rose-700 text-white font-medium shadow-[0_0_20px_rgba(25, 56, 184,0.4)] border border-red-400/30';
  var NAV_OFF = NAV_BASE + ' text-slate-400 hover:text-red-300 hover:bg-red-950/20 border border-transparent';
  var ICON_BOOK = '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20"/></svg>';

  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;')
      .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function money(n) {
    return (Math.round(Number(n) || 0)).toLocaleString('en-US');
  }

  function faDigitsToEn(s) {
    var map = { '۰':'0','۱':'1','۲':'2','۳':'3','۴':'4','۵':'5','۶':'6','۷':'7','۸':'8','۹':'9','٠':'0','١':'1','٢':'2','٣':'3','٤':'4','٥':'5','٦':'6','٧':'7','٨':'8','٩':'9' };
    return String(s || '').replace(/[۰-۹٠-٩]/g, function (c) { return map[c] || c; });
  }

  function toast(msg, kind) {
    var host = document.getElementById('gz-bs-toasts');
    if (!host) {
      host = document.createElement('div');
      host.id = 'gz-bs-toasts';
      document.body.appendChild(host);
    }
    var el = document.createElement('div');
    el.className = 'gbs-toast ' + (kind === 'err' ? 'is-err' : 'is-ok');
    el.textContent = msg;
    host.appendChild(el);
    requestAnimationFrame(function () { el.classList.add('is-in'); });
    setTimeout(function () {
      el.classList.remove('is-in');
      setTimeout(function () { if (el.parentNode) el.parentNode.removeChild(el); }, 240);
    }, 3600);
  }

  function bsApi(sub, payload) {
    var body = Object.assign({ sub: sub }, payload || {});
    return origFetch('/german-api.php?action=bs_admin', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify(body)
    }).then(function (res) {
      return res.json().then(function (json) {
        if (!res.ok || !json || json.ok === false) {
          throw new Error((json && (json.error || json.message)) || ('HTTP ' + res.status));
        }
        return json;
      });
    });
  }

  function injectStyles() {
    if (document.getElementById('gz-bs-style')) return;
    var st = document.createElement('style');
    st.id = 'gz-bs-style';
    st.textContent =
      'html.gz-bs-open #root main > :not(#gz-bs-root):not(header):not(#gz-mob-topbar){display:none!important;}' +
      'html:not(.gz-bs-open) #gz-bs-root{display:none!important;}' +
      'html.gz-bs-open aside nav > :not([data-gz-bs-nav="1"]),html.gz-bs-open aside nav button:not([data-gz-bs-nav="1"]),html.gz-bs-open aside nav a:not([data-gz-bs-nav="1"]){background:transparent!important;background-image:none!important;border-color:transparent!important;box-shadow:none!important;color:#94a3b8!important;}' +
      'html.gz-bs-open aside nav > :not([data-gz-bs-nav="1"]) svg,html.gz-bs-open aside nav > :not([data-gz-bs-nav="1"]) div,html.gz-bs-open aside nav > :not([data-gz-bs-nav="1"]) span{background-color:transparent!important;background-image:none!important;box-shadow:none!important;}' +
      'html.gz-bs-open aside nav button[data-gz-bs-nav="1"]{background:linear-gradient(90deg,rgba(81, 181, 178,0.34),rgba(159,18,57,0.16))!important;border:1px solid rgba(244,63,94,0.58)!important;color:#fff!important;box-shadow:0 0 22px rgba(81, 181, 178,0.28)!important;font-weight:700!important;}' +
      '#gz-bs-root{width:100%;max-width:1340px;margin:0 auto;padding:22px 18px 60px;color:#f8fafc;direction:rtl;box-sizing:border-box;--ease-out:cubic-bezier(0.23,1,0.32,1);}' +
      '.gbs-head{display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:14px;margin-bottom:18px;}' +
      '.gbs-head h2{margin:0;font-size:1.38rem;font-weight:800;letter-spacing:-0.01em;}' +
      '.gbs-head p{margin:4px 0 0;color:#94a3b8;font-size:0.84rem;}' +
      '.gbs-acts{display:flex;align-items:center;gap:8px;flex-wrap:wrap;}' +
      '.gbs-btn{border:1px solid rgba(255,255,255,0.12);background:rgba(255,255,255,0.06);color:#f8fafc;border-radius:11px;padding:9px 14px;font-size:0.82rem;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:6px;transition:transform 140ms var(--ease-out),background-color 160ms var(--ease-out),border-color 160ms var(--ease-out);}' +
      '.gbs-btn:active{transform:scale(0.97);}' +
      '.gbs-btn:disabled{opacity:0.55;cursor:not-allowed;}' +
      '.gbs-btn-primary{background:linear-gradient(135deg,#1938B8,#51B5B2);border-color:rgba(251,113,133,0.45);color:#fff;}' +
      '.gbs-btn-green{background:rgba(16,185,129,0.18);border-color:rgba(52,211,153,0.45);color:#6ee7b7;}' +
      '.gbs-btn-blue{background:rgba(59,130,246,0.18);border-color:rgba(96,165,250,0.45);color:#93c5fd;}' +
      '.gbs-btn-warn{background:rgba(245,158,11,0.16);border-color:rgba(251,191,36,0.42);color:#fde68a;}' +
      '.gbs-btn-danger{background:rgba(239,68,68,0.16);border-color:rgba(248,113,113,0.42);color:#7DD3D1;}' +
      '.gbs-btn-sm{padding:6px 10px;font-size:0.76rem;border-radius:9px;}' +
      '.gbs-verify-bar{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;padding:14px 18px;border-radius:16px;margin-bottom:18px;background:linear-gradient(135deg,rgba(16,185,129,0.14),rgba(15,23,42,0.88));border:1px solid rgba(52,211,153,0.36);box-shadow:inset 0 1px 0 rgba(255,255,255,0.08);}' +
      '.gbs-verify-title{font-size:0.9rem;font-weight:800;color:#ecfdf5;}' +
      '.gbs-verify-sub{font-size:0.78rem;color:#94a3b8;margin-top:2px;}' +
      '.gbs-verify-form{display:flex;align-items:center;gap:8px;flex-wrap:wrap;}' +
      '.gbs-code-input{width:168px;height:42px;border-radius:11px;border:1px solid rgba(52,211,153,0.45);background:#0b0f19;color:#34d399;font-size:1.25rem;font-weight:800;letter-spacing:0.24em;text-align:center;font-variant-numeric:tabular-nums;outline:none;padding:0 10px;}' +
      '.gbs-code-input:focus{border-color:#34d399;box-shadow:0 0 0 3px rgba(16,185,129,0.22);}' +
      '.gbs-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px;margin-bottom:18px;}' +
      '.gbs-kpi{background:rgba(15,23,42,0.72);border:1px solid rgba(255,255,255,0.09);box-shadow:inset 0 1px 0 rgba(255,255,255,0.08);border-radius:16px;padding:15px 17px;}' +
      '.gbs-kpi small{display:block;color:#94a3b8;font-size:0.77rem;margin-bottom:5px;}' +
      '.gbs-kpi strong{display:block;font-size:1.22rem;font-weight:800;font-variant-numeric:tabular-nums;}' +
      '.gbs-kpi .gbs-sub{margin-top:5px;font-size:0.75rem;color:#cbd5e1;font-variant-numeric:tabular-nums;}' +
      '.gbs-tabs{display:flex;gap:6px;flex-wrap:wrap;background:#0b0f19;border:1px solid rgba(255,255,255,0.1);border-radius:14px;padding:5px;margin-bottom:16px;}' +
      '.gbs-tab{border:none;background:transparent;color:#94a3b8;border-radius:10px;padding:9px 16px;font-size:0.84rem;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:8px;transition:transform 140ms var(--ease-out),background-color 160ms var(--ease-out),color 160ms var(--ease-out);}' +
      '.gbs-tab:active{transform:scale(0.97);}' +
      '.gbs-tab.is-on{background:linear-gradient(135deg,#1938B8,#51B5B2);color:#fff;}' +
      '.gbs-pill-cnt{background:rgba(255,255,255,0.16);color:#fff;font-size:0.72rem;padding:1px 7px;border-radius:999px;font-variant-numeric:tabular-nums;}' +
      '.gbs-card{background:rgba(15,23,42,0.66);border:1px solid rgba(255,255,255,0.09);box-shadow:inset 0 1px 0 rgba(255,255,255,0.07);border-radius:18px;padding:16px 18px;margin-bottom:16px;}' +
      '.gbs-toolbar{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px;}' +
      '.gbs-chips{display:flex;gap:6px;flex-wrap:wrap;}' +
      '.gbs-chip{border:1px solid rgba(255,255,255,0.12);background:rgba(255,255,255,0.04);color:#cbd5e1;border-radius:999px;padding:6px 12px;font-size:0.76rem;font-weight:700;cursor:pointer;transition:transform 120ms var(--ease-out),background-color 150ms var(--ease-out),border-color 150ms var(--ease-out);}' +
      '.gbs-chip:active{transform:scale(0.97);}' +
      '.gbs-chip.is-on{background:rgba(81, 181, 178,0.22);border-color:rgba(251,113,133,0.55);color:#fff;}' +
      '.gbs-search{background:#0b0f19;border:1px solid rgba(255,255,255,0.14);color:#f8fafc;border-radius:11px;padding:8px 12px;font-size:0.83rem;min-width:220px;max-width:100%;box-sizing:border-box;}' +
      '.gbs-tbl-wrap{overflow-x:auto;-webkit-overflow-scrolling:touch;}' +
      '.gbs-tbl{width:100%;border-collapse:collapse;font-size:0.83rem;font-variant-numeric:tabular-nums;}' +
      '.gbs-tbl th,.gbs-tbl td{padding:10px 8px;border-bottom:1px solid rgba(255,255,255,0.07);text-align:right;vertical-align:middle;}' +
      '.gbs-tbl th{color:#94a3b8;font-weight:600;font-size:0.76rem;white-space:nowrap;}' +
      '.gbs-badge{display:inline-flex;align-items:center;padding:3px 9px;border-radius:999px;font-size:0.73rem;font-weight:700;white-space:nowrap;}' +
      '.gbs-badge.is-ready{background:rgba(16,185,129,0.18);color:#6ee7b7;border:1px solid rgba(52,211,153,0.35);}' +
      '.gbs-badge.is-wait{background:rgba(245,158,11,0.18);color:#fcd34d;border:1px solid rgba(251,191,36,0.35);}' +
      '.gbs-badge.is-ordered{background:rgba(59,130,246,0.18);color:#93c5fd;border:1px solid rgba(96,165,250,0.35);}' +
      '.gbs-badge.is-done{background:rgba(148,163,184,0.16);color:#e2e8f0;border:1px solid rgba(148,163,184,0.32);}' +
      '.gbs-badge.is-ret{background:rgba(239,68,68,0.16);color:#7DD3D1;border:1px solid rgba(248,113,113,0.35);}' +
      '.gbs-code-pill{display:inline-block;padding:3px 9px;border-radius:8px;background:rgba(16,185,129,0.14);border:1px dashed rgba(52,211,153,0.45);color:#34d399;font-weight:800;letter-spacing:0.14em;font-variant-numeric:tabular-nums;}' +
      '.gbs-stepper{display:inline-flex;align-items:center;gap:6px;background:#0b0f19;border:1px solid rgba(255,255,255,0.12);border-radius:10px;padding:3px;}' +
      '.gbs-step-btn{width:28px;height:28px;border:none;border-radius:7px;background:rgba(255,255,255,0.08);color:#fff;font-size:1rem;font-weight:800;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;transition:transform 110ms var(--ease-out),background-color 140ms var(--ease-out);}' +
      '.gbs-step-btn:active{transform:scale(0.92);}' +
      '.gbs-step-val{min-width:30px;text-align:center;font-weight:800;font-variant-numeric:tabular-nums;}' +
      '.gbs-empty{text-align:center;color:#94a3b8;padding:28px 12px;font-size:0.86rem;}' +
      '.gbs-modal-bg{position:fixed;inset:0;background:rgba(2,6,23,0.72);backdrop-filter:blur(6px);z-index:9990;display:flex;align-items:center;justify-content:center;padding:16px;opacity:0;pointer-events:none;transition:opacity 200ms var(--ease-out);}' +
      '.gbs-modal-bg.is-open{opacity:1;pointer-events:auto;}' +
      '.gbs-modal{width:100%;max-width:540px;max-height:88vh;overflow-y:auto;background:#0f172a;border:1px solid rgba(255,255,255,0.14);box-shadow:0 24px 64px rgba(0,0,0,0.6),inset 0 1px 0 rgba(255,255,255,0.1);border-radius:20px;padding:20px;color:#f8fafc;direction:rtl;transform:scale(0.95);opacity:0;transition:transform 200ms var(--ease-out),opacity 200ms var(--ease-out);}' +
      '.gbs-modal-bg.is-open .gbs-modal{transform:scale(1);opacity:1;}' +
      '.gbs-field{margin-bottom:12px;}' +
      '.gbs-field label{display:block;font-size:0.8rem;color:#cbd5e1;margin-bottom:5px;font-weight:600;}' +
      '.gbs-input{width:100%;box-sizing:border-box;background:#0b0f19;border:1px solid rgba(255,255,255,0.15);color:#f8fafc;border-radius:10px;padding:9px 12px;font-size:0.86rem;}' +
      '.gbs-book-pick{max-height:220px;overflow-y:auto;border:1px solid rgba(255,255,255,0.12);border-radius:12px;padding:8px;background:#0b0f19;}' +
      '.gbs-book-pick label{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:7px 8px;border-radius:8px;cursor:pointer;font-size:0.82rem;}' +
      '.gbs-book-pick label:hover{background:rgba(255,255,255,0.05);}' +
      '#gz-bs-toasts{position:fixed;bottom:18px;left:18px;z-index:9999;display:flex;flex-direction:column;gap:8px;max-width:340px;direction:rtl;}' +
      '.gbs-toast{padding:11px 15px;border-radius:12px;font-size:0.83rem;font-weight:700;color:#fff;box-shadow:0 12px 30px rgba(0,0,0,0.45);transform:translateY(12px);opacity:0;transition:transform 200ms var(--ease-out),opacity 200ms var(--ease-out);}' +
      '.gbs-toast.is-in{transform:translateY(0);opacity:1;}' +
      '.gbs-toast.is-ok{background:#065f46;border:1px solid #34d399;}' +
      '.gbs-toast.is-err{background:#7f1d1d;border:1px solid #5B8DEF;}' +
      '@media (max-width:640px){#gz-bs-root{padding:14px 10px 44px;}.gbs-code-input{width:140px;font-size:1.1rem;}.gbs-search{min-width:0;width:100%;}}' +
      '@media (prefers-reduced-motion:reduce){.gbs-btn,.gbs-tab,.gbs-chip,.gbs-step-btn,.gbs-modal-bg,.gbs-modal,.gbs-toast{transition:none!important;}.gbs-btn:active,.gbs-tab:active,.gbs-chip:active,.gbs-step-btn:active{transform:none!important;}}';
    document.head.appendChild(st);
  }

  function statusBadgeClass(st) {
    if (st === 'ready_pickup') return 'is-ready';
    if (st === 'awaiting_stock') return 'is-wait';
    if (st === 'ordered_supplier') return 'is-ordered';
    if (st === 'returned') return 'is-ret';
    return 'is-done';
  }

  function loadDashboard() {
    loading = true;
    render();
    bsApi('dashboard', {}).then(function (res) {
      data.books = res.books || [];
      data.orders = res.orders || [];
      data.packages = res.packages || {};
      data.restock = res.restock || { pending_order: [], ordered_in_transit: [], low_stock: [] };
      data.summary = res.summary || data.summary;
      data.mm_channel_id = res.mm_channel_id || '';
      data.last_digest_date = res.last_digest_date || '';
      data.last_supplier_order_at = res.last_supplier_order_at || '';
      data.last_price_sync_at = res.last_price_sync_at || '';
      loading = false;
      render();
    }).catch(function (err) {
      loading = false;
      toast('خطا در دریافت اطلاعات انبار: ' + err.message, 'err');
      render();
    });
  }

  function openModal(html) {
    var bg = document.getElementById('gz-bs-modal-bg');
    if (!bg) {
      bg = document.createElement('div');
      bg.id = 'gz-bs-modal-bg';
      bg.className = 'gbs-modal-bg';
      bg.addEventListener('click', function (e) {
        if (e.target === bg) closeModal();
      });
      document.body.appendChild(bg);
    }
    bg.innerHTML = '<div class="gbs-modal">' + html + '</div>';
    requestAnimationFrame(function () { bg.classList.add('is-open'); });
    return bg.querySelector('.gbs-modal');
  }

  function closeModal() {
    var bg = document.getElementById('gz-bs-modal-bg');
    if (bg) bg.classList.remove('is-open');
  }

  function openWalkinModal() {
    var books = data.books.filter(function (b) { return Number(b.is_active) === 1; });
    var rowsHtml = books.map(function (b) {
      var st = Number(b.stock) || 0;
      var stTag = st > 0 ? ('<span style="color:#6ee7b7;font-size:0.73rem;">موجودی: ' + st + '</span>') : ('<span style="color:#fcd34d;font-size:0.73rem;">سفارشی ۴۸ ساعته</span>');
      return '<label data-title="' + esc(b.title.toLowerCase()) + '">' +
        '<span style="display:flex;align-items:center;gap:8px;min-width:0;"><input type="checkbox" name="wi-book" value="' + esc(b.title) + '" data-sell="' + (Number(b.sell_price) || 0) + '"><bdi dir="ltr">' + esc(b.title) + '</bdi></span>' +
        '<span style="display:flex;align-items:center;gap:8px;white-space:nowrap;">' + stTag + '<strong style="font-variant-numeric:tabular-nums;">' + money(b.sell_price) + ' ت</strong></span>' +
      '</label>';
    }).join('');

    var pkgCodes = Object.keys(data.packages || {});
    var pkgOptions = '<option value="">— انتخاب سریع پکیج سطح (اختیاری) —</option>' +
      pkgCodes.map(function (c) { return '<option value="' + esc(c) + '">' + esc(c) + '</option>'; }).join('');

    var modal = openModal(
      '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">' +
        '<h3 style="margin:0;font-size:1.05rem;font-weight:800;">ثبت فروش حضوری کتاب</h3>' +
        '<button type="button" class="gbs-btn gbs-btn-sm" id="wi-close">بستن</button>' +
      '</div>' +
      '<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">' +
        '<div class="gbs-field"><label>نام دانش‌آموز</label><input id="wi-name" class="gbs-input" placeholder="مثلاً علی محمدی"></div>' +
        '<div class="gbs-field"><label>کد دانش‌آموز (اختیاری)</label><input id="wi-code" class="gbs-input" dir="ltr" placeholder="1849"></div>' +
      '</div>' +
      '<div class="gbs-field"><label>انتخاب سریع بر اساس پکیج سطح</label><select id="wi-pkg" class="gbs-input">' + pkgOptions + '</select></div>' +
      '<div class="gbs-field"><label>جستجو و انتخاب کتاب‌ها</label>' +
        '<input id="wi-filter" class="gbs-input" placeholder="جستجوی نام کتاب..." style="margin-bottom:8px;">' +
        '<div class="gbs-book-pick" id="wi-list">' + rowsHtml + '</div>' +
      '</div>' +
      '<div style="display:flex;justify-content:space-between;align-items:center;margin:12px 0;padding:10px 12px;border-radius:12px;background:rgba(255,255,255,0.04);">' +
        '<label style="display:flex;align-items:center;gap:8px;font-size:0.83rem;cursor:pointer;"><input type="checkbox" id="wi-delivered" checked> همین الان تحویل دانش‌آموز داده شد</label>' +
        '<strong id="wi-total" style="color:#6ee7b7;font-variant-numeric:tabular-nums;">0 تومان</strong>' +
      '</div>' +
      '<div style="display:flex;justify-content:flex-end;gap:8px;">' +
        '<button type="button" class="gbs-btn" id="wi-cancel">انصراف</button>' +
        '<button type="button" class="gbs-btn gbs-btn-primary" id="wi-submit">ثبت فروش حضوری</button>' +
      '</div>'
    );

    modal.querySelector('#wi-close').onclick = closeModal;
    modal.querySelector('#wi-cancel').onclick = closeModal;
    var listEl = modal.querySelector('#wi-list');
    var totalEl = modal.querySelector('#wi-total');
    function recalc() {
      var sum = 0;
      listEl.querySelectorAll('input[name="wi-book"]:checked').forEach(function (cb) {
        sum += Number(cb.getAttribute('data-sell')) || 0;
      });
      totalEl.textContent = money(sum) + ' تومان';
    }
    var pkgSel = modal.querySelector('#wi-pkg');
    if (pkgSel) {
      pkgSel.addEventListener('change', function () {
        var code = pkgSel.value;
        var titles = (data.packages && data.packages[code]) ? data.packages[code] : [];
        listEl.querySelectorAll('input[name="wi-book"]').forEach(function (cb) {
          cb.checked = titles.indexOf(cb.value) !== -1;
        });
        recalc();
      });
    }
    listEl.addEventListener('change', recalc);
    modal.querySelector('#wi-filter').addEventListener('input', function (e) {
      var q = (e.target.value || '').trim().toLowerCase();
      listEl.querySelectorAll('label').forEach(function (lb) {
        lb.style.display = (!q || (lb.getAttribute('data-title') || '').indexOf(q) !== -1) ? 'flex' : 'none';
      });
    });
    modal.querySelector('#wi-submit').onclick = function () {
      var picked = [];
      listEl.querySelectorAll('input[name="wi-book"]:checked').forEach(function (cb) { picked.push(cb.value); });
      if (!picked.length) { toast('حداقل یک کتاب انتخاب کنید.', 'err'); return; }
      var btn = modal.querySelector('#wi-submit');
      btn.disabled = true;
      bsApi('walkin_order', {
        student_name: (modal.querySelector('#wi-name').value || '').trim() || 'فروش حضوری',
        student_code: (modal.querySelector('#wi-code').value || '').trim(),
        books: picked,
        delivered_now: modal.querySelector('#wi-delivered').checked
      }).then(function (res) {
        closeModal();
        toast('فروش حضوری ثبت شد (کد تحویل: ' + (res.pickup_code || '—') + ')', 'ok');
        loadDashboard();
      }).catch(function (err) {
        btn.disabled = false;
        toast(err.message, 'err');
      });
    };
  }

  function openBookModal(book) {
    var b = book || { id: 0, title: '', category: 'course', buy_price: 0, sell_price: 0, stock: 0 };
    var modal = openModal(
      '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">' +
        '<h3 style="margin:0;font-size:1.05rem;font-weight:800;">' + (b.id ? 'ویرایش کتاب و قیمت' : 'افزودن کتاب جدید به انبار') + '</h3>' +
        '<button type="button" class="gbs-btn gbs-btn-sm" id="bk-close">بستن</button>' +
      '</div>' +
      '<div class="gbs-field"><label>عنوان کتاب (انگلیسی)</label><input id="bk-title" class="gbs-input" dir="ltr" value="' + esc(b.title) + '"></div>' +
      '<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">' +
        '<div class="gbs-field"><label>قیمت خرید (تومان)</label><input id="bk-buy" type="number" class="gbs-input" dir="ltr" value="' + (Number(b.buy_price) || 0) + '"></div>' +
        '<div class="gbs-field"><label>قیمت فروش به دانش‌آموز (تومان)</label><input id="bk-sell" type="number" class="gbs-input" dir="ltr" value="' + (Number(b.sell_price) || 0) + '"></div>' +
      '</div>' +
      '<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">' +
        '<div class="gbs-field"><label>موجودی فعلی انبار (جلد)</label><input id="bk-stock" type="number" min="0" class="gbs-input" dir="ltr" value="' + (Number(b.stock) || 0) + '"></div>' +
        '<div class="gbs-field"><label>دسته</label><select id="bk-cat" class="gbs-input"><option value="course"' + (b.category === 'course' ? ' selected' : '') + '>کتاب درسی</option><option value="story"' + (b.category === 'story' ? ' selected' : '') + '>کتاب داستان</option><option value="pamphlet"' + (b.category === 'pamphlet' ? ' selected' : '') + '>جزوه / فونیکس</option></select></div>' +
      '</div>' +
      '<div style="display:flex;justify-content:flex-end;gap:8px;margin-top:14px;">' +
        '<button type="button" class="gbs-btn" id="bk-cancel">انصراف</button>' +
        '<button type="button" class="gbs-btn gbs-btn-primary" id="bk-save">ذخیره تغییرات</button>' +
      '</div>'
    );
    modal.querySelector('#bk-close').onclick = closeModal;
    modal.querySelector('#bk-cancel').onclick = closeModal;
    modal.querySelector('#bk-save').onclick = function () {
      var btn = modal.querySelector('#bk-save');
      btn.disabled = true;
      bsApi('save_book', {
        id: b.id || 0,
        title: (modal.querySelector('#bk-title').value || '').trim(),
        buy_price: Number(modal.querySelector('#bk-buy').value) || 0,
        sell_price: Number(modal.querySelector('#bk-sell').value) || 0,
        stock: Number(modal.querySelector('#bk-stock').value) || 0,
        category: modal.querySelector('#bk-cat').value || 'course',
        is_active: 1
      }).then(function () {
        closeModal();
        toast('اطلاعات کتاب ذخیره شد.', 'ok');
        loadDashboard();
      }).catch(function (err) {
        btn.disabled = false;
        toast(err.message, 'err');
      });
    };
  }

  function armConfirm(key, fn) {
    if (confirmKey === key) {
      confirmKey = '';
      clearTimeout(confirmTimer);
      fn();
      return;
    }
    confirmKey = key;
    clearTimeout(confirmTimer);
    confirmTimer = setTimeout(function () { confirmKey = ''; render(); }, 4000);
    render();
  }

  function renderOrdersTab() {
    var q = orderSearch.trim().toLowerCase();
    var filtered = data.orders.filter(function (o) {
      if (orderFilter !== 'all' && o.status !== orderFilter) return false;
      if (!q) return true;
      var hay = [o.student_name, o.student_code, o.pickup_code, o.tracking_code, o.package_code]
        .concat((o.items || []).map(function (it) { return it.title; }))
        .join(' ').toLowerCase();
      return hay.indexOf(q) !== -1;
    });

    var filters = [
      ['all', 'همه'],
      ['ready_pickup', 'آماده تحویل'],
      ['awaiting_stock', 'نیازمند سفارش ۴۸ ساعته'],
      ['ordered_supplier', 'سفارش داده شد'],
      ['delivered', 'تحویل شده'],
      ['returned', 'مرجوعی']
    ];

    var chipsHtml = filters.map(function (f) {
      return '<button type="button" class="gbs-chip' + (orderFilter === f[0] ? ' is-on' : '') + '" data-ofilter="' + f[0] + '">' + f[1] + '</button>';
    }).join('');

    var rowsHtml = '';
    if (!filtered.length) {
      rowsHtml = '<div class="gbs-empty">سفارشی در این فیلتر ثبت نشده است.</div>';
    } else {
      rowsHtml = '<div class="gbs-tbl-wrap"><table class="gbs-tbl"><thead><tr>' +
        '<th>کد تحویل</th><th>دانش‌آموز</th><th>اقلام سفارش</th><th>تحویل / منبع</th><th>مبلغ کل</th><th>وضعیت</th><th>عملیات</th>' +
        '</tr></thead><tbody>' +
        filtered.map(function (o) {
          var booksText = (o.items || []).map(function (it) {
            var dot = it.from_stock ? '🟢' : (it.supplier_status === 'arrived' ? '🔵' : '🟡');
            return '<div style="white-space:nowrap;">' + dot + ' <bdi dir="ltr">' + esc(it.title) + '</bdi></div>';
          }).join('');
          var canDeliver = o.status !== 'delivered' && o.status !== 'returned';
          var canReturn = o.status !== 'returned';
          var delKey = 'del-' + o.id;
          var retKey = 'ret-' + o.id;
          return '<tr>' +
            '<td><span class="gbs-code-pill"><bdi dir="ltr">' + esc(o.pickup_code || '—') + '</bdi></span><div style="font-size:0.7rem;color:#94a3b8;margin-top:3px;"><bdi dir="ltr">' + esc(o.tracking_code) + '</bdi></div></td>' +
            '<td><strong>' + esc(o.student_name || '—') + '</strong>' + (o.student_code ? '<div style="font-size:0.74rem;color:#94a3b8;"><bdi dir="ltr">' + esc(o.student_code) + '</bdi></div>' : '') + '</td>' +
            '<td>' + booksText + '</td>' +
            '<td>' + (o.delivery_type === 'post' ? 'ارسال پستی' : 'حضوری در آموزشگاه') + '<div style="font-size:0.72rem;color:#94a3b8;">' + (o.source === 'walkin' ? 'فروش حضوری' : 'آنلاین زیبال') + '</div></td>' +
            '<td><strong>' + money(o.grand_total) + ' ت</strong><div style="font-size:0.71rem;color:#94a3b8;"><bdi dir="ltr">' + esc((o.created_at || '').slice(0, 16)) + '</bdi></div></td>' +
            '<td><span class="gbs-badge ' + statusBadgeClass(o.status) + '">' + esc(o.status_label) + '</span>' + (o.delivered_at ? '<div style="font-size:0.7rem;color:#94a3b8;margin-top:3px;">تحویل: <bdi dir="ltr">' + esc(o.delivered_at.slice(0, 16)) + '</bdi></div>' : '') + '</td>' +
            '<td><div style="display:flex;gap:6px;flex-wrap:wrap;">' +
              (canDeliver ? '<button type="button" class="gbs-btn gbs-btn-sm ' + (confirmKey === delKey ? 'gbs-btn-primary' : 'gbs-btn-green') + '" data-deliver-id="' + o.id + '">' + (confirmKey === delKey ? 'تایید تحویل؟' : 'تحویل دستی') + '</button>' : '') +
              (canReturn ? '<button type="button" class="gbs-btn gbs-btn-sm ' + (confirmKey === retKey ? 'gbs-btn-primary' : 'gbs-btn-danger') + '" data-return-id="' + o.id + '">' + (confirmKey === retKey ? 'تایید مرجوعی (+۱ انبار)؟' : 'مرجوعی') + '</button>' : '') +
            '</div></td>' +
          '</tr>';
        }).join('') +
        '</tbody></table></div>';
    }

    return '<div class="gbs-card">' +
      '<div class="gbs-toolbar">' +
        '<div class="gbs-chips">' + chipsHtml + '</div>' +
        '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">' +
          '<input id="gbs-order-search" class="gbs-search" placeholder="جستجوی دانش‌آموز، کد ۵ رقمی یا کتاب..." value="' + esc(orderSearch) + '">' +
          '<button type="button" class="gbs-btn gbs-btn-primary" id="gbs-walkin-btn">+ فروش حضوری</button>' +
        '</div>' +
      '</div>' +
      rowsHtml +
    '</div>';
  }

  function renderRestockTab() {
    var r = data.restock || { pending_order: [], ordered_in_transit: [], low_stock: [] };
    var pending = r.pending_order || [];
    var transit = r.ordered_in_transit || [];
    var low = r.low_stock || [];

    var estTotal = 0;
    pending.forEach(function (p) { estTotal += (Number(p.qty) || 0) * (Number(p.buy_price) || 0); });

    var pendHtml = !pending.length
      ? '<div class="gbs-empty">امروز کتابی نیازمند سفارش فوری از پخش نیست.</div>'
      : '<div class="gbs-tbl-wrap"><table class="gbs-tbl"><thead><tr><th>عنوان کتاب</th><th>تعداد مورد نیاز</th><th>قیمت خرید واحد</th><th>برآورد کل خرید</th></tr></thead><tbody>' +
        pending.map(function (p) {
          var q = Number(p.qty) || 0;
          var bp = Number(p.buy_price) || 0;
          return '<tr><td><bdi dir="ltr"><strong>' + esc(p.title) + '</strong></bdi></td><td><span class="gbs-badge is-wait">' + q + ' جلد</span></td><td>' + money(bp) + ' ت</td><td><strong>' + money(q * bp) + ' ت</strong></td></tr>';
        }).join('') +
        '</tbody></table></div>';

    var transHtml = !transit.length
      ? '<div class="gbs-empty" style="padding:18px;">سفارشی در مسیر ارسال از پخش نیست.</div>'
      : '<div class="gbs-tbl-wrap"><table class="gbs-tbl"><thead><tr><th>عنوان کتاب</th><th>تعداد در راه</th><th>تعداد سفارش‌ها</th></tr></thead><tbody>' +
        transit.map(function (p) {
          return '<tr><td><bdi dir="ltr"><strong>' + esc(p.title) + '</strong></bdi></td><td><span class="gbs-badge is-ordered">' + (Number(p.qty) || 0) + ' جلد</span></td><td>' + ((p.order_ids || []).length) + ' سفارش</td></tr>';
        }).join('') +
        '</tbody></table></div>';

    var lowHtml = !low.length
      ? '<div class="gbs-empty" style="padding:18px;">همه کتاب‌های موجود وضعیت مطلوبی دارند.</div>'
      : '<div class="gbs-tbl-wrap"><table class="gbs-tbl"><thead><tr><th>عنوان کتاب</th><th>موجودی فعلی</th><th>قیمت خرید</th><th>قیمت فروش</th></tr></thead><tbody>' +
        low.map(function (lb) {
          return '<tr><td><bdi dir="ltr"><strong>' + esc(lb.title) + '</strong></bdi></td><td><span class="gbs-badge is-ret">' + (Number(lb.stock) || 0) + ' جلد</span></td><td>' + money(lb.buy_price) + ' ت</td><td>' + money(lb.sell_price) + ' ت</td></tr>';
        }).join('') +
        '</tbody></table></div>';

    return '<div class="gbs-card">' +
      '<div class="gbs-toolbar">' +
        '<div><h3 style="margin:0;font-size:1rem;font-weight:800;">لیست تجمیعی نیازمند سفارش از پخش (سفارش‌های ۴۸ ساعته)</h3>' +
        '<p style="margin:4px 0 0;color:#94a3b8;font-size:0.79rem;">برآورد هزینه خرید این لیست: <strong style="color:#fde68a;">' + money(estTotal) + ' تومان</strong>' +
        (data.last_digest_date ? (' · آخرین گزارش شبانه: <bdi dir="ltr">' + esc(data.last_digest_date) + '</bdi>') : '') + '</p></div>' +
        '<div style="display:flex;gap:8px;flex-wrap:wrap;">' +
          '<button type="button" class="gbs-btn gbs-btn-blue" id="gbs-send-digest">ارسال الان به #bookstore مترموست</button>' +
          (pending.length ? '<button type="button" class="gbs-btn gbs-btn-green" id="gbs-mark-ordered">✅ لیست سفارش داده شد</button>' : '') +
        '</div>' +
      '</div>' +
      pendHtml +
    '</div>' +
    '<div class="gbs-card">' +
      '<div class="gbs-toolbar">' +
        '<div><h3 style="margin:0;font-size:1rem;font-weight:800;">سفارش داده شده به پخش (در انتظار رسیدن بار)</h3>' +
        (data.last_supplier_order_at ? '<p style="margin:4px 0 0;color:#94a3b8;font-size:0.78rem;">آخرین ثبت سفارش پخش: <bdi dir="ltr">' + esc(data.last_supplier_order_at) + '</bdi></p>' : '') + '</div>' +
        (transit.length ? '<button type="button" class="gbs-btn gbs-btn-green" id="gbs-mark-arrived">📦 بار رسید و آماده تحویل شد</button>' : '') +
      '</div>' +
      transHtml +
    '</div>' +
    '<div class="gbs-card">' +
      '<h3 style="margin:0 0 12px;font-size:0.98rem;font-weight:800;">پیشنهاد شارژ انبار (موجودی ۱ یا ۲ جلد)</h3>' +
      lowHtml +
    '</div>';
  }

  function renderInventoryTab() {
    var q = invSearch.trim().toLowerCase();
    var filtered = data.books.filter(function (b) {
      var st = Number(b.stock) || 0;
      if (invFilter === 'in_stock' && st <= 0) return false;
      if (invFilter === 'low' && !(st > 0 && st <= 2)) return false;
      if (invFilter === 'zero' && st !== 0) return false;
      if (q && (b.title || '').toLowerCase().indexOf(q) === -1) return false;
      return true;
    });

    var filters = [
      ['in_stock', 'موجود در انبار'],
      ['all', 'همه عناوین (' + data.books.length + ')'],
      ['low', 'کمبود (۱ تا ۲ جلد)'],
      ['zero', 'سفارشی ۴۸ ساعته (۰)']
    ];
    var chipsHtml = filters.map(function (f) {
      return '<button type="button" class="gbs-chip' + (invFilter === f[0] ? ' is-on' : '') + '" data-ifilter="' + f[0] + '">' + f[1] + '</button>';
    }).join('');

    var rowsHtml = !filtered.length
      ? '<div class="gbs-empty">کتابی با این فیلتر یافت نشد.</div>'
      : '<div class="gbs-tbl-wrap"><table class="gbs-tbl"><thead><tr>' +
        '<th>عنوان کتاب</th><th>موجودی انبار</th><th>وضعیت نمایش به دانش‌آموز</th><th>قیمت خرید</th><th>قیمت فروش</th><th>سود واحد</th><th>عملیات</th>' +
        '</tr></thead><tbody>' +
        filtered.map(function (b) {
          var st = Number(b.stock) || 0;
          var buy = Number(b.buy_price) || 0;
          var sell = Number(b.sell_price) || 0;
          var profit = sell - buy;
          var studentView = st > 0
            ? '<span class="gbs-badge is-ready">تحویل فوری در آموزشگاه</span>'
            : '<span class="gbs-badge is-wait">تحویل طی ۴۸ ساعت آینده</span>';
          return '<tr>' +
            '<td><bdi dir="ltr"><strong>' + esc(b.title) + '</strong></bdi></td>' +
            '<td><div class="gbs-stepper">' +
              '<button type="button" class="gbs-step-btn" data-step-id="' + b.id + '" data-delta="-1" aria-label="کاهش موجودی">−</button>' +
              '<span class="gbs-step-val" style="color:' + (st > 2 ? '#6ee7b7' : (st > 0 ? '#fde68a' : '#94a3b8')) + ';">' + st + '</span>' +
              '<button type="button" class="gbs-step-btn" data-step-id="' + b.id + '" data-delta="1" aria-label="افزایش موجودی">+</button>' +
            '</div></td>' +
            '<td>' + studentView + '</td>' +
            '<td>' + money(buy) + ' ت</td>' +
            '<td><strong>' + money(sell) + ' ت</strong></td>' +
            '<td style="color:' + (profit >= 0 ? '#6ee7b7' : '#7DD3D1') + ';">' + money(profit) + ' ت</td>' +
            '<td><button type="button" class="gbs-btn gbs-btn-sm" data-edit-book="' + b.id + '">ویرایش</button></td>' +
          '</tr>';
        }).join('') +
        '</tbody></table></div>';

    return '<div class="gbs-card">' +
      '<div class="gbs-toolbar">' +
        '<div class="gbs-chips">' + chipsHtml + '</div>' +
        '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">' +
          '<input id="gbs-inv-search" class="gbs-search" placeholder="جستجوی عنوان کتاب..." value="' + esc(invSearch) + '">' +
          '<button type="button" class="gbs-btn gbs-btn-blue" id="gbs-sync-prices-btn">همگام‌سازی قیمت خرید از اینجا‌بوک</button>' +
          '<button type="button" class="gbs-btn gbs-btn-primary" id="gbs-add-book-btn">+ کتاب جدید</button>' +
        '</div>' +
      '</div>' +
      rowsHtml +
    '</div>';
  }

  function openPackageModal(pkgCode) {
    var existing = (pkgCode && data.packages && data.packages[pkgCode]) ? data.packages[pkgCode] : [];
    var rowsHtml = data.books.map(function (b) {
      var checked = existing.indexOf(b.title) !== -1 ? ' checked' : '';
      return '<label data-title="' + esc(b.title.toLowerCase()) + '">' +
        '<span style="display:flex;align-items:center;gap:8px;min-width:0;"><input type="checkbox" name="pkg-book" value="' + esc(b.title) + '"' + checked + '><bdi dir="ltr">' + esc(b.title) + '</bdi></span>' +
        '<span style="color:#94a3b8;font-size:0.76rem;white-space:nowrap;">' + money(b.sell_price) + ' ت</span>' +
      '</label>';
    }).join('');

    var modal = openModal(
      '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">' +
        '<h3 style="margin:0;font-size:1.05rem;font-weight:800;">' + (pkgCode ? ('ویرایش پکیج ' + esc(pkgCode)) : 'افزودن پکیج سطح جدید') + '</h3>' +
        '<button type="button" class="gbs-btn gbs-btn-sm" id="pk-close">بستن</button>' +
      '</div>' +
      '<div class="gbs-field"><label>نام سطح / پکیج (مثلاً LI3 یا E1)</label><input id="pk-code" class="gbs-input" dir="ltr" value="' + esc(pkgCode || '') + '"' + (pkgCode ? ' readonly' : '') + '></div>' +
      '<div class="gbs-field"><label>انتخاب کتاب‌های این پکیج</label>' +
        '<input id="pk-filter" class="gbs-input" placeholder="جستجوی کتاب..." style="margin-bottom:8px;">' +
        '<div class="gbs-book-pick" id="pk-list">' + rowsHtml + '</div>' +
      '</div>' +
      '<div style="display:flex;justify-content:flex-end;gap:8px;margin-top:14px;">' +
        '<button type="button" class="gbs-btn" id="pk-cancel">انصراف</button>' +
        '<button type="button" class="gbs-btn gbs-btn-primary" id="pk-save">ذخیره پکیج</button>' +
      '</div>'
    );
    modal.querySelector('#pk-close').onclick = closeModal;
    modal.querySelector('#pk-cancel').onclick = closeModal;
    var listEl = modal.querySelector('#pk-list');
    modal.querySelector('#pk-filter').addEventListener('input', function (e) {
      var q = (e.target.value || '').trim().toLowerCase();
      listEl.querySelectorAll('label').forEach(function (lb) {
        lb.style.display = (!q || (lb.getAttribute('data-title') || '').indexOf(q) !== -1) ? 'flex' : 'none';
      });
    });
    modal.querySelector('#pk-save').onclick = function () {
      var code = (modal.querySelector('#pk-code').value || '').trim();
      var picked = [];
      listEl.querySelectorAll('input[name="pkg-book"]:checked').forEach(function (cb) { picked.push(cb.value); });
      if (!code) { toast('نام سطح / پکیج را وارد کنید.', 'err'); return; }
      if (!picked.length) { toast('حداقل یک کتاب انتخاب کنید.', 'err'); return; }
      var btn = modal.querySelector('#pk-save');
      btn.disabled = true;
      bsApi('save_package', { package_code: code, books: picked }).then(function () {
        closeModal();
        toast('پکیج ' + code + ' ذخیره شد و در پنل دانش‌آموز فعال است.', 'ok');
        loadDashboard();
      }).catch(function (err) {
        btn.disabled = false;
        toast(err.message, 'err');
      });
    };
  }

  function renderPackagesTab() {
    var byTitle = {};
    data.books.forEach(function (b) { byTitle[b.title] = b; });
    var q = pkgSearch.trim().toLowerCase();
    var codes = Object.keys(data.packages || {}).filter(function (c) {
      if (!q) return true;
      var hay = [c].concat(data.packages[c] || []).join(' ').toLowerCase();
      return hay.indexOf(q) !== -1;
    });

    var rowsHtml = !codes.length
      ? '<div class="gbs-empty">پکیجی یافت نشد.</div>'
      : '<div class="gbs-tbl-wrap"><table class="gbs-tbl"><thead><tr>' +
        '<th>سطح / پکیج</th><th>کتاب‌های پکیج (موجودی)</th><th>جمع خرید</th><th>جمع فروش</th><th>سود پکیج</th><th>عملیات</th>' +
        '</tr></thead><tbody>' +
        codes.map(function (c) {
          var titles = data.packages[c] || [];
          var sumBuy = 0, sumSell = 0;
          var listHtml = titles.map(function (t) {
            var b = byTitle[t];
            var st = b ? (Number(b.stock) || 0) : 0;
            var buy = b ? (Number(b.buy_price) || 0) : 0;
            var sell = b ? (Number(b.sell_price) || 0) : 0;
            sumBuy += buy;
            sumSell += sell;
            var dot = st > 0 ? ('<span style="color:#6ee7b7;">● ' + st + '</span>') : '<span style="color:#fcd34d;">● ۴۸س</span>';
            return '<div style="white-space:nowrap;">' + dot + ' <bdi dir="ltr">' + esc(t) + '</bdi></div>';
          }).join('');
          var prof = sumSell - sumBuy;
          var delKey = 'delpkg-' + c;
          return '<tr>' +
            '<td><strong dir="ltr">' + esc(c) + '</strong><div style="font-size:0.72rem;color:#94a3b8;">' + titles.length + ' کتاب</div></td>' +
            '<td>' + listHtml + '</td>' +
            '<td>' + money(sumBuy) + ' ت</td>' +
            '<td><strong>' + money(sumSell) + ' ت</strong></td>' +
            '<td style="color:' + (prof >= 0 ? '#6ee7b7' : '#7DD3D1') + ';">' + money(prof) + ' ت</td>' +
            '<td><div style="display:flex;gap:6px;flex-wrap:wrap;">' +
              '<button type="button" class="gbs-btn gbs-btn-sm" data-edit-pkg="' + esc(c) + '">ویرایش</button>' +
              '<button type="button" class="gbs-btn gbs-btn-sm ' + (confirmKey === delKey ? 'gbs-btn-primary' : 'gbs-btn-danger') + '" data-del-pkg="' + esc(c) + '">' + (confirmKey === delKey ? 'تایید حذف؟' : 'حذف') + '</button>' +
            '</div></td>' +
          '</tr>';
        }).join('') +
        '</tbody></table></div>';

    return '<div class="gbs-card">' +
      '<div class="gbs-toolbar">' +
        '<div><h3 style="margin:0;font-size:1rem;font-weight:800;">پکیج‌های کتاب هر سطح / ترم</h3>' +
        '<p style="margin:4px 0 0;color:#94a3b8;font-size:0.78rem;">هر تغییری اینجا ثبت شود مستقیماً در صفحه سفارش کتاب دانش‌آموزان اعمال می‌شود.</p></div>' +
        '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">' +
          '<input id="gbs-pkg-search" class="gbs-search" placeholder="جستجوی سطح یا کتاب..." value="' + esc(pkgSearch) + '">' +
          '<button type="button" class="gbs-btn gbs-btn-primary" id="gbs-add-pkg-btn">+ پکیج جدید</button>' +
        '</div>' +
      '</div>' +
      rowsHtml +
    '</div>';
  }

  function loadForecast() {
    forecastLoading = true;
    render();
    bsApi('next_term_forecast', {}).then(function (res) {
      forecast = res.forecast || { total_needed: 0, total_ordered: 0, total_remaining: 0, total_deficit_copies: 0, by_package: [], book_forecast: [], students: [] };
      forecastSelected = {};
      (forecast.students || []).forEach(function (s) {
        if (!s.already_ordered && s.phone) {
          forecastSelected[s.user_id + '|' + s.next_package] = true;
        }
      });
      forecastLoading = false;
      render();
    }).catch(function (err) {
      forecastLoading = false;
      toast('خطا در محاسبه تدارکات ترم بعد: ' + err.message, 'err');
      render();
    });
  }

  function renderNextTermTab() {
    if (forecastLoading && !forecast) {
      return '<div class="gbs-card"><div class="gbs-empty">در حال تحلیل کلاس‌های ترم جاری و محاسبه نیاز کتاب ترم بعد...</div></div>';
    }
    var f = forecast || { total_needed: 0, total_ordered: 0, total_remaining: 0, total_deficit_copies: 0, by_package: [], book_forecast: [], students: [] };
    var booksF = f.book_forecast || [];
    var students = f.students || [];

    var pkgOpts = '<option value="">همه سطوح ترم بعد (' + (f.by_package || []).length + ' سطح)</option>' +
      (f.by_package || []).map(function (p) {
        return '<option value="' + esc(p.package_code) + '"' + (forecastPkg === p.package_code ? ' selected' : '') + '>' + esc(p.package_code) + ' (' + p.remaining_students + ' نفر مانده)</option>';
      }).join('');

    var filteredStu = students.filter(function (s) {
      if (forecastFilter === 'pending' && s.already_ordered) return false;
      if (forecastPkg && s.next_package !== forecastPkg) return false;
      return true;
    });

    var pickedCount = 0;
    filteredStu.forEach(function (s) {
      if (forecastSelected[s.user_id + '|' + s.next_package]) pickedCount++;
    });

    var bookTableHtml = !booksF.length
      ? '<div class="gbs-empty" style="padding:18px;">کلاسی در ترم جاری که ترم بعد تغییر کتاب داشته باشد یافت نشد.</div>'
      : '<div class="gbs-tbl-wrap"><table class="gbs-tbl"><thead><tr><th>عنوان کتاب</th><th>نیاز ترم بعد</th><th>موجودی فعلی انبار</th><th>کسری جهت پیش‌خرید</th><th>برآورد هزینه کسری</th></tr></thead><tbody>' +
        booksF.map(function (b) {
          var def = Number(b.deficit) || 0;
          var est = def * (Number(b.buy_price) || 0);
          return '<tr>' +
            '<td><bdi dir="ltr"><strong>' + esc(b.title) + '</strong></bdi></td>' +
            '<td>' + money(b.needed_total) + ' جلد</td>' +
            '<td><span class="gbs-badge ' + (Number(b.stock) >= Number(b.needed_total) ? 'is-ready' : 'is-wait') + '">' + money(b.stock) + ' جلد</span></td>' +
            '<td>' + (def > 0 ? ('<span class="gbs-badge is-ret">' + money(def) + ' جلد کسری</span>') : '<span class="gbs-badge is-ready">تامین است ✓</span>') + '</td>' +
            '<td>' + (est > 0 ? (money(est) + ' ت') : '—') + '</td>' +
          '</tr>';
        }).join('') +
        '</tbody></table></div>';

    var stuTableHtml = !filteredStu.length
      ? '<div class="gbs-empty" style="padding:20px;">دانش‌آموزی در این فیلتر باقی نمانده است.</div>'
      : '<div class="gbs-tbl-wrap"><table class="gbs-tbl"><thead><tr>' +
        '<th style="width:36px;"><input type="checkbox" id="gbs-fc-all"' + (pickedCount > 0 && pickedCount === filteredStu.length ? ' checked' : '') + '></th>' +
        '<th>دانش‌آموز</th><th>موبایل</th><th>کلاس فعلی</th><th>پکیج ترم بعد</th><th>وضعیت سفارش</th><th>آخرین پیامک</th>' +
        '</tr></thead><tbody>' +
        filteredStu.map(function (s) {
          var key = s.user_id + '|' + s.next_package;
          var chk = forecastSelected[key] ? ' checked' : '';
          return '<tr>' +
            '<td><input type="checkbox" class="gbs-fc-cb" data-fckey="' + esc(key) + '"' + chk + '></td>' +
            '<td><strong>' + esc(s.full_name) + '</strong>' + (s.student_code ? '<div style="font-size:0.72rem;color:#94a3b8;"><bdi dir="ltr">' + esc(s.student_code) + '</bdi></div>' : '') + '</td>' +
            '<td><bdi dir="ltr">' + esc(s.phone || '—') + '</bdi></td>' +
            '<td><bdi dir="ltr">' + esc(s.current_class) + '</bdi></td>' +
            '<td><span class="gbs-badge is-ordered"><bdi dir="ltr">' + esc(s.next_package) + '</bdi></span></td>' +
            '<td>' + (s.already_ordered ? '<span class="gbs-badge is-ready">سفارش داده ✓</span>' : '<span class="gbs-badge is-wait">هنوز سفارش نداده</span>') + '</td>' +
            '<td style="font-size:0.75rem;color:#94a3b8;"><bdi dir="ltr">' + esc(s.last_sms_at || '—') + '</bdi></td>' +
          '</tr>';
        }).join('') +
        '</tbody></table></div>';

    var smsConfirmKey = 'send-book-sms';
    return '<div class="gbs-card">' +
      '<div class="gbs-toolbar">' +
        '<div><h3 style="margin:0;font-size:1rem;font-weight:800;">پیش‌بینی نیاز و کسری انبار برای ترم بعد</h3>' +
        '<p style="margin:4px 0 0;color:#94a3b8;font-size:0.79rem;">بر اساس کلاس‌های ترم جاری که ترم بعد وارد سطح کتاب‌دار می‌شوند — مجموعاً <strong>' + money(f.total_needed) + ' نفر</strong> (' + money(f.total_ordered) + ' سفارش داده‌اند، <strong style="color:#fde68a;">' + money(f.total_remaining) + ' نفر باقی‌مانده</strong>، کسری کل: <strong style="color:#7DD3D1;">' + money(f.total_deficit_copies) + ' جلد</strong>)</p></div>' +
        '<button type="button" class="gbs-btn" id="gbs-fc-refresh">' + (forecastLoading ? 'در حال محاسبه...' : 'بروزرسانی پیش‌بینی') + '</button>' +
      '</div>' +
      bookTableHtml +
    '</div>' +
    '<div class="gbs-card">' +
      '<div class="gbs-toolbar">' +
        '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">' +
          '<button type="button" class="gbs-chip' + (forecastFilter === 'pending' ? ' is-on' : '') + '" data-fcfilter="pending">فقط سفارش‌نداده‌ها (' + money(f.total_remaining) + ')</button>' +
          '<button type="button" class="gbs-chip' + (forecastFilter === 'all' ? ' is-on' : '') + '" data-fcfilter="all">همه (' + money(f.total_needed) + ')</button>' +
          '<select id="gbs-fc-pkg" class="gbs-search" style="min-width:190px;">' + pkgOpts + '</select>' +
        '</div>' +
        '<button type="button" class="gbs-btn ' + (confirmKey === smsConfirmKey ? 'gbs-btn-warn' : 'gbs-btn-primary') + '" id="gbs-fc-send-sms"' + (!pickedCount ? ' disabled' : '') + '>' +
          (confirmKey === smsConfirmKey ? ('تایید ارسال پیامک به ' + pickedCount + ' نفر؟') : ('ارسال پیامک یادآوری کتاب (' + pickedCount + ' نفر)')) +
        '</button>' +
      '</div>' +
      stuTableHtml +
    '</div>';
  }

  function render() {
    if (!active || !ensureRoot()) return;
    var sum = data.summary || {};
    var restockCount = (data.restock && data.restock.pending_order ? data.restock.pending_order : []).reduce(function (acc, p) { return acc + (Number(p.qty) || 0); }, 0);
    var pkgCount = Object.keys(data.packages || {}).length;

    var tabBody = activeTab === 'orders' ? renderOrdersTab()
      : (activeTab === 'restock' ? renderRestockTab()
      : (activeTab === 'packages' ? renderPackagesTab()
      : (activeTab === 'next_term' ? renderNextTermTab() : renderInventoryTab())));

    root.innerHTML =
      '<div class="gbs-head">' +
        '<div>' +
          '<h2>کتاب‌فروشی و انبار مرکزی لرن‌مکس</h2>' +
          '<p>مدیریت یکپارچه سفارش‌های آنلاین دانش‌آموزان، تحویل با کد ۵ رقمی، موجودی انبار و بات <bdi dir="ltr">bookseller</bdi> مترموست</p>' +
        '</div>' +
        '<div class="gbs-acts">' +
          '<button type="button" class="gbs-btn" id="gbs-refresh-btn">' + (loading ? 'در حال بروزرسانی...' : 'بروزرسانی') + '</button>' +
        '</div>' +
      '</div>' +

      '<div class="gbs-verify-bar">' +
        '<div>' +
          '<div class="gbs-verify-title">تحویل کتاب با کد ۵ رقمی</div>' +
          '<div class="gbs-verify-sub">کد ۵ رقمی که دانش‌آموز از پنل آموزشی می‌خواند را وارد کنید تا سفارش تایید و تحویل ثبت شود.</div>' +
        '</div>' +
        '<form class="gbs-verify-form" id="gbs-verify-form">' +
          '<input id="gbs-verify-input" class="gbs-code-input" dir="ltr" inputmode="numeric" maxlength="5" placeholder="48291" autocomplete="off">' +
          '<button type="submit" class="gbs-btn gbs-btn-green" id="gbs-verify-btn">تایید و تحویل کتاب</button>' +
        '</form>' +
      '</div>' +

      '<div class="gbs-kpis">' +
        '<div class="gbs-kpi"><small>موجودی فعلی انبار</small><strong>' + money(sum.warehouse_copies) + ' جلد</strong><div class="gbs-sub">ارزش خرید: ' + money(sum.warehouse_buy_value) + ' ت</div></div>' +
        '<div class="gbs-kpi"><small>سفارش‌های منتظر تحویل</small><strong style="color:#93c5fd;">' + money(sum.pending_pickup) + ' سفارش</strong><div class="gbs-sub">از مجموع ' + money(sum.order_count) + ' سفارش ثبت‌شده</div></div>' +
        '<div class="gbs-kpi"><small>نیازمند سفارش از پخش</small><strong style="color:' + (restockCount > 0 ? '#fde68a' : '#6ee7b7') + ';">' + money(restockCount) + ' جلد</strong><div class="gbs-sub">سفارش‌های ۴۸ ساعته</div></div>' +
        '<div class="gbs-kpi"><small>سود خالص فروش کتاب</small><strong style="color:#6ee7b7;">' + money(sum.net_profit) + ' تومان</strong><div class="gbs-sub">فروش کل: ' + money(sum.sales_total) + ' ت</div></div>' +
      '</div>' +

      '<div class="gbs-tabs">' +
        '<button type="button" class="gbs-tab' + (activeTab === 'orders' ? ' is-on' : '') + '" data-tab="orders">سفارش‌ها و تحویل <span class="gbs-pill-cnt">' + data.orders.length + '</span></button>' +
        '<button type="button" class="gbs-tab' + (activeTab === 'restock' ? ' is-on' : '') + '" data-tab="restock">نیازمند خرید از پخش' + (restockCount > 0 ? (' <span class="gbs-pill-cnt">' + restockCount + '</span>') : '') + '</button>' +
        '<button type="button" class="gbs-tab' + (activeTab === 'next_term' ? ' is-on' : '') + '" data-tab="next_term">تدارکات ترم بعد' + (forecast && forecast.total_remaining ? (' <span class="gbs-pill-cnt">' + forecast.total_remaining + '</span>') : '') + '</button>' +
        '<button type="button" class="gbs-tab' + (activeTab === 'packages' ? ' is-on' : '') + '" data-tab="packages">پکیج‌های سطوح <span class="gbs-pill-cnt">' + pkgCount + '</span></button>' +
        '<button type="button" class="gbs-tab' + (activeTab === 'inventory' ? ' is-on' : '') + '" data-tab="inventory">انبار و قیمت‌ها <span class="gbs-pill-cnt">' + money(sum.warehouse_copies) + '</span></button>' +
      '</div>' +

      tabBody;

    bindEvents();
  }

  function bindEvents() {
    if (!root) return;
    var refBtn = root.querySelector('#gbs-refresh-btn');
    if (refBtn) refBtn.onclick = loadDashboard;

    var vForm = root.querySelector('#gbs-verify-form');
    if (vForm) {
      vForm.onsubmit = function (e) {
        e.preventDefault();
        var inp = root.querySelector('#gbs-verify-input');
        var code = faDigitsToEn(inp ? inp.value : '').replace(/\D+/g, '');
        if (code.length !== 5) {
          toast('لطفاً دقیقاً ۵ رقم کد تحویل را وارد کنید.', 'err');
          if (inp) inp.focus();
          return;
        }
        var btn = root.querySelector('#gbs-verify-btn');
        if (btn) btn.disabled = true;
        bsApi('verify_code', { pickup_code: code }).then(function (res) {
          if (inp) inp.value = '';
          toast(res.message || 'تحویل با موفقیت ثبت شد.', 'ok');
          loadDashboard();
        }).catch(function (err) {
          if (btn) btn.disabled = false;
          toast(err.message, 'err');
        });
      };
    }

    root.querySelectorAll('[data-tab]').forEach(function (btn) {
      btn.onclick = function () {
        activeTab = btn.getAttribute('data-tab');
        if (activeTab === 'next_term' && !forecast && !forecastLoading) {
          loadForecast();
          return;
        }
        render();
        var activeEl = root.querySelector('[data-tab="' + activeTab + '"]');
        if (activeEl && activeEl.scrollIntoView) {
          try { activeEl.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' }); } catch (_) {}
        }
      };
    });

    var fcRef = root.querySelector('#gbs-fc-refresh');
    if (fcRef) fcRef.onclick = loadForecast;

    root.querySelectorAll('[data-fcfilter]').forEach(function (btn) {
      btn.onclick = function () { forecastFilter = btn.getAttribute('data-fcfilter'); render(); };
    });
    var fcPkg = root.querySelector('#gbs-fc-pkg');
    if (fcPkg) fcPkg.onchange = function (e) { forecastPkg = e.target.value; render(); };

    var fcAll = root.querySelector('#gbs-fc-all');
    if (fcAll) {
      fcAll.onchange = function () {
        var on = fcAll.checked;
        root.querySelectorAll('.gbs-fc-cb').forEach(function (cb) {
          var k = cb.getAttribute('data-fckey');
          if (on) forecastSelected[k] = true; else delete forecastSelected[k];
        });
        render();
      };
    }
    root.querySelectorAll('.gbs-fc-cb').forEach(function (cb) {
      cb.onchange = function () {
        var k = cb.getAttribute('data-fckey');
        if (cb.checked) forecastSelected[k] = true; else delete forecastSelected[k];
        render();
      };
    });
    var fcSend = root.querySelector('#gbs-fc-send-sms');
    if (fcSend) {
      fcSend.onclick = function () {
        var list = (forecast && forecast.students ? forecast.students : []).filter(function (s) {
          if (forecastFilter === 'pending' && s.already_ordered) return false;
          if (forecastPkg && s.next_package !== forecastPkg) return false;
          return !!forecastSelected[s.user_id + '|' + s.next_package];
        });
        if (!list.length) { toast('دانش‌آموزی انتخاب نشده است.', 'err'); return; }
        armConfirm('send-book-sms', function () {
          fcSend.disabled = true;
          fcSend.textContent = 'در حال ارسال پیامک‌ها...';
          bsApi('send_book_sms', { recipients: list }).then(function (res) {
            toast('پیامک یادآوری ارسال شد (' + (res.sent || 0) + ' موفق، ' + (res.failed || 0) + ' ناموفق)', res.sent > 0 ? 'ok' : 'err');
            loadForecast();
          }).catch(function (err) {
            fcSend.disabled = false;
            toast(err.message, 'err');
          });
        });
      };
    }

    root.querySelectorAll('[data-ofilter]').forEach(function (btn) {
      btn.onclick = function () { orderFilter = btn.getAttribute('data-ofilter'); render(); };
    });
    var oSearch = root.querySelector('#gbs-order-search');
    if (oSearch) {
      oSearch.oninput = function (e) {
        orderSearch = e.target.value;
        var pos = e.target.selectionStart;
        render();
        var next = root.querySelector('#gbs-order-search');
        if (next) { next.focus(); try { next.setSelectionRange(pos, pos); } catch (_) {} }
      };
    }

    var wiBtn = root.querySelector('#gbs-walkin-btn');
    if (wiBtn) wiBtn.onclick = openWalkinModal;

    root.querySelectorAll('[data-deliver-id]').forEach(function (btn) {
      btn.onclick = function () {
        var id = Number(btn.getAttribute('data-deliver-id'));
        armConfirm('del-' + id, function () {
          bsApi('deliver_manual', { order_id: id }).then(function (res) {
            toast(res.message || 'تحویل ثبت شد.', 'ok');
            loadDashboard();
          }).catch(function (err) { toast(err.message, 'err'); });
        });
      };
    });

    root.querySelectorAll('[data-return-id]').forEach(function (btn) {
      btn.onclick = function () {
        var id = Number(btn.getAttribute('data-return-id'));
        armConfirm('ret-' + id, function () {
          bsApi('return_order', { order_id: id }).then(function (res) {
            toast(res.message || 'سفارش مرجوع شد.', 'ok');
            loadDashboard();
          }).catch(function (err) { toast(err.message, 'err'); });
        });
      };
    });

    var sendDigest = root.querySelector('#gbs-send-digest');
    if (sendDigest) {
      sendDigest.onclick = function () {
        sendDigest.disabled = true;
        bsApi('send_digest_now', {}).then(function (res) {
          toast('گزارش تجمیعی به کانال #bookstore مترموست ارسال شد.', 'ok');
          loadDashboard();
        }).catch(function (err) {
          sendDigest.disabled = false;
          toast(err.message, 'err');
        });
      };
    }

    var markOrd = root.querySelector('#gbs-mark-ordered');
    if (markOrd) {
      markOrd.onclick = function () {
        markOrd.disabled = true;
        bsApi('mark_ordered', {}).then(function (res) {
          toast((res.orders_updated || 0) + ' سفارش به حالت «سفارش داده شد» منتقل گردید.', 'ok');
          loadDashboard();
        }).catch(function (err) {
          markOrd.disabled = false;
          toast(err.message, 'err');
        });
      };
    }

    var markArr = root.querySelector('#gbs-mark-arrived');
    if (markArr) {
      markArr.onclick = function () {
        markArr.disabled = true;
        bsApi('mark_arrived', {}).then(function (res) {
          toast((res.orders_ready || 0) + ' سفارش آماده تحویل در آموزشگاه شد.', 'ok');
          loadDashboard();
        }).catch(function (err) {
          markArr.disabled = false;
          toast(err.message, 'err');
        });
      };
    }

    root.querySelectorAll('[data-ifilter]').forEach(function (btn) {
      btn.onclick = function () { invFilter = btn.getAttribute('data-ifilter'); render(); };
    });
    var iSearch = root.querySelector('#gbs-inv-search');
    if (iSearch) {
      iSearch.oninput = function (e) {
        invSearch = e.target.value;
        var pos = e.target.selectionStart;
        render();
        var next = root.querySelector('#gbs-inv-search');
        if (next) { next.focus(); try { next.setSelectionRange(pos, pos); } catch (_) {} }
      };
    }

    var addBk = root.querySelector('#gbs-add-book-btn');
    if (addBk) addBk.onclick = function () { openBookModal(null); };

    var syncBtn = root.querySelector('#gbs-sync-prices-btn');
    if (syncBtn) {
      syncBtn.onclick = function () {
        syncBtn.disabled = true;
        syncBtn.textContent = 'در حال دریافت قیمت‌ها...';
        bsApi('sync_prices', {}).then(function (res) {
          toast('بروزرسانی انجام شد (' + (res.books_updated || 0) + ' کتاب، ' + (res.inja_prices_found || 0) + ' قیمت اینجا‌بوک)', 'ok');
          loadDashboard();
        }).catch(function (err) {
          syncBtn.disabled = false;
          syncBtn.textContent = 'همگام‌سازی قیمت خرید از اینجا‌بوک';
          toast(err.message, 'err');
        });
      };
    }

    var pSearch = root.querySelector('#gbs-pkg-search');
    if (pSearch) {
      pSearch.oninput = function (e) {
        pkgSearch = e.target.value;
        var pos = e.target.selectionStart;
        render();
        var next = root.querySelector('#gbs-pkg-search');
        if (next) { next.focus(); try { next.setSelectionRange(pos, pos); } catch (_) {} }
      };
    }
    var addPkg = root.querySelector('#gbs-add-pkg-btn');
    if (addPkg) addPkg.onclick = function () { openPackageModal(''); };

    root.querySelectorAll('[data-edit-pkg]').forEach(function (btn) {
      btn.onclick = function () { openPackageModal(btn.getAttribute('data-edit-pkg')); };
    });
    root.querySelectorAll('[data-del-pkg]').forEach(function (btn) {
      btn.onclick = function () {
        var c = btn.getAttribute('data-del-pkg');
        armConfirm('delpkg-' + c, function () {
          bsApi('delete_package', { package_code: c }).then(function () {
            toast('پکیج ' + c + ' حذف شد.', 'ok');
            loadDashboard();
          }).catch(function (err) { toast(err.message, 'err'); });
        });
      };
    });

    root.querySelectorAll('[data-step-id]').forEach(function (btn) {
      btn.onclick = function () {
        var id = Number(btn.getAttribute('data-step-id'));
        var delta = Number(btn.getAttribute('data-delta'));
        btn.disabled = true;
        bsApi('adjust_stock', { book_id: id, delta: delta }).then(function (res) {
          for (var i = 0; i < data.books.length; i++) {
            if (Number(data.books[i].id) === id) {
              data.books[i].stock = res.stock;
              break;
            }
          }
          // Recompute warehouse copies locally for instant feedback
          var copies = 0, buyVal = 0;
          data.books.forEach(function (b) {
            if (Number(b.is_active) === 1) {
              copies += Number(b.stock) || 0;
              buyVal += (Number(b.stock) || 0) * (Number(b.buy_price) || 0);
            }
          });
          data.summary.warehouse_copies = copies;
          data.summary.warehouse_buy_value = buyVal;
          render();
        }).catch(function (err) {
          btn.disabled = false;
          toast(err.message, 'err');
        });
      };
    });

    root.querySelectorAll('[data-edit-book]').forEach(function (btn) {
      btn.onclick = function () {
        var id = Number(btn.getAttribute('data-edit-book'));
        var found = data.books.find(function (b) { return Number(b.id) === id; });
        if (found) openBookModal(found);
      };
    });
  }

  function ensureRoot() {
    var main = document.querySelector('#root main');
    if (!main) return false;
    root = document.getElementById('gz-bs-root');
    if (!root) {
      root = document.createElement('section');
      root.id = 'gz-bs-root';
      main.appendChild(root);
    }
    return true;
  }

  function openView() {
    active = true;
    document.documentElement.classList.add('gz-bs-open');
    document.documentElement.classList.remove('gz-finrep-open', 'gz-german-open', 'gz-gacc-open', 'gz-pay-open', 'gz-books-open');
    try {
      sessionStorage.setItem('gz-acc-section', 'bookstore');
      localStorage.setItem('gz-acc-section', 'bookstore');
    } catch (_) {}
    if (String(location.hash || '').toLowerCase().indexOf('#/bookstore') !== 0) {
      try { history.replaceState(null, '', '#/bookstore'); } catch (_) { location.hash = '#/bookstore'; }
    }
    updateNavStyles();
    loadDashboard();
  }

  function closeView() {
    if (!active) return;
    active = false;
    document.documentElement.classList.remove('gz-bs-open');
    updateNavStyles();
  }

  function updateNavStyles() {
    if (active) {
      document.querySelectorAll('aside nav .gz-nav-active').forEach(function (el) {
        if (el.getAttribute('data-gz-bs-nav') !== '1') {
          el.classList.remove('gz-nav-active');
        }
      });
    }
    document.querySelectorAll('button[data-gz-bs-nav="1"]').forEach(function (btn) {
      btn.className = (active ? (NAV_ON + ' gz-nav-active') : NAV_OFF) + ' gz-nav-item';
    });
  }

  function ensureNavButtons() {
    document.querySelectorAll('aside nav').forEach(function (nav) {
      if (nav.querySelector('button[data-gz-bs-nav="1"]')) return;
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.setAttribute('data-gz-bs-nav', '1');
      btn.setAttribute('data-gz-nav', 'bookstore');
      btn.className = (active ? (NAV_ON + ' gz-nav-active') : NAV_OFF) + ' gz-nav-item';
      btn.innerHTML = ICON_BOOK + '<span class="text-sm">کتاب‌فروشی و انبار</span>';
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        openView();
        var closeBtn = document.querySelector('aside button[aria-label="Close"], aside button[aria-label="بستن"]');
        if (window.innerWidth < 1024 && closeBtn) closeBtn.click();
      });
      nav.appendChild(btn);

      nav.addEventListener('click', function (ev) {
        var other = ev.target && ev.target.closest('button, a');
        if (other && other.getAttribute('data-gz-bs-nav') !== '1') {
          closeView();
        }
      }, true);
    });
    updateNavStyles();
  }

  function boot() {
    injectStyles();
    ensureNavButtons();
    if (String(location.hash || '').toLowerCase().indexOf('#/bookstore') === 0) {
      openView();
    }
    var mo = new MutationObserver(function () {
      ensureNavButtons();
      if (active && (!root || !root.isConnected)) {
        if (ensureRoot()) render();
      }
    });
    mo.observe(document.body, { childList: true, subtree: true });
    window.addEventListener('hashchange', function () {
      if (String(location.hash || '').toLowerCase().indexOf('#/bookstore') === 0) {
        openView();
      } else {
        closeView();
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
