<?php
// inventory.php
session_start();
require_once '../db_connect.php';

// Debug mode
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/inventory_debug.log');

// Admin authentication check
if (!isset($_SESSION['admin_id'])) {
    header("Location: ../log_pages/login.php");
    exit;
}

// Helper functions
function h($s){ return htmlspecialchars($s, ENT_QUOTES); }

function formatStockStatus($stock, $status) {
    if ($stock <= 0 && $status !== 'out_of_stock') {
        return '<span class="badge bg-danger"><i class="fas fa-ban me-1"></i>Auto-Disabled</span>';
    }
    
    $statuses = [
        'in_stock' => '<span class="badge bg-success"><i class="fas fa-check me-1"></i>In Stock</span>',
        'out_of_stock' => '<span class="badge bg-danger"><i class="fas fa-times me-1"></i>Out of Stock</span>',
        'preorder' => '<span class="badge bg-info"><i class="fas fa-clock me-1"></i>Pre-order</span>',
        'discontinued' => '<span class="badge bg-secondary"><i class="fas fa-minus-circle me-1"></i>Discontinued</span>'
    ];
    
    return $statuses[$status] ?? $statuses['in_stock'];
}

// Initialize variables
$error = '';
$success = '';
$action = $_GET['action'] ?? 'dashboard';

// Configuration - Store threshold in session for persistence
if (!isset($_SESSION['low_stock_threshold'])) {
    $_SESSION['low_stock_threshold'] = 10;
}
$low_stock_threshold = $_SESSION['low_stock_threshold'];

// Debug: Log POST data
error_log("=== INVENTORY PAGE LOADED ===");
error_log("POST Data: " . print_r($_POST, true));
error_log("GET Data: " . print_r($_GET, true));
error_log("Session threshold: " . $low_stock_threshold);

