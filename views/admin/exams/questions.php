<?php
/**
 * Question Management - Add/Edit/Delete Questions
 * Quản lý câu hỏi cho đề thi
 */

require_once __DIR__ . '/../../../includes/init.php';
requireLogin();
requireRole(['admin', 'teacher']);

require_once __DIR__ . '/../../../models/Exam.php';
require_once __DIR__ . '/../../../models/Question.php';
require_once __DIR__ . '/../../../models/Answer.php';
require_once __DIR__ . '/../../../models/Submission.php';

$examModel = new Exam($db);
$questionModel = new Question($db);
$answerModel = new Answer($db);

$exam_id = (int)($_GET['exam_id'] ?? 0);
$success = '';
$error = '';

// Get exam info
$exam = $examModel->findById($exam_id);
if (!$exam) {
    $_SESSION['error'] = 'Đề thi không tồn tại';
    redirect('/views/admin/exams/index.php');
}

// Check permission
$currentUser = getCurrentUser();
$isTeacher = $currentUser['role'] === 'teacher';
if ($isTeacher && !$examModel->hasTeacherPermission($exam_id, $currentUser['id'], 'can_edit')) {
    $_SESSION['error'] = 'Bạn không có quyền quản lý đề thi này';
    redirect('/views/admin/exams/index.php');
}

// Check if exam already has submissions - if so, disallow editing/deleting questions to avoid data conflicts
$submissionModel = new Submission($db);
$stmtSub = $db->prepare("SELECT COUNT(*) as c FROM submissions WHERE exam_id = :exam_id");
$stmtSub->execute([':exam_id' => $exam_id]);
$subCountRow = $stmtSub->fetch();
$hasSubmissions = ($subCountRow && ($subCountRow['c'] ?? 0) > 0);

// Handle DELETE question
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['question_id'])) {
    $question_id = (int)$_GET['question_id'];

    if ($hasSubmissions) {
        $error = 'Không thể xóa câu hỏi vì đề thi đã có bài làm. Vui lòng sao lưu/khóa đề thi trước khi chỉnh sửa.';
    } else {
        // Delete answers first
        $answerModel->deleteByQuestion($question_id);

        // Delete question
        if ($questionModel->delete($question_id)) {
            // Update question count
            $examModel->updateQuestionCount($exam_id);
            $success = 'Đã xóa câu hỏi';
        } else {
            $error = 'Không thể xóa câu hỏi';
        }
    }
}

