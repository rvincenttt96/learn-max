(function () {
  var origFetch = window.fetch;
  var activeGerman = false;
  var root = null;
  var modalWrap = null;
  var toastEl = null;
  var toastTimer = 0;
  var gStudents = [];
  var gSummary = { count: 0, totalPayable: 0, amountPaid: 0, debt: 0, paidCount: 0, unpaidCount: 0 };
  var gTerms = [];
  var gTeachers = [];
  var gTermId = '';
  var enDebtors = [];
  var enDebtorsLoadedAt = 0;

  var NAV_BASE = 'w-full flex items-center gap-4 px-5 py-3.5 rounded-2xl transition-all duration-200 cursor-pointer';
  var NAV_ON = NAV_BASE + ' bg-gradient-to-r from-red-600 to-rose-700 text-white font-medium shadow-[0_0_20px_rgba(25, 56, 184,0.4)] border border-red-400/30';
  var NAV_OFF = NAV_BASE + ' text-slate-400 hover:text-red-300 hover:bg-red-950/20 border border-transparent';
  var ICON_GERMAN_REG = '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>';

  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;')
      .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function money(n) {
    return (Number(n) || 0).toLocaleString('en-US');
  }

  function api(url, opt) {
    opt = opt || {};
    opt.credentials = 'same-origin';
    opt.headers = Object.assign({ Accept: 'application/json' }, opt.headers || {});
    return origFetch(url, opt).then(function (res) {
      return res.json().then(function (json) {
        if (!res.ok || !json || json.ok === false) {
          throw new Error((json && (json.error || json.message)) || ('HTTP ' + res.status));
        }
        return json;
      });
    });
  }

  function injectStyles() {
    if (document.getElementById('gz-german-style')) return;
    var st = document.createElement('style');
    st.id = 'gz-german-style';
    st.textContent =
      ':root{--gz-ease-out:cubic-bezier(0.23,1,0.32,1);--gz-ease-in-out:cubic-bezier(0.77,0,0.175,1);}' +
      'html.gz-german-open #root main > :not(#gz-german-root):not(header):not(#gz-mob-topbar){display:none!important;}' +
      '#gz-german-root{width:100%;padding:24px 22px 48px;color:#f8fafc;direction:rtl;max-width:1360px;margin:0 auto;}' +
      '.gzg-head{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px;margin-bottom:22px;}' +
      '.gzg-head h2{margin:0;font-size:1.38rem;font-weight:800;letter-spacing:-0.01em;}' +
      '.gzg-head p{margin:4px 0 0;color:#94a3b8;font-size:0.86rem;}' +
      '.gzg-head-acts{display:flex;align-items:center;gap:10px;flex-wrap:wrap;}' +
      '.gzg-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;margin-bottom:20px;}' +
      '.gzg-stat{background:rgba(255,255,255,0.035);border:1px solid rgba(255,255,255,0.08);border-radius:16px;padding:15px 18px;transition:border-color 150ms ease,background-color 150ms ease;}' +
      '.gzg-stat:hover{border-color:rgba(255,255,255,0.15);background:rgba(255,255,255,0.05);}' +
      '.gzg-stat small{display:block;color:#94a3b8;font-size:0.78rem;margin-bottom:6px;}' +
      '.gzg-stat strong{font-size:1.18rem;font-weight:800;font-variant-numeric:tabular-nums;}' +
      '.gzg-card{background:rgba(255,255,255,0.03);border:1px solid rgba(255,255,255,0.08);border-radius:18px;padding:18px;margin-bottom:18px;overflow:visible;}' +
      '.gzg-card-bar{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px;}' +
      '.gzg-search{background:rgba(15,17,26,0.9);border:1px solid rgba(255,255,255,0.12);color:#fff;border-radius:11px;padding:8px 13px;font-size:0.86rem;min-width:240px;transition:border-color 150ms ease;}' +
      '.gzg-search:focus{outline:none;border-color:rgba(81, 181, 178,0.7);}' +
      '.gzg-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px;}' +
      '.gzg-field{min-width:0;position:relative;}' +
      '.gzg-field label{display:block;font-size:0.78rem;color:#cbd5e1;margin-bottom:5px;}' +
      '.gzg-field input,.gzg-field select{width:100%;background:#0c0d14;border:1px solid rgba(255,255,255,0.13);color:#fff;border-radius:10px;padding:9px 11px;font-size:0.87rem;font-variant-numeric:tabular-nums;transition:border-color 150ms ease;}' +
      '.gzg-field input:focus,.gzg-field select:focus{outline:none;border-color:#51B5B2;}' +
      '#gz-german-root .gz-term-wrap{width:100%;max-width:100%;position:relative;}' +
      '#gz-german-root .gz-term-trigger{width:100%!important;min-width:0!important;max-width:100%!important;box-sizing:border-box;justify-content:space-between;padding:8px 12px!important;height:40px!important;}' +
      '#gz-german-root .gzg-head .gz-term-wrap{width:auto;min-width:230px;}' +
      '#gz-german-root .gz-term-menu{z-index:9999!important;right:0;left:auto;min-width:240px;}' +
      '.gzg-btn{border:none;border-radius:10px;padding:9px 15px;font-size:0.84rem;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:6px;transition:transform 160ms var(--gz-ease-out),background-color 150ms ease,opacity 150ms ease,border-color 150ms ease;}' +
      '.gzg-btn:hover{opacity:0.93;}' +
      '.gzg-btn:active,.gzg-paylink-inline:active,.gzg-pill:active{transform:scale(0.97)!important;}' +
      '.gzg-btn-primary{background:linear-gradient(135deg,#1938B8,#51B5B2);color:#fff;box-shadow:0 6px 20px rgba(81, 181, 178,0.28);}' +
      '.gzg-btn-blue{background:linear-gradient(135deg,#2563eb,#4f46e5);color:#fff;}' +
      '.gzg-btn-green{background:rgba(16,185,129,0.15);border:1px solid rgba(16,185,129,0.42);color:#6ee7b7;}' +
      '.gzg-btn-ghost{background:rgba(255,255,255,0.06);border:1px solid rgba(255,255,255,0.1);color:#e2e8f0;}' +
      '.gzg-btn-danger{background:rgba(239,68,68,0.14);border:1px solid rgba(239,68,68,0.32);color:#7DD3D1;}' +
      '.gzg-btn-sm{padding:5px 10px;font-size:0.76rem;border-radius:8px;}' +
      '.gzg-table-wrap{overflow-x:auto;}' +
      '.gzg-table{width:100%;border-collapse:collapse;font-size:0.86rem;font-variant-numeric:tabular-nums;}' +
      '.gzg-table th,.gzg-table td{padding:11px 10px;border-bottom:1px solid rgba(255,255,255,0.06);text-align:right;white-space:nowrap;}' +
      '.gzg-table th{color:#94a3b8;font-weight:600;font-size:0.8rem;}' +
      '.gzg-table tbody tr{transition:background-color 140ms ease;}' +
      '.gzg-table tbody tr:hover{background:rgba(255,255,255,0.03);}' +
      '.gzg-chip{display:inline-flex;align-items:center;padding:3px 10px;border-radius:999px;font-size:0.76rem;font-weight:700;}' +
      '.gzg-chip.paid{background:rgba(16,185,129,0.16);color:#6ee7b7;border:1px solid rgba(16,185,129,0.32);}' +
      '.gzg-chip.unpaid{background:rgba(245,158,11,0.16);color:#fcd34d;border:1px solid rgba(245,158,11,0.32);}' +
      '.gzg-chip.pending{background:rgba(148,163,184,0.16);color:#cbd5e1;border:1px solid rgba(148,163,184,0.28);}' +
      '.gzg-paylink-inline{background:linear-gradient(135deg,#2563eb,#4f46e5)!important;color:#fff!important;border:none!important;border-radius:8px!important;padding:4px 10px!important;font-size:0.75rem!important;font-weight:700!important;cursor:pointer!important;margin-right:6px!important;transition:transform 160ms var(--gz-ease-out),opacity 150ms ease!important;}' +
      /* Interruptible CSS-transition modal (emil-design-eng: scale 0.95 -> 1, ease-out 200ms) */
      '.gzg-modal-bg{position:fixed;inset:0;background:rgba(5,6,10,0.72);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);z-index:99999;display:flex;align-items:center;justify-content:center;padding:16px;direction:rtl;opacity:0;transition:opacity 200ms var(--gz-ease-out);}' +
      '.gzg-modal-bg[data-open="1"]{opacity:1;}' +
      '.gzg-modal{width:100%;max-width:520px;background:#11131c;border:1px solid rgba(255,255,255,0.13);border-radius:20px;padding:22px;color:#fff;box-shadow:0 24px 64px rgba(0,0,0,0.65);transform:scale(0.95);opacity:0;transition:transform 200ms var(--gz-ease-out),opacity 200ms var(--gz-ease-out);}' +
      '.gzg-modal.is-wide{max-width:740px;}' +
      '.gzg-modal-bg[data-open="1"] .gzg-modal{transform:scale(1);opacity:1;}' +
      '.gzg-modal-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;}' +
      '.gzg-modal-head h3{margin:0;font-size:1.08rem;font-weight:800;}' +
      '.gzg-pills{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;}' +
      '.gzg-pill{background:rgba(255,255,255,0.06);border:1px solid rgba(255,255,255,0.14);color:#e2e8f0;border-radius:999px;padding:6px 14px;font-size:0.82rem;font-weight:700;cursor:pointer;font-variant-numeric:tabular-nums;transition:transform 150ms var(--gz-ease-out),background-color 140ms ease,border-color 140ms ease;}' +
      '.gzg-pill.is-on{background:rgba(81, 181, 178,0.22);border-color:#51B5B2;color:#fff;}' +
      '.gzg-seg{display:grid;grid-template-columns:1fr 1fr;gap:4px;background:rgba(11,15,25,0.85);border:1px solid rgba(255,255,255,0.1);border-radius:12px;padding:4px;margin-bottom:12px;}' +
      '.gzg-seg button{border:none;background:transparent;color:#94a3b8;border-radius:9px;padding:8px 10px;font-size:0.82rem;font-weight:700;cursor:pointer;transition:transform 150ms var(--gz-ease-out),background-color 150ms ease,color 150ms ease;}' +
      '.gzg-seg button:active{transform:scale(0.97);}' +
      '.gzg-seg button.is-on{background:linear-gradient(135deg,#2563eb,#4f46e5);color:#fff;box-shadow:0 4px 14px rgba(37,99,235,0.3);}' +
      '.gzg-ttl-bar{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-bottom:12px;padding:8px 12px;background:rgba(255,255,255,0.03);border:1px solid rgba(255,255,255,0.08);box-shadow:inset 0 1px 0 rgba(255,255,255,0.06);border-radius:12px;}' +
      '.gzg-ttl-bar > span{font-size:0.8rem;color:#cbd5e1;font-weight:600;}' +
      '.gzg-ttl-bar .gzg-pills{margin:0;gap:6px;}' +
      '.gzg-term-chips{display:flex;flex-wrap:wrap;gap:5px;margin-top:4px;width:100%;}' +
      '.gzg-term-chip{font-size:0.72rem;color:#cbd5e1;background:rgba(255,255,255,0.05);border:1px solid rgba(255,255,255,0.1);border-radius:7px;padding:2px 7px;font-variant-numeric:tabular-nums;}' +
      '.gzg-term-chip.is-past{background:rgba(239,68,68,0.12);border-color:rgba(239,68,68,0.3);color:#7DD3D1;}' +
      /* Sonner-style interruptible bottom toast */
      '.gzg-toast{position:fixed;bottom:22px;left:22px;z-index:100000;min-width:260px;max-width:400px;background:#151823;border:1px solid rgba(255,255,255,0.14);border-radius:14px;padding:12px 16px;color:#f8fafc;font-size:0.87rem;font-weight:600;box-shadow:0 16px 40px rgba(0,0,0,0.55);direction:rtl;transform:translateY(140%);opacity:0;pointer-events:none;transition:transform 360ms var(--gz-ease-out),opacity 260ms ease;}' +
      '.gzg-toast[data-show="1"]{transform:translateY(0);opacity:1;pointer-events:auto;}' +
      '.gzg-toast.is-ok{border-color:rgba(16,185,129,0.5);color:#6ee7b7;}' +
      '.gzg-toast.is-err{border-color:rgba(239,68,68,0.5);color:#7DD3D1;}' +
      '.gzg-en-bulk-bar{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;background:rgba(37,99,235,0.1);border:1px solid rgba(59,130,246,0.32);border-radius:14px;padding:11px 16px;margin-bottom:14px;direction:rtl;color:#f8fafc;}' +
      /* Polish React Edit Payment modal per vibe-ui-suite + emil-design-eng */
      '.gzg-ep-backdrop{position:fixed!important;inset:0!important;z-index:9990!important;display:flex!important;align-items:center!important;justify-content:center!important;padding:16px!important;background:rgba(2,6,23,0.78)!important;backdrop-filter:blur(8px)!important;-webkit-backdrop-filter:blur(8px)!important;}' +
      '.gzg-ep-modal{background:#0f172a!important;border:1px solid rgba(255,255,255,0.14)!important;box-shadow:0 24px 64px rgba(0,0,0,0.72),inset 0 1px 0 rgba(255,255,255,0.09)!important;border-radius:20px!important;width:100%!important;max-width:520px!important;max-height:88vh!important;max-height:88dvh!important;overflow-y:auto!important;overscroll-behavior:contain;padding:20px 22px!important;margin:0!important;scrollbar-width:thin;scrollbar-color:rgba(148,163,184,0.32) transparent;}' +
      '.gzg-ep-modal::-webkit-scrollbar{width:6px;}.gzg-ep-modal::-webkit-scrollbar-thumb{background:rgba(148,163,184,0.32);border-radius:99px;}' +
      '.gzg-ep-phone-box{margin:0 0 14px;padding:12px 14px;border-radius:14px;background:rgba(11,15,25,0.88);border:1px solid rgba(255,255,255,0.12);box-shadow:inset 0 1px 0 rgba(255,255,255,0.06);direction:rtl;}' +
      '.gzg-ep-phone-box label{display:block;font-size:0.8rem;font-weight:700;color:#cbd5e1;margin-bottom:7px;}' +
      '.gzg-ep-phone-row{display:flex;align-items:center;gap:8px;flex-wrap:wrap;}' +
      '.gzg-ep-phone-input{flex:1 1 160px;min-height:42px;background:#0b0f19;border:1px solid rgba(255,255,255,0.16);border-radius:10px;padding:8px 12px;color:#f8fafc;font-size:0.94rem;font-variant-numeric:tabular-nums;direction:ltr;text-align:left;outline:none;transition:border-color 150ms ease,box-shadow 150ms ease;}' +
      '.gzg-ep-phone-input:focus{border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,0.22);}' +
      '.gzg-ep-save-btn{background:linear-gradient(135deg,#51B5B2,#152A8C)!important;color:#fff!important;border:1px solid rgba(251,113,133,0.45)!important;border-radius:12px!important;min-height:46px!important;font-weight:800!important;box-shadow:0 8px 22px rgba(81, 181, 178,0.32)!important;transition:transform 130ms cubic-bezier(0.23,1,0.32,1)!important;}' +
      '.gzg-ep-save-btn:active{transform:scale(0.97)!important;}' +
      /* Minimal Bookstore Picker inside React "کتاب" section (zero clutter) */
      '.gzg-bk-pick{margin:0 0 10px;padding:10px 12px;border-radius:12px;background:rgba(16,185,129,0.07);border:1px solid rgba(52,211,153,0.28);direction:rtl;}' +
      '.gzg-bk-pick select{width:100%;min-height:40px;background:#0b0f19;border:1px solid rgba(255,255,255,0.15);color:#f8fafc;border-radius:10px;padding:7px 10px;font-size:0.84rem;outline:none;}' +
      '.gzg-bk-pills{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px;}' +
      '.gzg-bk-pill{display:inline-flex;align-items:center;gap:6px;padding:4px 9px;border-radius:999px;background:rgba(15,23,42,0.9);border:1px solid rgba(255,255,255,0.14);color:#e2e8f0;font-size:0.75rem;font-variant-numeric:tabular-nums;}' +
      '.gzg-bk-pill button{border:none;background:transparent;color:#7DD3D1;font-size:0.9rem;line-height:1;cursor:pointer;padding:0 2px;}' +
      '.gzg-bk-deliv{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:8px;font-size:0.76rem;color:#cbd5e1;}' +
      '.gzg-bk-deliv label{display:inline-flex;align-items:center;gap:6px;cursor:pointer;margin:0;}' +
      '.gzg-en-bulk-info{font-size:0.86rem;color:#cbd5e1;font-variant-numeric:tabular-nums;}' +
      '.gzg-en-bulk-info strong{color:#93c5fd;}' +
      '.gzg-bulk-list{max-height:280px;overflow-y:auto;border:1px solid rgba(255,255,255,0.09);border-radius:12px;background:rgba(0,0,0,0.22);margin:12px 0;}' +
      '.gzg-bulk-row{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:9px 12px;border-bottom:1px solid rgba(255,255,255,0.06);font-size:0.84rem;font-variant-numeric:tabular-nums;}' +
      '.gzg-bulk-row:last-child{border-bottom:none;}' +
      '.gzg-bulk-row label{display:flex;align-items:center;gap:8px;cursor:pointer;margin:0;flex:1;min-width:0;}' +
      '.gzg-bulk-row input[type="checkbox"]{width:16px;height:16px;accent-color:#3b82f6;cursor:pointer;flex-shrink:0;}' +
      '.gzg-bulk-st{font-size:0.75rem;font-weight:700;padding:2px 8px;border-radius:999px;white-space:nowrap;}' +
      '.gzg-bulk-st.wait{background:rgba(148,163,184,0.14);color:#94a3b8;}' +
      '.gzg-bulk-st.send{background:rgba(59,130,246,0.2);color:#93c5fd;}' +
      '.gzg-bulk-st.ok{background:rgba(16,185,129,0.2);color:#6ee7b7;}' +
      '.gzg-bulk-st.err{background:rgba(239,68,68,0.2);color:#7DD3D1;}' +
      '.gzg-prog-track{height:8px;border-radius:999px;background:rgba(255,255,255,0.08);overflow:hidden;margin:10px 0 6px;}' +
      '.gzg-prog-fill{height:100%;width:0%;background:linear-gradient(90deg,#2563eb,#10b981);border-radius:999px;transition:width 260ms var(--gz-ease-out);}' +
      '.gzg-bk-ov{background:rgba(255,255,255,0.03);border:1px solid rgba(255,255,255,0.085);box-shadow:inset 0 1px 0 rgba(255,255,255,0.08);border-radius:20px;padding:18px 20px;margin:16px 0 20px;direction:rtl;color:#f8fafc;transition:opacity 180ms var(--gz-ease-out),border-color 150ms ease;}' +
      '.gzg-bk-ov:hover{border-color:rgba(255,255,255,0.14);}' +
      '.gzg-bk-ov[data-loading="1"]{opacity:0.65;}' +
      '.gzg-bk-ov-head{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px;}' +
      '.gzg-bk-ov-title{display:flex;align-items:center;gap:10px;flex-wrap:wrap;}' +
      '.gzg-bk-ov-title h3{margin:0;font-size:1rem;font-weight:800;letter-spacing:-0.01em;}' +
      '.gzg-bk-ov-date{font-size:0.76rem;color:#cbd5e1;background:rgba(255,255,255,0.06);border:1px solid rgba(255,255,255,0.1);padding:3px 10px;border-radius:999px;font-variant-numeric:tabular-nums;}' +
      '.gzg-bk-ov-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px;}' +
      '.gzg-bk-kpi{background:rgba(11,15,25,0.72);border:1px solid rgba(255,255,255,0.08);box-shadow:inset 0 1px 0 rgba(255,255,255,0.06);border-radius:14px;padding:14px 16px;transition:border-color 150ms ease,background-color 150ms ease;}' +
      '.gzg-bk-kpi:hover{border-color:rgba(255,255,255,0.15);background:rgba(15,23,42,0.82);}' +
      '.gzg-bk-kpi small{display:block;color:#cbd5e1;font-size:0.78rem;margin-bottom:6px;}' +
      '.gzg-bk-kpi-val{font-size:1.22rem;font-weight:800;font-variant-numeric:tabular-nums;display:flex;align-items:center;gap:8px;flex-wrap:wrap;}' +
      '.gzg-bk-kpi-sub{margin-top:4px;font-size:0.75rem;color:#94a3b8;font-variant-numeric:tabular-nums;}' +
      '.gzg-bk-margin{font-size:0.74rem;font-weight:700;padding:2px 8px;border-radius:999px;background:rgba(16,185,129,0.16);border:1px solid rgba(16,185,129,0.34);color:#6ee7b7;}' +
      '.gzg-bk-ov-foot{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-top:12px;padding-top:10px;border-top:1px solid rgba(255,255,255,0.07);font-size:0.77rem;color:#94a3b8;font-variant-numeric:tabular-nums;}' +
      /* === Mobile 390px Zero-Overflow & Tactile Polish (vibe-ui-suite + emil-design-eng) === */
      'html.gz-acc-mobile,html.gz-acc-mobile body{overflow-x:clip!important;max-width:100vw!important;}' +
      '.gzg-modal{max-height:90dvh;overflow-y:auto;-webkit-overflow-scrolling:touch;}' +
      '.gzg-table-wrap{-webkit-overflow-scrolling:touch;}' +
      '.gzg-paylink-inline{white-space:nowrap!important;flex-shrink:0!important;}' +
      '@media(max-width:768px){' +
        /* Global Top Header & Mobile Search Bar Fix across ALL pages (beats login.css specificity) */
        'html.gz-app-ready #root header{position:relative!important;top:0!important;margin-top:0!important;z-index:70!important;height:58px!important;min-height:58px!important;max-height:58px!important;flex-shrink:0!important;overflow:hidden!important;background:#0a0a0e!important;backdrop-filter:none!important;-webkit-backdrop-filter:none!important;padding:8px 12px!important;box-sizing:border-box!important;}' +
        'html.gz-app-ready.gz-acc-search-open #root header [class*="inset-x-4"][class*="absolute"],html.gz-app-ready #root header [class*="inset-x-4"][class*="absolute"]{position:absolute!important;top:0!important;right:0!important;bottom:0!important;left:0!important;inset:0!important;width:100%!important;height:58px!important;min-height:58px!important;max-height:58px!important;transform:none!important;translate:none!important;margin:0!important;padding:8px 12px!important;background:#0a0a0e!important;backdrop-filter:none!important;-webkit-backdrop-filter:none!important;border:none!important;border-bottom:1px solid rgba(244,63,94,0.4)!important;z-index:95!important;display:flex!important;align-items:center!important;gap:8px!important;box-sizing:border-box!important;}' +
        'html.gz-app-ready #root header [class*="inset-x-4"][class*="absolute"] svg{flex-shrink:0!important;margin:0!important;}' +
        'html.gz-app-ready #root header [class*="inset-x-4"][class*="absolute"] input{flex:1 1 0%!important;width:100%!important;min-width:0!important;height:40px!important;min-height:40px!important;font-size:16px!important;line-height:1.3!important;padding:0 12px!important;border-radius:12px!important;background:#141926!important;border:1px solid rgba(81, 181, 178,0.55)!important;color:#f8fafc!important;box-sizing:border-box!important;margin:0!important;}' +
        'html.gz-app-ready #root header [class*="inset-x-4"][class*="absolute"] .gz-search-close-btn{position:static!important;transform:none!important;flex-shrink:0!important;width:38px!important;height:38px!important;min-width:38px!important;min-height:38px!important;border-radius:11px!important;background:rgba(255,255,255,0.08)!important;border:1px solid rgba(255,255,255,0.14)!important;color:#f8fafc!important;display:inline-flex!important;align-items:center!important;justify-content:center!important;font-size:15px!important;cursor:pointer!important;transition:transform 150ms var(--gz-ease-out)!important;}' +
        'html.gz-app-ready #root header [class*="inset-x-4"][class*="absolute"] .gz-search-close-btn:active{transform:scale(0.97)!important;}' +
        /* Payroll Mobile Toolbar & Tabs Fix (compact height, no giant stretched bubble) */
        '.gz-pay__head{flex-direction:column!important;align-items:stretch!important;gap:12px!important;height:auto!important;flex:0 0 auto!important;}' +
        '.gz-pay__tools{flex-direction:column!important;align-items:stretch!important;gap:10px!important;width:100%!important;height:auto!important;flex:0 0 auto!important;}' +
        '.gz-pay-term{width:100%!important;display:flex!important;align-items:center!important;gap:8px!important;height:auto!important;flex:0 0 auto!important;}' +
        '.gz-pay-term .gz-term-wrap,.gz-pay-term select{flex:1!important;width:100%!important;min-width:0!important;}' +
        '.gz-pay-tabs{display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr))!important;align-items:center!important;width:100%!important;height:auto!important;min-height:0!important;flex:0 0 auto!important;border-radius:14px!important;padding:4px!important;gap:4px!important;}' +
        '.gz-pay-tabs button{padding:9px 6px!important;font-size:0.78rem!important;line-height:1.3!important;height:auto!important;border-radius:10px!important;text-align:center!important;justify-content:center!important;white-space:nowrap!important;}' +
        '#root,#root main{max-width:100vw!important;overflow-x:clip!important;}' +
        '#root main{padding-bottom:calc(28px + env(safe-area-inset-bottom))!important;}' +
        '#root main .overflow-x-auto{-webkit-overflow-scrolling:touch;}' +
        '#gz-german-root{padding:14px 12px calc(56px + env(safe-area-inset-bottom));}' +
        '.gzg-head{flex-direction:column;align-items:stretch;gap:12px;margin-bottom:16px;}' +
        '.gzg-head h2{font-size:1.14rem;}' +
        '.gzg-head p{font-size:0.8rem;line-height:1.6;}' +
        '.gzg-head-acts{display:grid;grid-template-columns:1fr 1fr;gap:8px;width:100%;}' +
        '#gz-german-root .gzg-head .gz-term-wrap,#gz-german-root .gzg-head #gzgTermSelect{grid-column:1/-1;width:100%!important;min-width:0!important;}' +
        '.gzg-head-acts .gzg-btn{justify-content:center;min-height:42px;padding:9px 10px;font-size:0.8rem;}' +
        '#gzgNewStuBtn{grid-column:1/-1;}' +
        '.gzg-stats{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin-bottom:14px;}' +
        '.gzg-stat{padding:12px 13px;border-radius:14px;box-shadow:inset 0 1px 0 rgba(255,255,255,0.07);}' +
        '.gzg-stat small{font-size:0.74rem;}' +
        '.gzg-stat strong{font-size:1rem;}' +
        '.gzg-card{padding:14px 12px;border-radius:16px;}' +
        '.gzg-card-bar{flex-direction:column;align-items:stretch;gap:8px;}' +
        '.gzg-search{min-width:0;width:100%;font-size:16px;min-height:42px;}' +
        '.gzg-table th,.gzg-table td{padding:10px 8px;font-size:0.81rem;}' +
        '.gzg-btn-sm{min-height:36px;padding:6px 11px;font-size:0.78rem;}' +
        '.gzg-en-bulk-bar{flex-direction:column;align-items:stretch;padding:12px 13px;gap:10px;}' +
        '.gzg-en-bulk-bar .gzg-btn{width:100%;justify-content:center;min-height:42px;font-size:0.84rem;}' +
        '.gzg-bk-ov{padding:14px 13px;border-radius:16px;margin:12px 0 16px;}' +
        '.gzg-bk-ov-head{flex-direction:column;align-items:stretch;gap:10px;}' +
        '.gzg-bk-ov-head > div:last-child{display:grid;grid-template-columns:1fr 1fr;gap:8px;width:100%;}' +
        '.gzg-bk-ov-head .gzg-btn{justify-content:center;min-height:40px;}' +
        '.gzg-bk-ov-grid{grid-template-columns:1fr;gap:10px;}' +
        '.gzg-bk-kpi{padding:12px 14px;}' +
        '.gzg-bk-kpi-val{font-size:1.12rem;}' +
        '.gzg-bk-ov-foot{flex-direction:column;align-items:flex-start;gap:4px;}' +
        '.gzg-modal-bg{align-items:flex-end;padding:0;}' +
        '.gzg-modal,.gzg-modal.is-wide{max-width:100%;width:100%;border-radius:22px 22px 0 0;padding:18px 15px calc(22px + env(safe-area-inset-bottom));max-height:88dvh;transform:translateY(18px);}' +
        '.gzg-modal-bg[data-open="1"] .gzg-modal{transform:translateY(0);}' +
        '.gzg-grid{grid-template-columns:1fr;gap:10px;}' +
        '.gzg-field input,.gzg-field select{font-size:16px;min-height:44px;padding:10px 12px;}' +
        '.gzg-bulk-row{flex-wrap:wrap;gap:6px 10px;padding:10px;}' +
        '.gzg-bulk-row label{flex:1 1 100%;}' +
        '.gzg-toast{left:12px;right:12px;bottom:calc(14px + env(safe-area-inset-bottom));min-width:0;max-width:none;text-align:center;}' +
        '#gz-pay,#gz-books{padding:14px 12px calc(64px + env(safe-area-inset-bottom))!important;max-width:100vw!important;overflow-x:clip!important;}' +
        '#gz-pay table,#gz-books table{font-size:0.8rem;}' +
      '}' +
      '@media(prefers-reduced-motion:reduce){.gzg-btn,.gzg-paylink-inline,.gzg-pill,.gzg-modal,.gzg-modal-bg,.gzg-toast,.gzg-prog-fill,.gzg-bk-ov,.gzg-bk-kpi{transition:none!important;}}';
    document.head.appendChild(st);
  }

  function showToast(kind, text) {
    if (!toastEl) {
      toastEl = document.createElement('div');
      toastEl.className = 'gzg-toast';
      document.body.appendChild(toastEl);
    }
    toastEl.className = 'gzg-toast ' + (kind === 'err' ? 'is-err' : 'is-ok');
    toastEl.textContent = (kind === 'err' ? '✕ ' : '✓ ') + text;
    window.clearTimeout(toastTimer);
    window.requestAnimationFrame(function () {
      toastEl.setAttribute('data-show', '1');
    });
    toastTimer = window.setTimeout(function () {
      toastEl.setAttribute('data-show', '0');
    }, 3200);
  }

  function closeModal() {
    if (!modalWrap) return;
    var ref = modalWrap;
    modalWrap = null;
    ref.setAttribute('data-open', '0');
    window.setTimeout(function () {
      if (ref.parentNode) ref.parentNode.removeChild(ref);
    }, 210);
  }

  function openModal(html, wide, onMount) {
    closeModal();
    var wrap = document.createElement('div');
    wrap.className = 'gzg-modal-bg';
    wrap.innerHTML = '<div class="gzg-modal' + (wide ? ' is-wide' : '') + '">' + html + '</div>';
    wrap.addEventListener('click', function (e) {
      if (e.target === wrap || (e.target.closest && e.target.closest('[data-close-modal]'))) {
        closeModal();
      }
    });
    document.body.appendChild(wrap);
    modalWrap = wrap;
    window.requestAnimationFrame(function () {
      window.requestAnimationFrame(function () {
        wrap.setAttribute('data-open', '1');
      });
    });
    if (onMount) onMount(wrap);
  }

  function ensureRoot() {
    var host = document.querySelector('#root main') || document.getElementById('root') || document.body;
    if (!root || !document.documentElement.contains(root)) {
      root = document.getElementById('gz-german-root') || document.createElement('div');
      root.id = 'gz-german-root';
      root.hidden = true;
    }
    if (root.parentNode !== host) host.appendChild(root);
    return root;
  }

  function closeMobileSidebar() {
    var nodes = document.querySelectorAll('#root .fixed');
    for (var i = 0; i < nodes.length; i++) {
      var cls = nodes[i].className || '';
      if (cls.indexOf('bg-black') !== -1 || cls.indexOf('z-40') !== -1) {
        if (nodes[i].closest('aside')) continue;
        nodes[i].click();
        return;
      }
    }
  }

  function showGerman(on) {
    var want = !!on;
    if (want) closeMobileSidebar();
    if (want && activeGerman && document.documentElement.classList.contains('gz-german-open')) {
      return;
    }
    activeGerman = want;
    var el = ensureRoot();
    if (activeGerman) {
      document.documentElement.classList.remove('gz-pay-open', 'gz-books-open', 'gz-bs-open', 'gz-finrep-open');
      ['gz-pay', 'gz-books'].forEach(function (id) {
        var x = document.getElementById(id);
        if (x) { x.hidden = true; x.style.setProperty('display', 'none', 'important'); }
      });
      el.hidden = false;
      el.style.setProperty('display', 'block', 'important');
      document.documentElement.classList.add('gz-german-open');
      var navBtn = document.getElementById('gz-german-reg-nav');
      if (navBtn) navBtn.className = NAV_ON + ' gz-nav-active gz-nav-item';
      try {
        sessionStorage.setItem('gz-acc-section', 'german_registration');
        localStorage.setItem('gz-acc-section', 'german_registration');
        var nextHash = '#/german_registration' + (gTermId && gTermId !== 'all' ? ('?term=' + encodeURIComponent(gTermId)) : '');
        if (location.hash !== nextHash) history.replaceState(null, '', nextHash);
      } catch (e) {}
      loadGermanTermsThenStudents();
      render();
    } else {
      el.hidden = true;
      el.style.setProperty('display', 'none', 'important');
      document.documentElement.classList.remove('gz-german-open');
      var navBtn2 = document.getElementById('gz-german-reg-nav');
      if (navBtn2) navBtn2.className = NAV_OFF + ' gz-nav-item';
    }
  }

  function injectGermanNav() {
    var nav = document.querySelector('#root aside nav');
    if (!nav) return;
    if (document.getElementById('gz-german-reg-nav') && nav.contains(document.getElementById('gz-german-reg-nav'))) {
      return;
    }
    var regBtn = nav.querySelector('button[data-gz-nav="registration"]');
    var btn = document.getElementById('gz-german-reg-nav') || document.createElement('button');
    btn.id = 'gz-german-reg-nav';
    btn.type = 'button';
    btn.setAttribute('data-gz-nav', 'german_registration');
    btn.className = activeGerman ? NAV_ON : NAV_OFF;
    btn.innerHTML = ICON_GERMAN_REG + '<span class="text-sm text-right flex-1 font-medium">German Registration</span>';
    if (!btn._bound) {
      btn._bound = true;
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        showGerman(true);
      });
    }
    if (regBtn && regBtn.parentNode === nav) nav.insertBefore(btn, regBtn.nextSibling);
    else nav.appendChild(btn);
  }

  function loadGermanTermsThenStudents() {
    var fetchTerms = gTerms.length ? Promise.resolve(gTerms) : origFetch('/api/terms', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (list) {
        gTerms = Array.isArray(list) ? list : [];
        if (!gTermId && gTerms.length) {
          var saved = '';
          try { saved = sessionStorage.getItem('gz-acc-term') || localStorage.getItem('gz-acc-term') || ''; } catch (e) {}
          var teach = gTerms.find(function (t) { return t.isTeaching; });
          var hasSaved = saved && gTerms.some(function (t) { return String(t.id) === String(saved); });
          gTermId = hasSaved ? String(saved) : (teach ? String(teach.id) : String(gTerms[0].id));
        }
        return gTerms;
      }).catch(function () { return []; });
    fetchTerms.then(function () {
      loadGermanTeachers();
      loadGermanStudents();
    });
  }

  function loadGermanTeachers() {
    api('/german-api.php?action=teachers').then(function (d) {
      gTeachers = Array.isArray(d.teachers) ? d.teachers : [];
    }).catch(function () {});
  }

  function loadGermanStudents() {
    var qs = gTermId ? ('&termId=' + encodeURIComponent(gTermId)) : '';
    api('/german-api.php?action=students' + qs).then(function (d) {
      gStudents = d.students || [];
      gSummary = d.summary || gSummary;
      render();
    }).catch(function (e) {
      showToast('err', e.message);
    });
  }

  function termOptsHtml(includeAll) {
    var html = includeAll ? '<option value="all"' + (gTermId === 'all' ? ' selected' : '') + '>همه ترم‌ها</option>' : '';
    gTerms.forEach(function (t) {
      var sel = String(t.id) === String(gTermId) ? ' selected' : '';
      html += '<option value="' + esc(t.id) + '"' + sel + '>' + esc(t.name || '') + '</option>';
    });
    return html;
  }

  function openNewStudentModal() {
    var teacherList = gTeachers.length
      ? gTeachers.map(function (t) { return t.fullName; })
      : ['هلیا پرتاجلی', 'نیما طهرانی', 'مهران شاهین خو', 'طیبه میرزایی'];
    var teacherOpts = '<option value="">— انتخاب استاد آلمانی —</option>' +
      teacherList.map(function (nm) { return '<option value="' + esc(nm) + '">' + esc(nm) + '</option>'; }).join('') +
      '<option value="__custom__">+ استاد جدید…</option>';
    var html =
      '<div class="gzg-modal-head">' +
        '<h3>ثبت‌نام جدید زبان آلمانی</h3>' +
        '<button type="button" class="gzg-btn gzg-btn-ghost gzg-btn-sm" data-close-modal="1">✕</button>' +
      '</div>' +
      '<form id="gzgModalStuForm" class="gzg-grid">' +
        '<div class="gzg-field"><label>نام *</label><input name="firstName" required placeholder="نام"></div>' +
        '<div class="gzg-field"><label>نام خانوادگی</label><input name="lastName" placeholder="نام خانوادگی"></div>' +
        '<div class="gzg-field"><label>شماره موبایل</label><input name="phone" dir="ltr" placeholder="09..."></div>' +
        '<div class="gzg-field"><label>سطح (مثلاً A1.1)</label><input name="level" placeholder="A1.1"></div>' +
        '<div class="gzg-field"><label>نوع کلاس</label><select name="classType"><option value="حضوری">حضوری</option><option value="آنلاین">آنلاین</option><option value="خصوصی">خصوصی</option></select></div>' +
        '<div class="gzg-field"><label>استاد آلمانی *</label><select name="teacherSelect" id="gzgTeacherSelect" required>' + teacherOpts + '</select><input name="teacherCustom" id="gzgTeacherCustom" placeholder="نام استاد جدید را وارد کنید" style="display:none;margin-top:6px;"></div>' +
        '<div class="gzg-field"><label>ترم تقویمی *</label><select name="termId" required>' + termOptsHtml(false) + '</select></div>' +
        '<div class="gzg-field"><label>توضیح ترم (اختیاری)</label><input name="manualTerm" placeholder="خالی = نام ترم"></div>' +
        '<div class="gzg-field"><label>تعداد جلسات</label><input name="sessionsCount" type="number" min="0" value="10"></div>' +
        '<div class="gzg-field"><label>جمع شهریه (تومان)</label><input name="totalPayable" type="number" min="0" value="0"></div>' +
        '<div class="gzg-field"><label>پرداختی اولیه (تومان)</label><input name="amountPaid" type="number" min="0" value="0"></div>' +
        '<div class="gzg-field"><label>توضیحات</label><input name="note" placeholder="اختیاری"></div>' +
        '<div style="grid-column:1/-1;display:flex;justify-content:flex-end;gap:10px;margin-top:8px;">' +
          '<button type="button" class="gzg-btn gzg-btn-ghost" data-close-modal="1">انصراف</button>' +
          '<button type="submit" class="gzg-btn gzg-btn-primary">ذخیره ثبت‌نام آلمانی</button>' +
        '</div>' +
      '</form>';
    openModal(html, true, function (wrap) {
      var form = wrap.querySelector('#gzgModalStuForm');
      var tSel = wrap.querySelector('#gzgTeacherSelect');
      var tCus = wrap.querySelector('#gzgTeacherCustom');
      if (tSel && tCus) {
        tSel.addEventListener('change', function () {
          var isCustom = tSel.value === '__custom__';
          tCus.style.display = isCustom ? 'block' : 'none';
          tCus.required = isCustom;
          if (isCustom) tCus.focus();
        });
      }
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var fd = new FormData(form);
        var payload = {};
        fd.forEach(function (v, k) { payload[k] = v; });
        var chosenTeacher = (payload.teacherSelect === '__custom__') ? String(payload.teacherCustom || '').trim() : String(payload.teacherSelect || '').trim();
        if (!chosenTeacher) {
          showToast('err', 'لطفاً استاد آلمانی را انتخاب کنید.');
          return;
        }
        payload.teacherName = chosenTeacher;
        delete payload.teacherSelect;
        delete payload.teacherCustom;
        var ensureTeacher = (tSel && tSel.value === '__custom__')
          ? api('/german-api.php?action=create_teacher', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({ fullName: chosenTeacher })
            }).then(function (r) { if (r && Array.isArray(r.teachers)) gTeachers = r.teachers; }).catch(function () {})
          : Promise.resolve();
        ensureTeacher.then(function () {
          return api('/german-api.php?action=create_student', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
          });
        }).then(function () {
          closeModal();
          showToast('ok', 'دانش‌آموز آلمانی با موفقیت ثبت شد.');
          loadGermanStudents();
        }).catch(function (err) {
          showToast('err', err.message);
        });
      });
    });
  }

  function openAddSessionsModal(student) {
    var html =
      '<div class="gzg-modal-head">' +
        '<h3>افزودن جلسه — ' + esc(student.firstName + ' ' + student.lastName) + '</h3>' +
        '<button type="button" class="gzg-btn gzg-btn-ghost gzg-btn-sm" data-close-modal="1">✕</button>' +
      '</div>' +
      '<p style="margin:0 0 12px;color:#94a3b8;font-size:0.86rem;">تعداد جلسات فعلی: <strong style="color:#fff;">' + (Number(student.sessionsCount) || 0) + ' جلسه</strong></p>' +
      '<div class="gzg-pills">' +
        '<button type="button" class="gzg-pill is-on" data-delta="1">+۱ جلسه</button>' +
        '<button type="button" class="gzg-pill" data-delta="4">+۴ جلسه</button>' +
        '<button type="button" class="gzg-pill" data-delta="8">+۸ جلسه</button>' +
        '<button type="button" class="gzg-pill" data-delta="10">+۱۰ جلسه</button>' +
      '</div>' +
      '<form id="gzgSessForm" class="gzg-grid" style="grid-template-columns:1fr 1fr;">' +
        '<div class="gzg-field"><label>تعداد جلسات اضافی</label><input name="delta" type="number" min="1" value="1" required></div>' +
        '<div class="gzg-field"><label>شهریه اضافی (تومان — اختیاری)</label><input name="extraFee" type="number" min="0" value="0"></div>' +
        '<div style="grid-column:1/-1;display:flex;justify-content:flex-end;gap:10px;margin-top:8px;">' +
          '<button type="button" class="gzg-btn gzg-btn-ghost" data-close-modal="1">انصراف</button>' +
          '<button type="submit" class="gzg-btn gzg-btn-primary">ثبت جلسات</button>' +
        '</div>' +
      '</form>';
    openModal(html, false, function (wrap) {
      var form = wrap.querySelector('#gzgSessForm');
      wrap.querySelectorAll('.gzg-pill').forEach(function (p) {
        p.addEventListener('click', function () {
          wrap.querySelectorAll('.gzg-pill').forEach(function (x) { x.classList.remove('is-on'); });
          p.classList.add('is-on');
          form.delta.value = p.getAttribute('data-delta');
        });
      });
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        api('/german-api.php?action=add_sessions', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ id: Number(student.id), delta: Number(form.delta.value), extraFee: Number(form.extraFee.value || 0) })
        }).then(function () {
          closeModal();
          showToast('ok', 'تعداد جلسات بروزرسانی شد.');
          loadGermanStudents();
        }).catch(function (err) { showToast('err', err.message); });
      });
    });
  }

  function openManualPayModal(student) {
    var html =
      '<div class="gzg-modal-head">' +
        '<h3>ثبت پرداخت دستی — ' + esc(student.firstName + ' ' + student.lastName) + '</h3>' +
        '<button type="button" class="gzg-btn gzg-btn-ghost gzg-btn-sm" data-close-modal="1">✕</button>' +
      '</div>' +
      '<p style="margin:0 0 12px;color:#94a3b8;font-size:0.86rem;">مانده بدهی فعلی: <strong style="color:#fcd34d;">' + money(student.debt) + ' تومان</strong></p>' +
      '<form id="gzgPayForm" class="gzg-grid" style="grid-template-columns:1fr;">' +
        '<div class="gzg-field"><label>مبلغ پرداختی (تومان)</label><input name="amount" type="number" min="1000" value="' + Number(student.debt) + '" required></div>' +
        '<div class="gzg-field"><label>توضیحات (اختیاری)</label><input name="note" placeholder="مثلاً کارت به کارت / نقدی"></div>' +
        '<div style="display:flex;justify-content:flex-end;gap:10px;margin-top:8px;">' +
          '<button type="button" class="gzg-btn gzg-btn-ghost" data-close-modal="1">انصراف</button>' +
          '<button type="submit" class="gzg-btn gzg-btn-green">ثبت پرداخت</button>' +
        '</div>' +
      '</form>';
    openModal(html, false, function (wrap) {
      var form = wrap.querySelector('#gzgPayForm');
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        api('/german-api.php?action=add_payment', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ id: Number(student.id), amount: Number(form.amount.value), note: form.note.value.trim() || 'پرداخت دستی آلمانی' })
        }).then(function () {
          closeModal();
          showToast('ok', 'پرداخت در حسابداری ثبت شد.');
          loadGermanStudents();
        }).catch(function (err) { showToast('err', err.message); });
      });
    });
  }

  function openDeleteConfirmModal(student) {
    var html =
      '<div class="gzg-modal-head">' +
        '<h3>حذف پرونده آلمانی</h3>' +
        '<button type="button" class="gzg-btn gzg-btn-ghost gzg-btn-sm" data-close-modal="1">✕</button>' +
      '</div>' +
      '<p style="margin:0 0 18px;color:#cbd5e1;line-height:1.8;">آیا از حذف <strong>' + esc(student.firstName + ' ' + student.lastName) + '</strong> مطمئن هستید؟</p>' +
      '<div style="display:flex;justify-content:flex-end;gap:10px;">' +
        '<button type="button" class="gzg-btn gzg-btn-ghost" data-close-modal="1">انصراف</button>' +
        '<button type="button" class="gzg-btn gzg-btn-danger" id="gzgConfirmDel">بله، حذف شود</button>' +
      '</div>';
    openModal(html, false, function (wrap) {
      wrap.querySelector('#gzgConfirmDel').addEventListener('click', function () {
        api('/german-api.php?action=delete_student', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ id: Number(student.id) })
        }).then(function () {
          closeModal();
          showToast('ok', 'پرونده حذف شد.');
          loadGermanStudents();
        }).catch(function (err) { showToast('err', err.message); });
      });
    });
  }

  function ttlLabel(mins) {
    if (mins >= 2880) return '۴۸ ساعت';
    if (mins >= 1440) return '۲۴ ساعت';
    return '۳ ساعت';
  }

  function showPaylinkModal(data, ctx) {
    var curTtl = Number(data.ttl_minutes) || 180;
    var tLabel = data.ttl_label || ttlLabel(curTtl);
    var items = Array.isArray(data.items) ? data.items : [];
    var itemsHtml = '';
    var smsBreakdown = '';
    if (items.length > 1) {
      itemsHtml = '<div style="background:rgba(0,0,0,0.25);border:1px solid rgba(255,255,255,0.08);border-radius:10px;padding:8px 10px;margin:8px 0;">' +
        items.map(function (it) {
          return '<div style="display:flex;justify-content:space-between;font-size:0.82rem;padding:3px 0;font-variant-numeric:tabular-nums;">' +
            '<span style="color:#cbd5e1;"><bdi>' + esc(it.term_label || 'ترم') + '</bdi></span>' +
            '<strong style="color:#fcd34d;">' + money(it.amount_toman) + ' تومان</strong>' +
          '</div>';
        }).join('') +
      '</div>';
      smsBreakdown = '\n' + items.map(function (it) { return (it.term_label || 'ترم') + ': ' + money(it.amount_toman) + ' تومان'; }).join('\n');
    }
    var smsText = 'سلام ' + (data.student_name || '') + ' عزیز،\nلینک پرداخت آنلاین شهریه آموزشگاه زبان لرن‌مکس' +
      (items.length > 1 ? (' به مبلغ کل ' + money(data.amount_toman) + ' تومان:' + smsBreakdown) : (' (' + (data.term_label || '') + ') به مبلغ ' + money(data.amount_toman) + ' تومان:')) +
      '\n' + data.url + '\nمهلت اعتبار لینک: ' + tLabel;

    var ttlBtnsHtml = ctx ? (
      '<div class="gzg-ttl-bar">' +
        '<span>مهلت انقضای لینک:</span>' +
        '<div class="gzg-pills">' +
          '<button type="button" class="gzg-pill' + (curTtl === 180 ? ' is-on' : '') + '" data-sttl="180">۳ ساعت</button>' +
          '<button type="button" class="gzg-pill' + (curTtl === 1440 ? ' is-on' : '') + '" data-sttl="1440">۲۴ ساعت</button>' +
          '<button type="button" class="gzg-pill' + (curTtl === 2880 ? ' is-on' : '') + '" data-sttl="2880">۴۸ ساعت</button>' +
        '</div>' +
      '</div>'
    ) : '';

    var html =
      '<div class="gzg-modal-head">' +
        '<h3>لینک پرداخت اختصاصی زیبال (' + esc(tLabel) + ')</h3>' +
        '<button type="button" class="gzg-btn gzg-btn-ghost gzg-btn-sm" data-close-modal="1">✕</button>' +
      '</div>' +
      ttlBtnsHtml +
      '<div style="font-size:0.9rem;margin-bottom:12px;line-height:1.85;font-variant-numeric:tabular-nums;">' +
        '<div>زبان‌آموز: <strong>' + esc(data.student_name) + '</strong></div>' +
        itemsHtml +
        '<div>جمع قابل پرداخت: <strong style="color:#6ee7b7;">' + money(data.amount_toman) + ' تومان</strong></div>' +
        (data.student_phone ? '<div>شماره موبایل: <strong dir="ltr"><bdi>' + esc(data.student_phone) + '</bdi></strong></div>' : '') +
      '</div>' +
      '<input type="text" readonly dir="ltr" value="' + esc(data.url) + '" style="width:100%;background:#090a10;border:1px solid rgba(255,255,255,0.18);color:#93c5fd;border-radius:10px;padding:10px;font-size:0.87rem;margin-bottom:14px;">' +
      '<div style="display:flex;gap:8px;flex-wrap:wrap;">' +
        '<button type="button" class="gzg-btn gzg-btn-primary" id="gzgSendSms">ارسال پیامک</button>' +
        '<button type="button" class="gzg-btn gzg-btn-blue" id="gzgCopyUrl">کپی لینک</button>' +
        '<button type="button" class="gzg-btn gzg-btn-green" id="gzgCopyMsg">کپی متن</button>' +
        '<a href="' + esc(data.url) + '" target="_blank" class="gzg-btn gzg-btn-ghost" style="text-decoration:none;">پیش‌نمایش</a>' +
      '</div>';
    openModal(html, false, function (wrap) {
      if (ctx) {
        wrap.querySelectorAll('[data-sttl]').forEach(function (b) {
          b.addEventListener('click', function () {
            var nextTtl = Number(b.getAttribute('data-sttl')) || 180;
            if (nextTtl === curTtl) return;
            triggerPaylink(ctx.department, ctx.studentId, nextTtl);
          });
        });
      }
      var smsBtn = wrap.querySelector('#gzgSendSms');
      if (smsBtn) {
        smsBtn.addEventListener('click', function () {
          smsBtn.disabled = true;
          smsBtn.textContent = 'در حال ارسال…';
          api('/german-api.php?action=send_paylink_sms', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ token: data.token, phone: data.student_phone || '' })
          }).then(function (r) {
            smsBtn.textContent = '✓ پیامک ارسال شد';
            showToast('ok', 'لینک پرداخت به شماره ' + (r.phone || data.student_phone) + ' پیامک شد.');
          }).catch(function (err) {
            smsBtn.disabled = false;
            smsBtn.textContent = 'ارسال پیامک';
            showToast('err', err.message);
          });
        });
      }
      wrap.querySelector('#gzgCopyUrl').addEventListener('click', function () {
        navigator.clipboard.writeText(data.url).then(function () { showToast('ok', 'لینک کپی شد'); });
      });
      wrap.querySelector('#gzgCopyMsg').addEventListener('click', function () {
        navigator.clipboard.writeText(smsText).then(function () { showToast('ok', 'متن کامل پیام کپی شد'); });
      });
    });
  }

  function openBulkSmsModal(department, currentList) {
    var deptFa = department === 'german' ? 'دپارتمان آلمانی' : 'دپارتمان انگلیسی';
    var mode = 'term'; // 'term' | 'consolidated'
    var selectedTtl = 180; // 180 (3h) | 1440 (24h) | 2880 (48h)
    var consolidatedCache = null;
    var activeValid = [];
    var sending = false;
    var aborted = false;

    function filterValid(rawList) {
      var v = [];
      var noPh = 0;
      (rawList || []).forEach(function (d) {
        if (Number(d.debt) <= 0 || String(d.status || '').toLowerCase() === 'paid') return;
        if (normDigits(d.phone).length >= 10) v.push(d);
        else noPh++;
      });
      return { valid: v, noPhone: noPh };
    }

    var html =
      '<div class="gzg-modal-head">' +
        '<h3>ارسال پیامک به بدهکاران — ' + esc(deptFa) + '</h3>' +
        '<button type="button" class="gzg-btn gzg-btn-ghost gzg-btn-sm" id="gzgBulkClose">بستن</button>' +
      '</div>' +
      '<div class="gzg-seg" role="tablist">' +
        '<button type="button" class="is-on" data-bmode="term">بدهکاران همین ترم</button>' +
        '<button type="button" data-bmode="consolidated">بدهی تجمیعی (معوقه‌ها + ترم جاری)</button>' +
      '</div>' +
      '<div class="gzg-ttl-bar">' +
        '<span>مهلت انقضای لینک پرداخت:</span>' +
        '<div class="gzg-pills">' +
          '<button type="button" class="gzg-pill is-on" data-bttl="180">۳ ساعت</button>' +
          '<button type="button" class="gzg-pill" data-bttl="1440">۲۴ ساعت</button>' +
          '<button type="button" class="gzg-pill" data-bttl="2880">۴۸ ساعت</button>' +
        '</div>' +
      '</div>' +
      '<div id="gzgBulkWarnSlot"></div>' +
      '<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">' +
        '<span style="font-size:0.82rem;color:#cbd5e1;font-variant-numeric:tabular-nums;" id="gzgBulkSelectedTxt">—</span>' +
        '<div style="display:flex;gap:6px;">' +
          '<button type="button" class="gzg-btn gzg-btn-ghost gzg-btn-sm" id="gzgBulkSelAll">انتخاب همه</button>' +
          '<button type="button" class="gzg-btn gzg-btn-ghost gzg-btn-sm" id="gzgBulkSelNone">لغو انتخاب</button>' +
        '</div>' +
      '</div>' +
      '<div class="gzg-bulk-list" id="gzgBulkList"></div>' +
      '<div id="gzgBulkProgBox" style="display:none;">' +
        '<div class="gzg-prog-track"><div class="gzg-prog-fill" id="gzgBulkProgFill"></div></div>' +
        '<div style="display:flex;justify-content:space-between;font-size:0.8rem;color:#94a3b8;font-variant-numeric:tabular-nums;">' +
          '<span id="gzgBulkProgLabel">در حال آماده‌سازی…</span>' +
          '<span id="gzgBulkProgStats">۰ موفق • ۰ خطا</span>' +
        '</div>' +
      '</div>' +
      '<div style="display:flex;gap:8px;justify-content:flex-end;margin-top:14px;">' +
        '<button type="button" class="gzg-btn gzg-btn-danger" id="gzgBulkStopBtn" style="display:none;">توقف ارسال</button>' +
        '<button type="button" class="gzg-btn gzg-btn-blue" id="gzgBulkStartBtn">شروع ارسال پیامک</button>' +
      '</div>';

    openModal(html, true, function (wrap) {
      var listEl = wrap.querySelector('#gzgBulkList');
      var warnSlot = wrap.querySelector('#gzgBulkWarnSlot');
      var startBtn = wrap.querySelector('#gzgBulkStartBtn');
      var stopBtn = wrap.querySelector('#gzgBulkStopBtn');
      var closeBtn = wrap.querySelector('#gzgBulkClose');
      var selTxt = wrap.querySelector('#gzgBulkSelectedTxt');
      var progBox = wrap.querySelector('#gzgBulkProgBox');
      var progFill = wrap.querySelector('#gzgBulkProgFill');
      var progLabel = wrap.querySelector('#gzgBulkProgLabel');
      var progStats = wrap.querySelector('#gzgBulkProgStats');

      function getCheckedIndices() {
        var out = [];
        wrap.querySelectorAll('.gzg-bulk-chk:checked').forEach(function (c) {
          out.push(Number(c.getAttribute('data-bidx')));
        });
        return out;
      }

      function syncSelCount() {
        var cnt = getCheckedIndices().length;
        if (selTxt) selTxt.innerHTML = 'انتخاب‌شده: <strong>' + cnt + '</strong> از ' + activeValid.length + ' نفر';
        if (startBtn && !sending) {
          startBtn.disabled = cnt === 0;
          startBtn.textContent = 'شروع ارسال (' + cnt + ' نفر • ' + ttlLabel(selectedTtl) + ')';
        }
      }

      function renderList(rawList) {
        var f = filterValid(rawList);
        activeValid = f.valid;
        warnSlot.innerHTML = f.noPhone > 0
          ? '<div style="background:rgba(245,158,11,0.14);border:1px solid rgba(245,158,11,0.35);color:#fcd34d;border-radius:10px;padding:7px 11px;font-size:0.79rem;margin-bottom:8px;">توجه: ' + f.noPhone + ' بدهکار شماره موبایل معتبر ندارند و به‌طور خودکار رد می‌شوند.</div>'
          : '';
        if (!activeValid.length) {
          listEl.innerHTML = '<div style="padding:24px;text-align:center;color:#94a3b8;font-size:0.86rem;">بدهکاری با شماره موبایل معتبر در این حالت یافت نشد.</div>';
          syncSelCount();
          return;
        }
        listEl.innerHTML = activeValid.map(function (d, idx) {
          var fullName = ((d.firstName || '') + ' ' + (d.lastName || '')).replace(/\s+/g, ' ').trim();
          var chips = '';
          if (mode === 'consolidated' && Array.isArray(d.items) && d.items.length) {
            chips = '<div class="gzg-term-chips">' + d.items.map(function (it) {
              return '<span class="gzg-term-chip' + (it.isPast ? ' is-past' : '') + '"><bdi>' + esc(it.termName) + '</bdi>: ' + money(it.debt) + ' ت</span>';
            }).join('') + '</div>';
          }
          return '<div class="gzg-bulk-row" style="flex-wrap:wrap;" data-bidx="' + idx + '">' +
            '<label>' +
              '<input type="checkbox" class="gzg-bulk-chk" data-bidx="' + idx + '" checked>' +
              '<span style="font-weight:700;color:#fff;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' + esc(fullName) + '</span>' +
              '<span dir="ltr" style="color:#94a3b8;font-size:0.78rem;"><bdi>' + esc(d.phone || '') + '</bdi></span>' +
            '</label>' +
            '<span style="color:#fcd34d;font-weight:700;font-size:0.82rem;">' + money(d.debt) + ' ت</span>' +
            '<span class="gzg-bulk-st wait" data-bst="' + idx + '">آماده</span>' +
            chips +
          '</div>';
        }).join('');
        listEl.querySelectorAll('.gzg-bulk-chk').forEach(function (c) {
          c.addEventListener('change', syncSelCount);
        });
        syncSelCount();
      }

      function setTtl(mins) {
        selectedTtl = mins;
        wrap.querySelectorAll('[data-bttl]').forEach(function (b) {
          b.classList.toggle('is-on', Number(b.getAttribute('data-bttl')) === mins);
        });
        syncSelCount();
      }

      wrap.querySelectorAll('[data-bttl]').forEach(function (b) {
        b.addEventListener('click', function () {
          if (sending) return;
          setTtl(Number(b.getAttribute('data-bttl')) || 180);
        });
      });

      wrap.querySelectorAll('[data-bmode]').forEach(function (b) {
        b.addEventListener('click', function () {
          if (sending) return;
          var next = b.getAttribute('data-bmode');
          if (next === mode) return;
          mode = next;
          wrap.querySelectorAll('[data-bmode]').forEach(function (x) {
            x.classList.toggle('is-on', x.getAttribute('data-bmode') === mode);
          });
          if (mode === 'consolidated') {
            if (selectedTtl === 180) setTtl(1440); // Sensible default 24h for overdue consolidated SMS
            if (consolidatedCache) {
              renderList(consolidatedCache);
            } else {
              listEl.innerHTML = '<div style="padding:24px;text-align:center;color:#94a3b8;font-size:0.85rem;">در حال جمع‌آوری بدهی‌های معوقه و ترم جاری…</div>';
              api('/german-api.php?action=consolidated_debtors&department=' + encodeURIComponent(department)).then(function (r) {
                consolidatedCache = r.debtors || [];
                if (mode === 'consolidated') renderList(consolidatedCache);
              }).catch(function (err) {
                listEl.innerHTML = '<div style="padding:20px;text-align:center;color:#7DD3D1;font-size:0.84rem;">خطا: ' + esc(err.message) + '</div>';
              });
            }
          } else {
            renderList(currentList);
          }
        });
      });

      wrap.querySelector('#gzgBulkSelAll').addEventListener('click', function () {
        if (sending) return;
        wrap.querySelectorAll('.gzg-bulk-chk').forEach(function (c) { c.checked = true; });
        syncSelCount();
      });
      wrap.querySelector('#gzgBulkSelNone').addEventListener('click', function () {
        if (sending) return;
        wrap.querySelectorAll('.gzg-bulk-chk').forEach(function (c) { c.checked = false; });
        syncSelCount();
      });
      closeBtn.addEventListener('click', function () {
        aborted = true;
        closeModal();
      });
      stopBtn.addEventListener('click', function () {
        aborted = true;
        stopBtn.disabled = true;
        stopBtn.textContent = 'در حال توقف…';
      });

      startBtn.addEventListener('click', function () {
        var targets = getCheckedIndices();
        if (!targets.length || sending) return;
        sending = true;
        aborted = false;
        startBtn.disabled = true;
        startBtn.style.display = 'none';
        stopBtn.style.display = '';
        progBox.style.display = '';
        wrap.querySelectorAll('.gzg-bulk-chk').forEach(function (c) { c.disabled = true; });

        var total = targets.length;
        var done = 0;
        var okCount = 0;
        var errCount = 0;

        function setRowBadge(idx, cls, text) {
          var b = wrap.querySelector('[data-bst="' + idx + '"]');
          if (b) { b.className = 'gzg-bulk-st ' + cls; b.textContent = text; }
        }

        function step(pos) {
          if (aborted || pos >= total) {
            sending = false;
            stopBtn.style.display = 'none';
            progLabel.textContent = aborted ? ('ارسال متوقف شد (' + done + ' از ' + total + ')') : ('ارسال گروهی تکمیل شد (' + done + ' از ' + total + ')');
            showToast(errCount === 0 ? 'ok' : 'err', 'ارسال گروهی: ' + okCount + ' موفق' + (errCount ? ('، ' + errCount + ' ناموفق') : ''));
            return;
          }
          var idx = targets[pos];
          var stu = activeValid[idx];
          setRowBadge(idx, 'send', 'در حال ارسال…');
          progLabel.textContent = 'در حال ارسال ' + (pos + 1) + ' از ' + total + '…';

          var reqBody = (mode === 'consolidated' && Array.isArray(stu.student_ids) && stu.student_ids.length)
            ? { department: department, student_ids: stu.student_ids, ttl_minutes: selectedTtl }
            : { department: department, student_id: Number(stu.id), ttl_minutes: selectedTtl };

          api('/german-api.php?action=create_paylink', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(reqBody)
          }).then(function (linkRes) {
            return api('/german-api.php?action=send_paylink_sms', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({ token: linkRes.token, phone: linkRes.student_phone || stu.phone })
            });
          }).then(function () {
            okCount++;
            setRowBadge(idx, 'ok', '✓ ارسال شد');
          }).catch(function (err) {
            errCount++;
            setRowBadge(idx, 'err', '✕ خطا');
            var b = wrap.querySelector('[data-bst="' + idx + '"]');
            if (b && err && err.message) b.title = err.message;
          }).finally(function () {
            done++;
            progFill.style.width = Math.round((done / total) * 100) + '%';
            progStats.textContent = okCount + ' موفق • ' + errCount + ' خطا';
            window.setTimeout(function () { step(pos + 1); }, 250);
          });
        }

        step(0);
      });

      renderList(currentList);
    });
  }

  function triggerPaylink(department, studentId, ttlMinutes) {
    var ttl = Number(ttlMinutes) || 180;
    api('/german-api.php?action=create_paylink', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ department: department, student_id: Number(studentId), ttl_minutes: ttl })
    }).then(function (res) {
      showPaylinkModal(res, { department: department, studentId: studentId });
    }).catch(function (e) {
      showToast('err', 'خطا در ساخت لینک: ' + e.message);
    });
  }

  var enDebtorsTermId = '__init__';

  function normStr(s) {
    return String(s || '')
      .replace(/[\u200c\u200f]/g, ' ')
      .replace(/ي/g, 'ی')
      .replace(/ك/g, 'ک')
      .replace(/\s+/g, ' ')
      .trim()
      .toLowerCase();
  }

  function normDigits(s) {
    return String(s || '')
      .replace(/[۰-۹]/g, function (d) { return String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)); })
      .replace(/[٠-٩]/g, function (d) { return String('٠١٢٣٤٥٦٧٨٩'.indexOf(d)); })
      .replace(/\D+/g, '');
  }

  function getActiveEnglishTermId() {
    try {
      var m = String(location.hash || '').match(/[?&]term=([^&]+)/i);
      if (m && m[1]) return decodeURIComponent(m[1]);
      return sessionStorage.getItem('gz-acc-term') || localStorage.getItem('gz-acc-term') || '';
    } catch (e) {
      return '';
    }
  }

  function refreshEnglishDebtorsAndInject() {
    if (activeGerman) return;
    var curTerm = getActiveEnglishTermId();
    var now = Date.now();
    var termChanged = curTerm !== enDebtorsTermId;
    if (termChanged) {
      enDebtorsTermId = curTerm;
      document.querySelectorAll('.gzg-paylink-inline').forEach(function (b) { b.remove(); });
    }
    if (termChanged || (now - enDebtorsLoadedAt > 20000)) {
      enDebtorsLoadedAt = now;
      var q = curTerm && curTerm !== 'all' ? ('&termId=' + encodeURIComponent(curTerm)) : '';
      api('/german-api.php?action=english_debtors' + q).then(function (d) {
        enDebtors = d.debtors || [];
        injectEnglishPaylinkButtons();
      }).catch(function () {
        enDebtorsLoadedAt = 0;
      });
    } else {
      injectEnglishPaylinkButtons();
    }
  }

  function injectEnglishPaylinkButtons() {
    if (!enDebtors.length || activeGerman) return;
    var main = document.querySelector('#root main');
    if (!main) return;
    var byPhone = {};
    var byCode = {};
    var byName = {};
    enDebtors.forEach(function (d) {
      var ph = normDigits(d.phone);
      if (ph.length >= 10) byPhone[ph.slice(-10)] = d;
      var code = normStr(d.studentCode);
      if (code && code.length >= 2) byCode[code] = d;
      var full = normStr((d.firstName || '') + ' ' + (d.lastName || ''));
      if (full) byName[full] = d;
    });
    main.querySelectorAll('tbody tr').forEach(function (tr) {
      if (tr.querySelector('.gzg-paylink-inline')) return;
      var rawTxt = tr.textContent || '';
      var lowTxt = normStr(rawTxt);
      // Skip settled rows; target Unpaid / Draft / بدهکار / ثبت اولیه
      if (lowTxt.indexOf('settled') !== -1 || lowTxt.indexOf('تسویه شده') !== -1) return;
      if (
        lowTxt.indexOf('unpaid') === -1 &&
        lowTxt.indexOf('بدهکار') === -1 &&
        lowTxt.indexOf('draft') === -1 &&
        lowTxt.indexOf('ثبت اولیه') === -1
      ) return;

      var matched = null;
      var rowDigits = normDigits(rawTxt);
      for (var p10 in byPhone) {
        if (rowDigits.indexOf(p10) !== -1) { matched = byPhone[p10]; break; }
      }
      if (!matched) {
        for (var nm in byName) {
          if (lowTxt.indexOf(nm) !== -1) { matched = byName[nm]; break; }
        }
      }
      if (!matched) {
        for (var cd in byCode) {
          if (lowTxt.indexOf(cd) !== -1) { matched = byCode[cd]; break; }
        }
      }
      if (!matched) return;
      var lastTd = tr.querySelector('td:last-child');
      if (!lastTd) return;
      var host = lastTd.querySelector('div') || lastTd;
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'gzg-paylink-inline';
      btn.textContent = 'لینک پرداخت';
      btn.title = 'ساخت و ارسال پیامک لینک پرداخت ۳ ساعته زیبال';
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        triggerPaylink('english', matched.id);
      });
      host.appendChild(btn);
    });
    injectEnglishBulkBar(main);
  }

  function injectEnglishBulkBar(main) {
    var htmlCl = document.documentElement.classList;
    if (!main || activeGerman || htmlCl.contains('gz-pay-open') || htmlCl.contains('gz-bk-open') || htmlCl.contains('gz-bs-open') || htmlCl.contains('gz-finrep-open')) {
      var oldBar = document.getElementById('gzgEnBulkBar');
      if (oldBar) oldBar.remove();
      return;
    }
    // Find the visible React English Registration table (skip any custom overlay roots)
    var table = null;
    var hasStudentRows = false;
    var allTables = main.querySelectorAll('table');
    for (var ti = 0; ti < allTables.length; ti++) {
      var cand = allTables[ti];
      if (cand.closest('#gz-bs-root, #gz-finrep-root, #gz-german-root')) continue;
      if (cand.offsetParent === null) continue;
      var ttxt = normStr(cand.textContent || '');
      if (ttxt.indexOf('unpaid') !== -1 || ttxt.indexOf('settled') !== -1 || ttxt.indexOf('بدهکار') !== -1 || ttxt.indexOf('تسویه') !== -1) {
        table = cand;
        hasStudentRows = true;
        break;
      }
    }
    var existing = document.getElementById('gzgEnBulkBar');
    if (!hasStudentRows || !table || !enDebtors.length) {
      if (existing) existing.remove();
      return;
    }
    var anchor = table.closest('.overflow-x-auto') || table.parentElement;
    var count = enDebtors.length;
    if (existing && existing.isConnected && existing.offsetParent !== null && anchor && existing.parentElement === anchor.parentElement) {
      var cntEl = existing.querySelector('#gzgEnBulkCnt');
      if (cntEl && cntEl.textContent !== String(count)) cntEl.textContent = String(count);
      return;
    }
    if (existing) existing.remove();
    var bar = document.createElement('div');
    bar.id = 'gzgEnBulkBar';
    bar.className = 'gzg-en-bulk-bar';
    bar.innerHTML =
      '<div class="gzg-en-bulk-info">بدهکاران انگلیسی این ترم: <strong id="gzgEnBulkCnt">' + count + '</strong> نفر — ارسال لینک پرداخت ۳ ساعته زیبال به همه بدهکاران</div>' +
      '<button type="button" class="gzg-btn gzg-btn-blue gzg-btn-sm" id="gzgEnBulkBtn">ارسال پیامک گروهی به بدهکاران</button>';
    bar.querySelector('#gzgEnBulkBtn').addEventListener('click', function () {
      openBulkSmsModal('english', enDebtors);
    });
    if (anchor && anchor.parentElement) {
      anchor.parentElement.insertBefore(bar, anchor);
    }
  }

  function renderDynamicParts() {
    var statsEl = document.getElementById('gzgStatsSlot');
    if (statsEl) {
      statsEl.innerHTML =
        '<div class="gzg-stat"><small>تعداد زبان‌آموز آلمانی</small><strong>' + gSummary.count + ' نفر</strong></div>' +
        '<div class="gzg-stat"><small>جمع کل شهریه</small><strong>' + money(gSummary.totalPayable) + ' تومان</strong></div>' +
        '<div class="gzg-stat"><small>مجموع دریافتی</small><strong style="color:#6ee7b7">' + money(gSummary.amountPaid) + ' تومان</strong></div>' +
        '<div class="gzg-stat"><small>مانده بدهی</small><strong style="color:#fcd34d">' + money(gSummary.debt) + ' تومان</strong></div>';
    }
    var searchInput = document.getElementById('gzgSearchInput');
    var q = searchInput ? searchInput.value.trim().toLowerCase() : '';
    var rows = !q ? gStudents : gStudents.filter(function (s) {
      return (String(s.firstName || '') + ' ' + String(s.lastName || '') + ' ' + String(s.phone || '') + ' ' + String(s.teacherName || '') + ' ' + String(s.level || '')).toLowerCase().indexOf(q) !== -1;
    });
    var tbody = document.getElementById('gzgTableBody');
    if (tbody) {
      tbody.innerHTML = rows.length ? rows.map(function (s) {
        var stLabel = s.status === 'paid' ? 'تسویه شده' : (s.status === 'pending' ? 'ثبت اولیه' : 'بدهکار');
        return '<tr>' +
          '<td><strong>' + esc(s.firstName + ' ' + s.lastName) + '</strong></td>' +
          '<td dir="ltr">' + esc(s.phone || '—') + '</td>' +
          '<td>' + esc(s.level || '—') + ' <small style="color:#94a3b8">(' + esc(s.classType) + ')</small></td>' +
          '<td>' + esc(s.teacherName || '—') + '</td>' +
          '<td>' + esc(s.manualTerm || '—') + '</td>' +
          '<td><strong>' + (Number(s.sessionsCount) || 0) + '</strong> جلسه <button type="button" class="gzg-btn gzg-btn-ghost gzg-btn-sm" data-act="add-sess" data-id="' + s.id + '">+ جلسه</button></td>' +
          '<td>' + money(s.totalPayable) + '</td>' +
          '<td style="color:#6ee7b7">' + money(s.amountPaid) + '</td>' +
          '<td style="color:#fcd34d">' + money(s.debt) + '</td>' +
          '<td><span class="gzg-chip ' + esc(s.status) + '">' + stLabel + '</span></td>' +
          '<td style="display:flex;gap:6px;">' +
            (Number(s.debt) > 0 ? '<button type="button" class="gzg-btn gzg-btn-blue gzg-btn-sm" data-act="paylink-g" data-id="' + s.id + '">لینک پرداخت</button>' : '') +
            (Number(s.debt) > 0 ? '<button type="button" class="gzg-btn gzg-btn-green gzg-btn-sm" data-act="pay-manual" data-id="' + s.id + '">ثبت پرداخت</button>' : '') +
            '<button type="button" class="gzg-btn gzg-btn-danger gzg-btn-sm" data-act="del-stu" data-id="' + s.id + '">حذف</button>' +
          '</td></tr>';
      }).join('') : '<tr><td colspan="11" style="text-align:center;color:#94a3b8;padding:28px;">هنوز دانش‌آموز آلمانی در این ترم ثبت نشده است.</td></tr>';

      tbody.querySelectorAll('[data-act]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var act = btn.getAttribute('data-act');
          var id = Number(btn.getAttribute('data-id') || 0);
          var stu = gStudents.find(function (x) { return Number(x.id) === id; });
          if (!stu) return;
          if (act === 'paylink-g') triggerPaylink('german', id);
          else if (act === 'add-sess') openAddSessionsModal(stu);
          else if (act === 'pay-manual') openManualPayModal(stu);
          else if (act === 'del-stu') openDeleteConfirmModal(stu);
        });
      });
    }
  }

  function render() {
    if (!activeGerman) return;
    var el = ensureRoot();
    if (document.getElementById('gzgTableBody') && gTerms.length > 0 && document.getElementById('gzgTermSelect') && document.getElementById('gzgTermSelect').options.length > 1) {
      renderDynamicParts();
      return;
    }
    el.innerHTML =
      '<div class="gzg-head">' +
        '<div><h2>German Registration — ثبت‌نام زبان آلمانی</h2><p>مدیریت مستقل دپارتمان آلمانی متصل به تقویم ترم‌ها، جلسات و لینک پرداخت ۳ ساعته زیبال</p></div>' +
        '<div class="gzg-head-acts">' +
          '<select id="gzgTermSelect" style="background:#0f111a;border:1px solid rgba(255,255,255,0.16);color:#fff;border-radius:10px;padding:8px 12px;font-size:0.86rem;">' + termOptsHtml(true) + '</select>' +
          '<button type="button" class="gzg-btn gzg-btn-ghost" id="gzgReloadBtn">بروزرسانی</button>' +
          '<button type="button" class="gzg-btn gzg-btn-blue" id="gzgBulkSmsBtn">پیامک گروهی بدهکاران</button>' +
          '<button type="button" class="gzg-btn gzg-btn-primary" id="gzgNewStuBtn">+ ثبت‌نام جدید آلمانی</button>' +
        '</div>' +
      '</div>' +
      '<div class="gzg-stats" id="gzgStatsSlot"></div>' +
      '<div class="gzg-card">' +
        '<div class="gzg-card-bar">' +
          '<strong style="font-size:0.95rem;">لیست زبان‌آموزان آلمانی</strong>' +
          '<input type="text" class="gzg-search" id="gzgSearchInput" placeholder="جستجو نام، موبایل، استاد یا سطح…">' +
        '</div>' +
        '<div class="gzg-table-wrap"><table class="gzg-table"><thead><tr>' +
          '<th>نام و نام خانوادگی</th><th>موبایل</th><th>سطح / نوع</th><th>معلم</th><th>ترم</th><th>جلسات</th><th>کل شهریه</th><th>پرداختی</th><th>بدهی</th><th>وضعیت</th><th>عملیات</th>' +
        '</tr></thead><tbody id="gzgTableBody"></tbody></table></div>' +
      '</div>';

    var termSel = document.getElementById('gzgTermSelect');
    if (termSel) {
      termSel.addEventListener('change', function () {
        gTermId = termSel.value;
        try {
          if (gTermId && gTermId !== 'all') {
            sessionStorage.setItem('gz-acc-term', gTermId);
            localStorage.setItem('gz-acc-term', gTermId);
          }
        } catch (e) {}
        loadGermanStudents();
      });
    }
    var relBtn = document.getElementById('gzgReloadBtn');
    if (relBtn) relBtn.addEventListener('click', loadGermanStudents);
    var bulkBtn = document.getElementById('gzgBulkSmsBtn');
    if (bulkBtn) bulkBtn.addEventListener('click', function () { openBulkSmsModal('german', gStudents); });
    var newBtn = document.getElementById('gzgNewStuBtn');
    if (newBtn) newBtn.addEventListener('click', openNewStudentModal);
    var sInput = document.getElementById('gzgSearchInput');
    if (sInput) sInput.addEventListener('input', renderDynamicParts);

    renderDynamicParts();
  }

  var bkProfitTermId = '__init__';
  var bkProfitLoadedAt = 0;
  var bkProfitData = null;

  function isOverviewVisible() {
    if (activeGerman) return false;
    if (document.documentElement.classList.contains('gz-books-open')) return false;
    if (document.documentElement.classList.contains('gz-pay-open')) return false;
    var h = String(location.hash || '').replace(/^#\/?/, '').split('?')[0].toLowerCase();
    if (h === 'overview' || h === 'dashboard') return true;
    if (h && h !== 'overview' && h !== 'dashboard') return false;
    var btns = document.querySelectorAll('#root aside button');
    for (var i = 0; i < btns.length; i++) {
      var cls = btns[i].className || '';
      if (cls.indexOf('from-red-600') !== -1 || cls.indexOf('to-rose-700') !== -1) {
        var lbl = (btns[i].textContent || '').replace(/\s+/g, ' ').trim();
        return lbl.indexOf('Overview') !== -1 || lbl.indexOf('نمای کلی') !== -1;
      }
    }
    var main = document.querySelector('#root main');
    return !!(main && (main.textContent || '').indexOf('داشبورد') !== -1);
  }

  function findOverviewAnchor(main) {
    if (!main) return null;
    var hs = main.querySelectorAll('h4, h3');
    for (var i = 0; i < hs.length; i++) {
      var t = (hs[i].textContent || '').replace(/\s+/g, ' ').trim();
      if (t.indexOf('نمای کلی ثبت') !== -1) {
        var box = hs[i].closest('.liquid-glass') || hs[i].parentElement;
        if (box && box.parentElement) return { parent: box.parentElement, before: box };
      }
    }
    var inner = main.querySelector('[dir="rtl"]') || main.firstElementChild;
    if (inner) return { parent: inner, before: null };
    return { parent: main, before: null };
  }

  function renderBookstoreProfitCard() {
    var main = document.querySelector('#root main');
    var existing = document.getElementById('gzgBookProfitCard');
    if (!main || !isOverviewVisible()) {
      if (existing) existing.remove();
      return;
    }

    var card = existing;
    if (!card) {
      var anchor = findOverviewAnchor(main);
      if (!anchor) return;
      card = document.createElement('section');
      card.id = 'gzgBookProfitCard';
      card.className = 'gzg-bk-ov';
      if (anchor.before) anchor.parent.insertBefore(card, anchor.before);
      else anchor.parent.appendChild(card);
    }

    var curTerm = getActiveEnglishTermId();
    var now = Date.now();
    var needFetch = (curTerm !== bkProfitTermId) || (now - bkProfitLoadedAt > 45000);
    if (needFetch) {
      bkProfitTermId = curTerm;
      bkProfitLoadedAt = now;
      card.setAttribute('data-loading', '1');
      if (!bkProfitData) {
        card.innerHTML = '<div style="font-size:0.86rem;color:#94a3b8;">در حال محاسبه سود و فروش کتابفروشی این ترم…</div>';
      }
      var q = curTerm && curTerm !== 'all' ? ('&termId=' + encodeURIComponent(curTerm)) : '';
      api('/german-api.php?action=bookstore_profit' + q).then(function (res) {
        bkProfitData = res;
        renderBookstoreProfitCard();
      }).catch(function (err) {
        card.removeAttribute('data-loading');
        if (!bkProfitData) {
          card.innerHTML = '<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;font-size:0.84rem;color:#7DD3D1;"><span>خطا در دریافت گزارش کتابفروشی: ' + esc(err && err.message ? err.message : 'نامشخص') + '</span><button type="button" class="gzg-btn gzg-btn-ghost gzg-btn-sm" id="gzgBkRetryBtn">تلاش مجدد</button></div>';
          var rb = card.querySelector('#gzgBkRetryBtn');
          if (rb) rb.addEventListener('click', function () { bkProfitLoadedAt = 0; renderBookstoreProfitCard(); });
        }
      });
    }

    if (!bkProfitData) return;
    var d = bkProfitData;
    card.removeAttribute('data-loading');
    var profitColor = Number(d.profit_total) >= 0 ? '#6ee7b7' : '#7DD3D1';
    var dateTxt = 'از ' + esc(d.date_from_jalali || '—') + ' تا ' + esc(d.date_to_jalali || 'تا امروز');
    card.innerHTML =
      '<div class="gzg-bk-ov-head">' +
        '<div class="gzg-bk-ov-title">' +
          '<h3>سود و فروش کتابفروشی — ' + esc(d.term_title || 'ترم جاری') + '</h3>' +
          '<span class="gzg-bk-ov-date">' + dateTxt + '</span>' +
        '</div>' +
        '<div style="display:flex;gap:8px;align-items:center;">' +
          '<button type="button" class="gzg-btn gzg-btn-ghost gzg-btn-sm" id="gzgBkRefreshBtn">بروزرسانی</button>' +
          '<button type="button" class="gzg-btn gzg-btn-blue gzg-btn-sm" id="gzgBkGoBtn">مشاهده کتابفروشی</button>' +
        '</div>' +
      '</div>' +
      '<div class="gzg-bk-ov-grid">' +
        '<div class="gzg-bk-kpi">' +
          '<small>کل فروش کتاب این ترم</small>' +
          '<div class="gzg-bk-kpi-val" style="color:#f8fafc;">' + money(d.sell_total) + ' <span style="font-size:0.8rem;font-weight:600;color:#94a3b8;">تومان</span></div>' +
          '<div class="gzg-bk-kpi-sub">' + (Number(d.orders_count) || 0) + ' سفارش تاییدشده • ' + (Number(d.books_count) || 0) + ' جلد کتاب</div>' +
        '</div>' +
        '<div class="gzg-bk-kpi">' +
          '<small>قیمت خرید کتاب‌ها (بهای تمام‌شده)</small>' +
          '<div class="gzg-bk-kpi-val" style="color:#fcd34d;">' + money(d.buy_total) + ' <span style="font-size:0.8rem;font-weight:600;color:#94a3b8;">تومان</span></div>' +
          '<div class="gzg-bk-kpi-sub">بر اساس قیمت خرید قفل‌شده / جدول خرید</div>' +
        '</div>' +
        '<div class="gzg-bk-kpi">' +
          '<small>سود خالص فروش کتاب</small>' +
          '<div class="gzg-bk-kpi-val" style="color:' + profitColor + ';">' +
            money(d.profit_total) + ' <span style="font-size:0.8rem;font-weight:600;color:#94a3b8;">تومان</span>' +
            (Number(d.sell_total) > 0 ? ('<span class="gzg-bk-margin">+' + esc(String(d.margin_pct)) + '٪</span>') : '') +
          '</div>' +
          '<div class="gzg-bk-kpi-sub">فروش کتاب منهای قیمت خرید</div>' +
        '</div>' +
      '</div>' +
      '<div class="gzg-bk-ov-foot">' +
        '<span>هزینه پست دریافتی از زبان‌آموزان: <strong style="color:#cbd5e1;">' + money(d.postage_total) + ' تومان</strong> (جدا از سود کتاب)</span>' +
        '<span>بازه تقویمی رسمی ترم</span>' +
      '</div>';

    var refBtn = card.querySelector('#gzgBkRefreshBtn');
    if (refBtn) {
      refBtn.addEventListener('click', function () {
        bkProfitLoadedAt = 0;
        renderBookstoreProfitCard();
      });
    }
    var goBtn = card.querySelector('#gzgBkGoBtn');
    if (goBtn) {
      goBtn.addEventListener('click', function () {
        location.hash = '#/bookstore';
      });
    }
  }

  var phonesBackfilled = false;
  var cachedAllStudents = null;
  var cachedBsCatalog = null;

  function fetchBsCatalog() {
    if (cachedBsCatalog) return Promise.resolve(cachedBsCatalog);
    return origFetch('/german-api.php?action=bs_admin', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({ sub: 'dashboard' })
    }).then(function (r) { return r.json(); }).then(function (d) {
      if (d && d.ok) {
        cachedBsCatalog = { books: d.books || [], packages: d.packages || {} };
        return cachedBsCatalog;
      }
      return { books: [], packages: {} };
    }).catch(function () { return { books: [], packages: {} }; });
  }

  function setReactInputValue(el, val) {
    if (!el) return;
    var proto = el.tagName === 'TEXTAREA' ? window.HTMLTextAreaElement.prototype : window.HTMLInputElement.prototype;
    var desc = Object.getOwnPropertyDescriptor(proto, 'value');
    if (desc && desc.set) desc.set.call(el, String(val));
    else el.value = String(val);
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function enhanceBookInputsInModals() {
    var nameInputs = document.querySelectorAll('input[placeholder*="Family"], input[placeholder*="کتاب"]');
    for (var i = 0; i < nameInputs.length; i++) {
      var bookNameInp = nameInputs[i];
      if (!bookNameInp || bookNameInp.offsetParent === null) continue;
      var modal = bookNameInp.closest('form') || bookNameInp.closest('div[class*="rounded"]');
      if (!modal) continue;
      var hostBox = bookNameInp.closest('div[class*="grid"]') ? bookNameInp.closest('div[class*="grid"]').parentElement : bookNameInp.parentElement.parentElement;
      if (!hostBox || hostBox.querySelector('.gzg-bk-pick')) continue;

      var priceInp = hostBox.querySelector('input[type="number"]');
      var pick = document.createElement('div');
      pick.className = 'gzg-bk-pick';
      pick.innerHTML =
        '<select class="gzg-bk-sel"><option value="">انتخاب پکیج سطح یا کتاب از انبار (خودکار قیمت‌گذاری و کسر موجودی)...</option></select>' +
        '<div class="gzg-bk-pills"></div>' +
        '<div class="gzg-bk-deliv">' +
          '<label><input type="checkbox" class="gzg-bk-now" checked> همین الان تحویل دانش‌آموز داده شد</label>' +
          '<span class="gzg-bk-hint" style="color:#6ee7b7;font-variant-numeric:tabular-nums;"></span>' +
        '</div>';
      hostBox.insertBefore(pick, hostBox.firstChild);

      (function (pickEl, nameEl, priceEl, modalEl) {
        var sel = pickEl.querySelector('.gzg-bk-sel');
        var pillsEl = pickEl.querySelector('.gzg-bk-pills');
        var nowChk = pickEl.querySelector('.gzg-bk-now');
        var hintEl = pickEl.querySelector('.gzg-bk-hint');
        var chosen = []; // [{title, sell_price, stock}]
        var chosenPkg = '';
        var byTitle = {};
        var syncedOrder = false;

        function syncToReact() {
          var titles = chosen.map(function (c) { return c.title; });
          var sum = chosen.reduce(function (a, c) { return a + (Number(c.sell_price) || 0); }, 0);
          var label = chosenPkg && titles.length > 1 ? (chosenPkg + ' (' + titles.join(' + ') + ')') : titles.join(' + ');
          if (label.length > 160) label = label.slice(0, 157) + '…';
          setReactInputValue(nameEl, label);
          if (priceEl) setReactInputValue(priceEl, sum > 0 ? sum : '');
          hintEl.textContent = chosen.length ? (chosen.length + ' کتاب · ' + money(sum) + ' ت') : '';
          pillsEl.innerHTML = chosen.map(function (c, idx) {
            var dot = c.stock > 0 ? '🟢' : '🟡';
            return '<span class="gzg-bk-pill">' + dot + ' <bdi dir="ltr">' + esc(c.title) + '</bdi><button type="button" data-rm="' + idx + '" aria-label="حذف">×</button></span>';
          }).join('');
          pillsEl.querySelectorAll('button[data-rm]').forEach(function (rb) {
            rb.onclick = function () {
              chosen.splice(Number(rb.getAttribute('data-rm')), 1);
              if (!chosen.length) chosenPkg = '';
              syncToReact();
            };
          });
        }

        fetchBsCatalog().then(function (cat) {
          (cat.books || []).forEach(function (b) { byTitle[b.title] = b; });
          var pkgOpt = document.createElement('optgroup');
          pkgOpt.label = 'پکیج‌های سطوح (انتخاب کل پکیج)';
          Object.keys(cat.packages || {}).forEach(function (code) {
            var titles = cat.packages[code] || [];
            var tot = 0;
            titles.forEach(function (t) { if (byTitle[t]) tot += Number(byTitle[t].sell_price) || 0; });
            var op = document.createElement('option');
            op.value = 'PKG::' + code;
            op.textContent = 'پکیج ' + code + ' (' + titles.length + ' کتاب — ' + money(tot) + ' ت)';
            pkgOpt.appendChild(op);
          });
          var bkOpt = document.createElement('optgroup');
          bkOpt.label = 'تک‌کتاب‌های انبار (افزودن به لیست)';
          (cat.books || []).forEach(function (b) {
            if (Number(b.is_active) !== 1) return;
            var op = document.createElement('option');
            op.value = 'BOOK::' + b.title;
            var stTxt = Number(b.stock) > 0 ? ('موجود: ' + b.stock) : '۴۸ ساعته';
            op.textContent = b.title + ' — ' + money(b.sell_price) + ' ت (' + stTxt + ')';
            bkOpt.appendChild(op);
          });
          sel.appendChild(pkgOpt);
          sel.appendChild(bkOpt);
        });

        sel.addEventListener('change', function () {
          var v = sel.value || '';
          if (!v) return;
          if (v.indexOf('PKG::') === 0) {
            var code = v.slice(5);
            chosenPkg = code;
            chosen = [];
            var titles = (cachedBsCatalog && cachedBsCatalog.packages && cachedBsCatalog.packages[code]) ? cachedBsCatalog.packages[code] : [];
            titles.forEach(function (t) {
              var b = byTitle[t] || { title: t, sell_price: 0, stock: 0 };
              chosen.push({ title: t, sell_price: Number(b.sell_price) || 0, stock: Number(b.stock) || 0 });
            });
            syncToReact();
          } else if (v.indexOf('BOOK::') === 0) {
            var t = v.slice(6);
            if (!chosen.some(function (c) { return c.title === t; })) {
              var b = byTitle[t] || { title: t, sell_price: 0, stock: 0 };
              chosen.push({ title: t, sell_price: Number(b.sell_price) || 0, stock: Number(b.stock) || 0 });
              syncToReact();
            }
          }
          sel.value = '';
        });

        // Hook modal submit button to record the walk-in warehouse order atomically
        if (!modalEl._gzBkBound) {
          modalEl._gzBkBound = true;
          modalEl.addEventListener('submit', function () {
            if (syncedOrder || !chosen.length) return;
            syncedOrder = true;
            var hEl = modalEl.closest('div[class*="rounded"]') && modalEl.closest('div[class*="rounded"]').querySelector('h2, h3, h4');
            var sName = '';
            if (hEl) sName = (hEl.textContent || '').replace(/^Edit payment:\s*/i, '').replace(/^ویرایش پرداخت[^:]*:\s*/i, '').trim();
            if (!sName) {
              var fnInp = modalEl.querySelector('input[placeholder*="نام"], input[name="firstName"]');
              var lnInp = modalEl.querySelector('input[placeholder*="خانوادگی"], input[name="lastName"]');
              sName = ((fnInp ? fnInp.value : '') + ' ' + (lnInp ? lnInp.value : '')).trim() || 'ثبت‌نام حضوری';
            }
            var phInp = modalEl.querySelector('#gzgEpPhoneInput, input[type="tel"], input[placeholder*="09"]');
            var codeInp = modalEl.querySelector('input[placeholder*="کد"], input[name="studentCode"]');
            origFetch('/german-api.php?action=bs_admin', {
              method: 'POST',
              credentials: 'same-origin',
              headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
              body: JSON.stringify({
                sub: 'walkin_order',
                student_name: sName,
                student_code: codeInp ? (codeInp.value || '').trim() : '',
                student_phone: phInp ? (phInp.value || '').trim() : '',
                package_code: chosenPkg || 'ثبت در فرم شهریه',
                books: chosen.map(function (c) { return c.title; }),
                delivered_now: !!(nowChk && nowChk.checked),
                note: 'ثبت خودکار از فرم ثبت‌نام/پرداخت انگلیسی'
              })
            }).then(function (r) { return r.json(); }).then(function (res) {
              cachedBsCatalog = null;
              if (res && res.ok) {
                toast('سفارش کتاب در انبار ثبت و موجودی کسر شد (کد تحویل: ' + (res.pickup_code || '—') + ') ✓', 'ok');
              }
            }).catch(function () {});
          }, true);
        }
      })(pick, bookNameInp, priceInp, modal);
    }
  }

  function fetchAllEnglishStudents() {
    if (cachedAllStudents) return Promise.resolve(cachedAllStudents);
    return origFetch('/api/students', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (list) {
        cachedAllStudents = Array.isArray(list) ? list : [];
        return cachedAllStudents;
      }).catch(function () { return []; });
  }

  function enhanceEditPaymentModal() {
    if (!phonesBackfilled && document.documentElement.classList.contains('gz-app-ready')) {
      phonesBackfilled = true;
      origFetch('/german-api.php?action=backfill_english_phones', { credentials: 'same-origin' }).catch(function () {});
    }
    var headings = document.querySelectorAll('#root h2, #root h3, #root h4, body > div h2, body > div h3');
    for (var i = 0; i < headings.length; i++) {
      var h = headings[i];
      var txt = (h.textContent || '').trim();
      if (txt.indexOf('Edit payment:') !== 0 && txt.indexOf('ویرایش پرداخت:') !== 0) continue;
      var modalBox = h.closest('div[class*="rounded"]');
      if (!modalBox) continue;
      if (modalBox.parentElement && !modalBox.parentElement.classList.contains('gzg-ep-backdrop')) {
        var cs = window.getComputedStyle(modalBox.parentElement);
        if (cs.position === 'fixed') modalBox.parentElement.classList.add('gzg-ep-backdrop');
      }
      if (!modalBox.classList.contains('gzg-ep-modal')) {
        modalBox.classList.add('gzg-ep-modal');
      }
      if (txt.indexOf('Edit payment:') === 0) {
        h.textContent = txt.replace('Edit payment:', 'ویرایش پرداخت و شماره:');
      }
      // Style submit button cleanly
      modalBox.querySelectorAll('button').forEach(function (b) {
        var bt = (b.textContent || '').trim().toUpperCase();
        if (bt === 'SAVE CHANGES' || bt === 'ذخیره تغییرات') {
          b.textContent = 'ذخیره تغییرات';
          b.classList.add('gzg-ep-save-btn');
        }
      });
      if (modalBox.querySelector('#gzgEpPhoneBox')) continue;

      var rawName = txt.replace(/^Edit payment:\s*/i, '').replace(/^ویرایش پرداخت[^:]*:\s*/i, '').trim();
      var form = modalBox.querySelector('form') || modalBox;
      var box = document.createElement('div');
      box.id = 'gzgEpPhoneBox';
      box.className = 'gzg-ep-phone-box';
      box.innerHTML =
        '<label for="gzgEpPhoneInput">شماره همراه دانش‌آموز (همگام‌سازی خودکار با سایر ترم‌ها)</label>' +
        '<div class="gzg-ep-phone-row">' +
          '<input id="gzgEpPhoneInput" class="gzg-ep-phone-input" type="tel" inputmode="tel" dir="ltr" placeholder="09123456789" autocomplete="off">' +
          '<button type="button" class="gzg-btn gzg-btn-blue gzg-btn-sm" id="gzgEpPhoneSave">ذخیره شماره</button>' +
        '</div>';
      if (form.firstChild) form.insertBefore(box, form.firstChild);
      else form.appendChild(box);

      (function (stuName, wrapEl) {
        var curTerm = getActiveEnglishTermId();
        var inp = wrapEl.querySelector('#gzgEpPhoneInput');
        var btn = wrapEl.querySelector('#gzgEpPhoneSave');
        var matchedRow = null;
        cachedAllStudents = null;
        fetchAllEnglishStudents().then(function (list) {
          var targetNorm = normStr(stuName);
          var fallbackRow = null;
          for (var j = 0; j < list.length; j++) {
            var r = list[j];
            var fn = normStr((r.firstName || '') + ' ' + (r.lastName || ''));
            if (fn === targetNorm) {
              if (String(r.termId) === String(curTerm)) { matchedRow = r; break; }
              if (!fallbackRow) fallbackRow = r;
            }
          }
          if (!matchedRow) matchedRow = fallbackRow;
          if (matchedRow && inp) {
            var ph = (matchedRow.phone || '').trim();
            if (!ph && matchedRow.studentCode) {
              for (var k = 0; k < list.length; k++) {
                if (String(list[k].studentCode) === String(matchedRow.studentCode) && (list[k].phone || '').trim()) {
                  ph = (list[k].phone || '').trim();
                  break;
                }
              }
            }
            inp.value = ph;
          }
        });
        if (btn) {
          btn.addEventListener('click', function () {
            if (!matchedRow || !matchedRow.id) {
              toast('شناسه دانش‌آموز یافت نشد.', 'err');
              return;
            }
            var val = (inp ? inp.value : '').trim();
            btn.disabled = true;
            api('/german-api.php?action=update_english_phone', {
              method: 'POST',
              body: JSON.stringify({ student_id: Number(matchedRow.id), phone: val })
            }).then(function (res) {
              btn.disabled = false;
              cachedAllStudents = null;
              enDebtorsLoadedAt = 0;
              toast('شماره همراه ذخیره شد' + (res.synced_other_terms ? (' (و روی ' + res.synced_other_terms + ' ترم دیگر همگام شد)') : '') + ' ✓', 'ok');
            }).catch(function (err) {
              btn.disabled = false;
              toast(err.message || 'خطا در ذخیره شماره', 'err');
            });
          });
        }
      })(rawName, box);
    }
  }

  function sync() {
    injectStyles();
    injectGermanNav();
    enhanceEditPaymentModal();
    enhanceBookInputsInModals();
    if (!document.documentElement.classList.contains('gz-german-open') && activeGerman) {
      activeGerman = false;
    }
    if (activeGerman && !gTerms.length && document.documentElement.classList.contains('gz-app-ready')) {
      loadGermanTermsThenStudents();
    }
    refreshEnglishDebtorsAndInject();
    renderBookstoreProfitCard();
  }

  function start() {
    sync();
    setInterval(sync, 900);
    window.addEventListener('hashchange', function () {
      var h = String(location.hash || '').replace(/^#\/?/, '').split('?')[0].toLowerCase();
      if (h === 'german_registration') showGerman(true);
      else if (activeGerman) showGerman(false);
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && modalWrap) closeModal();
    });
    // Prevent iOS Safari / Chrome from leaving the outer viewport scrolled up after focusing header search
    function resetOuterScroll() {
      if (window.innerWidth <= 768 && (window.scrollY || document.documentElement.scrollTop)) {
        window.scrollTo(0, 0);
      }
    }
    document.addEventListener('focusin', function (e) {
      if (e.target && e.target.closest && e.target.closest('#root header')) {
        window.setTimeout(resetOuterScroll, 60);
        window.setTimeout(resetOuterScroll, 280);
      }
    });
    document.addEventListener('focusout', function (e) {
      if (e.target && e.target.closest && e.target.closest('#root header')) {
        window.setTimeout(resetOuterScroll, 80);
      }
    });
    if (window.visualViewport) {
      window.visualViewport.addEventListener('resize', resetOuterScroll);
    }
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
