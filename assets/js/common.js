/**
 * Common JavaScript Functions
 *
 * Phiên bản đã chèn chú thích tiếng Việt giữa các khối và trước các câu lệnh quan trọng
 * (giữ nguyên logic, chỉ thêm comment để giải thích).
 */

// Xác nhận hành động xóa
// Trả về Promise<boolean> — true nếu người dùng xác nhận.
// Mục tiêu: tránh dùng hộp thoại blocking (native confirm).
function confirmDelete(message = "Bạn có chắc chắn muốn xóa?") {
  // Bắt đầu hàm confirmDelete với thông điệp mặc định
  try {
    // Nếu đang ở trong flow auto-submit ép buộc, không yêu cầu xác nhận — trả về Promise true
    if (window._forcedAutoSubmit || window._autoSubmitCountdown) {
      // Trả về Promise.resolve(true) để caller có thể await mà không bị blocking
      return Promise.resolve(true);
    }
  } catch (e) {}

  // Thử ủy quyền cho modal-based confirm (không block)
  try {
    if (typeof window.showConfirm === 'function') {
      // Ủy quyền cho modal-based confirm; hàm này trả Promise<boolean>
      return showConfirm({ message: message, title: 'Xác nhận', confirmText: 'Xác nhận', cancelText: 'Hủy' });
    }
    if (typeof window.confirmFallbackNonBlocking === 'function') {
      // Nếu có fallback non-blocking khác, gọi nó
      return window.confirmFallbackNonBlocking(message, 'Xác nhận', 'Xác nhận', 'Hủy');
    }
  } catch (e) {
    // Ghi cảnh báo nếu gọi UI tùy biến bị lỗi
    console.warn('confirmDelete fallback failed', e);
  }

  // Nếu không có cơ chế non-blocking, trả về Promise.resolve(false) — hành động sẽ bị hủy
  return Promise.resolve(false);
}

// Hiển thị overlay/loading spinner
function showLoading() {
  // Tạo phần tử div để làm overlay spinner
  const spinner = document.createElement("div");
  // Gắn id để có thể xóa dễ dàng sau này
  spinner.id = "loading-spinner";
  // Gán lớp CSS overlay; style được định nghĩa trong stylesheet
  spinner.className = "spinner-overlay";
  // Nội dung HTML của spinner sử dụng Bootstrap spinner
  spinner.innerHTML = `
        <div class="spinner-border text-primary" role="status">
            <span class="visually-hidden">Loading...</span>
        </div>
    `;
  // Thêm spinner vào cuối body để hiển thị overlay (DOM mutation)
  document.body.appendChild(spinner);
}

// Ẩn spinner nếu tồn tại
function hideLoading() {
  // Lấy phần tử spinner theo id
  const spinner = document.getElementById("loading-spinner");
  // Nếu tồn tại thì xóa khỏi DOM
  if (spinner) {
    spinner.remove();
  }
}

// Format number với dấu phân ngàn (ví dụ 1000000 -> 1,000,000)
function formatNumber(num) {
  // Chuyển số về string rồi chèn dấu phẩy hàng nghìn bằng regex
  return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
}

// Xem trước ảnh trước khi upload: truyền input[type=file] và id của <img> để hiển thị
function previewImage(input, previewId) {
  // Nếu có file được chọn thì tiến hành đọc
  if (input.files && input.files[0]) {
    const reader = new FileReader();

    // Khi FileReader đọc xong, gán data URL cho src của ảnh preview
    reader.onload = function (e) {
      const preview = document.getElementById(previewId);
      if (preview) {
        preview.src = e.target.result; // gán data URL
        preview.style.display = "block"; // hiện ảnh
      }
    };

    // Bắt đầu đọc file dưới dạng DataURL (I/O client-side, không upload)
    reader.readAsDataURL(input.files[0]);
  }
}