// Handle ADD/EDIT question
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Token không hợp lệ';
    } else {
        $question_id = (int)($_POST['question_id'] ?? 0);
        $isEdit = $question_id > 0;
        
        // Handle image upload
        $question_image = null;
        if (isset($_FILES['question_image']) && $_FILES['question_image']['error'] === UPLOAD_ERR_OK) {
            $upload_result = uploadImage($_FILES['question_image'], 'questions');
            if ($upload_result['success']) {
                $question_image = $upload_result['filename'];
            } else {
                $error = $upload_result['error'];
            }
        } elseif ($isEdit && isset($_POST['existing_image'])) {
            $question_image = $_POST['existing_image'];
        }
        
        if (!$error) {
            // Normalize question_type: map 'select' to 'radio', ensure allowed enums
            $rawType = sanitize($_POST['question_type'] ?? 'radio');
            $typeMap = ['select' => 'radio'];
            $allowedTypes = ['radio','checkbox','input','essay','matching'];
            $qt = $typeMap[$rawType] ?? $rawType;
            if (!in_array($qt, $allowedTypes)) $qt = 'radio';

            $questionData = [
                'exam_id' => $exam_id,
                'question_type' => $qt,
                'question_text' => sanitize($_POST['question_text'] ?? ''),
                'question_image' => $question_image,
                'points' => (float)($_POST['points'] ?? 1.0),
                'difficulty' => sanitize($_POST['difficulty'] ?? 'medium'),
                'explanation' => sanitize($_POST['explanation'] ?? ''),
                'order_index' => (int)($_POST['order_index'] ?? 0)
            ];
            
            $new_question_id = false;
            if ($isEdit) {
                // Prevent editing if exam already has submissions
                if ($hasSubmissions) {
                    $error = 'Không thể sửa câu hỏi vì đề thi đã có bài làm. Vui lòng sao lưu/khóa đề thi trước khi chỉnh sửa.';
                } else {
                    // Update question
                    if ($questionModel->update($question_id, $questionData)) {
                    // Delete old answers
                    $answerModel->deleteByQuestion($question_id);
                    
                    // Add new answers
                        // Use normalized question type
                        $this_question_type = $qt;
                    
                    if ($this_question_type === 'radio' || $this_question_type === 'select' || $this_question_type === 'checkbox') {
                        $answers = $_POST['answers'] ?? [];
                        $correct_answers = $_POST['correct_answers'] ?? [];
                        // Normalize correct answers to an array (radio may send a single value)
                        if (!is_array($correct_answers)) {
                            if ($correct_answers === '' || $correct_answers === null) {
                                $correct_answers = [];
                            } else {
                                $correct_answers = [$correct_answers];
                            }
                        }
                        // Ensure numeric indexes for comparison
                        $correct_answers = array_map('intval', $correct_answers);
                        
                        foreach ($answers as $index => $answer_text) {
                            if (!empty(trim($answer_text))) {
                                $is_correct = in_array($index, $correct_answers) ? 1 : 0;
                                
                                // Handle answer image (preserve existing image if not replaced)
                                $answer_image = null;
                                // For select type we do not accept/upload answer images
                                if ($this_question_type !== 'select') {
                                    if (isset($_FILES['answer_images']['name'][$index]) && 
                                        $_FILES['answer_images']['error'][$index] === UPLOAD_ERR_OK) {
                                        
                                        $file = [
                                            'name' => $_FILES['answer_images']['name'][$index],
                                            'type' => $_FILES['answer_images']['type'][$index],
                                            'tmp_name' => $_FILES['answer_images']['tmp_name'][$index],
                                            'error' => $_FILES['answer_images']['error'][$index],
                                            'size' => $_FILES['answer_images']['size'][$index]
                                        ];
                                        
                                        $upload_result = uploadImage($file, 'answers');
                                        if ($upload_result['success']) {
                                            $answer_image = $upload_result['filename'];
                                        }
                                    } elseif (isset($_POST['existing_answer_images'][$index]) && !empty($_POST['existing_answer_images'][$index])) {
                                        // Preserve existing image filename when editing and no new file uploaded
                                        $answer_image = sanitize($_POST['existing_answer_images'][$index]);
                                    }
                                }
                                
                                $answerModel->create([
                                    'question_id' => $question_id,
                                    'answer_text' => $answer_text,
                                    'answer_image' => $answer_image,
                                    'is_correct' => $is_correct,
                                    'order_index' => $index
                                ]);
                            }
                        }
                    } elseif ($this_question_type === 'input') {
                        // Input type: multiple correct answers
                        $correct_inputs = $_POST['correct_inputs'] ?? [];
                        foreach ($correct_inputs as $index => $input_text) {
                            if (!empty(trim($input_text))) {
                                $answerModel->create([
                                    'question_id' => $question_id,
                                    'answer_text' => trim($input_text),
                                    'answer_image' => null,
                                    'is_correct' => 1,
                                    'order_index' => $index
                                ]);
                            }
                        }
                    } elseif ($this_question_type === 'matching') {
                        // Matching pairs: store each pair as JSON in answer_text
                        $lefts = $_POST['match_left'] ?? [];
                        $rights = $_POST['match_right'] ?? [];
                        $pairId = 0;
                        foreach ($lefts as $idx => $leftText) {
                            $leftText = trim((string)$leftText);
                            $rightText = isset($rights[$idx]) ? trim((string)$rights[$idx]) : '';
                            if ($leftText !== '' && $rightText !== '') {
                                $pairId++;
                                $payload = json_encode([
                                    'left' => $leftText,
                                    'right' => $rightText,
                                    'pair_id' => $pairId
                                ], JSON_UNESCAPED_UNICODE);
                                $answerModel->create([
                                    'question_id' => $question_id,
                                    'answer_text' => $payload,
                                    'answer_image' => null,
                                    'is_correct' => 1,
                                    'order_index' => $pairId
                                ]);
                            }
                        }
                    }
                    // Essay type doesn't need answers
                    
                    $success = 'Đã cập nhật câu hỏi';
                    } else {
                        $error = 'Không thể cập nhật câu hỏi';
                    }
                }
            } else {
                // Enforce question limit if configured
                $currentCount = $questionModel->countByExam($exam_id);

                // Use transaction + lock on exam row to enforce question_limit under concurrency
                try {
                    $db->beginTransaction();
                    // Lock exam row
                    $lockStmt = $db->prepare('SELECT id, question_limit FROM exams WHERE id = :id FOR UPDATE');
                    $lockStmt->execute([':id' => $exam_id]);
                    $lockedExam = $lockStmt->fetch();

                    $currentCount = $questionModel->countByExam($exam_id);
                    if (isset($lockedExam['question_limit']) && $lockedExam['question_limit'] !== null && $currentCount >= (int)$lockedExam['question_limit']) {
                        $error = 'Đã đạt giới hạn số câu hỏi cho đề thi (tối đa ' . (int)$lockedExam['question_limit'] . ' câu). Không thể thêm câu hỏi mới.';
                        $db->rollBack();
                    } else {
                        // Create new question and report model error if any
                        $new_question_id = $questionModel->create($questionData);
                        if (!$new_question_id) {
                            $errMsg = $questionModel->getLastError() ?: 'Lỗi khi tạo câu hỏi';
                            $error = 'Không thể tạo câu hỏi: ' . $errMsg;
                            $db->rollBack();
                        } else {
                            // commit and continue to add answers below
                            $db->commit();
                        }
                    }
                } catch (Exception $e) {
                    try { if ($db->inTransaction()) $db->rollBack(); } catch (Exception $_) {}
                    $error = 'Lỗi server: ' . $e->getMessage();
                }

                if ($new_question_id) {
                    // Add answers
                    // Use normalized question type
                    $this_question_type = $qt;
                    
                    if ($this_question_type === 'radio' || $this_question_type === 'select' || $this_question_type === 'checkbox') {
                        $answers = $_POST['answers'] ?? [];
                        $correct_answers = $_POST['correct_answers'] ?? [];
                        // Normalize correct answers to an array (radio may send a single value)
                        if (!is_array($correct_answers)) {
                            if ($correct_answers === '' || $correct_answers === null) {
                                $correct_answers = [];
                            } else {
                                $correct_answers = [$correct_answers];
                            }
                        }
                        // Ensure numeric indexes for comparison
                        $correct_answers = array_map('intval', $correct_answers);
                        
                        foreach ($answers as $index => $answer_text) {
                            if (!empty(trim($answer_text))) {
                                $is_correct = in_array($index, $correct_answers) ? 1 : 0;
                                
                                // Handle answer image (allow preserving existing images if provided)
                                $answer_image = null;
                                // For select type we do not accept/upload answer images
                                if ($this_question_type !== 'select') {
                                    if (isset($_FILES['answer_images']['name'][$index]) && 
                                        $_FILES['answer_images']['error'][$index] === UPLOAD_ERR_OK) {
                                        
                                        $file = [
                                            'name' => $_FILES['answer_images']['name'][$index],
                                            'type' => $_FILES['answer_images']['type'][$index],
                                            'tmp_name' => $_FILES['answer_images']['tmp_name'][$index],
                                            'error' => $_FILES['answer_images']['error'][$index],
                                            'size' => $_FILES['answer_images']['size'][$index]
                                        ];
                                        
                                        $upload_result = uploadImage($file, 'answers');
                                        if ($upload_result['success']) {
                                            $answer_image = $upload_result['filename'];
                                        }
                                    } elseif (isset($_POST['existing_answer_images'][$index]) && !empty($_POST['existing_answer_images'][$index])) {
                                        $answer_image = sanitize($_POST['existing_answer_images'][$index]);
                                    }
                                }
                                
                                $answerModel->create([
                                    'question_id' => $new_question_id,
                                    'answer_text' => $answer_text,
                                    'answer_image' => $answer_image,
                                    'is_correct' => $is_correct,
                                    'order_index' => $index
                                ]);
                            }
                        }
                    } elseif ($this_question_type === 'input') {
                        $correct_inputs = $_POST['correct_inputs'] ?? [];
                        foreach ($correct_inputs as $index => $input_text) {
                            if (!empty(trim($input_text))) {
                                $answerModel->create([
                                    'question_id' => $new_question_id,
                                    'answer_text' => trim($input_text),
                                    'answer_image' => null,
                                    'is_correct' => 1,
                                    'order_index' => $index
                                ]);
                            }
                        }
                    } elseif ($this_question_type === 'matching') {
                        $lefts = $_POST['match_left'] ?? [];
                        $rights = $_POST['match_right'] ?? [];
                        $pairId = 0;
                        foreach ($lefts as $idx => $leftText) {
                            $leftText = trim((string)$leftText);
                            $rightText = isset($rights[$idx]) ? trim((string)$rights[$idx]) : '';
                            if ($leftText !== '' && $rightText !== '') {
                                $pairId++;
                                $payload = json_encode([
                                    'left' => $leftText,
                                    'right' => $rightText,
                                    'pair_id' => $pairId
                                ], JSON_UNESCAPED_UNICODE);
                                $answerModel->create([
                                    'question_id' => $new_question_id,
                                    'answer_text' => $payload,
                                    'answer_image' => null,
                                    'is_correct' => 1,
                                    'order_index' => $pairId
                                ]);
                            }
                        }
                    }
                    
                    // Update question count
                    $examModel->updateQuestionCount($exam_id);
                    $success = 'Đã thêm câu hỏi mới';
                } else {
                    $error = 'Không thể tạo câu hỏi';
                }
            }
        }
    }
}

