// ====== BẮT ĐẦU PHẦN CHÚ THÍCH (VI):
// File: assets/js/anti-cheat.js
// Mục đích: cung cấp các cơ chế chống gian lận (anti-cheat) phía client
// - Ghi log các hành vi đáng ngờ (tab switch, devtools, copy/paste, v.v.)
// - Gửi báo cáo vi phạm về server (fetch / sendBeacon)
// - Tự động nộp bài khi vượt ngưỡng vi phạm
// - (Phiên bản có camera) quản lý request/bật/tắt camera nếu server yêu cầu
// Lưu ý: file chứa hai phần chính: một IIFE (AsyncAntiCheat) và một lớp ES6 (AntiCheat) —
// hai phần này tương tự về mục đích nhưng có implementation hơi khác nhau.

(function(global){
  'use strict';

  // Hàm helper: kiểm tra xem fetch có khả năng dùng hay không
  // Trả về true nếu global fetch tồn tại và là một function
  function hasFetchKeepAlive() {
    try { return typeof fetch === 'function'; } catch (e) { return false; }
  }

  // Hàm helper: gửi dữ liệu dạng beacon (non-blocking) nếu navigator.sendBeacon hỗ trợ
  // Tham số: url (string), data (FormData hoặc Blob)
  // Trả về kết quả của sendBeacon nếu thành công, hoặc false nếu không hỗ trợ/không thành công
  function postBeacon(url, data) {
    try {
      if (navigator.sendBeacon) {
        // sendBeacon kỳ vọng ArrayBufferView, Blob, DOMString, hoặc FormData
        try {
          return navigator.sendBeacon(url, data);
        } catch (e) {
          // Nếu sendBeacon ném lỗi, rơi xuống để thử fetchKeepAlive
        }
      }
    } catch (e) {}
    return false;
  }

  // Hàm helper: dùng fetch với keepalive để cố gắng gửi khi trang đang unload
  // Trả về Promise. Nếu fetch không khả dụng sẽ trả về Promise bị reject.
  function fetchKeepAlive(url, data) {
    try {
      if (hasFetchKeepAlive()) {
        return fetch(url, { method: 'POST', body: data, keepalive: true, credentials: 'same-origin' }).catch(function(e){ return Promise.reject(e); });
      }
    } catch (e) {
      return Promise.reject(e);
    }
    return Promise.reject(new Error('fetch not available'));
  }

  // Constructor cho AsyncAntiCheat (phiên bản bất đồng bộ, dùng sendBeacon / fetch keepalive)
  // submissionId: id của bài làm để liên kết log/vi phạm
  // maxViolations: ngưỡng để tự động nộp bài
  // options: có thể truyền currentViolations để khởi tạo số vi phạm ban đầu
  function AsyncAntiCheat(submissionId, maxViolations, options) {
    options = options || {};
    this.submissionId = submissionId || null; // lưu id bài
    this.maxViolations = typeof maxViolations === 'number' ? maxViolations : 3; // mặc định 3
    this.violations = typeof options.currentViolations === 'number' ? options.currentViolations : 0; // số vi phạm hiện có
    this.startedAt = Date.now(); // thời điểm bắt đầu để bỏ qua nhiễu ngay sau load
    this._disabled = false; // cờ để tạm tắt detectors nếu cần

    // throttle: tránh spam cùng type event trong thời gian ngắn
    this._lastEventAt = {};
    this._cooldownMs = 1500; // mỗi event type cách nhau tối thiểu 1.5s

    this.init(); // khởi tạo các detector
  }

  // Khởi tạo: bật các detector trong try/catch để một lỗi không làm ngưng phần còn lại
  AsyncAntiCheat.prototype.init = function() {
    try { this.detectCopyPaste(); } catch (e) {}
    try { this.detectContextMenu(); } catch (e) {}
    try { this.detectVisibilityChange(); } catch (e) {}
    try { this.detectFullscreenExit(); } catch (e) {}
    try { this.detectKeyboardShortcuts(); } catch (e) {}
    try { this.detectDevTools(); } catch (e) {}
  };

  // Kiểm tra xem event type có nằm trong cooldown không (tránh spam)
  AsyncAntiCheat.prototype._shouldIgnoreEvent = function(key) {
    var now = Date.now();
    if (!this._lastEventAt[key] || now - this._lastEventAt[key] > this._cooldownMs) {
      this._lastEventAt[key] = now;
      return false; // không ignore
    }
    return true; // ignore vì xảy ra quá nhanh
  };

  // Thêm 1 vi phạm: tăng counter, gửi server, nếu vượt ngưỡng gọi autoSubmitAsync
  AsyncAntiCheat.prototype.addViolation = function(reason) {
    if (this._disabled) return; // nếu đã disable thì không xử lý
    if (this._shouldIgnoreEvent(reason)) return; // tránh spam
    this.violations++;
    // gửi vi phạm lên server (không blocking)
    try { this.sendViolation(); } catch (e) {}
    if (this.violations >= this.maxViolations) {
      this.autoSubmitAsync(); // tự động nộp (bất đồng bộ)
    }
  };

  // Gửi số vi phạm hiện tại tới server; sử dụng sendBeacon nếu có, rồi fetchKeepAlive
  AsyncAntiCheat.prototype.sendViolation = function() {
    try {
      var url = (window.APP_URL || '') + '/controllers/update_violations.php';
      var fd = new FormData();
      fd.append('submission_id', this.submissionId);
      fd.append('violations', this.violations);
      // Ưu tiên sendBeacon (non-blocking, hữu ích khi unload)
      postBeacon(url, fd);
      try { fetchKeepAlive(url, fd); } catch (e) {}
    } catch (e) {}
  };

  // Auto-submit bất đồng bộ: cố gắng gửi request nộp qua beacon/fetch và redirect về trang kết quả
  AsyncAntiCheat.prototype.autoSubmitAsync = function() {
    if (!this.submissionId) return;
    // Đánh dấu để UI khác biết đang có auto-submit (avoids blocking confirms)
    try { window._autoSubmitCountdown = true; } catch (e) {}

    var url = (window.APP_URL || '') + '/controllers/auto_submit.php';
    var fd = new FormData();
    fd.append('submission_id', this.submissionId);
    fd.append('auto_submit', '1');

    // Gửi beacon (best-effort)
    try { postBeacon(url, fd); } catch (e) {}

    // Nếu fetch keepalive có sẵn, cũng thử dùng để nhận response JSON (nếu server trả result_url thì redirect)
    var self = this;
    try {
      if (hasFetchKeepAlive()) {
        fetchKeepAlive(url, fd).then(function(res){
          try { return res.json(); } catch (e) { return Promise.resolve({ success: false }); }
        }).then(function(json){
          if (json && json.success && json.result_url) {
            try { window.location.href = json.result_url; } catch (e) {}
          } else {
            // fallback: điều hướng tới trang kết quả mặc định
            try { window.location.href = (window.APP_URL || '') + '/views/student/exams/result.php?submission_id=' + encodeURIComponent(self.submissionId); } catch (e) {}
          }
        }).catch(function(){
          try { window.location.href = (window.APP_URL || '') + '/views/student/exams/result.php?submission_id=' + encodeURIComponent(self.submissionId); } catch (e) {}
        });
        return;
      }
    } catch (e) {}

    // Nếu fetch không có, fallback sang điều hướng ngay (server hy vọng đã xử lý beacon)
    try { window.location.href = (window.APP_URL || '') + '/views/student/exams/result.php?submission_id=' + encodeURIComponent(this.submissionId); } catch (e) {}
  };

  // ===== detectors (phát hiện hành vi) =====
  // detectContextMenu: lắng nghe sự kiện chuột phải (contextmenu)
  AsyncAntiCheat.prototype.detectContextMenu = function() {
    document.addEventListener('contextmenu', (e) => {
      this.addViolation('contextmenu');
    });
  };

  // detectCopyPaste: lắng nghe copy/paste/cut
  AsyncAntiCheat.prototype.detectCopyPaste = function() {
    document.addEventListener('copy', (e) => { this.addViolation('copy'); });
    document.addEventListener('paste', (e) => { this.addViolation('paste'); });
    document.addEventListener('cut', (e) => { this.addViolation('cut'); });
  };

  // detectVisibilityChange: tab switch (document.hidden)
  AsyncAntiCheat.prototype.detectVisibilityChange = function() {
    document.addEventListener('visibilitychange', () => {
      if (document.hidden && (Date.now() - this.startedAt) > 2000) {
        // không tính các thay đổi quá sớm sau load (tránh false-positive)
        this.addViolation('visibility_hidden');
      }
    });
  };

  // detectFullscreenExit: phát hiện thoát fullscreen
  AsyncAntiCheat.prototype.detectFullscreenExit = function() {
    document.addEventListener('fullscreenchange', () => {
      if (!document.fullscreenElement) {
        this.addViolation('fullscreen_exit');
      }
    });
  };

  // detectKeyboardShortcuts: phím tắt devtools / view-source
  AsyncAntiCheat.prototype.detectKeyboardShortcuts = function() {
    document.addEventListener('keydown', (e) => {
      try {
        if (e.key === 'F12' || (e.ctrlKey && e.shiftKey && (e.key === 'I' || e.key === 'J' || e.key === 'C')) || (e.ctrlKey && e.key === 'U')) {
          this.addViolation('keyboard_shortcut');
        }
      } catch (err) {}
    });
  };

  // detectDevTools: heuristic nhẹ dựa trên khác biệt outer/inner size
  AsyncAntiCheat.prototype.detectDevTools = function() {
    var last = null;
    setInterval(() => {
      try {
        var widthDiff = Math.abs((window.outerWidth || 0) - (window.innerWidth || 0));
        var heightDiff = Math.abs((window.outerHeight || 0) - (window.innerHeight || 0));
        if (widthDiff > 300 || heightDiff > 300) {
          this.addViolation('devtools_open');
        }
      } catch (e) {}
    }, 1500);
  };

  // Expose AsyncAntiCheat ra global (window.AntiCheat) để tương thích (legacy)
  global.AntiCheat = AsyncAntiCheat;

})(window);