// Validate kích thước file (MB). Nếu quá lớn, hiển thị toast (nếu có) và reset input
function validateFileSize(input, maxSizeMB = 5) {
  // Nếu input có file, kiểm tra kích thước
  if (input.files && input.files[0]) {
    const fileSize = input.files[0].size / 1024 / 1024; // MB

    // Nếu lớn hơn giới hạn, thông báo và xóa giá trị input
    if (fileSize > maxSizeMB) {
      if (typeof showToast === 'function') {
        showToast(`Kích thước file không được vượt quá ${maxSizeMB}MB`, 'warning');
      } else {
        // Fallback: log trên console (tránh dialog blocking trong luồng thi)
        console.warn(`Kích thước file không được vượt quá ${maxSizeMB}MB`);
      }
      // Clear selected file để người dùng phải chọn lại
      input.value = "";
      return false;
    }
  }
  // Nếu hợp lệ, trả true
  return true;
}

// Chuyển đổi hiển thị/mask mật khẩu và đổi icon tương ứng
function togglePasswordVisibility(inputId, iconId) {
  // Lấy phần tử input và icon
  const input = document.getElementById(inputId);
  const icon = document.getElementById(iconId);

  // Nếu đang ở trạng thái ẩn (password) -> hiện (text) và đổi icon
  if (input.type === "password") {
    // Thay đổi thuộc tính type để hiện mật khẩu
    input.type = "text";
    icon.classList.remove("fa-eye");
    icon.classList.add("fa-eye-slash");
  } else {
    // Trở về trạng thái ẩn
    input.type = "password";
    icon.classList.remove("fa-eye-slash");
    icon.classList.add("fa-eye");
  }
}

// Copy text vào clipboard. Ưu tiên navigator.clipboard nếu trình duyệt hỗ trợ.
function copyToClipboard(text) {
  // Nếu hỗ trợ API clipboard hiện đại thì dùng
  if (navigator.clipboard) {
    // Gọi API không-blocking
    navigator.clipboard.writeText(text).then(() => {
      // Thông báo thành công
      showToast("success", "Đã copy vào clipboard!");
    });
  } else {
    // Fallback: tạo textarea tạm, select và execCommand('copy')
    const textarea = document.createElement("textarea");
    textarea.value = text;
    document.body.appendChild(textarea);
    textarea.select();
    // Thực thi copy bằng phương pháp cũ và dọn phần tử tạm
    document.execCommand("copy");
    document.body.removeChild(textarea);
    showToast("success", "Đã copy vào clipboard!");
  }
}

// Hiển thị toast notification. Hàm cố gắng ủy quyền cho window.showToast của theme trước.
function showToast(type, message, duration = 3000) {
  // Nếu theme cung cấp hàm showToast, ủy quyền cho hàm đó để đồng bộ UI
  if (typeof window.showToast === 'function') {
    try {
      // Gọi hàm showToast của theme (có thể khác param), hy vọng trả về nhanh
      window.showToast(message, type);
      return;
    } catch (e) {
      console.warn('showToast delegation failed, falling back', e);
    }
  }

  // Fallback: tạo toast bằng Bootstrap tạm thời
  const toast = document.createElement("div");
  toast.className = `toast position-fixed top-0 end-0 m-3`;
  toast.style.zIndex = "10001";

  const bgClass = type === "success" ? "bg-success" : type === "error" ? "bg-danger" : type === "warning" ? "bg-warning" : "bg-info";

  toast.innerHTML = `
        <div class="toast-header ${bgClass} text-white">
            <strong class="me-auto">
                <i class="fas fa-${type === "success" ? "check-circle" : "info-circle"}"></i>
                Thông báo
            </strong>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast"></button>
        </div>
        <div class="toast-body">${message}</div>
    `;

  // Thêm toast vào DOM
  document.body.appendChild(toast);

  // Khởi tạo và hiển thị bằng Bootstrap API
  const bsToast = new bootstrap.Toast(toast, { delay: duration });
  bsToast.show();

  // Sau khi toast ẩn, dọn phần tử khỏi DOM
  setTimeout(() => toast.remove(), duration + 500);
}