// Get all questions
$questions = $questionModel->getAllByExam($exam_id);

$title = 'Quản lý câu hỏi - ' . htmlspecialchars($exam['title']);
include __DIR__ . '/../../layouts/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <!-- Sidebar -->
    <?php include __DIR__ . '/../../_sidebar.php'; ?>
        
        <!-- Main Content -->
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">
                    <i class="fas fa-question-circle"></i> Quản lý câu hỏi
                </h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                    <?php $currentCount = count($questions); $limitReached = isset($exam['question_limit']) && $exam['question_limit'] !== null && $currentCount >= (int)$exam['question_limit']; ?>
                    <button class="btn btn-primary me-2" data-bs-toggle="modal" data-bs-target="#addQuestionModal" <?php echo $limitReached ? 'disabled' : ''; ?>>
                        <i class="fas fa-plus"></i> Thêm câu hỏi
                    </button>
                        <!-- Save exam to bank button -->
                        <button class="btn btn-secondary me-2" data-bs-toggle="modal" data-bs-target="#saveBankModal">
                            <i class="fas fa-save"></i> Lưu đề vào ngân hàng
                        </button>
                    <?php if ($limitReached) { ?>
                        <button class="btn btn-outline-secondary me-2" disabled>
                            Giới hạn đã đạt (<?php echo (int)$exam['question_limit']; ?>)
                        </button>
                    <?php } ?>
                    <a href="import_questions.php?exam_id=<?php echo $exam_id; ?>" class="btn btn-success me-2">
                        <i class="fas fa-file-import"></i> Import CSV
                    </a>
                    <a href="index.php" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Quay lại
                    </a>
                </div>
            </div>
            <!-- Alert placeholder: JS will insert transient alerts here to keep them inside main content -->
            <div id="pageAlerts" class="mb-3"></div>
            
            <!-- Exam Info -->
            <div class="card mb-4">
                <div class="card-body">
                    <h5 class="card-title"><?php echo htmlspecialchars($exam['title']); ?></h5>
                    <p class="card-text text-muted mb-2">
                        <i class="fas fa-clock"></i> <?php echo $exam['duration_minutes']; ?> phút
                        <span class="ms-3"><i class="fas fa-question-circle"></i> <?php echo count($questions); ?> câu hỏi</span>
                        <?php if (isset($exam['question_limit']) && $exam['question_limit'] !== null) { ?>
                            <span class="ms-3 text-muted">(Giới hạn: <?php echo (int)$exam['question_limit']; ?>)</span>
                        <?php } ?>
                        <span class="ms-3"><i class="fas fa-star"></i> Tổng điểm: <?php echo array_sum(array_column($questions, 'points')); ?></span>
                    </p>
                </div>
            </div>
            
            <?php if ($success) { ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php } ?>
            
            <?php if ($error) { ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php } ?>
            
            <!-- Questions List -->
            <div class="card shadow">
                <div class="card-body">
                    <?php if (empty($questions)) { ?>
                        <div class="text-center py-5">
                            <i class="fas fa-inbox fa-4x text-muted mb-3"></i>
                            <h5 class="text-muted">Chưa có câu hỏi nào</h5>
                            <p class="text-muted">Hãy thêm câu hỏi đầu tiên cho đề thi này</p>
                            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addQuestionModal">
                                <i class="fas fa-plus"></i> Thêm câu hỏi
                            </button>
                        </div>
                    <?php } else { ?>
                        <?php foreach ($questions as $index => $question) { ?>
                            <?php $answers = $answerModel->getByQuestion($question['id']); ?>
                            <div class="question-item mb-4 p-3 border rounded">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <h6>
                                            <span class="badge bg-primary me-2">Câu <?php echo $index + 1; ?></span>
                                            <span class="badge bg-<?php 
                                                echo $question['question_type'] === 'radio' ? 'info' : 
                                                     ($question['question_type'] === 'checkbox' ? 'success' : 
                                                      ($question['question_type'] === 'input' ? 'warning' : 'secondary')); 
                                            ?>">
                                                <?php echo strtoupper($question['question_type']); ?>
                                            </span>
                                            <span class="badge bg-secondary"><?php echo $question['difficulty']; ?></span>
                                            <span class="badge bg-dark"><?php echo $question['points']; ?> điểm</span>
                                        </h6>
                                    </div>
                                    <div class="btn-group btn-group-sm">
                                        <button class="btn btn-info" onclick="editQuestion(<?php echo $question['id']; ?>)">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                                     <a href="?exam_id=<?php echo $exam_id; ?>&action=delete&question_id=<?php echo $question['id']; ?>" 
                                                         class="btn btn-danger"
                                                         data-confirm="Bạn có chắc muốn xóa câu hỏi này?">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </div>
                                </div>
                                
                                <div class="question-content">
                                    <p class="mb-2"><strong><?php echo nl2br(htmlspecialchars($question['question_text'])); ?></strong></p>
                                    
                                    <?php if ($question['question_image']) { ?>
                                        <div class="mb-3">
                                            <img src="<?php echo UPLOAD_URL . '/questions/' . $question['question_image']; ?>" 
                                                 alt="Question image" class="img-thumbnail" style="max-width: 300px;">
                                        </div>
                                    <?php } ?>
                                    
                                    <?php if (!empty($answers)) { ?>
                                        <div class="answers">
                                            <?php if ($question['question_type'] === 'radio' || $question['question_type'] === 'select' || $question['question_type'] === 'checkbox') { ?>
                                                <ul class="list-unstyled">
                                                    <?php foreach ($answers as $answer) { ?>
                                                        <li class="mb-2 <?php echo $answer['is_correct'] ? 'text-success fw-bold' : ''; ?>">
                                                            <?php if ($question['question_type'] === 'radio' || $question['question_type'] === 'select') { ?>
                                                                <i class="fas fa-<?php echo $answer['is_correct'] ? 'check-circle' : 'circle'; ?>"></i>
                                                            <?php } else { ?>
                                                                <i class="fas fa-<?php echo $answer['is_correct'] ? 'check-square' : 'square'; ?>"></i>
                                                            <?php } ?>
                                                            <?php echo htmlspecialchars($answer['answer_text']); ?>
                                                            <?php if ($answer['answer_image']) { ?>
                                                                <br>
                                                                <img src="<?php echo UPLOAD_URL . '/answers/' . $answer['answer_image']; ?>" 
                                                                     alt="Answer image" class="img-thumbnail mt-1" style="max-width: 150px;">
                                                            <?php } ?>
                                                        </li>
                                                    <?php } ?>
                                                </ul>
                                            <?php } elseif ($question['question_type'] === 'input') { ?>
                                                <p class="text-success">
                                                    <strong>Đáp án đúng:</strong> 
                                                    <?php 
                                                    $correct_answers = array_column($answers, 'answer_text');
                                                    echo implode(' / ', array_map('htmlspecialchars', $correct_answers)); 
                                                    ?>
                                                </p>
                                                <?php } elseif ($question['question_type'] === 'matching') { ?>
                                                    <div class="table-responsive">
                                                        <table class="table table-sm table-bordered">
                                                            <thead>
                                                                <tr>
                                                                    <th>Cột trái</th>
                                                                    <th>Cột phải</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                <?php foreach ($answers as $answer) { ?>
                                                                    <?php $pair = json_decode($answer['answer_text'], true); ?>
                                                                    <?php if ($pair) { ?>
                                                                        <tr>
                                                                            <td><?php echo htmlspecialchars($pair['left']); ?></td>
                                                                            <td><?php echo htmlspecialchars($pair['right']); ?></td>
                                                                        </tr>
                                                                    <?php } ?>
                                                                <?php } ?>
                                                            </tbody>
                                                        </table>
                                                    </div>
                                            <?php } ?>
                                        </div>
                                    <?php } ?>
                                    
                                    <?php if ($question['explanation']) { ?>
                                        <div class="alert alert-info mt-2">
                                            <strong>Giải thích:</strong> <?php echo nl2br(htmlspecialchars($question['explanation'])); ?>
                                        </div>
                                    <?php } ?>
                                </div>
                            </div>
                        <?php } ?>
                    <?php } ?>
                </div>
            </div>
        </main>
    </div>
