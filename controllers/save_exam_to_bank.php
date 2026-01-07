<?php
/**
 * Save current exam into a Question Bank
 * Expects: POST: exam_id, name, subject (optional), is_public (optional), csrf_token
 * Returns JSON { success: bool, message: string }
 */

require_once __DIR__ . '/../includes/init.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

requireLogin();
requireRole(['admin', 'teacher']);

if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Token không hợp lệ']);
    exit;
}

$examId = (int)($_POST['exam_id'] ?? 0);
if ($examId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Missing exam_id']);
    exit;
}

try {
    require_once __DIR__ . '/../models/Exam.php';
    require_once __DIR__ . '/../models/Question.php';
    require_once __DIR__ . '/../models/Answer.php';
    require_once __DIR__ . '/../models/QuestionBank.php';

    $examModel = new Exam($db);
    $questionModel = new Question($db);
    $answerModel = new Answer($db);
    $bankModel = new QuestionBank($db);

    $exam = $examModel->findById($examId);
    if (!$exam) {
        echo json_encode(['success' => false, 'message' => 'Đề thi không tồn tại']);
        exit;
    }

    // Permission: if teacher, must own exam or be assigned with can_edit
    $currentUser = getCurrentUser();
    if ($currentUser['role'] === 'teacher') {
        if ($exam['created_by'] != $currentUser['id']) {
            if (!$examModel->hasTeacherPermission($examId, $currentUser['id'], 'can_edit')) {
                echo json_encode(['success' => false, 'message' => 'Bạn không có quyền lưu đề thi này vào ngân hàng']);
                exit;
            }
        }
    }

    // Create bank
    $bankData = [
        'name' => trim($_POST['name'] ?? ''),
        'owner_id' => $currentUser['id'],
        'subject' => trim($_POST['subject'] ?? null),
        'is_public' => !empty($_POST['is_public']) ? 1 : 0
    ];

    if ($bankData['name'] === '') {
        echo json_encode(['success' => false, 'message' => 'Vui lòng cung cấp tên cho ngân hàng']);
        exit;
    }

    $db->beginTransaction();
    $bankId = $bankModel->createBank($bankData);
    if (!$bankId) throw new Exception('Không thể tạo ngân hàng');

    // Get all questions and answers for the exam
    $questions = $questionModel->getAllByExam($examId);
    $saved = 0;
    foreach ($questions as $q) {
        $answers = $answerModel->getByQuestion($q['id']);
        $ansArr = [];
        foreach ($answers as $a) {
            $ansArr[] = [
                'answer_text' => $a['answer_text'],
                'answer_image' => $a['answer_image'],
                'is_correct' => (int)$a['is_correct'],
                'order_index' => (int)$a['order_index']
            ];
        }

        $item = [
            'question_type' => $q['question_type'],
            'question_text' => $q['question_text'],
            'question_image' => $q['question_image'] ?? null,
            'points' => $q['points'] ?? 1.0,
            'difficulty' => $q['difficulty'] ?? 'medium',
            'explanation' => $q['explanation'] ?? null,
            'answers' => !empty($ansArr) ? $ansArr : null,
            'order_index' => $q['order_index'] ?? 0
        ];

        if ($bankModel->addItem($bankId, $item)) {
            $saved++;
        }
    }

    $db->commit();

    echo json_encode(['success' => true, 'message' => "Đã lưu $saved câu vào ngân hàng."]);
    exit;

} catch (Exception $e) {
    if ($db && $db->inTransaction()) $db->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
}