// Gửi form AJAX: serialize FormData và gửi tới action của form
// successCallback/errorCallback là callback tuỳ ý để xử lý phản hồi
function submitFormAjax(formId, successCallback, errorCallback) {
  // Lấy form theo id; nếu không tồn tại thì thoát
  const form = document.getElementById(formId);
  if (!form) return;

  // Hiển thị spinner toàn trang
  showLoading();

  // Tạo FormData để gửi (hỗ trợ file)
  const formData = new FormData(form);

  // Gửi fetch đến action của form, method mặc định POST
  fetch(form.action, { method: form.method || "POST", body: formData })
    // Chuyển response sang JSON (lưu ý: endpoint cần trả JSON)
    .then((response) => response.json())
    .then((data) => {
      // Ẩn spinner sau khi nhận response
      hideLoading();
      if (data.success) {
        // Gọi callback thành công nếu có
        if (successCallback) successCallback(data);
      } else {
        // Gọi callback lỗi và hiển thị toast lỗi
        if (errorCallback) errorCallback(data);
        showToast("error", data.message || "Có lỗi xảy ra");
      }
    })
    .catch((error) => {
      // Bắt lỗi mạng / JSON parse
      hideLoading();
      console.error("Error:", error);
      showToast("error", "Có lỗi xảy ra khi xử lý yêu cầu");
      if (errorCallback) errorCallback(error);
    });
}

// Helper khởi tạo DataTable với cấu hình mặc định (tiếng Việt)
function initDataTable(tableId, options = {}) {
  // Cấu hình mặc định cho DataTable (tiếng Việt, responsive,...)
  const defaultOptions = {
    language: { url: "//cdn.datatables.net/plug-ins/1.13.4/i18n/vi.json" },
    pageLength: 20,
    responsive: true,
    order: [[0, "desc"]],
  };

  // Khởi tạo DataTable bằng jQuery plugin và merge options
  return $(`#${tableId}`).DataTable({ ...defaultOptions, ...options });
}

// Debounce: trả về hàm đã bị debounce để giảm tần suất gọi hàm (thường dùng cho input events)
function debounce(func, wait) {
  // Trả về hàm đã được debounce
  let timeout;
  return function executedFunction(...args) {
    // Khi timer kết thúc, gọi hàm gốc với các tham số
    const later = () => {
      clearTimeout(timeout);
      func(...args);
    };
    // Reset timer mỗi lần hàm wrapper được gọi
    clearTimeout(timeout);
    timeout = setTimeout(later, wait);
  };
}

/**
 * Client-side search utility
 * Hướng dẫn ngắn:
 *  - Thêm attribute `data-client-search-target` vào input/textarea với selector của container chứa các item
 *  - Tuỳ chọn: `data-client-search-item` để định nghĩa selector cho từng item
 *  - Tuỳ chọn: `data-client-search-mode` = 'table'|'list'
 *
 * Hàm khởi tạo sẽ tìm container hợp lệ (trong scope nếu selector global không match) và lắng nghe sự kiện input
 */
