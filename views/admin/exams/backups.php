<?php
/**
 * Backup Manager for Exams
 * Liệt kê các bản backup được tạo dưới uploads/backups và cho phép xóa backup.
 * Khi xóa backup, script cũng sẽ xóa các file ảnh gốc được liệt kê trong backup.json
 */

require_once __DIR__ . '/../../../includes/init.php';
requireRole(['admin', 'teacher']);
require_once __DIR__ . '/../../../models/Exam.php';
$examModel = new Exam($db);

$base = realpath(__DIR__ . '/../../..');
$uploadsDir = $base . '/uploads';
$backupRoot = $uploadsDir . '/backups';

// Use flash messages (header toast) instead of inline $message alerts

// Helper: recursively delete a directory
function rrmdir($dir) {
    if (!is_dir($dir)) return false;
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        if ($item->isDir()) rmdir($item->getRealPath());
        else unlink($item->getRealPath());
    }
    return rmdir($dir);
}

// Handle deletion request (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['backup_name']) && !isset($_POST['restore_action'])) {
    // Log incoming delete request for debugging/audit
    error_log('Backup delete request by user_id=' . ($_SESSION['user_id'] ?? 'null') . ' post_backup_name=' . ($_POST['backup_name'] ?? ''));
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token không hợp lệ');
        redirect('/views/admin/exams/backups.php');
    }

    $name = basename($_POST['backup_name']);
    $target = $backupRoot . '/' . $name;
    if (!is_dir($target)) {
        setFlash('error', 'Backup không tồn tại');
        redirect('/views/admin/exams/backups.php');
    }

    // If teacher, ensure they have permission to delete this backup.
    // Allowed when one of:
    //  - folder name encodes original exam id and teacher has permission on that exam
    //  - backup.json exists and lists this teacher in the teachers array
    //  - backup.json exists and its exam.created_by equals current teacher (covers backups of deleted exams)
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'teacher') {
        $allowed = false;
        $userId = (int)($_SESSION['user_id'] ?? 0);

        // 1) folder name encodes exam_{id}_ timestamp
        if (preg_match('/^exam_(\d+)_/', $name, $m)) {
            $origExamId = (int)$m[1];
            if ($examModel->hasTeacherPermission($origExamId, $userId)) {
                $allowed = true;
            }
        }

        // 2) read backup.json and check teachers list or exam.created_by
        $jsonFileForPerm = $target . '/backup.json';
        if (!$allowed && is_file($jsonFileForPerm)) {
            $bj = @json_decode(@file_get_contents($jsonFileForPerm), true);
            if (is_array($bj)) {
                // teachers array
                if (!empty($bj['teachers']) && is_array($bj['teachers'])) {
                    foreach ($bj['teachers'] as $t) {
                        if (!empty($t['teacher_id']) && (int)$t['teacher_id'] === $userId) {
                            $allowed = true;
                            break;
                        }
                    }
                }

                // exam.created_by
                if (!$allowed && !empty($bj['exam']) && !empty($bj['exam']['created_by']) && (int)$bj['exam']['created_by'] === $userId) {
                    $allowed = true;
                }

                // top-level created_by fallback
                if (!$allowed && !empty($bj['created_by']) && (int)$bj['created_by'] === $userId) {
                    $allowed = true;
                }
            }
        }

        if (!$allowed) {
            setFlash('error', 'Bạn không có quyền xóa backup này');
            redirect('/views/admin/exams/backups.php');
        }
    }

    // Read backup.json
    $jsonFile = $target . '/backup.json';
    if (is_file($jsonFile)) {
        $data = json_decode(file_get_contents($jsonFile), true);
        if ($data) {
            // Delete original images listed there
            $questionsImgDir = $uploadsDir . '/questions';
            $answersImgDir = $uploadsDir . '/answers';

            // Questions
            if (!empty($data['questions'])) {
                foreach ($data['questions'] as $q) {
                    if (!empty($q['question_image'])) {
                        $src = $questionsImgDir . '/' . $q['question_image'];
                        if (is_file($src)) @unlink($src);
                    }
                }
            }

            // Answers
            if (!empty($data['answers']) && is_array($data['answers'])) {
                foreach ($data['answers'] as $qAnswers) {
                    foreach ($qAnswers as $a) {
                        if (!empty($a['answer_image'])) {
                            $src = $answersImgDir . '/' . $a['answer_image'];
                            if (is_file($src)) @unlink($src);
                        }
                    }
                }
            }
        }
    }

    // Finally remove the backup folder itself
    if (rrmdir($target)) {
        setFlash('success', 'Đã xóa backup và các file liên quan');
    } else {
        setFlash('error', 'Không thể xóa thư mục backup (quyền truy cập?)');
    }
    redirect('/views/admin/exams/backups.php');
}