/**
 * Phần ES6: AntiCheat, AutoSave, ExamTimer
 * Dưới đây là lớp AntiCheat (bằng cú pháp ES6) có nhiều phương thức và chú thích
 * Chi tiết từng khối được ghi chú bằng tiếng Việt ở trên mỗi hàm / phần quan trọng.
 */

// Lớp AntiCheat: triển khai đầy đủ các detector, camera handling, logging, và auto-submit UX
class AntiCheat {
  constructor(submissionId, maxViolations = 3, options = {}) {
    // Lưu id submission để gắn log/violation lên server
    this.submissionId = submissionId;
    // Ngưỡng vi phạm để tự động nộp
    this.maxViolations = maxViolations;
    this.options = options || {};
    // Nếu có thông tin vi phạm hiện tại thì dùng, nếu không thì bắt đầu từ 0
    this.violations = typeof this.options.currentViolations === 'number' ? this.options.currentViolations : 0;
    this.warningShown = false; // cờ để tránh hiển thị warning lặp

    // Các biến throttle để tránh spam log/vi phạm
    this.lastEventAt = {};
    this.eventCooldownMs = typeof this.options.eventCooldownMs === "number" ? this.options.eventCooldownMs : 2500;
    this.violationCooldownMs = typeof this.options.violationCooldownMs === "number" ? this.options.violationCooldownMs : 5000;
    this.lastViolationAt = 0;
    this.lastVisibilityHiddenAt = 0;
    // Timestamp khi bắt đầu để bỏ qua nhiễu (startup noise)
    this.startedAt = Date.now();
    // Gọi init để đăng ký các listener
    this.init();
  }