function initClientSideSearch(inputEl, options = {}) {
  // Bảo vệ nếu inputEl không được truyền vào
  if (!inputEl) return;

  // Lấy selector mục tiêu từ data attribute hoặc options
  const targetSelector = inputEl.dataset.clientSearchTarget || options.target;
  if (!targetSelector) return;

  // Tìm container theo selector; nếu không tìm thấy global, tìm trong scope gần input
  const container = document.querySelector(targetSelector);
  let resolvedContainer = container;
  if (!resolvedContainer) {
    // Thử tìm container trong scope xung quanh input để tránh global selector misses
    const scope = inputEl.closest('form, main, .container, body');
    if (scope) resolvedContainer = scope.querySelector(targetSelector);
  }
  if (!resolvedContainer) {
    console.debug('initClientSideSearch: target container not found for selector', targetSelector, inputEl);
    return;
  }

  // Xác định selector cho item (có thể định nghĩa bằng data-client-search-item)
  let itemSelector = inputEl.dataset.clientSearchItem || options.item;
  const mode = inputEl.dataset.clientSearchMode || options.mode || (container.tagName.toLowerCase() === 'tbody' ? 'table' : 'list');
  if (!itemSelector) itemSelector = mode === 'table' || container.tagName.toLowerCase() === 'tbody' ? 'tr' : '.list-group-item';

  // Snapshot ban đầu để debug (không dùng cho logic lọc động)
  const initialItems = Array.from(resolvedContainer.querySelectorAll(itemSelector));
  console.debug('initClientSideSearch: initializing', { input: inputEl, targetSelector, itemSelector, initialCount: initialItems.length });

  // matchText: kiểm tra textContent và các attribute data-search* để tìm
  function matchText(el, q) {
    const attrs = Array.from(el.attributes || []).filter(a => a.name.startsWith('data-search'));
    let hay = el.textContent || '';
    attrs.forEach(a => { hay += ' ' + a.value; });
    return hay.toLowerCase().indexOf(q) !== -1;
  }

  // filter: lọc các item theo query hiện tại
  function filter() {
    const q = (inputEl.value || '').trim().toLowerCase();
    let any = false;
    // Lấy danh sách item hiện thời (hỗ trợ DOM thay đổi động)
    const itemsLive = Array.from(resolvedContainer.querySelectorAll(itemSelector));
    // Duyệt từng item để ẩn/hiện
    itemsLive.forEach(it => {
      const show = !q || matchText(it, q);
      // DOM mutation: set style.display để hiện/ẩn
      it.style.display = show ? '' : 'none';
      if (show) any = true;
    });

    // Nếu có hàng placeholder cho "no results", toggle hiển thị của nó
    try {
      const placeholder = container.querySelector('td[colspan]') || container.querySelector('tr.no-results');
      if (placeholder) placeholder.style.display = any ? 'none' : '';
    } catch (e) {}
  }

  // Debounce filter để giảm số lần thao tác DOM
  const debounced = debounce(filter, Number(inputEl.dataset.clientSearchDebounce) || 200);
  inputEl.addEventListener('input', debounced);
  inputEl.addEventListener('keydown', function (ev) {
    // Bắt Enter để thực hiện tìm ngay
    if (ev.key === 'Enter') {
      ev.preventDefault();
      filter();
    }
  });

  // Chạy filter một lần để thiết lập trạng thái ban đầu
  filter();
}

// Auto-init: tìm tất cả input/textarea có attribute data-client-search-target và khởi tạo
document.addEventListener('DOMContentLoaded', function () {
  try {
    const inputs = document.querySelectorAll('input[data-client-search-target], textarea[data-client-search-target]');
    inputs.forEach(inp => initClientSideSearch(inp));
  } catch (e) {
    console.warn('client-side search init failed', e);
  }
});

// Auto-resize textarea theo nội dung (tăng/giảm height để vừa đủ)
function autoResizeTextarea(textarea) {
  // Reset height để scrollHeight được tính đúng, sau đó set height = scrollHeight
  textarea.style.height = "auto";
  textarea.style.height = textarea.scrollHeight + "px";
}

// Khởi tạo auto-resize cho textarea có class .auto-resize khi DOM load
document.addEventListener("DOMContentLoaded", function () {
  const textareas = document.querySelectorAll("textarea.auto-resize");
  textareas.forEach((textarea) => {
    textarea.addEventListener("input", function () { autoResizeTextarea(this); });
    autoResizeTextarea(textarea); // set lần đầu
  });
});

