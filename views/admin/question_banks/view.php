<?php
/**
 * View Question Bank and Items
 */
require_once __DIR__ . '/../../../includes/init.php';
requireLogin();
requireRole(['admin','teacher']);

require_once __DIR__ . '/../../../models/QuestionBank.php';

$bankModel = new QuestionBank($db);
$currentUser = getCurrentUser();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    setFlash('error', 'Ngân hàng không hợp lệ');
    redirect('/views/admin/question_banks/index.php');
}

$stmt = $db->prepare('SELECT * FROM question_banks WHERE id = :id');
$stmt->execute([':id' => $id]);
$bank = $stmt->fetch();
if (!$bank) {
    setFlash('error', 'Ngân hàng không tồn tại');
    redirect('/views/admin/question_banks/index.php');
}

// Permission: only owner or admin can manage (view allowed for public)
if ($currentUser['role'] !== 'admin' && $bank['owner_id'] != $currentUser['id'] && !$bank['is_public']) {
    setFlash('error', 'Bạn không có quyền truy cập ngân hàng này');
    redirect('/views/admin/question_banks/index.php');
}

// fetch existing item helper for edit/delete operations when needed
function fetchBankItem($db, $itemId) {
    $stmt = $db->prepare('SELECT * FROM question_bank_items WHERE id = :id');
    $stmt->execute([':id' => $itemId]);
    return $stmt->fetch();
}

// Handle delete item via POST (safer) and cleanup images
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_item' && isset($_POST['item_id'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token không hợp lệ');
        redirect('/views/admin/question_banks/view.php?id=' . $id);
    }

    $itemId = (int)$_POST['item_id'];
    // only owner or admin can delete
    if ($currentUser['role'] !== 'admin' && $bank['owner_id'] != $currentUser['id']) {
        setFlash('error', 'Bạn không có quyền xóa mục này');
        redirect('/views/admin/question_banks/view.php?id=' . $id);
    }
    // fetch item to remove files
    $it = fetchBankItem($db, $itemId);
    if ($it) {
        if (!empty($it['question_image'])) {
            $path = 'questions/' . $it['question_image'];
            if (deleteFile($path)) {
                logActivity('Deleted bank item question image', ['bank_id' => $bank['id'], 'item_id' => $it['id'], 'file' => $path]);
            }
        }
        $answers = $it['answers'] ? json_decode($it['answers'], true) : [];
        foreach ($answers as $a) {
            if (!empty($a['answer_image'])) {
                $path = 'answers/' . $a['answer_image'];
                if (deleteFile($path)) {
                    logActivity('Deleted bank item answer image', ['bank_id' => $bank['id'], 'item_id' => $it['id'], 'file' => $path]);
                }
            }
        }
    }

    if ($bankModel->deleteItem($itemId)) {
        logActivity('Deleted bank item', ['bank_id' => $bank['id'], 'item_id' => $itemId, 'deleted_by' => $currentUser['id']]);
        setFlash('success', 'Đã xóa mục');
    } else {
        setFlash('error', 'Không thể xóa mục');
    }
    redirect('/views/admin/question_banks/view.php?id=' . $id);
}

// Pagination for items
$page = max(1, (int)($_GET['page'] ?? 1));
$totalItems = $bankModel->countItems($id);
$pageInfo = paginate($totalItems, $page, ITEMS_PER_PAGE);
$items = $bankModel->getItemsPaged($id, $pageInfo['offset'], $pageInfo['items_per_page']);