  // init đăng ký tất cả các detector và các handler hỗ trợ (camera requests từ server, postMessage,...)
  init() {
    this.preventContextMenu();
    this.preventCopyPaste();
    this.preventKeyboardShortcuts();
    this.detectTabSwitch();
    this.detectFullscreenExit();
    this.detectDevTools();
    this.enableFullscreen();
    // Camera: nếu server yêu cầu bật camera ngay khi render, hoặc khi nhận sự kiện, gọi requestCamera
    try {
      // Nếu server đã inject flag vào window thì cố gắng bật camera
      if (window.SERVER_REQUESTS_CAMERA || window.REQUEST_CAMERA_ON_RENDER) {
        this.requestCamera().catch(function(err){
          console.warn('Camera request failed at init:', err && err.name);
        });
      }

      // Lắng nghe event DOM tùy biến để các script khác có thể trigger bật camera
      document.addEventListener('antiCheat.requestCamera', (ev) => {
        this.requestCamera().catch(function(err){
          console.warn('Camera request failed (event):', err && err.name);
        });
      });

      // Lắng nghe postMessage (hữu ích khi trang nằm trong iframe hoặc parent gửi yêu cầu)
      window.addEventListener('message', (ev) => {
        try {
          if (!ev || !ev.data) return;
          var d = ev.data;
          if (d && (d.type === 'REQUEST_CAMERA' || d.type === 'antiCheat.requestCamera')) {
            this.requestCamera().catch(function(err){
              console.warn('Camera request failed (postMessage):', err && err.name);
            });
          }
        } catch (e) {}
      });
    } catch (e) {}
  }

