<?php
// users_management.php
session_start();
require_once '../db_connect.php';

// Admin authentication check
if (!isset($_SESSION['admin_id'])) {
    header("Location: login_page.php");
    exit;
}

// Helper functions
function h($s){ return htmlspecialchars($s, ENT_QUOTES); }

function getStatusBadge($status) {
    $status = strtolower($status ?? 'active');
    $classes = [
        'active' => 'bg-success',
        'blocked' => 'bg-danger',
        'inactive' => 'bg-secondary',
        'pending' => 'bg-warning text-dark',
        'paid' => 'bg-info',
        'shipped' => 'bg-primary',
        'completed' => 'bg-success',
        'cancelled' => 'bg-danger'
    ];
    
    $class = $classes[$status] ?? 'bg-secondary';
    return "<span class='badge $class'>" . ucfirst($status) . "</span>";
}

// Check if users table has status column
try {
    $check_column = $pdo->query("SHOW COLUMNS FROM users LIKE 'status'");
    $has_status_column = $check_column->rowCount() > 0;
} catch (Exception $e) {
    $has_status_column = false;
}

// Initialize variables
$error = '';
$success = '';
$action = $_GET['action'] ?? 'list';

// ---------- Handle POST actions ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Block/Unblock user
    if (isset($_POST['toggle_user_status'])) {
        $user_id = (int)$_POST['user_id'];
        $current_status = $_POST['current_status'] ?? '';
        
        try {
            // First check if column exists
            if (!$has_status_column) {
                // Add status column
                $pdo->exec("ALTER TABLE users ADD COLUMN status VARCHAR(20) DEFAULT 'active'");
                $has_status_column = true;
            }
            
            $new_status = ($current_status === 'active') ? 'blocked' : 'active';
            
            $stmt = $pdo->prepare("UPDATE users SET status = ? WHERE id = ?");
            $stmt->execute([$new_status, $user_id]);
            
            $_SESSION['success_message'] = "✅ User status updated to " . $new_status . " successfully.";
            header("Location: users_management.php?action=view&id=" . $user_id);
            exit();
            
        } catch (PDOException $e) {
            $error = '❌ Error updating user status: ' . $e->getMessage();
        }
    }
    
    // Delete user
    if (isset($_POST['delete_user'])) {
        $user_id = (int)$_POST['user_id'];
        
        try {
            // Check if user has orders
            $check_orders = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id = ?");
            $check_orders->execute([$user_id]);
            $order_count = $check_orders->fetchColumn();
            
            if ($order_count > 0) {
                $error = '❌ Cannot delete user with existing orders.';
            } else {
                $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                
                $_SESSION['success_message'] = "✅ User deleted successfully.";
                header("Location: users_management.php");
                exit();
            }
        } catch (PDOException $e) {
            $error = '❌ Error deleting user: ' . $e->getMessage();
        }
    }
}

// Check for session success message
if (isset($_SESSION['success_message'])) {
    $success = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
?>

<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Users Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        .card { margin-bottom: 1.5rem; }
        .user-avatar { 
            width: 60px; 
            height: 60px; 
            border-radius: 50%; 
            object-fit: cover; 
            background: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: #6c757d;
        }
        
        .stats-card {
            transition: transform 0.2s;
            cursor: pointer;
        }
        .stats-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .order-timeline {
            position: relative;
            padding-left: 30px;
        }
        .order-timeline::before {
            content: '';
            position: absolute;
            left: 10px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: #dee2e6;
        }
        .timeline-item {
            position: relative;
            margin-bottom: 20px;
        }
        .timeline-item::before {
            content: '';
            position: absolute;
            left: -20px;
            top: 5px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #007bff;
            border: 2px solid white;
        }
        
        .export-options {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
        }
        
        .user-detail-card {
            border-left: 4px solid #007bff;
        }
        
        .table th {
            font-weight: 600;
            color: #495057;
        }
        
        .action-buttons .btn {
            margin-right: 5px;
            margin-bottom: 5px;
        }
        
        /* Loading overlay */
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            display: flex;
            justify-content: center;
            align-items: center;
            z-index: 9999;
            display: none;
        }
        
        /* Missing column warning */
        .missing-column-alert {
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.7; }
            100% { opacity: 1; }
        }
    </style>
</head>
<body>
<?php include 'header.php'; ?>

<div class="loading-overlay" id="loadingOverlay">
    <div class="spinner-border text-primary" style="width: 3rem; height: 3rem;"></div>
