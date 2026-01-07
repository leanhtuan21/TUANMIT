## Các lớp & hàm của dự án (tổng hợp theo nhóm)

Tài liệu này liệt kê các lớp chính và các hàm trợ giúp trong dự án, nhóm theo các khu vực logic (models, includes/helpers, controllers, client JS, tools). Mục tiêu là cung cấp một tham khảo ngắn gọn, dễ tra cứu cho người bảo trì.
---


## Models

Các lớp model nằm trong thư mục `models/`, dùng PDO để truy vấn DB. Các phương thức trả về mảng kết hợp (associative array) cho các hàng dữ liệu và boolean hoặc id cho các thao tác ghi.

- `Submission` (models/Submission.php)
  - Mục đích: Quản lý vòng đời bài làm (tạo, lưu tạm, nộp), autosave đáp án, chấm điểm, thống kê và đếm vi phạm.
  - Phương thức chính:
    - create($data): int|false — tạo submission ở trạng thái in_progress; sẽ tái sử dụng submission đang tồn tại hoặc vừa được tạo để tránh trùng.
    - update($id, $data): bool — cập nhật các trường cho phép (score, status, violations_count, ...). Ghi log nếu cập nhật thất bại.
    - submit($submissionId, $autoSubmit = false): bool — hoàn tất nộp bài, tính điểm và cập nhật bản ghi.
    - calculateScore($submissionId): array — tổng hợp điểm đạt được và tổng điểm, trả về điểm % làm tròn và tổng điểm.
    - gradeSubmission($submissionId): bool — tự động chấm các loại câu hỏi hỗ trợ (radio/select, checkbox, input, matching với partial credit). Loại essay cần chấm thủ công.
    - findById($id): array|null — lấy submission kèm thông tin đề thi và thông tin người làm.
    - findInProgress($userId, $examId): array|null — tìm submission đang in_progress nếu có.
    - getUserAnswers($submissionId): array — danh sách đáp án kèm metadata câu hỏi.
    - saveAnswer($submissionId, $questionId, $answerData): bool — upsert vào `user_answers` (lưu `answer_ids` JSON hoặc `answer_text`).
    - incrementViolations($submissionId): bool — tăng `violations_count` và đánh dấu `is_suspicious`.
    - getStatistics(), getByExam(), getByUser(): các helper báo cáo.
  - Ghi chú: logic chấm có fallback để xử lý dữ liệu cũ (ví dụ `answer_text` chứa id hoặc CSV). Các lỗi quan trọng được ghi vào thư mục `logs/`.

- `Question` (models/Question.php)
  - Mục đích: CRUD câu hỏi và helper để lấy câu hỏi kèm đáp án.
  - Phương thức chính:
    - create(), update(), delete(), findById()
    - getByExamId($examId, $shuffle = false, $userId = null): array — có hỗ trợ shuffle seed theo user để giữ tính nhất quán.
    - getWithAnswers(), getAllWithAnswers(): trả về câu hỏi kèm đáp án (bỏ qua input/essay khi phù hợp).
    - duplicate($questionId, $newExamId = null): sao chép câu hỏi và đáp án.
    - getTotalPoints(), countByExam().

- `Exam` (models/Exam.php)
  - Mục đích: Quản lý đề thi (tạo/sửa/xóa), enroll, phân quyền giáo viên và các helper liên quan.
  - Phương thức chính:
    - create(), update(), delete() — chức năng xóa có thể tạo backup JSON và di chuyển file ảnh vào `uploads/backups/` nếu bật.
    - findById(), getAll(), count()
    - getAvailableForStudent($userId): kiểm tra trạng thái, thời gian, quyền thi, số lần thi; trả về có thể 'start' hoặc 'continue' và submission_id nếu đang in_progress.
    - canUserTakeExam($examId, $userId): trả về chi tiết lý do nếu không thể thi hoặc kết quả có thể tiếp tục.
    - enrollUser(), getEnrolledUsers()
    - assignTeacher(), removeTeacher(), getAssignedTeachers(), hasTeacherPermission(), updateTeacherPermissions()

