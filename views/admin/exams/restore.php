<?php
/**
 * Restore exam from backup
 */

require_once __DIR__ . '/../../../includes/init.php';
requireRole(['admin', 'teacher']);

require_once __DIR__ . '/../../../models/Exam.php';
require_once __DIR__ . '/../../../models/Question.php';
require_once __DIR__ . '/../../../models/Answer.php';

$base = realpath(__DIR__ . '/../../..');
$uploadsDir = $base . '/uploads';
$backupRoot = $uploadsDir . '/backups';

$message = '';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['backup_name'])) {
    setFlash('error', 'Yêu cầu không hợp lệ');
    redirect('/views/admin/exams/backups.php');
}

// Log restore attempts for debugging/audit
error_log('Backup restore request by user_id=' . ($_SESSION['user_id'] ?? 'null') . ' backup_name=' . ($_POST['backup_name'] ?? '')); 

if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    setFlash('error', 'Token không hợp lệ');
    redirect('/views/admin/exams/backups.php');
}

$name = basename($_POST['backup_name']);
$target = $backupRoot . '/' . $name;
if (!is_dir($target)) {
    setFlash('error', 'Backup không tồn tại');
    redirect('/views/admin/exams/backups.php');
}

// If user is a teacher, ensure they have permission to restore this backup
// Policy: teachers may only restore backups they are allowed to delete — i.e. they must be
// the original creator (either top-level created_by in backup.json or exam.created_by),
// or the original exam's creator. Teachers assigned by admin (exam_teachers) are NOT allowed
// to restore.
if (isset($_SESSION['role']) && $_SESSION['role'] === 'teacher') {
    $allowedForTeacher = false;
    $userId = (int)($_SESSION['user_id'] ?? 0);

    // 1) If backup.json exists, allow if created_by (top-level) or exam.created_by equals current user
    $maybeJson = $target . '/backup.json';
    if (is_file($maybeJson)) {
        $bj = @json_decode(@file_get_contents($maybeJson), true);
        if (is_array($bj)) {
            if (!empty($bj['created_by']) && (int)$bj['created_by'] === $userId) {
                $allowedForTeacher = true;
            }
            if (!$allowedForTeacher && !empty($bj['exam']) && !empty($bj['exam']['created_by']) && (int)$bj['exam']['created_by'] === $userId) {
                $allowedForTeacher = true;
            }
        }
    }

    // 2) If folder name encodes original exam id, allow only if that exam's created_by equals current user
    if (!$allowedForTeacher && preg_match('/^exam_(\d+)_/', $name, $m)) {
        $origExamId = (int)$m[1];
        $examModel = new Exam($db);
        $origExam = $examModel->findById($origExamId);
        if ($origExam && !empty($origExam['created_by']) && (int)$origExam['created_by'] === $userId) {
            $allowedForTeacher = true;
        }
    }

    if (!$allowedForTeacher) {
        setFlash('error', 'Bạn không có quyền khôi phục backup này');
        redirect('/views/admin/exams/backups.php');
    }
}

$jsonFile = $target . '/backup.json';
if (!is_file($jsonFile)) {
    setFlash('error', 'Backup không hợp lệ (thiếu backup.json)');
    redirect('/views/admin/exams/backups.php');
}

$data = json_decode(file_get_contents($jsonFile), true);
if (!$data || empty($data['exam'])) {
    setFlash('error', 'Dữ liệu backup không hợp lệ');
    redirect('/views/admin/exams/backups.php');
}

$examModel = new Exam($db);
$questionModel = new Question($db);
$answerModel = new Answer($db);

// Helper move function
$moveFile = function($src, $dst) {
    if (!is_file($src)) return false;
    if (@rename($src, $dst)) return true;
    if (@copy($src, $dst)) { @unlink($src); return true; }
    return false;
};

