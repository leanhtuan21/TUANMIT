<?php
require_once __DIR__ . '/../../includes/init.php';
requireLogin();
requireRole(['admin','teacher']);

require_once __DIR__ . '/../../models/Exam.php';

$examModel = new Exam($db);
$isTeacher = $_SESSION['role'] === 'teacher';
$userId = $_SESSION['user_id'];

// Basic filters
$exam_id = isset($_GET['exam_id']) ? (int)$_GET['exam_id'] : 0;
$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';

// Exams for filter - based on role
if ($isTeacher) {
    // Teacher sees only their exams (created or assigned)
    $exams = $examModel->getByTeacher($userId);
    $examIds = array_column($exams, 'id');
    
    // If filtering by specific exam, check permission
    if ($exam_id > 0 && !in_array($exam_id, $examIds)) {
        die("Bạn không có quyền xem thống kê đề thi này");
    }
} else {
    // Admin sees all exams
    $examsData = $db->query("SELECT id, title FROM exams ORDER BY created_at DESC")->fetchAll();
    $exams = $examsData;
    $examIds = array_column($exams, 'id');
}

// Build where
$where = [];
$params = [];

// Filter by teacher's exams if not admin
if ($isTeacher && !empty($examIds)) {
    $placeholders = implode(',', array_fill(0, count($examIds), '?'));
    $where[] = "s.exam_id IN ($placeholders)";
    foreach ($examIds as $id) {
        $params[] = $id;
    }
}

if ($exam_id > 0) { 
    $where[] = 's.exam_id = ?'; 
    $params[] = $exam_id; 
}
if ($from) { 
    $where[] = 's.submit_time >= ?'; 
    $params[] = $from . ' 00:00:00'; 
}
if ($to) { 
    $where[] = 's.submit_time <= ?'; 
    $params[] = $to . ' 23:59:59'; 
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// Aggregate
$sql = "SELECT e.title, s.exam_id,
        COUNT(*) as total_submissions,
        AVG(s.score) as avg_score,
        MAX(s.score) as max_score,
        MIN(s.score) as min_score,
        SUM(CASE WHEN s.score >= e.pass_score THEN 1 ELSE 0 END) as pass_count,
        COUNT(DISTINCT s.user_id) as unique_students
        FROM submissions s
        JOIN exams e ON e.id = s.exam_id
        $whereSql
        GROUP BY s.exam_id, e.title
        ORDER BY total_submissions DESC";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// CSV export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=statistics_' . date('Y-m-d') . '.csv');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM
    fputcsv($out, ['Đề thi', 'Tổng bài làm', 'Điểm TB', 'Điểm cao nhất', 'Điểm thấp nhất', 'Số đậu', 'Học sinh']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['title'], 
            (int)$r['total_submissions'], 
            round($r['avg_score'], 2), 
            round($r['max_score'], 2),
            round($r['min_score'], 2),
            (int)$r['pass_count'],
            (int)$r['unique_students']
        ]);
    }
    fclose($out);
    exit;
}

$title = 'Thống kê';
include __DIR__ . '/../layouts/header.php';
?>