- `Answer` (models/Answer.php)
  - Mục đích: CRUD đáp án và helper để kiểm tra đáp án đúng.
  - Phương thức chính:
    - create(), update(), delete()
    - getByQuestionId($questionId, $shuffle = false, $userId = null)
    - getCorrectAnswers($questionId)
    - isCorrect($answerId)
    - deleteByQuestionId() (và alias)

- `User` (models/User.php)
  - Mục đích: CRUD người dùng, xác thực và helper liên quan.
  - Phương thức chính:
    - create($data), findByCredentials($username), findById($id), update($id,$data), delete($id)
    - getAll(), getUsersByRole(), count()
    - usernameExists(), emailExists(), verifyPassword(), updateLastLogin()

---


## Includes / Helpers

- `includes/init.php`
  - Mục đích: Khởi tạo ứng dụng (load cấu hình, kết nối DB, bắt đầu session, tạo CSRF token, thiết lập header bảo mật).
  - Một số helper nhỏ có trong file:
    - verifyCsrfToken($token)
    - csrfField()

- `includes/functions.php` (thư viện helper chính)
  - Mục đích: Các hàm tiện ích dùng chung trong views và controllers.
  - Một số hàm đáng chú ý:
    - sanitize($data): trim + htmlspecialchars
    - redirect($url)
    - isLoggedIn(), getCurrentUser(), hasRole(), requireLogin(), requireRole()
    - setFlash(), getFlash()
    - formatDateTime($datetime, $format)
    - getTimeDifferenceInMinutes($start,$end)
    - generateRandomString($length)
    - uploadImage($file, $folder = 'questions'): hàm upload với logging chi tiết và cơ chế fallback; trả về mảng có success, filename, url.
    - deleteFile($path)
    - shuffleWithSeed(&$array, $seed)
    - logActivity($message, $data)
    - getClientIP(), isExamActive($start, $end)
    - paginate($total_items, $current_page, $items_per_page)

Ghi chú: `uploadImage` có logging chi tiết và fallback copy+unlink, được dùng khi xử lý upload ảnh câu hỏi/đáp án.

---


## Controllers (API / endpoint)

- `controllers/auto_save.php`
  - Mục đích: Nhận POST từ autosave (yêu cầu đăng nhập), kiểm tra submission thuộc user, duyệt các key POST và lưu đáp án bằng Submission->saveAnswer(). Hỗ trợ pattern `question_<id>` và `question_<id>_match`.
  - Trả về JSON: { success, message, saved_count, timestamp }

- `controllers/monitor_log.php`
  - Mục đích: Nhận JSON POST log sự kiện từ client anti-cheat và lưu vào bảng `monitoring_logs`. Kiểm tra `submission_id` và `event_type`.

- `controllers/update_violations.php`
  - Mục đích: Tăng số vi phạm cho submission trên server (gọi Submission->incrementViolations). API đơn giản nhận { submission_id }.

---


## Client-side JS (assets/js)

- `assets/js/common.js`
  - Mục đích: Các hàm tiện ích giao diện dùng chung cho trang admin và trang học sinh.
  - Các hàm nổi bật:
    - confirmDelete(message)
    - showLoading() / hideLoading()
    - formatNumber(num), previewImage(input, previewId), validateFileSize()
    - togglePasswordVisibility, copyToClipboard, showToast(type,message)
    - submitFormAjax(formId, successCallback, errorCallback)
    - initDataTable(tableId, options)
    - debounce(func, wait), auto-resize textarea
    - validateForm(formId), initTooltips(), và các initializer khi DOMContentLoaded