// Validate form trước khi submit: kiểm tra các trường required
function validateForm(formId) {
  // Lấy form theo id; nếu không có trả về false
  const form = document.getElementById(formId);
  if (!form) return false;

  // Chọn tất cả các input/textarea/select có thuộc tính required
  const inputs = form.querySelectorAll("input[required], textarea[required], select[required]");
  let valid = true;

  // Duyệt từng input: nếu rỗng -> thêm class is-invalid để Bootstrap hiển thị trạng thái lỗi
  inputs.forEach((input) => {
    if (!input.value.trim()) {
      input.classList.add("is-invalid");
      valid = false;
    } else {
      // Nếu có giá trị, đảm bảo xóa trạng thái lỗi cũ
      input.classList.remove("is-invalid");
    }
  });

  // Nếu có trường không hợp lệ, hiển thị toast cảnh báo
  if (!valid) {
    showToast("warning", "Vui lòng điền đầy đủ thông tin bắt buộc");
  }

  return valid;
}

// Khởi tạo tooltip của Bootstrap cho các phần tử có attribute data-bs-toggle="tooltip"
function initTooltips() {
  // Tìm tất cả phần tử có attribute data-bs-toggle="tooltip"
  const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
  // Khởi tạo Bootstrap Tooltip cho từng phần tử
  tooltipTriggerList.map(function (tooltipTriggerEl) {
    return new bootstrap.Tooltip(tooltipTriggerEl);
  });
}

// Khởi tạo tooltips và auto-dismiss alerts khi DOM sẵn sàng
document.addEventListener("DOMContentLoaded", function () {
  initTooltips();

  // Tự động đóng các alert có class .alert-dismissible sau 5 giây
  const alerts = document.querySelectorAll(".alert-dismissible");
  alerts.forEach((alert) => {
    setTimeout(() => {
      // Lấy instance Bootstrap Alert và gọi close() để ẩn
      const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
      bsAlert.close();
    }, 5000);
  });
});
/**
 * Common JavaScript Functions
 *
 * Tôi sẽ chèn chú thích bằng tiếng Việt trước mỗi hàm và các dòng/khối quan trọng
 * để bạn dễ hiểu luồng xử lý mà không thay đổi hành vi chạy của mã.
 */

// Xác nhận hành động xóa
// Trả về Promise<boolean> — true nếu người dùng xác nhận. Mục tiêu là tránh dùng hộp thoại blocking (native confirm)
// Nếu có hàm modal tùy biến (showConfirm / confirmFallbackNonBlocking) thì ưu tiên dùng chúng.
function confirmDelete(message = "Bạn có chắc chắn muốn xóa?") {
  try {
    // Nếu đang trong trạng thái auto-submit ép buộc, bỏ qua confirm và trả về true
    if (window._forcedAutoSubmit || window._autoSubmitCountdown) return Promise.resolve(true);
  } catch (e) {}

  // Nếu có hàm showConfirm do theme/khung UI cung cấp, ủy quyền cho hàm đó để tránh dialog blocking
  try {
    if (typeof window.showConfirm === 'function') {
      return showConfirm({ message: message, title: 'Xác nhận', confirmText: 'Xác nhận', cancelText: 'Hủy' });
    }
    // fallback non-blocking custom confirm
    if (typeof window.confirmFallbackNonBlocking === 'function') {
      return window.confirmFallbackNonBlocking(message, 'Xác nhận', 'Xác nhận', 'Hủy');
    }
  } catch (e) {
    console.warn('confirmDelete fallback failed', e);
  }

  // Nếu không có lựa chọn an toàn, trả về false để hành động bị hủy (an toàn hơn)
  return Promise.resolve(false);
}

// Hiển thị overlay/loading spinner
function showLoading() {
  const spinner = document.createElement("div");
  spinner.id = "loading-spinner";
  spinner.className = "spinner-overlay"; // lớp CSS có thể có sẵn trong style.css
  // Nội dung spinner (Bootstrap)
  spinner.innerHTML = `
        <div class="spinner-border text-primary" role="status">
            <span class="visually-hidden">Loading...</span>
        </div>
    `;
  document.body.appendChild(spinner);
}