// Instantiate exam model to check teacher permissions
$examModel = new Exam($db);

$backups = [];
if (is_dir($backupRoot)) {
    $dir = new DirectoryIterator($backupRoot);
    foreach ($dir as $file) {
        if ($file->isDot()) continue;
        if ($file->isDir()) {
            $bpath = $file->getRealPath();
            $bname = $file->getFilename();
            $item = [
                'name' => $bname,
                'mtime' => $file->getMTime(),
                'path' => $bpath,
                'exam_id' => null,
                'exam_title' => null,
            ];

            // Try to parse exam id from folder name exam_{id}_timestamp
            if (preg_match('/^exam_(\d+)_/', $bname, $m)) {
                $item['exam_id'] = (int)$m[1];
            }

            // Try to read backup.json for metadata (title, exam id, teachers)
            $jsonFile = $bpath . '/backup.json';
            if (is_file($jsonFile)) {
                $json = @file_get_contents($jsonFile);
                $data = @json_decode($json, true);
                if (is_array($data)) {
                    if (empty($item['exam_title']) && !empty($data['exam']['title'])) {
                        $item['exam_title'] = $data['exam']['title'];
                    }
                    // If exam_id not parsed from folder name, try from JSON
                    if (empty($item['exam_id']) && !empty($data['exam']['id'])) {
                        $item['exam_id'] = (int)$data['exam']['id'];
                    }
                    // store raw backup json for later optional checks
                    $item['backup_json'] = $data;
                }
            }

            $backups[] = $item;
        }
    }
    usort($backups, function($a, $b){ return $b['mtime'] - $a['mtime']; });
}

// If current user is a teacher, filter backups to only those belonging to exams
// the teacher created or is assigned to. For non-standard folders, we will
// additionally check backup.json (if present) to see if the teacher is listed.
$isTeacher = isset($_SESSION['role']) && $_SESSION['role'] === 'teacher';
$allowedExamIds = [];
if ($isTeacher) {
    $userId = $_SESSION['user_id'];
    $teacherExams = $examModel->getByTeacher($userId, null, 1000, 0);
    foreach ($teacherExams as $e) {
        $allowedExamIds[] = (int)$e['id'];
    }

    // Filter backups in-place: allow if exam_id is in allowed list OR backup.json lists the teacher
    // Also allow if backup.json indicates the exam was created by this teacher (covers backups for deleted exams)
    $backups = array_filter($backups, function($b) use ($allowedExamIds, $userId) {
        // exam id match
        if (!empty($b['exam_id']) && in_array($b['exam_id'], $allowedExamIds, true)) {
            return true;
        }

        // backup_json object (already parsed earlier)
        if (!empty($b['backup_json']) && is_array($b['backup_json'])) {
            $bj = $b['backup_json'];

            // teachers list
            if (!empty($bj['teachers']) && is_array($bj['teachers'])) {
                foreach ($bj['teachers'] as $t) {
                    if (!empty($t['teacher_id']) && (int)$t['teacher_id'] === (int)$userId) return true;
                }
            }

            // exam.created_by
            if (!empty($bj['exam']) && !empty($bj['exam']['created_by']) && (int)$bj['exam']['created_by'] === (int)$userId) {
                return true;
            }

            // top-level created_by fallback
            if (!empty($bj['created_by']) && (int)$bj['created_by'] === (int)$userId) {
                return true;
            }
        }

        return false;
    });
    // Re-index and keep ordering
    $backups = array_values($backups);
}