- `assets/js/anti-cheat.js`
  - Mục đích: Module chống gian lận chạy phía client trong lúc làm bài. Chứa ba lớp chính:
    - AntiCheat(submissionId, maxViolations, options)
      - Phương thức: init(), preventContextMenu(), requestCamera(), stopCamera(), preventCopyPaste(), preventKeyboardShortcuts(), detectTabSwitch(), detectFullscreenExit(), detectDevTools(), enableFullscreen(), addViolation(message), showViolationBanner(), showWarning(), logEvent(eventType,eventData), sendViolation(), autoSubmit()
      - Ghi chú hành vi: mỗi sự kiện gian lận được tính ngay với dedupe ngắn (MIN_DEDUPE_MS=300ms), gửi cập nhật vi phạm đến `controllers/update_violations.php`, ghi log tới `controllers/monitor_log.php`, và tự động nộp bài khi vượt ngưỡng.
    - AutoSave(formId, interval)
      - Phương thức: init(), save(), showSaveNotification(), stop() — gửi FormData đến `controllers/auto_save.php` theo khoảng thời gian định trước.
    - ExamTimer(duration, onExpire)
      - Phương thức: init(), updateDisplay(), showWarning(), expire(), stop() — cập nhật phần tử `#exam-timer` và có thể tự nộp khi hết giờ.

Ghi chú: AntiCheat tích hợp với modal UI (nếu có), hiển thị banner/toast, và ưu tiên dùng fetch + JSON endpoints.

---


## Tools

Các script tiện ích phát triển nằm trong thư mục `tools/` (kiểm tra BOM, chuyển đổi cú pháp thay thế, test upload, v.v.). Một số script đã được lưu bản sao vào `tools/_archived/` khi bảo trì; kiểm tra thư mục để biết trạng thái hiện tại. Những script này không chạy trong đường dẫn production.

---


## Hợp đồng nhanh & các trường hợp biên (tổng quan)

- Submission.create
  - Đầu vào: ['user_id','exam_id','ip_address','user_agent','session_id']
  - Kết quả: trả về submission_id nếu thành công, false nếu thất bại
  - Lưu ý lỗi: Nếu có submission in_progress hoặc vừa được tạo gần đây, phương thức sẽ trả lại id đó để tránh tạo trùng; các ngoại lệ DB được ghi vào `logs/`.

- Submission.saveAnswer
  - Đầu vào: submission_id, question_id, answerData (có thể là `answer_ids` JSON string HOẶC `answer_text` string)
  - Hành vi: upsert vào `user_answers`; chuẩn hóa phía client nên gửi `answer_ids` JSON cho radio/checkbox/select để đảm bảo chấm đúng.

- Quy tắc chấm điểm với dữ liệu cũ
  - Cơ chế chấm có cố gắng xử lý các định dạng cũ (ví dụ `answer_text` lưu id đã chọn hoặc CSV), nhưng lưu canonical là `answer_ids` (JSON). Khi import backup cũ, nên đảm bảo chuyển đổi sang `answer_ids` để tránh chấm sai.

---


## Các bước tiếp theo & khuyến nghị

1. Chạy kiểm thử tích hợp để tái tạo các submission đã gặp lỗi (ví dụ submission_id=40). Kiểm tra autosave, submit cuối cùng và luồng chấm với dữ liệu hỗn hợp (cũ + mới).
2. Cân nhắc migration DB nhỏ: thêm chỉ số unique có điều kiện cho (user_id, exam_id) khi status='in_progress' hoặc dùng cơ chế lock/transaction để giảm race-condition.
3. Trích logic phân tích định dạng đáp án cũ vào helper chung (ví dụ `AnswerParser::normalizeAnswer()`), dùng lại trong grader và khi import/restore để tránh sai lệch.

Bạn muốn tôi:
- viết script kiểm thử nhỏ tạo exam và mô phỏng autosave + submit, rồi chạy và báo kết quả; hoặc
- thêm test đơn vị tối giản cho logic chấm (dùng SQLite hoặc mock DB) để xác nhận radio/checkbox với `answer_ids` được chấm đúng và dữ liệu cũ được xử lý.

---


Tệp tham chiếu (nhanh):
- models/: Submission.php, Question.php, Exam.php, Answer.php, User.php
- includes/: init.php, functions.php
- controllers/: auto_save.php, monitor_log.php, update_violations.php
- assets/js/: common.js, anti-cheat.js
- tools/: (các tiện ích phát triển — kiểm tra `tools/` và `_archived/`)