// Create stock_logs table if not exists
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS stock_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            product_id INT NOT NULL,
            admin_id INT NOT NULL,
            old_stock INT NOT NULL,
            new_stock INT NOT NULL,
            change_type VARCHAR(20) NOT NULL,
            notes TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_product_id (product_id),
            INDEX idx_created_at (created_at)
        )
    ");
} catch (PDOException $e) {
    error_log("Note: stock_logs table already exists or error: " . $e->getMessage());
}

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    error_log("=== POST REQUEST RECEIVED ===");
    error_log("POST Data: " . print_r($_POST, true));
    
    // Update stock quantity
    if (isset($_POST['update_stock'])) {
        $product_id = (int)$_POST['product_id'];
        $new_stock = (int)$_POST['new_stock'];
        $operation = $_POST['operation'] ?? 'set';
        $notes = $_POST['notes'] ?? 'Manual stock update';
        
        error_log("Updating stock for product ID: $product_id, operation: $operation, new_stock: $new_stock");
        
        // Validate input
        if ($new_stock < 0) {
            $error = '❌ Stock quantity cannot be negative.';
        } else {
            try {
                // Get current stock
                $stmt = $pdo->prepare("SELECT stock, stock_status FROM products WHERE id = ?");
                $stmt->execute([$product_id]);
                $product = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($product) {
                    $current_stock = (int)$product['stock'];
                    
                    // Calculate new stock based on operation
                    switch($operation) {
                        case 'add':
                            $final_stock = $current_stock + $new_stock;
                            break;
                        case 'subtract':
                            $final_stock = $current_stock - $new_stock;
                            if ($final_stock < 0) $final_stock = 0;
                            break;
                        case 'set':
                        default:
                            $final_stock = $new_stock;
                            break;
                    }
                    
                    // Auto-update stock status
                    $new_status = $product['stock_status'];
                    if ($final_stock <= 0) {
                        $new_status = 'out_of_stock';
                    } elseif ($product['stock_status'] === 'out_of_stock' && $final_stock > 0) {
                        $new_status = 'in_stock';
                    }
                    
                    // Update product
                    $update_stmt = $pdo->prepare("UPDATE products SET stock = ?, stock_status = ?, updated_at = NOW() WHERE id = ?");
                    $result = $update_stmt->execute([$final_stock, $new_status, $product_id]);
                    
                    if ($result) {
                        // Log the stock change
                        $log_stmt = $pdo->prepare("INSERT INTO stock_logs (product_id, admin_id, old_stock, new_stock, change_type, notes) VALUES (?, ?, ?, ?, ?, ?)");
                        $log_stmt->execute([
                            $product_id,
                            $_SESSION['admin_id'],
                            $current_stock,
                            $final_stock,
                            $operation,
                            $notes
                        ]);
                        
                        $_SESSION['success_message'] = "✅ Stock updated successfully! New stock: $final_stock";
                        error_log("Stock update successful for product $product_id");
                        
                        // Redirect to avoid form resubmission
                        header("Location: inventory.php?success=stock_updated&id=" . $product_id);
                        exit();
                    } else {
                        $error = '❌ Failed to update stock.';
                        error_log("Stock update failed for product $product_id");
                    }
                } else {
                    $error = '❌ Product not found.';
                }
                
            } catch (PDOException $e) {
                $error = '❌ Error updating stock: ' . $e->getMessage();
                error_log("Error updating stock: " . $e->getMessage());
            }
        }
    }
    
    // Restock product
    if (isset($_POST['restock_product'])) {
        $product_id = (int)$_POST['product_id'];
        $restock_quantity = (int)$_POST['restock_quantity'];
        
        error_log("Restocking product ID: $product_id, quantity: $restock_quantity");
        
        if ($restock_quantity <= 0) {
            $error = '❌ Restock quantity must be greater than 0.';
        } else {
            try {
                // Get current stock
                $stmt = $pdo->prepare("SELECT stock, stock_status FROM products WHERE id = ?");
                $stmt->execute([$product_id]);
                $product = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($product) {
                    $new_stock = (int)$product['stock'] + $restock_quantity;
                    $new_status = $new_stock > 0 ? 'in_stock' : 'out_of_stock';
                    
                    $update_stmt = $pdo->prepare("UPDATE products SET stock = ?, stock_status = ?, updated_at = NOW() WHERE id = ?");
                    $result = $update_stmt->execute([$new_stock, $new_status, $product_id]);
                    
                    if ($result) {
                        // Log the restock
                        $log_stmt = $pdo->prepare("INSERT INTO stock_logs (product_id, admin_id, old_stock, new_stock, change_type, notes) VALUES (?, ?, ?, ?, ?, ?)");
                        $log_stmt->execute([
                            $product_id,
                            $_SESSION['admin_id'],
                            $product['stock'],
                            $new_stock,
                            'restock',
                            'Restocked: ' . $restock_quantity . ' units'
                        ]);
                        
                        $_SESSION['success_message'] = "✅ Product restocked successfully! New stock: $new_stock";
                        error_log("Restock successful for product $product_id");
                        
                        header("Location: inventory.php?success=restocked&id=" . $product_id);
                        exit();
                    } else {
                        $error = '❌ Failed to restock product.';
                    }
                } else {
                    $error = '❌ Product not found.';
                }
                
            } catch (PDOException $e) {
                $error = '❌ Error restocking product: ' . $e->getMessage();
                error_log("Error restocking: " . $e->getMessage());
            }
        }
    }
    
    // Bulk stock update
    if (isset($_POST['bulk_stock_update'])) {
        $product_ids_str = $_POST['product_ids'] ?? '';
        $bulk_operation = $_POST['bulk_operation'] ?? 'set';
        $bulk_value = (int)$_POST['bulk_value'];
        $bulk_notes = $_POST['bulk_notes'] ?? 'Bulk update';
        
        $product_ids = explode(',', $product_ids_str);
        $product_ids = array_filter($product_ids, function($id) {
            return !empty(trim($id));
        });
        
        error_log("Bulk update - Products: " . count($product_ids) . ", Operation: $bulk_operation, Value: $bulk_value");
        
        if (empty($product_ids)) {
            $error = '❌ No products selected.';
        } elseif ($bulk_value < 0) {
            $error = '❌ Value cannot be negative.';
        } else {
            try {
                $pdo->beginTransaction();
                $updated_count = 0;
                
                foreach ($product_ids as $product_id_str) {
                    $pid = (int)trim($product_id_str);
                    if ($pid <= 0) continue;
                    
                    // Get current stock
                    $stmt = $pdo->prepare("SELECT stock FROM products WHERE id = ?");
                    $stmt->execute([$pid]);
                    $product = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($product) {
                        $current_stock = (int)$product['stock'];
                        
                        // Calculate new stock
                        switch($bulk_operation) {
                            case 'add':
                                $new_stock = $current_stock + $bulk_value;
                                break;
                            case 'subtract':
                                $new_stock = $current_stock - $bulk_value;
                                if ($new_stock < 0) $new_stock = 0;
                                break;
                            case 'set':
                            default:
                                $new_stock = $bulk_value;
                                break;
                        }
                        
                        // Auto-update status
                        $new_status = 'in_stock';
                        if ($new_stock <= 0) {
                            $new_status = 'out_of_stock';
                        }
                        
                        // Update product
                        $update_stmt = $pdo->prepare("UPDATE products SET stock = ?, stock_status = ?, updated_at = NOW() WHERE id = ?");
                        $update_stmt->execute([$new_stock, $new_status, $pid]);
                        
                        // Log the change
                        $log_stmt = $pdo->prepare("INSERT INTO stock_logs (product_id, admin_id, old_stock, new_stock, change_type, notes) VALUES (?, ?, ?, ?, ?, ?)");
                        $log_stmt->execute([
                            $pid,
                            $_SESSION['admin_id'],
                            $current_stock,
                            $new_stock,
                            $bulk_operation,
                            $bulk_notes
                        ]);
                        
                        $updated_count++;
                    }
                }
                
                $pdo->commit();
                $_SESSION['success_message'] = "✅ Bulk update completed! Updated $updated_count products.";
                error_log("Bulk update successful: $updated_count products updated");
                
                header("Location: inventory.php?success=bulk_updated");
                exit();
                
            } catch (PDOException $e) {
                $pdo->rollBack();
                $error = '❌ Error in bulk update: ' . $e->getMessage();
                error_log("Bulk update error: " . $e->getMessage());
            }
        }
    }
    
    // Update low stock threshold
    if (isset($_POST['update_threshold'])) {
        $new_threshold = (int)$_POST['low_stock_threshold'];
        if ($new_threshold >= 0) {
            $_SESSION['low_stock_threshold'] = $new_threshold;
            $low_stock_threshold = $new_threshold;
            $_SESSION['success_message'] = "✅ Low stock threshold updated to $new_threshold";
            error_log("Threshold updated to: $new_threshold");
            header("Location: inventory.php?success=threshold_updated");
            exit();
        } else {
            $error = '❌ Threshold must be 0 or higher.';
        }
    }
    
    // Auto-disable out of stock products
    if (isset($_POST['auto_disable'])) {
        try {
            $stmt = $pdo->prepare("UPDATE products SET stock_status = 'out_of_stock' WHERE stock <= 0 AND stock_status != 'out_of_stock'");
            $stmt->execute();
            $count = $stmt->rowCount();
            
            $_SESSION['success_message'] = "✅ Auto-disabled $count out-of-stock products.";
            error_log("Auto-disabled $count products");
            header("Location: inventory.php?success=auto_disabled");
            exit();
            
        } catch (PDOException $e) {
            $error = '❌ Error auto-disabling products: ' . $e->getMessage();
        }
    }
}