</div>

<!-- Add/Edit Question Modal -->
<div class="modal fade" id="addQuestionModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" enctype="multipart/form-data" id="questionForm">
                <?php echo csrfField(); ?>
                <input type="hidden" name="question_id" id="question_id" value="">
                
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Thêm câu hỏi mới</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Loại câu hỏi <span class="text-danger">*</span></label>
                        <select name="question_type" id="question_type" class="form-select" required onchange="toggleAnswerInputs()">
                            <option value="radio">Radio (Chọn 1 đáp án)</option>
                            <option value="select">Select (Dropdown - Chọn 1)</option>
                            <option value="checkbox">Checkbox (Chọn nhiều đáp án)</option>
                            <option value="matching">Matching (Nối cặp)</option>
                            <option value="input">Input (Điền câu trả lời)</option>
                            <option value="essay">Essay (Tự luận)</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Câu hỏi <span class="text-danger">*</span></label>
                        <textarea name="question_text" id="question_text" class="form-control" rows="3" required></textarea>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Hình ảnh câu hỏi</label>
                        <input type="file" name="question_image" id="question_image" class="form-control" accept="image/*">
                        <input type="hidden" name="existing_image" id="existing_image" value="">
                        <div id="current_image_preview" class="mt-2"></div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-4">
                            <label class="form-label">Điểm số</label>
                            <input type="number" name="points" id="points" class="form-control" value="1" step="0.25" min="0" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Độ khó</label>
                            <select name="difficulty" id="difficulty" class="form-select">
                                <option value="easy">Dễ</option>
                                <option value="medium" selected>Trung bình</option>
                                <option value="hard">Khó</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Thứ tự</label>
                            <input type="number" name="order_index" id="order_index" class="form-control" value="0" min="0">
                        </div>
                    </div>
                    
                    <!-- Radio/Checkbox Answers -->
                    <div id="answers_section" class="mt-3">
                        <label class="form-label">Đáp án</label>
                        <div id="answers_container">
                            <div class="answer-item mb-2 p-2 border rounded">
                                <div class="row align-items-center">
                                    <div class="col-md-1">
                                        <input type="checkbox" name="correct_answers[]" value="0" class="form-check-input">
                                    </div>
                                    <div class="col-md-7">
                                        <input type="text" name="answers[]" class="form-control" placeholder="Nhập đáp án...">
                                    </div>
                                    <div class="col-md-4">
                                        <input type="file" name="answer_images[]" class="form-control form-control-sm" accept="image/*">
                                        <input type="hidden" name="existing_answer_images[]" value="">
                                    </div>
                                </div>
                            </div>

                                    <!-- Save Exam To Bank Modal (moved out of nested modal to avoid backdrop issues) -->
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="addAnswerField()">
                            <i class="fas fa-plus"></i> Thêm đáp án
                        </button>
                    </div>
                    
                    <!-- Input Answers -->
                    <div id="input_answers_section" class="mt-3" style="display: none;">
                        <label class="form-label">Đáp án đúng (có thể có nhiều)</label>
                        <div id="input_answers_container">
                            <div class="mb-2">
                                <input type="text" name="correct_inputs[]" class="form-control" placeholder="Nhập đáp án đúng...">
                            </div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="addInputAnswerField()">
                            <i class="fas fa-plus"></i> Thêm đáp án
                        </button>
                    </div>
                    
                        <!-- Matching Pairs -->
                        <div id="matching_section" class="mt-3" style="display: none;">
                            <label class="form-label">Các cặp nối</label>
                            <div id="matching_container">
                                <div class="matching-pair mb-2 p-2 border rounded">
                                    <div class="row align-items-center">
                                        <div class="col-md-5">
                                            <input type="text" name="match_left[]" class="form-control" placeholder="Cột trái (câu hỏi)...">
                                        </div>
                                        <div class="col-md-1 text-center">
                                            <i class="fas fa-arrows-alt-h"></i>
                                        </div>
                                        <div class="col-md-5">
                                            <input type="text" name="match_right[]" class="form-control" placeholder="Cột phải (đáp án)...">
                                        </div>
                                        <div class="col-md-1">
                                            <button type="button" class="btn btn-sm btn-danger" onclick="removePair(this)">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary" onclick="addMatchingPair()">
                                <i class="fas fa-plus"></i> Thêm cặp
                            </button>
                        </div>
                    
                    <div class="mb-3 mt-3">
                        <label class="form-label">Giải thích (tùy chọn)</label>
                        <textarea name="explanation" id="explanation" class="form-control" rows="2"></textarea>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Lưu câu hỏi
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Toggle answer inputs based on question type
function toggleAnswerInputs() {
    const type = document.getElementById('question_type').value;
    const answersSection = document.getElementById('answers_section');
    const inputAnswersSection = document.getElementById('input_answers_section');
    const matchingSection = document.getElementById('matching_section');

    // Helper to show/hide file inputs inside an answer-item
    function setFileInputsForItem(item, allow) {
        // Find the file input (if present) and its wrapper column
        const fileInput = item.querySelector('input[type="file"]');
        const existingHidden = item.querySelector('input[name="existing_answer_images[]"]');
        if (fileInput) {
            // try to hide the closest column wrapper (col-*) if available
            const colWrap = fileInput.closest('[class*="col-md-"]');
            if (colWrap) colWrap.style.display = allow ? '' : 'none';
            fileInput.disabled = !allow;
            if (!allow) fileInput.value = '';
        }
        if (existingHidden) existingHidden.disabled = !allow;
    }

    if (type === 'radio' || type === 'select' || type === 'checkbox') {
        answersSection.style.display = 'block';
        inputAnswersSection.style.display = 'none';
        matchingSection.style.display = 'none';

        // Change input type based on question type
        const items = Array.from(document.querySelectorAll('#answers_container .answer-item'));
        const isSingle = (type === 'radio' || type === 'select');

        items.forEach((item, index) => {
            const selectorCol = item.querySelector('.col-md-1');
            if (!selectorCol) return;
            // Replace or create the selector input
            const old = selectorCol.querySelector('input');
            const newInput = document.createElement('input');
            newInput.className = 'form-check-input';
            newInput.type = isSingle ? 'radio' : 'checkbox';
            newInput.name = isSingle ? 'correct_answers' : 'correct_answers[]';
            newInput.value = index;
            if (old && old.checked) newInput.checked = true;
            if (old) old.remove();
            selectorCol.prepend(newInput);

            // File inputs allowed only for radio/checkbox (not select)
            setFileInputsForItem(item, type !== 'select');
        });
    } else if (type === 'input') {
        answersSection.style.display = 'none';
        inputAnswersSection.style.display = 'block';
        matchingSection.style.display = 'none';
    } else if (type === 'matching') {
        answersSection.style.display = 'none';
        inputAnswersSection.style.display = 'none';
        matchingSection.style.display = 'block';
    } else {
        answersSection.style.display = 'none';
        inputAnswersSection.style.display = 'none';
        matchingSection.style.display = 'none';
    }
}