  // preventContextMenu: chặn menu chuột phải và ghi log + mark violation
  preventContextMenu() {
    document.addEventListener("contextmenu", (e) => {
      try {
        e.preventDefault(); // ngăn menu mặc định
        this.logEvent('right_click'); // ghi log
        this.addViolation('Phát hiện click chuột phải!'); // thêm vi phạm
      } catch (err) {}
    });
  }

  // stopCamera: dừng stream và gỡ video element khỏi DOM, dọn handler beforeunload
  stopCamera() {
    try {
      try {
        if (this._cameraVideoEl) {
          try { this._cameraVideoEl.pause(); } catch (e) {}
          try { this._cameraVideoEl.srcObject = null; } catch (e) {}
          try { if (this._cameraVideoEl.parentNode) this._cameraVideoEl.parentNode.removeChild(this._cameraVideoEl); } catch (e) {}
          this._cameraVideoEl = null;
        }
      } catch (e) {}
      if (this._cameraStream) {
        try {
          // Dừng tất cả tracks (video) để giải phóng camera
          this._cameraStream.getTracks().forEach(function(t){ try { t.stop(); } catch(e){} });
        } catch (e) {}
        this._cameraStream = null;
      }
      if (this.cameraBeforeUnloadHandler) {
        try { window.removeEventListener('beforeunload', this.cameraBeforeUnloadHandler); } catch (e) {}
        this.cameraBeforeUnloadHandler = null;
      }
    } catch (e) {}
  }

  // requestCamera: request quyền camera và attach stream; trả về Promise
  requestCamera(constraints) {
    var self = this;
    // default constraints: camera trước, 640x480, không lấy audio
    constraints = constraints || { video: { width: 640, height: 480, facingMode: 'user' }, audio: false };
    return new Promise(function(resolve, reject){
      try {
        // Kiểm tra hỗ trợ API
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
          self.logEvent('camera_blocked', { reason: 'no_mediaDevices' });
          return reject(new Error('Camera not supported'));
        }
        // Gọi getUserMedia
        navigator.mediaDevices.getUserMedia(constraints).then(function(stream){
          try {
            self._cameraStream = stream; // lưu stream
            self.startCamera(stream); // khởi tạo video element
            // Thêm beforeunload handler để tự stop camera khi rời trang
            try {
              self.cameraBeforeUnloadHandler = function() { try { self.stopCamera(); } catch(e){} };
              window.addEventListener('beforeunload', self.cameraBeforeUnloadHandler);
            } catch (e) {}
            self.logEvent('camera_started');
            resolve(stream);
          } catch (e) {
            reject(e);
          }
        }).catch(function(err){
          try { self.logEvent('camera_blocked', { error: err && err.name }); } catch(e){}
          // Nếu người dùng từ chối quyền, tính như vi phạm (tùy policy)
          if (err && (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError')) {
            try { self.addViolation('Không thể bật camera (bị chặn hoặc từ chối quyền).'); } catch(e){}
          }
          reject(err);
        });
      } catch (err) {
        try { self.logEvent('camera_blocked', { error: err && err.name }); } catch(e){}
        reject(err);
      }
    });
  }