// Check for session success message
if (isset($_SESSION['success_message'])) {
    $success = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}

// Get statistics
try {
    // Total products
    $total_products = $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
    
    // Stock status counts
    $in_stock = $pdo->query("SELECT COUNT(*) FROM products WHERE stock > 0 AND stock_status = 'in_stock'")->fetchColumn();
    $out_of_stock = $pdo->query("SELECT COUNT(*) FROM products WHERE stock <= 0 OR stock_status = 'out_of_stock'")->fetchColumn();
    $low_stock = $pdo->query("SELECT COUNT(*) FROM products WHERE stock > 0 AND stock <= $low_stock_threshold AND stock_status = 'in_stock'")->fetchColumn();
    
    // Total stock value
    $stock_value_stmt = $pdo->query("SELECT SUM(stock * price) FROM products WHERE stock > 0");
    $total_stock_value = $stock_value_stmt->fetchColumn() ?? 0;
    
    // Products needing attention
    $attention_needed = $low_stock + $out_of_stock;
    
} catch (PDOException $e) {
    $total_products = $in_stock = $out_of_stock = $low_stock = $total_stock_value = $attention_needed = 0;
    error_log("Error getting statistics: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Inventory Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        .card { margin-bottom: 1.5rem; }
        .stats-card {
            transition: transform 0.2s;
            cursor: pointer;
        }
        .stats-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        .product-image {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: 4px;
        }
        .stock-bar {
            height: 8px;
            background: #e9ecef;
            border-radius: 4px;
            overflow: hidden;
            margin-top: 5px;
        }
        .stock-fill {
            height: 100%;
            border-radius: 4px;
        }
        .low-stock-row {
            background-color: #fff3cd !important;
            border-left: 4px solid #ffc107;
        }
        .out-of-stock-row {
            background-color: #f8d7da !important;
            border-left: 4px solid #dc3545;
        }
        .in-stock-row {
            border-left: 4px solid #28a745;
        }
        .action-buttons .btn {
            margin-right: 5px;
            margin-bottom: 5px;
        }
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            justify-content: center;
            align-items: center;
            z-index: 9999;
            display: none;
        }
        .threshold-slider {
            width: 100%;
        }
        .modal-xl {
            max-width: 90%;
        }
        .stock-change-positive {
            color: #28a745;
            font-weight: bold;
        }
        .stock-change-negative {
            color: #dc3545;
            font-weight: bold;
        }
        .btn-loading {
            position: relative;
            color: transparent !important;
        }
        .btn-loading:after {
            content: '';
            position: absolute;
            left: 50%;
            top: 50%;
            width: 20px;
            height: 20px;
            margin: -10px 0 0 -10px;
            border: 2px solid rgba(255,255,255,0.3);
            border-top-color: #fff;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        #loadingOverlay.active {
            display: flex !important;
        }
        .debug-info {
            font-size: 12px;
            color: #666;
            background: #f8f9fa;
            padding: 5px;
            border-radius: 4px;
            margin-bottom: 10px;
            display: none;
        }
    </style>
</head>
<body>
<?php include 'header.php'; ?>
<div class="loading-overlay" id="loadingOverlay">
    <div class="spinner-border text-primary" style="width: 3rem; height: 3rem;"></div>
</div>

<div class="container-fluid py-4">
    <!-- Debug Info (can be enabled/disabled) -->
    <div class="debug-info" id="debugInfo">
        Threshold: <?php echo $low_stock_threshold; ?> | 
        POST: <?php echo isset($_POST['update_stock']) ? 'Update Stock' : (isset($_POST['restock_product']) ? 'Restock' : 'None'); ?>
    </div>

    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0"><i class="fas fa-boxes me-2"></i>Inventory Management</h1>
            <small class="text-muted">Threshold: <?php echo $low_stock_threshold; ?> units</small>
        </div>
       <div class="btn-group gap-2">
            <button class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#bulkUpdateModal" onclick="prepareBulkModal()">
                <i class="fas fa-edit me-1"></i> Bulk Update
            </button>
            <button class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#autoDisableModal">
                <i class="fas fa-ban me-1"></i> Auto-Disable
            </button>
            <a href="inventory.php" class="btn btn-primary">
                <i class="fas fa-sync-alt me-1"></i> Refresh
            </a>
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

    <!-- Dashboard Stats -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card stats-card bg-primary text-white" onclick="window.location='#all-products'">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="text-white-50 mb-0">Total Products</h6>
                            <h3 class="mb-0"><?php echo $total_products; ?></h3>
                        </div>
                        <div class="align-self-center">
                            <i class="fas fa-box fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stats-card bg-success text-white" onclick="filterInventory('in_stock')">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="text-white-50 mb-0">In Stock</h6>
                            <h3 class="mb-0"><?php echo $in_stock; ?></h3>
                        </div>
                        <div class="align-self-center">
                            <i class="fas fa-check-circle fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stats-card bg-warning text-dark" onclick="filterInventory('low_stock')">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="text-dark-50 mb-0">Low Stock</h6>
                            <h3 class="mb-0"><?php echo $low_stock; ?></h3>
                        </div>
                        <div class="align-self-center">
                            <i class="fas fa-exclamation-triangle fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stats-card bg-danger text-white" onclick="filterInventory('out_of_stock')">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="text-white-50 mb-0">Out of Stock</h6>
                            <h3 class="mb-0"><?php echo $out_of_stock; ?></h3>
                        </div>
                        <div class="align-self-center">
                            <i class="fas fa-times-circle fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Stock Value Card -->
    <div class="row mb-4">
        <div class="col-md-12">
            <div class="card">
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <h6 class="text-muted mb-2">Total Stock Value</h6>
                            <h2 class="text-success">$<?php echo number_format($total_stock_value, 2); ?></h2>
                            <small class="text-muted">Based on current stock and prices</small>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="text-muted mb-2">Low Stock Threshold</h6>
                                    <h4><span class="badge bg-warning text-dark"><?php echo $low_stock_threshold; ?></span> units</h4>
                                </div>
                                <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#thresholdModal">
                                    <i class="fas fa-cog me-1"></i> Adjust
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0" id="all-products">
                <i class="fas fa-list me-2"></i>All Products Inventory
                <?php if ($attention_needed > 0): ?>
                    <span class="badge bg-danger ms-2"><?php echo $attention_needed; ?> need attention</span>
                <?php endif; ?>
            </h5>
            <div class="d-flex">
                <input type="text" id="searchInventory" class="form-control me-2" placeholder="Search products..." style="max-width: 250px;">
                <div class="btn-group">
                    <button type="button" class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown">
                        <i class="fas fa-filter me-1"></i> Filter
                    </button>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="#" onclick="filterInventory('all')">All Products</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="#" onclick="filterInventory('in_stock')">In Stock Only</a></li>
                        <li><a class="dropdown-item" href="#" onclick="filterInventory('low_stock')">Low Stock (≤ <?php echo $low_stock_threshold; ?>)</a></li>
                        <li><a class="dropdown-item" href="#" onclick="filterInventory('out_of_stock')">Out of Stock</a></li>
                        <li><a class="dropdown-item" href="#" onclick="filterInventory('preorder')">Pre-order</a></li>
                        <li><a class="dropdown-item" href="#" onclick="filterInventory('discontinued')">Discontinued</a></li>
                    </ul>
                </div>
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover" id="inventoryTable">
                    <thead>
                        <tr>
                            <th width="50">
                                <input type="checkbox" id="selectAll" onclick="toggleSelectAll()">
                            </th>
                            <th>Product</th>
                            <th>SKU</th>
                            <th>Category</th>
                            <th>Current Stock</th>
                            <th>Status</th>
                            <th>Price</th>
                            <th>Stock Value</th>
                            <th>Last Updated</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        try {
                            $stmt = $pdo->query("
                                SELECT p.*, c.name as category_name,
                                       (p.stock * p.price) as stock_value
                                FROM products p
                                LEFT JOIN categories c ON p.category_id = c.id
                                ORDER BY 
                                    CASE 
                                        WHEN p.stock <= 0 THEN 1
                                        WHEN p.stock <= $low_stock_threshold THEN 2
                                        ELSE 3
                                    END,
                                    p.stock ASC,
                                    p.updated_at DESC
                            ");
                            $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
                            
                            foreach($products as $product):
                                $row_class = '';
                                if ($product['stock'] <= 0 || $product['stock_status'] === 'out_of_stock') {
                                    $row_class = 'out-of-stock-row';
                                } elseif ($product['stock'] <= $low_stock_threshold && $product['stock_status'] === 'in_stock') {
                                    $row_class = 'low-stock-row';
                                } else {
                                    $row_class = 'in-stock-row';
                                }
                                
                                // Calculate stock percentage for bar
                                $max_stock = max(100, $product['stock'] * 2); // Dynamic max
                                $stock_percentage = min(100, ($product['stock'] / $max_stock) * 100);
                                
                                // Determine bar color
                                $bar_color = '#28a745'; // green
                                if ($product['stock'] <= $low_stock_threshold) {
                                    $bar_color = '#ffc107'; // yellow
                                }
                                if ($product['stock'] <= 0) {
                                    $bar_color = '#dc3545'; // red
                                }
                                
                                // Get product image
                                $image = 'placeholder.png';
                                try {
                                    $img_stmt = $pdo->prepare("SELECT filename FROM product_images WHERE product_id = ? ORDER BY is_main DESC LIMIT 1");
                                    $img_stmt->execute([$product['id']]);
                                    $img_result = $img_stmt->fetch(PDO::FETCH_ASSOC);
                                    if ($img_result && !empty($img_result['filename'])) {
                                        $image = $img_result['filename'];
                                    }
                                } catch (PDOException $e) {
                                    error_log("Error fetching image for product {$product['id']}: " . $e->getMessage());
                                }
                        ?>
                            <tr class="<?php echo $row_class; ?>" id="product-<?php echo $product['id']; ?>">
                                <td>
                                    <input type="checkbox" class="product-checkbox" name="product_ids[]" value="<?php echo $product['id']; ?>" onchange="updateSelectedCount()">
                                </td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <?php
                                        $image_path = '../uploads/images/' . $image;
                                        $image_exists = file_exists($image_path);
                                        ?>
                                        <img src="<?php echo $image_exists ? $image_path : 'https://via.placeholder.com/60?text=No+Image'; ?>" 
                                             class="product-image me-3"
                                             alt="<?php echo h($product['name']); ?>"
                                             onerror="this.src='https://via.placeholder.com/60?text=Image+Error'">
                                        <div>
                                            <strong><?php echo h($product['name']); ?></strong><br>
                                            <small class="text-muted">ID: <?php echo $product['id']; ?></small>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <code><?php echo h($product['sku'] ?? 'N/A'); ?></code>
                                </td>
                                <td>
                                    <?php echo h($product['category_name'] ?? 'Uncategorized'); ?>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <div class="me-3 text-center">
                                            <strong class="h5 mb-0"><?php echo $product['stock']; ?></strong><br>
                                            <small class="text-muted">units</small>
                                        </div>
                                        <div style="width: 80px;">
                                            <div class="stock-bar">
                                                <div class="stock-fill" style="width: <?php echo $stock_percentage; ?>%; background: <?php echo $bar_color; ?>;"></div>
                                            </div>
                                            <?php if ($product['stock'] > 0 && $product['stock'] <= $low_stock_threshold): ?>
                                                <small class="text-warning d-block mt-1">
                                                    <i class="fas fa-exclamation-triangle"></i> Low stock
                                                </small>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <?php echo formatStockStatus($product['stock'], $product['stock_status']); ?>
                                </td>
                                <td>
                                    $<?php echo number_format($product['price'], 2); ?><br>
                                    <?php if ($product['discount_price'] > 0): ?>
                                        <small class="text-danger">
                                            <del>$<?php echo number_format($product['price'], 2); ?></del><br>
                                            $<?php echo number_format($product['discount_price'], 2); ?>
                                        </small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong class="text-success">$<?php echo number_format($product['stock_value'], 2); ?></strong>
                                </td>
                                <td>
                                    <?php echo date('M d, Y', strtotime($product['updated_at'])); ?><br>
                                    <small class="text-muted"><?php echo date('h:i A', strtotime($product['updated_at'])); ?></small>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <button type="button" class="btn btn-sm btn-primary" onclick="showStockUpdateModal(<?php echo $product['id']; ?>)">
                                            <i class="fas fa-edit"></i> Update
                                        </button>
                                        <button type="button" class="btn btn-sm btn-success" onclick="showRestockModal(<?php echo $product['id']; ?>)">
                                            <i class="fas fa-plus"></i> Restock
                                        </button>
                                        <a href="inventory.php?action=history&id=<?php echo $product['id']; ?>" class="btn btn-sm btn-info">
                                            <i class="fas fa-history"></i> History
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php } catch (PDOException $e) { ?>
                            <tr>
                                <td colspan="10" class="text-center text-danger">
                                    Error loading inventory: <?php echo h($e->getMessage()); ?>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Stock Update Modal -->
<div class="modal fade" id="stockUpdateModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Update Stock</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" onclick="resetStockModal()"></button>
            </div>
            <form method="POST" id="stockUpdateForm">
                <div class="modal-body">
                    <input type="hidden" name="product_id" id="updateProductId">
                    <div class="mb-3">
                        <label class="form-label">Product</label>
                        <input type="text" class="form-control" id="productName" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Current Stock</label>
                        <input type="text" class="form-control" id="currentStock" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Operation</label>
                        <select class="form-select" name="operation" id="stockOperation" onchange="updateStockOperation()">
                            <option value="set">Set to specific amount</option>
                            <option value="add">Add to current stock</option>
                            <option value="subtract">Subtract from current stock</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" id="amountLabel">Amount</label>
                        <input type="number" min="0" class="form-control" name="new_stock" id="newStock" required>
                        <div class="form-text" id="operationHint"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Notes (Optional)</label>
                        <textarea class="form-control" name="notes" rows="2" placeholder="Reason for stock update..."></textarea>
                    </div>
                    <div class="alert alert-info small">
                        <i class="fas fa-info-circle me-2"></i>
                        Stock status will be auto-updated based on final quantity.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" onclick="resetStockModal()">Cancel</button>
                    <button type="submit" name="update_stock" class="btn btn-primary" id="updateStockBtn">
                        <i class="fas fa-save me-1"></i> Update Stock
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Restock Modal -->
<div class="modal fade" id="restockModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Restock Product</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" onclick="resetRestockModal()"></button>
            </div>
            <form method="POST" id="restockForm">
                <div class="modal-body">
                    <input type="hidden" name="product_id" id="restockProductId">
                    <div class="mb-3">
                        <label class="form-label">Product</label>
                        <input type="text" class="form-control" id="restockProductName" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Current Stock</label>
                        <input type="text" class="form-control" id="restockCurrentStock" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Restock Quantity</label>
                        <input type="number" min="1" class="form-control" name="restock_quantity" id="restockQuantity" required value="10">
                        <div class="form-text">Enter the number of units to add to stock</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" onclick="resetRestockModal()">Cancel</button>
                    <button type="submit" name="restock_product" class="btn btn-success" id="restockBtn">
                        <i class="fas fa-plus me-1"></i> Restock Product
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Bulk Update Modal -->
<div class="modal fade" id="bulkUpdateModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Bulk Stock Update</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" onclick="resetBulkModal()"></button>
            </div>
            <form method="POST" id="bulkUpdateForm">
                <div class="modal-body">
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        This will update stock for all selected products.
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Selected Products</label>
                        <div id="selectedProductsCount" class="form-control-plaintext">0 products selected</div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Operation</label>
                        <select class="form-select" name="bulk_operation" id="bulkOperation">
                            <option value="set">Set all to specific amount</option>
                            <option value="add">Add amount to all</option>
                            <option value="subtract">Subtract amount from all</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Amount</label>
                        <input type="number" min="0" class="form-control" name="bulk_value" id="bulkValue" required value="0">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Notes (Optional)</label>
                        <textarea class="form-control" name="bulk_notes" rows="2" placeholder="Reason for bulk update..."></textarea>
                    </div>
                    
                    <input type="hidden" name="product_ids" id="bulkProductIds">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" onclick="resetBulkModal()">Cancel</button>
                    <button type="submit" name="bulk_stock_update" class="btn btn-warning" id="bulkUpdateBtn">
                        <i class="fas fa-edit me-1"></i> Apply Bulk Update
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Auto-Disable Modal -->
<div class="modal fade" id="autoDisableModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Auto-Disable Out of Stock Products</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <strong>Warning:</strong> This will disable all products with 0 stock that are not already marked as out of stock.
                </div>
                
                <?php
                try {
                    $check_stmt = $pdo->query("
                        SELECT COUNT(*) as count 
                        FROM products 
                        WHERE stock <= 0 AND stock_status != 'out_of_stock'
                    ");
                    $affected_count = $check_stmt->fetchColumn();
                } catch (PDOException $e) {
                    $affected_count = 0;
                }
                ?>
                
                <p>This action will affect <strong class="text-danger"><?php echo $affected_count; ?></strong> products.</p>
                
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="confirmAutoDisable">
                    <label class="form-check-label" for="confirmAutoDisable">
                        I understand this action cannot be undone
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <form method="POST" id="autoDisableForm">
                    <button type="submit" name="auto_disable" class="btn btn-danger" id="autoDisableBtn" disabled>
                        <i class="fas fa-ban me-1"></i> Auto-Disable Products
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Threshold Modal -->
<div class="modal fade" id="thresholdModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Adjust Low Stock Threshold</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="thresholdForm">
                <div class="modal-body">
                    <p>Set the threshold for low stock warnings. Products with stock at or below this value will be flagged.</p>
                    
                    <div class="mb-3">
                        <label class="form-label">Low Stock Threshold: <span id="thresholdValue"><?php echo $low_stock_threshold; ?></span> units</label>
                        <input type="range" class="form-range threshold-slider" min="0" max="100" value="<?php echo $low_stock_threshold; ?>" 
                               name="low_stock_threshold" id="thresholdSlider" oninput="document.getElementById('thresholdValue').textContent = this.value">
                    </div>
                    
                    <div class="alert alert-info small">
                        <i class="fas fa-info-circle me-2"></i>
                        Currently <strong><?php echo $low_stock; ?></strong> products are below this threshold.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_threshold" class="btn btn-primary" id="thresholdBtn">
                        <i class="fas fa-save me-1"></i> Save Threshold
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Scripts -->
<script src="https://code.jquery.com/jquery-3.6.4.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
<script>
// Initialize DataTable AFTER images load
$(document).ready(function() {
    // Hide loading overlay immediately
    hideLoading();
    
    // Initialize DataTable
    var table = $('#inventoryTable').DataTable({
        pageLength: 25,
        order: [[4, 'asc']], // Sort by stock column by default
        language: {
            search: "_INPUT_",
            searchPlaceholder: "Search inventory..."
        },
        columnDefs: [
            { orderable: false, targets: [0, 9] } // Disable sorting for checkbox and actions columns
        ],
        initComplete: function() {
            // All images should be loaded by now
            hideLoading();
        }
    });
    
    // Search functionality
    $('#searchInventory').on('keyup', function() {
        table.search(this.value).draw();
    });
    
    // Auto-disable confirmation
    $('#confirmAutoDisable').on('change', function() {
        $('#autoDisableBtn').prop('disabled', !this.checked);
    });
    
    // Handle form submissions - SIMPLIFIED
    $('#stockUpdateForm').on('submit', function(e) {
        if (!validateStockForm()) {
            e.preventDefault();
            return false;
        }
        showLoading();
        return true;
    });
    
    $('#restockForm').on('submit', function(e) {
        if (!validateRestockForm()) {
            e.preventDefault();
            return false;
        }
        showLoading();
        return true;
    });
    
    $('#bulkUpdateForm').on('submit', function(e) {
        if (!validateBulkForm()) {
            e.preventDefault();
            return false;
        }
        showLoading();
        return true;
    });
    
    $('#thresholdForm').on('submit', function() {
        showLoading();
        return true;
    });
    
    $('#autoDisableForm').on('submit', function() {
        showLoading();
        return true;
    });
    
    // Handle image loading errors
    $('.product-image').on('error', function() {
        $(this).attr('src', 'https://via.placeholder.com/60?text=No+Image');
    });
    
    // Update selected count on page load
    updateSelectedCount();
});

// Show loading overlay
function showLoading() {
    $('#loadingOverlay').addClass('active');
}

// Hide loading overlay
function hideLoading() {
    $('#loadingOverlay').removeClass('active');
}

// Toggle select all
function toggleSelectAll() {
    var isChecked = $('#selectAll').prop('checked');
    $('.product-checkbox').prop('checked', isChecked);
    updateSelectedCount();
}

// Update selected products count
function updateSelectedCount() {
    const selectedCount = $('.product-checkbox:checked').length;
    $('#selectedProductsCount').text(selectedCount + ' products selected');
    
    // Update hidden input for bulk update
    const selectedIds = [];
    $('.product-checkbox:checked').each(function() {
        selectedIds.push($(this).val());
    });
    $('#bulkProductIds').val(selectedIds.join(','));
}

// Prepare bulk modal before showing
function prepareBulkModal() {
    updateSelectedCount();
    $('#bulkValue').val(0);
}

// Filter inventory
function filterInventory(filter) {
    const table = $('#inventoryTable').DataTable();
    
    table.search('').draw();
    
    switch(filter) {
        case 'all':
            // Show all rows
            table.columns().search('').draw();
            break;
        case 'in_stock':
            table.column(5).search('In Stock').draw();
            break;
        case 'out_of_stock':
            table.column(5).search('Out of Stock').draw();
            break;
        case 'preorder':
            table.column(5).search('Pre-order').draw();
            break;
        case 'discontinued':
            table.column(5).search('Discontinued').draw();
            break;
        case 'low_stock':
            // For low stock, we need custom filtering
            table.search('').draw();
            table.rows().every(function() {
                var data = this.data();
                var stock = parseInt($(data[4]).find('strong').text());
                if (stock > 0 && stock <= <?php echo $low_stock_threshold; ?>) {
                    $(this.node()).show();
                } else {
                    $(this.node()).hide();
                }
            });
            break;
    }
}

// Show stock update modal
function showStockUpdateModal(productId) {
    // Find the product row
    var row = $('#product-' + productId);
    if (row.length) {
        var stock = parseInt(row.find('td:nth-child(5) strong').text());
        var productName = row.find('td:nth-child(2) strong').text();
        
        $('#updateProductId').val(productId);
        $('#productName').val(productName);
        $('#currentStock').val(stock + ' units');
        $('#newStock').val(stock);
        $('#stockOperation').val('set');
        updateStockOperation();
        
        $('#stockUpdateModal').modal('show');
    } else {
        alert('Product information not found.');
    }
}

// Show restock modal
function showRestockModal(productId) {
    // Find the product row
    var row = $('#product-' + productId);
    if (row.length) {
        var stock = parseInt(row.find('td:nth-child(5) strong').text());
        var productName = row.find('td:nth-child(2) strong').text();
        
        $('#restockProductId').val(productId);
        $('#restockProductName').val(productName);
        $('#restockCurrentStock').val(stock + ' units');
        $('#restockQuantity').val(10);
        
        $('#restockModal').modal('show');
    } else {
        alert('Product information not found.');
    }
}

// Update stock operation hint
function updateStockOperation() {
    const operation = $('#stockOperation').val();
    const currentStockText = $('#currentStock').val();
    const currentStock = parseInt(currentStockText) || 0;
    
    switch(operation) {
        case 'set':
            $('#amountLabel').text('New Stock Amount');
            $('#operationHint').text('Enter the exact stock quantity');
            $('#newStock').val(currentStock);
            break;
        case 'add':
            $('#amountLabel').text('Amount to Add');
            $('#operationHint').text('Enter the number of units to add to current stock');
            $('#newStock').val('');
            break;
        case 'subtract':
            $('#amountLabel').text('Amount to Subtract');
            $('#operationHint').text('Enter the number of units to subtract from current stock');
            $('#newStock').val('');
            break;
    }
}

// Form validation functions
function validateStockForm() {
    var operation = $('#stockOperation').val();
    var newStock = parseInt($('#newStock').val()) || 0;
    var currentStockText = $('#currentStock').val();
    var currentStock = parseInt(currentStockText) || 0;
    
    if (newStock < 0) {
        alert('❌ Stock cannot be negative.');
        return false;
    }
    
    if (operation === 'subtract' && newStock > currentStock) {
        alert('❌ Cannot subtract more than current stock.');
        return false;
    }
    
    return true;
}

function validateRestockForm() {
    var quantity = parseInt($('#restockQuantity').val()) || 0;
    
    if (quantity <= 0) {
        alert('❌ Restock quantity must be greater than 0.');
        return false;
    }
    
    return true;
}

function validateBulkForm() {
    var selectedCount = $('.product-checkbox:checked').length;
    var bulkValue = parseInt($('#bulkValue').val()) || 0;
    
    if (selectedCount === 0) {
        alert('❌ Please select at least one product.');
        return false;
    }
    
    if (bulkValue < 0) {
        alert('❌ Value cannot be negative.');
        return false;
    }
    
    return true;
}

// Reset modal functions
function resetStockModal() {
    $('#stockUpdateForm')[0].reset();
    $('#updateStockBtn').removeClass('btn-loading').prop('disabled', false);
    $('#stockOperation').val('set');
    updateStockOperation();
}

function resetRestockModal() {
    $('#restockForm')[0].reset();
    $('#restockBtn').removeClass('btn-loading').prop('disabled', false);
    $('#restockQuantity').val(10);
}

function resetBulkModal() {
    $('#bulkUpdateForm')[0].reset();
    $('#bulkUpdateBtn').removeClass('btn-loading').prop('disabled', false);
    $('#bulkOperation').val('set');
}

// Auto-dismiss alerts
setTimeout(() => {
    $('.alert').alert('close');
}, 5000);

// Hide loading when page is fully loaded
$(window).on('load', function() {
    setTimeout(hideLoading, 500);
});

// Prevent form resubmission on page refresh
if (window.history.replaceState) {
    window.history.replaceState(null, null, window.location.href);
}
</script>
</body>
</html>