$title = 'Quản lý backup đề thi';
include __DIR__ . '/../../layouts/header.php';
?>
<div class="container-fluid">
    <div class="row">
        <?php
            // Include role-appropriate sidebar: use teacher sidebar when
            // a teacher views this admin page so the left navigation stays
            // consistent with the rest of the teacher UI.
            if (isset($_SESSION['role']) && $_SESSION['role'] === 'teacher') {
                include __DIR__ . '/../../teacher/_sidebar.php';
            } else {
                include __DIR__ . '/../_sidebar.php';
            }
        ?>

        <main class="col-md-10 ms-sm-auto px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-folder-open"></i> Quản lý backup đề thi</h1>
            </div>

            <!-- Flash toast in header will show messages -->

            <?php if (empty($backups)) { ?>
                <p>Chưa có backup nào.</p>
            <?php } else { ?>
                <div class="card shadow">
                    <div class="card-body">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Thư mục</th>
                                    <th>Tên đề thi</th>
                                    <th>Thời gian</th>
                                    <th>Hành động</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $userId = $_SESSION['user_id'] ?? null; foreach ($backups as $b) { 
                                    $safeName = htmlspecialchars($b['name']);
                                    $formIdDel = 'delete_' . md5($b['name']);
                                    $formIdRestore = 'restore_' . md5($b['name']);
                                    $examTitle = !empty($b['exam_title']) ? $b['exam_title'] : ( !empty($b['backup_json']['exam']['title']) ? $b['backup_json']['exam']['title'] : null );
                                ?>
                                <tr>
                                    <td><?php echo $safeName; ?></td>
                                    <td><?php echo htmlspecialchars($examTitle ?? '(không có tiêu đề)'); ?></td>
                                    <td><?php echo date('Y-m-d H:i:s', $b['mtime']); ?></td>
                                    <td>
                                        <?php
                                            // Determine whether current user can delete or restore this backup
                                            $canDelete = true;
                                            $canRestore = true;
                                            if ($isTeacher) {
                                                $canDelete = false; // default deny for teachers unless they are creator
                                                $canRestore = false; // default deny until proven allowed
                                                $uid = (int)$userId;

                                                // check backup_json if present
                                                $bj = !empty($b['backup_json']) && is_array($b['backup_json']) ? $b['backup_json'] : null;
                                                // Delete allowed if backup was created by this teacher (top-level or exam.created_by)
                                                if ($bj) {
                                                    if (!empty($bj['created_by']) && (int)$bj['created_by'] === $uid) {
                                                        $canDelete = true;
                                                    }
                                                    if (!$canDelete && !empty($bj['exam']) && !empty($bj['exam']['created_by']) && (int)$bj['exam']['created_by'] === $uid) {
                                                        $canDelete = true;
                                                    }
                                                }

                                                // Also allow delete if original exam (if present) was created by this teacher
                                                if (!$canDelete && !empty($b['exam_id'])) {
                                                    $origExam = $examModel->findById($b['exam_id']);
                                                    if ($origExam && !empty($origExam['created_by']) && (int)$origExam['created_by'] === $uid) {
                                                        $canDelete = true;
                                                    }
                                                }

                                                // Restore policy: teachers can restore only if they are allowed to delete
                                                // (i.e. they are the creator of the backup or the original exam). Do not
                                                // allow restore just because they are assigned to the exam by admin.
                                                $canRestore = $canDelete;
                                            }

                                            // Render delete form only if allowed
                                            if ($canDelete) {
                                        ?>
                                        <form id="<?php echo $formIdDel; ?>" method="POST" style="display:inline">
                                            <?php echo csrfField(); ?>
                                            <input type="hidden" name="backup_name" value="<?php echo htmlspecialchars($b['name'], ENT_QUOTES); ?>">
                                            <button class="btn btn-danger btn-sm" type="button" data-confirm="Xóa backup sẽ xóa cả file ảnh gốc đã liệt kê trong backup. Bạn có chắc muốn xóa?" data-confirm-form="#<?php echo $formIdDel; ?>">Xóa backup & xóa file ảnh gốc</button>
                                        </form>
                                        <?php } ?>

                                        <?php if (!$isTeacher || $canRestore) { ?>
                                        <form id="<?php echo $formIdRestore; ?>" method="POST" action="restore.php" style="display:inline">
                                            <?php echo csrfField(); ?>
                                            <input type="hidden" name="backup_name" value="<?php echo htmlspecialchars($b['name'], ENT_QUOTES); ?>">
                                            <button class="btn btn-success btn-sm" type="button" data-confirm="Khôi phục backup sẽ tạo lại đề thi và câu hỏi từ backup. Bạn có chắc?" data-confirm-form="#<?php echo $formIdRestore; ?>">Khôi phục</button>
                                        </form>
                                        <?php } ?>

                                        <?php
                                            $jsonPath = $b['path'] . '/backup.json';
                                            if (is_file($jsonPath)) {
                                                $jsonUrl = APP_URL . '/uploads/backups/' . rawurlencode($b['name']) . '/backup.json';
                                                echo '<a class="btn btn-secondary btn-sm" href="' . htmlspecialchars($jsonUrl) . '" target="_blank">Mở (JSON)</a>';
                                            } else {
                                                $folderUrl = APP_URL . '/uploads/backups/' . rawurlencode($b['name']);
                                                echo '<a class="btn btn-secondary btn-sm" href="' . htmlspecialchars($folderUrl) . '" target="_blank">Mở</a>';
                                            }
                                        ?>
                                    </td>
                                </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php } ?>
        </main>
    </div>
</div>

<?php include __DIR__ . '/../../layouts/footer.php'; ?>
