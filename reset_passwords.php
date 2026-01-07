<?php
/**
 * Reset Passwords for Demo Accounts
 * Run this file ONCE to fix password issues
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';

echo "<h1>Reset Demo Account Passwords</h1>";

// Get database connection
$db = Database::getInstance()->getConnection();

// Demo password
$password = 'admin123';
$password_hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);

echo "<p>New password hash generated:<br><code>$password_hash</code></p>";

// Demo accounts to update
$accounts = [
    ['username' => 'admin', 'email' => 'admin@example.com', 'role' => 'admin'],
    ['username' => 'teacher1', 'email' => 'teacher@example.com', 'role' => 'teacher'],
    ['username' => 'student1', 'email' => 'student1@example.com', 'role' => 'student'],
    ['username' => 'student2', 'email' => 'student2@example.com', 'role' => 'student'],
];

echo "<h2>Updating passwords...</h2>";
echo "<table border='1' cellpadding='5'>";
echo "<tr><th>Username</th><th>Email</th><th>Role</th><th>Status</th></tr>";

try {
    $sql = "UPDATE users SET password_hash = :password_hash WHERE username = :username";
    $stmt = $db->prepare($sql);
    
    foreach ($accounts as $account) {
        $result = $stmt->execute([
            ':password_hash' => $password_hash,
            ':username' => $account['username']
        ]);
        
        $status = $result ? '✅ Updated' : '❌ Failed';
        
        echo "<tr>";
        echo "<td>{$account['username']}</td>";
        echo "<td>{$account['email']}</td>";
        echo "<td>{$account['role']}</td>";
        echo "<td>$status</td>";
        echo "</tr>";
    }
    
    echo "</table>";
    
    echo "<h2>✅ Password Reset Complete!</h2>";
    echo "<p>All demo accounts now use password: <strong>admin123</strong></p>";
    
    // Verify passwords
    echo "<h2>Verification Test</h2>";
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>Username</th><th>Password Test</th><th>Status</th></tr>";
    
    $sql = "SELECT username, password_hash FROM users WHERE username IN ('admin', 'teacher1', 'student1', 'student2')";
    $stmt = $db->query($sql);
    $users = $stmt->fetchAll();
    
    foreach ($users as $user) {
        $verify = password_verify($password, $user['password_hash']);
        $status = $verify ? '<strong style="color: green;">✅ PASS</strong>' : '<strong style="color: red;">❌ FAIL</strong>';
        
        echo "<tr>";
        echo "<td>{$user['username']}</td>";
        echo "<td>admin123</td>";
        echo "<td>$status</td>";
        echo "</tr>";
    }
    
    echo "</table>";
    
    echo "<hr>";
    echo "<h2>🎉 You can now login!</h2>";
    echo "<p><a href='views/auth/login.php' class='btn btn-primary'>Go to Login Page</a></p>";
    
} catch (PDOException $e) {
    echo "<div style='color: red;'>Error: " . $e->getMessage() . "</div>";
    echo "sayhi";
}

?>

<style>
    body {
        font-family: Arial, sans-serif;
        margin: 20px;
    }
    table {
        margin: 20px 0;
        border-collapse: collapse;
    }
    th {
        background: #007bff;
        color: white;
        padding: 10px;
    }
    td {
        padding: 8px;
    }
    code {
        background: #f4f4f4;
        padding: 2px 5px;
        border-radius: 3px;
    }
    .btn-primary {
        display: inline-block;
        padding: 10px 20px;
        background: #007bff;
        color: white;
        text-decoration: none;
        border-radius: 5px;
    }
</style>