// Add answer field
let answerIndex = 1;
function addAnswerField() {
    const type = document.getElementById('question_type').value;
    const container = document.getElementById('answers_container');
    const inputType = type === 'radio' || type === 'select' ? 'radio' : 'checkbox';
    const inputName = type === 'radio' || type === 'select' ? 'correct_answers' : 'correct_answers[]';
    
    const div = document.createElement('div');
    div.className = 'answer-item mb-2 p-2 border rounded';
    div.innerHTML = `
        <div class="row align-items-center">
            <div class="col-md-1">
                <input type="${inputType}" name="${inputName}" value="${answerIndex}" class="form-check-input">
            </div>
            <div class="col-md-7">
                <input type="text" name="answers[]" class="form-control" placeholder="Nhập đáp án...">
            </div>
            <div class="col-md-3">
                <input type="file" name="answer_images[]" class="form-control form-control-sm" accept="image/*">
                <input type="hidden" name="existing_answer_images[]" value="">
            </div>
            <div class="col-md-1">
                <button type="button" class="btn btn-sm btn-danger" onclick="this.closest('.answer-item').remove()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>
    `;
    container.appendChild(div);
    answerIndex++;
    // Ensure the newly added row respects current question type (hide file input for select)
    toggleAnswerInputs();
}

// Add input answer field
function addInputAnswerField() {
    const container = document.getElementById('input_answers_container');
    const div = document.createElement('div');
    div.className = 'mb-2 input-group';
    div.innerHTML = `
        <input type="text" name="correct_inputs[]" class="form-control" placeholder="Nhập đáp án đúng...">
        <button type="button" class="btn btn-danger" onclick="this.closest('.input-group').remove()">
            <i class="fas fa-times"></i>
        </button>
    `;
    container.appendChild(div);
}