// Handle add/edit item via POST (supports images and multiple question types)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && in_array($_POST['action'], ['add_item','edit_item'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token không hợp lệ');
        redirect('/views/admin/question_banks/view.php?id=' . $id);
    }

    // only owner or admin can manage items
    if ($currentUser['role'] !== 'admin' && $bank['owner_id'] != $currentUser['id']) {
        setFlash('error', 'Bạn không có quyền thực hiện hành động này');
        redirect('/views/admin/question_banks/view.php?id=' . $id);
    }

    $action = $_POST['action'];
    $isEdit = $action === 'edit_item';
    $itemId = (int)($_POST['item_id'] ?? 0);

    // If editing, fetch existing item to manage old images
    $existingItem = null;
    $existingAnswers = [];
    if ($isEdit && $itemId > 0) {
        $existingItem = fetchBankItem($db, $itemId);
        if ($existingItem) {
            $existingAnswers = $existingItem['answers'] ? json_decode($existingItem['answers'], true) : [];
        }
    }

    $question_text = trim($_POST['question_text'] ?? '');
    $rawType = trim($_POST['question_type'] ?? 'radio');
    $typeMap = ['select' => 'radio'];
    $allowedTypes = ['radio','checkbox','input','essay','matching','select'];
    $question_type = $typeMap[$rawType] ?? $rawType;
    if (!in_array($question_type, $allowedTypes)) $question_type = 'radio';

    $points = (float)($_POST['points'] ?? 1.0);
    $difficulty = trim($_POST['difficulty'] ?? 'medium');
    $explanation = trim($_POST['explanation'] ?? null);
    $order_index = (int)($_POST['order_index'] ?? 0);

    if ($question_text === '') {
        setFlash('error', 'Nội dung câu hỏi không được để trống');
        redirect('/views/admin/question_banks/view.php?id=' . $id);
    }

    // Handle question image upload and removal
    $question_image = null;
    $questionImageUploaded = false;
    if (isset($_FILES['question_image']) && $_FILES['question_image']['error'] === UPLOAD_ERR_OK) {
        $upload_result = uploadImage($_FILES['question_image'], 'questions');
        if ($upload_result['success']) {
            $question_image = $upload_result['filename'];
            $questionImageUploaded = true;
        } else {
            setFlash('error', $upload_result['error']);
            redirect('/views/admin/question_banks/view.php?id=' . $id);
        }
    } elseif ($isEdit && isset($_POST['existing_image']) && trim($_POST['existing_image']) !== '') {
        // Keep existing image
        $question_image = trim($_POST['existing_image']);
    } elseif ($isEdit && isset($_POST['existing_image']) && trim($_POST['existing_image']) === '') {
        // User explicitly removed existing image
        if (!empty($existingItem['question_image'])) {
            $oldPath = 'questions/' . $existingItem['question_image'];
            if (deleteFile($oldPath)) {
                logActivity('Removed existing question image on edit', ['bank_id' => $bank['id'], 'item_id' => $itemId, 'file' => $oldPath]);
            }
        }
        $question_image = null;
    }

    $answers = [];
    if ($question_type === 'radio' || $question_type === 'select' || $question_type === 'checkbox') {
        $answersIn = $_POST['answers'] ?? [];
        $correctsIn = $_POST['correct_answers'] ?? [];
        if (!is_array($correctsIn)) $correctsIn = [$correctsIn];
        $correctsIn = array_map('intval', $correctsIn);

        foreach ($answersIn as $idx => $at) {
            $at = trim($at);
            if ($at === '') continue;
            $answer_image = null;
            // handle answer image upload per-index
            if (isset($_FILES['answer_images']['name'][$idx]) && $_FILES['answer_images']['error'][$idx] === UPLOAD_ERR_OK) {
                $file = [
                    'name' => $_FILES['answer_images']['name'][$idx],
                    'type' => $_FILES['answer_images']['type'][$idx],
                    'tmp_name' => $_FILES['answer_images']['tmp_name'][$idx],
                    'error' => $_FILES['answer_images']['error'][$idx],
                    'size' => $_FILES['answer_images']['size'][$idx]
                ];
                $upload_result = uploadImage($file, 'answers');
                if ($upload_result['success']) {
                    $answer_image = $upload_result['filename'];
                    // if editing, remove old answer image at this index (if any)
                    if ($isEdit && !empty($existingAnswers[$idx]['answer_image'])) {
                        $oldPath = 'answers/' . $existingAnswers[$idx]['answer_image'];
                        if (deleteFile($oldPath)) {
                            logActivity('Replaced answer image on edit', ['bank_id' => $bank['id'], 'item_id' => $itemId, 'old_file' => $oldPath]);
                        }
                    }
                }
            } elseif (isset($_POST['existing_answer_images'][$idx]) && trim($_POST['existing_answer_images'][$idx]) !== '') {
                $answer_image = trim($_POST['existing_answer_images'][$idx]);
            } elseif ($isEdit && isset($_POST['existing_answer_images'][$idx]) && trim($_POST['existing_answer_images'][$idx]) === '') {
                // user removed existing answer image for this index
                if (!empty($existingAnswers[$idx]['answer_image'])) {
                    $oldPath = 'answers/' . $existingAnswers[$idx]['answer_image'];
                    if (deleteFile($oldPath)) {
                        logActivity('Removed existing answer image on edit', ['bank_id' => $bank['id'], 'item_id' => $itemId, 'file' => $oldPath]);
                    }
                }
                $answer_image = null;
            }
            $answers[] = ['answer_text' => $at, 'answer_image' => $answer_image, 'is_correct' => in_array($idx, $correctsIn) ? 1 : 0, 'order_index' => (int)$idx];
        }
    } elseif ($question_type === 'input') {
        $correct_inputs = $_POST['correct_inputs'] ?? [];
        foreach ($correct_inputs as $idx => $val) {
            $val = trim($val);
            if ($val === '') continue;
            $answers[] = ['answer_text' => $val, 'answer_image' => null, 'is_correct' => 1, 'order_index' => (int)$idx];
        }
    } elseif ($question_type === 'matching') {
        $lefts = $_POST['match_left'] ?? [];
        $rights = $_POST['match_right'] ?? [];
        $pairId = 0;
        foreach ($lefts as $idx => $l) {
            $l = trim((string)$l);
            $r = trim((string)($rights[$idx] ?? ''));
            if ($l !== '' && $r !== '') {
                $pairId++;
                $answers[] = ['answer_text' => json_encode(['left' => $l, 'right' => $r, 'pair_id' => $pairId], JSON_UNESCAPED_UNICODE), 'answer_image' => null, 'is_correct' => 1, 'order_index' => $pairId];
            }
        }
    }

    $item = [
        'question_type' => $question_type,
        'question_text' => $question_text,
        'question_image' => $question_image,
        'points' => $points,
        'difficulty' => $difficulty,
        'explanation' => $explanation,
        'answers' => !empty($answers) ? $answers : null,
        'order_index' => $order_index
    ];

    // If editing and we uploaded a new question image, delete previous one
    if ($isEdit && $questionImageUploaded && !empty($existingItem['question_image'])) {
        // delete previous question image (already uploaded new one)
        $oldPath = 'questions/' . $existingItem['question_image'];
        if (deleteFile($oldPath)) {
            logActivity('Replaced question image on edit', ['bank_id' => $bank['id'], 'item_id' => $itemId, 'old_file' => $oldPath]);
        }
    }

    if ($isEdit) {
        if ($itemId <= 0) {
            setFlash('error', 'Mục không hợp lệ');
        } else {
            if ($bankModel->updateItem($itemId, $item)) {
                setFlash('success', 'Đã cập nhật mục');
            } else {
                setFlash('error', 'Không thể cập nhật mục');
            }
        }
    } else {
        if ($bankModel->addItem($id, $item)) {
            setFlash('success', 'Đã thêm câu hỏi vào ngân hàng');
        } else {
            setFlash('error', 'Không thể thêm câu hỏi');
        }
    }
    redirect('/views/admin/question_banks/view.php?id=' . $id);
}

