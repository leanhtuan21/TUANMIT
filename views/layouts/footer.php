    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <!-- Common JS (client-side utilities) -->
    <script src="<?php echo APP_URL; ?>/assets/js/common.js"></script>

        <?php if (isset($extra_js)) { ?>
                <?php echo $extra_js; ?>
        <?php } ?>

        <!-- Toast container for dynamic toasts -->
        <div id="toast-container" class="position-fixed bottom-0 end-0 p-3" style="z-index: 11000"></div>

        <script>
                // confirmFallbackNonBlocking creates a temporary Bootstrap modal to ask the user
                // and returns a Promise<boolean>. This avoids using native window.confirm which
                // is blocking and can interfere with enforced auto-submit flows.
                function confirmFallbackNonBlocking(message, title = 'Xác nhận', confirmText = 'Xác nhận', cancelText = 'Hủy') {
                        return new Promise(function(resolve) {
                                try {
                                        // Create unique modal id
                                        const id = 'tempConfirm_' + Date.now();
                                        const html = `
                                        <div class="modal fade" id="${id}" tabindex="-1" aria-hidden="true">
                                            <div class="modal-dialog modal-dialog-centered">
                                                <div class="modal-content">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">${title}</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                    </div>
                                                    <div class="modal-body">${message}</div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">${cancelText}</button>
                                                        <button type="button" class="btn btn-danger" id="${id}_ok">${confirmText}</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>`;
                                        document.body.insertAdjacentHTML('beforeend', html);
                                        const modalEl = document.getElementById(id);
                                        const okBtn = document.getElementById(id + '_ok');
                                        const bsModal = new bootstrap.Modal(modalEl, { backdrop: true, keyboard: true });

                                        function cleanup(result) {
                                                try { bsModal.hide(); } catch (e) {}
                                                try { modalEl.remove(); } catch (e) {}
                                                resolve(Boolean(result));
                                        }

                                        okBtn.addEventListener('click', function() { cleanup(true); }, { once: true });
                                        modalEl.addEventListener('hidden.bs.modal', function() { cleanup(false); }, { once: true });
                                        bsModal.show();
                                } catch (e) {
                    // As a very last resort, if we cannot create the temporary modal
                    // resolve false so caller can handle the rejection conservatively.
                    console.warn('confirmFallbackNonBlocking failed to create modal', e);
                    return resolve(false);
                                }
                        });
                }

        // showToast(message, type) - type: success | error | info | warning
        function showToast(message, type = 'info', title = '') {
                const container = document.getElementById('toast-container');
                if (!container) return;

                const toastId = 'toast_' + Date.now();
                const bgClass = type === 'success' ? 'bg-success text-white' : (type === 'error' ? 'bg-danger text-white' : (type === 'warning' ? 'bg-warning text-dark' : 'bg-info text-white'));

                const toastHtml = `
                <div id="${toastId}" class="toast align-items-center text-white ${bgClass} border-0 mb-2" role="alert" aria-live="assertive" aria-atomic="true">
                    <div class="d-flex">
                        <div class="toast-body">
                            ${title ? '<strong class="me-1">' + title + '</strong>' : ''}${message}
                        </div>
                        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
                    </div>
                </div>`;

                container.insertAdjacentHTML('beforeend', toastHtml);
                const el = document.getElementById(toastId);
                const bsToast = new bootstrap.Toast(el, { delay: 5000 });
                bsToast.show();
                // Remove element when hidden
                el.addEventListener('hidden.bs.toast', function () { el.remove(); });
                return el;
        }

        // If server-side flash exists inside header (legacy), keep it shown; this function also used by AJAX callbacks.
        </script>

        <!-- Confirmation modal (reusable) -->
        <div class="modal fade" id="confirmModal" tabindex="-1" aria-hidden="true">
          <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
              <div class="modal-header">
                <h5 class="modal-title" id="confirmModalTitle">Xác nhận</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
              </div>
              <div class="modal-body" id="confirmModalBody">Bạn có chắc chắn?</div>
              <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" id="confirmModalCancel">Hủy</button>
                <button type="button" class="btn btn-danger" id="confirmModalOk">Xác nhận</button>
              </div>
            </div>
          </div>
        </div>

        <script>
        // showConfirm returns a Promise that resolves when the user confirms
        function showConfirm(options) {
            // options: { title, message, confirmText, cancelText }
            return new Promise(function (resolve, reject) {
                const modalEl = document.getElementById('confirmModal');
                        // If the confirm modal markup is missing (or JS failed), fall back to the
                        // non-blocking temporary confirm modal so we never use native blocking dialogs
                        if (!modalEl) {
                            try {
                                // If an enforced auto-submit countdown is running, skip confirmation
                                try { if (window._forcedAutoSubmit || window._autoSubmitCountdown) return resolve(true); } catch (e) {}
                                // Use non-blocking fallback modal
                                confirmFallbackNonBlocking(options.message || 'Bạn có chắc chắn?', options.title || 'Xác nhận', options.confirmText || 'Xác nhận', options.cancelText || 'Hủy')
                                    .then(function(ok) { return resolve(Boolean(ok)); })
                                    .catch(function() { return resolve(false); });
                                return;
                            } catch (e) {
                                return resolve(false);
                            }
                        }

                const titleEl = document.getElementById('confirmModalTitle');
                const bodyEl = document.getElementById('confirmModalBody');
                const okBtn = document.getElementById('confirmModalOk');
                const cancelBtn = document.getElementById('confirmModalCancel');

                titleEl.textContent = options.title || 'Xác nhận';
                bodyEl.textContent = options.message || 'Bạn có chắc chắn?';
                okBtn.textContent = options.confirmText || 'Xác nhận';
                cancelBtn.textContent = options.cancelText || 'Hủy';

                try {
                    // Attempt to use Bootstrap modal; if Bootstrap isn't available or throws,
                    // fall back to native window.confirm so callers always get a resolution.
                    if (!window.bootstrap || typeof bootstrap.Modal !== 'function') {
                        throw new Error('Bootstrap modal not available');
                    }

                    const bsModal = new bootstrap.Modal(modalEl);

                    function cleanup() {
                        okBtn.removeEventListener('click', onOk);
                        cancelBtn.removeEventListener('click', onCancel);
                        modalEl.removeEventListener('hidden.bs.modal', onHidden);
                    }

                    function onOk() {
                        cleanup();
                        bsModal.hide();
                        resolve(true);
                    }

                    function onCancel() {
                        cleanup();
                        bsModal.hide();
                        resolve(false);
                    }

                    function onHidden() {
                        cleanup();
                        resolve(false);
                    }

                    okBtn.addEventListener('click', onOk);
                    cancelBtn.addEventListener('click', onCancel);
                    modalEl.addEventListener('hidden.bs.modal', onHidden);

                    bsModal.show();
                    } catch (e) {
                    // Fallback to non-blocking confirm modal (do not use native blocking dialogs),
                    // but bypass it during enforced countdown
                    try {
                        try { if (window._forcedAutoSubmit || window._autoSubmitCountdown) return resolve(true); } catch (ee) {}
                        confirmFallbackNonBlocking(options.message || 'Bạn có chắc chắn?', options.title || 'Xác nhận', options.confirmText || 'Xác nhận', options.cancelText || 'Hủy')
                            .then(function(ok) { resolve(Boolean(ok)); })
                            .catch(function() { resolve(false); });
                        return;
                    } catch (err) {
                        resolve(false);
                    }
                }
            });
        }

        // Attach data-confirm attributes to elements automatically
        // Example usage in HTML: <a href="..." data-confirm="Bạn có chắc?" data-confirm-form="#formId">Delete</a>
        document.addEventListener('click', function (e) {
            const el = e.target.closest('[data-confirm]');
            if (!el) return;

            // If a forced auto-submit is in progress, skip confirmation dialogs
            // and allow the action immediately (but still attempt to flush/save).
                try {
                if (window._forcedAutoSubmit || window._autoSubmitCountdown) {
                    // If element requests a form submission selector, submit it
                    const formSelector = el.getAttribute('data-confirm-form');
                    if (formSelector) {
                        const form = document.querySelector(formSelector);
                        if (form) {
                            try { window._allowPageUnload = true; } catch(e) {}
                            try { if (typeof form.requestSubmit === 'function') form.requestSubmit(); else form.submit(); } catch(err) { try { form.submit(); } catch(e) {} }
                            return;
                        }
                    }

                    // If element is a link, follow it
                    if (el.tagName.toLowerCase() === 'a' && el.href) {
                        window.location = el.href;
                        return;
                    }

                    // Otherwise, if inside a form, submit the closest form
                    const form = el.closest('form');
                    if (form) {
                        try { window._allowPageUnload = true; } catch(e) {}
                        try { if (typeof form.requestSubmit === 'function') form.requestSubmit(); else form.submit(); } catch(err) { try { form.submit(); } catch(e) {} }
                        return;
                    }
                    // No special handling, let default behavior proceed
                }
            } catch (ex) {
                // ignore and continue to confirmation path
            }

            e.preventDefault();
            const msg = el.getAttribute('data-confirm') || 'Bạn có chắc chắn?';
            const title = el.getAttribute('data-confirm-title') || 'Xác nhận';
            const confirmText = el.getAttribute('data-confirm-ok') || 'Xác nhận';
            const cancelText = el.getAttribute('data-confirm-cancel') || 'Hủy';

            // Debug: trace confirm flow start
            try { console.debug('data-confirm clicked', { tag: el.tagName, href: el.href || null, dataConfirm: msg, dataConfirmForm: el.getAttribute('data-confirm-form') }); } catch (e) {}

            showConfirm({ title: title, message: msg, confirmText: confirmText, cancelText: cancelText })
                .then(function (confirmed) {
                    try { console.debug('showConfirm resolved', { confirmed: !!confirmed }); } catch (e) {}
                    if (!confirmed) return;
                    // If element has data-confirm-form -> submit that form
                    const formSelector = el.getAttribute('data-confirm-form');
                    if (formSelector) {
                        const form = document.querySelector(formSelector);
                        if (form) {
                                try { console.debug('Submitting form via data-confirm-form', { selector: formSelector }); } catch (e) {}
                                // Prefer requestSubmit to preserve submitter when available
                                try {
                                    try { window._allowPageUnload = true; } catch(e){}
                                    if (typeof form.requestSubmit === 'function') {
                                        // If the original clicked element is a submit button inside the form, pass it as the submitter
                                        if (el && (el.tagName.toLowerCase() === 'button' || (el.tagName.toLowerCase() === 'input' && (el.type === 'submit' || el.type === 'button'))) ) {
                                            form.requestSubmit(el);
                                        } else {
                                            form.requestSubmit();
                                        }
                                    } else {
                                        form.submit();
                                    }
                                } catch (rsErr) {
                                    // Fallback to form.submit on any failure
                                    try { form.submit(); } catch (sErr) { console.error('Form submit failed', sErr); }
                                }
                            return;
                        }
                    }
                    // If element is a link, follow href
                    if (el.tagName.toLowerCase() === 'a' && el.href) {
                        try { console.debug('Following link after confirm', { href: el.href }); } catch (e) {}
                        window.location = el.href;
                        return;
                    }
                    // If element is a button inside a form, try to submit closest form
                    const form = el.closest('form');
                    if (form) {
                        try { console.debug('Submitting closest form after confirm', { formId: form.id || null }); } catch (e) {}
                        try {
                            try { window._allowPageUnload = true; } catch(e){}
                            if (typeof form.requestSubmit === 'function') {
                                if (el && (el.tagName.toLowerCase() === 'button' || (el.tagName.toLowerCase() === 'input' && (el.type === 'submit' || el.type === 'button')))) {
                                    form.requestSubmit(el);
                                } else {
                                    form.requestSubmit();
                                }
                            } else {
                                form.submit();
                            }
                        } catch (rsErr) {
                            try { form.submit(); } catch (sErr) { console.error('Form submit failed', sErr); }
                        }
                    }
                })
                .catch(function (err) {
                    // If showConfirm fails (e.g., JS error, modal issue), use the non-blocking
                    // confirmFallbackNonBlocking so we never fall back to native window.confirm.
                    console.warn('showConfirm failed:', err);
                    try {
                        confirmFallbackNonBlocking(msg, title, confirmText, cancelText)
                            .then(function(ok) {
                                if (!ok) return;
                                try { console.debug('Fallback modal accepted'); } catch (e) {}
                                const formSelector = el.getAttribute('data-confirm-form');
                                if (formSelector) {
                                    const form = document.querySelector(formSelector);
                                    if (form) {
                                        try {
                                            try { window._allowPageUnload = true; } catch(e){}
                                            if (typeof form.requestSubmit === 'function') {
                                                if (el && (el.tagName.toLowerCase() === 'button' || (el.tagName.toLowerCase() === 'input' && (el.type === 'submit' || el.type === 'button')))) {
                                                    form.requestSubmit(el);
                                                } else {
                                                    form.requestSubmit();
                                                }
                                            } else {
                                                form.submit();
                                            }
                                        } catch (rsErr) { try { form.submit(); } catch (sErr) { console.error('Form submit failed', sErr); } }
                                        return;
                                    }
                                }
                                if (el.tagName.toLowerCase() === 'a' && el.href) { window.location = el.href; return; }
                                const form = el.closest('form'); if (form) { try { try { window._allowPageUnload = true; } catch(e){} if (typeof form.requestSubmit === 'function') { if (el && (el.tagName.toLowerCase() === 'button' || (el.tagName.toLowerCase() === 'input' && (el.type === 'submit' || el.type === 'button')))) { form.requestSubmit(el); } else { form.requestSubmit(); } } else { form.submit(); } } catch (rsErr) { try { form.submit(); } catch (sErr) { console.error('Form submit failed', sErr); } } }
                            })
                            .catch(function (e) {
                                console.error('Fallback confirm modal failed', e);
                            });
                    } catch (e) {
                        console.error('Fallback confirm/submit failed', e);
                    }
                });
        }, false);
                </script>

        <!-- Generic page slider handler -->
        <script>
        // Usage: add an input[type=range] with class 'page-slider' and data-target-selector attribute
        // Example: <input class="page-slider" data-target-selector="#available-exams .card" min="1" max="5">
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('input.page-slider[data-target-selector]').forEach(function(slider) {
                try {
                    const selector = slider.getAttribute('data-target-selector');
                    const targets = document.querySelectorAll(selector);
                    if (!targets || targets.length === 0) return;
                    const display = slider.getAttribute('data-display-selector');
                    const displayEl = display ? document.querySelector(display) : null;

                    slider.min = slider.min || 1;
                    slider.max = slider.max || targets.length;
                    slider.value = slider.value || 1;
                    if (displayEl) displayEl.textContent = slider.value + '/' + slider.max;

                    slider.addEventListener('input', function() {
                        const idx = parseInt(this.value, 10) - 1;
                        const target = targets[idx];
                        if (target) {
                            target.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                        if (displayEl) displayEl.textContent = this.value + '/' + this.max;
                    });

                    // Keep slider in sync when scrolling: highlight nearest element
                    window.addEventListener('scroll', function() {
                        let nearest = -1; let nearestDist = Infinity;
                        targets.forEach(function(t, i) {
                            const rect = t.getBoundingClientRect();
                            const dist = Math.abs(rect.top - window.innerHeight/2);
                            if (dist < nearestDist) { nearestDist = dist; nearest = i; }
                        });
                        if (nearest >= 0) {
                            const newVal = nearest + 1;
                            if (slider.value != newVal) {
                                slider.value = newVal;
                                if (displayEl) displayEl.textContent = newVal + '/' + slider.max;
                            }
                        }
                    }, { passive: true });
                } catch (e) { console.error(e); }
            });
        });
        </script>

                <script>
                /**
                 * showEnforcedModal(message, seconds, options)
                 * - message: string
                 * - seconds: countdown seconds (0 = immediate)
                 * - options: { allowCancel: boolean, onExpire: function }
                 */
                function showEnforcedModal(message, seconds = 0, options = {}) {
                        options = options || {};
                        const allowCancel = !!options.allowCancel;
                        const onExpire = typeof options.onExpire === 'function' ? options.onExpire : function(){};

                        // Create modal if not exists
                        let modalEl = document.getElementById('enforcedModal');
                        if (!modalEl) {
                                const html = `
                                <div class="modal fade" id="enforcedModal" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog modal-dialog-centered">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title">Thông báo</h5>
                                            </div>
                                            <div class="modal-body">
                                                <p id="enforcedModalBody"></p>
                                                <div id="enforcedCountdown" class="text-center fs-4 fw-bold mt-2" style="display:none"></div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" id="enforcedCancel">Hủy</button>
                                                <button type="button" class="btn btn-danger" id="enforcedConfirm">Xác nhận</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>`;
                                document.body.insertAdjacentHTML('beforeend', html);
                                modalEl = document.getElementById('enforcedModal');
                        }

                        const bodyEl = document.getElementById('enforcedModalBody');
                        const countdownEl = document.getElementById('enforcedCountdown');
                        const cancelBtn = document.getElementById('enforcedCancel');
                        const confirmBtn = document.getElementById('enforcedConfirm');

                        bodyEl.textContent = message || '';
                        let remaining = Math.max(0, parseInt(seconds) || 0);

                        // Configure buttons
                        if (!allowCancel) {
                                cancelBtn.style.display = 'none';
                        } else {
                                cancelBtn.style.display = '';
                        }

                        // If seconds == 0, run immediately
                        let intervalId = null;

                        function cleanupAndHide() {
                                if (intervalId) { clearInterval(intervalId); intervalId = null; }
                                const bs = bootstrap.Modal.getInstance(modalEl);
                                if (bs) bs.hide();
                        }

                        function doExpire() {
                                cleanupAndHide();
                                try { onExpire(); } catch (e) { console.error(e); }
                        }

                        cancelBtn.onclick = function() {
                                cleanupAndHide();
                        };

                        confirmBtn.onclick = function() {
                                doExpire();
                        };

                        // If not allowing cancel, make backdrop static and disable keyboard
                        const bsModal = new bootstrap.Modal(modalEl, { backdrop: allowCancel ? true : 'static', keyboard: !!allowCancel });

                        if (remaining <= 0) {
                                countdownEl.style.display = 'none';
                                bsModal.show();
                                // small delay to render modal then call
                                setTimeout(doExpire, 50);
                                return;
                        }

                        countdownEl.style.display = '';
                        countdownEl.textContent = remaining + 's';
                        bsModal.show();

                        intervalId = setInterval(function() {
                                remaining--;
                                if (remaining <= 0) {
                                        countdownEl.textContent = '0s';
                                        doExpire();
                                } else {
                                        countdownEl.textContent = remaining + 's';
                                }
                        }, 1000);
                }
                </script>
