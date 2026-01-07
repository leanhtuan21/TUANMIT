<?php
/**
 * Import items into Question Bank from CSV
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

// Permission: only owner or admin can import
if ($currentUser['role'] !== 'admin' && $bank['owner_id'] != $currentUser['id']) {
    setFlash('error', 'Bạn không có quyền import vào ngân hàng này');
    redirect('/views/admin/question_banks/index.php');
}

$success = '';
$error = '';
$results = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['csv_file'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Token không hợp lệ';
    } else {
        $file = $_FILES['csv_file'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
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
                        } else {
                            $results[] = "Dòng $row: Lỗi khi thêm";
                            $errCount++;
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

$title = 'Import vào ngân hàng: ' . htmlspecialchars($bank['name']);
include __DIR__ . '/../../layouts/header.php';
?>
<div class="container-fluid">
    <div class="row">
        <?php include __DIR__ . '/../_sidebar.php'; ?>
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">Import câu hỏi vào ngân hàng</h1>
                <p class="text-muted"><?php echo htmlspecialchars($bank['name']); ?></p>
            </div>

            <?php if ($success) { ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php } ?>
            <?php if ($error) { ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php } ?>

            <?php if (!empty($results)) { ?>
                <div class="card mb-3"><div class="card-body" style="max-height:300px;overflow:auto;">
                    <?php foreach ($results as $r) { echo '<div>' . htmlspecialchars($r) . '</div>'; } ?>
                </div></div>
            <?php } ?>

            <div class="card shadow">
                <div class="card-body">
                    <form method="POST" enctype="multipart/form-data">
                        <?php echo csrfField(); ?>
                        <div class="mb-3">
                            <label class="form-label">Chọn file CSV</label>
                            <input type="file" name="csv_file" class="form-control" accept=".csv" required>
                        </div>
                        <button class="btn btn-primary" type="submit"><i class="fas fa-file-import"></i> Import</button>
                        <a class="btn btn-secondary ms-2" href="view.php?id=<?php echo $id; ?>">Quay lại</a>
                    </form>
                </div>
            </div>
        </main>
    </div>
</div>
<?php include __DIR__ . '/../../layouts/footer.php'; ?>
