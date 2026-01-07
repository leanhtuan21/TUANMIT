<?php
/**
 * User Management
 * Quản lý người dùng (Admin only)
 */

require_once __DIR__ . '/../../../includes/init.php';
requireLogin();
// Allow admins and teachers to view this page; administrative actions remain admin-only
requireRole(['admin','teacher']);

require_once __DIR__ . '/../../../models/User.php';
$userModel = new User($db);

$success = '';
$error = '';

// Convenience flag: is current user an admin?
$isAdmin = hasRole('admin');

// Handle DELETE
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $user_id = (int)$_GET['id'];
    
    // Only admins may delete users
    if (!$isAdmin) {
        $error = 'Bạn không có quyền xóa người dùng';
    } else {
    // Prevent deleting self
    if ($user_id == $_SESSION['user_id']) {
        $error = 'Không thể xóa tài khoản của chính mình';
    } else {
        if ($userModel->delete($user_id)) {
            $success = 'Đã xóa người dùng';
        } else {
            $error = 'Không thể xóa người dùng';
        }
    }
    }
}

// Handle ADD/EDIT
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Only admins may create/update users
    if (!$isAdmin) {
        $error = 'Bạn không có quyền thực hiện hành động này';
    } elseif (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Token không hợp lệ';
    } else {
        $user_id = (int)($_POST['user_id'] ?? 0);
        $isEdit = $user_id > 0;
        
        $username = sanitize($_POST['username']);
        $email = sanitize($_POST['email']);
        $full_name = sanitize($_POST['full_name']);
        $role = sanitize($_POST['role']);
        $status = sanitize($_POST['status'] ?? 'active');
        $password = $_POST['password'] ?? '';
        
        // Validation
        if (empty($username) || empty($email) || empty($full_name) || empty($role)) {
            $error = 'Vui lòng điền đầy đủ thông tin';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Email không hợp lệ';
        } elseif (!$isEdit && empty($password)) {
            $error = 'Vui lòng nhập mật khẩu';
        } else {
            // Check username exists
            if ($userModel->usernameExists($username, $isEdit ? $user_id : null)) {
                $error = 'Tên đăng nhập đã tồn tại';
            } elseif ($userModel->emailExists($email, $isEdit ? $user_id : null)) {
                $error = 'Email đã tồn tại';
            } else {
                $data = [
                    'username' => $username,
                    'email' => $email,
                    'full_name' => $full_name,
                    'role' => $role,
                    'status' => $status
                ];
                
                if (!empty($password)) {
                    $data['password'] = $password;
                }
                
                if ($isEdit) {
                    if ($userModel->update($user_id, $data)) {
                        $success = 'Cập nhật người dùng thành công';
                    } else {
                        $error = 'Không thể cập nhật người dùng';
                    }
                } else {
                    if ($userModel->create($data)) {
                        $success = 'Thêm người dùng thành công';
                    } else {
                        $error = 'Không thể thêm người dùng';
                    }
                }
            }
        }
    }
}

// Get filter parameters
$role = isset($_GET['role']) ? sanitize($_GET['role']) : null;
$status = isset($_GET['status']) ? sanitize($_GET['status']) : null;
$search = isset($_GET['search']) ? sanitize($_GET['search']) : null;

// Build a dynamic list of roles present in the system so the UI works for any role values
try {
    $roleStmt = $db->query("SELECT DISTINCT role FROM users ORDER BY role");
    $availableRoles = $roleStmt ? $roleStmt->fetchAll(PDO::FETCH_COLUMN) : [];
} catch (Exception $e) {
    $availableRoles = ['student', 'teacher', 'admin']; // fallback
}

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// Build query
$where = [];
$params = [];

if ($role) {
    $where[] = "role = :role";
    $params[':role'] = $role;
}

if ($status) {
    $where[] = "status = :status";
    $params[':status'] = $status;
}

if ($search) {
    // Use distinct placeholders for each LIKE so PDO drivers that don't support
    // reusing named parameters won't fail with "Invalid parameter number".
    $where[] = "(username LIKE :search_username OR full_name LIKE :search_fullname OR email LIKE :search_email)";
    $like = "%$search%";
    $params[':search_username'] = $like;
    $params[':search_fullname'] = $like;
    $params[':search_email'] = $like;
}

$whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

// Get users
$sql = "SELECT u.*,
        (SELECT COUNT(*) FROM submissions WHERE user_id = u.id) as submission_count,
        (SELECT COUNT(*) FROM exams WHERE created_by = u.id) as exam_count
        FROM users u
        $whereClause
        ORDER BY u.created_at DESC
        LIMIT :limit OFFSET :offset";