</div>

<div class="container-fluid py-4">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0"><i class="fas fa-users me-2"></i>Users Management</h1>
            
        </div>
        <div class="btn-group">
            <a href="?action=export" class="btn btn-success">
                <i class="fas fa-file-export me-1"></i> Export
            </a>
        </div>
    </div>

    <!-- Warning if status column doesn't exist -->
    <?php if (!$has_status_column): ?>
    <div class="alert alert-warning missing-column-alert alert-dismissible fade show" role="alert">
        <i class="fas fa-exclamation-triangle me-2"></i>
        <strong>Warning:</strong> The 'status' column is missing in the users table. 
        Block/unblock functionality will not work properly.
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        <div class="mt-2">
            <form method="POST" style="display:inline;">
                <button type="submit" name="add_status_column" class="btn btn-sm btn-warning">
                    <i class="fas fa-database me-1"></i> Add Status Column Automatically
                </button>
            </form>
            <small class="text-muted ms-2">Or run: ALTER TABLE users ADD COLUMN status VARCHAR(20) DEFAULT 'active'</small>
        </div>
    </div>
    <?php endif; ?>

    <!-- Stats Cards -->
    <?php
    try {
        // Modify queries based on whether status column exists
        $total_users = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
        
        if ($has_status_column) {
            $active_users = $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'active' OR status IS NULL")->fetchColumn();
            $blocked_users = $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'blocked'")->fetchColumn();
        } else {
            // If no status column, all users are considered active
            $active_users = $total_users;
            $blocked_users = 0;
        }
        
        $today_users = $pdo->query("SELECT COUNT(*) FROM users WHERE DATE(created_at) = CURDATE()")->fetchColumn();
    } catch (PDOException $e) {
        $total_users = $active_users = $blocked_users = $today_users = 0;
    }
    ?>
    
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card stats-card" onclick="window.location='users_management.php'">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="text-muted mb-0">Total Users</h6>
                            <h3 class="mb-0"><?php echo $total_users; ?></h3>
                        </div>
                        <div class="align-self-center">
                            <i class="fas fa-users fa-2x text-primary"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stats-card" onclick="filterUsers('active')">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="text-muted mb-0">Active Users</h6>
                            <h3 class="mb-0"><?php echo $active_users; ?></h3>
                        </div>
                        <div class="align-self-center">
                            <i class="fas fa-user-check fa-2x text-success"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stats-card" onclick="filterUsers('blocked')">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="text-muted mb-0">Blocked Users</h6>
                            <h3 class="mb-0"><?php echo $blocked_users; ?></h3>
                        </div>
                        <div class="align-self-center">
                            <i class="fas fa-user-slash fa-2x text-danger"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stats-card">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="text-muted mb-0">New Today</h6>
                            <h3 class="mb-0"><?php echo $today_users; ?></h3>
                        </div>
                        <div class="align-self-center">
                            <i class="fas fa-user-plus fa-2x text-info"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Messages -->
    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-circle me-2"></i>
            <strong>Error:</strong> <?php echo h($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    
    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle me-2"></i>
            <strong>Success:</strong> <?php echo h($success); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Main Content -->
    <?php if ($action === 'list' || $action === 'view'): ?>
        <?php if ($action === 'view' && isset($_GET['id'])): ?>
            <!-- View Single User Details -->
            <?php
            $user_id = (int)$_GET['id'];
            try {
                $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$user) {
                    echo '<div class="alert alert-danger">User not found.</div>';
                } else {
                    // Get user status (handle missing column)
                    $user_status = $has_status_column ? ($user['status'] ?? 'active') : 'active';
                    
                    // Get user's orders
                    $orders_stmt = $pdo->prepare("
                        SELECT o.*, COUNT(oi.id) as items_count, SUM(oi.quantity * oi.price) as order_total
                        FROM orders o
                        LEFT JOIN order_items oi ON o.id = oi.order_id
                        WHERE o.user_id = ?
                        GROUP BY o.id
                        ORDER BY o.created_at DESC
                    ");
                    $orders_stmt->execute([$user_id]);
                    $orders = $orders_stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    // Get total spent
                    $total_spent_stmt = $pdo->prepare("
                        SELECT SUM(total_amount) as total_spent 
                        FROM orders 
                        WHERE user_id = ? AND status IN ('completed', 'shipped')
                    ");
                    $total_spent_stmt->execute([$user_id]);
                    $total_spent = $total_spent_stmt->fetchColumn() ?? 0;
                    
                    // Get order statistics
                    $order_stats_stmt = $pdo->prepare("
                        SELECT 
                            COUNT(*) as total_orders,
                            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_orders,
                            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_orders,
                            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_orders
                        FROM orders 
                        WHERE user_id = ?
                    ");
                    $order_stats_stmt->execute([$user_id]);
                    $order_stats = $order_stats_stmt->fetch(PDO::FETCH_ASSOC);
                }
            } catch (PDOException $e) {
                echo '<div class="alert alert-danger">Error loading user details: ' . h($e->getMessage()) . '</div>';
            }
            ?>
            
            <?php if ($user): ?>
                <div class="row">
                    <!-- User Info -->
                    <div class="col-md-4">
                        <div class="card user-detail-card">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0">User Information</h5>
                            </div>
                            <div class="card-body">
                                <div class="text-center mb-4">
                                    <div class="user-avatar mx-auto mb-3">
                                        <?php 
                                        $initials = '';
                                        if (!empty($user['full_name'])) {
                                            $name_parts = explode(' ', $user['full_name']);
                                            foreach($name_parts as $part) {
                                                $initials .= strtoupper(substr($part, 0, 1));
                                                if (strlen($initials) >= 2) break;
                                            }
                                        }
                                        echo $initials ?: 'U';
                                        ?>
                                    </div>
                                    <h4><?php echo h($user['full_name']); ?></h4>
                                    <?php echo getStatusBadge($user_status); ?>
                                </div>
                                
                                <table class="table table-sm">
                                    <tr>
                                        <th><i class="fas fa-envelope me-2"></i>Email</th>
                                        <td><?php echo h($user['email']); ?></td>
                                    </tr>
                                    <tr>
                                        <th><i class="fas fa-phone me-2"></i>Phone</th>
                                        <td><?php echo h($user['phone']); ?></td>
                                    </tr>
                                    <tr>
                                        <th><i class="fas fa-calendar me-2"></i>Joined</th>
                                        <td><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                                    </tr>
                                    <tr>
                                        <th><i class="fas fa-money-bill-wave me-2"></i>Total Spent</th>
                                        <td class="text-success">$<?php echo number_format($total_spent, 2); ?></td>
                                    </tr>
                                </table>
                                
                                <div class="d-grid gap-2 mt-3">
                                    <?php if ($has_status_column): ?>
                                    <form method="POST" onsubmit="return confirm('Are you sure you want to change this user\'s status?');">
                                        <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                        <input type="hidden" name="current_status" value="<?php echo $user_status; ?>">
                                        <button type="submit" name="toggle_user_status" class="btn <?php echo ($user_status === 'blocked') ? 'btn-success' : 'btn-warning'; ?>">
                                            <i class="fas <?php echo ($user_status === 'blocked') ? 'fa-unlock' : 'fa-lock'; ?> me-1"></i>
                                            <?php echo ($user_status === 'blocked') ? 'Unblock User' : 'Block User'; ?>
                                        </button>
                                    </form>
                                    <?php else: ?>
                                    <div class="alert alert-warning small">
                                        <i class="fas fa-exclamation-circle me-1"></i>
                                        Status management requires the 'status' column in the users table.
                                    </div>
                                    <?php endif; ?>
                                    
                                    <form method="POST" onsubmit="return confirm('Are you sure you want to delete this user?\n\nNote: Users with orders cannot be deleted.');">
                                        <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                        <button type="submit" name="delete_user" class="btn btn-danger">
                                            <i class="fas fa-trash me-1"></i> Delete User
                                        </button>
                                    </form>
                                    
                                    <a href="users_management.php" class="btn btn-secondary">
                                        <i class="fas fa-arrow-left me-1"></i> Back to List
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Order History -->
                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-header bg-dark text-white">
                                <h5 class="mb-0">Order History</h5>
                            </div>
                            <div class="card-body">
                                <?php if (empty($orders)): ?>
                                    <div class="text-center py-5">
                                        <i class="fas fa-shopping-cart fa-3x text-muted mb-3"></i>
                                        <h5>No Orders Found</h5>
                                        <p class="text-muted">This user hasn't placed any orders yet.</p>
                                    </div>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-hover" id="userOrdersTable">
                                            <thead>
                                                <tr>
                                                    <th>Order ID</th>
                                                    <th>Date</th>
                                                    <th>Items</th>
                                                    <th>Total</th>
                                                    <th>Status</th>
                                                    <th>Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach($orders as $order): ?>
                                                    <tr>
                                                        <td>#<?php echo str_pad($order['id'], 6, '0', STR_PAD_LEFT); ?></td>
                                                        <td><?php echo date('M d, Y', strtotime($order['created_at'])); ?></td>
                                                        <td><?php echo $order['items_count']; ?></td>
                                                        <td>$<?php echo number_format($order['order_total'], 2); ?></td>
                                                        <td>
                                                            <?php echo getStatusBadge($order['status']); ?>
                                                        </td>
                                                        <td>
                                                            <button class="btn btn-sm btn-info" onclick="viewOrderDetails(<?php echo $order['id']; ?>)">
                                                                <i class="fas fa-eye"></i>
                                                            </button>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                    
                                    <!-- Order Statistics -->
                                    <div class="row mt-4">
                                        <div class="col-md-3">
                                            <div class="card bg-light">
                                                <div class="card-body text-center">
                                                    <h6 class="text-muted mb-1">Total Orders</h6>
                                                    <h3><?php echo $order_stats['total_orders'] ?? 0; ?></h3>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="card bg-light">
                                                <div class="card-body text-center">
                                                    <h6 class="text-muted mb-1">Completed</h6>
                                                    <h3 class="text-success"><?php echo $order_stats['completed_orders'] ?? 0; ?></h3>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="card bg-light">
                                                <div class="card-body text-center">
                                                    <h6 class="text-muted mb-1">Pending</h6>
                                                    <h3 class="text-warning"><?php echo $order_stats['pending_orders'] ?? 0; ?></h3>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="card bg-light">
                                                <div class="card-body text-center">
                                                    <h6 class="text-muted mb-1">Cancelled</h6>
                                                    <h3 class="text-danger"><?php echo $order_stats['cancelled_orders'] ?? 0; ?></h3>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Order Details Modal -->
                <div class="modal fade" id="orderDetailsModal" tabindex="-1">
                    <div class="modal-dialog modal-lg">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">Order Details</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body" id="orderDetailsContent">
                                <!-- Order details will be loaded here -->
                            </div>
                        </div>
                    </div>
                </div>
                
            <?php endif; ?>
            
        <?php else: ?>
            <!-- Users List -->
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">All Users</h5>
                    <div class="d-flex">
                        <input type="text" id="searchUsers" class="form-control me-2" placeholder="Search users..." style="max-width: 250px;">
                        <button class="btn btn-primary" onclick="exportUsers('all')">
                            <i class="fas fa-download me-1"></i> Export
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover" id="usersTable">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>User</th>
                                    <th>Contact</th>
                                    <th>Joined</th>
                                    <th>Status</th>
                                    <th>Orders</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                try {
                                    $stmt = $pdo->query("
                                        SELECT u.*, 
                                               COUNT(o.id) as order_count,
                                               SUM(CASE WHEN o.status IN ('completed', 'shipped') THEN o.total_amount ELSE 0 END) as total_spent
                                        FROM users u
                                        LEFT JOIN orders o ON u.id = o.user_id
                                        GROUP BY u.id
                                        ORDER BY u.created_at DESC
                                    ");
                                    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                    
                                    foreach($users as $user):
                                        $initials = '';
                                        if (!empty($user['full_name'])) {
                                            $name_parts = explode(' ', $user['full_name']);
                                            foreach($name_parts as $part) {
                                                $initials .= strtoupper(substr($part, 0, 1));
                                                if (strlen($initials) >= 2) break;
                                            }
                                        }
                                        
                                        // Handle missing status column
                                        $user_status = $has_status_column ? ($user['status'] ?? 'active') : 'active';
                                ?>
                                    <tr>
                                        <td><?php echo $user['id']; ?></td>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <div class="user-avatar me-3">
                                                    <?php echo $initials ?: 'U'; ?>
                                                </div>
                                                <div>
                                                    <strong><?php echo h($user['full_name']); ?></strong><br>
                                                    <small class="text-muted">ID: <?php echo $user['id']; ?></small>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <div><?php echo h($user['email']); ?></div>
                                            <small class="text-muted"><?php echo h($user['phone']); ?></small>
                                        </td>
                                        <td>
                                            <?php echo date('M d, Y', strtotime($user['created_at'])); ?><br>
                                            <small class="text-muted"><?php echo date('h:i A', strtotime($user['created_at'])); ?></small>
                                        </td>
                                        <td>
                                            <?php echo getStatusBadge($user_status); ?>
                                        </td>
                                        <td>
                                            <strong><?php echo $user['order_count']; ?> orders</strong><br>
                                            <small class="text-success">$<?php echo number_format($user['total_spent'] ?? 0, 2); ?> spent</small>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                <a href="?action=view&id=<?php echo $user['id']; ?>" class="btn btn-sm btn-info">
                                                    <i class="fas fa-eye"></i> View
                                                </a>
                                                <?php if ($has_status_column): ?>
                                                <form method="POST" style="display:inline;" onsubmit="return confirm('Change user status?');">
                                                    <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                    <input type="hidden" name="current_status" value="<?php echo $user_status; ?>">
                                                    <button type="submit" name="toggle_user_status" class="btn btn-sm <?php echo ($user_status === 'blocked') ? 'btn-success' : 'btn-warning'; ?>">
                                                        <i class="fas <?php echo ($user_status === 'blocked') ? 'fa-unlock' : 'fa-lock'; ?>"></i>
                                                    </button>
                                                </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php } catch (PDOException $e) { ?>
                                    <tr>
                                        <td colspan="7" class="text-center text-danger">
                                            Error loading users: <?php echo h($e->getMessage()); ?>
                                        </td>
                                    </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        
    <?php elseif ($action === 'export'): ?>
        <!-- Export Section -->
        <div class="row">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-file-export me-2"></i>Export Customers</h5>
                    </div>
                    <div class="card-body">
                        <div class="export-options">
                            <h6>Export Options</h6>
                            <div class="mb-4">
                                <label class="form-label">Select Data Range</label>
                                <div class="row">
                                    <div class="col-md-6">
                                        <label>From Date</label>
                                        <input type="date" id="exportFrom" class="form-control">
                                    </div>
                                    <div class="col-md-6">
                                        <label>To Date</label>
                                        <input type="date" id="exportTo" class="form-control">
                                    </div>
                                </div>
                            </div>
                            
                            <div class="mb-4">
                                <label class="form-label">Export Format</label>
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="radio" name="exportFormat" id="formatCSV" value="csv" checked>
                                    <label class="form-check-label" for="formatCSV">
                                        <i class="fas fa-file-csv text-success me-2"></i>CSV (Comma Separated Values)
                                    </label>
                                </div>
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="radio" name="exportFormat" id="formatExcel" value="excel">
                                    <label class="form-check-label" for="formatExcel">
                                        <i class="fas fa-file-excel text-success me-2"></i>Excel (XLSX)
                                    </label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="exportFormat" id="formatJSON" value="json">
                                    <label class="form-check-label" for="formatJSON">
                                        <i class="fas fa-file-code text-warning me-2"></i>JSON
                                    </label>
                                </div>
                            </div>
                            
                            <div class="mb-4">
                                <label class="form-label">Include Columns</label>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="colName" checked>
                                            <label class="form-check-label" for="colName">Full Name</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="colEmail" checked>
                                            <label class="form-check-label" for="colEmail">Email</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="colPhone" checked>
                                            <label class="form-check-label" for="colPhone">Phone</label>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="colJoinDate" checked>
                                            <label class="form-check-label" for="colJoinDate">Join Date</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="colStatus" checked>
                                            <label class="form-check-label" for="colStatus">Status</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="colOrders" checked>
                                            <label class="form-check-label" for="colOrders">Order Count</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="d-grid gap-2">
                                <button class="btn btn-success btn-lg" onclick="generateExport()">
                                    <i class="fas fa-download me-2"></i>Generate & Download Export
                                </button>
                                <button class="btn btn-secondary" onclick="window.location='users_management.php'">
                                    <i class="fas fa-arrow-left me-2"></i>Back to Users List
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header">
                        <h6 class="mb-0">Quick Export</h6>
                    </div>
                    <div class="card-body">
                        <div class="list-group">
                            <button class="list-group-item list-group-item-action" onclick="quickExport('all')">
                                <i class="fas fa-users me-2"></i>All Users
                            </button>
                            <button class="list-group-item list-group-item-action" onclick="quickExport('active')">
                                <i class="fas fa-user-check me-2"></i>Active Users Only
                            </button>
                            <button class="list-group-item list-group-item-action" onclick="quickExport('blocked')">
                                <i class="fas fa-user-slash me-2"></i>Blocked Users Only
                            </button>
                            <button class="list-group-item list-group-item-action" onclick="quickExport('today')">
                                <i class="fas fa-calendar-day me-2"></i>Today's New Users
                            </button>
                            <button class="list-group-item list-group-item-action" onclick="quickExport('month')">
                                <i class="fas fa-calendar-alt me-2"></i>This Month's Users
                            </button>
                        </div>
                    </div>
                </div>
                
                <div class="card mt-3">
                    <div class="card-header">
                        <h6 class="mb-0">Export Statistics</h6>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            <small>Exports will include all selected user data in the chosen format.</small>
                        </div>
                        <ul class="list-unstyled">
                            <li class="mb-2">
                                <i class="fas fa-check-circle text-success me-2"></i>
                                <span>CSV: Best for spreadsheet software</span>
                            </li>
                            <li class="mb-2">
                                <i class="fas fa-check-circle text-success me-2"></i>
                                <span>Excel: Formatted for Microsoft Excel</span>
                            </li>
                            <li>
                                <i class="fas fa-check-circle text-success me-2"></i>
                                <span>JSON: For developers and APIs</span>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Scripts -->
<script src="https://code.jquery.com/jquery-3.6.4.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
<script>
// Initialize DataTable
$(document).ready(function() {
    if ($('#usersTable').length) {
        $('#usersTable').DataTable({
            pageLength: 25,
            order: [[0, 'desc']],
            language: {
                search: "_INPUT_",
                searchPlaceholder: "Search users..."
            }
        });
        
        // Search functionality
        $('#searchUsers').on('keyup', function() {
            $('#usersTable').DataTable().search(this.value).draw();
        });
    }
    
    if ($('#userOrdersTable').length) {
        $('#userOrdersTable').DataTable({
            pageLength: 10,
            order: [[0, 'desc']]
        });
    }
});

// Show loading overlay
function showLoading() {
    document.getElementById('loadingOverlay').style.display = 'flex';
}

// Hide loading overlay
function hideLoading() {
    document.getElementById('loadingOverlay').style.display = 'none';
}

// Filter users by status
function filterUsers(status) {
    if ($('#usersTable').length) {
        const table = $('#usersTable').DataTable();
        table.column(4).search(status).draw();
    }
}

// View order details
function viewOrderDetails(orderId) {
    showLoading();
    
    $.ajax({
        url: 'ajax/get_order_details.php',
        type: 'GET',
        data: { order_id: orderId },
        success: function(response) {
            hideLoading();
            $('#orderDetailsContent').html(response);
            $('#orderDetailsModal').modal('show');
        },
        error: function() {
            hideLoading();
            alert('Error loading order details.');
        }
    });
}

// Export functions
function quickExport(type) {
    showLoading();
    
    let url = 'export_users.php?type=' + type;
    window.open(url, '_blank');
    
    setTimeout(() => {
        hideLoading();
    }, 1000);
}

function generateExport() {
    showLoading();
    
    const fromDate = $('#exportFrom').val();
    const toDate = $('#exportTo').val();
    const format = $('input[name="exportFormat"]:checked').val();
    
    // Get selected columns
    const columns = [];
    if ($('#colName').is(':checked')) columns.push('name');
    if ($('#colEmail').is(':checked')) columns.push('email');
    if ($('#colPhone').is(':checked')) columns.push('phone');
    if ($('#colJoinDate').is(':checked')) columns.push('join_date');
    if ($('#colStatus').is(':checked')) columns.push('status');
    if ($('#colOrders').is(':checked')) columns.push('orders');
    
    // Build export URL
    let url = 'export_users.php?format=' + format;
    if (fromDate) url += '&from=' + fromDate;
    if (toDate) url += '&to=' + toDate;
    if (columns.length > 0) url += '&columns=' + columns.join(',');
    
    window.open(url, '_blank');
    
    setTimeout(() => {
        hideLoading();
    }, 1000);
}

function exportUsers(filter) {
    showLoading();
    
    let url = 'export_users.php?filter=' + filter;
    window.open(url, '_blank');
    
    setTimeout(() => {
        hideLoading();
    }, 1000);
}

// Auto-dismiss alerts
setTimeout(() => {
    $('.alert').alert('close');
}, 5000);
</script>
</body>
</html>