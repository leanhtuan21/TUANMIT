<?php
require_once __DIR__ . '/../../../includes/init.php';
requireRole(['admin','teacher']);

header('Content-Type: application/json; charset=utf-8');

$questionId = (int)($_GET['question_id'] ?? 0);
if (!$questionId) {
    echo json_encode(['success' => false, 'message' => 'Missing question_id']);
    exit;
}

require_once __DIR__ . '/../../../models/Question.php';
require_once __DIR__ . '/../../../models/Answer.php';
require_once __DIR__ . '/../../../models/Exam.php';

$questionModel = new Question($db);
$answerModel = new Answer($db);

$question = $questionModel->findById($questionId);
if (!$question) {
    echo json_encode(['success' => false, 'message' => 'Question not found']);
    exit;
}

// Permission check: if teacher, ensure they have permission on the parent exam
$currentUser = getCurrentUser();
$isTeacher = $currentUser && $currentUser['role'] === 'teacher';
if ($isTeacher) {
    $examModel = new Exam($db);
    if (!$examModel->hasTeacherPermission($question['exam_id'], $currentUser['id'], 'can_edit')) {
        echo json_encode(['success' => false, 'message' => 'Bạn không có quyền xem câu hỏi này']);
        exit;
    }
}

$answers = $answerModel->getByQuestionId($questionId);

// Build response
$question['question_image_url'] = $question['question_image'] ? (UPLOAD_URL . '/questions/' . $question['question_image']) : null;
foreach ($answers as &$a) {
    $a['answer_image_url'] = $a['answer_image'] ? (UPLOAD_URL . '/answers/' . $a['answer_image']) : null;
}

echo json_encode(['success' => true, 'question' => $question, 'answers' => $answers]);
