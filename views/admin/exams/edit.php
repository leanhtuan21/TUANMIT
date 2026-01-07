<?php
// Redirect to create.php with id parameter for editing
require_once __DIR__ . '/../../../includes/init.php';
requireRole(['admin', 'teacher']);

if (isset($_GET['id'])) {
    include __DIR__ . '/create.php';
} else {
    redirect('/views/admin/exams/index.php');
}