// Prepare import results
$success = '';
$error = '';
$results = [];

// Handle CSV import via modal/form on this page
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['action']) && $_POST['action'] === 'import_csv' || isset($_FILES['csv_file']))) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Token không hợp lệ';
    } else {
        // only owner or admin can import
        if ($currentUser['role'] !== 'admin' && $bank['owner_id'] != $currentUser['id']) {
            setFlash('error', 'Bạn không có quyền import vào ngân hàng này');
            redirect('/views/admin/question_banks/index.php');
        }

        $file = $_FILES['csv_file'] ?? null;
        if (!$file) {
            $error = 'Không có file được tải lên';
        } elseif ($file['error'] !== UPLOAD_ERR_OK) {
            $error = 'Lỗi upload file';
        } elseif ($file['size'] > 5 * 1024 * 1024) {
            $error = 'File quá lớn (tối đa 5MB)';
        } else {
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if ($ext !== 'csv') {
                $error = 'Chỉ chấp nhận file CSV';
            } else {
                $handle = fopen($file['tmp_name'], 'r');
                if ($handle === false) {
                    $error = 'Không thể đọc file';
                } else {
                    $header = fgetcsv($handle, 0, ',');
                    $row = 1;
                    $successCount = 0; $errCount = 0;
                    while (($data = fgetcsv($handle, 0, ',')) !== false) {
                        $row++;
                        if (empty(array_filter($data))) continue;
                        // Expected format: question_type, question_text, points, difficulty, answer1, answer2, answer3, answer4, correct_answers, explanation
                        $qtype = trim($data[0] ?? 'radio');
                        $qtext = trim($data[1] ?? '');
                        $points = floatval($data[2] ?? 1);
                        $difficulty = trim($data[3] ?? 'medium');
                        $ans1 = trim($data[4] ?? '');
                        $ans2 = trim($data[5] ?? '');
                        $ans3 = trim($data[6] ?? '');
                        $ans4 = trim($data[7] ?? '');
                        $correct = trim($data[8] ?? '');
                        $explain = trim($data[9] ?? null);

                        if ($qtext === '') {
                            $results[] = "Dòng $row: Thiếu nội dung câu hỏi";
                            $errCount++; continue;
                        }

                        $answers = [];
                        if (in_array($qtype, ['radio','checkbox'])) {
                            $raw = array_filter([$ans1,$ans2,$ans3,$ans4]);
                            $corrects = array_map('trim', explode(',', $correct));
                            foreach ($raw as $idx => $at) {
                                $answers[] = ['answer_text' => $at, 'answer_image' => null, 'is_correct' => in_array((string)($idx+1), $corrects) ? 1 : 0, 'order_index' => $idx];
                            }
                        } elseif ($qtype === 'input') {
                            $raw = array_filter([$ans1,$ans2,$ans3,$ans4]);
                            foreach ($raw as $idx => $at) {
                                $answers[] = ['answer_text' => $at, 'answer_image' => null, 'is_correct' => 1, 'order_index' => $idx];
                            }
                        } elseif ($qtype === 'matching') {
                            $pairs = array_filter([$ans1,$ans2,$ans3,$ans4]);
                            $pairId = 0;
                            foreach ($pairs as $p) {
                                $parts = explode('|', $p);
                                if (count($parts) === 2) {
                                    $pairId++;
                                    $answers[] = ['answer_text' => json_encode(['left'=>trim($parts[0]),'right'=>trim($parts[1]),'pair_id'=>$pairId], JSON_UNESCAPED_UNICODE), 'answer_image'=>null, 'is_correct'=>1, 'order_index'=>$pairId];
                                }
                            }
                        }

                        $item = [
                            'question_type' => $qtype,
                            'question_text' => $qtext,
                            'question_image' => null,
                            'points' => $points,
                            'difficulty' => $difficulty,
                            'explanation' => $explain,
                            'answers' => !empty($answers) ? $answers : null,
                            'order_index' => 0
                        ];

                        if ($bankModel->addItem($id, $item)) {
                            $results[] = "Dòng $row: ✓ Thêm thành công";
                            $successCount++;
                            logActivity('Import bank item success', ['bank_id' => $id, 'row' => $row, 'question' => $qtext]);
                        } else {
                            $results[] = "Dòng $row: Lỗi khi thêm";
                            $errCount++;
                            logActivity('Import bank item failed', ['bank_id' => $id, 'row' => $row, 'question' => $qtext]);
                        }
                    }
                    fclose($handle);
                    if ($successCount > 0) $success = "Đã thêm $successCount mục";
                    if ($errCount > 0) $error = "Có $errCount mục không thêm được";
                }
            }
        }
    }
}