  // startCamera: tạo video element (gần như ẩn) và attach stream để stream không bị tắt
  startCamera(stream) {
    try {
      var video = document.createElement('video');
      video.autoplay = true;
      video.muted = true; // tắt âm để không gây phiền
      video.playsInline = true; // tránh chuyển sang fullscreen trên iOS
      // Giữ element ở góc dưới phải, nhỏ và gần như trong suốt để vẫn hoạt động
      video.style.position = 'fixed';
      video.style.right = '0px';
      video.style.bottom = '0px';
      video.style.width = '160px';
      video.style.height = '120px';
      video.style.zIndex = '9999';
      video.style.opacity = '0.01'; // gần như vô hình nhưng vẫn render
      try { video.setAttribute('aria-hidden','true'); } catch(e){}
      try { video.srcObject = stream; } catch (e) { video.src = window.URL.createObjectURL(stream); }
      document.body.appendChild(video);
      try { video.play().catch(()=>{}); } catch(e){}
      this._cameraVideoEl = video; // lưu reference
    } catch (e) {
      try { this.logEvent('camera_start_failed', { error: e && e.name }); } catch(ex){}
    }
  }

  // preventCopyPaste: chặn copy/paste/cut và ghi log + vi phạm
  preventCopyPaste() {
    document.addEventListener("copy", (e) => {
      e.preventDefault();
      this.logEvent("copy_attempt");
      this.addViolation("Phát hiện hành vi copy!");
    });

    document.addEventListener("paste", (e) => {
      e.preventDefault();
      this.logEvent("paste_attempt");
      this.addViolation("Phát hiện hành vi paste!");
    });

    document.addEventListener("cut", (e) => {
      e.preventDefault();
      this.logEvent("cut_attempt");
    });
  }

  // preventKeyboardShortcuts: chặn các phím tắt phổ biến để mở devtools hoặc copy
  preventKeyboardShortcuts() {
    document.addEventListener("keydown", (e) => {
      // Chặn F12, Ctrl+Shift+I, Ctrl+Shift+J, Ctrl+U
      if (
        e.key === "F12" ||
        (e.ctrlKey && e.shiftKey && (e.key === "I" || e.key === "J" || e.key === "C")) ||
        (e.ctrlKey && e.key === "U")
      ) {
        e.preventDefault();
        this.logEvent("keyboard_shortcut", { key: e.key, ctrl: e.ctrlKey, shift: e.shiftKey });
        this.addViolation("Phát hiện sử dụng phím tắt không được phép!");
        return false;
      }

      // Chặn Ctrl+C, Ctrl+V, Ctrl+X
      if (e.ctrlKey && ["c", "v", "x"].includes(e.key.toLowerCase())) {
        e.preventDefault();
        this.logEvent("keyboard_shortcut", { key: e.key });
        return false;
      }

      // PrintScreen: chỉ log và cảnh báo vì không thể chặn hoàn toàn
      if (e.key === "PrintScreen") {
        this.logEvent("printscreen_attempt");
        this.showWarning("Chức năng chụp màn hình đã bị vô hiệu hóa!");
      }
    });
  }

  // detectTabSwitch: phát hiện chuyển tab / ẩn trang
  detectTabSwitch() {
    document.addEventListener("visibilitychange", () => {
      const now = Date.now();
      // Bỏ qua những ẩn hiện ngay sau khi load để tránh nhiễu
      if (now - this.startedAt < 2000) {
        this.logEvent('tab_switch_startup', { hidden: !!document.hidden });
        return;
      }

      if (document.hidden) {
        const sinceLast = now - (this.lastVisibilityHiddenAt || 0);
        this.logEvent("tab_switch", { hidden: true });
        this.lastVisibilityHiddenAt = now;
        if (sinceLast > 500) {
          this.addViolation("Phát hiện chuyển tab! Vui lòng không rời khỏi trang thi.");
        } else {
          this.showWarning('Vui lòng không rời khỏi trang thi.');
        }
      } else {
        this.logEvent("tab_switch", { hidden: false });
      }
    });

    // window.blur: cửa sổ mất focus (khác với visibilitychange trên một số trình duyệt)
    window.addEventListener('blur', () => {
      const now = Date.now();
      if (now - this.startedAt < 2000) return; // bỏ qua startup noise

      const dedup = (now - this.lastVisibilityHiddenAt) < 1500;
      if (!dedup) {
        this.logEvent('window_blur');
      }
      this.showWarning('Vui lòng không chuyển sang cửa sổ khác!');
    });
  }

