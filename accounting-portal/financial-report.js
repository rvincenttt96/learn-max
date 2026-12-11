(function () {
  var origFetch = window.fetch;
  var activeReport = false;
  var root = null;
  var mode = 'full'; // 'full' (100% settled) | 'cash' (collected so far)
  var terms = [];
  var termId = '';
  var loading = false;
  var reportData = null;
  var enTeachersTotal = 0;
  var enTeachersPaid = 0;
  var enTeachersCount = 0;

  var NAV_BASE = 'w-full flex items-center gap-4 px-5 py-3.5 rounded-2xl transition-all duration-200 cursor-pointer';
  var NAV_ON = NAV_BASE + ' bg-gradient-to-r from-red-600 to-rose-700 text-white font-medium shadow-[0_0_20px_rgba(25, 56, 184,0.4)] border border-red-400/30';
  var NAV_OFF = NAV_BASE + ' text-slate-400 hover:text-red-300 hover:bg-red-950/20 border border-transparent';
  var ICON_REPORT = '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3v18h18"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/></svg>';

  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;')
      .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function money(n) {
    return (Math.round(Number(n) || 0)).toLocaleString('en-US');
  }

  function pct(part, total) {
    if (!total || total <= 0) return '0%';
    return (Math.round((part / total) * 1000) / 10) + '%';
  }

  function api(url) {
    return origFetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (res) {
      return res.json().then(function (json) {
        if (!res.ok) throw new Error((json && (json.error || json.message)) || ('HTTP ' + res.status));
        return json;
      });
    });
  }

  function injectStyles() {
    if (document.getElementById('gz-finrep-style')) return;
    var st = document.createElement('style');
    st.id = 'gz-finrep-style';
    st.textContent =
      'html.gz-finrep-open #root main > :not(#gz-finrep-root):not(header):not(#gz-mob-topbar){display:none!important;}' +
      'html:not(.gz-finrep-open) #gz-finrep-root{display:none!important;}' +
      'html.gz-finrep-open aside nav > :not([data-gz-finrep-nav="1"]),html.gz-finrep-open aside nav button:not([data-gz-finrep-nav="1"]),html.gz-finrep-open aside nav a:not([data-gz-finrep-nav="1"]){background:transparent!important;background-image:none!important;border-color:transparent!important;box-shadow:none!important;color:#94a3b8!important;}' +
      'html.gz-finrep-open aside nav > :not([data-gz-finrep-nav="1"]) svg,html.gz-finrep-open aside nav > :not([data-gz-finrep-nav="1"]) div,html.gz-finrep-open aside nav > :not([data-gz-finrep-nav="1"]) span{background-color:transparent!important;background-image:none!important;box-shadow:none!important;}' +
      'html.gz-finrep-open aside nav button[data-gz-finrep-nav="1"]{background:linear-gradient(90deg,rgba(81, 181, 178,0.34),rgba(159,18,57,0.16))!important;border:1px solid rgba(244,63,94,0.58)!important;color:#fff!important;box-shadow:0 0 22px rgba(81, 181, 178,0.28)!important;font-weight:700!important;}' +
      '#gz-finrep-root{width:100%;max-width:1320px;margin:0 auto;padding:24px 20px 56px;color:#f8fafc;direction:rtl;box-sizing:border-box;}' +
      '.gfr-head{display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:14px;margin-bottom:20px;}' +
      '.gfr-head h2{margin:0;font-size:1.38rem;font-weight:800;letter-spacing:-0.01em;}' +
      '.gfr-head p{margin:4px 0 0;color:#94a3b8;font-size:0.85rem;}' +
      '.gfr-acts{display:flex;align-items:center;gap:8px;flex-wrap:wrap;}' +
      '.gfr-select{background:#0f172a;border:1px solid rgba(255,255,255,0.14);color:#f8fafc;border-radius:10px;padding:8px 12px;font-size:0.84rem;min-height:38px;}' +
      '.gfr-btn{border:1px solid rgba(255,255,255,0.12);background:rgba(255,255,255,0.06);color:#f8fafc;border-radius:10px;padding:8px 14px;font-size:0.82rem;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:6px;transition:transform 140ms cubic-bezier(0.23,1,0.32,1),background-color 150ms ease,border-color 150ms ease;}' +
      '.gfr-btn:active{transform:scale(0.97);}' +
      '.gfr-btn-primary{background:linear-gradient(135deg,#1938B8,#51B5B2);border-color:rgba(251,113,133,0.4);color:#fff;}' +
      '.gfr-btn-green{background:rgba(16,185,129,0.16);border-color:rgba(52,211,153,0.42);color:#6ee7b7;}' +
      '.gfr-seg{display:inline-grid;grid-template-columns:1fr 1fr;gap:4px;background:#0b0f19;border:1px solid rgba(255,255,255,0.12);border-radius:12px;padding:4px;margin-bottom:18px;max-width:100%;}' +
      '.gfr-seg button{border:none;background:transparent;color:#94a3b8;border-radius:9px;padding:8px 16px;font-size:0.82rem;font-weight:700;cursor:pointer;white-space:nowrap;transition:transform 140ms cubic-bezier(0.23,1,0.32,1),background-color 150ms ease,color 150ms ease;}' +
      '.gfr-seg button:active{transform:scale(0.97);}' +
      '.gfr-seg button.is-on{background:linear-gradient(135deg,#2563eb,#4f46e5);color:#fff;}' +
      '.gfr-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin-bottom:20px;}' +
      '.gfr-kpi{background:rgba(15,23,42,0.72);border:1px solid rgba(255,255,255,0.09);box-shadow:inset 0 1px 0 rgba(255,255,255,0.08);border-radius:16px;padding:16px 18px;}' +
      '.gfr-kpi small{display:block;color:#94a3b8;font-size:0.78rem;margin-bottom:6px;}' +
      '.gfr-kpi strong{display:block;font-size:1.25rem;font-weight:800;font-variant-numeric:tabular-nums;}' +
      '.gfr-kpi .gfr-sub{margin-top:6px;font-size:0.76rem;color:#cbd5e1;font-variant-numeric:tabular-nums;}' +
      '.gfr-grid2{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,440px),1fr));gap:16px;margin-bottom:18px;}' +
      '.gfr-card{background:rgba(15,23,42,0.62);border:1px solid rgba(255,255,255,0.09);box-shadow:inset 0 1px 0 rgba(255,255,255,0.07);border-radius:18px;padding:18px;margin-bottom:16px;}' +
      '.gfr-card h3{margin:0 0 12px;font-size:1rem;font-weight:800;color:#f8fafc;display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;}' +
      '.gfr-tbl-wrap{overflow-x:auto;}' +
      '.gfr-tbl{width:100%;border-collapse:collapse;font-size:0.84rem;font-variant-numeric:tabular-nums;}' +
      '.gfr-tbl th,.gfr-tbl td{padding:10px 8px;border-bottom:1px solid rgba(255,255,255,0.07);text-align:right;white-space:nowrap;}' +
      '.gfr-tbl th{color:#94a3b8;font-weight:600;font-size:0.78rem;}' +
      '.gfr-tbl tr.is-total td{border-top:1px solid rgba(255,255,255,0.2);font-weight:800;color:#fff;background:rgba(255,255,255,0.03);}' +
      '.gfr-pos{color:#6ee7b7!important;}.gfr-warn{color:#fde68a!important;}.gfr-neg{color:#7DD3D1!important;}.gfr-info{color:#93c5fd!important;}' +
      '.gfr-bottom{background:linear-gradient(135deg,rgba(16,185,129,0.14),rgba(15,23,42,0.88));border:1px solid rgba(52,211,153,0.4);border-radius:18px;padding:18px 20px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px;}' +
      '.gfr-bottom.is-loss{background:linear-gradient(135deg,rgba(239,68,68,0.14),rgba(15,23,42,0.88));border-color:rgba(248,113,113,0.45);}' +
      '@media (max-width:640px){#gz-finrep-root{padding:16px 12px 44px;}.gfr-seg{width:100%;}.gfr-seg button{padding:8px 8px;font-size:0.76rem;}}' +
      '@media (prefers-reduced-motion:reduce){.gfr-btn,.gfr-seg button{transition:none!important;}.gfr-btn:active,.gfr-seg button:active{transform:none!important;}}' +
      '@media print{aside,header,nav,.gfr-acts,.gfr-seg{display:none!important;}body,html,#root,#gz-finrep-root{background:#fff!important;color:#111!important;padding:0!important;margin:0!important;}' +
      '.gfr-kpi,.gfr-card,.gfr-bottom{background:#fff!important;border:1px solid #cbd5e1!important;box-shadow:none!important;color:#111!important;break-inside:avoid;}' +
      '.gfr-tbl th,.gfr-tbl td,.gfr-kpi small,.gfr-kpi .gfr-sub,.gfr-head p{color:#1e293b!important;border-color:#cbd5e1!important;}' +
      '.gfr-pos{color:#047857!important;}.gfr-neg{color:#1D4ED8!important;}.gfr-warn{color:#b45309!important;}.gfr-info{color:#1d4ed8!important;}}';
    document.head.appendChild(st);
  }

  function currentTermName() {
    if (!termId || termId === 'all') return 'همه ترم‌ها';
    for (var i = 0; i < terms.length; i++) {
      if (String(terms[i].id) === String(termId)) return terms[i].name || ('ترم ' + termId);
    }
    return termId;
  }

  function computeTotals() {
    var d = reportData || {};
    var en = d.english || { count: 0, total: 0, paid: 0, debt: 0 };
    var de = d.german || { count: 0, total: 0, paid: 0, debt: 0 };
    var bk = d.bookstore || { sales_total: 0, buy_total: 0, net_profit: 0, postage_total: 0, order_count: 0 };
    var dePay = d.german_payroll || { total: 0, paid: 0, unpaid: 0, classesCount: 0, sessionsCount: 0, byTeacher: [] };
    var stPay = d.staff_payroll || { count: 0, total: 0, paid: 0, unpaid: 0 };
    var exp = d.expenses || { count: 0, total: 0, byCategory: [] };

    var revFull = (en.total || 0) + (de.total || 0) + (bk.net_profit || 0);
    var revCash = (en.paid || 0) + (de.paid || 0) + (bk.net_profit || 0);
    var totalDebt = (en.debt || 0) + (de.debt || 0);
    var tuitionFull = (en.total || 0) + (de.total || 0);

    var teachersTotal = (enTeachersTotal || 0) + (dePay.total || 0);
    var totalCosts = teachersTotal + (stPay.total || 0) + (exp.total || 0);

    var activeRev = mode === 'full' ? revFull : revCash;
    var netProfit = activeRev - totalCosts;

    return {
      en: en, de: de, bk: bk, dePay: dePay, stPay: stPay, exp: exp,
      revFull: revFull, revCash: revCash, totalDebt: totalDebt, tuitionFull: tuitionFull,
      teachersTotal: teachersTotal, totalCosts: totalCosts, activeRev: activeRev, netProfit: netProfit
    };
  }

  function exportCsv() {
    var t = computeTotals();
    var rows = [
      ['بخش', 'وصول‌شده تا امروز (تومان)', 'مانده مطالبات (تومان)', 'جمع فرض تسویه ۱۰۰٪ (تومان)'],
      ['شهریه دپارتمان انگلیسی (' + t.en.count + ' نفر)', t.en.paid, t.en.debt, t.en.total],
      ['شهریه دپارتمان آلمانی (' + t.de.count + ' نفر)', t.de.paid, t.de.debt, t.de.total],
      ['سود خالص کتاب‌فروشی (' + t.bk.order_count + ' سفارش)', t.bk.net_profit, 0, t.bk.net_profit],
      ['جمع کل درآمد خالص', t.revCash, t.totalDebt, t.revFull],
      ['', '', '', ''],
      ['بخش هزینه / حقوق', 'توضیح', 'پرداخت‌شده (تومان)', 'جمع کل تعهد (تومان)'],
      ['حقوق اساتید انگلیسی', enTeachersCount + ' استاد', enTeachersPaid, enTeachersTotal],
      ['حقوق اساتید آلمانی', t.dePay.classesCount + ' کلاس / ' + t.dePay.sessionsCount + ' جلسه', t.dePay.paid, t.dePay.total],
      ['حقوق کادر و پرسنل', t.stPay.count + ' فیش', t.stPay.paid, t.stPay.total],
      ['هزینه‌های جاری آموزشگاه', t.exp.count + ' ردیف', t.exp.total, t.exp.total],
      ['جمع کل هزینه‌ها و حقوق', '', '', t.totalCosts],
      ['سود / زیان خالص (فرض تسویه ۱۰۰٪)', '', '', t.revFull - t.totalCosts],
      ['تراز نقدی فعلی (وصول‌شده منهای کل هزینه‌ها)', '', '', t.revCash - t.totalCosts]
    ];
    var csv = '\uFEFF' + rows.map(function (r) {
      return r.map(function (cell) {
        var s = String(cell == null ? '' : cell).replace(/"/g, '""');
        return '"' + s + '"';
      }).join(',');
    }).join('\r\n');
    var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    var url = URL.createObjectURL(blob);
    var a = document.createElement('a');
    a.href = url;
    a.download = 'ghazal-financial-report-' + (termId || 'all') + '.csv';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
  }

  function render() {
    if (!root || !activeReport) return;
    var t = computeTotals();
    var termOpts = '<option value="all"' + (termId === 'all' ? ' selected' : '') + '>همه ترم‌ها</option>';
    terms.forEach(function (tm) {
      termOpts += '<option value="' + esc(tm.id) + '"' + (String(tm.id) === String(termId) ? ' selected' : '') + '>' + esc(tm.name) + '</option>';
    });

    var deRowsHtml = (t.dePay.byTeacher && t.dePay.byTeacher.length)
      ? t.dePay.byTeacher.map(function (row) {
          var rem = Math.max(0, (row.calculated || 0) - (row.paid || 0));
          return '<tr>' +
            '<td><strong>' + esc(row.teacherName) + '</strong></td>' +
            '<td>' + row.classes + ' کلاس</td>' +
            '<td>' + row.sessions + ' جلسه</td>' +
            '<td class="gfr-warn">' + money(row.calculated) + ' ت</td>' +
            '<td class="gfr-pos">' + money(row.paid) + ' ت</td>' +
            '<td class="' + (rem > 0 ? 'gfr-neg' : 'gfr-pos') + '">' + money(rem) + ' ت</td>' +
          '</tr>';
        }).join('')
      : '<tr><td colspan="6" style="text-align:center;color:#94a3b8;">هنوز کلاسی ثبت نشده است.</td></tr>';

    var expCatsHtml = (t.exp.byCategory && t.exp.byCategory.length)
      ? t.exp.byCategory.slice(0, 8).map(function (c) {
          return '<tr><td>' + esc(c.name) + '</td><td class="gfr-neg">' + money(c.amount) + ' تومان</td></tr>';
        }).join('')
      : '<tr><td colspan="2" style="text-align:center;color:#94a3b8;">هزینه جاری ثبت نشده است.</td></tr>';

    var html = '' +
      '<div class="gfr-head">' +
        '<div>' +
          '<h2>گزارش جامع مالی — <bdi>' + esc(currentTermName()) + '</bdi></h2>' +
          '<p>تلفیق شهریه انگلیسی، شهریه و حقوق اساتید آلمانی، کتاب‌فروشی، حقوق کادر و هزینه‌های جاری</p>' +
        '</div>' +
        '<div class="gfr-acts">' +
          '<select class="gfr-select" id="gfrTermSelect">' + termOpts + '</select>' +
          '<button type="button" class="gfr-btn" id="gfrRefreshBtn">بروزرسانی</button>' +
          '<button type="button" class="gfr-btn gfr-btn-green" id="gfrCsvBtn">خروجی اکسل</button>' +
          '<button type="button" class="gfr-btn gfr-btn-primary" id="gfrPrintBtn">چاپ / PDF</button>' +
        '</div>' +
      '</div>' +
      '<div class="gfr-seg" role="tablist">' +
        '<button type="button" data-gfr-mode="full" class="' + (mode === 'full' ? 'is-on' : '') + '">فرض تسویه ۱۰۰٪ (کامل)</button>' +
        '<button type="button" data-gfr-mode="cash" class="' + (mode === 'cash' ? 'is-on' : '') + '">نقدی وصول‌شده تا امروز</button>' +
      '</div>';

    if (loading && !reportData) {
      root.innerHTML = html + '<div class="gfr-card" style="text-align:center;padding:40px;color:#94a3b8;">در حال محاسبه گزارش جامع مالی…</div>';
      bindEvents();
      return;
    }

    html += '' +
      '<div class="gfr-kpis">' +
        '<div class="gfr-kpi">' +
          '<small>' + (mode === 'full' ? 'جمع کل درآمد خالص (فرض تسویه ۱۰۰٪)' : 'درآمد نقدی وصول‌شده تا امروز') + '</small>' +
          '<strong class="gfr-info">' + money(t.activeRev) + ' تومان</strong>' +
          '<div class="gfr-sub">مانده مطالبات کل: <span class="gfr-warn">' + money(t.totalDebt) + ' ت</span></div>' +
        '</div>' +
        '<div class="gfr-kpi">' +
          '<small>جمع کل حقوق و هزینه‌ها</small>' +
          '<strong class="gfr-neg">' + money(t.totalCosts) + ' تومان</strong>' +
          '<div class="gfr-sub">حقوق اساتید: ' + money(t.teachersTotal) + ' ت · کادر و هزینه: ' + money((t.stPay.total || 0) + (t.exp.total || 0)) + ' ت</div>' +
        '</div>' +
        '<div class="gfr-kpi">' +
          '<small>' + (t.netProfit >= 0 ? 'سود خالص' : 'زیان / کسری خالص') + ' (' + (mode === 'full' ? 'فرض تسویه ۱۰۰٪' : 'نقدی') + ')</small>' +
          '<strong class="' + (t.netProfit >= 0 ? 'gfr-pos' : 'gfr-neg') + '">' + money(t.netProfit) + ' تومان</strong>' +
          '<div class="gfr-sub">حاشیه سود: ' + pct(t.netProfit, t.activeRev) + '</div>' +
        '</div>' +
        '<div class="gfr-kpi">' +
          '<small>نسبت حقوق اساتید به کل شهریه</small>' +
          '<strong class="gfr-warn">' + pct(t.teachersTotal, t.tuitionFull) + '</strong>' +
          '<div class="gfr-sub">انگلیسی: ' + money(enTeachersTotal) + ' ت · آلمانی: ' + money(t.dePay.total) + ' ت</div>' +
        '</div>' +
      '</div>' +

      '<div class="gfr-card">' +
        '<h3><span>۱. تفکیک درآمدها</span><small style="color:#94a3b8;font-weight:500;">مبالغ به تومان</small></h3>' +
        '<div class="gfr-tbl-wrap"><table class="gfr-tbl">' +
          '<thead><tr><th>ردیف درآمد</th><th>تعداد</th><th>وصول‌شده تا امروز</th><th>مانده مطالبات</th><th>جمع به فرض تسویه ۱۰۰٪</th></tr></thead>' +
          '<tbody>' +
            '<tr><td>شهریه دپارتمان انگلیسی</td><td>' + t.en.count + ' نفر</td><td class="gfr-pos">' + money(t.en.paid) + '</td><td class="gfr-warn">' + money(t.en.debt) + '</td><td><strong>' + money(t.en.total) + '</strong></td></tr>' +
            '<tr><td>شهریه دپارتمان آلمانی</td><td>' + t.de.count + ' نفر</td><td class="gfr-pos">' + money(t.de.paid) + '</td><td class="gfr-warn">' + money(t.de.debt) + '</td><td><strong>' + money(t.de.total) + '</strong></td></tr>' +
            '<tr><td>سود خالص کتاب‌فروشی <small style="color:#94a3b8;">(فروش ' + money(t.bk.sales_total) + ' − خرید ' + money(t.bk.buy_total) + ')</small></td><td>' + t.bk.order_count + ' سفارش</td><td class="gfr-pos">' + money(t.bk.net_profit) + '</td><td>—</td><td><strong>' + money(t.bk.net_profit) + '</strong></td></tr>' +
            '<tr class="is-total"><td>جمع کل درآمد خالص</td><td>—</td><td class="gfr-pos">' + money(t.revCash) + '</td><td class="gfr-warn">' + money(t.totalDebt) + '</td><td class="gfr-info">' + money(t.revFull) + '</td></tr>' +
          '</tbody>' +
        '</table></div>' +
      '</div>' +

      '<div class="gfr-grid2">' +
        '<div class="gfr-card">' +
          '<h3><span>۲. خلاصه حقوق و هزینه‌ها</span></h3>' +
          '<div class="gfr-tbl-wrap"><table class="gfr-tbl">' +
            '<thead><tr><th>ردیف هزینه</th><th>جزئیات</th><th>جمع کل تعهد (تومان)</th></tr></thead>' +
            '<tbody>' +
              '<tr><td>حقوق اساتید انگلیسی</td><td>' + enTeachersCount + ' استاد</td><td class="gfr-neg">' + money(enTeachersTotal) + '</td></tr>' +
              '<tr><td>حقوق اساتید آلمانی</td><td>' + t.dePay.classesCount + ' کلاس · ' + t.dePay.sessionsCount + ' جلسه</td><td class="gfr-neg">' + money(t.dePay.total) + '</td></tr>' +
              '<tr><td>حقوق کادر و پرسنل</td><td>' + t.stPay.count + ' فیش</td><td class="gfr-neg">' + money(t.stPay.total) + '</td></tr>' +
              '<tr><td>هزینه‌های جاری آموزشگاه</td><td>' + t.exp.count + ' ردیف</td><td class="gfr-neg">' + money(t.exp.total) + '</td></tr>' +
              '<tr class="is-total"><td>جمع کل هزینه‌ها و حقوق</td><td>—</td><td class="gfr-neg">' + money(t.totalCosts) + '</td></tr>' +
            '</tbody>' +
          '</table></div>' +
        '</div>' +

        '<div class="gfr-card">' +
          '<h3><span>۳. ریز مطالبات اساتید آلمانی</span><small style="color:#fde68a;">جمع: ' + money(t.dePay.total) + ' تومان</small></h3>' +
          '<div class="gfr-tbl-wrap"><table class="gfr-tbl">' +
            '<thead><tr><th>استاد</th><th>کلاس</th><th>جلسات</th><th>کل حق‌التدریس</th><th>پرداخت‌شده</th><th>مانده</th></tr></thead>' +
            '<tbody>' + deRowsHtml + '</tbody>' +
          '</table></div>' +
        '</div>' +
      '</div>' +

      (t.exp.byCategory && t.exp.byCategory.length ? (
        '<div class="gfr-card">' +
          '<h3><span>۴. تفکیک هزینه‌های جاری</span><small style="color:#7DD3D1;">جمع: ' + money(t.exp.total) + ' تومان</small></h3>' +
          '<div class="gfr-tbl-wrap"><table class="gfr-tbl"><thead><tr><th>عنوان / دسته‌بندی</th><th>مبلغ</th></tr></thead><tbody>' + expCatsHtml + '</tbody></table></div>' +
        '</div>'
      ) : '') +

      '<div class="gfr-bottom' + (t.netProfit < 0 ? ' is-loss' : '') + '">' +
        '<div>' +
          '<div style="font-size:0.84rem;color:#cbd5e1;margin-bottom:4px;">نتیجه نهایی (' + (mode === 'full' ? 'به فرض تسویه ۱۰۰٪ بدهکاران' : 'بر اساس نقدینگی وصول‌شده تا امروز') + ')</div>' +
          '<div style="font-size:1.45rem;font-weight:900;font-variant-numeric:tabular-nums;" class="' + (t.netProfit >= 0 ? 'gfr-pos' : 'gfr-neg') + '">' +
            (t.netProfit >= 0 ? 'سود خالص: ' : 'کسری خالص: ') + money(Math.abs(t.netProfit)) + ' تومان' +
          '</div>' +
        '</div>' +
        '<div style="text-align:left;font-size:0.84rem;color:#cbd5e1;font-variant-numeric:tabular-nums;">' +
          '<div>سود فرض ۱۰۰٪: <strong class="' + ((t.revFull - t.totalCosts) >= 0 ? 'gfr-pos' : 'gfr-neg') + '">' + money(t.revFull - t.totalCosts) + ' ت</strong></div>' +
          '<div>تراز نقدی فعلی: <strong class="' + ((t.revCash - t.totalCosts) >= 0 ? 'gfr-pos' : 'gfr-neg') + '">' + money(t.revCash - t.totalCosts) + ' ت</strong></div>' +
        '</div>' +
      '</div>';

    root.innerHTML = html;
    bindEvents();
  }

  function bindEvents() {
    if (!root) return;
    var sel = root.querySelector('#gfrTermSelect');
    if (sel) {
      sel.onchange = function () {
        termId = sel.value || 'all';
        try {
          sessionStorage.setItem('gz-acc-term', termId);
          localStorage.setItem('gz-acc-term', termId);
        } catch (e) {}
        loadData();
      };
    }
    var ref = root.querySelector('#gfrRefreshBtn');
    if (ref) ref.onclick = function () { loadData(); };
    var csv = root.querySelector('#gfrCsvBtn');
    if (csv) csv.onclick = exportCsv;
    var prt = root.querySelector('#gfrPrintBtn');
    if (prt) prt.onclick = function () { window.print(); };
    root.querySelectorAll('[data-gfr-mode]').forEach(function (b) {
      b.onclick = function () {
        mode = b.getAttribute('data-gfr-mode') || 'full';
        render();
      };
    });
  }

  function loadData() {
    loading = true;
    render();
    var pTerms = terms.length ? Promise.resolve(terms) : api('/api/terms').then(function (list) {
      terms = Array.isArray(list) ? list : [];
      if (!termId) {
        var saved = '';
        try { saved = sessionStorage.getItem('gz-acc-term') || localStorage.getItem('gz-acc-term') || ''; } catch (e) {}
        if (saved && terms.some(function (t) { return String(t.id) === String(saved); })) {
          termId = saved;
        } else if (terms.length) {
          var activeT = terms.filter(function (t) { return t.isActive || t.status === 'active'; })[0] || terms[0];
          termId = String(activeT.id);
        } else {
          termId = 'all';
        }
      }
      return terms;
    }).catch(function () { return []; });

    pTerms.then(function () {
      var qTerm = termId || 'all';
      var pRep = api('/german-api.php?action=financial_report&termId=' + encodeURIComponent(qTerm) + '&_t=' + Date.now());
      var pEnPay = (qTerm && qTerm !== 'all')
        ? api('/api/teacher_stats?termId=' + encodeURIComponent(qTerm) + '&_t=' + Date.now()).catch(function () { return null; })
        : Promise.resolve(null);

      return Promise.all([pRep, pEnPay]);
    }).then(function (res) {
      reportData = res[0] || null;
      var enStats = res[1];
      enTeachersTotal = 0;
      enTeachersPaid = 0;
      enTeachersCount = 0;
      if (enStats && Array.isArray(enStats.teachers)) {
        enTeachersCount = enStats.teachers.length;
        enStats.teachers.forEach(function (t) {
          var amt = Number(t.totalSalary || t.salary || t.payable || t.amount || 0);
          enTeachersTotal += amt;
          if (t.paid || t.status === 'paid') enTeachersPaid += amt;
        });
      }
      loading = false;
      render();
    }).catch(function () {
      loading = false;
      render();
    });
  }

  function ensureRoot() {
    var main = document.querySelector('#root main');
    if (!main) return null;
    if (!root || !root.isConnected) {
      root = document.getElementById('gz-finrep-root');
      if (!root) {
        root = document.createElement('div');
        root.id = 'gz-finrep-root';
        main.appendChild(root);
      }
    }
    return root;
  }

  function openReport() {
    injectStyles();
    activeReport = true;
    document.documentElement.classList.remove('gz-german-open');
    document.documentElement.classList.add('gz-finrep-open');
    try {
      sessionStorage.setItem('gz-acc-section', 'financial_report');
      localStorage.setItem('gz-acc-section', 'financial_report');
      if (String(location.hash || '').indexOf('#/financial_report') !== 0) {
        history.replaceState(null, '', '#/financial_report' + (termId ? ('?term=' + encodeURIComponent(termId)) : ''));
      }
    } catch (e) {}
    ensureRoot();
    updateNavStyles();
    loadData();
  }

  function closeReport() {
    if (!activeReport) return;
    activeReport = false;
    document.documentElement.classList.remove('gz-finrep-open');
    updateNavStyles();
  }

  function updateNavStyles() {
    document.querySelectorAll('button[data-gz-finrep-nav="1"]').forEach(function (btn) {
      btn.className = activeReport ? NAV_ON : NAV_OFF;
    });
  }

  function ensureNavButtons() {
    document.querySelectorAll('aside nav').forEach(function (nav) {
      if (nav.querySelector('button[data-gz-finrep-nav="1"]')) return;
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.setAttribute('data-gz-finrep-nav', '1');
      btn.className = activeReport ? NAV_ON : NAV_OFF;
      btn.innerHTML = ICON_REPORT + '<span class="text-sm">گزارش جامع مالی</span>';
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        openReport();
        var closeBtn = document.querySelector('aside button[aria-label="Close"], aside button[aria-label="بستن"]');
        if (window.innerWidth < 1024 && closeBtn) closeBtn.click();
      });
      nav.appendChild(btn);

      nav.addEventListener('click', function (ev) {
        var other = ev.target && ev.target.closest('button');
        if (other && other.getAttribute('data-gz-finrep-nav') !== '1') {
          closeReport();
        }
      }, true);
    });
    updateNavStyles();
  }

  function boot() {
    injectStyles();
    ensureNavButtons();
    if (String(location.hash || '').toLowerCase().indexOf('#/financial_report') === 0) {
      openReport();
    }
    var mo = new MutationObserver(function () {
      ensureNavButtons();
      if (activeReport && (!root || !root.isConnected)) {
        if (ensureRoot()) render();
      }
    });
    mo.observe(document.body, { childList: true, subtree: true });
    window.addEventListener('hashchange', function () {
      if (String(location.hash || '').toLowerCase().indexOf('#/financial_report') === 0) {
        openReport();
      } else {
        closeReport();
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
