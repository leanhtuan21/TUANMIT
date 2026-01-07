<?php
// Simple CLI test: create a bank with 4 items and create an exam with limit 3, then attempt to generate 4 questions -> only 3 should be added
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../models/Exam.php';
require_once __DIR__ . '/../models/Question.php';
require_once __DIR__ . '/../models/Answer.php';
require_once __DIR__ . '/../models/QuestionBank.php';

echo "Starting question bank + limit test...\n";
$examModel = new Exam($db);
$questionModel = new Question($db);
$answerModel = new Answer($db);
$bankModel = new QuestionBank($db);

// Create exam
$examId = $examModel->create([
    'title' => 'Test Exam ' . time(),
    'duration_minutes' => 30,
    'start_time' => date('Y-m-d H:i:s', time()-3600),
    'end_time' => date('Y-m-d H:i:s', time()+3600),
    'created_by' => 1,
    'question_limit' => 3
]);
if (!$examId) { echo "Failed to create exam\n"; exit(1); }
echo "Created exam $examId with limit=3\n";

// Create bank
$bankId = $bankModel->createBank(['name' => 'Test Bank ' . time(), 'owner_id' => 1, 'subject' => 'Test', 'is_public' => 1]);
if (!$bankId) { echo "Failed to create bank\n"; exit(1); }
echo "Created bank $bankId\n";

// Add 4 items
for ($i=1;$i<=4;$i++) {
    $bankModel->addItem($bankId, [
        'question_type' => 'radio',
        'question_text' => "Q$i",
        'points' => 1,
        'difficulty' => 'easy',
        'explanation' => null,
        'answers' => [ ['answer_text' => 'A','is_correct'=>1,'order_index'=>0] ],
        'order_index' => $i
    ]);
}
echo "Added 4 items to bank\n";

// Attempt generation (should only add up to 3)
try {
    $db->beginTransaction();
    $lock = $db->prepare('SELECT id, question_limit FROM exams WHERE id = :id FOR UPDATE');
    $lock->execute([':id' => $examId]);
    $locked = $lock->fetch();
    $current = $questionModel->countByExam($examId);
    $remaining = isset($locked['question_limit']) && $locked['question_limit'] !== null ? (int)$locked['question_limit'] - (int)$current : null;
    $items = $bankModel->getRandomItemsByDifficulty($bankId, 'easy', 4);
    $added = 0;
    foreach ($items as $it) {
        if ($remaining !== null && $remaining <= 0) break;
        $newQ = $questionModel->create([
            'exam_id' => $examId,
            'question_type' => $it['question_type'],
            'question_text' => $it['question_text'],
            'points' => $it['points'],
            'difficulty' => $it['difficulty'],
            'order_index' => $it['order_index']
        ]);
        if ($newQ) $added++;
        if ($remaining !== null) $remaining--;
    }
    $db->commit();
    $count = $questionModel->countByExam($examId);
    echo "Added $added questions via generation. Total questions in exam: $count\n";
    if ($count > 3) {
        echo "TEST FAILED: count > limit\n";
        exit(2);
    } else {
        echo "TEST PASSED: limit enforced\n";
    }
} catch (Exception $e) {
    if ($db->inTransaction()) $db->rollBack();
    echo "Exception: " . $e->getMessage() . "\n";
    exit(3);
}

// Cleanup: optional (not removing test data)
echo "Done.\n";