// Add matching pair
function addMatchingPair() {
    const container = document.getElementById('matching_container');
    const wrapper = document.createElement('div');
    wrapper.className = 'matching-pair mb-2 p-2 border rounded';
    wrapper.innerHTML = `
        <div class="row align-items-center">
            <div class="col-md-5">
                <input type="text" name="match_left[]" class="form-control" placeholder="Cột trái (câu hỏi)...">
            </div>
            <div class="col-md-1 text-center">
                <i class="fas fa-arrows-alt-h"></i>
            </div>
            <div class="col-md-5">
                <input type="text" name="match_right[]" class="form-control" placeholder="Cột phải (đáp án)...">
            </div>
            <div class="col-md-1">
                <button type="button" class="btn btn-sm btn-danger" onclick="removePair(this)">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>
    `;
    container.appendChild(wrapper);
}

function removePair(btn) {
    const item = btn.closest('.matching-pair');
    if (item) item.remove();
}

// Edit question
function editQuestion(questionId) {
    fetch('get_question.php?question_id=' + encodeURIComponent(questionId), {credentials: 'same-origin'})
        .then(resp => resp.json())
            .then(data => {
            if (!data.success) {
                if (typeof showToast === 'function') showToast('Không thể tải dữ liệu câu hỏi', 'error');
                else console.error('Không thể tải dữ liệu câu hỏi');
                return;
            }

            const q = data.question;
            const answers = data.answers || [];

            // Set basic fields
            document.getElementById('question_id').value = q.id;
            document.getElementById('modalTitle').textContent = 'Sửa câu hỏi';
            document.getElementById('question_type').value = q.question_type;
            document.getElementById('question_text').value = q.question_text;
            document.getElementById('points').value = q.points;
            document.getElementById('difficulty').value = q.difficulty;
            document.getElementById('order_index').value = q.order_index || 0;
            document.getElementById('explanation').value = q.explanation || '';

            // Question image
            document.getElementById('existing_image').value = q.question_image || '';
            const preview = document.getElementById('current_image_preview');
            preview.innerHTML = '';
            if (q.question_image) {
                const img = document.createElement('img');
                img.src = q.question_image_url;
                img.className = 'img-thumbnail';
                img.style.maxWidth = '200px';
                preview.appendChild(img);
            }

            // Build answers UI
            const container = document.getElementById('answers_container');
            container.innerHTML = '';
            answerIndex = 0;

            const type = q.question_type;
            answers.forEach((a, idx) => {
                const div = document.createElement('div');
                div.className = 'answer-item mb-2 p-2 border rounded';
                const inputType = (type === 'radio' || type === 'select') ? 'radio' : 'checkbox';
                const inputName = (inputType === 'radio') ? 'correct_answers' : 'correct_answers[]';

                let checkedAttr = a.is_correct ? 'checked' : '';

                div.innerHTML = `
                    <div class="row align-items-center">
                        <div class="col-md-1">
                            <input type="${inputType}" name="${inputName}" value="${idx}" class="form-check-input" ${checkedAttr}>
                        </div>
                        <div class="col-md-7">
                            <input type="text" name="answers[]" class="form-control" value="${escapeHtml(a.answer_text)}">
                        </div>
                        <div class="col-md-3">
                            <input type="file" name="answer_images[]" class="form-control form-control-sm" accept="image/*">
                            <input type="hidden" name="existing_answer_images[]" value="${a.answer_image ? escapeHtml(a.answer_image) : ''}">
                            ${a.answer_image_url ? '<div class="mt-1"><img src="' + a.answer_image_url + '" style="max-width:100px" class="img-thumbnail"></div>' : ''}
                        </div>
                        <div class="col-md-1">
                            <button type="button" class="btn btn-sm btn-danger" onclick="this.closest('.answer-item').remove()">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>
                `;
                container.appendChild(div);
                answerIndex = idx + 1;
            });

            // Set question type and toggle inputs
            document.getElementById('question_type').value = q.question_type;
            toggleAnswerInputs();

            // Show modal
            const modalEl = document.getElementById('addQuestionModal');
            const bsModal = new bootstrap.Modal(modalEl);
            bsModal.show();
        })
        .catch(err => {
            console.error(err);
            if (typeof showToast === 'function') showToast('Lỗi khi tải câu hỏi', 'error');
            else console.error('Lỗi khi tải câu hỏi');
        });
}

