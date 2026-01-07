<?php
/**
 * View Submission Details
 * Xem chi tiết bài làm của học sinh
 */

require_once __DIR__ . '/../../../includes/init.php';
requireLogin();
requireRole(['admin', 'teacher']);

require_once __DIR__ . '/../../../models/Submission.php';
require_once __DIR__ . '/../../../models/Exam.php';
require_once __DIR__ . '/../../../models/Question.php';
require_once __DIR__ . '/../../../models/User.php';

$submissionModel = new Submission($db);
$examModel = new Exam($db);
$questionModel = new Question($db);
$userModel = new User($db);

$submission_id = (int)($_GET['id'] ?? 0);

// Get submission
if (!empty($_SESSION['error'])) {
    $error = $_SESSION['error'];
    unset($_SESSION['error']);
} else {
    $error = null;
}
$submission = $submissionModel->findById($submission_id);
if (!$submission) {
    $error = 'Bài làm không tồn tại';
    // ensure variables used in template are defined
    $exam = null;
    $user = null;
    $user_answers = [];
    $questions = [];
    $violations = [];
} else {
    // Get exam
    $exam = $examModel->findById($submission['exam_id']);
    // Calculate total points
    $stmtPoints = $db->prepare("SELECT SUM(points) as total FROM questions WHERE exam_id = ?");
    $stmtPoints->execute([$exam['id']]);
    $exam['total_points'] = $stmtPoints->fetchColumn() ?: 0;

    // Get user
    $user = $userModel->findById($submission['user_id']);

    // Check permission: allow teachers who are the creator OR assigned with can_view_stats
    $currentUser = getCurrentUser();
    if ($currentUser['role'] === 'teacher') {
        $canView = false;
        try {
            if ($examModel->hasTeacherPermission($exam['id'], $currentUser['id'], 'can_view_stats')) {
                $canView = true;
            }
        } catch (Exception $e) {
            $canView = false;
        }
        if (!$canView) {
            $error = 'Bạn không có quyền xem bài làm này';
        }
    }

    // Whether current user is admin (admins can see sensitive personal fields)
    $isAdmin = hasRole('admin');

    if (!$error) {
        // Get user answers
        $sql = "SELECT ua.*, q.question_text, q.question_type, q.points, q.question_image
            FROM user_answers ua
            JOIN questions q ON ua.question_id = q.id
            WHERE ua.submission_id = :submission_id
            ORDER BY q.order_index ASC";
        $stmt = $db->prepare($sql);
        $stmt->execute([':submission_id' => $submission_id]);
        $user_answers = $stmt->fetchAll();

        // Get all questions with correct answers
        $questions = $questionModel->getAllWithAnswers($submission['exam_id']);

        // Calculate score if not graded
        if (($submission['score'] === null || $submission['score'] === '') && ($submission['status'] ?? '') === 'completed') {
            $submissionModel->gradeSubmission($submission_id);
            $submission = $submissionModel->findById($submission_id);
        }

        // Get violations
        $sql = "SELECT * FROM monitoring_logs WHERE submission_id = :submission_id ORDER BY timestamp DESC";
        $stmt = $db->prepare($sql);
        $stmt->execute([':submission_id' => $submission_id]);
        $violations = $stmt->fetchAll();
    } else {
        $user_answers = [];
        $questions = [];
        $violations = [];
    }
}

$title = 'Chi tiết bài làm - ' . htmlspecialchars($user['full_name'] ?? '');
include __DIR__ . '/../../layouts/header.php';
?>