  // detectFullscreenExit: nếu user thoát fullscreen -> ghi log + vi phạm
  detectFullscreenExit() {
    document.addEventListener("fullscreenchange", () => {
      if (!document.fullscreenElement) {
        this.logEvent("fullscreen_exit");
        this.addViolation("Phát hiện thoát chế độ toàn màn hình!");
        // cố gắng bật lại fullscreen sau 2s
        setTimeout(() => { this.enableFullscreen(); }, 2000);
      }
    });
  }

  // detectDevTools: heuristic dựa trên width/height differences, có debouncing
  detectDevTools() {
    const widthThreshold = 300;
    const heightThreshold = 300;
    let consecutive = 0;
    let cooldownUntil = 0;
    const IGNORE_MS = 5000; // ignore early detections

    setInterval(() => {
      if (Date.now() < cooldownUntil) return;
      if (Date.now() - this.startedAt < IGNORE_MS) return;
      let widthDiff = 0, heightDiff = 0;
      try {
        widthDiff = Math.abs((window.outerWidth || 0) - (window.innerWidth || 0));
        heightDiff = Math.abs((window.outerHeight || 0) - (window.innerHeight || 0));
      } catch (e) {
        console.debug('DevTools detection measurement failed', e);
        return;
      }
      const suspected = widthDiff > widthThreshold || heightDiff > heightThreshold;
      if (suspected) consecutive++; else consecutive = 0;
      if (consecutive >= 3) {
        this.logEvent("devtools_open", { widthDiff, heightDiff });
        this.addViolation("Phát hiện mở Developer Tools!");
        consecutive = 0; cooldownUntil = Date.now() + 10000; // 10s cooldown
      }
    }, 1000);
  }

  // enableFullscreen: cố gắng yêu cầu chế độ fullscreen cho document.documentElement
  enableFullscreen() {
    const elem = document.documentElement;
    try {
      if (typeof document.fullscreenEnabled !== 'undefined' && !document.fullscreenEnabled) {
        console.warn('Fullscreen not enabled by document.fullscreenEnabled');
        return;
      }
      if (elem.requestFullscreen) {
        try { elem.requestFullscreen().catch((err) => { console.warn('Cannot enable fullscreen (user gesture required / permission):', err); }); } catch (err) { console.warn('requestFullscreen threw:', err); }
      } else if (elem.webkitRequestFullscreen) {
        try { elem.webkitRequestFullscreen(); } catch (e) { console.warn('webkitRequestFullscreen failed', e); }
      } else if (elem.msRequestFullscreen) {
        try { elem.msRequestFullscreen(); } catch (e) { console.warn('msRequestFullscreen failed', e); }
      }
    } catch (err) {
      console.warn('Cannot enable fullscreen (unexpected):', err);
    }
  }

  // addViolation: tăng counter vi phạm với dedupe ngắn, gửi server, autoSubmit nếu > ngưỡng
  addViolation(message) {
    const now = Date.now();
    const MIN_DEDUPE_MS = 300; // ignore duplicate trong 300ms
    if (now - this.lastViolationAt < MIN_DEDUPE_MS) return; // ignore
    this.lastViolationAt = now;
    this.violations++;
    console.warn(`Vi phạm #${this.violations}: ${message}`);
    try { this.sendViolation(); } catch (e) {}
    if (this.violations >= this.maxViolations) this.autoSubmit();
  }

  // showViolationBanner/showWarning: placeholder cho UI, hiện tại suppressed (console.debug)
  showViolationBanner(message) { console.debug('showViolationBanner suppressed:', message); }
  showWarning(message) { console.debug('showWarning suppressed:', message); }

