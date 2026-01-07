<?php
/**
 * Monitor Log API
 * Ghi log các sự kiện giám sát
 */

require_once __DIR__ . '/../includes/init.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);

if (!isset($data['submission_id']) || !isset($data['event_type'])) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit;
}

try {
    $sql = "INSERT INTO monitoring_logs (submission_id, event_type, event_data, severity, timestamp) 
            VALUES (:submission_id, :event_type, :event_data, :severity, NOW())";
    
    $stmt = $db->prepare($sql);
    $result = $stmt->execute([
        ':submission_id' => $data['submission_id'],
        ':event_type' => $data['event_type'],
        ':event_data' => json_encode($data['event_data'] ?? []),
        ':severity' => $data['severity'] ?? 'low'
    ]);
    
    if ($result) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to log event']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