$title = 'Xem ngân hàng: ' . htmlspecialchars($bank['name']);
include __DIR__ . '/../../layouts/header.php';
?>
<div class="container-fluid">
    <div class="row">
    <?php include __DIR__ . '/../../_sidebar.php'; ?>
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><?php echo htmlspecialchars($bank['name']); ?></h1>
                <p class="text-muted"><?php echo htmlspecialchars($bank['subject']); ?> — <?php echo $bank['is_public'] ? 'Public' : 'Private'; ?></p>
            </div>

            <?php $flash = getFlash(); if ($flash) { ?>
                <div class="alert alert-<?php echo $flash['type']; ?>"><?php echo htmlspecialchars($flash['message']); ?></div>
            <?php } ?>

            <?php if ($success) { ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php } ?>
            <?php if ($error) { ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php } ?>

            <?php if (!empty($results)) { ?>
                <div class="card mb-3"><div class="card-body" style="max-height:300px;overflow:auto;">
                    <?php foreach ($results as $r) { echo '<div>' . htmlspecialchars($r) . '</div>'; } ?>
                </div></div>
            <?php } ?>

            <div class="mb-3">
                <a href="index.php" class="btn btn-secondary">Quay lại</a>
                <?php if ($currentUser['role'] === 'admin' || $bank['owner_id'] == $currentUser['id']) { ?>
                    <a href="edit.php?id=<?php echo $id; ?>" class="btn btn-outline-secondary ms-2">Sửa ngân hàng</a>
                    <form method="POST" action="index.php" class="d-inline-block delete-bank-form ms-2">
                        <?php echo csrfField(); ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?php echo $id; ?>">
                        <button type="submit" class="btn btn-danger">Xóa ngân hàng</button>
                    </form>
                    <button class="btn btn-primary ms-2" data-bs-toggle="modal" data-bs-target="#importBankModal">Thêm câu hỏi (từ file hoặc copy)</button>
                    <button class="btn btn-outline-primary ms-2" data-bs-toggle="modal" data-bs-target="#addBankItemModal">Thêm câu hỏi trực tiếp</button>
                <?php } ?>
            </div>

            <div class="card shadow">
                <div class="card-body">
                    <?php if (empty($items)) { ?>
                                <div class="text-center text-muted py-4">Chưa có câu hỏi trong ngân hàng này</div>
                            <?php } else { ?>
                                <?php foreach ($items as $i) { ?>
                            <div class="mb-3 p-3 border rounded">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <strong><?php echo htmlspecialchars($i['question_text']); ?></strong>
                                        <div class="text-muted small"><?php echo $i['difficulty']; ?> • <?php echo $i['points']; ?> điểm</div>
                                    </div>
                                    <div>
                                        <?php if ($currentUser['role'] === 'admin' || $bank['owner_id'] == $currentUser['id']) { ?>
                                            <button class="btn btn-sm btn-secondary" onclick="editBankItem(<?php echo $i['id']; ?>)">Sửa</button>
                                            <form method="POST" class="d-inline-block delete-bank-item-form">
                                                <?php echo csrfField(); ?>
                                                <input type="hidden" name="action" value="delete_item">
                                                <input type="hidden" name="item_id" value="<?php echo $i['id']; ?>">
                                                <button class="btn btn-sm btn-danger">Xóa</button>
                                            </form>
                                        <?php } ?>
                                    </div>
                                </div>
                            </div>
                        <?php } ?>
                        <!-- Pagination -->
                        <?php if ($pageInfo['total_pages'] > 1) { ?>
                            <nav class="mt-3" aria-label="Page navigation">
                                <ul class="pagination">
                                    <?php if ($pageInfo['has_prev']) { ?><li class="page-item"><a class="page-link" href="?id=<?php echo $id; ?>&page=<?php echo $pageInfo['current_page'] - 1; ?>">&laquo; Prev</a></li><?php } ?>
                                    <?php for ($p = 1; $p <= $pageInfo['total_pages']; $p++) { ?>
                                        <li class="page-item <?php echo $p == $pageInfo['current_page'] ? 'active' : ''; ?>"><a class="page-link" href="?id=<?php echo $id; ?>&page=<?php echo $p; ?>"><?php echo $p; ?></a></li>
                                    <?php } ?>
                                    <?php if ($pageInfo['has_next']) { ?><li class="page-item"><a class="page-link" href="?id=<?php echo $id; ?>&page=<?php echo $pageInfo['current_page'] + 1; ?>">Next &raquo;</a></li><?php } ?>
                                </ul>
                            </nav>
                        <?php } ?>
                    <?php } ?>
                </div>
            </div>
        </main>
    </div>