  // logEvent: chuẩn hóa kiểu event, throttle per-event, gửi JSON tới monitor_log.php
  logEvent(eventType, eventData = {}) {
    const allowed = ["tab_switch","copy_attempt","paste_attempt","right_click","devtools_open","fullscreen_exit","suspicious_time","camera_blocked","multiple_tabs","keyboard_shortcut","window_blur","other"];
    let normalizedType = eventType;
    const payloadData = { ...eventData };
    if (!allowed.includes(eventType)) { payloadData.original_type = eventType; normalizedType = "other"; }
    try {
      const now = Date.now();
      const last = this.lastEventAt[normalizedType] || 0;
      if (this.eventCooldownMs > 0 && now - last < this.eventCooldownMs) return; // per-event cooldown
      this.lastEventAt[normalizedType] = now;
    } catch (e) {}
    const data = { submission_id: this.submissionId, event_type: normalizedType, event_data: JSON.stringify(payloadData), timestamp: new Date().toISOString() };
    const logUrl = window.APP_URL ? `${window.APP_URL}/controllers/monitor_log.php` : "../../../controllers/monitor_log.php";
    fetch(logUrl, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(data) })
      .then((res) => res.json().catch(() => ({ success: false, message: "Invalid JSON" })))
      .then((resp) => { if (!resp || resp.success !== true) console.warn("Log not accepted:", resp && resp.message); })
      .catch((err) => console.error("Log error:", err));
  }

  // sendViolation: gửi số vi phạm lên server (JSON POST)
  sendViolation() {
    const vioUrl = window.APP_URL ? `${window.APP_URL}/controllers/update_violations.php` : "../../../controllers/update_violations.php";
    fetch(vioUrl, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ submission_id: this.submissionId, violations: this.violations }) }).catch((err) => console.error("Violation update error:", err));
  }

  // autoSubmit: flow nộp bài có cơ chế hiển thị modal không thể hủy, timer bắt buộc, và submit form nếu có
  autoSubmit() {
    const message = "Bạn đã vi phạm quá nhiều lần! Bài thi sẽ tự động được nộp.";
    const doSubmit = function() {
      try {
        try { window._autoSubmitCountdown = false; } catch (e) {}
        try { window._forcedAutoSubmit = true; } catch (e) {}
        try { window._allowPageUnload = true; } catch (e) {}
        // Hide bootstrap modals nếu có
        try { document.querySelectorAll('.modal.show').forEach(function(m) { try { const inst = bootstrap.Modal.getInstance(m) || new bootstrap.Modal(m); inst.hide(); } catch (e) {} }); } catch (e) {}
        try { if (typeof showSubmitOverlay === 'function') showSubmitOverlay(); } catch (e) {}
        const form = document.getElementById("exam-form");
        if (form) {
          const input = document.createElement("input"); input.type = "hidden"; input.name = "auto_submit"; input.value = "1"; form.appendChild(input);
          try { if (typeof form.requestSubmit === 'function') form.requestSubmit(); else form.submit(); } catch (e) { form.submit(); }
          return;
        }
      } catch (err) { console.error('autoSubmit doSubmit error', err); }
      try { window.location.href = "../../index.php"; } catch (e) {}
    };

    const FORCED_SECONDS = 10; // khoảng thời gian bắt buộc trước khi nộp
    try { window._autoSubmitCountdown = true; } catch (e) {}
    try { window._allowPageUnload = true; } catch (e) {}
    try { if (window.examBeforeUnloadHandler && typeof window.removeEventListener === 'function') { try { window.removeEventListener('beforeunload', window.examBeforeUnloadHandler); } catch (e) {} } } catch (e) {}

    let forcedTimer = null;
    try { forcedTimer = setTimeout(function() { try { doSubmit(); } catch (e) { console.error('forced autoSubmit failed', e); } }, FORCED_SECONDS * 1000); } catch (e) { forcedTimer = null; try { window._autoSubmitCountdown = false; } catch (e) {} }

    // Remove camera beforeunload handler nếu có
    try { if (this.cameraBeforeUnloadHandler && typeof window.removeEventListener === 'function') { try { window.removeEventListener('beforeunload', this.cameraBeforeUnloadHandler); } catch (e) {} } } catch (e) {}

    // Nếu có helper modal enforced, hiển thị countdown không cho hủy và khi hết gọi doSubmit
    if (typeof window.showEnforcedModal === 'function') {
      try {
        const modalMessage = message + '\n\nBài sẽ được tự động nộp khi kết thúc đếm ngược.';
        showEnforcedModal(modalMessage, FORCED_SECONDS, {
          allowCancel: false,
          onExpire: function() {
            if (forcedTimer) { clearTimeout(forcedTimer); forcedTimer = null; }
            try { window._autoSubmitCountdown = false; } catch (e) {}
            doSubmit();
          }
        });
        return;
      } catch (e) { console.error('showEnforcedModal failed', e); }
    }

    if (!forcedTimer) { try { window._autoSubmitCountdown = false; } catch (e) {} doSubmit(); }
  }
}

