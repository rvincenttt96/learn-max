(function () {
  var MOBILE_MAX = 900;
  var navHistory = ['overview'];
  var keyboardOpen = false;

  var SECTION_META = {
    overview: { title: 'داشبورد' },
    registration: { title: 'ثبت‌نام انگلیسی' },
    german_registration: { title: 'ثبت‌نام آلمانی' },
    bookstore: { title: 'کتاب‌فروشی' },
    financial_report: { title: 'گزارش مالی' },
    payroll: { title: 'حقوق و دستمزد' },
    expenses: { title: 'مخارج' }
  };

  var ICONS = {
    back: '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>',
    overview: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="7" height="7" x="3" y="3" rx="1.5"/><rect width="7" height="7" x="14" y="3" rx="1.5"/><rect width="7" height="7" x="14" y="14" rx="1.5"/><rect width="7" height="7" x="3" y="14" rx="1.5"/></svg>',
    registration: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
    german: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>',
    bookstore: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20"/></svg>',
    menu: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="18" y2="18"/></svg>'
  };

  function isMobileViewport() {
    return window.innerWidth <= MOBILE_MAX;
  }

  function isSignedIn() {
    return document.documentElement.classList.contains('gz-app-ready') && !!document.querySelector('#root main');
  }

  function detectSection() {
    var cl = document.documentElement.classList;
    if (cl.contains('gz-bs-open')) return 'bookstore';
    if (cl.contains('gz-finrep-open')) return 'financial_report';
    if (cl.contains('gz-german-open')) return 'german_registration';
    if (cl.contains('gz-pay-open')) return 'payroll';
    var h = String(location.hash || '').replace(/^#\/?/, '').split('?')[0].toLowerCase();
    if (SECTION_META[h]) return h;
    var h2 = document.querySelector('#root main h2');
    var txt = h2 ? (h2.textContent || '') : '';
    if (txt.indexOf('ثبت‌نام') !== -1) return 'registration';
    if (txt.indexOf('مخارج') !== -1) return 'expenses';
    if (txt.indexOf('حقوق') !== -1) return 'payroll';
    return 'overview';
  }

  function navigateToSection(sec) {
    if (!sec) sec = 'overview';
    if (sec !== 'bookstore') document.documentElement.classList.remove('gz-bs-open');
    if (sec !== 'financial_report') document.documentElement.classList.remove('gz-finrep-open');
    if (sec !== 'german_registration') {
      document.documentElement.classList.remove('gz-german-open');
      var gr = document.getElementById('gz-german-root');
      if (gr) { gr.hidden = true; gr.style.setProperty('display', 'none', 'important'); }
    }

    if (sec === 'bookstore') {
      var bBtn = document.querySelector('aside nav button[data-gz-bs-nav="1"]');
      if (bBtn) { bBtn.click(); return; }
      location.hash = '#/bookstore';
      return;
    }
    if (sec === 'financial_report') {
      var fBtn = document.querySelector('aside nav button[data-gz-finrep-nav="1"]');
      if (fBtn) { fBtn.click(); return; }
      location.hash = '#/financial_report';
      return;
    }
    if (sec === 'german_registration') {
      var gBtn = document.getElementById('gz-german-reg-nav') || document.querySelector('aside nav button[data-gz-nav="german_registration"]');
      if (gBtn) { gBtn.click(); return; }
      location.hash = '#/german_registration';
      return;
    }

    var navBtn = document.querySelector('aside nav [data-gz-nav="' + sec + '"]');
    if (!navBtn) {
      var labelMap = {
        overview: ['overview', 'نمای کلی'],
        registration: ['english registration', 'ثبت‌نام انگلیسی', 'registration'],
        payroll: ['payroll', 'حقوق'],
        expenses: ['expenses', 'مخارج']
      };
      var needles = labelMap[sec] || [];
      var all = document.querySelectorAll('aside nav button, aside nav a');
      for (var i = 0; i < all.length; i++) {
        var t = (all[i].textContent || '').toLowerCase();
        for (var j = 0; j < needles.length; j++) {
          if (t.indexOf(needles[j]) !== -1) { navBtn = all[i]; break; }
        }
        if (navBtn) break;
      }
    }
    if (navBtn) {
      navBtn.click();
    } else {
      location.hash = '#/' + sec;
    }
    resetScroll();
  }

  function resetScroll() {
    var main = document.querySelector('#root main');
    if (main) main.scrollTop = 0;
    try { window.scrollTo({ top: 0, behavior: 'auto' }); } catch (_) { window.scrollTo(0, 0); }
  }

  function closeMobileDrawer() {
    if (!isMobileViewport()) return;
    var aside = document.querySelector('#root aside');
    if (!aside) return;
    var rect = aside.getBoundingClientRect();
    if (rect.width <= 0 || rect.left >= window.innerWidth - 10) return;
    // Click the close (X) button inside aside header (not inside nav)
    var headerBtns = aside.querySelectorAll('button');
    for (var i = 0; i < headerBtns.length; i++) {
      var b = headerBtns[i];
      if (!b.closest('nav') && b.offsetParent !== null) {
        b.click();
        return;
      }
    }
  }

  function openSidebarDrawer() {
    var header = document.querySelector('#root header');
    if (!header) return;
    var btns = Array.prototype.slice.call(header.querySelectorAll('button')).filter(function (b) {
      if (b.id === 'gzmHeaderBack') return false;
      if (b.offsetParent === null) return false;
      return !!b.querySelector('svg');
    });
    // Explicitly skip the search button (magnifying glass has <circle> or search aria-label)
    var hamburger = null;
    for (var i = 0; i < btns.length; i++) {
      var b = btns[i];
      var aria = (b.getAttribute('aria-label') || '').toLowerCase();
      if (aria.indexOf('search') !== -1 || aria.indexOf('جستجو') !== -1) continue;
      var svg = b.querySelector('svg');
      if (svg && svg.querySelector('circle')) continue; // magnifying glass icon
      hamburger = b;
      break;
    }
    if (!hamburger && btns.length) {
      hamburger = btns[btns.length - 1];
    }
    if (hamburger) hamburger.click();
  }

  function goBack() {
    var cur = detectSection();
    while (navHistory.length > 1 && navHistory[navHistory.length - 1] === cur) {
      navHistory.pop();
    }
    var target = navHistory.length ? navHistory.pop() : 'overview';
    if (!target || target === cur) target = 'overview';
    navigateToSection(target);
    setTimeout(syncUI, 80);
  }

  function injectStyles() {
    if (document.getElementById('gz-mob-native-style')) return;
    var st = document.createElement('style');
    st.id = 'gz-mob-native-style';
    st.textContent =
      'html{-webkit-tap-highlight-color:transparent;-webkit-text-size-adjust:100%;text-size-adjust:100%;overscroll-behavior-y:none;}' +
      'body{overscroll-behavior-y:none;overflow-x:clip;max-width:100vw;}' +
      'button,a,[role="button"],select,label{touch-action:manipulation;}' +
      'button,[role="button"],.gbs-tab,.gbs-chip,.gzg-btn,.gfr-btn,.gzm-nav-btn,.gzm-hdr-back{-webkit-user-select:none;user-select:none;}' +
      '@media (pointer:coarse){input:not([type="checkbox"]):not([type="radio"]),textarea,select{font-size:16px!important;}}' +
      '@media (hover:none){button:hover,a:hover{transform:none;}}' +
      '.gbs-modal,.gzg-modal{max-height:88vh;max-height:88dvh;overscroll-behavior:contain;-webkit-overflow-scrolling:touch;}' +
      '.gbs-tbl-wrap,.gfr-tbl-wrap,.overflow-x-auto{overscroll-behavior-x:contain;-webkit-overflow-scrolling:touch;}' +
      '#gzmHeaderBack{display:none!important;}' +
      '#gz-mob-bottomnav{display:none;}' +
      '@media (max-width:900px){' +
        'html.gz-app-ready #root main{padding-bottom:calc(82px + env(safe-area-inset-bottom,0px))!important;max-width:100vw;overflow-x:clip;}' +
        /* Compact inline Back pill inside #root header — override 44x44 square button rule */
        'html.gz-app-ready.gz-mob-subpage #gzmHeaderBack{display:inline-flex!important;align-items:center;justify-content:center;gap:5px;width:auto!important;min-width:auto!important;max-width:none!important;height:36px!important;min-height:36px!important;padding:0 11px!important;border-radius:10px!important;border:1px solid rgba(255,255,255,0.16)!important;background:rgba(255,255,255,0.08)!important;color:#f8fafc!important;font-size:0.78rem!important;font-weight:700!important;cursor:pointer;flex:0 0 auto!important;white-space:nowrap!important;transition:transform 120ms cubic-bezier(0.23,1,0.32,1),background-color 140ms ease;}' +
        '#gzmHeaderBack:active{transform:scale(0.95);background:rgba(255,255,255,0.16);}' +
        /* Thumb-zone Bottom Tab Bar */
        'html.gz-app-ready:not(.gz-mob-kbd) #gz-mob-bottomnav{display:grid;grid-template-columns:repeat(5,1fr);position:fixed;left:0;right:0;bottom:0;z-index:60;background:rgba(11,15,25,0.96);backdrop-filter:blur(16px);-webkit-backdrop-filter:blur(16px);border-top:1px solid rgba(255,255,255,0.1);padding:6px 4px calc(6px + env(safe-area-inset-bottom,0px));direction:rtl;box-shadow:0 -8px 28px rgba(0,0,0,0.45);}' +
        '.gzm-nav-btn{border:none;background:transparent;color:#94a3b8;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:3px;min-height:48px;padding:4px 2px;border-radius:12px;font-size:0.68rem;font-weight:700;cursor:pointer;transition:transform 120ms cubic-bezier(0.23,1,0.32,1),color 140ms ease,background-color 140ms ease;}' +
        '.gzm-nav-btn:active{transform:scale(0.94);}' +
        '.gzm-nav-btn.is-on{color:#5EEAD4;background:rgba(81, 181, 178,0.14);}' +
        '.gzm-nav-btn span{white-space:nowrap;line-height:1.2;}' +
        /* 390px Zero-Overflow & Smooth Horizontal Tab Strips */
        '.gbs-tabs{flex-wrap:nowrap!important;overflow-x:auto!important;scrollbar-width:none;-webkit-overflow-scrolling:touch;}' +
        '.gbs-tabs::-webkit-scrollbar{display:none;}' +
        '.gbs-tab{flex:0 0 auto;min-height:42px;white-space:nowrap;}' +
        '.gbs-chips{flex-wrap:nowrap!important;overflow-x:auto!important;scrollbar-width:none;max-width:100%;padding-bottom:2px;}' +
        '.gbs-chips::-webkit-scrollbar{display:none;}' +
        '.gbs-chip{flex:0 0 auto;min-height:36px;white-space:nowrap;}' +
        '.gbs-btn,.gzg-btn,.gfr-btn{min-height:42px;}' +
        '.gbs-btn-sm,.gzg-btn-sm{min-height:36px;}' +
        '.gbs-verify-bar{padding:12px 13px!important;}' +
        '.gbs-verify-form{width:100%;}' +
        '.gbs-code-input{flex:1 1 120px;min-height:44px;}' +
        '#gz-bs-toasts{bottom:calc(74px + env(safe-area-inset-bottom,0px))!important;left:12px!important;right:12px!important;max-width:none!important;}' +
      '}' +
      '@media (prefers-reduced-motion:reduce){.gzm-hdr-back,.gzm-nav-btn{transition:none!important;}.gzm-hdr-back:active,.gzm-nav-btn:active{transform:none!important;}}';
    document.head.appendChild(st);
  }

  function ensureChrome() {
    // Clean up old topbar if ever present
    var oldBar = document.getElementById('gz-mob-topbar');
    if (oldBar) oldBar.remove();

    var header = document.querySelector('#root header');
    if (header && !document.getElementById('gzmHeaderBack')) {
      var backBtn = document.createElement('button');
      backBtn.type = 'button';
      backBtn.id = 'gzmHeaderBack';
      backBtn.className = 'gzm-hdr-back';
      backBtn.setAttribute('aria-label', 'بازگشت');
      backBtn.innerHTML = ICONS.back + '<span>بازگشت</span>';
      backBtn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        goBack();
      });
      header.insertBefore(backBtn, header.firstChild);
    }

    if (!document.getElementById('gz-mob-bottomnav')) {
      var nav = document.createElement('nav');
      nav.id = 'gz-mob-bottomnav';
      nav.setAttribute('aria-label', 'ناوبری موبایل');
      nav.innerHTML =
        '<button type="button" class="gzm-nav-btn" data-mnav="overview">' + ICONS.overview + '<span>داشبورد</span></button>' +
        '<button type="button" class="gzm-nav-btn" data-mnav="registration">' + ICONS.registration + '<span>انگلیسی</span></button>' +
        '<button type="button" class="gzm-nav-btn" data-mnav="german_registration">' + ICONS.german + '<span>آلمانی</span></button>' +
        '<button type="button" class="gzm-nav-btn" data-mnav="bookstore">' + ICONS.bookstore + '<span>کتاب‌فروشی</span></button>' +
        '<button type="button" class="gzm-nav-btn" data-mnav="__menu__">' + ICONS.menu + '<span>منو</span></button>';
      nav.addEventListener('click', function (e) {
        var btn = e.target && e.target.closest('button[data-mnav]');
        if (!btn) return;
        var target = btn.getAttribute('data-mnav');
        if (target === '__menu__') {
          openSidebarDrawer();
          return;
        }
        navigateToSection(target);
        setTimeout(syncUI, 80);
      });
      document.body.appendChild(nav);
    }
  }

  function syncUI() {
    if (!isSignedIn()) return;
    ensureChrome();
    var sec = detectSection();
    if (navHistory[navHistory.length - 1] !== sec) {
      navHistory.push(sec);
      if (navHistory.length > 15) navHistory.shift();
    }
    var isSub = sec !== 'overview';
    document.documentElement.classList.toggle('gz-mob-subpage', isSub);

    var nav = document.getElementById('gz-mob-bottomnav');
    if (nav) {
      nav.querySelectorAll('button[data-mnav]').forEach(function (b) {
        var m = b.getAttribute('data-mnav');
        var isOn = (m === sec) || (m === '__menu__' && (sec === 'payroll' || sec === 'expenses' || sec === 'financial_report'));
        b.classList.toggle('is-on', isOn);
      });
    }
  }

  function bindKeyboardGuard() {
    if (window.visualViewport) {
      var baseH = window.innerHeight;
      window.visualViewport.addEventListener('resize', function () {
        if (!isMobileViewport()) {
          document.documentElement.classList.remove('gz-mob-kbd');
          return;
        }
        var diff = baseH - window.visualViewport.height;
        keyboardOpen = diff > 140;
        document.documentElement.classList.toggle('gz-mob-kbd', keyboardOpen);
      });
    }
    document.addEventListener('focusin', function (e) {
      if (!isMobileViewport()) return;
      var tag = e.target && e.target.tagName;
      if (tag === 'INPUT' || tag === 'TEXTAREA') {
        var type = (e.target.type || '').toLowerCase();
        if (type !== 'checkbox' && type !== 'radio') {
          document.documentElement.classList.add('gz-mob-kbd');
        }
      }
    });
    document.addEventListener('focusout', function () {
      setTimeout(function () {
        var ae = document.activeElement;
        var tag = ae && ae.tagName;
        if (tag !== 'INPUT' && tag !== 'TEXTAREA') {
          document.documentElement.classList.remove('gz-mob-kbd');
        }
      }, 120);
    });
  }

  function boot() {
    injectStyles();
    bindKeyboardGuard();
    syncUI();
    document.addEventListener('click', function (e) {
      if (!isMobileViewport()) return;
      var navItem = e.target && e.target.closest && e.target.closest('#root aside nav button, #root aside nav a');
      if (navItem) {
        setTimeout(function () {
          closeMobileDrawer();
          resetScroll();
          syncUI();
        }, 60);
      }
    }, true);
    window.addEventListener('hashchange', function () { setTimeout(function () { resetScroll(); syncUI(); }, 60); });
    window.addEventListener('popstate', function () { setTimeout(function () { resetScroll(); syncUI(); }, 60); });
    var mo = new MutationObserver(function () {
      if (isSignedIn()) syncUI();
    });
    mo.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
    setInterval(syncUI, 1200);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