$stmt = $db->prepare($sql);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$users = $stmt->fetchAll();

// Get total count
$countSql = "SELECT COUNT(*) as total FROM users u $whereClause";
$stmt = $db->prepare($countSql);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$totalUsers = $stmt->fetch()['total'];

$pagination = paginate($totalUsers, $page, $limit);

// Get statistics
$stats = [];

// Total users by role
$sql = "SELECT role, COUNT(*) as count FROM users GROUP BY role";
$stmt = $db->query($sql);
$stats['by_role'] = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

// Total active/inactive
$sql = "SELECT status, COUNT(*) as count FROM users GROUP BY status";
$stmt = $db->query($sql);
$stats['by_status'] = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$title = 'Quản lý người dùng';
include __DIR__ . '/../../layouts/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <!-- Sidebar -->
    <?php include __DIR__ . '/../../_sidebar.php'; ?>
        
        <!-- Main Content -->
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">
                    <i class="fas fa-users"></i> Quản lý người dùng
                </h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                    <?php if ($isAdmin) { ?>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#userModal" onclick="resetUserForm()">
                        <i class="fas fa-plus"></i> Thêm người dùng
                    </button>
                    <?php } ?>
                </div>
            </div>
            
            <!-- Statistics -->
            <div class="row mb-4">
                <div class="col-12 col-md-3 mb-3">
                    <div class="card border-primary">
                        <div class="card-body text-center">
                            <h3 class="text-primary"><?php echo $totalUsers; ?></h3>
                            <p class="text-muted mb-0">Tổng người dùng</p>
                        </div>
                    </div>
                </div>

                <?php
                // Show a card per role dynamically (uses stats from $stats['by_role'])
                $badgeClasses = [
                    'admin' => 'danger',
                    'teacher' => 'warning',
                    'student' => 'success'
                ];

                // If availableRoles is empty, fall back to common roles
                if (empty($availableRoles)) {
                    $availableRoles = ['admin', 'teacher', 'student'];
                }

                foreach ($availableRoles as $r) {
                    $count = $stats['by_role'][$r] ?? 0;
                    $badgeClass = $badgeClasses[$r] ?? 'secondary';
                    $label = ucfirst($r);
                    ?>
                    <div class="col-12 col-md-3 mb-3">
                        <div class="card border-<?php echo $badgeClass; ?>">
                            <div class="card-body text-center">
                                <h3 class="text-<?php echo $badgeClass; ?>"><?php echo $count; ?></h3>
                                <p class="text-muted mb-0"><?php echo htmlspecialchars($label); ?></p>
                            </div>
                        </div>
                    </div>
                    <?php
                }
                ?>
            </div>
            
            <?php if ($success) { ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php } ?>
            
            <?php if ($error) { ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php } ?>
            
            <!-- Filters -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Vai trò</label>
                            <select name="role" class="form-select" onchange="this.form.submit()">
                                <option value="">Tất cả vai trò</option>
                                <?php foreach ($availableRoles as $rOpt) {
                                    $sel = ($role === $rOpt) ? 'selected' : '';
                                    $label = ucfirst($rOpt);
                                ?>
                                    <option value="<?php echo htmlspecialchars($rOpt); ?>" <?php echo $sel; ?>><?php echo htmlspecialchars($label); ?></option>
                                <?php } ?>
                            </select>
                        </div>
                        
                        <div class="col-md-3">
                            <label class="form-label">Trạng thái</label>
                            <select name="status" class="form-select" onchange="this.form.submit()">
                                <option value="">Tất cả trạng thái</option>
                                <option value="active" <?php echo $status === 'active' ? 'selected' : ''; ?>>Hoạt động</option>
                                <option value="inactive" <?php echo $status === 'inactive' ? 'selected' : ''; ?>>Vô hiệu hóa</option>
                            </select>
                        </div>
                        
                        <div class="col-md-4">
                            <label class="form-label">Tìm kiếm</label>
                            <input type="text" name="search" class="form-control" placeholder="Tên, email, username..." value="<?php echo htmlspecialchars($search ?? ''); ?>" data-client-search-target=".table tbody" data-client-search-mode="table">
                        </div>
                        
                        <div class="col-md-2">
                            <label class="form-label">&nbsp;</label>
                            <div>
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fas fa-search"></i> Tìm
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Users Table -->
            <div class="card shadow">
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Tên đăng nhập</th>
                                    <th>Họ tên</th>
                                    <th>Email</th>
                                    <th>Vai trò</th>
                                    <th>Trạng thái</th>
                                    <th>Đăng nhập cuối</th>
                                    <th>Thao tác</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($users)) { ?>
                                <tr>
                                    <td colspan="8" class="text-center py-4">
                                        <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                        <p class="text-muted">Không tìm thấy người dùng nào</p>
                                    </td>
                                </tr>
                                <?php } else { ?>
                                <?php foreach ($users as $user) { ?>
                                <tr>
                                    <td><?php echo $user['id']; ?></td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($user['username']); ?></strong>
                                        <?php if ($user['id'] == $_SESSION['user_id']) { ?>
                                            <span class="badge bg-info">Bạn</span>
                                        <?php } ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($user['full_name']); ?></td>
                                    <td><?php echo $isAdmin ? htmlspecialchars($user['email']) : htmlspecialchars(mask_email($user['email'] ?? '')); ?></td>
                                    <td>
                                        <?php
                                        $roleBadges = [
                                            'admin' => 'danger',
                                            'teacher' => 'warning',
                                            'student' => 'success'
                                        ];
                                        $roleNames = [
                                            'admin' => 'Admin',
                                            'teacher' => 'Giáo viên',
                                            'student' => 'Học sinh'
                                        ];
                                        ?>
                                        <span class="badge bg-<?php echo $roleBadges[$user['role']] ?? 'secondary'; ?>">
                                            <?php echo $roleNames[$user['role']] ?? ucfirst($user['role']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($user['status'] === 'active') { ?>
                                                <span class="badge bg-success">Hoạt động</span>
                                            <?php } else { ?>
                                                <span class="badge bg-secondary">Vô hiệu hóa</span>
                                            <?php } ?>
                                    </td>
                                    <td>
                                        <?php if ($user['last_login']) { ?>
                                            <small><?php echo date('d/m/Y H:i', strtotime($user['last_login'])); ?></small>
                                        <?php } else { ?>
                                            <span class="text-muted">Chưa đăng nhập</span>
                                        <?php } ?>
                                    </td>
                                    <td>
                                        <div class="btn-group btn-group-sm">
                                            <?php if ($isAdmin) { ?>
                                            <button class="btn btn-info" onclick="editUser(<?php echo htmlspecialchars(json_encode($user)); ?>)" title="Sửa">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <?php if ($user['id'] != $_SESSION['user_id']) { ?>
                                                <a href="?action=delete&id=<?php echo $user['id']; ?>" 
                                                    class="btn btn-danger"
                                                    data-confirm="Bạn có chắc muốn xóa người dùng này?"
                                                    title="Xóa">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            <?php } ?>
                                            <?php } else { ?>
                                                <!-- Non-admins (teachers) see a view-only button -->
                                                <a class="btn btn-secondary" href="?view_user=<?php echo $user['id']; ?>" title="Xem">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                            <?php } ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php } ?>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Pagination -->
                    <?php if ($pagination['total_pages'] > 1) { ?>
                    <nav aria-label="Page navigation">
                        <ul class="pagination justify-content-center">
                            <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $page - 1; ?><?php echo $role ? '&role=' . $role : ''; ?><?php echo $status ? '&status=' . $status : ''; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>">
                                    Trước
                                </a>
                            </li>
                            
                            <?php for ($i = 1; $i <= $pagination['total_pages']; $i++) { ?>
                                <?php if ($i == 1 || $i == $pagination['total_pages'] || abs($i - $page) <= 2) { ?>
                                    <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $i; ?><?php echo $role ? '&role=' . $role : ''; ?><?php echo $status ? '&status=' . $status : ''; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    </li>
                                <?php } elseif (abs($i - $page) == 3) { ?>
                                    <li class="page-item disabled"><span class="page-link">...</span></li>
                                <?php } ?>
                            <?php } ?>
                            
                            <li class="page-item <?php echo $page >= $pagination['total_pages'] ? 'disabled' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $page + 1; ?><?php echo $role ? '&role=' . $role : ''; ?><?php echo $status ? '&status=' . $status : ''; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>">
                                    Sau
                                </a>
                            </li>
                        </ul>
                    </nav>
                    <?php } ?>
                </div>
            </div>
        </main>
    </div>
</div>

<!-- Add/Edit User Modal -->
<div class="modal fade" id="userModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" id="userForm">
                <?php echo csrfField(); ?>
                <input type="hidden" name="user_id" id="user_id" value="">
                
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Thêm người dùng mới</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Tên đăng nhập <span class="text-danger">*</span></label>
                        <input type="text" name="username" id="username" class="form-control" required minlength="3">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Email <span class="text-danger">*</span></label>
                        <input type="email" name="email" id="email" class="form-control" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Họ tên <span class="text-danger">*</span></label>
                        <input type="text" name="full_name" id="full_name" class="form-control" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Mật khẩu <span id="passwordRequired" class="text-danger">*</span></label>
                        <input type="password" name="password" id="password" class="form-control">
                        <small class="text-muted" id="passwordHelp">Để trống nếu không muốn thay đổi</small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Vai trò <span class="text-danger">*</span></label>
                        <select name="role" id="role" class="form-select" required>
                            <?php
                            // Build modal role options from availableRoles. Provide sensible defaults if empty.
                            $modalRoles = !empty($availableRoles) ? $availableRoles : ['student', 'teacher', 'admin'];
                            foreach ($modalRoles as $mr) {
                                $label = ucfirst($mr);
                                ?>
                                <option value="<?php echo htmlspecialchars($mr); ?>"><?php echo htmlspecialchars($label); ?></option>
                            <?php } ?>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Trạng thái</label>
                        <select name="status" id="status" class="form-select">
                            <option value="active">Hoạt động</option>
                            <option value="inactive">Vô hiệu hóa</option>
                        </select>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Lưu
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function resetUserForm() {
    document.getElementById('userForm').reset();
    document.getElementById('user_id').value = '';
    document.getElementById('modalTitle').textContent = 'Thêm người dùng mới';
    document.getElementById('password').required = true;
    document.getElementById('passwordRequired').style.display = 'inline';
    document.getElementById('passwordHelp').style.display = 'none';
}

function editUser(user) {
    document.getElementById('user_id').value = user.id;
    document.getElementById('username').value = user.username;
    document.getElementById('email').value = user.email;
    document.getElementById('full_name').value = user.full_name;
    document.getElementById('role').value = user.role;
    document.getElementById('status').value = user.status;
    document.getElementById('password').value = '';
    document.getElementById('password').required = false;
    document.getElementById('passwordRequired').style.display = 'none';
    document.getElementById('passwordHelp').style.display = 'block';
    document.getElementById('modalTitle').textContent = 'Sửa người dùng';
    
    // Show modal
    var modal = new bootstrap.Modal(document.getElementById('userModal'));
    modal.show();
}

// Client-side instant filter for the users table (fast, low risk).
// This filters only the currently-loaded page rows (no server request).
document.addEventListener('DOMContentLoaded', function () {
    try {
        var searchInput = document.querySelector('input[name="search"]');
        if (!searchInput) return;

        var tableBody = document.querySelector('.table tbody');
        if (!tableBody) return;
        var allRows = Array.from(tableBody.querySelectorAll('tr'));

        var debounceFn = window.debounce || function (fn, wait) {
            var t;
            return function () {
                var args = arguments;
                clearTimeout(t);
                t = setTimeout(function () { fn.apply(null, args); }, wait);
            };
        };

        function filterRows() {
            var q = (searchInput.value || '').trim().toLowerCase();

            // If the table shows a single 'no results' placeholder row (colspan), keep it visible only when no rows match
            var placeholderRow = allRows.find(r => r.querySelector('td[colspan]'));

            var anyVisible = false;
            allRows.forEach(function (tr) {
                // skip placeholder when checking content
                if (tr === placeholderRow) return;
                var text = (tr.textContent || '').toLowerCase();
                var show = !q || text.indexOf(q) !== -1;
                tr.style.display = show ? '' : 'none';
                if (show) anyVisible = true;
            });

            if (placeholderRow) {
                placeholderRow.style.display = anyVisible ? 'none' : '';
            }
        }

        var debouncedFilter = debounceFn(filterRows, 200);
        searchInput.addEventListener('input', debouncedFilter);

        // Prevent Enter from submitting the whole form (we only filter client-side)
        searchInput.addEventListener('keydown', function (ev) {
            if (ev.key === 'Enter') {
                ev.preventDefault();
                filterRows();
            }
        });

        // Run once to normalize initial state
        filterRows();
    } catch (e) {
        console.warn('client-side search init failed', e);
    }
});
</script>

<?php include __DIR__ . '/../../layouts/footer.php'; ?>