// Simple HTML escape for values inserted into inputs
function escapeHtml(str) {
    if (!str) return '';
    return String(str).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#39;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

// Initialize
document.addEventListener('DOMContentLoaded', function() {
    // Set default to radio when page loads
    document.getElementById('question_type').value = 'radio';
    toggleAnswerInputs();
    
    // Reset form when modal is closed
    document.getElementById('addQuestionModal').addEventListener('hidden.bs.modal', function () {
        // Reset the whole form and dynamic answer fields to the default state
        const form = document.getElementById('questionForm');
        form.reset();
        document.getElementById('question_id').value = '';
        document.getElementById('modalTitle').textContent = 'Thêm câu hỏi mới';
        document.getElementById('current_image_preview').innerHTML = '';

        // Reset answers container to single default answer item
        const container = document.getElementById('answers_container');
        container.innerHTML = `
            <div class="answer-item mb-2 p-2 border rounded">
                <div class="row align-items-center">
                    <div class="col-md-1">
                        <input type="radio" name="correct_answers" value="0" class="form-check-input">
                    </div>
                    <div class="col-md-7">
                        <input type="text" name="answers[]" class="form-control" placeholder="Nhập đáp án...">
                    </div>
                    <div class="col-md-3">
                        <input type="file" name="answer_images[]" class="form-control form-control-sm" accept="image/*">
                        <input type="hidden" name="existing_answer_images[]" value="">
                    </div>
                    <div class="col-md-1">
                        <button type="button" class="btn btn-sm btn-danger" onclick="this.closest('.answer-item').remove()">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
            </div>`;

        // Reset counters and default type
        answerIndex = 1;
        document.getElementById('question_type').value = 'radio';
        toggleAnswerInputs();
    });
    
    // When modal is shown, make sure first input type is correct
    document.getElementById('addQuestionModal').addEventListener('shown.bs.modal', function () {
        toggleAnswerInputs();
    });
    
    // Handle Save Exam -> Bank form via AJAX
    const saveForm = document.getElementById('saveBankForm');
    if (saveForm) {
        saveForm.addEventListener('submit', function (e) {
            e.preventDefault();

            // Prevent duplicate alerts
            document.querySelectorAll('.save-bank-alert').forEach(function(n){ n.remove(); });

            const submitBtn = saveForm.querySelector('button[type="submit"]');
            if (submitBtn) submitBtn.disabled = true;

            const formData = new FormData(saveForm);
            // Use relative path (no leading slash) so the request resolves under the app subpath
            fetch('../../../controllers/save_exam_to_bank.php', {
                method: 'POST',
                credentials: 'same-origin',
                body: formData
            }).then(r => r.json()).then(resp => {
                // Re-enable submit
                if (submitBtn) submitBtn.disabled = false;

                // single alert element with marker class to avoid duplicates
                const alert = document.createElement('div');
                alert.className = (resp && resp.success) ? 'alert alert-success alert-dismissible fade show save-bank-alert' : 'alert alert-danger alert-dismissible fade show save-bank-alert';
                alert.innerHTML = (resp && resp.success ? '<i class="fas fa-check-circle"></i> ' : '<i class="fas fa-exclamation-circle"></i> ') + (resp && resp.message ? resp.message : (resp && resp.success ? 'Đã lưu ngân hàng' : 'Lỗi khi lưu ngân hàng')) + '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';

                // close modal on success
                if (resp && resp.success) {
                    const modalEl = document.getElementById('saveBankModal');
                    const bsModal = bootstrap.Modal.getInstance(modalEl);
                    if (bsModal) bsModal.hide();
                }

                const alertsTarget = document.getElementById('pageAlerts') || document.querySelector('.container-fluid');
                alertsTarget.prepend(alert);
            }).catch(err => {
                console.error(err);
                if (submitBtn) submitBtn.disabled = false;
                const alert = document.createElement('div');
                alert.className = 'alert alert-danger alert-dismissible fade show save-bank-alert';
                alert.innerHTML = '<i class="fas fa-exclamation-circle"></i> Lỗi mạng khi lưu ngân hàng<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';
                const alertsTarget = document.getElementById('pageAlerts') || document.querySelector('.container-fluid');
                alertsTarget.prepend(alert);
            });
        });
    }
});
</script>

<style>
.question-item {
    transition: all 0.3s;
}
.question-item:hover {
    box-shadow: 0 0 10px rgba(0,0,0,0.1);
}
.answer-item {
    background: #f8f9fa;
}
</style>

<?php include __DIR__ . '/../../layouts/footer.php'; ?>

<!-- Save Exam To Bank Modal (top-level) -->
<div class="modal fade" id="saveBankModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="saveBankForm">
                <?php echo csrfField(); ?>
                <input type="hidden" name="exam_id" value="<?php echo (int)$exam_id; ?>">
                <div class="modal-header">
                    <h5 class="modal-title">Lưu đề vào Ngân hàng câu hỏi</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Tên ngân hàng <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Môn học</label>
                        <input type="text" name="subject" class="form-control">
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="is_public" id="bankIsPublic" value="1">
                        <label class="form-check-label" for="bankIsPublic">Công khai (public)</label>
                    </div>
                    <div class="form-text">Chú ý: chỉ lưu nội dung câu hỏi và đáp án hiện có. Quyền truy cập sẽ tuân theo role/owner.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-primary">Lưu vào ngân hàng</button>
                </div>
            </form>
        </div>
    </div>
</div>