</div>

<?php include __DIR__ . '/../../layouts/footer.php'; ?>

<!-- Modal: Add/Edit Bank Item (full) -->
<div class="modal fade" id="addBankItemModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" enctype="multipart/form-data" id="bankItemForm">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" id="bank_item_action" value="add_item">
                <input type="hidden" name="item_id" id="bank_item_id" value="">

                <div class="modal-header">
                    <h5 class="modal-title" id="bankModalTitle">Thêm câu hỏi vào ngân hàng</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Loại câu hỏi <span class="text-danger">*</span></label>
                        <select name="question_type" id="bank_question_type" class="form-select" required onchange="toggleBankAnswerInputs()">
                            <option value="radio">Radio (Chọn 1 đáp án)</option>
                            <option value="select">Select (Dropdown - Chọn 1)</option>
                            <option value="checkbox">Checkbox (Chọn nhiều đáp án)</option>
                            <option value="matching">Matching (Nối cặp)</option>
                            <option value="input">Input (Điền câu trả lời)</option>
                            <option value="essay">Essay (Tự luận)</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Câu hỏi <span class="text-danger">*</span></label>
                        <textarea name="question_text" id="bank_question_text" class="form-control" rows="3" required></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Hình ảnh câu hỏi</label>
                        <input type="file" name="question_image" id="bank_question_image" class="form-control" accept="image/*">
                        <input type="hidden" name="existing_image" id="bank_existing_image" value="">
                        <div id="bank_current_image_preview" class="mt-2"></div>
                    </div>

                    <div class="row">
                        <div class="col-md-4">
                            <label class="form-label">Điểm số</label>
                            <input type="number" name="points" id="bank_points" class="form-control" value="1" step="0.25" min="0" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Độ khó</label>
                            <select name="difficulty" id="bank_difficulty" class="form-select">
                                <option value="easy">Dễ</option>
                                <option value="medium" selected>Trung bình</option>
                                <option value="hard">Khó</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Thứ tự</label>
                            <input type="number" name="order_index" id="bank_order_index" class="form-control" value="0" min="0">
                        </div>
                    </div>

                    <!-- Radio/Checkbox Answers -->
                    <div id="bank_answers_section" class="mt-3">
                        <label class="form-label">Đáp án</label>
                        <div id="bank_answers_container">
                            <div class="answer-item mb-2 p-2 border rounded">
                                <div class="row align-items-center">
                                    <div class="col-md-1">
                                        <input type="radio" name="correct_answers" value="0" class="form-check-input">
                                    </div>
                                    <div class="col-md-7">
                                        <input type="text" name="answers[]" class="form-control" placeholder="Nhập đáp án...">
                                    </div>
                                    <div class="col-md-3">
                                        <input type="file" name="answer_images[]" class="form-control form-control-sm" accept="image/*">
                                        <input type="hidden" name="existing_answer_images[]" value="">
                                    </div>
                                    <div class="col-md-1">
                                        <button type="button" class="btn btn-sm btn-danger" onclick="this.closest('.answer-item').remove()">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="addBankAnswerField()">
                            <i class="fas fa-plus"></i> Thêm đáp án
                        </button>
                    </div>

                    <!-- Input Answers -->
                    <div id="bank_input_answers_section" class="mt-3" style="display: none;">
                        <label class="form-label">Đáp án đúng (có thể có nhiều)</label>
                        <div id="bank_input_answers_container">
                            <div class="mb-2">
                                <input type="text" name="correct_inputs[]" class="form-control" placeholder="Nhập đáp án đúng...">
                            </div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="addBankInputAnswerField()">
                            <i class="fas fa-plus"></i> Thêm đáp án
                        </button>
                    </div>

                    <!-- Matching Pairs -->
                    <div id="bank_matching_section" class="mt-3" style="display: none;">
                        <label class="form-label">Các cặp nối</label>
                        <div id="bank_matching_container">
                            <div class="matching-pair mb-2 p-2 border rounded">
                                <div class="row align-items-center">
                                    <div class="col-md-5">
                                        <input type="text" name="match_left[]" class="form-control" placeholder="Cột trái (câu hỏi)...">
                                    </div>
                                    <div class="col-md-1 text-center">
                                        <i class="fas fa-arrows-alt-h"></i>
                                    </div>
                                    <div class="col-md-5">
                                        <input type="text" name="match_right[]" class="form-control" placeholder="Cột phải (đáp án)...">
                                    </div>
                                    <div class="col-md-1">
                                        <button type="button" class="btn btn-sm btn-danger" onclick="removeBankPair(this)">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="addBankMatchingPair()">
                            <i class="fas fa-plus"></i> Thêm cặp
                        </button>
                    </div>

                    <div class="mb-3 mt-3">
                        <label class="form-label">Giải thích (tùy chọn)</label>
                        <textarea name="explanation" id="bank_explanation" class="form-control" rows="2"></textarea>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Lưu mục
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Bank modal JS (similar to exams/questions.js but adapted to bank context)
function toggleBankAnswerInputs() {
    const type = document.getElementById('bank_question_type').value;
    const answersSection = document.getElementById('bank_answers_section');
    const inputAnswersSection = document.getElementById('bank_input_answers_section');
    const matchingSection = document.getElementById('bank_matching_section');

    function setFileInputsForItem(item, allow) {
        const fileInput = item.querySelector('input[type="file"]');
        const existingHidden = item.querySelector('input[name="existing_answer_images[]"]');
        if (fileInput) {
            const colWrap = fileInput.closest('[class*="col-md-"]');
            if (colWrap) colWrap.style.display = allow ? '' : 'none';
            fileInput.disabled = !allow;
            if (!allow) fileInput.value = '';
        }
        if (existingHidden) existingHidden.disabled = !allow;
    }

    if (type === 'radio' || type === 'select' || type === 'checkbox') {
        answersSection.style.display = 'block';
        inputAnswersSection.style.display = 'none';
        matchingSection.style.display = 'none';

        const items = Array.from(document.querySelectorAll('#bank_answers_container .answer-item'));
        const isSingle = (type === 'radio' || type === 'select');
        items.forEach((item, index) => {
            const selectorCol = item.querySelector('.col-md-1');
            if (!selectorCol) return;
            const old = selectorCol.querySelector('input');
            const newInput = document.createElement('input');
            newInput.className = 'form-check-input';
            newInput.type = isSingle ? 'radio' : 'checkbox';
            newInput.name = isSingle ? 'correct_answers' : 'correct_answers[]';
            newInput.value = index;
            if (old && old.checked) newInput.checked = true;
            if (old) old.remove();
            selectorCol.prepend(newInput);

            setFileInputsForItem(item, type !== 'select');
        });
    } else if (type === 'input') {
        answersSection.style.display = 'none';
        inputAnswersSection.style.display = 'block';
        matchingSection.style.display = 'none';
    } else if (type === 'matching') {
        answersSection.style.display = 'none';
        inputAnswersSection.style.display = 'none';
        matchingSection.style.display = 'block';
    } else {
        answersSection.style.display = 'none';
        inputAnswersSection.style.display = 'none';
        matchingSection.style.display = 'none';
    }
}