<div class="container-fluid">
    <?php if (!empty($error)) { ?>
    <div class="alert alert-danger mt-4 mb-4 text-center">
        <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($error); ?>
    </div>
    <?php exit; } ?>
    <div class="row">
    <?php include __DIR__ . '/../../_sidebar.php'; ?>
        
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">
                    <i class="fas fa-file-alt"></i> Chi tiết bài làm
                </h1>
                <div class="btn-toolbar">
                    <a href="index.php?exam_id=<?php echo $exam['id']; ?>" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Quay lại
                    </a>
                </div>
            </div>
            
            <!-- Submission Info -->
            <div class="row mb-4">
                <div class="col-md-8">
                    <div class="card">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0">Thông tin bài thi</h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <p><strong>Học sinh:</strong> <?php echo htmlspecialchars($user['full_name']); ?></p>
                                    <p><strong>Email:</strong> <?php echo $isAdmin ? htmlspecialchars($user['email']) : htmlspecialchars(mask_email($user['email'])); ?></p>
                                    <p><strong>Đề thi:</strong> <?php echo htmlspecialchars($exam['title']); ?></p>
                                </div>
                                <div class="col-md-6">
                                    <p><strong>Bắt đầu:</strong> <?php echo isset($submission['started_at']) && $submission['started_at'] ? date('d/m/Y H:i:s', strtotime($submission['started_at'])) : 'N/A'; ?></p>
                                    <p><strong>Nộp bài:</strong> 
                                        <?php $submittedAt = $submission['submitted_at'] ?? null; echo $submittedAt ? date('d/m/Y H:i:s', strtotime($submittedAt)) : 'Chưa nộp'; ?>
                                    </p>
                                    <p><strong>Thời gian làm:</strong> 
                                        <?php 
                                        $startedAt = $submission['started_at'] ?? null;
                                        if ($submittedAt && $startedAt) {
                                            $duration = strtotime($submittedAt) - strtotime($startedAt);
                                            echo floor($duration / 60) . ' phút ' . ($duration % 60) . ' giây';
                                        } else {
                                            echo 'N/A';
                                        }
                                        ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-4">
                    <div class="card border-<?php echo (($submission['score'] ?? 0) >= ($exam['pass_score'] ?? 0)) ? 'success' : 'danger'; ?>">
                        <div class="card-header bg-<?php echo (($submission['score'] ?? 0) >= ($exam['pass_score'] ?? 0)) ? 'success' : 'danger'; ?> text-white">
                            <h5 class="mb-0">Kết quả</h5>
                        </div>
                        <div class="card-body text-center">
                            <h1 class="display-4 mb-0">
                                <?php echo isset($submission['score']) && $submission['score'] !== null && $submission['score'] !== '' ? number_format($submission['score'], 2) . '%' : 'N/A'; ?>
                            </h1>
                            <?php
                                // Tính tổng điểm thực tế đã đạt từ user_answers (không cần thay đổi schema)
                                $stmtEarned = $db->prepare("SELECT IFNULL(SUM(points_earned),0) as points_earned FROM user_answers WHERE submission_id = ?");
                                $stmtEarned->execute([$submission_id]);
                                $pointsEarned = (float) ($stmtEarned->fetchColumn() ?: 0);
                            ?>
                            <p class="text-muted"><?php echo number_format($pointsEarned, 2); ?> / <?php echo $exam['total_points']; ?> điểm</p>
                            <p class="mb-0">
                                <span class="badge bg-<?php echo $submission['score'] >= $exam['pass_score'] ? 'success' : 'danger'; ?> fs-6">
                                    <?php echo (($submission['score'] ?? 0) >= ($exam['pass_score'] ?? 0)) ? 'ĐẠT' : 'KHÔNG ĐẠT'; ?>
                                </span>
                            </p>
                            <hr>
                            <p class="mb-0"><strong>Vi phạm:</strong> 
                                <span class="badge bg-<?php echo count($violations) > 0 ? 'danger' : 'success'; ?>">
                                    <?php echo count($violations); ?>
                                </span>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Questions and Answers -->
            <div class="card shadow">
                <div class="card-header">
                    <h5 class="mb-0">Chi tiết câu trả lời</h5>
                </div>
                <div class="card-body">
                    <?php foreach ($questions as $index => $question) { ?>
                        <?php
                        // Find user's answer
                        $user_answer = null;
                        foreach ($user_answers as $ua) {
                            if ($ua['question_id'] == $question['id']) {
                                $user_answer = $ua;
                                break;
                            }
                        }
                        
                        $is_correct = $user_answer ? $user_answer['is_correct'] : 0;
                        ?>
                        
                        <div class="question-review mb-4 p-3 border rounded <?php echo $is_correct ? 'border-success bg-light-success' : 'border-danger bg-light-danger'; ?>">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <h6>
                                    <span class="badge bg-primary">Câu <?php echo $index + 1; ?></span>
                                    <span class="badge bg-secondary"><?php echo $question['points']; ?> điểm</span>
                                    <?php if ($is_correct) { ?>
                                        <span class="badge bg-success"><i class="fas fa-check"></i> Đúng</span>
                                    <?php } else { ?>
                                        <span class="badge bg-danger"><i class="fas fa-times"></i> Sai</span>
                                    <?php } ?>
                                </h6>
                                <span class="badge bg-info"><?php echo strtoupper($question['question_type']); ?></span>
                            </div>
                            
                            <p class="fw-bold"><?php echo nl2br(htmlspecialchars($question['question_text'])); ?></p>
                            
                            <?php if ($question['question_image']) { ?>
                                <img src="<?php echo UPLOAD_URL . '/questions/' . $question['question_image']; ?>" 
                                     class="img-thumbnail mb-2" style="max-width: 300px;">
                            <?php } ?>
                            
                            <?php if ($question['question_type'] === 'radio' || $question['question_type'] === 'checkbox') { ?>
                                <div class="answers">
                                            <?php foreach ($question['answers'] as $answer) { ?>
                                        <?php
                                        $user_selected = false;
                                                // Normalize user's stored answer value. The DB historically
                                                // used different fields: answer_value, answer_ids, answer_text.
                                                $rawVal = null;
                                                if ($user_answer) {
                                                    if (isset($user_answer['answer_value'])) $rawVal = $user_answer['answer_value'];
                                                    elseif (isset($user_answer['answer_ids'])) $rawVal = $user_answer['answer_ids'];
                                                    elseif (isset($user_answer['answer_text'])) $rawVal = $user_answer['answer_text'];
                                                }

                                                // Determine selected ids for checkbox, or scalar for radio
                                                $selected_ids = [];
                                                if ($rawVal !== null && $rawVal !== '') {
                                                    if (is_array($rawVal)) {
                                                        $selected_ids = array_map('intval', $rawVal);
                                                    } else {
                                                        $maybe = json_decode($rawVal, true);
                                                        if (is_array($maybe)) {
                                                            $selected_ids = array_map('intval', $maybe);
                                                        } else {
                                                            // comma-separated list?
                                                            if (strpos((string)$rawVal, ',') !== false) {
                                                                $parts = array_map('trim', explode(',', (string)$rawVal));
                                                                $selected_ids = array_map('intval', $parts);
                                                            } elseif (ctype_digit((string)$rawVal)) {
                                                                $selected_ids = [(int)$rawVal];
                                                            }
                                                        }
                                                    }
                                                }

                                                if ($user_answer && $question['question_type'] === 'checkbox') {
                                                    $user_selected = in_array($answer['id'], $selected_ids ?? []);
                                                } elseif ($user_answer && $question['question_type'] === 'radio') {
                                                    if (is_array($selected_ids) && count($selected_ids) === 1) {
                                                        $user_selected = ((int)$selected_ids[0] === (int)$answer['id']);
                                                    } else {
                                                        // fallback to scalar compare
                                                        $user_selected = isset($rawVal) && ((string)$rawVal === (string)$answer['id']);
                                                    }
                                                }
                                        ?>
                                        <div class="form-check mb-2 p-2 <?php echo $answer['is_correct'] ? 'bg-success-subtle' : ''; ?> <?php echo $user_selected && !$answer['is_correct'] ? 'bg-danger-subtle' : ''; ?>">
                                            <?php if ($question['question_type'] === 'radio') { ?>
                                                <input type="radio" class="form-check-input" disabled <?php echo $user_selected ? 'checked' : ''; ?>>
                                            <?php } else { ?>
                                                <input type="checkbox" class="form-check-input" disabled <?php echo $user_selected ? 'checked' : ''; ?>>
                                            <?php } ?>
                                            <label class="form-check-label">
                                                <?php echo htmlspecialchars($answer['answer_text']); ?>
                                                <?php if ($answer['is_correct']) { ?>
                                                    <i class="fas fa-check-circle text-success ms-2" title="Đáp án đúng"></i>
                                                <?php } ?>
                                            </label>
                                        </div>
                                    <?php } ?>
                                </div>
                            <?php } elseif ($question['question_type'] === 'input') { ?>
                                <div class="mt-2">
                                    <p><strong>Câu trả lời của học sinh:</strong> 
                                        <?php
                                        $displayAnswer = 'Không trả lời';
                                        if ($user_answer) {
                                            if (!empty($user_answer['answer_value'])) $displayAnswer = $user_answer['answer_value'];
                                            elseif (!empty($user_answer['answer_text'])) $displayAnswer = $user_answer['answer_text'];
                                            elseif (!empty($user_answer['answer_ids'])) $displayAnswer = is_array($user_answer['answer_ids']) ? implode(', ', $user_answer['answer_ids']) : $user_answer['answer_ids'];
                                        }
                                        ?>
                                        <span class="badge bg-secondary"><?php echo htmlspecialchars($displayAnswer); ?></span>
                                    </p>
                                    <p><strong>Đáp án đúng:</strong> 
                                        <?php
                                        $correct_answers = array_column($question['answers'], 'answer_text');
                                        foreach ($correct_answers as $ca) {
                                            echo '<span class="badge bg-success me-1">' . htmlspecialchars($ca) . '</span>';
                                        }
                                        ?>
                                    </p>
                                </div>
                            <?php } elseif ($question['question_type'] === 'essay') { ?>
                                <div class="mt-2">
                                    <p><strong>Câu trả lời:</strong></p>
                                    <div class="p-3 bg-light border rounded">
                                        <?php
                                        $essayText = 'Không trả lời';
                                        if ($user_answer) {
                                            if (!empty($user_answer['answer_value'])) $essayText = $user_answer['answer_value'];
                                            elseif (!empty($user_answer['answer_text'])) $essayText = $user_answer['answer_text'];
                                        }
                                        echo nl2br(htmlspecialchars($essayText));
                                        ?>
                                    </div>
                                    <p class="mt-2"><small class="text-muted">Câu tự luận cần chấm thủ công</small></p>
                                </div>
                            <?php } ?>
                            
                            <?php if ($question['explanation']) { ?>
                                <div class="alert alert-info mt-2 mb-0">
                                    <strong>Giải thích:</strong> <?php echo nl2br(htmlspecialchars($question['explanation'])); ?>
                                </div>
                            <?php } ?>
                        </div>
                    <?php } ?>
                </div>
            </div>
            
            <!-- Violations -->
                            <?php if (!empty($violations)) { ?>
            <div class="card shadow mt-4">
                <div class="card-header bg-danger text-white">
                    <h5 class="mb-0"><i class="fas fa-exclamation-triangle"></i> Vi phạm phát hiện (<?php echo count($violations); ?>)</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Thời gian</th>
                                    <th>Loại vi phạm</th>
                                    <th>Chi tiết</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($violations as $violation) { ?>
                                <tr>
                                    <td><?php echo isset($violation['timestamp']) && $violation['timestamp'] ? date('H:i:s', strtotime($violation['timestamp'])) : ''; ?></td>
                                    <td><span class="badge bg-danger"><?php echo htmlspecialchars($violation['violation_type'] ?? $violation['event_type'] ?? ''); ?></span></td>
                                    <td><?php echo htmlspecialchars($violation['details'] ?? ''); ?></td>
                                </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php } ?>
            
        </main>
    </div>
</div>

<style>
.bg-light-success {
    background-color: #d4edda !important;
}
.bg-light-danger {
    background-color: #f8d7da !important;
}
.bg-success-subtle {
    background-color: #d1e7dd;
}
.bg-danger-subtle {
    background-color: #f8d7da;
}
</style>

<?php include __DIR__ . '/../../layouts/footer.php'; ?>