// Ẩn spinner nếu tồn tại
function hideLoading() {
  const spinner = document.getElementById("loading-spinner");
  if (spinner) {
    spinner.remove();
  }
}

// Format number với dấu phân ngàn (ví dụ 1000000 -> 1,000,000)
function formatNumber(num) {
  return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
}

// Xem trước ảnh trước khi upload: truyền input[type=file] và id của <img> để hiển thị
function previewImage(input, previewId) {
  if (input.files && input.files[0]) {
    const reader = new FileReader();

    reader.onload = function (e) {
      const preview = document.getElementById(previewId);
      if (preview) {
        preview.src = e.target.result; // gán data URL
        preview.style.display = "block"; // hiện ảnh
      }
    };

    // Đọc file dưới dạng DataURL để có thể gán vào src img
    reader.readAsDataURL(input.files[0]);
  }
}

// Validate kích thước file (MB). Nếu quá lớn, hiển thị toast (nếu có) và reset input
function validateFileSize(input, maxSizeMB = 5) {
  if (input.files && input.files[0]) {
    const fileSize = input.files[0].size / 1024 / 1024; // MB

    if (fileSize > maxSizeMB) {
      if (typeof showToast === 'function') {
        showToast(`Kích thước file không được vượt quá ${maxSizeMB}MB`, 'warning');
      } else {
        // Fallback: log trên console (tránh dialog blocking trong luồng thi)
        console.warn(`Kích thước file không được vượt quá ${maxSizeMB}MB`);
      }
      input.value = ""; // xóa file đã chọn
      return false;
    }
  }
  return true;
}

// Chuyển đổi hiển thị/mask mật khẩu và đổi icon tương ứng
function togglePasswordVisibility(inputId, iconId) {
  const input = document.getElementById(inputId);
  const icon = document.getElementById(iconId);

  if (input.type === "password") {
    input.type = "text"; // hiện mật khẩu
    icon.classList.remove("fa-eye");
    icon.classList.add("fa-eye-slash");
  } else {
    input.type = "password"; // ẩn mật khẩu
    icon.classList.remove("fa-eye-slash");
    icon.classList.add("fa-eye");
  }
}

// Copy text vào clipboard. Ưu tiên navigator.clipboard nếu trình duyệt hỗ trợ.
function copyToClipboard(text) {
  if (navigator.clipboard) {
    navigator.clipboard.writeText(text).then(() => {
      showToast("success", "Đã copy vào clipboard!");
    });
  } else {
    // Fallback: tạo textarea tạm, select, execCommand('copy')
    const textarea = document.createElement("textarea");
    textarea.value = text;
    document.body.appendChild(textarea);
    textarea.select();
    document.execCommand("copy");
    document.body.removeChild(textarea);
    showToast("success", "Đã copy vào clipboard!");
  }
}

// Hiển thị toast notification. Hàm cố gắng ủy quyền cho window.showToast của theme trước.
function showToast(type, message, duration = 3000) {
  // Nếu có hàm global do footer.php cung cấp, ủy quyền cho nó (định dạng có thể khác nhau trong theme)
  if (typeof window.showToast === 'function') {
    try {
      window.showToast(message, type);
      return;
    } catch (e) {
      console.warn('showToast delegation failed, falling back', e);
    }
  }

  // Fallback: tạo toast bằng Bootstrap tạm thời
  const toast = document.createElement("div");
  toast.className = `toast position-fixed top-0 end-0 m-3`;
  toast.style.zIndex = "10001";

  const bgClass = type === "success" ? "bg-success" : type === "error" ? "bg-danger" : type === "warning" ? "bg-warning" : "bg-info";

  toast.innerHTML = `
        <div class="toast-header ${bgClass} text-white">
            <strong class="me-auto">
                <i class="fas fa-${type === "success" ? "check-circle" : "info-circle"}"></i>
                Thông báo
            </strong>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast"></button>
        </div>
        <div class="toast-body">${message}</div>
    `;

  document.body.appendChild(toast);

  const bsToast = new bootstrap.Toast(toast, { delay: duration });
  bsToast.show();

  setTimeout(() => toast.remove(), duration + 500);
}