let bankAnswerIndex = 1;
function addBankAnswerField() {
    const type = document.getElementById('bank_question_type').value;
    const container = document.getElementById('bank_answers_container');
    const inputType = type === 'radio' || type === 'select' ? 'radio' : 'checkbox';
    const inputName = type === 'radio' || type === 'select' ? 'correct_answers' : 'correct_answers[]';
    const div = document.createElement('div');
    div.className = 'answer-item mb-2 p-2 border rounded';
    div.innerHTML = `
        <div class="row align-items-center">
            <div class="col-md-1">
                <input type="${inputType}" name="${inputName}" value="${bankAnswerIndex}" class="form-check-input">
            </div>
            <div class="col-md-7">
                <input type="text" name="answers[]" class="form-control" placeholder="Nhập đáp án...">
            </div>
            <div class="col-md-3">
                <input type="file" name="answer_images[]" class="form-control form-control-sm" accept="image/*">
                <input type="hidden" name="existing_answer_images[]" value="">
            </div>
            <div class="col-md-1">
                <button type="button" class="btn btn-sm btn-danger" onclick="this.closest('.answer-item').remove()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>
    `;
    container.appendChild(div);
    bankAnswerIndex++;
    toggleBankAnswerInputs();
}

function addBankInputAnswerField() {
    const container = document.getElementById('bank_input_answers_container');
    const div = document.createElement('div');
    div.className = 'mb-2 input-group';
    div.innerHTML = `
        <input type="text" name="correct_inputs[]" class="form-control" placeholder="Nhập đáp án đúng...">
        <button type="button" class="btn btn-danger" onclick="this.closest('.input-group').remove()">
            <i class="fas fa-times"></i>
        </button>
    `;
    container.appendChild(div);
}

