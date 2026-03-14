<?php
// export_users.php
session_start();
require_once '../db_connect.php';

// Admin authentication check
if (!isset($_SESSION['admin_id'])) {
    header("Location: login_page.php");
    exit;
}

// Get export parameters
$format = $_GET['format'] ?? 'csv';
$type = $_GET['type'] ?? 'all';
$filter = $_GET['filter'] ?? '';
$fromDate = $_GET['from'] ?? '';
$toDate = $_GET['to'] ?? '';
$columns = $_GET['columns'] ?? 'name,email,phone,join_date,status,orders';

try {
    // Build query based on filters
    $query = "
        SELECT 
            u.id,
            u.full_name as name,
            u.email,
            u.phone,
            u.status,
            u.created_at as join_date,
            COUNT(o.id) as order_count,
            SUM(CASE WHEN o.status IN ('completed', 'shipped') THEN o.total_amount ELSE 0 END) as total_spent
        FROM users u
        LEFT JOIN orders o ON u.id = o.user_id
        WHERE 1=1
    ";
    
    $params = [];
    
    // Apply filters
    if ($type === 'active' || $filter === 'active') {
        $query .= " AND (u.status = 'active' OR u.status IS NULL)";
    } elseif ($type === 'blocked' || $filter === 'blocked') {
        $query .= " AND u.status = 'blocked'";
    } elseif ($type === 'today' || $filter === 'today') {
        $query .= " AND DATE(u.created_at) = CURDATE()";
    } elseif ($type === 'month' || $filter === 'month') {
        $query .= " AND MONTH(u.created_at) = MONTH(CURDATE()) AND YEAR(u.created_at) = YEAR(CURDATE())";
    }
    
    if ($fromDate) {
        $query .= " AND DATE(u.created_at) >= ?";
        $params[] = $fromDate;
    }
    
    if ($toDate) {
        $query .= " AND DATE(u.created_at) <= ?";
        $params[] = $toDate;
    }
    
    $query .= " GROUP BY u.id ORDER BY u.created_at DESC";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Set headers based on format
    $filename = 'customers_export_' . date('Y-m-d_H-i-s');
    
    if ($format === 'csv') {
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
        
        $output = fopen('php://output', 'w');
        
        // Write headers
        $headers = ['ID', 'Full Name', 'Email', 'Phone', 'Status', 'Join Date', 'Order Count', 'Total Spent'];
        fputcsv($output, $headers);
        
        // Write data
        foreach ($users as $user) {
            fputcsv($output, [
                $user['id'],
                $user['name'],
                $user['email'],
                $user['phone'],
                ucfirst($user['status'] ?? 'active'),
                date('Y-m-d', strtotime($user['join_date'])),
                $user['order_count'],
                number_format($user['total_spent'], 2)
            ]);
        }
        
        fclose($output);
        
    } elseif ($format === 'json') {
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="' . $filename . '.json"');
        
        echo json_encode($users, JSON_PRETTY_PRINT);
        
    } else {
        // Default to CSV
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
        
        $output = fopen('php://output', 'w');
        fputcsv($output, ['ID', 'Full Name', 'Email', 'Phone', 'Status', 'Join Date', 'Order Count', 'Total Spent']);
        
        foreach ($users as $user) {
            fputcsv($output, [
                $user['id'],
                $user['name'],
                $user['email'],
                $user['phone'],
                ucfirst($user['status'] ?? 'active'),
                date('Y-m-d', strtotime($user['join_date'])),
                $user['order_count'],
                number_format($user['total_spent'], 2)
            ]);
        }
        
        fclose($output);
    }
    
} catch (PDOException $e) {
    die('Export error: ' . $e->getMessage());
}