// Gửi form AJAX: serialize FormData và gửi tới action của form
// successCallback/errorCallback là callback tuỳ ý để xử lý phản hồi
function submitFormAjax(formId, successCallback, errorCallback) {
  const form = document.getElementById(formId);
  if (!form) return;

  showLoading(); // hiển thị spinner toàn trang

  const formData = new FormData(form);

  fetch(form.action, { method: form.method || "POST", body: formData })
    .then((response) => response.json())
    .then((data) => {
      hideLoading();
      if (data.success) {
        if (successCallback) successCallback(data);
      } else {
        if (errorCallback) errorCallback(data);
        showToast("error", data.message || "Có lỗi xảy ra");
      }
    })
    .catch((error) => {
      hideLoading();
      console.error("Error:", error);
      showToast("error", "Có lỗi xảy ra khi xử lý yêu cầu");
      if (errorCallback) errorCallback(error);
    });
}

// Helper khởi tạo DataTable với cấu hình mặc định (tiếng Việt)
function initDataTable(tableId, options = {}) {
  const defaultOptions = {
    language: { url: "//cdn.datatables.net/plug-ins/1.13.4/i18n/vi.json" },
    pageLength: 20,
    responsive: true,
    order: [[0, "desc"]],
  };

  return $(`#${tableId}`).DataTable({ ...defaultOptions, ...options });
}

// Debounce: trả về hàm đã bị debounce để giảm tần suất gọi hàm (thường dùng cho input events)
function debounce(func, wait) {
  let timeout;
  return function executedFunction(...args) {
    const later = () => {
      clearTimeout(timeout);
      func(...args);
    };
    clearTimeout(timeout);
    timeout = setTimeout(later, wait);
  };
}

/**
 * Client-side search utility
 * Hướng dẫn ngắn:
 *  - Thêm attribute `data-client-search-target` vào input/textarea với selector của container chứa các item
 *  - Tuỳ chọn: `data-client-search-item` để định nghĩa selector cho từng item
 *  - Tuỳ chọn: `data-client-search-mode` = 'table'|'list'
 *
 * Hàm khởi tạo sẽ tìm container hợp lệ (trong scope nếu selector global không match) và lắng nghe sự kiện input
 */