function addBankMatchingPair() {
    const container = document.getElementById('bank_matching_container');
    const wrapper = document.createElement('div');
    wrapper.className = 'matching-pair mb-2 p-2 border rounded';
    wrapper.innerHTML = `
        <div class="row align-items-center">
            <div class="col-md-5">
                <input type="text" name="match_left[]" class="form-control" placeholder="Cột trái (câu hỏi)...">
            </div>
            <div class="col-md-1 text-center">
                <i class="fas fa-arrows-alt-h"></i>
            </div>
            <div class="col-md-5">
                <input type="text" name="match_right[]" class="form-control" placeholder="Cột phải (đáp án)...">
            </div>
            <div class="col-md-1">
                <button type="button" class="btn btn-sm btn-danger" onclick="removeBankPair(this)">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>
    `;
    container.appendChild(wrapper);
}

function removeBankPair(btn) { const item = btn.closest('.matching-pair'); if (item) item.remove(); }

// Edit bank item
function editBankItem(itemId) {
    fetch('get_item.php?item_id=' + encodeURIComponent(itemId), {credentials: 'same-origin'})
        .then(r => r.json()).then(data => {
            if (!data.success) { alert(data.message || 'Không thể tải mục'); return; }
            const q = data.question;
            const answers = data.answers || [];
            document.getElementById('bank_item_id').value = q.id;
            document.getElementById('bank_item_action').value = 'edit_item';
            document.getElementById('bankModalTitle').textContent = 'Sửa mục ngân hàng';
            document.getElementById('bank_question_type').value = q.question_type;
            document.getElementById('bank_question_text').value = q.question_text;
            document.getElementById('bank_points').value = q.points;
            document.getElementById('bank_difficulty').value = q.difficulty;
            document.getElementById('bank_order_index').value = q.order_index || 0;
            document.getElementById('bank_explanation').value = q.explanation || '';
            document.getElementById('bank_existing_image').value = q.question_image || '';
            const preview = document.getElementById('bank_current_image_preview'); preview.innerHTML = '';
            if (q.question_image_url) {
                const img = document.createElement('img'); img.src = q.question_image_url; img.className = 'img-thumbnail'; img.style.maxWidth = '200px'; preview.appendChild(img);
            }

            // Build answers UI
            const container = document.getElementById('bank_answers_container'); container.innerHTML = '';
            bankAnswerIndex = 0;
            const type = q.question_type;
            answers.forEach((a, idx) => {
                const div = document.createElement('div');
                div.className = 'answer-item mb-2 p-2 border rounded';
                const inputType = (type === 'radio' || type === 'select') ? 'radio' : 'checkbox';
                const inputName = (inputType === 'radio') ? 'correct_answers' : 'correct_answers[]';
                const checkedAttr = a.is_correct ? 'checked' : '';
                div.innerHTML = `
                    <div class="row align-items-center">
                        <div class="col-md-1">
                            <input type="${inputType}" name="${inputName}" value="${idx}" class="form-check-input" ${checkedAttr}>
                        </div>
                        <div class="col-md-7">
                            <input type="text" name="answers[]" class="form-control" value="${escapeHtml(a.answer_text)}">
                        </div>
                        <div class="col-md-3">
                            <input type="file" name="answer_images[]" class="form-control form-control-sm" accept="image/*">
                            <input type="hidden" name="existing_answer_images[]" value="${a.answer_image ? escapeHtml(a.answer_image) : ''}">
                            ${a.answer_image_url ? '<div class="mt-1"><img src="' + a.answer_image_url + '" style="max-width:100px" class="img-thumbnail"></div>' : ''}
                        </div>
                        <div class="col-md-1">
                            <button type="button" class="btn btn-sm btn-danger" onclick="this.closest('.answer-item').remove()">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>
                `;
                container.appendChild(div);
                bankAnswerIndex = idx + 1;
            });

            document.getElementById('bank_question_type').value = q.question_type;
            toggleBankAnswerInputs();
            const modalEl = document.getElementById('addBankItemModal');
            const bsModal = new bootstrap.Modal(modalEl); bsModal.show();
        }).catch(err => { console.error(err); alert('Lỗi khi tải mục'); });
}