try {
    $db->beginTransaction();

    // Prepare exam data
    $examOrig = $data['exam'];
    // Remove fields we don't set
    unset($examOrig['id'], $examOrig['created_at'], $examOrig['updated_at'], $examOrig['total_questions']);

    // Fallback for created_by
    $createdBy = $examOrig['created_by'] ?? $_SESSION['user_id'];
    // If original created_by does not exist, fallback to current user
    // We'll best-effort use the stored created_by
    $examData = [
        'title' => $examOrig['title'] ?? 'Restored Exam',
        'description' => $examOrig['description'] ?? null,
        'duration_minutes' => $examOrig['duration_minutes'] ?? 60,
        'start_time' => $examOrig['start_time'] ?? null,
        'end_time' => $examOrig['end_time'] ?? null,
        'pass_score' => $examOrig['pass_score'] ?? 50,
        'shuffle_questions' => $examOrig['shuffle_questions'] ?? 1,
        'shuffle_answers' => $examOrig['shuffle_answers'] ?? 1,
        'show_results' => $examOrig['show_results'] ?? 1,
        'allow_review' => $examOrig['allow_review'] ?? 0,
        'max_attempts' => $examOrig['max_attempts'] ?? 1,
        'require_fullscreen' => $examOrig['require_fullscreen'] ?? 1,
        'enable_camera' => $examOrig['enable_camera'] ?? 0,
        'max_violations' => $examOrig['max_violations'] ?? 3,
        'status' => $examOrig['status'] ?? 'draft',
        'created_by' => $createdBy
    ];

    $newExamId = $examModel->create($examData);
    if (!$newExamId) throw new Exception('Không thể tạo đề thi mới');

    // Restore questions
    $questions = $data['questions'] ?? [];
    $answers = $data['answers'] ?? [];
    $backupQuestionsDir = $target . '/questions_files';
    $backupAnswersDir = $target . '/answers_files';

    $uploadsQuestionsDir = $uploadsDir . '/questions';
    $uploadsAnswersDir = $uploadsDir . '/answers';
    @mkdir($uploadsQuestionsDir, 0755, true);
    @mkdir($uploadsAnswersDir, 0755, true);

    $qMap = []; // orig_qid => new_qid
    foreach ($questions as $q) {
        $qData = [
            'exam_id' => $newExamId,
            'question_type' => $q['question_type'] ?? 'radio',
            'question_text' => $q['question_text'] ?? '',
            'question_image' => null,
            'points' => $q['points'] ?? 1.00,
            'difficulty' => $q['difficulty'] ?? 'medium',
            'explanation' => $q['explanation'] ?? null,
            'order_index' => $q['order_index'] ?? 0
        ];

        // Restore question image if exists in backup files
        if (!empty($q['question_image'])) {
            $src = $backupQuestionsDir . '/' . basename($q['question_image']);
            if (is_file($src)) {
                // create unique name to avoid collision
                $newName = time() . '_' . bin2hex(random_bytes(6)) . '_' . basename($q['question_image']);
                $dst = $uploadsQuestionsDir . '/' . $newName;
                if (@rename($src, $dst) || @copy($src, $dst)) {
                    // ensure backup copy removed if copy used
                    if (is_file($dst) && is_file($src)) @unlink($src);
                    $qData['question_image'] = $newName;
                }
            }
        }

        $newQid = $questionModel->create($qData);
        if (!$newQid) throw new Exception('Không thể tạo câu hỏi');
        $qMap[$q['id']] = $newQid;

        // Restore answers for this question
        if (!empty($answers[$q['id']])) {
            foreach ($answers[$q['id']] as $a) {
                $aData = [
                    'question_id' => $newQid,
                    'answer_text' => $a['answer_text'] ?? '',
                    'answer_image' => null,
                    'is_correct' => $a['is_correct'] ?? 0,
                    'order_index' => $a['order_index'] ?? 0
                ];

                // Only restore answer images for allowed question types (radio, checkbox)
                if (!empty($a['answer_image']) && in_array(($q['question_type'] ?? 'radio'), ['radio', 'checkbox'], true)) {
                    $src = $backupAnswersDir . '/' . basename($a['answer_image']);
                    if (is_file($src)) {
                        $newName = time() . '_' . bin2hex(random_bytes(6)) . '_' . basename($a['answer_image']);
                        $dst = $uploadsAnswersDir . '/' . $newName;
                        if (@rename($src, $dst) || @copy($src, $dst)) {
                            if (is_file($dst) && is_file($src)) @unlink($src);
                            $aData['answer_image'] = $newName;
                        }
                    }
                } else {
                    // Ensure we do not accidentally restore images for other types
                    $aData['answer_image'] = null;
                }

                $aid = $answerModel->create($aData);
                if (!$aid) throw new Exception('Không thể tạo đáp án');
            }
        }
    }

    // Restore enrollments
    if (!empty($data['enrollments'])) {
        foreach ($data['enrollments'] as $en) {
            $uid = $en['user_id'] ?? null;
            if ($uid) {
                $examModel->enrollUser($newExamId, $uid);
            }
        }
    }

    // Restore teachers
    if (!empty($data['teachers'])) {
        foreach ($data['teachers'] as $t) {
            $teacherId = $t['teacher_id'] ?? null;
            if ($teacherId) {
                $permissions = [
                    'can_edit' => $t['can_edit'] ?? 1,
                    'can_grade' => $t['can_grade'] ?? 1,
                    'can_view_stats' => $t['can_view_stats'] ?? 1
                ];
                $examModel->assignTeacher($newExamId, $teacherId, $_SESSION['user_id'], $permissions);
            }
        }
    }

    // Update question count
    $examModel->updateQuestionCount($newExamId);

    $db->commit();
    // After successful restore, remove the backup folder to avoid duplicated restores
    // Helper to recursively delete folder
    $rrmdir = function($dir) {
        if (!is_dir($dir)) return false;
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            if ($item->isDir()) rmdir($item->getRealPath());
            else @unlink($item->getRealPath());
        }
        return @rmdir($dir);
    };

    $removed = $rrmdir($target);
    if (!$removed) {
        error_log('Restore: could not remove backup folder: ' . $target);
    }

    setFlash('success', 'Khôi phục thành công. Đề thi mới ID: ' . $newExamId . ($removed ? '' : ' (Lưu ý: không xóa được thư mục backup)'));
    redirect('/views/admin/exams/questions.php?exam_id=' . $newExamId);

} catch (Exception $e) {
    try { $db->rollBack(); } catch (Exception $ex) {}
    error_log('Restore error: ' . $e->getMessage());
    setFlash('error', 'Khôi phục thất bại: ' . $e->getMessage());
    redirect('/views/admin/exams/backups.php');
}