function initClientSideSearch(inputEl, options = {}) {
  if (!inputEl) return;

  const targetSelector = inputEl.dataset.clientSearchTarget || options.target;
  if (!targetSelector) return;

  const container = document.querySelector(targetSelector);
  let resolvedContainer = container;
  if (!resolvedContainer) {
    // Thử tìm container trong scope xung quanh input để tránh selector global không khớp
    const scope = inputEl.closest('form, main, .container, body');
    if (scope) resolvedContainer = scope.querySelector(targetSelector);
  }
  if (!resolvedContainer) {
    console.debug('initClientSideSearch: target container not found for selector', targetSelector, inputEl);
    return;
  }

  let itemSelector = inputEl.dataset.clientSearchItem || options.item;
  const mode = inputEl.dataset.clientSearchMode || options.mode || (container.tagName.toLowerCase() === 'tbody' ? 'table' : 'list');

  if (!itemSelector) itemSelector = mode === 'table' || container.tagName.toLowerCase() === 'tbody' ? 'tr' : '.list-group-item';

  // Snapshot ban đầu để debug
  const initialItems = Array.from(resolvedContainer.querySelectorAll(itemSelector));
  console.debug('initClientSideSearch: initializing', { input: inputEl, targetSelector, itemSelector, initialCount: initialItems.length });

  // matchText: kiểm tra text content và các attribute data-search* nếu có
  function matchText(el, q) {
    const attrs = Array.from(el.attributes || []).filter(a => a.name.startsWith('data-search'));
    let hay = el.textContent || '';
    attrs.forEach(a => { hay += ' ' + a.value; });
    return hay.toLowerCase().indexOf(q) !== -1;
  }

  // filter: thực thi lọc theo query hiện tại
  function filter() {
    const q = (inputEl.value || '').trim().toLowerCase();
    let any = false;
    const itemsLive = Array.from(resolvedContainer.querySelectorAll(itemSelector));
    itemsLive.forEach(it => {
      const show = !q || matchText(it, q);
      it.style.display = show ? '' : 'none';
      if (show) any = true;
    });

    // Nếu là table body và có hàng placeholder (no-results), toggle nó
    try {
      const placeholder = container.querySelector('td[colspan]') || container.querySelector('tr.no-results');
      if (placeholder) placeholder.style.display = any ? 'none' : '';
    } catch (e) {}
  }

  const debounced = debounce(filter, Number(inputEl.dataset.clientSearchDebounce) || 200);
  inputEl.addEventListener('input', debounced);
  inputEl.addEventListener('keydown', function (ev) {
    if (ev.key === 'Enter') {
      ev.preventDefault();
      filter();
    }
  });

  // Chạy một lần để thiết lập trạng thái ban đầu
  filter();
}

// Auto-init: tìm tất cả input/textarea có attribute data-client-search-target và khởi tạo
document.addEventListener('DOMContentLoaded', function () {
  try {
    const inputs = document.querySelectorAll('input[data-client-search-target], textarea[data-client-search-target]');
    inputs.forEach(inp => initClientSideSearch(inp));
  } catch (e) {
    console.warn('client-side search init failed', e);
  }
});

// Auto-resize textarea theo nội dung (tăng/giảm height để vừa đủ)
function autoResizeTextarea(textarea) {
  textarea.style.height = "auto";
  textarea.style.height = textarea.scrollHeight + "px";
}

// Khởi tạo auto-resize cho tất cả textarea có class .auto-resize
document.addEventListener("DOMContentLoaded", function () {
  const textareas = document.querySelectorAll("textarea.auto-resize");
  textareas.forEach((textarea) => {
    textarea.addEventListener("input", function () { autoResizeTextarea(this); });
    autoResizeTextarea(textarea);
  });
});

// Validate form trước khi submit: kiểm tra các trường required
function validateForm(formId) {
  const form = document.getElementById(formId);
  if (!form) return false;

  const inputs = form.querySelectorAll("input[required], textarea[required], select[required]");
  let valid = true;

  inputs.forEach((input) => {
    if (!input.value.trim()) {
      input.classList.add("is-invalid");
      valid = false;
    } else {
      input.classList.remove("is-invalid");
    }
  });

  if (!valid) {
    showToast("warning", "Vui lòng điền đầy đủ thông tin bắt buộc");
  }

  return valid;
}

// Khởi tạo tooltip của Bootstrap cho các phần tử có attribute data-bs-toggle="tooltip"
function initTooltips() {
  const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
  tooltipTriggerList.map(function (tooltipTriggerEl) {
    return new bootstrap.Tooltip(tooltipTriggerEl);
  });
}

// Khởi tạo khi trang load: tooltips và auto-dismiss cho alert-dismissible
document.addEventListener("DOMContentLoaded", function () {
  initTooltips();

  // Auto-dismiss alerts sau 5s để tránh UI bám lâu
  const alerts = document.querySelectorAll(".alert-dismissible");
  alerts.forEach((alert) => {
    setTimeout(() => {
      const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
      bsAlert.close();
    }, 5000);
  });
});
