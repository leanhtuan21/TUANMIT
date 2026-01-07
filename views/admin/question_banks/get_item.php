<?php
require_once __DIR__ . '/../../../includes/init.php';
requireLogin();
requireRole(['admin','teacher']);

require_once __DIR__ . '/../../../models/QuestionBank.php';
$bankModel = new QuestionBank($db);
$currentUser = getCurrentUser();

$itemId = (int)($_GET['item_id'] ?? 0);
if ($itemId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid item id']);
    exit;
}

$stmt = $db->prepare('SELECT * FROM question_bank_items WHERE id = :id');
$stmt->execute([':id' => $itemId]);
$item = $stmt->fetch();
if (!$item) {
    echo json_encode(['success' => false, 'message' => 'Item not found']);
    exit;
}

// Check bank ownership/view permission
$stmt2 = $db->prepare('SELECT * FROM question_banks WHERE id = :id');
$stmt2->execute([':id' => $item['bank_id']]);
$bank = $stmt2->fetch();
if (!$bank) {
    echo json_encode(['success' => false, 'message' => 'Bank not found']);
    exit;
}
if ($currentUser['role'] !== 'admin' && $bank['owner_id'] != $currentUser['id'] && !$bank['is_public']) {
    echo json_encode(['success' => false, 'message' => 'Permission denied']);
    exit;
}

$item['answers'] = $item['answers'] ? json_decode($item['answers'], true) : [];
// Build URLs for images
if (!empty($item['question_image'])) {
    $item['question_image_url'] = UPLOAD_URL . '/questions/' . $item['question_image'];
} else {
    $item['question_image_url'] = null;
}
foreach ($item['answers'] as &$a) {
    $a['answer_image_url'] = !empty($a['answer_image']) ? UPLOAD_URL . '/answers/' . $a['answer_image'] : null;
}

echo json_encode(['success' => true, 'question' => $item, 'answers' => $item['answers']]);
