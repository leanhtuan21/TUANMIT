<?php
/**
 * Auto Save API
 * Tự động lưu câu trả lời
 */

require_once __DIR__ . '/../includes/init.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

requireLogin();

try {
    require_once __DIR__ . '/../models/Submission.php';
    require_once __DIR__ . '/../models/Question.php';
    $submissionModel = new Submission($db);
    $questionModel = new Question($db);
    
    $submissionId = $_POST['submission_id'] ?? null;
    
    if (!$submissionId) {
        echo json_encode(['success' => false, 'message' => 'Missing submission_id']);
        exit;
    }
    
    // Verify submission belongs to user
    $submission = $submissionModel->findById($submissionId);
    if (!$submission || $submission['user_id'] != $_SESSION['user_id']) {
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }
    
    // Save answers (normalize based on question type so single-choice selects/radios are stored in answer_ids)
    $saved = 0;
    foreach ($_POST as $key => $value) {
        if (strpos($key, 'question_') === 0 && strpos($key, '_match') === false) {
            $questionId = (int)str_replace('question_', '', $key);
            $q = $questionModel->findById($questionId);
            $qType = $q['question_type'] ?? null;

            $answerData = [];
            if (in_array($qType, ['radio', 'select', 'checkbox'])) {
                // Normalize to answer_ids (JSON array)
                if (is_array($value)) {
                    $normalized = array_map('intval', $value);
                } else {
                    $normalized = [(int)$value];
                }
                $answerData['answer_ids'] = json_encode($normalized);
                $answerData['answer_text'] = null;
            } else {
                // input/essay or unknown type -> store text
                if (is_array($value)) {
                    $answerData['answer_text'] = json_encode($value);
                } else {
                    $answerData['answer_text'] = $value;
                }
                $answerData['answer_ids'] = null;
            }

            if ($submissionModel->saveAnswer($submissionId, $questionId, $answerData)) {
                $saved++;
            }
        } elseif (preg_match('/question_(\d+)_match/', $key, $matches)) {
            $questionId = (int)$matches[1];
            $answerData = [
                'answer_text' => json_encode($value),
                'answer_ids' => null
            ];
            if ($submissionModel->saveAnswer($submissionId, $questionId, $answerData)) {
                $saved++;
            }
        }
    }
    
    echo json_encode([
        'success' => true,
        'message' => "Đã lưu $saved câu trả lời",
        'saved_count' => $saved,
        'timestamp' => date('H:i:s')
    ]);
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