</body>
</html>
<script>
// Sidebar debug helper - active only when URL contains ?debug_sidebar=1
(function(){
    try {
        var params = new URLSearchParams(window.location.search);
        if (!params.has('debug_sidebar')) return;

        function measure() {
            var sidebar = document.querySelector('.sidebar');
            var main = document.querySelector('main.col-md-10');
            if (!sidebar || !main) {
                console.warn('[sidebar-debug] sidebar or main not found');
                return;
            }
            var sb = Math.round(sidebar.getBoundingClientRect().width);
            var m = Math.round(main.getBoundingClientRect().width);
            console.info('[sidebar-debug]', { sidebar: sb, main: m, url: window.location.pathname + window.location.search });

            var el = document.getElementById('sidebar-debug-overlay');
            if (!el) {
                el = document.createElement('div');
                el.id = 'sidebar-debug-overlay';
                el.style.position = 'fixed';
                el.style.right = '10px';
                el.style.bottom = '10px';
                el.style.background = 'rgba(0,0,0,0.7)';
                el.style.color = '#fff';
                el.style.padding = '6px 8px';
                el.style.fontSize = '12px';
                el.style.zIndex = 12000;
                el.style.borderRadius = '6px';
                document.body.appendChild(el);
            }
            el.textContent = 'sidebar: ' + sb + 'px | main: ' + m + 'px';
        }

        window.addEventListener('load', measure);
        window.addEventListener('resize', measure);
        document.addEventListener('DOMContentLoaded', measure);

        // measure after navigation clicks
        document.addEventListener('click', function(e){
            var a = e.target.closest && e.target.closest('a.nav-link');
            if (!a) return;
            // delay measurement to after navigation (if same-page, still useful)
            setTimeout(measure, 300);
        }, true);

        console.info('[sidebar-debug] active - measurements will be logged to console and shown on page overlay');
    } catch (err) {
        console.error('sidebar-debug init failed', err);
    }
})();
</script>