<div class="container-fluid">
  <div class="row">
  <?php include __DIR__ . '/../_sidebar.php'; ?>
    <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
      <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
        <h1 class="h2">
          <i class="fas fa-chart-bar"></i> Thống kê 
          <?php if ($isTeacher) { ?>
            <small class="text-muted">(Đề thi của tôi)</small>
          <?php } ?>
        </h1>
        <div>
          <a class="btn btn-outline-secondary" href="?<?php echo http_build_query(array_merge($_GET,['export'=>'csv'])); ?>">
            <i class="fas fa-file-csv"></i> Xuất CSV
          </a>
        </div>
      </div>

      <?php if (empty($rows)) { ?>
      <div class="alert alert-info">
        <i class="fas fa-info-circle"></i> 
        <?php if ($isTeacher) { ?>
          Chưa có dữ liệu thống kê cho các đề thi của bạn.
        <?php } else { ?>
          Chưa có dữ liệu thống kê. Hãy tạo đề thi và chờ học sinh làm bài.
        <?php } ?>
      </div>
      <?php } ?>

      <div class="card mb-3">
        <div class="card-body">
          <form class="row g-3" method="GET">
            <div class="col-md-4 mb-3">
              <label class="form-label">Bài thi</label>
              <select class="form-select" name="exam_id" onchange="this.form.submit()">
                <option value="0">Tất cả</option>
                <?php foreach ($exams as $ex) { ?>
                  <option value="<?php echo $ex['id']; ?>" <?php echo $exam_id==$ex['id']?'selected':''; ?>>
                    <?php echo htmlspecialchars($ex['title']); ?>
                  </option>
                <?php } ?>
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label">Từ ngày</label>
              <input type="date" name="from" class="form-control" value="<?php echo htmlspecialchars($from); ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label">Đến ngày</label>
              <input type="date" name="to" class="form-control" value="<?php echo htmlspecialchars($to); ?>">
            </div>
            <div class="col-md-2 d-flex align-items-end mb-3">
              <button type="submit" class="btn btn-primary">Lọc</button>
            </div>
      <div class="row">
        <div class="col-lg-6">
          <div class="card mb-3">
            <div class="card-header"><i class="fas fa-chart-column"></i> Số bài nộp theo đề thi</div>
            <div class="card-body">
              <?php if (!empty($rows)) { ?>
              <canvas id="submissionsChart" height="200"></canvas>
              <?php } else { ?>
              <p class="text-muted text-center py-4">Chưa có dữ liệu</p>
              <?php } ?>
            </div>
          </div>
        </div>
        <div class="col-lg-6">
          <div class="card mb-3">
            <div class="card-header"><i class="fas fa-chart-pie"></i> Tỷ lệ đậu/rớt</div>
            <div class="card-body">
              <?php if (!empty($rows)) { ?>
              <canvas id="passRateChart" height="200"></canvas>
              <?php } else { ?>
              <p class="text-muted text-center py-4">Chưa có dữ liệu</p>
              <?php } ?>
            </div>
          </div>
        </div>
      </div>
      
      <!-- Detailed Statistics Table -->
  <?php if (!empty($rows)) { ?>
      <div class="card">
        <div class="card-header">
          <i class="fas fa-table"></i> Chi tiết thống kê
        </div>
        <div class="card-body">
          <div class="table-responsive">
            <table class="table table-hover">
              <thead>
                <tr>
                  <th>Đề thi</th>
                  <th>Tổng bài làm</th>
                  <th>Học sinh</th>
                  <th>Điểm TB</th>
                  <th>Cao nhất</th>
                  <th>Thấp nhất</th>
                  <th>Số đậu</th>
                  <th>Tỷ lệ đậu</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($rows as $row) { ?>
                <tr>
                  <td><strong><?php echo htmlspecialchars($row['title']); ?></strong></td>
                  <td><?php echo number_format($row['total_submissions']); ?></td>
                  <td><?php echo number_format($row['unique_students']); ?></td>
                  <td><?php echo number_format($row['avg_score'], 2); ?></td>
                  <td><span class="badge bg-success"><?php echo number_format($row['max_score'], 2); ?></span></td>
                  <td><span class="badge bg-danger"><?php echo number_format($row['min_score'], 2); ?></span></td>
                  <td><?php echo number_format($row['pass_count']); ?></td>
                  <td>
                    <?php 
                    $passRate = $row['total_submissions'] > 0 ? ($row['pass_count'] / $row['total_submissions'] * 100) : 0;
                    $badgeClass = $passRate >= 70 ? 'success' : ($passRate >= 50 ? 'warning' : 'danger');
                    ?>
                    <span class="badge bg-<?php echo $badgeClass; ?>">
                      <?php echo number_format($passRate, 1); ?>%
                    </span>
                  </td>
                </tr>
                <?php } ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
  <?php } ?>
    </main>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
<?php if (!empty($rows)) { ?>
const dataRows = <?php echo json_encode($rows); ?>;
const labels = dataRows.map(r => r.title.length > 30 ? r.title.substring(0, 30) + '...' : r.title);
const totals = dataRows.map(r => Number(r.total_submissions));
const passCounts = dataRows.map(r => Number(r.pass_count));
const failCounts = totals.map((t,i) => t - passCounts[i]);

new Chart(document.getElementById('submissionsChart'), {
  type: 'bar',
  data: { 
    labels, 
    datasets: [{ 
      label: 'Bài nộp', 
      data: totals, 
      backgroundColor: '#0d6efd' 
    }] 
  },
  options: {
    responsive: true,
    maintainAspectRatio: true,
    plugins: {
      legend: { display: false }
    }
  }
});

const totalPass = passCounts.reduce((a,b)=>a+b,0);
const totalFail = failCounts.reduce((a,b)=>a+b,0);

new Chart(document.getElementById('passRateChart'), {
  type: 'pie',
  data: { 
    labels: ['Đậu','Rớt'], 
    datasets: [{ 
      data: [totalPass, totalFail], 
      backgroundColor: ['#198754','#dc3545'] 
    }] 
  },
  options: {
    responsive: true,
    maintainAspectRatio: true,
    plugins: {
      legend: { position: 'bottom' },
      tooltip: {
        callbacks: {
          label: function(context) {
            const total = totalPass + totalFail;
            const percentage = total > 0 ? ((context.parsed / total) * 100).toFixed(1) : 0;
            return context.label + ': ' + context.parsed + ' (' + percentage + '%)';
          }
        }
      }
    }
  }
});
<?php } ?>
</script>

<?php include __DIR__ . '/../layouts/footer.php'; ?>
