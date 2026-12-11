(function () {
    if (window.AsgUI) {
        return;
    }

    let toastEl = null;
    let toastTimer = null;

    function toast(msg, kind) {
        if (!msg) {
            return;
        }
        if (!toastEl) {
            toastEl = document.createElement('div');
            toastEl.className = 'asg-toast';
            toastEl.setAttribute('role', 'status');
            toastEl.setAttribute('aria-live', 'polite');
            document.body.appendChild(toastEl);
        }
        toastEl.textContent = String(msg);
        toastEl.className = 'asg-toast ' + (kind === 'err' ? 'is-err' : (kind === 'ok' ? 'is-ok' : ''));
        // Force reflow so rapid consecutive toasts transition cleanly
        void toastEl.offsetWidth;
        toastEl.classList.add('is-open');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () {
            if (toastEl) {
                toastEl.classList.remove('is-open');
            }
        }, 3200);
    }

    function confirmStep(btn, confirmText, defaultText) {
        if (!btn) {
            return true;
        }
        if (btn.dataset.asgConfirm === '1') {
            clearTimeout(btn._asgConfirmTimer);
            btn.dataset.asgConfirm = '';
            btn.classList.remove('is-confirming');
            btn.textContent = defaultText || btn.dataset.asgDefaultText || 'حذف';
            return true;
        }
        btn.dataset.asgDefaultText = defaultText || btn.textContent || 'حذف';
        btn.dataset.asgConfirm = '1';
        btn.classList.add('is-confirming');
        btn.textContent = confirmText || 'تأیید حذف؟';
        clearTimeout(btn._asgConfirmTimer);
        btn._asgConfirmTimer = setTimeout(function () {
            btn.dataset.asgConfirm = '';
            btn.classList.remove('is-confirming');
            btn.textContent = btn.dataset.asgDefaultText || 'حذف';
        }, 3500);
        return false;
    }

    // Shared Image Lightbox (Rotate 90°, Zoom, Prev/Next, Download)
    let lbRoot = null;
    let lbImg = null;
    let lbCounter = null;
    let lbCaption = null;
    let lbPrev = null;
    let lbNext = null;
    let lbDownload = null;
    let lbItems = [];
    let lbIndex = 0;
    let lbRot = 0;
    let lbZoom = 1;

    function applyImgTransform() {
        if (!lbImg) {
            return;
        }
        lbImg.style.transform = 'rotate(' + lbRot + 'deg) scale(' + lbZoom + ')';
    }

    function renderLbItem() {
        if (!lbItems.length || !lbImg) {
            return;
        }
        if (lbIndex < 0) lbIndex = lbItems.length - 1;
        if (lbIndex >= lbItems.length) lbIndex = 0;
        const item = lbItems[lbIndex];
        lbRot = 0;
        lbZoom = 1;
        applyImgTransform();
        lbImg.src = item.src;
        lbImg.alt = item.name || 'تصویر تکلیف';
        if (lbCounter) {
            lbCounter.textContent = (lbIndex + 1) + ' / ' + lbItems.length;
            lbCounter.hidden = lbItems.length <= 1;
        }
        if (lbCaption) {
            lbCaption.textContent = item.name || '';
        }
        if (lbPrev) {
            lbPrev.hidden = lbItems.length <= 1;
        }
        if (lbNext) {
            lbNext.hidden = lbItems.length <= 1;
        }
        if (lbDownload) {
            if (item.download) {
                lbDownload.href = item.download;
                lbDownload.hidden = false;
            } else {
                lbDownload.hidden = true;
            }
        }
    }

    function closeLightbox() {
        if (!lbRoot) {
            return;
        }
        lbRoot.classList.remove('is-open');
        lbRoot.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    }

    function ensureLightbox() {
        if (lbRoot) {
            return;
        }
        lbRoot = document.createElement('div');
        lbRoot.className = 'asg-lb-backdrop';
        lbRoot.setAttribute('role', 'dialog');
        lbRoot.setAttribute('aria-modal', 'true');
        lbRoot.setAttribute('aria-hidden', 'true');
        lbRoot.innerHTML = ''
            + '<div class="asg-lb-dialog">'
            + '  <div class="asg-lb-toolbar">'
            + '    <div class="asg-lb-meta">'
            + '      <span class="asg-lb-counter" id="asgLbCounter">1 / 1</span>'
            + '      <span class="asg-lb-caption" id="asgLbCaption"></span>'
            + '    </div>'
            + '    <div class="asg-lb-controls">'
            + '      <button type="button" class="asg-lb-btn" id="asgLbPrev" title="قبلی" aria-label="قبلی">'
            + '        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>'
            + '      </button>'
            + '      <button type="button" class="asg-lb-btn" id="asgLbNext" title="بعدی" aria-label="بعدی">'
            + '        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>'
            + '      </button>'
            + '      <button type="button" class="asg-lb-btn" id="asgLbRotL" title="چرخش چپ (R)" aria-label="چرخش چپ">'
            + '        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>'
            + '        <span class="asg-lb-lbl">چرخش</span>'
            + '      </button>'
            + '      <button type="button" class="asg-lb-btn" id="asgLbRotR" title="چرخش راست" aria-label="چرخش راست">'
            + '        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>'
            + '      </button>'
            + '      <button type="button" class="asg-lb-btn" id="asgLbZoomIn" title="بزرگ‌نمایی" aria-label="بزرگ‌نمایی">'
            + '        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><line x1="11" y1="8" x2="11" y2="14"/><line x1="8" y1="11" x2="14" y2="11"/></svg>'
            + '      </button>'
            + '      <button type="button" class="asg-lb-btn" id="asgLbZoomOut" title="کوچک‌نمایی" aria-label="کوچک‌نمایی">'
            + '        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><line x1="8" y1="11" x2="14" y2="11"/></svg>'
            + '      </button>'
            + '      <a class="asg-lb-btn" id="asgLbDownload" href="#" title="دانلود تصویر">'
            + '        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>'
            + '        <span class="asg-lb-lbl">دانلود</span>'
            + '      </a>'
            + '      <button type="button" class="asg-lb-btn asg-lb-btn-close" id="asgLbClose" title="بستن (Esc)" aria-label="بستن">'
            + '        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>'
            + '      </button>'
            + '    </div>'
            + '  </div>'
            + '  <div class="asg-lb-stage" id="asgLbStage">'
            + '    <img class="asg-lb-img" id="asgLbImg" src="" alt="">'
            + '  </div>'
            + '</div>';
        document.body.appendChild(lbRoot);

        lbImg = document.getElementById('asgLbImg');
        lbCounter = document.getElementById('asgLbCounter');
        lbCaption = document.getElementById('asgLbCaption');
        lbPrev = document.getElementById('asgLbPrev');
        lbNext = document.getElementById('asgLbNext');
        lbDownload = document.getElementById('asgLbDownload');

        document.getElementById('asgLbClose').addEventListener('click', closeLightbox);
        lbPrev.addEventListener('click', function () {
            lbIndex -= 1;
            renderLbItem();
        });
        lbNext.addEventListener('click', function () {
            lbIndex += 1;
            renderLbItem();
        });
        document.getElementById('asgLbRotL').addEventListener('click', function () {
            lbRot = (lbRot - 90) % 360;
            applyImgTransform();
        });
        document.getElementById('asgLbRotR').addEventListener('click', function () {
            lbRot = (lbRot + 90) % 360;
            applyImgTransform();
        });
        document.getElementById('asgLbZoomIn').addEventListener('click', function () {
            lbZoom = Math.min(3, Math.round((lbZoom + 0.35) * 100) / 100);
            applyImgTransform();
        });
        document.getElementById('asgLbZoomOut').addEventListener('click', function () {
            lbZoom = Math.max(0.5, Math.round((lbZoom - 0.35) * 100) / 100);
            applyImgTransform();
        });
        lbRoot.addEventListener('click', function (e) {
            if (e.target === lbRoot) {
                closeLightbox();
            }
        });
        document.addEventListener('keydown', function (e) {
            if (!lbRoot || !lbRoot.classList.contains('is-open')) {
                return;
            }
            if (e.key === 'Escape') {
                closeLightbox();
            } else if (e.key === 'ArrowRight' && lbItems.length > 1) {
                lbIndex -= 1;
                renderLbItem();
            } else if (e.key === 'ArrowLeft' && lbItems.length > 1) {
                lbIndex += 1;
                renderLbItem();
            } else if (e.key === 'r' || e.key === 'R') {
                lbRot = (lbRot + 90) % 360;
                applyImgTransform();
            }
        });
    }

    function openLightbox(items, startIndex) {
        if (!Array.isArray(items) || !items.length) {
            return;
        }
        ensureLightbox();
        lbItems = items;
        lbIndex = Math.max(0, Math.min(items.length - 1, parseInt(startIndex || '0', 10)));
        renderLbItem();
        lbRoot.classList.add('is-open');
        lbRoot.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    }

    function bindGalleryClicks(container) {
        if (!container || container._asgLbBound) {
            return;
        }
        container._asgLbBound = true;
        container.addEventListener('click', function (e) {
            const trigger = e.target.closest('[data-asg-lb]');
            if (!trigger) {
                return;
            }
            e.preventDefault();
            const group = trigger.getAttribute('data-asg-lb-group') || '';
            const scope = group ? (container.querySelector('[data-asg-lb-scope="' + group + '"]') || container) : container;
            const nodes = Array.prototype.slice.call(scope.querySelectorAll('[data-asg-lb]'));
            const seen = {};
            const items = [];
            let startIdx = 0;
            const clickedSrc = trigger.getAttribute('data-asg-lb') || '';
            nodes.forEach(function (n) {
                const src = n.getAttribute('data-asg-lb') || '';
                if (!src || seen[src]) {
                    return;
                }
                seen[src] = true;
                if (src === clickedSrc) {
                    startIdx = items.length;
                }
                items.push({
                    src: src,
                    name: n.getAttribute('data-asg-lb-name') || '',
                    download: n.getAttribute('data-asg-lb-dl') || ''
                });
            });
            if (items.length) {
                openLightbox(items, startIdx);
            }
        });
    }

    window.AsgUI = {
        toast: toast,
        confirmStep: confirmStep,
        openLightbox: openLightbox,
        closeLightbox: closeLightbox,
        bindGalleryClicks: bindGalleryClicks
    };
})();
