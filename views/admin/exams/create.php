<?php
/**
 * Create/Edit Exam - Admin & Teacher
 */

require_once __DIR__ . '/../../../includes/init.php';
requireRole(['admin', 'teacher']);

require_once __DIR__ . '/../../../models/Exam.php';
$examModel = new Exam($db);
require_once __DIR__ . '/../../../models/Question.php';
require_once __DIR__ . '/../../../models/Answer.php';
require_once __DIR__ . '/../../../models/QuestionBank.php';
$questionModel = new Question($db);
$answerModel = new Answer($db);
$bankModel = new QuestionBank($db);
$exam = null;
$isEdit = isset($_GET['id']);
$isTeacher = $_SESSION['role'] === 'teacher';
$userId = $_SESSION['user_id'];

// Load available banks for this user (include public banks)
$banks = $bankModel->getBanksForUser($userId);

if ($isEdit) {
    $exam = $examModel->findById($_GET['id']);
    if (!$exam) {
        setFlash('error', 'Không tìm thấy đề thi');
        redirect('/views/admin/exams/index.php');
    }
    
    // Check permission for teacher
    if ($isTeacher && !$examModel->hasTeacherPermission($exam['id'], $userId, 'can_edit')) {
        setFlash('error', 'Bạn không có quyền chỉnh sửa đề thi này');
        redirect('/views/admin/exams/index.php');
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'])) {
        setFlash('error', 'Token không hợp lệ');
    } else {
        $data = [
            'title' => sanitize($_POST['title']),
            'description' => sanitize($_POST['description']),
            'duration_minutes' => (int)$_POST['duration_minutes'],
            'start_time' => $_POST['start_time'],
            'end_time' => $_POST['end_time'],
            'pass_score' => (float)$_POST['pass_score'],
            'shuffle_questions' => isset($_POST['shuffle_questions']) ? 1 : 0,
            'shuffle_answers' => isset($_POST['shuffle_answers']) ? 1 : 0,
            'show_results' => isset($_POST['show_results']) ? 1 : 0,
            'allow_review' => isset($_POST['allow_review']) ? 1 : 0,
            'max_attempts' => (int)$_POST['max_attempts'],
                    'question_limit' => isset($_POST['question_limit']) && $_POST['question_limit'] !== '' ? (int)$_POST['question_limit'] : null,
            'require_fullscreen' => isset($_POST['require_fullscreen']) ? 1 : 0,
            'enable_camera' => isset($_POST['enable_camera']) ? 1 : 0,
            'max_violations' => (int)$_POST['max_violations'],
            'status' => $_POST['status']
        ];
        
        if ($isEdit) {
            if ($examModel->update($exam['id'], $data)) {
                setFlash('success', 'Cập nhật đề thi thành công');
                redirect('/views/admin/exams/index.php');
            } else {
                setFlash('error', 'Không thể cập nhật đề thi');
            }
        } else {
            $data['created_by'] = $_SESSION['user_id'];
            $examId = $examModel->create($data);
                if ($examId) {
                // If requested, generate questions from selected question bank
                if (!empty($_POST['generate_from_bank']) && !empty($_POST['bank_id'])) {
                    $bankId = (int)$_POST['bank_id'];
                    $easyCount = max(0, (int)($_POST['easy_count'] ?? 0));
                    $mediumCount = max(0, (int)($_POST['medium_count'] ?? 0));
                    $hardCount = max(0, (int)($_POST['hard_count'] ?? 0));

                    // Use transaction + lock exam row to enforce question_limit
                    try {
                        $db->beginTransaction();
                        $lockStmt = $db->prepare('SELECT id, question_limit FROM exams WHERE id = :id FOR UPDATE');
                        $lockStmt->execute([':id' => $examId]);
                        $lockedExam = $lockStmt->fetch();

                        $currentCount = $questionModel->countByExam($examId);
                        $remaining = null;
                        if (isset($lockedExam['question_limit']) && $lockedExam['question_limit'] !== null) {
                            $remaining = (int)$lockedExam['question_limit'] - (int)$currentCount;
                            if ($remaining < 0) $remaining = 0;
                        }

                        $toTake = ['easy' => $easyCount, 'medium' => $mediumCount, 'hard' => $hardCount];

                        foreach ($toTake as $diff => $need) {
                            if ($need <= 0) continue;
                            if ($remaining !== null && $remaining <= 0) break;
                            $take = $need;
                            if ($remaining !== null) $take = min($take, $remaining);

                            $items = $bankModel->getRandomItemsByDifficulty($bankId, $diff, $take);
                            foreach ($items as $item) {
                                // create question from bank item
                                $qData = [
                                    'exam_id' => $examId,
                                    'question_type' => $item['question_type'],
                                    'question_text' => $item['question_text'],
                                    'question_image' => $item['question_image'] ?? null,
                                    'points' => $item['points'] ?? 1.0,
                                    'difficulty' => $item['difficulty'] ?? 'medium',
                                    'explanation' => $item['explanation'] ?? null,
                                    'order_index' => $item['order_index'] ?? 0
                                ];
                                $newQid = $questionModel->create($qData);
                                if ($newQid && !empty($item['answers'])) {
                                    foreach ($item['answers'] as $ans) {
                                        $answerModel->create([
                                            'question_id' => $newQid,
                                            'answer_text' => $ans['answer_text'] ?? '',
                                            'answer_image' => $ans['answer_image'] ?? null,
                                            'is_correct' => !empty($ans['is_correct']) ? 1 : 0,
                                            'order_index' => $ans['order_index'] ?? 0
                                        ]);
                                    }
                                }
                                if ($remaining !== null) $remaining--;
                            }
                        }

                        // Commit generation
                        if ($db->inTransaction()) $db->commit();

                        // Update question count
                        $examModel->updateQuestionCount($examId);
                    } catch (Exception $e) {
                        if ($db->inTransaction()) $db->rollBack();
                        setFlash('error', 'Lỗi khi sinh câu hỏi từ ngân hàng: ' . $e->getMessage());
                    }
                }

                setFlash('success', 'Tạo đề thi thành công');
                redirect('/views/admin/exams/questions.php?exam_id=' . $examId);
            } else {
                setFlash('error', 'Không thể tạo đề thi');
            }
        }
    }
}

