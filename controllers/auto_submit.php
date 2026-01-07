<?php
/**
 * controllers/auto_submit.php
 * Endpoint to accept async auto-submit requests from the exam page.
 * Expects POST: submission_id, auto_submit=1
 * This endpoint validates the session and finalizes the submission (submit + grade).
 * Returns JSON: { success: true, result_url: '/views/student/exams/result.php?submission_id=...' }
 */

require_once __DIR__ . '/../includes/init.php';
requireRole('student');

header('Content-Type: application/json; charset=utf-8');

$submissionId = isset($_POST['submission_id']) ? (int)$_POST['submission_id'] : 0;
if (!$submissionId) {
    echo json_encode(['success' => false, 'message' => 'Missing submission_id']);
    exit;
}

require_once __DIR__ . '/../models/Submission.php';
require_once __DIR__ . '/../models/Exam.php';

$submissionModel = new Submission($db);
$submission = $submissionModel->findById($submissionId);
if (!$submission || $submission['user_id'] != $_SESSION['user_id']) {
    echo json_encode(['success' => false, 'message' => 'Submission not found or access denied']);
    exit;
}

// Only finalize if still in_progress
if ($submission['status'] !== 'in_progress') {
    // already submitted
    $resultUrl = '/views/student/exams/result.php?submission_id=' . $submissionId;
    echo json_encode(['success' => true, 'result_url' => $resultUrl]);
    exit;
}

try {
    $submissionModel->submit($submissionId, true);
    $submissionModel->gradeSubmission($submissionId);
    $resultUrl = '/views/student/exams/result.php?submission_id=' . $submissionId;
    echo json_encode(['success' => true, 'result_url' => $resultUrl]);
    exit;
} catch (Exception $e) {
    error_log('auto_submit error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
    exit;
}

?>
