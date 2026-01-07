<?php
/**
 * Import Questions from CSV
 * Nhập câu hỏi từ file CSV
 */

require_once __DIR__ . '/../../../includes/init.php';
requireLogin();
requireRole(['admin', 'teacher']);

require_once __DIR__ . '/../../../models/Exam.php';
require_once __DIR__ . '/../../../models/Question.php';
require_once __DIR__ . '/../../../models/Answer.php';

$examModel = new Exam($db);
$questionModel = new Question($db);
$answerModel = new Answer($db);

$currentUser = getCurrentUser();
$isTeacher = $currentUser['role'] === 'teacher';
$userId = $currentUser['id'];

$exam_id = isset($_GET['exam_id']) ? (int)$_GET['exam_id'] : 0;

// Get exam info
$exam = $examModel->findById($exam_id);
if (!$exam) {
    setFlash('error', 'Đề thi không tồn tại');
    redirect('/views/admin/exams/index.php');
}

// Check permission
if ($isTeacher && !$examModel->hasTeacherPermission($exam_id, $userId, 'can_edit')) {
    setFlash('error', 'Bạn không có quyền chỉnh sửa đề thi này');
    redirect('/views/admin/exams/index.php');
}

$success = '';
$error = '';
$importResults = [];

// Handle CSV upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['csv_file'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Token không hợp lệ';
    } else {
        $file = $_FILES['csv_file'];
        
        // Validate file
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $error = 'Lỗi upload file';
        } elseif ($file['size'] > 5 * 1024 * 1024) { // 5MB
            $error = 'File quá lớn (tối đa 5MB)';
        } else {
            $fileExt = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if ($fileExt !== 'csv') {
                $error = 'Chỉ chấp nhận file CSV';
            } else {
                // Read CSV file
                $handle = fopen($file['tmp_name'], 'r');
                if ($handle === false) {
                    $error = 'Không thể đọc file';
                } else {
                    // Skip header row
                    $header = fgetcsv($handle, 0, ',');
                    
                    $successCount = 0;
                    $errorCount = 0;
                    $rowNumber = 1; // Start from row 2 (after header)
                    
                    // Use transaction + lock on exam row to enforce question_limit during import
                    $remaining = null;
                    try {
                        $db->beginTransaction();
                        $lockStmt = $db->prepare('SELECT id, question_limit FROM exams WHERE id = :id FOR UPDATE');
                        $lockStmt->execute([':id' => $exam_id]);
                        $lockedExam = $lockStmt->fetch();
                        $currentCount = $questionModel->countByExam($exam_id);
                        if (isset($lockedExam['question_limit']) && $lockedExam['question_limit'] !== null) {
                            $remaining = (int)$lockedExam['question_limit'] - (int)$currentCount;
                        }
                    } catch (Exception $e) {
                        if ($db->inTransaction()) $db->rollBack();
                        $error = 'Lỗi server khi chuẩn bị import: ' . $e->getMessage();
                        if ($handle) fclose($handle);
                    }

                    while (($data = fgetcsv($handle, 0, ',')) !== false) {
                        // If a question limit is set and no remaining slots, stop importing
                        if ($remaining !== null && $remaining <= 0) {
                            $importResults[] = "Đã đạt giới hạn số câu hỏi cho đề thi (tối đa " . (int)$exam['question_limit'] . "). Các dòng còn lại sẽ không được import.";
                            break;
                        }
                        $rowNumber++;
                        
                        // Skip empty rows
                        if (empty(array_filter($data))) {
                            continue;
                        }
                        
                        try {
                            // Parse CSV row
                            // Format: question_type, question_text, points, difficulty, answer1, answer2, answer3, answer4, correct_answers, explanation
                            $questionType = trim($data[0] ?? '');
                            $questionText = trim($data[1] ?? '');
                            $points = floatval($data[2] ?? 1);
                            $difficulty = trim($data[3] ?? 'medium');
                            $answer1 = trim($data[4] ?? '');
                            $answer2 = trim($data[5] ?? '');
                            $answer3 = trim($data[6] ?? '');
                            $answer4 = trim($data[7] ?? '');
                            $correctAnswers = trim($data[8] ?? ''); // "1" hoặc "1,3" cho checkbox
                            $explanation = trim($data[9] ?? '');
                            
                            // Validate required fields
                            if (empty($questionType) || empty($questionText)) {
                                $importResults[] = "Dòng $rowNumber: Thiếu loại câu hỏi hoặc nội dung câu hỏi";
                                $errorCount++;
                                continue;
                            }
                            
                            // Validate question type
                            $validTypes = ['radio', 'checkbox', 'input', 'matching', 'essay'];
                            if (!in_array($questionType, $validTypes)) {
                                $importResults[] = "Dòng $rowNumber: Loại câu hỏi không hợp lệ ($questionType)";
                                $errorCount++;
                                continue;
                            }
                            
                            // Create question
                            // If remaining is set, decrement per successful creation
                            $questionId = $questionModel->create([
                                'exam_id' => $exam_id,
                                'question_text' => $questionText,
                                'question_type' => $questionType,
                                'question_image' => null,
                                'points' => $points,
                                'difficulty' => $difficulty,
                                'order_index' => 0,
                                'explanation' => $explanation
                            ]);
                            
                            if (!$questionId) {
                                $importResults[] = "Dòng $rowNumber: Không thể tạo câu hỏi";
                                $errorCount++;
                                continue;
                            }
                            
                            // Create answers based on question type
                            if ($questionType === 'radio' || $questionType === 'checkbox') {
                                $answers = array_filter([$answer1, $answer2, $answer3, $answer4]);
                                $correctIndexes = explode(',', $correctAnswers);
                                $correctIndexes = array_map('trim', $correctIndexes);
                                
                                foreach ($answers as $index => $answerText) {
                                    $isCorrect = in_array((string)($index + 1), $correctIndexes) ? 1 : 0;
                                    $answerModel->create([
                                        'question_id' => $questionId,
                                        'answer_text' => $answerText,
                                        'answer_image' => null,
                                        'is_correct' => $isCorrect,
                                        'order_index' => $index
                                    ]);
                                }
                            } elseif ($questionType === 'input') {
                                // For input type, correct answers are in answer1, answer2, etc
                                $answers = array_filter([$answer1, $answer2, $answer3, $answer4]);
                                foreach ($answers as $index => $answerText) {
                                    $answerModel->create([
                                        'question_id' => $questionId,
                                        'answer_text' => $answerText,
                                        'answer_image' => null,
                                        'is_correct' => 1,
                                        'order_index' => $index
                                    ]);
                                }
                            } elseif ($questionType === 'matching') {
                                // For matching: answer1=left1|right1, answer2=left2|right2, etc
                                $pairs = array_filter([$answer1, $answer2, $answer3, $answer4]);
                                $pairId = 0;
                                foreach ($pairs as $pairText) {
                                    $parts = explode('|', $pairText);
                                    if (count($parts) === 2) {
                                        $pairId++;
                                        $payload = json_encode([
                                            'left' => trim($parts[0]),
                                            'right' => trim($parts[1]),
                                            'pair_id' => $pairId
                                        ], JSON_UNESCAPED_UNICODE);
                                        
                                        $answerModel->create([
                                            'question_id' => $questionId,
                                            'answer_text' => $payload,
                                            'answer_image' => null,
                                            'is_correct' => 1,
                                            'order_index' => $pairId
                                        ]);
                                    }
                                }
                            }
                            // Essay doesn't need answers
                            
                            $importResults[] = "Dòng $rowNumber: ✓ Thêm thành công";
                            $successCount++;
                            if ($remaining !== null) {
                                $remaining--;
                                $currentCount++;
                            }
                            
                        } catch (Exception $e) {
                            $importResults[] = "Dòng $rowNumber: Lỗi - " . $e->getMessage();
                            $errorCount++;
                        }
                    }
                    
                    fclose($handle);

                    // Commit transaction (we kept lock across import)
                    try {
                        if ($db->inTransaction()) $db->commit();
                    } catch (Exception $e) {
                        if ($db->inTransaction()) $db->rollBack();
                        $error = 'Lỗi khi commit import: ' . $e->getMessage();
                    }

                    // Update question count
                    $examModel->updateQuestionCount($exam_id);

                    if ($successCount > 0) {
                        $success = "Đã import thành công $successCount câu hỏi" . ($errorCount > 0 ? " ($errorCount lỗi)" : "");
                    } else {
                        $error = "Không import được câu hỏi nào ($errorCount lỗi)";
                    }
                }
            }
        }
    }
}

