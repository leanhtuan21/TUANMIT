<?php
/**
 * Quick test: create a question bank from an existing exam (CLI)
 * Usage: php tests/save_exam_to_bank_test.php <exam_id> <user_id>
 * Example: php tests/save_exam_to_bank_test.php 1 1
 */

require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../models/QuestionBank.php';
require_once __DIR__ . '/../models/Question.php';
require_once __DIR__ . '/../models/Answer.php';
require_once __DIR__ . '/../models/Exam.php';

$examId = isset($argv[1]) ? (int)$argv[1] : 1;
$userId = isset($argv[2]) ? (int)$argv[2] : 1;

$bankModel = new QuestionBank($db);
$questionModel = new Question($db);
$answerModel = new Answer($db);
$examModel = new Exam($db);

$exam = $examModel->findById($examId);
if (!$exam) {
    echo "Exam $examId not found\n";
    exit(1);
}

$bankData = [
    'name' => 'Test Bank from exam ' . $examId . ' - ' . date('Y-m-d H:i:s'),
    'owner_id' => $userId,
    'subject' => 'Test',
    'is_public' => 0
];

$db->beginTransaction();
try {
    $bankId = $bankModel->createBank($bankData);
    echo "Created bank id: $bankId\n";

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
        if ($bankModel->addItem($bankId, $item)) $saved++;
    }
    $db->commit();
    echo "Saved $saved items to bank $bankId\n";
} catch (Exception $e) {
    $db->rollBack();
    echo "Error: " . $e->getMessage() . "\n";
}
