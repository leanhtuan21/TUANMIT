<?php
/**
 * Student Exam History
 */

require_once __DIR__ . '/../../includes/init.php';
requireRole('student');

require_once __DIR__ . '/../../models/Submission.php';
$submissionModel = new Submission($db);

// Pagination params
$perPage = 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $perPage;

// Get total count
$countStmt = $db->prepare("SELECT COUNT(*) as cnt FROM submissions WHERE user_id = :user_id");
$countStmt->execute([':user_id' => $_SESSION['user_id']]);
$totalRow = $countStmt->fetch();
$totalSubmissions = $totalRow ? (int)$totalRow['cnt'] : 0;

$submissions = $submissionModel->getByUser($_SESSION['user_id'], $perPage, $offset);

$title = 'Lịch sử thi';
include __DIR__ . '/../layouts/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <!-- Sidebar -->
    <?php include __DIR__ . '/../_sidebar.php'; ?>

        <main class="col-md-10 ms-sm-auto px-md-4">
            <div class="container mt-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h3><i class="fas fa-history"></i> Lịch sử thi</h3>
                    <div class="d-flex gap-2">
                        <input type="text" name="history_search" class="form-control form-control-sm" placeholder="Tìm kiếm lịch sử..." data-client-search-target="#history-table tbody" data-client-search-mode="table">
                        <a href="<?php echo APP_URL; ?>/views/student/dashboard.php" class="btn btn-outline-secondary"><i class="fas fa-arrow-left"></i> Trang chủ</a>
                    </div>
                </div>

    <?php if (empty($submissions)) { ?>
        <div class="alert alert-info">Bạn chưa có bài thi nào.</div>
    <?php } else { ?>
        <!-- slider removed: history list navigation handled by table pagination or natural scroll -->
        <div class="table-responsive">
            <table id="history-table" class="table table-hover">
                <thead>
                    <tr>
                        <th>Đề thi</th>
                        <th>Bắt đầu</th>
                        <th>Trạng thái</th>
                        <th>Điểm</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($submissions as $s) { 
                        // searchable text: exam title, start_time, status
                        $searchable = strtolower(trim(($s['exam_title'] ?? '') . ' ' . (formatDateTime($s['start_time']) ?? '') . ' ' . ($s['status'] ?? '')));
                    ?>
                    <tr data-search="<?php echo htmlspecialchars($searchable); ?>">
                        <td><?php echo htmlspecialchars($s['exam_title']); ?></td>
                        <td><?php echo formatDateTime($s['start_time']); ?></td>
                        <td>
                            <?php
                            $statusBadges = [
                                'in_progress' => 'warning',
                                'submitted' => 'info',
                                'graded' => 'success'
                            ];
                            $badge = $statusBadges[$s['status']] ?? 'secondary';
                            ?>
                            <span class="badge bg-<?php echo $badge; ?>"><?php echo ucfirst($s['status']); ?></span>
                        </td>
                        <td>
                            <?php if ($s['status'] === 'graded') { ?>
                                <strong class="<?php echo $s['score'] >= 50 ? 'text-success' : 'text-danger'; ?>"><?php echo number_format($s['score'], 2); ?></strong>
                            <?php } else { ?>
                                <span class="text-muted">-</span>
                            <?php } ?>
                        </td>
                        <td class="text-end">
                            <?php if ($s['status'] === 'graded') { ?>
                                <a class="btn btn-sm btn-info" href="exams/result.php?submission_id=<?php echo $s['id']; ?>"><i class="fas fa-eye"></i> Xem</a>
                            <?php } elseif ($s['status'] === 'in_progress') { ?>
                                <a class="btn btn-sm btn-warning" href="exams/take.php?id=<?php echo $s['exam_id']; ?>&submission_id=<?php echo $s['id']; ?>"><i class="fas fa-play"></i> Tiếp tục</a>
                            <?php } ?>
                        </td>
                    </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    <?php } ?>
    
    <?php if ($totalSubmissions > $perPage) { 
        $totalPages = (int)ceil($totalSubmissions / $perPage);
    ?>
    <div class="d-flex justify-content-between align-items-center mt-3">
        <div>
            <small class="text-muted">Hiển thị trang <?php echo $page; ?> / <?php echo $totalPages; ?> — Tổng <?php echo $totalSubmissions; ?> bản ghi</small>
        </div>
        <div>
            <nav aria-label="Page navigation">
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo max(1, $page - 1); ?>">&laquo; Prev</a>
                    </li>
                    <li class="page-item <?php echo $page >= $totalPages ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo min($totalPages, $page + 1); ?>">Next &raquo;</a>
                    </li>
                </ul>
            </nav>
        </div>
    </div>
    <?php } ?>
            </div>
        </main>
    </div>
</div>

<?php include __DIR__ . '/../layouts/footer.php'; ?>