$title = $isEdit ? 'Sửa đề thi' : 'Tạo đề thi mới';
include __DIR__ . '/../../layouts/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <?php include __DIR__ . '/../_sidebar.php'; ?>
        
        <main class="col-md-10 ms-sm-auto px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">
                    <i class="fas fa-<?php echo $isEdit ? 'edit' : 'plus'; ?>"></i> 
                    <?php echo $title; ?>
                </h1>
                <a href="index.php" class="btn btn-outline-secondary">
                    <i class="fas fa-arrow-left"></i> Quay lại
                </a>
            </div>
            
            <div class="card shadow">
                <div class="card-body">
                    <form method="POST" action="">
                        <?php echo csrfField(); ?>
                        
                        <div class="row">
                            <div class="col-md-8">
                                <h5 class="mb-3">Thông tin cơ bản</h5>
                                
                                <div class="mb-3">
                                    <label for="title" class="form-label">Tiêu đề đề thi <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="title" name="title" 
                                           value="<?php echo $exam ? htmlspecialchars($exam['title']) : ''; ?>" required>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="description" class="form-label">Mô tả</label>
                                    <textarea class="form-control" id="description" name="description" rows="3"><?php echo $exam ? htmlspecialchars($exam['description']) : ''; ?></textarea>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-4 mb-3">
                                        <label for="duration_minutes" class="form-label">Thời gian (phút) <span class="text-danger">*</span></label>
                                        <input type="number" class="form-control" id="duration_minutes" name="duration_minutes" 
                                               value="<?php echo $exam ? $exam['duration_minutes'] : 60; ?>" required min="1">
                                    </div>
                                    
                                    <div class="col-md-4 mb-3">
                                        <label for="pass_score" class="form-label">Điểm đạt (%)</label>
                                        <input type="number" class="form-control" id="pass_score" name="pass_score" 
                                               value="<?php echo $exam ? $exam['pass_score'] : 50; ?>" min="0" max="100" step="0.01">
                                    </div>
                                    
                                    <div class="col-md-4 mb-3">
                                        <label for="max_attempts" class="form-label">Số lần thi tối đa</label>
                                        <input type="number" class="form-control" id="max_attempts" name="max_attempts" 
                                               value="<?php echo $exam ? $exam['max_attempts'] : 1; ?>" min="1">
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-4 mb-3">
                                        <label for="question_limit" class="form-label">Giới hạn số câu hỏi (rỗng = không giới hạn)</label>
                                        <input type="number" class="form-control" id="question_limit" name="question_limit"
                                               value="<?php echo isset($exam['question_limit']) && $exam['question_limit'] !== null ? (int)$exam['question_limit'] : ''; ?>" min="1" placeholder="Ví dụ: 50">
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="start_time" class="form-label">Thời gian bắt đầu <span class="text-danger">*</span></label>
                                        <input type="datetime-local" class="form-control" id="start_time" name="start_time" 
                                               value="<?php echo $exam ? date('Y-m-d\TH:i', strtotime($exam['start_time'])) : ''; ?>" required>
                                    </div>
                                    
                                    <div class="col-md-6 mb-3">
                                        <label for="end_time" class="form-label">Thời gian kết thúc <span class="text-danger">*</span></label>
                                        <input type="datetime-local" class="form-control" id="end_time" name="end_time" 
                                               value="<?php echo $exam ? date('Y-m-d\TH:i', strtotime($exam['end_time'])) : ''; ?>" required>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="status" class="form-label">Trạng thái</label>
                                    <select class="form-select" id="status" name="status">
                                        <option value="draft" <?php echo (!$exam || $exam['status'] == 'draft') ? 'selected' : ''; ?>>Nháp</option>
                                        <option value="published" <?php echo ($exam && $exam['status'] == 'published') ? 'selected' : ''; ?>>Công bố</option>
                                        <option value="archived" <?php echo ($exam && $exam['status'] == 'archived') ? 'selected' : ''; ?>>Lưu trữ</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="col-md-4">
                                <h5 class="mb-3">Cài đặt</h5>
                                
                                <div class="card bg-light mb-3">
                                    <div class="card-body">
                                        <h6 class="card-title">Câu hỏi & Đáp án</h6>
                                        
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="shuffle_questions" name="shuffle_questions" 
                                                   <?php echo (!$exam || $exam['shuffle_questions']) ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="shuffle_questions">
                                                Xáo trộn câu hỏi
                                            </label>
                                        </div>
                                        
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="shuffle_answers" name="shuffle_answers" 
                                                   <?php echo (!$exam || $exam['shuffle_answers']) ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="shuffle_answers">
                                                Xáo trộn đáp án
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="card bg-light mb-3">
                                    <div class="card-body">
                                        <h6 class="card-title">Hiển thị kết quả</h6>
                                        
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="show_results" name="show_results" 
                                                   <?php echo (!$exam || $exam['show_results']) ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="show_results">
                                                Hiển thị điểm ngay
                                            </label>
                                        </div>
                                        
                                        <div class="form-check">
                          <input class="form-check-input" type="checkbox" id="allow_review" name="allow_review" 
                              <?php echo ($exam && $exam['allow_review']) ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="allow_review">
                                                Cho phép xem lại bài
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="card bg-light mb-3">
                                    <div class="card-body">
                                        <h6 class="card-title">Bảo mật</h6>
                                        
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="require_fullscreen" name="require_fullscreen" 
                                                   <?php echo (!$exam || $exam['require_fullscreen']) ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="require_fullscreen">
                                                Bắt buộc fullscreen
                                            </label>
                                        </div>
                                        
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="enable_camera" name="enable_camera" 
                                                   <?php echo ($exam && $exam['enable_camera']) ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="enable_camera">
                                                Bật camera giám sát
                                            </label>
                                        </div>
                                        
                                        <div class="mt-2">
                                            <label for="max_violations" class="form-label small">Số lần vi phạm tối đa</label>
                                            <input type="number" class="form-control form-control-sm" id="max_violations" name="max_violations" 
                                                   value="<?php echo $exam ? $exam['max_violations'] : 3; ?>" min="1" max="10">
                                        </div>
                                    </div>
                                </div>

                                <!-- Generate from Question Bank -->
                                <div class="card bg-light mb-3">
                                    <div class="card-body">
                                        <h6 class="card-title">Tạo tự động từ ngân hàng câu hỏi</h6>
                                        <div class="mb-2">
                                            <label class="form-label small">Chọn ngân hàng</label>
                                            <select name="bank_id" class="form-select">
                                                <option value="">-- Không chọn --</option>
                                                <?php foreach ($banks as $b) { ?>
                                                    <option value="<?php echo $b['id']; ?>"><?php echo htmlspecialchars($b['name']); ?><?php echo $b['is_public'] ? ' (Công khai)' : ''; ?></option>
                                                <?php } ?>
                                            </select>
                                        </div>
                                        <div class="row">
                                            <div class="col-4">
                                                <label class="form-label small">Dễ</label>
                                                <input type="number" name="easy_count" class="form-control form-control-sm" value="0" min="0">
                                            </div>
                                            <div class="col-4">
                                                <label class="form-label small">Trung bình</label>
                                                <input type="number" name="medium_count" class="form-control form-control-sm" value="0" min="0">
                                            </div>
                                            <div class="col-4">
                                                <label class="form-label small">Khó</label>
                                                <input type="number" name="hard_count" class="form-control form-control-sm" value="0" min="0">
                                            </div>
                                        </div>
                                        <div class="form-check mt-2">
                                            <input class="form-check-input" type="checkbox" id="generate_from_bank" name="generate_from_bank" value="1">
                                            <label class="form-check-label small" for="generate_from_bank">Tự động thêm câu hỏi sau khi tạo đề (dựa trên số ở trên)</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <hr>
                        
                        <div class="d-flex justify-content-between">
                            <a href="index.php" class="btn btn-secondary">
                                <i class="fas fa-times"></i> Hủy
                            </a>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> <?php echo $isEdit ? 'Cập nhật' : 'Tạo đề thi'; ?>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </main>
    </div>
</div>

<?php include __DIR__ . '/../../layouts/footer.php'; ?>