// ===== Auto-save (lưu trữ tạm thời form mỗi khoảng thời gian) =====
class AutoSave {
  constructor(formId, interval = 30000) {
    this.formId = formId;
    this.interval = interval; // ms
    this.timer = null;
    this.lastSaved = null;
    this.init();
  }

  // init: nếu form tồn tại, start timer
  init() {
    const form = document.getElementById(this.formId);
    if (!form) return;
    this.timer = setInterval(() => this.save(), this.interval);
  }

  // save: gửi FormData lên controllers/auto_save.php và hiển thị thông báo khi thành công
  async save() {
    const form = document.getElementById(this.formId);
    if (!form) return;
    try {
      const data = new FormData(form);
      const url = window.APP_URL ? `${window.APP_URL}/controllers/auto_save.php` : "../../../controllers/auto_save.php";
      const response = await fetch(url, { method: "POST", body: data });
      const json = await response.json().catch(() => ({ success: false, message: "Invalid JSON" }));
      if (json && json.success) { this.lastSaved = new Date(); this.showSaveNotification(); } else { console.warn("Auto-save failed:", json && json.message); }
    } catch (err) { console.error("Auto-save error:", err); }
  }

  // Hiển thị notification nhỏ khi autosave thành công
  showSaveNotification() {
    const notification = document.getElementById("auto-save-notification");
    if (notification) {
      notification.textContent = "Đã tự động lưu lúc " + new Date().toLocaleTimeString();
      notification.style.display = "block";
      setTimeout(() => { notification.style.display = "none"; }, 2000);
    }
  }

  stop() { if (this.timer) { clearInterval(this.timer); this.timer = null; } }
}

// ===== ExamTimer: đếm ngược thời gian làm bài =====
class ExamTimer {
  constructor(duration, onExpire) {
    this.duration = duration; // seconds
    this.remaining = duration;
    this.onExpire = onExpire; // callback khi hết giờ
    this.timer = null;
    this.warningThreshold = 300; // 5 phút
    this.init();
  }

  // init: bắt đầu interval 1s
  init() {
    this.updateDisplay();
    this.timer = setInterval(() => {
      this.remaining--;
      this.updateDisplay();
      if (this.remaining === this.warningThreshold) this.showWarning();
      if (this.remaining <= 0) this.expire();
    }, 1000);
  }

  // updateDisplay: hiển thị HH:MM:SS vào element #exam-timer
  updateDisplay() {
    const hours = Math.floor(this.remaining / 3600);
    const minutes = Math.floor((this.remaining % 3600) / 60);
    const seconds = this.remaining % 60;
    const display = `${String(hours).padStart(2, "0")}:${String(minutes).padStart(2, "0")}:${String(seconds).padStart(2, "0")}`;
    const timerElement = document.getElementById("exam-timer");
    if (timerElement) {
      timerElement.textContent = display;
      if (this.remaining <= this.warningThreshold) {
        timerElement.classList.add("text-danger", "fw-bold");
        if (this.remaining <= 60) timerElement.classList.add("timer-pulse");
      }
    }
  }

  // showWarning: thông báo trước khi còn ít thời gian (5 phút)
  showWarning() {
    try { if (typeof window.showToast === 'function') { showToast('⏰ Cảnh báo: Còn 5 phút để hoàn thành bài thi!', 'warning'); return; } } catch (e) {}
    console.warn('⏰ Cảnh báo: Còn 5 phút để hoàn thành bài thi!');
  }

  // expire: khi hết giờ, gọi callback onExpire và hiển thị modal/Toast
  expire() {
    clearInterval(this.timer);
    const message = "⏰ Hết giờ làm bài! Bài thi sẽ tự động được nộp.";
    const self = this;
    const doExpire = function() { if (self.onExpire) { try { self.onExpire(); } catch (e) { console.error(e); } } };
    if (typeof window.showEnforcedModal === 'function') {
      try { showEnforcedModal(message, 0, { allowCancel: false, onExpire: doExpire }); return; } catch (e) { console.error('showEnforcedModal failed', e); }
    }
    try { if (typeof window.showToast === 'function') { showToast(message, 'error'); } else { console.warn(message); } } catch (e) {}
    doExpire();
  }

  stop() { if (this.timer) clearInterval(this.timer); }
}
