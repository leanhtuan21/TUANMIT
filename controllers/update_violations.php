<?php
/**
 * Update Violations API
 * Cập nhật số lần vi phạm
 */

require_once __DIR__ . '/../includes/init.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);

if (!isset($data['submission_id'])) {
    echo json_encode(['success' => false, 'message' => 'Missing submission_id']);
    exit;
}

try {
    require_once __DIR__ . '/../models/Submission.php';
    $submissionModel = new Submission($db);
    
    $result = $submissionModel->incrementViolations($data['submission_id']);
    
    if ($result) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update violations']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