function escapeHtml(str) { if (!str) return ''; return String(str).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/'/g,"&#39;").replace(/</g,'&lt;').replace(/>/g,'&gt;'); }

// Reset modal when hidden
document.addEventListener('DOMContentLoaded', function() {
    const modal = document.getElementById('addBankItemModal');
    modal.addEventListener('hidden.bs.modal', function () {
        const form = document.getElementById('bankItemForm'); form.reset();
        document.getElementById('bank_item_id').value = '';
        document.getElementById('bank_item_action').value = 'add_item';
        document.getElementById('bankModalTitle').textContent = 'Thêm câu hỏi vào ngân hàng';
        document.getElementById('bank_current_image_preview').innerHTML = '';
        const container = document.getElementById('bank_answers_container');
        container.innerHTML = `
            <div class="answer-item mb-2 p-2 border rounded">
                <div class="row align-items-center">
                    <div class="col-md-1">
                        <input type="radio" name="correct_answers" value="0" class="form-check-input">
                    </div>
                    <div class="col-md-7">
                        <input type="text" name="answers[]" class="form-control" placeholder="Nhập đáp án...">
                    </div>
                    <div class="col-md-3">
                        <input type="file" name="answer_images[]" class="form-control form-control-sm" accept="image/*">
                        <input type="hidden" name="existing_answer_images[]" value="">
                    </div>
                    <div class="col-md-1">
                        <button type="button" class="btn btn-sm btn-danger" onclick="this.closest('.answer-item').remove()">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
            </div>`;
        bankAnswerIndex = 1;
        document.getElementById('bank_question_type').value = 'radio';
        toggleBankAnswerInputs();
    });
});
</script>

<!-- Modal: Import CSV into Bank -->
<div class="modal fade" id="importBankModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" enctype="multipart/form-data">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="import_csv">
                <div class="modal-header">
                    <h5 class="modal-title">Import CSV vào ngân hàng</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted">Định dạng CSV: question_type, question_text, points, difficulty, answer1, answer2, answer3, answer4, correct_answers, explanation</p>
                    <div class="mb-3">
                <label class="form-label">Chọn file CSV</label>
                <input type="file" name="csv_file" class="form-control" accept=".csv" required>
                <div class="form-text mt-2">Bạn có thể tải mẫu CSV tại <a href="sample_import.csv" download>Tải mẫu CSV</a></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-primary">Import</button>
                </div>
            </form>
        </div>
    </div>
</div>
            <!-- Modal: Confirm Delete -->
        <div class="modal fade" id="confirmDeleteModal" tabindex="-1">
            <div class="modal-dialog modal-sm modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Xác nhận xóa</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p>Bạn có chắc muốn xóa mục này? Hành động không thể hoàn tác và sẽ xóa các tệp hình ảnh liên quan.</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="button" id="confirmDeleteBtn" class="btn btn-danger">Xóa</button>
                    </div>
                </div>
            </div>
        </div>

        <script>
        // Hook delete forms to open the modal and submit when confirmed
        document.addEventListener('DOMContentLoaded', function() {
            let formToSubmit = null;
            const deleteModalEl = document.getElementById('confirmDeleteModal');
            const deleteModal = new bootstrap.Modal(deleteModalEl);
            document.querySelectorAll('.delete-bank-item-form, .delete-bank-form').forEach(function(f) {
                f.addEventListener('submit', function(e) {
                    e.preventDefault();
                    formToSubmit = f;
                    deleteModal.show();
                    return false;
                });
            });

            document.getElementById('confirmDeleteBtn').addEventListener('click', function() {
                if (formToSubmit) {
                    // submit normally
                    formToSubmit.submit();
                }
            });
        });
        </script>