$title = 'Import câu hỏi - ' . htmlspecialchars($exam['title']);
include __DIR__ . '/../../layouts/header.php';
?>

<div class="container-fluid">
    <div class="row">
    <?php include __DIR__ . '/../../_sidebar.php'; ?>
        
        <main class="col-md-10 ms-sm-auto px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">
                    <i class="fas fa-file-import"></i> Import câu hỏi từ CSV
                </h1>
                <div class="btn-toolbar">
                    <a href="questions.php?exam_id=<?php echo $exam_id; ?>" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Quay lại
                    </a>
                </div>
            </div>
            
            <!-- Exam Info -->
            <div class="card mb-4">
                <div class="card-body">
                    <h5><?php echo htmlspecialchars($exam['title']); ?></h5>
                    <?php $currentCount = $questionModel->countByExam($exam_id); ?>
                    <p class="text-muted mb-0">
                        <i class="fas fa-clock"></i> <?php echo $exam['duration_minutes']; ?> phút |
                        <i class="fas fa-question-circle"></i> <?php echo $currentCount; ?> câu hiện tại
                        <?php if (isset($exam['question_limit']) && $exam['question_limit'] !== null) { ?>
                            <span class="ms-3">(Giới hạn: <?php echo (int)$exam['question_limit']; ?>)</span>
                        <?php } ?>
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
            
            <?php if (!empty($importResults)) { ?>
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-list"></i> Kết quả import</h5>
                    </div>
                    <div class="card-body">
                        <div style="max-height: 300px; overflow-y: auto;">
                            <?php foreach ($importResults as $result) { ?>
                                <div class="<?php echo strpos($result, '✓') !== false ? 'text-success' : 'text-danger'; ?>">
                                    <?php echo htmlspecialchars($result); ?>
                                </div>
                            <?php } ?>
                        </div>
                    </div>
                </div>
            <?php } ?>
            
            <div class="row">
                <div class="col-md-8">
                    <!-- Upload Form -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="fas fa-upload"></i> Upload file CSV</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST" enctype="multipart/form-data">
                                <?php echo csrfField(); ?>
                                
                                <div class="mb-3">
                                    <label class="form-label">Chọn file CSV <span class="text-danger">*</span></label>
                                    <input type="file" name="csv_file" class="form-control" accept=".csv" required>
                                    <div class="form-text">
                                        File CSV, tối đa 5MB. Mã hóa: UTF-8
                                    </div>
                                </div>
                                
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-file-import"></i> Import câu hỏi
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-4">
                    <!-- Download Template -->
                    <div class="card mb-4 border-info">
                        <div class="card-header bg-info text-white">
                            <h5 class="mb-0"><i class="fas fa-download"></i> File mẫu</h5>
                        </div>
                        <div class="card-body">
                            <p>Download file CSV mẫu để tham khảo định dạng:</p>
                            <a href="download_template.php" class="btn btn-info w-100" target="_blank">
                                <i class="fas fa-file-csv"></i> Download Template CSV
                            </a>
                        </div>
                    </div>
                    
                    <!-- Help -->
                    <div class="card border-warning">
                        <div class="card-header bg-warning">
                            <h5 class="mb-0"><i class="fas fa-info-circle"></i> Hướng dẫn</h5>
                        </div>
                        <div class="card-body">
                            <h6>Format CSV:</h6>
                            <ul class="small">
                                <li><strong>Cột 1:</strong> Loại câu hỏi (radio, checkbox, input, matching, essay)</li>
                                <li><strong>Cột 2:</strong> Nội dung câu hỏi</li>
                                <li><strong>Cột 3:</strong> Điểm số (VD: 1, 2.5)</li>
                                <li><strong>Cột 4:</strong> Độ khó (easy, medium, hard)</li>
                                <li><strong>Cột 5-8:</strong> Đáp án 1-4</li>
                                <li><strong>Cột 9:</strong> Đáp án đúng (VD: 1 hoặc 1,3)</li>
                                <li><strong>Cột 10:</strong> Giải thích</li>
                            </ul>
                            
                            <h6 class="mt-3">Ví dụ:</h6>
                            <small>
                                <code>radio,Thủ đô Việt Nam?,1,easy,Hà Nội,TP.HCM,Đà Nẵng,Huế,1,Hà Nội là thủ đô</code>
                            </small>
                            
                            <h6 class="mt-3">Lưu ý:</h6>
                            <ul class="small mb-0">
                                <li>File phải mã hóa UTF-8</li>
                                <li>Dòng đầu là tiêu đề (sẽ bỏ qua)</li>
                                <li>Matching: dùng | để phân tách (VD: Paris|France)</li>
                                <li>Essay không cần đáp án</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<?php include __DIR__ . '/../../layouts/footer.php'; ?>
