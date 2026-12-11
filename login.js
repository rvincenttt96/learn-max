(function () {
  var pendingClass = 'gz-login-pending';
  var handoffClass = 'gz-auth-handoff';
  var bootClass = 'gz-booting';
  var readyClass = 'gz-app-ready';
  var clockTimer = 0;
  var TAB_TITLE = "حسابداری لرن‌مکس";
  var TAB_TITLE_MARKED = "\u2067" + TAB_TITLE + "\u2069";
  var origFetch = window.fetch;
  var handoffTimer = 0;
  var handoffPoll = 0;
  var handoffBound = false;
  var authSettled = false;
  var APP_CSS = '/assets/index-BzoE7TQo.css?v=acc-yekan2';
  var APP_JS = '/assets/index-DMmAISFC.js?v=clock-fix1';
  var APP_EXTRAS = ['/term-menu.js?v=term-tags-9', '/payroll.js?v=pay-boot4', '/acc-ui.js?v=mobi5', '/bookstore.js?v=books3'];

  function rtlTabTitle() {
    var el = document.querySelector("title");
    if (!el) {
      el = document.createElement("title");
      if (document.head) document.head.insertBefore(el, document.head.firstChild);
    }
    if (el) {
      el.setAttribute("dir", "rtl");
      el.setAttribute("lang", "fa");
      if (el.textContent !== TAB_TITLE_MARKED) el.textContent = TAB_TITLE_MARKED;
    }
    if (document.title !== TAB_TITLE_MARKED) document.title = TAB_TITLE_MARKED;
  }
  rtlTabTitle();
  setInterval(rtlTabTitle, 4000);

  function markMobileShell() {
    var mq = window.matchMedia ? window.matchMedia('(max-width: 900px)') : null;
    function apply() {
      document.documentElement.classList.toggle('gz-acc-mobile', !!(mq && mq.matches));
    }
    apply();
    if (mq && mq.addEventListener) mq.addEventListener('change', apply);
    else if (mq && mq.addListener) mq.addListener(apply);
  }
  markMobileShell();

  function hasUser() {
    try {
      return !!sessionStorage.getItem('ghazal-user');
    } catch (err) {
      return false;
    }
  }

  function bootUser() {
    try {
      var boot = window.__GHAZAL_ACC_BOOT;
      return !!(boot && boot.user && boot.user.username);
    } catch (err) {
      return false;
    }
  }

  function hasSessionHint() {
    return hasUser() || bootUser();
  }

  function rememberUser(user) {
    if (!user || !user.username) return;
    try {
      sessionStorage.setItem('ghazal-user', JSON.stringify(user));
    } catch (err) {}
    try {
      window.__GHAZAL_ACC_BOOT = { user: user };
    } catch (err) {}
  }

  function clearUser() {
    try {
      sessionStorage.removeItem('ghazal-user');
    } catch (err) {}
    try {
      window.__GHAZAL_ACC_BOOT = { user: null };
    } catch (err) {}
  }

  function ready(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else {
      fn();
    }
  }

  function loginEl() {
    return document.getElementById('gz-login');
  }

  function bootEl() {
    return document.getElementById('gz-boot');
  }

  var appStarted = false;

  function hasAsset(selector, url) {
    var nodes = document.querySelectorAll(selector);
    var base = String(url || '').split('?')[0];
    for (var i = 0; i < nodes.length; i++) {
      var val = nodes[i].getAttribute('href') || nodes[i].getAttribute('src') || nodes[i].href || nodes[i].src || '';
      if (val.indexOf(base) !== -1) return nodes[i];
    }
    return null;
  }

  function loadApp(cb) {
    if (appStarted) {
      if (cb) window.setTimeout(cb, 0);
      return;
    }
    appStarted = true;
    if (!hasAsset('link[rel="stylesheet"]', APP_CSS)) {
      var css = document.createElement('link');
      css.rel = 'stylesheet';
      css.setAttribute('crossorigin', 'anonymous');
      css.href = APP_CSS;
      document.head.appendChild(css);
    }

    APP_EXTRAS.forEach(function (src) {
      if (hasAsset('script', src)) return;
      var s = document.createElement('script');
      s.src = src;
      document.body.appendChild(s);
    });

    var done = false;
    function finish() {
      if (done) return;
      done = true;
      if (cb) cb();
    }
    var existing = hasAsset('script', APP_JS);
    if (existing) {
      existing.addEventListener('load', finish);
      existing.addEventListener('error', finish);
      window.setTimeout(finish, 400);
      return;
    }
    var mod = document.createElement('script');
    mod.type = 'module';
    mod.crossOrigin = 'anonymous';
    mod.src = APP_JS;
    mod.addEventListener('load', finish);
    mod.addEventListener('error', function () {
      var boot = bootEl();
      var span = boot && boot.querySelector('span');
      if (span) span.textContent = 'خطا در بارگذاری برنامه. صفحه را تازه کنید.';
      finish();
    });
    document.body.appendChild(mod);
    window.setTimeout(finish, 1600);
  }

  function showLoginNow() {
    if (handoffTimer) {
      window.clearTimeout(handoffTimer);
      handoffTimer = 0;
    }
    var shell = loginEl();
    var boot = bootEl();
    if (shell) {
      shell.hidden = false;
      shell.removeAttribute('hidden');
      shell.style.setProperty('display', 'block', 'important');
    }
    if (boot) {
      boot.hidden = true;
      boot.style.removeProperty('display');
    }
    handoffBound = false;
    if (handoffPoll) {
      window.clearInterval(handoffPoll);
      handoffPoll = 0;
    }
    document.documentElement.classList.add(pendingClass);
    document.documentElement.classList.remove(handoffClass, bootClass, readyClass);
  }

  function showAppNow() {
    if (handoffTimer) {
      window.clearTimeout(handoffTimer);
      handoffTimer = 0;
    }
    if (handoffPoll) {
      window.clearInterval(handoffPoll);
      handoffPoll = 0;
    }
    var shell = loginEl();
    var boot = bootEl();
    if (shell) {
      shell.hidden = true;
      shell.style.setProperty('display', 'none', 'important');
    }
    if (boot) {
      boot.hidden = true;
      boot.style.removeProperty('display');
    }
    if (intendedSection() === 'payroll') {
      document.documentElement.classList.add('gz-pay-open');
      var pay = document.getElementById('gz-pay');
      var main = document.querySelector('#root main');
      if (pay && main && pay.parentNode !== main) main.appendChild(pay);
    }
    document.documentElement.classList.remove(pendingClass, handoffClass, bootClass);
    document.documentElement.classList.add(readyClass);
    try {
      window.dispatchEvent(new Event('gz-app-ready'));
    } catch (err) {}
    pinHeader();
  }

  function beginHandoff() {
    loadApp();
    var shell = loginEl();
    var boot = bootEl();
    if (shell) {
      shell.hidden = true;
      shell.style.setProperty('display', 'none', 'important');
    }
    if (boot) {
      boot.hidden = false;
      boot.removeAttribute('hidden');
      boot.style.removeProperty('display');
    }
    document.documentElement.classList.remove(pendingClass, readyClass);
    document.documentElement.classList.add(handoffClass, bootClass);
    watchHandoff();
  }

  function showShell(shell) {
    showLoginNow();
    if (shell) {
      shell.hidden = false;
      shell.removeAttribute('hidden');
    }
  }

  function hideShell(shell) {
    if (shell) shell.hidden = true;
    showAppNow();
  }

  function intendedSection() {
    try {
      var raw = String(location.hash || '').replace(/^#\/?/, '').split('?')[0].toLowerCase();
      if (raw) return raw;
      return sessionStorage.getItem('gz-acc-section') || localStorage.getItem('gz-acc-section') || '';
    } catch (err) {
      return '';
    }
  }

  function panelLooksReady() {
    var section = intendedSection();
    var root = document.getElementById('root');
    var text = (root && root.textContent) || '';
    if (/ورود به پنل غزال|ورود به پنل لرن‌مکس|ورود به حسابداری/.test(text) && !/دسترسی:|Sign out|در حال بارگذاری/.test(text)) return false;
    if (/در حال بارگذاری داده‌های غزال|در حال بارگذاری داده‌های لرن‌مکس|داشبورد مدیریتی|دسترسی:|Sign out/.test(text)) return true;
    if (document.querySelector('#root aside, #root header')) return true;

    if (section === 'payroll') {
      var pay = document.getElementById('gz-pay');
      if (pay && !pay.hidden) return true;
      return false;
    }
    if (section === 'bookstore') {
      var books = document.getElementById('gz-books');
      if (!books || books.hidden) return false;
      return ((books.textContent || '').length > 40);
    }
    if (section === 'registration') return /Registration|ثبت‌نام|ثبت نام/.test(text);
    if (section === 'expenses') return /Expenses|هزینه/.test(text);
    return false;
  }
